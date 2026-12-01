<?php
require_once('../db.php');
require_once('../includes/auth.php');      // session + login check + role (admin-only, folder-based) + security headers + CSRF helpers

require_once __DIR__ . '/../includes/csrf.php';
require_once('../includes/exam_functions.php');

$message = '';
$error = '';

/* ========== CREATE SESSION ========== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_session') {
    $classId = (int)($_POST['class_id'] ?? 0);
    $templateId = (int)($_POST['template_id'] ?? 0);
    $requiredLajna = (int)($_POST['required_lajna_count'] ?? 1);

    if ($classId <= 0 || $templateId <= 0) {
        $_SESSION['exam_error'] = "يرجى اختيار الفصل والقالب.";
    } else {
        $sessionId = examCreateSession($conn, $classId, $templateId, $requiredLajna, (int)$_SESSION['user_id']);
        if ($sessionId) {
            header("Location: exam_session_details.php?id=$sessionId");
            exit;
        }
        $_SESSION['exam_error'] = "تعذر إنشاء جلسة الامتحان.";
    }
    header("Location: exam_sessions.php");
    exit;
}

/* ========== ACTIONS ========== */
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    if ($_GET['action'] === 'close') {
        examCloseSession($conn, $id);
        $_SESSION['exam_msg'] = "تم إغلاق الجلسة.";
    } elseif ($_GET['action'] === 'open') {
        $stmt = $conn->prepare("UPDATE exam_sessions SET status = 'open' WHERE id = ?");
        $stmt->execute([$id]);
        $_SESSION['exam_msg'] = "تم إعادة فتح الجلسة بنجاح.";
    } elseif ($_GET['action'] === 'delete') {
        examDeleteSession($conn, $id);
        $_SESSION['exam_msg'] = "تم حذف الجلسة.";
    }
    header("Location: exam_sessions.php");
    exit;
}

if (isset($_SESSION['exam_msg'])) { $message = $_SESSION['exam_msg']; unset($_SESSION['exam_msg']); }
if (isset($_SESSION['exam_error'])) { $error = $_SESSION['exam_error']; unset($_SESSION['exam_error']); }

/* ========== FILTERS ========== */
$search = trim($_GET['search'] ?? '');
$status_filter = $_GET['status'] ?? 'all';
$class_filter  = (int)($_GET['class_filter'] ?? 0);

$sessions = examGetSessions($conn, $search);

// Apply extra filters in PHP (simple)
if ($status_filter !== 'all') {
    $sessions = array_values(array_filter($sessions, function($s) use ($status_filter) {
        return ($s['status'] ?? '') === $status_filter;
    }));
}
if ($class_filter > 0) {
    $sessions = array_values(array_filter($sessions, function($s) use ($class_filter) {
        return (int)($s['class_id'] ?? 0) === $class_filter;
    }));
}

$classes = $conn->query("SELECT id, class_name FROM classes WHERE status='active' ORDER BY class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$templates = examGetTemplates($conn, true);

/* ========== STATS ========== */
$total_sessions = count($sessions);
$open_count = count(array_filter($sessions, fn($s) => ($s['status'] ?? '') === 'open'));
$closed_count = count(array_filter($sessions, fn($s) => ($s['status'] ?? '') === 'closed'));
$total_students = array_sum(array_map(fn($s) => (int)($s['total_students'] ?? 0), $sessions));
$total_completed = array_sum(array_map(fn($s) => (int)($s['completed_students'] ?? 0), $sessions));
$overall_pct = $total_students > 0 ? round(($total_completed / $total_students) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>جلسات الامتحانات - معهد الخليل</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
/* ============ EXAM SESSIONS — Advanced UI ============ */
* { font-family: 'Cairo', sans-serif; }
html { scroll-behavior: smooth; }

/* ---- Page header ---- */
.es-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin: 4px 0 22px;
}
.es-header-info h2 {
    color: var(--primary, #0F5132);
    font-size: 22px;
    margin: 0 0 4px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.es-header-info h2 i { color: var(--secondary, #D4AF37); }
.es-header-info p {
    font-size: 13px;
    color: #94a3b8;
    margin: 0;
}
.es-header-actions { display: flex; gap: 10px; flex-wrap: wrap; }

.es-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 11px 22px;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 700;
    border: none;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s ease;
    font-family: 'Cairo', sans-serif;
}
.es-btn-primary {
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    color: #fff;
    box-shadow: 0 4px 14px rgba(15, 81, 50, 0.3);
}
.es-btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(15, 81, 50, 0.4);
}
.es-btn-primary i { color: #D4AF37; }
.es-btn-ghost {
    background: #fff;
    color: #475569;
    border: 1.5px solid #e2e8f0;
}
.es-btn-ghost:hover {
    border-color: #0F5132;
    color: #0F5132;
    background: #f8fafc;
}

/* ---- Alerts ---- */
.es-alert {
    padding: 14px 20px;
    border-radius: 12px;
    font-size: 14px;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 10px;
    animation: esFadeIn 0.3s ease;
}
.es-alert-success {
    background: #d1fae5;
    color: #065f46;
    border-right: 4px solid #16a34a;
}
.es-alert-danger {
    background: #fee2e2;
    color: #991b1b;
    border-right: 4px solid #dc2626;
}
@keyframes esFadeIn {
    from { opacity: 0; transform: translateY(-8px); }
    to { opacity: 1; transform: translateY(0); }
}

/* ---- Stats cards ---- */
.es-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}
.es-stat {
    background: #fff;
    border-radius: 14px;
    padding: 18px 18px;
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

.es-stat.open { border-bottom-color: #16a34a; }
.es-stat.open .es-stat-icon { background: #d1fae5; color: #16a34a; }
.es-stat.open h3 { color: #16a34a; }

.es-stat.closed { border-bottom-color: #64748b; }
.es-stat.closed .es-stat-icon { background: #f1f5f9; color: #64748b; }

.es-stat.progress { border-bottom-color: #D4AF37; }
.es-stat.progress .es-stat-icon { background: #fef9c3; color: #D4AF37; }

/* ---- Filter bar ---- */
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

/* Class & template cells */
.es-class-cell {
    display: flex;
    align-items: center;
    gap: 10px;
}
.es-class-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #D4AF37;
    font-size: 15px;
    flex-shrink: 0;
}
.es-class-info strong {
    display: block;
    font-size: 13.5px;
    color: #0f172a;
    font-weight: 700;
}
.es-class-info small {
    font-size: 11px;
    color: #94a3b8;
}

.es-template-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #f1f5f9;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    color: #475569;
}
.es-template-badge i { color: #0F5132; font-size: 11px; }

/* Progress cell */
.es-progress-cell {
    min-width: 160px;
}
.es-progress-bar {
    height: 8px;
    background: #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
    margin-bottom: 6px;
}
.es-progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #16a34a, #22c55e);
    border-radius: 10px;
    transition: width 0.5s ease;
}
.es-progress-fill.mid { background: linear-gradient(90deg, #ca8a04, #eab308); }
.es-progress-fill.low { background: linear-gradient(90deg, #dc2626, #ef4444); }
.es-progress-text {
    font-size: 11.5px;
    color: #64748b;
    display: flex;
    justify-content: space-between;
    font-weight: 600;
}
.es-progress-text strong { color: #0F5132; }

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
.es-status-badge.open { background: #d1fae5; color: #059669; }
.es-status-badge.closed { background: #f1f5f9; color: #64748b; }

/* Actions */
.es-actions {
    display: flex;
    gap: 6px;
    justify-content: center;
}
.es-action-btn {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    font-size: 13px;
    border: none;
    cursor: pointer;
    transition: all 0.2s;
    font-family: inherit;
}
.es-action-btn.view { background: #dbeafe; color: #1d4ed8; }
.es-action-btn.view:hover { background: #1d4ed8; color: #fff; transform: scale(1.08); }
.es-action-btn.close { background: #fee2e2; color: #dc2626; }
.es-action-btn.close:hover { background: #dc2626; color: #fff; transform: scale(1.08); }
.es-action-btn.open { background: #d1fae5; color: #059669; }
.es-action-btn.open:hover { background: #059669; color: #fff; transform: scale(1.08); }
.es-action-btn.delete { background: #fef2f2; color: #991b1b; }
.es-action-btn.delete:hover { background: #991b1b; color: #fff; transform: scale(1.08); }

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
.es-empty p { font-size: 13px; margin: 0 0 20px; }

/* ---- Modal ---- */
.es-modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.55);
    z-index: 3000;
    align-items: center;
    justify-content: center;
    padding: 20px;
    animation: esFadeIn 0.2s ease;
}
.es-modal-overlay.show { display: flex; }
.es-modal {
    background: #fff;
    border-radius: 18px;
    width: 100%;
    max-width: 560px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 25px 60px rgba(0, 0, 0, 0.3);
    animation: esSlideUp 0.3s ease;
}
@keyframes esSlideUp {
    from { transform: translateY(30px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}
.es-modal-header {
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    padding: 20px 24px;
    color: #fff;
    border-radius: 18px 18px 0 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.es-modal-header h3 {
    margin: 0;
    font-size: 17px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #fff;
}
.es-modal-header h3 i { color: #D4AF37; }
.es-modal-close {
    background: rgba(255, 255, 255, 0.15);
    border: none;
    color: #fff;
    width: 34px;
    height: 34px;
    border-radius: 9px;
    cursor: pointer;
    font-size: 16px;
    transition: background 0.2s;
}
.es-modal-close:hover { background: rgba(255, 255, 255, 0.25); }

.es-modal-body { padding: 24px; }

.es-field { margin-bottom: 16px; }
.es-field label {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: #0F5132;
    margin-bottom: 6px;
}
.es-field label .req { color: #dc2626; }
.es-field select,
.es-field input {
    width: 100%;
    padding: 11px 14px;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    font-family: 'Cairo', sans-serif;
    font-size: 14px;
    background: #f8fafc;
    color: #334155;
    transition: all 0.2s;
}
.es-field select:focus,
.es-field input:focus {
    outline: none;
    border-color: #0F5132;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(15, 81, 50, 0.1);
}
.es-field-hint {
    font-size: 11.5px;
    color: #94a3b8;
    margin-top: 4px;
    display: flex;
    align-items: center;
    gap: 5px;
}
.es-field-hint i { color: #D4AF37; }

.es-modal-footer {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    padding-top: 16px;
    margin-top: 8px;
    border-top: 1px solid #f1f5f9;
}
.es-modal-footer .es-btn { padding: 11px 22px; font-size: 13.5px; }

/* ---- Responsive ---- */
@media (max-width: 992px) {
    .es-stats { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .es-header { flex-direction: column; align-items: stretch; }
    .es-header-actions { justify-content: stretch; }
    .es-header-actions .es-btn { flex: 1; justify-content: center; }
    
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
    .es-class-cell,
    .es-progress-cell { min-width: auto; }
    .es-actions { justify-content: flex-start; }
}
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>جلسات الامتحانات</h2>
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

    <!-- ========== HEADER ========== -->
    <div class="es-header">
        <div class="es-header-info">
            <h2><i class="fas fa-file-alt"></i> جلسات الامتحانات</h2>
            <p>إدارة جلسات الامتحان ومتابعة تقدم الطلاب في كل فصل</p>
        </div>
        <div class="es-header-actions">
            <a href="#allSessions" class="es-btn es-btn-ghost"><i class="fas fa-list"></i> عرض الجلسات</a>
            <button type="button" class="es-btn es-btn-primary" onclick="openCreateModal()">
                <i class="fas fa-plus"></i> جلسة جديدة
            </button>
        </div>
    </div>

    <!-- ========== ALERTS ========== -->
    <?php if ($message): ?>
        <div class="es-alert es-alert-success">
            <i class="fas fa-check-circle"></i>
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="es-alert es-alert-danger">
            <i class="fas fa-triangle-exclamation"></i>
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- ========== STATS CARDS ========== -->
    <div class="es-stats">
        <div class="es-stat total">
            <div class="es-stat-icon"><i class="fas fa-layer-group"></i></div>
            <div class="es-stat-info">
                <h3><?= $total_sessions ?></h3>
                <p>إجمالي الجلسات</p>
            </div>
        </div>
        <div class="es-stat open">
            <div class="es-stat-icon"><i class="fas fa-lock-open"></i></div>
            <div class="es-stat-info">
                <h3><?= $open_count ?></h3>
                <p>جلسات مفتوحة</p>
            </div>
        </div>
        <div class="es-stat closed">
            <div class="es-stat-icon"><i class="fas fa-lock"></i></div>
            <div class="es-stat-info">
                <h3><?= $closed_count ?></h3>
                <p>جلسات مغلقة</p>
            </div>
        </div>
        <div class="es-stat progress">
            <div class="es-stat-icon"><i class="fas fa-chart-line"></i></div>
            <div class="es-stat-info">
                <h3><?= $overall_pct ?>%</h3>
                <p>نسبة الإنجاز العامة</p>
            </div>
        </div>
    </div>

    <!-- ========== FILTER BAR ========== -->
    <div class="es-filter-bar" id="allSessions">
        <div class="es-filter-status">
            <a href="?status=all&search=<?= urlencode($search) ?>" class="es-pill <?= $status_filter === 'all' ? 'active' : '' ?>">
                <i class="fas fa-list"></i> الكل <span class="count"><?= $total_sessions ?></span>
            </a>
            <a href="?status=open&search=<?= urlencode($search) ?>" class="es-pill <?= $status_filter === 'open' ? 'active' : '' ?>">
                <i class="fas fa-lock-open"></i> مفتوحة <span class="count"><?= $open_count ?></span>
            </a>
            <a href="?status=closed&search=<?= urlencode($search) ?>" class="es-pill <?= $status_filter === 'closed' ? 'active' : '' ?>">
                <i class="fas fa-lock"></i> مغلقة <span class="count"><?= $closed_count ?></span>
            </a>
        </div>
        <form method="get" class="es-search">
            <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
            <input type="text" name="search" placeholder="ابحث باسم الفصل أو القالب..." value="<?= htmlspecialchars($search) ?>">
            <button type="submit"><i class="fas fa-search"></i></button>
        </form>
    </div>

    <!-- ========== SESSIONS TABLE ========== -->
    <div class="es-table-card">
        <div class="es-table-header">
            <h3><i class="fas fa-list-ul"></i> قائمة الجلسات</h3>
            <span class="es-count-badge"><?= count($sessions) ?> جلسة</span>
        </div>

        <?php if (count($sessions) === 0): ?>
            <div class="es-empty">
                <i class="fas fa-file-alt"></i>
                <h3>لا توجد جلسات امتحان</h3>
                <p>ابدأ بإنشاء جلسة جديدة لبدء عملية الامتحان</p>
                <button type="button" class="es-btn es-btn-primary" onclick="openCreateModal()">
                    <i class="fas fa-plus"></i> إنشاء جلسة جديدة
                </button>
            </div>
        <?php else: ?>
        <div style="overflow-x: auto;">
            <table class="es-table">
                <thead>
                    <tr>
                        <th>الفصل والقالب</th>
                        <th>التقدم</th>
                        <th>أنشئت بواسطة</th>
                        <th>التاريخ</th>
                        <th>الحالة</th>
                        <th style="text-align:center">العمليات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $s):
                        $total = max(1, (int)$s['total_students']);
                        $completed = (int)$s['completed_students'];
                        $pct = round(($completed / $total) * 100);
                        $fillClass = '';
                        if ($pct < 50) $fillClass = 'low';
                        elseif ($pct < 80) $fillClass = 'mid';
                        $isOpen = ($s['status'] === 'open');
                    ?>
                    <tr>
                        <td data-label="الفصل والقالب">
                            <div class="es-class-cell">
                                <div class="es-class-icon"><i class="fas fa-school"></i></div>
                                <div class="es-class-info">
                                    <strong><?= htmlspecialchars($s['class_name']) ?></strong>
                                    <small><i class="fas fa-file-lines" style="color:#D4AF37;font-size:10px;"></i> <?= htmlspecialchars($s['template_name']) ?></small>
                                </div>
                            </div>
                        </td>
                        <td data-label="التقدم">
                            <div class="es-progress-cell">
                                <div class="es-progress-bar">
                                    <div class="es-progress-fill <?= $fillClass ?>" style="width: <?= $pct ?>%;"></div>
                                </div>
                                <div class="es-progress-text">
                                    <span><strong><?= $completed ?></strong>/<?= (int)$s['total_students'] ?> مكتمل</span>
                                    <span><?= $pct ?>%</span>
                                </div>
                            </div>
                        </td>
                        <td data-label="أنشئت بواسطة">
                            <i class="fas fa-user-circle" style="color:#94a3b8;margin-left:6px;"></i>
                            <?= htmlspecialchars($s['creator_name']) ?>
                        </td>
                        <td data-label="التاريخ">
                            <i class="fas fa-calendar-alt" style="color:#94a3b8;margin-left:6px;"></i>
                            <?= date('Y-m-d', strtotime($s['created_at'])) ?>
                        </td>
                        <td data-label="الحالة">
                            <span class="es-status-badge <?= $isOpen ? 'open' : 'closed' ?>">
                                <i class="fas <?= $isOpen ? 'fa-lock-open' : 'fa-lock' ?>"></i>
                                <?= $isOpen ? 'مفتوحة' : 'مغلقة' ?>
                            </span>
                        </td>
                        <td data-label="العمليات">
                            <div class="es-actions">
                                <a href="exam_session_details.php?id=<?= $s['id'] ?>" class="es-action-btn view" title="عرض التفاصيل">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if ($isOpen): ?>
                                    <a href="exam_sessions.php?action=close&id=<?= $s['id'] ?>" 
                                       class="es-action-btn close" title="إغلاق الجلسة"
                                       onclick="return confirm('إغلاق هذه الجلسة؟')">
                                        <i class="fas fa-lock"></i>
                                    </a>
                                <?php else: ?>
                                    <a href="exam_sessions.php?action=open&id=<?= $s['id'] ?>" 
                                       class="es-action-btn open" title="إعادة فتح الجلسة"
                                       onclick="return confirm('إعادة فتح هذه الجلسة؟')">
                                        <i class="fas fa-lock-open"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

</div>

<!-- ========== CREATE SESSION MODAL ========== -->
<div class="es-modal-overlay" id="createModal">
    <div class="es-modal">
        <div class="es-modal-header">
            <h3><i class="fas fa-plus-circle"></i> بدء جلسة امتحان جديدة</h3>
            <button type="button" class="es-modal-close" onclick="closeCreateModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form method="POST" action="exam_sessions.php">
            <input type="hidden" name="action" value="create_session">
            <div class="es-modal-body">
                <div class="es-field">
                    <label>الفصل <span class="req">*</span></label>
                    <select name="class_id" required>
                        <option value="">-- اختر الفصل --</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['class_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="es-field-hint">
                        <i class="fas fa-info-circle"></i>
                        سيتم تحميل جميع طلاب الفصل تلقائياً إلى قائمة الانتظار.
                    </div>
                </div>

                <div class="es-field">
                    <label>قالب الامتحان <span class="req">*</span></label>
                    <select name="template_id" required>
                        <option value="">-- اختر القالب --</option>
                        <?php foreach ($templates as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="es-field">
                    <label>عدد أعضاء اللجنة المطلوب <span class="req">*</span></label>
                    <input type="number" name="required_lajna_count" min="1" value="1" required>
                    <div class="es-field-hint">
                        <i class="fas fa-users"></i>
                        عدد أعضاء لجنة التحكيم المطلوبين لهذه الجلسة.
                    </div>
                </div>
            </div>
            <div class="es-modal-body" style="padding-top:0;">
                <div class="es-modal-footer">
                    <button type="button" class="es-btn es-btn-ghost" onclick="closeCreateModal()">إلغاء</button>
                    <button type="submit" class="es-btn es-btn-primary">
                        <i class="fas fa-play"></i> إنشاء الجلسة
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
/* ========== MODAL CONTROL ========== */
function openCreateModal() {
    document.getElementById('createModal').classList.add('show');
    document.body.style.overflow = 'hidden';
}
function closeCreateModal() {
    document.getElementById('createModal').classList.remove('show');
    document.body.style.overflow = '';
}

// Close on backdrop click
document.getElementById('createModal').addEventListener('click', function(e) {
    if (e.target === this) closeCreateModal();
});

// Close on ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeCreateModal();
});
</script>
</body>
</html>