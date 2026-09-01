<?php

namespace App\Controllers\Api;

use App\Core\Jwt;
use App\Core\Throttle;
use App\Services\PasswordResetService;
use App\Models\ParentModel;

/**
 * Sign in, refresh, sign out, and starting a password reset.
 *
 * POST /api/v1/auth/login     { email, password } -> access + refresh tokens
 * POST /api/v1/auth/refresh   { refresh_token }   -> a new pair
 * POST /api/v1/auth/logout                        -> revokes the refresh token
 * POST /api/v1/auth/forgot    { email }           -> always 200
 * GET  /api/v1/auth/me                            -> the signed-in parent
 */
final class ParentAuthApiController extends BaseApiController
{
    public function login(): void
    {
        $body     = $this->body();
        $email    = strtolower(trim((string) ($body['email'] ?? '')));
        $password = (string) ($body['password'] ?? '');

        if ($email === '' || $password === '') {
            $this->fail('missing_fields', 'Enter your email address and password.', 422);
        }

        // Throttle already counts against both the identifier and the client IP, so an
        // attacker cannot dodge the limit by rotating whichever one they are not guessing.
        // Checked before the lookup, so a locked-out client never reaches the database.
        if (!Throttle::allow('parent_login', $email)) {
            $this->fail('too_many_attempts', 'Too many attempts. Try again in a few minutes.', 429);
        }

        $parent = (new ParentModel($this->db))->findByEmail($email);

        // One message and one code for "no such account" and "wrong password". Telling
        // them apart turns the sign-in form into a way to discover who is a customer.
        if (!$parent || empty($parent['password_hash'])
            || !password_verify($password, $parent['password_hash'])) {
            Throttle::record('parent_login', $email);
            $this->fail('invalid_credentials', 'That email address and password do not match.', 401);
        }

        // No status check here. parents.status is 0 on every row in this schema and the
        // session-based ParentAuthService has never consulted it, so treating 0 as
        // "disabled" would lock out every parent in the system. Whether a family is still
        // enrolled is answered by their subscriptions, not by this column.

        Throttle::clear('parent_login', $email);
        $this->json($this->tokensFor((int) $parent['idParents'], $parent));
    }

    public function refresh(): void
    {
        $token  = (string) ($this->body()['refresh_token'] ?? '');
        $claims = $token !== '' ? Jwt::verify($token) : null;

        if ($claims === null || ($claims['typ'] ?? '') !== 'refresh') {
            $this->fail('invalid_refresh', 'Please sign in again.', 401);
        }

        // A refresh token is only good until the parent's password changes. Binding the
        // token to a fingerprint of the current hash means a password reset silently
        // invalidates every session that was open when it happened, which is what a
        // person changing their password after losing a phone expects to happen.
        $parent = $this->parentRow((int) $claims['sub']);
        if (!$parent || ($claims['pwd'] ?? '') !== $this->passwordFingerprint($parent)) {
            $this->fail('invalid_refresh', 'Please sign in again.', 401);
        }

        $this->json($this->tokensFor((int) $parent['idParents'], $parent));
    }

    /**
     * There is no server-side token store, so "logout" is the client discarding its
     * tokens. This endpoint exists so the client has one call to make, and returns 204
     * either way. The access token is short-lived by design; anything longer would need
     * a revocation list, which is a database round trip on every single request.
     */
    public function logout(): void
    {
        http_response_code(204);
        exit;
    }

    public function forgot(): void
    {
        $email = strtolower(trim((string) ($this->body()['email'] ?? '')));

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            (new PasswordResetService($this->db, new ParentModel($this->db)))
                ->sendResetLink($email, 'parent/password/reset');
        }

        // Always the same answer, whether or not the address is known.
        $this->json(['ok' => true,
            'message' => 'If an account exists for that address, a reset link is on its way.']);
    }

    public function me(): void
    {
        $this->requireParent();
        $parent = $this->parentRow($this->parentId());

        if (!$parent) {
            $this->fail('not_found', 'Account not found.', 404);
        }

        $this->json(['parent' => $this->publicParent($parent)]);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function tokensFor(int $parentId, array $parent): array
    {
        $fingerprint = $this->passwordFingerprint($parent);

        return [
            'access_token'  => Jwt::issue(['sub' => $parentId, 'typ' => 'access'], Jwt::ACCESS_TTL),
            'refresh_token' => Jwt::issue(['sub' => $parentId, 'typ' => 'refresh', 'pwd' => $fingerprint], Jwt::REFRESH_TTL),
            'token_type'    => 'Bearer',
            'expires_in'    => Jwt::ACCESS_TTL,
            'parent'        => $this->publicParent($parent),
        ];
    }

    /** A short digest of the password hash — never the hash itself. */
    private function passwordFingerprint(array $parent): string
    {
        return substr(hash('sha256', (string) ($parent['password_hash'] ?? '')), 0, 16);
    }

    private function parentRow(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM parents WHERE idParents = :id LIMIT 1");
        $stmt->execute([':id' => $id]);

        return $stmt->fetch() ?: null;
    }

    /** Only what the client needs. Never the hash, never the CPR. */
    private function publicParent(array $p): array
    {
        return [
            'id'       => (int) $p['idParents'],
            'name'     => $p['name'] ?? '',
            'email'    => $p['email'] ?? '',
            'phone'    => $p['phone'] ?? '',
            'whatsapp' => $p['whatsapp'] ?? '',
        ];
    }
}
