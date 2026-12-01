<?php
/**
 * includes/teacher_functions.php
 * ---------------------------------------------------------------------
 * Reusable helpers for teacher-side pages. Include this AFTER
 * ../includes/auth.php and ../db.php.
 */

/**
 * Fetch the logged-in teacher's own profile: teacher_id, class_id,
 * class_name, class_code, full_name. Returns null if no teacher
 * profile exists for this user.
 */
function getTeacherProfile(PDO $conn, int $user_id): ?array
{
    $stmt = $conn->prepare("
        SELECT t.id AS teacher_id, t.class_id, c.class_name, c.class_code, u.full_name
        FROM teachers t
        INNER JOIN users u ON t.user_id = u.id
        LEFT JOIN classes c ON t.class_id = c.id
        WHERE t.user_id = ?
    ");
    $stmt->execute([$user_id]);
    $teacher = $stmt->fetch(PDO::FETCH_ASSOC);
    return $teacher ?: null;
}

