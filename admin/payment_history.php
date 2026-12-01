<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
require_once('../db.php');

if (!isset($_SESSION['user_id']) || (($_SESSION['role'] ?? '') !== 'admin')) {
    header("Location: ../login.php");
    exit();
}

$filter_period = $_GET['period'] ?? 'monthly';
$search = trim($_GET['q'] ?? '');

$where_clauses = ["p.status = 'completed'"];
$params = [];

if ($filter_period === 'today') {
    $where_clauses[] = "DATE(p.payment_date) = CURDATE()";
} elseif ($filter_period === 'weekly') {
    $where_clauses[] = "YEARWEEK(p.payment_date, 1) = YEARWEEK(CURDATE(), 1)";
} elseif ($filter_period === 'monthly') {
    $where_clauses[] = "p.payment_month = DATE_FORMAT(NOW(), '%Y-%m')";
} elseif ($filter_period === 'yearly') {
    $where_clauses[] = "YEAR(p.payment_date) = YEAR(CURDATE())";
}

if (!empty($search)) {
    $where_clauses[] = "(p.receipt_number LIKE ? OR pr.full_name LIKE ? OR pr.parent_code LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
}

$where_sql = implode(' AND ', $where_clauses);

try {
    $stmt = $conn->prepare("
        SELECT p.*, pr.full_name AS parent_name, pr.parent_code, pr.phone
        FROM payments p
        INNER JOIN parents pr ON pr.id = p.parent_id
        WHERE $where_sql
        ORDER BY p.id DESC
    ");
    $stmt->execute($params);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $payments = [];
}

function fmt($n) { return number_format((float)$n, 2); }
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سجل المدفوعات - معهد الخليل</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/finance.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content fin-page">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2><i class="fas fa-clock-rotate-left"></i> سجل العمليات المالية</h2>
        <div class="profile">
                <i class="fas fa-user"></i>
                <span><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span>
            </div>
    </header>

    <div class="fin-list-toolbar">
        <div class="fin-filter-tabs">
            <a href="?period=today" class="fin-tab <?= $filter_period==='today'?'active':'' ?>">اليوم</a>
            <a href="?period=weekly" class="fin-tab <?= $filter_period==='weekly'?'active':'' ?>">هذا الأسبوع</a>
            <a href="?period=monthly" class="fin-tab <?= $filter_period==='monthly'?'active':'' ?>">هذا الشهر</a>
            <a href="?period=yearly" class="fin-tab <?= $filter_period==='yearly'?'active':'' ?>">هذه السنة</a>
            <a href="?period=all" class="fin-tab <?= $filter_period==='all'?'active':'' ?>">الكل</a>
        </div>
        <form method="GET" class="fin-list-search">
            <i class="fas fa-search"></i>
            <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="بحث برقم الإيصال أو ولي الأمر...">
            <input type="hidden" name="period" value="<?= htmlspecialchars($filter_period) ?>">
        </form>
    </div>

    <div class="fin-card">
        <div class="fin-table-wrap">
            <table class="fin-table">
                <thead>
                    <tr>
                        <th>الإيصال</th>
                        <th>ولي الأمر</th>
                        <th>الشهر المستهدف</th>
                        <th>المبلغ</th>
                        <th>الطريقة</th>
                        <th>التاريخ</th>
                        <th>بواسطة</th>
                        <th>إجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr><td colspan="8" class="fin-empty">لا توجد عمليات دفع مسجلة ضمن هذا النطاق.</td></tr>
                    <?php else: foreach ($payments as $p): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($p['receipt_number']) ?></strong></td>
                            <td><?= htmlspecialchars($p['parent_name']) ?> <small>(<?= htmlspecialchars($p['parent_code']) ?>)</small></td>
                            <td><?= htmlspecialchars($p['payment_month']) ?></td>
                            <td class="fin-amount-in">$<?= fmt($p['amount']) ?></td>
                            <td><span class="fin-chip" style="font-size:11px;"><?= htmlspecialchars($p['payment_method']) ?></span></td>
                            <td><?= date('Y-m-d H:i', strtotime($p['payment_date'])) ?></td>
                            <td><?= htmlspecialchars($p['recorded_by']) ?></td>
                            <td>
                                <a href="print_receipt.php?receipt=<?= urlencode($p['receipt_number']) ?>" target="_blank" class="fin-icon-btn view" title="طباعة الإيصال">
                                    <i class="fas fa-print"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>