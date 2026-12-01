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

$success = '';
$error   = '';

if(isset($_POST['save_parent'])){
    try{
        $conn->beginTransaction();

        $full_name     = trim($_POST['full_name']);
        $phone         = trim($_POST['phone']);
        $phone2        = trim($_POST['phone2']);
        $address       = trim($_POST['address']);
        $notes         = trim($_POST['notes']);
        $education_fee = floatval($_POST['education_fee']);
        $transport_fee = floatval($_POST['transport_fee']);
        $lunch_fee     = floatval($_POST['lunch_fee']);
        $total_fee     = $education_fee + $transport_fee + $lunch_fee;

        if(empty($full_name)) throw new Exception("اسم ولي الأمر مطلوب");
        if(empty($phone))     throw new Exception("رقم الهاتف مطلوب");

        $year  = date("Y");
        $last  = $conn->query("SELECT id FROM parents ORDER BY id DESC LIMIT 1")->fetch();
        $next  = $last ? $last['id'] + 1 : 1;
        $parent_code = "PAR-" . $year . "-" . str_pad($next, 4, "0", STR_PAD_LEFT);

        $conn->prepare("
            INSERT INTO parents (parent_code,full_name,phone,phone2,address,notes,status)
            VALUES (?,?,?,?,?,?,'pending')
        ")->execute([$parent_code,$full_name,$phone,$phone2,$address,$notes]);

        $parent_id = $conn->lastInsertId();

        $conn->prepare("
            INSERT INTO contracts (parent_id,education_fee,transport_fee,lunch_fee,total_fee,start_date)
            VALUES (?,?,?,?,?,CURDATE())
        ")->execute([$parent_id,$education_fee,$transport_fee,$lunch_fee,$total_fee]);

        $conn->commit();
        $success = "تمت إضافة ولي الأمر بنجاح! الكود: <strong>$parent_code</strong>";

    } catch(Exception $e){
        $conn->rollBack();
        error_log('[admin/add_parent.php] ' . $e->getMessage());
        $error = 'حدث خطأ في النظام. حاول مرة أخرى.';
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>إضافة ولي أمر - معهد الخليل</title>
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

    /* Wizard steps */
    .wizard-steps{
        display:flex;
        background:white;
        border-radius:18px;
        padding:20px 25px;
        margin-top:20px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
        gap:10px;
    }
    .wizard-step{
        flex:1;
        text-align:center;
        font-size:14px;
        font-weight:600;
        color:var(--gray);
        padding-bottom:12px;
        border-bottom:3px solid #e2e8f0;
        transition:.3s;
        display:flex;
        align-items:center;
        justify-content:center;
        gap:8px;
    }
    .wizard-step.active{
        color:var(--secondary);
        border-bottom-color:var(--secondary);
    }

    .wizard-page{ display:none; }
    .wizard-page.active{ display:block; }

    .form-card{
        background:white;
        border-radius:18px;
        padding:28px;
        margin-top:20px;
        box-shadow:0 5px 20px rgba(0,0,0,.06);
    }
    .form-card h3{
        color:var(--primary);
        font-size:17px;
        margin-bottom:20px;
        padding-bottom:12px;
        border-bottom:2px solid #f3f4f6;
        display:flex;
        align-items:center;
        gap:10px;
    }
    .form-grid{
        display:grid;
        grid-template-columns:repeat(auto-fit,minmax(260px,1fr));
        gap:18px;
    }
    .form-group{ display:flex; flex-direction:column; gap:7px; }
    .form-group label{ font-size:13px; font-weight:600; color:var(--primary); }
    .form-group input,
    .form-group textarea{
        padding:12px 15px;
        border:1px solid #e2e8f0;
        border-radius:10px;
        outline:none;
        font-size:14px;
        background:#f9fafb;
        transition:.3s;
        font-family:'Alexandria',sans-serif;
    }
    .form-group input:focus,
    .form-group textarea:focus{
        border-color:var(--secondary);
        background:white;
    }
    .form-group textarea{ resize:vertical; min-height:90px; }
    .full-width{ grid-column:1 / -1; }

    .total-box{
        background:var(--primary);
        padding:20px;
        text-align:center;
        border-radius:14px;
        color:white;
        grid-column:1 / -1;
    }
    .total-box .total-lbl{ font-size:13px; color:#94a3b8; margin-bottom:6px; }
    .total-box .total-val{ font-size:28px; font-weight:700; }

    .btn-row{ margin-top:25px; display:flex; gap:12px; flex-wrap:wrap; }

    .btn-next{
        background:var(--secondary);
        color:white;
        border:none;
        padding:13px 30px;
        border-radius:12px;
        font-size:15px;
        font-weight:600;
        cursor:pointer;
        transition:.3s;
        display:flex;
        align-items:center;
        gap:8px;
    }
    .btn-next:hover{ opacity:.9; transform:translateY(-2px); }

    .btn-prev{
        background:#f3f4f6;
        color:#64748b;
        border:none;
        padding:13px 30px;
        border-radius:12px;
        font-size:15px;
        font-weight:600;
        cursor:pointer;
        display:flex;
        align-items:center;
        gap:8px;
        transition:.3s;
    }
    .btn-prev:hover{ background:#e2e8f0; }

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
    }

    .alert{ padding:15px 20px; border-radius:12px; margin-top:20px; font-size:14px; }
    .alert-success{ background:#d1fae5; color:#065f46; border-right:4px solid var(--secondary); }
    .alert-error  { background:#fee2e2; color:#991b1b; border-right:4px solid #ef4444; }
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>إضافة ولي أمر جديد.... </h2>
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
        <h2><i class="fas fa-user-plus"></i> إضافة ولي أمر جديد</h2>
        <a href="parents.php" class="btn-back">
            <i class="fas fa-arrow-right"></i> العودة للقائمة
        </a>
    </div>

    <?php if($success): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $success ?></div>
    <?php endif; ?>
    <?php if($error): ?>
        <div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> <?= $error ?></div>
    <?php endif; ?>

    <!-- Wizard Steps Indicator -->
    <div class="wizard-steps">
        <div class="wizard-step active" id="step-indicator-1">
            <i class="fas fa-user"></i> معلومات ولي الأمر
        </div>
        <div class="wizard-step" id="step-indicator-2">
            <i class="fas fa-file-contract"></i> الاتفاق المالي
        </div>
    </div>

    <form method="POST" id="wizard-form">

        <!-- الخطوة 1 -->
        <div class="wizard-page active" id="step-1">
            <div class="form-card">
                <h3><i class="fas fa-user"></i> معلومات ولي الأمر</h3>
                <div class="form-grid">
                    <div class="form-group">
                        <label>اسم ولي الأمر *</label>
                        <input type="text" name="full_name" id="full_name" placeholder="الاسم الكامل" required>
                    </div>
                    <div class="form-group">
                        <label>رقم الهاتف *</label>
                        <input type="text" name="phone" id="phone" placeholder="رقم الهاتف" required>
                    </div>
                    <div class="form-group">
                        <label>رقم إضافي</label>
                        <input type="text" name="phone2" placeholder="رقم إضافي">
                    </div>
                    <div class="form-group">
                        <label>العنوان</label>
                        <input type="text" name="address" placeholder="العنوان">
                    </div>
                    <div class="form-group full-width">
                        <label>ملاحظات</label>
                        <textarea name="notes" placeholder="أي ملاحظات إضافية..."></textarea>
                    </div>
                </div>
            </div>
            <div class="btn-row">
                <button type="button" class="btn-next" onclick="nextStep()">
                    التالي <i class="fas fa-arrow-left"></i>
                </button>
            </div>
        </div>

        <!-- الخطوة 2 -->
        <div class="wizard-page" id="step-2">
            <div class="form-card">
                <h3><i class="fas fa-file-contract"></i> الاتفاق المالي</h3>
                <div class="form-grid">
                    <div class="form-group">
                        <label>رسوم التعليم ($)</label>
                        <input type="number" step="0.01" id="education_fee" name="education_fee" placeholder="0.00" value="0">
                    </div>
                    <div class="form-group">
                        <label>رسوم النقل ($)</label>
                        <input type="number" step="0.01" id="transport_fee" name="transport_fee" placeholder="0.00" value="0">
                    </div>
                    <div class="form-group">
                        <label>رسوم الغداء ($)</label>
                        <input type="number" step="0.01" id="lunch_fee" name="lunch_fee" placeholder="0.00" value="0">
                    </div>
                    <div class="total-box">
                        <div class="total-lbl">الإجمالي</div>
                        <div class="total-val">$<span id="total_fee">0.00</span></div>
                    </div>
                </div>
            </div>
            <div class="btn-row">
                <button type="submit" name="save_parent" class="btn-next">
                    <i class="fas fa-save"></i> حفظ البيانات
                </button>
                <button type="button" class="btn-prev" onclick="prevStep()">
                    <i class="fas fa-arrow-right"></i> السابق
                </button>
            </div>
        </div>

    </form>

</div>

<script src="../assets/js/dashboard.js"></script>
<script>
    function nextStep(){
        const fullName = document.getElementById('full_name');
        const phone    = document.getElementById('phone');
        if(!fullName.checkValidity()){ fullName.reportValidity(); return; }
        if(!phone.checkValidity())   { phone.reportValidity();    return; }

        document.getElementById('step-1').classList.remove('active');
        document.getElementById('step-2').classList.add('active');
        document.getElementById('step-indicator-1').classList.remove('active');
        document.getElementById('step-indicator-2').classList.add('active');
    }

    function prevStep(){
        document.getElementById('step-2').classList.remove('active');
        document.getElementById('step-1').classList.add('active');
        document.getElementById('step-indicator-2').classList.remove('active');
        document.getElementById('step-indicator-1').classList.add('active');
    }

    const education = document.getElementById('education_fee');
    const transport = document.getElementById('transport_fee');
    const lunch     = document.getElementById('lunch_fee');
    const total     = document.getElementById('total_fee');

    function calculateTotal(){
        total.innerText = (
            (parseFloat(education.value) || 0) +
            (parseFloat(transport.value) || 0) +
            (parseFloat(lunch.value)     || 0)
        ).toFixed(2);
    }

    education.addEventListener('input', calculateTotal);
    transport.addEventListener('input', calculateTotal);
    lunch.addEventListener('input',     calculateTotal);
</script>
</body>
</html>