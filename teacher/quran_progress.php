<?php
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/teacher_functions.php';
require_once '../includes/quran_functions.php';

if (($_SESSION['role'] ?? '') !== 'teacher') {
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
$error_message = '';
$surahs = quranSurahs();

try {
    $stmt = $conn->prepare("
        SELECT s.id, s.full_name,
               p.current_surah, p.current_ayah, p.current_juz, p.completed_juz, p.last_updated_at
        FROM students s
        LEFT JOIN quran_current_progress p ON p.student_id = s.id
        WHERE s.class_id = ?
        ORDER BY s.full_name ASC
    ");
    $stmt->execute([$class_id]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('[teacher/quran_progress.php] ' . $e->getMessage());
    $error_message = "خطأ في قاعدة البيانات";
    $students = [];
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>إنجاز القرآن | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { 
            --dark-blue: #0f4c81; 
            --green: #16a34a; 
            --danger: #dc3545; 
        }

        /* --- STYLES-KA GUUD --- */
        .page-header {
            display: flex; 
            justify-content: space-between; 
            align-items: center;
            background: #fff; 
            padding: 20px 25px; 
            margin: 20px; 
            border-radius: 15px; 
            box-shadow: 0 2px 10px rgba(0,0,0,.08);
        }
        .page-header h2 { margin: 0; color: var(--dark-blue); font-size: 20px; }
        .page-header h2 i { margin-left: 10px; color: var(--green); }
        
        .error { 
            margin: 0 20px 20px; 
            background: #f8d7da; 
            color: #721c24; 
            padding: 15px; 
            border-radius: 10px; 
            border-right: 5px solid var(--danger); 
            font-weight: bold; 
        }
        
        .card { 
            background: #fff; 
            border-radius: 15px; 
            padding: 25px; 
            box-shadow: 0 2px 10px rgba(0,0,0,.08); 
            margin: 20px; 
        }

        /* Wrapper si shaxdu ay ugu skroolonto moobilka gudahiisa (Horizontal Scroll) */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table { 
            width: 100%; 
            border-collapse: collapse; 
            text-align: right; 
            white-space: nowrap; /* Wuxuu ka hortagayaa in erayadu isku dhex yaacaan */
        }
        
        th { 
            background: var(--dark-blue); 
            color: #fff; 
            padding: 12px 15px; 
            font-size: 14px; 
        }
        th:first-child { border-top-right-radius: 10px; }
        th:last-child { border-top-left-radius: 10px; }
        
        td { 
            padding: 12px 15px; 
            border-bottom: 1px solid #eee; 
            font-size: 14px; 
        }
        
        .progress-pill { 
            background: #eaf2fb; 
            color: var(--dark-blue); 
            padding: 5px 12px; 
            border-radius: 20px; 
            font-size: 12px; 
            font-weight: bold; 
            display: inline-block;
        }
        
        .no-progress { color: #aaa; font-size: 13px; }
        
        .action-btn { 
            color: var(--green); 
            text-decoration: none; 
            font-size: 14px; 
            display: inline-flex; 
            align-items: center; 
            gap: 6px; 
            font-weight: bold; 
            background: #f0fdf4;
            padding: 6px 12px;
            border-radius: 8px;
            border: 1px solid #bbf7d0;
        }
        .action-btn:hover { background: #dcfce7; }
        
        .no-data { text-align: center; padding: 30px; color: #777; }

        /* ==========================================
           --- RESPONSIVE MEDIA QUERIES (MOOBILKA) ---
           ========================================== */
        @media (max-width: 768px) {
            .page-header {
                margin: 12px;
                padding: 15px;
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            
            .page-header h2 {
                font-size: 16px;
                line-height: 1.4;
            }

            .card {
                margin: 12px;
                padding: 15px 10px;
                border-radius: 12px;
            }

            .error {
                margin: 0 12px 12px;
                padding: 12px;
                font-size: 13px;
            }

            th, td {
                padding: 10px;
                font-size: 13px;
            }

            .action-btn {
                font-size: 12px;
                padding: 5px 8px;
            }
        }
    </style>
</head>

<body>

    <?php include('../includes/sidebar_teacher.php'); ?>

    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>إنجاز القرآن</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?= htmlspecialchars($teacher_info['full_name']) ?></span>
                </div>
            </div>
        </header>

        <div class="page-header">
            <h2><i class="fas fa-book-open-reader"></i> دفتر متابعة القرآن — فصل: <?= htmlspecialchars($teacher_info['class_name'] ?? '') ?></h2>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>

        <div class="card">
            <?php if (empty($students)): ?>
                <div class="no-data">لا يوجد طلاب في فصلك بعد.</div>
            <?php else: ?>
                <!-- Duubidda Shaxda si ay moobilka si xor ah ugu skroolonto -->
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>اسم الطالب</th>
                                <th>الموقع الحالي</th>
                                <th>الأجزاء المكتملة</th>
                                <th>آخر تحديث</th>
                                <th>الإجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $n = 1; foreach ($students as $student): ?>
                                <tr>
                                    <td><?= $n++ ?></td>
                                    <td style="font-weight:bold; color: var(--dark-blue);"><?= htmlspecialchars($student['full_name']) ?></td>
                                    <td>
                                        <?php if ($student['current_surah']): ?>
                                            <span class="progress-pill">
                                                <?= htmlspecialchars($surahs[$student['current_surah']] ?? ('سورة #' . $student['current_surah'])) ?>
                                                — آية <?= intval($student['current_ayah']) ?>
                                                (جزء <?= intval($student['current_juz']) ?>)
                                            </span>
                                        <?php else: ?>
                                            <span class="no-progress">لم يبدأ التسجيل بعد</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-weight: bold; text-align: center;"><?= intval($student['completed_juz']) ?> / 30</td>
                                    <td style="color: #666; font-size: 13px;"><?= $student['last_updated_at'] ? htmlspecialchars(date('Y-m-d', strtotime($student['last_updated_at']))) : '—' ?></td>
                                    <td>
                                        <a href="quran_notebook.php?student_id=<?= $student['id'] ?>" class="action-btn">
                                            <i class="fas fa-book-open"></i> دفتر المتابعة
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