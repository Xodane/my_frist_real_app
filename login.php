<?php
// Central session security must be loaded before any session_start().
require_once __DIR__ . '/includes/session_bootstrap.php';
require_once __DIR__ . '/db.php';

$error = '';

// Create a CSRF token for the login form.
if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($postedToken)
        || !isset($_SESSION['csrf_token'])
        || !is_string($_SESSION['csrf_token'])
        || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $error = 'انتهت صلاحية النموذج. يرجى تحديث الصفحة والمحاولة مرة أخرى.';
    } else {
        $username = isset($_POST['username']) && is_string($_POST['username'])
            ? trim($_POST['username'])
            : '';
        // Do not trim passwords: leading/trailing spaces may be part of a valid password.
        $password = isset($_POST['password']) && is_string($_POST['password'])
            ? $_POST['password']
            : '';

        if ($username === '' || $password === '') {
            $error = 'يرجى إدخال جميع البيانات';
        } else {
            $stmt = $conn->prepare(
                'SELECT * FROM users WHERE username = ? LIMIT 1'
            );
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                $error = 'اسم المستخدم أو كلمة المرور غير صحيحة';
            } else {
                $isLocked = !empty($user['locked_until'])
                    && strtotime($user['locked_until']) > time();

                if (($user['status'] ?? '') !== 'active') {
                    $error = 'هذا الحساب غير مفعل';
                } elseif ($isLocked) {
                    $minutesLeft = (int) ceil(
                        (strtotime($user['locked_until']) - time()) / 60
                    );
                    $error = "تم إيقاف هذا الحساب مؤقتاً بسبب محاولات دخول خاطئة متكررة. حاول مرة أخرى بعد {$minutesLeft} دقيقة.";
                } elseif (password_verify($password, (string) $user['password'])) {
                    $roleHomes = [
                        'admin' => 'admin/dashboard.php',
                        'teacher' => 'teacher/dashboard.php',
                        'parent' => 'parent/dashboard.php',
                    ];
                    $role = (string) ($user['role'] ?? '');

                    if (!isset($roleHomes[$role])) {
                        $error = 'هذا الحساب غير مهيأ للدخول. يرجى مراجعة الإدارة.';
                    } else {
                        // Clear failed attempts only after a valid, supported login.
                        $reset = $conn->prepare(
                            'UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?'
                        );
                        $reset->execute([$user['id']]);

                        // Rotate the session ID and CSRF token after successful authentication.
                        if (!session_regenerate_id(true)) {
                            $error = 'تعذر بدء جلسة آمنة. يرجى المحاولة مرة أخرى.';
                        } else {
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $_SESSION['user_id'] = $user['id'];
                            $_SESSION['username'] = $user['username'];
                            $_SESSION['full_name'] = $user['full_name'];
                            $_SESSION['role'] = $role;
                            $_SESSION['last_activity'] = time();

                            header('Location: ' . $roleHomes[$role]);
                            exit;
                        }
                    }
                } else {
                    // Five incorrect attempts trigger a five-minute account lock.
                    $attempts = (int) ($user['failed_attempts'] ?? 0) + 1;

                    if ($attempts >= 5) {
                        $lock = $conn->prepare(
                            'UPDATE users SET failed_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL 5 MINUTE) WHERE id = ?'
                        );
                        $lock->execute([$user['id']]);
                        $error = 'تم إيقاف هذا الحساب مؤقتاً بسبب محاولات دخول خاطئة متكررة. حاول مرة أخرى بعد 5 دقائق.';
                    } else {
                        $update = $conn->prepare(
                            'UPDATE users SET failed_attempts = ? WHERE id = ?'
                        );
                        $update->execute([$attempts, $user['id']]);
                        $error = 'اسم المستخدم أو كلمة المرور غير صحيحة';
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>

<meta charset="UTF-8">
<!-- Viewport-ka ugu fiican ee xaqiijiya in moobilku inuu si habboon u scale gareeyo -->
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">

<title>تسجيل الدخول | نظام معهد الخليل</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Alexandria:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

:root{
    --primary:#0A192F;
    --secondary:#10B981;
    --secondary-hover:#059669;
    --gold:#FBBF24;
    --white:#ffffff;
    --gray:#94A3B8;
}

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
    font-family:'Alexandria',sans-serif;
    -webkit-tap-highlight-color: transparent; /* Ka hortagga hooska madow ee moobilka marka wax la taabto */
}

html, body {
    width: 100%;
    min-height: 100vh;
    min-height: 100dvh; /* Waxay la qabsaneysaa height-ka dhabta ah ee browser-ka moobilka */
    overflow-x: hidden; /* Muhiim: haddii kaliya body loo dhigo overflow-x hidden, browser-ku wuxuu "propagate" u sameeyaa viewport-ka oo body-ga qudhiisa dib ugu celiyaa visible - taasi waxay keentaa horizontal scroll mobile-ka. Sidaas darteed html-gana waa in la dhigaa. */
}

body{
    display:flex;
    justify-content:center;
    align-items:center;
    background: linear-gradient(135deg, #081220, #0A192F, #102b50);
    padding: 24px 16px;
    overflow-x: hidden;
    position: relative;
}

/* Glow Background Effects - Loo hagaajiyay moobilka si aysan culeys u keenin */
body::before{
    content:"";
    position:absolute;
    width: min(500px, 80vw);
    height: min(500px, 80vw);
    background:#10B981;
    filter:blur(140px);
    opacity:.12;
    top:-100px;
    left:-100px;
    pointer-events: none;
    z-index: 1;
}

body::after{
    content:"";
    position:absolute;
    width: min(500px, 80vw);
    height: min(500px, 80vw);
    background:#FBBF24;
    filter:blur(140px);
    opacity:.08;
    bottom:-100px;
    right:-100px;
    pointer-events: none;
    z-index: 1;
}

.login-card{
    width: 100%;
    max-width: 420px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    border-radius: 24px;
    padding: 36px 28px;
    position: relative;
    z-index: 2;
    box-shadow: 0 20px 50px rgba(0, 0, 0, 0.4);
    margin: auto; /* Dhex-dhexaadin xitaa haddii shaashadu dherer yar leedahay */
}

.logo{
    text-align:center;
    margin-bottom: 24px;
}

.logo-circle{
    width: 80px;
    height: 80px;
    margin: 0 auto 16px auto;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--secondary), var(--gold));
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
    color: white;
    box-shadow: 0 10px 25px rgba(16, 185, 129, 0.25);
}

.logo h1{
    font-size: 24px;
    font-weight: 700;
    color: white;
    line-height: 1.3;
}

.logo p{
    color: var(--gray);
    margin-top: 6px;
    font-size: 13.5px;
}

.error{
    background: rgba(239, 68, 68, 0.12);
    border: 1px solid rgba(239, 68, 68, 0.3);
    padding: 12px 16px;
    border-radius: 12px;
    margin-bottom: 20px;
    color: #fca5a5;
    font-size: 13.5px;
    text-align: center;
}

.input-group{
    position: relative;
    margin-bottom: 18px;
}

/* Padding-ka input-ka waxaa loo waafajiyay RTL icons-ka midig iyo bidix */
.input-group input{
    width: 100%;
    padding: 14px 46px 14px 46px; 
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 14px;
    color: white;
    font-size: 16px; /* 16px qasab ah si looga hortago auto-zoom-ka iOS */
    transition: all 0.25s ease;
}

.input-group input::placeholder {
    color: rgba(148, 163, 184, 0.7);
    font-size: 14px;
}

.input-group input:focus{
    outline: none;
    border-color: var(--secondary);
    background: rgba(255, 255, 255, 0.08);
    box-shadow: 0 0 15px rgba(16, 185, 129, 0.2);
}

/* Icon-ka midig ee RTL (User & Lock) */
.input-group i.input-icon {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    right: 16px;
    color: var(--gray);
    font-size: 16px;
    pointer-events: none;
}

/* Icon-ka Isha oo loo ballaariyay aagga taabashada moobilka (Touch Target) */
.toggle-password{
    position: absolute;
    left: 10px;
    top: 50%;
    transform: translateY(-50%);
    cursor: pointer;
    color: #94A3B8;
    padding: 8px 10px;
    transition: .3s;
    z-index: 5;
    display: flex;
    align-items: center;
    justify-content: center;
}

.toggle-password:hover{
    color: var(--secondary);
}

.remember-section{
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 22px;
    color: #CBD5E1;
    font-size: 14px;
}

.remember-section label {
    display: flex;
    align-items: center;
    cursor: pointer;
    user-select: none;
    padding: 4px 0;
}

.remember-section input{
    margin-left: 10px;
    cursor: pointer;
    width: 18px;
    height: 18px;
    accent-color: var(--secondary);
}

.login-btn{
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 14px;
    background: var(--secondary);
    color: white;
    font-size: 16px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.25s ease;
    box-shadow: 0 6px 20px rgba(16, 185, 129, 0.3);
}

.login-btn:active {
    transform: scale(0.98);
}

.login-btn:hover{
    background: var(--secondary-hover);
    box-shadow: 0 8px 25px rgba(16, 185, 129, 0.4);
}

.footer{
    text-align: center;
    margin-top: 24px;
    color: #94A3B8;
    border-top: 1px solid rgba(255, 255, 255, 0.06);
    padding-top: 18px;
}

.footer p{
    font-weight: 600;
    color: rgba(255, 255, 255, 0.9);
    font-size: 14px;
}

.footer small {
    font-size: 11.5px;
    display: block;
    margin-top: 3px;
    color: var(--gray);
}

/* --- RESPONSIVE MEDIA QUERIES (MOOBILADA YARYAR) --- */

@media (max-width: 480px) {
    body {
        padding: 16px 12px;
    }
    
    .login-card {
        padding: 28px 20px;
        border-radius: 20px;
    }

    .logo-circle {
        width: 70px;
        height: 70px;
        font-size: 28px;
        margin-bottom: 12px;
    }

    .logo h1 {
        font-size: 21px;
    }

    .logo p {
        font-size: 12.5px;
    }

    .input-group input {
        padding: 12px 42px 12px 42px;
    }

    .input-group i.input-icon {
        right: 14px;
        font-size: 15px;
    }

    .toggle-password {
        left: 6px;
    }
}

@media (max-width: 360px) {
    .login-card {
        padding: 22px 16px;
    }

    .logo h1 {
        font-size: 19px;
    }

    .login-btn {
        padding: 12px;
        font-size: 15px;
    }
}

</style>

</head>

<body>

<div class="login-card">

    <div class="logo">
        <div class="logo-circle">
            <i class="fas fa-graduation-cap"></i>
        </div>
        <h1>نظام معهد الخليل</h1>
        <p>مرحباً بك، قم بتسجيل الدخول للمتابعة</p>
    </div>

    <?php if(!empty($error)): ?>
    <div class="error">
        <i class="fas fa-circle-exclamation" style="margin-left: 6px;"></i>
        <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
    </div>
    <?php endif; ?>

    <form method="POST" action="login.php">

        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

        <div class="input-group">
            <i class="fas fa-user input-icon"></i>
            <input type="text" name="username" placeholder="اسم المستخدم" required autocomplete="username">
        </div>

        <div class="input-group">
            <i class="fas fa-lock input-icon"></i>
            <input type="password" id="password" name="password" placeholder="كلمة المرور" required autocomplete="current-password">
            <span class="toggle-password" onclick="togglePassword()" role="button" aria-label="Toggle Password Visibility">
                <i id="eyeIcon" class="fas fa-eye"></i>
            </span>
        </div>

        <div class="remember-section">
            <label>
                <input type="checkbox" name="remember">
                تذكرني
            </label>
        </div>

        <button type="submit" name="login" class="login-btn">
            تسجيل الدخول
        </button>

    </form>

    <div class="footer">
        <p>Alkhalil System v1.0</p>
        <small>Educational Management Platform</small>
    </div>

</div>

<script>
function togglePassword(){
    const password = document.getElementById("password");
    const eye = document.getElementById("eyeIcon");

    if(password.type === "password"){
        password.type = "text";
        eye.classList.remove("fa-eye");
        eye.classList.add("fa-eye-slash");
    }else{
        password.type = "password";
        eye.classList.remove("fa-eye-slash");
        eye.classList.add("fa-eye");
    }
}
</script>

</body>
</html>