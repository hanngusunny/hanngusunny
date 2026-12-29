(() => {
  const escapeHtml = (value) =>
    String(value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");

  const escapeAttr = (value) => escapeHtml(value);

  /* =========================================================================
     1. Figma Essay + Image Upload Dropzone (#479:43782 & sub-items #479:44807)
     ========================================================================= */
  const parseStoredEssayValue = (raw) => {
    const source = String(raw || "");
    if (!source.trim()) {
      return { text: "", images: [] };
    }

    if (!/<[a-z][\s\S]*>/i.test(source)) {
      return { text: source, images: [] };
    }

    try {
      const doc = new DOMParser().parseFromString(source, "text/html");
      const images = [];
      doc.querySelectorAll("img[src]").forEach((img) => {
        const src = String(img.getAttribute("src") || "").trim();
        if (src) {
          images.push({
            url: src,
            alt: String(img.getAttribute("alt") || "Ảnh bài làm"),
          });
        }
        img.remove();
      });

      const paragraphs = [];
      doc.body.childNodes.forEach((node) => {
        if (node.nodeType === Node.TEXT_NODE) {
          const val = String(node.textContent || "");
          if (val.trim()) paragraphs.push(val.trim());
          return;
        }
        if (node.nodeType === Node.ELEMENT_NODE) {
          const el = /** @type {HTMLElement} */ (node);
          const inner = el.innerHTML
            .replace(/<br\s*\/?>/gi, "\n")
            .replace(/<[^>]+>/g, "");
          const decoded = new DOMParser()
            .parseFromString(inner, "text/html")
            .body.textContent || "";
          if (decoded.trim()) {
            paragraphs.push(decoded.replace(/\u00a0/g, " ").trim());
          }
        }
      });

      return {
        text: paragraphs.join("\n"),
        images,
      };
    } catch (_error) {
      return { text: source.replace(/<[^>]+>/g, " ").trim(), images: [] };
    }
  };

  const serializeEssayValue = (text, images) => {
    const cleanText = String(text || "").trim();
    const validImages = (images || []).filter((img) => img && String(img.url || "").trim() !== "");

    if (!cleanText && validImages.length === 0) {
      return "";
    }

    if (validImages.length === 0) {
      return cleanText;
    }

    const parts = [];
    if (cleanText) {
      cleanText.split(/\r?\n/).forEach((line) => {
        parts.push(`<p>${escapeHtml(line)}</p>`);
      });
    }
    validImages.forEach((img) => {
      parts.push(`<p><img src="${escapeAttr(img.url)}" alt="${escapeAttr(img.alt || "Ảnh bài làm")}"></p>`);
    });
    return parts.join("");
  };

  const initFigmaEssayWrap = (wrap) => {
    if (!wrap || wrap.dataset.figmaEssayReady === "1") return;
    const textInput = wrap.querySelector("[data-figma-essay-text]");
    const valueInput = wrap.querySelector("[data-figma-essay-value]");
    const dropzone = wrap.querySelector("[data-figma-essay-dropzone]");
    const pickBtn = wrap.querySelector("[data-figma-essay-pick]");
    const fileInput = wrap.querySelector("[data-figma-essay-file]");
    const thumbsEl = wrap.querySelector("[data-figma-essay-thumbs]");
    const statusEl = wrap.querySelector("[data-figma-essay-status]");

    if (!textInput || !valueInput) return;
    wrap.dataset.figmaEssayReady = "1";

    let images = [];

    const setStatus = (msg, type = "") => {
      if (!statusEl) return;
      statusEl.textContent = msg || "";
      statusEl.classList.remove("is-error", "is-uploading", "is-success");
      if (type) statusEl.classList.add(type);
    };

    const emitSync = (emitEvents = true) => {
      const next = serializeEssayValue(textInput.value, images);
      if (valueInput.value !== next) {
        valueInput.value = next;
      }
      if (emitEvents) {
        valueInput.dispatchEvent(new Event("input", { bubbles: true }));
        valueInput.dispatchEvent(new Event("change", { bubbles: true }));
      }
    };

    const renderThumbs = () => {
      if (!thumbsEl) return;
      if (images.length === 0) {
        thumbsEl.hidden = true;
        thumbsEl.innerHTML = "";
        return;
      }

      thumbsEl.hidden = false;
      thumbsEl.innerHTML = images
        .map(
          (img, idx) =>
            `<div class="session-quiz-essay-thumb">` +
            `<img src="${escapeAttr(img.url)}" alt="${escapeAttr(img.alt || "Ảnh bài làm")}">` +
            `<button type="button" class="session-quiz-essay-thumb-remove" data-figma-essay-remove="${idx}" aria-label="Xóa ảnh">&times;</button>` +
            `</div>`
        )
        .join("");

      thumbsEl.querySelectorAll("[data-figma-essay-remove]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const idx = Number(btn.dataset.figmaEssayRemove);
          if (Number.isInteger(idx) && idx >= 0 && idx < images.length) {
            images.splice(idx, 1);
            renderThumbs();
            emitSync(true);
          }
        });
      });
    };

    const hydrateFromValue = () => {
      const parsed = parseStoredEssayValue(valueInput.value);
      textInput.value = parsed.text;
      images = parsed.images;
      renderThumbs();
    };

    const uploadFiles = async (fileList) => {
      const uploader = window.ProgramPairImageEditor;
      const files = [...(fileList || [])].filter((file) => file && file.type && file.type.startsWith("image/"));
      if (!files.length) return;

      if (!uploader?.uploadImageBlob) {
        setStatus("Chưa cấu hình tải ảnh.", "is-error");
        return;
      }

      const oversized = files.find((f) => f.size > 10 * 1024 * 1024);
      if (oversized) {
        setStatus("Ảnh vượt quá 10 MB. Vui lòng chọn ảnh nhỏ hơn.", "is-error");
        return;
      }

      if (pickBtn) pickBtn.disabled = true;
      setStatus("Đang tải ảnh lên...", "is-uploading");

      try {
        for (const file of files) {
          const result = await uploader.uploadImageBlob(file, file.name);
          const url = result.url || uploader.resolveMediaUrl(result.path);
          if (url) {
            images.push({
              url,
              alt: (file.name || "Ảnh bài làm").replace(/\.[^.]+$/, ""),
            });
          }
        }
        renderThumbs();
        emitSync(true);
        setStatus("Đã tải ảnh lên.", "is-success");
        window.setTimeout(() => setStatus(""), 2500);
      } catch (error) {
        setStatus(error?.message || "Không tải được ảnh.", "is-error");
      } finally {
        if (pickBtn) pickBtn.disabled = false;
      }
    };

    textInput.addEventListener("input", () => emitSync(true));
    textInput.addEventListener("change", () => emitSync(true));
    textInput.addEventListener("paste", (event) => {
      const items = [...(event.clipboardData?.items || [])];
      const pastedImages = items
        .filter((it) => it.type && it.type.startsWith("image/"))
        .map((it) => it.getAsFile())
        .filter(Boolean);
      if (pastedImages.length > 0) {
        event.preventDefault();
        uploadFiles(pastedImages);
      }
    });

    pickBtn?.addEventListener("click", () => {
      fileInput?.click();
    });

    fileInput?.addEventListener("change", () => {
      if (fileInput.files && fileInput.files.length > 0) {
        uploadFiles(fileInput.files);
        fileInput.value = "";
      }
    });

    if (dropzone) {
      ["dragenter", "dragover"].forEach((evt) => {
        dropzone.addEventListener(evt, (event) => {
          event.preventDefault();
          dropzone.classList.add("is-dragover");
        });
      });
      ["dragleave", "drop"].forEach((evt) => {
        dropzone.addEventListener(evt, (event) => {
          event.preventDefault();
          dropzone.classList.remove("is-dragover");
        });
      });
      dropzone.addEventListener("drop", (event) => {
        const dropped = event.dataTransfer?.files;
        if (dropped && dropped.length > 0) {
          uploadFiles(dropped);
        }
      });
    }

    valueInput._syncFigmaEssayFromValue = hydrateFromValue;
    hydrateFromValue();
  };

  document.querySelectorAll("[data-figma-essay-wrap]").forEach(initFigmaEssayWrap);

  /* =========================================================================
     2. Legacy TinyMCE fallback (only for non-Figma essay inputs)
     ========================================================================= */
  const textareas = [...document.querySelectorAll(".session-quiz-essay-input")].filter(
    (el) => !el.closest("[data-figma-essay-wrap]")
  );

  if (textareas.length === 0 || typeof tinymce === "undefined") return;

  const tinymceBaseUrl = document.body.dataset.tinymceBase || "/assets/tinymce";
  const tinymceImageUpload = window.ProgramPairImageEditor?.getTinyMceUploadConfig?.() || {};

  const insertImageFiles = async (editor, fileList) => {
    const uploader = window.ProgramPairImageEditor;
    const files = [...(fileList || [])].filter((file) => file.type && file.type.startsWith("image/"));

    if (!files.length) {
      return;
    }

    if (!uploader?.uploadImageBlob) {
      editor.notificationManager.open({
        text: "Chưa cấu hình tải ảnh.",
        type: "error",
      });
      return;
    }

    editor.setProgressState(true);

    try {
      for (const file of files) {
        const result = await uploader.uploadImageBlob(file, file.name);
        const url = result.url || uploader.resolveMediaUrl(result.path);

        if (!url) {
          continue;
        }

        const alt = escapeAttr((file.name || "ảnh").replace(/\.[^.]+$/, ""));
        editor.insertContent(`<p><img src="${escapeAttr(url)}" alt="${alt}"></p>`);
      }

      editor.save();
      const el = editor.getElement();

      if (el) {
        el.dispatchEvent(new Event("input", { bubbles: true }));
        el.dispatchEvent(new Event("change", { bubbles: true }));
      }
    } catch (error) {
      editor.notificationManager.open({
        text: error.message || "Không tải được ảnh.",
        type: "error",
      });
    } finally {
      editor.setProgressState(false);
    }
  };

  const openMultiImagePicker = (editor) => {
    const input = document.createElement("input");
    input.type = "file";
    input.accept = "image/jpeg,image/png,image/gif,image/webp";
    input.multiple = true;
    input.addEventListener("change", () => {
      insertImageFiles(editor, input.files);
    });
    input.click();
  };

  const editorConfig = {
    base_url: tinymceBaseUrl,
    suffix: ".min",
    language: "vi",
    language_url: tinymceBaseUrl + "/langs/vi.js",
    relative_urls: false,
    remove_script_host: false,
    convert_urls: false,
    height: 220,
    min_height: 160,
    menubar: false,
    plugins: "lists link image autoresize code",
    toolbar:
      "undo redo | blocks | bold italic underline | alignleft aligncenter alignright | bullist numlist | link essayimages | removeformat | code",
    block_formats: "Paragraph=p; Heading 2=h2; Heading 3=h3",
    branding: false,
    promotion: false,
    statusbar: true,
    resize: true,
    paste_as_text: false,
    autosave_ask_before_unload: false,
    file_picker_types: "image",
    content_style:
      'body{font-family:Google Sans Flex,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;font-size:15px;line-height:1.65;color:#1f2937} img{max-width:100%;height:auto;}',
    setup: (editor) => {
      editor.ui.registry.addButton("essayimages", {
        icon: "gallery",
        tooltip: "Chèn ảnh (có thể chọn nhiều file)",
        onAction: () => openMultiImagePicker(editor),
      });

      editor.on("drop", (event) => {
        const files = [...(event.dataTransfer?.files || [])].filter(
          (file) => file.type && file.type.startsWith("image/")
        );

        if (!files.length) {
          return;
        }

        event.preventDefault();
        insertImageFiles(editor, files);
      });

      editor.on("change input undo redo keyup", () => {
        editor.save();
        const el = editor.getElement();

        if (el) {
          el.dispatchEvent(new Event("input", { bubbles: true }));
          el.dispatchEvent(new Event("change", { bubbles: true }));
        }
      });
    },
    file_picker_callback: (callback, value, meta) => {
      if (meta.filetype !== "image") {
        return;
      }

      const input = document.createElement("input");
      input.type = "file";
      input.accept = "image/jpeg,image/png,image/gif,image/webp";
      input.multiple = true;
      input.addEventListener("change", async () => {
        const files = [...(input.files || [])].filter(
          (file) => file.type && file.type.startsWith("image/")
        );

        if (!files.length || !window.ProgramPairImageEditor?.uploadImageBlob) {
          return;
        }

        try {
          const first = files[0];
          const firstResult = await window.ProgramPairImageEditor.uploadImageBlob(first, first.name);
          const firstUrl =
            firstResult.url || window.ProgramPairImageEditor.resolveMediaUrl(firstResult.path);

          if (firstUrl) {
            callback(firstUrl, { alt: first.name.replace(/\.[^.]+$/, "") });
          }

          const rest = files.slice(1);

          if (rest.length && tinymce.activeEditor) {
            await insertImageFiles(tinymce.activeEditor, rest);
          }
        } catch (error) {
          tinymce.activeEditor?.notificationManager.open({
            text: error.message || "Không tải được ảnh.",
            type: "error",
          });
        }
      });
      input.click();
    },
    ...tinymceImageUpload,
  };

  textareas.forEach((textarea) => {
    if (!textarea.id) {
      textarea.id = `session-quiz-essay-${Math.random().toString(36).slice(2, 10)}`;
    }

    tinymce.init({
      ...editorConfig,
      selector: "#" + CSS.escape(textarea.id),
    });
  });

  document.querySelectorAll(".session-quiz-form").forEach((form) => {
    form.addEventListener("submit", () => {
      if (typeof tinymce !== "undefined") {
        tinymce.triggerSave();
      }
    });
  });
})();
