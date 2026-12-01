<?php
// Central authentication + strict admin-only authorization.
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../db.php';

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: class_list.php");
    exit;
}

$class_id = intval($_GET['id']);

/*
|--------------------------------------------------------------------------
| Fetch Class Details
|--------------------------------------------------------------------------
*/
$stmtClass = $conn->prepare("
    SELECT c.*, u.full_name as teacher_name
    FROM classes c
    LEFT JOIN teachers t ON c.id = t.class_id
    LEFT JOIN users u ON t.user_id = u.id
    WHERE c.id = ?
");
$stmtClass->execute([$class_id]);
$class = $stmtClass->fetch(PDO::FETCH_ASSOC);

if (!$class) {
    die("الفصل غير موجود!");
}

/*
|--------------------------------------------------------------------------
| Fetch Enrolled Students
|--------------------------------------------------------------------------
*/
$stmtStudents = $conn->prepare("
    SELECT id, student_code, full_name, gender, status 
    FROM students 
    WHERE class_id = ? AND status = 'active'
    ORDER BY full_name ASC
");

$stmtStudents->execute([$class_id]);
$students = $stmtStudents->fetchAll(PDO::FETCH_ASSOC);

$total_students_in_class = count($students);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تفاصيل الفصل | <?= htmlspecialchars($class['class_name']) ?></title>
    
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        /* 🌟 Midabada halkan ka raran waxaan u bixiyey magacyo gaar ah si aysan u khalkhalin Sidebarka */
        :root {
            --view-class-primary: #0f4c81;
            --view-class-light: #e3f2fd;
            --view-border: #edf2f7;
            --view-text-dark: #2d3748;
            --view-text-muted: #718096;
        }

        .main-content {
            margin-right: 280px;
            padding: 35px;
            margin-top: 20px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            margin-top: 20px;
        }

        .page-title h2 {
            font-size: 24px;
            color: var(--view-class-primary);
            margin: 0 0 5px 0;
            font-weight: 700;
        }

        .page-title p {
            margin: 0;
            color: var(--view-text-muted);
            font-size: 13px;
        }

        /* Modern Glassmorphism Info Layout */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 25px;
            margin-bottom: 35px;
        }

        .info-premium-card {
            background: #ffffff;
            border: 1px solid var(--view-border);
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.02);
            position: relative;
            overflow: hidden;
        }

        .info-premium-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 6px;
            height: 100%;
            background: var(--view-class-primary);
        }

        .info-header-title {
            font-size: 22px;
            color: var(--view-class-primary);
            margin-top: 0;
            margin-bottom: 25px;
            font-weight: 700;
        }

        .meta-list {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .meta-icon {
            width: 42px;
            height: 42px;
            background: var(--view-class-light);
            color: var(--view-class-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            font-size: 16px;
        }

        .meta-text span {
            display: block;
            font-size: 12px;
            color: var(--view-text-muted);
            margin-bottom: 2px;
        }

        .meta-text strong {
            font-size: 14px;
            color: var(--view-text-dark);
        }

        /* Circular Counter Card */
        .counter-premium-card {
            background: white;
            border: 1px solid var(--view-border);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.02);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
        }

        .circle-progress {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: var(--view-class-light);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            border: 4px solid #fff;
            box-shadow: 0 0 15px var(--view-class-light);
        }

        .circle-progress .number {
            font-size: 32px;
            font-weight: 800;
            color: var(--view-class-primary);
        }

        .counter-label {
            font-size: 14px;
            font-weight: 600;
            color: var(--view-text-dark);
        }

        /* Elegant Table Section */
        .table-card {
            background: white;
            border: 1px solid var(--view-border);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.02);
        }

        .table-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .table-card-header h3 {
            margin: 0;
            font-size: 16px;
            color: var(--view-text-dark);
            font-weight: 700;
        }

        .table-card table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0 10px;
            text-align: right;
        }

        .table-card th {
            padding: 15px;
            color: var(--view-text-muted);
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            border-bottom: 1px solid var(--view-border);
        }

        .table-card td {
            padding: 15px;
            background: #fff;
            border-top: 1px solid var(--view-border);
            border-bottom: 1px solid var(--view-border);
            font-size: 14px;
            transition: all 0.2s;
        }

        .table-card tr td:first-child {
            border-top-right-radius: 12px;
            border-bottom-right-radius: 12px;
            border-left: none;
            border-right: 1px solid var(--view-border);
        }

        .table-card tr td:last-child {
            border-top-left-radius: 12px;
            border-bottom-left-radius: 12px;
            border-right: none;
            border-left: 1px solid var(--view-border);
        }

        .table-card tr:hover td {
            background: #fdfeff;
            border-color: #cbd5e0;
        }

        /* Action Buttons */
        .btn-action-view {
            width: 32px;
            height: 32px;
            background-color: var(--view-class-light);
            color: var(--view-class-primary);
            border: none;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
        }

        .btn-action-view:hover {
            background-color: var(--view-class-primary);
            color: white;
            transform: scale(1.05);
        }

        .btn-back {
            background: white;
            color: var(--view-text-muted);
            border: 1px solid var(--view-border);
            padding: 8px 16px;
            border-radius: 10px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }

        .btn-back:hover {
            background: #f7fafc;
            color: var(--view-text-dark);
            border-color: #cbd5e0;
        }

        /* Soft Badges */
        .status-badge {
            padding: 6px 14px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        .badge-success { background: #e6fffa; color: #319795; }
        .badge-danger { background: #fff5f5; color: #e53e3e; }
        .badge-active-class { background: #ebf8ff; color: #2b6cb0; }

        /*halaqah*/
        .class-actions{

                display:flex;

                gap:12px;

                margin:20px 0;

                flex-wrap:wrap;

            }

            .class-actions .btn{

                padding:12px 20px;

                border-radius:10px;

                text-decoration:none;

                color:#fff;

                font-weight:600;

            }

            .btn-primary{

                background:#2563eb;

            }

            .btn-success{

                background:#16a34a;

            }

            .btn-warning{

                background:#f59e0b;

            }
    </style>
</head>

<body>

    <?php include '../includes/sidebar.php'; ?>

    <div class="main-content">

        <!-- Topbar -->
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>بيانات وفهرس الفصل... </h2>
            <!--<div class="search-box">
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
                    </div>
                </div>-->
                <div class="profile-wrapper">
                    <div class="profile" id="profileBtn">
                        <i class="fas fa-user"></i>
                        <span><?php echo htmlspecialchars($_SESSION['username'] ?? 'المدير'); ?></span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="profile-menu" id="profileMenu">
                        <a href="#"><i class="fas fa-user"></i> الملف الشخصي</a>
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

        <!-- Page Header -->
        <div class="page-header">
            <div class="page-title">
                <h2>بيانات وفهرس الفصل</h2>
                <p>مراجعة شاملة لبيانات الفصل الدراسي والطلاب الملتحقين به</p>
            </div>
            <a href="class_list.php" class="btn-back"><i class="fas fa-chevron-right"></i> العودة للقائمة</a>
        </div>

        <!-- 📊 Dashboard Layout Grid -->
        <div class="dashboard-grid">
            
            <!-- Card 1: Details -->
            <div class="info-premium-card">
                <h3 class="info-header-title"><?= htmlspecialchars($class['class_name']) ?></h3>
                
                <div class="meta-list">
                    <div class="meta-item">
                        <div class="meta-icon"><i class="fas fa-hashtag"></i></div>
                        <div class="meta-text">
                            <span>كود الفصل الخاص</span>
                            <strong><?= htmlspecialchars($class['class_code'] ?? 'CLS-'.$class['id']) ?></strong>
                        </div>
                    </div>

                    <div class="meta-item">
                        <div class="meta-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                        <div class="meta-text">
                            <span>المعلم المسؤول</span>
                            <strong><?= htmlspecialchars($class['teacher_name'] ?? 'لم يتم التعيين بعد') ?></strong>
                        </div>
                    </div>

                    <div class="meta-item">
                        <div class="meta-icon"><i class="fas fa-shield-alt"></i></div>
                        <div class="meta-text">
                            <span>حالة النظام</span>
                            <strong>
                                <?php if (($class['status'] ?? 'active') == 'active'): ?>
                                    <span class="status-badge badge-active-class">نشط ومتاح</span>
                                <?php else: ?>
                                    <span class="status-badge badge-danger">مغلق مؤقتاً</span>
                                <?php endif; ?>
                            </strong>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Card 2: Counter -->
            <div class="counter-premium-card">
                <div class="circle-progress">
                    <span class="number"><?= $total_students_in_class ?></span>
                </div>
                <span class="counter-label">طالب مقيد بالفصل</span>
            </div>

        </div>

        <!-- SUBAC CONTROL CENTER -->
         <div class="class-actions">

            <a href="subac_control_center.php?class_id=<?= $class['id']; ?>" class="btn btn-primary">
                <i class="fas fa-microphone"></i>
                SUBAC CONTROL CENTER
            </a>

        </div>

        <!-- 📑 Student Table Card -->
        <div class="table-card">
            <div class="table-card-header">
                <h3><i class="fas fa-users" style="color: var(--view-class-primary); margin-left: 8px;"></i> الطلاب الحاليين في هذا الفصل</h3>
            </div>

            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr>
                            <th>كود الطالب</th>
                            <th>الاسم الكامل</th>
                            <th>الجنس</th>
                            <th>الحالة</th>
                            <th style="text-align: center;">الملف الشخصي</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($total_students_in_class > 0): ?>
                            <?php foreach ($students as $student): ?>
                                <tr>
                                    <td><strong style="color: var(--view-class-primary);"><?= htmlspecialchars($student['student_code']) ?></strong></td>
                                    <td style="font-weight: 600;"><?= htmlspecialchars($student['full_name']) ?></td>
                                    <td><?= $student['gender'] == 'Male' ? 'ذكر' : 'أنثى' ?></td>
                                    <td>
                                        <?php if (($student['status'] ?? 'active') == 'active'): ?>
                                            <span class="status-badge badge-success">نشط</span>
                                        <?php else: ?>
                                            <span class="status-badge badge-danger">موقوف</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: center;">
                                        <a href="view_student.php?id=<?= $student['id'] ?>" class="btn-action-view" title="عرض الملف">
                                            <i class="fa-solid fa-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; padding: 40px; color: var(--view-text-muted); font-style: italic;">
                                    <i class="fas fa-folder-open" style="font-size: 24px; display: block; margin-bottom: 10px; color: #cbd5e0;"></i>
                                    لا يوجد أي طلاب مسجلين في هذا الفصل حالياً.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <script src="../assets/js/dashboard.js"></script>
</body>
</html>