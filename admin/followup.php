<?php
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/attendance_functions.php';

if (isset($_SESSION['role']) && $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$followup_statuses = followupStatuses();
$session_labels = attendanceSessions();

/* ========== FILTERS ========== */
$status_filter  = $_GET['status'] ?? '';
$session_filter = $_GET['session'] ?? '';
$date_from      = $_GET['date_from'] ?? '';
$date_to        = $_GET['date_to'] ?? '';
$search         = trim($_GET['q'] ?? '');

if ($status_filter !== '' && !array_key_exists($status_filter, $followup_statuses)) {
    $status_filter = '';
}
if ($session_filter !== '' && !array_key_exists($session_filter, $session_labels)) {
    $session_filter = '';
}
if ($date_from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) $date_from = '';
if ($date_to   !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to))   $date_to   = '';

$error_message = '';

try {
    $sql = "
        SELECT af.id, af.reason, af.expected_return, af.notes, af.status, af.updated_at,
               s.full_name AS student_name, s.parent_id,
               p.full_name AS parent_name,
               c.class_name,
               a.attendance_date, a.session
        FROM attendance_followups af
        INNER JOIN students s ON af.student_id = s.id
        INNER JOIN classes c ON s.class_id = c.id
        INNER JOIN attendance a ON af.attendance_id = a.id
        LEFT JOIN parents p ON p.id = s.parent_id
        WHERE 1=1
    ";
    $params = [];

    if ($status_filter !== '') {
        $sql .= " AND af.status = ? ";
        $params[] = $status_filter;
    }
    if ($session_filter !== '') {
        $sql .= " AND a.session = ? ";
        $params[] = $session_filter;
    }
    if ($date_from !== '') {
        $sql .= " AND a.attendance_date >= ? ";
        $params[] = $date_from;
    }
    if ($date_to !== '') {
        $sql .= " AND a.attendance_date <= ? ";
        $params[] = $date_to;
    }
    if ($search !== '') {
        $sql .= " AND (s.full_name LIKE ? OR c.class_name LIKE ? OR p.full_name LIKE ?) ";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    $sql .= " ORDER BY af.status = 'pending' DESC, a.attendance_date DESC, af.updated_at DESC";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $followups = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message = "خطأ في قاعدة البيانات: " . $e->getMessage();
    $followups = [];
}

/* ========== STATS ========== */
try {
    $stats_stmt = $conn->query("
        SELECT 
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status = 'called_parent' THEN 1 ELSE 0 END) AS called_parent,
            SUM(CASE WHEN status = 'reason_received' THEN 1 ELSE 0 END) AS reason_received,
            SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) AS resolved
        FROM attendance_followups
    ");
    $raw_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $raw_stats = ['total' => 0, 'pending' => 0, 'called_parent' => 0, 'reason_received' => 0, 'resolved' => 0];
}

$status_counts = [
    'pending'         => (int)($raw_stats['pending'] ?? 0),
    'called_parent'   => (int)($raw_stats['called_parent'] ?? 0),
    'reason_received' => (int)($raw_stats['reason_received'] ?? 0),
    'resolved'        => (int)($raw_stats['resolved'] ?? 0),
];
$total_followups = (int)($raw_stats['total'] ?? 0);

/* ========== BULK RECIPIENTS ========== */
$bulkRecipients = [];
foreach ($followups as $f) {
    if (!empty($f['parent_id']) && !isset($bulkRecipients[$f['parent_id']])) {
        $bulkRecipients[$f['parent_id']] = $f['parent_name'] ?: $f['student_name'];
    }
}

/* ========== ACTIVE FILTERS COUNT ========== */
$activeFilters = 0;
if ($status_filter !== '')  $activeFilters++;
if ($session_filter !== '') $activeFilters++;
if ($date_from !== '')      $activeFilters++;
if ($date_to !== '')        $activeFilters++;
if ($search !== '')         $activeFilters++;

/* ========== QUERY STRING BUILDER ========== */
function buildQuery($overrides = []) {
    $params = [
        'status'    => $_GET['status']    ?? '',
        'session'   => $_GET['session']   ?? '',
        'date_from' => $_GET['date_from'] ?? '',
        'date_to'   => $_GET['date_to']   ?? '',
        'q'         => $_GET['q']         ?? '',
    ];
    foreach ($overrides as $k => $v) {
        if ($v === '' || $v === null) unset($params[$k]);
        else $params[$k] = $v;
    }
    $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
    return http_build_query($params);
}

/* ========== STATUS ICONS ========== */
$status_icons = [
    'pending'         => 'fa-hourglass-half',
    'called_parent'   => 'fa-phone',
    'reason_received' => 'fa-clipboard-check',
    'resolved'        => 'fa-circle-check',
];

/* ========== SESSION ICONS ========== */
$session_icons = [
    'morning'   => 'fa-sun',
    'breakfast' => 'fa-mug-hot',
    'afternoon' => 'fa-cloud-sun',
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مركز متابعة الغياب | Alkhalil System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
    /* ============ FOLLOWUP — Advanced UI ============ */
    * { font-family: 'Cairo', sans-serif; }
    html { scroll-behavior: smooth; }
    body { overflow-x: hidden; }

    .fu-wrap {
        --fu-primary: #0F5132;
        --fu-primary-dark: #0a3d25;
        --fu-primary-light: #1a7a4a;
        --fu-gold: #D4AF37;
        --fu-text: #0f172a;
        --fu-text-light: #64748b;
        --fu-success: #16a34a;
        --fu-danger: #dc2626;
        --fu-warning: #ca8a04;
        --fu-info: #2563eb;
        --fu-purple: #7c3aed;
        --fu-border: #e2e8f0;
    }

    /* ---- Page Header ---- */
    .fu-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
        margin: 4px 0 22px;
    }
    .fu-header-info h2 {
        color: var(--fu-primary);
        font-size: 22px;
        margin: 0 0 4px;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .fu-header-info h2 i { color: var(--fu-gold); }
    .fu-header-info p {
        font-size: 13px;
        color: #94a3b8;
        margin: 0;
    }
    .fu-header-actions { display: flex; gap: 10px; flex-wrap: wrap; }

    .fu-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 11px 20px;
        border-radius: 12px;
        font-size: 13.5px;
        font-weight: 700;
        border: none;
        cursor: pointer;
        text-decoration: none;
        transition: all 0.2s;
        font-family: 'Cairo', sans-serif;
        white-space: nowrap;
    }
    .fu-btn-primary {
        background: linear-gradient(135deg, var(--fu-primary), var(--fu-primary-light));
        color: #fff;
        box-shadow: 0 4px 14px rgba(15, 81, 50, 0.3);
    }
    .fu-btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 22px rgba(15, 81, 50, 0.4);
    }
    .fu-btn-primary i { color: var(--fu-gold); }

    /* ---- Stats ---- */
    .fu-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 14px;
        margin-bottom: 22px;
    }
    .fu-stat {
        background: #fff;
        border-radius: 14px;
        padding: 18px;
        box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
        border-bottom: 4px solid #e5e7eb;
        display: flex;
        align-items: center;
        gap: 14px;
        transition: transform 0.2s;
        cursor: pointer;
        text-decoration: none;
    }
    .fu-stat:hover { transform: translateY(-3px); box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1); }
    .fu-stat-icon {
        width: 46px;
        height: 46px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 19px;
        flex-shrink: 0;
    }
    .fu-stat-info h3 {
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
        margin: 0 0 2px;
        line-height: 1;
    }
    .fu-stat-info p {
        font-size: 12px;
        color: #64748b;
        margin: 0;
        font-weight: 600;
    }
    .fu-stat.total { border-bottom-color: var(--fu-primary); }
    .fu-stat.total .fu-stat-icon { background: #d1fae5; color: var(--fu-primary); }
    .fu-stat.pending { border-bottom-color: #ea580c; }
    .fu-stat.pending .fu-stat-icon { background: #ffedd5; color: #ea580c; }
    .fu-stat.pending h3 { color: #ea580c; }
    .fu-stat.called { border-bottom-color: #0369a1; }
    .fu-stat.called .fu-stat-icon { background: #e0f2fe; color: #0369a1; }
    .fu-stat.called h3 { color: #0369a1; }
    .fu-stat.reason { border-bottom-color: #7c3aed; }
    .fu-stat.reason .fu-stat-icon { background: #ede9fe; color: #7c3aed; }
    .fu-stat.reason h3 { color: #7c3aed; }
    .fu-stat.resolved { border-bottom-color: #16a34a; }
    .fu-stat.resolved .fu-stat-icon { background: #d1fae5; color: #16a34a; }
    .fu-stat.resolved h3 { color: #16a34a; }

    /* ---- Filter Card ---- */
    .fu-filter-card {
        background: #fff;
        border-radius: 16px;
        padding: 20px;
        box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
        margin-bottom: 20px;
    }
    .fu-filter-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 18px;
        padding-bottom: 14px;
        border-bottom: 1.5px dashed #e2e8f0;
    }
    .fu-filter-card-header h3 {
        margin: 0;
        font-size: 14.5px;
        color: var(--fu-primary);
        display: flex;
        align-items: center;
        gap: 8px;
        font-weight: 800;
    }
    .fu-filter-card-header h3 i { color: var(--fu-gold); }
    .fu-filter-badge-count {
        background: #0F5132;
        color: #fff;
        padding: 3px 12px;
        border-radius: 20px;
        font-size: 11.5px;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .fu-filter-badge-count i { color: var(--fu-gold); font-size: 10px; }
    .fu-filter-clear {
        background: #fee2e2;
        color: #dc2626;
        border: none;
        padding: 7px 14px;
        border-radius: 10px;
        font-family: 'Cairo', sans-serif;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: all 0.2s;
    }
    .fu-filter-clear:hover {
        background: #dc2626;
        color: #fff;
        transform: translateY(-1px);
    }

    /* Filter Sections */
    .fu-filter-section {
        margin-bottom: 18px;
    }
    .fu-filter-section:last-child { margin-bottom: 0; }
    .fu-filter-section-label {
        font-size: 12px;
        font-weight: 700;
        color: var(--fu-primary);
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 8px;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }
    .fu-filter-section-label i {
        color: var(--fu-gold);
        font-size: 13px;
        background: #fef3c7;
        padding: 4px 7px;
        border-radius: 6px;
    }

    /* ============ STATUS PILLS (Casri) ============ */
    .fu-pills-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: 10px;
    }
    .fu-pill {
        background: #fff;
        border: 1.5px solid var(--fu-border);
        padding: 12px 14px;
        border-radius: 12px;
        font-size: 12.5px;
        font-weight: 700;
        color: var(--fu-text-light);
        cursor: pointer;
        text-decoration: none;
        transition: all 0.25s;
        font-family: 'Cairo', sans-serif;
        display: flex;
        align-items: center;
        gap: 10px;
        position: relative;
        overflow: hidden;
    }
    .fu-pill-icon {
        width: 34px;
        height: 34px;
        border-radius: 9px;
        background: #f1f5f9;
        color: #64748b;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 14px;
        flex-shrink: 0;
        transition: all 0.25s;
    }
    .fu-pill-content {
        display: flex;
        flex-direction: column;
        flex: 1;
        min-width: 0;
    }
    .fu-pill-label {
        font-size: 12px;
        color: var(--fu-text-light);
        font-weight: 700;
        line-height: 1.2;
        transition: color 0.25s;
    }
    .fu-pill-count {
        font-size: 18px;
        font-weight: 800;
        color: var(--fu-primary);
        line-height: 1;
        margin-top: 2px;
        transition: color 0.25s;
    }
    .fu-pill:hover {
        border-color: var(--fu-primary);
        background: #f0fdf4;
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(15, 81, 50, 0.1);
    }
    .fu-pill:hover .fu-pill-icon {
        background: var(--fu-primary);
        color: #fff;
    }
    .fu-pill.active {
        background: linear-gradient(135deg, var(--fu-primary), var(--fu-primary-light));
        border-color: var(--fu-primary);
        color: #fff;
        box-shadow: 0 8px 20px rgba(15, 81, 50, 0.3);
        transform: translateY(-2px);
    }
    .fu-pill.active .fu-pill-icon {
        background: rgba(212, 175, 55, 0.25);
        color: var(--fu-gold);
    }
    .fu-pill.active .fu-pill-label { color: rgba(255, 255, 255, 0.9); }
    .fu-pill.active .fu-pill-count { color: #fff; }
    .fu-pill.active::after {
        content: '';
        position: absolute;
        top: 8px;
        left: 8px;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: var(--fu-gold);
        box-shadow: 0 0 10px rgba(212, 175, 55, 0.8);
        animation: pulse 2s infinite;
    }
    @keyframes pulse {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.7; transform: scale(1.2); }
    }

    /* ============ SESSION BUTTONS (Casri) ============ */
    .fu-sessions-row {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 10px;
    }
    .fu-session-btn {
        padding: 14px 10px;
        border: 1.5px solid var(--fu-border);
        border-radius: 12px;
        background: #fff;
        color: var(--fu-text-light);
        font-family: 'Cairo', sans-serif;
        font-size: 12.5px;
        font-weight: 700;
        cursor: pointer;
        text-decoration: none;
        text-align: center;
        transition: all 0.25s;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 8px;
        position: relative;
        overflow: hidden;
    }
    .fu-session-btn .fu-session-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #f1f5f9;
        color: #94a3b8;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        transition: all 0.25s;
    }
    .fu-session-btn .fu-session-label {
        font-size: 12px;
        font-weight: 700;
        transition: color 0.25s;
    }
    .fu-session-btn:hover {
        border-color: var(--fu-primary);
        background: #f0fdf4;
        transform: translateY(-3px);
        box-shadow: 0 8px 18px rgba(15, 81, 50, 0.12);
    }
    .fu-session-btn:hover .fu-session-icon {
        background: var(--fu-primary);
        color: #fff;
        transform: scale(1.08);
    }
    .fu-session-btn:hover .fu-session-label { color: var(--fu-primary); }
    .fu-session-btn.active {
        background: linear-gradient(135deg, var(--fu-primary), var(--fu-primary-light));
        border-color: var(--fu-primary);
        color: #fff;
        box-shadow: 0 10px 24px rgba(15, 81, 50, 0.35);
        transform: translateY(-3px);
    }
    .fu-session-btn.active .fu-session-icon {
        background: rgba(212, 175, 55, 0.25);
        color: var(--fu-gold);
        transform: scale(1.1);
    }
    .fu-session-btn.active .fu-session-label { color: #fff; }
    .fu-session-btn.active::after {
        content: '';
        position: absolute;
        top: 8px;
        left: 8px;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: var(--fu-gold);
        box-shadow: 0 0 10px rgba(212, 175, 55, 0.8);
        animation: pulse 2s infinite;
    }

    /* Date Range + Search Row */
    .fu-fields-row {
        display: grid;
        grid-template-columns: 1fr 1fr 1.5fr auto;
        gap: 12px;
        align-items: end;
    }
    .fu-field {
        display: flex;
        flex-direction: column;
    }
    .fu-field label {
        font-size: 11.5px;
        font-weight: 700;
        color: var(--fu-primary);
        margin-bottom: 6px;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .fu-field label i { color: var(--fu-gold); font-size: 11px; }
    .fu-field input {
        width: 100%;
        padding: 11px 14px;
        border: 1.5px solid var(--fu-border);
        border-radius: 10px;
        font-family: 'Cairo', sans-serif;
        font-size: 13px;
        background: #f8fafc;
        color: var(--fu-text);
        transition: all 0.2s;
    }
    .fu-field input:focus {
        outline: none;
        border-color: var(--fu-primary);
        background: #fff;
        box-shadow: 0 0 0 3px rgba(15, 81, 50, 0.1);
    }
    .fu-field input.has-value {
        background: #ecfdf5;
        border-color: #16a34a;
        color: #065f46;
        font-weight: 700;
    }
    .fu-apply-btn {
        padding: 11px 24px;
        border-radius: 10px;
        border: none;
        font-family: 'Cairo', sans-serif;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s;
        background: linear-gradient(135deg, var(--fu-primary), var(--fu-primary-light));
        color: #fff;
        box-shadow: 0 4px 14px rgba(15, 81, 50, 0.25);
        white-space: nowrap;
        height: 44px;
    }
    .fu-apply-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 22px rgba(15, 81, 50, 0.35);
    }
    .fu-apply-btn i { color: var(--fu-gold); }

    /* Active Filter Chips */
    .fu-active-chips {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-top: 18px;
        padding-top: 16px;
        border-top: 1.5px dashed #e2e8f0;
    }
    .fu-chip {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 11.5px;
        font-weight: 700;
        background: #ecfdf5;
        color: #065f46;
        border: 1px solid #86efac;
    }
    .fu-chip i { font-size: 10px; color: #16a34a; }
    .fu-chip .close {
        color: #dc2626;
        text-decoration: none;
        font-size: 15px;
        line-height: 1;
        cursor: pointer;
        font-weight: 900;
        margin-right: 4px;
        transition: all 0.2s;
    }
    .fu-chip .close:hover { color: #991b1b; transform: scale(1.2); }

    /* ---- Table Card ---- */
    .fu-table-card {
        background: #fff;
        border-radius: 16px;
        box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
        overflow: hidden;
        margin-bottom: 24px;
    }
    .fu-table-header {
        background: linear-gradient(135deg, var(--fu-primary), var(--fu-primary-light));
        padding: 16px 22px;
        color: #fff;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }
    .fu-table-header h3 {
        margin: 0;
        font-size: 15px;
        display: flex;
        align-items: center;
        gap: 10px;
        color: #fff;
    }
    .fu-table-header h3 i { color: var(--fu-gold); }
    .fu-table-header .fu-count-badge {
        background: rgba(255, 255, 255, 0.18);
        padding: 5px 14px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
    }

    .fu-table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .fu-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
        min-width: 800px;
    }
    .fu-table thead th {
        background: #f8fafc;
        color: var(--fu-text-light);
        padding: 13px 14px;
        text-align: right;
        font-weight: 700;
        font-size: 12px;
        white-space: nowrap;
        border-bottom: 2px solid #eef2f6;
    }
    .fu-table tbody tr {
        border-bottom: 1px solid #f1f5f9;
        transition: background 0.15s;
    }
    .fu-table tbody tr:hover { background: #f8fafc; }
    .fu-table tbody tr:last-child { border-bottom: none; }
    .fu-table tbody td {
        padding: 13px 14px;
        vertical-align: middle;
        color: var(--fu-text);
    }

    /* Student cell */
    .fu-student-cell { display: flex; align-items: center; gap: 10px; }
    .fu-avatar {
        width: 36px; height: 36px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--fu-primary), var(--fu-primary-light));
        color: #fff;
        font-weight: 800;
        font-size: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .fu-student-info strong {
        display: block;
        font-size: 13.5px;
        color: #0f172a;
        font-weight: 700;
    }
    .fu-student-info small {
        font-size: 11px;
        color: #94a3b8;
        font-weight: 500;
    }

    /* Status badge */
    .fu-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 12px;
        border-radius: 20px;
        font-size: 11.5px;
        font-weight: 800;
        white-space: nowrap;
    }
    .fu-badge i { font-size: 10px; }
    .fu-badge-pending  { background: #ffedd5; color: #ea580c; }
    .fu-badge-called   { background: #e0f2fe; color: #0369a1; }
    .fu-badge-reason   { background: #ede9fe; color: #6d28d9; }
    .fu-badge-resolved { background: #d1fae5; color: #0f5132; }

    /* Session badge */
    .fu-session-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
        background: #f1f5f9;
        color: #475569;
    }
    .fu-session-badge i { color: #0F5132; font-size: 10px; }

    /* Actions */
    .fu-actions {
        display: flex;
        gap: 6px;
        justify-content: center;
        flex-wrap: wrap;
    }
    .fu-action-btn {
        width: 36px; height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        font-size: 13px;
        border: none;
        cursor: pointer;
        transition: all 0.2s;
    }
    .fu-action-btn.edit { background: #dbeafe; color: #1d4ed8; }
    .fu-action-btn.edit:hover { background: #1d4ed8; color: #fff; transform: scale(1.08); }
    .fu-action-btn.notify { background: #fef3c7; color: #b45309; }
    .fu-action-btn.notify:hover { background: #b45309; color: #fff; transform: scale(1.08); }

    /* ---- Empty State ---- */
    .fu-empty {
        text-align: center;
        padding: 60px 20px;
        color: #94a3b8;
    }
    .fu-empty i {
        font-size: 52px;
        margin-bottom: 16px;
        display: block;
        color: #cbd5e1;
    }
    .fu-empty h3 {
        font-size: 16px;
        color: #64748b;
        margin-bottom: 6px;
    }
    .fu-empty p { font-size: 13px; margin: 0; }
    .fu-empty a { color: #0F5132; font-weight: 700; }

    /* ---- Alert ---- */
    .fu-alert {
        padding: 14px 20px;
        border-radius: 12px;
        font-size: 13.5px;
        margin-bottom: 18px;
        display: flex;
        align-items: center;
        gap: 10px;
        background: #fee2e2;
        color: #991b1b;
        border-right: 4px solid var(--fu-danger);
    }
    .fu-alert i { font-size: 18px; }

    /* ============ RESPONSIVE ============ */
    @media (max-width: 992px) {
        .fu-stats { grid-template-columns: repeat(3, 1fr); }
        .fu-fields-row { grid-template-columns: 1fr 1fr; }
        .fu-apply-btn { grid-column: 1 / -1; }
    }
    @media (max-width: 768px) {
        .fu-header { flex-direction: column; align-items: stretch; }
        .fu-header-actions { justify-content: stretch; }
        .fu-header-actions .fu-btn { flex: 1; justify-content: center; }
        .fu-header-info h2 { font-size: 18px; }

        .fu-stats { grid-template-columns: repeat(2, 1fr); gap: 10px; }
        .fu-stat { padding: 14px 12px; }
        .fu-stat-icon { width: 40px; height: 40px; font-size: 16px; }
        .fu-stat-info h3 { font-size: 18px; }
        .fu-stat-info p { font-size: 10.5px; }

        .fu-filter-card { padding: 16px; }

        .fu-pills-row { grid-template-columns: repeat(2, 1fr); gap: 8px; }
        .fu-pill { padding: 10px 10px; gap: 8px; }
        .fu-pill-icon { width: 30px; height: 30px; font-size: 12px; }
        .fu-pill-label { font-size: 11px; }
        .fu-pill-count { font-size: 16px; }

        .fu-sessions-row { grid-template-columns: repeat(2, 1fr); gap: 8px; }
        .fu-session-btn { padding: 12px 8px; }
        .fu-session-btn .fu-session-icon { width: 36px; height: 36px; font-size: 16px; }
        .fu-session-btn .fu-session-label { font-size: 11.5px; }

        .fu-fields-row { grid-template-columns: 1fr; gap: 10px; }

        /* Table → cards */
        .fu-table { min-width: 0; }
        .fu-table thead { display: none; }
        .fu-table tbody tr {
            display: block;
            margin-bottom: 12px;
            border: 1px solid var(--fu-border);
            border-radius: 12px;
            padding: 14px;
            background: #fff;
        }
        .fu-table tbody tr:hover { background: #fff; }
        .fu-table tbody td {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 6px 0;
            border-bottom: 1px dashed #f1f5f9;
        }
        .fu-table tbody td:last-child { border-bottom: none; }
        .fu-table tbody td::before {
            content: attr(data-label);
            font-weight: 700;
            color: #64748b;
            font-size: 11.5px;
            margin-left: 8px;
            flex-shrink: 0;
        }
        .fu-student-cell { min-width: 0; }
        .fu-actions { justify-content: flex-end; width: 100%; }
    }
    @media (max-width: 480px) {
        .fu-stats { grid-template-columns: 1fr 1fr; }
        .fu-pills-row { grid-template-columns: 1fr; }
        .fu-sessions-row { grid-template-columns: repeat(2, 1fr); }
    }
    </style>
</head>

<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content fu-wrap">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>مركز متابعة الغياب</h2>
        <div class="header-right">
            <div class="profile" id="profileBtn">
                <i class="fas fa-user"></i>
                <span><?= isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : 'المستخدم' ?></span>
            </div>
        </div>
    </header>

    <!-- ========== HEADER ========== -->
    <div class="fu-header">
        <div class="fu-header-info">
            <h2><i class="fas fa-headset"></i> مركز متابعة الغياب</h2>
            <p>متابعة الطلاب الغائبين والتواصل مع أولياء الأمور</p>
        </div>
        <div class="fu-header-actions">
            <?php if (!empty($bulkRecipients)): ?>
            <button type="button" class="fu-btn fu-btn-primary" onclick='openNotifyModal({
                    parentIds: <?= json_encode(array_keys($bulkRecipients)) ?>,
                    recipientNames: <?= json_encode(array_values($bulkRecipients), JSON_UNESCAPED_UNICODE) ?>,
                    title: "إرسال لكل الغائبين المعروضين (<?= count($bulkRecipients) ?>)",
                    logType: "attendance_followup_bulk",
                    templateType: "attendance",
                    defaultMessage: "عزيزي {parent_name}، نتابع معكم غياب ابنكم/ابنتكم ونرجو التواصل مع إدارة المعهد لمعرفة التفاصيل."
                })'>
                <i class="fas fa-bell"></i> إرسال جماعي (<?= count($bulkRecipients) ?>)
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- ========== ALERTS ========== -->
    <?php if (!empty($error_message)): ?>
        <div class="fu-alert">
            <i class="fas fa-triangle-exclamation"></i>
            <?= htmlspecialchars($error_message) ?>
        </div>
    <?php endif; ?>

    <!-- ========== STATS ========== -->
    <div class="fu-stats">
        <a href="followup.php" class="fu-stat total">
            <div class="fu-stat-icon"><i class="fas fa-list"></i></div>
            <div class="fu-stat-info">
                <h3><?= $total_followups ?></h3>
                <p>إجمالي الحالات</p>
            </div>
        </a>
        <a href="followup.php?status=pending" class="fu-stat pending">
            <div class="fu-stat-icon"><i class="fas fa-hourglass-half"></i></div>
            <div class="fu-stat-info">
                <h3><?= $status_counts['pending'] ?? 0 ?></h3>
                <p>قيد الانتظار</p>
            </div>
        </a>
        <a href="followup.php?status=called_parent" class="fu-stat called">
            <div class="fu-stat-icon"><i class="fas fa-phone"></i></div>
            <div class="fu-stat-info">
                <h3><?= $status_counts['called_parent'] ?? 0 ?></h3>
                <p>تم الاتصال</p>
            </div>
        </a>
        <a href="followup.php?status=reason_received" class="fu-stat reason">
            <div class="fu-stat-icon"><i class="fas fa-clipboard-check"></i></div>
            <div class="fu-stat-info">
                <h3><?= $status_counts['reason_received'] ?? 0 ?></h3>
                <p>تم استلام السبب</p>
            </div>
        </a>
        <a href="followup.php?status=resolved" class="fu-stat resolved">
            <div class="fu-stat-icon"><i class="fas fa-circle-check"></i></div>
            <div class="fu-stat-info">
                <h3><?= $status_counts['resolved'] ?? 0 ?></h3>
                <p>تم الحل</p>
            </div>
        </a>
    </div>

    <!-- ========== FILTER CARD ========== -->
    <div class="fu-filter-card">
        <div class="fu-filter-card-header">
            <h3>
                <i class="fas fa-filter"></i> فلاتر البحث
                <?php if ($activeFilters > 0): ?>
                    <span class="fu-filter-badge-count">
                        <i class="fas fa-check"></i> <?= $activeFilters ?> نشط
                    </span>
                <?php endif; ?>
            </h3>
            <?php if ($activeFilters > 0): ?>
                <a href="followup.php" class="fu-filter-clear">
                    <i class="fas fa-times"></i> مسح الكل
                </a>
            <?php endif; ?>
        </div>

        <!-- Section: Status -->
        <div class="fu-filter-section">
            <div class="fu-filter-section-label">
                <i class="fas fa-tags"></i> الحالة
            </div>
            <div class="fu-pills-row">
                <a href="?<?= buildQuery(['status' => '']) ?>" class="fu-pill <?= $status_filter === '' ? 'active' : '' ?>">
                    <div class="fu-pill-icon"><i class="fas fa-list"></i></div>
                    <div class="fu-pill-content">
                        <span class="fu-pill-label">الكل</span>
                        <span class="fu-pill-count"><?= $total_followups ?></span>
                    </div>
                </a>
                <?php foreach ($followup_statuses as $key => $meta): ?>
                    <a href="?<?= buildQuery(['status' => $key]) ?>" class="fu-pill <?= $status_filter === $key ? 'active' : '' ?>">
                        <div class="fu-pill-icon"><i class="fas <?= $status_icons[$key] ?? 'fa-circle' ?>"></i></div>
                        <div class="fu-pill-content">
                            <span class="fu-pill-label"><?= $meta['label'] ?></span>
                            <span class="fu-pill-count"><?= $status_counts[$key] ?? 0 ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Section: Session -->
        <div class="fu-filter-section">
            <div class="fu-filter-section-label">
                <i class="fas fa-clock"></i> الجلسة / الفترة
            </div>
            <div class="fu-sessions-row">
                <a href="?<?= buildQuery(['session' => '']) ?>" class="fu-session-btn <?= $session_filter === '' ? 'active' : '' ?>">
                    <div class="fu-session-icon"><i class="fas fa-list"></i></div>
                    <span class="fu-session-label">الكل</span>
                </a>
                <?php foreach ($session_labels as $key => $meta): ?>
                    <a href="?<?= buildQuery(['session' => $key]) ?>" class="fu-session-btn <?= $session_filter === $key ? 'active' : '' ?>">
                        <div class="fu-session-icon"><i class="fas <?= $session_icons[$key] ?? 'fa-clock' ?>"></i></div>
                        <span class="fu-session-label"><?= $meta['label'] ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Section: Date + Search -->
        <div class="fu-filter-section">
            <div class="fu-filter-section-label">
                <i class="fas fa-calendar-alt"></i> التاريخ والبحث
            </div>
            <form method="get" id="filterForm">
                <?php if ($status_filter !== ''): ?>
                    <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
                <?php endif; ?>
                <?php if ($session_filter !== ''): ?>
                    <input type="hidden" name="session" value="<?= htmlspecialchars($session_filter) ?>">
                <?php endif; ?>

                <div class="fu-fields-row">
                    <div class="fu-field">
                        <label><i class="fas fa-calendar-alt"></i> من تاريخ</label>
                        <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>"
                               class="<?= $date_from !== '' ? 'has-value' : '' ?>">
                    </div>

                    <div class="fu-field">
                        <label><i class="fas fa-calendar-check"></i> إلى تاريخ</label>
                        <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>"
                               class="<?= $date_to !== '' ? 'has-value' : '' ?>">
                    </div>

                    <div class="fu-field">
                        <label><i class="fas fa-search"></i> بحث</label>
                        <input type="text" name="q" placeholder="ابحث بالطالب، الفصل، ولي الأمر..."
                               value="<?= htmlspecialchars($search) ?>"
                               class="<?= $search !== '' ? 'has-value' : '' ?>">
                    </div>

                    <div class="fu-field">
                        <label style="opacity:0;">&nbsp;</label>
                        <button type="submit" class="fu-apply-btn">
                            <i class="fas fa-check"></i> تطبيق
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Active Filter Chips -->
        <?php if ($activeFilters > 0): ?>
        <div class="fu-active-chips">
            <?php if ($status_filter !== ''): ?>
                <span class="fu-chip">
                    <i class="fas fa-tag"></i>
                    <?= $followup_statuses[$status_filter]['label'] ?? $status_filter ?>
                    <a href="?<?= buildQuery(['status' => '']) ?>" class="close">×</a>
                </span>
            <?php endif; ?>
            <?php if ($session_filter !== ''): ?>
                <span class="fu-chip">
                    <i class="fas <?= $session_icons[$session_filter] ?? 'fa-clock' ?>"></i>
                    <?= $session_labels[$session_filter]['label'] ?? $session_filter ?>
                    <a href="?<?= buildQuery(['session' => '']) ?>" class="close">×</a>
                </span>
            <?php endif; ?>
            <?php if ($date_from !== ''): ?>
                <span class="fu-chip">
                    <i class="fas fa-calendar-alt"></i>
                    من: <?= htmlspecialchars($date_from) ?>
                    <a href="?<?= buildQuery(['date_from' => '']) ?>" class="close">×</a>
                </span>
            <?php endif; ?>
            <?php if ($date_to !== ''): ?>
                <span class="fu-chip">
                    <i class="fas fa-calendar-check"></i>
                    إلى: <?= htmlspecialchars($date_to) ?>
                    <a href="?<?= buildQuery(['date_to' => '']) ?>" class="close">×</a>
                </span>
            <?php endif; ?>
            <?php if ($search !== ''): ?>
                <span class="fu-chip">
                    <i class="fas fa-search"></i>
                    "<?= htmlspecialchars($search) ?>"
                    <a href="?<?= buildQuery(['q' => '']) ?>" class="close">×</a>
                </span>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- ========== TABLE ========== -->
    <div class="fu-table-card">
        <div class="fu-table-header">
            <h3><i class="fas fa-list-ul"></i> قائمة حالات المتابعة</h3>
            <span class="fu-count-badge"><?= count($followups) ?> حالة</span>
        </div>

        <?php if (empty($followups)): ?>
            <div class="fu-empty">
                <i class="fas fa-circle-check"></i>
                <h3>لا توجد حالات متابعة</h3>
                <p>
                    <?php if ($activeFilters > 0): ?>
                        لا توجد نتائج مطابقة للفلاتر المحددة — <a href="followup.php">مسح الفلاتر</a>
                    <?php else: ?>
                        لا توجد حالات متابعة غياب حالياً
                    <?php endif; ?>
                </p>
            </div>
        <?php else: ?>
            <div class="fu-table-wrap">
                <table class="fu-table">
                    <thead>
                        <tr>
                            <th>الطالب</th>
                            <th>الفصل</th>
                            <th>تاريخ الغياب</th>
                            <th>الجلسة</th>
                            <th>السبب</th>
                            <th>العودة المتوقعة</th>
                            <th>الحالة</th>
                            <th>آخر تحديث</th>
                            <th style="text-align:center;">الإجراء</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($followups as $f):
                            $meta = $followup_statuses[$f['status']] ?? $followup_statuses['pending'];
                            $initial = mb_substr($f['student_name'] ?? '؟', 0, 1);
                            $sessionLabel = $session_labels[$f['session']]['label'] ?? $f['session'];
                            $sessionIcon = $session_icons[$f['session']] ?? 'fa-clock';
                        ?>
                            <tr>
                                <td data-label="الطالب">
                                    <div class="fu-student-cell">
                                        <div class="fu-avatar"><?= htmlspecialchars($initial) ?></div>
                                        <div class="fu-student-info">
                                            <strong><?= htmlspecialchars($f['student_name']) ?></strong>
                                            <?php if (!empty($f['parent_name'])): ?>
                                                <small><?= htmlspecialchars($f['parent_name']) ?></small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="الفصل">
                                    <i class="fas fa-school" style="color:#94a3b8; margin-left:6px;"></i>
                                    <?= htmlspecialchars($f['class_name']) ?>
                                </td>
                                <td data-label="تاريخ الغياب">
                                    <i class="fas fa-calendar-alt" style="color:#94a3b8; margin-left:6px;"></i>
                                    <?= htmlspecialchars($f['attendance_date']) ?>
                                </td>
                                <td data-label="الجلسة">
                                    <span class="fu-session-badge">
                                        <i class="fas <?= $sessionIcon ?>"></i>
                                        <?= htmlspecialchars($sessionLabel) ?>
                                    </span>
                                </td>
                                <td data-label="السبب">
                                    <?= htmlspecialchars($f['reason'] ?: '—') ?>
                                </td>
                                <td data-label="العودة المتوقعة">
                                    <?= htmlspecialchars($f['expected_return'] ?: '—') ?>
                                </td>
                                <td data-label="الحالة">
                                    <span class="fu-badge <?= $meta['badge'] ?>">
                                        <i class="fas fa-circle"></i>
                                        <?= $meta['label'] ?>
                                    </span>
                                </td>
                                <td data-label="آخر تحديث">
                                    <?= htmlspecialchars(date('Y-m-d H:i', strtotime($f['updated_at']))) ?>
                                </td>
                                <td data-label="الإجراء">
                                    <div class="fu-actions">
                                        <a href="edit_followup.php?id=<?= $f['id'] ?>" class="fu-action-btn edit" title="تحديث المتابعة">
                                            <i class="fas fa-pen-to-square"></i>
                                        </a>
                                        <?php if (!empty($f['parent_id'])): ?>
                                        <button type="button" class="fu-action-btn notify" title="إرسال رسالة لولي الأمر"
                                            onclick='openNotifyModal({
                                                parentIds: [<?= (int)$f["parent_id"] ?>],
                                                recipientNames: [<?= json_encode($f["parent_name"] ?: $f["student_name"], JSON_UNESCAPED_UNICODE) ?>],
                                                title: "إرسال رسالة — <?= htmlspecialchars(addslashes($f["student_name"])) ?>",
                                                logType: "attendance_followup",
                                                templateType: "attendance",
                                                defaultMessage: <?= json_encode(
                                                    "عزيزي {parent_name}، بخصوص غياب ابنكم/ابنتكم " . $f['student_name'] . " بتاريخ " . $f['attendance_date'] . "، نرجو التواصل مع إدارة المعهد."
                                                , JSON_UNESCAPED_UNICODE) ?>
                                            })'>
                                            <i class="fas fa-bell"></i>
                                        </button>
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

<?php $notify_comm_path = 'communication.php'; include('../includes/notify_modal.php'); ?>

<script src="../assets/js/dashboard.js"></script>
<script src="../assets/js/notify-widget.js"></script>

<script>
/* ========== FILTER FORM AUTO-SUBMIT ON ENTER ========== */
document.getElementById('filterForm')?.addEventListener('keypress', function(e) {
    if (e.key === 'Enter' && e.target.tagName !== 'BUTTON') {
        e.preventDefault();
        this.submit();
    }
});

/* ========== REMEMBER SCROLL POSITION ========== */
(function() {
    const KEY = 'followup_scroll_y';
    const y = sessionStorage.getItem(KEY);
    if (y) {
        window.scrollTo(0, parseInt(y));
        sessionStorage.removeItem(KEY);
    }
    document.getElementById('filterForm')?.addEventListener('submit', () => {
        sessionStorage.setItem(KEY, window.scrollY);
    });
})();
</script>
</body>
</html>