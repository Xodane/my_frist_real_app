<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
require_once('../db.php');

if (!isset($_SESSION['user_id']) || (($_SESSION['role'] ?? '') !== 'admin')) {
    header("Location: ../login.php");
    exit();
}

$selected_month = $_GET['month'] ?? date('Y-m');

try {
    // Total Income for Month
    $stmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payment_month = ? AND status = 'completed'");
    $stmt->execute([$selected_month]);
    $total_income = (float) $stmt->fetchColumn();

    // Total Expenses for Month
    $stmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE DATE_FORMAT(expense_date, '%Y-%m') = ?");
    $stmt->execute([$selected_month]);
    $total_expense = (float) $stmt->fetchColumn();

    $net_balance = $total_income - $total_expense;

    // Income breakdown by Payment Method
    $stmt = $conn->prepare("
        SELECT payment_method, SUM(amount) AS total
        FROM payments WHERE payment_month = ? AND status = 'completed'
        GROUP BY payment_method
    ");
    $stmt->execute([$selected_month]);
    $income_by_method = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Expense breakdown by Category
    $stmt = $conn->prepare("
        SELECT category, SUM(amount) AS total
        FROM expenses WHERE DATE_FORMAT(expense_date, '%Y-%m') = ?
        GROUP BY category
    ");
    $stmt->execute([$selected_month]);
    $expense_by_cat = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $total_income = $total_expense = $net_balance = 0;
}

function fmt($n) { return number_format((float)$n, 2); }
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقرير المالي - معهد الخليل</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/finance.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        @media print {
            .topbar, .sidebar, .fin-quick-links, .fin-list-toolbar, button { display: none !important; }
            .main-content { margin-right: 0 !important; width: 100% !important; padding: 0 !important; }
        }
    </style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content fin-page">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2><i class="fas fa-chart-pie"></i> التقارير المالية التفصيلية</h2>
        <div class="profile">
                <i class="fas fa-user"></i>
                <span><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span>
            </div>
    </header>

    <div class="fin-list-toolbar">
        <form method="GET" style="display:flex; gap:10px; align-items:center;">
            <label style="font-weight:700;">اختر الشهر:</label>
            <input type="month" name="month" value="<?= htmlspecialchars($selected_month) ?>" style="padding:8px 12px; border-radius:8px; border:1px solid #ccc;">
            <button type="submit" class="fin-tab active"><i class="fas fa-filter"></i> عرض التقرير</button>
        </form>
        <button onclick="window.print()" class="fin-btn-save" style="padding:8px 18px; font-size:13px;">
            <i class="fas fa-print"></i> طباعة التقرير (Print / PDF)
        </button>
    </div>

    <!-- SUMMARY CARDS -->
    <div class="fin-stats" style="margin-bottom:20px;">
        <div class="fin-stat-card income">
            <div class="fin-stat-icon"><i class="fas fa-arrow-up-right-dots"></i></div>
            <div>
                <h3>$<?= fmt($total_income) ?></h3>
                <p>إجمالي الإيرادات لشهر (<?= $selected_month ?>)</p>
            </div>
        </div>
        <div class="fin-stat-card expense">
            <div class="fin-stat-icon"><i class="fas fa-arrow-down-left"></i></div>
            <div>
                <h3>$<?= fmt($total_expense) ?></h3>
                <p>إجمالي المصروفات لشهر (<?= $selected_month ?>)</p>
            </div>
        </div>
        <div class="fin-stat-card <?= $net_balance >= 0 ? 'income' : 'expense' ?>">
            <div class="fin-stat-icon"><i class="fas fa-scale-balanced"></i></div>
            <div>
                <h3>$<?= fmt($net_balance) ?></h3>
                <p>صافي الفائض / العجز</p>
            </div>
        </div>
    </div>

    <!-- BREAKDOWN TABLES -->
    <div class="fin-layout">
        <div class="fin-panel">
            <div class="fin-card-title"><i class="fas fa-wallet"></i> تحليل الإيرادات حسب طريقة الدفع</div>
            <table class="fin-table">
                <thead><tr><th>طريقة الدفع</th><th>الإجمالي المستلم</th></tr></thead>
                <tbody>
                    <?php if (empty($income_by_method)): ?>
                        <tr><td colspan="2" class="fin-empty">لا توجد إيرادات.</td></tr>
                    <?php else: foreach ($income_by_method as $im): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($im['payment_method']) ?></strong></td>
                            <td class="fin-amount-in">$<?= fmt($im['total']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <div class="fin-panel">
            <div class="fin-card-title"><i class="fas fa-tags"></i> تحليل المصروفات حسب التصنيف</div>
            <table class="fin-table">
                <thead><tr><th>تصنيف المصروف</th><th>الإجمالي المُنفق</th></tr></thead>
                <tbody>
                    <?php if (empty($expense_by_cat)): ?>
                        <tr><td colspan="2" class="fin-empty">لا توجد مصروفات.</td></tr>
                    <?php else: foreach ($expense_by_cat as $ec): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($ec['category']) ?></strong></td>
                            <td class="fin-amount-out">$<?= fmt($ec['total']) ?></td>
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