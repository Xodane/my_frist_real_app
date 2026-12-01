<?php
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/teacher_functions.php';
require_once '../includes/attendance_functions.php';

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
$sessions = attendanceSessions();
$statuses = attendanceStatuses();

$session = $_GET['session'] ?? ($_POST['session'] ?? 'morning');
if (!array_key_exists($session, $sessions)) {
    $session = 'morning';
}

$date = $_GET['date'] ?? ($_POST['date'] ?? date('Y-m-d'));
// Basic validation — fall back to today if a garbage date is passed.
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

$error_message = '';
$success_message = '';

/*
|--------------------------------------------------------------------------
| Save Attendance
| Teacher only sets status. Reason for absence is NEVER captured here —
| that belongs exclusively to the Administrator's Follow-up Center.
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_attendance') {
    $submitted = $_POST['status'] ?? []; // [student_id => status]

    try {
        $conn->beginTransaction();

        foreach ($submitted as $student_id => $status) {
            $student_id = intval($student_id);
            if (!array_key_exists($status, $statuses) || $student_id <= 0) {
                continue; // ignore tampered/invalid values
            }
            saveAttendanceRecord($conn, $student_id, $class_id, $date, $session, $status, $user_id);
        }

        $conn->commit();
        $success_message = "تم حفظ الحضور بنجاح لجلسة " . $sessions[$session]['label'] . " بتاريخ " . $date . ".";
    } catch (PDOException $e) {
        $conn->rollBack();
        error_log('[teacher/attendance.php] ' . $e->getMessage());
        $error_message = "خطأ في قاعدة البيانات";
    }
}

// Reload the list fresh (also reflects what was just saved above)
try {
    $eligible_students = getEligibleStudentsForSession($conn, $class_id, $session, $date);
} catch (PDOException $e) {
    error_log('[teacher/attendance.php] ' . $e->getMessage());
    $error_message = "خطأ في قاعدة البيانات";
    $eligible_students = [];
}

// Read-only Follow-up snapshot for this class (Student / Reason / Status)
try {
    $stmt_followup = $conn->prepare("
        SELECT s.full_name, af.reason, af.status, af.updated_at
        FROM attendance_followups af
        INNER JOIN students s ON af.student_id = s.id
        WHERE s.class_id = ?
        ORDER BY af.updated_at DESC
        LIMIT 10
    ");
    $stmt_followup->execute([$class_id]);
    $followup_feed = $stmt_followup->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $followup_feed = [];
}

$followup_status_labels = followupStatuses();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سجل الحضور | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { --dark-blue: #0f4c81; --green: #16a34a; --warning: #eab308; --danger: #dc3545; --info: #6366f1; }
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

        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-pending { background: #ffedd5; color: #ea580c; }
        .badge-called { background: #e0f2fe; color: #0369a1; }
        .badge-reason { background: #ede9fe; color: #6d28d9; }
        .badge-resolved { background: #d1e7dd; color: #0f5132; }
        .followup-note { font-size: 12px; color: #94a3b8; margin-top: 10px; }
    </style>
</head>

<body>

    <?php include('../includes/sidebar_teacher.php'); ?>

    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>سجل الحضور</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?= htmlspecialchars($teacher_info['full_name']) ?></span>
                </div>
            </div>
        </header>

        <div class="page-header">
            <h2><i class="fas fa-clipboard-user"></i> تسجيل الحضور — فصل: <?= htmlspecialchars($teacher_info['class_name'] ?? '') ?></h2>
            <form method="GET" action="attendance.php" class="date-form">
                <input type="hidden" name="session" value="<?= htmlspecialchars($session) ?>">
                <input type="date" name="date" value="<?= htmlspecialchars($date) ?>">
                <button type="submit"><i class="fas fa-calendar-check"></i> عرض</button>
            </form>
        </div>

        <div class="session-tabs">
            <?php foreach ($sessions as $key => $s): ?>
                <a href="attendance.php?session=<?= $key ?>&date=<?= htmlspecialchars($date) ?>"
                   class="session-tab <?= $session === $key ? 'active' : '' ?>">
                    <i class="fas fa-clock"></i>
                    <?= $s['label'] ?>
                    <small><?= $s['time'] ?></small>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?></div>
        <?php endif; ?>

        <div class="card">
            <?php if (empty($eligible_students)): ?>
                <div class="no-data">
                    <i class="fas fa-folder-open fa-2x" style="display:block; margin-bottom:10px; color:#ccc;"></i>
                    لا يوجد طلاب مسجّلون لهذه الجلسة بحسب جدول الحضور الخاص بهم.
                </div>
            <?php else: ?>
                <form method="POST" action="attendance.php">
                    <input type="hidden" name="action" value="save_attendance">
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

        <!-- Read-only Follow-up snapshot — teacher NEVER edits this -->
        <div class="card">
            <h3 style="margin-top:0; color: var(--dark-blue); font-size: 16px;">
                <i class="fas fa-headset" style="color: var(--green);"></i> متابعة حالات الغياب (عرض فقط)
            </h3>
            <?php if (!empty($followup_feed)): ?>
                <table>
                    <thead>
                        <tr>
                            <th>الطالب</th>
                            <th>السبب (من الإدارة)</th>
                            <th>الحالة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($followup_feed as $f): ?>
                            <tr>
                                <td><?= htmlspecialchars($f['full_name']) ?></td>
                                <td><?= htmlspecialchars($f['reason'] ?: 'لم يتم إدخال السبب بعد') ?></td>
                                <td>
                                    <?php $meta = $followup_status_labels[$f['status']] ?? $followup_status_labels['pending']; ?>
                                    <span class="badge <?= $meta['badge'] ?>"><?= $meta['label'] ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="followup-note">هذه البيانات للعرض فقط — يتم تحديثها من قبل الإدارة حصراً.</p>
            <?php else: ?>
                <p class="no-data">لا توجد حالات متابعة غياب مسجلة حالياً.</p>
            <?php endif; ?>
        </div>
    </div>

    <script src="../assets/js/dashboard.js"></script>
</body>
</html>