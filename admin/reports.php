<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
require_once '../db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

/* =====================================================================
   HELPERS
   ===================================================================== */
function h($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function rmoney($v) { return number_format((float)$v, 2); }

function rep_pagination($total, $page, $per_page) {
    $pages = (int)ceil($total / $per_page);
    if ($pages <= 1) return '';
    $prevDisabled = $page <= 1 ? 'disabled' : '';
    $nextDisabled = $page >= $pages ? 'disabled' : '';
    $html  = '<div class="rep-pagination">';
    $html .= '<button type="button" class="rep-page-btn" '.$prevDisabled.' data-page="'.($page - 1).'"><i class="fas fa-chevron-right"></i></button>';
    $html .= '<span class="rep-page-info">صفحة '.$page.' من '.$pages.' <span class="rep-page-total">('.$total.' سجل)</span></span>';
    $html .= '<button type="button" class="rep-page-btn" '.$nextDisabled.' data-page="'.($page + 1).'"><i class="fas fa-chevron-left"></i></button>';
    $html .= '</div>';
    return $html;
}

function rep_status_badge($status) {
    $map = [
        'active'         => ['green',  'نشط'],
        'inactive'       => ['red',    'غير نشط'],
        'pending'        => ['yellow', 'قيد الانتظار'],
        'present'        => ['green',  'حاضر'],
        'absent'         => ['red',    'غائب'],
        'late'           => ['yellow', 'متأخر'],
        'excused'        => ['blue',   'معذور'],
        'completed'      => ['green',  'مكتمل'],
        'approved'       => ['blue',   'موافق عليه'],
        'in_queue'       => ['yellow', 'في الطابور'],
        'examining'      => ['yellow', 'يمتحن الآن'],
        'rejected'       => ['red',    'مرفوض'],
        'passed'         => ['green',  'ناجح'],
        'failed'         => ['red',    'راسب'],
        'repeat'         => ['yellow', 'إعادة'],
        'called_parent'  => ['blue',   'تم الاتصال'],
        'reason_received'=> ['yellow', 'تم استلام السبب'],
        'resolved'       => ['green',  'تم الحل'],
        'refunded'       => ['red',    'مسترجع'],
    ];
    $info = $map[$status] ?? ['gray', h($status)];
    return '<span class="rep-badge rep-badge-'.$info[0].'">'.$info[1].'</span>';
}

function rep_no_data($msg = 'لا توجد بيانات مطابقة للفلاتر المحددة') {
    return '<div class="rep-empty"><i class="fas fa-inbox"></i><p>'.h($msg).'</p></div>';
}

/* =====================================================================
   READ FILTERS (shared across every report)
   ===================================================================== */
$date_from  = $_GET['date_from']  ?? date('Y-m-01');
$date_to    = $_GET['date_to']    ?? date('Y-m-d');
$class_id   = intval($_GET['class_id']   ?? 0);
$teacher_id = intval($_GET['teacher_id'] ?? 0);
$student_id = intval($_GET['student_id'] ?? 0);
$q          = trim($_GET['q'] ?? '');
$page       = max(1, intval($_GET['page'] ?? 1));
$per_page   = 15;
$offset     = ($page - 1) * $per_page;
$category   = $_GET['category']    ?? '';
$report_type= $_GET['report_type'] ?? '';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) $date_from = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to))   $date_to   = date('Y-m-d');

/* =====================================================================
   REPORT BUILDERS
   ===================================================================== */

/* ---------- STUDENTS ---------- */
function report_students_list($conn, $status_filter, $class_id, $q, $page, $per_page, $offset) {
    $where = ['1=1'];
    $params = [];
    if ($status_filter) { $where[] = 's.status = ?'; $params[] = $status_filter; }
    if ($class_id)      { $where[] = 's.class_id = ?'; $params[] = $class_id; }
    if ($q !== '')       { $where[] = '(s.full_name LIKE ? OR s.student_code LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
    $whereSql = implode(' AND ', $where);

    $count = $conn->prepare("SELECT COUNT(*) FROM students s WHERE $whereSql");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $sql = "SELECT s.id, s.student_code, s.full_name, s.gender, s.status,
                   c.class_name, p.full_name AS parent_name, p.phone AS parent_phone
            FROM students s
            LEFT JOIN classes c ON s.class_id = c.id
            LEFT JOIN parents p ON s.parent_id = p.id
            WHERE $whereSql
            ORDER BY s.full_name ASC
            LIMIT $per_page OFFSET $offset";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$rows) return rep_no_data();

    $html = '<table class="rep-table"><thead><tr>
        <th>كود الطالب</th><th>الاسم</th><th>الجنس</th><th>الفصل</th><th>ولي الأمر</th><th>الهاتف</th><th>الحالة</th>
        </tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr>
            <td>'.h($r['student_code']).'</td>
            <td>'.h($r['full_name']).'</td>
            <td>'.($r['gender'] === 'Male' ? 'ذكر' : ($r['gender'] === 'Female' ? 'أنثى' : '—')).'</td>
            <td>'.h($r['class_name'] ?? '—').'</td>
            <td>'.h($r['parent_name'] ?? '—').'</td>
            <td>'.h($r['parent_phone'] ?? '—').'</td>
            <td>'.rep_status_badge($r['status']).'</td>
        </tr>';
    }
    $html .= '</tbody></table>';
    $html .= rep_pagination($total, $page, $per_page);
    return $html;
}

function report_students_by_group($conn, $groupBy) {
    $sql = "SELECT c.class_name AS label, COUNT(s.id) AS cnt
            FROM classes c LEFT JOIN students s ON s.class_id = c.id AND s.status = 'active'
            GROUP BY c.id ORDER BY c.class_name";
    $title = 'الفصل';
    $rows = $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data();
    $html = '<table class="rep-table"><thead><tr><th>'.$title.'</th><th>عدد الطلاب</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['label'] ?? '—').'</td><td><strong>'.intval($r['cnt']).'</strong></td></tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

function report_students_transfers($conn, $date_from, $date_to, $page, $per_page, $offset) {
    $params = [$date_from, $date_to];
    $count = $conn->prepare("SELECT COUNT(*) FROM student_transfers st WHERE st.transfer_date BETWEEN ? AND ?");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $sql = "SELECT st.id, s.full_name, fc.class_name AS from_class, tc.class_name AS to_class, st.transfer_date, st.notes
            FROM student_transfers st
            JOIN students s ON st.student_id = s.id
            LEFT JOIN classes fc ON st.from_class_id = fc.id
            LEFT JOIN classes tc ON st.to_class_id = tc.id
            WHERE st.transfer_date BETWEEN ? AND ?
            ORDER BY st.transfer_date DESC
            LIMIT $per_page OFFSET $offset";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data();

    $html = '<table class="rep-table"><thead><tr><th>الطالب</th><th>من فصل</th><th>إلى فصل</th><th>تاريخ النقل</th><th>ملاحظات</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['full_name']).'</td><td>'.h($r['from_class'] ?? '—').'</td><td>'.h($r['to_class'] ?? '—').'</td><td>'.h($r['transfer_date']).'</td><td>'.h($r['notes'] ?? '—').'</td></tr>';
    }
    $html .= '</tbody></table>';
    $html .= rep_pagination($total, $page, $per_page);
    return $html;
}

function report_parent_summary($conn, $q, $page, $per_page, $offset) {
    $where = ['1=1']; $params = [];
    if ($q !== '') { $where[] = '(p.full_name LIKE ? OR p.parent_code LIKE ? OR p.phone LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; }
    $whereSql = implode(' AND ', $where);

    $count = $conn->prepare("SELECT COUNT(*) FROM parents p WHERE $whereSql");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $sql = "SELECT p.id, p.parent_code, p.full_name, p.phone, p.status, COUNT(s.id) AS children_count
            FROM parents p LEFT JOIN students s ON s.parent_id = p.id
            WHERE $whereSql
            GROUP BY p.id ORDER BY p.full_name
            LIMIT $per_page OFFSET $offset";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data();

    $html = '<table class="rep-table"><thead><tr><th>كود ولي الأمر</th><th>الاسم</th><th>الهاتف</th><th>عدد الأبناء</th><th>الحالة</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['parent_code']).'</td><td>'.h($r['full_name']).'</td><td>'.h($r['phone']).'</td><td>'.intval($r['children_count']).'</td><td>'.rep_status_badge($r['status']).'</td></tr>';
    }
    $html .= '</tbody></table>';
    $html .= rep_pagination($total, $page, $per_page);
    return $html;
}

/* ---------- ATTENDANCE (NEW: Summary per student) ---------- */
function report_attendance_list($conn, $date_from, $date_to, $class_id, $student_id, $session, $page, $per_page, $offset) {
    // ============ Summary per student ============
    $where = ['a.attendance_date BETWEEN ? AND ?'];
    $params = [$date_from, $date_to];
    if ($class_id)   { $where[] = 'a.class_id = ?'; $params[] = $class_id; }
    if ($student_id) { $where[] = 'a.student_id = ?'; $params[] = $student_id; }
    if ($session)    { $where[] = 'a.session = ?'; $params[] = $session; }
    $whereSql = implode(' AND ', $where);

    // Count total students
    $countSql = "SELECT COUNT(DISTINCT a.student_id) 
                 FROM attendance a 
                 WHERE $whereSql";
    $countStmt = $conn->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    // Get summary per student
    $sql = "SELECT 
                s.id AS student_id,
                s.full_name,
                s.student_code,
                c.class_name,
                COUNT(*) AS total_records,
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_cnt,
                SUM(CASE WHEN a.status = 'absent'  THEN 1 ELSE 0 END) AS absent_cnt,
                SUM(CASE WHEN a.status = 'late'    THEN 1 ELSE 0 END) AS late_cnt,
                SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) AS excused_cnt
            FROM attendance a
            INNER JOIN students s ON a.student_id = s.id
            LEFT JOIN classes c ON s.class_id = c.id
            WHERE $whereSql
            GROUP BY s.id
            ORDER BY c.class_name ASC, s.full_name ASC
            LIMIT $per_page OFFSET $offset";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$rows) return rep_no_data();

    // Group by class for display
    $grouped = [];
    foreach ($rows as $r) {
        $cls = $r['class_name'] ?? 'بدون فصل';
        if (!isset($grouped[$cls])) $grouped[$cls] = [];
        $grouped[$cls][] = $r;
    }

    // Render with class headers
    $html = '';
    foreach ($grouped as $className => $students) {
        $html .= '<div class="rep-class-block">';
        $html .= '<div class="rep-class-header"><i class="fas fa-layer-group"></i> الفصل: ' . h($className) . '</div>';
        $html .= '<table class="rep-table rep-attendance-table"><thead><tr>
            <th>الطالب</th>
            <th class="text-center">الحضور</th>
            <th class="text-center">الغياب</th>
            <th class="text-center">التأخير</th>
            <th class="text-center">معذور</th>
            <th class="text-center">النسبة</th>
            <th class="text-center">التفاصيل</th>
        </tr></thead><tbody>';

        foreach ($students as $r) {
            $present = (int)$r['present_cnt'];
            $absent  = (int)$r['absent_cnt'];
            $late    = (int)$r['late_cnt'];
            $excused = (int)$r['excused_cnt'];

            // Percentage = present / (present + absent + late) * 100 (excused excluded)
            $effectiveTotal = $present + $absent + $late;
            $pct = $effectiveTotal > 0 ? round(($present / $effectiveTotal) * 100, 1) : 0;

            // Color class based on percentage
            $pctClass = 'pct-high';
            if ($pct < 80) $pctClass = 'pct-mid';
            if ($pct < 60) $pctClass = 'pct-low';

            $html .= '<tr>
                <td class="rep-student-cell">
                    <div class="rep-student-info">
                        <div class="rep-student-avatar">' . h(mb_substr($r['full_name'], 0, 1)) . '</div>
                        <div>
                            <strong>' . h($r['full_name']) . '</strong>
                            ' . ($r['student_code'] ? '<span class="rep-student-code">' . h($r['student_code']) . '</span>' : '') . '
                        </div>
                    </div>
                </td>
                <td class="text-center"><span class="rep-count rep-count-present">' . $present . '</span></td>
                <td class="text-center"><span class="rep-count rep-count-absent">' . $absent . '</span></td>
                <td class="text-center"><span class="rep-count rep-count-late">' . $late . '</span></td>
                <td class="text-center"><span class="rep-count rep-count-excused">' . $excused . '</span></td>
                <td class="text-center">
                    <div class="rep-pct-wrap">
                        <div class="rep-pct-bar"><div class="rep-pct-fill ' . $pctClass . '" style="width:' . $pct . '%"></div></div>
                        <span class="rep-pct-label ' . $pctClass . '">' . $pct . '%</span>
                    </div>
                </td>
                <td class="text-center">
                    <button type="button" class="rep-view-btn" 
                            onclick="showAttendanceDetail(' . $r['student_id'] . ', \'' . h(addslashes($r['full_name'])) . '\')">
                        <i class="fas fa-eye"></i> عرض
                    </button>
                </td>
            </tr>';
        }
        $html .= '</tbody></table></div>';
    }

    $html .= rep_pagination($total, $page, $per_page);
    return $html;
}

/**
 * Detailed attendance records for a single student (used by the "عرض" button)
 */
function report_attendance_detail($conn, $student_id, $date_from, $date_to) {
    if (!$student_id) return rep_no_data('لم يتم تحديد الطالب');

    // Student info
    $stmt = $conn->prepare("
        SELECT s.full_name, s.student_code, c.class_name
        FROM students s LEFT JOIN classes c ON s.class_id = c.id
        WHERE s.id = ?
    ");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$student) return rep_no_data('الطالب غير موجود');

    // Detail records
    $stmt = $conn->prepare("
        SELECT a.attendance_date, a.session, a.status, u.full_name AS recorded_by
        FROM attendance a
        LEFT JOIN users u ON a.recorded_by = u.id
        WHERE a.student_id = ? AND a.attendance_date BETWEEN ? AND ?
        ORDER BY a.attendance_date DESC, a.session ASC
    ");
    $stmt->execute([$student_id, $date_from, $date_to]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $sessionLabels = ['morning' => 'صباحية', 'breakfast' => 'فطور', 'afternoon' => 'مسائية'];

    // Summary
    $present = $absent = $late = $excused = 0;
    foreach ($rows as $r) {
        if ($r['status'] === 'present') $present++;
        elseif ($r['status'] === 'absent') $absent++;
        elseif ($r['status'] === 'late') $late++;
        elseif ($r['status'] === 'excused') $excused++;
    }
    $effectiveTotal = $present + $absent + $late;
    $pct = $effectiveTotal > 0 ? round(($present / $effectiveTotal) * 100, 1) : 0;

    $html = '<div class="rep-detail-header">
        <div class="rep-detail-student">
            <div class="rep-detail-avatar">' . h(mb_substr($student['full_name'], 0, 1)) . '</div>
            <div>
                <h3>' . h($student['full_name']) . '</h3>
                <p>' . h($student['student_code']) . ' — ' . h($student['class_name'] ?? 'بدون فصل') . '</p>
            </div>
        </div>
        <div class="rep-detail-period">
            <i class="fas fa-calendar-alt"></i>
            من ' . h($date_from) . ' إلى ' . h($date_to) . '
        </div>
    </div>';

    // Summary boxes
    $html .= '<div class="rep-detail-summary">
        <div class="rep-detail-box present"><span>الحضور</span><strong>' . $present . '</strong></div>
        <div class="rep-detail-box absent"><span>الغياب</span><strong>' . $absent . '</strong></div>
        <div class="rep-detail-box late"><span>التأخير</span><strong>' . $late . '</strong></div>
        <div class="rep-detail-box excused"><span>معذور</span><strong>' . $excused . '</strong></div>
        <div class="rep-detail-box pct"><span>النسبة</span><strong>' . $pct . '%</strong></div>
    </div>';

    if (!$rows) {
        $html .= rep_no_data('لا توجد سجلات حضور لهذا الطالب في الفترة المحددة');
        return $html;
    }

    // Detail table
    $html .= '<table class="rep-table rep-detail-table"><thead><tr>
        <th>التاريخ</th>
        <th>اليوم</th>
        <th>الفترة</th>
        <th>الحالة</th>
        <th>سجّلها</th>
    </tr></thead><tbody>';

    $dayNames = ['Sunday'=>'الأحد','Monday'=>'الإثنين','Tuesday'=>'الثلاثاء','Wednesday'=>'الأربعاء','Thursday'=>'الخميس','Friday'=>'الجمعة','Saturday'=>'السبت'];

    foreach ($rows as $r) {
        $dayName = $dayNames[date('l', strtotime($r['attendance_date']))] ?? '';
        $html .= '<tr>
            <td>' . h($r['attendance_date']) . '</td>
            <td>' . h($dayName) . '</td>
            <td>' . h($sessionLabels[$r['session']] ?? $r['session']) . '</td>
            <td>' . rep_status_badge($r['status']) . '</td>
            <td>' . h($r['recorded_by'] ?? '—') . '</td>
        </tr>';
    }
    $html .= '</tbody></table>';

    return $html;
}

function report_attendance_grouped($conn, $date_from, $date_to, $groupBy) {
    if ($groupBy === 'class') {
        $sql = "SELECT c.class_name AS label,
                    SUM(a.status='present') AS present_cnt, SUM(a.status='absent') AS absent_cnt,
                    SUM(a.status='late') AS late_cnt, SUM(a.status='excused') AS excused_cnt, COUNT(*) AS total
                FROM attendance a JOIN classes c ON a.class_id = c.id
                WHERE a.attendance_date BETWEEN ? AND ?
                GROUP BY c.id ORDER BY c.class_name";
        $title = 'الفصل';
    } else {
        $sql = "SELECT u.full_name AS label,
                    SUM(a.status='present') AS present_cnt, SUM(a.status='absent') AS absent_cnt,
                    SUM(a.status='late') AS late_cnt, SUM(a.status='excused') AS excused_cnt, COUNT(*) AS total
                FROM attendance a JOIN users u ON a.recorded_by = u.id
                WHERE a.attendance_date BETWEEN ? AND ?
                GROUP BY u.id ORDER BY u.full_name";
        $title = 'المعلم';
    }
    $stmt = $conn->prepare($sql);
    $stmt->execute([$date_from, $date_to]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data();

    $html = '<table class="rep-table"><thead><tr><th>'.$title.'</th><th>حاضر</th><th>غائب</th><th>متأخر</th><th>معذور</th><th>الإجمالي</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['label'] ?? '—').'</td><td>'.intval($r['present_cnt']).'</td><td>'.intval($r['absent_cnt']).'</td><td>'.intval($r['late_cnt']).'</td><td>'.intval($r['excused_cnt']).'</td><td><strong>'.intval($r['total']).'</strong></td></tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

function report_attendance_frequent_absent($conn, $date_from, $date_to, $threshold = 3) {
    $sql = "SELECT s.full_name, c.class_name, COUNT(*) AS absent_days
            FROM attendance a JOIN students s ON a.student_id = s.id LEFT JOIN classes c ON a.class_id = c.id
            WHERE a.status = 'absent' AND a.attendance_date BETWEEN ? AND ?
            GROUP BY s.id HAVING absent_days >= ?
            ORDER BY absent_days DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$date_from, $date_to, $threshold]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data('لا يوجد طلاب متغيبون بشكل متكرر ('.$threshold.'+ أيام) في هذه الفترة');

    $html = '<table class="rep-table"><thead><tr><th>الطالب</th><th>الفصل</th><th>عدد أيام الغياب</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['full_name']).'</td><td>'.h($r['class_name'] ?? '—').'</td><td><span class="rep-badge rep-badge-red">'.intval($r['absent_days']).' يوم</span></td></tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

function report_attendance_followup($conn, $date_from, $date_to, $page, $per_page, $offset) {
    $params = [$date_from, $date_to];
    $count = $conn->prepare("SELECT COUNT(*) FROM attendance_followups af WHERE DATE(af.created_at) BETWEEN ? AND ?");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $sql = "SELECT s.full_name AS student_name, p.full_name AS parent_name, p.phone AS parent_phone,
                   af.reason, af.status,
                   (SELECT COUNT(*) FROM attendance a2 WHERE a2.student_id = s.id AND a2.status = 'absent' AND a2.attendance_date BETWEEN ? AND ?) AS days_absent
            FROM attendance_followups af
            JOIN students s ON af.student_id = s.id
            LEFT JOIN parents p ON s.parent_id = p.id
            WHERE DATE(af.created_at) BETWEEN ? AND ?
            ORDER BY af.id DESC
            LIMIT $per_page OFFSET $offset";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$date_from, $date_to, $date_from, $date_to]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data();

    $html = '<table class="rep-table"><thead><tr><th>الطالب</th><th>ولي الأمر</th><th>هاتف ولي الأمر</th><th>أيام الغياب</th><th>السبب</th><th>الحالة</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['student_name']).'</td><td>'.h($r['parent_name'] ?? '—').'</td><td>'.h($r['parent_phone'] ?? '—').'</td><td>'.intval($r['days_absent']).'</td><td>'.h($r['reason'] ?? '—').'</td><td>'.rep_status_badge($r['status']).'</td></tr>';
    }
    $html .= '</tbody></table>';
    $html .= rep_pagination($total, $page, $per_page);
    return $html;
}

/* ---------- QURAN PROGRESS ---------- */
function report_quran_overview($conn, $class_id, $student_id, $order = 'name') {
    $where = ['1=1']; $params = [];
    if ($class_id)   { $where[] = 's.class_id = ?'; $params[] = $class_id; }
    if ($student_id) { $where[] = 's.id = ?'; $params[] = $student_id; }
    $whereSql = implode(' AND ', $where);

    $orderSql = 's.full_name ASC';
    if ($order === 'top') $orderSql = 'qcp.completed_juz DESC, qcp.current_juz DESC';
    if ($order === 'slow') $orderSql = 'qcp.completed_juz ASC, qcp.last_updated_at ASC';

    $sql = "SELECT s.full_name, c.class_name, u.full_name AS teacher_name,
                   qcp.current_surah, qcp.current_ayah, qcp.current_juz, qcp.completed_juz, qcp.last_updated_at
            FROM quran_current_progress qcp
            JOIN students s ON qcp.student_id = s.id
            LEFT JOIN classes c ON s.class_id = c.id
            LEFT JOIN teachers t ON c.teacher_id = t.id
            LEFT JOIN users u ON t.user_id = u.id
            WHERE $whereSql
            ORDER BY $orderSql
            " . ($order !== 'name' ? 'LIMIT 15' : '');
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data('لا توجد بيانات تقدّم قرآني مسجّلة بعد');

    $html = '<table class="rep-table"><thead><tr><th>الطالب</th><th>الفصل</th><th>المعلم</th><th>السورة الحالية</th><th>الآية</th><th>الجزء الحالي</th><th>الأجزاء المكتملة</th><th>نسبة الإنجاز</th><th>آخر تحديث</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $pct = round((intval($r['completed_juz']) / 30) * 100);
        $html .= '<tr><td>'.h($r['full_name']).'</td><td>'.h($r['class_name'] ?? '—').'</td><td>'.h($r['teacher_name'] ?? '—').'</td>
            <td>'.intval($r['current_surah']).'</td><td>'.intval($r['current_ayah']).'</td><td>'.intval($r['current_juz']).'</td>
            <td>'.intval($r['completed_juz']).' / 30</td>
            <td><div class="rep-progress"><div class="rep-progress-bar" style="width:'.$pct.'%"></div></div><span class="rep-progress-label">'.$pct.'%</span></td>
            <td>'.h($r['last_updated_at']).'</td></tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

/* ---------- EXAMS ---------- */
function report_exam_requests($conn, $status_filter, $date_from, $date_to, $class_id, $page, $per_page, $offset) {
    // New workflow: students prepared/waiting/completed inside exam sessions
    $where = ['DATE(es.created_at) BETWEEN ? AND ?']; $params = [$date_from, $date_to];
    if ($status_filter === 'pending')   { $where[] = "sea.status IN ('unprepared','waiting','in_exam')"; }
    if ($status_filter === 'completed') { $where[] = "sea.status = 'completed'"; }
    if ($class_id) { $where[] = 'es.class_id = ?'; $params[] = $class_id; }
    $whereSql = implode(' AND ', $where);

    $count = $conn->prepare("SELECT COUNT(*) FROM student_exam_assignments sea JOIN exam_sessions es ON es.id = sea.exam_session_id WHERE $whereSql");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $sql = "SELECT sea.id, s.full_name, c.class_name, et.name AS exam_type, sea.start_range, sea.end_range,
                   sea.status, DATE(es.created_at) AS requested_date
            FROM student_exam_assignments sea
            JOIN exam_sessions es ON es.id = sea.exam_session_id
            JOIN students s ON sea.student_id = s.id
            LEFT JOIN classes c ON es.class_id = c.id
            LEFT JOIN exam_templates et ON et.id = es.exam_template_id
            WHERE $whereSql
            ORDER BY es.created_at DESC, sea.queue_position ASC
            LIMIT $per_page OFFSET $offset";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data();

    $labels = ['unprepared' => 'غير جاهز', 'waiting' => 'في الانتظار', 'in_exam' => 'في الامتحان', 'completed' => 'مكتمل'];
    $html = '<table class="rep-table"><thead><tr><th>الطالب</th><th>الفصل</th><th>الاختبار</th><th>من</th><th>إلى</th><th>تاريخ الجلسة</th><th>الحالة</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['full_name']).'</td><td>'.h($r['class_name'] ?? '—').'</td><td>'.h($r['exam_type'] ?? '—').'</td><td>'.h($r['start_range'] ?? '—').'</td><td>'.h($r['end_range'] ?? '—').'</td><td>'.h($r['requested_date']).'</td><td>'.h($labels[$r['status']] ?? $r['status']).'</td></tr>';
    }
    $html .= '</tbody></table>';
    $html .= rep_pagination($total, $page, $per_page);
    return $html;
}

function report_exam_results_list($conn, $date_from, $date_to, $class_id, $teacher_id, $student_id, $page, $per_page, $offset, $onlyReexam = false) {
    $where = ['er.exam_date BETWEEN ? AND ?']; $params = [$date_from, $date_to];
    if ($class_id)   { $where[] = 'er.class_id = ?'; $params[] = $class_id; }
    if ($teacher_id) { $where[] = 'er.teacher_id = ?'; $params[] = $teacher_id; }
    if ($student_id) { $where[] = 'er.student_id = ?'; $params[] = $student_id; }
    if ($onlyReexam) { $where[] = "(er.decision = 'repeat' OR er.grade = 'راسب')"; }
    $whereSql = implode(' AND ', $where);

    $count = $conn->prepare("SELECT COUNT(*) FROM exam_final_results er WHERE $whereSql");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $sql = "SELECT er.exam_date, s.full_name, c.class_name, u.full_name AS teacher_name,
                   er.total_score, er.max_possible_score, er.percentage, er.grade, er.decision
            FROM exam_final_results er
            JOIN students s ON er.student_id = s.id
            LEFT JOIN classes c ON er.class_id = c.id
            LEFT JOIN users u ON er.teacher_id = u.id
            WHERE $whereSql
            ORDER BY er.exam_date DESC
            LIMIT $per_page OFFSET $offset";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data();

    $html = '<table class="rep-table"><thead><tr><th>التاريخ</th><th>الطالب</th><th>الفصل</th><th>المعلم</th><th>الدرجة</th><th>النسبة</th><th>التقدير</th><th>القرار</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['exam_date']).'</td><td>'.h($r['full_name']).'</td><td>'.h($r['class_name'] ?? '—').'</td><td>'.h($r['teacher_name'] ?? '—').'</td>
            <td>'.rmoney($r['total_score']).' / '.rmoney($r['max_possible_score']).'</td>
            <td>'.rmoney($r['percentage']).'%</td><td>'.h($r['grade'] ?? '—').'</td>
            <td>'.($r['decision'] ? rep_status_badge($r['decision']) : '—').'</td></tr>';
    }
    $html .= '</tbody></table>';
    $html .= rep_pagination($total, $page, $per_page);
    return $html;
}

function report_exam_grouped($conn, $date_from, $date_to, $groupBy) {
    if ($groupBy === 'teacher') {
        $sql = "SELECT u.full_name AS label, COUNT(*) AS total, AVG(er.percentage) AS avg_pct,
                    SUM(er.decision = 'passed') AS passed_cnt, SUM(er.decision = 'failed') AS failed_cnt
                FROM exam_final_results er JOIN users u ON er.teacher_id = u.id
                WHERE er.exam_date BETWEEN ? AND ? GROUP BY u.id ORDER BY u.full_name";
        $title = 'المعلم';
    } else {
        $sql = "SELECT c.class_name AS label, COUNT(*) AS total, AVG(er.percentage) AS avg_pct,
                    SUM(er.decision = 'passed') AS passed_cnt, SUM(er.decision = 'failed') AS failed_cnt
                FROM exam_final_results er JOIN classes c ON er.class_id = c.id
                WHERE er.exam_date BETWEEN ? AND ? GROUP BY c.id ORDER BY c.class_name";
        $title = 'الفصل';
    }
    $stmt = $conn->prepare($sql);
    $stmt->execute([$date_from, $date_to]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data();

    $html = '<table class="rep-table"><thead><tr><th>'.$title.'</th><th>عدد الامتحانات</th><th>متوسط النسبة</th><th>ناجح</th><th>راسب</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['label'] ?? '—').'</td><td>'.intval($r['total']).'</td><td>'.rmoney($r['avg_pct']).'%</td><td>'.intval($r['passed_cnt']).'</td><td>'.intval($r['failed_cnt']).'</td></tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

function report_exam_top_students($conn, $date_from, $date_to) {
    $sql = "SELECT s.full_name, c.class_name, COUNT(*) AS exam_count, AVG(er.percentage) AS avg_pct
            FROM exam_final_results er JOIN students s ON er.student_id = s.id LEFT JOIN classes c ON er.class_id = c.id
            WHERE er.exam_date BETWEEN ? AND ?
            GROUP BY s.id ORDER BY avg_pct DESC LIMIT 10";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$date_from, $date_to]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data();

    $html = '<table class="rep-table"><thead><tr><th>#</th><th>الطالب</th><th>الفصل</th><th>عدد الامتحانات</th><th>متوسط النسبة</th></tr></thead><tbody>';
    $i = 1;
    foreach ($rows as $r) {
        $html .= '<tr><td>'.$i++.'</td><td>'.h($r['full_name']).'</td><td>'.h($r['class_name'] ?? '—').'</td><td>'.intval($r['exam_count']).'</td><td><strong>'.rmoney($r['avg_pct']).'%</strong></td></tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

/* ---------- FINANCE ---------- */
function report_finance_income($conn, $date_from, $date_to, $page, $per_page, $offset) {
    $count = $conn->prepare("SELECT COUNT(*) FROM payments WHERE payment_date BETWEEN ? AND ? AND status = 'completed'");
    $count->execute([$date_from, $date_to]);
    $total = (int)$count->fetchColumn();

    $sumStmt = $conn->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date BETWEEN ? AND ? AND status = 'completed'");
    $sumStmt->execute([$date_from, $date_to]);
    $sumTotal = $sumStmt->fetchColumn();

    $sql = "SELECT pay.receipt_number, pay.payment_date, pay.payment_month, pay.amount, pay.payment_method, p.full_name AS parent_name
            FROM payments pay JOIN parents p ON pay.parent_id = p.id
            WHERE pay.payment_date BETWEEN ? AND ? AND pay.status = 'completed'
            ORDER BY pay.payment_date DESC
            LIMIT $per_page OFFSET $offset";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$date_from, $date_to]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $methodLabels = ['cash' => 'نقدي', 'bank_transfer' => 'تحويل بنكي', 'mobile_money' => 'دفع عبر الهاتف', 'cheque' => 'شيك', 'other' => 'أخرى'];

    $html = '<div class="rep-summary-strip"><div class="rep-summary-box income"><span>إجمالي الدخل للفترة</span><strong>$'.rmoney($sumTotal).'</strong></div></div>';
    if (!$rows) { $html .= rep_no_data(); return $html; }

    $html .= '<table class="rep-table"><thead><tr><th>رقم الإيصال</th><th>ولي الأمر</th><th>شهر الدفع</th><th>المبلغ</th><th>طريقة الدفع</th><th>تاريخ الدفع</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['receipt_number']).'</td><td>'.h($r['parent_name']).'</td><td>'.h($r['payment_month']).'</td><td>$'.rmoney($r['amount']).'</td><td>'.($methodLabels[$r['payment_method']] ?? h($r['payment_method'])).'</td><td>'.h($r['payment_date']).'</td></tr>';
    }
    $html .= '</tbody></table>';
    $html .= rep_pagination($total, $page, $per_page);
    return $html;
}

function report_finance_outstanding($conn, $page, $per_page, $offset) {
    $month = date('Y-m');
    $count = $conn->prepare("SELECT COUNT(*) FROM contracts ct JOIN parents p ON ct.parent_id = p.id WHERE p.status = 'active'");
    $count->execute();
    $total = (int)$count->fetchColumn();

    $sql = "SELECT p.full_name, p.phone, ct.total_fee,
                COALESCE((SELECT SUM(amount) FROM payments WHERE contract_id = ct.id AND payment_month = ? AND status = 'completed'), 0) AS paid_amount,
                (SELECT COUNT(*) FROM students WHERE parent_id = p.id AND status = 'active') AS children_count,
                (SELECT MAX(payment_date) FROM payments WHERE contract_id = ct.id AND status = 'completed') AS last_payment
            FROM contracts ct
            JOIN parents p ON ct.parent_id = p.id
            WHERE p.status = 'active'
            ORDER BY p.full_name
            LIMIT $per_page OFFSET $offset";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$month]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return rep_no_data();

    $html = '<table class="rep-table"><thead><tr><th>ولي الأمر</th><th>الهاتف</th><th>عدد الأبناء</th><th>الرسوم الشهرية</th><th>المدفوع</th><th>المتبقي</th><th>آخر دفعة</th><th>الحالة</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $remaining = max(0, (float)$r['total_fee'] - (float)$r['paid_amount']);
        if ($remaining <= 0) { $stLabel = '🟢 مدفوع'; }
        elseif ($r['paid_amount'] > 0) { $stLabel = '🟡 جزئي'; }
        else { $stLabel = '🔴 غير مدفوع'; }
        $html .= '<tr><td>'.h($r['full_name']).'</td><td>'.h($r['phone']).'</td><td>'.intval($r['children_count']).'</td><td>$'.rmoney($r['total_fee']).'</td><td>$'.rmoney($r['paid_amount']).'</td><td>$'.rmoney($remaining).'</td><td>'.h($r['last_payment'] ?? '—').'</td><td>'.$stLabel.'</td></tr>';
    }
    $html .= '</tbody></table>';
    $html .= rep_pagination($total, $page, $per_page);
    return $html;
}

function report_finance_expenses($conn, $date_from, $date_to, $q, $page, $per_page, $offset) {
    $where = ['expense_date BETWEEN ? AND ?']; $params = [$date_from, $date_to];
    if ($q !== '') { $where[] = '(category LIKE ? OR description LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
    $whereSql = implode(' AND ', $where);

    $count = $conn->prepare("SELECT COUNT(*) FROM expenses WHERE $whereSql");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $sumStmt = $conn->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE $whereSql");
    $sumStmt->execute($params);
    $sumTotal = $sumStmt->fetchColumn();

    $sql = "SELECT e.expense_date, e.category, e.amount, e.description, e.payment_method, u.full_name AS recorded_by_name
            FROM expenses e LEFT JOIN users u ON e.recorded_by = u.id
            WHERE $whereSql ORDER BY e.expense_date DESC
            LIMIT $per_page OFFSET $offset";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $html = '<div class="rep-summary-strip"><div class="rep-summary-box expense"><span>إجمالي المصروفات للفترة</span><strong>$'.rmoney($sumTotal).'</strong></div></div>';
    if (!$rows) { $html .= rep_no_data(); return $html; }

    $html .= '<table class="rep-table"><thead><tr><th>التاريخ</th><th>التصنيف</th><th>المبلغ</th><th>الوصف</th><th>طريقة الدفع</th><th>سجّلها</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>'.h($r['expense_date']).'</td><td>'.h($r['category']).'</td><td>$'.rmoney($r['amount']).'</td><td>'.h($r['description'] ?? '—').'</td><td>'.h($r['payment_method']).'</td><td>'.h($r['recorded_by_name'] ?? '—').'</td></tr>';
    }
    $html .= '</tbody></table>';
    $html .= rep_pagination($total, $page, $per_page);
    return $html;
}

function report_finance_summary($conn, $date_from, $date_to) {
    $incomeStmt = $conn->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_date BETWEEN ? AND ? AND status = 'completed'");
    $incomeStmt->execute([$date_from, $date_to]);
    $income = (float)$incomeStmt->fetchColumn();

    $expenseStmt = $conn->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?");
    $expenseStmt->execute([$date_from, $date_to]);
    $expense = (float)$expenseStmt->fetchColumn();

    $net = $income - $expense;

    $catStmt = $conn->prepare("SELECT category, COALESCE(SUM(amount),0) AS total FROM expenses WHERE expense_date BETWEEN ? AND ? GROUP BY category ORDER BY total DESC");
    $catStmt->execute([$date_from, $date_to]);
    $cats = $catStmt->fetchAll(PDO::FETCH_ASSOC);

    $html = '<div class="rep-summary-strip">
        <div class="rep-summary-box income"><span>إجمالي الدخل</span><strong>$'.rmoney($income).'</strong></div>
        <div class="rep-summary-box expense"><span>إجمالي المصروفات</span><strong>$'.rmoney($expense).'</strong></div>
        <div class="rep-summary-box '.($net >= 0 ? 'net-positive' : 'net-negative').'"><span>الرصيد الصافي</span><strong>$'.rmoney($net).'</strong></div>
    </div>';

    if ($cats) {
        $html .= '<h4 class="rep-subtitle">المصروفات حسب التصنيف</h4>';
        $html .= '<table class="rep-table"><thead><tr><th>التصنيف</th><th>الإجمالي</th></tr></thead><tbody>';
        foreach ($cats as $c) {
            $html .= '<tr><td>'.h($c['category']).'</td><td>$'.rmoney($c['total']).'</td></tr>';
        }
        $html .= '</tbody></table>';
    }
    return $html;
}

/* ---------- SYSTEM ---------- */
function report_system_stats($conn) {
    $stats = [];
    $stats['طلاب نشطون']   = $conn->query("SELECT COUNT(*) FROM students WHERE status='active'")->fetchColumn();
    $stats['معلمون نشطون'] = $conn->query("SELECT COUNT(*) FROM teachers WHERE status='active'")->fetchColumn();
    $stats['أولياء أمور نشطون'] = $conn->query("SELECT COUNT(*) FROM parents WHERE status='active'")->fetchColumn();
    $stats['فصول نشطة']    = $conn->query("SELECT COUNT(*) FROM classes WHERE status='active'")->fetchColumn();
    $stats['جلسات سبق مكتملة'] = $conn->query("SELECT COUNT(*) FROM subac_sessions WHERE status='completed'")->fetchColumn();
    $stats['اتفاقات مالية نشطة'] = $conn->query("SELECT COUNT(*) FROM contracts ct JOIN parents p ON ct.parent_id = p.id WHERE p.status = 'active'")->fetchColumn();
    $stats['مستخدمو النظام النشطون'] = $conn->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetchColumn();

    $html = '<div class="rep-stat-grid">';
    foreach ($stats as $label => $val) {
        $html .= '<div class="rep-stat-box"><h3>'.intval($val).'</h3><p>'.h($label).'</p></div>';
    }
    $html .= '</div>';

    $roleStmt = $conn->query("SELECT role, COUNT(*) AS cnt FROM users GROUP BY role");
    $roles = $roleStmt->fetchAll(PDO::FETCH_ASSOC);
    $roleLabels = ['admin' => 'مدير', 'teacher' => 'معلم', 'accountant' => 'محاسب', 'receptionist' => 'موظف استقبال'];
    $html .= '<h4 class="rep-subtitle">المستخدمون حسب الدور</h4><table class="rep-table"><thead><tr><th>الدور</th><th>العدد</th></tr></thead><tbody>';
    foreach ($roles as $r) {
        $html .= '<tr><td>'.($roleLabels[$r['role']] ?? h($r['role'])).'</td><td>'.intval($r['cnt']).'</td></tr>';
    }
    $html .= '</tbody></table>';
    return $html;
}

/* =====================================================================
   AJAX ROUTER
   ===================================================================== */

// --- Attendance Detail (called from "عرض" button in attendance report) ---
if (isset($_GET['attendance_detail'])) {
    header('Content-Type: text/html; charset=utf-8');
    try {
        echo report_attendance_detail($conn, intval($_GET['student_id'] ?? 0), $date_from, $date_to);
    } catch (PDOException $e) {
        echo '<div class="rep-empty rep-error"><i class="fas fa-triangle-exclamation"></i><p>حدث خطأ أثناء جلب التفاصيل. حاول لاحقاً.</p></div>';
    }
    exit();
}

if (isset($_GET['ajax'])) {
    header('Content-Type: text/html; charset=utf-8');
    try {
        $out = '';
        switch ($category) {
            case 'students':
                switch ($report_type) {
                    case 'total_students':    $out = report_students_list($conn, '', $class_id, $q, $page, $per_page, $offset); break;
                    case 'active_students':   $out = report_students_list($conn, 'active', $class_id, $q, $page, $per_page, $offset); break;
                    case 'inactive_students': $out = report_students_list($conn, 'inactive', $class_id, $q, $page, $per_page, $offset); break;
                    case 'by_class':          $out = report_students_by_group($conn, 'class'); break;
                    case 'transfers':         $out = report_students_transfers($conn, $date_from, $date_to, $page, $per_page, $offset); break;
                    case 'parent_summary':    $out = report_parent_summary($conn, $q, $page, $per_page, $offset); break;
                    default: $out = rep_no_data('يرجى اختيار نوع تقرير');
                }
                break;
            case 'attendance':
                switch ($report_type) {
                    case 'daily':
                    case 'weekly':
                    case 'monthly':           $out = report_attendance_list($conn, $date_from, $date_to, $class_id, $student_id, '', $page, $per_page, $offset); break;
                    case 'morning':           $out = report_attendance_list($conn, $date_from, $date_to, $class_id, $student_id, 'morning', $page, $per_page, $offset); break;
                    case 'breakfast':         $out = report_attendance_list($conn, $date_from, $date_to, $class_id, $student_id, 'breakfast', $page, $per_page, $offset); break;
                    case 'afternoon':         $out = report_attendance_list($conn, $date_from, $date_to, $class_id, $student_id, 'afternoon', $page, $per_page, $offset); break;
                    case 'by_class':          $out = report_attendance_grouped($conn, $date_from, $date_to, 'class'); break;
                    case 'by_teacher':        $out = report_attendance_grouped($conn, $date_from, $date_to, 'teacher'); break;
                    case 'by_student':
                        $out = $student_id ? report_attendance_list($conn, $date_from, $date_to, 0, $student_id, '', $page, $per_page, $offset) : rep_no_data('يرجى اختيار طالب من الفلاتر أعلاه');
                        break;
                    case 'frequent_absent':   $out = report_attendance_frequent_absent($conn, $date_from, $date_to); break;
                    case 'followup':          $out = report_attendance_followup($conn, $date_from, $date_to, $page, $per_page, $offset); break;
                    default: $out = rep_no_data('يرجى اختيار نوع تقرير');
                }
                break;
            case 'quran':
                switch ($report_type) {
                    case 'overview':      $out = report_quran_overview($conn, $class_id, $student_id, 'name'); break;
                    case 'top_students':  $out = report_quran_overview($conn, $class_id, $student_id, 'top'); break;
                    case 'slow_progress': $out = report_quran_overview($conn, $class_id, $student_id, 'slow'); break;
                    default: $out = rep_no_data('يرجى اختيار نوع تقرير');
                }
                break;
            case 'exams':
                switch ($report_type) {
                    case 'pending':       $out = report_exam_requests($conn, 'pending', $date_from, $date_to, $class_id, $page, $per_page, $offset); break;
                    case 'completed':     $out = report_exam_requests($conn, 'completed', $date_from, $date_to, $class_id, $page, $per_page, $offset); break;
                    case 'student_results':
                        $out = $student_id ? report_exam_results_list($conn, $date_from, $date_to, 0, 0, $student_id, $page, $per_page, $offset) : rep_no_data('يرجى اختيار طالب من الفلاتر أعلاه');
                        break;
                    case 'by_teacher':    $out = report_exam_grouped($conn, $date_from, $date_to, 'teacher'); break;
                    case 'by_class':      $out = report_exam_grouped($conn, $date_from, $date_to, 'class'); break;
                    case 'history':       $out = report_exam_results_list($conn, $date_from, $date_to, $class_id, $teacher_id, $student_id, $page, $per_page, $offset); break;
                    case 'top_students':  $out = report_exam_top_students($conn, $date_from, $date_to); break;
                    case 'reexam':        $out = report_exam_results_list($conn, $date_from, $date_to, $class_id, $teacher_id, $student_id, $page, $per_page, $offset, true); break;
                    default: $out = rep_no_data('يرجى اختيار نوع تقرير');
                }
                break;
            case 'finance':
                switch ($report_type) {
                    case 'daily_income':
                    case 'monthly_income':   $out = report_finance_income($conn, $date_from, $date_to, $page, $per_page, $offset); break;
                    case 'outstanding':      $out = report_finance_outstanding($conn, $page, $per_page, $offset); break;
                    case 'payment_history':  $out = report_finance_income($conn, $date_from, $date_to, $page, $per_page, $offset); break;
                    case 'expenses':         $out = report_finance_expenses($conn, $date_from, $date_to, $q, $page, $per_page, $offset); break;
                    case 'summary':          $out = report_finance_summary($conn, $date_from, $date_to); break;
                    default: $out = rep_no_data('يرجى اختيار نوع تقرير');
                }
                break;
            case 'system':
                $out = report_system_stats($conn);
                break;
            default:
                $out = rep_no_data('يرجى اختيار قسم تقرير من البطاقات أعلاه');
        }
        echo $out;
    } catch (PDOException $e) {
        echo '<div class="rep-empty rep-error"><i class="fas fa-triangle-exclamation"></i><p>حدث خطأ أثناء توليد التقرير. حاول لاحقاً.</p></div>';
    }
    exit();
}

/* =====================================================================
   FULL PAGE RENDER (initial load)
   ===================================================================== */
$classesList  = $conn->query("SELECT id, class_name FROM classes WHERE status = 'active' ORDER BY class_name")->fetchAll(PDO::FETCH_ASSOC);
$teachersList = $conn->query("SELECT t.id, u.full_name FROM teachers t JOIN users u ON t.user_id = u.id WHERE t.status = 'active' ORDER BY u.full_name")->fetchAll(PDO::FETCH_ASSOC);
$studentsList = $conn->query("SELECT id, full_name, student_code FROM students WHERE status = 'active' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>التقارير - معهد الخليل</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
<style>
/* ============ REPORTS MODULE — scoped rep- prefix ============ */
* { font-family: 'Cairo', sans-serif; }

.rep-page-title { display:flex; align-items:center; gap:12px; margin: 4px 0 20px; }
.rep-page-title i { color: var(--secondary); }
.rep-page-title h2 { color: var(--primary); font-size: 20px; }

/* ---- category cards ---- */
.rep-cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:18px; margin-bottom: 24px; }
.rep-card {
    background:#fff; border-radius:16px; padding:22px 18px; text-align:center; cursor:pointer;
    box-shadow:0 5px 18px rgba(10,25,47,.06); border:2px solid transparent; transition:.25s;
}
.rep-card:hover { transform:translateY(-4px); box-shadow:0 10px 25px rgba(10,25,47,.1); }
.rep-card.active { border-color: var(--secondary); background: linear-gradient(160deg,#fff,#ecfdf5); }
.rep-card .rep-card-icon { font-size:30px; margin-bottom:10px; color: var(--primary); }
.rep-card.active .rep-card-icon { color: var(--secondary); }
.rep-card h4 { font-size:14.5px; color:#1e293b; }

/* ---- filter bar ---- */
.rep-filter-card { background:#fff; border-radius:16px; padding:20px; box-shadow:0 5px 18px rgba(10,25,47,.06); margin-bottom:22px; }
.rep-filter-title { font-size:15px; color: var(--primary); font-weight:700; margin-bottom:16px; display:flex; align-items:center; gap:8px; }
.rep-filter-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:14px; align-items:end; }
.rep-field label { display:block; font-size:12.5px; color:#64748b; margin-bottom:6px; font-weight:600; }
.rep-field input, .rep-field select {
    width:100%; padding:10px 12px; border:1px solid #e2e8f0; border-radius:10px; font-size:13.5px; background:#f8fafc; color:#1e293b;
}
.rep-field input:focus, .rep-field select:focus { outline:none; border-color: var(--secondary); background:#fff; }
.rep-generate-btn {
    background: var(--secondary); color:#fff; border:none; padding:11px 20px; border-radius:10px; font-weight:700;
    cursor:pointer; font-size:13.5px; display:flex; align-items:center; gap:8px; transition:.2s; white-space:nowrap;
}
.rep-generate-btn:hover { background:#059669; }

/* ---- results panel ---- */
.rep-result-card { background:#fff; border-radius:16px; padding:22px; box-shadow:0 5px 18px rgba(10,25,47,.06); }
.rep-result-header { display:flex; flex-wrap:wrap; gap:12px; justify-content:space-between; align-items:center; margin-bottom:18px; }
.rep-result-title { font-size:16px; color: var(--primary); font-weight:700; }
.rep-toolbar { display:flex; gap:8px; flex-wrap:wrap; }
.rep-tool-btn {
    background:#f1f5f9; color:#334155; border:none; padding:8px 14px; border-radius:8px; font-size:12.5px; font-weight:600;
    cursor:pointer; display:flex; align-items:center; gap:6px; transition:.2s;
}
.rep-tool-btn:hover { background: var(--primary); color:#fff; }

/* ---- table ---- */
.rep-table { width:100%; border-collapse:collapse; font-size:13px; }
.rep-table th { background:#f8fafc; color:#64748b; padding:12px 10px; text-align:right; font-weight:700; white-space:nowrap; border-bottom:2px solid #eef2f6; }
.rep-table td { padding:11px 10px; border-bottom:1px solid #f1f5f9; color:#334155; }
.rep-table tbody tr:hover { background:#f8fafc; }

/* ---- badges ---- */
.rep-badge { padding:4px 10px; border-radius:20px; font-size:11.5px; font-weight:700; white-space:nowrap; }
.rep-badge-green  { background:#d1fae5; color:#059669; }
.rep-badge-red    { background:#fee2e2; color:#dc2626; }
.rep-badge-yellow { background:#fef9c3; color:#ca8a04; }
.rep-badge-blue   { background:#dbeafe; color:#2563eb; }
.rep-badge-gray   { background:#f1f5f9; color:#64748b; }

/* ---- progress bar (quran) ---- */
.rep-progress { width:90px; height:8px; background:#e2e8f0; border-radius:20px; display:inline-block; overflow:hidden; vertical-align:middle; }
.rep-progress-bar { height:100%; background: var(--secondary); }
.rep-progress-label { font-size:11.5px; color:#64748b; margin-right:6px; }

/* ---- summary strip (finance) ---- */
.rep-summary-strip { display:flex; flex-wrap:wrap; gap:14px; margin-bottom:20px; }
.rep-summary-box { flex:1; min-width:160px; background:#f8fafc; border-radius:12px; padding:16px 18px; border-right:4px solid var(--secondary); }
.rep-summary-box span { display:block; font-size:12px; color:#64748b; margin-bottom:6px; }
.rep-summary-box strong { font-size:20px; color: var(--primary); }
.rep-summary-box.income { border-right-color:#16a34a; }
.rep-summary-box.expense { border-right-color:#dc2626; }
.rep-summary-box.net-positive strong { color:#16a34a; }
.rep-summary-box.net-negative strong { color:#dc2626; }

/* ---- system stats ---- */
.rep-stat-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:16px; margin-bottom:20px; }
.rep-stat-box { background:#f8fafc; border-radius:12px; padding:18px; text-align:center; border-bottom:4px solid var(--secondary); }
.rep-stat-box h3 { font-size:26px; color: var(--primary); }
.rep-stat-box p { font-size:12.5px; color:#64748b; margin-top:6px; }

.rep-subtitle { color: var(--primary); font-size:14.5px; margin:18px 0 12px; }

/* ---- pagination ---- */
.rep-pagination { display:flex; justify-content:center; align-items:center; gap:14px; margin-top:18px; }
.rep-page-btn { background:#f1f5f9; border:none; width:34px; height:34px; border-radius:8px; cursor:pointer; color: var(--primary); }
.rep-page-btn:disabled { opacity:.4; cursor:not-allowed; }
.rep-page-btn:not(:disabled):hover { background: var(--secondary); color:#fff; }
.rep-page-info { font-size:12.5px; color:#64748b; }
.rep-page-total { color:#94a3b8; }

/* ---- empty / error state ---- */
.rep-empty { text-align:center; padding:50px 20px; color:#94a3b8; }
.rep-empty i { font-size:34px; margin-bottom:14px; display:block; }
.rep-error i { color:#dc2626; }

/* ---- loading ---- */
.rep-loading { text-align:center; padding:40px; color: var(--secondary); }
.rep-loading i { font-size:26px; }

/* ============ ATTENDANCE SUMMARY (Professional) ============ */
.rep-class-block {
    margin-bottom: 28px;
    border-radius: 12px;
    overflow: hidden;
    border: 1px solid #e2e8f0;
}

.rep-class-header {
    background: linear-gradient(135deg, #0f4c81, #123a63);
    color: #fff;
    padding: 14px 20px;
    font-size: 15px;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 10px;
}

.rep-class-header i {
    color: var(--secondary);
    font-size: 16px;
}

.rep-attendance-table {
    margin: 0;
    background: #fff;
}

.rep-attendance-table thead th {
    background: #f8fafc;
    font-size: 12.5px;
    padding: 12px 12px;
    border-bottom: 2px solid #eef2f6;
}

.rep-attendance-table tbody tr {
    transition: background 0.15s;
}

.rep-attendance-table tbody tr:hover {
    background: #f8fafc;
}

.rep-attendance-table td {
    padding: 14px 12px;
    vertical-align: middle;
}

.text-center { text-align: center; }

/* Student cell */
.rep-student-cell { min-width: 220px; }

.rep-student-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.rep-student-avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: linear-gradient(135deg, #0f4c81, #1e5a96);
    color: #fff;
    font-weight: 800;
    font-size: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.rep-student-info strong {
    display: block;
    font-size: 13.5px;
    color: #0f172a;
    font-weight: 700;
}

.rep-student-code {
    display: block;
    font-size: 11px;
    color: #94a3b8;
    font-weight: 500;
    margin-top: 2px;
}

/* Counts */
.rep-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 38px;
    padding: 5px 10px;
    border-radius: 8px;
    font-size: 13.5px;
    font-weight: 800;
}

.rep-count-present { background: #d1fae5; color: #059669; }
.rep-count-absent  { background: #fee2e2; color: #dc2626; }
.rep-count-late    { background: #fef9c3; color: #ca8a04; }
.rep-count-excused { background: #dbeafe; color: #2563eb; }

/* Percentage */
.rep-pct-wrap {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    min-width: 90px;
}

.rep-pct-bar {
    width: 80px;
    height: 6px;
    background: #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
}

.rep-pct-fill {
    height: 100%;
    border-radius: 10px;
    transition: width 0.3s ease;
}

.rep-pct-fill.pct-high { background: linear-gradient(90deg, #16a34a, #22c55e); }
.rep-pct-fill.pct-mid  { background: linear-gradient(90deg, #ca8a04, #eab308); }
.rep-pct-fill.pct-low  { background: linear-gradient(90deg, #dc2626, #ef4444); }

.rep-pct-label {
    font-size: 12px;
    font-weight: 800;
}

.rep-pct-label.pct-high { color: #16a34a; }
.rep-pct-label.pct-mid  { color: #ca8a04; }
.rep-pct-label.pct-low  { color: #dc2626; }

/* View button */
.rep-view-btn {
    background: #0f4c81;
    color: #fff;
    border: none;
    padding: 7px 14px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all 0.2s;
}

.rep-view-btn:hover {
    background: #123a63;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(15, 76, 129, 0.3);
}

.rep-view-btn i { font-size: 11px; }

/* ============ ATTENDANCE DETAIL MODAL ============ */
.rep-detail-modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.55);
    z-index: 3000;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.rep-detail-modal.show {
    display: flex;
    animation: repFadeIn 0.2s ease;
}

@keyframes repFadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

.rep-detail-modal-content {
    background: #fff;
    border-radius: 16px;
    width: 100%;
    max-width: 900px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    animation: repSlideUp 0.3s ease;
}

@keyframes repSlideUp {
    from { transform: translateY(30px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}

.rep-detail-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 18px 24px;
    background: linear-gradient(135deg, #0f4c81, #123a63);
    color: #fff;
    border-radius: 16px 16px 0 0;
    position: sticky;
    top: 0;
    z-index: 10;
}

.rep-detail-modal-header h3 {
    margin: 0;
    font-size: 17px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #fff;
}

.rep-detail-modal-header h3 i { color: var(--secondary); }

.rep-detail-modal-close {
    background: rgba(255, 255, 255, 0.15);
    border: none;
    color: #fff;
    width: 34px;
    height: 34px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 18px;
    transition: all 0.2s;
}

.rep-detail-modal-close:hover {
    background: rgba(255, 255, 255, 0.25);
}

.rep-detail-modal-body {
    padding: 24px;
}

/* Detail header (student info) */
.rep-detail-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    padding-bottom: 18px;
    border-bottom: 2px solid #f3f4f6;
    margin-bottom: 20px;
}

.rep-detail-student {
    display: flex;
    align-items: center;
    gap: 14px;
}

.rep-detail-avatar {
    width: 54px;
    height: 54px;
    border-radius: 50%;
    background: linear-gradient(135deg, #0f4c81, #1e5a96);
    color: #fff;
    font-weight: 800;
    font-size: 22px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.rep-detail-student h3 {
    margin: 0 0 4px;
    font-size: 18px;
    color: #0f172a;
}

.rep-detail-student p {
    margin: 0;
    font-size: 12.5px;
    color: #64748b;
}

.rep-detail-period {
    background: #f1f5f9;
    padding: 8px 14px;
    border-radius: 8px;
    font-size: 12.5px;
    color: #475569;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
}

.rep-detail-period i { color: #0f4c81; }

/* Summary boxes */
.rep-detail-summary {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
    gap: 12px;
    margin-bottom: 22px;
}

.rep-detail-box {
    background: #f8fafc;
    border-radius: 10px;
    padding: 14px 12px;
    text-align: center;
    border-bottom: 3px solid #e2e8f0;
}

.rep-detail-box span {
    display: block;
    font-size: 11.5px;
    color: #64748b;
    font-weight: 600;
    margin-bottom: 6px;
}

.rep-detail-box strong {
    font-size: 22px;
    font-weight: 800;
    color: #0f172a;
}

.rep-detail-box.present { border-bottom-color: #16a34a; }
.rep-detail-box.present strong { color: #16a34a; }

.rep-detail-box.absent { border-bottom-color: #dc2626; }
.rep-detail-box.absent strong { color: #dc2626; }

.rep-detail-box.late { border-bottom-color: #ca8a04; }
.rep-detail-box.late strong { color: #ca8a04; }

.rep-detail-box.excused { border-bottom-color: #2563eb; }
.rep-detail-box.excused strong { color: #2563eb; }

.rep-detail-box.pct { border-bottom-color: #0f4c81; }
.rep-detail-box.pct strong { color: #0f4c81; }

/* Detail table */
.rep-detail-table {
    font-size: 13px;
}

.rep-detail-table thead th {
    background: #0f4c81;
    color: #fff;
    padding: 12px 14px;
    font-size: 12.5px;
    font-weight: 700;
    border-bottom: none;
}

.rep-detail-table thead th:first-child { border-top-right-radius: 8px; }
.rep-detail-table thead th:last-child { border-top-left-radius: 8px; }

.rep-detail-table tbody td {
    padding: 11px 14px;
    border-bottom: 1px solid #f1f5f9;
}

.rep-detail-table tbody tr:hover {
    background: #f8fafc;
}

/* ---- print ---- */
@media print {
    .sidebar, .topbar, .rep-cards, .rep-filter-card, .rep-toolbar, #toggleSidebar { display:none !important; }
    .main-content { margin:0 !important; padding:0 !important; }
    .rep-result-card { box-shadow:none !important; padding:0 !important; }
    .rep-view-btn { display: none !important; }
    .rep-class-header { background: #0f4c81 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}

/* ---- responsive ---- */
@media (max-width: 992px) {
    .rep-cards { grid-template-columns:repeat(2,1fr); }
}
@media (max-width: 768px) {
    .rep-cards { grid-template-columns:repeat(2,1fr); gap:10px; }
    .rep-card { padding:14px 8px; }
    .rep-card .rep-card-icon { font-size:22px; }
    .rep-card h4 { font-size:12px; }
    .rep-filter-grid { grid-template-columns:1fr 1fr; }
    .rep-result-header { flex-direction:column; align-items:flex-start; }
    .rep-table { font-size:11.5px; }
    .rep-table th, .rep-table td { padding:8px 6px; }
    .rep-summary-strip { flex-direction:column; }

    .rep-attendance-table thead th,
    .rep-attendance-table tbody td {
        padding: 10px 6px;
        font-size: 12px;
    }
    
    .rep-student-avatar {
        width: 32px;
        height: 32px;
        font-size: 13px;
    }
    
    .rep-student-info strong {
        font-size: 12.5px;
    }
    
    .rep-detail-summary {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .rep-detail-header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .rep-detail-modal-content { max-height: 95vh; }
    .rep-detail-modal-body { padding: 16px; }
}
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2><i class="fas fa-chart-line"></i> مركز التقارير</h2>
        <div class="header-right">
            <div class="profile">
                <i class="fas fa-user"></i>
                <span><?= h($_SESSION['username'] ?? '') ?></span>
            </div>
        </div>
    </header>

    <div class="rep-page-title">
        <i class="fas fa-chart-pie" style="font-size:22px;"></i>
        <h2>مركز التقارير الشامل</h2>
    </div>

    <!-- CATEGORY CARDS -->
    <div class="rep-cards" id="repCards">
        <div class="rep-card" data-category="students">
            <div class="rep-card-icon"><i class="fas fa-user-graduate"></i></div>
            <h4>📚 تقارير الطلاب</h4>
        </div>
        <div class="rep-card" data-category="attendance">
            <div class="rep-card-icon"><i class="fas fa-calendar-check"></i></div>
            <h4>📅 تقارير الحضور</h4>
        </div>
        <div class="rep-card" data-category="quran">
            <div class="rep-card-icon"><i class="fas fa-book-quran"></i></div>
            <h4>📖 تقارير التحفيظ</h4>
        </div>
        <div class="rep-card" data-category="exams">
            <div class="rep-card-icon"><i class="fas fa-file-pen"></i></div>
            <h4>📝 تقارير الامتحانات</h4>
        </div>
        <div class="rep-card" data-category="finance">
            <div class="rep-card-icon"><i class="fas fa-sack-dollar"></i></div>
            <h4>💰 التقارير المالية</h4>
        </div>
        <div class="rep-card" data-category="system">
            <div class="rep-card-icon"><i class="fas fa-gears"></i></div>
            <h4>⚙️ تقارير النظام</h4>
        </div>
    </div>

    <!-- GLOBAL FILTERS -->
    <div class="rep-filter-card" id="repFilterCard" style="display:none;">
        <div class="rep-filter-title"><i class="fas fa-filter"></i> فلاتر التقرير</div>
        <div class="rep-filter-grid">

            <div class="rep-field" id="fieldReportType" style="grid-column: span 2;">
                <label>نوع التقرير</label>
                <select id="reportType"></select>
            </div>

            <div class="rep-field" data-uses="dates">
                <label>من تاريخ</label>
                <input type="date" id="dateFrom" value="<?= h($date_from) ?>">
            </div>
            <div class="rep-field" data-uses="dates">
                <label>إلى تاريخ</label>
                <input type="date" id="dateTo" value="<?= h($date_to) ?>">
            </div>

            <div class="rep-field" data-uses="class">
                <label>الفصل</label>
                <select id="filterClass">
                    <option value="0">الكل</option>
                    <?php foreach ($classesList as $c): ?>
                    <option value="<?= h($c['id']) ?>"><?= h($c['class_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rep-field" data-uses="teacher">
                <label>المعلم</label>
                <select id="filterTeacher">
                    <option value="0">الكل</option>
                    <?php foreach ($teachersList as $t): ?>
                    <option value="<?= h($t['id']) ?>"><?= h($t['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rep-field" data-uses="student">
                <label>الطالب</label>
                <select id="filterStudent">
                    <option value="0">الكل</option>
                    <?php foreach ($studentsList as $s): ?>
                    <option value="<?= h($s['id']) ?>"><?= h($s['full_name']) ?> (<?= h($s['student_code']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rep-field" data-uses="search">
                <label>بحث</label>
                <input type="text" id="filterSearch" placeholder="اسم، كود، هاتف...">
            </div>

            <div class="rep-field">
                <button type="button" class="rep-generate-btn" id="generateBtn"><i class="fas fa-magnifying-glass-chart"></i> توليد التقرير</button>
            </div>
        </div>
    </div>

    <!-- RESULTS -->
    <div class="rep-result-card" id="repResultCard" style="display:none;">
        <div class="rep-result-header">
            <div class="rep-result-title" id="repResultTitle">النتائج</div>
            <div class="rep-toolbar">
                <button type="button" class="rep-tool-btn" id="btnPrint"><i class="fas fa-print"></i> طباعة</button>
                <button type="button" class="rep-tool-btn" id="btnExcel"><i class="fas fa-file-excel"></i> Excel</button>
                <button type="button" class="rep-tool-btn" id="btnPdf"><i class="fas fa-file-pdf"></i> PDF</button>
            </div>
        </div>
        <div id="repResultBody">
            <div class="rep-empty"><i class="fas fa-arrow-up"></i><p>اختر قسماً ونوع تقرير ثم اضغط "توليد التقرير"</p></div>
        </div>
    </div>

</div>

<!-- ATTENDANCE DETAIL MODAL -->
<div class="rep-detail-modal" id="attendanceDetailModal">
    <div class="rep-detail-modal-content">
        <div class="rep-detail-modal-header">
            <h3><i class="fas fa-clipboard-user"></i> تفاصيل الحضور</h3>
            <button type="button" class="rep-detail-modal-close" onclick="closeAttendanceDetail()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="rep-detail-modal-body" id="attendanceDetailBody">
            <div class="rep-loading"><i class="fas fa-spinner fa-spin"></i></div>
        </div>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
(function () {
    const REPORT_TYPES = {
        students: [
            ['total_students', 'إجمالي الطلاب'],
            ['active_students', 'الطلاب النشطون'],
            ['inactive_students', 'الطلاب غير النشطين'],
            ['by_class', 'الطلاب حسب الفصل'],
            ['transfers', 'تحويلات الطلاب'],
            ['parent_summary', 'ملخص أولياء الأمور'],
        ],
        attendance: [
            ['daily', 'الحضور اليومي'],
            ['weekly', 'الحضور الأسبوعي'],
            ['monthly', 'الحضور الشهري'],
            ['by_class', 'الحضور حسب الفصل'],
            ['by_teacher', 'الحضور حسب المعلم'],
            ['by_student', 'الحضور حسب الطالب'],
            ['morning', 'الفترة الصباحية'],
            ['breakfast', 'فترة الفطور'],
            ['afternoon', 'الفترة المسائية'],
            ['frequent_absent', 'الطلاب متكررو الغياب'],
            ['followup', 'تقرير المتابعة'],
        ],
        quran: [
            ['overview', 'نظرة عامة على التقدم'],
            ['top_students', 'الطلاب الأكثر تقدماً'],
            ['slow_progress', 'الطلاب بطيئو التقدم'],
        ],
        exams: [
            ['pending', 'امتحانات قيد الانتظار'],
            ['completed', 'امتحانات مكتملة'],
            ['student_results', 'نتائج طالب محدد'],
            ['by_teacher', 'النتائج حسب المعلم'],
            ['by_class', 'النتائج حسب الفصل'],
            ['history', 'سجل الامتحانات'],
            ['top_students', 'الطلاب الأوائل'],
            ['reexam', 'طلاب بحاجة لإعادة الامتحان'],
        ],
        finance: [
            ['daily_income', 'الدخل اليومي'],
            ['monthly_income', 'الدخل الشهري'],
            ['outstanding', 'أولياء الأمور المتأخرون'],
            ['payment_history', 'سجل المدفوعات'],
            ['expenses', 'المصروفات'],
            ['summary', 'الملخص المالي'],
        ],
        system: [
            ['general_stats', 'إحصائيات عامة'],
        ],
    };

    const FIELD_USAGE = {
        'students:total_students': ['class', 'search'], 'students:active_students': ['class', 'search'], 'students:inactive_students': ['class', 'search'],
        'students:by_class': [], 'students:transfers': ['dates'], 'students:parent_summary': ['search'],

        'attendance:daily': ['dates', 'class', 'student'], 'attendance:weekly': ['dates', 'class', 'student'], 'attendance:monthly': ['dates', 'class', 'student'],
        'attendance:morning': ['dates', 'class', 'student'], 'attendance:breakfast': ['dates', 'class', 'student'], 'attendance:afternoon': ['dates', 'class', 'student'],
        'attendance:by_class': ['dates'], 'attendance:by_teacher': ['dates'], 'attendance:by_student': ['dates', 'student'],
        'attendance:frequent_absent': ['dates'], 'attendance:followup': ['dates'],

        'quran:overview': ['class', 'student'], 'quran:top_students': [], 'quran:slow_progress': [],

        'exams:pending': ['dates', 'class'], 'exams:completed': ['dates', 'class'], 'exams:student_results': ['dates', 'student'],
        'exams:by_teacher': ['dates'], 'exams:by_class': ['dates'],
        'exams:history': ['dates', 'class', 'teacher', 'student'], 'exams:top_students': ['dates'], 'exams:reexam': ['dates', 'class', 'teacher', 'student'],

        'finance:daily_income': ['dates'], 'finance:monthly_income': ['dates'], 'finance:outstanding': [],
        'finance:payment_history': ['dates'], 'finance:expenses': ['dates', 'search'], 'finance:summary': ['dates'],

        'system:general_stats': [],
    };

    let currentCategory = '';
    let currentPage = 1;

    const repCards = document.getElementById('repCards');
    const filterCard = document.getElementById('repFilterCard');
    const resultCard = document.getElementById('repResultCard');
    const resultBody = document.getElementById('repResultBody');
    const resultTitle = document.getElementById('repResultTitle');
    const reportTypeSel = document.getElementById('reportType');

    repCards.addEventListener('click', function (e) {
        const card = e.target.closest('.rep-card');
        if (!card) return;
        document.querySelectorAll('.rep-card').forEach(c => c.classList.remove('active'));
        card.classList.add('active');
        currentCategory = card.dataset.category;
        populateReportTypes(currentCategory);
        filterCard.style.display = 'block';
        resultCard.style.display = 'none';
    });

    function populateReportTypes(category) {
        reportTypeSel.innerHTML = '';
        (REPORT_TYPES[category] || []).forEach(([val, label]) => {
            const opt = document.createElement('option');
            opt.value = val; opt.textContent = label;
            reportTypeSel.appendChild(opt);
        });
        toggleFields(currentCategory + ':' + reportTypeSel.value);
    }

    reportTypeSel.addEventListener('change', () => toggleFields(currentCategory + ':' + reportTypeSel.value));

    function toggleFields(scopedKey) {
        const uses = FIELD_USAGE[scopedKey] || [];
        document.querySelectorAll('.rep-field[data-uses]').forEach(f => {
            f.style.display = uses.includes(f.dataset.uses) ? '' : 'none';
        });
    }

    function buildQuery(page) {
        const params = new URLSearchParams();
        params.set('ajax', '1');
        params.set('category', currentCategory);
        params.set('report_type', reportTypeSel.value);
        params.set('page', page || 1);
        params.set('date_from', document.getElementById('dateFrom').value);
        params.set('date_to', document.getElementById('dateTo').value);
        params.set('class_id', document.getElementById('filterClass').value);
        params.set('teacher_id', document.getElementById('filterTeacher').value);
        params.set('student_id', document.getElementById('filterStudent').value);
        params.set('q', document.getElementById('filterSearch').value);
        return params.toString();
    }

    function generateReport(page) {
        currentPage = page || 1;
        resultCard.style.display = 'block';
        resultBody.innerHTML = '<div class="rep-loading"><i class="fas fa-spinner fa-spin"></i></div>';
        const selectedLabel = reportTypeSel.options[reportTypeSel.selectedIndex]
            ? reportTypeSel.options[reportTypeSel.selectedIndex].text : 'النتائج';
        resultTitle.textContent = selectedLabel;

        fetch('reports.php?' + buildQuery(currentPage))
            .then(r => r.text())
            .then(html => { resultBody.innerHTML = html; })
            .catch(() => { resultBody.innerHTML = '<div class="rep-empty rep-error"><i class="fas fa-triangle-exclamation"></i><p>تعذر تحميل التقرير، حاول مرة أخرى.</p></div>'; });
    }

    document.getElementById('generateBtn').addEventListener('click', () => generateReport(1));

    resultBody.addEventListener('click', function (e) {
        const btn = e.target.closest('.rep-page-btn');
        if (!btn || btn.disabled) return;
        generateReport(parseInt(btn.dataset.page, 10));
    });

    /* ---- PRINT ---- */
    document.getElementById('btnPrint').addEventListener('click', () => window.print());

    /* ---- EXPORT EXCEL (CSV) ---- */
    document.getElementById('btnExcel').addEventListener('click', function () {
        const table = resultBody.querySelector('table');
        if (!table) { alert('لا يوجد جدول لتصديره'); return; }
        let csv = [];
        table.querySelectorAll('tr').forEach(row => {
            const cols = Array.from(row.querySelectorAll('th,td')).map(cell => '"' + cell.innerText.replace(/"/g, '""') + '"');
            csv.push(cols.join(','));
        });
        const blob = new Blob(["\uFEFF" + csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'report_' + (reportTypeSel.value || 'export') + '.csv';
        link.click();
    });

    /* ---- EXPORT PDF ---- */
    document.getElementById('btnPdf').addEventListener('click', function () {
        const table = resultBody.querySelector('table');
        if (!table) { alert('لا يوجد جدول لتصديره'); return; }
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF({ orientation: 'landscape' });
        doc.autoTable({ html: table, styles: { font: 'helvetica', halign: 'right' } });
        doc.save('report_' + (reportTypeSel.value || 'export') + '.pdf');
    });

    /* ================= ATTENDANCE DETAIL MODAL ================= */
    window.showAttendanceDetail = function (studentId, studentName) {
        const modal = document.getElementById('attendanceDetailModal');
        const body = document.getElementById('attendanceDetailBody');
        body.innerHTML = '<div class="rep-loading"><i class="fas fa-spinner fa-spin"></i></div>';
        modal.classList.add('show');

        const params = new URLSearchParams();
        params.set('attendance_detail', '1');
        params.set('student_id', studentId);
        params.set('date_from', document.getElementById('dateFrom').value);
        params.set('date_to', document.getElementById('dateTo').value);

        fetch('reports.php?' + params.toString())
            .then(r => r.text())
            .then(html => { body.innerHTML = html; })
            .catch(() => {
                body.innerHTML = '<div class="rep-empty rep-error"><i class="fas fa-triangle-exclamation"></i><p>تعذر تحميل التفاصيل</p></div>';
            });
    };

    window.closeAttendanceDetail = function () {
        document.getElementById('attendanceDetailModal').classList.remove('show');
    };

    // Close modal on ESC key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAttendanceDetail();
    });

    // Close modal on backdrop click
    document.getElementById('attendanceDetailModal').addEventListener('click', function (e) {
        if (e.target === this) closeAttendanceDetail();
    });
})();
</script>

</body>
</html>