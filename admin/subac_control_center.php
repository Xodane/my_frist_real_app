<?php
session_start();
require_once '../db.php';
require_once '../includes/auth.php';

if (isset($_SESSION['role']) && $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$userId = $_SESSION['user_id'];

$class_id = intval($_GET['class_id'] ?? 0);
if (!$class_id) {
    header("Location: class_list.php");
    exit();
}

$SCC_ROLE = 'admin';
require __DIR__ . '/../includes/subac_control_center.php';
