@php
    $createBase = $createBase ?? '#';
    $reorderUrl = $reorderUrl ?? ($session ? route('admin.programs.sessions.questions.reorder', [$program->id, $session->id]) : '#');
    $editRoute = $editRoute ?? null;
    $groupLabel = $groups[$group] ?? 'Câu hỏi';
    $studioScope = ! empty($session) ? 'session' : 'review';
    $studioTargetId = ! empty($session) ? (int) $session->id : (int) ($review->id ?? 0);
    $studioTargetTitle = ! empty($session) ? (string) $session->title : (string) ($review->title ?? '');
    $studioAllowAll = ($group ?? '') !== 'quiz';
    $questionParser = app(\App\Support\Questions\QuestionParser::class);
@endphp

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/program-workspace.css') }}?v=4">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-exercise-studio.css') }}?v=1">
@endpush

<section class="pw-panel">
    <div class="pw-panel-head">
        <div>
            <h2>{{ $groupLabel }}</h2>
            <p>{{ count($questions) }} câu · kéo để đổi thứ tự, bấm vào câu để soạn bằng 13 dạng chuẩn Figma.</p>
        </div>
        @unless ($program->isArchived())
            <div class="pw-panel-tools" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                @if ($studioTargetId > 0)
                    <button
                        type="button"
                        class="op-btn"
                        data-ex-open-picker
                        data-scope="{{ $studioScope }}"
                        data-target-id="{{ $studioTargetId }}"
                        data-group="{{ $group }}"
                        data-group-label="{{ $groupLabel }}"
                        data-target-title="{{ $studioTargetTitle }}"
                        data-allow-all="{{ $studioAllowAll ? '1' : '0' }}"
                    >
                        <i class="fa-solid fa-plus"></i> Thêm câu hỏi
                    </button>
                    <a
                        class="op-btn-ghost"
                        href="{{ route('admin.exercises.index', ['program' => $program->id, 'mode' => $studioScope, 'target' => $studioTargetId, 'group' => $group]) }}"
                        title="Mở không gian Nhập bài tập đầy đủ"
                    >
                        <i class="fa-solid fa-table-columns"></i> Mở Nhập bài tập
                    </a>
                @elseif (($group ?? '') === 'quiz')
                    <a class="op-btn" href="{{ $createBase }}"><i class="fa-solid fa-plus"></i> Thêm câu</a>
                @endif
            </div>
        @endunless
    </div>
    <div class="js-question-list pw-item-list" data-group="{{ $group }}" data-reorder-url="{{ $reorderUrl }}">
        @forelse ($questions as $index => $question)
            @php
                $preview = \App\Support\Questions\QuestionParser::plainTextFromHtml($question->question_text);
                $editUrl = $editRoute
                    ? $editRoute($question)
                    : route('admin.programs.sessions.questions.edit', [$program->id, $session->id, $question->id]);
                $isLegacyType = in_array((string) $question->question_type, ['word_select', 'image_hotspot', 'image_label_drop'], true);
                $figmaLabel = $questionParser->resolveFigmaTypeLabel($question->toArray());
            @endphp
            <article class="pw-item" data-id="{{ $question->id }}" draggable="{{ $program->isActive() ? 'true' : 'false' }}">
                <span class="js-drag pw-grip" title="Kéo để sắp xếp">
                    @unless ($program->isArchived())
                        <i class="fa-solid fa-grip-vertical"></i>
                    @endunless
                </span>
                <div class="pw-session-num">
                    <span>Câu</span>
                    <strong>{{ $index + 1 }}</strong>
                </div>
                <a
                    href="{{ $editUrl }}"
                    class="pw-item-body"
                    @if ($studioTargetId > 0 && ! $isLegacyType && ! $program->isArchived())
                        data-ex-open-edit="{{ $question->id }}"
                        data-scope="{{ $studioScope }}"
                        data-target-id="{{ $studioTargetId }}"
                        data-group="{{ $group }}"
                        data-group-label="{{ $groupLabel }}"
                        data-target-title="{{ $studioTargetTitle }}"
                        data-allow-all="{{ $studioAllowAll ? '1' : '0' }}"
                    @endif
                >
                    <strong>{{ $preview !== '' ? $preview : 'Chưa nhập nội dung câu hỏi' }}</strong>
                    <div class="pw-pills">
                        <span class="pw-chip is-ready">{{ $figmaLabel }}</span>
                    </div>
                </a>
                <div class="pw-actions">
                    @if ($studioTargetId > 0 && ! $isLegacyType && ! $program->isArchived())
                        <button
                            type="button"
                            class="pw-link-btn"
                            data-ex-open-edit="{{ $question->id }}"
                            data-scope="{{ $studioScope }}"
                            data-target-id="{{ $studioTargetId }}"
                            data-group="{{ $group }}"
                            data-group-label="{{ $groupLabel }}"
                            data-target-title="{{ $studioTargetTitle }}"
                            data-allow-all="{{ $studioAllowAll ? '1' : '0' }}"
                        >Sửa</button>
                        <a href="{{ $editUrl }}" class="pw-icon-btn" title="Mở trình soạn nâng cao (RichText)">
                            <i class="fa-solid fa-up-right-from-square"></i>
                        </a>
                    @else
                        <a href="{{ $editUrl }}" class="pw-link-btn">Sửa</a>
                    @endif
                </div>
            </article>
        @empty
            <div class="pw-empty">
                <span><i class="fa-solid fa-circle-question"></i></span>
                <p>Chưa có câu hỏi trong nhóm này.</p>
                @unless ($program->isArchived())
                    @if ($studioTargetId > 0)
                        <button
                            type="button"
                            class="op-btn"
                            data-ex-open-picker
                            data-scope="{{ $studioScope }}"
                            data-target-id="{{ $studioTargetId }}"
                            data-group="{{ $group }}"
                            data-group-label="{{ $groupLabel }}"
                            data-target-title="{{ $studioTargetTitle }}"
                            data-allow-all="{{ $studioAllowAll ? '1' : '0' }}"
                        >
                            <i class="fa-solid fa-plus"></i> Thêm câu đầu tiên
                        </button>
                    @elseif (($group ?? '') === 'quiz')
                        <a class="op-btn" href="{{ $createBase }}"><i class="fa-solid fa-plus"></i> Thêm câu đầu tiên</a>
                    @endif
                @endunless
            </div>
        @endforelse
    </div>
</section>

@if ($studioTargetId > 0)
    @include('admin.exercises.partials.studio-drawer')
@endif

@push('scripts')
@if ($studioTargetId > 0)
    <script src="{{ asset('assets/js/admin-exercise-studio.js') }}?v=1"></script>
    <script>
        window.addEventListener('sn-exercise-studio:closed', function (e) {
            if (e.detail && e.detail.mutated) {
                window.location.reload();
            }
        });
    </script>
@endif
<script>
    (function () {
        const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        document.querySelectorAll('.js-question-list').forEach((list) => {
            const rows = list.querySelectorAll('[draggable="true"]');
            if (rows.length < 2) return;
            let dragged = null;
            rows.forEach((row) => {
                row.addEventListener('dragstart', () => { dragged = row; row.classList.add('opacity-50'); });
                row.addEventListener('dragend', () => { dragged = null; row.classList.remove('opacity-50'); });
                row.addEventListener('dragover', (event) => event.preventDefault());
                row.addEventListener('drop', (event) => {
                    event.preventDefault();
                    if (!dragged || dragged === row) return;
                    const all = [...list.querySelectorAll('[draggable="true"]')];
                    if (all.indexOf(dragged) < all.indexOf(row)) row.after(dragged); else row.before(dragged);
                    fetch(list.dataset.reorderUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ order: [...list.querySelectorAll('[draggable="true"]')].map((el) => el.dataset.id), group: list.dataset.group }),
                    }).then((res) => { if (!res.ok) TemplateUI.toast('error', 'Không sắp xếp được.'); });
                });
            });
        });
    })();
</script>
@endpush
