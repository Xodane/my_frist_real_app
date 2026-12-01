<?php
session_start();

require_once __DIR__ . '/../includes/csrf.php';
require_once('../db.php');
require_once '../includes/auth.php';

/* ============================================================
   الأمان: التحقق من تسجيل الدخول والـ Role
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

/* ============================================================
   استقبال ID المستخدم من الرابط والتحقق منه بأمان
   ============================================================ */
$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;

if ($userId <= 0) {
    header("Location: users_list.php");
    exit();
}

/* ============================================================
   جلب بيانات المستخدم الأساسية من جدول users
   ============================================================ */
$stmtUser = $conn->prepare("SELECT * FROM users WHERE id = :id");
$stmtUser->execute([':id' => $userId]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header("Location: users_list.php");
    exit();
}

/* ============================================================
   جلب البيانات التفصيلية حسب الدور
   ============================================================ */
$details = null;
$studentCount = 0;

if ($user['role'] === 'teacher') {

    $stmtTeacher = $conn->prepare("
        SELECT t.*, c.class_name 
        FROM teachers t
        LEFT JOIN classes c ON t.class_id = c.id
        WHERE t.user_id = :user_id
    ");
    $stmtTeacher->execute([':user_id' => $userId]);
    $details = $stmtTeacher->fetch(PDO::FETCH_ASSOC);

    if ($details && !empty($details['class_id'])) {
        try {
            $stmtCount = $conn->prepare("
                SELECT COUNT(*) AS total_students 
                FROM students 
                WHERE class_id = :class_id
            ");
            $stmtCount->execute([':class_id' => $details['class_id']]);
            $studentCount = (int) $stmtCount->fetchColumn();
        } catch (PDOException $e) {
            error_log("Error: " . $e->getMessage());
            $studentCount = 0;
        }
    }

} else {
    $stmtStaff = $conn->prepare("SELECT * FROM staff_details WHERE user_id = :user_id");
    $stmtStaff->execute([':user_id' => $userId]);
    $details = $stmtStaff->fetch(PDO::FETCH_ASSOC);
}

$roleLabels = [
    'admin'        => 'مدير النظام',
    'teacher'      => 'معلم',
    'accountant'   => 'محاسب',
    'receptionist' => 'موظف استقبال'
];

$roleColors = [
    'admin'        => '#0A192F',
    'teacher'      => '#10B981',
    'accountant'   => '#FBBF24',
    'receptionist' => '#3B82F6'
];

$roleLabel = $roleLabels[$user['role']] ?? $user['role'];
$roleColor = $roleColors[$user['role']] ?? '#94A3B8';
$userCode  = $user['role'] === 'teacher' ? ($details['teacher_code'] ?? '—') : ($details['staff_code'] ?? '—');
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الملف الشخصي - <?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .page-header{ display:flex; justify-content:space-between; align-items:center; margin-top:25px; flex-wrap:wrap; gap:15px; }
        .page-header h2{ color:var(--primary); font-size:22px; }
        .btn-back{ background:#f3f4f6; color:#64748b; border:none; padding:12px 25px; border-radius:12px; font-size:14px; font-weight:600; cursor:pointer; text-decoration:none; display:flex; align-items:center; gap:8px; transition:.3s; }
        .btn-back:hover{ background:#e2e8f0; }
        .btn-edit{ background:var(--secondary); color:white; border:none; padding:12px 25px; border-radius:12px; font-size:14px; font-weight:600; cursor:pointer; text-decoration:none; display:flex; align-items:center; gap:8px; transition:.3s; }
        .btn-edit:hover{ opacity:.9; transform:translateY(-2px); }
        .profile-layout{ display:grid; grid-template-columns:320px 1fr; gap:20px; margin-top:20px; align-items:start; }
        @media(max-width:900px){ .profile-layout{ grid-template-columns:1fr; } }
        .profile-card{ background:white; border-radius:18px; padding:30px; text-align:center; box-shadow:0 5px 20px rgba(0,0,0,.06); }
        .profile-avatar{ width:130px; height:130px; border-radius:50%; margin:0 auto 18px; background:#f3f4f6; display:flex; align-items:center; justify-content:center; font-size:50px; color:var(--gray); overflow:hidden; border:4px solid #f9fafb; box-shadow:0 5px 15px rgba(0,0,0,.08); }
        .profile-avatar img{ width:100%; height:100%; object-fit:cover; }
        .profile-card h2{ color:var(--primary); font-size:20px; margin-bottom:5px; }
        .profile-username{ color:var(--gray); font-size:13px; margin-bottom:15px; }
        .role-badge{ padding:7px 18px; border-radius:20px; font-size:13px; font-weight:600; color:white; display:inline-block; margin-bottom:15px; }
        .status-badge{ padding:7px 18px; border-radius:20px; font-size:13px; font-weight:600; display:inline-flex; align-items:center; gap:6px; margin-right:8px; }
        .status-badge.active{ background:#d1fae5; color:#065f46; }
        .status-badge.inactive{ background:#fee2e2; color:#991b1b; }
        .status-dot{ width:8px; height:8px; border-radius:50%; }
        .status-badge.active .status-dot{ background:#10B981; }
        .status-badge.inactive .status-dot{ background:#ef4444; }
        .code-box{ margin-top:18px; padding:12px; background:#f9fafb; border-radius:12px; font-family:monospace; font-weight:700; color:var(--primary); font-size:15px; letter-spacing:1px; }
        .code-box span{ display:block; font-family:'Alexandria',sans-serif; font-weight:400; font-size:11px; color:var(--gray); margin-bottom:4px; letter-spacing:0; }
        .info-section{ background:white; border-radius:18px; padding:30px; box-shadow:0 5px 20px rgba(0,0,0,.06); margin-bottom:20px; }
        .info-section h3{ color:var(--primary); font-size:17px; margin-bottom:20px; padding-bottom:15px; border-bottom:2px solid #f3f4f6; display:flex; align-items:center; gap:10px; }
        .info-grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:20px; }
        .info-item{ display:flex; flex-direction:column; gap:6px; }
        .info-item label{ font-size:12px; color:var(--gray); font-weight:600; }
        .info-item .value{ font-size:15px; color:#334155; font-weight:500; display:flex; align-items:center; gap:8px; }
        .info-item .value i{ color:var(--secondary); font-size:14px; }
        .btn-download{ background:#f1f5f9; color:#475569; padding:8px 15px; border-radius:8px; text-decoration:none; font-size:13px; font-weight:600; display:inline-flex; align-items:center; gap:6px; transition:.2s; border:1px solid #e2e8f0; margin-top:5px; width:fit-content;}
        .btn-download:hover{ background:#e2e8f0; color:#1e293b; }
        .class-summary-card { display: flex; align-items: center; justify-content: space-between; background: #f8fafc; padding: 20px; border-radius: 12px; border: 1px dashed #cbd5e1; }
        .class-info-block { display: flex; align-items: center; gap: 15px; }
        .class-icon-wrapper { width: 50px; height: 50px; background: #e0f2fe; color: #0284c7; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; }
        .class-details h4 { color: var(--primary); font-size: 16px; margin-bottom: 4px; font-weight: 600; }
        .class-details p { color: var(--gray); font-size: 13px; }
        .student-count-badge { background: #0284c7; color: white; padding: 8px 18px; border-radius: 30px; font-weight: 700; font-size: 16px; }
    </style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>الملف الشخصي....</h2>
        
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
        <h2><i class="fas fa-id-card"></i> الملف الشخصي</h2>
        <div style="display:flex; gap:10px;">
            <a href="edit_user.php?id=<?php echo (int)$user['id']; ?>" class="btn-edit">
                <i class="fas fa-pen"></i> تعديل البيانات
            </a>
            <a href="users_list.php" class="btn-back">
                <i class="fas fa-arrow-right"></i> العودة للقائمة
            </a>
        </div>
    </div>

    <div class="profile-layout">

        <div class="profile-card">
            <div class="profile-avatar">
                <?php if (!empty($details['image']) && file_exists('../uploads/' . basename($details['image']))): ?>
                    <img src="../uploads/<?php echo htmlspecialchars(basename($details['image']), ENT_QUOTES, 'UTF-8'); ?>" alt="">
                <?php else: ?>
                    <i class="fas fa-user"></i>
                <?php endif; ?>
            </div>

            <h2><?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?></h2>
            <div class="profile-username">@<?php echo htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?></div>

            <div>
                <span class="role-badge" style="background:<?php echo htmlspecialchars($roleColor, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>

            <div>
                <span class="status-badge <?php echo htmlspecialchars($user['status'], ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="status-dot"></span>
                    <?php echo $user['status'] === 'active' ? 'مفعّل' : 'معطّل'; ?>
                </span>
            </div>

            <div class="code-box">
                <span>الكود التعريفي</span>
                <?php echo htmlspecialchars($userCode, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        </div>

        <div>

            <div class="info-section">
                <h3><i class="fas fa-info-circle"></i> معلومات الاتصال</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <label>رقم الهاتف</label>
                        <div class="value">
                            <i class="fas fa-phone"></i>
                            <?php echo htmlspecialchars($details['phone'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <label>البريد الإلكتروني</label>
                        <div class="value">
                            <i class="fas fa-envelope"></i>
                            <?php echo htmlspecialchars($details['email'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <label>تاريخ الميلاد</label>
                        <div class="value">
                            <i class="fas fa-cake-candles"></i>
                            <?php echo !empty($details['dob']) ? date('Y-m-d', strtotime($details['dob'])) : '—'; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="info-section">
                <h3><i class="fas fa-briefcase"></i> معلومات الوظيفة</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <label>تاريخ التوظيف</label>
                        <div class="value">
                            <i class="fas fa-calendar-check"></i>
                            <?php echo !empty($details['hire_date']) ? date('Y-m-d', strtotime($details['hire_date'])) : '—'; ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <label>الراتب</label>
                        <div class="value">
                            <i class="fas fa-money-bill-wave"></i>
                            <?php echo isset($details['salary']) ? number_format((float)$details['salary'], 2) . ' $' : '—'; ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($user['role'] === 'teacher'): ?>
                <div class="info-section">
                    <h3><i class="fas fa-shield-halved"></i> بيانات الضامن والكفيل</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <label>اسم الضامن الكامل</label>
                            <div class="value">
                                <i class="fas fa-user-shield"></i>
                                <?php echo htmlspecialchars($details['guarantor_name'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                        <div class="info-item">
                            <label>رقم هاتف الضامن</label>
                            <div class="value">
                                <i class="fas fa-phone-volume"></i>
                                <?php echo htmlspecialchars($details['guarantor_phone'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                        <div class="info-item">
                            <label>وظيفة الضامن</label>
                            <div class="value">
                                <i class="fas fa-user-tie"></i>
                                <?php echo htmlspecialchars($details['guarantor_job'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                        <div class="info-item">
                            <label>مقر عمل / تواجد الضامن</label>
                            <div class="value">
                                <i class="fas fa-location-dot"></i>
                                <?php echo htmlspecialchars($details['guarantor_location'] ?? '—', ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </div>
                        <div class="info-item">
                            <label>مستند الضمان الاجتماعي</label>
                            <div class="value">
                                <?php if (!empty($details['guarantor_form']) && file_exists('../uploads/' . basename($details['guarantor_form']))): ?>
                                    <a href="../uploads/<?php echo htmlspecialchars(basename($details['guarantor_form']), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn-download" rel="noopener noreferrer">
                                        <i class="fas fa-file-pdf"></i> عرض أو تحميل المستند
                                    </a>
                                <?php else: ?>
                                    <span style="color: var(--gray); font-size: 14px;"><i class="fas fa-times-circle" style="color:#ef4444;"></i> لم يتم رفع مستند</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($user['role'] === 'teacher'): ?>
                <div class="info-section">
                    <h3><i class="fas fa-graduation-cap"></i> النطاق التعليمي والفصل</h3>
                    
                    <div class="class-summary-card">
                        <div class="class-info-block">
                            <div class="class-icon-wrapper">
                                <i class="fas fa-school"></i>
                            </div>
                            <div class="class-details">
                                <h4><?php echo htmlspecialchars($details['class_name'] ?? '— لم يُحدد فصل بعد —', ENT_QUOTES, 'UTF-8'); ?></h4>
                                <p>الفصل الدراسي الحالي المسؤول عنه المعلم</p>
                            </div>
                        </div>
                        <div>
                            <div class="student-count-badge" title="إجمالي الطلاب المسجلين">
                                <?php echo $studentCount; ?> طالب
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>