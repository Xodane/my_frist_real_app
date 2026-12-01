<?php
// =========================================
// Authentication & Authorization
// Al-Khalil System
// =========================================

// Central session setup must run before any page output.
require_once __DIR__ . '/session_bootstrap.php';

// Security headers for pages protected by this file.
if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

// Shared CSRF helpers. Every state-changing POST handler must call csrf_check().
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="'
            . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
    }
}

if (!function_exists('csrf_check')) {
    function csrf_check(): bool
    {
        return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
            && is_string($_POST['csrf_token'])
            && is_string($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
    }
}

// Require a valid logged-in session.
if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
    $_SESSION = [];

    $currentFolder = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $relativePrefix = in_array($currentFolder, ['admin', 'teacher', 'parent'], true)
        ? '../'
        : '';

    header('Location: ' . $relativePrefix . 'login.php');
    exit;
}

// Only roles that have an implemented portal are allowed through this gate.
$roleHomes = [
    'admin' => 'admin/dashboard.php',
    'teacher' => 'teacher/dashboard.php',
    'parent' => 'parent/dashboard.php',
];

$role = (string) $_SESSION['role'];
if (!isset($roleHomes[$role])) {
    $_SESSION = [];

    $currentFolder = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $relativePrefix = in_array($currentFolder, ['admin', 'teacher', 'parent'], true)
        ? '../'
        : '';

    header('Location: ' . $relativePrefix . 'login.php');
    exit;
}

// Enforce portal boundaries. Fail closed if the role does not match the folder.
$currentFolder = basename(dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$allowedRolesByFolder = [
    'admin' => 'admin',
    'teacher' => 'teacher',
    'parent' => 'parent',
];

if (isset($allowedRolesByFolder[$currentFolder])
    && $role !== $allowedRolesByFolder[$currentFolder]) {
    header('Location: ../' . $roleHomes[$role]);
    exit;
}

// Global CSRF enforcement + automatic token injection (shared with auth-less endpoints).
require_once __DIR__ . '/csrf_guard.php';
