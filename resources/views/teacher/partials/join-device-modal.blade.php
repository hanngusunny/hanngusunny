@php
    $defaultTeacherName = trim((string) ($teacherMeta['name'] ?? auth()->user()?->name ?? 'Giáo viên'));
    $defaultTeacherInitials = trim((string) ($teacherMeta['initials'] ?? 'GV'));
@endphp

{{-- Modal Kiểm tra thiết bị trước khi vào lớp (Figma #1594:150289 / #1904:165973 / #1536:12351) --}}
<div
    class="sn-td-modal"
    id="snTdJoinDeviceModal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="snTdJoinModalTitle"
    data-student-mode="{{ ! empty($studentMode) ? '1' : '0' }}"
    data-confirm-label="{{ ! empty($studentMode) ? 'Vào lớp' : 'Mở phòng học' }}"
    hidden
>
    <div class="sn-td-modal-backdrop" data-modal-backdrop></div>

    <div class="sn-td-modal-card" role="document">
        <div class="sn-m-sheet-handle" aria-hidden="true"><span></span></div>
        <header class="sn-td-modal-head">
            <h2 class="sn-td-modal-title" id="snTdJoinModalTitle">Kiểm tra thiết bị trước khi vào lớp</h2>
            <p class="sn-td-modal-subtitle" data-modal-subtitle></p>
        </header>

        {{-- State 1: Xin quyền truy cập Camera & Micro --}}
        <div class="sn-td-modal-view" data-modal-view="permission" hidden>
            <div class="sn-td-modal-state-box sn-td-modal-state-box--info">
                <span class="sn-td-modal-state-ico sn-td-modal-state-ico--info" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none">
                        <path d="M12.53 20.42H6.21C3.05 20.42 2 18.32 2 16.21V7.79C2 4.63 3.05 3.58 6.21 3.58H12.53C15.69 3.58 16.74 4.63 16.74 7.79V16.21C16.74 19.37 15.68 20.42 12.53 20.42Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M19.52 17.1L16.74 15.15V8.84L19.52 6.89C20.88 5.94 22 6.52 22 8.19V15.81C22 17.48 20.88 18.06 19.52 17.1Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <p class="sn-td-modal-state-title">SUNNY cần dùng camera và micro</p>
                <p class="sn-td-modal-state-desc">{{ ! empty($studentMode) ? 'Cho phép camera và micro để giáo viên, các bạn trong lớp có thể nhìn và nghe bạn.' : 'Để học viên nhìn và nghe bạn trong giờ học.' }} Trình duyệt sẽ hỏi quyền ngay sau khi bạn bấm Cho phép.</p>
            </div>

            <p class="sn-td-modal-footnote">Có thể bật / tắt camera và micro bất cứ lúc nào trong lớp.</p>

            <footer class="sn-td-modal-foot">
                <button type="button" class="sn-td-cta sn-td-cta--tertiary" data-modal-join-muted>
                    <span>Vào lớp không bật cam/mic</span>
                </button>
                <button type="button" class="sn-td-cta sn-td-cta--primary" data-modal-request-permission>
                    <span>Cho phép</span>
                </button>
            </footer>
        </div>

        {{-- State 2: Kiểm tra thiết bị (Cam/Mic bật & tắt — Figma #1594:150289 & #1904:165973) --}}
        <div class="sn-td-modal-view" data-modal-view="preview">
            <div class="sn-td-modal-stage" data-modal-stage>
                <video
                    class="sn-td-modal-video"
                    data-modal-video
                    autoplay
                    playsinline
                    muted
                    hidden
                ></video>

                <div class="sn-td-modal-avatar-fallback" data-modal-avatar-wrap>
                    <span class="sn-td-modal-avatar-circle" data-modal-initials>{{ $defaultTeacherInitials }}</span>
                    <p class="sn-td-modal-avatar-name" data-modal-teacher-name>{{ $defaultTeacherName }}</p>
                </div>

                <div class="sn-td-modal-controls">
                    <button
                        type="button"
                        class="sn-td-modal-circle-btn"
                        data-modal-toggle-mic
                        aria-label="Tắt micro"
                        aria-pressed="true"
                        title="Bật / tắt micro"
                    >
                        <svg class="sn-td-ico-on" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 15.5C14.21 15.5 16 13.71 16 11.5V6C16 3.79 14.21 2 12 2C9.79 2 8 3.79 8 6V11.5C8 13.71 9.79 15.5 12 15.5Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M4.35 9.65V11.35C4.35 15.57 7.78 19 12 19C16.22 19 19.65 15.57 19.65 11.35V9.65" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M12 19V22" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <svg class="sn-td-ico-off" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M16 6.3V6C16 3.79 14.21 2 12 2C9.79 2 8 3.79 8 6V11" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M9.04 14.19C9.77 15 10.83 15.5 12 15.5C14.21 15.5 16 13.71 16 11.5V11" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M6.78 16.95C8.15 18.22 9.98 19 12 19C16.22 19 19.65 15.57 19.65 11.35V9.65" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M4.35 9.65V11.35C4.35 12.41 4.56 13.41 4.95 14.33" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M21.5 2.5L2.5 21.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M12 19V22" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>

                    <button
                        type="button"
                        class="sn-td-modal-circle-btn"
                        data-modal-toggle-cam
                        aria-label="Tắt camera"
                        aria-pressed="true"
                        title="Bật / tắt camera"
                    >
                        <svg class="sn-td-ico-on" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12.53 20.42H6.21C3.05 20.42 2 18.32 2 16.21V7.79C2 4.63 3.05 3.58 6.21 3.58H12.53C15.69 3.58 16.74 4.63 16.74 7.79V16.21C16.74 19.37 15.68 20.42 12.53 20.42Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M19.52 17.1L16.74 15.15V8.84L19.52 6.89C20.88 5.94 22 6.52 22 8.19V15.81C22 17.48 20.88 18.06 19.52 17.1Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <svg class="sn-td-ico-off" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M16.63 7.58C16.63 7.58 16.66 6.63 16.63 6.32C16.46 4.28 15.13 3.58 12.52 3.58H6.21C3.05 3.58 2 4.63 2 7.79V16.21C2 17.47 2.38 18.74 3.37 19.55L4 20" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M16.74 10.95V16.21C16.74 19.37 15.69 20.42 12.53 20.42H7.26" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M22 6.74V15.81C22 17.48 20.88 18.06 19.52 17.1L16.74 15.15" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M22.02 2.19L2.02 22.19" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="sn-td-modal-devices">
                <label class="sn-td-modal-field" for="snTdCameraSelect">
                    <span class="sn-td-modal-field-label">Camera</span>
                    <select class="sn-td-modal-select" id="snTdCameraSelect" data-modal-camera-select>
                        <option value="">Camera mặc định</option>
                    </select>
                    <svg class="sn-td-modal-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M19.92 8.95L13.4 15.47C12.63 16.24 11.37 16.24 10.6 15.47L4.08 8.95" stroke="currentColor" stroke-width="1.8" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </label>

                <label class="sn-td-modal-field" for="snTdMicSelect">
                    <span class="sn-td-modal-field-label">Micro</span>
                    <select class="sn-td-modal-select" id="snTdMicSelect" data-modal-mic-select>
                        <option value="">Micro mặc định</option>
                    </select>
                    <svg class="sn-td-modal-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M19.92 8.95L13.4 15.47C12.63 16.24 11.37 16.24 10.6 15.47L4.08 8.95" stroke="currentColor" stroke-width="1.8" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </label>
            </div>

            <div class="sn-td-audio-check" data-modal-audio-check>
                <div class="sn-td-mic-meter-wrap">
                    <div class="sn-td-mic-meter-head">
                        <span class="sn-td-mic-meter-label" data-modal-mic-status>Nói thử để kiểm tra micro…</span>
                    </div>
                    <div class="sn-td-mic-meter-track" aria-hidden="true">
                        <div class="sn-td-mic-meter-fill" data-modal-mic-meter></div>
                    </div>
                </div>
                <button type="button" class="sn-td-speaker-test-btn" data-modal-test-speaker title="Phát âm thanh kiểm tra loa/tai nghe">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M11 5L6 9H2V15H6L11 19V5Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M15.54 8.46C16.4774 9.39764 17.004 10.6692 17.004 11.995C17.004 13.3208 16.4774 14.5924 15.54 15.53" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                        <path d="M19.07 4.93C20.9447 6.80527 21.9979 9.34836 21.9979 12C21.9979 14.6516 20.9447 17.1947 19.07 19.07" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>
                    <span>Thử loa</span>
                </button>
            </div>

            <p class="sn-td-modal-device-alert" data-modal-device-note hidden></p>
            <p class="sn-td-modal-footnote">Có thể bật / tắt camera và micro bất cứ lúc nào trong lớp.</p>

            <footer class="sn-td-modal-foot">
                <button type="button" class="sn-td-cta sn-td-cta--tertiary" data-modal-cancel>
                    <span>Hủy</span>
                </button>
                <button type="button" class="sn-td-cta sn-td-cta--primary" data-modal-confirm>
                    <span class="sn-td-cta-label">{{ ! empty($studentMode) ? 'Vào lớp' : 'Mở phòng học' }}</span>
                    <svg class="sn-td-cta-spinner" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 3V6M12 18V21M4.93 4.93L7.05 7.05M16.95 16.95L19.07 19.07M3 12H6M18 12H21M4.93 19.07L7.05 16.95M16.95 7.05L19.07 4.93" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </button>
            </footer>
        </div>

        {{-- State 3: Chưa cấp quyền Camera / Micro --}}
        <div class="sn-td-modal-view" data-modal-view="denied" hidden>
            <div class="sn-td-modal-state-box sn-td-modal-state-box--error">
                <span class="sn-td-modal-state-ico sn-td-modal-state-ico--error" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none">
                        <path d="M16.63 7.58C16.63 7.58 16.66 6.63 16.63 6.32C16.46 4.28 15.13 3.58 12.52 3.58H6.21C3.05 3.58 2 4.63 2 7.79V16.21C2 17.47 2.38 18.74 3.37 19.55L4 20" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M16.74 10.95V16.21C16.74 19.37 15.69 20.42 12.53 20.42H7.26" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M22 6.74V15.81C22 17.48 20.88 18.06 19.52 17.1L16.74 15.15" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M22.02 2.19L2.02 22.19" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <p class="sn-td-modal-state-title sn-td-modal-state-title--error">Trình duyệt chưa cho phép dùng camera và micro</p>
                <p class="sn-td-modal-state-desc">Bấm biểu tượng ổ khóa trên thanh địa chỉ → chọn Cho phép Camera và Micro → bấm Thử lại.</p>
            </div>

            <p class="sn-td-modal-footnote">Bạn vẫn có thể mở phòng học ngay mà chưa bật camera và micro.</p>

            <footer class="sn-td-modal-foot">
                <button type="button" class="sn-td-cta sn-td-cta--tertiary" data-modal-join-muted>
                    <span>Vào lớp không bật cam/mic</span>
                </button>
                <button type="button" class="sn-td-cta sn-td-cta--primary" data-modal-retry-permission>
                    <span>Thử lại</span>
                </button>
            </footer>
        </div>
    </div>
</div>
