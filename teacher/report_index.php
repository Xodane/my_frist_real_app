<?php
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/teacher_functions.php';
require_once '../includes/report_functions.php';

if ($_SESSION['role'] !== 'teacher') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$teacher_info = getTeacherProfile($conn, $user_id);

if (!$teacher_info || empty($teacher_info['class_id'])) {
    header("Location: dashboard.php");
    exit();
}

$class_id = intval($teacher_info['class_id']);
$attendance = getClassAttendanceStats($conn, $class_id);
$exam_stats = getClassExamStats($conn, $class_id);
$quran_summary = getClassQuranSummary($conn, $class_id);
$top_students = getTopAttendanceStudents($conn, $class_id, 5);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقارير | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { --dark-blue: #0f4c81; --green: #16a34a; --danger: #dc3545; --warning: #f59e0b; }
        .page-header {
            display: flex; justify-content: space-between; align-items: center;
            background: #fff; padding: 20px 25px; margin: 20px; border-radius: 15px; box-shadow: 0 2px 10px rgba(0,0,0,.08);
        }
        .page-header h2 { margin: 0; color: var(--dark-blue); font-size: 22px; }
        .page-header h2 i { margin-left: 10px; color: var(--green); }
        .card { background: #fff; border-radius: 15px; padding: 25px; box-shadow: 0 2px 10px rgba(0,0,0,.08); margin: 20px; }
        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px; margin-bottom: 25px;
        }
        .stat-card {
            background: #f8f9fa; padding: 20px; border-radius: 12px; text-align: center;
            border-right: 4px solid var(--dark-blue);
        }
        .stat-card .number { font-size: 28px; font-weight: bold; color: var(--dark-blue); }
        .stat-card .label { font-size: 13px; color: #64748b; margin-top: 5px; }
        .report-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px; margin-top: 20px;
        }
        .report-card {
            background: #fff; border-radius: 12px; padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,.06); text-decoration: none;
            border: 1px solid #eee; transition: transform 0.2s;
            display: block;
        }
        .report-card:hover { transform: translateY(-3px); box-shadow: 0 4px 15px rgba(0,0,0,.1); }
        .report-card .icon { font-size: 28px; color: var(--dark-blue); margin-bottom: 8px; }
        .report-card h4 { margin: 0; color: var(--dark-blue); }
        .report-card p { color: #64748b; font-size: 13px; margin: 5px 0 0; }
        .view-only-badge {
            display: inline-block; padding: 2px 10px; background: #eaf2fb; color: var(--dark-blue);
            border-radius: 12px; font-size: 11px;
        }
        .no-data { text-align: center; padding: 30px; color: #777; }
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>
    <?php include('../includes/sidebar_teacher.php'); ?>
    
    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>التقارير</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?= htmlspecialchars($teacher_info['full_name'] ?? 'المعلم') ?></span>
                </div>
            </div>
        </header>
        
        <div class="page-header">
            <h2><i class="fas fa-chart-pie"></i> التقارير - فصل: <?= htmlspecialchars($teacher_info['class_name'] ?? '') ?></h2>
            <span class="view-only-badge">
                <i class="fas fa-eye"></i> عرض فقط
            </span>
        </div>
        
        <!-- Quick Stats -->
        <div class="card">
            <div class="stats-grid">
                <div class="stat-card" style="border-right-color: var(--green);">
                    <div class="number"><?= $attendance['percentage'] ?? 0 ?>%</div>
                    <div class="label">نسبة الحضور</div>
                </div>
                <div class="stat-card" style="border-right-color: var(--warning);">
                    <div class="number"><?= $exam_stats['total'] ?? 0 ?></div>
                    <div class="label">عدد الامتحانات</div>
                </div>
                <div class="stat-card" style="border-right-color: var(--dark-blue);">
                    <div class="number"><?= number_format($exam_stats['avg_score'] ?? 0, 1) ?>%</div>
                    <div class="label">متوسط الدرجات</div>
                </div>
                <div class="stat-card" style="border-right-color: var(--green);">
                    <div class="number"><?= number_format($quran_summary['avg_completed_juz'] ?? 0, 1) ?></div>
                    <div class="label">متوسط الأجزاء المكتملة</div>
                </div>
            </div>
        </div>
        
        <!-- Report Links -->
        <div class="card">
            <h3 style="margin: 0 0 15px; color: var(--dark-blue);">
                <i class="fas fa-file-alt"></i> التقارير المتاحة
            </h3>
            <div class="report-grid">
                <a href="attendance_report.php" class="report-card">
                    <div class="icon"><i class="fas fa-calendar-check"></i></div>
                    <h4>تقرير الحضور</h4>
                    <p>إحصائيات الحضور والغياب للفصل</p>
                </a>
                <a href="quran_progress_report.php" class="report-card">
                    <div class="icon"><i class="fas fa-book-open-reader"></i></div>
                    <h4>تقرير إنجاز القرآن</h4>
                    <p>تقدم الطلاب في الحفظ والمراجعة</p>
                </a>
                <a href="exams_report.php" class="report-card">
                    <div class="icon"><i class="fas fa-clipboard-check"></i></div>
                    <h4>نتائج الامتحانات</h4>
                    <p>نتائج امتحانات الطلاب</p>
                </a>
            </div>
        </div>
        
        <!-- Top Students -->
        <div class="card">
            <h3 style="margin: 0 0 15px; color: var(--dark-blue);">
                <i class="fas fa-trophy"></i> أفضل الطلاب في الحضور
            </h3>
            <?php if (empty($top_students)): ?>
                <div class="no-data">لا توجد بيانات كافية.</div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: right;">
                        <thead>
                            <tr style="background: var(--dark-blue); color: #fff;">
                                <th style="padding: 10px 15px;">#</th>
                                <th style="padding: 10px 15px;">اسم الطالب</th>
                                <th style="padding: 10px 15px;">نسبة الحضور</th>
                                <th style="padding: 10px 15px;">حاضر</th>
                                <th style="padding: 10px 15px;">الإجمالي</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $n = 1; foreach ($top_students as $student): ?>
                                <tr style="border-bottom: 1px solid #eee;">
                                    <td style="padding: 8px 15px;"><?= $n++ ?></td>
                                    <td style="padding: 8px 15px; font-weight: bold;"><?= htmlspecialchars($student['full_name']) ?></td>
                                    <td style="padding: 8px 15px; color: var(--green); font-weight: bold;"><?= $student['attendance_percentage'] ?>%</td>
                                    <td style="padding: 8px 15px;"><?= $student['present'] ?></td>
                                    <td style="padding: 8px 15px;"><?= $student['total_days'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
</body>
</html>