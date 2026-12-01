<?php
/**
 * Read-only live database smoke test for Al-Khalil System.
 * Run from the application root: php tests/phase2/live_db_smoke.php
 * This script never inserts, updates, deletes, or changes schema.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$configPath = $root . DIRECTORY_SEPARATOR . 'db_config.php';

$checks = 0;
$passed = 0;
$failed = 0;
$blocked = false;

function reportCheck(bool $ok, string $label, string $detail = ''): void {
    global $checks, $passed, $failed;
    $checks++;
    if ($ok) {
        $passed++;
        echo "PASS - {$label}" . ($detail !== '' ? " ({$detail})" : '') . PHP_EOL;
    } else {
        $failed++;
        echo "FAIL - {$label}" . ($detail !== '' ? " ({$detail})" : '') . PHP_EOL;
    }
}

if (!is_file($configPath)) {
    echo "BLOCKED - db_config.php was not found." . PHP_EOL;
    echo "Copy db_config.example.php to db_config.php, configure the local database credentials, then rerun." . PHP_EOL;
    exit(2);
}

try {
    require $configPath;
    if (!isset($host, $dbname, $username, $password) || !is_string($host) || !is_string($dbname) || !is_string($username) || !is_string($password)) {
        echo 'BLOCKED - db_config.php must define $host, $dbname, $username, and $password values.' . PHP_EOL;
        exit(2);
    }

    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (Throwable $e) {
    echo "FAIL - MySQL connection (check MySQL is running, db_config.php credentials, and PDO MySQL extension)." . PHP_EOL;
    echo "Details: " . (string)$e->getCode() . PHP_EOL;
    exit(1);
}

try {
    $meta = $pdo->query('SELECT DATABASE() AS db_name, VERSION() AS server_version, @@collation_connection AS connection_collation')->fetch();
    reportCheck(is_array($meta) && !empty($meta['db_name']), 'Database connection established',
        is_array($meta) ? 'database=' . $meta['db_name'] . '; server=' . $meta['server_version'] . '; connection collation=' . $meta['connection_collation'] : 'metadata unavailable');
    reportCheck((int)$pdo->query('SELECT 1')->fetchColumn() === 1, 'Basic SELECT query works');

    $stmt = $pdo->prepare('SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
    $stmt->execute();
    $found = [];
    foreach ($stmt->fetchAll() as $row) {
        $found[(string)$row['TABLE_NAME']] = (string)$row['TABLE_TYPE'];
    }

    $required = [
        'users' => 'BASE TABLE',
        'students' => 'BASE TABLE',
        'classes' => 'BASE TABLE',
        'parents' => 'BASE TABLE',
        'teachers' => 'BASE TABLE',
        'attendance' => 'BASE TABLE',
        'payments' => 'BASE TABLE',
        'expenses' => 'BASE TABLE',
        'exam_templates' => 'BASE TABLE',
        'exam_sessions' => 'BASE TABLE',
        'exam_student_attempts' => 'BASE TABLE',
        'exam_evaluations' => 'BASE TABLE',
        'exam_final_results' => 'VIEW',
    ];
    foreach ($required as $table => $expectedType) {
        $actualType = $found[$table] ?? null;
        reportCheck($actualType === $expectedType, "Required database object: {$table}",
            $actualType === null ? 'missing' : 'type=' . $actualType . '; expected=' . $expectedType);
    }

    $columnsStmt = $pdo->prepare('SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $columnsStmt->execute(['expenses']);
    $expenseColumns = [];
    foreach ($columnsStmt->fetchAll() as $row) {
        $expenseColumns[(string)$row['COLUMN_NAME']] = strtolower((string)$row['DATA_TYPE']);
    }
    reportCheck(isset($expenseColumns['recorded_by']), 'expenses.recorded_by exists');
    reportCheck(isset($expenseColumns['recorded_by']) && in_array($expenseColumns['recorded_by'], ['tinyint','smallint','mediumint','int','integer','bigint'], true),
        'expenses.recorded_by uses an integer user ID', $expenseColumns['recorded_by'] ?? 'column missing');

    $userColumnsStmt = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $userColumnsStmt->execute(['users']);
    $userColumns = array_map(static fn(array $row): string => (string)$row['COLUMN_NAME'], $userColumnsStmt->fetchAll());
    reportCheck(in_array('failed_attempts', $userColumns, true), 'users.failed_attempts exists');
    reportCheck(in_array('locked_until', $userColumns, true), 'users.locked_until exists');

    if (($found['exam_final_results'] ?? null) === 'VIEW') {
        try {
            $pdo->query('SELECT * FROM exam_final_results LIMIT 0');
            reportCheck(true, 'exam_final_results view can execute');
        } catch (Throwable $e) {
            reportCheck(false, 'exam_final_results view can execute', 'view definition or source tables may be inconsistent');
        }
    } else {
        reportCheck(false, 'exam_final_results view can execute', 'view missing; import or update the correct schema in a staging database');
    }
} catch (Throwable $e) {
    reportCheck(false, 'Database metadata/query check', 'SQLSTATE/code=' . (string)$e->getCode());
}

echo PHP_EOL . "Live DB smoke results: {$passed}/{$checks} passed; {$failed} failed." . PHP_EOL;
echo "Safety: read-only checks only; no INSERT, UPDATE, DELETE, or schema changes were executed." . PHP_EOL;
exit($failed === 0 ? 0 : 1);
