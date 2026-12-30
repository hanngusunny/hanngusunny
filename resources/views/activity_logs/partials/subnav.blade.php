@php
    $activityTab = $activityTab ?? 'logs';
    $subnavUser = auth()->user();
@endphp
@if ($subnavUser?->canAdmin(\App\Support\AdminPermission::ACTIVITY_ACCESS))
    <a href="{{ route('activity-logs.index') }}" class="os-tab{{ $activityTab === 'logs' ? ' is-on' : '' }}">
        <i class="fa-solid fa-clock-rotate-left"></i> Lịch sử hoạt động
    </a>
@endif
@if ($subnavUser?->canAdmin(\App\Support\AdminPermission::ACTIVITY_ATTENDANCE_VIEW))
    <a href="{{ route('activity-attendance.index') }}" class="os-tab{{ $activityTab === 'attendance' ? ' is-on' : '' }}">
        <i class="fa-solid fa-user-check"></i> Check điểm danh
    </a>
@endif
@if ($subnavUser?->canAdmin(\App\Support\AdminPermission::ACTIVITY_COMMENTS))
    <a href="{{ route('activity-comments.index') }}" class="os-tab{{ $activityTab === 'comments' ? ' is-on' : '' }}">
        <i class="fa-solid fa-comments"></i> Nhận xét của giáo viên
    </a>
@endif
@if ($subnavUser?->canAdmin(\App\Support\AdminPermission::ACTIVITY_REFLECTIONS))
    <a href="{{ route('activity-reflections.index') }}" class="os-tab{{ $activityTab === 'reflections' ? ' is-on' : '' }}">
        <i class="fa-solid fa-star"></i> Nhận xét của học viên
    </a>
@endif
