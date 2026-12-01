<?php
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/attendance_functions.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$error_message = '';
$success_message = '';

// All classes, for the class picker
$classes = $conn->query("SELECT id, class_name, class_code FROM classes ORDER BY class_name ASC")
                 ->fetchAll(PDO::FETCH_ASSOC);

$class_id = intval($_GET['class_id'] ?? $_POST['class_id'] ?? 0);

/*
|--------------------------------------------------------------------------
| Save all plans for this class in one submit
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_plans' && $class_id > 0) {
    $planTypes = $_POST['plan_type'] ?? [];   // [student_id => plan_type]
    $customFlags = $_POST['custom'] ?? [];    // [student_id => ['morning'=>on, 'breakfast'=>on, 'afternoon'=>on]]

    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("
            INSERT INTO student_attendance_plans
                (student_id, plan_type, expected_morning, expected_breakfast, expected_afternoon)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                plan_type = VALUES(plan_type),
                expected_morning = VALUES(expected_morning),
                expected_breakfast = VALUES(expected_breakfast),
                expected_afternoon = VALUES(expected_afternoon)
        ");

        foreach ($planTypes as $student_id => $planType) {
            $student_id = intval($student_id);
            if (!in_array($planType, ['full_day', 'morning_only', 'afternoon_only', 'custom'], true)) {
                continue;
            }

            $flags = planFlagsFromType($planType);

            if ($flags === null) { // custom — use submitted checkboxes
                $row = $customFlags[$student_id] ?? [];
                $flags = [
                    'expected_morning'   => isset($row['morning']) ? 1 : 0,
                    'expected_breakfast' => isset($row['breakfast']) ? 1 : 0,
                    'expected_afternoon' => isset($row['afternoon']) ? 1 : 0,
                ];
            }

            $stmt->execute([
                $student_id, $planType,
                $flags['expected_morning'], $flags['expected_breakfast'], $flags['expected_afternoon'],
            ]);
        }

        $conn->commit();
        $success_message = "تم حفظ جداول الحضور لجميع طلاب الفصل بنجاح.";
    } catch (PDOException $e) {
        $conn->rollBack();
        error_log('[admin/attendance_plans.php] ' . $e->getMessage());
        $error_message = "خطأ في قاعدة البيانات";
    }
}

$students = [];
$selected_class = null;

if ($class_id > 0) {
    try {
        $stmt_class = $conn->prepare("SELECT id, class_name, class_code FROM classes WHERE id = ?");
        $stmt_class->execute([$class_id]);
        $selected_class = $stmt_class->fetch(PDO::FETCH_ASSOC);

        if ($selected_class) {
            $stmt_students = $conn->prepare("
                SELECT s.id, s.full_name,
                    COALESCE(p.plan_type, 'full_day') AS plan_type,
                    COALESCE(p.expected_morning, 1) AS expected_morning,
                    COALESCE(p.expected_breakfast, 1) AS expected_breakfast,
                    COALESCE(p.expected_afternoon, 1) AS expected_afternoon
                FROM students s
                LEFT JOIN student_attendance_plans p ON p.student_id = s.id
                WHERE s.class_id = ?
                ORDER BY s.full_name ASC
            ");
            $stmt_students->execute([$class_id]);
            $students = $stmt_students->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        error_log('[admin/attendance_plans.php] ' . $e->getMessage());
        $error_message = "خطأ في قاعدة البيانات";
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>جداول الحضور (Attendance Schedule) | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { --dark-blue: #0f4c81; --green: #16a34a; --danger: #dc3545; }
        .page-header {
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
            background: #fff; padding: 20px 25px; margin: 20px; border-radius: 15px; box-shadow: 0 2px 10px rgba(0,0,0,.08);
        }
        .page-header h2 { margin: 0; color: var(--dark-blue); font-size: 22px; }
        .page-header h2 i { margin-left: 10px; color: var(--green); }
        .error, .success { margin: 0 20px 20px; padding: 15px; border-radius: 10px; font-weight: bold; }
        .error { background: #f8d7da; color: #721c24; border-right: 5px solid var(--danger); }
        .success { background: #d1e7dd; color: #0f5132; border-right: 5px solid var(--green); }
        .card { background: #fff; border-radius: 15px; padding: 25px; box-shadow: 0 2px 10px rgba(0,0,0,.08); margin: 20px; }
        .class-picker { display: flex; gap: 10px; align-items: center; }
        .class-picker select { padding: 10px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px; min-width: 260px; }
        table { width: 100%; border-collapse: collapse; text-align: right; }
        th { background: var(--dark-blue); color: #fff; padding: 12px 15px; font-size: 14px; }
        th:first-child { border-top-right-radius: 10px; }
        th:last-child { border-top-left-radius: 10px; }
        td { padding: 10px 15px; border-bottom: 1px solid #eee; font-size: 14px; vertical-align: middle; }
        select.plan-select { padding: 7px 10px; border: 1px solid #ddd; border-radius: 6px; font-size: 13px; }
        .custom-flags { display: flex; gap: 12px; margin-top: 6px; font-size: 12px; color: #64748b; }
        .custom-flags label { display: flex; align-items: center; gap: 4px; }
        .custom-flags.disabled { opacity: .35; pointer-events: none; }
        .btn-save-all {
            background: var(--green); color: #fff; border: none; padding: 12px 26px;
            border-radius: 10px; font-size: 14px; font-weight: bold; cursor: pointer; margin-top: 18px;
        }
        .no-data { text-align: center; padding: 30px; color: #777; }
        .legend { font-size: 12px; color: #64748b; margin: 0 20px 10px; }
    </style>
</head>

<body>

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
            <h2><i class="fas fa-calendar-week"></i> جداول الحضور (Attendance Schedule)</h2>
            <form method="GET" action="attendance_plans.php" class="class-picker">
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
        <?php if (!empty($success_message)): ?>
            <div class="success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?></div>
        <?php endif; ?>

        <?php if ($class_id > 0 && $selected_class): ?>
            <p class="legend">
                <i class="fas fa-circle-info"></i>
                Full Day = صباح + إفطار + مساء &nbsp;|&nbsp;
                Morning Only = صباح + إفطار &nbsp;|&nbsp;
                Afternoon Only = مساء فقط &nbsp;|&nbsp;
                Custom = تحديد يدوي لكل جلسة
            </p>

            <div class="card">
                <?php if (empty($students)): ?>
                    <div class="no-data">لا يوجد طلاب في هذا الفصل بعد.</div>
                <?php else: ?>
                    <form method="POST" action="attendance_plans.php">
                        <input type="hidden" name="action" value="save_plans">
                        <input type="hidden" name="class_id" value="<?= $class_id ?>">

                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>اسم الطالب</th>
                                    <th>جدول الحضور</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $n = 1; foreach ($students as $student): $sid = $student['id']; ?>
                                    <tr>
                                        <td><?= $n++ ?></td>
                                        <td style="font-weight:bold; color: var(--dark-blue);"><?= htmlspecialchars($student['full_name']) ?></td>
                                        <td>
                                            <select class="plan-select" name="plan_type[<?= $sid ?>]" onchange="toggleCustom(<?= $sid ?>, this.value)">
                                                <option value="full_day" <?= $student['plan_type'] === 'full_day' ? 'selected' : '' ?>>Full Day</option>
                                                <option value="morning_only" <?= $student['plan_type'] === 'morning_only' ? 'selected' : '' ?>>Morning Only</option>
                                                <option value="afternoon_only" <?= $student['plan_type'] === 'afternoon_only' ? 'selected' : '' ?>>Afternoon Only</option>
                                                <option value="custom" <?= $student['plan_type'] === 'custom' ? 'selected' : '' ?>>Custom</option>
                                            </select>

                                            <div class="custom-flags <?= $student['plan_type'] === 'custom' ? '' : 'disabled' ?>" id="custom-<?= $sid ?>">
                                                <label><input type="checkbox" name="custom[<?= $sid ?>][morning]" <?= $student['expected_morning'] ? 'checked' : '' ?>> صباح</label>
                                                <label><input type="checkbox" name="custom[<?= $sid ?>][breakfast]" <?= $student['expected_breakfast'] ? 'checked' : '' ?>> إفطار</label>
                                                <label><input type="checkbox" name="custom[<?= $sid ?>][afternoon]" <?= $student['expected_afternoon'] ? 'checked' : '' ?>> مساء</label>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <button type="submit" class="btn-save-all"><i class="fas fa-save"></i> حفظ جميع الجداول</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php elseif ($class_id > 0): ?>
            <div class="card"><div class="no-data">الفصل المحدد غير موجود.</div></div>
        <?php endif; ?>
    </div>

    <script>
        function toggleCustom(studentId, planType) {
            const box = document.getElementById('custom-' + studentId);
            if (planType === 'custom') {
                box.classList.remove('disabled');
            } else {
                box.classList.add('disabled');
            }
        }
    </script>
    <script src="../assets/js/dashboard.js"></script>
</body>
</html>