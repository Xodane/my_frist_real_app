<?php
require_once('../db.php');
require_once('../includes/auth.php');      // session + login check + role (admin-only, folder-based) + security headers + CSRF helpers

require_once __DIR__ . '/../includes/csrf.php';
require_once('../includes/exam_functions.php');

$filters = [
    'search'      => trim($_GET['search'] ?? ''),
    'class_id'    => $_GET['class_id'] ?? '',
    'template_id' => $_GET['template_id'] ?? '',
    'status'      => $_GET['status'] ?? '',
    'date_from'   => $_GET['date_from'] ?? '',
    'date_to'     => $_GET['date_to'] ?? '',
];

$results = examGetResultsList($conn, $filters);
$classes = $conn->query("SELECT id, class_name FROM classes ORDER BY class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$templates = examGetTemplates($conn);

// Quick Statistics Calculations
$total_count = count($results);
$completed_count = 0;
$pending_count = 0;
$total_scores = 0;
$scored_count = 0;

foreach ($results as $res) {
    if ($res['status'] === 'completed') {
        $completed_count++;
    } else {
        $pending_count++;
    }
    if ($res['final_score'] !== null) {
        $total_scores += (float)$res['final_score'];
        $scored_count++;
    }
}
$avg_score = $scored_count > 0 ? round($total_scores / $scored_count, 1) : 0;
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>نتائج الامتحانات - معهد الخليل</title>
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
<style>
    :root {
        --primary-color: #0f172a;
        --accent-color: #2563eb;
        --accent-hover: #1d4ed8;
        --success-color: #10b981;
        --warning-color: #f59e0b;
        --bg-light: #f8fafc;
        --border-color: #e2e8f0;
        --text-dark: #1e293b;
        --text-muted: #64748b;
    }

    body {
        font-family: 'Tajawal', sans-serif;
        background-color: var(--bg-light);
    }

    .page-header-container {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 20px;
        margin-bottom: 25px;
        flex-wrap: wrap;
        gap: 15px;
    }

    .page-title h2 {
        color: var(--primary-color);
        font-size: 24px;
        font-weight: 800;
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0;
    }

    .page-title small {
        display: block;
        font-size: 13px;
        color: var(--text-muted);
        font-weight: 500;
        margin-top: 3px;
    }

    .btn-export {
        background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
        color: white;
        padding: 10px 22px;
        border-radius: 12px;
        text-decoration: none;
        font-weight: 600;
        font-size: 14px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        transition: all 0.25s ease;
    }

    .btn-export:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 18px rgba(37, 99, 235, 0.3);
        color: white;
    }

    /* Stats Cards Grid */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
        gap: 16px;
        margin-bottom: 25px;
    }

    .stat-card {
        background: white;
        padding: 18px 20px;
        border-radius: 16px;
        border: 1px solid var(--border-color);
        box-shadow: 0 4px 15px rgba(0,0,0,0.02);
        display: flex;
        align-items: center;
        gap: 15px;
        transition: transform 0.2s ease;
    }

    .stat-card:hover {
        transform: translateY(-3px);
    }

    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
    }

    .stat-info h4 {
        margin: 0;
        font-size: 12px;
        color: var(--text-muted);
        font-weight: 600;
    }

    .stat-info span {
        font-size: 22px;
        font-weight: 800;
        color: var(--text-dark);
    }

    /* Filter Card */
    .filter-card {
        background: white;
        border-radius: 18px;
        padding: 22px;
        margin-bottom: 25px;
        border: 1px solid var(--border-color);
        box-shadow: 0 4px 20px rgba(0,0,0,0.03);
    }

    .filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
        gap: 14px;
        align-items: end;
    }

    .form-group label {
        display: block;
        font-size: 12px;
        font-weight: 700;
        color: var(--text-dark);
        margin-bottom: 6px;
    }

    .form-control {
        width: 100%;
        padding: 10px 12px;
        border: 1.5px solid var(--border-color);
        border-radius: 10px;
        font-size: 13.5px;
        color: var(--text-dark);
        font-family: inherit;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
        background-color: #fff;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
    }

    .btn-submit-filter {
        background-color: var(--primary-color);
        color: white;
        border: none;
        padding: 11px 16px;
        border-radius: 10px;
        font-weight: 700;
        font-size: 13.5px;
        cursor: pointer;
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        transition: background 0.2s ease;
    }

    .btn-submit-filter:hover {
        background-color: #1e293b;
    }

    .btn-reset-filter {
        background-color: #f1f5f9;
        color: var(--text-muted);
        text-decoration: none;
        padding: 11px 14px;
        border-radius: 10px;
        font-weight: 600;
        font-size: 13.5px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s ease;
    }

    .btn-reset-filter:hover {
        background-color: #e2e8f0;
        color: var(--text-dark);
    }

    /* Table Container & Design */
    .data-table-card {
        background: white;
        border-radius: 18px;
        border: 1px solid var(--border-color);
        box-shadow: 0 4px 20px rgba(0,0,0,0.03);
        overflow: hidden;
    }

    .custom-table {
        width: 100%;
        border-collapse: collapse;
        text-align: right;
    }

    .custom-table th {
        background-color: #f8fafc;
        color: var(--text-muted);
        font-size: 12.5px;
        font-weight: 700;
        padding: 16px 20px;
        border-bottom: 1px solid var(--border-color);
    }

    .custom-table td {
        padding: 16px 20px;
        font-size: 14px;
        color: var(--text-dark);
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }

    .custom-table tbody tr:last-child td {
        border-bottom: none;
    }

    .custom-table tbody tr {
        transition: background-color 0.15s ease;
    }

    .custom-table tbody tr:hover {
        background-color: #f8fafc;
    }

    /* Status Badges */
    .badge {
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .badge-success {
        background-color: #d1fae5;
        color: #047857;
    }

    .badge-warning {
        background-color: #fef3c7;
        color: #b45309;
    }

    /* Score Styling */
    .score-badge {
        font-weight: 800;
        font-size: 15px;
        padding: 4px 10px;
        border-radius: 8px;
        display: inline-block;
    }

    .score-high { color: #047857; background: #ecfdf5; }
    .score-mid { color: #1d4ed8; background: #eff6ff; }
    .score-low { color: #b45309; background: #fffbeb; }
    .score-none { color: #94a3b8; }

    /* Action Buttons */
    .btn-view-details {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background-color: #eff6ff;
        color: var(--accent-color);
        text-decoration: none;
        transition: all 0.2s ease;
    }

    .btn-view-details:hover {
        background-color: var(--accent-color);
        color: white;
        transform: scale(1.05);
    }

    .empty-state {
        text-align: center;
        padding: 60px 20px;
        color: var(--text-muted);
    }

    .empty-state i {
        font-size: 48px;
        margin-bottom: 15px;
        opacity: 0.3;
        color: var(--text-muted);
    }

    .empty-state p {
        font-size: 16px;
        font-weight: 600;
        margin: 0;
    }
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content">
    <!-- Topbar -->
    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2>نتائج الامتحانات</h2>
        <div class="header-right">
            <div class="profile-wrapper">
                <div class="profile" id="profileBtn">
                    <i class="fas fa-user-circle" style="font-size: 20px;"></i>
                    <span><?php echo htmlspecialchars($_SESSION['username']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                <div class="profile-menu" id="profileMenu">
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

    <!-- Page Title & Primary Action -->
    <div class="page-header-container">
        <div class="page-title">
            <h2><i class="fas fa-graduation-cap" style="color: var(--accent-color);"></i> نتائج الامتحانات</h2>
            <small>Natiijooyinka Imtixaannada iyo Qiimaynta Ardayda</small>
        </div>
        <a href="exam_result_view.php" class="btn-export">
            <i class="fas fa-file-alt"></i> كشف نتائج فصل
        </a>
    </div>

    <!-- Quick Stats Overview -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon" style="background: #eff6ff; color: #2563eb;">
                <i class="fas fa-list-check"></i>
            </div>
            <div class="stat-info">
                <h4>إجمالي النتائج</h4>
                <span><?= $total_count ?></span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: #ecfdf5; color: #10b981;">
                <i class="fas fa-check-double"></i>
            </div>
            <div class="stat-info">
                <h4>المكتملة</h4>
                <span><?= $completed_count ?></span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: #fffbeb; color: #f59e0b;">
                <i class="fas fa-hourglass-half"></i>
            </div>
            <div class="stat-info">
                <h4>قيد الانتظار</h4>
                <span><?= $pending_count ?></span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: #f3e8ff; color: #9333ea;">
                <i class="fas fa-chart-line"></i>
            </div>
            <div class="stat-info">
                <h4>متوسط الدرجات</h4>
                <span><?= $avg_score ?></span>
            </div>
        </div>
    </div>

    <!-- Search & Filter Card -->
    <div class="filter-card">
        <form method="GET">
            <div class="filter-grid">
                <div class="form-group" style="grid-column: span 2;">
                    <label><i class="fas fa-search"></i> اسم الطالب</label>
                    <input type="text" name="search" class="form-control" placeholder="ابحث عن اسم الطالب..." value="<?= htmlspecialchars($filters['search']) ?>">
                </div>
                <div class="form-group">
                    <label><i class="fas fa-chalkboard"></i> الفصل</label>
                    <select name="class_id" class="form-control">
                        <option value="">الكل</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= $filters['class_id']==$c['id']?'selected':'' ?>><?= htmlspecialchars($c['class_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-layer-group"></i> القالب</label>
                    <select name="template_id" class="form-control">
                        <option value="">الكل</option>
                        <?php foreach ($templates as $t): ?>
                            <option value="<?= $t['id'] ?>" <?= $filters['template_id']==$t['id']?'selected':'' ?>><?= htmlspecialchars($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-filter"></i> الحالة</label>
                    <select name="status" class="form-control">
                        <option value="">الكل</option>
                        <option value="completed" <?= $filters['status']=='completed'?'selected':'' ?>>مكتملة</option>
                        <option value="pending" <?= $filters['status']=='pending'?'selected':'' ?>>قيد الانتظار</option>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-calendar-alt"></i> من تاريخ</label>
                    <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($filters['date_from']) ?>">
                </div>
                <div class="form-group" style="display: flex; gap: 8px;">
                    <button type="submit" class="btn-submit-filter">
                        <i class="fas fa-search"></i> بحث
                    </button>
                    <?php if(!empty(array_filter($filters))): ?>
                        <a href="exam_results.php" class="btn-reset-filter" title="إعادة ضبط"><i class="fas fa-undo"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- Data Table Card -->
    <div class="data-table-card">
        <?php if (count($results) === 0): ?>
            <div class="empty-state">
                <i class="fas fa-folder-open"></i>
                <p>لا توجد نتائج مطابقة لشروط البحث</p>
            </div>
        <?php else: ?>
        <table class="custom-table">
            <thead>
                <tr>
                    <th>الطالب</th>
                    <th>الفصل</th>
                    <th>القالب</th>
                    <th>التاريخ</th>
                    <th>اللجنة</th>
                    <th>الدرجة النهائية</th>
                    <th>الحالة</th>
                    <th style="text-align:center">عرض</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($results as $r): 
                    $score = $r['final_score'];
                    $score_class = 'score-none';
                    if ($score !== null) {
                        if ($score >= 85) $score_class = 'score-high';
                        elseif ($score >= 60) $score_class = 'score-mid';
                        else $score_class = 'score-low';
                    }
                ?>
                <tr>
                    <td style="font-weight: 700; color: var(--text-dark);"><?= htmlspecialchars($r['student_name']) ?></td>
                    <td><span style="background: #f1f5f9; padding: 4px 10px; border-radius: 6px; font-size: 13px; font-weight: 600;"><?= htmlspecialchars($r['class_name'] ?? '-') ?></span></td>
                    <td><?= htmlspecialchars($r['exam_type_name'] ?? '-') ?></td>
                    <td style="color: var(--text-muted); font-size: 13px;"><?= date('Y-m-d', strtotime($r['exam_date'])) ?></td>
                    <td>
                        <i class="fas fa-users" style="color: var(--text-muted); font-size: 12px;"></i>
                        <?= (int)$r['completed_lajna'] ?> / <?= (int)$r['required_lajna'] ?>
                    </td>
                    <td>
                        <span class="score-badge <?= $score_class ?>">
                            <?= $score !== null ? number_format($score, 1) : '—' ?>
                        </span>
                    </td>
                    <td>
                        <?php if($r['status'] == 'completed'): ?>
                            <span class="badge badge-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($r['status_label']) ?></span>
                        <?php else: ?>
                            <span class="badge badge-warning"><i class="fas fa-clock"></i> <?= htmlspecialchars($r['status_label']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:center;">
                        <a href="exam_result_details.php?id=<?= $r['attempt_id'] ?>" class="btn-view-details" title="عرض التفاصيل">
                            <i class="fas fa-eye"></i>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
</body>
</html>