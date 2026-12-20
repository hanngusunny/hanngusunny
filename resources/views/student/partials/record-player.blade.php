<div class="sn-video-frame sn-record-player" data-sn-record-player>
    <img
        class="sn-record-player-poster"
        src="{{ asset('assets/images/student-course-record-poster.png') }}"
        alt="Ảnh xem trước video ghi hình buổi học"
        loading="lazy"
    >
    <button
        type="button"
        class="sn-record-player-trigger"
        data-sn-record-play
        data-video-src="{{ $src }}"
        data-video-type="{{ $type }}"
        aria-label="Phát video ghi hình buổi học"
    >
        <img src="{{ asset('assets/images/student-course-video-circle.svg') }}" alt="" width="46" height="46">
    </button>
</div>
