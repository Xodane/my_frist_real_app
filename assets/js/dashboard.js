document.addEventListener("DOMContentLoaded", function () {

    /* ============================================================
       عناصر الصفحة الأساسية
       ============================================================ */
    const sidebar     = document.getElementById("sidebar");
    const toggleBtn   = document.getElementById("toggleSidebar");
    const mainContent = document.querySelector(".main-content");

    /* ============================================================
       1) إنشاء طبقة الـ Overlay (الخلفية المعتمة) للموبايل
          نُنشئها بكود JS حتى لا نحتاج إضافتها يدوياً في كل HTML
       ============================================================ */
    let overlay = document.getElementById("sidebarOverlay");
    if (!overlay) {
        overlay = document.createElement("div");
        overlay.id = "sidebarOverlay";
        overlay.className = "sidebar-overlay";
        document.body.appendChild(overlay);
    }

    /* ============================================================
       2) دالة تحديد وضع الشاشة
       ============================================================ */
    function isMobile() {
        return window.innerWidth <= 768;
    }

    /* ============================================================
       3) منطق زر Toggle (مختلف تماماً بين Desktop وMobile)
       ============================================================ */
    if (toggleBtn) {
        toggleBtn.addEventListener("click", function () {

            if (isMobile()) {
                // ---- موبايل: فتح/إغلاق الـ Sidebar من الجانب ----
                const isOpen = sidebar.classList.contains("mobile-open");

                if (isOpen) {
                    closeMobileSidebar();
                } else {
                    openMobileSidebar();
                }

            } else {
                // ---- ديسكتوب: Collapse/Expand (أيقونات فقط / كامل) ----
                sidebar.classList.toggle("collapsed");

                const isCollapsed = sidebar.classList.contains("collapsed");
                mainContent.style.marginRight = isCollapsed
                    ? "var(--sidebar-collapsed-w, 85px)"
                    : "var(--sidebar-w, 280px)";
            }
        });
    }

    /* ============================================================
       4) دوال فتح / إغلاق الـ Sidebar على الموبايل
       ============================================================ */
    function openMobileSidebar() {
        sidebar.classList.add("mobile-open");
        overlay.classList.add("show");
        document.body.style.overflow = "hidden"; // منع scroll الخلفية
    }

    function closeMobileSidebar() {
        sidebar.classList.remove("mobile-open");
        overlay.classList.remove("show");
        document.body.style.overflow = "";
    }

    // إغلاق Sidebar عند الضغط على الـ Overlay
    overlay.addEventListener("click", closeMobileSidebar);

    // إغلاق Sidebar عند تغيير حجم الشاشة (من موبايل لديسكتوب)
    window.addEventListener("resize", function () {
        if (!isMobile()) {
            closeMobileSidebar();
            // إعادة ضبط margin-right الصحيح
            const isCollapsed = sidebar.classList.contains("collapsed");
            mainContent.style.marginRight = isCollapsed
                ? "var(--sidebar-collapsed-w, 85px)"
                : "var(--sidebar-w, 280px)";
        } else {
            // على الموبايل: إزالة أي margin
            mainContent.style.marginRight = "0";
        }
    });

    /* ============================================================
       5) القوائم الفرعية (Submenus) داخل الـ Sidebar
       ============================================================ */
    document.querySelectorAll(".menu-toggle").forEach(function (menuToggle) {

        menuToggle.addEventListener("click", function (e) {
            e.preventDefault();

            const submenu = this.nextElementSibling;
            const arrow   = this.querySelector(".arrow");

            if (!submenu) return;

            // إغلاق باقي القوائم المفتوحة
            document.querySelectorAll(".submenu.show").forEach(function (openSubmenu) {
                if (openSubmenu !== submenu) {
                    openSubmenu.classList.remove("show");
                    const otherArrow = openSubmenu.previousElementSibling
                                            ?.querySelector(".arrow");
                    if (otherArrow) otherArrow.classList.remove("rotate");
                }
            });

            submenu.classList.toggle("show");
            if (arrow) arrow.classList.toggle("rotate");
        });
    });

    /* ============================================================
       6) Dropdowns: Profile & Notifications
       ============================================================ */
    const profileBtn       = document.getElementById("profileBtn");
    const profileMenu      = document.getElementById("profileMenu");
    const notificationBtn  = document.getElementById("notificationBtn");
    const notificationMenu = document.getElementById("notificationMenu");

    function closeAllDropdowns() {
        if (profileMenu)      profileMenu.classList.remove("show");
        if (notificationMenu) notificationMenu.classList.remove("show");
    }

    if (profileBtn && profileMenu) {
        profileBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            const isOpen = profileMenu.classList.contains("show");
            closeAllDropdowns();
            if (!isOpen) profileMenu.classList.add("show");
        });
    }

    if (notificationBtn && notificationMenu) {
        notificationBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            const isOpen = notificationMenu.classList.contains("show");
            closeAllDropdowns();
            if (!isOpen) notificationMenu.classList.add("show");
        });
    }

    // إغلاق عند الضغط خارج الـ Dropdowns
    document.addEventListener("click", closeAllDropdowns);

    /* ============================================================
       7) ضبط الحالة الأولية عند تحميل الصفحة
       ============================================================ */
    if (isMobile()) {
        mainContent.style.marginRight = "0";
    }

});