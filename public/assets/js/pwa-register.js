(function () {
  var RELOAD_GUARD_KEY = 'sunny_pwa_sw_reload_ts';
  var RELOAD_COOLDOWN_MS = 15000;
  var UPDATE_CHECK_INTERVAL_MS = 180000;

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

  function syncStandaloneClass() {
    var active = isStandalone();
    document.documentElement.classList.toggle('is-pwa-standalone', active);
    return active;
  }

  syncStandaloneClass();

  if (window.matchMedia) {
    try {
      var mq = window.matchMedia('(display-mode: standalone)');
      if (typeof mq.addEventListener === 'function') {
        mq.addEventListener('change', syncStandaloneClass);
      } else if (typeof mq.addListener === 'function') {
        mq.addListener(syncStandaloneClass);
      }
    } catch (e) {
      /* ignore */
    }
  }

  function isSensitiveSession() {
    if (!document.body) return false;
    if (document.body.classList.contains('page-classroom-room')) return true;
    if (document.body.classList.contains('is-exam-focus')) return true;
    if (document.querySelector('.sn-exam-focus-mode')) return true;
    if (document.querySelector('form[data-assessment-leave-guard]')) return true;
    return false;
  }

  function canReloadOnce() {
    try {
      var last = Number(window.sessionStorage.getItem(RELOAD_GUARD_KEY) || 0);
      var now = Date.now();
      if (last > 0 && now - last < RELOAD_COOLDOWN_MS) {
        return false;
      }
      window.sessionStorage.setItem(RELOAD_GUARD_KEY, String(now));
      return true;
    } catch (e) {
      return false;
    }
  }

  function bindStandaloneBackButtons() {
    document.addEventListener('click', function (event) {
      var btn = event.target.closest('[data-pwa-back]');
      if (!btn) return;
      event.preventDefault();

      var fallback = btn.getAttribute('data-pwa-back-fallback') || '/';
      var ref = document.referrer || '';
      var sameOriginRef = false;
      if (ref) {
        try {
          var refUrl = new URL(ref, window.location.origin);
          sameOriginRef =
            refUrl.origin === window.location.origin &&
            refUrl.href !== window.location.href &&
            refUrl.pathname !== '/' &&
            refUrl.pathname !== '/dang-nhap' &&
            !refUrl.pathname.startsWith('/app');
        } catch (e) {
          sameOriginRef = false;
        }
      }

      if (window.history.length > 1 && sameOriginRef) {
        window.history.back();
        return;
      }

      window.location.assign(fallback);
    });
  }

  bindStandaloneBackButtons();

  if (!('serviceWorker' in navigator)) {
    return;
  }

  var cfg = window.__SUNNY_PWA__ || {};
  var swUrl = cfg.swUrl || '/sw.js';
  var scope = cfg.scope || '/';
  var hadController = Boolean(navigator.serviceWorker.controller);
  var reloading = false;
  var lastUpdateCheck = 0;

  function triggerWaitingActivation(reg) {
    if (!reg || !reg.waiting) return;
    if (isSensitiveSession()) return;
    try {
      reg.waiting.postMessage({ type: 'SKIP_WAITING' });
    } catch (e) {
      /* ignore */
    }
  }

  function checkForUpdate(reg) {
    if (!reg) return;
    var now = Date.now();
    if (now - lastUpdateCheck < UPDATE_CHECK_INTERVAL_MS) {
      return;
    }
    lastUpdateCheck = now;
    reg.update().catch(function () {});
  }

  navigator.serviceWorker.addEventListener('controllerchange', function () {
    if (!hadController || reloading) {
      hadController = true;
      return;
    }

    if (isSensitiveSession()) {
      if (window.TemplateUI && typeof window.TemplateUI.toast === 'function') {
        window.TemplateUI.toast('info', 'Ứng dụng đã có phiên bản mới. Tải lại sau khi hoàn tất phiên học.');
      }
      return;
    }

    if (!canReloadOnce()) {
      return;
    }

    reloading = true;
    window.location.reload();
  });

  function unregisterLegacyAppWorkers() {
    if (typeof navigator.serviceWorker.getRegistrations !== 'function') {
      return Promise.resolve();
    }
    return navigator.serviceWorker
      .getRegistrations()
      .then(function (regs) {
        return Promise.all(
          regs
            .filter(function (reg) {
              try {
                var p = new URL(reg.scope).pathname.replace(/\/+$/, '');
                return p === '/app' || p.endsWith('/app');
              } catch (e) {
                return false;
              }
            })
            .map(function (reg) {
              return reg.unregister().catch(function () {});
            })
        );
      })
      .catch(function () {});
  }

  function registerRootWorker() {
    unregisterLegacyAppWorkers().finally(function () {
      navigator.serviceWorker
        .register(swUrl, { scope: scope, updateViaCache: 'none' })
        .then(function (reg) {
          lastUpdateCheck = Date.now();

          if (reg.waiting && navigator.serviceWorker.controller) {
            triggerWaitingActivation(reg);
          }

          reg.addEventListener('updatefound', function () {
            var worker = reg.installing;
            if (!worker) return;
            worker.addEventListener('statechange', function () {
              if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                triggerWaitingActivation(reg);
              }
            });
          });

          document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
              checkForUpdate(reg);
            }
          });

          window.addEventListener('online', function () {
            lastUpdateCheck = 0;
            checkForUpdate(reg);
          });
        })
        .catch(function () {});
    });
  }

  if (document.readyState === 'complete') {
    registerRootWorker();
  } else {
    window.addEventListener('load', registerRootWorker, { once: true });
  }
})();
