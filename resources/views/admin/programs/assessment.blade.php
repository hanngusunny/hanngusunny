@extends('layouts.app', ['active' => 'programs'])

@php
    $questionCount = $assessment->questions->count();
    $canSave = collect($sections ?? [])->every(fn ($section) => ($sectionQuestions[$section['id']] ?? collect())->isNotEmpty());
    $courseCode = optional(optional($courseAssessment)->course)->publicCode() ?? '';
    $courseId = $courseAssessment->course_id ?? '';
    $slotRows = $courseAssessment ? $courseAssessment->completeSlots() : collect();
    $openSlot = $slotRows->first();
    $closeSlot = $slotRows->last();
    $editOpenDate = $openSlot?->dateForInput() ?? '';
    $editOpenTime = $openSlot?->timeForInput() ?? '';
    $editCloseDate = $closeSlot?->dateForInput() ?? '';
    $editCloseTime = $closeSlot?->timeForInput($closeSlot->end_time) ?? '';
@endphp

@section('title', $assessment->title)

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/program-workspace.css') }}?v=6">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-programs-figma.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-exercise-studio.css') }}?v=1">
@endpush

@section('subnav')
    <a href="{{ route('admin.programs.index') }}" class="os-tab">Danh sách</a>
    <a href="{{ route('admin.programs.show', ['id' => $program->id, 'tab' => 'exams']) }}" class="os-tab">Bài thi</a>
    <a href="{{ route('admin.programs.assessments.show', [$program->id, $assessment->id]) }}" class="os-tab is-on">Soạn đề</a>
@endsection

@section('content')
<div class="pw-page sn-exam-editor" data-add-section-url="{{ route('admin.programs.exams.sections.add', [$program->id, $assessment->id]) }}" data-update-section-url="{{ route('admin.programs.exams.sections.update', [$program->id, $assessment->id]) }}">
    <header class="sn-exam-editor-head">
        <div>
            <p class="sn-exam-editor-meta">{{ $assessment->isExam() ? 'Bài thi' : 'Bài kiểm tra' }} · {{ $assessment->durationLabel() }}</p>
            <h1>{{ $assessment->title }}</h1>
            @if (optional($courseAssessment)->course)
                @php
                    $rawDays = $courseAssessment->course->weekly_schedule_days ?? '';
                    $dayValues = is_array($rawDays) ? $rawDays : preg_split('/\D+/', (string) $rawDays, -1, PREG_SPLIT_NO_EMPTY);
                    $days = collect($dayValues)->map(fn ($day) => (int) $day)->filter()->map(fn ($day) => [1 => '2', 2 => '3', 3 => '4', 4 => '5', 5 => '6', 6 => '7', 7 => 'CN'][$day] ?? (string) $day)->implode(', ');
                    $completeSlots = $courseAssessment->completeSlots();
                    $firstSlot = $completeSlots->first();
                    $lastSlot = $completeSlots->last();
                    $scheduleLine = $firstSlot ? (date('d/m/Y', strtotime($firstSlot->dateForInput())).' · '.$firstSlot->timeForInput().' → '.date('d/m/Y', strtotime($lastSlot?->dateForInput() ?? $firstSlot->dateForInput())).' · '.($lastSlot?->timeForInput($lastSlot->end_time) ?? '')) : 'Chưa đặt lịch';
                @endphp
                <p class="sn-exam-course-meta">{{ $courseAssessment->course->publicCode() }} · {{ $courseAssessment->course->title }}@if ($days !== '') · Thứ {{ $days }}@endif</p>
                <p class="sn-exam-course-meta">{{ $scheduleLine }}</p>
            @endif
            @if (optional($courseAssessment)->course)
                <button type="button" class="sn-exam-editor-edit" id="snExamInfoOpen"><i class="fa-regular fa-pen-to-square"></i> Sửa thông tin</button>
            @else
                <a class="sn-exam-editor-edit" href="{{ route('admin.programs.show', ['id' => $program->id, 'tab' => 'exams']) }}"><i class="fa-regular fa-pen-to-square"></i> Sửa thông tin</a>
            @endif
        </div>
    </header>
    <div class="sn-exam-parts">
        @foreach ($sections as $section)
            @php($partQuestions = $sectionQuestions[$section['id']] ?? collect())
            <section class="sn-exam-part" data-part-id="{{ $section['id'] }}">
                <header class="sn-exam-part-head">
                    <h2>{{ $section['title'] }} <span>{{ $partQuestions->count() }} câu</span></h2>
                    @unless ($program->isArchived())
                        <div class="sn-exam-part-actions">
                            <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--sm" data-part-rename="{{ $section['id'] }}" data-part-title="{{ $section['title'] }}" aria-label="Đổi tên phần"><i class="fa-regular fa-pen-to-square"></i></button>
                            <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--sm" data-part-delete="{{ $section['id'] }}" data-part-title="{{ $section['title'] }}" aria-label="Xóa phần"><i class="fa-regular fa-trash-can"></i></button>
                        </div>
                    @endunless
                </header>
                @if ($partQuestions->isEmpty())
                    <p class="sn-exam-part-empty">Chưa có câu hỏi. Bấm “+ Thêm câu hỏi” để soạn câu đầu tiên.</p>
                @else
                    <div class="sn-exam-question-list">
                        @foreach ($partQuestions as $qIndex => $question)
                            @php($preview = \App\Support\Questions\QuestionParser::plainTextFromHtml($question->question_text))
                            <article class="sn-exam-question">
                                <span class="sn-exam-qnum">Câu {{ $qIndex + 1 }}</span>
                                <span class="sn-exam-qpreview">{{ $preview !== '' ? $preview : '(Chưa có nội dung)' }}</span>
                                <span class="sn-pg-pill sn-pg-pill--gray">{{ app(\App\Support\Questions\QuestionParser::class)->resolveFigmaTypeLabel($question->toArray()) }}</span>
                                @unless ($program->isArchived())
                                    <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--sm" data-ex-open-edit="{{ $question->id }}" data-scope="assessment" data-target-id="{{ $assessment->id }}" data-group="post_practice" data-group-label="Bài thi" data-target-title="{{ $assessment->title }}" data-allow-all="1" data-show-points="1" data-section-key="{{ $section['id'] }}" aria-label="Sửa câu hỏi"><i class="fa-regular fa-pen-to-square"></i></button>
                                @endunless
                            </article>
                        @endforeach
                    </div>
                @endif
                @unless ($program->isArchived())
                    <button type="button" class="sn-exam-add-question" data-ex-open-picker data-scope="assessment" data-target-id="{{ $assessment->id }}" data-group="post_practice" data-group-label="Bài thi" data-target-title="{{ $assessment->title }}" data-allow-all="1" data-show-points="1" data-section-key="{{ $section['id'] }}">+ Thêm câu hỏi</button>
                @endunless
            </section>
        @endforeach
    </div>
    @unless ($program->isArchived())
        <button type="button" class="sn-pg-btn sn-pg-btn--blue sn-pg-btn--full sn-exam-add-part" id="snExamAddPart">+ Thêm phần</button>
        <p class="sn-exam-hint">Mỗi phần cần có ít nhất một câu hỏi. Có thể sắp xếp và chỉnh sửa nội dung câu hỏi trong từng phần.</p>
        <footer class="sn-exam-savebar">
            <span>{{ count($sections) }} phần · {{ $questionCount }} câu</span>
            <div>
                <a class="sn-pg-btn sn-pg-btn--white" href="{{ route('admin.programs.show', ['id' => $program->id, 'tab' => 'exams']) }}">Hủy</a>
                <button type="button" class="sn-pg-btn sn-pg-btn--blue" id="snExamSave" {{ $canSave ? '' : 'disabled' }}>Lưu bài thi</button>
            </div>
        </footer>
    @endunless
</div>
    <div class="sn-exam-info-overlay" id="snExamInfoDrawer" hidden>
        <form class="sn-exam-info-drawer" id="snExamInfoForm" action="{{ route('admin.programs.assessments.details.update', [$program->id, $assessment->id]) }}">
            <header><div><span class="sn-exam-info-icon"><i class="fa-regular fa-pen-to-square"></i></span><h2>Thông tin bài thi · {{ $courseCode }}</h2></div><button type="button" id="snExamInfoClose" aria-label="Đóng"><i class="fa-solid fa-xmark"></i></button></header>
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
            <footer><button type="button" class="sn-pg-btn sn-pg-btn--white" id="snExamInfoCancel">Hủy</button><button type="submit" class="sn-pg-btn sn-pg-btn--orange" id="snExamInfoSubmit">Lưu thông tin</button></footer>
        </form>
    </div>
<div class="sn-exam-dialog" id="snExamPartDialog" hidden>
    <div class="sn-exam-dialog-panel" role="dialog" aria-modal="true" aria-labelledby="snExamDialogTitle">
        <h2 id="snExamDialogTitle">Thêm phần thi</h2>
        <p id="snExamDialogMessage">Đặt tên cho phần thi.</p>
        <label id="snExamPartFieldLabel">Tên phần thi<input id="snExamPartTitle" type="text" maxlength="140"></label>
        <p class="sn-exam-dialog-error" id="snExamDialogError" hidden></p>
        <div class="sn-exam-dialog-actions"><button type="button" class="sn-pg-btn sn-pg-btn--white" id="snExamDialogCancel">Hủy</button><button type="button" class="sn-pg-btn sn-pg-btn--blue" id="snExamDialogConfirm">Thêm phần</button></div>
    </div>
</div>
@include('admin.exercises.partials.studio-drawer')
@endsection

@push('scripts')
<script src="{{ asset('assets/js/admin-exercise-studio.js') }}?v=1"></script>
<script>
(function () {
    const root = document.querySelector('.sn-exam-editor');
    if (!root) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const dialog = document.getElementById('snExamPartDialog');
    const infoDrawer = document.getElementById('snExamInfoDrawer');
    const infoForm = document.getElementById('snExamInfoForm');
    const infoError = document.getElementById('snExamInfoError');
    const dialogTitle = document.getElementById('snExamDialogTitle');
    const dialogMessage = document.getElementById('snExamDialogMessage');
    const fieldLabel = document.getElementById('snExamPartFieldLabel');
    const titleInput = document.getElementById('snExamPartTitle');
    const errorEl = document.getElementById('snExamDialogError');
    const confirmBtn = document.getElementById('snExamDialogConfirm');
    let pendingPartAction = null;
    const openDialog = (action) => {
        pendingPartAction = action;
        errorEl.hidden = true;
        const isDelete = action.type === 'delete';
        const isRename = action.type === 'rename';
        dialogTitle.textContent = isDelete ? 'Xóa phần thi' : (isRename ? 'Đổi tên phần thi' : 'Thêm phần thi');
        dialogMessage.textContent = isDelete ? `Xóa “${action.title}”? Câu hỏi trong phần sẽ chuyển sang phần đầu tiên.` : (isRename ? 'Nhập tên mới cho phần thi.' : 'Đặt tên cho phần thi mới.');
        fieldLabel.hidden = isDelete;
        titleInput.value = action.title || (action.type === 'add' ? `Phần ${root.querySelectorAll('[data-part-id]').length + 1}` : '');
        confirmBtn.textContent = isDelete ? 'Xóa phần' : (isRename ? 'Lưu' : 'Thêm phần');
        confirmBtn.classList.toggle('is-danger', isDelete);
        dialog.hidden = false;
        if (!isDelete) { titleInput.focus(); titleInput.select(); }
    };
    const closeDialog = () => { dialog.hidden = true; pendingPartAction = null; };
    const post = async (url, payload) => {
        const response = await fetch(url, {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf}, body:JSON.stringify(payload)});
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.message || 'Không thể cập nhật phần thi.');
        return result;
    };
    root.addEventListener('click', async (event) => {
        if (event.target.closest('#snExamInfoOpen')) infoDrawer.hidden = false;
        const rename = event.target.closest('[data-part-rename]');
        const remove = event.target.closest('[data-part-delete]');
        try {
            if (rename) { openDialog({type:'rename', id:rename.dataset.partRename, title:rename.dataset.partTitle}); return; }
            if (remove) { openDialog({type:'delete', id:remove.dataset.partDelete, title:remove.dataset.partTitle}); return; }
            if (event.target.closest('#snExamAddPart')) {
                openDialog({type:'add'}); return;
            }
            if (event.target.closest('#snExamSave')) {
                const empty = Array.from(root.querySelectorAll('[data-part-id]')).find(part => !part.querySelector('.sn-exam-question'));
                if (empty) { errorEl.textContent = `Vui lòng thêm ít nhất một câu hỏi vào ${empty.querySelector('h2').innerText}.`; errorEl.hidden = false; return; }
                window.location.href = @json(route('admin.programs.show', ['id' => $program->id, 'tab' => 'exams']));
            }
        } catch (error) { window.alert(error.message); }
    });
    document.getElementById('snExamDialogCancel').addEventListener('click', closeDialog);
    confirmBtn.addEventListener('click', async () => {
        if (!pendingPartAction) return;
        const action = pendingPartAction;
        const title = titleInput.value.trim();
        if (action.type !== 'delete' && !title) { errorEl.textContent = 'Vui lòng nhập tên phần thi.'; errorEl.hidden = false; titleInput.focus(); return; }
        confirmBtn.disabled = true;
        try {
            if (action.type === 'add') await post(root.dataset.addSectionUrl, {title});
            else await post(root.dataset.updateSectionUrl, {action:action.type, section_id:action.id, title});
            window.location.reload();
        } catch (error) {
            errorEl.textContent = error.message;
            errorEl.hidden = false;
            confirmBtn.disabled = false;
        }
    });
    dialog.addEventListener('click', event => { if (event.target === dialog) closeDialog(); });
    document.getElementById('snExamInfoClose')?.addEventListener('click', () => { infoDrawer.hidden = true; });
    document.getElementById('snExamInfoCancel')?.addEventListener('click', () => { infoDrawer.hidden = true; });
    infoForm?.addEventListener('submit', async event => {
        event.preventDefault();
        infoError.hidden = true;
        const submit = document.getElementById('snExamInfoSubmit');
        submit.disabled = true;
        try {
            const response = await fetch(infoForm.action, {method:'POST', headers:{'Accept':'application/json','X-CSRF-TOKEN':csrf}, body:new FormData(infoForm)});
            const result = await response.json();
            if (!response.ok || !result.ok) throw new Error(result.message || 'Không thể cập nhật thông tin bài thi.');
            window.location.reload();
        } catch (error) {
            infoError.textContent = error.message;
            infoError.hidden = false;
            submit.disabled = false;
        }
    });
    window.addEventListener('sn-exercise-studio:closed', event => { if (event.detail?.mutated) window.location.reload(); });
})();
</script>
@endpush
