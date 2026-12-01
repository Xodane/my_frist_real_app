<?php
// Lagu beddelay xaqiijinta dhexe ee nidaamkaaga
require_once '../includes/auth.php';
require_once '../db.php';

// Hubi in qofka soo galay uu yahay Macalin (Haddii role-ku ku jiro session-ka)
if (isset($_SESSION['role']) && $_SESSION['role'] !== 'teacher') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$error_message = '';
$teacher_info = null;
$class_id = 0;

$students_count = 0;
$today_attendance_done = false;
$exam_candidates_count = 0;
$today_absent_count = 0;

try {
    $stmt_teacher = $conn->prepare("
        SELECT t.id AS teacher_id, t.class_id, t.image, c.class_name, c.class_code,
               u.full_name, u.status AS account_status, u.updated_at AS account_updated_at
        FROM teachers t
        INNER JOIN users u ON t.user_id = u.id
        LEFT JOIN classes c ON t.class_id = c.id
        WHERE t.user_id = ?
    ");
    $stmt_teacher->execute([$user_id]);
    $teacher_info = $stmt_teacher->fetch(PDO::FETCH_ASSOC);

    if (!$teacher_info) {
        $error_message = "خطأ: لم يتم العثور على ملف تعريف المعلم الخاص بك في النظام.";
    } elseif (empty($teacher_info['class_id'])) {
        $error_message = "تنبيه: لم يتم ربط حسابك بأي فصل دراسي حالياً. يرجى مراجعة الإدارة.";
    } else {
        $class_id = intval($teacher_info['class_id']);

        // Metric A: Total Students
        $stmt_stud = $conn->prepare("SELECT COUNT(*) FROM students WHERE class_id = ?");
        $stmt_stud->execute([$class_id]);
        $students_count = $stmt_stud->fetchColumn();

        // Metric B: (Halaqat la tirtiray — Subac hadda fasalka ayuu si toos ah ugu dhisan yahay)

        // Metric C: Exam Candidates
        $stmt_ex = $conn->prepare("
            SELECT COUNT(*) FROM student_exam_assignments sea
            INNER JOIN students s ON sea.student_id = s.id
            WHERE s.class_id = ? AND sea.status = 'waiting'
        ");
        $stmt_ex->execute([$class_id]);
        $exam_candidates_count = $stmt_ex->fetchColumn();

        // Metric D: Today's Absences
        $stmt_abs = $conn->prepare("
            SELECT COUNT(*) FROM attendance a
            INNER JOIN students s ON a.student_id = s.id
            WHERE s.class_id = ? AND a.attendance_date = CURRENT_DATE() AND a.status = 'absent'
        ");
        $stmt_abs->execute([$class_id]);
        $today_absent_count = $stmt_abs->fetchColumn();

        // Metric E: Attendance Status Check
        $stmt_att_check = $conn->prepare("
            SELECT COUNT(*) FROM attendance a
            INNER JOIN students s ON a.student_id = s.id
            WHERE s.class_id = ? AND a.attendance_date = CURRENT_DATE()
        ");
        $stmt_att_check->execute([$class_id]);
        if ($stmt_att_check->fetchColumn() > 0) {
            $today_attendance_done = true;
        }

        // Fetch Follow-up Feed
        $stmt_feed = $conn->prepare("
            SELECT s.full_name, af.reason, af.status, af.updated_at
            FROM attendance_followups af
            INNER JOIN students s ON af.student_id = s.id
            WHERE s.class_id = ? AND af.created_at >= CURRENT_DATE()
            ORDER BY af.id DESC LIMIT 5
        ");
        $stmt_feed->execute([$class_id]);
        $followup_feed = $stmt_feed->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    $error_message = "خطأ في قاعدة البيانات: " . $e->getMessage();
}

$current_hour = intval(date('H'));
$active_session_task = 'Morning';
if ($current_hour >= 10 && $current_hour < 14) {
    $active_session_task = 'Breakfast';
} elseif ($current_hour >= 14) {
    $active_session_task = 'Afternoon';
}

/* ==========================================================
   ADDITIVE / OPTIONAL — purely for the new UI sections below.
   Each is isolated in its own try/catch so it can never break
   the page or affect the metrics/logic above.
   ========================================================== */

// Derived attendance rate (no new query — computed from existing values)
$attendance_rate = $students_count > 0
    ? round((($students_count - $today_absent_count) / $students_count) * 100)
    : 100;

// Arabic greeting based on time of day (uses $current_hour, already computed above)
$greeting = $current_hour < 12 ? 'صباح الخير' : 'مساء الخير';

// Arabic day / month names (avoids relying on the intl extension)
$ar_days = [1 => 'الإثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة', 6 => 'السبت', 7 => 'الأحد'];
$ar_months = [1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس', 9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'];
$today_day_name   = $ar_days[intval(date('N'))];
$today_full_date  = intval(date('j')) . ' ' . $ar_months[intval(date('n'))] . ' ' . date('Y');
$hour12           = date('h:i');
$ampm             = $current_hour < 12 ? 'صباحاً' : 'مساءً';

// Quran Progress Summary — optional, only if a `quran_progress` table exists.
$quran_available = false;
$quran_updated_count = 0;
if ($class_id > 0) {
    try {
        $qp = $conn->prepare("
            SELECT COUNT(DISTINCT student_id) FROM quran_progress
            WHERE class_id = ? AND progress_date = CURRENT_DATE()
        ");
        $qp->execute([$class_id]);
        $quran_updated_count = (int) $qp->fetchColumn();
        $quran_available = true;
    } catch (PDOException $e) {
        $quran_available = false;
    }
}
$quran_remaining   = max(0, $students_count - $quran_updated_count);
$quran_percentage  = $students_count > 0 ? round(($quran_updated_count / $students_count) * 100) : 0;

// Recent Activity feed — merged from existing tables, read-only.
$activity_feed = [];
if ($class_id > 0) {

    try {
        $r = $conn->prepare("
            SELECT attendance_date, MAX(created_at) AS created_at
            FROM attendance WHERE class_id = ? AND recorded_by = ?
            GROUP BY attendance_date ORDER BY created_at DESC LIMIT 1
        ");
        $r->execute([$class_id, $user_id]);
        if ($row = $r->fetch(PDO::FETCH_ASSOC)) {
            $activity_feed[] = ['icon' => 'fa-clipboard-check', 'text' => 'تم تسجيل الحضور ليوم ' . $row['attendance_date'], 'time' => $row['created_at']];
        }
    } catch (PDOException $e) { /* ignore */ }

    try {
        $r = $conn->prepare("
            SELECT et.name AS exam_type, sa.completed_at AS created_at
            FROM exam_student_attempts sa
            INNER JOIN students s ON s.id = sa.student_id
            INNER JOIN exam_sessions es ON es.id = sa.exam_session_id
            LEFT JOIN exam_templates et ON et.id = es.exam_template_id
            WHERE s.class_id = ? AND sa.status = 'completed'
            ORDER BY sa.completed_at DESC LIMIT 1
        ");
        $r->execute([$class_id ?? 0]);
        if ($row = $r->fetch(PDO::FETCH_ASSOC)) {
            $activity_feed[] = ['icon' => 'fa-file-signature', 'text' => 'تم إنهاء اختبار (' . htmlspecialchars($row['exam_type'] ?? '') . ')', 'time' => $row['created_at']];
        }
    } catch (PDOException $e) { /* ignore */ }

    if ($quran_available) {
        try {
            $r = $conn->prepare("
                SELECT MAX(created_at) AS created_at FROM quran_progress
                WHERE class_id = ? AND progress_date = CURRENT_DATE()
            ");
            $r->execute([$class_id]);
            if (($row = $r->fetch(PDO::FETCH_ASSOC)) && !empty($row['created_at'])) {
                $activity_feed[] = ['icon' => 'fa-book-open-reader', 'text' => 'تحديث إنجاز القرآن اليومي', 'time' => $row['created_at']];
            }
        } catch (PDOException $e) { /* ignore */ }
    }

    try {
        $r = $conn->prepare("SELECT login_time FROM login_logs WHERE user_id = ? ORDER BY login_time DESC LIMIT 1");
        $r->execute([$user_id]);
        if ($row = $r->fetch(PDO::FETCH_ASSOC)) {
            $activity_feed[] = ['icon' => 'fa-right-to-bracket', 'text' => 'آخر تسجيل دخول', 'time' => $row['login_time']];
        }
    } catch (PDOException $e) { /* login_logs table not present — skip silently */ }

    if (!empty($teacher_info['account_updated_at'])) {
        $activity_feed[] = ['icon' => 'fa-id-card', 'text' => 'تحديث في الملف الشخصي', 'time' => $teacher_info['account_updated_at']];
    }

    usort($activity_feed, fn($a, $b) => strtotime($b['time']) <=> strtotime($a['time']));
    $activity_feed = array_slice($activity_feed, 0, 5);
}

function td_time_ago($datetime) {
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
    <title>لوحة تحكم المعلم | Alkhalil System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/teacher-dashboard-redesign.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body>

    <!-- Lagu beddelay sidebar_teacher.php si looga fogaado kan Admin-ka -->
    <?php include('../includes/sidebar_teacher.php'); ?>

    <div class="main-content td-dashboard">

        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>لوحة تحكم إدارة حلقة التحفيظ - قسم المعلمين</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?php echo htmlspecialchars($_SESSION['username']); ?></span>
                </div>
            </div>
        </header>

        <?php if (!empty($error_message)): ?>
            <div class="alert-bar">
                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <?php if ($teacher_info && $class_id > 0): ?>

            <!-- 1. HERO SECTION -->
            <section class="td-hero">
                <div class="td-hero-pattern"></div>
                <div class="td-hero-content">
                    <div class="td-hero-left">
                        <div class="td-hero-avatar">
                            <?php if (!empty($teacher_info['image'])): ?>
                                <img src="../uploads/teachers/<?= htmlspecialchars($teacher_info['image']) ?>" alt="">
                            <?php else: ?>
                                <i class="fas fa-user-tie"></i>
                            <?php endif; ?>
                        </div>
                        <div>
                            <p class="td-hero-greeting">السلام عليكم، <?= $greeting ?></p>
                            <h1>أستاذ  :   <?= htmlspecialchars($teacher_info['full_name']) ?></h1>
                            <div class="td-hero-meta">
                                <span><i class="fas fa-school"></i> <?= htmlspecialchars($teacher_info['class_name']) ?> (<?= htmlspecialchars($teacher_info['class_code']) ?>)</span>
                                <span class="td-status-badge <?= ($teacher_info['account_status'] ?? '') === 'active' ? 'active' : 'inactive' ?>">
                                    <i class="fas fa-circle"></i> <?= ($teacher_info['account_status'] ?? '') === 'active' ? 'نشط' : 'غير نشط' ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="td-hero-right">
                        <div class="td-hero-date">
                            <span class="td-day"><?= $today_day_name ?></span>
                            <span class="td-date"><?= $today_full_date ?></span>
                            <span class="td-clock" id="tdLiveClock" data-hour="<?= date('H') ?>" data-min="<?= date('i') ?>"><?= $hour12 ?> <?= $ampm ?></span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. QUICK STATISTICS -->
            <section class="td-stats">
                <div class="td-stat-card">
                    <div class="td-stat-icon blue"><i class="fas fa-user-graduate"></i></div>
                    <div class="td-stat-info">
                        <h3><?= intval($students_count) ?></h3>
                        <p>إجمالي الطلاب</p>
                    </div>
                </div>
                <div class="td-stat-card">
                    <div class="td-stat-icon green"><i class="fas fa-microphone"></i></div>
                    <div class="td-stat-info">
                        <h3><a href="subac_control_center.php" style="color:inherit;text-decoration:none;">السبق</a></h3>
                        <p>SUBAC CONTROL CENTER</p>
                    </div>
                </div>
                <div class="td-stat-card">
                    <div class="td-stat-icon gold"><i class="fas fa-file-signature"></i></div>
                    <div class="td-stat-info">
                        <h3><?= intval($exam_candidates_count) ?></h3>
                        <p>طلبات الاختبار</p>
                    </div>
                </div>
                <div class="td-stat-card">
                    <div class="td-stat-icon <?= $attendance_rate >= 80 ? 'green' : ($attendance_rate >= 50 ? 'gold' : 'red') ?>"><i class="fas fa-chart-pie"></i></div>
                    <div class="td-stat-info">
                        <h3><?= $attendance_rate ?>%</h3>
                        <p>نسبة الحضور اليوم</p>
                    </div>
                </div>
            </section>

            <div class="td-layout">
                <div class="td-col-main">

                    <!-- 4. TODAY'S TASKS -->
                    <div class="td-panel">
                        <h3 class="td-panel-title"><i class="fas fa-calendar-day" style="color:var(--td-gold)"></i> مهام اليوم</h3>

                        <div class="td-task <?= ($active_session_task === 'Morning') ? 'active' : '' ?> <?= ($today_attendance_done && $active_session_task != 'Morning') ? 'done' : '' ?>">
                            <div class="td-task-info">
                                <h4>الحضور الصباحي</h4>
                                <p><i class="far fa-clock"></i> 06:30 صباحاً</p>
                            </div>
                            <a href="attendance.php?session=morning" class="td-task-btn">ابدأ</a>
                        </div>

                        <div class="td-task <?= ($active_session_task === 'Breakfast') ? 'active' : '' ?>">
                            <div class="td-task-info">
                                <h4>حضور فترة الإفطار</h4>
                                <p><i class="far fa-clock"></i> 10:00 صباحاً</p>
                            </div>
                            <a href="attendance.php?session=breakfast" class="td-task-btn">ابدأ</a>
                        </div>

                        <div class="td-task <?= ($active_session_task === 'Afternoon') ? 'active' : '' ?>">
                            <div class="td-task-info">
                                <h4>الحضور المسائي</h4>
                                <p><i class="far fa-clock"></i> 02:00 مساءً</p>
                            </div>
                            <a href="attendance.php?session=afternoon" class="td-task-btn">ابدأ</a>
                        </div>

                        <div class="td-task purple">
                            <div class="td-task-info">
                                <h4>تحديث إنجاز القرآن اليومي</h4>
                                <p><i class="fas fa-triangle-exclamation"></i> السبقي والمنزل لجميع الطلاب</p>
                            </div>
                            <a href="quran_progress.php" class="td-task-btn purple">تحديث</a>
                        </div>
                    </div>

                    <!-- 5. QURAN PROGRESS SUMMARY -->
                    <div class="td-panel">
                        <h3 class="td-panel-title"><i class="fas fa-book-open-reader" style="color:#a855f7"></i> إنجاز القرآن اليومي</h3>
                        <?php if ($quran_available): ?>
                            <div class="td-quran-summary">
                                <div class="td-quran-numbers">
                                    <strong><?= $quran_updated_count ?> / <?= intval($students_count) ?></strong>
                                    <span>طالب تم تحديثه — متبقي <?= $quran_remaining ?></span>
                                </div>
                                <div class="td-progress-bar">
                                    <div class="td-progress-fill" style="width:<?= $quran_percentage ?>%"></div>
                                </div>
                                <span class="td-progress-pct"><?= $quran_percentage ?>%</span>
                            </div>
                        <?php else: ?>
                            <p class="td-empty-note">لا توجد بيانات إنجاز قرآن مرتبطة بعد. <a href="quran_progress.php">ابدأ التسجيل الآن</a>.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Followups (kept from existing dashboard) -->
                    <div class="td-panel">
                        <h3 class="td-panel-title"><i class="fas fa-headset" style="color:var(--td-green)"></i> متابعة الطلاب المتغيبين (عرض فقط)</h3>
                        <?php if (!empty($followup_feed)): ?>
                            <div class="td-table-wrap">
                                <table class="td-table">
                                    <thead>
                                        <tr><th>الطالب</th><th>الإفادة</th><th>الحالة</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($followup_feed as $feed): ?>
                                            <tr>
                                                <td><strong><?= htmlspecialchars($feed['full_name']) ?></strong></td>
                                                <td><?= htmlspecialchars($feed['reason'] ?? 'لم يتم إدخال تفاصيل السبب بعد.') ?></td>
                                                <td>
                                                    <?php
                                                    $status_class = 'pending'; $status_text = 'قيد الانتظار';
                                                    if ($feed['status'] === 'resolved') { $status_class = 'resolved'; $status_text = 'محلولة'; }
                                                    elseif ($feed['status'] === 'called') { $status_class = 'called'; $status_text = 'تم الاتصال'; }
                                                    ?>
                                                    <span class="td-badge <?= $status_class ?>"><?= $status_text ?></span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="td-empty-note">لا توجد طلبات متابعة غياب مسجلة اليوم.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="td-col-side">

                    <!-- 3. QUICK ACCESS -->
                    <div class="td-panel">
                        <h3 class="td-panel-title"><i class="fas fa-bolt" style="color:var(--td-gold)"></i> الوصول السريع</h3>
                        <div class="td-quick-grid">
                            <a href="my_class.php" class="td-quick-tile">
                                <i class="fas fa-school"></i><span>بيانات فصلي</span><small>معلومات الفصل</small>
                            </a>
                            <a href="students.php" class="td-quick-tile">
                                <i class="fas fa-users"></i><span>قائمة الطلاب</span><small>عرض الطلاب</small>
                            </a>
                            <a href="subac_control_center.php" class="td-quick-tile">
                                <i class="fas fa-microphone"></i><span>السبق الجماعي</span><small>Subac Control Center</small>
                            </a>
                            <a href="attendance.php" class="td-quick-tile">
                                <i class="fas fa-clipboard-user"></i><span>الحضور</span><small>سجل الحضور</small>
                            </a>
                            <a href="quran_progress.php" class="td-quick-tile">
                                <i class="fas fa-book-open-reader"></i><span>القرآن</span><small>إنجاز الحفظ</small>
                            </a>
                            <a href="exam_results.php" class="td-quick-tile">
                                <i class="fas fa-graduation-cap"></i><span>الاختبارات</span><small>نتائج الطلاب</small>
                            </a>
                            <a href="reports.php" class="td-quick-tile">
                                <i class="fas fa-chart-pie"></i><span>التقارير</span><small>الأداء العام</small>
                            </a>
                            <a href="profile.php" class="td-quick-tile">
                                <i class="fas fa-id-card"></i><span>ملفي</span><small>الملف الشخصي</small>
                            </a>
                        </div>
                    </div>

                    <!-- 6. RECENT ACTIVITIES -->
                    <div class="td-panel">
                        <h3 class="td-panel-title"><i class="fas fa-clock-rotate-left" style="color:var(--td-blue)"></i> النشاط الأخير</h3>
                        <?php if (empty($activity_feed)): ?>
                            <p class="td-empty-note">لا يوجد نشاط مسجل بعد.</p>
                        <?php else: ?>
                            <div class="td-timeline">
                                <?php foreach ($activity_feed as $item): ?>
                                    <div class="td-timeline-item">
                                        <div class="td-timeline-icon"><i class="fas <?= $item['icon'] ?>"></i></div>
                                        <div class="td-timeline-content">
                                            <p><?= $item['text'] ?></p>
                                            <span><?= td_time_ago($item['time']) ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- 11. FOOTER -->
            <footer class="td-footer">
                <span>Alkhalil System v1.0</span>
                <span>&middot;</span>
                <span>الحالة: <i class="fas fa-circle" style="color:var(--td-green);font-size:8px"></i> متصل</span>
            </footer>

        <?php endif; ?>
    </div>

    <script src="../assets/js/dashboard.js"></script>
    <script src="../assets/js/teacher-dashboard-redesign.js"></script>
</body>
</html>