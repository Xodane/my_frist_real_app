<?php
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/attendance_functions.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$id = intval($_GET['id'] ?? $_POST['id'] ?? 0);
$error_message = '';

$stmt = $conn->prepare("
    SELECT af.*, s.full_name AS student_name, c.class_name,
           a.attendance_date, a.session,
           p.full_name AS parent_name,
           p.phone     AS parent_phone,
           p.phone2    AS parent_phone2
    FROM attendance_followups af
    INNER JOIN students s  ON af.student_id  = s.id
    INNER JOIN classes c   ON s.class_id     = c.id
    INNER JOIN attendance a ON af.attendance_id = a.id
    LEFT  JOIN parents p   ON s.parent_id    = p.id
    WHERE af.id = ?
");
$stmt->execute([$id]);
$followup = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$followup) {
    header("Location: followup.php");
    exit();
}

$statuses = followupStatuses();
$sessions = attendanceSessions();

$form = [
    'reason'          => $followup['reason'],
    'expected_return' => $followup['expected_return'],
    'notes'           => $followup['notes'],
    'status'          => $followup['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_followup') {
    $form['reason']          = trim($_POST['reason'] ?? '');
    $form['expected_return'] = trim($_POST['expected_return'] ?? '');
    $form['notes']           = trim($_POST['notes'] ?? '');
    $form['status']          = $_POST['status'] ?? 'pending';

    if (!array_key_exists($form['status'], $statuses)) {
        $form['status'] = 'pending';
    }

    try {
        $stmt = $conn->prepare("
            UPDATE attendance_followups
            SET reason = ?, expected_return = ?, notes = ?, status = ?, handled_by = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $form['reason'] ?: null,
            $form['expected_return'] ?: null,
            $form['notes'] ?: null,
            $form['status'],
            $user_id,
            $id,
        ]);

        $_SESSION['followup_msg'] = "تم تحديث المتابعة بنجاح.";
        header("Location: followup.php");
        exit();
    } catch (PDOException $e) {
        error_log('[admin/edit_followup.php] ' . $e->getMessage());
        $error_message = "خطأ في قاعدة البيانات";
    }
}

$initial = mb_substr($followup['student_name'] ?? '؟', 0, 1);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تحديث المتابعة | Alkhalil System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
    /* ============ EDIT FOLLOWUP — Advanced UI ============ */
    * { font-family: 'Cairo', sans-serif; }
    body { overflow-x: hidden; }

    .ef-wrap {
        --ef-primary: #0F5132;
        --ef-primary-dark: #0a3d25;
        --ef-primary-light: #1a7a4a;
        --ef-gold: #D4AF37;
        --ef-text: #0f172a;
        --ef-text-light: #64748b;
        --ef-success: #16a34a;
        --ef-danger: #dc2626;
        --ef-warning: #ca8a04;
        --ef-info: #2563eb;
        --ef-border: #e2e8f0;
    }

    /* ---- Hero Header ---- */
    .ef-hero {
        background: linear-gradient(135deg, var(--ef-primary) 0%, var(--ef-primary-light) 100%);
        border-radius: 18px;
        padding: 24px 28px;
        color: #fff;
        margin: 4px 0 20px;
        box-shadow: 0 10px 30px rgba(15, 81, 50, 0.25);
        position: relative;
        overflow: hidden;
    }
    .ef-hero::before {
        content: '';
        position: absolute;
        top: -60%;
        left: -10%;
        width: 320px;
        height: 320px;
        background: radial-gradient(circle, rgba(212, 175, 55, 0.18), transparent 70%);
        border-radius: 50%;
        pointer-events: none;
    }
    .ef-hero-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 16px;
        position: relative;
        z-index: 2;
        margin-bottom: 20px;
    }
    .ef-hero-title {
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .ef-hero-back {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: rgba(255, 255, 255, 0.12);
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        text-decoration: none;
        font-size: 16px;
        transition: all 0.2s;
        flex-shrink: 0;
    }
    .ef-hero-back:hover {
        background: rgba(255, 255, 255, 0.22);
        transform: translateX(-3px);
        color: var(--ef-gold);
    }
    .ef-hero-info h1 {
        font-size: 20px;
        margin: 0 0 4px;
        color: #fff;
        font-weight: 800;
    }
    .ef-hero-info p {
        font-size: 13px;
        color: rgba(255, 255, 255, 0.75);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .ef-hero-info p i { color: var(--ef-gold); font-size: 11px; }

    .ef-hero-avatar {
        width: 64px;
        height: 64px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.12);
        border: 3px solid var(--ef-gold);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 26px;
        color: var(--ef-gold);
        font-weight: 800;
        position: relative;
        z-index: 2;
        flex-shrink: 0;
    }

    /* Meta grid */
    .ef-hero-meta {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 12px;
        position: relative;
        z-index: 2;
    }
    .ef-hero-meta-item {
        background: rgba(255, 255, 255, 0.08);
        border-radius: 12px;
        padding: 12px 16px;
        border-right: 3px solid var(--ef-gold);
    }
    .ef-hero-meta-item .label {
        font-size: 11px;
        color: rgba(255, 255, 255, 0.65);
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 6px;
        margin-bottom: 5px;
    }
    .ef-hero-meta-item .label i { color: var(--ef-gold); font-size: 10px; }
    .ef-hero-meta-item .value {
        font-size: 13.5px;
        font-weight: 700;
        color: #fff;
    }

    /* ---- Alert ---- */
    .ef-alert {
        padding: 14px 20px;
        border-radius: 12px;
        font-size: 13.5px;
        margin-bottom: 18px;
        display: flex;
        align-items: center;
        gap: 10px;
        background: #fee2e2;
        color: #991b1b;
        border-right: 4px solid var(--ef-danger);
    }
    .ef-alert i { font-size: 18px; }

    /* ---- Contact Card ---- */
    .ef-contact-card {
        background: #fff;
        border-radius: 16px;
        box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
        overflow: hidden;
        margin-bottom: 20px;
        border-top: 4px solid var(--ef-primary);
    }
    .ef-contact-header {
        background: linear-gradient(135deg, #f8fafc, #f1f5f9);
        padding: 16px 22px;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .ef-contact-header h3 {
        margin: 0;
        font-size: 15px;
        color: var(--ef-primary);
        font-weight: 800;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .ef-contact-header h3 i { color: var(--ef-gold); }

    .ef-contact-body { padding: 22px; }

    .ef-contact-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 12px;
        margin-bottom: 18px;
    }
    .ef-contact-item {
        background: #f8fafc;
        border-radius: 12px;
        padding: 12px 14px;
        display: flex;
        align-items: center;
        gap: 12px;
        border-right: 3px solid var(--ef-border);
        transition: all 0.2s;
    }
    .ef-contact-item:hover {
        border-right-color: var(--ef-primary);
        background: #f1f5f9;
    }
    .ef-contact-icon {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        flex-shrink: 0;
    }
    .ef-contact-icon.blue    { background: #dbeafe; color: #1d4ed8; }
    .ef-contact-icon.green   { background: #d1fae5; color: #059669; }
    .ef-contact-icon.amber   { background: #fef3c7; color: #b45309; }
    .ef-contact-icon.purple  { background: #f3e8ff; color: #7c3aed; }
    .ef-contact-icon.rose    { background: #ffe4e6; color: #e11d48; }

    .ef-contact-info .label {
        font-size: 10.5px;
        color: #94a3b8;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        margin-bottom: 3px;
    }
    .ef-contact-info .value {
        font-size: 13.5px;
        color: #1e293b;
        font-weight: 700;
    }

    /* ---- Call Buttons ---- */
    .ef-call-row {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        align-items: center;
        padding-top: 16px;
        border-top: 1.5px dashed #e2e8f0;
    }
    .ef-call-btn {
        display: inline-flex;
        align-items: center;
        gap: 9px;
        padding: 12px 22px;
        border-radius: 12px;
        font-size: 13.5px;
        font-weight: 700;
        text-decoration: none;
        transition: all 0.25s;
        font-family: 'Cairo', sans-serif;
        border: none;
        cursor: pointer;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.1);
    }
    .ef-call-btn.primary {
        background: linear-gradient(135deg, #16a34a, #22c55e);
        color: white;
        box-shadow: 0 4px 14px rgba(22, 163, 74, 0.3);
    }
    .ef-call-btn.primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 22px rgba(22, 163, 74, 0.4);
    }
    .ef-call-btn.secondary {
        background: linear-gradient(135deg, #0284c7, #0ea5e9);
        color: white;
        box-shadow: 0 4px 14px rgba(2, 132, 199, 0.3);
    }
    .ef-call-btn.secondary:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 22px rgba(2, 132, 199, 0.4);
    }
    .ef-call-btn.disabled {
        background: #e2e8f0;
        color: #94a3b8;
        cursor: not-allowed;
        box-shadow: none;
        pointer-events: none;
    }

    .ef-status-badge {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 16px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 800;
        margin-right: auto;
    }
    .ef-status-badge.ready {
        background: #d1fae5;
        color: #065f46;
    }
    .ef-status-badge.no-phone {
        background: #fee2e2;
        color: #991b1b;
    }
    .ef-status-badge i { font-size: 8px; }

    /* ---- Form Card ---- */
    .ef-form-card {
        background: #fff;
        border-radius: 16px;
        box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
        overflow: hidden;
        margin-bottom: 24px;
    }
    .ef-form-header {
        background: linear-gradient(135deg, var(--ef-primary), var(--ef-primary-light));
        padding: 16px 22px;
        color: #fff;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }
    .ef-form-header h3 {
        margin: 0;
        font-size: 15px;
        color: #fff;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .ef-form-header h3 i { color: var(--ef-gold); }

    .ef-form-body { padding: 24px; }

    .ef-form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 16px;
        margin-bottom: 20px;
    }
    .ef-form-grid .full { grid-column: 1 / -1; }

    .ef-field { margin-bottom: 0; }
    .ef-field label {
        display: block;
        font-size: 13px;
        font-weight: 700;
        color: var(--ef-primary);
        margin-bottom: 6px;
    }
    .ef-field label .req { color: var(--ef-danger); }
    .ef-field input,
    .ef-field select,
    .ef-field textarea {
        width: 100%;
        padding: 11px 14px;
        border: 1.5px solid var(--ef-border);
        border-radius: 10px;
        font-family: 'Cairo', sans-serif;
        font-size: 13.5px;
        background: #f8fafc;
        color: var(--ef-text);
        transition: all 0.2s;
    }
    .ef-field input:focus,
    .ef-field select:focus,
    .ef-field textarea:focus {
        outline: none;
        border-color: var(--ef-primary);
        background: #fff;
        box-shadow: 0 0 0 3px rgba(15, 81, 50, 0.1);
    }
    .ef-field textarea {
        resize: vertical;
        min-height: 100px;
        line-height: 1.7;
    }
    .ef-field-hint {
        font-size: 11.5px;
        color: #94a3b8;
        margin-top: 4px;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    /* ---- Form Footer ---- */
    .ef-form-footer {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
        padding: 18px 24px;
        border-top: 1px solid #f1f5f9;
        background: #f8fafc;
        flex-wrap: wrap;
    }
    .ef-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 24px;
        border-radius: 12px;
        font-size: 13.5px;
        font-weight: 700;
        border: none;
        cursor: pointer;
        text-decoration: none;
        transition: all 0.2s;
        font-family: 'Cairo', sans-serif;
    }
    .ef-btn-primary {
        background: linear-gradient(135deg, var(--ef-success), #22c55e);
        color: #fff;
        box-shadow: 0 4px 14px rgba(22, 163, 74, 0.3);
    }
    .ef-btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 22px rgba(22, 163, 74, 0.4);
    }
    .ef-btn-ghost {
        background: #fff;
        color: var(--ef-text-light);
        border: 1.5px solid var(--ef-border);
    }
    .ef-btn-ghost:hover {
        border-color: var(--ef-primary);
        color: var(--ef-primary);
        background: #f8fafc;
    }

    /* ---- Responsive ---- */
    @media (max-width: 768px) {
        .ef-hero { padding: 18px; }
        .ef-hero-info h1 { font-size: 16px; }
        .ef-hero-top { flex-direction: column-reverse; align-items: stretch; }
        .ef-hero-avatar { align-self: flex-start; width: 54px; height: 54px; font-size: 22px; }
        .ef-hero-meta { grid-template-columns: 1fr 1fr; gap: 8px; }
        .ef-hero-meta-item { padding: 10px 12px; }
        .ef-hero-meta-item .value { font-size: 12.5px; }

        .ef-contact-body { padding: 16px; }
        .ef-contact-grid { grid-template-columns: 1fr; gap: 8px; }
        .ef-contact-item { padding: 10px 12px; }
        .ef-contact-icon { width: 36px; height: 36px; font-size: 14px; }

        .ef-call-row { flex-direction: column; align-items: stretch; }
        .ef-call-btn { justify-content: center; width: 100%; }
        .ef-status-badge { margin-right: 0; justify-content: center; }

        .ef-form-body { padding: 16px; }
        .ef-form-grid { grid-template-columns: 1fr; gap: 12px; }
        .ef-form-footer { flex-direction: column; padding: 14px 16px; }
        .ef-form-footer .ef-btn { width: 100%; justify-content: center; }
    }
    </style>
</head>

<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content ef-wrap">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>تحديث المتابعة</h2>
        <div class="header-right">
            <div class="profile" id="profileBtn">
                <i class="fas fa-user"></i>
                <span><?= isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : 'المستخدم' ?></span>
            </div>
        </div>
    </header>

    <!-- ========== HERO HEADER ========== -->
    <div class="ef-hero">
        <div class="ef-hero-top">
            <div class="ef-hero-title">
                <a href="followup.php" class="ef-hero-back" title="العودة لمركز المتابعة">
                    <i class="fas fa-arrow-right"></i>
                </a>
                <div class="ef-hero-info">
                    <h1><?= htmlspecialchars($followup['student_name']) ?></h1>
                    <p>
                        <i class="fas fa-school"></i>
                        <?= htmlspecialchars($followup['class_name']) ?>
                        <span style="color: rgba(255,255,255,0.35);">•</span>
                        <i class="fas fa-calendar-alt"></i>
                        <?= htmlspecialchars($followup['attendance_date']) ?>
                    </p>
                </div>
            </div>
            <div class="ef-hero-avatar"><?= htmlspecialchars($initial) ?></div>
        </div>

        <div class="ef-hero-meta">
            <div class="ef-hero-meta-item">
                <div class="label"><i class="fas fa-user-tie"></i> ولي الأمر</div>
                <div class="value"><?= htmlspecialchars($followup['parent_name'] ?? '—') ?></div>
            </div>
            <div class="ef-hero-meta-item">
                <div class="label"><i class="fas fa-phone"></i> رقم الهاتف</div>
                <div class="value" dir="ltr" style="text-align:right;"><?= htmlspecialchars($followup['parent_phone'] ?? '—') ?></div>
            </div>
            <div class="ef-hero-meta-item">
                <div class="label"><i class="fas fa-clock"></i> الجلسة</div>
                <div class="value"><?= $sessions[$followup['session']]['label'] ?? htmlspecialchars($followup['session']) ?></div>
            </div>
            <div class="ef-hero-meta-item">
                <div class="label"><i class="fas fa-circle-info"></i> الحالة الحالية</div>
                <div class="value"><?= $statuses[$form['status']]['label'] ?? 'قيد الانتظار' ?></div>
            </div>
        </div>
    </div>

    <!-- ========== ALERTS ========== -->
    <?php if (!empty($error_message)): ?>
        <div class="ef-alert">
            <i class="fas fa-triangle-exclamation"></i>
            <?= htmlspecialchars($error_message) ?>
        </div>
    <?php endif; ?>

    <!-- ========== CONTACT CARD ========== -->
    <div class="ef-contact-card">
        <div class="ef-contact-header">
            <h3><i class="fas fa-address-card"></i> معلومات التواصل السريع</h3>
        </div>

        <div class="ef-contact-body">
            <div class="ef-contact-grid">
                <div class="ef-contact-item">
                    <div class="ef-contact-icon blue"><i class="fas fa-user-graduate"></i></div>
                    <div class="ef-contact-info">
                        <div class="label">اسم الطالب</div>
                        <div class="value"><?= htmlspecialchars($followup['student_name']) ?></div>
                    </div>
                </div>

                <div class="ef-contact-item">
                    <div class="ef-contact-icon purple"><i class="fas fa-user-tie"></i></div>
                    <div class="ef-contact-info">
                        <div class="label">ولي الأمر</div>
                        <div class="value"><?= htmlspecialchars($followup['parent_name'] ?? '—') ?></div>
                    </div>
                </div>

                <div class="ef-contact-item">
                    <div class="ef-contact-icon green"><i class="fas fa-phone"></i></div>
                    <div class="ef-contact-info">
                        <div class="label">رقم الهاتف</div>
                        <div class="value" dir="ltr" style="text-align:right;"><?= htmlspecialchars($followup['parent_phone'] ?? '—') ?></div>
                    </div>
                </div>

                <?php if (!empty($followup['parent_phone2'])): ?>
                <div class="ef-contact-item">
                    <div class="ef-contact-icon amber"><i class="fas fa-phone-alt"></i></div>
                    <div class="ef-contact-info">
                        <div class="label">هاتف إضافي</div>
                        <div class="value" dir="ltr" style="text-align:right;"><?= htmlspecialchars($followup['parent_phone2']) ?></div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="ef-contact-item">
                    <div class="ef-contact-icon rose"><i class="fas fa-school"></i></div>
                    <div class="ef-contact-info">
                        <div class="label">الفصل</div>
                        <div class="value"><?= htmlspecialchars($followup['class_name']) ?></div>
                    </div>
                </div>

                <div class="ef-contact-item">
                    <div class="ef-contact-icon blue"><i class="fas fa-calendar-day"></i></div>
                    <div class="ef-contact-info">
                        <div class="label">تاريخ الغياب</div>
                        <div class="value"><?= htmlspecialchars($followup['attendance_date']) ?></div>
                    </div>
                </div>
            </div>

            <!-- Call Buttons -->
            <div class="ef-call-row">
                <?php if (!empty($followup['parent_phone'])): ?>
                    <a href="tel:<?= htmlspecialchars($followup['parent_phone']) ?>" class="ef-call-btn primary">
                        <i class="fas fa-phone-volume"></i>
                        اتصل بولي الأمر
                    </a>
                <?php else: ?>
                    <button class="ef-call-btn disabled" disabled>
                        <i class="fas fa-phone-slash"></i>
                        رقم الهاتف غير متوفر
                    </button>
                <?php endif; ?>

                <?php if (!empty($followup['parent_phone2'])): ?>
                    <a href="tel:<?= htmlspecialchars($followup['parent_phone2']) ?>" class="ef-call-btn secondary">
                        <i class="fas fa-phone"></i>
                        الاتصال بالرقم الثاني
                    </a>
                <?php endif; ?>

                <?php if (!empty($followup['parent_phone'])): ?>
                    <span class="ef-status-badge ready">
                        <i class="fas fa-circle"></i> جاهز للاتصال
                    </span>
                <?php else: ?>
                    <span class="ef-status-badge no-phone">
                        <i class="fas fa-circle"></i> لا يوجد رقم هاتف
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ========== FORM CARD ========== -->
    <div class="ef-form-card">
        <div class="ef-form-header">
            <h3><i class="fas fa-pen-to-square"></i> تحديث بيانات المتابعة</h3>
        </div>

        <form method="POST" action="edit_followup.php?id=<?= $id ?>">
            <input type="hidden" name="action" value="update_followup">

            <div class="ef-form-body">
                <div class="ef-form-grid">
                    <div class="ef-field full">
                        <label>سبب الغياب <span class="req">*</span></label>
                        <input type="text" name="reason" value="<?= htmlspecialchars($form['reason'] ?? '') ?>" placeholder="مثال: ظروف صحية">
                        <div class="ef-field-hint">
                            <i class="fas fa-info-circle"></i>
                            يُسجَّل بعد الاتصال بولي الأمر
                        </div>
                    </div>

                    <div class="ef-field">
                        <label>تاريخ العودة المتوقع</label>
                        <input type="date" name="expected_return" value="<?= htmlspecialchars($form['expected_return'] ?? '') ?>">
                    </div>

                    <div class="ef-field">
                        <label>حالة المتابعة</label>
                        <select name="status">
                            <?php foreach ($statuses as $key => $meta): ?>
                                <option value="<?= $key ?>" <?= $form['status'] === $key ? 'selected' : '' ?>><?= $meta['label'] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="ef-field full">
                        <label>ملاحظات إضافية</label>
                        <textarea name="notes" placeholder="اكتب أي ملاحظات إضافية عن حالة الطالب..."><?= htmlspecialchars($form['notes'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>

            <div class="ef-form-footer">
                <a href="followup.php" class="ef-btn ef-btn-ghost">
                    <i class="fas fa-times"></i> إلغاء
                </a>
                <button type="submit" class="ef-btn ef-btn-primary">
                    <i class="fas fa-save"></i> حفظ التحديث
                </button>
            </div>
        </form>
    </div>

</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>