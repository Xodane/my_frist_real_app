<?php
/* ==========================================================
   TEACHER PROFILE — Teacher Identity Dashboard
   Read-only profile for the logged-in teacher.
   Only the password can be changed here (see change_password.php).
   ========================================================== */

require_once '../includes/auth.php';
require_once '../db.php';

if (($_SESSION['role'] ?? '') !== 'teacher') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$error_message = '';
$teacher = null;
$class_id = 0;
$teacher_id = 0;

// Stats
$students_count = 0;
$subac_count = 0;
$exam_requests_count = 0;
$attendance_completion = 0;

// Activity feed
$activity_feed = [];

try {
    /* -----------------------------------------------------
       1) Teacher identity + class
       ----------------------------------------------------- */
    $stmt = $conn->prepare("
        SELECT
            t.id            AS teacher_id,
            t.user_id,
            t.teacher_code,
            t.phone,
            t.email,
            t.image,
            t.dob,
            t.hire_date,
            t.class_id,
            t.status        AS employment_status,
            u.full_name,
            u.username,
            u.role,
            u.status        AS account_status,
            u.updated_at    AS user_updated_at,
            c.class_name,
            c.class_code,
            c.group_type
        FROM teachers t
        INNER JOIN users u ON t.user_id = u.id
        LEFT JOIN classes c ON t.class_id = c.id
        WHERE t.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$user_id]);
    $teacher = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$teacher) {
        $error_message = "لم يتم العثور على ملف تعريف المعلم الخاص بك في النظام.";
    } else {
        $teacher_id = intval($teacher['teacher_id']);
        $class_id   = intval($teacher['class_id']);

        if ($class_id > 0) {

            /* Total Students */
            $s = $conn->prepare("SELECT COUNT(*) FROM students WHERE class_id = ?");
            $s->execute([$class_id]);
            $students_count = (int) $s->fetchColumn();

            /* Completed Subac sessions for this class */
            $h = $conn->prepare("SELECT COUNT(*) FROM subac_sessions WHERE class_id = ? AND status = 'completed'");
            $h->execute([$class_id]);
            $subac_count = (int) $h->fetchColumn();

            /* Attendance Completion % — days recorded this month / days elapsed this month */
            $first_day    = date('Y-m-01');
            $today        = date('Y-m-d');
            $days_elapsed = max(1, (int) date('j'));

            $a = $conn->prepare("
                SELECT COUNT(DISTINCT attendance_date)
                FROM attendance
                WHERE class_id = ? AND attendance_date BETWEEN ? AND ?
            ");
            $a->execute([$class_id, $first_day, $today]);
            $recorded_days = (int) $a->fetchColumn();

            $attendance_completion = min(100, round(($recorded_days / $days_elapsed) * 100));
        }

        /* Completed exams for this teacher's class */
        $e = $conn->prepare("SELECT COUNT(*) FROM exam_student_attempts sa INNER JOIN students s ON s.id = sa.student_id WHERE s.class_id = ? AND sa.status = 'completed'");
        $e->execute([$class_id]);
        $exam_requests_count = (int) $e->fetchColumn();

        /* -----------------------------------------------------
           2) Recent Activity — merged from real tables
           ----------------------------------------------------- */

        // Latest attendance submitted by this teacher
        $r = $conn->prepare("
            SELECT attendance_date, MAX(created_at) AS created_at
            FROM attendance
            WHERE class_id = ? AND recorded_by = ?
            GROUP BY attendance_date
            ORDER BY created_at DESC
            LIMIT 1
        ");
        $r->execute([$class_id, $user_id]);
        if ($row = $r->fetch(PDO::FETCH_ASSOC)) {
            $activity_feed[] = [
                'icon' => 'fa-clipboard-check',
                'text' => 'تم تسجيل الحضور ليوم ' . $row['attendance_date'],
                'time' => $row['created_at'],
            ];
        }

        // Latest completed exam in this class
        $r = $conn->prepare("
            SELECT et.name AS exam_type, sa.completed_at AS created_at
            FROM exam_student_attempts sa
            INNER JOIN students s ON s.id = sa.student_id
            INNER JOIN exam_sessions es ON es.id = sa.exam_session_id
            LEFT JOIN exam_templates et ON et.id = es.exam_template_id
            WHERE s.class_id = ? AND sa.status = 'completed'
            ORDER BY sa.completed_at DESC
            LIMIT 1
        ");
        $r->execute([$class_id]);
        if ($row = $r->fetch(PDO::FETCH_ASSOC)) {
            $activity_feed[] = [
                'icon' => 'fa-file-signature',
                'text' => 'تم إنهاء اختبار (' . htmlspecialchars($row['exam_type'] ?? '') . ')',
                'time' => $row['created_at'],
            ];
        }

        // Latest completed Subac session
        $r = $conn->prepare("
            SELECT session_date, created_at
            FROM subac_sessions
            WHERE class_id = ? AND status = 'completed'
            ORDER BY created_at DESC
            LIMIT 1
        ");
        $r->execute([$class_id]);
        if ($row = $r->fetch(PDO::FETCH_ASSOC)) {
            $activity_feed[] = [
                'icon' => 'fa-circle-nodes',
                'text' => 'تم إنهاء جلسة سبق بتاريخ ' . htmlspecialchars($row['session_date']),
                'time' => $row['created_at'],
            ];
        }

        // Optional: login_logs, if that table exists in your system.
        // Wrapped in try/catch so the page still works if it doesn't.
        try {
            $r = $conn->prepare("
                SELECT login_time
                FROM login_logs
                WHERE user_id = ?
                ORDER BY login_time DESC
                LIMIT 1
            ");
            $r->execute([$user_id]);
            if ($row = $r->fetch(PDO::FETCH_ASSOC)) {
                $activity_feed[] = [
                    'icon' => 'fa-right-to-bracket',
                    'text' => 'آخر تسجيل دخول',
                    'time' => $row['login_time'],
                ];
            }
        } catch (PDOException $e) {
            // login_logs table not present yet — skip silently.
        }

        // Password / account last update (best-effort proxy from users.updated_at)
        if (!empty($teacher['user_updated_at'])) {
            $activity_feed[] = [
                'icon' => 'fa-key',
                'text' => 'آخر تحديث للحساب',
                'time' => $teacher['user_updated_at'],
            ];
        }

        // Sort feed by time desc, keep latest 5
        usort($activity_feed, fn($a, $b) => strtotime($b['time']) <=> strtotime($a['time']));
        $activity_feed = array_slice($activity_feed, 0, 5);
    }

} catch (PDOException $e) {
    error_log('[teacher/profile.php] ' . $e->getMessage());
    $error_message = "خطأ في قاعدة البيانات";
}

function time_ago($datetime) {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)    return 'الآن';
    if ($diff < 3600)  return floor($diff / 60) . ' دقيقة';
    if ($diff < 86400) return floor($diff / 3600) . ' ساعة';
    return floor($diff / 86400) . ' يوم';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الملف الشخصي | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/profile.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>

<?php include('../includes/sidebar_teacher.php'); ?>

<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>الملف الشخصي للمعلم</h2>
        <div class="header-right">
            <div class="profile">
                <i class="fas fa-user-tie"></i>
                <span><?= isset($teacher['full_name']) ? htmlspecialchars($teacher['full_name']) : 'المعلم' ?></span>
            </div>
        </div>
    </header>

    <?php if (!empty($error_message)): ?>
        <div class="alert-bar"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?></div>
    <?php else: ?>

        <!-- 1. HERO PROFILE CARD -->
        <section class="profile-hero">
            <div class="profile-hero-left">
                <div class="hero-avatar">
                    <?php if (!empty($teacher['image'])): ?>
                        <img src="../uploads/teachers/<?= htmlspecialchars($teacher['image']) ?>" alt="صورة المعلم">
                    <?php else: ?>
                        <i class="fas fa-user-tie"></i>
                    <?php endif; ?>
                </div>
                <div class="hero-info">
                    <h1><?= htmlspecialchars($teacher['full_name']) ?></h1>
                    <p class="hero-sub">
                        <span><i class="fas fa-id-badge"></i> <?= htmlspecialchars($teacher['teacher_code']) ?></span>
                        <span><i class="fas fa-school"></i> <?= htmlspecialchars($teacher['class_name'] ?? 'لم يُحدد بعد') ?></span>
                    </p>
                    <span class="status-badge <?= $teacher['account_status'] === 'active' ? 'active' : 'inactive' ?>">
                        <i class="fas fa-circle"></i>
                        <?= $teacher['account_status'] === 'active' ? 'نشط' : 'غير نشط' ?>
                    </span>
                </div>
            </div>
            <div class="profile-hero-right">
                <button class="btn-change-password" onclick="openPasswordModal()">
                    <i class="fas fa-lock"></i> تغيير كلمة المرور
                </button>
            </div>
        </section>

        <!-- 2. QUICK STATISTICS -->
        <section class="cards profile-stats">
            <div class="card">
                <i class="fas fa-user-graduate"></i>
                <h3><?= $students_count ?></h3>
                <p>إجمالي الطلاب</p>
            </div>
            <div class="card">
                <i class="fas fa-circle-nodes"></i>
                <h3><?= $subac_count ?></h3>
                <p>جلسات السبق المكتملة</p>
            </div>
            <div class="card">
                <i class="fas fa-file-signature"></i>
                <h3><?= $exam_requests_count ?></h3>
                <p>اختبارات مكتملة للفصل</p>
            </div>
            <div class="card">
                <i class="fas fa-clipboard-check"></i>
                <h3><?= $attendance_completion ?>%</h3>
                <p>نسبة إكمال الحضور</p>
            </div>
        </section>

        <div class="profile-grid">

            <!-- 3. PERSONAL INFORMATION -->
            <div class="card info-card">
                <h3 class="info-card-title"><i class="fas fa-id-card"></i> المعلومات الشخصية</h3>
                <div class="info-list">
                    <div class="info-row"><span>الاسم الكامل</span><strong><?= htmlspecialchars($teacher['full_name']) ?></strong></div>
                    <div class="info-row"><span>رمز المعلم</span><strong><?= htmlspecialchars($teacher['teacher_code']) ?></strong></div>
                    <div class="info-row"><span>اسم المستخدم</span><strong><?= htmlspecialchars($teacher['username']) ?></strong></div>
                    <div class="info-row"><span>رقم الهاتف</span><strong><?= htmlspecialchars($teacher['phone'] ?: '—') ?></strong></div>
                    <div class="info-row"><span>البريد الإلكتروني</span><strong><?= htmlspecialchars($teacher['email'] ?: '—') ?></strong></div>
                    <div class="info-row"><span>تاريخ التعيين</span><strong><?= $teacher['hire_date'] ? date('Y-m-d', strtotime($teacher['hire_date'])) : '—' ?></strong></div>
                    <div class="info-row"><span>حالة الحساب</span><strong><?= $teacher['account_status'] === 'active' ? 'نشط' : 'غير نشط' ?></strong></div>
                </div>
                <p class="info-note"><i class="fas fa-circle-info"></i> هذه البيانات يديرها الإدارة فقط.</p>
            </div>

            <!-- 4. TEACHING INFORMATION -->
            <div class="card info-card">
                <h3 class="info-card-title"><i class="fas fa-chalkboard-teacher"></i> معلومات التدريس</h3>
                <div class="info-list">
                    <div class="info-row"><span>الفصل المسند</span><strong><?= htmlspecialchars($teacher['class_name'] ?? '—') ?> <?= $teacher['class_code'] ? '(' . htmlspecialchars($teacher['class_code']) . ')' : '' ?></strong></div>
                    <div class="info-row"><span>عدد الطلاب</span><strong><?= $students_count ?></strong></div>
                    <div class="info-row"><span>جلسات السبق المكتملة</span><strong><?= $subac_count ?></strong></div>
                    <div class="info-row"><span>الدور الوظيفي</span><strong><?= htmlspecialchars($teacher['role']) ?></strong></div>
                    <div class="info-row"><span>حالة التوظيف</span><strong><?= htmlspecialchars($teacher['employment_status'] ?: '—') ?></strong></div>
                </div>
            </div>
        </div>

        <!-- 5. RECENT ACTIVITY -->
        <div class="card timeline-card">
            <h3 class="info-card-title"><i class="fas fa-clock-rotate-left"></i> النشاط الأخير</h3>
            <?php if (empty($activity_feed)): ?>
                <p class="info-note">لا يوجد نشاط مسجل بعد.</p>
            <?php else: ?>
                <div class="timeline">
                    <?php foreach ($activity_feed as $item): ?>
                        <div class="timeline-item">
                            <div class="timeline-icon"><i class="fas <?= $item['icon'] ?>"></i></div>
                            <div class="timeline-content">
                                <p><?= $item['text'] ?></p>
                                <span><?= time_ago($item['time']) ?> — <?= date('Y-m-d H:i', strtotime($item['time'])) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- 6. SECURITY -->
        <div class="card info-card">
            <h3 class="info-card-title"><i class="fas fa-shield-halved"></i> الأمان</h3>
            <div class="info-list">
                <div class="info-row"><span>آخر تحديث للحساب</span><strong><?= $teacher['user_updated_at'] ? date('Y-m-d H:i', strtotime($teacher['user_updated_at'])) : '—' ?></strong></div>
                <div class="info-row"><span>حالة الحساب</span><strong><?= $teacher['account_status'] === 'active' ? 'نشط' : 'غير نشط' ?></strong></div>
            </div>
            <button class="btn-change-password" onclick="openPasswordModal()">
                <i class="fas fa-lock"></i> تغيير كلمة المرور
            </button>
        </div>

    <?php endif; ?>
</div>

<!-- CHANGE PASSWORD MODAL -->
<div class="modal-overlay" id="passwordModalOverlay">
    <div class="modal-box">
        <div class="modal-header">
            <h3><i class="fas fa-lock"></i> تغيير كلمة المرور</h3>
            <button class="modal-close" onclick="closePasswordModal()">&times;</button>
        </div>
        <form id="passwordForm">
            <?= csrf_field() ?>
            <div class="modal-body">
                <div id="passwordFormError" class="form-error" style="display:none;"></div>
                <div id="passwordFormSuccess" class="form-success" style="display:none;"></div>

                <label>كلمة المرور الحالية</label>
                <input type="password" name="current_password" required>

                <label>كلمة المرور الجديدة</label>
                <input type="password" name="new_password" id="new_password" required minlength="8">

                <label>تأكيد كلمة المرور الجديدة</label>
                <input type="password" name="confirm_password" required minlength="8">

                <p class="form-hint">يجب أن تحتوي على 8 أحرف على الأقل، وتشمل حرفًا ورقمًا.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closePasswordModal()">إلغاء</button>
                <button type="submit" class="btn-save">حفظ</button>
            </div>
        </form>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
<script src="../assets/js/profile.js"></script>
</body>
</html>