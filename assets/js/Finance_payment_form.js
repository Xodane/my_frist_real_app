/* ==========================================================
   FINANCE — payment.php: search, auto-load, partial-payment
   validation, and inline month history
   ========================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const page          = document.querySelector('.fin-page');
    const preselectId    = page ? page.getAttribute('data-preselect-parent') : '0';
    const searchInput    = document.getElementById('parentSearch');
    const searchCard     = document.getElementById('searchCard');
    const resultsBox      = document.getElementById('searchResults');
    const paymentCard     = document.getElementById('paymentCard');
    const monthInput      = document.getElementById('inputMonth');
    const amountInput     = document.getElementById('inputAmount');
    const amountHint      = document.getElementById('amountHint');
    const saveBtn          = document.getElementById('btnSavePayment');
    const fullyPaidNotice = document.getElementById('fullyPaidNotice');
    const formFields       = document.getElementById('paymentFormFields');

    let currentRemaining = 0;

    // ---- Search (still available for direct access without the list) ----
    if (searchInput) {
        let debounceTimer = null;
        searchInput.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            const q = this.value.trim();
            if (q.length < 2) { resultsBox.classList.remove('show'); resultsBox.innerHTML = ''; return; }

            debounceTimer = setTimeout(() => {
                fetch('ajax_search_parent.php?q=' + encodeURIComponent(q))
                    .then(res => res.json())
                    .then(renderResults)
                    .catch(() => { resultsBox.innerHTML = '<div class="fin-search-empty">حدث خطأ أثناء البحث.</div>'; resultsBox.classList.add('show'); });
            }, 300);
        });

        document.addEventListener('click', function (e) {
            if (!resultsBox.contains(e.target) && e.target !== searchInput) resultsBox.classList.remove('show');
        });
    }

    function renderResults(list) {
        if (!Array.isArray(list) || list.length === 0) {
            resultsBox.innerHTML = '<div class="fin-search-empty">لا توجد نتائج.</div>';
            resultsBox.classList.add('show');
            return;
        }
        resultsBox.innerHTML = list.map(p => `
            <div class="fin-search-item" data-id="${p.id}">
                <div><strong>${escapeHtml(p.full_name)}</strong><br><span>${escapeHtml(p.parent_code || '')} — ${escapeHtml(p.phone || '')}</span></div>
                <i class="fas fa-chevron-left" style="color:#94a3b8;font-size:12px;"></i>
            </div>`).join('');
        resultsBox.classList.add('show');
        resultsBox.querySelectorAll('.fin-search-item').forEach(item => {
            item.addEventListener('click', function () {
                selectParent(this.getAttribute('data-id'));
                resultsBox.classList.remove('show');
                searchInput.value = this.querySelector('strong').textContent;
            });
        });
    }

    function selectParent(parentId) {
        if (!monthInput.value) monthInput.value = new Date().toISOString().slice(0, 7);
        loadFinance(parentId, monthInput.value);
    }

    function loadFinance(parentId, month) {
        fetch(`ajax_parent_finance.php?parent_id=${parentId}&month=${month}`)
            .then(res => res.json())
            .then(data => {
                if (data.error) { alert(data.error); paymentCard.style.display = 'none'; return; }
                fillPaymentCard(data);
                loadMonthHistory(parentId, month);
            })
            .catch(() => alert('حدث خطأ أثناء تحميل بيانات ولي الأمر.'));
    }

    function loadMonthHistory(parentId, month) {
        fetch(`ajax_payment_history.php?parent_id=${parentId}&month=${month}`)
            .then(res => res.json())
            .then(list => {
                const wrap = document.getElementById('monthHistoryWrap');
                const body = document.getElementById('monthHistoryBody');
                if (!Array.isArray(list) || list.length === 0) {
                    wrap.style.display = 'none';
                    body.innerHTML = '';
                    return;
                }
                body.innerHTML = list.map(p => `
                    <tr>
                        <td>${p.receipt_number}</td>
                        <td class="fin-amount-in">$${Number(p.amount).toFixed(2)}</td>
                        <td>${p.payment_method}</td>
                        <td>${p.payment_date}</td>
                    </tr>`).join('');
                wrap.style.display = 'block';
            })
            .catch(() => {});
    }

    function fillPaymentCard(d) {
        document.getElementById('pName').textContent = d.full_name;
        document.getElementById('pCode').textContent = d.parent_code;
        document.getElementById('pChildren').innerHTML = `<i class="fas fa-user-graduate"></i> ${d.children_count} طالب`;

        document.getElementById('feeEducation').textContent = '$' + Number(d.education_fee).toFixed(2);
        document.getElementById('feeTransport').textContent = '$' + Number(d.transport_fee).toFixed(2);
        document.getElementById('feeLunch').textContent = '$' + Number(d.lunch_fee).toFixed(2);
        document.getElementById('feeTotal').textContent = '$' + Number(d.total_fee).toFixed(2);
        document.getElementById('feePaid').textContent = '$' + Number(d.paid_amount).toFixed(2);
        document.getElementById('feeRemaining').textContent = '$' + Number(d.remaining_balance).toFixed(2);

        document.getElementById('inputParentId').value = d.parent_id;
        document.getElementById('inputContractId').value = d.contract_id;

        currentRemaining = Number(d.remaining_balance);

        if (currentRemaining <= 0) {
            fullyPaidNotice.style.display = 'flex';
            formFields.style.display = 'none';
            saveBtn.style.display = 'none';
        } else {
            fullyPaidNotice.style.display = 'none';
            formFields.style.display = 'grid';
            saveBtn.style.display = 'flex';
            amountInput.value = currentRemaining.toFixed(2);
            amountInput.max = currentRemaining.toFixed(2);
            amountHint.textContent = `الحد الأقصى: $${currentRemaining.toFixed(2)}`;
        }

        paymentCard.style.display = 'block';
        searchCard.style.display = 'none';
        paymentCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    // Live validation: never let the admin type more than remaining
    amountInput.addEventListener('input', function () {
        const val = parseFloat(this.value) || 0;
        if (val > currentRemaining) {
            amountHint.textContent = `⚠ لا يمكن تجاوز المتبقي: $${currentRemaining.toFixed(2)}`;
            amountHint.classList.add('fin-hint-error');
            saveBtn.disabled = true;
        } else {
            amountHint.textContent = `الحد الأقصى: $${currentRemaining.toFixed(2)}`;
            amountHint.classList.remove('fin-hint-error');
            saveBtn.disabled = false;
        }
    });

    monthInput.addEventListener('change', function () {
        const parentId = document.getElementById('inputParentId').value;
        if (parentId) loadFinance(parentId, this.value);
    });

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str || '';
        return div.innerHTML;
    }

    // Auto pre-fill when arriving from the Payments list ("Receive Payment" button)
    if (preselectId && preselectId !== '0') {
        if (searchInput) searchInput.value = '';
        monthInput.value = new Date().toISOString().slice(0, 7);
        loadFinance(preselectId, monthInput.value);
    }
});