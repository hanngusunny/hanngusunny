(() => {
  const boards = document.querySelectorAll("[data-session-essay-translate-board]");

  if (!boards.length) return;

  boards.forEach((board) => {
    const completeInput = board.querySelector("[data-essay-translate-complete-input]");
    const inputs = [...board.querySelectorAll("[data-essay-translate-input]")];
    const status = board.querySelector("[data-essay-translate-status]");

    if (!completeInput || inputs.length === 0) return;

    const hydrateFromHidden = () => {
      const raw = String(completeInput.value || "").trim();
      if (!raw) return;

      try {
        const saved = JSON.parse(raw);
        const rows = Array.isArray(saved?.translations)
          ? saved.translations
          : Array.isArray(saved?.sentences)
            ? saved.sentences
            : Array.isArray(saved?.answers)
              ? saved.answers
              : null;

        if (rows) {
          inputs.forEach((input, index) => {
            if (typeof rows[index] === "string" && !input.value) {
              input.value = rows[index];
            }
          });
        }
      } catch (_error) {
        if (!inputs[0].value) {
          inputs[0].value = raw;
        }
      }
    };

    const sync = (emitEvent = true) => {
      const translations = inputs.map((input) => String(input.value || "").trim());
      const filled = translations.filter((value) => value !== "").length;
      const allFilled = filled === inputs.length && inputs.length > 0;
      const nextValue = filled > 0 ? JSON.stringify({ translations }) : "";

      if (completeInput.value !== nextValue) {
        completeInput.value = nextValue;
        if (emitEvent) {
          completeInput.dispatchEvent(new Event("input", { bubbles: true }));
        }
      }

      if (status) {
        if (allFilled) {
          status.textContent = `Đã dịch đủ ${inputs.length}/${inputs.length} câu — bạn có thể nộp bài.`;
          status.classList.add("is-complete");
        } else {
          status.textContent = `Đã dịch ${filled}/${inputs.length} câu.`;
          status.classList.remove("is-complete");
        }
      }
    };

    hydrateFromHidden();
    board._restoreEssayTranslateFromInput = () => {
      hydrateFromHidden();
      sync(false);
    };

    inputs.forEach((input) => {
      input.addEventListener("input", () => sync(true));
    });

    board.closest("form")?.addEventListener("submit", () => sync(false), true);
    sync(false);
  });
})();
