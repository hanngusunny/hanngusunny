(() => {
    document.documentElement.classList.remove('os-css-pending');

    const hideBrokenAvatar = (img) => {
        if (!(img instanceof HTMLImageElement) || !img.hasAttribute('data-user-avatar-img')) {
            return;
        }

        img.hidden = true;
        img.removeAttribute('src');
        img.closest('[data-user-avatar]')?.classList.add('is-fallback');
    };

    document.addEventListener('error', (event) => {
        hideBrokenAvatar(event.target);
    }, true);

    document.querySelectorAll('[data-user-avatar-img]').forEach((img) => {
        if (img instanceof HTMLImageElement && img.getAttribute('src') && img.complete && img.naturalWidth === 0) {
            hideBrokenAvatar(img);
        }
    });

    const toastRoot = () => document.getElementById('toast-root');
    const drawer = () => document.getElementById('drawer');
    const panel = () => document.getElementById('drawer-panel');
    const body = () => document.getElementById('drawer-body');
    const title = () => document.getElementById('drawer-title');

    const toastIcons = {
        success: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.5" stroke="currentColor" stroke-width="1.65"/><path d="M8.2 12.2l2.5 2.5 5.1-5.2" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        error: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.5" stroke="currentColor" stroke-width="1.65"/><path d="M12 7.8v5.2" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/><circle cx="12" cy="16.2" r="1.05" fill="currentColor"/></svg>',
        warning: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.5" stroke="currentColor" stroke-width="1.65"/><path d="M12 7.8v5.2" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/><circle cx="12" cy="16.2" r="1.05" fill="currentColor"/></svg>',
        info: '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.5" stroke="currentColor" stroke-width="1.65"/><path d="M8.2 12.2l2.5 2.5 5.1-5.2" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    };

    let activeToastTimer = null;

    function toast(type, message) {
        const root = toastRoot();
        const text = String(message ?? '').trim();
        if (!root || !text) {
            return;
        }

        const normalized = Object.prototype.hasOwnProperty.call(toastIcons, type) ? type : 'info';

        if (activeToastTimer) {
            window.clearTimeout(activeToastTimer);
            activeToastTimer = null;
        }
        root.innerHTML = '';

        const item = document.createElement('div');
        item.className = `sn-toast sn-toast--${normalized}`;
        item.setAttribute('role', 'status');
        item.setAttribute('title', text);

        const iconWrap = document.createElement('span');
        iconWrap.className = 'sn-toast-icon';
        iconWrap.setAttribute('aria-hidden', 'true');
        iconWrap.innerHTML = toastIcons[normalized];

        const msgWrap = document.createElement('span');
        msgWrap.className = 'sn-toast-message';
        msgWrap.textContent = text;

        item.appendChild(iconWrap);
        item.appendChild(msgWrap);

        const dismiss = () => {
            if (!item.parentNode) return;
            item.classList.add('is-leaving');
            window.setTimeout(() => item.remove(), 220);
        };

        item.addEventListener('click', dismiss);
        root.appendChild(item);

        activeToastTimer = window.setTimeout(dismiss, 4200);
    }

    function openDrawer(options) {
        if (!drawer() || !panel() || !body()) {
            return;
        }
        if (title()) {
            title().textContent = options.title || 'Chi tiết';
        }
        body().innerHTML = options.html || '';
        drawer().classList.remove('hidden');
        requestAnimationFrame(() => panel().classList.remove('translate-x-full'));
        document.body.classList.add('overflow-hidden');
    }

    function closeDrawer() {
        if (!drawer() || !panel()) {
            return;
        }
        panel().classList.add('translate-x-full');
        document.body.classList.remove('overflow-hidden');
        setTimeout(() => drawer().classList.add('hidden'), 200);
    }

    document.addEventListener('click', (event) => {
        if (event.target.closest('.js-drawer-close') || event.target.closest('#drawer-backdrop')) {
            closeDrawer();
            return;
        }
        const openBtn = event.target.closest('[data-open-drawer]');
        if (openBtn && !openBtn.closest('#snTcDetailPage')) {
            openDrawer({
                title: openBtn.dataset.openDrawer || 'Chi tiết',
                html: document.getElementById(openBtn.dataset.drawerTarget)?.innerHTML || '<div class="p-5 text-sm text-slate-600">Nội dung mẫu.</div>',
            });
            return;
        }
        const toastBtn = event.target.closest('[data-toast]');
        if (toastBtn) {
            toast(toastBtn.dataset.toast || 'success', toastBtn.dataset.message || 'Thao tác mẫu đã chạy.');
        }
    });

    document.addEventListener('click', (event) => {
        const tab = event.target.closest('.js-tab');
        if (tab) {
            const group = tab.dataset.tabGroup;
            document.querySelectorAll(`.js-tab[data-tab-group="${group}"]`).forEach((el) => {
                el.classList.toggle('is-on', el === tab);
                el.classList.toggle('border-transparent', el !== tab);
            });
            return;
        }

        const statusTab = event.target.closest('.js-task-status-tab');
        if (statusTab) {
            document.querySelectorAll('.js-task-status-tab').forEach((el) => {
                el.classList.remove('border-indigo-600', 'text-indigo-600', 'border-blue-600', 'text-blue-600', 'border-amber-600', 'text-amber-600', 'border-emerald-600', 'text-emerald-600', 'border-slate-700', 'text-slate-800');
                el.classList.add('border-transparent', 'text-slate-500');
            });
            const tones = {
                todo: ['border-indigo-600', 'text-indigo-600'],
                processing: ['border-blue-600', 'text-blue-600'],
                pending_review: ['border-amber-600', 'text-amber-600'],
                completed: ['border-emerald-600', 'text-emerald-600'],
                archived: ['border-slate-700', 'text-slate-800'],
            };
            statusTab.classList.remove('border-transparent', 'text-slate-500');
            (tones[statusTab.dataset.status] || tones.processing).forEach((cls) => statusTab.classList.add(cls));
            return;
        }

        const chip = event.target.closest('.js-work-view-tab');
        if (chip) {
            document.querySelectorAll('.js-work-view-tab').forEach((el) => {
                el.classList.toggle('bg-blue-600', el === chip);
                el.classList.toggle('text-white', el === chip);
                el.classList.toggle('shadow-sm', el === chip);
                el.classList.toggle('bg-slate-100', el !== chip);
                el.classList.toggle('text-slate-600', el !== chip);
            });
            return;
        }

        const kcTab = event.target.closest('.kc-status-tab');
        if (kcTab) {
            document.querySelectorAll('.kc-status-tab').forEach((el) => el.classList.toggle('is-on', el === kcTab));
            return;
        }

        const ccType = event.target.closest('.cc-type');
        if (ccType) {
            document.querySelectorAll('.cc-type').forEach((el) => el.classList.toggle('is-on', el === ccType));
        }
    });

    window.TemplateUI = { toast, openDrawer, closeDrawer };
})();
