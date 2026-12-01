<?php
// Secure logout: only accept POST requests carrying a valid CSRF token.
require_once __DIR__ . '/includes/csrf.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Habka codsiga lama oggola. Fadlan isticmaal batoonka ka bixitaanka.');
}

if (!csrf_check()) {
    http_response_code(403);
    exit('Codsiga ka bixitaanka ma ansaxayo. Dib u cusbooneysii bogga oo isku day mar kale.');
}

// Clear session data before destroying the session.
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'] ?: '/',
        'domain' => $params['domain'],
        'secure' => (bool) $params['secure'],
        'httponly' => (bool) $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}

session_destroy();
header('Location: login.php');
exit;
