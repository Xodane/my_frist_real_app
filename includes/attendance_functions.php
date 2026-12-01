<?php
/**
 * includes/attendance_functions.php
 * ---------------------------------------------------------------------
 * Reusable Attendance Module logic — shared by admin/ and teacher/ pages.
 * Include this AFTER ../includes/auth.php and ../db.php.
 */

/** The only 3 valid daily sessions, with their fixed display times. */
function attendanceSessions(): array
{
    return [
        'morning'   => ['label' => 'الفترة الصباحية', 'time' => '06:30 صباحاً'],
        'breakfast' => ['label' => 'فترة الإفطار (الضحى)', 'time' => '10:00 صباحاً'],
        'afternoon' => ['label' => 'الفترة المسائية', 'time' => '02:00 مساءً'],
    ];
}

/** The only 4 valid attendance statuses, with Arabic labels + badge colors. */
function attendanceStatuses(): array
{
    return [
        'present' => ['label' => 'حاضر',  'badge' => 'badge-present'],
        'absent'  => ['label' => 'غائب',  'badge' => 'badge-absent'],
        'late'    => ['label' => 'متأخر', 'badge' => 'badge-late'],
        'excused' => ['label' => 'مستأذن', 'badge' => 'badge-excused'],
    ];
}

/** Follow-up statuses, in workflow order, with Arabic labels + badge colors. */
function followupStatuses(): array
{
    return [
        'pending'         => ['label' => 'قيد الانتظار',        'badge' => 'badge-pending'],
        'called_parent'   => ['label' => 'تم الاتصال بولي الأمر', 'badge' => 'badge-called'],
        'reason_received' => ['label' => 'تم استلام السبب',      'badge' => 'badge-reason'],
        'resolved'        => ['label' => 'تم الحل',              'badge' => 'badge-resolved'],
    ];
}

/**
 * Given a preset plan_type, return the 3 session flags it maps to.
 * Returns null for 'custom' — caller must use the submitted checkbox values.
 */
function planFlagsFromType(string $planType): ?array
{
    switch ($planType) {
        case 'full_day':
            return ['expected_morning' => 1, 'expected_breakfast' => 1, 'expected_afternoon' => 1];
        case 'morning_only':
            // Per spec: Morning Only = Morning + Breakfast
            return ['expected_morning' => 1, 'expected_breakfast' => 1, 'expected_afternoon' => 0];
        case 'afternoon_only':
            return ['expected_morning' => 0, 'expected_breakfast' => 0, 'expected_afternoon' => 1];
        case 'custom':
            return null;
        default:
            return ['expected_morning' => 1, 'expected_breakfast' => 1, 'expected_afternoon' => 1];
    }
}

/**
 * Get every student in a class who is expected in the given session,
 * per their Attendance Schedule (Plan). Students with no plan row yet
 * default to Full Day (expected in every session).
 * Also returns each student's saved attendance status for the given
 * date/session, if one already exists (for pre-filling the form).
 */
function getEligibleStudentsForSession(PDO $conn, int $class_id, string $session, string $date): array
{
    $sessionCol = 'expected_' . $session; // expected_morning | expected_breakfast | expected_afternoon

    $sql = "
        SELECT
            s.id, s.full_name,
            COALESCE(p.$sessionCol, 1) AS is_expected,
            a.status AS existing_status
        FROM students s
        LEFT JOIN student_attendance_plans p ON p.student_id = s.id
        LEFT JOIN attendance a
            ON a.student_id = s.id AND a.attendance_date = ? AND a.session = ?
        WHERE s.class_id = ?
        HAVING is_expected = 1
        ORDER BY s.full_name ASC
    ";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$date, $session, $class_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Save (insert or update) one student's attendance record for a
 * given date/session, and keep the Follow-up Center in sync:
 *   - status = absent  → create a 'pending' follow-up if one doesn't exist
 *   - status != absent → remove an untouched 'pending' follow-up, if any
 * Returns the attendance record's id.
 */
function saveAttendanceRecord(
    PDO $conn,
    int $student_id,
    int $class_id,
    string $date,
    string $session,
    string $status,
    int $recorded_by
): int {
    $stmt = $conn->prepare("
        INSERT INTO attendance (student_id, class_id, attendance_date, session, status, recorded_by)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by)
    ");
    $stmt->execute([$student_id, $class_id, $date, $session, $status, $recorded_by]);

    $stmt = $conn->prepare("
        SELECT id FROM attendance WHERE student_id = ? AND attendance_date = ? AND session = ?
    ");
    $stmt->execute([$student_id, $date, $session]);
    $attendance_id = (int) $stmt->fetchColumn();

    if ($status === 'absent') {
        $check = $conn->prepare("SELECT id FROM attendance_followups WHERE attendance_id = ?");
        $check->execute([$attendance_id]);
        if (!$check->fetch()) {
            $conn->prepare("
                INSERT INTO attendance_followups (attendance_id, student_id, status)
                VALUES (?, ?, 'pending')
            ")->execute([$attendance_id, $student_id]);
        }
    } else {
        // The teacher changed their mind — remove the follow-up ONLY if the
        // administrator hasn't started acting on it yet.
        $conn->prepare("
            DELETE FROM attendance_followups WHERE attendance_id = ? AND status = 'pending'
        ")->execute([$attendance_id]);
    }

    return $attendance_id;
}