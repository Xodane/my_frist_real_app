<?php
session_start();
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/parent_functions.php';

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

/* ========== Date Range Filters ========== */
$date_from = $_GET['date_from'] ?? date('Y-m-01', strtotime('-2 months'));
$date_to   = $_GET['date_to']   ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) $date_from = date('Y-m-01', strtotime('-2 months'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to))   $date_to   = date('Y-m-d');

$filter_period = $_GET['period'] ?? 'all';
// Preset periods
if ($filter_period === 'month') {
    $date_from = date('Y-m-01');
    $date_to   = date('Y-m-t');
} elseif ($filter_period === 'last30') {
    $date_from = date('Y-m-d', strtotime('-30 days'));
    $date_to   = date('Y-m-d');
} elseif ($filter_period === 'term') {
    $date_from = date('Y-m-01', strtotime('-3 months'));
    $date_to   = date('Y-m-d');
}

/* ========== Attendance Records ========== */
$attendance_records = [];
$summary = [
    'present' => 0,
    'absent'  => 0,
    'late'    => 0,
    'excused' => 0,
    'total'   => 0,
    'pct'     => 0,
];
$monthly_trend = [];
$class_name = '';

if ($selected_student_id > 0) {
    // Summary
    $sumStmt = $conn->prepare("
        SELECT 
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_cnt,
            SUM(CASE WHEN status = 'absent'  THEN 1 ELSE 0 END) AS absent_cnt,
            SUM(CASE WHEN status = 'late'    THEN 1 ELSE 0 END) AS late_cnt,
            SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) AS excused_cnt,
            COUNT(*) AS total_cnt
        FROM attendance
        WHERE student_id = ? AND attendance_date BETWEEN ? AND ?
    ");
    $sumStmt->execute([$selected_student_id, $date_from, $date_to]);
    $s = $sumStmt->fetch(PDO::FETCH_ASSOC);

    $summary['present'] = (int)($s['present_cnt'] ?? 0);
    $summary['absent']  = (int)($s['absent_cnt'] ?? 0);
    $summary['late']    = (int)($s['late_cnt'] ?? 0);
    $summary['excused'] = (int)($s['excused_cnt'] ?? 0);
    $summary['total']   = (int)($s['total_cnt'] ?? 0);

    $effective = $summary['present'] + $summary['absent'] + $summary['late'];
    $summary['pct'] = $effective > 0 ? round(($summary['present'] / $effective) * 100, 1) : 0;

    // Records
    $stmt = $conn->prepare("
        SELECT a.*, c.class_name
        FROM attendance a
        LEFT JOIN classes c ON a.class_id = c.id
        WHERE a.student_id = ? AND a.attendance_date BETWEEN ? AND ?
        ORDER BY a.attendance_date DESC, a.id DESC
        LIMIT 200
    ");
    $stmt->execute([$selected_student_id, $date_from, $date_to]);
    $attendance_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($attendance_records)) {
        $class_name = $attendance_records[0]['class_name'] ?? '';
    }

    // Monthly trend (last 6 months)
    $trendStmt = $conn->prepare("
        SELECT 
            DATE_FORMAT(attendance_date, '%Y-%m') AS ym,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_cnt,
            SUM(CASE WHEN status = 'absent'  THEN 1 ELSE 0 END) AS absent_cnt,
            SUM(CASE WHEN status = 'late'    THEN 1 ELSE 0 END) AS late_cnt,
            COUNT(*) AS total_cnt
        FROM attendance
        WHERE student_id = ? AND attendance_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        GROUP BY ym
        ORDER BY ym ASC
    ");
    $trendStmt->execute([$selected_student_id]);
    $monthly_trend = $trendStmt->fetchAll(PDO::FETCH_ASSOC);
}

$status_labels = ['present' => 'حاضر', 'absent' => 'غائب', 'late' => 'متأخر', 'excused' => 'بعذر'];
$status_class  = ['present' => 'present', 'absent' => 'absent', 'late' => 'late', 'excused' => 'excused'];
$status_icons  = ['present' => 'fa-check-circle', 'absent' => 'fa-times-circle', 'late' => 'fa-clock', 'excused' => 'fa-shield-alt'];
$session_labels = ['morning' => 'صباحي', 'breakfast' => 'إفطار', 'afternoon' => 'مسائي'];
$session_icons  = ['morning' => 'fa-sun', 'breakfast' => 'fa-mug-hot', 'afternoon' => 'fa-cloud-sun'];

$selected_child = null;
foreach ($children as $c) {
    if ((int)$c['id'] === $selected_student_id) { $selected_child = $c; break; }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>سجل الحضور | Alkhalil System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="../assets/css/parent-portal.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
/* ============ ATTENDANCE PAGE — Professional Redesign ============ */
.att-hero {
    background: linear-gradient(135deg, #0F5132 0%, #1a7a4a 100%);
    border-radius: 16px;
    padding: 26px 30px;
    color: #fff;
    margin-bottom: 22px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 18px;
    box-shadow: 0 8px 25px rgba(15, 81, 50, 0.25);
    position: relative;
    overflow: hidden;
}
.att-hero::before {
    content: '';
    position: absolute;
    top: -50%;
    left: -10%;
    width: 300px;
    height: 300px;
    background: radial-gradient(circle, rgba(212, 175, 55, 0.15), transparent 70%);
    border-radius: 50%;
    pointer-events: none;
}
.att-hero-info { position: relative; z-index: 2; }
.att-hero-info h2 {
    font-size: 22px;
    margin: 0 0 6px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #fff;
}
.att-hero-info h2 i { color: #D4AF37; }
.att-hero-info p {
    font-size: 13.5px;
    color: rgba(255, 255, 255, 0.8);
    margin: 0;
}
.att-hero-info .att-hero-meta {
    display: flex;
    gap: 18px;
    margin-top: 10px;
    flex-wrap: wrap;
}
.att-hero-info .att-hero-meta span {
    font-size: 12.5px;
    color: rgba(255, 255, 255, 0.7);
    display: flex;
    align-items: center;
    gap: 6px;
}
.att-hero-info .att-hero-meta i { color: #D4AF37; }
.att-hero-avatar {
    width: 76px;
    height: 76px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.12);
    border: 3px solid #D4AF37;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 30px;
    color: #D4AF37;
    font-weight: 800;
    position: relative;
    z-index: 2;
    flex-shrink: 0;
}

/* ---- Child Tabs ---- */
.att-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 22px;
    flex-wrap: wrap;
}
.att-tab {
    background: #fff;
    border: 2px solid #e5e7eb;
    border-radius: 12px;
    padding: 10px 18px;
    text-decoration: none;
    color: #334155;
    font-size: 13.5px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}
.att-tab:hover {
    border-color: #0F5132;
    color: #0F5132;
    transform: translateY(-2px);
}
.att-tab.active {
    background: #0F5132;
    border-color: #0F5132;
    color: #fff;
    box-shadow: 0 6px 15px rgba(15, 81, 50, 0.25);
}
.att-tab.active i { color: #D4AF37; }
.att-tab i { color: #0F5132; }

/* ---- Filter Bar ---- */
.att-filter-bar {
    background: #fff;
    border-radius: 14px;
    padding: 16px 20px;
    margin-bottom: 22px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
}
.att-period-btns {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}
.att-period-btn {
    background: #f1f5f9;
    border: none;
    padding: 8px 14px;
    border-radius: 8px;
    font-size: 12.5px;
    font-weight: 700;
    color: #475569;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s;
    font-family: 'Cairo', sans-serif;
}
.att-period-btn:hover {
    background: #0F5132;
    color: #fff;
}
.att-period-btn.active {
    background: #0F5132;
    color: #fff;
    box-shadow: 0 4px 10px rgba(15, 81, 50, 0.25);
}
.att-date-form {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}
.att-date-form label {
    font-size: 12px;
    color: #64748b;
    font-weight: 600;
}
.att-date-form input[type="date"] {
    padding: 8px 10px;
    border: 1.5px solid #e5e7eb;
    border-radius: 8px;
    font-family: 'Cairo', sans-serif;
    font-size: 12.5px;
    color: #334155;
    background: #f8fafc;
}
.att-date-form input[type="date"]:focus {
    outline: none;
    border-color: #0F5132;
    background: #fff;
}
.att-date-form button {
    background: #D4AF37;
    color: #fff;
    border: none;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
    font-family: 'Cairo', sans-serif;
    transition: all 0.2s;
}
.att-date-form button:hover {
    background: #b8962e;
}

/* ---- Summary Cards ---- */
.att-summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 14px;
    margin-bottom: 24px;
}
.att-sum-card {
    background: #fff;
    border-radius: 14px;
    padding: 18px 16px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    border-bottom: 4px solid #e5e7eb;
    transition: transform 0.2s;
    position: relative;
    overflow: hidden;
}
.att-sum-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
}
.att-sum-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    margin-bottom: 10px;
}
.att-sum-card h3 {
    font-size: 26px;
    font-weight: 800;
    margin: 0 0 4px;
    color: #0f172a;
}
.att-sum-card p {
    font-size: 12.5px;
    color: #64748b;
    margin: 0;
    font-weight: 600;
}
.att-sum-card.present { border-bottom-color: #16a34a; }
.att-sum-card.present .att-sum-icon { background: #d1fae5; color: #16a34a; }
.att-sum-card.present h3 { color: #16a34a; }

.att-sum-card.absent { border-bottom-color: #dc2626; }
.att-sum-card.absent .att-sum-icon { background: #fee2e2; color: #dc2626; }
.att-sum-card.absent h3 { color: #dc2626; }

.att-sum-card.late { border-bottom-color: #ca8a04; }
.att-sum-card.late .att-sum-icon { background: #fef9c3; color: #ca8a04; }
.att-sum-card.late h3 { color: #ca8a04; }

.att-sum-card.excused { border-bottom-color: #2563eb; }
.att-sum-card.excused .att-sum-icon { background: #dbeafe; color: #2563eb; }
.att-sum-card.excused h3 { color: #2563eb; }

/* ---- Percentage Card ---- */
.att-pct-card {
    background: #fff;
    border-radius: 16px;
    padding: 22px 24px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 24px;
    flex-wrap: wrap;
}
.att-pct-circle {
    position: relative;
    width: 110px;
    height: 110px;
    flex-shrink: 0;
}
.att-pct-circle svg {
    transform: rotate(-90deg);
    width: 100%;
    height: 100%;
}
.att-pct-circle .att-pct-bg {
    fill: none;
    stroke: #e5e7eb;
    stroke-width: 10;
}
.att-pct-circle .att-pct-fill {
    fill: none;
    stroke-width: 10;
    stroke-linecap: round;
    transition: stroke-dashoffset 0.8s ease;
}
.att-pct-circle .att-pct-text {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    font-weight: 800;
    color: #0F5132;
}
.att-pct-info { flex: 1; min-width: 200px; }
.att-pct-info h4 {
    font-size: 16px;
    color: #0F5132;
    margin: 0 0 6px;
}
.att-pct-info p {
    font-size: 13px;
    color: #64748b;
    margin: 0 0 12px;
}
.att-pct-legend {
    display: flex;
    gap: 18px;
    flex-wrap: wrap;
}
.att-pct-legend span {
    font-size: 12.5px;
    color: #475569;
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 600;
}
.att-pct-legend .dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    display: inline-block;
}
.att-pct-legend .dot.present { background: #16a34a; }
.att-pct-legend .dot.absent  { background: #dc2626; }
.att-pct-legend .dot.late    { background: #ca8a04; }
.att-pct-legend .dot.excused { background: #2563eb; }

/* ---- Table Card ---- */
.att-table-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    overflow: hidden;
    margin-bottom: 24px;
}
.att-table-header {
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    padding: 16px 22px;
    color: #fff;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}
.att-table-header h3 {
    margin: 0;
    font-size: 15px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #fff;
}
.att-table-header h3 i { color: #D4AF37; }
.att-table-header .att-count-badge {
    background: rgba(255, 255, 255, 0.15);
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}

.att-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13.5px;
}
.att-table thead th {
    background: #f8fafc;
    color: #64748b;
    padding: 14px 16px;
    text-align: right;
    font-weight: 700;
    font-size: 12.5px;
    white-space: nowrap;
    border-bottom: 2px solid #eef2f6;
}
.att-table tbody tr {
    border-bottom: 1px solid #f1f5f9;
    transition: background 0.15s;
}
.att-table tbody tr:hover { background: #f8fafc; }
.att-table tbody tr:last-child { border-bottom: none; }
.att-table tbody td {
    padding: 14px 16px;
    vertical-align: middle;
    color: #334155;
}

.att-date-cell {
    display: flex;
    align-items: center;
    gap: 10px;
}
.att-date-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: #f1f5f9;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    line-height: 1;
    flex-shrink: 0;
}
.att-date-day {
    font-size: 15px;
    font-weight: 800;
    color: #0F5132;
}
.att-date-month {
    font-size: 9px;
    font-weight: 700;
    color: #94a3b8;
    margin-top: 2px;
}
.att-date-full {
    display: flex;
    flex-direction: column;
    line-height: 1.3;
}
.att-date-full .day-name {
    font-size: 12px;
    color: #94a3b8;
    font-weight: 600;
}

.att-session-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #f1f5f9;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
    color: #475569;
}
.att-session-badge i { color: #0F5132; }

.att-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
}
.att-status-badge i { font-size: 13px; }
.att-status-badge.present { background: #d1fae5; color: #059669; }
.att-status-badge.absent  { background: #fee2e2; color: #dc2626; }
.att-status-badge.late    { background: #fef9c3; color: #ca8a04; }
.att-status-badge.excused { background: #dbeafe; color: #2563eb; }

/* ---- Empty State ---- */
.att-empty {
    text-align: center;
    padding: 60px 20px;
    color: #94a3b8;
}
.att-empty i {
    font-size: 48px;
    margin-bottom: 16px;
    display: block;
    color: #cbd5e1;
}
.att-empty h3 {
    font-size: 16px;
    color: #64748b;
    margin-bottom: 6px;
}
.att-empty p {
    font-size: 13px;
    margin: 0;
}

/* ---- Monthly Trend ---- */
.att-trend-card {
    background: #fff;
    border-radius: 16px;
    padding: 22px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    margin-bottom: 24px;
}
.att-trend-card h3 {
    font-size: 15px;
    color: #0F5132;
    margin: 0 0 18px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.att-trend-card h3 i { color: #D4AF37; }
.att-trend-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
    gap: 12px;
}
.att-trend-item {
    background: #f8fafc;
    border-radius: 10px;
    padding: 14px 12px;
    text-align: center;
    border-bottom: 3px solid #16a34a;
}
.att-trend-item .att-trend-month {
    font-size: 12px;
    color: #64748b;
    font-weight: 700;
    margin-bottom: 6px;
}
.att-trend-item .att-trend-pct {
    font-size: 22px;
    font-weight: 800;
    color: #16a34a;
}
.att-trend-item .att-trend-sub {
    font-size: 10.5px;
    color: #94a3b8;
    margin-top: 4px;
}

/* ---- Responsive ---- */
@media (max-width: 768px) {
    .att-hero { padding: 20px; }
    .att-hero-info h2 { font-size: 18px; }
    .att-hero-avatar { width: 60px; height: 60px; font-size: 24px; }
    
    .att-filter-bar { flex-direction: column; align-items: stretch; }
    .att-date-form { flex-direction: column; align-items: stretch; }
    .att-date-form > * { width: 100%; }
    .att-date-form button { width: 100%; }
    
    .att-summary-grid { grid-template-columns: repeat(2, 1fr); gap: 10px; }
    .att-sum-card { padding: 14px 12px; }
    .att-sum-card h3 { font-size: 22px; }
    .att-sum-icon { width: 38px; height: 38px; font-size: 17px; }
    
    .att-pct-card { flex-direction: column; text-align: center; }
    .att-pct-circle { width: 90px; height: 90px; }
    .att-pct-circle .att-pct-text { font-size: 18px; }
    .att-pct-legend { justify-content: center; }
    
    .att-table thead th,
    .att-table tbody td { padding: 10px 8px; font-size: 12px; }
    .att-date-icon { width: 32px; height: 32px; }
    .att-date-day { font-size: 13px; }
    .att-date-month { font-size: 8px; }
    
    .att-trend-list { grid-template-columns: repeat(3, 1fr); }
}
</style>
</head>
<body>

<?php include('../includes/sidebar_parent.php'); ?>

<div class="main-content par-page">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>سجل الحضور</h2>
        <div class="header-right">
            <div class="profile"><i class="fas fa-user"></i><span><?= htmlspecialchars($_SESSION['username']) ?></span></div>
        </div>
    </header>

    <?php if (empty($children)): ?>
        <div class="par-card">
            <div class="par-empty">
                <i class="fas fa-user-slash"></i>
                <h3>لا يوجد طلاب مرتبطون بحسابك</h3>
                <p>يرجى التواصل مع الإدارة لربط حسابك بأبنائك.</p>
            </div>
        </div>
    <?php else: ?>

        <!-- ========== HERO HEADER ========== -->
        <div class="att-hero">
            <div class="att-hero-info">
                <h2><i class="fas fa-clipboard-user"></i> سجل الحضور</h2>
                <p><?= htmlspecialchars($selected_child['full_name'] ?? '') ?></p>
                <div class="att-hero-meta">
                    <span><i class="fas fa-id-card"></i> <?= htmlspecialchars($selected_child['student_code'] ?? '') ?></span>
                    <span><i class="fas fa-layer-group"></i> <?= htmlspecialchars($class_name ?: 'بدون فصل') ?></span>
                    <span><i class="fas fa-calendar-alt"></i> <?= htmlspecialchars($date_from) ?> — <?= htmlspecialchars($date_to) ?></span>
                </div>
            </div>
            <div class="att-hero-avatar">
                <?= htmlspecialchars(mb_substr($selected_child['full_name'] ?? '؟', 0, 1)) ?>
            </div>
        </div>

        <!-- ========== CHILD TABS ========== -->
        <?php if (count($children) > 1): ?>
        <div class="att-tabs">
            <?php foreach ($children as $child): ?>
                <a class="att-tab <?= $child['id'] == $selected_student_id ? 'active' : '' ?>"
                   href="attendance.php?student_id=<?= (int)$child['id'] ?>&period=<?= htmlspecialchars($filter_period) ?>">
                    <i class="fas fa-user"></i> <?= htmlspecialchars($child['full_name']) ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- ========== FILTER BAR ========== -->
        <div class="att-filter-bar">
            <div class="att-period-btns">
                <a href="?student_id=<?= $selected_student_id ?>&period=month" class="att-period-btn <?= $filter_period === 'month' ? 'active' : '' ?>">هذا الشهر</a>
                <a href="?student_id=<?= $selected_student_id ?>&period=last30" class="att-period-btn <?= $filter_period === 'last30' ? 'active' : '' ?>">آخر 30 يوم</a>
                <a href="?student_id=<?= $selected_student_id ?>&period=term" class="att-period-btn <?= $filter_period === 'term' ? 'active' : '' ?>">آخر 3 أشهر</a>
                <a href="?student_id=<?= $selected_student_id ?>&period=all" class="att-period-btn <?= $filter_period === 'all' ? 'active' : '' ?>">الكل</a>
            </div>
            <form method="get" class="att-date-form">
                <input type="hidden" name="student_id" value="<?= $selected_student_id ?>">
                <input type="hidden" name="period" value="custom">
                <label>من</label>
                <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
                <label>إلى</label>
                <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
                <button type="submit"><i class="fas fa-search"></i> تطبيق</button>
            </form>
        </div>

        <!-- ========== SUMMARY CARDS ========== -->
        <div class="att-summary-grid">
            <div class="att-sum-card present">
                <div class="att-sum-icon"><i class="fas fa-check-circle"></i></div>
                <h3><?= $summary['present'] ?></h3>
                <p>أيام الحضور</p>
            </div>
            <div class="att-sum-card absent">
                <div class="att-sum-icon"><i class="fas fa-times-circle"></i></div>
                <h3><?= $summary['absent'] ?></h3>
                <p>أيام الغياب</p>
            </div>
            <div class="att-sum-card late">
                <div class="att-sum-icon"><i class="fas fa-clock"></i></div>
                <h3><?= $summary['late'] ?></h3>
                <p>مرات التأخير</p>
            </div>
            <div class="att-sum-card excused">
                <div class="att-sum-icon"><i class="fas fa-shield-alt"></i></div>
                <h3><?= $summary['excused'] ?></h3>
                <p>أيام بعذر</p>
            </div>
        </div>

        <!-- ========== PERCENTAGE CARD ========== -->
        <?php if ($summary['total'] > 0): ?>
        <?php
            $pct = $summary['pct'];
            $circumference = 2 * M_PI * 45; // r = 45
            $dashOffset = $circumference * (1 - $pct / 100);
            $pctColor = '#16a34a';
            if ($pct < 80) $pctColor = '#ca8a04';
            if ($pct < 60) $pctColor = '#dc2626';
        ?>
        <div class="att-pct-card">
            <div class="att-pct-circle">
                <svg viewBox="0 0 100 100">
                    <circle class="att-pct-bg" cx="50" cy="50" r="45"></circle>
                    <circle class="att-pct-fill" cx="50" cy="50" r="45"
                            style="stroke: <?= $pctColor ?>; stroke-dasharray: <?= $circumference ?>; stroke-dashoffset: <?= $dashOffset ?>;"></circle>
                </svg>
                <div class="att-pct-text" style="color: <?= $pctColor ?>;"><?= $pct ?>%</div>
            </div>
            <div class="att-pct-info">
                <h4><i class="fas fa-chart-pie"></i> نسبة الحضور الإجمالية</h4>
                <p>محسوبة بناءً على أيام الحضور والغياب والتأخير (الأيام المعذورة لا تُحتسب في النسبة)</p>
                <div class="att-pct-legend">
                    <span><span class="dot present"></span> حاضر: <?= $summary['present'] ?></span>
                    <span><span class="dot absent"></span> غائب: <?= $summary['absent'] ?></span>
                    <span><span class="dot late"></span> متأخر: <?= $summary['late'] ?></span>
                    <span><span class="dot excused"></span> بعذر: <?= $summary['excused'] ?></span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ========== MONTHLY TREND ========== -->
        <?php if (!empty($monthly_trend)): ?>
        <div class="att-trend-card">
            <h3><i class="fas fa-chart-line"></i> الأداء خلال الأشهر الستة الماضية</h3>
            <div class="att-trend-list">
                <?php foreach ($monthly_trend as $t): ?>
                    <?php
                        $monthName = date('M Y', strtotime($t['ym'] . '-01'));
                        $arMonths = ['Jan'=>'يناير','Feb'=>'فبراير','Mar'=>'مارس','Apr'=>'أبريل','May'=>'مايو','Jun'=>'يونيو','Jul'=>'يوليو','Aug'=>'أغسطس','Sep'=>'سبتمبر','Oct'=>'أكتوبر','Nov'=>'نوفمبر','Dec'=>'ديسمبر'];
                        $enMonth = date('M', strtotime($t['ym'] . '-01'));
                        $year = date('Y', strtotime($t['ym'] . '-01'));
                        $effective = (int)$t['present_cnt'] + (int)$t['absent_cnt'] + (int)$t['late_cnt'];
                        $monthPct = $effective > 0 ? round(((int)$t['present_cnt'] / $effective) * 100) : 0;
                        $monthColor = '#16a34a';
                        if ($monthPct < 80) $monthColor = '#ca8a04';
                        if ($monthPct < 60) $monthColor = '#dc2626';
                    ?>
                    <div class="att-trend-item" style="border-bottom-color: <?= $monthColor ?>;">
                        <div class="att-trend-month"><?= ($arMonths[$enMonth] ?? $enMonth) . ' ' . $year ?></div>
                        <div class="att-trend-pct" style="color: <?= $monthColor ?>;"><?= $monthPct ?>%</div>
                        <div class="att-trend-sub">حاضر <?= (int)$t['present_cnt'] ?> / غائب <?= (int)$t['absent_cnt'] ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- ========== ATTENDANCE TABLE ========== -->
        <div class="att-table-card">
            <div class="att-table-header">
                <h3><i class="fas fa-list-ul"></i> سجل الحضور التفصيلي</h3>
                <span class="att-count-badge"><?= count($attendance_records) ?> سجل</span>
            </div>

            <?php if (empty($attendance_records)): ?>
                <div class="att-empty">
                    <i class="fas fa-calendar-xmark"></i>
                    <h3>لا توجد سجلات حضور</h3>
                    <p>لا توجد سجلات حضور مسجلة في الفترة المحددة (<?= htmlspecialchars($date_from) ?> — <?= htmlspecialchars($date_to) ?>)</p>
                </div>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table class="att-table">
                        <thead>
                            <tr>
                                <th>التاريخ</th>
                                <th>اليوم</th>
                                <th>الفترة</th>
                                <th>الفصل</th>
                                <th>الحالة</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                                $arDays = ['Sunday'=>'الأحد','Monday'=>'الإثنين','Tuesday'=>'الثلاثاء','Wednesday'=>'الأربعاء','Thursday'=>'الخميس','Friday'=>'الجمعة','Saturday'=>'السبت'];
                                $enMonths = ['Jan'=>'يناير','Feb'=>'فبراير','Mar'=>'مارس','Apr'=>'أبريل','May'=>'مايو','Jun'=>'يونيو','Jul'=>'يوليو','Aug'=>'أغسطس','Sep'=>'سبتمبر','Oct'=>'أكتوبر','Nov'=>'نوفمبر','Dec'=>'ديسمبر'];
                            ?>
                            <?php foreach ($attendance_records as $rec): 
                                $ts = strtotime($rec['attendance_date']);
                                $dayNum = date('d', $ts);
                                $monthShort = date('M', $ts);
                                $dayName = $arDays[date('l', $ts)] ?? date('l', $ts);
                                $monthAr = $enMonths[$monthShort] ?? $monthShort;
                                $statusKey = $rec['status'] ?? 'present';
                            ?>
                            <tr>
                                <td>
                                    <div class="att-date-cell">
                                        <div class="att-date-icon">
                                            <span class="att-date-day"><?= $dayNum ?></span>
                                            <span class="att-date-month"><?= strtoupper($monthShort) ?></span>
                                        </div>
                                        <div class="att-date-full">
                                            <span class="day-name"><?= htmlspecialchars($dayName) ?></span>
                                            <span style="font-size:11.5px;color:#94a3b8;"><?= htmlspecialchars($rec['attendance_date']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($dayName) ?></td>
                                <td>
                                    <span class="att-session-badge">
                                        <i class="fas <?= $session_icons[$rec['session']] ?? 'fa-clock' ?>"></i>
                                        <?= $session_labels[$rec['session']] ?? htmlspecialchars($rec['session']) ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($rec['class_name'] ?? '—') ?></td>
                                <td>
                                    <span class="att-status-badge <?= $status_class[$statusKey] ?? '' ?>">
                                        <i class="fas <?= $status_icons[$statusKey] ?? 'fa-circle' ?>"></i>
                                        <?= $status_labels[$statusKey] ?? htmlspecialchars($statusKey) ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>

</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>