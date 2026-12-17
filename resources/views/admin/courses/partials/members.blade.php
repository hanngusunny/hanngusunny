@php
    $code = $course->publicCode();
    $rows = collect();
    $historyMap = [];
    foreach ($activeMembers->concat($pastMembers) as $m) {
        $uid = (int) $m->user_id;
        $others = ($otherMembershipsByUser[$uid] ?? collect())->filter(fn ($o) => (int) $o->course_id !== (int) $course->id);
        $joined = $m->joined_at;
        $status = 'Đang học'; $tone = 'success'; $note = '—'; $isActive = $m->isActive();
        if ($isActive) {
            $prev = $others->filter(fn ($o) => $o->status !== \App\Models\CourseMember::STATUS_ACTIVE && (! $joined || ! $o->joined_at || $o->joined_at <= $joined))->last();
            if ($prev && $prev->course) {
                $status = 'Chuyển đến từ '.$prev->course->publicCode(); $tone = 'info';
                $note = 'Học tập trước đó lưu ở '.$prev->course->publicCode();
            }
        } elseif ($m->status === \App\Models\CourseMember::STATUS_COMPLETED) {
            $status = 'Đã hoàn thành'; $tone = 'neutral';
        } else {
            $next = $others->filter(fn ($o) => ! $joined || ! $o->joined_at || $o->joined_at >= $joined)->first();
            if ($next && $next->course) {
                $status = 'Đã chuyển sang '.$next->course->publicCode(); $tone = 'neutral';
                $note = 'Dữ liệu tại '.$code.' vẫn được lưu';
            } else {
                $status = 'Đã rời khóa'; $tone = 'neutral';
            }
        }
        $historyMap[$uid] = ($otherMembershipsByUser[$uid] ?? collect())->map(fn ($o) => [
            'code' => $o->course?->publicCode() ?? '—',
            'title' => (string) ($o->course?->title ?? ''),
            'joined' => $o->joined_at?->format('d/m/Y') ?? '—',
            'left' => ($o->completed_at ?? $o->left_at)?->format('d/m/Y'),
            'status' => $o->statusLabel(),
        ])->values()->all();
        $rows->push(compact('m', 'status', 'tone', 'note', 'isActive'));
    }
    $transferData = $transferCourses->map(fn ($c) => [
        'id' => (int) $c->id,
        'code' => $c->publicCode(),
        'title' => (string) $c->title,
        'program' => (string) ($c->program?->title ?? ''),
        'status' => $c->lifecycleLabel(),
        'phase' => $c->lifecyclePhase(),
    ])->filter(fn ($c) => in_array($c['phase'], ['learning', 'upcoming'], true))->values();
@endphp

<div id="acMembers" class="ac-tab-panel"
    data-search-url="{{ route('admin.courses.members.search', $course->id) }}">
    <div class="ac-toolbar">
        <label class="ac-search-box">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" class="ac-search-input" id="acMemberFilter" placeholder="Tìm học sinh trong khóa…" autocomplete="off">
        </label>
        <button type="button" class="ac-btn ac-btn-primary ac-btn--lg" data-ac-modal-open="acAddMemberModal">Thêm học sinh</button>
    </div>

    @if ($rows->isEmpty())
        <div class="ac-empty">
            <span class="ac-empty-ico"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></span>
            <strong>Lớp chưa có học sinh</strong>
            <p>Bấm "Thêm học sinh" để thêm học viên vào khóa.</p>
        </div>
    @else
        <div class="ac-table-wrap">
            <table class="ac-table">
                <thead>
                    <tr><th>Học sinh</th><th>Ngày vào khóa</th><th>Trạng thái trong khóa</th><th>Ghi chú</th><th style="text-align:right"></th></tr>
                </thead>
                <tbody>
                    @foreach ($rows as $r)
                        @php $m = $r['m']; $u = $m->user; @endphp
                        <tr data-ac-member-row data-search="{{ mb_strtolower(($u?->name ?? '').' '.($u?->student_code ?? '')) }}">
                            <td>
                                <div class="ac-cell-primary">
                                    <strong>{{ $u?->name ?? '—' }}</strong>
                                    <span class="ac-cell-code">{{ $u?->student_code ?: ($u?->username ?? '') }}</span>
                                </div>
                            </td>
                            <td>{{ $m->joined_at?->format('d/m/Y') ?? '—' }}</td>
                            <td><span class="ac-pill ac-pill--{{ $r['tone'] }}">{{ $r['status'] }}</span></td>
                            <td class="ac-cell-code">{{ $r['note'] }}</td>
                            <td>
                                <div class="ac-row-actions">
                                    @if ($r['isActive'])
                                        <button type="button" class="ac-btn ac-btn-outline ac-btn-outline--blue ac-btn--sm" data-ac-transfer
                                            data-name="{{ $u?->name }}"
                                            data-action="{{ route('admin.courses.members.transfer', [$course->id, $m->user_id]) }}">Chuyển khóa</button>
                                    @else
                                        <button type="button" class="ac-btn ac-btn-outline ac-btn-outline--blue ac-btn--sm" data-ac-history data-name="{{ $u?->name }}" data-uid="{{ (int) $m->user_id }}">Lịch sử khóa</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="ac-empty" id="acMemberNoMatch" hidden>
            <strong>Không tìm thấy học sinh</strong>
            <p>Thử tìm theo tên hoặc mã học sinh.</p>
        </div>
    @endif
</div>

{{-- Thêm học sinh --}}
<div class="ac-overlay" id="acAddMemberModal" hidden>
    <div class="ac-backdrop" data-ac-close></div>
    <form class="ac-modal" method="post" action="{{ route('admin.courses.members.store', $course->id) }}" id="acAddMemberForm">
        @csrf
        <h3 class="ac-modal-title">Thêm học sinh vào {{ $code }}</h3>
        <input type="hidden" name="student_id" value="">
        <div class="ac-field">
            <label class="ac-label">Tìm học sinh</label>
            <input type="search" class="ac-input" data-ac-member-q placeholder="Tên, mã SN, SĐT…" autocomplete="off">
        </div>
        <div class="ac-course-picker-results" data-ac-member-results></div>
        <div class="ac-modal-actions">
            <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Hủy</button>
            <button type="submit" class="ac-btn ac-btn-primary" disabled data-ac-member-submit>Thêm vào khóa</button>
        </div>
    </form>
</div>

{{-- D02/D05 Chuyển khóa (Figma #1673:122796 & #1721:960) --}}
<div class="ac-overlay" id="acTransferModal" hidden>
    <div class="ac-backdrop" data-ac-close></div>
    <form class="ac-modal" method="post" id="acTransferForm" style="width:min(520px,100%);overflow:visible">
        @csrf
        <h3 class="ac-modal-title">Chuyển khóa cho <span data-fill="name"></span></h3>
        <input type="hidden" name="target_course_id" value="">
        <div class="ac-transfer-pair">
            <div class="ac-transfer-box"><small>Khóa hiện tại</small><strong>{{ $code }} · {{ $course->program?->title ?: $course->title }}</strong></div>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#63758D" stroke-width="1.8" style="flex-shrink:0"><circle cx="12" cy="12" r="9.5"/><path d="M10.5 8.5 14 12l-3.5 3.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <div class="ac-transfer-box ac-transfer-box--target"><small>Khóa chuyển đến</small><strong data-ac-target-label>Chưa chọn</strong></div>
        </div>
        <div class="ac-field">
            <label class="ac-label" style="font-size:14px;font-weight:700;color:#313B47">Tìm khóa chuyển đến</label>
            <div class="ac-search-box" style="height:44px;min-height:44px">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" class="ac-search-input" data-ac-course-q placeholder="Tìm tên lớp hoặc mã khóa…" autocomplete="off">
            </div>
            <div class="ac-course-picker-results" data-ac-course-results data-courses='@json($transferData)' hidden></div>
        </div>
        <div class="ac-field">
            <label class="ac-label" style="font-size:14px;font-weight:700;color:#313B47">Ngày chuyển</label>
            <input type="date" class="ac-input" style="height:44px" value="{{ now()->format('Y-m-d') }}">
        </div>
        <div class="ac-info-note">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A5A00" stroke-width="2" style="flex-shrink:0;margin-top:1px"><circle cx="12" cy="12" r="9.5"/><path d="M12 16v-4M12 8h.01" stroke-linecap="round"/></svg>
            <span>Điểm danh, bài tập, bài thi và đánh giá tại {{ $code }} vẫn được lưu theo khóa này. Ở khóa mới, học sinh bắt đầu với dữ liệu của khóa mới.</span>
        </div>
        <div class="ac-modal-actions">
            <button type="button" class="ac-btn ac-btn-outline ac-btn-outline--blue ac-btn--lg" data-ac-close>Hủy</button>
            <button type="submit" class="ac-btn ac-btn-primary ac-btn--lg" disabled data-ac-transfer-submit>Xác nhận chuyển</button>
        </div>
    </form>
</div>

{{-- Lịch sử khóa --}}
<div class="ac-overlay" id="acHistoryModal" hidden>
    <div class="ac-backdrop" data-ac-close></div>
    <div class="ac-modal">
        <h3 class="ac-modal-title">Lịch sử khóa · <span data-fill="name"></span></h3>
        <div class="ac-change-list" data-ac-history-list></div>
        <div class="ac-modal-actions">
            <button type="button" class="ac-btn ac-btn-outline" data-ac-close>Đóng</button>
        </div>
    </div>
</div>
<script type="application/json" id="acHistoryData">@json($historyMap)</script>
