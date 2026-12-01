<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';

/* session started by session_bootstrap.php */

require_once __DIR__ . '/../includes/csrf.php';

require_once '../db.php';

if(!isset($_SESSION['user_id']))

{

    header("Location: ../login.php");

    exit();

}



if (($_SESSION['role'] ?? '') !== 'admin') {

    header("Location: ../login.php");

    exit();

}



$message = '';



/*

|--------------------------------------------------------------------------

| Generate Class Code

|--------------------------------------------------------------------------

*/



$year = date('Y');



$lastClass = $conn->query("

SELECT class_code

FROM classes

ORDER BY id DESC

LIMIT 1

")->fetch(PDO::FETCH_ASSOC);



if($lastClass)

{



    $lastNumber =

    intval(substr($lastClass['class_code'], -3));



    $newNumber =

    str_pad(

        $lastNumber + 1,

        3,

        '0',

        STR_PAD_LEFT

    );



}

else

{



    $newNumber = '001';



}



$classCode =

'CLS-'.$year.'-'.$newNumber;



/*

|--------------------------------------------------------------------------

| Save Class

|--------------------------------------------------------------------------

*/



if(isset($_POST['save_class']))

{



    $class_name =

    trim($_POST['class_name']);



    $description =

    trim($_POST['description']);



    $status =

    $_POST['status'];



    if (empty($class_name)) {

        $message = "خطأ: اسم الفصل مطلوب.";

    } else {

    $stmt = $conn->prepare("

    INSERT INTO classes(



        class_code,

        class_name,

        description,

        status



    )



    VALUES(



        ?,?,?,?



    )

    ");



    $stmt->execute([



        $classCode,

        $class_name,

        $description,

        $status



    ]);



    $message =

    "تم إضافة الفصل بنجاح";



    }



}



?>



<!DOCTYPE html>

<html lang="ar" dir="rtl">



<head>



<meta charset="UTF-8">



<meta name="viewport"

content="width=device-width, initial-scale=1.0">



<title>

إضافة فصل

</title>



<link rel="stylesheet"

href="../assets/css/dashboard.css">



<link rel="stylesheet"

href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">



<style>



.page-content{



    padding:25px;



}



.card{



    background:#fff;



    border-radius:15px;



    padding:25px;



    box-shadow:

    0 2px 10px rgba(0,0,0,.08);



}



.page-title{



    color:#0f4c81;



    margin-bottom:20px;



}



/* Page Header */



.page-header{



    display:flex;

    justify-content:space-between;

    align-items:center;



    background:#fff;



    padding:20px 25px;



    margin:20px;



    border-radius:15px;



    box-shadow:0 2px 10px rgba(0,0,0,.08);



}



.page-header h2{



    margin:0;



    color:#0f4c81;



    font-size:22px;



}



.page-header h2 i{



    margin-left:10px;



    color:#16a34a;



}



.btn-back{



    background:#0f4c81;



    color:#fff;



    text-decoration:none;



    padding:10px 18px;



    border-radius:10px;



    font-size:14px;



    transition:.3s;



}



.btn-back:hover{



    opacity:.9;



}



/* Form Card */



.card{



    margin:20px;



    background:#fff;



    border-radius:15px;



    padding:25px;



    box-shadow:0 2px 10px rgba(0,0,0,.08);



}



/* Success Message */



.success{



    margin:20px;



    background:#d4edda;



    color:#155724;



    padding:15px;



    border-radius:10px;



}



/* Save Button */



.btn{



    background:#16a34a;



    color:#fff;



    border:none;



    padding:12px 25px;



    border-radius:10px;



    cursor:pointer;



    font-size:15px;



}



.btn:hover{



    opacity:.9;



}



.form-group{



    margin-bottom:18px;



}



label{



    display:block;



    margin-bottom:8px;



    font-weight:bold;



}



input,

textarea,

select{



    width:100%;



    padding:12px;



    border:1px solid #ddd;



    border-radius:10px;



}



textarea{



    height:120px;



    resize:none;



}



.btn{



    background:#0f4c81;



    color:#fff;



    border:none;



    padding:12px 25px;



    border-radius:10px;



    cursor:pointer;



}



.success{



    background:#d4edda;



    color:#155724;



    padding:12px;



    border-radius:10px;



    margin-bottom:15px;



}



.class-code{



    background:#f4f6f9;



    font-weight:bold;



}



</style>



</head>



<body>



<?php include('../includes/sidebar.php'); ?>



<div class="main-content">



    <header class="topbar">

        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>

        <h2> إضافة فصل جديد.... </h2>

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

                    <a href="#"><i class="fas fa-file-alt"></i> تم إنشاء اختبار جديد</a>

                </div>

            </div>-->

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

        <h2><i class="fas fa-home"></i> إضافة فصل جديد</h2>

        <a href="class_list.php" class="btn-back">

            <i class="fas fa-arrow-right"></i> العودة للقائمة

        </a>

    </div>



<?php if($message): ?>



<div class="success">



<?= $message ?>



</div>



<?php endif; ?>



<div class="card">



<form method="POST">



<div class="form-group">



<label>



كود الفصل



</label>



<input

type="text"

class="class-code"

value="<?= $classCode ?>"

readonly>



</div>



<div class="form-group">



<label>



اسم الفصل



</label>



<input

type="text"

name="class_name"

required>



</div>



<div class="form-group">



<label>



الوصف



</label>



<textarea

name="description"></textarea>



</div>



<div class="form-group">



<label>



الحالة



</label>



<select

name="status">



<option value="active">



نشط



</option>



<option value="inactive">



غير نشط



</option>



</select>



</div>



<button

type="submit"

name="save_class"

class="btn">



<i class="fas fa-save"></i>



حفظ الفصل



</button>



</form>



</div>



</div>



</div>



<script src="../assets/js/dashboard.js"></script>



</body>



</html>