<?php
// =========================================
// Exam Module Functions — Alkhalil System
// Session + Committee (Lajna) evaluation workflow.
// Ported from the standalone alkhalil_exam_management app and merged
// into the main alkhalil_system database/layout.
// =========================================

// ---------------------------------------------------------------------------
// TEMPLATES
// ---------------------------------------------------------------------------

function examGetTemplates(PDO $conn, bool $activeOnly = false): array {
    $sql = "SELECT t.*,
                   (SELECT COUNT(*) FROM exam_template_items WHERE exam_template_id = t.id) AS items_count,
                   (SELECT COUNT(*) FROM exam_sessions WHERE exam_template_id = t.id) AS used_count
            FROM exam_templates t";
    if ($activeOnly) $sql .= " WHERE t.status = 'active'";
    $sql .= " ORDER BY t.id DESC";
    return $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function examGetTemplate(PDO $conn, int $id): ?array {
    $stmt = $conn->prepare("SELECT * FROM exam_templates WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function examGetTemplateItems(PDO $conn, int $templateId): array {
    $stmt = $conn->prepare("SELECT * FROM exam_template_items WHERE exam_template_id = ? ORDER BY sort_order ASC, id ASC");
    $stmt->execute([$templateId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Create or update a template + its items in one call.
 * $items = list of ['name' => .., 'deduction_per_mistake' => ..]
 * Returns template id on success, false on failure.
 */
function examSaveTemplate(PDO $conn, ?int $id, string $name, bool $hasHusnulAdaa, float $husnulMax, array $items) {
    try {
        $conn->beginTransaction();

        if ($id) {
            $stmt = $conn->prepare("UPDATE exam_templates SET name=?, has_husnul_adaa=?, husnul_adaa_max_score=? WHERE id=?");
            $stmt->execute([$name, $hasHusnulAdaa ? 1 : 0, $husnulMax, $id]);
            $templateId = $id;
            $conn->prepare("DELETE FROM exam_template_items WHERE exam_template_id = ?")->execute([$templateId]);
        } else {
            $stmt = $conn->prepare("INSERT INTO exam_templates (name, has_husnul_adaa, husnul_adaa_max_score) VALUES (?,?,?)");
            $stmt->execute([$name, $hasHusnulAdaa ? 1 : 0, $husnulMax]);
            $templateId = (int)$conn->lastInsertId();
        }

        $stmtItem = $conn->prepare("INSERT INTO exam_template_items (exam_template_id, name, deduction_per_mistake, sort_order) VALUES (?,?,?,?)");
        $order = 1;
        foreach ($items as $item) {
            $itemName = trim($item['name'] ?? '');
            if ($itemName === '') continue;
            $deduction = (float)($item['deduction_per_mistake'] ?? 1);
            $stmtItem->execute([$templateId, $itemName, $deduction, $order]);
            $order++;
        }

        $conn->commit();
        return $templateId;
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('examSaveTemplate: ' . $e->getMessage());
        return false;
    }
}

function examSetTemplateStatus(PDO $conn, int $id, string $status): bool {
    $stmt = $conn->prepare("UPDATE exam_templates SET status = ? WHERE id = ?");
    return $stmt->execute([$status, $id]);
}

/**
 * Returns true on success, or an error message string on failure.
 */
function examDeleteTemplate(PDO $conn, int $id) {
    $usedCount = (int)$conn->query("SELECT COUNT(*) FROM exam_sessions WHERE exam_template_id = $id")->fetchColumn();
    if ($usedCount > 0) {
        return "لا يمكن حذف هذا القالب لأنه مستخدم في جلسات امتحان موجودة.";
    }
    $stmt = $conn->prepare("DELETE FROM exam_templates WHERE id = ?");
    return $stmt->execute([$id]);
}

// ---------------------------------------------------------------------------
// SESSIONS
// ---------------------------------------------------------------------------

function examGetSessions(PDO $conn, string $search = '', ?int $classId = null): array {
    $sql = "SELECT es.*, c.class_name, et.name AS template_name, u.full_name AS creator_name,
                   COUNT(sea.id) AS total_students,
                   SUM(CASE WHEN sea.status != 'unprepared' THEN 1 ELSE 0 END) AS prepared_students,
                   SUM(CASE WHEN sea.status = 'completed' THEN 1 ELSE 0 END) AS completed_students
            FROM exam_sessions es
            JOIN classes c ON es.class_id = c.id
            JOIN exam_templates et ON es.exam_template_id = et.id
            JOIN users u ON es.created_by = u.id
            LEFT JOIN student_exam_assignments sea ON es.id = sea.exam_session_id
            WHERE 1=1";
    $params = [];
    if ($classId) {
        $sql .= " AND es.class_id = ?";
        $params[] = $classId;
    }
    if ($search !== '') {
        $sql .= " AND (c.class_name LIKE ? OR et.name LIKE ?)";
        $params[] = "%$search%"; $params[] = "%$search%";
    }
    $sql .= " GROUP BY es.id ORDER BY es.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function examGetSession(PDO $conn, int $id): ?array {
    $stmt = $conn->prepare("SELECT es.*, c.class_name, et.name AS template_name, u.full_name AS creator_name
            FROM exam_sessions es
            JOIN classes c ON es.class_id = c.id
            JOIN exam_templates et ON es.exam_template_id = et.id
            JOIN users u ON es.created_by = u.id
            WHERE es.id = ? LIMIT 1");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function examCreateSession(PDO $conn, int $classId, int $templateId, int $requiredLajna, int $createdBy) {
    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("INSERT INTO exam_sessions (class_id, exam_template_id, required_lajna_count, created_by) VALUES (?,?,?,?)");
        $stmt->execute([$classId, $templateId, max(1, $requiredLajna), $createdBy]);
        $sessionId = (int)$conn->lastInsertId();

        $students = $conn->prepare("SELECT id FROM students WHERE class_id = ? AND status = 'active'");
        $students->execute([$classId]);
        $rows = $students->fetchAll(PDO::FETCH_ASSOC);

        $assign = $conn->prepare("INSERT INTO student_exam_assignments (exam_session_id, student_id, status) VALUES (?,?,'unprepared')");
        foreach ($rows as $r) {
            $assign->execute([$sessionId, $r['id']]);
        }

        $conn->commit();
        return $sessionId;
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('examCreateSession: ' . $e->getMessage());
        return false;
    }
}

function examCloseSession(PDO $conn, int $id): bool {
    return $conn->prepare("UPDATE exam_sessions SET status = 'closed' WHERE id = ?")->execute([$id]);
}

function examDeleteSession(PDO $conn, int $id): bool {
    return $conn->prepare("DELETE FROM exam_sessions WHERE id = ?")->execute([$id]);
}

// ---------------------------------------------------------------------------
// STUDENT ASSIGNMENTS / QUEUE
// ---------------------------------------------------------------------------

function examGetAssignments(PDO $conn, int $sessionId): array {
    $stmt = $conn->prepare("SELECT a.*, s.full_name, s.student_code
            FROM student_exam_assignments a
            JOIN students s ON a.student_id = s.id
            WHERE a.exam_session_id = ?
            ORDER BY a.queue_position IS NULL, a.queue_position ASC, s.full_name ASC");
    $stmt->execute([$sessionId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function examGetAssignment(PDO $conn, int $id): ?array {
    $stmt = $conn->prepare("SELECT a.*, s.full_name, s.student_code, c.class_name
            FROM student_exam_assignments a
            JOIN students s ON a.student_id = s.id
            JOIN exam_sessions es ON a.exam_session_id = es.id
            JOIN classes c ON es.class_id = c.id
            WHERE a.id = ? LIMIT 1");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Set the memorization range for a student and move them into the waiting queue. */
function examUpdateAssignmentRange(PDO $conn, int $id, string $startRange, string $endRange): bool {
    $startRange = trim($startRange);
    $endRange = trim($endRange);
    $status = ($startRange !== '' && $endRange !== '') ? 'waiting' : 'unprepared';

    $stmt = $conn->prepare("SELECT queue_position, exam_session_id FROM student_exam_assignments WHERE id = ?");
    $stmt->execute([$id]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$current) return false;

    $queuePosition = $current['queue_position'];
    if ($status === 'waiting' && empty($queuePosition)) {
        $max = $conn->prepare("SELECT COALESCE(MAX(queue_position),0)+1 AS next_pos FROM student_exam_assignments WHERE exam_session_id = ?");
        $max->execute([$current['exam_session_id']]);
        $queuePosition = $max->fetch(PDO::FETCH_ASSOC)['next_pos'];
    } elseif ($status === 'unprepared') {
        $queuePosition = null;
    }

    $stmt = $conn->prepare("UPDATE student_exam_assignments SET start_range=?, end_range=?, status=?, queue_position=? WHERE id=?");
    return $stmt->execute([$startRange, $endRange, $status, $queuePosition, $id]);
}

function examGetNextWaitingAssignment(PDO $conn, int $sessionId): ?array {
    $stmt = $conn->prepare("SELECT sea.*, s.full_name
            FROM student_exam_assignments sea
            JOIN students s ON sea.student_id = s.id
            WHERE sea.exam_session_id = ? AND sea.status = 'waiting'
            ORDER BY sea.queue_position ASC, sea.id ASC LIMIT 1");
    $stmt->execute([$sessionId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// ---------------------------------------------------------------------------
// ATTEMPTS
// ---------------------------------------------------------------------------

function examGetOrCreateAttempt(PDO $conn, int $sessionId, int $assignmentId, int $studentId): ?array {
    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("SELECT * FROM exam_student_attempts WHERE assignment_id = ? LIMIT 1 FOR UPDATE");
        $stmt->execute([$assignmentId]);
        $attempt = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$attempt) {
            $ins = $conn->prepare("INSERT INTO exam_student_attempts (exam_session_id, student_id, assignment_id, status) VALUES (?,?,?,'in_exam')");
            $ins->execute([$sessionId, $studentId, $assignmentId]);
            $attemptId = (int)$conn->lastInsertId();

            $conn->prepare("UPDATE student_exam_assignments SET status='in_exam' WHERE id=?")->execute([$assignmentId]);

            $stmt = $conn->prepare("SELECT * FROM exam_student_attempts WHERE id = ?");
            $stmt->execute([$attemptId]);
            $attempt = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        $conn->commit();
        return $attempt ?: null;
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('examGetOrCreateAttempt: ' . $e->getMessage());
        return null;
    }
}

function examGetAttemptDetails(PDO $conn, int $id): ?array {
    $stmt = $conn->prepare("SELECT ea.*, s.full_name, s.student_code, c.class_name,
                   et.name AS template_name,
                   COALESCE(et.has_husnul_adaa,0) AS has_husnul_adaa,
                   COALESCE(et.husnul_adaa_max_score,5.00) AS husnul_adaa_max_score,
                   sea.start_range, sea.end_range, et.id AS exam_template_id
            FROM exam_student_attempts ea
            JOIN student_exam_assignments sea ON ea.assignment_id = sea.id
            JOIN students s ON ea.student_id = s.id
            JOIN exam_sessions es ON ea.exam_session_id = es.id
            JOIN classes c ON es.class_id = c.id
            JOIN exam_templates et ON es.exam_template_id = et.id
            WHERE ea.id = ? LIMIT 1");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function examFinishAttempt(PDO $conn, int $attemptId): bool {
    $stmt = $conn->prepare("UPDATE exam_student_attempts SET status='completed', completed_at=CURRENT_TIMESTAMP WHERE id=?");
    $res = $stmt->execute([$attemptId]);
    if ($res) {
        $a = $conn->prepare("SELECT assignment_id FROM exam_student_attempts WHERE id=?");
        $a->execute([$attemptId]);
        $row = $a->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $conn->prepare("UPDATE student_exam_assignments SET status='completed' WHERE id=?")->execute([$row['assignment_id']]);
        }
    }
    return $res;
}

// ---------------------------------------------------------------------------
// EVALUATIONS (Committee / Lajna)
// ---------------------------------------------------------------------------

function examGetOrCreateEvaluation(PDO $conn, int $attemptId, int $lajnaUserId): ?array {
    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("SELECT * FROM exam_evaluations WHERE student_attempt_id=? AND lajna_user_id=? LIMIT 1 FOR UPDATE");
        $stmt->execute([$attemptId, $lajnaUserId]);
        $eval = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$eval) {
            $ins = $conn->prepare("INSERT INTO exam_evaluations (student_attempt_id, lajna_user_id, status) VALUES (?,?,'in_progress')");
            $ins->execute([$attemptId, $lajnaUserId]);
            $evalId = (int)$conn->lastInsertId();
            $stmt = $conn->prepare("SELECT * FROM exam_evaluations WHERE id=?");
            $stmt->execute([$evalId]);
            $eval = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        $conn->commit();
        return $eval ?: null;
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('examGetOrCreateEvaluation: ' . $e->getMessage());
        return null;
    }
}

function examGetEvaluationItems(PDO $conn, int $evaluationId): array {
    $stmt = $conn->prepare("SELECT * FROM exam_evaluation_items WHERE evaluation_id = ?");
    $stmt->execute([$evaluationId]);
    $out = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $out[$row['template_item_id']] = $row;
    }
    return $out;
}

/**
 * Save progress for one evaluator on one attempt.
 * $dotsInput = [template_item_id => "....." (dots representing mistakes)]
 */
function examSaveEvaluationProgress(PDO $conn, int $evaluationId, array $dotsInput, float $husnulAdaa, array $templateItems, bool $hasHusnulAdaa, float $husnulAdaaMax, string $notes = ''): bool {
    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("SELECT status FROM exam_evaluations WHERE id=? FOR UPDATE");
        $stmt->execute([$evaluationId]);
        $current = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$current || $current['status'] === 'completed') {
            $conn->rollBack();
            return false;
        }

        $totalDeductions = 0.0;
        $itemStmt = $conn->prepare("INSERT INTO exam_evaluation_items (evaluation_id, template_item_id, mistake_count, deduction_per_mistake, total_deduction)
                VALUES (?,?,?,?,?)
                ON DUPLICATE KEY UPDATE mistake_count=VALUES(mistake_count), deduction_per_mistake=VALUES(deduction_per_mistake), total_deduction=VALUES(total_deduction)");

        foreach ($templateItems as $item) {
            $itemId = $item['id'];
            $deduction = (float)($item['deduction_per_mistake'] ?? 0);
            $dotsText = $dotsInput[$itemId] ?? '';
            $mistakeCount = substr_count($dotsText, '.');
            $itemTotal = $mistakeCount * $deduction;
            $totalDeductions += $itemTotal;
            $itemStmt->execute([$evaluationId, $itemId, $mistakeCount, $deduction, $itemTotal]);
        }

        $mainScore = max(0.0, 100.0 - $totalDeductions);
        $actualHusnul = $hasHusnulAdaa ? max(0.0, min($husnulAdaaMax, $husnulAdaa)) : 0.0;
        $finalScore = max(0.0, $mainScore + $actualHusnul);

        $conn->prepare("UPDATE exam_evaluations SET main_score=?, husnul_adaa_score=?, final_individual_score=?, notes=? WHERE id=?")
            ->execute([$mainScore, $actualHusnul, $finalScore, trim($notes), $evaluationId]);

        $conn->commit();
        return true;
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('examSaveEvaluationProgress: ' . $e->getMessage());
        return false;
    }
}

function examCompleteEvaluation(PDO $conn, int $evaluationId): bool {
    return $conn->prepare("UPDATE exam_evaluations SET status='completed', completed_at=CURRENT_TIMESTAMP WHERE id=?")
        ->execute([$evaluationId]);
}

// ---------------------------------------------------------------------------
// RESULTS
// ---------------------------------------------------------------------------

/** Averages completed lajna scores; requires $requiredLajnaCount completed evaluations. */
function examCalculateFinalResult(array $evaluations, int $requiredLajnaCount): array {
    $completed = array_values(array_filter($evaluations, function($e) {
        return ($e['status'] ?? '') === 'completed';
    }));
    $completedCount = count($completed);
    $isDone = $requiredLajnaCount > 0 && $completedCount >= $requiredLajnaCount;

    if ($completedCount === 0) {
        return [
            'final_score' => null, 'status' => 'pending', 'status_label' => 'قيد الانتظار',
            'completed_lajna' => 0, 'required_lajna' => $requiredLajnaCount, 'individual_scores' => [],
        ];
    }

    $sum = 0.0; $individual = [];
    foreach ($completed as $e) {
        $score = (float)($e['final_individual_score'] ?? 0);
        $sum += $score;
        $individual[] = ['lajna_user_id' => $e['lajna_user_id'] ?? null, 'lajna_name' => $e['lajna_name'] ?? 'لجنة', 'score' => $score];
    }
    $average = $sum / $completedCount;
    $finalScore = (int)round($average, 0, PHP_ROUND_HALF_UP);

    return [
        'final_score' => $isDone ? $finalScore : null,
        'raw_average' => $average,
        'status' => $isDone ? 'completed' : 'pending',
        'status_label' => $isDone ? 'مكتملة' : 'قيد الانتظار',
        'completed_lajna' => $completedCount,
        'required_lajna' => $requiredLajnaCount,
        'individual_scores' => $individual,
    ];
}

function examGetResultsList(PDO $conn, array $filters = []): array {
    $where = ['sa.id IS NOT NULL'];
    $params = [];

    if (!empty($filters['search'])) {
        $where[] = 'st.full_name LIKE ?';
        $params[] = '%' . $filters['search'] . '%';
    }
    if (!empty($filters['class_id'])) {
        $where[] = 'st.class_id = ?';
        $params[] = (int)$filters['class_id'];
    }
    if (!empty($filters['student_id'])) {
        $where[] = 'st.id = ?';
        $params[] = (int)$filters['student_id'];
    }
    if (!empty($filters['template_id'])) {
        $where[] = 'ext.id = ?';
        $params[] = (int)$filters['template_id'];
    }
    if (!empty($filters['date_from'])) {
        $where[] = 'DATE(es.created_at) >= ?';
        $params[] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $where[] = 'DATE(es.created_at) <= ?';
        $params[] = $filters['date_to'];
    }

    $whereSql = implode(' AND ', $where);
    $sql = "SELECT sa.id AS attempt_id, sa.student_id, st.full_name AS student_name, st.student_code,
                   c.class_name, ext.name AS exam_type_name, es.id AS session_id,
                   es.required_lajna_count, es.created_at AS exam_date
            FROM exam_student_attempts sa
            JOIN students st ON st.id = sa.student_id
            LEFT JOIN classes c ON c.id = st.class_id
            JOIN exam_sessions es ON es.id = sa.exam_session_id
            LEFT JOIN exam_templates ext ON ext.id = es.exam_template_id
            WHERE $whereSql
            ORDER BY sa.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $evalStmt = $conn->prepare("SELECT ee.*, u.full_name AS lajna_name FROM exam_evaluations ee
            LEFT JOIN users u ON u.id = ee.lajna_user_id WHERE ee.student_attempt_id = ?");

    $results = [];
    foreach ($rows as $row) {
        $evalStmt->execute([$row['attempt_id']]);
        $evaluations = $evalStmt->fetchAll(PDO::FETCH_ASSOC);
        $calc = examCalculateFinalResult($evaluations, (int)$row['required_lajna_count']);

        if (!empty($filters['status']) && $calc['status'] !== $filters['status']) continue;

        $results[] = array_merge($row, $calc);
    }
    return $results;
}

function examGetResultDetails(PDO $conn, int $attemptId): ?array {
    $stmt = $conn->prepare("SELECT sa.id AS attempt_id, sa.student_id, st.full_name AS student_name, st.student_code,
                   c.class_name, ext.name AS exam_type_name, a.start_range, a.end_range,
                   es.created_at AS exam_date, es.required_lajna_count
            FROM exam_student_attempts sa
            JOIN students st ON st.id = sa.student_id
            LEFT JOIN classes c ON c.id = st.class_id
            JOIN exam_sessions es ON es.id = sa.exam_session_id
            LEFT JOIN exam_templates ext ON ext.id = es.exam_template_id
            LEFT JOIN student_exam_assignments a ON a.id = sa.assignment_id
            WHERE sa.id = ? LIMIT 1");
    $stmt->execute([$attemptId]);
    $details = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$details) return null;

    $evalStmt = $conn->prepare("SELECT ee.*, u.full_name AS lajna_name FROM exam_evaluations ee
            LEFT JOIN users u ON u.id = ee.lajna_user_id WHERE ee.student_attempt_id = ? ORDER BY ee.id ASC");
    $evalStmt->execute([$attemptId]);
    $evaluations = $evalStmt->fetchAll(PDO::FETCH_ASSOC);

    $itemStmt = $conn->prepare("SELECT eei.*, eti.name AS item_name,
                COALESCE(eei.deduction_per_mistake, eti.deduction_per_mistake) AS deduction_per_mistake
            FROM exam_evaluation_items eei
            LEFT JOIN exam_template_items eti ON eti.id = eei.template_item_id
            WHERE eei.evaluation_id = ? ORDER BY eti.sort_order ASC, eei.id ASC");

    foreach ($evaluations as &$e) {
        $itemStmt->execute([$e['id']]);
        $e['breakdown'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    unset($e);

    $calc = examCalculateFinalResult($evaluations, (int)$details['required_lajna_count']);
    return array_merge($details, ['evaluations' => $evaluations, 'summary' => $calc]);
}

/** Only officially completed results for a class — used for the class sheet / exports / print. */
function examGetClassResults(PDO $conn, int $classId, ?int $templateId = null): array {
    $where = ['st.class_id = ?'];
    $params = [$classId];
    if ($templateId) { $where[] = 'ext.id = ?'; $params[] = $templateId; }
    $whereSql = implode(' AND ', $where);

    $sql = "SELECT sa.id AS attempt_id, st.full_name AS student_name, st.student_code,
                   c.class_name, ext.name AS exam_type_name, es.required_lajna_count, es.created_at AS exam_date
            FROM exam_student_attempts sa
            JOIN students st ON st.id = sa.student_id
            JOIN classes c ON c.id = st.class_id
            JOIN exam_sessions es ON es.id = sa.exam_session_id
            LEFT JOIN exam_templates ext ON ext.id = es.exam_template_id
            WHERE $whereSql
            ORDER BY st.full_name ASC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $evalStmt = $conn->prepare("SELECT final_individual_score, status FROM exam_evaluations WHERE student_attempt_id = ?");

    $out = [];
    foreach ($rows as $row) {
        $evalStmt->execute([$row['attempt_id']]);
        $evaluations = $evalStmt->fetchAll(PDO::FETCH_ASSOC);
        $calc = examCalculateFinalResult($evaluations, (int)($row['required_lajna_count'] ?? 1));
        if ($calc['status'] === 'completed') {
            $out[] = [
                'attempt_id' => $row['attempt_id'],
                'student_name' => $row['student_name'],
                'student_code' => $row['student_code'],
                'class_name' => $row['class_name'],
                'final_score' => $calc['final_score'],
                'exam_type' => $row['exam_type_name'],
                'exam_date' => $row['exam_date'],
            ];
        }
    }
    // Rank by score, highest first
    usort($out, function($a, $b) {
        return $b['final_score'] <=> $a['final_score'];
    });
    return $out;
}