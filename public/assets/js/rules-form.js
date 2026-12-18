(() => {
  const page = document.querySelector("[data-rules-editor]");
  const form = page?.querySelector("[data-rules-form]");
  const field = form?.querySelector(".js-rules-editor");
  if (!page || !form || !field) return;

  const stateLabel = page.querySelector("[data-save-state]");
  const saveButton = page.querySelector("[data-rules-save]");
  const saveLabel = page.querySelector("[data-save-label]");
  const cancelButton = page.querySelector("[data-rules-cancel]");
  const dialog = page.querySelector("[data-leave-dialog]");
  const stayButton = page.querySelector("[data-stay-editing]");
  const leaveButton = page.querySelector("[data-confirm-leave]");
  const showUrl = page.dataset.showUrl;
  let editor = null;
  let initialContent = "";
  let isDirty = false;
  let isSaving = false;
  let isLeaving = false;
  let leaveTarget = null;

  const asText = (html) => {
    const doc = new DOMParser().parseFromString(String(html || ""), "text/html");
    return (doc.body.textContent || "").replace(/\u00a0/g, " ").trim();
  };

  const currentContent = () => editor ? editor.getContent() : field.value;

  const updateState = () => {
    const content = currentContent();
    isDirty = page.dataset.dirtyOnLoad === "true" || content !== initialContent;
    saveButton.disabled = !isDirty || isSaving;
    saveButton.classList.toggle("is-saving", isSaving);
    cancelButton.disabled = isSaving;
    stateLabel.classList.toggle("is-dirty", isDirty && !isSaving);
    stateLabel.classList.toggle("is-saving", isSaving);
    stateLabel.textContent = isSaving
      ? "Đang lưu thay đổi..."
      : isDirty
        ? "Có thay đổi chưa lưu"
        : "Chưa có thay đổi";
  };

  const updateCount = () => {
    if (!editor) return;
    const statusbar = editor.getContainer()?.querySelector(".tox-statusbar");
    if (!statusbar) return;
    let counter = statusbar.querySelector(".sr-editor-count");
    if (!counter) {
      counter = document.createElement("span");
      counter.className = "sr-editor-count";
      statusbar.appendChild(counter);
    }
    counter.textContent = `${asText(editor.getContent()).length} ký tự`;
  };

  const closeDialog = () => {
    dialog.hidden = true;
    leaveTarget = null;
  };

  const requestLeave = (url) => {
    if (!isDirty || isSaving) {
      window.location.assign(url);
      return;
    }
    leaveTarget = url;
    dialog.hidden = false;
    stayButton.focus();
  };

  if (typeof tinymce !== "undefined") {
    const baseUrl = document.body.dataset.tinymceBase || "/assets/tinymce";
    tinymce.init({
      base_url: baseUrl,
      suffix: ".min",
      language: "vi",
      language_url: `${baseUrl}/langs/vi.js`,
      selector: ".js-rules-editor",
      height: Math.max(520, Math.min(760, Math.round(window.innerHeight * 0.69))),
      min_height: 520,
      menubar: false,
      plugins: "lists link",
      toolbar: "undo redo | paragraphstyle | bold italic underline | alignleft aligncenter alignright | moreactions",
      toolbar_mode: "sliding",
      resize: true,
      statusbar: true,
      elementpath: true,
      branding: false,
      promotion: false,
      block_formats: "Tiêu đề 1=h1; Tiêu đề 2=h2; Đoạn văn=p",
      content_style: `
        body { margin: 16px; color: #313b47; font-family: Nunito, "Noto Sans KR", "Inter Tight", sans-serif; font-size: 14px; line-height: 1.5; }
        h1 { margin: 0 0 12px; color: #171c22; font-size: 20px; line-height: 1.5; }
        h2, h3 { margin: 18px 0 8px; color: #171c22; font-size: 16px; line-height: 1.5; }
        p { margin: 0 0 6px; }
        ul, ol { padding-left: 22px; margin: 4px 0 10px; }
        li { padding-left: 1px; }
        .sn-rules-callout { margin: 10px 0; padding: 10px 12px; border: 1px solid #ffb020; border-radius: 10px; background: #fff8e8; color: #8a5200; }
      `,
      setup(instance) {
        editor = instance;

        instance.ui.registry.addMenuButton("paragraphstyle", {
          text: "Đoạn văn",
          fetch(callback) {
            callback([
              { type: "menuitem", text: "Tiêu đề 1", onAction: () => instance.execCommand("FormatBlock", false, "h1") },
              { type: "menuitem", text: "Tiêu đề 2", onAction: () => instance.execCommand("FormatBlock", false, "h2") },
              { type: "menuitem", text: "Đoạn văn", onAction: () => instance.execCommand("FormatBlock", false, "p") },
              { type: "menuitem", text: "Danh sách gạch đầu dòng", onAction: () => instance.execCommand("InsertUnorderedList") },
              { type: "menuitem", text: "Danh sách đánh số", onAction: () => instance.execCommand("InsertOrderedList") },
            ]);
          },
        });

        instance.ui.registry.addMenuButton("moreactions", {
          icon: "more-drawer",
          tooltip: "Thêm định dạng",
          fetch(callback) {
            callback([
              { type: "menuitem", text: "Chèn liên kết", icon: "link", onAction: () => instance.execCommand("mceLink") },
              { type: "menuitem", text: "Khung lưu ý quan trọng", icon: "warning", onAction: () => instance.insertContent('<div class="sn-rules-callout"><p><strong>Lưu ý:</strong> Nhập nội dung cần nhấn mạnh.</p></div><p></p>') },
              { type: "menuitem", text: "Bỏ định dạng", icon: "remove-formatting", onAction: () => instance.execCommand("RemoveFormat") },
            ]);
          },
        });

        instance.on("init", () => {
          initialContent = instance.getContent();
          updateCount();
          updateState();
        });

        instance.on("input change undo redo NodeChange SetContent", () => {
          instance.save();
          updateCount();
          updateState();
        });
      },
    });
  } else {
    initialContent = field.value;
    updateState();
    field.addEventListener("input", updateState);
  }

  form.addEventListener("submit", () => {
    if (editor) editor.save();
    isSaving = true;
    saveLabel.textContent = "Đang lưu…";
    updateState();
  });

  cancelButton.addEventListener("click", () => requestLeave(showUrl));
  stayButton.addEventListener("click", closeDialog);
  leaveButton.addEventListener("click", () => {
    const target = leaveTarget || showUrl;
    closeDialog();
    isLeaving = true;
    window.location.assign(target);
  });

  dialog.addEventListener("click", (event) => {
    if (event.target === dialog) closeDialog();
  });

  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !dialog.hidden) closeDialog();
  });

  document.addEventListener("click", (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const anchor = event.target.closest("a[href]");
    if (!anchor || anchor.target === "_blank" || anchor.hasAttribute("download")) return;
    const target = new URL(anchor.href, window.location.href);
    if (target.origin !== window.location.origin || target.href === window.location.href) return;
    if (!isDirty || isSaving) return;
    event.preventDefault();
    event.stopPropagation();
    requestLeave(target.href);
  }, true);

  window.addEventListener("beforeunload", (event) => {
    if (!isDirty || isSaving || isLeaving) return;
    event.preventDefault();
    event.returnValue = "";
  });
})();
