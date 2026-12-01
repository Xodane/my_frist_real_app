<?php
// =========================================================
// parent_functions.php
// Shaqooyinka guud ee Booska Waalidka (Parent Portal)
// MUHIIM: xasilloonida amniga ee dhammaan bogagga parent/
// way ku tiirsan tahay function-kan — hubi si sax ah loo
// isticmaalo bog kasta.
// =========================================================

/**
 * Ka soo hel diiwaanka `parents` ee ku xidhan user-ka hadda
 * login gashan. Haddii aan la helin (account-ka aan weli lagu
 * xidhin waalid, ama account-ka la tirtiray) waxa la soo celin
 * doonaa null.
 */
function get_logged_in_parent(PDO $conn, int $user_id): ?array
{
    $stmt = $conn->prepare("SELECT * FROM parents WHERE user_id = ? LIMIT 1");
    $stmt->execute([$user_id]);
    $parent = $stmt->fetch(PDO::FETCH_ASSOC);
    return $parent ?: null;
}

/**
 * Hubi in student_id la siiyay uu run ahaantii ka tirsan yahay
 * waalidkan (parent_id). Waa xayirad amni oo ILAA lagu isticmaali
 * karo query kasta oo ku xiran $_GET/$_POST student_id.
 */
function parent_owns_student(PDO $conn, int $parent_id, int $student_id): bool
{
    $stmt = $conn->prepare("SELECT COUNT(*) FROM students WHERE id = ? AND parent_id = ?");
    $stmt->execute([$student_id, $parent_id]);
    return $stmt->fetchColumn() > 0;
}

/**
 * Tirada ogeysiisyada aan la akhriyin ee waalidkan. La isticmaalo
 * badge-ka bell-ka ee sidebar-ka iyo bogga "Ogeysiisyada".
 */
function get_unread_notifications_count(PDO $conn, int $parent_id): int
{
    $stmt = $conn->prepare("SELECT COUNT(*) FROM message_history WHERE parent_id = ? AND is_read = 0");
    $stmt->execute([$parent_id]);
    return (int) $stmt->fetchColumn();
}

/**
 * Soo celi liiska dhammaan ardayda ku xidhan waalidkan, oo ay ku
 * jiraan magaca fasalka. La isticmaalo dashboard-ka iyo dropdown-yada.
 */
function get_parent_children(PDO $conn, int $parent_id): array
{
    $stmt = $conn->prepare("
        SELECT s.*, c.class_name
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE s.parent_id = ?
        ORDER BY s.full_name ASC
    ");
    $stmt->execute([$parent_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
