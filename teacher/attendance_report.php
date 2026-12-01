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
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

// Get attendance data for this class
$stmt = $conn->prepare("
    SELECT 
        s.id,
        s.full_name,
        COUNT(CASE WHEN sa.status = 'present' THEN 1 END) as present,
        COUNT(CASE WHEN sa.status = 'absent' THEN 1 END) as absent,
        COUNT(CASE WHEN sa.status = 'late' THEN 1 END) as late,
        COUNT(sa.id) as total
    FROM students s
    LEFT JOIN attendance sa ON sa.student_id = s.id
    WHERE s.class_id = ? AND s.status = 'active'
    AND sa.attendance_date BETWEEN ? AND ?
    GROUP BY s.id, s.full_name
    ORDER BY s.full_name ASC
");
$stmt->execute([$class_id, $date_from, $date_to]);
$attendance_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_present = array_sum(array_column($attendance_data, 'present'));
$total_absent = array_sum(array_column($attendance_data, 'absent'));
$total_late = array_sum(array_column($attendance_data, 'late'));
$total_days = array_sum(array_column($attendance_data, 'total'));
$total_students = count($attendance_data);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير الحضور | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { --dark-blue: #0f4c81; --green: #16a34a; --danger: #dc3545; --warning: #f59e0b; }
        .page-header {
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
            background: #fff; padding: 20px 25px; margin: 20px; border-radius: 15px; box-shadow: 0 2px 10px rgba(0,0,0,.08);
        }
        .page-header h2 { margin: 0; color: var(--dark-blue); font-size: 22px; }
        .page-header h2 i { margin-left: 10px; color: var(--green); }
        .card { background: #fff; border-radius: 15px; padding: 25px; box-shadow: 0 2px 10px rgba(0,0,0,.08); margin: 20px; }
        .filter-bar {
            display: flex; gap: 15px; flex-wrap: wrap; align-items: center;
            padding: 15px; background: #f8f9fa; border-radius: 10px; margin-bottom: 20px;
        }
        .filter-bar input { padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 13px; }
        .btn {
            display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px;
            border-radius: 8px; text-decoration: none; font-weight: bold; font-size: 13px;
            border: none; cursor: pointer;
        }
        .btn-primary { background: var(--dark-blue); color: #fff; }
        .btn-danger { background: var(--danger); color: #fff; }
        .btn-success { background: var(--green); color: #fff; }
        .stats-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 15px; margin-bottom: 20px;
        }
        .stat-card { background: #f8f9fa; padding: 15px; border-radius: 10px; text-align: center; }
        .stat-card .number { font-size: 22px; font-weight: bold; }
        .stat-card .label { font-size: 12px; color: #64748b; }
        .stat-card.present .number { color: var(--green); }
        .stat-card.absent .number { color: var(--danger); }
        .stat-card.late .number { color: var(--warning); }
        table { width: 100%; border-collapse: collapse; text-align: right; }
        th { background: var(--dark-blue); color: #fff; padding: 10px 15px; font-size: 13px; }
        th:first-child { border-top-right-radius: 10px; }
        th:last-child { border-top-left-radius: 10px; }
        td { padding: 8px 15px; border-bottom: 1px solid #eee; font-size: 13px; }
        .no-data { text-align: center; padding: 30px; color: #777; }
        .view-only-badge {
            display: inline-block; padding: 2px 10px; background: #eaf2fb; color: var(--dark-blue);
            border-radius: 12px; font-size: 11px;
        }
        .status-badge {
            display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 11px; font-weight: bold;
        }
        .status-high { background: #d1e7dd; color: #0f5132; }
        .status-medium { background: #fff3cd; color: #856404; }
        .status-low { background: #f8d7da; color: #721c24; }
        @media (max-width: 768px) {
            .filter-bar { flex-direction: column; align-items: stretch; }
        }
    </style>
</head>
<body>
    <?php include('../includes/sidebar_teacher.php'); ?>
    
    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>تقرير الحضور</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?= htmlspecialchars($teacher_info['full_name'] ?? 'المعلم') ?></span>
                </div>
            </div>
        </header>
        
        <div class="page-header">
            <h2><i class="fas fa-calendar-check"></i> تقرير الحضور</h2>
           <!-- <span>
                <span class="view-only-badge">
                    <i class="fas fa-eye"></i> عرض فقط
                </span>
            </span>-->
            <a href="report_index.php" class="btn-back">
            <i class="fas fa-arrow-right"></i> العودة للقائمة
            </a>
        </div>
        
        <div class="card">
            <form method="GET" class="filter-bar">
                <label>من تاريخ:</label>
                <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
                <label>إلى تاريخ:</label>
                <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
                <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> عرض</button>
                <a href="attendance.php" class="btn btn-danger">إلغاء</a>
            </form>
            
            <div class="stats-grid">
                <div class="stat-card present">
                    <div class="number"><?= number_format($total_present) ?></div>
                    <div class="label">حضور</div>
                </div>
                <div class="stat-card absent">
                    <div class="number"><?= number_format($total_absent) ?></div>
                    <div class="label">غياب</div>
                </div>
                <div class="stat-card late">
                    <div class="number"><?= number_format($total_late) ?></div>
                    <div class="label">تأخر</div>
                </div>
                <div class="stat-card" style="background: #eaf2fb;">
                    <div class="number"><?= $total_days > 0 ? round(($total_present / $total_days) * 100, 1) : 0 ?>%</div>
                    <div class="label">نسبة الحضور</div>
                </div>
            </div>
            
            <?php if (empty($attendance_data)): ?>
                <div class="no-data">لا توجد بيانات حضور لعرضها.</div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>الطالب</th>
                                <th>حاضر</th>
                                <th>غائب</th>
                                <th>متأخر</th>
                                <th>الإجمالي</th>
                                <th>نسبة الحضور</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $n = 1; foreach ($attendance_data as $row): 
                                $percentage = $row['total'] > 0 ? round(($row['present'] / $row['total']) * 100, 1) : 0;
                                $levelClass = $percentage >= 90 ? 'status-high' : ($percentage >= 70 ? 'status-medium' : 'status-low');
                            ?>
                                <tr>
                                    <td><?= $n++ ?></td>
                                    <td><strong><?= htmlspecialchars($row['full_name']) ?></strong></td>
                                    <td style="color: var(--green);"><?= $row['present'] ?></td>
                                    <td style="color: var(--danger);"><?= $row['absent'] ?></td>
                                    <td style="color: var(--warning);"><?= $row['late'] ?></td>
                                    <td><?= $row['total'] ?></td>
                                    <td><strong><?= $percentage ?>%</strong> <span class="status-badge <?= $levelClass ?>"><?= $percentage >= 90 ? 'مرتفع' : ($percentage >= 70 ? 'متوسط' : 'منخفض') ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div style="margin-top: 15px;">
                    <button class="btn btn-success" onclick="window.print()">
                        <i class="fas fa-print"></i> طباعة
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
</body>
</html>