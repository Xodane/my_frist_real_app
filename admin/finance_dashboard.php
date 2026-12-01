<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
require_once('../db.php');

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}
if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$today_income = $monthly_income = $today_expenses = $monthly_expenses = $outstanding_balance = 0;
$recent_payments = $recent_expenses = [];
$error_message = '';

try {
    // Today's / Monthly income
    $today_income = (float) $conn->query("
        SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date = CURDATE() AND status = 'completed'
    ")->fetchColumn();

    $monthly_income = (float) $conn->query("
        SELECT COALESCE(SUM(amount),0) FROM payments
        WHERE YEAR(payment_date) = YEAR(CURDATE()) AND MONTH(payment_date) = MONTH(CURDATE()) AND status = 'completed'
    ")->fetchColumn();

    // Today's / Monthly expenses
    $today_expenses = (float) $conn->query("
        SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date = CURDATE()
    ")->fetchColumn();

    $monthly_expenses = (float) $conn->query("
        SELECT COALESCE(SUM(amount),0) FROM expenses
        WHERE YEAR(expense_date) = YEAR(CURDATE()) AND MONTH(expense_date) = MONTH(CURDATE())
    ")->fetchColumn();

    // Outstanding balance: sum of (total_fee - paid this month) across all active parents/contracts
        $current_month = date('Y-m');
        $stmt = $conn->prepare("
            SELECT c.total_fee, COALESCE(SUM(p.amount),0) AS paid
            FROM contracts c
            INNER JOIN parents par ON par.id = c.parent_id
            LEFT JOIN payments p ON p.contract_id = c.id 
                AND (p.payment_month = ? OR DATE_FORMAT(p.payment_date, '%Y-%m') = ?) 
                AND p.status = 'completed'
            WHERE par.status = 'active'
            GROUP BY c.id, c.total_fee
        ");
        $stmt->execute([$current_month, $current_month]);
    /*$stmt->execute([$current_month]);*/
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $outstanding_balance += max(0, $row['total_fee'] - $row['paid']);
    }

    // Recent payments
    $recent_payments = $conn->query("
        SELECT pay.receipt_number, pay.amount, pay.payment_date, pay.payment_method, p.full_name AS parent_name
        FROM payments pay
        INNER JOIN parents p ON p.id = pay.parent_id
        ORDER BY pay.id DESC LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Recent expenses
    $recent_expenses = $conn->query("
        SELECT category, amount, expense_date, description
        FROM expenses
        ORDER BY id DESC LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('[admin/finance_dashboard.php] ' . $e->getMessage());
    $error_message = "خطأ في قاعدة البيانات";
}

$net_balance = $monthly_income - $monthly_expenses;

function fin_money($n) { return number_format($n, 2); }
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>لوحة التحكم المالية - معهد الخليل</title>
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
        <h2><i class="fas fa-sack-dollar"></i> لوحة التحكم المالية</h2>
        <div class="header-right">
            <div class="profile">
                <i class="fas fa-user"></i>
                <span><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span>
            </div>
        </div>
    </header>

    <?php if ($error_message): ?>
        <div class="fin-alert fin-alert-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?></div>
    <?php else: ?>

        <!-- STATS -->
        <div class="fin-stats">
            <div class="fin-stat-card income">
                <div class="fin-stat-icon"><i class="fas fa-coins"></i></div>
                <div><h3>$<?= fin_money($today_income) ?></h3><p>دخل اليوم</p></div>
            </div>
            <div class="fin-stat-card income">
                <div class="fin-stat-icon"><i class="fas fa-money-bill-trend-up"></i></div>
                <div><h3>$<?= fin_money($monthly_income) ?></h3><p>دخل هذا الشهر</p></div>
            </div>
            <div class="fin-stat-card outstanding">
                <div class="fin-stat-icon"><i class="fas fa-triangle-exclamation"></i></div>
                <div><h3>$<?= fin_money($outstanding_balance) ?></h3><p>الرصيد المتبقي (المستحقات)</p></div>
            </div>
            <div class="fin-stat-card expense">
                <div class="fin-stat-icon"><i class="fas fa-receipt"></i></div>
                <div><h3>$<?= fin_money($today_expenses) ?></h3><p>مصروفات اليوم</p></div>
            </div>
            <div class="fin-stat-card expense">
                <div class="fin-stat-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                <div><h3>$<?= fin_money($monthly_expenses) ?></h3><p>مصروفات هذا الشهر</p></div>
            </div>
            <div class="fin-stat-card <?= $net_balance >= 0 ? 'income' : 'expense' ?>">
                <div class="fin-stat-icon"><i class="fas fa-scale-balanced"></i></div>
                <div><h3>$<?= fin_money($net_balance) ?></h3><p>الرصيد الصافي (الشهر)</p></div>
            </div>
        </div>

        <div class="fin-quick-links">
            <a href="payments.php" class="secondary"><i class="fas fa-list"></i> عرض كل المدفوعات</a>
        </div>

        <!-- RECENT SECTIONS -->
        <div class="fin-layout">
            <div class="fin-panel">
                <h3 class="fin-card-title"><i class="fas fa-money-check-dollar"></i> آخر المدفوعات</h3>
                <?php if (empty($recent_payments)): ?>
                    <p class="fin-empty">لا توجد مدفوعات مسجلة بعد. <a href="payments.php">استلم أول دفعة</a></p>
                <?php else: ?>
                    <div class="fin-table-wrap">
                        <table class="fin-table">
                            <thead><tr><th>الإيصال</th><th>ولي الأمر</th><th>المبلغ</th><th>التاريخ</th></tr></thead>
                            <tbody>
                                <?php foreach ($recent_payments as $p): ?>
                                <tr>
                                    <td><?= htmlspecialchars($p['receipt_number']) ?></td>
                                    <td><?= htmlspecialchars($p['parent_name']) ?></td>
                                    <td class="fin-amount-in">$<?= fin_money($p['amount']) ?></td>
                                    <td><?= htmlspecialchars($p['payment_date']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="fin-panel">
                <h3 class="fin-card-title"><i class="fas fa-file-invoice"></i> آخر المصروفات</h3>
                <?php if (empty($recent_expenses)): ?>
                    <p class="fin-empty">لا توجد مصروفات مسجلة بعد.</p>
                <?php else: ?>
                    <div class="fin-table-wrap">
                        <table class="fin-table">
                            <thead><tr><th>الفئة</th><th>المبلغ</th><th>التاريخ</th></tr></thead>
                            <tbody>
                                <?php foreach ($recent_expenses as $ex): ?>
                                <tr>
                                    <td><?= htmlspecialchars($ex['category']) ?></td>
                                    <td class="fin-amount-out">$<?= fin_money($ex['amount']) ?></td>
                                    <td><?= htmlspecialchars($ex['expense_date']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php endif; ?>
</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>