<?php
session_start();

require_once __DIR__ . '/../includes/csrf.php';
require_once('../db.php');
require_once '../includes/auth.php';

/* ============================================================
   1) الأمان: التحقق من تسجيل الدخول والـ Role + CSRF + Headers
   ============================================================ */
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: ../login.php");
    exit();
}

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../dashboard.php");
    exit();
}

// إنشاء CSRF Token في حال عدم وجوده
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = false;

/* ============================================================
   2) دالة لتوليد الكود التلقائي حسب الدور
   ============================================================ */
function generateCode($conn, $role) {
    $year = date('Y');
    $prefixMap = [
        'teacher'      => 'TCH',
        'admin'        => 'ADM',
        'accountant'   => 'ACC',
        'receptionist' => 'REC'
    ];
    $prefix = $prefixMap[$role] ?? 'USR';

    if ($role === 'teacher') {
        $sql = "SELECT teacher_code FROM teachers WHERE teacher_code LIKE :pattern ORDER BY id DESC LIMIT 1";
    } else {
        $sql = "SELECT staff_code FROM staff_details WHERE staff_code LIKE :pattern ORDER BY id DESC LIMIT 1";
    }
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([':pattern' => "$prefix-$year-%"]);
    $lastCode = $stmt->fetchColumn();

    if ($lastCode) {
        $lastNumber = (int) substr($lastCode, -4);
        $newNumber  = $lastNumber + 1;
    } else {
        $newNumber = 1;
    }
    $paddedNumber = str_pad($newNumber, 4, '0', STR_PAD_LEFT);
    return "$prefix-$year-$paddedNumber";
}

/* ============================================================
   3) معالجة الفورم عند الإرسال (POST) مع حماية CSRF و Upload Safe
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // التحقق من صحة رمز CSRF Token
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("طلب غير مصرح به (CSRF Violation)");
    }

    $username  = trim($_POST['username'] ?? '');
    $password  = $_POST['password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $role      = $_POST['role'] ?? '';
    $phone     = trim($_POST['phone'] ?? '');
    $email     = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL) ? trim($_POST['email']) : null;
    $dob       = !empty($_POST['dob']) ? $_POST['dob'] : null;
    $salary    = is_numeric($_POST['salary'] ?? 0) ? $_POST['salary'] : 0;
    $hire_date = !empty($_POST['hire_date']) ? $_POST['hire_date'] : null;
    $class_id  = filter_var($_POST['class_id'] ?? null, FILTER_VALIDATE_INT) ?: null;

    // ---- حقول الضامن (Guarantor Fields) ----
    $guarantor_name     = trim($_POST['guarantor_name'] ?? '');
    $guarantor_phone    = trim($_POST['guarantor_phone'] ?? '');
    $guarantor_job      = trim($_POST['guarantor_job'] ?? '');
    $guarantor_location = trim($_POST['guarantor_location'] ?? '');

    /* ---- التحقق من صحة البيانات ---- */
    if ($username === '') $errors[] = "اسم المستخدم مطلوب";
    if ($password === '') $errors[] = "كلمة المرور مطلوبة";
    if (strlen($password) < 8) $errors[] = "كلمة المرور يجب أن لا تقل عن 8 خانات";
    if ($full_name === '') $errors[] = "الاسم الكامل مطلوب";
    if (!in_array($role, ['admin','teacher','accountant','receptionist'], true)) {
        $errors[] = "الرجاء اختيار دور صحيح";
    }
    
    if ($role === 'teacher') {
        if ($guarantor_name === '') $errors[] = "اسم الضامن مطلوب";
        if ($guarantor_phone === '') $errors[] = "رقم هاتف الضامن مطلوب";
    }

    if (empty($errors)) {
        $checkStmt = $conn->prepare("SELECT id FROM users WHERE username = :username");
        $checkStmt->execute([':username' => $username]);
        if ($checkStmt->fetch()) {
            $errors[] = "اسم المستخدم هذا مستخدم بالفعل، الرجاء اختيار اسم آخر";
        }
    }

    /* ---- معالجة آمنة لرفع الصورة ---- */
    $imageName = null;
    if (empty($errors) && isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $allowedExtMime = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp'
        ];

        $fileTmp  = $_FILES['image']['tmp_name'];
        $fileSize = $_FILES['image']['size'];
        $fileExt  = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));

        // فحص نوع MIME الحقيقي
        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = finfo_file($finfo, $fileTmp);
        finfo_close($finfo);

        if (!array_key_exists($fileExt, $allowedExtMime) || $allowedExtMime[$fileExt] !== $realMime) {
            $errors[] = "صيغة الصورة غير مدعومة أو ملف غير آمن";
        } elseif ($fileSize > 2 * 1024 * 1024) {
            $errors[] = "حجم الصورة يجب ألا يتجاوز 2 ميجابايت";
        } else {
            $imageName = 'user_' . bin2hex(random_bytes(10)) . '.' . $fileExt;
            $uploadDir = realpath(__DIR__ . '/../uploads');
            if (!$uploadDir) {
                mkdir(__DIR__ . '/../uploads', 0755, true);
                $uploadDir = realpath(__DIR__ . '/../uploads');
            }
            move_uploaded_file($fileTmp, $uploadDir . '/' . $imageName);
        }
    }

    /* ---- معالجة آمنة لرفع ورقة الضمان ---- */
    $guarantorFormName = null;
    if (empty($errors) && $role === 'teacher' && isset($_FILES['guarantor_form']) && $_FILES['guarantor_form']['error'] === UPLOAD_ERR_OK) {
        $allowedFormExtMime = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'pdf'  => 'application/pdf'
        ];

        $formTmp  = $_FILES['guarantor_form']['tmp_name'];
        $formSize = $_FILES['guarantor_form']['size'];
        $formExt  = strtolower(pathinfo($_FILES['guarantor_form']['name'], PATHINFO_EXTENSION));

        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = finfo_file($finfo, $formTmp);
        finfo_close($finfo);

        if (!array_key_exists($formExt, $allowedFormExtMime) || $allowedFormExtMime[$formExt] !== $realMime) {
            $errors[] = "صيغة مستند الضمان غير مدعومة أو ملف غير آمن";
        } elseif ($formSize > 5 * 1024 * 1024) {
            $errors[] = "حجم مستند الضمان يجب ألا يتجاوز 5 ميجابايت";
        } else {
            $guarantorFormName = 'guarantor_' . bin2hex(random_bytes(10)) . '.' . $formExt;
            $uploadDir = realpath(__DIR__ . '/../uploads');
            move_uploaded_file($formTmp, $uploadDir . '/' . $guarantorFormName);
        }
    }

    /* ---- بدء عملية الحفظ ---- */
    if (empty($errors)) {
        try {
            $conn->beginTransaction();

            $hashedPassword = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            $sqlUser = "INSERT INTO users (username, password, full_name, role, status) VALUES (:username, :password, :full_name, :role, 'active')";
            $stmtUser = $conn->prepare($sqlUser);
            $stmtUser->execute([':username' => $username, ':password' => $hashedPassword, ':full_name' => $full_name, ':role' => $role]);
            
            $newUserId = $conn->lastInsertId();
            $generatedCode = generateCode($conn, $role);

            if ($role === 'teacher') {
                $sqlTeacher = "INSERT INTO teachers 
                    (user_id, teacher_code, phone, email, image, dob, salary, hire_date, class_id, status, guarantor_name, guarantor_phone, guarantor_job, guarantor_location, guarantor_form) 
                    VALUES 
                    (:user_id, :teacher_code, :phone, :email, :image, :dob, :salary, :hire_date, :class_id, 'active', :g_name, :g_phone, :g_job, :g_loc, :g_form)";
                
                $stmtTeacher = $conn->prepare($sqlTeacher);
                $stmtTeacher->execute([
                    ':user_id' => $newUserId, ':teacher_code' => $generatedCode, ':phone' => $phone ?: null, ':email' => $email,
                    ':image' => $imageName, ':dob' => $dob, ':salary' => $salary, ':hire_date' => $hire_date, ':class_id' => $class_id,
                    ':g_name' => $guarantor_name, ':g_phone' => $guarantor_phone, ':g_job' => $guarantor_job ?: null, ':g_loc' => $guarantor_location ?: null, ':g_form' => $guarantorFormName
                ]);
            } else {
                $sqlStaff = "INSERT INTO staff_details (user_id, staff_code, phone, email, image, dob, salary, hire_date) VALUES (:user_id, :staff_code, :phone, :email, :image, :dob, :salary, :hire_date)";
                $stmtStaff = $conn->prepare($sqlStaff);
                $stmtStaff->execute([':user_id' => $newUserId, ':staff_code' => $generatedCode, ':phone' => $phone ?: null, ':email' => $email, ':image' => $imageName, ':dob' => $dob, ':salary' => $salary, ':hire_date' => $hire_date]);
            }

            $conn->commit();
            $success = true;
            $generatedCodeDisplay = $generatedCode;
        } catch (PDOException $e) {
            $conn->rollBack();
            error_log("Database Error in add_user.php: " . $e->getMessage()); // تسجيل الخطأ في log الخادم بدلاً من كشفه للمستخدم
            
            $uploadDir = realpath(__DIR__ . '/../uploads');
            if ($imageName && file_exists($uploadDir . '/' . $imageName)) { unlink($uploadDir . '/' . $imageName); }
            if ($guarantorFormName && file_exists($uploadDir . '/' . $guarantorFormName)) { unlink($uploadDir . '/' . $guarantorFormName); }
            
            $errors[] = "حدث خطأ غير متوقع أثناء حفظ البيانات. يرجى المحاولة لاحقاً.";
        }
    }
}

$classes = [];
try {
    $classesStmt = $conn->query("SELECT id, class_name FROM classes ORDER BY class_name ASC");
    $classes = $classesStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { 
    error_log("Error fetching classes: " . $e->getMessage());
    $classes = []; 
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إضافة مستخدم جديد - معهد الخليل</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .form-container { background: white; border-radius: 18px; padding: 30px; margin-top: 25px; box-shadow: 0 5px 20px rgba(0,0,0,.06); }
        .wizard-steps { display: flex; justify-content: space-between; margin-bottom: 30px; position: relative; max-width: 600px; margin-left: auto; margin-right: auto; }
        .wizard-steps::before { content: ""; position: absolute; top: 20px; left: 0; right: 0; height: 3px; background: #e2e8f0; z-index: 1; }
        .wizard-step { position: relative; z-index: 2; display: flex; flex-direction: column; align-items: center; gap: 8px; flex: 1; }
        .step-icon { width: 40px; height: 40px; border-radius: 50%; background: #e2e8f0; color: #64748b; display: flex; align-items: center; justify-content: center; font-weight: bold; transition: 0.3s; border: 3px solid white; }
        .wizard-step.active .step-icon { background: var(--secondary); color: white; box-shadow: 0 0 0 4px rgba(0,0,0,0.05); }
        .wizard-step.completed .step-icon { background: #10b981; color: white; }
        .step-label { font-size: 13px; font-weight: 600; color: #64748b; }
        .wizard-step.active .step-label { color: var(--primary); }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; margin-top: 20px; }
        .form-group { display: flex; flex-direction: column; gap: 8px; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-group label { font-weight: 600; color: var(--primary); font-size: 14px; }
        .form-group label .required { color: #ef4444; margin-right: 4px; }
        .form-group input, .form-group select { padding: 12px 15px; border: 1px solid #e2e8f0; border-radius: 10px; outline: none; font-size: 14px; transition: .3s; background: #f9fafb; }
        .form-group input:focus, .form-group select:focus { border-color: var(--secondary); background: white; }
        .wizard-panel { display: none; }
        .wizard-panel.active { display: block; }
        .submit-row { margin-top: 25px; display: flex; justify-content: space-between; border-top: 1px solid #f1f5f9; padding-top: 20px; }
        .btn-submit, .btn-next { background: var(--secondary); color: white; border: none; padding: 12px 30px; border-radius: 10px; font-size: 14px; font-weight: 600; cursor: pointer; transition: .3s; display: flex; align-items: center; gap: 8px; }
        .btn-prev { background: #f3f4f6; color: #64748b; border: none; padding: 12px 30px; border-radius: 10px; font-size: 14px; font-weight: 600; cursor: pointer; transition: .3s; }
        .btn-submit:hover, .btn-next:hover { opacity: .9; transform: translateY(-1px); }
        .alert { padding: 15px 20px; border-radius: 12px; margin-top: 20px; font-size: 14px; }
        .alert-success { background: #d1fae5; color: #065f46; border-right: 4px solid #10b981; }
        .alert-error { background: #fee2e2; color: #991b1b; border-right: 4px solid #ef4444; }
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-top: 25px; }
        .page-header h2 { color: var(--primary); font-size: 22px; }
        .image-preview { width: 70px; height: 70px; border-radius: 10px; object-fit: cover; margin-top: 5px; border: 2px solid #e2e8f0; display: none; }
    </style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>إضافة مستخدم جديد....</h2>
        <div class="profile-wrapper">
                <div class="profile" id="profileBtn">
                    <i class="fas fa-user"></i>
                    <span><?php echo htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8'); ?></span>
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
    </header>

    <div class="page-header">
        <h2><i class="fas fa-user-plus"></i> إضافة مستخدم جديد</h2>
        <a href="users_list.php" class="btn-prev" style="text-decoration:none;"><i class="fas fa-arrow-right"></i> &nbsp; العودة</a>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> تم تسجيل المستخدم بنجاح! الكود: <strong><?php echo htmlspecialchars($generatedCodeDisplay, ENT_QUOTES, 'UTF-8'); ?></strong>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <i class="fas fa-exclamation-triangle"></i> الرجاء تصحيح الأخطاء:
            <ul><?php foreach ($errors as $error): ?> <li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li> <?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <div class="wizard-steps">
            <div class="wizard-step active" id="stepIndicator1">
                <div class="step-icon">1</div>
                <div class="step-label">الحساب والدور</div>
            </div>
            <div class="wizard-step" id="stepIndicator2">
                <div class="step-icon">2</div>
                <div class="step-label">البيانات الشخصية</div>
            </div>
            <div class="wizard-step" id="stepIndicator3" style="display:none;">
                <div class="step-icon">3</div>
                <div class="step-label">بيانات الضامن</div>
            </div>
        </div>

        <form action="add_user.php" method="POST" enctype="multipart/form-data" id="userForm">
            <!-- CSRF Token Input -->
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

            <div class="wizard-panel active" id="panel1">
                <div class="form-grid">
                    <div class="form-group">
                        <label>الدور <span class="required">*</span></label>
                        <select name="role" id="roleSelect" required>
                            <option value="">-- اختر الدور --</option>
                            <option value="admin">مدير (Admin)</option>
                            <option value="teacher">معلم (Teacher)</option>
                            <!--<option value="accountant">محاسب (Accountant)</option>
                            <option value="receptionist">موظف استقبال (Receptionist)</option>-->
                        </select>
                    </div>
                    <div class="form-group">
                        <label>اسم المستخدم (Username) <span class="required">*</span></label>
                        <input type="text" name="username" id="username" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label>كلمة المرور <span class="required">*</span></label>
                        <input type="password" name="password" id="password" required>
                    </div>
                </div>
            </div>

            <div class="wizard-panel" id="panel2">
                <div class="form-grid">
                    <div class="form-group">
                        <label>الاسم الكامل <span class="required">*</span></label>
                        <input type="text" name="full_name" id="full_name" required value="<?php echo isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label>رقم الهاتف</label>
                        <input type="text" name="phone" value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label>البريد الإلكتروني</label>
                        <input type="email" name="email" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label>تاريخ الميلاد</label>
                        <input type="date" name="dob" value="<?php echo isset($_POST['dob']) ? htmlspecialchars($_POST['dob'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label>تاريخ التوظيف</label>
                        <input type="date" name="hire_date" value="<?php echo isset($_POST['hire_date']) ? htmlspecialchars($_POST['hire_date'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label>الراتب</label>
                        <input type="number" step="0.01" name="salary" value="<?php echo isset($_POST['salary']) ? htmlspecialchars($_POST['salary'], ENT_QUOTES, 'UTF-8') : '0'; ?>">
                    </div>
                    <div class="form-group">
                        <label>الصورة الشخصية</label>
                        <input type="file" name="image" id="imageInput" accept=".jpg,.jpeg,.png,.webp">
                        <img id="imagePreview" class="image-preview">
                    </div>
                    <div class="form-group teacher-only-field" style="display:none;">
                        <label>الفصل المسؤول عنه</label>
                        <select name="class_id">
                            <option value="">-- اختر الفصل --</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?php echo (int)$class['id']; ?>"><?php echo htmlspecialchars($class['class_name'], ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="wizard-panel" id="panel3">
                <div class="form-grid">
                    <div class="form-group">
                        <label>اسم الضامن الكامل <span class="required">*</span></label>
                        <input type="text" name="guarantor_name" id="guarantor_name">
                    </div>
                    <div class="form-group">
                        <label>رقم هاتف الضامن <span class="required">*</span></label>
                        <input type="text" name="guarantor_phone" id="guarantor_phone">
                    </div>
                    <div class="form-group">
                        <label>وظيفة الضامن</label>
                        <input type="text" name="guarantor_job" placeholder="مثال: تاجر، مهندس">
                    </div>
                    <div class="form-group">
                        <label>مقر عمل / تواجد الضامن</label>
                        <input type="text" name="guarantor_location" placeholder="مثال: سوق البكارة، الميناء">
                    </div>
                    <div class="form-group">
                        <label>صورة ورقة الضمان المختومة (إن وجدت)</label>
                        <input type="file" name="guarantor_form" accept=".jpg,.jpeg,.png,.pdf">
                    </div>
                </div>
            </div>

            <div class="submit-row">
                <button type="button" class="btn-prev" id="prevBtn" style="display:none;">السابق</button>
                <div style="margin-right: auto;">
                    <button type="button" class="btn-next" id="nextBtn">التالي <i class="fas fa-chevron-left"></i></button>
                    <button type="submit" class="btn-submit" id="saveBtn" style="display:none;"><i class="fas fa-save"></i> حفظ المستخدم</button>
                </div>
            </div>

        </form>
    </div>
</div>
<script src="../assets/js/dashboard.js"></script>
<script>
    let currentStep = 1;
    const roleSelect = document.getElementById('roleSelect');
    const teacherOnlyField = document.querySelector('.teacher-only-field');
    const stepIndicator3 = document.getElementById('stepIndicator3');

    roleSelect.addEventListener('change', function() {
        if(this.value === 'teacher') {
            teacherOnlyField.style.display = 'flex';
            stepIndicator3.style.display = 'flex';
        } else {
            teacherOnlyField.style.display = 'none';
            stepIndicator3.style.display = 'none';
        }
    });

    const nextBtn = document.getElementById('nextBtn');
    const prevBtn = document.getElementById('prevBtn');
    const saveBtn = document.getElementById('saveBtn');

    nextBtn.addEventListener('click', () => {
        if (currentStep === 1) {
            if(!document.getElementById('roleSelect').value || !document.getElementById('username').value || !document.getElementById('password').value) {
                alert('الرجاء ملاء الحقول المطلوبة أولاً');
                return;
            }
            goToStep(2);
        } else if (currentStep === 2) {
            if(!document.getElementById('full_name').value) {
                alert('الرجاء إدخال الاسم الكامل');
                return;
            }
            if(roleSelect.value === 'teacher') {
                goToStep(3);
            } else {
                showSaveButton();
            }
        }
    });

    prevBtn.addEventListener('click', () => {
        if (currentStep === 3) goToStep(2);
        else if (currentStep === 2) goToStep(1);
    });

    function goToStep(step) {
        document.querySelectorAll('.wizard-panel').forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.wizard-step').forEach(s => s.classList.remove('active'));
        
        currentStep = step;
        document.getElementById('panel' + step).classList.add('active');
        document.getElementById('stepIndicator' + step).classList.add('active');
        
        prevBtn.style.display = (step === 1) ? 'none' : 'block';
        
        if(roleSelect.value === 'teacher') {
            if(step === 3) {
                nextBtn.style.display = 'none';
                saveBtn.style.display = 'flex';
            } else {
                nextBtn.style.display = 'flex';
                saveBtn.style.display = 'none';
            }
        } else {
            if(step === 2) {
                showSaveButton();
            } else {
                nextBtn.style.display = 'flex';
                saveBtn.style.display = 'none';
            }
        }
    }

    function showSaveButton() {
        nextBtn.style.display = 'none';
        saveBtn.style.display = 'flex';
    }

    document.getElementById('imageInput').addEventListener('change', function(){
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e){
                const preview = document.getElementById('imagePreview');
                preview.src = e.target.result;
                preview.style.display = 'block';
            };
            reader.readAsDataURL(file);
        }
    });
</script>
</body>
</html>