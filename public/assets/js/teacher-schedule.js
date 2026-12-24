/**
 * SUNNY — Lịch dạy Giáo viên chuẩn Figma (#602:68769)
 * Hỗ trợ 3 chế độ Ngày (mặc định) / Tuần / Tháng, lọc khóa học và Popover chi tiết buổi dạy.
 */
(function () {
  const root = document.getElementById('teacherScheduleApp');
  if (!root) return;

  let sessions = [];
  let courses = [];
  try {
    sessions = JSON.parse(root.dataset.sessions || '[]');
  } catch (e) {
    sessions = [];
  }
  try {
    courses = JSON.parse(root.dataset.courses || '[]');
  } catch (e) {
    courses = [];
  }

  const todayServerKey = root.dataset.today || '';
  const serverNow = Number(root.dataset.serverNow || 0);
  const clockOffsetSec = serverNow > 0 ? serverNow - Math.floor(Date.now() / 1000) : 0;
  const teacherName = root.dataset.teacherName || 'Giáo viên';
  const teacherInitials = root.dataset.teacherInitials || 'GV';
  const emptyDayText = root.dataset.emptyDay || 'Không có buổi dạy nào trong ngày này.';
  const bodyEl = root.querySelector('.sn-ts-calendar-body');
  const labelEl = root.querySelector('.sn-ts-date-label');
  const viewButtons = Array.from(root.querySelectorAll('.sn-ts-view-btn[data-view]'));
  const prevBtn = root.querySelector('.sn-ts-prev');
  const nextBtn = root.querySelector('.sn-ts-next');
  const todayBtn = root.querySelector('.sn-ts-today-btn');
  const allChipBtn = root.querySelector('.sn-ts-chip[data-course-filter="all"]');
  const courseChipBtns = Array.from(root.querySelectorAll('.sn-ts-chip[data-course-filter]:not([data-course-filter="all"])'));

  const popoverEl = document.getElementById('teacherSchedulePopover');
  const backdropEl = document.getElementById('teacherScheduleBackdrop');

  const HOUR_HEIGHT = 44;
  const DEFAULT_START_HOUR = 8;
  const DEFAULT_END_HOUR = 23; // 08:00 -> 23:00 (15 hàng giờ: 08:00..22:00 = 660px chuẩn Figma)
  const MAX_MONTH_EVENTS = 2;

  const VI_WEEKDAYS_LONG = ['Chủ Nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];
  const VI_WEEKDAYS_DAY_HEAD = ['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'];
  const VI_MONTHS = [
    'Tháng 1', 'Tháng 2', 'Tháng 3', 'Tháng 4', 'Tháng 5', 'Tháng 6',
    'Tháng 7', 'Tháng 8', 'Tháng 9', 'Tháng 10', 'Tháng 11', 'Tháng 12',
  ];

  const sessionsById = new Map();
  sessions.forEach((s) => {
    sessionsById.set(String(s.id), s);
  });

  const allCourseIds = courses.map((c) => String(c.id));
  const selectedCourseIds = new Set(allCourseIds);

  let view = root.dataset.defaultView || 'day';
  let cursor = todayServerKey ? parseDateKey(todayServerKey) : startOfDay(new Date());
  let activePopoverSessionId = null;
  let activeAnchorEl = null;

  /* ---------- Utilities ---------- */
  function startOfDay(date) {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate());
  }

  function pad(n) {
    return String(n).padStart(2, '0');
  }

  function formatDateKey(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
  }

  function parseDateKey(key) {
    const parts = String(key || '').split('-').map(Number);
    if (parts.length !== 3 || parts.some(Number.isNaN)) {
      return startOfDay(new Date());
    }
    return new Date(parts[0], parts[1] - 1, parts[2]);
  }

  function getTodayKey() {
    return todayServerKey || formatDateKey(new Date());
  }

  function formatFullDateLabel(date) {
    return `${VI_WEEKDAYS_LONG[date.getDay()]}, ${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
  }

  function parseMinutes(hhmm) {
    const parts = String(hhmm || '').split(':');
    const h = parseInt(parts[0], 10);
    const m = parseInt(parts[1] || '0', 10);
    if (Number.isNaN(h)) return 0;
    return h * 60 + (Number.isNaN(m) ? 0 : m);
  }

  function escapeHtml(text) {
    return String(text ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function getWeekDays(anchor) {
    const day = anchor.getDay();
    const mondayOffset = day === 0 ? -6 : 1 - day;
    const monday = new Date(anchor.getFullYear(), anchor.getMonth(), anchor.getDate() + mondayOffset);
    return Array.from({ length: 7 }, (_, i) => (
      new Date(monday.getFullYear(), monday.getMonth(), monday.getDate() + i)
    ));
  }

  function filteredSessions() {
    if (allCourseIds.length === 0) {
      return sessions;
    }
    return sessions.filter((s) => selectedCourseIds.has(String(s.course_id)));
  }

  function sessionsForDate(dateKey) {
    return filteredSessions()
      .filter((s) => s.date === dateKey)
      .sort((a, b) => parseMinutes(a.start_time) - parseMinutes(b.start_time));
  }

  function nearestSessionDateKey() {
    const list = filteredSessions();
    if (list.length === 0) return null;
    const todayKey = getTodayKey();
    const upcoming = list.find((s) => s.date >= todayKey);
    return upcoming ? upcoming.date : list[list.length - 1].date;
  }

  /* ---------- Controls & Filter Chips ---------- */
  function syncViewButtons() {
    viewButtons.forEach((btn) => {
      const isActive = btn.dataset.view === view;
      btn.classList.toggle('is-active', isActive);
      btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
    });
  }

  function syncCourseChips() {
    const allSelected = allCourseIds.length === 0 || selectedCourseIds.size === allCourseIds.length;
    if (allChipBtn) {
      allChipBtn.classList.toggle('is-selected', allSelected);
      allChipBtn.setAttribute('aria-pressed', allSelected ? 'true' : 'false');
    }
    courseChipBtns.forEach((btn) => {
      const id = btn.dataset.courseFilter || '';
      const on = selectedCourseIds.has(id);
      btn.classList.toggle('is-selected', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }

  viewButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      const nextView = btn.dataset.view || 'day';
      if (nextView === view) return;
      view = nextView;
      closePopover();
      syncViewButtons();
      render();
    });
  });

  prevBtn?.addEventListener('click', () => {
    shiftCursor(-1);
    closePopover();
    render();
  });

  nextBtn?.addEventListener('click', () => {
    shiftCursor(1);
    closePopover();
    render();
  });

  todayBtn?.addEventListener('click', () => {
    cursor = parseDateKey(getTodayKey());
    closePopover();
    render();
  });

  allChipBtn?.addEventListener('click', () => {
    allCourseIds.forEach((id) => selectedCourseIds.add(id));
    closePopover();
    syncCourseChips();
    render();
  });

  courseChipBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.dataset.courseFilter || '';
      if (!id) return;

      if (selectedCourseIds.size === allCourseIds.length && allCourseIds.length > 1) {
        // Khi đang chọn tất cả, bấm 1 khóa sẽ tắt khóa đó theo đúng kiểu filter chip toggle
        selectedCourseIds.delete(id);
      } else if (selectedCourseIds.has(id)) {
        selectedCourseIds.delete(id);
        if (selectedCourseIds.size === 0) {
          // Tự bật lại tất cả để tránh trống toàn bộ vô ý
          allCourseIds.forEach((cid) => selectedCourseIds.add(cid));
        }
      } else {
        selectedCourseIds.add(id);
      }

      closePopover();
      syncCourseChips();
      render();
    });
  });

  function shiftCursor(direction) {
    if (view === 'month') {
      cursor = new Date(cursor.getFullYear(), cursor.getMonth() + direction, 1);
      return;
    }
    if (view === 'week') {
      cursor = new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + direction * 7);
      return;
    }
    cursor = new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + direction);
  }

  function updateHeaderLabel() {
    if (!labelEl) return;
    if (view === 'month') {
      labelEl.textContent = `${VI_MONTHS[cursor.getMonth()]}, ${cursor.getFullYear()}`;
      return;
    }
    if (view === 'week') {
      const week = getWeekDays(cursor);
      const first = week[0];
      const last = week[6];
      if (first.getFullYear() === last.getFullYear()) {
        labelEl.textContent = `${pad(first.getDate())}/${pad(first.getMonth() + 1)} – ${pad(last.getDate())}/${pad(last.getMonth() + 1)}/${last.getFullYear()}`;
      } else {
        labelEl.textContent = `${pad(first.getDate())}/${pad(first.getMonth() + 1)}/${first.getFullYear()} – ${pad(last.getDate())}/${pad(last.getMonth() + 1)}/${last.getFullYear()}`;
      }
      return;
    }
    labelEl.textContent = formatFullDateLabel(cursor);
  }

  /* ---------- Timeline Layout Helpers ---------- */
  function computeHourBounds(daySessionLists) {
    let startHour = DEFAULT_START_HOUR;
    let endHour = DEFAULT_END_HOUR;

    daySessionLists.forEach((list) => {
      list.forEach((s) => {
        const startMin = parseMinutes(s.start_time);
        const endMin = Math.max(startMin + 45, parseMinutes(s.end_time || s.start_time));
        const sH = Math.floor(startMin / 60);
        const eH = Math.ceil(endMin / 60);
        if (sH < startHour) startHour = Math.max(0, sH);
        if (eH > endHour) endHour = Math.min(24, eH);
      });
    });

    return { startHour, endHour };
  }

  /**
   * Chia cột ngang cho các buổi học trùng giờ trong cùng một ngày.
   */
  function layoutDayEvents(list) {
    const items = list.map((s) => {
      const startMin = parseMinutes(s.start_time);
      const rawEnd = s.end_time ? parseMinutes(s.end_time) : startMin + 90;
      const endMin = rawEnd > startMin ? rawEnd : startMin + 90;
      return { session: s, startMin, endMin, col: 0, totalCols: 1 };
    });

    items.sort((a, b) => a.startMin - b.startMin || a.endMin - b.endMin);

    let cluster = [];
    let clusterEnd = -1;

    function flushCluster() {
      if (cluster.length === 0) return;
      const colEnds = [];
      cluster.forEach((item) => {
        let placedCol = -1;
        for (let c = 0; c < colEnds.length; c += 1) {
          if (colEnds[c] <= item.startMin) {
            placedCol = c;
            colEnds[c] = item.endMin;
            break;
          }
        }
        if (placedCol === -1) {
          placedCol = colEnds.length;
          colEnds.push(item.endMin);
        }
        item.col = placedCol;
      });
      const total = Math.max(1, colEnds.length);
      cluster.forEach((item) => {
        item.totalCols = total;
      });
      cluster = [];
      clusterEnd = -1;
    }

    items.forEach((item) => {
      if (cluster.length > 0 && item.startMin >= clusterEnd) {
        flushCluster();
      }
      cluster.push(item);
      if (item.endMin > clusterEnd) {
        clusterEnd = item.endMin;
      }
    });
    flushCluster();

    return items;
  }

  function getNowSec() {
    return Math.floor(Date.now() / 1000) + clockOffsetSec;
  }

  function getServerNowDate() {
    return new Date(getNowSec() * 1000);
  }

  function formatCountdownToStart(diffSec) {
    if (diffSec <= 0) return 'Sắp bắt đầu';
    if (diffSec >= 86400) {
      return `Còn ${Math.floor(diffSec / 86400)} ngày`;
    }
    if (diffSec >= 3600) {
      const hours = Math.floor(diffSec / 3600);
      const mins = Math.floor((diffSec % 3600) / 60);
      return mins > 0 ? `Còn ${hours} giờ ${mins} phút` : `Còn ${hours} giờ`;
    }
    return `Còn ${Math.max(1, Math.ceil(diffSec / 60))} phút`;
  }

  function resolveRealtimeSessionState(session) {
    const rawPhase = String(session.phase || 'upcoming');
    const hasRoom = Boolean(session.room_lobby_url);

    if (rawPhase === 'cancelled') {
      return {
        phase: 'cancelled',
        uiState: 'ended',
        isDone: true,
        isLive: false,
        isOngoing: false,
        isJoinable: false,
        startsInMinutes: null,
        statusText: 'Đã hủy',
        countdownLabel: 'Đã hủy',
      };
    }

    if (rawPhase === 'ended') {
      return {
        phase: 'ended',
        uiState: 'ended',
        isDone: true,
        isLive: false,
        isOngoing: false,
        isJoinable: false,
        startsInMinutes: null,
        statusText: 'Đã kết thúc',
        countdownLabel: 'Đã kết thúc',
      };
    }

    const startTs = Number(session.start_ts || 0);
    const endTs = Number(session.end_ts || 0);
    const earlyTs = Number(session.early_ts || 0) || (startTs > 0 ? startTs - 900 : 0);

    if (startTs > 0 && endTs > 0) {
      const nowSec = getNowSec();
      if (nowSec > endTs) {
        return {
          phase: 'ended',
          uiState: 'ended',
          isDone: true,
          isLive: false,
          isOngoing: false,
          isJoinable: false,
          startsInMinutes: null,
          statusText: 'Đã kết thúc',
          countdownLabel: 'Đã kết thúc',
        };
      }
      if (nowSec >= startTs && nowSec <= endTs) {
        return {
          phase: 'live',
          uiState: 'ongoing',
          isDone: false,
          isLive: true,
          isOngoing: true,
          isJoinable: hasRoom,
          startsInMinutes: null,
          statusText: 'Đang diễn ra',
          countdownLabel: 'Đang diễn ra',
        };
      }
      if (earlyTs > 0 && nowSec >= earlyTs && nowSec < startTs) {
        const mins = Math.max(1, Math.ceil((startTs - nowSec) / 60));
        return {
          phase: 'live',
          uiState: 'join_available',
          isDone: false,
          isLive: true,
          isOngoing: false,
          isJoinable: hasRoom,
          startsInMinutes: mins,
          statusText: 'Đang diễn ra',
          countdownLabel: `Còn ${mins} phút`,
        };
      }
      const diffSec = Math.max(0, startTs - nowSec);
      const isApproaching = diffSec <= 7200;
      return {
        phase: 'upcoming',
        uiState: isApproaching ? 'approaching' : 'scheduled',
        isDone: false,
        isLive: false,
        isOngoing: false,
        isJoinable: false,
        startsInMinutes: null,
        statusText: 'Sắp diễn ra',
        countdownLabel: formatCountdownToStart(diffSec),
      };
    }

    const isLive = rawPhase === 'live';
    const isOngoing = Boolean(session.is_ongoing);
    const fallbackUi = String(session.ui_state || (isLive ? (isOngoing ? 'ongoing' : 'join_available') : 'scheduled'));
    return {
      phase: rawPhase,
      uiState: fallbackUi,
      isDone: false,
      isLive,
      isOngoing,
      isJoinable: Boolean(session.is_joinable) && hasRoom,
      startsInMinutes: session.starts_in_minutes ?? null,
      statusText: isLive ? 'Đang diễn ra' : 'Sắp diễn ra',
      countdownLabel: session.countdown_label || (isLive ? 'Đang diễn ra' : 'Sắp diễn ra'),
    };
  }

  function eventPhaseMeta(session) {
    return resolveRealtimeSessionState(session);
  }

  function buildTimeRangeCompact(session) {
    if (session.start_time && session.end_time) {
      return `${session.start_time}–${session.end_time}`;
    }
    return session.start_time || '';
  }

  function buildSessionDisplayTitle(session) {
    if (session.display_title) {
      return String(session.display_title);
    }
    const shortTitle = String(session.short_title || '').trim();
    const lessonTitle = String(session.lesson_title || '').trim();
    if (shortTitle && lessonTitle) {
      return `${shortTitle}: ${lessonTitle}`;
    }
    return shortTitle || String(session.title || 'Buổi học');
  }

  function buildTimelineEventHtml(positioned, startHour, isWeekMode) {
    const s = positioned.session;
    const { isDone, isLive, statusText } = eventPhaseMeta(s);
    const color = escapeHtml(s.course_color || s.color || 'orange');
    const topPx = Math.round(((positioned.startMin - startHour * 60) / 60) * HOUR_HEIGHT) + 1;
    const rawHeightPx = Math.round(((positioned.endMin - positioned.startMin) / 60) * HOUR_HEIGHT) - 2;
    const heightPx = Math.max(38, rawHeightPx);

    const padX = isWeekMode ? 3 : 4;
    const widthPct = 100 / positioned.totalCols;
    const leftPct = positioned.col * widthPct;
    const leftStyle = `calc(${leftPct.toFixed(4)}% + ${padX}px)`;
    const widthStyle = `calc(${widthPct.toFixed(4)}% - ${padX * 2}px)`;

    const classes = [
      'sn-ts-event',
      `sn-ts-event--${color}`,
      isDone ? 'is-done' : '',
      isLive ? 'is-live' : '',
      isWeekMode ? 'is-week' : '',
      heightPx < 58 ? 'is-short' : '',
      String(s.id) === String(activePopoverSessionId) ? 'is-active' : '',
    ].filter(Boolean).join(' ');

    const rawDisplayTitle = buildSessionDisplayTitle(s);
    const displayTitle = escapeHtml(rawDisplayTitle);
    const courseTitle = escapeHtml(s.course_title || '');
    const timeRange = escapeHtml(buildTimeRangeCompact(s));
    const liveBadge = isLive ? '<span class="sn-ts-live-tag">LIVE</span>' : '';

    const showCourse = heightPx >= 48 && courseTitle !== '';
    const showTime = heightPx >= 60 && timeRange !== '';
    const showStatus = heightPx >= 76;

    return `<button
      type="button"
      class="${classes}"
      data-session-id="${escapeHtml(s.id)}"
      title="${displayTitle}"
      style="top:${topPx}px;height:${heightPx}px;left:${leftStyle};width:${widthStyle};"
      aria-haspopup="dialog"
    >
      <span class="sn-ts-event-bar" aria-hidden="true"></span>
      <span class="sn-ts-event-body">
        <span class="sn-ts-event-row1">
          <span class="sn-ts-event-title">${displayTitle}</span>
          ${liveBadge}
        </span>
        ${showCourse ? `<span class="sn-ts-event-course">${courseTitle}</span>` : ''}
        ${showTime ? `<span class="sn-ts-event-time">${timeRange}</span>` : ''}
        ${showStatus ? `<span class="sn-ts-event-status">${escapeHtml(statusText)}</span>` : ''}
      </span>
    </button>`;
  }

  function buildNowIndicatorHtml(startHour, endHour) {
    const now = getServerNowDate();
    const nowMin = now.getHours() * 60 + now.getMinutes();
    if (nowMin < startHour * 60 || nowMin > endHour * 60) {
      return '';
    }
    const topPx = Math.round(((nowMin - startHour * 60) / 60) * HOUR_HEIGHT);
    return `<div class="sn-ts-now-line" style="top:${topPx}px;" aria-hidden="true"><span class="sn-ts-now-dot"></span></div>`;
  }

  function buildHourAxisHtml(startHour, endHour, gridHeight) {
    let html = `<div class="sn-ts-hour-axis" style="height:${gridHeight}px;">`;
    for (let h = startHour; h < endHour; h += 1) {
      const idx = h - startHour;
      const top = idx === 0 ? 2 : idx * HOUR_HEIGHT - 7;
      html += `<span class="sn-ts-hour-label" style="top:${top}px;">${pad(h)}:00</span>`;
    }
    html += '</div>';
    return html;
  }

  function buildHourLinesHtml(startHour, endHour) {
    let html = '';
    for (let h = startHour; h <= endHour; h += 1) {
      const top = (h - startHour) * HOUR_HEIGHT;
      html += `<div class="sn-ts-hour-line" style="top:${top}px;"></div>`;
    }
    return html;
  }

  /* ---------- Render Day (#602:68793) ---------- */
  function renderDay() {
    const dateKey = formatDateKey(cursor);
    const todayKey = getTodayKey();
    const isToday = dateKey === todayKey;
    const daySessions = sessionsForDate(dateKey);
    const { startHour, endHour } = computeHourBounds([daySessions]);
    const totalHours = endHour - startHour;
    const gridHeight = totalHours * HOUR_HEIGHT;
    const laidOut = layoutDayEvents(daySessions);

    let html = '<div class="sn-ts-timeline sn-ts-timeline--day">';
    html += '<div class="sn-ts-timeline-head">';
    html += '<div class="sn-ts-axis-corner"></div>';
    html += `<div class="sn-ts-day-col-head">
      <span class="sn-ts-day-weekday">${VI_WEEKDAYS_DAY_HEAD[cursor.getDay()]}</span>
      <span class="sn-ts-day-num${isToday ? ' is-today' : ''}">${cursor.getDate()}</span>
    </div>`;
    html += '</div>';

    html += '<div class="sn-ts-timeline-grid">';
    html += buildHourAxisHtml(startHour, endHour, gridHeight);
    html += `<div class="sn-ts-day-col${isToday ? ' is-today' : ''}" style="height:${gridHeight}px;">`;
    html += buildHourLinesHtml(startHour, endHour);
    laidOut.forEach((item) => {
      html += buildTimelineEventHtml(item, startHour, false);
    });
    if (isToday) {
      html += buildNowIndicatorHtml(startHour, endHour);
    }
    html += '</div>';
    html += '</div>';

    if (daySessions.length === 0) {
      const nearestKey = nearestSessionDateKey();
      let jumpBtn = '';
      if (nearestKey && nearestKey !== dateKey) {
        const nearestDate = parseDateKey(nearestKey);
        const jumpLabel = `${pad(nearestDate.getDate())}/${pad(nearestDate.getMonth() + 1)}/${nearestDate.getFullYear()}`;
        jumpBtn = `<button type="button" class="sn-ts-empty-day-jump" data-jump-date="${escapeHtml(nearestKey)}">Đi tới buổi gần nhất (${escapeHtml(jumpLabel)}) →</button>`;
      }
      html += `<div class="sn-ts-empty-day-banner"><span>${escapeHtml(emptyDayText)}</span>${jumpBtn}</div>`;
    }

    html += '</div>';
    bodyEl.innerHTML = html;
  }

  /* ---------- Render Week ---------- */
  function renderWeek() {
    const weekDays = getWeekDays(cursor);
    const todayKey = getTodayKey();
    const listsByDay = weekDays.map((d) => sessionsForDate(formatDateKey(d)));
    const { startHour, endHour } = computeHourBounds(listsByDay);
    const gridHeight = (endHour - startHour) * HOUR_HEIGHT;

    let html = '<div class="sn-ts-timeline sn-ts-timeline--week">';
    html += '<div class="sn-ts-timeline-head">';
    html += '<div class="sn-ts-axis-corner"></div>';
    weekDays.forEach((d) => {
      const dk = formatDateKey(d);
      const isToday = dk === todayKey;
      html += `<button type="button" class="sn-ts-day-col-head is-clickable" data-jump-date="${dk}" title="Xem chi tiết ngày ${pad(d.getDate())}/${pad(d.getMonth() + 1)}">
        <span class="sn-ts-day-weekday">${VI_WEEKDAYS_DAY_HEAD[d.getDay()]}</span>
        <span class="sn-ts-day-num${isToday ? ' is-today' : ''}">${d.getDate()}</span>
      </button>`;
    });
    html += '</div>';

    html += '<div class="sn-ts-timeline-grid">';
    html += buildHourAxisHtml(startHour, endHour, gridHeight);
    weekDays.forEach((d, idx) => {
      const dk = formatDateKey(d);
      const isToday = dk === todayKey;
      const laidOut = layoutDayEvents(listsByDay[idx]);
      html += `<div class="sn-ts-day-col${isToday ? ' is-today' : ''}" style="height:${gridHeight}px;">`;
      html += buildHourLinesHtml(startHour, endHour);
      laidOut.forEach((item) => {
        html += buildTimelineEventHtml(item, startHour, true);
      });
      if (isToday) {
        html += buildNowIndicatorHtml(startHour, endHour);
      }
      html += '</div>';
    });
    html += '</div>';
    html += '</div>';

    bodyEl.innerHTML = html;
  }

  function pickMonthCellSessions(daySessions) {
    if (daySessions.length <= MAX_MONTH_EVENTS) {
      return { visible: daySessions, hiddenCount: 0 };
    }
    // Ưu tiên giữ buổi đang live / sắp diễn ra trong 2 buổi hiển thị (chuẩn Figma #602:69039)
    const liveList = daySessions.filter((s) => resolveRealtimeSessionState(s).isLive);
    const upcomingList = daySessions.filter((s) => {
      const rt = resolveRealtimeSessionState(s);
      return !rt.isLive && !rt.isDone;
    });
    const doneList = daySessions.filter((s) => resolveRealtimeSessionState(s).isDone);

    let prioritized;
    if (liveList.length > 0 || upcomingList.length > 0) {
      prioritized = [...liveList, ...upcomingList, ...doneList.slice().reverse()].slice(0, MAX_MONTH_EVENTS);
    } else {
      prioritized = daySessions.slice(0, MAX_MONTH_EVENTS);
    }
    const selectedIds = new Set(prioritized.map((s) => String(s.id)));
    const visible = daySessions.filter((s) => selectedIds.has(String(s.id)));
    return {
      visible,
      hiddenCount: Math.max(0, daySessions.length - visible.length),
    };
  }

  /* ---------- Render Month (#602:68948) ---------- */
  function renderMonth() {
    const year = cursor.getFullYear();
    const month = cursor.getMonth();
    const firstDay = new Date(year, month, 1);
    const startOffset = firstDay.getDay() === 0 ? 6 : firstDay.getDay() - 1;
    const gridStart = new Date(year, month, 1 - startOffset);
    const lastDay = new Date(year, month + 1, 0);
    const totalCells = Math.ceil((startOffset + lastDay.getDate()) / 7) * 7;
    const todayKey = getTodayKey();

    let html = '<div class="sn-ts-month-grid">';
    for (let i = 1; i <= 7; i += 1) {
      html += `<div class="sn-ts-month-head">${VI_WEEKDAYS_DAY_HEAD[i % 7]}</div>`;
    }

    for (let cell = 0; cell < totalCells; cell += 1) {
      const date = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + cell);
      const dk = formatDateKey(date);
      const inMonth = date.getMonth() === month;
      const isToday = dk === todayKey;
      const daySessions = sessionsForDate(dk);
      const { visible, hiddenCount } = pickMonthCellSessions(daySessions);

      const cellClasses = ['sn-ts-month-cell'];
      if (!inMonth) cellClasses.push('is-other');
      if (isToday) cellClasses.push('is-today');

      const moreBadgeHtml = hiddenCount > 0
        ? `<button type="button" class="sn-ts-month-more-btn" data-jump-date="${dk}" title="Xem tất cả ${daySessions.length} buổi ngày ${pad(date.getDate())}/${pad(date.getMonth() + 1)}">+${hiddenCount} buổi</button>`
        : '';

      html += `<div class="${cellClasses.join(' ')}" data-date="${dk}">`;
      html += `<div class="sn-ts-month-cell-head">
        <button type="button" class="sn-ts-month-day-btn" data-jump-date="${dk}" title="Xem lịch ngày ${pad(date.getDate())}/${pad(date.getMonth() + 1)}">${date.getDate()}</button>
        ${moreBadgeHtml}
      </div>`;
      html += '<div class="sn-ts-month-events">';
      visible.forEach((s) => {
        const { isDone, isLive } = eventPhaseMeta(s);
        const color = escapeHtml(s.course_color || s.color || 'orange');
        const classes = [
          'sn-ts-month-event',
          `sn-ts-event--${color}`,
          isDone ? 'is-done' : '',
          isLive ? 'is-live' : '',
          String(s.id) === String(activePopoverSessionId) ? 'is-active' : '',
        ].filter(Boolean).join(' ');

        const displayTitle = buildSessionDisplayTitle(s);
        const courseTitle = String(s.course_title || '');
        const liveBadge = isLive ? '<span class="sn-ts-live-tag">LIVE</span>' : '';
        const timeRange = escapeHtml(buildTimeRangeCompact(s));
        const tooltip = courseTitle ? `${displayTitle} · ${courseTitle}` : displayTitle;
        const metaRow2 = courseTitle
          ? `<span class="sn-ts-month-event-course">${escapeHtml(courseTitle)} ·</span><span class="sn-ts-event-time">${timeRange}</span>`
          : `<span class="sn-ts-event-time">${timeRange}</span>`;

        html += `<button type="button" class="${classes}" data-session-id="${escapeHtml(s.id)}" title="${escapeHtml(tooltip)}" aria-haspopup="dialog">
          <span class="sn-ts-event-bar" aria-hidden="true"></span>
          <span class="sn-ts-event-body">
            <span class="sn-ts-month-event-title">${escapeHtml(displayTitle)}</span>
            <span class="sn-ts-month-event-row2">
              ${metaRow2}
              ${liveBadge}
            </span>
          </span>
        </button>`;
      });
      html += '</div></div>';
    }

    html += '</div>';
    bodyEl.innerHTML = html;
  }

  /* ---------- Popover chi tiết buổi dạy (#602:68840 / #549:2897 / #556:2599 / #556:2663) ---------- */
  function buildPopoverHtml(session) {
    const rt = resolveRealtimeSessionState(session);
    const color = escapeHtml(session.course_color || session.color || 'orange');
    const courseParts = [session.course_title, session.level_title].filter(Boolean);
    const coursePillLabel = escapeHtml(courseParts.join(' · ') || 'Khóa học');

    const fullTitle = buildSessionDisplayTitle(session);

    const dateObj = parseDateKey(session.date);
    const dateFull = formatFullDateLabel(dateObj);
    const timeLine = session.duration_label
      ? `${session.time_label} · ${session.duration_label}`
      : (session.time_label || '');
    const memberCount = Number(session.member_count || 0);
    const memberLine = `${memberCount} học viên`;

    const alarmIcon = `<svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <circle cx="12" cy="13" r="8" stroke="currentColor" stroke-width="1.8"/>
      <path d="M12 9V13L14.5 14.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
      <path d="M5 3.5L2.5 6M21.5 6L19 3.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
    </svg>`;
    const tickCircleIcon = `<svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.8"/>
      <path d="M8.5 12.2L10.8 14.5L15.6 9.7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>`;
    const liveWaveIcon = `<svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <circle cx="12" cy="12" r="2.2" fill="currentColor"/>
      <path d="M8.46 15.54a5 5 0 0 1 0-7.08M15.54 8.46a5 5 0 0 1 0 7.08M5.64 18.36a9 9 0 0 1 0-12.72M18.36 5.64a9 9 0 0 1 0 12.72" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
    </svg>`;
    const arrowRightCircleIcon = `<svg class="sn-td-cta-arrow" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM16.03 12.53L13.03 15.53C12.88 15.68 12.69 15.75 12.5 15.75C12.31 15.75 12.12 15.68 11.97 15.53C11.68 15.24 11.68 14.76 11.97 14.47L13.69 12.75H8.5C8.09 12.75 7.75 12.41 7.75 12C7.75 11.59 8.09 11.25 8.5 11.25H13.69L11.97 9.53C11.68 9.24 11.68 8.76 11.97 8.47C12.26 8.18 12.74 8.18 13.03 8.47L16.03 11.47C16.32 11.76 16.32 12.24 16.03 12.53Z" fill="currentColor"/>
    </svg>`;
    const spinnerIcon = `<svg class="sn-td-cta-spinner" width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <path d="M12 3V6M12 18V21M4.93 4.93L7.05 7.05M16.95 16.95L19.07 19.07M3 12H6M18 12H21M4.93 19.07L7.05 16.95M16.95 7.05L19.07 4.93" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
    </svg>`;

    let statusClass = 'sn-ts-pop-status--upcoming';
    let statusLabel = rt.countdownLabel || 'Sắp diễn ra';
    let statusIcon = alarmIcon;
    let footText = 'Lớp học mở trước giờ học 15 phút';

    if (rt.uiState === 'ended') {
      statusClass = 'sn-ts-pop-status--done';
      statusLabel = rt.phase === 'cancelled' ? 'Đã hủy' : 'Đã học';
      statusIcon = tickCircleIcon;
      footText = rt.phase === 'cancelled'
        ? 'Buổi học đã bị hủy'
        : (session.end_time ? `Buổi học đã kết thúc lúc ${session.end_time}` : 'Buổi học đã kết thúc');
    } else if (rt.uiState === 'ongoing') {
      statusClass = 'sn-ts-pop-status--live';
      statusLabel = 'Đang diễn ra';
      statusIcon = liveWaveIcon;
      footText = 'Buổi học đang diễn ra';
    } else if (rt.uiState === 'join_available') {
      statusClass = 'sn-ts-pop-status--ready';
      statusLabel = rt.countdownLabel || 'Sắp bắt đầu';
      statusIcon = tickCircleIcon;
      footText = session.start_time
        ? `Lớp học đã mở · Bắt đầu lúc ${session.start_time}`
        : 'Lớp học đã mở';
    } else if (rt.uiState === 'approaching') {
      statusClass = 'sn-ts-pop-status--approaching';
      statusLabel = rt.countdownLabel || 'Sắp diễn ra';
      statusIcon = alarmIcon;
      footText = 'Lớp học mở trước giờ học 15 phút';
    }

    const modalSubtitle = [
      session.course_title,
      fullTitle,
      session.time_label ? `(${session.time_label})` : '',
    ].filter(Boolean).join(' · ');

    let ctaHtml = '';
    if (rt.uiState === 'ended') {
      // Chuẩn Figma #602:68769 & #556:2663: buổi đã kết thúc không có CTA
      ctaHtml = '';
    } else if (rt.isJoinable && session.room_lobby_url) {
      ctaHtml = `<div class="sn-ts-pop-actions">
        <button
          type="button"
          class="sn-ts-pop-cta sn-ts-pop-cta--primary"
          data-open-join-modal
          data-room-url="${escapeHtml(session.room_lobby_url)}"
          data-room-id="${escapeHtml(session.room_id || 0)}"
          data-modal-subtitle="${escapeHtml(modalSubtitle)}"
          data-teacher-name="${escapeHtml(teacherName)}"
          data-teacher-initials="${escapeHtml(teacherInitials)}"
          data-default-label="Vào lớp"
        >
          <span class="sn-td-cta-label">Vào lớp</span>
          ${arrowRightCircleIcon}
          ${spinnerIcon}
        </button>
        ${session.url ? `<a class="sn-ts-pop-cta sn-ts-pop-cta--tertiary" href="${escapeHtml(session.url)}">Xem chi tiết</a>` : ''}
      </div>`;
    } else if (session.url) {
      ctaHtml = `<div class="sn-ts-pop-actions">
        <a class="sn-ts-pop-cta sn-ts-pop-cta--tertiary" href="${escapeHtml(session.url)}">Xem chi tiết</a>
      </div>`;
    }

    return `
      <div class="sn-ts-pop-head">
        <span class="sn-ts-pop-course sn-ts-pop-course--${color}">
          <span class="sn-ts-pop-dot" aria-hidden="true"></span>
          <span class="sn-ts-pop-course-text">${coursePillLabel}</span>
        </span>
        <button type="button" class="sn-ts-pop-close" data-pop-close aria-label="Đóng">
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <path d="M12 4L4 12M4 4L12 12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </button>
      </div>

      <h3 class="sn-ts-pop-title">${escapeHtml(fullTitle)}</h3>

      <div class="sn-ts-pop-meta">
        <div class="sn-ts-pop-meta-row">
          <svg viewBox="0 0 18 18" fill="none" aria-hidden="true">
            <rect x="2.25" y="3.25" width="13.5" height="12.5" rx="2.5" stroke="currentColor" stroke-width="1.5"/>
            <path d="M6 1.75V4.25M12 1.75V4.25M2.25 7H15.75" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
          </svg>
          <span>${escapeHtml(dateFull)}</span>
        </div>
        <div class="sn-ts-pop-meta-row">
          <svg viewBox="0 0 18 18" fill="none" aria-hidden="true">
            <circle cx="9" cy="9" r="6.75" stroke="currentColor" stroke-width="1.5"/>
            <path d="M9 5.5V9L11.5 10.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
          <span>${escapeHtml(timeLine)}</span>
        </div>
        <div class="sn-ts-pop-meta-row">
          <svg viewBox="0 0 18 18" fill="none" aria-hidden="true">
            <circle cx="7" cy="6.25" r="2.5" stroke="currentColor" stroke-width="1.5"/>
            <path d="M2.5 14.5C2.5 12.1 4.5 10.5 7 10.5C9.5 10.5 11.5 12.1 11.5 14.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
            <path d="M12 4.5C13.1 4.8 13.9 5.75 13.9 6.95C13.9 8.15 13.1 9.1 12 9.4M13.5 10.9C14.8 11.35 15.75 12.55 15.75 14.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
          </svg>
          <span>${escapeHtml(memberLine)}</span>
        </div>
      </div>

      <div class="sn-ts-pop-status-row">
        <span class="sn-ts-pop-status ${statusClass}">
          ${statusIcon}
          <span>${escapeHtml(statusLabel)}</span>
        </span>
      </div>

      ${ctaHtml}

      <p class="sn-ts-pop-foot">${escapeHtml(footText)}</p>
    `;
  }

  function positionPopover(anchorEl) {
    if (!popoverEl || !anchorEl) return;
    const isMobile = window.innerWidth <= 640;
    if (backdropEl) {
      backdropEl.hidden = !isMobile;
    }
    if (isMobile) {
      popoverEl.style.left = '';
      popoverEl.style.top = '';
      return;
    }

    const rect = anchorEl.getBoundingClientRect();
    const popRect = popoverEl.getBoundingClientRect();
    const gap = 12;
    const margin = 12;
    const vw = window.innerWidth;
    const vh = window.innerHeight;

    // Ưu tiên đặt bên phải sự kiện (hoặc bên trái nếu thiếu chỗ, hoặc bám góc dưới phải trên block rộng)
    let left;
    if (rect.width > vw * 0.55) {
      // Khối sự kiện kéo dài toàn chiều rộng ở chế độ Ngày: đặt nổi gọn phía bên phải như Figma (#602:68840)
      left = Math.min(vw - popRect.width - margin, rect.right - popRect.width - 20);
    } else if (rect.right + gap + popRect.width <= vw - margin) {
      left = rect.right + gap;
    } else if (rect.left - gap - popRect.width >= margin) {
      left = rect.left - gap - popRect.width;
    } else {
      left = vw - popRect.width - margin;
    }

    let top;
    if (rect.width > vw * 0.55) {
      top = rect.bottom + 8;
      if (top + popRect.height > vh - margin) {
        top = Math.max(margin, rect.top - popRect.height - 8);
      }
    } else {
      top = rect.top;
    }

    left = Math.max(margin, Math.min(left, vw - popRect.width - margin));
    top = Math.max(margin, Math.min(top, vh - popRect.height - margin));

    popoverEl.style.left = `${Math.round(left)}px`;
    popoverEl.style.top = `${Math.round(top)}px`;
  }

  function openPopover(sessionId, anchorEl) {
    if (!popoverEl) return;
    const session = sessionsById.get(String(sessionId));
    if (!session) return;

    if (activePopoverSessionId === String(sessionId) && !popoverEl.hidden) {
      closePopover();
      return;
    }

    if (activeAnchorEl) {
      activeAnchorEl.classList.remove('is-active');
    }

    activePopoverSessionId = String(sessionId);
    activeAnchorEl = anchorEl;
    if (activeAnchorEl) {
      activeAnchorEl.classList.add('is-active');
    }

    popoverEl.innerHTML = buildPopoverHtml(session);
    popoverEl.hidden = false;
    positionPopover(anchorEl);
  }

  function closePopover() {
    if (popoverEl) {
      popoverEl.hidden = true;
    }
    if (backdropEl) {
      backdropEl.hidden = true;
    }
    if (activeAnchorEl) {
      activeAnchorEl.classList.remove('is-active');
      activeAnchorEl = null;
    }
    activePopoverSessionId = null;
  }

  /* ---------- Delegated Events ---------- */
  bodyEl?.addEventListener('click', (event) => {
    const eventBtn = event.target.closest('[data-session-id]');
    if (eventBtn) {
      event.stopPropagation();
      openPopover(eventBtn.dataset.sessionId, eventBtn);
      return;
    }

    const jumpBtn = event.target.closest('[data-jump-date]');
    if (jumpBtn) {
      const targetKey = jumpBtn.dataset.jumpDate;
      if (targetKey) {
        cursor = parseDateKey(targetKey);
        view = 'day';
        closePopover();
        syncViewButtons();
        render();
      }
    }
  });

  popoverEl?.addEventListener('click', (event) => {
    if (event.target.closest('[data-pop-close]')) {
      closePopover();
      return;
    }
    if (event.target.closest('[data-open-join-modal]')) {
      // Đóng popover ngay sau khi teacher-overview.js đọc data-* để mở Modal Kiểm tra thiết bị
      window.setTimeout(closePopover, 0);
    }
  });

  backdropEl?.addEventListener('click', () => {
    closePopover();
  });

  document.addEventListener('click', (event) => {
    if (!popoverEl || popoverEl.hidden) return;
    if (popoverEl.contains(event.target)) return;
    if (event.target.closest('[data-session-id]')) return;
    closePopover();
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && popoverEl && !popoverEl.hidden) {
      closePopover();
    }
  });

  window.addEventListener('resize', () => {
    if (popoverEl && !popoverEl.hidden && activeAnchorEl) {
      positionPopover(activeAnchorEl);
    }
  });

  window.addEventListener('scroll', () => {
    if (popoverEl && !popoverEl.hidden && activeAnchorEl && window.innerWidth > 640) {
      positionPopover(activeAnchorEl);
    }
  }, { passive: true });

  /* ---------- Main Render ---------- */
  function render() {
    if (!bodyEl) return;
    updateHeaderLabel();
    if (view === 'week') {
      renderWeek();
    } else if (view === 'month') {
      renderMonth();
    } else {
      renderDay();
    }
  }

  function tickRealtime() {
    const joinModal = document.getElementById('snTdJoinDeviceModal');
    if (joinModal && !joinModal.hidden) {
      return;
    }
    render();
    if (popoverEl && !popoverEl.hidden && activePopoverSessionId) {
      const session = sessionsById.get(String(activePopoverSessionId));
      const nextAnchor = bodyEl?.querySelector(`[data-session-id="${CSS.escape(String(activePopoverSessionId))}"]`);
      if (session) {
        popoverEl.innerHTML = buildPopoverHtml(session);
        if (nextAnchor) {
          activeAnchorEl = nextAnchor;
          activeAnchorEl.classList.add('is-active');
          positionPopover(activeAnchorEl);
        }
      }
    }
  }

  syncViewButtons();
  syncCourseChips();
  render();
  window.setInterval(tickRealtime, 30000);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
      tickRealtime();
    }
  });
})();
