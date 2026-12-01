<?php
// Xaqiijinta amniga iyo xiriirka database-ka
require_once '../includes/auth.php'; 
require_once '../db.php';

// Hubi in qofka soo galay uu yahay Macalin
if (isset($_SESSION['role']) && $_SESSION['role'] !== 'teacher') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$error_message = '';
$class_info = null;

// Variables-ka xogta fasalka
$students_count = 0;
$halaqat_count = 0;

// Xaadirinta Maanta (Attendance Summary)
$present_count = 0;
$absent_count = 0;
$late_count = 0;
$excused_count = 0;

try {
    // 1. Soo aqri xogta Macalinka iyo Fasalka loo xilsaaray
    $stmt_teacher = $conn->prepare("
        SELECT t.id AS teacher_id, t.class_id, c.class_name, c.class_code, u.full_name AS teacher_name 
        FROM teachers t
        INNER JOIN users u ON t.user_id = u.id
        LEFT JOIN classes c ON t.class_id = c.id
        WHERE t.user_id = ?
    ");
    $stmt_teacher->execute([$user_id]);
    $class_info = $stmt_teacher->fetch(PDO::FETCH_ASSOC);

    if (!$class_info) {
        $error_message = "خطأ: لم يتم العثور على ملف تعريف المعلم الخاص بك.";
    } elseif (empty($class_info['class_id'])) {
        $error_message = "تنبيه: لم يتم ربط حسابك بأي فصل دراسي حالياً.";
    } else {
        $class_id = intval($class_info['class_id']);
        
        // 2. Tirada Ardayda Fasalka
        $stmt_stud = $conn->prepare("SELECT COUNT(*) FROM students WHERE class_id = ?");
        $stmt_stud->execute([$class_id]);
        $students_count = $stmt_stud->fetchColumn();

        // 3. (Halaqat-ta la tirtiray — Subac hadda si toos ah fasalka ayuu ugu dhisan yahay)

        // 4. Kuleejka Xaadirinta Maanta (Today's Attendance Summary)
        $stmt_att = $conn->prepare("
            SELECT 
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused
            FROM attendance a
            INNER JOIN students s ON a.student_id = s.id
            WHERE s.class_id = ? AND a.attendance_date = CURRENT_DATE()
        ");
        $stmt_att->execute([$class_id]);
        $att_summary = $stmt_att->fetch(PDO::FETCH_ASSOC);
        
        if ($att_summary) {
            $present_count = intval($att_summary['present']);
            $absent_count = intval($att_summary['absent']);
            $late_count = intval($att_summary['late']);
            $excused_count = intval($att_summary['excused']);
        }
    }
} catch (PDOException $e) {
    $error_message = "خطأ في قاعدة البيانات: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بيانات فصلي | Alkhalil System</title>
    <!-- CSS-ka rasmiga ah ee mashruuca -->
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --dark-blue: #0A192F;
            --secondary: #10B981;
            --warning-yellow: #eab308;
            --danger-red: #dc3545;
            --soft-bg: #f8fafc;
        }

        .class-header-card {
            background: linear-gradient(135deg, var(--dark-blue) 0%, #1e3a5f 100%);
            color: white;
            padding: 30px;
            border-radius: 18px;
            margin-top: 25px;
            box-shadow: 0 4px 15px rgba(10, 25, 47, 0.1);
        }

        .class-header-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            padding-top: 20px;
        }

        .info-block h4 {
            color: #cbd5e1;
            font-size: 13px;
            margin-bottom: 5px;
            font-weight: 400;
        }

        .info-block p {
            font-size: 18px;
            font-weight: 600;
            margin: 0;
        }

        /* Attendance Progress Bars styling */
        .attendance-box {
            background: white;
            padding: 25px;
            border-radius: 18px;
            box-shadow: 0 5px 20px rgba(0,0,0,.04);
            margin-top: 25px;
        }

        .attendance-grid-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }

        .status-pill {
            padding: 15px;
            border-radius: 12px;
            background: var(--soft-bg);
            border-right: 4px solid #cbd5e1;
        }

        .status-pill.p-present { border-right-color: var(--secondary); background: #f0fdf4; }
        .status-pill.p-absent { border-right-color: var(--danger-red); background: #fef2f2; }
        .status-pill.p-late { border-right-color: var(--warning-yellow); background: #fefce8; }
        .status-pill.p-excused { border-right-color: #3b82f6; background: #eff6ff; }

        .status-pill h5 { margin: 0; color: #64748b; font-size: 13px; }
        .status-pill p { margin: 5px 0 0 0; font-size: 22px; font-weight: 700; color: #1e293b; }

        /* Quick Action Row section styling */
        .actions-section-title {
            font-size: 16px;
            color: var(--dark-blue);
            margin: 30px 0 15px 0;
            font-weight: 600;
        }

        .quick-nav-links-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 15px;
        }

        .nav-btn-tile {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 15px;
            padding: 20px 15px;
            text-align: center;
            text-decoration: none;
            color: #334155;
            font-weight: 600;
            font-size: 14px;
            transition: .3s;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.02);
        }

        .nav-btn-tile i {
            font-size: 24px;
            color: var(--dark-blue);
        }

        .nav-btn-tile:hover {
            border-color: var(--secondary);
            background: var(--secondary);
            color: white;
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(16, 185, 129, 0.15);
        }

        .nav-btn-tile:hover i {
            color: white;
        }

        .alert-bar {
            background: #fee2e2; color: #991b1b; padding: 15px; border-radius: 12px;
            margin-top: 25px; border-right: 5px solid var(--danger-red); font-weight: bold;
        }
    </style>
</head>

<body>

    <!-- Wac Sidebar-ka saxda ah ee Macalinka -->
    <?php include('../includes/sidebar_teacher.php'); ?>

    <div class="main-content">
        
        <!-- Topbar Area -->
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>إدارة الفصل الدراسي</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?php echo htmlspecialchars($_SESSION['username']); ?></span>
                </div>
            </div>
        </header>

        <!-- Alert Error Center -->
        <?php if (!empty($error_message)): ?>
            <div class="alert-bar">
                <i class="fas fa-triangle-exclamation"></i> <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <?php if ($class_info && $class_id > 0): ?>
            
            <!-- Class Core Identity Card -->
            <div class="class-header-card">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <span style="background: rgba(255,255,255,0.15); padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: bold;">الفصل الحالي الموكل إليك</span>
                        <h2 style="margin: 10px 0 0 0; font-size: 26px;"><?= htmlspecialchars($class_info['class_name']) ?></h2>
                    </div>
                    <i class="fas fa-school" style="font-size: 45px; opacity: 0.2;"></i>
                </div>

                <div class="class-header-grid">
                    <div class="info-block">
                        <h4>كود الفصل</h4>
                        <p><?= htmlspecialchars($class_info['class_code']) ?></p>
                    </div>
                    <div class="info-block">
                        <h4>المعلم المسؤول</h4>
                        <p><?= htmlspecialchars($class_info['teacher_name']) ?></p>
                    </div>
                    <div class="info-block">
                        <h4>إجمالي الطلاب</h4>
                        <p><?= intval($students_count) ?> طالب</p>
                    </div>
                    <div class="info-block">
                        <h4>السبق الجماعي</h4>
                        <p><a href="subac_control_center.php" style="color:#fff;background:#6d28d9;padding:6px 14px;border-radius:8px;font-size:13px;text-decoration:none;display:inline-flex;align-items:center;gap:6px;"><i class="fas fa-microphone"></i> SUBAC CONTROL CENTER</a></p>
                    </div>
                </div>
            </div>

            <!-- Today's Attendance Realtime Summary Panel -->
            <div class="attendance-box">
                <h3 style="margin-top: 0; font-size: 16px; color: var(--dark-blue); display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-chart-simple" style="color: var(--secondary);"></i>
                    ملخص حضور وغياب الفصل (اليوم)
                </h3>
                
                <div class="attendance-grid-summary">
                    <div class="status-pill p-present">
                        <h5>الحاضرين</h5>
                        <p><?= $present_count ?></p>
                    </div>
                    <div class="status-pill p-absent">
                        <h5>الغائبين</h5>
                        <p><?= $absent_count ?></p>
                    </div>
                    <div class="status-pill p-late">
                        <h5>المتأخرين</h5>
                        <p><?= $late_count ?></p>
                    </div>
                    <div class="status-pill p-excused">
                        <h5>المعذورين</h5>
                        <p><?= $excused_count ?></p>
                    </div>
                </div>
            </div>


        <?php endif; ?>
    </div>

    <script src="../assets/js/dashboard.js"></script>
</body>
</html>