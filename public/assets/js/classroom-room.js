(() => {
  const cfg = window.classroomRoomConfig;
  if (!cfg) return;

  const container = document.getElementById("jitsiContainer");
  const participantList = document.getElementById("participantList");
  const participantCountLabel = document.getElementById("participantCountLabel");
  const refreshBtn = document.getElementById("refreshParticipants");
  const leaveBtn = document.getElementById("leaveRoomBtn");
  const leaveForm = document.getElementById("leaveForm");
  const breakOutBtn = document.getElementById("breakOutBtn");
  const breakReturnBtn = document.getElementById("breakReturnBtn");
  const studentBreakStatus = document.getElementById("studentBreakStatus");
  const studentBreakDuration = document.getElementById("studentBreakDuration");
  const breakOutPanel = document.getElementById("breakOutPanel");
  const breakOutList = document.getElementById("breakOutList");
  const breakOutCount = document.getElementById("breakOutCount");
  const breakToast = document.getElementById("meetingBreakToast");
  const meetingShell = document.querySelector(".meeting-shell");
  const meetingSidebar = document.getElementById("meetingSidebar");
  const toggleMeetingPipBtn = document.getElementById("toggleMeetingPipBtn");
  const meetingPipPrompt = document.getElementById("meetingPipPrompt");
  const meetingPipPromptOpenBtn = document.getElementById("meetingPipPromptOpenBtn");
  const supportsDocumentPip = () =>
    typeof window !== "undefined" && "documentPictureInPicture" in window;
  const joinRequestsBox = document.getElementById("meetingJoinRequests");
  const joinRequestList = document.getElementById("joinRequestList");
  const joinRequestCount = document.getElementById("joinRequestCount");
  const openBreakoutModalBtn = document.getElementById("openBreakoutModalBtn");
  const breakoutModalOverlay = document.getElementById("breakoutModalOverlay");
  const closeBreakoutModalBtn = document.getElementById("closeBreakoutModalBtn");
  const cancelBreakoutModalBtn = document.getElementById("cancelBreakoutModalBtn");
  const startBreakoutBtn = document.getElementById("startBreakoutBtn");
  const breakoutRoomCountInput = document.getElementById("breakoutRoomCountInput");
  const breakoutCapacityInput = document.getElementById("breakoutCapacityInput");
  const breakoutRoomsPanel = document.getElementById("breakoutRoomsPanel");
  const breakoutSessionNote = document.getElementById("breakoutSessionNote");
  const breakoutRoomList = document.getElementById("breakoutRoomList");
  const endBreakoutBtn = document.getElementById("endBreakoutBtn");
  const breakoutActiveBanner = document.getElementById("breakoutActiveBanner");
  const breakoutActiveBannerText = document.getElementById("breakoutActiveBannerText");
  const studentBreakoutStatus = document.getElementById("studentBreakoutStatus");
  const studentBreakoutRoomLabel = document.getElementById("studentBreakoutRoomLabel");
  const breakoutTeacherBar = document.getElementById("breakoutTeacherBar");
  const breakoutTeacherBarRooms = document.getElementById("breakoutTeacherBarRooms");
  const endBreakoutBarBtn = document.getElementById("endBreakoutBarBtn");
  const breakoutModalDesc = document.getElementById("breakoutModalDesc");
  const breakoutManualPanel = document.getElementById("breakoutManualPanel");
  const breakoutManualAssignList = document.getElementById("breakoutManualAssignList");
  const breakoutManualStudentCount = document.getElementById("breakoutManualStudentCount");
  const breakoutCapacityField = document.getElementById("breakoutCapacityField");
  const breakoutAssignModeInputs = document.querySelectorAll('input[name="breakoutAssignMode"]');
  const topbarBackEndBtn = document.getElementById("topbarBackEndBtn");
  const meetingShareBadge = document.getElementById("meetingShareBadge");
  const ctrlMicBtn = document.getElementById("ctrlMicBtn");
  const ctrlCamBtn = document.getElementById("ctrlCamBtn");
  const ctrlShareBtn = document.getElementById("ctrlShareBtn");
  const ctrlChatBtn = document.getElementById("ctrlChatBtn");
  const ctrlMuteAllBtn = document.getElementById("ctrlMuteAllBtn");
  const ctrlRaiseHandBtn = document.getElementById("ctrlRaiseHandBtn");
  const ctrlTileBtn = document.getElementById("ctrlTileBtn");
  const ctrlSettingsBtn = document.getElementById("ctrlSettingsBtn");
  const ctrlEndClassBtn = document.getElementById("ctrlEndClassBtn");
  const ctrlLeaveRoomBtn = document.getElementById("ctrlLeaveRoomBtn");
  const joinedFractionLabel = document.getElementById("joinedFractionLabel");
  const sidebarMuteAllBtn = document.getElementById("sidebarMuteAllBtn");
  const raisedHandsSection = document.getElementById("raisedHandsSection");
  const absentSection = document.getElementById("absentSection");
  const absentCountLabel = document.getElementById("absentCountLabel");
  const absentStudentList = document.getElementById("absentStudentList");
  const endClassModalOverlay = document.getElementById("endClassModalOverlay");
  const endClassModalBackdrop = document.getElementById("endClassModalBackdrop");
  const cancelEndClassBtn = document.getElementById("cancelEndClassBtn");
  const endClassForm = document.getElementById("endClassForm");
  const confirmEndClassBtn = document.getElementById("confirmEndClassBtn");
  const videoWrap = document.querySelector(".meeting-video-wrap");

  let jitsiApi = null;
  let jitsiDomain = cfg.jitsiDomain || "8x8.vc";
  let iframeObserver = null;
  let localScreenSharing = false;
  let remoteScreenSharing = false;
  let remoteScreenSharerIds = [];
  const annotationBridge = window.SunnyAnnotationBridge || null;
  if (annotationBridge && videoWrap) {
    annotationBridge.init({
      videoWrap,
      toggleBtn: document.getElementById("ctrlAnnotateBtn"),
      cfg,
      notify: (msg, type) => showBreakToast(msg, type),
    });
  }
  let pipWindow = null;
  let pipSidebarPlaceholder = null;
  let pipSlideTimer = null;
  let pipSlideCaptureInFlight = false;
  let pipShareSection = null;
  let pipShareStatusLabel = null;
  let pipStopShareBtn = null;
  let pipSlideImg = null;
  let pipSlidePlaceholder = null;
  let pipMicBtn = null;
  let pipCamBtn = null;
  let pipShareBtn = null;
  let pipMuteAllBtn = null;
  let pipEndBtn = null;
  let pingTimer = null;
  let participantsTimer = null;
  let breakDurationTimer = null;
  let breakToastTimer = null;
  let studentBreakOutAt = null;
  let lastBreakouts = [];
  let lastBreakoutSession = null;
  let lastParticipants = [];
  let lastEnrolledCount = Math.max(0, Number(cfg.enrolledCount || 0));
  let lastAbsentStudents = [];
  let manualBreakoutAssignments = {};
  let currentJitsiBreakoutIndex = 0;
  let switchingJitsi = false;
  let ignoreJitsiClose = false;
  let jitsiRemountAttempts = 0;
  let lastAudioMuted = null;
  let lastVideoMuted = null;
  let selfInitiatedMuteToggle = false;
  let activeSpeakerName = "";
  let chatOpen = false;
  let tileViewEnabled = false;
  let localHandRaised = false;
  let localJitsiParticipantId = "";
  let welcomeToastShown = false;
  let settingsPopoverEl = null;
  const raisedHandsMap = new Map();
  const prejoinPrefs = (() => {
    const key = "sunny_classroom_prejoin_prefs";
    try {
      const raw = sessionStorage.getItem(key);
      if (!raw) return null;
      sessionStorage.removeItem(key);
      const parsed = JSON.parse(raw);
      if (!parsed || typeof parsed !== "object") return null;
      const roomMatches = !parsed.roomId || Number(parsed.roomId) === Number(cfg.roomId || 0);
      const fresh = !parsed.ts || (Date.now() - Number(parsed.ts) <= 300000);
      if (!roomMatches || !fresh) return null;
      return {
        micOn: Boolean(parsed.micOn),
        camOn: Boolean(parsed.camOn),
        cameraLabel: String(parsed.cameraLabel || "").trim(),
        micLabel: String(parsed.micLabel || "").trim(),
      };
    } catch (e) {
      return null;
    }
  })();
  const selectedDevicePrefs = {
    micLabel: prejoinPrefs ? prejoinPrefs.micLabel : "",
    cameraLabel: prejoinPrefs ? prejoinPrefs.cameraLabel : "",
    speakerLabel: "",
  };
  let teacherWasPresent = false;
  let teacherAbsentStreak = 0;
  let currentPollIntervalMs = cfg.waitingRoomEnabled && cfg.isModerator ? 4000 : 8000;
  let redirectingAfterTeacherLeft = false;

  const displayName = String(cfg.jitsiDisplayName || cfg.userName || "Học viên").trim();
  const userEmail = String(cfg.userEmail || "").trim();
  const jitsiClientId = (() => {
    const kind = String(cfg.jitsiClientKind || "web").replace(/[^a-z0-9]/gi, "") || "web";
    const key = "sunny-jitsi-client-" + kind;
    try {
      const existing = sessionStorage.getItem(key);
      if (existing && /^[a-z0-9][a-z0-9:_-]{7,79}$/i.test(existing)) {
        return existing;
      }
      const id = kind + "-" + Math.random().toString(36).slice(2, 10) + Math.random().toString(36).slice(2, 10);
      sessionStorage.setItem(key, id);
      return id;
    } catch (e) {
      return kind + "-" + String(Date.now());
    }
  })();

  const jitsiTokenUrl = (breakoutIndex = 0) => {
    const params = new URLSearchParams();
    if (breakoutIndex > 0) {
      params.set("breakout", String(breakoutIndex));
    }
    params.set("client", jitsiClientId);
    return cfg.tokenUrl + "?" + params.toString();
  };

  const isIOSLike = () => {
    const ua = navigator.userAgent || "";
    const isIPadOS = navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1;

    return /iPad|iPhone|iPod/i.test(ua) || isIPadOS;
  };

  const isMobileLike = () => isIOSLike() || /Android/i.test(navigator.userAgent || "");

  const supportsWebScreenShare = () => {
    if (typeof navigator === "undefined" || !navigator.mediaDevices) return false;

    return typeof navigator.mediaDevices.getDisplayMedia === "function";
  };

  const buildToolbarButtons = () => {
    return [];
  };

  const escapeHtml = (value) =>
    String(value || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");

  const getInitials = (name) => {
    const cleaned = String(name || "").trim().replace(/\s+/g, " ");
    if (!cleaned) return "HV";
    const parts = cleaned.split(" ");
    if (parts.length === 1) {
      return cleaned.slice(0, 2).toUpperCase();
    }
    const first = parts[0].charAt(0) || "";
    const last = parts[parts.length - 1].charAt(0) || "";
    return (first + last).toUpperCase() || "HV";
  };

  const copyTextToClipboard = async (text) => {
    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(text);
      return;
    }

    const input = document.createElement("textarea");
    input.value = text;
    input.setAttribute("readonly", "");
    input.style.position = "fixed";
    input.style.opacity = "0";
    document.body.appendChild(input);
    input.select();
    document.execCommand("copy");
    document.body.removeChild(input);
  };

  const setupRoomMetaCopy = () => {
    const btn = document.getElementById("copyRoomMetaBtn");
    if (!btn || btn.dataset.bound) return;

    btn.dataset.bound = "1";
    btn.addEventListener("click", async () => {
      const roomId = String(cfg.roomId || "");
      const roomCode = document.getElementById("meetingRoomCode")?.textContent?.trim() || String(cfg.roomCode || "");
      const text = ["ID phòng: " + roomId, "Mã phòng: " + roomCode].join("\n");

      try {
        await copyTextToClipboard(text);
        showBreakToast("Đã sao chép ID và mã phòng.", "success");
      } catch (error) {
        showBreakToast("Không sao chép được thông tin phòng.", "error");
      }
    });
  };

  const ensureJitsiIframePermissions = () => {
    if (!container) return;

    const iframe = container.querySelector("iframe");

    if (!iframe) return;

    const desiredAllow = [
      "camera *",
      "microphone *",
      "display-capture *",
      "autoplay *",
      "clipboard-write *",
      "fullscreen *",
      "screen-wake-lock *",
      "speaker-selection *",
    ].join("; ");

    if (iframe.getAttribute("allow") !== desiredAllow) {
      iframe.setAttribute("allow", desiredAllow);
    }
  };

  const disconnectIframeObserver = () => {
    if (iframeObserver) {
      try {
        iframeObserver.disconnect();
      } catch (e) {
        /* ignore */
      }
      iframeObserver = null;
    }
  };

  const playRoomSpeakerTest = () => {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) {
      showBreakToast("Trình duyệt không hỗ trợ phát âm thanh thử loa.", "info");
      return;
    }
    try {
      const ctx = new AudioCtx();
      const now = ctx.currentTime;
      const playTone = (freq, offset, dur) => {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = "sine";
        osc.frequency.setValueAtTime(freq, now + offset);
        gain.gain.setValueAtTime(0.001, now + offset);
        gain.gain.exponentialRampToValueAtTime(0.18, now + offset + 0.03);
        gain.gain.exponentialRampToValueAtTime(0.001, now + offset + dur);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(now + offset);
        osc.stop(now + offset + dur + 0.02);
      };
      playTone(523.25, 0, 0.16);
      playTone(659.25, 0.16, 0.22);
      showBreakToast("Đang phát âm thanh thử loa… Nếu không nghe thấy, kiểm tra âm lượng hoặc tai nghe.", "info");
      window.setTimeout(() => {
        try { ctx.close(); } catch (e) { /* ignore */ }
      }, 650);
    } catch (e) {
      showBreakToast("Không phát được âm thanh thử loa.", "error");
    }
  };

  const showBreakToast = (message, type = "info") => {
    if (!breakToast || !message) return;
    const iconSvg =
      type === "error"
        ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="#DC2626"/><path d="M12 7.5V13M12 16.5H12.01" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round"/></svg>'
        : type === "success"
          ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="#16A34A"/><path d="M8.5 12.4L10.9 14.8L15.8 9.8" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
          : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="#0D99FF"/><path d="M12 11V16M12 8H12.01" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round"/></svg>';

    breakToast.innerHTML =
      '<span class="meeting-toast-icon" aria-hidden="true">' +
      iconSvg +
      "</span><span>" +
      escapeHtml(message) +
      "</span>";
    breakToast.dataset.type = type;
    breakToast.hidden = false;
    clearTimeout(breakToastTimer);
    breakToastTimer = setTimeout(() => {
      breakToast.hidden = true;
    }, 4500);
  };

  const formatElapsedClock = (totalSeconds) => {
    const sec = Math.max(0, Math.floor(totalSeconds));
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    return [h, m, s].map((v) => String(v).padStart(2, "0")).join(":");
  };

  const getEffectiveAudioMuted = () =>
    lastAudioMuted !== null
      ? Boolean(lastAudioMuted)
      : prejoinPrefs
        ? !prejoinPrefs.micOn
        : !cfg.isModerator;

  const getEffectiveVideoMuted = () =>
    lastVideoMuted !== null
      ? Boolean(lastVideoMuted)
      : prejoinPrefs
        ? !prejoinPrefs.camOn
        : false;

  const syncFloatingControlStates = () => {
    const audioMuted = getEffectiveAudioMuted();
    const videoMuted = getEffectiveVideoMuted();

    if (ctrlMicBtn) {
      ctrlMicBtn.classList.toggle("is-off", audioMuted);
      ctrlMicBtn.setAttribute("aria-pressed", audioMuted ? "true" : "false");
      ctrlMicBtn.title = audioMuted ? "Bật micro" : "Tắt micro";
    }
    if (ctrlCamBtn) {
      ctrlCamBtn.classList.toggle("is-off", videoMuted);
      ctrlCamBtn.setAttribute("aria-pressed", videoMuted ? "true" : "false");
      ctrlCamBtn.title = videoMuted ? "Bật camera" : "Tắt camera";
    }
    if (ctrlShareBtn) {
      ctrlShareBtn.classList.toggle("is-active", Boolean(localScreenSharing));
      ctrlShareBtn.setAttribute("aria-pressed", localScreenSharing ? "true" : "false");
      ctrlShareBtn.title = localScreenSharing ? "Dừng chia sẻ màn hình" : "Chia sẻ màn hình";
    }
    if (meetingShareBadge) {
      meetingShareBadge.hidden = !localScreenSharing;
    }
    if (ctrlChatBtn) {
      ctrlChatBtn.classList.toggle("is-active", Boolean(chatOpen));
      ctrlChatBtn.setAttribute("aria-pressed", chatOpen ? "true" : "false");
    }
    if (ctrlTileBtn) {
      ctrlTileBtn.classList.toggle("is-active", Boolean(tileViewEnabled));
      ctrlTileBtn.setAttribute("aria-pressed", tileViewEnabled ? "true" : "false");
    }
    if (ctrlRaiseHandBtn) {
      ctrlRaiseHandBtn.classList.toggle("is-active", Boolean(localHandRaised));
      ctrlRaiseHandBtn.setAttribute("aria-pressed", localHandRaised ? "true" : "false");
      ctrlRaiseHandBtn.title = localHandRaised ? "Hạ tay" : "Giơ tay phát biểu";
    }
    syncPipControlsState();
  };

  const closeSettingsPopover = () => {
    if (settingsPopoverEl) {
      settingsPopoverEl.hidden = true;
    }
    ctrlSettingsBtn?.classList.remove("is-active");
  };

  const openOrToggleSettingsPopover = async () => {
    if (!videoWrap) return;

    if (settingsPopoverEl && !settingsPopoverEl.hidden) {
      closeSettingsPopover();
      return;
    }

    if (!settingsPopoverEl) {
      settingsPopoverEl = document.createElement("div");
      settingsPopoverEl.className = "meeting-settings-popover";
      settingsPopoverEl.setAttribute("role", "dialog");
      settingsPopoverEl.setAttribute("aria-label", "Cài đặt thiết bị");
      settingsPopoverEl.innerHTML =
        '<div class="meeting-settings-head">' +
        "<strong>Cài đặt âm thanh &amp; hình ảnh</strong>" +
        '<button type="button" class="meeting-settings-close" aria-label="Đóng"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>' +
        "</div>" +
        '<div class="meeting-settings-field"><label for="roomSettingsMicSelect">Micro</label><select id="roomSettingsMicSelect"><option value="">Đang tải...</option></select></div>' +
        '<div class="meeting-settings-field"><label for="roomSettingsCamSelect">Camera</label><select id="roomSettingsCamSelect"><option value="">Đang tải...</option></select></div>' +
        '<div class="meeting-settings-field"><label for="roomSettingsOutSelect">Loa phát</label><select id="roomSettingsOutSelect"><option value="">Mặc định hệ thống</option></select></div>' +
        '<button type="button" class="meeting-settings-bg-btn" id="roomSettingsTestSpeakerBtn"><i class="fa-solid fa-volume-high" aria-hidden="true"></i><span>Thử âm thanh loa</span></button>' +
        '<button type="button" class="meeting-settings-bg-btn" id="roomSettingsVirtualBgBtn"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><span>Nền ảo / Làm mờ nền</span></button>';
      videoWrap.appendChild(settingsPopoverEl);

      settingsPopoverEl.querySelector(".meeting-settings-close")?.addEventListener("click", closeSettingsPopover);
      settingsPopoverEl.querySelector("#roomSettingsTestSpeakerBtn")?.addEventListener("click", () => {
        playRoomSpeakerTest();
      });
      settingsPopoverEl.querySelector("#roomSettingsVirtualBgBtn")?.addEventListener("click", () => {
        closeSettingsPopover();
        try {
          jitsiApi?.executeCommand("toggleVirtualBackgroundDialog");
        } catch (e) {
          showBreakToast("Không mở được tùy chọn nền ảo trên trình duyệt này.", "info");
        }
      });

      const micSel = settingsPopoverEl.querySelector("#roomSettingsMicSelect");
      const camSel = settingsPopoverEl.querySelector("#roomSettingsCamSelect");
      const outSel = settingsPopoverEl.querySelector("#roomSettingsOutSelect");

      micSel?.addEventListener("change", async () => {
        const opt = micSel.options[micSel.selectedIndex];
        if (!opt || !jitsiApi) return;
        const label = (opt.textContent || "").trim();
        try {
          await Promise.resolve(jitsiApi.setAudioInputDevice(label, opt.value || ""));
          selectedDevicePrefs.micLabel = label;
          showBreakToast("Đã chuyển micro sang " + (label || "thiết bị mới") + ".", "success");
        } catch (e) {
          showBreakToast("Không đổi được micro. Hãy kiểm tra kết nối thiết bị.", "error");
        }
      });

      camSel?.addEventListener("change", async () => {
        const opt = camSel.options[camSel.selectedIndex];
        if (!opt || !jitsiApi) return;
        const label = (opt.textContent || "").trim();
        try {
          await Promise.resolve(jitsiApi.setVideoInputDevice(label, opt.value || ""));
          selectedDevicePrefs.cameraLabel = label;
          showBreakToast("Đã chuyển camera sang " + (label || "thiết bị mới") + ".", "success");
        } catch (e) {
          showBreakToast("Không đổi được camera. Hãy kiểm tra kết nối thiết bị.", "error");
        }
      });

      outSel?.addEventListener("change", async () => {
        const opt = outSel.options[outSel.selectedIndex];
        if (!opt || !jitsiApi) return;
        const label = (opt.textContent || "").trim();
        try {
          await Promise.resolve(jitsiApi.setAudioOutputDevice(label, opt.value || ""));
          selectedDevicePrefs.speakerLabel = label;
          showBreakToast("Đã chuyển loa sang " + (label || "thiết bị mới") + ".", "success");
        } catch (e) {
          showBreakToast("Trình duyệt không hỗ trợ đổi loa đầu ra — hãy đổi loa trong cài đặt hệ thống.", "info");
        }
      });
    }

    settingsPopoverEl.hidden = false;
    ctrlSettingsBtn?.classList.add("is-active");

    const populateSelect = (selectEl, list, currentId, fallbackLabel, disabledMessage = "") => {
      if (!selectEl) return;
      selectEl.innerHTML = "";
      if (disabledMessage) {
        const opt = document.createElement("option");
        opt.value = "";
        opt.textContent = disabledMessage;
        selectEl.appendChild(opt);
        selectEl.disabled = true;
        return;
      }
      selectEl.disabled = false;
      if (!Array.isArray(list) || list.length === 0) {
        const opt = document.createElement("option");
        opt.value = "";
        opt.textContent = fallbackLabel;
        selectEl.appendChild(opt);
        return;
      }
      list.forEach((dev, idx) => {
        const opt = document.createElement("option");
        opt.value = dev.deviceId || "";
        opt.textContent = dev.label || fallbackLabel + " " + (idx + 1);
        if (currentId && dev.deviceId === currentId) {
          opt.selected = true;
        }
        selectEl.appendChild(opt);
      });
    };

    const supportsSinkId =
      typeof HTMLMediaElement !== "undefined" && typeof HTMLMediaElement.prototype.setSinkId === "function";

    try {
      const [avail, curr] = await Promise.all([
        jitsiApi && typeof jitsiApi.getAvailableDevices === "function" ? jitsiApi.getAvailableDevices() : {},
        jitsiApi && typeof jitsiApi.getCurrentDevices === "function" ? jitsiApi.getCurrentDevices() : {},
      ]);
      populateSelect(
        settingsPopoverEl.querySelector("#roomSettingsMicSelect"),
        avail.audioInput || [],
        curr?.audioInput?.deviceId || "",
        "Micro mặc định"
      );
      populateSelect(
        settingsPopoverEl.querySelector("#roomSettingsCamSelect"),
        avail.videoInput || [],
        curr?.videoInput?.deviceId || "",
        "Camera mặc định"
      );
      populateSelect(
        settingsPopoverEl.querySelector("#roomSettingsOutSelect"),
        avail.audioOutput || [],
        curr?.audioOutput?.deviceId || "",
        "Loa mặc định",
        supportsSinkId ? "" : "Loa mặc định của thiết bị"
      );
    } catch (e) {
      /* keep fallback options */
    }
  };

  const muteAllStudents = () => {
    if (!cfg.isModerator) return;
    if (!jitsiApi) {
      showBreakToast("Phòng video đang kết nối, vui lòng thử lại sau giây lát.", "info");
      return;
    }
    try {
      jitsiApi.executeCommand("muteEveryone", "audio");
      showBreakToast("Đã tắt mic tất cả học viên.", "success");
    } catch (e) {
      try {
        jitsiApi.executeCommand("muteEveryone");
        showBreakToast("Đã tắt mic tất cả học viên.", "success");
      } catch (err) {
        showBreakToast("Không tắt được mic cả lớp.", "error");
      }
    }
  };

  const resolveJitsiParticipantName = (participantId) => {
    if (!participantId || !jitsiApi) return "Học viên";
    try {
      if (typeof jitsiApi.getDisplayName === "function") {
        const name = String(jitsiApi.getDisplayName(participantId) || "").trim();
        if (name) return name;
      }
      if (typeof jitsiApi.getParticipantsInfo === "function") {
        const info = jitsiApi.getParticipantsInfo() || [];
        const match = info.find((item) => String(item.participantId || "") === String(participantId));
        if (match && (match.displayName || match.formattedDisplayName)) {
          return String(match.displayName || match.formattedDisplayName).trim();
        }
      }
    } catch (e) {
      /* ignore */
    }
    return "Học viên";
  };

  const renderRaisedHands = () => {
    if (!cfg.isModerator || !raisedHandsSection) return;
    const entries = [...raisedHandsMap.values()].sort((a, b) => (a.raisedAt || 0) - (b.raisedAt || 0));
    raisedHandsSection.hidden = entries.length === 0;
    raisedHandsSection.innerHTML = "";

    if (!entries.length) return;

    entries.forEach((entry) => {
      const card = document.createElement("div");
      card.className = "meeting-raised-card";
      card.dataset.participantId = entry.id;
      card.innerHTML =
        '<div class="meeting-raised-row">' +
        '<span class="meeting-raised-avatar">' +
        escapeHtml(entry.initials || getInitials(entry.name)) +
        "</span>" +
        '<div class="meeting-raised-meta">' +
        "<strong>" +
        escapeHtml(entry.name) +
        "</strong>" +
        "<small>Đang giơ tay</small>" +
        "</div>" +
        '<span class="meeting-raised-hand-ico" aria-hidden="true">' +
        '<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M18 11V6C18 4.9 17.1 4 16 4C14.9 4 14 4.9 14 6V10M14 10V4C14 2.9 13.1 2 12 2C10.9 2 10 2.9 10 4V10M10 10V5.5C10 4.4 9.1 3.5 8 3.5C6.9 3.5 6 4.4 6 5.5V14.5C6 18.64 9.36 22 13.5 22H14C17.87 22 21 18.87 21 15V9.5C21 8.4 20.1 7.5 19 7.5C18.45 7.5 18 7.95 18 8.5V11" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
        "</span>" +
        "</div>" +
        '<div class="meeting-raised-actions">' +
        '<button type="button" class="meeting-raised-allow-btn">Cho phát biểu</button>' +
        '<button type="button" class="meeting-raised-lower-btn">Hạ tay</button>' +
        "</div>";

      card.querySelector(".meeting-raised-allow-btn")?.addEventListener("click", () => {
        try {
          jitsiApi?.executeCommand("askToUnmute", entry.id);
        } catch (e) {
          /* ignore */
        }
        raisedHandsMap.delete(entry.id);
        renderRaisedHands();
        showBreakToast("Đã mời " + entry.name + " bật mic phát biểu.", "success");
      });

      card.querySelector(".meeting-raised-lower-btn")?.addEventListener("click", () => {
        try {
          jitsiApi?.executeCommand("lowerHand", entry.id);
        } catch (e) {
          /* ignore */
        }
        raisedHandsMap.delete(entry.id);
        renderRaisedHands();
        showBreakToast("Đã hạ tay của " + entry.name + ".", "info");
      });

      raisedHandsSection.appendChild(card);
    });
  };

  const openEndClassModal = () => {
    if (!cfg.isModerator || !endClassModalOverlay) return;
    closeSettingsPopover();
    endClassModalOverlay.hidden = false;
    window.setTimeout(() => {
      cancelEndClassBtn?.focus();
    }, 30);
  };

  const closeEndClassModal = () => {
    if (!endClassModalOverlay) return;
    endClassModalOverlay.hidden = true;
  };

  const parseServerTime = (value) => {
    if (!value) return null;
    const normalized = String(value).trim().replace(" ", "T");
    const date = new Date(normalized);
    return Number.isNaN(date.getTime()) ? null : date;
  };

  const formatBreakDuration = (startValue) => {
    const start = parseServerTime(startValue);
    if (!start) return "—";
    const sec = Math.max(0, Math.floor((Date.now() - start.getTime()) / 1000));
    const m = Math.floor(sec / 60);
    const s = sec % 60;
    if (m > 0) return m + " phút " + s + " giây";
    return s + " giây";
  };

  const roleLabel = (p) => {
    const roomRole = p.role || "";
    if (roomRole === "host") return "Chủ phòng · Giáo viên";
    if (roomRole === "moderator") return "Giáo viên";

    const userRole = p.userRole || "";
    if (userRole === "admin") return "Quản trị";
    if (userRole === "teacher") return "Giáo viên";

    return "Học viên";
  };

  const updateStudentBreakUi = () => {
    const onBreak = studentBreakOutAt !== null;

    if (breakOutBtn) breakOutBtn.hidden = onBreak;
    if (breakReturnBtn) breakReturnBtn.hidden = !onBreak;
    if (studentBreakStatus) studentBreakStatus.hidden = !onBreak;

    if (onBreak && studentBreakDuration) {
      studentBreakDuration.textContent = formatBreakDuration(studentBreakOutAt);
    }
  };

  const startBreakDurationTicker = () => {
    if (breakDurationTimer) return;
    breakDurationTimer = setInterval(() => {
      if (studentBreakOutAt && studentBreakDuration) {
        studentBreakDuration.textContent = formatBreakDuration(studentBreakOutAt);
      }
      if (cfg.isModerator && breakOutList && lastBreakouts.length) {
        breakOutList.querySelectorAll("[data-break-out-at]").forEach((el) => {
          const span = el.querySelector(".meeting-break-duration");
          if (span) span.textContent = formatBreakDuration(el.getAttribute("data-break-out-at"));
        });
      }
    }, 1000);
  };

  const renderBreakouts = (items) => {
    if (!cfg.isModerator || !breakOutList) return;

    lastBreakouts = items || [];

    if (breakOutPanel) breakOutPanel.hidden = !lastBreakouts.length;
    if (breakOutCount) breakOutCount.textContent = String(lastBreakouts.length);

    breakOutList.innerHTML = "";

    if (!lastBreakouts.length) return;

    lastBreakouts.forEach((p) => {
      const li = document.createElement("li");
      li.className = "meeting-break-item";
      li.setAttribute("data-break-out-at", p.breakOutAt || "");
      li.innerHTML =
        '<span class="meeting-break-avatar">' +
        (p.name || "?").charAt(0).toUpperCase() +
        '</span><div class="meeting-break-meta"><strong>' +
        (p.name || "—") +
        '</strong><small class="meeting-break-duration">' +
        formatBreakDuration(p.breakOutAt) +
        "</small></div>";
      breakOutList.appendChild(li);
    });

    startBreakDurationTicker();
  };

  const postJoinReview = async (requestId, action) => {
    const base = String(cfg.approveJoinBaseUrl || "").replace(/\/$/, "");

    if (!base || !requestId) {
      throw new Error("Thiếu cấu hình duyệt vào lớp.");
    }

    const suffix = action === "approve" ? "duyet" : "tu-choi";
    const body = new URLSearchParams();

    if (cfg.csrfName && cfg.csrfHash) {
      body.set(cfg.csrfName, cfg.csrfHash);
    }

    const res = await fetch(base + "/" + requestId + "/" + suffix, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded",
        "X-Requested-With": "XMLHttpRequest",
      },
      body: body.toString(),
    });

    const data = await res.json();

    if (!data.ok) {
      throw new Error(data.message || "Không xử lý được yêu cầu.");
    }

    return data;
  };

  const renderJoinRequests = (items) => {
    if (!cfg.isModerator || !cfg.waitingRoomEnabled || !joinRequestList) return;

    const rows = items || [];

    if (joinRequestsBox) {
      joinRequestsBox.hidden = rows.length === 0;
    }

    if (joinRequestCount) {
      joinRequestCount.textContent = String(rows.length);
      joinRequestCount.hidden = rows.length === 0;
    }

    joinRequestList.innerHTML = "";

    if (!rows.length) return;

    rows.forEach((row) => {
      const li = document.createElement("li");
      li.className = "meeting-join-request-item";
      const guestTag = row.isGuest ? ' <span class="meeting-join-request-guest">Nick ngoài</span>' : "";

      li.innerHTML =
        '<div class="meeting-join-request-meta"><strong>' +
        (row.name || "—") +
        guestTag +
        '</strong><small>Đang chờ duyệt</small></div>' +
        '<div class="meeting-join-request-actions">' +
        '<button type="button" class="btn btn-success btn-sm" data-join-action="approve" data-request-id="' +
        row.requestId +
        '">Duyệt</button>' +
        '<button type="button" class="btn btn-outline btn-sm text-danger" data-join-action="reject" data-request-id="' +
        row.requestId +
        '">Từ chối</button>' +
        "</div>";

      joinRequestList.appendChild(li);
    });

    joinRequestList.querySelectorAll("[data-join-action]").forEach((btn) => {
      if (btn.dataset.joinBound) return;
      btn.dataset.joinBound = "1";
      btn.addEventListener("click", async () => {
        const requestId = Number(btn.dataset.requestId || 0);
        const action = btn.dataset.joinAction;

        if (!requestId) return;

        btn.disabled = true;

        try {
          const data = await postJoinReview(requestId, action);
          showBreakToast(data.message || "Đã cập nhật yêu cầu.", action === "approve" ? "success" : "info");
          fetchParticipants();
        } catch (error) {
          showBreakToast(error.message || "Không xử lý được yêu cầu.", "error");
          btn.disabled = false;
        }
      });
    });
  };

  const sortParticipants = (items) => {
    return [...(items || [])].sort((a, b) => {
      const aBreak = Boolean(a.onBreak);
      const bBreak = Boolean(b.onBreak);
      if (aBreak !== bBreak) return aBreak ? -1 : 1;

      const aRole = a.role === "host" || a.role === "moderator" ? 0 : 1;
      const bRole = b.role === "host" || b.role === "moderator" ? 0 : 1;
      if (aRole !== bRole) return aRole - bRole;

      return String(a.name || "").localeCompare(String(b.name || ""), "vi");
    });
  };

  const renderAbsentStudents = (items) => {
    if (!absentSection || !absentStudentList) return;
    const rows = Array.isArray(items) ? items : [];
    lastAbsentStudents = rows;
    absentSection.hidden = rows.length === 0;
    if (absentCountLabel) {
      absentCountLabel.textContent = "Chưa vào lớp · " + rows.length;
    }
    absentStudentList.innerHTML = "";
    rows.forEach((student) => {
      const li = document.createElement("li");
      li.className = "meeting-absent-item";
      li.textContent = String(student.name || "—");
      absentStudentList.appendChild(li);
    });
  };

  const renderParticipants = (items, meta = {}) => {
    if (!participantList) return;

    if (meta && meta.enrolledCount !== undefined) {
      lastEnrolledCount = Math.max(0, Number(meta.enrolledCount || 0));
    }

    const sorted = sortParticipants(items);
    participantList.innerHTML = "";

    const micOnSvg =
      '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 15.5C14.21 15.5 16 13.71 16 11.5V6C16 3.79 14.21 2 12 2C9.79 2 8 3.79 8 6V11.5C8 13.71 9.79 15.5 12 15.5Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M4.35 9.65V11.35C4.35 15.57 7.78 19 12 19C16.22 19 19.65 15.57 19.65 11.35V9.65M12 19V22" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    const micOffSvg =
      '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M16 6.3V6C16 3.79 14.21 2 12 2C9.79 2 8 3.79 8 6V11M9.04 14.19C9.77 15 10.83 15.5 12 15.5C14.21 15.5 16 13.71 16 11.5V11M6.78 16.95C8.15 18.22 9.98 19 12 19C16.22 19 19.65 15.57 19.65 11.35V9.65M21.5 2.5L2.5 21.5M12 19V22" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';

    if (!sorted.length) {
      const empty = document.createElement("li");
      empty.className = "meeting-participant-empty";
      empty.textContent = "Chưa có ai trong phòng hoặc đang chờ kết nối.";
      participantList.appendChild(empty);
    } else {
      const selfAudioLive = !getEffectiveAudioMuted();
      const normalizedActiveSpeaker = activeSpeakerName.toLowerCase();
      sorted.forEach((p) => {
        const li = document.createElement("li");
        const isSelf = Number(p.userId) === Number(cfg.userId);
        const onBreak = Boolean(p.onBreak);
        const breakoutRoom = Number(p.breakoutRoom || 0);
        const isHostOrMod = p.role === "host" || p.role === "moderator";
        const initials = getInitials(p.name || "HV");
        const nameLower = String(p.name || "").trim().toLowerCase();
        const isSpeaking =
          !isSelf &&
          normalizedActiveSpeaker !== "" &&
          nameLower !== "" &&
          normalizedActiveSpeaker.includes(nameLower);

        let micIndicatorHtml = "";
        if (isSelf) {
          micIndicatorHtml =
            '<span class="meeting-participant-mic' +
            (selfAudioLive ? " is-live" : "") +
            '" title="' +
            (selfAudioLive ? "Micro của bạn đang bật" : "Micro của bạn đang tắt") +
            '" aria-hidden="true">' +
            (selfAudioLive ? micOnSvg : micOffSvg) +
            "</span>";
        } else if (isSpeaking) {
          micIndicatorHtml =
            '<span class="meeting-participant-mic is-live" title="Đang nói" aria-hidden="true">' +
            micOnSvg +
            "</span>";
        }

        li.className =
          "meeting-participant-item" +
          (isSelf ? " is-self" : "") +
          (onBreak ? " is-on-break" : "");
        li.innerHTML =
          '<span class="meeting-participant-avatar' +
          (isHostOrMod ? " meeting-participant-avatar--host" : "") +
          '">' +
          escapeHtml(initials) +
          '</span><div class="meeting-participant-meta"><strong>' +
          escapeHtml(p.name || "—") +
          (isSelf ? ' <em class="meeting-participant-you">(Bạn)</em>' : "") +
          (onBreak ? ' <span class="meeting-participant-break-tag">Ra ngoài</span>' : "") +
          (breakoutRoom > 0 ? ' <span class="meeting-participant-breakout-tag">Phòng ' + breakoutRoom + "</span>" : "") +
          "</strong><small>" +
          escapeHtml(roleLabel(p)) +
          (onBreak ? " · " + escapeHtml(formatBreakDuration(p.breakOutAt)) : "") +
          "</small></div>" +
          micIndicatorHtml;
        participantList.appendChild(li);
      });
    }

    if (participantCountLabel) {
      participantCountLabel.textContent = sorted.length + " người đang tham gia";
    }

    if (joinedFractionLabel) {
      if (lastEnrolledCount > 0) {
        const onlineStudents = sorted.filter((p) => p.role !== "host" && p.role !== "moderator").length;
        joinedFractionLabel.textContent = "Đã vào · " + onlineStudents + "/" + lastEnrolledCount;
      } else {
        joinedFractionLabel.textContent = "Đã vào · " + sorted.length;
      }
    }

    if (meta && Array.isArray(meta.absentStudents)) {
      renderAbsentStudents(meta.absentStudents);
    }
  };

  const syncSelfBreakState = (participants) => {
    if (cfg.isModerator) return;
    const self = (participants || []).find((p) => Number(p.userId) === Number(cfg.userId));
    if (self && self.onBreak && self.breakOutAt) {
      studentBreakOutAt = self.breakOutAt;
    } else if (!self || !self.onBreak) {
      studentBreakOutAt = null;
    }
    updateStudentBreakUi();
    startBreakDurationTicker();
  };

  const hasModeratorOnline = (participants) =>
    (participants || []).some((p) => p.role === "host" || p.role === "moderator");

  const isTeacherPresentInPoll = (data) => {
    const serverFlag = data.teacherInRoom !== undefined ? Boolean(data.teacherInRoom) : null;
    const moderatorOnline = hasModeratorOnline(data.participants);

    if (serverFlag === true || moderatorOnline) {
      return true;
    }

    if (serverFlag === false) {
      return false;
    }

    return moderatorOnline;
  };

  const roomReviewBackdrop = document.getElementById("snRoomReviewBackdrop");
  const roomReviewForm = document.getElementById("snRoomReviewForm");
  const roomReviewCloseBtn = document.getElementById("snRoomReviewCloseBtn");
  const roomReviewCancelBtn = document.getElementById("snRoomReviewCancelBtn");
  const roomReviewSubmitBtn = document.getElementById("snRoomReviewSubmitBtn");
  const roomReviewRatingInput = document.getElementById("snRoomReviewRatingInput");
  const roomReviewStarsGroup = document.getElementById("snRoomReviewStarsGroup");
  const roomReviewRatingCaption = document.getElementById("snRoomReviewRatingCaption");
  const roomReviewCommentInput = document.getElementById("snRoomReviewCommentInput");
  const roomReviewError = document.getElementById("snRoomReviewError");
  const topbarLeaveRoomLink = document.getElementById("topbarLeaveRoomLink");

  let roomReviewSessionEnded = Boolean(cfg.studentReview && cfg.studentReview.ended);
  let roomReviewCompleted = false;
  let roomReviewBypassSubmit = false;
  let roomReviewSelectedRating = 0;
  let roomReviewHoverRating = 0;
  let roomReviewSubmitting = false;

  const isSessionEndedForReview = () => {
    if (cfg.isModerator || !cfg.studentReview || !roomReviewBackdrop || !roomReviewForm) {
      return false;
    }
    if (roomReviewSessionEnded) return true;
    const endTs = Number(cfg.studentReview.end_ts || 0);
    return endTs > 0 && Math.floor(Date.now() / 1000) >= endTs;
  };

  const shouldPromptStudentReviewOnExit = () =>
    !roomReviewCompleted && isSessionEndedForReview();

  const proceedStudentExit = () => {
    roomReviewCompleted = true;
    roomReviewBypassSubmit = true;
    ignoreJitsiClose = true;
    if (roomReviewBackdrop) {
      roomReviewBackdrop.hidden = true;
    }
    cleanup();
    if (leaveForm) {
      leaveForm.submit();
    } else if (cfg.leaveUrl) {
      window.location.href = cfg.leaveUrl;
    } else if (cfg.dashboardUrl) {
      window.location.href = cfg.dashboardUrl;
    }
  };

  const openRoomReviewModal = () => {
    if (!roomReviewBackdrop || !roomReviewForm) {
      proceedStudentExit();
      return;
    }
    ignoreJitsiClose = true;
    if (roomReviewError) {
      roomReviewError.textContent = "";
      roomReviewError.hidden = true;
    }
    roomReviewBackdrop.hidden = false;
  };

  const requestStudentExit = (toastMessage = "") => {
    if (shouldPromptStudentReviewOnExit()) {
      if (toastMessage) {
        showBreakToast(toastMessage, "info");
      }
      openRoomReviewModal();
      return true;
    }
    proceedStudentExit();
    return false;
  };

  if (roomReviewBackdrop && roomReviewForm) {
    let ratingLabels = { 1: "Chưa hài lòng", 2: "Cần cải thiện", 3: "Bình thường", 4: "Hài lòng", 5: "Rất hài lòng" };
    try {
      const parsed = JSON.parse(roomReviewForm.getAttribute("data-rating-labels") || "{}");
      if (parsed && typeof parsed === "object") {
        ratingLabels = Object.assign(ratingLabels, parsed);
      }
    } catch (e) {}

    const starBtns = Array.from(roomReviewForm.querySelectorAll(".sn-review-star-btn"));
    const chipBtns = Array.from(roomReviewForm.querySelectorAll(".sn-review-chip"));

    const renderRoomReviewStars = () => {
      const display = roomReviewHoverRating > 0 ? roomReviewHoverRating : roomReviewSelectedRating;
      starBtns.forEach((btn) => {
        const val = parseInt(btn.getAttribute("data-star-value") || "0", 10);
        btn.classList.toggle("is-active", roomReviewSelectedRating > 0 && val <= roomReviewSelectedRating);
        btn.classList.toggle("is-preview", roomReviewHoverRating > 0 && val <= roomReviewHoverRating);
        btn.setAttribute("aria-checked", roomReviewSelectedRating === val ? "true" : "false");
      });
      if (roomReviewRatingCaption) {
        if (display > 0) {
          roomReviewRatingCaption.textContent = ratingLabels[display] || (display + "/5 sao");
          roomReviewRatingCaption.classList.add("is-selected");
        } else {
          roomReviewRatingCaption.textContent = "Chọn số sao";
          roomReviewRatingCaption.classList.remove("is-selected");
        }
      }
      if (roomReviewRatingInput) roomReviewRatingInput.value = String(roomReviewSelectedRating);
      if (roomReviewSubmitBtn && !roomReviewSubmitting) roomReviewSubmitBtn.disabled = roomReviewSelectedRating < 1;
    };

    starBtns.forEach((btn) => {
      const val = parseInt(btn.getAttribute("data-star-value") || "0", 10);
      btn.addEventListener("mouseenter", () => { roomReviewHoverRating = val; renderRoomReviewStars(); });
      btn.addEventListener("click", () => { roomReviewSelectedRating = val; renderRoomReviewStars(); });
    });
    roomReviewStarsGroup?.addEventListener("mouseleave", () => { roomReviewHoverRating = 0; renderRoomReviewStars(); });
    chipBtns.forEach((chip) => {
      chip.addEventListener("click", () => {
        const next = !chip.classList.contains("is-selected");
        chip.classList.toggle("is-selected", next);
        chip.setAttribute("aria-pressed", next ? "true" : "false");
      });
    });

    roomReviewCloseBtn?.addEventListener("click", proceedStudentExit);
    roomReviewCancelBtn?.addEventListener("click", proceedStudentExit);
    roomReviewBackdrop.addEventListener("click", (e) => {
      if (e.target === roomReviewBackdrop) proceedStudentExit();
    });

    roomReviewForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (roomReviewSubmitting) return;
      if (roomReviewSelectedRating < 1) {
        if (roomReviewError) {
          roomReviewError.textContent = "Vui lòng chọn số sao đánh giá.";
          roomReviewError.hidden = false;
        }
        return;
      }
      roomReviewSubmitting = true;
      if (roomReviewSubmitBtn) {
        roomReviewSubmitBtn.disabled = true;
        roomReviewSubmitBtn.textContent = "Đang gửi...";
      }
      const fd = new FormData();
      fd.append("_token", cfg.csrfHash || "");
      fd.append("rating", String(roomReviewSelectedRating));
      chipBtns.forEach((chip) => {
        if (chip.classList.contains("is-selected")) {
          fd.append("highlights[]", chip.getAttribute("data-highlight") || "");
        }
      });
      fd.append("comment", (roomReviewCommentInput?.value || "").trim());

      try {
        const res = await fetch(roomReviewForm.action, {
          method: "POST",
          headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
          credentials: "same-origin",
          body: fd,
        });
        const data = await res.json().catch(() => null);
        if (!res.ok || !data || data.ok === false) {
          if (roomReviewError) {
            roomReviewError.textContent = (data && data.message) || "Không thể gửi đánh giá lúc này.";
            roomReviewError.hidden = false;
          }
          roomReviewSubmitting = false;
          if (roomReviewSubmitBtn) {
            roomReviewSubmitBtn.disabled = false;
            roomReviewSubmitBtn.textContent = "Gửi đánh giá";
          }
          return;
        }
        showBreakToast("Cảm ơn bạn đã đánh giá buổi học!", "success");
        window.setTimeout(proceedStudentExit, 450);
      } catch (err) {
        if (roomReviewError) {
          roomReviewError.textContent = "Lỗi kết nối. Vui lòng thử lại hoặc bấm Để sau.";
          roomReviewError.hidden = false;
        }
        roomReviewSubmitting = false;
        if (roomReviewSubmitBtn) {
          roomReviewSubmitBtn.disabled = false;
          roomReviewSubmitBtn.textContent = "Gửi đánh giá";
        }
      }
    });
  }

  const redirectStudentToDashboard = (message) => {
    if (redirectingAfterTeacherLeft || cfg.isModerator) return;
    redirectingAfterTeacherLeft = true;
    roomReviewSessionEnded = true;
    if (shouldPromptStudentReviewOnExit()) {
      showBreakToast(message || "Buổi học đã kết thúc. Hãy đánh giá buổi học trước khi rời phòng nhé!", "info");
      openRoomReviewModal();
      return;
    }
    cleanup();
    showBreakToast(message || "Giáo viên đã rời phòng. Đang chuyển về trang chủ...", "info");
    window.setTimeout(() => {
      proceedStudentExit();
    }, 1500);
  };

  const checkTeacherPresence = (data) => {
    if (cfg.isModerator || redirectingAfterTeacherLeft) return;

    if (data && data.sessionEnded === true) {
      redirectStudentToDashboard("Giáo viên đã kết thúc buổi học. Bạn được chuyển về trang chủ.");
      return;
    }

    const teacherInRoom = isTeacherPresentInPoll(data);

    if (teacherInRoom) {
      teacherWasPresent = true;
      teacherAbsentStreak = 0;
      return;
    }

    if (!teacherWasPresent) {
      return;
    }

    // Không tự thoát học sinh khi đang trong phiên chia phòng thảo luận (giáo viên có thể đang chuyển phòng)
    if (isBreakoutActive(data.breakoutSession || lastBreakoutSession)) {
      teacherAbsentStreak = 0;
      return;
    }

    teacherAbsentStreak += 1;
    const requiredPolls = currentPollIntervalMs <= 4000 ? 8 : 4;

    if (teacherAbsentStreak < requiredPolls) {
      return;
    }

    redirectStudentToDashboard("Giáo viên đã kết thúc buổi học. Bạn được chuyển về trang chủ.");
  };

  const isBreakoutActive = (session) =>
    Boolean(session && session.active === true && Number(session.roomCount || 0) >= 2);

  const updateBreakoutBanner = (session) => {
    const active = isBreakoutActive(session);
    const myRoom = Number(session && session.myBreakoutRoom ? session.myBreakoutRoom : 0);

    if (breakoutActiveBanner) {
      if (cfg.isModerator) {
        breakoutActiveBanner.hidden = !active;
        if (active && breakoutActiveBannerText) {
          breakoutActiveBannerText.textContent = myRoom > 0
            ? "Bạn đang trò chuyện tại phòng " + myRoom
            : "Đang chia phòng — chọn phòng để vào trò chuyện với học viên";
        }
      } else {
        breakoutActiveBanner.hidden = !active || myRoom <= 0;
        if (active && breakoutActiveBannerText && myRoom > 0) {
          breakoutActiveBannerText.textContent = "Đang trong phòng thảo luận " + myRoom;
        }
      }
    }

    if (studentBreakoutStatus) {
      studentBreakoutStatus.hidden = !active || myRoom <= 0 || cfg.isModerator;
    }

    if (studentBreakoutRoomLabel && myRoom > 0) {
      studentBreakoutRoomLabel.textContent = String(myRoom);
    }
  };

  const renderBreakoutTeacherBar = (session) => {
    if (!cfg.isModerator || !breakoutTeacherBar || !breakoutTeacherBarRooms) return;

    const active = isBreakoutActive(session);
    breakoutTeacherBar.hidden = !active;

    if (!active) {
      breakoutTeacherBarRooms.innerHTML = "";
      return;
    }

    const myRoom = Number(session.myBreakoutRoom || 0);
    const rooms = Array.isArray(session.rooms) ? session.rooms : [];
    breakoutTeacherBarRooms.innerHTML = "";

    const addRoomChip = (index, label, count) => {
      const btn = document.createElement("button");
      btn.type = "button";
      btn.className =
        "meeting-breakout-teacher-bar__room" + (index === myRoom ? " is-active" : "");
      btn.innerHTML = label + (count >= 0 ? ' <small>(' + count + ")</small>" : "");
      btn.addEventListener("click", () => {
        if (index === myRoom) return;
        if (index === 0) {
          returnTeacherToMainRoom();
        } else {
          joinTeacherBreakoutRoom(index);
        }
      });
      breakoutTeacherBarRooms.appendChild(btn);
    };

    addRoomChip(0, "Phòng chính", -1);

    rooms.forEach((room) => {
      const index = Number(room.index || 0);
      if (index <= 0) return;
      addRoomChip(index, "Phòng " + index, Number(room.count || (room.members || []).length || 0));
    });
  };

  const renderBreakoutSession = (session) => {
    lastBreakoutSession = session || null;
    const active = isBreakoutActive(session);

    if (openBreakoutModalBtn) {
      openBreakoutModalBtn.hidden = active;
    }

    if (breakoutRoomsPanel) {
      breakoutRoomsPanel.hidden = !cfg.isModerator || !active;
    }

    updateBreakoutBanner(session);
    renderBreakoutTeacherBar(session);

    if (!cfg.isModerator || !breakoutRoomList) {
      return;
    }

    breakoutRoomList.innerHTML = "";

    if (!active) {
      if (breakoutSessionNote) breakoutSessionNote.textContent = "—";
      return;
    }

    const myRoom = Number(session.myBreakoutRoom || 0);
    const rooms = Array.isArray(session.rooms) ? session.rooms : [];

    if (breakoutSessionNote) {
      breakoutSessionNote.innerHTML =
        session.roomCount +
        " phòng · tối đa " +
        session.perRoomCapacity +
        " người/phòng. Bấm <strong>Vào trò chuyện</strong> để tham gia phòng và nói chuyện với học viên.";
    }

    const addMainRoomRow = () => {
      const backLi = document.createElement("li");
      backLi.className = "meeting-breakout-room-item" + (myRoom === 0 ? " is-current" : "");
      backLi.innerHTML =
        '<div class="meeting-breakout-room-head"><strong>Phòng chính</strong><button type="button" class="btn btn-ghost btn-sm" data-breakout-index="0">' +
        (myRoom === 0 ? "Đang ở đây" : "Vào trò chuyện") +
        "</button></div>";
      const joinBtn = backLi.querySelector("button[data-breakout-index]");
      if (joinBtn) {
        joinBtn.disabled = myRoom === 0;
        joinBtn.addEventListener("click", () => returnTeacherToMainRoom());
      }
      breakoutRoomList.appendChild(backLi);
    };

    addMainRoomRow();

    rooms.forEach((room) => {
      const index = Number(room.index || 0);
      const members = Array.isArray(room.members) ? room.members : [];
      const li = document.createElement("li");
      li.className = "meeting-breakout-room-item" + (index === myRoom ? " is-current" : "");

      const memberNames = members.length
        ? members.map((m) => m.name || "—").join(", ")
        : "Chưa có ai";

      li.innerHTML =
        '<div class="meeting-breakout-room-head"><strong>Phòng ' +
        index +
        " (" +
        (room.count || members.length) +
        ')</strong><button type="button" class="btn btn-ghost btn-sm" data-breakout-index="' +
        index +
        '">' +
        (index === myRoom ? "Đang ở đây" : "Vào trò chuyện") +
        '</button></div><ul class="meeting-breakout-room-members"><li>' +
        memberNames +
        "</li></ul>";

      const joinBtn = li.querySelector("button[data-breakout-index]");
      if (joinBtn) {
        joinBtn.disabled = index === myRoom;
        joinBtn.addEventListener("click", () => joinTeacherBreakoutRoom(index));
      }

      breakoutRoomList.appendChild(li);
    });
  };

  const getTargetBreakoutIndex = (session) => {
    if (!isBreakoutActive(session)) {
      return 0;
    }

    return Math.max(0, Number(session.myBreakoutRoom || 0));
  };

  const syncBreakoutFromPoll = async (session) => {
    renderBreakoutSession(session);

    const targetIndex = getTargetBreakoutIndex(session);

    if (targetIndex !== currentJitsiBreakoutIndex && !switchingJitsi) {
      await switchJitsiRoom(targetIndex);
    }

    const pollMs =
      isBreakoutActive(session) ? 4000 : cfg.waitingRoomEnabled && cfg.isModerator ? 4000 : 8000;
    currentPollIntervalMs = pollMs;

    if (participantsTimer) {
      clearInterval(participantsTimer);
    }

    participantsTimer = setInterval(fetchParticipants, pollMs);
  };

  const openBreakoutModal = async () => {
    if (breakoutModalOverlay) breakoutModalOverlay.hidden = false;
    updateBreakoutModeUi();
    await fetchParticipants();
    renderManualAssignList();
  };

  const closeBreakoutModal = () => {
    if (breakoutModalOverlay) breakoutModalOverlay.hidden = true;
  };

  const getBreakoutAssignMode = () => {
    const checked = document.querySelector('input[name="breakoutAssignMode"]:checked');
    return checked && checked.value === "manual" ? "manual" : "auto";
  };

  const getBreakoutStudents = () =>
    (lastParticipants || []).filter(
      (p) =>
        p.role === "participant" &&
        !p.onBreak &&
        Number(p.userId) !== Number(cfg.userId)
    );

  const updateBreakoutModeUi = () => {
    const isManual = getBreakoutAssignMode() === "manual";

    if (breakoutManualPanel) breakoutManualPanel.hidden = !isManual;
    if (breakoutCapacityField) breakoutCapacityField.hidden = isManual;

    if (breakoutModalDesc) {
      breakoutModalDesc.textContent = isManual
        ? "Chọn phòng cho từng học viên đang online. Học viên không được chọn sẽ ở lại phòng chính."
        : "Học viên sẽ tự động được phân ngẫu nhiên vào các phòng con. Bạn có thể vào từng phòng và kết thúc khi xong.";
    }
  };

  const buildBreakoutRoomOptions = (roomCount, selectedValue) => {
    let html = '<option value="">Phòng chính</option>';

    for (let i = 1; i <= roomCount; i += 1) {
      html +=
        '<option value="' +
        i +
        '"' +
        (Number(selectedValue) === i ? " selected" : "") +
        ">Phòng " +
        i +
        "</option>";
    }

    return html;
  };

  const renderManualAssignList = () => {
    if (!breakoutManualAssignList) return;

    const students = getBreakoutStudents();
    const roomCount = Math.max(2, Math.min(12, Number(breakoutRoomCountInput?.value || 0)));

    if (breakoutManualStudentCount) {
      breakoutManualStudentCount.textContent = students.length + " học viên online";
    }

    breakoutManualAssignList.innerHTML = "";

    if (!students.length) {
      breakoutManualAssignList.innerHTML =
        '<li class="meeting-breakout-manual-empty">Chưa có học viên online để phân phòng.</li>';
      return;
    }

    students.forEach((student) => {
      const userId = Number(student.userId || 0);
      if (userId <= 0) return;

      const selectedValue = manualBreakoutAssignments[userId] || "";
      const li = document.createElement("li");
      li.className = "meeting-breakout-manual-item";
      li.innerHTML =
        "<strong>" +
        (student.name || "Học viên") +
        '</strong><select data-breakout-user-id="' +
        userId +
        '">' +
        buildBreakoutRoomOptions(roomCount, selectedValue) +
        "</select>";

      const select = li.querySelector("select");
      select?.addEventListener("change", () => {
        const value = Number(select.value || 0);
        if (value > 0) {
          manualBreakoutAssignments[userId] = value;
        } else {
          delete manualBreakoutAssignments[userId];
        }
      });

      breakoutManualAssignList.appendChild(li);
    });
  };

  const collectManualAssignments = () => {
    const assignments = {};
    const roomCount = Math.max(2, Math.min(12, Number(breakoutRoomCountInput?.value || 0)));

    Object.entries(manualBreakoutAssignments).forEach(([userId, roomIndex]) => {
      const uid = Number(userId);
      const room = Number(roomIndex);

      if (uid > 0 && room >= 1 && room <= roomCount) {
        assignments[uid] = room;
      }
    });

    if (breakoutManualAssignList) {
      breakoutManualAssignList.querySelectorAll("select[data-breakout-user-id]").forEach((select) => {
        const uid = Number(select.getAttribute("data-breakout-user-id") || 0);
        const room = Number(select.value || 0);

        if (uid > 0 && room >= 1 && room <= roomCount) {
          assignments[uid] = room;
        }
      });
    }

    return assignments;
  };

  const startBreakoutSession = async () => {
    if (!cfg.breakoutStartUrl || !window.classroomPostForm) {
      showBreakToast("Chưa cấu hình chia phòng. Hãy tải lại trang.", "error");
      return;
    }

    const roomCount = Number(breakoutRoomCountInput?.value || 0);
    const perRoomCapacity = Number(breakoutCapacityInput?.value || 0);
    const assignMode = getBreakoutAssignMode();

    if (roomCount < 2) {
      showBreakToast("Nhập ít nhất 2 phòng.", "error");
      return;
    }

    if (assignMode === "auto" && perRoomCapacity < 2) {
      showBreakToast("Nhập ít nhất 2 người/phòng.", "error");
      return;
    }

    const payload = {
      room_count: String(roomCount),
      per_room_capacity: String(perRoomCapacity),
      assign_mode: assignMode,
    };

    if (assignMode === "manual") {
      const assignments = collectManualAssignments();

      if (Object.keys(assignments).length === 0) {
        showBreakToast("Chọn ít nhất một học viên vào phòng thảo luận.", "error");
        return;
      }

      payload.assignments = JSON.stringify(assignments);
    }

    if (startBreakoutBtn) startBreakoutBtn.disabled = true;

    try {
      const data = await window.classroomPostForm(cfg.breakoutStartUrl, payload);

      if (data.ok) {
        closeBreakoutModal();
        manualBreakoutAssignments = {};
        showBreakToast(data.message || "Đã bắt đầu chia phòng.", "success");
        await syncBreakoutFromPoll(data.breakoutSession || null);
        fetchParticipants();
      } else {
        showBreakToast(data.message || "Không chia được phòng.", "error");
      }
    } catch (e) {
      showBreakToast("Lỗi kết nối. Vui lòng thử lại.", "error");
    } finally {
      if (startBreakoutBtn) startBreakoutBtn.disabled = false;
    }
  };

  const endBreakoutSession = async () => {
    if (!cfg.breakoutEndUrl || !window.classroomPostForm) return;

    if (!window.confirm("Kết thúc chia phòng và đưa mọi người về phòng chính?")) {
      return;
    }

    if (endBreakoutBtn) endBreakoutBtn.disabled = true;

    try {
      const data = await window.classroomPostForm(cfg.breakoutEndUrl, {});

      if (data.ok) {
        showBreakToast(data.message || "Đã kết thúc chia phòng.", "success");
        await syncBreakoutFromPoll(data.breakoutSession || { active: false, myBreakoutRoom: 0 });
        fetchParticipants();
      } else {
        showBreakToast(data.message || "Không kết thúc được chia phòng.", "error");
      }
    } catch (e) {
      showBreakToast("Lỗi kết nối. Vui lòng thử lại.", "error");
    } finally {
      if (endBreakoutBtn) endBreakoutBtn.disabled = false;
    }
  };

  const joinTeacherBreakoutRoom = async (breakoutIndex) => {
    if (!cfg.breakoutJoinUrl || !window.classroomPostForm) return;

    try {
      const data = await window.classroomPostForm(cfg.breakoutJoinUrl, {
        breakout_index: String(breakoutIndex),
      });

      if (data.ok) {
        showBreakToast(data.message || "Đang chuyển vào phòng " + breakoutIndex + "...", "success");
        const session = data.breakoutSession || lastBreakoutSession;
        if (session) {
          session.myBreakoutRoom = breakoutIndex;
        }
        renderBreakoutSession(session);
        await switchJitsiRoom(breakoutIndex);
        fetchParticipants();
      } else {
        showBreakToast(data.message || "Không vào được phòng.", "error");
      }
    } catch (e) {
      showBreakToast("Lỗi kết nối. Vui lòng thử lại.", "error");
    }
  };

  const returnTeacherToMainRoom = async () => {
    if (!cfg.breakoutMainUrl || !window.classroomPostForm) return;

    try {
      const data = await window.classroomPostForm(cfg.breakoutMainUrl, {});

      if (data.ok) {
        showBreakToast(data.message || "Đang quay về phòng chính.", "success");
        const session = data.breakoutSession || lastBreakoutSession;
        if (session) {
          session.myBreakoutRoom = 0;
        }
        renderBreakoutSession(session);
        await switchJitsiRoom(0);
        fetchParticipants();
      } else {
        showBreakToast(data.message || "Không quay về được phòng chính.", "error");
      }
    } catch (e) {
      showBreakToast("Lỗi kết nối. Vui lòng thử lại.", "error");
    }
  };

  const fetchParticipants = async () => {
    if (!cfg.participantsUrl) return;

    try {
      const res = await fetch(cfg.participantsUrl, {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
      });
      const data = await res.json();
      if (data.ok) {
        lastParticipants = data.participants || [];
        renderParticipants(data.participants || [], {
          enrolledCount: data.enrolledCount,
          absentStudents: data.absentStudents,
        });
        renderBreakouts(data.breakouts || []);
        renderJoinRequests(data.pendingJoinRequests || []);
        syncSelfBreakState(data.participants || []);
        checkTeacherPresence(data);
        await syncBreakoutFromPoll(data.breakoutSession || null);
        return;
      }
      renderParticipants([]);
      renderBreakouts([]);
      renderJoinRequests([]);
    } catch (e) {
      if (participantList) {
        participantList.innerHTML =
          '<li class="meeting-participant-empty">Không tải được danh sách. Nhấn làm mới để thử lại.</li>';
      }
    }
  };

  const requestBreakOut = async () => {
    if (!cfg.breakOutUrl) {
      showBreakToast("Chưa cấu hình xin ra ngoài. Hãy tải lại trang.", "error");
      return;
    }
    if (!window.classroomPostForm) {
      showBreakToast("Lỗi hệ thống. Hãy tải lại trang.", "error");
      return;
    }

    const originalLabel = breakOutBtn?.querySelector("span")?.textContent || "Xin ra ngoài";
    if (breakOutBtn) {
      breakOutBtn.disabled = true;
      const label = breakOutBtn.querySelector("span");
      if (label) label.textContent = "Đang gửi...";
    }

    try {
      const data = await window.classroomPostForm(cfg.breakOutUrl, {});
      if (data.ok) {
        studentBreakOutAt = data.breakOutAt || new Date().toISOString().slice(0, 19).replace("T", " ");
        updateStudentBreakUi();
        startBreakDurationTicker();
        fetchParticipants();
        showBreakToast(data.message || "Đã báo giáo viên bạn xin ra ngoài.", "success");
      } else {
        showBreakToast(data.message || "Không gửi được yêu cầu xin ra ngoài.", "error");
      }
    } catch (e) {
      showBreakToast("Lỗi kết nối. Vui lòng thử lại.", "error");
    } finally {
      if (breakOutBtn) {
        breakOutBtn.disabled = false;
        const label = breakOutBtn.querySelector("span");
        if (label) label.textContent = originalLabel;
      }
    }
  };

  const returnFromBreak = async () => {
    if (!cfg.breakReturnUrl) {
      showBreakToast("Chưa cấu hình quay lại. Hãy tải lại trang.", "error");
      return;
    }
    if (!window.classroomPostForm) {
      showBreakToast("Lỗi hệ thống. Hãy tải lại trang.", "error");
      return;
    }

    const originalLabel = breakReturnBtn?.querySelector("span")?.textContent || "Đã quay lại";
    if (breakReturnBtn) {
      breakReturnBtn.disabled = true;
      const label = breakReturnBtn.querySelector("span");
      if (label) label.textContent = "Đang gửi...";
    }

    try {
      const data = await window.classroomPostForm(cfg.breakReturnUrl, {});
      if (data.ok) {
        studentBreakOutAt = null;
        updateStudentBreakUi();
        fetchParticipants();
        showBreakToast(data.message || "Đã báo giáo viên bạn quay lại lớp.", "success");
      } else {
        showBreakToast(data.message || "Không gửi được thông báo quay lại.", "error");
      }
    } catch (e) {
      showBreakToast("Lỗi kết nối. Vui lòng thử lại.", "error");
    } finally {
      if (breakReturnBtn) {
        breakReturnBtn.disabled = false;
        const label = breakReturnBtn.querySelector("span");
        if (label) label.textContent = originalLabel;
      }
    }
  };

  const pingPresence = async () => {
    if (!cfg.pingUrl) return;

    try {
      const body = new URLSearchParams();
      body.set(cfg.csrfName, window.getClassroomCsrfToken ? window.getClassroomCsrfToken() : cfg.csrfHash);
      const res = await fetch(cfg.pingUrl, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: body.toString(),
      });
      const data = await res.json();
      if (window.syncClassroomCsrf) window.syncClassroomCsrf(data);
    } catch (e) {
      /* ignore */
    }
  };

  const focusParticipantsPanel = () => {
    document.querySelectorAll(".meeting-sidebar-tab").forEach((btn) => {
      const active = btn.dataset.tab === "participants";
      btn.classList.toggle("is-active", active);
      btn.setAttribute("aria-selected", active ? "true" : "false");
    });
    document.querySelectorAll(".meeting-sidebar-panel").forEach((panel) => {
      panel.classList.toggle("is-active", panel.dataset.panel === "participants");
    });
  };

  const exitBrowserFullscreen = () => {
    try {
      if (document.fullscreenElement) {
        document.exitFullscreen();
      }
    } catch (e) {
      /* ignore */
    }
  };

  const syncAutoPipHandler = () => {
    if (!("mediaSession" in navigator) || typeof navigator.mediaSession.setActionHandler !== "function") {
      return;
    }
    try {
      if (cfg.isModerator && localScreenSharing && supportsDocumentPip()) {
        navigator.mediaSession.setActionHandler("enterpictureinpicture", () => {
          if (localScreenSharing && !isMeetingPipOpen()) {
            openMeetingPip();
          }
        });
      } else {
        navigator.mediaSession.setActionHandler("enterpictureinpicture", null);
      }
    } catch (e) {
      /* ignore unsupported mediaSession action */
    }
  };

  const stopPipSlidePreview = () => {
    if (pipSlideTimer) {
      clearInterval(pipSlideTimer);
      pipSlideTimer = null;
    }
    pipSlideCaptureInFlight = false;
  };

  const capturePipSlideFrame = async () => {
    if (!isMeetingPipOpen() || !(localScreenSharing || remoteScreenSharing)) {
      stopPipSlidePreview();
      return;
    }
    if (pipSlideCaptureInFlight || !jitsiApi || typeof jitsiApi.captureLargeVideoScreenshot !== "function") {
      return;
    }
    pipSlideCaptureInFlight = true;
    try {
      const res = await jitsiApi.captureLargeVideoScreenshot();
      const dataUrl = res && typeof res.dataURL === "string" ? res.dataURL : "";
      if (dataUrl && pipSlideImg && isMeetingPipOpen()) {
        pipSlideImg.src = dataUrl;
        pipSlideImg.hidden = false;
        if (pipSlidePlaceholder) {
          pipSlidePlaceholder.hidden = true;
        }
      }
    } catch (e) {
      /* ignore transient screenshot errors */
    } finally {
      pipSlideCaptureInFlight = false;
    }
  };

  const syncPipSharePreview = () => {
    const active = localScreenSharing || remoteScreenSharing;
    if (!isMeetingPipOpen() || !pipShareSection) {
      stopPipSlidePreview();
      return;
    }

    pipShareSection.hidden = !active;
    if (pipShareStatusLabel) {
      pipShareStatusLabel.textContent = localScreenSharing
        ? "Trình chiếu (Bạn đang chia sẻ)"
        : "Đang chia sẻ màn hình";
    }
    if (pipStopShareBtn) {
      pipStopShareBtn.hidden = !localScreenSharing;
    }

    if (active) {
      if (!pipSlideTimer) {
        capturePipSlideFrame();
        pipSlideTimer = setInterval(capturePipSlideFrame, 1000);
      }
    } else {
      stopPipSlidePreview();
      if (pipSlideImg) {
        pipSlideImg.hidden = true;
        pipSlideImg.removeAttribute("src");
      }
      if (pipSlidePlaceholder) {
        pipSlidePlaceholder.hidden = false;
      }
    }
  };

  const syncPipControlsState = () => {
    if (!isMeetingPipOpen()) return;
    const audioMuted = getEffectiveAudioMuted();
    const videoMuted = getEffectiveVideoMuted();

    if (pipMicBtn) {
      pipMicBtn.classList.toggle("is-off", audioMuted);
      pipMicBtn.setAttribute("aria-pressed", audioMuted ? "true" : "false");
      pipMicBtn.title = audioMuted ? "Bật micro" : "Tắt micro";
      const icon = pipMicBtn.querySelector("i");
      if (icon) icon.className = audioMuted ? "fa-solid fa-microphone-slash" : "fa-solid fa-microphone";
    }
    if (pipCamBtn) {
      pipCamBtn.classList.toggle("is-off", videoMuted);
      pipCamBtn.setAttribute("aria-pressed", videoMuted ? "true" : "false");
      pipCamBtn.title = videoMuted ? "Bật camera" : "Tắt camera";
      const icon = pipCamBtn.querySelector("i");
      if (icon) icon.className = videoMuted ? "fa-solid fa-video-slash" : "fa-solid fa-video";
    }
    if (pipShareBtn) {
      pipShareBtn.classList.toggle("is-active", Boolean(localScreenSharing));
      pipShareBtn.setAttribute("aria-pressed", localScreenSharing ? "true" : "false");
      pipShareBtn.title = localScreenSharing ? "Dừng chia sẻ màn hình" : "Chia sẻ màn hình";
    }
  };

  const syncScreenShareLayout = () => {
    const active = localScreenSharing || remoteScreenSharing;
    if (meetingShell) {
      meetingShell.classList.toggle("is-screen-sharing", active);
    }
    if (meetingPipPrompt) {
      meetingPipPrompt.hidden = !(localScreenSharing && supportsDocumentPip() && !isMeetingPipOpen());
    }
    syncFloatingControlStates();
    syncAutoPipHandler();
    syncPipSharePreview();
    if (active) {
      exitBrowserFullscreen();
      focusParticipantsPanel();
    }
  };

  const isMeetingPipOpen = () => Boolean(pipWindow && !pipWindow.closed);

  const copyStylesToPip = (targetDoc) => {
    [...document.styleSheets].forEach((styleSheet) => {
      try {
        const cssRules = [...styleSheet.cssRules].map((rule) => rule.cssText).join("");
        const style = targetDoc.createElement("style");
        style.textContent = cssRules;
        targetDoc.head.appendChild(style);
      } catch (e) {
        const link = targetDoc.createElement("link");
        link.rel = "stylesheet";
        link.type = styleSheet.type || "text/css";
        if (styleSheet.media && styleSheet.media.mediaText) {
          link.media = styleSheet.media.mediaText;
        }
        if (styleSheet.href) {
          link.href = styleSheet.href;
          targetDoc.head.appendChild(link);
        }
      }
    });
  };

  const updateMeetingPipButton = () => {
    if (!toggleMeetingPipBtn) return;
    toggleMeetingPipBtn.hidden = false;
    toggleMeetingPipBtn.classList.toggle("is-on", isMeetingPipOpen());
    toggleMeetingPipBtn.classList.toggle("is-unsupported", !supportsDocumentPip());
    const label = toggleMeetingPipBtn.querySelector(".meeting-pip-btn__text, span");
    if (label) {
      label.textContent = isMeetingPipOpen() ? "Hiện PiP" : "PiP";
    }
    toggleMeetingPipBtn.title = !supportsDocumentPip()
      ? "Trình duyệt không hỗ trợ Document PiP (cần Chrome/Edge)"
      : isMeetingPipOpen()
        ? "Đưa cửa sổ theo dõi lớp (PiP) lên trên"
        : "Mở danh sách lớp ở cửa sổ PiP (Jitsi giữ nguyên trên trang chính)";
  };

  const restoreSidebarFromPip = () => {
    stopPipSlidePreview();
    pipShareSection = null;
    pipShareStatusLabel = null;
    pipStopShareBtn = null;
    pipSlideImg = null;
    pipSlidePlaceholder = null;
    pipMicBtn = null;
    pipCamBtn = null;
    pipShareBtn = null;
    pipMuteAllBtn = null;
    pipEndBtn = null;

    if (!meetingSidebar) return;

    if (pipSidebarPlaceholder && pipSidebarPlaceholder.parentNode) {
      pipSidebarPlaceholder.replaceWith(meetingSidebar);
    } else if (meetingShell && meetingSidebar.ownerDocument !== document) {
      const body = meetingShell.querySelector(".meeting-body");
      if (body) body.appendChild(meetingSidebar);
    }

    pipSidebarPlaceholder = null;
    pipWindow = null;
    if (meetingShell) meetingShell.classList.remove("is-pip-active");

    if (meetingPipPrompt) {
      meetingPipPrompt.hidden = !(localScreenSharing && supportsDocumentPip());
    }
    updateMeetingPipButton();
  };

  const closeMeetingPip = () => {
    if (!pipWindow || pipWindow.closed) {
      restoreSidebarFromPip();
      return;
    }
    try {
      pipWindow.close();
    } catch (e) {
      restoreSidebarFromPip();
    }
  };

  const focusMeetingPip = () => {
    if (!pipWindow || pipWindow.closed) return false;
    try {
      pipWindow.focus();
      return true;
    } catch (e) {
      return false;
    }
  };

  const openMeetingPip = async () => {
    if (!meetingSidebar) return;
    if (!supportsDocumentPip()) {
      window.alert("Trình duyệt không hỗ trợ Document Picture-in-Picture. Hãy dùng Chrome hoặc Edge mới.");
      return;
    }
    if (isMeetingPipOpen()) {
      focusMeetingPip();
      return;
    }

    try {
      pipWindow = await window.documentPictureInPicture.requestWindow({
        width: 380,
        height: 720,
        preferInitialWindowPlacement: true,
      });
    } catch (err) {
      window.alert(err && err.message ? err.message : "Không mở được cửa sổ PiP.");
      return;
    }

    copyStylesToPip(pipWindow.document);
    pipWindow.document.documentElement.lang = "vi";
    pipWindow.document.documentElement.style.height = "100%";
    pipWindow.document.title = (cfg.roomTitle || "Phòng học") + " · Theo dõi lớp";
    pipWindow.document.body.className = "cr-body page-classroom-room meeting-pip-body meeting-pip-body--sidebar";
    pipWindow.document.body.style.margin = "0";
    pipWindow.document.body.style.height = "100%";
    pipWindow.document.body.style.minHeight = "100%";
    pipWindow.document.body.style.background = "#101820";
    pipWindow.document.body.style.overflow = "hidden";

    const pipDoc = pipWindow.document;
    const pipLayout = pipDoc.createElement("div");
    pipLayout.className = "meeting-pip-layout";

    // 1. Khối preview slide đang chia sẻ (tự động cập nhật khi trượt slide)
    pipShareSection = pipDoc.createElement("section");
    pipShareSection.className = "meeting-pip-share-section";
    pipShareSection.setAttribute("aria-label", "Xem trước slide đang chia sẻ");
    pipShareSection.hidden = !(localScreenSharing || remoteScreenSharing);
    pipShareSection.innerHTML =
      '<div class="meeting-pip-share-bar">' +
        '<span class="meeting-pip-share-status">' +
          '<span class="meeting-pip-share-dot" aria-hidden="true"></span>' +
          '<span class="meeting-pip-share-label">Trình chiếu (Bạn đang chia sẻ)</span>' +
        '</span>' +
        '<button type="button" class="meeting-pip-stop-share-btn" title="Dừng chia sẻ màn hình">Dừng chia sẻ</button>' +
      '</div>' +
      '<div class="meeting-pip-slide-stage">' +
        '<img class="meeting-pip-slide-img" alt="Slide đang chia sẻ" hidden>' +
        '<div class="meeting-pip-slide-placeholder">' +
          '<i class="fa-solid fa-display" aria-hidden="true"></i>' +
          '<span>Đang tải khung hình slide…</span>' +
        '</div>' +
      '</div>';

    pipShareStatusLabel = pipShareSection.querySelector(".meeting-pip-share-label");
    pipStopShareBtn = pipShareSection.querySelector(".meeting-pip-stop-share-btn");
    pipSlideImg = pipShareSection.querySelector(".meeting-pip-slide-img");
    pipSlidePlaceholder = pipShareSection.querySelector(".meeting-pip-slide-placeholder");

    if (pipStopShareBtn) {
      pipStopShareBtn.addEventListener("click", () => {
        if (!jitsiApi) return;
        try {
          jitsiApi.executeCommand("toggleShareScreen");
        } catch (e) {
          /* ignore */
        }
      });
    }

    // 2. Khung danh sách học viên / câu hỏi
    const pipSidebarSlot = pipDoc.createElement("div");
    pipSidebarSlot.className = "meeting-pip-sidebar-slot";

    pipSidebarPlaceholder = document.createElement("div");
    pipSidebarPlaceholder.className = "meeting-sidebar-pip-placeholder";
    pipSidebarPlaceholder.innerHTML =
      '<div class="meeting-sidebar-pip-placeholder__card">' +
      '<i class="fa-solid fa-users" aria-hidden="true"></i>' +
      "<strong>Danh sách lớp đang ở cửa sổ PiP</strong>" +
      "<p>Jitsi vẫn chạy trên trang chính (không đăng nhập lại). Bấm <em>Hiện PiP</em> trên header để đưa cửa sổ lên khi đang mở PowerPoint.</p>" +
      '<button type="button" class="btn btn-sunny btn-sm" id="focusMeetingPipBtn">Hiện cửa sổ PiP</button>' +
      '<button type="button" class="btn btn-ghost btn-sm" id="closeMeetingPipFromMainBtn">Đóng PiP</button>' +
      "</div>";
    meetingSidebar.after(pipSidebarPlaceholder);
    pipSidebarSlot.appendChild(meetingSidebar);

    // 3. Thanh điều khiển nhanh ở đáy PiP (Mic, Cam, Chia sẻ, Tắt mic cả lớp, Kết thúc)
    const pipControls = pipDoc.createElement("div");
    pipControls.className = "meeting-pip-controls";
    pipControls.innerHTML =
      '<button type="button" class="meeting-pip-ctrl-btn" data-pip-mic title="Bật / tắt micro" aria-label="Bật / tắt micro"><i class="fa-solid fa-microphone" aria-hidden="true"></i></button>' +
      '<button type="button" class="meeting-pip-ctrl-btn" data-pip-cam title="Bật / tắt camera" aria-label="Bật / tắt camera"><i class="fa-solid fa-video" aria-hidden="true"></i></button>' +
      '<button type="button" class="meeting-pip-ctrl-btn" data-pip-share title="Chia sẻ / dừng chia sẻ màn hình" aria-label="Chia sẻ màn hình"><i class="fa-solid fa-desktop" aria-hidden="true"></i></button>' +
      (cfg.isModerator
        ? '<button type="button" class="meeting-pip-ctrl-btn" data-pip-mute-all title="Tắt mic cả lớp" aria-label="Tắt mic cả lớp"><i class="fa-solid fa-volume-xmark" aria-hidden="true"></i></button>'
        : "") +
      '<button type="button" class="meeting-pip-ctrl-btn is-danger" data-pip-end title="' + (cfg.isModerator ? "Quay lại lớp để kết thúc" : "Rời phòng") + '" aria-label="' + (cfg.isModerator ? "Kết thúc lớp" : "Rời phòng") + '"><i class="fa-solid fa-phone-slash" aria-hidden="true"></i></button>';

    pipMicBtn = pipControls.querySelector("[data-pip-mic]");
    pipCamBtn = pipControls.querySelector("[data-pip-cam]");
    pipShareBtn = pipControls.querySelector("[data-pip-share]");
    pipMuteAllBtn = pipControls.querySelector("[data-pip-mute-all]");
    pipEndBtn = pipControls.querySelector("[data-pip-end]");

    pipMicBtn?.addEventListener("click", () => {
      try { jitsiApi?.executeCommand("toggleAudio"); } catch (e) { /* ignore */ }
    });
    pipCamBtn?.addEventListener("click", () => {
      try { jitsiApi?.executeCommand("toggleVideo"); } catch (e) { /* ignore */ }
    });
    pipShareBtn?.addEventListener("click", () => {
      try { jitsiApi?.executeCommand("toggleShareScreen"); } catch (e) { /* ignore */ }
    });
    pipMuteAllBtn?.addEventListener("click", () => {
      muteAllStudents();
    });
    pipEndBtn?.addEventListener("click", () => {
      if (cfg.isModerator) {
        try { window.focus(); } catch (e) { /* ignore */ }
        openEndClassModal();
        closeMeetingPip();
      } else {
        ctrlLeaveRoomBtn?.click();
      }
    });

    pipLayout.appendChild(pipShareSection);
    pipLayout.appendChild(pipSidebarSlot);
    pipLayout.appendChild(pipControls);
    pipDoc.body.appendChild(pipLayout);
    if (meetingShell) meetingShell.classList.add("is-pip-active");

    const focusBtn = pipSidebarPlaceholder.querySelector("#focusMeetingPipBtn");
    const closeBtn = pipSidebarPlaceholder.querySelector("#closeMeetingPipFromMainBtn");
    if (focusBtn) {
      focusBtn.addEventListener("click", () => focusMeetingPip());
    }
    if (closeBtn) {
      closeBtn.addEventListener("click", () => closeMeetingPip());
    }

    pipWindow.addEventListener("pagehide", () => {
      restoreSidebarFromPip();
    });

    if (meetingPipPrompt) meetingPipPrompt.hidden = true;
    syncPipControlsState();
    syncPipSharePreview();
    updateMeetingPipButton();
  };

  const toggleMeetingPip = async () => {
    if (isMeetingPipOpen()) {
      focusMeetingPip();
      return;
    }
    await openMeetingPip();
  };

  const attachScreenShareListeners = (api) => {
    if (!api) return;

    api.addListener("screenSharingStatusChanged", (payload) => {
      localScreenSharing = Boolean(payload && payload.on);
      syncScreenShareLayout();
      annotationBridge?.onScreenShareStateChange({
        localSharing: localScreenSharing,
        remoteSharing: remoteScreenSharing,
        sharerIds: remoteScreenSharerIds,
      });
    });

    api.addListener("contentSharingParticipantsChanged", (participants) => {
      const list = Array.isArray(participants)
        ? participants
        : Array.isArray(participants && participants.data)
          ? participants.data
          : [];
      remoteScreenSharerIds = list.map((id) => String(id || "")).filter(Boolean);
      remoteScreenSharing = remoteScreenSharerIds.length > 0;
      syncScreenShareLayout();
      annotationBridge?.onScreenShareStateChange({
        localSharing: localScreenSharing,
        remoteSharing: remoteScreenSharing,
        sharerIds: remoteScreenSharerIds,
      });
    });
  };

  const cleanup = () => {
    clearInterval(pingTimer);
    clearInterval(participantsTimer);
    clearInterval(breakDurationTimer);
    clearTimeout(breakToastTimer);
    stopPipSlidePreview();
    disconnectIframeObserver();
    if ("mediaSession" in navigator && typeof navigator.mediaSession.setActionHandler === "function") {
      try { navigator.mediaSession.setActionHandler("enterpictureinpicture", null); } catch (e) { /* ignore */ }
    }
    closeSettingsPopover();
    closeMeetingPip();
    annotationBridge?.destroy();
    if (jitsiApi) {
      try {
        jitsiApi.dispose();
      } catch (e) {
        /* ignore */
      }
    }
  };

  const buildJitsiOptions = (roomName, jwt, breakoutIndex = 0) => {
    const userInfo = { displayName };
    if (userEmail) userInfo.email = userEmail;

    let subject = cfg.roomTitle || "Lớp học online";
    if (breakoutIndex > 0) {
      subject += " — Phòng thảo luận " + breakoutIndex;
    }

    const startAudioMuted = lastAudioMuted !== null
      ? lastAudioMuted
      : (prejoinPrefs ? !prejoinPrefs.micOn : (cfg.isModerator ? false : true));
    const startVideoMuted = lastVideoMuted !== null
      ? lastVideoMuted
      : (prejoinPrefs ? !prejoinPrefs.camOn : false);

    const options = {
      roomName,
      parentNode: container,
      width: "100%",
      height: "100%",
      userInfo,
      configOverwrite: {
        prejoinPageEnabled: false,
        prejoinConfig: {
          enabled: false,
          hideDisplayName: true,
          hideExtraJoinButtons: true,
        },
        requireDisplayName: false,
        readOnlyName: true,
        enableWelcomePage: false,
        enableClosePage: false,
        disableDeepLinking: true,
        enableInsecureRoomNameWarning: false,
        enableLobby: false,
        disableThirdPartyRequests: true,
        disableProfile: true,
        hideEmailInSettings: true,
        defaultLanguage: "vi",
        subject,
        p2p: {
          enabled: false,
        },
        disableFilmstrip: false,
        disableResponsiveTiles: false,
        enableNoAudioDetection: true,
        enableTalkWhileMuted: true,
        disableAudioLevels: false,
        enableNoisyMicDetection: false,
        disableAP: false,
        disableAEC: false,
        disableNS: false,
        disableAGC: false,
        enableOpusRed: true,
        websocketKeepAlive: 10000,
        disabledNotifications: [
          "notify.noisyMic",
        ],
        audioQuality: {
          stereo: false,
          enableOpusDtx: false,
        },
        resolution: 720,
        constraints: {
          video: {
            height: { ideal: 720, max: 720, min: 240 },
          },
        },
        startWithAudioMuted: startAudioMuted,
        startWithVideoMuted: startVideoMuted,
        analytics: { disabled: true },
        disableFullscreen: false,
        disableScreensharing: false,
        toolbarButtons: buildToolbarButtons(),
      },
      interfaceConfigOverwrite: {
        APP_NAME: "Phòng học SUNNY",
        DISABLE_FILMSTRIP: false,
        DISABLE_FULLSCREEN: false,
        SHOW_JITSI_WATERMARK: false,
        SHOW_WATERMARK_FOR_GUESTS: false,
        SHOW_BRAND_WATERMARK: false,
        MOBILE_APP_PROMO: false,
        SHOW_PROMOTIONAL_CLOSE_PAGE: false,
        HIDE_INVITE_MORE_HEADER: true,
        AUTHENTICATION_ENABLE: false,
        TOOLBAR_BUTTONS: buildToolbarButtons(),
        SETTINGS_SECTIONS: ["devices", "language", "moderator", "sounds", "videoquality"],
        DEFAULT_BACKGROUND: "#1a2332",
      },
    };

    if (selectedDevicePrefs.micLabel || selectedDevicePrefs.cameraLabel || selectedDevicePrefs.speakerLabel) {
      options.devices = {};
      if (selectedDevicePrefs.micLabel) options.devices.audioInput = selectedDevicePrefs.micLabel;
      if (selectedDevicePrefs.cameraLabel) options.devices.videoInput = selectedDevicePrefs.cameraLabel;
      if (selectedDevicePrefs.speakerLabel) options.devices.audioOutput = selectedDevicePrefs.speakerLabel;
    }

    if (jwt) {
      options.jwt = jwt;
    }

    return options;
  };

  const fetchJitsiCredentials = async (breakoutIndex = 0) => {
    if (!cfg.useJaas || !cfg.tokenUrl) {
      let roomName = String(cfg.roomCode || "");
      if (breakoutIndex > 0 && roomName !== "") {
        roomName += "-bo-" + breakoutIndex;
      }

      return {
        ok: true,
        domain: cfg.jitsiDomain || "meet.jit.si",
        roomName,
        jwt: null,
      };
    }

    const res = await fetch(jitsiTokenUrl(breakoutIndex), { credentials: "same-origin" });
    let data = null;
    try {
      data = await res.json();
    } catch (e) {
      data = null;
    }

    if (!res.ok || !data || !data.ok) {
      if (res.status === 401 || res.status === 419) {
        throw new Error("Phiên đăng nhập đã hết hạn. Vui lòng tải lại trang và đăng nhập lại.");
      }
      throw new Error((data && data.message) || "Không lấy được token phòng video (HTTP " + res.status + ").");
    }

    return data;
  };

  const applySavedDeviceLabelsToJitsi = async (api) => {
    if (
      !api ||
      typeof api.getAvailableDevices !== "function" ||
      (!selectedDevicePrefs.micLabel && !selectedDevicePrefs.cameraLabel && !selectedDevicePrefs.speakerLabel)
    ) {
      return;
    }

    try {
      const [avail, curr] = await Promise.all([
        api.getAvailableDevices(),
        typeof api.getCurrentDevices === "function" ? api.getCurrentDevices() : {},
      ]);

      if (selectedDevicePrefs.micLabel && Array.isArray(avail?.audioInput)) {
        const hit = avail.audioInput.find((d) => String(d.label || "").trim() === selectedDevicePrefs.micLabel);
        if (hit && hit.deviceId && curr?.audioInput?.deviceId !== hit.deviceId) {
          await Promise.resolve(api.setAudioInputDevice(hit.label, hit.deviceId)).catch(() => {});
        }
      }

      if (selectedDevicePrefs.cameraLabel && Array.isArray(avail?.videoInput)) {
        const hit = avail.videoInput.find((d) => String(d.label || "").trim() === selectedDevicePrefs.cameraLabel);
        if (hit && hit.deviceId && curr?.videoInput?.deviceId !== hit.deviceId) {
          await Promise.resolve(api.setVideoInputDevice(hit.label, hit.deviceId)).catch(() => {});
        }
      }

      if (selectedDevicePrefs.speakerLabel && Array.isArray(avail?.audioOutput)) {
        const hit = avail.audioOutput.find((d) => String(d.label || "").trim() === selectedDevicePrefs.speakerLabel);
        if (hit && hit.deviceId && curr?.audioOutput?.deviceId !== hit.deviceId) {
          await Promise.resolve(api.setAudioOutputDevice(hit.label, hit.deviceId)).catch(() => {});
        }
      }
    } catch (e) {
      /* ignore device sync errors */
    }
  };

  const formatMediaErrorDetail = (err) => {
    if (!err) return "";
    if (typeof err === "string") return err;
    const parts = [err.type, err.name, err.message].filter(Boolean);
    if (parts.length > 0) return parts.join(" ");
    try {
      return JSON.stringify(err);
    } catch (e) {
      return String(err);
    }
  };

  const mountJitsi = (domain, roomName, jwt, breakoutIndex = 0) => {
    if (!container || typeof JitsiMeetExternalAPI === "undefined") {
      return;
    }

    disconnectIframeObserver();
    jitsiDomain = domain || jitsiDomain;
    jitsiApi = new JitsiMeetExternalAPI(jitsiDomain, buildJitsiOptions(roomName, jwt, breakoutIndex));
    attachScreenShareListeners(jitsiApi);
    annotationBridge?.attachJitsiApi(jitsiApi);
    ensureJitsiIframePermissions();

    if (container && typeof MutationObserver !== "undefined") {
      iframeObserver = new MutationObserver(() => ensureJitsiIframePermissions());
      iframeObserver.observe(container, { childList: true, subtree: true });
    }

    jitsiApi.addListener("videoConferenceJoined", (payload) => {
      ignoreJitsiClose = false;
      jitsiRemountAttempts = 0;
      localJitsiParticipantId = String(payload?.id || "");
      annotationBridge?.setParticipantIdentity(localJitsiParticipantId, displayName);
      ensureJitsiIframePermissions();
      try {
        jitsiApi.executeCommand("displayName", displayName);
      } catch (e) {
        /* ignore */
      }
      applySavedDeviceLabelsToJitsi(jitsiApi);
      syncFloatingControlStates();
      if (cfg.isModerator && !welcomeToastShown) {
        welcomeToastShown = true;
        showBreakToast(
          "Phòng học đã mở. Bấm Chia sẻ màn hình khi sẵn sàng.",
          "success"
        );
      }
      pingPresence();
      fetchParticipants();
    });

    jitsiApi.addListener("audioMuteStatusChanged", (payload) => {
      const prevMuted = lastAudioMuted;
      lastAudioMuted = Boolean(payload && payload.muted);
      if (!cfg.isModerator && prevMuted === false && lastAudioMuted === true && !selfInitiatedMuteToggle) {
        showBreakToast("Micro của bạn đã được tắt.", "info");
      }
      selfInitiatedMuteToggle = false;
      syncFloatingControlStates();
      renderParticipants(lastParticipants);
    });

    jitsiApi.addListener("dominantSpeakerChanged", (payload) => {
      const pid = String(payload?.id || "");
      activeSpeakerName = pid && pid !== localJitsiParticipantId ? resolveJitsiParticipantName(pid) : "";
      renderParticipants(lastParticipants);
    });

    jitsiApi.addListener("suspendDetected", () => {
      showBreakToast("Thiết bị vừa tạm nghỉ — nếu mất âm thanh, hãy kiểm tra loa/micro hoặc tải lại trang.", "info");
    });

    jitsiApi.addListener("videoMuteStatusChanged", (payload) => {
      lastVideoMuted = Boolean(payload && payload.muted);
      syncFloatingControlStates();
    });

    jitsiApi.addListener("chatUpdated", (payload) => {
      chatOpen = Boolean(payload && payload.isOpen);
      syncFloatingControlStates();
    });

    jitsiApi.addListener("tileViewChanged", (payload) => {
      tileViewEnabled = Boolean(payload && payload.enabled);
      syncFloatingControlStates();
    });

    jitsiApi.addListener("raiseHandUpdated", (payload) => {
      const pid = String(payload?.id || "");
      const raised = Boolean(payload?.handRaised && Number(payload.handRaised) > 0);

      if (pid && pid === localJitsiParticipantId) {
        localHandRaised = raised;
        syncFloatingControlStates();
        return;
      }

      if (!cfg.isModerator || !pid) return;

      if (raised) {
        const existed = raisedHandsMap.has(pid);
        const name = resolveJitsiParticipantName(pid);
        raisedHandsMap.set(pid, {
          id: pid,
          name,
          initials: getInitials(name),
          raisedAt: Number(payload.handRaised) || Date.now(),
        });
        renderRaisedHands();
        if (!existed) {
          showBreakToast(name + " đang giơ tay", "success");
        }
      } else if (raisedHandsMap.delete(pid)) {
        renderRaisedHands();
      }
    });

    jitsiApi.addListener("participantLeft", (payload) => {
      const pid = String(payload?.id || "");
      if (pid && raisedHandsMap.delete(pid)) {
        renderRaisedHands();
      }
    });

    let audioUnavailableTimer = null;
    let lastMicErrorTime = 0;

    jitsiApi.addListener("micError", (err) => {
      console.warn("[Jitsi Mic Error]", err);
      const now = Date.now();
      if (now - lastMicErrorTime < 6000) return;
      lastMicErrorTime = now;
      const errStr = formatMediaErrorDetail(err).toLowerCase();
      if (errStr.includes("notfound") || errStr.includes("not_found") || errStr.includes("devicesnotfound")) {
        showBreakToast("Không tìm thấy micro. Hãy kiểm tra lại tai nghe hoặc thiết bị thu âm.", "error");
      } else if (errStr.includes("notallowed") || errStr.includes("permission_denied") || errStr.includes("permissiondenied") || errStr.includes("denied")) {
        showBreakToast("Chưa cấp quyền micro cho trình duyệt. Bấm ổ khóa trên thanh địa chỉ → Cho phép Micro.", "error");
      } else if (errStr.includes("notreadable") || errStr.includes("not_readable") || errStr.includes("trackstart")) {
        showBreakToast("Micro đang bị ứng dụng khác chiếm quyền (Zoom/Teams/Zalo). Hãy đóng ứng dụng đó rồi thử lại.", "error");
      } else {
        showBreakToast("Không kết nối được micro. Hãy mở Cài đặt (⚙) để chọn lại micro khác.", "error");
      }
    });

    jitsiApi.addListener("cameraError", (err) => {
      console.warn("[Jitsi Camera Error]", err);
      const errStr = formatMediaErrorDetail(err).toLowerCase();
      if (errStr.includes("notfound") || errStr.includes("not_found") || errStr.includes("devicesnotfound")) {
        showBreakToast("Không tìm thấy camera trên thiết bị.", "error");
      } else if (errStr.includes("notreadable") || errStr.includes("not_readable") || errStr.includes("trackstart")) {
        showBreakToast("Camera đang bị ứng dụng khác sử dụng. Hãy đóng ứng dụng đó rồi bật lại.", "error");
      } else {
        showBreakToast("Không truy cập được camera. Hãy kiểm tra quyền thiết bị trên trình duyệt.", "error");
      }
    });

    jitsiApi.addListener("audioAvailabilityChanged", (payload) => {
      if (payload && payload.available === false) {
        if (!audioUnavailableTimer) {
          audioUnavailableTimer = setTimeout(async () => {
            audioUnavailableTimer = null;
            try {
              if (navigator.mediaDevices && navigator.mediaDevices.enumerateDevices) {
                const devs = await navigator.mediaDevices.enumerateDevices();
                const hasMic = devs.some((d) => d.kind === "audioinput");
                if (hasMic) return;
              }
            } catch (e) {
              /* ignore */
            }
            showBreakToast("Không tìm thấy thiết bị micro nào được kết nối.", "error");
          }, 3500);
        }
      } else {
        if (audioUnavailableTimer) {
          clearTimeout(audioUnavailableTimer);
          audioUnavailableTimer = null;
        }
      }
    });

    jitsiApi.addListener("readyToClose", () => {
      if (switchingJitsi || ignoreJitsiClose) {
        return;
      }
      if (!cfg.isModerator && shouldPromptStudentReviewOnExit()) {
        requestStudentExit("Buổi học đã kết thúc. Hãy đánh giá buổi học nhé!");
        return;
      }
      recoverJitsiCall();
    });
  };

  const recoverJitsiCall = () => {
    if (switchingJitsi || ignoreJitsiClose) {
      return;
    }
    if (jitsiRemountAttempts >= 2) {
      showBreakToast("Cuộc gọi đã đóng. Dùng Rời phòng nếu muốn thoát lớp.", "error");
      return;
    }
    jitsiRemountAttempts += 1;
    switchJitsiRoom(currentJitsiBreakoutIndex, { silent: true });
  };

  const switchJitsiRoom = async (breakoutIndex = 0, options = {}) => {
    if (switchingJitsi) return;
    switchingJitsi = true;
    ignoreJitsiClose = true;

    const targetIndex = Math.max(0, Number(breakoutIndex || 0));
    const silent = Boolean(options.silent);

    try {
      disconnectIframeObserver();
      annotationBridge?.detachJitsiApi();
      annotationBridge?.resetForRoomSwitch();
      localScreenSharing = false;
      remoteScreenSharing = false;
      remoteScreenSharerIds = [];
      activeSpeakerName = "";
      if (raisedHandsMap.size > 0) {
        raisedHandsMap.clear();
        renderRaisedHands();
      }
      if (jitsiApi) {
        try {
          jitsiApi.dispose();
        } catch (e) {
          /* ignore */
        }
        jitsiApi = null;
      }

      if (container) {
        container.innerHTML = "";
      }

      const data = await fetchJitsiCredentials(targetIndex);
      currentJitsiBreakoutIndex = targetIndex;
      mountJitsi(data.domain || "8x8.vc", data.roomName, data.jwt || null, targetIndex);

      if (!silent) {
        if (targetIndex > 0) {
          showBreakToast("Đã vào phòng thảo luận " + targetIndex + " — bạn có thể trò chuyện với nhóm.", "info");
        } else if (lastBreakoutSession && lastBreakoutSession.active === false) {
          showBreakToast("Đã quay về phòng chính.", "success");
        }
      }
    } catch (e) {
      ignoreJitsiClose = false;
      showBreakToast(e.message || "Không chuyển được phòng video.", "error");
    } finally {
      switchingJitsi = false;
      pingPresence();
    }
  };

  const initJitsi = async () => {
    if (!container || typeof JitsiMeetExternalAPI === "undefined") {
      if (container) {
        container.innerHTML =
          '<div class="p-4 text-white"><p>Không tải được Jitsi. Các tính năng khác vẫn hoạt động.</p></div>';
      }
      return;
    }

    let domain = cfg.jitsiDomain || "8x8.vc";
    let roomName = cfg.roomCode;
    let jwt = null;

    if (cfg.useJaas) {
      if (!cfg.tokenUrl) {
        container.innerHTML =
          '<div class="p-4 text-white"><p>JaaS chưa cấu hình token URL.</p></div>';
        return;
      }

      try {
        const data = await fetchJitsiCredentials(Math.max(0, Number(cfg.initialBreakout || 0)));
        if (!data.ok) {
          const warn = Array.isArray(data.jaasWarnings) && data.jaasWarnings.length
            ? "<ul class=\"meeting-jitsi-setup-list\">" +
              data.jaasWarnings.map((item) => "<li>" + String(item).replace(/</g, "&lt;") + "</li>").join("") +
              "</ul>"
            : "";
          container.innerHTML =
            '<div class="p-4 text-white"><p><strong>Không vào được phòng JaaS</strong></p><p>' +
            escapeHtml(data.message || "Thiếu private.pk trong storage/app/jaas/") +
            "</p>" + warn +
            '<p class="small">Kiểm tra <code>storage/app/jaas/private.pk</code>, <code>CLASSROOM_JAAS_KID</code> và public key trên JaaS Console phải cùng một cặp API key.</p></div>';
          return;
        }
        if (Array.isArray(data.jaasWarnings) && data.jaasWarnings.length) {
          console.warn("[JaaS setup warnings]", data.jaasWarnings);
        }
        domain = data.domain || "8x8.vc";
        roomName = data.roomName || roomName;
        jwt = data.jwt;
      } catch (e) {
        container.innerHTML =
          '<div class="p-4 text-white"><p>' + escapeHtml(e.message || "Lỗi kết nối JaaS. Kiểm tra file storage/app/jaas/private.pk và .env") + "</p></div>";
        return;
      }
    } else if (domain === "meet.jit.si") {
      const issues = Array.isArray(cfg.jaasSetupIssues) ? cfg.jaasSetupIssues : [];
      const issuesHtml = issues.length
        ? "<ul class=\"meeting-jitsi-setup-list\">" +
          issues.map((item) => "<li>" + String(item).replace(/</g, "&lt;") + "</li>").join("") +
          "</ul>"
        : "<p class=\"small\">Đặt file <code>storage/app/jaas/private.pk</code> trên server và bật <code>CLASSROOM_JAAS_ENABLED=true</code> trong .env.</p>";
      container.innerHTML =
        '<div class="p-4 text-white meeting-jitsi-setup-error">' +
        "<p><strong>Chưa vào được phòng video JaaS (8x8)</strong></p>" +
        issuesHtml +
        "<p class=\"small\">Tải private key tại <a href=\"https://developer.8x8.com/jaas/docs/jaas-console-api-keys\" target=\"_blank\" rel=\"noopener\" style=\"color:#fde68a\">JaaS Console → API Keys</a>. File <code>private.pk</code> không được đưa lên git — phải upload thủ công lên host.</p></div>";
      return;
    }

    currentJitsiBreakoutIndex = Math.max(0, Number(cfg.initialBreakout || 0));
    mountJitsi(domain, roomName, jwt, currentJitsiBreakoutIndex);
  };

  leaveForm?.addEventListener("submit", (event) => {
    if (!cfg.isModerator && !roomReviewBypassSubmit && shouldPromptStudentReviewOnExit()) {
      event.preventDefault();
      openRoomReviewModal();
      return;
    }
    ignoreJitsiClose = true;
    cleanup();
  });

  topbarLeaveRoomLink?.addEventListener("click", (event) => {
    if (!cfg.isModerator && shouldPromptStudentReviewOnExit()) {
      event.preventDefault();
      openRoomReviewModal();
    }
  });

  ctrlMicBtn?.addEventListener("click", () => {
    if (!jitsiApi) return;
    selfInitiatedMuteToggle = true;
    try {
      jitsiApi.executeCommand("toggleAudio");
    } catch (e) {
      selfInitiatedMuteToggle = false;
      showBreakToast("Không điều khiển được micro lúc này.", "error");
    }
  });

  ctrlCamBtn?.addEventListener("click", () => {
    if (!jitsiApi) return;
    try {
      jitsiApi.executeCommand("toggleVideo");
    } catch (e) {
      showBreakToast("Không điều khiển được camera lúc này.", "error");
    }
  });

  ctrlShareBtn?.addEventListener("click", () => {
    if (!jitsiApi) return;
    if (!supportsWebScreenShare() && isIOSLike()) {
      showBreakToast("Trình duyệt iOS chưa hỗ trợ chia sẻ màn hình trực tiếp.", "info");
      return;
    }
    try {
      jitsiApi.executeCommand("toggleShareScreen");
    } catch (e) {
      showBreakToast("Không chia sẻ được màn hình. Hãy kiểm tra quyền trình duyệt.", "error");
    }
  });

  ctrlChatBtn?.addEventListener("click", () => {
    if (!jitsiApi) return;
    try {
      jitsiApi.executeCommand("toggleChat");
    } catch (e) {
      /* ignore */
    }
  });

  ctrlMuteAllBtn?.addEventListener("click", muteAllStudents);
  sidebarMuteAllBtn?.addEventListener("click", muteAllStudents);

  ctrlRaiseHandBtn?.addEventListener("click", () => {
    if (!jitsiApi) return;
    try {
      jitsiApi.executeCommand("toggleRaiseHand");
    } catch (e) {
      /* ignore */
    }
  });

  ctrlTileBtn?.addEventListener("click", () => {
    if (!jitsiApi) return;
    try {
      jitsiApi.executeCommand("toggleTileView");
    } catch (e) {
      /* ignore */
    }
  });

  ctrlSettingsBtn?.addEventListener("click", (event) => {
    event.stopPropagation();
    openOrToggleSettingsPopover();
  });

  document.addEventListener("click", (event) => {
    if (
      settingsPopoverEl &&
      !settingsPopoverEl.hidden &&
      !settingsPopoverEl.contains(event.target) &&
      event.target !== ctrlSettingsBtn &&
      !ctrlSettingsBtn?.contains(event.target)
    ) {
      closeSettingsPopover();
    }
  });

  ctrlEndClassBtn?.addEventListener("click", openEndClassModal);
  topbarBackEndBtn?.addEventListener("click", openEndClassModal);
  cancelEndClassBtn?.addEventListener("click", closeEndClassModal);
  endClassModalBackdrop?.addEventListener("click", closeEndClassModal);

  endClassForm?.addEventListener("submit", () => {
    ignoreJitsiClose = true;
    if (confirmEndClassBtn) {
      confirmEndClassBtn.disabled = true;
      confirmEndClassBtn.textContent = "Đang kết thúc...";
    }
    try {
      jitsiApi?.executeCommand("hangup");
    } catch (e) {
      /* ignore */
    }
    cleanup();
  });

  ctrlLeaveRoomBtn?.addEventListener("click", () => {
    requestStudentExit();
  });

  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    if (roomReviewBackdrop && !roomReviewBackdrop.hidden) {
      proceedStudentExit();
    } else if (endClassModalOverlay && !endClassModalOverlay.hidden) {
      closeEndClassModal();
    } else if (settingsPopoverEl && !settingsPopoverEl.hidden) {
      closeSettingsPopover();
    }
  });

  toggleMeetingPipBtn?.addEventListener("click", () => {
    toggleMeetingPip();
  });
  meetingPipPromptOpenBtn?.addEventListener("click", () => {
    openMeetingPip();
  });
  updateMeetingPipButton();

  breakOutBtn?.addEventListener("click", requestBreakOut);
  breakReturnBtn?.addEventListener("click", returnFromBreak);
  openBreakoutModalBtn?.addEventListener("click", openBreakoutModal);
  closeBreakoutModalBtn?.addEventListener("click", closeBreakoutModal);
  cancelBreakoutModalBtn?.addEventListener("click", closeBreakoutModal);
  breakoutAssignModeInputs.forEach((input) => {
    input.addEventListener("change", () => {
      updateBreakoutModeUi();
      renderManualAssignList();
    });
  });
  breakoutRoomCountInput?.addEventListener("change", renderManualAssignList);
  breakoutRoomCountInput?.addEventListener("input", renderManualAssignList);
  startBreakoutBtn?.addEventListener("click", startBreakoutSession);
  endBreakoutBtn?.addEventListener("click", endBreakoutSession);
  endBreakoutBarBtn?.addEventListener("click", endBreakoutSession);
  breakoutModalOverlay?.addEventListener("click", (event) => {
    if (event.target === breakoutModalOverlay) closeBreakoutModal();
  });

  window.addEventListener("beforeunload", cleanup);

  refreshBtn?.addEventListener("click", fetchParticipants);

  window.classroomStartPresencePing = () => {
    if (pingTimer) return;
    pingPresence();
    const baseInterval = cfg.presenceInterval || 20000;
    const interval = cfg.isModerator ? Math.min(baseInterval, 15000) : baseInterval;
    pingTimer = setInterval(pingPresence, interval);
  };

  const bindPresenceKeepAlive = () => {
    const refreshPresence = () => {
      if (document.visibilityState && document.visibilityState !== "visible") {
        return;
      }
      pingPresence();
    };

    document.addEventListener("visibilitychange", refreshPresence);
    window.addEventListener("focus", refreshPresence);
    window.addEventListener("online", refreshPresence);
  };

  syncFloatingControlStates();
  initJitsi();
  setupRoomMetaCopy();
  bindPresenceKeepAlive();
  window.classroomStartPresencePing();
  fetchParticipants();
  participantsTimer = setInterval(fetchParticipants, cfg.waitingRoomEnabled && cfg.isModerator ? 4000 : 8000);
})();
