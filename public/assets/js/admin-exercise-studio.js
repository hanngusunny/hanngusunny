(() => {
    const cfg = window.SN_EXERCISE_STUDIO_CONFIG;
    if (!cfg) return;

    const overlay = document.getElementById('snExDrawerOverlay');
    const fullPageHost = document.getElementById('snExFullPageFlow');
    const fullPageMode = Boolean(fullPageHost);
    const examFlowMode = Boolean(
        fullPageMode && fullPageHost?.dataset.scope === 'assessment' && Array.isArray(window.SN_EXAM_SECTIONS)
    );
    let titleEl = fullPageMode ? document.getElementById('snExFlowTitle') : document.getElementById('snExDrawerTitle');
    let subtitleEl = fullPageMode ? document.getElementById('snExFlowSubtitle') : document.getElementById('snExDrawerSubtitle');
    let tabsEl = fullPageMode ? document.getElementById('snExFlowTabs') : document.getElementById('snExDrawerTabs');
    let bodyEl = fullPageMode ? document.getElementById('snExFlowBody') : document.getElementById('snExDrawerBody');
    let footStatusEl = fullPageMode ? document.getElementById('snExFlowStatus') : document.getElementById('snExFootStatus');
    let footActionsEl = fullPageMode ? document.getElementById('snExFlowActions') : document.getElementById('snExFootActions');
    const drawerRefs = { titleEl, subtitleEl, tabsEl, bodyEl, footStatusEl, footActionsEl };
    const inlineEditorHost = document.getElementById('snExInlineEditorHost');
    const inlineEditorRefs = inlineEditorHost ? {
        titleEl: document.getElementById('snExInlineEditorTitle'),
        subtitleEl: document.getElementById('snExInlineEditorSubtitle'),
        tabsEl: document.getElementById('snExInlineEditorTabs'),
        bodyEl: document.getElementById('snExInlineEditorBody'),
        footStatusEl: document.getElementById('snExInlineFootStatus'),
        footActionsEl: document.getElementById('snExInlineFootActions'),
    } : null;
    const toastEl = document.getElementById('snExToast');
    const delModalEl = document.getElementById('snExDeleteModal');

    if (!overlay || !bodyEl) return;

    const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
    const LOWER_LETTERS = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];

    const state = {
        open: false,
        inlineEditor: false,
        fullPageMode,
        stage: 'list', // 'list' | 'picker' | 'editor'
        editorTab: 'edit', // 'edit' | 'preview'
        scope: 'session', // 'session' | 'assessment' | 'review'
        targetId: 0,
        group: 'post_practice',
        groupLabel: 'Sau buổi học',
        targetTitle: '',
        sectionKey: null,
        closeAfterSave: false,
        archived: false,
        allowAll: true,
        showPoints: false,
        questions: [],
        // Editor state
        questionId: null,
        questionNumber: null,
        figmaCode: '01',
        points: 1,
        data: {},
        errors: {},
        attemptedSubmit: false,
        saving: false,
        catAddingGroupIdx: null,
        // Preview interactive scratchpad (per-question buckets for full-page preview & editor preview)
        previewState: {},
        previewStates: {},
        editorDirty: false,
        autosaveTimer: null,
        autosaveInFlight: null,
        autosaveQueued: false,
        autosaveState: 'idle', // 'idle' | 'saving' | 'saved' | 'error'
        autosaveTime: '',
        autosaveSessionId: 0,
        leavingEditor: false,
        flowHistoryPushed: false,
        suppressNextPopstate: false,
        // Delete pending
        pendingDeleteId: null,
        // Inline workspace metadata
        inlineMeta: window.SN_EXERCISE_INITIAL_META || null,
        inlineQuestions: Array.isArray(window.SN_EXERCISE_INITIAL_QUESTIONS) ? window.SN_EXERCISE_INITIAL_QUESTIONS : [],
        toastTimer: null,
        onMutated: null,
        mutatedDuringOpen: false,
        flowTab: 'edit',
        flowAddedCount: 0,
        flowInitialCount: Number(fullPageHost?.dataset.initialCount || 0),
        pendingTypeChange: false,
        examSections: examFlowMode
            ? window.SN_EXAM_SECTIONS.map((s) => ({ id: String(s.id), title: String(s.title || '') }))
            : [],
        examEmptyErrors: new Set(),
        examPartDialogAction: null,
        sessionCreatedQuestionIds: [],
        activeSubIdx: null,
        activeSubStage: null, // 'picker' | 'editor' | null
        activeSubBackup: null,
    };

    /* ------------------------------------------------------------------
     * Utilities
     * ------------------------------------------------------------------ */
    const esc = (val) =>
        String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');

    const plainTextFromHtml = (val) => {
        const raw = String(val ?? '').trim();
        if (!raw) return '';
        if (!/[<&]/.test(raw)) return raw.replace(/\s+/g, ' ').trim();
        const box = document.createElement('div');
        box.innerHTML = raw
            .replace(/<\s*br\s*\/?\s*>/gi, ' ')
            .replace(/<\/\s*(p|div|li|h[1-6]|tr)\s*>/gi, ' ');
        return (box.textContent || box.innerText || '').replace(/\s+/g, ' ').trim();
    };

    const normalizeSearch = (str) =>
        String(str ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/gi, 'd')
            .toLowerCase()
            .trim();

    const buildUrl = (template, params = {}) => {
        let out = template;
        Object.entries(params).forEach(([k, v]) => {
            out = out.replace(`__${k.toUpperCase()}__`, encodeURIComponent(String(v)));
        });
        return out;
    };

    const getTypeMeta = (code) => cfg.types.find((t) => t.code === code) || cfg.types[0];

    const showToast = (kind, msg) => {
        if (!msg) return;
        if (window.TemplateUI && typeof window.TemplateUI.toast === 'function') {
            window.TemplateUI.toast(kind === 'error' ? 'error' : (kind || 'success'), msg);
            return;
        }
        if (!toastEl) return;
        const ico = toastEl.querySelector('[data-toast-ico]');
        const txt = toastEl.querySelector('[data-toast-msg]');
        toastEl.classList.remove('is-error', 'is-success');
        toastEl.classList.add(kind === 'error' ? 'is-error' : 'is-success');
        if (ico) {
            ico.innerHTML =
                kind === 'error'
                    ? '<i class="fa-solid fa-circle-exclamation"></i>'
                    : '<i class="fa-solid fa-circle-check"></i>';
        }
        if (txt) txt.textContent = msg;
        toastEl.hidden = false;
        window.clearTimeout(state.toastTimer);
        state.toastTimer = window.setTimeout(() => {
            toastEl.hidden = true;
        }, 4200);
    };

    const parseBlanksFromPrompt = (prompt) => {
        const text = String(prompt ?? '');
        const blanks = [];
        const regex = /\[([^\[\]\r\n]*)\]|(_{3,})/g;
        let match;
        while ((match = regex.exec(text)) !== null) {
            if (match[2]) {
                blanks.push({ answer: '', raw: match[0] });
            } else {
                blanks.push({ answer: String(match[1] ?? '').trim(), raw: match[0] });
            }
        }
        return blanks;
    };

    const splitSentence = (sentence, separator = 'space') => {
        const clean = String(sentence ?? '').trim();
        if (!clean) return [];
        const parts =
            separator === 'slash'
                ? clean.split(/\s*\/\s*/)
                : separator === 'comma'
                    ? clean.split(/\s*,\s*/)
                    : clean.split(/\s+/);
        return parts.map((s) => s.trim()).filter(Boolean);
    };

    const stripLeadingItemPrefix = (line) =>
        String(line ?? '')
            .replace(/^\s*(?:\([A-Ha-h]\)|[A-Ha-h][.):](?=\s|[\[\(]|[^\x00-\x7F])|\(\d+\)|\d+[.):](?=\s|[\[\(]|[^\x00-\x7F])|[①-⑳]|[-–—•▪◦*]\s+)\s*/, '')
            .trim();

    const parsePastedChoiceOptions = (rawText) => {
        const normalized = String(rawText ?? '').replace(/\r\n?/g, '\n').trim();
        if (!normalized) return null;

        const nonEmptyLines = normalized
            .split('\n')
            .map((line) => line.trim())
            .filter(Boolean);

        // 1. Sequential letter-labeled options (single-line, 2x2 grid, or multi-line):
        //    e.g. "A. [o] B. [yo] C. [yó] D. [yu]", "A) một B) hai", "(A) a (B) b", "A: 1\nB: 2"
        const markerRe = /(?:^|[\s\t;|])(?:\(([A-Ha-h])\)|([A-Ha-h])[.):](?![a-zA-Z]\.))\s*/g;
        const markers = [];
        let m;
        while ((m = markerRe.exec(normalized)) !== null) {
            const letter = (m[1] || m[2] || '').toUpperCase();
            if (!letter) continue;
            const prefixLen = m[0].length - m[0].replace(/^[\s\t;|]+/, '').length;
            markers.push({
                letter,
                code: letter.charCodeAt(0),
                markerStart: m.index + prefixLen,
                contentStart: m.index + m[0].length,
            });
        }
        if (markers.length >= 2) {
            // Find the longest strictly sequential ascending chain (e.g. A->B->C->D or B->C->D)
            let bestChain = [];
            for (let i = 0; i < markers.length; i++) {
                const chain = [markers[i]];
                for (let j = i + 1; j < markers.length; j++) {
                    if (markers[j].code === chain[chain.length - 1].code + 1) {
                        chain.push(markers[j]);
                    }
                }
                if (chain.length > bestChain.length) bestChain = chain;
            }
            if (bestChain.length >= 2 && (nonEmptyLines.length <= 1 || bestChain.length >= nonEmptyLines.length)) {
                const extracted = bestChain
                    .map((item, idx) => {
                        const end = idx + 1 < bestChain.length ? bestChain[idx + 1].markerStart : normalized.length;
                        return normalized.slice(item.contentStart, end).replace(/[\s\t;|]+$/, '').trim();
                    })
                    .filter(Boolean);
                if (extracted.length >= 2) return extracted;
            }
        }

        // 2. Multi-line paste (1 option per line, with or without prefixes: A., 1., (1), ①, -, •)
        if (nonEmptyLines.length >= 2) {
            const lines = nonEmptyLines
                .map((line) => stripLeadingItemPrefix(line))
                .filter(Boolean);
            if (lines.length >= 2) return lines;
        }

        // 3. Tab-separated row (copied from Excel / Google Sheets)
        if (normalized.includes('\t')) {
            const cells = normalized
                .split('\t')
                .map((cell) => stripLeadingItemPrefix(cell.trim()))
                .filter(Boolean);
            if (cells.length >= 2) return cells;
        }

        return null;
    };

    const parsePastedMultiLineRows = (rawText, { allowPairs = false, stripPrefix = true } = {}) => {
        const normalized = String(rawText ?? '').replace(/\r\n?/g, '\n').trim();
        if (!normalized) return null;

        const clean = (val) => {
            const trimmed = String(val ?? '').trim();
            return stripPrefix ? stripLeadingItemPrefix(trimmed) : trimmed;
        };

        const rawLines = normalized
            .split('\n')
            .map((line) => line.trim())
            .filter(Boolean);

        const hasTabPair = allowPairs && rawLines.some((line) => line.includes('\t'));
        if (rawLines.length < 2 && !hasTabPair) return null;

        const rows = rawLines
            .map((line) => {
                if (allowPairs && line.includes('\t')) {
                    const cols = line.split('\t');
                    return {
                        primary: clean(cols[0]),
                        secondary: clean(cols.slice(1).join(' ')),
                    };
                }
                return { primary: clean(line), secondary: null };
            })
            .filter((row) => row.primary !== '' || (row.secondary !== null && row.secondary !== ''));

        if (rows.length < 2 && !hasTabPair) return null;
        return rows.length ? { rows, hasSecondary: hasTabPair } : null;
    };

    const defaultDataForType = (code) => {
        switch (code) {
            case 'ox':
                return { prompt: '', content: '', options: ['O', 'X'], correct_index: null, explanation: '' };
            case '01':
                return { prompt: '', content: '', options: ['', '', '', ''], correct_index: null, explanation: '' };
            case '02':
                return { prompt: '', content: '', options: ['', '', '', ''], correct_indices: [], explanation: '' };
            case '03':
                return { prompt: '', content: '', blanks: [], explanation: '' };
            case '04':
                return {
                    prompt: '',
                    columns: 1,
                    words: [
                        { source: '', answer: '' },
                        { source: '', answer: '' },
                        { source: '', answer: '' },
                    ],
                };
            case '05':
                return { prompt: '', content: '', sentence: '', separator: 'space', tokens: [] };
            case '06':
                return {
                    prompt: '',
                    pairs: [
                        { left: '', right: '' },
                        { left: '', right: '' },
                        { left: '', right: '' },
                    ],
                };
            case '07':
                return {
                    prompt: '',
                    pairs: [
                        { image: '', image_url: '', image_name: '', right: '' },
                        { image: '', image_url: '', image_name: '', right: '' },
                        { image: '', image_url: '', image_name: '', right: '' },
                    ],
                };
            case '08':
                return {
                    prompt: '',
                    groups: [
                        { label: '', words: [] },
                        { label: '', words: [] },
                    ],
                };
            case '09':
                return {
                    prompt: '',
                    pairs: [
                        { word: '', image: '', image_url: '', image_name: '' },
                        { word: '', image: '', image_url: '', image_name: '' },
                        { word: '', image: '', image_url: '', image_name: '' },
                    ],
                };
            case '10':
                return { prompt: '', content: '', reference: '' };
            case '11':
                return {
                    prompt: '',
                    sentences: [
                        { prompt: '', reference: '', points: null },
                        { prompt: '', reference: '', points: null },
                    ],
                };
            case '12':
                return { prompt: '', reading_text: '', require_recording: false, max_duration_seconds: 0, recording_points: 2, sub_questions: [] };
            case '13':
                return { prompt: '', audio: '', audio_url: '', audio_name: '', max_plays: 0, sub_questions: [] };
            default:
                return { prompt: '' };
        }
    };

    const cloneObj = (obj) => JSON.parse(JSON.stringify(obj ?? {}));

    /* ------------------------------------------------------------------
     * Validation (4 Figma states: empty | partial | ready | error)
     * ------------------------------------------------------------------ */
    const hasAnyInput = (code, d) => {
        if (!d) return false;
        switch (code) {
            case 'ox':
                return Boolean((d.prompt || '').trim() || (d.content || '').trim() || (d.explanation || '').trim() || d.correct_index === 0 || d.correct_index === 1);
            case '01':
            case '02':
                return Boolean((d.prompt || '').trim() || (d.content || '').trim() || (d.options || []).some((o) => String(o).trim()));
            case '03':
                return Boolean((d.prompt || '').trim() || (d.content || '').trim());
            case '04':
                return Boolean((d.prompt || '').trim() || (d.words || []).some((w) => (w.source || '').trim() || (w.answer || '').trim()));
            case '05':
                return Boolean((d.prompt || '').trim() || (d.content || '').trim() || (d.sentence || '').trim());
            case '06':
                return Boolean((d.prompt || '').trim() || (d.pairs || []).some((p) => (p.left || '').trim() || (p.right || '').trim()));
            case '07':
                return Boolean((d.prompt || '').trim() || (d.pairs || []).some((p) => (p.image || '').trim() || (p.right || '').trim()));
            case '08':
                return Boolean((d.prompt || '').trim() || (d.groups || []).some((g) => (g.label || '').trim() || (g.words || []).length > 0));
            case '09':
                return Boolean((d.prompt || '').trim() || (d.pairs || []).some((p) => (p.word || '').trim() || (p.image || '').trim()));
            case '10':
                return Boolean((d.prompt || '').trim() || (d.content || '').trim() || (d.reference || '').trim());
            case '11':
                return Boolean((d.prompt || '').trim() || (d.grammar_note || '').trim() || (d.sentences || []).some((s) => (s.prompt || '').trim() || (s.reference || '').trim()));
            case '12':
                return Boolean((d.prompt || '').trim() || (d.reading_text || '').trim() || (d.sub_questions || []).length > 0);
            case '13':
                return Boolean((d.prompt || '').trim() || (d.audio || '').trim() || (d.sub_questions || []).length > 0);
            default:
                return false;
        }
    };

    const validateCurrent = (overrideCode = null, overrideData = null, isSubQuestion = false) => {
        const code = overrideCode || state.figmaCode;
        const d = overrideData || state.data || {};
        const errors = {};
        let toast = '';

        const fail = (key, msg, toastMsg = '') => {
            if (!errors[key]) errors[key] = msg;
            if (!toast) toast = toastMsg || msg;
        };

        const validateSubQuestions = (items, prefix = '') => {
            (items || []).forEach((sq, idx) => {
                const tag = `${prefix}${LOWER_LETTERS[idx] || idx + 1}`;
                const subCode = sq?.figma_code || (sq?.mode === 'fill' ? '10' : '01');
                if (sq?.sub_data && ['01', '02', '03', '04', '05', '06', '07', '08', '09', 'ox', '10', '11'].includes(subCode)) {
                    const subCheck = validateCurrent(subCode, sq.sub_data, true);
                    if (!subCheck.valid) {
                        fail(
                            `sub_prompt_${idx}`,
                            subCheck.toast || `Câu hỏi ${tag} chưa đủ thông tin.`,
                            `Chưa lưu được: câu hỏi ${tag} chưa đủ thông tin.`
                        );
                    }
                    return;
                }
                const prompt = String(sq?.prompt || '').trim();
                const mode = sq?.mode === 'fill' ? 'fill' : 'choice';
                if (!prompt) {
                    fail(`sub_prompt_${idx}`, `Nhập nội dung câu hỏi ${tag}.`, `Chưa lưu được: câu hỏi ${tag} chưa có nội dung.`);
                    return;
                }

                if (mode !== 'choice') return;

                const options = (sq?.options || []).map((option) => String(option ?? '').trim());
                const nonEmptyCount = options.filter(Boolean).length;
                if (nonEmptyCount < 2) {
                    fail(`sub_options_${idx}`, `Nhập ít nhất 2 đáp án cho câu hỏi ${tag}.`, `Chưa lưu được: câu hỏi ${tag} cần ít nhất 2 đáp án.`);
                    return;
                }

                const correctIndex = sq?.correct_index;
                if (correctIndex === null || correctIndex === undefined || correctIndex === '' || !options[Number(correctIndex)]) {
                    fail(`sub_correct_${idx}`, `Chọn đáp án đúng cho câu hỏi ${tag}.`, `Chưa lưu được: câu hỏi ${tag} chưa có đáp án đúng.`);
                }
            });
        };

        if (code === 'ox') {
            if (!(d.prompt || '').trim()) {
                fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            }
            const idx = d.correct_index;
            if (idx !== 0 && idx !== 1 && idx !== '0' && idx !== '1') {
                fail('correct', 'Chưa chọn O hoặc X. Bấm nút tròn bên trái lựa chọn đúng.', 'Chưa lưu được: chưa chọn O hoặc X.');
            }
        } else if (code === '01') {
            if (!(d.prompt || '').trim()) {
                fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            }
            const opts = (d.options || []).map((v) => String(v ?? '').trim());
            if (opts.filter(Boolean).length < 2) fail('options', 'Nhập ít nhất 2 đáp án.', 'Chưa lưu được: cần ít nhất 2 đáp án.');
            const idx = d.correct_index;
            if (idx === null || idx === undefined || idx === '' || !opts[Number(idx)]) {
                fail('correct', 'Chưa chọn đáp án đúng. Bấm nút tròn bên trái đáp án đúng.', 'Chưa lưu được: chưa chọn đáp án đúng.');
            }
        } else if (code === '02') {
            if (!(d.prompt || '').trim()) {
                fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            }
            const opts = (d.options || []).map((v) => String(v ?? '').trim());
            if (opts.filter(Boolean).length < 2) fail('options', 'Nhập ít nhất 2 đáp án.', 'Chưa lưu được: cần ít nhất 2 đáp án.');
            const picked = (d.correct_indices || []).filter((i) => opts[Number(i)]);
            if (picked.length < 1) {
                fail('correct', 'Chưa có đáp án đúng nào. Tick ít nhất 1 đáp án.', 'Chưa lưu được: chưa tick đáp án đúng.');
            }
        } else if (code === '03') {
            if (!(d.prompt || '').trim()) fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            const content = (d.content || '').trim();
            if (!content) {
                fail('content', 'Nhập nội dung có chứa ô trống [đáp án].', 'Chưa lưu được: thiếu nội dung câu hỏi.');
            } else {
                const detected = parseBlanksFromPrompt(content);
                if (detected.length < 1) {
                    fail('content', 'Chưa có ô trống. Đặt đáp án trong dấu [ ] để tạo ô trống.', 'Chưa lưu được: chưa có ô trống.');
                } else {
                    detected.forEach((b, idx) => {
                        const override = String(d.blanks?.[idx]?.answer ?? '').trim();
                        const effective = override || b.answer;
                        if (!effective) {
                            fail(`blank_${idx}`, `Nhập đáp án cho ô ${idx + 1}.`, `Chưa lưu được: ô ${idx + 1} chưa có đáp án.`);
                        }
                    });
                }
            }
        } else if (code === '04') {
            if (!(d.prompt || '').trim()) fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            let validRows = 0;
            let missAns = 0;
            let missSrc = 0;
            (d.words || []).forEach((w, idx) => {
                const src = (w.source || '').trim();
                const ans = (w.answer || '').trim();
                if (!src && !ans) return;
                if (src && !ans) {
                    missAns++;
                    fail(`word_answer_${idx}`, 'Nhập đáp án cho từ này');
                } else if (!src && ans) {
                    missSrc++;
                    fail(`word_source_${idx}`, 'Nhập từ cần dịch');
                } else {
                    validRows++;
                }
            });
            if (missAns > 0) toast = `Chưa lưu được: ${missAns} từ chưa có đáp án.`;
            else if (missSrc > 0) toast = `Chưa lưu được: ${missSrc} dòng chưa nhập từ.`;
            else if (validRows < 1) fail('words', 'Thêm ít nhất 1 cặp Từ và Nghĩa.', 'Chưa lưu được: chưa nhập từ cần dịch.');
        } else if (code === '05') {
            if (!(d.prompt || '').trim()) fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            const s = (d.sentence || '').trim();
            const tokens = splitSentence(s, d.separator || 'space');
            if (!s) {
                fail('sentence', 'Nhập câu đúng trước khi lưu.', 'Chưa lưu được: thiếu câu đúng.');
            } else if (tokens.length < 2) {
                const sepHint =
                    d.separator === 'slash'
                        ? 'Câu chỉ có 1 mảnh. Thêm dấu / giữa các cụm từ để tách mảnh.'
                        : d.separator === 'comma'
                            ? 'Câu chỉ có 1 mảnh. Thêm dấu phẩy giữa các cụm từ để tách mảnh.'
                            : 'Câu chỉ có 1 mảnh. Thêm dấu cách giữa các từ để tách mảnh.';
                fail('sentence', sepHint, 'Chưa lưu được: câu cần tách thành ít nhất 2 mảnh.');
            }
        } else if (code === '06') {
            if (!(d.prompt || '').trim()) fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            const seen = new Map();
            let validCount = 0;
            (d.pairs || []).forEach((p, idx) => {
                const l = (p.left || '').trim();
                const r = (p.right || '').trim();
                if (!l && !r) return;
                if (!l) {
                    fail(`pair_left_${idx}`, 'Nhập vế trái cho cặp này.', 'Chưa lưu được: có cặp thiếu vế trái.');
                    return;
                }
                if (!r) {
                    fail(`pair_right_${idx}`, 'Nhập vế phải cho cặp này.', 'Chưa lưu được: có cặp thiếu vế phải.');
                    return;
                }
                const norm = l.toLowerCase();
                if (seen.has(norm)) {
                    fail(`pair_left_${idx}`, `Vế trái bị trùng với cặp ${seen.get(norm) + 1}`, 'Chưa lưu được: vế trái bị trùng.');
                } else {
                    seen.set(norm, idx);
                    validCount++;
                }
            });
            if (validCount < 2 && Object.keys(errors).length === 0) {
                fail('pairs', 'Nhập ít nhất 2 cặp đầy đủ.', 'Chưa lưu được: cần ít nhất 2 cặp nối từ.');
            }
        } else if (code === '07') {
            if (!(d.prompt || '').trim()) fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            let validCount = 0;
            (d.pairs || []).forEach((p, idx) => {
                const img = (p.image || '').trim();
                const r = (p.right || '').trim();
                if (!img && !r) return;
                if (!img) {
                    fail(`pair_image_${idx}`, 'Chưa có ảnh · Tải ảnh lên', `Chưa lưu được: cặp ${idx + 1} chưa có ảnh.`);
                } else if (!r) {
                    fail(`pair_right_${idx}`, 'Nhập từ tiếng Hàn tương ứng.', `Chưa lưu được: cặp ${idx + 1} chưa nhập từ.`);
                } else {
                    validCount++;
                }
            });
            if (validCount < 2 && Object.keys(errors).length === 0) {
                fail('pairs', 'Thêm ít nhất 2 cặp ảnh – từ.', 'Chưa lưu được: cần ít nhất 2 cặp ảnh – từ.');
            }
        } else if (code === '08') {
            if (!(d.prompt || '').trim()) fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            let validGroups = 0;
            const seenWords = new Set();
            (d.groups || []).forEach((g, idx) => {
                const label = (g.label || '').trim();
                const words = (g.words || []).map((w) => String(w).trim()).filter(Boolean);
                if (!label && words.length === 0) return;
                if (!label) fail(`group_label_${idx}`, `Nhập tên cho nhóm ${idx + 1}.`, `Chưa lưu được: nhóm ${idx + 1} chưa có tên.`);
                if (words.length === 0) fail(`group_words_${idx}`, 'Nhóm chưa có từ nào. Thêm ít nhất 1 từ.', `Chưa lưu được: nhóm ${idx + 1} chưa có từ nào.`);
                words.forEach((w) => {
                    const norm = w.toLowerCase();
                    if (seenWords.has(norm)) {
                        fail(`group_words_${idx}`, `Từ "${w}" bị trùng giữa các nhóm.`, 'Chưa lưu được: mỗi từ chỉ thuộc một nhóm.');
                    } else {
                        seenWords.add(norm);
                    }
                });
                if (label && words.length > 0) validGroups++;
            });
            if (validGroups < 2 && Object.keys(errors).length === 0) {
                fail('groups', 'Cần ít nhất 2 nhóm, mỗi nhóm tối thiểu 1 từ.', 'Chưa lưu được: cần ít nhất 2 nhóm phân loại.');
            }
        } else if (code === '09') {
            if (!(d.prompt || '').trim()) fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            let validCount = 0;
            (d.pairs || []).forEach((p, idx) => {
                const w = (p.word || '').trim();
                const img = (p.image || '').trim();
                if (!w && !img) return;
                if (!w) fail(`pair_word_${idx}`, `Nhập từ cho cặp ${idx + 1}.`, `Chưa lưu được: cặp ${idx + 1} chưa nhập từ.`);
                else if (!img) fail(`pair_image_${idx}`, `Cặp ${idx + 1} chưa có ảnh.`, `Chưa lưu được: cặp ${idx + 1} chưa có ảnh.`);
                else validCount++;
            });
            if (validCount < 2 && Object.keys(errors).length === 0) {
                fail('pairs', 'Cần ít nhất 2 cặp từ – ảnh.', 'Chưa lưu được: cần ít nhất 2 cặp từ – ảnh.');
            }
        } else if (code === '10') {
            if (!(d.prompt || '').trim()) {
                fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            }
        } else if (code === '11') {
            if (!(d.prompt || '').trim()) fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            let validSent = 0;
            (d.sentences || []).forEach((s, idx) => {
                const p = (s.prompt || '').trim();
                const ref = (s.reference || '').trim();
                if (!p && ref) {
                    fail(`sentence_${idx}`, `Câu (${idx + 1}) chưa có nội dung. Nhập câu hoặc xóa dòng này.`, `Chưa lưu được: câu (${idx + 1}) chưa có nội dung.`);
                } else if (p) {
                    validSent++;
                }
            });
            if (validSent < 1 && Object.keys(errors).length === 0) {
                fail('sentence_0', 'Nhập nội dung câu cần dịch.', 'Chưa lưu được: chưa có câu cần dịch nào.');
            }
        } else if (code === '12') {
            const hasSubQuestions = Array.isArray(d.sub_questions) && d.sub_questions.length > 0;
            const hasPrompt = Boolean((d.prompt || '').trim());
            const requireRecording = d.require_recording === true || d.require_recording === 1 || d.require_recording === '1';
            if (!hasPrompt) {
                fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            }
            if (!hasSubQuestions && !requireRecording) {
                fail('sub_questions', 'Thêm ít nhất 1 câu hỏi nhỏ hoặc bật yêu cầu ghi âm.', 'Chưa lưu được: thiếu câu hỏi nhỏ.');
            }
            validateSubQuestions(d.sub_questions, String(state.questionNumber || 1));
        } else if (code === '13') {
            const hasSubQuestions = Array.isArray(d.sub_questions) && d.sub_questions.length > 0;
            const hasAudioOrTts = Boolean((d.audio || '').trim() || (d.tts_text || '').trim());
            if (!(d.prompt || '').trim()) fail('prompt', 'Nhập đề bài trước khi lưu.', 'Chưa lưu được: thiếu đề bài.');
            if (!hasAudioOrTts) {
                fail('audio', 'Chưa có tệp nghe. Tải tệp lên trước khi lưu.', `Chưa lưu được: ${hasSubQuestions ? 'chưa có file audio.' : 'thiếu file audio và câu hỏi nhỏ.'}`);
            }
            if (!hasSubQuestions) {
                fail('sub_questions', 'Thêm ít nhất 1 câu hỏi nhỏ trước khi lưu.', `${hasAudioOrTts ? 'Chưa lưu được: thiếu câu hỏi nhỏ.' : 'Chưa lưu được: thiếu file audio và câu hỏi nhỏ.'}`);
            }
            validateSubQuestions(d.sub_questions, '');
        }

        return {
            valid: Object.keys(errors).length === 0,
            errors,
            toast,
        };
    };

    const updateFooterStatusOnly = () => {
        if (state.stage !== 'editor') return;
        const result = validateCurrent();
        const touched = hasAnyInput(state.figmaCode, state.data);
        const saveBtn = fullPageMode ? bodyEl.querySelector('[data-ex-save]') : footActionsEl.querySelector('[data-ex-save]');
        const statusEl = fullPageMode ? bodyEl.querySelector('[data-ex-flow-question-status]') : footStatusEl;
        if (!statusEl) return;

        statusEl.classList.remove('is-ready', 'is-error');
        if (saveBtn) saveBtn.classList.remove('is-muted');
        if (state.attemptedSubmit && !result.valid) {
            statusEl.classList.add('is-error');
            statusEl.textContent = 'Sửa lỗi được đánh dấu đỏ rồi lưu lại';
        } else if (result.valid) {
            statusEl.classList.add('is-ready');
            statusEl.textContent = 'Đủ thông tin · bấm Lưu câu hỏi để lưu';
        } else if (touched) {
            statusEl.textContent = 'Còn thiếu thông tin bắt buộc';
        } else {
            statusEl.textContent = 'Điền các trường có dấu * rồi bấm Lưu câu hỏi';
        }
    };

    const formatClockHHMM = () => {
        const now = new Date();
        return `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
    };

    const resetAutosaveTracking = () => {
        if (state.autosaveTimer) {
            window.clearTimeout(state.autosaveTimer);
            state.autosaveTimer = null;
        }
        state.autosaveSessionId += 1;
        state.autosaveQueued = false;
        state.autosaveState = 'idle';
        state.autosaveTime = '';
        state.editorDirty = false;
    };

    const syncFlowBackButtonHint = () => {
        if (!fullPageMode) return;
        const backBtn = fullPageHost?.querySelector('.sn-ex-flow-back');
        if (!backBtn) return;
        if (!backBtn.dataset.origLabel) {
            backBtn.dataset.origLabel = backBtn.getAttribute('aria-label') || 'Quay lại';
        }
        const label = state.stage !== 'list' ? 'Quay lại danh sách câu hỏi' : backBtn.dataset.origLabel;
        backBtn.setAttribute('aria-label', label);
        backBtn.setAttribute('title', label);
    };

    /* ------------------------------------------------------------------
     * Drawer Lifecycle
     * ------------------------------------------------------------------ */
    const openDrawer = () => {
        state.open = true;
        state.mutatedDuringOpen = false;
        if (fullPageMode) return;
        overlay.hidden = false;
        overlay.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
    };

    const closeDrawer = async () => {
        if (fullPageMode) {
            if (state.stage !== 'list') {
                await returnToQuestionList();
                return;
            }
            resetAutosaveTracking();
            window.location.href = fullPageHost.dataset.backUrl;
            return;
        }
        if (state.stage === 'editor') {
            await flushAutosave();
        }
        resetAutosaveTracking();
        const hadMutation = state.mutatedDuringOpen;
        if (state.inlineEditor) setInlineEditorMode(false);
        state.open = false;
        state.mutatedDuringOpen = false;
        overlay.hidden = true;
        overlay.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        window.dispatchEvent(new CustomEvent('sn-exercise-studio:closed', { detail: { mutated: hadMutation } }));
    };

    const setInlineEditorMode = (enabled) => {
        if (!inlineEditorHost || !inlineEditorRefs) return;
        state.inlineEditor = enabled;
        if (enabled) {
            titleEl = inlineEditorRefs.titleEl;
            subtitleEl = inlineEditorRefs.subtitleEl;
            tabsEl = inlineEditorRefs.tabsEl;
            bodyEl = inlineEditorRefs.bodyEl;
            footStatusEl = inlineEditorRefs.footStatusEl;
            footActionsEl = inlineEditorRefs.footActionsEl;
            inlineEditorHost.hidden = false;
            overlay.hidden = true;
            overlay.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            document.getElementById('snExInlineListCard')?.setAttribute('hidden', '');
            return;
        }
        titleEl = drawerRefs.titleEl;
        subtitleEl = drawerRefs.subtitleEl;
        tabsEl = drawerRefs.tabsEl;
        bodyEl = drawerRefs.bodyEl;
        footStatusEl = drawerRefs.footStatusEl;
        footActionsEl = drawerRefs.footActionsEl;
        inlineEditorHost.hidden = true;
        document.getElementById('snExInlineListCard')?.removeAttribute('hidden');
    };

    const renderDrawer = () => {
        if (fullPageMode) {
            if (state.stage !== 'list' && !state.flowHistoryPushed) {
                try {
                    if (typeof window.history?.pushState === 'function') {
                        window.history.pushState({ snExFlowStage: 'compose' }, '', window.location.href);
                        state.flowHistoryPushed = true;
                    }
                } catch {
                    // ignore restricted history environments
                }
            }
            syncFlowBackButtonHint();
            renderFullPageStage();
            return;
        }
        if (state.scope === 'assessment' && state.stage === 'editor' && inlineEditorHost) {
            setInlineEditorMode(true);
        } else if (state.inlineEditor) {
            setInlineEditorMode(false);
            if (state.stage === 'picker') openDrawer();
        }
        if (state.stage === 'list') {
            renderListStage();
        } else if (state.stage === 'picker') {
            renderPickerStage();
        } else {
            renderEditorStage();
        }
    };

    /* ------------------------------------------------------------------
     * Stage 1: Question List Drawer (Figma 1278:80926)
     * ------------------------------------------------------------------ */
    const renderQuestionRowsHtml = (questions, opts = {}) => {
        const archived = Boolean(opts.archived);
        const showPoints = Boolean(opts.showPoints);
        const flowMode = Boolean(opts.flowMode);
        const allowConvert = opts.allowAll !== undefined ? Boolean(opts.allowAll) : Boolean(state.allowAll);

        if (!questions || questions.length === 0) {
            return `
                <div class="sn-ex-qempty">
                    <div class="sn-ex-empty-ico"><i class="fa-regular fa-circle-question"></i></div>
                    <h4>Chưa có câu hỏi nào</h4>
                    <p>Bấm “+ Thêm câu hỏi” để chọn 1 trong 13 dạng câu hỏi chuẩn Figma và bắt đầu soạn.</p>
                </div>
            `;
        }

        return questions
            .map((q) => {
                const editAttr = `data-ex-edit-q="${q.id}"`;
                const ptsBadge = showPoints && q.points != null
                    ? (flowMode
                        ? `<span class="sn-ex-flow-qpts">${esc(q.points)} điểm</span>`
                        : `<span class="sn-ex-qpts">${esc(q.points)} đ</span>`)
                    : '';
                const convertBtn = !archived && allowConvert
                    ? `<button type="button" class="sn-ex-icon-btn" data-ex-convert-q="${q.id}" data-ex-convert-num="${q.number}" data-ex-convert-type="${esc(q.figma_label)}" title="Đổi dạng câu hỏi" aria-label="Đổi dạng câu hỏi">
                           <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                               <path d="M20.5 14.99L15.49 20.01M3.5 14.99H20.5M3.5 9.01L8.51 3.99M20.5 9.01H3.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                           </svg>
                       </button>`
                    : '';
                return `
                    <article class="sn-ex-qrow" data-q-id="${q.id}" draggable="${archived ? 'false' : 'true'}">
                        ${archived ? '' : '<span class="sn-ex-grip" title="Kéo để đổi thứ tự"><i class="fa-solid fa-grip-vertical"></i></span>'}
                        <span class="sn-ex-qnum">Câu ${q.number}</span>
                        <span class="sn-ex-qtext" ${editAttr} title="${esc(q.preview)}">${esc(q.preview)}</span>
                        ${flowMode ? ptsBadge : ''}
                        <span class="sn-ex-qbadge">${esc(q.figma_label)}</span>
                        ${flowMode ? '' : ptsBadge}
                        ${
                            archived
                                ? ''
                                : `${convertBtn}
                                   <button type="button" class="sn-ex-icon-btn" ${editAttr} title="Chỉnh sửa câu hỏi">
                                       <i class="fa-regular fa-pen-to-square"></i>
                                   </button>
                                   <button type="button" class="sn-ex-icon-btn is-danger" data-ex-del-q="${q.id}" data-ex-del-num="${q.number}" title="Xóa câu hỏi">
                                       <i class="fa-regular fa-trash-can"></i>
                                   </button>`
                        }
                    </article>
                `;
            })
            .join('');
    };

    const getQuestionsForSection = (sectionId) => {
        const firstId = state.examSections[0]?.id || null;
        const validIds = new Set(state.examSections.map((s) => s.id));
        const filtered = (state.questions || []).filter((q) => {
            const key = String(q.section_key || '').trim();
            const resolvedKey = validIds.has(key) ? key : firstId;
            return resolvedKey === sectionId;
        });
        return filtered.map((q, idx) => ({ ...q, number: idx + 1 }));
    };

    const renderPickerGroupsHtml = () => {
        const autoTypes = cfg.types.filter((t) => t.group === 'auto');
        const teacherTypes = cfg.types.filter((t) => t.group === 'teacher');
        const renderGrid = (list) =>
            list
                .map(
                    (t) => `
                    <button type="button" class="sn-ex-type-card${state.questionId && state.figmaCode === t.code ? ' is-current' : ''}" data-ex-pick-type="${t.code}">
                        <span class="sn-ex-type-num">${t.number}</span>
                        <span class="sn-ex-type-info">
                            <strong>${esc(t.label)}</strong>
                            <small>${esc(t.desc)}</small>
                        </span>
                    </button>
                `
                )
                .join('');
        return `
            <div class="sn-ex-picker-group">
                <div class="sn-ex-picker-head">
                    <strong>Tự động</strong> · hệ thống chấm ngay khi học viên nộp
                </div>
                <div class="sn-ex-picker-grid">${renderGrid(autoTypes)}</div>
            </div>
            <div class="sn-ex-picker-group">
                <div class="sn-ex-picker-head">
                    <strong>Chấm tay</strong> · giáo viên nhập điểm và nhận xét
                </div>
                <div class="sn-ex-picker-grid">${renderGrid(teacherTypes)}</div>
            </div>
        `;
    };

    const renderExamFlowStage = () => {
        const totalQuestions = state.questions.length;
        const totalPoints = state.questions.reduce((sum, q) => sum + (Number(q.points) > 0 ? Number(q.points) : 0), 0);
        const isComposing = state.stage === 'picker' || state.stage === 'editor';
        const addPartBtn = document.getElementById('snExamAddPart');

        if (addPartBtn) {
            addPartBtn.disabled = isComposing || state.archived;
            addPartBtn.hidden = !isComposing && state.flowTab === 'preview';
        }

        tabsEl.hidden = isComposing || totalQuestions === 0;
        tabsEl.querySelectorAll('[data-ex-flow-tab]').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.exFlowTab === state.flowTab);
        });

        if (!isComposing && state.flowTab === 'preview' && totalQuestions > 0) {
            const prevSnapshot = {
                questionNumber: state.questionNumber,
                figmaCode: state.figmaCode,
                points: state.points,
                data: state.data,
            };
            const partsPreviewHtml = state.examSections
                .map((sec) => {
                    const partQs = getQuestionsForSection(sec.id);
                    const itemsHtml = partQs.length
                        ? partQs
                            .map((q, idx) => {
                                state.questionNumber = idx + 1;
                                state.figmaCode = String(q.figma_code || '01');
                                state.points = q.points ?? (examFlowMode ? 10 : 1);
                                state.data = cloneObj(q.data || {});
                                return renderStudentPreviewHtml(`exam-${sec.id}-${q.id || idx}`);
                            })
                            .join('')
                        : '<p class="sn-ex-flow-preview-note">Chưa có câu hỏi trong phần này.</p>';
                    return `
                        <section class="sn-exam-flow-part">
                            <h2 class="sn-ex-flow-preview-group">${esc(sec.title)}</h2>
                            <div class="sn-ex-flow-preview-list">${itemsHtml}</div>
                        </section>
                    `;
                })
                .join('');
            state.questionNumber = prevSnapshot.questionNumber;
            state.figmaCode = prevSnapshot.figmaCode;
            state.points = prevSnapshot.points;
            state.data = prevSnapshot.data;

            bodyEl.innerHTML = partsPreviewHtml || '<div class="sn-ex-flow-empty"><p>Chưa có phần thi nào để xem trước.</p></div>';
            bindPreviewEvents();
        } else {
            const activeSectionId = isComposing
                ? (state.sectionKey || state.examSections[0]?.id || null)
                : null;
            const isAutoPoints = ['11', '12', '13'].includes(state.figmaCode);
            const inlinePointsHtml = state.showPoints
                ? (isAutoPoints
                    ? `<span class="sn-ex-flow-points-inline" data-ex-auto-points>${esc(calculateCurrentTotalPoints())} điểm · tự cộng</span>`
                    : `<label class="sn-ex-flow-points-inline" for="snExPointsInput"><input id="snExPointsInput" type="number" step="0.25" min="0.25" max="1000" value="${esc(state.points ?? 10)}" data-ex-points><span>điểm</span></label>`)
                : '';

            const partsHtml = state.examSections
                .map((sec, secIdx) => {
                    const partQs = getQuestionsForSection(sec.id);
                    const isActivePart = isComposing && activeSectionId === sec.id;
                    const isErrorEmpty = !isComposing && state.examEmptyErrors.has(sec.id) && partQs.length === 0;
                    const qListHtml = partQs.length
                        ? `<div class="sn-ex-qlist sn-ex-flow-question-list" data-exam-part-qlist="${esc(sec.id)}">${renderQuestionRowsHtml(partQs, { archived: state.archived || isComposing, showPoints: true, flowMode: true, allowAll: true })}</div>`
                        : (!isActivePart
                            ? (isErrorEmpty
                                ? '<p class="sn-exam-flow-part-error">Phần này chưa có câu hỏi · thêm ít nhất 1 câu hoặc xóa phần.</p>'
                                : '<div class="sn-ex-flow-empty"><p>Chưa có câu hỏi trong phần này.</p></div>')
                            : '');

                    let composerHtml = '';
                    if (isActivePart) {
                        const qNum = state.questionNumber || partQs.length + 1;
                        if (state.stage === 'picker') {
                            composerHtml = `
                                <div class="sn-ex-flow-question-stage">
                                    <header class="sn-ex-flow-question-head">
                                        <span class="sn-ex-flow-question-title">Câu ${qNum} <small>· Chọn dạng câu hỏi</small></span>
                                        <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" data-ex-cancel-picker>Hủy</button>
                                    </header>
                                    <div class="sn-ex-flow-stage-content">${renderPickerGroupsHtml()}</div>
                                </div>
                            `;
                        } else {
                            composerHtml = `
                                <div class="sn-ex-flow-question-stage">
                                    <header class="sn-ex-flow-question-head">
                                        <span class="sn-ex-flow-question-title">Câu ${qNum}</span>
                                        <div class="sn-ex-flow-head-right">
                                            ${inlinePointsHtml}
                                            <button type="button" class="sn-ex-change-type-btn" data-ex-goto-picker>Đổi dạng</button>
                                        </div>
                                    </header>
                                    <div class="sn-ex-flow-stage-content sn-ex-flow-editor-content"></div>
                                    <footer class="sn-ex-flow-question-footer">
                                        <div class="sn-ex-flow-question-status" data-ex-flow-question-status></div>
                                        <div class="sn-ex-foot-actions"></div>
                                    </footer>
                                </div>
                            `;
                        }
                    }

                    const showAddQuestionBtn = !isComposing && !state.archived;
                    const partPrefix = `Phần ${secIdx + 1}`;
                    const optionalSuffix = String(sec.title || '')
                        .trim()
                        .replace(/^Phần\s+\d+\s*(?:[·:\-–]\s*)?/iu, '')
                        .trim();

                    return `
                        <section class="sn-exam-flow-part${isActivePart ? ' is-active-stage' : ''}${isErrorEmpty ? ' is-error-empty' : ''}" data-part-id="${esc(sec.id)}">
                            <header class="sn-exam-flow-part-head">
                                <div class="sn-exam-flow-part-title">
                                    <strong>${esc(partPrefix)}</strong>
                                    ${state.archived
                                        ? (optionalSuffix ? `<span class="sn-exam-part-suffix">· ${esc(optionalSuffix)}</span>` : '')
                                        : `<input type="text" class="sn-exam-part-name-input" data-part-inline-name="${esc(sec.id)}" data-part-index="${secIdx}" value="${esc(optionalSuffix)}" placeholder="Tên phần (không bắt buộc)" aria-label="Tên ${esc(partPrefix)} (không bắt buộc)"${isComposing ? ' disabled' : ''}>`
                                    }
                                    <span class="sn-ex-flow-count">${partQs.length} câu</span>
                                </div>
                                ${state.archived || state.examSections.length <= 1 ? '' : `
                                    <div class="sn-exam-flow-part-actions">
                                        <button type="button" class="sn-ex-icon-btn is-danger" data-part-delete="${esc(sec.id)}" data-part-title="${esc(sec.title)}" data-part-qcount="${partQs.length}" title="Xóa phần"${isComposing ? ' disabled' : ''}>
                                            <i class="fa-regular fa-trash-can"></i>
                                        </button>
                                    </div>
                                `}
                            </header>
                            ${qListHtml}
                            ${composerHtml}
                            ${showAddQuestionBtn ? `<button type="button" class="sn-ex-flow-add" data-ex-goto-picker data-section-key="${esc(sec.id)}">+ Thêm câu hỏi</button>` : ''}
                        </section>
                    `;
                })
                .join('');

            bodyEl.innerHTML = partsHtml || '<div class="sn-ex-flow-empty"><p>Bài thi chưa có phần nào. Bấm “+ Thêm phần” bên dưới để tạo phần mới.</p></div>';

            if (state.stage === 'editor') {
                renderEditorStage();
            } else if (!isComposing) {
                bodyEl.querySelectorAll('[data-exam-part-qlist]').forEach((listEl) => {
                    bindQuestionListInteractions(listEl, {
                        scope: 'assessment',
                        targetId: state.targetId,
                        group: 'post_practice',
                        sectionKey: listEl.dataset.examPartQlist || null,
                    });
                });
            }
        }

        const firstEmptySec = !isComposing
            ? state.examSections.find((sec) => state.examEmptyErrors.has(sec.id) && getQuestionsForSection(sec.id).length === 0)
            : null;
        if (firstEmptySec) {
            footStatusEl.className = 'sn-ex-flow-total is-error';
            footStatusEl.textContent = `${firstEmptySec.title} chưa có câu hỏi · chưa lưu được`;
        } else {
            footStatusEl.className = 'sn-ex-flow-total';
            footStatusEl.textContent = isComposing
                ? ''
                : `${state.examSections.length} phần · ${totalQuestions} câu${totalPoints > 0 && state.flowTab !== 'preview' ? ` · ${totalPoints} điểm` : ''}`;
        }

        footActionsEl.innerHTML = `
            <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" data-ex-flow-cancel${isComposing ? ' disabled' : ''}>Hủy</button>
            <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-primary" data-ex-flow-finish${isComposing || !totalQuestions || state.archived ? ' disabled' : ''}>Lưu bài thi</button>
        `;
        if (state.stage === 'editor') updateFooterStatusOnly();
    };

    const renderFullPageStage = () => {
        if (!fullPageMode) return;
        if (examFlowMode) {
            renderExamFlowStage();
            return;
        }
        const panelEl = document.getElementById('snExFlowPanel');
        const questionCount = state.questions.length;
        const totalPoints = Math.round(state.questions.reduce((sum, q) => sum + (Number(q.points) > 0 ? Number(q.points) : 0), 0) * 100) / 100;
        const isEditingStage = state.stage !== 'list';

        if (panelEl) {
            panelEl.classList.toggle('is-active-stage', isEditingStage);
        }

        if (state.stage === 'list') {
            tabsEl.hidden = questionCount === 0;
            tabsEl.querySelectorAll('[data-ex-flow-tab]').forEach((btn) => {
                btn.classList.toggle('is-active', btn.dataset.exFlowTab === state.flowTab);
            });

            if (state.flowTab === 'preview' && questionCount > 0) {
                const prevSnapshot = {
                    questionNumber: state.questionNumber,
                    figmaCode: state.figmaCode,
                    points: state.points,
                    data: state.data,
                };
                const previewItems = state.questions
                    .map((q, idx) => {
                        state.questionNumber = q.number || idx + 1;
                        state.figmaCode = String(q.figma_code || '01');
                        state.points = q.points ?? (examFlowMode ? 10 : 1);
                        state.data = cloneObj(q.data || {});
                        return renderStudentPreviewHtml(`session-${q.id || idx}`);
                    })
                    .join('');
                state.questionNumber = prevSnapshot.questionNumber;
                state.figmaCode = prevSnapshot.figmaCode;
                state.points = prevSnapshot.points;
                state.data = prevSnapshot.data;
                bodyEl.innerHTML = `
                    <section class="sn-ex-flow-section">
                        <h2 class="sn-ex-flow-preview-group">${esc(state.groupLabel)}</h2>
                        <div class="sn-ex-flow-preview-list">${previewItems}</div>
                    </section>
                `;
                bindPreviewEvents();
            } else {
                const listHtml = questionCount
                    ? `<div class="sn-ex-qlist sn-ex-flow-question-list" id="snExFlowQuestionList">${renderQuestionRowsHtml(state.questions, { archived: state.archived, showPoints: state.showPoints, flowMode: true, allowAll: state.allowAll })}</div>`
                    : `<div class="sn-ex-flow-empty"><p>Chưa có câu hỏi trong phần này.</p>${state.archived ? '' : '<button type="button" class="sn-ex-flow-add" data-ex-goto-picker>+ Thêm câu hỏi</button>'}</div>`;
                bodyEl.innerHTML = `
                    <section class="sn-ex-flow-section">
                        <header class="sn-ex-flow-section-head">
                            <strong>${esc(state.groupLabel)}</strong>
                            <span class="sn-ex-flow-count">${questionCount} câu</span>
                        </header>
                        ${listHtml}
                        ${questionCount && !state.archived ? '<button type="button" class="sn-ex-flow-add sn-ex-flow-add--wide" data-ex-goto-picker>+ Thêm câu hỏi</button>' : ''}
                    </section>
                `;
                bindQuestionListInteractions(bodyEl.querySelector('#snExFlowQuestionList'), {
                    scope: state.scope,
                    targetId: state.targetId,
                    group: state.group,
                });
            }

            footStatusEl.className = 'sn-ex-flow-total';
            footStatusEl.textContent = state.flowTab === 'preview' || !state.showPoints
                ? `${questionCount} câu`
                : `${questionCount} câu${totalPoints > 0 ? ` · ${totalPoints} điểm` : ''}`;
            footActionsEl.innerHTML = `
                <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" data-ex-flow-cancel>Hủy</button>
                <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-primary" data-ex-flow-finish${!questionCount || state.archived ? ' disabled' : ''}>Lưu bài tập</button>
            `;
            return;
        }

        tabsEl.hidden = true;
        state.questionNumber = state.questionNumber || questionCount + 1;
        const isAutoPoints = ['11', '12', '13'].includes(state.figmaCode);
        const inlinePointsHtml = state.showPoints
            ? (isAutoPoints
                ? `<span class="sn-ex-flow-points-inline" data-ex-auto-points>${esc(calculateCurrentTotalPoints())} điểm · tự cộng</span>`
                : `<label class="sn-ex-flow-points-inline" for="snExPointsInput"><input id="snExPointsInput" type="number" step="0.25" min="0.25" max="1000" value="${esc(state.points ?? (examFlowMode ? 10 : 1))}" data-ex-points><span>điểm</span></label>`)
            : '';

        const questionHeader = state.stage === 'picker'
            ? `<header class="sn-ex-flow-question-head"><span class="sn-ex-flow-question-title">Câu ${state.questionNumber} <small>· Chọn dạng câu hỏi</small></span><button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" data-ex-cancel-picker>Hủy</button></header>`
            : `<header class="sn-ex-flow-question-head"><span class="sn-ex-flow-question-title">Câu ${state.questionNumber}</span><div class="sn-ex-flow-head-right">${inlinePointsHtml}${state.allowAll ? '<button type="button" class="sn-ex-change-type-btn" data-ex-goto-picker>Đổi dạng</button>' : ''}</div></header>`;

        if (state.stage === 'picker') {
            renderPickerStage();
            const pickerHtml = bodyEl.innerHTML;
            bodyEl.innerHTML = `<section class="sn-ex-flow-section"><header class="sn-ex-flow-section-head"><strong>${esc(state.groupLabel)}</strong><span class="sn-ex-flow-count">${questionCount} câu</span></header><div class="sn-ex-flow-question-stage">${questionHeader}<div class="sn-ex-flow-stage-content">${pickerHtml}</div></div></section>`;
        } else {
            bodyEl.innerHTML = `<section class="sn-ex-flow-section"><header class="sn-ex-flow-section-head"><strong>${esc(state.groupLabel)}</strong><span class="sn-ex-flow-count">${questionCount} câu</span></header><div class="sn-ex-flow-question-stage">${questionHeader}<div class="sn-ex-flow-stage-content sn-ex-flow-editor-content"></div><footer class="sn-ex-flow-question-footer"><div class="sn-ex-flow-question-status" data-ex-flow-question-status></div><div class="sn-ex-foot-actions"></div></footer></div></section>`;
            renderEditorStage();
        }

        footStatusEl.className = 'sn-ex-flow-total';
        footStatusEl.textContent = questionCount > 0
            ? `${questionCount} câu${state.showPoints && totalPoints > 0 ? ` · ${totalPoints} điểm` : ''}`
            : '';
        footActionsEl.innerHTML = `
            <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" data-ex-flow-cancel disabled>Hủy</button>
            <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-primary" data-ex-flow-finish disabled>Lưu bài tập</button>
        `;
        if (state.stage === 'editor') updateFooterStatusOnly();
    };

    const renderListStage = () => {
        titleEl.textContent = state.scope === 'session' ? `Bài tập · ${state.groupLabel}` : state.groupLabel;
        subtitleEl.innerHTML = `<span>${esc(state.targetTitle)}${state.targetTitle ? ' · ' : ''}${state.questions.length} câu</span>`;
        tabsEl.hidden = true;

        bodyEl.innerHTML = `
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
                <strong style="font-size:14px;color:#0f172a;">${esc(state.groupLabel)} · ${state.questions.length} câu</strong>
                ${state.questions.length > 1 && !state.archived ? '<span style="font-size:12.5px;color:#64748b;">Kéo để đổi thứ tự</span>' : ''}
            </div>
            <div class="sn-ex-qlist" id="snExDrawerQList">
                ${renderQuestionRowsHtml(state.questions, { archived: state.archived, showPoints: state.showPoints })}
            </div>
            ${
                state.archived
                    ? ''
                    : `<div style="margin-top:16px;">
                           <button type="button" class="sn-ex-btn sn-ex-btn-blue-full" data-ex-goto-picker>
                               <i class="fa-solid fa-plus"></i> Thêm câu hỏi
                           </button>
                       </div>`
            }
        `;

        footStatusEl.textContent = '';
        footStatusEl.className = 'sn-ex-foot-status';
        footActionsEl.innerHTML = `<button type="button" class="sn-ex-btn sn-ex-btn-ghost" data-ex-close>Đóng</button>`;

        bindQuestionListInteractions(bodyEl.querySelector('#snExDrawerQList'), {
            scope: state.scope,
            targetId: state.targetId,
            group: state.group,
        });
    };

    /* ------------------------------------------------------------------
     * Stage 2: 13-Type Picker Drawer (Figma 1278:77861)
     * ------------------------------------------------------------------ */
    const renderPickerStage = () => {
        if (!fullPageMode) {
            titleEl.textContent = `Thêm câu hỏi · ${state.groupLabel}`;
            subtitleEl.innerHTML = `<span>Chọn dạng câu hỏi để bắt đầu soạn</span>`;
        }
        tabsEl.hidden = true;

        const autoTypes = cfg.types.filter((t) => t.group === 'auto');
        const teacherTypes = cfg.types.filter((t) => t.group === 'teacher');

        const renderGrid = (list) =>
            list
                .map(
                    (t) => `
                    <button type="button" class="sn-ex-type-card${state.questionId && state.figmaCode === t.code ? ' is-current' : ''}" data-ex-pick-type="${t.code}">
                        <span class="sn-ex-type-num">${t.number}</span>
                        <span class="sn-ex-type-info">
                            <strong>${esc(t.label)}</strong>
                            <small>${esc(t.desc)}</small>
                        </span>
                    </button>
                `
                )
                .join('');

        if (!state.allowAll) {
            const onlySingle = autoTypes.filter((t) => t.code === '01');
            bodyEl.innerHTML = `
                <div class="sn-ex-picker-group">
                    <div class="sn-ex-picker-head">
                        <strong>Trắc nghiệm trong buổi</strong> · chỉ hỗ trợ câu hỏi 1 đáp án đúng để phát nhanh trên lớp
                    </div>
                    <div class="sn-ex-picker-grid">${renderGrid(onlySingle)}</div>
                </div>
            `;
        } else {
            bodyEl.innerHTML = `
                <div class="sn-ex-picker-group">
                    <div class="sn-ex-picker-head">
                        <strong>${fullPageMode ? 'Tự động' : 'Tự động chấm'}</strong> · hệ thống chấm ngay khi học viên nộp
                    </div>
                    <div class="sn-ex-picker-grid">${renderGrid(autoTypes)}</div>
                </div>
                <div class="sn-ex-picker-group">
                    <div class="sn-ex-picker-head">
                        <strong>${fullPageMode ? 'Chấm tay' : 'Giáo viên chấm'}</strong> · giáo viên nhập điểm và nhận xét
                    </div>
                    <div class="sn-ex-picker-grid">${renderGrid(teacherTypes)}</div>
                </div>
            `;
        }

        footStatusEl.textContent = '';
        footStatusEl.className = 'sn-ex-foot-status';
        footActionsEl.innerHTML = `<button type="button" class="sn-ex-btn sn-ex-btn-ghost" data-ex-cancel-picker>Hủy</button>`;
    };

    /* ------------------------------------------------------------------
     * Stage 3: 13-Type Question Editor & Student Preview (Figma 1111:173777)
     * ------------------------------------------------------------------ */
    const renderEditorStage = () => {
        const meta = getTypeMeta(state.figmaCode);
        const editorBody = fullPageMode ? bodyEl.querySelector('.sn-ex-flow-editor-content') : bodyEl;
        const editorActions = fullPageMode ? bodyEl.querySelector('.sn-ex-flow-question-footer .sn-ex-foot-actions') : footActionsEl;
        if (!editorBody || !editorActions) return;
        if (fullPageMode) {
            editorBody.innerHTML = state.editorTab === 'preview' ? renderStudentPreviewHtml() : renderEditorFormHtml();
            editorActions.innerHTML = `<button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" data-ex-cancel-editor>Quay lại danh sách</button><button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-primary" data-ex-save ${state.saving ? 'disabled' : ''}>${state.saving ? 'Đang lưu...' : 'Lưu câu hỏi'}</button>`;
            if (state.editorTab === 'preview') bindPreviewEvents(); else bindEditorFormEvents();
            updateFooterStatusOnly();
            return;
        }
        titleEl.textContent = state.questionId
            ? `Sửa Câu ${state.questionNumber || ''} · ${state.groupLabel}`
            : `Thêm câu hỏi · ${state.groupLabel}`;

        subtitleEl.innerHTML = `
            <span class="sn-ex-type-pill">Dạng ${meta.number} · ${esc(meta.label)}</span>
            ${state.allowAll ? '<button type="button" class="sn-ex-change-type-btn" data-ex-goto-picker>Đổi dạng</button>' : ''}
        `;

        tabsEl.hidden = false;
        tabsEl.querySelectorAll('[data-ex-tab]').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.exTab === state.editorTab);
        });

        if (state.editorTab === 'preview') {
            bodyEl.innerHTML = renderStudentPreviewHtml();
            bindPreviewEvents();
        } else {
            bodyEl.innerHTML = renderEditorFormHtml();
            bindEditorFormEvents();
        }

        footActionsEl.innerHTML = `
            <button type="button" class="sn-ex-btn sn-ex-btn-ghost" data-ex-cancel-editor>Quay lại danh sách</button>
            <button type="button" class="sn-ex-btn sn-ex-btn-primary" data-ex-save ${state.saving ? 'disabled' : ''}>
                ${state.saving ? 'Đang lưu...' : 'Lưu câu hỏi'}
            </button>
        `;
        updateFooterStatusOnly();
    };

    const errHtml = (key) => {
        const msg = state.errors?.[key];
        return msg ? `<span class="sn-ex-err-msg" data-error-for="${esc(key)}">${esc(msg)}</span>` : '';
    };

    const clearEditorFieldError = (element, key, scope = bodyEl) => {
        if (!state.errors?.[key]) return;
        delete state.errors[key];
        element?.classList.remove('sn-ex-is-error');
        const root = scope || element?.closest('.sn-ex-field') || bodyEl;
        root?.querySelectorAll(`[data-error-for="${key}"]`).forEach((node) => node.remove());
    };

    const clearEditorErrorKeys = (keys, scope = bodyEl) => {
        (keys || []).forEach((key) => {
            if (!state.errors?.[key]) return;
            delete state.errors[key];
            (scope || bodyEl)?.querySelectorAll(`[data-error-for="${key}"]`).forEach((node) => node.remove());
        });
    };

    const focusFirstValidationError = (scope = bodyEl) => {
        const root = scope || bodyEl;
        if (!root) return;
        window.requestAnimationFrame(() => {
            const firstDirect = root.querySelector('.sn-ex-is-error, .sn-ex-opt-row.is-error, .sn-ex-audio-box.is-error');
            const firstMsg = root.querySelector('[data-error-for]');
            let target = firstDirect;

            if (!target && firstMsg) {
                const fieldWrap = firstMsg.closest('.sn-ex-field') || firstMsg.parentElement;
                target =
                    fieldWrap?.querySelector('input:not([type="hidden"]):not([readonly]), textarea, select, button[data-audio-trigger], button[data-sub-add], button[data-opt-select], button[data-opt-toggle]') ||
                    firstMsg;
            }

            if (!target) return;

            let focusEl = target;
            if (target.classList.contains('sn-ex-opt-row')) {
                const emptyInput = Array.from(root.querySelectorAll('.sn-ex-opt-row.is-error .sn-ex-opt-input:not([readonly])')).find(
                    (inp) => !String(inp.value || '').trim()
                );
                focusEl = emptyInput || target.querySelector('.sn-ex-radio-btn, .sn-ex-check-btn, .sn-ex-opt-input:not([readonly])') || target;
            } else if (target.classList.contains('sn-ex-audio-box')) {
                focusEl = target.querySelector('[data-audio-trigger], button') || target;
            }

            const pulseEl = target.classList.contains('sn-ex-err-msg') ? (target.closest('.sn-ex-field') || target) : target;
            pulseEl.classList.remove('sn-ex-error-pulse');
            void pulseEl.offsetWidth;
            pulseEl.classList.add('sn-ex-error-pulse');
            window.setTimeout(() => pulseEl.classList.remove('sn-ex-error-pulse'), 1300);

            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (focusEl && typeof focusEl.focus === 'function') {
                window.setTimeout(() => {
                    try {
                        focusEl.focus({ preventScroll: true });
                    } catch {
                        focusEl.focus();
                    }
                }, 120);
            }
        });
    };

    const errCls = (key) => (state.errors?.[key] ? ' sn-ex-is-error' : '');

    const roundPointsValue = (val) => Math.round((Number(val) || 0) * 100) / 100;

    const defaultShowPointsFor = (scope, group) => scope === 'assessment' || (scope === 'session' && group === 'review');

    const calculateCurrentTotalPoints = () => {
        const code = state.figmaCode;
        const data = state.data || {};
        if (code === '11') {
            const sum = (data.sentences || []).reduce((acc, sentence) => acc + (Number(sentence.points) > 0 ? Number(sentence.points) : 0), 0);
            return roundPointsValue(sum || (Number(state.points) || 0));
        }
        if (code === '12' || code === '13') {
            let total = 0;
            if (code === '12' && (data.require_recording === true || data.require_recording === 1 || data.require_recording === '1')) {
                total += Number(data.recording_points) > 0 ? Number(data.recording_points) : 0;
            }
            total += (data.sub_questions || []).reduce((acc, question) => acc + (Number(question.points) > 0 ? Number(question.points) : 0), 0);
            return roundPointsValue(total || (Number(state.points) || 0));
        }
        return roundPointsValue(Number(state.points) || 0);
    };

    const refreshAutoPointsBar = () => {
        if (!state.showPoints || !['11', '12', '13'].includes(state.figmaCode)) return;
        const pointsBar = bodyEl.querySelector('.sn-ex-points-bar');
        const value = pointsBar?.querySelector('span');
        if (value) value.textContent = `${calculateCurrentTotalPoints()} điểm · tự cộng`;
        const inlineAuto = bodyEl.querySelector('[data-ex-auto-points]');
        if (inlineAuto) inlineAuto.textContent = `${calculateCurrentTotalPoints()} điểm · tự cộng`;
    };

    const renderPointsBarHtml = () => {
        if (!state.showPoints || fullPageMode) return '';
        if (['11', '12', '13'].includes(state.figmaCode)) {
            const total = calculateCurrentTotalPoints();
            return `
                <div class="sn-ex-points-bar">
                    <label><i class="fa-solid fa-star"></i> Điểm câu</label>
                    <span>${esc(total)} điểm · tự cộng</span>
                </div>
            `;
        }
        return `
            <div class="sn-ex-points-bar">
                <label for="snExPointsInput"><i class="fa-solid fa-star"></i> Điểm cho câu hỏi này</label>
                <input id="snExPointsInput" type="number" step="0.25" min="0.25" max="1000" value="${esc(state.points ?? 1)}" data-ex-points>
            </div>
        `;
    };

    const renderTypeFieldsHtml = (code, d, isSubQuestion = false) => {
        let inner = '';
        const promptMark = '<span class="req">*</span>';

        if (code === 'ox') {
            const oxOptions = ['O', 'X'];
            const selectedOx = (d.correct_index === 0 || d.correct_index === '0')
                ? 0
                : ((d.correct_index === 1 || d.correct_index === '1') ? 1 : null);

            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="Nhập yêu cầu hoặc nhận định cho học viên, ví dụ: Chọn O nếu nhận định đúng, X nếu nhận định sai.">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Nội dung <span class="sn-ex-label-hint">Không bắt buộc</span></label>
                    <textarea class="sn-ex-textarea${errCls('content')}" data-field="content" placeholder="Nhập nhận định để học viên chọn O (đúng) hoặc X (sai)">${esc(d.content || '')}</textarea>
                    ${errHtml('content')}
                </div>
                <div class="sn-ex-field">
                    <div class="sn-ex-opt-list">
                        ${oxOptions
                            .map((optLabel, idx) => {
                                const isCorrect = selectedOx === idx;
                                return `
                                    <div class="sn-ex-opt-row sn-ex-opt-row--ox${isCorrect ? ' is-correct' : ''}${state.errors?.correct ? ' is-error' : ''}" data-opt-select="${idx}">
                                        <button type="button" class="sn-ex-radio-btn" aria-label="Chọn đáp án ${LETTERS[idx]} (${optLabel})"></button>
                                        <span class="sn-ex-opt-letter">${LETTERS[idx]}</span>
                                        <input type="text" class="sn-ex-opt-input sn-ex-opt-input--fixed" value="${optLabel}" readonly tabindex="-1" aria-label="Lựa chọn ${optLabel}">
                                        ${isCorrect ? '<span class="sn-ex-correct-tag">Đúng</span>' : ''}
                                    </div>
                                `;
                            })
                            .join('')}
                    </div>
                    ${errHtml('correct')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Giải thích</label>
                    <textarea class="sn-ex-textarea" style="min-height:70px;" data-field="explanation" placeholder="Minsu đi học bằng xe buýt mỗi ngày nên đáp án là O.">${esc(d.explanation || '')}</textarea>
                </div>
            `;
        } else if (code === '01' || code === '02') {
            const isMulti = code === '02';
            const options = Array.isArray(d.options) ? d.options : ['', '', '', ''];
            const correctSet = new Set(
                isMulti
                    ? (d.correct_indices || []).map(Number)
                    : d.correct_index !== null && d.correct_index !== undefined && d.correct_index !== ''
                        ? [Number(d.correct_index)]
                        : []
            );

            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="Nhập đề bài...">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Nội dung <span class="sn-ex-label-hint">Không bắt buộc</span></label>
                    <textarea class="sn-ex-textarea${errCls('content')}" data-field="content" placeholder="Nhập nội dung câu hỏi...">${esc(d.content || '')}</textarea>
                    ${errHtml('content')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">
                        <span>Đáp án <span class="req">*</span></span>
                        <span class="sn-ex-label-hint">${isMulti ? 'Tick các đáp án đúng' : 'Chọn 1 đáp án đúng'}</span>
                    </label>
                    <div class="sn-ex-opt-list">
                        ${options
                            .map((opt, idx) => {
                                const isCorrect = correctSet.has(idx);
                                return `
                                    <div class="sn-ex-opt-row${isCorrect ? ' is-correct' : ''}${state.errors?.correct || state.errors?.options ? ' is-error' : ''}">
                                        ${
                                            isMulti
                                                ? `<button type="button" class="sn-ex-check-btn" data-opt-toggle="${idx}" aria-label="Chọn đáp án ${LETTERS[idx]}">${isCorrect ? '<i class="fa-solid fa-check"></i>' : ''}</button>`
                                                : `<button type="button" class="sn-ex-radio-btn" data-opt-select="${idx}" aria-label="Chọn đáp án ${LETTERS[idx]}"></button>`
                                        }
                                        <span class="sn-ex-opt-letter">${LETTERS[idx] || idx + 1}</span>
                                        <input type="text" class="sn-ex-opt-input" data-opt-input="${idx}" value="${esc(opt)}" placeholder="Nhập đáp án ${LETTERS[idx] || idx + 1}...">
                                        ${isCorrect ? '<span class="sn-ex-correct-tag">Đúng</span>' : ''}
                                        ${options.length > 2 ? `<button type="button" class="sn-ex-row-del" data-opt-del="${idx}" title="Xóa đáp án"><i class="fa-regular fa-trash-can"></i></button>` : ''}
                                    </div>
                                `;
                            })
                            .join('')}
                    </div>
                    ${errHtml('options')}
                    ${errHtml('correct')}
                    ${options.length < 8 ? '<button type="button" class="sn-ex-add-link" data-opt-add><i class="fa-solid fa-plus"></i> Thêm đáp án</button>' : ''}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Giải thích (không bắt buộc)</label>
                    <textarea class="sn-ex-textarea" style="min-height:70px;" data-field="explanation" placeholder="Giải thích ngắn sau khi học viên nộp bài...">${esc(d.explanation || '')}</textarea>
                </div>
            `;
        } else if (code === '03') {
            const detected = parseBlanksFromPrompt(d.content || '');
            const blanks = detected.map((b, i) => ({
                answer: (d.blanks?.[i]?.answer ?? b.answer) || '',
                alternative: d.blanks?.[i]?.alternative || '',
            }));
            d.blanks = blanks;

            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="VD: Điền từ hoặc tiểu từ vào chỗ trống.">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Nội dung <span class="req">*</span></label>
                    <textarea class="sn-ex-textarea${errCls('content')}" data-field="content" data-blanks-prompt placeholder="VD: 저는 가족[이] 네 명 있어요. 아버지[와] 어머니[가] 있어요.">${esc(d.content || '')}</textarea>
                    <span class="sn-ex-helper">Đặt đáp án trong dấu <strong>[ ]</strong> để tạo ô trống, ví dụ <code>학교[에]</code>. Hệ thống cũng tự nhận dạng khi dán đoạn văn có dấu <code>___</code>.</span>
                    ${errHtml('content')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Ô trống phát hiện được</label>
                    <div id="snExBlanksDetected" class="sn-ex-blanks-list">
                        ${renderDetectedBlanksHtml(blanks)}
                    </div>
                </div>
            `;
        } else if (code === '04') {
            const words = Array.isArray(d.words) && d.words.length ? d.words : [{ source: '', answer: '' }];
            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="VD: Dịch các từ sau sang tiếng Hàn.">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-field">
                    <div class="sn-ex-wt-head">
                        <span>Từ <span class="req" style="color:#fa553c;">*</span></span>
                        <span>Nghĩa <span class="req" style="color:#fa553c;">*</span></span>
                        <span></span>
                    </div>
                    <div class="sn-ex-opt-list">
                        ${words
                            .map(
                                (w, idx) => `
                                <div class="sn-ex-wt-row">
                                    <div>
                                        <input type="text" class="sn-ex-input${errCls(`word_source_${idx}`)}" data-wt-source="${idx}" value="${esc(w.source)}" placeholder="VD: Gia đình">
                                        ${errHtml(`word_source_${idx}`)}
                                    </div>
                                    <div>
                                        <input type="text" class="sn-ex-input${errCls(`word_answer_${idx}`)}" data-wt-answer="${idx}" value="${esc(w.answer)}" placeholder="VD: 가족">
                                        ${errHtml(`word_answer_${idx}`)}
                                    </div>
                                    ${words.length > 1 ? `<button type="button" class="sn-ex-row-del" style="margin-top:7px;" data-wt-del="${idx}" title="Xóa từ"><i class="fa-regular fa-trash-can"></i></button>` : '<span></span>'}
                                </div>
                            `
                            )
                            .join('')}
                    </div>
                    ${errHtml('words')}
                    <button type="button" class="sn-ex-add-link" data-wt-add><i class="fa-solid fa-plus"></i> Thêm từ</button>
                </div>
            `;
        } else if (code === '05') {
            const sep = d.separator || 'space';
            const tokens = splitSentence(d.sentence || '', sep);
            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="VD: Sắp xếp thành câu hoàn chỉnh.">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Nội dung <span class="sn-ex-label-hint">Không bắt buộc</span></label>
                    <textarea class="sn-ex-textarea${errCls('content')}" data-field="content" placeholder="VD: Tôi có 4 người trong gia đình.">${esc(d.content || '')}</textarea>
                    ${errHtml('content')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Câu đúng <span class="req">*</span></label>
                    <input type="text" class="sn-ex-input${errCls('sentence')}" data-field="sentence" data-wo-sentence value="${esc(d.sentence || '')}" placeholder="VD: 저는 가족이 네 명 있어요">
                    ${errHtml('sentence')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Tách mảnh theo <span class="req">*</span></label>
                    <select class="sn-ex-select" data-wo-sep>
                        <option value="space"${sep === 'space' ? ' selected' : ''}>Dấu cách</option>
                        <option value="slash"${sep === 'slash' ? ' selected' : ''}>Dấu gạch chéo (/)</option>
                        <option value="comma"${sep === 'comma' ? ' selected' : ''}>Dấu phẩy (,)</option>
                    </select>
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Các mảnh học viên sẽ thấy</label>
                    <div id="snExWoTokens" class="sn-ex-chips-wrap">
                        ${renderWordOrderTokensHtml(tokens)}
                    </div>
                </div>
            `;
        } else if (code === '06') {
            const pairs = Array.isArray(d.pairs) && d.pairs.length ? d.pairs : [{ left: '', right: '' }, { left: '', right: '' }];
            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="VD: Nối từ với nghĩa đúng.">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Các cặp <span class="req">*</span></label>
                    <div class="sn-ex-opt-list">
                        ${pairs
                            .map(
                                (p, idx) => `
                                <div>
                                    <div class="sn-ex-pair-row">
                                        <input type="text" class="sn-ex-input${errCls(`pair_left_${idx}`)}" data-wl-left="${idx}" value="${esc(p.left)}" placeholder="Vế trái (VD: 아버지)">
                                        <span class="sn-ex-pair-arrow">⇆</span>
                                        <input type="text" class="sn-ex-input${errCls(`pair_right_${idx}`)}" data-wl-right="${idx}" value="${esc(p.right)}" placeholder="Vế phải (VD: Bố)">
                                        ${pairs.length > 2 ? `<button type="button" class="sn-ex-row-del" data-wl-del="${idx}" title="Xóa cặp"><i class="fa-regular fa-trash-can"></i></button>` : '<span></span>'}
                                    </div>
                                    ${errHtml(`pair_left_${idx}`)}
                                    ${errHtml(`pair_right_${idx}`)}
                                </div>
                            `
                            )
                            .join('')}
                    </div>
                    ${errHtml('pairs')}
                    <button type="button" class="sn-ex-add-link" data-wl-add><i class="fa-solid fa-plus"></i> Thêm cặp</button>
                </div>
            `;
        } else if (code === '07') {
            const pairs = Array.isArray(d.pairs) && d.pairs.length ? d.pairs : [{ image: '', image_url: '', image_name: '', right: '' }, { image: '', image_url: '', image_name: '', right: '' }];
            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="VD: Nối mỗi ảnh với từ tiếng Hàn tương ứng.">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Các cặp <span class="req">*</span></label>
                    <div class="sn-ex-opt-list">
                        ${pairs
                            .map((p, idx) => {
                                const hasImg = Boolean((p.image || '').trim());
                                const imgErr = Boolean(state.errors?.[`pair_image_${idx}`]);
                                return `
                                    <div>
                                        <div class="sn-ex-pair-row">
                                            <div class="sn-ex-img-box${hasImg ? '' : ' is-empty'}${imgErr ? ' is-error' : ''}">
                                                ${
                                                    hasImg
                                                        ? `<img class="sn-ex-img-thumb" src="${esc(p.image_url || p.image)}" alt="">
                                                           <div class="sn-ex-img-meta">
                                                               <span class="sn-ex-img-name">${esc(p.image_name || 'Ảnh đã tải')}</span>
                                                               <button type="button" class="sn-ex-img-upload-btn" data-img-trigger="07:${idx}">Đổi ảnh</button>
                                                           </div>`
                                                        : `<button type="button" class="sn-ex-img-upload-btn" data-img-trigger="07:${idx}">
                                                               <i class="fa-solid fa-plus"></i> ${imgErr ? 'Chưa có ảnh · Tải ảnh lên' : 'Tải ảnh lên'}
                                                           </button>`
                                                }
                                                <input type="file" accept="image/*" hidden data-img-file="07:${idx}">
                                            </div>
                                            <span class="sn-ex-pair-arrow">⇆</span>
                                            <input type="text" class="sn-ex-input${errCls(`pair_right_${idx}`)}" data-il-right="${idx}" value="${esc(p.right)}" placeholder="Từ tiếng Hàn (VD: 버스)">
                                            ${pairs.length > 2 ? `<button type="button" class="sn-ex-row-del" data-il-del="${idx}" title="Xóa cặp"><i class="fa-regular fa-trash-can"></i></button>` : '<span></span>'}
                                        </div>
                                        ${errHtml(`pair_image_${idx}`)}
                                        ${errHtml(`pair_right_${idx}`)}
                                    </div>
                                `;
                            })
                            .join('')}
                    </div>
                    ${errHtml('pairs')}
                    <button type="button" class="sn-ex-add-link" data-il-add><i class="fa-solid fa-plus"></i> Thêm cặp</button>
                </div>
            `;
        } else if (code === '08') {
            const groups = Array.isArray(d.groups) && d.groups.length ? d.groups : [{ label: '', words: [] }, { label: '', words: [] }];
            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="VD: Phân loại từ vào nhóm phù hợp.">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-opt-list">
                    ${groups
                        .map((g, idx) => {
                            const gErr = state.errors?.[`group_label_${idx}`] || state.errors?.[`group_words_${idx}`];
                            const isAdding = state.catAddingGroupIdx === idx;
                            return `
                                <div class="sn-ex-cat-card${gErr ? ' is-error' : ''}">
                                    <div class="sn-ex-cat-top">
                                        <label class="sn-ex-label" style="margin:0;">Tên nhóm ${idx + 1} <span class="req">*</span></label>
                                        ${groups.length > 2 ? `<button type="button" class="sn-ex-row-del" data-cat-del="${idx}" title="Xóa nhóm"><i class="fa-regular fa-trash-can"></i></button>` : ''}
                                    </div>
                                    <input type="text" class="sn-ex-input${errCls(`group_label_${idx}`)}" data-cat-label="${idx}" value="${esc(g.label)}" placeholder="VD: 가족 · Gia đình">
                                    ${errHtml(`group_label_${idx}`)}
                                    <div class="sn-ex-cat-words">
                                        ${(g.words || [])
                                            .map(
                                                (w, wIdx) => `
                                                <span class="sn-ex-chip">
                                                    ${esc(w)}
                                                    <button type="button" class="sn-ex-chip-del" data-cat-word-del="${idx}:${wIdx}" aria-label="Xóa từ">×</button>
                                                </span>
                                            `
                                            )
                                            .join('')}
                                        ${
                                            isAdding
                                                ? `<div class="sn-ex-cat-inline-add">
                                                       <div class="sn-ex-cat-inline-row">
                                                           <input type="text" class="sn-ex-input" style="height:36px;" data-cat-word-input="${idx}" placeholder="Nhập từ mới...">
                                                           <button type="button" class="sn-ex-btn sn-ex-btn-blue" style="height:36px;padding:0 12px;" data-cat-word-confirm="${idx}">Thêm</button>
                                                       </div>
                                                       <span class="sn-ex-helper">Enter để thêm · Esc để hủy · mỗi từ chỉ thuộc một nhóm</span>
                                                   </div>`
                                                : `<button type="button" class="sn-ex-add-link" style="padding:4px 8px;" data-cat-word-open="${idx}"><i class="fa-solid fa-plus"></i> Thêm từ</button>`
                                        }
                                    </div>
                                    ${errHtml(`group_words_${idx}`)}
                                </div>
                            `;
                        })
                        .join('')}
                </div>
                ${errHtml('groups')}
                <button type="button" class="sn-ex-add-link" data-cat-add><i class="fa-solid fa-plus"></i> Thêm nhóm</button>
            `;
        } else if (code === '09') {
            const pairs = Array.isArray(d.pairs) && d.pairs.length ? d.pairs : defaultDataForType('09').pairs;
            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="VD: Lật thẻ để ghép từ với ảnh tương ứng.">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Các cặp từ – ảnh <span class="req">*</span></label>
                    <div class="sn-ex-opt-list">
                        ${pairs
                            .map((p, idx) => {
                                const hasImg = Boolean((p.image || '').trim());
                                const imgErr = Boolean(state.errors?.[`pair_image_${idx}`]);
                                return `
                                    <div>
                                        <div class="sn-ex-mem-row">
                                            <span class="sn-ex-blank-badge">Cặp ${idx + 1}</span>
                                            <input type="text" class="sn-ex-input${errCls(`pair_word_${idx}`)}" data-mem-word="${idx}" value="${esc(p.word)}" placeholder="VD: 아버지">
                                            <button type="button" class="sn-ex-mem-tile${hasImg ? ' has-img' : ''}${imgErr ? ' is-error' : ''}" data-img-trigger="09:${idx}" title="${hasImg ? 'Đổi ảnh' : 'Tải ảnh lên'}">
                                                ${hasImg ? `<img src="${esc(p.image_url || p.image)}" alt="">` : '+ Ảnh'}
                                            </button>
                                            <input type="file" accept="image/*" hidden data-img-file="09:${idx}">
                                            ${pairs.length > 2 ? `<button type="button" class="sn-ex-row-del" data-mem-del="${idx}" title="Xóa cặp"><i class="fa-regular fa-trash-can"></i></button>` : '<span></span>'}
                                        </div>
                                        ${errHtml(`pair_word_${idx}`)}
                                        ${errHtml(`pair_image_${idx}`)}
                                    </div>
                                `;
                            })
                            .join('')}
                    </div>
                    ${errHtml('pairs')}
                    <button type="button" class="sn-ex-add-link" data-mem-add><i class="fa-solid fa-plus"></i> Thêm cặp</button>
                </div>
            `;
        } else if (code === '10') {
            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="VD: Trả lời bằng 3–4 câu, dùng đuôi -아/어요.">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Nội dung <span class="sn-ex-label-hint">Không bắt buộc</span></label>
                    <textarea class="sn-ex-textarea${errCls('content')}" data-field="content" placeholder="VD: 가족을 소개해 주세요.">${esc(d.content || '')}</textarea>
                    ${errHtml('content')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">
                        <span>Đáp án tham khảo</span>
                        <span class="sn-ex-label-hint">Học viên không thấy</span>
                    </label>
                    <textarea class="sn-ex-textarea" data-field="reference" placeholder="VD: 우리 가족은 네 명이에요. 아버지는 선생님이에요...">${esc(d.reference || '')}</textarea>
                </div>
            `;
        } else if (code === '11') {
            const sentences = Array.isArray(d.sentences) && d.sentences.length ? d.sentences : [{ prompt: '', reference: '', points: null }];
            const sentPts = sentences.reduce((sum, s) => sum + (Number(s.points) > 0 ? Number(s.points) : 0), 0);
            inner += `
                <div class="sn-ex-field">
                    <label class="sn-ex-label">Đề bài ${promptMark}</label>
                    <textarea class="sn-ex-textarea${errCls('prompt')}" data-field="prompt" placeholder="VD: Dịch những câu sau sang tiếng Hàn.">${esc(d.prompt || '')}</textarea>
                    ${errHtml('prompt')}
                </div>
                <div class="sn-ex-field">
                    <label class="sn-ex-label">
                        <span>Các câu cần dịch <span class="req">*</span></span>
                        <span class="sn-ex-label-hint">${sentences.length} câu${state.showPoints && sentPts > 0 ? ` · ${sentPts} điểm` : ''}</span>
                    </label>
                    <div class="sn-ex-opt-list">
                        ${sentences
                            .map(
                                (s, idx) => `
                                <div class="sn-ex-sent-block">
                                    <div class="sn-ex-sent-top">
                                        <span class="sn-ex-sent-num">(${idx + 1})</span>
                                        <input type="text" class="sn-ex-input${errCls(`sentence_${idx}`)}" data-sent-prompt="${idx}" value="${esc(s.prompt)}" placeholder="Nhập câu tiếng Việt cần dịch...">
                                        ${state.showPoints ? `<label class="sn-ex-subq-point-control">
                                            <input type="number" class="sn-ex-subq-points" data-sent-points="${idx}" min="0" max="1000" step="0.25" value="${esc(s.points ?? '')}" placeholder="2.5" aria-label="Điểm câu ${idx + 1}">
                                            <span>điểm</span>
                                        </label>` : ''}
                                        ${sentences.length > 1 ? `<button type="button" class="sn-ex-row-del" data-sent-del="${idx}" title="Xóa câu"><i class="fa-regular fa-trash-can"></i></button>` : ''}
                                    </div>
                                    ${errHtml(`sentence_${idx}`)}
                                    <label class="sn-ex-label-hint" style="margin-top:2px;">Đáp án tham khảo · (${idx + 1})</label>
                                    <input type="text" class="sn-ex-input" data-sent-ref="${idx}" value="${esc(s.reference)}" placeholder="Nhập bản dịch tiếng Hàn tham khảo cho giáo viên...">
                                </div>
                            `
                            )
                            .join('')}
                    </div>
                    <button type="button" class="sn-ex-add-link" data-sent-add><i class="fa-solid fa-plus"></i> Thêm câu</button>
                </div>
            `;
        }
        return inner;
    };

    const renderEditorFormHtml = () => {
        const code = state.figmaCode;
        const d = state.data;
        let inner = renderPointsBarHtml();

        if (code !== '12' && code !== '13') {
            inner += renderTypeFieldsHtml(code, d);
        } else if (code === '12') {
            const subs = Array.isArray(d.sub_questions) ? d.sub_questions : [];
            const recording = d.require_recording === true || d.require_recording === 1 || d.require_recording === '1';
            const subPts = subs.reduce((s, q) => s + (Number(q.points) > 0 ? Number(q.points) : 0), 0);
            const subSummary = subs.length === 0
                ? 'Chưa có câu'
                : (state.activeSubStage === 'editor'
                    ? `${subs.length} câu · đang soạn`
                    : `${subs.length} câu${state.showPoints && subPts > 0 ? ` · ${subPts} điểm` : ''}`);
            const qPrefix12 = String(state.questionNumber || 1);
            inner += `
                <div class="sn-ex-parent-card">
                    <div class="sn-ex-field">
                        <label class="sn-ex-label">Đề bài <span class="req">*</span></label>
                        <textarea class="sn-ex-textarea${errCls('prompt')}" data-parent-field="prompt" placeholder="VD: Đọc đoạn văn và trả lời câu hỏi.">${esc(d.prompt || '')}</textarea>
                        ${errHtml('prompt')}
                    </div>
                    <div class="sn-ex-field">
                        <label class="sn-ex-label">Đoạn văn <span class="sn-ex-label-hint">Không bắt buộc</span></label>
                        <textarea class="sn-ex-textarea${errCls('reading_text')}" data-parent-field="reading_text" placeholder="VD: 우리 가족은 네 명이에요. 아버지, 어머니, 동생 그리고 저예요.">${esc(d.reading_text || '')}</textarea>
                        ${errHtml('reading_text')}
                    </div>
                    <label class="sn-ex-switch-row">
                        <input type="checkbox" data-parent-bool="require_recording"${recording ? ' checked' : ''}>
                        <span class="sn-ex-switch" aria-hidden="true"></span>
                        <span>Yêu cầu học viên ghi âm</span>
                    </label>
                    ${recording && state.showPoints ? `
                        <div class="sn-ex-field" style="margin-top:4px;margin-bottom:0;">
                            <label class="sn-ex-label">Điểm phần ghi âm</label>
                            <input type="number" class="sn-ex-input" data-parent-num="recording_points" min="0" max="1000" step="0.25" value="${esc(d.recording_points ?? 2)}">
                        </div>
                    ` : ''}
                </div>
                <div class="sn-ex-field">
                    <div class="sn-ex-subq-section-head">
                        <strong>Câu hỏi nhỏ</strong>
                        <span>${esc(subSummary)}</span>
                    </div>
                    <div class="sn-ex-opt-list">
                        ${renderSubQuestionsEditorHtml(subs, qPrefix12)}
                    </div>
                    ${errHtml('sub_questions')}
                    ${subs.length > 0 && state.activeSubStage !== 'picker' ? '<button type="button" class="sn-ex-add-link" data-sub-add><i class="fa-solid fa-plus"></i> Thêm câu hỏi nhỏ</button>' : ''}
                </div>
            `;
        } else if (code === '13') {
            const hasAudio = Boolean((d.audio || '').trim());
            const hasTts = Boolean((d.tts_text || '').trim());
            const plays = Number(d.max_plays ?? 2);
            const subs = Array.isArray(d.sub_questions) ? d.sub_questions : [];
            const subPts = subs.reduce((s, q) => s + (Number(q.points) > 0 ? Number(q.points) : 0), 0);
            const subSummary = subs.length === 0
                ? 'Chưa có câu'
                : (state.activeSubStage === 'editor'
                    ? `${subs.length} câu · đang soạn`
                    : `${subs.length} câu${state.showPoints && subPts > 0 ? ` · ${subPts} điểm` : ''}`);
            inner += `
                <div class="sn-ex-parent-card">
                    <div class="sn-ex-field">
                        <label class="sn-ex-label">Đề bài <span class="req">*</span></label>
                        <textarea class="sn-ex-textarea${errCls('prompt')}" data-parent-field="prompt" placeholder="VD: Nghe đoạn hội thoại và trả lời câu hỏi.">${esc(d.prompt || '')}</textarea>
                        ${errHtml('prompt')}
                    </div>
                    <div class="sn-ex-field">
                        <label class="sn-ex-label">
                            <span>Tệp nghe <span class="req">*</span></span>
                            <span class="sn-ex-label-hint">MP3, M4A · tối đa 20 MB</span>
                        </label>
                        <div class="sn-ex-audio-box${hasAudio ? '' : ' is-empty'}${state.errors?.audio ? ' is-error' : ''}">
                            ${
                                hasAudio
                                    ? `<div class="sn-ex-audio-info">
                                           <span class="sn-ex-audio-ico"><i class="fa-solid fa-play"></i></span>
                                           <div style="min-width:0;flex:1;">
                                               <div class="sn-ex-audio-name">${esc(d.audio_name || d.audio)}</div>
                                               ${d.audio_url ? `<audio controls src="${esc(d.audio_url)}" style="height:28px;width:100%;margin-top:4px;"></audio>` : ''}
                                           </div>
                                       </div>
                                       <button type="button" class="sn-ex-img-upload-btn" data-audio-trigger>Thay tệp</button>`
                                    : `<button type="button" class="sn-ex-btn sn-ex-btn-outline" data-audio-trigger>
                                           <i class="fa-solid fa-cloud-arrow-up"></i> Chọn tệp nghe từ máy (MP3, M4A)
                                       </button>`
                            }
                            <input type="file" accept=".mp3,.m4a,audio/mpeg,audio/mp4,audio/x-m4a" hidden data-audio-file>
                        </div>
                        ${!hasAudio && hasTts ? `<span class="sn-ex-helper" style="color:#0D63B8;">Đang dùng nội dung đọc tự động (TTS): “${esc(String(d.tts_text).slice(0, 120))}” — có thể giữ nguyên hoặc tải tệp MP3/M4A thay thế.</span>` : ''}
                        ${errHtml('audio')}
                    </div>
                    <div class="sn-ex-field">
                        <label class="sn-ex-label">Chế độ nghe <span class="req">*</span></label>
                        <select class="sn-ex-select" data-parent-num="max_plays">
                            <option value="0"${plays === 0 ? ' selected' : ''}>Nghe tự do</option>
                            <option value="2"${plays === 2 ? ' selected' : ''}>Nghe 2 lần</option>
                            ${plays > 0 && plays !== 2 ? `<option value="${esc(plays)}" selected>Giữ thiết lập hiện tại · ${esc(plays)} lần nghe</option>` : ''}
                        </select>
                        <span class="sn-ex-helper">Nghe tự do: không giới hạn lượt nghe · Nghe 2 lần: áp dụng cho bài thi</span>
                    </div>
                </div>
                <div class="sn-ex-field">
                    <div class="sn-ex-subq-section-head">
                        <strong>Câu hỏi nhỏ</strong>
                        <span>${esc(subSummary)}</span>
                    </div>
                    <div class="sn-ex-opt-list">
                        ${renderSubQuestionsEditorHtml(subs, '')}
                    </div>
                    ${errHtml('sub_questions')}
                    ${subs.length > 0 && state.activeSubStage !== 'picker' ? '<button type="button" class="sn-ex-add-link" data-sub-add><i class="fa-solid fa-plus"></i> Thêm câu hỏi nhỏ</button>' : ''}
                </div>
            `;
        }

        return `<div class="sn-ex-form">${inner}</div>`;
    };

    const renderDetectedBlanksHtml = (blanks) => {
        if (!blanks || blanks.length === 0) {
            return `<span class="sn-ex-helper">Chưa phát hiện ô trống nào. Gõ <code>[đáp án]</code> trong Nội dung ở trên.</span>`;
        }
        return blanks
            .map(
                (b, idx) => `
                <div>
                    <div class="sn-ex-blank-row">
                        <span class="sn-ex-blank-badge">Ô ${idx + 1}</span>
                        <input type="text" class="sn-ex-input${errCls(`blank_${idx}`)}" data-blank-ans="${idx}" value="${esc(b.answer)}" placeholder="Đáp án chính">
                        <input type="text" class="sn-ex-input" data-blank-alt="${idx}" value="${esc(b.alternative)}" placeholder="Đáp án khác">
                    </div>
                    ${errHtml(`blank_${idx}`)}
                </div>
            `
            )
            .join('');
    };

    const renderWordOrderTokensHtml = (tokens) => {
        if (!tokens || tokens.length === 0) {
            return `<span class="sn-ex-helper">Nhập “Câu đúng” phía trên để xem trước các mảnh từ.</span>`;
        }
        return tokens.map((t) => `<span class="sn-ex-chip">${esc(t)}</span>`).join('');
    };

    const renderSubQuestionPickerCardHtml = (tag, canCancel) => {
        const autoTypes = cfg.types.filter((t) => t.group === 'auto');
        const teacherSubTypes = cfg.types.filter((t) => t.code === '04' || t.code === '10' || t.code === '11');
        const renderCards = (list) =>
            list
                .map(
                    (t) => `
                    <button type="button" class="sn-ex-type-card" data-sub-pick-code="${t.code}">
                        <span class="sn-ex-type-num">${t.number}</span>
                        <span class="sn-ex-type-info">
                            <strong>${esc(t.label)}</strong>
                            <small>${esc(t.desc)}</small>
                        </span>
                    </button>
                `
                )
                .join('');

        return `
            <div class="sn-ex-subq-picker-card">
                <header class="sn-ex-subq-picker-head">
                    <strong>Câu ${esc(tag)}</strong>
                    ${canCancel ? '<button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" style="height:40px;padding:0 16px;font-size:14px;" data-sub-cancel>Hủy</button>' : ''}
                </header>
                <div class="sn-ex-picker-group" style="margin:0;">
                    <div class="sn-ex-picker-grid">${renderCards(autoTypes)}</div>
                </div>
                <div class="sn-ex-picker-group" style="margin:0;">
                    <div class="sn-ex-picker-head">
                        <strong>Chấm tay</strong> · giáo viên nhập điểm và nhận xét
                    </div>
                    <div class="sn-ex-picker-grid">${renderCards(teacherSubTypes)}</div>
                </div>
            </div>
        `;
    };

    const ensureSubData = (sq) => {
        const subCode = sq?.figma_code || (sq?.mode === 'fill' ? '10' : '01');
        sq.figma_code = subCode;
        if (!sq.sub_data || typeof sq.sub_data !== 'object') {
            const cleanPrompt = plainTextFromHtml(sq.prompt || '');
            sq.sub_data = defaultDataForType(subCode);
            if (subCode === '01') {
                sq.sub_data.content = cleanPrompt;
                if (Array.isArray(sq.options) && sq.options.length) sq.sub_data.options = [...sq.options];
                sq.sub_data.correct_index = sq.correct_index ?? null;
            } else if (subCode === 'ox') {
                sq.sub_data.content = cleanPrompt;
                sq.sub_data.correct_index = sq.correct_index ?? null;
            } else if (subCode === '10') {
                sq.sub_data.prompt = cleanPrompt;
                sq.sub_data.content = cleanPrompt;
                sq.sub_data.reference = sq.reference || '';
            } else if ('prompt' in sq.sub_data) {
                sq.sub_data.prompt = cleanPrompt;
            }
        }
        return sq.sub_data;
    };

    const syncSubFromSubData = (sq) => {
        if (!sq || !sq.sub_data) return;
        const code = sq.figma_code || '01';
        const d = sq.sub_data;
        const pTxt = plainTextFromHtml(d.prompt || '');
        const cTxt = plainTextFromHtml(d.content || '');
        sq.prompt = pTxt && cTxt && pTxt !== cTxt ? `${pTxt} · ${cTxt}` : (pTxt || cTxt);
        if (code === '01' || code === 'ox') {
            sq.mode = 'choice';
            sq.options = code === 'ox' ? ['O', 'X'] : (Array.isArray(d.options) ? d.options : ['', '', '', '']);
            sq.correct_index = d.correct_index ?? null;
        } else if (code === '10') {
            sq.mode = 'fill';
            sq.reference = d.reference || '';
        } else {
            sq.mode = code === '11' ? 'fill' : 'choice';
        }
    };

    const isSubQuestionReady = (sq) => {
        if (!sq) return false;
        const subCode = sq.figma_code || (sq.mode === 'fill' ? '10' : '01');
        const subData = ensureSubData(sq);
        return validateCurrent(subCode, subData, true).valid;
    };

    const renderSubQuestionsEditorHtml = (subs, prefix) => {
        const list = Array.isArray(subs) ? subs : [];
        const convertSvg = `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20.5 14.99L15.49 20.01M3.5 14.99H20.5M3.5 9.01L8.51 3.99M20.5 9.01H3.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>`;

        if (list.length === 0) {
            const firstTag = `${prefix}${LOWER_LETTERS[0]}`;
            return renderSubQuestionPickerCardHtml(firstTag, false);
        }

        const itemsHtml = list
            .map((sq, idx) => {
                const tag = `${prefix}${LOWER_LETTERS[idx] || idx + 1}`;
                const subCode = sq.figma_code || (sq.mode === 'fill' ? '10' : '01');
                const modeLabel = getTypeMeta(subCode).label;
                const isActive = state.activeSubIdx === idx;

                if (isActive && state.activeSubStage === 'picker') {
                    return renderSubQuestionPickerCardHtml(tag, true);
                }

                if (isActive && state.activeSubStage === 'editor') {
                    const subData = ensureSubData(sq);
                    const ready = isSubQuestionReady(sq);
                    return `
                        <div class="sn-ex-subq-editor-card">
                            <header class="sn-ex-flow-question-head">
                                <span class="sn-ex-flow-question-title">Câu ${esc(tag)}</span>
                                <div class="sn-ex-flow-head-right">
                                    ${state.showPoints ? `<label class="sn-ex-flow-points-inline">
                                        <input type="number" class="sn-ex-subq-points" data-sub-points="${idx}" min="0" max="1000" step="0.25" value="${esc(sq.points ?? '')}" placeholder="5" aria-label="Điểm câu hỏi ${esc(tag)}">
                                        <span>điểm</span>
                                    </label>` : ''}
                                    <button type="button" class="sn-ex-change-type-btn" data-sub-convert="${idx}">Đổi dạng</button>
                                </div>
                            </header>
                            <div class="sn-ex-subq-editor-body">${renderTypeFieldsHtml(subCode, subData, true)}</div>
                            <footer class="sn-ex-flow-question-footer">
                                <div class="sn-ex-flow-question-status${ready ? ' is-ready' : ''}" data-sub-editor-status>${ready ? 'Đủ thông tin · có thể lưu' : 'Còn thiếu thông tin bắt buộc'}</div>
                                <div class="sn-ex-foot-actions">
                                    <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-cancel" style="height:42px;padding:0 18px;font-size:14px;" data-sub-cancel>Hủy</button>
                                    <button type="button" class="sn-ex-flow-btn sn-ex-flow-btn-primary" style="height:42px;padding:0 18px;font-size:14px;" data-sub-save="${idx}">Lưu câu hỏi nhỏ</button>
                                </div>
                            </footer>
                        </div>
                    `;
                }

                const ptsText = state.showPoints && sq.points != null && sq.points !== '' ? `<span class="sn-ex-flow-qpts">${esc(sq.points)} điểm</span>` : '';
                const subPromptTxt = plainTextFromHtml(sq.sub_data?.prompt || '');
                const subContentTxt = plainTextFromHtml(sq.sub_data?.content || '');
                const cleanSubLabel = subPromptTxt && subContentTxt && subPromptTxt !== subContentTxt
                    ? `${subPromptTxt} · ${subContentTxt}`
                    : (subPromptTxt || subContentTxt);
                const previewText = cleanSubLabel || plainTextFromHtml(sq.prompt || '');
                const canDragSub = list.length > 1;
                return `
                    <div class="sn-ex-subq-row" data-sub-idx="${idx}" draggable="${canDragSub ? 'true' : 'false'}">
                        ${canDragSub ? '<span class="sn-ex-grip" title="Kéo để đổi thứ tự câu hỏi nhỏ" aria-hidden="true"><i class="fa-solid fa-grip-vertical"></i></span>' : ''}
                        <span class="sn-ex-qnum">${esc(tag)}</span>
                        <span class="sn-ex-qtext" data-sub-edit="${idx}" title="${esc(previewText)}">${esc(previewText || '(Chưa nhập nội dung)')}</span>
                        ${ptsText}
                        <span class="sn-ex-qbadge">${esc(modeLabel)}</span>
                        <button type="button" class="sn-ex-icon-btn" data-sub-convert="${idx}" title="Đổi dạng câu hỏi nhỏ">${convertSvg}</button>
                        <button type="button" class="sn-ex-icon-btn" data-sub-edit="${idx}" title="Sửa câu hỏi nhỏ"><i class="fa-regular fa-pen-to-square"></i></button>
                        <button type="button" class="sn-ex-icon-btn is-danger" data-sub-del="${idx}" title="Xóa câu hỏi nhỏ"><i class="fa-regular fa-trash-can"></i></button>
                    </div>
                `;
            })
            .join('');

        const appendPickerHtml = state.activeSubStage === 'picker' && state.activeSubIdx === list.length
            ? renderSubQuestionPickerCardHtml(`${prefix}${LOWER_LETTERS[list.length] || list.length + 1}`, true)
            : '';

        return itemsHtml + appendPickerHtml;
    };

    /* ------------------------------------------------------------------
     * Interactive Student Preview ("Xem trước") for all 13 types
     * ------------------------------------------------------------------ */
    const getPreviewBucket = (key = 'editor') => {
        const k = String(key || 'editor');
        if (!state.previewStates[k] || typeof state.previewStates[k] !== 'object') {
            state.previewStates[k] = {};
        }
        return state.previewStates[k];
    };

    const rerenderPreview = () => {
        if (state.stage === 'editor') {
            renderEditorStage();
        } else if (fullPageMode && state.stage === 'list' && state.flowTab === 'preview') {
            renderFullPageStage();
        }
    };

    const FIGMA_AUDIO_WAVE_HEIGHTS = [
        8, 25, 42, 23, 40, 21, 38, 19, 36, 17, 34, 15, 32, 13, 30, 11,
        28, 9, 26, 43, 24, 41, 22, 39, 20, 37, 18, 35, 16, 33, 14, 31,
        12, 27, 40, 21, 37, 19, 34, 16, 31, 14, 28, 11, 25, 36, 20, 15,
    ];

    const FIGMA_GRIP_SVG = `<span class="sn-ex-prev-grip" aria-hidden="true"><svg width="10" height="18" viewBox="0 0 10 18" fill="none"><circle cx="2" cy="2" r="2" fill="#B1BDCA"/><circle cx="8" cy="2" r="2" fill="#B1BDCA"/><circle cx="2" cy="9" r="2" fill="#B1BDCA"/><circle cx="8" cy="9" r="2" fill="#B1BDCA"/><circle cx="2" cy="16" r="2" fill="#B1BDCA"/><circle cx="8" cy="16" r="2" fill="#B1BDCA"/></svg></span>`;

    const FIGMA_CHECKBOX_UNCHECKED_SVG = `<svg width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2.5" y="2.5" width="15" height="15" rx="4" stroke="#98A2B3" stroke-width="1.8" fill="#FFFFFF"/></svg>`;
    const FIGMA_CHECKBOX_CHECKED_SVG = `<svg width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="4" fill="#0D99FF"/><path d="M6.2 10.2L8.8 12.8L13.8 7.5" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;

    const formatPreviewClock = (sec) => {
        if (!Number.isFinite(sec) || sec < 0) return '00:00';
        const total = Math.floor(sec);
        const mins = Math.floor(total / 60);
        const secs = total % 60;
        return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
    };

    const renderStudentPreviewHtml = (previewKey = 'editor', options = {}) => {
        const asSub = Boolean(options && options.asSubQuestion);
        const code = String(state.figmaCode || '01');
        const d = state.data || {};
        const qNo = state.questionNumber || state.questions.length + 1;
        const prevBucket = getPreviewBucket(previewKey);
        const keyAttr = ` data-prev-key="${esc(previewKey)}"`;
        const renderHeading = (titleText, fallbackTitle = '') => {
            const finalTitle = (titleText || '').trim() || fallbackTitle;
            if (asSub) {
                return `<div class="sn-ex-prev-sub-title"><strong>${esc(qNo)}.</strong>${finalTitle ? ` ${esc(finalTitle)}` : ''}</div>`;
            }
            return `<h4 class="sn-ex-prev-title">Câu hỏi ${esc(qNo)}${finalTitle ? `: ${esc(finalTitle)}` : ''}</h4>`;
        };
        let cardInner = '';

        if (code === 'ox') {
            const picked = new Set(prevBucket.picked || []);
            const pTxt = (d.prompt || '').trim();
            const cTxt = (d.content || '').trim();
            const headingTxt = asSub ? (cTxt || pTxt) : (pTxt || 'Chọn O nếu nhận định đúng, X nếu nhận định sai.');
            const bodyTxt = asSub ? '' : (cTxt && cTxt !== pTxt ? cTxt : '');
            cardInner = `
                ${renderHeading(headingTxt)}
                ${bodyTxt ? `<p class="sn-ex-prev-prompt">${esc(bodyTxt)}</p>` : (!headingTxt ? '<p class="sn-ex-prev-prompt">(Chưa nhập đề bài hoặc nội dung)</p>' : '')}
                <div class="sn-ex-prev-choices">
                    ${['O', 'X']
                        .map(
                            (o, idx) => `
                            <button type="button" class="sn-ex-prev-opt${picked.has(idx) ? ' is-picked' : ''}" data-prev-choice="${idx}" data-prev-multi="0"${keyAttr}>
                                <span class="sn-ex-prev-opt-badge">${LETTERS[idx]}</span>
                                <span>${o}</span>
                            </button>
                        `
                        )
                        .join('')}
                </div>
            `;
        } else if (code === '01' || code === '02') {
            const isMulti = code === '02';
            const opts = (d.options || []).map((o) => String(o ?? '').trim()).filter(Boolean);
            const picked = new Set(prevBucket.picked || []);
            const pTxt = (d.prompt || '').trim();
            const cTxt = (d.content || '').trim();
            const headingTxt = asSub ? (cTxt || pTxt) : (pTxt || cTxt);
            const bodyTxt = asSub
                ? (pTxt && cTxt && cTxt !== pTxt && headingTxt === pTxt ? cTxt : '')
                : (pTxt && cTxt && cTxt !== pTxt ? cTxt : '');
            cardInner = `
                ${renderHeading(headingTxt)}
                ${bodyTxt ? `<p class="sn-ex-prev-prompt">${esc(bodyTxt)}</p>` : ''}
                ${!pTxt && !cTxt ? '<p class="sn-ex-prev-prompt">(Chưa nhập đề bài hoặc nội dung)</p>' : ''}
                <div class="sn-ex-prev-choices">
                    ${opts
                        .map((o, idx) => {
                            const isPicked = picked.has(idx);
                            const badgeHtml = isMulti
                                ? `<span class="sn-ex-prev-opt-badge sn-ex-prev-opt-badge--check">${isPicked ? FIGMA_CHECKBOX_CHECKED_SVG : FIGMA_CHECKBOX_UNCHECKED_SVG}</span>`
                                : `<span class="sn-ex-prev-opt-badge">${LETTERS[idx] || idx + 1}</span>`;
                            return `
                                <button type="button" class="sn-ex-prev-opt${isMulti ? ' is-multi' : ''}${isPicked ? ' is-picked' : ''}" data-prev-choice="${idx}" data-prev-multi="${isMulti ? '1' : '0'}"${keyAttr}>
                                    ${badgeHtml}
                                    <span>${esc(o)}</span>
                                </button>
                            `;
                        })
                        .join('') || '<span class="sn-ex-helper">Chưa có đáp án nào.</span>'}
                </div>
            `;
        } else if (code === '03') {
            const raw = (d.content || '').trim();
            const pTxt = (d.prompt || '').trim();
            let blankNo = 0;
            const rendered = esc(raw).replace(/\[[^\[\]\r\n]*\]|_{3,}/g, () => {
                blankNo += 1;
                return `<input type="text" class="sn-ex-prev-inline-input" placeholder="..." aria-label="Ô trống ${blankNo}">`;
            });
            cardInner = `
                ${renderHeading(pTxt, 'Điền từ hoặc tiểu từ vào chỗ trống.')}
                <div class="sn-ex-prev-fill-sentence">${rendered || '<span class="sn-ex-helper">Chưa nhập nội dung có ô trống [đáp án].</span>'}</div>
            `;
        } else if (code === '04') {
            const rows = (d.words || []).filter((w) => (w.source || '').trim() || (w.answer || '').trim());
            const isFourCols = Number(d.columns) === 2;
            let tbodyHtml = '';
            if (!rows.length) {
                tbodyHtml = `<tr><td colspan="${isFourCols ? 4 : 2}" class="sn-ex-helper">Chưa có từ nào.</td></tr>`;
            } else if (isFourCols) {
                for (let i = 0; i < rows.length; i += 2) {
                    const left = rows[i];
                    const right = rows[i + 1] || null;
                    tbodyHtml += `
                        <tr>
                            <td class="sn-ex-prev-wt-word">${esc(left.source || '—')}</td>
                            <td class="sn-ex-prev-wt-cell"><input type="text" class="sn-ex-prev-wt-input" placeholder="Nhập từ tiếng Hàn"></td>
                            <td class="sn-ex-prev-wt-word sn-ex-prev-wt-split">${right ? esc(right.source || '—') : ''}</td>
                            <td class="sn-ex-prev-wt-cell">${right ? '<input type="text" class="sn-ex-prev-wt-input" placeholder="Nhập từ tiếng Hàn">' : ''}</td>
                        </tr>
                    `;
                }
            } else {
                tbodyHtml = rows
                    .map(
                        (w) => `
                        <tr>
                            <td class="sn-ex-prev-wt-word">${esc(w.source || '—')}</td>
                            <td class="sn-ex-prev-wt-cell"><input type="text" class="sn-ex-prev-wt-input" placeholder="Nhập từ tiếng Hàn"></td>
                        </tr>
                    `
                    )
                    .join('');
            }
            cardInner = `
                ${renderHeading((d.prompt || '').trim(), 'Dịch các từ sau sang tiếng Hàn.')}
                <div class="sn-ex-prev-wt-wrap">
                    <table class="sn-ex-prev-wt-table${isFourCols ? ' is-four-cols' : ''}">
                        <thead>
                            <tr>
                                <th>Từ</th>
                                <th>Nghĩa</th>
                                ${isFourCols ? '<th class="sn-ex-prev-wt-split">Từ</th><th>Nghĩa</th>' : ''}
                            </tr>
                        </thead>
                        <tbody>${tbodyHtml}</tbody>
                    </table>
                </div>
            `;
        } else if (code === '05') {
            const tokens = splitSentence(d.sentence || '', d.separator || 'space');
            const chosen = prevBucket.wordOrder || [];
            const shuffled = [...tokens].reverse();
            cardInner = `
                ${renderHeading((d.prompt || '').trim(), 'Sắp xếp thành câu hoàn chỉnh.')}
                ${(d.content || '').trim() ? `<p class="sn-ex-prev-prompt">${esc((d.content || '').trim())}</p>` : ''}
                <p class="sn-ex-prev-helper-line">Kéo thả từ vào vùng nét đứt để sắp xếp câu</p>
                <div class="sn-ex-prev-dropzone sn-ex-prev-wo-dropzone">
                    ${chosen
                        .map(
                            (idx, pos) =>
                                `<button type="button" class="sn-ex-prev-word-btn is-placed" data-prev-wo-remove="${pos}"${keyAttr}>${FIGMA_GRIP_SVG}<span>${esc(shuffled[idx] || '')}</span></button>`
                        )
                        .join('')}
                </div>
                <div class="sn-ex-prev-word-bank">
                    ${shuffled
                        .map(
                            (tk, idx) => `
                            <button type="button" class="sn-ex-prev-word-btn${chosen.includes(idx) ? ' is-used' : ''}" data-prev-wo-pick="${idx}"${keyAttr}>${FIGMA_GRIP_SVG}<span>${esc(tk)}</span></button>
                        `
                        )
                        .join('')}
                </div>
            `;
        } else if (code === '06' || code === '07') {
            const isImg = code === '07';
            const pairs = (d.pairs || []).filter((p) => (isImg ? p.image : p.left) || p.right);
            const rightOrder = pairs.map((_, idx) => idx).reverse();
            const links = Array.isArray(prevBucket.matchLinks) ? prevBucket.matchLinks : [];
            const activeSide = prevBucket.matchActiveSide || '';
            const activeIdx = Number.isInteger(prevBucket.matchActiveIdx) ? prevBucket.matchActiveIdx : -1;
            const linkedLeftSet = new Set(links.map((l) => l.left));
            const linkedRightSet = new Set(links.map((l) => l.right));
            cardInner = `
                ${renderHeading((d.prompt || '').trim(), isImg ? 'Nối mỗi ảnh với từ tiếng Hàn tương ứng.' : 'Nối mỗi từ tiếng Hàn với nghĩa tương ứng.')}
                <div class="sn-ex-prev-match-grid" data-prev-match-grid${keyAttr} data-prev-match-links="${esc(JSON.stringify(links))}">
                    <div class="sn-ex-prev-match-col">
                        ${pairs
                            .map((p, lIdx) => {
                                const isSel = activeSide === 'left' && activeIdx === lIdx;
                                const isLinked = linkedLeftSet.has(lIdx);
                                return `
                                    <button type="button" class="sn-ex-prev-match-item${isImg ? ' is-image' : ''}${isSel ? ' is-selected' : ''}${isLinked ? ' is-linked' : ''}" data-prev-match-side="left" data-prev-match-idx="${lIdx}"${keyAttr}>
                                        ${
                                            isImg
                                                ? (p.image ? `<img src="${esc(p.image_url || p.image)}" alt="" class="sn-ex-prev-match-img">` : '<span class="sn-ex-helper">Chưa có ảnh</span>')
                                                : `<span class="sn-ex-prev-match-left-text">${esc(p.left || '—')}</span>`
                                        }
                                        <span class="sn-ex-prev-dot"></span>
                                    </button>
                                `;
                            })
                            .join('')}
                    </div>
                    <div class="sn-ex-prev-match-col">
                        ${rightOrder
                            .map((rIdx) => {
                                const p = pairs[rIdx];
                                const isSel = activeSide === 'right' && activeIdx === rIdx;
                                const isLinked = linkedRightSet.has(rIdx);
                                return `
                                    <button type="button" class="sn-ex-prev-match-item${isImg ? ' is-image' : ''}${isSel ? ' is-selected' : ''}${isLinked ? ' is-linked' : ''}" data-prev-match-side="right" data-prev-match-idx="${rIdx}"${keyAttr}>
                                        <span class="sn-ex-prev-dot"></span>
                                        <span class="sn-ex-prev-match-right-text">${esc(p?.right || '—')}</span>
                                    </button>
                                `;
                            })
                            .join('')}
                    </div>
                    <svg class="sn-ex-prev-match-svg" aria-hidden="true"></svg>
                </div>
            `;
        } else if (code === '08') {
            const groups = (d.groups || []).filter((g) => (g.label || '').trim() || (g.words || []).length);
            const allWords = groups.flatMap((g) => g.words || []);
            const placedMap = prevBucket.catPlaced && typeof prevBucket.catPlaced === 'object' ? prevBucket.catPlaced : {};
            const selectedWordIdx = Number.isInteger(prevBucket.catSelectedWord) ? prevBucket.catSelectedWord : -1;
            const bankWords = allWords
                .map((w, idx) => ({ w, idx }))
                .filter(({ idx }) => placedMap[idx] === undefined);
            cardInner = `
                ${renderHeading((d.prompt || '').trim(), 'Phân loại từ vào nhóm phù hợp.')}
                <div class="sn-ex-prev-cat-bank" data-prev-cat-bank${keyAttr}>
                    ${bankWords
                        .map(
                            ({ w, idx }) =>
                                `<button type="button" class="sn-ex-prev-cat-chip${selectedWordIdx === idx ? ' is-selected' : ''}" draggable="true" data-prev-cat-word="${idx}"${keyAttr}>${FIGMA_GRIP_SVG}<span>${esc(w)}</span></button>`
                        )
                        .join('') || (allWords.length === 0 ? '<span class="sn-ex-helper">Chưa có từ nào.</span>' : '')}
                </div>
                <div class="sn-ex-prev-cat-groups">
                    ${groups
                        .map((g, gIdx) => {
                            const itemsInGroup = allWords
                                .map((w, idx) => ({ w, idx }))
                                .filter(({ idx }) => placedMap[idx] === gIdx);
                            return `
                                <div class="sn-ex-prev-cat-bucket${selectedWordIdx >= 0 ? ' is-ready-target' : ''}" data-prev-cat-bucket="${gIdx}"${keyAttr}>
                                    <span class="sn-ex-prev-cat-pill">${esc(g.label || 'Nhóm')}</span>
                                    ${
                                        itemsInGroup.length
                                            ? `<div class="sn-ex-prev-cat-placed">
                                                ${itemsInGroup
                                                    .map(
                                                        ({ w, idx }) =>
                                                            `<button type="button" class="sn-ex-prev-cat-chip" draggable="true" data-prev-cat-return="${idx}"${keyAttr}>${FIGMA_GRIP_SVG}<span>${esc(w)}</span></button>`
                                                    )
                                                    .join('')}
                                               </div>`
                                            : '<span class="sn-ex-prev-cat-hint">Thả từ vào đây</span>'
                                    }
                                </div>
                            `;
                        })
                        .join('')}
                </div>
            `;
        } else if (code === '09') {
            const pairs = (d.pairs || []).filter((p) => (p.word || '').trim() || (p.image || '').trim());
            if (!prevBucket.memDeck || prevBucket.memDeck.length !== pairs.length * 2) {
                const deck = [];
                pairs.forEach((p, idx) => {
                    deck.push({ pairId: idx, kind: 'word', value: p.word || `Từ ${idx + 1}` });
                    deck.push({ pairId: idx, kind: 'image', value: p.image_url || p.image || '', label: p.word || '' });
                });
                prevBucket.memDeck = deck;
                prevBucket.memOpen = [];
                prevBucket.memMatched = [];
            }
            const open = prevBucket.memOpen || [];
            const matched = prevBucket.memMatched || [];
            cardInner = `
                ${renderHeading((d.prompt || '').trim(), 'Lật hai thẻ để ghép từ với ảnh.')}
                <p class="sn-ex-prev-mem-progress">Đã ghép: ${matched.length}/${pairs.length} cặp</p>
                <div class="sn-ex-prev-mem-grid">
                    ${prevBucket.memDeck
                        .map((card, idx) => {
                            const isMatched = matched.includes(card.pairId);
                            const isFlipped = isMatched || open.includes(idx);
                            return `
                                <button type="button" class="sn-ex-prev-mem-card${isFlipped ? ' is-flipped' : ''}${isMatched ? ' is-matched' : ''}" data-prev-mem="${idx}"${keyAttr}>
                                    ${
                                        isFlipped
                                            ? card.kind === 'image' && card.value
                                                ? `<img src="${esc(card.value)}" alt="">`
                                                : `<span class="sn-ex-prev-mem-word">${esc(card.value || 'Ảnh')}</span>`
                                            : `<span class="sn-ex-prev-mem-brand">SUNNY</span>`
                                    }
                                </button>
                            `;
                        })
                        .join('')}
                </div>
            `;
        } else if (code === '10') {
            const pTxt = (d.prompt || '').trim();
            const cTxt = (d.content || '').trim();
            if (asSub) {
                const headingTxt = cTxt || pTxt;
                cardInner = `
                    ${renderHeading(headingTxt)}
                    <textarea class="sn-ex-textarea sn-ex-prev-essay-input" placeholder="Nhập câu trả lời hoặc tải ảnh lên."></textarea>
                `;
            } else {
                cardInner = `
                    ${renderHeading(pTxt)}
                    ${cTxt && cTxt !== pTxt ? `<p class="sn-ex-prev-essay-content">${esc(cTxt)}</p>` : ''}
                    <p class="sn-ex-prev-helper-line">Nhập câu trả lời hoặc tải ảnh bài viết lên.</p>
                    <textarea class="sn-ex-textarea sn-ex-prev-essay-input" placeholder="Nhập câu trả lời của bạn..."></textarea>
                    <div class="sn-ex-prev-upload-box">
                        <p class="sn-ex-prev-upload-title">Kéo ảnh vào đây hoặc chọn từ máy tính</p>
                        <p class="sn-ex-prev-upload-hint">JPG, PNG · Tối đa 10 MB mỗi ảnh</p>
                        <button type="button" class="sn-ex-prev-upload-btn" tabindex="-1">Tải ảnh lên</button>
                    </div>
                `;
            }
        } else if (code === '11') {
            const sentences = (d.sentences || []).filter((s) => (s.prompt || '').trim());
            const pTxt = (d.prompt || '').trim();
            cardInner = `
                ${renderHeading(pTxt, 'Dịch những câu sau sang tiếng Hàn.')}
                <div class="sn-ex-prev-et-list">
                    ${sentences
                        .map(
                            (s, idx) => `
                            <div class="sn-ex-prev-et-item">
                                <label class="sn-ex-prev-et-label">(${idx + 1}) ${esc(s.prompt)}</label>
                                <textarea class="sn-ex-prev-et-input" rows="2" placeholder="Nhập câu tiếng Hàn"></textarea>
                            </div>
                        `
                        )
                        .join('') || '<span class="sn-ex-helper">Chưa có câu cần dịch nào.</span>'}
                </div>
            `;
        } else if (code === '12') {
            const subs = (d.sub_questions || []).filter(hasSubQuestionPreviewContent);
            const recording = d.require_recording === true || d.require_recording === 1 || d.require_recording === '1';
            const pTxt = (d.prompt || '').trim();
            const rTxt = (d.reading_text || '').trim();
            const waveSegs = Array.from({ length: 32 }, (_, idx) => `<span class="sn-ex-prev-record-seg${idx < 14 ? ' is-filled' : ''}"></span>`).join('');
            cardInner = `
                ${renderHeading(pTxt, 'Đọc đoạn văn và trả lời.')}
                ${rTxt ? `<div class="sn-ex-prev-reading-passage">${esc(rTxt)}</div>` : ''}
                ${recording ? `<div class="sn-ex-prev-record-box">
                    <div class="sn-ex-prev-record-head">
                        <strong>Bản ghi của bạn</strong>
                        <span>Chưa có bản ghi</span>
                    </div>
                    <div class="sn-ex-prev-record-wave" aria-hidden="true">${waveSegs}</div>
                    <div class="sn-ex-prev-record-divider" aria-hidden="true"></div>
                    <button type="button" class="sn-ex-prev-record-btn">Ghi âm</button>
                </div>` : ''}
                ${renderSubQuestionsPreviewHtml(subs, String(qNo), previewKey)}
            `;
        } else if (code === '13') {
            const subs = (d.sub_questions || []).filter(hasSubQuestionPreviewContent);
            const maxPlays = Number(d.max_plays ?? 0);
            const playsHint = maxPlays === 0 ? '' : maxPlays === 2 ? ' · Nghe 2 lần' : ` · Tối đa ${maxPlays} lần`;
            const waveBars = FIGMA_AUDIO_WAVE_HEIGHTS.map(
                (h, idx) => `<span class="sn-ex-prev-audio-bar${idx < 14 ? ' is-filled' : ''}" style="height:${h}px"></span>`
            ).join('');
            const audioTitle = (d.audio_name || '').trim() || ((d.tts_text || '').trim() ? 'Bài nghe · Giọng đọc tự động' : 'Track audio');
            const audioSrc = (d.audio_url || '').trim();
            cardInner = `
                ${renderHeading((d.prompt || '').trim(), 'Nghe đoạn hội thoại và trả lời.')}
                <div class="sn-ex-prev-record-box sn-ex-prev-audio-box" data-prev-audio-box${keyAttr}>
                    <div class="sn-ex-prev-record-head">
                        <strong>${esc(audioTitle)}</strong>
                        <span data-prev-audio-time>00:00 / 00:00${esc(playsHint)}</span>
                    </div>
                    <div class="sn-ex-prev-audio-wave" data-prev-audio-wave aria-hidden="true">${waveBars}</div>
                    <div class="sn-ex-prev-audio-track" aria-hidden="true">
                        <span class="sn-ex-prev-audio-fill" data-prev-audio-fill style="width:0%"></span>
                    </div>
                    <div class="sn-ex-prev-audio-controls">
                        <button type="button" class="sn-ex-prev-record-btn" data-prev-audio-toggle${audioSrc ? '' : ' disabled'}>Phát</button>
                    </div>
                    ${audioSrc ? `<audio preload="metadata" src="${esc(audioSrc)}" data-prev-audio-el hidden></audio>` : ''}
                </div>
                ${renderSubQuestionsPreviewHtml(subs, String(qNo), previewKey)}
            `;
        }

        if (asSub) {
            return `<div class="sn-ex-prev-subitem">${cardInner}</div>`;
        }
        return `<div class="sn-ex-prev-card">${cardInner}</div>`;
    };

    const hasSubQuestionPreviewContent = (sq) => {
        if (!sq || typeof sq !== 'object') return false;
        if (String(sq.prompt || '').trim()) return true;
        if (Array.isArray(sq.options) && sq.options.some((o) => String(o || '').trim())) return true;
        const sd = sq.sub_data;
        if (!sd || typeof sd !== 'object') return false;
        if (String(sd.prompt || '').trim() || String(sd.content || '').trim() || String(sd.sentence || '').trim()) return true;
        if (Array.isArray(sd.options) && sd.options.some((o) => String(o || '').trim())) return true;
        if (Array.isArray(sd.words) && sd.words.some((w) => String(w?.source || '').trim() || String(w?.answer || '').trim())) return true;
        if (Array.isArray(sd.pairs) && sd.pairs.some((p) => String(p?.left || p?.word || p?.image || '').trim() || String(p?.right || '').trim())) return true;
        if (Array.isArray(sd.groups) && sd.groups.some((g) => String(g?.label || '').trim() || (Array.isArray(g?.words) && g.words.length > 0))) return true;
        if (Array.isArray(sd.sentences) && sd.sentences.some((s) => String(s?.prompt || '').trim())) return true;
        return false;
    };

    const renderSubQuestionsPreviewHtml = (subs, prefix, parentKey = 'editor') => {
        if (!subs || subs.length === 0) return '';
        const prevSnapshot = {
            figmaCode: state.figmaCode,
            data: state.data,
            questionNumber: state.questionNumber,
        };
        let html = '';
        try {
            html = subs
                .map((sq, idx) => {
                    const tag = `${prefix}${LOWER_LETTERS[idx] || idx + 1}`;
                    const subCode = sq.figma_code || (sq.mode === 'fill' ? '10' : '01');
                    if (sq.sub_data && ['01', '02', '03', '04', '05', '06', '07', '08', '09', 'ox', '10', '11'].includes(subCode)) {
                        state.figmaCode = subCode;
                        state.data = sq.sub_data;
                        state.questionNumber = tag;
                        return renderStudentPreviewHtml(`${parentKey}-sub-${idx}`, { asSubQuestion: true });
                    }
                    const opts = (sq.options || []).map((o) => String(o).trim()).filter(Boolean);
                    return `
                        <div class="sn-ex-prev-subitem">
                            <div class="sn-ex-prev-sub-title"><strong>${esc(tag)}.</strong> ${esc(sq.prompt || '')}</div>
                            ${
                                sq.mode === 'choice' && opts.length
                                    ? `<div class="sn-ex-prev-choices">
                                           ${opts
                                               .map(
                                                   (o, oIdx) => `
                                                   <div class="sn-ex-prev-opt" style="cursor:default;">
                                                       <span class="sn-ex-prev-opt-badge">${LETTERS[oIdx]}</span>
                                                       <span>${esc(o)}</span>
                                                   </div>
                                               `
                                               )
                                               .join('')}
                                       </div>`
                                    : `<textarea class="sn-ex-textarea sn-ex-prev-essay-input" placeholder="Nhập câu trả lời hoặc tải ảnh lên."></textarea>`
                            }
                        </div>
                    `;
                })
                .join('');
        } finally {
            state.figmaCode = prevSnapshot.figmaCode;
            state.data = prevSnapshot.data;
            state.questionNumber = prevSnapshot.questionNumber;
        }
        return `<div class="sn-ex-prev-sublist">${html}</div>`;
    };

    /* ------------------------------------------------------------------
     * Form & Preview Event Binding
     * ------------------------------------------------------------------ */
    const bindEditorFormEvents = () => {
        // Points input
        const pointsEl = bodyEl.querySelector('[data-ex-points]');
        if (pointsEl && !pointsEl.dataset.exBound) {
            pointsEl.dataset.exBound = '1';
            pointsEl.addEventListener('input', (e) => {
                const parsed = Number(String(e.target.value || '').replace(',', '.'));
                if (Number.isFinite(parsed) && parsed > 0) {
                    state.points = roundPointsValue(parsed);
                    scheduleAutosave(700);
                }
            });
        }

        // Composite parent fields (Dạng 12 & 13)
        bodyEl.querySelectorAll('[data-parent-field]').forEach((el) => {
            el.addEventListener('input', () => {
                const key = el.dataset.parentField;
                state.data[key] = el.value;
                clearEditorFieldError(el, key);
                scheduleAutosave(700);
            });
        });
        bodyEl.querySelectorAll('[data-parent-num]').forEach((el) => {
            const syncNum = () => {
                state.data[el.dataset.parentNum] = Number(el.value);
                refreshAutoPointsBar();
                scheduleAutosave(600);
            };
            el.addEventListener('change', syncNum);
            el.addEventListener('input', syncNum);
        });
        bodyEl.querySelectorAll('[data-parent-bool]').forEach((el) => {
            el.addEventListener('change', () => {
                const activeSq = (state.activeSubIdx !== null) ? state.data?.sub_questions?.[state.activeSubIdx] : null;
                if (activeSq) syncSubFromSubData(activeSq);
                state.data[el.dataset.parentBool] = el.checked;
                scheduleAutosave(350);
                renderEditorStage();
            });
        });

        const activeSub = (['12', '13'].includes(state.figmaCode) && state.activeSubStage === 'editor' && state.activeSubIdx !== null)
            ? (state.data?.sub_questions?.[state.activeSubIdx] || null)
            : null;
        const formRoot = activeSub ? (bodyEl.querySelector('.sn-ex-subq-editor-body') || bodyEl) : bodyEl;
        const formData = activeSub ? ensureSubData(activeSub) : state.data;
        const formCode = activeSub ? (activeSub.figma_code || '01') : state.figmaCode;
        const onFormMutate = (delayMs = 700) => {
            if (activeSub) {
                syncSubFromSubData(activeSub);
                const subStatusEl = bodyEl.querySelector('[data-sub-editor-status]');
                if (subStatusEl) {
                    const ready = isSubQuestionReady(activeSub);
                    subStatusEl.classList.toggle('is-ready', ready);
                    subStatusEl.textContent = ready ? 'Đủ thông tin · có thể lưu' : 'Còn thiếu thông tin bắt buộc';
                }
            }
            scheduleAutosave(delayMs);
        };

        // Generic scalar fields
        formRoot.querySelectorAll('[data-field]').forEach((el) => {
            el.addEventListener('input', () => {
                const key = el.dataset.field;
                formData[key] = el.value;
                clearEditorFieldError(el, key, formRoot);

                if (el.hasAttribute('data-blanks-prompt')) {
                    const detected = parseBlanksFromPrompt(el.value);
                    const prev = Array.isArray(formData.blanks) ? formData.blanks : [];
                    formData.blanks = detected.map((b, i) => ({
                        answer: b.answer || prev[i]?.answer || '',
                        alternative: prev[i]?.alternative || '',
                    }));
                    const box = formRoot.querySelector('#snExBlanksDetected');
                    if (box) {
                        box.innerHTML = renderDetectedBlanksHtml(formData.blanks);
                        bindBlankRowInputs(formRoot, formData, onFormMutate);
                    }
                }

                if (el.hasAttribute('data-wo-sentence')) {
                    const tokens = splitSentence(el.value, formData.separator || 'space');
                    formData.tokens = tokens;
                    const box = formRoot.querySelector('#snExWoTokens');
                    if (box) box.innerHTML = renderWordOrderTokensHtml(tokens);
                }

                onFormMutate();
            });
        });

        formRoot.querySelectorAll('[data-field-num]').forEach((el) => {
            el.addEventListener('change', () => {
                formData[el.dataset.fieldNum] = Number(el.value);
                refreshAutoPointsBar();
                onFormMutate();
            });
        });
        formRoot.querySelectorAll('[data-field-boolean]').forEach((el) => {
            el.addEventListener('change', () => {
                formData[el.dataset.fieldBoolean] = el.checked;
                onFormMutate();
                renderEditorStage();
            });
        });

        // Dạng 01/02 options
        formRoot.querySelectorAll('[data-opt-input]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.optInput);
                formData.options[idx] = el.value;
                const filledOptions = formData.options.filter((option) => String(option || '').trim()).length;
                if (filledOptions >= 2) {
                    clearEditorFieldError(el, 'options', formRoot);
                }
                if (String(el.value || '').trim()) {
                    const isSelectedSingle = formCode === '01' && Number(formData.correct_index) === idx;
                    const isSelectedMulti = formCode === '02' && Array.isArray(formData.correct_indices) && formData.correct_indices.map(Number).includes(idx);
                    if (isSelectedSingle || isSelectedMulti) {
                        clearEditorErrorKeys(['correct'], formRoot);
                    }
                }
                if (!state.errors.options && !state.errors.correct) {
                    formRoot.querySelectorAll('.sn-ex-opt-row.is-error').forEach((row) => row.classList.remove('is-error'));
                }
                onFormMutate();
            });
            el.addEventListener('paste', (e) => {
                const raw = (e.clipboardData || window.clipboardData)?.getData('text') || '';
                const parsed = parsePastedChoiceOptions(raw);
                if (!parsed || parsed.length < 2) return;
                e.preventDefault();
                const startIdx = Number(el.dataset.optInput) || 0;
                if (!Array.isArray(formData.options)) formData.options = ['', '', '', ''];
                const targetCount = Math.min(8, Math.max(formData.options.length, startIdx + parsed.length));
                while (formData.options.length < targetCount) formData.options.push('');
                let lastFilledIdx = startIdx;
                parsed.forEach((optText, offset) => {
                    const slot = startIdx + offset;
                    if (slot < 8) {
                        formData.options[slot] = optText;
                        lastFilledIdx = slot;
                    }
                });
                const filledOptions = formData.options.filter((option) => String(option || '').trim()).length;
                if (filledOptions >= 2) delete state.errors.options;
                onFormMutate(350);
                renderEditorStage();
                const focusScope = activeSub ? (bodyEl.querySelector('.sn-ex-subq-editor-body') || bodyEl) : bodyEl;
                focusScope.querySelector(`[data-opt-input="${lastFilledIdx}"]`)?.focus();
            });
        });
        formRoot.querySelectorAll('[data-opt-select]').forEach((btn) => {
            btn.addEventListener('click', () => {
                formData.correct_index = Number(btn.dataset.optSelect);
                delete state.errors.correct;
                onFormMutate(350);
                renderEditorStage();
            });
        });
        formRoot.querySelectorAll('[data-opt-toggle]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.optToggle);
                const list = new Set((formData.correct_indices || []).map(Number));
                if (list.has(idx)) list.delete(idx);
                else list.add(idx);
                formData.correct_indices = Array.from(list).sort((a, b) => a - b);
                delete state.errors.correct;
                onFormMutate(350);
                renderEditorStage();
            });
        });
        formRoot.querySelectorAll('[data-opt-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.optDel);
                formData.options.splice(idx, 1);
                if (formCode === '01') {
                    if (formData.correct_index === idx) formData.correct_index = null;
                    else if (formData.correct_index > idx) formData.correct_index--;
                } else {
                    formData.correct_indices = (formData.correct_indices || [])
                        .filter((i) => i !== idx)
                        .map((i) => (i > idx ? i - 1 : i));
                }
                onFormMutate(350);
                renderEditorStage();
            });
        });
        formRoot.querySelector('[data-opt-add]')?.addEventListener('click', () => {
            if ((formData.options || []).length < 8) {
                formData.options.push('');
                if (activeSub) syncSubFromSubData(activeSub);
                renderEditorStage();
            }
        });

        const applyMultiLineRowPaste = ({
            event,
            startIdx,
            list,
            createEmptyRow,
            primaryField,
            secondaryField = null,
            focusAttr,
            clearErrorPrefixes = [],
            maxRows = 50,
            stripPrefix = true,
        }) => {
            const raw = (event.clipboardData || window.clipboardData)?.getData('text') || '';
            const parsed = parsePastedMultiLineRows(raw, {
                allowPairs: Boolean(secondaryField),
                stripPrefix,
            });
            if (!parsed || !parsed.rows.length) return false;

            event.preventDefault();
            const targetCount = Math.min(maxRows, Math.max(list.length, startIdx + parsed.rows.length));
            while (list.length < targetCount) list.push(createEmptyRow());

            let lastFilledIdx = startIdx;
            parsed.rows.forEach((row, offset) => {
                const slot = startIdx + offset;
                if (slot >= maxRows) return;
                if (!list[slot]) list[slot] = createEmptyRow();
                if (row.primary !== '') {
                    list[slot][primaryField] = row.primary;
                }
                if (secondaryField && row.secondary !== null && row.secondary !== '') {
                    list[slot][secondaryField] = row.secondary;
                }
                clearErrorPrefixes.forEach((prefix) => {
                    delete state.errors[`${prefix}${slot}`];
                });
                lastFilledIdx = slot;
            });

            clearErrorPrefixes.forEach((prefix) => {
                if (!prefix.endsWith('_')) delete state.errors[prefix];
            });

            onFormMutate(350);
            renderEditorStage();
            const focusScope = activeSub ? (bodyEl.querySelector('.sn-ex-subq-editor-body') || bodyEl) : bodyEl;
            focusScope.querySelector(`[${focusAttr}="${lastFilledIdx}"]`)?.focus();
            return true;
        };

        // Dạng 03 blanks inputs
        bindBlankRowInputs(formRoot, formData, onFormMutate);

        // Dạng 04 Dịch từ
        formRoot.querySelectorAll('[data-wt-source]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.wtSource);
                formData.words[idx].source = el.value;
                if (String(el.value || '').trim()) {
                    clearEditorFieldError(el, `word_source_${idx}`, formRoot);
                    clearEditorErrorKeys(['words'], formRoot);
                }
                onFormMutate();
            });
            el.addEventListener('paste', (e) => {
                if (!Array.isArray(formData.words)) formData.words = [];
                applyMultiLineRowPaste({
                    event: e,
                    startIdx: Number(el.dataset.wtSource) || 0,
                    list: formData.words,
                    createEmptyRow: () => ({ source: '', answer: '' }),
                    primaryField: 'source',
                    secondaryField: 'answer',
                    focusAttr: 'data-wt-source',
                    clearErrorPrefixes: ['words', 'word_source_', 'word_answer_'],
                });
            });
        });
        formRoot.querySelectorAll('[data-wt-answer]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.wtAnswer);
                formData.words[idx].answer = el.value;
                if (String(el.value || '').trim()) {
                    clearEditorFieldError(el, `word_answer_${idx}`, formRoot);
                    clearEditorErrorKeys(['words'], formRoot);
                }
                onFormMutate();
            });
            el.addEventListener('paste', (e) => {
                if (!Array.isArray(formData.words)) formData.words = [];
                applyMultiLineRowPaste({
                    event: e,
                    startIdx: Number(el.dataset.wtAnswer) || 0,
                    list: formData.words,
                    createEmptyRow: () => ({ source: '', answer: '' }),
                    primaryField: 'answer',
                    focusAttr: 'data-wt-answer',
                    clearErrorPrefixes: ['words', 'word_answer_'],
                });
            });
        });
        formRoot.querySelectorAll('[data-wt-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                formData.words.splice(Number(btn.dataset.wtDel), 1);
                onFormMutate(350);
                renderEditorStage();
            });
        });
        formRoot.querySelector('[data-wt-add]')?.addEventListener('click', () => {
            formData.words.push({ source: '', answer: '' });
            if (activeSub) syncSubFromSubData(activeSub);
            renderEditorStage();
        });

        // Dạng 05 Word Order separator
        formRoot.querySelector('[data-wo-sep]')?.addEventListener('change', (e) => {
            formData.separator = e.target.value;
            const tokens = splitSentence(formData.sentence || '', formData.separator);
            formData.tokens = tokens;
            const box = formRoot.querySelector('#snExWoTokens');
            if (box) box.innerHTML = renderWordOrderTokensHtml(tokens);
            if (tokens.length >= 2) {
                clearEditorFieldError(formRoot.querySelector('[data-wo-sentence]'), 'sentence', formRoot);
            }
            onFormMutate();
        });

        // Dạng 06 Nối từ - từ
        formRoot.querySelectorAll('[data-wl-left]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.wlLeft);
                formData.pairs[idx].left = el.value;
                if (String(el.value || '').trim()) {
                    clearEditorFieldError(el, `pair_left_${idx}`, formRoot);
                    clearEditorErrorKeys(['pairs'], formRoot);
                }
                onFormMutate();
            });
            el.addEventListener('paste', (e) => {
                if (!Array.isArray(formData.pairs)) formData.pairs = [];
                applyMultiLineRowPaste({
                    event: e,
                    startIdx: Number(el.dataset.wlLeft) || 0,
                    list: formData.pairs,
                    createEmptyRow: () => ({ left: '', right: '' }),
                    primaryField: 'left',
                    secondaryField: 'right',
                    focusAttr: 'data-wl-left',
                    clearErrorPrefixes: ['pairs', 'pair_left_', 'pair_right_'],
                });
            });
        });
        formRoot.querySelectorAll('[data-wl-right]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.wlRight);
                formData.pairs[idx].right = el.value;
                if (String(el.value || '').trim()) {
                    clearEditorFieldError(el, `pair_right_${idx}`, formRoot);
                    clearEditorErrorKeys(['pairs'], formRoot);
                }
                onFormMutate();
            });
            el.addEventListener('paste', (e) => {
                if (!Array.isArray(formData.pairs)) formData.pairs = [];
                applyMultiLineRowPaste({
                    event: e,
                    startIdx: Number(el.dataset.wlRight) || 0,
                    list: formData.pairs,
                    createEmptyRow: () => ({ left: '', right: '' }),
                    primaryField: 'right',
                    focusAttr: 'data-wl-right',
                    clearErrorPrefixes: ['pairs', 'pair_right_'],
                });
            });
        });
        formRoot.querySelectorAll('[data-wl-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                formData.pairs.splice(Number(btn.dataset.wlDel), 1);
                onFormMutate(350);
                renderEditorStage();
            });
        });
        formRoot.querySelector('[data-wl-add]')?.addEventListener('click', () => {
            formData.pairs.push({ left: '', right: '' });
            if (activeSub) syncSubFromSubData(activeSub);
            renderEditorStage();
        });

        // Dạng 07 Nối ảnh - từ
        formRoot.querySelectorAll('[data-il-right]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.ilRight);
                formData.pairs[idx].right = el.value;
                if (String(el.value || '').trim()) {
                    clearEditorFieldError(el, `pair_right_${idx}`, formRoot);
                    clearEditorErrorKeys(['pairs'], formRoot);
                }
                onFormMutate();
            });
            el.addEventListener('paste', (e) => {
                if (!Array.isArray(formData.pairs)) formData.pairs = [];
                applyMultiLineRowPaste({
                    event: e,
                    startIdx: Number(el.dataset.ilRight) || 0,
                    list: formData.pairs,
                    createEmptyRow: () => ({ image: '', image_url: '', image_name: '', right: '' }),
                    primaryField: 'right',
                    focusAttr: 'data-il-right',
                    clearErrorPrefixes: ['pairs', 'pair_right_'],
                });
            });
        });
        formRoot.querySelectorAll('[data-il-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                formData.pairs.splice(Number(btn.dataset.ilDel), 1);
                onFormMutate(350);
                renderEditorStage();
            });
        });
        formRoot.querySelector('[data-il-add]')?.addEventListener('click', () => {
            formData.pairs.push({ image: '', image_url: '', image_name: '', right: '' });
            if (activeSub) syncSubFromSubData(activeSub);
            renderEditorStage();
        });

        // Dạng 08 Phân loại từ
        formRoot.querySelectorAll('[data-cat-label]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.catLabel);
                formData.groups[idx].label = el.value;
                if (String(el.value || '').trim()) {
                    clearEditorFieldError(el, `group_label_${idx}`, formRoot);
                    clearEditorErrorKeys(['groups'], formRoot);
                }
                onFormMutate();
            });
            el.addEventListener('paste', (e) => {
                if (!Array.isArray(formData.groups)) formData.groups = [];
                applyMultiLineRowPaste({
                    event: e,
                    startIdx: Number(el.dataset.catLabel) || 0,
                    list: formData.groups,
                    createEmptyRow: () => ({ label: '', words: [] }),
                    primaryField: 'label',
                    focusAttr: 'data-cat-label',
                    clearErrorPrefixes: ['groups', 'group_label_'],
                });
            });
        });
        formRoot.querySelectorAll('[data-cat-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                formData.groups.splice(Number(btn.dataset.catDel), 1);
                state.catAddingGroupIdx = null;
                onFormMutate(350);
                renderEditorStage();
            });
        });
        formRoot.querySelector('[data-cat-add]')?.addEventListener('click', () => {
            formData.groups.push({ label: '', words: [] });
            if (activeSub) syncSubFromSubData(activeSub);
            renderEditorStage();
        });
        formRoot.querySelectorAll('[data-cat-word-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const [gIdx, wIdx] = btn.dataset.catWordDel.split(':').map(Number);
                formData.groups[gIdx].words.splice(wIdx, 1);
                onFormMutate(350);
                renderEditorStage();
            });
        });
        formRoot.querySelectorAll('[data-cat-word-open]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.catAddingGroupIdx = Number(btn.dataset.catWordOpen);
                renderEditorStage();
                bodyEl.querySelector(`[data-cat-word-input="${state.catAddingGroupIdx}"]`)?.focus();
            });
        });

        const commitCatWord = (gIdx) => {
            const input = formRoot.querySelector(`[data-cat-word-input="${gIdx}"]`);
            const val = (input?.value || '').trim();
            if (!val) {
                state.catAddingGroupIdx = null;
                renderEditorStage();
                return;
            }
            const norm = val.toLowerCase();
            const existsElsewhere = formData.groups.some((g) =>
                (g.words || []).some((w) => String(w).trim().toLowerCase() === norm)
            );
            if (existsElsewhere) {
                showToast('error', `Từ "${val}" đã có trong danh sách. Mỗi từ chỉ thuộc một nhóm.`);
                input?.select();
                return;
            }
            formData.groups[gIdx].words.push(val);
            delete state.errors[`group_words_${gIdx}`];
            delete state.errors.groups;
            state.catAddingGroupIdx = gIdx;
            onFormMutate(350);
            renderEditorStage();
            bodyEl.querySelector(`[data-cat-word-input="${gIdx}"]`)?.focus();
        };

        formRoot.querySelectorAll('[data-cat-word-confirm]').forEach((btn) => {
            btn.addEventListener('click', () => commitCatWord(Number(btn.dataset.catWordConfirm)));
        });
        formRoot.querySelectorAll('[data-cat-word-input]').forEach((inp) => {
            inp.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    commitCatWord(Number(inp.dataset.catWordInput));
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    state.catAddingGroupIdx = null;
                    renderEditorStage();
                }
            });
            inp.addEventListener('paste', (e) => {
                const raw = (e.clipboardData || window.clipboardData)?.getData('text') || '';
                const parsed = parsePastedMultiLineRows(raw, { allowPairs: false, stripPrefix: true });
                if (!parsed || parsed.rows.length < 2) return;
                e.preventDefault();
                const gIdx = Number(inp.dataset.catWordInput);
                const existingNorms = new Set(
                    formData.groups.flatMap((g) => (g.words || []).map((w) => String(w).trim().toLowerCase()))
                );
                let added = 0;
                parsed.rows.forEach(({ primary }) => {
                    const norm = primary.toLowerCase();
                    if (!primary || existingNorms.has(norm)) return;
                    formData.groups[gIdx].words.push(primary);
                    existingNorms.add(norm);
                    added += 1;
                });
                if (added > 0) {
                    delete state.errors[`group_words_${gIdx}`];
                    delete state.errors.groups;
                    state.catAddingGroupIdx = gIdx;
                    onFormMutate(350);
                    renderEditorStage();
                    bodyEl.querySelector(`[data-cat-word-input="${gIdx}"]`)?.focus();
                }
            });
        });

        // Dạng 09 Lật thẻ ghép từ - ảnh
        formRoot.querySelectorAll('[data-mem-word]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.memWord);
                formData.pairs[idx].word = el.value;
                if (String(el.value || '').trim()) {
                    clearEditorFieldError(el, `pair_word_${idx}`, formRoot);
                    clearEditorErrorKeys(['pairs'], formRoot);
                }
                onFormMutate();
            });
            el.addEventListener('paste', (e) => {
                if (!Array.isArray(formData.pairs)) formData.pairs = [];
                applyMultiLineRowPaste({
                    event: e,
                    startIdx: Number(el.dataset.memWord) || 0,
                    list: formData.pairs,
                    createEmptyRow: () => ({ word: '', image: '', image_url: '', image_name: '' }),
                    primaryField: 'word',
                    focusAttr: 'data-mem-word',
                    clearErrorPrefixes: ['pairs', 'pair_word_'],
                });
            });
        });
        formRoot.querySelectorAll('[data-mem-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                formData.pairs.splice(Number(btn.dataset.memDel), 1);
                onFormMutate(350);
                renderEditorStage();
            });
        });
        formRoot.querySelector('[data-mem-add]')?.addEventListener('click', () => {
            formData.pairs.push({ word: '', image: '', image_url: '', image_name: '' });
            if (activeSub) syncSubFromSubData(activeSub);
            renderEditorStage();
        });

        // Shared AJAX Image Upload for Dạng 07 & Dạng 09
        formRoot.querySelectorAll('[data-img-trigger]').forEach((btn) => {
            btn.addEventListener('click', () => {
                formRoot.querySelector(`[data-img-file="${btn.dataset.imgTrigger}"]`)?.click();
            });
        });
        formRoot.querySelectorAll('[data-img-file]').forEach((input) => {
            input.addEventListener('change', async () => {
                const file = input.files?.[0];
                if (!file) return;
                const [, idxStr] = input.dataset.imgFile.split(':');
                const idx = Number(idxStr);
                const fd = new FormData();
                fd.append('image', file);
                try {
                    const url = buildUrl(cfg.endpoints.uploadImage, { scope: state.scope, target: state.targetId });
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': cfg.csrf, Accept: 'application/json' },
                        body: fd,
                    });
                    const json = await res.json();
                    if (!res.ok || !json.ok) {
                        showToast('error', json.message || 'Không tải được ảnh lên.');
                        return;
                    }
                    formData.pairs[idx].image = json.path;
                    formData.pairs[idx].image_url = json.url;
                    formData.pairs[idx].image_name = json.name;
                    delete state.errors[`pair_image_${idx}`];
                    delete state.errors.pairs;
                    onFormMutate(350);
                    renderEditorStage();
                } catch {
                    showToast('error', 'Lỗi kết nối khi tải ảnh lên.');
                }
            });
        });

        // Dạng 11 Tự luận · Dịch nhiều câu
        formRoot.querySelectorAll('[data-sent-prompt]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.sentPrompt);
                formData.sentences[idx].prompt = el.value;
                if (String(el.value || '').trim()) {
                    clearEditorFieldError(el, `sentence_${idx}`, formRoot);
                    clearEditorErrorKeys(['sentences'], formRoot);
                    if (idx !== 0 && state.errors?.sentence_0 === 'Nhập nội dung câu cần dịch.') {
                        clearEditorFieldError(formRoot.querySelector('[data-sent-prompt="0"]'), 'sentence_0', formRoot);
                    }
                }
                onFormMutate();
            });
            el.addEventListener('paste', (e) => {
                if (!Array.isArray(formData.sentences)) formData.sentences = [];
                applyMultiLineRowPaste({
                    event: e,
                    startIdx: Number(el.dataset.sentPrompt) || 0,
                    list: formData.sentences,
                    createEmptyRow: () => ({ prompt: '', reference: '', points: null }),
                    primaryField: 'prompt',
                    secondaryField: 'reference',
                    focusAttr: 'data-sent-prompt',
                    clearErrorPrefixes: ['sentences', 'sentence_'],
                });
            });
        });
        formRoot.querySelectorAll('[data-sent-ref]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.sentRef);
                formData.sentences[idx].reference = el.value;
                if (!String(el.value || '').trim() && !String(formData.sentences[idx].prompt || '').trim()) {
                    clearEditorFieldError(formRoot.querySelector(`[data-sent-prompt="${idx}"]`), `sentence_${idx}`, formRoot);
                }
                onFormMutate();
            });
            el.addEventListener('paste', (e) => {
                if (!Array.isArray(formData.sentences)) formData.sentences = [];
                applyMultiLineRowPaste({
                    event: e,
                    startIdx: Number(el.dataset.sentRef) || 0,
                    list: formData.sentences,
                    createEmptyRow: () => ({ prompt: '', reference: '', points: null }),
                    primaryField: 'reference',
                    focusAttr: 'data-sent-ref',
                    clearErrorPrefixes: ['sentences'],
                });
            });
        });
        formRoot.querySelectorAll('[data-sent-points]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.sentPoints);
                const raw = String(el.value || '').trim();
                formData.sentences[idx].points = raw === '' ? null : Number(raw);
                refreshAutoPointsBar();
                onFormMutate();
            });
        });
        formRoot.querySelectorAll('[data-sent-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                formData.sentences.splice(Number(btn.dataset.sentDel), 1);
                onFormMutate(350);
                renderEditorStage();
            });
        });
        formRoot.querySelector('[data-sent-add]')?.addEventListener('click', () => {
            formData.sentences.push({ prompt: '', reference: '', points: null });
            if (activeSub) syncSubFromSubData(activeSub);
            renderEditorStage();
        });

        // Dạng 12 & 13 Sub-questions + Audio Upload
        bodyEl.querySelector('[data-audio-trigger]')?.addEventListener('click', () => {
            bodyEl.querySelector('[data-audio-file]')?.click();
        });
        bodyEl.querySelector('[data-audio-file]')?.addEventListener('change', async (e) => {
            const file = e.target.files?.[0];
            if (!file) return;
            const fd = new FormData();
            fd.append('audio', file);
            try {
                const url = buildUrl(cfg.endpoints.uploadAudio, { scope: state.scope, target: state.targetId });
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': cfg.csrf, Accept: 'application/json' },
                    body: fd,
                });
                const json = await res.json();
                if (!res.ok || !json.ok) {
                    showToast('error', json.message || 'Không tải được tệp nghe.');
                    return;
                }
                state.data.audio = json.path;
                state.data.audio_url = json.url;
                state.data.audio_name = json.name;
                delete state.errors.audio;
                showToast('success', 'Đã tải tệp nghe lên.');
                scheduleAutosave(350);
                renderEditorStage();
            } catch {
                showToast('error', 'Lỗi kết nối khi tải tệp nghe.');
            }
        });

        bodyEl.querySelector('[data-sub-add]')?.addEventListener('click', () => {
            if (!Array.isArray(state.data.sub_questions)) state.data.sub_questions = [];
            delete state.errors.sub_questions;
            state.activeSubIdx = state.data.sub_questions.length;
            state.activeSubStage = 'picker';
            state.activeSubBackup = null;
            renderEditorStage();
        });
        bodyEl.querySelectorAll('[data-sub-pick-code]').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (!Array.isArray(state.data.sub_questions)) state.data.sub_questions = [];
                const pickedCode = btn.dataset.subPickCode || '01';
                const pickedMode = ['10', '11'].includes(pickedCode) ? 'fill' : 'choice';
                const freshSubData = defaultDataForType(pickedCode);
                const idx = state.activeSubIdx !== null ? state.activeSubIdx : state.data.sub_questions.length;
                if (idx >= state.data.sub_questions.length) {
                    const newSub = {
                        prompt: '',
                        mode: pickedMode,
                        figma_code: pickedCode,
                        sub_data: freshSubData,
                        options: pickedCode === '01' ? ['', '', '', ''] : [],
                        correct_index: null,
                        reference: '',
                        points: 5,
                    };
                    syncSubFromSubData(newSub);
                    state.data.sub_questions.push(newSub);
                    state.activeSubIdx = state.data.sub_questions.length - 1;
                    state.activeSubBackup = null;
                } else {
                    const existing = state.data.sub_questions[idx];
                    const keptPrompt = String(existing.sub_data?.prompt || existing.prompt || '').trim();
                    const keptContent = String(existing.sub_data?.content || existing.prompt || '').trim();
                    existing.figma_code = pickedCode;
                    existing.mode = pickedMode;
                    existing.sub_data = freshSubData;
                    if (keptPrompt && 'prompt' in existing.sub_data) existing.sub_data.prompt = keptPrompt;
                    if (keptContent && 'content' in existing.sub_data) existing.sub_data.content = keptContent;
                    syncSubFromSubData(existing);
                    state.activeSubIdx = idx;
                }
                state.activeSubStage = 'editor';
                refreshAutoPointsBar();
                renderEditorStage();
            });
        });
        bodyEl.querySelectorAll('[data-sub-edit]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.subEdit);
                if (!state.data.sub_questions?.[idx]) return;
                state.activeSubIdx = idx;
                state.activeSubStage = 'editor';
                state.activeSubBackup = cloneObj(state.data.sub_questions[idx]);
                renderEditorStage();
            });
        });
        bodyEl.querySelectorAll('[data-sub-convert]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.subConvert);
                if (!state.data.sub_questions?.[idx]) return;
                if (state.activeSubIdx !== idx) {
                    state.activeSubBackup = cloneObj(state.data.sub_questions[idx]);
                }
                state.activeSubIdx = idx;
                state.activeSubStage = 'picker';
                renderEditorStage();
            });
        });
        bodyEl.querySelectorAll('[data-sub-cancel]').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (state.activeSubIdx !== null && state.activeSubIdx < (state.data.sub_questions || []).length) {
                    if (state.activeSubBackup) {
                        state.data.sub_questions[state.activeSubIdx] = state.activeSubBackup;
                    } else {
                        state.data.sub_questions.splice(state.activeSubIdx, 1);
                    }
                }
                state.activeSubIdx = null;
                state.activeSubStage = null;
                state.activeSubBackup = null;
                refreshAutoPointsBar();
                scheduleAutosave(350);
                renderEditorStage();
            });
        });
        bodyEl.querySelectorAll('[data-sub-save]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.subSave);
                const sq = state.data.sub_questions?.[idx];
                if (!sq) return;
                syncSubFromSubData(sq);
                const subCode = sq.figma_code || (sq.mode === 'fill' ? '10' : '01');
                const check = validateCurrent(subCode, ensureSubData(sq), true);
                if (!check.valid) {
                    state.errors = check.errors;
                    showToast('error', check.toast || 'Vui lòng điền đủ thông tin cho câu hỏi nhỏ.');
                    renderEditorStage();
                    focusFirstValidationError(bodyEl.querySelector('.sn-ex-subq-editor-body') || bodyEl);
                    return;
                }
                state.activeSubIdx = null;
                state.activeSubStage = null;
                state.activeSubBackup = null;
                refreshAutoPointsBar();
                scheduleAutosave(350);
                renderEditorStage();
            });
        });
        bodyEl.querySelectorAll('[data-sub-opt-add]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.subOptAdd);
                const sq = state.data.sub_questions?.[idx];
                if (!sq) return;
                if (!Array.isArray(sq.options)) sq.options = ['', '', '', ''];
                if (sq.options.length < 8) {
                    sq.options.push('');
                    renderEditorStage();
                }
            });
        });
        bodyEl.querySelectorAll('[data-sub-opt-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const [idx, oIdx] = btn.dataset.subOptDel.split(':').map(Number);
                const sq = state.data.sub_questions?.[idx];
                if (!sq || !Array.isArray(sq.options) || sq.options.length <= 2) return;
                sq.options.splice(oIdx, 1);
                if (sq.correct_index === oIdx) sq.correct_index = null;
                else if (sq.correct_index !== null && sq.correct_index > oIdx) sq.correct_index -= 1;
                scheduleAutosave(350);
                renderEditorStage();
            });
        });
        bodyEl.querySelectorAll('[data-sub-del]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const delIdx = Number(btn.dataset.subDel);
                state.data.sub_questions.splice(delIdx, 1);
                if (state.activeSubIdx === delIdx) {
                    state.activeSubIdx = null;
                    state.activeSubStage = null;
                    state.activeSubBackup = null;
                } else if (state.activeSubIdx !== null && state.activeSubIdx > delIdx) {
                    state.activeSubIdx -= 1;
                }
                refreshAutoPointsBar();
                scheduleAutosave(350);
                renderEditorStage();
            });
        });
        bodyEl.querySelectorAll('[data-sub-prompt]').forEach((el) => {
            el.addEventListener('input', () => {
                state.data.sub_questions[Number(el.dataset.subPrompt)].prompt = el.value;
                scheduleAutosave(700);
            });
        });
        bodyEl.querySelectorAll('[data-sub-mode]').forEach((sel) => {
            sel.addEventListener('change', () => {
                const idx = Number(sel.dataset.subMode);
                state.data.sub_questions[idx].mode = sel.value;
                if (sel.value === 'choice' && (!state.data.sub_questions[idx].options || state.data.sub_questions[idx].options.length < 4)) {
                    state.data.sub_questions[idx].options = ['', '', '', ''];
                }
                if (sel.value === 'choice') {
                    state.data.sub_questions[idx].correct_index = null;
                }
                scheduleAutosave(350);
                renderEditorStage();
            });
        });
        bodyEl.querySelectorAll('[data-sub-opt-select]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const [idx, oIdx] = btn.dataset.subOptSelect.split(':').map(Number);
                state.data.sub_questions[idx].correct_index = oIdx;
                scheduleAutosave(350);
                renderEditorStage();
            });
        });
        bodyEl.querySelectorAll('[data-sub-opt-input]').forEach((el) => {
            el.addEventListener('input', () => {
                const [idx, oIdx] = el.dataset.subOptInput.split(':').map(Number);
                if (!Array.isArray(state.data.sub_questions[idx].options)) {
                    state.data.sub_questions[idx].options = ['', '', '', ''];
                }
                state.data.sub_questions[idx].options[oIdx] = el.value;
                scheduleAutosave(700);
            });
            el.addEventListener('paste', (e) => {
                const raw = (e.clipboardData || window.clipboardData)?.getData('text') || '';
                const parsed = parsePastedChoiceOptions(raw);
                if (!parsed || parsed.length < 2) return;
                e.preventDefault();
                const [idx, startOIdx] = el.dataset.subOptInput.split(':').map(Number);
                const sq = state.data.sub_questions?.[idx];
                if (!sq) return;
                if (!Array.isArray(sq.options)) sq.options = ['', '', '', ''];
                const targetCount = Math.min(8, Math.max(sq.options.length, startOIdx + parsed.length));
                while (sq.options.length < targetCount) sq.options.push('');
                let lastFilled = startOIdx;
                parsed.forEach((optText, offset) => {
                    const slot = startOIdx + offset;
                    if (slot < 8) {
                        sq.options[slot] = optText;
                        lastFilled = slot;
                    }
                });
                scheduleAutosave(350);
                renderEditorStage();
                bodyEl.querySelector(`[data-sub-opt-input="${idx}:${lastFilled}"]`)?.focus();
            });
        });
        bodyEl.querySelectorAll('[data-sub-ref]').forEach((el) => {
            el.addEventListener('input', () => {
                state.data.sub_questions[Number(el.dataset.subRef)].reference = el.value;
                scheduleAutosave(700);
            });
        });
        bodyEl.querySelectorAll('[data-sub-points]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.subPoints);
                const raw = String(el.value || '').trim();
                state.data.sub_questions[idx].points = raw === '' ? null : Number(raw);
                refreshAutoPointsBar();
                scheduleAutosave(700);
            });
        });

        // Drag-and-drop reorder for composite sub-questions (Type 12 & 13)
        const subRows = bodyEl.querySelectorAll('.sn-ex-subq-row[draggable="true"]');
        if (subRows.length > 1 && Array.isArray(state.data?.sub_questions)) {
            let draggedSubIdx = null;
            subRows.forEach((row) => {
                row.addEventListener('dragstart', () => {
                    draggedSubIdx = Number(row.dataset.subIdx);
                    row.classList.add('is-dragging');
                });
                row.addEventListener('dragend', () => {
                    draggedSubIdx = null;
                    row.classList.remove('is-dragging');
                    bodyEl.querySelectorAll('.sn-ex-subq-row.is-over').forEach((r) => r.classList.remove('is-over'));
                });
                row.addEventListener('dragover', (ev) => {
                    ev.preventDefault();
                    if (draggedSubIdx !== null && Number(row.dataset.subIdx) !== draggedSubIdx) {
                        row.classList.add('is-over');
                    }
                });
                row.addEventListener('dragleave', () => row.classList.remove('is-over'));
                row.addEventListener('drop', (ev) => {
                    ev.preventDefault();
                    row.classList.remove('is-over');
                    const targetIdx = Number(row.dataset.subIdx);
                    if (draggedSubIdx === null || Number.isNaN(targetIdx) || draggedSubIdx === targetIdx) return;
                    const list = state.data.sub_questions;
                    const [moved] = list.splice(draggedSubIdx, 1);
                    list.splice(targetIdx, 0, moved);
                    draggedSubIdx = null;
                    scheduleAutosave(350);
                    renderEditorStage();
                });
            });
        }
    };

    const bindBlankRowInputs = (rootEl = bodyEl, dataObj = state.data, onMutate = updateFooterStatusOnly) => {
        const handleBlankPaste = (e, startIdx, field, attr) => {
            const raw = (e.clipboardData || window.clipboardData)?.getData('text') || '';
            const parsed = parsePastedMultiLineRows(raw, { allowPairs: field === 'answer', stripPrefix: true });
            if (!parsed || !parsed.rows.length || !Array.isArray(dataObj.blanks) || dataObj.blanks.length < 2) return;
            e.preventDefault();
            let lastIdx = startIdx;
            parsed.rows.forEach((row, offset) => {
                const slot = startIdx + offset;
                if (slot >= dataObj.blanks.length) return;
                if (!dataObj.blanks[slot]) dataObj.blanks[slot] = { answer: '', alternative: '' };
                if (row.primary !== '') {
                    dataObj.blanks[slot][field] = row.primary;
                }
                if (field === 'answer' && row.secondary !== null && row.secondary !== '') {
                    dataObj.blanks[slot].alternative = row.secondary;
                }
                const targetInput = rootEl.querySelector(`[${attr}="${slot}"]`);
                if (targetInput) {
                    targetInput.value = dataObj.blanks[slot][field];
                    if (field === 'answer' && String(dataObj.blanks[slot].answer || '').trim()) {
                        clearEditorFieldError(targetInput, `blank_${slot}`, rootEl);
                    }
                }
                if (field === 'answer' && row.secondary !== null && row.secondary !== '') {
                    const altInput = rootEl.querySelector(`[data-blank-alt="${slot}"]`);
                    if (altInput) altInput.value = dataObj.blanks[slot].alternative;
                }
                lastIdx = slot;
            });
            onMutate(350);
            rootEl.querySelector(`[${attr}="${lastIdx}"]`)?.focus();
        };

        rootEl.querySelectorAll('[data-blank-ans]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.blankAns);
                if (!dataObj.blanks[idx]) dataObj.blanks[idx] = { answer: '', alternative: '' };
                dataObj.blanks[idx].answer = el.value;
                if (String(el.value || '').trim()) {
                    clearEditorFieldError(el, `blank_${idx}`, rootEl);
                }
                onMutate();
            });
            el.addEventListener('paste', (e) => handleBlankPaste(e, Number(el.dataset.blankAns) || 0, 'answer', 'data-blank-ans'));
        });
        rootEl.querySelectorAll('[data-blank-alt]').forEach((el) => {
            el.addEventListener('input', () => {
                const idx = Number(el.dataset.blankAlt);
                if (!dataObj.blanks[idx]) dataObj.blanks[idx] = { answer: '', alternative: '' };
                dataObj.blanks[idx].alternative = el.value;
                onMutate();
            });
            el.addEventListener('paste', (e) => handleBlankPaste(e, Number(el.dataset.blankAlt) || 0, 'alternative', 'data-blank-alt'));
        });
    };

    const bindPreviewEvents = () => {
        bodyEl.querySelectorAll('[data-prev-choice]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.prevChoice);
                const multi = btn.dataset.prevMulti === '1';
                const bucket = getPreviewBucket(btn.dataset.prevKey || 'editor');
                if (multi) {
                    const set = new Set(bucket.picked || []);
                    if (set.has(idx)) set.delete(idx);
                    else set.add(idx);
                    bucket.picked = Array.from(set);
                } else {
                    bucket.picked = [idx];
                }
                rerenderPreview();
            });
        });

        bodyEl.querySelectorAll('[data-prev-wo-pick]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.prevWoPick);
                const bucket = getPreviewBucket(btn.dataset.prevKey || 'editor');
                const cur = bucket.wordOrder || [];
                if (!cur.includes(idx)) {
                    bucket.wordOrder = [...cur, idx];
                    rerenderPreview();
                }
            });
        });

        bodyEl.querySelectorAll('[data-prev-wo-remove]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const pos = Number(btn.dataset.prevWoRemove);
                const bucket = getPreviewBucket(btn.dataset.prevKey || 'editor');
                const cur = [...(bucket.wordOrder || [])];
                cur.splice(pos, 1);
                bucket.wordOrder = cur;
                rerenderPreview();
            });
        });

        bodyEl.querySelectorAll('[data-prev-mem]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const idx = Number(btn.dataset.prevMem);
                const bucket = getPreviewBucket(btn.dataset.prevKey || 'editor');
                const deck = bucket.memDeck || [];
                const card = deck[idx];
                if (!card) return;
                const matched = bucket.memMatched || [];
                const open = [...(bucket.memOpen || [])];
                if (matched.includes(card.pairId) || open.includes(idx)) return;
                if (open.length >= 2) {
                    bucket.memOpen = [idx];
                    rerenderPreview();
                    return;
                }
                open.push(idx);
                bucket.memOpen = open;
                if (open.length === 2) {
                    const first = deck[open[0]];
                    if (first && first.pairId === card.pairId && first.kind !== card.kind) {
                        bucket.memMatched = [...matched, card.pairId];
                        bucket.memOpen = [];
                    }
                }
                rerenderPreview();
            });
        });

        // Interactive 06 / 07 Word & Image Link preview
        const drawPreviewMatchLines = (grid) => {
            const svg = grid.querySelector('.sn-ex-prev-match-svg');
            if (!svg) return;
            let links = [];
            try {
                links = JSON.parse(grid.dataset.prevMatchLinks || '[]');
            } catch {
                links = [];
            }
            const rect = grid.getBoundingClientRect();
            svg.setAttribute('width', String(rect.width));
            svg.setAttribute('height', String(rect.height));
            svg.setAttribute('viewBox', `0 0 ${rect.width} ${rect.height}`);
            svg.innerHTML = '';
            links.forEach((link) => {
                const lBtn = grid.querySelector(`[data-prev-match-side="left"][data-prev-match-idx="${link.left}"]`);
                const rBtn = grid.querySelector(`[data-prev-match-side="right"][data-prev-match-idx="${link.right}"]`);
                if (!lBtn || !rBtn) return;
                const lDot = lBtn.querySelector('.sn-ex-prev-dot') || lBtn;
                const rDot = rBtn.querySelector('.sn-ex-prev-dot') || rBtn;
                const lr = lDot.getBoundingClientRect();
                const rr = rDot.getBoundingClientRect();
                const x1 = lr.left + lr.width / 2 - rect.left;
                const y1 = lr.top + lr.height / 2 - rect.top;
                const x2 = rr.left + rr.width / 2 - rect.left;
                const y2 = rr.top + rr.height / 2 - rect.top;
                const cp = Math.max(20, Math.min(Math.abs(x2 - x1) * 0.38, 120));
                const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                path.setAttribute('d', `M ${x1} ${y1} C ${x1 + cp} ${y1}, ${x2 - cp} ${y2}, ${x2} ${y2}`);
                path.setAttribute('fill', 'none');
                path.setAttribute('stroke', '#0D99FF');
                path.setAttribute('stroke-width', '2.5');
                path.setAttribute('stroke-linecap', 'round');
                svg.appendChild(path);
            });
        };

        bodyEl.querySelectorAll('[data-prev-match-grid]').forEach((grid) => {
            window.requestAnimationFrame(() => drawPreviewMatchLines(grid));
        });

        bodyEl.querySelectorAll('[data-prev-match-side]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const side = btn.dataset.prevMatchSide;
                const idx = Number(btn.dataset.prevMatchIdx);
                const bucket = getPreviewBucket(btn.dataset.prevKey || 'editor');
                const links = Array.isArray(bucket.matchLinks) ? [...bucket.matchLinks] : [];

                if (!bucket.matchActiveSide) {
                    bucket.matchActiveSide = side;
                    bucket.matchActiveIdx = idx;
                    rerenderPreview();
                    return;
                }
                if (bucket.matchActiveSide === side) {
                    if (bucket.matchActiveIdx === idx) {
                        bucket.matchActiveSide = '';
                        bucket.matchActiveIdx = -1;
                    } else {
                        bucket.matchActiveIdx = idx;
                    }
                    rerenderPreview();
                    return;
                }
                const left = side === 'left' ? idx : bucket.matchActiveIdx;
                const right = side === 'right' ? idx : bucket.matchActiveIdx;
                const filtered = links.filter((l) => l.left !== left && l.right !== right);
                filtered.push({ left, right });
                bucket.matchLinks = filtered;
                bucket.matchActiveSide = '';
                bucket.matchActiveIdx = -1;
                rerenderPreview();
            });
        });

        // Interactive 08 Category Sort preview (supports both Drag-and-Drop and Click)
        let catDragState = null;

        const clearCatDragHighlights = () => {
            bodyEl.querySelectorAll('.sn-ex-prev-cat-bucket.is-drag-over, .sn-ex-prev-cat-bank.is-drag-over').forEach((el) => {
                el.classList.remove('is-drag-over');
            });
            bodyEl.querySelectorAll('.sn-ex-prev-cat-chip.is-dragging').forEach((el) => {
                el.classList.remove('is-dragging');
            });
        };

        const bindCatDraggableChip = (btn, wordIdx) => {
            btn.addEventListener('dragstart', (e) => {
                const key = btn.dataset.prevKey || 'editor';
                catDragState = { key, wordIdx };
                btn.classList.add('is-dragging');
                if (e.dataTransfer) {
                    e.dataTransfer.effectAllowed = 'move';
                    try {
                        e.dataTransfer.setData('text/plain', JSON.stringify(catDragState));
                    } catch {
                        // ignore
                    }
                }
            });
            btn.addEventListener('dragend', () => {
                catDragState = null;
                clearCatDragHighlights();
            });
        };

        const resolveCatDragPayload = (e) => {
            if (catDragState) return catDragState;
            try {
                const raw = e.dataTransfer?.getData('text/plain');
                if (!raw) return null;
                const parsed = JSON.parse(raw);
                if (parsed && Number.isInteger(parsed.wordIdx)) return parsed;
            } catch {
                // ignore
            }
            return null;
        };

        bodyEl.querySelectorAll('[data-prev-cat-word]').forEach((btn) => {
            const idx = Number(btn.dataset.prevCatWord);
            bindCatDraggableChip(btn, idx);
            btn.addEventListener('click', () => {
                const bucket = getPreviewBucket(btn.dataset.prevKey || 'editor');
                bucket.catSelectedWord = bucket.catSelectedWord === idx ? -1 : idx;
                rerenderPreview();
            });
        });

        bodyEl.querySelectorAll('[data-prev-cat-bucket]').forEach((bucketEl) => {
            const gIdx = Number(bucketEl.dataset.prevCatBucket);
            const targetKey = bucketEl.dataset.prevKey || 'editor';

            bucketEl.addEventListener('dragover', (e) => {
                const payload = resolveCatDragPayload(e);
                if (!payload || payload.key !== targetKey) return;
                e.preventDefault();
                if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                bucketEl.classList.add('is-drag-over');
            });

            bucketEl.addEventListener('dragleave', (e) => {
                if (!bucketEl.contains(e.relatedTarget)) {
                    bucketEl.classList.remove('is-drag-over');
                }
            });

            bucketEl.addEventListener('drop', (e) => {
                const payload = resolveCatDragPayload(e);
                clearCatDragHighlights();
                catDragState = null;
                if (!payload || payload.key !== targetKey) return;
                e.preventDefault();
                const bucket = getPreviewBucket(targetKey);
                if (!bucket.catPlaced || typeof bucket.catPlaced !== 'object') bucket.catPlaced = {};
                bucket.catPlaced[payload.wordIdx] = gIdx;
                bucket.catSelectedWord = -1;
                rerenderPreview();
            });

            bucketEl.addEventListener('click', (e) => {
                if (e.target.closest('[data-prev-cat-return]')) return;
                const bucket = getPreviewBucket(targetKey);
                if (!Number.isInteger(bucket.catSelectedWord) || bucket.catSelectedWord < 0) return;
                if (!bucket.catPlaced || typeof bucket.catPlaced !== 'object') bucket.catPlaced = {};
                bucket.catPlaced[bucket.catSelectedWord] = gIdx;
                bucket.catSelectedWord = -1;
                rerenderPreview();
            });
        });

        bodyEl.querySelectorAll('[data-prev-cat-bank]').forEach((bankEl) => {
            const targetKey = bankEl.dataset.prevKey || 'editor';

            bankEl.addEventListener('dragover', (e) => {
                const payload = resolveCatDragPayload(e);
                if (!payload || payload.key !== targetKey) return;
                e.preventDefault();
                if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                bankEl.classList.add('is-drag-over');
            });

            bankEl.addEventListener('dragleave', (e) => {
                if (!bankEl.contains(e.relatedTarget)) {
                    bankEl.classList.remove('is-drag-over');
                }
            });

            bankEl.addEventListener('drop', (e) => {
                const payload = resolveCatDragPayload(e);
                clearCatDragHighlights();
                catDragState = null;
                if (!payload || payload.key !== targetKey) return;
                e.preventDefault();
                const bucket = getPreviewBucket(targetKey);
                if (bucket.catPlaced && typeof bucket.catPlaced === 'object') {
                    delete bucket.catPlaced[payload.wordIdx];
                }
                bucket.catSelectedWord = -1;
                rerenderPreview();
            });
        });

        bodyEl.querySelectorAll('[data-prev-cat-return]').forEach((btn) => {
            const idx = Number(btn.dataset.prevCatReturn);
            bindCatDraggableChip(btn, idx);
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const bucket = getPreviewBucket(btn.dataset.prevKey || 'editor');
                if (bucket.catPlaced && typeof bucket.catPlaced === 'object') {
                    delete bucket.catPlaced[idx];
                }
                rerenderPreview();
            });
        });

        // Interactive 14 Audio Player preview (Figma 479:45352)
        bodyEl.querySelectorAll('[data-prev-audio-box]').forEach((box) => {
            const audioEl = box.querySelector('[data-prev-audio-el]');
            const toggleBtn = box.querySelector('[data-prev-audio-toggle]');
            const timeEl = box.querySelector('[data-prev-audio-time]');
            const fillEl = box.querySelector('[data-prev-audio-fill]');
            const bars = [...box.querySelectorAll('.sn-ex-prev-audio-bar')];
            if (!audioEl || !toggleBtn) return;

            const syncAudioUi = () => {
                const dur = Number.isFinite(audioEl.duration) && audioEl.duration > 0 ? audioEl.duration : 0;
                const cur = Number.isFinite(audioEl.currentTime) ? audioEl.currentTime : 0;
                const pct = dur > 0 ? Math.min(100, Math.max(0, (cur / dur) * 100)) : 0;
                if (timeEl) {
                    const suffix = (timeEl.textContent || '').includes('·')
                        ? ` · ${(timeEl.textContent || '').split('·').slice(1).join('·').trim()}`
                        : '';
                    timeEl.textContent = `${formatPreviewClock(cur)} / ${formatPreviewClock(dur)}${suffix}`;
                }
                if (fillEl) fillEl.style.width = `${pct}%`;
                const activeCount = Math.round((pct / 100) * bars.length);
                bars.forEach((bar, i) => bar.classList.toggle('is-filled', i < activeCount));
                toggleBtn.textContent = audioEl.paused ? 'Phát' : 'Dừng';
            };

            audioEl.addEventListener('loadedmetadata', syncAudioUi);
            audioEl.addEventListener('timeupdate', syncAudioUi);
            audioEl.addEventListener('ended', () => {
                audioEl.currentTime = 0;
                syncAudioUi();
            });
            audioEl.addEventListener('pause', syncAudioUi);
            audioEl.addEventListener('play', syncAudioUi);
            toggleBtn.addEventListener('click', () => {
                if (audioEl.paused) {
                    audioEl.play().catch(() => {});
                } else {
                    audioEl.pause();
                }
            });
            syncAudioUi();
        });
    };

    /* ------------------------------------------------------------------
     * API Calls (List / Show / Save / Delete / Reorder)
     * ------------------------------------------------------------------ */
    const fetchList = async () => {
        const params = new URLSearchParams({
            scope: state.scope,
            target_id: String(state.targetId),
            group: state.group,
        });
        const res = await fetch(`${cfg.endpoints.list}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        });
        const json = await res.json();
        if (!res.ok || !json.ok) {
            throw new Error(json.message || 'Không tải được danh sách câu hỏi.');
        }
        state.questions = json.questions || [];
        syncHostPageAfterMutation(json.questions || [], json.group_counts || null);
        return json;
    };

    const syncFlowCountBadgeLive = () => {
        if (!fullPageMode || examFlowMode) return;
        const count = state.questions.length;
        const countEl = bodyEl.querySelector('.sn-ex-flow-count');
        if (countEl) countEl.textContent = `${count} câu`;
        if (footStatusEl) {
            const totalPoints = roundPointsValue(state.questions.reduce((sum, q) => sum + (Number(q.points) > 0 ? Number(q.points) : 0), 0));
            footStatusEl.textContent = count > 0
                ? `${count} câu${state.showPoints && totalPoints > 0 ? ` · ${totalPoints} điểm` : ''}`
                : '';
        }
    };

    const performAutosave = async () => {
        if (state.archived || state.stage !== 'editor' || state.saving) {
            return false;
        }
        if (state.autosaveTimer) {
            window.clearTimeout(state.autosaveTimer);
            state.autosaveTimer = null;
        }
        if (!state.editorDirty) {
            return true;
        }

        const check = validateCurrent();
        if (!check.valid) {
            if (state.autosaveState === 'saving') {
                state.autosaveState = 'idle';
            }
            updateFooterStatusOnly();
            return false;
        }

        if (state.autosaveInFlight) {
            state.autosaveQueued = true;
            return state.autosaveInFlight;
        }

        const sessionId = state.autosaveSessionId;
        const reqScope = state.scope;
        const reqTargetId = state.targetId;
        const reqGroup = state.group;
        const reqSectionKey = state.sectionKey;
        const reqFigmaCode = state.figmaCode;
        const reqQuestionId = state.questionId;
        const wasNewQuestion = !reqQuestionId;
        const prevIds = new Set((state.questions || []).map((q) => Number(q.id)));

        state.editorDirty = false;
        state.autosaveQueued = false;
        state.autosaveState = 'saving';
        updateFooterStatusOnly();

        const run = (async () => {
            try {
                const url = buildUrl(cfg.endpoints.save, { scope: reqScope, target: reqTargetId });
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': cfg.csrf,
                    },
                    body: JSON.stringify({
                        question_id: reqQuestionId,
                        group: reqGroup,
                        section_key: reqSectionKey || undefined,
                        figma_code: reqFigmaCode,
                        points: state.showPoints ? calculateCurrentTotalPoints() : null,
                        data: state.data,
                    }),
                });
                const json = await res.json();

                if (!res.ok || !json.ok) {
                    if (state.autosaveSessionId === sessionId) {
                        state.editorDirty = true;
                        state.autosaveState = 'error';
                        updateFooterStatusOnly();
                    }
                    return false;
                }

                const matchesCtx =
                    state.scope === reqScope &&
                    Number(state.targetId) === Number(reqTargetId) &&
                    state.group === reqGroup;

                if (matchesCtx) {
                    state.questions = json.questions || [];
                }

                let createdId = Number(json.question?.id || 0);
                if (wasNewQuestion && createdId <= 0 && matchesCtx) {
                    const added = state.questions.find((q) => Number(q.id) > 0 && !prevIds.has(Number(q.id)));
                    if (added) createdId = Number(added.id);
                }

                if (wasNewQuestion && createdId > 0) {
                    if (state.autosaveSessionId === sessionId && state.stage === 'editor' && !state.questionId) {
                        state.questionId = createdId;
                    }
                    if (fullPageMode) {
                        state.flowAddedCount += 1;
                        if (!state.sessionCreatedQuestionIds.includes(createdId)) {
                            state.sessionCreatedQuestionIds.push(createdId);
                        }
                    }
                }

                if (examFlowMode && reqSectionKey) {
                    state.examEmptyErrors.delete(reqSectionKey);
                }

                syncHostPageAfterMutation(json.questions || [], json.group_counts || null, {
                    scope: reqScope,
                    targetId: reqTargetId,
                    group: reqGroup,
                });
                syncFlowCountBadgeLive();

                if (state.autosaveSessionId === sessionId) {
                    if (!state.editorDirty) {
                        state.autosaveState = 'saved';
                        state.autosaveTime = formatClockHHMM();
                    } else {
                        state.autosaveState = 'idle';
                    }
                    updateFooterStatusOnly();
                }

                return true;
            } catch {
                if (state.autosaveSessionId === sessionId) {
                    state.editorDirty = true;
                    state.autosaveState = 'error';
                    updateFooterStatusOnly();
                }
                return false;
            } finally {
                state.autosaveInFlight = null;
                if (
                    state.autosaveSessionId === sessionId &&
                    state.autosaveQueued &&
                    state.stage === 'editor' &&
                    !state.saving
                ) {
                    state.autosaveQueued = false;
                    if (state.editorDirty) {
                        scheduleAutosave(150);
                    }
                }
            }
        })();

        state.autosaveInFlight = run;
        return run;
    };

    const scheduleAutosave = () => {
        if (state.archived || state.stage !== 'editor') return;
        state.editorDirty = true;
        state.autosaveState = 'idle';
        updateFooterStatusOnly();
    };

    const flushAutosave = async () => {
        if (state.autosaveTimer) {
            window.clearTimeout(state.autosaveTimer);
            state.autosaveTimer = null;
        }
        return true;
    };

    const popFlowComposeHistory = () => {
        if (!fullPageMode || !state.flowHistoryPushed) return;
        state.flowHistoryPushed = false;
        state.suppressNextPopstate = true;
        window.setTimeout(() => {
            state.suppressNextPopstate = false;
        }, 350);
        try {
            if (typeof window.history?.back === 'function') {
                window.history.back();
            } else {
                state.suppressNextPopstate = false;
            }
        } catch {
            state.suppressNextPopstate = false;
        }
    };

    const returnToQuestionList = async (fromPopstate = false) => {
        if (state.leavingEditor) return;
        state.leavingEditor = true;
        try {
            if (state.stage === 'editor') {
                await flushAutosave();
            }
            resetAutosaveTracking();
            state.questionId = null;
            state.questionNumber = null;
            state.activeSubIdx = null;
            state.activeSubStage = null;
            state.activeSubBackup = null;
            state.stage = 'list';
            state.flowTab = 'edit';
            renderDrawer();
            if (!fromPopstate) {
                popFlowComposeHistory();
            }
        } finally {
            state.leavingEditor = false;
        }
    };

    const saveCurrentQuestion = async () => {
        if (state.autosaveTimer) {
            window.clearTimeout(state.autosaveTimer);
            state.autosaveTimer = null;
        }
        if (state.autosaveInFlight) {
            try {
                await state.autosaveInFlight;
            } catch {
                // handled inside performAutosave
            }
            if (state.autosaveTimer) {
                window.clearTimeout(state.autosaveTimer);
                state.autosaveTimer = null;
            }
        }

        state.attemptedSubmit = true;
        const check = validateCurrent();
        state.errors = check.errors;
        if (!check.valid) {
            showToast('error', check.toast || 'Vui lòng kiểm tra lại các trường đánh dấu đỏ.');
            renderEditorStage();
            focusFirstValidationError(bodyEl);
            return false;
        }

        if (!state.editorDirty && state.questionId) {
            if (!fullPageMode) showToast('success', 'Đã lưu câu hỏi.');
            resetAutosaveTracking();
            if (state.closeAfterSave) {
                await closeDrawer();
            } else {
                state.questionId = null;
                state.questionNumber = null;
                state.activeSubIdx = null;
                state.activeSubStage = null;
                state.activeSubBackup = null;
                state.stage = 'list';
                state.flowTab = 'edit';
                renderDrawer();
                popFlowComposeHistory();
            }
            return true;
        }

        state.saving = true;
        renderEditorStage();

        try {
            const wasNewQuestion = !state.questionId;
            const prevIds = new Set((state.questions || []).map((q) => Number(q.id)));
            const url = buildUrl(cfg.endpoints.save, { scope: state.scope, target: state.targetId });
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': cfg.csrf,
                },
                body: JSON.stringify({
                    question_id: state.questionId,
                    group: state.group,
                    section_key: state.sectionKey || undefined,
                    figma_code: state.figmaCode,
                    points: state.showPoints ? calculateCurrentTotalPoints() : null,
                    data: state.data,
                }),
            });
            const json = await res.json();
            state.saving = false;

            if (!res.ok || !json.ok) {
                state.errors = json.errors || {};
                showToast('error', json.message || 'Chưa lưu được câu hỏi.');
                renderEditorStage();
                focusFirstValidationError(bodyEl);
                return false;
            }

            state.questions = json.questions || [];
            if (fullPageMode && wasNewQuestion) {
                state.flowAddedCount += 1;
                const createdId = Number(json.question?.id || 0);
                if (createdId > 0) {
                    if (!state.sessionCreatedQuestionIds.includes(createdId)) {
                        state.sessionCreatedQuestionIds.push(createdId);
                    }
                } else {
                    state.questions.forEach((q) => {
                        const qid = Number(q.id);
                        if (qid > 0 && !prevIds.has(qid) && !state.sessionCreatedQuestionIds.includes(qid)) {
                            state.sessionCreatedQuestionIds.push(qid);
                        }
                    });
                }
            }
            if (examFlowMode && state.sectionKey) state.examEmptyErrors.delete(state.sectionKey);
            if (!fullPageMode) showToast('success', json.message || 'Đã lưu câu hỏi.');
            syncHostPageAfterMutation(state.questions, json.group_counts || null);
            resetAutosaveTracking();
            if (state.closeAfterSave) {
                await closeDrawer();
            } else {
                state.questionId = null;
                state.questionNumber = null;
                state.activeSubIdx = null;
                state.activeSubStage = null;
                state.activeSubBackup = null;
                state.stage = 'list';
                state.flowTab = 'edit';
                renderDrawer();
                popFlowComposeHistory();
            }
            return true;
        } catch {
            state.saving = false;
            showToast('error', 'Lỗi kết nối khi lưu câu hỏi.');
            renderEditorStage();
            return false;
        }
    };

    const confirmDeleteQuestion = async () => {
        const qId = state.pendingDeleteId;
        if (!qId) return;
        delModalEl.hidden = true;
        state.pendingDeleteId = null;
        state.sessionCreatedQuestionIds = state.sessionCreatedQuestionIds.filter((qid) => Number(qid) !== Number(qId));

        try {
            const url = buildUrl(cfg.endpoints.destroy, {
                scope: state.scope,
                target: state.targetId,
                id: qId,
            });
            const res = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
            });
            const json = await res.json();
            if (!res.ok || !json.ok) {
                showToast('error', json.message || 'Không xóa được câu hỏi.');
                return;
            }
            state.questions = json.questions || [];
            showToast('success', json.message || 'Đã xóa câu hỏi.');
            syncHostPageAfterMutation(state.questions, json.group_counts || null);
            if (state.open && state.stage === 'list') {
                renderDrawer();
            }
        } catch {
            showToast('error', 'Lỗi kết nối khi xóa câu hỏi.');
        }
    };

    const persistReorder = async (orderIds, ctx) => {
        try {
            const url = buildUrl(cfg.endpoints.reorder, { scope: ctx.scope, target: ctx.targetId });
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': cfg.csrf,
                },
                body: JSON.stringify({ order: orderIds, group: ctx.group }),
            });
            const json = await res.json();
            if (!res.ok || !json.ok) {
                showToast('error', json.message || 'Không sắp xếp được câu hỏi.');
                return;
            }
            if (state.scope === ctx.scope && state.targetId === ctx.targetId && state.group === ctx.group) {
                state.questions = json.questions || [];
            }
            showToast('success', 'Đã cập nhật thứ tự câu hỏi.');
            syncHostPageAfterMutation(json.questions || [], null, ctx);
        } catch {
            showToast('error', 'Lỗi kết nối khi sắp xếp câu hỏi.');
        }
    };

    /* ------------------------------------------------------------------
     * Host Page Synchronization (Inline List & Program Pages)
     * ------------------------------------------------------------------ */
    const syncHostPageAfterMutation = (questions, groupCounts, ctxOverride = null) => {
        state.mutatedDuringOpen = true;
        const ctx = ctxOverride || { scope: state.scope, targetId: state.targetId, group: state.group };

        // Update session group counts on /nhap-bai-tap
        if (groupCounts && ctx.scope === 'session') {
            Object.entries(groupCounts).forEach(([gKey, cnt]) => {
                const pillNum = document.querySelector(`[data-group-count="${gKey}"]`);
                const emptyLbl = document.querySelector(`[data-group-count-empty="${gKey}"]`);
                if (pillNum) {
                    pillNum.textContent = String(cnt);
                } else if (emptyLbl && cnt > 0) {
                    const row = document.querySelector(`[data-ex-group-row="${gKey}"]`);
                    const addBtn = row?.querySelector('[data-ex-open-picker]');
                    if (addBtn) {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'sn-ex-count-pill';
                        btn.setAttribute('data-ex-open-list', '');
                        ['scope', 'targetId', 'group', 'groupLabel', 'targetTitle', 'allowAll'].forEach((k) => {
                            btn.dataset[k] = addBtn.dataset[k] || '';
                        });
                        btn.innerHTML = `<span data-group-count="${gKey}">${cnt}</span> câu`;
                        emptyLbl.replaceWith(btn);
                    }
                }
            });
        }

        // Update inline question list on /nhap-bai-tap if matching target/group
        const inlineList = document.getElementById('snExInlineList');
        if (
            inlineList &&
            inlineList.dataset.inlineScope === ctx.scope &&
            Number(inlineList.dataset.inlineTarget) === Number(ctx.targetId) &&
            inlineList.dataset.inlineGroup === ctx.group
        ) {
            state.inlineQuestions = questions;
            renderInlineList();
        }

        // Notify Program Session / Assessment / Review host pages
        window.dispatchEvent(
            new CustomEvent('sn-exercise-studio:updated', {
                detail: { scope: ctx.scope, targetId: ctx.targetId, group: ctx.group, questions, groupCounts },
            })
        );

        if (typeof state.onMutated === 'function') {
            state.onMutated({ scope: ctx.scope, targetId: ctx.targetId, group: ctx.group, questions, groupCounts });
        }
    };

    const renderInlineList = () => {
        const inlineList = document.getElementById('snExInlineList');
        const inlineCount = document.getElementById('snExInlineCount');
        if (!inlineList || !state.inlineMeta) return;

        if (inlineCount) inlineCount.textContent = String(state.inlineQuestions.length);
        inlineList.innerHTML = renderQuestionRowsHtml(state.inlineQuestions, {
            archived: state.inlineMeta.archived,
            showPoints: state.inlineMeta.showPoints,
        });
        bindQuestionListInteractions(inlineList, {
            scope: state.inlineMeta.scope,
            targetId: state.inlineMeta.targetId,
            group: state.inlineMeta.group,
        });
    };

    const bindQuestionListInteractions = (container, ctx) => {
        if (!container) return;

        container.querySelectorAll('[data-ex-edit-q]').forEach((el) => {
            el.addEventListener('click', () => {
                openQuestionEditorById(Number(el.dataset.exEditQ), ctx);
            });
        });

        container.querySelectorAll('[data-ex-convert-q]').forEach((el) => {
            el.addEventListener('click', () => {
                const qId = Number(el.dataset.exConvertQ);
                const qNum = el.dataset.exConvertNum || '';
                const qType = el.dataset.exConvertType || '';
                const modal = document.getElementById('snExChangeTypeModal');
                const title = document.getElementById('snExChangeTypeTitle');
                const message = document.getElementById('snExChangeTypeMessage');
                state.pendingConvertQuestionId = qId;
                state.pendingConvertCtx = ctx;
                if (title) title.textContent = `Đổi dạng câu ${qNum}?`;
                if (message) {
                    message.textContent = qType
                        ? `Đề bài và nội dung câu hỏi được giữ nguyên. Các đáp án của dạng ${qType} sẽ bị xóa và không khôi phục được.`
                        : 'Đề bài và nội dung câu hỏi được giữ nguyên. Các đáp án hiện tại sẽ bị xóa và không khôi phục được.';
                }
                if (modal) {
                    modal.hidden = false;
                    modal.setAttribute('aria-hidden', 'false');
                    state.pendingTypeChange = true;
                } else {
                    openQuestionEditorById(qId, ctx).then(() => {
                        if (state.questionId === qId) {
                            state.stage = 'picker';
                            renderDrawer();
                        }
                    });
                }
            });
        });

        container.querySelectorAll('[data-ex-legacy-url]').forEach((el) => {
            el.addEventListener('click', () => {
                window.location.href = el.dataset.exLegacyUrl;
            });
        });

        container.querySelectorAll('[data-ex-del-q]').forEach((btn) => {
            btn.addEventListener('click', () => {
                state.scope = ctx.scope;
                state.targetId = ctx.targetId;
                state.group = ctx.group;
                state.pendingDeleteId = Number(btn.dataset.exDelQ);
                const titleNode = document.getElementById('snExDeleteTitle');
                if (titleNode) titleNode.textContent = `Xóa Câu ${btn.dataset.exDelNum || ''}?`;
                delModalEl.hidden = false;
            });
        });

        // Drag-and-drop reorder
        const rows = container.querySelectorAll('.sn-ex-qrow[draggable="true"]');
        if (rows.length < 2) return;
        let dragged = null;

        rows.forEach((row) => {
            row.addEventListener('dragstart', () => {
                dragged = row;
                row.classList.add('is-dragging');
            });
            row.addEventListener('dragend', () => {
                dragged = null;
                row.classList.remove('is-dragging');
                container.querySelectorAll('.sn-ex-qrow.is-over').forEach((r) => r.classList.remove('is-over'));
            });
            row.addEventListener('dragover', (e) => {
                e.preventDefault();
                if (dragged && dragged !== row) row.classList.add('is-over');
            });
            row.addEventListener('dragleave', () => row.classList.remove('is-over'));
            row.addEventListener('drop', (e) => {
                e.preventDefault();
                row.classList.remove('is-over');
                if (!dragged || dragged === row) return;
                const all = Array.from(container.querySelectorAll('.sn-ex-qrow[draggable="true"]'));
                if (all.indexOf(dragged) < all.indexOf(row)) row.after(dragged);
                else row.before(dragged);
                Array.from(container.querySelectorAll('.sn-ex-qrow')).forEach((r, i) => {
                    const badge = r.querySelector('.sn-ex-qnum');
                    if (badge) badge.textContent = `Câu ${i + 1}`;
                });
                const orderScope = examFlowMode ? bodyEl : container;
                const ordered = Array.from(orderScope.querySelectorAll('.sn-ex-qrow')).map((r) => Number(r.dataset.qId));
                persistReorder(ordered, ctx);
            });
        });
    };

    /* ------------------------------------------------------------------
     * Public API (for both /nhap-bai-tap & Program pages)
     * ------------------------------------------------------------------ */
    const applyContext = (opts = {}) => {
        state.scope = opts.scope || state.inlineMeta?.scope || 'session';
        state.targetId = Number(opts.targetId || state.inlineMeta?.targetId || 0);
        state.group = opts.group || state.inlineMeta?.group || 'post_practice';
        state.groupLabel = opts.groupLabel || state.inlineMeta?.groupLabel || 'Sau buổi học';
        state.targetTitle = opts.targetTitle ?? state.inlineMeta?.targetTitle ?? '';
        state.sectionKey = opts.sectionKey ?? null;
        state.closeAfterSave = Boolean(opts.closeAfterSave ?? false);
        state.archived = Boolean(opts.archived ?? state.inlineMeta?.archived ?? false);
        state.allowAll = opts.allowAll !== undefined ? Boolean(opts.allowAll) : state.group !== 'quiz';
        state.showPoints = Boolean(opts.showPoints ?? defaultShowPointsFor(state.scope, state.group));
        state.onMutated = typeof opts.onMutated === 'function' ? opts.onMutated : null;
    };

    const openListDrawer = async (opts = {}) => {
        applyContext(opts);
        state.stage = 'list';
        openDrawer();
        bodyEl.innerHTML = '<div class="sn-ex-qempty"><p>Đang tải danh sách câu hỏi...</p></div>';
        try {
            await fetchList();
            renderDrawer();
        } catch (err) {
            showToast('error', err.message || 'Không tải được danh sách câu hỏi.');
            closeDrawer();
        }
    };

    const openPickerDrawer = (opts = {}) => {
        applyContext(opts);
        resetAutosaveTracking();
        state.questionId = null;
        state.questionNumber = null;
        state.errors = {};
        state.attemptedSubmit = false;
        state.catAddingGroupIdx = null;

        if (!state.allowAll) {
            // In-session live quiz only supports Type 01 -> jump straight to editor
            state.figmaCode = '01';
            state.data = defaultDataForType('01');
            state.points = 1;
            state.editorTab = 'edit';
            state.previewState = {};
            state.previewStates = {};
            state.stage = 'editor';
        } else {
            state.stage = 'picker';
        }
        openDrawer();
        renderDrawer();
    };

    const openQuestionEditorById = async (questionId, opts = {}) => {
        applyContext(opts);
        resetAutosaveTracking();
        openDrawer();
        if (!fullPageMode) {
            titleEl.textContent = 'Đang tải câu hỏi...';
            subtitleEl.innerHTML = '';
        }
        tabsEl.hidden = true;
        bodyEl.innerHTML = '<div class="sn-ex-qempty"><p>Đang tải dữ liệu câu hỏi...</p></div>';
        footActionsEl.innerHTML = '';
        footStatusEl.textContent = '';

        try {
            const url = buildUrl(cfg.endpoints.show, {
                scope: state.scope,
                target: state.targetId,
                id: questionId,
            });
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            const json = await res.json();
            if (!res.ok || !json.ok || !json.question) {
                throw new Error(json.message || 'Không tìm thấy câu hỏi.');
            }
            const q = json.question;
            state.questionId = q.id;
            state.questionNumber = q.number;
            if (examFlowMode) {
                const resolvedSec = q.section_key || opts.sectionKey || state.examSections[0]?.id || null;
                state.sectionKey = resolvedSec;
                const partQs = getQuestionsForSection(resolvedSec);
                const foundIdx = partQs.findIndex((item) => Number(item.id) === Number(q.id));
                if (foundIdx >= 0) state.questionNumber = foundIdx + 1;
            }
            state.figmaCode = q.figma_code;
            state.points = q.points ?? 1;
            state.data = cloneObj(q.data);
            state.errors = {};
            state.attemptedSubmit = false;
            state.catAddingGroupIdx = null;
            state.activeSubIdx = null;
            state.activeSubStage = null;
            state.activeSubBackup = null;
            state.editorTab = 'edit';
            state.previewState = {};
            state.previewStates = {};
            resetAutosaveTracking();
            state.stage = 'editor';
            renderDrawer();
        } catch (err) {
            showToast('error', err.message || 'Không mở được câu hỏi.');
            closeDrawer();
        }
    };

    window.SNExerciseStudio = {
        openList: openListDrawer,
        openPicker: openPickerDrawer,
        openEdit: openQuestionEditorById,
        close: closeDrawer,
        toast: showToast,
    };

    /* ------------------------------------------------------------------
     * Global Delegated Clicks (Drawer controls & Page triggers)
     * ------------------------------------------------------------------ */
    document.addEventListener('click', (e) => {
        if (fullPageMode) {
            const triggerFlowFinish = () => {
                if (state.archived || state.questions.length === 0) return;
                if (examFlowMode) {
                    const emptySecs = state.examSections.filter((sec) => getQuestionsForSection(sec.id).length === 0);
                    if (emptySecs.length > 0) {
                        state.examEmptyErrors = new Set(emptySecs.map((sec) => sec.id));
                        renderDrawer();
                        const firstEmptyEl = bodyEl.querySelector(`[data-part-id="${CSS.escape(emptySecs[0].id)}"]`);
                        firstEmptyEl?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return;
                    }
                    state.sessionCreatedQuestionIds = [];
                    window.location.href = fullPageHost.dataset.finishUrl || fullPageHost.dataset.backUrl;
                    return;
                }
                const countInput = document.getElementById('snExFlowAddedCount');
                const finishForm = document.getElementById('snExFlowFinishForm');
                if (countInput && finishForm) {
                    state.sessionCreatedQuestionIds = [];
                    countInput.value = String(state.flowAddedCount);
                    finishForm.requestSubmit();
                }
            };

            const backLink = e.target.closest('.sn-ex-flow-back');
            if (backLink) {
                if (state.stage !== 'list') {
                    e.preventDefault();
                    returnToQuestionList();
                }
                return;
            }

            const flowTab = e.target.closest('[data-ex-flow-tab]');
            if (flowTab) {
                state.flowTab = flowTab.dataset.exFlowTab === 'preview' ? 'preview' : 'edit';
                state.stage = 'list';
                if (state.flowTab === 'preview') state.previewStates = {};
                renderDrawer();
                return;
            }
            if (e.target.closest('[data-ex-flow-cancel]')) {
                closeDrawer();
                return;
            }
            if (e.target.closest('[data-ex-flow-finish]')) {
                triggerFlowFinish();
                return;
            }
            if (e.target.closest('[data-ex-type-change-cancel]')) {
                const modal = document.getElementById('snExChangeTypeModal');
                if (modal) {
                    modal.hidden = true;
                    modal.setAttribute('aria-hidden', 'true');
                }
                state.pendingTypeChange = false;
                state.pendingConvertQuestionId = null;
                state.pendingConvertCtx = null;
                return;
            }
            if (e.target.closest('[data-ex-type-change-confirm]')) {
                const modal = document.getElementById('snExChangeTypeModal');
                if (modal) {
                    modal.hidden = true;
                    modal.setAttribute('aria-hidden', 'true');
                }
                state.pendingTypeChange = false;
                if (state.pendingConvertQuestionId) {
                    const targetQId = state.pendingConvertQuestionId;
                    const targetCtx = state.pendingConvertCtx || {};
                    state.pendingConvertQuestionId = null;
                    state.pendingConvertCtx = null;
                    openQuestionEditorById(targetQId, targetCtx).then(() => {
                        if (state.questionId === targetQId) {
                            state.stage = 'picker';
                            renderDrawer();
                        }
                    });
                    return;
                }
                resetAutosaveTracking();
                state.stage = 'picker';
                renderDrawer();
                return;
            }
        }

        const closeTrigger = e.target.closest('[data-ex-close]');
        if (closeTrigger && overlay.contains(closeTrigger)) {
            closeDrawer();
            return;
        }

        const openListBtn = e.target.closest('[data-ex-open-list]');
        if (openListBtn) {
            openListDrawer({
                scope: openListBtn.dataset.scope,
                targetId: Number(openListBtn.dataset.targetId),
                group: openListBtn.dataset.group,
                groupLabel: openListBtn.dataset.groupLabel,
                targetTitle: openListBtn.dataset.targetTitle,
                allowAll: openListBtn.dataset.allowAll !== '0',
                showPoints: openListBtn.dataset.showPoints === '1',
            });
            return;
        }

        const openPickerBtn = e.target.closest('[data-ex-open-picker]');
        if (openPickerBtn) {
            openPickerDrawer({
                scope: openPickerBtn.dataset.scope,
                targetId: Number(openPickerBtn.dataset.targetId),
                group: openPickerBtn.dataset.group,
                groupLabel: openPickerBtn.dataset.groupLabel,
                targetTitle: openPickerBtn.dataset.targetTitle,
                allowAll: openPickerBtn.dataset.allowAll !== '0',
                showPoints: openPickerBtn.dataset.showPoints === '1',
                sectionKey: openPickerBtn.dataset.sectionKey || null,
            });
            return;
        }

        const openEditBtn = e.target.closest('[data-ex-open-edit]');
        if (openEditBtn) {
            e.preventDefault();
            openQuestionEditorById(Number(openEditBtn.dataset.exOpenEdit), {
                scope: openEditBtn.dataset.scope,
                targetId: Number(openEditBtn.dataset.targetId),
                group: openEditBtn.dataset.group,
                groupLabel: openEditBtn.dataset.groupLabel,
                targetTitle: openEditBtn.dataset.targetTitle,
                allowAll: openEditBtn.dataset.allowAll !== '0',
                showPoints: openEditBtn.dataset.showPoints === '1',
                sectionKey: openEditBtn.dataset.sectionKey || null,
            });
            return;
        }

        const gotoPicker = e.target.closest('[data-ex-goto-picker]');
        if (gotoPicker) {
            if (fullPageMode && state.stage === 'editor' && state.questionId) {
                if (state.autosaveTimer) {
                    window.clearTimeout(state.autosaveTimer);
                    state.autosaveTimer = null;
                }
                const modal = document.getElementById('snExChangeTypeModal');
                const title = document.getElementById('snExChangeTypeTitle');
                const message = document.getElementById('snExChangeTypeMessage');
                if (title) title.textContent = `Đổi dạng câu hỏi ${state.questionNumber || ''}?`;
                if (message) message.textContent = 'Đề bài và nội dung bạn đã nhập sẽ được giữ lại. Các đáp án hiện tại sẽ bị xóa.';
                if (modal) {
                    modal.hidden = false;
                    modal.setAttribute('aria-hidden', 'false');
                    state.pendingTypeChange = true;
                } else {
                    resetAutosaveTracking();
                    state.stage = 'picker';
                    renderDrawer();
                }
                return;
            }
            resetAutosaveTracking();
            if (fullPageMode) {
                state.questionId = null;
                if (examFlowMode) {
                    const secKey = gotoPicker.dataset.sectionKey || state.sectionKey || state.examSections[0]?.id || null;
                    state.sectionKey = secKey;
                    state.questionNumber = getQuestionsForSection(secKey).length + 1;
                    if (secKey) state.examEmptyErrors.delete(secKey);
                } else {
                    state.questionNumber = state.questions.length + 1;
                }
                state.points = examFlowMode ? 10 : 1;
                state.data = {};
                state.errors = {};
                state.attemptedSubmit = false;
            }
            state.stage = 'picker';
            renderDrawer();
            return;
        }

        const pickType = e.target.closest('[data-ex-pick-type]');
        if (pickType) {
            const newCode = pickType.dataset.exPickType;
            if (!state.questionId || newCode !== state.figmaCode) {
                const keptPrompt = (state.data?.prompt || state.data?.reading_text || '').trim();
                const keptContent = (state.data?.content || state.data?.question_text || '').trim();
                state.figmaCode = newCode;
                state.data = defaultDataForType(newCode);
                if (keptPrompt) {
                    if (newCode === '12') state.data.reading_text = keptPrompt;
                    else if ('prompt' in state.data) state.data.prompt = keptPrompt;
                }
                if (keptContent) {
                    if ('content' in state.data) state.data.content = keptContent;
                    else if ('question_text' in state.data) state.data.question_text = keptContent;
                }
            }
            state.errors = {};
            state.attemptedSubmit = false;
            state.catAddingGroupIdx = null;
            state.activeSubIdx = null;
            state.activeSubStage = null;
            state.activeSubBackup = null;
            state.editorTab = 'edit';
            state.previewState = {};
            state.previewStates = {};
            resetAutosaveTracking();
            state.stage = 'editor';
            renderDrawer();
            return;
        }

        const tabBtn = e.target.closest('[data-ex-tab]');
        if (tabBtn && tabsEl.contains(tabBtn)) {
            state.editorTab = tabBtn.dataset.exTab;
            state.previewState = {};
            state.previewStates = {};
            renderEditorStage();
            return;
        }

        if (e.target.closest('[data-ex-save]')) {
            saveCurrentQuestion();
            return;
        }

        if (e.target.closest('[data-ex-cancel-picker]')) {
            if (state.questionId) {
                state.stage = 'editor';
                renderDrawer();
            } else if (fullPageMode || state.questions.length > 0) {
                returnToQuestionList();
            } else {
                closeDrawer();
            }
            return;
        }

        if (e.target.closest('[data-ex-cancel-editor]')) {
            (async () => {
                if (state.stage === 'editor') {
                    await flushAutosave();
                }
                if (fullPageMode || state.questions.length > 0) {
                    await returnToQuestionList();
                } else {
                    await closeDrawer();
                }
            })();
            return;
        }

        if (e.target.closest('[data-ex-del-cancel]')) {
            delModalEl.hidden = true;
            state.pendingDeleteId = null;
            return;
        }

        if (e.target.closest('[data-ex-del-confirm]')) {
            confirmDeleteQuestion();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const typeModal = document.getElementById('snExChangeTypeModal');
            if (typeModal && !typeModal.hidden) {
                typeModal.hidden = true;
                typeModal.setAttribute('aria-hidden', 'true');
                state.pendingTypeChange = false;
            } else if (!delModalEl.hidden) {
                delModalEl.hidden = true;
                state.pendingDeleteId = null;
            } else if (!fullPageMode && state.open && state.catAddingGroupIdx === null) {
                closeDrawer();
            }
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden' && state.stage === 'editor' && state.editorDirty) {
            flushAutosave();
        }
    });

    if (fullPageMode) {
        window.addEventListener('popstate', () => {
            if (state.suppressNextPopstate) {
                state.suppressNextPopstate = false;
                return;
            }
            if (state.stage !== 'list') {
                state.flowHistoryPushed = false;
                returnToQuestionList(true);
            }
        });
    }

    /* ------------------------------------------------------------------
     * Left Sidebar Search Filter & Initial Inline Render (/nhap-bai-tap)
     * ------------------------------------------------------------------ */
    const navSearch = document.getElementById('snExNavSearch');
    const navList = document.getElementById('snExNavList');
    const navEmptySearch = document.getElementById('snExNavEmptySearch');
    if (navSearch && navList) {
        navSearch.addEventListener('input', () => {
            const q = normalizeSearch(navSearch.value);
            let visible = 0;
            navList.querySelectorAll('[data-nav-search]').forEach((item) => {
                const hay = normalizeSearch(item.dataset.navSearch || '');
                const match = !q || hay.includes(q);
                item.hidden = !match;
                if (match) visible++;
            });
            if (navEmptySearch) navEmptySearch.hidden = visible > 0 || !q;
        });
    }

    if (document.getElementById('snExInlineList') && state.inlineMeta) {
        renderInlineList();
    }

    if (fullPageMode) {
        applyContext({
            scope: fullPageHost.dataset.scope,
            targetId: Number(fullPageHost.dataset.targetId),
            group: fullPageHost.dataset.group,
            groupLabel: fullPageHost.dataset.groupLabel,
            targetTitle: fullPageHost.dataset.targetTitle,
            archived: fullPageHost.dataset.archived === '1',
            allowAll: fullPageHost.dataset.allowAll !== '0',
            showPoints: fullPageHost.dataset.showPoints === '1' || defaultShowPointsFor(fullPageHost.dataset.scope, fullPageHost.dataset.group),
        });
        state.questions = Array.isArray(window.SN_EXERCISE_INITIAL_QUESTIONS) ? window.SN_EXERCISE_INITIAL_QUESTIONS : [];
        state.stage = 'list';
        state.flowTab = 'edit';
        openDrawer();
        renderDrawer();

        if (examFlowMode) {
            const partDialog = document.getElementById('snExamPartDialog');
            const partDialogTitle = document.getElementById('snExamDialogTitle');
            const partDialogMsg = document.getElementById('snExamDialogMessage');
            const partFieldLabel = document.getElementById('snExamPartFieldLabel');
            const partPrefix = document.getElementById('snExamPartPrefix');
            const partInput = document.getElementById('snExamPartTitle');
            const partError = document.getElementById('snExamDialogError');
            const partConfirm = document.getElementById('snExamDialogConfirm');
            const partCancel = document.getElementById('snExamDialogCancel');

            const extractOptionalSuffix = (fullTitle) => {
                const raw = String(fullTitle || '').trim();
                const stripped = raw.replace(/^Phần\s+\d+\s*(?:[·:\-–]\s*)?/iu, '').trim();
                return stripped;
            };

            const openPartDialog = (action) => {
                if (!partDialog) return;
                state.examPartDialogAction = action;
                if (partError) partError.hidden = true;
                const isDelete = action.type === 'delete';
                const isRename = action.type === 'rename';
                const partNo = isRename ? (Number(action.index) + 1) : (state.examSections.length + 1);
                if (partDialogTitle) {
                    partDialogTitle.textContent = isDelete
                        ? 'Xóa phần thi'
                        : (isRename ? `Đổi tên Phần ${partNo}` : `Thêm Phần ${partNo}`);
                }
                if (partDialogMsg) {
                    const isLastSection = isDelete && state.examSections.length <= 1;
                    partDialogMsg.textContent = isDelete
                        ? (isLastSection
                            ? `Xóa “${action.title}”? Toàn bộ ${Number(action.qCount || 0)} câu hỏi trong phần này cũng sẽ bị xóa.`
                            : `Xóa “${action.title}”? Các câu hỏi trong phần này sẽ chuyển sang phần đầu tiên.`)
                        : 'Nhập tên phần nếu muốn (không bắt buộc). Để trống sẽ hiển thị mặc định theo số phần.';
                }
                if (partFieldLabel) partFieldLabel.hidden = isDelete;
                if (partPrefix) partPrefix.textContent = `Phần ${partNo}`;
                if (partInput) {
                    partInput.value = isRename ? extractOptionalSuffix(action.title) : '';
                }
                if (partConfirm) {
                    partConfirm.disabled = false;
                    partConfirm.textContent = isDelete ? 'Xóa phần' : (isRename ? 'Lưu' : 'Thêm phần');
                    partConfirm.classList.toggle('is-danger', isDelete);
                }
                partDialog.hidden = false;
                if (!isDelete && partInput) {
                    partInput.focus();
                    partInput.select();
                }
            };

            const closePartDialog = () => {
                if (partDialog) partDialog.hidden = true;
                state.examPartDialogAction = null;
            };

            document.getElementById('snExamAddPart')?.addEventListener('click', async () => {
                if (state.stage !== 'list' || state.archived) return;
                const addBtn = document.getElementById('snExamAddPart');
                if (addBtn) addBtn.disabled = true;
                try {
                    const res = await fetch(fullPageHost.dataset.addSectionUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': cfg.csrf,
                        },
                        body: JSON.stringify({ title: '' }),
                    });
                    const json = await res.json();
                    if (!res.ok || !json.ok) {
                        throw new Error(json.message || 'Không thể thêm phần thi.');
                    }
                    if (Array.isArray(json.exam?.sections)) {
                        state.examSections = json.exam.sections.map((s) => ({ id: String(s.id), title: String(s.title || '') }));
                    }
                    renderDrawer();
                    const newest = state.examSections[state.examSections.length - 1];
                    if (newest) {
                        const newPartEl = bodyEl.querySelector(`[data-part-id="${CSS.escape(newest.id)}"]`);
                        newPartEl?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        newPartEl?.querySelector('[data-part-inline-name]')?.focus();
                    }
                } catch (err) {
                    showToast('error', err.message || 'Không thể thêm phần thi.');
                    if (addBtn) addBtn.disabled = false;
                }
            });

            const saveInlinePartName = async (input) => {
                const secId = input.dataset.partInlineName;
                const secIdx = Number(input.dataset.partIndex || 0);
                const suffix = (input.value || '').trim();
                const expectedTitle = suffix !== '' ? `Phần ${secIdx + 1} · ${suffix}` : `Phần ${secIdx + 1}`;
                const currentSec = state.examSections.find((s) => s.id === secId);
                if (!currentSec || currentSec.title === expectedTitle) return;
                try {
                    const res = await fetch(fullPageHost.dataset.updateSectionUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': cfg.csrf,
                        },
                        body: JSON.stringify({ action: 'rename', section_id: secId, title: suffix }),
                    });
                    const json = await res.json();
                    if (res.ok && json.ok && Array.isArray(json.sections)) {
                        state.examSections = json.sections.map((s) => ({ id: String(s.id), title: String(s.title || '') }));
                    } else {
                        currentSec.title = expectedTitle;
                    }
                } catch {
                    showToast('error', 'Không thể cập nhật tên phần thi.');
                }
            };

            bodyEl.addEventListener('focusout', (ev) => {
                const nameInput = ev.target.closest('[data-part-inline-name]');
                if (nameInput) saveInlinePartName(nameInput);
            });

            bodyEl.addEventListener('keydown', (ev) => {
                const nameInput = ev.target.closest('[data-part-inline-name]');
                if (nameInput && ev.key === 'Enter') {
                    ev.preventDefault();
                    nameInput.blur();
                }
            });

            const deleteExamPartById = async (secId) => {
                try {
                    const res = await fetch(fullPageHost.dataset.updateSectionUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': cfg.csrf,
                        },
                        body: JSON.stringify({ action: 'delete', section_id: secId }),
                    });
                    const json = await res.json();
                    if (!res.ok || !json.ok) {
                        throw new Error(json.message || 'Không thể xóa phần thi.');
                    }
                    if (Array.isArray(json.sections)) {
                        state.examSections = json.sections.map((s) => ({ id: String(s.id), title: String(s.title || '') }));
                    }
                    state.examEmptyErrors.delete(secId);
                    await fetchList();
                    renderDrawer();
                } catch (err) {
                    showToast('error', err.message || 'Không thể xóa phần thi.');
                }
            };

            bodyEl.addEventListener('click', (ev) => {
                if (state.stage !== 'list' || state.archived) return;
                const delBtn = ev.target.closest('[data-part-delete]');
                if (delBtn) {
                    const qCount = Number(delBtn.dataset.partQcount || 0);
                    if (qCount === 0) {
                        deleteExamPartById(delBtn.dataset.partDelete);
                        return;
                    }
                    openPartDialog({
                        type: 'delete',
                        id: delBtn.dataset.partDelete,
                        title: delBtn.dataset.partTitle || '',
                        qCount,
                    });
                }
            });

            partCancel?.addEventListener('click', closePartDialog);
            partDialog?.addEventListener('click', (ev) => {
                if (ev.target === partDialog) closePartDialog();
            });

            partConfirm?.addEventListener('click', async () => {
                const action = state.examPartDialogAction;
                if (!action) return;
                if (partError) partError.hidden = true;
                partConfirm.disabled = true;
                try {
                    const url = action.type === 'add'
                        ? fullPageHost.dataset.addSectionUrl
                        : fullPageHost.dataset.updateSectionUrl;
                    const payload = action.type === 'add'
                        ? { title: (partInput?.value || '').trim() }
                        : { action: action.type, section_id: action.id, title: (partInput?.value || '').trim() };
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': cfg.csrf,
                        },
                        body: JSON.stringify(payload),
                    });
                    const json = await res.json();
                    if (!res.ok || !json.ok) {
                        throw new Error(json.message || 'Không thể cập nhật phần thi.');
                    }
                    if (action.type === 'add' && Array.isArray(json.exam?.sections)) {
                        state.examSections = json.exam.sections.map((s) => ({ id: String(s.id), title: String(s.title || '') }));
                    } else if (Array.isArray(json.sections)) {
                        state.examSections = json.sections.map((s) => ({ id: String(s.id), title: String(s.title || '') }));
                    }
                    if (action.type === 'delete') {
                        state.examEmptyErrors.delete(action.id);
                        await fetchList();
                    }
                    closePartDialog();
                    renderDrawer();
                } catch (err) {
                    if (partError) {
                        partError.textContent = err.message || 'Không thể cập nhật phần thi.';
                        partError.hidden = false;
                    }
                    partConfirm.disabled = false;
                }
            });
        }
    }

    /* ------------------------------------------------------------------
     * Create / Edit Assessment (Bài kiểm tra / Bài thi) Modal (/nhap-bai-tap)
     * ------------------------------------------------------------------ */
    const assessCfg = window.SN_EXERCISE_ASSESSMENT_CONFIG;
    const assessModal = document.getElementById('snExAssessmentModal');
    const assessForm = document.getElementById('snExAssessmentForm');
    if (assessCfg && assessModal && assessForm) {
        const titleHeading = document.getElementById('snExAssessModalTitle');
        const idInp = document.getElementById('snExAssessId');
        const kindSel = document.getElementById('snExAssessKind');
        const titleInp = document.getElementById('snExAssessTitle');
        const typeSel = document.getElementById('snExAssessType');
        const durInp = document.getElementById('snExAssessDuration');
        const passInp = document.getElementById('snExAssessPass');
        const attemptsSel = document.getElementById('snExAssessAttempts');
        const warnEl = document.getElementById('snExAssessLimitWarn');
        const saveBtn = document.getElementById('snExAssessSaveBtn');
        let originalKind = 'test';
        let assessSaving = false;

        const syncAssessLimit = () => {
            const chosenKind = kindSel?.value === 'exam' ? 'exam' : 'test';
            const isEdit = Boolean(idInp?.value);
            const otherExams = Number(assessCfg.examCount || 0) - (isEdit && originalKind === 'exam' ? 1 : 0);
            const maxExams = Number(assessCfg.maxExams || 3);
            const blocked = chosenKind === 'exam' && otherExams >= maxExams;

            if (titleInp && !isEdit) {
                titleInp.placeholder = chosenKind === 'exam'
                    ? 'VD: Bài thi giữa kỳ / cuối khóa'
                    : 'VD: Bài kiểm tra bài 3';
            }

            if (warnEl) {
                warnEl.hidden = !blocked;
                warnEl.textContent = blocked
                    ? `Chương trình đã đủ ${maxExams} bài thi. Hãy chọn Bài kiểm tra hoặc xóa bớt bài thi cũ.`
                    : '';
            }
            if (saveBtn) {
                saveBtn.disabled = assessSaving || blocked || !(titleInp?.value || '').trim();
                if (!assessSaving) {
                    saveBtn.textContent = isEdit
                        ? 'Lưu thay đổi'
                        : (chosenKind === 'exam' ? 'Tạo bài thi' : 'Tạo bài kiểm tra');
                }
            }
        };

        const openAssessModal = (editData = null, defaultKind = null) => {
            const isEdit = Boolean(editData && editData.id);
            const fallbackKind = defaultKind === 'exam' || (!defaultKind && assessCfg.defaultKind === 'exam')
                ? 'exam'
                : 'test';
            originalKind = isEdit ? (editData.kind === 'exam' ? 'exam' : 'test') : fallbackKind;
            if (titleHeading) {
                titleHeading.textContent = isEdit
                    ? 'Chỉnh sửa & đổi phân loại'
                    : (fallbackKind === 'exam' ? 'Tạo bài thi mới' : 'Tạo bài kiểm tra mới');
            }
            if (idInp) idInp.value = isEdit ? String(editData.id) : '';
            if (kindSel) kindSel.value = originalKind;
            if (titleInp) titleInp.value = isEdit ? String(editData.title || '') : '';
            if (typeSel) typeSel.value = isEdit ? String(editData.examType || 'midterm') : 'midterm';
            if (durInp) durInp.value = isEdit ? String(editData.duration || 60) : '60';
            if (passInp) passInp.value = isEdit ? String(editData.passScore ?? 50) : '50';
            if (attemptsSel) attemptsSel.value = isEdit ? String(editData.maxAttempts ?? 1) : '1';

            assessModal.hidden = false;
            assessModal.setAttribute('aria-hidden', 'false');
            syncAssessLimit();
            window.setTimeout(() => titleInp?.focus(), 40);
        };

        const closeAssessModal = () => {
            if (assessSaving) return;
            assessModal.hidden = true;
            assessModal.setAttribute('aria-hidden', 'true');
        };

        kindSel?.addEventListener('change', syncAssessLimit);
        titleInp?.addEventListener('input', syncAssessLimit);

        document.addEventListener('click', (e) => {
            const newBtn = e.target.closest('[data-ex-assessment-new]');
            if (newBtn) {
                e.preventDefault();
                openAssessModal(null, newBtn.dataset.defaultKind || assessCfg.defaultKind || 'test');
                return;
            }
            const editBtn = e.target.closest('[data-ex-assessment-edit]');
            if (editBtn) {
                e.preventDefault();
                openAssessModal({
                    id: editBtn.dataset.assessmentId,
                    title: editBtn.dataset.title,
                    kind: editBtn.dataset.assessmentKind,
                    examType: editBtn.dataset.examType,
                    duration: editBtn.dataset.duration,
                    passScore: editBtn.dataset.passScore,
                    maxAttempts: editBtn.dataset.maxAttempts,
                });
                return;
            }
            if (e.target.closest('[data-ex-assess-close]')) {
                e.preventDefault();
                closeAssessModal();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !assessModal.hidden) {
                closeAssessModal();
            }
        });

        assessForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (assessSaving) return;
            const titleVal = (titleInp?.value || '').trim();
            if (!titleVal) {
                showToast('error', 'Vui lòng nhập tên bài.');
                titleInp?.focus();
                return;
            }

            assessSaving = true;
            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.textContent = 'Đang lưu...';
            }

            try {
                const resp = await fetch(assessCfg.saveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': assessCfg.csrf || cfg.csrf || '',
                    },
                    body: JSON.stringify({
                        program_id: assessCfg.programId,
                        assessment_id: idInp?.value ? Number(idInp.value) : null,
                        title: titleVal,
                        assessment_kind: kindSel?.value === 'exam' ? 'exam' : 'test',
                        exam_type: typeSel?.value || 'midterm',
                        duration_minutes: Math.max(1, Number(durInp?.value || 60)),
                        pass_score: Math.max(0, Math.min(100, Number(passInp?.value || 50))),
                        max_attempts: Math.max(0, Number(attemptsSel?.value ?? 1)),
                    }),
                });
                const json = await resp.json().catch(() => ({}));
                if (!resp.ok || !json.ok) {
                    const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
                    showToast('error', firstErr || json.message || 'Không thể lưu bài.');
                    assessSaving = false;
                    syncAssessLimit();
                    return;
                }

                showToast('success', json.message || 'Đã lưu thành công.');
                window.location.href = json.redirect_url || window.location.href;
            } catch {
                showToast('error', 'Lỗi kết nối khi lưu bài.');
                assessSaving = false;
                syncAssessLimit();
            }
        });
    }
})();
