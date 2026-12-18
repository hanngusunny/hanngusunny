(function () {
    'use strict';

    const cfgEl = document.getElementById('act-page-config');
    if (!cfgEl) return;

    document.querySelectorAll('.act-avatar--img[data-avatar-fallback]').forEach((avatar) => {
        const replaceWithInitials = () => {
            const fallback = document.createElement('span');
            const tone = avatar.dataset.avatarTone || 'blue';
            fallback.className = `act-avatar act-avatar--${tone}`;
            fallback.textContent = avatar.dataset.avatarFallback || '';
            avatar.replaceWith(fallback);
        };
        avatar.addEventListener('error', replaceWithInitials, { once: true });
        if (avatar.complete && avatar.naturalWidth === 0) replaceWithInitials();
    });

    let config = {};
    try {
        config = JSON.parse(cfgEl.textContent || '{}');
    } catch (e) {
        return;
    }

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /* ----------------------------------------------------------------------
     * Toolbar: Search Clear + Role / Course / Class / Week Popovers
     * -------------------------------------------------------------------- */
    const filterForm = document.getElementById('act-filter-form');
    const searchInput = document.getElementById('act-search-input');
    const searchClear = document.getElementById('act-search-clear');
    const roleInput = document.getElementById('act-role-input');
    const programInput = document.getElementById('act-program-input');
    const courseInput = document.getElementById('act-course-input');
    const weekInput = document.getElementById('act-week-input');

    function closeAllDropdowns(exceptWrap) {
        document.querySelectorAll('[data-act-dropdown]').forEach((wrap) => {
            if (wrap === exceptWrap) return;
            const trigger = wrap.querySelector('[data-act-dropdown-trigger]');
            const menu = wrap.querySelector('[data-act-dropdown-menu]');
            if (trigger) trigger.setAttribute('aria-expanded', 'false');
            if (menu) menu.hidden = true;
        });
    }

    if (searchInput && searchClear) {
        searchInput.addEventListener('input', () => {
            searchClear.hidden = searchInput.value.trim() === '';
        });
        searchClear.addEventListener('click', () => {
            searchInput.value = '';
            searchClear.hidden = true;
            if (filterForm) filterForm.submit();
        });
    }

    document.querySelectorAll('[data-act-dropdown]').forEach((wrap) => {
        const trigger = wrap.querySelector('[data-act-dropdown-trigger]');
        const menu = wrap.querySelector('[data-act-dropdown-menu]');
        if (!trigger || !menu) return;

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const willOpen = menu.hidden;
            closeAllDropdowns(willOpen ? wrap : null);
            menu.hidden = !willOpen;
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });
    });

    document.querySelectorAll('[data-act-pick-role]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (roleInput) roleInput.value = btn.getAttribute('data-act-pick-role') || '';
            if (filterForm) filterForm.submit();
        });
    });

    document.querySelectorAll('[data-act-pick-course]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (courseInput) courseInput.value = btn.getAttribute('data-act-pick-course') || '';
            if (filterForm) filterForm.submit();
        });
    });

    document.querySelectorAll('[data-act-pick-program]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (programInput) programInput.value = btn.getAttribute('data-act-pick-program') || '';
            if (courseInput) courseInput.value = '';
            if (filterForm) filterForm.submit();
        });
    });

    document.querySelectorAll('[data-act-pick-week]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (weekInput) weekInput.value = btn.getAttribute('data-act-pick-week') || '';
            if (filterForm) filterForm.submit();
        });
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('[data-act-dropdown]')) {
            closeAllDropdowns(null);
        }
    });

    /* ----------------------------------------------------------------------
     * Shared Read-Only Detail Drawer
     * -------------------------------------------------------------------- */
    const drawerOverlay = document.getElementById('act-detail-drawer');
    const drawerTitle = document.getElementById('act-drawer-title');
    const drawerBody = document.getElementById('act-drawer-body');
    const drawerNote = document.getElementById('act-drawer-note');
    const drawerLegacyLink = document.getElementById('act-drawer-legacy-link');
    const drawerFocusReturn = new WeakMap();
    let activeDetailRequest = null;
    let detailRequestId = 0;

    function drawerFocusableElements() {
        if (!drawerOverlay) return [];
        return Array.from(drawerOverlay.querySelectorAll(
            'a[href]:not([hidden]), button:not([disabled]):not([hidden]), input:not([disabled]):not([hidden]), select:not([disabled]):not([hidden]), [tabindex]:not([tabindex="-1"]):not([hidden])'
        )).filter((element) => element.getClientRects().length > 0);
    }

    function openDrawer(initialTitle, returnTarget = document.activeElement) {
        if (!drawerOverlay) return;
        if (activeDetailRequest) activeDetailRequest.abort();
        drawerFocusReturn.set(drawerOverlay, returnTarget);
        if (drawerTitle && initialTitle) drawerTitle.textContent = initialTitle;
        if (drawerLegacyLink) drawerLegacyLink.hidden = true;
        if (drawerBody) {
            drawerBody.setAttribute('aria-busy', 'true');
            drawerBody.innerHTML = `
                <div class="act-loading" role="status" aria-label="Đang tải chi tiết">
                    <div class="act-skeleton"></div>
                    <div class="act-skeleton"></div>
                </div>
            `;
        }
        drawerOverlay.hidden = false;
        drawerOverlay.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        drawerOverlay.querySelector('.act-close-btn')?.focus();
    }

    function closeDrawer() {
        if (!drawerOverlay) return;
        detailRequestId++;
        if (activeDetailRequest) {
            activeDetailRequest.abort();
            activeDetailRequest = null;
        }
        drawerOverlay.hidden = true;
        drawerOverlay.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        const returnTarget = drawerFocusReturn.get(drawerOverlay);
        if (returnTarget instanceof HTMLElement && returnTarget.isConnected) returnTarget.focus();
    }

    function renderInfoCard(infoRows) {
        const rowsHtml = (infoRows || []).map((row) => {
            const valHtml = row.pill
                ? `<span class="act-info-pill">${esc(row.value)}</span>`
                : `<span class="act-info-val">${esc(row.value)}</span>`;
            return `
                <div class="act-info-row">
                    <span class="act-info-label">${esc(row.label)}</span>
                    ${valHtml}
                </div>
            `;
        }).join('');

        return `
            <section class="act-detail-card">
                <h3 class="act-detail-heading">Thông tin</h3>
                <div class="act-info-list">${rowsHtml}</div>
            </section>
        `;
    }

    function criteriaIconHtml(icon) {
        if (icon === 'heart') return '<i class="fa-solid fa-heart"></i>';
        if (icon === 'book') return '<i class="fa-solid fa-book-open"></i>';
        return '<i class="fa-solid fa-user"></i>';
    }

    function renderDrawerPayload(data) {
        if (drawerTitle && data.title) drawerTitle.textContent = data.title;
        if (drawerNote && data.footer_note) drawerNote.textContent = data.footer_note;

        if (drawerLegacyLink) {
            if (data.legacy_url) {
                drawerLegacyLink.href = data.legacy_url;
                drawerLegacyLink.hidden = false;
            } else {
                drawerLegacyLink.hidden = true;
            }
        }

        if (!drawerBody) return;

        let secondCardHtml = '';
        const type = data.drawer_type || '';

        if (type === 'access') {
            const events = Array.isArray(data.events) ? data.events : [];
            const itemsHtml = events.length > 0
                ? events.map((ev) => `
                    <div class="act-sub-item">
                        <div class="act-sub-item-head">
                            <span class="act-sub-item-title">${esc(ev.title)}</span>
                            <span class="act-sub-item-right">${esc(ev.time)}</span>
                        </div>
                        <p class="act-sub-item-desc">${esc(ev.detail)}</p>
                    </div>
                `).join('')
                : '<p class="act-sub-item-desc">Chưa ghi nhận thêm thao tác chi tiết trong phiên này.</p>';

            secondCardHtml = `
                <section class="act-detail-card">
                    <h3 class="act-detail-heading">Thao tác trong phiên</h3>
                    <div class="act-stack-list">${itemsHtml}</div>
                </section>
            `;
        } else if (type === 'comment_weekly') {
            const criteriaHtml = (data.criteria || []).map((c) => `
                <div class="act-criteria-card">
                    <div class="act-criteria-top">
                        <div class="act-criteria-left">
                            <span class="act-criteria-ico act-criteria-ico--${esc(c.tone || 'blue')}" aria-hidden="true">
                                ${criteriaIconHtml(c.icon)}
                            </span>
                            <div>
                                <div class="act-criteria-name">${esc(c.label)}</div>
                                <div class="act-criteria-level">${esc(c.level)}</div>
                            </div>
                        </div>
                        <span class="act-criteria-score">${Number(c.score || 0)}/5</span>
                    </div>
                    <div class="act-progress-track">
                        <div class="act-progress-fill" style="width:${Math.min(100, Math.max(0, Number(c.pct || 0)))}%"></div>
                    </div>
                </div>
            `).join('');

            secondCardHtml = `
                <section class="act-detail-card">
                    <h3 class="act-detail-heading">${esc(data.section_title || 'Đánh giá tuần')}</h3>
                    <div class="act-overall-bar">
                        <span class="act-overall-label">Điểm tổng quan</span>
                        <span class="act-overall-val">${esc(data.overall_score || '—')}</span>
                    </div>
                    ${criteriaHtml}
                    <div class="act-note-box">
                        <span class="act-note-box-title">Nhận xét chung</span>
                        <p class="act-note-box-text">${esc(data.comment || '')}</p>
                    </div>
                </section>
            `;
        } else if (type === 'comment_exercise') {
            secondCardHtml = `
                <section class="act-detail-card">
                    <h3 class="act-detail-heading">Nội dung nhận xét</h3>
                    <div class="act-sub-item">
                        <div class="act-sub-item-head">
                            <span class="act-sub-item-title">${esc(data.source_label || 'Bài tập')}</span>
                            <span class="act-sub-item-right">${esc(data.result_label || '')}</span>
                        </div>
                        <p class="act-sub-item-desc">${esc(data.comment || '')}</p>
                    </div>
                </section>
            `;
        } else if (type === 'feedback') {
            const highlights = Array.isArray(data.highlights) ? data.highlights : [];
            const highlightsHtml = highlights.length > 0
                ? `<div style="display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 6px;">${highlights.map((tag) => `<span style="display:inline-flex;align-items:center;padding:4px 10px;border-radius:12px;background:#EFF5FD;color:#3E71C8;font-size:12px;font-weight:700;line-height:16px;">${esc(tag)}</span>`).join('')}</div>`
                : '';
            secondCardHtml = `
                <section class="act-detail-card">
                    <h3 class="act-detail-heading">Nội dung phản hồi</h3>
                    <div class="act-sub-item">
                        <div class="act-sub-item-head">
                            <span class="act-sub-item-title">${esc(data.heading || 'Buổi học')}</span>
                            <span class="act-sub-item-right">${esc(data.rating_badge || '')}</span>
                        </div>
                        ${highlightsHtml}
                        <p class="act-sub-item-desc">${esc(data.comment || '')}</p>
                    </div>
                </section>
            `;
        } else if (type === 'attendance') {
            const students = Array.isArray(data.students) ? data.students : [];
            const stuHtml = students.length > 0
                ? students.map((s) => {
                    const cls = s.status === 'late' ? 'is-late' : (s.status === 'absent' ? 'is-absent' : '');
                    return `
                        <div class="act-sub-item">
                            <div class="act-sub-item-head">
                                <span class="act-sub-item-title">${esc(s.name)}</span>
                                <span class="act-sub-item-right ${cls}">${esc(s.status_label)}</span>
                            </div>
                            <p class="act-sub-item-desc">${esc(s.note)}</p>
                        </div>
                    `;
                }).join('')
                : '<p class="act-sub-item-desc">Chưa có danh sách học sinh trong buổi này.</p>';

            secondCardHtml = `
                <section class="act-detail-card">
                    <h3 class="act-detail-heading">Học sinh trong buổi</h3>
                    <div class="act-stack-list">${stuHtml}</div>
                </section>
            `;
        }

        drawerBody.innerHTML = renderInfoCard(data.info) + secondCardHtml;
    }

    async function fetchDetail(url, fallbackTitle, returnTarget) {
        openDrawer(fallbackTitle, returnTarget);
        const requestId = ++detailRequestId;
        const controller = new AbortController();
        activeDetailRequest = controller;
        try {
            const resp = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                throw new Error(data.message || 'Không tải được dữ liệu chi tiết.');
            }
            if (requestId !== detailRequestId || drawerOverlay?.hidden) return;
            renderDrawerPayload(data);
            if (drawerBody) drawerBody.setAttribute('aria-busy', 'false');
        } catch (err) {
            if (err.name === 'AbortError' || requestId !== detailRequestId || drawerOverlay?.hidden) return;
            if (drawerBody) {
                drawerBody.setAttribute('aria-busy', 'false');
                drawerBody.innerHTML = `
                    <section class="act-detail-card">
                        <p class="act-sub-item-desc" role="alert">${esc(err.message || 'Đã xảy ra lỗi khi tải dữ liệu.')}</p>
                    </section>
                `;
            }
        } finally {
            if (requestId === detailRequestId) activeDetailRequest = null;
        }
    }

    // Bind row & "Xem" button clicks across all 4 tabs
    document.querySelectorAll('[data-act-open-access]').forEach((el) => {
        el.addEventListener('click', (e) => {
            e.stopPropagation();
            const id = el.getAttribute('data-act-open-access');
            if (id) {
                fetchDetail(`${config.routes.accessDetailBase}/${encodeURIComponent(id)}/chi-tiet`, 'Chi tiết truy cập', el);
            }
        });
    });

    document.querySelectorAll('[data-act-open-comment-id]').forEach((el) => {
        el.addEventListener('click', (e) => {
            e.stopPropagation();
            const kind = el.getAttribute('data-act-open-comment-kind') || 'weekly';
            const id = el.getAttribute('data-act-open-comment-id');
            if (id) {
                fetchDetail(
                    `${config.routes.commentDetail}?kind=${encodeURIComponent(kind)}&id=${encodeURIComponent(id)}`,
                    'Chi tiết nhận xét',
                    el
                );
            }
        });
    });

    document.querySelectorAll('[data-act-open-feedback]').forEach((el) => {
        el.addEventListener('click', (e) => {
            e.stopPropagation();
            const id = el.getAttribute('data-act-open-feedback');
            if (id) {
                fetchDetail(`${config.routes.feedbackDetailBase}/${encodeURIComponent(id)}/chi-tiet`, 'Chi tiết phản hồi', el);
            }
        });
    });

    document.querySelectorAll('[data-act-open-attendance]').forEach((el) => {
        el.addEventListener('click', (e) => {
            e.stopPropagation();
            const id = el.getAttribute('data-act-open-attendance');
            if (id) {
                fetchDetail(`${config.routes.attendanceDetailBase}/${encodeURIComponent(id)}/chi-tiet`, 'Chi tiết điểm danh', el);
            }
        });
    });

    document.querySelectorAll('[data-act-close-drawer]').forEach((el) => {
        el.addEventListener('click', closeDrawer);
    });

    document.addEventListener('keydown', (e) => {
        if ((e.key === 'Enter' || e.key === ' ') && e.target.matches?.('.act-clickable-row[tabindex="0"]')) {
            e.preventDefault();
            e.target.click();
            return;
        }

        if (e.key === 'Tab' && drawerOverlay && !drawerOverlay.hidden) {
            const focusable = drawerFocusableElements();
            if (focusable.length === 0) {
                e.preventDefault();
                drawerOverlay.querySelector('[role="dialog"]')?.focus();
                return;
            }
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (e.shiftKey && (document.activeElement === first || !drawerOverlay.contains(document.activeElement))) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && (document.activeElement === last || !drawerOverlay.contains(document.activeElement))) {
                e.preventDefault();
                first.focus();
            }
            return;
        }

        if (e.key === 'Escape') {
            closeAllDropdowns(null);
            if (drawerOverlay && !drawerOverlay.hidden) {
                closeDrawer();
            } else {
                const openMenu = document.querySelector('[data-act-dropdown-menu]:not([hidden])');
                if (openMenu) {
                    const wrap = openMenu.closest('[data-act-dropdown]');
                    wrap?.querySelector('[data-act-dropdown-trigger]')?.focus();
                }
            }
        }
    });
})();
