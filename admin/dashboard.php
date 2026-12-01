<?php
session_start();

require_once __DIR__ . '/../includes/csrf.php';
require_once('../db.php');
require_once '../includes/auth.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}
if (isset($_SESSION['role']) && $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$error_message = '';

/* ---------------------------------------------------------
   Default values (kept safe even if a query fails)
--------------------------------------------------------- */
$total_students = $total_parents = $total_teachers = $total_classes = 0;
$present_today = $absent_today = $attendance_recorded_today = 0;
$attendance_pct = 0;
$exam_pending = $exam_today = $exam_completed_total = $exam_completed_today = 0;
$monthly_income = $monthly_expenses = $total_income_all = $total_expenses_all = $current_balance = 0;
$new_students_today = $payments_today_count = $payments_today_sum = 0;
$expenses_today_count = $messages_today = 0;
$pending_finance_items = 0;
$outstanding_balance_total = 0;
$pending_messages = 0;
$recent_transfers_count = 0;
$recent_payments = $recent_expenses = $recent_exam_results = $upcoming_exams = [];
$activities = [];
$trend_labels = $trend_income = $trend_expense = [];
$sms_status = 'disabled';
$active_accounts = 0;

try {
    /* ---------- Executive summary totals ---------- */
    $total_students = (int) $conn->query("SELECT COUNT(*) FROM students WHERE status='active'")->fetchColumn();
    $total_parents  = (int) $conn->query("SELECT COUNT(*) FROM parents")->fetchColumn();
    $total_teachers = (int) $conn->query("SELECT COUNT(*) FROM teachers WHERE status='active'")->fetchColumn();
    $total_classes  = (int) $conn->query("SELECT COUNT(*) FROM classes WHERE status='active'")->fetchColumn();

    /* ---------- Attendance today ---------- */
    $present_today = (int) $conn->query("
        SELECT COUNT(DISTINCT student_id) FROM attendance
        WHERE attendance_date = CURDATE() AND status = 'present'
    ")->fetchColumn();

    $absent_today = (int) $conn->query("
        SELECT COUNT(DISTINCT student_id) FROM attendance
        WHERE attendance_date = CURDATE() AND status = 'absent'
    ")->fetchColumn();

    $attendance_recorded_today = (int) $conn->query("
        SELECT COUNT(DISTINCT student_id) FROM attendance WHERE attendance_date = CURDATE()
    ")->fetchColumn();

    $attendance_pct = $total_students > 0 ? round(($present_today / $total_students) * 100, 1) : 0;

    /* ---------- Exams ---------- */
    $exam_pending = (int) $conn->query("SELECT COUNT(*) FROM student_exam_assignments WHERE status='waiting'")->fetchColumn();
    $exam_today   = (int) $conn->query("SELECT COUNT(*) FROM exam_sessions WHERE DATE(created_at) = CURDATE()")->fetchColumn();
    $exam_completed_total = (int) $conn->query("SELECT COUNT(*) FROM exam_student_attempts WHERE status='completed'")->fetchColumn();
    $exam_completed_today = (int) $conn->query("SELECT COUNT(*) FROM exam_student_attempts WHERE status='completed' AND DATE(completed_at) = CURDATE()")->fetchColumn();

    /* ---------- Finance ---------- */
    $monthly_income = (float) $conn->query("
        SELECT COALESCE(SUM(amount),0) FROM payments
        WHERE status='completed' AND YEAR(payment_date)=YEAR(CURDATE()) AND MONTH(payment_date)=MONTH(CURDATE())
    ")->fetchColumn();

    $monthly_expenses = (float) $conn->query("
        SELECT COALESCE(SUM(amount),0) FROM expenses
        WHERE YEAR(expense_date)=YEAR(CURDATE()) AND MONTH(expense_date)=MONTH(CURDATE())
    ")->fetchColumn();

    $total_income_all   = (float) $conn->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='completed'")->fetchColumn();
    $total_expenses_all  = (float) $conn->query("SELECT COALESCE(SUM(amount),0) FROM expenses")->fetchColumn();
    $current_balance     = $total_income_all - $total_expenses_all;

    /* ---------- Today's summary ---------- */
    $new_students_today   = (int) $conn->query("SELECT COUNT(*) FROM students WHERE DATE(created_at)=CURDATE()")->fetchColumn();
    $payments_today_count = (int) $conn->query("SELECT COUNT(*) FROM payments WHERE payment_date=CURDATE()")->fetchColumn();
    $payments_today_sum   = (float) $conn->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date=CURDATE()")->fetchColumn();
    $expenses_today_count = (int) $conn->query("SELECT COUNT(*) FROM expenses WHERE expense_date=CURDATE()")->fetchColumn();
    $messages_today       = (int) $conn->query("SELECT COUNT(*) FROM message_history WHERE DATE(created_at)=CURDATE()")->fetchColumn();

    /* ---------- Pending finance items (unpaid balance this month) ---------- */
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
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $diff = $row['total_fee'] - $row['paid'];
        if ($diff > 0) {
            $pending_finance_items++;
            $outstanding_balance_total += $diff;
        }
    }

    /* ---------- Pending messages (failed sends) ---------- */
    $pending_messages = (int) $conn->query("SELECT COUNT(*) FROM message_history WHERE status='failed'")->fetchColumn();

    /* ---------- Recent transfers (last 7 days — no "pending" state exists in schema) ---------- */
    $recent_transfers_count = (int) $conn->query("
        SELECT COUNT(*) FROM student_transfers WHERE transfer_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    ")->fetchColumn();

    /* ---------- Recent payments ---------- */
    $recent_payments = $conn->query("
        SELECT pay.receipt_number, pay.amount, pay.payment_date, pay.status, pr.full_name AS parent_name
        FROM payments pay
        INNER JOIN parents pr ON pr.id = pay.parent_id
        ORDER BY pay.id DESC LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);

    /* ---------- Recent expenses ---------- */
    $recent_expenses = $conn->query("
        SELECT e.category, e.amount, e.expense_date, u.full_name AS recorded_by_name
        FROM expenses e
        LEFT JOIN users u ON u.id = e.recorded_by
        ORDER BY e.id DESC LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);

    /* ---------- Recent exam results (session/committee workflow) ---------- */
    $recent_exam_results = $conn->query("
        SELECT s.full_name, AVG(ee.final_individual_score) AS percentage,
               CASE WHEN AVG(ee.final_individual_score) >= 50 THEN 'ناجح' ELSE 'راسب' END AS grade
        FROM exam_student_attempts sa
        INNER JOIN students s ON s.id = sa.student_id
        INNER JOIN exam_evaluations ee ON ee.student_attempt_id = sa.id AND ee.status = 'completed'
        WHERE sa.status = 'completed'
        GROUP BY sa.id, s.full_name
        ORDER BY sa.id DESC LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

    /* ---------- Upcoming exams (students waiting in an open session's queue) ---------- */
    $upcoming_exams = $conn->query("
        SELECT et.name AS exam_type, DATE(es.created_at) AS scheduled_date, s.full_name, c.class_name
        FROM student_exam_assignments sea
        INNER JOIN students s ON s.id = sea.student_id
        INNER JOIN exam_sessions es ON es.id = sea.exam_session_id
        LEFT JOIN classes c ON c.id = es.class_id
        LEFT JOIN exam_templates et ON et.id = es.exam_template_id
        WHERE sea.status = 'waiting' AND es.status = 'open'
        ORDER BY sea.queue_position ASC LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

    /* ---------- 6-month income / expense trend ---------- */
    $income_rows = $conn->query("
        SELECT DATE_FORMAT(payment_date,'%Y-%m') ym, SUM(amount) total
        FROM payments
        WHERE status='completed' AND payment_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
        GROUP BY ym
    ")->fetchAll(PDO::FETCH_KEY_PAIR);

    $expense_rows = $conn->query("
        SELECT DATE_FORMAT(expense_date,'%Y-%m') ym, SUM(amount) total
        FROM expenses
        WHERE expense_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
        GROUP BY ym
    ")->fetchAll(PDO::FETCH_KEY_PAIR);

    for ($i = 5; $i >= 0; $i--) {
        $ym = date('Y-m', strtotime("-$i months"));
        $trend_labels[]  = date('M', strtotime($ym . '-01'));
        $trend_income[]  = isset($income_rows[$ym]) ? (float) $income_rows[$ym] : 0;
        $trend_expense[] = isset($expense_rows[$ym]) ? (float) $expense_rows[$ym] : 0;
    }

    /* ---------- System status ---------- */
    $sms_status = $conn->query("SELECT status FROM sms_settings LIMIT 1")->fetchColumn();
    $sms_status = $sms_status ?: 'disabled';
    $active_accounts = (int) $conn->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetchColumn();

    /* ---------- Recent activity timeline (built from real records) ---------- */
    foreach ($conn->query("SELECT created_at, full_name FROM students ORDER BY created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $activities[] = ['time' => $r['created_at'], 'icon' => 'fa-user-plus', 'text' => 'تسجيل طالب جديد: ' . $r['full_name']];
    }
    foreach ($conn->query("
        SELECT pay.created_at, pay.amount, pr.full_name
        FROM payments pay INNER JOIN parents pr ON pr.id = pay.parent_id
        ORDER BY pay.created_at DESC LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $activities[] = ['time' => $r['created_at'], 'icon' => 'fa-money-bill-wave', 'text' => 'دفعة مستلمة من ' . $r['full_name'] . ' - $' . number_format($r['amount'], 2)];
    }
    foreach ($conn->query("SELECT created_at, category, amount FROM expenses ORDER BY created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $activities[] = ['time' => $r['created_at'], 'icon' => 'fa-receipt', 'text' => 'إضافة مصروف: ' . $r['category'] . ' - $' . number_format($r['amount'], 2)];
    }
    foreach ($conn->query("
        SELECT sa.completed_at AS created_at, '' AS grade, s.full_name
        FROM exam_student_attempts sa INNER JOIN students s ON s.id = sa.student_id
        WHERE sa.status = 'completed'
        ORDER BY sa.completed_at DESC LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $activities[] = ['time' => $r['created_at'], 'icon' => 'fa-clipboard-check', 'text' => 'نشر نتيجة امتحان: ' . $r['full_name'] . ($r['grade'] ? ' - ' . $r['grade'] : '')];
    }
    foreach ($conn->query("SELECT created_at, recipient_name, status FROM message_history ORDER BY created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $activities[] = ['time' => $r['created_at'], 'icon' => 'fa-comment-sms', 'text' => 'رسالة إلى ' . $r['recipient_name'] . ' - ' . ($r['status'] === 'success' ? 'تم الإرسال' : 'فشل الإرسال')];
    }

    usort($activities, fn($a, $b) => strtotime($b['time']) <=> strtotime($a['time']));
    $activities = array_slice($activities, 0, 8);

} catch (PDOException $e) {
    $error_message = "خطأ في قاعدة البيانات: " . $e->getMessage();
}

function dm($n) { return number_format((float) $n, 2); }

/* ---------- Arabic date header ---------- */
$ar_days = ['Sunday'=>'الأحد','Monday'=>'الإثنين','Tuesday'=>'الثلاثاء','Wednesday'=>'الأربعاء','Thursday'=>'الخميس','Friday'=>'الجمعة','Saturday'=>'السبت'];
$ar_months = ['January'=>'يناير','February'=>'فبراير','March'=>'مارس','April'=>'أبريل','May'=>'مايو','June'=>'يونيو','July'=>'يوليو','August'=>'أغسطس','September'=>'سبتمبر','October'=>'أكتوبر','November'=>'نوفمبر','December'=>'ديسمبر'];
$today_display = $ar_days[date('l')] . '، ' . date('d') . ' ' . $ar_months[date('F')] . ' ' . date('Y');

$admin_name = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? 'المدير');
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>لوحة التحكم الرئيسية - معهد الخليل</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.4/chart.umd.min.js"></script>
<style>
/* Scoped styles for the Executive Dashboard only — does not touch dashboard.css */
/* NOTE: font-family is set on the container only (it inherits naturally to text).
   We deliberately do NOT use ".exec-dashboard *" here — that would override the
   icon font that Font Awesome sets on .fas/.far/.fab elements, turning every
   icon into an empty "tofu" box. */
.exec-dashboard { font-family:'Cairo', sans-serif; }
.exec-dashboard i.fas, .exec-dashboard i.far, .exec-dashboard i.fab,
.exec-welcome i, .header-right i, .notification-menu i, .profile-menu i {
    font-family: "Font Awesome 6 Free", "Font Awesome 6 Brands" !important;
}

.exec-topbar{ margin-bottom:0; }
.exec-welcome h2{ font-size:20px; color:var(--primary); margin-bottom:4px; }
.exec-welcome p{ font-size:13px; color:var(--gray); display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
.exec-welcome p span#execClock{ font-weight:600; color:var(--secondary); }

.exec-dashboard{ margin-top:20px; }
.exec-dashboard section{ margin-bottom:28px; }
.exec-section-title{ display:flex; align-items:center; justify-content:space-between; margin-bottom:14px; }
.exec-section-title h3{ font-size:17px; color:var(--primary); display:flex; align-items:center; gap:10px; }
.exec-section-title h3 small{ display:block; font-size:11px; color:var(--gray); font-weight:400; margin-top:2px; }
.exec-section-title a{ font-size:13px; color:var(--secondary); text-decoration:none; font-weight:600; }
.exec-section-title a:hover{ text-decoration:underline; }

/* Summary cards */
.exec-cards{ display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:18px; }
.exec-card{ background:#fff; border-radius:18px; padding:20px; box-shadow:0 5px 20px rgba(0,0,0,.06); transition:.25s; border-right:5px solid var(--secondary); position:relative; overflow:hidden; }
.exec-card:hover{ transform:translateY(-5px); box-shadow:0 10px 28px rgba(0,0,0,.1); }
.exec-card.link{ cursor:pointer; }
.exec-card .exec-icon{ width:48px; height:48px; border-radius:14px; background:rgba(16,185,129,.12); color:var(--secondary); display:flex; align-items:center; justify-content:center; font-size:20px; margin-bottom:14px; }
.exec-card.warn{ border-right-color:var(--gold); }
.exec-card.warn .exec-icon{ background:rgba(251,191,36,.15); color:#b45309; }
.exec-card.danger{ border-right-color:#ef4444; }
.exec-card.danger .exec-icon{ background:rgba(239,68,68,.12); color:#ef4444; }
.exec-card h4{ font-size:24px; color:var(--primary); }
.exec-card p{ color:var(--gray); font-size:13px; margin-top:4px; }

/* Quick actions */
.exec-actions{ display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:14px; }
.exec-action-btn{ background:#fff; border-radius:16px; padding:18px 10px; text-align:center; text-decoration:none; color:var(--primary); box-shadow:0 4px 15px rgba(0,0,0,.05); transition:.25s; display:flex; flex-direction:column; align-items:center; gap:10px; font-weight:600; font-size:13px; }
.exec-action-btn i{ font-size:22px; width:50px; height:50px; border-radius:50%; background:var(--primary); color:#fff; display:flex; align-items:center; justify-content:center; }
.exec-action-btn:hover{ background:var(--secondary); color:#fff; transform:translateY(-4px); }
.exec-action-btn:hover i{ background:#fff; color:var(--secondary); }

/* Panels */
.exec-panel{ background:#fff; border-radius:18px; padding:22px; box-shadow:0 5px 20px rgba(0,0,0,.06); }
.exec-grid-2{ display:grid; grid-template-columns:1fr 1fr; gap:20px; }
.exec-grid-3{ display:grid; grid-template-columns:2fr 1fr; gap:20px; }

/* Today's summary strip */
.exec-today-grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:16px; }
.exec-today-item{ text-align:center; padding:16px 10px; border-radius:14px; background:#f8fafc; }
.exec-today-item i{ font-size:20px; color:var(--secondary); margin-bottom:8px; }
.exec-today-item h5{ font-size:20px; color:var(--primary); }
.exec-today-item span{ font-size:12px; color:var(--gray); }

/* Finance chips */
.exec-chip-row{ display:flex; gap:14px; flex-wrap:wrap; margin-bottom:18px; }
.exec-chip{ background:#f8fafc; border-radius:12px; padding:12px 18px; flex:1; min-width:150px; }
.exec-chip span{ display:block; font-size:12px; color:var(--gray); margin-bottom:4px; }
.exec-chip b{ font-size:18px; color:var(--primary); }
.exec-chip.in b{ color:var(--secondary); }
.exec-chip.out b{ color:#ef4444; }

/* Tables */
.exec-table-wrap{ overflow-x:auto; }
.exec-table{ width:100%; border-collapse:collapse; font-size:13px; }
.exec-table th{ text-align:right; padding:10px; color:var(--gray); font-weight:600; border-bottom:2px solid #f1f5f9; white-space:nowrap; }
.exec-table td{ padding:10px; border-bottom:1px solid #f1f5f9; white-space:nowrap; }
.exec-amount-in{ color:var(--secondary); font-weight:600; }
.exec-amount-out{ color:#ef4444; font-weight:600; }
.exec-empty{ text-align:center; color:var(--gray); padding:20px; font-size:13px; }
.badge-status{ padding:3px 10px; border-radius:20px; font-size:11px; font-weight:600; }
.badge-status.completed{ background:rgba(16,185,129,.12); color:var(--secondary); }
.badge-status.refunded{ background:rgba(239,68,68,.12); color:#ef4444; }

/* Attendance overview */
.exec-attendance-flex{ display:flex; gap:24px; align-items:center; flex-wrap:wrap; }
.exec-ring{ width:120px; height:120px; border-radius:50%; background:conic-gradient(var(--secondary) calc(var(--pct) * 1%), #eef2f6 0); display:flex; align-items:center; justify-content:center; flex-shrink:0; }
.exec-ring-inner{ width:92px; height:92px; border-radius:50%; background:#fff; display:flex; flex-direction:column; align-items:center; justify-content:center; }
.exec-ring-inner b{ font-size:22px; color:var(--primary); }
.exec-ring-inner span{ font-size:11px; color:var(--gray); }
.exec-att-stats{ display:flex; gap:24px; flex-wrap:wrap; }
.exec-att-stats div{ text-align:center; }
.exec-att-stats h5{ font-size:20px; color:var(--primary); }
.exec-att-stats span{ font-size:12px; color:var(--gray); }

/* Timeline */
.exec-timeline{ list-style:none; position:relative; padding-right:30px; }
.exec-timeline::before{ content:''; position:absolute; right:9px; top:5px; bottom:5px; width:2px; background:#eef2f6; }
.exec-timeline li{ position:relative; margin-bottom:18px; }
.exec-timeline li::before{ content:''; position:absolute; right:-25px; top:3px; width:12px; height:12px; border-radius:50%; background:var(--secondary); border:2px solid #fff; box-shadow:0 0 0 2px #eef2f6; }
.exec-timeline .t-time{ font-size:11px; color:var(--gray); }
.exec-timeline .t-text{ font-size:13px; color:var(--primary); margin-top:2px; }

/* Pending tasks / events / system status */
.exec-list{ list-style:none; }
.exec-list li{ display:flex; align-items:center; justify-content:space-between; padding:12px 0; border-bottom:1px solid #f1f5f9; font-size:13px; }
.exec-list li:last-child{ border-bottom:none; }
.exec-list li a{ text-decoration:none; color:var(--primary); font-weight:600; display:flex; align-items:center; gap:10px; }
.exec-list li a i{ color:var(--secondary); width:22px; text-align:center; }
.exec-count{ background:var(--gold); color:#1a1a1a; font-weight:700; border-radius:20px; padding:2px 12px; font-size:12px; }
.exec-count.zero{ background:#e2e8f0; color:var(--gray); }

.exec-status-grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:14px; }
.exec-status-item{ background:#f8fafc; border-radius:14px; padding:14px 16px; display:flex; align-items:center; gap:12px; }
.exec-dot{ width:10px; height:10px; border-radius:50%; flex-shrink:0; }
.exec-dot.ok{ background:var(--secondary); box-shadow:0 0 0 4px rgba(16,185,129,.15); }
.exec-dot.off{ background:#94a3b8; }
.exec-status-item span{ display:block; font-size:11px; color:var(--gray); }
.exec-status-item b{ font-size:14px; color:var(--primary); }

/* Notification / profile — reuse existing dashboard.css classes */
.exec-error{ background:#fee2e2; color:#b91c1c; padding:16px 20px; border-radius:14px; margin-top:20px; font-size:14px; }

@media(max-width:900px){
    .exec-grid-2, .exec-grid-3{ grid-template-columns:1fr; }
}
@media(max-width:600px){
    .exec-attendance-flex{ flex-direction:column; align-items:flex-start; }
}

/* Safety net: prevents ANY unexpected horizontal overflow (charts, wide
   tables, etc.) from ever exposing the off-canvas mobile sidebar again. */
html, body{ overflow-x:hidden; max-width:100%; }
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">

    <header class="topbar exec-topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>

        <div class="exec-welcome">
            <h2>أهلا وسهلا ومرحبا بك .. المدير :  <?= htmlspecialchars($admin_name) ?> 👋</h2>
              <p> <!--<i class="fas fa-calendar-day"></i> --> <?= $today_display ?> &nbsp;|&nbsp; <i class="fas fa-clock"></i>  <span id="execClock">--:--:--</span></p> 
        </div>

        <div class="header-right">

            <div class="notification-wrapper">
                <button class="notification-btn" id="notifBtn">
                    <i class="fas fa-bell"></i>
                    <?php $notif_total = $exam_pending + $absent_today + $pending_messages; if ($notif_total > 0): ?>
                        <span class="notification-badge"><?= $notif_total > 9 ? '9+' : $notif_total ?></span>
                    <?php endif; ?>
                </button>
                <div class="notification-menu" id="notifMenu">
                    <div class="notification-header">الإشعارات</div>
                    <a href="exam_sessions.php"><i class="fas fa-inbox"></i> <?= $exam_pending ?> طلب امتحان بانتظار المراجعة</a>
                    <a href="attendance.php"><i class="fas fa-user-clock"></i> <?= $absent_today ?> طالب غائب اليوم</a>
                    <a href="communication.php"><i class="fas fa-triangle-exclamation"></i> <?= $pending_messages ?> رسالة فشل إرسالها</a>
                </div>
            </div>

            <div class="profile-wrapper">
                <div class="profile" id="profileBtn">
                    <i class="fas fa-user-circle" style="font-size:28px;color:var(--primary);"></i>
                    <span><?php echo htmlspecialchars($_SESSION['username']); ?></span>
                </div>
                <div class="profile-menu" id="profileMenu">
                    <a href="settings.php"><i class="fas fa-cog"></i> الإعدادات</a>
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

    <?php if ($error_message): ?>
        <div class="exec-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?></div>
    <?php else: ?>

    <div class="exec-dashboard">

        <!-- 2. EXECUTIVE SUMMARY CARDS -->
        <section>
            <div class="exec-cards">
                <a href="students.php" class="exec-card link">
                    <div class="exec-icon"><i class="fas fa-user-graduate"></i></div>
                    <h4><?= $total_students ?></h4><p>إجمالي الطلاب</p>
                </a>
                <a href="parents.php" class="exec-card link">
                    <div class="exec-icon"><i class="fas fa-users"></i></div>
                    <h4><?= $total_parents ?></h4><p>إجمالي أولياء الأمور</p>
                </a>
                <div class="exec-card">
                    <div class="exec-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                    <h4><?= $total_teachers ?></h4><p>إجمالي المعلمين</p>
                </div>
                <a href="class_list.php" class="exec-card link">
                    <div class="exec-icon"><i class="fas fa-school"></i></div>
                    <h4><?= $total_classes ?></h4><p>إجمالي الفصول</p>
                </a>
                <a href="attendance.php" class="exec-card link">
                    <div class="exec-icon"><i class="fas fa-calendar-check"></i></div>
                    <h4><?= $attendance_pct ?>%</h4><p>نسبة الحضور اليوم</p>
                </a>
                <a href="attendance.php" class="exec-card warn link">
                    <div class="exec-icon"><i class="fas fa-user-clock"></i></div>
                    <h4><?= $absent_today ?></h4><p>الغائبون اليوم</p>
                </a>
                <a href="exam_sessions.php" class="exec-card warn link">
                    <div class="exec-icon"><i class="fas fa-inbox"></i></div>
                    <h4><?= $exam_pending ?></h4><p>طلبات امتحان معلّقة</p>
                </a>
                <a href="finance_dashboard.php" class="exec-card link">
                    <div class="exec-icon"><i class="fas fa-money-bill-trend-up"></i></div>
                    <h4>$<?= dm($monthly_income) ?></h4><p>دخل هذا الشهر</p>
                </a>
                <a href="expenses.php" class="exec-card danger link">
                    <div class="exec-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                    <h4>$<?= dm($monthly_expenses) ?></h4><p>مصروفات هذا الشهر</p>
                </a>
                <a href="finance_dashboard.php" class="exec-card <?= $current_balance >= 0 ? '' : 'danger' ?> link">
                    <div class="exec-icon"><i class="fas fa-scale-balanced"></i></div>
                    <h4>$<?= dm($current_balance) ?></h4><p>الرصيد الحالي</p>
                </a>
            </div>
        </section>

        <!-- 3. QUICK ACTIONS -->
        <section>
            <div class="exec-section-title"><h3><i class="fas fa-bolt"></i> إجراءات سريعة <small>Quick Actions</small></h3></div>
            <div class="exec-actions">
                <a href="add_student.php" class="exec-action-btn"><i class="fas fa-user-plus"></i> إضافة طالب</a>
                <a href="add_parent.php" class="exec-action-btn"><i class="fas fa-user-tie"></i> إضافة ولي أمر</a>
                <a href="payments.php" class="exec-action-btn"><i class="fas fa-hand-holding-dollar"></i> استلام دفعة</a>
                <a href="expenses.php" class="exec-action-btn"><i class="fas fa-receipt"></i> إضافة مصروف</a>
                <a href="conduct_exam.php" class="exec-action-btn"><i class="fas fa-pencil-alt"></i> إجراء امتحان</a>
                <a href="parents.php" class="exec-action-btn"><i class="fas fa-paper-plane"></i> إرسال رسالة</a>
            </div>
        </section>

        <!-- 4. TODAY'S SUMMARY -->
        <section>
            <div class="exec-panel">
                <div class="exec-section-title"><h3><i class="fas fa-sun"></i> ملخص اليوم <small>Today's Summary</small></h3></div>
                <div class="exec-today-grid">
                    <div class="exec-today-item"><i class="fas fa-user-plus"></i><h5><?= $new_students_today ?></h5><span>طلاب جدد</span></div>
                    <div class="exec-today-item"><i class="fas fa-money-bill-wave"></i><h5>$<?= dm($payments_today_sum) ?></h5><span><?= $payments_today_count ?> دفعة مستلمة</span></div>
                    <div class="exec-today-item"><i class="fas fa-receipt"></i><h5><?= $expenses_today_count ?></h5><span>مصروفات مضافة</span></div>
                    <div class="exec-today-item"><i class="fas fa-calendar-check"></i><h5><?= $attendance_recorded_today ?></h5><span>حضور مسجل</span></div>
                    <div class="exec-today-item"><i class="fas fa-clipboard-check"></i><h5><?= $exam_completed_today ?></h5><span>امتحانات مكتملة</span></div>
                    <div class="exec-today-item"><i class="fas fa-comment-sms"></i><h5><?= $messages_today ?></h5><span>رسائل مرسلة</span></div>
                </div>
            </div>
        </section>

        <!-- 5. FINANCIAL OVERVIEW -->
        <section>
            <div class="exec-panel">
                <div class="exec-section-title"><h3><i class="fas fa-chart-line"></i> نظرة عامة مالية <small>Financial Overview</small></h3><a href="finance_dashboard.php">فتح الإدارة المالية</a></div>
                <div class="exec-chip-row">
                    <div class="exec-chip in"><span>دخل هذا الشهر</span><b>$<?= dm($monthly_income) ?></b></div>
                    <div class="exec-chip out"><span>مصروفات هذا الشهر</span><b>$<?= dm($monthly_expenses) ?></b></div>
                    <div class="exec-chip"><span>الرصيد الحالي</span><b>$<?= dm($current_balance) ?></b></div>
                </div>
                <div style="position:relative; width:100%; height:220px;">
                    <canvas id="financeTrendChart"></canvas>
                </div>
            </div>
        </section>

        <!-- 6. EXAM OVERVIEW + 7. ATTENDANCE OVERVIEW -->
        <section>
            <div class="exec-grid-2">
                <div class="exec-panel">
                    <div class="exec-section-title"><h3><i class="fas fa-file-alt"></i> نظرة عامة على الامتحانات <small>Exam Overview</small></h3><a href="exam_sessions.php">عرض الكل</a></div>
                    <div class="exec-today-grid" style="margin-bottom:18px;">
                        <div class="exec-today-item"><h5><?= $exam_pending ?></h5><span>طلبات معلّقة</span></div>
                        <div class="exec-today-item"><h5><?= $exam_today ?></h5><span>امتحانات اليوم</span></div>
                        <div class="exec-today-item"><h5><?= $exam_completed_total ?></h5><span>امتحانات مكتملة</span></div>
                    </div>
                    <p style="font-size:13px;color:var(--gray);margin-bottom:8px;">آخر النتائج</p>
                    <?php if (empty($recent_exam_results)): ?>
                        <p class="exec-empty">لا توجد نتائج امتحانات مسجلة بعد.</p>
                    <?php else: ?>
                        <ul class="exec-list">
                            <?php foreach ($recent_exam_results as $r): ?>
                                <li>
                                    <span><?= htmlspecialchars($r['full_name']) ?></span>
                                    <span><?= htmlspecialchars($r['grade'] ?? '-') ?> (<?= dm($r['percentage']) ?>%)</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <div class="exec-panel">
                    <div class="exec-section-title"><h3><i class="fas fa-calendar-check"></i> نظرة عامة على الحضور <small>Attendance Overview</small></h3><a href="attendance.php">فتح الحضور</a></div>
                    <div class="exec-attendance-flex">
                        <div class="exec-ring" style="--pct:<?= $attendance_pct ?>">
                            <div class="exec-ring-inner"><b><?= $attendance_pct ?>%</b><span>نسبة الحضور</span></div>
                        </div>
                        <div class="exec-att-stats">
                            <div><h5><?= $present_today ?></h5><span>حاضر</span></div>
                            <div><h5><?= $absent_today ?></h5><span>غائب</span></div>
                            <div><h5><?= $total_students ?></h5><span>إجمالي الطلاب</span></div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- 8. RECENT PAYMENTS + 9. RECENT EXPENSES -->
        <section>
            <div class="exec-grid-2">
                <div class="exec-panel">
                    <div class="exec-section-title"><h3><i class="fas fa-money-check-dollar"></i> آخر المدفوعات</h3><a href="payments.php">عرض كل المدفوعات</a></div>
                    <?php if (empty($recent_payments)): ?>
                        <p class="exec-empty">لا توجد مدفوعات مسجلة بعد.</p>
                    <?php else: ?>
                        <div class="exec-table-wrap">
                            <table class="exec-table">
                                <thead><tr><th>الإيصال</th><th>ولي الأمر</th><th>المبلغ</th><th>التاريخ</th><th>الحالة</th></tr></thead>
                                <tbody>
                                <?php foreach ($recent_payments as $p): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($p['receipt_number']) ?></td>
                                        <td><?= htmlspecialchars($p['parent_name']) ?></td>
                                        <td class="exec-amount-in">$<?= dm($p['amount']) ?></td>
                                        <td><?= htmlspecialchars($p['payment_date']) ?></td>
                                        <td><span class="badge-status <?= $p['status'] ?>"><?= $p['status'] === 'completed' ? 'مكتملة' : 'مستردة' ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="exec-panel">
                    <div class="exec-section-title"><h3><i class="fas fa-file-invoice"></i> آخر المصروفات</h3><a href="expenses.php">عرض كل المصروفات</a></div>
                    <?php if (empty($recent_expenses)): ?>
                        <p class="exec-empty">لا توجد مصروفات مسجلة بعد.</p>
                    <?php else: ?>
                        <div class="exec-table-wrap">
                            <table class="exec-table">
                                <thead><tr><th>الفئة</th><th>المبلغ</th><th>التاريخ</th><th>سجّلها</th></tr></thead>
                                <tbody>
                                <?php foreach ($recent_expenses as $ex): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($ex['category']) ?></td>
                                        <td class="exec-amount-out">$<?= dm($ex['amount']) ?></td>
                                        <td><?= htmlspecialchars($ex['expense_date']) ?></td>
                                        <td><?= htmlspecialchars($ex['recorded_by_name'] ?? 'النظام') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- 10. RECENT ACTIVITIES + 11. PENDING TASKS -->
        <section>
            <div class="exec-grid-3">
                <div class="exec-panel">
                    <div class="exec-section-title"><h3><i class="fas fa-timeline"></i> النشاطات الأخيرة <small>Recent Activities</small></h3></div>
                    <?php if (empty($activities)): ?>
                        <p class="exec-empty">لا توجد نشاطات مسجلة بعد.</p>
                    <?php else: ?>
                        <ul class="exec-timeline">
                            <?php foreach ($activities as $a): ?>
                                <li>
                                    <div class="t-time"><i class="fas <?= $a['icon'] ?>"></i> <?= date('H:i - d/m', strtotime($a['time'])) ?></div>
                                    <div class="t-text"><?= htmlspecialchars($a['text']) ?></div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <div class="exec-panel">
                    <div class="exec-section-title"><h3><i class="fas fa-list-check"></i> مهام معلّقة <small>Pending Tasks</small></h3></div>
                    <ul class="exec-list">
                        <li><a href="exam_sessions.php"><i class="fas fa-inbox"></i> طلبات امتحان معلّقة</a> <span class="exec-count <?= $exam_pending == 0 ? 'zero' : '' ?>"><?= $exam_pending ?></span></li>
                        <li><a href="outstanding_parents.php"><i class="fas fa-triangle-exclamation"></i> مستحقات مالية معلّقة</a> <span class="exec-count <?= $pending_finance_items == 0 ? 'zero' : '' ?>"><?= $pending_finance_items ?></span></li>
                        <li><a href="communication.php"><i class="fas fa-comment-slash"></i> رسائل فشل إرسالها</a> <span class="exec-count <?= $pending_messages == 0 ? 'zero' : '' ?>"><?= $pending_messages ?></span></li>
                        <li><span><i class="fas fa-people-arrows" style="color:var(--secondary);width:22px;text-align:center;"></i> تحويلات آخر 7 أيام</span> <span class="exec-count <?= $recent_transfers_count == 0 ? 'zero' : '' ?>"><?= $recent_transfers_count ?></span></li>
                    </ul>
                </div>
            </div>
        </section>

        <!-- 12. UPCOMING EVENTS + 13. SYSTEM STATUS -->
        <section>
            <div class="exec-grid-2">
                <div class="exec-panel">
                    <div class="exec-section-title"><h3><i class="fas fa-calendar-days"></i> الأحداث القادمة <small>Upcoming Events</small></h3></div>
                    <p style="font-size:13px;color:var(--gray);margin-bottom:8px;">امتحانات قادمة</p>
                    <?php if (empty($upcoming_exams)): ?>
                        <p class="exec-empty">لا توجد امتحانات مجدولة قادمة.</p>
                    <?php else: ?>
                        <ul class="exec-list">
                            <?php foreach ($upcoming_exams as $u): ?>
                                <li>
                                    <span><?= htmlspecialchars($u['full_name']) ?> — <?= htmlspecialchars($u['class_name'] ?? '') ?></span>
                                    <span><?= htmlspecialchars($u['scheduled_date']) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <p style="font-size:12px;color:var(--gray);margin-top:14px;">
                        اجتماعات أولياء الأمور، العطل الرسمية والأحداث الهامة تحتاج جدول بيانات مخصص لم يُنشأ بعد.
                    </p>
                </div>

                <div class="exec-panel">
                    <div class="exec-section-title"><h3><i class="fas fa-server"></i> حالة النظام <small>System Status</small></h3></div>
                    <div class="exec-status-grid">
                        <div class="exec-status-item"><div class="exec-dot ok"></div><div><span>قاعدة البيانات</span><b>متصلة</b></div></div>
                        <div class="exec-status-item"><div class="exec-dot <?= $sms_status === 'enabled' ? 'ok' : 'off' ?>"></div><div><span>واجهة الرسائل</span><b><?= $sms_status === 'enabled' ? 'مفعّلة' : 'معطّلة' ?></b></div></div>
                        <div class="exec-status-item"><div class="exec-dot off"></div><div><span>آخر نسخة احتياطية</span><b>غير مسجلة</b></div></div>
                        <div class="exec-status-item"><div class="exec-dot ok"></div><div><span>إصدار النظام</span><b>v1.0.0</b></div></div>
                        <div class="exec-status-item"><div class="exec-dot ok"></div><div><span>الحسابات النشطة</span><b><?= $active_accounts ?></b></div></div>
                    </div>
                </div>
            </div>
        </section>

    </div>
    <?php endif; ?>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
/* Live clock */
function execTickClock(){
    const now = new Date();
    const el = document.getElementById('execClock');
    if (el) el.textContent = now.toLocaleTimeString('en-GB');
}
execTickClock();
setInterval(execTickClock, 1000);

/* Notification / profile dropdown toggles (page-scoped, does not touch dashboard.js) */
function execToggleMenu(btnId, menuId, otherMenuId){
    const btn = document.getElementById(btnId);
    const menu = document.getElementById(menuId);
    if (!btn || !menu) return;
    btn.addEventListener('click', function(e){
        e.stopPropagation();
        const other = document.getElementById(otherMenuId);
        if (other) other.classList.remove('show');
        menu.classList.toggle('show');
    });
}
execToggleMenu('notifBtn', 'notifMenu', 'profileMenu');
execToggleMenu('profileBtn', 'profileMenu', 'notifMenu');
document.addEventListener('click', function(){
    document.getElementById('notifMenu')?.classList.remove('show');
    document.getElementById('profileMenu')?.classList.remove('show');
});

/* Finance trend chart */
<?php if (!$error_message): ?>
const financeCtx = document.getElementById('financeTrendChart');
if (financeCtx) {
    new Chart(financeCtx, {
        type: 'line',
        data: {
            labels: <?= json_encode($trend_labels) ?>,
            datasets: [
                {
                    label: 'الدخل الشهري',
                    data: <?= json_encode($trend_income) ?>,
                    borderColor: '#10B981',
                    backgroundColor: 'rgba(16,185,129,.1)',
                    tension: .35,
                    fill: true
                },
                {
                    label: 'المصروفات الشهرية',
                    data: <?= json_encode($trend_expense) ?>,
                    borderColor: '#ef4444',
                    backgroundColor: 'rgba(239,68,68,.08)',
                    tension: .35,
                    fill: true
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', rtl: true } },
            scales: { y: { beginAtZero: true } }
        }
    });
}
<?php endif; ?>
</script>
</body>
</html>