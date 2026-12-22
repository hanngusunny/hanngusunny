@extends('layouts.app', ['active' => 'programs'])

@php
    $isArchived = $program->isArchived();
    $courseSubtitle = $courseCount > 0 ? "Dùng cho {$courseCount} khóa" : 'Chưa áp dụng cho khóa nào';
    $workspaceEndpoints = [
        'sessionDetail' => url("/chuong-trinh-hoc/{$program->id}/buoi-hoc/__SESSION__/chi-tiet"),
        'sessionCreate' => route('admin.programs.sessions.save', $program->id),
        'sessionQuickUpdate' => url("/chuong-trinh-hoc/{$program->id}/buoi-hoc/__SESSION__/cap-nhat-nhanh"),
        'sessionReorder' => route('admin.programs.sessions.reorder', $program->id),
        'sessionDestroy' => url("/chuong-trinh-hoc/{$program->id}/buoi-hoc/__SESSION__/xoa"),
        'sessionVideosSave' => url("/chuong-trinh-hoc/{$program->id}/buoi-hoc/__SESSION__/video-truoc-buoi"),
        'sessionVideosToggle' => url("/chuong-trinh-hoc/{$program->id}/buoi-hoc/__SESSION__/video-truoc-buoi/an-hien"),
        'sessionVideosDelete' => url("/chuong-trinh-hoc/{$program->id}/buoi-hoc/__SESSION__/video-truoc-buoi/xoa"),
        'sessionVideoUpload' => url("/chuong-trinh-hoc/{$program->id}/buoi-hoc/__SESSION__/upload-video-truoc-buoi"),
        'inspectVideoLink' => route('admin.programs.videos.inspect-link', $program->id),
        'recordPage' => route('admin.programs.records.page', $program->id),
        'exerciseFlow' => route('admin.exercises.index', ['program' => $program->id, 'mode' => 'session', 'flow' => 1]),
        'examsIndex' => route('admin.programs.exams.index', $program->id),
        'examsSave' => route('admin.programs.exams.save', $program->id),
        'examEditor' => url("/chuong-trinh-hoc/{$program->id}/bai-kiem-tra/__EXAM__"),
        'examsAddSection' => url("/chuong-trinh-hoc/{$program->id}/bai-thi/__EXAM__/them-phan"),
        'examsDelete' => url("/chuong-trinh-hoc/{$program->id}/bai-thi/__EXAM__/xoa-nhanh"),
    ];
    $workspacePayload = [
        'program' => [
            'id' => (int) $program->id,
            'title' => (string) $program->title,
            'description' => (string) ($program->description ?? ''),
            'archived' => $isArchived,
            'courseCount' => (int) $courseCount,
        ],
        'levels' => $levelsData,
        'totalSessions' => (int) $totalSessions,
        'selectedDetail' => $selectedDetail,
        'exams' => $exams,
        'maxExams' => (int) $maxExams,
        'assessmentKinds' => $assessmentKinds ?? \App\Models\StudyProgramAssessment::ASSESSMENT_KINDS,
        'examTypes' => $examTypes,
        'defaultPrepNotes' => $defaultPrepNotes,
        'defaultImportantNotes' => $defaultImportantNotes,
        'openDrawer' => $openDrawer ?? '',
        'endpoints' => $workspaceEndpoints,
        'csrf' => csrf_token(),
        'flashMessage' => session('success'),
        'flashError' => session('error'),
    ];
@endphp

@section('title', 'Chương trình · ' . $program->title)

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-exercise-studio.css') }}?v=3">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-programs-figma.css') }}?v=7">
@endpush

@section('content')
<div class="sn-pg-page" id="snProgramWorkspacePage" data-program-id="{{ $program->id }}" data-archived="{{ $isArchived ? '1' : '0' }}">
    {{-- Floating Toast chuẩn Figma --}}
    <div id="snPgToast" class="sn-pg-toast" role="status" aria-live="polite" hidden>
        <span class="sn-pg-toast-ico" data-pg-toast-ico></span>
        <span class="sn-pg-toast-msg" data-pg-toast-msg></span>
    </div>

    <section class="sn-pg-card sn-pg-card--detail">
        {{-- Header chuẩn Figma #798:101037 & #1026:96783 --}}
        <header class="sn-pg-detail-head">
            <div class="sn-pg-detail-head-left">
                <a href="{{ route('admin.programs.index') }}" class="sn-pg-back-btn" title="Về danh sách chương trình" aria-label="Về danh sách chương trình">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M9.57 5.93L3.5 12L9.57 18.07M20.5 12H3.67" stroke="#171C22" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </a>
                <div class="sn-pg-head-text">
                    <div class="sn-pg-title-row">
                        <h1 class="sn-pg-title">Chương trình · {{ $program->title }}</h1>
                        @if ($isArchived)
                            <span class="sn-pg-pill sn-pg-pill--gray">Đã lưu trữ · Chỉ xem</span>
                        @endif
                    </div>
                    <p class="sn-pg-subtitle" id="snPgHeaderSub">
                        {{ $totalSessions }} buổi · {{ $courseSubtitle }}
                    </p>
                </div>
            </div>

            <div class="sn-pg-head-actions" id="snPgTopActions" @if ($totalSessions === 0 && count($exams) === 0) hidden @endif>
                <a href="{{ route('admin.programs.exams.page', $program->id) }}" class="sn-pg-btn sn-pg-btn--white">
                    <span>Thêm bài thi</span>
                    <svg class="sn-pg-ico-24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="9.25" fill="#0D99FF"/>
                        <path d="M12 8.25V15.75M8.25 12H15.75" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </a>
                @unless ($isArchived)
                    <a href="{{ route('admin.programs.records.page', $program->id) }}" class="sn-pg-btn sn-pg-btn--blue">
                        <span>Thêm video Record</span>
                        <svg class="sn-pg-ico-24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <rect x="2.75" y="4.75" width="14.5" height="14.5" rx="3.25" stroke="#FFFFFF" stroke-width="1.9"/>
                            <path d="M17.25 10.2L21.25 7.75V16.25L17.25 13.8" stroke="#FFFFFF" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M10 9.5V14.5M7.5 12H12.5" stroke="#FFFFFF" stroke-width="1.9" stroke-linecap="round"/>
                        </svg>
                    </a>
                @endunless
            </div>
        </header>

        {{-- Không gian chương trình 2 cột (#F4F5F7) --}}
        <div class="sn-pg-split">
            {{-- Cột trái: Điều hướng chương trình (302px) --}}
            <aside class="sn-pg-nav">
                <div class="sn-pg-search">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="11.5" cy="11.5" r="8.25" stroke="#313B47" stroke-width="1.8"/>
                        <path d="M20.5 20.5L17.6 17.6" stroke="#313B47" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>
                    <input
                        type="search"
                        id="snPgSessionSearch"
                        class="sn-pg-search-input"
                        placeholder="Tìm buổi hoặc tên bài..."
                        autocomplete="off"
                    >
                </div>

                <div class="sn-pg-nav-scroll" id="snPgNavList">
                    @foreach ($levelsData as $lv)
                        <div class="sn-pg-level-group" data-level-group="{{ $lv['id'] }}">
                            <button
                                type="button"
                                class="sn-pg-level-head{{ count($levelsData) > 1 ? ' is-collapsible' : '' }}"
                                data-pg-toggle-level="{{ $lv['id'] }}"
                                aria-expanded="true"
                            >
                                <span class="sn-pg-level-name">{{ $lv['title'] }}</span>
                                <span class="sn-pg-level-count" data-level-count="{{ $lv['id'] }}">{{ $lv['sessions_count'] }} buổi</span>
                            </button>
                            <div class="sn-pg-session-list" data-level-list="{{ $lv['id'] }}">
                                @foreach ($lv['sessions'] as $s)
                                    @php $isActive = $selectedDetail && (int) $selectedDetail['id'] === (int) $s['id']; @endphp
                                    <div
                                        class="sn-pg-session-item{{ $isActive ? ' is-active' : '' }}"
                                        data-session-id="{{ $s['id'] }}"
                                        data-level-id="{{ $lv['id'] }}"
                                        data-session-no="{{ $s['number'] }}"
                                        data-search-hay="{{ mb_strtolower('buoi ' . $s['number'] . ' ' . $s['title'] . ' ' . $lv['title']) }}"
                                        @unless ($isArchived) draggable="true" @endunless
                                    >
                                        @unless ($isArchived)
                                            <span class="sn-pg-drag-handle" title="Kéo để đổi thứ tự" aria-hidden="true">
                                                <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                                                    <path d="M2.5 5H13.5M2.5 8H13.5M2.5 11H13.5" stroke="#8092A8" stroke-width="1.5" stroke-linecap="round"/>
                                                </svg>
                                            </span>
                                        @endunless
                                        <button type="button" class="sn-pg-session-btn" data-pg-select-session="{{ $s['id'] }}">
                                            <span class="sn-pg-session-num">{{ $s['number'] }}</span>
                                            <span class="sn-pg-session-title">{{ $s['title'] }}</span>
                                        </button>
                                        @unless ($isArchived)
                                            <button
                                                type="button"
                                                class="sn-pg-session-more"
                                                data-pg-session-menu="{{ $s['id'] }}"
                                                title="Thao tác buổi học"
                                                aria-label="Thao tác buổi học"
                                            >
                                                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                                                    <circle cx="4" cy="8" r="1.3" fill="#63758D"/>
                                                    <circle cx="8" cy="8" r="1.3" fill="#63758D"/>
                                                    <circle cx="12" cy="8" r="1.3" fill="#63758D"/>
                                                </svg>
                                            </button>
                                        @endunless
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    <div id="snPgSearchEmpty" class="sn-pg-nav-empty" hidden>Không tìm thấy buổi học phù hợp.</div>
                </div>

                @unless ($isArchived)
                    <div class="sn-pg-nav-foot" id="snPgNavFoot" @if ($totalSessions === 0) hidden @endif>
                        <button type="button" class="sn-pg-btn sn-pg-btn--white sn-pg-btn--full" data-pg-open-add-session>
                            + Thêm buổi
                        </button>
                    </div>
                @endunless
            </aside>

            {{-- Cột phải: Nội dung buổi học / Trạng thái trống --}}
            <div class="sn-pg-main">
                {{-- Trạng thái trống khi chương trình chưa có buổi (#1026:96783) --}}
                <div id="snPgEmptyStage" class="sn-pg-empty-stage" @if ($totalSessions > 0) hidden @endif>
                    <div class="sn-pg-empty-art" aria-hidden="true">
                        <svg width="100" height="100" viewBox="0 0 100 100" fill="none">
                            <circle cx="50" cy="50" r="46" fill="#E9F0FA"/>
                            <rect x="29" y="23" width="42" height="54" rx="8" fill="#FFFFFF"/>
                            <circle cx="50" cy="46" r="13" fill="#2A7BF6"/>
                            <path d="M45 41L55 51M55 41L45 51" stroke="#FFFFFF" stroke-width="2.6" stroke-linecap="round"/>
                            <rect x="38" y="65" width="24" height="3.5" rx="1.75" fill="#DCE4F0"/>
                        </svg>
                    </div>
                    <h2 class="sn-pg-empty-title">Chương trình chưa có buổi học</h2>
                    <p class="sn-pg-empty-desc">Thêm buổi đầu tiên để bắt đầu soạn tài liệu và bài tập cho {{ $program->title }}.</p>
                    @unless ($isArchived)
                        <button type="button" class="sn-pg-btn sn-pg-btn--orange" data-pg-open-add-session>
                            <span>Thêm buổi đầu tiên</span>
                            <svg class="sn-pg-ico-24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="9.25" fill="#FFFFFF"/>
                                <path d="M12 8.25V15.75M8.25 12H15.75" stroke="#FF7614" stroke-width="2.1" stroke-linecap="round"/>
                            </svg>
                        </button>
                    @endunless
                </div>

                {{-- Chi tiết buổi học đang chọn (#798:101037, #798:101038, #1451:81441) --}}
                <div id="snPgDetailStage" class="sn-pg-detail-stage" @if ($totalSessions === 0) hidden @endif>
                    {{-- Card 1: Thông tin buổi + Sửa inline --}}
                    <section class="sn-pg-block" id="snPgSessionInfoCard"></section>

                    {{-- Card 2: Tài liệu (Trước buổi học) --}}
                    <section class="sn-pg-block" id="snPgMaterialsCard"></section>

                    {{-- Card 3: Bài tập (Trước buổi / Sau buổi / Bài kiểm tra) --}}
                    <section class="sn-pg-block" id="snPgExercisesCard"></section>

                    {{-- Card 4: Video record --}}
                    <section class="sn-pg-block" id="snPgRecordsCard"></section>

                    {{-- Card 5: Bài thi của chương trình --}}
                    <section class="sn-pg-block" id="snPgExamsCard"></section>
                </div>
            </div>
        </div>
    </section>

    {{-- Floating Context Menu cho nút ⋯ của từng buổi (Figma #798:99628) --}}
    <div id="snPgSessionMenuPop" class="sn-pg-float-menu" hidden role="menu">
        <button type="button" class="sn-pg-more-item" data-pg-ctx-edit>
            <i class="fa-regular fa-pen-to-square"></i>
            <span>Đổi tên</span>
        </button>
        <button type="button" class="sn-pg-more-item" data-pg-ctx-up>
            <i class="fa-solid fa-arrow-up"></i>
            <span>Di chuyển lên</span>
        </button>
        <button type="button" class="sn-pg-more-item" data-pg-ctx-down>
            <i class="fa-solid fa-arrow-down"></i>
            <span>Di chuyển xuống</span>
        </button>
        <button type="button" class="sn-pg-more-item sn-pg-more-item--danger" data-pg-ctx-delete>
            <i class="fa-regular fa-trash-can"></i>
            <span>Xóa buổi</span>
        </button>
    </div>
</div>

@include('admin.programs.partials.program-drawers')
@include('admin.exercises.partials.studio-drawer')
@endsection

@push('scripts')
    <script>
        window.SN_PROGRAM_WORKSPACE = @json($workspacePayload);
    </script>
    <script src="{{ asset('assets/js/admin-exercise-studio.js') }}?v=5"></script>
    <script src="{{ asset('assets/js/admin-programs-figma.js') }}?v=10"></script>
@endpush
