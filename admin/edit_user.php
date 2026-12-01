<?php
session_start();

require_once __DIR__ . '/../includes/csrf.php';
require_once('../db.php');
require_once '../includes/auth.php';

/* ============================================================
   الأمان: التحقق من تسجيل الدخول والـ Role + CSRF + Security Headers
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

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = false;

/* ============================================================
   استقبال ID المستخدم والتحقق من وجوده
   ============================================================ */
$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
if ($userId <= 0) {
    header("Location: users_list.php");
    exit();
}

$stmtUser = $conn->prepare("SELECT * FROM users WHERE id = :id");
$stmtUser->execute([':id' => $userId]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header("Location: users_list.php");
    exit();
}

// جلب التفاصيل الحالية حسب الدور الأصلي
$details = [];
if ($user['role'] === 'teacher') {
    $stmtD = $conn->prepare("SELECT * FROM teachers WHERE user_id = :id");
    $stmtD->execute([':id' => $userId]);
    $details = $stmtD->fetch(PDO::FETCH_ASSOC) ?: [];
} else {
    $stmtD = $conn->prepare("SELECT * FROM staff_details WHERE user_id = :id");
    $stmtD->execute([':id' => $userId]);
    $details = $stmtD->fetch(PDO::FETCH_ASSOC) ?: [];
}

/* ============================================================
   معالجة التحديث عند إرسال الفورم (مع فحص CSRF و Secure Uploads)
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("طلب غير مصرح به (CSRF Violation)");
    }

    $full_name = trim($_POST['full_name'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $email     = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL) ? trim($_POST['email']) : null;
    $dob       = !empty($_POST['dob']) ? $_POST['dob'] : null;
    $salary    = is_numeric($_POST['salary'] ?? 0) ? $_POST['salary'] : 0;
    $hire_date = !empty($_POST['hire_date']) ? $_POST['hire_date'] : null;
    $newPassword = $_POST['password'] ?? '';

    $class_id           = filter_var($_POST['class_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
    $guarantor_name     = trim($_POST['guarantor_name'] ?? '');
    $guarantor_phone    = trim($_POST['guarantor_phone'] ?? '');
    $guarantor_job      = trim($_POST['guarantor_job'] ?? '');
    $guarantor_location = trim($_POST['guarantor_location'] ?? '');

    if ($full_name === '') $errors[] = "الاسم الكامل مطلوب";

    /* ---- معالجة رفع صورة الشخصية بأمان ---- */
    $imageName = $details['image'] ?? null;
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

        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = finfo_file($finfo, $fileTmp);
        finfo_close($finfo);

        if (!array_key_exists($fileExt, $allowedExtMime) || $allowedExtMime[$fileExt] !== $realMime) {
            $errors[] = "صيغة الصورة غير مدعومة أو ملف غير آمن";
        } elseif ($fileSize > 2 * 1024 * 1024) {
            $errors[] = "حجم الصورة يجب ألا يتجاوز 2 ميجابايت";
        } else {
            $newImageName = 'user_' . bin2hex(random_bytes(10)) . '.' . $fileExt;
            $uploadDir = realpath(__DIR__ . '/../uploads');
            if (move_uploaded_file($fileTmp, $uploadDir . '/' . $newImageName)) {
                if (!empty($details['image']) && file_exists($uploadDir . '/' . basename($details['image']))) {
                    unlink($uploadDir . '/' . basename($details['image']));
                }
                $imageName = $newImageName;
            }
        }
    }

    /* ---- معالجة رفع ورقة الضمان الاجتماعي بأمان ---- */
    $guarantorFormName = $details['guarantor_form'] ?? null;
    if (empty($errors) && $user['role'] === 'teacher' && isset($_FILES['guarantor_form']) && $_FILES['guarantor_form']['error'] === UPLOAD_ERR_OK) {
        $allowedDocExtMime = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'pdf'  => 'application/pdf'
        ];

        $docTmp  = $_FILES['guarantor_form']['tmp_name'];
        $docSize = $_FILES['guarantor_form']['size'];
        $docExt  = strtolower(pathinfo($_FILES['guarantor_form']['name'], PATHINFO_EXTENSION));

        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = finfo_file($finfo, $docTmp);
        finfo_close($finfo);

        if (!array_key_exists($docExt, $allowedDocExtMime) || $allowedDocExtMime[$docExt] !== $realMime) {
            $errors[] = "صيغة مستند الضمان غير مدعومة (pdf, png, jpg فقط)";
        } elseif ($docSize > 5 * 1024 * 1024) {
            $errors[] = "حجم المستند يجب ألا يتجاوز 5 ميجابايت";
        } else {
            $newDocName = 'guarantor_' . bin2hex(random_bytes(10)) . '.' . $docExt;
            $uploadDir = realpath(__DIR__ . '/../uploads');
            if (move_uploaded_file($docTmp, $uploadDir . '/' . $newDocName)) {
                if (!empty($details['guarantor_form']) && file_exists($uploadDir . '/' . basename($details['guarantor_form']))) {
                    unlink($uploadDir . '/' . basename($details['guarantor_form']));
                }
                $guarantorFormName = $newDocName;
            }
        }
    }

    if (empty($errors)) {
        try {
            $conn->beginTransaction();

            if ($newPassword !== '') {
                if (strlen($newPassword) < 8) {
                    throw new Exception("كلمة المرور قصيرة جداً");
                }
                $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
                $stmtUpd = $conn->prepare("UPDATE users SET full_name = :full_name, password = :password WHERE id = :id");
                $stmtUpd->execute([':full_name' => $full_name, ':password' => $hashedPassword, ':id' => $userId]);
            } else {
                $stmtUpd = $conn->prepare("UPDATE users SET full_name = :full_name WHERE id = :id");
                $stmtUpd->execute([':full_name' => $full_name, ':id' => $userId]);
            }

            if ($user['role'] === 'teacher') {
                $sqlTeacher = "UPDATE teachers SET 
                    phone = :phone, email = :email, image = :image, dob = :dob, 
                    salary = :salary, hire_date = :hire_date, class_id = :class_id,
                    guarantor_name = :guarantor_name, guarantor_phone = :guarantor_phone,
                    guarantor_job = :guarantor_job, guarantor_location = :guarantor_location,
                    guarantor_form = :guarantor_form
                    WHERE user_id = :user_id";

                $stmtT = $conn->prepare($sqlTeacher);
                $stmtT->execute([
                    ':phone'              => $phone ?: null,
                    ':email'              => $email,
                    ':image'              => $imageName,
                    ':dob'                => $dob,
                    ':salary'             => $salary,
                    ':hire_date'          => $hire_date,
                    ':class_id'           => $class_id,
                    ':guarantor_name'     => $guarantor_name ?: null,
                    ':guarantor_phone'    => $guarantor_phone ?: null,
                    ':guarantor_job'      => $guarantor_job ?: null,
                    ':guarantor_location' => $guarantor_location ?: null,
                    ':guarantor_form'     => $guarantorFormName,
                    ':user_id'            => $userId
                ]);
            } else {
                $sqlStaff = "UPDATE staff_details SET 
                    phone = :phone, email = :email, image = :image, dob = :dob, salary = :salary, hire_date = :hire_date
                    WHERE user_id = :user_id";

                $stmtS = $conn->prepare($sqlStaff);
                $stmtS->execute([
                    ':phone'     => $phone ?: null,
                    ':email'     => $email,
                    ':image'     => $imageName,
                    ':dob'       => $dob,
                    ':salary'    => $salary,
                    ':hire_date' => $hire_date,
                    ':user_id'   => $userId
                ]);
            }

            $conn->commit();
            $success = true;

            $stmtUser->execute([':id' => $userId]);
            $user = $stmtUser->fetch(PDO::FETCH_ASSOC);
            $stmtD->execute([':id' => $userId]);
            $details = $stmtD->fetch(PDO::FETCH_ASSOC) ?: [];

        } catch (Exception $e) {
            $conn->rollBack();
            error_log("Error in edit_user.php: " . $e->getMessage());
            $errors[] = "حدث خطأ أثناء تحديث البيانات. يرجى المحاولة لاحقاً.";
        }
    }
}

$classes = [];
try {
    $classesStmt = $conn->query("SELECT id, class_name FROM classes ORDER BY class_name ASC");
    $classes = $classesStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Error: " . $e->getMessage());
    $classes = [];
}

$roleLabels = [
    'admin'        => 'مدير (Admin)',
    'teacher'      => 'معلم (Teacher)',
    'accountant'   => 'محاسب (Accountant)',
    'receptionist' => 'موظف استقبال (Receptionist)'
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>تعديل بيانات المستخدم - معهد الخليل</title>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
    .form-container{ background:white; border-radius:18px; padding:30px; margin-top:25px; box-shadow:0 5px 20px rgba(0,0,0,.06); }
    .form-grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:20px; margin-top:20px; }
    .form-group{ display:flex; flex-direction:column; gap:8px; }
    .form-group label{ font-weight:600; color:var(--primary); font-size:14px; }
    .form-group label .required{ color:#ef4444; margin-right:4px; }
    .form-group label .hint{ color:var(--gray); font-weight:400; font-size:12px; }
    .form-group input, .form-group select{ padding:12px 15px; border:1px solid #e2e8f0; border-radius:10px; outline:none; font-size:14px; transition:.3s; background:#f9fafb; }
    .form-group input:focus, .form-group select:focus{ border-color:var(--secondary); background:white; }
    .form-group input:disabled{ background:#eef0f3; color:var(--gray); cursor:not-allowed; }
    .section-title{ font-size:16px; font-weight:700; color:var(--primary); margin-top:10px; padding-bottom:10px; border-bottom:2px solid #f3f4f6; grid-column:1 / -1; display: flex; align-items: center; gap: 8px; }
    .submit-row{ margin-top:25px; display:flex; gap:12px; }
    .btn-submit{ background:var(--secondary); color:white; border:none; padding:14px 35px; border-radius:12px; font-size:15px; font-weight:600; cursor:pointer; transition:.3s; }
    .btn-submit:hover{ opacity:.9; transform:translateY(-2px); }
    .btn-cancel{ background:#f3f4f6; color:#64748b; border:none; padding:14px 35px; border-radius:12px; font-size:15px; font-weight:600; cursor:pointer; text-decoration:none; display:flex; align-items:center; }
    .alert{ padding:15px 20px; border-radius:12px; margin-top:20px; font-size:14px; }
    .alert-success{ background:#d1fae5; color:#065f46; border-right:4px solid var(--secondary); }
    .alert-error{ background:#fee2e2; color:#991b1b; border-right:4px solid #ef4444; }
    .alert ul{ margin-top:8px; padding-right:18px; }
    .page-header{ display:flex; justify-content:space-between; align-items:center; margin-top:25px; }
    .page-header h2{ color:var(--primary); font-size:22px; }
    .current-image-wrap{ display:flex; align-items:center; gap:15px; }
    .current-image{ width:70px; height:70px; border-radius:12px; object-fit:cover; border:2px solid #e2e8f0; background:#f3f4f6; }
    .image-preview{ width:70px; height:70px; border-radius:12px; object-fit:cover; border:2px solid #e2e8f0; display:none; }
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>تعديل بيانات....</h2>
        <div class="profile-wrapper">
            <div class="profile" id="profileBtn">
                <i class="fas fa-user"></i>
                <span><?php echo htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8'); ?></span>
                <i class="fas fa-chevron-down"></i>
            </div>
            <div class="profile-menu" id="profileMenu">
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
        <h2><i class="fas fa-user-edit"></i> تعديل بيانات: <?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?></h2>
        <a href="user_profile.php?id=<?php echo (int)$userId; ?>" class="btn-cancel">
            <i class="fas fa-arrow-right"></i> &nbsp; العودة للملف الشخصي
        </a>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> تم تحديث بيانات المستخدم بنجاح!
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <i class="fas fa-exclamation-triangle"></i> الرجاء تصحيح الأخطاء التالية:
            <ul><?php foreach ($errors as $error): ?> <li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li> <?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="form-container">
        <form action="edit_user.php?id=<?php echo (int)$userId; ?>" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

            <div class="form-grid">

                <div class="section-title"><i class="fas fa-id-card"></i> البيانات الأساسية</div>

                <div class="form-group">
                    <label>الدور <span class="hint">(لا يمكن تغييره)</span></label>
                    <input type="text" value="<?php echo htmlspecialchars($roleLabels[$user['role']] ?? $user['role'], ENT_QUOTES, 'UTF-8'); ?>" disabled>
                </div>

                <div class="form-group">
                    <label>اسم المستخدم <span class="hint">(لا يمكن تغييره)</span></label>
                    <input type="text" value="<?php echo htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?>" disabled>
                </div>

                <div class="form-group">
                    <label>الاسم الكامل <span class="required">*</span></label>
                    <input type="text" name="full_name" required value="<?php echo htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="form-group">
                    <label>كلمة مرور جديدة <span class="hint">(اتركه فارغاً لعدم التغيير)</span></label>
                    <input type="password" name="password" placeholder="********">
                </div>

                <div class="form-group">
                    <label>رقم الهاتف</label>
                    <input type="text" name="phone" value="<?php echo htmlspecialchars($details['phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="form-group">
                    <label>البريد الإلكتروني</label>
                    <input type="email" name="email" value="<?php echo htmlspecialchars($details['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="form-group">
                    <label>تاريخ الميلاد</label>
                    <input type="date" name="dob" value="<?php echo htmlspecialchars($details['dob'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="form-group">
                    <label>تاريخ التوظيف</label>
                    <input type="date" name="hire_date" value="<?php echo htmlspecialchars($details['hire_date'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="form-group">
                    <label>الراتب</label>
                    <input type="number" step="0.01" name="salary" value="<?php echo htmlspecialchars($details['salary'] ?? '0', ENT_QUOTES, 'UTF-8'); ?>">
                </div>

                <div class="form-group">
                    <label>الصورة الشخصية</label>
                    <div class="current-image-wrap">
                        <?php if (!empty($details['image']) && file_exists('../uploads/' . basename($details['image']))): ?>
                            <img src="../uploads/<?php echo htmlspecialchars(basename($details['image']), ENT_QUOTES, 'UTF-8'); ?>" class="current-image" alt="">
                        <?php else: ?>
                            <div class="current-image" style="display:flex;align-items:center;justify-content:center;"><i class="fas fa-user" style="color:var(--gray);"></i></div>
                        <?php endif; ?>
                        <input type="file" name="image" id="imageInput" accept=".jpg,.jpeg,.png,.webp">
                    </div>
                    <img id="imagePreview" class="image-preview" alt="">
                </div>

                <?php if ($user['role'] === 'teacher'): ?>
                    <div class="section-title"><i class="fas fa-shield-halved"></i> بيانات الضامن والكفيل والفصل الدراسي</div>

                    <div class="form-group">
                        <label>الفصل المسؤول عنه</label>
                        <select name="class_id">
                            <option value="">-- اختر الفصل --</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?php echo (int)$class['id']; ?>" <?php echo (isset($details['class_id']) && $details['class_id'] == $class['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($class['class_name'], ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>اسم الضامن الكامل</label>
                        <input type="text" name="guarantor_name" value="<?php echo htmlspecialchars($details['guarantor_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="اسم الكفيل الثلاثي">
                    </div>

                    <div class="form-group">
                        <label>رقم هاتف الضامن</label>
                        <input type="text" name="guarantor_phone" value="<?php echo htmlspecialchars($details['guarantor_phone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="061xxxxxxx">
                    </div>

                    <div class="form-group">
                        <label>وظيفة الضامن</label>
                        <input type="text" name="guarantor_job" value="<?php echo htmlspecialchars($details['guarantor_job'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>

                    <div class="form-group">
                        <label>مقر عمل / تواجد الضامن</label>
                        <input type="text" name="guarantor_location" value="<?php echo htmlspecialchars($details['guarantor_location'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>

                    <div class="form-group">
                        <label>مستند الضمان الاجتماعي <span class="hint">(يمكنك رفع نسخة جديدة)</span></label>
                        <input type="file" name="guarantor_form" accept=".jpg,.jpeg,.png,.pdf">
                        <?php if(!empty($details['guarantor_form'])): ?>
                            <span class="hint" style="color: var(--secondary);"><i class="fas fa-paperclip"></i> يوجد مستند مرفوع مسبقاً</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

            </div>

            <div class="submit-row">
                <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ التعديلات</button>
                <a href="user_profile.php?id=<?php echo (int)$userId; ?>" class="btn-cancel">إلغاء</a>
            </div>
        </form>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
    const imageInput = document.getElementById('imageInput');
    const imagePreview = document.getElementById('imagePreview');
    if(imageInput) {
        imageInput.addEventListener('change', function(){
            const file = this.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e){ imagePreview.src = e.target.result; imagePreview.style.display = 'block'; };
                reader.readAsDataURL(file);
            } else { imagePreview.style.display = 'none'; }
        });
    }
</script>
</body>
</html>