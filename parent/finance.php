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

$contract = null;
$payments = [];
try {
    $c = $conn->prepare("SELECT * FROM contracts WHERE parent_id = ? LIMIT 1");
    $c->execute([$parent_id]);
    $contract = $c->fetch(PDO::FETCH_ASSOC) ?: null;

    $p = $conn->prepare("SELECT * FROM payments WHERE parent_id = ? ORDER BY payment_date DESC, id DESC");
    $p->execute([$parent_id]);
    $payments = $p->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { /* silently ignore */ }

$current_month = date('Y-m');
$paid_this_month = false;
$total_paid_all_time = 0;
foreach ($payments as $pay) {
    if ($pay['status'] === 'completed') {
        $total_paid_all_time += (float) $pay['amount'];
        if ($pay['payment_month'] === $current_month) {
            $paid_this_month = true;
        }
    }
}

$ar_months = [1=>'يناير',2=>'فبراير',3=>'مارس',4=>'أبريل',5=>'مايو',6=>'يونيو',7=>'يوليو',8=>'أغسطس',9=>'سبتمبر',10=>'أكتوبر',11=>'نوفمبر',12=>'ديسمبر'];

function par_month_label($ym, $ar_months) {
    [$y, $m] = explode('-', $ym);
    return ($ar_months[(int)$m] ?? $m) . ' ' . $y;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>الرسوم والمدفوعات | Alkhalil System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="../assets/css/parent-portal.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>

<?php include('../includes/sidebar_parent.php'); ?>

<div class="main-content par-page">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>الرسوم والمدفوعات</h2>
        <div class="header-right">
            <div class="profile"><i class="fas fa-user"></i><span><?= htmlspecialchars($_SESSION['username']) ?></span></div>
        </div>
    </header>

    <?php if (!$contract): ?>
        <div class="par-card"><div class="par-empty"><i class="fas fa-file-circle-xmark"></i>لا يوجد عقد مالي مسجل لحسابك حالياً.</div></div>
    <?php else: ?>

        <section class="par-stats">
            <div class="par-stat-card <?= $paid_this_month ? 'green' : 'red' ?>">
                <div class="par-stat-icon"><i class="fas <?= $paid_this_month ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i></div>
                <div><h3><?= $paid_this_month ? 'تم الدفع' : 'لم يتم الدفع' ?></h3><p>رسوم شهر <?= $ar_months[intval(date('n'))] ?></p></div>
            </div>
            <div class="par-stat-card blue">
                <div class="par-stat-icon"><i class="fas fa-sack-dollar"></i></div>
                <div><h3>$<?= number_format($total_paid_all_time, 2) ?></h3><p>إجمالي المدفوع (كل الوقت)</p></div>
            </div>
            <div class="par-stat-card gold">
                <div class="par-stat-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                <div><h3>$<?= number_format($contract['total_fee'] ?? 0, 2) ?></h3><p>الرسوم الشهرية</p></div>
            </div>
        </section>

        <!-- تفاصيل العقد -->
        <div class="par-card">
            <h3><i class="fas fa-file-contract" style="color:var(--par-blue)"></i> تفاصيل العقد المالي</h3>
            <div class="par-fee-grid">
                <div class="par-fee-box">
                    <div class="lbl">رسوم التعليم</div>
                    <div class="val">$<?= number_format($contract['education_fee'] ?? 0, 2) ?></div>
                </div>
                <div class="par-fee-box">
                    <div class="lbl">رسوم النقل</div>
                    <div class="val">$<?= number_format($contract['transport_fee'] ?? 0, 2) ?></div>
                </div>
                <div class="par-fee-box">
                    <div class="lbl">رسوم الغداء</div>
                    <div class="val">$<?= number_format($contract['lunch_fee'] ?? 0, 2) ?></div>
                </div>
                <div class="par-fee-box total">
                    <div class="lbl">الإجمالي الشهري</div>
                    <div class="val">$<?= number_format($contract['total_fee'] ?? 0, 2) ?></div>
                </div>
            </div>
            <?php if (!empty($contract['start_date'])): ?>
                <p style="margin-top:14px;font-size:12.5px;color:#64748b;">
                    <i class="fas fa-calendar-day"></i> تاريخ بداية العقد: <?= htmlspecialchars($contract['start_date']) ?>
                </p>
            <?php endif; ?>
        </div>

        <!-- سجل المدفوعات -->
        <div class="par-card">
            <h3><i class="fas fa-receipt" style="color:var(--par-green)"></i> سجل المدفوعات</h3>
            <?php if (empty($payments)): ?>
                <div class="par-empty"><i class="fas fa-receipt"></i>لا توجد مدفوعات مسجلة بعد.</div>
            <?php else: ?>
                <table class="par-table">
                    <thead>
                        <tr><th>رقم الإيصال</th><th>الشهر</th><th>المبلغ</th><th>طريقة الدفع</th><th>تاريخ الدفع</th><th>الحالة</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $pay): ?>
                        <tr>
                            <td><?= htmlspecialchars($pay['receipt_number']) ?></td>
                            <td><?= par_month_label($pay['payment_month'], $ar_months) ?></td>
                            <td><strong>$<?= number_format($pay['amount'], 2) ?></strong></td>
                            <td><?= htmlspecialchars($pay['payment_method']) ?></td>
                            <td><?= htmlspecialchars($pay['payment_date']) ?></td>
                            <td>
                                <span class="par-badge <?= $pay['status'] === 'completed' ? 'paid' : 'unpaid' ?>">
                                    <?= $pay['status'] === 'completed' ? 'مكتمل' : 'مسترجع' ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="par-card" style="background:#f9fafb;box-shadow:none;">
            <p style="font-size:12.5px;color:#64748b;text-align:center;">
                <i class="fas fa-circle-info"></i>
                هذه الصفحة للعرض فقط. لتسديد الرسوم، يرجى التواصل مع إدارة المعهد مباشرة.
            </p>
        </div>

    <?php endif; ?>

</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>
