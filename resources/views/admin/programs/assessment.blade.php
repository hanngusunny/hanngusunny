@extends('layouts.app', ['active' => 'programs'])

@php
    $isArchived = (bool) ($program->isArchived() ?? false);
    $returnUrl = route('admin.programs.show', ['id' => $program->id, 'tab' => 'exams']);
    $courseCode = optional(optional($courseAssessment)->course)->publicCode() ?? '';
    $courseId = $courseAssessment->course_id ?? '';
    $slotRows = $courseAssessment ? $courseAssessment->completeSlots() : collect();
    $openSlot = $slotRows->first();
    $closeSlot = $slotRows->last();
    $editOpenDate = $openSlot?->dateForInput() ?? '';
    $editOpenTime = $openSlot?->timeForInput() ?? '';
    $editCloseDate = $closeSlot?->dateForInput() ?? '';
    $editCloseTime = $closeSlot?->timeForInput($closeSlot->end_time) ?? '';

    $subtitleParts = [];
    if ($courseCode !== '') {
        $subtitleParts[] = $courseCode;
    }
    $subtitleParts[] = $assessment->durationLabel();
    if ($openSlot) {
        $openLabel = 'mở ' . $openSlot->timeForInput() . ' ' . date('d/m', strtotime($openSlot->dateForInput()));
        $closeLabel = 'đóng ' . ($closeSlot?->timeForInput($closeSlot->end_time) ?? $openSlot->timeForInput($openSlot->end_time)) . ' ' . date('d/m/Y', strtotime($closeSlot?->dateForInput() ?? $openSlot->dateForInput()));
        $subtitleParts[] = $openLabel . ' → ' . $closeLabel;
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
    data-archived="{{ $isArchived ? '1' : '0' }}"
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
            @if (optional($courseAssessment)->course)
                <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" id="snExamInfoOpen">Sửa thông tin</button>
            @else
                <a class="sn-ex-flow-btn sn-ex-flow-btn-cancel" href="{{ $returnUrl }}">Sửa thông tin</a>
            @endif
        </header>

        <div class="sn-ex-flow-composer">
            <nav class="sn-ex-flow-tabs" id="snExFlowTabs" aria-label="Chế độ bài thi" hidden>
                <button type="button" class="sn-ex-flow-tab is-active" data-ex-flow-tab="edit">Soạn câu hỏi</button>
                <button type="button" class="sn-ex-flow-tab" data-ex-flow-tab="preview">Xem trước</button>
            </nav>

            <div id="snExFlowBody" class="sn-exam-flow-body"></div>

            @unless ($isArchived)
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
    <form class="sn-exam-info-drawer" id="snExamInfoForm" action="{{ route('admin.programs.assessments.details.update', [$program->id, $assessment->id]) }}">
        <header>
            <div>
                <span class="sn-exam-info-icon"><i class="fa-regular fa-pen-to-square"></i></span>
                <h2>Thông tin bài thi · {{ $courseCode }}</h2>
            </div>
            <button type="button" id="snExamInfoClose" aria-label="Đóng"><i class="fa-solid fa-xmark"></i></button>
        </header>
        <div class="sn-exam-info-fields">
            <input type="hidden" name="course_id" value="{{ $courseId }}">
            <label>Tên bài thi *<input name="title" required minlength="3" maxlength="255" value="{{ $assessment->title }}"></label>
            <label>Thời gian làm bài (phút) *<input name="duration_minutes" type="number" min="1" max="600" required value="{{ $assessment->duration_minutes }}"></label>
            <strong>Lịch thi của lớp {{ $courseCode }}</strong>
            <div class="sn-exam-info-grid">
                <label>Ngày mở *<input name="open_date" type="date" required value="{{ $editOpenDate }}"></label>
                <label>Giờ mở *<input name="open_time" type="time" required value="{{ $editOpenTime }}"></label>
                <label>Ngày đóng *<input name="close_date" type="date" required value="{{ $editCloseDate }}"></label>
                <label>Giờ đóng *<input name="close_time" type="time" required value="{{ $editCloseTime }}"></label>
            </div>
            <p class="sn-exam-info-hint">Học viên chỉ làm bài trong khung giờ mở – đóng · tối đa 30 ngày.</p>
            <p class="sn-exam-info-error" id="snExamInfoError" hidden></p>
        </div>
        <footer>
            <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" id="snExamInfoCancel">Hủy</button>
            <button type="submit" class="sn-ex-flow-btn sn-ex-flow-btn-primary" id="snExamInfoSubmit">Lưu thông tin</button>
        </footer>
    </form>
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
        archived: @json($isArchived),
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
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    document.getElementById('snExamInfoOpen')?.addEventListener('click', () => {
        if (infoDrawer) infoDrawer.hidden = false;
    });
    document.getElementById('snExamInfoClose')?.addEventListener('click', () => {
        if (infoDrawer) infoDrawer.hidden = true;
    });
    document.getElementById('snExamInfoCancel')?.addEventListener('click', () => {
        if (infoDrawer) infoDrawer.hidden = true;
    });
    infoDrawer?.addEventListener('click', (event) => {
        if (event.target === infoDrawer) infoDrawer.hidden = true;
    });

    infoForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (infoError) infoError.hidden = true;
        const submit = document.getElementById('snExamInfoSubmit');
        if (submit) submit.disabled = true;
        try {
            const response = await fetch(infoForm.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: new FormData(infoForm),
            });
            const result = await response.json();
            if (!response.ok || !result.ok) {
                throw new Error(result.message || 'Không thể cập nhật thông tin bài thi.');
            }
            window.location.reload();
        } catch (error) {
            if (infoError) {
                infoError.textContent = error.message;
                infoError.hidden = false;
            }
            if (submit) submit.disabled = false;
        }
    });
})();
</script>
@endpush
