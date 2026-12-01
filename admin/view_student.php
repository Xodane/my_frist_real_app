<?php
session_start();

require_once __DIR__ . '/../includes/csrf.php';
require_once('../db.php');
require_once '../includes/auth.php';

if(!isset($_SESSION['user_id'])){ header("Location: ../login.php"); exit(); }
if(!isset($_GET['id'])){ header("Location: students.php"); exit(); }

$student_id = intval($_GET['id']);
$stmt = $conn->prepare("
    SELECT s.*, c.class_name,
           p.full_name as parent_name, p.parent_code, p.phone as parent_phone
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN parents p ON s.parent_id = p.id
    WHERE s.id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
if(!$student){ header("Location: students.php"); exit(); }

$status = $student['status'] ?? 'active';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ملف الطالب - <?= htmlspecialchars($student['full_name']) ?></title>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
    .page-header{display:flex;justify-content:space-between;align-items:center;margin-top:25px;flex-wrap:wrap;gap:15px;}
    .page-header h2{color:var(--primary);font-size:22px;}
    .header-actions{display:flex;gap:10px;flex-wrap:wrap;}
    .btn-edit{background:var(--secondary);color:white;text-decoration:none;padding:10px 20px;border-radius:12px;font-size:14px;font-weight:600;display:flex;align-items:center;gap:8px;transition:.3s;}
    .btn-edit:hover{opacity:.9;transform:translateY(-2px);}
    .btn-back{background:#f3f4f6;color:#64748b;text-decoration:none;padding:10px 20px;border-radius:12px;font-size:14px;font-weight:600;display:flex;align-items:center;gap:8px;}

    .profile-layout{display:grid;grid-template-columns:300px 1fr;gap:20px;margin-top:20px;align-items:start;}
    @media(max-width:900px){.profile-layout{grid-template-columns:1fr;}}

    .profile-card{background:white;border-radius:18px;padding:30px;text-align:center;box-shadow:0 5px 20px rgba(0,0,0,.06);}
    .profile-avatar{width:120px;height:120px;border-radius:50%;margin:0 auto 15px;overflow:hidden;border:4px solid #f3f4f6;background:#f3f4f6;display:flex;align-items:center;justify-content:center;font-size:45px;color:var(--gray);}
    .profile-avatar img{width:100%;height:100%;object-fit:cover;}
    .profile-card h2{color:var(--primary);font-size:19px;margin-bottom:5px;}
    .code-box{margin:12px auto;background:#f3f4f6;padding:8px 18px;border-radius:10px;font-family:monospace;font-weight:700;color:var(--primary);font-size:14px;display:inline-block;}
    .badge{padding:6px 16px;border-radius:20px;font-size:12px;font-weight:600;display:inline-flex;align-items:center;gap:5px;}
    .badge-active{background:#d1fae5;color:#065f46;}
    .badge-suspended{background:#fee2e2;color:#991b1b;}

    .info-section{background:white;border-radius:18px;padding:25px;box-shadow:0 5px 20px rgba(0,0,0,.06);margin-bottom:20px;}
    .info-section h3{color:var(--primary);font-size:16px;margin-bottom:18px;padding-bottom:12px;border-bottom:2px solid #f3f4f6;display:flex;align-items:center;gap:10px;}
    .info-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:15px;}
    .info-item{background:#f9fafb;padding:14px;border-radius:12px;}
    .info-item .lbl{font-size:12px;color:var(--gray);font-weight:600;margin-bottom:5px;}
    .info-item .val{font-size:15px;color:#334155;font-weight:500;display:flex;align-items:center;gap:7px;}
    .info-item .val i{color:var(--secondary);font-size:13px;}

    .notes-box{background:#fffbeb;border-right:4px solid var(--gold);padding:15px;border-radius:4px 12px 12px 4px;color:#78350f;font-size:14px;line-height:1.7;}
    .empty-note{color:var(--gray);font-style:italic;font-size:14px;padding:10px 0;}
</style>
</head>
<body>
<?php include('../includes/sidebar.php'); ?>
<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>ملف الطالب.... </h2>
       <!-- <div class="search-box"><i class="fas fa-search"></i><input type="text" placeholder="ابحث هنا..."></div>-->
        <div class="header-right">
          <!--  <div class="notification-wrapper">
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
        <h2><i class="fas fa-id-card"></i> ملف الطالب</h2>
        <div class="header-actions">
            <a href="edit_student.php?id=<?= $student_id ?>" class="btn-edit"><i class="fas fa-pen"></i> تعديل</a>
            <a href="students.php" class="btn-back"><i class="fas fa-arrow-right"></i> العودة</a>
        </div>
    </div>

    <div class="profile-layout">

        <!-- البطاقة الجانبية -->
        <div class="profile-card">
            <div class="profile-avatar">
                <?php if(!empty($student['photo']) && file_exists('../uploads/students/'.$student['photo'])): ?>
                    <img src="../uploads/students/<?= htmlspecialchars($student['photo']) ?>" alt="">
                <?php else: ?>
                    <i class="fas fa-user"></i>
                <?php endif; ?>
            </div>
            <h2><?= htmlspecialchars($student['full_name']) ?></h2>
            <div class="code-box"><?= htmlspecialchars($student['student_code']) ?></div>
            <div>
                <span class="badge <?= $status=='active' ? 'badge-active' : 'badge-suspended' ?>">
                    <i class="fas fa-<?= $status=='active' ? 'circle-check' : 'ban' ?>"></i>
                    <?= $status=='active' ? 'حساب نشط' : 'حساب موقوف' ?>
                </span>
            </div>
        </div>

        <!-- التفاصيل -->
        <div>
            <div class="info-section">
                <h3><i class="fas fa-user-graduate"></i> البيانات الشخصية والدراسية</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="lbl">الجنس</div>
                        <div class="val"><i class="fas fa-venus-mars"></i><?= $student['gender']=='Male' ? 'ذكر' : 'أنثى' ?></div>
                    </div>
                    <div class="info-item">
                        <div class="lbl">الفصل الدراسي</div>
                        <div class="val"><i class="fas fa-school"></i><?= htmlspecialchars($student['class_name'] ?? 'غير محدد') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="lbl">تاريخ الميلاد</div>
                        <div class="val"><i class="fas fa-cake-candles"></i><?= !empty($student['birth_date']) ? htmlspecialchars($student['birth_date']) : 'غير مسجل' ?></div>
                    </div>
                    <div class="info-item">
                        <div class="lbl">تاريخ التسجيل</div>
                        <div class="val"><i class="fas fa-calendar-check"></i><?= htmlspecialchars($student['registration_date']) ?></div>
                    </div>
                </div>
            </div>

            <div class="info-section">
                <h3><i class="fas fa-user-tie"></i> بيانات ولي الأمر</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="lbl">اسم ولي الأمر</div>
                        <div class="val"><i class="fas fa-user"></i><?= htmlspecialchars($student['parent_name'] ?? 'غير محدد') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="lbl">كود ولي الأمر</div>
                        <div class="val"><i class="fas fa-barcode"></i><?= htmlspecialchars($student['parent_code'] ?? '—') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="lbl">رقم الهاتف</div>
                        <div class="val"><i class="fas fa-phone"></i><?= htmlspecialchars($student['parent_phone'] ?? 'غير مسجل') ?></div>
                    </div>
                </div>
            </div>

            <div class="info-section" style="margin-bottom:0;">
                <h3><i class="fas fa-comment-dots"></i> ملاحظات إضافية</h3>
                <?php if(!empty($student['notes'])): ?>
                    <div class="notes-box"><?= nl2br(htmlspecialchars($student['notes'])) ?></div>
                <?php else: ?>
                    <div class="empty-note">لا توجد أي ملاحظات مسجلة لهذا الطالب.</div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>
<script src="../assets/js/dashboard.js"></script>
</body>
</html>