<div id="pwa-install-sheet" class="sn-modal-backdrop sn-pwa-install-backdrop" hidden>
    <div class="sn-modal-dialog sn-pwa-install-dialog" role="dialog" aria-modal="true" aria-labelledby="pwa-install-title">
        <div class="sn-modal-header">
            <h2 id="pwa-install-title" class="sn-modal-title">Cài ứng dụng Hàn Ngữ SUNNY</h2>
            <button type="button" id="pwa-install-x" class="sn-pwa-install-x" aria-label="Đóng">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
        <div class="sn-modal-body">
            <div class="sn-pwa-install-brand">
                <img src="{{ asset('assets/images/pwa-icon-180.png') }}?v={{ @filemtime(public_path('assets/images/pwa-icon-180.png')) ?: 1 }}" alt="Hàn Ngữ SUNNY" width="52" height="52">
                <div>
                    <strong>Hàn Ngữ SUNNY</strong>
                    <span>Mở nhanh toàn màn hình giống ứng dụng điện thoại</span>
                </div>
            </div>
            <div id="pwa-install-body" class="sn-pwa-install-steps"></div>
        </div>
        <div class="sn-modal-footer">
            <button type="button" id="pwa-install-close" class="sn-pwa-install-ok">Đã hiểu</button>
        </div>
    </div>
</div>
