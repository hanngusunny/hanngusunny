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
        let createReturnFocus = null;

        const focusableIn = (root) => Array.from(root?.querySelectorAll(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
        ) || []).filter((el) => !el.hidden && el.getClientRects().length > 0);

        const openCreate = () => {
            if (!overlay) return;
            createReturnFocus = document.activeElement;
            overlay.hidden = false;
            overlay.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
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

        // Close overflow menus when clicking outside
        document.addEventListener('click', (e) => {
            document.querySelectorAll('.sn-pg-more-drop[open]').forEach((d) => {
                if (!d.contains(e.target)) d.removeAttribute('open');
            });
        });

        // Auto-hide index page toast
        const indexToast = document.getElementById('snPgIndexToast');
        if (indexToast) {
            window.setTimeout(() => {
                indexToast.hidden = true;
            }, 4200);
        }

        // Copy & Delete Program Modals (Figma #2652:21700, #2652:21946, #2652:22104)
        const copyModal = document.getElementById('snPgCopyModal');
        const copyForm = document.getElementById('snPgCopyForm');
        const copyTitleEl = document.getElementById('snPgCopyTitle');
        const copyNameInput = document.getElementById('snPgCopyName');
        const copyErrEl = document.getElementById('snPgCopyErr');
        const copySessionsCb = document.getElementById('snPgCopySessions');
        const copySessionsLbl = document.getElementById('snPgCopySessionsLabel');
        const copyExamsCb = document.getElementById('snPgCopyExams');
        const copyExamsLbl = document.getElementById('snPgCopyExamsLabel');

        const delProgModal = document.getElementById('snPgDeleteProgramModal');
        const delProgForm = document.getElementById('snPgDelProgForm');
        const delProgTitleEl = document.getElementById('snPgDelProgTitle');
        const delProgDescEl = document.getElementById('snPgDelProgDesc');

        const delBlkModal = document.getElementById('snPgDeleteBlockedModal');
        const delBlkTitleEl = document.getElementById('snPgDelBlkTitle');
        const delBlkDescEl = document.getElementById('snPgDelBlkDesc');

        const syncIndexBodyLock = () => {
            const anyOpen = [overlay, copyModal, delProgModal, delBlkModal].some((el) => el && !el.hidden);
            document.body.style.overflow = anyOpen ? 'hidden' : '';
        };

        const setModalVisible = (modal, visible) => {
            if (!modal) return;
            modal.hidden = !visible;
            modal.setAttribute('aria-hidden', visible ? 'false' : 'true');
            syncIndexBodyLock();
        };

        const closeAllIndexModals = () => {
            setModalVisible(copyModal, false);
            setModalVisible(delProgModal, false);
            setModalVisible(delBlkModal, false);
        };

        document.querySelectorAll('[data-pg-open-copy]').forEach((btn) => {
            btn.addEventListener('click', () => {
                btn.closest('.sn-pg-more-drop')?.removeAttribute('open');
                const title = btn.dataset.programTitle || '';
                const sessionsCount = Number(btn.dataset.sessionsCount || 0);
                const examsCount = Number(btn.dataset.examsCount || 0);
                if (copyForm) copyForm.action = btn.dataset.copyUrl || '';
                if (copyTitleEl) copyTitleEl.textContent = `Sao chép chương trình ${title}`;
                if (copyNameInput) {
                    copyNameInput.value = `${title} (bản sao)`;
                    copyNameInput.classList.remove('is-error');
                }
                if (copyErrEl) {
                    copyErrEl.textContent = '';
                    copyErrEl.hidden = true;
                }
                if (copySessionsCb) copySessionsCb.checked = true;
                if (copySessionsLbl) copySessionsLbl.textContent = `Buổi học, tài liệu và bài tập (${sessionsCount} buổi)`;
                if (copyExamsCb) copyExamsCb.checked = true;
                if (copyExamsLbl) copyExamsLbl.textContent = `Bài thi (${examsCount} bài thi · không gồm lớp và giờ thi)`;
                setModalVisible(copyModal, true);
                window.setTimeout(() => {
                    copyNameInput?.focus();
                    copyNameInput?.select();
                }, 40);
            });
        });

        copyNameInput?.addEventListener('input', () => {
            copyNameInput.classList.remove('is-error');
            if (copyErrEl) {
                copyErrEl.textContent = '';
                copyErrEl.hidden = true;
            }
        });

        copyForm?.addEventListener('submit', (e) => {
            const val = (copyNameInput?.value || '').trim();
            if (val.length < 3) {
                e.preventDefault();
                copyNameInput?.classList.add('is-error');
                if (copyErrEl) {
                    copyErrEl.textContent = val === ''
                        ? 'Vui lòng nhập tên chương trình mới.'
                        : 'Tên chương trình cần ít nhất 3 ký tự.';
                    copyErrEl.hidden = false;
                }
                copyNameInput?.focus();
            }
        });

        document.querySelectorAll('[data-pg-open-delete-program]').forEach((btn) => {
            btn.addEventListener('click', () => {
                btn.closest('.sn-pg-more-drop')?.removeAttribute('open');
                const title = btn.dataset.programTitle || '';
                const sessionsCount = Number(btn.dataset.sessionsCount || 0);
                const coursesCount = Number(btn.dataset.coursesCount || 0);

                if (coursesCount > 0) {
                    if (delBlkTitleEl) delBlkTitleEl.textContent = `Không thể xóa ${title}`;
                    if (delBlkDescEl) {
                        delBlkDescEl.textContent = `Chương trình đang dùng cho ${coursesCount} khóa. Chỉ xóa được chương trình chưa gắn khóa học nào.`;
                    }
                    setModalVisible(delBlkModal, true);
                    return;
                }

                if (delProgForm) delProgForm.action = btn.dataset.deleteUrl || '';
                if (delProgTitleEl) delProgTitleEl.textContent = `Xóa chương trình ${title}?`;
                if (delProgDescEl) {
                    delProgDescEl.textContent = sessionsCount > 0
                        ? `${sessionsCount} buổi cùng tài liệu, bài tập và bài thi của chương trình sẽ bị xóa và không khôi phục được.`
                        : 'Tất cả nội dung của chương trình sẽ bị xóa và không khôi phục được.';
                }
                setModalVisible(delProgModal, true);
            });
        });

        document.querySelectorAll('[data-pg-copy-close]').forEach((el) => {
            el.addEventListener('click', () => setModalVisible(copyModal, false));
        });
        document.querySelectorAll('[data-pg-delprog-close]').forEach((el) => {
            el.addEventListener('click', () => setModalVisible(delProgModal, false));
        });
        document.querySelectorAll('[data-pg-delblk-close]').forEach((el) => {
            el.addEventListener('click', () => setModalVisible(delBlkModal, false));
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                if (copyModal && !copyModal.hidden) { setModalVisible(copyModal, false); return; }
                if (delProgModal && !delProgModal.hidden) { setModalVisible(delProgModal, false); return; }
                if (delBlkModal && !delBlkModal.hidden) { setModalVisible(delBlkModal, false); return; }
                if (overlay && !overlay.hidden) { closeCreate(); return; }
            }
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
        courseChoices: wsCfg.courseChoices || [],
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
        videoDraft: [],
        videoSaving: false,
        // Inline video link validation timers
        videoLinkTimers: new Map(),
        // Exam Drawer state
        examStage: 'list', // 'list' | 'form' | 'sections'
        examActiveId: null,
        examOpenSectionId: null,
        examFormDraft: null,
        examSaving: false,
        // Attach Courses Drawer state
        attachLoading: false,
        attachSaving: false,
        attachAttached: [],
        attachAvailable: [],
        attachSelectedAdd: new Set(),
        attachSelectedRemove: new Set(),
        attachExpanded: false,
        // Create Exam Drawer state
        ceSchedules: new Map(),
        reopenCreateExamAfterAttach: false,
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

    if (wsCfg.flashMessage) showToast('success', wsCfg.flashMessage);
    else if (wsCfg.flashError) showToast('error', wsCfg.flashError);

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
        exam: $('snPgExamOverlay'),
        settings: $('snPgSettingsOverlay'),
        attachCourses: $('snPgAttachCoursesOverlay'),
        createExam: $('snPgCreateExamOverlay'),
    };

    const syncBodyScrollLock = () => {
        const anyOpen = Object.values(drawers).some((el) => el && !el.hidden)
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
        const examPart = st.exams.length > 0 ? ` · ${st.exams.length} bài thi` : '';
        if (sub) sub.textContent = `${st.totalSessions} buổi · ${coursePart}${examPart}`;

        const attachedPill = $('snPgAttachedPill');
        if (attachedPill) {
            attachedPill.hidden = st.program.courseCount <= 0;
            attachedPill.textContent = `Đã gắn ${st.program.courseCount} khóa`;
        }

        const topActions = $('snPgTopActions');
        if (topActions) topActions.hidden = false;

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

        const eyeSvg = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M15.58 12C15.58 13.98 13.98 15.58 12 15.58C10.02 15.58 8.42 13.98 8.42 12C8.42 10.02 10.02 8.42 12 8.42C13.98 8.42 15.58 10.02 15.58 12Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><path d="M12 20.27C15.53 20.27 18.82 18.19 21.11 14.59C22.01 13.18 22.01 10.81 21.11 9.4C18.82 5.8 15.53 3.72 12 3.72C8.47 3.72 5.18 5.8 2.89 9.4C1.99 10.81 1.99 13.18 2.89 14.59C5.18 18.19 8.47 20.27 12 20.27Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
        const eyeOffSvg = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M14.53 9.47L9.47 14.53C8.82 13.88 8.42 12.99 8.42 12C8.42 10.02 10.02 8.42 12 8.42C12.99 8.42 13.88 8.82 14.53 9.47Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><path d="M17.82 5.77C16.07 4.45 14.07 3.73 12 3.73C8.47 3.73 5.18 5.81 2.89 9.41C1.99 10.82 1.99 13.19 2.89 14.6C3.68 15.84 4.6 16.91 5.6 17.77M8.42 19.53C9.56 20.01 10.77 20.27 12 20.27C15.53 20.27 18.82 18.19 21.11 14.59C22.01 13.18 22.01 10.81 21.11 9.4C20.78 8.88 20.42 8.39 20.05 7.93M15.51 12.7C15.25 14.11 14.1 15.26 12.69 15.52M9.47 14.53L2 22M22 2L14.53 9.47" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
        const trashSvg = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M21 5.98C17.67 5.65 14.32 5.48 10.98 5.48C9 5.48 7.02 5.58 5.04 5.78L3 5.98M8.5 4.97L8.72 3.66C8.88 2.71 9 2 10.69 2H13.31C15 2 15.13 2.75 15.28 3.67L15.5 4.97M18.85 9.14L18.2 19.21C18.09 20.78 18 22 15.21 22H8.79C6 22 5.91 20.78 5.8 19.21L5.15 9.14M10.33 16.5H13.66M9.5 12.5H14.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>`;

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
                        <span class="sn-pg-mat-name">${esc(v.order_label)}. ${esc(v.title)}</span>
                        <span class="sn-pg-mat-meta">${esc(v.meta_label)}</span>
                    </div>
                    <div class="sn-pg-mat-actions">
                        ${st.archived ? `
                            <button type="button" class="sn-pg-sq-btn" data-pg-preview-video="${esc(v.id)}" title="Xem video" aria-label="Xem video">
                                ${eyeSvg}
                            </button>
                        ` : `
                            <button type="button" class="sn-pg-sq-btn" data-pg-toggle-video-vis="${esc(v.id)}" title="${v.visible ? 'Đang hiện với học viên (nhấn để ẩn)' : 'Đang ẩn với học viên (nhấn để hiện)'}" aria-label="${v.visible ? 'Ẩn video' : 'Hiện video'}">
                                ${v.visible ? eyeSvg : eyeOffSvg}
                            </button>
                            <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--danger" data-pg-delete-video="${esc(v.id)}" data-pg-delete-video-title="${esc(v.title)}" title="Xóa video" aria-label="Xóa video">
                                ${trashSvg}
                            </button>
                        `}
                    </div>
                </div>
            `),
            ...legacy.map((m) => `
                <div class="sn-pg-mat-row${m.visible === false ? ' is-hidden-item' : ''}">
                    <span class="sn-pg-mat-ico" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <rect x="2.75" y="5" width="13.5" height="14" rx="3" stroke="#0D99FF" stroke-width="1.8"/>
                            <path d="M16.25 10.2L21 7.5V16.5L16.25 13.8" stroke="#0D99FF" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <div class="sn-pg-mat-info" style="cursor:pointer;" data-pg-preview-legacy="${esc(m.id)}" title="Nhấn để xem trước tài liệu">
                        <span class="sn-pg-mat-name">${esc(m.title)}</span>
                        <span class="sn-pg-mat-meta">${esc(m.meta_label)}</span>
                    </div>
                    <div class="sn-pg-mat-actions">
                        ${st.archived ? `
                            <button type="button" class="sn-pg-sq-btn" data-pg-preview-legacy="${esc(m.id)}" title="Xem tài liệu" aria-label="Xem tài liệu">
                                ${eyeSvg}
                            </button>
                        ` : `
                            <button type="button" class="sn-pg-sq-btn" data-pg-toggle-video-vis="${esc(m.id)}" title="${m.visible === false ? 'Đang ẩn với học viên (nhấn để hiện)' : 'Đang hiện với học viên (nhấn để ẩn)'}" aria-label="${m.visible === false ? 'Hiện tài liệu' : 'Ẩn tài liệu'}">
                                ${m.visible === false ? eyeOffSvg : eyeSvg}
                            </button>
                            <button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--danger" data-pg-delete-video="${esc(m.id)}" data-pg-delete-video-title="${esc(m.title)}" title="Xóa tài liệu" aria-label="Xóa tài liệu">
                                ${trashSvg}
                            </button>
                        `}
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
        `;
    };

    const renderRecordsCard = () => {
        const card = $('snPgRecordsCard');
        if (!card || !st.detail) return;
        const records = st.detail.course_records || [];
        if (records.length === 0) { card.hidden = true; return; }
        card.hidden = false;

        const missingLinks = records.filter((record) => Number(record.completed_count || 0) > Number(record.linked_count || 0)).length;
        const rowsHtml = records.map((record) => {
            const statusClass = record.status === 'complete' ? 'sn-pg-pill--green' : (record.status === 'incomplete' ? 'sn-pg-pill--yellow' : 'sn-pg-pill--gray');
            const editAction = !st.archived
                ? '<button type="button" class="sn-pg-rec-edit" data-pg-open-record-course="' + record.course_id + '" title="Sửa video record" aria-label="Sửa video record của ' + esc(record.course_title) + '"><img src="/assets/images/course-figma/edit.svg" width="24" height="24" alt=""></button>'
                : '';
            return '<div class="sn-pg-rec-row">' +
                '<div class="sn-pg-rec-info"><strong class="sn-pg-rec-course">' + esc(record.course_title) + '</strong><span class="sn-pg-rec-meta">' + esc(record.meta_line) + '</span></div>' +
                '<div class="sn-pg-rec-actions"><span class="sn-pg-pill ' + statusClass + '">' + esc(record.status_label) + '</span>' + editAction + '</div>' +
            '</div>';
        }).join('');

        card.innerHTML = '<div class="sn-pg-block-head"><div class="sn-pg-block-head-left"><span class="sn-pg-block-ico sn-pg-rec-icon" aria-hidden="true"><img src="/assets/images/classroom-figma/video.svg" alt="" width="22" height="22"></span><h3 class="sn-pg-block-title">Video record</h3></div><span class="sn-pg-block-count">' + records.length + ' lớp · ' + missingLinks + ' lớp còn thiếu link</span></div><div class="sn-pg-stack-sm">' + rowsHtml + '</div>';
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
        card.hidden = false;

        const rowsHtml = exams.length === 0
            ? '<div class="sn-pg-exam-empty-inline">Chưa có bài thi nào. Bấm “+ Thêm” để tạo bài thi cho chương trình.</div>'
            : exams
                .map((ex) => {
                    const classesCount = Number(ex.classes_count || 0);
                    const editUrl = ex.legacy_url || buildUrl(st.endpoints.examEditor, { exam: ex.id });

                    return `
                    <div class="sn-pg-ex-row">
                        <a href="${esc(editUrl)}" class="sn-pg-ex-label sn-pg-ex-label--link" title="Mở và soạn câu hỏi bài thi ${esc(ex.title)}">${esc(ex.title)}</a>
                        <div class="sn-pg-ex-right">
                            <span class="sn-pg-pill sn-pg-pill--gray">${classesCount} lớp</span>
                            <a href="${esc(editUrl)}" class="sn-pg-ex-edit-btn" title="Sửa bài thi ${esc(ex.title)}" aria-label="Sửa bài thi ${esc(ex.title)}">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M13.26 3.6L5.05 12.29C4.74 12.62 4.44 13.27 4.38 13.72L4.01 16.96C3.88 18.13 4.72 18.93 5.88 18.73L9.1 18.18C9.55 18.1 10.18 17.77 10.49 17.43L18.7 8.74C20.12 7.24 20.76 5.53 18.55 3.44C16.35 1.37 14.68 2.1 13.26 3.6Z" stroke="#0D99FF" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                    <path d="M11.89 5.05C12.32 7.81 14.56 9.92 17.34 10.2M3 22H21" stroke="#0D99FF" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </a>
                            ${st.archived ? '' : `
                                <button
                                    type="button"
                                    class="sn-pg-ex-del-btn"
                                    data-pg-delete-exam="${esc(ex.id)}"
                                    data-pg-delete-exam-title="${esc(ex.title)}"
                                    title="Xóa bài thi ${esc(ex.title)}"
                                    aria-label="Xóa bài thi ${esc(ex.title)}"
                                >
                                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <path d="M4 7H20M9 7V4.75C9 4.34 9.34 4 9.75 4H14.25C14.66 4 15 4.34 15 4.75V7M6.5 7L7.35 19.15C7.42 20.19 8.29 21 9.34 21H14.66C15.71 21 16.58 20.19 16.65 19.15L17.5 7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                        <path d="M10 11.5V16.5M14 11.5V16.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                    </svg>
                                </button>
                            `}
                        </div>
                    </div>
                `;
                })
                .join('');

        const addBtnHtml = st.archived
            ? ''
            : `
                <button
                    type="button"
                    class="sn-pg-ghost-blue"
                    data-pg-open-create-exam
                    title="Tạo bài thi mới"
                >
                    <i class="fa-solid fa-plus"></i>
                    <span>Thêm</span>
                </button>
            `;

        card.innerHTML = `
            <div class="sn-pg-block-head">
                <div class="sn-pg-block-head-left">
                    <span class="sn-pg-block-ico" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <rect x="4" y="3" width="16" height="18" rx="3" stroke="#FF7614" stroke-width="1.8"/>
                            <path d="M8 8.5H16M8 12.5H16M8 16.5H12.5" stroke="#FF7614" stroke-width="1.8" stroke-linecap="round"/>
                        </svg>
                    </span>
                    <h3 class="sn-pg-block-title">Bài thi</h3>
                    <span class="sn-pg-block-count">${exams.length} bài thi</span>
                </div>
                ${addBtnHtml}
            </div>
            <div class="sn-pg-stack">${rowsHtml}</div>
        `;
    };

    const renderAllDetailCards = () => {
        updateHeaderMeta();
        renderExamsCard();
        if (!st.detail) return;
        renderSessionInfoCard();
        renderMaterialsCard();
        renderRecordsCard();
        renderExercisesCard();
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
            submitBtn.disabled = false;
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
        e.target.classList.remove('is-error');
        const err = $('snPgAddSessionErr');
        if (err) err.hidden = true;
        const btn = $('snPgAddSessionSubmit');
        if (btn) btn.disabled = false;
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
       Flow 4: Drawer Thêm video · Trước buổi học (thống nhất 1 danh sách)
       ------------------------------------------------------------------------ */
    const openVideoDrawer = () => {
        if (!st.detail || st.archived) return;
        st.videoDraft = (st.detail.videos || []).map((v) => ({
            id: v.id || uid('v'),
            category: 'video',
            title: v.title || '',
            video_url: v.video_url || '',
            source_type: v.source_type || 'link',
            duration: v.duration || '',
            file_size: v.file_size || '',
            visible: v.visible !== false,
            uploading: false,
            progress: 100,
            error: '',
            linkStatus: v.video_url ? 'valid' : 'idle',
            autoTitle: false,
        }));
        const subEl = $('snPgVideoDrawerSub');
        if (subEl) subEl.textContent = `Buổi ${st.detail.number} · ${st.detail.title}`;
        renderVideoDraftList();
        openDrawer('video');
    };

    const renderVideoDraftList = () => {
        const container = $('snPgVideoListContainer');
        const countEl = $('snPgVideoCountLabel');
        const saveBtn = $('snPgVideoSaveBtn');
        if (!container) return;

        const items = st.videoDraft;
        const totalAll = items.length;
        const hadExisting = (st.detail?.videos || []).length > 0;
        if (countEl) countEl.textContent = totalAll + ' video';
        if (saveBtn) {
            saveBtn.disabled = st.videoSaving || (totalAll === 0 && !hadExisting);
            saveBtn.textContent = st.videoSaving ? 'Đang lưu...' : (totalAll ? 'Lưu ' + totalAll + ' video' : 'Lưu video');
        }

        container.innerHTML = items.map((item, idx) => {
            const badge = String(idx + 1);
            const status = item.linkStatus || (item.video_url ? 'valid' : 'idle');
            const statusMarkup = status === 'checking'
                ? '<span class="sn-pg-vlink-status is-checking"><i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> Đang kiểm tra</span>'
                : status === 'valid'
                    ? '<span class="sn-pg-vlink-status is-valid"><i class="fa-regular fa-circle-check" aria-hidden="true"></i> Hợp lệ</span>'
                    : '';
            const error = item.error ? '<p class="sn-pg-error-msg" role="alert">' + esc(item.error) + '</p>' : '';
            return '<div class="sn-pg-vitem' + (item.error ? ' is-error' : '') + '" data-v-id="' + esc(item.id) + '" draggable="true">' +
                '<div class="sn-pg-vitem-top">' +
                    '<span class="sn-pg-vitem-badge" title="Kéo để đổi thứ tự">' + badge + '</span>' +
                    '<label class="sn-pg-vlink-field"><span>Liên kết video</span>' +
                        '<span class="sn-pg-vlink-input-wrap"><input type="url" class="sn-pg-input' + (item.error ? ' is-error' : '') + '" data-v-url="' + esc(item.id) + '" value="' + esc(item.video_url) + '" placeholder="Dán liên kết video..." aria-label="Liên kết video ' + badge + '" aria-invalid="' + (item.error ? 'true' : 'false') + '" autocomplete="url">' + statusMarkup + '</span>' +
                    '</label>' +
                    '<button type="button" class="sn-pg-sq-btn sn-pg-sq-btn--danger" data-v-remove="' + esc(item.id) + '" title="Xóa liên kết" aria-label="Xóa liên kết ' + badge + '"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>' +
                '</div>' +
                '<label class="sn-pg-vlink-title"><span>Tiêu đề video</span><input type="text" class="sn-pg-input" data-v-title="' + esc(item.id) + '" value="' + esc(item.title) + '" placeholder="Nhập hoặc chỉnh sửa tiêu đề video..." aria-label="Tiêu đề video ' + badge + '"></label>' +
                error +
            '</div>';
        }).join('');

        bindDraftListEvents(container, st.videoDraft, renderVideoDraftList, 'pre');
    };

    const normalizeVideoUrl = (value) => (value || '').trim().toLowerCase().replace(/^https?:\/\//, '').replace(/\/$/, '');

    const validateDraftVideoLink = async (item) => {
        const value = (item.video_url || '').trim();
        if (!value) {
            item.linkStatus = 'idle';
            item.error = 'Dán liên kết video để tiếp tục.';
            renderVideoDraftList();
            return;
        }
        const normalized = normalizeVideoUrl(value);
        const duplicate = st.videoDraft.some((other) => other.id !== item.id && other.video_url && normalizeVideoUrl(other.video_url) === normalized);
        if (duplicate) {
            item.linkStatus = 'error';
            item.error = 'Liên kết này đã có trong danh sách.';
            renderVideoDraftList();
            return;
        }

        item.linkStatus = 'checking';
        item.error = '';
        renderVideoDraftList();
        try {
            const result = await apiJson(st.endpoints.inspectVideoLink, { method: 'POST', body: { url: value } });
            if ((item.video_url || '').trim() !== value) return;
            item.linkStatus = 'valid';
            item.video_url = result.url || value;
            if (item.autoTitle || !item.title) item.title = result.title || item.title || 'Video bài giảng';
            item.source_type = result.source_type || 'youtube';
            item.duration = result.duration || '';
            item.error = '';
        } catch (err) {
            if ((item.video_url || '').trim() !== value) return;
            item.linkStatus = 'error';
            item.error = err.message || 'Liên kết không hợp lệ. Hỗ trợ YouTube, Vimeo, Google Drive.';
        }
        renderVideoDraftList();
    };

    $('snPgVideoAddLink')?.addEventListener('click', () => {
        const item = { id: uid('v'), category: 'video', title: '', video_url: '', source_type: 'link', duration: '', file_size: '', visible: true, uploading: false, progress: 100, error: '', linkStatus: 'idle', autoTitle: true };
        st.videoDraft.push(item);
        renderVideoDraftList();
        const inputs = $('snPgVideoListContainer')?.querySelectorAll('[data-v-url]');
        inputs?.[inputs.length - 1]?.focus();
    });
    const bindDraftListEvents = (container, arr, rerender, mode) => {
        container.querySelectorAll('[data-v-title]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const it = arr.find((x) => x.id === inp.dataset.vTitle);
                if (it) { it.title = inp.value; it.autoTitle = false; }
            });
        });
        container.querySelectorAll('[data-v-url]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const it = arr.find((x) => x.id === inp.dataset.vUrl);
                if (it) {
                    if (mode === 'pre') {
                        it.video_url = inp.value; it.error = ''; it.linkStatus = 'idle';
                        if (it.autoTitle) it.title = '';
                        window.clearTimeout(st.videoLinkTimers.get(it.id));
                        if (inp.value.trim()) st.videoLinkTimers.set(it.id, window.setTimeout(() => validateDraftVideoLink(it), 650));
                    } else it.url = inp.value;
                    inp.classList.remove('is-error');
                }
            });
            inp.addEventListener('blur', () => {
                if (mode !== 'pre') return;
                const it = arr.find((x) => x.id === inp.dataset.vUrl);
                if (!it || !it.video_url.trim() || it.linkStatus === 'valid' || it.linkStatus === 'checking') return;
                window.clearTimeout(st.videoLinkTimers.get(it.id));
                validateDraftVideoLink(it);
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
                const removeId = btn.dataset.vRemove;
                if (mode === 'pre') {
                    window.clearTimeout(st.videoLinkTimers.get(removeId));
                    st.videoLinkTimers.delete(removeId);
                }
                const idx = arr.findIndex((x) => x.id === removeId);
                if (idx !== -1) {
                    arr.splice(idx, 1);
                    rerender();
                }
            });
        });

        // Drag reorder (preserve text selection inside inputs)
        const cards = container.querySelectorAll('.sn-pg-vitem[draggable="true"]');
        let draggedId = null;
        cards.forEach((card) => {
            card.addEventListener('mousedown', (e) => {
                card.setAttribute('draggable', e.target.closest('input, textarea, button') ? 'false' : 'true');
            });
            card.addEventListener('mouseup', () => {
                card.setAttribute('draggable', 'true');
            });
            card.addEventListener('dragstart', (e) => {
                if (e.target && e.target.closest && e.target.closest('input, textarea, button')) {
                    e.preventDefault();
                    return;
                }
                draggedId = card.dataset.vId;
                card.classList.add('is-dragging');
            });
            card.addEventListener('dragend', () => {
                draggedId = null;
                card.classList.remove('is-dragging');
                card.setAttribute('draggable', 'true');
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

    $('snPgVideoSaveBtn')?.addEventListener('click', async () => {
        if (!st.detail || st.videoSaving) return;

        // Inspect any newly pasted links that have not finished debounced validation yet.
        for (const v of st.videoDraft) {
            if (v.video_url && v.video_url.trim() && v.linkStatus === 'idle') {
                window.clearTimeout(st.videoLinkTimers.get(v.id));
                await validateDraftVideoLink(v);
            }
        }

        // Require every link to pass inspection before saving.
        let missingCount = 0;
        st.videoDraft.forEach((v) => {
            if (!v.video_url || !v.video_url.trim()) { v.error = 'Dán liên kết video để tiếp tục.'; missingCount++; }
            else if (v.linkStatus !== 'valid') { v.error = v.error || 'Kiểm tra liên kết video trước khi lưu.'; missingCount++; }
            else v.error = '';
        });
        if (missingCount > 0) {
            renderVideoDraftList();
            showToast('error', 'Kiểm tra ' + missingCount + ' liên kết video trước khi lưu.');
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
                    { id: uid('sec'), title: 'Phần 1' },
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
        const recCourseBtn = e.target.closest('[data-pg-open-record-course]');
        if (recCourseBtn) {
            const url = new URL(st.endpoints.recordPage, window.location.origin);
            url.searchParams.set('course_id', recCourseBtn.dataset.pgOpenRecordCourse);
            window.location.href = url.toString();
            return;
        }
        if (e.target.closest('[data-pg-open-attach-courses]')) {
            openAttachCoursesDrawer();
            return;
        }
        const delExamBtn = e.target.closest('[data-pg-delete-exam]');
        if (delExamBtn && !st.archived) {
            const examId = Number(delExamBtn.dataset.pgDeleteExam || 0);
            const examTitle = delExamBtn.dataset.pgDeleteExamTitle || 'bài thi này';
            if (examId > 0) {
                openDeleteConfirm({
                    title: `Xóa bài thi “${examTitle}”?`,
                    desc: 'Bài thi sẽ bị xóa khỏi chương trình (bài làm học viên đã nộp vẫn được lưu giữ). Không thể hoàn tác.',
                    confirmLabel: 'Xóa bài thi',
                    onConfirm: async () => {
                        try {
                            const url = buildUrl(st.endpoints.examsDelete, { exam: examId });
                            const res = await apiJson(url, { method: 'POST' });
                            st.exams = res.exams || [];
                            renderExamsCard();
                            updateHeaderMeta();
                            showToast('success', res.message || `Đã xóa bài thi ${examTitle}.`);
                        } catch (err) {
                            showToast('error', err.message || 'Không thể xóa bài thi.');
                        }
                    },
                });
            }
            return;
        }
        if (e.target.closest('[data-pg-open-create-exam]')) {
            openCreateExamDrawer();
            return;
        }
        if (e.target.closest('[data-pg-open-exams]')) {
            openExamDrawer('list');
            return;
        }
        const examSecBtn = e.target.closest('[data-pg-open-exam-sections]');
        if (examSecBtn) {
            const examId = Number(examSecBtn.dataset.pgOpenExamSections);
            if (st.endpoints.examEditor && examId > 0) {
                window.location.href = buildUrl(st.endpoints.examEditor, { exam: examId });
                return;
            }
            openExamDrawer('sections', examId);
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
            if (vid) openVideoPreview(`${vid.order_label}. ${vid.title}`, [vid]);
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

        // Exercise rows -> Embedded SNExerciseStudio
        const exAdd = e.target.closest('[data-pg-ex-add]');
        if (exAdd && st.detail && st.endpoints.exerciseFlow) {
            const url = new URL(st.endpoints.exerciseFlow, window.location.origin);
            url.searchParams.set('target', String(st.detail.id));
            url.searchParams.set('group', exAdd.dataset.pgExAdd || 'post_practice');
            window.location.href = url.toString();
            return;
        }
        const exList = e.target.closest('[data-pg-ex-list]');
        if (exList && st.detail && st.endpoints.exerciseFlow) {
            const url = new URL(st.endpoints.exerciseFlow, window.location.origin);
            url.searchParams.set('target', String(st.detail.id));
            url.searchParams.set('group', exList.dataset.pgExList || 'post_practice');
            window.location.href = url.toString();
            return;
        }

        // Exam Drawer internal interactions
        if (e.target.closest('[data-pg-exam-new]')) {
            startExamForm(null);
            return;
        }
        const gotoSec = e.target.closest('[data-pg-exam-goto-sec]');
        if (gotoSec) {
            const examId = Number(gotoSec.dataset.pgExamGotoSec);
            if (st.endpoints.examEditor && examId > 0) {
                window.location.href = buildUrl(st.endpoints.examEditor, { exam: examId });
                return;
            }
            openExamDrawer('sections', examId);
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
        } else {
            Object.keys(drawers).forEach((k) => {
                if (drawers[k] && !drawers[k].hidden) closeDrawer(k);
            });
        }
    });

    /* ------------------------------------------------------------------------
       ATTACH COURSES DRAWER (Figma GK-01..GK-05)
       ------------------------------------------------------------------------ */
    const attachSearchEl = $('snPgAttachSearch');
    const attachListEl = $('snPgAttachCoursesList');
    const attachSubmitEl = $('snPgAttachCoursesSubmit');

    const statusPillClass = (tone) => {
        if (tone === 'success') return 'sn-pg-pill--green';
        if (tone === 'info') return 'sn-pg-pill--blue';
        return 'sn-pg-pill--gray';
    };

    const updateAttachSubmitBtn = () => {
        if (!attachSubmitEl) return;
        const addCount = st.attachSelectedAdd.size;
        const remCount = st.attachSelectedRemove.size;
        const totalChanges = addCount + remCount;
        const hasSelectableAvailable = (st.attachAvailable || []).some((c) => Boolean(c.can_attach));
        attachSubmitEl.disabled = st.attachSaving || totalChanges === 0;
        if (st.attachSaving) {
            attachSubmitEl.textContent = 'Đang lưu...';
        } else if (addCount > 0 && remCount === 0) {
            attachSubmitEl.textContent = `Gắn ${addCount} khóa`;
        } else if (remCount > 0) {
            attachSubmitEl.textContent = 'Lưu';
        } else {
            attachSubmitEl.textContent = hasSelectableAvailable ? 'Gắn khóa' : 'Lưu';
        }
    };

    const renderAttachCoursesList = () => {
        if (!attachListEl) return;
        if (st.attachLoading) {
            attachListEl.innerHTML = '<p class="sn-pg-muted-sm">Đang tải danh sách khóa học...</p>';
            updateAttachSubmitBtn();
            return;
        }

        const q = normSearch(attachSearchEl?.value || '');
        const hasFilter = q !== '';

        const matchItem = (c) => {
            if (!q) return true;
            const hay = normSearch(`${c.code} ${c.title} ${c.display_title} ${c.subtitle}`);
            return hay.includes(q);
        };

        const attachedFiltered = (st.attachAttached || []).filter(matchItem);
        const availableFiltered = (st.attachAvailable || []).filter(matchItem);

        const renderCourseCard = (c, mode) => {
            const cid = Number(c.id);
            const pillCls = statusPillClass(c.lifecycle_tone);

            if (mode === 'attached') {
                const isRemoving = st.attachSelectedRemove.has(cid);
                const detachActionHtml = c.can_detach
                    ? `<button type="button" class="sn-pg-attach-detach-btn${isRemoving ? ' is-undo' : ''}" data-attach-toggle-detach="${cid}">${isRemoving ? 'Hoàn tác' : 'Gỡ'}</button>`
                    : '';

                return `
                    <div class="sn-pg-attach-item is-attached${isRemoving ? ' is-removing' : ''}" data-attach-row="${cid}">
                        <span class="sn-pg-attach-info">
                            <span class="sn-pg-attach-name">${esc(c.display_title)}</span>
                            <span class="sn-pg-attach-sub">${esc(isRemoving ? 'Sẽ gỡ khỏi chương trình khi bấm Lưu' : c.subtitle)}</span>
                        </span>
                        <span class="sn-pg-pill ${pillCls}">${esc(c.lifecycle_label)}</span>
                        ${detachActionHtml}
                    </div>
                `;
            }

            const isChecked = st.attachSelectedAdd.has(cid);
            const isDisabledAvailable = !c.can_attach;
            const stateCls = isDisabledAvailable
                ? ' is-disabled'
                : (isChecked ? ' is-selected' : '');

            return `
                <label class="sn-pg-attach-item${stateCls}" data-attach-row="${cid}">
                    <span class="sn-pg-attach-cb-wrap">
                        <input
                            type="checkbox"
                            class="sn-pg-attach-cb"
                            data-attach-cb="${cid}"
                            data-attach-mode="available"
                            ${isChecked ? 'checked' : ''}
                            ${isDisabledAvailable ? 'disabled' : ''}
                        >
                        <span class="sn-pg-attach-cb-box" aria-hidden="true">
                            <svg width="12" height="12" viewBox="0 0 12 12" fill="none">
                                <path d="M2.2 6.2L4.8 8.8L9.8 3.4" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </span>
                    </span>
                    <span class="sn-pg-attach-info">
                        <span class="sn-pg-attach-name">${esc(c.display_title)}</span>
                        <span class="sn-pg-attach-sub">${esc(c.subtitle)}</span>
                    </span>
                    <span class="sn-pg-pill ${pillCls}">${esc(c.lifecycle_label)}</span>
                </label>
            `;
        };

        const parts = [];
        parts.push(`<h3 class="sn-pg-attach-sec-title">Đã gắn · ${st.attachAttached.length} khóa</h3>`);

        if (attachedFiltered.length === 0) {
            parts.push('<p class="sn-pg-muted-sm">Chưa có khóa học nào phù hợp.</p>');
        } else {
            const recentCount = attachedFiltered.filter((c) => Boolean(c.is_recent)).length;
            const defaultLimit = 3 + recentCount;
            const visibleAttached = (!st.attachExpanded && !hasFilter && attachedFiltered.length > defaultLimit)
                ? attachedFiltered.slice(0, defaultLimit)
                : attachedFiltered;
            visibleAttached.forEach((c) => parts.push(renderCourseCard(c, 'attached')));
            if (!st.attachExpanded && !hasFilter && attachedFiltered.length > defaultLimit) {
                const remain = attachedFiltered.length - defaultLimit;
                parts.push(`<button type="button" class="sn-pg-attach-more-btn" data-attach-expand>và ${remain} khóa khác</button>`);
            }
        }

        parts.push('<h3 class="sn-pg-attach-sec-title" style="margin-top:8px;">Có thể gắn</h3>');
        if (availableFiltered.length === 0) {
            parts.push('<p class="sn-pg-muted-sm">Không có khóa học nào khả dụng để gắn.</p>');
        } else {
            availableFiltered.forEach((c) => parts.push(renderCourseCard(c, 'available')));
        }

        attachListEl.innerHTML = parts.join('');
        updateAttachSubmitBtn();
    };

    const openAttachCoursesDrawer = async () => {
        if (st.archived || !st.endpoints.coursesIndex) return;
        st.attachSelectedAdd = new Set();
        st.attachSelectedRemove = new Set();
        st.attachExpanded = false;
        if (attachSearchEl) attachSearchEl.value = '';
        st.attachLoading = true;
        renderAttachCoursesList();
        openDrawer('attachCourses');

        try {
            const res = await apiJson(st.endpoints.coursesIndex);
            st.attachAttached = res.attached || [];
            st.attachAvailable = res.available || [];
        } catch (err) {
            showToast('error', err.message || 'Không tải được danh sách khóa học.');
        } finally {
            st.attachLoading = false;
            renderAttachCoursesList();
        }
    };

    attachSearchEl?.addEventListener('input', renderAttachCoursesList);
    attachListEl?.addEventListener('click', (e) => {
        if (e.target.closest('[data-attach-expand]')) {
            st.attachExpanded = true;
            renderAttachCoursesList();
            return;
        }
        const detachBtn = e.target.closest('[data-attach-toggle-detach]');
        if (detachBtn) {
            const cid = Number(detachBtn.dataset.attachToggleDetach);
            if (st.attachSelectedRemove.has(cid)) st.attachSelectedRemove.delete(cid);
            else st.attachSelectedRemove.add(cid);
            renderAttachCoursesList();
        }
    });
    attachListEl?.addEventListener('change', (e) => {
        const cb = e.target.closest('[data-attach-cb]');
        if (!cb || cb.disabled) return;
        const cid = Number(cb.dataset.attachCb);
        const mode = cb.dataset.attachMode;
        if (mode === 'available') {
            if (cb.checked) st.attachSelectedAdd.add(cid);
            else st.attachSelectedAdd.delete(cid);
            cb.closest('.sn-pg-attach-item')?.classList.toggle('is-selected', cb.checked);
        } else if (mode === 'attached') {
            if (!cb.checked) st.attachSelectedRemove.add(cid);
            else st.attachSelectedRemove.delete(cid);
        }
        updateAttachSubmitBtn();
    });

    attachSubmitEl?.addEventListener('click', async () => {
        if (st.attachSaving || !st.endpoints.coursesAttach) return;
        const attachIds = Array.from(st.attachSelectedAdd);
        const detachIds = Array.from(st.attachSelectedRemove);
        if (attachIds.length === 0 && detachIds.length === 0) return;

        st.attachSaving = true;
        updateAttachSubmitBtn();
        try {
            const res = await apiJson(st.endpoints.coursesAttach, {
                method: 'POST',
                body: { attach_ids: attachIds, detach_ids: detachIds },
            });
            st.program.courseCount = Number(res.courseCount ?? st.program.courseCount);
            if (Array.isArray(res.courseChoices)) {
                st.courseChoices = res.courseChoices;
            }
            if (res.coursesPayload) {
                st.attachAttached = res.coursesPayload.attached || [];
                st.attachAvailable = res.coursesPayload.available || [];
            }
            st.attachSelectedAdd = new Set();
            st.attachSelectedRemove = new Set();
            updateHeaderMeta();
            renderCreateExamClassOptions();
            closeDrawer('attachCourses');
            showToast('success', res.message || 'Đã cập nhật khóa học.');
            if (st.reopenCreateExamAfterAttach) {
                st.reopenCreateExamAfterAttach = false;
                openCreateExamDrawer();
            }
        } catch (err) {
            showToast('error', err.message || 'Không thể gắn khóa học.');
        } finally {
            st.attachSaving = false;
            updateAttachSubmitBtn();
        }
    });

    /* ------------------------------------------------------------------------
       CREATE EXAM DRAWER INSIDE WORKSPACE (Figma BT-A 02..03a · 24H + Draft)
       ------------------------------------------------------------------------ */
    const ceForm = $('snPgCreateExamForm');
    const ceTitle = $('snPgCeTitle');
    const ceDuration = $('snPgCeDuration');
    const cePrepNotes = $('snPgCePrepNotes');
    const ceImpNotes = $('snPgCeImportantNotes');
    const ceWrap = $('snPgCeClassWrap');
    const ceSearch = $('snPgCeClassSearch');
    const ceToggle = $('snPgCeClassToggle');
    const cePanel = $('snPgCeClassPanel');
    const ceChips = $('snPgCeClassChips');
    const ceNoCourseHint = $('snPgCeNoCourseHint');
    const ceSchedSection = $('snPgCeSchedSection');
    const ceSchedList = $('snPgCeSchedList');
    const ceSubmit = $('snPgCeSubmit');
    const ceDraftKey = `sn_pg_create_exam_draft_${st.program.id}`;

    const pad2 = (n) => String(n).padStart(2, '0');
    const normTime24 = (raw) => {
        const clean = String(raw || '').trim().replace(/[^\d:]/g, '');
        let h;
        let m;
        if (/^\d{1,2}:\d{1,2}$/.test(clean)) {
            [h, m] = clean.split(':').map(Number);
        } else if (/^\d{3,4}$/.test(clean)) {
            h = Number(clean.slice(0, clean.length - 2));
            m = Number(clean.slice(-2));
        } else if (/^\d{1,2}$/.test(clean)) {
            h = Number(clean);
            m = 0;
        } else {
            return null;
        }
        if (Number.isNaN(h) || Number.isNaN(m) || h < 0 || h > 23 || m < 0 || m > 59) return null;
        return `${pad2(h)}:${pad2(m)}`;
    };

    const ceSaveDraft = () => {
        try {
            const schedulesObj = {};
            const checkedIds = Array.from(cePanel?.querySelectorAll('input[type="checkbox"]:checked') || []).map((cb) => String(cb.value));
            checkedIds.forEach((cid) => {
                const s = st.ceSchedules.get(cid);
                if (s) {
                    schedulesObj[cid] = {
                        open_date: s.open_date || '',
                        open_time: s.open_time || '',
                        close_date: s.close_date || '',
                        close_time: s.close_time || '',
                    };
                }
            });
            window.sessionStorage.setItem(ceDraftKey, JSON.stringify({
                title: ceTitle?.value || '',
                duration_minutes: ceDuration?.value || '',
                preparation_notes: cePrepNotes?.value ?? '',
                important_notes: ceImpNotes?.value ?? '',
                checkedIds,
                schedules: schedulesObj,
            }));
        } catch (_) {}
    };

    const ceClearDraft = () => {
        try { window.sessionStorage.removeItem(ceDraftKey); } catch (_) {}
    };

    const ceRestoreDraftIfEmpty = () => {
        if ((ceTitle?.value || '').trim() !== '' || (ceDuration?.value || '').trim() !== '') return;
        try {
            const raw = window.sessionStorage.getItem(ceDraftKey);
            if (!raw) return;
            const d = JSON.parse(raw);
            if (!d || typeof d !== 'object') return;
            if (ceTitle && d.title) ceTitle.value = d.title;
            if (ceDuration && d.duration_minutes) ceDuration.value = d.duration_minutes;
            if (cePrepNotes && typeof d.preparation_notes === 'string' && d.preparation_notes !== '') cePrepNotes.value = d.preparation_notes;
            if (ceImpNotes && typeof d.important_notes === 'string' && d.important_notes !== '') ceImpNotes.value = d.important_notes;
            if (Array.isArray(d.checkedIds) && cePanel) {
                d.checkedIds.forEach((cid) => {
                    const cb = cePanel.querySelector(`input[type="checkbox"][value="${CSS.escape(String(cid))}"]`);
                    if (cb) cb.checked = true;
                    const sc = d.schedules?.[String(cid)];
                    if (sc) {
                        st.ceSchedules.set(String(cid), {
                            open_date: sc.open_date || '',
                            open_time: sc.open_time || '',
                            close_date: sc.close_date || '',
                            close_time: sc.close_time || '',
                            open_err: '',
                            close_err: '',
                        });
                    }
                });
            }
        } catch (_) {}
    };

    const ceSetErr = (id, msg) => {
        const el = $(id);
        if (!el) return;
        el.textContent = msg || '';
        el.hidden = !msg;
    };
    const ceSetPanelOpen = (open) => {
        if (!cePanel) return;
        cePanel.hidden = !open;
        ceWrap?.classList.toggle('is-open', open);
        ceSearch?.setAttribute('aria-expanded', open ? 'true' : 'false');
        ceToggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    const ceSyncSubmitBtn = () => {
        if (!ceSubmit) return;
        const hasTitle = (ceTitle?.value || '').trim().length > 0;
        const hasDur = Number(ceDuration?.value || 0) > 0;
        ceSubmit.disabled = !(hasTitle && hasDur);
    };
    const ceFilterOpts = () => {
        const q = normSearch(ceSearch?.value || '');
        cePanel?.querySelectorAll('[data-ce-class-opt]').forEach((el) => {
            el.hidden = q !== '' && !normSearch(el.dataset.search || '').includes(q);
        });
    };
    const renderCreateExamSelected = () => {
        const checked = Array.from(cePanel?.querySelectorAll('input[type="checkbox"]:checked') || []);
        if (ceChips) {
            ceChips.hidden = checked.length === 0;
            ceChips.innerHTML = checked
                .map((cb) => `
                    <span class="sn-pg-ce-chip">
                        <span>${esc(cb.dataset.code || cb.dataset.label)}</span>
                        <button type="button" data-ce-uncheck="${esc(cb.value)}" aria-label="Bỏ lớp">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="9.25" stroke="currentColor" stroke-width="1.8"/>
                                <path d="M9.2 9.2L14.8 14.8M14.8 9.2L9.2 14.8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                            </svg>
                        </button>
                    </span>
                `)
                .join('');
        }
        if (ceSchedSection) ceSchedSection.hidden = checked.length === 0;
        if (ceSchedList) {
            ceSchedList.innerHTML = checked.map((cb, idx) => {
                const cid = String(cb.value);
                const rowSt = st.ceSchedules.get(cid) || {
                    open_date: '',
                    open_time: '',
                    close_date: '',
                    close_time: '',
                    open_err: '',
                    close_err: '',
                };
                st.ceSchedules.set(cid, rowSt);
                const codeTitle = cb.dataset.code || cb.dataset.label;
                return `
                    <div class="sn-pg-ce-sched-card" data-ce-sched-cid="${esc(cid)}">
                        <div class="sn-pg-ce-sched-head">
                            <strong title="${esc(cb.dataset.label)}">${esc(codeTitle)}</strong>
                        </div>
                        <input type="hidden" name="schedules[${idx}][course_id]" value="${esc(cid)}">
                        <input type="hidden" name="schedules[${idx}][open_date]" data-ce-sh="open_date" value="${esc(rowSt.open_date)}">
                        <input type="hidden" name="schedules[${idx}][open_time]" data-ce-sh="open_time" value="${esc(rowSt.open_time)}">
                        <input type="hidden" name="schedules[${idx}][close_date]" data-ce-sh="close_date" value="${esc(rowSt.close_date)}">
                        <input type="hidden" name="schedules[${idx}][close_time]" data-ce-sh="close_time" value="${esc(rowSt.close_time)}">
                        <div class="sn-pg-ce-sched-stack">
                            <div class="sn-pg-field">
                                <label class="sn-pg-label">Mở bài *</label>
                                <div class="sn-dt24-group${rowSt.open_err ? ' is-error' : ''}">
                                    <input class="sn-pg-input sn-dt24-date" type="date" data-ce-sf="open_date" value="${esc(rowSt.open_date)}" aria-label="Ngày mở bài" required>
                                    <div class="sn-dt24-time-wrap">
                                        <input class="sn-pg-input sn-dt24-time" type="text" inputmode="numeric" maxlength="5" autocomplete="off" list="sn-exam-time-24h-list" placeholder="08:00" data-ce-sf="open_time" value="${esc(rowSt.open_time)}" aria-label="Giờ mở bài (24h)" required>
                                        <span class="sn-dt24-badge" aria-hidden="true">24h</span>
                                    </div>
                                </div>
                                ${rowSt.open_err ? `<p class="sn-pg-ce-field-err">${esc(rowSt.open_err)}</p>` : ''}
                            </div>
                            <div class="sn-pg-field">
                                <label class="sn-pg-label">Đóng bài *</label>
                                <div class="sn-dt24-group${rowSt.close_err ? ' is-error' : ''}">
                                    <input class="sn-pg-input sn-dt24-date" type="date" data-ce-sf="close_date" value="${esc(rowSt.close_date)}" aria-label="Ngày đóng bài" required>
                                    <div class="sn-dt24-time-wrap">
                                        <input class="sn-pg-input sn-dt24-time" type="text" inputmode="numeric" maxlength="5" autocomplete="off" list="sn-exam-time-24h-list" placeholder="23:59" data-ce-sf="close_time" value="${esc(rowSt.close_time)}" aria-label="Giờ đóng bài (24h)" required>
                                        <span class="sn-dt24-badge" aria-hidden="true">24h</span>
                                    </div>
                                </div>
                                ${rowSt.close_err ? `<p class="sn-pg-ce-field-err">${esc(rowSt.close_err)}</p>` : ''}
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        }
        ceSyncSubmitBtn();
    };

    const renderCreateExamClassOptions = () => {
        if (!cePanel) return;
        const prevChecked = new Set(
            Array.from(cePanel.querySelectorAll('input[type="checkbox"]:checked')).map((cb) => String(cb.value))
        );
        const choices = st.courseChoices || [];
        const empty = choices.length === 0;

        ceWrap?.classList.toggle('is-disabled', empty);
        if (ceSearch) {
            ceSearch.disabled = empty;
            ceSearch.placeholder = empty
                ? `Chưa có lớp nào dùng ${st.program.title}`
                : 'Tìm và chọn lớp (chọn được nhiều lớp)';
            if (empty) ceSearch.value = '';
        }
        if (ceToggle) ceToggle.disabled = empty;
        if (ceNoCourseHint) ceNoCourseHint.hidden = !empty;

        cePanel.innerHTML = choices.map((c) => {
            const cid = String(c.id);
            const isChk = prevChecked.has(cid);
            return `
                <label class="sn-pg-ce-picker-opt" data-ce-class-opt data-search="${esc(`${c.label} ${c.code}`)}">
                    <input type="checkbox" value="${esc(cid)}" data-code="${esc(c.code)}" data-label="${esc(c.label)}" ${isChk ? 'checked' : ''}>
                    <span>${esc(c.label)}</span>
                </label>
            `;
        }).join('');

        if (empty) ceSetPanelOpen(false);
        renderCreateExamSelected();
    };

    const openCreateExamDrawer = () => {
        if (st.archived) return;
        renderCreateExamClassOptions();
        ceRestoreDraftIfEmpty();
        renderCreateExamSelected();
        openDrawer('createExam');
        window.setTimeout(() => ceTitle?.focus(), 40);
    };

    $('snPgCeQuickAttach')?.addEventListener('click', () => {
        ceSaveDraft();
        st.reopenCreateExamAfterAttach = true;
        closeDrawer('createExam');
        openAttachCoursesDrawer();
    });

    ceSearch?.addEventListener('focus', () => { if (!ceSearch.disabled) { ceSetPanelOpen(true); ceFilterOpts(); } });
    ceSearch?.addEventListener('click', (e) => { e.stopPropagation(); if (!ceSearch.disabled) { ceSetPanelOpen(true); ceFilterOpts(); } });
    ceSearch?.addEventListener('input', () => { ceSetPanelOpen(true); ceFilterOpts(); });
    ceToggle?.addEventListener('click', (e) => {
        e.stopPropagation();
        if (ceToggle.disabled) return;
        const next = Boolean(cePanel?.hidden);
        ceSetPanelOpen(next);
        if (next) { ceFilterOpts(); ceSearch?.focus(); }
    });
    document.addEventListener('click', (e) => {
        if (cePanel && !cePanel.hidden && !e.target.closest('#snPgCeClassPicker')) ceSetPanelOpen(false);
    });
    cePanel?.addEventListener('change', () => {
        ceSetErr('snPgCeErrClasses', '');
        renderCreateExamSelected();
        ceSaveDraft();
    });
    ceChips?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-ce-uncheck]');
        if (!btn) return;
        const cb = cePanel?.querySelector(`input[type="checkbox"][value="${CSS.escape(btn.dataset.ceUncheck)}"]`);
        if (cb) { cb.checked = false; renderCreateExamSelected(); ceSaveDraft(); }
    });
    const ceSyncCardFromDom = (card, normalizeDisplay = false) => {
        if (!card) return;
        const cid = card.dataset.ceSchedCid;
        const rowSt = st.ceSchedules.get(cid) || { open_date: '', open_time: '', close_date: '', close_time: '', open_err: '', close_err: '' };
        const od = card.querySelector('[data-ce-sf="open_date"]');
        const ot = card.querySelector('[data-ce-sf="open_time"]');
        const cd = card.querySelector('[data-ce-sf="close_date"]');
        const ct = card.querySelector('[data-ce-sf="close_time"]');
        if (od) rowSt.open_date = od.value.trim();
        if (ot) {
            const raw = ot.value.trim();
            const n = normalizeDisplay ? normTime24(raw) : null;
            if (n) { ot.value = n; rowSt.open_time = n; } else { rowSt.open_time = raw; }
        }
        if (cd) rowSt.close_date = cd.value.trim();
        if (ct) {
            const raw = ct.value.trim();
            const n = normalizeDisplay ? normTime24(raw) : null;
            if (n) { ct.value = n; rowSt.close_time = n; } else { rowSt.close_time = raw; }
        }
        st.ceSchedules.set(cid, rowSt);
        const setH = (k, v) => { const el = card.querySelector(`[data-ce-sh="${k}"]`); if (el) el.value = v; };
        setH('open_date', rowSt.open_date);
        setH('open_time', normTime24(rowSt.open_time) || rowSt.open_time);
        setH('close_date', rowSt.close_date);
        setH('close_time', normTime24(rowSt.close_time) || rowSt.close_time);
    };
    const ceOnSchedChange = (e) => {
        const inp = e.target.closest('[data-ce-sf]');
        const card = inp?.closest('[data-ce-sched-cid]');
        if (!inp || !card) return;
        if (inp.dataset.ceSf === 'open_time' || inp.dataset.ceSf === 'close_time') {
            inp.value = inp.value.replace(/[^\d:]/g, '').slice(0, 5);
        }
        if (inp.dataset.ceSf === 'open_date' && inp.value) {
            const closeDateEl = card.querySelector('[data-ce-sf="close_date"]');
            if (closeDateEl && !closeDateEl.value) closeDateEl.value = inp.value;
        }
        ceSyncCardFromDom(card, false);
        const rowSt = st.ceSchedules.get(card.dataset.ceSchedCid);
        if (rowSt) {
            if (inp.dataset.ceSf.startsWith('open_')) rowSt.open_err = '';
            if (inp.dataset.ceSf.startsWith('close_')) rowSt.close_err = '';
        }
        inp.closest('.sn-dt24-group')?.classList.remove('is-error');
        inp.closest('.sn-pg-field')?.querySelector('.sn-pg-ce-field-err')?.remove();
        ceSaveDraft();
    };
    ceSchedList?.addEventListener('input', ceOnSchedChange);
    ceSchedList?.addEventListener('change', ceOnSchedChange);
    ceSchedList?.addEventListener('focusout', (e) => {
        const inp = e.target.closest('[data-ce-sf="open_time"], [data-ce-sf="close_time"]');
        const card = inp?.closest('[data-ce-sched-cid]');
        if (inp && card) {
            ceSyncCardFromDom(card, true);
            ceSaveDraft();
        }
    });
    ceTitle?.addEventListener('input', () => { ceSetErr('snPgCeErrTitle', ''); ceSyncSubmitBtn(); ceSaveDraft(); });
    ceDuration?.addEventListener('input', () => { ceSetErr('snPgCeErrDuration', ''); ceSyncSubmitBtn(); ceSaveDraft(); });
    cePrepNotes?.addEventListener('input', ceSaveDraft);
    ceImpNotes?.addEventListener('input', ceSaveDraft);

    ceForm?.addEventListener('submit', (e) => {
        ceSchedList?.querySelectorAll('[data-ce-sched-cid]').forEach((card) => ceSyncCardFromDom(card, true));

        const title = (ceTitle?.value || '').trim();
        const dur = Number(ceDuration?.value || 0);
        const checked = Array.from(cePanel?.querySelectorAll('input[type="checkbox"]:checked') || []);

        let hasError = false;
        ceSetErr('snPgCeErrTitle', '');
        ceSetErr('snPgCeErrDuration', '');
        ceSetErr('snPgCeErrClasses', '');

        if (title.length < 3) {
            ceSetErr('snPgCeErrTitle', 'Vui lòng nhập tên bài thi (tối thiểu 3 ký tự).');
            hasError = true;
        }
        if (dur < 1 || dur > 600) {
            ceSetErr('snPgCeErrDuration', 'Thời gian làm bài từ 1 đến 600 phút.');
            hasError = true;
        }

        checked.forEach((cb) => {
            const cid = String(cb.value);
            const rowSt = st.ceSchedules.get(cid) || { open_date: '', open_time: '', close_date: '', close_time: '', open_err: '', close_err: '' };
            const otNorm = normTime24(rowSt.open_time);
            const ctNorm = normTime24(rowSt.close_time);
            rowSt.open_err = '';
            rowSt.close_err = '';

            if (!rowSt.open_date || !otNorm) {
                rowSt.open_err = 'Nhập đủ ngày và giờ mở (24h, VD: 08:00)';
                hasError = true;
            } else {
                rowSt.open_time = otNorm;
            }
            if (!rowSt.close_date || !ctNorm) {
                rowSt.close_err = 'Nhập đủ ngày và giờ đóng (24h, VD: 23:59)';
                hasError = true;
            } else {
                rowSt.close_time = ctNorm;
            }
            if (!rowSt.open_err && !rowSt.close_err) {
                if (`${rowSt.close_date} ${rowSt.close_time}` <= `${rowSt.open_date} ${rowSt.open_time}`) {
                    rowSt.close_err = 'Giờ đóng phải sau giờ mở';
                    hasError = true;
                } else {
                    const diffDays = (new Date(`${rowSt.close_date}T00:00:00`) - new Date(`${rowSt.open_date}T00:00:00`)) / 86400000;
                    if (diffDays > 30) {
                        rowSt.close_err = 'Khung giờ tối đa 30 ngày';
                        hasError = true;
                    }
                }
            }
            st.ceSchedules.set(cid, rowSt);
        });

        if (hasError) {
            e.preventDefault();
            renderCreateExamSelected();
            return;
        }
        ceClearDraft();
    });

    /* ------------------------------------------------------------------------
       Initial Render
       ------------------------------------------------------------------------ */
    bindNavDragAndDrop();
    renderAllDetailCards();
    renderCreateExamClassOptions();

    if (wsCfg.openCreateExamDrawer) {
        const oldScheds = Array.isArray(wsCfg.oldExamSchedules) ? wsCfg.oldExamSchedules : [];
        oldScheds.forEach((row) => {
            const cid = String(row?.course_id || '');
            if (!cid) return;
            const cb = cePanel?.querySelector(`input[type="checkbox"][value="${CSS.escape(cid)}"]`);
            if (cb) cb.checked = true;
            st.ceSchedules.set(cid, {
                open_date: String(row.open_date || ''),
                open_time: String(row.open_time || '').slice(0, 5),
                close_date: String(row.close_date || ''),
                close_time: String(row.close_time || '').slice(0, 5),
                open_err: '',
                close_err: '',
            });
        });
        renderCreateExamSelected();
        openDrawer('createExam');
    } else if (wsCfg.openDrawer === 'exams') {
        openCreateExamDrawer();
    } else if (wsCfg.openDrawer === 'settings' || wsCfg.openDrawer === 'reviews') {
        openDrawer('settings');
    }
})();
