<?php
require_once('../db.php');
require_once('../includes/auth.php');

// ============================================================================
// 1. SECURITY & ACCESS CONTROL
// (login + admin-only check, security headers, and CSRF helpers all come
//  from includes/auth.php — see csrf_token()/csrf_field()/csrf_check())
// ============================================================================

$status_message = '';
$status_type = 'success';

// ============================================================================
// 2. DATABASE AUTO-INITIALIZATION (SELF-HEALING SCHEMA)
// ============================================================================
try {
    $conn->query("SELECT 1 FROM settings LIMIT 1");
} catch (PDOException $e) {
    // Table doesn't exist, create it on the fly
    $create_table_sql = "
        CREATE TABLE IF NOT EXISTS settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(100) UNIQUE NOT NULL,
            setting_value TEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by VARCHAR(100) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
    $conn->exec($create_table_sql);

    // Populate default baseline configurations
    $defaults = [
        'madrasa_name'              => 'معهد الخليل لعلوم القرآن',
        'madrasa_logo'              => '../assets/images/logo.png',
        'address'                   => 'مقديشو، الصومال',
        'phone_number'              => '+252615000000',
        'email'                     => 'info@alkhalil.edu',
        'website'                   => 'www.alkhalil.edu',
        'timezone'                  => 'Africa/Mogadishu',
        'language'                  => 'ar',
        'currency'                  => 'USD',
        'currency_symbol'           => '$',
        'academic_year'             => '2026-2027',
        'current_term'              => 'Semester 1',
        'registration_status'       => 'open',
        'attendance_morning_time'   => '07:30',
        'attendance_breakfast_time' => '09:40',
        'attendance_afternoon_time' => '13:15',
        'attendance_session_enable' => '1',
        'receipt_prefix'            => 'ALK-',
        'default_payment_method'    => 'EVC Plus',
        'late_fee'                  => '0.00',
        'reminder_days'             => '5',
        'payment_notes_default'     => 'شكرًا لكم على ثقتكم بمعهد الخليل لعلوم القرآن.',
        'exam_evaluation_items'     => json_encode(['Fatxi', 'Rujuuc', 'Tajweed', 'Makharij', 'Waqf', 'Lahn'])
    ];

    $insert_stmt = $conn->prepare("INSERT IGNORE INTO settings (setting_key, setting_value, updated_by) VALUES (?, ?, 'System')");
    foreach ($defaults as $key => $val) {
        $insert_stmt->execute([$key, $val]);
    }
}

// ============================================================================
// 3. POST BACKEND CONTROLLERS (SAVE / ACTIONS)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if (!csrf_check()) {
        $status_message = 'انتهت صلاحية الجلسة أو الطلب غير موثوق (CSRF). يرجى إعادة تحميل الصفحة والمحاولة مرة أخرى.';
        $status_type = 'danger';
        goto settings_render; // skip every action below; jump straight to the page output
    }

    $action = $_POST['action'];
    $user_stamp = $_SESSION['username'] ?? 'Admin';

    // --- A. Save General/Academic/Attendance/Finance Configuration Settings ---
    if ($action === 'save_config') {
        try {
            $conn->beginTransaction();
            $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value, updated_by) 
                                    VALUES (?, ?, ?) 
                                    ON DUPLICATE KEY UPDATE setting_value = ?, updated_by = ?");
            
            foreach ($_POST as $key => $value) {
                if ($key === 'action' || $key === 'submit') continue;
                $clean_val = trim($value);
                $stmt->execute([$key, $clean_val, $user_stamp, $clean_val, $user_stamp]);
            }

            // Handle Madrasa Logo Upload if provided
            if (isset($_FILES['madrasa_logo_file']) && $_FILES['madrasa_logo_file']['error'] === UPLOAD_ERR_OK) {
                $file_tmp = $_FILES['madrasa_logo_file']['tmp_name'];
                $file_name = 'logo_' . time() . '_' . basename($_FILES['madrasa_logo_file']['name']);
                $target_dir = '../assets/images/';
                
                if (!is_dir($target_dir)) { mkdir($target_dir, 0755, true); }
                $target_path = $target_dir . $file_name;
                
                if (move_uploaded_file($file_tmp, $target_path)) {
                    $db_path = '../assets/images/' . $file_name;
                    $stmt->execute(['madrasa_logo', $db_path, $user_stamp, $db_path, $user_stamp]);
                }
            }

            $conn->commit();
            $status_message = 'تم حفظ الإعدادات بنجاح وإعادة تحميل النظام الأساسي.';
            $status_type = 'success';
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('[admin/settings.php] ' . $e->getMessage());
            $status_message = 'خطأ أثناء حفظ التعديلات';
            $status_type = 'danger';
        }
    }

    // --- B. Exam Evaluation Management Items ---
    if ($action === 'manage_evaluation_items') {
        $items_raw = $_POST['eval_items'] ?? [];
        $clean_items = array_values(array_filter(array_map('trim', $items_raw)));
        $json_data = json_encode($clean_items, JSON_UNESCAPED_UNICODE);

        $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value, updated_by) 
                                VALUES ('exam_evaluation_items', ?, ?) 
                                ON DUPLICATE KEY UPDATE setting_value = ?, updated_by = ?");
        if ($stmt->execute([$json_data, $user_stamp, $json_data, $user_stamp])) {
            $status_message = 'تم تحديث معايير التقييم بنجاح.';
            $status_type = 'success';
        } else {
            $status_message = 'فشل تحديث معايير التقييم.';
            $status_type = 'danger';
        }
    }

    // --- C. Backup Database Engine ---
    if ($action === 'trigger_backup') {
        try {
            $tables = []; $views = [];
            $result = $conn->query("SHOW FULL TABLES");
            while ($row = $result->fetch(PDO::FETCH_NUM)) {
                if (strtoupper($row[1]) === 'VIEW') { $views[] = $row[0]; } else { $tables[] = $row[0]; }
            }

            $output  = "-- ALKHALIL SYSTEM DATABASE BACKUP\n";
            $output .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
            $output .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

            foreach ($tables as $table) {
                $show_table = $conn->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
                $output .= "DROP TABLE IF EXISTS `$table`;\n";
                $output .= $show_table['Create Table'] . ";\n\n";

                $stmt = $conn->query("SELECT * FROM `$table`");
                while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $keys = array_map(function($k) { return "`$k`"; }, array_keys($r));
                    $values = array_map(function($v) use ($conn) {
                        return $v === null ? "NULL" : $conn->quote($v);
                    }, array_values($r));
                    $output .= "INSERT INTO `$table` (" . implode(', ', $keys) . ") VALUES (" . implode(', ', $values) . ");\n";
                }
                $output .= "\n";
            }

            foreach ($views as $view) {
                $sv = $conn->query("SHOW CREATE VIEW `$view`")->fetch(PDO::FETCH_ASSOC);
                $cv = preg_replace('/\sDEFINER\s*=\s*`[^`]*`@`[^`]*`/i', '', $sv['Create View']); // portable across hosts
                $output .= "DROP VIEW IF EXISTS `$view`;\n" . $cv . ";\n\n";
            }

            $trg = $conn->query("SHOW TRIGGERS")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($trg as $t) {
                $st = $conn->query("SHOW CREATE TRIGGER `" . $t['Trigger'] . "`")->fetch(PDO::FETCH_ASSOC);
                if (!empty($st['SQL Original Statement'])) {
                    $ct = preg_replace('/\sDEFINER\s*=\s*`[^`]*`@`[^`]*`/i', '', $st['SQL Original Statement']);
                    $output .= "DROP TRIGGER IF EXISTS `" . $t['Trigger'] . "`;\n" . $ct . ";\n\n";
                }
            }
            $output .= "SET FOREIGN_KEY_CHECKS=1;\n";

            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="alkhalil_backup_' . date('Ymd_His') . '.sql"');
            header('Content-Length: ' . strlen($output));
            echo $output;
            exit();
        } catch (Exception $e) {
            error_log('[admin/settings.php] ' . $e->getMessage());
            $status_message = 'فشل إنشاء نسخة احتياطية';
            $status_type = 'danger';
        }
    }

    // --- D. Restore Database Engine ---
    if ($action === 'trigger_restore') {
        $confirm_word = trim($_POST['confirm_word'] ?? '');
        $admin_pass   = $_POST['admin_password'] ?? '';
        $pw_ok = false;
        try {
            $q = $conn->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
            $q->execute([$_SESSION['user_id']]);
            $hash = $q->fetchColumn();
            $pw_ok = $hash && password_verify($admin_pass, $hash);
        } catch (Exception $e) { $pw_ok = false; }

        if ($confirm_word !== 'RESTORE' || !$pw_ok) {
            $status_message = 'التأكيد غير صحيح: اكتب RESTORE وأدخل كلمة مرورك الحالية.';
            $status_type = 'danger';
        } elseif (isset($_FILES['backup_file']) && $_FILES['backup_file']['error'] === UPLOAD_ERR_OK) {
            try {
                $sql_content = file_get_contents($_FILES['backup_file']['tmp_name']);
                if (strpos($sql_content, '-- ALKHALIL SYSTEM DATABASE BACKUP') !== 0) {
                    throw new Exception('Not an Alkhalil backup file');
                }
                $conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, 1);
                $conn->exec($sql_content);
                $conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, 0);

                $status_message = 'تمت استعادة قاعدة البيانات بنجاح.';
                $status_type = 'success';
            } catch (Exception $e) {
                error_log('[admin/settings.php] restore: ' . $e->getMessage());
                $status_message = 'خطأ أثناء الاستعادة: تأكد أن الملف نسخة احتياطية من هذا النظام.';
                $status_type = 'danger';
            }
        } else {
            $status_message = 'يرجى اختيار ملف SQL صالح أولاً.';
            $status_type = 'danger';
        }
    }
}

settings_render:

// ============================================================================
// 4. LOAD CURRENT CONFIGURATION DICTIONARY
// ============================================================================
$current_settings = [];
try {
    $res = $conn->query("SELECT setting_key, setting_value FROM settings")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($res as $row) {
        $current_settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (Exception $e) {}

// Safe fetch wrapper function
function getSetting($key, $default = '') {
    global $current_settings;
    return $current_settings[$key] ?? $default;
}

// Parse Exam Evaluation Items Array Safely
$eval_items_json = getSetting('exam_evaluation_items', '[]');
$eval_items_arr  = json_decode($eval_items_json, true) ?: [];

// Fetch System Dashboard Counts for User & Roles Pane
$count_admins = 0; $count_teachers = 0;
try { $count_admins = $conn->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn(); } catch(Exception $e){}
try { $count_teachers = $conn->query("SELECT COUNT(*) FROM teachers")->fetchColumn(); } catch(Exception $e){}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مركز الإعدادات والتحكم - معهد الخليل</title>
    
    <!-- Cairo Font & FontAwesome Core Component Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">

    <style>
        /* ===== SETTINGS PAGE — ALKHALIL LIGHT THEME ===== */

        .set-container { padding: 24px; }

        /* Grid Layout */
        .set-grid-layout {
            display: grid;
            grid-template-columns: 260px 1fr;
            gap: 22px;
            align-items: start;
        }

        /* ---- Side Navigation Card ---- */
        .set-menu-card {
            background: white;
            border-radius: 18px;
            padding: 14px;
            box-shadow: 0 5px 20px rgba(0,0,0,.06);
            position: sticky;
            top: 20px;
        }

        .set-menu-card-title {
            font-size: 11px;
            font-weight: 700;
            color: var(--gray);
            text-transform: uppercase;
            letter-spacing: .7px;
            padding: 8px 12px 12px;
            border-bottom: 2px solid #f3f4f6;
            margin-bottom: 10px;
        }

        .set-menu-btn {
            width: 100%;
            background: transparent;
            border: none;
            color: #475569;
            padding: 12px 14px;
            text-align: right;
            font-family: 'Alexandria', sans-serif;
            font-size: 13px;
            font-weight: 600;
            border-radius: 12px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 11px;
            transition: all .2s ease;
            margin-bottom: 4px;
            box-sizing: border-box;
        }

        .set-menu-btn i {
            width: 20px;
            text-align: center;
            color: var(--gray);
            font-size: 14px;
            transition: color .2s;
        }

        .set-menu-btn:hover {
            background: #f0fdf4;
            color: var(--primary);
        }
        .set-menu-btn:hover i { color: var(--secondary); }

        .set-menu-btn.active {
            background: var(--secondary);
            color: white;
            box-shadow: 0 4px 12px rgba(16,185,129,.3);
        }
        .set-menu-btn.active i { color: white; }

        /* ---- Content Panes ---- */
        .set-content-pane {
            background: white;
            border-radius: 18px;
            padding: 28px;
            box-shadow: 0 5px 20px rgba(0,0,0,.06);
            display: none;
            animation: fadeInTab .25s ease;
        }
        .set-content-pane.active { display: block; }

        @keyframes fadeInTab {
            from { opacity: 0; transform: translateY(8px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .set-pane-title {
            margin: 0 0 22px;
            font-size: 17px;
            font-weight: 700;
            color: var(--primary);
            border-bottom: 2px solid #f3f4f6;
            padding-bottom: 14px;
            display: flex;
            align-items: center;
            gap: 11px;
        }
        .set-pane-title i {
            width: 38px; height: 38px;
            background: linear-gradient(135deg, var(--primary), #1e4d8c);
            border-radius: 11px;
            display: flex; align-items: center; justify-content: center;
            color: white;
            font-size: 15px;
        }

        /* ---- Form Rows & Groups ---- */
        .set-form-row {
            display: grid;
            grid-template-columns: repeat(2,1fr);
            gap: 16px;
            margin-bottom: 16px;
        }

        .set-form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }
        .set-form-group.full-width { grid-column: span 2; }

        .set-form-group label {
            font-size: 12px;
            font-weight: 700;
            color: var(--primary);
            text-transform: uppercase;
            letter-spacing: .4px;
        }

        .set-input, .set-select, .set-textarea {
            background: #f9fafb;
            border: 1px solid #e2e8f0;
            color: #1e293b;
            padding: 11px 14px;
            border-radius: 10px;
            font-family: 'Alexandria', sans-serif;
            font-size: 13px;
            outline: none;
            box-sizing: border-box;
            width: 100%;
            transition: border-color .25s, background .25s;
        }
        .set-input:focus, .set-select:focus, .set-textarea:focus {
            border-color: var(--secondary);
            background: white;
            box-shadow: 0 0 0 3px rgba(16,185,129,.1);
        }
        .set-textarea { resize: vertical; height: 85px; }

        /* ---- Save Button ---- */
        .set-btn-save {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 11px 24px;
            border-radius: 11px;
            font-family: 'Alexandria', sans-serif;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all .25s;
            margin-top: 8px;
        }
        .set-btn-save:hover { opacity: .88; transform: translateY(-2px); }

        /* ---- Eval items ---- */
        .set-eval-item-row {
            display: flex;
            gap: 10px;
            margin-bottom: 10px;
            align-items: center;
        }

        .set-btn-remove {
            background: #fee2e2;
            color: #dc2626;
            border: 1px solid #fecaca;
            padding: 9px 13px;
            border-radius: 10px;
            cursor: pointer;
            transition: .2s;
            flex-shrink: 0;
        }
        .set-btn-remove:hover { background: #dc2626; color: white; }

        /* ---- Alerts ---- */
        .set-alert {
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .set-alert-success {
            background: #d1fae5;
            color: #065f46;
            border-right: 4px solid var(--secondary);
        }
        .set-alert-danger {
            background: #fee2e2;
            color: #991b1b;
            border-right: 4px solid #ef4444;
        }

        /* ---- Info Tables ---- */
        .set-info-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            text-align: right;
        }
        .set-info-table td {
            padding: 13px 14px;
            border-bottom: 1px solid #f3f4f6;
            color: #334155;
        }
        .set-info-table tr:hover td { background: #f9fafb; }
        .set-info-table td:first-child {
            color: var(--gray);
            font-weight: 600;
            width: 45%;
        }

        /* ---- Backup boxes ---- */
        .set-backup-box {
            background: #f9fafb;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 18px;
        }
        .set-backup-box h4 {
            margin: 0 0 8px;
            font-size: 14px;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .set-backup-box p {
            margin: 0 0 14px;
            font-size: 12px;
            color: var(--gray);
        }
        .set-backup-box.danger {
            background: #fff5f5;
            border-color: #fecaca;
        }
        .set-backup-box.danger h4 { color: #dc2626; }

        .set-btn-danger {
            background: #ef4444;
            color: white;
            border: none;
            padding: 11px 24px;
            border-radius: 11px;
            font-family: 'Alexandria', sans-serif;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all .25s;
        }
        .set-btn-danger:hover { opacity: .88; transform: translateY(-2px); }

        /* Responsive */
        @media(max-width:992px){
            .set-grid-layout { grid-template-columns: 1fr; }
            .set-form-row { grid-template-columns: 1fr; }
            .set-form-group.full-width { grid-column: span 1; }
            .set-menu-card { position: static; }
        }
    </style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">
    
    <!-- TOPBAR -->
    <header class="topbar" style="margin-bottom:24px;">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2> قائمة الإعدادات </h2>
        
        <div class="header-right">
            
            <div class="profile-wrapper">
                <div class="profile" id="profileBtn">
                    <i class="fas fa-user"></i>
                    <span><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                
            </div>
        </div>
    </header>

    <div class="set-container">

        <!-- INTERACTIVE STATE FEEDBACK BANNER -->
        <?php if ($status_message): ?>
            <div class="set-alert set-alert-<?= $status_type ?>">
                <i class="fas <?= $status_type === 'success' ? 'fa-check-circle' : 'fa-triangle-exclamation' ?>"></i>
                <?= htmlspecialchars($status_message) ?>
            </div>
        <?php endif; ?>

        <div class="set-grid-layout">
            
            <!-- LEFT NAVIGATION DASHBOARD DECK (TAB CONTROLLERS) -->
            <div class="set-menu-card">
                <div class="set-menu-card-title">قائمة الإعدادات</div>
                <button class="set-menu-btn active" onclick="switchSettingsPane(event, 'general')">
                    <i class="fas fa-gear"></i> <span>الإعدادات العامة</span>
                </button>
                <button class="set-menu-btn" onclick="switchSettingsPane(event, 'academic')">
                    <i class="fas fa-graduation-cap"></i> <span>الإعدادات الأكاديمية</span>
                </button>
                <button class="set-menu-btn" onclick="switchSettingsPane(event, 'attendance')">
                    <i class="fas fa-clock"></i> <span>إعدادات الحضور</span>
                </button>
                <button class="set-menu-btn" onclick="switchSettingsPane(event, 'finance')">
                    <i class="fas fa-wallet"></i> <span>الإعدادات المالية</span>
                </button>
                <button class="set-menu-btn" onclick="switchSettingsPane(event, 'exams')">
                    <i class="fas fa-file-pen"></i> <span>تقييم الاختبارات</span>
                </button>
                <button class="set-menu-btn" onclick="switchSettingsPane(event, 'users')">
                    <i class="fas fa-users-gear"></i> <span>المستخدمين والأدوار</span>
                </button>
                <button class="set-menu-btn" onclick="switchSettingsPane(event, 'backup')">
                    <i class="fas fa-database"></i> <span>النسخ الاحتياطي</span>
                </button>
                <button class="set-menu-btn" onclick="switchSettingsPane(event, 'system')">
                    <i class="fas fa-circle-info"></i> <span>معلومات النظام</span>
                </button>
            </div>

            <!-- RIGHT DYNAMIC INTERACTIVE CONFIGURATION FORM COMPARTMENT -->
            <div class="set-panels-deck">

                <!-- 1. GENERAL SETTINGS PANEL -->
                <div id="pane-general" class="set-content-pane active">
                    <h3 class="set-pane-title"><i class="fas fa-sliders"></i> الإعدادات الهيكلية العامة للمعهد</h3>
                    <form method="POST" action="settings.php" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_config">
                        
                        <div class="set-form-row">
                            <div class="set-form-group">
                                <label>إسم المؤسسة / المدرسة</label>
                                <input type="text" name="madrasa_name" class="set-input" value="<?= htmlspecialchars(getSetting('madrasa_name')) ?>" required>
                            </div>
                            <div class="set-form-group">
                                <label>شعار المعهد الحالي (Logo Image)</label>
                                <input type="file" name="madrasa_logo_file" class="set-input" accept="image/*">
                            </div>
                        </div>

                        <div class="set-form-row">
                            <div class="set-form-group">
                                <label>رقم الهاتف الرسمي</label>
                                <input type="text" name="phone_number" class="set-input" value="<?= htmlspecialchars(getSetting('phone_number')) ?>">
                            </div>
                            <div class="set-form-group">
                                <label>البريد الإلكتروني الرسمي</label>
                                <input type="email" name="email" class="set-input" value="<?= htmlspecialchars(getSetting('email')) ?>">
                            </div>
                        </div>

                        <div class="set-form-row">
                            <div class="set-form-group">
                                <label>الموقع الإلكتروني (Optional)</label>
                                <input type="text" name="website" class="set-input" value="<?= htmlspecialchars(getSetting('website')) ?>">
                            </div>
                            <div class="set-form-group">
                                <label>النطاق الزمني (Time Zone)</label>
                                <select name="timezone" class="set-select">
                                    <option value="Africa/Mogadishu" <?= getSetting('timezone')==='Africa/Mogadishu'?'selected':'' ?>>Africa/Mogadishu</option>
                                    <option value="Asia/Riyadh" <?= getSetting('timezone')==='Asia/Riyadh'?'selected':'' ?>>Asia/Riyadh</option>
                                    <option value="UTC" <?= getSetting('timezone')==='UTC'?'selected':'' ?>>UTC Greenwich</option>
                                </select>
                            </div>
                        </div>

                        <div class="set-form-row">
                            <div class="set-form-group">
                                <label>لغة النظام الافتراضية</label>
                                <select name="language" class="set-select">
                                    <option value="ar" <?= getSetting('language')==='ar'?'selected':'' ?>>العربية (RTL)</option>
                                    <option value="en" <?= getSetting('language')==='en'?'selected':'' ?>>English</option>
                                </select>
                            </div>
                            <div class="set-form-group">
                                <label>العملة الرئيسية المستخدمة</label>
                                <input type="text" name="currency" class="set-input" value="<?= htmlspecialchars(getSetting('currency')) ?>">
                            </div>
                        </div>

                        <div class="set-form-group full-width" style="margin-bottom:16px;">
                            <label>العنوان الجغرافي الفعلي</label>
                            <input type="text" name="address" class="set-input" value="<?= htmlspecialchars(getSetting('address')) ?>">
                        </div>

                        <button type="submit" class="set-btn-save"><i class="fas fa-floppy-disk"></i> حفظ التغييرات العامة</button>
                    </form>
                </div>

                <!-- 2. ACADEMIC SETTINGS PANEL -->
                <div id="pane-academic" class="set-content-pane">
                    <h3 class="set-pane-title"><i class="fas fa-graduation-cap"></i> التحكم بالمواسم الأكاديمية والتسجيل</h3>
                    <form method="POST" action="settings.php">
                    <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_config">

                        <div class="set-form-row">
                            <div class="set-form-group">
                                <label>العام الدراسي الحالي</label>
                                <input type="text" name="academic_year" class="set-input" value="<?= htmlspecialchars(getSetting('academic_year')) ?>" placeholder="e.g. 2026-2027">
                            </div>
                            <div class="set-form-group">
                                <label>الفصل الدراسي الحالي (Term)</label>
                                <input type="text" name="current_term" class="set-input" value="<?= htmlspecialchars(getSetting('current_term')) ?>">
                            </div>
                        </div>

                        <div class="set-form-group" style="margin-bottom:20px;">
                            <label>حالة قبول التسجيل الجديد للطلاب (Registration Status)</label>
                            <select name="registration_status" class="set-select">
                                <option value="open" <?= getSetting('registration_status')==='open'?'selected':'' ?>>مفتوح (Open - يسمح بإدخال طلاب جدد)</option>
                                <option value="closed" <?= getSetting('registration_status')==='closed'?'selected':'' ?>>مغلق (Closed - إيقاف التسجيل المؤقت)</option>
                            </select>
                        </div>

                        <button type="submit" class="set-btn-save"><i class="fas fa-floppy-disk"></i> حفظ المعايير الأكاديمية</button>
                    </form>
                </div>

                <!-- 3. ATTENDANCE SETTINGS PANEL -->
                <div id="pane-attendance" class="set-content-pane">
                    <h3 class="set-pane-title"><i class="fas fa-clock"></i> مواقيت الحضور وجلسات التحضير اليومية</h3>
                    <form method="POST" action="settings.php">
                    <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_config">

                        <div class="set-form-row">
                            <div class="set-form-group">
                                <label>وقت الحضور الصباحي (Morning Session)</label>
                                <input type="time" name="attendance_morning_time" class="set-input" value="<?= htmlspecialchars(getSetting('attendance_morning_time')) ?>">
                            </div>
                            <div class="set-form-group">
                                <label>وقت تحضير الفطور (Breakfast Break)</label>
                                <input type="time" name="attendance_breakfast_time" class="set-input" value="<?= htmlspecialchars(getSetting('attendance_breakfast_time')) ?>">
                            </div>
                        </div>

                        <div class="set-form-row">
                            <div class="set-form-group">
                                <label>وقت الحضور المسائي / الظهر (Afternoon)</label>
                                <input type="time" name="attendance_afternoon_time" class="set-input" value="<?= htmlspecialchars(getSetting('attendance_afternoon_time')) ?>">
                            </div>
                            <div class="set-form-group">
                                <label>تفعيل نظام الجلسات المتعددة تلقائياً</label>
                                <select name="attendance_session_enable" class="set-select">
                                    <option value="1" <?= getSetting('attendance_session_enable')==='1'?'selected':'' ?>>مفعل (Enabled)</option>
                                    <option value="0" <?= getSetting('attendance_session_enable')==='0'?'selected':'' ?>>معطل (Disabled)</option>
                                </select>
                            </div>
                        </div>

                        <button type="submit" class="set-btn-save"><i class="fas fa-floppy-disk"></i> حفظ مواقيت الدوام</button>
                    </form>
                </div>

                <!-- 4. FINANCE SETTINGS PANEL -->
                <div id="pane-finance" class="set-content-pane">
                    <h3 class="set-pane-title"><i class="fas fa-wallet"></i> الضوابط المالية وإيصالات التحصيل</h3>
                    <form method="POST" action="settings.php">
                    <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_config">

                        <div class="set-form-row">
                            <div class="set-form-group">
                                <label>البادئة القياسية للإيصالات (Receipt Prefix)</label>
                                <input type="text" name="receipt_prefix" class="set-input" value="<?= htmlspecialchars(getSetting('receipt_prefix')) ?>">
                            </div>
                            <div class="set-form-group">
                                <label>رمز العملة في الفواتير (Symbol)</label>
                                <input type="text" name="currency_symbol" class="set-input" value="<?= htmlspecialchars(getSetting('currency_symbol')) ?>">
                            </div>
                        </div>

                        <div class="set-form-row">
                            <div class="set-form-group">
                                <label>طريقة الدفع الافتراضية المقترحة</label>
                                <input type="text" name="default_payment_method" class="set-input" value="<?= htmlspecialchars(getSetting('default_payment_method')) ?>">
                            </div>
                            <div class="set-form-group">
                                <label>رسوم التأخير التلقائية المقدرة (Late Fee)</label>
                                <input type="number" step="0.01" name="late_fee" class="set-input" value="<?= htmlspecialchars(getSetting('late_fee')) ?>">
                            </div>
                        </div>

                        <div class="set-form-group" style="margin-bottom:16px;">
                            <label>مهلة إرسال التذكيرات قبل الاستحقاق (أيام)</label>
                            <input type="number" name="reminder_days" class="set-input" value="<?= htmlspecialchars(getSetting('reminder_days')) ?>">
                        </div>

                        <div class="set-form-group full-width" style="margin-bottom:20px;">
                            <label>تذييل الإيصال الافتراضي البند الدائم</label>
                            <textarea name="payment_notes_default" class="set-textarea"><?= htmlspecialchars(getSetting('payment_notes_default')) ?></textarea>
                        </div>

                        <button type="submit" class="set-btn-save"><i class="fas fa-floppy-disk"></i> حفظ ثوابت الحسابات</button>
                    </form>
                </div>

                <!-- 5. EXAM SETTINGS PANEL (DYNAMIC EVALUATION CRUD WITHOUT ALTERING CODE) -->
                <div id="pane-exams" class="set-content-pane">
                    <h3 class="set-pane-title"><i class="fas fa-file-pen"></i> إدارة بنود تقييم تلاوة وحفظ القرآن الكريم</h3>
                    <p style="color:var(--gray); font-size:13px; margin-top:-10px; margin-bottom:20px;">
                        أضف أو عدل عناصر التقييم القياسية للاختبارات الشفهية دون الحاجة لتعديل الكود البرمجي للأنظمة.
                    </p>
                    
                    <form method="POST" action="settings.php">
                    <?= csrf_field() ?>
                        <input type="hidden" name="action" value="manage_evaluation_items">
                        
                        <div id="evaluationItemsContainer">
                            <?php foreach ($eval_items_arr as $item): ?>
                                <div class="set-eval-item-row">
                                    <input type="text" name="eval_items[]" class="set-input" value="<?= htmlspecialchars($item) ?>" required>
                                    <button type="button" class="set-btn-remove" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <button type="button" class="set-btn-save" style="background:#10B981; margin-bottom:20px;" onclick="addEvaluationInputField()">
                            <i class="fas fa-plus"></i> إضافة عنصر تقييم جديد
                        </button>

                        <div style="border-top:1px solid var(--border-color); padding-top:16px;">
                            <button type="submit" class="set-btn-save"><i class="fas fa-floppy-disk"></i> حفظ بنود التقييم الحالية</button>
                        </div>
                    </form>
                </div>

                <!-- 6. USERS & ROLES SUMMARY PANEL -->
                <div id="pane-users" class="set-content-pane">
                    <h3 class="set-pane-title"><i class="fas fa-users-gear"></i> إحصائيات صلاحيات ومستخدمي النظام</h3>
                    <table class="set-info-table">
                        <tr>
                            <td>إجمالي مدراء النظام الفاعلين (Admins)</td>
                            <td><span class="rep-badge success" style="font-size:14px;"><?= $count_admins ?> مدراء</span></td>
                        </tr>
                        <tr>
                            <td>إجمالي معلمي ومحفظي الحلقات الموثقين</td>
                            <td><span class="rep-badge success" style="font-size:14px;"><?= $count_teachers ?> معلمين</span></td>
                        </tr>
                        <tr>
                            <td>صلاحية التحكم المتاحة لهذا الحساب</td>
                            <td><strong style="color:var(--secondary);">مدير النظام الكامل (Super Admin)</strong></td>
                        </tr>
                        <tr>
                            <td>تأمين المصادقة (Authentication State)</td>
                            <td><span style="color:var(--secondary);"><i class="fas fa-shield-halved"></i> نشط ومحمي عبر مشغلات PDO الأمانية</span></td>
                        </tr>
                    </table>
                </div>

                <!-- 7. BACKUP & RESTORE DB PANEL -->
                <div id="pane-backup" class="set-content-pane">
                    <h3 class="set-pane-title"><i class="fas fa-database"></i> النسخ الاحتياطي للأمان واسترجاع الخادم</h3>
                    
                    <!-- Trigger Download Backup -->
                    <div class="set-backup-box">
                        <h4><i class="fas fa-download"></i> تحميل نسخة احتياطية كاملة (SQL Dump)</h4>
                        <p>قم بإنشاء وتنزيل نسخة فورية تحوي كافة هياكل الجداول والبيانات المسجلة حتى هذه اللحظة للسلامة.</p>
                        <form method="POST" action="settings.php">
                    <?= csrf_field() ?>
                            <input type="hidden" name="action" value="trigger_backup">
                            <button type="submit" class="set-btn-save"><i class="fas fa-cloud-arrow-down"></i> ابدأ التنزيل الفوري الآن</button>
                        </form>
                    </div>

                    <!-- Upload and Restore Backup -->
                    <div class="set-backup-box danger">
                        <h4><i class="fas fa-triangle-exclamation"></i> رفع واستعادة قاعدة بيانات سابقة</h4>
                        <p>تنبيه خطير: هذه العملية ستقوم باستبدال كافة الجداول الحالية والبيانات المدرجة بالملف المرفوع! لا يمكن التراجع عن هذا الإجراء.</p>
                        <form method="POST" action="settings.php" enctype="multipart/form-data" onsubmit="return confirmRestoreAuthorization()">
                    <?= csrf_field() ?>
                            <input type="hidden" name="action" value="trigger_restore">
                            <div style="margin-bottom:12px;">
                                <input type="file" name="backup_file" class="set-input" accept=".sql" required>
                            </div>
                            <div style="margin-bottom:12px;"><input type="text" name="confirm_word" class="set-input" placeholder="اكتب RESTORE للتأكيد" required autocomplete="off"></div>
                            <div style="margin-bottom:12px;"><input type="password" name="admin_password" class="set-input" placeholder="كلمة مرورك الحالية" required autocomplete="current-password"></div>
                            <button type="submit" class="set-btn-danger"><i class="fas fa-cloud-arrow-up"></i> تأكيد رفع واستعادة الجداول القديمة</button>
                        </form>
                    </div>
                </div>

                <!-- 8. SYSTEM INFORMATION READ-ONLY PANEL -->
                <div id="pane-system" class="set-content-pane">
                    <h3 class="set-pane-title"><i class="fas fa-circle-info"></i> مواصفات الخادم وتفاصيل بيئة التشغيل</h3>
                    <table class="set-info-table">
                        <tr>
                            <td>إصدار النظام الإداري (System Version)</td>
                            <td><strong>v2.4.0-Stable (Production Ready)</strong></td>
                        </tr>
                        <tr>
                            <td>المطور الرئيسي (Developer Signature)</td>
                            <td><strong style="color:var(--secondary);">Alkhalil Technical Team</strong></td>
                        </tr>
                        <tr>
                            <td>إصدار لغة المعالجة المقروء (PHP Version)</td>
                            <td><?= phpversion(); ?></td>
                        </tr>
                        <tr>
                            <td>محرك نظام البيانات الأساسي</td>
                            <td>MySQL via PDO Drivers</td>
                        </tr>
                        <tr>
                            <td>توقيت الخادم الحالي (Server Time)</td>
                            <td><?= date('Y-m-d H:i:s'); ?></td>
                        </tr>
                        <tr>
                            <td>حالة الإتصال والربط الهيكلي</td>
                            <td><span class="rep-badge success"><i class="fas fa-signal"></i> متصل ويعمل بكفاءة عالية</span></td>
                        </tr>
                    </table>
                </div>

            </div>
        </div>

    </div>
</div>

<!-- Dynamic Interface Controllers Engine -->
<script src="../assets/js/dashboard.js"></script>
<script>
// SWITCH SETTINGS PANES FLUIDLY WITHOUT REFRESHES OR REDIRECTS
function switchSettingsPane(evt, tabId) {
    // Hide all tab panes
    document.querySelectorAll('.set-content-pane').forEach(pane => {
        pane.classList.remove('active');
    });

    // Remove active styles from navigation choices
    document.querySelectorAll('.set-menu-btn').forEach(btn => {
        btn.classList.remove('active');
    });

    // Display targeted panel content viewport
    document.getElementById('pane-' + tabId).classList.add('active');
    
    // Highlight trigger element button interface
    evt.currentTarget.classList.add('active');
}

// APPEND NEW INPUT FIELD FOR EXAM EVALUATION ITEMS ROW DYNAMICALLY
function addEvaluationInputField() {
    const container = document.getElementById('evaluationItemsContainer');
    
    const row = document.createElement('div');
    row.className = 'set-eval-item-row';
    
    const input = document.createElement('input');
    input.type = 'text';
    input.name = 'eval_items[]';
    input.className = 'set-input';
    input.placeholder = 'مثال: الترتيل، الأداء، المخارج...';
    input.required = true;
    
    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'set-btn-remove';
    removeBtn.innerHTML = '<i class="fas fa-trash"></i>';
    removeBtn.onclick = function() { row.remove(); };
    
    row.appendChild(input);
    row.appendChild(removeBtn);
    container.appendChild(row);
}

// SECURE DOUBLE VERIFICATION SECURITY PROMPT FOR RESTORING DB OVERWRITES
function confirmRestoreAuthorization() {
    const doubleCheck = confirm("🚨 تحذير أمني عالي الخطورة:\nهل أنت متأكد تمامًا من رغبتك في رفع هذا الملف؟ سيؤدي هذا الإجراء إلى مسح كافة البيانات الحالية بالكامل واستبدالها بالبيانات القديمة!");
    return doubleCheck;
}
</script>
</body>
</html>