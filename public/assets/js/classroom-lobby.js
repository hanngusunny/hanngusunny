(() => {
  const video = document.getElementById("lobbyPreview");
  const placeholder = document.getElementById("lobbyPreviewPlaceholder");
  const toggleMic = document.getElementById("toggleMic");
  const toggleCam = document.getElementById("toggleCam");

  if (!video) return;

  const PREJOIN_STORAGE_KEY = "sunny_classroom_prejoin_prefs";
  const lobbyPage = document.querySelector(".cr-lobby-page");
  const roomId = Number(lobbyPage?.getAttribute("data-room-id") || 0);

  let stream = null;
  let micOn = true;
  let camOn = true;
  let hasAudio = false;
  let hasVideo = false;

  const setDeviceButton = (btn, on, onIcon, offIcon) => {
    if (!btn) return;
    btn.classList.toggle("is-off", !on);
    btn.setAttribute("aria-pressed", on ? "true" : "false");
    const icon = btn.querySelector("i");
    if (icon) icon.className = `fa-solid ${on ? onIcon : offIcon}`;
  };

  const updateButtons = () => {
    setDeviceButton(toggleMic, micOn && hasAudio, "fa-microphone", "fa-microphone-slash");
    setDeviceButton(toggleCam, camOn && hasVideo, "fa-video", "fa-video-slash");
  };

  const saveLobbyPrejoinPrefs = () => {
    try {
      const audioTrack = stream ? stream.getAudioTracks()[0] : null;
      const videoTrack = stream ? stream.getVideoTracks()[0] : null;
      sessionStorage.setItem(
        PREJOIN_STORAGE_KEY,
        JSON.stringify({
          roomId,
          micOn: Boolean(micOn && hasAudio),
          camOn: Boolean(camOn && hasVideo),
          cameraLabel: videoTrack && videoTrack.label ? videoTrack.label : "",
          micLabel: audioTrack && audioTrack.label ? audioTrack.label : "",
          ts: Date.now(),
        })
      );
    } catch (e) {
      /* ignore */
    }
  };

  const startPreview = async () => {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      hasAudio = false;
      hasVideo = false;
      micOn = false;
      camOn = false;
      if (placeholder) {
        placeholder.innerHTML = "<i class=\"fa-solid fa-video-slash\"></i><span>Trình duyệt chưa hỗ trợ xem trước thiết bị</span>";
      }
      updateButtons();
      return;
    }

    try {
      stream = await navigator.mediaDevices.getUserMedia({
        video: true,
        audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
      });
      hasVideo = stream.getVideoTracks().length > 0;
      hasAudio = stream.getAudioTracks().length > 0;
      video.srcObject = stream;
      if (placeholder) placeholder.hidden = true;
    } catch (e) {
      // Fallback sang chỉ micro nếu máy không có camera
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: false,
          audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
        });
        hasVideo = false;
        hasAudio = stream.getAudioTracks().length > 0;
        camOn = false;
        if (placeholder) {
          placeholder.innerHTML = "<i class=\"fa-solid fa-microphone\"></i><span>Không có camera — micro đang hoạt động</span>";
        }
      } catch (audioErr) {
        hasVideo = false;
        hasAudio = false;
        micOn = false;
        camOn = false;
        if (placeholder) {
          const isDenied = audioErr && (audioErr.name === "NotAllowedError" || audioErr.name === "PermissionDeniedError");
          placeholder.innerHTML = isDenied
            ? "<i class=\"fa-solid fa-microphone-slash\"></i><span>Trình duyệt chưa cấp quyền camera / micro</span>"
            : "<i class=\"fa-solid fa-video-slash\"></i><span>Không truy cập được camera và micro</span>";
        }
      }
    }
    updateButtons();
  };

  toggleMic?.addEventListener("click", () => {
    if (!hasAudio) return;
    micOn = !micOn;
    stream?.getAudioTracks().forEach((t) => {
      t.enabled = micOn;
    });
    updateButtons();
  });

  toggleCam?.addEventListener("click", () => {
    if (!hasVideo) return;
    camOn = !camOn;
    stream?.getVideoTracks().forEach((t) => {
      t.enabled = camOn;
    });
    video.style.opacity = camOn ? "1" : "0.35";
    updateButtons();
  });

  const stopLobbyStream = (shouldSavePrefs = false) => {
    if (shouldSavePrefs) {
      saveLobbyPrejoinPrefs();
    }
    if (stream) {
      try {
        stream.getTracks().forEach((t) => {
          t.stop();
          t.enabled = false;
        });
      } catch (e) {
        /* ignore */
      }
      stream = null;
    }
    if (video) {
      video.srcObject = null;
    }
  };

  window.stopLobbyPreviewStream = () => stopLobbyStream(true);

  document.querySelectorAll("form.cr-enter-form").forEach((form) => {
    form.addEventListener("submit", () => {
      stopLobbyStream(true);
    });
  });

  window.addEventListener("beforeunload", () => stopLobbyStream(false));
  window.addEventListener("pagehide", () => stopLobbyStream(false));

  startPreview();
  updateButtons();

  const copyJitsiBtn = document.getElementById("copyJitsiMeetUrlBtn");
  const jitsiUrlEl = document.getElementById("lobbyJitsiMeetUrl");

  const bindCopy = (btn, source) => {
    btn?.addEventListener("click", async () => {
      const text = source?.textContent?.trim() || "";

      if (!text) return;

      try {
        await navigator.clipboard.writeText(text);
        btn.innerHTML = "<i class=\"fa-solid fa-check\"></i> Đã copy";
        window.setTimeout(() => {
          btn.innerHTML = "<i class=\"fa-solid fa-copy\"></i> Copy";
        }, 2000);
      } catch (e) {
        window.prompt("Sao chép link:", text);
      }
    });
  };

  bindCopy(document.getElementById("copyGuestJoinUrlBtn"), document.getElementById("lobbyGuestJoinUrl"));

  copyJitsiBtn?.addEventListener("click", async () => {
    const text = jitsiUrlEl?.textContent?.trim() || "";

    if (!text) return;

    try {
      await navigator.clipboard.writeText(text);
      copyJitsiBtn.innerHTML = "<i class=\"fa-solid fa-check\"></i> Đã copy";
      window.setTimeout(() => {
        copyJitsiBtn.innerHTML = "<i class=\"fa-solid fa-copy\"></i> Copy";
      }, 2000);
    } catch (e) {
      window.prompt("Sao chép link Jitsi:", text);
    }
  });
})();
