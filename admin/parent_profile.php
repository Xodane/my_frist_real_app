<?php
session_start();

require_once __DIR__ . '/../includes/csrf.php';
require_once '../includes/auth.php';
require_once '../db.php';

// Security check: Admins only
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../dashboard.php");
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$account_error   = '';
$account_success = '';

if(!isset($_GET['id'])){
    header("Location: parents.php");
    exit();
}

$id = intval($_GET['id']);

$stmt = $conn->prepare("SELECT * FROM parents WHERE id = ?");
$stmt->execute([$id]);
$parent = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$parent){
    header("Location: parents.php");
    exit();
}

/* ============================================================
   إنشاء / إعادة تعيين حساب دخول ولي الأمر (Parent Portal Login)
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['account_action'])) {

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $account_error = "طلب غير مصرح به (CSRF Invalid)";
    } else {

        $acc_username = trim($_POST['acc_username'] ?? '');
        $acc_password = $_POST['acc_password'] ?? '';

        if ($acc_username === '') {
            $account_error = "اسم المستخدم مطلوب";
        } elseif (strlen($acc_password) < 8) {
            $account_error = "كلمة المرور يجب أن لا تقل عن 8 خانات";
        } else {

            try {
                if ($_POST['account_action'] === 'create_login' && empty($parent['user_id'])) {

                    // Hubi in username-ku aanu horey isu isticmaalin
                    $chk = $conn->prepare("SELECT id FROM users WHERE username = ?");
                    $chk->execute([$acc_username]);
                    if ($chk->fetch()) {
                        $account_error = "اسم المستخدم هذا مستخدم بالفعل، الرجاء اختيار اسم آخر";
                    } else {
                        $conn->beginTransaction();

                        $hashed = password_hash($acc_password, PASSWORD_BCRYPT, ['cost' => 12]);
                        $insUser = $conn->prepare("INSERT INTO users (username, password, full_name, role, status) VALUES (?, ?, ?, 'parent', 'active')");
                        $insUser->execute([$acc_username, $hashed, $parent['full_name']]);
                        $newUserId = $conn->lastInsertId();

                        $linkStmt = $conn->prepare("UPDATE parents SET user_id = ? WHERE id = ?");
                        $linkStmt->execute([$newUserId, $id]);

                        $conn->commit();
                        $account_success = "تم إنشاء حساب الدخول بنجاح.";
                        $parent['user_id'] = $newUserId;
                    }

                } elseif ($_POST['account_action'] === 'reset_password' && !empty($parent['user_id'])) {

                    // Username la beddeli karaa marka la beddelayo password-ka sidoo kale
                    $chk = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                    $chk->execute([$acc_username, $parent['user_id']]);
                    if ($chk->fetch()) {
                        $account_error = "اسم المستخدم هذا مستخدم بالفعل من قبل حساب آخر";
                    } else {
                        $hashed = password_hash($acc_password, PASSWORD_BCRYPT, ['cost' => 12]);
                        $upd = $conn->prepare("UPDATE users SET username = ?, password = ? WHERE id = ? AND role = 'parent'");
                        $upd->execute([$acc_username, $hashed, $parent['user_id']]);
                        $account_success = "تم تحديث بيانات الدخول بنجاح.";
                    }
                }
            } catch (PDOException $e) {
                if ($conn->inTransaction()) $conn->rollBack();
                error_log("Database Error in parent_profile.php (account creation): " . $e->getMessage());
                $account_error = "حدث خطأ غير متوقع أثناء حفظ بيانات الحساب.";
            }
        }
    }
}

// Xogta account-ka waalidka (haddii uu horeba u leeyahay login)
$parent_account = null;
if (!empty($parent['user_id'])) {
    $accStmt = $conn->prepare("SELECT id, username, status, created_at FROM users WHERE id = ?");
    $accStmt->execute([$parent['user_id']]);
    $parent_account = $accStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$contractStmt = $conn->prepare("SELECT * FROM contracts WHERE parent_id = ? LIMIT 1");
$contractStmt->execute([$id]);
$contract = $contractStmt->fetch(PDO::FETCH_ASSOC);

// آخر الرسائل المرسلة لهذا الولي (كل القنوات — SMS وداخل التطبيق)
$msgStmt = $conn->prepare("
    SELECT h.*, u.full_name AS sent_by_name
    FROM message_history h
    LEFT JOIN users u ON u.id = h.sent_by
    WHERE h.parent_id = ?
    ORDER BY h.created_at DESC
    LIMIT 10
");
$msgStmt->execute([$id]);
$parentMessages = $msgStmt->fetchAll(PDO::FETCH_ASSOC);

$studentsStmt = $conn->prepare("
    SELECT s.*, c.class_name 
    FROM students s
    LEFT JOIN classes c ON s.class_id = c.id
    WHERE s.parent_id = ?
    ORDER BY s.id DESC
");
$studentsStmt->execute([$id]);
$students = $studentsStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ملف ولي الأمر - معهد الخليل</title>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
    .page-header{
        display:flex;
        justify-content:space-between;
        align-items:center;
        margin-top:25px;
        flex-wrap:wrap;
        gap:15px;
    }
    .page-header h2{ color:var(--primary); font-size:22px; }

    .btn-back{
        background:#f3f4f6;
        color:#64748b;
        text-decoration:none;
        padding:10px 20px;
        border-radius:12px;
        font-size:14px;
        font-weight:600;
        display:flex;
        align-items:center;
        gap:8px;
        transition:.3s;
    }
    .btn-back:hover{ background:#e2e8f0; }

    .btn-edit{
        background:var(--secondary);
        color:white;
        text-decoration:none;
        padding:10px 20px;
        border-radius:12px;
        font-size:14px;
        font-weight:600;
        display:flex;
        align-items:center;
        gap:8px;
        transition:.3s;
    }
    .btn-edit:hover{ opacity:.9; transform:translateY(-2px); }

    .btn-notify-trigger {
        background: #0d9488;
        color: white;
        border: none;
        padding: 10px 20px;
        border-radius: 12px;
        font-size: 14px;
        font-weight: 600;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 8px;
        transition: .3s;
    }
    .btn-notify-trigger:hover { background: #0f766e; }

    .btn-gen{
        background:#3b82f6;
        color:white;
        border:none;
        padding:10px 16px;
        border-radius:10px;
        font-size:13px;
        font-weight:600;
        cursor:pointer;
        display:inline-flex;
        align-items:center;
        gap:6px;
        transition:.2s;
    }
    .btn-gen:hover{ background:#2563eb; }

    .info-card{
        background:white;
        border-radius:18px;
        padding:25px;
        margin-top:20px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
    }
    .info-card h3{
        color:var(--primary);
        font-size:17px;
        margin-bottom:20px;
        padding-bottom:12px;
        border-bottom:2px solid #f3f4f6;
        display:flex;
        align-items:center;
        gap:10px;
    }
    .info-grid{
        display:grid;
        grid-template-columns:repeat(auto-fit,minmax(220px,1fr));
        gap:15px;
    }
    .info-item{
        background:#f9fafb;
        padding:15px;
        border-radius:12px;
    }
    .info-item .lbl{
        font-size:12px;
        color:var(--gray);
        font-weight:600;
        margin-bottom:6px;
    }
    .info-item .val{
        font-size:16px;
        color:var(--primary);
        font-weight:500;
        display:flex;
        align-items:center;
        gap:8px;
    }
    .info-item .val i{ color:var(--secondary); font-size:14px; }

    .status-badge{
        padding:5px 14px;
        border-radius:20px;
        font-size:12px;
        font-weight:600;
        display:inline-block;
    }
    .status-badge.active   { background:#d1fae5; color:#065f46; }
    .status-badge.pending  { background:#fef3c7; color:#92400e; }
    .status-badge.inactive { background:#fee2e2; color:#991b1b; }

    .fee-box{
        background:#f9fafb;
        padding:15px;
        border-radius:12px;
        text-align:center;
    }
    .fee-box .fee-lbl{ font-size:12px; color:var(--gray); font-weight:600; margin-bottom:6px; }
    .fee-box .fee-val{ font-size:22px; font-weight:700; color:var(--primary); }
    .fee-box.total{ background:var(--primary); }
    .fee-box.total .fee-lbl{ color:#94a3b8; }
    .fee-box.total .fee-val{ color:white; }

    .profile-table{ width:100%; border-collapse:collapse; margin-top:10px; }
    .profile-table th{
        text-align:right;
        padding:12px;
        font-size:13px;
        color:var(--gray);
        border-bottom:2px solid #f3f4f6;
    }
    .profile-table td{
        padding:12px;
        font-size:14px;
        color:#334155;
        border-bottom:1px solid #f3f4f6;
    }
    .badge{ padding:5px 12px; border-radius:20px; font-size:12px; font-weight:600; }
    .badge-active   { background:#d1fae5; color:#065f46; }
    .badge-suspended{ background:#fee2e2; color:#991b1b; }

    .empty-box{
        text-align:center;
        padding:35px;
        color:var(--gray);
        font-size:14px;
    }
    .empty-box i{ font-size:35px; display:block; margin-bottom:10px; opacity:.4; }

    .header-actions{ display:flex; gap:10px; }
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>ملف ولي الأمر... </h2>
        
        <div class="header-right">

            <div class="profile-wrapper">
                <div class="profile" id="profileBtn">
                    <i class="fas fa-user"></i>
                    <span><?php echo htmlspecialchars($_SESSION['username']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                <div class="profile-menu" id="profileMenu">
                    <a href="#"><i class="fas fa-user"></i> الملف الشخصي</a>
                    <a href="#"><i class="fas fa-lock"></i> تغيير كلمة المرور</a>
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

    <div class="page-header">
        <h2><i class="fas fa-id-card"></i> ملف ولي الأمر</h2>
        <div class="header-actions">
            <button type="button" class="btn-notify-trigger" onclick='openNotifyModal({
                    parentIds: [<?= (int)$id ?>],
                    title: "إرسال رسالة — <?= htmlspecialchars(addslashes($parent["full_name"])) ?>",
                    logType: "individual",
                    templateType: "general",
                    recipientNames: [<?= json_encode($parent["full_name"], JSON_UNESCAPED_UNICODE) ?>]
                })'>
                <i class="fas fa-paper-plane"></i> إرسال رسالة
            </button>
            <a href="edit_parent.php?id=<?= $id ?>" class="btn-edit">
                <i class="fas fa-pen"></i> تعديل
            </a>
            <a href="parents.php" class="btn-back">
                <i class="fas fa-arrow-right"></i> العودة
            </a>
        </div>
    </div>

    <!-- معلومات ولي الأمر -->
    <div class="info-card">
        <h3><i class="fas fa-user"></i> معلومات ولي الأمر</h3>
        <div class="info-grid">
            <div class="info-item">
                <div class="lbl">الكود التعريفي</div>
                <div class="val"><i class="fas fa-barcode"></i><?= htmlspecialchars($parent['parent_code']) ?></div>
            </div>
            <div class="info-item">
                <div class="lbl">الاسم الكامل</div>
                <div class="val">
                    <i class="fas fa-user"></i>
                    <span id="p_full_name"><?= htmlspecialchars($parent['full_name']) ?></span>
                </div>
            </div>
            <div class="info-item">
                <div class="lbl">رقم الهاتف</div>
                <div class="val">
                    <i class="fas fa-phone"></i>
                    <span id="p_phone"><?= htmlspecialchars($parent['phone']) ?></span>
                </div>
            </div>
            <div class="info-item">
                <div class="lbl">هاتف إضافي</div>
                <div class="val"><i class="fas fa-phone-alt"></i><?= htmlspecialchars($parent['phone2'] ?? '—') ?></div>
            </div>
            <div class="info-item">
                <div class="lbl">العنوان</div>
                <div class="val"><i class="fas fa-map-marker-alt"></i><?= htmlspecialchars($parent['address'] ?? '—') ?></div>
            </div>
            <div class="info-item">
                <div class="lbl">الحالة</div>
                <div class="val">
                    <span class="status-badge <?= $parent['status'] ?>">
                        <?php
                        $statusLabel = ['active'=>'نشط','pending'=>'قيد الانتظار','inactive'=>'غير نشط'];
                        echo $statusLabel[$parent['status']] ?? $parent['status'];
                        ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <?php if ($account_error): ?>
        <div class="status-badge inactive" style="display:block;padding:14px 18px;border-radius:12px;margin-top:20px;font-size:14px;">
            <i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($account_error) ?>
        </div>
    <?php endif; ?>
    <?php if ($account_success): ?>
        <div class="status-badge active" style="display:block;padding:14px 18px;border-radius:12px;margin-top:20px;font-size:14px;">
            <i class="fas fa-circle-check"></i> <?= htmlspecialchars($account_success) ?>
        </div>
    <?php endif; ?>

    <!-- حساب دخول ولي الأمر (Parent Portal Login) -->
    <div class="info-card">
        <h3><i class="fas fa-key"></i> حساب دخول بوابة أولياء الأمور</h3>

        <?php if ($parent_account): ?>
            <div class="info-grid" style="margin-bottom:20px;">
                <div class="info-item">
                    <div class="lbl">اسم المستخدم</div>
                    <div class="val"><i class="fas fa-user"></i><?= htmlspecialchars($parent_account['username']) ?></div>
                </div>
                <div class="info-item">
                    <div class="lbl">حالة الحساب</div>
                    <div class="val">
                        <span class="status-badge <?= $parent_account['status'] === 'active' ? 'active' : 'inactive' ?>">
                            <?= $parent_account['status'] === 'active' ? 'نشط' : 'غير نشط' ?>
                        </span>
                    </div>
                </div>
                <div class="info-item">
                    <div class="lbl">تاريخ الإنشاء</div>
                    <div class="val"><i class="fas fa-calendar"></i><?= htmlspecialchars($parent_account['created_at']) ?></div>
                </div>
            </div>

            <form method="POST" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="account_action" value="reset_password">
                <div style="flex:1;min-width:180px;">
                    <label style="display:block;font-size:12px;color:var(--gray);font-weight:600;margin-bottom:6px;">اسم المستخدم</label>
                    <input type="text" name="acc_username" required value="<?= htmlspecialchars($parent_account['username']) ?>"
                           style="width:100%;padding:10px 14px;border-radius:10px;border:1px solid #e2e8f0;">
                </div>
                <div style="flex:1;min-width:180px;">
                    <label style="display:block;font-size:12px;color:var(--gray);font-weight:600;margin-bottom:6px;">كلمة مرور جديدة</label>
                    <input type="text" name="acc_password" id="pass_reset_field" required minlength="8"
                           placeholder="8 خانات على الأقل"
                           style="width:100%;padding:10px 14px;border-radius:10px;border:1px solid #e2e8f0;">
                </div>
                <button type="button" class="btn-gen" onclick="generateSmartPassword()">
                    <i class="fas fa-wand-magic-sparkles"></i> Generate
                </button>
                <button type="submit" class="btn-edit" style="border:none;cursor:pointer;">
                    <i class="fas fa-rotate"></i> إعادة تعيين بيانات الدخول
                </button>
            </form>

        <?php else: ?>
            <p style="color:var(--gray);font-size:13.5px;margin-bottom:16px;">
                لا يملك ولي الأمر حساب دخول حتى الآن. أنشئ له حساباً ليتمكن من متابعة أبنائه (الحضور، القرآن، النتائج، الرسوم، الإشعارات).
            </p>
            <form method="POST" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="account_action" value="create_login">
                <div style="flex:1;min-width:180px;">
                    <label style="display:block;font-size:12px;color:var(--gray);font-weight:600;margin-bottom:6px;">اسم المستخدم</label>
                    <input type="text" name="acc_username" required
                           style="width:100%;padding:10px 14px;border-radius:10px;border:1px solid #e2e8f0;">
                </div>
                <div style="flex:1;min-width:180px;">
                    <label style="display:block;font-size:12px;color:var(--gray);font-weight:600;margin-bottom:6px;">كلمة المرور</label>
                    <input type="text" name="acc_password" id="pass_create_field" required minlength="8"
                           placeholder="8 خانات على الأقل"
                           style="width:100%;padding:10px 14px;border-radius:10px;border:1px solid #e2e8f0;">
                </div>
                <button type="button" class="btn-gen" onclick="generateSmartPassword()">
                    <i class="fas fa-wand-magic-sparkles"></i> Generate
                </button>
                <button type="submit" class="btn-edit" style="border:none;cursor:pointer;">
                    <i class="fas fa-user-plus"></i> إنشاء حساب دخول
                </button>
            </form>
        <?php endif; ?>
    </div>

    <!-- العقد المالي -->
    <div class="info-card">
        <h3><i class="fas fa-file-contract"></i> العقد المالي</h3>
        <div class="info-grid">
            <div class="fee-box">
                <div class="fee-lbl">رسوم التعليم</div>
                <div class="fee-val">$<?= number_format($contract['education_fee'] ?? 0, 2) ?></div>
            </div>
            <div class="fee-box">
                <div class="fee-lbl">رسوم النقل</div>
                <div class="fee-val">$<?= number_format($contract['transport_fee'] ?? 0, 2) ?></div>
            </div>
            <div class="fee-box">
                <div class="fee-lbl">رسوم الغداء</div>
                <div class="fee-val">$<?= number_format($contract['lunch_fee'] ?? 0, 2) ?></div>
            </div>
            <div class="fee-box total">
                <div class="fee-lbl">الإجمالي</div>
                <div class="fee-val">$<?= number_format($contract['total_fee'] ?? 0, 2) ?></div>
            </div>
        </div>
    </div>

    <!-- الطلاب المرتبطون -->
    <div class="info-card">
        <h3><i class="fas fa-user-graduate"></i> الطلاب المرتبطون (<?= count($students) ?>)</h3>
        <?php if(count($students) > 0): ?>
            <table class="profile-table">
                <thead>
                    <tr>
                        <th>كود الطالب</th>
                        <th>اسم الطالب</th>
                        <th>الجنس</th>
                        <th>الفصل</th>
                        <th>الحالة</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($students as $student): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($student['student_code']) ?></strong></td>
                        <td><?= htmlspecialchars($student['full_name']) ?></td>
                        <td><?= $student['gender'] == 'Male' ? 'ذكر' : 'أنثى' ?></td>
                        <td><?= htmlspecialchars($student['class_name'] ?? 'غير محدد') ?></td>
                        <td>
                            <span class="badge <?= ($student['status'] ?? 'active') == 'active' ? 'badge-active' : 'badge-suspended' ?>">
                                <?= ($student['status'] ?? 'active') == 'active' ? 'نشط' : 'موقوف' ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="empty-box">
                <i class="fas fa-user-slash"></i>
                لا يوجد طلاب مرتبطون بهذا ولي الأمر حالياً
            </div>
        <?php endif; ?>
    </div>

    <!-- المدفوعات -->
    <div class="info-card">
        <h3><i class="fas fa-money-bill-wave"></i> المدفوعات</h3>
        <div class="empty-box">
            <i class="fas fa-receipt"></i>
            لا توجد مدفوعات مسجلة حالياً
        </div>
    </div>

    <!-- آخر الرسائل المرسلة لهذا الولي -->
    <div class="info-card">
        <h3><i class="fas fa-comment-dots"></i> آخر الرسائل المرسلة</h3>
        <?php if (empty($parentMessages)): ?>
            <div class="empty-box">
                <i class="fas fa-inbox"></i>
                لم يتم إرسال أي رسالة لهذا الولي بعد
            </div>
        <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:10px;">
                <?php
                $channelLabels = ['sms' => 'SMS', 'in_app' => 'داخل التطبيق', 'both' => 'SMS + تطبيق'];
                foreach ($parentMessages as $m):
                ?>
                <div style="border:1px solid #f1f5f9; border-radius:12px; padding:12px 14px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px; flex-wrap:wrap; gap:6px;">
                        <span class="status-badge <?= $m['status'] === 'success' ? 'active' : 'inactive' ?>">
                            <?= $m['status'] === 'success' ? 'تم الإرسال' : 'فشل' ?>
                        </span>
                        <small style="color:#94a3b8;">
                            <?= htmlspecialchars($channelLabels[$m['channel']] ?? 'SMS') ?> ·
                            <?= htmlspecialchars($m['created_at']) ?> ·
                            <?= htmlspecialchars($m['sent_by_name'] ?? '—') ?>
                        </small>
                    </div>
                    <p style="font-size:13.5px; color:#334155; margin:0;"><?= nl2br(htmlspecialchars($m['message_body'])) ?></p>
                </div>
                <?php endforeach; ?>
            </div>
            <a href="communication.php" style="display:inline-block; margin-top:12px; font-size:12.5px; color:#0A192F; font-weight:600;">
                <i class="fas fa-clock-rotate-left"></i> عرض السجل الكامل في الإعدادات
            </a>
        <?php endif; ?>
    </div>

</div>

<?php $notify_comm_path = 'communication.php'; include('../includes/notify_modal.php'); ?>

<script src="../assets/js/dashboard.js"></script>
<script src="../assets/js/notify-widget.js"></script>

<!-- Smart Password Generator JS Logic -->
<script>
function generateSmartPassword() {
    const fullNameElem = document.getElementById('p_full_name');
    const phoneElem = document.getElementById('p_phone');

    const fullName = fullNameElem ? (fullNameElem.value || fullNameElem.innerText || '').trim() : '';
    const phone = phoneElem ? (phoneElem.value || phoneElem.innerText || '').trim() : '';

    // 1. Soo saarida magaca hore
    const firstName = fullName.split(' ')[0] || '';

    // 2. Soo saarida 3-da nambar ee ugu dambeeya taleefanka
    const digitsOnly = phone.replace(/\D/g, '');
    const last3Phone = digitsOnly.length >= 3 ? digitsOnly.slice(-3) : digitsOnly;

    // 3. Dhalinta password-ka qaabka loo cayimay
    const generatedPassword = 'Al-khaliil@' + firstName + last3Phone;

    // 4. Gelinta field-ka furan (#pass_create_field ama #pass_reset_field)
    const createField = document.getElementById('pass_create_field');
    const resetField  = document.getElementById('pass_reset_field');

    if (createField) {
        createField.value = generatedPassword;
    }
    if (resetField) {
        resetField.value = generatedPassword;
    }
}
</script>
</body>
</html>