/**
 * Sunny Live Classroom Annotation — HiDPI Canvas Renderer & PNG Exporter
 *
 * Renders normalized [0..1] annotation items onto a transparent <canvas>
 * using devicePixelRatio scaling, and composites shared video + annotations
 * into a downloadable PNG image.
 */
(function (global) {
  "use strict";

  const Coords = global.SunnyAnnotationCoords;

  const STAMP_COLORS = {
    check: "#16a34a",
    cross: "#ef4444",
    star: "#f59e0b",
    question: "#0d99ff",
  };

  class AnnotationRenderer {
    constructor(canvas, store) {
      this.canvas = canvas;
      this.ctx = canvas.getContext("2d");
      this.store = store;
      this.cssWidth = 1;
      this.cssHeight = 1;
      this.dpr = Math.min(3, window.devicePixelRatio || 1);
      this.contentRect = { x: 0, y: 0, width: 1, height: 1, aspect: 16 / 9 };
      this._rafId = null;
      this._dirty = false;
    }

    resize(cssWidth, cssHeight, contentRect) {
      const w = Math.max(1, Math.round(cssWidth));
      const h = Math.max(1, Math.round(cssHeight));
      const dpr = Math.min(3, window.devicePixelRatio || 1);

      const dimsChanged =
        this.cssWidth !== w || this.cssHeight !== h || this.dpr !== dpr;

      this.cssWidth = w;
      this.cssHeight = h;
      this.dpr = dpr;
      if (contentRect) {
        this.contentRect = contentRect;
      }

      if (dimsChanged) {
        this.canvas.width = Math.max(1, Math.round(w * dpr));
        this.canvas.height = Math.max(1, Math.round(h * dpr));
        this.canvas.style.width = w + "px";
        this.canvas.style.height = h + "px";
      }

      this.scheduleRender();
    }

    setContentRect(contentRect) {
      if (!contentRect) return;
      this.contentRect = contentRect;
      this.scheduleRender();
    }

    scheduleRender() {
      this._dirty = true;
      if (this._rafId !== null) return;
      this._rafId = window.requestAnimationFrame(() => {
        this._rafId = null;
        this._dirty = false;
        const keepAnimating = this.renderFrame(Date.now());
        if (keepAnimating || this._dirty) {
          this.scheduleRender();
        }
      });
    }

    destroy() {
      if (this._rafId !== null) {
        window.cancelAnimationFrame(this._rafId);
        this._rafId = null;
      }
    }

    renderFrame(nowTs) {
      const ctx = this.ctx;
      if (!ctx) return false;
      const now = nowTs || Date.now();
      const hasAnimations = this.store.pruneTemporary(now);

      ctx.save();
      ctx.setTransform(this.dpr, 0, 0, this.dpr, 0, 0);
      ctx.clearRect(0, 0, this.cssWidth, this.cssHeight);

      this.renderSceneToContext(ctx, this.contentRect, now, {
        includeLive: true,
        includeTemporary: true,
        includeBadges: true,
      });

      ctx.restore();
      return hasAnimations;
    }

    renderSceneToContext(ctx, contentRect, now, options) {
      const opts = options || {};
      const items = this.store.items || [];

      for (let i = 0; i < items.length; i++) {
        this.drawItem(ctx, items[i], contentRect, 1);
      }

      if (opts.includeLive && this.store.liveItems.size > 0) {
        this.store.liveItems.forEach((item) => {
          this.drawItem(ctx, item, contentRect, 1);
        });
      }

      if (opts.includeTemporary && this.store.vanishingItems.length > 0) {
        for (let i = 0; i < this.store.vanishingItems.length; i++) {
          const item = this.store.vanishingItems[i];
          const elapsed = now - (item.fadeStartAt || item.createdAt || now);
          const dur = item.fadeDurationMs || 2600;
          // Hold full brightness for first 35%, then ease out
          const progress = Math.max(0, Math.min(1, elapsed / dur));
          const alpha =
            progress < 0.35
              ? 1
              : Math.max(0, 1 - (progress - 0.35) / 0.65);
          if (alpha > 0.01) {
            this.drawItem(ctx, item, contentRect, alpha);
          }
        }
      }

      if (opts.includeTemporary && this.store.spotlights.size > 0) {
        this.store.spotlights.forEach((sp) => {
          this.drawSpotlight(ctx, sp, contentRect, now);
        });
      }

      if (opts.includeBadges && this.store.authorBadges.size > 0) {
        this.store.authorBadges.forEach((badge) => {
          const elapsed = now - badge.updatedAt;
          const ttl = global.SunnyAnnotationStore?.AUTHOR_BADGE_TTL_MS || 2200;
          const alpha = elapsed > ttl - 500 ? Math.max(0, (ttl - elapsed) / 500) : 1;
          if (alpha > 0.02) {
            this.drawAuthorBadge(ctx, badge, contentRect, alpha);
          }
        });
      }
    }

    drawItem(ctx, item, contentRect, alphaMultiplier) {
      if (!item) return;
      const baseOpacity = typeof item.opacity === "number" ? item.opacity : 1;
      const finalAlpha = Math.max(0, Math.min(1, baseOpacity * (alphaMultiplier ?? 1)));
      if (finalAlpha <= 0.005) return;

      const strokePx = Coords.scaleStrokeWidth(item.strokeWidth, contentRect);

      ctx.save();
      ctx.globalAlpha = finalAlpha;
      ctx.strokeStyle = item.color || "#ef4444";
      ctx.fillStyle = item.color || "#ef4444";
      ctx.lineCap = "round";
      ctx.lineJoin = "round";

      switch (item.tool) {
        case "pen":
        case "highlighter":
        case "vanish":
          this._drawFreehand(ctx, item, contentRect, strokePx);
          break;
        case "line":
          this._drawLine(ctx, item, contentRect, strokePx);
          break;
        case "arrow":
          this._drawArrow(ctx, item, contentRect, strokePx);
          break;
        case "rect":
          this._drawRect(ctx, item, contentRect, strokePx);
          break;
        case "ellipse":
          this._drawEllipse(ctx, item, contentRect, strokePx);
          break;
        case "text":
          this._drawText(ctx, item, contentRect, strokePx);
          break;
        case "stamp":
          this._drawStamp(ctx, item, contentRect, strokePx);
          break;
        default:
          break;
      }

      ctx.restore();
    }

    _drawFreehand(ctx, item, contentRect, strokePx) {
      const pts = item.points;
      if (!Array.isArray(pts) || pts.length === 0) return;

      const isHighlighter = item.tool === "highlighter";
      const isVanish = item.tool === "vanish";
      const width = isHighlighter ? strokePx * 3.4 : strokePx;

      ctx.lineWidth = width;
      if (isVanish) {
        ctx.shadowColor = item.color || "#f97316";
        ctx.shadowBlur = Math.max(6, strokePx * 2.2);
      }

      if (pts.length === 1) {
        const p = Coords.normalizedToCanvas(pts[0].x, pts[0].y, contentRect);
        ctx.beginPath();
        ctx.arc(p.x, p.y, Math.max(1.5, width / 2), 0, Math.PI * 2);
        ctx.fill();
        return;
      }

      const first = Coords.normalizedToCanvas(pts[0].x, pts[0].y, contentRect);
      ctx.beginPath();
      ctx.moveTo(first.x, first.y);

      for (let i = 1; i < pts.length - 1; i++) {
        const curr = Coords.normalizedToCanvas(pts[i].x, pts[i].y, contentRect);
        const next = Coords.normalizedToCanvas(pts[i + 1].x, pts[i + 1].y, contentRect);
        const midX = (curr.x + next.x) / 2;
        const midY = (curr.y + next.y) / 2;
        ctx.quadraticCurveTo(curr.x, curr.y, midX, midY);
      }

      const last = Coords.normalizedToCanvas(
        pts[pts.length - 1].x,
        pts[pts.length - 1].y,
        contentRect
      );
      ctx.lineTo(last.x, last.y);
      ctx.stroke();
    }

    _drawLine(ctx, item, contentRect, strokePx) {
      if (!item.start || !item.end) return;
      const a = Coords.normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const b = Coords.normalizedToCanvas(item.end.x, item.end.y, contentRect);
      ctx.lineWidth = strokePx;
      ctx.beginPath();
      ctx.moveTo(a.x, a.y);
      ctx.lineTo(b.x, b.y);
      ctx.stroke();
    }

    _drawArrow(ctx, item, contentRect, strokePx) {
      if (!item.start || !item.end) return;
      const a = Coords.normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const b = Coords.normalizedToCanvas(item.end.x, item.end.y, contentRect);
      const dx = b.x - a.x;
      const dy = b.y - a.y;
      const len = Math.hypot(dx, dy);
      if (len < 1) return;

      const angle = Math.atan2(dy, dx);
      const headLen = Math.max(12, Math.min(34, strokePx * 4.2));
      const headAngle = Math.PI / 6.5;

      // Shorten shaft slightly so stroke cap doesn't poke past arrowhead tip
      const shaftEndX = b.x - Math.cos(angle) * (headLen * 0.65);
      const shaftEndY = b.y - Math.sin(angle) * (headLen * 0.65);

      ctx.lineWidth = strokePx;
      ctx.beginPath();
      ctx.moveTo(a.x, a.y);
      ctx.lineTo(shaftEndX, shaftEndY);
      ctx.stroke();

      ctx.beginPath();
      ctx.moveTo(b.x, b.y);
      ctx.lineTo(
        b.x - headLen * Math.cos(angle - headAngle),
        b.y - headLen * Math.sin(angle - headAngle)
      );
      ctx.lineTo(
        b.x - headLen * Math.cos(angle + headAngle),
        b.y - headLen * Math.sin(angle + headAngle)
      );
      ctx.closePath();
      ctx.fill();
    }

    _drawRect(ctx, item, contentRect, strokePx) {
      if (!item.start || !item.end) return;
      const a = Coords.normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const b = Coords.normalizedToCanvas(item.end.x, item.end.y, contentRect);
      ctx.lineWidth = strokePx;
      ctx.strokeRect(
        Math.min(a.x, b.x),
        Math.min(a.y, b.y),
        Math.abs(b.x - a.x),
        Math.abs(b.y - a.y)
      );
    }

    _drawEllipse(ctx, item, contentRect, strokePx) {
      if (!item.start || !item.end) return;
      const a = Coords.normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const b = Coords.normalizedToCanvas(item.end.x, item.end.y, contentRect);
      const cx = (a.x + b.x) / 2;
      const cy = (a.y + b.y) / 2;
      const rx = Math.abs(b.x - a.x) / 2;
      const ry = Math.abs(b.y - a.y) / 2;
      if (rx < 0.5 && ry < 0.5) return;

      ctx.lineWidth = strokePx;
      ctx.beginPath();
      ctx.ellipse(cx, cy, Math.max(0.5, rx), Math.max(0.5, ry), 0, 0, Math.PI * 2);
      ctx.stroke();
    }

    _drawText(ctx, item, contentRect, strokePx) {
      if (!item.start || !item.text) return;
      const p = Coords.normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const fontSize = Math.max(15, Math.round(strokePx * 4.6));
      const lineHeight = fontSize * 1.28;
      const lines = String(item.text).split("\n");

      ctx.font = "700 " + fontSize + 'px "Inter Tight", "Nunito", sans-serif';
      ctx.textBaseline = "top";
      ctx.textAlign = "left";

      // Subtle contrast outline so text stays legible over both light & dark slides
      ctx.lineWidth = Math.max(2.5, fontSize * 0.14);
      ctx.strokeStyle = "rgba(15, 23, 42, 0.72)";

      lines.forEach((line, idx) => {
        const y = p.y + idx * lineHeight;
        ctx.strokeText(line, p.x, y);
        ctx.fillText(line, p.x, y);
      });
    }

    _drawStamp(ctx, item, contentRect, strokePx) {
      if (!item.start) return;
      const p = Coords.normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const kind = item.stampType || "check";
      const size = Math.max(16, Math.min(44, strokePx * 4.4));
      const color = STAMP_COLORS[kind] || item.color || "#16a34a";

      ctx.save();
      ctx.translate(p.x, p.y);

      // Subtle white badge backing for high legibility on slides
      ctx.beginPath();
      ctx.arc(0, 0, size * 0.74, 0, Math.PI * 2);
      ctx.fillStyle = "rgba(255, 255, 255, 0.94)";
      ctx.shadowColor = "rgba(15, 23, 42, 0.28)";
      ctx.shadowBlur = 8;
      ctx.fill();
      ctx.shadowBlur = 0;

      ctx.strokeStyle = color;
      ctx.fillStyle = color;
      ctx.lineWidth = Math.max(2.6, size * 0.16);
      ctx.lineCap = "round";
      ctx.lineJoin = "round";

      if (kind === "check") {
        ctx.beginPath();
        ctx.moveTo(-size * 0.34, size * 0.02);
        ctx.lineTo(-size * 0.08, size * 0.28);
        ctx.lineTo(size * 0.36, -size * 0.26);
        ctx.stroke();
      } else if (kind === "cross") {
        const d = size * 0.28;
        ctx.beginPath();
        ctx.moveTo(-d, -d);
        ctx.lineTo(d, d);
        ctx.moveTo(d, -d);
        ctx.lineTo(-d, d);
        ctx.stroke();
      } else if (kind === "star") {
        const outer = size * 0.44;
        const inner = size * 0.2;
        ctx.beginPath();
        for (let i = 0; i < 10; i++) {
          const r = i % 2 === 0 ? outer : inner;
          const a = -Math.PI / 2 + (i * Math.PI) / 5;
          const sx = Math.cos(a) * r;
          const sy = Math.sin(a) * r;
          if (i === 0) ctx.moveTo(sx, sy);
          else ctx.lineTo(sx, sy);
        }
        ctx.closePath();
        ctx.fill();
      } else if (kind === "question") {
        ctx.font = "800 " + Math.round(size * 0.92) + 'px "Inter Tight", sans-serif';
        ctx.textAlign = "center";
        ctx.textBaseline = "middle";
        ctx.fillText("?", 0, 1);
      }

      ctx.restore();
    }

    drawSpotlight(ctx, sp, contentRect, now) {
      const p = Coords.normalizedToCanvas(sp.x, sp.y, contentRect);
      const pulse = 1 + 0.18 * Math.sin(now / 140);
      const radius = 10 * pulse;

      ctx.save();
      const grad = ctx.createRadialGradient(p.x, p.y, 1, p.x, p.y, radius * 2.2);
      grad.addColorStop(0, "rgba(255, 59, 48, 0.95)");
      grad.addColorStop(0.45, "rgba(255, 59, 48, 0.45)");
      grad.addColorStop(1, "rgba(255, 59, 48, 0)");

      ctx.fillStyle = grad;
      ctx.beginPath();
      ctx.arc(p.x, p.y, radius * 2.2, 0, Math.PI * 2);
      ctx.fill();

      ctx.fillStyle = "#ffffff";
      ctx.beginPath();
      ctx.arc(p.x, p.y, 4.5, 0, Math.PI * 2);
      ctx.fill();

      ctx.strokeStyle = "#ef4444";
      ctx.lineWidth = 2.5;
      ctx.beginPath();
      ctx.arc(p.x, p.y, 6.5, 0, Math.PI * 2);
      ctx.stroke();
      ctx.restore();
    }

    drawAuthorBadge(ctx, badge, contentRect, alpha) {
      const p = Coords.normalizedToCanvas(badge.x, badge.y, contentRect);
      const label = String(badge.authorName || "").trim();
      if (!label) return;

      ctx.save();
      ctx.globalAlpha = Math.max(0, Math.min(1, alpha));
      ctx.font = '600 11px "Inter Tight", "Nunito", sans-serif';
      const textW = ctx.measureText(label).width;
      const padX = 8;
      const pillW = Math.min(160, textW + padX * 2);
      const pillH = 20;

      let bx = p.x + 12;
      let by = p.y + 12;
      if (bx + pillW > this.cssWidth - 6) bx = p.x - pillW - 10;
      if (by + pillH > this.cssHeight - 6) by = p.y - pillH - 10;
      bx = Math.max(4, bx);
      by = Math.max(4, by);

      ctx.fillStyle = "rgba(23, 28, 34, 0.86)";
      this._roundRect(ctx, bx, by, pillW, pillH, 999);
      ctx.fill();

      ctx.strokeStyle = badge.color || "#0d99ff";
      ctx.lineWidth = 1.25;
      ctx.stroke();

      ctx.fillStyle = "#ffffff";
      ctx.textBaseline = "middle";
      ctx.textAlign = "left";
      ctx.fillText(label, bx + padX, by + pillH / 2 + 0.5, pillW - padX * 2);
      ctx.restore();
    }

    _roundRect(ctx, x, y, w, h, r) {
      const radius = Math.min(r, w / 2, h / 2);
      ctx.beginPath();
      ctx.moveTo(x + radius, y);
      ctx.arcTo(x + w, y, x + w, y + h, radius);
      ctx.arcTo(x + w, y + h, x, y + h, radius);
      ctx.arcTo(x, y + h, x, y, radius);
      ctx.arcTo(x, y, x + w, y, radius);
      ctx.closePath();
    }

    /**
     * Composite the shared screen frame (dataURL or <video>) with the current
     * annotations into a single PNG dataURL.
     */
    async exportCompositePng(options) {
      const opts = options || {};
      const bgDataUrl = opts.backgroundDataUrl || null;
      const videoEl = opts.videoEl || null;

      let bgImage = null;
      if (bgDataUrl) {
        bgImage = await new Promise((resolve) => {
          const img = new Image();
          img.crossOrigin = "anonymous";
          img.onload = () => resolve(img);
          img.onerror = () => resolve(null);
          img.src = bgDataUrl;
        });
      }

      let outW = Math.max(1280, Math.round(this.contentRect.width * this.dpr));
      let outH = Math.max(720, Math.round(this.contentRect.height * this.dpr));

      if (bgImage && bgImage.naturalWidth > 0 && bgImage.naturalHeight > 0) {
        outW = bgImage.naturalWidth;
        outH = bgImage.naturalHeight;
      } else if (videoEl && videoEl.videoWidth > 0 && videoEl.videoHeight > 0) {
        outW = videoEl.videoWidth;
        outH = videoEl.videoHeight;
      }

      const off = document.createElement("canvas");
      off.width = outW;
      off.height = outH;
      const octx = off.getContext("2d");

      // Background layer
      octx.fillStyle = "#171c22";
      octx.fillRect(0, 0, outW, outH);

      if (bgImage) {
        octx.drawImage(bgImage, 0, 0, outW, outH);
      } else if (videoEl && videoEl.videoWidth > 0) {
        try {
          octx.drawImage(videoEl, 0, 0, outW, outH);
        } catch (e) {
          /* ignore tainted video */
        }
      }

      // Render annotations onto full [0..outW, 0..outH] content rect
      const fullRect = {
        x: 0,
        y: 0,
        width: outW,
        height: outH,
        aspect: outW / Math.max(1, outH),
      };
      this.renderSceneToContext(octx, fullRect, Date.now(), {
        includeLive: false,
        includeTemporary: false,
        includeBadges: false,
      });

      return off.toDataURL("image/png");
    }
  }

  global.SunnyAnnotationRenderer = {
    AnnotationRenderer,
    STAMP_COLORS,
  };
})(window);
