{{-- Shared Read-Only Detail Drawer (#1337:79918, #1335:89543, #1337:80333, #1337:80587) --}}
<div class="act-overlay" id="act-detail-drawer" hidden aria-hidden="true">
    <div class="act-backdrop" data-act-close-drawer></div>
    <aside class="act-drawer" role="dialog" aria-modal="true" aria-labelledby="act-drawer-title">
        <header class="act-drawer-head">
            <h2 class="act-drawer-title" id="act-drawer-title">Chi tiết</h2>
            <div class="act-drawer-head-right">
                <span class="act-readonly-badge">Chỉ xem</span>
                <button type="button" class="act-close-btn" data-act-close-drawer aria-label="Đóng">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <circle cx="12" cy="12" r="9.5"/>
                        <line x1="15" y1="9" x2="9" y2="15"/>
                        <line x1="9" y1="9" x2="15" y2="15"/>
                    </svg>
                </button>
            </div>
        </header>

        <div class="act-drawer-body" id="act-drawer-body" aria-live="polite" aria-busy="false">
            {{-- Rendered dynamically by admin-activity-figma.js --}}
        </div>

        <footer class="act-drawer-foot">
            <div class="act-drawer-lock-note">
                <span class="act-lock-ico" aria-hidden="true">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4" y="11" width="16" height="10" rx="2"/>
                        <path d="M8 11V7a4 4 0 0 1 8 0v4"/>
                    </svg>
                </span>
                <span id="act-drawer-note">Admin chỉ xem thông tin, không chỉnh sửa.</span>
            </div>
            <div class="act-drawer-foot-actions">
                <a href="#" class="act-legacy-link" id="act-drawer-legacy-link" hidden>Xem đầy đủ</a>
                <button type="button" class="act-btn-close" data-act-close-drawer>Đóng</button>
            </div>
        </footer>
    </aside>
</div>
