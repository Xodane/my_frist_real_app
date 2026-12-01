<?php
require_once('../db.php');
require_once('../includes/auth.php');      // session + login check + role (admin-only, folder-based) + security headers + CSRF helpers

require_once __DIR__ . '/../includes/csrf.php';
require_once('../includes/exam_functions.php');

$message = '';
$error = '';

/* ========== POST: SAVE TEMPLATE ========== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_template') {
    $id = !empty($_POST['template_id']) ? (int)$_POST['template_id'] : null;
    $name = trim($_POST['name'] ?? '');
    $hasHusnulAdaa = isset($_POST['has_husnul_adaa']);
    $husnulMax = (float)($_POST['husnul_adaa_max_score'] ?? 5.00);
    $itemNames = $_POST['item_name'] ?? [];
    $itemDeductions = $_POST['item_deduction'] ?? [];

    $items = [];
    foreach ($itemNames as $i => $itemName) {
        if (trim($itemName) === '') continue;
        $items[] = ['name' => $itemName, 'deduction_per_mistake' => $itemDeductions[$i] ?? 1];
    }

    if ($name === '') {
        $_SESSION['exam_error'] = "اسم القالب مطلوب.";
    } elseif (count($items) === 0) {
        $_SESSION['exam_error'] = "أضف عنصر تقييم واحد على الأقل.";
    } else {
        $result = examSaveTemplate($conn, $id, $name, $hasHusnulAdaa, $husnulMax, $items);
        if ($result) {
            $_SESSION['exam_msg'] = $id ? "تم تحديث القالب بنجاح." : "تم إنشاء القالب بنجاح.";
        } else {
            $_SESSION['exam_error'] = "تعذر حفظ القالب.";
        }
    }
    header("Location: exam_templates.php");
    exit;
}

/* ========== GET: ACTIONS ========== */
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    if ($_GET['action'] === 'activate') {
        examSetTemplateStatus($conn, $id, 'active');
        $_SESSION['exam_msg'] = "تم تفعيل القالب.";
    } elseif ($_GET['action'] === 'deactivate') {
        examSetTemplateStatus($conn, $id, 'inactive');
        $_SESSION['exam_msg'] = "تم إيقاف القالب.";
    } elseif ($_GET['action'] === 'delete') {
        $res = examDeleteTemplate($conn, $id);
        if ($res === true) {
            $_SESSION['exam_msg'] = "تم حذف القالب.";
        } else {
            $_SESSION['exam_error'] = is_string($res) ? $res : "تعذر حذف القالب.";
        }
    }
    header("Location: exam_templates.php");
    exit;
}

if (isset($_SESSION['exam_msg'])) { $message = $_SESSION['exam_msg']; unset($_SESSION['exam_msg']); }
if (isset($_SESSION['exam_error'])) { $error = $_SESSION['exam_error']; unset($_SESSION['exam_error']); }

$templates = examGetTemplates($conn);

/* ========== STATS ========== */
$total_templates = count($templates);
$active_count = count(array_filter($templates, fn($t) => ($t['status'] ?? '') === 'active'));
$inactive_count = count(array_filter($templates, fn($t) => ($t['status'] ?? '') === 'inactive'));
$total_usage = array_sum(array_map(fn($t) => (int)($t['used_count'] ?? 0), $templates));
$husnul_count = count(array_filter($templates, fn($t) => !empty($t['has_husnul_adaa'])));

/* ========== FILTERS ========== */
$status_filter = $_GET['status'] ?? 'all';
$search = trim($_GET['search'] ?? '');

$filtered = $templates;
if ($status_filter !== 'all') {
    $filtered = array_values(array_filter($filtered, fn($t) => ($t['status'] ?? '') === $status_filter));
}
if ($search !== '') {
    $needle = mb_strtolower($search);
    $filtered = array_values(array_filter($filtered, function($t) use ($needle) {
        return mb_strpos(mb_strtolower($t['name'] ?? ''), $needle) !== false;
    }));
}

/* ========== EDIT MODE ========== */
$editTemplate = null;
$editItems = [];
if (isset($_GET['edit'])) {
    $editTemplate = examGetTemplate($conn, (int)$_GET['edit']);
    if ($editTemplate) $editItems = examGetTemplateItems($conn, $editTemplate['id']);
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>قوالب الامتحانات - معهد الخليل</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
/* ============ EXAM TEMPLATES — Advanced UI ============ */
* { font-family: 'Cairo', sans-serif; }
html { scroll-behavior: smooth; }

/* ---- Page Header ---- */
.et-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin: 4px 0 22px;
}
.et-header-info h2 {
    color: var(--primary, #0F5132);
    font-size: 22px;
    margin: 0 0 4px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.et-header-info h2 i { color: var(--secondary, #D4AF37); }
.et-header-info p {
    font-size: 13px;
    color: #94a3b8;
    margin: 0;
}
.et-header-actions { display: flex; gap: 10px; flex-wrap: wrap; }

.et-btn {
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
.et-btn-primary {
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    color: #fff;
    box-shadow: 0 4px 14px rgba(15, 81, 50, 0.3);
}
.et-btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(15, 81, 50, 0.4);
}
.et-btn-primary i { color: #D4AF37; }
.et-btn-ghost {
    background: #fff;
    color: #475569;
    border: 1.5px solid #e2e8f0;
}
.et-btn-ghost:hover {
    border-color: #0F5132;
    color: #0F5132;
    background: #f8fafc;
}

/* ---- Alerts ---- */
.et-alert {
    padding: 14px 20px;
    border-radius: 12px;
    font-size: 14px;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 10px;
    animation: etFadeIn 0.3s ease;
}
.et-alert-success {
    background: #d1fae5;
    color: #065f46;
    border-right: 4px solid #16a34a;
}
.et-alert-danger {
    background: #fee2e2;
    color: #991b1b;
    border-right: 4px solid #dc2626;
}
@keyframes etFadeIn {
    from { opacity: 0; transform: translateY(-8px); }
    to { opacity: 1; transform: translateY(0); }
}

/* ---- Stats Cards ---- */
.et-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}
.et-stat {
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
.et-stat:hover { transform: translateY(-3px); box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1); }
.et-stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
}
.et-stat-info h3 {
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 2px;
    line-height: 1;
}
.et-stat-info p {
    font-size: 12.5px;
    color: #64748b;
    margin: 0;
    font-weight: 600;
}

.et-stat.total { border-bottom-color: #0F5132; }
.et-stat.total .et-stat-icon { background: #d1fae5; color: #0F5132; }

.et-stat.active { border-bottom-color: #16a34a; }
.et-stat.active .et-stat-icon { background: #d1fae5; color: #16a34a; }
.et-stat.active h3 { color: #16a34a; }

.et-stat.inactive { border-bottom-color: #dc2626; }
.et-stat.inactive .et-stat-icon { background: #fee2e2; color: #dc2626; }
.et-stat.inactive h3 { color: #dc2626; }

.et-stat.usage { border-bottom-color: #2563eb; }
.et-stat.usage .et-stat-icon { background: #dbeafe; color: #2563eb; }
.et-stat.usage h3 { color: #2563eb; }

.et-stat.husnul { border-bottom-color: #D4AF37; }
.et-stat.husnul .et-stat-icon { background: #fef9c3; color: #D4AF37; }
.et-stat.husnul h3 { color: #0F5132; }

/* ---- Filter Bar ---- */
.et-filter-bar {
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
.et-filter-status {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}
.et-pill {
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
.et-pill:hover { background: #0F5132; color: #fff; }
.et-pill.active {
    background: #0F5132;
    color: #fff;
    box-shadow: 0 4px 10px rgba(15, 81, 50, 0.25);
}
.et-pill.active i { color: #D4AF37; }
.et-pill .count {
    background: rgba(255, 255, 255, 0.2);
    padding: 1px 8px;
    border-radius: 10px;
    font-size: 11px;
}
.et-pill:not(.active) .count {
    background: #e2e8f0;
    color: #64748b;
}

.et-search {
    display: flex;
    gap: 8px;
    flex: 1;
    min-width: 220px;
}
.et-search input {
    flex: 1;
    padding: 9px 14px;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    font-family: 'Cairo', sans-serif;
    font-size: 13px;
    background: #f8fafc;
    color: #334155;
}
.et-search input:focus {
    outline: none;
    border-color: #0F5132;
    background: #fff;
}
.et-search button {
    background: #0F5132;
    color: #fff;
    border: none;
    padding: 0 16px;
    border-radius: 10px;
    cursor: pointer;
    font-size: 13px;
    transition: background 0.2s;
}
.et-search button:hover { background: #1a7a4a; }

/* ---- Templates Grid ---- */
.et-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.et-card {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    overflow: hidden;
    transition: all 0.2s ease;
    border: 2px solid transparent;
    display: flex;
    flex-direction: column;
    position: relative;
}
.et-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    border-color: #D4AF37;
}
.et-card.inactive {
    opacity: 0.75;
    background: #f8fafc;
}
.et-card.inactive:hover { opacity: 1; }

.et-card-header {
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    padding: 16px 20px;
    color: #fff;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    position: relative;
    overflow: hidden;
}
.et-card-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -20%;
    width: 180px;
    height: 180px;
    background: radial-gradient(circle, rgba(212, 175, 55, 0.2), transparent 70%);
    border-radius: 50%;
    pointer-events: none;
}
.et-card-title {
    display: flex;
    align-items: center;
    gap: 12px;
    position: relative;
    z-index: 2;
}
.et-card-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.15);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #D4AF37;
    font-size: 18px;
    flex-shrink: 0;
}
.et-card-title h4 {
    margin: 0;
    font-size: 15px;
    font-weight: 800;
    color: #fff;
    line-height: 1.3;
    word-break: break-word;
}

.et-card-status {
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 11.5px;
    font-weight: 800;
    background: rgba(255, 255, 255, 0.15);
    color: #fff;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    position: relative;
    z-index: 2;
    flex-shrink: 0;
}
.et-card-status.active { background: rgba(34, 197, 94, 0.3); }
.et-card-status.inactive { background: rgba(239, 68, 68, 0.25); }

.et-card-body {
    padding: 18px 20px;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.et-card-info-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}
.et-info-item {
    background: #f8fafc;
    border-radius: 10px;
    padding: 10px 12px;
    border-right: 3px solid #e2e8f0;
}
.et-info-item.green { border-right-color: #16a34a; }
.et-info-item.blue { border-right-color: #2563eb; }
.et-info-item.gold { border-right-color: #D4AF37; }
.et-info-item.gray { border-right-color: #94a3b8; }

.et-info-item .label {
    font-size: 10.5px;
    color: #94a3b8;
    font-weight: 600;
    display: block;
    margin-bottom: 4px;
}
.et-info-item .value {
    font-size: 14px;
    font-weight: 800;
    color: #0F5132;
    display: block;
}
.et-info-item.green .value { color: #16a34a; }
.et-info-item.blue .value { color: #2563eb; }
.et-info-item.gold .value { color: #ca8a04; }

.et-husnul-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: linear-gradient(135deg, #fffbeb, #fef3c7);
    color: #92400e;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 11.5px;
    font-weight: 700;
    border: 1px solid #fbbf24;
    align-self: flex-start;
}
.et-husnul-badge i { color: #d97706; }

.et-card-footer {
    padding: 12px 20px;
    background: #f8fafc;
    border-top: 1px solid #f1f5f9;
    display: flex;
    gap: 6px;
    justify-content: flex-end;
    flex-wrap: wrap;
}
.et-action-btn {
    width: 36px;
    height: 36px;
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
.et-action-btn.edit { background: #fef3c7; color: #b45309; }
.et-action-btn.edit:hover { background: #b45309; color: #fff; transform: scale(1.1); }
.et-action-btn.deactivate { background: #fee2e2; color: #dc2626; }
.et-action-btn.deactivate:hover { background: #dc2626; color: #fff; transform: scale(1.1); }
.et-action-btn.activate { background: #d1fae5; color: #059669; }
.et-action-btn.activate:hover { background: #059669; color: #fff; transform: scale(1.1); }
.et-action-btn.delete { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
.et-action-btn.delete:hover { background: #991b1b; color: #fff; transform: scale(1.1); }

/* Empty state */
.et-empty {
    text-align: center;
    padding: 60px 20px;
    color: #94a3b8;
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
}
.et-empty i {
    font-size: 52px;
    margin-bottom: 16px;
    display: block;
    color: #cbd5e1;
}
.et-empty h3 {
    font-size: 16px;
    color: #64748b;
    margin-bottom: 6px;
}
.et-empty p { font-size: 13px; margin: 0 0 20px; }

/* ---- Modal ---- */
.et-modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.55);
    z-index: 3000;
    align-items: center;
    justify-content: center;
    padding: 20px;
    animation: etFadeIn 0.2s ease;
}
.et-modal-overlay.show { display: flex; }
.et-modal {
    background: #fff;
    border-radius: 18px;
    width: 100%;
    max-width: 700px;
    max-height: 92vh;
    overflow-y: auto;
    box-shadow: 0 25px 60px rgba(0, 0, 0, 0.3);
    animation: etSlideUp 0.3s ease;
}
@keyframes etSlideUp {
    from { transform: translateY(30px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}
.et-modal-header {
    background: linear-gradient(135deg, #0F5132, #1a7a4a);
    padding: 20px 24px;
    color: #fff;
    border-radius: 18px 18px 0 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: sticky;
    top: 0;
    z-index: 10;
}
.et-modal-header h3 {
    margin: 0;
    font-size: 17px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #fff;
}
.et-modal-header h3 i { color: #D4AF37; }
.et-modal-close {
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
.et-modal-close:hover { background: rgba(255, 255, 255, 0.25); }

.et-modal-body { padding: 24px; }

.et-field { margin-bottom: 16px; }
.et-field label {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: #0F5132;
    margin-bottom: 6px;
}
.et-field label .req { color: #dc2626; }
.et-field input[type="text"],
.et-field input[type="number"] {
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
.et-field input:focus {
    outline: none;
    border-color: #0F5132;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(15, 81, 50, 0.1);
}
.et-field-row {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 14px;
}

/* Husnul Checkbox */
.et-checkbox-wrap {
    background: linear-gradient(135deg, #fffbeb, #fef3c7);
    border: 2px solid #fbbf24;
    border-radius: 12px;
    padding: 14px 16px;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 12px;
    cursor: pointer;
    transition: all 0.2s;
}
.et-checkbox-wrap:hover { background: linear-gradient(135deg, #fef3c7, #fde68a); }
.et-checkbox-wrap input[type="checkbox"] {
    width: 20px;
    height: 20px;
    accent-color: #d97706;
    cursor: pointer;
    flex-shrink: 0;
}
.et-checkbox-label {
    font-size: 13.5px;
    font-weight: 700;
    color: #92400e;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 8px;
}
.et-checkbox-label i { color: #d97706; }

/* Items Section */
.et-items-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 20px 0 12px;
    padding-bottom: 10px;
    border-bottom: 2px dashed #e2e8f0;
}
.et-items-header h4 {
    margin: 0;
    font-size: 14.5px;
    color: #0F5132;
    display: flex;
    align-items: center;
    gap: 8px;
}
.et-items-header h4 i { color: #D4AF37; }
.et-items-count {
    background: #d1fae5;
    color: #0F5132;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 800;
}

.et-items-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-bottom: 14px;
    max-height: 340px;
    overflow-y: auto;
    padding: 4px;
}
.et-item-row {
    background: #f8fafc;
    border-radius: 10px;
    padding: 12px;
    display: grid;
    grid-template-columns: 1fr 100px 38px;
    gap: 8px;
    align-items: center;
    border-right: 3px solid #e2e8f0;
    transition: all 0.2s;
}
.et-item-row:hover {
    background: #f1f5f9;
    border-right-color: #D4AF37;
}
.et-item-row input[type="text"] {
    padding: 9px 12px;
    border: 1.5px solid #e2e8f0;
    border-radius: 8px;
    font-family: 'Cairo', sans-serif;
    font-size: 13px;
    background: #fff;
    color: #334155;
}
.et-item-row input[type="text"]:focus {
    outline: none;
    border-color: #0F5132;
    box-shadow: 0 0 0 3px rgba(15, 81, 50, 0.1);
}
.et-item-row input[type="number"] {
    padding: 9px 10px;
    border: 1.5px solid #e2e8f0;
    border-radius: 8px;
    font-family: 'Cairo', sans-serif;
    font-size: 13px;
    background: #fff;
    color: #334155;
    text-align: center;
    font-weight: 700;
}
.et-item-row input[type="number"]:focus {
    outline: none;
    border-color: #0F5132;
    box-shadow: 0 0 0 3px rgba(15, 81, 50, 0.1);
}
.et-item-remove {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: #fee2e2;
    color: #dc2626;
    border: none;
    cursor: pointer;
    font-size: 13px;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
}
.et-item-remove:hover { background: #dc2626; color: #fff; transform: scale(1.05); }

.et-item-label-hint {
    font-size: 10.5px;
    color: #94a3b8;
    font-weight: 600;
    text-align: center;
    margin-bottom: 4px;
}

.et-add-item-btn {
    background: linear-gradient(135deg, #eef2ff, #e0e7ff);
    color: #4338ca;
    border: 1.5px dashed #a5b4fc;
    padding: 12px 18px;
    border-radius: 10px;
    font-family: 'Cairo', sans-serif;
    font-size: 13.5px;
    font-weight: 700;
    cursor: pointer;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.2s;
}
.et-add-item-btn:hover {
    background: linear-gradient(135deg, #e0e7ff, #c7d2fe);
    border-color: #6366f1;
    transform: translateY(-1px);
}

/* Modal footer */
.et-modal-footer {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    padding: 16px 24px;
    border-top: 1px solid #f1f5f9;
    background: #f8fafc;
    border-radius: 0 0 18px 18px;
    position: sticky;
    bottom: 0;
}
.et-modal-footer .et-btn { padding: 11px 22px; font-size: 13.5px; }

/* Quick defaults */
.et-quick-defaults {
    background: #f0fdf4;
    border: 1.5px dashed #86efac;
    border-radius: 10px;
    padding: 10px 14px;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.et-quick-defaults-label {
    font-size: 12px;
    color: #15803d;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 6px;
}
.et-quick-btn {
    background: #fff;
    border: 1.5px solid #86efac;
    color: #15803d;
    padding: 5px 12px;
    border-radius: 8px;
    font-family: 'Cairo', sans-serif;
    font-size: 11.5px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s;
}
.et-quick-btn:hover {
    background: #16a34a;
    color: #fff;
    border-color: #16a34a;
}

/* ---- Responsive ---- */
@media (max-width: 992px) {
    .et-stats { grid-template-columns: repeat(3, 1fr); }
}
@media (max-width: 768px) {
    .et-header { flex-direction: column; align-items: stretch; }
    .et-header-actions .et-btn { flex: 1; justify-content: center; }
    
    .et-stats { grid-template-columns: repeat(2, 1fr); gap: 10px; }
    .et-stat { padding: 14px 12px; }
    .et-stat-icon { width: 40px; height: 40px; font-size: 17px; }
    .et-stat-info h3 { font-size: 20px; }
    .et-stat-info p { font-size: 11px; }
    
    .et-filter-bar { flex-direction: column; align-items: stretch; }
    .et-search { width: 100%; }
    
    .et-grid { grid-template-columns: 1fr; }
    
    .et-field-row { grid-template-columns: 1fr; }
    .et-item-row { grid-template-columns: 1fr 80px 38px; }
    
    .et-modal-footer { flex-direction: column; }
    .et-modal-footer .et-btn { width: 100%; justify-content: center; }
}
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>قوالب الامتحانات</h2>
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
    <div class="et-header">
        <div class="et-header-info">
            <h2><i class="fas fa-copy"></i> قوالب الامتحانات</h2>
            <p>إدارة قوالب التقييم المستخدمة في جلسات الامتحانات</p>
        </div>
        <div class="et-header-actions">
            <button type="button" class="et-btn et-btn-primary" onclick="openTemplateModal()">
                <i class="fas fa-plus"></i> قالب جديد
            </button>
        </div>
    </div>

    <!-- ========== ALERTS ========== -->
    <?php if ($message): ?>
        <div class="et-alert et-alert-success">
            <i class="fas fa-check-circle"></i>
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="et-alert et-alert-danger">
            <i class="fas fa-triangle-exclamation"></i>
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- ========== STATS ========== -->
    <div class="et-stats">
        <div class="et-stat total">
            <div class="et-stat-icon"><i class="fas fa-copy"></i></div>
            <div class="et-stat-info">
                <h3><?= $total_templates ?></h3>
                <p>إجمالي القوالب</p>
            </div>
        </div>
        <div class="et-stat active">
            <div class="et-stat-icon"><i class="fas fa-circle-check"></i></div>
            <div class="et-stat-info">
                <h3><?= $active_count ?></h3>
                <p>قوالب نشطة</p>
            </div>
        </div>
        <div class="et-stat inactive">
            <div class="et-stat-icon"><i class="fas fa-circle-xmark"></i></div>
            <div class="et-stat-info">
                <h3><?= $inactive_count ?></h3>
                <p>قوالب متوقفة</p>
            </div>
        </div>
        <div class="et-stat usage">
            <div class="et-stat-icon"><i class="fas fa-chart-simple"></i></div>
            <div class="et-stat-info">
                <h3><?= $total_usage ?></h3>
                <p>مرات الاستخدام</p>
            </div>
        </div>
        <div class="et-stat husnul">
            <div class="et-stat-icon"><i class="fas fa-award"></i></div>
            <div class="et-stat-info">
                <h3><?= $husnul_count ?></h3>
                <p>بحسن الأداء</p>
            </div>
        </div>
    </div>

    <!-- ========== FILTER BAR ========== -->
    <div class="et-filter-bar">
        <div class="et-filter-status">
            <a href="?status=all&search=<?= urlencode($search) ?>" class="et-pill <?= $status_filter === 'all' ? 'active' : '' ?>">
                <i class="fas fa-list"></i> الكل <span class="count"><?= $total_templates ?></span>
            </a>
            <a href="?status=active&search=<?= urlencode($search) ?>" class="et-pill <?= $status_filter === 'active' ? 'active' : '' ?>">
                <i class="fas fa-circle-check"></i> نشط <span class="count"><?= $active_count ?></span>
            </a>
            <a href="?status=inactive&search=<?= urlencode($search) ?>" class="et-pill <?= $status_filter === 'inactive' ? 'active' : '' ?>">
                <i class="fas fa-circle-xmark"></i> متوقف <span class="count"><?= $inactive_count ?></span>
            </a>
        </div>
        <form method="get" class="et-search">
            <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
            <input type="text" name="search" placeholder="ابحث باسم القالب..." value="<?= htmlspecialchars($search) ?>">
            <button type="submit"><i class="fas fa-search"></i></button>
        </form>
    </div>

    <!-- ========== TEMPLATES GRID ========== -->
    <?php if (count($filtered) === 0): ?>
        <div class="et-empty">
            <i class="fas fa-copy"></i>
            <h3>لا توجد قوالب امتحانات</h3>
            <p>
                <?php if ($search !== '' || $status_filter !== 'all'): ?>
                    لا توجد نتائج مطابقة للفلاتر المحددة
                <?php else: ?>
                    ابدأ بإنشاء أول قالب امتحان
                <?php endif; ?>
            </p>
            <button type="button" class="et-btn et-btn-primary" onclick="openTemplateModal()">
                <i class="fas fa-plus"></i> إنشاء قالب جديد
            </button>
        </div>
    <?php else: ?>
        <div class="et-grid">
            <?php foreach ($filtered as $t):
                $isActive = ($t['status'] ?? '') === 'active';
                $usedCount = (int)($t['used_count'] ?? 0);
                $itemsCount = (int)($t['items_count'] ?? 0);
                $hasHusnul = !empty($t['has_husnul_adaa']);
                $husnulMax = $t['husnul_adaa_max_score'] ?? 0;
            ?>
            <div class="et-card <?= $isActive ? '' : 'inactive' ?>">
                <div class="et-card-header">
                    <div class="et-card-title">
                        <div class="et-card-icon"><i class="fas fa-file-lines"></i></div>
                        <h4><?= htmlspecialchars($t['name']) ?></h4>
                    </div>
                    <span class="et-card-status <?= $isActive ? 'active' : 'inactive' ?>">
                        <i class="fas <?= $isActive ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
                        <?= $isActive ? 'نشط' : 'متوقف' ?>
                    </span>
                </div>

                <div class="et-card-body">
                    <div class="et-card-info-grid">
                        <div class="et-info-item blue">
                            <span class="label">عدد العناصر</span>
                            <span class="value"><?= $itemsCount ?> عنصر</span>
                        </div>
                        <div class="et-info-item green">
                            <span class="label">مرات الاستخدام</span>
                            <span class="value"><?= $usedCount ?> جلسة</span>
                        </div>
                    </div>

                    <?php if ($hasHusnul): ?>
                        <span class="et-husnul-badge">
                            <i class="fas fa-award"></i>
                            حسن الأداء: <?= htmlspecialchars(number_format((float)$husnulMax, 1)) ?> نقطة
                        </span>
                    <?php endif; ?>
                </div>

                <div class="et-card-footer">
                    <a href="exam_templates.php?edit=<?= $t['id'] ?>" class="et-action-btn edit" title="تعديل">
                        <i class="fas fa-pen"></i>
                    </a>
                    <?php if ($isActive): ?>
                        <a href="exam_templates.php?action=deactivate&id=<?= $t['id'] ?>" class="et-action-btn deactivate" title="إيقاف" onclick="return confirm('إيقاف هذا القالب؟')">
                            <i class="fas fa-ban"></i>
                        </a>
                    <?php else: ?>
                        <a href="exam_templates.php?action=activate&id=<?= $t['id'] ?>" class="et-action-btn activate" title="تفعيل">
                            <i class="fas fa-check"></i>
                        </a>
                    <?php endif; ?>
                    <?php if ($usedCount === 0): ?>
                        <a href="exam_templates.php?action=delete&id=<?= $t['id'] ?>" class="et-action-btn delete" title="حذف" onclick="return confirm('هل أنت متأكد من حذف هذا القالب؟')">
                            <i class="fas fa-trash"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>

<!-- ========== TEMPLATE MODAL ========== -->
<div class="et-modal-overlay <?= $editTemplate ? 'show' : '' ?>" id="templateModal">
    <div class="et-modal">
        <div class="et-modal-header">
            <h3>
                <i class="fas <?= $editTemplate ? 'fa-pen' : 'fa-plus-circle' ?>"></i>
                <?= $editTemplate ? 'تعديل القالب' : 'قالب امتحان جديد' ?>
            </h3>
            <button type="button" class="et-modal-close" onclick="closeTemplateModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form method="POST" id="templateForm">
            <input type="hidden" name="action" value="save_template">
            <?php if ($editTemplate): ?>
                <input type="hidden" name="template_id" value="<?= $editTemplate['id'] ?>">
            <?php endif; ?>

            <div class="et-modal-body">
                <div class="et-field-row">
                    <div class="et-field">
                        <label>اسم القالب <span class="req">*</span></label>
                        <input type="text" name="name" required
                               value="<?= htmlspecialchars($editTemplate['name'] ?? '') ?>"
                               placeholder="مثال: إمتحان الحفظ الشهري">
                    </div>
                    <div class="et-field">
                        <label>الحد الأقصى لحسن الأداء</label>
                        <input type="number" step="0.5" min="0" name="husnul_adaa_max_score"
                               value="<?= htmlspecialchars($editTemplate['husnul_adaa_max_score'] ?? '5.00') ?>"
                               placeholder="5.0">
                    </div>
                </div>

                <label class="et-checkbox-wrap" for="hasHusnul">
                    <input type="checkbox" id="hasHusnul" name="has_husnul_adaa"
                           <?= (!$editTemplate || $editTemplate['has_husnul_adaa']) ? 'checked' : '' ?>>
                    <span class="et-checkbox-label">
                        <i class="fas fa-award"></i>
                        يتضمن هذا القالب درجة "حسن الأداء" (حافز إضافي)
                    </span>
                </label>

                <div class="et-items-header">
                    <h4><i class="fas fa-list-check"></i> بنود التقييم</h4>
                    <span class="et-items-count" id="itemsCount"><?= $editItems ? count($editItems) : 6 ?> بند</span>
                </div>

                <?php if (!$editItems): ?>
                <div class="et-quick-defaults">
                    <span class="et-quick-defaults-label"><i class="fas fa-bolt"></i> إضافة سريعة:</span>
                    <button type="button" class="et-quick-btn" onclick="addDefaultItem('الفتح - Fatxi')">الفتح</button>
                    <button type="button" class="et-quick-btn" onclick="addDefaultItem('الرجوع - Rujuuc')">الرجوع</button>
                    <button type="button" class="et-quick-btn" onclick="addDefaultItem('التجويد - Tajweed')">التجويد</button>
                    <button type="button" class="et-quick-btn" onclick="addDefaultItem('المخارج - Makharij')">المخارج</button>
                    <button type="button" class="et-quick-btn" onclick="addDefaultItem('الوقف - Waqf')">الوقف</button>
                    <button type="button" class="et-quick-btn" onclick="addDefaultItem('اللحن - Lahn')">اللحن</button>
                </div>
                <?php endif; ?>

                <div class="et-items-list" id="itemsBody">
                    <?php if ($editItems): foreach ($editItems as $it): ?>
                    <div class="et-item-row">
                        <input type="text" name="item_name[]" value="<?= htmlspecialchars($it['name']) ?>" required placeholder="اسم البند">
                        <input type="number" step="0.25" min="0" name="item_deduction[]" value="<?= htmlspecialchars($it['deduction_per_mistake']) ?>" title="الخصم لكل خطأ">
                        <button type="button" class="et-item-remove" onclick="removeItem(this)"><i class="fas fa-times"></i></button>
                    </div>
                    <?php endforeach; else:
                        $defaults = ['الفتح - Fatxi','الرجوع - Rujuuc','التجويد - Tajweed','المخارج - Makharij','الوقف - Waqf','اللحن - Lahn'];
                        foreach ($defaults as $d): ?>
                    <div class="et-item-row">
                        <input type="text" name="item_name[]" value="<?= htmlspecialchars($d) ?>" required placeholder="اسم البند">
                        <input type="number" step="0.25" min="0" name="item_deduction[]" value="1" title="الخصم لكل خطأ">
                        <button type="button" class="et-item-remove" onclick="removeItem(this)"><i class="fas fa-times"></i></button>
                    </div>
                    <?php endforeach; endif; ?>
                </div>

                <button type="button" class="et-add-item-btn" onclick="addItemRow()">
                    <i class="fas fa-plus"></i> إضافة بند جديد
                </button>
            </div>

            <div class="et-modal-footer">
                <button type="button" class="et-btn et-btn-ghost" onclick="closeTemplateModal()">إلغاء</button>
                <button type="submit" class="et-btn et-btn-primary">
                    <i class="fas fa-save"></i> حفظ القالب
                </button>
            </div>
        </form>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
/* ========== MODAL CONTROL ========== */
function openTemplateModal() {
    document.getElementById('templateModal').classList.add('show');
    document.body.style.overflow = 'hidden';
}
function closeTemplateModal() {
    document.getElementById('templateModal').classList.remove('show');
    document.body.style.overflow = '';
    // If we were editing, remove the ?edit param
    const url = new URL(window.location.href);
    if (url.searchParams.has('edit')) {
        url.searchParams.delete('edit');
        window.history.replaceState({}, '', url.toString());
    }
}

document.getElementById('templateModal').addEventListener('click', function(e) {
    if (e.target === this) closeTemplateModal();
});
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeTemplateModal();
});

/* ========== ITEMS MANAGEMENT ========== */
function addItemRow() {
    const tbody = document.getElementById('itemsBody');
    const row = document.createElement('div');
    row.className = 'et-item-row';
    row.innerHTML = `
        <input type="text" name="item_name[]" required placeholder="اسم البند">
        <input type="number" step="0.25" min="0" name="item_deduction[]" value="1" title="الخصم لكل خطأ">
        <button type="button" class="et-item-remove" onclick="removeItem(this)">
            <i class="fas fa-times"></i>
        </button>`;
    tbody.appendChild(row);
    updateItemsCount();
    row.querySelector('input[type="text"]').focus();
}

function addDefaultItem(name) {
    const tbody = document.getElementById('itemsBody');
    // Check if already exists
    let exists = false;
    tbody.querySelectorAll('input[name="item_name[]"]').forEach(inp => {
        if (inp.value.trim() === name) exists = true;
    });
    if (exists) return;

    const row = document.createElement('div');
    row.className = 'et-item-row';
    row.innerHTML = `
        <input type="text" name="item_name[]" value="${name}" required placeholder="اسم البند">
        <input type="number" step="0.25" min="0" name="item_deduction[]" value="1" title="الخصم لكل خطأ">
        <button type="button" class="et-item-remove" onclick="removeItem(this)">
            <i class="fas fa-times"></i>
        </button>`;
    tbody.appendChild(row);
    updateItemsCount();
}

function removeItem(btn) {
    const rows = document.querySelectorAll('#itemsBody .et-item-row');
    if (rows.length <= 1) {
        alert('يجب أن يحتوي القالب على بند واحد على الأقل.');
        return;
    }
    btn.closest('.et-item-row').remove();
    updateItemsCount();
}

function updateItemsCount() {
    const count = document.querySelectorAll('#itemsBody .et-item-row').length;
    const el = document.getElementById('itemsCount');
    if (el) el.textContent = count + ' بند';
}

/* ========== FORM VALIDATION ========== */
document.getElementById('templateForm').addEventListener('submit', function(e) {
    const name = this.querySelector('input[name="name"]').value.trim();
    const items = this.querySelectorAll('input[name="item_name[]"]');
    let validItems = 0;
    items.forEach(inp => { if (inp.value.trim() !== '') validItems++; });

    if (name === '') {
        e.preventDefault();
        alert('يرجى إدخال اسم القالب.');
        return;
    }
    if (validItems === 0) {
        e.preventDefault();
        alert('يرجى إضافة بند واحد على الأقل.');
        return;
    }
});

/* ========== INITIAL COUNT ========== */
updateItemsCount();
</script>
</body>
</html>