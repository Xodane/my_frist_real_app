<?php
require_once('../db.php');
require_once('../includes/auth.php');      // session + login check + role (admin-only, folder-based) + security headers + CSRF helpers
require_once('../includes/exam_functions.php');

$classId = (int)($_GET['class_id'] ?? 0);
$templateId = (int)($_GET['template_id'] ?? 0);
if ($classId <= 0) { die("فصل غير صحيح."); }

$results = examGetClassResults($conn, $classId, $templateId ?: null);

$classStmt = $conn->prepare("SELECT class_name FROM classes WHERE id = ?");
$classStmt->execute([$classId]);
$className = $classStmt->fetchColumn() ?: 'الفصل';

$settingsRows = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('madrasa_name')")->fetchAll(PDO::FETCH_KEY_PAIR);
$madrasaName = $settingsRows['madrasa_name'] ?? 'معهد الخليل لعلوم القرآن';

$filename = 'نتائج_' . preg_replace('/[^\p{L}\p{N}_-]/u', '_', $className) . '_' . date('Y-m-d') . '.doc';

header('Content-Type: application/msword; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title><?= htmlspecialchars($madrasaName) ?></title>
<style>
    body{ font-family: 'Traditional Arabic', 'Arial', sans-serif; direction: rtl; padding: 20px; }
    h2{ text-align:center; margin-bottom:2px; }
    p.sub{ text-align:center; color:#555; margin-top:0; }
    table{ width:100%; border-collapse:collapse; margin-top:15px; }
    th, td{ border:1px solid #333; padding:8px; text-align:center; }
    th{ background:#eee; }
</style>
</head>
<body>
    <h2><?= htmlspecialchars($madrasaName) ?></h2>
    <p class="sub">كشف نتائج امتحان الفصل: <?= htmlspecialchars($className) ?> — <?= date('Y-m-d') ?></p>
    <table>
        <thead>
            <tr>
                <th>الترتيب</th>
                <th>اسم الطالب</th>
                <th>رقم الطالب</th>
                <th>نوع الامتحان</th>
                <th>التاريخ</th>
                <th>الدرجة النهائية</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($results as $i => $r): ?>
            <tr>
                <td><?= $i+1 ?></td>
                <td style="text-align:right;"><?= htmlspecialchars($r['student_name']) ?></td>
                <td><?= htmlspecialchars($r['student_code'] ?? '-') ?></td>
                <td><?= htmlspecialchars($r['exam_type'] ?? '-') ?></td>
                <td><?= date('Y-m-d', strtotime($r['exam_date'])) ?></td>
                <td><b><?= $r['final_score'] ?></b></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</body>
</html>
