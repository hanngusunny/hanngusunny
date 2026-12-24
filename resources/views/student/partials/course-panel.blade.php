@php
    use App\Services\StudentCourseNavService;
    $workspaceTab = (string) ($workspaceTab ?? StudentCourseNavService::TAB_OVERVIEW);
    $contentTab = (string) ($contentTab ?? StudentCourseNavService::TAB_PRE);
@endphp

@if ($workspaceTab === StudentCourseNavService::TAB_ASSESSMENTS)
    <section class="sn-course-surface-card sn-course-assessments-panel sn-exam-page" aria-labelledby="snCourseAssessmentsHeading">
        <header class="sn-course-assessments-head">
            <div>
                <h2 class="sn-exam-heading" id="snCourseAssessmentsHeading">Bài kiểm tra</h2>
                <p class="sn-course-assessments-sub">Hoàn thành bài kiểm tra của buổi học này theo lịch giáo viên đã mở.</p>
            </div>
        </header>

        @include('student.partials.assessment-cards', [
            'assessments' => $courseAssessments ?? [],
            'emptyTitle' => 'Buổi học này không có bài kiểm tra',
            'emptyDesc' => 'Bài kiểm tra sẽ hiển thị tại đây khi buổi học này có bài kiểm tra được giáo viên mở.',
            'defaultItemTitle' => 'Bài kiểm tra',
            'closedFallbackText' => 'Bài kiểm tra đã kết thúc',
            'takeQuery' => [
                'trinh-do' => $activeLevelId ?? 0,
                'buoi' => $selectedPublicCode ?? '',
            ],
        ])
    </section>
@elseif ($sessionLockedMessage ?? null)
    <div class="sn-course-surface-card">
        <div class="sn-course-empty">
            <span class="sn-course-empty-ico"><i class="fa-solid fa-lock"></i></span>
            <p class="sn-course-empty-title">{{ $sessionLockedMessage }}</p>
        </div>
    </div>
@elseif ($sessionDetail === null)
    <div class="sn-course-surface-card">
        <div class="sn-course-empty">
            <span class="sn-course-empty-ico"><i class="fa-solid fa-hand-pointer"></i></span>
            <p class="sn-course-empty-title">Chọn một buổi học từ danh sách buổi phía trên để xem nội dung.</p>
        </div>
    </div>
@elseif ($workspaceTab === StudentCourseNavService::TAB_OVERVIEW)
    @include('student.partials.session-overview')
@else
    @include('student.partials.session-detail')
@endif
