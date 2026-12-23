/**
 * Sunny Live Classroom Annotation — Floating Draggable & Collapsible Toolbar UI
 *
 * Matches the Sunny classroom dark floating control bar aesthetic (#171c22,
 * #0d99ff active highlight, Font Awesome 6 icons) and exposes all required
 * drawing, shape, text, stamp, vanishing/spotlight, format, edit, clear,
 * export PNG, and host permission controls.
 */
(function (global) {
  "use strict";

  const COLORS = [
    { value: "#ef4444", label: "Đỏ" },
    { value: "#f97316", label: "Cam" },
    { value: "#eab308", label: "Vàng" },
    { value: "#22c55e", label: "Xanh lá" },
    { value: "#0d99ff", label: "Xanh dương" },
    { value: "#a855f7", label: "Tím" },
    { value: "#ffffff", label: "Trắng" },
    { value: "#111827", label: "Đen" },
  ];

  const WIDTHS = [
    { value: 2.5, label: "Mỏng", dot: 6 },
    { value: 5, label: "Vừa", dot: 10 },
    { value: 9, label: "Dày", dot: 15 },
  ];

  const SHAPES = [
    { id: "line", label: "Đường thẳng", icon: "fa-solid fa-slash" },
    { id: "arrow", label: "Mũi tên", icon: "fa-solid fa-arrow-up-right-from-square" },
    { id: "rect", label: "Hình chữ nhật", icon: "fa-regular fa-square" },
    { id: "ellipse", label: "Hình tròn / Elip", icon: "fa-regular fa-circle" },
  ];

  const STAMPS = [
    { id: "check", label: "Tích xanh", icon: "fa-solid fa-check", color: "#22c55e" },
    { id: "cross", label: "Dấu X", icon: "fa-solid fa-xmark", color: "#ef4444" },
    { id: "star", label: "Ngôi sao", icon: "fa-solid fa-star", color: "#f59e0b" },
    { id: "question", label: "Hỏi chấm", icon: "fa-solid fa-question", color: "#0d99ff" },
  ];

  class AnnotationToolbar {
    constructor(hostContainer, store, callbacks) {
      this.hostContainer = hostContainer;
      this.store = store;
      this.cb = callbacks || {};
      this.el = null;
      this.collapsed = false;
      this.openPopover = null; // "shapes" | "stamps" | "format" | "clear" | null
      this._dragging = false;
      this._dragOffsetX = 0;
      this._dragOffsetY = 0;
      this._hasCustomPosition = false;

      this._onDocPointerDown = this._handleOutsideClick.bind(this);
      this._build();
    }

    _build() {
      const root = document.createElement("div");
      root.className = "sunny-ann-toolbar";
      root.setAttribute("role", "toolbar");
      root.setAttribute("aria-label", "Thanh công cụ vẽ chú thích");
      root.hidden = true;

      root.innerHTML =
        '<div class="sunny-ann-drag-handle" data-ann-drag title="Kéo để di chuyển thanh công cụ">' +
        '  <i class="fa-solid fa-grip-vertical" aria-hidden="true"></i>' +
        "</div>" +
        '<div class="sunny-ann-tools-body" data-ann-body>' +
        // Mouse / Select
        '  <button type="button" class="sunny-ann-btn" data-ann-tool="mouse" title="Con trỏ (tạm tắt vẽ)">' +
        '    <i class="fa-solid fa-arrow-pointer" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label">Con trỏ</span>' +
        "  </button>" +
        // Freehand Pen
        '  <button type="button" class="sunny-ann-btn" data-ann-tool="pen" title="Bút vẽ tự do">' +
        '    <i class="fa-solid fa-pen" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label">Bút</span>' +
        "  </button>" +
        // Highlighter
        '  <button type="button" class="sunny-ann-btn" data-ann-tool="highlighter" title="Bút dạ quang">' +
        '    <i class="fa-solid fa-highlighter" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label">Dạ quang</span>' +
        "  </button>" +
        // Shapes popover
        '  <div class="sunny-ann-group">' +
        '    <button type="button" class="sunny-ann-btn" data-ann-popover="shapes" title="Hình vẽ (Đường thẳng, Mũi tên, Chữ nhật, Elip)">' +
        '      <i class="fa-solid fa-shapes" aria-hidden="true"></i>' +
        '      <span class="sunny-ann-btn-label">Hình</span>' +
        "    </button>" +
        '    <div class="sunny-ann-popover" data-ann-panel="shapes" hidden>' +
        SHAPES.map(
          (s) =>
            '<button type="button" class="sunny-ann-pop-item" data-ann-tool="' +
            s.id +
            '">' +
            '<i class="' +
            s.icon +
            '" aria-hidden="true"></i><span>' +
            s.label +
            "</span></button>"
        ).join("") +
        "    </div>" +
        "  </div>" +
        // Text
        '  <button type="button" class="sunny-ann-btn" data-ann-tool="text" title="Nhập chữ (Text)">' +
        '    <i class="fa-solid fa-font" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label">Chữ</span>' +
        "  </button>" +
        // Stamp popover
        '  <div class="sunny-ann-group">' +
        '    <button type="button" class="sunny-ann-btn" data-ann-popover="stamps" title="Dấu nhanh (Stamp)">' +
        '      <i class="fa-solid fa-stamp" aria-hidden="true"></i>' +
        '      <span class="sunny-ann-btn-label">Dấu</span>' +
        "    </button>" +
        '    <div class="sunny-ann-popover sunny-ann-popover--row" data-ann-panel="stamps" hidden>' +
        STAMPS.map(
          (st) =>
            '<button type="button" class="sunny-ann-stamp-btn" data-ann-stamp="' +
            st.id +
            '" title="' +
            st.label +
            '" style="color:' +
            st.color +
            '">' +
            '<i class="' +
            st.icon +
            '" aria-hidden="true"></i></button>'
        ).join("") +
        "    </div>" +
        "  </div>" +
        // Vanishing pen & Spotlight
        '  <button type="button" class="sunny-ann-btn" data-ann-tool="vanish" title="Bút tự mờ sau 2-3 giây">' +
        '    <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label">Tự mờ</span>' +
        "  </button>" +
        '  <button type="button" class="sunny-ann-btn" data-ann-tool="spotlight" title="Đèn chiếu theo con trỏ (Spotlight)">' +
        '    <i class="fa-solid fa-bullseye" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label">Chỉ điểm</span>' +
        "  </button>" +
        '  <span class="sunny-ann-sep" aria-hidden="true"></span>' +
        // Format popover (color + width)
        '  <div class="sunny-ann-group">' +
        '    <button type="button" class="sunny-ann-btn" data-ann-popover="format" title="Màu sắc & độ dày nét">' +
        '      <span class="sunny-ann-color-swatch" data-ann-current-color></span>' +
        '      <span class="sunny-ann-btn-label">Màu</span>' +
        "    </button>" +
        '    <div class="sunny-ann-popover sunny-ann-popover--format" data-ann-panel="format" hidden>' +
        '      <div class="sunny-ann-pop-title">Màu nét</div>' +
        '      <div class="sunny-ann-color-grid">' +
        COLORS.map(
          (c) =>
            '<button type="button" class="sunny-ann-color-btn" data-ann-color="' +
            c.value +
            '" title="' +
            c.label +
            '" style="background:' +
            c.value +
            '"></button>'
        ).join("") +
        "      </div>" +
        '      <div class="sunny-ann-pop-title">Độ dày</div>' +
        '      <div class="sunny-ann-width-row">' +
        WIDTHS.map(
          (w) =>
            '<button type="button" class="sunny-ann-width-btn" data-ann-width="' +
            w.value +
            '" title="' +
            w.label +
            '">' +
            '<span class="sunny-ann-width-dot" style="width:' +
            w.dot +
            "px;height:" +
            w.dot +
            'px"></span><span>' +
            w.label +
            "</span></button>"
        ).join("") +
        "      </div>" +
        "    </div>" +
        "  </div>" +
        // Eraser
        '  <button type="button" class="sunny-ann-btn" data-ann-tool="eraser" title="Tẩy từng nét">' +
        '    <i class="fa-solid fa-eraser" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label">Tẩy</span>' +
        "  </button>" +
        // Undo / Redo
        '  <button type="button" class="sunny-ann-btn" data-ann-action="undo" title="Hoàn tác (Ctrl+Z)">' +
        '    <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label">Hoàn tác</span>' +
        "  </button>" +
        '  <button type="button" class="sunny-ann-btn" data-ann-action="redo" title="Làm lại (Ctrl+Y)">' +
        '    <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label">Làm lại</span>' +
        "  </button>" +
        // Clear popover
        '  <div class="sunny-ann-group">' +
        '    <button type="button" class="sunny-ann-btn" data-ann-popover="clear" title="Xóa nét vẽ">' +
        '      <i class="fa-solid fa-trash-can" aria-hidden="true"></i>' +
        '      <span class="sunny-ann-btn-label">Xóa</span>' +
        "    </button>" +
        '    <div class="sunny-ann-popover" data-ann-panel="clear" hidden>' +
        '      <button type="button" class="sunny-ann-pop-item" data-ann-clear="mine"><i class="fa-solid fa-user-pen" aria-hidden="true"></i><span>Xóa nét của tôi</span></button>' +
        '      <button type="button" class="sunny-ann-pop-item" data-ann-clear="viewers" data-ann-host-only><i class="fa-solid fa-users-slash" aria-hidden="true"></i><span>Xóa nét người xem</span></button>' +
        '      <button type="button" class="sunny-ann-pop-item is-danger" data-ann-clear="all" data-ann-host-only><i class="fa-solid fa-broom" aria-hidden="true"></i><span>Xóa tất cả</span></button>' +
        "    </div>" +
        "  </div>" +
        // Save PNG
        '  <button type="button" class="sunny-ann-btn" data-ann-action="save" title="Lưu ảnh màn hình + nét vẽ (PNG)">' +
        '    <i class="fa-solid fa-download" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label">Lưu PNG</span>' +
        "  </button>" +
        // Host permission toggle
        '  <button type="button" class="sunny-ann-btn sunny-ann-perm-btn" data-ann-action="toggle-permission" data-ann-host-only title="Bật / tắt quyền vẽ cho người xem">' +
        '    <i class="fa-solid fa-user-lock" aria-hidden="true"></i>' +
        '    <span class="sunny-ann-btn-label" data-ann-perm-label>Cho phép HV</span>' +
        "  </button>" +
        "</div>" +
        '<div class="sunny-ann-tail">' +
        '  <button type="button" class="sunny-ann-mini-btn" data-ann-action="collapse" title="Thu gọn / Mở rộng thanh công cụ">' +
        '    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>' +
        "  </button>" +
        '  <button type="button" class="sunny-ann-mini-btn is-close" data-ann-action="close" title="Đóng chế độ chú thích">' +
        '    <i class="fa-solid fa-xmark" aria-hidden="true"></i>' +
        "  </button>" +
        "</div>";

      this.el = root;
      this.hostContainer.appendChild(root);
      this._bindEvents();
      this.syncUI();
    }

    _bindEvents() {
      // Tool selection
      this.el.addEventListener("click", (e) => {
        const toolBtn = e.target.closest("[data-ann-tool]");
        if (toolBtn) {
          const tool = toolBtn.getAttribute("data-ann-tool");
          this.closePopovers();
          if (this.cb.onSelectTool) this.cb.onSelectTool(tool);
          return;
        }

        const stampBtn = e.target.closest("[data-ann-stamp]");
        if (stampBtn) {
          const stampType = stampBtn.getAttribute("data-ann-stamp");
          this.closePopovers();
          if (this.cb.onSelectStamp) this.cb.onSelectStamp(stampType);
          return;
        }

        const colorBtn = e.target.closest("[data-ann-color]");
        if (colorBtn) {
          const color = colorBtn.getAttribute("data-ann-color");
          if (this.cb.onSelectColor) this.cb.onSelectColor(color);
          return;
        }

        const widthBtn = e.target.closest("[data-ann-width]");
        if (widthBtn) {
          const width = Number(widthBtn.getAttribute("data-ann-width"));
          if (this.cb.onSelectWidth) this.cb.onSelectWidth(width);
          return;
        }

        const clearBtn = e.target.closest("[data-ann-clear]");
        if (clearBtn) {
          const scope = clearBtn.getAttribute("data-ann-clear");
          this.closePopovers();
          if (this.cb.onClear) this.cb.onClear(scope);
          return;
        }

        const popBtn = e.target.closest("[data-ann-popover]");
        if (popBtn) {
          e.stopPropagation();
          const name = popBtn.getAttribute("data-ann-popover");
          this._togglePopover(name);
          return;
        }

        const actionBtn = e.target.closest("[data-ann-action]");
        if (actionBtn) {
          const action = actionBtn.getAttribute("data-ann-action");
          this.closePopovers();
          if (action === "undo" && this.cb.onUndo) this.cb.onUndo();
          if (action === "redo" && this.cb.onRedo) this.cb.onRedo();
          if (action === "save" && this.cb.onSavePng) this.cb.onSavePng();
          if (action === "toggle-permission" && this.cb.onTogglePermission) {
            this.cb.onTogglePermission();
          }
          if (action === "collapse") {
            this.collapsed = !this.collapsed;
            this.syncUI();
          }
          if (action === "close" && this.cb.onClose) this.cb.onClose();
        }
      });

      // Drag handle
      const dragHandle = this.el.querySelector("[data-ann-drag]");
      if (dragHandle) {
        dragHandle.addEventListener("pointerdown", (e) => {
          e.preventDefault();
          e.stopPropagation();
          this.closePopovers();
          const rect = this.el.getBoundingClientRect();
          const hostRect = this.hostContainer.getBoundingClientRect();
          this._dragging = true;
          this._dragOffsetX = e.clientX - rect.left;
          this._dragOffsetY = e.clientY - rect.top;
          this._hasCustomPosition = true;
          this.el.style.left = rect.left - hostRect.left + "px";
          this.el.style.top = rect.top - hostRect.top + "px";
          this.el.style.transform = "none";
          dragHandle.setPointerCapture(e.pointerId);
        });

        dragHandle.addEventListener("pointermove", (e) => {
          if (!this._dragging) return;
          const hostRect = this.hostContainer.getBoundingClientRect();
          const tbRect = this.el.getBoundingClientRect();
          let nextX = e.clientX - hostRect.left - this._dragOffsetX;
          let nextY = e.clientY - hostRect.top - this._dragOffsetY;
          nextX = Math.max(8, Math.min(hostRect.width - tbRect.width - 8, nextX));
          nextY = Math.max(8, Math.min(hostRect.height - tbRect.height - 8, nextY));
          this.el.style.left = nextX + "px";
          this.el.style.top = nextY + "px";
        });

        const endDrag = (e) => {
          if (!this._dragging) return;
          this._dragging = false;
          try {
            dragHandle.releasePointerCapture(e.pointerId);
          } catch (err) {
            /* ignore */
          }
        };
        dragHandle.addEventListener("pointerup", endDrag);
        dragHandle.addEventListener("pointercancel", endDrag);
      }

      document.addEventListener("pointerdown", this._onDocPointerDown);
    }

    _handleOutsideClick(e) {
      if (!this.openPopover || !this.el) return;
      if (!this.el.contains(e.target)) {
        this.closePopovers();
      }
    }

    _togglePopover(name) {
      if (this.openPopover === name) {
        this.closePopovers();
        return;
      }
      this.openPopover = name;
      this._renderPopovers();
    }

    closePopovers() {
      this.openPopover = null;
      this._renderPopovers();
    }

    _renderPopovers() {
      this.el.querySelectorAll("[data-ann-panel]").forEach((panel) => {
        const key = panel.getAttribute("data-ann-panel");
        panel.hidden = key !== this.openPopover;
      });
    }

    syncUI() {
      if (!this.el) return;
      const visible = Boolean(this.store.toolbarOpen && this.store.canAnnotate());
      this.el.hidden = !visible;
      if (!visible) {
        this.closePopovers();
        return;
      }

      this.el.classList.toggle("is-collapsed", this.collapsed);
      const collapseIcon = this.el.querySelector('[data-ann-action="collapse"] i');
      if (collapseIcon) {
        collapseIcon.className = this.collapsed
          ? "fa-solid fa-chevron-right"
          : "fa-solid fa-chevron-left";
      }

      const activeTool = this.store.activeTool;
      const isShapeTool = ["line", "arrow", "rect", "ellipse"].includes(activeTool);

      this.el.querySelectorAll("[data-ann-tool]").forEach((btn) => {
        const t = btn.getAttribute("data-ann-tool");
        btn.classList.toggle("is-active", t === activeTool);
      });

      const shapesTrigger = this.el.querySelector('[data-ann-popover="shapes"]');
      if (shapesTrigger) shapesTrigger.classList.toggle("is-active", isShapeTool);

      const stampsTrigger = this.el.querySelector('[data-ann-popover="stamps"]');
      if (stampsTrigger) stampsTrigger.classList.toggle("is-active", activeTool === "stamp");

      // Color swatch & active color/width
      const swatch = this.el.querySelector("[data-ann-current-color]");
      if (swatch) swatch.style.background = this.store.color;

      this.el.querySelectorAll("[data-ann-color]").forEach((btn) => {
        btn.classList.toggle(
          "is-active",
          btn.getAttribute("data-ann-color") === this.store.color
        );
      });

      this.el.querySelectorAll("[data-ann-width]").forEach((btn) => {
        btn.classList.toggle(
          "is-active",
          Number(btn.getAttribute("data-ann-width")) === Number(this.store.strokeWidth)
        );
      });

      this.el.querySelectorAll("[data-ann-stamp]").forEach((btn) => {
        btn.classList.toggle(
          "is-active",
          btn.getAttribute("data-ann-stamp") === this.store.stampType
        );
      });

      // Undo / Redo disabled state
      const undoBtn = this.el.querySelector('[data-ann-action="undo"]');
      const redoBtn = this.el.querySelector('[data-ann-action="redo"]');
      if (undoBtn) undoBtn.disabled = !this.store.canUndo();
      if (redoBtn) redoBtn.disabled = !this.store.canRedo();

      // Host-only controls
      const isPriv = this.store.isPrivileged();
      this.el.querySelectorAll("[data-ann-host-only]").forEach((node) => {
        node.hidden = !isPriv;
      });

      // Permission toggle button state
      const permBtn = this.el.querySelector('[data-ann-action="toggle-permission"]');
      const permLabel = this.el.querySelector("[data-ann-perm-label]");
      if (permBtn && isPriv) {
        const allowed = Boolean(this.store.allowViewerAnnotation);
        permBtn.classList.toggle("is-perm-on", allowed);
        permBtn.classList.toggle("is-perm-off", !allowed);
        const icon = permBtn.querySelector("i");
        if (icon) {
          icon.className = allowed ? "fa-solid fa-users" : "fa-solid fa-user-lock";
        }
        if (permLabel) {
          permLabel.textContent = allowed ? "HV: Bật" : "HV: Khóa";
        }
        permBtn.title = allowed
          ? "Người xem đang được phép vẽ — bấm để tắt quyền"
          : "Người xem đang bị khóa vẽ — bấm để cho phép";
      }
    }

    resetPosition() {
      this._hasCustomPosition = false;
      if (this.el) {
        this.el.style.left = "";
        this.el.style.top = "";
        this.el.style.transform = "";
      }
    }

    destroy() {
      document.removeEventListener("pointerdown", this._onDocPointerDown);
      if (this.el && this.el.parentNode) {
        this.el.parentNode.removeChild(this.el);
      }
      this.el = null;
    }
  }

  global.SunnyAnnotationToolbar = {
    AnnotationToolbar,
    COLORS,
    WIDTHS,
    SHAPES,
    STAMPS,
  };
})(window);
