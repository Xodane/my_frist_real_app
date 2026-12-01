<?php
/**
 * includes/report_functions.php
 * Core functions for the Reports Module
 */

/**
 * Get student attendance statistics
 */
function getStudentAttendanceStats(PDO $conn, int $student_id, string $start_date = null, string $end_date = null): array {
    $default = [
        'total' => 0,
        'present' => 0,
        'absent' => 0,
        'late' => 0,
        'percentage' => 0.0
    ];

    try {
        $sql = "
            SELECT 
                COUNT(*) as total_days,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late
            FROM attendance
            WHERE student_id = ?
        ";
        $params = [$student_id];

        if ($start_date) {
            $sql .= " AND attendance_date >= ?";
            $params[] = $start_date;
        }
        if ($end_date) {
            $sql .= " AND attendance_date <= ?";
            $params[] = $end_date;
        }

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$result) {
            return $default;
        }

        $total_days = (int)($result['total_days'] ?? 0);
        $present = (int)($result['present'] ?? 0);

        return [
            'total' => $total_days,
            'present' => $present,
            'absent' => (int)($result['absent'] ?? 0),
            'late' => (int)($result['late'] ?? 0),
            'percentage' => $total_days > 0 ? round(($present / $total_days) * 100, 1) : 0.0
        ];
    } catch (PDOException $e) {
        error_log("Error in getStudentAttendanceStats: " . $e->getMessage());
        return $default;
    }
}


/**
 * Get student exam statistics
 */
function getStudentExamStats(PDO $conn, int $student_id): array {
    $default = [
        'total' => 0,
        'passed' => 0,
        'failed' => 0,
        'repeat' => 0,
        'latest' => null
    ];

    try {
        // Officially completed results (all required committee members finished)
        $stmt = $conn->prepare("
            SELECT sa.id AS result_id, s.full_name AS student_name, c.class_name, et.name AS template_name,
                   ROUND(AVG(ee.final_individual_score) / NULLIF((100 + CASE WHEN COALESCE(et.has_husnul_adaa, 0) = 1 THEN COALESCE(et.husnul_adaa_max_score, 0) ELSE 0 END), 0) * 100, 2) AS percentage,
                   sa.completed_at AS created_at, DATE(sa.completed_at) AS exam_date
            FROM exam_student_attempts sa
            INNER JOIN students s ON s.id = sa.student_id
            INNER JOIN exam_sessions es ON es.id = sa.exam_session_id
            LEFT JOIN classes c ON c.id = es.class_id
            LEFT JOIN exam_templates et ON et.id = es.exam_template_id
            INNER JOIN exam_evaluations ee ON ee.student_attempt_id = sa.id AND ee.status = 'completed'
            WHERE sa.student_id = ? AND sa.status = 'completed'
            GROUP BY sa.id, s.full_name, c.class_name, et.name, sa.completed_at, es.required_lajna_count, et.has_husnul_adaa, et.husnul_adaa_max_score
            HAVING COUNT(ee.id) >= es.required_lajna_count
            ORDER BY sa.completed_at DESC
        ");
        $stmt->execute([$student_id]);
        $all = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $passed = 0; $failed = 0;
        foreach ($all as $row) { if ((float)$row['percentage'] >= 50) $passed++; else $failed++; }
        $latest = $all[0] ?? null;
        if ($latest) {
            $latest['decision'] = ((float)$latest['percentage'] >= 50) ? 'passed' : 'failed';
            $latest['grade'] = '';
        }
        $result = ['total' => count($all), 'passed' => $passed, 'failed' => $failed, 'repeat' => 0];

        return [
            'total' => (int)($result['total'] ?? 0),
            'passed' => (int)($result['passed'] ?? 0),
            'failed' => (int)($result['failed'] ?? 0),
            'repeat' => (int)($result['repeat'] ?? 0),
            'latest' => $latest
        ];
    } catch (PDOException $e) {
        error_log("Error in getStudentExamStats: " . $e->getMessage());
        return $default;
    }
}


/**
 * Get class attendance statistics
 */
function getClassAttendanceStats(PDO $conn, int $class_id, string $period = 'monthly'): array {
    $default = [
        'total' => 0,
        'present' => 0,
        'absent' => 0,
        'late' => 0,
        'percentage' => 0.0
    ];

    try {
        $date_condition = '';
        if ($period === 'today') {
            $date_condition = "AND sa.attendance_date = CURDATE()";
        } elseif ($period === 'weekly') {
            $date_condition = "AND sa.attendance_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
        } elseif ($period === 'monthly') {
            $date_condition = "AND sa.attendance_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        }

        $stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN sa.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN sa.status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN sa.status = 'late' THEN 1 ELSE 0 END) as late
            FROM attendance sa
            JOIN students s ON s.id = sa.student_id
            WHERE s.class_id = ?
            {$date_condition}
        ");
        $stmt->execute([$class_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$result) {
            return $default;
        }

        $total = (int)($result['total'] ?? 0);
        $present = (int)($result['present'] ?? 0);

        return [
            'total' => $total,
            'present' => $present,
            'absent' => (int)($result['absent'] ?? 0),
            'late' => (int)($result['late'] ?? 0),
            'percentage' => $total > 0 ? round(($present / $total) * 100, 1) : 0.0
        ];
    } catch (PDOException $e) {
        error_log("Error in getClassAttendanceStats: " . $e->getMessage());
        return $default;
    }
}


/**
 * Get class exam statistics
 */
function getClassExamStats(PDO $conn, int $class_id): array {
    $default = [
        'total' => 0,
        'avg_score' => 0.0,
        'max_score' => 0.0,
        'min_score' => 0.0,
        'passed' => 0,
        'failed' => 0,
        'repeat' => 0
    ];

    try {
        $stmt = $conn->prepare("
            SELECT COUNT(*) AS total, AVG(x.score) AS avg_score, MAX(x.score) AS max_score, MIN(x.score) AS min_score,
                   SUM(CASE WHEN x.score >= 50 THEN 1 ELSE 0 END) AS passed,
                   SUM(CASE WHEN x.score < 50 THEN 1 ELSE 0 END) AS failed,
                   0 AS `repeat`
            FROM (
                SELECT AVG(ee.final_individual_score) AS score
                FROM exam_student_attempts sa
                INNER JOIN students s ON s.id = sa.student_id
                INNER JOIN exam_sessions es ON es.id = sa.exam_session_id
                INNER JOIN exam_evaluations ee ON ee.student_attempt_id = sa.id AND ee.status = 'completed'
                WHERE s.class_id = ? AND sa.status = 'completed'
                GROUP BY sa.id, es.required_lajna_count
                HAVING COUNT(ee.id) >= es.required_lajna_count
            ) x
        ");
        $stmt->execute([$class_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$result || $result['total'] == 0) {
            return $default;
        }

        return [
            'total' => (int)$result['total'],
            'avg_score' => round((float)($result['avg_score'] ?? 0), 1),
            'max_score' => round((float)($result['max_score'] ?? 0), 1),
            'min_score' => round((float)($result['min_score'] ?? 0), 1),
            'passed' => (int)($result['passed'] ?? 0),
            'failed' => (int)($result['failed'] ?? 0),
            'repeat' => (int)($result['repeat'] ?? 0)
        ];
    } catch (PDOException $e) {
        error_log("Error in getClassExamStats: " . $e->getMessage());
        return $default;
    }
}


/**
 * Get class Quran progress summary
 */
function getClassQuranSummary(PDO $conn, int $class_id): array {
    $default = [
        'total_students' => 0,
        'total_completed_juz' => 0,
        'avg_completed_juz' => 0.0,
        'max_completed_juz' => 0
    ];

    try {
        $stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total_students,
                SUM(p.completed_juz) as total_completed_juz,
                AVG(p.completed_juz) as avg_completed_juz,
                MAX(p.completed_juz) as max_completed_juz
            FROM quran_current_progress p
            JOIN students s ON s.id = p.student_id
            WHERE s.class_id = ?
        ");
        $stmt->execute([$class_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$result || $result['total_students'] == 0) {
            return $default;
        }

        return [
            'total_students' => (int)$result['total_students'],
            'total_completed_juz' => (int)($result['total_completed_juz'] ?? 0),
            'avg_completed_juz' => round((float)($result['avg_completed_juz'] ?? 0), 1),
            'max_completed_juz' => (int)($result['max_completed_juz'] ?? 0)
        ];
    } catch (PDOException $e) {
        error_log("Error in getClassQuranSummary: " . $e->getMessage());
        return $default;
    }
}


/**
 * Get top students by attendance
 */
function getTopAttendanceStudents(PDO $conn, ?int $class_id = null, int $limit = 10): array {
    try {
        $limit = max(1, $limit);

        // Fixed GROUP BY to follow standard SQL guidelines
        $sql = "
            SELECT
                s.id,
                s.full_name,
                COUNT(*) AS total_days,
                SUM(CASE WHEN sa.status='present' THEN 1 ELSE 0 END) AS present,
                ROUND(
                    (SUM(CASE WHEN sa.status='present' THEN 1 ELSE 0 END) / COUNT(*)) * 100,
                    1
                ) AS attendance_percentage
            FROM attendance sa
            INNER JOIN students s ON s.id = sa.student_id
            WHERE 1=1
        ";

        $params = [];

        if ($class_id !== null) {
            $sql .= " AND s.class_id = ?";
            $params[] = $class_id;
        }

        $sql .= "
            GROUP BY s.id, s.full_name
            HAVING COUNT(*) > 5
            ORDER BY attendance_percentage DESC
            LIMIT " . (int)$limit;

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        error_log("Error in getTopAttendanceStudents: " . $e->getMessage());
        return [];
    }
}


/**
 * Get absent students for follow-up
 */
function getAbsentStudents(PDO $conn, array $filters = []): array {
    try {
        $sql = "
            SELECT 
                s.id,
                s.full_name as student_name,
                c.class_name,
                COUNT(sa.id) as days_absent,
                MAX(sa.attendance_date) as last_absent_date,
                GROUP_CONCAT(
                    DISTINCT DATE_FORMAT(sa.attendance_date, '%Y-%m-%d') 
                    ORDER BY sa.attendance_date DESC SEPARATOR ', '
                ) as absent_dates
            FROM attendance sa
            JOIN students s ON s.id = sa.student_id
            JOIN classes c ON c.id = s.class_id
            WHERE sa.status = 'absent'
        ";
        $params = [];

        if (!empty($filters['class_id'])) {
            $sql .= " AND s.class_id = ?";
            $params[] = $filters['class_id'];
        }

        if (!empty($filters['date_from']) && !empty($filters['date_to'])) {
            $sql .= " AND sa.attendance_date BETWEEN ? AND ?";
            $params[] = $filters['date_from'];
            $params[] = $filters['date_to'];
        } elseif (!empty($filters['date_from'])) {
            $sql .= " AND sa.attendance_date >= ?";
            $params[] = $filters['date_from'];
        } elseif (!empty($filters['date_to'])) {
            $sql .= " AND sa.attendance_date <= ?";
            $params[] = $filters['date_to'];
        }

        $sql .= " GROUP BY s.id, s.full_name, c.class_name, h.name
                  HAVING days_absent >= ?
                  ORDER BY days_absent DESC";
        
        $params[] = isset($filters['min_absences']) ? (int)$filters['min_absences'] : 1;

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        error_log("Error in getAbsentStudents: " . $e->getMessage());
        return [];
    }
}


/**
 * Get student transfer history
 */
function getStudentTransferHistory(PDO $conn, int $student_id): array {
    try {
        $stmt = $conn->prepare("
            SELECT * FROM student_transfers 
            WHERE student_id = ? 
            ORDER BY transfer_date DESC
        ");
        $stmt->execute([$student_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        error_log("Error in getStudentTransferHistory: " . $e->getMessage());
        return [];
    }
}


/**
 * Get system statistics
 */
function getSystemStats(PDO $conn): array {
    $default = [
        'students' => ['total' => 0, 'active' => 0, 'inactive' => 0, 'male' => 0, 'female' => 0],
        'teachers' => 0,
        'classes' => 0,
        'monthly_registrations' => 0
    ];

    try {
        // Students
        $stmt = $conn->query("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive,
                SUM(CASE WHEN gender = 'Male' THEN 1 ELSE 0 END) as male,
                SUM(CASE WHEN gender = 'Female' THEN 1 ELSE 0 END) as female
            FROM students
        ");
        $students_raw = $stmt->fetch(PDO::FETCH_ASSOC);
        $students = [
            'total' => (int)($students_raw['total'] ?? 0),
            'active' => (int)($students_raw['active'] ?? 0),
            'inactive' => (int)($students_raw['inactive'] ?? 0),
            'male' => (int)($students_raw['male'] ?? 0),
            'female' => (int)($students_raw['female'] ?? 0)
        ];

        // Teachers (users table with role = teacher)
        $stmt = $conn->query("
            SELECT COUNT(*) as total 
            FROM users 
            WHERE role = 'teacher' AND status = 'active'
        ");
        $teachers = $stmt->fetch(PDO::FETCH_ASSOC);

        // Classes
        $stmt = $conn->query("SELECT COUNT(*) as total FROM classes WHERE status = 'active'");
        $classes = $stmt->fetch(PDO::FETCH_ASSOC);

        // Monthly registrations (last 30 days)
        $stmt = $conn->query("
            SELECT COUNT(*) as total 
            FROM students 
            WHERE registration_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ");
        $monthly_registrations = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'students' => $students,
            'teachers' => (int)($teachers['total'] ?? 0),
            'classes' => (int)($classes['total'] ?? 0),
            'monthly_registrations' => (int)($monthly_registrations['total'] ?? 0)
        ];
    } catch (PDOException $e) {
        error_log("Error in getSystemStats: " . $e->getMessage());
        return $default;
    }
}


/**
 * Get monthly attendance trend
 */
function getMonthlyAttendanceTrend(PDO $conn, int $class_id = null, int $months = 6): array {
    try {
        $months = max(1, $months);
        
        $sql = "
            SELECT 
                DATE_FORMAT(sa.attendance_date, '%Y-%m') as month,
                COUNT(*) as total,
                SUM(CASE WHEN sa.status = 'present' THEN 1 ELSE 0 END) as present,
                ROUND((SUM(CASE WHEN sa.status = 'present' THEN 1 ELSE 0 END) / COUNT(*)) * 100, 1) as percentage
            FROM attendance sa
            JOIN students s ON s.id = sa.student_id
            WHERE sa.attendance_date >= DATE_SUB(CURDATE(), INTERVAL ? MONTH)
        ";
        $params = [$months];

        if ($class_id) {
            $sql .= " AND s.class_id = ?";
            $params[] = $class_id;
        }

        $sql .= " GROUP BY DATE_FORMAT(sa.attendance_date, '%Y-%m')
                  ORDER BY month ASC";

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        error_log("Error in getMonthlyAttendanceTrend: " . $e->getMessage());
        return [];
    }
}


/**
 * Get Quran progress ranking
 */
function getSurahsArray(PDO $conn, int $class_id = null, int $limit = 10): array {
    try {
        $limit = max(1, $limit);

        $sql = "
            SELECT 
                s.id,
                s.full_name,
                p.completed_juz,
                p.current_surah,
                p.current_ayah,
                p.last_updated_at
            FROM quran_current_progress p
            JOIN students s ON s.id = p.student_id
            WHERE s.status = 'active'
        ";
        $params = [];

        if ($class_id) {
            $sql .= " AND s.class_id = ?";
            $params[] = $class_id;
        }

        $sql .= " ORDER BY p.completed_juz DESC, p.current_surah DESC
                  LIMIT " . (int)$limit;

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        error_log("Error in getQuranRanking: " . $e->getMessage());
        return [];
    }
}


/**
 * Export data to CSV
 */
function exportToCSV(array $data, string $filename): void {
    // Clean target filename to protect headers
    $filename = basename(str_replace(['"', "'", "\n", "\r"], '', $filename));

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');

    $output = fopen('php://output', 'w');
    if ($output && !empty($data)) {
        fputcsv($output, array_keys(reset($data)));
        foreach ($data as $row) {
            fputcsv($output, (array)$row);
        }
        fclose($output);
    }
    exit();
}


/**
 * Get filter options for reports
 */
function getReportFilterOptions(PDO $conn): array {
    $options = [
        'classes' => [],
        'teachers' => [],
        'exam_types' => [
            'monthly' => 'امتحان شهري',
            'weekly' => 'امتحان أسبوعي',
            'juz' => 'امتحان جزء',
            'final' => 'امتحان نهائي',
            'quarterly' => 'امتحان ربع سنوي',
            'half_yearly' => 'امتحان نصف سنوي'
        ]
    ];

    try {
        // Classes
        $stmt = $conn->query("SELECT id, class_name FROM classes WHERE status = 'active' ORDER BY class_name");
        $options['classes'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Teachers 
        $stmt = $conn->query("
            SELECT id, full_name 
            FROM users 
            WHERE role = 'teacher' AND status = 'active'
            ORDER BY full_name
        ");
        $options['teachers'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    } catch (PDOException $e) {
        error_log("Error in getReportFilterOptions: " . $e->getMessage());
    }

    return $options;
}