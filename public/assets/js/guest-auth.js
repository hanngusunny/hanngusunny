(() => {
    // 1. Toggle ẩn/hiện mật khẩu (hỗ trợ cả SVG Figma lẫn FontAwesome legacy)
    document.querySelectorAll('[data-toggle-password]').forEach((button) => {
        button.addEventListener('click', (e) => {
            e.preventDefault();
            const input = document.getElementById(button.getAttribute('data-toggle-password'));
            if (!input || input.disabled) {
                return;
            }

            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.classList.toggle('is-revealed', show);
            button.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
            button.setAttribute('aria-pressed', show ? 'true' : 'false');

            const hiddenSvg = button.querySelector('.sn-eye-icon--hidden');
            const visibleSvg = button.querySelector('.sn-eye-icon--visible');
            if (hiddenSvg) {
                if (show) {
                    hiddenSvg.setAttribute('hidden', '');
                } else {
                    hiddenSvg.removeAttribute('hidden');
                }
            }
            if (visibleSvg) {
                if (show) {
                    visibleSvg.removeAttribute('hidden');
                } else {
                    visibleSvg.setAttribute('hidden', '');
                }
            }

            const icon = button.querySelector('[data-eye]');
            if (icon) {
                icon.classList.toggle('fa-eye', !show);
                icon.classList.toggle('fa-eye-slash', show);
            }
        });
    });

    // 2. Inline red validation chuẩn Figma cho form đăng nhập
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        const loginInput = document.getElementById('login');
        const passwordInput = document.getElementById('password');
        const loginWrap = document.getElementById('loginInputWrap');
        const passwordWrap = document.getElementById('passwordInputWrap');
        const loginError = document.getElementById('loginFieldError');
        const passwordError = document.getElementById('passwordFieldError');

        const setFieldState = (wrap, errorEl, msg) => {
            if (msg) {
                wrap?.classList.add('is-invalid');
                if (errorEl) {
                    errorEl.textContent = msg;
                    errorEl.hidden = false;
                }
            } else {
                wrap?.classList.remove('is-invalid');
                if (errorEl) {
                    errorEl.hidden = true;
                }
            }
        };

        const submitBtn = loginForm.querySelector('.sn-login-submit-btn');
        const syncSubmitState = () => {
            if (!submitBtn) return;
            const hasLogin = (loginInput?.value || '').trim() !== '';
            const hasPw = (passwordInput?.value || '') !== '';
            submitBtn.classList.toggle('is-empty-form', !(hasLogin && hasPw));
        };

        loginInput?.addEventListener('input', () => {
            setFieldState(loginWrap, loginError, '');
            syncSubmitState();
        });
        passwordInput?.addEventListener('input', () => {
            setFieldState(passwordWrap, passwordError, '');
            syncSubmitState();
        });
        syncSubmitState();

        loginForm.addEventListener('submit', (e) => {
            const loginVal = (loginInput?.value || '').trim();
            const pwVal = passwordInput?.value || '';
            let firstInvalid = null;

            if (loginVal === '') {
                setFieldState(loginWrap, loginError, 'Vui lòng nhập số điện thoại hoặc tên đăng nhập.');
                firstInvalid = firstInvalid || loginInput;
            } else if (loginVal.length < 3) {
                setFieldState(loginWrap, loginError, 'Thông tin đăng nhập phải có ít nhất 3 ký tự.');
                firstInvalid = firstInvalid || loginInput;
            } else {
                setFieldState(loginWrap, loginError, '');
            }

            if (pwVal === '') {
                setFieldState(passwordWrap, passwordError, 'Vui lòng nhập mật khẩu.');
                firstInvalid = firstInvalid || passwordInput;
            } else if (pwVal.length < 6) {
                setFieldState(passwordWrap, passwordError, 'Mật khẩu phải có ít nhất 6 ký tự.');
                firstInvalid = firstInvalid || passwordInput;
            } else {
                setFieldState(passwordWrap, passwordError, '');
            }

            if (firstInvalid) {
                e.preventDefault();
                firstInvalid.focus();
            }
        });
    }
})();
