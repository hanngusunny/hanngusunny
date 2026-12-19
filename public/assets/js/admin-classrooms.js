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

    const quickForm = document.querySelector('[data-quick-room-form]');
    if (quickForm) {
        const requiredFields = [
            { input: quickForm.querySelector('[name="course_id"]'), message: 'Vui lòng chọn lớp học.' },
            { input: quickForm.querySelector('[name="scheduled_start"]'), message: 'Vui lòng chọn thời gian bắt đầu.' },
            { input: quickForm.querySelector('[name="scheduled_end"]'), message: 'Vui lòng chọn thời gian kết thúc.' },
        ].filter((field) => field.input);

        const showFieldError = (field, message) => {
            field.input.classList.add('is-invalid');
            field.input.setAttribute('aria-invalid', 'true');
            let error = field.input.parentElement.querySelector('[data-quick-client-error]');
            if (!error) {
                error = document.createElement('small');
                error.className = 'is-error';
                error.dataset.quickClientError = 'true';
                field.input.insertAdjacentElement('afterend', error);
            }
            error.textContent = message;
        };

        const clearFieldError = (input) => {
            input.classList.remove('is-invalid');
            input.removeAttribute('aria-invalid');
            input.parentElement.querySelectorAll('.is-error').forEach((error) => error.remove());
        };

        requiredFields.forEach(({ input }) => {
            input.addEventListener(input.tagName === 'SELECT' ? 'change' : 'input', () => clearFieldError(input));
            input.addEventListener('change', () => clearFieldError(input));
        });

        quickForm.addEventListener('submit', (event) => {
            const missing = requiredFields.filter(({ input }) => !input.value.trim());
            const start = quickForm.querySelector('[name="scheduled_start"]');
            const end = quickForm.querySelector('[name="scheduled_end"]');
            const invalid = [...missing];

            missing.forEach((field) => showFieldError(field, field.message));
            if (start?.value && new Date(start.value) <= new Date()) {
                const field = requiredFields.find((item) => item.input === start);
                if (field) {
                    if (!invalid.includes(field)) invalid.push(field);
                    showFieldError(field, 'Thời gian bắt đầu phải sau hiện tại.');
                }
            }
            if (start?.value && end?.value && new Date(end.value) <= new Date(start.value)) {
                const field = requiredFields.find((item) => item.input === end);
                if (field) {
                    if (!invalid.includes(field)) invalid.push(field);
                    showFieldError(field, 'Thời gian kết thúc phải sau thời gian bắt đầu.');
                }
            }

            let banner = quickForm.querySelector('.cr-errors');
            if (invalid.length) {
                event.preventDefault();
                if (!banner) {
                    banner = document.createElement('div');
                    banner.className = 'cr-errors';
                    banner.setAttribute('role', 'alert');
                    banner.tabIndex = -1;
                    quickForm.querySelector('.cr-quick-layout')?.before(banner);
                }
                banner.textContent = missing.length
                    ? `Còn ${missing.length} trường bắt buộc chưa điền. Kiểm tra các ô được đánh dấu đỏ.`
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
