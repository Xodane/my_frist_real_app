<?php
require_once('../db.php');
require_once('../includes/auth.php');      // session + login check + role (admin-only, folder-based) + security headers + CSRF helpers

require_once __DIR__ . '/../includes/csrf.php';
require_once('../includes/exam_functions.php');

$attemptId = (int)($_GET['id'] ?? 0);
$details = $attemptId ? examGetResultDetails($conn, $attemptId) : null;
if (!$details) { header("Location: exam_results.php"); exit(); }

$final_score = $details['summary']['final_score'] ?? null;
$score_class = 'score-none';
if ($final_score !== null) {
    if ($final_score >= 85) $score_class = 'score-high';
    elseif ($final_score >= 60) $score_class = 'score-mid';
    else $score_class = 'score-low';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>تفاصيل النتيجة - <?= htmlspecialchars($details['student_name']) ?></title>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
<style>
    :root {
        --primary-color: #0f172a;
        --accent-color: #2563eb;
        --accent-hover: #1d4ed8;
        --success-color: #10b981;
        --warning-color: #f59e0b;
        --bg-light: #f8fafc;
        --border-color: #e2e8f0;
        --text-dark: #1e293b;
        --text-muted: #64748b;
    }

    body {
        font-family: 'Tajawal', sans-serif;
        background-color: var(--bg-light);
    }

    .page-header-container {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-top: 20px;
        margin-bottom: 25px;
    }

    .btn-back {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: var(--text-muted);
        text-decoration: none;
        font-weight: 700;
        font-size: 14px;
        background: white;
        padding: 9px 16px;
        border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 2px 8px rgba(0,0,0,0.02);
        transition: all 0.2s ease;
    }

    .btn-back:hover {
        background: #f1f5f9;
        color: var(--primary-color);
    }

    /* Student Summary Hero Card */
    .summary-card {
        background: white;
        border-radius: 20px;
        padding: 28px;
        margin-bottom: 25px;
        border: 1px solid var(--border-color);
        box-shadow: 0 4px 20px rgba(0,0,0,0.03);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 20px;
    }

    .student-info h3 {
        color: var(--primary-color);
        font-size: 22px;
        font-weight: 800;
        margin: 0 0 10px 0;
    }

    .meta-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 15px;
        font-size: 13.5px;
        color: var(--text-muted);
    }

    .meta-item {
        display: flex;
        align-items: center;
        gap: 6px;
        background: #f8fafc;
        padding: 6px 12px;
        border-radius: 8px;
        border: 1px solid #f1f5f9;
        font-weight: 600;
    }

    .score-box {
        text-align: center;
        background: #f8fafc;
        padding: 18px 28px;
        border-radius: 16px;
        border: 1px solid var(--border-color);
        min-width: 160px;
    }

    .big-score {
        font-size: 42px;
        font-weight: 800;
        line-height: 1;
        margin-bottom: 6px;
    }

    .score-high { color: #047857; }
    .score-mid { color: #1d4ed8; }
    .score-low { color: #b45309; }
    .score-none { color: #94a3b8; }

    /* Lajna Cards */
    .lajna-card {
        background: white;
        border-radius: 18px;
        padding: 22px;
        margin-bottom: 20px;
        border: 1px solid var(--border-color);
        box-shadow: 0 4px 15px rgba(0,0,0,0.02);
    }

    .lajna-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-bottom: 15px;
        border-bottom: 1px solid var(--border-color);
        margin-bottom: 15px;
        flex-wrap: wrap;
        gap: 10px;
    }

    .lajna-title {
        font-size: 16px;
        font-weight: 800;
        color: var(--primary-color);
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .lajna-score {
        font-size: 16px;
        font-weight: 800;
        background: #eff6ff;
        color: var(--accent-color);
        padding: 4px 12px;
        border-radius: 8px;
    }

    /* Table Mini */
    .mini-table {
        width: 100%;
        border-collapse: collapse;
        text-align: right;
        margin-top: 10px;
    }

    .mini-table th {
        background-color: #f8fafc;
        color: var(--text-muted);
        font-size: 12px;
        font-weight: 700;
        padding: 10px 14px;
        border-bottom: 1px solid var(--border-color);
    }

    .mini-table td {
        padding: 12px 14px;
        font-size: 13.5px;
        color: var(--text-dark);
        border-bottom: 1px solid #f1f5f9;
    }

    .badge {
        padding: 5px 12px;
        border-radius: 20px;
        font-size: 11.5px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }

    .badge-success { background-color: #d1fae5; color: #047857; }
    .badge-warning { background-color: #fef3c7; color: #b45309; }

    .note-box {
        margin-top: 15px;
        font-size: 13px;
        color: #334155;
        background: #f8fafc;
        border-right: 4px solid var(--accent-color);
        padding: 12px 16px;
        border-radius: 8px;
        display: flex;
        align-items: flex-start;
        gap: 10px;
    }

    .performance-box {
        margin-top: 12px;
        font-size: 13px;
        font-weight: 700;
        color: #047857;
        background: #ecfdf5;
        padding: 8px 14px;
        border-radius: 8px;
        display: inline-block;
    }
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">
    <!-- Topbar -->
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>تفاصيل النتيجة</h2>
        <div class="header-right">
            <div class="profile-wrapper">
                <div class="profile" id="profileBtn">
                    <i class="fas fa-user-circle" style="font-size: 20px;"></i>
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

    <!-- Navigation Header -->
    <div class="page-header-container">
        <a href="exam_results.php" class="btn-back">
            <i class="fas fa-arrow-right"></i> العودة للنتائج
        </a>
    </div>

    <!-- Student & Exam Summary Hero Card -->
    <div class="summary-card">
        <div class="student-info">
            <h3><i class="fas fa-user-graduate" style="color: var(--accent-color);"></i> <?= htmlspecialchars($details['student_name']) ?></h3>
            <div class="meta-grid">
                <div class="meta-item"><i class="fas fa-chalkboard-teacher"></i> <?= htmlspecialchars($details['class_name'] ?? '-') ?></div>
                <div class="meta-item"><i class="fas fa-file-signature"></i> <?= htmlspecialchars($details['exam_type_name'] ?? '-') ?></div>
                <div class="meta-item"><i class="fas fa-book-open"></i> النطاق: <?= htmlspecialchars($details['start_range'] ?? '-') ?> — <?= htmlspecialchars($details['end_range'] ?? '-') ?></div>
                <div class="meta-item"><i class="fas fa-calendar-alt"></i> <?= date('Y-m-d', strtotime($details['exam_date'])) ?></div>
            </div>
        </div>
        <div class="score-box">
            <div class="big-score <?= $score_class ?>">
                <?= $details['summary']['final_score'] !== null ? number_format($details['summary']['final_score'], 1) : '—' ?>
            </div>
            <div style="font-size: 12px; color: var(--text-muted); font-weight: 700; margin-bottom: 6px;">الدرجة النهائية</div>
            <div>
                <?php if(($details['summary']['status_label'] ?? '') === 'مكتملة' || ($details['summary']['status_label'] ?? '') === 'مكتمل'): ?>
                    <span class="badge badge-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($details['summary']['status_label']) ?></span>
                <?php else: ?>
                    <span class="badge badge-warning"><i class="fas fa-clock"></i> <?= htmlspecialchars($details['summary']['status_label']) ?></span>
                <?php endif; ?>
            </div>
            <div style="font-size: 11px; color: var(--text-muted); margin-top: 5px;">
                اللجان: <?= (int)$details['summary']['completed_lajna'] ?> / <?= (int)$details['summary']['required_lajna'] ?>
            </div>
        </div>
    </div>

    <!-- Lajna Evaluation Sections -->
    <?php foreach ($details['evaluations'] as $ev): ?>
    <div class="lajna-card">
        <div class="lajna-header">
            <div class="lajna-title">
                <i class="fas fa-user-tie" style="color: var(--accent-color);"></i>
                <?= htmlspecialchars($ev['lajna_name'] ?? 'عضو لجنة') ?>
                <?php if($ev['status'] == 'completed'): ?>
                    <span class="badge badge-success"><i class="fas fa-check"></i> مكتمل</span>
                <?php else: ?>
                    <span class="badge badge-warning"><i class="fas fa-spinner"></i> قيد التقييم</span>
                <?php endif; ?>
            </div>
            <div class="lajna-score">
                الدرجة: <?= $ev['final_individual_score'] !== null ? round($ev['final_individual_score'], 1) : '—' ?>
            </div>
        </div>

        <table class="mini-table">
            <thead>
                <tr>
                    <th>العنصر</th>
                    <th>عدد الأخطاء</th>
                    <th>الخصم لكل خطأ</th>
                    <th>إجمالي الخصم</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ev['breakdown'] as $b): ?>
                <tr>
                    <td style="font-weight: 600;"><?= htmlspecialchars($b['item_name'] ?? '-') ?></td>
                    <td><span style="background:#f1f5f9; padding:2px 8px; border-radius:6px; font-weight:700;"><?= (int)$b['mistake_count'] ?></span></td>
                    <td style="color: var(--text-muted);"><?= htmlspecialchars($b['deduction_per_mistake']) ?></td>
                    <td style="color: #dc2626; font-weight: 700;"><?= htmlspecialchars($b['total_deduction']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($ev['husnul_adaa_score'] !== null): ?>
            <div class="performance-box">
                <i class="fas fa-star"></i> درجة حسن الأداء: <?= htmlspecialchars($ev['husnul_adaa_score']) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($ev['notes'])): ?>
            <div class="note-box">
                <i class="fas fa-comment-alt" style="color: var(--accent-color); margin-top: 2px;"></i>
                <div>
                    <strong>ملاحظات اللجنة:</strong><br>
                    <?= nl2br(htmlspecialchars($ev['notes'])) ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>