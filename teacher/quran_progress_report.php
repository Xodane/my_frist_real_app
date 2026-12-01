<?php
require_once '../includes/auth.php'; // Xaqiijinta in qofku jiro
require_once '../db.php';            // Ku xirnaanta database-ka
require_once '../includes/teacher_functions.php'; // Soo helida macluumaadka macalinka[cite: 2]
require_once '../includes/quran_functions.php';   // Magacyada suuradaha Qur'anka[cite: 2]

// Xaqiiji in isticmaaluhu yahay Macalin kaliya[cite: 2]
if (($_SESSION['role'] ?? '') !== 'teacher') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$teacher_info = getTeacherProfile($conn, $user_id); //[cite: 2]

// Haddii macalinku uusan lahayn fasal u xiran, dib ugu celi dashboard-ka[cite: 2]
if (!$teacher_info || empty($teacher_info['class_id'])) {
    header("Location: dashboard.php");
    exit();
}

$class_id = intval($teacher_info['class_id']); // Aqoonsiga fasalka macalinka[cite: 2]
$error_message = '';
$surahs = quranSurahs(); //[cite: 2]

// 1. Soo xaredo liiska ardayda fasalkan oo kaliya si loogu isticmaalo Dropdown Filter-ka
try {
    $stmt_students = $conn->prepare("SELECT id, full_name FROM students WHERE class_id = ? AND status='active' ORDER BY full_name ASC");
    $stmt_students->execute([$class_id]);
    $my_students_list = $stmt_students->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('[teacher/quran_progress_report.php] ' . $e->getMessage());
    $error_message = "Cillad xogta dropdown-ka ah";
}

// 2. Dhisidda Query-ga warbixinta iyadoo la dhowrayo amniga fasalka (Strict Class-Scope Constraint)
$where_clauses = ["qph.class_id = ?"]; 
$params = [$class_id]; // Qasab waa inuu noqdaa fasalka macalinkan oo kaliya

if (!empty($_GET['student_id'])) {
    $where_clauses[] = "qph.student_id = ?";
    $params[] = intval($_GET['student_id']);
}
if (!empty($_GET['date_from'])) {
    $where_clauses[] = "qph.record_date >= ?";
    $params[] = $_GET['date_from'];
}
if (!empty($_GET['date_to'])) {
    $where_clauses[] = "qph.record_date <= ?";
    $params[] = $_GET['date_to'];
}
if (!empty($_GET['search'])) {
    $where_clauses[] = "(s.full_name LIKE ? OR s.student_code LIKE ?)";
    $params[] = "%" . $_GET['search'] . "%";
    $params[] = "%" . $_GET['search'] . "%";
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

try {
    // Soo saarista xogta hifdiga ee quran_progress_history ee fasalkan gaarka u ah
    $report_query = "
        SELECT 
            qph.*,
            s.full_name AS student_name,
            s.student_code
        FROM quran_progress_history qph
        INNER JOIN students s ON qph.student_id = s.id
        $where_sql
        ORDER BY qph.record_date DESC, qph.id DESC
    ";
    
    $stmt = $conn->prepare($report_query);
    $stmt->execute($params);
    $report_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. CLASS ANALYTICS (Xisaabinta Xogta Sare ee Fasalka nabadgelyadiisa)
    // A. Top Quran Student ee fasalkan gaarka ah
    $top_stmt = $conn->prepare("SELECT s.full_name, MAX(q.completed_juz) as max_juz FROM quran_progress_history q INNER JOIN students s ON q.student_id = s.id WHERE q.class_id = ? GROUP BY q.student_id ORDER BY max_juz DESC LIMIT 1");
    $top_stmt->execute([$class_id]);
    $top_student = $top_stmt->fetch(PDO::FETCH_ASSOC);

    // B. Class Average Memorization
    $avg_stmt = $conn->prepare("SELECT ROUND(AVG(CAST(current_ayah AS UNSIGNED)), 1) as avg_ayah FROM quran_progress_history WHERE class_id = ?");
    $avg_stmt->execute([$class_id]);
    $avg_memo = $avg_stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('[teacher/quran_progress_report.php] ' . $e->getMessage());
    $error_message = "Cillad xogta warbixinta ah";
    $report_records = [];
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير إنجاز القرآن للفصل | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { --dark-blue: #0f4c81; --green: #16a34a; --danger: #dc3545; --slate: #64748b; }
        .page-header {
            display: flex; justify-content: space-between; align-items: center;
            background: #fff; padding: 20px 25px; margin: 20px; border-radius: 15px; box-shadow: 0 2px 10px rgba(0,0,0,.05);
        }
        .page-header h2 { margin: 0; color: var(--dark-blue); font-size: 21px; }
        .page-header h2 i { margin-left: 10px; color: var(--green); }
        
        /* Analytics Cards */
        .analytics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin: 20px; }
        .stat-card { background: #fff; padding: 20px; border-radius: 12px; border-right: 5px solid var(--dark-blue); box-shadow: 0 2px 8px rgba(0,0,0,.04); }
        .stat-card.success { border-right-color: var(--green); }
        .stat-card h4 { margin: 0; color: var(--slate); font-size: 13px; }
        .stat-card p { margin: 10px 0 0; font-size: 16px; font-weight: bold; color: #1e293b; }

        /* Teacher Layout Filters */
        .filter-card { background: white; padding: 25px; border-radius: 15px; box-shadow: 0 2px 10px rgba(0,0,0,.05); margin: 20px; }
        .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; }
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

        /* Data Table */
        .report-container { background: #fff; border-radius: 15px; padding: 25px; box-shadow: 0 2px 10px rgba(0,0,0,.05); margin: 20px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: right; }
        th { background: #f8fafc; color: #475569; padding: 14px 15px; font-size: 13px; border-bottom: 2px solid #e2e8f0; }
        td { padding: 12px 15px; border-bottom: 1px solid #edf2f7; font-size: 14px; }
        .pill { background: #e0f2fe; color: #0369a1; padding: 3px 8px; border-radius: 12px; font-size: 12px; font-weight: bold; }
        .pill-sabq { background: #dcfce7; color: #15803d; }
        .pill-sabqi { background: #fef9c3; color: #a16207; }
        .pill-manzil { background: #f3e8ff; color: #6b21a8; }
        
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
            <h2><i class="fas fa-book-open-reader"></i> تقرير أداء القرآن الكريم لفصل: <?= htmlspecialchars($teacher_info['class_name'] ?? '') ?></h2> <!--[cite: 2] -->
            <a href="report_index.php" class="btn-back">
            <i class="fas fa-arrow-right"></i> العودة للقائمة
            </a>
        </div>

        <!-- SCOPED CLASS ANALYTICS CARDS -->
        <div class="analytics-grid">
            <div class="stat-card success">
                <h4>الأعلى إنجازاً في فصلي (Top Student)</h4>
                <p><?= $top_student ? htmlspecialchars($top_student['full_name']) . " (" . $top_student['max_juz'] . " جزء)" : 'لا سجلات بعد' ?></p>
            </div>
            <div class="stat-card">
                <h4>متوسط حفظ طلابي (Avg Memorization)</h4>
                <p><?= $avg_memo && $avg_memo['avg_ayah'] ? "آية " . $avg_memo['avg_ayah'] : '0 آية' ?></p>
            </div>
            <div class="stat-card">
                <h4>التقدم اليومي / الأسبوعي</h4>
                <p style="color: var(--green);">مستمر ومتابع</p>
            </div>
        </div>

        <!-- FILTERS SCALED FOR TEACHER PRIVILEGES -->
        <div class="filter-card">
            <form method="GET" action="">
                <div class="filter-grid">
                    <div class="form-group">
                        <label>بحث بالاسم</label>
                        <input type="text" name="search" class="form-control" placeholder="اسم الطالب أو الكود..." value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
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
                        <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> تصفية التقرير</button>
                        <a href="quran_progress_report.php" class="btn btn-secondary"><i class="fas fa-undo"></i> إعادة تعيين</a>
                    </div>
                    <div class="btn-group">
                        <button type="button" onclick="window.print()" class="btn btn-print"><i class="fas fa-print"></i> طباعة الكشف</button>
                        <button type="button" onclick="exportToExcel('teacher_quran_table')" class="btn btn-excel"><i class="fas fa-file-excel"></i> تصدير Excel</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- REPORT TABLE AREA -->
        <div class="report-container">
            <table id="teacher_quran_table">
                <thead>
                    <tr>
                        <th>كود</th>
                        <th>اسم الطالب</th>
                        <th>الموقع الحالي</th>
                        <th>السبق (الجديد)</th>
                        <th>السبقي (القريب)</th>
                        <th>المنزل (البعيد)</th>
                        <th>الأجزاء المكتملة</th>
                        <th>تاريخ السجل</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report_records)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 35px; color: var(--slate);">لا توجد سجلات تلاوة لطلابك مطابقة للفلاتر حالياً.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($report_records as $row): ?>
                            <tr>
                                <td style="font-weight: bold; color: var(--dark-blue);"><?= htmlspecialchars($row['student_code']) ?></td>
                                <td style="font-weight: bold;"><?= htmlspecialchars($row['student_name']) ?></td>
                                <td>
                                    <?php if ($row['current_surah']): ?>
                                        <span class="pill">
                                            <?= htmlspecialchars($surahs[$row['current_surah']] ?? ('سورة ' . $row['current_surah'])) ?>
                                            (آية <?= intval($row['current_ayah']) ?>)
                                        </span>
                                    <?php else: ?>
                                        <span style="color:#aaa;">لم يبدأ</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="pill pill-sabq"><?= htmlspecialchars($row['sabq'] ?? '—') ?></span></td>
                                <td><span class="pill pill-sabqi"><?= htmlspecialchars($row['sabqi'] ?? '—') ?></span></td>
                                <td><span class="pill pill-manzil"><?= htmlspecialchars($row['manzil'] ?? '—') ?></span></td>
                                <td style="font-weight: bold; text-align:center;"><?= intval($row['completed_juz']) ?> / 30</td>
                                <td style="font-size: 13px; color: var(--slate);"><?= htmlspecialchars(date('Y-m-d', strtotime($row['record_date']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Excel Export Script Functionality -->
    <script>
        function exportToExcel(tableID, filename = 'My_Class_Quran_Report') {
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