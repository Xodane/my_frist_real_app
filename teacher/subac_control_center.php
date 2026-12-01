<?php
session_start();
require_once '../includes/auth.php';
require_once '../db.php';

if (isset($_SESSION['role']) && $_SESSION['role'] !== 'teacher') {
    header("Location: ../login.php");
    exit();
}

$userId = $_SESSION['user_id'];

// Amni: class_id-ga macalinka waxaa laga soo qaataa xogtiisa gaarka ah,
// lagama aqbalo GET/POST si uusan u geli karin fasal aanu mas'uul ka ahayn.
$stmt = $conn->prepare("SELECT class_id FROM teachers WHERE user_id = ?");
$stmt->execute([$userId]);
$class_id = intval($stmt->fetchColumn());

if (!$class_id) {
    die("خطأ: لم يتم ربط حسابك بأي فصل دراسي حالياً. يرجى مراجعة إدارة المعهد.");
}

$SCC_ROLE = 'teacher';
require __DIR__ . '/../includes/subac_control_center.php';
