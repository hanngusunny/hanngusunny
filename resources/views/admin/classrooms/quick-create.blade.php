@extends('layouts.app', ['active' => 'classroom'])

@section('title', 'Mở phòng họp nhanh')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-classrooms.css') }}?v=5">
@endpush

@section('content')
<div class="op-stack cr-page cr-quick-page">
    <section class="cr-admin-surface cr-quick-surface">
        <form method="post" action="{{ route('admin.classrooms.quick-store') }}" data-quick-room-form novalidate>
            @csrf
            <header class="cr-quick-heading">
                <a href="{{ route('admin.classrooms.index', ['tab' => 'manage']) }}" class="cr-back" aria-label="Quay lại danh sách phòng"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i></a>
                <div><h1>Mở phòng họp nhanh</h1><p>Dùng khi lớp cần họp gấp hoặc link phòng của buổi bị lỗi. Giáo viên và học viên lấy tự động theo lớp.</p></div>
            </header>

            @if ($errors->any())
                @php
                    $missingRequiredCount = collect(['course_id', 'scheduled_start', 'scheduled_end'])
                        ->filter(fn ($field) => $errors->has($field) && old($field, '') === '')->count();
                @endphp
                <div class="cr-errors" role="alert" tabindex="-1">@if($missingRequiredCount > 0)Còn {{ $missingRequiredCount }} trường bắt buộc chưa điền. @else Thông tin chưa hợp lệ. @endif Kiểm tra các ô được đánh dấu đỏ.</div>
            @endif

            <div class="cr-quick-layout">
                <div class="cr-quick-main">
                    <section class="cr-quick-section">
                        <h2><span><img src="{{ asset('assets/images/classroom-figma/info.svg') }}" alt=""></span>Thông tin buổi họp</h2>
                        <label class="cr-quick-field" for="quick-course">
                            <span>Lớp học <em>*</em></span>
                            <select id="quick-course" name="course_id" required class="{{ $errors->has('course_id') ? 'is-invalid' : '' }}" @if($errors->has('course_id')) aria-invalid="true" aria-describedby="quick-course-error" @endif data-course-select>
                                <option value="">Chọn lớp</option>
                                @foreach ($courses as $course)
                                    <option value="{{ $course->id }}" data-teacher="{{ $course->teacher?->name ?: $course->teacher?->full_name ?: '—' }}" data-members="{{ (int) $course->active_members_count }}" @selected((string) old('course_id') === (string) $course->id)>{{ $course->publicCode() }} · {{ $course->title }}</option>
                                @endforeach
                            </select>
                            @error('course_id')<small class="is-error" id="quick-course-error">{{ $message }}</small>@enderror
                            <small data-course-summary role="status" aria-live="polite" hidden></small>
                        </label>
                        <label class="cr-quick-field" for="quick-description"><span>Mô tả</span>
                            <textarea id="quick-description" name="description" rows="3" placeholder="Nội dung buổi họp (không bắt buộc)">{{ old('description') }}</textarea>
                        </label>
                        @if ($courses->isEmpty())
                            <p class="cr-no-courses">Chưa có lớp đang hoạt động để mở phòng nhanh. Hãy tạo hoặc kích hoạt lớp trong mục Khóa học.</p>
                        @endif
                    </section>

                    <section class="cr-quick-section">
                        <h2><span><img src="{{ asset('assets/images/classroom-figma/form-calendar.svg') }}" alt=""></span>Thời gian</h2>
                        <div class="cr-time-grid">
                            <label class="cr-quick-field" for="quick-start">
                                <span>Thời gian bắt đầu <em>*</em></span>
                                <input id="quick-start" type="datetime-local" name="scheduled_start" value="{{ old('scheduled_start') }}" placeholder="Chọn ngày, giờ" required class="{{ $errors->has('scheduled_start') ? 'is-invalid' : '' }}" @if($errors->has('scheduled_start')) aria-invalid="true" aria-describedby="quick-start-error" @endif>
                                @error('scheduled_start')<small class="is-error" id="quick-start-error">{{ $message }}</small>@enderror
                            </label>
                            <label class="cr-quick-field" for="quick-end">
                                <span>Thời gian kết thúc <em>*</em></span>
                                <input id="quick-end" type="datetime-local" name="scheduled_end" value="{{ old('scheduled_end') }}" placeholder="Chọn ngày, giờ" required class="{{ $errors->has('scheduled_end') ? 'is-invalid' : '' }}" @if($errors->has('scheduled_end')) aria-invalid="true" aria-describedby="quick-end-error" @endif>
                                @error('scheduled_end')<small class="is-error" id="quick-end-error">{{ $message }}</small>@enderror
                            </label>
                        </div>
                        <p class="cr-date-hint">Định dạng 24 giờ, ví dụ 19:30 · 17/11/2026</p>
                    </section>
                </div>

                <aside class="cr-quick-tip">
                    <h2><span><img src="{{ asset('assets/images/classroom-figma/lamp.svg') }}" alt=""></span>Gợi ý thiết lập</h2>
                    <ul>
                        <li><img src="{{ asset('assets/images/classroom-figma/tick.svg') }}" alt="">Giáo viên và học viên được lấy tự động theo lớp đã chọn.</li>
                        <li><img src="{{ asset('assets/images/classroom-figma/tick.svg') }}" alt="">Buổi bù chính thức: vào Khóa học → Thêm buổi bù.</li>
                        <li><img src="{{ asset('assets/images/classroom-figma/tick.svg') }}" alt="">Phòng tự đóng khi hết giờ đã đặt.</li>
                    </ul>
                </aside>
            </div>

            <div class="cr-quick-actions">
                <a href="{{ route('admin.classrooms.index', ['tab' => 'manage']) }}" class="cr-dialog-cancel">Hủy</a>
                <button type="submit" class="cr-quick-submit" @disabled($courses->isEmpty())>Mở phòng</button>
            </div>
        </form>
    </section>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/admin-classrooms.js') }}?v=3"></script>
@endpush
