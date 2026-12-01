<?php

require_once __DIR__ . '/../includes/csrf.php';
// sidebar_parent.php - Qaybta Menu-ga Waalidka
$current_page = basename($_SERVER['PHP_SELF']);

// $conn iyo $parent_id waxay horeba uga jiraan scope-ka bogga wax na soo dhaafay
// (include-ku wuxuu la wadaagaa variable-yada bogga ku dhawaaqay).
$__unread_count = 0;
if (isset($conn) && isset($parent_id) && $parent_id > 0) {
    require_once __DIR__ . '/parent_functions.php';
    $__unread_count = get_unread_notifications_count($conn, (int) $parent_id);
}
?>


<style>
    #sidebar {
        display: flex !important;
        flex-direction: column !important;
        height: 100vh !important;
        height: 100dvh !important;
        overflow: hidden !important;
    }

    #sidebar .menu {
        flex: 1 !important;
        overflow-y: auto !important;
        -webkit-overflow-scrolling: touch !important;
        padding-bottom: 50px !important;
    }

    #sidebar .menu li.ka {
        margin-top: 15px !important;
        margin-bottom: 30px !important;
    }
</style>

<div class="sidebar" id="sidebar">
    <!-- Logo Section -->
    <div class="logo-section">
        <div class="logo-icon">
            <i class="fas fa-people-roof" style="color: white;"></i>
        </div>
        <div class="logo-text">
            <h2>نظام معهد الخليل</h2>
            <span>بوابة أولياء الأمور</span>
        </div>
    </div>

    <!-- Menu List -->
    <ul class="menu">
        <li>
            <a href="dashboard.php" class="<?= ($current_page == 'dashboard.php') ? 'active' : '' ?>">
                <i class="fas fa-gauge"></i>
                <span>
                    لوحة التحكم
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Booska Guud</small>
                </span>
            </a>
        </li>

        <li>
            <a href="attendance.php" class="<?= ($current_page == 'attendance.php') ? 'active' : '' ?>">
                <i class="fas fa-clipboard-user"></i>
                <span>
                    سجل الحضور
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Xaadirinta</small>
                </span>
            </a>
        </li>

        <li>
            <a href="quran_progress.php" class="<?= ($current_page == 'quran_progress.php') ? 'active' : '' ?>">
                <i class="fas fa-book-open-reader"></i>
                <span>
                    إنجاز القرآن
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Horumarka Qur'aanka</small>
                </span>
            </a>
        </li
               

        <li>
            <a href="exam_results.php" class="<?= ($current_page == 'exam_results.php') ? 'active' : '' ?>">
                <i class="fas fa-file-signature"></i>
                <span>
                    نتائج الاختبارات
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Natiijooyinka</small>
                </span>
            </a>
        </li>

        <li>
            <a href="finance.php" class="<?= ($current_page == 'finance.php') ? 'active' : '' ?>">
                <i class="fas fa-money-bill-wave"></i>
                <span>
                    الرسوم والمدفوعات
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Lacagaha</small>
                </span>
            </a>
        </li>

        <li>
            <a href="communication.php" class="<?= ($current_page == 'communication.php') ? 'active' : '' ?>" style="position:relative;">
                <i class="fas fa-bell"></i>
                <span>
                    الإشعارات والرسائل
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Ogeysiisyada</small>
                </span>
                <?php if ($__unread_count > 0): ?>
                    <span style="position:absolute; left:14px; top:12px; background:#ef4444; color:#fff; font-size:11px; font-weight:700; min-width:20px; height:20px; border-radius:10px; display:flex; align-items:center; justify-content:center; padding:0 5px;">
                        <?= $__unread_count > 99 ? '99+' : $__unread_count ?>
                    </span>
                <?php endif; ?>
            </a>
        </li>

        <li>
            <a href="change_password.php" class="<?= ($current_page == 'change_password.php') ? 'active' : '' ?>">
                <i class="fas fa-key"></i>
                <span>
                    تغيير كلمة المرور
                    <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Bedel Erayga Sirta</small>
                </span>
            </a>
        </li>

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

<div class="sidebar-overlay" id="sidebarOverlay"></div>
