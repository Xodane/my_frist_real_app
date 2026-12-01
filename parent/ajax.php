<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
header('Content-Type: application/json; charset=utf-8');

require_once '../db.php';
require_once '../includes/parent_functions.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'parent') {
    http_response_code(403);
    echo json_encode(['error' => 'غير مصرح.']);
    exit();
}

$parent = get_logged_in_parent($conn, (int) $_SESSION['user_id']);
if (!$parent) {
    http_response_code(403);
    echo json_encode(['error' => 'الحساب غير مرتبط بولي أمر.']);
    exit();
}

$parent_id = (int) $parent['id'];
$action = $_POST['action'] ?? '';

if ($action === 'mark_read') {

    $message_id = filter_input(INPUT_POST, 'message_id', FILTER_VALIDATE_INT);
    if (!$message_id) {
        echo json_encode(['error' => 'معرف غير صالح.']);
        exit();
    }

    // Amni: hubi in fariintan run ahaantii ka tirsan tahay waalidkan
    // ka hor intaanan wax isbeddel ku samayn.
    $stmt = $conn->prepare("UPDATE message_history SET is_read = 1, read_at = NOW() WHERE id = ? AND parent_id = ? AND is_read = 0");
    $stmt->execute([$message_id, $parent_id]);

    echo json_encode(['success' => true]);

} elseif ($action === 'mark_all_read') {

    $stmt = $conn->prepare("UPDATE message_history SET is_read = 1, read_at = NOW() WHERE parent_id = ? AND is_read = 0");
    $stmt->execute([$parent_id]);

    echo json_encode(['success' => true, 'updated' => $stmt->rowCount()]);

} else {
    echo json_encode(['error' => 'إجراء غير معروف.']);
}
