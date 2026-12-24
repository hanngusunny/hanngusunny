(function () {
  var triggers = Array.prototype.slice.call(
    document.querySelectorAll('[data-pwa-install-trigger], #pwa-install-btn')
  );
  var sheet = document.getElementById('pwa-install-sheet');
  var closeBtn = document.getElementById('pwa-install-close');
  var closeX = document.getElementById('pwa-install-x');
  var titleEl = document.getElementById('pwa-install-title');
  var bodyEl = document.getElementById('pwa-install-body');

  if (triggers.length === 0) return;

  var deferred = null;

  function isStandalone() {
    try {
      if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) {
        return true;
      }
    } catch (e) {
      /* ignore */
    }
    return window.navigator.standalone === true;
  }

  function isIos() {
    var ua = window.navigator.userAgent || '';
    var iPadOs = window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1;
    return /iPhone|iPad|iPod/i.test(ua) || iPadOs;
  }

  function isMobileBrowser() {
    var ua = window.navigator.userAgent || '';
    return isIos() || /Android|Mobile/i.test(ua) || (window.innerWidth > 0 && window.innerWidth <= 900);
  }

  function syncTriggerVisibility() {
    var standalone = isStandalone();
    var mobile = isMobileBrowser();

    triggers.forEach(function (el) {
      var mode = el.getAttribute('data-pwa-install-trigger') || '';
      var group = el.closest('[data-pwa-install-group]');
      var visible = !standalone && (mode !== 'mobile-only' || Boolean(deferred) || mobile);

      el.hidden = !visible;
      if (group) {
        group.hidden = !visible;
      }
    });
  }

  function showSheet(title, html) {
    if (!sheet || !titleEl || !bodyEl) return;
    titleEl.textContent = title;
    bodyEl.innerHTML = html;
    sheet.hidden = false;
    document.body.classList.add('overflow-hidden');
  }

  function hideSheet() {
    if (!sheet) return;
    sheet.hidden = true;
    document.body.classList.remove('overflow-hidden');
  }

  function openInstallGuide() {
    if (deferred) {
      var promptEvent = deferred;
      deferred = null;
      promptEvent.prompt();
      promptEvent.userChoice.finally(function () {
        syncTriggerVisibility();
      });
      return;
    }

    if (isIos()) {
      showSheet(
        'Cài ra màn hình chính (iOS)',
        '<ol>' +
          '<li>Mở trang này bằng trình duyệt <strong>Safari</strong>.</li>' +
          '<li>Bấm nút <strong>Chia sẻ</strong> <span aria-hidden="true">(biểu tượng mũi tên lên)</span> trên thanh Safari.</li>' +
          '<li>Cuộn xuống và chọn <strong>Thêm vào Màn hình chính</strong> (Add to Home Screen), rồi bấm <strong>Thêm</strong>.</li>' +
        '</ol>'
      );
      return;
    }

    showSheet(
      'Cài ứng dụng Hàn Ngữ SUNNY',
      '<ol>' +
        '<li>Mở menu trình duyệt (biểu tượng <strong>⋮</strong> ở góc trên phải trên Chrome Android).</li>' +
        '<li>Chọn <strong>Cài đặt ứng dụng</strong> hoặc <strong>Thêm vào màn hình chính</strong>.</li>' +
        '<li>Xác nhận <strong>Cài đặt</strong> để mở ứng dụng toàn màn hình như app.</li>' +
      '</ol>'
    );
  }

  triggers.forEach(function (el) {
    el.addEventListener('click', function (event) {
      event.preventDefault();
      var drop = el.closest('details.os-drop[open]');
      if (drop) drop.removeAttribute('open');
      openInstallGuide();
    });
  });

  if (closeBtn) closeBtn.addEventListener('click', hideSheet);
  if (closeX) closeX.addEventListener('click', hideSheet);
  if (sheet) {
    sheet.addEventListener('click', function (event) {
      if (event.target === sheet) hideSheet();
    });
  }
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && sheet && !sheet.hidden) {
      hideSheet();
    }
  });

  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferred = event;
    syncTriggerVisibility();
  });

  window.addEventListener('appinstalled', function () {
    deferred = null;
    hideSheet();
    syncTriggerVisibility();
  });

  if (window.matchMedia) {
    try {
      var mq = window.matchMedia('(display-mode: standalone)');
      if (typeof mq.addEventListener === 'function') {
        mq.addEventListener('change', syncTriggerVisibility);
      } else if (typeof mq.addListener === 'function') {
        mq.addListener(syncTriggerVisibility);
      }
    } catch (e) {
      /* ignore */
    }
  }

  syncTriggerVisibility();
})();
