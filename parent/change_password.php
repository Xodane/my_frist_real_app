<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/parent_functions.php';

if (($_SESSION['role'] ?? '') !== 'parent') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$parent  = get_logged_in_parent($conn, $user_id);
if (!$parent) {
    session_destroy();
    header("Location: ../login.php?error=account_not_linked");
    exit();
}

$msg = '';
$ok  = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $msg = 'انتهت صلاحية الصفحة. أعد التحميل وحاول مرة أخرى.';
    } else {
        $cur = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $con = $_POST['confirm_password'] ?? '';
        if ($cur === '' || $new === '' || $con === '') {
            $msg = 'يرجى تعبئة جميع الحقول.';
        } elseif ($new !== $con) {
            $msg = 'كلمة المرور الجديدة وتأكيدها غير متطابقين.';
        } elseif (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/[0-9]/', $new)) {
            $msg = 'كلمة المرور يجب أن تحتوي على 8 أحرف على الأقل، وتشمل حرفًا ورقمًا.';
        } else {
            try {
                $s = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
                $s->execute([$user_id]);
                $u = $s->fetch(PDO::FETCH_ASSOC);
                if (!$u || !password_verify($cur, $u['password'])) {
                    $msg = 'كلمة المرور الحالية غير صحيحة.';
                } else {
                    $conn->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?")
                         ->execute([password_hash($new, PASSWORD_DEFAULT), $user_id]);
                    $ok  = true;
                    $msg = 'تم تغيير كلمة المرور بنجاح.';
                }
            } catch (PDOException $e) {
                error_log('parent change_password: ' . $e->getMessage());
                $msg = 'خطأ في قاعدة البيانات، حاول لاحقًا.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>تغيير كلمة المرور | Alkhalil System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="../assets/css/parent-portal.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
.pw-form{max-width:460px}
.pw-form label{display:block;font-weight:700;font-size:13px;margin:14px 0 6px;color:#334155}
.pw-form input{width:100%;padding:11px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-family:inherit;font-size:14px}
.pw-form input:focus{outline:none;border-color:var(--par-blue)}
.pw-form button{margin-top:20px;padding:11px 26px;border:0;border-radius:10px;background:var(--par-blue);color:#fff;font-family:inherit;font-weight:700;cursor:pointer}
.pw-msg{padding:12px 14px;border-radius:10px;font-size:13.5px;font-weight:600;margin-bottom:6px}
.pw-msg.ok{background:#d1fae5;color:#065f46}.pw-msg.err{background:#fee2e2;color:#991b1b}
</style>
</head>
<body>
<?php include('../includes/sidebar_parent.php'); ?>
<div class="main-content par-page">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>تغيير كلمة المرور</h2>
        <div class="header-right">
            <div class="profile"><i class="fas fa-user"></i><span><?= htmlspecialchars($_SESSION['username']) ?></span></div>
        </div>
    </header>
    <div class="par-card">
        <h3><i class="fas fa-key"></i> تغيير كلمة المرور</h3>
        <?php if ($msg): ?><div class="pw-msg <?= $ok ? 'ok' : 'err' ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <form method="POST" class="pw-form" autocomplete="off">
            <?= csrf_field() ?>
            <label>كلمة المرور الحالية</label>
            <input type="password" name="current_password" required autocomplete="current-password">
            <label>كلمة المرور الجديدة (8 أحرف على الأقل، حرف ورقم)</label>
            <input type="password" name="new_password" required minlength="8" autocomplete="new-password">
            <label>تأكيد كلمة المرور الجديدة</label>
            <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
            <button type="submit"><i class="fas fa-check"></i> حفظ</button>
        </form>
    </div>
</div>
</body>
</html>
