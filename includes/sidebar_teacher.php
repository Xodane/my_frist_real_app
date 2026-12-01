<?php

require_once __DIR__ . '/../includes/csrf.php';
// sidebar_teacher.php - Qaybta Menu-ga Macalinka ee waafaqsan dashboard.css
$current_page = basename($_SERVER['PHP_SELF']);
?>

<!-- CSS Fix toos ah oo loogu talagalay Scroll-ka iyo Logout-ka Moobilka -->
<style>
    #sidebar {
        display: flex !important;
        flex-direction: column !important;
        height: 100vh !important;
        height: 100dvh !important; /* Dhererka dhabta ah ee moobilada iOS/Android */
        overflow: hidden !important;
    }

    #sidebar .menu {
        flex: 1 !important;
        overflow-y: auto !important; /* Wuxuu furayaa scroll-ka marka menu-gu dhereraado */
        -webkit-overflow-scrolling: touch !important; /* Scroll siman oo loogu talagalay iPhone/Safari */
        padding-bottom: 50px !important; /* Firaaqo hoose si Logout-ku si fudud loogu taabto */
    }

    /* Hubinta in botton-ka Logout-ku uu mar walba muuqdo oo la taaban karo */
    #sidebar .menu li.ka {
        margin-top: 15px !important;
        margin-bottom: 30px !important;
    }
</style>

<div class="sidebar" id="sidebar">
    <!-- Logo Section -->
    <div class="logo-section">
        <div class="logo-icon">
            <i class="fas fa-book-quran" style="color: white;"></i>
        </div>
        <div class="logo-text">
            <h2>نظام معهد الخليل</h2>
            <span>قسم المعلمين</span>
        </div>
    </div>

    <!-- Menu List -->
    <ul class="menu">
        <!-- Dashboard -->
        <li>
            <a href="dashboard.php" class="<?= ($current_page == 'dashboard.php') ? 'active' : '' ?>">
                <i class="fas fa-gauge"></i>
                <span>
                    لوحة التحكم
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Booska Maamulida</small>
                </span>
            </a>
        </li>

        <!-- View My Class -->
        <li>
            <a href="my_class.php" class="<?= ($current_page == 'my_class.php') ? 'active' : '' ?>">
                <i class="fas fa-chalkboard-user"></i>
                <span>
                    بيانات فصلي
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Xogta Fasalkayga</small>
                </span>
            </a>
        </li>

        <!-- View Students (Read Only) -->
        <li>
            <a href="students.php" class="<?= ($current_page == 'students.php') ? 'active' : '' ?>">
                <i class="fas fa-users"></i>
                <span>
                    طلاب الفصل
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Ardayda Fasalka</small>
                </span>
            </a>
        </li>

        <!-- Subac Control Center -->
        <li>
            <a href="subac_control_center.php" class="<?= ($current_page == 'subac_control_center.php') ? 'active' : '' ?>">
                <i class="fas fa-microphone"></i>
                <span>
                    السبق الجماعي
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Subac Control Center</small>
                </span>
            </a>
        </li>

        <!-- Take Attendance -->
        <li>
            <a href="attendance.php" class="<?= ($current_page == 'attendance.php') ? 'active' : '' ?>">
                <i class="fas fa-clipboard-user"></i>
                <span>
                    سجل الحضور
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Diiwaanka Xadirinta</small>
                </span>
            </a>
        </li>

        <!-- Record Quran Progress -->
        <li>
    <a href="quran_progress.php" class="<?= ($current_page == 'quran_progress.php') ? 'active' : '' ?>">
        <i class="fas fa-book-open-reader"></i>
        <span>
            إنجاز القرآن
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Dhammaystirka Quraanka</small>
        </span>
    </a>
</li>

<li>
    <a href="exam_queue.php" class="<?= ($current_page == 'exam_queue.php') ? 'active' : '' ?>">
        <i class="fas fa-list-ol"></i>
        <span>
            تحضير الامتحان
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Diyaarinta Imtixaanka</small>
        </span>
    </a>
</li>

<li>
    <a href="exam_results.php" class="<?= ($current_page == 'exam_results.php') ? 'active' : '' ?>">
        <i class="fas fa-graduation-cap"></i>
        <span>
            النتائج
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Natiijooyinka</small>
        </span>
    </a>
</li>

<!-- Reports link - relative path -->
<li class="menu-item">
    <a href="#" class="menu-toggle">
        <i class="fas fa-chart-pie"></i>
        <span>
            التقارير
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Warbixinnada</small>
        </span>
        <i class="fas fa-chevron-down arrow"></i>
    </a>
    <ul class="submenu">
        <li>
            <a href="report_index.php" class="<?= ($current_page == 'report_index.php' || $current_page == 'index.php') ? 'active' : '' ?>">
                <i class="fas fa-home"></i> 
                <span>الرئيسية <small style="display: block; font-size: 10px; color: #ccc;">Bogga Hore</small></span>
            </a>
        </li>
        <li>
            <a href="attendance_report.php" class="<?= ($current_page == 'attendance_report.php') ? 'active' : '' ?>">
                <i class="fas fa-calendar-check"></i> 
                <span>تقرير الحضور <small style="display: block; font-size: 10px; color: #ccc;">Warbixinta Xadirinta</small></span>
            </a>
        </li>
        <li>
            <a href="exams_report.php" class="<?= ($current_page == 'exams_report.php') ? 'active' : '' ?>">
                <i class="fas fa-file-alt"></i> 
                <span>تقرير الامتحانات <small style="display: block; font-size: 10px; color: #ccc;">Warbixinta Imtixaannada</small></span>
            </a>
        </li>
        <li>
            <a href="quran_progress_report.php" class="<?= ($current_page == 'quran_progress_report.php') ? 'active' : '' ?>">
                <i class="fas fa-book-open"></i> 
                <span>تقرير إنجاز القرآن <small style="display: block; font-size: 10px; color: #ccc;">Warbixinta Horumarka Quraanka</small></span>
            </a>
        </li>
    </ul>
</li>

<!-- View Profile (Read Only) -->
<!-- <li>
    <a href="profile.php" class="<?= ($current_page == 'profile.php') ? 'active' : '' ?>">
        <i class="fas fa-id-card"></i>
        <span>
            ملفي الشخصي
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Hogga My Profile</small>
        </span>
    </a>
</li>-->

<!-- Logout Area -->
<li class="ka">
    <form method="post" action="../logout.php" style="display:inline;margin:0;padding:0;">
    <?= csrf_field(); ?>
    <button type="submit" style="all:unset;display:inline-flex;align-items:center;gap:8px;width:100%;box-sizing:border-box;cursor:pointer;color:inherit;font:inherit;text-align:inherit;">

        <i class="fas fa-right-from-bracket"></i>
        <span>
            تسجيل الخروج
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Ka Bax Nidaamka</small>
        </span>
    
    </button>
</form>
</li>
    </ul>
</div>

<!-- Overlay element oo muhiim u ah marka mobile-ka laga furayo sidebar-ka -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>