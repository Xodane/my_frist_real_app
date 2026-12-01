<?php
session_start();
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/parent_functions.php';
require_once '../includes/exam_functions.php';

if (($_SESSION['role'] ?? '') !== 'parent') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$parent  = get_logged_in_parent($conn, $user_id);
if (!$parent) {
    session_destroy();
    header("Location: ../login.php?error=account_not_linked");
    exit();
}

$parent_id = (int) $parent['id'];
$children  = get_parent_children($conn, $parent_id);

if (empty($children)) {
    $selected_student_id = 0;
} else {
    $requested_id = filter_input(INPUT_GET, 'student_id', FILTER_VALIDATE_INT);
    if ($requested_id && parent_owns_student($conn, $parent_id, $requested_id)) {
        $selected_student_id = $requested_id;
    } else {
        $selected_student_id = (int) $children[0]['id'];
    }
}

$results = [];
if ($selected_student_id > 0) {
    // Parents only see officially completed results (all committee members finished)
    $results = examGetResultsList($conn, ['student_id' => $selected_student_id, 'status' => 'completed']);
}

$decision_labels = ['passed' => 'ناجح', 'failed' => 'راسب', 'repeat' => 'إعادة'];
$decision_class  = ['passed' => 'passed', 'failed' => 'failed', 'repeat' => 'repeat'];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>نتائج الاختبارات | Alkhalil System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="../assets/css/parent-portal.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
    .par-exam-items { margin-top:10px; padding:12px; background:#f9fafb; border-radius:10px; display:none; }
    .par-exam-items.open { display:block; }
    .par-exam-items table { width:100%; }
    .par-toggle-btn { background:none; border:none; color:var(--par-green); font-weight:600; cursor:pointer; font-size:12.5px; }
</style>
</head>
<body>

<?php include('../includes/sidebar_parent.php'); ?>

<div class="main-content par-page">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>نتائج الاختبارات</h2>
        <div class="header-right">
            <div class="profile"><i class="fas fa-user"></i><span><?= htmlspecialchars($_SESSION['username']) ?></span></div>
        </div>
    </header>

    <?php if (empty($children)): ?>
        <div class="par-card">
            <div class="par-empty"><i class="fas fa-user-slash"></i>لا يوجد طلاب مرتبطون بحسابك حالياً.</div>
        </div>
    <?php else: ?>

        <?php if (count($children) > 1): ?>
        <div class="par-child-tabs">
            <?php foreach ($children as $child): ?>
                <a class="par-child-tab <?= $child['id'] == $selected_student_id ? 'active' : '' ?>"
                   href="exam_results.php?student_id=<?= (int)$child['id'] ?>">
                    <i class="fas fa-user"></i> <?= htmlspecialchars($child['full_name']) ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="par-card">
            <h3><i class="fas fa-file-signature" style="color:var(--par-gold)"></i> نتائج الاختبارات</h3>
            <?php if (empty($results)): ?>
                <div class="par-empty"><i class="fas fa-file-circle-xmark"></i>لا توجد نتائج اختبارات مسجلة بعد.</div>
            <?php else: ?>
                <table class="par-table">
                    <thead>
                        <tr>
                            <th>التاريخ</th>
                            <th>الاختبار</th>
                            <th>الدرجة النهائية</th>
                            <th>الحالة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results as $r): ?>
                        <tr>
                            <td><?= htmlspecialchars(date('Y-m-d', strtotime($r['exam_date']))) ?></td>
                            <td><?= htmlspecialchars($r['exam_type_name'] ?? '—') ?></td>
                            <td><strong><?= (int)$r['final_score'] ?></strong></td>
                            <td>
                                <span class="par-badge <?= $r['final_score'] >= 50 ? 'passed' : 'failed' ?>">
                                    <?= $r['final_score'] >= 50 ? 'ناجح' : 'راسب' ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    <?php endif; ?>

</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>