(() => {
    const esc = (v) =>
        String(v ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');

    const normSearch = (str) =>
        String(str ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/gi, 'd')
            .toLowerCase()
            .trim();

    const buildUrl = (tpl, params = {}) => {
        let out = String(tpl || '');
        Object.entries(params).forEach(([k, v]) => {
            out = out.replace(`__${k.toUpperCase()}__`, encodeURIComponent(String(v)));
        });
        return out;
    };

    const uid = (prefix = 'id') => `${prefix}_${Math.random().toString(36).slice(2, 10)}`;

    /* ========================================================================
       1. INDEX PAGE CONTROLLER (/chuong-trinh-hoc)
       ======================================================================== */
    const indexRoot = document.getElementById('snProgramIndexPage');
    if (indexRoot) {
        const overlay = document.getElementById('snPgCreateOverlay');
        const form = document.getElementById('snPgCreateForm');
        const nameInput = document.getElementById('snPgCreateName');
        const submitBtn = document.getElementById('snPgCreateSubmit');
        let createReturnFocus = null;

        const focusableIn = (root) => Array.from(root?.querySelectorAll(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
        ) || []).filter((el) => !el.hidden && el.getClientRects().length > 0);

        const syncSubmitState = () => {
            if (!submitBtn || !nameInput) return;
            submitBtn.disabled = nameInput.value.trim().length === 0;
        };

        const openCreate = () => {
            if (!overlay) return;
            createReturnFocus = document.activeElement;
            overlay.hidden = false;
            overlay.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            syncSubmitState();
            window.setTimeout(() => nameInput?.focus(), 60);
        };

        const closeCreate = () => {
            if (!overlay) return;
            overlay.hidden = true;
            overlay.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            if (createReturnFocus instanceof HTMLElement && createReturnFocus.isConnected) createReturnFocus.focus();
        };

        document.querySelectorAll('[data-pg-open-create]').forEach((btn) => {
            btn.addEventListener('click', openCreate);
        });
        document.querySelectorAll('[data-pg-close-create]').forEach((btn) => {
            btn.addEventListener('click', closeCreate);
        });

        nameInput?.addEventListener('input', () => {
            nameInput.classList.remove('is-error');
            const err = nameInput.parentElement?.querySelector('.sn-pg-error-msg');
            if (err) err.remove();
            syncSubmitState();
        });

        form?.addEventListener('submit', (e) => {
            const val = (nameInput?.value || '').trim();
            if (val.length < 3) {
                e.preventDefault();
                nameInput?.classList.add('is-error');
                let err = nameInput?.parentElement?.querySelector('.sn-pg-error-msg');
                if (!err && nameInput?.parentElement) {
                    err = document.createElement('p');
                    err.className = 'sn-pg-error-msg';
                    nameInput.parentElement.appendChild(err);
                }
                if (err) {
                    err.textContent = val === ''
                        ? 'Vui lòng nhập tên chương trình.'
                        : 'Tên chương trình cần ít nhất 3 ký tự.';
                }
                nameInput?.focus();
            }
        });

        syncSubmitState();

        // Close overflow menus when clicking outside
        document.addEventListener('click', (e) => {
            document.querySelectorAll('.sn-pg-more-drop[open]').forEach((d) => {
                if (!d.contains(e.target)) d.removeAttribute('open');
            });
        });

        document.addEventListener('keydown', (e) => {
            if (!overlay || overlay.hidden) return;
            if (e.key === 'Tab') {
                const focusable = focusableIn(overlay);
                if (!focusable.length) return;
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (e.shiftKey && (document.activeElement === first || !overlay.contains(document.activeElement))) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && (document.activeElement === last || !overlay.contains(document.activeElement))) {
                    e.preventDefault();
                    first.focus();
                }
                return;
            }
            if (e.key === 'Escape') {
                closeCreate();
            }
        });

        if (overlay && !overlay.hidden) {
            document.body.style.overflow = 'hidden';
            window.setTimeout(() => nameInput?.focus(), 60);
        }
    }

    /* ========================================================================
       2. WORKSPACE PAGE CONTROLLER (/chuong-trinh-hoc/{id})
       ======================================================================== */
    const wsRoot = document.getElementById('snProgramWorkspacePage');
    const wsCfg = window.SN_PROGRAM_WORKSPACE;
    if (!wsRoot || !wsCfg) return;

    const st = {
        program: wsCfg.program,
        levels: wsCfg.levels || [],
        totalSessions: Number(wsCfg.totalSessions || 0),
        detail: wsCfg.selectedDetail || null,
        exams: wsCfg.exams || [],
        maxExams: Number(wsCfg.maxExams || 3),
        assessmentKinds: wsCfg.assessmentKinds || { test: 'Bài kiểm tra', exam: 'Bài thi' },
        examTypes: wsCfg.examTypes || {},
        defaultPrepNotes: wsCfg.defaultPrepNotes || '',
        defaultImportantNotes: wsCfg.defaultImportantNotes || '',
        endpoints: wsCfg.endpoints || {},
        csrf: wsCfg.csrf || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        archived: Boolean(wsCfg.program?.archived),
        // UI state
        inlineEditing: false,
        materialsExpanded: true,
        toastTimer: null,
        ctxSessionId: null,
        pendingDeleteAction: null,
        // Video Drawer state
        videoTab: 'vocab', // 'vocab' | 'grammar'
        videoDraft: [],
        videoSaving: false,
        // Link Popover state
        linkPopMode: 'pre', // 'pre' | 'record'
        linkRows: [],
        // Record Drawer state
        recordCourseId: 0,
        recordSessionId: 0,
        recordDetailCache: null,
        recordDraft: [],
        recordSaving: false,
        // Exam Drawer state
        examStage: 'list', // 'list' | 'form' | 'sections'
        examActiveId: null,
        examOpenSectionId: null,
        examFormDraft: null,
        examSaving: false,
    };

    const $ = (id) => document.getElementById(id);
    const overlayFocusReturn = new WeakMap();

    const focusableWithin = (root) => Array.from(root?.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), iframe, [tabindex]:not([tabindex="-1"])'
    ) || []).filter((el) => !el.hidden && el.getAttribute('aria-hidden') !== 'true' && el.getClientRects().length > 0);

    const rememberOverlayFocus = (overlay) => {
        if (overlay?.hidden) overlayFocusReturn.set(overlay, document.activeElement);
    };

    const restoreOverlayFocus = (overlay) => {
        const target = overlay && overlayFocusReturn.get(overlay);
        if (target instanceof HTMLElement && target.isConnected) target.focus();
    };

    /* ------------------------------------------------------------------------
       Toast Helper
       ------------------------------------------------------------------------ */
    const toastEl = $('snPgToast');
    const showToast = (kind, msg) => {
        if (!msg) return;
        if (window.TemplateUI && typeof window.TemplateUI.toast === 'function') {
            window.TemplateUI.toast(kind === 'error' ? 'error' : (kind || 'success'), msg);
            return;
        }
        if (!toastEl) return;
        const ico = toastEl.querySelector('[data-pg-toast-ico]');
        const txt = toastEl.querySelector('[data-pg-toast-msg]');
        toastEl.classList.toggle('is-error', kind === 'error');
        if (ico) {
            ico.innerHTML = kind === 'error'
                ? '<i class="fa-solid fa-circle-exclamation"></i>'
                : '<i class="fa-solid fa-circle-check"></i>';
        }
        if (txt) txt.textContent = msg;
        toastEl.hidden = false;
        window.clearTimeout(st.toastTimer);
        st.toastTimer = window.setTimeout(() => {
            toastEl.hidden = true;
        }, 4200);
    };

    const apiJson = async (url, opts = {}) => {
        const method = opts.method || 'GET';
        const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': st.csrf };
        let body = opts.body;
        if (body && !(body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(body);
        }
        const res = await fetch(url, { method, headers, body });
        let json = {};
        try {
            json = await res.json();
        } catch {
            json = { ok: false, message: 'Phản hồi máy chủ không hợp lệ.' };
        }
        if (!res.ok) {
            const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
            throw new Error(firstErr || json.message || 'Thao tác không thành công.');
        }
        return json;
    };

    /* ------------------------------------------------------------------------
       Drawer Open / Close Helpers
       ------------------------------------------------------------------------ */
    const drawers = {
        addSession: $('snPgAddSessionOverlay'),
        video: $('snPgVideoOverlay'),
        record: $('snPgRecordOverlay'),
        exam: $('snPgExamOverlay'),
        settings: $('snPgSettingsOverlay'),
    };

    const syncBodyScrollLock = () => {
        const anyOpen = Object.values(drawers).some((el) => el && !el.hidden)
            || ($('snPgLinkPopoverOverlay') && !$('snPgLinkPopoverOverlay').hidden)
            || ($('snPgDeleteModal') && !$('snPgDeleteModal').hidden)
            || ($('snPgPreviewModal') && !$('snPgPreviewModal').hidden);
        document.body.style.overflow = anyOpen ? 'hidden' : '';
    };

    const openDrawer = (key) => {
        const el = drawers[key];
        if (!el) return;
        rememberOverlayFocus(el);
        el.hidden = false;
        el.setAttribute('aria-hidden', 'false');
        syncBodyScrollLock();
        window.setTimeout(() => focusableWithin(el.querySelector('[role="dialog"]'))[0]?.focus(), 0);
    };

    const closeDrawer = (key) => {
        const el = drawers[key];
        if (!el) return;
        el.hidden = true;
        el.setAttribute('aria-hidden', 'true');
        syncBodyScrollLock();
        restoreOverlayFocus(el);
    };

    document.querySelectorAll('[data-pg-close-drawer]').forEach((el) => {
        el.addEventListener('click', () => closeDrawer(el.dataset.pgCloseDrawer));
    });

    /* ------------------------------------------------------------------------
       Header & Empty/Detail Sync + Left Sidebar Renderer
       ------------------------------------------------------------------------ */
    const updateHeaderMeta = () => {
        const sub = $('snPgHeaderSub');
        const coursePart = st.program.courseCount > 0
            ? `Dùng cho ${st.program.courseCount} khóa`
            : 'Chưa áp dụng cho khóa nào';
        if (sub) sub.textContent = `${st.totalSessions} buổi · ${coursePart}`;

        const topActions = $('snPgTopActions');
        if (topActions) topActions.hidden = st.totalSessions === 0 && st.exams.length === 0;

        const emptyStage = $('snPgEmptyStage');
        const detailStage = $('snPgDetailStage');
        const navFoot = $('snPgNavFoot');
        if (emptyStage) emptyStage.hidden = st.totalSessions > 0;
        if (detailStage) detailStage.hidden = st.totalSessions === 0;
        if (navFoot) navFoot.hidden = st.totalSessions === 0;
    };

    const renderNavList = () => {
        const navEl = $('snPgNavList');
        if (!navEl) return;
        const scrollTop = navEl.scrollTop;
        const collapsedLevels = new Set(Array.from(navEl.querySelectorAll('[data-pg-toggle-level][aria-expanded="false"]'))
            .map((button) => String(button.dataset.pgToggleLevel)));
        const multiLevel = st.levels.length > 1;
        const activeId = st.detail ? Number(st.detail.id) : 0;

        const html = st.levels
            .map((lv) => {
                const itemsHtml = (lv.sessions || [])
                    .map((s) => {
                        const isActive = Number(s.id) === activeId;
                        const hay = `buoi ${s.number} ${s.title} ${lv.title}`.toLowerCase();
                        return `
                        <div class="sn-pg-session-item${isActive ? ' is-active' : ''}"
                             data-session-id="${s.id}"
                             data-level-id="${lv.id}"
                             data-session-no="${s.number}"
                             data-search-hay="${esc(hay)}"
                             ${st.archived ? '' : 'draggable="true"'}>
                            ${st.archived ? '' : `
                                <span class="sn-pg-drag-handle" title="Kéo để đổi thứ tự" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                                        <path d="M2.5 5H13.5M2.5 8H13.5M2.5 11H13.5" stroke="#8092A8" stroke-width="1.5" stroke-linecap="round"/>
                                    </svg>
                                </span>
                            `}
                            <button type="button" class="sn-pg-session-btn" data-pg-select-session="${s.id}">
                                <span class="sn-pg-session-num">${s.number}</span>
                                <span class="sn-pg-session-title">${esc(s.title)}</span>
                            </button>
                            ${st.archived ? '' : `
                                <button type="button" class="sn-pg-session-more" data-pg-session-menu="${s.id}" title="Thao tác buổi học" aria-label="Thao tác buổi học">
                                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                                        <circle cx="4" cy="8" r="1.3" fill="#63758D"/>
                                        <circle cx="8" cy="8" r="1.3" fill="#63758D"/>
                                        <circle cx="12" cy="8" r="1.3" fill="#63758D"/>
                                    </svg>
                                </button>
                            `}
                        </div>`;
                    })
                    .join('');

                return `
                <div class="sn-pg-level-group" data-level-group="${lv.id}">
                    <button type="button" class="sn-pg-level-head${multiLevel ? ' is-collapsible' : ''}" data-pg-toggle-level="${lv.id}" aria-expanded="${collapsedLevels.has(String(lv.id)) ? 'false' : 'true'}">
                        <span class="sn-pg-level-name">${esc(lv.title)}</span>
                        <span class="sn-pg-level-count" data-level-count="${lv.id}">${(lv.sessions || []).length} buổi</span>
                    </button>
                    <div class="sn-pg-session-list" data-level-list="${lv.id}"${collapsedLevels.has(String(lv.id)) ? ' hidden' : ''}>${itemsHtml}</div>
                </div>`;
            })
            .join('');

        navEl.innerHTML = `${html}<div id="snPgSearchEmpty" class="sn-pg-nav-empty" hidden>Không tìm thấy buổi học phù hợp.</div>`;
        navEl.scrollTop = scrollTop;
        bindNavDragAndDrop();
        applySessionSearchFilter();
    };

    const applySessionSearchFilter = () => {
        const input = $('snPgSessionSearch');
        const navEl = $('snPgNavList');
        const emptyEl = $('snPgSearchEmpty');
        if (!input || !navEl) return;

        const q = normSearch(input.value);
        let visibleTotal = 0;

        navEl.querySelectorAll('.sn-pg-level-group').forEach((group) => {
            let visibleInGroup = 0;
            group.querySelectorAll('.sn-pg-session-item').forEach((item) => {
                const hay = normSearch(item.dataset.searchHay || '');
                const ok = !q || hay.includes(q);
                item.hidden = !ok;
                if (ok) {
                    visibleInGroup++;
                    visibleTotal++;
                }
            });
            group.hidden = q !== '' && visibleInGroup === 0;
            const list = group.querySelector('.sn-pg-session-list');
            const toggle = group.querySelector('[data-pg-toggle-level]');
            if (list) {
                list.hidden = q !== '' && visibleInGroup > 0
                    ? false
                    : q === '' && toggle?.getAttribute('aria-expanded') === 'false';
            }
        });

        if (emptyEl) emptyEl.hidden = !(q !== '' && visibleTotal === 0);
    };

    $('snPgSessionSearch')?.addEventListener('input', applySessionSearchFilter);

    /* ------------------------------------------------------------------------
       Drag & Drop Reorder Sessions (with blue insertion indicator #1471:89441)
       ------------------------------------------------------------------------ */
    const bindNavDragAndDrop = () => {
        if (st.archived) return;
        document.querySelectorAll('.sn-pg-session-list').forEach((list) => {
            const items = list.querySelectorAll('.sn-pg-session-item[draggable="true"]');
            if (items.length < 2) return;

            let dragged = null;
            let dropPosition = 'after';

            const clearIndicators = () => {
                list.querySelectorAll('.is-drop-before, .is-drop-after').forEach((el) => {
                    el.classList.remove('is-drop-before', 'is-drop-after');
                });
            };

            items.forEach((item) => {
                item.addEventListener('dragstart', (e) => {
                    dragged = item;
                    item.classList.add('is-dragging');
                    if (e.dataTransfer) {
                        e.dataTransfer.effectAllowed = 'move';
                        e.dataTransfer.setData('text/plain', item.dataset.sessionId || '');
                    }
                });

                item.addEventListener('dragend', () => {
                    dragged = null;
                    item.classList.remove('is-dragging');
                    clearIndicators();
                });

                item.addEventListener('dragover', (e) => {
                    if (!dragged || dragged === item || dragged.dataset.levelId !== item.dataset.levelId) return;
                    e.preventDefault();
                    clearIndicators();
                    const rect = item.getBoundingClientRect();
                    dropPosition = e.clientY < rect.top + rect.height / 2 ? 'before' : 'after';
                    item.classList.add(dropPosition === 'before' ? 'is-drop-before' : 'is-drop-after');
                });

                item.addEventListener('drop', async (e) => {
                    e.preventDefault();
                    if (!dragged || dragged === item || dragged.dataset.levelId !== item.dataset.levelId) return;
                    clearIndicators();

                    if (dropPosition === 'before') {
                        item.before(dragged);
                    } else {
                        item.after(dragged);
                    }

                    const levelId = Number(list.dataset.levelList);
                    const movedId = Number(dragged.dataset.sessionId);
                    const order = Array.from(list.querySelectorAll('.sn-pg-session-item')).map((el) =>
                        Number(el.dataset.sessionId)
                    );

                    try {
                        const res = await apiJson(st.endpoints.sessionReorder, {
                            method: 'POST',
                            body: { level_id: levelId, order, moved_id: movedId },
                        });
                        if (res.levels) st.levels = res.levels;
                        if (res.total_sessions !== undefined) st.totalSessions = Number(res.total_sessions);
                        if (st.detail) {
                            const updatedMatch = findFlatSession(st.detail.id);
                            if (updatedMatch) {
                                st.detail.number = updatedMatch.number;
                                st.detail.target_title = `Buổi ${updatedMatch.number} · ${st.detail.title}`;
                            }
                        }
                        renderNavList();
                        renderAllDetailCards();
                        showToast('success', res.message || 'Đã cập nhật thứ tự buổi học.');
                    } catch (err) {
                        showToast('error', err.message || 'Không sắp xếp được buổi học.');
                        renderNavList();
                    }
                });
            });
        });
    };

    const findFlatSession = (sessionId) => {
        for (const lv of st.levels) {
            for (const s of lv.sessions || []) {
                if (Number(s.id) === Number(sessionId)) {
                    return { ...s, level_title: lv.title };
                }
            }
        }
        return null;
    };

    /* ------------------------------------------------------------------------
       Render 5 Detail Cards in Right Column
       ------------------------------------------------------------------------ */
    const renderSessionInfoCard = () => {
        const card = $('snPgSessionInfoCard');
        if (!card || !st.detail) return;
        const d = st.detail;

        card.innerHTML = `
            <div class="sn-pg-block-head" style="align-items:flex-start;">
                <div style="min-width:0;flex:1;">
                    <div class="sn-pg-session-kicker">Buổi ${d.number}</div>
                    <h2 class="sn-pg-session-heading">${esc(d.title)}</h2>
                </div>
                ${st.archived ? '' : `
                    <button type="button" class="sn-pg-icon-circle${st.inlineEditing ? ' is-active' : ''}" data-pg-toggle-inline-edit title="Sửa tên & mục tiêu buổi học" aria-label="Sửa buổi học">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M13.26 3.6L5.05 12.29C4.74 12.62 4.44 13.27 4.38 13.72L4.01 16.96C3.88 18.13 4.72 18.93 5.88 18.73L9.1 18.18C9.55 18.1 10.18 17.77 10.49 17.43L18.7 8.74C20.12 7.24 20.76 5.53 18.55 3.44C16.35 1.37 14.68 2.1 13.26 3.6Z" stroke="${st.inlineEditing ? '#0D99FF' : '#313B47'}" stroke-width="1.7" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M11.89 5.05C12.32 7.81 14.56 9.92 17.34 10.2M3 22H21" stroke="${st.inlineEditing ? '#0D99FF' : '#313B47'}" stroke-width="1.7" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                `}
            </div>
            <p class="sn-pg-session-obj">${d.description ? `Mục tiêu: ${esc(d.description)}` : 'Mục tiêu: Chưa cập nhật mục tiêu buổi học.'}</p>
            ${st.inlineEditing && !st.archived ? `
                <form class="sn-pg-inline-edit" id="snPgInlineEditForm" novalidate>
                    <div class="sn-pg-field">
                        <label for="snPgInlineTitle" class="sn-pg-label">Tên bài học</label>
                        <input id="snPgInlineTitle" type="text" maxlength="255" class="sn-pg-input" value="${esc(d.title)}" required>
                        <p class="sn-pg-error-msg" id="snPgInlineErr" hidden></p>
                    </div>
                    <div class="sn-pg-field">
                        <label for="snPgInlineDesc" class="sn-pg-label">Mục tiêu buổi học</label>
                        <input id="snPgInlineDesc" type="text" maxlength="2000" class="sn-pg-input" value="${esc(d.description || '')}" placeholder="Nhập mục tiêu buổi học...">
                    </div>
                    <div class="sn-pg-inline-actions">
                        <button type="button" class="sn-pg-btn sn-pg-btn--white sn-pg-btn--sm" data-pg-cancel-inline-edit>Hủy</button>
                        <button type="submit" class="sn-pg-btn sn-pg-btn--orange sn-pg-btn--sm" id="snPgInlineSaveBtn">Lưu</button>
                    </div>
                </form>
            ` : ''}
        `;

        const inlineForm = card.querySelector('#snPgInlineEditForm');
        inlineForm?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const titleEl = card.querySelector('#snPgInlineTitle');
            const descEl = card.querySelector('#snPgInlineDesc');
            const errEl = card.querySelector('#snPgInlineErr');
            const saveBtn = card.querySelector('#snPgInlineSaveBtn');
            const titleVal = (titleEl?.value || '').trim();
            const descVal = (descEl?.value || '').trim();

            if (!titleVal) {
                titleEl?.classList.add('is-error');
                if (errEl) {
                    errEl.textContent = 'Vui lòng nhập tên bài học.';
                    errEl.hidden = false;
                }
                titleEl?.focus();
                return;
            }

            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.textContent = 'Đang lưu...';
            }

            try {
                const url = buildUrl(st.endpoints.sessionQuickUpdate, { session: d.id });
                const res = await apiJson(url, {
                    method: 'POST',
                    body: { title: titleVal, description: descVal },
                });
                st.detail = res.detail;
                st.inlineEditing = false;
                // Sync title into st.levels
                for (const lv of st.levels) {
                    for (const s of lv.sessions || []) {
                        if (Number(s.id) === Number(d.id)) {
                            s.title = st.detail.title;
                            s.description = st.detail.description;
                        }
                    }
                }
                renderNavList();
                renderAllDetailCards();
                showToast('success', res.message || 'Đã lưu thay đổi thông tin thành công.');
            } catch (err) {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Lưu';
                }
                showToast('error', err.message || 'Không lưu được thông tin buổi học.');
            }
        });
    };

    const renderMaterialsCard = () => {
        const card = $('snPgMaterialsCard');
        if (!card || !st.detail) return;
        const d = st.detail;
        const videos = d.videos || [];
        const legacy = d.legacy_materials || [];
        const total = videos.length + legacy.length;
        const countText = videos.length > 0 && legacy.length === 0
            ? `${videos.length} video`
            : `${total} tệp`;

        const rowsHtml = [
            ...videos.map((v) => `
                <div class="sn-pg-mat-row${v.visible ? '' : ' is-hidden-item'}">
                    <span class="sn-pg-mat-ico" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <rect x="2.75" y="5" width="13.5" height="14" rx="3" stroke="#0D99FF" stroke-width="1.8"/>
                            <path d="M16.25 10.2L21 7.5V16.5L16.25 13.8" stroke="#0D99FF" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <div class="sn-pg-mat-info" style="cursor:pointer;" data-pg-preview-video="${esc(v.id)}" title="Nhấn để xem trước video">
                        <span class="sn-pg-mat-name">${esc(v.order_label)} ${esc(v.title)}</span>
                        <span class="sn-pg-mat-meta">${esc(v.meta_label)}</span>
                    </div>
                    <div class="sn-pg-mat-actions">
                        ${st.archived ? `
                            <button type="button" class="sn-pg-sq-btn" data-pg-preview-video="${esc(v.id)}" title="Xem video">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        ` : `
                            <button type="button" class="sn-pg-sq-btn" data-pg-toggle-video-vis="${esc(v.id)}" title="${v.visible ? 'Đang hiện với học viên (nhấn để ẩn)' : 'Đang ẩn với học viên (nhấn để hiện)'}">
                                <i class="fa-regular ${v.visible ? 'fa-eye' : 'fa-eye-slash'}"></i>
                            </button>
                            <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--danger" data-pg-delete-video="${esc(v.id)}" data-pg-delete-video-title="${esc(v.title)}" title="Xóa video">
                                <i class="fa-regular fa-trash-can"></i>
                            </button>
                        `}
                    </div>
                </div>
            `),
            ...legacy.map((m) => `
                <div class="sn-pg-mat-row">
                    <span class="sn-pg-mat-ico" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <rect x="2.75" y="5" width="13.5" height="14" rx="3" stroke="#0D99FF" stroke-width="1.8"/>
                            <path d="M16.25 10.2L21 7.5V16.5L16.25 13.8" stroke="#0D99FF" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <div class="sn-pg-mat-info">
                        <span class="sn-pg-mat-name">${esc(m.title)}</span>
                        <span class="sn-pg-mat-meta">${esc(m.meta_label)}</span>
                    </div>
                    <div class="sn-pg-mat-actions">
                        <button type="button" class="sn-pg-sq-btn" data-pg-preview-legacy="${esc(m.id)}" title="Xem tài liệu">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>
            `),
        ].join('');

        card.innerHTML = `
            <div class="sn-pg-block-head">
                <div class="sn-pg-block-head-left">
                    <span class="sn-pg-block-ico" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <path d="M14 2.75H7.5C5.57 2.75 4 4.32 4 6.25V17.75C4 19.68 5.57 21.25 7.5 21.25H16.5C18.43 21.25 20 19.68 20 17.75V8.75L14 2.75Z" stroke="#FF7614" stroke-width="1.8" stroke-linejoin="round"/>
                            <path d="M14 2.75V8.75H20M8.5 13H15.5M8.5 16.5H13.5" stroke="#FF7614" stroke-width="1.8" stroke-linecap="round"/>
                        </svg>
                    </span>
                    <h3 class="sn-pg-block-title">Tài liệu</h3>
                </div>
                <span class="sn-pg-block-count">${esc(countText)}</span>
            </div>

            <div class="sn-pg-mat-group">
                <div class="sn-pg-mat-group-head">
                    <button type="button" class="sn-pg-mat-toggle" data-pg-toggle-mat-group aria-expanded="${st.materialsExpanded ? 'true' : 'false'}">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M6 15L12 9L18 15" stroke="#313B47" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Trước buổi học</span>
                    </button>
                    ${st.archived ? '' : `
                        <button type="button" class="sn-pg-ghost-blue" data-pg-open-video-drawer>
                            <i class="fa-solid fa-plus"></i>
                            <span>Thêm</span>
                        </button>
                    `}
                </div>
                ${total > 0 ? `<div class="sn-pg-mat-list"${st.materialsExpanded ? '' : ' hidden'}>${rowsHtml}</div>` : ''}
            </div>

            <div class="sn-pg-legacy-link-row">
                <a href="${esc(d.legacy_edit_url)}" class="sn-pg-subtle-link">Soạn tài liệu Word/HTML nâng cao →</a>
            </div>
        `;
    };

    const renderRecordsCard = () => {
        const card = $('snPgRecordsCard');
        if (!card || !st.detail) return;
        const records = st.detail.course_records || [];

        if (records.length === 0) {
            card.hidden = true;
            return;
        }
        card.hidden = false;

        const rowsHtml = records
            .map((r) => {
                let pillCls = 'sn-pg-pill--gray';
                if (r.status === 'has_record') pillCls = 'sn-pg-pill--green';
                else if (r.status === 'waiting_record') pillCls = 'sn-pg-pill--yellow';

                let actionsHtml = '';
                if (r.status === 'has_record') {
                    actionsHtml = `
                        <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--sm" data-pg-preview-record="${r.course_id}" title="Xem video record">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                        ${st.archived ? '' : `
                            <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--sm" data-pg-open-record-course="${r.course_id}" title="Sửa video record">
                                <i class="fa-regular fa-pen-to-square"></i>
                            </button>
                            <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--sm sn-pg-sq-btn--danger" data-pg-delete-record="${r.course_id}" data-pg-delete-record-title="${esc(r.course_title)}" title="Xóa video record">
                                <i class="fa-regular fa-trash-can"></i>
                            </button>
                        `}
                    `;
                } else if (r.status === 'waiting_record' && !st.archived) {
                    actionsHtml = `
                        <button type="button" class="sn-pg-ghost-blue" data-pg-open-record-course="${r.course_id}">Tải record</button>
                    `;
                }

                return `
                    <div class="sn-pg-rec-row">
                        <div class="sn-pg-rec-info">
                            <span class="sn-pg-rec-course">${esc(r.course_title)}</span>
                            <span class="sn-pg-rec-meta">${esc(r.meta_line)}</span>
                        </div>
                        <div class="sn-pg-rec-status">
                            <span class="sn-pg-pill ${pillCls}">${esc(r.status_label)}</span>
                        </div>
                        <div class="sn-pg-rec-actions">${actionsHtml}</div>
                    </div>
                `;
            })
            .join('');

        card.innerHTML = `
            <div class="sn-pg-block-head">
                <div class="sn-pg-block-head-left">
                    <span class="sn-pg-block-ico" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <rect x="2.75" y="5" width="13.5" height="14" rx="3" stroke="#FF7614" stroke-width="1.8"/>
                            <path d="M16.25 10.2L21 7.5V16.5L16.25 13.8" stroke="#FF7614" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <h3 class="sn-pg-block-title">Video record theo khóa</h3>
                </div>
                <span class="sn-pg-block-count">${records.length} khóa</span>
            </div>
            <div class="sn-pg-stack-sm">${rowsHtml}</div>
        `;
    };

    const renderExercisesCard = () => {
        const card = $('snPgExercisesCard');
        if (!card || !st.detail) return;
        const d = st.detail;
        const groups = d.exercise_groups || [];

        const rowsHtml = groups
            .map((g) => {
                const count = Number(g.count || 0);
                const rightHtml = count > 0
                    ? `
                        <button type="button" class="sn-pg-pill sn-pg-pill--gray" style="border:0;cursor:pointer;" data-pg-ex-list="${esc(g.key)}" data-pg-ex-label="${esc(g.label)}" data-pg-ex-allow="${g.allow_all ? '1' : '0'}">${count} câu</button>
                        <button type="button" class="sn-pg-ex-edit-btn" data-pg-ex-list="${esc(g.key)}" data-pg-ex-label="${esc(g.label)}" data-pg-ex-allow="${g.allow_all ? '1' : '0'}" title="Quản lý câu hỏi ${esc(g.label)}">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M13.26 3.6L5.05 12.29C4.74 12.62 4.44 13.27 4.38 13.72L4.01 16.96C3.88 18.13 4.72 18.93 5.88 18.73L9.1 18.18C9.55 18.1 10.18 17.77 10.49 17.43L18.7 8.74C20.12 7.24 20.76 5.53 18.55 3.44C16.35 1.37 14.68 2.1 13.26 3.6Z" stroke="#0D99FF" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                <path d="M11.89 5.05C12.32 7.81 14.56 9.92 17.34 10.2M3 22H21" stroke="#0D99FF" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </button>
                    `
                    : (st.archived
                        ? '<span class="sn-pg-pill sn-pg-pill--gray">0 câu</span>'
                        : `
                            <button type="button" class="sn-pg-ghost-blue" data-pg-ex-add="${esc(g.key)}" data-pg-ex-label="${esc(g.label)}" data-pg-ex-allow="${g.allow_all ? '1' : '0'}">
                                <i class="fa-solid fa-plus"></i>
                                <span>Thêm</span>
                            </button>
                        `);

                return `
                    <div class="sn-pg-ex-row">
                        <span class="sn-pg-ex-label">${esc(g.label)}</span>
                        <div class="sn-pg-ex-right">${rightHtml}</div>
                    </div>
                `;
            })
            .join('');

        card.innerHTML = `
            <div class="sn-pg-block-head">
                <div class="sn-pg-block-head-left">
                    <span class="sn-pg-block-ico" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <path d="M4.5 5.75C4.5 4.23 5.73 3 7.25 3H18.5C19.05 3 19.5 3.45 19.5 4V17.5C19.5 18.05 19.05 18.5 18.5 18.5H7.25C5.73 18.5 4.5 19.73 4.5 21.25V5.75Z" stroke="#FF7614" stroke-width="1.8" stroke-linejoin="round"/>
                            <path d="M8.5 7.5H15.5M8.5 11H13.5M19.5 21H7.25C5.73 21 4.5 19.77 4.5 18.25" stroke="#FF7614" stroke-width="1.8" stroke-linecap="round"/>
                        </svg>
                    </span>
                    <h3 class="sn-pg-block-title">Bài tập</h3>
                </div>
            </div>
            <div class="sn-pg-stack">${rowsHtml}</div>
        `;
    };

    const renderExamsCard = () => {
        const card = $('snPgExamsCard');
        if (!card) return;
        const exams = st.exams || [];

        if (exams.length === 0) {
            card.hidden = true;
            return;
        }
        card.hidden = false;

        const examOnlyCount = exams.filter((ex) => (ex.assessment_kind || 'test') === 'exam').length;
        const testOnlyCount = exams.length - examOnlyCount;

        const rowsHtml = exams
            .map((ex) => {
                const isExam = (ex.assessment_kind || 'test') === 'exam';
                const kindLabel = ex.assessment_kind_label || (isExam ? 'Bài thi' : 'Bài kiểm tra');
                const badgeStyle = isExam
                    ? 'background:#FFF1E5;color:#E95308;'
                    : 'background:#EFF5FD;color:#0D99FF;';

                return `
                <div class="sn-pg-exam-row">
                    <div class="sn-pg-exam-row-info">
                        <span class="sn-pg-exam-row-title" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                            <span>${esc(ex.title)}</span>
                            <span class="sn-pg-pill" style="${badgeStyle}font-size:11.5px;padding:2px 8px;">${esc(kindLabel)}</span>
                        </span>
                        <span class="sn-pg-exam-row-meta">${ex.questions_count} câu · ${esc(ex.duration_label)} · Giờ tổ chức đặt riêng ở từng khóa học</span>
                    </div>
                    <button type="button" class="sn-pg-icon-circle sn-pg-icon-circle--white" data-pg-open-exam-sections="${ex.id}" title="Soạn phần thi & câu hỏi">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M13.26 3.6L5.05 12.29C4.74 12.62 4.44 13.27 4.38 13.72L4.01 16.96C3.88 18.13 4.72 18.93 5.88 18.73L9.1 18.18C9.55 18.1 10.18 17.77 10.49 17.43L18.7 8.74C20.12 7.24 20.76 5.53 18.55 3.44C16.35 1.37 14.68 2.1 13.26 3.6Z" stroke="#313B47" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M11.89 5.05C12.32 7.81 14.56 9.92 17.34 10.2M3 22H21" stroke="#313B47" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                </div>
            `;
            })
            .join('');

        card.innerHTML = `
            <div class="sn-pg-block-head">
                <div class="sn-pg-block-head-left">
                    <span class="sn-pg-block-ico" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <rect x="4" y="3" width="16" height="18" rx="3" stroke="#FF7614" stroke-width="1.8"/>
                            <path d="M8 8.5H16M8 12.5H16M8 16.5H12.5" stroke="#FF7614" stroke-width="1.8" stroke-linecap="round"/>
                        </svg>
                    </span>
                    <h3 class="sn-pg-block-title">Bài kiểm tra &amp; Bài thi</h3>
                </div>
                <span class="sn-pg-block-count">${testOnlyCount} KT · ${examOnlyCount}/${st.maxExams} thi</span>
            </div>
            <div class="sn-pg-stack-sm">${rowsHtml}</div>
        `;
    };

    const renderAllDetailCards = () => {
        updateHeaderMeta();
        if (!st.detail) return;
        renderSessionInfoCard();
        renderMaterialsCard();
        renderRecordsCard();
        renderExercisesCard();
        renderExamsCard();
    };

    /* ------------------------------------------------------------------------
       Select Session (AJAX without full reload)
       ------------------------------------------------------------------------ */
    const selectSession = async (sessionId, openEditAfter = false) => {
        if (!sessionId) return;
        try {
            const url = buildUrl(st.endpoints.sessionDetail, { session: sessionId });
            const res = await apiJson(url);
            st.detail = res.detail;
            st.inlineEditing = Boolean(openEditAfter);
            renderNavList();
            renderAllDetailCards();
            const nextUrl = new URL(window.location.href);
            nextUrl.searchParams.set('buoi', String(sessionId));
            window.history.replaceState({}, '', nextUrl.toString());
        } catch (err) {
            showToast('error', err.message || 'Không tải được chi tiết buổi học.');
        }
    };

    /* ------------------------------------------------------------------------
       Flow 3: Drawer Thêm buổi học (#1035:27033)
       ------------------------------------------------------------------------ */
    const openAddSessionDrawer = () => {
        const nameEl = $('snPgAddSessionName');
        const descEl = $('snPgAddSessionDesc');
        const errEl = $('snPgAddSessionErr');
        const levelEl = $('snPgAddSessionLevel');
        const submitBtn = $('snPgAddSessionSubmit');

        if (nameEl) {
            nameEl.value = '';
            nameEl.classList.remove('is-error');
        }
        if (descEl) descEl.value = '';
        if (errEl) errEl.hidden = true;
        if (levelEl && st.detail?.level_id) {
            levelEl.value = String(st.detail.level_id);
        }
        updateAddSessionHint();
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Thêm buổi';
        }
        openDrawer('addSession');
        window.setTimeout(() => nameEl?.focus(), 60);
    };

    const updateAddSessionHint = () => {
        const hintEl = $('snPgAddSessionHint');
        const levelEl = $('snPgAddSessionLevel');
        if (!hintEl) return;

        const selectedLevelId = Number(levelEl?.value || st.detail?.level_id || 0);
        const selectedIndex = st.levels.findIndex((level) => Number(level.id) === selectedLevelId);
        const selectedLevel = selectedIndex >= 0 ? st.levels[selectedIndex] : null;
        const beforeCount = selectedIndex >= 0
            ? st.levels.slice(0, selectedIndex).reduce((sum, level) => sum + Number(level.sessions_count || 0), 0)
            : 0;
        const levelCount = Number(selectedLevel?.sessions_count || 0);
        const nextNo = beforeCount + levelCount + 1;

        hintEl.innerHTML = levelCount === 0
            ? `<span>Đây là buổi đầu tiên của ${esc(selectedLevel?.title || st.program.title)}. Buổi mới sẽ là Buổi ${nextNo}.</span>`
            : `<span>Buổi mới sẽ được thêm vào cuối danh sách của trình độ này (Buổi ${nextNo}).</span>`;
    };

    $('snPgAddSessionLevel')?.addEventListener('change', updateAddSessionHint);

    $('snPgAddSessionName')?.addEventListener('input', (e) => {
        const val = e.target.value.trim();
        e.target.classList.remove('is-error');
        const err = $('snPgAddSessionErr');
        if (err) err.hidden = true;
        const btn = $('snPgAddSessionSubmit');
        if (btn) btn.disabled = val === '';
    });

    $('snPgAddSessionForm')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const nameEl = $('snPgAddSessionName');
        const descEl = $('snPgAddSessionDesc');
        const levelEl = $('snPgAddSessionLevel');
        const errEl = $('snPgAddSessionErr');
        const submitBtn = $('snPgAddSessionSubmit');

        const titleVal = (nameEl?.value || '').trim();
        if (!titleVal) {
            nameEl?.classList.add('is-error');
            if (errEl) {
                errEl.textContent = 'Vui lòng nhập tên bài học.';
                errEl.hidden = false;
            }
            return;
        }

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Đang thêm...';
        }

        try {
            const res = await apiJson(st.endpoints.sessionCreate, {
                method: 'POST',
                body: {
                    level_id: levelEl ? Number(levelEl.value) : null,
                    title: titleVal,
                    description: (descEl?.value || '').trim(),
                },
            });
            st.levels = res.levels || st.levels;
            st.totalSessions = Number(res.total_sessions ?? st.totalSessions + 1);
            st.detail = res.detail;
            st.inlineEditing = false;
            closeDrawer('addSession');
            renderNavList();
            renderAllDetailCards();
            showToast('success', res.message || 'Đã thêm buổi học.');
        } catch (err) {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Thêm buổi';
            }
            showToast('error', err.message || 'Không thêm được buổi học.');
        }
    });

    /* ------------------------------------------------------------------------
       Flow 4: Drawer Thêm video · Trước buổi học (#1060:99460..#1081:56266)
       ------------------------------------------------------------------------ */
    const openVideoDrawer = () => {
        if (!st.detail || st.archived) return;
        st.videoTab = 'vocab';
        st.videoDraft = (st.detail.videos || []).map((v) => ({
            id: v.id || uid('v'),
            category: v.category === 'grammar' ? 'grammar' : 'vocab',
            title: v.title || '',
            video_url: v.video_url || '',
            source_type: v.source_type || 'link',
            duration: v.duration || '',
            file_size: v.file_size || '',
            visible: v.visible !== false,
            uploading: false,
            progress: 100,
            error: '',
        }));
        const subEl = $('snPgVideoDrawerSub');
        if (subEl) subEl.textContent = `Buổi ${st.detail.number} · ${st.detail.title}`;
        syncVideoTabUi();
        renderVideoDraftList();
        openDrawer('video');
    };

    const syncVideoTabUi = () => {
        document.querySelectorAll('[data-pg-video-cat]').forEach((btn) => {
            const on = btn.dataset.pgVideoCat === st.videoTab;
            btn.classList.toggle('is-active', on);
            btn.setAttribute('aria-selected', on ? 'true' : 'false');
        });
    };

    const renderVideoDraftList = () => {
        const container = $('snPgVideoListContainer');
        const countEl = $('snPgVideoCountLabel');
        const saveBtn = $('snPgVideoSaveBtn');
        if (!container) return;

        const filtered = st.videoDraft.filter((v) => v.category === st.videoTab);
        const prefix = st.videoTab === 'grammar' ? '2' : '1';
        const totalAll = st.videoDraft.length;
        const anyUploading = st.videoDraft.some((v) => v.uploading);

        if (countEl) countEl.textContent = `${filtered.length} video`;
        if (saveBtn) {
            saveBtn.disabled = st.videoSaving || anyUploading || totalAll === 0;
            saveBtn.textContent = st.videoSaving
                ? 'Đang lưu...'
                : (totalAll > 0 ? `Lưu ${totalAll} video` : 'Lưu video');
        }

        if (filtered.length === 0) {
            container.innerHTML = `
                <div class="sn-pg-drawer-empty">
                    <svg width="88" height="88" viewBox="0 0 100 100" fill="none" aria-hidden="true">
                        <circle cx="50" cy="50" r="46" fill="#E9F0FA"/>
                        <rect x="29" y="23" width="42" height="54" rx="8" fill="#FFFFFF"/>
                        <circle cx="50" cy="46" r="13" fill="#2A7BF6"/>
                        <path d="M45 41L55 51M55 41L45 51" stroke="#FFFFFF" stroke-width="2.6" stroke-linecap="round"/>
                        <rect x="38" y="65" width="24" height="3.5" rx="1.75" fill="#DCE4F0"/>
                    </svg>
                    <h3>Chưa có video nào</h3>
                    <p>Thêm video đầu tiên để xây dựng danh sách video bài giảng cho chương trình học.</p>
                </div>
            `;
            return;
        }

        container.innerHTML = filtered
            .map((item, idx) => {
                const badge = `${prefix}.${idx + 1}`;
                return `
                    <div class="sn-pg-vitem${item.error ? ' is-error' : ''}" data-v-id="${esc(item.id)}" draggable="true">
                        <div class="sn-pg-vitem-top">
                            <span class="sn-pg-vitem-grip" title="Kéo để đổi thứ tự"><i class="fa-solid fa-grip-vertical"></i></span>
                            <span class="sn-pg-vitem-badge">${badge}</span>
                            <input type="text" class="sn-pg-input" data-v-title="${esc(item.id)}" value="${esc(item.title)}" placeholder="Nhập tên tiêu đề video...">
                            <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--danger" data-v-remove="${esc(item.id)}" title="Xóa video">
                                <i class="fa-regular fa-trash-can"></i>
                            </button>
                        </div>
                        ${item.uploading ? `
                            <div class="sn-pg-vitem-bottom">
                                <input type="text" class="sn-pg-input" value="${esc(item.file_name || 'Đang tải video...')}${item.file_size ? ` · ${esc(item.file_size)}` : ''}" readonly>
                                <span style="color:#0D99FF;"><i class="fa-solid fa-spinner fa-spin"></i></span>
                            </div>
                            <div class="sn-pg-upload-bar"><span style="width:${item.progress || 5}%"></span></div>
                            <p class="sn-pg-upload-hint">Đang tải lên ${item.progress || 0}% · có thể sửa tiêu đề trong lúc chờ</p>
                        ` : `
                            <div class="sn-pg-vitem-bottom">
                                <input type="text" class="sn-pg-input${item.error ? ' is-error' : ''}" data-v-url="${esc(item.id)}" value="${esc(item.video_url)}" placeholder="Tải video hoặc dán liên kết YouTube, Vimeo, Google Drive...">
                                <input type="text" class="sn-pg-vitem-dur" data-v-dur="${esc(item.id)}" value="${esc(item.duration || '')}" placeholder="00:00" title="Thời lượng (tuỳ chọn)">
                            </div>
                            ${item.error ? `<p class="sn-pg-error-msg" style="padding-left:24px;">${esc(item.error)}</p>` : ''}
                        `}
                    </div>
                `;
            })
            .join('');

        bindDraftListEvents(container, st.videoDraft, renderVideoDraftList, 'pre');
    };

    const bindDraftListEvents = (container, arr, rerender, mode) => {
        container.querySelectorAll('[data-v-title]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const it = arr.find((x) => x.id === inp.dataset.vTitle);
                if (it) it.title = inp.value;
            });
        });
        container.querySelectorAll('[data-v-url]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const it = arr.find((x) => x.id === inp.dataset.vUrl);
                if (it) {
                    if (mode === 'pre') it.video_url = inp.value;
                    else it.url = inp.value;
                    it.error = '';
                    inp.classList.remove('is-error');
                }
            });
        });
        container.querySelectorAll('[data-v-dur]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const it = arr.find((x) => x.id === inp.dataset.vDur);
                if (it) it.duration = inp.value;
            });
        });
        container.querySelectorAll('[data-v-remove]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = arr.findIndex((x) => x.id === btn.dataset.vRemove);
                if (idx !== -1) {
                    arr.splice(idx, 1);
                    rerender();
                }
            });
        });

        // Drag reorder
        const cards = container.querySelectorAll('.sn-pg-vitem[draggable="true"]');
        let draggedId = null;
        cards.forEach((card) => {
            card.addEventListener('dragstart', () => {
                draggedId = card.dataset.vId;
                card.classList.add('is-dragging');
            });
            card.addEventListener('dragend', () => {
                draggedId = null;
                card.classList.remove('is-dragging');
            });
            card.addEventListener('dragover', (e) => e.preventDefault());
            card.addEventListener('drop', (e) => {
                e.preventDefault();
                const targetId = card.dataset.vId;
                if (!draggedId || draggedId === targetId) return;
                const from = arr.findIndex((x) => x.id === draggedId);
                const to = arr.findIndex((x) => x.id === targetId);
                if (from === -1 || to === -1) return;
                const [moved] = arr.splice(from, 1);
                arr.splice(to, 0, moved);
                rerender();
            });
        });
    };

    const uploadFilesWithProgress = (files, mode) => {
        const list = Array.from(files || []);
        if (!list.length) return;

        list.forEach((file) => {
            const cleanName = file.name.replace(/\.[^.]+$/, '');
            const sizeMb = `${(file.size / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;

            if (mode === 'pre') {
                const item = {
                    id: uid('v'),
                    category: st.videoTab,
                    title: cleanName,
                    video_url: '',
                    source_type: 'upload',
                    duration: '',
                    file_name: file.name,
                    file_size: sizeMb,
                    visible: true,
                    uploading: true,
                    progress: 5,
                    error: '',
                };
                st.videoDraft.push(item);
                renderVideoDraftList();

                const uploadUrl = buildUrl(st.endpoints.sessionVideoUpload, { session: st.detail.id });
                const fd = new FormData();
                fd.append('video', file);
                fd.append('mode', 'multi');

                const xhr = new XMLHttpRequest();
                xhr.open('POST', uploadUrl, true);
                xhr.setRequestHeader('X-CSRF-TOKEN', st.csrf);
                xhr.setRequestHeader('Accept', 'application/json');
                xhr.upload.onprogress = (ev) => {
                    if (ev.lengthComputable) {
                        item.progress = Math.min(95, Math.round((ev.loaded / ev.total) * 100));
                        renderVideoDraftList();
                    }
                };
                xhr.onload = () => {
                    item.uploading = false;
                    try {
                        const json = JSON.parse(xhr.responseText || '{}');
                        if (xhr.status >= 200 && xhr.status < 300 && json.ok && json.path) {
                            item.video_url = json.path;
                            item.progress = 100;
                            if (json.size) item.file_size = json.size;
                        } else {
                            item.error = json.message || 'Không tải lên được tệp video.';
                            showToast('error', item.error);
                        }
                    } catch {
                        item.error = 'Lỗi khi tải tệp lên máy chủ.';
                        showToast('error', item.error);
                    }
                    renderVideoDraftList();
                };
                xhr.onerror = () => {
                    item.uploading = false;
                    item.error = 'Lỗi kết nối khi tải video.';
                    showToast('error', item.error);
                    renderVideoDraftList();
                };
                xhr.send(fd);
            } else {
                const partNo = st.recordDraft.length + 1;
                const rec = findRecordEntry(st.recordCourseId);
                const item = {
                    id: uid('rec'),
                    title: `Phần ${partNo} · Buổi ${st.recordDetailCache?.number || st.detail?.number || ''} · ${rec?.course_title || ''}`,
                    url: '',
                    source_type: 'upload',
                    duration: '',
                    file_name: file.name,
                    file_size: sizeMb,
                    uploading: true,
                    progress: 5,
                    error: '',
                };
                st.recordDraft.push(item);
                renderRecordDraftList();

                const fd = new FormData();
                fd.append('video', file);
                const xhr = new XMLHttpRequest();
                xhr.open('POST', st.endpoints.recordUpload, true);
                xhr.setRequestHeader('X-CSRF-TOKEN', st.csrf);
                xhr.setRequestHeader('Accept', 'application/json');
                xhr.upload.onprogress = (ev) => {
                    if (ev.lengthComputable) {
                        item.progress = Math.min(95, Math.round((ev.loaded / ev.total) * 100));
                        renderRecordDraftList();
                    }
                };
                xhr.onload = () => {
                    item.uploading = false;
                    try {
                        const json = JSON.parse(xhr.responseText || '{}');
                        if (xhr.status >= 200 && xhr.status < 300 && json.ok && json.path) {
                            item.url = json.path;
                            item.progress = 100;
                        } else {
                            item.error = json.message || 'Không tải được video record.';
                            showToast('error', item.error);
                        }
                    } catch {
                        item.error = 'Lỗi khi tải tệp lên máy chủ.';
                        showToast('error', item.error);
                    }
                    renderRecordDraftList();
                };
                xhr.onerror = () => {
                    item.uploading = false;
                    item.error = 'Lỗi kết nối khi tải video.';
                    showToast('error', item.error);
                    renderRecordDraftList();
                };
                xhr.send(fd);
            }
        });
    };

    document.querySelectorAll('[data-pg-video-cat]').forEach((btn) => {
        btn.addEventListener('click', () => {
            st.videoTab = btn.dataset.pgVideoCat;
            syncVideoTabUi();
            renderVideoDraftList();
        });
    });

    $('snPgVideoPickFile')?.addEventListener('click', () => $('snPgVideoFileInput')?.click());
    $('snPgVideoFileInput')?.addEventListener('change', (e) => {
        uploadFilesWithProgress(e.target.files, 'pre');
        e.target.value = '';
    });

    const bindDropzone = (el, mode) => {
        if (!el) return;
        ['dragenter', 'dragover'].forEach((ev) => {
            el.addEventListener(ev, (e) => {
                e.preventDefault();
                el.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach((ev) => {
            el.addEventListener(ev, (e) => {
                e.preventDefault();
                el.classList.remove('is-dragover');
            });
        });
        el.addEventListener('drop', (e) => {
            if (e.dataTransfer?.files?.length) {
                uploadFilesWithProgress(e.dataTransfer.files, mode);
            }
        });
    };
    bindDropzone($('snPgVideoDropzone'), 'pre');
    bindDropzone($('snPgRecordDropzone'), 'record');

    $('snPgVideoSaveBtn')?.addEventListener('click', async () => {
        if (!st.detail || st.videoSaving) return;

        // Validate missing links (#1077:135125)
        let missingCount = 0;
        st.videoDraft.forEach((v) => {
            if (!v.video_url || !v.video_url.trim()) {
                v.error = 'Thêm liên kết hoặc tải video lên trước khi lưu.';
                missingCount++;
            } else {
                v.error = '';
            }
        });
        if (missingCount > 0) {
            renderVideoDraftList();
            showToast('error', `Còn ${missingCount} video chưa có liên kết hoặc tệp.`);
            return;
        }

        st.videoSaving = true;
        renderVideoDraftList();

        try {
            const url = buildUrl(st.endpoints.sessionVideosSave, { session: st.detail.id });
            const res = await apiJson(url, {
                method: 'POST',
                body: {
                    videos: st.videoDraft.map((v) => ({
                        id: v.id,
                        category: v.category,
                        title: v.title,
                        video_url: v.video_url.trim(),
                        source_type: v.source_type,
                        duration: v.duration,
                        file_size: v.file_size,
                        visible: v.visible,
                    })),
                },
            });
            st.detail = res.detail;
            st.videoSaving = false;
            closeDrawer('video');
            renderMaterialsCard();
            showToast('success', res.message || 'Đã lưu danh sách video.');
        } catch (err) {
            st.videoSaving = false;
            renderVideoDraftList();
            showToast('error', err.message || 'Không lưu được video.');
        }
    });

    /* ------------------------------------------------------------------------
       Popover Chèn liên kết video (#1081:47344..#1081:54997)
       ------------------------------------------------------------------------ */
    const positionLinkPopover = (triggerEl) => {
        const pop = $('snPgLinkPopover');
        if (!pop) return;
        const popW = Math.min(440, window.innerWidth - 24);
        if (triggerEl) {
            const rect = triggerEl.getBoundingClientRect();
            const left = Math.min(window.innerWidth - popW - 16, Math.max(12, rect.right - popW));
            let top = rect.bottom + 8;
            const estH = pop.offsetHeight || 290;
            if (top + estH > window.innerHeight - 16) {
                top = Math.max(16, rect.top - estH - 8);
            }
            pop.style.left = `${left}px`;
            pop.style.top = `${top}px`;
        } else {
            pop.style.left = `${Math.max(12, window.innerWidth - popW - 24)}px`;
            pop.style.top = '180px';
        }
    };

    const openLinkPopover = (mode, triggerEl) => {
        st.linkPopMode = mode;
        st.linkRows = [{ id: uid('lnk'), url: '', status: 'idle', title: '', source_type: '', duration: '', error: '' }];
        renderLinkPopover();
        const ov = $('snPgLinkPopoverOverlay');
        if (ov) {
            rememberOverlayFocus(ov);
            ov.hidden = false;
            ov.setAttribute('aria-hidden', 'false');
            positionLinkPopover(triggerEl);
            syncBodyScrollLock();
            window.setTimeout(() => focusableWithin(ov.querySelector('[role="dialog"]'))[0]?.focus(), 0);
        }
    };

    const closeLinkPopover = () => {
        const ov = $('snPgLinkPopoverOverlay');
        if (ov) {
            ov.hidden = true;
            ov.setAttribute('aria-hidden', 'true');
            syncBodyScrollLock();
            restoreOverlayFocus(ov);
        }
    };

    const existingUrlsForMode = () => {
        if (st.linkPopMode === 'pre') {
            return st.videoDraft.map((v) => (v.video_url || '').trim().toLowerCase()).filter(Boolean);
        }
        return st.recordDraft.map((v) => (v.url || '').trim().toLowerCase()).filter(Boolean);
    };

    const validateLinkRow = async (row) => {
        const val = (row.url || '').trim();
        if (!val) {
            row.status = 'idle';
            row.error = '';
            renderLinkPopover();
            return;
        }

        // Duplicate check within popover & existing draft (#1081:53710)
        const normalized = val.toLowerCase().replace(/^https?:\/\//, '');
        const dupInDraft = existingUrlsForMode().some((u) => u.replace(/^https?:\/\//, '') === normalized);
        const dupInPop = st.linkRows.some(
            (r) => r.id !== row.id && (r.url || '').trim().toLowerCase().replace(/^https?:\/\//, '') === normalized
        );
        if (dupInDraft || dupInPop) {
            row.status = 'error';
            row.error = 'Liên kết này đã có trong danh sách.';
            renderLinkPopover();
            return;
        }

        row.status = 'checking';
        row.error = '';
        renderLinkPopover();

        try {
            const res = await apiJson(st.endpoints.inspectVideoLink, {
                method: 'POST',
                body: { url: val },
            });
            row.status = 'valid';
            row.url = res.url || val;
            row.title = res.title || '';
            row.source_type = res.source_type || 'youtube';
            row.duration = res.duration || '';
            row.error = '';
        } catch (err) {
            row.status = 'error';
            row.error = err.message || 'Liên kết không hợp lệ. Hỗ trợ YouTube, Vimeo, Google Drive.';
        }
        renderLinkPopover();
    };

    const linkTimers = new Map();

    const renderLinkPopover = () => {
        const box = $('snPgLinkPopRows');
        const insertBtn = $('snPgLinkPopInsertBtn');
        if (!box) return;

        const activeEl = document.activeElement;
        const activeId = activeEl && activeEl.dataset ? activeEl.dataset.lnkInput : null;
        const activeSel = activeId && typeof activeEl.selectionStart === 'number' ? activeEl.selectionStart : null;

        box.innerHTML = st.linkRows
            .map((r, idx) => {
                let statusIcon = '';
                if (r.status === 'checking') {
                    statusIcon = '<i class="fa-solid fa-spinner fa-spin" style="color:#0D99FF;"></i>';
                } else if (r.status === 'valid') {
                    statusIcon = '<i class="fa-regular fa-circle-check" style="color:#10B266;font-size:20px;"></i>';
                } else if (r.status === 'error') {
                    statusIcon = '<i class="fa-regular fa-circle-xmark" style="color:#FA553C;font-size:20px;"></i>';
                }

                return `
                    <div class="sn-pg-pop-row">
                        <label class="sn-pg-label" style="font-size:15px;font-weight:500;color:#8092A8;">Liên kết video ${idx + 1}</label>
                        <div class="sn-pg-pop-input-wrap">
                            <input
                                type="url"
                                class="sn-pg-input${r.status === 'error' ? ' is-error' : ''}"
                                data-lnk-input="${esc(r.id)}"
                                value="${esc(r.url)}"
                                placeholder="Dán liên kết video…"
                            >
                            <span class="sn-pg-pop-status" style="width:22px;height:22px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;">${statusIcon}</span>
                            ${st.linkRows.length > 1 ? `
                                <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--sm sn-pg-sq-btn--danger" data-lnk-del="${esc(r.id)}" title="Xóa dòng">
                                    <i class="fa-regular fa-trash-can"></i>
                                </button>
                            ` : ''}
                        </div>
                        ${r.status === 'checking' ? '<p class="sn-pg-muted-sm">Đang kiểm tra liên kết…</p>' : ''}
                        ${r.error ? `<p class="sn-pg-error-msg">${esc(r.error)}</p>` : ''}
                    </div>
                `;
            })
            .join('');

        if (activeId) {
            const restored = box.querySelector(`[data-lnk-input="${activeId}"]`);
            if (restored) {
                restored.focus();
                if (activeSel !== null) {
                    try { restored.setSelectionRange(activeSel, activeSel); } catch (_) { /* noop */ }
                }
            }
        }

        box.querySelectorAll('[data-lnk-input]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const row = st.linkRows.find((x) => x.id === inp.dataset.lnkInput);
                if (!row) return;
                row.url = inp.value;
                row.status = 'idle';
                row.error = '';
                window.clearTimeout(linkTimers.get(row.id));
                linkTimers.set(
                    row.id,
                    window.setTimeout(() => validateLinkRow(row), 450)
                );
            });
            inp.addEventListener('blur', () => {
                const row = st.linkRows.find((x) => x.id === inp.dataset.lnkInput);
                if (row && row.url.trim() && row.status === 'idle') {
                    window.clearTimeout(linkTimers.get(row.id));
                    validateLinkRow(row);
                }
            });
        });

        box.querySelectorAll('[data-lnk-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                st.linkRows = st.linkRows.filter((x) => x.id !== btn.dataset.lnkDel);
                renderLinkPopover();
            });
        });

        const validRows = st.linkRows.filter((r) => r.status === 'valid');
        const hasError = st.linkRows.some((r) => r.status === 'error' || r.status === 'checking');
        if (insertBtn) {
            insertBtn.disabled = validRows.length === 0 || hasError;
            insertBtn.textContent = validRows.length > 1
                ? `Chèn ${validRows.length} liên kết`
                : 'Chèn liên kết';
        }
    };

    $('snPgVideoOpenLinkPop')?.addEventListener('click', (e) => openLinkPopover('pre', e.currentTarget));
    $('snPgRecordOpenLinkPop')?.addEventListener('click', (e) => openLinkPopover('record', e.currentTarget));
    document.querySelectorAll('[data-pg-close-link-pop]').forEach((el) => {
        el.addEventListener('click', closeLinkPopover);
    });
    $('snPgLinkPopAddRow')?.addEventListener('click', () => {
        st.linkRows.push({ id: uid('lnk'), url: '', status: 'idle', title: '', source_type: '', duration: '', error: '' });
        renderLinkPopover();
    });
    $('snPgLinkPopInsertBtn')?.addEventListener('click', () => {
        const validRows = st.linkRows.filter((r) => r.status === 'valid');
        if (!validRows.length) return;

        if (st.linkPopMode === 'pre') {
            validRows.forEach((r) => {
                st.videoDraft.push({
                    id: uid('v'),
                    category: st.videoTab,
                    title: r.title || 'Video bài giảng',
                    video_url: r.url,
                    source_type: r.source_type || 'youtube',
                    duration: r.duration || '',
                    file_size: '',
                    visible: true,
                    uploading: false,
                    progress: 100,
                    error: '',
                });
            });
            closeLinkPopover();
            renderVideoDraftList();
            showToast('success', `Đã chèn ${validRows.length} liên kết. Tiêu đề lấy tự động, có thể sửa.`);
        } else {
            const recEntry = findRecordEntry(st.recordCourseId);
            const sessNo = st.recordDetailCache?.number || st.detail?.number || '';
            validRows.forEach((r) => {
                const partNo = st.recordDraft.length + 1;
                st.recordDraft.push({
                    id: uid('rec'),
                    title: `Phần ${partNo} · Buổi ${sessNo} · ${recEntry?.course_title || ''}`,
                    url: r.url,
                    source_type: r.source_type || 'youtube',
                    duration: r.duration || '',
                    uploading: false,
                    progress: 100,
                    error: '',
                });
            });
            closeLinkPopover();
            renderRecordDraftList();
            showToast('success', `Đã chèn ${validRows.length} liên kết video record.`);
        }
    });

    /* ------------------------------------------------------------------------
       Flow 6: Drawer Thêm Video Record theo khóa (#1451:82328..#1451:85593)
       ------------------------------------------------------------------------ */
    const findRecordEntry = (courseId) => {
        const list = st.recordDetailCache?.course_records || st.detail?.course_records || [];
        return list.find((r) => Number(r.course_id) === Number(courseId)) || null;
    };

    const openRecordDrawer = async (preselectCourseId = 0) => {
        if (!st.detail || st.archived) return;
        st.recordSessionId = Number(st.detail.id);
        st.recordDetailCache = st.detail;
        st.recordCourseId = Number(preselectCourseId || 0);

        populateRecordSessionSelect();
        populateRecordCourseSelect();
        syncRecordCourseSelection();
        openDrawer('record');
    };

    const populateRecordSessionSelect = () => {
        const sel = $('snPgRecordSessionSelect');
        if (!sel) return;
        const opts = [];
        st.levels.forEach((lv) => {
            (lv.sessions || []).forEach((s) => {
                opts.push(`<option value="${s.id}"${Number(s.id) === st.recordSessionId ? ' selected' : ''}>Buổi ${s.number} · ${esc(s.title)}</option>`);
            });
        });
        sel.innerHTML = opts.join('');
    };

    const populateRecordCourseSelect = () => {
        const sel = $('snPgRecordCourseSelect');
        if (!sel) return;
        const list = st.recordDetailCache?.course_records || [];
        const sub = $('snPgRecordDrawerSub');
        if (sub && st.recordDetailCache) {
            sub.textContent = `${st.program.title} · Buổi ${st.recordDetailCache.number} · ${st.recordDetailCache.title}`;
        }

        if (list.length === 0) {
            sel.innerHTML = '<option value="0">Chưa có khóa học áp dụng chương trình này</option>';
            st.recordCourseId = 0;
            return;
        }

        const options = ['<option value="0">Chọn khóa học</option>'].concat(
            list.map((r) => `<option value="${r.course_id}"${Number(r.course_id) === st.recordCourseId ? ' selected' : ''}>${esc(r.dropdown_label)}</option>`)
        );
        sel.innerHTML = options.join('');
    };

    const syncRecordCourseSelection = () => {
        const strip = $('snPgRecordScheduleStrip');
        const stripTxt = $('snPgRecordScheduleText');
        const stripPill = $('snPgRecordSchedulePill');
        const warnEl = $('snPgRecordBlockedWarn');
        const dropzone = $('snPgRecordDropzone');
        const entry = findRecordEntry(st.recordCourseId);

        if (!entry) {
            if (strip) strip.hidden = true;
            if (warnEl) warnEl.hidden = true;
            dropzone?.classList.add('is-disabled');
            st.recordDraft = [];
            renderRecordDraftList();
            return;
        }

        if (strip) strip.hidden = false;
        if (stripTxt) stripTxt.textContent = entry.schedule_line;
        if (stripPill) {
            stripPill.textContent = entry.phase_pill;
            stripPill.className = `sn-pg-pill ${entry.can_upload ? 'sn-pg-pill--green' : 'sn-pg-pill--gray'}`;
        }

        if (!entry.can_upload) {
            if (warnEl) {
                warnEl.textContent = entry.unlock_hint;
                warnEl.hidden = false;
            }
            dropzone?.classList.add('is-disabled');
            st.recordDraft = [];
        } else {
            if (warnEl) warnEl.hidden = true;
            dropzone?.classList.remove('is-disabled');
            st.recordDraft = (entry.videos || []).map((v) => ({
                id: v.id || uid('rec'),
                title: v.title || '',
                url: v.url || '',
                source_type: v.source_type || 'link',
                duration: v.duration || '',
                uploading: false,
                progress: 100,
                error: '',
            }));
        }

        renderRecordDraftList();
    };

    const renderRecordDraftList = () => {
        const container = $('snPgRecordListContainer');
        const countEl = $('snPgRecordCountLabel');
        const saveBtn = $('snPgRecordSaveBtn');
        if (!container) return;

        const entry = findRecordEntry(st.recordCourseId);
        const total = st.recordDraft.length;
        const anyUploading = st.recordDraft.some((x) => x.uploading);

        if (countEl) countEl.textContent = `${total} video`;
        if (saveBtn) {
            saveBtn.disabled = !entry || !entry.can_upload || total === 0 || anyUploading || st.recordSaving;
            saveBtn.textContent = st.recordSaving
                ? 'Đang lưu...'
                : (total > 0 ? `Lưu ${total} video` : 'Lưu video');
        }

        if (total === 0) {
            container.innerHTML = '';
            return;
        }

        container.innerHTML = st.recordDraft
            .map((item, idx) => `
                <div class="sn-pg-vitem${item.error ? ' is-error' : ''}" data-v-id="${esc(item.id)}" draggable="true">
                    <div class="sn-pg-vitem-top">
                        <span class="sn-pg-vitem-grip" title="Kéo để đổi thứ tự"><i class="fa-solid fa-grip-vertical"></i></span>
                        <span class="sn-pg-vitem-badge">${idx + 1}</span>
                        <input type="text" class="sn-pg-input" data-v-title="${esc(item.id)}" value="${esc(item.title)}" placeholder="Nhập tên phần record...">
                        <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--danger" data-v-remove="${esc(item.id)}" title="Xóa phần này">
                            <i class="fa-regular fa-trash-can"></i>
                        </button>
                    </div>
                    ${item.uploading ? `
                        <div class="sn-pg-vitem-bottom">
                            <input type="text" class="sn-pg-input" value="${esc(item.file_name || 'Đang tải...')} · ${esc(item.file_size || '')}" readonly>
                            <span style="color:#0D99FF;"><i class="fa-solid fa-spinner fa-spin"></i></span>
                        </div>
                        <div class="sn-pg-upload-bar"><span style="width:${item.progress || 5}%"></span></div>
                        <p class="sn-pg-upload-hint">Đang tải lên ${item.progress || 0}% · có thể sửa tiêu đề trong lúc chờ</p>
                    ` : `
                        <div class="sn-pg-vitem-bottom">
                            <input type="text" class="sn-pg-input${item.error ? ' is-error' : ''}" data-v-url="${esc(item.id)}" value="${esc(item.url)}" placeholder="https://youtu.be/...">
                            <input type="text" class="sn-pg-vitem-dur" data-v-dur="${esc(item.id)}" value="${esc(item.duration || '')}" placeholder="00:00">
                        </div>
                        ${item.error ? `<p class="sn-pg-error-msg" style="padding-left:24px;">${esc(item.error)}</p>` : ''}
                    `}
                </div>
            `)
            .join('');

        bindDraftListEvents(container, st.recordDraft, renderRecordDraftList, 'record');
    };

    $('snPgRecordCourseSelect')?.addEventListener('change', (e) => {
        st.recordCourseId = Number(e.target.value || 0);
        syncRecordCourseSelection();
    });

    $('snPgRecordSessionSelect')?.addEventListener('change', async (e) => {
        const nextId = Number(e.target.value || 0);
        if (!nextId) return;
        st.recordSessionId = nextId;
        try {
            const res = await apiJson(buildUrl(st.endpoints.sessionDetail, { session: nextId }));
            st.recordDetailCache = res.detail;
            populateRecordCourseSelect();
            syncRecordCourseSelection();
        } catch (err) {
            showToast('error', err.message || 'Không tải được lịch buổi học.');
        }
    });

    $('snPgRecordPickFile')?.addEventListener('click', () => $('snPgRecordFileInput')?.click());
    $('snPgRecordFileInput')?.addEventListener('change', (e) => {
        uploadFilesWithProgress(e.target.files, 'record');
        e.target.value = '';
    });

    $('snPgRecordSaveBtn')?.addEventListener('click', async () => {
        if (!st.recordCourseId || !st.recordSessionId || st.recordSaving) return;
        st.recordSaving = true;
        renderRecordDraftList();

        try {
            const res = await apiJson(st.endpoints.recordSave, {
                method: 'POST',
                body: {
                    course_id: st.recordCourseId,
                    program_session_id: st.recordSessionId,
                    videos: st.recordDraft.map((v) => ({
                        id: v.id,
                        title: v.title,
                        url: (v.url || '').trim(),
                        source_type: v.source_type,
                        duration: v.duration,
                    })),
                },
            });
            st.recordSaving = false;
            if (st.detail && Number(st.detail.id) === st.recordSessionId && res.course_records) {
                st.detail.course_records = res.course_records;
                renderRecordsCard();
            }
            closeDrawer('record');
            showToast('success', res.message || 'Đã lưu video record.');
        } catch (err) {
            st.recordSaving = false;
            renderRecordDraftList();
            showToast('error', err.message || 'Không lưu được video record.');
        }
    });

    /* ------------------------------------------------------------------------
       Flow 7: Drawer Bài thi của chương trình (#1457:82389..#1457:85818 & #1463:93485)
       ------------------------------------------------------------------------ */
    const openExamDrawer = (stage = 'list', examId = null) => {
        st.examStage = stage;
        st.examActiveId = examId;
        if (stage === 'sections' && examId) {
            const ex = st.exams.find((x) => Number(x.id) === Number(examId));
            st.examOpenSectionId = ex?.sections?.[0]?.id || null;
        }
        renderExamDrawer();
        openDrawer('exam');
    };

    const startExamForm = (exam = null) => {
        const examOnlyCount = st.exams.filter((x) => (x.assessment_kind || 'test') === 'exam').length;
        const defaultKind = examOnlyCount >= st.maxExams ? 'test' : 'test';
        st.examFormDraft = exam
            ? {
                assessment_id: exam.id,
                title: exam.title || '',
                assessment_kind: exam.assessment_kind || 'test',
                exam_type: exam.exam_type || 'midterm',
                duration_minutes: exam.duration_minutes ?? 60,
                pass_score: exam.pass_score ?? 50,
                max_attempts: exam.max_attempts ?? 1,
                sections: (exam.sections || []).map((s) => ({ id: s.id, title: s.title })),
                preparation_notes: exam.preparation_notes || st.defaultPrepNotes,
                important_notes: exam.important_notes || st.defaultImportantNotes,
            }
            : {
                assessment_id: null,
                title: '',
                assessment_kind: defaultKind,
                exam_type: 'midterm',
                duration_minutes: 60,
                pass_score: 50,
                max_attempts: 1,
                sections: [
                    { id: uid('sec'), title: 'Phần 1 · Nghe' },
                    { id: uid('sec'), title: 'Phần 2 · Đọc' },
                    { id: uid('sec'), title: 'Phần 3 · Viết' },
                ],
                preparation_notes: st.defaultPrepNotes,
                important_notes: st.defaultImportantNotes,
            };
        st.examStage = 'form';
        renderExamDrawer();
    };

    const renderExamDrawer = () => {
        const titleEl = $('snPgExamDrawerTitle');
        const subEl = $('snPgExamDrawerSub');
        const bodyEl = $('snPgExamDrawerBody');
        const footEl = $('snPgExamDrawerFoot');
        if (!bodyEl || !footEl) return;

        const count = st.exams.length;
        const examOnlyCount = st.exams.filter((x) => (x.assessment_kind || 'test') === 'exam').length;
        const testOnlyCount = count - examOnlyCount;

        if (st.examStage === 'list') {
            if (titleEl) titleEl.textContent = 'Bài kiểm tra & Bài thi';
            if (subEl) subEl.textContent = `${st.program.title} · Dùng chung cho mọi khóa của chương trình`;

            const listHtml = count === 0
                ? `
                    <div class="sn-pg-exam-row">
                        <div class="sn-pg-exam-row-info">
                            <span class="sn-pg-exam-row-title">Chưa có bài kiểm tra hoặc bài thi</span>
                            <span class="sn-pg-exam-row-meta">0 câu · Chưa đặt thời lượng · Giờ tổ chức đặt riêng ở từng khóa học</span>
                        </div>
                        ${st.archived ? '' : `
                            <button type="button" class="sn-pg-icon-circle sn-pg-icon-circle--white" data-pg-exam-new title="Tạo bài mới">
                                <i class="fa-solid fa-plus"></i>
                            </button>
                        `}
                    </div>
                `
                : st.exams
                    .map((ex) => {
                        const isExam = (ex.assessment_kind || 'test') === 'exam';
                        const kindLabel = ex.assessment_kind_label || (isExam ? 'Bài thi' : 'Bài kiểm tra');
                        const badgeStyle = isExam
                            ? 'background:#FFF1E5;color:#E95308;'
                            : 'background:#EFF5FD;color:#0D99FF;';

                        return `
                        <div class="sn-pg-exam-row">
                            <div class="sn-pg-exam-row-info" style="cursor:pointer;" data-pg-exam-goto-sec="${ex.id}">
                                <span class="sn-pg-exam-row-title" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                    <span>${esc(ex.title)}</span>
                                    <span class="sn-pg-pill" style="${badgeStyle}font-size:11.5px;padding:2px 8px;">${esc(kindLabel)}</span>
                                </span>
                                <span class="sn-pg-exam-row-meta">${ex.questions_count} câu · ${esc(ex.duration_label)} · Giờ tổ chức đặt riêng ở từng khóa học</span>
                            </div>
                            <div style="display:flex;align-items:center;gap:6px;">
                                <button type="button" class="sn-pg-icon-circle sn-pg-icon-circle--white" data-pg-exam-goto-sec="${ex.id}" title="Soạn phần & câu hỏi">
                                    <i class="fa-regular fa-pen-to-square"></i>
                                </button>
                                ${st.archived ? '' : `
                                    <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--danger" data-pg-exam-del="${ex.id}" data-pg-exam-del-title="${esc(ex.title)}" title="Xóa bài">
                                        <i class="fa-regular fa-trash-can"></i>
                                    </button>
                                `}
                            </div>
                        </div>
                    `;
                    })
                    .join('');

            bodyEl.innerHTML = `
                <div class="sn-pg-info-banner">
                    <span><strong>Bài kiểm tra</strong> (hiện trong màn Khóa học): không giới hạn (${testOnlyCount} bài). <strong>Bài thi</strong> (hiện ở trang Bài thi): tối đa ${st.maxExams} bài (${examOnlyCount}/${st.maxExams}).</span>
                </div>
                <div class="sn-pg-block" style="padding:14px;border:1px solid #E4E8ED;">
                    <div class="sn-pg-block-head">
                        <div class="sn-pg-block-head-left">
                            <span class="sn-pg-block-ico" aria-hidden="true"><i class="fa-regular fa-file-lines"></i></span>
                            <h3 class="sn-pg-block-title">Danh sách · ${count} bài</h3>
                        </div>
                    </div>
                    <div class="sn-pg-stack-sm">${listHtml}</div>
                </div>
            `;

            footEl.innerHTML = `
                <button type="button" class="sn-pg-btn sn-pg-btn--white" data-pg-close-drawer="exam">Đóng</button>
                ${st.archived ? '' : `
                    <button type="button" class="sn-pg-btn sn-pg-btn--orange" data-pg-exam-new>Tạo bài mới</button>
                `}
            `;
            footEl.querySelector('[data-pg-close-drawer="exam"]')?.addEventListener('click', () => closeDrawer('exam'));
            return;
        }

        if (st.examStage === 'form' && st.examFormDraft) {
            const f = st.examFormDraft;
            const isEdit = Boolean(f.assessment_id);
            const currentKind = (f.assessment_kind || 'test') === 'exam' ? 'exam' : 'test';
            const otherExamCount = st.exams.filter(
                (x) => (x.assessment_kind || 'test') === 'exam' && Number(x.id) !== Number(f.assessment_id || 0)
            ).length;
            const examLimitBlocked = currentKind === 'exam' && otherExamCount >= st.maxExams;

            if (titleEl) titleEl.textContent = isEdit ? `Chỉnh sửa · ${f.title}` : `Tạo bài mới · ${st.program.title}`;
            if (subEl) subEl.textContent = 'Bài kiểm tra hiển thị trong màn Khóa học · Bài thi hiển thị ở trang Bài thi';

            const typeOptions = Object.entries(st.examTypes)
                .map(([k, lbl]) => `<option value="${esc(k)}"${f.exam_type === k ? ' selected' : ''}>${esc(lbl)}</option>`)
                .join('');

            const attemptOptions = [
                [1, '1 lần'],
                [2, '2 lần'],
                [3, '3 lần'],
                [0, 'Không giới hạn'],
            ]
                .map(([v, lbl]) => `<option value="${v}"${Number(f.max_attempts) === Number(v) ? ' selected' : ''}>${lbl}</option>`)
                .join('');

            const partsHtml = f.sections
                .map((sec, idx) => `
                    <div class="sn-pg-part-input-row">
                        <input type="text" class="sn-pg-input" data-exf-sec="${idx}" value="${esc(sec.title)}" placeholder="VD: Phần ${idx + 1} · Nghe">
                        ${f.sections.length > 1 ? `
                            <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--danger" data-exf-sec-del="${idx}" title="Xóa phần">
                                <i class="fa-regular fa-trash-can"></i>
                            </button>
                        ` : ''}
                    </div>
                `)
                .join('');

            bodyEl.innerHTML = `
                <div class="sn-pg-info-banner">
                    <span><strong>Bài kiểm tra</strong> hiển thị trong tab Bài kiểm tra của màn Khóa học (không giới hạn). <strong>Bài thi</strong> hiển thị ở trang Bài thi (tối đa ${st.maxExams} bài · hiện ${otherExamCount}/${st.maxExams}).</span>
                </div>

                <div class="sn-pg-field">
                    <label class="sn-pg-label" for="snPgExKind">Phân loại hiển thị *</label>
                    <select id="snPgExKind" class="sn-pg-select">
                        <option value="test"${currentKind === 'test' ? ' selected' : ''}>Bài kiểm tra (trong màn Khóa học · không giới hạn)</option>
                        <option value="exam"${currentKind === 'exam' ? ' selected' : ''}>Bài thi (trang Bài thi · tối đa ${st.maxExams} bài)</option>
                    </select>
                    ${examLimitBlocked ? `<p class="sn-pg-exam-limit-warn" style="margin:6px 0 0;">Đã đủ ${st.maxExams} bài thi. Hãy chuyển sang Bài kiểm tra hoặc xóa bớt bài thi cũ.</p>` : ''}
                </div>

                <div class="sn-pg-field">
                    <label class="sn-pg-label" for="snPgExTitle">Tên bài *</label>
                    <input id="snPgExTitle" type="text" maxlength="255" class="sn-pg-input" value="${esc(f.title)}" placeholder="Ví dụ: Kiểm tra giữa kỳ ${esc(st.program.title)}">
                </div>

                <div class="sn-pg-field">
                    <label class="sn-pg-label" for="snPgExType">Kỳ đánh giá *</label>
                    <select id="snPgExType" class="sn-pg-select">${typeOptions}</select>
                </div>

                <div class="sn-pg-two-col">
                    <div class="sn-pg-field">
                        <label class="sn-pg-label" for="snPgExDur">Thời lượng (phút) *</label>
                        <input id="snPgExDur" type="number" min="1" max="600" class="sn-pg-input" value="${esc(f.duration_minutes)}">
                    </div>
                    <div class="sn-pg-field">
                        <label class="sn-pg-label" for="snPgExPass">Điểm đạt (/ 100) *</label>
                        <input id="snPgExPass" type="number" min="0" max="100" class="sn-pg-input" value="${esc(f.pass_score)}">
                    </div>
                </div>

                <div class="sn-pg-field">
                    <label class="sn-pg-label" for="snPgExAttempts">Số lần làm tối đa *</label>
                    <select id="snPgExAttempts" class="sn-pg-select">${attemptOptions}</select>
                </div>

                <div class="sn-pg-field">
                    <label class="sn-pg-label sn-pg-label--strong">Cấu trúc phần thi</label>
                    <div class="sn-pg-stack-sm">${partsHtml}</div>
                    <div>
                        <button type="button" class="sn-pg-ghost-blue" id="snPgExAddPartBtn">
                            <i class="fa-solid fa-plus"></i> Thêm phần
                        </button>
                    </div>
                </div>

                <div class="sn-pg-field sn-pg-field--textarea">
                    <label class="sn-pg-label sn-pg-label--strong" for="snPgExPrep">Chuẩn bị trước khi bắt đầu</label>
                    <textarea id="snPgExPrep" maxlength="1000" rows="6" class="sn-pg-textarea">${esc(f.preparation_notes)}</textarea>
                    <span class="sn-pg-char-count" id="snPgExPrepCount">${(f.preparation_notes || '').length} / 1000 ký tự</span>
                </div>

                <div class="sn-pg-field sn-pg-field--textarea">
                    <label class="sn-pg-label sn-pg-label--strong" for="snPgExImp">Lưu ý</label>
                    <textarea id="snPgExImp" maxlength="300" rows="3" class="sn-pg-textarea">${esc(f.important_notes)}</textarea>
                    <span class="sn-pg-char-count" id="snPgExImpCount">${(f.important_notes || '').length} / 300 ký tự</span>
                </div>
            `;

            footEl.innerHTML = `
                <button type="button" class="sn-pg-btn sn-pg-btn--white" id="snPgExFormCancelBtn">Hủy</button>
                <button type="button" class="sn-pg-btn sn-pg-btn--orange" id="snPgExFormSaveBtn" ${st.examSaving || !f.title.trim() || examLimitBlocked ? 'disabled' : ''}>
                    ${st.examSaving ? 'Đang lưu...' : (isEdit ? 'Lưu thay đổi' : (currentKind === 'exam' ? 'Tạo bài thi' : 'Tạo bài kiểm tra'))}
                </button>
            `;

            const bindFormSync = () => {
                const tEl = $('snPgExTitle');
                const saveBtn = $('snPgExFormSaveBtn');
                tEl?.addEventListener('input', () => {
                    f.title = tEl.value;
                    if (saveBtn) saveBtn.disabled = st.examSaving || !f.title.trim() || examLimitBlocked;
                });
                $('snPgExKind')?.addEventListener('change', (e) => {
                    f.assessment_kind = e.target.value === 'exam' ? 'exam' : 'test';
                    renderExamDrawer();
                });
                $('snPgExType')?.addEventListener('change', (e) => (f.exam_type = e.target.value));
                $('snPgExDur')?.addEventListener('input', (e) => (f.duration_minutes = Number(e.target.value || 60)));
                $('snPgExPass')?.addEventListener('input', (e) => (f.pass_score = Number(e.target.value || 50)));
                $('snPgExAttempts')?.addEventListener('change', (e) => (f.max_attempts = Number(e.target.value || 1)));
                $('snPgExPrep')?.addEventListener('input', (e) => {
                    f.preparation_notes = e.target.value;
                    const cnt = $('snPgExPrepCount');
                    if (cnt) cnt.textContent = `${f.preparation_notes.length} / 1000 ký tự`;
                });
                $('snPgExImp')?.addEventListener('input', (e) => {
                    f.important_notes = e.target.value;
                    const cnt = $('snPgExImpCount');
                    if (cnt) cnt.textContent = `${f.important_notes.length} / 300 ký tự`;
                });
                bodyEl.querySelectorAll('[data-exf-sec]').forEach((inp) => {
                    inp.addEventListener('input', () => {
                        const i = Number(inp.dataset.exfSec);
                        if (f.sections[i]) f.sections[i].title = inp.value;
                    });
                });
                bodyEl.querySelectorAll('[data-exf-sec-del]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        f.sections.splice(Number(btn.dataset.exfSecDel), 1);
                        renderExamDrawer();
                    });
                });
                $('snPgExAddPartBtn')?.addEventListener('click', () => {
                    f.sections.push({ id: uid('sec'), title: `Phần ${f.sections.length + 1}` });
                    renderExamDrawer();
                });
                $('snPgExFormCancelBtn')?.addEventListener('click', () => {
                    st.examStage = f.assessment_id ? 'sections' : 'list';
                    renderExamDrawer();
                });
                saveBtn?.addEventListener('click', saveExamForm);
            };
            bindFormSync();
            return;
        }

        if (st.examStage === 'sections') {
            const ex = st.exams.find((x) => Number(x.id) === Number(st.examActiveId));
            if (!ex) {
                st.examStage = 'list';
                renderExamDrawer();
                return;
            }
            const kindLabel = ex.assessment_kind_label || ((ex.assessment_kind || 'test') === 'exam' ? 'Bài thi' : 'Bài kiểm tra');
            if (titleEl) titleEl.textContent = ex.title;
            if (subEl) subEl.textContent = `${kindLabel} · ${ex.duration_label} · ${ex.max_attempts_label}`;

            const secHtml = (ex.sections || [])
                .map((sec) => {
                    const isOpen = st.examOpenSectionId === sec.id;
                    const qs = sec.questions || [];
                    const qListHtml = qs.length === 0
                        ? '<p class="sn-pg-exam-sec-empty">Chưa có câu hỏi. Bấm “+ Thêm câu hỏi” để soạn câu đầu tiên.</p>'
                        : qs
                            .map((q, idx) => `
                                <div class="sn-pg-exam-qrow">
                                    <span class="sn-pg-exam-qnum">Câu ${idx + 1}</span>
                                    <span class="sn-pg-exam-qpreview">${esc(q.preview || '(Chưa có nội dung)')}</span>
                                    <span class="sn-pg-pill sn-pg-pill--gray">${esc(q.figma_label)}</span>
                                    ${st.archived ? '' : `
                                        <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--sm" data-pg-exam-edit-q="${q.id}" data-pg-exam-sec="${esc(sec.id)}" data-pg-exam-sec-title="${esc(sec.title)}" title="Sửa câu hỏi">
                                            <i class="fa-regular fa-pen-to-square"></i>
                                        </button>
                                    `}
                                </div>
                            `)
                            .join('');

                    return `
                        <div class="sn-pg-exam-sec-card${isOpen ? ' is-open' : ''}">
                            <div class="sn-pg-exam-sec-head">
                                <button type="button" class="sn-pg-exam-sec-toggle" data-pg-exam-toggle-sec="${esc(sec.id)}">
                                    <i class="fa-solid ${isOpen ? 'fa-chevron-up' : 'fa-chevron-down'}" style="font-size:12px;"></i>
                                    <span>${esc(sec.title)}</span>
                                    <span class="sn-pg-pill sn-pg-pill--gray">${qs.length} câu</span>
                                </button>
                                ${st.archived ? '' : `
                                    <button type="button" class="sn-pg-btn sn-pg-btn--white sn-pg-btn--sm" data-pg-exam-add-q="${esc(sec.id)}" data-pg-exam-sec-title="${esc(sec.title)}">
                                        + Thêm câu hỏi
                                    </button>
                                `}
                            </div>
                            ${isOpen ? `<div class="sn-pg-exam-sec-body">${qListHtml}</div>` : ''}
                        </div>
                    `;
                })
                .join('');

            bodyEl.innerHTML = `
                <div class="sn-pg-stack">${secHtml}</div>
                ${st.archived ? '' : `
                    <button type="button" class="sn-pg-btn sn-pg-btn--blue sn-pg-btn--full" id="snPgExamAddSecBtn">+ Thêm phần</button>
                    <div style="display:flex;justify-content:space-between;align-items:center;padding-top:4px;">
                        <button type="button" class="sn-pg-ghost-blue" id="snPgExamEditMetaBtn">
                            <i class="fa-regular fa-pen-to-square"></i> Sửa thông tin &amp; phân loại
                        </button>
                        <button type="button" class="sn-pg-ghost-blue" style="color:#FA553C;" data-pg-exam-del="${ex.id}" data-pg-exam-del-title="${esc(ex.title)}">
                            <i class="fa-regular fa-trash-can"></i> Xóa bài
                        </button>
                    </div>
                `}
            `;

            footEl.innerHTML = `
                <button type="button" class="sn-pg-btn sn-pg-btn--white" id="snPgExamBackListBtn">Quay lại danh sách</button>
            `;

            $('snPgExamBackListBtn')?.addEventListener('click', () => {
                st.examStage = 'list';
                renderExamDrawer();
            });
            $('snPgExamEditMetaBtn')?.addEventListener('click', () => startExamForm(ex));
            $('snPgExamAddSecBtn')?.addEventListener('click', async () => {
                const nextNo = (ex.sections || []).length + 1;
                const title = window.prompt('Nhập tên phần thi mới:', `Phần ${nextNo}`);
                if (title === null) return;
                try {
                    const url = buildUrl(st.endpoints.examsAddSection, { exam: ex.id });
                    const res = await apiJson(url, { method: 'POST', body: { title } });
                    st.exams = res.exams || st.exams;
                    const updated = st.exams.find((x) => Number(x.id) === Number(ex.id));
                    st.examOpenSectionId = updated?.sections?.[updated.sections.length - 1]?.id || st.examOpenSectionId;
                    renderExamsCard();
                    renderExamDrawer();
                    showToast('success', res.message || 'Đã thêm phần thi.');
                } catch (err) {
                    showToast('error', err.message || 'Không thêm được phần thi.');
                }
            });
        }
    };

    const saveExamForm = async () => {
        const f = st.examFormDraft;
        if (!f || !f.title.trim() || st.examSaving) return;
        st.examSaving = true;
        renderExamDrawer();

        try {
            const res = await apiJson(st.endpoints.examsSave, {
                method: 'POST',
                body: {
                    assessment_id: f.assessment_id,
                    title: f.title.trim(),
                    assessment_kind: f.assessment_kind || 'test',
                    exam_type: f.exam_type,
                    duration_minutes: f.duration_minutes,
                    pass_score: f.pass_score,
                    max_attempts: f.max_attempts,
                    sections: f.sections.filter((s) => (s.title || '').trim() !== ''),
                    preparation_notes: f.preparation_notes,
                    important_notes: f.important_notes,
                },
            });
            st.examSaving = false;
            st.exams = res.exams || st.exams;
            st.examActiveId = res.exam?.id || st.examActiveId;
            st.examOpenSectionId = res.exam?.sections?.[0]?.id || null;
            st.examStage = 'sections';
            renderExamsCard();
            updateHeaderMeta();
            renderExamDrawer();
            showToast('success', res.message || 'Đã lưu bài thi.');
        } catch (err) {
            st.examSaving = false;
            renderExamDrawer();
            showToast('error', err.message || 'Không lưu được bài thi.');
        }
    };

    const refreshExamsFromServer = async () => {
        try {
            const res = await apiJson(st.endpoints.examsIndex);
            st.exams = res.exams || st.exams;
            renderExamsCard();
            if (drawers.exam && !drawers.exam.hidden) {
                renderExamDrawer();
            }
        } catch {
            // silent
        }
    };

    /* ------------------------------------------------------------------------
       Confirm Delete Modal & Video Preview Modal
       ------------------------------------------------------------------------ */
    const openDeleteConfirm = ({ title, desc, confirmLabel, onConfirm }) => {
        const modal = $('snPgDeleteModal');
        const t = $('snPgDelTitle');
        const d = $('snPgDelDesc');
        const btn = $('snPgDelConfirmBtn');
        if (t) t.textContent = title;
        if (d) d.textContent = desc;
        if (btn) btn.textContent = confirmLabel || 'Xóa';
        st.pendingDeleteAction = onConfirm;
        if (modal) {
            rememberOverlayFocus(modal);
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            syncBodyScrollLock();
            window.setTimeout(() => modal.querySelector('[data-pg-del-cancel]')?.focus(), 0);
        }
    };

    const closeDeleteConfirm = () => {
        const modal = $('snPgDeleteModal');
        st.pendingDeleteAction = null;
        if (modal) {
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            syncBodyScrollLock();
            restoreOverlayFocus(modal);
        }
    };

    document.querySelectorAll('[data-pg-del-cancel]').forEach((el) => el.addEventListener('click', closeDeleteConfirm));
    $('snPgDelConfirmBtn')?.addEventListener('click', async () => {
        const fn = st.pendingDeleteAction;
        closeDeleteConfirm();
        if (typeof fn === 'function') await fn();
    });

    const openVideoPreview = (title, items) => {
        const modal = $('snPgPreviewModal');
        const t = $('snPgPreviewTitle');
        const b = $('snPgPreviewBody');
        if (!modal || !b) return;
        if (t) t.textContent = title || 'Xem trước video';

        b.innerHTML = items
            .map((it) => {
                const emb = it.embed;
                let player = '';
                if (emb && ['youtube', 'vimeo', 'drive'].includes(emb.type)) {
                    player = `<div class="sn-pg-preview-frame"><iframe src="${esc(emb.src)}" allowfullscreen></iframe></div>`;
                } else if (emb && emb.type === 'file') {
                    player = `<div class="sn-pg-preview-frame"><video controls src="${esc(emb.src)}"></video></div>`;
                } else {
                    player = `<a class="sn-pg-btn sn-pg-btn--blue sn-pg-btn--sm" href="${esc(it.play_url || it.video_url || it.url)}" target="_blank" rel="noopener">Mở liên kết video ↗</a>`;
                }
                return `
                    <div class="sn-pg-stack-sm">
                        ${items.length > 1 ? `<strong style="font-size:15px;">${esc(it.title)}</strong>` : ''}
                        ${player}
                    </div>
                `;
            })
            .join('');

        rememberOverlayFocus(modal);
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        syncBodyScrollLock();
        window.setTimeout(() => modal.querySelector('.sn-pg-close-btn')?.focus(), 0);
    };

    const closeVideoPreview = () => {
        const modal = $('snPgPreviewModal');
        const b = $('snPgPreviewBody');
        if (b) b.innerHTML = '';
        if (modal) {
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            syncBodyScrollLock();
            restoreOverlayFocus(modal);
        }
    };
    document.querySelectorAll('[data-pg-preview-close]').forEach((el) => el.addEventListener('click', closeVideoPreview));

    /* ------------------------------------------------------------------------
       Context Menu for Left Session Item (⋯)
       ------------------------------------------------------------------------ */
    const ctxMenu = $('snPgSessionMenuPop');
    const closeCtxMenu = () => {
        if (ctxMenu) ctxMenu.hidden = true;
        st.ctxSessionId = null;
    };

    const openCtxMenu = (triggerBtn, sessionId) => {
        if (!ctxMenu) return;
        st.ctxSessionId = Number(sessionId);
        const lv = (st.levels || []).find((l) => (l.sessions || []).some((s) => Number(s.id) === Number(sessionId)));
        const idx = lv ? lv.sessions.findIndex((s) => Number(s.id) === Number(sessionId)) : -1;
        const upBtn = ctxMenu.querySelector('[data-pg-ctx-up]');
        const downBtn = ctxMenu.querySelector('[data-pg-ctx-down]');
        if (upBtn) upBtn.disabled = idx <= 0;
        if (downBtn) downBtn.disabled = !lv || idx < 0 || idx >= lv.sessions.length - 1;
        const rect = triggerBtn.getBoundingClientRect();
        ctxMenu.hidden = false;
        const top = Math.min(window.innerHeight - 180, rect.bottom + 4);
        const left = Math.min(window.innerWidth - 224, Math.max(12, rect.right - 210));
        ctxMenu.style.top = `${top}px`;
        ctxMenu.style.left = `${left}px`;
    };

    const moveSessionBy = async (sessionId, delta) => {
        const lv = (st.levels || []).find((l) => (l.sessions || []).some((s) => Number(s.id) === Number(sessionId)));
        if (!lv) return;
        const idx = lv.sessions.findIndex((s) => Number(s.id) === Number(sessionId));
        const targetIdx = idx + delta;
        if (idx < 0 || targetIdx < 0 || targetIdx >= lv.sessions.length) return;
        const arr = lv.sessions.slice();
        const [moved] = arr.splice(idx, 1);
        arr.splice(targetIdx, 0, moved);
        const order = arr.map((s) => Number(s.id));
        try {
            const res = await apiJson(st.endpoints.sessionReorder, {
                method: 'POST',
                body: { level_id: Number(lv.id), order, moved_id: Number(sessionId) },
            });
            if (res && res.ok) {
                if (Array.isArray(res.levels)) st.levels = res.levels;
                else lv.sessions = arr;
                renderNavList();
                if (st.detail && Number(st.detail.id) === Number(sessionId)) {
                    const fresh = findFlatSession(sessionId);
                    if (fresh && fresh.number) {
                        st.detail.number = fresh.number;
                        renderSessionInfoCard();
                    }
                }
                showToast('success', res.message || 'Đã cập nhật thứ tự buổi học.');
            } else {
                showToast('error', (res && res.message) || 'Không thể đổi thứ tự buổi học.');
            }
        } catch (err) {
            showToast('error', 'Không thể đổi thứ tự buổi học.');
        }
    };

    /* ------------------------------------------------------------------------
       Exercise Studio Integration Event (Live Count & Exam Sections Sync)
       ------------------------------------------------------------------------ */
    window.addEventListener('sn-exercise-studio:updated', (ev) => {
        const info = ev.detail || {};
        if (info.scope === 'session' && st.detail && Number(info.targetId) === Number(st.detail.id) && info.groupCounts) {
            (st.detail.exercise_groups || []).forEach((g) => {
                if (info.groupCounts[g.key] !== undefined) {
                    g.count = Number(info.groupCounts[g.key]);
                }
            });
            renderExercisesCard();
        } else if (info.scope === 'assessment') {
            refreshExamsFromServer();
        }
    });

    /* ------------------------------------------------------------------------
       Global Delegated Clicks inside Workspace
       ------------------------------------------------------------------------ */
    document.addEventListener('click', async (e) => {
        // Close floating session menu if clicking outside
        if (ctxMenu && !ctxMenu.hidden && !ctxMenu.contains(e.target) && !e.target.closest('[data-pg-session-menu]')) {
            closeCtxMenu();
        }

        // Toggle level group collapse
        const lvToggle = e.target.closest('[data-pg-toggle-level]');
        if (lvToggle && st.levels.length > 1) {
            const lvId = lvToggle.dataset.pgToggleLevel;
            const list = document.querySelector(`[data-level-list="${lvId}"]`);
            if (list) {
                const nextOpen = list.hidden;
                list.hidden = !nextOpen;
                lvToggle.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
            }
            return;
        }

        // Select session
        const selBtn = e.target.closest('[data-pg-select-session]');
        if (selBtn) {
            const sid = Number(selBtn.dataset.pgSelectSession);
            if (!st.detail || Number(st.detail.id) !== sid) {
                selectSession(sid, false);
            }
            return;
        }

        // Session ⋯ context menu
        const menuBtn = e.target.closest('[data-pg-session-menu]');
        if (menuBtn) {
            e.stopPropagation();
            const sid = Number(menuBtn.dataset.pgSessionMenu);
            if (ctxMenu && !ctxMenu.hidden && st.ctxSessionId === sid) {
                closeCtxMenu();
            } else {
                openCtxMenu(menuBtn, sid);
            }
            return;
        }

        if (e.target.closest('[data-pg-ctx-edit]')) {
            const sid = st.ctxSessionId;
            closeCtxMenu();
            if (sid) {
                if (st.detail && Number(st.detail.id) === sid) {
                    st.inlineEditing = true;
                    renderSessionInfoCard();
                    $('snPgInlineTitle')?.focus();
                } else {
                    selectSession(sid, true);
                }
            }
            return;
        }

        if (e.target.closest('[data-pg-ctx-up]')) {
            const sid = st.ctxSessionId;
            closeCtxMenu();
            if (sid) moveSessionBy(sid, -1);
            return;
        }

        if (e.target.closest('[data-pg-ctx-down]')) {
            const sid = st.ctxSessionId;
            closeCtxMenu();
            if (sid) moveSessionBy(sid, 1);
            return;
        }

        if (e.target.closest('[data-pg-ctx-delete]')) {
            const sid = st.ctxSessionId;
            closeCtxMenu();
            const sInfo = findFlatSession(sid);
            if (!sInfo) return;
            openDeleteConfirm({
                title: `Xóa Buổi ${sInfo.number}?`,
                desc: 'Tài liệu, bài tập và video record của buổi này sẽ bị xóa. Các buổi sau tự lùi số thứ tự. Không thể hoàn tác.',
                confirmLabel: 'Xóa buổi',
                onConfirm: async () => {
                    try {
                        const url = buildUrl(st.endpoints.sessionDestroy, { session: sid });
                        const res = await apiJson(url, { method: 'POST' });
                        st.levels = res.levels || [];
                        st.totalSessions = Number(res.total_sessions || 0);
                        st.detail = res.detail || null;
                        st.inlineEditing = false;
                        renderNavList();
                        renderAllDetailCards();
                        showToast('success', res.message || `Đã xóa Buổi ${sInfo.number}. Các buổi sau đã lùi số thứ tự.`);
                    } catch (err) {
                        showToast('error', err.message || 'Không xóa được buổi học.');
                    }
                },
            });
            return;
        }

        // Open drawers from top/left/cards
        if (e.target.closest('[data-pg-open-add-session]')) {
            openAddSessionDrawer();
            return;
        }
        if (e.target.closest('[data-pg-open-video-drawer]')) {
            openVideoDrawer();
            return;
        }
        if (e.target.closest('[data-pg-open-record]')) {
            openRecordDrawer(0);
            return;
        }
        const recCourseBtn = e.target.closest('[data-pg-open-record-course]');
        if (recCourseBtn) {
            openRecordDrawer(Number(recCourseBtn.dataset.pgOpenRecordCourse));
            return;
        }
        if (e.target.closest('[data-pg-open-exams]')) {
            openExamDrawer('list');
            return;
        }
        const examSecBtn = e.target.closest('[data-pg-open-exam-sections]');
        if (examSecBtn) {
            openExamDrawer('sections', Number(examSecBtn.dataset.pgOpenExamSections));
            return;
        }
        if (e.target.closest('[data-pg-open-settings]')) {
            openDrawer('settings');
            return;
        }

        // Inline Edit Session Info toggle/cancel
        if (e.target.closest('[data-pg-toggle-inline-edit]')) {
            st.inlineEditing = !st.inlineEditing;
            renderSessionInfoCard();
            if (st.inlineEditing) $('snPgInlineTitle')?.focus();
            return;
        }
        if (e.target.closest('[data-pg-cancel-inline-edit]')) {
            st.inlineEditing = false;
            renderSessionInfoCard();
            return;
        }

        // Materials collapse toggle
        if (e.target.closest('[data-pg-toggle-mat-group]')) {
            st.materialsExpanded = !st.materialsExpanded;
            renderMaterialsCard();
            return;
        }

        // Preview structured video
        const prevVid = e.target.closest('[data-pg-preview-video]');
        if (prevVid && st.detail) {
            const vid = (st.detail.videos || []).find((v) => v.id === prevVid.dataset.pgPreviewVideo);
            if (vid) openVideoPreview(`${vid.order_label} ${vid.title}`, [vid]);
            return;
        }

        // Preview legacy material
        const prevLeg = e.target.closest('[data-pg-preview-legacy]');
        if (prevLeg && st.detail) {
            const m = (st.detail.legacy_materials || []).find((x) => x.id === prevLeg.dataset.pgPreviewLegacy);
            if (m) openVideoPreview(m.title, [m]);
            return;
        }

        // Toggle pre-session video visibility (eye / eye-slash)
        const visBtn = e.target.closest('[data-pg-toggle-video-vis]');
        if (visBtn && st.detail) {
            try {
                const url = buildUrl(st.endpoints.sessionVideosToggle, { session: st.detail.id });
                const res = await apiJson(url, {
                    method: 'POST',
                    body: { video_id: visBtn.dataset.pgToggleVideoVis },
                });
                st.detail = res.detail;
                renderMaterialsCard();
                showToast('success', res.message || 'Đã cập nhật hiển thị tài liệu.');
            } catch (err) {
                showToast('error', err.message || 'Không cập nhật được trạng thái hiển thị.');
            }
            return;
        }

        // Delete pre-session video
        const delVidBtn = e.target.closest('[data-pg-delete-video]');
        if (delVidBtn && st.detail) {
            const vidId = delVidBtn.dataset.pgDeleteVideo;
            const vidTitle = delVidBtn.dataset.pgDeleteVideoTitle || 'tài liệu này';
            openDeleteConfirm({
                title: 'Xóa video tài liệu?',
                desc: `Video "${vidTitle}" sẽ bị xóa khỏi Trước buổi học và đồng bộ xuống các khóa đang áp dụng. Không thể hoàn tác.`,
                confirmLabel: 'Xóa video',
                onConfirm: async () => {
                    try {
                        const url = buildUrl(st.endpoints.sessionVideosDelete, { session: st.detail.id });
                        const res = await apiJson(url, { method: 'POST', body: { video_id: vidId } });
                        st.detail = res.detail;
                        renderMaterialsCard();
                        showToast('success', res.message || 'Đã xóa video.');
                    } catch (err) {
                        showToast('error', err.message || 'Không xóa được video.');
                    }
                },
            });
            return;
        }

        // Preview course record videos
        const prevRec = e.target.closest('[data-pg-preview-record]');
        if (prevRec && st.detail) {
            const rec = (st.detail.course_records || []).find((r) => Number(r.course_id) === Number(prevRec.dataset.pgPreviewRecord));
            if (rec && rec.videos?.length) {
                openVideoPreview(`Video record · ${rec.course_title} · Buổi ${st.detail.number}`, rec.videos);
            }
            return;
        }

        // Delete course record videos
        const delRec = e.target.closest('[data-pg-delete-record]');
        if (delRec && st.detail) {
            const cid = Number(delRec.dataset.pgDeleteRecord);
            const cTitle = delRec.dataset.pgDeleteRecordTitle || '';
            openDeleteConfirm({
                title: `Xóa video record của ${cTitle}?`,
                desc: `Tất cả các phần ghi hình Buổi ${st.detail.number} của khóa ${cTitle} sẽ bị gỡ bỏ.`,
                confirmLabel: 'Xóa record',
                onConfirm: async () => {
                    try {
                        const res = await apiJson(st.endpoints.recordDelete, {
                            method: 'POST',
                            body: { course_id: cid, program_session_id: st.detail.id },
                        });
                        if (res.course_records) {
                            st.detail.course_records = res.course_records;
                            renderRecordsCard();
                        }
                        showToast('success', res.message || 'Đã xóa video record.');
                    } catch (err) {
                        showToast('error', err.message || 'Không xóa được video record.');
                    }
                },
            });
            return;
        }

        // Exercise rows -> Embedded SNExerciseStudio
        const exAdd = e.target.closest('[data-pg-ex-add]');
        if (exAdd && st.detail && window.SNExerciseStudio) {
            window.SNExerciseStudio.openPicker({
                scope: 'session',
                targetId: st.detail.id,
                group: exAdd.dataset.pgExAdd,
                groupLabel: exAdd.dataset.pgExLabel,
                targetTitle: st.detail.target_title,
                archived: st.archived,
                allowAll: exAdd.dataset.pgExAllow !== '0',
                showPoints: false,
            });
            return;
        }
        const exList = e.target.closest('[data-pg-ex-list]');
        if (exList && st.detail && window.SNExerciseStudio) {
            window.SNExerciseStudio.openList({
                scope: 'session',
                targetId: st.detail.id,
                group: exList.dataset.pgExList,
                groupLabel: exList.dataset.pgExLabel,
                targetTitle: st.detail.target_title,
                archived: st.archived,
                allowAll: exList.dataset.pgExAllow !== '0',
                showPoints: false,
            });
            return;
        }

        // Exam Drawer internal interactions
        if (e.target.closest('[data-pg-exam-new]')) {
            startExamForm(null);
            return;
        }
        const gotoSec = e.target.closest('[data-pg-exam-goto-sec]');
        if (gotoSec) {
            openExamDrawer('sections', Number(gotoSec.dataset.pgExamGotoSec));
            return;
        }
        const toggleSec = e.target.closest('[data-pg-exam-toggle-sec]');
        if (toggleSec) {
            const sid = toggleSec.dataset.pgExamToggleSec;
            st.examOpenSectionId = st.examOpenSectionId === sid ? null : sid;
            renderExamDrawer();
            return;
        }
        const examAddQ = e.target.closest('[data-pg-exam-add-q]');
        if (examAddQ && window.SNExerciseStudio && st.examActiveId) {
            const ex = st.exams.find((x) => Number(x.id) === Number(st.examActiveId));
            window.SNExerciseStudio.openPicker({
                scope: 'assessment',
                targetId: st.examActiveId,
                group: 'post_practice',
                groupLabel: `Bài thi · ${examAddQ.dataset.pgExamSecTitle || ''}`,
                targetTitle: ex?.title || '',
                sectionKey: examAddQ.dataset.pgExamAddQ,
                closeAfterSave: true,
                archived: st.archived,
                allowAll: true,
                showPoints: true,
            });
            return;
        }
        const examEditQ = e.target.closest('[data-pg-exam-edit-q]');
        if (examEditQ && window.SNExerciseStudio && st.examActiveId) {
            const ex = st.exams.find((x) => Number(x.id) === Number(st.examActiveId));
            window.SNExerciseStudio.openEdit(Number(examEditQ.dataset.pgExamEditQ), {
                scope: 'assessment',
                targetId: st.examActiveId,
                group: 'post_practice',
                groupLabel: `Bài thi · ${examEditQ.dataset.pgExamSecTitle || ''}`,
                targetTitle: ex?.title || '',
                sectionKey: examEditQ.dataset.pgExamSec,
                closeAfterSave: true,
                archived: st.archived,
                allowAll: true,
                showPoints: true,
            });
            return;
        }
        const examDel = e.target.closest('[data-pg-exam-del]');
        if (examDel) {
            const exId = Number(examDel.dataset.pgExamDel);
            const exTitle = examDel.dataset.pgExamDelTitle || 'bài thi này';
            openDeleteConfirm({
                title: `Xóa bài thi "${exTitle}"?`,
                desc: 'Toàn bộ câu hỏi trong bài thi này sẽ bị xóa khỏi chương trình. Không thể hoàn tác.',
                confirmLabel: 'Xóa bài thi',
                onConfirm: async () => {
                    try {
                        const url = buildUrl(st.endpoints.examsDelete, { exam: exId });
                        const res = await apiJson(url, { method: 'POST' });
                        st.exams = res.exams || [];
                        st.examStage = 'list';
                        st.examActiveId = null;
                        renderExamsCard();
                        updateHeaderMeta();
                        renderExamDrawer();
                        showToast('success', res.message || 'Đã xóa bài thi.');
                    } catch (err) {
                        showToast('error', err.message || 'Không xóa được bài thi.');
                    }
                },
            });
        }
    });

    document.addEventListener('keydown', (e) => {
        const exOverlay = $('snExDrawerOverlay');
        if (exOverlay && !exOverlay.hidden) return; // Let Exercise Studio handle its own Escape

        const activeProgramOverlay = Array.from(document.querySelectorAll('.sn-pg-drawer-overlay, .sn-pg-modal-overlay'))
            .filter((overlay) => !overlay.hidden)
            .pop();
        if (e.key === 'Tab' && activeProgramOverlay) {
            const dialog = activeProgramOverlay.querySelector('[role="dialog"]');
            const focusable = focusableWithin(dialog);
            if (!focusable.length) {
                e.preventDefault();
                return;
            }
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (e.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
                e.preventDefault();
                first.focus();
            }
            return;
        }
        if (e.key !== 'Escape') return;

        if ($('snPgDeleteModal') && !$('snPgDeleteModal').hidden) {
            closeDeleteConfirm();
        } else if ($('snPgPreviewModal') && !$('snPgPreviewModal').hidden) {
            closeVideoPreview();
        } else if ($('snPgLinkPopoverOverlay') && !$('snPgLinkPopoverOverlay').hidden) {
            closeLinkPopover();
        } else {
            Object.keys(drawers).forEach((k) => {
                if (drawers[k] && !drawers[k].hidden) closeDrawer(k);
            });
        }
    });

    /* ------------------------------------------------------------------------
       Initial Render
       ------------------------------------------------------------------------ */
    bindNavDragAndDrop();
    renderAllDetailCards();

    if (wsCfg.openDrawer === 'exams') {
        openExamDrawer('list');
    } else if (wsCfg.openDrawer === 'settings' || wsCfg.openDrawer === 'reviews') {
        openDrawer('settings');
    }
})();
