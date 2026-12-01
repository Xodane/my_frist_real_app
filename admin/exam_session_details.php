<?php
require_once('../db.php');
require_once('../includes/auth.php');      // session + login check + role (admin-only, folder-based) + security headers + CSRF helpers

require_once __DIR__ . '/../includes/csrf.php';
require_once('../includes/exam_functions.php');

$sessionId = (int)($_GET['id'] ?? 0);
$session = $sessionId ? examGetSession($conn, $sessionId) : null;
if (!$session) { header("Location: exam_sessions.php"); exit(); }

/* ========== POST: UPDATE RANGE ========== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_range') {
    $assignId = (int)($_POST['assignment_id'] ?? 0);
    examUpdateAssignmentRange($conn, $assignId, $_POST['start_range'] ?? '', $_POST['end_range'] ?? '');
    $_SESSION['exam_msg'] = "تم تحديث النطاق بنجاح.";
    header("Location: exam_session_details.php?id=$sessionId");
    exit;
}

$assignments = examGetAssignments($conn, $sessionId);

/* ========== STATS ========== */
$total_students = count($assignments);
$completed = count(array_filter($assignments, fn($a) => ($a['status'] ?? '') === 'completed'));
$in_exam = count(array_filter($assignments, fn($a) => ($a['status'] ?? '') === 'in_exam'));
$waiting = count(array_filter($assignments, fn($a) => ($a['status'] ?? '') === 'waiting'));
$unprepared = count(array_filter($assignments, fn($a) => ($a['status'] ?? '') === 'unprepared'));
$overall_pct = $total_students > 0 ? round(($completed / $total_students) * 100) : 0;

/* ========== FILTERS ========== */
$status_filter = $_GET['status'] ?? 'all';
$search = trim($_GET['search'] ?? '');

$filtered = $assignments;
if ($status_filter !== 'all') {
    $filtered = array_values(array_filter($filtered, fn($a) => ($a['status'] ?? '') === $status_filter));
}
if ($search !== '') {
    $needle = mb_strtolower($search);
    $filtered = array_values(array_filter($filtered, function($a) use ($needle) {
        return mb_strpos(mb_strtolower($a['full_name'] ?? ''), $needle) !== false
            || mb_strpos(mb_strtolower($a['student_code'] ?? ''), $needle) !== false;
    }));
}

$statusLabels = [
    'unprepared' => ['label' => 'غير جاهز', 'class' => 'unprepared', 'icon' => 'fa-circle-exclamation'],
    'waiting'    => ['label' => 'في قائمة الانتظار', 'class' => 'waiting', 'icon' => 'fa-hourglass-half'],
    'in_exam'    => ['label' => 'في الامتحان الآن', 'class' => 'inexam', 'icon' => 'fa-pen-to-square'],
    'completed'  => ['label' => 'مكتمل', 'class' => 'completed', 'icon' => 'fa-circle-check'],
];

$message = $_SESSION['exam_msg'] ?? '';
unset($_SESSION['exam_msg']);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>تفاصيل جلسة الامتحان - معهد الخليل</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
/* ============ EXAM SESSION DETAILS — Advanced UI ============ */
* { font-family: 'Cairo', sans-serif; }
html { scroll-behavior: smooth; }

/* ---- Hero Header ---- */
.es-hero {
    background: linear-gradient(135deg, #0F5132 0%, #1a7a4a 100%);
    border-radius: 18px;
    padding: 26px 30px;
    color: #fff;
    margin: 4px 0 22px;
    box-shadow: 0 10px 30px rgba(15, 81, 50, 0.25);
    position: relative;
    overflow: hidden;
}
.es-hero::before {
    content: '';
    position: absolute;
    top: -60%;
    left: -10%;
    width: 340px;
    height: 340px;
    background: radial-gradient(circle, rgba(212, 175, 55, 0.18), transparent 70%);
    border-radius: 50%;
    pointer-events: none;
}
.es-hero-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 16px;
    position: relative;
    z-index: 2;
    margin-bottom: 22px;
}
.es-hero-title {
    display: flex;
    align-items: center;
    gap: 14px;
}
.es-hero-back {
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
.es-hero-back:hover {
    background: rgba(255, 255, 255, 0.22);
    transform: translateX(-3px);
    color: #D4AF37;
}
.es-hero-info h1 {
    font-size: 22px;
    margin: 0 0 4px;
    color: #fff;
    font-weight: 800;
}
.es-hero-info p {
    font-size: 13px;
    color: rgba(255, 255, 255, 0.75);
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.es-hero-info p i { color: #D4AF37; font-size: 12px; }

.es-hero-status {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 18px;
    border-radius: 24px;
    font-size: 13px;
    font-weight: 800;
    background: rgba(255, 255, 255, 0.15);
    backdrop-filter: blur(10px);
    color: #fff;
    border: 1px solid rgba(255, 255, 255, 0.2);
}
.es-hero-status i { font-size: 12px; color: #D4AF37; }
.es-hero-status.open { background: rgba(22, 163, 74, 0.25); border-color: rgba(34, 197, 94, 0.4); }
.es-hero-status.open i { color: #22c55e; }
.es-hero-status.closed { background: rgba(100, 116, 139, 0.35); }

/* Meta grid inside hero */
.es-hero-meta {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 14px;
    position: relative;
    z-index: 2;
}
.es-hero-meta-item {
    background: rgba(255, 255, 255, 0.08);
    border-radius: 12px;
    padding: 14px 16px;
    border-right: 3px solid #D4AF37;
}
.es-hero-meta-item .label {
    font-size: 11.5px;
    color: rgba(255, 255, 255, 0.65);
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 6px;
}
.es-hero-meta-item .label i { color: #D4AF37; font-size: 11px; }
.es-hero-meta-item .value {
    font-size: 15px;
    font-weight: 700;
    color: #fff;
}

/* ---- Alert ---- */
.es-alert {
    padding: 14px 20px;
    border-radius: 12px;
    font-size: 14px;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 10px;
    background: #d1fae5;
    color: #065f46;
    border-right: 4px solid #16a34a;
    animation: esFadeIn 0.3s ease;
}
@keyframes esFadeIn {
    from { opacity: 0; transform: translateY(-8px); }
    to { opacity: 1; transform: translateY(0); }
}

/* ---- Stats Cards ---- */
.es-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}
.es-stat {
    background: #fff;
    border-radius: 14px;
    padding: 18px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    border-bottom: 4px solid #e5e7eb;
    display: flex;
    align-items: center;
    gap: 14px;
    transition: transform 0.2s;
}
.es-stat:hover { transform: translateY(-3px); box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1); }
.es-stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
}
.es-stat-info h3 {
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 2px;
    line-height: 1;
}
.es-stat-info p {
    font-size: 12.5px;
    color: #64748b;
    margin: 0;
    font-weight: 600;
}

.es-stat.total { border-bottom-color: #0F5132; }
.es-stat.total .es-stat-icon { background: #d1fae5; color: #0F5132; }

.es-stat.completed { border-bottom-color: #16a34a; }
.es-stat.completed .es-stat-icon { background: #d1fae5; color: #16a34a; }
.es-stat.completed h3 { color: #16a34a; }

.es-stat.inexam { border-bottom-color: #2563eb; }
.es-stat.inexam .es-stat-icon { background: #dbeafe; color: #2563eb; }
.es-stat.inexam h3 { color: #2563eb; }

.es-stat.waiting { border-bottom-color: #ca8a04; }
.es-stat.waiting .es-stat-icon { background: #fef9c3; color: #ca8a04; }
.es-stat.waiting h3 { color: #ca8a04; }

.es-stat.unprepared { border-bottom-color: #dc2626; }
.es-stat.unprepared .es-stat-icon { background: #fee2e2; color: #dc2626; }
.es-stat.unprepared h3 { color: #dc2626; }

.es-stat.progress { border-bottom-color: #D4AF37; }
.es-stat.progress .es-stat-icon { background: #fef9c3; color: #D4AF37; }
.es-stat.progress h3 { color: #0F5132; }

/* ---- Filter Bar ---- */
.es-filter-bar {
    background: #fff;
    border-radius: 14px;
    padding: 16px 20px;
    margin-bottom: 20px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    align-items: center;
}
.es-filter-status {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}
.es-pill {
    background: #f1f5f9;
    border: none;
    padding: 8px 14px;
    border-radius: 20px;
    font-size: 12.5px;
    font-weight: 700;
    color: #475569;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s;
    font-family: 'Cairo', sans-serif;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.es-pill:hover { background: #0F5132; color: #fff; }
.es-pill.active {
    background: #0F5132;
    color: #fff;
    box-shadow: 0 4px 10px rgba(15, 81, 50, 0.25);
}
.es-pill.active i { color: #D4AF37; }
.es-pill .count {
    background: rgba(255, 255, 255, 0.2);
    padding: 1px 8px;
    border-radius: 10px;
    font-size: 11px;
}
.es-pill:not(.active) .count {
    background: #e2e8f0;
    color: #64748b;
}

.es-search {
    display: flex;
    gap: 8px;
    flex: 1;
    min-width: 220px;
}
.es-search input {
    flex: 1;
    padding: 9px 14px;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    font-family: 'Cairo', sans-serif;
    font-size: 13px;
    background: #f8fafc;
    color: #334155;
}
.es-search input:focus {
    outline: none;
    border-color: #0F5132;
    background: #fff;
}
.es-search button {
    background: #0F5132;
    color: #fff;
    border: none;
    padding: 0 16px;
    border-radius: 10px;
    cursor: pointer;
    font-size: 13px;
    transition: background 0.2s;
}
.es-search button:hover { background: #1a7a4a; }

/* ---- Table Card ---- */
.es-table-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    overflow: hidden;
    margin-bottom: 24px;
}
.es-table-header {
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    padding: 16px 22px;
    color: #fff;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}
.es-table-header h3 {
    margin: 0;
    font-size: 15px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #fff;
}
.es-table-header h3 i { color: #D4AF37; }
.es-table-header .es-count-badge {
    background: rgba(255, 255, 255, 0.15);
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}

.es-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13.5px;
}
.es-table thead th {
    background: #f8fafc;
    color: #64748b;
    padding: 14px 16px;
    text-align: right;
    font-weight: 700;
    font-size: 12.5px;
    white-space: nowrap;
    border-bottom: 2px solid #eef2f6;
}
.es-table tbody tr {
    border-bottom: 1px solid #f1f5f9;
    transition: background 0.15s;
}
.es-table tbody tr:hover { background: #f8fafc; }
.es-table tbody tr:last-child { border-bottom: none; }
.es-table tbody td {
    padding: 14px 16px;
    vertical-align: middle;
    color: #334155;
}

/* Queue number */
.es-queue-num {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    color: #D4AF37;
    font-weight: 800;
    font-size: 13px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

/* Student cell */
.es-student-cell {
    display: flex;
    align-items: center;
    gap: 10px;
}
.es-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    color: #fff;
    font-weight: 800;
    font-size: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.es-student-info strong {
    display: block;
    font-size: 13.5px;
    color: #0f172a;
    font-weight: 700;
}
.es-student-info small {
    font-size: 11px;
    color: #94a3b8;
    font-weight: 500;
}

/* Range cell */
.es-range {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #f1f5f9;
    padding: 6px 12px;
    border-radius: 10px;
    font-size: 12.5px;
    font-weight: 600;
    color: #475569;
}
.es-range i { color: #0F5132; font-size: 11px; }

/* Range form */
.es-range-form {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.es-range-form input {
    width: 76px;
    padding: 7px 10px;
    border: 1.5px solid #e2e8f0;
    border-radius: 8px;
    font-family: 'Cairo', sans-serif;
    font-size: 12px;
    background: #f8fafc;
    color: #334155;
}
.es-range-form input:focus {
    outline: none;
    border-color: #0F5132;
    background: #fff;
}
.es-range-form .range-sep { color: #94a3b8; font-weight: 700; }
.es-range-form button {
    background: #0F5132;
    color: #fff;
    border: none;
    padding: 7px 12px;
    border-radius: 8px;
    font-family: 'Cairo', sans-serif;
    font-size: 11.5px;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    transition: all 0.2s;
}
.es-range-form button:hover {
    background: #1a7a4a;
    transform: translateY(-1px);
}

/* Status badge */
.es-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
}
.es-status-badge i { font-size: 12px; }
.es-status-badge.unprepared { background: #f1f5f9; color: #64748b; }
.es-status-badge.waiting    { background: #fef3c7; color: #b45309; }
.es-status-badge.inexam     { background: #dbeafe; color: #1d4ed8; }
.es-status-badge.completed  { background: #d1fae5; color: #059669; }

/* Action buttons */
.es-btn-action {
    padding: 8px 14px;
    border-radius: 10px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all 0.2s;
    border: none;
    cursor: pointer;
    font-family: 'Cairo', sans-serif;
    white-space: nowrap;
}
.es-btn-action i { font-size: 11px; }
.es-btn-action.start { background: #0F5132; color: #fff; }
.es-btn-action.start:hover {
    background: #1a7a4a;
    transform: translateY(-2px);
    box-shadow: 0 6px 15px rgba(15, 81, 50, 0.3);
}
.es-btn-action.start i { color: #D4AF37; }
.es-btn-action.continue { background: #dbeafe; color: #1d4ed8; }
.es-btn-action.continue:hover {
    background: #1d4ed8;
    color: #fff;
    transform: translateY(-2px);
}
.es-btn-action.view { background: #f1f5f9; color: #475569; }
.es-btn-action.view:hover {
    background: #0F5132;
    color: #fff;
    transform: translateY(-2px);
}
.es-btn-action.disabled {
    background: #f1f5f9;
    color: #94a3b8;
    cursor: not-allowed;
    opacity: 0.7;
}

/* Empty state */
.es-empty {
    text-align: center;
    padding: 60px 20px;
    color: #94a3b8;
}
.es-empty i {
    font-size: 52px;
    margin-bottom: 16px;
    display: block;
    color: #cbd5e1;
}
.es-empty h3 {
    font-size: 16px;
    color: #64748b;
    margin-bottom: 6px;
}
.es-empty p { font-size: 13px; margin: 0; }

/* ---- Responsive ---- */
@media (max-width: 992px) {
    .es-stats { grid-template-columns: repeat(3, 1fr); }
    .es-hero-meta { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .es-hero { padding: 20px; }
    .es-hero-info h1 { font-size: 18px; }
    .es-hero-top { flex-direction: column; align-items: flex-start; }
    .es-hero-meta { grid-template-columns: 1fr 1fr; gap: 10px; }
    .es-hero-meta-item { padding: 10px 12px; }
    .es-hero-meta-item .value { font-size: 13.5px; }
    
    .es-stats { grid-template-columns: repeat(2, 1fr); gap: 10px; }
    .es-stat { padding: 14px 12px; }
    .es-stat-icon { width: 40px; height: 40px; font-size: 17px; }
    .es-stat-info h3 { font-size: 20px; }
    .es-stat-info p { font-size: 11px; }
    
    .es-filter-bar { flex-direction: column; align-items: stretch; }
    .es-filter-status { justify-content: flex-start; }
    .es-search { width: 100%; }
    
    .es-table thead { display: none; }
    .es-table tbody tr {
        display: block;
        margin-bottom: 12px;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 14px;
        background: #fff;
    }
    .es-table tbody tr:hover { background: #fff; }
    .es-table tbody td {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 6px 0;
        border-bottom: 1px dashed #f1f5f9;
    }
    .es-table tbody td:last-child { border-bottom: none; }
    .es-table tbody td::before {
        content: attr(data-label);
        font-weight: 700;
        color: #64748b;
        font-size: 12px;
        margin-left: 8px;
    }
    .es-student-cell { min-width: auto; }
    .es-range-form { justify-content: flex-end; }
}
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>تفاصيل جلسة الامتحان</h2>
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
    <div class="es-hero">
        <div class="es-hero-top">
            <div class="es-hero-title">
                <a href="exam_sessions.php" class="es-hero-back" title="العودة لجلسات الامتحانات">
                    <i class="fas fa-arrow-right"></i>
                </a>
                <div class="es-hero-info">
                    <h1><?= htmlspecialchars($session['class_name']) ?></h1>
                    <p>
                        <i class="fas fa-file-lines"></i>
                        <?= htmlspecialchars($session['template_name']) ?>
                        <span style="color: rgba(255,255,255,0.35);">•</span>
                        <i class="fas fa-hashtag"></i>
                        جلسة #<?= (int)$session['id'] ?>
                    </p>
                </div>
            </div>
            <div class="es-hero-status <?= $session['status'] === 'open' ? 'open' : 'closed' ?>">
                <i class="fas <?= $session['status'] === 'open' ? 'fa-lock-open' : 'fa-lock' ?>"></i>
                <?= $session['status'] === 'open' ? 'مفتوحة' : 'مغلقة' ?>
            </div>
        </div>

        <div class="es-hero-meta">
            <div class="es-hero-meta-item">
                <div class="label"><i class="fas fa-user-tie"></i> أنشئت بواسطة</div>
                <div class="value"><?= htmlspecialchars($session['creator_name']) ?></div>
            </div>
            <div class="es-hero-meta-item">
                <div class="label"><i class="fas fa-calendar-alt"></i> تاريخ الإنشاء</div>
                <div class="value"><?= date('Y-m-d', strtotime($session['created_at'])) ?></div>
            </div>
            <div class="es-hero-meta-item">
                <div class="label"><i class="fas fa-users"></i> أعضاء اللجنة المطلوبين</div>
                <div class="value"><?= (int)$session['required_lajna_count'] ?> أعضاء</div>
            </div>
            <div class="es-hero-meta-item">
                <div class="label"><i class="fas fa-user-graduate"></i> إجمالي الطلاب</div>
                <div class="value"><?= $total_students ?> طالب</div>
            </div>
        </div>
    </div>

    <!-- ========== ALERT ========== -->
    <?php if ($message): ?>
        <div class="es-alert">
            <i class="fas fa-check-circle"></i>
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <!-- ========== STATS CARDS ========== -->
    <div class="es-stats">
        <div class="es-stat total">
            <div class="es-stat-icon"><i class="fas fa-users"></i></div>
            <div class="es-stat-info">
                <h3><?= $total_students ?></h3>
                <p>إجمالي الطلاب</p>
            </div>
        </div>
        <div class="es-stat completed">
            <div class="es-stat-icon"><i class="fas fa-circle-check"></i></div>
            <div class="es-stat-info">
                <h3><?= $completed ?></h3>
                <p>مكتمل</p>
            </div>
        </div>
        <div class="es-stat inexam">
            <div class="es-stat-icon"><i class="fas fa-pen-to-square"></i></div>
            <div class="es-stat-info">
                <h3><?= $in_exam ?></h3>
                <p>في الامتحان الآن</p>
            </div>
        </div>
        <div class="es-stat waiting">
            <div class="es-stat-icon"><i class="fas fa-hourglass-half"></i></div>
            <div class="es-stat-info">
                <h3><?= $waiting ?></h3>
                <p>في الانتظار</p>
            </div>
        </div>
        <div class="es-stat unprepared">
            <div class="es-stat-icon"><i class="fas fa-circle-exclamation"></i></div>
            <div class="es-stat-info">
                <h3><?= $unprepared ?></h3>
                <p>غير جاهز</p>
            </div>
        </div>
        <div class="es-stat progress">
            <div class="es-stat-icon"><i class="fas fa-chart-line"></i></div>
            <div class="es-stat-info">
                <h3><?= $overall_pct ?>%</h3>
                <p>نسبة الإنجاز</p>
            </div>
        </div>
    </div>

    <!-- ========== FILTER BAR ========== -->
    <div class="es-filter-bar">
        <div class="es-filter-status">
            <a href="?id=<?= $sessionId ?>&status=all&search=<?= urlencode($search) ?>" class="es-pill <?= $status_filter === 'all' ? 'active' : '' ?>">
                <i class="fas fa-list"></i> الكل <span class="count"><?= $total_students ?></span>
            </a>
            <a href="?id=<?= $sessionId ?>&status=unprepared&search=<?= urlencode($search) ?>" class="es-pill <?= $status_filter === 'unprepared' ? 'active' : '' ?>">
                <i class="fas fa-circle-exclamation"></i> غير جاهز <span class="count"><?= $unprepared ?></span>
            </a>
            <a href="?id=<?= $sessionId ?>&status=waiting&search=<?= urlencode($search) ?>" class="es-pill <?= $status_filter === 'waiting' ? 'active' : '' ?>">
                <i class="fas fa-hourglass-half"></i> في الانتظار <span class="count"><?= $waiting ?></span>
            </a>
            <a href="?id=<?= $sessionId ?>&status=in_exam&search=<?= urlencode($search) ?>" class="es-pill <?= $status_filter === 'in_exam' ? 'active' : '' ?>">
                <i class="fas fa-pen-to-square"></i> في الامتحان <span class="count"><?= $in_exam ?></span>
            </a>
            <a href="?id=<?= $sessionId ?>&status=completed&search=<?= urlencode($search) ?>" class="es-pill <?= $status_filter === 'completed' ? 'active' : '' ?>">
                <i class="fas fa-circle-check"></i> مكتمل <span class="count"><?= $completed ?></span>
            </a>
        </div>
        <form method="get" class="es-search">
            <input type="hidden" name="id" value="<?= $sessionId ?>">
            <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
            <input type="text" name="search" placeholder="ابحث باسم الطالب أو الكود..." value="<?= htmlspecialchars($search) ?>">
            <button type="submit"><i class="fas fa-search"></i></button>
        </form>
    </div>

    <!-- ========== STUDENTS TABLE ========== -->
    <div class="es-table-card">
        <div class="es-table-header">
            <h3><i class="fas fa-list-ul"></i> قائمة الطلاب في الجلسة</h3>
            <span class="es-count-badge"><?= count($filtered) ?> من <?= $total_students ?> طالب</span>
        </div>

        <?php if (count($filtered) === 0): ?>
            <div class="es-empty">
                <i class="fas fa-user-slash"></i>
                <h3>لا يوجد طلاب</h3>
                <p>
                    <?php if ($search !== '' || $status_filter !== 'all'): ?>
                        لا توجد نتائج مطابقة للفلاتر المحددة
                    <?php else: ?>
                        لا يوجد طلاب في هذا الفصل
                    <?php endif; ?>
                </p>
            </div>
        <?php else: ?>
        <div style="overflow-x: auto;">
            <table class="es-table">
                <thead>
                    <tr>
                        <th style="width:60px;">#</th>
                        <th>الطالب</th>
                        <th>النطاق (من - إلى)</th>
                        <th>الحالة</th>
                        <th style="text-align:center;">العمليات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($filtered as $i => $a):
                        $st = $statusLabels[$a['status']] ?? $statusLabels['unprepared'];
                        $initial = mb_substr($a['full_name'] ?? '؟', 0, 1);
                        $queueNum = $a['queue_position'] ? (int)$a['queue_position'] : ($i + 1);
                    ?>
                    <tr>
                        <td data-label="#">
                            <span class="es-queue-num"><?= $queueNum ?></span>
                        </td>
                        <td data-label="الطالب">
                            <div class="es-student-cell">
                                <div class="es-avatar"><?= htmlspecialchars($initial) ?></div>
                                <div class="es-student-info">
                                    <strong><?= htmlspecialchars($a['full_name']) ?></strong>
                                    <?php if (!empty($a['student_code'])): ?>
                                        <small><?= htmlspecialchars($a['student_code']) ?></small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td data-label="النطاق">
                            <?php if ($a['status'] === 'unprepared'): ?>
                                <form method="POST" class="es-range-form">
                                    <input type="hidden" name="action" value="update_range">
                                    <input type="hidden" name="assignment_id" value="<?= $a['id'] ?>">
                                    <input type="text" name="start_range" placeholder="من" required>
                                    <span class="range-sep">—</span>
                                    <input type="text" name="end_range" placeholder="إلى" required>
                                    <button type="submit"><i class="fas fa-check"></i> جاهز</button>
                                </form>
                            <?php else: ?>
                                <span class="es-range">
                                    <i class="fas fa-book-quran"></i>
                                    <?= htmlspecialchars($a['start_range']) ?>
                                    <span style="color:#94a3b8;">—</span>
                                    <?= htmlspecialchars($a['end_range']) ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td data-label="الحالة">
                            <span class="es-status-badge <?= $st['class'] ?>">
                                <i class="fas <?= $st['icon'] ?>"></i>
                                <?= $st['label'] ?>
                            </span>
                        </td>
                        <td data-label="العمليات" style="text-align:center;">
                            <?php if ($a['status'] === 'waiting'): ?>
                                <a href="conduct_exam.php?session_id=<?= $sessionId ?>&assignment_id=<?= $a['id'] ?>" class="es-btn-action start">
                                    <i class="fas fa-play"></i> بدء الامتحان
                                </a>
                            <?php elseif ($a['status'] === 'in_exam'): ?>
                                <a href="conduct_exam.php?session_id=<?= $sessionId ?>&assignment_id=<?= $a['id'] ?>" class="es-btn-action continue">
                                    <i class="fas fa-pen"></i> متابعة التقييم
                                </a>
                            <?php elseif ($a['status'] === 'completed'): ?>
                                <a href="conduct_exam.php?session_id=<?= $sessionId ?>&assignment_id=<?= $a['id'] ?>" class="es-btn-action view">
                                    <i class="fas fa-eye"></i> عرض التقييم
                                </a>
                            <?php else: ?>
                                <button type="button" class="es-btn-action disabled" disabled>
                                    <i class="fas fa-hourglass-start"></i> بانتظار التحديد
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>