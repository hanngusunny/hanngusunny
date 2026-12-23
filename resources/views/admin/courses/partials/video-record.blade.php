@php
    $rows = is_array($recordRows ?? null) ? $recordRows : [];
    $courseCode = $course->publicCode();
    $hasAnyEnded = collect($rows)->contains(static fn (array $r): bool => empty($r['locked']));
@endphp

<div
    class="sn-vr-page"
    id="acVideoRecordRoot"
    data-course-code="{{ $courseCode }}"
    data-save-url="{{ route('admin.courses.records.save', $course->id) }}"
    data-rows="{{ json_encode($rows, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}"
>
    <div class="sn-vr-toast" id="acVrToast" role="status" aria-live="polite" hidden></div>

    @if (! $hasAnyEnded)
        <section class="sn-vr-empty">
            <span class="sn-vr-empty-icon">
                <svg width="48" height="48" viewBox="0 0 48 48" fill="none" aria-hidden="true">
                    <rect x="7" y="10" width="34" height="28" rx="7" stroke="#0D99FF" stroke-width="2"/>
                    <path d="m21 18 10 6-10 6V18Z" fill="#0D99FF"/>
                </svg>
            </span>
            <h2>Lớp chưa có buổi nào diễn ra</h2>
            <p>Khi buổi học kết thúc, bạn có thể dán link video record cho từng buổi tại đây.<br>Học viên sẽ xem lại được ở tab Sau buổi học và Thư viện video.</p>
        </section>
    @else
        <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:16px;">
            <label class="sn-vr-search" style="flex:1 1 320px;max-width:460px;height:48px;">
                <img src="{{ asset('assets/images/admin-member-search.svg') }}" width="20" height="20" alt="">
                <input id="acVrSearch" type="search" placeholder="Tìm buổi học" aria-label="Tìm buổi học">
            </label>
            <span id="acVrSummaryCount" style="font-size:13px;font-weight:600;color:#8092A8;"></span>
        </div>

        <section class="sn-vr-table">
            <div class="sn-vr-table-head" aria-hidden="true">
                <span>Buổi học</span>
                <span>Ngày học</span>
                <span>Giờ học</span>
                <span>Link video record</span>
                <span>Trạng thái</span>
            </div>
            <div class="sn-vr-rows" id="acVrRows"></div>
            <footer class="sn-vr-save-bar" id="acVrSaveBar" hidden>
                <span id="acVrDirtyCount"></span>
                <div>
                    <button type="button" class="sn-vr-button sn-vr-button--light" id="acVrCancel">Hủy</button>
                    <button type="button" class="sn-vr-button sn-vr-button--orange" id="acVrSave">Lưu tất cả</button>
                </div>
            </footer>
            <p class="sn-vr-note">Chỉ buổi đã diễn ra mới dán được · link phải bắt đầu bằng https:// · sau khi lưu, học viên của lớp xem video trong Sau buổi học và Thư viện video.</p>
        </section>
    @endif
</div>

{{-- Modal xác nhận xóa link video record (#2586:16480) --}}
<div class="ac-overlay" id="acVrDeleteModal" hidden>
    <div class="ac-backdrop" data-ac-vr-del-close></div>
    <div class="ac-modal" role="dialog" aria-modal="true" aria-labelledby="acVrDelTitle">
        <h3 class="ac-modal-title" id="acVrDelTitle">Xóa link video?</h3>
        <p class="ac-modal-desc" id="acVrDelDesc"></p>
        <div class="ac-modal-actions">
            <button type="button" class="ac-btn ac-btn-outline" data-ac-vr-del-close>Hủy</button>
            <button type="button" class="ac-btn ac-btn-danger" id="acVrDelConfirm">Xóa link</button>
        </div>
    </div>
</div>

<script>
(() => {
    const root = document.getElementById('acVideoRecordRoot');
    if (!root) return;
    const rowsEl = document.getElementById('acVrRows');
    if (!rowsEl) return;

    const rows = JSON.parse(root.dataset.rows || '[]');
    const courseCode = root.dataset.courseCode || '';
    const saveUrl = root.dataset.saveUrl || '';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const $ = (id) => document.getElementById(id);

    const escapeHtml = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const normalize = (v) => String(v ?? '').trim();
    const isValidSecureUrl = (v) => /^https:\/\//i.test(v) && (() => { try { return new URL(v).protocol === 'https:'; } catch { return false; } })();

    let snapshot = new Map(rows.map((r) => [r.session_id, normalize(r.url)]));
    let saving = false;
    let toastTimer = 0;
    let pendingDeleteSessionId = null;

    const dirtyRows = () => rows.filter((r) => normalize(r.url) !== (snapshot.get(r.session_id) || ''));

    const showToast = (msg, isError = false) => {
        const toast = $('acVrToast');
        if (!toast) return;
        toast.textContent = msg;
        toast.classList.toggle('is-error', isError);
        toast.hidden = false;
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(() => { toast.hidden = true; }, 3600);
    };

    const rowState = (row) => {
        if (row.error) return ['Sai link', 'sn-vr-status sn-vr-status--error'];
        const savedUrl = snapshot.get(row.session_id) || '';
        if (normalize(row.url) !== savedUrl) return ['Chưa lưu', 'sn-vr-status sn-vr-status--unsaved'];
        if (normalize(row.url)) return ['Đã gắn', 'sn-vr-status sn-vr-status--saved'];
        if (row.locked) return ['Chưa diễn ra', 'sn-vr-status'];
        return ['Chưa có link', 'sn-vr-status sn-vr-status--waiting'];
    };

    const renderRows = () => {
        const q = normalize($('acVrSearch')?.value || '').toLocaleLowerCase('vi');
        const visibleRows = rows.filter((r) => (`Buổi ${r.number} ${r.title} ${r.date} ${r.time}`).toLocaleLowerCase('vi').includes(q));
        rowsEl.innerHTML = visibleRows.map((row) => {
            const [label, statusClass] = rowState(row);
            const field = row.locked
                ? `<div class="sn-vr-link-display is-locked"><img src="/assets/images/admin-record-lock.svg" width="24" height="24" alt=""><span>Mở khi buổi học kết thúc</span></div>`
                : row.error
                    ? `<button class="sn-vr-link-display is-error" type="button" data-vr-edit="${row.session_id}"><img src="/assets/images/admin-record-link-error.svg" width="24" height="24" alt=""><span>${escapeHtml(row.url)}</span></button>`
                    : row.editing
                        ? `<div class="sn-vr-link-edit"><img src="/assets/images/admin-record-link.svg" width="24" height="24" alt=""><input class="sn-vr-link" type="url" inputmode="url" data-vr-url="${row.session_id}" value="${escapeHtml(row.url)}" placeholder="Dán link video record…" aria-label="Link video record buổi ${row.number}"></div>`
                        : `<button class="sn-vr-link-display" type="button" data-vr-edit="${row.session_id}"><img src="/assets/images/admin-record-link.svg" width="24" height="24" alt=""><span class="${normalize(row.url) ? '' : 'is-placeholder'}">${escapeHtml(row.url || 'Dán link video record…')}</span></button>`;
            const hasSavedUrl = Boolean(snapshot.get(row.session_id));
            const canDelete = Boolean(normalize(row.url)) && !row.locked && !row.error;
            return `<article class="sn-vr-row" data-session-id="${row.session_id}">
                <div class="sn-vr-session"><strong>Buổi ${row.number}</strong><span>${escapeHtml(row.title)}</span></div>
                <span class="sn-vr-date">${escapeHtml(row.date)}</span>
                <span class="sn-vr-time">${escapeHtml(row.time)}</span>
                <div class="sn-vr-link-wrap">
                    ${field}
                    ${row.error ? `<p class="sn-vr-link-hint">${escapeHtml(row.error)}</p>` : ''}
                </div>
                <div class="sn-vr-status-cell">
                    <span class="${statusClass}">${label}</span>
                    ${canDelete ? `<button class="sn-vr-delete" type="button" data-vr-delete="${row.session_id}" data-vr-saved="${hasSavedUrl ? '1' : '0'}" aria-label="Xóa link buổi ${row.number}" title="Xóa link"><img src="/assets/images/admin-record-trash.svg" width="18" height="18" alt=""></button>` : ''}
                </div>
            </article>`;
        }).join('');

        const attached = rows.filter((r) => normalize(r.url)).length;
        const locked = rows.filter((r) => r.locked && !normalize(r.url)).length;
        const noLink = rows.length - attached - locked;
        if ($('acVrSummaryCount')) {
            $('acVrSummaryCount').textContent = `${rows.length} buổi · ${attached} đã gắn · ${noLink} chưa có link · ${locked} chưa diễn ra`;
        }
        const changed = dirtyRows();
        if ($('acVrSaveBar')) $('acVrSaveBar').hidden = changed.length === 0;
        if ($('acVrDirtyCount')) $('acVrDirtyCount').textContent = `${changed.length} link chưa lưu`;
        if ($('acVrSave')) {
            $('acVrSave').disabled = saving;
            $('acVrSave').textContent = saving ? 'Đang lưu...' : 'Lưu tất cả';
        }
    };

    const persistBatch = async (items, successFallback) => {
        saving = true;
        renderRows();
        try {
            const response = await fetch(saveUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ videos: items }),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || !result.ok) throw new Error(result.message || 'Không lưu được link video.');
            items.forEach((it) => {
                const row = rows.find((r) => r.session_id === it.session_id);
                if (row) {
                    row.url = normalize(it.url);
                    row.error = '';
                    row.editing = false;
                }
            });
            snapshot = new Map(rows.map((r) => [r.session_id, normalize(r.url)]));
            saving = false;
            renderRows();
            showToast(result.message || successFallback);
        } catch (err) {
            saving = false;
            renderRows();
            showToast(err.message || 'Không lưu được link video.', true);
        }
    };

    $('acVrSearch')?.addEventListener('input', renderRows);

    rowsEl.addEventListener('input', (e) => {
        const input = e.target.closest('[data-vr-url]');
        if (!input) return;
        const cursor = input.selectionStart;
        const row = rows.find((r) => r.session_id === Number(input.dataset.vrUrl));
        if (!row) return;
        row.url = input.value;
        row.error = '';
        renderRows();
        const updated = rowsEl.querySelector(`[data-vr-url="${row.session_id}"]`);
        if (updated) { updated.focus(); updated.setSelectionRange(cursor, cursor); }
    });

    rowsEl.addEventListener('keydown', (e) => {
        const input = e.target.closest('[data-vr-url]');
        if (!input || e.key !== 'Enter') return;
        e.preventDefault();
        const row = rows.find((r) => r.session_id === Number(input.dataset.vrUrl));
        if (row) { row.editing = false; renderRows(); }
    });

    rowsEl.addEventListener('click', (e) => {
        const editBtn = e.target.closest('[data-vr-edit]');
        if (editBtn) {
            const row = rows.find((r) => r.session_id === Number(editBtn.dataset.vrEdit));
            if (row) {
                row.editing = true;
                row.error = '';
                renderRows();
                rowsEl.querySelector(`[data-vr-url="${row.session_id}"]`)?.focus();
            }
            return;
        }
        const delBtn = e.target.closest('[data-vr-delete]');
        if (delBtn) {
            const sid = Number(delBtn.dataset.vrDelete);
            const row = rows.find((r) => r.session_id === sid);
            if (!row) return;
            if (delBtn.dataset.vrSaved === '1') {
                pendingDeleteSessionId = sid;
                if ($('acVrDelDesc')) {
                    $('acVrDelDesc').textContent = `Học viên lớp ${courseCode} sẽ không xem được video buổi ${row.number} nữa. Bạn có thể dán link mới bất cứ lúc nào.`;
                }
                if ($('acVrDeleteModal')) $('acVrDeleteModal').hidden = false;
            } else {
                row.url = '';
                row.error = '';
                row.editing = false;
                renderRows();
            }
        }
    });

    document.querySelectorAll('[data-ac-vr-del-close]').forEach((el) => {
        el.addEventListener('click', () => {
            pendingDeleteSessionId = null;
            if ($('acVrDeleteModal')) $('acVrDeleteModal').hidden = true;
        });
    });

    $('acVrDelConfirm')?.addEventListener('click', async () => {
        const sid = pendingDeleteSessionId;
        pendingDeleteSessionId = null;
        if ($('acVrDeleteModal')) $('acVrDeleteModal').hidden = true;
        if (!sid) return;
        await persistBatch([{ session_id: sid, url: '' }], 'Đã xóa link video record.');
    });

    $('acVrCancel')?.addEventListener('click', () => {
        rows.forEach((r) => {
            r.url = snapshot.get(r.session_id) || '';
            r.error = '';
            r.editing = false;
        });
        renderRows();
    });

    $('acVrSave')?.addEventListener('click', async () => {
        if (saving) return;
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
        await persistBatch(changed.map((r) => ({ session_id: r.session_id, url: normalize(r.url) })), 'Đã lưu các link video record.');
    });

    renderRows();
})();
</script>
