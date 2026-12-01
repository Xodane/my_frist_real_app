<?php
require_once('../db.php');
require_once('../includes/auth.php');      // session + login check + role (admin-only, folder-based) + security headers + CSRF helpers

require_once __DIR__ . '/../includes/csrf.php';
require_once('../includes/exam_functions.php');

$sessionId = (int)($_GET['session_id'] ?? 0);
$assignmentId = (int)($_GET['assignment_id'] ?? 0);

if ($sessionId <= 0 || $assignmentId <= 0) { header("Location: exam_sessions.php"); exit(); }

$assignment = examGetAssignment($conn, $assignmentId);
if (!$assignment || (int)$assignment['exam_session_id'] !== $sessionId) {
    header("Location: exam_session_details.php?id=$sessionId"); exit();
}
if ($assignment['status'] === 'unprepared') {
    header("Location: exam_session_details.php?id=$sessionId"); exit();
}

$attempt = examGetOrCreateAttempt($conn, $sessionId, $assignmentId, (int)$assignment['student_id']);
if (!$attempt) { die("تعذر فتح جلسة اختبار الطالب."); }

$attemptDetails = examGetAttemptDetails($conn, (int)$attempt['id']);
$evaluation = examGetOrCreateEvaluation($conn, (int)$attempt['id'], (int)$_SESSION['user_id']);
$templateItems = examGetTemplateItems($conn, (int)$attemptDetails['exam_template_id']);

$hasHusnulAdaa = !empty($attemptDetails['has_husnul_adaa']);
$husnulMax = $hasHusnulAdaa ? (float)$attemptDetails['husnul_adaa_max_score'] : 0.0;

// ---- AJAX save / complete endpoint ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    if ($evaluation['status'] === 'completed') {
        echo json_encode(['success' => false, 'message' => 'تم إنهاء هذا التقييم مسبقاً.']);
        exit;
    }

    $dotsInput = $_POST['items'] ?? [];
    $husnulAdaa = (float)($_POST['husnul_adaa'] ?? 0);
    $notes = $_POST['notes'] ?? '';
    $action = $_POST['action'] ?? 'save';

    $saved = examSaveEvaluationProgress($conn, (int)$evaluation['id'], $dotsInput, $husnulAdaa, $templateItems, $hasHusnulAdaa, $husnulMax, $notes);

    if ($action === 'complete' && $saved) {
        examCompleteEvaluation($conn, (int)$evaluation['id']);
        examFinishAttempt($conn, (int)$attempt['id']);
        echo json_encode(['success' => true, 'completed' => true, 'redirect' => "exam_session_details.php?id=$sessionId"]);
        exit;
    }

    echo json_encode(['success' => $saved]);
    exit;
}

$savedItems = examGetEvaluationItems($conn, (int)$evaluation['id']);
$isLocked = $evaluation['status'] === 'completed';

function dotsFor($count) { return str_repeat('.', max(0, (int)$count)); }

/* ========== STATS FOR SCORE BOX ========== */
$totalDeductionSaved = 0;
foreach ($templateItems as $item) {
    $c = (int)($savedItems[$item['id']]['mistake_count'] ?? 0);
    $totalDeductionSaved += $c * (float)$item['deduction_per_mistake'];
}
$mainScoreSaved = max(0, 100 - $totalDeductionSaved);
$husnulSaved = (float)($evaluation['husnul_adaa_score'] ?? 0);
$finalScoreSaved = max(0, $mainScoreSaved + ($hasHusnulAdaa ? $husnulSaved : 0));
$initial = mb_substr($attemptDetails['full_name'] ?? '؟', 0, 1);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>إجراء امتحان - <?= htmlspecialchars($attemptDetails['full_name']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
/* ============ CONDUCT EXAM — Advanced UI ============ */
* { font-family: 'Cairo', sans-serif; }
html { scroll-behavior: smooth; }

/* ---- Hero Header ---- */
.ce-hero {
    background: linear-gradient(135deg, #0F5132 0%, #1a7a4a 100%);
    border-radius: 18px;
    padding: 24px 28px;
    color: #fff;
    margin: 4px 0 20px;
    box-shadow: 0 10px 30px rgba(15, 81, 50, 0.25);
    position: relative;
    overflow: hidden;
}
.ce-hero::before {
    content: '';
    position: absolute;
    top: -60%;
    left: -10%;
    width: 320px;
    height: 320px;
    background: radial-gradient(circle, rgba(212, 175, 55, 0.18), transparent 70%);
    border-radius: 50%;
    pointer-events: none;
}
.ce-hero-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 16px;
    position: relative;
    z-index: 2;
    margin-bottom: 20px;
}
.ce-hero-title {
    display: flex;
    align-items: center;
    gap: 14px;
}
.ce-hero-back {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.12);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    text-decoration: none;
    font-size: 16px;
    transition: all 0.2s;
    flex-shrink: 0;
}
.ce-hero-back:hover {
    background: rgba(255, 255, 255, 0.22);
    transform: translateX(-3px);
    color: #D4AF37;
}
.ce-hero-info h1 {
    font-size: 21px;
    margin: 0 0 4px;
    color: #fff;
    font-weight: 800;
}
.ce-hero-info p {
    font-size: 13px;
    color: rgba(255, 255, 255, 0.75);
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.ce-hero-info p i { color: #D4AF37; font-size: 11px; }

/* Live score card in hero */
.ce-score-card {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
    border-radius: 14px;
    padding: 14px 22px;
    text-align: center;
    min-width: 140px;
    position: relative;
    z-index: 2;
}
.ce-score-card .label {
    font-size: 11.5px;
    color: rgba(255, 255, 255, 0.7);
    font-weight: 600;
    display: block;
    margin-bottom: 4px;
    letter-spacing: 0.5px;
}
.ce-score-card .value {
    font-size: 36px;
    font-weight: 800;
    color: #D4AF37;
    line-height: 1;
    display: block;
    transition: all 0.3s ease;
}
.ce-score-card .value.low { color: #ef4444; }
.ce-score-card .value.mid { color: #eab308; }
.ce-score-card .value.high { color: #22c55e; }
.ce-score-card .suffix {
    font-size: 16px;
    color: rgba(255, 255, 255, 0.6);
    margin-right: 3px;
}

/* Meta grid inside hero */
.ce-hero-meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 12px;
    position: relative;
    z-index: 2;
}
.ce-hero-meta-item {
    background: rgba(255, 255, 255, 0.08);
    border-radius: 12px;
    padding: 12px 16px;
    border-right: 3px solid #D4AF37;
}
.ce-hero-meta-item .label {
    font-size: 11.5px;
    color: rgba(255, 255, 255, 0.65);
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 5px;
}
.ce-hero-meta-item .label i { color: #D4AF37; font-size: 11px; }
.ce-hero-meta-item .value {
    font-size: 14px;
    font-weight: 700;
    color: #fff;
}

/* ---- Locked Alert ---- */
.ce-locked {
    background: linear-gradient(135deg, #fef3c7, #fde68a);
    color: #92400e;
    padding: 16px 22px;
    border-radius: 14px;
    margin-bottom: 18px;
    font-size: 13.5px;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 12px;
    border-right: 4px solid #ca8a04;
    box-shadow: 0 4px 14px rgba(202, 138, 4, 0.15);
}
.ce-locked i { font-size: 20px; color: #ca8a04; }

/* ---- Progress Banner ---- */
.ce-progress-banner {
    background: #fff;
    border-radius: 14px;
    padding: 16px 22px;
    margin-bottom: 20px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
}
.ce-progress-info {
    flex: 1;
    min-width: 200px;
}
.ce-progress-info .top {
    display: flex;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 13px;
}
.ce-progress-info .top strong { color: #0F5132; font-weight: 800; }
.ce-progress-info .top span { color: #64748b; font-weight: 600; }
.ce-progress-bar {
    height: 10px;
    background: #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
}
.ce-progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #0F5132, #22c55e);
    border-radius: 10px;
    transition: width 0.5s ease;
}
.ce-progress-fill.mid { background: linear-gradient(90deg, #ca8a04, #eab308); }
.ce-progress-fill.low { background: linear-gradient(90deg, #dc2626, #ef4444); }

.ce-progress-icon {
    width: 54px;
    height: 54px;
    border-radius: 14px;
    background: #d1fae5;
    color: #0F5132;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    flex-shrink: 0;
}

/* ---- Eval Card ---- */
.ce-eval-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    overflow: hidden;
    margin-bottom: 24px;
}
.ce-eval-header {
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    padding: 16px 22px;
    color: #fff;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}
.ce-eval-header h3 {
    margin: 0;
    font-size: 15px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #fff;
}
.ce-eval-header h3 i { color: #D4AF37; }
.ce-eval-header .ce-badge {
    background: rgba(255, 255, 255, 0.15);
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}
.ce-eval-body {
    padding: 22px;
}

/* ---- Eval Item ---- */
.ce-item {
    background: #f8fafc;
    border-radius: 14px;
    padding: 18px 20px;
    margin-bottom: 14px;
    border-right: 4px solid #0F5132;
    transition: all 0.2s;
}
.ce-item:hover {
    background: #f1f5f9;
    border-right-color: #D4AF37;
}
.ce-item.has-mistakes {
    background: #fef2f2;
    border-right-color: #dc2626;
}
.ce-item:last-child { margin-bottom: 0; }

.ce-item-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
    flex-wrap: wrap;
    gap: 10px;
}
.ce-item-name {
    display: flex;
    align-items: center;
    gap: 10px;
}
.ce-item-num {
    width: 32px;
    height: 32px;
    border-radius: 10px;
    background: #0F5132;
    color: #D4AF37;
    font-size: 13px;
    font-weight: 800;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.ce-item-name b {
    color: #0F5132;
    font-size: 14.5px;
}
.ce-item-deduction {
    background: #fff;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 11.5px;
    color: #64748b;
    font-weight: 700;
    border: 1px solid #e2e8f0;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.ce-item-deduction i { color: #D4AF37; font-size: 10px; }

.ce-item-input-wrap {
    position: relative;
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.ce-dots-input {
    flex: 1;
    min-width: 200px;
    min-height: 52px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    padding: 12px 16px;
    font-size: 22px;
    letter-spacing: 6px;
    direction: ltr;
    text-align: right;
    font-family: 'Courier New', monospace;
    color: #dc2626;
    background: #fff;
    transition: all 0.2s;
    font-weight: 700;
}
.ce-dots-input:focus {
    outline: none;
    border-color: #0F5132;
    box-shadow: 0 0 0 4px rgba(15, 81, 50, 0.1);
}
.ce-dots-input[readonly] {
    background: #f1f5f9;
    color: #64748b;
    cursor: not-allowed;
}
.ce-dots-input.has-dots {
    border-color: #dc2626;
    background: #fef2f2;
}

/* Mistake counter */
.ce-mistake-counter {
    display: flex;
    align-items: center;
    gap: 6px;
    background: #fff;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    padding: 8px 14px;
    min-width: 120px;
    flex-shrink: 0;
}
.ce-mistake-counter .num {
    font-size: 20px;
    font-weight: 800;
    color: #0F5132;
    min-width: 24px;
    text-align: center;
}
.ce-mistake-counter .num.has-errors {
    color: #dc2626;
}
.ce-mistake-counter .lbl {
    font-size: 11px;
    color: #94a3b8;
    font-weight: 600;
    line-height: 1.2;
}

/* Husnul Adaa box */
.ce-husnul-box {
    background: linear-gradient(135deg, #fffbeb, #fef3c7);
    border: 2px solid #fbbf24;
    border-radius: 14px;
    padding: 18px 22px;
    margin-top: 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
}
.ce-husnul-info {
    display: flex;
    align-items: center;
    gap: 12px;
}
.ce-husnul-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    background: #fbbf24;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
}
.ce-husnul-info h4 {
    margin: 0 0 3px;
    font-size: 14.5px;
    color: #92400e;
    font-weight: 800;
}
.ce-husnul-info p {
    margin: 0;
    font-size: 12px;
    color: #a16207;
}
.ce-husnul-input-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
}
.ce-husnul-input {
    width: 100px;
    padding: 12px 16px;
    border: 2px solid #fbbf24;
    border-radius: 12px;
    font-family: 'Cairo', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #92400e;
    background: #fff;
    text-align: center;
}
.ce-husnul-input:focus {
    outline: none;
    border-color: #d97706;
    box-shadow: 0 0 0 4px rgba(251, 191, 36, 0.2);
}
.ce-husnul-input[readonly] {
    background: #f1f5f9;
    cursor: not-allowed;
}
.ce-husnul-max {
    font-size: 13px;
    color: #a16207;
    font-weight: 700;
}

/* Notes box */
.ce-notes-box {
    margin-top: 18px;
}
.ce-notes-box label {
    display: block;
    font-size: 14px;
    color: #0F5132;
    font-weight: 800;
    margin-bottom: 10px;
}
.ce-notes-box label .optional {
    font-size: 11.5px;
    color: #94a3b8;
    font-weight: 500;
}
.ce-notes-textarea {
    width: 100%;
    min-height: 100px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px 16px;
    font-size: 14px;
    font-family: 'Cairo', sans-serif;
    resize: vertical;
    color: #334155;
    background: #f8fafc;
    transition: all 0.2s;
}
.ce-notes-textarea:focus {
    outline: none;
    border-color: #0F5132;
    background: #fff;
    box-shadow: 0 0 0 4px rgba(15, 81, 50, 0.1);
}
.ce-notes-textarea[readonly] {
    background: #f1f5f9;
    cursor: not-allowed;
}

/* Footer */
.ce-eval-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    padding: 18px 22px;
    border-top: 1px solid #f1f5f9;
    flex-wrap: wrap;
}
.ce-save-status {
    font-size: 12.5px;
    color: #64748b;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 20px;
}
.ce-save-status.saving { color: #ca8a04; }
.ce-save-status.saved { color: #16a34a; }
.ce-save-status.error { color: #dc2626; }
.ce-save-status i { font-size: 13px; }

.ce-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 13px 26px;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 700;
    border: none;
    cursor: pointer;
    font-family: 'Cairo', sans-serif;
    transition: all 0.2s;
    text-decoration: none;
}
.ce-btn-complete {
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    color: #fff;
    box-shadow: 0 4px 14px rgba(15, 81, 50, 0.3);
}
.ce-btn-complete:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(15, 81, 50, 0.4);
}
.ce-btn-complete:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    box-shadow: none;
}
.ce-btn-complete i { color: #D4AF37; }

.ce-btn-save {
    background: #fff;
    color: #475569;
    border: 2px solid #e2e8f0;
}
.ce-btn-save:hover {
    border-color: #0F5132;
    color: #0F5132;
}

/* ---- Responsive ---- */
@media (max-width: 768px) {
    .ce-hero { padding: 18px; }
    .ce-hero-info h1 { font-size: 17px; }
    .ce-hero-top { flex-direction: column; align-items: stretch; }
    .ce-score-card { align-self: stretch; }
    .ce-hero-meta { grid-template-columns: 1fr 1fr; gap: 8px; }
    .ce-hero-meta-item { padding: 10px 12px; }
    .ce-hero-meta-item .value { font-size: 13px; }
    
    .ce-eval-body { padding: 16px; }
    .ce-item { padding: 14px 16px; }
    .ce-item-head { flex-direction: column; align-items: flex-start; }
    .ce-dots-input { font-size: 18px; min-height: 46px; letter-spacing: 4px; }
    .ce-mistake-counter { width: 100%; justify-content: center; }
    
    .ce-husnul-box { flex-direction: column; align-items: stretch; text-align: center; }
    .ce-husnul-input-wrap { justify-content: center; }
    
    .ce-eval-footer { flex-direction: column; align-items: stretch; }
    .ce-btn { width: 100%; justify-content: center; }
}
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>إجراء امتحان</h2>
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

    <!-- ========== HERO HEADER ========== -->
    <div class="ce-hero">
        <div class="ce-hero-top">
            <div class="ce-hero-title">
                <a href="exam_session_details.php?id=<?= $sessionId ?>" class="ce-hero-back" title="العودة لتفاصيل الجلسة">
                    <i class="fas fa-arrow-right"></i>
                </a>
                <div class="ce-hero-info">
                    <h1><?= htmlspecialchars($attemptDetails['full_name']) ?></h1>
                    <p>
                        <i class="fas fa-school"></i>
                        <?= htmlspecialchars($attemptDetails['class_name']) ?>
                        <span style="color: rgba(255,255,255,0.35);">•</span>
                        <i class="fas fa-file-lines"></i>
                        <?= htmlspecialchars($attemptDetails['template_name']) ?>
                    </p>
                </div>
            </div>
            <div class="ce-score-card">
                <span class="label">الدرجة الحالية</span>
                <span class="value" id="liveScore"><?= $finalScoreSaved ?><span class="suffix">/100</span></span>
            </div>
        </div>

        <div class="ce-hero-meta">
            <div class="ce-hero-meta-item">
                <div class="label"><i class="fas fa-book-quran"></i> النطاق</div>
                <div class="value"><?= htmlspecialchars($attemptDetails['start_range']) ?> — <?= htmlspecialchars($attemptDetails['end_range']) ?></div>
            </div>
            <div class="ce-hero-meta-item">
                <div class="label"><i class="fas fa-list-check"></i> عدد البنود</div>
                <div class="value"><?= count($templateItems) ?> بند</div>
            </div>
            <div class="ce-hero-meta-item">
                <div class="label"><i class="fas fa-calendar-check"></i> تاريخ الجلسة</div>
                <div class="value"><?= date('Y-m-d') ?></div>
            </div>
            <div class="ce-hero-meta-item">
                <div class="label"><i class="fas fa-circle-info"></i> الحالة</div>
                <div class="value"><?= $isLocked ? 'مكتمل' : 'قيد التقييم' ?></div>
            </div>
        </div>
    </div>

    <!-- ========== LOCKED ALERT ========== -->
    <?php if ($isLocked): ?>
        <div class="ce-locked">
            <i class="fas fa-lock"></i>
            <div>
                <div>تم إنهاء هذا التقييم مسبقاً</div>
                <small style="font-weight:500; color: #a16207;">لا يمكن إجراء أي تعديلات على البيانات المحفوظة.</small>
            </div>
        </div>
    <?php endif; ?>

    <!-- ========== PROGRESS BANNER ========== -->
    <?php
        $filledItems = 0;
        foreach ($templateItems as $item) {
            if ((int)($savedItems[$item['id']]['mistake_count'] ?? 0) > 0) $filledItems++;
        }
        $progressPct = count($templateItems) > 0 ? round(($filledItems / count($templateItems)) * 100) : 0;
        $progClass = $progressPct >= 80 ? '' : ($progressPct >= 50 ? 'mid' : 'low');
    ?>
    <div class="ce-progress-banner">
        <div class="ce-progress-icon"><i class="fas fa-clipboard-check"></i></div>
        <div class="ce-progress-info">
            <div class="top">
                <strong>تقدم التقييم</strong>
                <span><?= $filledItems ?> من <?= count($templateItems) ?> بند تم رصده</span>
            </div>
            <div class="ce-progress-bar">
                <div class="ce-progress-fill <?= $progClass ?>" id="progressFill" style="width: <?= $progressPct ?>%;"></div>
            </div>
        </div>
    </div>

    <!-- ========== EVALUATION CARD ========== -->
    <div class="ce-eval-card">
        <div class="ce-eval-header">
            <h3><i class="fas fa-clipboard-list"></i> بنود التقييم</h3>
            <span class="ce-badge"><?= count($templateItems) ?> بند</span>
        </div>

        <form id="evalForm">
            <div class="ce-eval-body">
                <?php foreach ($templateItems as $idx => $item):
                    $count = (int)($savedItems[$item['id']]['mistake_count'] ?? 0);
                    $hasMistakes = $count > 0;
                ?>
                <div class="ce-item <?= $hasMistakes ? 'has-mistakes' : '' ?>" data-item-wrap="<?= $item['id'] ?>">
                    <div class="ce-item-head">
                        <div class="ce-item-name">
                            <div class="ce-item-num"><?= $idx + 1 ?></div>
                            <b><?= htmlspecialchars($item['name']) ?></b>
                        </div>
                        <span class="ce-item-deduction">
                            <i class="fas fa-minus-circle"></i>
                            الخصم لكل خطأ: <?= htmlspecialchars($item['deduction_per_mistake']) ?>
                        </span>
                    </div>
                    <div class="ce-item-input-wrap">
                        <input type="text" class="ce-dots-input <?= $hasMistakes ? 'has-dots' : '' ?>"
                               data-item-id="<?= $item['id'] ?>"
                               data-deduction="<?= $item['deduction_per_mistake'] ?>"
                               value="<?= htmlspecialchars(dotsFor($count)) ?>"
                               placeholder="اكتب نقطة (.) لكل خطأ"
                               <?= $isLocked ? 'readonly' : '' ?>>
                        <div class="ce-mistake-counter">
                            <span class="num <?= $hasMistakes ? 'has-errors' : '' ?> mistake-count" data-item-id="<?= $item['id'] ?>"><?= $count ?></span>
                            <span class="lbl">خطأ<br>مسجل</span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <?php if ($hasHusnulAdaa): ?>
                <div class="ce-husnul-box">
                    <div class="ce-husnul-info">
                        <div class="ce-husnul-icon"><i class="fas fa-award"></i></div>
                        <div>
                            <h4>درجة حسن الأداء</h4>
                            <p>حافز إضافي للتشجيع (0 — <?= htmlspecialchars($husnulMax) ?>)</p>
                        </div>
                    </div>
                    <div class="ce-husnul-input-wrap">
                        <input type="number" id="husnulAdaa" class="ce-husnul-input"
                               step="0.5" min="0" max="<?= htmlspecialchars($husnulMax) ?>"
                               value="<?= htmlspecialchars($evaluation['husnul_adaa_score'] ?? 0) ?>"
                               <?= $isLocked ? 'readonly' : '' ?>>
                        <span class="ce-husnul-max">/ <?= htmlspecialchars($husnulMax) ?></span>
                    </div>
                </div>
                <?php endif; ?>

                <div class="ce-notes-box">
                    <label>
                        <i class="fas fa-comment-dots"></i>
                        ملاحظات إضافية عن الطالب
                        <span class="optional">(اختياري)</span>
                    </label>
                    <textarea id="evalNotes" class="ce-notes-textarea"
                              placeholder="اكتب أي ملاحظة إضافية هنا..."
                              <?= $isLocked ? 'readonly' : '' ?>><?= htmlspecialchars($evaluation['notes'] ?? '') ?></textarea>
                </div>
            </div>

            <div class="ce-eval-footer">
                <div class="ce-save-status" id="saveStatus">
                    <?php if ($isLocked): ?>
                        <i class="fas fa-lock"></i> التقييم مكتمل — لا يمكن التعديل
                    <?php else: ?>
                        <i class="fas fa-circle-info"></i> يتم الحفظ تلقائياً عند الكتابة
                    <?php endif; ?>
                </div>
                <?php if (!$isLocked): ?>
                    <button type="button" class="ce-btn ce-btn-complete" id="completeBtn">
                        <i class="fas fa-check-circle"></i> إنهاء التقييم
                    </button>
                <?php else: ?>
                    <a href="exam_session_details.php?id=<?= $sessionId ?>" class="ce-btn ce-btn-save">
                        <i class="fas fa-arrow-right"></i> العودة للجلسة
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

</div>

<script src="../assets/js/dashboard.js"></script>
<script>
const hasHusnul = <?= $hasHusnulAdaa ? 'true' : 'false' ?>;
const husnulMaxVal = <?= $hasHusnulAdaa ? (float)$husnulMax : 0 ?>;
const isLocked = <?= $isLocked ? 'true' : 'false' ?>;
let saveTimer = null;

/* ========== SCORE CALCULATION ========== */
function calculateScore() {
    let totalDeduction = 0;
    let filledItems = 0;
    const totalItems = document.querySelectorAll('.ce-dots-input').length;

    document.querySelectorAll('.ce-dots-input').forEach(inp => {
        const count = (inp.value.match(/\./g) || []).length;
        const deduction = parseFloat(inp.dataset.deduction) || 0;
        totalDeduction += count * deduction;

        const itemWrap = inp.closest('.ce-item');
        const counter = itemWrap.querySelector('.mistake-count');
        counter.textContent = count;
        counter.classList.toggle('has-errors', count > 0);
        itemWrap.classList.toggle('has-mistakes', count > 0);
        inp.classList.toggle('has-dots', count > 0);
        if (count > 0) filledItems++;
    });

    // Update progress bar
    const pct = totalItems > 0 ? Math.round((filledItems / totalItems) * 100) : 0;
    const fill = document.getElementById('progressFill');
    if (fill) {
        fill.style.width = pct + '%';
        fill.classList.remove('mid', 'low');
        if (pct < 50) fill.classList.add('low');
        else if (pct < 80) fill.classList.add('mid');
    }

    // Final score
    const husnulInput = document.getElementById('husnulAdaa');
    const husnul = husnulInput ? (parseFloat(husnulInput.value) || 0) : 0;
    const mainScore = Math.max(0, 100 - totalDeduction);
    const final = Math.max(0, mainScore + (hasHusnul ? husnul : 0));

    const scoreEl = document.getElementById('liveScore');
    scoreEl.innerHTML = Math.round(final) + '<span class="suffix">/100</span>';
    scoreEl.classList.remove('low', 'mid', 'high');
    if (final >= 80) scoreEl.classList.add('high');
    else if (final >= 60) scoreEl.classList.add('mid');
    else scoreEl.classList.add('low');
}

/* ========== SAVE STATUS HELPER ========== */
function setSaveStatus(state, message) {
    const el = document.getElementById('saveStatus');
    if (!el) return;
    el.className = 'ce-save-status' + (state ? ' ' + state : '');
    const icons = {
        saving: 'fa-spinner fa-spin',
        saved: 'fa-check-circle',
        error: 'fa-triangle-exclamation'
    };
    const icon = icons[state] || 'fa-circle-info';
    el.innerHTML = `<i class="fas ${icon}"></i> ${message}`;
}

/* ========== COLLECT PAYLOAD ========== */
function collectPayload(action) {
    const items = {};
    document.querySelectorAll('.ce-dots-input').forEach(inp => {
        items[inp.dataset.itemId] = inp.value;
    });
    const husnulInput = document.getElementById('husnulAdaa');
    const notesInput = document.getElementById('evalNotes');
    const params = new URLSearchParams();
    Object.keys(items).forEach(k => params.append('items[' + k + ']', items[k]));
    params.append('husnul_adaa', husnulInput ? husnulInput.value : 0);
    params.append('notes', notesInput ? notesInput.value : '');
    params.append('action', action);
    return params;
}

/* ========== AUTOSAVE ========== */
function autosave(action = 'save') {
    if (isLocked) return;
    setSaveStatus('saving', 'جارٍ الحفظ...');

    fetch(window.location.href, { method: 'POST', body: collectPayload(action) })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                if (data.completed && data.redirect) {
                    setSaveStatus('saved', 'تم الإنهاء — جارٍ التحويل...');
                    window.location.href = data.redirect;
                    return;
                }
                const time = new Date().toLocaleTimeString('ar-EG', { hour: '2-digit', minute: '2-digit' });
                setSaveStatus('saved', 'تم الحفظ تلقائياً — ' + time);
            } else {
                setSaveStatus('error', data.message || 'تعذر الحفظ');
            }
        })
        .catch(() => setSaveStatus('error', 'خطأ في الاتصال بالخادم'));
}

function debouncedSave() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => autosave('save'), 900);
}

/* ========== BIND EVENTS ========== */
if (!isLocked) {
    document.querySelectorAll('.ce-dots-input, #husnulAdaa').forEach(el => {
        el.addEventListener('input', () => {
            calculateScore();
            debouncedSave();
        });
    });

    const notesEl = document.getElementById('evalNotes');
    if (notesEl) notesEl.addEventListener('input', debouncedSave);

    // Save on blur for immediate persistence
    document.querySelectorAll('.ce-dots-input').forEach(el => {
        el.addEventListener('blur', () => autosave('save'));
    });

    const completeBtn = document.getElementById('completeBtn');
    if (completeBtn) {
        completeBtn.addEventListener('click', () => {
            if (confirm('هل أنت متأكد من إنهاء التقييم؟ لا يمكن التعديل بعد ذلك.')) {
                autosave('complete');
            }
        });
    }

    // Ctrl+S shortcut for quick save
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            autosave('save');
        }
    });
}

/* ========== INITIAL SCORE ========== */
calculateScore();
</script>
</body>
</html>