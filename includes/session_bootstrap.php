<?php
/**
 * Central session bootstrap for Al-Khalil System.
 * Must be included before any output and before any direct session_start().
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    // Session hardening: configure these before session_start().
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    // Trust the direct HTTPS indicators. Do not trust X-Forwarded-Proto
    // unless the application is behind a specifically trusted proxy.
    $isHttps = isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && strtolower((string) $_SERVER['HTTPS']) !== 'off';

    if (!$isHttps && isset($_SERVER['SERVER_PORT'])) {
        $isHttps = (int) $_SERVER['SERVER_PORT'] === 443;
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    // Keep the idle timeout within a sensible range (5 minutes to 24 hours).
    $configuredIdle = getenv('SESSION_IDLE_SECONDS');
    $idleLimit = ($configuredIdle !== false && ctype_digit((string) $configuredIdle))
        ? (int) $configuredIdle
        : 7200;
    $idleLimit = max(300, min($idleLimit, 86400));

    ini_set('session.gc_maxlifetime', (string) $idleLimit);

    session_start();

    // Expire inactive sessions. The user must log in again after timeout.
    if (isset($_SESSION['last_activity'])
        && (time() - (int) $_SESSION['last_activity']) > $idleLimit) {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    $_SESSION['last_activity'] = time();
}
