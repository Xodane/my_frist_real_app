<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
if (session_status() === PHP_SESSION_NONE) {
    /* session started by session_bootstrap.php */

require_once __DIR__ . '/../includes/csrf.php';
}

require_once '../db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$message = '';
$error = '';

// 1. Hubi in ID-ga fasalka loo soo baasay URL-ka
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: class_list.php");
    exit;
}

$class_id = intval($_GET['id']);

/*
|--------------------------------------------------------------------------
| Fetch Current Class Data
|--------------------------------------------------------------------------
*/
$stmt = $conn->prepare("SELECT * FROM classes WHERE id = ?");
$stmt->execute([$class_id]);
$class = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$class) {
    die("الفصل غير موجود!");
}

/*
|--------------------------------------------------------------------------
| Fetch Active Teachers with Names from Users Table
|--------------------------------------------------------------------------
*/
// Waxaan u beddelay 'u.full_name' si uu toos u soo qaado magaca oo kaliya
$teachers = $conn->query("
    SELECT t.id, u.full_name as teacher_real_name 
    FROM teachers t
    INNER JOIN users u ON t.user_id = u.id
    WHERE t.status='active' 
    ORDER BY u.full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Update Class Logic
|--------------------------------------------------------------------------
*/
if (isset($_POST['update_class'])) {
    $class_name = trim($_POST['class_name']);
    $class_code = trim($_POST['class_code']);
    $status = $_POST['status'];

    if (empty($class_name)) {
        $error = "خطأ: اسم الفصل مطلوب.";
    } else {
    
    $stmt = $conn->prepare("
        UPDATE classes SET 
            class_name = ?, 
            class_code = ?, 
            status = ?
        WHERE id = ?
    ");
    
    $updated = $stmt->execute([$class_name, $class_code, $status, $class_id]);

    if ($updated) {
        $conn->prepare("UPDATE teachers SET class_id = NULL WHERE class_id = ?")->execute([$class_id]);
        
        if (!empty($_POST['teacher_id'])) {
            $teacher_id = intval($_POST['teacher_id']);
            $stmtTeacher = $conn->prepare("UPDATE teachers SET class_id = ? WHERE id = ?");
            $stmtTeacher->execute([$class_id, $teacher_id]);
        }

        $_SESSION['msg'] = "تم تحديث بيانات الفصل بنجاح";
        header("Location: class_list.php");
        exit;
    } else {
        $error = "حدث خطأ أثناء التحديث، يرجى المحاولة مرة أخرى.";
    }
    }
}

// Soo radday macallinka hadda u xiran fasalkaan
$current_teacher = $conn->prepare("SELECT id FROM teachers WHERE class_id = ? LIMIT 1");
$current_teacher->execute([$class_id]);
$current_teacher_id = $current_teacher->fetchColumn();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تعديل بيانات الفصل</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        .main-content {
            margin-right: 280px;
            padding: 30px;
            margin-top: 20px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            margin-top: 20px;
        }

        .card {
            background: #fff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .08);
        }

        .page-title {
            color: #0f4c81;
            margin: 0;
            font-size: 22px;
        }

        .row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #444;
            font-size: 14px;
        }

        input, select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #dcdcdc;
            border-radius: 8px;
            box-sizing: border-box;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        input:focus, select:focus {
            border-color: #0f4c81;
            outline: none;
            box-shadow: 0 0 5px rgba(15, 76, 129, 0.2);
        }

        /* 🌟 Naqshadda Cusub ee Badhamada (Compact & Elegant UI) */
        .btn-container {
            margin-top: 25px;
            display: flex;
            gap: 10px;
        }

        .btn-custom {
            padding: 8px 18px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: all 0.2s ease-in-out;
            border: none;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }

        .btn-save {
            background: #0f4c81;
            color: white;
        }

        .btn-save:hover {
            background: #0b3861;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(15, 76, 129, 0.25);
        }

        .btn-cancel {
            background: #f1f3f5;
            color: #495057;
            border: 1px solid #dee2e6;
        }

        .btn-cancel:hover {
            background: #e9ecef;
            color: #212529;
            transform: translateY(-1px);
        }

        .btn-back-header {
            padding: 6px 14px;
            font-size: 12px;
            background: #fff;
            color: #6c757d;
            border: 1px solid #ced4da;
            border-radius: 6px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.2s;
        }

        .btn-back-header:hover {
            background: #f8f9fa;
            color: #343a40;
            border-color: #adb5bd;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }
    </style>
</head>

<body>

    <?php include '../includes/sidebar.php'; ?>

    <div class="main-content">

        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2> تعديل الفصل:... </h2>
           <!-- <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" placeholder="ابحث هنا...">
            </div>-->
            <div class="header-right">
               <!-- <div class="notification-wrapper">
                    <button class="notification-btn" id="notificationBtn">
                        <i class="fas fa-bell"></i>
                        <span class="notification-badge">3</span>
                    </button>
                    <div class="notification-menu" id="notificationMenu">
                        <div class="notification-header">الإشعارات</div>
                        <a href="#"><i class="fas fa-user-plus"></i> تم تسجيل طالب جديد</a>
                        <a href="#"><i class="fas fa-money-bill"></i> تم دفع الرسوم</a>
                    </div>
                </div>-->
                <div class="profile-wrapper">
                    <div class="profile" id="profileBtn">
                        <i class="fas fa-user"></i>
                        <span><?php echo htmlspecialchars($_SESSION['username'] ?? 'المدير'); ?></span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="profile-menu" id="profileMenu">
                        <a href="#"><i class="fas fa-user"></i> الملف الشخصي</a>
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
            <h2 class="page-title"><i class="fas fa-edit" style="color: #0f4c81;"></i> تعديل الفصل: <?= htmlspecialchars($class['class_name']) ?></h2>
            <a href="class_list.php" class="btn-back-header"><i class="fas fa-arrow-right"></i> العودة للقائمة</a>
        </div>

        <?php if ($error): ?>
            <div class="error"><i class="fas fa-exclamation-circle"></i> <?= $error ?></div>
        <?php endif; ?>

        <div class="card">
            <form method="POST">
                <div class="row">
                    
                    <div class="form-group">
                        <label>اسم الفصل الدراسي</label>
                        <input type="text" name="class_name" value="<?= htmlspecialchars($class['class_name']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label>كود الفصل (Class Code)</label>
                        <input type="text" name="class_code" value="<?= htmlspecialchars($class['class_code'] ?? '') ?>" placeholder="مثال: CLS-001" readonly style="background-color: #f5f5f5; cursor: not-allowed;">
                    </div>

                    <div class="form-group">
                        <label>المعلم المسؤول (Teacher)</label>
                        <select name="teacher_id">
                            <option value="">اختر المعلم المسؤول</option>
                            <?php foreach ($teachers as $teacher): ?>
                                <option value="<?= $teacher['id'] ?>" <?= $current_teacher_id == $teacher['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($teacher['teacher_real_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>حالة الفصل</label>
                        <select name="status" required>
                            <option value="active" <?= $class['status'] == 'active' ? 'selected' : '' ?>>نشط</option>
                            <option value="inactive" <?= $class['status'] == 'inactive' ? 'selected' : '' ?>>غير نشط</option>
                        </select>
                    </div>

                </div>

                <div class="btn-container">
                    <button type="submit" name="update_class" class="btn-custom btn-save"><i class="fas fa-check"></i> حفظ التعديلات</button>
                    <a href="class_list.php" class="btn-custom btn-cancel"><i class="fas fa-times"></i> إلغاء</a>
                </div>
            </form>
        </div>

    </div>

    <script src="../assets/js/dashboard.js"></script>
</body>
</html>