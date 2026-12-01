<?php
session_start();

require_once __DIR__ . '/../includes/csrf.php';
require_once('../db.php');
require_once '../includes/auth.php';

/* ============================================================
   الأمان: التحقق من تسجيل الدخول والـ Role + CSRF Token + Headers
   ============================================================ */
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: ../login.php");
    exit();
}

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../dashboard.php");
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$sql = "
    SELECT 
        u.id,
        u.full_name,
        u.username,
        u.role,
        u.status,
        u.created_at,
        COALESCE(t.teacher_code, s.staff_code, pr.parent_code) AS user_code,
        COALESCE(t.phone, s.phone, pr.phone) AS phone,
        COALESCE(t.image, s.image) AS image
    FROM users u
    LEFT JOIN teachers t ON u.id = t.user_id
    LEFT JOIN staff_details s ON u.id = s.user_id
    LEFT JOIN parents pr ON u.id = pr.user_id
    ORDER BY u.created_at DESC
";

try {
    $stmt = $conn->query($sql);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Error fetching users list: " . $e->getMessage());
    $users = [];
}

$roleLabels = [
    'admin'        => 'مدير',
    'teacher'      => 'معلم',
    'accountant'   => 'محاسب',
    'receptionist' => 'استقبال',
    'parent'       => 'ولي أمر'
];

$roleColors = [
    'admin'        => '#0A192F',
    'teacher'      => '#10B981',
    'accountant'   => '#FBBF24',
    'receptionist' => '#3B82F6',
    'parent'       => '#8B5CF6'
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>قائمة المستخدمين - معهد الخليل</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-top: 25px; flex-wrap: wrap; gap: 15px; }
        .page-header h2 { color: var(--primary); font-size: 22px; }
        .btn-add { background: var(--secondary); color: white; border: none; padding: 12px 25px; border-radius: 12px; font-size: 14px; font-weight: 600; cursor: pointer; text-decoration: none; display: flex; align-items: center; gap: 8px; transition: .3s; }
        .btn-add:hover { opacity: .9; transform: translateY(-2px); }
        .table-container { background: white; border-radius: 18px; padding: 25px; margin-top: 20px; box-shadow: 0 5px 20px rgba(0,0,0,.06); overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 800px; }
        thead th { text-align: right; padding: 14px 12px; color: var(--gray); font-size: 13px; font-weight: 600; border-bottom: 2px solid #f3f4f6; white-space: nowrap; }
        tbody td { padding: 14px 12px; font-size: 14px; color: #334155; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
        tbody tr { transition: 0.2s; }
        tbody tr:hover { background: #f8fafc; }
        .user-cell { display: flex; align-items: center; gap: 12px; }
        .user-avatar { width: 42px; height: 42px; border-radius: 50%; object-fit: cover; background: #e2e8f0; display: flex; align-items: center; justify-content: center; color: var(--gray); flex-shrink: 0; border: 2px solid #f1f5f9; }
        .user-avatar img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
        .user-name { font-weight: 600; color: var(--primary); }
        .user-username { font-size: 12px; color: var(--gray); }
        .role-badge { padding: 5px 12px; border-radius: 8px; font-size: 12px; font-weight: 600; color: white; display: inline-block; white-space: nowrap; }
        .status-badge { padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
        .status-badge.active { background: #d1fae5; color: #065f46; }
        .status-badge.inactive { background: #fee2e2; color: #991b1b; }
        .status-dot { width: 8px; height: 8px; border-radius: 50%; }
        .status-badge.active .status-dot { background: #10B981; }
        .status-badge.inactive .status-dot { background: #ef4444; }
        .actions-cell { display: flex; gap: 8px; }
        .action-btn { width: 36px; height: 36px; border-radius: 10px; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 14px; text-decoration: none; transition: .3s; }
        .action-btn.view { background: #dbeafe; color: #1d4ed8; }
        .action-btn.edit { background: #fef3c7; color: #b45309; }
        .action-btn.toggle-on { background: #fee2e2; color: #ef4444; }
        .action-btn.toggle-off { background: #d1fae5; color: #10B981; }
        .action-btn:hover { transform: translateY(-2px); opacity: .85; }
        .action-btn.loading { opacity: .5; pointer-events: none; }
        .empty-state { text-align: center; padding: 50px 20px; color: var(--gray); }
        .empty-state i { font-size: 50px; margin-bottom: 15px; opacity: .4; }
        .toast { position: fixed; bottom: 25px; left: 25px; padding: 15px 25px; border-radius: 12px; color: white; font-size: 14px; font-weight: 600; box-shadow: 0 10px 30px rgba(0,0,0,.15); display: none; z-index: 9999; align-items: center; gap: 10px; }
        .toast.show { display: flex; }
        .toast.success { background: #10B981; }
        .toast.error { background: #ef4444; }
        .code-text { font-family: monospace; font-weight: 600; color: var(--primary); background: #f3f4f6; padding: 4px 10px; border-radius: 6px; font-size: 12px; }
    </style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>قائمة المستخدمين....</h2>
        <!--<div class="search-box">
            <i class="fas fa-search"></i>
            <input type="text" id="searchInput" placeholder="ابحث بالاسم أو الكود...">
        </div>-->
        <div class="profile-wrapper">
            <div class="profile" id="profileBtn">
                <i class="fas fa-user"></i>
                <span><?php echo htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8'); ?></span>
                <i class="fas fa-chevron-down"></i>
            </div>
            <div class="profile-menu" id="profileMenu">
                <form method="post" action="../logout.php" style="display:inline;margin:0;padding:0;">
    <?= csrf_field(); ?>
    <button type="submit" style="all:unset;display:inline-flex;align-items:center;gap:8px;width:100%;box-sizing:border-box;cursor:pointer;color:inherit;font:inherit;text-align:inherit;">
<i class="fas fa-sign-out-alt"></i> تسجيل الخروج
    </button>
</form>
            </div>
        </div>
    </header>

    <div class="page-header">
        <h2><i class="fas fa-users"></i> قائمة المستخدمين (<?php echo count($users); ?>)</h2>
        <a href="add_user.php" class="btn-add"><i class="fas fa-user-plus"></i> إضافة مستخدم جديد</a>
    </div>

    <div class="table-container">
        <?php if (count($users) === 0): ?>
            <div class="empty-state">
                <i class="fas fa-users-slash"></i>
                <p>لا يوجد أي مستخدم مسجل حتى الآن</p>
            </div>
        <?php else: ?>
            <table id="usersTable">
                <thead>
                    <tr>
                        <th>المستخدم</th>
                        <th>الكود</th>
                        <th>الدور</th>
                        <th>رقم الهاتف</th>
                        <th>تاريخ الإضافة</th>
                        <th>الحالة</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr data-row-id="<?php echo (int)$user['id']; ?>">
                            <td>
                                <div class="user-cell">
                                    <div class="user-avatar">
                                        <?php if (!empty($user['image']) && file_exists('../uploads/' . basename($user['image']))): ?>
                                            <img src="../uploads/<?php echo htmlspecialchars(basename($user['image']), ENT_QUOTES, 'UTF-8'); ?>" alt="">
                                        <?php else: ?>
                                            <i class="fas fa-user"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div class="user-name"><?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div class="user-username">@<?php echo htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="code-text"><?php echo htmlspecialchars($user['user_code'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></span></td>
                            <td>
                                <span class="role-badge" style="background:<?php echo htmlspecialchars($roleColors[$user['role']] ?? '#94A3B8', ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($roleLabels[$user['role']] ?? $user['role'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($user['phone'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo date('Y-m-d', strtotime($user['created_at'])); ?></td>
                            <td>
                                <span class="status-badge <?php echo htmlspecialchars($user['status'], ENT_QUOTES, 'UTF-8'); ?>" id="statusBadge-<?php echo (int)$user['id']; ?>">
                                    <span class="status-dot"></span>
                                    <?php echo $user['status'] === 'active' ? 'مفعّل' : 'معطّل'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions-cell">
                                    <a href="user_profile.php?id=<?php echo (int)$user['id']; ?>" class="action-btn view" title="عرض كامل البيانات">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="edit_user.php?id=<?php echo (int)$user['id']; ?>" class="action-btn edit" title="تعديل">
                                        <i class="fas fa-pen"></i>
                                    </a>
                                    <button class="action-btn <?php echo $user['status'] === 'active' ? 'toggle-on' : 'toggle-off'; ?>"
                                        title="<?php echo $user['status'] === 'active' ? 'تعطيل' : 'تفعيل'; ?>"
                                        onclick="toggleStatus(<?php echo (int)$user['id']; ?>, this)"
                                        id="toggleBtn-<?php echo (int)$user['id']; ?>">
                                        <i class="fas fa-<?php echo $user['status'] === 'active' ? 'toggle-on' : 'toggle-off'; ?>"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<div class="toast" id="toast">
    <i class="fas fa-check-circle" id="toastIcon"></i>
    <span id="toastMessage"></span>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
    // CSRF token pass JS
    const csrfToken = "<?php echo $_SESSION['csrf_token']; ?>";

    function toggleStatus(userId, btnEl) {
        if (!confirm('هل أنت متأكد من تغيير حالة هذا المستخدم؟')) return;
        btnEl.classList.add('loading');
        const formData = new FormData();
        formData.append('user_id', userId);
        formData.append('csrf_token', csrfToken);

        fetch('toggle_status.php', { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            btnEl.classList.remove('loading');
            if (data.success) {
                const newStatus = data.new_status;
                const badge = document.getElementById('statusBadge-' + userId);
                badge.className = 'status-badge ' + newStatus;
                badge.innerHTML = '<span class="status-dot"></span> ' + (newStatus === 'active' ? 'مفعّل' : 'معطّل');

                if (newStatus === 'active') {
                    btnEl.className = 'action-btn toggle-on';
                    btnEl.title = 'تعطيل';
                    btnEl.innerHTML = '<i class="fas fa-toggle-on"></i>';
                } else {
                    btnEl.className = 'action-btn toggle-off';
                    btnEl.title = 'تفعيل';
                    btnEl.innerHTML = '<i class="fas fa-toggle-off"></i>';
                }
                showToast(data.message, 'success');
            } else {
                showToast(data.message || 'حدث خطأ ما', 'error');
            }
        })
        .catch(err => {
            btnEl.classList.remove('loading');
            showToast('تعذر الاتصال بالخادم', 'error');
        });
    }

    function showToast(message, type) {
        const toast = document.getElementById('toast');
        const toastIcon = document.getElementById('toastIcon');
        const toastMessage = document.getElementById('toastMessage');
        toast.className = 'toast show ' + type;
        toastIcon.className = type === 'success' ? 'fas fa-check-circle' : 'fas fa-exclamation-circle';
        toastMessage.textContent = message;
        setTimeout(() => { toast.classList.remove('show'); }, 3000);
    }

    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('keyup', function(){
            const filter = this.value.trim().toLowerCase();
            const rows = document.querySelectorAll('#usersTable tbody tr');
            rows.forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(filter) ? '' : 'none';
            });
        });
    }
</script>
</body>
</html>