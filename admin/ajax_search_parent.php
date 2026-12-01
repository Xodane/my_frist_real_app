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

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) {
    echo json_encode([]);
    exit();
}

try {
    $like = '%' . $q . '%';

    $stmt = $conn->prepare("
        SELECT DISTINCT p.id, p.parent_code, p.full_name, p.phone
        FROM parents p
        LEFT JOIN students s ON s.parent_id = p.id
        WHERE p.full_name LIKE ?
           OR p.parent_code LIKE ?
           OR p.phone LIKE ?
           OR p.phone2 LIKE ?
           OR s.full_name LIKE ?
        ORDER BY p.full_name ASC
        LIMIT 10
    ");
    $stmt->execute([$like, $like, $like, $like, $like]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($results);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'خطأ في قاعدة البيانات']);
}