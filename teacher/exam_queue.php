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

// Only open sessions belonging to this teacher's own class
$openSessions = array_values(array_filter(
    examGetSessions($conn, '', $class_id),
    fn($s) => $s['status'] === 'open'
));

$sessionId = intval($_GET['session_id'] ?? 0);
if (!$sessionId && count($openSessions) === 1) {
    $sessionId = (int)$openSessions[0]['id'];
}

$session = null;
if ($sessionId) {
    $session = examGetSession($conn, $sessionId);
    // Security: a teacher may only open a session that belongs to their own class
    if (!$session || (int)$session['class_id'] !== $class_id || $session['status'] !== 'open') {
        $session = null;
        $sessionId = 0;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_range' && $session) {
    $assignId = (int)($_POST['assignment_id'] ?? 0);
    // Make sure this assignment really belongs to the current (teacher-owned) session
    $assignment = examGetAssignment($conn, $assignId);
    if ($assignment && (int)$assignment['exam_session_id'] === $sessionId) {
        examUpdateAssignmentRange($conn, $assignId, $_POST['start_range'] ?? '', $_POST['end_range'] ?? '');
    }
    header("Location: exam_queue.php?session_id=$sessionId");
    exit;
}

$assignments = $session ? examGetAssignments($conn, $sessionId) : [];

$statusLabels = [
    'unprepared' => ['label' => 'غير جاهز', 'class' => 'badge-inactive'],
    'waiting'    => ['label' => 'في قائمة الانتظار', 'class' => 'badge-waiting'],
    'in_exam'    => ['label' => 'في الامتحان الآن', 'class' => 'badge-inexam'],
    'completed'  => ['label' => 'مكتمل', 'class' => 'badge-active'],
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تحضير الامتحان | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { --dark-blue: #0f4c81; --green: #16a34a; }
        .page-header { display:flex; justify-content:space-between; align-items:center; background:#fff; padding:20px 25px; margin:20px; border-radius:15px; box-shadow:0 2px 10px rgba(0,0,0,.08); }
        .page-header h2 { margin:0; color:var(--dark-blue); font-size:22px; }
        .card { background:#fff; border-radius:15px; padding:25px; box-shadow:0 2px 10px rgba(0,0,0,.08); margin:20px; }
        .session-pick a{ display:inline-block; background:#eef2ff; color:#4338ca; padding:10px 18px; border-radius:10px; text-decoration:none; margin:5px; font-size:13px; font-weight:600; }
        .session-meta{ color:#64748b; font-size:13px; margin-bottom:15px; }
        table { width:100%; border-collapse:collapse; text-align:right; }
        th { background:var(--dark-blue); color:#fff; padding:10px 14px; font-size:13px; }
        td { padding:10px 14px; border-bottom:1px solid #eee; font-size:14px; }
        .badge{ padding:5px 12px; border-radius:20px; font-size:12px; font-weight:600; }
        .badge-active{ background:#d1fae5; color:#059669; }
        .badge-inactive{ background:#f1f5f9; color:#64748b; }
        .badge-waiting{ background:#fef3c7; color:#b45309; }
        .badge-inexam{ background:#dbeafe; color:#1d4ed8; }
        .range-form{ display:flex; gap:6px; align-items:center; }
        .range-form input{ width:90px; padding:8px 10px; border:1px solid #e2e8f0; border-radius:8px; font-size:12px; }
        .range-form button{ background:var(--green); color:#fff; border:none; padding:8px 12px; border-radius:8px; cursor:pointer; font-size:12px; }
        .no-data { text-align:center; padding:40px 20px; color:#94a3b8; }
    </style>
</head>
<body>
    <?php include('../includes/sidebar_teacher.php'); ?>

    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>تحضير الامتحان</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?= htmlspecialchars($teacher_info['full_name'] ?? 'المعلم') ?></span>
                </div>
            </div>
        </header>

        <div class="page-header">
            <h2><i class="fas fa-list-ol"></i> تحديد نطاق الحفظ لكل طالب</h2>
        </div>

        <?php if (empty($openSessions)): ?>
            <div class="card">
                <div class="no-data">لا توجد جلسة امتحان مفتوحة حالياً لفصلك.</div>
            </div>
        <?php else: ?>

            <?php if (count($openSessions) > 1): ?>
            <div class="card session-pick">
                <?php foreach ($openSessions as $s): ?>
                    <a href="exam_queue.php?session_id=<?= $s['id'] ?>" style="<?= $sessionId==$s['id'] ? 'background:var(--dark-blue);color:#fff;' : '' ?>">
                        <?= htmlspecialchars($s['template_name']) ?> — <?= date('Y-m-d', strtotime($s['created_at'])) ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ($session): ?>
            <div class="card">
                <div class="session-meta">
                    <strong><?= htmlspecialchars($session['template_name']) ?></strong> —
                    فصل <?= htmlspecialchars($session['class_name']) ?> —
                    <?= date('Y-m-d', strtotime($session['created_at'])) ?>
                </div>

                <?php if (empty($assignments)): ?>
                    <div class="no-data">لا يوجد طلاب في هذه الجلسة.</div>
                <?php else: ?>
                <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr><th>#</th><th>الطالب</th><th>النطاق (من - إلى)</th><th>الحالة</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assignments as $i => $a):
                            $st = $statusLabels[$a['status']] ?? $statusLabels['unprepared'];
                        ?>
                        <tr>
                            <td><?= $a['queue_position'] ? (int)$a['queue_position'] : ($i+1) ?></td>
                            <td><?= htmlspecialchars($a['full_name']) ?> <small style="color:#94a3b8;">(<?= htmlspecialchars($a['student_code'] ?? '') ?>)</small></td>
                            <td>
                                <?php if ($a['status'] === 'unprepared'): ?>
                                <form method="POST" class="range-form">
                                    <input type="hidden" name="action" value="update_range">
                                    <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                                    <input type="text" name="start_range" placeholder="من" required>
                                    <span>-</span>
                                    <input type="text" name="end_range" placeholder="إلى" required>
                                    <button type="submit"><i class="fas fa-check"></i> جاهز</button>
                                </form>
                                <?php else: ?>
                                    <?= htmlspecialchars($a['start_range']) ?> — <?= htmlspecialchars($a['end_range']) ?>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= $st['class'] ?>"><?= $st['label'] ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script src="../assets/js/dashboard.js"></script>
</body>
</html>
