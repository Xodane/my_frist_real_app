<?php
declare(strict_types=1);

// Run this in a separate PHP process so session/auth state doesn't leak across test groups.
session_id('akl-' . bin2hex(random_bytes(8)));
session_start();
$_SESSION['user_id'] = 1;
$_SESSION['role'] = 'admin';
$_SERVER['PHP_SELF'] = '/tests/phase1/test_security_helpers.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

$tests = 0;
$failures = 0;
$check = static function (bool $condition, string $name) use (&$tests, &$failures): void {
    $tests++;
    if ($condition) {
        echo "PASS - {$name}" . PHP_EOL;
    } else {
        $failures++;
        echo "FAIL - {$name}" . PHP_EOL;
    }
};

$token = csrf_token();
$check(strlen($token) === 64 && ctype_xdigit($token), 'CSRF token is 32 random bytes encoded as hex');
$check(str_contains(csrf_field(), 'name="csrf_token"'), 'CSRF form field is generated');
$_POST = ['csrf_token' => $token];
$check(csrf_check(), 'Correct CSRF token is accepted');
$_POST = ['csrf_token' => str_repeat('0', 64)];
$check(!csrf_check(), 'Incorrect CSRF token is rejected');
$_POST = [];
$check(!csrf_check(), 'Missing CSRF token is rejected');

session_destroy();
echo "Security helper tests: " . ($tests - $failures) . "/{$tests} passed; {$failures} failed." . PHP_EOL;
exit($failures === 0 ? 0 : 1);
