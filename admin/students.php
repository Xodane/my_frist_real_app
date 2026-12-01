<?php
session_start();

require_once __DIR__ . '/../includes/csrf.php';
require_once('../db.php');
require_once '../includes/auth.php';

// Security Check: Login & Role verification
if(!isset($_SESSION['user_id'])){
    header("Location: ../login.php");
    exit();
}

// Generate CSRF Token for security
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';

// Process Status Actions with CSRF Protection
if(isset($_GET['action']) && isset($_GET['id'])){
    if(!isset($_GET['csrf_token']) || $_GET['csrf_token'] !== $_SESSION['csrf_token']){
        $error = "Codsigaagu ma aha mid aamin ah (CSRF Invalid)!";
    } else {
        $student_id = intval($_GET['id']);
        $action = $_GET['action'];
        
        if($action == 'suspend'){
            $stmt = $conn->prepare("UPDATE students SET status='suspended' WHERE id=?");
            $stmt->execute([$student_id]);
            $message = "تم إيقاف الطالب بنجاح";
        } elseif($action == 'activate'){
            $stmt = $conn->prepare("UPDATE students SET status='active' WHERE id=?");
            $stmt->execute([$student_id]);
            $message = "تم تفعيل الطالب بنجاح";
        }
    }
}


// Fetch Summary Stats for Students Dashboard
$total_students   = $conn->query("SELECT COUNT(*) FROM students")->fetchColumn();
$total_males      = $conn->query("SELECT COUNT(*) FROM students WHERE gender='Male'")->fetchColumn();
$total_females    = $conn->query("SELECT COUNT(*) FROM students WHERE gender='Female'")->fetchColumn();

// Labada card ee cusub ee ardayda (Active iyo Inactive Students)
$student_active   = $conn->query("SELECT COUNT(*) FROM students WHERE status='active'")->fetchColumn();
$student_inactive = $conn->query("SELECT COUNT(*) FROM students WHERE status='inactive'")->fetchColumn();

// Search Handling
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

$queryStr = "
    SELECT s.*, c.class_name, p.full_name as parent_name 
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN parents p ON s.parent_id = p.id
";

if($search != ''){
    $queryStr .= " WHERE s.full_name LIKE ? OR s.student_code LIKE ? ORDER BY s.id DESC";
    $stmt = $conn->prepare($queryStr);
    $stmt->execute(["%$search%", "%$search%"]);
} else {
    $queryStr .= " ORDER BY s.id DESC";
    $stmt = $conn->query($queryStr);
}
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>قائمة الطلاب - معهد الخليل</title>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
    .page-header{display:flex;justify-content:space-between;align-items:center;margin-top:25px;flex-wrap:wrap;gap:15px;}
    .page-header h2{color:var(--primary);font-size:22px;}
    .btn-add{background:var(--secondary);color:white;text-decoration:none;padding:12px 25px;border-radius:12px;font-size:14px;font-weight:600;display:flex;align-items:center;gap:8px;transition:.3s;}
    .btn-add:hover{opacity:.9;transform:translateY(-2px);}

    /* Stats Cards Styles */
    .stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:20px;margin-top:20px;}
    .stat-card{background:white;padding:20px;border-radius:18px;box-shadow:0 5px 20px rgba(0,0,0,.06);display:flex;align-items:center;justify-content:space-between;}
    .stat-info h4{margin:0;font-size:13px;color:var(--gray);font-weight:600;}
    .stat-info p{margin:5px 0 0;font-size:24px;font-weight:700;color:var(--primary);}
    .stat-icon{width:50px;height:50px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:22px;}
    .icon-total{background:#e0f2fe;color:#0284c7;}
    .icon-male{background:#dbeafe;color:#2563eb;}
    .icon-female{background:#fce7f3;color:#db2777;}

    .search-card{background:white;padding:18px 25px;border-radius:18px;box-shadow:0 5px 20px rgba(0,0,0,.06);margin-top:20px;}
    .search-wrap{display:flex;align-items:center;gap:10px;background:#f3f4f6;padding:11px 18px;border-radius:12px;}
    .search-wrap i{color:var(--gray);}
    .search-wrap input{border:none;background:none;outline:none;width:100%;font-size:14px;}
    .btn-search{background:var(--secondary);color:white;border:none;padding:11px 22px;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer;white-space:nowrap;}
    .btn-clear{background:#f3f4f6;color:#64748b;text-decoration:none;padding:11px 18px;border-radius:10px;font-size:14px;font-weight:600;white-space:nowrap;}

    .table-container{background:white;border-radius:18px;padding:25px;box-shadow:0 5px 20px rgba(0,0,0,.06);margin-top:20px;overflow-x:auto;}
    table{width:100%;border-collapse:collapse;min-width:700px;}
    table th{text-align:right;padding:13px 12px;font-size:13px;color:var(--gray);font-weight:600;border-bottom:2px solid #f3f4f6;white-space:nowrap;}
    table td{padding:13px 12px;font-size:14px;color:#334155;border-bottom:1px solid #f3f4f6;vertical-align:middle;}
    tbody tr:hover{background:#f9fafb;}

    .student-avatar{width:42px;height:42px;border-radius:50%;object-fit:cover;border:2px solid #e2e8f0;background:#f1f5f9;display:inline-flex;align-items:center;justify-content:center;color:var(--gray);font-size:16px;}
    .student-avatar img{width:100%;height:100%;border-radius:50%;object-fit:cover;}

    .code-text{font-family:monospace;font-weight:700;background:#f3f4f6;padding:4px 10px;border-radius:6px;font-size:12px;color:var(--primary);}
    .badge{padding:5px 13px;border-radius:20px;font-size:12px;font-weight:600;display:inline-block;}
    .badge-active{background:#d1fae5;color:#065f46;}
    .badge-suspended{background:#fee2e2;color:#991b1b;}

    .actions-wrapper{display:flex;gap:7px;align-items:center;}
    .btn-action{width:34px;height:34px;display:inline-flex;align-items:center;justify-content:center;border-radius:9px;text-decoration:none;transition:.2s;border:none;cursor:pointer;}
    .btn-action i{color:white !important;font-size:13px;}
    .btn-action:hover{transform:translateY(-2px);opacity:.85;}
    .btn-view{background:#0ea5e9;}
    .btn-edit{background:#f59e0b;}
    .btn-suspend{background:#ef4444;}
    .btn-activate{background:#10b981;}

    .alert{padding:14px 20px;border-radius:12px;margin-top:20px;font-size:14px;}
    .alert-success{background:#d1fae5;color:#065f46;border-right:4px solid var(--secondary);}
    .alert-error{background:#fee2e2;color:#991b1b;border-right:4px solid #ef4444;}
    .empty-state{text-align:center;padding:45px 20px;color:var(--gray);}
    .empty-state i{font-size:40px;margin-bottom:12px;opacity:.4;display:block;}
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>قائمة الطلاب.... </h2>
       <!-- <div class="search-box"><i class="fas fa-search"></i><input type="text" placeholder="ابحث هنا..."></div>-->
        <div class="header-right">
           <!-- <div class="notification-wrapper">
                <button class="notification-btn" id="notificationBtn"><i class="fas fa-bell"></i><span class="notification-badge">3</span></button>
                <div class="notification-menu" id="notificationMenu">
                    <div class="notification-header">الإشعارات</div>
                    <a href="#"><i class="fas fa-user-plus"></i> تم تسجيل طالب جديد</a>
                    <a href="#"><i class="fas fa-money-bill"></i> تم دفع الرسوم</a>
                    <a href="#"><i class="fas fa-file-alt"></i> تم إنشاء اختبار جديد</a>
                </div>
            </div>-->
            <div class="profile-wrapper">
                <div class="profile" id="profileBtn"><i class="fas fa-user"></i><span><?php echo htmlspecialchars($_SESSION['username']); ?></span><i class="fas fa-chevron-down"></i></div>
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
        <h2><i class="fas fa-user-graduate"></i> قائمة الطلاب</h2>
        <a href="add_student.php" class="btn-add">
            <i class="fas fa-plus"></i> إضافة طالب جديد
        </a>
    </div>

    <!-- Summary Cards for Students -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-info">
                    <h4>إجمالي الطلاب</h4>
                    <p><?= number_format($total_students) ?></p>
                </div>
                <div class="stat-icon icon-total"><i class="fas fa-users"></i></div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h4>الطلاب (الذكور)</h4>
                    <p><?= number_format($total_males) ?></p>
                </div>
                <div class="stat-icon icon-male"><i class="fas fa-mars"></i></div>
            </div>
            <div class="stat-card">
                <div class="stat-info">
                    <h4>الطالبات (الإناث)</h4>
                    <p><?= number_format($total_females) ?></p>
                </div>
                <div class="stat-icon icon-female"><i class="fas fa-venus"></i></div>
            </div>
            <!-- Card-ka Cusub: Active Students -->
            <div class="stat-card">
                <div class="stat-info">
                    <h4>الطلاب النشطين</h4>
                    <p><?= number_format($student_active) ?></p>
                </div>
                <div class="stat-icon icon-active-student"><i class="fas fa-user-graduate"></i></div>
            </div>
            <!-- Card-ka Cusub: Inactive Students -->
            <div class="stat-card">
                <div class="stat-info">
                    <h4>الطلاب غير النشطين</h4>
                    <p><?= number_format($student_inactive) ?></p>
                </div>
                <div class="stat-icon icon-inactive-student"><i class="fas fa-user-alt-slash"></i></div>
            </div>
        </div>


    <?php if($message): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if($error): ?>
        <div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="search-card">
        <form method="GET">
            <div style="display:flex;gap:10px;align-items:center;">
                <div class="search-wrap" style="flex:1;">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" placeholder="ابحث باسم الطالب أو الكود..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <button type="submit" class="btn-search"><i class="fas fa-search"></i> بحث</button>
                <?php if($search != ''): ?>
                    <a href="students.php" class="btn-clear"><i class="fas fa-times"></i> إلغاء</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-container">
        <?php if(count($students) === 0): ?>
            <div class="empty-state">
                <i class="fas fa-user-graduate"></i>
                <p>لا يوجد طلاب مسجلين حالياً<?= $search ? ' مطابقين للبحث' : '' ?></p>
            </div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th style="width: 50px;">#</th>
                    <th>الصورة</th>
                    <th>الكود</th>
                    <th>اسم الطالب</th>
                    <th>الجنس</th>
                    <th>الفصل</th>
                    <th>ولي الأمر</th>
                    <th>الحالة</th>
                    <th style="text-align:center">العمليات</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $row_num = 1;
                foreach($students as $student): 
                    $status = $student['status'] ?? 'active'; 
                ?>
                <tr>
                    <td style="font-weight: bold; color: var(--gray);"><?= $row_num++ ?></td>
                    <td>
                        <div class="student-avatar">
                            <?php if(!empty($student['photo']) && file_exists('../uploads/students/'.$student['photo'])): ?>
                                <img src="../uploads/students/<?= htmlspecialchars($student['photo']) ?>" alt="">
                            <?php else: ?>
                                <i class="fas fa-user"></i>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td><span class="code-text"><?= htmlspecialchars($student['student_code']) ?></span></td>
                    <td><?= htmlspecialchars($student['full_name']) ?></td>
                    <td><?= $student['gender'] == 'Male' ? 'ذكر' : 'أنثى' ?></td>
                    <td><?= htmlspecialchars($student['class_name'] ?? 'غير محدد') ?></td>
                    <td><?= htmlspecialchars($student['parent_name'] ?? 'غير محدد') ?></td>
                    <td>
                        <span class="badge <?= $status == 'active' ? 'badge-active' : 'badge-suspended' ?>">
                            <?= $status == 'active' ? 'نشط' : 'موقوف' ?>
                        </span>
                    </td>
                    <td>
                        <div class="actions-wrapper" style="justify-content:center;">
                            <a href="view_student.php?id=<?= $student['id'] ?>" class="btn-action btn-view" title="عرض">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a href="edit_student.php?id=<?= $student['id'] ?>" class="btn-action btn-edit" title="تعديل">
                                <i class="fas fa-pen"></i>
                            </a>
                            <?php if($status == 'active'): ?>
                                <a href="students.php?action=suspend&id=<?= $student['id'] ?>&csrf_token=<?= $_SESSION['csrf_token'] ?>"
                                   class="btn-action btn-suspend" title="إيقاف"
                                   onclick="return confirm('هل أنت متأكد من إيقاف هذا الطالب؟')">
                                    <i class="fas fa-ban"></i>
                                </a>
                            <?php else: ?>
                                <a href="students.php?action=activate&id=<?= $student['id'] ?>&csrf_token=<?= $_SESSION['csrf_token'] ?>"
                                   class="btn-action btn-activate" title="تفعيل"
                                   onclick="return confirm('هل أنت متأكد من إعادة تفعيل هذا الطالب؟')">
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