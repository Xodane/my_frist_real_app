<?php
session_start();
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/parent_functions.php';

// Hubi in qofka soo galay uu yahay Waalid
if (($_SESSION['role'] ?? '') !== 'parent') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$parent  = get_logged_in_parent($conn, $user_id);

if (!$parent) {
    // Account-kan weli lama xidhin diiwaan waalid — waa xaalad aan caadi ahayn
    session_destroy();
    header("Location: ../login.php?error=account_not_linked");
    exit();
}

$parent_id = (int) $parent['id'];
$children  = get_parent_children($conn, $parent_id);
$student_ids = array_column($children, 'id');

// ---- Xisaabinta xaadirinta maanta ----
$present_today = 0;
$absent_today  = 0;
if (!empty($student_ids)) {
    $placeholders = implode(',', array_fill(0, count($student_ids), '?'));
    $stmt = $conn->prepare("
        SELECT status, COUNT(*) AS c FROM attendance
        WHERE student_id IN ($placeholders) AND attendance_date = CURRENT_DATE()
        GROUP BY status
    ");
    $stmt->execute($student_ids);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($row['status'] === 'present') $present_today = (int) $row['c'];
        if ($row['status'] === 'absent')  $absent_today  = (int) $row['c'];
    }
}

// ---- Natiijada ugu dambeysay ee imtixaanka ----
$latest_exam = null;
if (!empty($student_ids)) {
    $stmt = $conn->prepare("
        SELECT s.full_name AS student_name, ROUND(AVG(ee.final_individual_score)) AS percentage,
               DATE(sa.completed_at) AS exam_date
        FROM exam_student_attempts sa
        INNER JOIN students s ON sa.student_id = s.id
        INNER JOIN exam_sessions es ON es.id = sa.exam_session_id
        INNER JOIN exam_evaluations ee ON ee.student_attempt_id = sa.id AND ee.status = 'completed'
        WHERE sa.student_id IN ($placeholders) AND sa.status = 'completed'
        GROUP BY sa.id, s.full_name, sa.completed_at, es.required_lajna_count
        HAVING COUNT(ee.id) >= es.required_lajna_count
        ORDER BY sa.completed_at DESC LIMIT 1
    ");
    $stmt->execute($student_ids);
    $latest_exam = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// ---- Xaaladda lacagta bishan (per child, via contracts by parent) ----
$contract = null;
$paid_this_month = false;
try {
    $c = $conn->prepare("SELECT * FROM contracts WHERE parent_id = ? LIMIT 1");
    $c->execute([$parent_id]);
    $contract = $c->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($contract) {
        $p = $conn->prepare("
            SELECT COUNT(*) FROM payments
            WHERE parent_id = ? AND payment_month = ? AND status = 'completed'
        ");
        $p->execute([$parent_id, date('Y-m')]);
        $paid_this_month = $p->fetchColumn() > 0;
    }
} catch (PDOException $e) { /* silently ignore */ }

$ar_months = [1=>'يناير',2=>'فبراير',3=>'مارس',4=>'أبريل',5=>'مايو',6=>'يونيو',7=>'يوليو',8=>'أغسطس',9=>'سبتمبر',10=>'أكتوبر',11=>'نوفمبر',12=>'ديسمبر'];
$greeting = intval(date('H')) < 12 ? 'صباح الخير' : 'مساء الخير';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>لوحة تحكم ولي الأمر | Alkhalil System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="../assets/css/parent-portal.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>

<?php include('../includes/sidebar_parent.php'); ?>

<div class="main-content par-page">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>لوحة تحكم ولي الأمر</h2>
        <div class="header-right">
            <div class="profile">
                <i class="fas fa-user"></i>
                <span><?= htmlspecialchars($_SESSION['username']) ?></span>
            </div>
        </div>
    </header>

    <!-- HERO -->
    <section class="par-hero">
        <div>
            <h1>السلام عليكم، <?= $greeting ?> — <?= htmlspecialchars($parent['full_name']) ?></h1>
            <p>هذه لوحة متابعة أبنائك في معهد الخليل — <?= count($children) ?> طالب مسجل باسمك</p>
        </div>
        <div class="par-hero-icon"><i class="fas fa-people-roof"></i></div>
    </section>

    <?php if (empty($children)): ?>
        <div class="par-card">
            <div class="par-empty">
                <i class="fas fa-user-slash"></i>
                لا يوجد طلاب مرتبطون بحسابك حالياً. يرجى مراجعة إدارة المعهد.
            </div>
        </div>
    <?php else: ?>

    <!-- QUICK STATS -->
    <section class="par-stats">
        <div class="par-stat-card green">
            <div class="par-stat-icon"><i class="fas fa-user-graduate"></i></div>
            <div><h3><?= count($children) ?></h3><p>عدد الأبناء المسجلين</p></div>
        </div>
        <div class="par-stat-card blue">
            <div class="par-stat-icon"><i class="fas fa-clipboard-check"></i></div>
            <div><h3><?= $present_today ?></h3><p>حاضر اليوم</p></div>
        </div>
        <div class="par-stat-card <?= $absent_today > 0 ? 'red' : 'green' ?>">
            <div class="par-stat-icon"><i class="fas fa-user-clock"></i></div>
            <div><h3><?= $absent_today ?></h3><p>غائب اليوم</p></div>
        </div>
        <div class="par-stat-card <?= $paid_this_month ? 'green' : 'gold' ?>">
            <div class="par-stat-icon"><i class="fas fa-money-bill-wave"></i></div>
            <div><h3><?= $paid_this_month ? 'مدفوع' : 'غير مدفوع' ?></h3><p>رسوم شهر <?= $ar_months[intval(date('n'))] ?></p></div>
        </div>
    </section>

    <!-- CHILDREN LIST -->
    <div class="par-card">
        <h3><i class="fas fa-users" style="color:var(--par-green)"></i> أبنائي</h3>
        <table class="par-table">
            <thead>
                <tr><th>كود الطالب</th><th>الاسم</th><th>الفصل</th><th>الحالة</th></tr>
            </thead>
            <tbody>
                <?php foreach ($children as $child): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($child['student_code']) ?></strong></td>
                    <td><?= htmlspecialchars($child['full_name']) ?></td>
                    <td><?= htmlspecialchars($child['class_name'] ?? 'غير محدد') ?></td>
                    <td>
                        <span class="par-badge <?= ($child['status'] ?? 'active') == 'active' ? 'active' : 'unpaid' ?>">
                            <?= ($child['status'] ?? 'active') == 'active' ? 'نشط' : 'موقوف' ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($latest_exam): ?>
    <div class="par-card">
        <h3><i class="fas fa-file-signature" style="color:var(--par-gold)"></i> آخر نتيجة اختبار</h3>
        <p style="font-size:14px;color:#334155;">
            <strong><?= htmlspecialchars($latest_exam['student_name']) ?></strong>
            حصل على <strong><?= htmlspecialchars($latest_exam['percentage']) ?></strong> درجة
            بتاريخ <?= htmlspecialchars($latest_exam['exam_date']) ?>
        </p>
        <a href="exam_results.php" style="display:inline-block;margin-top:12px;color:var(--par-green);font-weight:600;font-size:13.5px;text-decoration:none;">
            عرض كل النتائج <i class="fas fa-arrow-left"></i>
        </a>
    </div>
    <?php endif; ?>

    <?php endif; ?>

</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>
