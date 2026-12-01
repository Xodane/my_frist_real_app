<?php
require_once '../includes/auth.php';
require_once '../db.php';
require_once '../includes/quran_functions.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$student_id = intval($_GET['student_id'] ?? $_POST['student_id'] ?? 0);

$stmt = $conn->prepare("SELECT id, full_name, class_id FROM students WHERE id = ?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header("Location: quran_progress.php");
    exit();
}

$class_id = intval($student['class_id']);
$surahs = quranSurahs();
$grades = quranGrades();

// Handling Session Messages
$error_message = $_SESSION['error_message'] ?? '';
$success_message = $_SESSION['success_message'] ?? '';
unset($_SESSION['error_message'], $_SESSION['success_message']);

// 1. SAVE NEW ENTRY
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
        $_SESSION['success_message'] = "تم حفظ سجل اليوم بنجاح في دفتر المتابعة.";
    } catch (PDOException $e) {
        error_log('[admin/quran_notebook.php] ' . $e->getMessage());
        $_SESSION['error_message'] = "خطأ في قاعدة البيانات";
    }

    header("Location: quran_notebook.php?student_id=" . $student_id);
    exit();
}

// 2. UPDATE EXISTING ENTRY (VIA MODAL)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_entry') {
    $entry_id = intval($_POST['entry_id'] ?? 0);
    $record_date = $_POST['record_date'] ?? date('Y-m-d');
    $grade = $_POST['grade'] ?? '';
    if (!in_array($grade, $grades, true)) {
        $grade = null;
    }

    try {
        $updateStmt = $conn->prepare("
            UPDATE quran_progress_history 
            SET record_date = ?, sabqi = ?, sabqi_manzil = ?, manzil = ?, grade = ?, teacher_notes = ?
            WHERE id = ? AND student_id = ?
        ");
        $updateStmt->execute([
            $record_date,
            trim($_POST['sabqi'] ?? ''),
            trim($_POST['sabqi_manzil'] ?? ''),
            trim($_POST['manzil'] ?? ''),
            $grade,
            trim($_POST['teacher_notes'] ?? ''),
            $entry_id,
            $student_id
        ]);

        $_SESSION['success_message'] = "تم تعديل السجل بنجاح.";
    } catch (PDOException $e) {
        error_log('[admin/quran_notebook.php] ' . $e->getMessage());
        $_SESSION['error_message'] = "خطأ أثناء تعديل السجل";
    }

    header("Location: quran_notebook.php?student_id=" . $student_id);
    exit();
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
    error_log('[admin/quran_notebook.php] ' . $e->getMessage());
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

        .history-item { border-right: 4px solid var(--dark-blue); background: #f8fafc; border-radius: 8px; padding: 14px; margin-bottom: 12px; position: relative; }
        .history-item .h-date { font-weight: bold; color: var(--dark-blue); font-size: 13px; }
        .history-item .h-grade { float: left; }
        .history-item p { margin: 4px 0; }
        .history-item .h-meta { color: #94a3b8; font-size: 11px; margin-top: 8px; }
        
        .btn-edit-icon {
            float: left; margin-left: 10px; background: none; border: none; color: var(--dark-blue);
            cursor: pointer; font-size: 13px; font-weight: bold; display: inline-flex; align-items: center; gap: 4px;
        }

        .badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
        .badge-excellent { background: #d1e7dd; color: #0f5132; }
        .badge-verygood  { background: #e0f2fe; color: #0369a1; }
        .badge-good      { background: #eaf2fb; color: var(--dark-blue); }
        .badge-fair      { background: #ffedd5; color: #ea580c; }
        .badge-weak      { background: #f8d7da; color: #721c24; }
        .badge-none      { background: #eee; color: #999; }

        .no-data { text-align: center; padding: 20px; color: #777; font-size: 13px; }

        /* MODAL STYLES */
        .modal {
            display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%;
            background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center;
        }
        .modal-content {
            background-color: #fff; padding: 25px; border-radius: 15px; width: 90%; max-width: 550px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.2); animation: fadeIn 0.3s ease-in-out;
        }
        .modal-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 15px; }
        .modal-header h3 { margin: 0; color: var(--dark-blue); font-size: 18px; }
        .close-btn { font-size: 22px; cursor: pointer; color: #aaa; border: none; background: none; }
        .close-btn:hover { color: #000; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>

<body>

    <?php include('../includes/sidebar.php'); ?>

    <div class="main-content">
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2>أهلاً ومرحبا بك.... </h2>
            <div class="header-right">
                <div class="profile" id="profileBtn">
                    <i class="fas fa-user"></i>
                    <span><?= isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : 'المستخدم' ?></span>
                </div>
            </div>
        </header>

        <div class="page-header">
            <h2><i class="fas fa-book-quran"></i> دفتر: <?= htmlspecialchars($student['full_name']) ?></h2>
            <a href="quran_progress.php?class_id=<?= $class_id ?>" class="btn-back"><i class="fas fa-arrow-right"></i> العودة للقائمة</a>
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
                <form method="POST" action="quran_notebook.php?student_id=<?= $student_id ?>">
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

            <!-- History Section -->
            <div class="card">
                <h3><i class="fas fa-clock-rotate-left"></i> السجل التاريخي (آخر 30 سجل)</h3>
                <?php if (empty($history)): ?>
                    <p class="no-data">لا يوجد أي سجل بعد لهذا الطالب.</p>
                <?php else: ?>
                    <?php foreach ($history as $h): ?>
                        <div class="history-item">
                            <span class="h-date"><?= htmlspecialchars($h['record_date']) ?></span>
                            <span class="h-grade badge <?= quranGradeBadge($h['grade']) ?>"><?= htmlspecialchars($h['grade'] ?: 'بدون تقييم') ?></span>
                            
                            <!-- Edit Modal Button -->
                            <button type="button" class="btn-edit-icon" onclick='openEditModal(<?= json_encode($h) ?>)'>
                                <i class="fas fa-edit"></i> تعديل
                            </button>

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

    <!-- EDIT MODAL -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> تعديل سجل المتابعة</h3>
                <button type="button" class="close-btn" onclick="closeEditModal()">&times;</button>
            </div>
            <form method="POST" action="quran_notebook.php?student_id=<?= $student_id ?>">
                <input type="hidden" name="action" value="update_entry">
                <input type="hidden" name="entry_id" id="edit_entry_id">

                <div class="form-group" style="margin-bottom:12px;">
                    <label>التاريخ</label>
                    <input type="date" name="record_date" id="edit_record_date" required>
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label>السبقي</label>
                    <input type="text" name="sabqi" id="edit_sabqi">
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label>سبقي المنزل</label>
                    <input type="text" name="sabqi_manzil" id="edit_sabqi_manzil">
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label>المنزل</label>
                    <input type="text" name="manzil" id="edit_manzil">
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label>التقييم</label>
                    <select name="grade" id="edit_grade">
                        <option value="">-- اختر التقييم --</option>
                        <?php foreach ($grades as $g): ?>
                            <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom:12px;">
                    <label>ملاحظات المعلم</label>
                    <textarea name="teacher_notes" id="edit_teacher_notes"></textarea>
                </div>

                <div style="text-align: left; margin-top: 15px;">
                    <button type="button" onclick="closeEditModal()" class="btn-back" style="background:#6c757d; border:none; cursor:pointer;">إلغاء</button>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> حفظ التعديلات</button>
                </div>
            </form>
        </div>
    </div>

    <script src="../assets/js/dashboard.js"></script>
    <script>
        function openEditModal(data) {
            document.getElementById('edit_entry_id').value = data.id;
            document.getElementById('edit_record_date').value = data.record_date;
            document.getElementById('edit_sabqi').value = data.sabqi || '';
            document.getElementById('edit_sabqi_manzil').value = data.sabqi_manzil || '';
            document.getElementById('edit_manzil').value = data.manzil || '';
            document.getElementById('edit_grade').value = data.grade || '';
            document.getElementById('edit_teacher_notes').value = data.teacher_notes || '';
            
            document.getElementById('editModal').style.display = 'flex';
        }

        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
        }

        // Close modal when clicking outside of it
        window.onclick = function(event) {
            const modal = document.getElementById('editModal');
            if (event.target == modal) {
                closeEditModal();
            }
        }
    </script>
</body>
</html>