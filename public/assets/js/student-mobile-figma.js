(() => {
    "use strict";

    const MOBILE_MQ = window.matchMedia("(max-width: 900px)");
    const isMobile = () => MOBILE_MQ.matches;

    if (!document.body.classList.contains("is-student-mobile")) {
        return;
    }

    /* =========================================================================
       1. Mobile App Bar: Notification Bell -> /thong-bao & Settings -> Bottom Sheet
       ========================================================================= */
    const settingsSheet = document.getElementById("snMobileSettingsSheet");
    const logoutSheet = document.getElementById("snMobileLogoutSheet");
    const moreView = document.getElementById("snMobileMoreView");
    const moreTabBtn = document.getElementById("snMobileMoreTabBtn");
    const navItems = Array.from(document.querySelectorAll(".os-side-nav .os-side-item"));
    let previouslyActiveNav = navItems.find((el) => el !== moreTabBtn && el.classList.contains("is-on")) || null;

    const syncScrollLock = () => {
        const anyOpen =
            (settingsSheet && !settingsSheet.hidden) ||
            (logoutSheet && !logoutSheet.hidden) ||
            (moreView && !moreView.hidden) ||
            Boolean(document.querySelector("[data-sn-palette-sheet].is-mobile-open")) ||
            Boolean(isMobile() && document.getElementById("studentCourseSessionDropdown")?.open) ||
            Boolean(isMobile() && document.getElementById("snReviewDoneWrap")?.classList.contains("is-popover-open"));
        document.body.style.overflow = anyOpen ? "hidden" : "";
    };

    const closeAllSheets = () => {
        if (settingsSheet) settingsSheet.hidden = true;
        if (logoutSheet) logoutSheet.hidden = true;
        syncScrollLock();
    };

    const openSettingsSheet = () => {
        if (logoutSheet) logoutSheet.hidden = true;
        if (settingsSheet) {
            settingsSheet.hidden = false;
            syncScrollLock();
        }
    };

    const openLogoutSheet = () => {
        if (settingsSheet) settingsSheet.hidden = true;
        if (logoutSheet) {
            logoutSheet.hidden = false;
            syncScrollLock();
        }
    };

    const setMoreOpen = (open) => {
        if (!moreView || !moreTabBtn) return;
        moreView.hidden = !open;
        moreTabBtn.setAttribute("aria-expanded", open ? "true" : "false");

        if (open) {
            navItems.forEach((el) => {
                if (el !== moreTabBtn && el.classList.contains("is-on")) {
                    previouslyActiveNav = el;
                    el.classList.remove("is-on");
                }
            });
            moreTabBtn.classList.add("is-on");
        } else {
            const isOnMoreRoute = moreView.querySelector(".sn-m-more-row.is-current") !== null;
            if (!isOnMoreRoute) {
                moreTabBtn.classList.remove("is-on");
                if (previouslyActiveNav) {
                    previouslyActiveNav.classList.add("is-on");
                }
            }
        }
        syncScrollLock();
    };

    // Notification bell tap -> direct navigation to /thong-bao on mobile (Figma 1123:26144)
    document.querySelectorAll(".sn-topbar-notify-btn").forEach((summary) => {
        summary.addEventListener("click", (e) => {
            if (!isMobile()) return;
            const details = summary.closest("details");
            const viewAll = details?.querySelector(".notification-view-all");
            const href = viewAll?.getAttribute("href");
            if (href) {
                e.preventDefault();
                e.stopPropagation();
                if (details) details.removeAttribute("open");
                window.location.href = href;
            }
        });
    });

    // Settings gear tap -> Settings Bottom Sheet on mobile (Figma 1128:38150)
    document.querySelectorAll(".sn-topbar-setting-btn").forEach((summary) => {
        summary.addEventListener("click", (e) => {
            if (!isMobile()) return;
            e.preventDefault();
            e.stopPropagation();
            const details = summary.closest("details");
            if (details) details.removeAttribute("open");
            openSettingsSheet();
        });
    });

    // 5th tab "Thêm" toggle (Figma 1200:44809)
    moreTabBtn?.addEventListener("click", () => {
        if (!isMobile() || !moreView) return;
        setMoreOpen(moreView.hidden);
    });

    // Triggers inside "Thêm" & Sheets
    document.querySelectorAll("[data-sn-open-settings-sheet]").forEach((btn) => {
        btn.addEventListener("click", () => {
            openSettingsSheet();
        });
    });

    document.querySelectorAll("[data-sn-open-logout-sheet]").forEach((btn) => {
        btn.addEventListener("click", () => {
            openLogoutSheet();
        });
    });

    document.querySelectorAll("[data-sn-close-sheet]").forEach((btn) => {
        btn.addEventListener("click", closeAllSheets);
    });

    [settingsSheet, logoutSheet].forEach((sheet) => {
        sheet?.addEventListener("click", (e) => {
            if (e.target === sheet) {
                closeAllSheets();
            }
        });
    });

    document.addEventListener("keydown", (e) => {
        if (e.key !== "Escape") return;
        if ((settingsSheet && !settingsSheet.hidden) || (logoutSheet && !logoutSheet.hidden)) {
            closeAllSheets();
        } else if (moreView && !moreView.hidden) {
            setMoreOpen(false);
        }
    });

    // Close mobile overlays if resized to desktop
    MOBILE_MQ.addEventListener?.("change", () => {
        if (!isMobile()) {
            closeAllSheets();
            setMoreOpen(false);
            document.querySelectorAll("[data-sn-palette-sheet].is-mobile-open").forEach((el) => {
                el.classList.remove("is-mobile-open");
            });
            document.body.style.overflow = "";
        }
    });

    /* =========================================================================
       2. Course Session Dropdown Bottom Sheet close & scroll lock (#1140:37392)
       ========================================================================= */
    const sessionDd = document.getElementById("studentCourseSessionDropdown");
    if (sessionDd) {
        const syncSessionSheetClass = () => {
            document.body.classList.toggle("has-session-sheet-open", isMobile() && sessionDd.open);
        };
        sessionDd.addEventListener("toggle", () => {
            syncSessionSheetClass();
            if (isMobile()) {
                syncScrollLock();
            }
        });
        sessionDd.querySelectorAll("[data-sn-close-session-dd]").forEach((btn) => {
            btn.addEventListener("click", (e) => {
                e.preventDefault();
                sessionDd.removeAttribute("open");
                syncSessionSheetClass();
                syncScrollLock();
            });
        });
    }

    /* =========================================================================
       2b. Teacher Review View-Only Bottom Sheet (#1868:35445) & Multi-part Record Switcher (#1148:38242)
       ========================================================================= */
    const reviewDoneWrap = document.getElementById("snReviewDoneWrap");
    if (reviewDoneWrap) {
        const syncReviewPopoverClass = () => {
            const isOpen = isMobile() && reviewDoneWrap.classList.contains("is-popover-open");
            document.body.classList.toggle("has-review-popover-open", isOpen);
            syncScrollLock();
        };
        const obs = new MutationObserver(syncReviewPopoverClass);
        obs.observe(reviewDoneWrap, { attributes: true, attributeFilter: ["class"] });

        reviewDoneWrap.querySelectorAll("[data-sn-close-review-popover]").forEach((btn) => {
            btn.addEventListener("click", () => {
                reviewDoneWrap.classList.remove("is-popover-open");
                const chip = document.getElementById("snReviewDoneChip");
                chip?.setAttribute("aria-expanded", "false");
                syncReviewPopoverClass();
            });
        });
    }

    document.querySelectorAll("[data-sn-record-parts]").forEach((wrap) => {
        const panes = Array.from(wrap.querySelectorAll("[data-sn-record-pane]"));
        const btns = Array.from(wrap.querySelectorAll("[data-sn-record-switch]"));
        btns.forEach((btn) => {
            btn.addEventListener("click", () => {
                const idx = btn.getAttribute("data-sn-record-switch");
                btns.forEach((b) => b.classList.toggle("is-active", b === btn));
                panes.forEach((p) => p.classList.toggle("is-active", p.getAttribute("data-sn-record-pane") === idx));
            });
        });
    });

    /* =========================================================================
       3. Mobile Profile (#1128:38324) & Change Password (#1128:40677) Readiness
       ========================================================================= */
    const initMobileProfile = () => {
        if (!isMobile()) return;
        const profileForm = document.getElementById("profileForm");
        const btnEditProfile = document.getElementById("btnEditProfile");
        const btnChooseAvatar = document.getElementById("btnChooseAvatar");
        const avatarInput = document.getElementById("avatar");

        if (profileForm && btnChooseAvatar && avatarInput) {
            btnChooseAvatar.addEventListener(
                "click",
                () => {
                    if (profileForm.dataset.profileEditing !== "1" && btnEditProfile) {
                        btnEditProfile.click();
                    }
                },
                true
            );
        }
    };

    const initMobilePassword = () => {
        if (!isMobile()) return;
        const pwForm = document.getElementById("passwordForm");
        const btnEditPw = document.getElementById("btnEditPassword");
        const btnSubmitPw = document.getElementById("btnSubmitPassword");
        const curInput = document.getElementById("current_password");
        const newInput = document.getElementById("password");
        const cfInput = document.getElementById("password_confirmation");

        if (!pwForm) return;

        // Figma #1128:40677 opens password form directly ready to type on mobile
        if (pwForm.classList.contains("is-locked") && btnEditPw) {
            btnEditPw.click();
            if (document.activeElement && document.activeElement.tagName === "INPUT") {
                document.activeElement.blur();
            }
        }

        const syncSubmitLook = () => {
            if (!btnSubmitPw) return;
            const curOk = (curInput?.value || "").trim().length > 0;
            const newVal = newInput?.value || "";
            const newOk = newVal.length >= 8;
            const cfOk = (cfInput?.value || "") === newVal && newOk;
            btnSubmitPw.classList.toggle("is-disabled-look", !(curOk && newOk && cfOk));
        };

        [curInput, newInput, cfInput].forEach((el) => el?.addEventListener("input", syncSubmitLook));
        syncSubmitLook();
    };

    /* =========================================================================
       4. Mobile Quiz & Exam Question Palette Sheet + Sticky Progress/Timer Sync
       ========================================================================= */
    const initMobileQuizControls = () => {
        // Palette sheet open / close triggers
        document.querySelectorAll("[data-sn-palette-open]").forEach((btn) => {
            btn.addEventListener("click", () => {
                const container = btn.closest("form") || document;
                const sheet = container.querySelector("[data-sn-palette-sheet]");
                if (sheet) {
                    sheet.classList.add("is-mobile-open");
                    syncScrollLock();
                }
            });
        });

        document.querySelectorAll("[data-sn-palette-close]").forEach((btn) => {
            btn.addEventListener("click", () => {
                const sheet = btn.closest("[data-sn-palette-sheet]");
                if (sheet) {
                    sheet.classList.remove("is-mobile-open");
                    syncScrollLock();
                }
            });
        });

        // Close palette automatically after jumping to a question on mobile
        document.querySelectorAll("[data-quiz-jump], [data-exam-jump]").forEach((btn) => {
            btn.addEventListener("click", () => {
                if (!isMobile()) return;
                const sheet = btn.closest("[data-sn-palette-sheet]");
                if (sheet) {
                    sheet.classList.remove("is-mobile-open");
                    syncScrollLock();
                }
            });
        });

        const parseTimerSeconds = (raw) => {
            const parts = String(raw || "").trim().split(":").map((n) => parseInt(n, 10));
            if (parts.some((n) => Number.isNaN(n))) return null;
            if (parts.length === 2) return parts[0] * 60 + parts[1];
            if (parts.length === 3) return parts[0] * 3600 + parts[1] * 60 + parts[2];
            return null;
        };

        const syncUrgentTimer = (container, timerText, pillEl) => {
            const secs = parseTimerSeconds(timerText);
            const isLow = secs !== null && secs > 0 && secs <= 60;
            pillEl?.classList.toggle("is-urgent", isLow);
            const banner = container?.querySelector("[data-m-low-time-banner]");
            if (banner) {
                banner.hidden = !isLow;
            }
        };

        // Mirror Course Quiz progress & timer into mobile sticky footer
        document.querySelectorAll("[data-sn-quiz-flow]").forEach((flow) => {
            const srcText = flow.querySelector("[data-quiz-progress-text]");
            const dstText = flow.querySelector("[data-m-quiz-progress-text]");
            const srcFill = flow.querySelector("[data-quiz-progress-fill]");
            const dstFill = flow.querySelector("[data-m-quiz-progress-fill]");
            const srcTimer = flow.querySelector("[data-quiz-timer] [data-timer-label]");
            const dstTimer = flow.querySelector("[data-m-quiz-timer-val]");
            const dstTimerPill = flow.querySelector("[data-m-quiz-timer-mirror]");

            const syncQuiz = () => {
                if (srcText && dstText) dstText.textContent = srcText.textContent;
                if (srcFill && dstFill) dstFill.style.width = srcFill.style.width || "0%";
                if (srcTimer && dstTimer) {
                    dstTimer.textContent = srcTimer.textContent;
                    syncUrgentTimer(flow, srcTimer.textContent, dstTimerPill);
                }
            };

            [srcText, srcFill, srcTimer].forEach((node) => {
                if (!node) return;
                const obs = new MutationObserver(syncQuiz);
                obs.observe(node, { childList: true, characterData: true, subtree: true, attributes: true });
            });
            syncQuiz();
        });

        // Mirror Exam progress & timer into mobile sticky footer
        const examForm = document.getElementById("snExamQuizForm");
        const examSrcText = document.getElementById("snExamProgressText");
        const examDstText = document.querySelector("[data-m-exam-progress-text]");
        const examSrcFill = document.getElementById("snExamProgressFill");
        const examDstFill = document.querySelector("[data-m-exam-progress-fill]");
        const examSrcTimer = document.querySelector("#snExamQuizForm [data-quiz-timer] [data-timer-label]");
        const examDstTimer = document.querySelector("[data-m-exam-timer-val]");
        const examDstTimerPill = document.querySelector("[data-m-exam-timer-mirror]");

        if (examSrcText || examSrcFill || examSrcTimer) {
            const syncExam = () => {
                if (examSrcText && examDstText) examDstText.textContent = examSrcText.textContent;
                if (examSrcFill && examDstFill) examDstFill.style.width = examSrcFill.style.width || "0%";
                if (examSrcTimer && examDstTimer) {
                    examDstTimer.textContent = examSrcTimer.textContent;
                    syncUrgentTimer(examForm, examSrcTimer.textContent, examDstTimerPill);
                }
            };

            [examSrcText, examSrcFill, examSrcTimer].forEach((node) => {
                if (!node) return;
                const obs = new MutationObserver(syncExam);
                obs.observe(node, { childList: true, characterData: true, subtree: true, attributes: true });
            });
            syncExam();
        }
    };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            initMobileProfile();
            initMobilePassword();
            initMobileQuizControls();
        });
    } else {
        initMobileProfile();
        initMobilePassword();
        initMobileQuizControls();
    }
})();
