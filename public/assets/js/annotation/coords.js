/**
 * Sunny Live Classroom Annotation — Coordinate & Geometry Helper
 *
 * Normalizes pointer coordinates to [0..1] relative to the actual visible
 * video content rectangle (accounting for object-fit: contain letterboxing /
 * pillarboxing) so drawings align across different resolutions & aspect ratios.
 */
(function (global) {
  "use strict";

  const clamp01 = (v) => (v < 0 ? 0 : v > 1 ? 1 : v);

  /**
   * Compute the visible content rectangle inside a container, matching CSS
   * `object-fit: contain`.
   *
   * @param {number} containerW - CSS width of overlay container
   * @param {number} containerH - CSS height of overlay container
   * @param {number} contentAspect - width / height of shared video (default 16/9)
   * @returns {{ x: number, y: number, width: number, height: number, aspect: number }}
   */
  function computeContentRect(containerW, containerH, contentAspect) {
    const cw = Math.max(1, Number(containerW) || 1);
    const ch = Math.max(1, Number(containerH) || 1);
    const aspect =
      Number.isFinite(contentAspect) && contentAspect > 0.1 && contentAspect < 10
        ? contentAspect
        : 16 / 9;

    const containerAspect = cw / ch;
    let width;
    let height;
    let x;
    let y;

    if (containerAspect > aspect) {
      // Pillarbox (black bars left & right)
      height = ch;
      width = ch * aspect;
      x = (cw - width) / 2;
      y = 0;
    } else {
      // Letterbox (black bars top & bottom)
      width = cw;
      height = cw / aspect;
      x = 0;
      y = (ch - height) / 2;
    }

    return { x, y, width, height, aspect };
  }

  /**
   * Resolve content aspect ratio from a <video> element if directly accessible,
   * otherwise fall back to provided aspect ratio or 16/9.
   */
  function resolveVideoAspect(videoEl, fallbackAspect) {
    if (videoEl && videoEl.videoWidth > 0 && videoEl.videoHeight > 0) {
      return videoEl.videoWidth / videoEl.videoHeight;
    }
    if (Number.isFinite(fallbackAspect) && fallbackAspect > 0.1 && fallbackAspect < 10) {
      return fallbackAspect;
    }
    return 16 / 9;
  }

  /**
   * Convert viewport client coordinates (e.g. PointerEvent.clientX/Y) to
   * normalized coordinates [0..1] inside the content rect.
   */
  function clientToNormalized(clientX, clientY, containerRect, contentRect, clamp) {
    const localX = clientX - containerRect.left;
    const localY = clientY - containerRect.top;
    const nx = (localX - contentRect.x) / Math.max(1, contentRect.width);
    const ny = (localY - contentRect.y) / Math.max(1, contentRect.height);
    if (clamp === false) {
      return { x: nx, y: ny };
    }
    return { x: clamp01(nx), y: clamp01(ny) };
  }

  /**
   * Convert normalized coordinates [0..1] back to CSS canvas coordinates.
   */
  function normalizedToCanvas(nx, ny, contentRect) {
    return {
      x: contentRect.x + nx * contentRect.width,
      y: contentRect.y + ny * contentRect.height,
    };
  }

  /**
   * Convert a normalized stroke width (fraction of content height or baseline px)
   * into actual CSS pixels for the current content rect.
   */
  function scaleStrokeWidth(strokeWidth, contentRect) {
    const base = Math.max(1, Number(strokeWidth) || 3);
    const scale = Math.max(0.5, Math.min(2.5, contentRect.height / 720));
    return base * scale;
  }

  /**
   * Squared distance from point P to line segment AB.
   */
  function distToSegment(px, py, ax, ay, bx, by) {
    const dx = bx - ax;
    const dy = by - ay;
    const lenSq = dx * dx + dy * dy;
    if (lenSq === 0) {
      return Math.hypot(px - ax, py - ay);
    }
    let t = ((px - ax) * dx + (py - ay) * dy) / lenSq;
    t = Math.max(0, Math.min(1, t));
    const projX = ax + t * dx;
    const projY = ay + t * dy;
    return Math.hypot(px - projX, py - projY);
  }

  /**
   * Hit-test an annotation item against a pointer position (in CSS canvas coords).
   */
  function hitTestAnnotation(item, px, py, contentRect, tolerancePx) {
    if (!item || item.isTemporary) return false;
    const tol = Math.max(10, Number(tolerancePx) || 12) + scaleStrokeWidth(item.strokeWidth, contentRect) * 0.6;

    if (item.tool === "pen" || item.tool === "highlighter") {
      const pts = item.points;
      if (!Array.isArray(pts) || pts.length === 0) return false;
      if (pts.length === 1) {
        const p = normalizedToCanvas(pts[0].x, pts[0].y, contentRect);
        return Math.hypot(px - p.x, py - p.y) <= tol;
      }
      for (let i = 1; i < pts.length; i++) {
        const a = normalizedToCanvas(pts[i - 1].x, pts[i - 1].y, contentRect);
        const b = normalizedToCanvas(pts[i].x, pts[i].y, contentRect);
        if (distToSegment(px, py, a.x, a.y, b.x, b.y) <= tol) {
          return true;
        }
      }
      return false;
    }

    if (item.tool === "line" || item.tool === "arrow") {
      if (!item.start || !item.end) return false;
      const a = normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const b = normalizedToCanvas(item.end.x, item.end.y, contentRect);
      return distToSegment(px, py, a.x, a.y, b.x, b.y) <= tol;
    }

    if (item.tool === "rect") {
      if (!item.start || !item.end) return false;
      const a = normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const b = normalizedToCanvas(item.end.x, item.end.y, contentRect);
      const minX = Math.min(a.x, b.x);
      const maxX = Math.max(a.x, b.x);
      const minY = Math.min(a.y, b.y);
      const maxY = Math.max(a.y, b.y);
      // Hit edges of rectangle
      if (
        distToSegment(px, py, minX, minY, maxX, minY) <= tol ||
        distToSegment(px, py, maxX, minY, maxX, maxY) <= tol ||
        distToSegment(px, py, maxX, maxY, minX, maxY) <= tol ||
        distToSegment(px, py, minX, maxY, minX, minY) <= tol
      ) {
        return true;
      }
      return false;
    }

    if (item.tool === "ellipse") {
      if (!item.start || !item.end) return false;
      const a = normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const b = normalizedToCanvas(item.end.x, item.end.y, contentRect);
      const cx = (a.x + b.x) / 2;
      const cy = (a.y + b.y) / 2;
      const rx = Math.max(1, Math.abs(b.x - a.x) / 2);
      const ry = Math.max(1, Math.abs(b.y - a.y) / 2);
      const normDist = Math.hypot((px - cx) / rx, (py - cy) / ry);
      const tolNorm = tol / Math.min(rx, ry);
      return Math.abs(normDist - 1) <= Math.min(0.45, tolNorm);
    }

    if (item.tool === "stamp") {
      if (!item.start) return false;
      const p = normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const radius = Math.max(18, scaleStrokeWidth(item.strokeWidth, contentRect) * 3.8);
      return Math.hypot(px - p.x, py - p.y) <= radius;
    }

    if (item.tool === "text") {
      if (!item.start) return false;
      const p = normalizedToCanvas(item.start.x, item.start.y, contentRect);
      const fontSize = Math.max(14, Math.round(scaleStrokeWidth(item.strokeWidth, contentRect) * 4.5));
      const lines = String(item.text || "").split("\n");
      const maxChars = Math.max(1, ...lines.map((l) => l.length));
      const boxW = Math.max(40, maxChars * fontSize * 0.62);
      const boxH = Math.max(fontSize * 1.4, lines.length * fontSize * 1.3);
      return (
        px >= p.x - 8 &&
        px <= p.x + boxW + 8 &&
        py >= p.y - 8 &&
        py <= p.y + boxH + 8
      );
    }

    return false;
  }

  /**
   * Simplify freehand points slightly to reduce bandwidth without losing smoothness.
   */
  function shouldKeepPoint(lastPt, nextPt, minDelta) {
    if (!lastPt) return true;
    const d = Number(minDelta) || 0.0022;
    return Math.hypot(nextPt.x - lastPt.x, nextPt.y - lastPt.y) >= d;
  }

  global.SunnyAnnotationCoords = {
    clamp01,
    computeContentRect,
    resolveVideoAspect,
    clientToNormalized,
    normalizedToCanvas,
    scaleStrokeWidth,
    distToSegment,
    hitTestAnnotation,
    shouldKeepPoint,
  };
})(window);
