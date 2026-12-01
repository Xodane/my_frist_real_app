<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
require_once('../db.php');
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id']) || (($_SESSION['role'] ?? '') !== 'admin')) {
    http_response_code(403);
    echo json_encode(['error' => 'غير مصرح']);
    exit();
}

$parent_id = intval($_GET['parent_id'] ?? 0);
$month     = $_GET['month'] ?? null;

if ($parent_id <= 0) {
    echo json_encode(['error' => 'ولي الأمر غير صالح']);
    exit();
}

try {
    if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $stmt = $conn->prepare("
            SELECT receipt_number, amount, payment_method, payment_month, payment_date, status, notes
            FROM payments
            WHERE parent_id = ? AND payment_month = ?
            ORDER BY id DESC
        ");
        $stmt->execute([$parent_id, $month]);
    } else {
        $stmt = $conn->prepare("
            SELECT receipt_number, amount, payment_method, payment_month, payment_date, status, notes
            FROM payments
            WHERE parent_id = ?
            ORDER BY id DESC
            LIMIT 30
        ");
        $stmt->execute([$parent_id]);
    }

    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'خطأ في قاعدة البيانات']);
}