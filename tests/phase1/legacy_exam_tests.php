<?php
/**
 * Phase 1 automated tests for Al-Khalil.
 * No external test framework or database server required.
 * Run: php tests/phase1/run_tests.php
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/exam_functions.php';

$tests = 0;
$failures = [];

function check(bool $condition, string $name, string $message = ''): void {
    global $tests, $failures;
    $tests++;
    if (!$condition) {
        $failures[] = $name . ($message !== '' ? ': ' . $message : '');
        echo "FAIL - {$name}" . ($message !== '' ? " — {$message}" : '') . PHP_EOL;
    } else {
        echo "PASS - {$name}" . PHP_EOL;
    }
}

function same(mixed $expected, mixed $actual): bool {
    return $expected === $actual;
}

// 1) Empty evaluation list must not publish a final result.
$r = examCalculateFinalResult([], 1, 105.0);
check($r['status'] === 'pending' && $r['final_score'] === null && $r['percentage'] === null,
    'No evaluations remain pending');

// 2) Completed evaluation count below required count must not publish score/percentage.
$r = examCalculateFinalResult([
    ['status' => 'completed', 'final_individual_score' => 95.75, 'lajna_user_id' => 1],
    ['status' => 'in_progress', 'final_individual_score' => 99.00, 'lajna_user_id' => 2],
], 2, 105.0);
check($r['status'] === 'pending' && $r['final_score'] === null && $r['percentage'] === null
    && $r['completed_lajna'] === 1, 'Incomplete committee remains pending');

// 3) Average keeps decimal precision and normalized percentage when bonus is enabled.
$r = examCalculateFinalResult([
    ['status' => 'completed', 'final_individual_score' => 95.75, 'lajna_user_id' => 1, 'lajna_name' => 'A'],
    ['status' => 'completed', 'final_individual_score' => 96.25, 'lajna_user_id' => 2, 'lajna_name' => 'B'],
], 2, 105.0);
check($r['status'] === 'completed' && same(96.0, $r['final_score']), 'Committee average is rounded to two decimals');
check(same(91.43, $r['percentage']), 'Bonus maximum normalizes percentage');
check($r['decision'] === 'passed' && $r['grade'] === 'ممتاز', 'High normalized percentage receives expected decision and grade');

// 4) Boundary at 50% must pass; just below 50% must fail.
$rPass = examCalculateFinalResult([
    ['status' => 'completed', 'final_individual_score' => 52.50],
], 1, 105.0);
$rFail = examCalculateFinalResult([
    ['status' => 'completed', 'final_individual_score' => 52.49],
], 1, 105.0);
check(same(50.0, $rPass['percentage']) && $rPass['decision'] === 'passed' && $rPass['grade'] === 'مقبول',
    'Exactly 50 percent passes');
check(same(49.99, $rFail['percentage']) && $rFail['decision'] === 'failed' && $rFail['grade'] === 'راسب',
    'Below 50 percent fails');

// 5) Draft evaluations are ignored in the completed-score average.
$r = examCalculateFinalResult([
    ['status' => 'completed', 'final_individual_score' => 90.0],
    ['status' => 'draft', 'final_individual_score' => 10.0],
], 1, 100.0);
check(same(90.0, $r['final_score']) && same(90.0, $r['percentage']), 'Non-completed evaluation is excluded');

// 6) Mock PDO to ensure optional result filters bind exactly the correct parameters.
class Phase1FakePDO extends PDO {
    public array $prepared = [];
    public array $statements = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->prepared[] = $query;
        $statement = new Phase1FakeStatement($query);
        $this->statements[] = $statement;
        return $statement;
    }
}

class Phase1FakeStatement extends PDOStatement {
    private string $sql;
    private ?array $params = null;
    public function __construct(string $sql) { $this->sql = $sql; }
    public function execute(?array $params = null): bool { $this->params = $params ?? []; return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        if (str_contains($this->sql, 'FROM exam_student_attempts sa')) {
            return [[
                'attempt_id' => 7, 'student_id' => 11, 'student_name' => 'Demo Student',
                'student_code' => 'DEMO-001', 'class_name' => 'Demo Class', 'exam_type_name' => 'Demo Exam',
                'session_id' => 3, 'has_husnul_adaa' => 1, 'husnul_adaa_max_score' => 5,
                'required_lajna_count' => 1, 'exam_date' => '2026-10-28',
            ]];
        }
        return [['status' => 'completed', 'final_individual_score' => 95.75, 'lajna_user_id' => 1, 'lajna_name' => 'Demo evaluator']];
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
    public function fetchColumn(int $column = 0): mixed { return false; }
    public function capturedParams(): array { return $this->params ?? []; }
}

$fakeDb = new Phase1FakePDO();
$filtered = examGetResultsList($fakeDb, [
    'search' => 'Demo', 'class_id' => 12, 'student_id' => 11, 'template_id' => 5,
    'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
]);
$mainSql = $fakeDb->prepared[0] ?? '';
// This query should have 7 placeholders: search has 1? It uses one in current result query (student name only).
$expectedParams = ['%Demo%', 12, 11, 5, '2026-01-01', '2026-12-31'];
$placeholderCount = substr_count($mainSql, '?');
$mainParams = $fakeDb->statements[0]->capturedParams() ?? [];
check($placeholderCount === count($expectedParams), 'Result-list SQL placeholder count matches optional filters',
    "placeholders={$placeholderCount}, expected=" . count($expectedParams));
check($mainParams === $expectedParams, 'Result-list filter values bind in correct order',
    'captured=' . json_encode($mainParams));
// A fake statement returns a sample row and an evaluation so the result calculation path runs.
check(count($filtered) === 1 && same('completed', $filtered[0]['status']), 'Result-list filter path reaches result calculation');

// 7) Static guard for the recorded-by migration's collation normalization.
$root = dirname(__DIR__, 2);
$migrationPath = $root . '/sql/upgrade_release_fixes.sql';
$migration = is_file($migrationPath) ? file_get_contents($migrationPath) : '';
check(is_string($migration) && str_contains($migration, 'COLLATE utf8mb4_unicode_ci'),
    'Upgrade migration explicitly normalizes collation for username mapping',
    'the migration should use matching collations in the username JOIN');

$passed = $tests - count($failures);
echo PHP_EOL . "Results: {$passed}/{$tests} passed; " . count($failures) . " failed." . PHP_EOL;
if ($failures) exit(1);
exit(0);
