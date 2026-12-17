(() => {
    const hub = document.querySelector('[data-classroom-hub]');
    if (hub) {
        const search = hub.querySelector('[data-room-search]');
        const cards = [...hub.querySelectorAll('[data-room-card]')];
        const empty = hub.querySelector('[data-room-empty]');
        const resultStatus = hub.querySelector('[data-room-results]');
        let status = 'all';

        const updateCards = () => {
            const term = (search?.value || '').trim().toLocaleLowerCase('vi');
            let visible = 0;
            cards.forEach((card) => {
                const matchesStatus = status === 'all' || card.dataset.status === status;
                const matchesSearch = !term || (card.dataset.search || '').toLocaleLowerCase('vi').includes(term);
                const show = matchesStatus && matchesSearch;
                card.hidden = !show;
                if (show) visible += 1;
            });
            if (empty) empty.hidden = visible > 0;
            if (resultStatus) resultStatus.textContent = `${visible} phòng học phù hợp`;
        };

        search?.addEventListener('input', updateCards);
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

            button.setAttribute('aria-label', 'Đã sao chép liên kết phòng');
            button.innerHTML = '<i class="fa-solid fa-check" aria-hidden="true"></i>';
            window.setTimeout(() => {
                button.setAttribute('aria-label', 'Sao chép liên kết phòng');
                button.innerHTML = '<i class="fa-regular fa-copy" aria-hidden="true"></i>';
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
    quickForm?.querySelector('.cr-errors')?.focus();
})();
