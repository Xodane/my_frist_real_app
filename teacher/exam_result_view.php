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
$attempt_id = intval($_GET['id'] ?? 0);
if (!$attempt_id) {
    header("Location: exam_results.php");
    exit();
}

$details = examGetResultDetails($conn, $attempt_id);

// Security: teachers may only view results of students in their own class
$ownsResult = false;
if ($details) {
    $chk = $conn->prepare("SELECT class_id FROM students WHERE id = ?");
    $chk->execute([$details['student_id']]);
    $ownsResult = ((int)$chk->fetchColumn() === $class_id);
}
if (!$details || !$ownsResult) {
    header("Location: exam_results.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تفاصيل النتيجة | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { --dark-blue: #0f4c81; --green: #16a34a; }
        .page-header { display:flex; justify-content:space-between; align-items:center; background:#fff; padding:20px 25px; margin:20px; border-radius:15px; box-shadow:0 2px 10px rgba(0,0,0,.08); }
        .page-header h2 { margin:0; color:var(--dark-blue); font-size:22px; }
        .card { background:#fff; border-radius:15px; padding:25px; box-shadow:0 2px 10px rgba(0,0,0,.08); margin:20px; }
        .meta { color:#64748b; font-size:14px; margin:4px 0; }
        .big-score { font-size:40px; font-weight:800; color:var(--green); text-align:center; }
        table { width:100%; border-collapse:collapse; text-align:right; margin-top:10px; }
        th { background:var(--dark-blue); color:#fff; padding:10px 14px; font-size:13px; }
        td { padding:9px 14px; border-bottom:1px solid #eee; font-size:14px; }
        .btn { display:inline-flex; align-items:center; gap:8px; padding:6px 14px; border-radius:6px; text-decoration:none; font-weight:bold; font-size:13px; background:var(--dark-blue); color:#fff; }
    </style>
</head>
<body>
    <?php include('../includes/sidebar_teacher.php'); ?>

    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>تفاصيل النتيجة</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?= htmlspecialchars($teacher_info['full_name'] ?? 'المعلم') ?></span>
                </div>
            </div>
        </header>

        <div class="page-header">
            <h2><i class="fas fa-file-alt"></i> <?= htmlspecialchars($details['student_name']) ?></h2>
            <a href="exam_results.php" class="btn"><i class="fas fa-arrow-right"></i> رجوع</a>
        </div>

        <div class="card" style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:15px;align-items:center;">
            <div>
                <div class="meta"><?= htmlspecialchars($details['class_name'] ?? '-') ?> — <?= htmlspecialchars($details['exam_type_name'] ?? '-') ?></div>
                <div class="meta">النطاق: <?= htmlspecialchars($details['start_range'] ?? '-') ?> — <?= htmlspecialchars($details['end_range'] ?? '-') ?></div>
                <div class="meta">التاريخ: <?= date('Y-m-d', strtotime($details['exam_date'])) ?></div>
            </div>
            <div>
                <div class="big-score"><?= $details['summary']['final_score'] !== null ? (int)$details['summary']['final_score'] : '—' ?></div>
                <div class="meta"><?= htmlspecialchars($details['summary']['status_label']) ?> (<?= (int)$details['summary']['completed_lajna'] ?>/<?= (int)$details['summary']['required_lajna'] ?>)</div>
            </div>
        </div>

        <?php foreach ($details['evaluations'] as $ev): ?>
        <div class="card">
            <h3 style="margin:0 0 6px;color:var(--dark-blue);">
                <i class="fas fa-user-tie"></i> <?= htmlspecialchars($ev['lajna_name'] ?? 'عضو لجنة') ?>
                — <?= $ev['final_individual_score'] !== null ? round($ev['final_individual_score'], 1) : '—' ?>
            </h3>
            <table>
                <thead><tr><th>العنصر</th><th>عدد الأخطاء</th><th>الخصم لكل خطأ</th><th>إجمالي الخصم</th></tr></thead>
                <tbody>
                <?php foreach ($ev['breakdown'] as $b): ?>
                    <tr>
                        <td><?= htmlspecialchars($b['item_name'] ?? '-') ?></td>
                        <td><?= (int)$b['mistake_count'] ?></td>
                        <td><?= htmlspecialchars($b['deduction_per_mistake']) ?></td>
                        <td><?= htmlspecialchars($b['total_deduction']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($ev['husnul_adaa_score'] !== null): ?>
                <p class="meta">درجة حسن الأداء: <?= htmlspecialchars($ev['husnul_adaa_score']) ?></p>
            <?php endif; ?>
            <?php if (!empty($ev['notes'])): ?>
                <p class="meta" style="background:#f8fafc; padding:10px 14px; border-radius:10px;"><i class="fas fa-note-sticky"></i> <?= nl2br(htmlspecialchars($ev['notes'])) ?></p>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <script src="../assets/js/dashboard.js"></script>
</body>
</html>
