@extends('layouts.app', ['active' => 'programs'])

@php
    $flowGroup = $sessionGroups[$group] ?? $sessionGroups['post_practice'];
    $flowTitles = [
        'pre' => 'Bài tập trước buổi học',
        'post_practice' => 'Bài tập sau buổi học',
        'review' => 'Bài kiểm tra',
        'quiz' => 'Trắc nghiệm trong buổi',
    ];
    $pageTitle = $flowTitles[$group] ?? ('Bài tập · ' . ($flowGroup['label'] ?? 'Sau buổi học'));
    $isArchived = (bool) ($selectedProgram?->isArchived() ?? false);
    $returnUrl = route('admin.programs.show', ['id' => $selectedProgram->id, 'buoi' => $selectedSession->id]);
@endphp

@section('title', $pageTitle)

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-exercise-studio.css') }}?v=10">
@endpush

@section('content')
<main
    class="sn-ex-flow-page"
    id="snExFullPageFlow"
    data-scope="session"
    data-target-id="{{ $selectedSession->id }}"
    data-group="{{ $group }}"
    data-group-label="{{ $flowGroup['label'] }}"
    data-allow-all="{{ !empty($flowGroup['allow_all_types']) ? '1' : '0' }}"
    data-target-title="Buổi {{ $selectedSession->display_number ?? 1 }} · {{ $selectedSession->title }}"
    data-archived="{{ $isArchived ? '1' : '0' }}"
    data-back-url="{{ $returnUrl }}"
    data-finish-url="{{ route('admin.programs.sessions.exercises.finish', [$selectedProgram->id, $selectedSession->id]) }}"
    data-initial-count="{{ count($activeQuestions) }}"
>
    <div class="sn-ex-flow-card">
        <header class="sn-ex-flow-heading">
            <a href="{{ $returnUrl }}" class="sn-ex-flow-back" aria-label="Quay lại chương trình" title="Quay lại chương trình">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
            </a>
            <div class="sn-ex-flow-heading-text">
                <h1 id="snExFlowTitle">{{ $pageTitle }}</h1>
                <p id="snExFlowSubtitle">Buổi {{ $selectedSession->display_number ?? 1 }} · {{ $selectedSession->title }} · {{ $selectedSession->level_title ?? $selectedProgram->title }}</p>
            </div>
        </header>

        <div class="sn-ex-flow-composer">
            <nav class="sn-ex-flow-tabs" id="snExFlowTabs" aria-label="Chế độ bài tập" hidden>
                <button type="button" class="sn-ex-flow-tab is-active" data-ex-flow-tab="edit">Soạn câu hỏi</button>
                <button type="button" class="sn-ex-flow-tab" data-ex-flow-tab="preview">Xem trước</button>
            </nav>

            <section class="sn-ex-flow-panel" id="snExFlowPanel" aria-label="Soạn bài tập">
                <div id="snExFlowBody" class="sn-ex-flow-body"></div>
            </section>

            <footer class="sn-ex-flow-footer" id="snExFlowFooter">
                <div id="snExFlowStatus" class="sn-ex-flow-total"></div>
                <div id="snExFlowActions" class="sn-ex-foot-actions"></div>
            </footer>
        </div>
    </div>

    <form id="snExFlowFinishForm" method="post" action="{{ route('admin.programs.sessions.exercises.finish', [$selectedProgram->id, $selectedSession->id]) }}" hidden>
        @csrf
        <input type="hidden" name="group" value="{{ $group }}">
        <input type="hidden" name="added_count" id="snExFlowAddedCount" value="0">
    </form>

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
@include('admin.exercises.partials.studio-drawer')
@endsection

@push('scripts')
<script>
    window.SN_EXERCISE_INITIAL_QUESTIONS = @json($activeQuestions);
    window.SN_EXERCISE_INITIAL_META = {
        scope: 'session',
        targetId: {{ (int) $selectedSession->id }},
        group: @json($group),
        groupLabel: @json($flowGroup['label']),
        targetTitle: @json('Buổi '.($selectedSession->display_number ?? 1).' · '.$selectedSession->title),
        archived: @json($isArchived),
        allowAll: @json($flowGroup['allow_all_types']),
        showPoints: false,
    };
</script>
<script src="{{ asset('assets/js/admin-exercise-studio.js') }}?v=19"></script>
@endpush
