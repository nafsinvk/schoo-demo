<?php

namespace App\Core;

use App\Config\Database;
use PDO;

/**
 * Simple database-backed attempt limiter for unauthenticated entry points
 * (Quick Pay, parent login, admin login, teacher login).
 *
 * Counts failures per (action, key) and per (action, client IP) so that an
 * attacker cannot dodge the limit by rotating the identifier they guess.
 */
class Throttle
{
    /** Failures allowed inside the window before the entry point locks. */
    private const MAX_ATTEMPTS = 8;

    /** Rolling window, in seconds. Also how long a lockout lasts. */
    private const WINDOW_SECONDS = 900; // 15 minutes

    /**
     * True when the caller may proceed. Check this BEFORE doing any lookup,
     * so a locked-out client never reaches the database.
     */
    public static function allow(string $action, string $key): bool
    {
        foreach (self::buckets($action, $key) as $bucket) {
            if (self::attemptsFor($bucket) >= self::MAX_ATTEMPTS) {
                return false;
            }
        }
        return true;
    }

    /** Records one failed attempt against both the identifier and the client IP. */
    public static function record(string $action, string $key): void
    {
        $sql = "INSERT INTO auth_throttle (bucket, attempts, first_attempt_at, last_attempt_at)
                VALUES (:bucket, 1, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    attempts         = IF(first_attempt_at < (NOW() - INTERVAL :win1 SECOND), 1, attempts + 1),
                    first_attempt_at = IF(first_attempt_at < (NOW() - INTERVAL :win2 SECOND), NOW(), first_attempt_at),
                    last_attempt_at  = NOW()";

        foreach (self::buckets($action, $key) as $bucket) {
            try {
                $stmt = Database::getConnection()->prepare($sql);
                $stmt->execute([
                    ':bucket' => $bucket,
                    ':win1'   => self::WINDOW_SECONDS,
                    ':win2'   => self::WINDOW_SECONDS,
                ]);
            } catch (\PDOException $e) {
                // Never let the limiter take the login page down with it.
                error_log('Throttle::record failed: ' . $e->getMessage());
            }
        }
    }

    /** Clears the counters after a successful attempt. */
    public static function clear(string $action, string $key): void
    {
        try {
            $stmt = Database::getConnection()->prepare(
                "DELETE FROM auth_throttle WHERE bucket IN (:b1, :b2)"
            );
            $buckets = self::buckets($action, $key);
            $stmt->execute([':b1' => $buckets[0], ':b2' => $buckets[1]]);
        } catch (\PDOException $e) {
            error_log('Throttle::clear failed: ' . $e->getMessage());
        }
    }

    /**
     * @return array{0:string,1:string} The identifier bucket and the client-IP bucket.
     */
    private static function buckets(string $action, string $key): array
    {
        return [
            $action . ':id:' . hash('sha256', strtolower(trim($key))),
            $action . ':ip:' . hash('sha256', self::clientIp()),
        ];
    }

    private static function attemptsFor(string $bucket): int
    {
        try {
            $stmt = Database::getConnection()->prepare(
                "SELECT attempts FROM auth_throttle
                  WHERE bucket = :bucket
                    AND first_attempt_at >= (NOW() - INTERVAL :win SECOND)"
            );
            $stmt->execute([':bucket' => $bucket, ':win' => self::WINDOW_SECONDS]);
            return (int)$stmt->fetchColumn();
        } catch (\PDOException $e) {
            error_log('Throttle::attemptsFor failed: ' . $e->getMessage());
            return 0; // fail open rather than lock everybody out on a DB hiccup
        }
    }

    private static function clientIp(): string
    {
        return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }
}
