<?php

namespace App\Controllers\Api;

use App\Core\Jwt;
use App\Config\Database;
use PDO;

/**
 * Shared behaviour for every JSON endpoint: responses, errors, auth, and the rule that a
 * parent may only ever see their own children.
 *
 * The API is versioned at /api/v1 so a future breaking change can ship alongside rather
 * than replacing this one under the feet of an installed app.
 */
abstract class BaseApiController
{
    protected PDO $db;
    /** Claims of the verified access token, once requireParent() has run. */
    protected array $auth = [];

    public function __construct()
    {
        // A warning echoed before the body makes the JSON unparseable — a notice that
        // would be cosmetic on an HTML page silently breaks every client here. They are
        // still logged, just never rendered.
        ini_set('display_errors', '0');

        $this->db = Database::getConnection();
        $this->cors();
    }

    // ── responses ────────────────────────────────────────────────────────────

    protected function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        // A token in a URL or a cached response is a token in someone's proxy log.
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Errors carry a machine-readable code as well as a sentence. The client switches on
     * the code; the sentence is what a person reads. Mixing the two means the UI ends up
     * matching on prose, which breaks the moment the wording improves.
     */
    protected function fail(string $code, string $message, int $status = 400, array $extra = []): void
    {
        $this->json(['error' => ['code' => $code, 'message' => $message] + $extra], $status);
    }

    protected function body(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : $_POST;
    }

    // ── CORS ─────────────────────────────────────────────────────────────────

    /**
     * The SPA is served from the same origin in this deployment, so CORS is not needed for
     * it. It is here for a white-label frontend hosted elsewhere, and it is an allowlist
     * rather than '*' precisely because these endpoints carry a bearer token.
     */
    private function cors(): void
    {
        $allowed = array_filter(array_map('trim', explode(',', (string) ($_ENV['CORS_ORIGINS'] ?? ''))));
        $origin  = $_SERVER['HTTP_ORIGIN'] ?? '';

        if ($origin !== '' && in_array($origin, $allowed, true)) {
            header("Access-Control-Allow-Origin: {$origin}");
            header('Vary: Origin');
            header('Access-Control-Allow-Headers: Authorization, Content-Type');
            header('Access-Control-Allow-Methods: GET, POST, PATCH, OPTIONS');
            header('Access-Control-Max-Age: 86400');
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    // ── auth ─────────────────────────────────────────────────────────────────

    /** Verifies the bearer token and populates $this->auth, or ends the request. */
    protected function requireParent(): void
    {
        $token = Jwt::fromRequest();
        if ($token === null) {
            $this->fail('no_token', 'Sign in to continue.', 401);
        }

        $claims = Jwt::verify($token);
        if ($claims === null) {
            // The client distinguishes this from no_token: it is the signal to spend the
            // refresh token and retry, rather than to bounce the user to the sign-in screen.
            $this->fail('token_expired', 'Your session has expired.', 401);
        }

        if (($claims['typ'] ?? '') !== 'access') {
            $this->fail('wrong_token_type', 'A refresh token cannot be used to call the API.', 401);
        }

        $this->auth = $claims;
    }

    protected function parentId(): int
    {
        return (int) ($this->auth['sub'] ?? 0);
    }

    /**
     * Confirms this student belongs to the signed-in parent, and returns them.
     *
     * Every endpoint that takes a student id goes through here. Checking ownership in one
     * place is the difference between an access-control rule and an access-control
     * convention — the second kind is one forgotten endpoint away from a parent reading
     * another family's fees.
     *
     * Returns 404 rather than 403 on refusal, so the response cannot be used to discover
     * which student ids exist.
     */
    protected function ownedStudent(int $studentId): array
    {
        $stmt = $this->db->prepare(
            "SELECT s.* FROM student s
              WHERE s.idStudent = :sid AND s.idParents = :pid AND s.merged_into IS NULL
              LIMIT 1"
        );
        $stmt->execute([':sid' => $studentId, ':pid' => $this->parentId()]);
        $student = $stmt->fetch();

        if (!$student) {
            $this->fail('not_found', 'No such student.', 404);
        }

        return $student;
    }
}
