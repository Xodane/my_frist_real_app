<?php

require_once __DIR__ . '/db_config.php';

try {

    $conn = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch(PDOException $e){

    error_log('[db.php] ' . $e->getMessage());
    die("Database Connection Failed");

}
?>