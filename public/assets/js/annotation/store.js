/**
 * Sunny Live Classroom Annotation — State Store & Undo/Redo Manager
 *
 * Manages committed annotations, in-progress remote/local strokes, temporary
 * vanishing/spotlight items, per-user Undo/Redo stacks, and viewer permissions.
 */
(function (global) {
  "use strict";

  const VANISH_DURATION_MS = 2600;
  const SPOTLIGHT_IDLE_MS = 4000;
  const AUTHOR_BADGE_TTL_MS = 2200;

  function generateId() {
    if (typeof crypto !== "undefined" && typeof crypto.randomUUID === "function") {
      return crypto.randomUUID();
    }
    return (
      "ann-" +
      Date.now().toString(36) +
      "-" +
      Math.random().toString(36).slice(2, 10) +
      Math.random().toString(36).slice(2, 6)
    );
  }

  /**
   * Create a normalized annotation object adhering to the shared schema.
   */
  function createAnnotationItem(fields) {
    const f = fields || {};
    const tool = String(f.tool || "pen");
    const isTemporary =
      typeof f.isTemporary === "boolean"
        ? f.isTemporary
        : tool === "vanish" || tool === "spotlight";

    return {
      id: String(f.id || generateId()),
      tool,
      authorId: String(f.authorId || ""),
      authorName: String(f.authorName || "Người dùng"),
      color: String(f.color || "#ef4444"),
      strokeWidth: Number(f.strokeWidth) || 4,
      opacity:
        typeof f.opacity === "number"
          ? f.opacity
          : tool === "highlighter"
            ? 0.36
            : 1,
      points: Array.isArray(f.points) ? f.points : null,
      start: f.start ? { x: Number(f.start.x), y: Number(f.start.y) } : null,
      end: f.end ? { x: Number(f.end.x), y: Number(f.end.y) } : null,
      text: typeof f.text === "string" ? f.text : "",
      stampType: typeof f.stampType === "string" ? f.stampType : "",
      createdAt: Number(f.createdAt) || Date.now(),
      updatedAt: Number(f.updatedAt) || Date.now(),
      isTemporary,
    };
  }

  class AnnotationStore {
    constructor(options) {
      const opts = options || {};
      this.selfId = String(opts.selfId || "");
      this.selfName = String(opts.selfName || "Người dùng");
      this.isHost = Boolean(opts.isHost);
      this.isSharer = Boolean(opts.isSharer);

      // Permission: Host/Sharer can toggle whether Viewers can annotate
      this.allowViewerAnnotation =
        typeof opts.allowViewerAnnotation === "boolean"
          ? opts.allowViewerAnnotation
          : true;

      // Active tool settings
      this.activeTool = "mouse"; // mouse | pen | highlighter | line | arrow | rect | ellipse | text | stamp | vanish | spotlight | eraser
      this.color = "#ef4444";
      this.strokeWidth = 4; // 2 (thin) | 4 (medium) | 8 (thick)
      this.stampType = "check"; // check | cross | star | question
      this.toolbarOpen = false;

      // Committed persistent annotations (ordered by creation)
      this.items = [];
      // Live in-progress items keyed by id
      this.liveItems = new Map();
      // Temporary vanishing strokes (fading out)
      this.vanishingItems = [];
      // Active remote/local spotlights keyed by authorId
      this.spotlights = new Map();
      // Recent author cursor/label badges keyed by authorId
      this.authorBadges = new Map();

      // Per-user Undo / Redo stacks (stores item snapshots for selfId)
      this.undoStack = [];
      this.redoStack = [];

      // Listeners
      this._listeners = new Set();
    }

    subscribe(fn) {
      if (typeof fn === "function") this._listeners.add(fn);
      return () => this._listeners.delete(fn);
    }

    emit(reason) {
      this._listeners.forEach((fn) => {
        try {
          fn(reason, this);
        } catch (e) {
          console.error("[SunnyAnnotationStore] listener error", e);
        }
      });
    }

    setIdentity(selfId, selfName) {
      if (selfId) this.selfId = String(selfId);
      if (selfName) this.selfName = String(selfName);
    }

    setRoles({ isHost, isSharer }) {
      if (typeof isHost === "boolean") this.isHost = isHost;
      if (typeof isSharer === "boolean") this.isSharer = isSharer;
      this.emit("roles");
    }

    isPrivileged() {
      return Boolean(this.isHost || this.isSharer);
    }

    canAnnotate() {
      return this.isPrivileged() || Boolean(this.allowViewerAnnotation);
    }

    canDeleteItem(item) {
      if (!item) return false;
      if (this.isPrivileged()) return true;
      return Boolean(this.allowViewerAnnotation) && String(item.authorId) === this.selfId;
    }

    setAllowViewerAnnotation(allowed) {
      const next = Boolean(allowed);
      if (this.allowViewerAnnotation === next) return false;
      this.allowViewerAnnotation = next;
      if (!this.canAnnotate()) {
        this.activeTool = "mouse";
        this.toolbarOpen = false;
      }
      this.emit("permission");
      return true;
    }

    setTool(tool) {
      if (tool !== "mouse" && !this.canAnnotate()) {
        return false;
      }
      this.activeTool = tool;
      this.emit("tool");
      return true;
    }

    setColor(color) {
      this.color = String(color || "#ef4444");
      this.emit("format");
    }

    setStrokeWidth(width) {
      this.strokeWidth = Math.max(1, Math.min(24, Number(width) || 4));
      this.emit("format");
    }

    setStampType(stampType) {
      this.stampType = String(stampType || "check");
      this.emit("format");
    }

    setToolbarOpen(open) {
      const next = Boolean(open) && this.canAnnotate();
      if (this.toolbarOpen === next) return;
      this.toolbarOpen = next;
      if (!next) {
        this.activeTool = "mouse";
      } else if (this.activeTool === "mouse") {
        this.activeTool = "pen";
      }
      this.emit("toolbar");
    }

    /**
     * Update or start a live (in-progress) stroke/shape.
     */
    upsertLiveItem(rawItem) {
      const item = createAnnotationItem(rawItem);
      item.updatedAt = Date.now();
      if (item.tool === "spotlight") {
        this.spotlights.set(item.authorId || item.id, {
          authorId: item.authorId,
          authorName: item.authorName,
          color: item.color,
          x: item.start ? item.start.x : 0.5,
          y: item.start ? item.start.y : 0.5,
          updatedAt: Date.now(),
        });
        this.touchAuthorBadge(item.authorId, item.authorName, item.start, item.color);
        this.emit("live");
        return item;
      }

      this.liveItems.set(item.id, item);
      const tip = this._extractTipPoint(item);
      if (tip) {
        this.touchAuthorBadge(item.authorId, item.authorName, tip, item.color);
      }
      this.emit("live");
      return item;
    }

    /**
     * Commit a completed annotation item.
     */
    addItem(rawItem, options) {
      const opts = options || {};
      const item = createAnnotationItem(rawItem);
      this.liveItems.delete(item.id);

      if (item.tool === "spotlight") {
        if (item.start) {
          this.spotlights.set(item.authorId || item.id, {
            authorId: item.authorId,
            authorName: item.authorName,
            color: item.color,
            x: item.start.x,
            y: item.start.y,
            updatedAt: Date.now(),
          });
        }
        this.emit("live");
        return item;
      }

      if (item.tool === "vanish" || item.isTemporary) {
        item.isTemporary = true;
        item.fadeStartAt = Date.now();
        item.fadeDurationMs = VANISH_DURATION_MS;
        this.vanishingItems.push(item);
        const tip = this._extractTipPoint(item);
        if (tip) {
          this.touchAuthorBadge(item.authorId, item.authorName, tip, item.color);
        }
        this.emit("vanish");
        return item;
      }

      // Deduplicate by id
      const existingIdx = this.items.findIndex((x) => x.id === item.id);
      if (existingIdx >= 0) {
        this.items[existingIdx] = item;
      } else {
        this.items.push(item);
      }

      if (opts.recordHistory && String(item.authorId) === this.selfId) {
        this.undoStack.push(item.id);
        this.redoStack = [];
      }

      const tip = this._extractTipPoint(item);
      if (tip) {
        this.touchAuthorBadge(item.authorId, item.authorName, tip, item.color);
      }

      this.emit("add");
      return item;
    }

    clearSpotlight(authorId) {
      if (this.spotlights.delete(String(authorId || ""))) {
        this.emit("live");
      }
    }

    removeItem(id) {
      const targetId = String(id || "");
      this.liveItems.delete(targetId);
      const idx = this.items.findIndex((x) => x.id === targetId);
      if (idx === -1) return null;
      const [removed] = this.items.splice(idx, 1);
      this.undoStack = this.undoStack.filter((x) => x !== targetId);
      this.emit("remove");
      return removed;
    }

    undoSelf() {
      while (this.undoStack.length > 0) {
        const id = this.undoStack.pop();
        const idx = this.items.findIndex((x) => x.id === id && String(x.authorId) === this.selfId);
        if (idx >= 0) {
          const [removed] = this.items.splice(idx, 1);
          this.redoStack.push(removed);
          this.emit("undo");
          return removed;
        }
      }
      return null;
    }

    redoSelf() {
      if (this.redoStack.length === 0) return null;
      const item = this.redoStack.pop();
      if (!item) return null;
      this.items.push(item);
      this.undoStack.push(item.id);
      this.emit("redo");
      return item;
    }

    canUndo() {
      return this.undoStack.some((id) =>
        this.items.some((item) => item.id === id && String(item.authorId) === this.selfId)
      );
    }

    canRedo() {
      return this.redoStack.length > 0;
    }

    /**
     * Clear items by scope:
     * - "mine": only items authored by actorId
     * - "viewers": items NOT authored by privileged host/sharer (or not actorId)
     * - "all": every item
     */
    clear(scope, actorId, privilegedIds) {
      const mode = scope || "mine";
      const actor = String(actorId || this.selfId);
      const privSet = new Set(Array.isArray(privilegedIds) ? privilegedIds.map(String) : [actor]);

      if (mode === "all") {
        this.items = [];
        this.liveItems.clear();
        this.vanishingItems = [];
        this.undoStack = [];
        this.redoStack = [];
      } else if (mode === "viewers") {
        this.items = this.items.filter((item) => privSet.has(String(item.authorId)));
        for (const [k, v] of this.liveItems.entries()) {
          if (!privSet.has(String(v.authorId))) this.liveItems.delete(k);
        }
        if (!privSet.has(this.selfId)) {
          this.undoStack = [];
          this.redoStack = [];
        }
      } else {
        // "mine"
        this.items = this.items.filter((item) => String(item.authorId) !== actor);
        for (const [k, v] of this.liveItems.entries()) {
          if (String(v.authorId) === actor) this.liveItems.delete(k);
        }
        if (actor === this.selfId) {
          this.undoStack = [];
          this.redoStack = [];
        }
      }
      this.emit("clear");
    }

    /**
     * Full reset when screen share stops or switches.
     */
    resetAll() {
      this.items = [];
      this.liveItems.clear();
      this.vanishingItems = [];
      this.spotlights.clear();
      this.authorBadges.clear();
      this.undoStack = [];
      this.redoStack = [];
      this.activeTool = "mouse";
      this.toolbarOpen = false;
      this.emit("reset");
    }

    /**
     * Serialize state for Late Joiner sync.
     */
    exportState() {
      return {
        allowViewerAnnotation: this.allowViewerAnnotation,
        items: this.items.map((it) => ({
          id: it.id,
          tool: it.tool,
          authorId: it.authorId,
          authorName: it.authorName,
          color: it.color,
          strokeWidth: it.strokeWidth,
          opacity: it.opacity,
          points: it.points,
          start: it.start,
          end: it.end,
          text: it.text,
          stampType: it.stampType,
          createdAt: it.createdAt,
          isTemporary: false,
        })),
      };
    }

    /**
     * Apply synced state from Host/Sharer.
     */
    importState(snapshot) {
      if (!snapshot || typeof snapshot !== "object") return;
      if (typeof snapshot.allowViewerAnnotation === "boolean") {
        this.allowViewerAnnotation = snapshot.allowViewerAnnotation;
        if (!this.canAnnotate()) {
          this.activeTool = "mouse";
          this.toolbarOpen = false;
        }
      }
      if (Array.isArray(snapshot.items)) {
        const merged = new Map();
        snapshot.items.forEach((raw) => {
          const item = createAnnotationItem(raw);
          if (!item.isTemporary) merged.set(item.id, item);
        });
        this.items = Array.from(merged.values()).sort(
          (a, b) => (a.createdAt || 0) - (b.createdAt || 0)
        );
        // Rebuild own undo stack from synced items if empty
        this.undoStack = this.items
          .filter((it) => String(it.authorId) === this.selfId)
          .map((it) => it.id);
      }
      this.emit("sync");
    }

    touchAuthorBadge(authorId, authorName, normPoint, color) {
      if (!authorId || !normPoint) return;
      this.authorBadges.set(String(authorId), {
        authorId: String(authorId),
        authorName: String(authorName || "Người dùng"),
        x: Number(normPoint.x),
        y: Number(normPoint.y),
        color: String(color || "#0d99ff"),
        updatedAt: Date.now(),
      });
    }

    /**
     * Prune expired vanishing strokes, idle spotlights, and old author badges.
     * Returns true if animation loop should keep running.
     */
    pruneTemporary(nowTs) {
      const now = nowTs || Date.now();
      let hasActiveAnimations = false;

      if (this.vanishingItems.length > 0) {
        this.vanishingItems = this.vanishingItems.filter((item) => {
          const elapsed = now - (item.fadeStartAt || item.createdAt || now);
          const dur = item.fadeDurationMs || VANISH_DURATION_MS;
          return elapsed < dur;
        });
        if (this.vanishingItems.length > 0) hasActiveAnimations = true;
      }

      for (const [k, sp] of this.spotlights.entries()) {
        if (now - sp.updatedAt > SPOTLIGHT_IDLE_MS) {
          this.spotlights.delete(k);
        } else {
          hasActiveAnimations = true;
        }
      }

      for (const [k, badge] of this.authorBadges.entries()) {
        if (now - badge.updatedAt > AUTHOR_BADGE_TTL_MS) {
          this.authorBadges.delete(k);
        } else {
          hasActiveAnimations = true;
        }
      }

      return hasActiveAnimations;
    }

    _extractTipPoint(item) {
      if (!item) return null;
      if (Array.isArray(item.points) && item.points.length > 0) {
        return item.points[item.points.length - 1];
      }
      if (item.end) return item.end;
      if (item.start) return item.start;
      return null;
    }
  }

  global.SunnyAnnotationStore = {
    AnnotationStore,
    createAnnotationItem,
    generateId,
    VANISH_DURATION_MS,
    AUTHOR_BADGE_TTL_MS,
  };
})(window);
