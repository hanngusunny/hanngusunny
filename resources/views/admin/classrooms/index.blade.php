@extends('layouts.app', ['active' => 'classrooms'])

@section('title', 'Phòng học online')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-classrooms.css') }}">
@endpush

@section('content')
<div class="op-stack cr-page cr-hub" data-classroom-hub>
    <x-page-title kicker="Lớp học online" icon="fa-video" title="Phòng học online" lead="Theo dõi, tạo và quản lý các phòng học trực tuyến.">
        <x-slot:aside>
            <a class="op-btn cr-quick-link" href="{{ route('admin.classrooms.quick-create') }}"><i class="fa-solid fa-video"></i> Mở phòng họp nhanh</a>
        </x-slot:aside>
    </x-page-title>

    <nav class="cr-tabs" aria-label="Điều hướng phòng học">
        <a href="{{ route('admin.classrooms.index', ['tab' => 'open']) }}" class="{{ $tab === 'open' ? 'is-active' : '' }}" @if($tab === 'open') aria-current="page" @endif>Phòng đang mở</a>
        <a href="{{ route('admin.classrooms.index', ['tab' => 'manage']) }}" class="{{ $tab === 'manage' ? 'is-active' : '' }}" @if($tab === 'manage') aria-current="page" @endif>Quản lý phòng</a>
    </nav>

    <div class="op-stat-grid is-4 cr-stats">
        @if ($tab === 'open')
            <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-sky"><i class="fa-solid fa-video"></i></span><p>Phòng đang mở<small>Đã lên lịch hoặc đang live</small></p></span><strong>{{ $openRoomsCount }}</strong></article>
            <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-amber"><i class="fa-solid fa-tower-broadcast"></i></span><p>Đang live<small>Phòng đang diễn ra</small></p></span><strong>{{ $liveCount }}</strong></article>
            <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-blue"><i class="fa-regular fa-calendar"></i></span><p>Sắp diễn ra<small>Đã lên lịch</small></p></span><strong>{{ $scheduledCount }}</strong></article>
            <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-emerald"><i class="fa-solid fa-users"></i></span><p>Đang online<small>Người trong phòng</small></p></span><strong>{{ $openOnlineTotal }}</strong></article>
        @else
            <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-sky"><i class="fa-solid fa-video"></i></span><p>Phòng<small>Tổng số phòng</small></p></span><strong>{{ $rooms->count() }}</strong></article>
            <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-amber"><i class="fa-solid fa-tower-broadcast"></i></span><p>Đang live<small>Phòng đang diễn ra</small></p></span><strong>{{ $liveCount }}</strong></article>
            <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-emerald"><i class="fa-solid fa-users"></i></span><p>Đang online<small>Người trong phòng</small></p></span><strong>{{ $onlineTotal }}</strong></article>
            <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-blue"><i class="fa-regular fa-calendar"></i></span><p>Không live<small>Nháp, lịch, kết thúc</small></p></span><strong>{{ $rooms->count() - $liveCount }}</strong></article>
        @endif
    </div>

    @if ($tab === 'open')
        @php($openRooms = $rooms->whereIn('status', ['live', 'scheduled']))
        <section class="cr-open-panel" aria-label="Phòng học trực tuyến">
            <div class="cr-toolbar">
                <label class="cr-search">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" data-room-search placeholder="Tìm phòng học, giáo viên..." autocomplete="off" aria-label="Tìm phòng học hoặc giáo viên">
                </label>
                <div class="cr-filters" role="group" aria-label="Lọc theo trạng thái">
                    <button type="button" class="is-active" data-room-filter="all" aria-pressed="true">Tất cả</button>
                    <button type="button" data-room-filter="live" aria-pressed="false">Đang live</button>
                    <button type="button" data-room-filter="scheduled" aria-pressed="false">Sắp diễn ra</button>
                </div>
                <span class="cr-sr-only" data-room-results aria-live="polite" aria-atomic="true"></span>
            </div>
            <div class="cr-card-grid" data-room-grid>
                @foreach ($openRooms as $room)
                    @php
                        $status = (string) $room->status;
                        $teacherName = $room->host?->name ?: $room->host?->full_name ?: '—';
                        $startLabel = $room->scheduled_start?->format('H:i · d/m/Y') ?: 'Chưa đặt lịch';
                        $roomUrl = route('classroom.lobby', $room->id);
                    @endphp
                    <article class="cr-room-card {{ $status === 'live' ? 'is-live' : 'is-scheduled' }}" data-room-card data-status="{{ $status }}" data-search="{{ mb_strtolower($room->title.' '.$teacherName.' '.$room->room_code) }}">
                        <div class="cr-card-top">
                            <span class="cr-status {{ $status === 'live' ? 'is-live' : 'is-scheduled' }}">{{ $status === 'live' ? 'Đang diễn ra' : 'Đã lên lịch' }}</span>
                            <span class="cr-card-online"><i class="fa-solid fa-users" aria-hidden="true"></i> {{ (int) ($room->online_count ?? 0) }}/{{ (int) $room->max_participants }}</span>
                        </div>
                        <h2>{{ $room->title }}</h2>
                        <div class="cr-card-meta">
                            <span><i class="fa-regular fa-user" aria-hidden="true"></i>{{ $teacherName }}</span>
                            <span><i class="fa-regular fa-clock" aria-hidden="true"></i>{{ $startLabel }}</span>
                        </div>
                        <div class="cr-room-link">
                            <span>{{ parse_url($roomUrl, PHP_URL_HOST) ?: request()->getHost() }}{{ parse_url($roomUrl, PHP_URL_PATH) }}</span>
                            <button type="button" data-copy-room="{{ $roomUrl }}" aria-label="Sao chép liên kết phòng" title="Sao chép liên kết"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
                        </div>
                        <a href="{{ $roomUrl }}" class="cr-enter {{ $status === 'live' ? 'is-live' : '' }}">{{ $status === 'live' ? 'Vào phòng ngay' : 'Vào phòng' }}</a>
                    </article>
                @endforeach
                <div class="cr-no-results" data-room-empty @if($openRooms->isNotEmpty()) hidden @endif>
                    <span class="cr-empty-icon"><i class="fa-solid fa-video-slash" aria-hidden="true"></i></span>
                    <strong>{{ $openRooms->isEmpty() ? 'Chưa có phòng học đang mở' : 'Không tìm thấy phòng phù hợp' }}</strong>
                    <span>{{ $openRooms->isEmpty() ? 'Các phòng đã lên lịch hoặc đang diễn ra sẽ hiển thị tại đây.' : 'Thử từ khóa khác hoặc đổi bộ lọc trạng thái.' }}</span>
                </div>
            </div>
        </section>
    @else
        <section class="cr-manage-panel" aria-label="Danh sách phòng học">
            <header class="cr-manage-head"><strong>Danh sách phòng học</strong><span>{{ $rooms->count() }} phòng</span></header>
            <div class="cr-table-wrap">
                <table class="cr-table">
                    <thead><tr><th>Tên phòng</th><th>Giáo viên</th><th>Lịch học</th><th>Online</th><th>Trạng thái</th><th class="is-actions">Thao tác</th></tr></thead>
                    <tbody>
                    @forelse ($rooms as $room)
                        @php
                            $status = (string) $room->status;
                            $statusTone = match ($status) { 'live' => 'is-live', 'scheduled' => 'is-scheduled', default => 'is-muted' };
                            $teacherName = $room->host?->name ?: $room->host?->full_name ?: '—';
                        @endphp
                        <tr>
                            <td><div class="cr-room-name"><span><i class="fa-solid fa-video" aria-hidden="true"></i></span><div><strong>{{ $room->title }}</strong><small>{{ $room->room_code }}</small></div></div></td>
                            <td>{{ $teacherName }}</td>
                            <td>{{ $room->scheduled_start?->format('H:i · d/m/Y') ?: '—' }}</td>
                            <td><span class="cr-table-online {{ (int) ($room->online_count ?? 0) > 0 ? 'has-users' : '' }}">{{ (int) ($room->online_count ?? 0) }} người</span></td>
                            <td><span class="cr-status {{ $statusTone }}">{{ $statuses[$status] ?? $status }}</span></td>
                            <td><div class="cr-actions">
                                <a href="{{ route('classroom.lobby', $room->id) }}" class="cr-icon-btn" title="Vào phòng" aria-label="Vào phòng {{ $room->title }}"><i class="fa-solid fa-arrow-right-to-bracket"></i></a>
                                <a href="{{ route('admin.classrooms.edit', $room->id) }}" class="cr-icon-btn" title="Sửa phòng" aria-label="Sửa phòng {{ $room->title }}"><i class="fa-regular fa-pen-to-square"></i></a>
                                <button type="button" class="cr-icon-btn is-delete" data-delete-room="{{ $room->id }}" data-delete-title="{{ $room->title }}" data-delete-code="{{ $room->room_code }}" aria-label="Xóa phòng {{ $room->title }}" title="Xóa phòng"><i class="fa-regular fa-trash-can"></i></button>
                                <form id="delete-room-{{ $room->id }}" method="post" action="{{ route('admin.classrooms.destroy', $room->id) }}" hidden>@csrf</form>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="cr-no-results"><span class="cr-empty-icon"><i class="fa-solid fa-video-slash"></i></span><strong>Chưa có phòng học nào</strong><span>Tạo phòng mới hoặc mở phòng họp nhanh cho một lớp.</span><a href="{{ route('admin.classrooms.quick-create') }}" class="op-btn">Mở phòng họp nhanh</a></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>

<div class="cr-dialog-backdrop" data-delete-dialog hidden aria-hidden="true">
    <section class="cr-delete-dialog" role="dialog" aria-modal="true" aria-labelledby="cr-delete-title" aria-describedby="cr-delete-description">
        <h2 id="cr-delete-title">Xóa phòng học?</h2>
        <p id="cr-delete-description">Phòng <strong data-delete-room-name></strong> (<span data-delete-room-code></span>) sẽ bị xóa. Giáo viên và học viên không thể vào phòng này nữa.</p>
        <div class="cr-dialog-actions">
            <button type="button" class="cr-dialog-cancel" data-delete-cancel>Hủy</button>
            <button type="button" class="cr-dialog-confirm" data-delete-confirm>Xóa phòng</button>
        </div>
    </section>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/admin-classrooms.js') }}"></script>
@endpush
