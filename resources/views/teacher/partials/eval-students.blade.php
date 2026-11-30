@php
    $members = $members ?? collect();
    $memberCount = $members->count();
    $evaluatedCount = (int) ($evaluatedCount ?? 0);
    $pendingCount = max(0, $memberCount - $evaluatedCount);
    $progressPct = $memberCount > 0 ? (int) round(($evaluatedCount / $memberCount) * 100) : 0;
    $evalMap = $evalMap ?? [];
    $attendanceMap = $attendanceMap ?? [];
    $weekSessionCount = (int) ($weekSessionCount ?? 0);
    $evaluationService = $evaluationService ?? app(\App\Services\TeacherEvaluationService::class);
@endphp

<article class="op-panel teacher-eval-student-card">
    <div class="op-panel-head is-static">
        <span class="op-panel-ico"><i class="fa-solid fa-users"></i></span>
        <span class="op-panel-title">Học viên</span>
        <span class="te-side-meta">{{ $memberCount }} học viên</span>
    </div>

    <div class="teacher-eval-student-summary">
        <div class="teacher-eval-student-summary-stat">
            <span>Đã đánh giá</span>
            <strong>{{ $evaluatedCount }}/{{ $memberCount }}</strong>
        </div>
        <div class="teacher-eval-student-summary-stat">
            <span>Chưa xong</span>
            <strong>{{ $pendingCount }}</strong>
        </div>
        <div class="teacher-eval-student-summary-progress" style="--pct: {{ $progressPct }}">
            <span>{{ $progressPct }}%</span>
        </div>
    </div>

    @if ($members->isEmpty())
        <div class="teacher-eval-empty-note">
            <p>Chưa có học viên trong khóa.</p>
        </div>
    @else
        {{-- Tìm kiếm tên/email + 3 tab lọc trạng thái (#673:68662 & #681:61864) --}}
        <div class="sn-te-student-controls">
            <div class="sn-te-student-search">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="11.5" cy="11.5" r="8.5" stroke="currentColor" stroke-width="1.9"/>
                    <path d="M21 21L18.2 18.2" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/>
                </svg>
                <input
                    type="search"
                    id="snTeStudentSearch"
                    class="sn-te-student-search-input sn-search-input-bare"
                    placeholder="Tìm kiếm tên hoặc email"
                    aria-label="Tìm kiếm học viên theo tên hoặc email"
                    autocomplete="off"
                >
            </div>

            <div class="sn-te-student-tabs" role="tablist" aria-label="Lọc trạng thái đánh giá học viên">
                <button type="button" class="sn-te-student-tab is-active" data-te-student-filter="all" role="tab" aria-selected="true">Tất cả</button>
                <button type="button" class="sn-te-student-tab" data-te-student-filter="pending" role="tab" aria-selected="false">Chưa xong</button>
                <button type="button" class="sn-te-student-tab" data-te-student-filter="evaluated" role="tab" aria-selected="false">Đã đánh giá</button>
            </div>
        </div>

        <div class="teacher-eval-student-list" id="snTeStudentList" role="tablist" aria-label="Chọn học viên để đánh giá">
            @foreach ($members as $row)
                @php
                    $memberUserId = (int) $row->user_id;
                    $isActive = $memberUserId === (int) $userId;
                    $displayName = trim((string) ($row->user?->name ?? ''));
                    $email = trim((string) ($row->user?->email ?? ''));
                    $eval = $evalMap[$memberUserId] ?? null;
                    $filled = $eval !== null && $eval->isFilled();
                    $isDraft = ! $filled && $eval !== null && $eval->isDraft() && $eval->hasAnyContent();
                    $statusKey = $filled ? 'evaluated' : ($isDraft ? 'draft' : 'pending');
                    $attended = (int) ($attendanceMap[$memberUserId]['attended'] ?? 0);
                    $itemUrl = $evaluationService->pageUrl((int) $courseId, $memberUserId, (string) $evalWeek);
                    $searchHay = mb_strtolower(trim($displayName.' '.$email), 'UTF-8');
                @endphp
                <a
                    class="teacher-eval-student-item{{ $isActive ? ' is-active' : '' }}{{ $filled ? ' is-evaluated' : ($isDraft ? ' is-draft' : ' is-pending') }}"
                    href="{{ $itemUrl }}"
                    role="tab"
                    aria-selected="{{ $isActive ? 'true' : 'false' }}"
                    data-te-student-item
                    data-student-status="{{ $statusKey }}"
                    data-student-search="{{ $searchHay }}"
                    data-te-nav-guard
                    @if ($isActive) id="teacher-eval-student-active" @endif
                >
                    <x-user-avatar
                        class="teacher-course-member-avatar"
                        :url="$row->user?->avatarUrl()"
                        :name="$displayName"
                    />
                    <div class="teacher-course-member-body">
                        <strong>{{ $displayName !== '' ? $displayName : 'Học viên' }}</strong>
                        @if ($weekSessionCount > 0)
                            <small>Điểm danh: {{ $attended }}/{{ $weekSessionCount }}</small>
                        @endif
                    </div>
                    <div class="teacher-eval-student-item-status">
                        @if ($filled)
                            <span class="teacher-eval-status-badge teacher-eval-status-badge--done" title="Đã đánh giá">
                                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                            </span>
                        @elseif ($isDraft)
                            <span class="teacher-eval-status-badge teacher-eval-status-badge--draft" title="Đang lưu nháp">
                                <i class="fa-solid fa-pen" aria-hidden="true"></i>
                            </span>
                        @else
                            <span class="teacher-eval-status-badge teacher-eval-status-badge--pending" title="Chưa đánh giá">
                                <i class="fa-solid fa-hourglass-half" aria-hidden="true"></i>
                            </span>
                        @endif
                    </div>
                </a>
            @endforeach

            <div class="sn-te-student-empty" id="snTeStudentEmpty" hidden>
                <strong>Không tìm thấy học viên</strong>
                <p id="snTeStudentEmptyDesc">Thử từ khóa khác hoặc chuyển bộ lọc trạng thái.</p>
            </div>
        </div>
    @endif
</article>
