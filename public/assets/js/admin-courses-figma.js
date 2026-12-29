/* Admin · Khóa học — SUNNY Figma (#1673:115962) interactions */
(() => {
    'use strict';

    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));
    const csrf = () => $('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const toast = (type, msg) => {
        if (!msg) return;
        if (window.TemplateUI && typeof window.TemplateUI.toast === 'function') window.TemplateUI.toast(type, msg);
        else if (type === 'error') window.alert(msg);
    };
    const WD = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];
    const WD_FULL = ['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'];
    const pad = (n) => String(n).padStart(2, '0');
    const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const parseYmd = (s) => { const [y, m, d] = String(s).split('-').map(Number); return new Date(y, (m || 1) - 1, d || 1); };
    const dateLabel = (s, withYear = true) => {
        if (!s) return '';
        const d = parseYmd(s);
        return `${WD_FULL[d.getDay()]}, ${pad(d.getDate())}/${pad(d.getMonth() + 1)}${withYear ? '/' + d.getFullYear() : ''}`;
    };

    const getJson = async (url, params) => {
        const u = new URL(url, window.location.origin);
        Object.entries(params || {}).forEach(([k, v]) => u.searchParams.set(k, v ?? ''));
        try {
            const res = await fetch(u, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await res.json().catch(() => ({ ok: false, message: 'Không đọc được phản hồi từ máy chủ.' }));
            return { ok: res.ok && data.ok !== false, data };
        } catch (_) {
            return { ok: false, data: { message: 'Không thể kết nối máy chủ. Vui lòng thử lại.' } };
        }
    };
    const postJson = async (url, params) => {
        const body = new URLSearchParams({ _token: csrf() });
        Object.entries(params || {}).forEach(([k, v]) => body.set(k, v ?? ''));
        try {
            const res = await fetch(url, {
                method: 'POST', credentials: 'same-origin', body,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await res.json().catch(() => ({ ok: false, message: 'Không đọc được phản hồi từ máy chủ.' }));
            const msg = data.message || (data.errors ? Object.values(data.errors).flat()[0] : '');
            return { ok: res.ok && data.ok !== false, data, msg };
        } catch (_) {
            return { ok: false, data: {}, msg: 'Không thể kết nối máy chủ. Vui lòng thử lại.' };
        }
    };

    /* ---------- 24h time ---------- */
    const normTime = (v) => {
        const s = String(v || '').trim().replace(/[^\d:]/g, '');
        let h; let m;
        if (/^\d{1,2}:\d{1,2}$/.test(s)) [h, m] = s.split(':').map(Number);
        else if (/^\d{3,4}$/.test(s)) { h = Number(s.slice(0, s.length - 2)); m = Number(s.slice(-2)); }
        else if (/^\d{1,2}$/.test(s)) { h = Number(s); m = 0; }
        else return null;
        if (h > 23 || m > 59) return null;
        return `${pad(h)}:${pad(m)}`;
    };
    document.addEventListener('input', (e) => {
        const el = e.target.closest?.('[data-ac-time]');
        if (!el) return;
        el.value = el.value.replace(/[^\d:]/g, '').slice(0, 5);
    });
    document.addEventListener('blur', (e) => {
        const el = e.target.closest?.('[data-ac-time]');
        if (!el || !el.value) return;
        const n = normTime(el.value);
        if (n) el.value = n;
    }, true);

    /* ---------- Dropdowns ---------- */
    const closeDds = (except) => $$('[data-ac-dd].is-open').forEach((dd) => {
        if (dd === except) return;
        dd.classList.remove('is-open');
        const menu = $('.ac-dd-menu', dd); if (menu) menu.hidden = true;
    });
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-ac-dd-btn]');
        if (btn) {
            const dd = btn.closest('[data-ac-dd]');
            const open = !dd.classList.contains('is-open');
            closeDds(dd);
            dd.classList.toggle('is-open', open);
            $('.ac-dd-menu', dd).hidden = !open;
            return;
        }
        if (!e.target.closest('[data-ac-dd]')) closeDds();
    });

    /* ---------- Modals & drawer ---------- */
    const openLayer = (el) => { if (!el) return; el.hidden = false; document.body.style.overflow = 'hidden'; };
    const closeLayer = (el) => {
        if (!el) return;
        if (el.id === 'acInfoForm') return;
        el.hidden = true;
        if (!$$('.ac-overlay:not([hidden]), .ac-drawer-overlay:not([hidden])').length) document.body.style.overflow = '';
        el.dispatchEvent(new CustomEvent('ac:closed'));
    };
    const fillLayer = (layer, ds) => {
        $$('[data-fill]', layer).forEach((n) => {
            const key = n.dataset.fill.replace(/-([a-z])/g, (_, c) => c.toUpperCase());
            if (ds[key] !== undefined) n.textContent = ds[key];
        });
        $$('[data-fill-href]', layer).forEach((n) => {
            const key = n.dataset.fillHref.replace(/-([a-z])/g, (_, c) => c.toUpperCase());
            if (ds[key]) n.href = ds[key];
        });
        const form = $('form[data-ac-form]', layer) || (layer.matches('form') ? layer : null);
        if (form && ds.action) form.action = ds.action;
        if (layer.querySelector('form[data-ac-form]') && ds.action) layer.querySelector('form[data-ac-form]').action = ds.action;
    };
    document.addEventListener('click', (e) => {
        const opener = e.target.closest('[data-ac-modal-open]');
        if (opener) {
            const layer = document.getElementById(opener.dataset.acModalOpen);
            if (layer) { fillLayer(layer, opener.dataset); openLayer(layer); }
            return;
        }
        const drawerBtn = e.target.closest('[data-ac-open-drawer]');
        if (drawerBtn) { openLayer(document.getElementById(drawerBtn.dataset.acOpenDrawer)); return; }
        const closer = e.target.closest('[data-ac-close]');
        if (closer) {
            e.preventDefault();
            e.stopPropagation();
            closeLayer(closer.closest('.ac-overlay, .ac-drawer-overlay'));
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        closeDds();
        const layers = $$('.ac-overlay:not([hidden]), .ac-drawer-overlay:not([hidden])');
        if (layers.length) closeLayer(layers[layers.length - 1]);
    });
    $$('[data-ac-autopen]').forEach(openLayer);

    let confirmHandler = null;
    const confirmModal = $('#acConfirmModal');
    const askConfirm = (title, html, okLabel, onOk) => {
        if (!confirmModal) { if (window.confirm(title)) onOk(); return; }
        $('[data-confirm-title]', confirmModal).textContent = title;
        $('[data-confirm-body]', confirmModal).innerHTML = html;
        const ok = $('[data-confirm-ok]', confirmModal);
        ok.textContent = okLabel; ok.disabled = false;
        confirmHandler = onOk;
        openLayer(confirmModal);
    };
    confirmModal && $('[data-confirm-ok]', confirmModal).addEventListener('click', async (e) => {
        if (!confirmHandler) return;
        e.currentTarget.disabled = true;
        const fn = confirmHandler; confirmHandler = null;
        const keepOpen = await fn();
        if (!keepOpen) closeLayer(confirmModal);
        e.currentTarget.disabled = false;
    });

    /* ---------- Course form validation (Create drawer + E08) ---------- */
    const setFieldError = (field, msg) => {
        if (!field) return;
        field.classList.toggle('has-error', !!msg);
        const p = $('.ac-field-error', field);
        if (p) { p.hidden = !msg; if (msg) p.textContent = msg; }
    };
    const validateCourseForm = (form) => {
        const missing = [];
        $$('[data-ac-required]', form).forEach((el) => {
            if (el.disabled) return;
            const field = el.closest('.ac-field');
            let msg = '';
            if (!String(el.value || '').trim()) msg = el.dataset.acRequired;
            else if (el.hasAttribute('data-ac-time')) {
                const n = normTime(el.value);
                if (!n) msg = 'Nhập giờ theo định dạng 24h (HH:mm)';
                else {
                    el.value = n;
                    const afterName = el.dataset.acAfter;
                    const other = afterName ? form.querySelector(`[name="${afterName}"]`) : null;
                    const on = other ? normTime(other.value) : null;
                    if (on && n <= on) msg = `Giờ kết thúc phải sau giờ bắt đầu (${on}).`;
                }
            } else if (el.name === 'title' && el.value.trim().length < 3) msg = 'Tên khóa học tối thiểu 3 ký tự';
            setFieldError(field, msg);
            if (msg) missing.push(el.dataset.acLabel || msg);
        });
        const daysField = $('[data-ac-days-required]', form);
        if (daysField && $$('input[type=checkbox]', daysField).some((c) => !c.disabled)) {
            const none = !$$('input[type=checkbox]:checked', daysField).length;
            setFieldError(daysField, none ? daysField.dataset.acDaysRequired : '');
            if (none) missing.push('Ngày học trong tuần');
        }
        if (missing.length) {
            toast('error', `Chưa lưu được: nhập ${missing[0]}.`);
            form.querySelector('.ac-field.has-error input, .ac-field.has-error select, .ac-field.has-error textarea')?.focus();
            return false;
        }
        return true;
    };
    document.addEventListener('input', (e) => {
        const f = e.target.closest?.('.ac-field.has-error');
        if (f) setFieldError(f, '');
    });
    document.addEventListener('change', (e) => {
        const f = e.target.closest?.('.ac-field.has-error');
        if (f) setFieldError(f, '');
    });

    const createForm = $('#acCreateForm');
    createForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!validateCourseForm(createForm)) return;
        const btn = createForm.querySelector('button[type=submit]');
        btn.disabled = true;
        const fd = new FormData(createForm);
        try {
            const res = await fetch(createForm.action, {
                method: 'POST', body: fd, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.redirect_url) { window.location.href = data.redirect_url; return; }
            if (data.errors) {
                Object.entries(data.errors).forEach(([k, v]) => setFieldError(createForm.querySelector(`[data-ac-field="${k.split('.')[0]}"]`), v[0]));
                toast('error', 'Chưa lưu được: ' + Object.values(data.errors).flat()[0]);
            } else toast('error', data.message || 'Không tạo được khóa học.');
        } catch (_) {
            toast('error', 'Không tạo được khóa học.');
        }
        btn.disabled = false;
    });

    /* ---------- Info tab: A05 view ↔ E06 edit, E09 discard ---------- */
    const infoForm = $('#acInfoForm');
    if (infoForm) {
        const snapshot = () => new URLSearchParams(new FormData(infoForm)).toString();
        let initial = '';
        const save = $('#acInfoSaveBtn');
        const updateSave = () => {
            const title = infoForm.querySelector('[name="title"]')?.value.trim() || '';
            const teacher = infoForm.querySelector('[name="teacher_id"]')?.value || '';
            const start = normTime(infoForm.querySelector('[name="default_start_time"]')?.value);
            const end = normTime(infoForm.querySelector('[name="default_end_time"]')?.value);
            const days = !!infoForm.querySelector('[name="weekly_days[]"]:checked');
            const valid = title.length >= 3 && !!teacher && !!start && !!end && end > start && days;
            if (save) save.disabled = infoForm.classList.contains('is-readonly') || !valid || snapshot() === initial;
        };
        const setEdit = (on) => {
            infoForm.classList.toggle('is-readonly', !on);
            $$('[data-ac-editable]', infoForm).forEach((el) => { el.disabled = !on; });
            $$('[data-ac-edit-only]', infoForm).forEach((el) => { el.hidden = !on; });
            const editBtn = $('#acInfoEditBtn'); if (editBtn) editBtn.hidden = on;
            if (on) initial = snapshot();
            updateSave();
        };
        infoForm.addEventListener('input', updateSave);
        infoForm.addEventListener('change', updateSave);
        $('#acInfoEditBtn')?.addEventListener('click', () => { setEdit(true); infoForm.querySelector('[name=teacher_id]')?.focus(); });
        $('#acInfoCancelBtn')?.addEventListener('click', () => {
            if (snapshot() !== initial) openLayer($('#acDiscardModal'));
            else setEdit(false);
        });
        $('#acDiscardConfirm')?.addEventListener('click', () => { infoForm.reset(); closeLayer($('#acDiscardModal')); window.location.reload(); });
        infoForm.addEventListener('submit', (e) => { if (!validateCourseForm(infoForm)) e.preventDefault(); });
        if (infoForm.dataset.acStartEdit === '1') setEdit(true);
    }

    /* ---------- Schedule tab (B01–B19) ---------- */
    const sched = $('#acSchedule');
    if (sched) {
        const list = $('#acSessionList');
        const items = () => $$('[data-ac-session]', list);
        const clearPreview = () => items().forEach((it) => {
            const row = $('[data-ac-row]', it); row.classList.remove('is-preview-changed');
            const pill = $('[data-ac-pill]', it);
            pill.className = `ac-pill ac-pill--${pill.dataset.origTone}`; pill.textContent = pill.dataset.origLabel;
        });
        const markPreview = (changes, label) => {
            clearPreview();
            (changes || []).forEach((c) => {
                const it = list.querySelector(`[data-ac-session][data-id="${c.id}"]`);
                if (!it) return;
                $('[data-ac-row]', it).classList.add('is-preview-changed');
                const pill = $('[data-ac-pill]', it);
                pill.className = 'ac-pill ac-pill--warning'; pill.textContent = c.makeup ? 'Buổi bù' : label;
            });
        };
        const closeEditors = () => { $$('.ac-inline-card', sched).forEach((n) => n.remove()); items().forEach((it) => { $('[data-ac-row]', it).hidden = false; }); clearPreview(); };
        const field = (label, html) => `<label class="ac-inline-field"><small>${label}</small>${html}</label>`;
        const changeList = (changes) => `<div class="ac-change-list">${(changes || []).map((c) =>
            `<div class="ac-change-row"><strong>Buổi ${esc(c.session_no)}</strong><span class="ac-change-old">${esc(c.old_short_label || '')}</span>→<span class="ac-change-new">${esc(c.new_full_label || '')}</span></div>`).join('')}</div>`;
        const done = (r) => { if (r.ok) { window.location.href = r.data.redirect_url || window.location.href; return false; } toast('error', r.msg || 'Không lưu được.'); return false; };

        // B02 – B08 sửa buổi
        const openEdit = (it) => {
            closeEditors();
            const ds = it.dataset;
            const card = document.createElement('div');
            card.className = 'ac-inline-card';
            card.innerHTML = `<div class="ac-inline-row">
                <span class="ac-inline-badge">Buổi ${esc(ds.no)}</span>
                ${field('Ngày học', `<input type="date" class="ac-inline-input ac-inline-input--date" name="session_date" value="${esc(ds.date)}">`)}
                ${field('Bắt đầu', `<input type="text" class="ac-inline-input ac-inline-input--time" name="start_time" data-ac-time maxlength="5" value="${esc(ds.start || sched.dataset.defStart)}">`)}
                ${field('Kết thúc', `<input type="text" class="ac-inline-input ac-inline-input--time" name="end_time" data-ac-time maxlength="5" value="${esc(ds.end || sched.dataset.defEnd)}">`)}
                <span class="ac-inline-spacer"></span>
                <div class="ac-inline-actions"><button type="button" class="ac-btn ac-btn-outline ac-btn--sm" data-x>Hủy</button><button type="button" class="ac-btn ac-btn-primary ac-btn--sm" data-ok>Lưu</button></div>
            </div><p class="ac-inline-note is-error" data-err hidden></p>`;
            $('[data-ac-row]', it).hidden = true;
            it.appendChild(card);
            $('[data-x]', card).onclick = closeEditors;
            $('[data-ok]', card).onclick = async () => {
                const vals = { session_id: ds.id, session_date: $('[name=session_date]', card).value, start_time: normTime($('[name=start_time]', card).value) || '', end_time: normTime($('[name=end_time]', card).value) || '' };
                $$('.ac-inline-input', card).forEach((i) => i.classList.remove('has-error'));
                const err = $('[data-err]', card); err.hidden = true;
                const r = await getJson(sched.dataset.checkUrl, vals);
                if (!r.ok) {
                    const f = r.data.field || 'session_date';
                    $(`[name=${f}]`, card)?.classList.add('has-error');
                    err.textContent = r.data.message || 'Lịch chưa hợp lệ.'; err.hidden = false;
                    return;
                }
                askConfirm(`Lưu lịch mới cho buổi ${ds.no}?`,
                    `Buổi ${esc(ds.no)} chuyển sang <strong>${esc(r.data.formatted_date)} · ${esc(r.data.time_range)}</strong>. Học viên và giáo viên sẽ được thông báo lịch mới.`,
                    'Lưu lịch mới',
                    async () => done(await postJson(ds.updateUrl, { session_date: vals.session_date, start_time: vals.start_time, end_time: vals.end_time })));
            };
        };

        // B09 – B14 lùi lịch
        const openShift = (it) => {
            closeEditors();
            const ds = it.dataset;
            let preview = null;
            const card = document.createElement('div');
            card.className = 'ac-inline-card';
            card.innerHTML = `<div class="ac-inline-row">
                ${field(`Lùi Buổi ${esc(ds.no)} sang ngày`, `<input type="date" class="ac-inline-input ac-inline-input--date" name="shift_date" min="${esc(ds.date)}">`)}
                <span class="ac-inline-meta">Hiện tại: ${esc(dateLabel(ds.date))}${ds.start ? ' · ' + esc(ds.start) + ' – ' + esc(ds.end) : ''}</span>
                <span class="ac-inline-spacer"></span>
                <div class="ac-inline-actions"><button type="button" class="ac-btn ac-btn-outline ac-btn--sm" data-x>Hủy</button><button type="button" class="ac-btn ac-btn-primary ac-btn--sm" data-ok disabled>Lùi lịch</button></div>
            </div><p class="ac-inline-note" data-note hidden></p>`;
            $('[data-ac-row]', it).hidden = true;
            it.appendChild(card);
            const input = $('[name=shift_date]', card); const note = $('[data-note]', card); const ok = $('[data-ok]', card);
            $('[data-x]', card).onclick = closeEditors;
            input.addEventListener('change', async () => {
                ok.disabled = true; preview = null; clearPreview();
                if (!input.value) { note.hidden = true; return; }
                const r = await getJson(sched.dataset.shiftPreviewUrl, { from_session_id: ds.id, shift_date: input.value });
                note.hidden = false;
                note.classList.toggle('is-error', !r.ok);
                input.classList.toggle('has-error', !r.ok);
                note.textContent = r.ok ? r.data.notice : (r.data.message || 'Không thể lùi lịch sang ngày này.');
                if (r.ok) { preview = r.data; ok.disabled = false; markPreview(r.data.changes, 'Dời lịch'); }
            });
            ok.onclick = () => {
                if (!preview) return;
                askConfirm(`Lùi lịch từ Buổi ${ds.no}?`,
                    `${changeList(preview.changes)}<p style="margin:10px 0 0">${preview.changes.length} buổi dời theo lịch tuần ${esc(preview.weekday_labels || '')}. Học viên và giáo viên sẽ được thông báo.</p>`,
                    'Lùi lịch',
                    async () => done(await postJson(sched.dataset.shiftUrl, { from_session_id: ds.id, shift_date: input.value })));
            };
        };

        // B15 – B19 buổi bù
        const openMakeup = () => {
            closeEditors();
            let plan = null;
            const card = document.createElement('div');
            card.className = 'ac-inline-card';
            card.innerHTML = `<div class="ac-inline-row">
                <span class="ac-inline-badge">Buổi bù</span>
                ${field('Ngày học bù', `<input type="date" class="ac-inline-input ac-inline-input--date" name="date" min="${ymd(new Date())}">`)}
                ${field('Bắt đầu', `<input type="text" class="ac-inline-input ac-inline-input--time" name="start_time" data-ac-time maxlength="5" value="${esc(sched.dataset.defStart)}">`)}
                ${field('Kết thúc', `<input type="text" class="ac-inline-input ac-inline-input--time" name="end_time" data-ac-time maxlength="5" value="${esc(sched.dataset.defEnd)}">`)}
                <span class="ac-inline-spacer"></span>
                <div class="ac-inline-actions"><button type="button" class="ac-btn ac-btn-outline ac-btn--sm" data-x>Hủy</button><button type="button" class="ac-btn ac-btn-primary ac-btn--sm" data-ok disabled>Thêm buổi bù</button></div>
            </div><p class="ac-inline-note" data-note>Chọn ngày trống trong tuần. Nội dung buổi sắp tới chuyển sang ngày bù, các buổi sau dồn lên.</p>`;
            const firstUpcoming = items().find((it) => it.dataset.ended !== '1');
            if (firstUpcoming) list.insertBefore(card, firstUpcoming); else list.appendChild(card);
            card.scrollIntoView({ behavior: 'smooth', block: 'center' });
            const note = $('[data-note]', card); const ok = $('[data-ok]', card);
            const vals = () => ({ date: $('[name=date]', card).value, start_time: normTime($('[name=start_time]', card).value) || '', end_time: normTime($('[name=end_time]', card).value) || '' });
            $('[data-x]', card).onclick = closeEditors;
            const refresh = async () => {
                ok.disabled = true; plan = null; clearPreview();
                const v = vals(); if (!v.date) return;
                $$('.ac-inline-input', card).forEach((i) => i.classList.remove('has-error'));
                const r = await getJson(sched.dataset.makeupPreviewUrl, v);
                note.classList.toggle('is-error', !r.ok);
                if (!r.ok) { $(`[name=${r.data.field || 'date'}]`, card)?.classList.add('has-error'); note.textContent = r.data.message || 'Ngày bù chưa hợp lệ.'; return; }
                plan = r.data; ok.disabled = false; note.textContent = r.data.preview_note || '';
                markPreview(r.data.changes, 'Dồn lên');
            };
            $$('input', card).forEach((i) => i.addEventListener('change', refresh));
            ok.onclick = () => {
                if (!plan) return;
                askConfirm(`Thêm buổi bù ${plan.makeup_short_label}?`,
                    `${changeList(plan.changes)}<p style="margin:10px 0 0">Giờ học ${esc(plan.time_range)} · khóa kết thúc ${esc(plan.end_date_formatted)}.</p>`,
                    'Thêm buổi bù',
                    async () => done(await postJson(sched.dataset.makeupUrl, vals())));
            };
        };

        sched.addEventListener('click', (e) => {
            const edit = e.target.closest('[data-ac-edit]');
            if (edit && !edit.disabled) { openEdit(edit.closest('[data-ac-session]')); return; }
            const shift = e.target.closest('[data-ac-shift]');
            if (shift && !shift.disabled) { openShift(shift.closest('[data-ac-session]')); return; }
            if (e.target.closest('#acMakeupToggle')) openMakeup();
        });
    }

    /* ---------- Exams tab (C01–C07) ---------- */
    const exams = $('#acExams');
    if (exams) {
        let sessions = [];
        let events = [];
        try { sessions = JSON.parse(exams.dataset.sessions || '[]'); } catch (_) { /* noop */ }
        try { events = JSON.parse($('#acExamEvents')?.textContent || '[]'); } catch (_) { /* noop */ }
        const byDate = sessions.reduce((m, s) => { (m[s.date] = m[s.date] || []).push(s); return m; }, {});
        let draft = null;

        const conflictWarn = (form) => {
            const od = form.open_date.value; const cd = form.close_date.value || od;
            const warn = $('[data-ac-exam-warn]', form);
            const hits = [];
            if (od) {
                for (let d = parseYmd(od); ymd(d) <= cd && hits.length < 3; d.setDate(d.getDate() + 1)) {
                    (byDate[ymd(d)] || []).forEach((s) => hits.push(`${dateLabel(s.date, false)} có Buổi học ${s.start}–${s.end} trùng thời gian mở bài thi.`));
                }
            }
            warn.hidden = !hits.length; warn.textContent = hits.join(' ');
            draft = od ? { open: od, close: cd } : null;
            renderCal();
        };

        exams.addEventListener('click', (e) => {
            const card = e.target.closest('[data-ac-exam]');
            if (e.target.closest('[data-ac-exam-edit]') && card) {
                $$('[data-ac-exam]', exams).forEach((c) => {
                    c.classList.remove('is-editing');
                    const v = $('[data-ac-exam-view]', c); if (v) v.hidden = false;
                    $('[data-ac-exam-form]', c).hidden = true;
                });
                card.classList.add('is-editing');
                const view = $('[data-ac-exam-view]', card); if (view) view.hidden = true;
                const form = $('[data-ac-exam-form]', card); form.hidden = false; conflictWarn(form);
                return;
            }
            if (e.target.closest('[data-ac-exam-cancel]') && card) {
                card.classList.remove('is-editing');
                const view = $('[data-ac-exam-view]', card); if (view) view.hidden = false;
                $('[data-ac-exam-form]', card).hidden = true; draft = null; renderCal();
                return;
            }
            if (e.target.closest('[data-ac-fullcal-toggle]')) {
                const cal = $('#acFullCal'); cal.hidden = !cal.hidden; renderCal();
            }
        });
        const syncExamDatetimeFields = (form) => {
            if (!form) return;
            const openDt = $('[data-ac-exam-dt="open"]', form);
            const closeDt = $('[data-ac-exam-dt="close"]', form);
            if (openDt) {
                const raw = String(openDt.value || '').trim();
                const [d, t] = raw.includes('T') ? raw.split('T') : ['', ''];
                if (form.open_date) form.open_date.value = d || '';
                if (form.open_time) form.open_time.value = (t || '').slice(0, 5);
            }
            if (closeDt) {
                const raw = String(closeDt.value || '').trim();
                const [d, t] = raw.includes('T') ? raw.split('T') : ['', ''];
                if (form.close_date) form.close_date.value = d || '';
                if (form.close_time) form.close_time.value = (t || '').slice(0, 5);
            }
        };

        exams.addEventListener('input', (e) => {
            const f = e.target.closest('[data-ac-exam-form]');
            if (f && e.target.matches('[data-ac-exam-dt]')) {
                syncExamDatetimeFields(f);
                conflictWarn(f);
            }
        });
        exams.addEventListener('change', (e) => { const f = e.target.closest('[data-ac-exam-form]'); if (f) { syncExamDatetimeFields(f); conflictWarn(f); } });
        exams.addEventListener('submit', async (e) => {
            const form = e.target.closest('[data-ac-exam-form]');
            if (!form) return;
            e.preventDefault();
            syncExamDatetimeFields(form);
            const err = $('[data-ac-exam-error]', form);
            const v = { open_date: form.open_date.value, open_time: normTime(form.open_time.value) || '', close_date: form.close_date.value || form.open_date.value, close_time: normTime(form.close_time.value) || '' };
            if (!v.open_date || !v.open_time || !v.close_time) { err.hidden = false; err.textContent = 'Nhập đủ ngày mở, giờ mở và giờ đóng (24h).'; return; }
            if (`${v.close_date} ${v.close_time}` <= `${v.open_date} ${v.open_time}`) { err.hidden = false; err.textContent = 'Thời gian đóng phải sau thời gian mở.'; return; }
            err.hidden = true;
            const r = await postJson(form.action, v);
            if (r.ok) window.location.href = r.data.redirect_url || window.location.href;
            else { err.hidden = false; err.textContent = r.msg || 'Không lưu được lịch thi.'; }
        });

        // C06 full calendar
        let calMonth = new Date(); calMonth.setDate(1);
        const renderCal = () => {
            const cal = $('#acFullCal');
            if (!cal || cal.hidden) return;
            const y = calMonth.getFullYear(); const m = calMonth.getMonth();
            const start = new Date(y, m, 1); const offset = (start.getDay() + 6) % 7; start.setDate(1 - offset);
            const inRange = (d, ev) => d >= ev.open && d <= ev.close;
            let cells = '';
            for (let i = 0; i < 42; i++) {
                const d = new Date(start); d.setDate(start.getDate() + i);
                const k = ymd(d);
                const evs = (byDate[k] || []).map((s) => `<span class="ac-cal-ev ac-cal-ev--session"><b>Buổi ${esc(s.no)}</b>${esc(s.start)}–${esc(s.end)}</span>`)
                    .concat(events.filter((ev) => inRange(k, ev)).map((ev) => `<span class="ac-cal-ev ac-cal-ev--exam">${esc(ev.title)}</span>`))
                    .concat(draft && inRange(k, draft) ? ['<span class="ac-cal-ev ac-cal-ev--draft">Đang đặt lịch</span>'] : []);
                cells += `<div class="ac-fullcal-cell ${d.getMonth() !== m ? 'is-out' : ''}"><span class="ac-fullcal-daynum">${d.getDate()}</span>${evs.join('')}</div>`;
            }
            cal.innerHTML = `<div class="ac-fullcal-bar">
                    <strong>Lịch lớp ${esc(exams.dataset.code)} · ${esc(exams.dataset.title)}</strong>
                    <div class="ac-fullcal-nav">
                        <button type="button" class="ac-icon-btn" data-cal="-1" aria-label="Tháng trước">‹</button>
                        <strong>Tháng ${m + 1}, ${y}</strong>
                        <button type="button" class="ac-icon-btn" data-cal="1" aria-label="Tháng sau">›</button>
                        <button type="button" class="ac-btn ac-btn-outline ac-btn--sm" data-cal="0">Hôm nay</button>
                    </div>
                </div>
                <div class="ac-mini-cal-legend" style="border:0;padding:0">
                    <span><i class="ac-mini-cal-dot" style="display:inline-block"></i> Buổi học</span>
                    <span><i class="ac-mini-cal-dot" style="display:inline-block;background:#10B266"></i> Bài thi đã đặt</span>
                    <span><i class="ac-mini-cal-dot" style="display:inline-block;background:#0D99FF"></i> Đang đặt lịch</span>
                </div>
                <div class="ac-fullcal-grid">${['Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7', 'Chủ nhật'].map((t) => `<div class="ac-fullcal-th">${t}</div>`).join('')}${cells}</div>
                ${draft ? `<div class="ac-fullcal-foot"><span>Đang đặt: ${esc(dateLabel(draft.open, false))} → ${esc(dateLabel(draft.close))}</span><button type="button" class="ac-btn ac-btn-blue ac-btn--sm" data-cal-back>Quay lại đặt lịch</button></div>` : ''}`;
        };
        $('#acFullCal')?.addEventListener('click', (e) => {
            const b = e.target.closest('[data-cal]');
            if (b) {
                const step = Number(b.dataset.cal);
                if (step === 0) { calMonth = new Date(); calMonth.setDate(1); } else calMonth.setMonth(calMonth.getMonth() + step);
                renderCal(); return;
            }
            if (e.target.closest('[data-cal-back]')) {
                $('#acFullCal').hidden = true;
                $('.ac-exam-card.is-editing')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    }

    /* ---------- Members tab (D01–D05) ---------- */
    const members = $('#acMembers');
    if (members) {
        const filter = $('#acMemberFilter');
        filter?.addEventListener('input', () => {
            const q = filter.value.trim().toLowerCase();
            let shown = 0;
            $$('[data-ac-member-row]', members).forEach((tr) => { const hit = !q || tr.dataset.search.includes(q); tr.hidden = !hit; if (hit) shown++; });
            const none = $('#acMemberNoMatch'); if (none) none.hidden = shown > 0;
            const wrap = $('.ac-table-wrap', members); if (wrap) wrap.hidden = shown === 0;
        });

        // Add student
        const addForm = $('#acAddMemberForm');
        if (addForm) {
            const q = $('[data-ac-member-q]', addForm); const box = $('[data-ac-member-results]', addForm);
            const submit = $('[data-ac-member-submit]', addForm); const idInput = addForm.student_id;
            let timer = null;
            const load = async () => {
                const r = await getJson(members.dataset.searchUrl, { q: q.value.trim() });
                const items = r.data.items || [];
                const selId = String(idInput.value || '');
                box.innerHTML = items.length
                    ? `<div class="ac-course-picker-head">${items.length} học sinh</div>` + items.map((it) => {
                        const dis = Boolean(it.in_course);
                        const isSel = !dis && selId !== '' && String(it.id) === selId;
                        const metaParts = [];
                        if (it.in_course) {
                            metaParts.push('Đã trong khóa');
                        } else if (it.busy) {
                            metaParts.push(`Đang học ${esc(it.busy_title || 'khóa khác')}`);
                        } else if (it.student_code || it.phone) {
                            metaParts.push(esc(it.student_code || it.phone));
                        }
                        if (it.status && it.status !== 'active') {
                            metaParts.push('Đã khóa');
                        }
                        const sub = metaParts.join(' · ');
                        return `<button type="button" class="ac-dd-opt${isSel ? ' is-selected' : ''}" data-id="${esc(it.id)}" ${dis ? 'disabled style="opacity:.5;cursor:not-allowed"' : ''}><span>${esc(it.name)}</span><small class="ac-cell-code">${sub}</small></button>`;
                    }).join('')
                    : '<p class="ac-course-picker-head">Không tìm thấy học viên.</p>';
            };
            q.addEventListener('input', () => { idInput.value = ''; submit.disabled = true; clearTimeout(timer); timer = setTimeout(load, 220); });
            box.addEventListener('click', (e) => {
                const b = e.target.closest('[data-id]'); if (!b || b.disabled) return;
                $$('.is-selected', box).forEach((n) => n.classList.remove('is-selected'));
                b.classList.add('is-selected'); idInput.value = b.dataset.id; submit.disabled = false;
            });
            $('[data-ac-modal-open="acAddMemberModal"]')?.addEventListener('click', () => { q.value = ''; idInput.value = ''; submit.disabled = true; load(); setTimeout(() => q.focus(), 50); });
        }

        // Transfer
        const tForm = $('#acTransferForm');
        if (tForm) {
            const box = $('[data-ac-course-results]', tForm); const q = $('[data-ac-course-q]', tForm);
            const label = $('[data-ac-target-label]', tForm); const submit = $('[data-ac-transfer-submit]', tForm);
            let courses = []; try { courses = JSON.parse(box.dataset.courses || '[]'); } catch (_) { /* noop */ }
            const render = () => {
                const s = q.value.trim().toLowerCase();
                const hits = courses.filter((c) => !s || `${c.code} ${c.title} ${c.program}`.toLowerCase().includes(s));
                const sel = tForm.target_course_id.value;
                box.innerHTML = `<div class="ac-course-picker-head">${hits.length} kết quả · khóa đang học hoặc sắp khai giảng</div>` + hits.map((c) =>
                    `<button type="button" class="ac-dd-opt ${String(c.id) === sel ? 'is-selected' : ''}" data-id="${c.id}"><span><strong>${esc(c.code)}</strong> · ${esc(c.title)}<br><small class="ac-cell-code">${esc(c.program)} · ${esc(c.status)}</small></span>${String(c.id) === sel ? '✓' : ''}</button>`).join('');
            };
            q.addEventListener('focus', () => { render(); box.hidden = false; });
            q.addEventListener('input', () => { render(); box.hidden = false; });
            tForm.addEventListener('click', (e) => {
                if (!e.target.closest('[data-ac-course-q]') && !e.target.closest('[data-ac-course-results]')) box.hidden = true;
            });
            box.addEventListener('click', (e) => {
                const b = e.target.closest('[data-id]'); if (!b) return;
                const c = courses.find((x) => String(x.id) === b.dataset.id);
                tForm.target_course_id.value = c.id;
                label.textContent = `${c.code} · ${c.program || c.title}`;
                q.value = `${c.code} · ${c.title}`;
                submit.disabled = false;
                box.hidden = true;
            });
            members.addEventListener('click', (e) => {
                const b = e.target.closest('[data-ac-transfer]'); if (!b) return;
                tForm.action = b.dataset.action; tForm.target_course_id.value = ''; label.textContent = 'Chưa chọn'; submit.disabled = true; q.value = '';
                $$('[data-fill="name"]', tForm).forEach((n) => { n.textContent = b.dataset.name; });
                render(); box.hidden = true; openLayer($('#acTransferModal'));
            });
        }

        // History
        let history = {}; try { history = JSON.parse($('#acHistoryData')?.textContent || '{}'); } catch (_) { /* noop */ }
        members.addEventListener('click', (e) => {
            const b = e.target.closest('[data-ac-history]'); if (!b) return;
            const layer = $('#acHistoryModal');
            $('[data-fill="name"]', layer).textContent = b.dataset.name;
            const rows = history[b.dataset.uid] || [];
            $('[data-ac-history-list]', layer).innerHTML = rows.length ? rows.map((h) =>
                `<div class="ac-change-row"><strong>${esc(h.code)}</strong><span>${esc(h.joined)}${h.left ? ' → ' + esc(h.left) : ''}</span><span class="ac-change-new">${esc(h.status)}</span></div>`).join('') : '<p>Chưa có lịch sử.</p>';
            openLayer(layer);
        });
    }
})();
