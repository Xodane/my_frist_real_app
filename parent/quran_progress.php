<?php
session_start();
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/parent_functions.php';

if (isset($_SESSION['role']) && $_SESSION['role'] !== 'parent') {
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

$current_progress = null;
$history = [];
$subac_sessions = [];
if ($selected_student_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM quran_current_progress WHERE student_id = ?");
    $stmt->execute([$selected_student_id]);
    $current_progress = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    $stmt2 = $conn->prepare("
        SELECT * FROM quran_progress_history
        WHERE student_id = ?
        ORDER BY record_date DESC, id DESC
        LIMIT 60
    ");
    $stmt2->execute([$selected_student_id]);
    $history = $stmt2->fetchAll(PDO::FETCH_ASSOC);

    // تقرير السبق الجماعي (Subac) — الحلقة الأسبوعية التي يقرأ فيها
    // المعهد عدة أجزاء يومياً. نعرض هل انضم ابنكم لكل جلسة أم لا،
    // ومن أين انضم إن حضر.
    // ملاحظة: بعد إلغاء الحلقات، أصبحت جلسات السبق مرتبطة مباشرة
    // بالفصل (subac_sessions.class_id). لذلك الجلسات ذات الصلة بهذا
    // الطالب هي كل جلسات السبق التي أُنشئت في فصله.
    $stmt3 = $conn->prepare("
        SELECT ss.id, ss.session_date, ss.start_surah, ss.start_ayah, ss.end_surah, ss.end_ayah,
               sss.joined_surah, sss.joined_ayah, sss.mistakes, sss.remarks,
               (sss.student_id IS NOT NULL) AS did_join
        FROM subac_sessions ss
        INNER JOIN students s ON s.class_id = ss.class_id
        LEFT JOIN subac_session_students sss ON sss.session_id = ss.id AND sss.student_id = s.id
        WHERE s.id = ? AND ss.status = 'completed'
        ORDER BY ss.session_date DESC, ss.id DESC
        LIMIT 30
    ");
    $stmt3->execute([$selected_student_id]);
    $subac_sessions = $stmt3->fetchAll(PDO::FETCH_ASSOC);
}

$grade_class = [
    'ممتاز' => 'active', 'جيد جدا' => 'active', 'جيد' => 'pending',
    'مقبول' => 'pending', 'ضعيف' => 'unpaid'
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>إنجاز القرآن | Alkhalil System</title>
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
        <h2>إنجاز القرآن الكريم</h2>
        <div class="header-right">
            <div class="profile"><i class="fas fa-user"></i><span><?= htmlspecialchars($_SESSION['username']) ?></span></div>
        </div>
    </header>

    <?php if (empty($children)): ?>
        <div class="par-card"><div class="par-empty"><i class="fas fa-user-slash"></i>لا يوجد طلاب مرتبطون بحسابك حالياً.</div></div>
    <?php else: ?>

        <?php if (count($children) > 1): ?>
        <div class="par-child-tabs">
            <?php foreach ($children as $child): ?>
                <a class="par-child-tab <?= $child['id'] == $selected_student_id ? 'active' : '' ?>"
                   href="quran_progress.php?student_id=<?= (int)$child['id'] ?>">
                    <i class="fas fa-user"></i> <?= htmlspecialchars($child['full_name']) ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="par-card">
            <h3><i class="fas fa-book-open-reader" style="color:#a855f7"></i> الوضع الحالي</h3>
            <?php if ($current_progress): ?>
                <div class="par-fee-grid">
                    <div class="par-fee-box">
                        <div class="lbl">السورة الحالية</div>
                        <div class="val"><?= $current_progress['current_surah'] ?? '—' ?></div>
                    </div>
                    <div class="par-fee-box">
                        <div class="lbl">الآية الحالية</div>
                        <div class="val"><?= $current_progress['current_ayah'] ?? '—' ?></div>
                    </div>
                    <div class="par-fee-box">
                        <div class="lbl">الجزء الحالي</div>
                        <div class="val"><?= $current_progress['current_juz'] ?? '—' ?></div>
                    </div>
                    <div class="par-fee-box total">
                        <div class="lbl">الأجزاء المكتملة</div>
                        <div class="val"><?= $current_progress['completed_juz'] ?? 0 ?> / 30</div>
                    </div>
                </div>
            <?php else: ?>
                <div class="par-empty"><i class="fas fa-book"></i>لا توجد بيانات إنجاز مسجلة بعد لهذا الطالب.</div>
            <?php endif; ?>
        </div>

        <div class="par-card">
            <h3><i class="fas fa-clock-rotate-left" style="color:var(--par-green)"></i> سجل الإنجاز اليومي</h3>
            <?php if (empty($history)): ?>
                <div class="par-empty"><i class="fas fa-book-open"></i>لا توجد سجلات إنجاز بعد.</div>
            <?php else: ?>
                <table class="par-table">
                    <thead>
                        <tr><th>التاريخ</th><th>السبقي</th><th>المراجعة (المنزل)</th><th>التقييم</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $h): ?>
                        <tr>
                            <td><?= htmlspecialchars($h['record_date']) ?></td>
                            <td><?= htmlspecialchars($h['sabqi'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($h['sabqi_manzil'] ?? $h['manzil'] ?? '—') ?></td>
                            <td><?php if ($h['grade']): ?><span class="par-badge <?= $grade_class[$h['grade']] ?? '' ?>"><?= htmlspecialchars($h['grade']) ?></span><?php else: ?>—<?php endif; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- تقرير السبق الجماعي (Subac) -->
        <div class="par-card">
            <h3><i class="fas fa-users-line" style="color:#6d28d9"></i> تقرير السبق الجماعي (حلقة السبع الأسبوعي)</h3>
            <p style="font-size:12.5px;color:#64748b;margin-bottom:14px;">
                كل يوم يقرأ المعهد عدة أجزاء من القرآن ضمن حلقة السبق. هنا تجد هل انضم ابنكم لقراءة اليوم، ومن أين بدأ.
            </p>
            <?php if (empty($subac_sessions)): ?>
                <div class="par-empty"><i class="fas fa-users-slash"></i>لا توجد جلسات سبق مسجلة بعد لحلقة هذا الطالب.</div>
            <?php else: ?>
                <table class="par-table">
                    <thead>
                        <tr><th>التاريخ</th><th>قراءة اليوم (من - إلى)</th><th>الحالة</th><th>دخل من</th><th>الأخطاء</th><th>ملاحظة المعلم</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subac_sessions as $ss): ?>
                        <tr>
                            <td><?= htmlspecialchars($ss['session_date']) ?></td>
                            <td><?= htmlspecialchars($ss['start_surah'] ?? '—') ?> <?= htmlspecialchars($ss['start_ayah'] ?? '') ?>
                                ← <?= htmlspecialchars($ss['end_surah'] ?? '—') ?> <?= htmlspecialchars($ss['end_ayah'] ?? '') ?>
                            </td>
                            <td>
                                <?php if ($ss['did_join']): ?>
                                    <span class="par-badge present">انضم</span>
                                <?php else: ?>
                                    <span class="par-badge absent">لم ينضم</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($ss['did_join'] && $ss['joined_surah']): ?>
                                    <?= htmlspecialchars($ss['joined_surah']) ?> : <?= htmlspecialchars($ss['joined_ayah'] ?? '') ?>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td><?= $ss['did_join'] ? (int)$ss['mistakes'] : '—' ?></td>
                            <td><small><?= htmlspecialchars($ss['remarks'] ?? '') ?: '—' ?></small></td>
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
