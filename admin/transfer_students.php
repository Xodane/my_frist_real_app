<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
// 1. Hubi amniga nidaamka iyo Session-ka
if (session_status() === PHP_SESSION_NONE) {
    /* session started by session_bootstrap.php */

require_once __DIR__ . '/../includes/csrf.php';
}

// Haddii qofku uusan soo gelin nidaamka (Log-in) dib ugu celi boga login-ka
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit();
}

require_once '../db.php';

$message = '';
$error = '';
$current_user_id = $_SESSION['user_id']; 

/*
|--------------------------------------------------------------------------
| Fetch Active Classes with Student Counts
|--------------------------------------------------------------------------
*/
$stmtClasses = $conn->query("
    SELECT c.id, c.class_name, c.class_code, COUNT(s.id) as current_students
    FROM classes c
    LEFT JOIN students s ON c.id = s.class_id AND s.status = 'active'
    WHERE c.status = 'active'
    GROUP BY c.id
    ORDER BY c.class_name ASC
");
$classes = $stmtClasses->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| AJAX Endpoint: Fetch students securely
|--------------------------------------------------------------------------
*/
if (isset($_GET['action']) && $_GET['action'] === 'get_students') {
    header('Content-Type: application/json');
    $class_id = intval($_GET['class_id'] ?? 0);
    
    $stmt = $conn->prepare("SELECT id, student_code, full_name, gender FROM students WHERE class_id = ? AND status = 'active' ORDER BY full_name ASC");
    $stmt->execute([$class_id]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($students);
    exit;
}

/*
|--------------------------------------------------------------------------
| Process Transfer Request
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['transfer_students'])) {
    $from_class_id = intval($_POST['from_class'] ?? 0);
    $to_class_id = intval($_POST['to_class'] ?? 0);
    $selected_students = array_map('intval', $_POST['students'] ?? []);
    $notes = trim($_POST['notes'] ?? 'تم النقل عن طريق نظام النقل الجماعي');

    if ($from_class_id === $to_class_id) {
        $error = "خطأ: لا يمكن نقل الطلاب إلى نفس فصلهم الحالي!";
    } elseif (empty($selected_students)) {
        $error = "تنبيه: يرجى اختيار طالب واحد على الأقل لإتمام العملية.";
    } else {
        try {
            $conn->beginTransaction();

            // 1. Samee wareejinta ardayda (Bulk Update)
            $placeholders = implode(',', array_fill(0, count($selected_students), '?'));
            $sql_update = "UPDATE students SET class_id = ? WHERE id IN ($placeholders) AND class_id = ?";
            $params = array_merge([$to_class_id], $selected_students, [$from_class_id]);
            
            $stmtUpdate = $conn->prepare($sql_update);
            $stmtUpdate->execute($params);

            // 2. Kaydi Logs-ka (Waxaa la isticmaalay tiirarkaaga saxda ah ee Shaxda)
            $sql_log = "INSERT INTO student_transfers (student_id, from_class_id, to_class_id, transfer_date, notes, transferred_by) VALUES (?, ?, ?, NOW(), ?, ?)";
            $stmtLog = $conn->prepare($sql_log);
            
            foreach ($selected_students as $st_id) {
                $stmtLog->execute([$st_id, $from_class_id, $to_class_id, $notes, $current_user_id]);
            }

            $conn->commit();
            $_SESSION['msg'] = "تم نقل " . count($selected_students) . " من الطلاب بنجاح وتوثيق العملية.";
            header("Location: transfer_students.php");
            exit;
        } catch (Exception $e) {
            $conn->rollBack();
            error_log('[admin/transfer_students.php] ' . $e->getMessage());
            $error = "فشلت العملية";
        }
    }
}

// Soo qaado fariinta guusha haddii ay session-ka ku jirto redirectional ka dib
if (isset($_SESSION['msg'])) {
    $message = $_SESSION['msg'];
    unset($_SESSION['msg']);
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام النقل الجماعي للطلاب</title>
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        .main-content {
            margin-right: 280px;
            padding: 30px;
            margin-top: 20px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            margin-top: 20px;
        }

        .card {
            background: #fff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .08);
        }

        .page-title {
            color: #0f4c81;
            margin: 0;
            font-size: 22px;
        }

        .row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #444;
            font-size: 14px;
        }

        input, select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #dcdcdc;
            border-radius: 8px;
            box-sizing: border-box;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        input:focus, select:focus {
            border-color: #0f4c81;
            outline: none;
            box-shadow: 0 0 5px rgba(15, 76, 129, 0.2);
        }

        .btn-container {
            margin-top: 25px;
            display: flex;
            gap: 10px;
        }

        .btn-custom {
            padding: 8px 18px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: all 0.2s ease-in-out;
            border: none;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }

        .btn-save {
            background: #0f4c81;
            color: white;
        }

        .btn-save:hover {
            background: #0b3861;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(15, 76, 129, 0.25);
        }

        .btn-cancel {
            background: #f1f3f5;
            color: #495057;
            border: 1px solid #dee2e6;
        }

        .btn-cancel:hover {
            background: #e9ecef;
            color: #212529;
            transform: translateY(-1px);
        }

        /* 🌟 Badhamada Madaxa Sare (Header Back Button) */
        .btn-back-header {
            padding: 6px 14px;
            font-size: 12px;
            background: #fff;
            color: #6c757d;
            border: 1px solid #ced4da;
            border-radius: 6px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.2s;
        }

        .btn-back-header:hover {
            background: #f8f9fa;
            color: #343a40;
            border-color: #adb5bd;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .success-msg {
            background: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .student-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        .student-table th, .student-table td {
            padding: 12px;
            text-align: right;
            border-bottom: 1px solid #dee2e6;
        }

        .student-table th {
            background: #f8f9fa;
            color: #333;
        }
    </style>
</head>

<body>

    <?php include '../includes/sidebar.php'; ?>

    <div class="main-content">

        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <h2> نظام النقل الجماعي للطلاب... </h2>
           <!-- <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" placeholder="ابحث هنا...">
            </div>-->
            <div class="header-right">
                <!--<div class="notification-wrapper">
                    <button class="notification-btn" id="notificationBtn">
                        <i class="fas fa-bell"></i>
                        <span class="notification-badge">3</span>
                    </button>
                    <div class="notification-menu" id="notificationMenu">
                        <div class="notification-header">الإشعارات</div>
                        <a href="#"><i class="fas fa-user-plus"></i> تم تسجيل طالب جديد</a>
                        <a href="#"><i class="fas fa-money-bill"></i> تم دفع الرسوم</a>
                    </div>
                </div>-->
                <div class="profile-wrapper">
                    <div class="profile" id="profileBtn">
                        <i class="fas fa-user"></i>
                        <span><?php echo htmlspecialchars($_SESSION['username'] ?? 'المدير'); ?></span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="profile-menu" id="profileMenu">
                        <a href="#"><i class="fas fa-user"></i> الملف الشخصي</a>
                        <form method="post" action="../logout.php" style="display:inline;margin:0;padding:0;">
    <?= csrf_field(); ?>
    <button type="submit" style="all:unset;display:inline-flex;align-items:center;gap:8px;width:100%;box-sizing:border-box;cursor:pointer;color:inherit;font:inherit;text-align:inherit;">
<i class="fas fa-sign-out-alt"></i> تسجيل الخروج
    </button>
</form>
                    </div>
                </div>
            </div>
        </header>

        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-exchange-alt" style="color: #0f4c81;"></i> نظام النقل الجماعي للطلاب</h2>
            <a href="class_list.php" class="btn-back-header"><i class="fas fa-arrow-right"></i> العودة للقائمة</a>
        </div>

        <?php if ($error): ?>
            <div class="error"><i class="fas fa-exclamation-circle"></i> <?= $error ?></div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="success-msg"><i class="fas fa-check-circle"></i> <?= $message ?></div>
        <?php endif; ?>

        <div class="card">
            <form method="POST" id="mainTransferForm">
                <div class="row">
                    
                    <div class="form-group">
                        <label>من الفصل الحالي</label>
                        <select name="from_class" id="from_class" required>
                            <option value="">-- اختر الفصل المراد النقل منه --</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?= $class['id'] ?>">
                                    <?= htmlspecialchars($class['class_name']) ?> [<?= $class['current_students'] ?> طالب]
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>إلى الفصل المستهدف</label>
                        <select name="to_class" id="to_class" required>
                            <option value="">-- اختر الفصل الجديد للطلاب --</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?= $class['id'] ?>">
                                    <?= htmlspecialchars($class['class_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                </div>

                <div class="form-group" style="margin-top: 15px;">
                    <label>ملاحظات حول عملية النقل</label>
                    <input type="text" name="notes" placeholder="مثال: ترفيع الطلاب إلى المرحلة التالية" value="تم النقل عن طريق نظام النقل الجماعي">
                </div>

                <div id="studentsWrapper" style="display: none; border: 1px solid #dee2e6; border-radius: 8px; padding: 20px; margin-top: 25px; background: #fff;">
                    <div style="margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center;">
                        <input type="text" id="tableSearch" placeholder="بحث سريع باسم الطالب للفرز..." style="width: 280px;">
                        <label style="font-weight: bold; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                            <input type="checkbox" id="selectAllStudents" style="width: auto;"> تحديد جميع الطلاب
                        </label>
                    </div>
                    
                    <table class="student-table">
                        <thead>
                            <tr>
                                <th style="width: 50px;">إشارة</th>
                                <th style="width: 150px;">كود الطالب</th>
                                <th>اسم الطالب الكامل</th>
                                <th style="width: 120px;">الجنس</th>
                            </tr>
                        </thead>
                        <tbody id="studentsTableBody"></tbody>
                    </table>
                </div>

                <div class="btn-container">
                    <button type="submit" name="transfer_students" class="btn-custom btn-save"><i class="fas fa-check"></i> تنفيذ ونقل الطلاب</button>
                    <a href="class_list.php" class="btn-custom btn-cancel"><i class="fas fa-times"></i> إلغاء والعودة</a>
                </div>
            </form>
        </div>

    </div>

    <script src="../assets/js/dashboard.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const fromClassSelect = document.getElementById('from_class');
        const studentsWrapper = document.getElementById('studentsWrapper');
        const studentsTableBody = document.getElementById('studentsTableBody');
        const selectAllCheck = document.getElementById('selectAllStudents');
        const searchInput = document.getElementById('tableSearch');

        fromClassSelect.addEventListener('change', function() {
            const classId = this.value;
            if (!classId) {
                studentsWrapper.style.display = 'none';
                return;
            }

            fetch(`transfer_students.php?action=get_students&class_id=${classId}`)
                .then(res => res.json())
                .then(data => {
                    studentsTableBody.innerHTML = '';
                    selectAllCheck.checked = false;

                    if (data.length === 0) {
                        studentsTableBody.innerHTML = `<tr><td colspan="4" style="text-align:center; padding:20px; color:#999;">لا يوجد طلاب نشطين في هذا الفصل حالياً.</td></tr>`;
                    } else {
                        data.forEach(st => {
                            const genderText = st.gender === 'Male' ? 'ذكر' : 'أنثى';
                            const row = `
                                <tr class="student-row">
                                    <td><input type="checkbox" name="students[]" value="${st.id}" class="student-checkbox" style="width:auto;"></td>
                                    <td><strong>${st.student_code}</strong></td>
                                    <td class="student-name">${st.full_name}</td>
                                    <td>${genderText}</td>
                                </tr>
                            `;
                            studentsTableBody.insertAdjacentHTML('beforeend', row);
                        });
                    }
                    studentsWrapper.style.display = 'block';
                });
        });

        selectAllCheck.addEventListener('change', function() {
            document.querySelectorAll('.student-checkbox').forEach(cb => {
                if(cb.closest('tr').style.display !== 'none') cb.checked = this.checked;
            });
        });

        searchInput.addEventListener('input', function() {
            const term = this.value.toLowerCase().trim();
            document.querySelectorAll('.student-row').forEach(row => {
                const name = row.querySelector('.student-name').textContent.toLowerCase();
                row.style.display = name.includes(term) ? '' : 'none';
            });
        });
    });
    </script>
</body>
</html>