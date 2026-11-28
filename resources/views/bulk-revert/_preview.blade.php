{{-- نافذة «معاينة التراجع»: ما سيُعاد ومن سيُترك، قبل التنفيذ --}}
<style>
    .rv-dialog { margin: auto; border: none; border-radius: 1.25rem; padding: 0; width: min(36rem, calc(100vw - 2rem)); max-height: calc(100vh - 3rem); box-shadow: 0 20px 50px rgba(15, 23, 42, .25); color: #1f2937; }
    .rv-dialog::backdrop { background: rgba(15, 23, 42, .45); }
    .rv-head { padding: 1.1rem 1.4rem .9rem; border-bottom: 1px solid #f1f5f9; }
    .rv-head h3 { margin: 0; font-size: 1.05rem; font-weight: 800; }
    .rv-head p { margin: .2rem 0 0; font-size: .8rem; color: #6b7280; }
    .rv-body { padding: 1rem 1.4rem; overflow-y: auto; max-height: calc(100vh - 13rem); }
    .rv-stats { display: grid; grid-template-columns: 1fr 1fr; gap: .6rem; margin-bottom: 1rem; }
    .rv-stat { border-radius: .9rem; padding: .7rem .9rem; }
    .rv-stat b { display: block; font-size: 1.5rem; font-weight: 900; line-height: 1.2; }
    .rv-stat span { font-size: .78rem; }
    .rv-ok { background: #ecfdf5; color: #047857; }
    .rv-skip { background: #fffbeb; color: #b45309; }
    .rv-title { font-size: .78rem; font-weight: 700; color: #6b7280; margin: .9rem 0 .4rem; }
    .rv-person { border: 1px solid #f1f5f9; border-radius: .8rem; padding: .55rem .8rem; margin-bottom: .4rem; font-size: .82rem; }
    .rv-person .who { font-weight: 700; }
    .rv-person .who small { font-weight: 500; color: #9ca3af; margin-inline-start: .3rem; }
    .rv-change { color: #4b5563; margin-top: .15rem; }
    .rv-change .from { color: #9ca3af; text-decoration: line-through; }
    .rv-change .to { color: #047857; font-weight: 700; }
    .rv-reason { color: #b45309; margin-top: .15rem; }
    .rv-warn { background: #fffbeb; color: #92400e; border-radius: .8rem; padding: .7rem .9rem; font-size: .82rem; margin-bottom: .4rem; }
    .rv-block { background: #fef2f2; color: #b91c1c; border-radius: .8rem; padding: .8rem 1rem; font-size: .88rem; font-weight: 600; }
    .rv-foot { display: flex; gap: .5rem; justify-content: flex-start; padding: .9rem 1.4rem; border-top: 1px solid #f1f5f9; background: #fafafa; }
    .rv-btn { border: none; border-radius: .75rem; padding: .55rem 1.1rem; font: inherit; font-size: .85rem; font-weight: 700; cursor: pointer; }
    .rv-btn:disabled { opacity: .55; cursor: wait; }
    .rv-btn:focus { outline: none; }
    .rv-btn:focus-visible { outline: 2px solid #93c5fd; outline-offset: 2px; }
    .rv-confirm { background: #e11d48; color: #fff; }
    .rv-confirm:hover { background: #be123c; }
    .rv-cancel { background: #fff; color: #374151; border: 1px solid #e5e7eb; }
    .rv-loading { text-align: center; color: #6b7280; padding: 1.5rem 0; font-size: .9rem; }
</style>

<dialog id="revert-preview" class="rv-dialog" dir="rtl">
    <div class="rv-head">
        <h3 id="rv-title">التراجع عن العملية</h3>
        <p id="rv-subtitle">ستُعاد الحقول التي غيّرتها العملية فقط، ويبقى كما هو كل مستفيد تغيّرت عنده بعدها.</p>
    </div>
    <div class="rv-body" id="rv-body"></div>
    <div class="rv-foot">
        <button type="button" class="rv-btn rv-confirm" id="rv-confirm" hidden>تأكيد التراجع</button>
        <button type="button" class="rv-btn rv-cancel" onclick="document.getElementById('revert-preview').close()">إلغاء</button>
    </div>
</dialog>

<script>
(function () {
    const dialog  = document.getElementById('revert-preview');
    const body    = document.getElementById('rv-body');
    const confirm = document.getElementById('rv-confirm');
    const esc     = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const csrf    = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const query   = (ids) => ids ? ids.map((id) => 'member_ids[]=' + encodeURIComponent(id)).join('&') : '';

    function person(p, mode) {
        const who = '<div class="who">' + esc(p.name) + (p.dossier ? '<small>إضبارة ' + esc(p.dossier) + '</small>' : '') + '</div>';
        if (mode === 'skip') {
            return '<div class="rv-person">' + who + '<div class="rv-reason">' + esc(p.reason || '') + '</div></div>';
        }
        const changes = (p.changes || []).map((c) =>
            '<div class="rv-change">' + esc(c.label) + ': <span class="from">' + esc(c.now) + '</span> ← <span class="to">' + esc(c.before) + '</span></div>'
        ).join('');
        return '<div class="rv-person">' + who + changes + '</div>';
    }

    // opts: { previewUrl, revertUrl, title, memberIds (للتراجع الجزئي) }
    window.openRevertPreview = function (opts) {
        document.getElementById('rv-title').textContent = opts.title || 'التراجع عن العملية';
        body.innerHTML = '<div class="rv-loading">جارٍ حساب ما سيُعاد…</div>';
        confirm.hidden = true;
        confirm.disabled = false;
        confirm.textContent = 'تأكيد التراجع';
        dialog.showModal();

        const q = query(opts.memberIds);
        fetch(opts.previewUrl + (q ? '?' + q : ''), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then((r) => { if (!r.ok) throw new Error(); return r.json(); })
            .then((data) => {
                if (data.blocker) {
                    body.innerHTML = '<div class="rv-block">لا يمكن التراجع: ' + esc(data.blocker) + '</div>';
                    return;
                }
                let html = '<div class="rv-stats">'
                    + '<div class="rv-stat rv-ok"><b>' + data.restore.toLocaleString('ar') + '</b><span>مستفيد سيُعاد إلى ما كان عليه قبل العملية</span></div>'
                    + '<div class="rv-stat rv-skip"><b>' + data.skip.toLocaleString('ar') + '</b><span>سيُترك كما هو</span></div></div>';
                if (data.legacy) {
                    html += '<div class="rv-warn"><b>عملية قديمة:</b> لم تُحفظ قيمها بعد التنفيذ، فلا يُعرف من تغيّرت بياناته بعدها — سيُعاد كل المستفيدين إلى ما كانوا عليه قبل العملية، حتى من عُدّل لاحقاً.</div>';
                }
                if (data.samples.length) {
                    html += '<div class="rv-title">أمثلة لما سيُعاد (القيمة الآن ← القيمة بعد التراجع)</div>' + data.samples.map((p) => person(p, 'ok')).join('');
                }
                if (data.skip > 0) {
                    const why = [
                        data.held ? data.held.toLocaleString('ar') + ' غيّرتهم عمليات أحدث — يمكن إعادتهم بعد التراجع عنها' : '',
                        data.changed ? data.changed.toLocaleString('ar') + ' تغيّرت بياناتهم بعد العملية' : '',
                        data.missing ? data.missing.toLocaleString('ar') + ' حُذفوا' : '',
                    ].filter(Boolean);
                    html += '<div class="rv-warn"><b>لماذا يُترك ' + data.skip.toLocaleString('ar') + ':</b> ' + esc(why.join('، و')) + '.</div>';
                }
                if (data.skipped.length) {
                    html += '<div class="rv-title">سيُتركون كما هم' + (data.skip > data.skipped.length ? ' (أول ' + data.skipped.length + ' — القائمة الكاملة في صفحة العملية)' : '') + '</div>'
                        + data.skipped.map((p) => person(p, 'skip')).join('');
                }
                body.innerHTML = html;
                if (data.restore > 0) {
                    confirm.hidden = false;
                    confirm.textContent = 'تأكيد التراجع عن ' + data.restore.toLocaleString('ar') + ' مستفيد';
                } else {
                    body.innerHTML += '<div class="rv-block" style="margin-top:.8rem">لا يوجد من يمكن إعادته.</div>';
                }
            })
            .catch(() => { body.innerHTML = '<div class="rv-block">تعذّر حساب المعاينة — حاول مرة أخرى.</div>'; });

        confirm.onclick = function () {
            confirm.disabled = true;
            confirm.textContent = 'جارٍ التراجع…';
            fetch(opts.revertUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
                body: query(opts.memberIds),
            })
                .then((r) => r.json().catch(() => ({ success: r.ok })))
                .then((data) => {
                    if (data.success !== false) {
                        // من لم يُعَد يُعرض مع السبب؛ وإلا تُحدَّث الصفحة — والرسالة تظهر أعلاها
                        if (data.report_url) location.href = data.report_url; else location.reload();
                    } else {
                        body.innerHTML = '<div class="rv-block">' + esc(data.message || 'حدث خطأ أثناء التراجع.') + '</div>';
                        confirm.hidden = true;
                    }
                })
                .catch(() => {
                    body.innerHTML = '<div class="rv-block">حدث خطأ في الاتصال.</div>';
                    confirm.hidden = true;
                });
        };
    };
})();
</script>
