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

$filename = 'نتائج_' . preg_replace('/[^\p{L}\p{N}_-]/u', '_', $className) . '_' . date('Y-m-d') . '.xls';

header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
echo "\xEF\xBB\xBF"; // UTF-8 BOM so Excel renders Arabic correctly
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<style>
    table{ border-collapse:collapse; }
    th, td{ border:1px solid #333; padding:6px; mso-number-format:"\@"; }
    th{ background:#dbeafe; font-weight:bold; }
</style>
</head>
<body>
    <table>
        <tr><td colspan="6" style="text-align:center;font-size:16px;font-weight:bold;"><?= htmlspecialchars($madrasaName) ?></td></tr>
        <tr><td colspan="6" style="text-align:center;">كشف نتائج امتحان الفصل: <?= htmlspecialchars($className) ?> — <?= date('Y-m-d') ?></td></tr>
        <tr><td></td></tr>
        <tr>
            <th>الترتيب</th>
            <th>اسم الطالب</th>
            <th>رقم الطالب</th>
            <th>نوع الامتحان</th>
            <th>التاريخ</th>
            <th>الدرجة النهائية</th>
        </tr>
        <?php foreach ($results as $i => $r): ?>
        <tr>
            <td><?= $i+1 ?></td>
            <td><?= htmlspecialchars($r['student_name']) ?></td>
            <td><?= htmlspecialchars($r['student_code'] ?? '-') ?></td>
            <td><?= htmlspecialchars($r['exam_type'] ?? '-') ?></td>
            <td><?= date('Y-m-d', strtotime($r['exam_date'])) ?></td>
            <td><?= $r['final_score'] ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>
