@php
    use App\Models\CourseSessionReflection;

    $reviewPart = (string) ($part ?? 'header');
    $reviewSessionCode = trim((string) ($sessionDetail['session']['public_code'] ?? $selectedPublicCode ?? ''));
    $teacherReview = is_array($sessionDetail['teacherReview'] ?? null) ? $sessionDetail['teacherReview'] : null;
    $sessionShortLabel = trim((string) (
        $teacherReview['sessionShortLabel']
            ?? $sessionDetail['sessionShortLabel']
            ?? CourseSessionReflection::sessionShortLabel(
                (string) ($sessionDetail['session']['title'] ?? ''),
                (int) ($sessionDetail['session']['sort_order'] ?? 0)
            )
    ));
    $hasTeacherReview = $teacherReview !== null;
    $canGiveFeedback = array_key_exists('canGiveFeedback', is_array($sessionDetail ?? null) ? $sessionDetail : [])
        ? ! empty($sessionDetail['canGiveFeedback'])
        : ($hasTeacherReview || (($sessionDetail['session']['phase'] ?? '') === 'ended') || (($sessionDetail['session']['status'] ?? '') === 'completed'));
    $reviewRating = (int) ($teacherReview['rating'] ?? 0);
    $reviewRatingLabel = (string) ($teacherReview['ratingLabel'] ?? '');
    $reviewHighlights = is_array($teacherReview['highlights'] ?? null) ? $teacherReview['highlights'] : [];
    $reviewComment = trim((string) ($teacherReview['comment'] ?? ''));
    $reviewSubmittedAtLabel = (string) ($teacherReview['submittedAtLabel'] ?? '');
    $highlightOptions = CourseSessionReflection::HIGHLIGHT_OPTIONS;
@endphp

@if ($reviewSessionCode !== '' && $canGiveFeedback && $reviewPart === 'header')
    {{-- CTA Feedback giáo viên & Chip Đã feedback + Popover xem lại (#1799:8838, #1799:8839) --}}
    <div class="sn-review-widget" id="snReviewWidget" data-has-review="{{ $hasTeacherReview ? '1' : '0' }}">
        <button
            type="button"
            class="sn-review-trigger-btn"
            id="snReviewOpenBtn"
            @if ($hasTeacherReview) hidden @endif
        >
            <svg class="sn-review-trigger-star" width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M13.7309 3.50965L15.4909 7.02965C15.7309 7.51965 16.3709 7.98965 16.9109 8.07965L20.1009 8.60965C22.1409 8.94965 22.6209 10.4296 21.1509 11.8896L18.6709 14.3696C18.2509 14.7896 18.0209 15.5996 18.1509 16.1796L18.8609 19.2496C19.4209 21.6796 18.1309 22.6196 15.9809 21.3496L12.9909 19.5796C12.4509 19.2596 11.5609 19.2596 11.0109 19.5796L8.02089 21.3496C5.88089 22.6196 4.58089 21.6696 5.14089 19.2496L5.85089 16.1796C5.98089 15.5996 5.75089 14.7896 5.33089 14.3696L2.85089 11.8896C1.39089 10.4296 1.86089 8.94965 3.90089 8.60965L7.09089 8.07965C7.62089 7.98965 8.26089 7.51965 8.50089 7.02965L10.2609 3.50965C11.2209 1.59965 12.7809 1.59965 13.7309 3.50965Z" fill="#0D99FF" stroke="#0D99FF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span>Feedback</span>
        </button>

        <div
            class="sn-review-done-wrap"
            id="snReviewDoneWrap"
            @if (! $hasTeacherReview) hidden @endif
        >
            <button
                type="button"
                class="sn-review-done-chip"
                id="snReviewDoneChip"
                aria-expanded="false"
                aria-controls="snReviewPopover"
            >
                <svg class="sn-review-done-tick" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <path d="M9.99935 1.66699C5.40768 1.66699 1.66602 5.40866 1.66602 10.0003C1.66602 14.592 5.40768 18.3337 9.99935 18.3337C14.591 18.3337 18.3327 14.592 18.3327 10.0003C18.3327 5.40866 14.591 1.66699 9.99935 1.66699ZM13.9827 8.08366L9.25768 12.8087C9.14102 12.9253 8.98268 12.992 8.81602 12.992C8.64935 12.992 8.49102 12.9253 8.37435 12.8087L6.01602 10.4503C5.77435 10.2087 5.77435 9.80866 6.01602 9.56699C6.25768 9.32533 6.65768 9.32533 6.89935 9.56699L8.81602 11.4837L13.0993 7.20033C13.341 6.95866 13.741 6.95866 13.9827 7.20033C14.2243 7.44199 14.2243 7.83366 13.9827 8.08366Z" fill="#10B266"/>
                </svg>
                <span class="sn-review-done-label">Đã feedback</span>
                <span class="sn-review-done-stars" id="snReviewDoneStars" aria-label="{{ $reviewRating }}/5 sao">
                    @for ($s = 1; $s <= 5; $s++)
                        <svg class="sn-review-mini-star{{ $s <= $reviewRating ? ' is-filled' : '' }}" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                            <path d="M10.2596 3.47287L11.1996 5.35287C11.3263 5.61287 11.6663 5.85953 11.953 5.91287L13.653 6.19287C14.7396 6.37287 14.993 7.15953 14.213 7.9462L12.8863 9.27287C12.6663 9.49287 12.5396 9.9262 12.613 10.2395L12.993 11.8795C13.293 13.1729 12.5996 13.6795 11.4596 12.9995L9.8663 12.0529C9.57964 11.8795 9.09964 11.8795 8.81297 12.0529L7.21964 12.9995C6.07964 13.6729 5.3863 13.1729 5.6863 11.8795L6.0663 10.2395C6.1263 9.91953 5.99964 9.4862 5.77964 9.2662L4.45297 7.93953C3.67297 7.15953 3.9263 6.37287 5.01297 6.1862L6.71297 5.9062C6.99964 5.85953 7.33964 5.6062 7.4663 5.3462L8.4063 3.4662C8.91964 2.45287 9.7463 2.45287 10.2596 3.47287Z" fill="currentColor"/>
                        </svg>
                    @endfor
                </span>
            </button>

            <div class="sn-review-popover" id="snReviewPopover" role="region" aria-label="Feedback của bạn">
                <div class="sn-m-sheet-handle" aria-hidden="true"><span></span></div>
                <p class="sn-review-popover-title" id="snReviewPopoverTitle">Feedback của bạn · {{ $sessionShortLabel }}</p>

                <div class="sn-review-popover-rating">
                    <span class="sn-review-popover-stars" id="snReviewPopoverStars" aria-label="{{ $reviewRating }}/5 sao">
                        @for ($s = 1; $s <= 5; $s++)
                            <svg class="sn-review-mini-star{{ $s <= $reviewRating ? ' is-filled' : '' }}" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                                <path d="M10.2596 3.47287L11.1996 5.35287C11.3263 5.61287 11.6663 5.85953 11.953 5.91287L13.653 6.19287C14.7396 6.37287 14.993 7.15953 14.213 7.9462L12.8863 9.27287C12.6663 9.49287 12.5396 9.9262 12.613 10.2395L12.993 11.8795C13.293 13.1729 12.5996 13.6795 11.4596 12.9995L9.8663 12.0529C9.57964 11.8795 9.09964 11.8795 8.81297 12.0529L7.21964 12.9995C6.07964 13.6729 5.3863 13.1729 5.6863 11.8795L6.0663 10.2395C6.1263 9.91953 5.99964 9.4862 5.77964 9.2662L4.45297 7.93953C3.67297 7.15953 3.9263 6.37287 5.01297 6.1862L6.71297 5.9062C6.99964 5.85953 7.33964 5.6062 7.4663 5.3462L8.4063 3.4662C8.91964 2.45287 9.7463 2.45287 10.2596 3.47287Z" fill="currentColor"/>
                            </svg>
                        @endfor
                    </span>
                    <span class="sn-review-popover-rating-label" id="snReviewPopoverRatingLabel">{{ $reviewRatingLabel }}</span>
                </div>

                <div
                    class="sn-review-popover-highlights"
                    id="snReviewPopoverHighlights"
                    @if ($reviewHighlights === []) hidden @endif
                >
                    @foreach ($reviewHighlights as $tag)
                        <span class="sn-review-popover-pill">{{ $tag }}</span>
                    @endforeach
                </div>

                <p
                    class="sn-review-popover-comment"
                    id="snReviewPopoverComment"
                    @if ($reviewComment === '') hidden @endif
                >@if ($reviewComment !== '')“{{ $reviewComment }}”@endif</p>

                <p class="sn-review-popover-time" id="snReviewPopoverTime">{{ $reviewSubmittedAtLabel }}</p>
                <button type="button" class="sn-m-btn-3d sn-m-btn-3d--white-blue sn-m-review-popover-close" data-sn-close-review-popover>Đóng</button>
            </div>
        </div>
    </div>
@elseif ($reviewSessionCode !== '' && $canGiveFeedback && $reviewPart === 'modal')
    {{-- Modal Feedback giáo viên chuẩn Figma (#1799:8780 — Trống & Đã điền) --}}
    <div
        class="sn-review-modal-backdrop"
        id="snReviewModalBackdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="snReviewModalTitle"
        hidden
    >
        <form
            class="sn-review-modal-dialog"
            id="snReviewForm"
            method="POST"
            action="{{ route('student.session.review.store', ['code' => $reviewSessionCode]) }}"
            data-session-short-label="{{ $sessionShortLabel }}"
            data-rating-labels='@json(CourseSessionReflection::RATING_LABELS)'
            novalidate
        >
            @csrf
            <input type="hidden" name="rating" id="snReviewRatingInput" value="0">
            <div class="sn-m-sheet-handle" aria-hidden="true"><span></span></div>

            <div class="sn-review-modal-head">
                <h2 class="sn-review-modal-title" id="snReviewModalTitle">Feedback</h2>
                <button type="button" class="sn-review-modal-close" id="snReviewModalCloseBtn" aria-label="Đóng">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 22C17.5 22 22 17.5 22 12C22 6.5 17.5 2 12 2C6.5 2 2 6.5 2 12C2 17.5 6.5 22 12 22Z" stroke="#292D32" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M9.16992 14.8299L14.8299 9.16992" stroke="#292D32" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M14.8299 14.8299L9.16992 9.16992" stroke="#292D32" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </div>

            <div class="sn-review-field">
                <span class="sn-review-label">Bạn thấy buổi học này thế nào? *</span>
                <div class="sn-review-stars-row">
                    <div class="sn-review-stars-group" id="snReviewStarsGroup" role="radiogroup" aria-label="Mức độ hài lòng">
                        @for ($i = 1; $i <= 5; $i++)
                            <button
                                type="button"
                                class="sn-review-star-btn"
                                data-star-value="{{ $i }}"
                                role="radio"
                                aria-checked="false"
                                aria-label="{{ $i }} sao"
                            >
                                <svg class="sn-review-star-svg" width="36" height="36" viewBox="0 0 36 36" fill="none" aria-hidden="true">
                                    <path class="sn-review-star-path" d="M23.0849 7.815L25.1999 12.045C25.4849 12.63 26.2499 13.185 26.8949 13.305L30.7199 13.935C33.1649 14.34 33.7349 16.11 31.9799 17.88L28.9949 20.865C28.4999 21.36 28.2149 22.335 28.3799 23.04L29.2349 26.73C29.9099 29.64 28.3499 30.78 25.7849 29.25L22.1999 27.12C21.5549 26.73 20.4749 26.73 19.8299 27.12L16.2449 29.25C13.6799 30.765 12.1199 29.64 12.7949 26.73L13.6499 23.04C13.8149 22.35 13.5299 21.375 13.0349 20.865L10.0499 17.88C8.29494 16.125 8.86494 14.355 11.3099 13.935L15.1349 13.305C15.7799 13.2 16.5449 12.63 16.8299 12.045L18.9449 7.815C20.0699 5.52 21.9299 5.52 23.0849 7.815Z" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                        @endfor
                    </div>
                    <span class="sn-review-rating-caption" id="snReviewRatingCaption">Chọn số sao</span>
                </div>
            </div>

            <div class="sn-review-field">
                <span class="sn-review-label">Điểm nổi bật · chọn nhiều</span>
                <div class="sn-review-chips" id="snReviewChipsGroup">
                    @foreach ($highlightOptions as $option)
                        <button
                            type="button"
                            class="sn-review-chip"
                            data-highlight="{{ $option }}"
                            aria-pressed="false"
                        >{{ $option }}</button>
                    @endforeach
                </div>
            </div>

            <div class="sn-review-field">
                <textarea
                    class="sn-review-textarea"
                    id="snReviewCommentInput"
                    name="comment"
                    maxlength="1000"
                    placeholder="Chia sẻ điều bạn mong muốn cải thiện"
                    aria-label="Góp ý thêm (không bắt buộc)"
                ></textarea>
            </div>

            <p class="sn-review-error" id="snReviewError" role="alert" hidden></p>

            <p class="sn-review-helper">Feedback chỉ gửi tới giáo viên và trung tâm · mỗi buổi feedback 1 lần.</p>

            <div class="sn-review-modal-actions">
                <button type="button" class="sn-review-btn sn-review-btn--secondary" id="snReviewCancelBtn">Để sau</button>
                <button type="submit" class="sn-review-btn sn-review-btn--primary" id="snReviewSubmitBtn" disabled>Gửi feedback</button>
            </div>
        </form>
    </div>
@endif
