(() => {
  const PREJOIN_STORAGE_KEY = "sunny_classroom_prejoin_prefs";

  /* ==========================================================================
     1. Đồng hồ đếm ngược & tự chuyển trạng thái buổi dạy sắp tới
     ========================================================================== */
  const sessionCard = document.querySelector("[data-td-session-card]");
  const modalEl = document.getElementById("snTdJoinDeviceModal");
  let isModalOpen = false;
  let reloadScheduled = false;

  const formatCountdownToStart = (diffSec) => {
    if (diffSec <= 0) return "Sắp bắt đầu";
    if (diffSec >= 86400) {
      const days = Math.floor(diffSec / 86400);
      return "Còn " + days + " ngày";
    }
    if (diffSec >= 3600) {
      const hours = Math.floor(diffSec / 3600);
      const mins = Math.floor((diffSec % 3600) / 60);
      return mins > 0 ? "Còn " + hours + " giờ " + mins + " phút" : "Còn " + hours + " giờ";
    }
    const mins = Math.max(1, Math.ceil(diffSec / 60));
    return "Còn " + mins + " phút";
  };

  const triggerCleanReload = () => {
    if (reloadScheduled || isModalOpen) return;
    reloadScheduled = true;
    window.location.reload();
  };

  if (sessionCard) {
    const uiState = String(sessionCard.getAttribute("data-ui-state") || "");
    const startTs = Number(sessionCard.getAttribute("data-start-ts") || 0);
    const earlyTs = Number(sessionCard.getAttribute("data-early-ts") || 0);
    const endTs = Number(sessionCard.getAttribute("data-end-ts") || 0);
    const serverNow = Number(sessionCard.getAttribute("data-server-now") || 0);
    const countdownTextEl = sessionCard.querySelector("[data-td-countdown-text]");
    const clockOffsetSec = serverNow > 0 ? serverNow - Math.floor(Date.now() / 1000) : 0;

    const tickSessionState = () => {
      if (uiState === "ended" || (!startTs && !earlyTs && !endTs)) return;
      const nowSec = Math.floor(Date.now() / 1000) + clockOffsetSec;

      if (uiState === "scheduled" || uiState === "approaching") {
        if (earlyTs > 0 && nowSec >= earlyTs) {
          triggerCleanReload();
          return;
        }
        if (startTs > 0 && countdownTextEl) {
          countdownTextEl.textContent = formatCountdownToStart(startTs - nowSec);
        }
      } else if (uiState === "join_available") {
        if (startTs > 0 && nowSec >= startTs) {
          triggerCleanReload();
          return;
        }
        if (startTs > 0 && countdownTextEl) {
          const mins = Math.max(1, Math.ceil((startTs - nowSec) / 60));
          countdownTextEl.textContent = "Còn " + mins + " phút";
        }
      } else if (uiState === "ongoing") {
        if (endTs > 0 && nowSec > endTs) {
          triggerCleanReload();
        }
      }
    };

    tickSessionState();
    window.setInterval(tickSessionState, 15000);
    document.addEventListener("visibilitychange", () => {
      if (!document.hidden) tickSessionState();
    });
  }

  /* ==========================================================================
     2. Modal "Kiểm tra thiết bị trước khi vào lớp" (Figma #1594:150289 / #1904:165973)
     ========================================================================== */
  if (!modalEl) return;

  const subtitleEl = modalEl.querySelector("[data-modal-subtitle]");
  const stageEl = modalEl.querySelector("[data-modal-stage]");
  const videoEl = modalEl.querySelector("[data-modal-video]");
  const avatarWrapEl = modalEl.querySelector("[data-modal-avatar-wrap]");
  const initialsEl = modalEl.querySelector("[data-modal-initials]");
  const teacherNameEl = modalEl.querySelector("[data-modal-teacher-name]");
  const toggleMicBtn = modalEl.querySelector("[data-modal-toggle-mic]");
  const toggleCamBtn = modalEl.querySelector("[data-modal-toggle-cam]");
  const cameraSelect = modalEl.querySelector("[data-modal-camera-select]");
  const micSelect = modalEl.querySelector("[data-modal-mic-select]");
  const micMeterFillEl = modalEl.querySelector("[data-modal-mic-meter]");
  const micStatusEl = modalEl.querySelector("[data-modal-mic-status]");
  const speakerTestBtn = modalEl.querySelector("[data-modal-test-speaker]");
  const deviceNoteEl = modalEl.querySelector("[data-modal-device-note]");
  const confirmBtn = modalEl.querySelector("[data-modal-confirm]");
  const confirmLabelEl = confirmBtn ? confirmBtn.querySelector(".sn-td-cta-label") : null;
  const backdropEl = modalEl.querySelector("[data-modal-backdrop]");
  const isStudentMode = modalEl.getAttribute("data-student-mode") === "1";
  const viewNodes = {
    permission: modalEl.querySelector('[data-modal-view="permission"]'),
    preview: modalEl.querySelector('[data-modal-view="preview"]'),
    denied: modalEl.querySelector('[data-modal-view="denied"]'),
  };

  let activeTriggerBtn = null;
  let activeRoomUrl = "";
  let activeRoomId = 0;
  let localStream = null;
  let audioMeterCtx = null;
  let audioMeterRaf = 0;
  let micDetectedSignal = false;
  let micOn = !isStudentMode;
  let camOn = true;
  let hasVideoDevice = false;
  let hasAudioDevice = false;
  let selectedCameraId = "";
  let selectedMicId = "";
  let isJoining = false;

  const stopMicMeter = () => {
    if (audioMeterRaf) {
      cancelAnimationFrame(audioMeterRaf);
      audioMeterRaf = 0;
    }
    if (audioMeterCtx) {
      try {
        audioMeterCtx.close();
      } catch (e) {
        /* ignore */
      }
      audioMeterCtx = null;
    }
    micDetectedSignal = false;
    if (micMeterFillEl) micMeterFillEl.style.width = "0%";
  };

  const updateMicMeterLabel = () => {
    if (!micStatusEl) return;
    const activeAudioTracks = localStream ? localStream.getAudioTracks() : [];
    micStatusEl.classList.remove("is-active");
    if (!hasAudioDevice && activeAudioTracks.length === 0) {
      micStatusEl.textContent = "Không phát hiện micro trên thiết bị";
      return;
    }
    if (!micOn) {
      micStatusEl.textContent = isStudentMode
        ? "Micro đang tắt mặc định — bấm biểu tượng mic để thử"
        : "Micro đang tắt";
      return;
    }
    if (micDetectedSignal) {
      micStatusEl.textContent = "Micro đang thu âm tốt";
      micStatusEl.classList.add("is-active");
      return;
    }
    micStatusEl.textContent = "Nói thử để kiểm tra micro…";
  };

  const startMicMeter = (stream) => {
    stopMicMeter();
    if (!stream || stream.getAudioTracks().length === 0 || !micMeterFillEl) {
      updateMicMeterLabel();
      return;
    }
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) {
      updateMicMeterLabel();
      return;
    }
    try {
      audioMeterCtx = new AudioCtx();
      const source = audioMeterCtx.createMediaStreamSource(stream);
      const analyser = audioMeterCtx.createAnalyser();
      analyser.fftSize = 256;
      analyser.smoothingTimeConstant = 0.7;
      source.connect(analyser);
      const data = new Uint8Array(analyser.frequencyBinCount);

      const tick = () => {
        if (!audioMeterCtx || !localStream) return;
        if (!micOn) {
          micMeterFillEl.style.width = "0%";
        } else {
          analyser.getByteTimeDomainData(data);
          let sum = 0;
          for (let i = 0; i < data.length; i += 1) {
            const v = (data[i] - 128) / 128;
            sum += v * v;
          }
          const rms = Math.sqrt(sum / data.length);
          const pct = Math.min(100, Math.round(rms * 380));
          micMeterFillEl.style.width = pct + "%";
          if (pct >= 12 && !micDetectedSignal) {
            micDetectedSignal = true;
            updateMicMeterLabel();
          }
        }
        audioMeterRaf = requestAnimationFrame(tick);
      };
      audioMeterRaf = requestAnimationFrame(tick);
    } catch (e) {
      /* ignore Web Audio restrictions */
    }
    updateMicMeterLabel();
  };

  const playSpeakerTestChime = () => {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) {
      setDeviceNote("Trình duyệt không hỗ trợ phát âm thanh thử loa.");
      return;
    }
    try {
      const ctx = new AudioCtx();
      const now = ctx.currentTime;
      const playNote = (freq, startOffset, duration) => {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = "sine";
        osc.frequency.setValueAtTime(freq, now + startOffset);
        gain.gain.setValueAtTime(0.001, now + startOffset);
        gain.gain.exponentialRampToValueAtTime(0.18, now + startOffset + 0.03);
        gain.gain.exponentialRampToValueAtTime(0.001, now + startOffset + duration);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(now + startOffset);
        osc.stop(now + startOffset + duration + 0.02);
      };
      playNote(523.25, 0, 0.16);
      playNote(659.25, 0.16, 0.22);

      if (speakerTestBtn) {
        speakerTestBtn.classList.add("is-playing");
        const label = speakerTestBtn.querySelector("span");
        if (label) label.textContent = "Đang phát…";
        window.setTimeout(() => {
          speakerTestBtn.classList.remove("is-playing");
          if (label) label.textContent = "Thử loa";
          try { ctx.close(); } catch (e) { /* ignore */ }
        }, 550);
      } else {
        window.setTimeout(() => { try { ctx.close(); } catch (e) { /* ignore */ } }, 600);
      }
    } catch (e) {
      setDeviceNote("Không phát được âm thanh thử loa. Hãy kiểm tra loa hoặc tai nghe.");
    }
  };

  const setView = (name) => {
    Object.keys(viewNodes).forEach((key) => {
      const node = viewNodes[key];
      if (node) node.hidden = key !== name;
    });
  };

  const setDeviceNote = (message) => {
    if (!deviceNoteEl) return;
    if (message) {
      deviceNoteEl.textContent = message;
      deviceNoteEl.hidden = false;
    } else {
      deviceNoteEl.textContent = "";
      deviceNoteEl.hidden = true;
    }
  };

  const stopStream = () => {
    stopMicMeter();
    if (localStream) {
      localStream.getTracks().forEach((track) => {
        try {
          track.stop();
        } catch (e) {
          /* ignore */
        }
      });
      localStream = null;
    }
    if (videoEl) {
      videoEl.srcObject = null;
      videoEl.hidden = true;
    }
    if (stageEl) {
      stageEl.classList.remove("has-video");
    }
    if (avatarWrapEl) {
      avatarWrapEl.hidden = false;
    }
  };

  const setTriggerLoading = (btn, loading) => {
    if (!btn) return;
    const labelEl = btn.querySelector(".sn-td-cta-label");
    const defaultLabel = btn.getAttribute("data-default-label") || "Vào lớp";
    if (loading) {
      btn.classList.add("is-loading");
      btn.setAttribute("disabled", "disabled");
      if (labelEl) labelEl.textContent = "Đang vào lớp";
    } else {
      btn.classList.remove("is-loading");
      btn.removeAttribute("disabled");
      if (labelEl) labelEl.textContent = defaultLabel;
    }
  };

  const syncControlUI = () => {
    const activeVideoTracks = localStream ? localStream.getVideoTracks() : [];
    const activeAudioTracks = localStream ? localStream.getAudioTracks() : [];

    activeVideoTracks.forEach((track) => {
      track.enabled = Boolean(camOn);
    });
    activeAudioTracks.forEach((track) => {
      track.enabled = Boolean(micOn);
    });

    const showingVideo = Boolean(camOn && activeVideoTracks.length > 0 && videoEl && videoEl.srcObject);
    if (videoEl) videoEl.hidden = !showingVideo;
    if (avatarWrapEl) avatarWrapEl.hidden = showingVideo;
    if (stageEl) stageEl.classList.toggle("has-video", showingVideo);

    if (toggleMicBtn) {
      const effectiveMic = Boolean(micOn && (hasAudioDevice || activeAudioTracks.length > 0));
      toggleMicBtn.classList.toggle("is-off", !effectiveMic);
      toggleMicBtn.setAttribute("aria-pressed", effectiveMic ? "true" : "false");
      toggleMicBtn.setAttribute("aria-label", effectiveMic ? "Tắt micro" : "Bật micro");
      toggleMicBtn.disabled = !hasAudioDevice && activeAudioTracks.length === 0;
    }

    if (toggleCamBtn) {
      const effectiveCam = Boolean(camOn && (hasVideoDevice || activeVideoTracks.length > 0));
      toggleCamBtn.classList.toggle("is-off", !effectiveCam);
      toggleCamBtn.setAttribute("aria-pressed", effectiveCam ? "true" : "false");
      toggleCamBtn.setAttribute("aria-label", effectiveCam ? "Tắt camera" : "Bật camera");
      toggleCamBtn.disabled = !hasVideoDevice && activeVideoTracks.length === 0;
    }

    updateMicMeterLabel();
  };

  const populateDeviceSelect = (selectEl, devices, currentId, fallbackLabel) => {
    if (!selectEl) return "";
    selectEl.innerHTML = "";

    if (!devices.length) {
      const opt = document.createElement("option");
      opt.value = "";
      opt.textContent = "Không tìm thấy " + fallbackLabel.toLowerCase();
      selectEl.appendChild(opt);
      selectEl.disabled = true;
      return "";
    }

    selectEl.disabled = false;
    devices.forEach((dev, index) => {
      const opt = document.createElement("option");
      opt.value = dev.deviceId || "";
      opt.textContent = dev.label || (fallbackLabel + " " + (index + 1));
      selectEl.appendChild(opt);
    });

    const matched = devices.find((d) => d.deviceId && d.deviceId === currentId);
    const chosenId = matched ? matched.deviceId : (devices[0].deviceId || "");
    selectEl.value = chosenId;
    return chosenId;
  };

  const refreshDevices = async () => {
    if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
    try {
      const list = await navigator.mediaDevices.enumerateDevices();
      const cameras = list.filter((d) => d.kind === "videoinput");
      const mics = list.filter((d) => d.kind === "audioinput");

      hasVideoDevice = cameras.length > 0;
      hasAudioDevice = mics.length > 0;

      const currentVideoId = localStream && localStream.getVideoTracks()[0]
        ? (localStream.getVideoTracks()[0].getSettings().deviceId || selectedCameraId)
        : selectedCameraId;
      const currentAudioId = localStream && localStream.getAudioTracks()[0]
        ? (localStream.getAudioTracks()[0].getSettings().deviceId || selectedMicId)
        : selectedMicId;

      selectedCameraId = populateDeviceSelect(cameraSelect, cameras, currentVideoId, "Camera");
      selectedMicId = populateDeviceSelect(micSelect, mics, currentAudioId, "Micro");
    } catch (e) {
      /* ignore */
    }
  };

  const startPreview = async (preferredCamId = "", preferredMicId = "") => {
    setDeviceNote("");

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      stopStream();
      camOn = false;
      micOn = false;
      hasVideoDevice = false;
      hasAudioDevice = false;
      populateDeviceSelect(cameraSelect, [], "", "Camera");
      populateDeviceSelect(micSelect, [], "", "Micro");
      setDeviceNote("Trình duyệt chưa hỗ trợ xem trước thiết bị trên kết nối này. Bạn vẫn có thể bấm Mở phòng học.");
      setView("preview");
      syncControlUI();
      return;
    }

    stopStream();

    const isPermErr = (err) => {
      const name = String((err && err.name) || "");
      return name === "NotAllowedError" || name === "PermissionDeniedError" || name === "SecurityError";
    };

    const tryGetMedia = async (constraints, fallbackConstraints) => {
      try {
        return { stream: await navigator.mediaDevices.getUserMedia(constraints), error: null };
      } catch (err) {
        const name = String((err && err.name) || "");
        if (fallbackConstraints && (name === "OverconstrainedError" || name === "NotFoundError" || name === "ConstraintNotSatisfiedError")) {
          try {
            return { stream: await navigator.mediaDevices.getUserMedia(fallbackConstraints), error: null };
          } catch (fbErr) {
            return { stream: null, error: fbErr };
          }
        }
        return { stream: null, error: err };
      }
    };

    const videoConstraint = preferredCamId ? { deviceId: { exact: preferredCamId } } : true;
    const audioConstraint = preferredMicId
      ? { deviceId: { exact: preferredMicId }, echoCancellation: true, noiseSuppression: true, autoGainControl: true }
      : { echoCancellation: true, noiseSuppression: true, autoGainControl: true };
    const defaultAudioConstraint = { echoCancellation: true, noiseSuppression: true, autoGainControl: true };

    let stream = null;
    let partialNotice = "";

    const combined = await tryGetMedia(
      { video: videoConstraint, audio: audioConstraint },
      (preferredCamId || preferredMicId) ? { video: true, audio: defaultAudioConstraint } : null
    );

    if (combined.stream) {
      stream = combined.stream;
    } else {
      // Thử riêng từng thiết bị để tránh trường hợp bị chặn 1 quyền (vd chặn cam) nhưng thiết bị còn lại (mic) vẫn dùng được
      const audioRes = await tryGetMedia(
        { video: false, audio: audioConstraint },
        preferredMicId ? { video: false, audio: defaultAudioConstraint } : null
      );

      if (audioRes.stream) {
        stream = audioRes.stream;
        camOn = false;
        partialNotice = isPermErr(combined.error)
          ? "Trình duyệt đang chặn quyền camera — micro vẫn hoạt động bình thường."
          : "Không phát hiện camera. Bạn vẫn có thể vào lớp bằng micro.";
      } else {
        const videoRes = await tryGetMedia(
          { video: videoConstraint, audio: false },
          preferredCamId ? { video: true, audio: false } : null
        );

        if (videoRes.stream) {
          stream = videoRes.stream;
          micOn = false;
          partialNotice = isPermErr(audioRes.error)
            ? "Trình duyệt đang chặn quyền micro. Bấm ổ khóa trên thanh địa chỉ để cho phép Micro."
            : "Không phát hiện micro. Bạn vẫn có thể vào lớp với camera.";
        } else if (isPermErr(combined.error) || isPermErr(audioRes.error) || isPermErr(videoRes.error)) {
          setView("denied");
          return;
        } else {
          camOn = false;
          micOn = false;
          partialNotice = "Không tìm thấy camera và micro trên thiết bị. Bạn vẫn có thể mở phòng học.";
        }
      }
    }

    localStream = stream;
    if (localStream && videoEl && localStream.getVideoTracks().length > 0) {
      videoEl.srcObject = localStream;
      videoEl.play().catch(() => {});
    }

    await refreshDevices();

    if (localStream) {
      if (localStream.getVideoTracks().length === 0) camOn = false;
      if (localStream.getAudioTracks().length === 0) micOn = false;
    }

    setDeviceNote(partialNotice);
    setView("preview");
    syncControlUI();
    startMicMeter(localStream);
  };

  const detectPermissionAndInit = async () => {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      await startPreview();
      return;
    }

    let camState = "unknown";
    let micState = "unknown";

    if (navigator.permissions && typeof navigator.permissions.query === "function") {
      try {
        const [camPerm, micPerm] = await Promise.all([
          navigator.permissions.query({ name: "camera" }).catch(() => null),
          navigator.permissions.query({ name: "microphone" }).catch(() => null),
        ]);
        camState = camPerm ? camPerm.state : "unknown";
        micState = micPerm ? micPerm.state : "unknown";
      } catch (e) {
        /* ignore */
      }
    }

    if (camState === "denied" && micState === "denied") {
      setView("denied");
      return;
    }

    if (camState === "granted" || micState === "granted") {
      await startPreview();
      return;
    }

    // Kiểm tra thêm label thiết bị (Safari/Firefox không hỗ trợ permissions.query cho camera)
    if (navigator.mediaDevices.enumerateDevices) {
      try {
        const list = await navigator.mediaDevices.enumerateDevices();
        const hasGrantedLabel = list.some(
          (d) => (d.kind === "videoinput" || d.kind === "audioinput") && Boolean(d.label)
        );
        if (hasGrantedLabel) {
          await startPreview();
          return;
        }
      } catch (e) {
        /* ignore */
      }
    }

    setView("permission");
  };

  const openModal = async (triggerBtn) => {
    if (!triggerBtn || isJoining) return;
    const roomUrl = String(triggerBtn.getAttribute("data-room-url") || "").trim();
    if (!roomUrl) return;

    activeTriggerBtn = triggerBtn;
    activeRoomUrl = roomUrl;
    activeRoomId = Number(triggerBtn.getAttribute("data-room-id") || 0);
    micOn = !isStudentMode;
    camOn = true;
    selectedCameraId = "";
    selectedMicId = "";
    isModalOpen = true;

    if (subtitleEl) {
      subtitleEl.textContent = String(triggerBtn.getAttribute("data-modal-subtitle") || "");
    }
    if (teacherNameEl) {
      teacherNameEl.textContent = String(triggerBtn.getAttribute("data-teacher-name") || "Giáo viên");
    }
    if (initialsEl) {
      initialsEl.textContent = String(triggerBtn.getAttribute("data-teacher-initials") || "GV");
    }

    if (confirmBtn) {
      confirmBtn.classList.remove("is-loading");
      confirmBtn.removeAttribute("disabled");
      if (confirmLabelEl) confirmLabelEl.textContent = modalEl.getAttribute("data-confirm-label") || "Mở phòng học";
    }

    setTriggerLoading(activeTriggerBtn, true);
    modalEl.hidden = false;
    document.body.style.overflow = "hidden";

    await detectPermissionAndInit();
  };

  const closeModal = () => {
    if (isJoining) return;
    stopStream();
    modalEl.hidden = true;
    document.body.style.overflow = "";
    isModalOpen = false;

    const btnToRestore = activeTriggerBtn;
    activeTriggerBtn = null;
    if (btnToRestore) {
      setTriggerLoading(btnToRestore, false);
      btnToRestore.focus();
    }
  };

  const savePrejoinPrefs = (payload) => {
    try {
      sessionStorage.setItem(PREJOIN_STORAGE_KEY, JSON.stringify({
        roomId: activeRoomId,
        micOn: Boolean(payload.micOn),
        camOn: Boolean(payload.camOn),
        cameraId: String(payload.cameraId || ""),
        cameraLabel: String(payload.cameraLabel || ""),
        micId: String(payload.micId || ""),
        micLabel: String(payload.micLabel || ""),
        ts: Date.now(),
      }));
    } catch (e) {
      /* ignore */
    }
  };

  const proceedToRoom = (mutedOnly = false) => {
    if (isJoining || !activeRoomUrl) return;
    isJoining = true;

    const selectedCamOpt = cameraSelect && cameraSelect.selectedOptions ? cameraSelect.selectedOptions[0] : null;
    const selectedMicOpt = micSelect && micSelect.selectedOptions ? micSelect.selectedOptions[0] : null;
    const hasAudioTrack = Boolean(hasAudioDevice || (localStream && localStream.getAudioTracks().length > 0));
    const hasVideoTrack = Boolean(hasVideoDevice || (localStream && localStream.getVideoTracks().length > 0));

    savePrejoinPrefs({
      micOn: mutedOnly ? false : Boolean(micOn && hasAudioTrack),
      camOn: mutedOnly ? false : Boolean(camOn && hasVideoTrack),
      cameraId: mutedOnly ? "" : selectedCameraId,
      cameraLabel: mutedOnly ? "" : (selectedCamOpt && selectedCamOpt.value ? selectedCamOpt.textContent : ""),
      micId: mutedOnly ? "" : selectedMicId,
      micLabel: mutedOnly ? "" : (selectedMicOpt && selectedMicOpt.value ? selectedMicOpt.textContent : ""),
    });

    // Giải phóng camera/micro trước khi chuyển sang Jitsi
    stopStream();

    if (confirmBtn) {
      confirmBtn.classList.add("is-loading");
      confirmBtn.setAttribute("disabled", "disabled");
      if (confirmLabelEl) confirmLabelEl.textContent = "Đang vào lớp…";
    }

    if (activeTriggerBtn && activeTriggerBtn.getAttribute("data-submit-form") === "1") {
      const form = activeTriggerBtn.closest("form");
      if (!form) {
        isJoining = false;
        closeModal();
        return;
      }
      const addHiddenField = (name, value) => {
        let field = form.querySelector(`input[name="${name}"]`);
        if (!field) {
          field = document.createElement("input");
          field.type = "hidden";
          field.name = name;
          form.appendChild(field);
        }
        field.value = value;
      };
      addHiddenField("prejoin", "1");
      addHiddenField("prejoin_muted", mutedOnly ? "1" : "0");
      form.requestSubmit();
      return;
    }

    window.location.href = activeRoomUrl;
  };

  document.addEventListener("click", (e) => {
    const btn = e.target && e.target.closest ? e.target.closest("[data-open-join-modal]") : null;
    if (!btn) return;
    e.preventDefault();
    openModal(btn);
  });

  if (backdropEl) {
    backdropEl.addEventListener("click", () => closeModal());
  }

  modalEl.querySelectorAll("[data-modal-cancel]").forEach((btn) => {
    btn.addEventListener("click", () => closeModal());
  });

  modalEl.querySelectorAll("[data-modal-request-permission], [data-modal-retry-permission]").forEach((btn) => {
    btn.addEventListener("click", () => startPreview(selectedCameraId, selectedMicId));
  });

  modalEl.querySelectorAll("[data-modal-join-muted]").forEach((btn) => {
    btn.addEventListener("click", () => proceedToRoom(true));
  });

  if (confirmBtn) {
    confirmBtn.addEventListener("click", () => proceedToRoom(false));
  }

  if (toggleMicBtn) {
    toggleMicBtn.addEventListener("click", () => {
      micOn = !micOn;
      if (micOn && audioMeterCtx && audioMeterCtx.state === "suspended") {
        audioMeterCtx.resume().catch(() => {});
      }
      syncControlUI();
    });
  }

  if (speakerTestBtn) {
    speakerTestBtn.addEventListener("click", () => {
      playSpeakerTestChime();
    });
  }

  if (toggleCamBtn) {
    toggleCamBtn.addEventListener("click", () => {
      camOn = !camOn;
      syncControlUI();
    });
  }

  if (cameraSelect) {
    cameraSelect.addEventListener("change", () => {
      selectedCameraId = cameraSelect.value || "";
      startPreview(selectedCameraId, selectedMicId);
    });
  }

  if (micSelect) {
    micSelect.addEventListener("change", () => {
      selectedMicId = micSelect.value || "";
      startPreview(selectedCameraId, selectedMicId);
    });
  }

  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && isModalOpen) {
      closeModal();
    }
  });

  window.addEventListener("pagehide", () => stopStream());
  window.addEventListener("beforeunload", () => stopStream());
})();
