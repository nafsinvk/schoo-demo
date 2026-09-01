<?php

namespace App\Core;

/**
 * HS256 JSON Web Tokens.
 *
 * Small on purpose. The application needs to sign and verify its own short-lived tokens,
 * which is a few dozen lines; pulling in a library for that would add a dependency the
 * shared host has to carry for no benefit.
 *
 * Deliberate choices:
 *
 *   - HS256 only. The `alg` header is never trusted from the token — the classic JWT
 *     attack is presenting alg:none or swapping HS256 for RS256 to make the server verify
 *     with a key the attacker controls. Here the algorithm is fixed by the verifier.
 *   - hash_equals for the signature comparison, so a wrong token cannot be narrowed down
 *     by timing.
 *   - Base64url, not base64, and no padding — JWTs are used in URLs and headers.
 */
final class Jwt
{
    private const ALG = 'HS256';

    /** Access tokens are short. A stolen one should stop working quickly. */
    public const ACCESS_TTL  = 900;        // 15 minutes
    /** Refresh tokens are long, so a parent is not asked to sign in every quarter hour. */
    public const REFRESH_TTL = 2592000;    // 30 days

    public static function secret(): string
    {
        $secret = (string) ($_ENV['JWT_SECRET'] ?? '');

        if ($secret === '' || strlen($secret) < 32) {
            // Refusing is the right failure. A guessable signing key means anyone can mint
            // a token for any parent, and a default value in a public repository is
            // guessable by definition.
            throw new \RuntimeException(
                'JWT_SECRET is missing or shorter than 32 characters. '
                . 'Generate one with: php -r "echo bin2hex(random_bytes(32));"'
            );
        }

        return $secret;
    }

    public static function issue(array $claims, int $ttl): string
    {
        $now = time();
        $payload = $claims + [
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $ttl,
            'jti' => bin2hex(random_bytes(8)),
        ];

        $header    = self::b64(json_encode(['alg' => self::ALG, 'typ' => 'JWT']));
        $body      = self::b64(json_encode($payload));
        $signature = self::b64(hash_hmac('sha256', "{$header}.{$body}", self::secret(), true));

        return "{$header}.{$body}.{$signature}";
    }

    /**
     * @return array|null the claims, or null if the token is malformed, mis-signed or expired
     */
    public static function verify(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$header, $body, $signature] = $parts;

        // The algorithm is not read from the header. See the class comment.
        $expected = self::b64(hash_hmac('sha256', "{$header}.{$body}", self::secret(), true));
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $claims = json_decode(self::unb64($body), true);
        if (!is_array($claims)) {
            return null;
        }

        $now = time();
        if (isset($claims['nbf']) && $now < (int) $claims['nbf']) {
            return null;
        }
        if (isset($claims['exp']) && $now >= (int) $claims['exp']) {
            return null;
        }

        return $claims;
    }

    /** The bearer token on this request, if there is one. */
    public static function fromRequest(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']   // Apache with CGI drops the first
            ?? '';

        if ($header === '' && function_exists('apache_request_headers')) {
            foreach (apache_request_headers() as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    $header = $value;
                    break;
                }
            }
        }

        return preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m) ? $m[1] : null;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $b64): string
    {
        return base64_decode(strtr($b64, '-_', '+/')) ?: '';
    }
}
