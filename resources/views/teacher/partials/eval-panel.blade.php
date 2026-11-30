@php
    use App\Models\CourseMonthlyEvaluation;

    $scoreFields = [
        'score_attitude' => 'Thái độ học tập',
        'score_progress' => 'Bài tập',
        'score_participation' => 'Chuyên cần',
    ];
    $scoreLabels = $scoreLabels ?? CourseMonthlyEvaluation::scoreLabels();
    $scoreLabelsDesc = array_reverse($scoreLabels, true);
    $evaluation = $evaluation ?? null;
    $weekOptions = $weekOptions ?? [];
    $weekLabel = (string) ($weekLabel ?? CourseMonthlyEvaluation::formatWeekLabel((string) $evalWeek));
    $canEdit = (bool) ($canEdit ?? false);
    $studentMetrics = is_array($studentMetrics ?? null) ? $studentMetrics : [];

    $isSubmitted = $evaluation !== null && $evaluation->isFilled();
    $isDraft = ! $isSubmitted && $evaluation !== null && $evaluation->isDraft() && $evaluation->hasAnyContent();
    $hasValidationErrors = isset($errors) && $errors->any();
    $showFormInitially = $canEdit && (! $isSubmitted || $hasValidationErrors);

    $studentName = trim((string) ($member?->user?->name ?? '')) ?: 'Học viên';
    $attended = (int) ($studentMetrics['attended'] ?? 0);
    $weekSessions = (int) ($studentMetrics['week_sessions'] ?? 0);
    $hwDone = (int) ($studentMetrics['homework_done'] ?? 0);
    $hwTotal = (int) ($studentMetrics['homework_total'] ?? 0);
    $avgScore = $studentMetrics['avg_score'] ?? null;

    $metricParts = [];
    if ($weekSessions > 0) {
        $metricParts[] = "Điểm danh {$attended}/{$weekSessions}";
    }
    if ($hwTotal > 0) {
        $metricParts[] = "Bài tập {$hwDone}/{$hwTotal}";
    }
    if ($avgScore !== null) {
        $metricParts[] = "Điểm TB {$avgScore} / 100";
    }
    $metricsLine = implode(' · ', $metricParts);

    $statusBadgeText = $isSubmitted ? 'Đã gửi' : ($isDraft ? 'Bản nháp' : 'Chưa đánh giá');
    $statusBadgeClass = $isSubmitted ? 'is-done' : ($isDraft ? 'is-draft' : 'is-pending');

    $value = static function (string $field) use ($evaluation): string {
        $old = old($field);

        if ($old !== null) {
            return (string) $old;
        }

        return (string) ($evaluation?->{$field} ?? '');
    };
    $initialCommentPlainLen = mb_strlen(\App\Support\HtmlContent::plain($value('comment')), 'UTF-8');
@endphp

@if ($member === null)
    <article class="op-panel teacher-eval-empty-panel">
        <div class="teacher-eval-empty-note">
            <span class="op-panel-ico"><i class="fa-solid fa-users"></i></span>
            <p>Chọn khóa học có học viên để bắt đầu đánh giá.</p>
        </div>
    </article>
@else
    <article class="op-panel teacher-eval-week-picker">
        <form id="teacher-eval-week-form" method="get" action="{{ route('teacher.evaluations') }}" class="teacher-eval-week-form">
            <input type="hidden" name="khoa" value="{{ (int) $courseId }}">
            <input type="hidden" name="hoc-vien" value="{{ (int) $userId }}">
            <label for="teacher-eval-week-select">Tuần đánh giá</label>
            <select class="select" id="teacher-eval-week-select" name="tuan" data-initial-week="{{ $evalWeek }}">
                @foreach ($weekOptions as $option)
                    <option value="{{ $option }}" @selected($option === $evalWeek)>
                        {{ CourseMonthlyEvaluation::formatWeekLabel($option) }}
                    </option>
                @endforeach
            </select>
        </form>
    </article>

    <article
        class="op-panel sn-te-eval-card"
        id="snTeEvalWorkspace"
        data-student-name="{{ $studentName }}"
        data-week-label="{{ $weekLabel }}"
        data-is-submitted="{{ $isSubmitted ? '1' : '0' }}"
    >
        <div class="op-panel-head is-static">
            <span class="op-panel-ico"><i class="fa-solid fa-star-half-stroke"></i></span>
            <span class="op-panel-title">Đánh giá tuần</span>
            <span class="te-side-meta">{{ $canEdit ? 'Thang điểm 1–5' : 'Chế độ xem' }}</span>
        </div>

        <div class="op-panel-body">
            {{-- Dải thông tin tham chiếu tự động của học viên (#673:68662) --}}
            <div class="sn-te-student-banner">
                <x-user-avatar
                    class="teacher-course-member-avatar"
                    :url="$member->user?->avatarUrl()"
                    :name="$studentName"
                />
                <div class="sn-te-student-banner-copy">
                    <strong>{{ $studentName }}</strong>
                    @if ($metricsLine !== '')
                        <span>{{ $metricsLine }}</span>
                    @endif
                </div>
                <span class="sn-te-eval-pill {{ $statusBadgeClass }}" id="snTeStatusPill">{{ $statusBadgeText }}</span>
            </div>

            {{-- Chế độ đã gửi (chỉ xem + nút Chỉnh sửa đánh giá · #673:70899 & #673:72706) --}}
            @if ($isSubmitted)
                <div class="sn-te-submitted-view" id="snTeSubmittedView" @if ($showFormInitially) hidden @endif>
                    <div class="sn-te-readonly-grid">
                        @foreach ($scoreFields as $field => $label)
                            @php $score = (int) ($evaluation->{$field} ?? 0); @endphp
                            <div class="sn-te-readonly-box">
                                <small>{{ $label }}</small>
                                <strong>
                                    @if ($score >= 1 && $score <= 5)
                                        {{ $score }} · {{ $scoreLabels[$score] ?? '' }}
                                    @else
                                        —
                                    @endif
                                </strong>
                            </div>
                        @endforeach
                    </div>

                    @if ($evaluation->hasComment())
                        <div class="course-eval-comment-readonly course-rich-content">{!! $evaluation->renderComment() !!}</div>
                    @else
                        <div class="course-eval-comment-readonly muted"><em>Chưa có nhận xét chi tiết.</em></div>
                    @endif

                    @if ($canEdit)
                        <div class="sn-te-submitted-foot">
                            <span class="sn-te-edit-rule-note">Quy tắc sửa sau khi gửi cần xác nhận</span>
                            <button type="button" class="sn-te-btn-outline" id="snTeStartEditBtn">Chỉnh sửa đánh giá</button>
                        </div>
                    @endif
                </div>
            @endif

            @if ($canEdit)
                <form
                    method="post"
                    action="{{ route('teacher.evaluations.save') }}"
                    class="course-eval-form"
                    id="snTeEvalForm"
                    @if (! $showFormInitially) hidden @endif
                    novalidate
                >
                    @csrf
                    <input type="hidden" name="course_id" value="{{ (int) $courseId }}">
                    <input type="hidden" name="user_id" value="{{ (int) $userId }}">
                    <input type="hidden" name="eval_week" value="{{ $evalWeek }}">
                    <input type="hidden" name="mode" id="snTeEvalMode" value="submit">

                    <div class="te-score-grid">
                        @foreach ($scoreFields as $field => $label)
                            <div class="te-field" data-te-score-field="{{ $field }}">
                                <label for="{{ $field }}">{{ $label }}</label>
                                <select id="{{ $field }}" name="{{ $field }}" data-te-score-select>
                                    <option value="">— Chọn —</option>
                                    @foreach ($scoreLabelsDesc as $score => $scoreLabel)
                                        <option value="{{ $score }}" @selected((int) $value($field) === (int) $score)>
                                            {{ $score }} · {{ $scoreLabel }}
                                        </option>
                                    @endforeach
                                </select>
                                <small class="sn-te-field-err" data-te-field-err @if (! $errors->has($field)) hidden @endif>
                                    {{ $errors->first($field) ?: 'Chọn mức 1–5' }}
                                </small>
                            </div>
                        @endforeach
                    </div>

                    <div class="te-field te-field-full">
                        <div class="sn-te-comment-label-row">
                            <label for="comment">Nhận xét chi tiết</label>
                            <span class="sn-te-char-count" id="snTeCharCount">{{ $initialCommentPlainLen }} ký tự</span>
                        </div>
                        <textarea class="js-course-eval-editor" id="comment" name="comment" rows="8" placeholder="Nhận xét về thái độ, tiến độ, điểm cần cải thiện trong tuần…">{{ $value('comment') }}</textarea>
                    </div>

                    <div class="sn-te-form-foot">
                        <span class="sn-te-dirty-state" id="snTeDirtyState">
                            {{ $isSubmitted ? 'Đang chỉnh sửa' : ($isDraft ? 'Đã lưu nháp' : 'Chưa lưu') }}
                        </span>

                        <div class="sn-te-form-btns">
                            @if ($isSubmitted)
                                <button type="button" class="sn-te-btn-outline" id="snTeCancelEditBtn">Hủy</button>
                                <button type="submit" class="sn-te-btn-primary" id="snTeSubmitBtn">Lưu thay đổi</button>
                            @else
                                <button type="button" class="sn-te-btn-outline" id="snTeDraftBtn">Lưu nháp</button>
                                <button type="submit" class="sn-te-btn-primary" id="snTeSubmitBtn">Gửi đánh giá</button>
                            @endif
                        </div>
                    </div>
                </form>
            @elseif (! $isSubmitted)
                <p class="muted">Chưa có đánh giá cho tuần này.</p>
            @endif
        </div>
    </article>
@endif
