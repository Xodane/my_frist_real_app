/* ==========================================================
   NOTIFY WIDGET v2 — modal-ka guud ee "Dir Ogeysiis" bogagga
   admin-ka oo dhan (parent_profile, parents, followup,
   outstanding_parents, quran_progress, exam_results).

   Marxaladaha: 1) Qor (+ template)  2) Fiiri oo Dir (+ digniin
   duplicate).  Waxay isticmaashaa isla backend-ka: communication.php
   ========================================================== */

let notifyRecipientNames = [];   // magacyada dadka la doortay (haddii la ogyahay) — loo isticmaalo preview-ka
let notifyBulkCountLabel = '';   // qoraal-tix (bulk types)

function openNotifyModal(opts) {
    const modal = document.getElementById('notifyModal');
    if (!modal) { console.error('notifyModal not found on this page'); return; }

    document.getElementById('notifyModalTitle').textContent = opts.title || 'إرسال إشعار';
    document.getElementById('notifyModalMessage').value = opts.defaultMessage || '';
    document.getElementById('notifyModalLogType').value = opts.logType || 'individual';
    document.getElementById('notifyModalParentIds').value = JSON.stringify(opts.parentIds || []);
    document.getElementById('notifyModalBulkType').value = opts.bulkType || '';
    document.getElementById('notifyModalSendAll').value = opts.sendAll ? '1' : '';
    document.getElementById('notifyModalTemplateType').value = opts.templateType || 'general';

    notifyRecipientNames = opts.recipientNames || [];
    notifyBulkCountLabel = opts.countLabel || '';

    const countLabel = opts.sendAll
        ? 'سيتم حسابه عند المعاينة'
        : opts.bulkType
        ? (opts.countLabel || 'سيتم حسابه عند المعاينة')
        : (opts.parentIds || []).length;
    document.getElementById('notifyModalCount').textContent = countLabel;

    // default channel = both
    const channelBoth = document.getElementById('notifyChannelBoth');
    if (channelBoth) channelBoth.checked = true;

    document.getElementById('notifyModalResult').innerHTML = '';
    document.getElementById('notifyModalResult2').innerHTML = '';
    notifyShowStage('compose');
    notifyLoadTemplates(opts.templateType || 'general');
    modal.classList.add('open');
}

function closeNotifyModal() {
    const modal = document.getElementById('notifyModal');
    if (modal) modal.classList.remove('open');
}

function notifyShowStage(stage) {
    document.getElementById('notifyStageCompose').style.display = stage === 'compose' ? 'block' : 'none';
    document.getElementById('notifyStagePreview').style.display = stage === 'preview' ? 'block' : 'none';
}

function notifyBackToCompose() { notifyShowStage('compose'); }

/* ---------- Template picker ---------- */
function notifyLoadTemplates(templateType) {
    fetch('communication.php?action=get_templates')
        .then(r => r.json())
        .then(list => {
            window.__notifyTemplates = list;
            const sel = document.getElementById('notifyModalTemplate');
            const relevant = list.filter(t => t.status === 'active' && (t.template_type === templateType || t.template_type === 'general'));
            sel.innerHTML = '<option value="">— بدون قالب، اكتب رسالة مخصصة —</option>' +
                relevant.map(t => `<option value="${t.id}">${t.name}</option>`).join('');
        })
        .catch(() => {});
}

function notifyApplyTemplate() {
    const id = document.getElementById('notifyModalTemplate').value;
    if (!id) return;
    const t = (window.__notifyTemplates || []).find(t => t.id == id);
    if (t) document.getElementById('notifyModalMessage').value = t.body;
}

/* ---------- Marxalad 1 → 2: Preview ---------- */
function notifyGoPreview() {
    const message = document.getElementById('notifyModalMessage').value.trim();
    const parentIds = JSON.parse(document.getElementById('notifyModalParentIds').value || '[]');
    const bulkType = document.getElementById('notifyModalBulkType').value;
    const sendAll = document.getElementById('notifyModalSendAll').value === '1';
    const resultBox = document.getElementById('notifyModalResult');

    if (!message) { resultBox.innerHTML = '<div class="notify-error">الرسالة فارغة.</div>'; return; }
    if (!bulkType && !sendAll && parentIds.length === 0) { resultBox.innerHTML = '<div class="notify-error">لا يوجد مستلمين.</div>'; return; }
    resultBox.innerHTML = '';

    const channel = document.querySelector('input[name="notifyChannel"]:checked').value;
    const channelLabels = { both: 'SMS + إشعار داخل التطبيق', in_app: 'إشعار داخل التطبيق فقط', sms: 'SMS فقط' };

    document.getElementById('pvNotifyChannel').textContent = channelLabels[channel] || channel;
    document.getElementById('pvNotifyMessage').textContent = message;
    document.getElementById('notifyDuplicateWarning').style.display = 'none';
    document.getElementById('notifyModalResult2').innerHTML = '';

    let countPromise;
    if (sendAll) {
        countPromise = fetch('communication.php?action=get_all_parents_count').then(r => r.json()).then(d => d.count || 0);
    } else if (bulkType) {
        countPromise = fetch('communication.php', { method: 'POST', body: notifyForm({ action: 'get_bulk_count', bulk_type: bulkType }) }).then(r => r.json()).then(d => d.count || 0);
    } else {
        countPromise = Promise.resolve(parentIds.length);
    }

    countPromise.then(count => {
        document.getElementById('pvNotifyCount').textContent = sendAll
            ? `${count} (كل أولياء الأمور النشطين)`
            : bulkType
            ? `${count} (${notifyBulkCountLabel || 'حسب الشرط الحالي'})`
            : (notifyRecipientNames.length ? `${count} — ${notifyRecipientNames.join('، ')}` : count);

        // Duplicate-send guard (sendAll lagama hubiyo — dirista dhammaan waalidiinta si dabiici ah ayay u dhif u dhacdaa oo ula kac ah)
        if (sendAll) return;

        return fetch('communication.php', { method: 'POST', body: notifyForm({ action: 'check_recent_send', bulk_type: bulkType, parent_ids: JSON.stringify(parentIds) }) })
            .then(r => r.json())
            .then(d => {
                if (d.recent_count > 0) {
                    document.getElementById('notifyDuplicateWarningText').textContent =
                        `تنبيه: تم إرسال ${d.recent_count} رسالة مشابهة لنفس المجموعة خلال آخر ${d.minutes} دقيقة. تأكد قبل الإرسال مرة أخرى.`;
                    document.getElementById('notifyDuplicateWarning').style.display = 'flex';
                }
            });
    }).finally(() => notifyShowStage('preview'));
}

function notifyForm(obj) {
    const fd = new FormData();
    Object.keys(obj).forEach(k => fd.append(k, obj[k]));
    return fd;
}

/* ---------- Marxalad 2: Dirista dhabta ah ---------- */
function notifyConfirmSend(commPath) {
    const parentIds = JSON.parse(document.getElementById('notifyModalParentIds').value || '[]');
    const bulkType = document.getElementById('notifyModalBulkType').value;
    const sendAll = document.getElementById('notifyModalSendAll').value === '1';
    const message = document.getElementById('notifyModalMessage').value.trim();
    const logType = document.getElementById('notifyModalLogType').value;
    const channel = document.querySelector('input[name="notifyChannel"]:checked').value;
    const resultBox = document.getElementById('notifyModalResult2');
    const sendBtn = document.getElementById('notifyModalSendBtn');

    sendBtn.disabled = true;
    sendBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جارٍ الإرسال...';

    const form = new FormData();
    form.append('message', message);
    form.append('channel', channel);
    form.append('template_id', document.getElementById('notifyModalTemplate').value || 0);

    if (sendAll) {
        form.append('action', 'send_message');
        form.append('mode', 'all');
        form.append('log_type', logType || 'all');
        form.append('parent_ids', JSON.stringify([]));
    } else if (bulkType) {
        form.append('action', 'send_bulk_special');
        form.append('bulk_type', bulkType);
    } else {
        form.append('action', 'send_message');
        form.append('mode', 'selected');
        form.append('parent_ids', JSON.stringify(parentIds));
        form.append('log_type', logType);
    }

    fetch(commPath, { method: 'POST', body: form })
        .then(r => r.json())
        .then(data => {
            sendBtn.disabled = false;
            sendBtn.innerHTML = '<i class="fas fa-paper-plane"></i> تأكيد الإرسال';
            if (data.error) {
                resultBox.innerHTML = '<div class="notify-error">' + data.error + '</div>';
            } else {
                resultBox.innerHTML = '<div class="notify-success">تم الإرسال: ' + data.sent + ' / ' + data.total + '</div>';
                setTimeout(closeNotifyModal, 1500);
            }
        })
        .catch(err => {
            sendBtn.disabled = false;
            sendBtn.innerHTML = '<i class="fas fa-paper-plane"></i> تأكيد الإرسال';
            resultBox.innerHTML = '<div class="notify-error">خطأ في الاتصال بالخادم.</div>';
            console.error(err);
        });
}
