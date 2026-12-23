@extends('layouts.app', ['active' => 'programs'])

@php
    $isArchived = (bool) ($program->isArchived() ?? false);
    $anyClassTaken = (bool) ($anyClassTaken ?? false);
    $lockQuestions = $isArchived || $anyClassTaken;
    $returnUrl = route('admin.programs.exams.page', $program->id);
    $examClassOptions = is_array($examClassOptions ?? null) ? $examClassOptions : [];
    $selectedClassOptions = array_values(array_filter($examClassOptions, static fn (array $o): bool => ! empty($o['is_selected'])));
    $selectedCodes = array_values(array_filter(array_map(static fn (array $o): string => (string) ($o['code'] ?? ''), $selectedClassOptions)));

    $subtitleParts = [];
    if ($selectedCodes !== []) {
        $subtitleParts[] = implode(', ', $selectedCodes);
    }
    $subtitleParts[] = $assessment->durationLabel();
    if ($anyClassTaken) {
        $subtitleParts[] = 'Đã thi ở ít nhất 1 lớp (khóa câu hỏi)';
    }
    $subtitleText = implode(' · ', $subtitleParts);
@endphp

@section('title', $assessment->title)

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-programs-figma.css') }}?v=8">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-exercise-studio.css') }}?v=11">
@endpush

@section('content')
<main
    class="sn-ex-flow-page sn-exam-flow-page"
    id="snExFullPageFlow"
    data-scope="assessment"
    data-target-id="{{ $assessment->id }}"
    data-group="post_practice"
    data-group-label="Bài thi"
    data-allow-all="1"
    data-target-title="{{ $assessment->title }}"
    data-archived="{{ $lockQuestions ? '1' : '0' }}"
    data-back-url="{{ $returnUrl }}"
    data-add-section-url="{{ route('admin.programs.exams.sections.add', [$program->id, $assessment->id]) }}"
    data-update-section-url="{{ route('admin.programs.exams.sections.update', [$program->id, $assessment->id]) }}"
>
    <div class="sn-ex-flow-card">
        <header class="sn-ex-flow-heading sn-ex-flow-heading--between">
            <div class="sn-ex-flow-heading-left">
                <a href="{{ $returnUrl }}" class="sn-ex-flow-back" aria-label="Quay lại danh sách bài thi" title="Quay lại danh sách bài thi">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                </a>
                <div class="sn-ex-flow-heading-text">
                    <h1 id="snExFlowTitle">{{ $assessment->title }}</h1>
                    <p id="snExFlowSubtitle">{{ $subtitleText }}</p>
                </div>
            </div>
            @unless ($isArchived)
                <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" id="snExamInfoOpen">Sửa thông tin</button>
            @endunless
        </header>

        @if ($anyClassTaken)
            <div style="margin:0 0 14px;padding:12px 16px;border-radius:12px;background:#FFF7ED;border:1px solid #FDBA74;color:#9A3412;font-size:13.5px;font-weight:600;">
                Bài thi đã tổ chức ở ít nhất 1 lớp — câu hỏi và thời gian làm bài bị khóa. Bạn vẫn có thể bấm <strong>Sửa thông tin</strong> để sửa giờ cho lớp chưa thi hoặc thêm lớp mới.
            </div>
        @endif

        <div class="sn-ex-flow-composer">
            <nav class="sn-ex-flow-tabs" id="snExFlowTabs" aria-label="Chế độ bài thi" hidden>
                <button type="button" class="sn-ex-flow-tab is-active" data-ex-flow-tab="edit">Soạn câu hỏi</button>
                <button type="button" class="sn-ex-flow-tab" data-ex-flow-tab="preview">Xem trước</button>
            </nav>

            <div id="snExFlowBody" class="sn-exam-flow-body"></div>

            @unless ($lockQuestions)
                <button type="button" class="sn-ex-flow-add sn-exam-add-part-btn" id="snExamAddPart">+ Thêm phần</button>
            @endunless

            <p class="sn-exam-flow-hint">Mỗi phần cần ít nhất 1 câu hỏi · kéo thả câu để đổi thứ tự · bấm Sửa thông tin để đổi tên, thời gian hoặc lịch thi.</p>

            <footer class="sn-ex-flow-footer" id="snExFlowFooter">
                <div id="snExFlowStatus" class="sn-ex-flow-total"></div>
                <div id="snExFlowActions" class="sn-ex-foot-actions"></div>
            </footer>
        </div>
    </div>

    <div id="snExChangeTypeModal" class="sn-ex-modal-overlay" hidden aria-hidden="true">
        <div class="sn-ex-modal-backdrop" data-ex-type-change-cancel></div>
        <div class="sn-ex-modal sn-ex-change-type-modal" role="dialog" aria-modal="true" aria-labelledby="snExChangeTypeTitle">
            <h2 id="snExChangeTypeTitle" class="sn-ex-modal-title"></h2>
            <p id="snExChangeTypeMessage" class="sn-ex-modal-desc"></p>
            <div class="sn-ex-modal-actions">
                <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" data-ex-type-change-cancel>Hủy</button>
                <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-primary" data-ex-type-change-confirm>Đổi dạng</button>
            </div>
        </div>
    </div>

    <div id="snExLeaveModal" class="sn-ex-modal-overlay" hidden aria-hidden="true">
        <div class="sn-ex-modal-backdrop" data-ex-leave-dismiss></div>
        <div class="sn-ex-modal sn-ex-leave-modal" role="dialog" aria-modal="true" aria-labelledby="snExLeaveTitle">
            <div class="sn-ex-leave-body">
                <h2 id="snExLeaveTitle" class="sn-ex-leave-title">Câu hỏi chưa được lưu?</h2>
                <p class="sn-ex-leave-desc">Bạn chưa lưu các thay đổi của câu hỏi này.</p>
            </div>
            <div class="sn-ex-modal-actions">
                <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" data-ex-leave-discard>Hủy</button>
                <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-primary" data-ex-leave-save>Lưu câu hỏi</button>
            </div>
        </div>
    </div>
</main>

<div class="sn-exam-info-overlay" id="snExamInfoDrawer" hidden>
    <form class="sn-exam-info-drawer" id="snExamInfoForm" action="{{ route('admin.programs.assessments.details.update', [$program->id, $assessment->id]) }}" novalidate>
        <header>
            <div>
                <span class="sn-exam-info-icon"><i class="fa-regular fa-pen-to-square"></i></span>
                <h2>Sửa bài thi · {{ $assessment->title }}</h2>
            </div>
            <button type="button" id="snExamInfoClose" aria-label="Đóng"><i class="fa-solid fa-xmark"></i></button>
        </header>
        <div class="sn-exam-info-fields">
            <label>Tên bài thi *<input name="title" required minlength="3" maxlength="255" value="{{ $assessment->title }}"></label>
            <label>Thời gian làm bài (phút) *{{ $anyClassTaken ? ' (đã khóa)' : '' }}<input name="duration_minutes" type="number" min="1" max="600" required value="{{ $assessment->duration_minutes }}" @if ($anyClassTaken) readonly style="background:#F4F5F7;color:#8092A8;" @endif></label>

            <div>
                <strong style="display:block;margin-bottom:6px;font-size:13.5px;color:#313B47;">Gắn với lớp *</strong>
                <div style="position:relative;" id="snEditClassPicker">
                    <input type="text" id="snEditClassSearch" placeholder="{{ $anyClassTaken ? 'Tìm và chọn thêm lớp' : 'Tìm và chọn lớp (chọn được nhiều lớp)' }}" autocomplete="off" style="width:100%;height:44px;padding:0 14px;border:1.5px solid #E4E8ED;border-radius:10px;background:#FAFAFA;">
                    <div id="snEditClassPanel" hidden style="position:absolute;z-index:30;left:0;right:0;top:calc(100% + 4px);max-height:200px;overflow-y:auto;background:#fff;border:1px solid #E4E8ED;border-radius:10px;padding:6px;box-shadow:0 8px 24px rgba(15,23,42,.12);"></div>
                </div>
                <div id="snEditClassChips" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px;"></div>
            </div>

            <strong style="margin-top:4px;">Lịch thi từng lớp</strong>
            <div id="snEditSchedList" style="display:flex;flex-direction:column;gap:10px;"></div>

            <p class="sn-exam-info-hint">Lớp đã thi bị khóa giờ; lớp chưa thi sửa giờ và thêm lớp mới bình thường · đồng bộ về Khóa học › Thi.</p>
            <p class="sn-exam-info-error" id="snExamInfoError" hidden></p>
        </div>
        <footer>
            <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" id="snExamInfoCancel">Hủy</button>
            <button type="submit" class="sn-ex-flow-btn sn-ex-flow-btn-primary" id="snExamInfoSubmit">Lưu thay đổi</button>
        </footer>
    </form>
</div>

{{-- Modal xác nhận lưu thay đổi lịch bài thi (#2584:8244) --}}
<div id="snExamConfirmSaveModal" class="sn-ex-modal-overlay" hidden aria-hidden="true">
    <div class="sn-ex-modal-backdrop" data-exam-confirm-cancel></div>
    <div class="sn-ex-modal" role="dialog" aria-modal="true" aria-labelledby="snExamConfirmTitle">
        <h2 id="snExamConfirmTitle" class="sn-ex-modal-title">Xác nhận lưu bài thi?</h2>
        <p id="snExamConfirmDesc" class="sn-ex-modal-desc"></p>
        <div class="sn-ex-modal-actions">
            <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" data-exam-confirm-cancel>Hủy</button>
            <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-primary" id="snExamConfirmOk">Xác nhận lưu</button>
        </div>
    </div>
</div>

<div class="sn-exam-dialog" id="snExamPartDialog" hidden>
    <div class="sn-exam-dialog-panel" role="dialog" aria-modal="true" aria-labelledby="snExamDialogTitle">
        <h2 id="snExamDialogTitle">Thêm phần thi</h2>
        <p id="snExamDialogMessage">Nhập tên phần nếu muốn (không bắt buộc).</p>
        <label id="snExamPartFieldLabel">
            <span id="snExamPartFieldText">Tên phần (không bắt buộc)</span>
            <div class="sn-exam-part-input-wrap">
                <span class="sn-exam-part-prefix" id="snExamPartPrefix">Phần 1</span>
                <input id="snExamPartTitle" type="text" maxlength="120" placeholder="VD: Nghe, Đọc, Viết... (để trống nếu không cần)">
            </div>
        </label>
        <p class="sn-exam-dialog-error" id="snExamDialogError" hidden></p>
        <div class="sn-exam-dialog-actions">
            <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" id="snExamDialogCancel">Hủy</button>
            <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-primary" id="snExamDialogConfirm">Thêm phần</button>
        </div>
    </div>
</div>

@include('admin.exercises.partials.studio-drawer')
@endsection

@push('scripts')
<script>
    window.SN_EXERCISE_INITIAL_QUESTIONS = @json($studioQuestions ?? []);
    window.SN_EXAM_SECTIONS = @json($sections ?? []);
    window.SN_EXERCISE_INITIAL_META = {
        scope: 'assessment',
        targetId: {{ (int) $assessment->id }},
        group: 'post_practice',
        groupLabel: 'Bài thi',
        targetTitle: @json($assessment->title),
        archived: @json($lockQuestions),
        allowAll: true,
        showPoints: true,
    };
</script>
<script src="{{ asset('assets/js/admin-exercise-studio.js') }}?v=16"></script>
<script>
(function () {
    const infoDrawer = document.getElementById('snExamInfoDrawer');
    const infoForm = document.getElementById('snExamInfoForm');
    const infoError = document.getElementById('snExamInfoError');
    const confirmModal = document.getElementById('snExamConfirmSaveModal');
    const confirmDesc = document.getElementById('snExamConfirmDesc');
    const confirmOk = document.getElementById('snExamConfirmOk');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const classOptions = @json($examClassOptions);
    const searchInput = document.getElementById('snEditClassSearch');
    const panel = document.getElementById('snEditClassPanel');
    const chipsEl = document.getElementById('snEditClassChips');
    const schedList = document.getElementById('snEditSchedList');

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const norm = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').trim();

    const stateMap = new Map(classOptions.map((c) => [String(c.course_id), { ...c }]));

    const renderPanel = () => {
        if (!panel) return;
        const q = norm(searchInput?.value);
        panel.innerHTML = classOptions
            .filter((c) => !q || norm(c.label + ' ' + c.code).includes(q))
            .map((c) => {
                const st = stateMap.get(String(c.course_id));
                return `<label style="display:flex;align-items:center;gap:8px;padding:7px 9px;border-radius:8px;cursor:${st.is_taken ? 'not-allowed' : 'pointer'};font-size:13.5px;${st.is_taken ? 'opacity:.65;' : ''}">
                    <input type="checkbox" value="${esc(c.course_id)}" ${st.is_selected ? 'checked' : ''} ${st.is_taken ? 'disabled' : ''}>
                    <span>${esc(c.label)}${st.is_taken ? ' · (Đã thi)' : ''}</span>
                </label>`;
            }).join('') || '<p style="margin:0;padding:8px;font-size:13px;color:#8092A8;text-align:center;">Không tìm thấy lớp phù hợp.</p>';
    };

    const renderSelected = () => {
        const selected = Array.from(stateMap.values()).filter((c) => c.is_selected);
        if (chipsEl) {
            chipsEl.innerHTML = selected.map((c) => `<span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;background:${c.is_taken ? '#F1F5F9' : '#EFF5FD'};border:1px solid ${c.is_taken ? '#CBD5E1' : '#B5D6FA'};color:${c.is_taken ? '#475569' : '#0D63B8'};font-size:12.5px;font-weight:700;">
                <span>${esc(c.code)}</span>
                ${c.is_taken ? '' : `<button type="button" data-rm-cid="${esc(c.course_id)}" style="border:0;background:transparent;color:#0D63B8;cursor:pointer;font-size:14px;padding:0;">×</button>`}
            </span>`).join('');
        }
        if (schedList) {
            schedList.innerHTML = selected.map((c) => `
                <div data-edit-cid="${esc(c.course_id)}" style="border:1px solid #E4E8ED;border-radius:12px;padding:12px;background:${c.is_taken ? '#F8FAFC' : '#fff'};display:flex;flex-direction:column;gap:8px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                        <strong style="font-size:13.5px;color:#171C22;">${esc(c.label)}</strong>
                        ${c.is_taken ? '<span style="padding:2px 8px;border-radius:999px;background:#E2E8F0;color:#475569;font-size:11.5px;font-weight:700;">Đã thi</span>' : ''}
                    </div>
                    <div class="sn-exam-info-grid">
                        <label>Ngày mở *<input type="date" data-ef="open_date" value="${esc(c.open_date)}" ${c.is_taken ? 'disabled' : 'required'}></label>
                        <label>Giờ mở *<input type="time" data-ef="open_time" value="${esc(c.open_time)}" ${c.is_taken ? 'disabled' : 'required'}></label>
                        <label>Ngày đóng *<input type="date" data-ef="close_date" value="${esc(c.close_date)}" ${c.is_taken ? 'disabled' : 'required'}></label>
                        <label>Giờ đóng *<input type="time" data-ef="close_time" value="${esc(c.close_time)}" ${c.is_taken ? 'disabled' : 'required'}></label>
                    </div>
                </div>
            `).join('');
        }
    };

    searchInput?.addEventListener('focus', () => { if (panel) panel.hidden = false; renderPanel(); });
    searchInput?.addEventListener('click', (e) => { e.stopPropagation(); if (panel) panel.hidden = false; renderPanel(); });
    searchInput?.addEventListener('input', () => { if (panel) panel.hidden = false; renderPanel(); });
    document.addEventListener('click', (e) => { if (panel && !panel.hidden && !e.target.closest('#snEditClassPicker')) panel.hidden = true; });

    panel?.addEventListener('change', (e) => {
        const cb = e.target.closest('input[type="checkbox"]');
        if (!cb || cb.disabled) return;
        const st = stateMap.get(String(cb.value));
        if (st) { st.is_selected = cb.checked; renderSelected(); }
    });
    chipsEl?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-rm-cid]');
        if (!btn) return;
        const st = stateMap.get(String(btn.dataset.rmCid));
        if (st && !st.is_taken) { st.is_selected = false; renderSelected(); renderPanel(); }
    });
    schedList?.addEventListener('input', (e) => {
        const inp = e.target.closest('[data-ef]');
        const card = inp?.closest('[data-edit-cid]');
        if (!inp || !card) return;
        const st = stateMap.get(String(card.dataset.editCid));
        if (st && !st.is_taken) st[inp.dataset.ef] = inp.value;
    });

    document.getElementById('snExamInfoOpen')?.addEventListener('click', () => {
        renderPanel();
        renderSelected();
        if (infoDrawer) infoDrawer.hidden = false;
    });
    const closeInfo = () => { if (infoDrawer) infoDrawer.hidden = true; };
    document.getElementById('snExamInfoClose')?.addEventListener('click', closeInfo);
    document.getElementById('snExamInfoCancel')?.addEventListener('click', closeInfo);
    infoDrawer?.addEventListener('click', (event) => { if (event.target === infoDrawer) closeInfo(); });

    let pendingPayload = null;

    infoForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        if (infoError) infoError.hidden = true;
        const selected = Array.from(stateMap.values()).filter((c) => c.is_selected);
        if (selected.length === 0) {
            if (infoError) { infoError.textContent = 'Vui lòng chọn ít nhất 1 lớp học.'; infoError.hidden = false; }
            return;
        }
        for (const c of selected) {
            if (c.is_taken) continue;
            if (!c.open_date || !c.open_time || !c.close_date || !c.close_time) {
                if (infoError) { infoError.textContent = `Thiếu ngày giờ mở/đóng cho lớp ${c.code}.`; infoError.hidden = false; }
                return;
            }
            if (`${c.close_date} ${c.close_time}` <= `${c.open_date} ${c.open_time}`) {
                if (infoError) { infoError.textContent = `Giờ đóng phải sau giờ mở (${c.code}).`; infoError.hidden = false; }
                return;
            }
        }
        pendingPayload = {
            title: (infoForm.elements.title?.value || '').trim(),
            duration_minutes: Number(infoForm.elements.duration_minutes?.value || 0),
            schedules: selected.map((c) => ({
                course_id: Number(c.course_id),
                open_date: c.open_date || '2026-01-01',
                open_time: c.open_time || '00:00',
                close_date: c.close_date || '2026-01-01',
                close_time: c.close_time || '23:59',
            })),
        };
        if (confirmDesc) {
            confirmDesc.textContent = `Áp dụng cho ${selected.length} lớp (${selected.map((c) => c.code).join(', ')}). Học viên các lớp sẽ nhận thông báo lịch thi; lịch ở Khóa học → lớp → Thi cũng cập nhật theo.`;
        }
        if (confirmModal) confirmModal.hidden = false;
    });

    document.querySelectorAll('[data-exam-confirm-cancel]').forEach((el) => {
        el.addEventListener('click', () => {
            pendingPayload = null;
            if (confirmModal) confirmModal.hidden = true;
        });
    });

    confirmOk?.addEventListener('click', async () => {
        if (!pendingPayload) return;
        confirmOk.disabled = true;
        try {
            const response = await fetch(infoForm.action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(pendingPayload),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || !result.ok) {
                throw new Error(result.message || 'Không thể cập nhật thông tin bài thi.');
            }
            window.location.reload();
        } catch (error) {
            if (confirmModal) confirmModal.hidden = true;
            confirmOk.disabled = false;
            if (infoError) {
                infoError.textContent = error.message;
                infoError.hidden = false;
            }
        }
    });
})();
</script>
@endpush
