<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
require_once('../db.php');

if (!isset($_SESSION['user_id']) || (($_SESSION['role'] ?? '') !== 'admin')) {
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthenticated access']);
        exit();
    }
    header("Location: ../login.php");
    exit();
}

// ============================================================================
// 1. BACKEND AJAX HANDLERS
// ============================================================================
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_GET['action'];

    try {
        if ($action === 'get_payment_details') {
            $parent_id = intval($_GET['parent_id'] ?? 0);
            $month = trim($_GET['month'] ?? date('Y-m'));

            $stmt = $conn->prepare("
                SELECT p.id AS parent_id, p.parent_code, p.full_name, p.phone,
                    c.id AS contract_id, COALESCE(c.education_fee,0) AS education_fee,
                    COALESCE(c.transport_fee,0) AS transport_fee, COALESCE(c.lunch_fee,0) AS lunch_fee,
                    COALESCE(c.total_fee,0) AS total_fee
                FROM parents p
                INNER JOIN contracts c ON c.parent_id = p.id
                WHERE p.id = ? AND p.status = 'active'
            ");

            $stmt->execute([$parent_id]);
            $details = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$details) {
                echo json_encode(['success' => false, 'message' => 'لم يتم العثور على عقد نشط لولي الأمر هذا.']);
                exit();
            }

            $stmtStudents = $conn->prepare("SELECT full_name FROM students WHERE parent_id = ?");
            $stmtStudents->execute([$parent_id]);
            $students = $stmtStudents->fetchAll(PDO::FETCH_COLUMN);

            $stmtPaid = $conn->prepare("
                SELECT COALESCE(SUM(amount), 0) 
                FROM payments 
                WHERE parent_id = ? AND payment_month = ? AND status = 'completed'
            ");
            $stmtPaid->execute([$parent_id, $month]);
            $paid_amount = (float) $stmtPaid->fetchColumn();

            $total_fee = (float) $details['total_fee'];
            $remaining = max(0, round($total_fee - $paid_amount, 2));

            echo json_encode([
                'success' => true,
                'data' => [
                    'parent_id'     => $details['parent_id'],
                    'parent_code'   => $details['parent_code'],
                    'full_name'     => $details['full_name'],
                    'phone'         => $details['phone'],
                    'contract_id'   => $details['contract_id'],
                    'education_fee' => (float) $details['education_fee'],
                    'transport_fee' => (float) $details['transport_fee'],
                    'lunch_fee'     => (float) $details['lunch_fee'],
                    'total_fee'     => $total_fee,
                    'paid_amount'   => $paid_amount,
                    'remaining'     => $remaining,
                    'students'      => $students
                ]
            ]);
            exit();
        }

        if ($action === 'save_payment' && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $parent_id      = intval($_POST['parent_id'] ?? 0);
            $contract_id    = intval($_POST['contract_id'] ?? 0);
            $payment_month  = trim($_POST['payment_month'] ?? date('Y-m'));
            $amount         = round(floatval($_POST['amount'] ?? 0), 2);
            $payment_method = trim($_POST['payment_method'] ?? 'Cash');
            $reference_no   = trim($_POST['reference_number'] ?? '');
            $notes          = trim($_POST['notes'] ?? '');
            $recorded_by    = $_SESSION['username'] ?? 'Admin';

            if ($parent_id <= 0 || $contract_id <= 0 || $amount <= 0) {
                echo json_encode(['success' => false, 'message' => 'يرجى إدخال مبلغ صحيح واختيار ولي الأمر.']);
                exit();
            }

            $conn->beginTransaction();

            $stmt = $conn->prepare("SELECT total_fee FROM contracts WHERE id = ? AND parent_id = ?");
            $stmt->execute([$contract_id, $parent_id]);
            $total_fee = (float) $stmt->fetchColumn();

            if ($total_fee <= 0) {
                $conn->rollBack();
                echo json_encode(['success' => false, 'message' => 'عقد ولي الأمر غير نشط أو غير موجود.']);
                exit();
            }

            $stmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE parent_id = ? AND payment_month = ? AND status = 'completed'");
            $stmt->execute([$parent_id, $payment_month]);
            $already_paid = (float) $stmt->fetchColumn();
            $remaining_balance = round($total_fee - $already_paid, 2);

            if ($amount > $remaining_balance) {
                $conn->rollBack();
                echo json_encode(['success' => false, 'message' => "خطأ: المبلغ المدخل (\$$amount) أكبر من المبلغ المتبقي المستحق (\$$remaining_balance)."]);
                exit();
            }

            $receipt_no = 'REC-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

            $stmt = $conn->prepare("
                INSERT INTO payments (receipt_number, parent_id, contract_id, amount, payment_method, reference_number, payment_month, payment_date, notes, status, recorded_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, 'completed', ?)
            ");
            $stmt->execute([$receipt_no, $parent_id, $contract_id, $amount, $payment_method, $reference_no, $payment_month, $notes, $recorded_by]);

            $conn->commit();

            echo json_encode(['success' => true, 'message' => 'تم تسجيل الدفعة المالية بنجاح!', 'receipt_number' => $receipt_no]);
            exit();
        }

        if ($action === 'get_payment_history') {
            $parent_id = intval($_GET['parent_id'] ?? 0);
            $stmt = $conn->prepare("
                SELECT receipt_number, amount, payment_method, reference_number, payment_month, payment_date, recorded_by
                FROM payments WHERE parent_id = ? AND status = 'completed' ORDER BY id DESC
            ");
            $stmt->execute([$parent_id]);
            $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'data' => $history]);
            exit();
        }

    } catch (Exception $e) {
        if ($conn->inTransaction()) { $conn->rollBack(); }
        error_log('[admin/payments.php] ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'خطأ في النظام']);
        exit();
    }
}

// ============================================================================
// 2. PAGE LOAD DATA
// ============================================================================
$selected_month = $_GET['month'] ?? date('Y-m');
$search_query   = trim($_GET['q'] ?? '');
$params         = [$selected_month];
$search_where   = "";

if (!empty($search_query)) {
    $search_where = " AND (p.full_name LIKE ? OR p.parent_code LIKE ? OR p.phone LIKE ?)";
    $like = '%' . $search_query . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
}

try {
    $stmt = $conn->prepare("
    SELECT 
        p.id AS parent_id, p.parent_code, p.full_name, p.phone,
        c.id AS contract_id, COALESCE(c.total_fee,0) AS monthly_contract_fee,
        (SELECT COUNT(*) FROM students s WHERE s.parent_id = p.id) AS student_count,
        COALESCE(SUM(pay.amount),0) AS paid_amount
    FROM parents p
    INNER JOIN contracts c ON c.parent_id = p.id
    LEFT JOIN payments pay ON pay.parent_id = p.id AND pay.payment_month = ? AND pay.status = 'completed'
    WHERE p.status = 'active' $search_where
    GROUP BY p.id, p.parent_code, p.full_name, p.phone, c.id, c.total_fee
    ORDER BY p.id DESC
");

    $stmt->execute($params);
    $parents_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $parents_list = [];
}

function fmt($n) { return number_format((float)$n, 2); }

// ---- احتساب إحصاءات الشهر المختار ----
$stat_total   = count($parents_list);
$stat_paid    = 0;
$stat_partial = 0;
$stat_unpaid  = 0;
$stat_collected   = 0;
$stat_outstanding = 0;
foreach($parents_list as $row){
    $total = (float)$row["monthly_contract_fee"];
    $paid  = (float)$row["paid_amount"];
    $rem   = max(0, round($total - $paid, 2));
    $stat_collected   += $paid;
    $stat_outstanding += $rem;
    if($paid >= $total && $total > 0)  $stat_paid++;
    elseif($paid > 0)                   $stat_partial++;
    else                                $stat_unpaid++;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>مركز إدارة المدفوعات - معهد الخليل</title>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="../assets/css/finance.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
    /* ===== تنسيقات إضافية خاصة بهذه الصفحة فقط ===== */

    /* شريط الفلترة العلوي */
    .pay-toolbar{
        background:white;
        border-radius:18px;
        padding:20px 25px;
        margin-top:20px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
        display:flex;
        justify-content:space-between;
        align-items:center;
        flex-wrap:wrap;
        gap:15px;
    }
    .pay-toolbar h2{
        color:var(--primary);
        font-size:20px;
        margin:0;
        display:flex;
        align-items:center;
        gap:10px;
    }
    .pay-toolbar p{
        margin:4px 0 0;
        font-size:13px;
        color:var(--gray);
    }
    /* Stats row */
    .pay-stats-row{
        display:grid;
        grid-template-columns:repeat(auto-fit,minmax(160px,1fr));
        gap:15px;
        margin-top:20px;
    }
    .pay-stat-item{
        background:white;
        border-radius:16px;
        padding:18px 20px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
        display:flex;
        align-items:center;
        gap:14px;
        border-right:5px solid #e2e8f0;
        transition:.3s;
    }
    .pay-stat-item:hover{ transform:translateY(-3px); }
    .pay-stat-item.green { border-right-color:#10b981; }
    .pay-stat-item.amber { border-right-color:#f59e0b; }
    .pay-stat-item.red   { border-right-color:#ef4444; }
    .pay-stat-item.blue  { border-right-color:var(--primary); }
    .pay-stat-item.teal  { border-right-color:#06b6d4; }
    .pay-stat-icon{
        width:46px; height:46px;
        border-radius:13px;
        display:flex; align-items:center; justify-content:center;
        font-size:19px;
        flex-shrink:0;
    }
    .pay-stat-icon.green { background:#d1fae5; color:#059669; }
    .pay-stat-icon.amber { background:#fef3c7; color:#b45309; }
    .pay-stat-icon.red   { background:#fee2e2; color:#dc2626; }
    .pay-stat-icon.blue  { background:#dbeafe; color:#1d4ed8; }
    .pay-stat-icon.teal  { background:#cffafe; color:#0891b2; }
    .pay-stat-info h3{ font-size:22px; font-weight:800; color:var(--primary); margin:0 0 3px; }
    .pay-stat-info p { font-size:12px; color:var(--gray); margin:0; }

    .pay-filter-row{
        display:flex;
        align-items:center;
        gap:10px;
        flex-wrap:wrap;
    }
    .pay-input{
        padding:10px 14px;
        border:1px solid #e2e8f0;
        border-radius:10px;
        font-size:13px;
        outline:none;
        background:#f9fafb;
        transition:.3s;
        font-family:'Alexandria',sans-serif;
    }
    .pay-input:focus{ border-color:var(--secondary); background:white; }

    .btn-pay-search{
        background:var(--secondary);
        color:white;
        border:none;
        padding:10px 20px;
        border-radius:10px;
        font-size:13px;
        font-weight:600;
        cursor:pointer;
        display:inline-flex;
        align-items:center;
        gap:6px;
        transition:.3s;
    }
    .btn-pay-search:hover{ opacity:.9; }

    /* الجدول الرئيسي */
    .pay-table-card{
        background:white;
        border-radius:18px;
        padding:25px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
        margin-top:20px;
        overflow-x:auto;
    }
    .pay-table{
        width:100%;
        border-collapse:collapse;
        min-width:700px;
    }
    .pay-table th{
        text-align:right;
        padding:13px 15px;
        font-size:13px;
        color:var(--gray);
        font-weight:600;
        border-bottom:2px solid #f3f4f6;
        white-space:nowrap;
    }
    .pay-table td{
        padding:14px 15px;
        font-size:14px;
        color:#334155;
        border-bottom:1px solid #f3f4f6;
        vertical-align:middle;
    }
    .pay-table tbody tr:hover{ background:#f9fafb; }

    .parent-name{ font-weight:700; color:var(--primary); display:block; }
    .parent-code{ font-size:12px; color:var(--gray); }

    .student-count-badge{
        background:#f3f4f6;
        padding:3px 10px;
        border-radius:8px;
        font-size:12px;
        font-weight:600;
        color:var(--primary);
    }

    /* Badges حالة الدفع */
    .pay-badge{
        display:inline-flex;
        align-items:center;
        gap:6px;
        padding:5px 14px;
        border-radius:20px;
        font-size:12px;
        font-weight:700;
    }
    .pay-badge.paid    { background:#d1fae5; color:#065f46; }
    .pay-badge.partial { background:#fef3c7; color:#92400e; }
    .pay-badge.unpaid  { background:#fee2e2; color:#991b1b; }

    .amount-paid    { color:#059669; font-weight:700; }
    .amount-remaining{ color:#dc2626; font-weight:700; }
    .amount-zero    { color:var(--gray); }

    /* أزرار الإجراءات في الجدول */
    .pay-btn-group{ display:flex; gap:8px; align-items:center; justify-content:center; }

    .btn-receive{
        background:var(--secondary);
        color:white;
        border:none;
        padding:8px 16px;
        border-radius:10px;
        font-size:12px;
        font-weight:600;
        cursor:pointer;
        display:inline-flex;
        align-items:center;
        gap:6px;
        transition:.3s;
        white-space:nowrap;
    }
    .btn-receive:hover{ opacity:.85; transform:translateY(-1px); }

    .btn-history{
        background:#f3f4f6;
        color:#475569;
        border:1px solid #e2e8f0;
        padding:8px 14px;
        border-radius:10px;
        font-size:12px;
        font-weight:600;
        cursor:pointer;
        display:inline-flex;
        align-items:center;
        gap:6px;
        transition:.3s;
        white-space:nowrap;
    }
    .btn-history:hover{ background:#e2e8f0; color:var(--primary); }

    /* ===== MODAL ===== */
    .pay-modal-overlay{
        position:fixed;
        inset:0;
        background:rgba(0,0,0,.55);
        backdrop-filter:blur(4px);
        z-index:10000;
        display:flex;
        justify-content:center;
        align-items:center;
        opacity:0;
        visibility:hidden;
        transition:all .25s ease;
        padding:16px;
        box-sizing:border-box;
    }
    .pay-modal-overlay.active{ opacity:1; visibility:visible; }

    .pay-modal-card{
        background:white;
        border-radius:20px;
        width:100%;
        max-width:660px;
        max-height:90vh;
        display:flex;
        flex-direction:column;
        overflow:hidden;
        box-shadow:0 25px 60px rgba(0,0,0,.2);
        transform:scale(.93) translateY(20px);
        transition:transform .3s cubic-bezier(.34,1.56,.64,1);
    }
    .pay-modal-overlay.active .pay-modal-card{ transform:scale(1) translateY(0); }

    .pay-modal-head{
        padding:20px 25px;
        background:var(--primary);
        display:flex;
        justify-content:space-between;
        align-items:center;
        flex-shrink:0;
    }
    .pay-modal-head h3{
        margin:0;
        font-size:17px;
        color:white;
        display:flex;
        align-items:center;
        gap:10px;
    }
    .pay-modal-head h3 i{ color:var(--secondary); }
    .pay-modal-close{
        background:rgba(255,255,255,.1);
        border:none;
        color:white;
        width:34px; height:34px;
        border-radius:50%;
        cursor:pointer;
        font-size:16px;
        display:flex; align-items:center; justify-content:center;
        transition:.2s;
    }
    .pay-modal-close:hover{ background:rgba(239,68,68,.4); }

    .pay-modal-body{
        padding:25px;
        overflow-y:auto;
        flex:1;
    }

    /* Parent summary */
    .pay-parent-summary{
        background:var(--primary);
        border-radius:14px;
        padding:18px 20px;
        margin-bottom:20px;
        color:white;
    }
    .pay-parent-summary h4{ margin:0 0 6px; font-size:16px; }
    .pay-parent-summary p{ margin:0; font-size:13px; color:#94a3b8; display:flex; gap:15px; flex-wrap:wrap; }
    .pay-parent-summary p span{ display:flex; align-items:center; gap:6px; }
    .pay-parent-summary p i{ color:var(--secondary); }
    .modal-students{ margin-top:8px; font-size:12px; color:var(--secondary); }

    /* Fee breakdown */
    .pay-breakdown{
        display:grid;
        grid-template-columns:repeat(3,1fr);
        gap:10px;
        margin-bottom:16px;
    }
    .pay-breakdown-box{
        background:#f9fafb;
        border:1px solid #e2e8f0;
        padding:12px;
        border-radius:12px;
        text-align:center;
    }
    .pay-breakdown-box span{ display:block; font-size:11px; color:var(--gray); margin-bottom:4px; }
    .pay-breakdown-box strong{ font-size:14px; color:var(--primary); font-weight:700; }

    /* Totals banner */
    .pay-totals{
        display:grid;
        grid-template-columns:repeat(3,1fr);
        gap:10px;
        background:#f0fdf4;
        border:1px dashed var(--secondary);
        padding:15px;
        border-radius:14px;
        margin-bottom:20px;
        text-align:center;
    }
    .pay-totals span{ display:block; font-size:11px; color:var(--gray); margin-bottom:4px; }
    .pay-totals strong{ font-size:16px; font-weight:800; }

    /* Form */
    .pay-form-grid{
        display:grid;
        grid-template-columns:repeat(2,1fr);
        gap:14px;
    }
    .pay-form-group{ display:flex; flex-direction:column; gap:6px; }
    .pay-form-group.full-width{ grid-column:span 2; }
    .pay-form-group label{ font-size:12px; font-weight:600; color:var(--primary); }
    .pay-form-group input,
    .pay-form-group select,
    .pay-form-group textarea{
        padding:11px 13px;
        border:1px solid #e2e8f0;
        border-radius:10px;
        font-size:13px;
        outline:none;
        background:#f9fafb;
        transition:.3s;
        font-family:'Alexandria',sans-serif;
        width:100%;
        box-sizing:border-box;
    }
    .pay-form-group input:focus,
    .pay-form-group select:focus,
    .pay-form-group textarea:focus{ border-color:var(--secondary); background:white; }
    .pay-form-group textarea{ resize:vertical; height:65px; }
    .pay-hint{ font-size:11px; color:var(--gray); margin-top:3px; }

    .btn-modal-submit{
        width:100%;
        background:var(--secondary);
        color:white;
        padding:13px;
        border:none;
        border-radius:12px;
        font-size:14px;
        font-weight:700;
        cursor:pointer;
        display:flex;
        justify-content:center;
        align-items:center;
        gap:8px;
        transition:.3s;
        font-family:'Alexandria',sans-serif;
        margin-top:18px;
    }
    .btn-modal-submit:hover{ background:#059669; }

    /* History table inside modal */
    .hist-table{ width:100%; border-collapse:collapse; font-size:13px; }
    .hist-table th{ text-align:right; padding:10px 12px; font-size:12px; color:var(--gray); font-weight:600; border-bottom:2px solid #f3f4f6; }
    .hist-table td{ padding:11px 12px; border-bottom:1px solid #f3f4f6; color:#334155; }
    .hist-table tbody tr:hover{ background:#f9fafb; }

    .empty-state-modal{ text-align:center; padding:35px; color:var(--gray); }
    .empty-state-modal i{ font-size:35px; display:block; margin-bottom:10px; opacity:.4; }

    @media(max-width:768px){
        .pay-breakdown,.pay-totals,.pay-form-grid{ grid-template-columns:1fr; }
        .pay-form-group.full-width{ grid-column:span 1; }
        .pay-table th:nth-child(3),
        .pay-table td:nth-child(3){ display:none; }
    }
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content fin-page">

    <!-- TOPBAR -->
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2><i class="fas fa-sack-dollar"></i>مركز إدارة المدفوعات</h2>
        <div class="header-right">
            <div class="profile">
                <i class="fas fa-user"></i>
                <span><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span>
            </div>
        </div>
    </header>

    <!-- TOOLBAR -->
    <div class="pay-toolbar">
        <div>
            <h2><i class="fas fa-wallet"></i> مركز إدارة المدفوعات</h2>
            <p>متابعة وتحصيل رسوم الطلاب والاتفاقيات الشهرية</p>
        </div>
        <form method="GET" action="payments.php">
            <div class="pay-filter-row">
                <input type="month" name="month" class="pay-input" value="<?= htmlspecialchars($selected_month) ?>" onchange="this.form.submit()">
                <input type="text" name="q" class="pay-input" placeholder="بحث باسم ولي الأمر أو الكود..." value="<?= htmlspecialchars($search_query) ?>">
                <button type="submit" class="btn-pay-search"><i class="fas fa-search"></i> بحث</button>
                <?php if($search_query): ?>
                    <a href="payments.php?month=<?= $selected_month ?>" class="btn-history">إلغاء</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- STATS ROW -->
    <div class="pay-stats-row">

        <div class="pay-stat-item blue">
            <div class="pay-stat-icon blue"><i class="fas fa-users"></i></div>
            <div class="pay-stat-info">
                <h3><?= $stat_total ?></h3>
                <p>إجمالي أولياء الأمور</p>
            </div>
        </div>

        <div class="pay-stat-item green">
            <div class="pay-stat-icon green"><i class="fas fa-circle-check"></i></div>
            <div class="pay-stat-info">
                <h3><?= $stat_paid ?></h3>
                <p>مكتملو الدفع</p>
            </div>
        </div>

        <div class="pay-stat-item amber">
            <div class="pay-stat-icon amber"><i class="fas fa-hourglass-half"></i></div>
            <div class="pay-stat-info">
                <h3><?= $stat_partial ?></h3>
                <p>دفع جزئي</p>
            </div>
        </div>

        <div class="pay-stat-item red">
            <div class="pay-stat-icon red"><i class="fas fa-circle-xmark"></i></div>
            <div class="pay-stat-info">
                <h3><?= $stat_unpaid ?></h3>
                <p>لم يدفعوا بعد</p>
            </div>
        </div>

        <div class="pay-stat-item green">
            <div class="pay-stat-icon teal"><i class="fas fa-money-bill-wave"></i></div>
            <div class="pay-stat-info">
                <h3>$<?= fmt($stat_collected) ?></h3>
                <p>إجمالي المحصّل</p>
            </div>
        </div>

        <div class="pay-stat-item red">
            <div class="pay-stat-icon red"><i class="fas fa-triangle-exclamation"></i></div>
            <div class="pay-stat-info">
                <h3>$<?= fmt($stat_outstanding) ?></h3>
                <p>إجمالي المستحقات</p>
            </div>
        </div>

    </div>

    <!-- TABLE -->
    <div class="pay-table-card">
        <table class="pay-table">
            <thead>
                <tr>
                    <th style="width:45px;text-align:center;">#</th>
                    <th>ولي الأمر</th>
                    <th>رقم الهاتف</th>
                    <th>الطلاب</th>
                    <th>الاتفاق الشهري</th>
                    <th>المدفوع</th>
                    <th>المتبقي</th>
                    <th>حالة الدفع</th>
                    <th style="text-align:center">الإجراءات</th>
                </tr>
            </thead>
            <tbody>
                <?php $row_num = 0; if(empty($parents_list)): ?>
                    <tr>
                        <td colspan="8" style="text-align:center; padding:40px; color:var(--gray);">
                            <i class="fas fa-folder-open" style="font-size:35px; display:block; margin-bottom:10px; opacity:.4;"></i>
                            لا توجد بيانات مطابقة للشهر المختار
                        </td>
                    </tr>
                <?php else: foreach($parents_list as $row): $row_num++;
                    $total  = (float)$row['monthly_contract_fee'];
                    $paid   = (float)$row['paid_amount'];
                    $rem    = max(0, round($total - $paid, 2));

                    if($paid >= $total && $total > 0){
                        $badge = '<span class="pay-badge paid"><i class="fas fa-check-circle"></i> مكتمل</span>';
                    } elseif($paid > 0){
                        $badge = '<span class="pay-badge partial"><i class="fas fa-hourglass-half"></i> جزئي</span>';
                    } else {
                        $badge = '<span class="pay-badge unpaid"><i class="fas fa-times-circle"></i> غير مدفوع</span>';
                    }
                ?>
                <tr>
                    <td style="text-align:center;color:var(--gray);font-weight:700;font-size:13px;width:45px;"><?= $row_num ?></td>
                    <td>
                        <span class="parent-name"><?= htmlspecialchars($row['full_name']) ?></span>
                        <span class="parent-code"><?= htmlspecialchars($row['parent_code']) ?></span>
                    </td>
                    <td><?= htmlspecialchars($row['phone']) ?></td>
                    <td><span class="student-count-badge"><?= $row['student_count'] ?> طلاب</span></td>
                    <td><strong>$<?= fmt($total) ?></strong></td>
                    <td><span class="<?= $paid > 0 ? 'amount-paid' : 'amount-zero' ?>">$<?= fmt($paid) ?></span></td>
                    <td><span class="<?= $rem > 0 ? 'amount-remaining' : 'amount-zero' ?>">$<?= fmt($rem) ?></span></td>
                    <td><?= $badge ?></td>
                    <td>
                        <div class="pay-btn-group">
                            <button class="btn-receive" onclick="openReceivePaymentModal(<?= $row['parent_id'] ?>)">
                                <i class="fas fa-hand-holding-dollar"></i> استلام
                            </button>
                            <button class="btn-history" onclick="openPaymentHistoryModal(<?= $row['parent_id'] ?>, '<?= htmlspecialchars(addslashes($row['full_name'])) ?>')">
                                <i class="fas fa-history"></i> السجل
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

</div><!-- /main-content -->

<!-- ============================================================================ -->
<!-- MODAL: RECEIVE PAYMENT                                                        -->
<!-- ============================================================================ -->
<div class="pay-modal-overlay" id="receivePaymentOverlay" onclick="closeReceivePaymentModal()">
    <div class="pay-modal-card" onclick="event.stopPropagation()">

        <div class="pay-modal-head">
            <h3><i class="fas fa-cash-register"></i> استلام دفعة مالية</h3>
            <button class="pay-modal-close" onclick="closeReceivePaymentModal()"><i class="fas fa-times"></i></button>
        </div>

        <div class="pay-modal-body">

            <div id="modalLoading" style="text-align:center; padding:40px; display:none;">
                <i class="fas fa-spinner fa-spin fa-2x" style="color:var(--secondary);"></i>
                <p style="margin-top:10px; color:var(--gray);">جاري تحميل بيانات العقد...</p>
            </div>

            <div id="modalContent">

                <div class="pay-parent-summary">
                    <h4 id="modalParentName">—</h4>
                    <p>
                        <span><i class="fas fa-barcode"></i> <span id="modalParentCode">—</span></span>
                        <span><i class="fas fa-phone"></i> <span id="modalParentPhone">—</span></span>
                    </p>
                    <div class="modal-students" id="modalStudentsList"></div>
                </div>

                <div class="pay-breakdown">
                    <div class="pay-breakdown-box">
                        <span>رسوم التعليم</span>
                        <strong id="modalEduFee">$0.00</strong>
                    </div>
                    <div class="pay-breakdown-box">
                        <span>رسوم النقل</span>
                        <strong id="modalTransFee">$0.00</strong>
                    </div>
                    <div class="pay-breakdown-box">
                        <span>رسوم الغداء</span>
                        <strong id="modalLunchFee">$0.00</strong>
                    </div>
                </div>

                <div class="pay-totals">
                    <div>
                        <span>الاتفاق الشهري</span>
                        <strong id="modalTotalFee" style="color:var(--primary);">$0.00</strong>
                    </div>
                    <div>
                        <span>المدفوع حالياً</span>
                        <strong id="modalPaidFee" style="color:#059669;">$0.00</strong>
                    </div>
                    <div>
                        <span>المتبقي المستحق</span>
                        <strong id="modalRemainingFee" style="color:#dc2626;">$0.00</strong>
                    </div>
                </div>

                <form id="receivePaymentForm" onsubmit="handleSavePayment(event)">
                    <input type="hidden" id="formParentId" name="parent_id">
                    <input type="hidden" id="formContractId" name="contract_id">

                    <div class="pay-form-grid">
                        <div class="pay-form-group">
                            <label>شهر الدفع</label>
                            <input type="month" id="formPaymentMonth" name="payment_month" value="<?= htmlspecialchars($selected_month) ?>" onchange="reloadModalPaymentData()" required>
                        </div>
                        <div class="pay-form-group">
                            <label>المبلغ المستلم ($)</label>
                            <input type="number" step="0.01" min="0.01" id="formAmount" name="amount" placeholder="0.00" required>
                            <small class="pay-hint" id="amountLimitHint"></small>
                        </div>
                        <div class="pay-form-group">
                            <label>طريقة الدفع</label>
                            <select id="formPaymentMethod" name="payment_method" required>
                                <option value="Cash">نقداً (Cash)</option>
                                <option value="EVC Plus">EVC Plus</option>
                                <option value="eDahab">eDahab</option>
                                <option value="Bank Transfer">تحويل بنكي</option>
                            </select>
                        </div>
                        <div class="pay-form-group">
                            <label>رقم المرجع / الحوالة (اختياري)</label>
                            <input type="text" id="formRefNo" name="reference_number" placeholder="Ref #12345">
                        </div>
                        <div class="pay-form-group full-width">
                            <label>ملاحظات إضافية</label>
                            <textarea id="formNotes" name="notes" placeholder="ملاحظات توضيحية..."></textarea>
                        </div>
                    </div>

                    <button type="submit" class="btn-modal-submit" id="btnSavePayment">
                        <i class="fas fa-check-circle"></i> تأكيد وحفظ الدفعة
                    </button>
                </form>

            </div>
        </div>
    </div>
</div>

<!-- ============================================================================ -->
<!-- MODAL: PAYMENT HISTORY                                                        -->
<!-- ============================================================================ -->
<div class="pay-modal-overlay" id="historyModalOverlay" onclick="closePaymentHistoryModal()">
    <div class="pay-modal-card" onclick="event.stopPropagation()">

        <div class="pay-modal-head">
            <h3><i class="fas fa-history"></i> سجل مدفوعات: <span id="historyParentName"></span></h3>
            <button class="pay-modal-close" onclick="closePaymentHistoryModal()"><i class="fas fa-times"></i></button>
        </div>

        <div class="pay-modal-body">
            <div id="historyTableContainer">
                <table class="hist-table">
                    <thead>
                        <tr>
                            <th>رقم الإيصال</th>
                            <th>الشهر</th>
                            <th>المبلغ</th>
                            <th>الطريقة</th>
                            <th>التاريخ</th>
                        </tr>
                    </thead>
                    <tbody id="historyTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
let currentParentId = null;
let currentMaxAllowed = 0;

function openReceivePaymentModal(parentId) {
    currentParentId = parentId;
    document.getElementById('receivePaymentOverlay').classList.add('active');
    document.getElementById('modalLoading').style.display = 'block';
    document.getElementById('modalContent').style.display = 'none';
    document.body.style.overflow = 'hidden';
    loadModalPaymentData();
}

async function loadModalPaymentData() {
    const month = document.getElementById('formPaymentMonth').value;
    try {
        const res = await fetch(`payments.php?action=get_payment_details&parent_id=${currentParentId}&month=${month}`).then(r => r.json());
        if (res.success) {
            const d = res.data;
            document.getElementById('formParentId').value   = d.parent_id;
            document.getElementById('formContractId').value = d.contract_id;
            document.getElementById('modalParentName').innerText  = d.full_name;
            document.getElementById('modalParentCode').innerText  = d.parent_code;
            document.getElementById('modalParentPhone').innerText = d.phone;
            document.getElementById('modalStudentsList').innerText = 'الطلاب: ' + (d.students.join(', ') || 'لا يوجد');
            document.getElementById('modalEduFee').innerText    = '$' + d.education_fee.toFixed(2);
            document.getElementById('modalTransFee').innerText  = '$' + d.transport_fee.toFixed(2);
            document.getElementById('modalLunchFee').innerText  = '$' + d.lunch_fee.toFixed(2);
            document.getElementById('modalTotalFee').innerText  = '$' + d.total_fee.toFixed(2);
            document.getElementById('modalPaidFee').innerText   = '$' + d.paid_amount.toFixed(2);
            document.getElementById('modalRemainingFee').innerText = '$' + d.remaining.toFixed(2);
            currentMaxAllowed = d.remaining;
            const amtInput = document.getElementById('formAmount');
            amtInput.max = currentMaxAllowed;
            amtInput.value = currentMaxAllowed > 0 ? currentMaxAllowed : '';
            document.getElementById('amountLimitHint').innerText = `الحد الأقصى: $${currentMaxAllowed.toFixed(2)}`;
            document.getElementById('modalLoading').style.display = 'none';
            document.getElementById('modalContent').style.display = 'block';
        } else { alert(res.message); closeReceivePaymentModal(); }
    } catch(e) { alert('خطأ في تحميل البيانات.'); closeReceivePaymentModal(); }
}

function reloadModalPaymentData() { if(currentParentId) loadModalPaymentData(); }

function closeReceivePaymentModal() {
    document.getElementById('receivePaymentOverlay').classList.remove('active');
    document.getElementById('receivePaymentForm').reset();
    document.body.style.overflow = '';
}

async function handleSavePayment(e) {
    e.preventDefault();
    const amount = parseFloat(document.getElementById('formAmount').value);
    if(amount > currentMaxAllowed){ alert(`لا يمكنك إدخال مبلغ أكبر من المتبقي ($${currentMaxAllowed.toFixed(2)}).`); return; }
    const btn = document.getElementById('btnSavePayment');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الحفظ...';
    try {
        const res = await fetch('payments.php?action=save_payment', { method:'POST', body:new FormData(document.getElementById('receivePaymentForm')) }).then(r => r.json());
        if(res.success){ alert(`${res.message}\nرقم الإيصال: ${res.receipt_number}`); closeReceivePaymentModal(); window.location.reload(); }
        else { alert(res.message); }
    } catch(e){ alert('تعذر حفظ العملية.'); }
    finally { btn.disabled=false; btn.innerHTML='<i class="fas fa-check-circle"></i> تأكيد وحفظ الدفعة'; }
}

async function openPaymentHistoryModal(parentId, parentName) {
    document.getElementById('historyParentName').innerText = parentName;
    document.getElementById('historyModalOverlay').classList.add('active');
    document.body.style.overflow = 'hidden';
    const tbody = document.getElementById('historyTableBody');
    tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:20px;"><i class="fas fa-spinner fa-spin"></i> جاري التحميل...</td></tr>';
    try {
        const res = await fetch(`payments.php?action=get_payment_history&parent_id=${parentId}`).then(r => r.json());
        if(res.success && res.data.length > 0){
            tbody.innerHTML = res.data.map(p => `
                <tr>
                    <td><strong>${p.receipt_number}</strong></td>
                    <td>${p.payment_month}</td>
                    <td class="amount-paid">$${parseFloat(p.amount).toFixed(2)}</td>
                    <td>${p.payment_method}</td>
                    <td>${p.payment_date}</td>
                </tr>
            `).join('');
        } else {
            tbody.innerHTML = '<tr><td colspan="5"><div class="empty-state-modal"><i class="fas fa-receipt"></i><p>لا توجد عمليات دفع مسجلة</p></div></td></tr>';
        }
    } catch(e){ tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:#dc2626;">خطأ في استرجاع السجل.</td></tr>'; }
}

function closePaymentHistoryModal() {
    document.getElementById('historyModalOverlay').classList.remove('active');
    document.body.style.overflow = '';
}
</script>
</body>
</html>