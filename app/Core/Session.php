<?php

namespace App\Core;

class Session
{
    public static function start()
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        // CLI tools (tools/*.php) load the app but have no request to attach a session
        // to, and cookie parameters cannot be set once output has begun.
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        // Set these explicitly rather than inheriting whatever the host's php.ini
        // happens to say. SameSite=Lax is the second line of defence behind the
        // CSRF token; HttpOnly keeps the cookie away from scripts.
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_start();
    }

    /** True when the request arrived over TLS, including behind a proxy. */
    private static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }
        return ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    public static function set(string $key, $value)
    {
        $_SESSION[$key] = $value;
    }

    public static function get(string $key, $default = null)
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function remove(string $key)
    {
        unset($_SESSION[$key]);
    }

    public static function destroy()
    {
        session_unset();
        session_destroy();
    }

    public static function flash(string $key, ?string $message = null)
    {
        $flashKey = 'flash_' . $key;
        if ($message !== null) {
            $_SESSION[$flashKey] = $message;
        } else {
            $value = $_SESSION[$flashKey] ?? null;
            unset($_SESSION[$flashKey]);
            return $value;
        }
        return null;
    }
}
