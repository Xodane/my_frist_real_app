<?php
// =========================================================================
// 1. XAQIIJINTA AMNIGA IYO XIRIIRKA DATABASE-KA
// =========================================================================
// Wac faylashan si loo xaqijiyo in qofku login ku jiro iyo in DB-ga ku xiran yahay
require_once '../includes/auth.php'; 
require_once '../db.php';

// Hubi in isticmaalaha nidaamka soo galay uu yahay 'teacher' (Macalin)
if (($_SESSION['role'] ?? '') !== 'teacher') {
    header("Location: ../login.php");
    exit();
}

// Soo qaado ID-ga Macalinka ee ku kaydsan Session-ka
$user_id = $_SESSION['user_id'];
$error_message = '';
$students = [];
$class_name = '';

try {
    // =========================================================================
    // 2. SOO FURI FASALKA UU MACALINKU MAS'UULKA KA YAHAY
    // =========================================================================
    $stmt_class = $conn->prepare("
        SELECT t.class_id, c.class_name 
        FROM teachers t
        LEFT JOIN classes c ON t.class_id = c.id
        WHERE t.user_id = ?
    ");
    $stmt_class->execute([$user_id]);
    $teacher_class = $stmt_class->fetch(PDO::FETCH_ASSOC);

    // Haddii macalinku uu fasal u xiran yahay, soo qaad xogta ardayda fasalkaas
    if ($teacher_class && !empty($teacher_class['class_id'])) {
        $class_id = $teacher_class['class_id'];
        $class_name = $teacher_class['class_name'];

        // =========================================================================
        // 3. SOO XAREENDA LIISKA ARDAYDA FASALKAAN KALIYA
        // =========================================================================
        $stmt_students = $conn->prepare("
            SELECT id, student_code, full_name, gender, status 
            FROM students 
            WHERE class_id = ? AND status = 'active'
            ORDER BY full_name ASC
        ");
        $stmt_students->execute([$class_id]);
        $students = $stmt_students->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $error_message = "تنبيه: لم يتم ربط حسابك بأي فصل دراسي حالياً لرؤية الطلاب.";
    }

} catch (PDOException $e) {
    error_log('[teacher/students.php] ' . $e->getMessage());
    $error_message = "خطأ في قاعدة البيانات";
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>طلاب الفصل | Alkhalil System</title>
    
    <!-- Link-yada CSS-ka iyo FontAwesome Icons -->
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <style>
        /* =========================================================================
           4. STYLES-KA DADKA IYO SHAXDA (CSS RESPONSIVE DESIGN)
           ========================================================================= */
        .students-table-container {
            background: #ffffff;
            padding: 25px;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
            margin: 20px;
        }

        .table-header-flex {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .custom-table {
            width: 100%;
            border-collapse: collapse;
            text-align: right;
        }

        .custom-table th {
            background-color: #f8fafc;
            color: #475569;
            padding: 14px 16px;
            font-size: 13px;
            border-bottom: 2px solid #e2e8f0;
            font-weight: 700;
        }

        .custom-table td {
            padding: 14px 16px;
            border-bottom: 1px solid #f1f5f9;
            color: #334155;
            font-size: 14px;
            vertical-align: middle;
        }

        .custom-table tbody tr:hover {
            background-color: #f8fafc;
            transition: background 0.2s ease;
        }

        /* Qaybta Naqshadeynta Jinsiga (Gender Badges) */
        .badge-gender {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .gender-male { 
            background: #e0f2fe; 
            color: #0369a1; 
        }
        .gender-female { 
            background: #fce7f3; 
            color: #be185d; 
        }

        /* Qaybta Xaaladda Ardayga (Status) */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 600;
        }
        .status-active { color: #16a34a; }
        .status-inactive { color: #94a3b8; }

        .alert-bar {
            background: #fee2e2; 
            color: #991b1b; 
            padding: 15px; 
            border-radius: 12px;
            margin: 20px; 
            border-right: 5px solid #dc3545; 
            font-weight: bold;
        }
        
        .no-data {
            text-align: center; 
            color: #94a3b8; 
            padding: 40px 20px; 
            font-size: 15px;
        }
    </style>
</head>

<body>

    <!-- Wac Sidebar-ka Macalinka -->
    <?php include('../includes/sidebar_teacher.php'); ?>

    <div class="main-content">
        
        <!-- Topbar Area -->
        <header class="topbar">
            <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
            <div class="search-box">
                <i class="fas fa-search" style="color: #94A3B8;"></i>
                <input type="text" id="studentSearch" placeholder="بحث عن اسم طالب...">
            </div>
            <div class="header-right">
                <div class="profile">
                    <i class="fas fa-chalkboard-user"></i>
                    <span><?= htmlspecialchars($class_name) ?></span>
                </div>
            </div>
        </header>

        <!-- Muujinta Digniinta haddii ay cillad jirto -->
        <?php if (!empty($error_message)): ?>
            <div class="alert-bar">
                <i class="fas fa-triangle-exclamation"></i> <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <!-- Shaxda Liiska Ardayda -->
        <div class="students-table-container">
            <div class="table-header-flex">
                <div>
                    <h3 style="margin: 0; color: #0f4c81; font-size: 18px;">قائمة طلاب الفصل</h3>
                    <p style="margin: 4px 0 0 0; color: #64748b; font-size: 13px;">عرض أركان الطلاب المسجلين بك.</p>
                </div>
                <span style="background: #16a34a; color: white; padding: 6px 16px; border-radius: 30px; font-size: 13px; font-weight: bold;">
                    إجمالي الطلاب: <?= count($students) ?>
                </span>
            </div>

            <?php if (count($students) > 0): ?>
                <div style="overflow-x: auto;">
                    <table class="custom-table" id="studentsTable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>كود الطالب</th>
                                <th>اسم الطالب بالكامل</th>
                                <th>الجنس</th>
                                <th>الحالة</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $counter = 1; ?>
                            <?php foreach ($students as $student): ?>
                                <?php 
                                    // =========================================================================
                                    // 5. SOLVING THE GENDER BUG (XALLINTA DHIBAATOOYINKA JINSIGA)
                                    // =========================================================================
                                    // strtolower() waxay xaraf kasta ka dhigaysaa yar ('Male' -> 'male')
                                    // trim() waxay baxshaa spacio-yada dheeraadka ah
                                    $gender_val = strtolower(trim($student['gender'] ?? ''));
                                    
                                    // Hubi haddii uu yahay Wiil (male, m, ama ذكر)
                                    $is_male = in_array($gender_val, ['male', 'm', 'ذكر']);
                                ?>
                                <tr>
                                    <td><?= $counter++ ?></td>
                                    <td style="font-weight: bold; color: #0f4c81;"><?= htmlspecialchars($student['student_code']) ?></td>
                                    <td style="font-weight: 600;"><?= htmlspecialchars($student['full_name']) ?></td>
                                    
                                    <!-- Muujinta Jinsiga iyadoo la raacayo Shardiga saxda ah -->
                                    <td>
                                        <?php if ($is_male): ?>
                                            <span class="badge-gender gender-male">
                                                <i class="fas fa-mars"></i> ذكر
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-gender gender-female">
                                                <i class="fas fa-venus"></i> أنثى
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Muujinta Xaaladda Ardayga (Active / Inactive) -->
                                    <td>
                                        <span class="status-badge <?= ($student['status'] == 'active') ? 'status-active' : 'status-inactive' ?>">
                                            <i class="fas fa-circle" style="font-size: 7px;"></i>
                                            <?= ($student['status'] == 'active') ? 'نشط' : 'غير نشط' ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="no-data">
                    <i class="fas fa-folder-open" style="font-size: 36px; margin-bottom: 10px; display: block; color: #cbd5e1;"></i>
                    لا يوجد طلاب مسجلين في هذا الفصل حالياً.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- JavaScript-ka Raadinta Tooska ah (Live Search) -->
    <script src="../assets/js/dashboard.js"></script>
    <script>
        // JS-ka loogu dhex raadinayo magacyada ardayda
        document.getElementById('studentSearch').addEventListener('keyup', function() {
            let filter = this.value.toLowerCase();
            let rows = document.querySelectorAll('#studentsTable tbody tr');
            
            rows.forEach(row => {
                let nameColumn = row.getElementsByTagName('td')[2]; // Tiirka Magaca Ardayga
                if (nameColumn) {
                    let textValue = nameColumn.textContent || nameColumn.innerText;
                    if (textValue.toLowerCase().indexOf(filter) > -1) {
                        row.style.display = "";
                    } else {
                        row.style.display = "none";
                    }
                }
            });
        });
    </script>
</body>
</html>