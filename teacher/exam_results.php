<?php
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/teacher_functions.php';
require_once '../includes/exam_functions.php';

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

// Results for this teacher's class, from the session/committee workflow
$results = examGetResultsList($conn, ['class_id' => $class_id]);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نتائج الامتحانات | Alkhalil System</title>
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
        table { width: 100%; border-collapse: collapse; text-align: right; }
        th { background: var(--dark-blue); color: #fff; padding: 12px 15px; font-size: 14px; }
        th:first-child { border-top-right-radius: 10px; }
        th:last-child { border-top-left-radius: 10px; }
        td { padding: 10px 15px; border-bottom: 1px solid #eee; font-size: 14px; vertical-align: middle; }
        .grade-badge {
            display: inline-block; padding: 3px 12px; border-radius: 20px; font-size: 12px; font-weight: bold;
        }
        .grade-ممتاز { background: #d1e7dd; color: #0f5132; }
        .grade-جيد_جدا { background: #cfe2ff; color: #084298; }
        .grade-جيد { background: #d1e7dd; color: #0f5132; }
        .grade-مقبول { background: #fff3cd; color: #856404; }
        .grade-ضعيف { background: #f8d7da; color: #721c24; }
        .grade-راسب { background: #f8d7da; color: #721c24; }
        .decision-badge {
            display: inline-block; padding: 3px 12px; border-radius: 20px; font-size: 12px; font-weight: bold;
        }
        .decision-passed { background: #d1e7dd; color: #0f5132; }
        .decision-failed { background: #f8d7da; color: #721c24; }
        .decision-repeat { background: #fff3cd; color: #856404; }
        .btn {
            display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px;
            border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 13px;
            border: none; cursor: pointer;
        }
        .btn-primary { background: var(--dark-blue); color: #fff; }
        .btn-sm { padding: 4px 10px; font-size: 12px; }
        .no-data { text-align: center; padding: 30px; color: #777; }
        .view-only-badge {
            display: inline-block; padding: 2px 10px; background: #eaf2fb; color: var(--dark-blue);
            border-radius: 12px; font-size: 11px;
        }
        .surah-link {
            color: var(--dark-blue);
            text-decoration: none;
        }
        .surah-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <?php include('../includes/sidebar_teacher.php'); ?>
    
    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>نتائج الامتحانات</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?= htmlspecialchars($teacher_info['full_name'] ?? 'المعلم') ?></span>
                </div>
            </div>
        </header>
        
        <div class="page-header">
            <h2><i class="fas fa-chart-bar"></i> نتائج الامتحانات</h2>
            <span style="color: #64748b; font-size: 14px;">
                <i class="fas fa-info-circle"></i> فصل: <?= htmlspecialchars($teacher_info['class_name'] ?? '') ?>
                <span class="view-only-badge" style="margin-right: 10px;">
                    <i class="fas fa-eye"></i> عرض فقط
                </span>
            </span>
        </div>
        
        <div class="card">
            <?php if (empty($results)): ?>
                <div class="no-data">لا توجد نتائج امتحانات مسجلة لهذا الفصل.</div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>الطالب</th>
                                <th>القالب</th>
                                <th>اللجنة</th>
                                <th>الدرجة النهائية</th>
                                <th>الحالة</th>
                                <th>التاريخ</th>
                                <th>الإجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $n = 1; foreach ($results as $result): ?>
                                <tr>
                                    <td><?= $n++ ?></td>
                                    <td><strong><?= htmlspecialchars($result['student_name'] ?? '—') ?></strong></td>
                                    <td><?= htmlspecialchars($result['exam_type_name'] ?? '—') ?></td>
                                    <td><?= (int)$result['completed_lajna'] ?>/<?= (int)$result['required_lajna'] ?></td>
                                    <td><strong><?= $result['final_score'] !== null ? (int)$result['final_score'] : '—' ?></strong></td>
                                    <td>
                                        <span class="decision-badge <?= $result['status'] === 'completed' ? 'decision-passed' : 'decision-repeat' ?>">
                                            <?= htmlspecialchars($result['status_label']) ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars(date('Y-m-d', strtotime($result['exam_date'] ?? 'now'))) ?></td>
                                    <td>
                                        <a href="exam_result_view.php?id=<?= (int)$result['attempt_id'] ?>" class="btn btn-primary btn-sm">
                                            <i class="fas fa-eye"></i> عرض
                                        </a>
                                    </td>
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
