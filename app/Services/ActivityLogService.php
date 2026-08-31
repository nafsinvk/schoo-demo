<?php

namespace App\Services;

use App\Config\Database;
use App\Core\Session;

/**
 * Lightweight static helper for writing to admin_activity_log.
 *
 * Failures are silently swallowed and written to the PHP error log so that a
 * database hiccup never interrupts the action being logged.
 */
class ActivityLogService
{
    /**
     * Write a log entry.
     *
     * If $adminId / $actorUsername / $actorRole are omitted the values are
     * pulled from the current session (whichever portal is active).
     *
     * @param string      $module         e.g. 'auth', 'admin_users'
     * @param string      $action         e.g. 'login', 'create_admin', 'grant_super_admin', 'revoke_super_admin'
     * @param string      $description    Human-readable sentence
     * @param int|null    $adminId        rs_admins.id (null = use session)
     * @param string|null $actorUsername  (null = use session)
     * @param string|null $actorRole      'admin' | 'super_admin' | 'teacher' (null = use session)
     */
    public static function log(
        string  $module,
        string  $action,
        string  $description = '',
        ?int    $adminId       = null,
        ?string $actorUsername = null,
        ?string $actorRole     = null
    ): void {
        try {
            // ── Resolve actor from session when not explicitly supplied ────────
            if ($adminId === null) {
                $adminId = Session::has('admin_id')
                    ? (int) Session::get('admin_id')
                    : (int) Session::get('staff_id');

                if ($adminId === 0) {
                    $adminId = null;
                }
            }

            if ($actorUsername === null) {
                $actorUsername = Session::has('admin_username')
                    ? (string) Session::get('admin_username')
                    : (string) (Session::get('staff_name') ?? 'unknown');
            }

            // ── Tag impersonation in the log entry ────────────────────────────
            if (Session::has('is_impersonating')) {
                $impersonatingAdmin = Session::get('impersonating_admin_username');
                $actorRole = 'super_admin (impersonating)';
                $actorUsername = $impersonatingAdmin . ' as ' . (Session::get('staff_name') ?? 'teacher');
                $description = "[Impersonation by {$impersonatingAdmin}] " . $description;
            }

            if ($actorRole === null) {
                if (Session::get('is_super_admin')) {
                    $actorRole = 'super_admin';
                } else {
                    $actorRole = Session::has('user_role')
                        ? (string) Session::get('user_role')
                        : 'admin';
                }
            }

            // ── Resolve IP (handles common reverse-proxy headers) ─────────────
            $ip = self::getClientIp();

            // ── Insert ────────────────────────────────────────────────────────
            $db = Database::getConnection();
            $stmt = $db->prepare(
                'INSERT INTO admin_activity_log
                    (admin_id, actor_username, actor_role, module, action, description, ip_address)
                 VALUES
                    (:admin_id, :actor_username, :actor_role, :module, :action, :description, :ip_address)'
            );
            $stmt->execute([
                ':admin_id'       => $adminId,
                ':actor_username' => mb_substr($actorUsername, 0, 50),
                ':actor_role'     => mb_substr($actorRole, 0, 20),
                ':module'         => mb_substr($module, 0, 40),
                ':action'         => mb_substr($action, 0, 60),
                ':description'    => $description ?: null,
                ':ip_address'     => $ip,
            ]);
        } catch (\Throwable $e) {
            // Never let logging break the real action
            error_log('[ActivityLog] Failed to write log entry: ' . $e->getMessage());
        }
    }

    /**
     * Delete log entries older than 6 months.
     * Call from a scheduled cron job or a maintenance script.
     */
    public static function cleanup(): void
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "DELETE FROM admin_activity_log WHERE created_at < NOW() - INTERVAL 6 MONTH"
            );
            $stmt->execute();
            $deleted = $stmt->rowCount();
            error_log("[ActivityLog] Cleanup: removed {$deleted} rows older than 6 months.");
        } catch (\Throwable $e) {
            error_log('[ActivityLog] Cleanup failed: ' . $e->getMessage());
        }
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private static function getClientIp(): ?string
    {
        // Trust X-Forwarded-For only from recognised proxy environments.
        // In a simple single-server setup only REMOTE_ADDR is used.
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        // If behind a trusted proxy and the header is set, use it.
        // Uncomment the block below only if you are behind a load balancer/proxy
        // you control and you trust the X-Forwarded-For header.
        /*
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $forwarded = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $candidate = trim($forwarded[0]);
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                $ip = $candidate;
            }
        }
        */

        return $ip;
    }
}
