/**
 * SUNNY — Tương tác màn Chấm điểm Giáo viên hợp nhất
 * 1) Danh sách bài nộp (#636:53389): popover lọc & sắp xếp, dropdown chọn khóa học
 * 2) Tiện ích xoay ảnh bài làm tự luận (.js-essay-answer-images)
 * 3) Màn chấm bài (#909:123422 & #909:122552): Chấm tay / Tự động, điều hướng câu, AJAX lưu điểm
 * 4) Màn xem kết quả chỉ xem (#652:29958): lọc 3 tab Tất cả / Tự động / Giáo viên chấm & nhảy câu
 */
(() => {
  const filterToggle = document.getElementById("snTgFilterToggle");
  const filterMenu = document.getElementById("snTgFilterMenu");
  const filterBackdrop = document.getElementById("snTgFilterBackdrop");
  const filterClose = document.getElementById("snTgFilterClose");
  const courseDropdowns = Array.from(document.querySelectorAll(".sn-tg-course-dd"));

  const setFilterOpen = (open) => {
    if (!filterMenu || !filterToggle) return;
    filterMenu.hidden = !open;
    if (filterBackdrop) filterBackdrop.hidden = !open;
    filterToggle.setAttribute("aria-expanded", open ? "true" : "false");
  };

  const closeFilterMenu = () => setFilterOpen(false);

  if (filterToggle && filterMenu) {
    filterToggle.addEventListener("click", (event) => {
      event.stopPropagation();
      const willOpen = filterMenu.hidden;
      courseDropdowns.forEach((dd) => dd.removeAttribute("open"));
      setFilterOpen(willOpen);
    });

    if (filterClose) {
      filterClose.addEventListener("click", closeFilterMenu);
    }
    if (filterBackdrop) {
      filterBackdrop.addEventListener("click", closeFilterMenu);
    }

    filterMenu.addEventListener("click", (event) => {
      event.stopPropagation();
    });

    const headCountPill = document.getElementById("snTgFilterHeadCount");
    const lessonSelect = document.getElementById("snTgFilterLesson");
    const updateFilterHeadCount = () => {
      if (!headCountPill) return;
      const statusVal = filterMenu.querySelector('input[name="trang_thai"]:checked')?.value || "all";
      const timeVal = filterMenu.querySelector('input[name="thoi_gian"]:checked')?.value || "all";
      const lessonVal = lessonSelect ? (lessonSelect.value || "all") : "all";
      const scoreVal = filterMenu.querySelector('input[name="diem"]:checked')?.value || "all";
      const sortVal = filterMenu.querySelector('input[name="sap_xep"]:checked')?.value || "newest";

      let count = 0;
      if (statusVal !== "all") count += 1;
      if (timeVal !== "all") count += 1;
      if (lessonVal !== "all") count += 1;
      if (scoreVal !== "all") count += 1;
      if (sortVal !== "newest" && sortVal !== "priority") count += 1;

      headCountPill.hidden = count === 0;
      if (count > 0) {
        headCountPill.textContent = `${count} bộ lọc đang chọn`;
      }
    };

    if (lessonSelect) {
      lessonSelect.addEventListener("change", updateFilterHeadCount);
    }

    filterMenu.querySelectorAll(".sn-tg-fchip input[type=\"radio\"]").forEach((radio) => {
      radio.addEventListener("change", () => {
        const name = radio.name;
        filterMenu.querySelectorAll(`input[type="radio"][name="${CSS.escape(name)}"]`).forEach((sib) => {
          const chip = sib.closest(".sn-tg-fchip");
          if (chip) chip.classList.toggle("is-selected", sib.checked);
        });
        const datesBox = document.getElementById("snTgFilterDates");
        if (datesBox && name === "thoi_gian") {
          datesBox.hidden = radio.value !== "custom" || !radio.checked;
        }
        updateFilterHeadCount();
      });
    });
  }

  document.addEventListener("click", (event) => {
    if (filterMenu && !filterMenu.hidden && !event.target.closest(".sn-tg-filter-wrap")) {
      closeFilterMenu();
    }
    courseDropdowns.forEach((dd) => {
      if (dd.hasAttribute("open") && !dd.contains(event.target)) {
        dd.removeAttribute("open");
      }
    });
  });

  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    closeFilterMenu();
    courseDropdowns.forEach((dd) => dd.removeAttribute("open"));
  });

  // Trạng thái tải skeleton khi chuyển vào chi tiết bài chấm (#652:32576)
  const detailSkeleton = document.getElementById("snTgDetailSkeleton");
  const surface = document.querySelector(".sn-tg-surface");
  const toggleListSkeleton = (show) => {
    if (!detailSkeleton || !surface) return;
    detailSkeleton.hidden = !show;
    surface.querySelectorAll(".sn-tg-top-row, .sn-tg-search-row, .sn-tg-active-bar, .sn-tg-list-shell").forEach((el) => {
      el.hidden = show;
    });
  };
  if (detailSkeleton) {
    document.querySelectorAll("[data-tg-open-detail]").forEach((link) => {
      link.addEventListener("click", (ev) => {
        if (ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey || ev.button !== 0) return;
        toggleListSkeleton(true);
      });
    });
    window.addEventListener("pageshow", () => toggleListSkeleton(false));
  }
})();

// Audio player tùy chỉnh màu cam (#909:123591)
(() => {
  const players = Array.from(document.querySelectorAll("[data-sn-audio-player]"));
  if (players.length === 0) return;

  const fmtTime = (sec) => {
    if (!Number.isFinite(sec) || sec < 0) return "00:00";
    const total = Math.floor(sec);
    const m = Math.floor(total / 60);
    const s = total % 60;
    return `${String(m).padStart(2, "0")}:${String(s).padStart(2, "0")}`;
  };

  players.forEach((wrap) => {
    const audio = wrap.querySelector("[data-audio-el]");
    const btn = wrap.querySelector("[data-audio-toggle]");
    const icoPlay = wrap.querySelector(".sn-tg-audio-ico-play");
    const icoPause = wrap.querySelector(".sn-tg-audio-ico-pause");
    const track = wrap.querySelector("[data-audio-track]");
    const fill = wrap.querySelector("[data-audio-fill]");
    const timeEl = wrap.querySelector("[data-audio-time]");
    if (!audio || !btn) return;

    const syncUi = () => {
      const playing = !audio.paused && !audio.ended;
      if (icoPlay) icoPlay.hidden = playing;
      if (icoPause) icoPause.hidden = !playing;
      btn.setAttribute("aria-label", playing ? "Tạm dừng" : "Phát audio");
      const dur = Number.isFinite(audio.duration) ? audio.duration : 0;
      const cur = Number.isFinite(audio.currentTime) ? audio.currentTime : 0;
      const pct = dur > 0 ? Math.min(100, Math.max(0, (cur / dur) * 100)) : 0;
      if (fill) fill.style.width = `${pct}%`;
      if (track) track.setAttribute("aria-valuenow", String(Math.round(pct)));
      if (timeEl) timeEl.textContent = `${fmtTime(cur)} / ${fmtTime(dur)}`;
    };

    btn.addEventListener("click", () => {
      if (audio.paused) {
        players.forEach((other) => {
          const otherAudio = other.querySelector("[data-audio-el]");
          if (otherAudio && otherAudio !== audio && !otherAudio.paused) {
            otherAudio.pause();
          }
        });
        audio.play().catch(() => {});
      } else {
        audio.pause();
      }
      syncUi();
    });

    if (track) {
      const seekAt = (clientX) => {
        if (!Number.isFinite(audio.duration) || audio.duration <= 0) return;
        const rect = track.getBoundingClientRect();
        const ratio = Math.min(1, Math.max(0, (clientX - rect.left) / Math.max(1, rect.width)));
        audio.currentTime = ratio * audio.duration;
        syncUi();
      };
      track.addEventListener("click", (ev) => seekAt(ev.clientX));
      track.addEventListener("keydown", (ev) => {
        if (!Number.isFinite(audio.duration) || audio.duration <= 0) return;
        if (ev.key === "ArrowRight") {
          audio.currentTime = Math.min(audio.duration, audio.currentTime + 5);
          syncUi();
        } else if (ev.key === "ArrowLeft") {
          audio.currentTime = Math.max(0, audio.currentTime - 5);
          syncUi();
        }
      });
    }

    audio.addEventListener("loadedmetadata", syncUi);
    audio.addEventListener("timeupdate", syncUi);
    audio.addEventListener("play", syncUi);
    audio.addEventListener("pause", syncUi);
    audio.addEventListener("ended", syncUi);
    syncUi();
  });
})();

(() => {
  const wraps = [];

  const applyRotation = (wrap) => {
    const frame = wrap.querySelector(".tg-essay-image-frame");
    const img = wrap.querySelector("img");
    if (!frame || !img) {
      return;
    }

    const deg = Number(wrap.dataset.rotation || 0) % 360;
    const sideways = deg % 180 !== 0;

    img.style.transform = "";
    img.style.position = "";
    img.style.left = "";
    img.style.top = "";
    img.style.removeProperty("width");
    img.style.removeProperty("height");
    img.style.removeProperty("max-width");
    frame.style.width = "";
    frame.style.height = "";

    if (!sideways) {
      img.style.transform = deg === 180 ? "rotate(180deg)" : "";
      return;
    }

    const boxW = img.offsetWidth;
    const boxH = img.offsetHeight;
    if (!boxW || !boxH) {
      return;
    }

    const maxW = wrap.clientWidth || boxW;
    let frameW = boxH;
    let frameH = boxW;
    let scale = 1;

    if (frameW > maxW) {
      scale = maxW / frameW;
      frameW = maxW;
      frameH = boxW * scale;
    }

    frame.style.width = `${frameW}px`;
    frame.style.height = `${frameH}px`;
    img.style.position = "absolute";
    img.style.left = "50%";
    img.style.top = "50%";
    img.style.setProperty("width", `${boxW}px`, "important");
    img.style.setProperty("height", `${boxH}px`, "important");
    img.style.setProperty("max-width", "none", "important");
    img.style.transform = `translate(-50%, -50%) rotate(${deg}deg) scale(${scale})`;
  };

  const enhanceImage = (img) => {
    if (img.closest(".tg-essay-image") || img.classList.contains("qb-option-image")) {
      return;
    }

    const wrap = document.createElement("span");
    wrap.className = "tg-essay-image";
    wrap.dataset.rotation = "0";

    const frame = document.createElement("span");
    frame.className = "tg-essay-image-frame";

    const button = document.createElement("button");
    button.type = "button";
    button.className = "tg-essay-image-rotate";
    button.setAttribute("aria-label", "Xoay ảnh 90 độ");
    button.innerHTML = '<i class="fa-solid fa-rotate-right" aria-hidden="true"></i> Xoay ảnh';

    img.replaceWith(wrap);
    frame.appendChild(img);
    wrap.appendChild(frame);
    wrap.appendChild(button);
    wraps.push(wrap);

    const rotate = () => {
      const next = (Number(wrap.dataset.rotation || 0) + 90) % 360;
      wrap.dataset.rotation = String(next);
      applyRotation(wrap);
    };

    button.addEventListener("click", (event) => {
      event.preventDefault();
      event.stopPropagation();
      rotate();
    });

    if (img.complete) {
      applyRotation(wrap);
    } else {
      img.addEventListener("load", () => applyRotation(wrap), { once: true });
    }
  };

  document.querySelectorAll(".js-essay-answer-images img").forEach(enhanceImage);

  let resizeTimer = 0;
  window.addEventListener("resize", () => {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(() => {
      wraps.forEach(applyRotation);
    }, 120);
  });
})();

(() => {
  const workspace = document.getElementById("snTgGradingWorkspace");
  if (!workspace) {
    return;
  }

  const formatScoreVi = (value) => {
    if (value === null || value === undefined || value === "") {
      return "—";
    }
    const num = Number(String(value).replace(",", "."));
    if (!Number.isFinite(num)) {
      return "—";
    }
    const rounded = Math.round(num * 100) / 100;
    return String(rounded).replace(".", ",");
  };

  const parseDecimal = (raw) => {
    const cleaned = String(raw ?? "").trim().replace(",", ".");
    if (cleaned === "") {
      return NaN;
    }
    return Number(cleaned);
  };

  const clampPointsInput = (input) => {
    const val = parseDecimal(input.value);
    if (!Number.isFinite(val)) {
      return NaN;
    }
    const maxAttr = parseDecimal(input.getAttribute("max"));
    let clamped = Math.max(0, val);
    if (Number.isFinite(maxAttr) && maxAttr >= 0) {
      clamped = Math.min(maxAttr, clamped);
    }
    clamped = Math.round(clamped * 100) / 100;
    if (clamped !== val) {
      input.value = String(clamped);
    }
    return clamped;
  };

  const computeScoreState = (earned, maxPoints) => {
    if (earned === null || earned === undefined || !Number.isFinite(Number(earned))) {
      return "pending";
    }
    const e = Number(earned);
    const m = Number(maxPoints);
    if (m > 0 && e >= m - 0.01) {
      return "full";
    }
    if (e > 0.001) {
      return "partial";
    }
    return "zero";
  };

  const modeTabs = Array.from(workspace.querySelectorAll("[data-grade-tab]"));
  const modePanes = Array.from(workspace.querySelectorAll("[data-grade-pane]"));

  const switchMode = (targetMode) => {
    modeTabs.forEach((btn) => {
      const isMatch = btn.dataset.gradeTab === targetMode;
      btn.classList.toggle("is-active", isMatch);
      btn.setAttribute("aria-selected", isMatch ? "true" : "false");
    });
    modePanes.forEach((pane) => {
      pane.hidden = pane.dataset.gradePane !== targetMode;
    });
  };

  modeTabs.forEach((btn) => {
    btn.addEventListener("click", () => {
      const target = btn.dataset.gradeTab || "manual";
      switchMode(target);
    });
  });

  workspace.querySelectorAll("[data-qnav-btn]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const mode = btn.dataset.qnavBtn;
      const idx = btn.dataset.qnavIndex;
      if (!mode) return;

      workspace.querySelectorAll(`[data-qnav-btn="${mode}"]`).forEach((sib) => {
        const active = sib === btn;
        sib.classList.toggle("is-active", active);
        sib.setAttribute("aria-selected", active ? "true" : "false");
      });

      workspace.querySelectorAll(`[data-qcard="${mode}"]`).forEach((card) => {
        card.hidden = card.dataset.qcardIndex !== idx;
      });
    });
  });

  const totalEarnedEl = workspace.querySelector("[data-total-earned]");
  const pendingHintEl = workspace.querySelector("[data-pending-hint]");
  const globalSaveStateEl = document.getElementById("snTgGlobalSaveState");
  const generalCommentEl = document.getElementById("snTgGeneralComment");
  const saveDraftBtn = document.getElementById("snTgSaveDraftBtn");
  const submitResultBtn = document.getElementById("snTgSubmitResultBtn");
  const publishForm = document.getElementById("snTgPublishForm");
  const toastEl = document.getElementById("snTgToast");
  const toastIconEl = document.getElementById("snTgToastIcon");
  const toastMsgEl = document.getElementById("snTgToastMsg");
  const confirmModal = document.getElementById("snTgConfirmModal");
  const confirmBackdrop = document.getElementById("snTgConfirmBackdrop");
  const confirmCancel = document.getElementById("snTgConfirmCancel");
  const confirmOk = document.getElementById("snTgConfirmOk");
  let toastTimer = 0;
  let pendingConfirmAction = null;

  const toastSvgInfo = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" fill="#0D99FF"/><path d="M8 12.2L10.8 15L16.2 9.4" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  const toastSvgError = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" fill="#EC0707"/><path d="M12 7.5V13M12 16.2H12.01" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/></svg>';

  const showToast = (msg, isError = false) => {
    if (!msg) return;
    if (toastEl && toastMsgEl) {
      toastMsgEl.textContent = msg;
      if (toastIconEl) toastIconEl.innerHTML = isError ? toastSvgError : toastSvgInfo;
      toastEl.classList.toggle("is-error", Boolean(isError));
      toastEl.hidden = false;
      window.requestAnimationFrame(() => toastEl.classList.add("is-visible"));
      window.clearTimeout(toastTimer);
      toastTimer = window.setTimeout(() => {
        toastEl.classList.remove("is-visible");
        window.setTimeout(() => {
          if (!toastEl.classList.contains("is-visible")) toastEl.hidden = true;
        }, 220);
      }, 3600);
      return;
    }
    if (window.TemplateUI && typeof window.TemplateUI.toast === "function") {
      window.TemplateUI.toast(isError ? "error" : "success", msg);
    }
  };

  const getFormPointsInput = (form) => {
    const inside = form.querySelector("[data-question-points-input]");
    if (inside) return inside;
    if (form.id) {
      return workspace.querySelector(`[data-question-points-input][form="${CSS.escape(form.id)}"]`);
    }
    return null;
  };

  const syncInputColorState = (input, maxOverride = NaN) => {
    if (!input || input.type === "hidden") return;
    const val = parseDecimal(input.value);
    const maxVal = Number.isFinite(maxOverride) ? maxOverride : parseDecimal(input.getAttribute("max"));
    const state = Number.isFinite(val) ? computeScoreState(val, maxVal) : "pending";
    input.classList.remove("is-full", "is-partial", "is-zero", "is-pending");
    input.classList.add(`is-${state}`);
  };

  const clearCardError = (qId) => {
    if (!qId) return;
    const card = workspace.querySelector(`[data-qcard="manual"][data-qcard-qid="${qId}"]`);
    const nav = workspace.querySelector(`[data-qnav-btn="manual"][data-qnav-qid="${qId}"]`);
    if (card) card.classList.remove("is-error");
    if (nav) nav.classList.remove("is-error");
  };

  const highlightFirstPendingQuestion = () => {
    const manualCards = Array.from(workspace.querySelectorAll('[data-qcard="manual"]'));
    const pendingCards = manualCards.filter((card) => card.dataset.qcardGraded !== "1");
    if (pendingCards.length === 0) return;

    const firstCard = pendingCards[0];
    const targetIdx = firstCard.dataset.qcardIndex;
    switchMode("manual");

    workspace.querySelectorAll('[data-qnav-btn="manual"]').forEach((btn) => {
      const active = btn.dataset.qnavIndex === targetIdx;
      btn.classList.toggle("is-active", active);
      btn.setAttribute("aria-selected", active ? "true" : "false");
    });
    manualCards.forEach((card) => {
      card.hidden = card.dataset.qcardIndex !== targetIdx;
    });

    pendingCards.forEach((card) => {
      card.classList.add("is-error");
      const qId = card.dataset.qcardQid;
      const nav = qId ? workspace.querySelector(`[data-qnav-btn="manual"][data-qnav-qid="${qId}"]`) : null;
      if (nav) nav.classList.add("is-error");
    });

    firstCard.scrollIntoView({ behavior: "smooth", block: "center" });
    const scoreInp = firstCard.querySelector("input[data-question-points-input], input[data-sub-points]");
    if (scoreInp) scoreInp.focus({ preventScroll: true });

    const missingLabels = pendingCards.map((c) => c.dataset.qcardLabel).filter(Boolean);
    const msg = missingLabels.length > 0
      ? (isPassFailMode
          ? `Chưa thể gửi kết quả: vẫn còn câu ${missingLabels.join(", ")} chưa chấm Đúng/Sai.`
          : `Chưa thể gửi kết quả: vẫn còn câu ${missingLabels.join(", ")} chưa có điểm.`)
      : "Chưa thể gửi kết quả: vẫn còn câu chấm tay chưa hoàn tất.";
    showToast(msg, true);
  };

  const closeConfirm = () => {
    pendingConfirmAction = null;
    if (confirmModal) confirmModal.hidden = true;
  };

  const openConfirm = (onConfirm) => {
    if (!confirmModal) {
      onConfirm();
      return;
    }
    pendingConfirmAction = onConfirm;
    confirmModal.hidden = false;
  };

  if (confirmCancel) confirmCancel.addEventListener("click", closeConfirm);
  if (confirmBackdrop) confirmBackdrop.addEventListener("click", closeConfirm);
  if (confirmOk) {
    confirmOk.addEventListener("click", () => {
      const fn = pendingConfirmAction;
      closeConfirm();
      if (typeof fn === "function") fn();
    });
  }
  document.addEventListener("keydown", (ev) => {
    if (ev.key === "Escape" && confirmModal && !confirmModal.hidden) {
      closeConfirm();
    }
  });

  // Tự giãn ô nhận xét 1 dòng (#909:123422 / comment 17/11)
  workspace.querySelectorAll("[data-autogrow-comment]").forEach((ta) => {
    const resize = () => {
      ta.style.height = "auto";
      ta.style.height = Math.max(40, ta.scrollHeight) + "px";
    };
    ta.addEventListener("input", resize);
    if (ta.value.trim() !== "") resize();
  });

  // Dịch từ: nút Xem thêm N từ (#909:122859)
  workspace.querySelectorAll("[data-wt-expand]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const tableWrap = btn.closest(".sn-tg-wt-table-wrap");
      const bar = btn.closest("[data-wt-more-bar]");
      if (!tableWrap || !bar) return;
      const total = Number(bar.dataset.wtTotal || 0);
      const isExpanded = btn.dataset.expanded === "1";
      tableWrap.querySelectorAll("[data-wt-extra]").forEach((row) => {
        row.hidden = isExpanded;
      });
      const label = bar.querySelector("[data-wt-count-label]");
      if (isExpanded) {
        btn.dataset.expanded = "0";
        btn.textContent = `Xem thêm ${Math.max(0, total - 10)} từ`;
        if (label) label.textContent = `Hiển thị 10/${total} từ`;
      } else {
        btn.dataset.expanded = "1";
        btn.textContent = "Thu gọn";
        if (label) label.textContent = `Hiển thị ${total}/${total} từ`;
      }
    });
  });

  const setGlobalState = (text, tone) => {
    if (!globalSaveStateEl) return;
    globalSaveStateEl.textContent = text;
    globalSaveStateEl.classList.remove("is-saved", "is-error");
    if (tone === "saved") {
      globalSaveStateEl.classList.add("is-saved");
    } else if (tone === "error") {
      globalSaveStateEl.classList.add("is-error");
    }
  };

  const setFormStatus = (form, text, tone) => {
    const statusEl = form.querySelector("[data-form-status]");
    if (!statusEl) return;
    statusEl.textContent = text;
    statusEl.classList.remove("is-saved", "is-error");
    if (tone === "saved") {
      statusEl.classList.add("is-saved");
    } else if (tone === "error") {
      statusEl.classList.add("is-error");
    }
  };

  const isFormReadyForAutoSave = (form) => {
    const kind = form.dataset.gradeKind || "";
    if (kind === "word_translate") {
      return form.querySelectorAll("input[data-wt-verdict]:checked").length > 0;
    }

    if (kind === "composite_fill") {
      const radioNames = new Set();
      form.querySelectorAll('input[type="radio"]').forEach((r) => {
        if (r.name) radioNames.add(r.name);
      });
      if (radioNames.size === 0) return false;
      for (const name of radioNames) {
        if (!form.querySelector(`input[type="radio"][name="${CSS.escape(name)}"]:checked`)) {
          return false;
        }
      }
      return true;
    }

    if (kind === "essay" || kind === "phat_am") {
      return Boolean(form.querySelector('input[type="radio"][name="is_correct"]:checked'));
    }

    if (kind === "points") {
      const inp = getFormPointsInput(form);
      return Boolean(inp && Number.isFinite(parseDecimal(inp.value)));
    }

    if (kind === "composite_items") {
      const subInputs = Array.from(form.querySelectorAll("[data-sub-points]"));
      return subInputs.length > 0 && subInputs.some((inp) => Number.isFinite(parseDecimal(inp.value)));
    }

    return true;
  };

  const syncCompositeTotal = (form, options = {}) => {
    const { clamp = false } = options;
    const subInputs = Array.from(form.querySelectorAll("[data-sub-points]"));
    if (subInputs.length === 0) return;
    let sum = 0;
    let filledCount = 0;
    subInputs.forEach((inp) => {
      const v = clamp ? clampPointsInput(inp) : parseDecimal(inp.value);
      syncInputColorState(inp);
      if (Number.isFinite(v)) {
        const maxAttr = parseDecimal(inp.getAttribute("max"));
        const bounded = Number.isFinite(maxAttr) && maxAttr >= 0 ? Math.min(maxAttr, Math.max(0, v)) : Math.max(0, v);
        sum += bounded;
        filledCount += 1;
      }
    });
    const roundedSum = Math.round(sum * 100) / 100;
    const hiddenTotal = getFormPointsInput(form);
    if (hiddenTotal) {
      hiddenTotal.value = String(roundedSum);
    }
    const qId = form.dataset.questionId || "";
    const maxPts = parseDecimal(form.dataset.maxPoints);
    if (qId) {
      if (filledCount === 0) {
        updateScoreBadge(qId, "—", "pending");
      } else if (filledCount < subInputs.length) {
        updateScoreBadge(qId, formatScoreVi(roundedSum), roundedSum > 0.001 ? "partial" : "pending");
      } else {
        updateScoreBadge(qId, formatScoreVi(roundedSum), computeScoreState(roundedSum, maxPts));
      }
    }
  };

  const updateScoreBadge = (qId, earnedDisplay, scoreState) => {
    if (!qId) return;
    const box = workspace.querySelector(`[data-qscore-box="${qId}"]`);
    if (box) {
      if (box.tagName !== "INPUT") {
        box.textContent = earnedDisplay;
      }
      box.classList.remove("is-full", "is-partial", "is-zero", "is-pending");
      box.classList.add(`is-${scoreState}`);
    }
  };

  const isPassFailMode = workspace.dataset.passFail === "1" || workspace.dataset.source === "session";
  const totalCorrectEl = workspace.querySelector("[data-total-correct]");

  const syncWordTranslateScores = (form) => {
    if (!form || form.dataset.gradeKind !== "word_translate") return;
    const rows = Array.from(form.querySelectorAll("[data-wt-row]"));
    const totalItems = Math.max(rows.length, Number(form.dataset.wtTotalItems || 0));
    const maxPts = parseDecimal(form.dataset.maxPoints);
    const itemWeight = totalItems > 0 && Number.isFinite(maxPts)
      ? Math.round((maxPts / totalItems) * 100) / 100
      : 0;
    const itemWeightDisp = formatScoreVi(itemWeight);

    let gradedCount = 0;
    let correctCount = 0;

    rows.forEach((row) => {
      const checked = row.querySelector("input[data-wt-verdict]:checked");
      const stuEl = row.querySelector("[data-wt-student]");
      const ptsEl = row.querySelector("[data-wt-row-pts]");
      if (!checked) {
        if (stuEl) {
          stuEl.classList.remove("is-correct", "is-wrong");
          stuEl.classList.add("is-pending");
        }
        if (ptsEl) {
          ptsEl.textContent = `— / ${itemWeightDisp}`;
          ptsEl.classList.remove("is-zero");
          ptsEl.classList.add("is-pending");
        }
        return;
      }

      gradedCount += 1;
      const isOk = checked.value === "1";
      if (isOk) correctCount += 1;

      if (stuEl) {
        stuEl.classList.remove("is-pending", "is-correct", "is-wrong");
        stuEl.classList.add(isOk ? "is-correct" : "is-wrong");
      }
      if (ptsEl) {
        ptsEl.textContent = `${formatScoreVi(isOk ? itemWeight : 0)} / ${itemWeightDisp}`;
        ptsEl.classList.remove("is-pending", "is-zero");
        if (!isOk) ptsEl.classList.add("is-zero");
      }
    });

    const progressEl = form.querySelector("[data-wt-graded-count]");
    if (progressEl) progressEl.textContent = String(gradedCount);

    const qId = form.dataset.questionId || "";
    if (!qId) return;

    if (isPassFailMode) {
      if (gradedCount < totalItems || totalItems === 0) {
        updateScoreBadge(qId, "Chờ chấm", "pending");
      } else {
        const allRight = correctCount === totalItems;
        updateScoreBadge(qId, allRight ? "Đúng" : "Sai", allRight ? "full" : "zero");
      }
      return;
    }

    if (gradedCount === 0 || totalItems === 0 || !Number.isFinite(maxPts)) {
      updateScoreBadge(qId, "—", "pending");
      return;
    }

    const earned = Math.round(maxPts * (correctCount / totalItems) * 100) / 100;
    const state = gradedCount < totalItems
      ? (earned > 0.001 ? "partial" : "pending")
      : computeScoreState(earned, maxPts);
    updateScoreBadge(qId, formatScoreVi(earned), state);
  };

  const updateSummaryUi = (data) => {
    if (totalCorrectEl && data.correct_count !== null && data.correct_count !== undefined) {
      totalCorrectEl.textContent = String(data.correct_count);
    }

    if (totalEarnedEl) {
      if (typeof data.points_earned_display === "string" && data.points_earned_display !== "") {
        totalEarnedEl.textContent = data.points_earned_display;
      } else if (data.points_earned !== null && data.points_earned !== undefined) {
        totalEarnedEl.textContent = formatScoreVi(data.points_earned);
      }
    }

    if (typeof data.view_url === "string" && data.view_url !== "") {
      workspace.dataset.viewUrl = data.view_url;
      if (submitResultBtn && submitResultBtn.dataset.finishUrl !== undefined) {
        submitResultBtn.dataset.finishUrl = data.view_url;
      }
    }

    if (data.pending_manual !== null && data.pending_manual !== undefined) {
      const pending = Math.max(0, Number(data.pending_manual));
      workspace.dataset.pendingManual = String(pending);

      if (pendingHintEl) {
        if (pending === 0) {
          pendingHintEl.textContent = isPassFailMode
            ? "Tất cả câu hỏi đã chấm xong · Sẵn sàng gửi kết quả"
            : "Tất cả câu hỏi đã có điểm · Sẵn sàng gửi kết quả";
          pendingHintEl.classList.add("is-ready");
        } else {
          const labels = Array.isArray(data.pending_manual_labels) ? data.pending_manual_labels : [];
          const suffix = isPassFailMode ? "chưa chấm Đúng/Sai" : "chưa có điểm";
          if (labels.length > 0) {
            const shown = labels.slice(0, 6).join(", ") + (labels.length > 6 ? "…" : "");
            pendingHintEl.textContent = `Còn ${pending} câu chấm tay (${shown}) ${suffix}`;
          } else {
            pendingHintEl.textContent = `Còn ${pending} câu chấm tay ${suffix}`;
          }
          pendingHintEl.classList.remove("is-ready");
        }
      }

      if (submitResultBtn) {
        submitResultBtn.setAttribute("aria-disabled", pending > 0 ? "true" : "false");
        submitResultBtn.classList.toggle("is-ready", pending === 0);
      }
    }
  };

  const saveFormRequest = async (form, options = {}) => {
    const { applyGeneralComment = false } = options;

    if (form.dataset.saving === "1") {
      return false;
    }

    const requestRevision = form.dataset.gradeRevision || "0";

    if (form.dataset.gradeKind === "composite_items") {
      syncCompositeTotal(form, { clamp: true });
    }

    const singlePtsInput = getFormPointsInput(form);
    if (singlePtsInput && singlePtsInput.type !== "hidden") {
      clampPointsInput(singlePtsInput);
      syncInputColorState(singlePtsInput, parseDecimal(form.dataset.maxPoints));
    }

    if (applyGeneralComment && generalCommentEl) {
      const generalText = generalCommentEl.value.trim();
      const commentField = form.querySelector('textarea[name="teacher_comment"]');
      if (generalText !== "" && commentField && commentField.value.trim() === "") {
        commentField.value = generalText;
      }
    }

    const formData = new FormData(form);
    for (const [key, value] of Array.from(formData.entries())) {
      if (
        typeof value === "string" &&
        (key === "points_earned" || key.endsWith("[points]"))
      ) {
        formData.set(key, value.trim().replace(",", "."));
      }
    }

    const saveBtn = form.querySelector('button[type="submit"]');
    form.dataset.saving = "1";
    form.dataset.savingRevision = requestRevision;
    if (saveBtn) saveBtn.disabled = true;
    setFormStatus(form, "Đang lưu…", "");
    setGlobalState("Đang lưu điểm…", "");

    try {
      const response = await fetch(form.action, {
        method: "POST",
        body: formData,
        headers: {
          "X-Requested-With": "XMLHttpRequest",
          Accept: "application/json",
        },
        credentials: "same-origin",
      });

      let data = {};
      try {
        data = await response.json();
      } catch {
        data = { ok: false, error: "Phản hồi máy chủ không hợp lệ." };
      }

      if (!response.ok || !data.ok) {
        const errMsg = data.error || data.message || "Không thể lưu chấm bài.";
        setFormStatus(form, errMsg, "error");
        setGlobalState(errMsg, "error");
        return false;
      }

      form.dataset.dirty = form.dataset.gradeRevision === requestRevision ? "0" : "1";
      const qId = form.dataset.questionId || String(data.question_id || "");
      const maxPts = parseDecimal(form.dataset.maxPoints);
      const earnedDisplay =
        typeof data.question_earned_display === "string" && data.question_earned_display !== ""
          ? data.question_earned_display
          : formatScoreVi(data.question_earned);
      const scoreState =
        typeof data.score_state === "string" && data.score_state !== ""
          ? data.score_state
          : computeScoreState(data.question_earned, maxPts);
      const badgeLabel = isPassFailMode
        ? (typeof data.verdict_label === "string" && data.verdict_label !== ""
            ? data.verdict_label
            : (data.complete === false ? "Chờ chấm" : (scoreState === "full" ? "Đúng" : scoreState === "pending" ? "Chờ chấm" : "Sai")))
        : earnedDisplay;

      const isPartialKind = form.dataset.gradeKind === "word_translate" || form.dataset.gradeKind === "composite_items";
      const resolvedState = data.complete === false && isPartialKind
        ? (Number(data.question_earned) > 0.001 ? "partial" : "pending")
        : scoreState;
      updateScoreBadge(qId, badgeLabel, resolvedState);

      if (qId) {
        const navPill = workspace.querySelector(`[data-qnav-btn="manual"][data-qnav-qid="${qId}"]`);
        const card = workspace.querySelector(`[data-qcard="manual"][data-qcard-qid="${qId}"]`);
        if (data.complete !== false) {
          if (navPill) navPill.classList.add("is-graded");
          if (card) card.dataset.qcardGraded = "1";
          clearCardError(qId);
        } else {
          if (navPill) navPill.classList.remove("is-graded");
          if (card) card.dataset.qcardGraded = "0";
        }
      }

      updateSummaryUi(data);

      const savedMsg = data.message || "Đã lưu điểm";
      setFormStatus(form, savedMsg, "saved");
      const remaining = Number(workspace.dataset.pendingManual || 0);
      setGlobalState(
        remaining === 0 ? "Đã lưu đủ tất cả câu chấm tay" : "Đã lưu nháp",
        "saved"
      );

      return true;
    } catch {
      setFormStatus(form, "Lỗi kết nối. Vui lòng thử lưu lại.", "error");
      setGlobalState("Lỗi kết nối khi lưu điểm", "error");
      return false;
    } finally {
      form.dataset.saving = "0";
      if (saveBtn) saveBtn.disabled = false;
    }
  };

  // Serialize saves per question. If another edit arrives while a request is
  // in flight, send the latest form state after the current request completes.
  const saveForm = (form, options = {}) => {
    const pending = form.__snTgSavePromise;
    if (pending) {
      const revisionChanged = (form.dataset.gradeRevision || "0") !== (form.dataset.savingRevision || "0");
      const hasGeneralComment = Boolean(options.applyGeneralComment && generalCommentEl?.value.trim());
      if (revisionChanged || form.dataset.dirty === "1" || hasGeneralComment) {
        form.dataset.saveQueued = "1";
        if (hasGeneralComment) form.dataset.saveGeneralCommentQueued = "1";
      }
      return pending;
    }

    const run = async () => {
      let result = await saveFormRequest(form, options);
      while (form.dataset.saveQueued === "1") {
        const applyGeneralComment = form.dataset.saveGeneralCommentQueued === "1";
        form.dataset.saveQueued = "0";
        form.dataset.saveGeneralCommentQueued = "0";

        if (form.dataset.dirty !== "1" && !applyGeneralComment) break;
        if (!isFormReadyForAutoSave(form)) break;

        result = await saveFormRequest(form, { applyGeneralComment });
      }
      return result;
    };

    const current = run();
    form.__snTgSavePromise = current;
    const clearPending = () => {
      if (form.__snTgSavePromise === current) {
        delete form.__snTgSavePromise;
      }
    };
    current.then(clearPending, clearPending);
    return current;
  };

  const gradeForms = Array.from(workspace.querySelectorAll("[data-unified-grade-form]"));

  gradeForms.forEach((form) => {
    let debounceTimer = 0;

    if (form.dataset.gradeKind === "word_translate") {
      syncWordTranslateScores(form);
    }

    const scheduleAutoSave = (delayMs) => {
      window.clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(() => {
        if (isFormReadyForAutoSave(form)) {
          saveForm(form);
        }
      }, delayMs);
    };

    const markDirty = () => {
      form.dataset.dirty = "1";
      form.dataset.gradeRevision = String(Number(form.dataset.gradeRevision || 0) + 1);
      clearCardError(form.dataset.questionId);
    };

    // Gắn sự kiện trực tiếp nếu ô nhập điểm nằm ở header thẻ câu hỏi (liên kết qua form="...")
    const headerPtsInput = form.id
      ? workspace.querySelector(`[data-question-points-input][form="${CSS.escape(form.id)}"]`)
      : null;
    if (headerPtsInput) {
      headerPtsInput.addEventListener("input", () => {
        markDirty();
        syncInputColorState(headerPtsInput, parseDecimal(form.dataset.maxPoints));
        setFormStatus(form, "Chưa lưu thay đổi", "");
        scheduleAutoSave(650);
      });
      headerPtsInput.addEventListener("change", () => {
        markDirty();
        clampPointsInput(headerPtsInput);
        syncInputColorState(headerPtsInput, parseDecimal(form.dataset.maxPoints));
        scheduleAutoSave(300);
      });
    }

    form.addEventListener("submit", (event) => {
      event.preventDefault();
      window.clearTimeout(debounceTimer);
      saveForm(form, { applyGeneralComment: true });
    });

    form.addEventListener("change", (event) => {
      const target = event.target;
      markDirty();

      if (target instanceof HTMLInputElement && target.type === "radio") {
        if (form.dataset.gradeKind === "word_translate") {
          syncWordTranslateScores(form);
        }
        scheduleAutoSave(160);
        return;
      }

      if (target instanceof HTMLInputElement && target.hasAttribute("data-sub-points")) {
        syncCompositeTotal(form, { clamp: true });
        scheduleAutoSave(400);
        return;
      }

      if (target instanceof HTMLInputElement && target.hasAttribute("data-question-points-input")) {
        clampPointsInput(target);
        syncInputColorState(target, parseDecimal(form.dataset.maxPoints));
        scheduleAutoSave(400);
      }
    });

    form.addEventListener("input", (event) => {
      const target = event.target;
      markDirty();
      setFormStatus(form, "Chưa lưu thay đổi", "");

      if (target instanceof HTMLInputElement && target.hasAttribute("data-sub-points")) {
        syncInputColorState(target);
        syncCompositeTotal(form, { clamp: false });
        scheduleAutoSave(750);
      } else if (target instanceof HTMLInputElement && target.hasAttribute("data-question-points-input")) {
        syncInputColorState(target, parseDecimal(form.dataset.maxPoints));
        scheduleAutoSave(750);
      } else if (target instanceof HTMLTextAreaElement || target instanceof HTMLInputElement) {
        if (isFormReadyForAutoSave(form)) {
          scheduleAutoSave(900);
        }
      }
    });
  });

  const flushDirtyForms = async (applyGeneralComment) => {
    const dirtyForms = gradeForms.filter((f) => f.dataset.dirty === "1");
    if (dirtyForms.length === 0 && applyGeneralComment && generalCommentEl && generalCommentEl.value.trim() !== "") {
      const visibleManualCard = workspace.querySelector('[data-qcard="manual"]:not([hidden])');
      const activeForm = visibleManualCard?.querySelector("[data-unified-grade-form]");
      if (activeForm && isFormReadyForAutoSave(activeForm)) {
        return saveForm(activeForm, { applyGeneralComment: true });
      }
    }

    let allOk = true;
    for (const form of dirtyForms) {
      const ok = await saveForm(form, { applyGeneralComment });
      if (!ok) allOk = false;
    }
    return allOk;
  };

  const saveAssessmentComment = async () => {
    if (!publishForm || !generalCommentEl) return true;
    const field = publishForm.querySelector('[name="general_comment"]');
    if (field) field.value = generalCommentEl.value.trim();
    return true;
  };

  const saveAssessmentCommentDraft = async () => {
    if (!publishForm || !generalCommentEl) return false;
    const url = publishForm.querySelector("[data-comment-url]")?.dataset.commentUrl;
    if (!url) return false;
    await saveAssessmentComment();
    try {
      const response = await fetch(url, {
        method: "POST",
        body: new FormData(publishForm),
        credentials: "same-origin",
        headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
      });
      const data = await response.json();
      if (!response.ok || !data.ok) {
        showToast(data.message || "Không lưu được nhận xét chung.", true);
        return false;
      }
      return true;
    } catch (_) {
      showToast("Không thể kết nối máy chủ để lưu nhận xét.", true);
      return false;
    }
  };

  if (saveDraftBtn) {
    saveDraftBtn.addEventListener("click", async () => {
      if (publishForm) {
        const ok = await flushDirtyForms(false) && await saveAssessmentCommentDraft();
        if (ok) {
          setGlobalState("Đã lưu nháp thành công.", "saved");
          showToast("Đã lưu nháp thành công.");
        }
        return;
      }
      const dirtyForms = gradeForms.filter((f) => f.dataset.dirty === "1");
      if (dirtyForms.length > 0) {
        const ok = await flushDirtyForms(true);
        if (ok) showToast("Đã lưu nháp thành công.");
        return;
      }

      const visibleManualCard = workspace.querySelector('[data-qcard="manual"]:not([hidden])');
      const activeForm = visibleManualCard?.querySelector("[data-unified-grade-form]");
      if (activeForm && isFormReadyForAutoSave(activeForm)) {
        const ok = await saveForm(activeForm, { applyGeneralComment: true });
        if (ok) showToast("Đã lưu nháp thành công.");
      } else {
        setGlobalState("Đã lưu nháp thành công.", "saved");
        showToast("Đã lưu nháp thành công.");
      }
    });
  }

  let confirmedPublish = false;
  if (publishForm) {
    publishForm.addEventListener("submit", async (event) => {
      if (confirmedPublish) return;
      event.preventDefault();
      if (gradeForms.some((f) => f.dataset.dirty === "1")) {
        const flushed = await flushDirtyForms(false);
        if (!flushed) return;
      }
      if (Number(workspace.dataset.pendingManual || 0) > 0) {
        highlightFirstPendingQuestion();
        return;
      }
      openConfirm(async () => {
        const ok = await flushDirtyForms(false);
        if (!ok) return;
        if (Number(workspace.dataset.pendingManual || 0) > 0) {
          highlightFirstPendingQuestion();
          return;
        }
        await saveAssessmentComment();
        confirmedPublish = true;
        publishForm.submit();
      });
    });
  } else if (submitResultBtn && submitResultBtn.type === "button") {
    submitResultBtn.addEventListener("click", async () => {
      if (gradeForms.some((f) => f.dataset.dirty === "1")) {
        const flushed = await flushDirtyForms(true);
        if (!flushed) return;
      }
      if (Number(workspace.dataset.pendingManual || 0) > 0) {
        setGlobalState("Vui lòng chấm đủ tất cả câu chấm tay trước khi gửi", "error");
        highlightFirstPendingQuestion();
        return;
      }
      openConfirm(async () => {
        const ok = await flushDirtyForms(true);
        if (!ok) return;
        if (Number(workspace.dataset.pendingManual || 0) > 0) {
          setGlobalState("Vui lòng chấm đủ tất cả câu chấm tay trước khi gửi", "error");
          highlightFirstPendingQuestion();
          return;
        }
        const finishUrl = submitResultBtn.dataset.finishUrl || workspace.dataset.viewUrl;
        if (finishUrl) {
          window.location.href = finishUrl;
        }
      });
    });
  }
})();

(() => {
  const viewRoot = document.getElementById("snTgReadOnlyView");
  if (!viewRoot) {
    return;
  }

  const filterBtns = Array.from(viewRoot.querySelectorAll("[data-view-filter]"));
  const sections = Array.from(viewRoot.querySelectorAll("[data-view-section]"));
  const jumpLinks = Array.from(viewRoot.querySelectorAll("[data-view-group]"));

  const applyViewFilter = (filterKey) => {
    filterBtns.forEach((btn) => {
      const active = btn.dataset.viewFilter === filterKey;
      btn.classList.toggle("is-active", active);
      btn.setAttribute("aria-selected", active ? "true" : "false");
    });

    sections.forEach((sec) => {
      sec.hidden = filterKey !== "all" && sec.dataset.viewSection !== filterKey;
    });

    jumpLinks.forEach((link) => {
      link.hidden = filterKey !== "all" && link.dataset.viewGroup !== filterKey;
    });
  };

  filterBtns.forEach((btn) => {
    btn.addEventListener("click", () => {
      applyViewFilter(btn.dataset.viewFilter || "all");
    });
  });

  jumpLinks.forEach((link) => {
    link.addEventListener("click", (event) => {
      const href = link.getAttribute("href") || "";
      if (!href.startsWith("#")) return;
      const target = document.getElementById(href.slice(1));
      if (!target) return;
      event.preventDefault();
      target.scrollIntoView({ behavior: "smooth", block: "start" });
    });
  });

  // Dịch từ: nút Xem thêm N từ ở màn Xem chi tiết kết quả
  viewRoot.querySelectorAll("[data-wt-expand]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const tableWrap = btn.closest(".sn-tg-wt-table-wrap");
      const bar = btn.closest("[data-wt-more-bar]");
      if (!tableWrap || !bar) return;
      const total = Number(bar.dataset.wtTotal || 0);
      const isExpanded = btn.dataset.expanded === "1";
      tableWrap.querySelectorAll("[data-wt-extra]").forEach((row) => {
        row.hidden = isExpanded;
      });
      const label = bar.querySelector("[data-wt-count-label]");
      if (isExpanded) {
        btn.dataset.expanded = "0";
        btn.textContent = `Xem thêm ${Math.max(0, total - 10)} từ`;
        if (label) label.textContent = `Hiển thị 10/${total} từ`;
      } else {
        btn.dataset.expanded = "1";
        btn.textContent = "Thu gọn";
        if (label) label.textContent = `Hiển thị ${total}/${total} từ`;
      }
    });
  });
})();
