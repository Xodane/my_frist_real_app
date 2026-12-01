/* ==========================================================
   TEACHER PROFILE — modal + change password (AJAX)
   ========================================================== */

function openPasswordModal() {
    document.getElementById('passwordModalOverlay').classList.add('show');
    document.getElementById('passwordFormError').style.display = 'none';
    document.getElementById('passwordFormSuccess').style.display = 'none';
    document.getElementById('passwordForm').reset();
}

function closePasswordModal() {
    document.getElementById('passwordModalOverlay').classList.remove('show');
}

document.addEventListener('DOMContentLoaded', function () {

    const overlay = document.getElementById('passwordModalOverlay');
    const form = document.getElementById('passwordForm');
    const errorBox = document.getElementById('passwordFormError');
    const successBox = document.getElementById('passwordFormSuccess');

    // Close modal when clicking outside the box
    overlay.addEventListener('click', function (e) {
        if (e.target === overlay) closePasswordModal();
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();

        errorBox.style.display = 'none';
        successBox.style.display = 'none';

        const newPass = form.new_password.value;
        const confirmPass = form.confirm_password.value;

        if (newPass !== confirmPass) {
            errorBox.textContent = 'كلمة المرور الجديدة وتأكيدها غير متطابقين.';
            errorBox.style.display = 'block';
            return;
        }

        const submitBtn = form.querySelector('.btn-save');
        submitBtn.disabled = true;
        submitBtn.textContent = 'جاري الحفظ...';

        fetch('change_password.php', {
            method: 'POST',
            body: new FormData(form)
        })
            .then(res => res.json())
            .then(data => {
                submitBtn.disabled = false;
                submitBtn.textContent = 'حفظ';

                if (data.success) {
                    successBox.textContent = data.message;
                    successBox.style.display = 'block';
                    form.reset();
                    setTimeout(closePasswordModal, 1500);
                } else {
                    errorBox.textContent = data.message;
                    errorBox.style.display = 'block';
                }
            })
            .catch(() => {
                submitBtn.disabled = false;
                submitBtn.textContent = 'حفظ';
                errorBox.textContent = 'حدث خطأ أثناء الاتصال بالخادم.';
                errorBox.style.display = 'block';
            });
    });
});