(() => {
    'use strict';
    const root = document.getElementById('snVideoRecordPage');
    if (!root) return;
    const data = JSON.parse(root.dataset.recordData || '{}');
    const courses = Array.isArray(data.courses) ? data.courses : [];
    const selected = Number(root.dataset.selectedCourse || 0);
    const $ = (id) => document.getElementById(id);
    const menu = $('snVrCourseMenu');
    const button = $('snVrCourseButton');
    let activeCourse = null;
    let snapshots;
    let saving = false;
    let toastTimer = 0;

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const normalize = (value) => String(value ?? '').trim();
    const isValidSecureUrl = (value) => /^https:\/\//i.test(value) && (() => { try { return new URL(value).protocol === 'https:'; } catch { return false; } })();
    snapshots = new Map(courses.map((course) => [course.id, new Map(course.rows.map((row) => [row.session_id, normalize(row.url)]))]));
    const dirtyRows = () => activeCourse ? activeCourse.rows.filter((row) => normalize(row.url) !== snapshots.get(activeCourse.id)?.get(row.session_id)) : [];

    const showToast = (message, isError = false) => {
        const toast = $('snVrToast');
        toast.textContent = message;
        toast.classList.toggle('is-error', isError);
        toast.hidden = false;
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(() => { toast.hidden = true; }, 3600);
    };

    const rowState = (row) => {
        if (row.error) return ['Sai link', 'sn-vr-status sn-vr-status--error'];
        const savedUrl = snapshots.get(activeCourse?.id)?.get(row.session_id) || '';
        if (normalize(row.url) !== savedUrl) return ['Chưa lưu', 'sn-vr-status sn-vr-status--unsaved'];
        if (normalize(row.url)) return ['Đã gắn', 'sn-vr-status sn-vr-status--saved'];
        if (row.locked) return ['Chưa diễn ra', 'sn-vr-status'];
        return ['Chưa có link', 'sn-vr-status sn-vr-status--waiting'];
    };
    const renderRows = () => {
        if (!activeCourse) return;
        const q = normalize($('snVrSearch').value).toLocaleLowerCase('vi');
        const visibleRows = activeCourse.rows.filter((row) => (`Buổi ${row.number} ${row.title} ${row.date} ${row.time}`).toLocaleLowerCase('vi').includes(q));
        $('snVrRows').innerHTML = visibleRows.map((row) => {
            const [label, statusClass] = rowState(row);
            const field = row.locked
                ? `<div class="sn-vr-link-display is-locked"><img src="/assets/images/admin-record-lock.svg" width="24" height="24" alt=""><span>Mở khi buổi học kết thúc</span></div>`
                : row.error
                    ? `<button class="sn-vr-link-display is-error" type="button" data-record-edit="${row.session_id}"><img src="/assets/images/admin-record-link-error.svg" width="24" height="24" alt=""><span>${escapeHtml(row.url)}</span></button>`
                    : row.editing
                    ? `<div class="sn-vr-link-edit"><img src="/assets/images/admin-record-link.svg" width="24" height="24" alt=""><input class="sn-vr-link${row.error ? ' is-error' : ''}" type="url" inputmode="url" data-record-url="${row.session_id}" value="${escapeHtml(row.url)}" placeholder="Dán link video record…" aria-label="Link video record buổi ${row.number}" aria-invalid="${row.error ? 'true' : 'false'}"></div>`
                    : `<button class="sn-vr-link-display" type="button" data-record-edit="${row.session_id}"><img src="/assets/images/admin-record-link.svg" width="24" height="24" alt=""><span class="${normalize(row.url) ? '' : 'is-placeholder'}">${escapeHtml(row.url || 'Dán link video record…')}</span></button>`;
            return `<article class="sn-vr-row" data-session-id="${row.session_id}">
                <div class="sn-vr-session"><strong>Buổi ${row.number}</strong><span>${escapeHtml(row.title)}</span></div>
                <span class="sn-vr-date">${escapeHtml(row.date)}</span>
                <span class="sn-vr-time">${escapeHtml(row.time)}</span>
                <div class="sn-vr-link-wrap">
                    ${field}
                    ${row.error ? `<p class="sn-vr-link-hint">${escapeHtml(row.error)}</p>` : ''}
                </div>
                <div class="sn-vr-status-cell"><span class="${statusClass}">${label}</span>${normalize(row.url) && !row.locked && !row.error ? `<button class="sn-vr-delete" type="button" data-record-clear="${row.session_id}" aria-label="Xóa link buổi ${row.number}" title="Xóa link"><img src="/assets/images/admin-record-trash.svg" width="18" height="18" alt=""></button>` : ''}</div>
            </article>`;
        }).join('');
        $('snVrSummaryTitle').textContent = activeCourse.title;
        const attached = activeCourse.rows.filter((row) => normalize(row.url)).length;
        const locked = activeCourse.rows.filter((row) => row.locked && !normalize(row.url)).length;
        const noLink = activeCourse.rows.length - attached - locked;
        $('snVrSummaryCount').textContent = `${activeCourse.rows.length} buổi · ${attached} đã gắn · ${noLink} chưa có link · ${locked} chưa diễn ra`;
        const changed = dirtyRows();
        $('snVrSaveBar').hidden = changed.length === 0;
        $('snVrDirtyCount').textContent = `${changed.length} link chưa lưu`;
        $('snVrSave').disabled = saving || root.dataset.archived === '1';
        $('snVrSave').textContent = saving ? 'Đang lưu...' : 'Lưu tất cả';
    };

    const chooseCourse = (id) => {
        activeCourse = courses.find((course) => course.id === Number(id)) || null;
        $('snVrEmpty').hidden = !!activeCourse;
        $('snVrTable').hidden = !activeCourse;
        button.setAttribute('aria-expanded', 'false');
        menu.hidden = true;
        if (!activeCourse) {
            $('snVrCourseLabel').textContent = 'Chọn lớp để dán video';
            return;
        }
        $('snVrCourseLabel').textContent = activeCourse.title;
        activeCourse.rows.forEach((row) => { row.error = ''; });
        renderRows();
    };

    menu.innerHTML = courses.map((course) => `<button type="button" class="sn-vr-course-option" role="option" aria-selected="false" data-course-id="${course.id}">${escapeHtml(course.title)}</button>`).join('');
    button.addEventListener('click', () => {
        menu.hidden = !menu.hidden;
        button.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
    });
    menu.addEventListener('click', (event) => {
        const option = event.target.closest('[data-course-id]');
        if (option) chooseCourse(option.dataset.courseId);
    });
    document.addEventListener('click', (event) => {
        if (!event.target.closest('#snVrCoursePicker')) {
            menu.hidden = true;
            button.setAttribute('aria-expanded', 'false');
        }
    });
    $('snVrSearch').addEventListener('input', renderRows);
    $('snVrRows').addEventListener('input', (event) => {
        const input = event.target.closest('[data-record-url]');
        if (!input || !activeCourse) return;
        const cursor = input.selectionStart;
        const row = activeCourse.rows.find((item) => item.session_id === Number(input.dataset.recordUrl));
        if (!row) return;
        row.url = input.value;
        row.error = '';
        renderRows();
        const updated = $('snVrRows').querySelector(`[data-record-url="${row.session_id}"]`);
        if (updated) { updated.focus(); updated.setSelectionRange(cursor, cursor); }
    });
    $('snVrRows').addEventListener('click', (event) => {
        const edit = event.target.closest('[data-record-edit]');
        if (edit && activeCourse) {
            const row = activeCourse.rows.find((item) => item.session_id === Number(edit.dataset.recordEdit));
            if (row) {
                row.editing = true;
                row.error = '';
                renderRows();
                $('snVrRows').querySelector(`[data-record-url="${row.session_id}"]`)?.focus();
            }
            return;
        }
        const clear = event.target.closest('[data-record-clear]');
        if (!clear || !activeCourse) return;
        const row = activeCourse.rows.find((item) => item.session_id === Number(clear.dataset.recordClear));
        if (row) { row.url = ''; row.error = ''; row.editing = false; renderRows(); }
    });
    $('snVrRows').addEventListener('keydown', (event) => {
        const input = event.target.closest('[data-record-url]');
        if (!input || event.key !== 'Enter' || !activeCourse) return;
        event.preventDefault();
        const row = activeCourse.rows.find((item) => item.session_id === Number(input.dataset.recordUrl));
        if (row) { row.editing = false; renderRows(); }
    });
    $('snVrCancel').addEventListener('click', () => {
        if (!activeCourse) return;
        const original = snapshots.get(activeCourse.id);
        activeCourse.rows.forEach((row) => { row.url = original.get(row.session_id) || ''; row.error = ''; row.editing = false; });
        renderRows();
    });
    $('snVrSave').addEventListener('click', async () => {
        if (!activeCourse || saving) return;
        const changed = dirtyRows();
        if (changed.length === 0) return;
        let invalid = false;
        changed.forEach((row) => {
            row.error = normalize(row.url) && !isValidSecureUrl(row.url) ? 'Link phải bắt đầu bằng https://' : '';
            row.editing = false;
            invalid ||= row.error !== '';
        });
        if (invalid) {
            renderRows();
            showToast('Có link chưa đúng định dạng. Kiểm tra các buổi được đánh dấu đỏ.', true);
            return;
        }
        saving = true;
        renderRows();
        try {
            const response = await fetch(root.dataset.saveUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                body: JSON.stringify({ course_id: activeCourse.id, videos: changed.map((row) => ({ session_id: row.session_id, url: normalize(row.url) })) }),
            });
            const result = await response.json();
            if (!response.ok || !result.ok) throw new Error(result.message || 'Không lưu được link video.');
            changed.forEach((row) => { row.url = normalize(row.url); row.error = ''; row.editing = false; });
            snapshots.set(activeCourse.id, new Map(activeCourse.rows.map((row) => [row.session_id, normalize(row.url)])));
            saving = false;
            renderRows();
            showToast(result.message || 'Đã lưu các link video record.');
        } catch (error) {
            saving = false;
            renderRows();
            showToast(error.message || 'Không lưu được link video.', true);
        }
    });

    if (selected > 0) chooseCourse(selected);
})();
