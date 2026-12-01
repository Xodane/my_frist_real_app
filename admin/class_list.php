<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
if(session_status() === PHP_SESSION_NONE){ /* session started by session_bootstrap.php */ }

require_once __DIR__ . '/../includes/csrf.php';
require_once('../db.php');

if(!isset($_SESSION['user_id'])){ header("Location: ../login.php"); exit(); }

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$message = '';

if(isset($_GET['action']) && isset($_GET['id'])){
    $class_id = intval($_GET['id']);
    $action   = $_GET['action'];
    if($action == 'deactivate'){
        $conn->prepare("UPDATE classes SET status='inactive' WHERE id=?")->execute([$class_id]);
        $_SESSION['msg'] = "تم تعطيل الفصل بنجاح";
    } elseif($action == 'activate'){
        $conn->prepare("UPDATE classes SET status='active' WHERE id=?")->execute([$class_id]);
        $_SESSION['msg'] = "تم تفعيل الفصل بنجاح";
    }
    header("Location: class_list.php");
    exit;
}

if(isset($_SESSION['msg'])){ $message = $_SESSION['msg']; unset($_SESSION['msg']); }

$total_classes    = $conn->query("SELECT COUNT(*) FROM classes")->fetchColumn();
$total_students   = $conn->query("SELECT COUNT(*) FROM students")->fetchColumn();
$assigned_teachers= $conn->query("SELECT COUNT(*) FROM teachers WHERE status='active'")->fetchColumn();
$active_classes   = $conn->query("SELECT COUNT(*) FROM classes WHERE status='active'")->fetchColumn();

$search = isset($_GET['search']) ? trim($_GET['search']) : '';

$queryStr = "
    SELECT c.*, COUNT(s.id) as total_students, u.full_name as teacher_name
    FROM classes c
    LEFT JOIN students s ON c.id = s.class_id
    LEFT JOIN teachers t ON c.id = t.class_id
    LEFT JOIN users u ON t.user_id = u.id
";

if($search != ''){
    $queryStr .= " WHERE c.class_name LIKE ? OR c.class_code LIKE ? GROUP BY c.id ORDER BY c.class_name ASC";
    $stmt = $conn->prepare($queryStr);
    $stmt->execute(["%$search%", "%$search%"]);
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $queryStr .= " GROUP BY c.id ORDER BY c.class_name ASC";
    $classes = $conn->query($queryStr)->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>إدارة الفصول الدراسية - معهد الخليل</title>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
    .page-header{
        display:flex;
        justify-content:space-between;
        align-items:center;
        margin-top:25px;
        flex-wrap:wrap;
        gap:15px;
    }
    .page-header h2{ color:var(--primary); font-size:22px; }

    .btn-add{
        background:var(--secondary);
        color:white;
        text-decoration:none;
        padding:12px 25px;
        border-radius:12px;
        font-size:14px;
        font-weight:600;
        display:inline-flex;
        align-items:center;
        gap:8px;
        transition:.3s;
    }
    .btn-add:hover{ opacity:.9; transform:translateY(-2px); }

    /* Stats */
    .stat-cards{
        display:grid;
        grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
        gap:20px;
        margin-top:20px;
    }
    .stat-card{
        background:white;
        padding:22px;
        border-radius:18px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
        display:flex;
        align-items:center;
        justify-content:space-between;
        border-right:5px solid var(--secondary);
        transition:.3s;
    }
    .stat-card:hover{ transform:translateY(-4px); }
    .stat-card .info h3{ margin:0 0 5px; font-size:28px; color:var(--primary); }
    .stat-card .info p{ margin:0; color:var(--gray); font-size:14px; }
    .stat-card .icon{
        font-size:26px;
        color:var(--secondary);
        background:#f0fdf4;
        padding:14px;
        border-radius:14px;
    }

    /* Search */
    .search-card{
        background:white;
        padding:18px 25px;
        border-radius:18px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
        margin-top:20px;
    }
    .search-wrap{
        display:flex;
        align-items:center;
        gap:10px;
        background:#f3f4f6;
        padding:11px 18px;
        border-radius:12px;
        flex:1;
    }
    .search-wrap i{ color:var(--gray); }
    .search-wrap input{ border:none; background:none; outline:none; width:100%; font-size:14px; }
    .search-row{ display:flex; gap:10px; align-items:center; }
    .btn-search{
        background:var(--secondary);
        color:white;
        border:none;
        padding:11px 22px;
        border-radius:10px;
        font-size:14px;
        font-weight:600;
        cursor:pointer;
        white-space:nowrap;
        display:inline-flex;
        align-items:center;
        gap:6px;
    }
    .btn-clear{
        background:#f3f4f6;
        color:#64748b;
        text-decoration:none;
        padding:11px 18px;
        border-radius:10px;
        font-size:14px;
        font-weight:600;
        white-space:nowrap;
    }

    /* Table */
    .table-container{
        background:white;
        border-radius:18px;
        padding:25px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
        margin-top:20px;
        overflow-x:auto;
    }
    table{ width:100%; border-collapse:collapse; min-width:600px; }
    table th{
        text-align:right;
        padding:13px 12px;
        font-size:13px;
        color:var(--gray);
        font-weight:600;
        border-bottom:2px solid #f3f4f6;
        white-space:nowrap;
    }
    table td{
        padding:13px 12px;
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
    .student-count{
        font-weight:700;
        color:var(--primary);
    }

    /* Status badges */
    .badge{
        padding:5px 14px;
        border-radius:20px;
        font-size:12px;
        font-weight:600;
        display:inline-block;
    }
    .badge-active  { background:#d1fae5; color:#065f46; }
    .badge-inactive{ background:#fee2e2; color:#991b1b; }

    /* ===== ACTION BUTTONS ===== */
    .actions-wrapper{ display:flex; gap:7px; align-items:center; }

    .btn-action{
        width:34px;
        height:34px;
        display:inline-flex;
        align-items:center;
        justify-content:center;
        border-radius:9px;
        text-decoration:none;
        border:none;
        cursor:pointer;
        transition:all .2s ease;
        font-size:13px;
    }
    .btn-action:hover{ transform:translateY(-2px); filter:brightness(.9); }

    /* View — أزرق فاتح */
    .btn-view{ background:#dbeafe; color:#1d4ed8; }
    .btn-view:hover{ background:#1d4ed8; color:white; }

    /* Edit — عنبري */
    .btn-edit{ background:#fef3c7; color:#b45309; }
    .btn-edit:hover{ background:#b45309; color:white; }

    /* Transfer — بنفسجي */
    .btn-transfer{ background:#f3e8ff; color:#7c3aed; }
    .btn-transfer:hover{ background:#7c3aed; color:white; }

    /* Deactivate — أحمر */
    .btn-deactivate{ background:#fee2e2; color:#dc2626; }
    .btn-deactivate:hover{ background:#dc2626; color:white; }

    /* Activate — أخضر */
    .btn-activate{ background:#d1fae5; color:#059669; }
    .btn-activate:hover{ background:#059669; color:white; }

    /* Alert */
    .alert{ padding:14px 20px; border-radius:12px; margin-top:20px; font-size:14px; }
    .alert-success{ background:#d1fae5; color:#065f46; border-right:4px solid var(--secondary); }

    .empty-state{ text-align:center; padding:40px 20px; color:var(--gray); }
    .empty-state i{ font-size:40px; margin-bottom:12px; display:block; opacity:.4; }
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>إدارة الفصول الدراسية... </h2>
       <!-- <div class="search-box">
            <i class="fas fa-search"></i>
            <input type="text" placeholder="ابحث هنا...">
        </div>-->
        <div class="header-right">
           <!-- <div class="notification-wrapper">
                <button class="notification-btn" id="notificationBtn">
                    <i class="fas fa-bell"></i>
                    <span class="notification-badge">3</span>
                </button>
                <div class="notification-menu" id="notificationMenu">
                    <div class="notification-header">الإشعارات</div>
                    <a href="#"><i class="fas fa-user-plus"></i> تم تسجيل طالب جديد</a>
                    <a href="#"><i class="fas fa-money-bill"></i> تم دفع الرسوم</a>
                    <a href="#"><i class="fas fa-file-alt"></i> تم إنشاء اختبار جديد</a>
                </div>
            </div>-->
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

    <div class="page-header">
        <h2><i class="fas fa-layer-group"></i> إدارة الفصول الدراسية</h2>
        <a href="add_class.php" class="btn-add">
            <i class="fas fa-plus"></i> إضافة فصل جديد
        </a>
    </div>

    <?php if($message): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $message ?></div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="stat-cards">
        <div class="stat-card">
            <div class="info"><h3><?= $total_classes ?></h3><p>إجمالي الفصول</p></div>
            <div class="icon"><i class="fas fa-book"></i></div>
        </div>
        <div class="stat-card">
            <div class="info"><h3><?= $total_students ?></h3><p>إجمالي الطلاب</p></div>
            <div class="icon"><i class="fas fa-graduation-cap"></i></div>
        </div>
        <div class="stat-card">
            <div class="info"><h3><?= $assigned_teachers ?></h3><p>المعلمين النشطين</p></div>
            <div class="icon"><i class="fas fa-chalkboard-teacher"></i></div>
        </div>
        <div class="stat-card">
            <div class="info"><h3><?= $active_classes ?></h3><p>الفصول النشطة</p></div>
            <div class="icon"><i class="fas fa-circle-check"></i></div>
        </div>
    </div>

    <!-- Search -->
    <div class="search-card">
        <form method="GET">
            <div class="search-row">
                <div class="search-wrap">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" placeholder="ابحث باسم الفصل أو الكود..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <button type="submit" class="btn-search"><i class="fas fa-search"></i> بحث</button>
                <?php if($search != ''): ?>
                    <a href="class_list.php" class="btn-clear"><i class="fas fa-times"></i> إلغاء</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="table-container">
        <?php if(count($classes) === 0): ?>
            <div class="empty-state">
                <i class="fas fa-layer-group"></i>
                <p>لا توجد فصول مسجلة<?= $search ? ' مطابقة للبحث' : '' ?></p>
            </div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>الكود</th>
                    <th>اسم الفصل</th>
                    <th>عدد الطلاب</th>
                    <th>المعلم المسؤول</th>
                    <th>الحالة</th>
                    <th style="text-align:center">العمليات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($classes as $class): ?>
                <?php $classStatus = $class['status'] ?? 'active'; ?>
                <tr>
                    <td><span class="code-text"><?= htmlspecialchars($class['class_code'] ?? 'CLS-'.$class['id']) ?></span></td>
                    <td><?= htmlspecialchars($class['class_name']) ?></td>
                    <td><span class="student-count"><?= $class['total_students'] ?> طالب</span></td>
                    <td><?= htmlspecialchars($class['teacher_name'] ?? 'غير معين') ?></td>
                    <td>
                        <span class="badge <?= $classStatus=='active' ? 'badge-active' : 'badge-inactive' ?>">
                            <?= $classStatus=='active' ? 'نشط' : 'غير نشط' ?>
                        </span>
                    </td>
                    <td>
                        <div class="actions-wrapper" style="justify-content:center;">

                            <a href="view_class.php?id=<?= $class['id'] ?>"
                               class="btn-action btn-view" title="عرض">
                                <i class="fas fa-eye"></i>
                            </a>

                            <a href="edit_class.php?id=<?= $class['id'] ?>"
                               class="btn-action btn-edit" title="تعديل">
                                <i class="fas fa-pen"></i>
                            </a>

                            <a href="transfer_students.php?from_class=<?= $class['id'] ?>"
                               class="btn-action btn-transfer" title="نقل الطلاب">
                                <i class="fas fa-arrows-rotate"></i>
                            </a>

                            <?php if($classStatus == 'active'): ?>
                                <a href="class_list.php?action=deactivate&id=<?= $class['id'] ?>"
                                   class="btn-action btn-deactivate" title="تعطيل"
                                   onclick="return confirm('هل أنت متأكد من تعطيل هذا الفصل؟')">
                                    <i class="fas fa-ban"></i>
                                </a>
                            <?php else: ?>
                                <a href="class_list.php?action=activate&id=<?= $class['id'] ?>"
                                   class="btn-action btn-activate" title="تفعيل"
                                   onclick="return confirm('هل أنت متأكد من إعادة تفعيل هذا الفصل؟')">
                                    <i class="fas fa-check"></i>
                                </a>
                            <?php endif; ?>

                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>