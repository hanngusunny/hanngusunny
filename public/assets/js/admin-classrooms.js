(() => {
    const normalizeRoomSearch = (value) => (value || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/đ/g, 'd')
        .replace(/Đ/g, 'D')
        .toLocaleLowerCase('vi')
        .trim();

    const hub = document.querySelector('[data-classroom-hub]');
    if (hub) {
        const search = hub.querySelector('[data-room-search]');
        const clearSearch = hub.querySelector('[data-room-clear]');
        const cards = [...hub.querySelectorAll('[data-room-card]')];
        const empty = hub.querySelector('[data-room-empty]');
        const emptyTitle = hub.querySelector('[data-room-empty-title]');
        const emptyMessage = hub.querySelector('[data-room-empty-message]');
        const resultStatus = hub.querySelector('[data-room-results]');
        let status = 'all';

        const updateCards = () => {
            const rawTerm = (search?.value || '').trim();
            const term = normalizeRoomSearch(rawTerm);
            let visible = 0;
            cards.forEach((card) => {
                const matchesStatus = status === 'all' || card.dataset.status === status;
                const matchesSearch = !term || normalizeRoomSearch(card.dataset.search).includes(term);
                const show = matchesStatus && matchesSearch;
                card.hidden = !show;
                if (show) visible += 1;
            });
            if (empty) empty.hidden = visible > 0;
            if (clearSearch) clearSearch.hidden = rawTerm.length === 0;
            if (emptyTitle && emptyMessage && visible === 0) {
                if (rawTerm) {
                    emptyTitle.textContent = 'Không tìm thấy phòng học';
                    emptyMessage.textContent = `Không có phòng nào khớp "${rawTerm}". Thử tìm theo tên phòng hoặc tên giáo viên khác.`;
                } else if (status !== 'all') {
                    emptyTitle.textContent = 'Không tìm thấy phòng học';
                    emptyMessage.textContent = 'Không có phòng nào ở trạng thái này. Chọn bộ lọc khác để xem thêm phòng.';
                } else {
                    emptyTitle.textContent = 'Chưa có phòng học đang mở';
                    emptyMessage.textContent = 'Các phòng đã lên lịch hoặc đang diễn ra sẽ hiển thị tại đây.';
                }
            }
            if (resultStatus) resultStatus.textContent = `${visible} phòng học phù hợp`;
        };

        search?.addEventListener('input', updateCards);
        clearSearch?.addEventListener('click', () => {
            if (!search) return;
            search.value = '';
            search.focus();
            updateCards();
        });
        hub.querySelectorAll('[data-room-filter]').forEach((button) => {
            button.addEventListener('click', () => {
                status = button.dataset.roomFilter || 'all';
                hub.querySelectorAll('[data-room-filter]').forEach((other) => {
                    const active = other === button;
                    other.classList.toggle('is-active', active);
                    other.setAttribute('aria-pressed', String(active));
                });
                updateCards();
            });
        });
        updateCards();
    }

    document.querySelectorAll('[data-copy-room]').forEach((button) => {
        button.addEventListener('click', async () => {
            const value = button.dataset.copyRoom;
            if (!value) return;
            try {
                await navigator.clipboard.writeText(value);
            } catch (_) {
                const input = document.createElement('textarea');
                input.value = value;
                input.style.position = 'fixed';
                input.style.opacity = '0';
                document.body.append(input);
                input.select();
                const copied = document.execCommand('copy');
                input.remove();
                if (!copied) return;
            }

            const originalIcon = button.innerHTML;
            button.setAttribute('aria-label', 'Đã sao chép liên kết phòng');
            button.innerHTML = '<i class="fa-solid fa-check" aria-hidden="true"></i>';
            window.setTimeout(() => {
                button.setAttribute('aria-label', 'Sao chép liên kết phòng');
                button.innerHTML = originalIcon;
            }, 1600);
        });
    });

    const dialog = document.querySelector('[data-delete-dialog]');
    if (dialog) {
        let activeForm = null;
        let previousFocus = null;
        let previousOverflow = '';
        const name = dialog.querySelector('[data-delete-room-name]');
        const code = dialog.querySelector('[data-delete-room-code]');
        const cancel = dialog.querySelector('[data-delete-cancel]');
        const confirm = dialog.querySelector('[data-delete-confirm]');
        const close = () => {
            dialog.hidden = true;
            dialog.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = previousOverflow;
            if (confirm) {
                confirm.disabled = false;
                confirm.textContent = 'Xóa phòng';
            }
            activeForm = null;
            if (previousFocus?.isConnected) previousFocus.focus();
        };

        document.querySelectorAll('[data-delete-room]').forEach((button) => {
            button.addEventListener('click', () => {
                activeForm = document.getElementById(`delete-room-${button.dataset.deleteRoom}`);
                previousFocus = button;
                if (name) name.textContent = `“${button.dataset.deleteTitle || ''}”`;
                if (code) code.textContent = `ID ${button.dataset.deleteRoom} · ${button.dataset.deleteCode || ''}`;
                previousOverflow = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
                dialog.hidden = false;
                dialog.setAttribute('aria-hidden', 'false');
                cancel?.focus();
            });
        });

        cancel?.addEventListener('click', close);
        confirm?.addEventListener('click', () => {
            if (!activeForm || confirm.disabled) return;
            confirm.disabled = true;
            confirm.textContent = 'Đang xóa…';
            activeForm.requestSubmit();
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) close();
        });
        document.addEventListener('keydown', (event) => {
            if (dialog.hidden) return;
            if (event.key === 'Escape') {
                close();
                return;
            }
            if (event.key !== 'Tab') return;
            const focusable = Array.from(dialog.querySelectorAll('button:not([disabled]), a[href], input:not([disabled])'))
                .filter((element) => element.getClientRects().length > 0);
            if (!focusable.length) {
                event.preventDefault();
                dialog.querySelector('[role="dialog"]')?.focus();
                return;
            }
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
                event.preventDefault();
                first.focus();
            }
        });
    }

    const courseSelect = document.querySelector('[data-course-select]');
    const courseSummary = document.querySelector('[data-course-summary]');
    const updateCourseSummary = () => {
        const option = courseSelect?.selectedOptions[0];
        if (!courseSummary || !option || !option.value) {
            if (courseSummary) courseSummary.hidden = true;
            return;
        }
        const teacher = option.dataset.teacher || '—';
        const members = Number(option.dataset.members || 0);
        courseSummary.textContent = `Giáo viên ${teacher} và ${members} học viên của lớp sẽ được mời tự động.`;
        courseSummary.hidden = false;
    };
    courseSelect?.addEventListener('change', updateCourseSummary);
    updateCourseSummary();

    /* ----------------------------------------------------------------------
       24-hour Date + Time inputs ([data-cr-datetime]) — tránh hiển thị SA/CH
       ---------------------------------------------------------------------- */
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
        if (Number.isNaN(h) || Number.isNaN(m) || h < 0 || h > 23 || m < 0 || m > 59) {
            return null;
        }
        return `${pad2(h)}:${pad2(m)}`;
    };

    const syncDateTimeGroup = (group, normalizeDisplay = false) => {
        if (!group) return { state: 'empty', value: '' };
        const hidden = group.querySelector('[data-cr-dt-value]');
        const dateEl = group.querySelector('[data-cr-dt-date]');
        const timeEl = group.querySelector('[data-cr-dt-time]');
        const dateVal = (dateEl?.value || '').trim();
        const timeRaw = (timeEl?.value || '').trim();

        if (!dateVal && !timeRaw) {
            if (hidden) hidden.value = '';
            return { state: 'empty', value: '' };
        }
        if (!dateVal || !timeRaw) {
            if (hidden) hidden.value = '';
            return { state: 'incomplete', value: '' };
        }

        const timeNorm = normTime24(timeRaw);
        if (!timeNorm) {
            if (hidden) hidden.value = '';
            return { state: 'invalid', value: '' };
        }

        if (normalizeDisplay && timeEl) {
            timeEl.value = timeNorm;
        }
        const combined = `${dateVal}T${timeNorm}`;
        if (hidden) hidden.value = combined;
        return { state: 'valid', value: combined };
    };

    const dtGroups = [...document.querySelectorAll('[data-cr-datetime]')];
    dtGroups.forEach((group) => {
        const dateEl = group.querySelector('[data-cr-dt-date]');
        const timeEl = group.querySelector('[data-cr-dt-time]');
        const form = group.closest('form');

        const clearGroupErr = () => {
            group.classList.remove('is-invalid');
            [dateEl, timeEl].forEach((el) => {
                el?.classList.remove('is-invalid');
                el?.removeAttribute('aria-invalid');
            });
            group.parentElement?.querySelectorAll('.is-error').forEach((err) => err.remove());
        };

        timeEl?.addEventListener('input', () => {
            timeEl.value = timeEl.value.replace(/[^\d:]/g, '').slice(0, 5);
            syncDateTimeGroup(group, false);
            clearGroupErr();
        });

        timeEl?.addEventListener('blur', () => {
            syncDateTimeGroup(group, true);
        });

        dateEl?.addEventListener('change', () => {
            syncDateTimeGroup(group, false);
            clearGroupErr();
            if (group.dataset.crDatetime === 'scheduled_start' && dateEl.value && form) {
                const endGroup = form.querySelector('[data-cr-datetime="scheduled_end"]');
                const endDate = endGroup?.querySelector('[data-cr-dt-date]');
                if (endDate && !endDate.value) {
                    endDate.value = dateEl.value;
                    syncDateTimeGroup(endGroup, false);
                }
            }
        });

        syncDateTimeGroup(group, false);
    });

    const quickForm = document.querySelector('[data-quick-room-form]');
    if (quickForm) {
        const courseInput = quickForm.querySelector('[name="course_id"]');
        const startGroup = quickForm.querySelector('[data-cr-datetime="scheduled_start"]');
        const endGroup = quickForm.querySelector('[data-cr-datetime="scheduled_end"]');

        const setFieldError = (anchor, message) => {
            if (!anchor) return;
            anchor.classList.add('is-invalid');
            anchor.querySelectorAll('input').forEach((el) => {
                if (el.type !== 'hidden') {
                    el.classList.add('is-invalid');
                    el.setAttribute('aria-invalid', 'true');
                }
            });
            if (anchor.tagName === 'SELECT' || anchor.tagName === 'INPUT') {
                anchor.setAttribute('aria-invalid', 'true');
            }
            const fieldWrap = anchor.parentElement;
            if (!fieldWrap) return;
            let error = fieldWrap.querySelector('[data-quick-client-error]') || fieldWrap.querySelector('small.is-error');
            if (!error) {
                error = document.createElement('small');
                error.className = 'is-error';
                error.dataset.quickClientError = 'true';
                anchor.insertAdjacentElement('afterend', error);
            }
            error.textContent = message;
        };

        const clearFieldError = (anchor) => {
            if (!anchor) return;
            anchor.classList.remove('is-invalid');
            anchor.removeAttribute('aria-invalid');
            anchor.querySelectorAll?.('input').forEach((el) => {
                el.classList.remove('is-invalid');
                el.removeAttribute('aria-invalid');
            });
            anchor.parentElement?.querySelectorAll('.is-error').forEach((error) => error.remove());
        };

        courseInput?.addEventListener('change', () => clearFieldError(courseInput));

        quickForm.addEventListener('submit', (event) => {
            let missingCount = 0;
            let hasInvalid = false;

            clearFieldError(courseInput);
            clearFieldError(startGroup);
            clearFieldError(endGroup);

            if (courseInput && !courseInput.value.trim()) {
                missingCount += 1;
                hasInvalid = true;
                setFieldError(courseInput, 'Vui lòng chọn lớp học.');
            }

            const startRes = syncDateTimeGroup(startGroup, true);
            const endRes = syncDateTimeGroup(endGroup, true);

            if (startRes.state === 'empty') {
                missingCount += 1;
                hasInvalid = true;
                setFieldError(startGroup, 'Vui lòng chọn thời gian bắt đầu.');
            } else if (startRes.state !== 'valid') {
                hasInvalid = true;
                setFieldError(startGroup, 'Thời gian bắt đầu không hợp lệ. Nhập đủ ngày và giờ 24h (HH:mm).');
            } else if (new Date(startRes.value) <= new Date()) {
                hasInvalid = true;
                setFieldError(startGroup, 'Thời gian bắt đầu phải sau hiện tại.');
            }

            if (endRes.state === 'empty') {
                missingCount += 1;
                hasInvalid = true;
                setFieldError(endGroup, 'Vui lòng chọn thời gian kết thúc.');
            } else if (endRes.state !== 'valid') {
                hasInvalid = true;
                setFieldError(endGroup, 'Thời gian kết thúc không hợp lệ. Nhập đủ ngày và giờ 24h (HH:mm).');
            } else if (startRes.state === 'valid' && new Date(endRes.value) <= new Date(startRes.value)) {
                hasInvalid = true;
                setFieldError(endGroup, 'Thời gian kết thúc phải sau thời gian bắt đầu.');
            }

            let banner = quickForm.querySelector('.cr-errors');
            if (hasInvalid) {
                event.preventDefault();
                if (!banner) {
                    banner = document.createElement('div');
                    banner.className = 'cr-errors';
                    banner.setAttribute('role', 'alert');
                    banner.tabIndex = -1;
                    quickForm.querySelector('.cr-quick-layout')?.before(banner);
                }
                banner.textContent = missingCount > 0
                    ? `Còn ${missingCount} trường bắt buộc chưa điền. Kiểm tra các ô được đánh dấu đỏ.`
                    : 'Thông tin thời gian chưa hợp lệ. Kiểm tra các ô được đánh dấu đỏ.';
                banner.focus();
                return;
            }

            if (banner) banner.remove();
            const submit = quickForm.querySelector('[type="submit"]');
            if (submit) {
                submit.disabled = true;
                submit.textContent = 'Đang mở phòng…';
            }
        });
    }

    // Validate & normalize 24h datetime inputs on Edit / Create room forms
    document.querySelectorAll('.cr-edit-form, .cr-form').forEach((roomForm) => {
        const startGroup = roomForm.querySelector('[data-cr-datetime="scheduled_start"]');
        const endGroup = roomForm.querySelector('[data-cr-datetime="scheduled_end"]');
        if (!startGroup && !endGroup) return;

        const setGroupErr = (group, msg) => {
            if (!group) return;
            group.classList.add('is-invalid');
            group.querySelectorAll('input').forEach((el) => {
                if (el.type !== 'hidden') {
                    el.classList.add('is-invalid');
                    el.setAttribute('aria-invalid', 'true');
                }
            });
            const wrap = group.parentElement;
            if (!wrap) return;
            let err = wrap.querySelector('small.is-error');
            if (!err) {
                err = document.createElement('small');
                err.className = 'is-error';
                group.insertAdjacentElement('afterend', err);
            }
            err.textContent = msg;
        };

        roomForm.addEventListener('submit', (event) => {
            const startRes = syncDateTimeGroup(startGroup, true);
            const endRes = syncDateTimeGroup(endGroup, true);
            let bad = false;

            if (startRes.state === 'incomplete' || startRes.state === 'invalid') {
                bad = true;
                setGroupErr(startGroup, 'Thời gian bắt đầu không hợp lệ. Nhập đủ ngày và giờ 24h (HH:mm).');
            }
            if (endRes.state === 'incomplete' || endRes.state === 'invalid') {
                bad = true;
                setGroupErr(endGroup, 'Thời gian kết thúc không hợp lệ. Nhập đủ ngày và giờ 24h (HH:mm).');
            }
            if (!bad && startRes.state === 'valid' && endRes.state === 'valid' && new Date(endRes.value) <= new Date(startRes.value)) {
                bad = true;
                setGroupErr(endGroup, 'Thời gian kết thúc phải sau thời gian bắt đầu.');
            }

            if (bad) {
                event.preventDefault();
            }
        });
    });

    window.addEventListener('pageshow', (event) => {
        if (!event.persisted || !quickForm) return;
        const submit = quickForm.querySelector('[type="submit"]');
        if (submit) {
            submit.disabled = false;
            submit.textContent = 'Mở phòng';
        }
    });

    quickForm?.querySelector('.cr-errors')?.focus();
})();
