@php
    $studioTypes = \App\Support\Questions\QuestionParser::figmaQuestionTypes();
    $studioEndpoints = [
        'list' => route('admin.exercises.questions.list'),
        'show' => url('/nhap-bai-tap/cau-hoi/__SCOPE__/__TARGET__/__ID__'),
        'save' => url('/nhap-bai-tap/cau-hoi/__SCOPE__/__TARGET__/luu'),
        'destroy' => url('/nhap-bai-tap/cau-hoi/__SCOPE__/__TARGET__/__ID__/xoa'),
        'reorder' => url('/nhap-bai-tap/cau-hoi/__SCOPE__/__TARGET__/sap-xep'),
        'uploadImage' => url('/nhap-bai-tap/upload/__SCOPE__/__TARGET__/anh'),
        'uploadAudio' => url('/nhap-bai-tap/upload/__SCOPE__/__TARGET__/audio'),
    ];
@endphp

<div id="snExToast" class="sn-ex-toast" role="status" aria-live="polite" hidden>
    <span class="sn-ex-toast-ico" data-toast-ico></span>
    <span class="sn-ex-toast-msg" data-toast-msg></span>
</div>

<div id="snExDrawerOverlay" class="sn-ex-overlay" hidden aria-hidden="true">
    <div class="sn-ex-backdrop" data-ex-close></div>
    <aside class="sn-ex-drawer" role="dialog" aria-modal="true" aria-labelledby="snExDrawerTitle">
        <header class="sn-ex-drawer-head">
            <div class="sn-ex-drawer-head-main">
                <h2 id="snExDrawerTitle" class="sn-ex-drawer-title">Thêm câu hỏi</h2>
                <div id="snExDrawerSubtitle" class="sn-ex-drawer-subtitle"></div>
                <div id="snExDrawerTabs" class="sn-ex-mode-tabs" hidden>
                    <button type="button" class="sn-ex-mode-tab is-active" data-ex-tab="edit">Soạn câu hỏi</button>
                    <button type="button" class="sn-ex-mode-tab" data-ex-tab="preview">Xem trước</button>
                </div>
            </div>
            <button type="button" class="sn-ex-close-btn" data-ex-close aria-label="Đóng">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </header>

        <div id="snExDrawerBody" class="sn-ex-drawer-body"></div>

        <footer id="snExDrawerFooter" class="sn-ex-drawer-foot">
            <div id="snExFootStatus" class="sn-ex-foot-status"></div>
            <div id="snExFootActions" class="sn-ex-foot-actions"></div>
        </footer>
    </aside>
</div>

<div id="snExDeleteModal" class="sn-ex-modal-overlay" hidden aria-hidden="true">
    <div class="sn-ex-modal-backdrop" data-ex-del-cancel></div>
    <div class="sn-ex-modal" role="dialog" aria-modal="true" aria-labelledby="snExDeleteTitle">
        <h3 id="snExDeleteTitle" class="sn-ex-modal-title">Xóa câu hỏi này?</h3>
        <p id="snExDeleteDesc" class="sn-ex-modal-desc">Câu hỏi sẽ bị xóa khỏi buổi học và đồng bộ xuống các khóa đang áp dụng chương trình này. Không thể hoàn tác.</p>
        <div class="sn-ex-modal-actions">
            <button type="button" class="sn-ex-btn sn-ex-btn-ghost" data-ex-del-cancel>Hủy</button>
            <button type="button" class="sn-ex-btn sn-ex-btn-danger" data-ex-del-confirm>Xóa câu hỏi</button>
        </div>
    </div>
</div>

<script>
    window.SN_EXERCISE_STUDIO_CONFIG = {
        types: @json($studioTypes),
        endpoints: @json($studioEndpoints),
        csrf: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        logoUrl: @json(asset('assets/images/sunny-logo-icon.svg')),
    };
</script>
