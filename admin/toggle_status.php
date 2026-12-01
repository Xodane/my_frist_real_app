<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
require_once('../db.php');

header('Content-Type: application/json; charset=utf-8');

/* ============================================================
   الأمان: التحقق من تسجيل الدخول وأن الدور = admin
   ============================================================ */
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'غير مصرح لك بهذا الإجراء']);
    exit();
}

$userId = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;

if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'معرّف المستخدم غير صحيح']);
    exit();
}

// منع المستخدم من تعطيل حسابه الخاص
if ($userId === (int) $_SESSION['user_id']) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'لا يمكنك تعطيل حسابك الخاص']);
    exit();
}

try {
    // جلب الحالة الحالية
    $stmt = $conn->prepare("SELECT status FROM users WHERE id = :id");
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'المستخدم غير موجود']);
        exit();
    }

    // عكس الحالة
    $newStatus = ($user['status'] === 'active') ? 'inactive' : 'active';

    $conn->beginTransaction();

    // تحديث جدول users
    $updateUser = $conn->prepare("UPDATE users SET status = :status WHERE id = :id");
    $updateUser->execute([':status' => $newStatus, ':id' => $userId]);

    // تحديث الجدول الفرعي المرتبط (teachers أو staff_details) إن وجد
    $updateTeacher = $conn->prepare("UPDATE teachers SET status = :status WHERE user_id = :id");
    $updateTeacher->execute([':status' => $newStatus, ':id' => $userId]);

    $conn->commit();

    echo json_encode([
        'success'   => true,
        'new_status' => $newStatus,
        'message'   => $newStatus === 'active' ? 'تم تفعيل المستخدم بنجاح' : 'تم تعطيل المستخدم بنجاح'
    ]);

} catch (PDOException $e) {
    $conn->rollBack();
    http_response_code(500);
    error_log('[admin/toggle_status.php] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'حدث خطأ في الخادم']);
}