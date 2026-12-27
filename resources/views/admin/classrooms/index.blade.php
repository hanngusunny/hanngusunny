@extends('layouts.app', ['active' => 'classroom'])

@section('title', 'Phòng học online')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-classrooms.css') }}?v={{ @filemtime(public_path('assets/css/admin-classrooms.css')) }}">
@endpush

@section('content')
<div class="op-stack cr-page cr-hub" data-classroom-hub>
    <section class="cr-admin-surface">
        <header class="cr-screen-heading">
            <div>
                <h1>Phòng học online</h1>
                <p class="cr-screen-lead">Theo dõi, tạo và quản lý các phòng học trực tuyến.</p>
            </div>
            <a class="cr-quick-link" href="{{ route('admin.classrooms.quick-create') }}">Mở phòng họp nhanh</a>
        </header>

        <nav class="cr-tabs" aria-label="Điều hướng phòng học">
            <a href="{{ route('admin.classrooms.index', ['tab' => 'open']) }}" class="{{ $tab === 'open' ? 'is-active' : '' }}" @if($tab === 'open') aria-current="page" @endif>Phòng đang mở</a>
            <a href="{{ route('admin.classrooms.index', ['tab' => 'manage']) }}" class="{{ $tab === 'manage' ? 'is-active' : '' }}" @if($tab === 'manage') aria-current="page" @endif>Quản lý phòng</a>
        </nav>

        <div class="op-stat-grid is-4 cr-stats">
            @if ($tab === 'open')
                <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-sky"><img src="{{ asset('assets/images/classroom-figma/video.svg') }}" alt=""></span><p>Phòng đang mở<small>Đã lên lịch hoặc đang live</small></p></span><strong>{{ $openRoomsCount }}</strong></article>
                <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-amber"><img src="{{ asset('assets/images/classroom-figma/radar.svg') }}" alt=""></span><p>Đang live<small>Phòng đang diễn ra</small></p></span><strong>{{ $liveCount }}</strong></article>
                <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-blue"><img src="{{ asset('assets/images/classroom-figma/calendar.svg') }}" alt=""></span><p>Sắp diễn ra<small>Đã lên lịch</small></p></span><strong>{{ $scheduledCount }}</strong></article>
                <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-emerald"><img src="{{ asset('assets/images/classroom-figma/people1.svg') }}" alt=""></span><p>Đang online<small>Người trong phòng</small></p></span><strong>{{ $openOnlineTotal }}</strong></article>
            @else
                <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-sky"><img src="{{ asset('assets/images/classroom-figma/video.svg') }}" alt=""></span><p>Phòng<small>Tổng số phòng</small></p></span><strong>{{ $rooms->count() }}</strong></article>
                <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-amber"><img src="{{ asset('assets/images/classroom-figma/radar.svg') }}" alt=""></span><p>Đang live<small>Phòng đang diễn ra</small></p></span><strong>{{ $liveCount }}</strong></article>
                <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-emerald"><img src="{{ asset('assets/images/classroom-figma/people1.svg') }}" alt=""></span><p>Đang online<small>Người trong phòng</small></p></span><strong>{{ $onlineTotal }}</strong></article>
                <article class="op-stat"><span class="op-stat-top"><span class="op-stat-ico is-blue"><img src="{{ asset('assets/images/classroom-figma/calendar.svg') }}" alt=""></span><p>Không live<small>Nháp, lịch, kết thúc</small></p></span><strong>{{ $rooms->count() - $liveCount }}</strong></article>
            @endif
        </div>

        @if ($tab === 'open')
            @php
                $openRooms = $rooms->whereIn('status', ['live', 'scheduled'])
                    ->sortBy(fn ($room) => ($room->status === 'live' ? '0' : '1').($room->scheduled_start?->format('YmdHis') ?? '99999999999999'))
                    ->values();
            @endphp
            <section class="cr-open-panel" aria-label="Phòng học trực tuyến">
                <div class="cr-toolbar">
                    <label class="cr-search">
                        <img src="{{ asset('assets/images/classroom-figma/search.svg') }}" alt="">
                        <input type="search" data-room-search placeholder="Tìm phòng học, giáo viên…" autocomplete="off" aria-label="Tìm phòng học hoặc giáo viên">
                        <button type="button" data-room-clear aria-label="Xóa nội dung tìm kiếm" title="Xóa nội dung tìm kiếm" hidden><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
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
                                <span class="cr-card-online"><img src="{{ asset('assets/images/classroom-figma/people.svg') }}" alt=""> {{ (int) ($room->online_count ?? 0) }}/{{ (int) $room->max_participants }}</span>
                            </div>
                            <h2>{{ $room->title }}</h2>
                            <div class="cr-card-meta">
                                <span><img src="{{ asset('assets/images/classroom-figma/user.svg') }}" alt="">{{ $teacherName }}</span>
                                <span><img src="{{ asset('assets/images/classroom-figma/clock.svg') }}" alt="">{{ $startLabel }}</span>
                            </div>
                            <div class="cr-room-link">
                                <span>{{ parse_url($roomUrl, PHP_URL_HOST) ?: request()->getHost() }}{{ parse_url($roomUrl, PHP_URL_PATH) }}</span>
                                <button type="button" data-copy-room="{{ $roomUrl }}" aria-label="Sao chép liên kết phòng" title="Sao chép liên kết"><img src="{{ asset('assets/images/classroom-figma/copy.svg') }}" alt=""></button>
                            </div>
                            <a href="{{ $roomUrl }}" class="cr-enter {{ $status === 'live' ? 'is-live' : '' }}">{{ $status === 'live' ? 'Vào phòng ngay' : 'Vào phòng' }}</a>
                        </article>
                    @endforeach

                    <div class="cr-no-results" data-room-empty @if($openRooms->isNotEmpty()) hidden @endif>
                        <img class="cr-empty-art" src="{{ asset('assets/images/classroom-empty-state.svg') }}" alt="" width="100" height="100">
                        <strong data-room-empty-title>{{ $openRooms->isEmpty() ? 'Chưa có phòng học đang mở' : 'Không tìm thấy phòng học' }}</strong>
                        <span data-room-empty-message>{{ $openRooms->isEmpty() ? 'Các phòng đã lên lịch hoặc đang diễn ra sẽ hiển thị tại đây.' : '' }}</span>
                    </div>
                </div>
            </section>
        @else
            <section class="cr-manage-panel" aria-label="Danh sách phòng học">
                <header class="cr-manage-head"><strong>Danh sách phòng học</strong><span>{{ $rooms->count() }} phòng</span></header>
                @if ($rooms->isEmpty())
                    <div class="cr-manage-empty">
                        <img class="cr-empty-art" src="{{ asset('assets/images/classroom-empty-state.svg') }}" alt="" width="100" height="100">
                        <strong>Chưa có phòng học</strong>
                        <span>Phòng học được tạo tự động khi khóa học có buổi học. Tạo khóa học và đặt lịch học để bắt đầu.</span>
                    </div>
                @else
                    <div class="cr-table-wrap">
                        <table class="cr-table">
                            <thead><tr><th>Tên phòng</th><th>Giáo viên</th><th>Lịch học</th><th>Online</th><th>Trạng thái</th><th class="is-actions">Thao tác</th></tr></thead>
                            <tbody>
                            @foreach ($rooms as $room)
                                @php
                                    $status = (string) $room->status;
                                    $statusTone = match ($status) { 'live' => 'is-live', 'scheduled' => 'is-scheduled', default => 'is-muted' };
                                    $teacherName = $room->host?->name ?: $room->host?->full_name ?: '—';
                                @endphp
                                <tr class="{{ (int) session('created_room_id') === (int) $room->id ? 'is-created' : '' }}">
                                    <td><div class="cr-room-name"><span><img src="{{ asset('assets/images/classroom-figma/video.svg') }}" alt=""></span><div><strong>{{ $room->title }}</strong><small>{{ $room->room_code }}</small></div></div></td>
                                    <td>{{ $teacherName }}</td>
                                    <td>{{ $room->scheduled_start?->format('H:i · d/m/Y') ?: '—' }}</td>
                                    <td><span class="cr-table-online {{ (int) ($room->online_count ?? 0) > 0 ? 'has-users' : '' }}">{{ (int) ($room->online_count ?? 0) }} người</span></td>
                                    <td><span class="cr-status {{ $statusTone }}">{{ $statuses[$status] ?? $status }}</span></td>
                                    <td><div class="cr-actions">
                                        <a href="{{ route('classroom.lobby', $room->id) }}" class="cr-icon-btn" title="Vào phòng" aria-label="Vào phòng {{ $room->title }}"><i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i></a>
                                        <a href="{{ route('admin.classrooms.edit', $room->id) }}" class="cr-icon-btn" title="Sửa phòng" aria-label="Sửa phòng {{ $room->title }}"><i class="fa-regular fa-pen-to-square" aria-hidden="true"></i></a>
                                        <button type="button" class="cr-icon-btn is-delete" data-delete-room="{{ $room->id }}" data-delete-title="{{ $room->title }}" data-delete-code="{{ $room->room_code }}" aria-label="Xóa phòng {{ $room->title }}" title="Xóa phòng"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
                                        <form id="delete-room-{{ $room->id }}" method="post" action="{{ route('admin.classrooms.destroy', $room->id) }}" hidden>@csrf</form>
                                    </div></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif
    </section>
</div>

<div class="cr-dialog-backdrop" data-delete-dialog hidden aria-hidden="true">
    <section class="cr-delete-dialog" role="dialog" aria-modal="true" aria-labelledby="cr-delete-title" aria-describedby="cr-delete-description" tabindex="-1">
        <h2 id="cr-delete-title">Xóa phòng học?</h2>
        <p id="cr-delete-description">Phòng <strong data-delete-room-name></strong> (<span data-delete-room-code></span>) sẽ bị xóa. Giáo viên và học viên không vào được phòng này nữa.</p>
        <div class="cr-dialog-actions">
            <button type="button" class="cr-dialog-cancel" data-delete-cancel>Hủy</button>
            <button type="button" class="cr-dialog-confirm" data-delete-confirm>Xóa phòng</button>
        </div>
    </section>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/admin-classrooms.js') }}?v={{ @filemtime(public_path('assets/js/admin-classrooms.js')) ?: 4 }}"></script>
@endpush
