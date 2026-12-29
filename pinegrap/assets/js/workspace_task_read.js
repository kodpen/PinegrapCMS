/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task opened to read in the task drawer, and New task's short
 * form.
 *
 * taskDrawer.render() of assets/js/workspace.js builds today's form and then
 * hands it here with its helpers (readHelpers()):
 *   PGWsTaskRead.page(drawer, task, helpers)
 *     An existing task: the form is kept hidden and a page is drawn over it:
 *     the number and the status control in the head; the cover, the channel
 *     link, the label chips, the title changed in place and one value chip
 *     a value the task holds, with "Add" opening "Add to the task" for the
 *     rest; the channel's own fields in the part "Fields" with their
 *     controls in place (workspace_task_fields.js); the description as it
 *     reads with its checklist ticked in place,
 *     then the parts folded under their names. A chip opens its picker
 *     under the chips, writes the hidden form's field and saves the whole
 *     task with ws_task_save, as the form did, so the checks, the clashes
 *     asked about and the store's refusals stay the form's. The page is
 *     then drawn again from the stored task; a refusal puts the old value
 *     back and says the store's sentence under the chips.
 *   PGWsTaskRead.again(drawer, taskId, key)
 *     The page of a task whose status changed, read and drawn again with the
 *     words being written; key is the control that takes the focus. False
 *     where the drawer shows something else.
 *   PGWsTaskRead.newForm(drawer, body, helpers)
 *     New task: the title, a quiet description line and chips (the people,
 *     "Due date", the column it starts in, "Add" with what the old "More"
 *     held); the chips write the hidden form, "Create the task" sends it.
 *     A channel with fields gets the task page's part "Fields" under the
 *     chips; its values are kept and go with the task (field_values).
 *
 * On a phone a picker is a sheet from the bottom edge and a Back arrow takes
 * Close's place (backend.src.css, .ws-tr). Served minified inside
 * assets/js/workspace.min.js (pg_js_bundles(), includes/fn/output.php);
 * after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var STATUS_TONES = { todo: 'gray', doing: 'blue', waiting: 'amber', done: 'teal', cancelled: 'rose' };
    var PRIORITY_TONES = { low: 'gray', normal: 'gray', high: 'amber', urgent: 'rose' };
    var LANG = (document.documentElement && document.documentElement.lang) || undefined;

    // What the next drawing of the page shows (a saved note, a refusal, the
    // focus): set just before the drawer draws itself again.
    var next = null;
    // The parts left open, kept while the same task is drawn again.
    var opened = { task: 0, keys: {} };
    // The open picker: { box, scrim, anchor, opener, onClose }.
    var picker = null;
    // The number of the latest value save sent: only its answer draws the
    // page, so an earlier save answered late never draws over a later one.
    var saves = 0;

    // ── Days (pure) ──────────────────────────────────────────────────────

    // A date counted in UTC as YYYY-MM-DD.
    function isoDay(date) {
        return date.toISOString().slice(0, 10);
    }

    // The day so many days after (before, when negative) a YYYY-MM-DD.
    function shiftDay(iso, days) {
        var part = String(iso).split('-');

        return isoDay(new Date(Date.UTC(+part[0], +part[1] - 1, +part[2] + days)));
    }

    // The quick dates over the month of "Starts" and "Due": today, tomorrow,
    // the Monday of next week (tomorrow's on a Sunday) and no date ('').
    function quickDays(today) {
        var part = String(today).split('-');
        var weekday = (new Date(Date.UTC(+part[0], +part[1] - 1, +part[2])).getUTCDay() + 6) % 7;

        return [
            { key: 'today', iso: today },
            { key: 'tomorrow', iso: shiftDay(today, 1) },
            { key: 'next_week', iso: shiftDay(today, 7 - weekday) },
            { key: 'none', iso: '' }
        ];
    }

    // The 42 days of a month's sheet, Monday first; month counts from 0.
    function monthDays(year, month) {
        var lead = (new Date(Date.UTC(year, month, 1)).getUTCDay() + 6) % 7;
        var days = [];

        for (var i = 0; i < 42; i++) {
            var date = new Date(Date.UTC(year, month, 1 - lead + i));

            days.push({ iso: isoDay(date), day: date.getUTCDate(), inMonth: date.getUTCMonth() === month });
        }

        return days;
    }

    // The reader's day as the server counts it (their own time zone, else the
    // site's), so "Today" here is the list's; the browser's without it.
    function localToday(h) {
        var now = new Date();

        if (h && h.today && h.today()) {
            return h.today();
        }

        return isoDay(new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate())));
    }

    function dateName(iso, options) {
        try {
            return new Date(iso + 'T00:00:00Z').toLocaleDateString(LANG, Object.assign({ timeZone: 'UTC' }, options));
        } catch (error) {
            return iso;
        }
    }

    // "Mon 16.11" ("Mon 11/16" with the month first), as the list's rows
    // write a day.
    function dayText(iso) {
        return dateName(iso, { weekday: 'short' }) + ' ' + window.PGWsDates.text(Date.parse(iso + 'T12:00:00Z') / 1000, 'day', 'UTC');
    }

    // A time field's "16:05" on the site's clock; '' for none.
    function clockText(value) {
        return window.PGWsDates.clock(value ? value.slice(0, 5) : '');
    }

    // ── The chips and "Add to the task" (pure) ───────────────────────────

    // The tiles "Add to the task" can list, in the drawing's order: the
    // key, its icon tile and the text key of its name.
    var ADD_TILES = [
        { key: 'people', icon: 'bi-people', tone: 'blue', text: 'people' },
        { key: 'labels', icon: 'bi-tag', tone: 'violet', text: 'lb_labels' },
        { key: 'cover', icon: 'bi-image', tone: 'amber', text: 'tr_cover' },
        { key: 'file', icon: 'bi-paperclip', tone: 'blue', text: 'tr_tile_file' },
        { key: 'checklist', icon: 'bi-check2-square', tone: 'lime', text: 'tr_tile_checklist' },
        { key: 'start', icon: 'bi-calendar-plus', tone: 'teal', text: 'tr_tile_start' },
        { key: 'remind', icon: 'bi-bell', tone: 'amber', text: 'tr_tile_reminder' },
        { key: 'repeat', icon: 'bi-arrow-repeat', tone: 'teal', text: 'tr_repeat' },
        { key: 'estimate', icon: 'bi-stopwatch', tone: 'gray', text: 'tr_estimate' },
        { key: 'priority', icon: 'bi-flag', tone: 'rose', text: 'tr_tile_priority' },
        { key: 'department', icon: 'bi-building', tone: 'gray', text: 'department' },
        { key: 'refs', icon: 'bi-link-45deg', tone: 'blue', text: 'tr_tile_record' },
        { key: 'links', icon: 'bi-diagram-3', tone: 'violet', text: 'tr_tile_dependency' },
        { key: 'approval', icon: 'bi-patch-check', tone: 'lime', text: 'tr_approval' },
        { key: 'assistant', icon: 'bi-stars', tone: 'violet', text: 'tr_tile_assistant' },
        { key: 'time', icon: 'bi-stopwatch', tone: 'teal', text: 'tt_title' }
    ];

    // The chips a task gives, in the drawing's order: people, due, priority,
    // starts, estimate, repeat, remind, department. Normal priority shows
    // none; without a due date who may change the task gets the dashed "Due
    // date" in its place, and "Add" last. The channel's own fields stand in
    // the part "Fields" (fieldCells()), never as chips.
    // facts: { repeat, remind, editable }.
    function chipKeys(task, facts) {
        var keys = [];

        if ((task.assignees || []).length) {
            keys.push('people');
        }

        if (task.due_date) {
            keys.push('due');
        } else if (facts.editable) {
            keys.push('due-add');
        }

        if (task.priority && (task.priority !== 'normal')) {
            keys.push('priority');
        }

        if (task.start_date) {
            keys.push('start');
        }

        if (task.estimate_label) {
            keys.push('estimate');
        }

        if (facts.repeat) {
            keys.push('repeat');
        }

        if (facts.remind) {
            keys.push('remind');
        }

        if (task.department) {
            keys.push('department');
        }

        if (facts.editable) {
            keys.push('add');
        }

        return keys;
    }

    // The due chip's tone: "late" past the day, "soon" today and tomorrow;
    // a finished task's day is plain.
    function dueTone(task, today) {
        if (!task.due_date || (task.open === false)) {
            return '';
        }

        if (task.overdue) {
            return 'late';
        }

        return (task.due_date <= shiftDay(today, 1)) ? 'soon' : '';
    }

    // Whether the task holds what a tile adds. facts: { repeat, refs }.
    function tileHeld(task, key, facts) {
        var links = task.links;
        var list = task.checklist || {};

        switch (key) {
            case 'people': return !!(task.assignees || []).length;
            case 'labels': return !!(task.labels || []).length;
            case 'cover': return !!task.cover;
            case 'file': return !!(task.files || []).length;
            case 'checklist': return !!(list.own_count || list.message);
            case 'start': return !!task.start_date;
            case 'remind': return !!task.remind_label;
            case 'repeat': return !!facts.repeat;
            case 'estimate': return !!task.estimate_label;
            case 'priority': return !!task.priority && (task.priority !== 'normal');
            case 'department': return !!task.department;
            case 'refs': return (facts.refs || 0) > 0;
            case 'links': return links ? !!((links.blocked_by || []).length || (links.blocks || []).length) : !!(task.blocked_by || []).length;
            case 'approval': return !!(task.approvals && (task.approvals.items || []).length);
            // Asked in a note, or taken back since: its answers and cards
            // still stand there.
            case 'assistant': return !!task.delegate_name || !!((task.delegation && task.delegation.runs) || []).length;
            case 'time': return !!(task.time && ((task.time.total > 0) || (task.time.timer && task.time.timer.here)));
        }

        return false;
    }

    // The tiles of "Add to the task": what the page offers here (facts.offer)
    // and the task does not hold yet.
    function addTiles(task, facts) {
        return ADD_TILES.filter(function (tile) {
            return !!(facts.offer || {})[tile.key] && !tileHeld(task, tile.key, facts);
        });
    }

    // The part "Fields": one cell a channel field in the window's order,
    // empty or not; who may not change the task reads it as text ("—" when
    // empty). Who manages the channel gets "Edit fields" (edit) and, under
    // the limit, the dashed "Add a field" (add); a channel with no field
    // draws no part and gives them the tile "New field" in "Add" (fresh).
    // facts: { editable, max }.
    function fieldCells(task, facts) {
        var drawer = task.field_drawer || null;
        var rows = (drawer && drawer.rows) || [];
        var manage = !!(drawer && drawer.manage);
        var cells = rows.map(function (row) {
            var text = String(row.text || '');

            return { key: 'tf-' + row.id, id: row.id, name: row.name, type: row.type, read: !facts.editable, text: text || '\u2014', row: row };
        });

        return {
            cells: cells,
            edit: manage && (cells.length > 0),
            add: manage && (cells.length > 0) && (cells.length < (facts.max || 0)),
            fresh: manage && !!facts.editable && !cells.length
        };
    }

    // ── The parts under the description (pure) ───────────────────────────

    // The parts a task holds something in, in today's order: Files, Tagged
    // records, Assistant, Time spent, Dependencies, Customer approval, the
    // survey answer, Notes. facts: { refs }.
    function partKeys(task, facts) {
        var keys = [];
        var held = function (key) { return tileHeld(task, key, facts); };

        if ((task.files || []).length) {
            keys.push('files');
        }

        ['refs', 'assistant', 'time', 'links', 'approval'].forEach(function (key) {
            if (held(key)) {
                keys.push(key);
            }
        });

        if (task.feedback) {
            keys.push('feedback');
        }

        if ((task.notes || []).length) {
            keys.push('notes');
        }

        return keys;
    }

    // What stands beside a part's heading: the time logged, else how many it
    // holds; '' for nothing. A part whose figure is not the task's own has
    // none here (Tagged records, the survey answer).
    function partFigure(task, key) {
        switch (key) {
            case 'files': return (task.files || []).length || '';
            case 'time': return (task.time ? task.time.total_label : task.time_label) || '';
            case 'links': return (task.blocked_by || []).length || '';
            case 'approval': return ((task.approvals && task.approvals.items) || []).length || '';
            case 'notes': return (task.notes || []).length || '';
        }

        return '';
    }

    // The tiles of "Files": the cover's first and marked, then the rest in
    // the task's order; a picture shows its copy, another file its
    // extension (four letters at most).
    function fileTiles(task) {
        var files = (task.files || []).slice();
        var cover = files.filter(function (file) { return !!file.cover; });

        return cover.concat(files.filter(function (file) { return !file.cover; })).map(function (file) {
            var parts = String(file.name || '').split('.');
            var ext = (!file.thumb && (parts.length > 1)) ? parts.pop().slice(0, 4).toUpperCase() : '';

            return { id: file.id, name: file.name, cover: !!file.cover, thumb: file.thumb || '', ext: ext, file: file };
        });
    }

    // The foot's one button: the task's next step, for who may change it.
    function footStep(task, editable) {
        if (!editable || (task.open === false) || (task.status === 'done') || (task.status === 'cancelled')) {
            return null;
        }

        if (task.status === 'todo') {
            return { status: 'doing', text: 'start_work', icon: 'bi-play-fill', look: 'fill' };
        }

        return { status: 'done', text: 'mark_done', icon: 'bi-check2', look: 'done' };
    }

    // The notes shown: the two newest (the list comes oldest first), or all.
    function notesShown(notes, all) {
        var list = notes || [];

        return (all || (list.length <= 2)) ? list.slice() : list.slice(-2);
    }

    // ── New task (pure) ──────────────────────────────────────────────────

    // The tiles of New task's "Add": what today's "More" held.
    var NEW_TILES = [
        { key: 'start', icon: 'bi-calendar-plus', tone: 'teal', text: 'tr_tile_start' },
        { key: 'remind', icon: 'bi-bell', tone: 'amber', text: 'tr_tile_reminder' },
        { key: 'repeat', icon: 'bi-arrow-repeat', tone: 'teal', text: 'tr_repeat' },
        { key: 'estimate', icon: 'bi-stopwatch', tone: 'gray', text: 'tr_estimate' },
        { key: 'priority', icon: 'bi-flag', tone: 'rose', text: 'tr_tile_priority' },
        { key: 'department', icon: 'bi-building', tone: 'gray', text: 'department' },
        { key: 'channel', icon: 'bi-hash', tone: 'blue', text: 'post_card_in' },
        { key: 'refs', icon: 'bi-link-45deg', tone: 'blue', text: 'tr_tile_record' }
    ];

    // New task's chips, from the form's values: the people (dashed with
    // nobody chosen), "Due date" (dashed until a day is chosen), the column
    // the task starts in, every value set from "Add" in the page's order,
    // then "Add". The channel stands in the head. facts: { repeat, remind }.
    function newChipKeys(values, facts) {
        var keys = [(values.assignees || []).length ? 'people' : 'people-add', values.due_date ? 'due' : 'due-add', 'column'];

        if (values.priority && (values.priority !== 'normal')) {
            keys.push('priority');
        }

        if (values.start_date) {
            keys.push('start');
        }

        if (values.estimate_minutes > 0) {
            keys.push('estimate');
        }

        if (facts.repeat) {
            keys.push('repeat');
        }

        if (facts.remind) {
            keys.push('remind');
        }

        if (values.department_id) {
            keys.push('department');
        }

        if ((values.refs || []).length) {
            keys.push('refs');
        }

        keys.push('add');

        return keys;
    }

    // The tiles of New task's "Add": what the form offers (facts.offer) and
    // is not set yet. facts: { offer, repeat, remind }.
    function newTiles(values, facts) {
        var held = {
            start: !!values.start_date,
            remind: !!facts.remind,
            repeat: !!facts.repeat,
            estimate: values.estimate_minutes > 0,
            priority: !!values.priority && (values.priority !== 'normal'),
            department: !!values.department_id,
            channel: !!values.channel_id,
            refs: !!(values.refs || []).length
        };

        return NEW_TILES.filter(function (tile) {
            return !!(facts.offer || {})[tile.key] && !held[tile.key];
        });
    }

    // ── The picker under a value ─────────────────────────────────────────

    function closePicker(keepFocus) {
        if (!picker) {
            return;
        }

        var open = picker;

        picker = null;
        document.removeEventListener('mousedown', outside, true);
        open.box.remove();
        open.scrim.remove();
        open.anchor.classList.remove('is-open');
        open.opener.setAttribute('aria-expanded', 'false');

        if (open.onClose) {
            open.onClose();
        } else if (!keepFocus && document.body.contains(open.opener)) {
            open.opener.focus();
        }
    }

    function outside(event) {
        if (picker && !picker.box.contains(event.target) && !picker.opener.contains(event.target)) {
            closePicker(true);
        }
    }

    // Esc closes the picker and leaves the drawer open; the arrows move
    // between a menu's rows.
    function pickerKeys(event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closePicker();
            return;
        }

        if ((event.key !== 'ArrowDown') && (event.key !== 'ArrowUp')) {
            return;
        }

        var items = Array.prototype.slice.call(picker.box.querySelectorAll('[data-ws-tr-opt]'));

        if (!items.length || event.target.closest('.ws-tr-month')) {
            return;
        }

        var at = items.indexOf(document.activeElement);

        event.preventDefault();
        items[(event.key === 'ArrowDown') ? Math.min(at + 1, items.length - 1) : Math.max(at - 1, 0)].focus();
    }

    function openPicker(ctx, anchor, opener, fill, wide) {
        closePicker(true);

        var box = ctx.h.el('div', 'ws-tr-pick' + (wide ? ' is-' + ((wide === true) ? 'wide' : wide) : ''));
        var scrim = ctx.h.el('div', 'ws-tr-scrim');

        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', opener.getAttribute('data-ws-tr-name') || '');
        anchor.appendChild(scrim);
        anchor.appendChild(box);
        anchor.classList.add('is-open');
        opener.setAttribute('aria-expanded', 'true');
        picker = { box: box, scrim: scrim, anchor: anchor, opener: opener, onClose: null };
        fill(box, picker);
        box.addEventListener('keydown', pickerKeys);
        scrim.addEventListener('click', function () { closePicker(); });
        document.addEventListener('mousedown', outside, true);

        var first = box.querySelector('[data-ws-tr-first]') || box.querySelector('.ws-tr-search') || box.querySelector('[data-ws-tr-day][tabindex="0"]')
            || box.querySelector('[data-ws-tr-opt].is-on') || box.querySelector('[data-ws-tr-opt], input, select, button');

        if (first) {
            first.focus();
        }
    }

    // A menu row: a dot or a pill, the words, a check on the current one.
    function option(ctx, content, on, choose) {
        var row = ctx.h.el('button', 'ws-tr-opt' + (on ? ' is-on' : ''));

        row.type = 'button';
        row.setAttribute('data-ws-tr-opt', '');
        row.setAttribute('aria-pressed', on ? 'true' : 'false');
        row.appendChild(content);
        row.appendChild(ctx.h.icon('bi-check-lg', 'ws-tr-opt-check'));
        row.addEventListener('click', choose);

        return row;
    }

    function dotText(ctx, tone, text) {
        var span = ctx.h.el('span', 'ws-tr-dot pg-tone-' + tone);

        span.appendChild(document.createTextNode(text));

        return span;
    }

    function pill(ctx, key) {
        var label = (ctx.h.boot().priorities || {})[key] || key;

        return ctx.h.el('span', 'pg-pill pg-tone-' + (PRIORITY_TONES[key] || 'gray'), label);
    }

    // ── Saving one value ─────────────────────────────────────────────────

    // Whether the drawer still shows the task a page was drawn for: an
    // answer that comes back after another task or New task was opened in
    // the shared drawer draws nothing over it.
    function stillShown(drawer, taskId) {
        return !!(drawer.task && (drawer.task.id === taskId));
    }

    // Whether the description or a note is open to be written: the page is
    // not drawn again under it by something that ends on its own.
    function writing(drawer) {
        return !!drawer.node.querySelector('.is-writing');
    }

    // A file tagged in the store while words are being written: the task the
    // page holds gets its tag too, and the description saved next carries it
    // (withLateFiles()), or that save would take the file off again.
    function lateFile(drawer, fileId, name) {
        var token = '<#file:' + fileId + '>';
        var ref = { token: token, type: 'file', id: fileId, label: name, icon: 'bi-file-earmark' };
        var text = String(drawer.task.description || '').replace(/\s+$/, '');

        drawer.task.description = text + (text ? '\n' : '') + token;
        drawer.task.refs = (drawer.task.refs || []).concat([ref]);
        drawer.refs.push(ref);
        drawer.lateFiles = (drawer.lateFiles || []).concat([token]);
    }

    function withLateFiles(description, tokens) {
        return (tokens || []).reduce(function (text, token) {
            return (text.indexOf(token) !== -1) ? text : text.replace(/\s+$/, '') + (text ? '\n' : '') + token;
        }, String(description || ''));
    }

    // The tags of the files that came in while the words are written: those
    // known already and those only the newer description holds.
    function filesCame(before, after, late) {
        return (String(after || '').match(/<#file:\d+>/g) || []).reduce(function (tokens, token) {
            return ((String(before || '').indexOf(token) !== -1) || (tokens.indexOf(token) !== -1)) ? tokens : tokens.concat([token]);
        }, late || []);
    }

    // The words on the page no save has stored, carried over a drawing of it:
    // a title typed, a note begun and the description's open box itself, with
    // its caret, its tags and the files that came in meanwhile, those of the
    // task drawn next among them. Only what ends the writing (its save, its
    // "Cancel") leaves the box behind: state.writing false.
    function wordsKept(ctx, task, state) {
        var area = ctx.body.querySelector('textarea.ws-tr-title');
        var typed = area ? area.value.replace(/\s+/g, ' ').trim() : '';
        var kept = { title: '', sent: '', note: null, box: null };

        if ((typed !== '') && (typed !== ctx.task.title) && (typed !== task.title) && !(state.saved && (state.focus === 'title'))) {
            kept.title = typed;
            kept.sent = area.wsTrSent || '';
        }

        if (state.focus !== 'note') {
            kept.note = ctx.drawer.node.querySelector('.drawer-footer .ws-tr-note-write');
        }

        if ((state.writing !== false) && ctx.body.querySelector('.ws-tr-desc.is-writing')) {
            var field = ctx.drawer.fields.description;
            var typing = field.input.contains(document.activeElement);
            var selection = typing ? window.getSelection() : null;
            var range = selection ? (selection.rangeCount ? selection.getRangeAt(0) : null) : (field.rich ? field.rich.savedRange : null);

            // The box leaves the page for a moment, which moves a live range
            // out of it: its ends are held apart.
            kept.field = field;
            kept.box = field.input.closest('.ws-desc-field');
            kept.late = filesCame(ctx.drawer.task.description, task.description, ctx.drawer.lateFiles);
            kept.focused = typing;
            kept.scroll = field.input.scrollTop;
            kept.caret = (range && field.input.contains(range.startContainer) && field.input.contains(range.endContainer))
                ? [range.startContainer, range.startOffset, range.endContainer, range.endOffset] : null;
        }

        return kept;
    }

    // The focus in the carried box, at the caret it had.
    function caretBack(kept) {
        var input = kept.field.input;

        input.focus({ preventScroll: true });

        if (kept.caret) {
            window.getSelection().setBaseAndExtent(kept.caret[0], kept.caret[1], kept.caret[2], kept.caret[3]);
        }

        input.scrollTop = kept.scroll;
    }

    function redraw(ctx, task, state) {
        state.scroll = ctx.body.scrollTop;
        state.kept = wordsKept(ctx, task, state);
        next = state;
        closePicker(true);
        ctx.drawer.render(task, {});
    }

    // The chip shows its new value, quiet, beside a small spinner; a value
    // chosen from "Add to the task" shows it on "Add".
    function busy(ctx, key, shown) {
        var wrap = ctx.body.querySelector('[data-ws-tr-row="' + key + '"]')
            || ((ctx.pickers && ctx.pickers[key]) ? ctx.body.querySelector('[data-ws-tr-row="add"]') : null);
        var value = wrap && wrap.querySelector('.ws-tr-v');

        if (!value) {
            return;
        }

        if (shown !== undefined) {
            ctx.h.clear(value).appendChild(document.createTextNode(shown));
        }

        value.className = 'ws-tr-v is-busy';
        value.appendChild(ctx.h.el('span', 'ws-tr-spin'));
    }

    // The files whose tags a changed description no longer holds: named with
    // the save, since the form's list of records still holds them and "Files"
    // offers no other way to take one off (ws_task_refs_without_files()).
    function filesOut(before, after) {
        return (String(before || '').match(/<#file:\d+>/g) || []).filter(function (token) {
            return String(after || '').indexOf(token) === -1;
        }).map(function (token) { return parseInt(token.slice(7, -1), 10); });
    }

    // A save that stored nothing: the page is drawn from the task as it was,
    // its form with it, and the words being written stay. The next save does
    // not open the picker this one was chosen in.
    function notSaved(ctx, key, text) {
        ctx.reopen = '';
        redraw(ctx, ctx.task, { why: text ? { key: key, text: text } : null, focus: key });
    }

    // Why words were not saved after a clash question, for the line under
    // them; a value chosen just goes back, the question has said why.
    function clashText(key, check) {
        return ((key === 'title') || (key === 'description'))
            ? (check.items || []).map(function (item) { return item.message; }).join(' ') : '';
    }

    // The store's sentence; a request that never arrived has only the
    // browser's own words, in no language of the panel.
    function refusalText(h, error) {
        return (error && error.message && !(error instanceof TypeError)) ? error.message : h.t('error_generic');
    }

    // Saves the hidden form as it stands, the form's way, after one of its
    // fields was written; draws the page again from the stored task.
    function saveValue(ctx, key, shown, force) {
        // New task saves nothing until "Create the task": its chips are
        // drawn again from the form.
        if (ctx.fresh) {
            ctx.fresh(key);
            return;
        }

        var h = ctx.h;
        var task = ctx.task;
        var data = ctx.drawer.values();
        var draft = ctx.drawer.fields.description.draft;

        if (data.title === '') {
            notSaved(ctx, key, h.t('title_required'));
            return;
        }

        // The form as it opened: the server writes only what was changed on it.
        data.was = ctx.drawer.valuesStart || undefined;

        // Words left as they were are not written: a file that came in
        // meanwhile is in the stored ones already.
        if (!data.was || (data.description !== data.was.description)) {
            data.description = withLateFiles(data.description, ctx.drawer.lateFiles);
            data.files_out = filesOut(task.description, data.description);
        }

        data.force = force ? 1 : 0;
        busy(ctx, key, shown);

        var mine = ++saves;

        function current() {
            return (mine === saves) && stillShown(ctx.drawer, task.id);
        }

        h.api('ws_task_save', data).then(function (result) {
            if (result.needs_confirm && !current()) {
                return;
            }

            if (result.needs_confirm) {
                if (result.check.hard && !result.check.may_override) {
                    h.ask(h.t('leave_blocks'), h.t('ok'), false, h.warningList(result.check)).then(function () {
                        if (current()) {
                            notSaved(ctx, key, clashText(key, result.check));
                        }
                    });
                    return;
                }

                h.ask(h.t('save_despite'), h.t('save_anyway'), true, h.warningList(result.check)).then(function (yes) {
                    if (yes) {
                        saveValue(ctx, key, shown, true);
                    } else if (current()) {
                        notSaved(ctx, key, clashText(key, result.check));
                    }
                });
                return;
            }

            // The words went with the form, whichever row saved it.
            if (draft) {
                draft.drop();
            }

            return h.api('ws_task_get', { task_id: task.id }).then(function (got) {
                if (current()) {
                    redraw(ctx, got.task, { saved: true, reminderCleared: !!result.reminder_cleared, focus: key, reopen: ctx.reopen || '', search: ctx.search || '', writing: false });
                }

                ctx.drawer.changed();
            });
        }).catch(function (error) {
            if (current()) {
                notSaved(ctx, key, refusalText(h, error));
            }
        });
    }

    // ── The head ─────────────────────────────────────────────────────────

    function reset(node) {
        node.classList.remove('ws-tr', 'ws-tr-new');
        Array.prototype.forEach.call(node.querySelectorAll('.ws-tr-head'), function (item) { item.remove(); });
    }

    function head(ctx) {
        var h = ctx.h;
        var task = ctx.task;
        var header = ctx.drawer.node.querySelector('.drawer-header');
        var title = header.querySelector('.drawer-title');
        var close = header.querySelector('.btn-close');
        var back = h.button('pg-icon-button ws-tr-head ws-tr-back', '', 'bi-arrow-left', h.t('tr_back'));

        back.setAttribute('data-bs-dismiss', 'drawer');
        header.insertBefore(back, title);
        title.textContent = task.number;

        var anchor = h.el('span', 'ws-tr-head ws-tr-anchor');
        var control = h.el('button', 'ws-tr-status pg-tone-' + (STATUS_TONES[task.status] || 'gray'));

        control.type = 'button';
        control.setAttribute('aria-haspopup', 'dialog');
        control.setAttribute('aria-expanded', 'false');
        control.setAttribute('data-ws-tr-key', 'status');
        control.setAttribute('data-ws-tr-name', h.t('tr_status'));
        // On a channel with its own columns the pill reads the column's
        // name, its dot in the column's tone (channel_stages.php).
        var staged = !!(task.stage_menu && task.stage_menu.length && task.stage_name);

        control.appendChild(spokenName(h, h.t('tr_status')));
        control.appendChild(h.el('span', 'ws-tr-status-dot' + (staged && task.stage_tone ? ' ws-cb-tone-' + task.stage_tone : '')));
        control.appendChild(h.el('span', 'ws-tr-status-name', staged ? task.stage_name : task.status_label));
        control.appendChild(h.icon('bi-chevron-down', 'ws-tr-caret'));
        control.disabled = !ctx.editable;
        control.addEventListener('click', function () {
            if (picker && picker.opener === control) {
                closePicker();
                return;
            }

            openPicker(ctx, anchor, control, function (box) { statusMenu(ctx, box); });
        });
        anchor.appendChild(control);
        title.after(anchor);

        var end = h.el('span', 'ws-tr-head ws-tr-head-end');

        if (ctx.state.saved) {
            var saved = h.el('span', 'ws-tr-saved');

            saved.setAttribute('role', 'status');
            saved.appendChild(h.icon('bi-check2'));
            saved.appendChild(document.createTextNode(h.t('tr_saved')));
            end.appendChild(saved);
        }

        // Today's task menu: copy the number or the link, put it off; for who
        // manages the channel, the window "Task fields" too.
        var more = h.button('pg-icon-button', '', 'bi-three-dots', h.t('tr_more_actions'));
        var extra = null;

        more.setAttribute('data-ws-tr-key', 'more');

        if (window.PGWsTaskFields && task.field_drawer && task.field_drawer.manage && task.channel_id) {
            extra = ['-', { icon: 'bi-sliders2', label: h.t('tf_title'), action: function () {
                window.PGWsTaskFields.open(task.channel_id, function () { focusOn(ctx, 'more'); });
            } }];
        }

        more.addEventListener('click', function (event) {
            var box = more.getBoundingClientRect();

            event.stopPropagation();
            // The list behind the drawer is the one of now: "Duplicate" hands
            // this function to New task as the drawer's own onSaved.
            var list = ctx.drawer.onSaved;

            // The cover and labels rows are left out: the page has its own;
            // so is "Open the task", the one open.
            h.ctxMenu(Math.max(8, box.right - 220), box.bottom + 4, h.taskMenu(task, function (savedId) {
                if (again(ctx.drawer, task.id, 'more')) {
                    return;
                }

                ctx.drawer.open(task.id, null, list);

                if (list) {
                    list(savedId);
                }
            }, extra, { noEase: true, isOpen: true }));
        });
        end.appendChild(more);
        header.insertBefore(end, close);
    }

    // The five statuses with their dots; a finished task offers "Open it
    // again" first. The drawer's own setStatus() asks what it asked before.
    // A channel with its own columns lists them under their statuses
    // (stageMenu()).
    function statusMenu(ctx, box) {
        var h = ctx.h;
        var task = ctx.task;
        var statuses = h.boot().statuses || {};

        if (!task.open) {
            var reopen = h.el('span', 'ws-tr-opt-text');

            reopen.appendChild(h.icon('bi-arrow-counterclockwise'));
            reopen.appendChild(document.createTextNode(h.t('reopen')));
            box.appendChild(option(ctx, reopen, false, function () {
                closePicker(true);
                ctx.drawer.setStatus('todo');
            }));
        }

        if (task.stage_menu && task.stage_menu.length) {
            stageMenu(ctx, box);
            return;
        }

        Object.keys(statuses).forEach(function (key) {
            box.appendChild(option(ctx, dotText(ctx, STATUS_TONES[key] || 'gray', statuses[key]), key === task.status, function () {
                closePicker();

                if (key !== task.status) {
                    ctx.drawer.setStatus(key);
                }
            }));
        });
    }

    // The channel's columns as rows with their dots, a status holding two
    // or more of them named above its rows; a status with one column shows
    // that row alone. A row of another status goes through setStatus() with
    // the column, so the asks before a status change stay.
    function stageMenu(ctx, box) {
        var task = ctx.task;

        task.stage_menu.forEach(function (group) {
            if (group.stages.length > 1) {
                box.appendChild(ctx.h.el('div', 'ws-tr-group', group.label));
            }

            group.stages.forEach(function (stage) {
                var span = ctx.h.el('span', 'ws-tr-dot ws-cb-tone-' + (stage.tone || 'gray'));

                span.appendChild(document.createTextNode(stage.name));
                box.appendChild(option(ctx, span, stage.id === task.stage_id, function () {
                    closePicker();

                    if (stage.id !== task.stage_id) {
                        ctx.drawer.setStatus(group.status, 0, stage.id);
                    }
                }));
            });
        });
    }

    // ── The title ────────────────────────────────────────────────────────

    function titlePart(ctx) {
        var h = ctx.h;
        var task = ctx.task;
        var wrap = h.el('div', 'ws-tr-title-wrap');

        wrap.setAttribute('data-ws-tr-row', 'title');

        if (!ctx.editable) {
            wrap.appendChild(h.el('h2', 'ws-tr-title', task.title));
            return wrap;
        }

        var area = h.el('textarea', 'ws-tr-title');
        var kept = ctx.state.kept || {};
        var done = false;

        area.rows = 1;
        area.maxLength = 255;
        area.value = kept.title || task.title;
        area.wsTrSent = kept.sent || '';
        wrap.classList.toggle('is-changing', area.value !== task.title);
        area.setAttribute('aria-label', h.t('title'));
        area.setAttribute('data-ws-tr-key', 'title');

        // Grows with the title; a drawer not shown yet has no height to
        // measure, and field-sizing (backend.src.css) does it where it can.
        function fit() {
            area.style.height = 'auto';

            if (area.scrollHeight) {
                area.style.height = area.scrollHeight + 'px';
            }
        }

        // A title the store refused stays as typed; leaving it does not send
        // it again, Enter does (again).
        function commit(again) {
            var value = area.value.replace(/\s+/g, ' ').trim();

            if (done || (value === task.title) || (!again && (value === area.wsTrSent))) {
                return;
            }

            done = true;
            area.wsTrSent = value;
            ctx.drawer.fields.title.value = value;
            saveValue(ctx, 'title');
        }

        // The hint shows once the title is being changed, so a click
        // elsewhere does not move the rows under the pointer.
        area.addEventListener('input', function () {
            wrap.classList.toggle('is-changing', area.value !== task.title);
            fit();
        });
        area.addEventListener('focus', fit);
        area.addEventListener('blur', function () { commit(false); });
        area.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') && !event.isComposing) {
                event.preventDefault();
                commit(true);
            } else if (event.key === 'Escape') {
                // Nothing typed: Esc goes on to close the drawer, as it does
                // anywhere else on the page; the title takes the focus when
                // the drawer opens on a desktop (pg_ui.js focusShown()).
                if (area.value === task.title) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();
                area.value = task.title;
                wrap.classList.remove('is-changing');
                fit();
                area.blur();
            }
        });

        ctx.fit = fit;
        wrap.appendChild(area);
        wrap.appendChild(h.el('div', 'ws-tr-hint', h.t('tr_title_hint')));
        why(ctx, wrap, 'title', area);

        return wrap;
    }

    // The store's sentence under a row it refused.
    function why(ctx, wrap, key, field) {
        if (!ctx.state.why || (ctx.state.why.key !== key)) {
            return;
        }

        var line = ctx.h.el('div', 'ws-tr-why');

        line.id = ctx.h.nextId('ws-tr-why-');
        line.appendChild(ctx.h.icon('bi-exclamation-circle'));
        line.appendChild(ctx.h.el('span', '', ctx.state.why.text));
        wrap.appendChild(line);

        if (field) {
            field.setAttribute('aria-describedby', line.id);
        }
    }

    // Everyone the reader may hand the task to, with a search; a person
    // ticked or unticked is saved at once and the list stays open.
    function pickPeople(ctx, box) {
        var h = ctx.h;
        var field = ctx.drawer.fields.people;
        var allowed = ctx.drawer.allowed;
        var people = h.peopleWithLeft(h.boot().people, field.value(), ctx.task && ctx.task.assignees).filter(function (member) { return !allowed || allowed.indexOf(member.id) !== -1; });
        var search = h.el('input', 'pg-input pg-input-sm ws-tr-search');
        var list = h.el('div', 'ws-tr-options');

        search.type = 'search';
        search.placeholder = h.t('tr_search_people');
        search.setAttribute('aria-label', h.t('tr_search_people'));
        search.value = ctx.state.search || '';

        function draw() {
            var words = window.PGWsKit.foldText(search.value.trim());
            var chosen = field.value();

            h.clear(list);
            people.forEach(function (member) {
                if (words && window.PGWsKit.foldText(member.name).indexOf(words) === -1) {
                    return;
                }

                var face = h.el('span', 'ws-tr-person');

                face.appendChild(h.avatar(member));

                if (member.left) {
                    var told = h.el('span', 'ws-tr-person-left', member.name);

                    told.appendChild(h.el('span', 'pg-text-meta', h.t('person_left')));
                    face.appendChild(told);
                } else {
                    face.appendChild(document.createTextNode(member.name));
                }

                list.appendChild(option(ctx, face, chosen.indexOf(member.id) !== -1, function () {
                    var ids = field.value();
                    var at = ids.indexOf(member.id);

                    if (at === -1) {
                        ids.push(member.id);
                    } else {
                        ids.splice(at, 1);
                    }

                    field.set(ids);
                    ctx.reopen = 'people';
                    ctx.search = search.value;
                    saveValue(ctx, 'people');
                }));
            });
        }

        search.addEventListener('input', draw);
        box.appendChild(search);
        box.appendChild(list);
        draw();
    }

    // The month with its days; Due adds the due time; "Clear" empties it.
    // The arrows move a day and a week, Enter chooses. own: a channel
    // field's day ({ value, choose(iso) }) in the place of a form field.
    function pickDate(ctx, box, key, own) {
        var h = ctx.h;
        var input = own || ctx.drawer.fields[key];
        var remind = own ? null : ctx.drawer.fields.remind;
        var today = localToday(h);
        var focus = input.value || today;
        var view = focus.split('-').map(Number);
        var sheet = h.el('div', 'ws-tr-month');
        var time = null;

        function choose(iso) {
            // The day the field holds already, with no time changed beside
            // it: nothing to save, as a menu row of the value shown does.
            if ((iso === input.value) && !(iso && time && (time.value !== remind.time.value))) {
                closePicker();
                return;
            }

            if (own) {
                own.choose(iso);
                return;
            }

            input.value = iso;
            h.dateShown(input);
            input.dispatchEvent(new Event('change'));

            // A time set before the day waited here; it goes with the day.
            if (iso && time && (time.value !== remind.time.value)) {
                remind.time.value = time.value;
                remind.time.dispatchEvent(new Event('change'));
            }

            // No due day, no time on it: left in the form, the time would be
            // stored with no date and come back with the next day chosen.
            if (!iso && (key === 'due') && remind && remind.time && remind.time.value) {
                remind.time.value = '';
                remind.time.dispatchEvent(new Event('change'));
            }

            closePicker(true);
            saveValue(ctx, key, iso ? dayText(iso) : '');
        }

        function draw() {
            var top = h.el('div', 'ws-tr-month-head');
            var grid = h.el('div', 'ws-tr-days');
            var prev = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-chevron-left', h.t('tr_prev_month'));
            var later = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-chevron-right', h.t('tr_next_month'));
            var first = view[0] + '-' + (view[1] < 10 ? '0' : '') + view[1] + '-01';

            h.clear(sheet);
            top.appendChild(h.el('b', '', dateName(first, { month: 'long', year: 'numeric' })));
            prev.addEventListener('click', function () { move(shiftDay(first, -1).slice(0, 8) + '01'); });
            later.addEventListener('click', function () { move(shiftDay(first, 32).slice(0, 8) + '01'); });
            top.appendChild(prev);
            top.appendChild(later);
            sheet.appendChild(top);
            grid.setAttribute('role', 'grid');

            monthDays(view[0], view[1] - 1).forEach(function (day, index) {
                if (index < 7) {
                    grid.appendChild(h.el('span', 'ws-tr-wd', dateName(day.iso, { weekday: 'short' }).slice(0, 2)));
                }
            });

            monthDays(view[0], view[1] - 1).forEach(function (day) {
                var cell = h.el('button', 'ws-tr-day' + (day.inMonth ? '' : ' is-out') + (day.iso === input.value ? ' is-on' : '') + (day.iso === today ? ' is-today' : ''), String(day.day));

                cell.type = 'button';
                cell.tabIndex = (day.iso === focus) ? 0 : -1;
                cell.setAttribute('data-ws-tr-day', day.iso);
                cell.setAttribute('aria-label', dateName(day.iso, { dateStyle: 'full' }));
                cell.setAttribute('aria-pressed', (day.iso === input.value) ? 'true' : 'false');
                cell.addEventListener('click', function () { choose(day.iso); });
                grid.appendChild(cell);
            });

            sheet.appendChild(grid);
        }

        // Shows the month holding a day and puts the focus on that day.
        function move(iso) {
            focus = iso;
            view = iso.split('-').map(Number);
            draw();

            var cell = sheet.querySelector('[data-ws-tr-day="' + iso + '"]');

            if (cell) {
                cell.focus();
            }
        }

        sheet.addEventListener('keydown', function (event) {
            var steps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
            var day = event.target.getAttribute && event.target.getAttribute('data-ws-tr-day');

            if (day && steps[event.key]) {
                event.preventDefault();
                move(shiftDay(day, steps[event.key]));
            }
        });

        // Over the month: a press saves and closes, as a day does. The chip
        // of the day the field holds is marked; "No date" on an empty one.
        var quick = h.el('div', 'ws-tr-quick');
        var words = { today: 'today', tomorrow: 'tr_tomorrow', next_week: 'tr_next_week', none: 'mt_no_date' };

        quick.setAttribute('role', 'group');
        quick.setAttribute('aria-label', h.t('tr_quick_dates'));
        quickDays(today).forEach(function (day) {
            var chip = h.button('ws-tr-quick-chip' + (day.iso === input.value ? ' is-on' : ''), h.t(words[day.key]));

            chip.setAttribute('aria-pressed', (day.iso === input.value) ? 'true' : 'false');

            if (day.iso) {
                chip.title = dateName(day.iso, { dateStyle: 'full' });
            }

            chip.addEventListener('click', function () { choose(day.iso); });
            quick.appendChild(chip);
        });
        box.appendChild(quick);

        draw();
        box.appendChild(sheet);

        var foot = h.el('div', 'ws-tr-pick-foot');

        // The time on the due date lives in the reminder box of the form.
        // Without a day it waits in the picker: written into the form, it
        // would be saved with the next value changed, a time with no date.
        if ((key === 'due') && remind && remind.time) {
            time = h.dateField(h.el('input', 'pg-input pg-input-sm ws-tr-time'), 'time');

            time.id = h.nextId('ws-tr-time-');
            time.value = remind.time.value;
            foot.appendChild(h.el('label', 'ws-tr-time-label', h.t('tr_due_time')));
            foot.lastChild.htmlFor = time.id;
            foot.appendChild(time);
            time.addEventListener('change', function () {
                if (!input.value) {
                    return;
                }

                remind.time.value = time.value;
                remind.time.dispatchEvent(new Event('change'));
                closePicker(true);
                saveValue(ctx, key, dayText(input.value) + (time.value ? ' ' + clockText(time.value) : ''));
            });
        }

        if (input.value) {
            var clearIt = h.button('pg-button pg-button-ghost pg-button-sm ws-tr-clear', h.t('tr_clear'));

            clearIt.addEventListener('click', function () { choose(''); });
            foot.appendChild(clearIt);
        }

        if (foot.firstChild) {
            box.appendChild(foot);
        }
    }

    function pickMenu(ctx, box, items, current, write) {
        items.forEach(function (item) {
            box.appendChild(option(ctx, item.node, String(item.key) === String(current), function () {
                closePicker(true);

                if (String(item.key) !== String(current)) {
                    write(item.key);
                    saveValue(ctx, item.save, item.text);
                }
            }));
        });
    }

    // A box of the form shown under its row (Repeat, Remind) with "Save" and
    // "Cancel"; closed without saving, the page is drawn again as stored, so
    // nothing half-changed rides along with the next value saved.
    function pickBox(ctx, box, open, key, part) {
        var h = ctx.h;
        var home = part.parentNode;
        var foot = h.el('div', 'ws-tr-pick-foot');
        var cancel = h.button('pg-button pg-button-ghost pg-button-sm', h.t('cancel'));
        var save = h.button('pg-button pg-button-fill pg-button-sm', h.t('save'), 'bi-check2');

        part.classList.add('ws-tr-hosted');
        box.appendChild(part);

        // The repeat box opens on how it repeats, not on its start date,
        // whose calendar would cover the box; the reminder box on its
        // number, not on the due time, whose time picker would.
        var choice = (key === 'repeat') ? part.querySelector('select')
            : ((key === 'remind') ? part.querySelector('input[type="number"]') : null);

        if (choice) {
            choice.setAttribute('data-ws-tr-first', '');
        }

        // New task: the box writes the form as it is changed; "Done" closes it.
        if (ctx.fresh) {
            var done = h.button('pg-button pg-button-fill pg-button-sm', h.t('tr_done'), 'bi-check2');

            done.addEventListener('click', function () { closePicker(); });
            foot.appendChild(h.el('span', 'ws-grow'));
            foot.appendChild(done);
            box.appendChild(foot);
            open.onClose = function () {
                part.classList.remove('ws-tr-hosted');
                home.appendChild(part);
                ctx.fresh(key, true);
            };

            return;
        }

        cancel.addEventListener('click', function () { closePicker(); });
        save.addEventListener('click', function () {
            open.onClose = null;
            closePicker(true);
            saveValue(ctx, key);
        });
        foot.appendChild(h.el('span', 'ws-grow'));
        foot.appendChild(cancel);
        foot.appendChild(save);
        box.appendChild(foot);
        open.onClose = function () {
            part.classList.remove('ws-tr-hosted');
            home.appendChild(part);
            redraw(ctx, ctx.task, { focus: key });
        };
    }

    // Hours typed with a comma or a point, as the form's own field takes them
    // ("2,5" is "2.5"); '' for an empty box, null for what is no such number.
    function typedHours(text) {
        var match = /^(\d*)(?:[.,](\d*))?$/.exec(String(text).trim());

        if (!match) {
            return null;
        }

        if (!match[1] && !match[2]) {
            return (match[0] === '') ? '' : null;
        }

        return (match[1] || '0') + (match[2] ? '.' + match[2] : '');
    }

    // A text box: a number box drops the decimal mark the browser's language
    // does not use, so "2,5" would arrive as 25.
    function pickEstimate(ctx, box) {
        var h = ctx.h;
        var field = ctx.drawer.fields.estimate;
        var hours = h.el('input', 'pg-input pg-input-sm');
        var save = h.button('pg-button pg-button-fill pg-button-sm', h.t('save'), 'bi-check2');
        var row = h.el('div', 'ws-tr-pick-foot');

        var wrong = h.el('div', 'pg-field-help pg-field-error', '');

        hours.type = 'text';
        hours.inputMode = 'decimal';
        hours.autocomplete = 'off';
        hours.value = field.value;
        hours.setAttribute('aria-label', h.t('estimate_hours'));

        wrong.id = h.nextId('ws-tr-hours');
        wrong.setAttribute('role', 'alert');

        function write() {
            var read = typedHours(hours.value);

            if (read === null) {
                wrong.textContent = h.t('qe_unread', h.t('estimate_hours'));
                hours.setAttribute('aria-invalid', 'true');
                hours.setAttribute('aria-describedby', wrong.id);
                hours.focus();
                return;
            }

            field.value = read;
            closePicker(true);
            saveValue(ctx, 'estimate', read);
        }

        hours.addEventListener('input', function () {
            wrong.textContent = '';
            hours.removeAttribute('aria-invalid');
            hours.removeAttribute('aria-describedby');
        });

        hours.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') && !event.isComposing) {
                event.preventDefault();
                write();
            }
        });
        save.addEventListener('click', write);
        box.appendChild(h.el('div', 'ws-tr-pick-label', h.t('estimate_hours')));
        row.appendChild(hours);
        row.appendChild(save);
        box.appendChild(row);
        box.appendChild(wrong);
        box.appendChild(h.el('div', 'pg-text-meta', h.t('estimate_help')));
    }

    // ── The top: cover, channel, labels, title, chips ────────────────────

    // What a value is, before it, for a screen reader: the screen says it
    // by the icon and the tooltip ("Due: Thu 12/31", not "Thu 12/31").
    function spokenName(h, name) {
        return h.el('span', 'visually-hidden', name + ': ');
    }

    // A value chip: its icon and value, 36 px (32 in the drawer); for who
    // may change the task a button opening its picker under the chips.
    // opts: { name, tone (late, soon, add), pick(box, open), wide }.
    function valueChip(ctx, key, iconName, value, opts) {
        var h = ctx.h;
        var pick = ctx.editable && opts.pick;
        var wrap = h.el('span', 'ws-tr-chip-wrap');
        var chip = h.el(pick ? 'button' : 'span', 'ws-tr-chip' + (opts.tone ? ' is-' + opts.tone : ''));
        var shown = h.el('span', 'ws-tr-v');

        wrap.setAttribute('data-ws-tr-row', key);

        if (iconName) {
            chip.appendChild(h.icon(iconName, 'ws-tr-chip-icon'));
        }

        shown.appendChild((typeof value === 'string') ? document.createTextNode(value) : value);
        chip.appendChild(shown);
        wrap.appendChild(chip);

        if (opts.name) {
            chip.title = opts.name;

            // Not on a chip that adds a value, whose text says so, nor where
            // the value brings its name along (named()).
            if ((opts.tone !== 'add') && !shown.querySelector('.ws-tr-chip-name')) {
                chip.insertBefore(spokenName(h, opts.name), chip.firstChild);
            }
        }

        if (pick) {
            chip.type = 'button';
            chip.setAttribute('aria-haspopup', 'dialog');
            chip.setAttribute('aria-expanded', 'false');
            chip.setAttribute('data-ws-tr-key', key);
            chip.setAttribute('data-ws-tr-name', opts.name || '');
            chip.addEventListener('click', function () { togglePicker(ctx, chip, opts.pick, opts.wide); });
        }

        return wrap;
    }

    // A chip's picker opens under the chip line, from its left edge, so a
    // chip at the line's end never pushes it past the drawer.
    function togglePicker(ctx, opener, fill, wide) {
        if (picker && (picker.opener === opener)) {
            closePicker();
            return;
        }

        ctx.reopen = '';
        openPicker(ctx, ctx.factsBox, opener, function (box, open) { fill(box, open); }, wide);
    }

    // The pickers of the values the page writes through the form, by key:
    // a chip and a tile of "Add to the task" open the same one.
    function valuePickers(ctx) {
        var h = ctx.h;
        var t = h.t;
        var f = ctx.drawer.fields;
        var boot = h.boot();
        var list = {
            people: { name: t('people'), fill: function (box) { pickPeople(ctx, box); } },
            due: { name: t('due_date'), fill: function (box) { pickDate(ctx, box, 'due'); } },
            start: { name: t('start_date'), fill: function (box) { pickDate(ctx, box, 'start'); } },
            priority: { name: t('priority'), fill: function (box) {
                pickMenu(ctx, box, Object.keys(boot.priorities || {}).map(function (key) {
                    return { key: key, node: pill(ctx, key), save: 'priority', text: boot.priorities[key] };
                }), f.priority.value, function (key) { f.priority.value = key; });
            } },
            department: { name: t('department'), fill: function (box) {
                var items = [{ key: 0, node: h.el('span', '', t('no_department')), save: 'department', text: t('no_department') }];

                // One in the archive is listed only while the task has it.
                var own = ctx.task && ctx.task.department;
                var listed = (boot.departments || []).slice();

                if (own && !listed.some(function (item) { return item.id === own.id; })) {
                    listed.push(own);
                }

                listed.forEach(function (item) {
                    var node = dotText(ctx, 'gray', item.name);

                    if (item.color) {
                        node.style.setProperty('--pg-tone', item.color);
                    }

                    items.push({ key: item.id, node: node, save: 'department', text: item.name });
                });

                pickMenu(ctx, box, items, f.department.value, function (key) {
                    f.department.value = String(key);
                    f.department.dispatchEvent(new Event('change'));
                });
            } },
            estimate: { name: t('tr_estimate'), fill: function (box) { pickEstimate(ctx, box); } }
        };

        // An earlier copy of a series shows its repeat and is changed on
        // the newest one.
        if (f.repeat && (f.repeat.value() !== null)) {
            list.repeat = { name: t('tr_repeat'), wide: true, fill: function (box, open) { pickBox(ctx, box, open, 'repeat', f.repeat.node); } };
        }

        if (f.remind) {
            list.remind = { name: t('tr_remind'), wide: true, fill: function (box, open) { pickBox(ctx, box, open, 'remind', f.remind.node); } };
        }

        return list;
    }

    // The repeat in the words of its box; '' when the task does not repeat.
    // Not the pick list's own text: a rule of one's own reads "Custom…" there.
    function repeatText(ctx) {
        var repeat = ctx.drawer.fields.repeat;

        return repeat ? repeat.words() : '';
    }

    // The quiet line under the chips of a repeating task: the next copy is
    // made from this one, so a change of its people or description goes on to
    // it. Null where no copy is made from this task, and for a reader.
    function nextTakes(ctx) {
        var h = ctx.h;
        var repeat = ctx.drawer.fields.repeat;
        var said = repeat ? repeat.takes() : '';

        if (!said) {
            return null;
        }

        var line = h.el('div', 'd-flex align-items-baseline gap-2 pt-2 pg-text-meta fg-secondary');

        line.appendChild(h.icon('bi-arrow-repeat'));
        line.appendChild(h.el('span', '', said));

        return line;
    }

    // The people's faces, then their first names.
    function peopleValue(ctx) {
        var h = ctx.h;
        var list = h.el('span', 'ws-tr-people');
        var faces = h.el('span', 'ws-tr-faces');

        ctx.task.assignees.forEach(function (person) {
            faces.appendChild(h.avatar(person));
        });

        list.appendChild(faces);
        list.appendChild(document.createTextNode(ctx.task.assignees.map(function (person) {
            return String(person.name || '').split(' ')[0];
        }).join(', ')));

        return list;
    }

    // The name of a value small before it, where the value alone does not
    // say what it is ("Starts Mon 14.12").
    function named(ctx, name, text) {
        var span = ctx.h.el('span');

        span.appendChild(ctx.h.el('small', 'ws-tr-chip-name', name));
        // The gap between the two is a margin, which is not read out.
        span.appendChild(ctx.h.el('span', 'visually-hidden', ': '));
        span.appendChild(document.createTextNode(text));

        return span;
    }

    function chipFor(ctx, key, repeat) {
        var h = ctx.h;
        var t = h.t;
        var task = ctx.task;
        var pickers = ctx.pickers;
        var opts = function (pickKey, extra) {
            var one = pickers[pickKey] || {};

            return Object.assign({ name: one.name, pick: one.fill || null, wide: one.wide }, extra || {});
        };

        switch (key) {
            case 'people':
                return valueChip(ctx, key, '', peopleValue(ctx), opts('people'));
            case 'due':
                return valueChip(ctx, key, 'bi-calendar3', task.due_label, opts('due', { tone: dueTone(task, localToday(ctx.h)) }));
            case 'due-add':
                return valueChip(ctx, 'due', 'bi-calendar3', t('tr_due_add'), opts('due', { tone: 'add' }));
            case 'priority':
                return valueChip(ctx, key, 'bi-flag-fill', (h.boot().priorities || {})[task.priority] || task.priority,
                    opts('priority', { tone: (task.priority === 'urgent') ? 'late' : ((task.priority === 'high') ? 'soon' : '') }));
            case 'start':
                return valueChip(ctx, key, 'bi-calendar-event', named(ctx, t('start_date'), dayText(task.start_date)), opts('start'));
            case 'estimate':
                return valueChip(ctx, key, 'bi-stopwatch', task.estimate_label, opts('estimate'));
            case 'repeat':
                return valueChip(ctx, key, 'bi-arrow-repeat', repeat, opts('repeat'));
            case 'remind':
                return valueChip(ctx, key, 'bi-bell', task.remind_label, opts('remind'));
            case 'department':
                var dept = dotText(ctx, 'gray', task.department.name);

                if (task.department.color) {
                    dept.style.setProperty('--pg-tone', task.department.color);
                }

                return valueChip(ctx, key, '', dept, opts('department'));
            case 'add':
                return valueChip(ctx, key, 'bi-plus-lg', t('tr_add'), { name: t('tr_add_to_task'), tone: 'add', wide: 'add', pick: function (box) { addBox(ctx, box); } });
        }

        return null;
    }

    // The keys whose refusal is said in their own part, not under the chips.
    var OWN_WHY = ['title', 'description', 'files', 'refs'];

    // The chips in chipKeys()'s order; the store's sentence under them when
    // it refused one of their values.
    function facts(ctx) {
        var h = ctx.h;
        var task = ctx.task;
        var f = ctx.drawer.fields;
        var wrap = h.el('div', 'ws-tr-top-facts');
        var box = h.el('div', 'ws-tr-facts');
        var repeat = repeatText(ctx);

        ctx.factsBox = box;

        chipKeys(task, { repeat: !!repeat, remind: !!(f.remind && task.remind_label), editable: ctx.editable }).forEach(function (key) {
            var node = chipFor(ctx, key, repeat);

            if (node) {
                box.appendChild(node);
            }
        });

        wrap.appendChild(box);

        if (ctx.state.why && (OWN_WHY.indexOf(ctx.state.why.key) === -1) && !fieldWhy(ctx)) {
            var opener = box.querySelector('[data-ws-tr-key="' + ctx.state.why.key + '"]') || box.querySelector('[data-ws-tr-key="add"]');

            why(ctx, wrap, ctx.state.why.key, opener);
        }

        // The due date was cleared and took the reminder with it
        // (ws_task_reminder_clears_with_due()): a quiet line says so.
        if (ctx.state.reminderCleared) {
            var gone = ctx.h.el('div', 'd-flex align-items-baseline gap-2 pt-2 pg-text-meta fg-secondary');

            gone.setAttribute('role', 'status');
            gone.appendChild(ctx.h.icon('bi-bell-slash'));
            gone.appendChild(ctx.h.el('span', '', ctx.h.t('remind_removed_with_due')));
            wrap.appendChild(gone);
        }

        var takes = nextTakes(ctx);

        if (takes) {
            wrap.appendChild(takes);
        }

        return wrap;
    }

    // Whether the refusal is a channel field's, said in its cell of the
    // part "Fields".
    function fieldWhy(ctx) {
        var key = ctx.state.why ? String(ctx.state.why.key) : '';

        return !!window.PGWsTaskFields && fieldCells(ctx.task, { editable: ctx.editable }).cells.some(function (cell) { return cell.key === key; });
    }

    // Whether the picker open is the one of the control with this key.
    function pickerOn(key) {
        return !!(key && picker && (picker.opener.getAttribute('data-ws-tr-key') === key));
    }

    // What workspace_task_fields.js is handed.
    function fieldParts() {
        return {
            redraw: redraw, stillShown: stillShown, option: option, closePicker: closePicker, why: why, refresh: refresh, focusOn: focusOn, pickerOn: pickerOn,
            month: function (ctx, box, own) { pickDate(ctx, box, '', own); },
            toggle: function (ctx, anchor, opener, fill) {
                if (picker && (picker.opener === opener)) {
                    closePicker();
                    return;
                }

                openPicker(ctx, anchor, opener, fill);
            }
        };
    }

    // The part "Fields" under the chips, when the channel has a field.
    function fieldsPart(ctx) {
        var out = fieldCells(ctx.task, { editable: ctx.editable, max: Number(ctx.h.t('tf_max')) || 50 });

        if (!window.PGWsTaskFields || !out.cells.length) {
            return null;
        }

        return window.PGWsTaskFields.part(ctx, fieldParts(), out);
    }

    // The control with this key on the page as it is drawn now takes the
    // focus.
    function focusOn(ctx, key) {
        var now = stillShown(ctx.drawer, ctx.task.id) ? ctx.drawer.page : null;
        var node = now && now.drawer.node.querySelector('[data-ws-tr-key="' + key + '"]');

        if (node) {
            node.focus({ preventScroll: true });
        }
    }

    // The channel's fields changed: the part "Fields" alone is read and
    // drawn again, in its place, so nothing else on the page moves. A box
    // typed in keeps its text, caret and the focus; false while a field's
    // picker or the form "Add a field" is open in the part.
    function followFields(drawer, channels) {
        var ctx = drawer.page;

        // A drawer that is closed is read when it is opened.
        if (!ctx || !ctx.task || (drawer.node.open === false) || !stillShown(drawer, ctx.task.id) || (channels.indexOf(Number(ctx.task.channel_id)) === -1)) {
            return null;
        }

        function held() {
            var part = ctx.body.querySelector('.ws-tr-fields');

            return !!part && (!!part.querySelector('.ws-tf-form') || !!(picker && part.contains(picker.opener)));
        }

        if (held()) {
            return false;
        }

        return ctx.h.api('ws_task_get', { task_id: ctx.task.id }).then(function (got) {
            // The page was drawn anew, or something was opened in the part,
            // while the answer was on its way.
            if ((drawer.page !== ctx) || !stillShown(drawer, ctx.task.id) || held()) {
                return false;
            }

            var old = ctx.body.querySelector('.ws-tr-fields');
            var active = document.activeElement;
            var key = (old && old.contains(active)) ? active.getAttribute('data-ws-tr-key') : '';
            var typed = window.PGWsTaskFields.typedBox();
            var caret = typed ? [active.selectionStart, active.selectionEnd] : null;

            ctx.task.field_drawer = got.task.field_drawer;
            ctx.state.typed = typed;

            var fresh = fieldsPart(ctx);

            ctx.state.typed = null;

            if (old && fresh) {
                old.replaceWith(fresh);
            } else if (old) {
                old.remove();
            } else if (fresh) {
                ctx.topBox.after(fresh);
            }

            var again = (key && fresh) ? fresh.querySelector('[data-ws-tr-key="' + key + '"]') : null;

            if (again) {
                again.focus({ preventScroll: true });

                if (caret) {
                    again.setSelectionRange(caret[0], caret[1]);
                }
            }
        });
    }

    // The label chips under the channel link and a dashed round "+" opening
    // the label picker; no line for a task with no label (its picker is
    // then the tile "Labels" of "Add to the task"). Handed to
    // PGWsTaskLabels.row() in the place of a value row.
    function labelLine(ctx, key, label, value, opts) {
        var h = ctx.h;
        var line = h.el('div', 'ws-tr-labels');

        line.setAttribute('data-ws-tr-row', key);

        if (ctx.editable && opts.pick) {
            ctx.pickers.labels = { name: label, fill: opts.pick };
        }

        if (opts.empty) {
            line.hidden = true;
            return line;
        }

        line.appendChild(value);

        if (ctx.editable && opts.pick) {
            var plus = h.button('ws-tr-labels-add', '', 'bi-plus-lg', h.t('tr_labels_change'));

            plus.setAttribute('aria-haspopup', 'dialog');
            plus.setAttribute('aria-expanded', 'false');
            plus.setAttribute('data-ws-tr-key', key);
            plus.setAttribute('data-ws-tr-name', label);
            plus.addEventListener('click', function () {
                if (picker && (picker.opener === plus)) {
                    closePicker();
                    return;
                }

                openPicker(ctx, line, plus, opts.pick);
            });
            line.appendChild(plus);
        }

        return line;
    }

    // The page read again from the store, after a box of another file
    // (the cover box, the window "Task fields") wrote something.
    function refresh(ctx, state) {
        var task = ctx.task;

        ctx.h.api('ws_task_get', { task_id: task.id }).then(function (got) {
            if (stillShown(ctx.drawer, task.id)) {
                redraw(ctx, got.task, state || {});
            }
        }).catch(function () {});
        ctx.drawer.changed();
    }

    // The page after a new status (the drawer's setStatus()) or a change of
    // the "⋯" menu: read and drawn again in place, the words being written
    // carried over, the focus on the control pressed (key). False, with
    // nothing drawn, where the drawer shows something else by then.
    function again(drawer, taskId, key) {
        var h = drawer.page.h;

        if (!stillShown(drawer, taskId)) {
            return false;
        }

        h.api('ws_task_get', { task_id: taskId }).then(function (got) {
            if (stillShown(drawer, taskId)) {
                redraw(drawer.page, got.task, { focus: key });
            }
        }).catch(h.fail);
        drawer.changed();

        return true;
    }

    // The files an assistant made on the task whose picture is still blank,
    // drawn by a tab later. Pure.
    function blankFiles(delegation) {
        return ((delegation && delegation.runs) || []).reduce(function (ids, run) {
            var made = run.made || {};

            return ids.concat((made.designs || []).concat(made.pictures || []).filter(function (item) {
                return item.pending && item.file_id;
            }).map(function (item) { return Number(item.file_id); }));
        }, []);
    }

    // Whether a file blank before is not blank any more. Pure.
    function drawnSince(before, now) {
        return before.some(function (id) { return now.indexOf(id) === -1; });
    }

    // The assistant's part reads its runs again by itself while a picture is
    // blank and changes its cards when it is drawn: the cover and "Files"
    // then take the picture's new address with it, nothing asked before.
    function watchDrawn(ctx, node) {
        var blank = blankFiles(ctx.task.delegation);

        if (!window.MutationObserver) {
            return;
        }

        var watch = new MutationObserver(function () {
            if (ctx.drawer.page !== ctx) {
                watch.disconnect();
                return;
            }

            var before = blank;

            blank = blankFiles(ctx.task.delegation);

            if (drawnSince(before, blank)) {
                again(ctx.drawer, ctx.task.id, '');
            }
        });

        watch.observe(node, { childList: true, subtree: true });
    }

    // "Change the cover" and the tile "Cover" open the Board card's cover
    // box (workspace_task_cover.js) by the button pressed.
    function openCover(ctx, anchor) {
        closePicker(true);
        window.PGWsTaskCover.open(ctx.h, ctx.task, anchor, function () { refresh(ctx, { saved: true, focus: 'cover' }); });
    }

    // The task's cover across the top, "Change the cover" on it.
    function coverPart(ctx) {
        var h = ctx.h;
        var part = h.el('div', 'ws-tr-cover');
        var img = h.el('img', 'ws-tr-cover-img');

        // The card's cover is its 320 px copy; the page, wider, shows the
        // picture itself when it is one of the task's files.
        var file = (ctx.task.files || []).filter(function (item) { return item.cover && item.url; })[0];

        img.src = file ? file.url : ctx.task.cover.url;
        img.alt = '';
        part.appendChild(img);

        if (ctx.editable && window.PGWsTaskCover && mayPost(ctx.task)) {
            var change = h.button('ws-tr-cover-change', h.t('tr_change_cover'), 'bi-image');

            change.setAttribute('data-ws-tr-key', 'cover');
            change.addEventListener('click', function () { openCover(ctx, change); });
            part.appendChild(change);
        }

        return part;
    }

    // Cover, the channel link ("Part of T-n" beside it), the labels, the
    // title and the chips.
    function top(ctx) {
        var h = ctx.h;
        var task = ctx.task;
        var all = document.createDocumentFragment();
        var part = h.el('div', 'ws-tr-top');
        var where = h.el('div', 'ws-tr-where');

        ctx.pickers = valuePickers(ctx);

        if (task.cover && task.cover.url) {
            all.appendChild(coverPart(ctx));
        }

        all.appendChild(part);

        // A task's channel is not changed: it is a link.
        if (task.channel) {
            var link = h.el('a', 'ws-tr-where-link', '#' + task.channel.name);

            link.href = task.channel.url;
            where.appendChild(link);
        }

        if (task.parent) {
            where.appendChild(partOf(ctx));
        }

        if (where.firstChild) {
            part.appendChild(where);
        }

        if (window.PGWsTaskLabels && task.labels) {
            part.appendChild(window.PGWsTaskLabels.row(ctx, { valueRow: labelLine, redraw: redraw, stillShown: stillShown }));
        }

        part.appendChild(titlePart(ctx));
        part.appendChild(facts(ctx));

        return all;
    }

    // A file of a task is posted into its channel: offered only where the
    // reader may write in it (not in an archived one).
    function mayPost(task) {
        return !!(task.channel && task.channel.can_post);
    }

    // ── "Add to the task" ────────────────────────────────────────────────

    // What the page can add here, for who may change the task; addTiles()
    // leaves out what the task holds already.
    function offers(ctx) {
        var task = ctx.task;
        var drawer = ctx.drawer;
        var has = function (key) { return !!ctx.body.querySelector('[data-ws-tr-key="fold-' + key + '"]'); };

        if (!ctx.editable) {
            return {};
        }

        return {
            people: true,
            labels: !!ctx.pickers.labels,
            cover: !!(window.PGWsTaskCover && mayPost(task) && task.files),
            file: !!(mayPost(task) && task.files),
            checklist: !!(task.work && task.checklist),
            start: true,
            remind: !!ctx.pickers.remind,
            repeat: !!ctx.pickers.repeat,
            estimate: true,
            priority: true,
            department: true,
            refs: !!drawer.fields.refs && has('refs'),
            links: has('links') && !!(task.links && task.links.can_edit),
            approval: has('approval') && !!(task.approvals && task.approvals.can_ask),
            assistant: !!drawer.delegatePart && has('assistant'),
            time: has('time') && !!(task.time && task.time.can_log)
        };
    }

    function tileButton(ctx, iconName, tone, name, choose) {
        var h = ctx.h;
        var tile = h.el('button', 'ws-tr-tile');
        var mark = h.el('span', 'pg-icon-tile pg-tone-' + tone);

        tile.type = 'button';
        tile.setAttribute('data-ws-tr-opt', '');
        mark.appendChild(h.icon(iconName));
        tile.appendChild(mark);
        tile.appendChild(h.el('span', 'ws-tr-tile-name', name));
        tile.addEventListener('click', choose);

        return tile;
    }

    // The tiles two a row (a sheet from the bottom edge on a phone, a box
    // 372 px wide under the chips in the drawer), then "This channel's
    // fields" with the fields that hold no value.
    function addBox(ctx, box) {
        var h = ctx.h;
        var t = h.t;
        var add = picker.opener;
        var tiles = addTiles(ctx.task, { offer: offers(ctx), repeat: !!repeatText(ctx), refs: recordCount(ctx.drawer) });
        var fresh = !!window.PGWsTaskFields && fieldCells(ctx.task, { editable: ctx.editable, max: 1 }).fresh;
        var grid = function () { return box.appendChild(h.el('div', 'ws-tr-tiles')); };

        box.appendChild(h.el('div', 'ws-tr-add-title', t('tr_add_to_task')));

        if (tiles.length) {
            var list = grid();

            tiles.forEach(function (tile) {
                list.appendChild(tileButton(ctx, tile.icon, tile.tone, t(tile.text), function () { addChoose(ctx, add, tile.key, t(tile.text)); }));
            });
        }

        // A channel with no field: who manages it makes the first one here,
        // the window's add form in the box's place.
        if (fresh) {
            box.appendChild(h.el('div', 'ws-tr-add-sub', t('tr_channel_fields')));
            grid().appendChild(tileButton(ctx, 'bi-plus-lg', 'gray', t('tf_new'), function () {
                closePicker(true);
                add.setAttribute('data-ws-tr-name', t('tf_new'));
                openPicker(ctx, ctx.factsBox, add, function (inner) {
                    inner.appendChild(h.el('div', 'ws-tr-pick-label', t('tf_new')));
                    inner.appendChild(window.PGWsTaskFields.addForm(ctx, fieldParts(), function () { closePicker(); }));
                }, 'add');
            }));
            box.appendChild(h.el('div', 'ws-tr-quiet pg-text-meta ws-tf-new-line', t('tf_new_line')));
        }

        if (!tiles.length && !fresh) {
            box.appendChild(h.el('div', 'ws-tr-quiet ws-tr-add-none', t('tr_add_nothing')));
        }
    }

    // A tile chosen: a value's picker opens in the box's place; a part does
    // what its own button does.
    function addChoose(ctx, add, key, name) {
        var h = ctx.h;
        var one = ctx.pickers[key];

        closePicker(true);
        add.setAttribute('data-ws-tr-name', name);

        if (one) {
            openPicker(ctx, ctx.factsBox, add, function (box, open) { one.fill(box, open); }, one.wide);
            return;
        }

        if (key === 'cover') {
            openCover(ctx, add);
        } else if (key === 'file') {
            chooseFile(ctx);
        } else if (key === 'checklist') {
            openPicker(ctx, ctx.factsBox, add, function (box) {
                box.appendChild(h.el('div', 'ws-tr-pick-label', name));
                box.appendChild(itemAdder(ctx));
            });
        } else {
            openPart(ctx, key);
        }
    }

    // The computer's file chooser; the files picked are added one after
    // another, so each is tagged before the next is sent, and one that fails
    // leaves the others going.
    function chooseFile(ctx) {
        var input = ctx.h.el('input');

        input.type = 'file';
        input.multiple = true;
        input.hidden = true;
        input.addEventListener('change', function () {
            var files = Array.prototype.slice.call(input.files || []);

            input.remove();
            files.reduce(function (chain, file) {
                return chain.then(function () { return uploadFile(ctx, file); });
            }, Promise.resolve());
        });
        ctx.body.appendChild(input);
        input.click();
    }

    // A part below the description shown (kept shown while the task is drawn
    // again), scrolled to and its first field focused.
    function openPart(ctx, key) {
        var title = ctx.body.querySelector('[data-ws-tr-key="fold-' + key + '"]');
        var part = title ? title.closest('.ws-tr-part') : null;

        if (!part) {
            return;
        }

        opened.keys[key] = true;
        part.hidden = false;

        var first = part.querySelector('.ws-tr-part-body input:not([type="hidden"]):not([disabled]), .ws-tr-part-body select:not([disabled]), .ws-tr-part-body textarea, .ws-tr-part-body button:not([disabled])');

        title.scrollIntoView({ block: 'start', behavior: 'smooth' });
        (first || title).focus({ preventScroll: true });
    }

    // ── The description and its checklist ────────────────────────────────

    // Right under the chips: the heading with the list's bar and "3/5" and
    // "Edit"; the text; the checklist ticked in place. With no description
    // who may change the task gets a tinted "Add a description…"; a reader
    // gets no part at all.
    function description(ctx) {
        var h = ctx.h;
        var task = ctx.task;
        var part = h.el('section', 'ws-tr-desc');
        var label = h.el('div', 'ws-tr-label');
        var text = h.el('div', 'ws-tr-desc-text ws-msg-body');
        var list = task.checklist || {};
        var empty = !task.description_html && !list.own_html && !list.message;

        if (empty && !ctx.editable) {
            return null;
        }

        label.appendChild(h.el('h3', 'ws-tr-label-name', h.t('description')));
        part.appendChild(label);

        if (list.progress && list.progress.total) {
            var bar = h.el('span', 'ws-tr-desc-bar');
            var fill = h.el('span', 'ws-tr-desc-bar-fill');

            fill.style.width = Math.max(0, Math.min(100, list.progress.percent || 0)) + '%';
            bar.appendChild(fill);
            bar.setAttribute('role', 'img');
            bar.setAttribute('aria-label', h.t('progress_text', list.progress.done, list.progress.total, list.progress.percent));
            label.appendChild(bar);
            label.appendChild(h.el('span', 'ws-tr-desc-count', list.progress.done + '/' + list.progress.total));
        }

        label.appendChild(h.el('span', 'ws-grow'));

        if (empty) {
            var write = h.el('button', 'ws-tr-desc-empty');

            write.type = 'button';
            write.setAttribute('data-ws-tr-key', 'description');
            write.appendChild(h.icon('bi-text-left'));
            write.appendChild(h.el('span', '', h.t('tr_add_description')));
            write.addEventListener('click', function () { editDescription(ctx, part, write); });
            part.appendChild(write);
            part.classList.add('is-empty');
            why(ctx, part, 'description');
            return part;
        }

        if (ctx.editable) {
            var edit = h.button('ws-tr-part-link', h.t('edit'));

            edit.setAttribute('data-ws-tr-key', 'description');
            edit.addEventListener('click', function () { editDescription(ctx, part, edit); });
            label.appendChild(edit);
        }

        if (task.description_html) {
            h.setHtml(text, task.description_html);
        }

        part.appendChild(text);

        // A list a channel message carries: today's box, ticks and all.
        if (list.message && ctx.drawer.workBox) {
            Array.prototype.forEach.call(text.querySelectorAll('ul.ws-checklist'), function (node) { node.remove(); });
            h.chipMenus(text);
            part.appendChild(ctx.drawer.workBox);
            why(ctx, part, 'description');
            return part;
        }

        // The task's own list, ticked in place: its lists take the place of
        // the description's, which are drawn without who ticked them.
        if (list.own_html) {
            var own = h.el('div');
            var shown = text.querySelectorAll('ul.ws-checklist');

            h.setHtml(own, list.own_html);
            Array.prototype.slice.call(own.querySelectorAll('ul.ws-checklist')).forEach(function (node, index) {
                if (shown[index]) {
                    shown[index].replaceWith(node);
                } else {
                    text.appendChild(node);
                }
            });
            ticks(ctx, text);
            subTasks(ctx, text);

            if (task.can_edit) {
                part.appendChild(itemAdder(ctx));
            }
        }

        h.chipMenus(text);
        why(ctx, part, 'description');

        return part;
    }

    // A tick is not a change of the task: who may tick today may tick here.
    // It waits while it is sent; refused, it goes back and says why.
    function ticks(ctx, container) {
        Array.prototype.forEach.call(container.querySelectorAll('input[data-ws-check]'), function (input) {
            var item = parseInt(input.getAttribute('data-ws-check'), 10);

            input.setAttribute('data-ws-tr-key', 'tick-' + item);
            input.addEventListener('change', function () {
                input.disabled = true;
                input.closest('li').classList.add('is-busy');

                ctx.h.api('ws_task_tick', { task_id: ctx.task.id, item: item, mark: input.getAttribute('data-ws-item-mark') || '', checked: input.checked ? 1 : 0 }).then(function (data) {
                    if (stillShown(ctx.drawer, ctx.task.id)) {
                        redraw(ctx, data.task, { focus: 'tick-' + item });
                    }

                    ctx.drawer.changed();
                }).catch(function (error) {
                    input.checked = !input.checked;
                    input.disabled = false;
                    input.closest('li').classList.remove('is-busy');
                    ctx.h.fail(error);
                });
            });
        });
    }

    // "Make a task" on an item makes it a sub-task (ws_task_item_task); the
    // item then shows the sub-task's tag, which opens that task.
    function subTasks(ctx, container) {
        Array.prototype.forEach.call(container.querySelectorAll('[data-ws-item-task]'), function (button) {
            var item = parseInt(button.getAttribute('data-ws-item-task'), 10);
            var box = button.closest('li') ? button.closest('li').querySelector('[data-ws-item-mark]') : null;

            button.setAttribute('data-ws-tr-key', 'item-task-' + item);
            button.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();

                if (button.disabled) {
                    return;
                }

                button.disabled = true;
                button.closest('li').classList.add('is-busy');

                ctx.h.api('ws_task_item_task', { task_id: ctx.task.id, item: item, mark: box ? box.getAttribute('data-ws-item-mark') : '' }).then(function (data) {
                    if (stillShown(ctx.drawer, ctx.task.id)) {
                        redraw(ctx, data.task, { focus: 'tick-' + item });
                    }

                    ctx.drawer.changed();
                }).catch(function (error) {
                    button.disabled = false;
                    button.closest('li').classList.remove('is-busy');
                    ctx.h.fail(error);
                });
            });
        });

        // "⋯" (a screen that cannot point, a phone) opens the page's picker
        // on the row: the item's words on one line, then the pill's "Make a
        // task", which presses the pill.
        Array.prototype.forEach.call(container.querySelectorAll('[data-ws-item-more]'), function (more) {
            var row = more.closest('li');
            var make = row ? row.querySelector('[data-ws-item-task]') : null;

            if (!make) {
                return;
            }

            more.setAttribute('data-ws-tr-key', 'item-more-' + more.getAttribute('data-ws-item-more'));
            more.setAttribute('data-ws-tr-name', more.getAttribute('aria-label') || '');
            more.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();

                if (picker && (picker.opener === more)) {
                    closePicker();
                    return;
                }

                openPicker(ctx, row, more, function (box) {
                    var words = row.querySelector('.ws-check-text');
                    var text = ctx.h.el('span', 'ws-tr-opt-text');

                    box.appendChild(ctx.h.el('div', 'ws-tr-pick-label is-line', words ? words.textContent : ''));
                    text.appendChild(ctx.h.icon('bi-check2-square'));
                    text.appendChild(document.createTextNode(make.textContent));
                    box.appendChild(option(ctx, text, false, function () {
                        closePicker(true);
                        make.click();
                    }));
                });
            });
        });

        Array.prototype.forEach.call(container.querySelectorAll('[data-ws-subtask]'), function (tag) {
            tag.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                ctx.drawer.open(parseInt(tag.getAttribute('data-ws-subtask'), 10), null, ctx.drawer.onSaved);
            });
        });
    }

    // On a sub-task, beside the channel link: "Part of T-128", the number
    // opening the parent's drawer when the reader may see it.
    function partOf(ctx) {
        var h = ctx.h;
        var parent = ctx.task.parent;
        var line = h.el('span', 'ws-tr-part-of');
        var words = h.t('tr_part_of', '\u0001').split('\u0001');

        line.appendChild(document.createTextNode(words[0] || ''));

        if (parent.can_open) {
            var link = h.el('a', 'ws-tr-part-of-link', parent.number);

            link.href = '#';
            link.title = parent.title;
            link.addEventListener('click', function (event) {
                event.preventDefault();
                ctx.drawer.open(parent.id, null, ctx.drawer.onSaved);
            });
            line.appendChild(link);
        } else {
            line.appendChild(h.el('span', '', parent.number));
        }

        line.appendChild(document.createTextNode(words[1] || ''));

        return line;
    }

    function itemAdder(ctx) {
        var h = ctx.h;
        var row = h.el('label', 'ws-tr-add');
        var input = h.el('input', 'ws-tr-add-input');

        input.type = 'text';
        input.maxLength = 500;
        input.placeholder = h.t('add_item_placeholder');
        input.setAttribute('aria-label', h.t('add_item'));
        input.setAttribute('data-ws-tr-key', 'add-item');
        input.addEventListener('keydown', function (event) {
            var words = input.value.trim();

            if ((event.key !== 'Enter') || event.isComposing || (words === '')) {
                return;
            }

            event.preventDefault();
            input.disabled = true;

            h.api('ws_task_item_add', { task_id: ctx.task.id, text: words }).then(function (data) {
                if (stillShown(ctx.drawer, ctx.task.id)) {
                    redraw(ctx, data.task, { focus: 'add-item' });
                }

                ctx.drawer.changed();
            }).catch(function (error) {
                input.disabled = false;
                h.fail(error);
            });
        });
        row.appendChild(h.icon('bi-plus-lg'));
        row.appendChild(input);

        return row;
    }

    // The form's writing box takes the text's place; "Save" and "Cancel"
    // end its row of tools, Ctrl+Enter saves, Esc gives up (asked first
    // when something was written). The box may be carried over a drawing of
    // the page: they work on the page shown then (drawer.page). quiet: words
    // of an earlier visit are put back, the focus stays where it is.
    function editDescription(ctx, part, edit, quiet) {
        var h = ctx.h;
        var field = ctx.drawer.fields.description;
        var box = field.input.closest('.ws-desc-field');
        var tools = (box.lastChild !== field.input) ? box.lastChild : box.appendChild(h.el('div', 'ws-note-actions'));
        var cancel = h.button('pg-button pg-button-ghost pg-button-sm', h.t('cancel'));
        var save = h.button('pg-button pg-button-fill pg-button-sm', h.t('save'), 'bi-check2');

        function giveUp() {
            // "Files" does not show one added meanwhile yet: read again.
            var shown = ctx.drawer.page;
            var late = (ctx.drawer.lateFiles || []).length > 0;

            if (field.draft) {
                field.draft.drop();
            }

            redraw(shown, shown.task, { focus: 'description', writing: false });

            if (late) {
                refresh(shown, { focus: 'description' });
            }
        }

        function keep() {
            saveValue(ctx.drawer.page, 'description');
        }

        cancel.addEventListener('click', giveUp);
        save.addEventListener('click', keep);
        tools.appendChild(h.el('span', 'ws-grow'));
        tools.appendChild(cancel);
        tools.appendChild(save);

        box.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') && (event.ctrlKey || event.metaKey) && !event.isComposing) {
                event.preventDefault();
                keep();
            } else if ((event.key === 'Escape') && !event.defaultPrevented) {
                event.preventDefault();
                event.stopPropagation();

                if (!field.dirty()) {
                    giveUp();
                    return;
                }

                h.ask(h.t('tr_discard'), h.t('tr_discard_yes'), true).then(function (yes) {
                    if (yes) {
                        giveUp();
                    }
                });
            }
        });

        showWriting(part, box, edit);

        if (!quiet) {
            field.input.focus();
        }
    }

    // A description left half written when the drawer closed stands in its
    // open box again (workspace_task_drafts.js). The stored text may have
    // changed meanwhile: files that joined it stay with the next save, any
    // other change is said under the box.
    function takeUp(ctx, part) {
        var drawer = ctx.drawer;
        var field = drawer.fields.description;
        var left = (ctx.editable && field.draft) ? field.draft.kept : null;
        var now = left ? field.value() : '';

        if (!left || (left.raw === now)) {
            return;
        }

        drawer.lateFiles = filesCame(left.base, now, []);
        field.put(left.raw, left.labels);

        if (withLateFiles(left.base, drawer.lateFiles) !== now) {
            ctx.state.why = { key: 'description', text: ctx.h.t('tr_draft_over') };
        }

        editDescription(ctx, part, part.querySelector('[data-ws-tr-key="description"]'), true);
        why(ctx, part, 'description', field.input);
    }

    // The writing box in the text's place, "Edit" gone from the heading.
    function showWriting(part, box, edit) {
        if (edit) {
            edit.remove();
        }

        Array.prototype.slice.call(part.children, 1).forEach(function (node) { node.remove(); });
        part.appendChild(box);
        part.classList.remove('is-empty');
        part.classList.add('is-writing');
    }

    // The box carried over a drawing takes the place of the form's new one,
    // wired as it was; the sentence of a refusal stands under it.
    function writeOn(ctx, part, kept) {
        ctx.drawer.fields.description = kept.field;
        ctx.drawer.lateFiles = kept.late;

        // The place a tool outside the box writes at, lost while it was away.
        if (kept.caret && kept.field.rich) {
            var range = document.createRange();

            range.setStart(kept.caret[0], kept.caret[1]);
            range.setEnd(kept.caret[2], kept.caret[3]);
            kept.field.rich.savedRange = range;
        }

        kept.field.input.removeAttribute('aria-describedby');
        showWriting(part, kept.box, part.querySelector('[data-ws-tr-key="description"]'));
        why(ctx, part, 'description', kept.field.input);
    }

    // ── The parts under the description ──────────────────────────────────

    // A part open under its heading and count, "Add" or another action at
    // the heading's right. A part holding nothing is kept hidden: "Add to
    // the task" shows it (openPart()), and it stays shown while the same
    // task is drawn again.
    function section(ctx, key, name, count, content, action) {
        var h = ctx.h;
        var wrap = h.el('section', 'ws-tr-part ws-tr-part-' + key);
        var headRow = h.el('div', 'ws-tr-part-head');
        var title = h.el('h3', 'ws-tr-part-name', name);

        title.id = h.nextId('ws-tr-part-');
        title.tabIndex = -1;
        title.setAttribute('data-ws-tr-key', 'fold-' + key);
        wrap.setAttribute('aria-labelledby', title.id);
        headRow.appendChild(title);

        count = ((count === null) || (count === undefined)) ? '' : String(count);
        // Kept for a part that draws itself again (figures()).
        ctx.heads[key] = h.el('span', 'ws-tr-part-count', count);
        ctx.heads[key].hidden = (count === '');
        headRow.appendChild(ctx.heads[key]);
        headRow.appendChild(h.el('span', 'ws-grow'));

        if (action) {
            headRow.appendChild(action);
        }

        wrap.appendChild(headRow);
        content.classList.add('ws-tr-part-body');
        wrap.appendChild(content);
        wrap.hidden = !ctx.held[key] && !opened.keys[key];

        return wrap;
    }

    // The figures beside the headings of the parts that draw themselves again
    // after their own requests: the page is not drawn for them.
    function figures(ctx) {
        ['time', 'links', 'approval'].forEach(function (key) {
            var count = String(partFigure(ctx.task, key));

            if (ctx.heads[key]) {
                ctx.heads[key].textContent = count;
                ctx.heads[key].hidden = (count === '');
            }
        });
    }

    // A quiet link at a heading's right: "Add", "Show all 4".
    function partLink(ctx, text, iconName, choose) {
        var link = ctx.h.button('ws-tr-part-link', text, iconName);

        link.addEventListener('click', choose);

        return link;
    }

    // ── Files ────────────────────────────────────────────────────────────

    // The files the description and the notes tag, as a line of tiles that
    // scrolls sideways, the cover's first and marked "Cover"; a tile opens
    // its file, its "⋯" holds "Use as cover", "Open", "Download". "Add" at
    // the heading's right, for who may change the task: the channel's
    // upload, the file then tagged in the description.
    function filesPart(ctx) {
        var h = ctx.h;
        var part = h.el('div', 'ws-tr-files-part');
        var box = part.appendChild(h.el('div', 'ws-tr-files'));

        box.setAttribute('role', 'list');
        fileTiles(ctx.task).forEach(function (tile) {
            box.appendChild(fileCard(ctx, tile));
        });

        return part;
    }

    function fileCard(ctx, tile) {
        var h = ctx.h;
        var file = tile.file;
        var card = h.el('div', 'ws-tr-file' + (tile.thumb ? ' is-picture' : ''));
        var face = h.el(file.url ? 'a' : 'span', 'ws-tr-file-face');

        card.setAttribute('role', 'listitem');

        if (file.url) {
            face.href = file.url;
            face.target = '_blank';
            face.rel = 'noopener';
        }

        face.title = file.name;

        if (tile.thumb) {
            var img = h.el('img', 'ws-tr-file-img');

            img.src = tile.thumb;
            img.alt = file.name;
            img.loading = 'lazy';
            face.appendChild(img);
        } else {
            var mark = h.el('span', 'ws-tr-file-ext');

            mark.appendChild(h.icon(tile.ext === 'PDF' ? 'bi-file-earmark-pdf' : 'bi-file-earmark'));

            if (tile.ext && (tile.ext !== 'PDF')) {
                mark.appendChild(h.el('span', 'ws-tr-file-ext-name', tile.ext));
            }

            face.appendChild(mark);
            face.appendChild(h.el('span', 'ws-tr-file-name', file.name));
        }

        if (tile.cover) {
            face.appendChild(h.el('span', 'ws-tr-file-cover', h.t('tr_cover')));
        }

        card.appendChild(face);

        if (file.url) {
            var more = h.button('pg-icon-button pg-icon-button-sm ws-tr-file-more', '', 'bi-three-dots', h.t('tr_file_menu', file.name));

            more.addEventListener('click', function (event) {
                var rect = more.getBoundingClientRect();

                event.stopPropagation();
                h.ctxMenu(Math.max(8, rect.right - 220), rect.bottom + 4, fileMenu(ctx, file));
            });
            card.appendChild(more);
        }

        return card;
    }

    function fileMenu(ctx, file) {
        var h = ctx.h;
        var items = [];

        if (ctx.editable && file.picture) {
            items.push({ icon: 'bi-image', label: h.t('tr_use_cover'), checked: !!file.cover, tickEnd: true, action: function () { setCover(ctx, file); } });
        }

        items.push({ icon: 'bi-box-arrow-up-right', label: h.t('tr_file_open'), action: function () {
            window.open(file.url, '_blank', 'noopener');
        } });
        items.push({ icon: 'bi-download', label: h.t('download'), action: function () {
            var link = h.el('a');

            link.href = file.url;
            link.setAttribute('download', file.name);
            document.body.appendChild(link);
            link.click();
            link.remove();
        } });

        return items;
    }

    // "Use as cover": the picture becomes the card's cover; pressed on the
    // cover shown, the card shows none.
    function setCover(ctx, file) {
        var h = ctx.h;
        var task = ctx.task;

        h.api('ws_task_cover', window.PGWsTaskCover.choice(task.id, file.cover ? -1 : file.id)).then(function (data) {
            if (stillShown(ctx.drawer, task.id)) {
                redraw(ctx, data.task, { saved: true, focus: 'fold-files' });
            }

            ctx.drawer.changed();
        }).catch(function (error) {
            // Answered after another task or New task was opened in the
            // shared drawer: nothing is drawn over it.
            if (stillShown(ctx.drawer, task.id)) {
                redraw(ctx, task, { why: { key: 'files', text: (error && error.message) ? error.message : h.t('error_generic') }, focus: 'fold-files' });
            }
        });
    }

    // Sent as the channel's writing box sends a file, with the task's tag for
    // words; then tagged at the end of the description as it is stored by
    // then (workspace_task_cover.js), also when another task was opened
    // meanwhile: the file is in the channel already. The promise it returns
    // ends when the file is done with, sent or not.
    function uploadFile(ctx, file) {
        var h = ctx.h;
        var task = ctx.task;
        var max = (h.boot().upload || {}).max || 0;

        if (max && (file.size > max)) {
            h.toast(file.name + ': ' + h.t('file_too_large', Math.floor(max / 1048576)), 'danger');
            return Promise.resolve();
        }

        var request = null;
        var card = h.uploadCard(h.t('uploading'), file.name, function () {
            if (request) {
                request.xhr.abort();
            }
        });

        request = h.apiUpload('ws_attach', { task_id: task.id, channel_id: task.channel.id, name: file.name, body: '<#task:' + task.id + '>' }, file, file.name, function (loaded, total) {
            card.progress(loaded, total);
        });
        return request.done.then(function (data) {
            card.remove();

            if (!data.file_id) {
                return null;
            }

            return window.PGWsTaskCover.tag(h, task.id, [data.file_id]).then(function (saved) {
                if (!saved) {
                    return;
                }

                if (stillShown(ctx.drawer, task.id) && !writing(ctx.drawer)) {
                    refresh(ctx, { saved: true, focus: 'files' });
                    return;
                }

                if (stillShown(ctx.drawer, task.id)) {
                    lateFile(ctx.drawer, data.file_id, file.name);
                }

                h.toast(h.t('cv_file_added', task.number), 'success');
                ctx.drawer.changed();
            }).catch(function (error) {
                if (stillShown(ctx.drawer, task.id) && !writing(ctx.drawer)) {
                    redraw(ctx, ctx.task, { why: { key: 'files', text: (error && error.message) ? error.message : h.t('error_generic') }, focus: 'files' });
                } else {
                    h.fail(error);
                }
            });
        }).catch(function (error) {
            card.remove();

            if (error && error.aborted) {
                h.toast(h.t('upload_cancelled'), 'secondary');
            } else {
                // Named: several may have been picked at once.
                if (error && error.message) {
                    error.message = file.name + ': ' + error.message;
                }

                h.fail(error);
            }
        });
    }

    // The records the task tags, files left out: a file tagged in the
    // description is shown under "Files".
    function recordCount(drawer) {
        return (drawer.refs || []).filter(function (ref) { return ref.type !== 'file'; }).length;
    }

    // ── Notes ────────────────────────────────────────────────────────────

    // The two newest notes, each with its face, name, time and text, and
    // its own "Edit" and "Delete"; "Show all n" shows the rest in place.
    function notesPart(ctx) {
        var h = ctx.h;
        var drawer = ctx.drawer;
        var list = h.el('div', 'ws-tr-notes');

        notesShown(ctx.task.notes, !!opened.keys.allNotes).forEach(function (note) {
            list.appendChild(drawer.noteNode(note));
        });

        return list;
    }

    // ── The foot ─────────────────────────────────────────────────────────

    // At the drawer's bottom: "Write a note…", which grows into the note's
    // writing box when pressed, and the task's next step as one button.
    function foot(ctx) {
        var h = ctx.h;
        var task = ctx.task;
        var drawer = ctx.drawer;
        var box = drawer.node.querySelector('.drawer-footer');
        var step = footStep(task, ctx.editable);

        while (box.firstChild) {
            box.removeChild(box.firstChild);
        }

        box.classList.remove('is-writing');
        box.classList.toggle('d-none', !drawer.notesBox && !step);

        if (drawer.notesBox) {
            var pillBox = h.el('button', 'ws-tr-note-pill');

            pillBox.type = 'button';
            pillBox.setAttribute('data-ws-tr-key', 'note');
            pillBox.appendChild(h.icon('bi-chat-square-text'));
            pillBox.appendChild(h.el('span', '', h.t('tr_write_note')));
            pillBox.addEventListener('click', function () { writeNote(ctx, box, pillBox); });

            // A note begun stays open, as it was, while the page is drawn again.
            var begun = ctx.state.kept ? ctx.state.kept.note : null;

            box.appendChild(begun || pillBox);
            box.classList.toggle('is-writing', !!begun);

            // One left unsent when the drawer closed stands there again.
            if (!begun && drawer.draftOf('note')) {
                writeNote(ctx, box, pillBox, true);
            }
        }

        if (step) {
            var next = h.button('pg-button ws-tr-step ' + ((step.look === 'fill') ? 'pg-button-fill' : 'is-done'), h.t(step.text), step.icon);

            next.setAttribute('data-ws-tr-key', 'step');
            next.addEventListener('click', function () { drawer.setStatus(step.status); });
            box.appendChild(next);
        }
    }

    // The note pill pressed: the writing box of today takes the foot, its
    // step button kept beside it; Esc on an empty box gives the pill back.
    // quiet: the focus stays where it is.
    function writeNote(ctx, box, pillBox, quiet) {
        var composer = ctx.drawer.noteComposer(null);
        var input = composer.querySelector('[contenteditable="true"], textarea');

        composer.classList.add('ws-tr-note-write');
        pillBox.replaceWith(composer);
        box.classList.add('is-writing');
        composer.addEventListener('keydown', function (event) {
            if ((event.key !== 'Escape') || event.defaultPrevented || !input) {
                return;
            }

            if (String(input.value !== undefined ? input.value : input.textContent).trim() === '') {
                event.preventDefault();
                event.stopPropagation();
                composer.replaceWith(pillBox);
                box.classList.remove('is-writing');
                pillBox.focus();
            }
        });

        if (input && !quiet) {
            input.focus();
        }
    }

    // The parts in today's order, each drawn only when it holds something;
    // an empty one stays in the page hidden, for "Add to the task".
    function folds(ctx, form) {
        var h = ctx.h;
        var t = h.t;
        var task = ctx.task;
        var drawer = ctx.drawer;
        var box = h.el('div', 'ws-tr-parts');
        var refs = drawer.fields.refs ? drawer.fields.refs.parentNode : null;
        var time = form.querySelector('.ws-task-time');
        var links = form.querySelector('.ws-task-links:not(.ws-task-feedback):not(.ws-task-approvals)');
        var approvals = form.querySelector('.ws-task-approvals');
        var feedback = form.querySelector('.ws-task-feedback');
        var refused = ctx.state.why ? ctx.state.why.key : '';

        ctx.held = {};
        ctx.heads = {};
        // Time, a dependency or an approval changed in its own part.
        drawer.figuresChanged = function () { figures(ctx); };
        partKeys(task, { refs: recordCount(drawer) }).forEach(function (key) { ctx.held[key] = true; });

        // A refused cover, file or record says why with its part shown.
        if ((refused === 'files') || (refused === 'refs')) {
            opened.keys[refused] = true;
        }

        if (task.files) {
            var files = filesPart(ctx);
            var add = null;

            if (ctx.editable && mayPost(task)) {
                add = partLink(ctx, t('tr_add'), 'bi-plus-lg', function () { chooseFile(ctx); });
                add.setAttribute('data-ws-tr-key', 'files');
            }

            why(ctx, files, 'files', null);
            box.appendChild(section(ctx, 'files', t('tr_files'), partFigure(task, 'files'), files, add));
        }

        if (refs) {
            // A record refused says why under the search it was added from;
            // the focus comes back to that search.
            var refSearch = refs.querySelector('input');

            if (refSearch) {
                refSearch.setAttribute('data-ws-tr-key', 'refs');
            }

            why(ctx, refs, 'refs', refSearch);
            box.appendChild(section(ctx, 'refs', t('about_records'), recordCount(drawer) || '', refs));

            // A record tagged or taken off is saved at once.
            if (ctx.editable) {
                drawer.refsChanged = function () { saveValue(ctx, 'refs'); };
            }
        }

        if (drawer.delegatePart) {
            box.appendChild(section(ctx, 'assistant', t('tr_assistant'), '', drawer.delegatePart.node, drawer.delegatePart.underHeading()));
            watchDrawn(ctx, drawer.delegatePart.node);
        }

        if (time) {
            box.appendChild(section(ctx, 'time', t('tt_title'), partFigure(task, 'time'), time));
        }

        if (links) {
            box.appendChild(section(ctx, 'links', t('tl_title'), partFigure(task, 'links'), links));
        }

        if (approvals) {
            box.appendChild(section(ctx, 'approval', t('tr_approval'), partFigure(task, 'approval'), approvals));
        }

        if (feedback) {
            box.appendChild(section(ctx, 'feedback', task.feedback.title, task.feedback.score, feedback));
        }

        if (drawer.notesBox) {
            var notes = task.notes || [];
            var all = null;

            if ((notes.length > 2) && !opened.keys.allNotes) {
                all = partLink(ctx, t('tr_show_all', notes.length), '', function () {
                    opened.keys.allNotes = true;
                    redraw(ctx, ctx.task, { focus: 'fold-notes' });
                });
            }

            box.appendChild(section(ctx, 'notes', t('notes'), partFigure(task, 'notes'), notesPart(ctx), all));

            // A note written, changed or deleted draws the page again.
            drawer.notesDrawn = function (changed) {
                if (stillShown(drawer, changed.id)) {
                    redraw(ctx, changed, { focus: 'note', scroll: ctx.body.scrollTop });
                }
            };
        }

        return box;
    }

    // ── The page ─────────────────────────────────────────────────────────

    // The form's department select lists the departments in use. A task keeps
    // one moved to the archive, and every save sends the form whole: it is put
    // in the select, chosen, or the save would take it off the task.
    function keepDepartment(ctx) {
        var department = ctx.task.department;
        var select = ctx.drawer.fields.department;

        if (!department || Array.prototype.some.call(select.options, function (option) { return String(option.value) === String(department.id); })) {
            return;
        }

        var kept = ctx.h.el('option', '', department.name);

        kept.value = String(department.id);
        select.appendChild(kept);
        select.value = kept.value;
    }

    function page(drawer, task, h) {
        var node = drawer.node;
        var body = node.querySelector('.drawer-body');
        var form = h.el('div', 'ws-tr-form d-none');
        var state = next || {};
        var kept = state.kept || {};
        var ctx = { drawer: drawer, task: task, h: h, body: body, editable: !!task.can_edit, state: state, reopen: '' };

        next = null;
        closePicker(true);
        reset(node);

        drawer.page = ctx;
        drawer.lateFiles = [];

        if (window.PGWsTaskFields && (drawer.followsFields !== node)) {
            drawer.followsFields = node;
            window.PGWsTaskFields.follow(node, function (channels) { return followFields(drawer, channels); });
        }

        if (opened.task !== task.id) {
            opened = { task: task.id, keys: {} };
        }

        keepDepartment(ctx);

        // The form stays, hidden: a row writes its field and saves the whole
        // task, as the form's "Save" did.
        while (body.firstChild) {
            form.appendChild(body.firstChild);
        }

        node.classList.add('ws-tr');
        head(ctx);
        ctx.topBox = body.appendChild(top(ctx));

        var fields = fieldsPart(ctx);

        if (fields) {
            body.appendChild(fields);
        }

        var told = description(ctx);

        if (told) {
            body.appendChild(told);
        }

        if (told && kept.box) {
            writeOn(ctx, told, kept);
        } else if (told && !state.kept) {
            takeUp(ctx, told);
        }

        body.appendChild(folds(ctx, form));
        foot(ctx);

        var made = h.t('created_by', task.creator, task.created_label);

        if (task.completed_label) {
            made += ' · ' + h.t('completed_on', task.completed_label);
        }

        if (task.made_by_label) {
            made += ' · ' + task.made_by_label;
        }

        body.appendChild(h.el('div', 'ws-tr-made', made));
        body.appendChild(form);

        window.requestAnimationFrame(function () {
            if (ctx.fit) {
                ctx.fit();
            }

            body.scrollTop = state.scroll || 0;

            if (kept.box) {
                kept.field.input.scrollTop = kept.scroll;
            }

            // Words typed when the answer came go on being typed.
            if (kept.box && kept.focused) {
                caretBack(kept);
                return;
            }

            var target = state.focus ? body.parentNode.querySelector('[data-ws-tr-key="' + state.focus + '"]') : null;

            if (state.reopen && target && (target.tagName === 'BUTTON')) {
                target.click();

                var search = picker && picker.box.querySelector('.ws-tr-search');

                if (search) {
                    search.value = state.search || '';
                    search.dispatchEvent(new Event('input'));
                    search.focus();
                }
            } else if (kept.box && (state.focus === 'description')) {
                caretBack(kept);
            } else if (target && !target.disabled) {
                target.focus({ preventScroll: true });
            }
        });
    }

    // ── New task ─────────────────────────────────────────────────────────

    // The reminder in its box's own words; '' when none is set.
    function remindText(ctx) {
        var remind = ctx.drawer.fields.remind;

        if (!remind || (String(remind.value().remind_minutes) === '')) {
            return '';
        }

        var note = remind.node.querySelector('.ws-when-summary');

        return (note && note.textContent) || ctx.h.t('tr_remind');
    }

    // The column a new task starts in: the board column it was made from
    // (channel_board.php names it in the column's "add"), else "To do".
    function newColumn(ctx) {
        var h = ctx.h;
        var column = (ctx.drawer.defaults || {}).column || {};
        var status = column.status || 'todo';
        var dot = dotText(ctx, STATUS_TONES[status] || 'gray', column.name || (h.boot().statuses || {}).todo || status);

        if (column.tone) {
            dot.classList.add('ws-cb-tone-' + column.tone);
        }

        return dot;
    }

    function newChip(ctx, key, values, repeat, remind) {
        var h = ctx.h;
        var t = h.t;
        var boot = h.boot();
        var f = ctx.drawer.fields;
        var opts = function (pickKey, extra) {
            var one = ctx.pickers[pickKey] || {};

            return Object.assign({ name: one.name, pick: one.fill || null, wide: one.wide }, extra || {});
        };

        switch (key) {
            case 'people':
                var list = h.el('span', 'ws-tr-people');
                var faces = h.el('span', 'ws-tr-faces');
                var chosen = (boot.people || []).filter(function (member) { return values.assignees.indexOf(member.id) !== -1; });

                chosen.forEach(function (member) { faces.appendChild(h.avatar(member)); });
                list.appendChild(faces);
                list.appendChild(document.createTextNode(chosen.map(function (member) { return String(member.name || '').split(' ')[0]; }).join(', ')));

                return valueChip(ctx, key, '', list, opts('people'));
            case 'people-add':
                return valueChip(ctx, 'people', 'bi-person-plus', t('people'), opts('people', { tone: 'add' }));
            case 'due':
                var today = localToday(ctx.h);
                var time = (f.remind && f.remind.time && f.remind.time.value) ? ' ' + clockText(f.remind.time.value) : '';

                return valueChip(ctx, key, 'bi-calendar3', dayText(values.due_date) + time,
                    opts('due', { tone: dueTone({ due_date: values.due_date, overdue: values.due_date < today }, today) }));
            case 'due-add':
                return valueChip(ctx, 'due', 'bi-calendar3', t('tr_due_add'), opts('due', { tone: 'add' }));
            case 'column':
                return valueChip(ctx, key, '', newColumn(ctx), { name: t('tr_status') });
            case 'priority':
                return valueChip(ctx, key, 'bi-flag-fill', (boot.priorities || {})[values.priority] || values.priority,
                    opts('priority', { tone: (values.priority === 'urgent') ? 'late' : ((values.priority === 'high') ? 'soon' : '') }));
            case 'start':
                return valueChip(ctx, key, 'bi-calendar-event', named(ctx, t('start_date'), dayText(values.start_date)), opts('start'));
            case 'estimate':
                return valueChip(ctx, key, 'bi-stopwatch', named(ctx, t('estimate_hours'), String(f.estimate.value)), opts('estimate'));
            case 'repeat':
                return valueChip(ctx, key, 'bi-arrow-repeat', repeat, opts('repeat'));
            case 'remind':
                return valueChip(ctx, key, 'bi-bell', remind, opts('remind'));
            case 'department':
                var item = (boot.departments || []).filter(function (one) { return one.id === values.department_id; })[0];
                var dept = dotText(ctx, 'gray', item ? item.name : t('department'));

                if (item && item.color) {
                    dept.style.setProperty('--pg-tone', item.color);
                }

                return valueChip(ctx, key, '', dept, opts('department'));
            case 'refs':
                return valueChip(ctx, key, 'bi-link-45deg', ctx.drawer.refs.map(function (ref) { return ref.label; }).join(', '), opts('refs'));
            case 'add':
                return valueChip(ctx, key, 'bi-plus-lg', t('tr_add'), { name: t('tr_add_to_task'), tone: 'add', wide: 'add', pick: function (box) { newAddBox(ctx, box); } });
        }

        return null;
    }

    // The chips drawn again from the form as it stands.
    function newChips(ctx) {
        var values = ctx.drawer.values();
        var repeat = repeatText(ctx);
        var remind = remindText(ctx);

        ctx.h.clear(ctx.factsBox);
        newChipKeys(values, { repeat: !!repeat, remind: !!remind }).forEach(function (key) {
            var chip = newChip(ctx, key, values, repeat, remind);

            if (chip) {
                ctx.factsBox.appendChild(chip);
            }
        });
    }

    // "Add" of New task: a tile a value today's "More" held and the form
    // does not hold yet; a tile opens that value's picker in the box's place.
    function newAddBox(ctx, box) {
        var h = ctx.h;
        var t = h.t;
        var add = picker.opener;
        var offer = {};

        NEW_TILES.forEach(function (tile) { offer[tile.key] = !!ctx.pickers[tile.key]; });

        var tiles = newTiles(ctx.drawer.values(), { offer: offer, repeat: !!repeatText(ctx), remind: !!remindText(ctx) });

        box.appendChild(h.el('div', 'ws-tr-add-title', t('tr_add_to_task')));

        if (!tiles.length) {
            box.appendChild(h.el('div', 'ws-tr-quiet ws-tr-add-none', t('tr_add_nothing')));
            return;
        }

        var grid = box.appendChild(h.el('div', 'ws-tr-tiles'));

        tiles.forEach(function (tile) {
            var name = t(tile.text);

            grid.appendChild(tileButton(ctx, tile.icon, tile.tone, name, function () {
                var one = ctx.pickers[tile.key];

                closePicker(true);
                add.setAttribute('data-ws-tr-name', name);
                openPicker(ctx, ctx.factsBox, add, function (inner, open) { one.fill(inner, open); }, one.wide);
            }));
        });
    }

    // The pickers of the page's chips, with the two only New task has:
    // "Post the card in" and the tagged records.
    function newPickers(ctx) {
        var h = ctx.h;
        var f = ctx.drawer.fields;
        var list = valuePickers(ctx);

        if (f.channel) {
            list.channel = { name: h.t('post_card_in'), fill: function (box) {
                pickMenu(ctx, box, Array.prototype.map.call(f.channel.options, function (row) {
                    return { key: row.value, node: h.el('span', '', row.text), save: 'channel', text: row.text };
                }), f.channel.value, function (key) {
                    f.channel.value = String(key);
                    f.channel.dispatchEvent(new Event('change'));
                });
            } };
        }

        if (f.refs && f.refs.parentNode) {
            list.refs = { name: h.t('about_records'), wide: true, fill: function (box, open) { pickBox(ctx, box, open, 'refs', f.refs.parentNode); } };
        }

        return list;
    }

    // The channel the card is posted in, beside "New task" in the head; a
    // press opens the channel list.
    function newHead(ctx) {
        var h = ctx.h;
        var f = ctx.drawer.fields;
        var node = ctx.drawer.node;

        Array.prototype.forEach.call(node.querySelectorAll('.ws-tr-head'), function (item) { item.remove(); });

        if (!f.channel || !(parseInt(f.channel.value, 10) > 0)) {
            return;
        }

        var title = node.querySelector('.drawer-header .drawer-title');
        var anchor = h.el('span', 'ws-tr-head ws-tr-anchor');
        var link = h.el('button', 'ws-tr-nt-where', f.channel.options[f.channel.selectedIndex].text);

        link.type = 'button';
        link.title = h.t('post_card_in');
        link.setAttribute('aria-haspopup', 'dialog');
        link.setAttribute('aria-expanded', 'false');
        link.setAttribute('data-ws-tr-key', 'channel');
        link.setAttribute('data-ws-tr-name', h.t('post_card_in'));
        link.addEventListener('click', function () {
            if (picker && (picker.opener === link)) {
                closePicker();
                return;
            }

            ctx.reopen = '';
            openPicker(ctx, anchor, link, ctx.pickers.channel.fill);
        });
        anchor.appendChild(link);
        title.after(anchor);
    }

    // New task's part "Fields": the task page's part, drawn under the chips
    // from the channel's fields with the values held for the task not made
    // yet (ws_task_field_new). A value chosen is checked at once and kept,
    // a refusal stands under its control; "Create the task" sends them as
    // field_values (ws_task_save checks them before the task is made).
    // stored: a duplicate's values, each kept as "Duplicate" writes it.
    function newFieldsLoad(ctx, stored) {
        var f = ctx.drawer.fields;
        var channel = f.channel ? (parseInt(f.channel.value, 10) || 0) : 0;
        var data = { channel_id: channel };

        ctx.fieldChannel = channel;
        ctx.fieldDrawer = null;
        ctx.h.clear(ctx.fieldsBox);

        if (!channel || !window.PGWsTaskFields) {
            return;
        }

        if (stored && Object.keys(stored).length) {
            data.stored = JSON.stringify(stored);
        }

        ctx.h.api('ws_task_field_new', data).then(function (answer) {
            if ((ctx.fieldChannel === channel) && document.body.contains(ctx.fieldsBox)) {
                ctx.fieldDrawer = answer.field_drawer;
                newFieldsDraw(ctx, {});
            }
        }).catch(function (error) {
            // A channel's required fields would go unseen: the place of the
            // fields says that they could not be read.
            if ((ctx.fieldChannel === channel) && document.body.contains(ctx.fieldsBox)) {
                ctx.h.clear(ctx.fieldsBox);
                ctx.fieldsBox.appendChild(ctx.h.el('div', 'small fg-danger', (error && error.message) ? error.message : ctx.h.t('error_generic')));
            }
        });
    }

    // The values as the controls hold them, a text box or a switch as it
    // stands (a box typed in and left by "Create the task" counts); null
    // when the channel has no field.
    function newFieldsHeld(ctx) {
        var rows = (ctx.fieldDrawer && ctx.fieldDrawer.rows) || [];
        var held = {};

        if (!rows.length) {
            return null;
        }

        rows.forEach(function (row) {
            var live = ctx.fieldsBox.querySelector('input[data-ws-tr-key="tf-' + row.id + '"]');
            var value = String(row.form);

            if (live) {
                value = (live.type === 'checkbox') ? (live.checked ? '1' : '') : live.value.trim();
            }

            held[row.id] = value;
        });

        return held;
    }

    function newFieldsDraw(ctx, state) {
        var part = { drawer: ctx.drawer, h: ctx.h, body: ctx.body, editable: true, state: state, task: { id: 0, channel_id: ctx.fieldChannel, field_drawer: ctx.fieldDrawer } };
        var out = fieldCells(part.task, { editable: true, max: 0 });

        ctx.h.clear(ctx.fieldsBox);

        if (!out.cells.length) {
            return;
        }

        ctx.fieldsBox.appendChild(window.PGWsTaskFields.part(part, newFieldParts(ctx), out));

        var target = state.focus ? ctx.fieldsBox.querySelector('[data-ws-tr-key="' + state.focus + '"]') : null;

        if (target && state.reopen && (target.tagName === 'BUTTON')) {
            target.click();
        } else if (target) {
            target.focus({ preventScroll: true });
        }
    }

    // The task page's helpers, with hold() in the place of a write.
    function newFieldParts(ctx) {
        return Object.assign(fieldParts(), {
            hold: function (part, row, value, focus) {
                var channel = ctx.fieldChannel;
                var held = newFieldsHeld(ctx) || {};

                held[row.id] = String(value);
                ctx.h.api('ws_task_field_new', { channel_id: channel, values: JSON.stringify(held) }).then(function (answer) {
                    // A picker opened meanwhile opens again over the drawing;
                    // a box typed in meanwhile keeps its text and the focus.
                    if (ctx.fieldChannel === channel) {
                        var typed = window.PGWsTaskFields.typedBox('tf-' + row.id);

                        ctx.fieldDrawer = answer.field_drawer;
                        newFieldsDraw(ctx, { focus: typed ? typed.key : focus, reopen: pickerOn(focus), typed: typed });
                    }
                }).catch(function (error) {
                    if (ctx.fieldChannel === channel) {
                        newFieldsDraw(ctx, { why: { key: 'tf-' + row.id, text: (error && error.message) ? error.message : ctx.h.t('error_generic') }, focus: 'tf-' + row.id });
                    }
                });
            }
        });
    }

    // New task (board E): the title, a quiet description line, the chips
    // (the people, "Due date", the column it starts in, "Add") and the
    // foot's "Cancel" and "Create the task". "Add" offers what the old
    // "More" held; a value chosen becomes a chip. The chips write the
    // drawer's form, kept hidden, and "Create the task" sends it as before;
    // Ctrl+Enter creates too.
    function newForm(drawer, body, h) {
        var f = drawer.fields;
        var node = drawer.node;
        var title = f.title;
        var desc = f.description.input.closest('.ws-desc-field');
        var form = h.el('div', 'ws-tr-form d-none');
        var top = h.el('div', 'ws-tr-top ws-tr-nt');
        var facts = h.el('div', 'ws-tr-top-facts');
        var ctx = { drawer: drawer, task: null, h: h, body: body, editable: true, state: {}, reopen: '' };

        closePicker(true);
        reset(node);

        if (!title || !desc) {
            return;
        }

        // A duplicate's and a linked list's notes stay first; the rest of
        // the form is kept, hidden, for the chips to write.
        Array.prototype.slice.call(body.children).forEach(function (child) {
            if (!child.classList.contains('ws-task-link-note')) {
                form.appendChild(child);
            }
        });

        node.classList.add('ws-tr', 'ws-tr-new');
        title.className = 'ws-tr-nt-title';
        title.placeholder = h.t('tr_task_title');
        title.setAttribute('aria-label', h.t('title'));
        top.appendChild(title);
        desc.classList.add('ws-tr-nt-desc');
        f.description.input.setAttribute('data-placeholder', h.t('tr_add_description'));
        f.description.input.setAttribute('aria-label', h.t('description'));
        top.appendChild(desc);
        ctx.factsBox = h.el('div', 'ws-tr-facts ws-tr-nt-facts');
        facts.appendChild(ctx.factsBox);
        top.appendChild(facts);
        ctx.fieldsBox = h.el('div', 'ws-tr-nt-fields');
        top.appendChild(ctx.fieldsBox);
        f.warnings.className = 'ws-tr-nt-warn';
        top.appendChild(f.warnings);
        body.appendChild(top);
        body.appendChild(form);

        ctx.pickers = newPickers(ctx);
        ctx.fresh = function (key) {
            var reopen = ctx.reopen;
            var search = ctx.search || '';

            closePicker(true);
            ctx.reopen = '';

            if (key === 'channel') {
                newHead(ctx);

                if (ctx.fieldChannel !== (parseInt(f.channel.value, 10) || 0)) {
                    newFieldsLoad(ctx);
                }
            }

            newChips(ctx);
            drawer.check();

            var target = node.querySelector('[data-ws-tr-key="' + key + '"]') || ctx.factsBox.querySelector('[data-ws-tr-key="add"]');

            // People are chosen one after another: the list stays open.
            if ((reopen === 'people') && target) {
                target.click();

                var find = picker && picker.box.querySelector('.ws-tr-search');

                if (find) {
                    find.value = search;
                    find.dispatchEvent(new Event('input'));
                    find.focus();
                }
            } else if (target) {
                target.focus({ preventScroll: true });
            }
        };

        // The values go with "Create the task"; a refused one is said
        // under its control and the window stays open.
        drawer.newFieldValues = function () {
            return newFieldsHeld(ctx);
        };
        drawer.fieldRefused = function (key, text) {
            if (!ctx.fieldsBox.querySelector('[data-ws-tr-row="' + key + '"]')) {
                return false;
            }

            newFieldsDraw(ctx, { why: { key: key, text: text }, focus: key });

            return true;
        };

        newHead(ctx);
        newChips(ctx);
        newFieldsLoad(ctx, (drawer.defaults || {}).fields);

        [title, desc].forEach(function (field) {
            field.addEventListener('keydown', function (event) {
                if ((event.key === 'Enter') && (event.ctrlKey || event.metaKey) && !event.isComposing) {
                    event.preventDefault();
                    drawer.save(false);
                }
            });
        });

        window.requestAnimationFrame(function () {
            if (document.body.contains(title)) {
                title.focus({ preventScroll: true });
            }
        });
    }

    window.PGWsTaskRead = { page: page, again: again, newForm: newForm };
})();
