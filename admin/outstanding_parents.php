<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
require_once('../db.php');

if (!isset($_SESSION['user_id']) || (($_SESSION['role'] ?? '') !== 'admin')) {
    header("Location: ../login.php");
    exit();
}

$current_month = date('Y-m');

try {
    // SQL Query: KALIYA WUXUU SOO QAADAYAA WAALIDKA PARENTS.STATUS = 'ACTIVE' YAHAY
    $stmt = $conn->prepare("
        SELECT 
            p.id, 
            p.parent_code, 
            p.full_name, 
            p.phone,
            c.total_fee,
            COALESCE(SUM(pay.amount), 0) AS paid_amount,
            MAX(pay.payment_date) AS last_payment_date
        FROM parents p
        INNER JOIN contracts c ON c.parent_id = p.id
        LEFT JOIN payments pay ON pay.parent_id = p.id 
             AND (pay.payment_month = ? OR DATE_FORMAT(pay.payment_date, '%Y-%m') = ?)
             AND pay.status = 'completed'
        WHERE p.status = 'active'
        GROUP BY p.id, p.parent_code, p.full_name, p.phone, c.total_fee
        HAVING (c.total_fee - COALESCE(SUM(pay.amount), 0)) > 0
        ORDER BY (c.total_fee - COALESCE(SUM(pay.amount), 0)) DESC
    ");
    
    $stmt->execute([$current_month, $current_month]);
    $outstanding_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('[admin/outstanding_parents.php] ' . $e->getMessage());
    die("Database Error");
}

function fmt($n) { return number_format((float)$n, 2); }
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>أولياء الأمور المتأخرين - معهد الخليل</title>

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
        <h2><i class="fas fa-user-clock"></i> قائمة المتأخرات المادية (الشهر الحالي)</h2>
        <div style="display:flex;align-items:center;gap:14px;">
            <button type="button" class="btn-notify-trigger" onclick="openNotifyModal({
                    bulkType: 'finance',
                    title: 'إشعار جماعي بالمتأخرات المالية',
                    countLabel: 'كل أولياء الأمور الذين عليهم متأخرات هذا الشهر',
                    logType: 'finance_bulk',
                    defaultMessage: 'عزيزي {parent_name}، نود تذكيركم بأن رسوم هذا الشهر لم تسدد بعد. الرسوم الكلية: {amount}$ — المتبقي: {balance}$. نرجو التسديد في أقرب وقت. شكراً.'
                })">
                <i class="fas fa-bell"></i> إشعار جماعي للمتأخرين
            </button>
            <div class="profile">
                <i class="fas fa-user"></i>
                <span><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span>
            </div>
        </div>
    </header>

    <div class="fin-card">
        <div class="fin-table-wrap">
            <table class="fin-table">
                <thead>
                    <tr>
                        <th>ولي الأمر</th>
                        <th>الهاتف</th>
                        <th>الرسوم الكلية</th>
                        <th>المدفوع</th>
                        <th>المتبقي المستحق</th>
                        <th>آخر دفعة</th>
                        <th>الحالة</th>
                        <th>إجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($outstanding_list)): ?>
                        <tr><td colspan="8" class="fin-empty">🎉 ممتاز! لا يوجد أولياء أمور عليهم متأخرات مالية لهذا الشهر.</td></tr>
                    <?php else: foreach ($outstanding_list as $o):
                        $remaining = $o['total_fee'] - $o['paid_amount'];
                        $status_badge = $o['paid_amount'] > 0 ? '<span class="fin-status-badge partial">🟡 جزئي</span>' : '<span class="fin-status-badge unpaid">🔴 غير مدفوع</span>';
                    ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($o['full_name']) ?></strong> <br><small><?= htmlspecialchars($o['parent_code']) ?></small></td>
                            <td><?= htmlspecialchars($o['phone']) ?></td>
                            <td>$<?= fmt($o['total_fee']) ?></td>
                            <td class="fin-amount-in">$<?= fmt($o['paid_amount']) ?></td>
                            <td class="fin-amount-out">$<?= fmt($remaining) ?></td>
                            <td><?= $o['last_payment_date'] ? date('Y-m-d', strtotime($o['last_payment_date'])) : 'لم يدفع بعد' ?></td>
                            <td><?= $status_badge ?></td>
                            <td class="fin-actions">
                                <a href="payments.php?parent_id=<?= $o['id'] ?>" class="fin-icon-btn receive" title="استلام دفعة">
                                    <i class="fas fa-hand-holding-dollar"></i>
                                </a>
                                <button type="button" class="btn-notify-trigger small" title="إرسال إشعار لهذا الولي"
                                    onclick='openNotifyModal({
                                        parentIds: [<?= (int)$o["id"] ?>],
                                        title: "إشعار مالي — <?= htmlspecialchars(addslashes($o["full_name"])) ?>",
                                        logType: "finance_individual",
                                        defaultMessage: "عزيزي {parent_name}، نود تذكيركم بأن المبلغ المتبقي عليكم هذا الشهر هو <?= fmt($remaining) ?>$. نرجو التسديد في أقرب وقت. شكراً."
                                    })'>
                                    <i class="fas fa-bell"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php $notify_comm_path = 'communication.php'; include('../includes/notify_modal.php'); ?>

<script src="../assets/js/dashboard.js"></script>
<script src="../assets/js/notify-widget.js"></script>
</body>
</html>