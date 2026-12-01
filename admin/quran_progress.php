<?php
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/quran_functions.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$error_message = '';
$surahs = quranSurahs();

$classes = $conn->query("SELECT id, class_name, class_code FROM classes ORDER BY class_name ASC")
                 ->fetchAll(PDO::FETCH_ASSOC);

$class_id = intval($_GET['class_id'] ?? 0);
$selected_class = null;
$students = [];

if ($class_id > 0) {
    try {
        $stmt_class = $conn->prepare("SELECT id, class_name, class_code FROM classes WHERE id = ?");
        $stmt_class->execute([$class_id]);
        $selected_class = $stmt_class->fetch(PDO::FETCH_ASSOC);

        if ($selected_class) {
            $stmt = $conn->prepare("
                SELECT s.id, s.full_name, s.parent_id, pr.full_name AS parent_name, pr.phone AS parent_phone,
                       p.current_surah, p.current_ayah, p.current_juz, p.completed_juz, p.last_updated_at
                FROM students s
                LEFT JOIN quran_current_progress p ON p.student_id = s.id
                LEFT JOIN parents pr ON pr.id = s.parent_id
                WHERE s.class_id = ? AND s.status = 'active'
                ORDER BY s.full_name ASC
            ");
            $stmt->execute([$class_id]);
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        error_log('[admin/quran_progress.php] ' . $e->getMessage());
        $error_message = "خطأ في قاعدة البيانات";
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إنجاز القرآن (الإدارة) | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { 
            --dark-blue: #0f4c81; 
            --green: #16a34a; 
            --danger: #dc3545; 
        }

        /* --- Global & Container Responsive Adjustments --- */
        body {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        .page-header {
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            flex-wrap: wrap; 
            gap: 15px;
            background: #fff; 
            padding: 20px 25px; 
            margin: 20px; 
            border-radius: 15px; 
            box-shadow: 0 2px 10px rgba(0,0,0,.08);
        }

        .page-header h2 { 
            margin: 0; 
            color: var(--dark-blue); 
            font-size: 22px; 
        }

        .page-header h2 i { 
            margin-left: 10px; 
            color: var(--green); 
        }

        .class-picker {
            width: auto;
        }

        .class-picker select { 
            padding: 10px 12px; 
            border: 1px solid #ddd; 
            border-radius: 8px; 
            font-size: 14px; 
            min-width: 260px; 
            width: 100%;
        }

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

        /* --- Responsive Table Wrapper --- */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        table { 
            width: 100%; 
            border-collapse: collapse; 
            text-align: right; 
            white-space: nowrap; /* Wuxuu ka hortagayaa in qoraalku isku laabmo si kharriban */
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
            padding: 6px 12px; 
            border-radius: 20px; 
            font-size: 12px; 
            font-weight: bold; 
            display: inline-block;
        }

        .no-progress { 
            color: #aaa; 
            font-size: 13px; 
        }

        .action-btn { 
            color: var(--green); 
            text-decoration: none; 
            font-size: 14px; 
            display: inline-flex; 
            align-items: center; 
            gap: 6px; 
            font-weight: bold; 
            padding: 6px 12px;
            background: #f0fdf4;
            border-radius: 6px;
            border: 1px solid #bbf7d0;
            transition: all 0.2s ease;
        }

        .action-btn:hover { 
            background: var(--green);
            color: #fff;
            text-decoration: none; 
        }

        .no-data { 
            text-align: center; 
            padding: 30px; 
            color: #777; 
        }

        /* --- Responsive Media Queries (Mobaylada & Shaashadaha Yaryar) --- */
        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                align-items: stretch;
                margin: 10px;
                padding: 15px;
            }

            .page-header h2 {
                font-size: 18px;
                text-align: center;
            }

            .class-picker {
                width: 100%;
            }

            .class-picker select {
                min-width: 100%;
            }

            .card {
                margin: 10px;
                padding: 15px;
            }

            .error {
                margin: 10px;
            }

            th, td {
                padding: 8px 10px;
                font-size: 13px;
            }
        }
    </style>
</head>

<body>

    <?php 
    if (file_exists('../includes/header.php')) {
        include('../includes/header.php'); 
    }
    ?>

    <?php include('../includes/sidebar.php'); ?>

    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>أهلاً ومرحبا بك.... </h2>
            <div class="header-right">
                <div class="profile" id="profileBtn">
                    <i class="fas fa-user"></i>
                    <span><?= isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : 'المستخدم' ?></span>
                </div>
            </div>
        </header>

        <div class="page-header">
            <h2><i class="fas fa-book-open-reader"></i> إنجاز القرآن — كل الفصول</h2>
            <form method="GET" action="quran_progress.php" class="class-picker">
                <select name="class_id" onchange="this.form.submit()">
                    <option value="0">-- اختر الفصل --</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $class_id === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['class_name']) ?> (<?= htmlspecialchars($c['class_code']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>

        <?php if (!$selected_class && $class_id === 0): ?>
            <div class="card"><div class="no-data">الرجاء اختيار فصل من الأعلى.</div></div>
        <?php elseif (!$selected_class): ?>
            <div class="card"><div class="no-data">الفصل المحدد غير موجود.</div></div>
        <?php else: ?>
            <div class="card">
                <?php if (empty($students)): ?>
                    <div class="no-data">لا يوجد طلاب في هذا الفصل بعد.</div>
                <?php else: ?>
                    <!-- Div-kaan Wuxuu Hubinyaa in Miisku Mobaylka Ku Skroolmo Si Habaysan -->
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
                                        <td><?= intval($student['completed_juz']) ?> / 30</td>
                                        <td><?= $student['last_updated_at'] ? htmlspecialchars(date('Y-m-d', strtotime($student['last_updated_at']))) : '—' ?></td>
                                        <td>
                                            <a href="quran_notebook.php?student_id=<?= $student['id'] ?>&class_id=<?= $class_id ?>" class="action-btn">
                                                <i class="fas fa-book-open"></i> دفتر المتابعة
                                            </a>
                                            <?php if ($student['parent_id']): ?>
                                            <button type="button" class="btn-notify-trigger small" style="margin-right:6px;" title="إرسال إشعار هذا الإنجاز لولي الأمر"
                                                onclick='openNotifyModal({
                                                    parentIds: [<?= (int)$student["parent_id"] ?>],
                                                    title: "إشعار إنجاز القرآن — <?= htmlspecialchars(addslashes($student["full_name"])) ?>",
                                                    logType: "quran_individual",
                                                    defaultMessage: <?= json_encode(
                                                        "عزيزي {parent_name}، تحديث إنجاز القرآن لابنكم/ابنتكم " . $student['full_name'] . ": " .
                                                        ($student['current_surah'] ? (($surahs[$student['current_surah']] ?? ('سورة #' . $student['current_surah'])) . ' آية ' . intval($student['current_ayah']) . ' (جزء ' . intval($student['current_juz']) . ')') : 'لم يبدأ التسجيل بعد') .
                                                        ". الأجزاء المكتملة: " . intval($student['completed_juz']) . "/30."
                                                    , JSON_UNESCAPED_UNICODE) ?>
                                                })'>
                                                <i class="fas fa-bell"></i>
                                            </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php $notify_comm_path = 'communication.php'; include('../includes/notify_modal.php'); ?>

    <script src="../assets/js/dashboard.js"></script>
    <script src="../assets/js/notify-widget.js"></script>
</body>
</html>