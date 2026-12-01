<?php
session_start();

require_once __DIR__ . '/../includes/csrf.php';
require_once '../includes/auth.php';
require_once '../db.php';

// Security check: Admins only
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../dashboard.php");
    exit();
}

$success_msg = '';
$error_msg   = '';

// --- Handle Status Toggle (Active / Inactive) — cascades to the parent's students ---
if (isset($_GET['action']) && $_GET['action'] === 'toggle_status' && isset($_GET['id'])) {
    $parent_id = intval($_GET['id']);
    try {
        $stmt = $conn->prepare("SELECT status FROM parents WHERE id = ?");
        $stmt->execute([$parent_id]);
        $currStatus = $stmt->fetchColumn();

        if ($currStatus !== false) {
            $newStatus = ($currStatus === 'active') ? 'inactive' : 'active';

            $conn->beginTransaction();

            $updateStmt = $conn->prepare("UPDATE parents SET status = ? WHERE id = ?");
            $updateStmt->execute([$newStatus, $parent_id]);

            // Cascade: switching the parent active/inactive switches all of their
            // registered students to the same status.
            $cascadeStmt = $conn->prepare("UPDATE students SET status = ? WHERE parent_id = ?");
            $cascadeStmt->execute([$newStatus, $parent_id]);

            $conn->commit();

            $success_msg = $newStatus === 'inactive'
                ? "تم تعطيل ولي الأمر، وتم تلقائياً تعطيل جميع أبنائه المسجلين."
                : "تم تفعيل ولي الأمر، وتم تلقائياً تفعيل جميع أبنائه المسجلين.";
        }
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $error_msg = "حدث خطأ أثناء تغيير الحالة: " . $e->getMessage();
    }
}

// --- Handle Delete Action ---
// A parent who still has registered students cannot be permanently deleted
// (that would orphan their students' records). Instead, the parent is simply
// switched to "inactive" (and their students cascade to inactive too).
// Only a parent with zero students can be deleted for real.
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $parent_id = intval($_GET['id']);
    try {
        $studentCountStmt = $conn->prepare("SELECT COUNT(*) FROM students WHERE parent_id = ?");
        $studentCountStmt->execute([$parent_id]);
        $studentCount = (int) $studentCountStmt->fetchColumn();

        if ($studentCount > 0) {
            // Block the hard delete — deactivate instead.
            $conn->beginTransaction();
            $conn->prepare("UPDATE parents SET status = 'inactive' WHERE id = ?")->execute([$parent_id]);
            $conn->prepare("UPDATE students SET status = 'inactive' WHERE parent_id = ?")->execute([$parent_id]);
            $conn->commit();
            $error_msg = "لا يمكن حذف ولي الأمر لأن لديه $studentCount من الأبناء المسجلين — تم تعطيله (غير نشط) هو وجميع أبنائه بدلاً من الحذف.";
        } else {
            $conn->beginTransaction();
            // Delete related contracts first
            $conn->prepare("DELETE FROM contracts WHERE parent_id = ?")->execute([$parent_id]);
            // Delete parent record
            $conn->prepare("DELETE FROM parents WHERE id = ?")->execute([$parent_id]);
            $conn->commit();
            $success_msg = "تم حذف ولي الأمر بنجاح.";
        }
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $error_msg = "حدث خطأ أثناء الحذف: " . $e->getMessage();
    }
}

$search = $_GET['search'] ?? '';

$totalParents = $conn
    ->query("SELECT COUNT(*) FROM parents")
    ->fetchColumn();

$activeParents = $conn
    ->query("SELECT COUNT(*) FROM parents WHERE status='active'")
    ->fetchColumn();

$pendingParents = $conn
    ->query("SELECT COUNT(*) FROM parents WHERE status='pending'")
    ->fetchColumn();

$inactiveParents = $conn
    ->query("SELECT COUNT(*) FROM parents WHERE status='inactive'")
    ->fetchColumn();

if ($search != '') {
    $stmt = $conn->prepare("
        SELECT * FROM parents
        WHERE full_name LIKE ?
        OR phone LIKE ?
        OR parent_code LIKE ?
        ORDER BY id DESC
    ");
    $stmt->execute(["%$search%", "%$search%", "%$search%"]);
} else {
    $stmt = $conn->query("SELECT * FROM parents ORDER BY id DESC");
}

$parents = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>قائمة أولياء الأمور - معهد الخليل</title>

<link rel="stylesheet" href="../assets/css/dashboard.css">

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
    /* ===== Stats Grid ===== */
    .stats-grid{
        display:grid;
        grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
        gap:20px;
        margin-top:25px;
    }

    .stat-card{
        background:white;
        padding:25px;
        border-radius:18px;
        text-align:center;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
        border-right:5px solid var(--secondary);
        transition:.3s;
    }

    .stat-card:hover{ transform:translateY(-4px); }

    .stat-card h3{
        font-size:32px;
        color:var(--primary);
        margin-bottom:8px;
    }

    .stat-card p{
        color:var(--gray);
        font-size:14px;
    }

    .stat-card .stat-icon{
        font-size:28px;
        color:var(--secondary);
        margin-bottom:12px;
    }

    /* ===== Page Header ===== */
    .page-header{
        display:flex;
        justify-content:space-between;
        align-items:center;
        margin-top:25px;
        flex-wrap:wrap;
        gap:15px;
    }

    .page-header h2{
        color:var(--primary);
        font-size:22px;
    }

    .btn-add{
        background:var(--secondary);
        color:white;
        text-decoration:none;
        padding:12px 25px;
        border-radius:12px;
        font-size:14px;
        font-weight:600;
        display:flex;
        align-items:center;
        gap:8px;
        transition:.3s;
    }

    .btn-add:hover{
        opacity:.9;
        transform:translateY(-2px);
    }

    /* ===== Search ===== */
    .search-card{
        background:white;
        padding:20px 25px;
        border-radius:18px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
        margin-top:20px;
    }

    .search-wrap{
        display:flex;
        align-items:center;
        gap:10px;
        background:#f3f4f6;
        padding:12px 18px;
        border-radius:12px;
    }

    .search-wrap i{ color:var(--gray); }

    .search-wrap input{
        border:none;
        background:none;
        outline:none;
        width:100%;
        font-size:14px;
    }

    /* ===== Table ===== */
    .table-container{
        background:white;
        border-radius:18px;
        padding:25px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
        margin-top:20px;
        overflow-x:auto;
    }

    table{
        width:100%;
        border-collapse:collapse;
        min-width:550px;
    }

    table th{
        text-align:right;
        padding:14px 12px;
        color:var(--gray);
        font-size:13px;
        font-weight:600;
        border-bottom:2px solid #f3f4f6;
        white-space:nowrap;
    }

    table td{
        padding:14px 12px;
        font-size:14px;
        color:#334155;
        border-bottom:1px solid #f3f4f6;
        vertical-align:middle;
    }

    tbody tr:hover{ background:#f9fafb; }

    .code-text{
        font-family:monospace;
        font-weight:700;
        background:#f3f4f6;
        padding:4px 10px;
        border-radius:6px;
        font-size:12px;
        color:var(--primary);
    }

    /* Status badges */
    .status-badge{
        padding:6px 14px;
        border-radius:20px;
        font-size:12px;
        font-weight:600;
        display:inline-flex;
        align-items:center;
        gap:5px;
        white-space:nowrap;
    }

    .status-badge.active   { background:#d1fae5; color:#065f46; }
    .status-badge.pending  { background:#fef3c7; color:#92400e; }
    .status-badge.inactive { background:#fee2e2; color:#991b1b; }

    /* Action buttons */
    .actions-cell{ display:flex; gap:8px; justify-content:center; }

    .action-btn{
        width:36px;
        height:36px;
        border-radius:10px;
        border:none;
        cursor:pointer;
        display:flex;
        align-items:center;
        justify-content:center;
        font-size:14px;
        text-decoration:none;
        transition:.3s;
    }

    .action-btn:hover{ transform:translateY(-2px); opacity:.85; }
    .btn-view{ background:#dbeafe; color:#1d4ed8; }
    .btn-edit{ background:#fef3c7; color:#b45309; }
    .btn-toggle-status{ background:#e0e7ff; color:#3730a3; }
    .btn-delete{ background:#fee2e2; color:#991b1b; }

    .empty-state{
        text-align:center;
        padding:50px 20px;
        color:var(--gray);
    }

    .empty-state i{
        font-size:45px;
        margin-bottom:15px;
        opacity:.4;
    }

    .alert{ padding:15px 20px; border-radius:12px; margin-top:20px; font-size:14px; }
    .alert-success{ background:#d1fae5; color:#065f46; border-right:4px solid #10b981; }
    .alert-error  { background:#fee2e2; color:#991b1b; border-right:4px solid #ef4444; }

    /* ===== Responsive ===== */
    @media(max-width:768px){
        .stat-card h3{ font-size:26px; }
    }
</style>

</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">

    <!-- ===== TOPBAR (نفس dashboard.php) ===== -->
    <header class="topbar">

        <button id="toggleSidebar">
            <i class="fas fa-bars"></i>
        </button>

        <h2> إدارة اولياء الأمور.... </h2>

        <div class="header-right">

            <div class="profile-wrapper">
                <div class="profile" id="profileBtn">
                    <i class="fas fa-user"></i>
                    <span><?php echo htmlspecialchars($_SESSION['username']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                <div class="profile-menu" id="profileMenu">
                    <a href="#"><i class="fas fa-user"></i> الملف الشخصي</a>
                    <a href="#"><i class="fas fa-lock"></i> تغيير كلمة المرور</a>
                    <form method="post" action="../logout.php" style="display:inline;margin:0;padding:0;">
    <?= csrf_field(); ?>
    <button type="submit" style="all:unset;display:inline-flex;align-items:center;gap:8px;width:100%;box-sizing:border-box;cursor:pointer;color:inherit;font:inherit;text-align:inherit;">
<i class="fas fa-sign-out-alt"></i> تسجيل الخروج
    </button>
</form>
                </div>
            </div>

        </div>

    </header>

    <!-- ===== Alerts ===== -->
    <?php if ($success_msg): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_msg) ?></div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <!-- ===== Page Header ===== -->
    <div class="page-header">
        <h2><i class="fas fa-users"></i> قائمة أولياء الأمور</h2>
        <a href="add_parent.php" class="btn-add">
            <i class="fas fa-plus"></i> إضافة ولي أمر
        </a>
    </div>

    <!-- ===== Stats ===== -->
    <div class="stats-grid">

        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-users"></i></div>
            <h3><?= $totalParents ?></h3>
            <p>إجمالي أولياء الأمور</p>
        </div>

        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
            <h3><?= $activeParents ?></h3>
            <p>نشط</p>
        </div>

        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-clock"></i></div>
            <h3><?= $pendingParents ?></h3>
            <p>قيد الانتظار</p>
        </div>

        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-ban"></i></div>
            <h3><?= $inactiveParents ?></h3>
            <p>غير نشط</p>
        </div>

    </div>

    <!-- ===== Search ===== -->
    <div class="search-card">
        <form method="GET">
            <div class="search-wrap">
                <i class="fas fa-search"></i>
                <input
                    type="text"
                    name="search"
                    placeholder="بحث بالاسم أو الهاتف أو الكود..."
                    value="<?= htmlspecialchars($search) ?>"
                    onchange="this.form.submit()">
            </div>
        </form>
    </div>

    <!-- ===== Table ===== -->
    <div class="table-container">

        <?php if(count($parents) === 0): ?>
            <div class="empty-state">
                <i class="fas fa-users-slash"></i>
                <p>لا توجد بيانات<?= $search ? ' مطابقة للبحث' : '' ?></p>
            </div>
        <?php else: ?>

            <div id="parBulkBar" style="display:none; align-items:center; gap:12px; background:#eff6ff; padding:12px 16px; border-radius:12px; margin-bottom:14px; flex-wrap:wrap;">
                <span style="font-size:13px; color:#1e40af; font-weight:600;"><span id="parSelCount">0</span> محدد</span>
                <button type="button" class="btn-notify-trigger small" onclick="parSendToSelected()"><i class="fas fa-paper-plane"></i> إرسال للمحددين</button>
                <button type="button" style="background:none; border:none; color:#64748b; font-size:12.5px; cursor:pointer;" onclick="parClearSelection()">إلغاء التحديد</button>
            </div>

            <div style="display:flex; justify-content:flex-end; margin-bottom:10px;">
                <button type="button" class="btn-notify-trigger" onclick='openNotifyModal({
                        sendAll: true,
                        title: "إرسال لجميع أولياء الأمور",
                        logType: "all",
                        templateType: "general"
                    })'>
                    <i class="fas fa-bullhorn"></i> إرسال للجميع
                </button>
            </div>

            <table>
                <thead>
                    <tr>
                        <th style="width:36px;"><input type="checkbox" id="parSelectAll" onchange="parToggleAll(this)"></th>
                        <th>الكود</th>
                        <th>الاسم</th>
                        <th>الهاتف</th>
                        <th>الحالة</th>
                        <th style="text-align:center">العمليات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($parents as $parent): ?>
                    <tr>
                        <td>
                            <input type="checkbox" class="par-pick" value="<?= (int)$parent['id'] ?>"
                                   data-name="<?= htmlspecialchars($parent['full_name'], ENT_QUOTES) ?>"
                                   onchange="parOnPickChange()">
                        </td>
                        <td>
                            <span class="code-text">
                                <?= htmlspecialchars($parent['parent_code']) ?>
                            </span>
                        </td>
                        <td><?= htmlspecialchars($parent['full_name']) ?></td>
                        <td><?= htmlspecialchars($parent['phone']) ?></td>
                        <td>
                            <span class="status-badge <?= $parent['status'] ?>">
                                <?php
                                $statusLabel = [
                                    'active'   => 'نشط',
                                    'pending'  => 'قيد الانتظار',
                                    'inactive' => 'غير نشط'
                                ];
                                echo $statusLabel[$parent['status']] ?? $parent['status'];
                                ?>
                            </span>
                        </td>
                        <td>
                            <div class="actions-cell">
                                <a href="parent_profile.php?id=<?= $parent['id'] ?>"
                                   class="action-btn btn-view" title="عرض">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="edit_parent.php?id=<?= $parent['id'] ?>"
                                   class="action-btn btn-edit" title="تعديل">
                                    <i class="fas fa-pen"></i>
                                </a>
                                <!-- Toggle Active / Inactive (cascades to the parent's students) -->
                                <a href="parents.php?action=toggle_status&id=<?= $parent['id'] ?>"
                                   class="action-btn btn-toggle-status"
                                   title="<?= $parent['status'] === 'active' ? 'تعطيل (وتعطيل أبنائه تلقائياً)' : 'تفعيل (وتفعيل أبنائه تلقائياً)' ?>"
                                   onclick="return confirm('<?= $parent['status'] === 'active' ? 'هل أنت متأكد من تعطيل ولي الأمر؟ سيتم تلقائياً تعطيل جميع أبنائه المسجلين.' : 'هل أنت متأكد من تفعيل ولي الأمر؟ سيتم تلقائياً تفعيل جميع أبنائه المسجلين.' ?>');">
                                    <i class="fas <?= $parent['status'] === 'active' ? 'fa-user-slash' : 'fa-user-check' ?>"></i>
                                </a>
                                <!-- Delete Button (blocked + auto-deactivated instead, if the parent has registered students) -->
                                <a href="parents.php?action=delete&id=<?= $parent['id'] ?>"
                                   class="action-btn btn-delete" title="حذف"
                                   onclick="return confirm('هل أنت تأكد من حذف ولي الأمر بشكل نهائي؟\nملاحظة: إذا كان لديه أبناء مسجلون، سيتم تعطيله بدلاً من حذفه.');">
                                    <i class="fas fa-trash-alt"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php endif; ?>

    </div>

</div>

<?php $notify_comm_path = 'communication.php'; include('../includes/notify_modal.php'); ?>

<script src="../assets/js/dashboard.js"></script>
<script src="../assets/js/notify-widget.js"></script>
<script>
function parToggleAll(cb) {
    document.querySelectorAll('.par-pick').forEach(el => el.checked = cb.checked);
    parOnPickChange();
}

function parOnPickChange() {
    const picked = document.querySelectorAll('.par-pick:checked');
    const bar = document.getElementById('parBulkBar');
    document.getElementById('parSelCount').textContent = picked.length;
    bar.style.display = picked.length > 0 ? 'flex' : 'none';

    const allCb = document.querySelectorAll('.par-pick');
    document.getElementById('parSelectAll').checked = picked.length > 0 && picked.length === allCb.length;
}

function parClearSelection() {
    document.querySelectorAll('.par-pick').forEach(el => el.checked = false);
    document.getElementById('parSelectAll').checked = false;
    parOnPickChange();
}

function parSendToSelected() {
    const picked = Array.from(document.querySelectorAll('.par-pick:checked'));
    if (!picked.length) return;
    const ids = picked.map(el => parseInt(el.value));
    const names = picked.map(el => el.dataset.name);

    openNotifyModal({
        parentIds: ids,
        recipientNames: names,
        title: `إرسال إلى ${ids.length} من أولياء الأمور المحددين`,
        logType: 'selected',
        templateType: 'general'
    });
}
</script>

</body>
</html>