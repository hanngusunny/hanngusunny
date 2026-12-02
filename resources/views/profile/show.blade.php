@extends('layouts.app', ['active' => 'profile'])

@section('title', 'Hồ sơ cá nhân')

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/profile.css') }}?v=5">
@endpush

@section('content')
@php
    $errors = $errors ?? new \Illuminate\Support\ViewErrorBag();
    $avatarUrl = $user?->avatarUrl();
    $isEditing = $errors->any();
    $generalErrors = collect($errors->getMessages())
        ->except(['full_name', 'email', 'phone', 'avatar'])
        ->flatten()
        ->all();
@endphp

<div class="sn-profile-wrapper">
    @if ($generalErrors !== [])
        <div class="sn-profile-alert" role="alert">
            <div class="sn-profile-alert-icon"><i class="fa-solid fa-circle-exclamation"></i></div>
            <div class="sn-profile-alert-content">
                @foreach ($generalErrors as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Khung trắng tổng thể theo Figma Node #427:44365 --}}
    <div class="sn-profile-card">
        {{-- Tiêu đề trang --}}
        <div class="sn-profile-head">
            <h1 class="sn-profile-title">Hồ sơ cá nhân</h1>
        </div>

        {{-- Container xám nhạt #F4F5F7 bo góc 20px chứa 2 cột --}}
        <form
            method="post"
            action="{{ route('profile.update') }}"
            enctype="multipart/form-data"
            class="sn-profile-container{{ $isEditing ? ' is-editing' : '' }}"
            id="profileForm"
            data-profile-editing="{{ $isEditing ? '1' : '0' }}"
            data-initial-avatar="{{ $avatarUrl ?? '' }}"
            novalidate
        >
            @csrf

            <div class="sn-profile-grid">
                {{-- Cột trái (width: 280px) --}}
                <div class="sn-profile-col-left">
                    {{-- Card Avatar (Figma Node #511:31802) --}}
                    <div class="sn-avatar-card">
                        <div class="sn-avatar-box">
                            <div class="sn-avatar-circle" data-user-avatar>
                                <span class="sn-avatar-fallback" data-avatar-fallback @if ($avatarUrl) hidden @endif>{{ $user?->initials }}</span>
                                <img
                                    id="avatarPreview"
                                    @if ($avatarUrl) src="{{ $avatarUrl }}" @endif
                                    alt="Ảnh đại diện của {{ $user?->name }}"
                                    @if (! $avatarUrl) hidden @endif
                                    data-user-avatar-img
                                >
                            </div>
                        </div>

                        <div class="sn-avatar-user-info">
                            <h2 class="sn-avatar-user-name">{{ $user?->full_name }}</h2>
                            <span class="sn-avatar-role-badge sn-avatar-role-badge--{{ $user?->role ?? 'student' }}">{{ $user?->role_label }}</span>
                        </div>

                        <div class="sn-avatar-actions" id="profileAvatarActions" @if (! $isEditing) hidden @endif>
                            <input
                                class="sn-avatar-input"
                                type="file"
                                id="avatar"
                                name="avatar"
                                accept="image/jpeg,image/png,image/webp,image/gif"
                                hidden
                                @disabled(! $isEditing)
                            >
                            <button type="button" class="sn-btn-choose-avatar" id="btnChooseAvatar">
                                Chọn ảnh mới
                            </button>
                            <p class="sn-avatar-hint">
                                JPG, PNG · Tối đa 5 MB<br>
                                Ảnh vuông sẽ hiển thị đẹp nhất.
                            </p>
                            @error('avatar')
                                <p class="sn-field-error sn-avatar-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    {{-- Card Thống kê "Tổng thời gian hoạt động" (Figma Node #511:31803) --}}
                    <div class="sn-stat-card">
                        <span class="sn-stat-card-title">Tổng thời gian hoạt động</span>
                        <div class="sn-stat-card-body">
                            <span class="sn-stat-card-value">{{ $activeHoursText ?? '0 phút' }}</span>
                            <span class="sn-stat-card-subtext">{{ $activeAvgDailyText ?? 'Chưa ghi nhận hoạt động' }}</span>
                        </div>
                    </div>
                </div>

                {{-- Cột phải: Form thông tin tài khoản (Figma Node #427:44373) --}}
                <div class="sn-profile-col-right">
                    <div class="sn-account-form-card">
                        <div class="sn-account-form-header">
                            <div class="sn-account-form-title-group">
                                <h3 class="sn-account-form-title">Thông tin tài khoản</h3>
                                <p class="sn-account-form-subtitle">Cập nhật thông tin để trung tâm hỗ trợ bạn tốt hơn.</p>
                            </div>
                            <button
                                type="button"
                                class="sn-edit-circle-btn{{ $isEditing ? ' is-active' : '' }}"
                                id="btnEditProfile"
                                title="Chỉnh sửa hồ sơ"
                                aria-label="Chỉnh sửa hồ sơ"
                                aria-pressed="{{ $isEditing ? 'true' : 'false' }}"
                                @if ($isEditing) hidden @endif
                            >
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                                    <path d="M13.26 3.59997L5.04997 12.29C4.73997 12.62 4.43997 13.27 4.37997 13.72L4.00997 16.96C3.87997 18.13 4.71997 18.93 5.87997 18.73L9.09997 18.18C9.54997 18.1 10.18 17.77 10.49 17.43L18.7 8.73997C20.12 7.23997 20.76 5.52997 18.55 3.43997C16.35 1.36997 14.68 2.09997 13.26 3.59997Z" stroke="currentColor" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M11.89 5.05005C12.32 7.81005 14.56 9.92005 17.34 10.2" stroke="currentColor" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M3 22H21" stroke="currentColor" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </button>
                        </div>

                        <div class="sn-account-form-body">
                            {{-- 3 trường chỉnh sửa --}}
                            <div class="sn-field-group">
                                <label class="sn-field-label" for="full_name">Họ tên <span>*</span></label>
                                <input
                                    class="sn-field-input{{ $errors->has('full_name') ? ' is-invalid' : '' }}"
                                    type="text"
                                    id="full_name"
                                    name="full_name"
                                    required
                                    value="{{ old('full_name', $user?->full_name) }}"
                                    data-profile-editable
                                    data-original-value="{{ $user?->full_name ?? '' }}"
                                    placeholder="Nhập họ và tên"
                                    @disabled(! $isEditing)
                                >
                                @error('full_name')
                                    <p class="sn-field-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sn-field-group">
                                <label class="sn-field-label" for="email">Email <span>*</span></label>
                                <input
                                    class="sn-field-input{{ $errors->has('email') ? ' is-invalid' : '' }}"
                                    type="email"
                                    id="email"
                                    name="email"
                                    required
                                    value="{{ old('email', $user?->email) }}"
                                    data-profile-editable
                                    data-original-value="{{ $user?->email ?? '' }}"
                                    placeholder="Nhập địa chỉ email"
                                    @disabled(! $isEditing)
                                >
                                @error('email')
                                    <p class="sn-field-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="sn-field-group">
                                <label class="sn-field-label" for="phone">Số điện thoại</label>
                                <input
                                    class="sn-field-input{{ $errors->has('phone') ? ' is-invalid' : '' }}"
                                    type="tel"
                                    id="phone"
                                    name="phone"
                                    value="{{ old('phone', $user?->phone) }}"
                                    data-profile-editable
                                    data-original-value="{{ $user?->phone ?? '' }}"
                                    placeholder="0912345678"
                                    @disabled(! $isEditing)
                                >
                                @error('phone')
                                    <p class="sn-field-error">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- 3 trường chỉ đọc chuẩn Figma --}}
                            <div class="sn-readonly-group">
                                <div class="sn-readonly-col-left">
                                    <div class="sn-field-group">
                                        <label class="sn-field-label" for="username">Tên đăng nhập</label>
                                        <input
                                            class="sn-field-input is-disabled"
                                            type="text"
                                            id="username"
                                            value="{{ $user?->username }}"
                                            disabled
                                            readonly
                                        >
                                        <p class="sn-field-hint">Thông tin do trung tâm quản lý, không thể chỉnh sửa.</p>
                                    </div>

                                    <div class="sn-field-group">
                                        <label class="sn-field-label" for="student_code">Mã học viên</label>
                                        <input
                                            class="sn-field-input is-disabled"
                                            type="text"
                                            id="student_code"
                                            value="{{ $user?->student_code ?? ($user?->username ?? '') }}"
                                            disabled
                                            readonly
                                        >
                                        <p class="sn-field-hint">Thông tin do trung tâm quản lý, không thể chỉnh sửa.</p>
                                    </div>
                                </div>

                                <div class="sn-readonly-col-right">
                                    <div class="sn-field-group">
                                        <label class="sn-field-label" for="role">Vai trò</label>
                                        <input
                                            class="sn-field-input is-disabled"
                                            type="text"
                                            id="role"
                                            value="{{ $user?->role_label }}"
                                            disabled
                                            readonly
                                        >
                                        <p class="sn-field-hint">Thông tin do trung tâm quản lý, không thể chỉnh sửa.</p>
                                    </div>
                                </div>
                            </div>

                            {{-- Nút hành động chỉ hiện khi bật chế độ chỉnh sửa (Hủy trái, Lưu thay đổi phải, căn phải) --}}
                            <div class="sn-form-actions" id="profileFormActions" @if (! $isEditing) hidden @endif>
                                <button type="button" class="sn-btn-cancel" id="btnCancelProfileEdit">
                                    Hủy
                                </button>
                                <button type="submit" class="sn-btn-save" id="btnSubmitProfile">
                                    Lưu thay đổi
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    {{-- Modal xác nhận khi ấn Hủy hoặc rời trang lúc đang chỉnh sửa hồ sơ --}}
    <div
        class="sn-unsaved-modal-backdrop"
        id="profileUnsavedModal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="profileUnsavedModalTitle"
        hidden
    >
        <div class="sn-unsaved-modal-card">
            <h3 class="sn-unsaved-modal-title" id="profileUnsavedModalTitle">Bạn có thay đổi chưa lưu</h3>
            <p class="sn-unsaved-modal-desc">
                Những thay đổi trong hồ sơ sẽ không được lưu nếu bạn rời trang. Bạn có chắc muốn tiếp tục?
            </p>
            <div class="sn-unsaved-modal-actions">
                <button type="button" class="sn-btn-cancel" id="btnProfileLeavePage">
                    Rời trang
                </button>
                <button type="button" class="sn-btn-save" id="btnProfileContinueEdit">
                    Tiếp tục chỉnh sửa
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/profile-form.js') }}?v=3"></script>
@endpush
