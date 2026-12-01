<?php

require_once __DIR__ . '/../includes/csrf.php';
$current_page = basename($_SERVER['PHP_SELF']);
?>

<aside class="sidebar" id="sidebar">

    <div class="logo-section">

        <div class="logo-icon">
            <img src="../assets/images/Logo.png" alt="معهد الخليل">
        </div>

        <div class="logo-text">
            <h2>معهد الخليل</h2>
            <span>System</span>
        </div>

    </div>

    <ul class="menu">

       <li>
    <a href="dashboard.php" class="<?= ($current_page == 'dashboard.php') ? 'active' : '' ?>">
        <i class="fas fa-home"></i>
        <span>
            الرئيسية
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Bogga Hore</small>
        </span>
    </a>
</li>

<!--<li class="menu-item">
    <a href="#" class="menu-toggle">-->
        <li>
            <a href="users_list.php" class="<?= ($current_page == 'user_list.php') ? 'active' : '' ?>">
                <i class="fas fa-chalkboard-teacher"></i>
                 <span>
                     إدارة المستخدمين
                  <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Maamulka Isticmaalayaasha</small>
                </span>
       <!-- <i class="fas fa-chevron-down arrow"></i>-->
            </a>
        </li>
   <!-- <ul class="submenu">
        <li>
            <a href="add_user.php" class="<?= ($current_page == 'add_user.php') ? 'active' : '' ?>">
                <i class="fas fa-user-plus"></i> 
                <span>إضافة مستخدم <small style="display: block; font-size: 10px; color: #ccc;">Ku dar Isticmaale</small></span>
            </a>
        </li>
        <li>
            <a href="users_list.php" class="<?= ($current_page == 'users_list.php') ? 'active' : '' ?>">
                <i class="fas fa-users"></i> 
                <span>قائمة المستخدمين <small style="display: block; font-size: 10px; color: #ccc;">Liiska Isticmaalayaasha</small></span>
            </a>
        </li>
    </ul>
</li>-->

<!--<li class="menu-item">
    <a href="#" class="menu-toggle">-->
        <li>
            <a href="parents.php" class="<?= ($current_page == 'parents.php' || $current_page == 'add_parent.php') ? 'active' : '' ?>">
                <i class="fas fa-users"></i>
                <span>
                      إدارة أولياء الأمور
                     <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Maamulka Waalidiinta</small>
                </span>
        <!--<i class="fas fa-chevron-down arrow"></i>-->
            </a>
        </li>
    <!--<ul class="submenu">
        <li>
            <a href="add_parent.php">
                <i class="fas fa-plus"></i> 
                <span>إضافة ولي أمر <small style="display: block; font-size: 10px; color: #ccc;">Ku dar Waalid</small></span>
            </a>
        </li>
        <li>
            <a href="parents.php">
                <i class="fas fa-list"></i> 
                <span>قائمة أولياء الأمور <small style="display: block; font-size: 10px; color: #ccc;">Liiska Waalidiinta</small></span>
            </a>
        </li>
    </ul>
</li>-->

<!--<li class="menu-item">
    <a href="#" class="menu-toggle">-->
        <li>
            <a href="students.php" class="<?= ($current_page == 'students.php' || $current_page == 'add_student.php') ? 'active' : '' ?>">
                <i class="fas fa-user-graduate"></i>
                    <span>
                         إدارة الطلاب
                     <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Maamulka Ardayda</small>
                    </span>
        <!--  <i class="fas fa-chevron-down arrow"></i>-->
            </a>
        </li>
   <!-- <ul class="submenu">
        <li>
            <a href="add_student.php">
                <i class="fas fa-plus"></i> 
                <span>إضافة طالب <small style="display: block; font-size: 10px; color: #ccc;">Ku dar Arday</small></span>
            </a>
        </li>
        <li>
            <a href="students.php">
                <i class="fas fa-list"></i> 
                <span>قائمة الطلاب <small style="display: block; font-size: 10px; color: #ccc;">Liiska Ardayda</small></span>
            </a>
        </li>
    </ul>
</li>-->



<!--<li class="menu-item">
    <a href="#" class="menu-toggle">-->
    <li>
        <a href="class_list.php" class="<?= ($current_page == 'class_list.php' || $current_page == 'add_class.php') ? 'active' : '' ?>">
        <i class="fas fa-school"></i>
        <span>
            إدارة الفصول
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Maamulka Fasallada</small>
        </span>
        <!--<i class="fas fa-chevron-down arrow"></i>-->
        </a>
    </li>
   <!-- <ul class="submenu">
        <li>
            <a href="add_class.php">
                ➕ <span>إضافة فصل <small style="display: block; font-size: 10px; color: #ccc;">Ku dar Fasal</small></span>
            </a>
        </li>
        <li>
            <a href="class_list.php">
                📋 <span>قائمة الفصول <small style="display: block; font-size: 10px; color: #ccc;">Liiska Fasallada</small></span>
            </a>
        </li>
    </ul>
</li>-->

<li class="menu-item">
    <a href="#" class="menu-toggle">
        <i class="fas fa-calendar-check"></i>
        <span>
            الحضور
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Xadirinta</small>
        </span>
        <i class="fas fa-chevron-down arrow"></i>
    </a>
    <ul class="submenu">
        <li>
            <a href="attendance.php" class="<?= ($current_page == 'attendance.php') ? 'active' : '' ?>">
                <i class="fas fa-calendar-alt"></i> 
                <span>الحضور <small style="display: block; font-size: 10px; color: #ccc;">Xadirinta</small></span>
            </a>
        </li>
        <li>
            <a href="attendance_plans.php" class="<?= ($current_page == 'attendance_plans.php') ? 'active' : '' ?>">
                <i class="fas fa-clipboard-list"></i> 
                <span>خطط الحضور <small style="display: block; font-size: 10px; color: #ccc;">Qorshayaasha Xadirinta</small></span>
            </a>
        </li>
        <li>
            <a href="followup.php" class="<?= ($current_page == 'followup.php') ? 'active' : '' ?>">
                <i class="fas fa-phone"></i> 
                <span>متابعة <small style="display: block; font-size: 10px; color: #ccc;">Dabagalka</small></span>
            </a>
        </li>
        <li>
            <a href="edit_followup.php" class="<?= ($current_page == 'edit_followup.php') ? 'active' : '' ?>">
                <i class="fas fa-edit"></i> 
                <span>تعديل المتابعة <small style="display: block; font-size: 10px; color: #ccc;">Wax ka baddalka Dabagalka</small></span>
            </a>
        </li>
    </ul>
</li>

<li class="menu-item">
    <a href="#" class="menu-toggle">
        <i class="fas fa-book-open-reader"></i>
        <span>
            إنجاز القرآن
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Horumarka Quraanka</small>
        </span>
        <i class="fas fa-chevron-down arrow"></i>
    </a>
    <ul class="submenu">
        <li>
            <a href="quran_progress.php" class="<?= ($current_page == 'quran_progress.php') ? 'active' : '' ?>">
                <i class="fas fa-chart-line"></i> 
                <span>إنجاز القرآن <small style="display: block; font-size: 10px; color: #ccc;">Dhammaystirka Quraanka</small></span>
            </a>
        </li>
       <!-- <li>
            <a href="quran_notebook.php" class="<?= ($current_page == 'quran_notebook.php') ? 'active' : '' ?>">
                <i class="fas fa-book"></i> 
                <span>دفتر القرآن <small style="display: block; font-size: 10px; color: #ccc;">Buugga Quraanka</small></span>
            </a>
        </li>-->
    </ul>
</li>

<li class="menu-item">
    <a href="#" class="menu-toggle">
        <i class="fas fa-file-alt"></i>
        <span>
            الامتحانات
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Imtixaannada</small>
        </span>
        <i class="fas fa-chevron-down arrow"></i>
    </a>
    <ul class="submenu">
        <li>
            <a href="exam_sessions.php" class="<?= ($current_page == 'exam_sessions.php' || $current_page == 'exam_session_details.php' || $current_page == 'conduct_exam.php') ? 'active' : '' ?>">
                <i class="fas fa-play"></i> 
                <span>جلسات الامتحانات <small style="display: block; font-size: 10px; color: #ccc;">Kulamada Imtixaannada</small></span>
            </a>
        </li>
        <li>
            <a href="exam_templates.php" class="<?= ($current_page == 'exam_templates.php') ? 'active' : '' ?>">
                <i class="fas fa-copy"></i> 
                <span>قوالب الامتحانات <small style="display: block; font-size: 10px; color: #ccc;">Qaababka Imtixaannada</small></span>
            </a>
        </li>
        <li>
            <a href="exam_results.php" class="<?= ($current_page == 'exam_results.php' || $current_page == 'exam_result_details.php') ? 'active' : '' ?>">
                <i class="fas fa-check-circle"></i> 
                <span>نتائج الامتحانات <small style="display: block; font-size: 10px; color: #ccc;">Natiijooyinka Imtixaannada</small></span>
            </a>
        </li>
        <li>
            <a href="exam_result_view.php" class="<?= ($current_page == 'exam_result_view.php') ? 'active' : '' ?>">
                <i class="fas fa-file-export"></i> 
                <span>كشف نتائج فصل <small style="display: block; font-size: 10px; color: #ccc;">Warqadda Natiijada</small></span>
            </a>
        </li>
    </ul>
</li>



<li class="menu-item">
    <a href="#" class="menu-toggle <?= in_array($current_page, ['finance_dashboard.php','payments.php','payment_history.php','outstanding_parents.php','expenses.php','financial_reports.php']) ? 'active' : '' ?>">
        <i class="fas fa-sack-dollar"></i>
        <span>
            الإدارة المالية
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Maamulka Maaliyadda</small>
        </span>
        <i class="fas fa-chevron-down arrow"></i>
    </a>
    <ul class="submenu">
        <li>
            <a href="finance_dashboard.php" class="<?= ($current_page == 'finance_dashboard.php') ? 'active' : '' ?>">
                <i class="fas fa-gauge"></i> 
                <span>لوحة معلومات مالية <small style="display: block; font-size: 10px; color: #ccc;">Dashboard-ka Maaliyadda</small></span>
            </a>
        </li>
        <li>
            <a href="payments.php" class="<?= in_array($current_page, ['payments.php','payment.php']) ? 'active' : '' ?>">
                <i class="fas fa-hand-holding-dollar"></i> 
                <span>المدفوعات <small style="display: block; font-size: 10px; color: #ccc;">Bixinnada</small></span>
            </a>
        </li>
        <li>
            <a href="payment_history.php" class="<?= ($current_page == 'payment_history.php') ? 'active' : '' ?>">
                <i class="fas fa-clock-rotate-left"></i> 
                <span>سجل المدفوعات <small style="display: block; font-size: 10px; color: #ccc;">Taariikhda Bixinnada</small></span>
            </a>
        </li>
        <li>
            <a href="outstanding_parents.php" class="<?= ($current_page == 'outstanding_parents.php') ? 'active' : '' ?>">
                <i class="fas fa-triangle-exclamation"></i> 
                <span>المستحقات <small style="display: block; font-size: 10px; color: #ccc;">Lacagaha Ka Maqan (Dhaqdhaqaaqa)</small></span>
            </a>
        </li>
        <li>
            <a href="expenses.php" class="<?= ($current_page == 'expenses.php') ? 'active' : '' ?>">
                <i class="fas fa-receipt"></i> 
                <span>المصروفات <small style="display: block; font-size: 10px; color: #ccc;">Kharashyada</small></span>
            </a>
        </li>
        <li>
            <a href="financial_reports.php" class="<?= ($current_page == 'financial_reports.php') ? 'active' : '' ?>">
                <i class="fas fa-chart-pie"></i> 
                <span>التقارير المالية <small style="display: block; font-size: 10px; color: #ccc;">Warbixinnada Maaliyadda</small></span>
            </a>
        </li>
    </ul>
</li>


<li>
    <a href="reports.php" class="<?= ($current_page == 'reports.php') ? 'active' : '' ?>">
        <i class="fas fa-chart-bar"></i>
        <span>
            التقارير
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Warbixinnada</small>
        </span>
    </a>
</li>

<li>
    <a href="communication.php" class="<?= ($current_page == 'communication.php') ? 'active' : '' ?>">
        <i class="fas fa-comments"></i>
        <span>
            الاتصالات
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Isgaarsiinta / Xiriirka</small>
        </span>
    </a>
</li>


<li>
    <a href="settings.php" class="<?= ($current_page == 'settings.php') ? 'active' : '' ?>">
        <i class="fas fa-cog"></i>
        <span>
            الإعدادات
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Astaamaha Nidaamka</small>
        </span>
    </a>
</li>


<li class="ka">
    <form method="post" action="../logout.php" style="display:inline;margin:0;padding:0;">
    <?= csrf_field(); ?>
    <button type="submit" style="all:unset;display:inline-flex;align-items:center;gap:8px;width:100%;box-sizing:border-box;cursor:pointer;color:inherit;font:inherit;text-align:inherit;">

        <i class="fas fa-sign-out-alt"></i>
        <span>
            تسجيل الخروج
            <small style="display: block; font-size: 11px; margin-top: 4px; color: #ccc;">Ka Bax Nidaamka</small>
        </span>
    
    </button>
</form>
</li>


    </ul>

</aside>