<?php
require_once __DIR__ . '/../includes/session_bootstrap.php';
require_once __DIR__ . '/../includes/csrf_guard.php';
/* session started by session_bootstrap.php */
require_once('../db.php');

if (!isset($_SESSION['user_id']) || (($_SESSION['role'] ?? '') !== 'admin')) {
    header("Location: ../login.php");
    exit();
}

// Auto-ensure Table Exists
$conn->exec("
    CREATE TABLE IF NOT EXISTS expenses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        category VARCHAR(100) NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        expense_date DATE NOT NULL,
        payment_method VARCHAR(50) DEFAULT 'Cash',
        description TEXT NULL,
        recorded_by VARCHAR(100) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

// ============================================================
// ✅ DELETE EXPENSE
// ============================================================
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    try {
        $stmt = $conn->prepare("DELETE FROM expenses WHERE id = ?");
        $stmt->execute([$id]);
        $_SESSION['success_msg'] = "تم حذف المصروف بنجاح!";
    } catch (PDOException $e) {
        error_log('[admin/expenses.php] ' . $e->getMessage());
        $_SESSION['error_msg'] = "خطأ أثناء الحذف";
    }
    header("Location: expenses.php");
    exit();
}

// ============================================================
// ✅ ADD EXPENSE
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_expense') {
    $category       = trim($_POST['category'] ?? '');
    $amount         = floatval($_POST['amount'] ?? 0);
    $expense_date   = $_POST['expense_date'] ?? date('Y-m-d');
    $payment_method = $_POST['payment_method'] ?? 'Cash';
    $description    = trim($_POST['description'] ?? '');
    $recorded_by    = $_SESSION['username'] ?? 'Admin';

    if (empty($category) || $amount <= 0) {
        $_SESSION['error_msg'] = "يرجى اختيار تصنيف المصروف وإدخال مبلغ صحيح.";
    } else {
        try {
            $stmt = $conn->prepare("
                INSERT INTO expenses (category, amount, expense_date, payment_method, description, recorded_by)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$category, $amount, $expense_date, $payment_method, $description, $recorded_by]);
            $_SESSION['success_msg'] = "تم تسجيل المصروف بنجاح!";
            header("Location: expenses.php");
            exit();
        } catch (PDOException $e) {
            error_log('[admin/expenses.php] ' . $e->getMessage());
            $_SESSION['error_msg'] = "خطأ أثناء الحفظ";
            header("Location: expenses.php");
            exit();
        }
    }
    if (isset($_SESSION['error_msg'])) {
        header("Location: expenses.php");
        exit();
    }
}

// ============================================================
// ✅ UPDATE EXPENSE
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_expense') {
    $id             = intval($_POST['id'] ?? 0);
    $category       = trim($_POST['category'] ?? '');
    $amount         = floatval($_POST['amount'] ?? 0);
    $expense_date   = $_POST['expense_date'] ?? date('Y-m-d');
    $payment_method = $_POST['payment_method'] ?? 'Cash';
    $description    = trim($_POST['description'] ?? '');

    if ($id <= 0 || empty($category) || $amount <= 0) {
        $_SESSION['error_msg'] = "يرجى ملء جميع الحقول المطلوبة بشكل صحيح.";
    } else {
        try {
            $stmt = $conn->prepare("
                UPDATE expenses 
                SET category = ?, amount = ?, expense_date = ?, payment_method = ?, description = ?
                WHERE id = ?
            ");
            $stmt->execute([$category, $amount, $expense_date, $payment_method, $description, $id]);
            $_SESSION['success_msg'] = "تم تحديث المصروف بنجاح!";
        } catch (PDOException $e) {
            error_log('[admin/expenses.php] ' . $e->getMessage());
            $_SESSION['error_msg'] = "خطأ أثناء التحديث";
        }
    }
    header("Location: expenses.php");
    exit();
}

// ============================================================
// ✅ Check for session messages after redirect
// ============================================================
$success_msg = '';
$error_msg = '';

if (isset($_SESSION['success_msg'])) {
    $success_msg = $_SESSION['success_msg'];
    unset($_SESSION['success_msg']);
}

if (isset($_SESSION['error_msg'])) {
    $error_msg = $_SESSION['error_msg'];
    unset($_SESSION['error_msg']);
}

// ============================================================
// ✅ Fetch Expenses
// ============================================================
try {
    $stmt = $conn->query("SELECT * FROM expenses ORDER BY expense_date DESC, id DESC LIMIT 50");
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $expenses = [];
}

function fmt($n) { return number_format((float)$n, 2); }
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة المصروفات - معهد الخليل</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* ============================================================ */
        /* ✅ FINANCE STYLES - Embedded */
        /* ============================================================ */
        .fin-page {
            padding: 20px;
        }
        .fin-alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin: 0 0 20px 0;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .fin-alert-success {
            background: #d1e7dd;
            color: #0f5132;
            border-right: 5px solid #16a34a;
        }
        .fin-alert-error {
            background: #f8d7da;
            color: #721c24;
            border-right: 5px solid #dc3545;
        }
        .fin-alert-success {
            animation: fadeOut 5s forwards;
        }
        .fin-alert-error {
            animation: fadeOut 5s forwards;
        }
        @keyframes fadeOut {
            0% { opacity: 1; }
            70% { opacity: 1; }
            100% { opacity: 0; display: none; }
        }
        
        .fin-layout {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 20px;
            margin-top: 20px;
        }
        @media (max-width: 992px) {
            .fin-layout {
                grid-template-columns: 1fr;
            }
        }
        
        .fin-card {
            background: #fff;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,.08);
            margin-top: 20px;
        }
        .fin-card-title {
            font-size: 18px;
            font-weight: 700;
            color: #0f4c81;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f1f5f9;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .fin-form-group {
            margin-bottom: 15px;
            position: relative;
        }
        .fin-form-group label {
            display: block;
            font-weight: 600;
            color: #475569;
            margin-bottom: 5px;
            font-size: 13px;
        }
        .fin-form-group input,
        .fin-form-group select,
        .fin-form-group textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            transition: 0.3s;
            box-sizing: border-box;
        }
        .fin-form-group input:focus,
        .fin-form-group select:focus,
        .fin-form-group textarea:focus {
            border-color: #0f4c81;
            outline: none;
            box-shadow: 0 0 0 3px rgba(15, 76, 129, 0.1);
        }
        .fin-form-group textarea {
            resize: vertical;
            min-height: 80px;
        }
        
        /* ============================================================ */
        /* ✅ CUSTOM DROPDOWN STYLES */
        /* ============================================================ */
        .custom-dropdown {
            display: none;
            position: absolute;
            border: 1px solid #e2e8f0;
            background: white;
            width: 100%;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            border-radius: 8px;
            margin-top: 2px;
        }
        .custom-dropdown.show {
            display: block;
        }
        .custom-dropdown .drop-item {
            padding: 10px 12px;
            cursor: pointer;
            transition: 0.2s;
            border-bottom: 1px solid #f1f5f9;
            font-size: 14px;
        }
        .custom-dropdown .drop-item:last-child {
            border-bottom: none;
        }
        .custom-dropdown .drop-item:hover {
            background: #f1f5f9;
            color: #0f4c81;
        }
        .custom-dropdown .drop-item.active {
            background: #dbeafe;
            color: #0f4c81;
            font-weight: 600;
        }
        .custom-dropdown .no-results {
            padding: 10px 12px;
            color: #94a3b8;
            text-align: center;
            font-size: 13px;
        }
        
        .fin-btn-save {
            background: #16a34a;
            color: #fff;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 14px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: 0.3s;
        }
        .fin-btn-save:hover {
            background: #128a3a;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(22, 163, 74, 0.3);
        }
        
        .fin-panel {
            background: #fff;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,.08);
            margin-top: 20px;
        }
        .fin-table-wrap {
            overflow-x: auto;
        }
        .fin-table {
            width: 100%;
            border-collapse: collapse;
            text-align: right;
            font-size: 14px;
        }
        .fin-table th {
            background: #0f4c81;
            color: #fff;
            padding: 12px 15px;
            font-weight: 600;
        }
        .fin-table th:first-child { border-top-right-radius: 10px; }
        .fin-table th:last-child { border-top-left-radius: 10px; }
        .fin-table td {
            padding: 10px 15px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }
        .fin-table tbody tr:hover td {
            background: #f8fafc;
        }
        .fin-amount-out {
            color: #dc3545;
            font-weight: 700;
        }
        .fin-empty {
            text-align: center;
            padding: 30px !important;
            color: #94a3b8;
            font-weight: 500;
        }
        
        /* ============================================================ */
        /* ✅ ACTION BUTTONS */
        /* ============================================================ */
        .action-btns {
            display: flex;
            gap: 6px;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
        }
        .action-btns .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            padding: 5px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 600;
            font-size: 12px;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .action-btns .btn-edit {
            background: #0f4c81;
            color: #fff;
        }
        .action-btns .btn-edit:hover {
            background: #0a3a5e;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(15, 76, 129, 0.3);
        }
        .action-btns .btn-delete {
            background: #dc3545;
            color: #fff;
        }
        .action-btns .btn-delete:hover {
            background: #b02a37;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.3);
        }
        
        /* ============================================================ */
        /* ✅ MODAL STYLES */
        /* ============================================================ */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            justify-content: center;
            align-items: center;
        }
        .modal-overlay.show {
            display: flex;
        }
        .modal-content {
            background: #fff;
            border-radius: 15px;
            padding: 30px;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            animation: slideIn 0.3s ease;
        }
        @keyframes slideIn {
            from {
                transform: translateY(-30px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #f1f5f9;
            padding-bottom: 15px;
        }
        .modal-header h3 {
            color: #0f4c81;
            margin: 0;
            font-size: 20px;
        }
        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            color: #64748b;
            cursor: pointer;
            transition: 0.3s;
        }
        .modal-close:hover {
            color: #dc3545;
            transform: rotate(90deg);
        }
        
        /* Delete Modal */
        .delete-modal .modal-content {
            max-width: 400px;
            text-align: center;
        }
        .delete-modal .modal-icon {
            font-size: 48px;
            color: #dc3545;
            margin-bottom: 15px;
        }
        .delete-modal .modal-text {
            font-size: 16px;
            color: #475569;
            margin-bottom: 20px;
        }
        .delete-modal .modal-btns {
            display: flex;
            gap: 10px;
            justify-content: center;
        }
        .delete-modal .modal-btns .btn {
            padding: 10px 24px;
            border-radius: 8px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: 0.3s;
        }
        .delete-modal .modal-btns .btn-cancel {
            background: #e2e8f0;
            color: #475569;
        }
        .delete-modal .modal-btns .btn-cancel:hover {
            background: #cbd5e1;
        }
        .delete-modal .modal-btns .btn-confirm {
            background: #dc3545;
            color: #fff;
            text-decoration: none;
        }
        .delete-modal .modal-btns .btn-confirm:hover {
            background: #b02a37;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.3);
        }
        
        /* Mobile responsive */
        @media (max-width: 576px) {
            .fin-card,
            .fin-panel {
                padding: 15px;
            }
            .fin-table th,
            .fin-table td {
                padding: 8px 10px;
                font-size: 12px;
            }
            .action-btns .btn {
                padding: 4px 8px;
                font-size: 11px;
            }
            .modal-content {
                padding: 20px;
                width: 95%;
            }
        }
    </style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content fin-page">
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2><i class="fas fa-receipt"></i> إدارة المصروفات التشغيلية</h2>
        <div class="profile">
            <i class="fas fa-user"></i>
            <span><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span>
        </div>
    </header>

    <?php if ($success_msg): ?>
        <div class="fin-alert fin-alert-success"><i class="fas fa-circle-check"></i> <?= htmlspecialchars($success_msg) ?></div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="fin-alert fin-alert-error"><i class="fas fa-triangle-exclamation"></i> <?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <div class="fin-layout">
        <!-- ADD FORM -->
        <div class="fin-card" style="margin-top:0;">
            <div class="fin-card-title"><i class="fas fa-plus-circle"></i> تسجيل مصروف جديد</div>
            <form action="expenses.php" method="POST" id="addForm">
                <input type="hidden" name="action" value="add_expense">

                <div class="fin-form-group">
                    <label>تصنيف المصروف</label>
                    <input type="text" name="category" id="add_category" 
                           placeholder="-- اختر أو اكتب التصنيف --" required autocomplete="off">
                    <div class="custom-dropdown" id="add_dropdown">
                        <div class="drop-item" data-val="Office Supplies">مستلزمات مكتبية</div>
                        <div class="drop-item" data-val="Electricity">كهرباء</div>
                        <div class="drop-item" data-val="Water">ماء</div>
                        <div class="drop-item" data-val="Internet">إنترنت</div>
                        <div class="drop-item" data-val="Cleaning">نظافة</div>
                        <div class="drop-item" data-val="Maintenance">صيانة</div>
                        <div class="drop-item" data-val="Teacher Incentives">حوافز ومكافآت معلمين</div>
                        <div class="drop-item" data-val="Furniture">أثاث ومعدات</div>
                        <div class="drop-item" data-val="Events">فعاليات وأنشطة</div>
                        <div class="drop-item" data-val="Transportation">مواصلات ونقل</div>
                        <div class="drop-item" data-val="Other">مصروفات أخرى</div>
                    </div>
                </div>

                <div class="fin-form-group">
                    <label>المبلغ ($)</label>
                    <input type="number" step="0.01" name="amount" placeholder="0.00" required>
                </div>

                <div class="fin-form-group">
                    <label>تاريخ المصروف</label>
                    <input type="date" name="expense_date" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="fin-form-group">
                    <label>طريقة الدفع</label>
                    <select name="payment_method">
                        <option value="Cash">نقداً</option>
                        <option value="EVC Plus">EVC Plus</option>
                        <option value="Bank Transfer">تحويل بنكي</option>
                    </select>
                </div>

                <div class="fin-form-group">
                    <label>الوصف / البيان</label>
                    <textarea name="description" placeholder="توضيح تفاصيل المصروف..."></textarea>
                </div>

                <button type="submit" class="fin-btn-save" style="width:100%; justify-content:center;">
                    <i class="fas fa-check"></i> حفظ المصروف
                </button>
            </form>
        </div>

        <!-- EXPENSE HISTORY TABLE -->
        <div class="fin-panel">
            <div class="fin-card-title"><i class="fas fa-list"></i> سجل المصروفات الأخير</div>
            <div class="fin-table-wrap">
                <table class="fin-table">
                    <thead>
                        <tr>
                            <th>التصنيف</th>
                            <th>المبلغ</th>
                            <th>التاريخ</th>
                            <th>الوصف</th>
                            <th>المسجل</th>
                            <th style="text-align:center;">الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($expenses)): ?>
                            <tr><td colspan="6" class="fin-empty">لا توجد مصروفات مسجلة بعد.</td></tr>
                        <?php else: foreach ($expenses as $ex): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($ex['category']) ?></strong></td>
                                <td class="fin-amount-out">$<?= fmt($ex['amount']) ?></td>
                                <td><?= htmlspecialchars($ex['expense_date']) ?></td>
                                <td><?= htmlspecialchars($ex['description'] ?? '-') ?></td>
                                <td><small><?= htmlspecialchars($ex['recorded_by']) ?></small></td>
                                <td>
                                    <div class="action-btns">
                                        <button class="btn btn-edit" onclick="openEditModal(<?= $ex['id'] ?>)">
                                            <i class="fas fa-edit"></i> تعديل
                                        </button>
                                        <button class="btn btn-delete" onclick="openDeleteModal(<?= $ex['id'] ?>)">
                                            <i class="fas fa-trash"></i> حذف
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- ✅ EDIT MODAL (Built-in, no external file needed) -->
<!-- ============================================================ -->
<div class="modal-overlay" id="editModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fas fa-edit" style="color: #0f4c81;"></i> تعديل المصروف</h3>
            <button class="modal-close" onclick="closeEditModal()">&times;</button>
        </div>
        <form action="expenses.php" method="POST" id="editForm">
            <input type="hidden" name="action" value="update_expense">
            <input type="hidden" name="id" id="edit_id">

            <div class="fin-form-group">
                <label>تصنيف المصروف</label>
                <input type="text" name="category" id="edit_category" 
                       placeholder="-- اختر أو اكتب التصنيف --" required autocomplete="off">
                <div class="custom-dropdown" id="edit_dropdown">
                    <div class="drop-item" data-val="Office Supplies">مستلزمات مكتبية</div>
                    <div class="drop-item" data-val="Electricity">كهرباء</div>
                    <div class="drop-item" data-val="Water">ماء</div>
                    <div class="drop-item" data-val="Internet">إنترنت</div>
                    <div class="drop-item" data-val="Cleaning">نظافة</div>
                    <div class="drop-item" data-val="Maintenance">صيانة</div>
                    <div class="drop-item" data-val="Teacher Incentives">حوافز ومكافآت معلمين</div>
                    <div class="drop-item" data-val="Furniture">أثاث ومعدات</div>
                    <div class="drop-item" data-val="Events">فعاليات وأنشطة</div>
                    <div class="drop-item" data-val="Transportation">مواصلات ونقل</div>
                    <div class="drop-item" data-val="Other">مصروفات أخرى</div>
                </div>
            </div>

            <div class="fin-form-group">
                <label>المبلغ ($)</label>
                <input type="number" step="0.01" name="amount" id="edit_amount" placeholder="0.00" required>
            </div>

            <div class="fin-form-group">
                <label>تاريخ المصروف</label>
                <input type="date" name="expense_date" id="edit_expense_date" required>
            </div>

            <div class="fin-form-group">
                <label>طريقة الدفع</label>
                <select name="payment_method" id="edit_payment_method">
                    <option value="Cash">نقداً</option>
                    <option value="EVC Plus">EVC Plus</option>
                    <option value="Bank Transfer">تحويل بنكي</option>
                </select>
            </div>

            <div class="fin-form-group">
                <label>الوصف / البيان</label>
                <textarea name="description" id="edit_description" placeholder="توضيح تفاصيل المصروف..."></textarea>
            </div>

            <button type="submit" class="fin-btn-save" style="width:100%; justify-content:center;">
                <i class="fas fa-save"></i> تحديث المصروف
            </button>
        </form>
    </div>
</div>

<!-- ============================================================ -->
<!-- ✅ DELETE CONFIRMATION MODAL -->
<!-- ============================================================ -->
<div class="modal-overlay delete-modal" id="deleteModal">
    <div class="modal-content">
        <div class="modal-header" style="border-bottom: none; padding-bottom: 0;">
            <h3 style="color: #dc3545;"><i class="fas fa-trash"></i> تأكيد الحذف</h3>
            <button class="modal-close" onclick="closeDeleteModal()">&times;</button>
        </div>
        <div class="modal-icon">
            <i class="fas fa-exclamation-circle"></i>
        </div>
        <div class="modal-text">
            هل أنت متأكد من حذف هذا المصروف؟<br>
            <span style="font-size: 14px; color: #94a3b8;">هذا الإجراء لا يمكن التراجع عنه.</span>
        </div>
        <div class="modal-btns">
            <button class="btn btn-cancel" onclick="closeDeleteModal()">
                <i class="fas fa-times"></i> إلغاء
            </button>
            <a href="#" id="deleteConfirmBtn" class="btn btn-confirm">
                <i class="fas fa-trash"></i> حذف
            </a>
        </div>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
    // ============================================================
    // ✅ CUSTOM DROPDOWN FUNCTIONS
    // ============================================================
    
    // Create dropdown functionality for a specific input
    function initDropdown(inputId, dropdownId) {
        const input = document.getElementById(inputId);
        const dropdown = document.getElementById(dropdownId);
        const items = dropdown.querySelectorAll('.drop-item');
        
        // Show dropdown on focus
        input.addEventListener('focus', function() {
            dropdown.classList.add('show');
            filterItems(this.value);
        });
        
        // Hide dropdown on blur (with delay)
        input.addEventListener('blur', function() {
            setTimeout(function() {
                dropdown.classList.remove('show');
            }, 200);
        });
        
        // Filter items on input
        input.addEventListener('input', function() {
            filterItems(this.value);
        });
        
        // Handle clicking on dropdown items
        items.forEach(function(item) {
            item.addEventListener('click', function() {
                input.value = this.getAttribute('data-val');
                dropdown.classList.remove('show');
                input.focus();
            });
        });
        
        function filterItems(searchText) {
            const search = searchText.toLowerCase().trim();
            let hasResults = false;
            
            items.forEach(function(item) {
                const text = item.textContent.toLowerCase();
                const val = item.getAttribute('data-val').toLowerCase();
                
                if (search === '' || text.includes(search) || val.includes(search)) {
                    item.style.display = 'block';
                    hasResults = true;
                } else {
                    item.style.display = 'none';
                }
            });
            
            // Show "no results" if needed
            let noResults = dropdown.querySelector('.no-results');
            if (!hasResults) {
                if (!noResults) {
                    noResults = document.createElement('div');
                    noResults.className = 'no-results';
                    noResults.textContent = 'لا توجد نتائج مطابقة';
                    dropdown.appendChild(noResults);
                }
                noResults.style.display = 'block';
            } else if (noResults) {
                noResults.style.display = 'none';
            }
        }
    }
    
    // Initialize dropdowns on page load
    document.addEventListener('DOMContentLoaded', function() {
        initDropdown('add_category', 'add_dropdown');
        initDropdown('edit_category', 'edit_dropdown');
    });
    
    // ============================================================
    // ✅ EDIT MODAL FUNCTIONS
    // ============================================================
    function openEditModal(id) {
        const row = document.querySelector(`button[onclick="openEditModal(${id})"]`).closest('tr');
        const cells = row.querySelectorAll('td');
        
        const category = cells[0].textContent.trim();
        const amount = cells[1].textContent.replace('$', '').trim();
        const date = cells[2].textContent.trim();
        const description = cells[3].textContent.trim() === '-' ? '' : cells[3].textContent.trim();
        const paymentMethod = cells[4].textContent.trim();
        
        document.getElementById('edit_id').value = id;
        document.getElementById('edit_category').value = category;
        document.getElementById('edit_amount').value = amount;
        document.getElementById('edit_expense_date').value = date;
        document.getElementById('edit_description').value = description;
        
        const paymentSelect = document.getElementById('edit_payment_method');
        const paymentOptions = paymentSelect.options;
        for (let i = 0; i < paymentOptions.length; i++) {
            if (paymentOptions[i].text === paymentMethod || paymentOptions[i].value === paymentMethod) {
                paymentSelect.selectedIndex = i;
                break;
            }
        }
        
        document.getElementById('editModal').classList.add('show');
        document.body.style.overflow = 'hidden';
    }
    
    function closeEditModal() {
        document.getElementById('editModal').classList.remove('show');
        document.body.style.overflow = '';
    }
    
    // ============================================================
    // ✅ DELETE MODAL FUNCTIONS
    // ============================================================
    function openDeleteModal(id) {
        document.getElementById('deleteModal').classList.add('show');
        document.body.style.overflow = 'hidden';
        document.getElementById('deleteConfirmBtn').href = `expenses.php?action=delete&id=${id}`;
    }
    
    function closeDeleteModal() {
        document.getElementById('deleteModal').classList.remove('show');
        document.body.style.overflow = '';
    }
    
    // ============================================================
    // ✅ CLOSE MODALS ON ESC KEY
    // ============================================================
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeEditModal();
            closeDeleteModal();
        }
    });
    
    // ============================================================
    // ✅ CLOSE MODALS ON CLICK OUTSIDE
    // ============================================================
    document.getElementById('editModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeEditModal();
        }
    });
    
    document.getElementById('deleteModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeDeleteModal();
        }
    });
</script>

</body>
</html>