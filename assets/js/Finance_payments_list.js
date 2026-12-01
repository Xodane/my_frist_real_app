/* ==========================================================
   FINANCE — Payments list: filter, search, and modals
   ========================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const rows        = Array.from(document.querySelectorAll('.fin-row'));
    const tabs         = document.querySelectorAll('.fin-tab');
    const searchInput  = document.getElementById('listSearch');
    let activeFilter   = 'all';

    function applyFilters() {
        const q = (searchInput.value || '').trim().toLowerCase();
        let counts = { all: 0, paid: 0, partial: 0, unpaid: 0 };

        rows.forEach(row => {
            const status = row.getAttribute('data-status');
            counts.all++;
            counts[status]++;

            const matchesFilter = (activeFilter === 'all' || status === activeFilter);
            const matchesSearch = q === '' || row.getAttribute('data-search').includes(q);

            row.style.display = (matchesFilter && matchesSearch) ? '' : 'none';
        });

        document.getElementById('cntAll').textContent = counts.all;
        document.getElementById('cntPaid').textContent = counts.paid;
        document.getElementById('cntPartial').textContent = counts.partial;
        document.getElementById('cntUnpaid').textContent = counts.unpaid;
    }

    tabs.forEach(tab => {
        tab.addEventListener('click', function () {
            tabs.forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            activeFilter = this.getAttribute('data-filter');
            applyFilters();
        });
    });

    searchInput.addEventListener('input', applyFilters);

    applyFilters(); // initial counts

    /* ---------------- MODALS ---------------- */
    const overlay = document.getElementById('finModalOverlay');
    const modalTitle = document.getElementById('finModalTitle');
    const modalBody = document.getElementById('finModalBody');

    window.closeFinModal = function () {
        overlay.classList.remove('show');
    };

    overlay.addEventListener('click', e => { if (e.target === overlay) closeFinModal(); });

    document.querySelectorAll('.fin-icon-btn.view').forEach(btn => {
        btn.addEventListener('click', function () {
            const parentId = this.getAttribute('data-id');
            openModal('التفاصيل المالية', '<div class="fin-modal-loading"><i class="fas fa-spinner fa-spin"></i> جاري التحميل...</div>');

            fetch(`ajax_parent_finance.php?parent_id=${parentId}`)
                .then(res => res.json())
                .then(d => {
                    if (d.error) { modalBody.innerHTML = `<p class="fin-empty">${d.error}</p>`; return; }
                    modalBody.innerHTML = `
                        <div class="fin-fee-grid">
                            <div class="fin-fee-box"><span>رسوم التعليم</span><strong>$${Number(d.education_fee).toFixed(2)}</strong></div>
                            <div class="fin-fee-box"><span>رسوم النقل</span><strong>$${Number(d.transport_fee).toFixed(2)}</strong></div>
                            <div class="fin-fee-box"><span>رسوم الغداء</span><strong>$${Number(d.lunch_fee).toFixed(2)}</strong></div>
                            <div class="fin-fee-box total"><span>إجمالي الشهر</span><strong>$${Number(d.total_fee).toFixed(2)}</strong></div>
                            <div class="fin-fee-box paid"><span>المدفوع</span><strong>$${Number(d.paid_amount).toFixed(2)}</strong></div>
                            <div class="fin-fee-box remaining"><span>المتبقي</span><strong>$${Number(d.remaining_balance).toFixed(2)}</strong></div>
                        </div>`;
                })
                .catch(() => { modalBody.innerHTML = '<p class="fin-empty">حدث خطأ أثناء التحميل.</p>'; });
        });
    });

    document.querySelectorAll('.fin-icon-btn.history').forEach(btn => {
        btn.addEventListener('click', function () {
            const parentId = this.getAttribute('data-id');
            const name = this.getAttribute('data-name');
            openModal('سجل الدفعات — ' + name, '<div class="fin-modal-loading"><i class="fas fa-spinner fa-spin"></i> جاري التحميل...</div>');

            fetch(`ajax_payment_history.php?parent_id=${parentId}`)
                .then(res => res.json())
                .then(list => {
                    if (list.error) { modalBody.innerHTML = `<p class="fin-empty">${list.error}</p>`; return; }
                    if (!list.length) { modalBody.innerHTML = '<p class="fin-empty">لا توجد دفعات مسجلة بعد.</p>'; return; }

                    modalBody.innerHTML = `
                        <div class="fin-table-wrap">
                            <table class="fin-table">
                                <thead><tr><th>الإيصال</th><th>الشهر</th><th>المبلغ</th><th>الطريقة</th><th>التاريخ</th></tr></thead>
                                <tbody>
                                    ${list.map(p => `
                                        <tr>
                                            <td>${p.receipt_number}</td>
                                            <td>${p.payment_month}</td>
                                            <td class="fin-amount-in">$${Number(p.amount).toFixed(2)}</td>
                                            <td>${p.payment_method}</td>
                                            <td>${p.payment_date}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>`;
                })
                .catch(() => { modalBody.innerHTML = '<p class="fin-empty">حدث خطأ أثناء التحميل.</p>'; });
        });
    });

    function openModal(title, bodyHtml) {
        modalTitle.innerHTML = '<i class="fas fa-circle-info"></i> ' + title;
        modalBody.innerHTML = bodyHtml;
        overlay.classList.add('show');
    }
});