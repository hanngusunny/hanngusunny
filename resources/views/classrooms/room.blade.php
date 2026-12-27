@extends('layouts.classroom')

@section('title', $room->title.' · Lớp học')
@section('body_class', 'page-classroom-room')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/classroom-annotation.css') }}?v=1">
@endpush

@php
    $roomId = (int) $room->id;
    $roomHeadline = trim((string) ($roomHeadline ?? $room->title));
    $courseTitle = trim((string) ($courseTitle ?? $room->title));
    $enrolledCount = (int) ($enrolledCount ?? 0);
    $sessionStartedTs = (int) ($sessionStartedTs ?? time());
    $endSessionUrl = (string) ($endSessionUrl ?? route('classroom.end', $roomId));
    $userInitials = trim((string) ($userInitials ?? 'GV'));
    $isMod = ! empty($isModerator);
@endphp

@section('content')
<div class="meeting-shell meeting-shell--figma{{ ! $isMod ? ' is-student-room' : '' }}">
    {{-- Classroom / Top Bar (Figma #1591:39003) --}}
    <header class="meeting-topbar">
        <div class="meeting-topbar-left">
            @if ($isMod)
                <button type="button" class="meeting-back" id="topbarBackEndBtn" title="Kết thúc buổi học" aria-label="Kết thúc buổi học">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M9.57 5.93L3.5 12L9.57 18.07M20.5 12H3.67" stroke="currentColor" stroke-width="2" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            @else
                <a class="meeting-back" id="topbarLeaveRoomLink" href="{{ $leaveUrl }}" title="Rời phòng" aria-label="Rời phòng">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M9.57 5.93L3.5 12L9.57 18.07M20.5 12H3.67" stroke="currentColor" stroke-width="2" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </a>
            @endif
            <div class="meeting-title-group">
                <strong class="meeting-title">{{ $roomHeadline }}</strong>
                <span class="meeting-subtitle" id="participantCountLabel">Đang kết nối...</span>
                <span id="meetingRoomCode" hidden>{{ $room->room_code }}</span>
            </div>
        </div>

        <div class="meeting-topbar-right">
            @if ($isMod)
                <div class="meeting-mod-tools" role="group" aria-label="Công cụ giảng dạy">
                    <button class="meeting-tool-chip" type="button" id="openBreakoutModalBtn" title="Chia phòng thảo luận">
                        <i class="fa-solid fa-people-group" aria-hidden="true"></i>
                        <span>Chia phòng</span>
                    </button>
                    <button class="meeting-tool-chip" type="button" id="openCreatePollBtn" title="Tạo câu hỏi nhanh">
                        <i class="fa-solid fa-circle-question" aria-hidden="true"></i>
                        <span>Câu hỏi</span>
                    </button>
                    <button class="meeting-tool-chip" type="button" id="toggleMeetingPipBtn" title="Mở danh sách lớp ở cửa sổ PiP">
                        <i class="fa-solid fa-window-restore" aria-hidden="true"></i>
                        <span>PiP</span>
                    </button>
                    <button class="meeting-tool-chip meeting-tool-chip--icon" type="button" id="copyRoomMetaBtn" title="Sao chép ID ({{ $roomId }}) và mã phòng ({{ $room->room_code }})" aria-label="Sao chép ID và mã phòng">
                        <i class="fa-solid fa-copy" aria-hidden="true"></i>
                    </button>
                </div>
            @endif

            <span class="meeting-live-badge meeting-live-badge--figma" aria-label="Đang phát trực tiếp">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M10 11.9004C10 13.005 10.8954 13.9004 12 13.9004C13.1046 13.9004 14 13.005 14 11.9004C14 10.7958 13.1046 9.90039 12 9.90039C10.8954 9.90039 10 10.7958 10 11.9004Z" fill="currentColor"/>
                    <path d="M16 11.9004C16 10.7564 15.617 9.70477 14.9718 8.86265C14.6359 8.42426 14.719 7.79657 15.1574 7.46067C15.5958 7.12476 16.2234 7.20785 16.5594 7.64624C17.4627 8.82522 18 10.3015 18 11.9004C18 13.5668 17.4164 15.0997 16.4434 16.3018C16.0959 16.7311 15.4662 16.7974 15.0369 16.4499C14.6077 16.1025 14.5413 15.4728 14.8888 15.0435C15.5842 14.1844 16 13.0923 16 11.9004Z" fill="currentColor"/>
                    <path d="M8 11.9005C8 10.755 8.38397 9.70208 9.03075 8.85941C9.36702 8.42129 9.28446 7.79354 8.84635 7.45727C8.40824 7.121 7.78048 7.20356 7.44421 7.64167C6.53871 8.82142 6 10.2995 6 11.9005C6 13.5656 6.58267 15.0974 7.55437 16.2991C7.90163 16.7286 8.53128 16.7952 8.96074 16.4479C9.39019 16.1007 9.45682 15.471 9.10956 15.0416C8.41518 14.1828 8 13.0915 8 11.9005Z" fill="currentColor"/>
                    <path d="M20 11.9003C20 9.66825 19.1888 7.62823 17.8438 6.05514C17.4849 5.63536 17.5342 5.00413 17.954 4.64523C18.3738 4.28633 19.005 4.33567 19.3639 4.75545C21.0069 6.67707 22 9.17398 22 11.9003C22 14.6893 20.9607 17.2381 19.2497 19.1766C18.8843 19.5907 18.2523 19.6301 17.8383 19.2646C17.4242 18.8991 17.3848 18.2672 17.7503 17.8531C19.1511 16.266 20 14.1835 20 11.9003Z" fill="currentColor"/>
                    <path d="M4 11.9004C4 9.66855 4.81114 7.62864 6.15595 6.05559C6.51483 5.6358 6.46545 5.00457 6.04566 4.64568C5.62588 4.2868 4.99464 4.33618 4.63576 4.75597C2.99299 6.67754 2 9.17431 2 11.9004C2 14.6857 3.03649 17.2314 4.74335 19.1689C5.10842 19.5833 5.74032 19.6233 6.15474 19.2582C6.56915 18.8932 6.60915 18.2613 6.24408 17.8469C4.8466 16.2605 4 14.1806 4 11.9004Z" fill="currentColor"/>
                </svg>
                <span>Đang live</span>
            </span>

            <div class="meeting-user meeting-user--figma meeting-user--{{ $userRole }}" title="{{ $userName }}">
                <span class="meeting-user__initials" aria-hidden="true">{{ $userInitials }}</span>
                <span class="meeting-user__info">
                    <span class="meeting-user__name">{{ $userName }}</span>
                    <span class="meeting-user__role">{{ $isMod ? 'GIÁO VIÊN · CHỦ PHÒNG' : mb_strtoupper($userRoleLabel) }}</span>
                </span>
            </div>
        </div>
    </header>

    <div class="meeting-body">
        <div class="meeting-video-wrap">
            @if ($isMod)
                <div class="meeting-breakout-teacher-bar" id="breakoutTeacherBar" hidden>
                    <span class="meeting-breakout-teacher-bar__label">
                        <i class="fa-solid fa-people-group" aria-hidden="true"></i>
                        Vào phòng trò chuyện:
                    </span>
                    <div class="meeting-breakout-teacher-bar__rooms" id="breakoutTeacherBarRooms"></div>
                    <button type="button" class="btn btn-ghost btn-sm meeting-breakout-teacher-bar__end" id="endBreakoutBarBtn">
                        <i class="fa-solid fa-door-closed" aria-hidden="true"></i>
                        Kết thúc
                    </button>
                </div>
            @endif

            <div class="meeting-share-badge" id="meetingShareBadge" hidden>
                Bạn đang chia sẻ màn hình · Học viên đang xem màn hình này
            </div>

            <div id="jitsiContainer" class="meeting-jitsi"></div>

            {{-- Toast thông báo chuẩn Figma (#1591:39465 / #1591:40202) --}}
            <div class="meeting-break-toast" id="meetingBreakToast" hidden role="status" aria-live="polite"></div>

            {{-- Thanh điều khiển nổi giữa đáy khung video (Figma #1591:39854) --}}
            <div class="meeting-floating-controls" id="meetingFloatingControls" role="toolbar" aria-label="Điều khiển phòng học">
                <button type="button" class="meeting-ctrl-btn" id="ctrlMicBtn" title="Bật / tắt micro" aria-label="Bật / tắt micro">
                    <svg class="ico-on" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 15.5C14.21 15.5 16 13.71 16 11.5V6C16 3.79 14.21 2 12 2C9.79 2 8 3.79 8 6V11.5C8 13.71 9.79 15.5 12 15.5Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M4.35 9.65V11.35C4.35 15.57 7.78 19 12 19C16.22 19 19.65 15.57 19.65 11.35V9.65M12 19V22" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <svg class="ico-off" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M16 6.3V6C16 3.79 14.21 2 12 2C9.79 2 8 3.79 8 6V11M9.04 14.19C9.77 15 10.83 15.5 12 15.5C14.21 15.5 16 13.71 16 11.5V11M6.78 16.95C8.15 18.22 9.98 19 12 19C16.22 19 19.65 15.57 19.65 11.35V9.65M21.5 2.5L2.5 21.5M12 19V22" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>

                <button type="button" class="meeting-ctrl-btn" id="ctrlCamBtn" title="Bật / tắt camera" aria-label="Bật / tắt camera">
                    <svg class="ico-on" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12.53 20.42H6.21C3.05 20.42 2 18.32 2 16.21V7.79C2 4.63 3.05 3.58 6.21 3.58H12.53C15.69 3.58 16.74 4.63 16.74 7.79V16.21C16.74 19.37 15.68 20.42 12.53 20.42Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M19.52 17.1L16.74 15.15V8.84L19.52 6.89C20.88 5.94 22 6.52 22 8.19V15.81C22 17.48 20.88 18.06 19.52 17.1Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <svg class="ico-off" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M16.63 7.58C16.63 7.58 16.66 6.63 16.63 6.32C16.46 4.28 15.13 3.58 12.52 3.58H6.21C3.05 3.58 2 4.63 2 7.79V16.21C2 17.47 2.38 18.74 3.37 19.55L4 20M16.74 10.95V16.21C16.74 19.37 15.69 20.42 12.53 20.42H7.26M22 6.74V15.81C22 17.48 20.88 18.06 19.52 17.1L16.74 15.15M22.02 2.19L2.02 22.19" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>

                <button type="button" class="meeting-ctrl-btn" id="ctrlShareBtn" title="Chia sẻ màn hình" aria-label="Chia sẻ màn hình">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M6.44 2H17.55C21.11 2 22 2.89 22 6.44V12.77C22 16.33 21.11 17.21 17.56 17.21H6.44C2.89 17.22 2 16.33 2 12.78V6.44C2 2.89 2.89 2 6.44 2ZM12 17.22V22M2 13H22M7.5 22H16.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>

                <button type="button" class="meeting-ctrl-btn" id="ctrlAnnotateBtn" title="Vẽ & chú thích trên màn hình chia sẻ" aria-label="Vẽ chú thích" hidden>
                    <i class="fa-solid fa-pen-nib" aria-hidden="true"></i>
                </button>

                <button type="button" class="meeting-ctrl-btn" id="ctrlChatBtn" title="Mở / đóng Chat" aria-label="Mở / đóng Chat">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M8.5 19H8C4 19 2 18 2 13V8C2 4 4 2 8 2H16C20 2 22 4 22 8V13C22 17 20 19 16 19H15.5C15.19 19 14.89 19.15 14.7 19.4L13.2 21.4C12.54 22.28 11.46 22.28 10.8 21.4L9.3 19.4C9.14 19.18 8.77 19 8.5 19ZM7 8H17M7 13H13" stroke="currentColor" stroke-width="1.6" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>

                @if ($isMod)
                    <button type="button" class="meeting-ctrl-btn" id="ctrlMuteAllBtn" title="Tắt mic cả lớp" aria-label="Tắt mic cả lớp">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M16 6.3V6C16 3.79 14.21 2 12 2C9.79 2 8 3.79 8 6V11M9.04 14.19C9.77 15 10.83 15.5 12 15.5C14.21 15.5 16 13.71 16 11.5V11M6.78 16.95C8.15 18.22 9.98 19 12 19C16.22 19 19.65 15.57 19.65 11.35V9.65M21.5 2.5L2.5 21.5M12 19V22" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                @else
                    <button type="button" class="meeting-ctrl-btn" id="ctrlRaiseHandBtn" title="Giơ tay phát biểu" aria-label="Giơ tay phát biểu">
                        <i class="fa-regular fa-hand" aria-hidden="true"></i>
                    </button>
                @endif

                <button type="button" class="meeting-ctrl-btn" id="ctrlTileBtn" title="Đổi bố cục lưới" aria-label="Đổi bố cục lưới">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M22 8.52V3.98C22 2.57 21.36 2 19.77 2H15.73C14.14 2 13.5 2.57 13.5 3.98V8.51C13.5 9.93 14.14 10.49 15.73 10.49H19.77C21.36 10.5 22 9.93 22 8.52ZM22 19.77V15.73C22 14.14 21.36 13.5 19.77 13.5H15.73C14.14 13.5 13.5 14.14 13.5 15.73V19.77C13.5 21.36 14.14 22 15.73 22H19.77C21.36 22 22 21.36 22 19.77ZM10.5 8.52V3.98C10.5 2.57 9.86 2 8.27 2H4.23C2.64 2 2 2.57 2 3.98V8.51C2 9.93 2.64 10.49 4.23 10.49H8.27C9.86 10.5 10.5 9.93 10.5 8.52ZM10.5 19.77V15.73C10.5 14.14 9.86 13.5 8.27 13.5H4.23C2.64 13.5 2 14.14 2 15.73V19.77C2 21.36 2.64 22 4.23 22H8.27C9.86 22 10.5 21.36 10.5 19.77Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>

                <button type="button" class="meeting-ctrl-btn" id="ctrlSettingsBtn" title="Cài đặt âm thanh & video" aria-label="Cài đặt âm thanh & video">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 15C13.6569 15 15 13.6569 15 12C15 10.3431 13.6569 9 12 9C10.3431 9 9 10.3431 9 12C9 13.6569 10.3431 15 12 15Z" stroke="currentColor" stroke-width="1.6" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M2 12.88V11.12C2 10.08 2.85 9.22 3.9 9.22C5.71 9.22 6.45 7.94 5.54 6.37C5.02 5.47 5.33 4.3 6.24 3.78L7.97 2.79C8.76 2.32 9.78 2.6 10.25 3.39L10.36 3.58C11.26 5.15 12.74 5.15 13.65 3.58L13.76 3.39C14.23 2.6 15.25 2.32 16.04 2.79L17.77 3.78C18.68 4.3 18.99 5.47 18.47 6.37C17.56 7.94 18.3 9.22 20.11 9.22C21.15 9.22 22.01 10.07 22.01 11.12V12.88C22.01 13.92 21.16 14.78 20.11 14.78C18.3 14.78 17.56 16.06 18.47 17.63C18.99 18.54 18.68 19.7 17.77 20.22L16.04 21.21C15.25 21.68 14.23 21.4 13.76 20.61L13.65 20.42C12.75 18.85 11.27 18.85 10.36 20.42L10.25 20.61C9.78 21.4 8.76 21.68 7.97 21.21L6.24 20.22C5.33 19.7 5.02 18.53 5.54 17.63C6.45 16.06 5.71 14.78 3.9 14.78C2.85 14.78 2 13.92 2 12.88Z" stroke="currentColor" stroke-width="1.6" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>

                @if ($isMod)
                    <button type="button" class="meeting-ctrl-end-btn" id="ctrlEndClassBtn">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M21.97 18.33C21.97 18.69 21.89 19.06 21.72 19.42C21.55 19.78 21.33 20.12 21.04 20.44C20.55 20.98 20.01 21.37 19.4 21.62C18.8 21.87 18.15 22 17.45 22C16.43 22 15.34 21.76 14.19 21.27C13.04 20.78 11.89 20.12 10.75 19.29C9.6 18.45 8.51 17.52 7.47 16.49C6.44 15.45 5.51 14.36 4.68 13.22C3.86 12.08 3.2 10.94 2.72 9.81C2.24 8.67 2 7.58 2 6.54C2 5.86 2.12 5.21 2.36 4.61C2.6 4 2.98 3.44 3.51 2.94C4.15 2.31 4.85 2 5.59 2C5.87 2 6.15 2.06 6.4 2.18C6.66 2.3 6.89 2.48 7.07 2.74L9.39 6.01C9.57 6.26 9.7 6.49 9.79 6.71C9.88 6.92 9.93 7.13 9.93 7.32C9.93 7.56 9.86 7.8 9.72 8.03C9.59 8.26 9.4 8.5 9.16 8.74L8.4 9.53C8.29 9.64 8.24 9.77 8.24 9.93C8.24 10.01 8.25 10.08 8.27 10.16C8.3 10.24 8.33 10.3 8.35 10.36C8.53 10.69 8.84 11.12 9.28 11.64C9.73 12.16 10.21 12.69 10.73 13.22C11.27 13.75 11.79 14.24 12.32 14.69C12.84 15.13 13.27 15.43 13.61 15.61C13.66 15.63 13.72 15.66 13.79 15.69C13.87 15.72 13.95 15.73 14.04 15.73C14.21 15.73 14.34 15.67 14.45 15.56L15.21 14.81C15.46 14.56 15.7 14.37 15.93 14.25C16.16 14.11 16.39 14.04 16.64 14.04C16.83 14.04 17.03 14.08 17.25 14.17C17.47 14.26 17.7 14.39 17.95 14.56L21.26 16.91C21.52 17.09 21.7 17.3 21.81 17.55C21.91 17.8 21.97 18.05 21.97 18.33Z" stroke="currentColor" stroke-width="1.6" stroke-miterlimit="10"/>
                            <path d="M22 2L2 22" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                        </svg>
                        <span>Kết thúc</span>
                    </button>
                @else
                    <button type="button" class="meeting-ctrl-end-btn" id="ctrlLeaveRoomBtn">
                        <i class="fa-solid fa-phone-slash" aria-hidden="true"></i>
                        <span>Rời phòng</span>
                    </button>
                @endif
            </div>
        </div>

        {{-- Right White Sidebar (Figma #1591:40003) --}}
        <aside class="meeting-sidebar meeting-sidebar--light" id="meetingSidebar">
            @if ($isMod)
                <div class="meeting-sidebar-tabs" role="tablist">
                    <button class="meeting-sidebar-tab is-active" type="button" data-tab="participants" role="tab" aria-selected="true">
                        <i class="fa-solid fa-users" aria-hidden="true"></i>
                        <span>Người tham gia</span>
                    </button>
                    <button class="meeting-sidebar-tab" type="button" data-tab="polls" role="tab" aria-selected="false">
                        <i class="fa-solid fa-chart-column" aria-hidden="true"></i>
                        <span>Câu hỏi</span>
                    </button>
                </div>
            @else
                <div class="meeting-sidebar-tabs" role="tablist">
                    <button class="meeting-sidebar-tab is-active" type="button" data-tab="participants" role="tab" aria-selected="true">
                        <i class="fa-solid fa-users" aria-hidden="true"></i>
                        <span>Người tham gia</span>
                    </button>
                    <button class="meeting-sidebar-tab" type="button" data-tab="myanswers" role="tab" aria-selected="false">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        <span>Câu đã trả lời</span>
                        <span class="meeting-tab-badge" id="studentAnswerCount">0</span>
                    </button>
                </div>
            @endif

            <div class="meeting-sidebar-panel is-active" id="participantsPanel" data-panel="participants">
                @if ($isMod && ! empty($waitingRoomEnabled))
                    <div class="meeting-join-requests" id="meetingJoinRequests" hidden>
                        <div class="meeting-sidebar-head">
                            <h2>Chờ duyệt vào lớp</h2>
                            <span class="meeting-tab-badge" id="joinRequestCount">0</span>
                        </div>
                        @if (! empty($guestJoinUrl))
                            <p class="meeting-guest-link-note">
                                Link khách: <a href="{{ $guestJoinUrl }}" target="_blank" rel="noopener">{{ $guestJoinUrl }}</a>
                            </p>
                        @endif
                        <ul class="meeting-join-request-list" id="joinRequestList"></ul>
                    </div>
                @endif
                <div class="meeting-breakout-active-banner" id="breakoutActiveBanner" hidden>
                    <i class="fa-solid fa-people-group" aria-hidden="true"></i>
                    <span id="breakoutActiveBannerText">Đang trong phòng thảo luận</span>
                </div>
                @if ($isMod)
                    <div class="meeting-break-panel" id="breakOutPanel" hidden>
                        <div class="meeting-break-panel-head">
                            <i class="fa-solid fa-person-walking-arrow-right" aria-hidden="true"></i>
                            <span>Học viên xin ra ngoài</span>
                            <span class="meeting-break-count" id="breakOutCount">0</span>
                        </div>
                        <ul class="meeting-break-list" id="breakOutList"></ul>
                    </div>
                    <div class="meeting-breakout-panel" id="breakoutRoomsPanel" hidden>
                        <div class="meeting-breakout-panel-head">
                            <i class="fa-solid fa-people-group" aria-hidden="true"></i>
                            <span>Phòng thảo luận</span>
                            <button class="btn btn-ghost btn-sm meeting-breakout-end-btn" type="button" id="endBreakoutBtn" title="Kết thúc chia phòng">
                                <i class="fa-solid fa-door-closed" aria-hidden="true"></i>
                                Kết thúc
                            </button>
                        </div>
                        <p class="meeting-breakout-note" id="breakoutSessionNote">Bấm <strong>Vào trò chuyện</strong> để tham gia phòng và nói chuyện với học viên trong nhóm.</p>
                        <ul class="meeting-breakout-room-list" id="breakoutRoomList"></ul>
                    </div>
                @endif

                <div class="meeting-sidebar-head meeting-sidebar-head--figma">
                    <h2 id="joinedFractionLabel">Đã vào · 0{{ $enrolledCount > 0 ? '/'.$enrolledCount : '' }}</h2>
                    <div class="meeting-sidebar-head-actions">
                        @if ($isMod)
                            <button class="meeting-mute-all-link" type="button" id="sidebarMuteAllBtn">Tắt mic cả lớp</button>
                        @endif
                        <button class="meeting-refresh-icon-btn" type="button" id="refreshParticipants" title="Làm mới danh sách" aria-label="Làm mới danh sách">
                            <i class="fa-solid fa-rotate" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                @if ($isMod)
                    {{-- Học viên đang giơ tay (Figma #1591:40061 & #1591:40096) --}}
                    <div class="meeting-raised-hands" id="raisedHandsSection" hidden></div>
                @endif

                <ul class="meeting-participant-list" id="participantList">
                    <li class="meeting-participant-empty" id="participantListEmpty">Đang tải danh sách...</li>
                </ul>

                {{-- Học viên chưa vào lớp (Figma #1591:40199) --}}
                <div class="meeting-absent-section" id="absentSection" hidden>
                    <p class="meeting-absent-head" id="absentCountLabel">Chưa vào lớp · 0</p>
                    <ul class="meeting-absent-list" id="absentStudentList"></ul>
                </div>
            </div>

            @if (empty($isModerator))
                <div class="meeting-sidebar-panel" id="myAnswersPanel" data-panel="myanswers">
                    <div class="meeting-sidebar-head">
                        <h2>Lịch sử trả lời</h2>
                    </div>
                    <div class="meeting-student-answers" id="studentAnswerList">
                        <p class="meeting-poll-empty">Chưa trả lời câu hỏi nào.</p>
                    </div>
                </div>
            @endif

            @if (! empty($isModerator))
                <div class="meeting-sidebar-panel" id="pollsPanel" data-panel="polls">
                    <div id="moderatorPollMain">
                        <div class="meeting-review-quiz-block" id="moderatorReviewQuizBlock" hidden>
                            <div class="meeting-sidebar-head">
                                <h2>Kiểm tra bài cũ</h2>
                            </div>
                            <div class="meeting-review-quiz-card" id="moderatorReviewQuizCard">
                                <p class="meeting-review-quiz-desc" id="moderatorReviewQuizDesc">—</p>
                                <div class="meeting-review-quiz-actions" id="moderatorReviewQuizActions"></div>
                            </div>
                            <div class="meeting-review-quiz-stats" id="moderatorReviewQuizStats" hidden>
                                <div class="meeting-review-quiz-stats-head">
                                    <strong id="moderatorReviewQuizStatsSummary">0/0 đã nộp</strong>
                                    <button class="btn btn-ghost btn-sm text-danger" type="button" id="closeReviewQuizBtn" title="Đóng kiểm tra">
                                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="meeting-review-quiz-stats-body" id="moderatorReviewQuizStatsBody"></div>
                            </div>
                        </div>
                        <div class="meeting-preset-block">
                            <div class="meeting-sidebar-head">
                                <h2>Câu hỏi soạn sẵn</h2>
                            </div>
                            <div class="meeting-preset-list" id="moderatorPresetList">
                                <p class="meeting-poll-empty">Chưa có câu hỏi soạn sẵn. Admin thêm tại quản lý phòng học.</p>
                            </div>
                        </div>
                        <div class="meeting-poll-block">
                            <div class="meeting-sidebar-head">
                                <h2>Đã phát trong buổi</h2>
                            </div>
                            <div class="meeting-poll-list" id="moderatorPollList">
                                <p class="meeting-poll-empty">Chưa phát câu hỏi nào.</p>
                            </div>
                        </div>
                    </div>
                    <div class="meeting-poll-stats" id="moderatorPollStats" hidden>
                        <div class="meeting-poll-stats-head">
                            <button class="btn btn-ghost btn-sm" type="button" id="backToPollList" title="Quay lại">
                                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                            </button>
                            <div>
                                <strong id="statsPollQuestion">—</strong>
                                <span id="statsPollSummary">0/0 đã trả lời</span>
                            </div>
                            <button class="btn btn-ghost btn-sm text-danger" type="button" id="closeActivePollBtn" title="Đóng câu hỏi">
                                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="meeting-poll-stats-table-wrap">
                            <div class="meeting-poll-stats-groups" id="moderatorPollStatsBody"></div>
                        </div>
                    </div>
                </div>
            @endif
        </aside>
    </div>

    @if (! empty($isModerator))
        <div class="meeting-pip-prompt" id="meetingPipPrompt" hidden>
            <div class="meeting-pip-prompt__card">
                <strong>Đang chia sẻ màn hình</strong>
                <p>Mở cửa sổ PiP để vẫn thấy danh sách học viên / câu hỏi khi sang PowerPoint. Jitsi giữ nguyên trên trang chính nên không bị đăng nhập trùng.</p>
                <button type="button" class="btn btn-sunny btn-with-icon" id="meetingPipPromptOpenBtn">
                    <i class="fa-solid fa-window-restore"></i>
                    <span>Mở cửa sổ theo dõi lớp</span>
                </button>
            </div>
        </div>
    @endif

    <footer class="meeting-footer{{ $isMod ? ' is-mod-hidden' : '' }}">
        @if (! $isMod)
            <div class="meeting-footer-student">
                <div class="meeting-breakout-student-status" id="studentBreakoutStatus" hidden>
                    <i class="fa-solid fa-people-group" aria-hidden="true"></i>
                    <span>Phòng thảo luận <strong id="studentBreakoutRoomLabel">—</strong></span>
                </div>
                <div class="meeting-break-status" id="studentBreakStatus" hidden>
                    <i class="fa-solid fa-person-walking-arrow-right" aria-hidden="true"></i>
                    <span>Đang ra ngoài: <strong id="studentBreakDuration">—</strong></span>
                </div>
                <button class="btn btn-warning btn-with-icon" type="button" id="breakOutBtn">
                    <i class="fa-solid fa-person-walking-arrow-right" aria-hidden="true"></i>
                    <span>Xin ra ngoài</span>
                </button>
                <button class="btn btn-success btn-with-icon" type="button" id="breakReturnBtn" hidden>
                    <i class="fa-solid fa-door-open" aria-hidden="true"></i>
                    <span>Đã quay lại</span>
                </button>
                <button class="btn btn-ghost btn-with-icon meeting-mobile-answers-btn" type="button" id="openStudentAnswersBtn">
                    <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                    <span>Câu đã trả lời</span>
                </button>
            </div>
        @endif
        <form action="{{ $leaveUrl }}" method="post" class="meeting-footer-leave-form" id="leaveForm">
            @csrf
            <button type="submit" class="btn btn-danger btn-with-icon meeting-footer-leave" id="leaveRoomBtn">
                <i class="fa-solid fa-phone-slash" aria-hidden="true"></i>
                <span>Rời phòng</span>
            </button>
        </form>
    </footer>
</div>

@if ($isMod)
    {{-- Modal Xác nhận kết thúc buổi học cho cả lớp (Figma #1591:40211 / #1591:40545) --}}
    <div class="meeting-end-modal-overlay" id="endClassModalOverlay" hidden>
        <div class="meeting-end-modal-backdrop" id="endClassModalBackdrop"></div>
        <div class="meeting-end-modal-card" role="dialog" aria-modal="true" aria-labelledby="endClassModalTitle">
            <div class="meeting-end-modal-copy">
                <h2 class="meeting-end-modal-title" id="endClassModalTitle">Kết thúc buổi học cho cả lớp?</h2>
                <p class="meeting-end-modal-desc">
                    Tất cả học viên sẽ rời phòng và buổi học của khóa {{ $courseTitle }} sẽ chuyển sang trạng thái đã kết thúc.
                </p>
            </div>
            <div class="meeting-end-modal-actions">
                <button type="button" class="meeting-end-cancel-btn" id="cancelEndClassBtn">Tiếp tục dạy</button>
                <form action="{{ $endSessionUrl }}" method="post" id="endClassForm" class="meeting-end-form">
                    @csrf
                    <button type="submit" class="meeting-end-confirm-btn" id="confirmEndClassBtn">Kết thúc</button>
                </form>
            </div>
        </div>
    </div>
@endif

@if (! $isMod && ! empty($studentReview))
    @php
        $roomReviewHighlights = \App\Models\CourseSessionReflection::HIGHLIGHT_OPTIONS;
        $roomReviewLabels = \App\Models\CourseSessionReflection::RATING_LABELS;
    @endphp
    <div
        class="sn-review-modal-backdrop"
        id="snRoomReviewBackdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="snRoomReviewModalTitle"
        hidden
    >
        <form
            class="sn-review-modal-dialog"
            id="snRoomReviewForm"
            method="POST"
            action="{{ $studentReview['store_url'] }}"
            data-rating-labels='@json($roomReviewLabels)'
            novalidate
        >
            @csrf
            <input type="hidden" name="rating" id="snRoomReviewRatingInput" value="0">

            <div class="sn-review-modal-head">
                <h2 class="sn-review-modal-title" id="snRoomReviewModalTitle">Đánh giá buổi học</h2>
                <button type="button" class="sn-review-modal-close" id="snRoomReviewCloseBtn" aria-label="Đóng">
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
                    <div class="sn-review-stars-group" id="snRoomReviewStarsGroup" role="radiogroup" aria-label="Mức độ hài lòng">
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
                    <span class="sn-review-rating-caption" id="snRoomReviewRatingCaption">Chọn số sao</span>
                </div>
            </div>

            <div class="sn-review-field">
                <span class="sn-review-label">Điểm nổi bật · chọn nhiều</span>
                <div class="sn-review-chips" id="snRoomReviewChipsGroup">
                    @foreach ($roomReviewHighlights as $option)
                        <button type="button" class="sn-review-chip" data-highlight="{{ $option }}" aria-pressed="false">{{ $option }}</button>
                    @endforeach
                </div>
            </div>

            <div class="sn-review-field">
                <textarea
                    class="sn-review-textarea"
                    id="snRoomReviewCommentInput"
                    name="comment"
                    maxlength="1000"
                    placeholder="Chia sẻ điều bạn mong muốn cải thiện"
                    aria-label="Góp ý thêm (không bắt buộc)"
                ></textarea>
            </div>

            <p class="sn-review-error" id="snRoomReviewError" role="alert" hidden></p>
            <p class="sn-review-helper">Feedback chỉ gửi tới giáo viên và trung tâm · mỗi buổi feedback 1 lần.</p>

            <div class="sn-review-modal-actions">
                <button type="button" class="sn-review-btn sn-review-btn--secondary" id="snRoomReviewCancelBtn">Để sau</button>
                <button type="submit" class="sn-review-btn sn-review-btn--primary" id="snRoomReviewSubmitBtn" disabled>Gửi đánh giá</button>
            </div>
        </form>
    </div>
@endif

<div class="meeting-poll-overlay meeting-review-quiz-overlay" id="studentReviewQuizOverlay" hidden>
    <div class="meeting-poll-modal meeting-review-quiz-modal" role="dialog" aria-modal="true" aria-labelledby="studentReviewQuizTitle">
        <div class="meeting-poll-modal-hero meeting-review-quiz-hero">
            <div class="meeting-poll-modal-icon" aria-hidden="true">
                <i class="fa-solid fa-list-check"></i>
            </div>
            <span class="meeting-poll-type-tag">Kiểm tra bài cũ</span>
            <h2 id="studentReviewQuizTitle">Trắc nghiệm kiểm tra bài cũ</h2>
            <p class="meeting-review-quiz-note">Trả lời đủ tất cả câu hỏi trước khi nộp bài.</p>
        </div>
        <div class="meeting-poll-modal-body meeting-review-quiz-body" id="studentReviewQuizBody"></div>
        <div class="meeting-poll-modal-foot meeting-review-quiz-foot" id="studentReviewQuizFoot">
            <button class="btn btn-sunny btn-with-icon meeting-poll-submit-btn" type="button" id="submitReviewQuizBtn">
                <i class="fa-solid fa-paper-plane"></i>
                <span>Nộp bài kiểm tra</span>
            </button>
        </div>
    </div>
</div>

<div class="meeting-poll-overlay" id="studentPollOverlay" hidden>
    <div class="meeting-poll-modal meeting-poll-modal-student" role="dialog" aria-modal="true" aria-labelledby="studentPollTitle">
        <div class="meeting-poll-modal-hero">
            <button class="meeting-poll-close" type="button" id="closeStudentPollBtn" aria-label="Đóng">
                <i class="fa-solid fa-xmark"></i>
            </button>
            <div class="meeting-poll-modal-icon" id="studentPollIcon" aria-hidden="true">
                <i class="fa-solid fa-circle-question"></i>
            </div>
            <span class="meeting-poll-type-tag" id="studentPollTypeTag">Câu hỏi</span>
            <p class="meeting-poll-countdown" id="studentPollCountdown" hidden>
                <i class="fa-solid fa-clock" aria-hidden="true"></i>
                <span>Còn <strong id="studentPollCountdownText">01:00</strong> để trả lời</span>
            </p>
            <h2 id="studentPollTitle">—</h2>
        </div>
        <div class="meeting-poll-modal-body" id="studentPollBody"></div>
        <div class="meeting-poll-modal-foot" id="studentPollFoot">
            <button class="btn btn-sunny btn-with-icon meeting-poll-submit-btn" type="button" id="submitPollAnswerBtn">
                <i class="fa-solid fa-paper-plane"></i>
                <span>Gửi câu trả lời</span>
            </button>
        </div>
    </div>
</div>

@if (! empty($isModerator))
    <div class="meeting-poll-overlay" id="createPollOverlay" hidden>
        <div class="meeting-poll-modal meeting-poll-modal-create" role="dialog" aria-modal="true" aria-labelledby="createPollTitle">
            <div class="meeting-poll-modal-head">
                <h2 id="createPollTitle">Tạo câu hỏi mới</h2>
                <button class="meeting-poll-close" type="button" id="closeCreatePollBtn" aria-label="Đóng">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="meeting-poll-modal-body">
                <label class="form-label" for="createPollQuestion">Nội dung câu hỏi</label>
                <textarea class="form-control" id="createPollQuestion" rows="3" placeholder="Trắc nghiệm: Câu hỏi + 4 đáp án. Điền từ: dùng ___ hoặc [...] cho chỗ trống."></textarea>
                <p class="meeting-poll-hint" id="createPollHint">Điền từ: học viên gõ từ còn thiếu vào ô trả lời.</p>

                <label class="form-label mt-3">Loại câu hỏi</label>
                <div class="meeting-poll-type-toggle">
                    <label class="meeting-poll-type-option">
                        <input type="radio" name="pollType" value="fill" checked>
                        <span><i class="fa-solid fa-i-cursor"></i> Điền từ</span>
                    </label>
                    <label class="meeting-poll-type-option">
                        <input type="radio" name="pollType" value="choice">
                        <span><i class="fa-solid fa-list"></i> Trắc nghiệm</span>
                    </label>
                </div>

                <div id="createPollOptionsWrap" hidden>
                    <label class="form-label mt-3">Các lựa chọn</label>
                    <div id="createPollOptions">
                        <input class="form-control mb-2" type="text" name="pollOption" placeholder="Lựa chọn A">
                        <input class="form-control mb-2" type="text" name="pollOption" placeholder="Lựa chọn B">
                        <input class="form-control mb-2" type="text" name="pollOption" placeholder="Lựa chọn C">
                        <input class="form-control mb-2" type="text" name="pollOption" placeholder="Lựa chọn D">
                    </div>
                </div>

                <label class="form-label mt-3">Thời gian trả lời</label>
                <div class="meeting-poll-duration-toggle" role="radiogroup" aria-label="Thời gian hiển thị câu hỏi">
                    <label class="meeting-poll-duration-option">
                        <input type="radio" name="pollDuration" value="1" checked>
                        <span>1 phút</span>
                    </label>
                    <label class="meeting-poll-duration-option">
                        <input type="radio" name="pollDuration" value="2">
                        <span>2 phút</span>
                    </label>
                    <label class="meeting-poll-duration-option">
                        <input type="radio" name="pollDuration" value="3">
                        <span>3 phút</span>
                    </label>
                    <label class="meeting-poll-duration-option">
                        <input type="radio" name="pollDuration" value="5">
                        <span>5 phút</span>
                    </label>
                </div>
            </div>
            <div class="meeting-poll-modal-foot">
                <button class="btn btn-ghost" type="button" id="cancelCreatePollBtn">Hủy</button>
                <button class="btn btn-sunny btn-with-icon" type="button" id="submitCreatePollBtn">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>Gửi cho học viên</span>
                </button>
            </div>
        </div>
    </div>

    <div class="meeting-poll-overlay" id="breakoutModalOverlay" hidden>
        <div class="meeting-poll-modal meeting-breakout-modal" role="dialog" aria-modal="true" aria-labelledby="breakoutModalTitle">
            <div class="meeting-poll-modal-head">
                <h2 id="breakoutModalTitle">Chia phòng thảo luận</h2>
                <button class="meeting-poll-close" type="button" id="closeBreakoutModalBtn" aria-label="Đóng">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="meeting-poll-modal-body">
                <p class="meeting-breakout-modal-desc" id="breakoutModalDesc">Chọn cách chia phòng: tự động ngẫu nhiên hoặc chỉ định học viên cho từng phòng.</p>
                <div class="meeting-breakout-mode" role="radiogroup" aria-label="Cách chia phòng">
                    <label class="meeting-breakout-mode-option">
                        <input type="radio" name="breakoutAssignMode" value="auto" checked>
                        <span>Tự động chia</span>
                    </label>
                    <label class="meeting-breakout-mode-option">
                        <input type="radio" name="breakoutAssignMode" value="manual">
                        <span>Chọn người cho từng phòng</span>
                    </label>
                </div>
                <div class="meeting-breakout-form-grid">
                    <label class="meeting-breakout-field">
                        <span>Số phòng</span>
                        <input type="number" id="breakoutRoomCountInput" min="2" max="12" value="4" required>
                    </label>
                    <label class="meeting-breakout-field" id="breakoutCapacityField">
                        <span>Số người / phòng</span>
                        <input type="number" id="breakoutCapacityInput" min="2" max="10" value="4" required>
                    </label>
                </div>
                <div class="meeting-breakout-manual-panel" id="breakoutManualPanel" hidden>
                    <div class="meeting-breakout-manual-head">
                        <strong>Phân học viên vào phòng</strong>
                        <span class="meeting-breakout-manual-count" id="breakoutManualStudentCount">0 học viên online</span>
                    </div>
                    <p class="meeting-breakout-manual-note">Học viên không được chọn sẽ ở lại phòng chính.</p>
                    <ul class="meeting-breakout-manual-list" id="breakoutManualAssignList"></ul>
                </div>
            </div>
            <div class="meeting-poll-modal-foot">
                <button class="btn btn-ghost" type="button" id="cancelBreakoutModalBtn">Hủy</button>
                <button class="btn btn-sunny btn-with-icon" type="button" id="startBreakoutBtn">
                    <i class="fa-solid fa-people-group"></i>
                    <span>Bắt đầu chia phòng</span>
                </button>
            </div>
        </div>
    </div>
@endif

<script>
    window.syncClassroomCsrf = function (data) {
        if (data && data.csrfHash && window.classroomRoomConfig) {
            window.classroomRoomConfig.csrfHash = data.csrfHash;
        }
    };

    window.getClassroomCsrfToken = function () {
        const cfg = window.classroomRoomConfig || {};
        return cfg.csrfHash || "";
    };

    window.classroomPostForm = async function (url, fields) {
        const cfg = window.classroomRoomConfig || {};
        const body = new URLSearchParams();
        body.set(cfg.csrfName, window.getClassroomCsrfToken());
        Object.entries(fields || {}).forEach(([key, value]) => {
            if (Array.isArray(value)) {
                value.forEach((v) => body.append(key + "[]", v));
            } else {
                body.set(key, value);
            }
        });
        const res = await fetch(url, {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: body.toString(),
        });
        const text = await res.text();
        try {
            const data = JSON.parse(text);
            window.syncClassroomCsrf(data);
            return data;
        } catch (e) {
            return {
                ok: false,
                message: res.status === 403 ? "Phiên làm việc hết hạn, hãy tải lại trang." : "Không nhận được phản hồi từ máy chủ (" + res.status + ").",
            };
        }
    };

    window.classroomRoomConfig = {
        roomId: @json($roomId),
        roomCode: @json((string) $room->room_code),
        roomTitle: @json((string) $room->title),
        courseTitle: @json($courseTitle),
        enrolledCount: {{ (int) $enrolledCount }},
        sessionStartedTs: {{ (int) $sessionStartedTs }},
        endSessionUrl: @json($endSessionUrl),
        jitsiDomain: @json($jitsiDomain),
        useJaas: @json(! empty($useJaas)),
        tokenUrl: @json($tokenUrl ?? ''),
        jitsiClientKind: "web",
        initialBreakout: {{ (int) ($breakoutIndex ?? 0) }},
        userName: @json($userName),
        userEmail: @json($userEmail ?? ''),
        userId: @json($userId ?? 0),
        jitsiDisplayName: @json($jitsiDisplayName ?? $userName),
        joinRequestStatusUrl: @json($joinRequestStatusUrl ?? ''),
        approveJoinBaseUrl: @json($approveJoinBaseUrl ?? ''),
        isModerator: @json(! empty($isModerator)),
        waitingRoomEnabled: @json(! empty($waitingRoomEnabled)),
        jaasSetupIssues: @json($jaasSetupIssues ?? []),
        pingUrl: @json($pingUrl ?? ''),
        participantsUrl: @json($participantsUrl ?? ''),
        breakOutUrl: @json($breakOutUrl ?? ''),
        breakReturnUrl: @json($breakReturnUrl ?? ''),
        breakoutStartUrl: @json($breakoutStartUrl ?? ''),
        breakoutEndUrl: @json($breakoutEndUrl ?? ''),
        breakoutJoinUrl: @json($breakoutJoinUrl ?? ''),
        breakoutMainUrl: @json($breakoutMainUrl ?? ''),
        pollFeedUrl: @json($pollFeedUrl ?? ''),
        pollCreateUrl: @json($pollCreateUrl ?? ''),
        pollBaseUrl: @json($pollBaseUrl ?? ''),
        pollPresetBaseUrl: @json($pollPresetBaseUrl ?? ''),
        reviewQuizBaseUrl: @json($reviewQuizBaseUrl ?? ''),
        leaveUrl: @json($leaveUrl ?? ''),
        dashboardUrl: @json($dashboardUrl ?? url('dashboard')),
        fullPageVideoUrl: @json($fullPageVideoUrl ?? ''),
        videoLinkUrl: @json($videoLinkUrl ?? ''),
        presenceInterval: {{ (int) $presenceInterval }},
        studentReview: @json($studentReview ?? null),
        csrfName: "_token",
        csrfHash: @json(csrf_token())
    };
</script>
@endsection

@push('scripts')
    <script src="https://{{ $jitsiDomain }}/external_api.js"></script>
    <script src="{{ asset('assets/js/annotation/coords.js') }}?v=1"></script>
    <script src="{{ asset('assets/js/annotation/store.js') }}?v=1"></script>
    <script src="{{ asset('assets/js/annotation/renderer.js') }}?v=1"></script>
    <script src="{{ asset('assets/js/annotation/sync.js') }}?v=1"></script>
    <script src="{{ asset('assets/js/annotation/toolbar.js') }}?v=1"></script>
    <script src="{{ asset('assets/js/annotation/index.js') }}?v=1"></script>
    <script src="{{ asset('assets/js/classroom-room.js') }}?v={{ @filemtime(public_path('assets/js/classroom-room.js')) ?: 35 }}"></script>
    <script src="{{ asset('assets/js/classroom-polls.js') }}?v={{ @filemtime(public_path('assets/js/classroom-polls.js')) ?: 7 }}"></script>
@endpush
