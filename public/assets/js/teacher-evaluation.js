/**
 * SUNNY — Tương tác màn Đánh giá Giáo viên (#681:61594 & #673:68662–74469)
 * 1) Lọc tức thì thẻ khóa học trên màn tổng quan
 * 2) Cột trái: tìm kiếm học viên theo tên/email, 3 tab lọc (Tất cả / Chưa xong / Đã đánh giá), trạng thái trống
 * 3) Cột phải: Lưu nháp, validate 3 tiêu chí, Modal xác nhận gửi/sửa, chế độ chỉnh sửa sau gửi, Guard rời trang chưa lưu
 */
(function () {
  'use strict';

  function stripVietnamese(str) {
    return String(str || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/đ/g, 'd')
      .replace(/Đ/g, 'D')
      .toLowerCase()
      .trim();
  }

  /* ----------------------------------------------------------------------
     1. Màn tổng quan khóa học: lọc live theo tên khóa
     ---------------------------------------------------------------------- */
  const searchInput = document.getElementById('snTeCourseSearch');
  const courseGrid = document.getElementById('snTeCourseGrid');
  const liveEmpty = document.getElementById('snTeLiveEmpty');

  if (searchInput && courseGrid) {
    const cards = Array.from(courseGrid.querySelectorAll('.sn-te-card'));

    const applyFilter = () => {
      const q = stripVietnamese(searchInput.value);
      let visibleCount = 0;

      cards.forEach((card) => {
        const name = stripVietnamese(card.dataset.courseName || card.textContent || '');
        const match = q === '' || name.includes(q);
        card.hidden = !match;
        if (match) visibleCount += 1;
      });

      if (liveEmpty) {
        liveEmpty.hidden = visibleCount > 0;
      }
    };

    searchInput.addEventListener('input', applyFilter);
  }

  /* ----------------------------------------------------------------------
     2. Cột trái: Cuộn HV đang chọn + Tìm kiếm & 3 tab lọc trạng thái
     ---------------------------------------------------------------------- */
  const active = document.getElementById('teacher-eval-student-active');
  const studentList = document.getElementById('snTeStudentList') || (active && active.closest('.teacher-eval-student-list'));

  if (active && studentList) {
    const top = active.offsetTop - studentList.offsetTop - (studentList.clientHeight / 2) + (active.clientHeight / 2);
    studentList.scrollTop = Math.max(0, top);
  }

  const studentSearchInput = document.getElementById('snTeStudentSearch');
  const studentFilterTabs = Array.from(document.querySelectorAll('[data-te-student-filter]'));
  const studentItems = Array.from(document.querySelectorAll('[data-te-student-item]'));
  const studentEmptyEl = document.getElementById('snTeStudentEmpty');
  const studentEmptyDesc = document.getElementById('snTeStudentEmptyDesc');
  let activeStudentFilter = 'all';

  function applyStudentFilter() {
    if (studentItems.length === 0) return;
    const rawQ = studentSearchInput ? studentSearchInput.value.trim() : '';
    const needle = stripVietnamese(rawQ);
    let visible = 0;

    studentItems.forEach((item) => {
      const st = item.dataset.studentStatus || 'pending';
      const hay = stripVietnamese(item.dataset.studentSearch || item.textContent || '');
      const statusOk = activeStudentFilter === 'all'
        || (activeStudentFilter === 'evaluated' && st === 'evaluated')
        || (activeStudentFilter === 'pending' && st !== 'evaluated');
      const queryOk = needle === '' || hay.includes(needle);
      const show = statusOk && queryOk;
      item.hidden = !show;
      if (show) visible += 1;
    });

    if (studentEmptyEl) {
      studentEmptyEl.hidden = visible > 0;
      if (visible === 0 && studentEmptyDesc) {
        studentEmptyDesc.textContent = rawQ !== ''
          ? 'Không có học viên nào khớp "' + rawQ + '". Thử từ khóa khác hoặc đổi bộ lọc.'
          : 'Không có học viên nào trong nhóm trạng thái này.';
      }
    }
  }

  if (studentSearchInput) {
    studentSearchInput.addEventListener('input', applyStudentFilter);
  }

  studentFilterTabs.forEach((tabBtn) => {
    tabBtn.addEventListener('click', () => {
      activeStudentFilter = tabBtn.dataset.teStudentFilter || 'all';
      studentFilterTabs.forEach((btn) => {
        const on = btn === tabBtn;
        btn.classList.toggle('is-active', on);
        btn.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      applyStudentFilter();
    });
  });

  /* ----------------------------------------------------------------------
     3. Toast & Modal dùng chung (#673:69509 / #673:70483 / #681:61907)
     ---------------------------------------------------------------------- */
  const toastEl = document.getElementById('snTeToast');
  const toastMsgEl = document.getElementById('snTeToastMsg');
  let toastTimer = 0;

  function showToast(message, isError) {
    if (!message) return;
    if (window.TemplateUI && typeof window.TemplateUI.toast === 'function') {
      window.TemplateUI.toast(isError ? 'error' : 'success', message);
      return;
    }
    if (!toastEl || !toastMsgEl) return;
    toastMsgEl.textContent = message;
    toastEl.classList.toggle('is-error', Boolean(isError));
    toastEl.hidden = false;
    window.requestAnimationFrame(() => toastEl.classList.add('is-visible'));
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => {
      toastEl.classList.remove('is-visible');
      window.setTimeout(() => {
        if (!toastEl.classList.contains('is-visible')) {
          toastEl.hidden = true;
        }
      }, 220);
    }, 3400);
  }

  const modalRoot = document.getElementById('snTeConfirmModal');
  const modalBackdrop = document.getElementById('snTeConfirmBackdrop');
  const modalTitle = document.getElementById('snTeConfirmTitle');
  const modalDesc = document.getElementById('snTeConfirmDesc');
  const modalCancel = document.getElementById('snTeConfirmCancel');
  const modalOk = document.getElementById('snTeConfirmOk');
  let modalConfirmHandler = null;
  let modalCancelHandler = null;

  function closeModal(runCancel) {
    const cancelCb = runCancel ? modalCancelHandler : null;
    modalConfirmHandler = null;
    modalCancelHandler = null;
    if (modalRoot) modalRoot.hidden = true;
    if (typeof cancelCb === 'function') cancelCb();
  }

  function openModal(opts) {
    if (!modalRoot || !modalTitle || !modalDesc) {
      if (typeof opts.onConfirm === 'function') opts.onConfirm();
      return;
    }
    modalTitle.textContent = opts.title || 'Xác nhận';
    modalDesc.textContent = opts.desc || '';
    if (modalCancel) modalCancel.textContent = opts.cancelText || 'Hủy';
    if (modalOk) modalOk.textContent = opts.okText || 'Xác nhận';
    modalConfirmHandler = opts.onConfirm || null;
    modalCancelHandler = opts.onCancel || null;
    modalRoot.hidden = false;
  }

  if (modalCancel) modalCancel.addEventListener('click', () => closeModal(true));
  if (modalBackdrop) modalBackdrop.addEventListener('click', () => closeModal(true));
  if (modalOk) {
    modalOk.addEventListener('click', () => {
      const cb = modalConfirmHandler;
      closeModal(false);
      if (typeof cb === 'function') cb();
    });
  }

  document.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape' && modalRoot && !modalRoot.hidden) {
      closeModal(true);
    }
  });

  /* ----------------------------------------------------------------------
     4. Form đánh giá: Chỉnh sửa sau gửi, Lưu nháp, Validate, Confirm & Guard
     ---------------------------------------------------------------------- */
  const workspace = document.getElementById('snTeEvalWorkspace');
  const evalForm = document.getElementById('snTeEvalForm');
  const submittedView = document.getElementById('snTeSubmittedView');
  const startEditBtn = document.getElementById('snTeStartEditBtn');
  const cancelEditBtn = document.getElementById('snTeCancelEditBtn');
  const draftBtn = document.getElementById('snTeDraftBtn');
  const modeInput = document.getElementById('snTeEvalMode');
  const dirtyStateEl = document.getElementById('snTeDirtyState');
  const charCountEl = document.getElementById('snTeCharCount');
  const commentTextarea = document.getElementById('comment');
  const scoreSelects = evalForm ? Array.from(evalForm.querySelectorAll('[data-te-score-select]')) : [];

  const studentName = workspace ? (workspace.dataset.studentName || 'học viên') : 'học viên';
  const weekLabel = workspace ? (workspace.dataset.weekLabel || 'tuần này') : 'tuần này';
  const isAlreadySubmitted = workspace ? workspace.dataset.isSubmitted === '1' : false;

  let isDirty = false;
  let bypassConfirm = false;

  function markDirty() {
    isDirty = true;
    if (dirtyStateEl) {
      dirtyStateEl.textContent = 'Chưa lưu';
      dirtyStateEl.classList.add('is-dirty');
    }
  }

  function clearFieldError(sel) {
    const wrap = sel.closest('[data-te-score-field]');
    if (!wrap) return;
    wrap.classList.remove('has-error');
    const err = wrap.querySelector('[data-te-field-err]');
    if (err) err.hidden = true;
  }

  function validateThreeCriteria() {
    let valid = true;
    scoreSelects.forEach((sel) => {
      clearFieldError(sel);
      if (!sel.value) {
        valid = false;
        const wrap = sel.closest('[data-te-score-field]');
        if (wrap) {
          wrap.classList.add('has-error');
          const err = wrap.querySelector('[data-te-field-err]');
          if (err) {
            err.textContent = 'Chọn mức 1–5';
            err.hidden = false;
          }
        }
      }
    });
    return valid;
  }

  scoreSelects.forEach((sel) => {
    sel.addEventListener('change', () => {
      clearFieldError(sel);
      markDirty();
    });
  });

  if (commentTextarea) {
    commentTextarea.addEventListener('input', () => {
      markDirty();
      if (charCountEl) {
        charCountEl.textContent = commentTextarea.value.trim().length + ' ký tự';
      }
    });
  }

  document.addEventListener('sn-te-editor-change', (ev) => {
    const detail = ev.detail || {};
    if (charCountEl && typeof detail.length === 'number') {
      charCountEl.textContent = detail.length + ' ký tự';
    }
    if (detail.isDirty) {
      markDirty();
    }
  });

  if (startEditBtn && evalForm && submittedView) {
    startEditBtn.addEventListener('click', () => {
      submittedView.hidden = true;
      evalForm.hidden = false;
    });
  }

  if (cancelEditBtn && evalForm && submittedView) {
    cancelEditBtn.addEventListener('click', () => {
      const doCancel = () => {
        isDirty = false;
        evalForm.hidden = true;
        submittedView.hidden = false;
      };
      if (isDirty) {
        openModal({
          title: 'Hủy thay đổi chưa lưu?',
          desc: 'Các chỉnh sửa đánh giá cho ' + studentName + ' sẽ không được lưu.',
          cancelText: 'Tiếp tục chỉnh sửa',
          okText: 'Hủy thay đổi',
          onConfirm: doCancel,
        });
      } else {
        doCancel();
      }
    });
  }

  if (draftBtn && evalForm && modeInput) {
    draftBtn.addEventListener('click', () => {
      modeInput.value = 'draft';
      bypassConfirm = true;
      isDirty = false;
      if (typeof tinymce !== 'undefined') tinymce.triggerSave();
      evalForm.submit();
    });
  }

  if (evalForm) {
    evalForm.addEventListener('submit', (ev) => {
      if (bypassConfirm) return;
      if (modeInput) modeInput.value = 'submit';

      if (!validateThreeCriteria()) {
        ev.preventDefault();
        showToast('Chưa hoàn thành nhận xét', true);
        return;
      }

      ev.preventDefault();
      openModal({
        title: isAlreadySubmitted
          ? 'Cập nhật đánh giá ' + weekLabel + '?'
          : 'Gửi đánh giá ' + weekLabel + '?',
        desc: isAlreadySubmitted
          ? 'Thay đổi đánh giá của ' + studentName + ' sẽ được cập nhật và hiển thị cho học viên.'
          : 'Đánh giá của ' + studentName + ' sẽ được gửi đến học viên. Học viên có thể xem điểm và nhận xét sau khi gửi.',
        cancelText: 'Hủy',
        okText: isAlreadySubmitted ? 'Xác nhận cập nhật' : 'Xác nhận gửi',
        onConfirm: () => {
          bypassConfirm = true;
          isDirty = false;
          if (typeof tinymce !== 'undefined') tinymce.triggerSave();
          evalForm.submit();
        },
      });
    });
  }

  /* Guard chuyển học viên / quay lại danh sách khi có thay đổi chưa lưu (#681:61907) */
  document.querySelectorAll('[data-te-nav-guard]').forEach((link) => {
    link.addEventListener('click', (ev) => {
      if (!isDirty || !evalForm || evalForm.hidden) return;
      const href = link.getAttribute('href');
      if (!href) return;
      ev.preventDefault();
      openModal({
        title: 'Đánh giá chưa được lưu',
        desc: 'Đánh giá của ' + studentName + ' chưa được lưu. Bạn muốn tiếp tục chỉnh sửa hay chuyển mà không lưu?',
        cancelText: 'Tiếp tục chỉnh sửa',
        okText: 'Chuyển không lưu',
        onConfirm: () => {
          isDirty = false;
          window.location.href = href;
        },
      });
    });
  });

  const weekForm = document.getElementById('teacher-eval-week-form');
  const weekSelect = document.getElementById('teacher-eval-week-select');

  if (weekForm && weekSelect) {
    weekSelect.addEventListener('change', () => {
      if (!isDirty || !evalForm || evalForm.hidden) {
        weekForm.submit();
        return;
      }
      const prevWeek = weekSelect.dataset.initialWeek || '';
      openModal({
        title: 'Đánh giá chưa được lưu',
        desc: 'Đánh giá của ' + studentName + ' chưa được lưu. Bạn có chắc muốn đổi tuần mà không lưu?',
        cancelText: 'Tiếp tục chỉnh sửa',
        okText: 'Chuyển không lưu',
        onCancel: () => {
          if (prevWeek) weekSelect.value = prevWeek;
        },
        onConfirm: () => {
          isDirty = false;
          weekForm.submit();
        },
      });
    });
  }
})();
