<?php
/**
 * Create (or reset) an administrator account from the COMMAND LINE.
 *
 *   php tools/create_admin.php
 *
 * Refuses to run from a web request. The password is asked interactively and
 * stored with bcrypt (cost 12). Use it right after importing
 * sql/alkhalil_system_schema_only.sql, or to recover a lost admin password.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../db.php';

function ask(string $label, bool $hidden = false): string {
    echo $label;
    if ($hidden && stripos(PHP_OS, 'WIN') !== 0 && function_exists('shell_exec')) {
        shell_exec('stty -echo');
        $v = trim((string) fgets(STDIN));
        shell_exec('stty echo');
        echo "\n";
        return $v;
    }
    return trim((string) fgets(STDIN));
}

$username = ask('Admin username: ');
$fullName = ask('Full name: ');
$password = ask('Password (min 10 chars, letters + digits): ', true);
$confirm  = ask('Repeat password: ', true);

if ($username === '' || $fullName === '') { exit("Username and full name are required.\n"); }
if ($password !== $confirm)               { exit("Passwords do not match.\n"); }
if (strlen($password) < 10 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
    exit("Password must be at least 10 characters and contain letters and digits.\n");
}

$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

$stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
$stmt->execute([$username]);
$existing = $stmt->fetchColumn();

if ($existing) {
    $ans = ask("User '$username' already exists. Reset its password and make it an active admin? (yes/no): ");
    if (strtolower($ans) !== 'yes') { exit("Aborted.\n"); }
    $conn->prepare("UPDATE users SET password = ?, role = 'admin', status = 'active', failed_attempts = 0, locked_until = NULL WHERE id = ?")
         ->execute([$hash, $existing]);
    echo "Admin '$username' updated.\n";
} else {
    $conn->prepare("INSERT INTO users (username, password, full_name, role, status) VALUES (?, ?, ?, 'admin', 'active')")
         ->execute([$username, $hash, $fullName]);
    echo "Admin '$username' created.\n";
}
