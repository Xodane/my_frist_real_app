/* ==========================================================
   FINANCE — Payments page: search parent, auto-load contract
   ========================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const searchInput   = document.getElementById('parentSearch');
    const resultsBox     = document.getElementById('searchResults');
    const paymentCard    = document.getElementById('paymentCard');

    if (!searchInput) return;

    let debounceTimer = null;

    searchInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        const q = this.value.trim();

        if (q.length < 2) {
            resultsBox.classList.remove('show');
            resultsBox.innerHTML = '';
            return;
        }

        debounceTimer = setTimeout(() => {
            fetch('ajax_search_parent.php?q=' + encodeURIComponent(q))
                .then(res => res.json())
                .then(data => renderResults(data))
                .catch(() => {
                    resultsBox.innerHTML = '<div class="fin-search-empty">حدث خطأ أثناء البحث.</div>';
                    resultsBox.classList.add('show');
                });
        }, 300);
    });

    function renderResults(list) {
        if (!Array.isArray(list) || list.length === 0) {
            resultsBox.innerHTML = '<div class="fin-search-empty">لا توجد نتائج.</div>';
            resultsBox.classList.add('show');
            return;
        }

        resultsBox.innerHTML = list.map(p => `
            <div class="fin-search-item" data-id="${p.id}">
                <div>
                    <strong>${escapeHtml(p.full_name)}</strong><br>
                    <span>${escapeHtml(p.parent_code || '')} — ${escapeHtml(p.phone || '')}</span>
                </div>
                <i class="fas fa-chevron-left" style="color:#94a3b8;font-size:12px;"></i>
            </div>
        `).join('');

        resultsBox.classList.add('show');

        resultsBox.querySelectorAll('.fin-search-item').forEach(item => {
            item.addEventListener('click', function () {
                const parentId = this.getAttribute('data-id');
                selectParent(parentId);
                resultsBox.classList.remove('show');
                searchInput.value = this.querySelector('strong').textContent;
            });
        });
    }

    function selectParent(parentId) {
        const monthInput = document.getElementById('inputMonth');
        const currentMonth = new Date().toISOString().slice(0, 7);
        if (!monthInput.value) monthInput.value = currentMonth;

        loadFinance(parentId, monthInput.value);
    }

    function loadFinance(parentId, month) {
        fetch(`ajax_parent_finance.php?parent_id=${parentId}&month=${month}`)
            .then(res => res.json())
            .then(data => {
                if (data.error) {
                    alert(data.error);
                    paymentCard.style.display = 'none';
                    return;
                }
                fillPaymentCard(data);
            })
            .catch(() => alert('حدث خطأ أثناء تحميل بيانات ولي الأمر.'));
    }

    function fillPaymentCard(d) {
        document.getElementById('pName').textContent = d.full_name;
        document.getElementById('pCode').textContent = d.parent_code;
        document.getElementById('pChildren').innerHTML = `<i class="fas fa-user-graduate"></i> ${d.children_count} طالب`;

        document.getElementById('feeEducation').textContent = '$' + parseFloat(d.education_fee).toFixed(2);
        document.getElementById('feeTransport').textContent = '$' + parseFloat(d.transport_fee).toFixed(2);
        document.getElementById('feeLunch').textContent = '$' + parseFloat(d.lunch_fee).toFixed(2);
        document.getElementById('feeTotal').textContent = '$' + parseFloat(d.total_fee).toFixed(2);
        document.getElementById('feePaid').textContent = '$' + parseFloat(d.paid_amount).toFixed(2);
        document.getElementById('feeRemaining').textContent = '$' + parseFloat(d.remaining_balance).toFixed(2);

        document.getElementById('inputParentId').value = d.parent_id;
        document.getElementById('inputContractId').value = d.contract_id;
        document.getElementById('inputAmount').value = d.remaining_balance > 0 ? d.remaining_balance : '';
        document.getElementById('inputAmount').max = '';

        paymentCard.style.display = 'block';
        paymentCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    // Reload finance data if the admin changes the payment month
    const monthInput = document.getElementById('inputMonth');
    if (monthInput) {
        monthInput.addEventListener('change', function () {
            const parentId = document.getElementById('inputParentId').value;
            if (parentId) loadFinance(parentId, this.value);
        });
    }

    // Close results dropdown when clicking elsewhere
    document.addEventListener('click', function (e) {
        if (!resultsBox.contains(e.target) && e.target !== searchInput) {
            resultsBox.classList.remove('show');
        }
    });

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str || '';
        return div.innerHTML;
    }
});