@php
    $course = $course ?? null;
    $readonly = ! empty($readonly);
    $lockProgram = ! empty($lockProgram);
    $selectedDays = collect($selectedDays ?? [])->map(static fn ($d) => (int) $d);
    $startDate = old('schedule_start_date', $course?->schedule_start_date?->format('Y-m-d'));
    $startTime = old('default_start_time', $scheduleService->formatTimeForInput($course?->default_start_time));
    $endTime = old('default_end_time', $scheduleService->formatTimeForInput($course?->default_end_time));
    $programId = (int) old('program_id', $course?->program_id ?? 0);
    $teacherId = (int) old('teacher_id', $course?->teacher_id ?? 0);
    $dis = $readonly ? 'disabled' : '';
    $infoMode = $course && $readonly;
@endphp
<div class="ac-grid-2">
    <div class="ac-field @error('teacher_id') has-error @enderror" data-ac-field="teacher_id">
        <label class="ac-label">Giáo viên đứng lớp <span class="ac-req">*</span></label>
        <select name="teacher_id" class="ac-input" data-ac-required="Chọn giáo viên đứng lớp" data-ac-editable {{ $dis }}>
            <option value="">Chọn giáo viên</option>
            @foreach ($teachers as $teacher)
                <option value="{{ $teacher->id }}" @selected($teacherId === (int) $teacher->id)>{{ $teacher->name }}</option>
            @endforeach
        </select>
        <p class="ac-field-error" @unless($errors->has('teacher_id')) hidden @endunless>{{ $errors->first('teacher_id') ?: 'Chọn giáo viên đứng lớp' }}</p>
    </div>
    <div class="ac-field @error('program_id') has-error @enderror">
        <label class="ac-label">Chương trình học</label>
        @if ($lockProgram || $infoMode)
            <input type="hidden" name="program_id" value="{{ $programId ?: '' }}">
            <select class="ac-input" disabled>
                @if (!$programId)
                    <option selected>— Không chọn —</option>
                @endif
                @foreach ($programs as $program)
                    @if ($programId === (int) $program->id)
                        <option selected>{{ $program->title }} · {{ (int) ($program->sessions_count ?? 0) }} buổi</option>
                    @endif
                @endforeach
            </select>
        @else
            <select name="program_id" class="ac-input" data-ac-editable {{ $dis }}>
                <option value="">— Không chọn —</option>
                @foreach ($programs as $program)
                    <option value="{{ $program->id }}" @selected($programId === (int) $program->id)>{{ $program->title }} · {{ (int) ($program->sessions_count ?? 0) }} buổi</option>
                @endforeach
            </select>
        @endif
        @error('program_id')<p class="ac-field-error">{{ $message }}</p>@enderror
    </div>
</div>

<div class="ac-field @error('title') has-error @enderror" data-ac-field="title">
    <label class="ac-label">Tên khóa học <span class="ac-req">*</span></label>
    <input type="text" name="title" class="ac-input" maxlength="255" value="{{ old('title', $course?->title) }}" placeholder="VD: Sơ cấp 1 · Tối 2-4-6" data-ac-required="Nhập tên khóa học" data-ac-label="Tên khóa học" data-ac-editable {{ $dis }}>
    <p class="ac-field-error" @unless($errors->has('title')) hidden @endunless>{{ $errors->first('title') ?: 'Nhập tên khóa học' }}</p>
</div>

<div class="ac-field">
    <label class="ac-label">Mô tả</label>
    <textarea name="description" class="ac-input" rows="3" placeholder="Nhập nội dung" data-ac-editable {{ $dis }}>{{ old('description', $course?->description) }}</textarea>
</div>

@if ($course)
    <div class="ac-grid-2">
        <div class="ac-field">
            <label class="ac-label">Mã khóa</label>
            <input type="text" class="ac-input" value="{{ $course->publicCode() }}" readonly disabled>
        </div>
        <div class="ac-field">
            <label class="ac-label">Trạng thái</label>
            <input type="text" class="ac-input" value="{{ $course->lifecycleLabel() }}" readonly disabled>
        </div>
    </div>
    @isset($courseStats)
        <p class="ac-subtitle">Đã học {{ $courseStats['learned_count'] }}/{{ $courseStats['total_sessions'] }} buổi · Khai giảng {{ $courseStats['start_date_label'] }} · Kết thúc dự kiến {{ $courseStats['end_date_label'] }}</p>
    @endisset
    @if ($lockProgram)
        <div class="ac-info-note" data-ac-edit-only hidden>Chương trình không đổi được khi khóa đã học. Muốn đổi chương trình, hãy tạo khóa mới và chuyển học viên sang.</div>
    @endif
@endif

<div class="ac-divider"></div>
<div style="display:flex;flex-direction:column;gap:4px">
    <h3 class="ac-section-title">Lịch học mặc định</h3>
    <p class="ac-subtitle" style="font-size:13px">Dùng để xếp ngày cho các buổi sau khi gắn chương trình. Có thể chỉnh từng buổi ở tab Lịch học. Giờ theo định dạng 24 giờ.</p>
</div>

<div class="ac-grid-3">
    <div class="ac-field" data-ac-field="schedule_start_date">
        <label class="ac-label">Ngày bắt đầu <span class="ac-req">*</span></label>
        @if ($infoMode && $startDate)
            <input type="hidden" name="schedule_start_date" value="{{ $startDate }}">
            <input type="date" class="ac-input" value="{{ $startDate }}" disabled>
        @else
            <input type="date" name="schedule_start_date" class="ac-input" value="{{ $startDate }}" data-ac-required="Chọn ngày bắt đầu" data-ac-label="Ngày bắt đầu" data-ac-editable {{ $dis }}>
        @endif
        <p class="ac-field-error" hidden>Chọn ngày bắt đầu</p>
    </div>
    <div class="ac-field @error('default_start_time') has-error @enderror" data-ac-field="default_start_time">
        <label class="ac-label">Giờ bắt đầu <span class="ac-req">*</span></label>
        <input type="text" name="default_start_time" class="ac-input" value="{{ $startTime }}" placeholder="19:30" inputmode="numeric" maxlength="5" data-ac-time data-ac-required="Nhập giờ bắt đầu (24h)" data-ac-label="Giờ bắt đầu" data-ac-editable {{ $dis }}>
        <p class="ac-field-error" @unless($errors->has('default_start_time')) hidden @endunless>{{ $errors->first('default_start_time') ?: 'Nhập giờ bắt đầu (24h)' }}</p>
    </div>
    <div class="ac-field @error('default_end_time') has-error @enderror" data-ac-field="default_end_time">
        <label class="ac-label">Giờ kết thúc <span class="ac-req">*</span></label>
        <input type="text" name="default_end_time" class="ac-input" value="{{ $endTime }}" placeholder="21:30" inputmode="numeric" maxlength="5" data-ac-time data-ac-after="default_start_time" data-ac-required="Nhập giờ kết thúc (24h)" data-ac-label="Giờ kết thúc" data-ac-editable {{ $dis }}>
        <p class="ac-field-error" @unless($errors->has('default_end_time')) hidden @endunless>{{ $errors->first('default_end_time') ?: 'Nhập giờ kết thúc (24h)' }}</p>
    </div>
</div>

<div class="ac-field" data-ac-field="weekly_days" data-ac-days-required="Chọn ít nhất 1 ngày học">
    <label class="ac-label">Ngày học trong tuần <span class="ac-req">*</span></label>
    <div class="ac-days-row">
        @foreach ($weekdayOptions as $key => $label)
            <label class="ac-day-chip">
                <input type="checkbox" name="weekly_days[]" value="{{ $key }}" @checked($selectedDays->contains((int) $key)) data-ac-editable {{ $dis }}>
                {{ $label }}
            </label>
        @endforeach
    </div>
    <p class="ac-field-error" hidden>Chọn ít nhất 1 ngày học</p>
</div>

@if ($course && isset($courseStats) && $courseStats['next_session_no'])
    <div class="ac-info-note" data-ac-edit-only hidden>Áp dụng từ Buổi {{ $courseStats['next_session_no'] }}{{ $courseStats['next_session_label'] ? ' ('.$courseStats['next_session_label'].')' : '' }}. Các buổi đã học giữ nguyên, học viên và giáo viên được thông báo lịch mới.</div>
@endif
