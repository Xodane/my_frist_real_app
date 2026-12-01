<?php
session_start();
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

$parent_id = (int) $parent['id'];

$messages = [];
try {
    $stmt = $conn->prepare("
        SELECT * FROM message_history
        WHERE parent_id = ?
        ORDER BY created_at DESC
        LIMIT 100
    ");
    $stmt->execute([$parent_id]);
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { /* silently ignore */ }

$type_icons = [
    'attendance' => 'fa-clipboard-user',
    'finance'    => 'fa-money-bill-wave',
    'exam'       => 'fa-file-signature',
    'emergency'  => 'fa-triangle-exclamation',
    'all'        => 'fa-bullhorn',
    'individual' => 'fa-envelope',
    'selected'   => 'fa-envelope',
];

function par_time_ago($datetime) {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)    return 'الآن';
    if ($diff < 3600)  return floor($diff / 60) . ' دقيقة مضت';
    if ($diff < 86400) return floor($diff / 3600) . ' ساعة مضت';
    return floor($diff / 86400) . ' يوم مضى';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>الإشعارات والرسائل | Alkhalil System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="../assets/css/parent-portal.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>

<?php include('../includes/sidebar_parent.php'); ?>

<div class="main-content par-page">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>الإشعارات والرسائل</h2>
        <div class="header-right">
            <div class="profile"><i class="fas fa-user"></i><span><?= htmlspecialchars($_SESSION['username']) ?></span></div>
        </div>
    </header>

    <div class="par-card">
        <h3 style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
            <span><i class="fas fa-bell" style="color:var(--par-gold)"></i> الرسائل الواردة من المعهد</span>
            <?php if (!empty($messages) && $__unread_count > 0): ?>
                <button type="button" id="markAllReadBtn" onclick="parMarkAllRead()"
                    style="background:#f3f4f6;border:none;color:#334155;font-size:12.5px;font-weight:600;padding:8px 14px;border-radius:10px;cursor:pointer;">
                    <i class="fas fa-check-double"></i> تعليم الكل كمقروء
                </button>
            <?php endif; ?>
        </h3>
        <?php if (empty($messages)): ?>
            <div class="par-empty"><i class="fas fa-inbox"></i>لا توجد رسائل أو إشعارات مسجلة حتى الآن.</div>
        <?php else: ?>
            <?php foreach ($messages as $msg): ?>
            <div class="par-msg-item" id="msg-<?= (int)$msg['id'] ?>" style="<?= !$msg['is_read'] ? 'background:#f0fdf4;border-radius:12px;padding:14px 12px;cursor:pointer;' : 'cursor:pointer;' ?>"
                 onclick="parMarkRead(<?= (int)$msg['id'] ?>, this)">
                <div class="par-msg-icon">
                    <i class="fas <?= $type_icons[$msg['message_type']] ?? 'fa-envelope' ?>"></i>
                </div>
                <div class="par-msg-body" style="flex:1;">
                    <p>
                        <?php if (!$msg['is_read']): ?>
                            <span style="display:inline-block;width:8px;height:8px;background:#ef4444;border-radius:50%;margin-left:6px;"></span>
                        <?php endif; ?>
                        <?= nl2br(htmlspecialchars($msg['message_body'])) ?>
                    </p>
                    <span><?= par_time_ago($msg['created_at']) ?> &middot; <?= htmlspecialchars($msg['created_at']) ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</div>

<script>
function parMarkRead(id, el) {
    if (el.dataset.read === '1') return;
    el.dataset.read = '1';
    el.style.background = 'transparent';
    const dot = el.querySelector('span[style*="border-radius:50%"]');
    if (dot) dot.remove();

    const fd = new FormData();
    fd.append('action', 'mark_read');
    fd.append('message_id', id);
    fetch('ajax.php', { method: 'POST', body: fd }).catch(() => {});
}

function parMarkAllRead() {
    const fd = new FormData();
    fd.append('action', 'mark_all_read');
    fetch('ajax.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(() => {
            document.querySelectorAll('.par-msg-item').forEach(el => {
                el.style.background = 'transparent';
                const dot = el.querySelector('span[style*="border-radius:50%"]');
                if (dot) dot.remove();
            });
            const btn = document.getElementById('markAllReadBtn');
            if (btn) btn.remove();
        });
}
</script>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>
