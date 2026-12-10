(() => {
    const hub = document.querySelector('[data-classroom-hub]');
    if (hub) {
        const search = hub.querySelector('[data-room-search]');
        const cards = [...hub.querySelectorAll('[data-room-card]')];
        const empty = hub.querySelector('[data-room-empty]');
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
    }

    document.querySelectorAll('[data-copy-room]').forEach((button) => {
        button.addEventListener('click', async () => {
            const value = button.dataset.copyRoom;
            if (!value) return;
            try {
                await navigator.clipboard.writeText(value);
                button.setAttribute('aria-label', 'Đã sao chép liên kết phòng');
                button.innerHTML = '<i class="fa-solid fa-check" aria-hidden="true"></i>';
                window.setTimeout(() => {
                    button.setAttribute('aria-label', 'Sao chép liên kết phòng');
                    button.innerHTML = '<i class="fa-regular fa-copy" aria-hidden="true"></i>';
                }, 1600);
            } catch (_) {
                const input = document.createElement('textarea');
                input.value = value;
                input.style.position = 'fixed';
                input.style.opacity = '0';
                document.body.append(input);
                input.select();
                document.execCommand('copy');
                input.remove();
            }
        });
    });

    const dialog = document.querySelector('[data-delete-dialog]');
    if (dialog) {
        let activeForm = null;
        let previousFocus = null;
        const name = dialog.querySelector('[data-delete-room-name]');
        const code = dialog.querySelector('[data-delete-room-code]');
        const cancel = dialog.querySelector('[data-delete-cancel]');
        const confirm = dialog.querySelector('[data-delete-confirm]');
        const close = () => {
            dialog.hidden = true;
            activeForm = null;
            previousFocus?.focus();
        };

        document.querySelectorAll('[data-delete-room]').forEach((button) => {
            button.addEventListener('click', () => {
                activeForm = document.getElementById(`delete-room-${button.dataset.deleteRoom}`);
                previousFocus = button;
                if (name) name.textContent = `“${button.dataset.deleteTitle || ''}”`;
                if (code) code.textContent = `ID ${button.dataset.deleteRoom} · ${button.dataset.deleteCode || ''}`;
                dialog.hidden = false;
                cancel?.focus();
            });
        });

        cancel?.addEventListener('click', close);
        confirm?.addEventListener('click', () => activeForm?.requestSubmit());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) close();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !dialog.hidden) close();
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
})();
