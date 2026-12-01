<?php
// Central authentication + strict admin-only authorization.
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../db.php';

if (!isset($_GET['id'])) {
    header('Location: students.php');
    exit();
}
$student_id = intval($_GET['id']);
$stmt = $conn->prepare("SELECT * FROM students WHERE id=?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
if(!$student){ header("Location: students.php"); exit(); }

$parents = $conn->query("SELECT id,parent_code,full_name FROM parents ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$classes = $conn->query("SELECT id,class_name FROM classes WHERE status='active' ORDER BY class_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$message = '';
$error   = '';

if(isset($_POST['update_student'])){
    if(!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']){
        $error = "Codsigaagu ma aha mid aamin ah (CSRF Invalid)!";
    } else {
        $parent_id         = filter_var($_POST['parent_id'], FILTER_VALIDATE_INT);
        $class_id          = filter_var($_POST['class_id'], FILTER_VALIDATE_INT);
        $full_name         = trim($_POST['full_name']);
        $gender            = in_array($_POST['gender'], ['Male', 'Female']) ? $_POST['gender'] : 'Male';
        $birth_date        = !empty($_POST['birth_date']) ? $_POST['birth_date'] : null;
        $registration_date = !empty($_POST['registration_date']) ? $_POST['registration_date'] : date('Y-m-d');
        $status            = in_array($_POST['status'], ['active', 'suspended']) ? $_POST['status'] : 'active';
        $notes             = trim($_POST['notes']);
        $photoName         = $student['photo'];

        if(!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK){
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/webp'];
            $fileMimeType = mime_content_type($_FILES['photo']['tmp_name']);
            $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));

            if(in_array($fileMimeType, $allowedMimeTypes) && in_array($ext, ['jpg','jpeg','png','webp'])){
                $newPhoto = 'std_' . bin2hex(random_bytes(8)) . '_' . time() . '.' . $ext;
                if(!is_dir('../uploads/students/')) mkdir('../uploads/students/', 0755, true);
                if(move_uploaded_file($_FILES['photo']['tmp_name'], '../uploads/students/' . $newPhoto)){
                    if($photoName && file_exists('../uploads/students/' . $photoName)) unlink('../uploads/students/' . $photoName);
                    $photoName = $newPhoto;
                }
            } else {
                $error = "Nooca sawirka la ogolyahay oo kaliya waa JPG, PNG, WEBP";
            }
        }

        if(!$error){
            $updated = $conn->prepare("
                UPDATE students SET parent_id=?,full_name=?,gender=?,birth_date=?,registration_date=?,class_id=?,photo=?,status=?,notes=? WHERE id=?
            ")->execute([$parent_id,$full_name,$gender,$birth_date,$registration_date,$class_id,$photoName,$status,$notes,$student_id]);

            if($updated){
                $message = "تم تحديث بيانات الطالب بنجاح";
                $stmt->execute([$student_id]);
                $student = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $error = "حدث خطأ أثناء التحديث، يرجى المحاولة مرة أخرى";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>تعديل بيانات الطالب - معهد الخليل</title>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
    .page-header{display:flex;justify-content:space-between;align-items:center;margin-top:25px;flex-wrap:wrap;gap:15px;}
    .page-header h2{color:var(--primary);font-size:22px;}
    .btn-back{background:#f3f4f6;color:#64748b;text-decoration:none;padding:10px 20px;border-radius:12px;font-size:14px;font-weight:600;display:flex;align-items:center;gap:8px;}
    .form-card{background:white;border-radius:18px;padding:28px;margin-top:20px;box-shadow:0 5px 20px rgba(0,0,0,.06);}
    .form-card h3{color:var(--primary);font-size:17px;margin-bottom:20px;padding-bottom:12px;border-bottom:2px solid #f3f4f6;display:flex;align-items:center;gap:10px;}
    .form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px;}
    .form-group{display:flex;flex-direction:column;gap:7px;}
    .form-group label{font-size:13px;font-weight:600;color:var(--primary);}
    .form-group input,.form-group select,.form-group textarea{padding:12px 15px;border:1px solid #e2e8f0;border-radius:10px;outline:none;font-size:14px;background:#f9fafb;transition:.3s;font-family:'Alexandria',sans-serif;}
    .form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:var(--secondary);background:white;}
    .form-group input:read-only{background:#eef0f3;color:var(--gray);cursor:not-allowed;}
    .form-group textarea{resize:vertical;min-height:90px;}
    .full-width{grid-column:1/-1;}
    .btn-submit{background:var(--secondary);color:white;border:none;padding:13px 30px;border-radius:12px;font-size:15px;font-weight:600;cursor:pointer;transition:.3s;display:flex;align-items:center;gap:8px;}
    .btn-submit:hover{opacity:.9;transform:translateY(-2px);}
    .btn-row{margin-top:25px;display:flex;gap:12px;flex-wrap:wrap;}
    .alert{padding:15px 20px;border-radius:12px;margin-top:20px;font-size:14px;}
    .alert-success{background:#d1fae5;color:#065f46;border-right:4px solid var(--secondary);}
    .alert-error{background:#fee2e2;color:#991b1b;border-right:4px solid #ef4444;}
    .photo-wrap{display:flex;align-items:center;gap:12px;flex-wrap:wrap;}
    .current-photo{width:60px;height:60px;border-radius:10px;object-fit:cover;border:2px solid #e2e8f0;}
    .photo-placeholder{width:60px;height:60px;border-radius:10px;background:#f3f4f6;display:flex;align-items:center;justify-content:center;color:var(--gray);font-size:22px;}
    .new-preview{width:60px;height:60px;border-radius:10px;object-fit:cover;border:2px dashed var(--secondary);display:none;}
</style>
</head>
<body>
<?php include('../includes/sidebar.php'); ?>
<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>تعديل بيانات.... </h2>
       <!-- <div class="search-box"><i class="fas fa-search"></i><input type="text" placeholder="ابحث هنا..."></div>-->
        <div class="header-right">
          <!--  <div class="notification-wrapper">
                <button class="notification-btn" id="notificationBtn"><i class="fas fa-bell"></i><span class="notification-badge">3</span></button>
                <div class="notification-menu" id="notificationMenu">
                    <div class="notification-header">الإشعارات</div>
                    <a href="#"><i class="fas fa-user-plus"></i> تم تسجيل طالب جديد</a>
                    <a href="#"><i class="fas fa-money-bill"></i> تم دفع الرسوم</a>
                    <a href="#"><i class="fas fa-file-alt"></i> تم إنشاء اختبار جديد</a>
                </div>
            </div>-->
            <div class="profile-wrapper">
                <div class="profile" id="profileBtn"><i class="fas fa-user"></i><span><?php echo htmlspecialchars($_SESSION['username']); ?></span><i class="fas fa-chevron-down"></i></div>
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
        <h2><i class="fas fa-user-edit"></i> تعديل بيانات: <?= htmlspecialchars($student['full_name']) ?></h2>
        <a href="students.php" class="btn-back"><i class="fas fa-arrow-right"></i> العودة للقائمة</a>
    </div>

    <?php if($message): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $message ?></div><?php endif; ?>
    <?php if($error): ?><div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

    <div class="form-card">
        <h3><i class="fas fa-user-graduate"></i> بيانات الطالب</h3>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <div class="form-grid">

                <div class="form-group">
                    <label>كود الطالب</label>
                    <input type="text" value="<?= htmlspecialchars($student['student_code']) ?>" readonly>
                </div>

                <div class="form-group">
                    <label>ولي الأمر *</label>
                    <select name="parent_id" required>
                        <option value="">-- اختر ولي الأمر --</option>
                        <?php foreach($parents as $p): ?>
                            <option value="<?= $p['id'] ?>" <?= $student['parent_id'] == $p['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($p['parent_code']) ?> - <?= htmlspecialchars($p['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>اسم الطالب *</label>
                    <input type="text" name="full_name" required value="<?= htmlspecialchars($student['full_name']) ?>">
                </div>

                <div class="form-group">
                    <label>الجنس *</label>
                    <select name="gender" required>
                        <option value="Male"   <?= $student['gender']=='Male'   ? 'selected':'' ?>>ذكر</option>
                        <option value="Female" <?= $student['gender']=='Female' ? 'selected':'' ?>>أنثى</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>الفصل الدراسي *</label>
                    <select name="class_id" required>
                        <option value="">-- اختر الفصل --</option>
                        <?php foreach($classes as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= $student['class_id']==$c['id'] ? 'selected':'' ?>>
                                <?= htmlspecialchars($c['class_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>الحالة</label>
                    <select name="status">
                        <option value="active"    <?= ($student['status']??'active')=='active'    ? 'selected':'' ?>>نشط</option>
                        <option value="suspended" <?= ($student['status']??'')=='suspended' ? 'selected':'' ?>>موقوف</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>تاريخ الميلاد</label>
                    <input type="date" name="birth_date" value="<?= htmlspecialchars($student['birth_date'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label>تاريخ التسجيل</label>
                    <input type="date" name="registration_date" value="<?= htmlspecialchars($student['registration_date']) ?>">
                </div>

                <div class="form-group">
                    <label>الصورة <span style="color:var(--gray);font-weight:400;font-size:12px;">(اختياري للتغيير)</span></label>
                    <div class="photo-wrap">
                        <?php if(!empty($student['photo']) && file_exists('../uploads/students/'.$student['photo'])): ?>
                            <img src="../uploads/students/<?= htmlspecialchars($student['photo']) ?>" class="current-photo" alt="">
                        <?php else: ?>
                            <div class="photo-placeholder"><i class="fas fa-user"></i></div>
                        <?php endif; ?>
                        <input type="file" name="photo" id="photoInput" accept=".jpg,.jpeg,.png,.webp">
                        <img id="newPreview" class="new-preview" alt="">
                    </div>
                </div>

                <div class="form-group full-width">
                    <label>ملاحظات</label>
                    <textarea name="notes"><?= htmlspecialchars($student['notes'] ?? '') ?></textarea>
                </div>

            </div>
            <div class="btn-row">
                <button type="submit" name="update_student" class="btn-submit"><i class="fas fa-save"></i> حفظ التعديلات</button>
                <a href="view_student.php?id=<?= $student_id ?>" style="background:#f3f4f6;color:#64748b;text-decoration:none;padding:13px 25px;border-radius:12px;font-size:14px;font-weight:600;display:flex;align-items:center;">إلغاء</a>
            </div>
        </form>
    </div>
</div>
<script src="../assets/js/dashboard.js"></script>
<script>
    document.getElementById('photoInput').addEventListener('change', function(){
        const preview = document.getElementById('newPreview');
        if(this.files[0]){
            const reader = new FileReader();
            reader.onload = e => { preview.src = e.target.result; preview.style.display = 'block'; };
            reader.readAsDataURL(this.files[0]);
        } else { preview.style.display = 'none'; }
    });
</script>
</body>
</html>