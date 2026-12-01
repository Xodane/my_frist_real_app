<?php
require_once '../includes/auth.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !csrf_check()) {
    http_response_code(403);
    exit('Invalid CSRF token. Reload the page and retry.');
}

require_once '../db.php';
require_once '../includes/teacher_functions.php';
require_once '../includes/quran_functions.php';

if (($_SESSION['role'] ?? '') !== 'teacher') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$teacher_info = getTeacherProfile($conn, $user_id);

if (!$teacher_info || empty($teacher_info['class_id'])) {
    header("Location: dashboard.php");
    exit();
}

$class_id = intval($teacher_info['class_id']);
$student_id = intval($_GET['student_id'] ?? $_POST['student_id'] ?? 0);

// Ownership check: this student must belong to the teacher's own class.
$stmt = $conn->prepare("SELECT id, full_name FROM students WHERE id = ? AND class_id = ?");
$stmt->execute([$student_id, $class_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header("Location: quran_progress.php");
    exit();
}

$surahs = quranSurahs();
$grades = quranGrades();
$error_message = '';
$success_message = '';

/*
|--------------------------------------------------------------------------
| Save a new Digital Quran Notebook entry (always INSERT to history,
| and overwrite the Current Progress snapshot)
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_entry') {
    $record_date = $_POST['record_date'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $record_date)) {
        $record_date = date('Y-m-d');
    }

    $grade = $_POST['grade'] ?? '';
    if (!in_array($grade, $grades, true)) {
        $grade = null;
    }

    try {
        saveQuranEntry($conn, [
            'student_id'     => $student_id,
            'class_id'       => $class_id,
            'record_date'    => $record_date,
            'sabqi'          => trim($_POST['sabqi'] ?? ''),
            'sabqi_manzil'   => trim($_POST['sabqi_manzil'] ?? ''),
            'manzil'         => trim($_POST['manzil'] ?? ''),
            'grade'          => $grade,
            'teacher_notes'  => trim($_POST['teacher_notes'] ?? ''),
            'current_surah'  => intval($_POST['current_surah'] ?? 0) ?: null,
            'current_ayah'   => intval($_POST['current_ayah'] ?? 0) ?: null,
            'current_juz'    => intval($_POST['current_juz'] ?? 0) ?: null,
            'completed_juz'  => intval($_POST['completed_juz'] ?? 0),
            'recorded_by'    => $user_id,
        ]);
        
        // ✅ PRG Pattern - Redirect to prevent duplicate on refresh
        $_SESSION['success_message'] = "تم حفظ سجل اليوم بنجاح في دفتر المتابعة.";
        header("Location: quran_notebook.php?student_id=" . $student_id);
        exit();
        
    } catch (PDOException $e) {
        error_log('[teacher/quran_notebook.php] ' . $e->getMessage());
        $error_message = "خطأ في قاعدة البيانات";
    }
}

// ✅ Check for success message from session (after redirect)
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']); // Clear it after displaying
}

$current = getCurrentProgress($conn, $student_id);

try {
    $stmt_hist = $conn->prepare("
        SELECT h.*, u.full_name AS recorded_by_name
        FROM quran_progress_history h
        LEFT JOIN users u ON h.recorded_by = u.id
        WHERE h.student_id = ?
        ORDER BY h.record_date DESC, h.id DESC
        LIMIT 30
    ");
    $stmt_hist->execute([$student_id]);
    $history = $stmt_hist->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('[teacher/quran_notebook.php] ' . $e->getMessage());
    $error_message = "خطأ في قاعدة البيانات";
    $history = [];
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>دفتر متابعة القرآن | Alkhalil System</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root { --dark-blue: #0f4c81; --green: #16a34a; --danger: #dc3545; }
        .page-header {
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
            background: #fff; padding: 20px 25px; margin: 20px; border-radius: 15px; box-shadow: 0 2px 10px rgba(0,0,0,.08);
        }
        .page-header h2 { margin: 0; color: var(--dark-blue); font-size: 22px; }
        .page-header h2 i { margin-left: 10px; color: var(--green); }
        .btn-back {
            background: #6c757d; color: #fff; text-decoration: none; padding: 10px 18px;
            border-radius: 10px; font-size: 14px; display: inline-flex; align-items: center; gap: 8px;
        }
        .error, .success { margin: 0 20px 20px; padding: 15px; border-radius: 10px; font-weight: bold; }
        .error { background: #f8d7da; color: #721c24; border-right: 5px solid var(--danger); }
        .success { background: #d1e7dd; color: #0f5132; border-right: 5px solid var(--green); }

        .current-card {
            margin: 20px; background: linear-gradient(135deg, var(--dark-blue), #13315c); color: #fff;
            border-radius: 15px; padding: 25px; display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 20px;
        }
        .current-card .stat-label { font-size: 12px; opacity: .75; margin-bottom: 4px; }
        .current-card .stat-value { font-size: 18px; font-weight: bold; }

        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin: 20px; }
        @media (max-width: 1000px) { .two-col { grid-template-columns: 1fr; } }
        .card { background: #fff; border-radius: 15px; padding: 22px; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
        .card h3 { margin-top: 0; color: var(--dark-blue); font-size: 16px; border-bottom: 2px solid #f1f5f9; padding-bottom: 10px; }

        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 6px; color: #333; font-size: 13px; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 10px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 13.5px; font-family: inherit;
        }
        .form-group textarea { resize: vertical; min-height: 60px; }
        .btn-save {
            background: var(--green); color: #fff; border: none; padding: 12px 22px;
            border-radius: 10px; font-size: 14px; font-weight: bold; cursor: pointer; margin-top: 6px;
        }

        .history-item { border-right: 4px solid var(--dark-blue); background: #f8fafc; border-radius: 8px; padding: 14px; margin-bottom: 12px; }
        .history-item .h-date { font-weight: bold; color: var(--dark-blue); font-size: 13px; }
        .history-item .h-grade { float: left; }
        .history-item dl { margin: 10px 0 0; font-size: 13px; }
        .history-item dt { font-weight: bold; color: #475569; display: inline; }
        .history-item dd { display: inline; margin: 0 0 0 4px; }
        .history-item p { margin: 4px 0; }
        .history-item .h-meta { color: #94a3b8; font-size: 11px; margin-top: 8px; }

        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-excellent { background: #d1e7dd; color: #0f5132; }
        .badge-verygood  { background: #e0f2fe; color: #0369a1; }
        .badge-good      { background: #eaf2fb; color: var(--dark-blue); }
        .badge-fair      { background: #ffedd5; color: #ea580c; }
        .badge-weak      { background: #f8d7da; color: #721c24; }
        .badge-none      { background: #eee; color: #999; }

        .no-data { text-align: center; padding: 20px; color: #777; font-size: 13px; }
        
        /* ✅ Success message auto-hide */
        .success {
            animation: fadeOut 5s forwards;
        }
        @keyframes fadeOut {
            0% { opacity: 1; }
            70% { opacity: 1; }
            100% { opacity: 0; display: none; }
        }
    </style>
</head>

<body>

    <?php include('../includes/sidebar_teacher.php'); ?>

    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>دفتر متابعة القرآن</h2>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-user-tie"></i>
                    <span><?= htmlspecialchars($teacher_info['full_name']) ?></span>
                </div>
            </div>
        </header>

        <div class="page-header">
            <h2><i class="fas fa-book-quran"></i> دفتر: <?= htmlspecialchars($student['full_name']) ?></h2>
            <a href="quran_progress.php" class="btn-back"><i class="fas fa-arrow-right"></i> العودة للقائمة</a>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?></div>
        <?php endif; ?>

        <!-- Current Progress Snapshot -->
        <div class="current-card">
            <div>
                <div class="stat-label">السورة الحالية</div>
                <div class="stat-value"><?= $current && $current['current_surah'] ? htmlspecialchars($surahs[$current['current_surah']] ?? '—') : '—' ?></div>
            </div>
            <div>
                <div class="stat-label">الآية الحالية</div>
                <div class="stat-value"><?= $current['current_ayah'] ?? '—' ?></div>
            </div>
            <div>
                <div class="stat-label">الجزء الحالي</div>
                <div class="stat-value"><?= $current['current_juz'] ?? '—' ?></div>
            </div>
            <div>
                <div class="stat-label">الأجزاء المكتملة</div>
                <div class="stat-value"><?= intval($current['completed_juz'] ?? 0) ?> / 30</div>
            </div>
            <div>
                <div class="stat-label">آخر تحديث</div>
                <div class="stat-value" style="font-size:14px;">
                    <?= $current && $current['last_updated_at'] ? htmlspecialchars(date('Y-m-d', strtotime($current['last_updated_at']))) : 'لم يبدأ بعد' ?>
                </div>
            </div>
        </div>

        <div class="two-col">
            <!-- New Entry Form -->
            <div class="card">
                <h3><i class="fas fa-pen"></i> تسجيل جلسة اليوم</h3>
                <form method="POST" action="quran_notebook.php?student_id=<?= $student_id ?>
<?= csrf_field() ?>
">
                    <input type="hidden" name="action" value="save_entry">

                    <div class="form-group" style="margin-bottom:14px;">
                        <label>التاريخ</label>
                        <input type="date" name="record_date" value="<?= date('Y-m-d') ?>">
                    </div>

                    <div class="form-group" style="margin-bottom:14px;">
                        <label>السبقي (الدرس الجديد)</label>
                        <input type="text" name="sabqi" placeholder="مثال: سورة البقرة من آية 1 إلى 10">
                    </div>

                    <div class="form-group" style="margin-bottom:14px;">
                        <label>سبقي المنزل (المراجعة القريبة)</label>
                        <input type="text" name="sabqi_manzil" placeholder="مثال: مراجعة درس الأمس">
                    </div>

                    <div class="form-group" style="margin-bottom:14px;">
                        <label>المنزل (المراجعة البعيدة)</label>
                        <input type="text" name="manzil" placeholder="مثال: مراجعة جزء عم">
                    </div>

                    <div class="form-group" style="margin-bottom:14px;">
                        <label>التقييم</label>
                        <select name="grade">
                            <option value="">-- اختر التقييم --</option>
                            <?php foreach ($grades as $g): ?>
                                <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom:14px;">
                        <label>ملاحظات المعلم</label>
                        <textarea name="teacher_notes" placeholder="أي ملاحظات إضافية..."></textarea>
                    </div>

                    <h3 style="font-size:14px; margin-bottom: 10px;"><i class="fas fa-location-dot"></i> تحديث الموقع الحالي</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label>السورة الحالية</label>
                            <select name="current_surah">
                                <option value="">-- بدون تغيير --</option>
                                <?php foreach ($surahs as $num => $name): ?>
                                    <option value="<?= $num ?>" <?= ($current['current_surah'] ?? null) == $num ? 'selected' : '' ?>>
                                        <?= $num ?> - <?= htmlspecialchars($name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>الآية الحالية</label>
                            <input type="number" name="current_ayah" min="1" value="<?= htmlspecialchars($current['current_ayah'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>الجزء الحالي</label>
                            <select name="current_juz">
                                <option value="">-- بدون تغيير --</option>
                                <?php for ($j = 1; $j <= 30; $j++): ?>
                                    <option value="<?= $j ?>" <?= ($current['current_juz'] ?? null) == $j ? 'selected' : '' ?>>جزء <?= $j ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>الأجزاء المكتملة</label>
                            <input type="number" name="completed_juz" min="0" max="30" value="<?= intval($current['completed_juz'] ?? 0) ?>">
                        </div>
                    </div>

                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> حفظ السجل</button>
                </form>
            </div>

            <!-- History (Read-only, immutable, newest first) -->
            <div class="card">
                <h3><i class="fas fa-clock-rotate-left"></i> السجل التاريخي (آخر 30 سجل)</h3>
                <?php if (empty($history)): ?>
                    <p class="no-data">لا يوجد أي سجل بعد لهذا الطالب.</p>
                <?php else: ?>
                    <?php foreach ($history as $h): ?>
                        <div class="history-item">
                            <span class="h-date"><?= htmlspecialchars($h['record_date']) ?></span>
                            <span class="h-grade badge <?= quranGradeBadge($h['grade']) ?>"><?= htmlspecialchars($h['grade'] ?: 'بدون تقييم') ?></span>
                            <div style="clear:both;"></div>
                            <?php if ($h['sabqi']): ?><p><strong>السبقي:</strong> <?= htmlspecialchars($h['sabqi']) ?></p><?php endif; ?>
                            <?php if ($h['sabqi_manzil']): ?><p><strong>سبقي المنزل:</strong> <?= htmlspecialchars($h['sabqi_manzil']) ?></p><?php endif; ?>
                            <?php if ($h['manzil']): ?><p><strong>المنزل:</strong> <?= htmlspecialchars($h['manzil']) ?></p><?php endif; ?>
                            <?php if ($h['teacher_notes']): ?><p><strong>ملاحظات:</strong> <?= htmlspecialchars($h['teacher_notes']) ?></p><?php endif; ?>
                            <div class="h-meta">
                                سجّلها: <?= htmlspecialchars($h['recorded_by_name'] ?? '—') ?>
                                <?php if ($h['current_surah']): ?>
                                    — الموقع وقتها: <?= htmlspecialchars($surahs[$h['current_surah']] ?? '') ?> / آية <?= $h['current_ayah'] ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="../assets/js/dashboard.js"></script>
    <script>
        // ✅ Auto-hide success message after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const successMsg = document.querySelector('.success');
            if (successMsg) {
                setTimeout(function() {
                    successMsg.style.display = 'none';
                }, 5000);
            }
        });
    </script>
</body>
</html>