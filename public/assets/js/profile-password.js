(function () {
  const form = document.getElementById("passwordForm");
  const editBtn = document.getElementById("btnEditPassword");
  const cancelBtn = document.getElementById("btnCancelPassword");
  const submitBtn = document.getElementById("btnSubmitPassword");
  const rulesBox = document.getElementById("passwordRules");
  const actionsBox = document.getElementById("passwordActions");
  const submittingHint = document.getElementById("passwordSubmittingHint");

  const currentInput = document.getElementById("current_password");
  const passwordInput = document.getElementById("password");
  const confirmInput = document.getElementById("password_confirmation");

  const currentWrap = document.getElementById("currentPasswordWrap");
  const newWrap = document.getElementById("newPasswordWrap");
  const confirmWrap = document.getElementById("confirmInputWrap");

  const currentErrorEl = document.getElementById("currentPasswordError");
  const newErrorEl = document.getElementById("newPasswordError");
  const mismatchEl = document.getElementById("confirmMismatchError");
  const matchEl = document.getElementById("confirmMatchSuccess");

  const allInputs = [currentInput, passwordInput, confirmInput].filter(Boolean);
  const toggleButtons = Array.from(document.querySelectorAll("#passwordForm [data-toggle-password]"));

  const rules = {
    length: document.querySelector('[data-rule="length"]'),
    uppercase: document.querySelector('[data-rule="uppercase"]'),
    lowercase: document.querySelector('[data-rule="lowercase"]'),
    number: document.querySelector('[data-rule="number"]'),
  };

  function syncToggleVisual(btn, revealed) {
    const hiddenIcon = btn.querySelector(".sn-eye-icon--hidden");
    const visibleIcon = btn.querySelector(".sn-eye-icon--visible");

    btn.classList.toggle("is-revealed", revealed);
    btn.setAttribute("aria-label", revealed ? "Ẩn mật khẩu" : "Hiện mật khẩu");
    btn.setAttribute("aria-pressed", revealed ? "true" : "false");

    if (hiddenIcon) {
      if (revealed) {
        hiddenIcon.setAttribute("hidden", "");
      } else {
        hiddenIcon.removeAttribute("hidden");
      }
    }

    if (visibleIcon) {
      if (revealed) {
        visibleIcon.removeAttribute("hidden");
      } else {
        visibleIcon.setAttribute("hidden", "");
      }
    }
  }

  function setFieldError(wrap, errorEl, message) {
    if (message) {
      if (wrap) wrap.classList.add("is-invalid");
      if (errorEl) {
        errorEl.textContent = message;
        errorEl.hidden = false;
      }
    } else {
      if (wrap) wrap.classList.remove("is-invalid");
      if (errorEl) {
        errorEl.hidden = true;
      }
    }
  }

  function resetAllErrors() {
    setFieldError(currentWrap, currentErrorEl, "");
    setFieldError(newWrap, newErrorEl, "");
    setFieldError(confirmWrap, mismatchEl, "");
    if (confirmInput) confirmInput.classList.remove("is-invalid");
    if (matchEl) matchEl.hidden = true;
  }

  function resetEyeStates() {
    allInputs.forEach(function (input) {
      input.type = "password";
    });
    toggleButtons.forEach(function (btn) {
      syncToggleVisual(btn, false);
    });
  }

  function validateRules() {
    if (!passwordInput) return false;
    const val = passwordInput.value || "";

    const checks = {
      length: val.length >= 8,
      uppercase: /[A-Z]/.test(val),
      lowercase: /[a-z]/.test(val),
      number: /\d/.test(val),
    };

    for (const key in checks) {
      if (rules[key]) {
        rules[key].classList.toggle("is-valid", checks[key]);
      }
    }

    return checks.length;
  }

  function validateMatch() {
    if (!passwordInput || !confirmInput) return true;
    const pw = passwordInput.value || "";
    const cpw = confirmInput.value || "";

    if (cpw === "") {
      if (mismatchEl) mismatchEl.hidden = true;
      if (matchEl) matchEl.hidden = true;
      confirmInput.classList.remove("is-invalid");
      confirmWrap?.classList.remove("is-invalid");
      return false;
    }

    if (pw === cpw) {
      if (mismatchEl) mismatchEl.hidden = true;
      if (matchEl) matchEl.hidden = false;
      confirmInput.classList.remove("is-invalid");
      confirmWrap?.classList.remove("is-invalid");
      return true;
    }

    if (mismatchEl) {
      mismatchEl.textContent = "Mật khẩu xác nhận không khớp với mật khẩu mới.";
      mismatchEl.hidden = false;
    }
    if (matchEl) matchEl.hidden = true;
    confirmInput.classList.add("is-invalid");
    confirmWrap?.classList.add("is-invalid");
    return false;
  }

  function setEditMode(editing, focusFirst) {
    if (!form) return;

    form.classList.toggle("is-locked", !editing);

    if (editBtn) {
      editBtn.hidden = editing;
      editBtn.classList.toggle("is-active", editing);
      editBtn.setAttribute("aria-pressed", editing ? "true" : "false");
      editBtn.setAttribute("aria-label", editing ? "Đóng chỉnh sửa mật khẩu" : "Chỉnh sửa mật khẩu");
    }

    allInputs.forEach(function (input) {
      input.disabled = !editing;
    });

    if (rulesBox) rulesBox.hidden = !editing;
    if (actionsBox) actionsBox.hidden = !editing;

    if (!editing) {
      allInputs.forEach(function (input) {
        input.value = "";
      });
      resetEyeStates();
      resetAllErrors();
      validateRules();
      if (submittingHint) submittingHint.hidden = true;
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.classList.remove("is-loading");
        submitBtn.textContent = "Cập nhật mật khẩu";
      }
    } else if (focusFirst && currentInput) {
      currentInput.focus();
    }
  }

  // 1. Toggle ẩn/hiện mật khẩu (sửa lỗi SVGElement .hidden)
  toggleButtons.forEach(function (btn) {
    btn.addEventListener("click", function (e) {
      e.preventDefault();
      const id = btn.getAttribute("data-toggle-password");
      const input = id ? document.getElementById(id) : null;

      if (!input || input.disabled) {
        return;
      }

      const reveal = input.type === "password";
      input.type = reveal ? "text" : "password";
      syncToggleVisual(btn, reveal);
    });
  });

  // 2. Bật/tắt chế độ chỉnh sửa qua nút bút chì góc trên phải & nút Hủy
  if (editBtn && form) {
    editBtn.addEventListener("click", function () {
      const isLocked = form.classList.contains("is-locked");
      setEditMode(isLocked, true);
    });
  }

  if (cancelBtn) {
    cancelBtn.addEventListener("click", function () {
      setEditMode(false, false);
    });
  }

  // 3. Realtime validation & clear lỗi khi người dùng gõ lại
  currentInput?.addEventListener("input", function () {
    setFieldError(currentWrap, currentErrorEl, "");
  });

  passwordInput?.addEventListener("input", function () {
    setFieldError(newWrap, newErrorEl, "");
    validateRules();
    if (confirmInput && confirmInput.value !== "") {
      validateMatch();
    }
  });

  confirmInput?.addEventListener("input", validateMatch);

  // 4. Validate inline đỏ chuẩn Figma khi submit + hiện trạng thái đang cập nhật (#406:26757)
  if (form) {
    form.addEventListener("submit", function (e) {
      if (form.classList.contains("is-locked")) {
        e.preventDefault();
        setEditMode(true, true);
        return;
      }

      const currentVal = (currentInput?.value || "").trim();
      const newVal = passwordInput?.value || "";
      const confirmVal = confirmInput?.value || "";
      let firstInvalid = null;

      if (currentVal === "") {
        setFieldError(currentWrap, currentErrorEl, "Vui lòng nhập mật khẩu hiện tại.");
        firstInvalid = firstInvalid || currentInput;
      } else {
        setFieldError(currentWrap, currentErrorEl, "");
      }

      if (newVal === "") {
        setFieldError(newWrap, newErrorEl, "Vui lòng nhập mật khẩu mới.");
        firstInvalid = firstInvalid || passwordInput;
      } else if (newVal.length < 8) {
        setFieldError(newWrap, newErrorEl, "Mật khẩu mới phải có ít nhất 8 ký tự.");
        firstInvalid = firstInvalid || passwordInput;
      } else {
        setFieldError(newWrap, newErrorEl, "");
      }

      if (confirmVal === "") {
        if (matchEl) matchEl.hidden = true;
        confirmInput?.classList.add("is-invalid");
        setFieldError(confirmWrap, mismatchEl, "Vui lòng xác nhận mật khẩu mới.");
        firstInvalid = firstInvalid || confirmInput;
      } else if (confirmVal !== newVal) {
        if (matchEl) matchEl.hidden = true;
        confirmInput?.classList.add("is-invalid");
        setFieldError(confirmWrap, mismatchEl, "Mật khẩu xác nhận không khớp với mật khẩu mới.");
        firstInvalid = firstInvalid || confirmInput;
      } else {
        confirmInput?.classList.remove("is-invalid");
        setFieldError(confirmWrap, mismatchEl, "");
      }

      if (firstInvalid) {
        e.preventDefault();
        firstInvalid.focus();
        return;
      }

      if (submittingHint) {
        submittingHint.hidden = false;
      }
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.classList.add("is-loading");
        submitBtn.textContent = "Đang cập nhật...";
      }
    });
  }

  // Khởi tạo trạng thái đồng bộ với server (mở sẵn nếu có lỗi validation trả về)
  if (form) {
    const startEditing = form.getAttribute("data-initial-editing") === "1";
    if (startEditing) {
      if (editBtn) {
        editBtn.hidden = true;
      }
      validateRules();
    }
  }
})();
