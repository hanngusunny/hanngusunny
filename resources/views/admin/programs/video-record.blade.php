@extends('layouts.app', ['active' => 'programs'])

@section('title', 'Video record · '.$program->title)

@push('styles-late')
    <link rel="stylesheet" href="{{ asset('assets/css/admin-programs-figma.css') }}?v=4">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-video-record.css') }}?v=1">
@endpush

@section('content')
<main class="sn-vr-page" id="snVideoRecordPage"
    data-program-id="{{ $program->id }}"
    data-program-title="{{ $program->title }}"
    data-selected-course="{{ $selectedCourseId }}"
    data-archived="{{ $archived ? '1' : '0' }}"
    data-save-url="{{ route('admin.programs.records.save-all', $program->id) }}"
    data-program-url="{{ route('admin.programs.show', $program->id) }}"
    data-record-data="{{ json_encode($recordData, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}">
    <div class="sn-vr-toast" id="snVrToast" role="status" aria-live="polite" hidden></div>
    <section class="sn-vr-card">
        <header class="sn-vr-heading">
            <a href="{{ route('admin.programs.show', $program->id) }}" class="sn-pg-back-btn" aria-label="Về chương trình" title="Về chương trình">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9.57 5.93L3.5 12L9.57 18.07M20.5 12H3.67" stroke="#171C22" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="sn-vr-title-wrap">
                <h1 class="sn-vr-title">Video record</h1>
                <p class="sn-vr-subtitle">{{ $program->title }} · dán link video sau mỗi buổi học của từng lớp</p>
            </div>
        </header>

        <div class="sn-vr-controls">
            <label class="sn-vr-search">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="7.5" stroke="#62758D" stroke-width="1.8"/><path d="m16.5 16.5 4 4" stroke="#62758D" stroke-width="1.8" stroke-linecap="round"/></svg>
                <input id="snVrSearch" type="search" placeholder="Tìm buổi học" aria-label="Tìm buổi học">
            </label>
            <div class="sn-vr-course-picker" id="snVrCoursePicker">
                <button type="button" class="sn-vr-course-button" id="snVrCourseButton" aria-haspopup="listbox" aria-expanded="false">
                    <span><small>Lớp học</small><strong id="snVrCourseLabel">Chọn lớp để dán video</strong></span>
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m7 9 5 5 5-5" stroke="#313B47" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <div class="sn-vr-course-menu" id="snVrCourseMenu" role="listbox" aria-label="Chọn lớp" hidden></div>
            </div>
        </div>

        <section class="sn-vr-table" id="snVrTable" hidden>
            <div class="sn-vr-course-summary"><strong id="snVrSummaryTitle"></strong><span id="snVrSummaryCount"></span></div>
            <div class="sn-vr-table-head" aria-hidden="true"><span>Buổi học</span><span>Ngày học</span><span>Giờ học</span><span>Link video record</span><span>Trạng thái</span></div>
            <div class="sn-vr-rows" id="snVrRows"></div>
            <footer class="sn-vr-save-bar" id="snVrSaveBar" hidden>
                <span id="snVrDirtyCount"></span>
                <div><button type="button" class="sn-vr-button sn-vr-button--light" id="snVrCancel" aria-label="Hủy thay đổi">Hủy</button><button type="button" class="sn-vr-button sn-vr-button--orange" id="snVrSave">Lưu tất cả</button></div>
            </footer>
            <p class="sn-vr-note">Chọn lớp trước, rồi dán link cho từng buổi của lớp đó · chỉ buổi đã diễn ra mới dán được · link phải bắt đầu bằng https:// · sau khi lưu, học viên của lớp xem video trong Thư viện video.</p>
        </section>

        <section class="sn-vr-empty" id="snVrEmpty">
            <span class="sn-vr-empty-icon"><svg width="48" height="48" viewBox="0 0 48 48" fill="none" aria-hidden="true"><rect x="7" y="10" width="34" height="28" rx="7" stroke="#0D99FF" stroke-width="2"/><path d="m21 18 10 6-10 6V18Z" fill="#0D99FF"/></svg></span>
            <h2>Chọn lớp trước khi dán video</h2>
            <p>Video record được quản lý theo từng buổi học của lớp.<br>Hãy chọn một lớp để xem danh sách buổi.</p>
        </section>
    </section>
</main>
<script src="{{ asset('assets/js/admin-video-record.js') }}?v=1" defer></script>
@endsection
