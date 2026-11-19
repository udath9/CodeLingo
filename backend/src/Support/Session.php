<?php

declare(strict_types=1);

namespace CodeLingo\Support;

/** Thin wrapper around PHP sessions: HttpOnly, SameSite=Lax, Secure in production. */
final class Session
{
    private const IDLE_TIMEOUT = 7200; // log out after 2 hours without activity

    /** Started lazily, so anonymous requests (like /health) don't create a session. */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name('codelingo_session');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) self::IDLE_TIMEOUT);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => Config::isProduction(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

        /** The logged-in user's id, or null. Also enforces the idle timeout. */
    public static function userId(): ?int
    {
        self::start();

        $id = $_SESSION['user_id'] ?? null;
        if ($id === null) {
            session_write_close(); // let this browser's other requests run while we work
            return null;
        }

        if (time() - (int) ($_SESSION['last_seen'] ?? 0) > self::IDLE_TIMEOUT) {
            self::destroy();
            return null;
        }

        $_SESSION['last_seen'] = time();

        // Release the session lock now. Without this, a slow code check or AI call would freeze every other
        // request from the same browser until it finished. (login() and destroy() reopen the session themselves.)
        session_write_close();

        return (int) $id;
    }

    /** Log a user in. A fresh session id prevents session fixation. */
    public static function login(int $userId): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['last_seen'] = time();
    }

    public static function destroy(): void
    {
        self::start();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'],
            ]);
        }

        session_destroy();
    }
}