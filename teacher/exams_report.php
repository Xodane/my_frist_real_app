<?php
require_once '../includes/auth.php'; // Xaqiijinta nidaamka gelitaanka
require_once '../db.php';            // Ku xirnaanta database-ka[cite: 2]
require_once '../includes/teacher_functions.php'; // Macluumaadka macalinka[cite: 2]

// Xaqiiji in isticmaaluhu yahay Macalin kaliya[cite: 2]
if (($_SESSION['role'] ?? '') !== 'teacher') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$teacher_info = getTeacherProfile($conn, $user_id); //[cite: 2]

// Haddii macalinku uusan lahayn fasal, dib u celi[cite: 2]
if (!$teacher_info || empty($teacher_info['class_id'])) {
    header("Location: dashboard.php");
    exit();
}

$class_id = intval($teacher_info['class_id']); // Aqoonsiga fasalka macalinka[cite: 2]
$error_message = '';

// 1. Soo xaredo liiska ardayda fasalkan oo kaliya si loogu isticmaalo Dropdown Filter-ka
try {
    $stmt_students = $conn->prepare("SELECT id, full_name FROM students WHERE class_id = ? AND status='active' ORDER BY full_name ASC");
    $stmt_students->execute([$class_id]);
    $my_students_list = $stmt_students->fetchAll(PDO::FETCH_ASSOC);

    // Noocyada imtixaanada (templates) ee fasalkan laga qaaday
    $stmt_types = $conn->prepare("SELECT DISTINCT es.exam_template_id FROM exam_sessions es WHERE es.class_id = ?");
    $stmt_types->execute([$class_id]);
    $exam_types = $stmt_types->fetchAll(PDO::FETCH_COLUMN);
    $templateNames = $conn->query("SELECT id, name FROM exam_templates")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    error_log('[teacher/exams_report.php] ' . $e->getMessage());
    $error_message = "Cillad xogta dropdown-ka ah";
}

// 2. Xogta warbixinta — ka timaadda workflow-ga cusub (sessions + lajna evaluations)
$filters = ['class_id' => $class_id];
if (!empty($_GET['template_id']))  $filters['template_id'] = intval($_GET['template_id']);
if (!empty($_GET['student_id']))   $filters['student_id']  = intval($_GET['student_id']);
if (!empty($_GET['date_from']))    $filters['date_from']   = $_GET['date_from'];
if (!empty($_GET['date_to']))      $filters['date_to']     = $_GET['date_to'];

$metrics = ['total_requests' => 0, 'pending' => 0, 'waiting' => 0, 'completed' => 0, 'passed' => 0, 'failed' => 0, 'repeat_count' => 0];
$exam_records = [];
$top_student = null;
$score_stats = ['highest' => 0, 'lowest' => 0, 'average' => 0];

try {
    require_once '../includes/exam_functions.php';
    $raw = examGetResultsList($conn, $filters);
    $studentScores = [];
    $allScores = [];

    foreach ($raw as $r) {
        $metrics['total_requests']++;
        $done = ($r['status'] === 'completed');
        $score = $done ? (int)$r['final_score'] : 0;
        if ($done) {
            $metrics['completed']++;
            if ($score >= 50) $metrics['passed']++; else $metrics['failed']++;
            $allScores[] = $score;
            $studentScores[$r['student_name']][] = $score;
        } else {
            $metrics['pending']++;
        }
        $exam_records[] = [
            'student_code'       => $r['student_code'] ?? '',
            'student_name'       => $r['student_name'],
            'total_score'        => $score,
            'max_possible_score' => 100,
            'percentage'         => $done ? $score : 0,
            'grade'              => '—',
            'decision'           => $done ? ($score >= 50 ? 'Passed' : 'Failed') : 'Pending',
            'exam_date'          => $r['exam_date'],
        ];
    }

    if ($allScores) {
        $score_stats = [
            'highest' => max($allScores),
            'lowest'  => min($allScores),
            'average' => round(array_sum($allScores) / count($allScores), 1),
        ];
        $best = null; $bestAvg = -1;
        foreach ($studentScores as $name => $list) {
            $avg = array_sum($list) / count($list);
            if ($avg > $bestAvg) { $bestAvg = $avg; $best = $name; }
        }
        $top_student = ['full_name' => $best, 'avg_score' => round($bestAvg, 1)];
    }
} catch (PDOException $e) {
    error_log('[teacher/exams_report.php] ' . $e->getMessage());
    $error_message = "Cillad ayaa ku dhacday keenista warbixinta";
    $exam_records = [];
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير امتحانات الفصل | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { 
            --dark-blue: #0f4c81; --green: #16a34a; --danger: #dc3545; 
            --warning: #f59e0b; --info: #3b82f6; --slate: #64748b; 
        }
        .page-header {
            display: flex; justify-content: space-between; align-items: center;
            background: #fff; padding: 20px 25px; margin: 20px; border-radius: 15px; box-shadow: 0 2px 10px rgba(0,0,0,.05);
        }
        .page-header h2 { margin: 0; color: var(--dark-blue); font-size: 21px; }
        .page-header h2 i { margin-left: 10px; color: var(--info); }
        
        /* Metrics Grid style */
        .metrics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 15px; margin: 20px; }
        .metric-card { background: #fff; padding: 15px; border-radius: 10px; text-align: center; box-shadow: 0 2px 8px rgba(0,0,0,.04); border-top: 4px solid var(--slate); }
        .metric-card h3 { margin: 0; font-size: 22px; color: #1e293b; }
        .metric-card p { margin: 5px 0 0; font-size: 11px; color: var(--slate); font-weight: bold; }
        .metric-card.total { border-top-color: var(--dark-blue); }
        .metric-card.pending { border-top-color: var(--warning); }
        .metric-card.waiting { border-top-color: var(--info); }
        .metric-card.completed { border-top-color: #8b5cf6; }
        .metric-card.passed { border-top-color: var(--green); }
        .metric-card.failed { border-top-color: var(--danger); }
        .metric-card.repeat { border-top-color: #ec4899; }

        /* Stats Breakdown Style */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 15px; margin: 20px; }
        .stats-card { background: #f8fafc; border: 1px solid #e2e8f0; padding: 15px; border-radius: 10px; }
        .stats-card h4 { margin: 0 0 10px 0; font-size: 13px; color: var(--dark-blue); border-bottom: 1px solid #e2e8f0; padding-bottom: 5px; }
        .stats-card .value { font-size: 15px; font-weight: bold; color: #334155; }

        /* Filter Form Component */
        .filter-card { background: white; padding: 25px; border-radius: 15px; box-shadow: 0 2px 10px rgba(0,0,0,.05); margin: 20px; }
        .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { font-size: 13px; color: var(--slate); margin-bottom: 6px; font-weight: 600; }
        .form-control { padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; }

        .filter-actions { display: flex; justify-content: space-between; align-items: center; margin-top: 20px; padding-top: 15px; border-top: 1px solid #f1f5f9; flex-wrap: wrap; gap: 10px; }
        .btn-group { display: flex; gap: 10px; }
        .btn { padding: 10px 18px; border-radius: 8px; border: none; font-weight: bold; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; font-size: 14px; text-decoration: none; }
        .btn-primary { background: var(--dark-blue); color: white; }
        .btn-secondary { background: var(--slate); color: white; }
        .btn-print { background: #3b82f6; color: white; }
        .btn-excel { background: var(--green); color: white; }

        /* Report Table Styling */
        .report-container { background: #fff; border-radius: 15px; padding: 25px; box-shadow: 0 2px 10px rgba(0,0,0,.05); margin: 20px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: right; }
        th { background: #f8fafc; color: #475569; padding: 14px 15px; font-size: 13px; border-bottom: 2px solid #e2e8f0; }
        td { padding: 12px 15px; border-bottom: 1px solid #edf2f7; font-size: 14px; }
        
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; display: inline-block; }
        .bg-passed { background: #dcfce7; color: #15803d; }
        .bg-failed { background: #ffeeef; color: #dc3545; }
        .bg-pending { background: #fef9c3; color: #a16207; }
        .bg-repeat { background: #fce7f3; color: #9d174d; }

        @media print {
            .sidebar, .topbar, .filter-card, .btn, .filter-actions { display: none !important; }
            .main-content { margin: 0 !important; padding: 0 !important; width: 100% !important; }
            .report-container { box-shadow: none; padding: 0; margin: 0; }
            th { background: #e2e8f0 !important; color: #000 !important; }
        }
    </style>
</head>

<body>

    <!-- Include Teacher Sidebar Component[cite: 2] -->
    <?php include('../includes/sidebar_teacher.php'); ?>

    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>بوابة المعلم الإلكترونية</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?= htmlspecialchars($teacher_info['full_name']) ?></span> <!--[cite: 2] -->
                </div>
            </div>
        </header>

        <div class="page-header">
            <h2><i class="fas fa-graduation-cap"></i> تقرير نتائج اختبارات فصل: <?= htmlspecialchars($teacher_info['class_name'] ?? '') ?></h2> <!--[cite: 2] -->
            <a href="report_index.php" class="btn-back">
            <i class="fas fa-arrow-right"></i> العودة للقائمة
            </a>
        </div>

        <?php if (!empty($error_message)): ?>
            <div style="margin:20px; padding:15px; background:#f8d7da; color:#721c24; border-radius:10px; border-right:5px solid var(--danger); font-weight:bold;">
                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <!-- SCOPED CLASS METRICS GRID -->
        <div class="metrics-grid">
            <div class="metric-card total">
                <h3><?= intval($metrics['total_requests'] ?? 0) ?></h3>
                <p>Total Exam Requests</p>
            </div>
            <div class="metric-card pending">
                <h3><?= intval($metrics['pending'] ?? 0) ?></h3>
                <p>Pending</p>
            </div>
            <div class="metric-card waiting">
                <h3><?= intval($metrics['waiting'] ?? 0) ?></h3>
                <p>Waiting</p>
            </div>
            <div class="metric-card completed">
                <h3><?= intval($metrics['completed'] ?? 0) ?></h3>
                <p>Completed</p>
            </div>
            <div class="metric-card passed">
                <h3 style="color: var(--green);"><?= intval($metrics['passed'] ?? 0) ?></h3>
                <p>Passed</p>
            </div>
            <div class="metric-card failed">
                <h3 style="color: var(--danger);"><?= intval($metrics['failed'] ?? 0) ?></h3>
                <p>Failed</p>
            </div>
            <div class="metric-card repeat">
                <h3><?= intval($metrics['repeat_count'] ?? 0) ?></h3>
                <p>Repeat</p>
            </div>
        </div>

        <!-- CLASS STATISTICS BREAKDOWN -->
        <div class="stats-grid">
            <div class="stats-card">
                <h4>الطالب الأعلى معدلاً في فصلي (Top Student)</h4>
                <div class="value"><?= $top_student ? htmlspecialchars($top_student['full_name'])." (".$top_student['avg_score']."%)" : '—' ?></div>
            </div>
            <div class="stats-card">
                <h4>معدل ونطاق درجات طلابي (Average Exam Score)</h4>
                <div class="value">
                    <span style="color:var(--green)">الأعلى: <?= $score_stats['highest'] ?? 0 ?>%</span> | 
                    <span style="color:var(--danger)">الأدنى: <?= $score_stats['lowest'] ?? 0 ?>%</span> | 
                    <span style="color:var(--info)">المعدل العام: <?= $score_stats['average'] ?? 0 ?>%</span>
                </div>
            </div>
        </div>

        <!-- FILTERS COMPONENT FOR TEACHER -->
        <div class="filter-card">
            <form method="GET" action="">
                <div class="filter-grid">
                    <div class="form-group">
                        <label>نوع الامتحان (Exam Type)</label>
                        <select name="template_id" class="form-control">
                            <option value="">كل الأنواع المتاحة</option>
                            <?php foreach ($exam_types as $type): ?>
                                <option value="<?= htmlspecialchars($type) ?>" <?= (isset($_GET['template_id']) && $_GET['template_id'] == $type) ? 'selected' : '' ?>><?= htmlspecialchars($templateNames[$type] ?? ('#'.$type)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>تحديد طالب من الفصل</label>
                        <select name="student_id" class="form-control">
                            <option value="">كل طلاب الفصل</option>
                            <?php foreach ($my_students_list as $st): ?>
                                <option value="<?= $st['id'] ?>" <?= (isset($_GET['student_id']) && $_GET['student_id'] == $st['id']) ? 'selected' : '' ?>><?= htmlspecialchars($st['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>من تاريخ</label>
                        <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>إلى تاريخ</label>
                        <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
                    </div>
                </div>

                <div class="filter-actions">
                    <div class="btn-group">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> تصفية الفصل</button>
                        <a href="exams_report.php" class="btn btn-secondary"><i class="fas fa-undo"></i> إعادة تعيين</a>
                    </div>
                    <div class="btn-group">
                        <button type="button" onclick="window.print()" class="btn btn-print"><i class="fas fa-print"></i> طباعة النتيجة</button>
                        <button type="button" onclick="exportClassExamsToExcel('teacher_exam_table')" class="btn btn-excel"><i class="fas fa-file-excel"></i> تصدير Excel</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- MAIN DATA TABLE AREA -->
        <div class="report-container">
            <table id="teacher_exam_table">
                <thead>
                    <tr>
                        <th>كود الطالب</th>
                        <th>اسم الطالب</th>
                        <th>الدرجة المحققة</th>
                        <th>النسبة المئوية</th>
                        <th>التقدير (Grade)</th>
                        <th>القرار (Decision)</th>
                        <th>تاريخ الامتحان</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($exam_records)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 40px; color: var(--slate);">لا توجد سجلات امتحانات لطلابك مطابقة للفلاتر حالياً.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($exam_records as $row): ?>
                            <tr>
                                <td style="font-weight: bold; color: var(--dark-blue);"><?= htmlspecialchars($row['student_code']) ?></td>
                                <td style="font-weight: bold;"><?= htmlspecialchars($row['student_name']) ?></td>
                                <td style="font-weight:600;"><?= intval($row['total_score']) ?> / <?= intval($row['max_possible_score']) ?></td>
                                <td style="font-weight: bold; color: var(--dark-blue);"><?= htmlspecialchars($row['percentage']) ?>%</td>
                                <td><span class="pill" style="background:#f1f5f9; color:#334155; padding: 2px 7px; border-radius:5px; font-weight:600;"><?= htmlspecialchars($row['grade'] ?? '—') ?></span></td>
                                <td>
                                    <?php 
                                        $decision_class = 'bg-pending';
                                        if($row['decision'] == 'Passed') $decision_class = 'bg-passed';
                                        if($row['decision'] == 'Failed') $decision_class = 'bg-failed';
                                        if($row['decision'] == 'Repeat') $decision_class = 'bg-repeat';
                                    ?>
                                    <span class="badge <?= $decision_class ?>"><?= htmlspecialchars($row['decision'] ?? 'Pending') ?></span>
                                </td>
                                <td style="font-size: 13px; color: var(--slate);"><?= htmlspecialchars(date('Y-m-d', strtotime($row['exam_date']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Excel Export Script JS -->
    <script>
        function exportClassExamsToExcel(tableID, filename = 'My_Class_Exam_Report') {
            let tableSelect = document.getElementById(tableID);
            let tableHTML = tableSelect.outerHTML.replace(/ /g, '%20');
            filename = filename + '.xls';
            let downloadLink = document.createElement("a");
            document.body.appendChild(downloadLink);
            downloadLink.href = 'data:application/vnd.ms-excel;charset=utf-8,\ufeff' + tableHTML;
            downloadLink.download = filename;
            downloadLink.click();
        }
    </script>
    <script src="../assets/js/dashboard.js"></script>
</body>

</html>