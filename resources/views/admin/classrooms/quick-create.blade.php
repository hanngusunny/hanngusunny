@extends('layouts.app', ['active' => 'classroom'])

@section('title', 'Mở phòng họp nhanh')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-classrooms.css') }}?v={{ @filemtime(public_path('assets/css/admin-classrooms.css')) ?: 7 }}">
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
                        ->filter(function ($field) use ($errors) {
                            if (! $errors->has($field)) {
                                return false;
                            }
                            if ($field === 'course_id') {
                                return old('course_id', '') === '';
                            }

                            return old($field, '') === ''
                                && old($field.'_date', '') === ''
                                && old($field.'_time', '') === '';
                        })->count();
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
                            <div class="cr-quick-field">
                                <label for="quick-start-date">Thời gian bắt đầu <em>*</em></label>
                                @include('admin.classrooms._datetime-24h', [
                                    'name' => 'scheduled_start',
                                    'idPrefix' => 'quick-start',
                                    'value' => null,
                                    'required' => true,
                                    'hasError' => $errors->has('scheduled_start'),
                                    'errorId' => 'quick-start-error',
                                    'dateAria' => 'Ngày bắt đầu',
                                    'timeAria' => 'Giờ bắt đầu (24 giờ)',
                                    'timePlaceholder' => '19:30',
                                ])
                                @error('scheduled_start')<small class="is-error" id="quick-start-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="cr-quick-field">
                                <label for="quick-end-date">Thời gian kết thúc <em>*</em></label>
                                @include('admin.classrooms._datetime-24h', [
                                    'name' => 'scheduled_end',
                                    'idPrefix' => 'quick-end',
                                    'value' => null,
                                    'required' => true,
                                    'hasError' => $errors->has('scheduled_end'),
                                    'errorId' => 'quick-end-error',
                                    'dateAria' => 'Ngày kết thúc',
                                    'timeAria' => 'Giờ kết thúc (24 giờ)',
                                    'timePlaceholder' => '21:30',
                                ])
                                @error('scheduled_end')<small class="is-error" id="quick-end-error">{{ $message }}</small>@enderror
                            </div>
                        </div>
                        <p class="cr-date-hint">Chọn ngày và nhập giờ theo định dạng 24 giờ (00:00 – 23:59), ví dụ 19:30 · 17/11/2026</p>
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
    <script src="{{ asset('assets/js/admin-classrooms.js') }}?v={{ @filemtime(public_path('assets/js/admin-classrooms.js')) ?: 4 }}"></script>
@endpush
