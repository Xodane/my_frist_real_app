<?php
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/attendance_functions.php';

if (isset($_SESSION['role']) && $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$sessions = attendanceSessions();
$statuses = attendanceStatuses();

$error_message = '';
$success_message = '';

// All classes — the admin can take attendance for ANY of them (unlike a teacher)
$classes = $conn->query("SELECT id, class_name, class_code FROM classes ORDER BY class_name ASC")
                 ->fetchAll(PDO::FETCH_ASSOC);

$class_id = intval($_GET['class_id'] ?? $_POST['class_id'] ?? 0);

$session = $_GET['session'] ?? ($_POST['session'] ?? 'morning');
if (!array_key_exists($session, $sessions)) {
    $session = 'morning';
}

$date = $_GET['date'] ?? ($_POST['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

$selected_class = null;
if ($class_id > 0) {
    $stmt_class = $conn->prepare("SELECT id, class_name, class_code FROM classes WHERE id = ?");
    $stmt_class->execute([$class_id]);
    $selected_class = $stmt_class->fetch(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| Save Attendance — same rules as the teacher side: status only, and
| saving still auto-syncs the Follow-up Center for any student marked absent.
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_attendance' && $selected_class) {
    $submitted = $_POST['status'] ?? [];

    try {
        $conn->beginTransaction();

        foreach ($submitted as $student_id => $status) {
            $student_id = intval($student_id);
            if (!array_key_exists($status, $statuses) || $student_id <= 0) {
                continue;
            }
            saveAttendanceRecord($conn, $student_id, $class_id, $date, $session, $status, $user_id);
        }

        $conn->commit();
        $success_message = "تم حفظ الحضور بنجاح لفصل " . $selected_class['class_name']
            . " — جلسة " . $sessions[$session]['label'] . " بتاريخ " . $date . ".";
    } catch (PDOException $e) {
        $conn->rollBack();
        $error_message = "خطأ في قاعدة البيانات: " . $e->getMessage();
    }
}

$eligible_students = [];
if ($selected_class) {
    try {
        $eligible_students = getEligibleStudentsForSession($conn, $class_id, $session, $date);
    } catch (PDOException $e) {
        $error_message = "خطأ في قاعدة البيانات: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الحضور (الإدارة) | Alkhalil System</title>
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
        .class-picker { display: flex; gap: 10px; align-items: center; }
        .class-picker select { padding: 10px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px; min-width: 240px; }
        .error, .success { margin: 0 20px 20px; padding: 15px; border-radius: 10px; font-weight: bold; }
        .error { background: #f8d7da; color: #721c24; border-right: 5px solid var(--danger); }
        .success { background: #d1e7dd; color: #0f5132; border-right: 5px solid var(--green); }
        .card { background: #fff; border-radius: 15px; padding: 25px; box-shadow: 0 2px 10px rgba(0,0,0,.08); margin: 20px; }

        .session-tabs { display: flex; gap: 10px; margin: 20px; flex-wrap: wrap; }
        .session-tab {
            flex: 1; min-width: 180px; text-align: center; padding: 14px; border-radius: 12px;
            background: #fff; box-shadow: 0 2px 8px rgba(0,0,0,.06); text-decoration: none; color: #334155;
            border: 2px solid transparent; font-weight: bold;
        }
        .session-tab i { display: block; font-size: 20px; margin-bottom: 6px; color: var(--dark-blue); }
        .session-tab small { display: block; font-weight: normal; color: #64748b; margin-top: 4px; }
        .session-tab.active { border-color: var(--dark-blue); background: #eaf2fb; }

        .date-form { display: flex; align-items: center; gap: 10px; }
        .date-form input[type=date] { padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px; }
        .date-form button { background: var(--dark-blue); color: #fff; border: none; padding: 9px 16px; border-radius: 8px; cursor: pointer; }

        table { width: 100%; border-collapse: collapse; text-align: right; }
        th { background: var(--dark-blue); color: #fff; padding: 12px 15px; font-size: 14px; }
        th:first-child { border-top-right-radius: 10px; }
        th:last-child { border-top-left-radius: 10px; }
        td { padding: 10px 15px; border-bottom: 1px solid #eee; font-size: 14px; }
        .status-options { display: flex; gap: 14px; flex-wrap: wrap; }
        .status-options label { display: flex; align-items: center; gap: 5px; font-size: 13px; cursor: pointer; }
        .btn-save-all {
            background: var(--green); color: #fff; border: none; padding: 12px 26px;
            border-radius: 10px; font-size: 14px; font-weight: bold; cursor: pointer; margin-top: 18px;
        }
        .no-data { text-align: center; padding: 30px; color: #777; }
        .btn-notify-trigger {
            background: #0A192F; color: #fff; border: none; padding: 10px 18px; border-radius: 10px;
            font-size: 13.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;
        }
        .btn-notify-trigger:hover { opacity: .9; }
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
            <h2><i class="fas fa-clipboard-user"></i> تسجيل الحضور — كل الفصول</h2>
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                <a href="followup.php" class="btn-notify-trigger" style="text-decoration:none;">
                    <i class="fas fa-headset"></i> مركز متابعة الغياب
                </a>
                <form method="GET" action="attendance.php" class="class-picker">
                    <input type="hidden" name="session" value="<?= htmlspecialchars($session) ?>">
                    <input type="hidden" name="date" value="<?= htmlspecialchars($date) ?>">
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
        </div>

        <?php if ($selected_class): ?>
            <div class="page-header" style="margin-top:-10px;">
                <div></div>
                <form method="GET" action="attendance.php" class="date-form">
                    <input type="hidden" name="class_id" value="<?= $class_id ?>">
                    <input type="hidden" name="session" value="<?= htmlspecialchars($session) ?>">
                    <input type="date" name="date" value="<?= htmlspecialchars($date) ?>">
                    <button type="submit"><i class="fas fa-calendar-check"></i> عرض</button>
                </form>
            </div>

            <div class="session-tabs">
                <?php foreach ($sessions as $key => $s): ?>
                    <a href="attendance.php?class_id=<?= $class_id ?>&session=<?= $key ?>&date=<?= htmlspecialchars($date) ?>"
                       class="session-tab <?= $session === $key ? 'active' : '' ?>">
                        <i class="fas fa-clock"></i>
                        <?= $s['label'] ?>
                        <small><?= $s['time'] ?></small>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_message)): ?>
            <div class="error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?></div>
        <?php endif; ?>

        <?php if (!$selected_class): ?>
            <div class="card">
                <div class="no-data">
                    <i class="fas fa-school fa-2x" style="display:block; margin-bottom:10px; color:#ccc;"></i>
                    الرجاء اختيار فصل من الأعلى لبدء تسجيل الحضور.
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <?php if (empty($eligible_students)): ?>
                    <div class="no-data">
                        <i class="fas fa-folder-open fa-2x" style="display:block; margin-bottom:10px; color:#ccc;"></i>
                        لا يوجد طلاب مسجّلون لهذه الجلسة في هذا الفصل بحسب جدول الحضور الخاص بهم.
                    </div>
                <?php else: ?>
                    <form method="POST" action="attendance.php">
                        <input type="hidden" name="action" value="save_attendance">
                        <input type="hidden" name="class_id" value="<?= $class_id ?>">
                        <input type="hidden" name="session" value="<?= htmlspecialchars($session) ?>">
                        <input type="hidden" name="date" value="<?= htmlspecialchars($date) ?>">

                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>اسم الطالب</th>
                                    <th>الحالة</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $n = 1; foreach ($eligible_students as $student): ?>
                                    <?php $current = $student['existing_status'] ?: 'present'; ?>
                                    <tr>
                                        <td><?= $n++ ?></td>
                                        <td style="font-weight: bold; color: var(--dark-blue);"><?= htmlspecialchars($student['full_name']) ?></td>
                                        <td>
                                            <div class="status-options">
                                                <?php foreach ($statuses as $key => $st): ?>
                                                    <label>
                                                        <input type="radio"
                                                               name="status[<?= $student['id'] ?>]"
                                                               value="<?= $key ?>"
                                                               <?= $current === $key ? 'checked' : '' ?>>
                                                        <?= $st['label'] ?>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <button type="submit" class="btn-save-all"><i class="fas fa-save"></i> حفظ الحضور</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script src="../assets/js/dashboard.js"></script>
</body>
</html>