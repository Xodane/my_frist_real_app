<?php
/* ==========================================================
   CHANGE PASSWORD — Teacher self-service
   Only touches users.password (+ users.updated_at).
   Nothing else about the account can be modified from here.
   ========================================================== */

require_once '../includes/auth.php';
require_once '../db.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SESSION['role'] ?? '') !== 'teacher') {
    echo json_encode(['success' => false, 'message' => 'غير مصرح لك بهذا الإجراء.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'طلب غير صالح.']);
    exit();
}

$user_id          = $_SESSION['user_id'];
$current_password = $_POST['current_password'] ?? '';
$new_password     = $_POST['new_password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';

if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
    echo json_encode(['success' => false, 'message' => 'يرجى تعبئة جميع الحقول.']);
    exit();
}

if ($new_password !== $confirm_password) {
    echo json_encode(['success' => false, 'message' => 'كلمة المرور الجديدة وتأكيدها غير متطابقين.']);
    exit();
}

// Strength check: at least 8 chars, one letter, one number
if (strlen($new_password) < 8 || !preg_match('/[A-Za-z]/', $new_password) || !preg_match('/[0-9]/', $new_password)) {
    echo json_encode(['success' => false, 'message' => 'كلمة المرور يجب أن تحتوي على 8 أحرف على الأقل، وتشمل حرفًا ورقمًا.']);
    exit();
}

try {
    $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify($current_password, $user['password'])) {
        echo json_encode(['success' => false, 'message' => 'كلمة المرور الحالية غير صحيحة.']);
        exit();
    }

    $new_hash = password_hash($new_password, PASSWORD_DEFAULT);

    $update = $conn->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
    $update->execute([$new_hash, $user_id]);

    echo json_encode(['success' => true, 'message' => 'تم تغيير كلمة المرور بنجاح.']);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'خطأ في قاعدة البيانات، حاول لاحقًا.']);
}