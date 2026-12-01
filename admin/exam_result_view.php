<?php
require_once('../db.php');
require_once('../includes/auth.php');      // session + login check + role (admin-only, folder-based) + security headers + CSRF helpers

require_once __DIR__ . '/../includes/csrf.php';
require_once('../includes/exam_functions.php');

$classId = (int)($_GET['class_id'] ?? 0);
$templateId = (int)($_GET['template_id'] ?? 0);

$classes = $conn->query("SELECT id, class_name FROM classes ORDER BY class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$templates = examGetTemplates($conn);

$results = [];
$className = '';
if ($classId) {
    $results = examGetClassResults($conn, $classId, $templateId ?: null);
    foreach ($classes as $c) { if ($c['id'] == $classId) { $className = $c['class_name']; break; } }
}

// School branding, pulled from the settings module
$settingsRows = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('madrasa_name','madrasa_logo')")->fetchAll(PDO::FETCH_KEY_PAIR);
$madrasaName = $settingsRows['madrasa_name'] ?? 'معهد الخليل لعلوم القرآن';
$madrasaLogo = $settingsRows['madrasa_logo'] ?? '../assets/images/logo.png';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>كشف نتائج الفصل - معهد الخليل</title>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
    .page-header{ display:flex; justify-content:space-between; align-items:center; margin-top:25px; flex-wrap:wrap; gap:15px; }
    .filter-card{ background:white; border-radius:16px; padding:18px; margin-top:15px; box-shadow:0 5px 20px rgba(0,0,0,.05); }
    .filter-row{ display:flex; gap:12px; flex-wrap:wrap; align-items:end; }
    .filter-row select{ padding:10px 14px; border:1px solid #e2e8f0; border-radius:8px; font-size:13px; min-width:200px; }
    .btn-search{ background:var(--primary); color:white; border:none; padding:10px 20px; border-radius:8px; cursor:pointer; }
    .export-bar{ display:flex; gap:10px; margin-top:15px; flex-wrap:wrap; }
    .export-bar a, .export-bar button{ padding:10px 18px; border-radius:10px; text-decoration:none; font-size:13px; font-weight:600; display:inline-flex; align-items:center; gap:8px; border:none; cursor:pointer; }
    .btn-word{ background:#dbeafe; color:#1d4ed8; }
    .btn-excel{ background:#d1fae5; color:#059669; }
    .btn-print{ background:#f1f5f9; color:var(--primary); }

    .sheet{ background:white; border-radius:18px; padding:30px; margin-top:20px; box-shadow:0 5px 20px rgba(0,0,0,.05); }
    .sheet-head{ display:flex; align-items:center; justify-content:center; gap:15px; text-align:center; border-bottom:2px solid #f1f5f9; padding-bottom:20px; margin-bottom:20px; }
    .sheet-head img{ height:60px; }
    .sheet-head h2{ color:var(--primary); margin:0; }
    .sheet-head p{ color:var(--gray); margin:4px 0 0; font-size:13px; }
    table.results{ width:100%; border-collapse:collapse; }
    table.results th{ background:#f8fafc; text-align:right; padding:10px 12px; font-size:13px; color:var(--gray); }
    table.results td{ padding:10px 12px; border-bottom:1px solid #f1f5f9; font-size:14px; }
    table.results td.rank{ font-weight:700; color:var(--primary); }
    table.results td.score{ font-weight:700; color:var(--secondary); }
    .empty-state{ text-align:center; padding:40px 20px; color:var(--gray); }

    @media print{
        .sidebar, .topbar, .filter-card, .export-bar, .page-header{ display:none !important; }
        .main-content{ margin:0 !important; padding:0 !important; }
        .sheet{ box-shadow:none; }
        body{ background:white; }
    }
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>كشف نتائج الفصل</h2>
        <div class="header-right">
            <div class="profile-wrapper">
                <div class="profile" id="profileBtn">
                    <i class="fas fa-user"></i>
                    <span><?php echo htmlspecialchars($_SESSION['username']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                <div class="profile-menu" id="profileMenu">
                    <form method="post" action="../logout.php" style="display:inline;margin:0;padding:0;">
    <?= csrf_field(); ?>
    <button type="submit" style="all:unset;display:inline-flex;align-items:center;gap:8px;width:100%;box-sizing:border-box;cursor:pointer;color:inherit;font:inherit;text-align:inherit;">
<i class="fas fa-sign-out-alt"></i> تسجيل الخروج
    </button>
</form>
                </div>
            </div>
        </div>
    </header>

    <div class="page-header">
        <h2><i class="fas fa-file-export"></i> كشف نتائج الفصل <small style="display:block;font-size:12px;color:#94A3B8;">Warqadda Natiijada Fasalka</small></h2>
    </div>

    <div class="filter-card">
        <form method="GET" class="filter-row">
            <select name="class_id" required>
                <option value="">-- اختر الفصل --</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $classId==$c['id']?'selected':'' ?>><?= htmlspecialchars($c['class_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="template_id">
                <option value="">كل القوالب</option>
                <?php foreach ($templates as $t): ?>
                    <option value="<?= $t['id'] ?>" <?= $templateId==$t['id']?'selected':'' ?>><?= htmlspecialchars($t['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn-search"><i class="fas fa-search"></i> عرض الكشف</button>
        </form>
    </div>

    <?php if ($classId): ?>
    <div class="export-bar">
        <a href="exam_export_word.php?class_id=<?= $classId ?>&template_id=<?= $templateId ?>" class="btn-word"><i class="fas fa-file-word"></i> تصدير Word</a>
        <a href="exam_export_excel.php?class_id=<?= $classId ?>&template_id=<?= $templateId ?>" class="btn-excel"><i class="fas fa-file-excel"></i> تصدير Excel</a>
        <button type="button" class="btn-print" onclick="window.print()"><i class="fas fa-print"></i> طباعة</button>
    </div>

    <div class="sheet">
        <div class="sheet-head">
            <img src="<?= htmlspecialchars($madrasaLogo) ?>" alt="logo" onerror="this.style.display='none'">
            <div>
                <h2><?= htmlspecialchars($madrasaName) ?></h2>
                <p>كشف نتائج امتحان الفصل: <?= htmlspecialchars($className) ?> — <?= date('Y-m-d') ?></p>
            </div>
        </div>

        <?php if (count($results) === 0): ?>
            <div class="empty-state"><i class="fas fa-file-circle-question"></i><p>لا توجد نتائج مكتملة لهذا الفصل بعد</p></div>
        <?php else: ?>
        <table class="results">
            <thead>
                <tr><th>الترتيب</th><th>اسم الطالب</th><th>رقم الطالب</th><th>نوع الامتحان</th><th>التاريخ</th><th>الدرجة النهائية</th></tr>
            </thead>
            <tbody>
                <?php foreach ($results as $i => $r): ?>
                <tr>
                    <td class="rank"><?= $i+1 ?></td>
                    <td><?= htmlspecialchars($r['student_name']) ?></td>
                    <td><?= htmlspecialchars($r['student_code'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($r['exam_type'] ?? '-') ?></td>
                    <td><?= date('Y-m-d', strtotime($r['exam_date'])) ?></td>
                    <td class="score"><?= $r['final_score'] ?></td>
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
