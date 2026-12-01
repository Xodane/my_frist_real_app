<?php
/**
 * includes/subac_control_center.php
 * =========================================================
 * CORE — SUBAC CONTROL CENTER
 * =========================================================
 * Kani ma aha entry point. Waxaa la geliyaa (`include`) oo kaliya
 * `admin/subac_control_center.php` iyo `teacher/subac_control_center.php`
 * kadib markay isu hubiyaan role-ka + go'aamiyaan $class_id-ga sax ah.
 *
 * Waxay filayaan variable-yadan si ay u shaqeeyaan:
 *   $conn      - PDO connection (laga soo qaatay ../db.php)
 *   $userId    - $_SESSION['user_id']
 *   $class_id  - fasalka la maamulayo (int, la hubiyay wrapper-ka)
 *   $SCC_ROLE  - 'admin' | 'teacher'
 */

if (empty($conn) || empty($class_id) || empty($SCC_ROLE)) {
    die('خطأ: بيانات غير مكتملة لتحميل مركز التحكم بالسبق.');
}

$stmtClass = $conn->prepare("SELECT id, class_name, class_code FROM classes WHERE id = ?");
$stmtClass->execute([$class_id]);
$classInfo = $stmtClass->fetch(PDO::FETCH_ASSOC);
if (!$classInfo) {
    die('خطأ: الفصل غير موجود.');
}

// Asal-jid (base path) ee assets/includes ee HTML-ka — labada admin/ iyo
// teacher/ waa isku heer-qoto (one level deep), sidaas darteed "../" waa isku mid.
$basePrefix = '..';

/* ==========================================================
   AJAX DISPATCH
   ========================================================== */
if (isset($_GET['action']) || isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_GET['action'] ?? $_POST['action'];

    // Amni: ficillada beddelaya xogta waa inay noqdaan POST + CSRF token.
    $sccWriteActions = ['start_subac_session', 'add_subac_student', 'update_subac_joined_position',
                        'adjust_subac_mistake', 'update_subac_remarks', 'finish_subac_session'];
    if (in_array($action, $sccWriteActions, true)) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            exit();
        }
        if (!csrf_check()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'انتهت صلاحية الجلسة، أعد تحميل الصفحة ثم حاول مجدداً.']);
            exit();
        }
    }

    try {
        switch ($action) {

            case 'get_active_subac_session': {
                $stmt = $conn->prepare("SELECT * FROM subac_sessions WHERE class_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1");
                $stmt->execute([$class_id]);
                echo json_encode($stmt->fetch(PDO::FETCH_ASSOC) ?: null);
                break;
            }

            // Dhammaan ardayda FASALKA — loo isticmaalo liiska doorashada "Step 2".
            case 'get_subac_class_students': {
                $stmt = $conn->prepare("
                    SELECT id, full_name, student_code
                    FROM students
                    WHERE class_id = ? AND status = 'active'
                    ORDER BY full_name ASC
                ");
                $stmt->execute([$class_id]);
                echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
                break;
            }

            // "Create Subac" — kaliya BILOWGA ayaa la geliyaa halkan.
            // DHAMMAADKA waxaa la geliyaa marka "إنهاء الجلسة".
            case 'start_subac_session': {
                $existing = $conn->prepare("SELECT id FROM subac_sessions WHERE class_id = ? AND status = 'active' LIMIT 1");
                $existing->execute([$class_id]);
                $ex = $existing->fetchColumn();
                if ($ex) { echo json_encode(['success' => true, 'session_id' => (int) $ex]); break; }

                $studentIds = json_decode($_POST['student_ids'] ?? '[]', true) ?: [];
                $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
                if (empty($studentIds)) { echo json_encode(['error' => 'فضلاً اختر طالباً واحداً على الأقل.']); break; }

                // SERVER-SIDE VALIDATION: Only Start fields are mandatory
                $startSurah = trim($_POST['start_surah'] ?? '');
                $startAyah  = trim($_POST['start_ayah'] ?? '');

                if ($startSurah === '' || $startAyah === '') {
                    echo json_encode(['error' => 'حقول بداية السبع مطلوبة (السورة والآية).']);
                    break;
                }
                if (intval($startAyah) < 1) {
                    echo json_encode(['error' => 'رقم آية البداية يجب أن يكون موجباً.']);
                    break;
                }

                $ph = implode(',', array_fill(0, count($studentIds), '?'));
                $chk = $conn->prepare("SELECT COUNT(*) FROM students WHERE id IN ($ph) AND class_id = ? AND status = 'active'");
                $chk->execute(array_merge($studentIds, [$class_id]));
                if ((int) $chk->fetchColumn() !== count($studentIds)) {
                    echo json_encode(['error' => 'بعض الطلاب المحددين لا ينتمون لهذا الفصل.']); break;
                }

                $conn->beginTransaction();
                $stmt = $conn->prepare("
                    INSERT INTO subac_sessions (class_id, start_surah, start_ayah, end_surah, end_ayah, session_date, created_by, status)
                    VALUES (?,?,?,NULL,NULL, CURDATE(), ?, 'active')
                ");
                $stmt->execute([
                    $class_id,
                    $startSurah,
                    intval($startAyah),
                    $userId
                ]);
                $sessionId = (int) $conn->lastInsertId();

                $insertRoster = $conn->prepare("INSERT IGNORE INTO subac_session_students (session_id, student_id, mistakes, remarks) VALUES (?, ?, 0, '')");
                foreach ($studentIds as $sid) {
                    $insertRoster->execute([$sessionId, $sid]);
                }
                $conn->commit();
                echo json_encode(['success' => true, 'session_id' => $sessionId]);
                break;
            }

            // Ardayda FASALKA ee aan weli lagu darin session-kan — "+ إضافة طالب متأخر".
            case 'get_subac_pending_students': {
                $sessionId = intval($_GET['session_id']);
                $stmt = $conn->prepare("
                    SELECT s.id, s.full_name, s.student_code
                    FROM students s
                    WHERE s.class_id = ? AND s.status = 'active'
                      AND s.id NOT IN (SELECT student_id FROM subac_session_students WHERE session_id = ?)
                    ORDER BY s.full_name ASC
                ");
                $stmt->execute([$class_id, $sessionId]);
                echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
                break;
            }

            // Ku dar arday goor-dambe yimid — halka uu ka soo galay ikhtiyaari.
            case 'add_subac_student': {
                $sessionId = intval($_POST['session_id']);
                $studentId = intval($_POST['student_id']);
                $joinedSurah = trim($_POST['joined_surah'] ?? '') ?: null;
                $joinedAyah  = $_POST['joined_ayah'] !== '' ? intval($_POST['joined_ayah']) : null;

                $chk = $conn->prepare("SELECT COUNT(*) FROM students WHERE id = ? AND class_id = ? AND status = 'active'");
                $chk->execute([$studentId, $class_id]);
                if (!$chk->fetchColumn()) { echo json_encode(['error' => 'الطالب لا ينتمي لهذا الفصل.']); break; }

                $conn->prepare("
                    INSERT IGNORE INTO subac_session_students (session_id, student_id, joined_surah, joined_ayah, mistakes, remarks)
                    VALUES (?,?,?,?,0,'')
                ")->execute([$sessionId, $studentId, $joinedSurah, $joinedAyah]);

                echo json_encode(['success' => true]);
                break;
            }

            case 'update_subac_joined_position': {
                $conn->prepare("UPDATE subac_session_students SET joined_surah = ?, joined_ayah = ? WHERE session_id = ? AND student_id = ?")
                    ->execute([
                        trim($_POST['joined_surah'] ?? '') ?: null,
                        $_POST['joined_ayah'] !== '' ? intval($_POST['joined_ayah']) : null,
                        intval($_POST['session_id']), intval($_POST['student_id'])
                    ]);
                echo json_encode(['success' => true]);
                break;
            }

            case 'get_subac_roster': {
                $stmt = $conn->prepare("
                    SELECT sss.id, sss.student_id, sss.mistakes, sss.remarks, sss.joined_surah, sss.joined_ayah, s.full_name, s.student_code
                    FROM subac_session_students sss
                    INNER JOIN students s ON s.id = sss.student_id
                    WHERE sss.session_id = ? ORDER BY sss.id ASC
                ");
                $stmt->execute([intval($_GET['session_id'])]);
                echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
                break;
            }

            case 'adjust_subac_mistake': {
                $sessionId = intval($_POST['session_id']); $studentId = intval($_POST['student_id']); $delta = intval($_POST['delta']);
                if ($delta > 0) {
                    $conn->prepare("UPDATE subac_session_students SET mistakes = mistakes + 1 WHERE session_id = ? AND student_id = ?")->execute([$sessionId, $studentId]);
                } else {
                    $conn->prepare("UPDATE subac_session_students SET mistakes = GREATEST(0, mistakes - 1) WHERE session_id = ? AND student_id = ?")->execute([$sessionId, $studentId]);
                }
                $stmt = $conn->prepare("SELECT mistakes FROM subac_session_students WHERE session_id = ? AND student_id = ?");
                $stmt->execute([$sessionId, $studentId]);
                echo json_encode(['success' => true, 'mistakes' => (int) $stmt->fetchColumn()]);
                break;
            }

            case 'update_subac_remarks': {
                $conn->prepare("UPDATE subac_session_students SET remarks = ? WHERE session_id = ? AND student_id = ?")
                    ->execute([trim($_POST['remarks'] ?? ''), intval($_POST['session_id']), intval($_POST['student_id'])]);
                echo json_encode(['success' => true]);
                break;
            }

            // Finish — DHAMMAADKA waa WAAJIB halkan. End surah/ayah la geliyaa.
            case 'finish_subac_session': {
                $sessionId = intval($_POST['session_id']);
                $stmt = $conn->prepare("SELECT * FROM subac_sessions WHERE id = ? AND class_id = ?");
                $stmt->execute([$sessionId, $class_id]);
                $session = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$session) { echo json_encode(['error' => 'الجلسة غير موجودة.']); break; }

                // SERVER-SIDE VALIDATION: End fields are MANDATORY at finish time
                $endSurah = trim($_POST['end_surah'] ?? '');
                $endAyah  = trim($_POST['end_ayah'] ?? '');

                if ($endSurah === '' || $endAyah === '') {
                    echo json_encode(['error' => 'حقول نهاية السبع مطلوبة (السورة والآية).']);
                    break;
                }
                if (intval($endAyah) < 1) {
                    echo json_encode(['error' => 'رقم آية النهاية يجب أن يكون موجباً.']);
                    break;
                }

                $nextSurah = trim($_POST['next_start_surah'] ?? '') ?: null;
                $nextAyah  = $_POST['next_start_ayah'] !== '' ? intval($_POST['next_start_ayah']) : null;

                $conn->prepare("
                    UPDATE subac_sessions SET end_surah=?, end_ayah=?, next_start_surah=?, next_start_ayah=?, notes=?, status='completed'
                    WHERE id = ?
                ")->execute([$endSurah, intval($endAyah), $nextSurah, $nextAyah, trim($_POST['notes'] ?? ''), $sessionId]);

                echo json_encode(['success' => true]);
                break;
            }

            case 'get_subac_history': {
                $stmt = $conn->prepare("
                    SELECT s.*, u.full_name AS created_by_name,
                        (SELECT COUNT(*) FROM subac_session_students WHERE session_id = s.id) AS students_count,
                        (SELECT AVG(mistakes) FROM subac_session_students WHERE session_id = s.id) AS avg_mistakes
                    FROM subac_sessions s
                    LEFT JOIN users u ON u.id = s.created_by
                    WHERE s.class_id = ? AND s.status = 'completed'
                    ORDER BY s.id DESC LIMIT 50
                ");
                $stmt->execute([$class_id]);
                echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
                break;
            }

            case 'get_subac_session_detail': {
                $sessionId = intval($_GET['session_id']);
                $stmt = $conn->prepare("SELECT s.*, u.full_name AS created_by_name FROM subac_sessions s LEFT JOIN users u ON u.id = s.created_by WHERE s.id = ? AND s.class_id = ?");
                $stmt->execute([$sessionId, $class_id]);
                $session = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$session) { echo json_encode(['error' => 'الجلسة غير موجودة.']); break; }

                $stmt2 = $conn->prepare("
                    SELECT sss.student_id, sss.mistakes, sss.remarks, sss.joined_surah, sss.joined_ayah, st.full_name, st.student_code
                    FROM subac_session_students sss
                    INNER JOIN students st ON st.id = sss.student_id
                    WHERE sss.session_id = ?
                    ORDER BY sss.mistakes DESC, st.full_name ASC
                ");
                $stmt2->execute([$sessionId]);

                echo json_encode(['session' => $session, 'students' => $stmt2->fetchAll(PDO::FETCH_ASSOC)]);
                break;
            }

            case 'get_subac_session_absentees': {
                $sessionId = intval($_GET['session_id']);
                $stmt = $conn->prepare("
                    SELECT s.id, s.full_name, s.student_code
                    FROM students s
                    WHERE s.class_id = ? AND s.status = 'active'
                      AND s.id NOT IN (SELECT student_id FROM subac_session_students WHERE session_id = ?)
                    ORDER BY s.full_name ASC
                ");
                $stmt->execute([$class_id, $sessionId]);
                echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
                break;
            }

            case 'get_student_subac_history': {
                $studentId = intval($_GET['student_id']);
                $stmt = $conn->prepare("
                    SELECT s.session_date, s.start_surah, s.start_ayah, s.end_surah, s.end_ayah,
                           sss.mistakes, sss.remarks, sss.joined_surah, sss.joined_ayah
                    FROM subac_session_students sss
                    INNER JOIN subac_sessions s ON s.id = sss.session_id
                    WHERE sss.student_id = ? AND s.class_id = ? AND s.status = 'completed'
                    ORDER BY s.id DESC LIMIT 50
                ");
                $stmt->execute([$studentId, $class_id]);
                echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
                break;
            }

            default:
                echo json_encode(['error' => 'Unknown action']);
        }
    } catch (Exception $e) {
        echo json_encode(['error' => 'خطأ: ' . $e->getMessage()]);
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SUBAC CONTROL CENTER: <?= htmlspecialchars($classInfo['class_name']) ?></title>
<link rel="stylesheet" href="<?= $basePrefix ?>/assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
.wf-header{ display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; background:linear-gradient(135deg,#0f4c81,#123a63); border-radius:16px; padding:20px 24px; margin:20px; color:#fff; }
.wf-header h2{ font-size:19px; margin-bottom:6px; }
.wf-header .meta{ font-size:13px; color:#cbd5e1; display:flex; gap:14px; flex-wrap:wrap; }
.wf-back{ background:rgba(255,255,255,.15); border:none; color:#fff; text-decoration:none; padding:9px 16px; border-radius:10px; font-size:13px; }
.wf-card{ background:#fff; border-radius:15px; padding:22px; margin:20px; box-shadow:0 2px 10px rgba(0,0,0,.08); }
.wf-card h3{ color:#0f4c81; font-size:16px; border-bottom:2px solid #f3f4f6; padding-bottom:12px; margin-bottom:16px; display:flex; align-items:center; gap:10px; }
.wf-row{ display:flex; align-items:center; justify-content:space-between; gap:10px; padding:12px; border-bottom:1px solid #f3f4f6; flex-wrap:wrap; }
.wf-controls{ display:flex; align-items:center; gap:10px; }
.wf-btn{ width:36px; height:36px; border-radius:10px; border:none; font-size:17px; font-weight:700; cursor:pointer; }
.wf-btn.minus{ background:#f8d7da; color:#dc3545; }
.wf-btn.plus{ background:#d4edda; color:#16a34a; }
.wf-count{ min-width:34px; text-align:center; font-size:18px; font-weight:800; color:#0f4c81; }
.wf-remark{ border:1px solid #ddd; border-radius:8px; padding:7px 10px; font-size:12px; width:150px; }
.wf-empty{ text-align:center; color:#999; padding:25px; }
.wf-table{ width:100%; border-collapse:collapse; font-size:13px; }
.wf-table th{ text-align:right; padding:10px; background:#f4f6f9; color:#555; }
.wf-table td{ padding:10px; border-bottom:1px solid #f3f4f6; }
.wf-btn-primary{ background:#0f4c81; color:#fff; border:none; padding:12px 25px; border-radius:10px; cursor:pointer; font-size:15px; display:inline-flex; align-items:center; gap:8px; }
.wf-btn-success{ background:#16a34a; color:#fff; border:none; padding:12px 25px; border-radius:10px; cursor:pointer; font-size:15px; display:inline-flex; align-items:center; gap:8px; }
.wf-form-grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:14px; margin-bottom:15px; }
.wf-form-grid label{ font-size:13px; font-weight:bold; color:#0f4c81; display:block; margin-bottom:6px; }
.wf-form-grid input, .wf-form-grid textarea{ width:100%; padding:10px 12px; border:1px solid #ddd; border-radius:10px; }
.wf-badge{ font-size:11px; font-weight:700; padding:4px 10px; border-radius:12px; background:#ede9fe; color:#6d28d9; }
.wf-modal-overlay{ display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:2000; align-items:center; justify-content:center; }
.wf-modal-overlay.show{ display:flex; }
.wf-modal{ background:#fff; border-radius:15px; padding:22px; width:100%; max-width:420px; margin:15px; }
.wf-modal h4{ color:#0f4c81; margin-bottom:15px; }

/* ============ INPUT ERROR STATE ============ */
.wf-form-grid input.input-error,
.wf-modal input.input-error {
    border-color: #dc2626 !important;
    background: #fef2f2 !important;
    box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.1);
    animation: shake 0.4s ease;
}
.wf-form-grid input.input-error:focus,
.wf-modal input.input-error:focus {
    border-color: #dc2626 !important;
    box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.2);
}
@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-4px); }
    75% { transform: translateX(4px); }
}
.required-star { color: #dc2626; font-weight: 700; }
.required-hint { color: #dc2626; font-size: 12px; font-weight: 500; }

/* ============ LIVE TABLE STYLES ============ */
.live-table{ width:100%; border-collapse:collapse; font-size:13.5px; }
.live-table thead th{
    background: linear-gradient(135deg,#0f4c81,#123a63);
    color:#fff;
    padding:12px 14px;
    text-align:right;
    font-weight:700;
    font-size:13px;
    white-space:nowrap;
    position:sticky;
    top:0;
    z-index:5;
}
.live-table thead th:first-child{ border-top-right-radius:10px; }
.live-table thead th:last-child{ border-top-left-radius:10px; }
.live-table tbody tr{
    border-bottom:1px solid #eef2f7;
    transition: background .15s ease;
}
.live-table tbody tr:hover{ background:#f8fafc; }
.live-table tbody tr.has-errors{ background:#fff5f5; }
.live-table tbody tr.has-errors:hover{ background:#ffe9e9; }
.live-table tbody td{
    padding:10px 12px;
    vertical-align:middle;
}
.live-table .col-num{ width:44px; text-align:center; color:#94a3b8; font-weight:700; }
.live-table .col-name{ min-width:180px; }
.live-table .student-info{
    display:flex; align-items:center; gap:10px;
}
.live-table .student-avatar{
    width:36px; height:36px; border-radius:50%;
    background: linear-gradient(135deg,#0f4c81,#1e5a96);
    color:#fff; font-weight:800; font-size:14px;
    display:flex; align-items:center; justify-content:center;
    flex-shrink:0;
}
.live-table .student-name{
    font-weight:700; color:#0f172a; font-size:14px;
    display:flex; flex-direction:column; line-height:1.25;
}
.live-table .student-code{
    font-size:11px; color:#94a3b8; font-weight:500;
}
.live-table .col-errors{ width:170px; text-align:center; }
.counter-wrap{
    display:inline-flex; align-items:center;
    background:#fff; border:2px solid #e5e7eb; border-radius:10px;
    overflow:hidden; transition: border-color .2s;
}
.counter-wrap:focus-within{ border-color:#0f4c81; }
.counter-wrap.has-errors{ border-color:#dc2626; background:#fef2f2; }
.counter-btn{
    width:36px; height:36px; border:none; cursor:pointer;
    font-size:15px; font-weight:800; transition: all .15s;
    display:flex; align-items:center; justify-content:center;
}
.counter-btn.minus{ background:#fef2f2; color:#dc2626; }
.counter-btn.minus:hover{ background:#dc2626; color:#fff; }
.counter-btn.plus{ background:#f0fdf4; color:#16a34a; }
.counter-btn.plus:hover{ background:#16a34a; color:#fff; }
.counter-btn:active{ transform:scale(.94); }
.counter-btn:disabled{ opacity:.4; cursor:not-allowed; }
.counter-value{
    min-width:44px; height:36px; border:none;
    border-left:1px solid #e5e7eb; border-right:1px solid #e5e7eb;
    text-align:center; font-weight:800; font-size:16px;
    color:#0f4c81; background:#fff;
    font-family:'Cairo',sans-serif;
    -moz-appearance:textfield;
}
.counter-value::-webkit-outer-spin-button,
.counter-value::-webkit-inner-spin-button{ -webkit-appearance:none; margin:0; }
.counter-value:focus{ outline:none; }
.counter-wrap.has-errors .counter-value{ color:#dc2626; }
.live-table .col-notes{ min-width:220px; }
.remarks-input{
    width:100%; border:1.5px solid #e5e7eb; border-radius:8px;
    padding:8px 10px; font-size:12.5px;
    font-family:'Cairo',sans-serif; resize:vertical;
    min-height:38px; max-height:100px; line-height:1.5;
    transition: border-color .2s, box-shadow .2s;
}
.remarks-input:focus{
    outline:none; border-color:#0f4c81;
    box-shadow:0 0 0 3px rgba(15,76,129,.1);
    background:#f8fafc;
}
.remarks-input::placeholder{ color:#cbd5e1; font-size:12px; }
.save-indicator{
    display:inline-flex; align-items:center; justify-content:center;
    width:18px; height:18px; font-size:12px; margin-right:6px;
    transition: opacity .3s;
}
.save-indicator.saving{ color:#94a3b8; }
.save-indicator.saved{ color:#16a34a; }
.save-indicator.error{ color:#dc2626; }

.live-header-bar{
    display:flex; justify-content:space-between; align-items:center;
    flex-wrap:wrap; gap:12px; margin-bottom:16px;
    padding-bottom:12px; border-bottom:2px solid #f3f4f6;
}
.live-header-bar .info{
    font-size:13px; color:#64748b;
}
.live-header-bar .info strong{ color:#0f4c81; font-size:15px; }
.live-actions{
    display:flex; gap:8px; flex-wrap:wrap;
}

/* ============ FINISH FOOTER (Bottom of table) ============ */
.live-finish-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 20px;
    padding: 18px 20px;
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    border: 2px solid #16a34a;
    border-radius: 12px;
}

.live-finish-footer .finish-summary {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
    font-weight: 600;
    color: #15803d;
}

.live-finish-footer .finish-summary i {
    font-size: 20px;
    color: #16a34a;
}

.live-finish-footer .finish-btn {
    padding: 14px 32px !important;
    font-size: 15px !important;
    font-weight: 700 !important;
    box-shadow: 0 4px 12px rgba(22, 163, 74, 0.3);
    transition: all 0.2s ease;
}

.live-finish-footer .finish-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 18px rgba(22, 163, 74, 0.4);
    background: #15803d !important;
}

.live-finish-footer .finish-btn:active {
    transform: translateY(0);
}

@media (max-width: 768px){
    .live-table thead{ display:none; }
    .live-table tbody tr{
        display:block; margin-bottom:14px;
        border:1px solid #e5e7eb; border-radius:12px;
        padding:12px; background:#fff;
    }
    .live-table tbody td{
        display:flex; justify-content:space-between;
        align-items:center; padding:6px 0;
        border-bottom:1px dashed #f3f4f6;
    }
    .live-table tbody td:last-child{ border-bottom:none; }
    .live-table tbody td::before{
        content: attr(data-label);
        font-weight:700; color:#64748b; font-size:12px;
        margin-left:8px;
    }
    .live-table .col-num{ display:none; }
    .live-table .col-name{ min-width:auto; }
    .live-table .col-errors,
    .live-table .col-notes{ width:auto; }
    .live-table .col-notes{ flex-direction:column; align-items:stretch !important; }
    .live-table .col-notes::before{ margin-bottom:6px; }

    .live-finish-footer {
        flex-direction: column;
        text-align: center;
    }
    .live-finish-footer .finish-btn {
        width: 100%;
        justify-content: center;
    }
}
</style>
</head>
<body>

<?php include __DIR__ . '/' . ($SCC_ROLE === 'teacher' ? 'sidebar_teacher.php' : 'sidebar.php'); ?>

<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>SUBAC CONTROL CENTER</h2>
        <div class="header-right">
            <div class="profile-wrapper">
                <div class="profile"><i class="fas fa-user"></i><span><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span></div>
            </div>
        </div>
    </header>

    <div class="wf-header">
        <div>
            <h2><i class="fas fa-microphone"></i> SUBAC CONTROL CENTER</h2>
            <div class="meta">
                <span class="wf-badge"><i class="fas fa-school"></i> <?= htmlspecialchars($classInfo['class_name']) ?> (<?= htmlspecialchars($classInfo['class_code']) ?>)</span>
            </div>
        </div>
        <?php if ($SCC_ROLE === 'admin'): ?>
            <a href="view_class.php?id=<?= $class_id ?>" class="wf-back"><i class="fas fa-arrow-right"></i> العودة لملف الفصل</a>
        <?php else: ?>
            <a href="my_class.php" class="wf-back"><i class="fas fa-arrow-right"></i> العودة لفصلي</a>
        <?php endif; ?>
    </div>

    <div id="workflowContainer">
        <div class="wf-card"><div class="wf-empty"><i class="fas fa-spinner fa-spin"></i> جاري التحميل...</div></div>
    </div>

    <div class="wf-card">
        <h3><i class="fas fa-clock-rotate-left"></i> سجل الجلسات السابقة</h3>
        <div id="historyContainer"><div class="wf-empty">جاري التحميل...</div></div>
    </div>
</div>

<!-- FINISH SUBAC MODAL -->
<div class="wf-modal-overlay" id="finishModal">
    <div class="wf-modal">
        <h4><i class="fas fa-flag-checkered"></i> إنهاء الجلسة</h4>
        <p style="font-size:12.5px;color:#94a3b8;margin:0 0 12px;">
            <i class="fas fa-info-circle"></i>
            حدد نهاية السبع التي وصل إليها الطلاب.
        </p>
        <div class="wf-form-grid">
            <div>
                <label>نهاية - السورة <span class="required-star">*</span></label>
                <input type="text" id="finEndSurah" required placeholder="مثال: البقرة">
            </div>
            <div>
                <label>نهاية - الآية <span class="required-star">*</span></label>
                <input type="number" id="finEndAyah" required min="1" placeholder="مثال: 20">
            </div>
        </div>
        <label style="font-size:13px; font-weight:bold; color:#0f4c81; display:block; margin-top:12px;">بداية الجلسة القادمة (اختياري)</label>
        <p style="font-size:11.5px;color:#94a3b8;margin:2px 0 8px;">اتركها فارغة إن لم تحدد بعد — النظام لا يحسبها تلقائياً.</p>
        <div class="wf-form-grid">
            <div><label>السورة</label><input type="text" id="finNextSurah"></div>
            <div><label>الآية</label><input type="number" id="finNextAyah"></div>
        </div>
        <label style="font-size:13px; font-weight:bold; color:#0f4c81;">ملاحظات</label>
        <textarea id="finNotes" rows="2" style="width:100%; padding:10px; border:1px solid #ddd; border-radius:10px; margin:8px 0;"></textarea>
        <div style="display:flex; gap:10px; margin-top:10px;">
            <button class="wf-btn-success" onclick="wfConfirmFinishSubac(event)"><i class="fas fa-check"></i> إنهاء</button>
            <button class="wf-btn-primary" style="background:#6c757d;" onclick="document.getElementById('finishModal').classList.remove('show')">إلغاء</button>
        </div>
    </div>
</div>

<!-- ADD LATE STUDENT MODAL -->
<div class="wf-modal-overlay" id="addSubacModal">
    <div class="wf-modal" style="max-width:420px;max-height:80vh;overflow-y:auto;">
        <h4><i class="fas fa-user-plus"></i> إضافة طالب متأخر للجلسة</h4>
        <p style="color:#64748b;font-size:12.5px;margin-bottom:10px;">اختر الطالب الذي وصل الآن:</p>
        <div id="addSubacPendingList" style="border:1px solid #e5e7eb;border-radius:10px;padding:6px;max-height:180px;overflow-y:auto;margin-bottom:14px;"></div>
        <p style="color:#64748b;font-size:12.5px;margin-bottom:6px;">دخل من (اختياري):</p>
        <div class="wf-form-grid">
            <div><label>السورة</label><input type="text" id="addSubacSurah"></div>
            <div><label>الآية</label><input type="number" id="addSubacAyah"></div>
        </div>
        <div style="display:flex; gap:10px; margin-top:15px;">
            <button class="wf-btn-success" onclick="confirmAddSubacStudent()"><i class="fas fa-check"></i> تأكيد الدخول</button>
            <button class="wf-btn-primary" style="background:#6c757d;" onclick="document.getElementById('addSubacModal').classList.remove('show')">إلغاء</button>
        </div>
    </div>
</div>

<!-- SESSION / STUDENT DETAIL MODAL -->
<div class="wf-modal-overlay" id="detailModal">
    <div class="wf-modal" style="max-width:600px; max-height:80vh; overflow-y:auto;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:15px;">
            <h4 id="detailModalTitle" style="margin:0;"><i class="fas fa-circle-info"></i> التفاصيل</h4>
            <button style="background:none; border:none; font-size:22px; cursor:pointer; color:#999;" onclick="document.getElementById('detailModal').classList.remove('show')">&times;</button>
        </div>
        <div id="detailModalBody"><div class="wf-empty"><i class="fas fa-spinner fa-spin"></i></div></div>
    </div>
</div>

<script src="<?= $basePrefix ?>/assets/js/dashboard.js"></script>
<script>
const CLASS_ID = <?= $class_id ?>;
const SCC_CSRF = <?= json_encode(csrf_token()) ?>;
const SCC_URL = window.location.pathname.split('/').pop(); // 'subac_control_center.php' regardless of admin/teacher
let currentSubacSessionId = null;

document.addEventListener('DOMContentLoaded', function () {
    loadSubacWorkflow();
    loadHistory();

    // Auto-clear error state when user types
    document.addEventListener('input', function(e) {
        if (e.target.matches('.wf-form-grid input, .wf-modal input')) {
            if (e.target.value.trim()) {
                e.target.classList.remove('input-error');
            }
        }
    });
});

function showWorkflowError(msg) {
    document.getElementById('workflowContainer').innerHTML = `<div class="wf-card"><div class="wf-empty" style="color:#dc3545;">${msg}</div></div>`;
}

/* ================= SUBAC CONTROL CENTER ================= */
let currentSubacSession = null;
let subacRoster = [];
let subacCurrentIndex = 0;

function loadSubacWorkflow() {
    fetch(`${SCC_URL}?action=get_active_subac_session&class_id=${CLASS_ID}`)
        .then(r => r.json())
        .then(active => {
            if (active && active.id) { currentSubacSessionId = active.id; loadSubacRoster(active); }
            else renderSubacStart();
        })
        .catch(err => showWorkflowError('تعذر تحميل الجلسة الحالية. ' + err));
}

/* -------- Step 1 + 2: Start Range + All Students -------- */
function renderSubacStart() {
    fetch(`${SCC_URL}?action=get_subac_class_students&class_id=${CLASS_ID}`)
        .then(r => r.json())
        .then(students => {
            document.getElementById('workflowContainer').innerHTML = `
                <div class="wf-card">
                    <h3><i class="fas fa-microphone" style="color:#6d28d9;"></i> جلسة جديدة</h3>

                    <h4 style="margin:6px 0 8px;font-size:14px;color:#334155;">
                        <i class="fas fa-book-quran"></i> بداية السبع اليوم
                        <span class="required-hint">(جميع الحقول مطلوبة)</span>
                    </h4>
                    <p style="font-size:12px;color:#94a3b8;margin:0 0 12px;">
                        <i class="fas fa-info-circle"></i>
                        سيتم تسجيل "نهاية السبع" عند إنهاء الجلسة.
                    </p>
                    <div class="wf-form-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));">
                        <div>
                            <label>بداية - السورة <span class="required-star">*</span></label>
                            <input type="text" id="stStartSurah" required placeholder="مثال: البقرة">
                        </div>
                        <div>
                            <label>بداية - الآية <span class="required-star">*</span></label>
                            <input type="number" id="stStartAyah" required min="1" placeholder="مثال: 1">
                        </div>
                    </div>

                    <h4 style="margin:20px 0 8px;font-size:14px;color:#334155;display:flex;justify-content:space-between;align-items:center;">
                        <span><i class="fas fa-users"></i> طلاب الفصل (${students.length}) — اختر من سيدخل السبق اليوم</span>
                        <span>
                            <button type="button" class="wf-btn-primary" style="padding:5px 12px;font-size:11.5px;" onclick="subacToggleAll(true)">تحديد الكل</button>
                            <button type="button" class="wf-btn-primary" style="padding:5px 12px;font-size:11.5px;background:#6c757d;" onclick="subacToggleAll(false)">إلغاء التحديد</button>
                        </span>
                    </h4>
                    <div id="subacStudentPicker" style="max-height:320px;overflow-y:auto;border:1px solid #e5e7eb;border-radius:10px;padding:6px;">
                        ${students.map(s => `
                            <label class="wf-row" style="cursor:pointer;">
                                <span><input type="checkbox" class="subac-pick" value="${s.id}" style="margin-left:8px;"> ${escapeHtml(s.full_name)}</span>
                                <small style="color:#94a3b8;">${escapeHtml(s.student_code || '')}</small>
                            </label>`).join('') || '<div class="wf-empty">لا يوجد طلاب في هذا الفصل.</div>'}
                    </div>

                    <button class="wf-btn-primary" style="margin-top:16px;" onclick="createSubacSession(event)">
                        <i class="fas fa-play"></i> إنشاء جلسة السبق (Create Subac)
                    </button>
                </div>`;
        })
        .catch(err => showWorkflowError('تعذر تحميل طلاب الفصل. ' + err));
}

function subacToggleAll(checked) {
    document.querySelectorAll('.subac-pick').forEach(cb => cb.checked = checked);
}

/* -------- Helper: mark input as error -------- */
function markError(id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('input-error');
}

/* -------- Helper: clear all errors -------- */
function clearErrors() {
    ['stStartSurah', 'stStartAyah'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.classList.remove('input-error');
    });
}

/* -------- Step 3: Create Subac (Start fields only) -------- */
function createSubacSession(evt) {
    // ============ STEP 1: Validate Start Fields Only ============
    clearErrors();

    const startSurah = (document.getElementById('stStartSurah')?.value || '').trim();
    const startAyah  = (document.getElementById('stStartAyah')?.value || '').trim();

    // Check each field
    const missingFields = [];
    if (!startSurah) { missingFields.push('بداية - السورة'); markError('stStartSurah'); }
    if (!startAyah)  { missingFields.push('بداية - الآية');  markError('stStartAyah'); }

    if (missingFields.length > 0) {
        alert('فضلاً أكمل الحقول المطلوبة:\n\n• ' + missingFields.join('\n• '));
        const firstEmpty = ['stStartSurah','stStartAyah']
            .find(id => !(document.getElementById(id)?.value || '').trim());
        if (firstEmpty) document.getElementById(firstEmpty).focus();
        return;
    }

    // Validate ayah number is positive
    if (parseInt(startAyah) < 1) {
        alert('بداية - الآية يجب أن تكون رقماً موجباً');
        markError('stStartAyah');
        document.getElementById('stStartAyah').focus();
        return;
    }

    // ============ STEP 2: Validate Students Selection ============
    const ids = Array.from(document.querySelectorAll('.subac-pick:checked')).map(cb => parseInt(cb.value));
    if (!ids.length) {
        alert('فضلاً اختر طالباً واحداً على الأقل.');
        return;
    }

    // ============ STEP 3: Submit ============
    const fd = new FormData();
    fd.append('csrf_token', SCC_CSRF);
    fd.append('start_surah', startSurah);
    fd.append('start_ayah', startAyah);
    // end_surah iyo end_ayah waa la dirayaa madhan — waxaa la gelin doonaa marka "إنهاء"
    fd.append('end_surah', '');
    fd.append('end_ayah', '');
    fd.append('student_ids', JSON.stringify(ids));

    // Disable button to prevent double-click
    const btn = (evt && evt.target) ? evt.target : document.querySelector('button[onclick*="createSubacSession"]');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإنشاء...';
    }

    fetch(`${SCC_URL}?action=start_subac_session&class_id=${CLASS_ID}`, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.error) {
                alert(d.error);
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-play"></i> إنشاء جلسة السبق (Create Subac)';
                }
                return;
            }
            if (d.success) {
                loadSubacWorkflow();
            } else {
                alert('حدث خطأ غير متوقع');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-play"></i> إنشاء جلسة السبق (Create Subac)';
                }
            }
        })
        .catch(err => {
            alert('تعذر إنشاء الجلسة: ' + err.message);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-play"></i> إنشاء جلسة السبق (Create Subac)';
            }
        });
}

/* -------- Step 4: Live Reading (ALL students in a table) -------- */
function loadSubacRoster(session) {
    currentSubacSession = session;
    fetch(`${SCC_URL}?action=get_subac_roster&class_id=${CLASS_ID}&session_id=${session.id}`)
        .then(r => r.json())
        .then(roster => {
            subacRoster = roster;
            subacCurrentIndex = 0;
            renderSubacLiveReading();
        })
        .catch(err => showWorkflowError('تعذر تحميل قائمة الطلاب. ' + err));
}

function renderSubacLiveReading() {
    const total = subacRoster.length;
    const box = document.getElementById('workflowContainer');
    const session = currentSubacSession || {};

    if (!total) {
        box.innerHTML = `
            <div class="wf-card">
                <h3><i class="fas fa-microphone" style="color:#6d28d9;"></i> القراءة المباشرة</h3>
                <div class="wf-empty">لم يتم إضافة أي طالب بعد. <button class="wf-btn-primary" style="padding:6px 14px;font-size:12.5px;" onclick="openAddSubacStudent()"><i class="fas fa-plus"></i> إضافة طالب</button></div>
                <button class="wf-btn-success" style="margin-top:15px;" onclick="openFinishModal()"><i class="fas fa-flag-checkered"></i> إنهاء الجلسة</button>
            </div>`;
        return;
    }

    // Build the table rows
    const rowsHtml = subacRoster.map((s, i) => {
        const initial = (s.full_name || '?').trim().charAt(0);
        const hasErrors = (s.mistakes > 0);
        return `
            <tr class="student-row ${hasErrors ? 'has-errors' : ''}" data-student-id="${s.student_id}">
                <td class="col-num" data-label="#">${i + 1}</td>
                <td class="col-name" data-label="الطالب">
                    <div class="student-info">
                        <div class="student-avatar">${escapeHtml(initial)}</div>
                        <div class="student-name">
                            <span>${escapeHtml(s.full_name)}</span>
                            ${s.student_code ? `<span class="student-code">${escapeHtml(s.student_code)}</span>` : ''}
                        </div>
                    </div>
                </td>
                <td class="col-errors" data-label="عدد الأخطاء">
                    <div class="counter-wrap ${hasErrors ? 'has-errors' : ''}" data-student-id="${s.student_id}">
                        <button type="button" class="counter-btn minus" 
                                data-student-id="${s.student_id}" 
                                data-delta="-1"
                                ${s.mistakes <= 0 ? 'disabled' : ''}
                                aria-label="تقليل">
                            <i class="fas fa-minus"></i>
                        </button>
                        <input type="text" 
                               class="counter-value" 
                               data-student-id="${s.student_id}"
                               value="${s.mistakes}" 
                               readonly>
                        <button type="button" class="counter-btn plus" 
                                data-student-id="${s.student_id}" 
                                data-delta="1"
                                aria-label="زيادة">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                </td>
                <td class="col-notes" data-label="الملاحظات">
                    <textarea class="remarks-input" 
                              data-student-id="${s.student_id}"
                              placeholder="اكتب الملاحظات هنا..."
                              rows="1">${escapeHtml(s.remarks || '')}</textarea>
                </td>
            </tr>`;
    }).join('');

    box.innerHTML = `
        <div class="wf-card">
            <h3><i class="fas fa-microphone" style="color:#6d28d9;"></i> القراءة المباشرة — ${escapeHtml(session.start_surah || '')} ${session.start_ayah || ''} ← ${session.end_surah ? (escapeHtml(session.end_surah) + ' ' + (session.end_ayah || '')) : '(لم تُحدد النهاية بعد)'}</h3>

            <div class="live-header-bar">
                <div class="info">
                    <i class="fas fa-users"></i>
                    إجمالي الطلاب: <strong>${total}</strong>
                    &nbsp;|&nbsp;
                    <i class="fas fa-exclamation-triangle" style="color:#dc2626;"></i>
                    إجمالي الأخطاء: <strong id="totalErrors">${subacRoster.reduce((a, b) => a + (b.mistakes || 0), 0)}</strong>
                </div>
                <div class="live-actions">
                    <button type="button" class="wf-btn-primary" style="padding:8px 16px;font-size:13px;" onclick="openAddSubacStudent()">
                        <i class="fas fa-user-plus"></i> إضافة طالب متأخر
                    </button>
                </div>
            </div>

            <div style="overflow-x:auto;">
                <table class="live-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>اسم الطالب</th>
                            <th style="text-align:center;">عدد الأخطاء</th>
                            <th>الملاحظات</th>
                        </tr>
                    </thead>
                    <tbody id="liveRosterBody">
                        ${rowsHtml}
                    </tbody>
                </table>
            </div>

            <!-- ============ FINISH BUTTON (BOTTOM) ============ -->
            <div class="live-finish-footer">
                <div class="finish-summary">
                    <i class="fas fa-clipboard-check"></i>
                    <span>هل انتهيت من مراجعة جميع الطلاب؟</span>
                </div>
                <button type="button" class="wf-btn-success finish-btn" onclick="openFinishModal()">
                    <i class="fas fa-flag-checkered"></i> إنهاء الجلسة
                </button>
            </div>
        </div>`;

    bindLiveTableEvents();
}

/* -------- LIVE TABLE EVENT BINDINGS -------- */
function bindLiveTableEvents() {
    // +/- buttons
    document.querySelectorAll('#liveRosterBody .counter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const studentId = parseInt(this.dataset.studentId);
            const delta = parseInt(this.dataset.delta);
            adjustSubacMistake(studentId, delta);
        });
    });

    // Remarks textareas
    document.querySelectorAll('#liveRosterBody .remarks-input').forEach(txt => {
        // Auto-resize on load
        autoResizeTextarea(txt);
        
        txt.addEventListener('input', function() {
            autoResizeTextarea(this);
        });
        
        // Save on blur
        txt.addEventListener('blur', function() {
            const studentId = parseInt(this.dataset.studentId);
            updateSubacRemarks(studentId, this.value);
        });
        
        // Ctrl+Enter to blur (save)
        txt.addEventListener('keydown', function(e) {
            if (e.ctrlKey && e.key === 'Enter') {
                e.preventDefault();
                this.blur();
            }
        });
    });
}

function autoResizeTextarea(el) {
    el.style.height = 'auto';
    el.style.height = Math.min(el.scrollHeight, 100) + 'px';
}

/* -------- ADJUST MISTAKE (+/-) -------- */
function adjustSubacMistake(studentId, delta) {
    const wrap = document.querySelector(`.counter-wrap[data-student-id="${studentId}"]`);
    const valueEl = wrap ? wrap.querySelector('.counter-value') : null;
    const minusBtn = wrap ? wrap.querySelector('.counter-btn.minus') : null;
    const row = document.querySelector(`tr.student-row[data-student-id="${studentId}"]`);

    if (!wrap || !valueEl) return;

    // Optimistic UI update
    let current = parseInt(valueEl.value) || 0;
    let newVal = Math.max(0, current + delta);
    valueEl.value = newVal;

    // Visual state
    if (newVal > 0) {
        wrap.classList.add('has-errors');
        if (row) row.classList.add('has-errors');
    } else {
        wrap.classList.remove('has-errors');
        if (row) row.classList.remove('has-errors');
    }

    // Disable minus when 0
    if (minusBtn) {
        minusBtn.disabled = (newVal <= 0);
    }

    // Update total errors display
    updateTotalErrors();

    // Persist to server
    const fd = new FormData();
    fd.append('csrf_token', SCC_CSRF);
    fd.append('session_id', currentSubacSessionId);
    fd.append('student_id', studentId);
    fd.append('delta', delta);
    fetch(`${SCC_URL}?action=adjust_subac_mistake&class_id=${CLASS_ID}`, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                // Sync with server value (in case of race conditions)
                valueEl.value = d.mistakes;
                const r2 = subacRoster.find(x => x.student_id === studentId);
                if (r2) r2.mistakes = d.mistakes;
                if (minusBtn) minusBtn.disabled = (d.mistakes <= 0);
                updateTotalErrors();
            }
        })
        .catch(() => {
            // Revert on error
            valueEl.value = current;
            if (row) {
                if (current > 0) { wrap.classList.add('has-errors'); row.classList.add('has-errors'); }
                else { wrap.classList.remove('has-errors'); row.classList.remove('has-errors'); }
            }
            if (minusBtn) minusBtn.disabled = (current <= 0);
            updateTotalErrors();
        });
}

function updateTotalErrors() {
    const totalEl = document.getElementById('totalErrors');
    if (!totalEl) return;
    let sum = 0;
    document.querySelectorAll('#liveRosterBody .counter-value').forEach(v => {
        sum += parseInt(v.value) || 0;
    });
    totalEl.textContent = sum;
}

/* -------- UPDATE REMARKS -------- */
function updateSubacRemarks(studentId, remarks) {
    const txt = document.querySelector(`.remarks-input[data-student-id="${studentId}"]`);
    if (!txt) return;
    
    const row = txt.closest('.student-row');
    const nameCell = row ? row.querySelector('.student-name') : null;

    // Show save indicator
    showSaveIndicator(nameCell, 'saving');

    const fd = new FormData();
    fd.append('csrf_token', SCC_CSRF);
    fd.append('session_id', currentSubacSessionId);
    fd.append('student_id', studentId);
    fd.append('remarks', remarks);
    fetch(`${SCC_URL}?action=update_subac_remarks&class_id=${CLASS_ID}`, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.success) {
                showSaveIndicator(nameCell, 'saved');
                const r2 = subacRoster.find(x => x.student_id === studentId);
                if (r2) r2.remarks = remarks;
            } else {
                showSaveIndicator(nameCell, 'error');
            }
        })
        .catch(() => showSaveIndicator(nameCell, 'error'));
}

function showSaveIndicator(nameCell, status) {
    if (!nameCell) return;
    // Remove existing
    const existing = nameCell.querySelector('.save-indicator');
    if (existing) existing.remove();

    const ind = document.createElement('span');
    ind.className = 'save-indicator ' + status;
    if (status === 'saving') ind.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    else if (status === 'saved') ind.innerHTML = '<i class="fas fa-check-circle"></i>';
    else ind.innerHTML = '<i class="fas fa-exclamation-circle"></i>';
    nameCell.appendChild(ind);

    if (status === 'saved') {
        setTimeout(() => {
            ind.style.opacity = '0';
            setTimeout(() => ind.remove(), 300);
        }, 1800);
    }
}

/* -------- Late arrival: add a student mid-session -------- */
function openAddSubacStudent() {
    fetch(`${SCC_URL}?action=get_subac_pending_students&class_id=${CLASS_ID}&session_id=${currentSubacSessionId}`)
        .then(r => r.json())
        .then(pending => {
            const list = document.getElementById('addSubacPendingList');
            list.innerHTML = pending.map(s => `
                <label class="wf-row" style="cursor:pointer;">
                    <span><input type="radio" name="addSubacPick" value="${s.id}" style="margin-left:8px;"> ${escapeHtml(s.full_name)}</span>
                </label>`).join('') || '<div class="wf-empty">دخل جميع طلاب الفصل.</div>';
            document.getElementById('addSubacSurah').value = '';
            document.getElementById('addSubacAyah').value = '';
            document.getElementById('addSubacModal').classList.add('show');
        });
}

function confirmAddSubacStudent() {
    const picked = document.querySelector('input[name="addSubacPick"]:checked');
    if (!picked) { alert('فضلاً اختر طالباً.'); return; }

    const fd = new FormData();
    fd.append('csrf_token', SCC_CSRF);
    fd.append('session_id', currentSubacSessionId);
    fd.append('student_id', picked.value);
    fd.append('joined_surah', document.getElementById('addSubacSurah').value);
    fd.append('joined_ayah', document.getElementById('addSubacAyah').value);
    fetch(`${SCC_URL}?action=add_subac_student&class_id=${CLASS_ID}`, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(() => {
            document.getElementById('addSubacModal').classList.remove('show');
            loadSubacRoster(currentSubacSession);
        });
}

/* -------- Step 5: Finish (End fields mandatory) -------- */
function openFinishModal() {
    const session = currentSubacSession || {};
    document.getElementById('finEndSurah').value = session.end_surah || '';
    document.getElementById('finEndAyah').value = session.end_ayah || '';
    document.getElementById('finNextSurah').value = '';
    document.getElementById('finNextAyah').value = '';
    document.getElementById('finNotes').value = '';

    // Clear any previous error state
    ['finEndSurah', 'finEndAyah'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.classList.remove('input-error');
    });

    document.getElementById('finishModal').classList.add('show');
}

function wfConfirmFinishSubac(evt) {
    // ============ Validate End Fields (MANDATORY) ============
    ['finEndSurah', 'finEndAyah'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.classList.remove('input-error');
    });

    const endSurah = (document.getElementById('finEndSurah')?.value || '').trim();
    const endAyah  = (document.getElementById('finEndAyah')?.value || '').trim();

    const missing = [];
    if (!endSurah) { missing.push('نهاية - السورة'); markError('finEndSurah'); }
    if (!endAyah)  { missing.push('نهاية - الآية');  markError('finEndAyah'); }

    if (missing.length > 0) {
        alert('فضلاً أكمل الحقول المطلوبة:\n\n• ' + missing.join('\n• '));
        const firstEmpty = ['finEndSurah','finEndAyah']
            .find(id => !(document.getElementById(id)?.value || '').trim());
        if (firstEmpty) document.getElementById(firstEmpty).focus();
        return;
    }

    if (parseInt(endAyah) < 1) {
        alert('نهاية - الآية يجب أن تكون رقماً موجباً');
        markError('finEndAyah');
        document.getElementById('finEndAyah').focus();
        return;
    }

    // ============ Submit ============
    const btn = (evt && evt.target) ? evt.target : null;
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإنهاء...';
    }

    const fd = new FormData();
    fd.append('csrf_token', SCC_CSRF);
    fd.append('session_id', currentSubacSessionId);
    fd.append('end_surah', endSurah);
    fd.append('end_ayah', endAyah);
    fd.append('next_start_surah', document.getElementById('finNextSurah').value);
    fd.append('next_start_ayah', document.getElementById('finNextAyah').value);
    fd.append('notes', document.getElementById('finNotes').value);

    fetch(`${SCC_URL}?action=finish_subac_session&class_id=${CLASS_ID}`, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.error) {
                alert(d.error);
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-check"></i> إنهاء';
                }
                return;
            }
            document.getElementById('finishModal').classList.remove('show');
            currentSubacSessionId = null;
            loadSubacWorkflow();
            loadHistory();
        })
        .catch(err => {
            alert('تعذر إنهاء الجلسة: ' + err.message);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-check"></i> إنهاء';
            }
        });
}

/* ================= HISTORY ================= */
function loadHistory() {
    fetch(`${SCC_URL}?action=get_subac_history&class_id=${CLASS_ID}`)
        .then(r => r.json())
        .then(list => {
            document.getElementById('historyContainer').innerHTML = `
                <table class="wf-table">
                    <thead><tr><th>التاريخ</th><th>من</th><th>إلى</th><th>عدد الطلاب</th><th>متوسط الأخطاء</th><th>بواسطة</th><th></th></tr></thead>
                    <tbody>
                        ${list.map(h => `
                            <tr>
                                <td>${h.session_date}</td>
                                <td>${h.start_surah || ''} ${h.start_ayah || ''}</td>
                                <td>${h.end_surah || ''} ${h.end_ayah || ''}</td>
                                <td>${h.students_count}</td>
                                <td>${h.avg_mistakes ? parseFloat(h.avg_mistakes).toFixed(1) : '0'}</td>
                                <td>${h.created_by_name || '-'}</td>
                                <td><button class="wf-btn-primary" style="padding:6px 14px;font-size:12px;" onclick="viewSubacSessionDetail(${h.id})"><i class="fas fa-eye"></i></button></td>
                            </tr>`).join('') || '<tr><td colspan="7" class="wf-empty">لا يوجد سجل بعد.</td></tr>'}
                    </tbody>
                </table>`;
        })
        .catch(err => { document.getElementById('historyContainer').innerHTML = `<div class="wf-empty" style="color:#dc3545;">تعذر التحميل. ${err}</div>`; });
}

function viewSubacSessionDetail(sessionId) {
    document.getElementById('detailModalTitle').innerHTML = '<i class="fas fa-circle-info"></i> تفاصيل الجلسة';
    document.getElementById('detailModalBody').innerHTML = '<div class="wf-empty"><i class="fas fa-spinner fa-spin"></i></div>';
    document.getElementById('detailModal').classList.add('show');

    fetch(`${SCC_URL}?action=get_subac_session_detail&class_id=${CLASS_ID}&session_id=${sessionId}`)
        .then(r => r.json())
        .then(d => {
            if (d.error) { document.getElementById('detailModalBody').innerHTML = `<div class="wf-empty" style="color:#dc3545;">${d.error}</div>`; return; }
            const s = d.session;
            document.getElementById('detailModalBody').innerHTML = `
                <p style="color:#64748b; font-size:13px;">${s.session_date} — ${s.start_surah||''} ${s.start_ayah||''} ← ${s.end_surah||''} ${s.end_ayah||''}</p>
                <table class="wf-table">
                    <thead><tr><th>الطالب</th><th>دخل من</th><th>الأخطاء</th><th>ملاحظات</th><th></th></tr></thead>
                    <tbody>
                        ${d.students.map(st => `
                            <tr>
                                <td><strong>${escapeHtml(st.full_name)}</strong></td>
                                <td><small>${st.joined_surah ? (escapeHtml(st.joined_surah) + ' : ' + (st.joined_ayah || '')) : '—'}</small></td>
                                <td><span class="wf-count" style="font-size:15px;">${st.mistakes}</span></td>
                                <td><small>${escapeHtml(st.remarks || '—')}</small></td>
                               <td><button class="wf-btn-primary" style="padding:5px 10px; font-size:11px;" onclick="viewStudentSubacHistory(${st.student_id}, '${escapeHtml(st.full_name).replace(/'/g, "\\'")}')"><i class="fas fa-chart-line"></i> السجل الكامل</button></td>
                            </tr>`).join('') || '<tr><td colspan="5" class="wf-empty"> لا يوجد طلاب.</td></tr>'}
                    </tbody>
                </table>
                <div id="detailAbsentees" style="margin-top:14px;"></div>`;

            fetch(`${SCC_URL}?action=get_subac_session_absentees&class_id=${CLASS_ID}&session_id=${sessionId}`)
                .then(r => r.json())
                .then(abs => {
                    const box = document.getElementById('detailAbsentees');
                    if (!box || !Array.isArray(abs) || !abs.length) return;
                    box.innerHTML = `<p style="color:#94a3b8; font-size:12.5px; margin-bottom:6px;">
                        <i class="fas fa-user-slash"></i> لم يدخلوا في هذه الجلسة (${abs.length}):
                        ${abs.map(a => escapeHtml(a.full_name)).join('، ')}
                    </p>`;
                });
        })
        .catch(err => { document.getElementById('detailModalBody').innerHTML = `<div class="wf-empty" style="color:#dc3545;">تعذر التحميل. ${err}</div>`; });
}

function viewStudentSubacHistory(studentId, name) {
    document.getElementById('detailModalTitle').innerHTML = `<i class="fas fa-chart-line"></i> سجل: ${name}`;
    document.getElementById('detailModalBody').innerHTML = '<div class="wf-empty"><i class="fas fa-spinner fa-spin"></i></div>';

    fetch(`${SCC_URL}?action=get_student_subac_history&class_id=${CLASS_ID}&student_id=${studentId}`)
        .then(r => r.json())
        .then(list => {
            document.getElementById('detailModalBody').innerHTML = `
                <table class="wf-table">
                    <thead><tr><th>التاريخ</th><th>من</th><th>إلى</th><th>دخل من</th><th>الأخطاء</th><th>ملاحظات</th></tr></thead>
                    <tbody>
                        ${list.map(r => `<tr><td>${r.session_date}</td><td>${r.start_surah||''} ${r.start_ayah||''}</td><td>${r.end_surah||''} ${r.end_ayah||''}</td><td><small>${r.joined_surah ? (escapeHtml(r.joined_surah) + ' : ' + (r.joined_ayah||'')) : '—'}</small></td><td><span class="wf-count" style="font-size:15px;">${r.mistakes}</span></td><td><small>${escapeHtml(r.remarks||'—')}</small></td></tr>`).join('') || '<tr><td colspan="6" class="wf-empty">لا يوجد سجل.</td></tr>'}
                    </tbody>
                </table>`;
        });
}

/* ============ UTILITY: HTML escaping ============ */
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}
</script>
</body>
</html>