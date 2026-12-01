<!-- ==========================================================
     NOTIFY MODAL v2 — marxalad-2 ah (Qor → Fiiri oo Dir)
     Ku dar hal mar bog kasta oo leh button "إرسال إشعار"
     ========================================================== -->
<style>
    #notifyModal {
        display: none;
        position: fixed; inset: 0; background: rgba(15,23,42,.55);
        z-index: 9999; align-items: center; justify-content: center; padding: 16px;
    }
    #notifyModal.open { display: flex; }
    .notify-box {
        background: #fff; border-radius: 18px; padding: 24px;
        max-width: 480px; width: 100%; box-shadow: 0 20px 50px rgba(0,0,0,.25);
        max-height: 88vh; overflow-y: auto;
    }
    .notify-box h3 { color: #0A192F; font-size: 17px; margin-bottom: 4px; }
    .notify-count { font-size: 12.5px; color: #64748b; margin-bottom: 14px; }
    .notify-box textarea {
        width: 100%; min-height: 110px; padding: 12px; border-radius: 12px;
        border: 1px solid #e2e8f0; font-family: inherit; font-size: 14px; resize: vertical;
    }
    .notify-box select {
        width: 100%; padding: 10px 12px; border-radius: 10px; border: 1px solid #e2e8f0;
        font-family: inherit; font-size: 13.5px; margin-bottom: 10px; background: #fff;
    }
    .notify-label { font-size: 12px; font-weight: 700; color: #334155; display: block; margin: 12px 0 6px; }
    .notify-channels { display: flex; gap: 14px; margin: 6px 0 4px; flex-wrap: wrap; }
    .notify-channels label { display: flex; align-items: center; gap: 6px; font-size: 13px; cursor: pointer; color: #334155; }
    .notify-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 16px; }
    .notify-actions button {
        border: none; padding: 10px 20px; border-radius: 10px; font-weight: 600; cursor: pointer; font-size: 13.5px;
    }
    .notify-btn-cancel { background: #f3f4f6; color: #64748b; }
    .notify-btn-send { background: #10B981; color: #fff; display:flex; align-items:center; gap:8px; }
    .notify-btn-back { background: #f3f4f6; color: #64748b; display:flex; align-items:center; gap:8px; }
    .notify-error { background: #fee2e2; color: #991b1b; padding: 10px 14px; border-radius: 10px; font-size: 13px; margin-top: 10px; }
    .notify-success { background: #d1fae5; color: #065f46; padding: 10px 14px; border-radius: 10px; font-size: 13px; margin-top: 10px; }
    .notify-warn { background: #fef3c7; color: #92400e; padding: 10px 14px; border-radius: 10px; font-size: 12.5px; margin-top: 12px; display:flex; align-items:flex-start; gap:8px; }
    .notify-preview-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; margin-top: 8px; }
    .notify-preview-box .lbl { font-size: 11.5px; color: #94a3b8; font-weight: 700; margin-bottom: 4px; }
    .notify-preview-box .val { font-size: 13.5px; color: #1e293b; margin-bottom: 10px; white-space: pre-wrap; }
    .btn-notify-trigger {
        background: #0A192F; color: #fff; border: none; padding: 10px 18px; border-radius: 10px;
        font-size: 13.5px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;
        text-decoration: none;
    }
    .btn-notify-trigger:hover { opacity: .9; }
    .btn-notify-trigger.small { padding: 6px 12px; font-size: 12.5px; border-radius: 8px; }
</style>

<div id="notifyModal">
    <div class="notify-box">

        <!-- ===== MARXALADDA 1: QORISTA ===== -->
        <div id="notifyStageCompose">
            <h3 id="notifyModalTitle"><i class="fas fa-bell"></i> إرسال إشعار</h3>
            <div class="notify-count">عدد المستلمين: <strong id="notifyModalCount">0</strong></div>

            <label class="notify-label">قالب جاهز (اختياري)</label>
            <select id="notifyModalTemplate" onchange="notifyApplyTemplate()">
                <option value="">— بدون قالب، اكتب رسالة مخصصة —</option>
            </select>

            <label class="notify-label">نص الرسالة</label>
            <textarea id="notifyModalMessage" placeholder="اكتب نص الرسالة هنا... يمكنك استخدام {parent_name}"></textarea>

            <label class="notify-label">طريقة الإرسال</label>
            <div class="notify-channels">
                <label><input type="radio" name="notifyChannel" id="notifyChannelBoth" value="both" checked> SMS + إشعار داخل التطبيق</label>
                <label><input type="radio" name="notifyChannel" value="in_app"> إشعار داخل التطبيق فقط</label>
                <label><input type="radio" name="notifyChannel" value="sms"> SMS فقط</label>
            </div>

            <input type="hidden" id="notifyModalLogType" value="individual">
            <input type="hidden" id="notifyModalParentIds" value="[]">
            <input type="hidden" id="notifyModalBulkType" value="">
            <input type="hidden" id="notifyModalSendAll" value="">
            <input type="hidden" id="notifyModalTemplateType" value="general">
            <div id="notifyModalResult"></div>

            <div class="notify-actions">
                <button type="button" class="notify-btn-cancel" onclick="closeNotifyModal()">إلغاء</button>
                <button type="button" class="notify-btn-send" onclick="notifyGoPreview()">
                    <i class="fas fa-eye"></i> معاينة
                </button>
            </div>
        </div>

        <!-- ===== MARXALADDA 2: FIIRI OO DIR ===== -->
        <div id="notifyStagePreview" style="display:none;">
            <h3><i class="fas fa-eye"></i> معاينة قبل الإرسال</h3>

            <div class="notify-preview-box">
                <div class="lbl">عدد المستلمين</div>
                <div class="val" id="pvNotifyCount">—</div>
                <div class="lbl">طريقة الإرسال</div>
                <div class="val" id="pvNotifyChannel">—</div>
                <div class="lbl">نص الرسالة</div>
                <div class="val" id="pvNotifyMessage">—</div>
            </div>

            <div id="notifyDuplicateWarning" class="notify-warn" style="display:none;">
                <i class="fas fa-triangle-exclamation" style="margin-top:2px;"></i>
                <span id="notifyDuplicateWarningText"></span>
            </div>

            <div id="notifyModalResult2"></div>

            <div class="notify-actions">
                <button type="button" class="notify-btn-back" onclick="notifyBackToCompose()"><i class="fas fa-arrow-right"></i> تعديل</button>
                <button type="button" id="notifyModalSendBtn" class="notify-btn-send" onclick="notifyConfirmSend('<?= $notify_comm_path ?? 'communication.php' ?>')">
                    <i class="fas fa-paper-plane"></i> تأكيد الإرسال
                </button>
            </div>
        </div>

    </div>
</div>
