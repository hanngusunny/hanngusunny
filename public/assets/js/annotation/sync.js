/**
 * Sunny Live Classroom Annotation — Real-time Sync Adapter
 *
 * Uses the existing Jitsi Meet External API data channel
 * (`sendEndpointTextMessage` / `endpointTextMessageReceived`) to broadcast
 * and synchronize annotations with low latency, throttling, chunking for
 * large late-joiner snapshots, and zero extra backend servers.
 */
(function (global) {
  "use strict";

  const MSG_PREFIX = "SUNNY_ANN_V1:";
  const CHUNK_PREFIX = "SUNNY_ANN_CHUNK_V1:";
  const MAX_CHUNK_CHARS = 28000;
  const UPDATE_THROTTLE_MS = 40;

  class AnnotationSyncAdapter {
    constructor(options) {
      const opts = options || {};
      this.jitsiApi = null;
      this.onMessage = typeof opts.onMessage === "function" ? opts.onMessage : () => {};
      this.getSelfId = typeof opts.getSelfId === "function" ? opts.getSelfId : () => "";
      this._boundHandler = this._handleEndpointTextMessage.bind(this);

      // Chunk reassembly buffer keyed by transferId
      this._chunkBuffers = new Map();
      // Throttled live update state keyed by item.id
      this._pendingUpdates = new Map();
      this._throttleTimer = null;
    }

    attachJitsiApi(api) {
      if (this.jitsiApi === api) return;
      this.detachJitsiApi();
      this.jitsiApi = api || null;
      if (this.jitsiApi && typeof this.jitsiApi.addListener === "function") {
        this.jitsiApi.addListener("endpointTextMessageReceived", this._boundHandler);
      }
    }

    detachJitsiApi() {
      if (this.jitsiApi && typeof this.jitsiApi.removeListener === "function") {
        try {
          this.jitsiApi.removeListener("endpointTextMessageReceived", this._boundHandler);
        } catch (e) {
          /* ignore */
        }
      }
      this.jitsiApi = null;
      this._clearThrottle();
      this._chunkBuffers.clear();
    }

    /**
     * Broadcast an annotation event to all participants (or a specific peer).
     */
    send(type, payload, targetParticipantId) {
      const envelope = {
        t: String(type),
        s: String(this.getSelfId() || ""),
        ts: Date.now(),
        p: payload || {},
      };
      this._sendRawEnvelope(envelope, targetParticipantId || "");
    }

    /**
     * Throttled broadcast for high-frequency live drawing / spotlight updates.
     */
    sendThrottledUpdate(item) {
      if (!item || !item.id) return;
      this._pendingUpdates.set(item.id, item);
      if (this._throttleTimer !== null) return;

      this._throttleTimer = window.setTimeout(() => {
        this._throttleTimer = null;
        this.flushPendingUpdates();
      }, UPDATE_THROTTLE_MS);
    }

    flushPendingUpdates() {
      if (this._pendingUpdates.size === 0) return;
      const items = Array.from(this._pendingUpdates.values());
      this._pendingUpdates.clear();
      items.forEach((item) => {
        this.send("ANNOTATION_UPDATE", { item });
      });
    }

    _clearThrottle() {
      if (this._throttleTimer !== null) {
        window.clearTimeout(this._throttleTimer);
        this._throttleTimer = null;
      }
      this._pendingUpdates.clear();
    }

    _sendRawEnvelope(envelope, targetParticipantId) {
      if (!this.jitsiApi || typeof this.jitsiApi.executeCommand !== "function") {
        return;
      }

      let json;
      try {
        json = JSON.stringify(envelope);
      } catch (e) {
        console.warn("[SunnyAnnotationSync] Failed to serialize envelope", e);
        return;
      }

      const fullPayload = MSG_PREFIX + json;
      if (fullPayload.length <= MAX_CHUNK_CHARS) {
        this._execSend(targetParticipantId, fullPayload);
        return;
      }

      // Split large payloads (e.g., ANNOTATION_SYNC_STATE with many strokes)
      const transferId =
        Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
      const total = Math.ceil(json.length / MAX_CHUNK_CHARS);
      for (let i = 0; i < total; i++) {
        const part = json.slice(i * MAX_CHUNK_CHARS, (i + 1) * MAX_CHUNK_CHARS);
        const chunkMsg =
          CHUNK_PREFIX +
          JSON.stringify({ id: transferId, i, n: total, d: part });
        this._execSend(targetParticipantId, chunkMsg);
      }
    }

    _execSend(targetParticipantId, text) {
      try {
        this.jitsiApi.executeCommand(
          "sendEndpointTextMessage",
          targetParticipantId || "",
          text
        );
      } catch (e) {
        // Conference may not be fully joined yet; ignore transient errors
      }
    }

    _handleEndpointTextMessage(event) {
      const data = event && event.data ? event.data : event;
      if (!data) return;

      const text =
        data.eventData && typeof data.eventData.text === "string"
          ? data.eventData.text
          : typeof data.text === "string"
            ? data.text
            : "";

      if (!text) return;

      const senderId = String(
        (data.senderInfo && data.senderInfo.id) || data.senderId || ""
      );

      if (text.startsWith(MSG_PREFIX)) {
        this._dispatchJson(text.slice(MSG_PREFIX.length), senderId);
        return;
      }

      if (text.startsWith(CHUNK_PREFIX)) {
        this._handleChunk(text.slice(CHUNK_PREFIX.length), senderId);
      }
    }

    _handleChunk(raw, senderId) {
      let chunk;
      try {
        chunk = JSON.parse(raw);
      } catch (e) {
        return;
      }
      if (!chunk || !chunk.id || typeof chunk.i !== "number" || !chunk.n) return;

      let entry = this._chunkBuffers.get(chunk.id);
      if (!entry) {
        entry = {
          parts: new Array(chunk.n),
          received: 0,
          createdAt: Date.now(),
        };
        this._chunkBuffers.set(chunk.id, entry);
      }
      if (entry.parts[chunk.i] === undefined) {
        entry.parts[chunk.i] = String(chunk.d || "");
        entry.received += 1;
      }

      if (entry.received >= chunk.n) {
        this._chunkBuffers.delete(chunk.id);
        this._dispatchJson(entry.parts.join(""), senderId);
      }

      // Prune stale incomplete chunks older than 15s
      const now = Date.now();
      for (const [k, v] of this._chunkBuffers.entries()) {
        if (now - v.createdAt > 15000) this._chunkBuffers.delete(k);
      }
    }

    _dispatchJson(jsonStr, senderParticipantId) {
      let env;
      try {
        env = JSON.parse(jsonStr);
      } catch (e) {
        return;
      }
      if (!env || !env.t) return;

      const selfId = String(this.getSelfId() || "");
      if (selfId && env.s && String(env.s) === selfId) {
        // Ignore echoed self messages
        return;
      }

      this.onMessage({
        type: String(env.t),
        senderId: String(env.s || senderParticipantId || ""),
        senderParticipantId: String(senderParticipantId || ""),
        timestamp: Number(env.ts) || Date.now(),
        payload: env.p || {},
      });
    }
  }

  global.SunnyAnnotationSync = {
    AnnotationSyncAdapter,
    MSG_PREFIX,
    UPDATE_THROTTLE_MS,
  };
})(window);
