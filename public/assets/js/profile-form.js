(function () {
  const form = document.getElementById("profileForm");
  const btnEditProfile = document.getElementById("btnEditProfile");
  const btnCancelProfileEdit = document.getElementById("btnCancelProfileEdit");
  const avatarActions = document.getElementById("profileAvatarActions");
  const formActions = document.getElementById("profileFormActions");
  const editableInputs = Array.from(document.querySelectorAll("[data-profile-editable]"));

  const unsavedModal = document.getElementById("profileUnsavedModal");
  const btnLeavePage = document.getElementById("btnProfileLeavePage");
  const btnContinueEdit = document.getElementById("btnProfileContinueEdit");

  const input = document.getElementById("avatar");
  const btnChooseAvatar = document.getElementById("btnChooseAvatar");
  const preview = document.getElementById("avatarPreview");
  const fallback = document.querySelector("[data-avatar-fallback]");
  const wrap = preview ? preview.closest("[data-user-avatar]") : null;
  const initialAvatarUrl = form ? (form.dataset.initialAvatar || "") : "";
  const MAX_FILE_SIZE = 5 * 1024 * 1024; // 5MB chuẩn Figma

  let pendingLeaveUrl = null;

  const isEditing = function () {
    return form?.dataset.profileEditing === "1";
  };

  const hasDirtyChanges = function () {
    if (!isEditing()) {
      return false;
    }

    const inputChanged = editableInputs.some(function (field) {
      return (field.value ?? "") !== (field.dataset.originalValue ?? "");
    });

    const avatarChanged = Boolean(input && input.files && input.files.length > 0);
    return inputChanged || avatarChanged;
  };

  const showFallback = function () {
    if (!preview) return;
    preview.hidden = true;
    preview.removeAttribute("src");
    if (fallback) {
      fallback.hidden = false;
    }
    wrap?.classList.add("is-fallback");
  };

  const showPhoto = function (src) {
    if (!preview) return;
    preview.src = src;
    preview.hidden = false;
    if (fallback) {
      fallback.hidden = true;
    }
    wrap?.classList.remove("is-fallback");
  };

  const setEditingMode = function (editing) {
    if (form) {
      form.dataset.profileEditing = editing ? "1" : "0";
      form.classList.toggle("is-editing", editing);
    }

    editableInputs.forEach(function (field) {
      field.disabled = !editing;
    });

    if (input) {
      input.disabled = !editing;
    }
    if (avatarActions) {
      avatarActions.hidden = !editing;
    }
    if (formActions) {
      formActions.hidden = !editing;
    }
    if (btnEditProfile) {
      btnEditProfile.hidden = editing;
      btnEditProfile.classList.toggle("is-active", editing);
      btnEditProfile.setAttribute("aria-pressed", editing ? "true" : "false");
    }

    if (editing && editableInputs.length > 0) {
      const firstInput = editableInputs[0];
      firstInput.focus();
      if (typeof firstInput.setSelectionRange === "function") {
        const len = firstInput.value.length;
        firstInput.setSelectionRange(len, len);
      }
    }
  };

  const resetFormEdits = function () {
    editableInputs.forEach(function (field) {
      field.value = field.dataset.originalValue ?? "";
      field.classList.remove("is-invalid");
    });

    form?.querySelectorAll(".sn-field-error").forEach(function (errEl) {
      errEl.remove();
    });

    if (input) {
      input.value = "";
    }

    if (initialAvatarUrl) {
      showPhoto(initialAvatarUrl);
    } else {
      showFallback();
    }

    setEditingMode(false);
  };

  const openUnsavedModal = function (leaveUrl) {
    if (!unsavedModal) {
      resetFormEdits();
      if (leaveUrl) {
        window.location.href = leaveUrl;
      }
      return;
    }

    pendingLeaveUrl = leaveUrl || null;
    unsavedModal.hidden = false;
    document.body.style.overflow = "hidden";
    btnContinueEdit?.focus();
  };

  const closeUnsavedModal = function () {
    if (!unsavedModal) return;
    pendingLeaveUrl = null;
    unsavedModal.hidden = true;
    document.body.style.overflow = "";
  };

  if (btnEditProfile) {
    btnEditProfile.addEventListener("click", function () {
      setEditingMode(true);
    });
  }

  if (btnCancelProfileEdit) {
    btnCancelProfileEdit.addEventListener("click", function () {
      openUnsavedModal(null);
    });
  }

  if (btnContinueEdit) {
    btnContinueEdit.addEventListener("click", function () {
      closeUnsavedModal();
    });
  }

  if (btnLeavePage) {
    btnLeavePage.addEventListener("click", function () {
      const targetUrl = pendingLeaveUrl;
      closeUnsavedModal();
      resetFormEdits();
      if (targetUrl) {
        window.location.href = targetUrl;
      }
    });
  }

  if (unsavedModal) {
    unsavedModal.addEventListener("click", function (event) {
      if (event.target === unsavedModal) {
        closeUnsavedModal();
      }
    });

    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape" && !unsavedModal.hidden) {
        closeUnsavedModal();
      }
    });
  }

  // Cảnh báo khi bấm rời trang bằng link điều hướng lúc đang có thay đổi chưa lưu
  document.addEventListener("click", function (event) {
    if (!hasDirtyChanges()) {
      return;
    }

    const link = event.target instanceof Element ? event.target.closest("a[href]") : null;
    if (!link) return;

    const href = link.getAttribute("href") || "";
    if (!href || href.startsWith("#") || href.startsWith("javascript:") || link.target === "_blank") {
      return;
    }

    event.preventDefault();
    openUnsavedModal(link.href);
  });

  // Kích hoạt input file ẩn khi bấm nút "Chọn ảnh mới"
  if (btnChooseAvatar && input) {
    btnChooseAvatar.addEventListener("click", function (e) {
      e.preventDefault();
      if (!input.disabled) {
        input.click();
      }
    });
  }

  if (!input || !preview) {
    return;
  }

  preview.addEventListener("error", function () {
    if (!preview.getAttribute("src")) {
      return;
    }
    showFallback();
  });

  input.addEventListener("change", function () {
    const file = input.files && input.files[0];

    if (!file) {
      return;
    }

    // Kiểm tra dung lượng tối đa 5MB
    if (file.size > MAX_FILE_SIZE) {
      if (window.TemplateUI?.toast) {
        window.TemplateUI.toast("error", "Ảnh đại diện tối đa 5MB. Vui lòng chọn ảnh có dung lượng nhỏ hơn.");
      } else {
        alert("Ảnh đại diện tối đa 5MB. Vui lòng chọn ảnh có dung lượng nhỏ hơn.");
      }
      input.value = "";
      return;
    }

    const reader = new FileReader();
    reader.onload = function (event) {
      if (typeof event.target?.result === "string") {
        showPhoto(event.target.result);
      }
    };
    reader.readAsDataURL(file);
  });
})();
