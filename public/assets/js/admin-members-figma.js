(function () {
    'use strict';

    const cfgEl = document.getElementById('mb-page-config');
    if (!cfgEl) return;

    let config = {};
    try {
        config = JSON.parse(cfgEl.textContent || '{}');
    } catch (e) {
        return;
    }

    const TEACHER_ROLES = ['teacher', 'lecturer'];
    const STUDENT_ROLES = ['student', 'study_abroad_student'];

    const state = {
        activeTeacherId: null,
        activeTeacherWeek: config.currentWeek || '',
        activeTeacherPayload: null,
        editingUserId: null,
        deletingUserId: null,
        lastConfirmedStudentCourseId: '',
        pendingCourseChange: null,
    };
    const overlayFocusReturn = new WeakMap();

    /* ----------------------------------------------------------------------
     * Helpers
     * -------------------------------------------------------------------- */
    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function showToast(type, message) {
        if (!message) return;
        const root = document.getElementById('mb-toast-root');
        if (!root) return;

        const visibleDrawer = document.querySelector('.mb-overlay:not([hidden]) .mb-drawer');
        root.classList.toggle('is-drawer-open', Boolean(visibleDrawer));
        if (visibleDrawer) {
            root.style.setProperty('--mb-toast-drawer-width', String(visibleDrawer.offsetWidth) + 'px');
        } else {
            root.style.removeProperty('--mb-toast-drawer-width');
        }

        const isError = type === 'error';
        root.setAttribute('aria-live', isError ? 'assertive' : 'polite');

        const el = document.createElement('div');
        el.className = 'mb-toast' + (isError ? ' mb-toast--error' : '');
        el.setAttribute('role', isError ? 'alert' : 'status');
        const ico = isError
            ? '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.25" stroke="currentColor" stroke-width="2"/><path d="M12 8V13M12 16H12.01" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>'
            : '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.25" stroke="currentColor" stroke-width="2"/><path d="M8.5 12.2L10.8 14.5L15.6 9.7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        el.innerHTML = '<span class="mb-toast-ico">' + ico + '</span><span>' + esc(message) + '</span>';
        root.appendChild(el);

        setTimeout(() => {
            el.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
            el.style.opacity = '0';
            el.style.transform = 'translateY(-8px)';
            setTimeout(() => el.remove(), 260);
        }, 4000);
    }

    function openOverlay(el) {
        if (!el) return;
        if (el.hidden) {
            overlayFocusReturn.set(el, document.activeElement);
        }
        el.hidden = false;
        el.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';

        const dialog = el.querySelector('[role="dialog"]');
        const firstFocusable = getFocusableElements(dialog)[0];
        if (firstFocusable) firstFocusable.focus();
    }

    function closeOverlay(el) {
        if (!el) return;
        el.hidden = true;
        el.setAttribute('aria-hidden', 'true');
        const anyOpen = document.querySelector('.mb-overlay:not([hidden])');
        if (!anyOpen) {
            document.body.style.overflow = '';
        }

        const returnTarget = overlayFocusReturn.get(el);
        if (returnTarget instanceof HTMLElement && returnTarget.isConnected && !anyOpen) {
            returnTarget.focus();
        }
    }

    function getFocusableElements(container) {
        if (!container) return [];
        return Array.from(container.querySelectorAll(
            'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
        )).filter((element) => !element.hidden && element.getAttribute('aria-hidden') !== 'true' && element.getClientRects().length > 0);
    }

    function closeAllDropdowns(exceptWrap) {
        document.querySelectorAll('[data-mb-dropdown]').forEach((wrap) => {
            if (wrap === exceptWrap) return;
            const trigger = wrap.querySelector('[data-mb-dropdown-trigger]');
            const menu = wrap.querySelector('[data-mb-dropdown-menu]');
            if (trigger) trigger.setAttribute('aria-expanded', 'false');
            if (menu) menu.hidden = true;
        });

        const tdWeekBtn = document.getElementById('mb-td-week-trigger');
        const tdWeekMenu = document.getElementById('mb-td-week-menu');
        if (exceptWrap !== 'td-week' && tdWeekBtn && tdWeekMenu) {
            tdWeekBtn.setAttribute('aria-expanded', 'false');
            tdWeekMenu.hidden = true;
        }
    }

    /* ----------------------------------------------------------------------
     * Toolbar: Search, Status Dropdown, Week Popover
     * -------------------------------------------------------------------- */
    const filterForm = document.getElementById('mb-filter-form');
    const searchInput = document.getElementById('mb-search-input');
    const searchClear = document.getElementById('mb-search-clear');
    const statusInput = document.getElementById('mb-status-input');
    const weekInput = document.getElementById('mb-week-input');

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

    document.querySelectorAll('[data-mb-dropdown]').forEach((wrap) => {
        const trigger = wrap.querySelector('[data-mb-dropdown-trigger]');
        const menu = wrap.querySelector('[data-mb-dropdown-menu]');
        if (!trigger || !menu) return;

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const willOpen = menu.hidden;
            closeAllDropdowns(willOpen ? wrap : null);
            menu.hidden = !willOpen;
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });
    });

    document.querySelectorAll('[data-mb-pick-status]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (statusInput) statusInput.value = btn.getAttribute('data-mb-pick-status') || '';
            if (filterForm) filterForm.submit();
        });
    });

    document.querySelectorAll('[data-mb-pick-week]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (weekInput) weekInput.value = btn.getAttribute('data-mb-pick-week') || '';
            if (filterForm) filterForm.submit();
        });
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('[data-mb-dropdown]') && !e.target.closest('.mb-td-week-wrap')) {
            closeAllDropdowns(null);
        }
        const multiWrap = document.getElementById('mb-course-multiselect');
        const multiPanel = document.getElementById('mb-course-panel');
        const teacherSearchWrap = document.getElementById('mb-teacher-course-wrap');
        const teacherSearchInput = document.getElementById('mb-teacher-course-search');
        const teacherToggleBtn = document.getElementById('mb-teacher-course-toggle');
        if (multiWrap && multiPanel && !multiPanel.hidden && !e.target.closest('#mb-course-multiselect')) {
            multiPanel.hidden = true;
            if (teacherSearchWrap) teacherSearchWrap.classList.remove('is-open');
            if (teacherSearchInput) teacherSearchInput.setAttribute('aria-expanded', 'false');
            if (teacherToggleBtn) teacherToggleBtn.setAttribute('aria-expanded', 'false');
        }
        const stuMultiWrap = document.getElementById('mb-student-course-multiselect');
        const stuMultiPanel = document.getElementById('mb-student-course-panel');
        const stuSearchWrap = document.getElementById('mb-student-course-wrap');
        const stuSearchInput = document.getElementById('mb-student-course-search');
        const stuToggleBtn = document.getElementById('mb-student-course-toggle');
        if (stuMultiWrap && stuMultiPanel && !stuMultiPanel.hidden && !e.target.closest('#mb-student-course-multiselect')) {
            stuMultiPanel.hidden = true;
            if (stuSearchWrap) stuSearchWrap.classList.remove('is-open');
            if (stuSearchInput) stuSearchInput.setAttribute('aria-expanded', 'false');
            if (stuToggleBtn) stuToggleBtn.setAttribute('aria-expanded', 'false');
        }
    });

    /* ----------------------------------------------------------------------
     * Teacher Weekly Quality Detail Drawer
     * -------------------------------------------------------------------- */
    const teacherDrawer = document.getElementById('mb-teacher-drawer');

    const tdName = document.getElementById('mb-td-name');
    const tdSub = document.getElementById('mb-td-sub');
    const tdEditBtn = document.getElementById('mb-td-edit-btn');
    const tdLockBtn = document.getElementById('mb-td-lock-btn');
    const tdDeleteBtn = document.getElementById('mb-td-delete-btn');
    const tdWeekTrigger = document.getElementById('mb-td-week-trigger');
    const tdWeekMenu = document.getElementById('mb-td-week-menu');
    const tdWeekCaption = document.getElementById('mb-td-week-caption');
    const tdWeekLabel = document.getElementById('mb-td-week-label');
    const tdEvalCount = document.getElementById('mb-td-eval-count');
    const tdStudentsSub = document.getElementById('mb-td-students-sub');
    const tdAssessCount = document.getElementById('mb-td-assess-count');
    const tdBody = document.getElementById('mb-td-body');

    function renderTeacherLoading() {
        if (!tdBody) return;
        tdBody.innerHTML = `
            <div class="mb-td-loading">
                <div class="mb-skeleton"></div>
                <div class="mb-skeleton"></div>
                <div class="mb-skeleton"></div>
            </div>
        `;
    }

    function renderTeacherDetail(data) {
        state.activeTeacherPayload = data;
        const t = data.teacher || {};
        const w = data.week || {};

        const tdAvatar = document.getElementById('mb-td-avatar');
        if (tdAvatar) {
            if (t.avatar_url) {
                tdAvatar.outerHTML = `<img id="mb-td-avatar" src="${esc(t.avatar_url)}" alt="${esc(t.full_name)}" class="mb-avatar mb-avatar--lg mb-avatar--img">`;
            } else {
                const cur = document.getElementById('mb-td-avatar');
                if (cur && cur.tagName === 'IMG') {
                    cur.outerHTML = `<span id="mb-td-avatar" class="mb-avatar mb-avatar--lg mb-avatar--blue">${esc(t.initials || 'GV')}</span>`;
                } else if (cur) {
                    cur.className = 'mb-avatar mb-avatar--lg mb-avatar--blue';
                    cur.textContent = t.initials || 'GV';
                }
            }
        }

        if (tdName) tdName.textContent = t.full_name || 'Giáo viên';
        if (tdSub) {
            const roleLbl = t.role_label || 'Giáo viên';
            const courseCount = Number(t.active_courses_count || 0);
            const statusSuffix = t.status === 'inactive' ? ' · Đã khóa' : '';
            tdSub.textContent = `${roleLbl} · ${courseCount} khóa đang dạy${statusSuffix}`;
        }

        if (tdEditBtn) tdEditBtn.hidden = config.canManageMembers === false;
        if (tdLockBtn) {
            tdLockBtn.hidden = !t.can_manage;
            const isInactive = t.status === 'inactive';
            tdLockBtn.className = 'mb-icon-btn ' + (isInactive ? 'mb-icon-btn--unlock' : 'mb-icon-btn--lock');
            tdLockBtn.title = isInactive ? 'Mở khóa tài khoản' : 'Khóa tài khoản';
        }
        if (tdDeleteBtn) {
            tdDeleteBtn.hidden = !t.can_manage;
        }

        if (tdWeekCaption) tdWeekCaption.textContent = w.caption || 'Số liệu theo tuần hiện tại';
        if (tdWeekLabel) tdWeekLabel.textContent = w.full_label || '';

        // Highlight selected week in drawer week menu
        document.querySelectorAll('[data-mb-td-pick-week]').forEach((btn) => {
            btn.classList.toggle('is-selected', btn.getAttribute('data-mb-td-pick-week') === w.key);
        });

        const evalCnt = Number(data.evaluated_count || 0);
        const stuCnt = Number(data.evaluated_students_count || 0);
        const assessCnt = Number(data.assessments_graded_count || 0);

        if (tdEvalCount) {
            tdEvalCount.textContent = String(evalCnt);
            tdEvalCount.classList.toggle('is-zero', evalCnt === 0);
        }
        if (tdStudentsSub) {
            tdStudentsSub.textContent = `${stuCnt} học sinh được đánh giá`;
        }
        if (tdAssessCount) {
            tdAssessCount.textContent = String(assessCnt);
            tdAssessCount.classList.toggle('is-zero', assessCnt === 0);
        }

        if (!tdBody) return;

        const students = Array.isArray(data.students) ? data.students : [];
        if (students.length === 0) {
            tdBody.innerHTML = `
                <div class="mb-empty-state mb-empty-state--drawer">
                    <div class="mb-empty-ico" aria-hidden="true">
                        <svg width="72" height="72" viewBox="0 0 72 72" fill="none">
                            <circle cx="36" cy="36" r="36" fill="#E9F2FE"/>
                            <rect x="22" y="18" width="28" height="36" rx="5" fill="#FFFFFF"/>
                            <circle cx="36" cy="34" r="10" fill="#2A7BF6"/>
                            <path d="M32.5 30.5L39.5 37.5M39.5 30.5L32.5 37.5" stroke="#FFFFFF" stroke-width="2.4" stroke-linecap="round"/>
                            <rect x="27" y="48" width="18" height="2.6" rx="1.3" fill="#D5E4FB"/>
                        </svg>
                    </div>
                    <h3 class="mb-empty-title">${esc(data.empty_title || 'Tuần này chưa có bài đánh giá')}</h3>
                    <p class="mb-empty-desc">${esc(data.empty_message || '')}</p>
                </div>
            `;
            return;
        }

        const cardsHtml = students.map((stu, idx) => {
            const isOpen = idx === 1;
            const avatarHtml = stu.avatar_url
                ? `<img src="${esc(stu.avatar_url)}" alt="${esc(stu.full_name)}" class="mb-avatar mb-avatar--img">`
                : `<span class="mb-avatar mb-avatar--blue">${esc(stu.initials || 'HV')}</span>`;

            const itemsHtml = (stu.items || []).map((item) => `
                <div class="mb-review-item">
                    <div class="mb-review-head">
                        <span class="mb-review-kind">${esc(item.kind_label || 'Nhận xét')}</span>
                        <span class="mb-review-time">${esc(item.timestamp_label || '')}</span>
                    </div>
                    <p class="mb-review-comment">${esc(item.comment || '')}</p>
                    <div class="mb-review-source">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 7v14"/>
                            <path d="M3 4h6a3 3 0 0 1 3 3v14a3 3 0 0 0-3-3H3z"/>
                            <path d="M21 4h-6a3 3 0 0 0-3 3v14a3 3 0 0 1 3-3h6z"/>
                        </svg>
                        <span>${esc(item.source_label || '')}</span>
                    </div>
                </div>
            `).join('');

            return `
                <article class="mb-stu-card ${isOpen ? 'is-open' : ''}" data-mb-stu-card>
                    <button type="button" class="mb-stu-trigger" data-mb-stu-toggle aria-expanded="${isOpen ? 'true' : 'false'}">
                        <span class="mb-stu-left">
                            ${avatarHtml}
                            <span class="mb-stu-info">
                                <span class="mb-stu-name">${esc(stu.full_name)}</span>
                                <span class="mb-stu-course">${esc(stu.course_label || 'Khóa học')}</span>
                            </span>
                        </span>
                        <span class="mb-stu-right">
                            <span class="mb-stu-pill">${Number(stu.items_count || 0)} bài</span>
                            <span class="mb-stu-chevron" aria-hidden="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="6 9 12 15 18 9"/>
                                </svg>
                            </span>
                        </span>
                    </button>
                    <div class="mb-stu-body" ${isOpen ? '' : 'hidden'}>
                        ${itemsHtml}
                    </div>
                </article>
            `;
        }).join('');

        tdBody.innerHTML = `
            <div class="mb-td-section">
                <h3 class="mb-td-section-title">Học sinh được đánh giá trong tuần (${stuCnt})</h3>
                <div class="mb-stu-list">${cardsHtml}</div>
            </div>
        `;
    }

    async function loadTeacherDetail(teacherId, weekKey) {
        state.activeTeacherId = teacherId;
        state.activeTeacherWeek = weekKey || config.currentWeek || '';
        openOverlay(teacherDrawer);
        renderTeacherLoading();

        const url = `${config.routes.teacherDetailBase}/${encodeURIComponent(teacherId)}/chi-tiet?week=${encodeURIComponent(state.activeTeacherWeek)}`;
        try {
            const resp = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await resp.json();
            if (!resp.ok || !data.ok) {
                throw new Error(data.message || 'Không tải được dữ liệu giáo viên.');
            }
            renderTeacherDetail(data);
        } catch (err) {
            if (tdBody) {
                tdBody.innerHTML = `<div class="mb-empty-state mb-empty-state--drawer"><p class="mb-empty-desc">${esc(err.message || 'Lỗi tải dữ liệu.')}</p></div>`;
            }
        }
    }

    document.querySelectorAll('[data-mb-view-teacher]').forEach((el) => {
        el.addEventListener('click', (e) => {
            e.stopPropagation();
            const tid = el.getAttribute('data-mb-view-teacher');
            if (tid) {
                loadTeacherDetail(tid, config.currentWeek);
            }
        });
    });

    if (tdBody) {
        tdBody.addEventListener('click', (e) => {
            const toggle = e.target.closest('[data-mb-stu-toggle]');
            if (!toggle) return;
            const card = toggle.closest('[data-mb-stu-card]');
            const body = card ? card.querySelector('.mb-stu-body') : null;
            if (!card || !body) return;
            const opening = body.hidden;
            body.hidden = !opening;
            card.classList.toggle('is-open', opening);
            toggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
        });
    }

    if (tdWeekTrigger && tdWeekMenu) {
        tdWeekTrigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const willOpen = tdWeekMenu.hidden;
            closeAllDropdowns(willOpen ? 'td-week' : null);
            tdWeekMenu.hidden = !willOpen;
            tdWeekTrigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });
    }

    document.querySelectorAll('[data-mb-td-pick-week]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const wk = btn.getAttribute('data-mb-td-pick-week') || '';
            if (tdWeekMenu) tdWeekMenu.hidden = true;
            if (tdWeekTrigger) tdWeekTrigger.setAttribute('aria-expanded', 'false');
            if (state.activeTeacherId) {
                loadTeacherDetail(state.activeTeacherId, wk);
            }
        });
    });

    // Teacher drawer header account actions (Edit / Lock / Delete)
    if (tdEditBtn) {
        tdEditBtn.addEventListener('click', () => {
            const t = state.activeTeacherPayload?.teacher;
            if (!t) return;
            closeOverlay(teacherDrawer);
            openMemberForm(true, {
                id: t.id,
                fullName: t.full_name,
                username: t.username,
                phone: t.phone,
                email: t.email,
                role: t.role,
                status: t.status,
                studentCode: t.student_code,
                courseIds: t.course_ids || [],
            });
        });
    }

    if (tdLockBtn) {
        tdLockBtn.addEventListener('click', () => {
            const t = state.activeTeacherPayload?.teacher;
            if (!t) return;
            handleToggleStatus(t.id);
        });
    }

    if (tdDeleteBtn) {
        tdDeleteBtn.addEventListener('click', () => {
            const t = state.activeTeacherPayload?.teacher;
            if (!t) return;
            closeOverlay(teacherDrawer);
            openDeleteModal(t.id, t.full_name);
        });
    }

    /* ----------------------------------------------------------------------
     * Add / Edit Member Drawer
     * -------------------------------------------------------------------- */
    const memberDrawer = document.getElementById('mb-member-drawer');
    const memberForm = document.getElementById('mb-member-form');
    const formTitle = document.getElementById('mb-form-title');
    const formSubmit = document.getElementById('mb-form-submit');
    const passwordLabel = document.getElementById('mb-f-password-label');
    const roleSelect = document.getElementById('mb-f-role');
    const roleField = memberForm?.querySelector('[data-field="role"]');
    const roleStatusGrid = document.getElementById('mb-role-status-grid');
    const fullNameField = memberForm?.querySelector('[data-field="full_name"]');
    const passwordField = memberForm?.querySelector('[data-field="password"]');
    const coursesField = document.getElementById('mb-courses-field');
    const studentCourseField = document.getElementById('mb-student-course-field');
    const studentCourseWrap = document.getElementById('mb-student-course-wrap');
    const studentCourseSearch = document.getElementById('mb-student-course-search');
    const studentCourseToggle = document.getElementById('mb-student-course-toggle');
    const studentCoursePanel = document.getElementById('mb-student-course-panel');
    const studentCourseChips = document.getElementById('mb-student-course-chips');
    const studentCourseNoMatch = document.getElementById('mb-student-course-no-match');
    const studentCourseHint = document.getElementById('mb-student-course-hint');
    const adminNote = document.getElementById('mb-admin-note');
    const studentCodeField = document.getElementById('mb-student-code-field');
    const teacherCourseWrap = document.getElementById('mb-teacher-course-wrap');
    const teacherCourseSearch = document.getElementById('mb-teacher-course-search');
    const teacherCourseToggle = document.getElementById('mb-teacher-course-toggle');
    const coursePanel = document.getElementById('mb-course-panel');
    const teacherCourseChips = document.getElementById('mb-teacher-course-chips');
    const teacherCourseNoMatch = document.getElementById('mb-teacher-course-no-match');

    function clearFormErrors() {
        if (!memberForm) return;
        memberForm.querySelectorAll('.mb-field.is-invalid').forEach((f) => {
            f.classList.remove('is-invalid');
            f.querySelectorAll('[aria-invalid="true"]').forEach((control) => {
                control.removeAttribute('aria-invalid');
                control.removeAttribute('aria-describedby');
            });
        });
        memberForm.querySelectorAll('[data-error-for]').forEach((p) => {
            p.textContent = '';
            p.hidden = true;
        });
    }

    function applyFormErrors(errors) {
        clearFormErrors();
        if (!memberForm || !errors) return;
        let firstBadInput = null;

        Object.keys(errors).forEach((key) => {
            const fieldKey = key.split('.')[0];
            const msgs = Array.isArray(errors[key]) ? errors[key] : [String(errors[key])];
            const fieldWrap = memberForm.querySelector(`[data-field="${fieldKey}"]`);
            const errEl = memberForm.querySelector(`[data-error-for="${fieldKey}"]`);

            if (fieldWrap) {
                fieldWrap.classList.add('is-invalid');
                const control = fieldWrap.querySelector('input:not([type="checkbox"]), select, textarea, button');
                if (control) {
                    control.setAttribute('aria-invalid', 'true');
                    if (errEl) {
                        if (!errEl.id) errEl.id = `mb-error-${fieldKey.replace(/[^a-z0-9_-]/gi, '-')}`;
                        control.setAttribute('aria-describedby', errEl.id);
                    }
                    if (!firstBadInput && !fieldWrap.hidden) firstBadInput = control;
                }
            }
            if (errEl && msgs[0]) {
                errEl.textContent = msgs[0];
                errEl.hidden = false;
                errEl.setAttribute('role', 'alert');
            }
        });

        if (firstBadInput && typeof firstBadInput.focus === 'function') {
            firstBadInput.focus();
        }
    }

    function setTeacherCoursePanelOpen(open) {
        if (!coursePanel) return;
        coursePanel.hidden = !open;
        if (teacherCourseWrap) teacherCourseWrap.classList.toggle('is-open', open);
        if (teacherCourseSearch) teacherCourseSearch.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (teacherCourseToggle) teacherCourseToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function filterTeacherCourseOptions() {
        if (!coursePanel) return;
        const q = normalizeSearch(teacherCourseSearch?.value || '');
        const options = Array.from(coursePanel.querySelectorAll('[data-teacher-course-option]'));
        let visibleCount = 0;
        options.forEach((opt) => {
            const hay = normalizeSearch(opt.getAttribute('data-search-text') || opt.textContent || '');
            const matched = !q || hay.includes(q);
            opt.hidden = !matched;
            if (matched) visibleCount += 1;
        });
        if (teacherCourseNoMatch) {
            teacherCourseNoMatch.hidden = options.length === 0 || visibleCount > 0;
        }
    }

    function updateCourseTriggerText() {
        if (!teacherCourseChips || !coursePanel) return;
        const checked = Array.from(coursePanel.querySelectorAll('input[type="checkbox"]:checked'));
        if (checked.length === 0) {
            teacherCourseChips.innerHTML = '';
            teacherCourseChips.hidden = true;
            return;
        }
        teacherCourseChips.innerHTML = checked.map((cb) => {
            const title = cb.getAttribute('data-course-title') || '';
            return `<span class="mb-selected-chip">
                <span class="mb-selected-chip-text">${esc(title)}</span>
                <button type="button" class="mb-selected-chip-remove" data-remove-teacher-course="${esc(cb.value)}" aria-label="Bỏ lớp ${esc(title)}">×</button>
            </span>`;
        }).join('');
        teacherCourseChips.hidden = false;
    }

    function normalizeSearch(str) {
        return String(str || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/g, 'd')
            .trim();
    }

    function setStudentCoursePanelOpen(open) {
        if (!studentCoursePanel) return;
        studentCoursePanel.hidden = !open;
        if (studentCourseWrap) studentCourseWrap.classList.toggle('is-open', open);
        if (studentCourseSearch) studentCourseSearch.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (studentCourseToggle) studentCourseToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function filterStudentCourseOptions() {
        if (!studentCoursePanel) return;
        const q = normalizeSearch(studentCourseSearch?.value || '');
        const options = Array.from(studentCoursePanel.querySelectorAll('[data-student-course-option]'));
        let visibleCount = 0;
        options.forEach((opt) => {
            const hay = normalizeSearch(opt.getAttribute('data-search-text') || opt.textContent || '');
            const matched = !q || hay.includes(q);
            opt.hidden = !matched;
            if (matched) visibleCount += 1;
        });
        if (studentCourseNoMatch) {
            studentCourseNoMatch.hidden = options.length === 0 || visibleCount > 0;
        }
    }

    function renderStudentCourseChips() {
        if (!studentCourseChips || !studentCoursePanel) return;
        const checked = Array.from(studentCoursePanel.querySelectorAll('input[type="checkbox"]:checked'));
        if (checked.length === 0) {
            studentCourseChips.innerHTML = '';
            studentCourseChips.hidden = true;
            return;
        }
        studentCourseChips.innerHTML = checked.map((cb) => {
            const title = cb.getAttribute('data-course-title') || '';
            return `<span class="mb-selected-chip">
                <span class="mb-selected-chip-text">${esc(title)}</span>
                <button type="button" class="mb-selected-chip-remove" data-remove-student-course="${esc(cb.value)}" aria-label="Bỏ lớp ${esc(title)}">×</button>
            </span>`;
        }).join('');
        studentCourseChips.hidden = false;
    }

    function syncRoleConditionalFields() {
        if (!roleSelect) return;
        const role = roleSelect.value;
        const isTeacher = TEACHER_ROLES.includes(role);
        const isStudent = STUDENT_ROLES.includes(role);
        const isEdit = Boolean(state.editingUserId);
        const isAdmin = !isTeacher && !isStudent;

        const showRoleField = isEdit || config.activeTab === 'admin';
        if (roleField) roleField.hidden = !showRoleField;
        if (roleStatusGrid) {
            roleStatusGrid.classList.toggle('is-status-only', !showRoleField);
            if (isEdit) {
                passwordField?.after(roleStatusGrid);
            } else if (fullNameField) {
                fullNameField.before(roleStatusGrid);
            }
        }
        if (coursesField) coursesField.hidden = !isTeacher;
        if (coursePanel) {
            coursePanel.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
                cb.disabled = !isTeacher;
            });
        }
        if (studentCourseField) studentCourseField.hidden = !isStudent;
        if (studentCoursePanel) {
            studentCoursePanel.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
                cb.disabled = !isStudent;
            });
        }
        if (studentCourseHint) studentCourseHint.hidden = !isStudent;
        if (studentCodeField) studentCodeField.hidden = !isStudent;
        if (adminNote) {
            adminNote.hidden = !isAdmin;
            if (isAdmin && config.adminRoleDescriptions && config.adminRoleDescriptions[role]) {
                adminNote.textContent = config.adminRoleDescriptions[role];
            }
        }
    }

    const courseChangeModal = document.getElementById('mb-course-change-modal');
    const courseChangeDesc = document.getElementById('mb-course-change-desc');
    const courseChangeConfirm = document.getElementById('mb-course-change-confirm');

    function openCourseChangeModal(message, onConfirm, onCancel) {
        state.pendingCourseChange = { onConfirm, onCancel };
        if (courseChangeDesc) courseChangeDesc.textContent = message;
        openOverlay(courseChangeModal);
    }

    function cancelCourseChangeModal() {
        const pending = state.pendingCourseChange;
        state.pendingCourseChange = null;
        closeOverlay(courseChangeModal);
        if (pending && typeof pending.onCancel === 'function') {
            pending.onCancel();
        }
    }

    if (courseChangeConfirm) {
        courseChangeConfirm.addEventListener('click', () => {
            const pending = state.pendingCourseChange;
            state.pendingCourseChange = null;
            closeOverlay(courseChangeModal);
            if (pending && typeof pending.onConfirm === 'function') {
                pending.onConfirm();
            }
        });
    }

    function openMemberForm(isEdit, data = {}) {
        if (!memberForm) return;
        clearFormErrors();
        state.editingUserId = isEdit ? data.id : null;

        memberForm.action = isEdit
            ? `${config.routes.updateBase}/${encodeURIComponent(data.id)}`
            : config.routes.store;

        if (formTitle) {
            formTitle.textContent = isEdit ? 'Sửa thành viên' : (config.createTitle || 'Thêm thành viên');
        }
        if (formSubmit) {
            formSubmit.textContent = isEdit ? 'Lưu thay đổi' : 'Tạo tài khoản';
            formSubmit.disabled = false;
        }

        memberForm.elements.full_name.value = data.fullName || '';
        memberForm.elements.phone.value = data.phone || '';
        memberForm.elements.username.value = data.username || '';
        memberForm.elements.email.value = data.email || '';
        memberForm.elements.password.value = '';
        memberForm.elements.password.required = !isEdit;
        memberForm.elements.password.placeholder = isEdit ? 'Để trống nếu không đổi' : 'Tối thiểu 6 ký tự';
        if (passwordLabel) {
            passwordLabel.innerHTML = isEdit
                ? 'Mật khẩu (không bắt buộc)'
                : 'Mật khẩu <span class="mb-req">*</span>';
        }

        memberForm.elements.role.value = data.role || config.defaultRole || 'student';
        memberForm.elements.status.value = data.status || 'active';
        memberForm.elements.student_code.value = data.studentCode || '';

        // Reset & pre-check teacher & student courses
        const selectedIds = (Array.isArray(data.courseIds)
            ? data.courseIds
            : String(data.courseIds || '').split(','))
            .map((v) => String(v).trim())
            .filter(Boolean);

        if (teacherCourseSearch) teacherCourseSearch.value = '';
        if (coursePanel) {
            coursePanel.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
                cb.checked = selectedIds.includes(String(cb.value));
            });
            filterTeacherCourseOptions();
        }
        setTeacherCoursePanelOpen(false);
        updateCourseTriggerText();

        if (studentCourseSearch) studentCourseSearch.value = '';
        if (studentCoursePanel) {
            studentCoursePanel.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
                cb.checked = selectedIds.includes(String(cb.value));
            });
            filterStudentCourseOptions();
        }
        setStudentCoursePanelOpen(false);
        renderStudentCourseChips();

        syncRoleConditionalFields();

        openOverlay(memberDrawer);
        setTimeout(() => (isEdit ? roleSelect : memberForm.elements.full_name)?.focus(), 60);
    }

    if (roleSelect) {
        roleSelect.addEventListener('change', syncRoleConditionalFields);
    }

    if (teacherCourseSearch && coursePanel) {
        teacherCourseSearch.addEventListener('focus', () => {
            setTeacherCoursePanelOpen(true);
            filterTeacherCourseOptions();
        });
        teacherCourseSearch.addEventListener('click', (e) => {
            e.stopPropagation();
            setTeacherCoursePanelOpen(true);
            filterTeacherCourseOptions();
        });
        teacherCourseSearch.addEventListener('input', () => {
            setTeacherCoursePanelOpen(true);
            filterTeacherCourseOptions();
        });
    }

    if (teacherCourseToggle && coursePanel) {
        teacherCourseToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const willOpen = coursePanel.hidden;
            setTeacherCoursePanelOpen(willOpen);
            if (willOpen) {
                filterTeacherCourseOptions();
                teacherCourseSearch?.focus();
            }
        });
    }

    if (coursePanel) {
        coursePanel.addEventListener('change', (e) => {
            const cb = e.target.closest('input[type="checkbox"]');
            if (!cb) return;
            if (state.editingUserId) {
                const courseTitle = cb.getAttribute('data-course-title') || 'lớp học này';
                const willCheck = cb.checked;
                const msg = willCheck
                    ? `Bạn có chắc chắn muốn thêm lớp học “${courseTitle}” cho giáo viên này không?`
                    : `Bạn có chắc chắn muốn bỏ lớp học “${courseTitle}” của giáo viên này không?`;
                openCourseChangeModal(
                    msg,
                    () => updateCourseTriggerText(),
                    () => {
                        cb.checked = !willCheck;
                        updateCourseTriggerText();
                    }
                );
                return;
            }
            updateCourseTriggerText();
        });
    }

    if (teacherCourseChips && coursePanel) {
        teacherCourseChips.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-remove-teacher-course]');
            if (!btn) return;
            const val = btn.getAttribute('data-remove-teacher-course') || '';
            const cb = Array.from(coursePanel.querySelectorAll('input[type="checkbox"]'))
                .find((item) => String(item.value) === String(val));
            if (!cb) return;
            if (state.editingUserId) {
                const courseTitle = cb.getAttribute('data-course-title') || 'lớp học này';
                openCourseChangeModal(
                    `Bạn có chắc chắn muốn bỏ lớp học “${courseTitle}” của giáo viên này không?`,
                    () => {
                        cb.checked = false;
                        updateCourseTriggerText();
                    },
                    () => {}
                );
                return;
            }
            cb.checked = false;
            updateCourseTriggerText();
        });
    }

    if (studentCourseSearch && studentCoursePanel) {
        studentCourseSearch.addEventListener('focus', () => {
            setStudentCoursePanelOpen(true);
            filterStudentCourseOptions();
        });
        studentCourseSearch.addEventListener('click', (e) => {
            e.stopPropagation();
            setStudentCoursePanelOpen(true);
            filterStudentCourseOptions();
        });
        studentCourseSearch.addEventListener('input', () => {
            setStudentCoursePanelOpen(true);
            filterStudentCourseOptions();
        });
    }

    if (studentCourseToggle && studentCoursePanel) {
        studentCourseToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const willOpen = studentCoursePanel.hidden;
            setStudentCoursePanelOpen(willOpen);
            if (willOpen) {
                filterStudentCourseOptions();
                studentCourseSearch?.focus();
            }
        });
    }

    if (studentCoursePanel) {
        studentCoursePanel.addEventListener('change', (e) => {
            const cb = e.target.closest('input[type="checkbox"]');
            if (!cb) return;
            if (state.editingUserId) {
                const courseTitle = cb.getAttribute('data-course-title') || 'lớp học này';
                const willCheck = cb.checked;
                const msg = willCheck
                    ? `Bạn có chắc chắn muốn thêm lớp học “${courseTitle}” cho học sinh này không?`
                    : `Bạn có chắc chắn muốn bỏ lớp học “${courseTitle}” của học sinh này không?`;
                openCourseChangeModal(
                    msg,
                    () => renderStudentCourseChips(),
                    () => {
                        cb.checked = !willCheck;
                        renderStudentCourseChips();
                    }
                );
                return;
            }
            renderStudentCourseChips();
        });
    }

    if (studentCourseChips && studentCoursePanel) {
        studentCourseChips.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-remove-student-course]');
            if (!btn) return;
            const val = btn.getAttribute('data-remove-student-course') || '';
            const cb = Array.from(studentCoursePanel.querySelectorAll('input[type="checkbox"]'))
                .find((item) => String(item.value) === String(val));
            if (!cb) return;
            if (state.editingUserId) {
                const courseTitle = cb.getAttribute('data-course-title') || 'lớp học này';
                openCourseChangeModal(
                    `Bạn có chắc chắn muốn bỏ lớp học “${courseTitle}” của học sinh này không?`,
                    () => {
                        cb.checked = false;
                        renderStudentCourseChips();
                    },
                    () => {}
                );
                return;
            }
            cb.checked = false;
            renderStudentCourseChips();
        });
    }

    if (memberForm) {
        memberForm.querySelectorAll('input, select').forEach((inp) => {
            const clearFieldError = () => {
                const wrap = inp.closest('.mb-field');
                if (wrap && wrap.classList.contains('is-invalid')) {
                    wrap.classList.remove('is-invalid');
                    wrap.querySelectorAll('[aria-invalid="true"]').forEach((control) => {
                        control.removeAttribute('aria-invalid');
                        control.removeAttribute('aria-describedby');
                    });
                    const err = wrap.querySelector('[data-error-for]');
                    if (err) {
                        err.textContent = '';
                        err.hidden = true;
                    }
                }
            };
            inp.addEventListener('input', clearFieldError);
            inp.addEventListener('change', clearFieldError);
        });

        memberForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            clearFormErrors();

            if (formSubmit) formSubmit.disabled = true;

            try {
                const formData = new FormData(memberForm);
                const resp = await fetch(memberForm.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': config.csrf || '',
                    },
                });
                const payload = await resp.json().catch(() => ({}));

                if (resp.status === 422 && payload.errors) {
                    applyFormErrors(payload.errors);
                    const invalidFields = new Set(Object.keys(payload.errors).map((key) => key.split('.')[0]));
                    const role = roleSelect?.value || config.defaultRole || '';
                    let summary = 'Chưa tạo được: còn ' + invalidFields.size + ' trường cần sửa.';
                    if (STUDENT_ROLES.includes(role) && invalidFields.has('phone') && invalidFields.has('course_id')) {
                        summary = 'Chưa tạo được: kiểm tra SĐT và chọn khóa học.';
                    } else if (TEACHER_ROLES.includes(role) && invalidFields.has('email') && invalidFields.has('course_ids')) {
                        summary = 'Chưa tạo được: thiếu email và khóa phụ trách.';
                    }
                    showToast('error', summary);
                    if (formSubmit) formSubmit.disabled = false;
                    return;
                }

                if (!resp.ok || !payload.ok) {
                    showToast('error', payload.message || 'Không thể lưu tài khoản. Vui lòng thử lại.');
                    if (formSubmit) formSubmit.disabled = false;
                    return;
                }

                closeOverlay(memberDrawer);
                window.location.href = payload.redirect_url || window.location.href;
            } catch (err) {
                showToast('error', 'Mất kết nối máy chủ. Vui lòng thử lại.');
                if (formSubmit) formSubmit.disabled = false;
            }
        });
    }

    document.querySelectorAll('[data-mb-open-create]').forEach((btn) => {
        btn.addEventListener('click', () => openMemberForm(false));
    });

    document.querySelectorAll('[data-mb-open-edit]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            openMemberForm(true, {
                id: btn.dataset.id,
                fullName: btn.dataset.fullName,
                username: btn.dataset.username,
                phone: btn.dataset.phone,
                email: btn.dataset.email,
                role: btn.dataset.role,
                status: btn.dataset.status,
                studentCode: btn.dataset.studentCode,
                courseId: btn.dataset.courseId || '',
                courseIds: btn.dataset.courseIds || '',
            });
        });
    });

    /* ----------------------------------------------------------------------
     * Toggle Status (Lock / Unlock) & Delete Modal
     * -------------------------------------------------------------------- */
    async function handleToggleStatus(userId) {
        try {
            const resp = await fetch(`${config.routes.toggleBase}/${encodeURIComponent(userId)}/trang-thai`, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': config.csrf || '',
                },
            });
            const payload = await resp.json().catch(() => ({}));
            if (!resp.ok || !payload.ok) {
                showToast('error', payload.message || 'Không thể đổi trạng thái tài khoản.');
                return;
            }
            window.location.reload();
        } catch (err) {
            showToast('error', 'Không thể kết nối máy chủ.');
        }
    }

    document.querySelectorAll('[data-mb-toggle-status]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const uid = btn.getAttribute('data-mb-toggle-status');
            if (uid) handleToggleStatus(uid);
        });
    });

    const deleteModal = document.getElementById('mb-delete-modal');
    const deleteDesc = document.getElementById('mb-delete-desc');
    const deleteConfirm = document.getElementById('mb-delete-confirm');

    function openDeleteModal(userId, userName) {
        state.deletingUserId = userId;
        if (deleteDesc) {
            deleteDesc.textContent = `Bạn có chắc muốn xóa tài khoản “${userName || ''}”? Thao tác này không thể hoàn tác.`;
        }
        if (deleteConfirm) deleteConfirm.disabled = false;
        openOverlay(deleteModal);
    }

    document.querySelectorAll('[data-mb-open-delete]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            openDeleteModal(
                btn.getAttribute('data-mb-open-delete'),
                btn.getAttribute('data-user-name') || ''
            );
        });
    });

    if (deleteConfirm) {
        deleteConfirm.addEventListener('click', async () => {
            if (!state.deletingUserId) return;
            deleteConfirm.disabled = true;
            try {
                const resp = await fetch(`${config.routes.deleteBase}/${encodeURIComponent(state.deletingUserId)}`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': config.csrf || '',
                    },
                });
                const payload = await resp.json().catch(() => ({}));
                if (!resp.ok || !payload.ok) {
                    closeOverlay(deleteModal);
                    showToast('error', payload.message || 'Không thể xóa tài khoản.');
                    return;
                }
                closeOverlay(deleteModal);
                window.location.reload();
            } catch (err) {
                deleteConfirm.disabled = false;
                showToast('error', 'Không thể kết nối máy chủ.');
            }
        });
    }

    /* ----------------------------------------------------------------------
     * Close Handlers & Initial Toast
     * -------------------------------------------------------------------- */
    document.querySelectorAll('[data-mb-close]').forEach((el) => {
        el.addEventListener('click', () => {
            const target = el.getAttribute('data-mb-close');
            if (target === 'teacher') closeOverlay(teacherDrawer);
            if (target === 'member') closeOverlay(memberDrawer);
            if (target === 'delete') closeOverlay(deleteModal);
            if (target === 'course-change') cancelCourseChangeModal();
        });
    });

    document.addEventListener('keydown', (e) => {
        const activeOverlay = document.querySelector('.mb-overlay:not([hidden])');

        if (e.key === 'Tab' && activeOverlay) {
            const dialog = activeOverlay.querySelector('[role="dialog"]');
            const focusable = getFocusableElements(dialog);
            if (focusable.length === 0) {
                e.preventDefault();
                dialog?.focus();
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (e.shiftKey && (document.activeElement === first || !dialog?.contains(document.activeElement))) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && (document.activeElement === last || !dialog?.contains(document.activeElement))) {
                e.preventDefault();
                first.focus();
            }
            return;
        }

        if (e.key !== 'Escape') return;
        closeAllDropdowns(null);
        if (courseChangeModal && !courseChangeModal.hidden) cancelCourseChangeModal();
        else if (deleteModal && !deleteModal.hidden) closeOverlay(deleteModal);
        else if (memberDrawer && !memberDrawer.hidden) closeOverlay(memberDrawer);
        else if (teacherDrawer && !teacherDrawer.hidden) closeOverlay(teacherDrawer);
    });

    if (config.initialToast) {
        showToast('success', config.initialToast);
    }
    if (config.initialError) {
        showToast('error', config.initialError);
    }
})();
