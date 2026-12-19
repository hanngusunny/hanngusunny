(function () {
    'use strict';

    const cfgEl = document.getElementById('act-page-config');
    if (!cfgEl) return;

    function initializeAvatars(root) {
        root.querySelectorAll('.act-avatar--img[data-avatar-fallback]').forEach((avatar) => {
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
    }
    initializeAvatars(document);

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
    const results = document.getElementById('act-results');
    let searchTimer = null;
    let searchRequest = null;
    let searchSequence = 0;

    async function refreshSearchResults() {
        if (!filterForm || !results) return;
        if (searchRequest) searchRequest.abort();
        const sequence = ++searchSequence;
        const controller = new AbortController();
        searchRequest = controller;
        const url = new URL(filterForm.action, window.location.href);
        url.search = new URLSearchParams(new FormData(filterForm)).toString();
        results.setAttribute('aria-busy', 'true');
        const status = results.querySelector('[role="status"]');
        if (status) status.textContent = 'Đang tìm kiếm…';
        try {
            const response = await fetch(url, { signal: controller.signal, headers: { 'Accept': 'text/html' } });
            if (!response.ok) throw new Error('Không tải được kết quả tìm kiếm.');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextResults = page.getElementById('act-results');
            if (!nextResults) throw new Error('Không tải được kết quả tìm kiếm.');
            if (sequence !== searchSequence) return;
            results.innerHTML = nextResults.innerHTML;
            initializeAvatars(results);
            window.history.replaceState(null, '', url);
        } catch (error) {
            if (error.name === 'AbortError' || sequence !== searchSequence) return;
            if (status) {
                status.textContent = 'Không tải được kết quả tìm kiếm. ';
                const retry = document.createElement('button');
                retry.type = 'button';
                retry.className = 'act-link-btn';
                retry.textContent = 'Thử lại';
                retry.addEventListener('click', refreshSearchResults);
                status.append(retry);
            }
        } finally {
            if (sequence === searchSequence) {
                results.setAttribute('aria-busy', 'false');
                searchRequest = null;
            }
        }
    }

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
            searchInput.closest('.act-search-box')?.classList.toggle('has-value', !searchClear.hidden);
            clearTimeout(searchTimer);
            if (searchRequest) {
                searchRequest.abort();
                searchSequence++;
            }
            searchTimer = setTimeout(refreshSearchResults, 350);
        });
        searchClear.addEventListener('click', () => {
            searchInput.value = '';
            searchClear.hidden = true;
            searchInput.closest('.act-search-box')?.classList.remove('has-value');
            searchInput.focus();
            clearTimeout(searchTimer);
            refreshSearchResults();
        });
        filterForm?.addEventListener('submit', (event) => {
            event.preventDefault();
            clearTimeout(searchTimer);
            refreshSearchResults();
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
            if (willOpen) {
                const list = menu.querySelector('.act-week-list');
                const selected = list?.querySelector('.is-selected');
                if (list && selected) {
                    list.scrollTop += selected.getBoundingClientRect().top - list.getBoundingClientRect().top;
                }
            }
        });

        wrap.addEventListener('keydown', (event) => {
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            if (menu.hidden) trigger.click();
            const items = Array.from(menu.querySelectorAll('button:not([disabled])'));
            if (!items.length) return;
            const index = items.indexOf(document.activeElement);
            const next = index < 0
                ? (items.find((item) => item.classList.contains('is-selected')) || items[0])
                : items[(index + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length];
            next.focus();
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
        const name = { heart: 'attitude', book: 'exercise', user: 'attendance' }[icon] || 'attendance';
        return `<span class="act-criteria-symbol act-criteria-symbol--${name}"></span>`;
    }

    function renderDrawerPayload(data) {
        if (drawerTitle && data.title) drawerTitle.textContent = data.title;
        if (drawerNote && data.footer_note) drawerNote.textContent = data.footer_note;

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
                        <span class="act-criteria-score">${Number(c.score || 0) > 0 ? `${Number(c.score)}/5` : '—'}</span>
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
            const rating = Math.min(5, Math.max(0, Number(data.rating || 0)));
            const ratingLabel = rating ? `${rating}/5 · ${data.rating_label || ''}` : 'Chưa chấm sao';
            const starPath = 'M23.0849 7.815L25.1999 12.045C25.4849 12.63 26.2499 13.185 26.8949 13.305L30.7199 13.935C33.1649 14.34 33.7349 16.11 31.9799 17.88L28.9949 20.865C28.4999 21.36 28.2149 22.335 28.3799 23.04L29.2349 26.73C29.9099 29.64 28.3499 30.78 25.7849 29.25L22.1999 27.12C21.5549 26.73 20.4749 26.73 19.8299 27.12L16.2449 29.25C13.6799 30.765 12.1199 29.64 12.7949 26.73L13.6499 23.04C13.8149 22.35 13.5299 21.375 13.0349 20.865L10.0499 17.88C8.29494 16.125 8.86494 14.355 11.3099 13.935L15.1349 13.305C15.7799 13.2 16.5449 12.63 16.8299 12.045L18.9449 7.815C20.0699 5.52 21.9299 5.52 23.0849 7.815Z';
            const starsHtml = rating > 0
                ? `<div class="act-feedback-stars" role="img" aria-label="${esc(ratingLabel)}">${Array.from({ length: 5 }, (_, index) => `<svg class="${index < rating ? 'is-filled' : ''}" width="20" height="20" viewBox="0 0 36 36" aria-hidden="true"><path d="${starPath}" fill="currentColor" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>`).join('')}</div>`
                : '';
            const highlightsHtml = highlights.length > 0 ? `
                <div class="act-feedback-section">
                    <div class="act-sub-item-head">
                        <span class="act-sub-item-title">Điểm nổi bật</span>
                        <span class="act-sub-item-right">${highlights.length} mục</span>
                    </div>
                    <div class="act-feedback-tags">${highlights.map((tag) => `<span>${esc(tag)}</span>`).join('')}</div>
                </div>` : '';
            secondCardHtml = `
                <section class="act-detail-card">
                    <h3 class="act-detail-heading">Nội dung phản hồi</h3>
                    <div class="act-feedback-section">
                        <div class="act-sub-item-head">
                            <span class="act-sub-item-title">Buổi học thế nào</span>
                            <span class="act-feedback-rating">${esc(ratingLabel)}</span>
                        </div>
                        ${starsHtml}
                    </div>
                    ${highlightsHtml}
                    <div class="act-feedback-section">
                        <span class="act-sub-item-title">Mong muốn cải thiện</span>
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

    // Delegate clicks so rows returned by search work like the initial rows.
    results?.addEventListener('click', (event) => {
        const el = event.target.closest('[data-act-open-access], [data-act-open-comment-id], [data-act-open-feedback], [data-act-open-attendance]');
        if (!el || !results.contains(el)) return;
        const data = el.dataset;
        if (data.actOpenAccess) {
            fetchDetail(`${config.routes.accessDetailBase}/${encodeURIComponent(data.actOpenAccess)}/chi-tiet`, 'Chi tiết truy cập', el);
        } else if (data.actOpenCommentId) {
            fetchDetail(`${config.routes.commentDetail}?kind=${encodeURIComponent(data.actOpenCommentKind || 'weekly')}&id=${encodeURIComponent(data.actOpenCommentId)}`, 'Chi tiết nhận xét', el);
        } else if (data.actOpenFeedback) {
            fetchDetail(`${config.routes.feedbackDetailBase}/${encodeURIComponent(data.actOpenFeedback)}/chi-tiet`, 'Chi tiết phản hồi', el);
        } else if (data.actOpenAttendance) {
            fetchDetail(`${config.routes.attendanceDetailBase}/${encodeURIComponent(data.actOpenAttendance)}/chi-tiet`, 'Chi tiết điểm danh', el);
        }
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
            const openMenu = document.querySelector('[data-act-dropdown-menu]:not([hidden])');
            closeAllDropdowns(null);
            if (drawerOverlay && !drawerOverlay.hidden) {
                closeDrawer();
            } else {
                if (openMenu) {
                    const wrap = openMenu.closest('[data-act-dropdown]');
                    wrap?.querySelector('[data-act-dropdown-trigger]')?.focus();
                }
            }
        }
    });
})();
