/**
 * Sunny Live Classroom Annotation — Main Controller & Room Integration
 *
 * Orchestrates the transparent <canvas> overlay, Pointer Events drawing,
 * inline Text editor, ResizeObserver/HiDPI scaling, Jitsi DataChannel sync,
 * permission enforcement, screen-share lifecycle cleanup, and PNG export.
 */
(function (global) {
  "use strict";

  const Coords = global.SunnyAnnotationCoords;
  const StoreMod = global.SunnyAnnotationStore;
  const RendererMod = global.SunnyAnnotationRenderer;
  const SyncMod = global.SunnyAnnotationSync;
  const ToolbarMod = global.SunnyAnnotationToolbar;

  class SunnyAnnotationController {
    constructor(options) {
      const opts = options || {};
      this.videoWrap = opts.videoWrap || document.querySelector(".meeting-video-wrap");
      this.toggleBtn = opts.toggleBtn || document.getElementById("ctrlAnnotateBtn");
      this.notify = typeof opts.notify === "function" ? opts.notify : () => {};
      this.cfg = opts.cfg || global.classroomRoomConfig || {};

      this.jitsiApi = null;
      this.shareActive = false;
      this.localSharing = false;
      this.remoteSharing = false;
      this.currentShareKey = "";
      this.contentAspect = 16 / 9;
      this.contentRect = { x: 0, y: 0, width: 1, height: 1, aspect: 16 / 9 };

      this.privilegedAuthorIds = new Set();
      this._activePointerId = null;
      this._activeDraft = null;
      this._erasingPointer = false;
      this._textEditorEl = null;
      this._textDraftNorm = null;
      this._aspectProbeTimers = [];
      this._syncRequestTimer = null;

      const initialSelfId =
        String(this.cfg.userId || "") ||
        "u-" + Math.random().toString(36).slice(2, 10);
      const initialSelfName = String(
        this.cfg.jitsiDisplayName || this.cfg.userName || "Người dùng"
      ).trim();

      this.store = new StoreMod.AnnotationStore({
        selfId: initialSelfId,
        selfName: initialSelfName,
        isHost: Boolean(this.cfg.isModerator),
        isSharer: false,
        allowViewerAnnotation: true,
      });

      if (this.store.isHost) {
        this.privilegedAuthorIds.add(this.store.selfId);
      }

      this._mountOverlayDom();
      this.renderer = new RendererMod.AnnotationRenderer(this.canvas, this.store);
      this.sync = new SyncMod.AnnotationSyncAdapter({
        getSelfId: () => this.store.selfId,
        onMessage: (msg) => this._handleRemoteMessage(msg),
      });

      this.toolbar = new ToolbarMod.AnnotationToolbar(this.videoWrap, this.store, {
        onSelectTool: (tool) => this._onSelectTool(tool),
        onSelectStamp: (stampType) => {
          this.store.setStampType(stampType);
          this.store.setTool("stamp");
        },
        onSelectColor: (color) => this.store.setColor(color),
        onSelectWidth: (w) => this.store.setStrokeWidth(w),
        onUndo: () => this.undo(),
        onRedo: () => this.redo(),
        onClear: (scope) => this.clear(scope),
        onSavePng: () => this.exportPng(),
        onTogglePermission: () => this.toggleViewerPermission(),
        onClose: () => this.store.setToolbarOpen(false),
      });

      this.store.subscribe((reason) => this._onStoreChange(reason));
      this._bindCanvasEvents();
      this._bindToggleButton();
      this._bindResizeAndKeyboard();
      this._syncOverlayVisibility();
    }

    _mountOverlayDom() {
      this.layer = document.createElement("div");
      this.layer.className = "sunny-ann-layer";
      this.layer.id = "sunnyAnnotationLayer";
      this.layer.hidden = true;

      this.canvas = document.createElement("canvas");
      this.canvas.className = "sunny-ann-canvas";
      this.layer.appendChild(this.canvas);

      if (this.videoWrap) {
        const jitsiEl = this.videoWrap.querySelector("#jitsiContainer");
        if (jitsiEl && jitsiEl.nextSibling) {
          this.videoWrap.insertBefore(this.layer, jitsiEl.nextSibling);
        } else {
          this.videoWrap.appendChild(this.layer);
        }
      }
    }

    attachJitsiApi(api) {
      this.jitsiApi = api || null;
      this.sync.attachJitsiApi(this.jitsiApi);
    }

    detachJitsiApi() {
      this.sync.detachJitsiApi();
      this.jitsiApi = null;
    }

    setParticipantIdentity(jitsiParticipantId, displayName) {
      const nextId = String(jitsiParticipantId || this.store.selfId);
      const nextName = String(displayName || this.store.selfName);
      this.store.setIdentity(nextId, nextName);
      if (this.store.isPrivileged()) {
        this.privilegedAuthorIds.add(nextId);
      }
      // Late joiner: if remote screen share is already active when we join, request sync
      if (this.shareActive && !this.localSharing) {
        this._scheduleSyncRequest(600);
      }
    }

    /**
     * Called by classroom-room.js whenever screen sharing starts, stops, or
     * changes sharer (or when switching breakout rooms).
     */
    onScreenShareStateChange(state) {
      const s = state || {};
      const localSharing = Boolean(s.localSharing);
      const sharerIds = Array.isArray(s.sharerIds)
        ? s.sharerIds.map(String).filter(Boolean)
        : [];
      const remoteSharing = Boolean(s.remoteSharing) || sharerIds.length > 0;
      const active = localSharing || remoteSharing;
      const nextShareKey = active
        ? localSharing
          ? "local:" + this.store.selfId
          : "remote:" + (sharerIds.slice().sort().join(",") || "unknown")
        : "";

      const wasActive = this.shareActive;
      const shareChanged = wasActive && active && nextShareKey !== this.currentShareKey;

      this.localSharing = localSharing;
      this.remoteSharing = remoteSharing;
      this.shareActive = active;
      this.currentShareKey = nextShareKey;

      this.store.setRoles({
        isHost: Boolean(this.cfg.isModerator),
        isSharer: localSharing,
      });

      if (this.store.isPrivileged()) {
        this.privilegedAuthorIds.add(this.store.selfId);
      }
      sharerIds.forEach((id) => this.privilegedAuthorIds.add(id));

      if (!active || shareChanged) {
        this._clearAspectProbeTimers();
        this._cancelTextEditor();
        this._activeDraft = null;
        this._activePointerId = null;
        this.store.resetAll();
        this.toolbar.resetPosition();
      }

      if (active && (!wasActive || shareChanged)) {
        // Default aspect ratio heuristic before screenshot probe resolves
        if (localSharing && window.screen && window.screen.width > 0 && window.screen.height > 0) {
          this.contentAspect = window.screen.width / window.screen.height;
        } else {
          this.contentAspect = 16 / 9;
        }
        this._updateCanvasGeometry();
        this._probeVideoAspect();

        if (this.store.isPrivileged()) {
          // Broadcast initial share metadata & permission state
          window.setTimeout(() => {
            if (!this.shareActive) return;
            this.sync.send("ANNOTATION_SHARE_META", {
              aspectRatio: this.contentAspect,
              allowViewerAnnotation: this.store.allowViewerAnnotation,
              privilegedIds: Array.from(this.privilegedAuthorIds),
            });
          }, 500);
        } else {
          // Viewer / late joiner requests full state
          this._scheduleSyncRequest(450);
        }
      }

      this._syncOverlayVisibility();
    }

    resetForRoomSwitch() {
      this._clearAspectProbeTimers();
      this._cancelTextEditor();
      this.shareActive = false;
      this.localSharing = false;
      this.remoteSharing = false;
      this.currentShareKey = "";
      this.store.resetAll();
      this._syncOverlayVisibility();
    }

    _scheduleSyncRequest(delayMs) {
      if (this._syncRequestTimer) window.clearTimeout(this._syncRequestTimer);
      this._syncRequestTimer = window.setTimeout(() => {
        this._syncRequestTimer = null;
        if (!this.shareActive) return;
        this.sync.send("ANNOTATION_SYNC_REQUEST", {
          requesterId: this.store.selfId,
        });
      }, delayMs || 400);
    }

    _clearAspectProbeTimers() {
      this._aspectProbeTimers.forEach((t) => window.clearTimeout(t));
      this._aspectProbeTimers = [];
    }

    _probeVideoAspect() {
      this._clearAspectProbeTimers();
      const attempt = async () => {
        if (!this.shareActive) return;
        // 1. Check direct <video> if accessible (same-origin / local stream)
        const directVideo = this._findAccessibleVideo();
        if (directVideo && directVideo.videoWidth > 0 && directVideo.videoHeight > 0) {
          this._applyContentAspect(directVideo.videoWidth / directVideo.videoHeight, true);
          return;
        }
        // 2. Probe via Jitsi captureLargeVideoScreenshot()
        if (this.jitsiApi && typeof this.jitsiApi.captureLargeVideoScreenshot === "function") {
          try {
            const res = await this.jitsiApi.captureLargeVideoScreenshot();
            const dataUrl = res && res.dataURL ? res.dataURL : null;
            if (dataUrl) {
              const dims = await new Promise((resolve) => {
                const img = new Image();
                img.onload = () => resolve({ w: img.naturalWidth, h: img.naturalHeight });
                img.onerror = () => resolve(null);
                img.src = dataUrl;
              });
              if (dims && dims.w > 0 && dims.h > 0) {
                this._applyContentAspect(dims.w / dims.h, this.localSharing);
              }
            }
          } catch (e) {
            /* ignore if Jitsi large video not ready yet */
          }
        }
      };

      this._aspectProbeTimers.push(window.setTimeout(attempt, 900));
      this._aspectProbeTimers.push(window.setTimeout(attempt, 2600));
    }

    _applyContentAspect(aspect, shouldBroadcast) {
      if (!Number.isFinite(aspect) || aspect <= 0.1 || aspect >= 10) return;
      if (Math.abs(this.contentAspect - aspect) < 0.01) return;
      this.contentAspect = aspect;
      this._updateCanvasGeometry();
      if (shouldBroadcast && this.shareActive) {
        this.sync.send("ANNOTATION_SHARE_META", {
          aspectRatio: this.contentAspect,
          allowViewerAnnotation: this.store.allowViewerAnnotation,
          privilegedIds: Array.from(this.privilegedAuthorIds),
        });
      }
    }

    _findAccessibleVideo() {
      if (!this.videoWrap) return null;
      const videos = this.videoWrap.querySelectorAll("video");
      for (let i = 0; i < videos.length; i++) {
        if (videos[i].videoWidth > 0 && videos[i].videoHeight > 0) {
          return videos[i];
        }
      }
      return null;
    }

    _updateCanvasGeometry() {
      if (!this.videoWrap || !this.renderer) return;
      const rect = this.videoWrap.getBoundingClientRect();
      const w = Math.max(1, rect.width);
      const h = Math.max(1, rect.height);
      const directVideo = this._findAccessibleVideo();
      const aspect = Coords.resolveVideoAspect(directVideo, this.contentAspect);
      this.contentRect = Coords.computeContentRect(w, h, aspect);
      this.renderer.resize(w, h, this.contentRect);
    }

    _syncOverlayVisibility() {
      const canShowLayer = Boolean(this.shareActive);
      if (this.layer) {
        this.layer.hidden = !canShowLayer;
      }

      const canUserAnnotate = Boolean(this.shareActive && this.store.canAnnotate());
      if (this.toggleBtn) {
        this.toggleBtn.hidden = !canUserAnnotate;
        this.toggleBtn.classList.toggle(
          "is-active",
          Boolean(canUserAnnotate && this.store.toolbarOpen)
        );
        this.toggleBtn.setAttribute(
          "aria-pressed",
          canUserAnnotate && this.store.toolbarOpen ? "true" : "false"
        );
      }

      const interactive = Boolean(
        canUserAnnotate &&
          this.store.toolbarOpen &&
          this.store.activeTool !== "mouse"
      );

      if (this.canvas) {
        this.canvas.classList.toggle("is-interactive", interactive);
        this.canvas.classList.toggle("cursor-text", interactive && this.store.activeTool === "text");
        this.canvas.classList.toggle("cursor-eraser", interactive && this.store.activeTool === "eraser");
        this.canvas.classList.toggle("cursor-spotlight", interactive && this.store.activeTool === "spotlight");
      }

      this.toolbar.syncUI();
      if (canShowLayer) {
        this._updateCanvasGeometry();
        this.renderer.scheduleRender();
      }
    }

    _onStoreChange(reason) {
      if (reason === "permission" && !this.store.canAnnotate()) {
        this._cancelTextEditor();
        this._activeDraft = null;
      }
      this._syncOverlayVisibility();
      this.renderer.scheduleRender();
    }

    _onSelectTool(tool) {
      if (this.store.activeTool === "spotlight" && tool !== "spotlight") {
        this.store.clearSpotlight(this.store.selfId);
        this.sync.send("ANNOTATION_SPOTLIGHT_CLEAR", { authorId: this.store.selfId });
      }
      this._commitTextEditorIfOpen();
      this.store.setTool(tool);
    }

    _bindToggleButton() {
      if (!this.toggleBtn) return;
      this.toggleBtn.addEventListener("click", () => {
        if (!this.shareActive) return;
        if (!this.store.canAnnotate()) {
          this.notify("Giáo viên đang tắt quyền vẽ của người xem.", "info");
          return;
        }
        this.store.setToolbarOpen(!this.store.toolbarOpen);
      });
    }

    _bindResizeAndKeyboard() {
      if (typeof ResizeObserver !== "undefined" && this.videoWrap) {
        this._resizeObserver = new ResizeObserver(() => {
          this._updateCanvasGeometry();
        });
        this._resizeObserver.observe(this.videoWrap);
      }

      this._onWindowResize = () => this._updateCanvasGeometry();
      window.addEventListener("resize", this._onWindowResize);
      document.addEventListener("fullscreenchange", this._onWindowResize);

      this._onKeyDown = (e) => {
        if (!this.shareActive || !this.store.toolbarOpen || !this.store.canAnnotate()) {
          return;
        }
        const tag = (e.target && e.target.tagName) || "";
        const isTyping =
          tag === "INPUT" || tag === "TEXTAREA" || (e.target && e.target.isContentEditable);

        if (e.key === "Escape") {
          if (this._textEditorEl) {
            this._cancelTextEditor();
            return;
          }
          if (this.store.activeTool !== "mouse") {
            this._onSelectTool("mouse");
          }
          return;
        }

        if (isTyping) return;

        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "z") {
          e.preventDefault();
          if (e.shiftKey) this.redo();
          else this.undo();
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "y") {
          e.preventDefault();
          this.redo();
        }
      };
      document.addEventListener("keydown", this._onKeyDown);
    }

    _bindCanvasEvents() {
      const c = this.canvas;
      if (!c) return;

      c.addEventListener("pointerdown", (e) => {
        if (!this.shareActive || !this.store.canAnnotate() || !this.store.toolbarOpen) return;
        const tool = this.store.activeTool;
        if (tool === "mouse") return;
        if (e.button !== undefined && e.button !== 0 && e.pointerType === "mouse") return;

        e.preventDefault();
        this.toolbar.closePopovers();
        this._commitTextEditorIfOpen();

        const containerRect = this.layer.getBoundingClientRect();
        const norm = Coords.clientToNormalized(
          e.clientX,
          e.clientY,
          containerRect,
          this.contentRect,
          true
        );

        if (tool === "text") {
          this._openTextEditor(norm, e.clientX - containerRect.left, e.clientY - containerRect.top);
          return;
        }

        if (tool === "stamp") {
          const item = StoreMod.createAnnotationItem({
            tool: "stamp",
            stampType: this.store.stampType,
            authorId: this.store.selfId,
            authorName: this.store.selfName,
            color: this.store.color,
            strokeWidth: this.store.strokeWidth,
            start: norm,
          });
          this.store.addItem(item, { recordHistory: true });
          this.sync.send("ANNOTATION_ADD", { item });
          return;
        }

        if (tool === "eraser") {
          this._erasingPointer = true;
          this._activePointerId = e.pointerId;
          try {
            c.setPointerCapture(e.pointerId);
          } catch (err) {
            /* ignore */
          }
          this._eraseAtClientPoint(e.clientX, e.clientY, containerRect);
          return;
        }

        if (tool === "spotlight") {
          this._emitSpotlight(norm);
          return;
        }

        // Freehand (pen, highlighter, vanish) or Shapes (line, arrow, rect, ellipse)
        const isFreehand = tool === "pen" || tool === "highlighter" || tool === "vanish";
        const draft = StoreMod.createAnnotationItem({
          tool,
          authorId: this.store.selfId,
          authorName: this.store.selfName,
          color: this.store.color,
          strokeWidth: this.store.strokeWidth,
          opacity: tool === "highlighter" ? 0.36 : 1,
          points: isFreehand ? [norm] : null,
          start: isFreehand ? null : norm,
          end: isFreehand ? null : norm,
          isTemporary: tool === "vanish",
        });

        this._activeDraft = draft;
        this._activePointerId = e.pointerId;
        try {
          c.setPointerCapture(e.pointerId);
        } catch (err) {
          /* ignore */
        }

        this.store.upsertLiveItem(draft);
        this.sync.sendThrottledUpdate(draft);
      });

      c.addEventListener("pointermove", (e) => {
        if (!this.shareActive || !this.store.canAnnotate() || !this.store.toolbarOpen) return;
        const tool = this.store.activeTool;
        const containerRect = this.layer.getBoundingClientRect();

        if (tool === "spotlight") {
          const norm = Coords.clientToNormalized(
            e.clientX,
            e.clientY,
            containerRect,
            this.contentRect,
            true
          );
          this._emitSpotlight(norm);
          return;
        }

        if (this._erasingPointer && e.pointerId === this._activePointerId) {
          this._eraseAtClientPoint(e.clientX, e.clientY, containerRect);
          return;
        }

        if (!this._activeDraft || e.pointerId !== this._activePointerId) return;

        const norm = Coords.clientToNormalized(
          e.clientX,
          e.clientY,
          containerRect,
          this.contentRect,
          true
        );

        if (Array.isArray(this._activeDraft.points)) {
          const last = this._activeDraft.points[this._activeDraft.points.length - 1];
          if (!Coords.shouldKeepPoint(last, norm)) return;
          this._activeDraft.points.push(norm);
        } else {
          this._activeDraft.end = norm;
        }

        this.store.upsertLiveItem(this._activeDraft);
        this.sync.sendThrottledUpdate(this._activeDraft);
      });

      const finishPointer = (e) => {
        if (this._erasingPointer && e.pointerId === this._activePointerId) {
          this._erasingPointer = false;
          this._activePointerId = null;
          try {
            c.releasePointerCapture(e.pointerId);
          } catch (err) {
            /* ignore */
          }
          return;
        }

        if (!this._activeDraft || e.pointerId !== this._activePointerId) return;
        const draft = this._activeDraft;
        this._activeDraft = null;
        this._activePointerId = null;

        try {
          c.releasePointerCapture(e.pointerId);
        } catch (err) {
          /* ignore */
        }

        // Ignore accidental zero-size shape clicks
        const isShape = ["line", "arrow", "rect", "ellipse"].includes(draft.tool);
        if (isShape && draft.start && draft.end) {
          const moved = Math.hypot(draft.end.x - draft.start.x, draft.end.y - draft.start.y);
          if (moved < 0.004) {
            this.store.liveItems.delete(draft.id);
            this.renderer.scheduleRender();
            return;
          }
        }

        this.sync.flushPendingUpdates();
        const committed = this.store.addItem(draft, {
          recordHistory: !draft.isTemporary,
        });
        this.sync.send("ANNOTATION_ADD", { item: committed });
      };

      c.addEventListener("pointerup", finishPointer);
      c.addEventListener("pointercancel", finishPointer);
      c.addEventListener("pointerleave", () => {
        if (this.store.activeTool === "spotlight") {
          this.store.clearSpotlight(this.store.selfId);
          this.sync.send("ANNOTATION_SPOTLIGHT_CLEAR", { authorId: this.store.selfId });
        }
      });
    }

    _emitSpotlight(norm) {
      const spItem = StoreMod.createAnnotationItem({
        id: "spotlight-" + this.store.selfId,
        tool: "spotlight",
        authorId: this.store.selfId,
        authorName: this.store.selfName,
        color: this.store.color,
        start: norm,
        isTemporary: true,
      });
      this.store.upsertLiveItem(spItem);
      this.sync.sendThrottledUpdate(spItem);
    }

    _eraseAtClientPoint(clientX, clientY, containerRect) {
      const px = clientX - containerRect.left;
      const py = clientY - containerRect.top;
      // Iterate top-most first
      for (let i = this.store.items.length - 1; i >= 0; i--) {
        const item = this.store.items[i];
        if (!this.store.canDeleteItem(item)) continue;
        if (Coords.hitTestAnnotation(item, px, py, this.contentRect, 12)) {
          this.store.removeItem(item.id);
          this.sync.send("ANNOTATION_REMOVE", { id: item.id });
          break;
        }
      }
    }

    _openTextEditor(normPt, localX, localY) {
      this._cancelTextEditor();
      const input = document.createElement("textarea");
      input.className = "sunny-ann-text-editor";
      input.rows = 1;
      input.placeholder = "Nhập chữ... (Enter để lưu)";
      const fontSize = Math.max(
        15,
        Math.round(Coords.scaleStrokeWidth(this.store.strokeWidth, this.contentRect) * 4.6)
      );
      input.style.fontSize = fontSize + "px";
      input.style.color = this.store.color;
      input.style.left = Math.max(8, Math.min(this.renderer.cssWidth - 150, localX)) + "px";
      input.style.top = Math.max(8, Math.min(this.renderer.cssHeight - 48, localY)) + "px";

      this._textEditorEl = input;
      this._textDraftNorm = normPt;
      this.layer.appendChild(input);

      const autoResize = () => {
        input.style.height = "auto";
        input.style.height = Math.max(32, input.scrollHeight) + "px";
      };

      input.addEventListener("input", autoResize);
      input.addEventListener("keydown", (e) => {
        if (e.key === "Enter" && !e.shiftKey) {
          e.preventDefault();
          this._commitTextEditorIfOpen();
        } else if (e.key === "Escape") {
          e.preventDefault();
          this._cancelTextEditor();
        }
      });
      input.addEventListener("blur", () => {
        // Defer slightly so click events settle cleanly
        window.setTimeout(() => this._commitTextEditorIfOpen(), 20);
      });

      window.requestAnimationFrame(() => {
        input.focus();
      });
    }

    _commitTextEditorIfOpen() {
      if (!this._textEditorEl) return;
      const el = this._textEditorEl;
      const norm = this._textDraftNorm;
      this._textEditorEl = null;
      this._textDraftNorm = null;

      const text = String(el.value || "").trim();
      if (el.parentNode) el.parentNode.removeChild(el);

      if (text && norm) {
        const item = StoreMod.createAnnotationItem({
          tool: "text",
          authorId: this.store.selfId,
          authorName: this.store.selfName,
          color: this.store.color,
          strokeWidth: this.store.strokeWidth,
          start: norm,
          text,
        });
        this.store.addItem(item, { recordHistory: true });
        this.sync.send("ANNOTATION_ADD", { item });
      }
    }

    _cancelTextEditor() {
      if (this._textEditorEl && this._textEditorEl.parentNode) {
        this._textEditorEl.parentNode.removeChild(this._textEditorEl);
      }
      this._textEditorEl = null;
      this._textDraftNorm = null;
    }

    undo() {
      const removed = this.store.undoSelf();
      if (removed) {
        this.sync.send("ANNOTATION_UNDO", { id: removed.id, authorId: this.store.selfId });
      }
    }

    redo() {
      const restored = this.store.redoSelf();
      if (restored) {
        this.sync.send("ANNOTATION_ADD", { item: restored });
      }
    }

    clear(scope) {
      const mode = scope || "mine";
      if ((mode === "viewers" || mode === "all") && !this.store.isPrivileged()) {
        return;
      }
      const privIds = Array.from(this.privilegedAuthorIds);
      this.store.clear(mode, this.store.selfId, privIds);
      this.sync.send("ANNOTATION_CLEAR", {
        scope: mode,
        actorId: this.store.selfId,
        privilegedIds: privIds,
      });
    }

    toggleViewerPermission() {
      if (!this.store.isPrivileged()) return;
      const next = !this.store.allowViewerAnnotation;
      this.store.setAllowViewerAnnotation(next);
      this.sync.send("ANNOTATION_PERMISSION_CHANGE", {
        allowViewerAnnotation: next,
        privilegedIds: Array.from(this.privilegedAuthorIds),
      });
      this.notify(
        next
          ? "Đã bật quyền vẽ chú thích cho học viên."
          : "Đã tắt quyền vẽ chú thích của học viên.",
        "info"
      );
    }

    async exportPng() {
      try {
        let bgDataUrl = null;
        if (this.jitsiApi && typeof this.jitsiApi.captureLargeVideoScreenshot === "function") {
          try {
            const res = await this.jitsiApi.captureLargeVideoScreenshot();
            if (res && res.dataURL) bgDataUrl = res.dataURL;
          } catch (e) {
            /* fallback to videoEl or dark bg */
          }
        }
        const videoEl = this._findAccessibleVideo();
        const pngDataUrl = await this.renderer.exportCompositePng({
          backgroundDataUrl: bgDataUrl,
          videoEl,
        });
        const now = new Date();
        const pad = (n) => String(n).padStart(2, "0");
        const filename =
          "sunny-annotate-" +
          now.getFullYear() +
          pad(now.getMonth() + 1) +
          pad(now.getDate()) +
          "-" +
          pad(now.getHours()) +
          pad(now.getMinutes()) +
          pad(now.getSeconds()) +
          ".png";

        const a = document.createElement("a");
        a.href = pngDataUrl;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        this.notify("Đã lưu ảnh chú thích (" + filename + ").", "success");
      } catch (err) {
        console.error("[SunnyAnnotation] Export PNG failed", err);
        this.notify("Không xuất được ảnh PNG lúc này.", "error");
      }
    }

    _handleRemoteMessage(msg) {
      if (!msg || !msg.type) return;
      const p = msg.payload || {};

      switch (msg.type) {
        case "ANNOTATION_UPDATE":
          if (p.item) {
            if (!this._acceptRemoteAuthor(p.item.authorId)) return;
            this.store.upsertLiveItem(p.item);
          }
          break;

        case "ANNOTATION_ADD":
          if (p.item) {
            if (!this._acceptRemoteAuthor(p.item.authorId)) return;
            this.store.addItem(p.item, { recordHistory: false });
          }
          break;

        case "ANNOTATION_REMOVE":
        case "ANNOTATION_UNDO":
          if (p.id) {
            this.store.removeItem(p.id);
          }
          break;

        case "ANNOTATION_SPOTLIGHT_CLEAR":
          if (p.authorId) {
            this.store.clearSpotlight(p.authorId);
          }
          break;

        case "ANNOTATION_CLEAR":
          if (Array.isArray(p.privilegedIds)) {
            p.privilegedIds.forEach((id) => this.privilegedAuthorIds.add(String(id)));
          }
          this.store.clear(
            p.scope || "mine",
            p.actorId || msg.senderId,
            Array.from(this.privilegedAuthorIds)
          );
          break;

        case "ANNOTATION_PERMISSION_CHANGE":
          if (Array.isArray(p.privilegedIds)) {
            p.privilegedIds.forEach((id) => this.privilegedAuthorIds.add(String(id)));
          }
          if (typeof p.allowViewerAnnotation === "boolean") {
            const changed = this.store.setAllowViewerAnnotation(p.allowViewerAnnotation);
            if (changed && !this.store.isPrivileged()) {
              this.notify(
                p.allowViewerAnnotation
                  ? "Giáo viên đã cho phép bạn vẽ chú thích trên màn hình."
                  : "Giáo viên đã tắt quyền vẽ chú thích của người xem.",
                "info"
              );
            }
          }
          break;

        case "ANNOTATION_SHARE_META":
          if (Array.isArray(p.privilegedIds)) {
            p.privilegedIds.forEach((id) => this.privilegedAuthorIds.add(String(id)));
          }
          if (typeof p.aspectRatio === "number") {
            this._applyContentAspect(p.aspectRatio, false);
          }
          if (typeof p.allowViewerAnnotation === "boolean" && !this.store.isPrivileged()) {
            this.store.setAllowViewerAnnotation(p.allowViewerAnnotation);
          }
          break;

        case "ANNOTATION_SYNC_REQUEST":
          if (this.shareActive && this.store.isPrivileged()) {
            const snapshot = this.store.exportState();
            snapshot.aspectRatio = this.contentAspect;
            snapshot.privilegedIds = Array.from(this.privilegedAuthorIds);
            this.sync.send(
              "ANNOTATION_SYNC_STATE",
              snapshot,
              msg.senderParticipantId || ""
            );
          }
          break;

        case "ANNOTATION_SYNC_STATE":
          if (Array.isArray(p.privilegedIds)) {
            p.privilegedIds.forEach((id) => this.privilegedAuthorIds.add(String(id)));
          }
          if (typeof p.aspectRatio === "number") {
            this._applyContentAspect(p.aspectRatio, false);
          }
          this.store.importState(p);
          break;

        default:
          break;
      }
    }

    _acceptRemoteAuthor(authorId) {
      if (this.store.allowViewerAnnotation) return true;
      return this.privilegedAuthorIds.has(String(authorId || ""));
    }

    destroy() {
      this._clearAspectProbeTimers();
      if (this._syncRequestTimer) window.clearTimeout(this._syncRequestTimer);
      this._cancelTextEditor();
      this.detachJitsiApi();
      if (this._resizeObserver) this._resizeObserver.disconnect();
      window.removeEventListener("resize", this._onWindowResize);
      document.removeEventListener("fullscreenchange", this._onWindowResize);
      document.removeEventListener("keydown", this._onKeyDown);
      this.renderer.destroy();
      this.toolbar.destroy();
      if (this.layer && this.layer.parentNode) {
        this.layer.parentNode.removeChild(this.layer);
      }
    }
  }

  // Auto-bootstrap on the classroom room page and expose bridge for classroom-room.js
  const bridge = {
    controller: null,
    init(options) {
      if (this.controller) return this.controller;
      this.controller = new SunnyAnnotationController(options);
      return this.controller;
    },
    attachJitsiApi(api) {
      this.controller?.attachJitsiApi(api);
    },
    detachJitsiApi() {
      this.controller?.detachJitsiApi();
    },
    setParticipantIdentity(id, name) {
      this.controller?.setParticipantIdentity(id, name);
    },
    onScreenShareStateChange(state) {
      this.controller?.onScreenShareStateChange(state);
    },
    resetForRoomSwitch() {
      this.controller?.resetForRoomSwitch();
    },
    destroy() {
      this.controller?.destroy();
      this.controller = null;
    },
  };

  global.SunnyAnnotationController = SunnyAnnotationController;
  global.SunnyAnnotationBridge = bridge;
})(window);
