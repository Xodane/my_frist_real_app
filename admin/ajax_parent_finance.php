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
$month     = $_GET['month'] ?? date('Y-m');

if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}

if ($parent_id <= 0) {
    echo json_encode(['error' => 'ولي الأمر غير صالح']);
    exit();
}

try {
    // Parent + active contract (Contract is the single source of truth for fees)
    $stmt = $conn->prepare("
        SELECT p.id AS parent_id, p.parent_code, p.full_name, p.phone, p.status AS parent_status,
               c.id AS contract_id, c.education_fee, c.transport_fee, c.lunch_fee, c.total_fee
        FROM parents p
        INNER JOIN contracts c ON c.parent_id = p.id
        WHERE p.id = ?
        ORDER BY c.id DESC
        LIMIT 1
    ");
    $stmt->execute([$parent_id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$data) {
        echo json_encode(['error' => 'لا يوجد اتفاق مالي (Contract) نشط لولي الأمر هذا.']);
        exit();
    }

    // Children count
    $sc = $conn->prepare("SELECT COUNT(*) FROM students WHERE parent_id = ? AND status = 'active'");
    $sc->execute([$parent_id]);
    $data['children_count'] = (int) $sc->fetchColumn();

    // Amount already paid for this month
    $pp = $conn->prepare("
        SELECT COALESCE(SUM(amount),0) FROM payments
        WHERE parent_id = ? AND payment_month = ? AND status = 'completed'
    ");
    $pp->execute([$parent_id, $month]);
    $paid = (float) $pp->fetchColumn();

    $data['paid_amount']       = $paid;
    $data['remaining_balance'] = max(0, round($data['total_fee'] - $paid, 2));
    $data['month']             = $month;

    echo json_encode($data);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'خطأ في قاعدة البيانات']);
}