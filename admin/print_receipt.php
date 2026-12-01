<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
require_once('../db.php');

if (!isset($_SESSION['user_id']) || (($_SESSION['role'] ?? '') !== 'admin')) {
    header("Location: ../login.php");
    exit();
}

$receipt = trim($_GET['receipt'] ?? '');

if ($receipt === '') {
    http_response_code(400);
    die('رقم الإيصال غير صالح');
}

try {
    $stmt = $conn->prepare("
        SELECT p.receipt_number, p.amount, p.payment_method, p.reference_number,
               p.payment_month, p.payment_date, p.notes, p.recorded_by,
               pr.full_name AS parent_name, pr.parent_code, pr.phone,
               c.total_fee
        FROM payments p
        INNER JOIN parents pr ON pr.id = p.parent_id
        LEFT JOIN contracts c ON c.id = p.contract_id
        WHERE p.receipt_number = ? AND p.status = 'completed'
        LIMIT 1
    ");
    $stmt->execute([$receipt]);
    $pay = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('[admin/print_receipt.php] ' . $e->getMessage());
    $pay = null;
}

if (!$pay) {
    http_response_code(404);
    die('الإيصال غير موجود');
}

/* Xogta machadka — settings table (haddii ay jirto) */
$inst = ['madrasa_name' => 'معهد الخليل', 'phone_number' => '', 'address' => '', 'currency' => '$'];
try {
    $rows = $conn->query("SELECT setting_key, setting_value FROM settings")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        if (array_key_exists($r['setting_key'], $inst) && $r['setting_value'] !== '') {
            $inst[$r['setting_key']] = $r['setting_value'];
        }
    }
} catch (PDOException $e) {
    error_log('[admin/print_receipt.php] ' . $e->getMessage());
}

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function money($n) { return number_format((float)$n, 2); }
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إيصال دفع <?= h($pay['receipt_number']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Cairo', sans-serif;
            background: #f1f5f9;
            margin: 0;
            padding: 24px;
            color: #0f172a;
        }
        .receipt {
            max-width: 720px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 32px;
        }
        .rc-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #0f766e;
            padding-bottom: 18px;
            margin-bottom: 22px;
        }
        .rc-inst h1 { margin: 0 0 6px; font-size: 22px; color: #0f766e; }
        .rc-inst p  { margin: 2px 0; font-size: 13px; color: #64748b; }
        .rc-meta { text-align: left; }
        .rc-meta .rc-no {
            font-size: 15px;
            font-weight: 700;
            background: #ecfdf5;
            color: #047857;
            padding: 6px 12px;
            border-radius: 6px;
            display: inline-block;
        }
        .rc-meta p { margin: 8px 0 0; font-size: 13px; color: #64748b; }
        .rc-title {
            text-align: center;
            font-size: 18px;
            font-weight: 700;
            margin: 0 0 22px;
        }
        table { width: 100%; border-collapse: collapse; }
        th, td {
            padding: 11px 14px;
            border: 1px solid #e2e8f0;
            font-size: 14px;
            text-align: right;
        }
        th { background: #f8fafc; font-weight: 600; width: 38%; color: #475569; }
        .rc-total td {
            background: #ecfdf5;
            font-weight: 800;
            font-size: 17px;
            color: #047857;
        }
        .rc-sign {
            display: flex;
            justify-content: space-between;
            margin-top: 48px;
            font-size: 13px;
            color: #64748b;
        }
        .rc-sign div { text-align: center; }
        .rc-line { border-top: 1px solid #94a3b8; margin-top: 38px; padding-top: 6px; min-width: 170px; }
        .rc-actions { max-width: 720px; margin: 0 auto 16px; text-align: left; }
        .rc-btn {
            font-family: 'Cairo', sans-serif;
            border: none;
            background: #0f766e;
            color: #fff;
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }
        .rc-btn.ghost { background: #e2e8f0; color: #334155; }
        @media print {
            body { background: #fff; padding: 0; }
            .rc-actions { display: none; }
            .receipt { border: none; border-radius: 0; max-width: 100%; }
        }
    </style>
</head>
<body>

<div class="rc-actions">
    <button class="rc-btn" onclick="window.print()">طباعة</button>
    <button class="rc-btn ghost" onclick="window.close()">إغلاق</button>
</div>

<div class="receipt">

    <div class="rc-head">
        <div class="rc-inst">
            <h1><?= h($inst['madrasa_name']) ?></h1>
            <?php if ($inst['address'] !== ''): ?><p><?= h($inst['address']) ?></p><?php endif; ?>
            <?php if ($inst['phone_number'] !== ''): ?><p><?= h($inst['phone_number']) ?></p><?php endif; ?>
        </div>
        <div class="rc-meta">
            <span class="rc-no"><?= h($pay['receipt_number']) ?></span>
            <p><?= date('Y-m-d H:i', strtotime($pay['payment_date'])) ?></p>
        </div>
    </div>

    <p class="rc-title">إيصال استلام دفعة</p>

    <table>
        <tr>
            <th>ولي الأمر</th>
            <td><?= h($pay['parent_name']) ?> (<?= h($pay['parent_code']) ?>)</td>
        </tr>
        <tr>
            <th>رقم الهاتف</th>
            <td><?= h($pay['phone'] ?: '—') ?></td>
        </tr>
        <tr>
            <th>عن شهر</th>
            <td><?= h($pay['payment_month']) ?></td>
        </tr>
        <tr>
            <th>طريقة الدفع</th>
            <td><?= h($pay['payment_method']) ?></td>
        </tr>
        <?php if (!empty($pay['reference_number'])): ?>
        <tr>
            <th>الرقم المرجعي</th>
            <td><?= h($pay['reference_number']) ?></td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($pay['total_fee'])): ?>
        <tr>
            <th>إجمالي العقد الشهري</th>
            <td><?= money($pay['total_fee']) ?> <?= h($inst['currency']) ?></td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($pay['notes'])): ?>
        <tr>
            <th>ملاحظات</th>
            <td><?= h($pay['notes']) ?></td>
        </tr>
        <?php endif; ?>
        <tr class="rc-total">
            <th>المبلغ المستلم</th>
            <td><?= money($pay['amount']) ?> <?= h($inst['currency']) ?></td>
        </tr>
    </table>

    <div class="rc-sign">
        <div>
            <div class="rc-line">توقيع المستلم</div>
            <?= h($pay['recorded_by']) ?>
        </div>
        <div>
            <div class="rc-line">توقيع ولي الأمر</div>
        </div>
    </div>

</div>

</body>
</html>
