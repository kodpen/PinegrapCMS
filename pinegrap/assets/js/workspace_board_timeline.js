/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the "Timeline" view of a channel's Board tab
 * (workspace_board_channel.js mounts it): the channel's tasks with a start
 * or a due date as rows grouped by the board's columns, each a bar from its
 * start day to its due day (a diamond when it has one date), today as a
 * line, and an arrow from each task waited for (ws_task_links). A bar that
 * starts on or before the due day of a task it waits for is rose.
 *
 * Three scales: "Week" (a day is 75 px), "Month" (30 px) and "Quarter" (a
 * week is 80 px). The task pane stays while the grid scrolls sideways; "‹",
 * "Today" and "›" stand in its head. Tasks without a date wait in the
 * folded "No date" row under the grid.
 *
 * Under 768 px there are no bars: the tasks are a list grouped by the week
 * of their due date (the start when there is none), a late open task in
 * the current week.
 *
 * Who may change a task moves its bar: by its body (both dates, through
 * ws_task_move), by a grip at either end (that date, through ws_task_save)
 * or, a diamond, whole; from the keyboard Left and Right move it a day,
 * Shift the due date, Alt the start date. ctx.move saves (the board's
 * clash and repeating-task questions); a move not saved goes back.
 *
 * The pure parts (the scale's widths, a bar's box, the rows, the "starts
 * too early" rule, the weeks, a move's days, keys and save) are on
 * window.PGWsTimeline for the tests.
 *
 * Bundled into assets/js/workspace_board_channel.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var DAY_MS = 86400000;

    // The width of a day on each scale, in px; "Quarter" draws a week 80 px.
    var SCALES = { week: 75, month: 30, quarter: 80 / 7 };

    // Days one press of "‹" or "›" moves: the scale's unit.
    var STEPS = { week: 7, month: 30, quarter: 91 };

    var MIN_BAR = 8;
    var ROW = 40;
    var GROUP = 36;
    var TITLE_INSIDE = 150;

    // The narrowest bar that takes a grip at each end and keeps a body to
    // drag between them.
    var GRIPS_FIT = 24;
    var NO_DATE_PAGE = 50;
    var CARD_DELAY = 400;

    // A bar's tone by its task's status; rose only says "starts too early".
    var STATUS_TONES = { todo: 'gray', doing: 'blue', waiting: 'amber', done: 'teal', cancelled: 'gray' };

    // Where a part's name is kept (part()).
    var PART = 'data-ws-btl-part';

    // ── Pure parts ──

    // A Y-m-d date as a day number (days since 1970-01-01), null for none.
    function dayNumber(value) {
        var match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value || ''));

        if (!match || (match[1] === '0000')) {
            return null;
        }

        return Math.round(Date.UTC(+match[1], +match[2] - 1, +match[3]) / DAY_MS);
    }

    function scaleOf(scale) {
        return SCALES.hasOwnProperty(scale) ? scale : 'month';
    }

    function dayWidth(scale) {
        return SCALES[scaleOf(scale)];
    }

    // The first day of a day's week (day 0 was a Thursday); firstDay is the
    // day a week starts on, 0 (Sunday) to 6, Monday when not given.
    function weekStart(day, firstDay) {
        var first = (typeof firstDay === 'number') ? firstDay : 1;

        return day - ((((day + 4 - first) % 7) + 7) % 7);
    }

    // Monday 0 … Sunday 6.
    function weekday(day) {
        return (((day + 3) % 7) + 7) % 7;
    }

    // A task's days: start and end, one when it has a single date; null
    // without a date.
    function span(item) {
        var start = dayNumber(item.start_date);
        var end = dayNumber(item.due_date);

        if ((start === null) && (end === null)) {
            return null;
        }

        var one = (start === null) || (end === null);

        start = (start === null) ? end : start;
        end = (end === null) ? start : end;

        return { start: Math.min(start, end), end: Math.max(start, end), one: one };
    }

    // Where a bar stands on the grid: 2 px free at both ends, never under
    // 8 px wide.
    function barBox(days, origin, width) {
        return {
            left: (days.start - origin) * width + 2,
            width: Math.max(MIN_BAR, (days.end - days.start + 1) * width - 4)
        };
    }

    // The board's columns as groups of dated rows, in the order the Board
    // keeps in that column; a column without a dated task is left out. The
    // tasks without a date come back apart, in the columns' order.
    function rows(columns) {
        var groups = [];
        var undated = [];

        (columns || []).forEach(function (column) {
            var dated = [];

            (column.items || []).forEach(function (item) {
                var days = span(item);

                if (days) {
                    dated.push({ item: item, span: days, column: column });
                } else {
                    undated.push({ item: item, column: column });
                }
            });

            if (dated.length) {
                groups.push({ column: column, rows: dated });
            }
        });

        return { groups: groups, undated: undated };
    }

    // Whether days start on or before the end of another task's days: a
    // finished task has ended, whatever day it was due.
    function startsBefore(days, other, otherDays) {
        return (other.open !== false) && (days.start <= otherDays.end);
    }

    // The task waited for that the item starts on or before the end of,
    // null when none: such a bar "starts too early".
    function tooEarly(item, byId) {
        var own = span(item);
        var found = null;

        if (!own) {
            return null;
        }

        (item.blocked_by || []).some(function (id) {
            var other = byId[id];
            var days = other ? span(other) : null;

            if (days && startsBefore(own, other, days)) {
                found = other;
            }

            return !!found;
        });

        return found;
    }

    // The rows of the phone list by week: the week of the due date (the
    // start without one); a late open task stands in the current week.
    // Weeks in time order, each with kind last, this, next or ''. firstDay
    // is the board's first_day, so "This week" ends where the figure "Due
    // this week" does.
    function weeks(entries, today, firstDay) {
        var current = weekStart(today, firstDay);
        var byWeek = {};
        var out = [];

        (entries || []).forEach(function (entry) {
            var late = entry.item.open && (dayNumber(entry.item.due_date) !== null) && (dayNumber(entry.item.due_date) < today);
            var week = late ? current : weekStart(entry.span.end, firstDay);

            if (!byWeek[week]) {
                byWeek[week] = { start: week, kind: { '-7': 'last', '0': 'this', '7': 'next' }[String(week - current)] || '', rows: [] };
                out.push(byWeek[week]);
            }

            byWeek[week].rows.push(entry);
        });

        out.sort(function (a, b) { return a.start - b.start; });
        out.forEach(function (week) {
            week.rows.sort(function (a, b) {
                return (a.span.end - b.span.end) || (a.span.start - b.span.start) || (a.item.id - b.item.id);
            });
        });

        return out;
    }

    // The days the grid draws: from the Monday a week before the earliest
    // task or two weeks before today, to two weeks after the latest task,
    // at least wide enough to fill a screen; at most two years either side.
    function range(groups, today, scale) {
        var first = today - 14;
        var last = today + 30;

        groups.forEach(function (group) {
            group.rows.forEach(function (row) {
                first = Math.min(first, row.span.start);
                last = Math.max(last, row.span.end);
            });
        });

        first = weekStart(Math.max(first, today - 730)) - 7;
        last = Math.min(last, today + 730) + 14;

        return { origin: first, days: Math.max(last - first + 1, Math.ceil(1800 / dayWidth(scale))) };
    }

    // The path of a dependency's arrow: it leaves the lower (or upper) edge
    // of the bar waited for 12 px before its end and enters the waiting
    // bar's start, turning back around it when that start is earlier.
    function arrowPath(x1, y1, x2, y2) {
        var down = y2 > y1;
        var sx = x1 - 12;
        var sy = y1 + (down ? 12 : -12);

        if (x2 - 6 > sx + 6) {
            return 'M' + sx + ' ' + sy + ' V' + y2 + ' H' + (x2 - 6);
        }

        return 'M' + sx + ' ' + sy + ' V' + (y2 + (down ? -20 : 20)) + ' H' + (x2 - 14) + ' V' + y2 + ' H' + (x2 - 6);
    }

    // The whole days a drag of dx px stands for on a scale of w px a day.
    function snapDays(dx, w) {
        var days = Math.round(dx / w);

        return days === 0 ? 0 : days;
    }

    // The days after a move of delta days. mode: 'bar' moves both ends,
    // 'start' or 'end' one end, which never passes the other (the bar stays
    // at least a day long); a task with one date moves that date whatever
    // the mode.
    function moved(days, mode, delta) {
        if (days.one || (mode === 'bar')) {
            return { start: days.start + delta, end: days.end + delta, one: days.one };
        }

        if (mode === 'start') {
            return { start: Math.min(days.start + delta, days.end), end: days.end, one: false };
        }

        return { start: days.start, end: Math.max(days.end + delta, days.start), one: false };
    }

    // What a key does to a bar: Left and Right a day, Shift the due date,
    // Alt the start date; null for any other key.
    function keyMove(key, shift, alt) {
        var delta = { ArrowLeft: -1, ArrowRight: 1 }[key];

        if (!delta) {
            return null;
        }

        return { mode: shift ? 'end' : (alt ? 'start' : 'bar'), delta: delta };
    }

    // What a drag of dx, dy px does, told by its first pixels: 'row' takes
    // the row up or down, 'days' moves the dates; '' while it is still a
    // press. grip: an end held, which moves sideways only; rows: whether the
    // row may be moved.
    function dragWay(dx, dy, grip, rows) {
        if (rows && !grip && (Math.abs(dy) >= 4) && (Math.abs(dy) > Math.abs(dx))) {
            return 'row';
        }

        return (Math.abs(dx) >= 4) ? 'days' : '';
    }

    // Where a row held at y stands among the rows drawn: the group and the
    // place in it (0 first), the held row counted. groups: {top, count,
    // folded}, top of the first row; a folded group takes nothing. The upper
    // half of a group's head ends the group above it.
    function rowSpot(groups, y) {
        var spot = null;

        groups.forEach(function (group, index) {
            if (!group.folded && (!spot || (y >= group.top - GROUP / 2))) {
                spot = { group: index, index: Math.max(0, Math.min(group.count, Math.round((y - group.top) / ROW))) };
            }
        });

        return spot;
    }

    // A spot's place without the row itself, which stands in the group own
    // at index.
    function spotPlace(spot, own, index) {
        return ((spot.group === own) && (spot.index > index)) ? spot.index - 1 : spot.index;
    }

    // The spot one place up or down, null at either end: past a group's last
    // place the first one of the next group that is not folded.
    function nextSpot(groups, own, index, spot, step) {
        var group = spot.group;
        var place = spotPlace(spot, own, index) + step;
        var last = function () { return groups[group].count - ((group === own) ? 1 : 0); };

        if ((place < 0) || (place > last())) {
            do {
                group += step;
            } while (groups[group] && groups[group].folded);

            if (!groups[group]) {
                return null;
            }

            place = (step > 0) ? 0 : last();
        }

        return { group: group, index: ((group === own) && (place > index)) ? place + 1 : place };
    }

    // The cards a row dropped at a place among a group's rows lands between,
    // as the column knows them, tasks without a date too: directly under the
    // row above it, else directly over the row below it. null where it
    // stands already. items: the column's; ids: its rows; index: the place
    // without the row itself.
    function dropBetween(items, ids, id, index) {
        var rest = items.map(function (item) { return item.id; }).filter(function (other) { return other !== id; });
        var shown = ids.filter(function (other) { return other !== id; });
        var at;

        if (ids.indexOf(id) === index) {
            return null;
        }

        if (index > 0) {
            at = rest.indexOf(shown[index - 1]);

            return { after: rest[at], before: rest[at + 1] || 0 };
        }

        at = rest.indexOf(shown[0]);

        return { after: rest[at - 1] || 0, before: rest[at] || 0 };
    }

    // Who may move a task's mark: who may change the task.
    function mayMove(item) {
        return !!item && ((item.kind || 'task') === 'task') && !!item.can_edit;
    }

    // Whether "No date" shows its rows: as its fold left it, else open in
    // the empty view (emptyView) and closed beside the grid.
    function noDateShown(state, emptyView) {
        return (state.noDateOpen === null) ? !!emptyView : !!state.noDateOpen;
    }

    // A day number as Y-m-d.
    function dayDate(day) {
        return new Date(day * DAY_MS).toISOString().slice(0, 10);
    }

    // The save of a move from days to next, null when nothing changed.
    // Both dates moved together, and a lone due date, go through ws_task_move
    // (ws_task_move_dates() keeps the length; the newest copy of a repeating
    // task asks about the copies after it); one end, and a lone start date,
    // through ws_task_save.
    function moveRequest(item, days, mode, next) {
        var hasDue = dayNumber(item.due_date) !== null;

        if ((next.start === days.start) && (next.end === days.end)) {
            return null;
        }

        if ((days.one || (mode === 'bar')) && hasDue) {
            return { action: 'ws_task_move', series: !!item.series_latest, data: { task_id: item.id, date: dayDate(next.end) } };
        }

        if (days.one) {
            return { action: 'ws_task_save', series: false, data: { task_id: item.id, start_date: dayDate(next.start) } };
        }

        if (mode === 'start') {
            return { action: 'ws_task_save', series: false, data: { task_id: item.id, start_date: dayDate(next.start) } };
        }

        return { action: 'ws_task_save', series: false, data: { task_id: item.id, due_date: dayDate(next.end) } };
    }

    // The bar that has the focus after a drawing (0: none): the one it is on
    // now (had), else the one the keys moved, unless the reader went on
    // elsewhere on the page meanwhile.
    function focusAfter(movedId, had, elsewhere) {
        return elsewhere ? 0 : (had || movedId);
    }

    // ── Drawing ──

    // What stays across redraws of one board: folded groups, "No date"
    // open (null until its fold is used) and how many of its rows show, the
    // day at the grid's left edge, the moves being saved (task id: its new
    // days, done once the server has them).
    function freshState() {
        return { folded: {}, noDateOpen: null, noDateShown: NO_DATE_PAGE, leftDay: null, leftScale: '', focusId: 0, focusPart: '', saving: {} };
    }

    // A row on the days being saved for it: the cards still carry the old
    // ones until the board is read again.
    function savingRow(state, row) {
        var move = state.saving[row.item.id];

        return move ? { item: row.item, span: move.days, column: row.column } : row;
    }

    // The board was read again: the cards carry the days saved by then.
    function settle(state) {
        Object.keys(state.saving).forEach(function (id) {
            if (state.saving[id].done) {
                delete state.saving[id];
            }
        });
    }

    // The parts pressed or reached with the keys have a name that stays when
    // they are drawn again: the one that had the focus gets it back.
    function part(node, name) {
        node.setAttribute(PART, name);
    }

    function focusedPart(host) {
        var node = document.activeElement;

        return (node && host.contains(node)) ? (node.getAttribute(PART) || '') : '';
    }

    function refocus(root, ctx) {
        var name = ctx.state.focusPart;
        var active = document.activeElement;

        ctx.state.focusPart = '';

        if (!name || (active && (active !== document.body))) {
            return;
        }

        Array.prototype.some.call(root.querySelectorAll('[' + PART + ']'), function (node) {
            if (node.getAttribute(PART) !== name) {
                return false;
            }

            node.focus({ preventScroll: true });

            return true;
        });
    }

    function locale() {
        return document.documentElement.getAttribute('lang') || undefined;
    }

    function formatter(options) {
        try {
            return new Intl.DateTimeFormat(locale(), Object.assign({ timeZone: 'UTC' }, options));
        } catch (error) {
            return new Intl.DateTimeFormat(undefined, Object.assign({ timeZone: 'UTC' }, options));
        }
    }

    function dateOf(day) {
        return new Date(day * DAY_MS);
    }

    function yearOf(day) {
        return dateOf(day).getUTCFullYear();
    }

    // Day, month and year, for a day of another year than today's.
    function dated(ctx) {
        ctx.fmt.dated = ctx.fmt.dated || formatter({ day: 'numeric', month: 'short', year: 'numeric' });

        return ctx.fmt.dated;
    }

    // A day in words: "25 Nov", of another year "25 Nov 2027".
    function dayText(ctx, day) {
        return ((yearOf(day) === yearOf(ctx.today)) ? ctx.fmt.short : dated(ctx)).format(dateOf(day));
    }

    // Two days in words: "25 Nov – 28 Nov"; with a day of another year as the
    // panel's other ranges: a year both share once, else each its own, in the
    // language's own order ("25 Jan – 7 Feb 2027", "28 Dec 2026 – 3 Jan 2027").
    function spanText(ctx, start, end) {
        if ((yearOf(start) === yearOf(ctx.today)) && (yearOf(end) === yearOf(ctx.today))) {
            return dayText(ctx, start) + ' – ' + dayText(ctx, end);
        }

        if (dated(ctx).formatRange) {
            // The browser puts thin spaces around the dash.
            return dated(ctx).formatRange(dateOf(start), dateOf(end)).replace(/\u2009/g, ' ');
        }

        return dated(ctx).format(dateOf(start)) + ' – ' + dated(ctx).format(dateOf(end));
    }

    // The words of a task's days: "25 Nov – 28 Nov", "Due 30 Nov", "25 Nov";
    // a task starting the day it is due reads that day once, as due.
    function daysText(ctx, item, days) {
        if (!days.one && (days.start !== days.end)) {
            return spanText(ctx, days.start, days.end);
        }

        return (dayNumber(item.due_date) !== null) ? ctx.t('cb_tl_due', dayText(ctx, days.end)) : dayText(ctx, days.start);
    }

    function lateText(ctx, item) {
        if (!item.open || !(item.due_late > 0)) {
            return '';
        }

        return (item.due_late === 1) ? ctx.t('cb_late_one') : ctx.t('cb_late', item.due_late);
    }

    function columnDot(ctx, column) {
        return ctx.k.el('span', 'ws-cb-dot ws-cb-tone-' + ((column.stage && column.stage.tone) || 'gray'));
    }

    function face(ctx, item, size) {
        var person = (item.assignees || [])[0];

        return person ? ctx.k.avatar(person, size) : null;
    }

    // The whole view into host. ctx: k, t, data (ws_channel_board by
    // status), scale, open(item), state (freshState()), and what a move asks
    // of the board: hold(), near(), still(), place(), move(), again().
    function draw(host, ctx) {
        var k = ctx.k;
        var narrow = !!(window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches);
        var sorted = rows(ctx.data.columns);
        var root = k.el('div', 'ws-btl');

        ctx.today = dayNumber(ctx.data.today) || Math.floor(Date.now() / DAY_MS);
        ctx.scale = scaleOf(ctx.scale);
        ctx.fmt = {
            short: formatter({ day: 'numeric', month: 'short' }),
            month: formatter({ month: 'long', year: 'numeric' }),
            weekday: formatter({ weekday: 'short' })
        };
        ctx.byId = {};
        (ctx.data.columns || []).forEach(function (column) {
            (column.items || []).forEach(function (item) { ctx.byId[item.id] = item; });
        });

        ctx.state.focusPart = ctx.state.focusPart || focusedPart(host);

        while (host.firstChild) {
            host.removeChild(host.firstChild);
        }

        host.appendChild(root);

        if (!sorted.groups.length) {
            var empty = k.el('div', 'ws-btl-empty');

            empty.appendChild(k.icon('bi-bar-chart-steps', ''));
            empty.appendChild(k.el('b', '', ctx.t('cb_tl_empty')));
            empty.appendChild(k.el('span', '', ctx.t('cb_tl_empty_line')));
            root.appendChild(empty);
            noDate(root, ctx, sorted.undated, true);
            refocus(root, ctx);
            return;
        }

        if (narrow) {
            phoneList(root, ctx, sorted);
        } else {
            grid(root, ctx, sorted);
        }

        noDate(root, ctx, sorted.undated, false);
        refocus(root, ctx);
    }

    // The task pane and the grid.
    function grid(root, ctx, sorted) {
        var k = ctx.k;
        var w = dayWidth(ctx.scale);
        var days = range(sorted.groups, ctx.today, ctx.scale);
        var origin = days.origin;
        var frame = k.el('div', 'ws-btl-grid');
        var left = k.el('div', 'ws-btl-left');
        var right = k.el('div', 'ws-btl-right');
        var canvas = k.el('div', 'ws-btl-canvas');
        var body = k.el('div', 'ws-btl-body');
        var marks = {};
        var y = 0;

        // Where each group's rows stand, for a row moved up or down.
        ctx.groups = [];
        ctx.frame = frame;
        ctx.body = body;
        canvas.style.width = Math.round(days.days * w) + 'px';
        left.appendChild(navs(ctx, right, w, origin));
        canvas.appendChild(scaleHead(ctx, origin, days.days, w));

        sorted.groups.forEach(function (group) {
            var key = group.column.key;
            var folded = !!ctx.state.folded[key];
            var head = k.button('ws-btl-group');

            part(head, 'group:' + key);
            head.setAttribute('aria-expanded', folded ? 'false' : 'true');
            head.appendChild(k.icon(folded ? 'bi-chevron-right' : 'bi-chevron-down', 'ws-btl-chevron'));
            head.appendChild(columnDot(ctx, group.column));
            head.appendChild(k.el('span', 'ws-btl-group-name', group.column.title));
            head.appendChild(k.el('span', 'ws-btl-count', String(group.rows.length)));
            head.addEventListener('click', function () {
                ctx.state.folded[key] = !folded;
                draw(root.parentNode, ctx);
            });
            left.appendChild(head);
            body.appendChild(k.el('div', 'ws-btl-lane ws-btl-lane-group'));
            y += GROUP;
            ctx.groups.push({ column: group.column, top: y, count: group.rows.length, folded: folded, ids: group.rows.map(function (row) { return row.item.id; }) });

            if (folded) {
                return;
            }

            group.rows.forEach(function (read) {
                var row = savingRow(ctx.state, read);
                var item = row.item;
                var paneRow = k.button('ws-btl-row' + ((item.status === 'done') ? ' is-done' : ''));
                var lane = k.el('div', 'ws-btl-lane');
                var person = face(ctx, item, '22px');

                part(paneRow, 'row:' + item.id);
                paneRow.appendChild(k.el('span', 'ws-btl-number', item.number));
                paneRow.appendChild(k.el('span', 'ws-btl-title', item.title));

                if (person) {
                    paneRow.appendChild(person);
                }

                paneRow.addEventListener('click', function () {
                    if (!paneRow.hasAttribute('data-moved')) {
                        ctx.open(item);
                    }
                });
                left.appendChild(paneRow);

                var mark = barNode(ctx, row, origin, w);

                mark.nodes.forEach(function (node) { lane.appendChild(node); });
                body.appendChild(lane);
                marks[item.id] = { row: row, y: y + ROW / 2, top: y, box: mark.box, bar: mark.bar, pane: paneRow, lane: lane, group: ctx.groups.length - 1 };
                hover(ctx, body, paneRow, lane, mark.bar, marks[item.id]);
                steer(ctx, root, lane, marks[item.id], origin, w);
                carryByTitle(ctx, root, marks[item.id]);
                y += ROW;
            });
        });

        canvas.appendChild(body);
        backdrop(ctx, body, origin, days.days, w);
        body.appendChild(arrows(ctx, marks, Math.round(days.days * w), y));
        right.appendChild(canvas);
        frame.appendChild(left);
        frame.appendChild(right);
        root.appendChild(frame);
        ctx.live = k.el('div', 'visually-hidden');
        ctx.live.setAttribute('aria-live', 'polite');
        root.appendChild(ctx.live);
        scrolling(ctx, right, w, origin);

        // The bar the keys moved keeps the focus after the board is read again.
        if (ctx.state.focusId && marks[ctx.state.focusId]) {
            marks[ctx.state.focusId].bar.focus({ preventScroll: true });
        }

        ctx.state.focusId = 0;

        // Said by the region the new drawing put in the page.
        if (ctx.state.said) {
            ctx.live.textContent = ctx.state.said;
            ctx.state.said = '';
        }
    }

    // "‹", "Today", "›" in the task pane's head.
    function navs(ctx, right, w, origin) {
        var k = ctx.k;
        var head = k.el('div', 'ws-btl-pane-head');
        var back = k.button('pg-icon-button pg-icon-button-sm ws-btl-nav', '', 'bi-chevron-left', ctx.t('cb_tl_back'));
        var today = k.button('pg-button pg-button-sm', ctx.t('cb_tl_today'));
        var next = k.button('pg-icon-button pg-icon-button-sm ws-btl-nav', '', 'bi-chevron-right', ctx.t('cb_tl_next'));

        part(back, 'back');
        part(today, 'today');
        part(next, 'next');
        back.addEventListener('click', function () { right.scrollBy({ left: -STEPS[ctx.scale] * w, behavior: 'smooth' }); });
        next.addEventListener('click', function () { right.scrollBy({ left: STEPS[ctx.scale] * w, behavior: 'smooth' }); });
        today.addEventListener('click', function () { right.scrollTo({ left: todayLeft(ctx, right, w, origin), behavior: 'smooth' }); });
        head.appendChild(back);
        head.appendChild(today);
        head.appendChild(next);

        return head;
    }

    // Today's line at the grid's first third.
    function todayLeft(ctx, right, w, origin) {
        return Math.max(0, (ctx.today - origin) * w - right.clientWidth / 3);
    }

    // Where the grid opens (where it was, else today), the day at its left
    // edge kept, and the empty part dragged to scroll sideways.
    function scrolling(ctx, right, w, origin) {
        var state = ctx.state;
        var drag = null;

        window.requestAnimationFrame(function () {
            right.scrollLeft = ((state.leftDay !== null) && (state.leftScale === ctx.scale)) ? (state.leftDay - origin) * w : todayLeft(ctx, right, w, origin);
            pinMonth(right);
        });
        right.addEventListener('scroll', function () {
            state.leftDay = origin + right.scrollLeft / w;
            state.leftScale = ctx.scale;
            pinMonth(right);
        });
        right.addEventListener('pointerdown', function (event) {
            if ((event.pointerType !== 'mouse') || (event.button !== 0) || event.target.closest('.ws-btl-bar, .ws-btl-dia, .ws-btl-card')) {
                return;
            }

            drag = { x: event.clientX, left: right.scrollLeft };
            right.classList.add('is-panning');
            right.setPointerCapture(event.pointerId);
        });
        right.addEventListener('pointermove', function (event) {
            if (drag) {
                right.scrollLeft = drag.left - (event.clientX - drag.x);
            }
        });
        ['pointerup', 'pointercancel'].forEach(function (name) {
            right.addEventListener(name, function () {
                drag = null;
                right.classList.remove('is-panning');
            });
        });
    }

    // The month at the grid's left edge keeps its name in sight, pushed
    // off by the next month's name.
    function pinMonth(right) {
        var labels = right.querySelectorAll('.ws-btl-months > span');
        var at = right.scrollLeft;

        Array.prototype.forEach.call(labels, function (label, index) {
            var left = parseFloat(label.style.left) || 0;
            var next = labels[index + 1] ? (parseFloat(labels[index + 1].style.left) || 0) : Infinity;
            var shift = ((left < at) && (next > at)) ? Math.min(at - left, Math.max(0, next - left - label.offsetWidth - 8)) : 0;

            label.style.transform = shift ? 'translateX(' + shift + 'px)' : '';
            label.classList.toggle('is-pinned', shift > 0);
        });
    }

    // The two head lines: the months, then the days (a weekday with the
    // number on "Week", each Monday's number on "Quarter").
    function scaleHead(ctx, origin, count, w) {
        var k = ctx.k;
        var head = k.el('div', 'ws-btl-head');
        var months = k.el('div', 'ws-btl-months');
        var line = k.el('div', 'ws-btl-days');
        var day;

        for (day = origin; day < origin + count; day++) {
            var date = dateOf(day);
            var x = (day - origin) * w;

            if ((day === origin) || (date.getUTCDate() === 1)) {
                var month = k.el('span', '', ctx.fmt.month.format(date));

                month.style.left = x + 'px';
                months.appendChild(month);
            }

            if (ctx.scale === 'quarter') {
                if (weekday(day) === 0) {
                    var monday = k.el('span', '', String(date.getUTCDate()));

                    monday.style.left = x + 'px';
                    monday.style.width = (7 * w) + 'px';
                    line.appendChild(monday);
                }
                continue;
            }

            var text = (ctx.scale === 'week') ? ctx.fmt.weekday.format(date) + ' ' + date.getUTCDate() : String(date.getUTCDate());
            var cell = k.el('span', (weekday(day) > 4) ? 'is-weekend' : '');

            cell.style.left = x + 'px';
            cell.style.width = w + 'px';

            if (day === ctx.today) {
                cell.classList.add('is-today');
                cell.appendChild(k.el('b', '', text));
            } else {
                cell.textContent = text;
            }

            line.appendChild(cell);
        }

        head.appendChild(months);
        head.appendChild(line);

        return head;
    }

    // The weekend tint (not on "Quarter"), a rule before each Monday and
    // today's line, under the bars.
    function backdrop(ctx, body, origin, count, w) {
        var k = ctx.k;
        var day;

        for (day = origin; day < origin + count; day++) {
            var x = (day - origin) * w;

            if ((weekday(day) === 5) && (ctx.scale !== 'quarter')) {
                var weekend = k.el('span', 'ws-btl-weekend');

                weekend.style.left = x + 'px';
                weekend.style.width = (2 * w) + 'px';
                body.appendChild(weekend);
            }

            if ((weekday(day) === 0) && (day > origin)) {
                var rule = k.el('span', 'ws-btl-rule');

                rule.style.left = x + 'px';
                body.appendChild(rule);
            }
        }

        if ((ctx.today >= origin) && (ctx.today < origin + count)) {
            var now = k.el('span', 'ws-btl-now');

            now.style.left = ((ctx.today - origin) * w + w / 2 - 1) + 'px';
            body.appendChild(now);
        }
    }

    // A task's mark on its lane: a bar, or a diamond with one date, and the
    // words after it (the title when it is not inside, the lateness).
    function barNode(ctx, row, origin, w) {
        var k = ctx.k;
        var item = row.item;
        var nodes = [];
        var early = tooEarly(item, ctx.byId);
        var late = lateText(ctx, item);
        var bar;
        var box;
        var inside = false;

        if (row.span.one) {
            box = { left: (row.span.start - origin) * w + w / 2 - 7, width: 14 };
            bar = k.el('span', 'ws-btl-dia ws-cb-tone-' + ((row.column.stage && row.column.stage.tone) || 'gray'));
        } else {
            box = barBox(row.span, origin, w);
            inside = box.width >= TITLE_INSIDE;
            bar = k.el('span', 'ws-btl-bar pg-tone-' + (early ? 'rose' : (STATUS_TONES[item.status] || 'gray')));
            bar.style.width = box.width + 'px';

            if (inside) {
                bar.classList.add('has-title');

                if (item.status === 'done') {
                    bar.appendChild(k.icon('bi-check2', ''));
                }

                if (early) {
                    bar.appendChild(k.icon('bi-exclamation-triangle-fill', ''));
                }

                bar.appendChild(document.createTextNode(item.title));
            }
        }

        bar.style.left = box.left + 'px';
        bar.tabIndex = 0;
        bar.setAttribute('role', 'button');
        bar.setAttribute('data-ws-btl-bar', String(item.id));
        bar.setAttribute('aria-label', item.title + ', ' + daysText(ctx, item, row.span));

        // Who may change the task gets a grip at each end of a bar wide
        // enough for them; a diamond and a narrower bar are moved whole
        // (the keys still move one end).
        if (mayMove(item)) {
            bar.classList.add('is-movable');
            bar.setAttribute('aria-description', ctx.t(row.span.one ? 'cb_tl_keys_one' : 'cb_tl_keys') + (mayPlace(ctx, item) ? ' ' + ctx.t('cb_tl_keys_row') : ''));

            if (!row.span.one && (box.width >= GRIPS_FIT)) {
                bar.insertBefore(k.el('span', 'ws-btl-grip is-start'), bar.firstChild);
                bar.appendChild(k.el('span', 'ws-btl-grip is-end'));
            }
        }

        // The click that ends a drag opens nothing.
        bar.addEventListener('click', function () {
            if (bar.hasAttribute('data-moved')) {
                bar.removeAttribute('data-moved');
                return;
            }

            ctx.open(item);
        });
        nodes.push(bar);

        if (!inside || late) {
            var after = k.el('span', 'ws-btl-after');

            after.style.left = (box.left + box.width + (row.span.one ? 10 : 8)) + 'px';

            if (!inside) {
                after.appendChild(document.createTextNode(item.title));
            }

            if (late) {
                after.appendChild(k.el('span', 'ws-btl-late', late));
            }

            if (early && !inside) {
                after.appendChild(k.icon('bi-exclamation-triangle-fill', 'ws-btl-late'));
            }

            nodes.push(after);
        }

        return { nodes: nodes, bar: bar, box: box };
    }

    // The words of a mark while it moves, as its pill reads them: both
    // days, "Due 30 Nov" or "Start 24 Nov".
    function pillText(ctx, item, mode, next) {
        if (next.one) {
            return daysText(ctx, item, next);
        }

        if (mode === 'end') {
            return ctx.t('cb_tl_due', dayText(ctx, next.end));
        }

        if (mode === 'start') {
            return ctx.t('cb_tl_start', dayText(ctx, next.start));
        }

        return daysText(ctx, item, next);
    }

    // Moving a mark of a task the reader may change: by its body (both
    // dates, or a diamond's one date) or a grip (one end), by whole days;
    // Esc puts it back. From the keyboard: Left and Right a day, Shift the
    // due date, Alt the start date; the move is saved a moment after the
    // last key, Enter saves it at once and opens the drawer. Who may not
    // change the task gets Enter alone.
    function steer(ctx, root, lane, mark, origin, w) {
        var k = ctx.k;
        var bar = mark.bar;
        var row = mark.row;
        var item = row.item;
        var drag = null;
        var keyed = null;
        var timer = 0;
        var ghost = null;
        var pill = null;

        // The row taken up or down, by the pointer or the keys.
        var taken = mayPlace(ctx, item) ? carry(ctx, root, mark) : null;

        // A move is being saved: the dates of the card are old until the
        // board is read again, so another move waits, also on the bar a new
        // drawing puts here meanwhile.
        function busy() {
            return !!ctx.state.saving[item.id];
        }

        if (!mayMove(item)) {
            bar.addEventListener('keydown', function (event) {
                if ((event.key === 'Enter') || (event.key === ' ')) {
                    event.preventDefault();
                    ctx.open(item);
                }
            });
            return;
        }

        function boxOf(days) {
            return days.one ? { left: (days.start - origin) * w + w / 2 - 7, width: 14 } : barBox(days, origin, w);
        }

        // The mark drawn at next, the dashed outline at its old place and
        // the pill under it. The board waits while the dates are in hand: a
        // new drawing would take the bar from under the pointer or the keys.
        function show(mode, next) {
            var box = boxOf(next);
            var text = pillText(ctx, item, mode, next);

            if (!ghost) {
                ctx.still(item);
                ghost = k.el('span', 'ws-btl-ghost' + (row.span.one ? ' is-one' : ''));
                ghost.style.left = mark.box.left + 'px';
                ghost.style.width = mark.box.width + 'px';
                lane.insertBefore(ghost, lane.firstChild);
                pill = k.el('span', 'ws-btl-pill');
                lane.appendChild(pill);
            }

            lane.classList.add('is-moving');
            root.classList.add('is-moving');
            bar.style.left = box.left + 'px';

            if (!row.span.one) {
                bar.style.width = box.width + 'px';
            }

            bar.setAttribute('data-mode', mode);
            pill.textContent = text;
            pill.style.left = box.left + 'px';
            ctx.live.textContent = text;
        }

        // Back to where it was drawn.
        function putBack() {
            if (ghost) {
                ghost.remove();
                pill.remove();
                ghost = null;
                pill = null;
            }

            lane.classList.remove('is-moving');
            root.classList.remove('is-moving');
            bar.removeAttribute('data-mode');
            bar.style.left = mark.box.left + 'px';

            if (!row.span.one) {
                bar.style.width = mark.box.width + 'px';
            }
        }

        // Let go without a save.
        function leave() {
            putBack();
            ctx.still(null);
        }

        function save(mode, next) {
            var request = moveRequest(item, row.span, mode, next);

            if (!request) {
                leave();
                return;
            }

            var move = { days: next, done: false };

            ctx.state.saving[item.id] = move;
            ctx.move(request, function () {
                // Nothing saved (refused, called off, failed): it goes back.
                delete ctx.state.saving[item.id];
                ctx.state.focusId = 0;
                putBack();

                // Another drawing of it stands on the board by now.
                if (bar.isConnected === false) {
                    ctx.again();
                }
            }, function () {
                move.done = true;
            });
            ctx.still(null);
        }

        function onKeyEsc(event) {
            if ((event.key === 'Escape') && drag) {
                event.preventDefault();
                event.stopPropagation();
                end(null);
            }
        }

        function end(event) {
            var done = drag;

            drag = null;
            document.removeEventListener('keydown', onKeyEsc, true);
            bar.classList.remove('is-dragging');

            if (!done || !done.started) {
                return;
            }

            noClick(bar, !!event);

            if (done.way === 'row') {
                taken.end(!!event && (event.type !== 'pointercancel'), false);
                return;
            }

            if (!event || (event.type === 'pointercancel')) {
                leave();
                return;
            }

            save(done.mode, moved(row.span, done.mode, snapDays(event.clientX - done.x, w)));
        }

        bar.addEventListener('pointerdown', function (event) {
            var grip = event.target.closest('.ws-btl-grip');

            // A second finger takes nothing: the first one's days would be
            // counted from it.
            if ((event.button !== 0) || (event.isPrimary === false) || drag || keyed || busy() || (taken && taken.held())) {
                return;
            }

            drag = { id: event.pointerId, x: event.clientX, y: event.clientY, started: false, way: '', grip: !!grip, mode: row.span.one ? 'bar' : (grip ? (grip.classList.contains('is-start') ? 'start' : 'end') : 'bar') };
            bar.setPointerCapture(event.pointerId);
            document.addEventListener('keydown', onKeyEsc, true);
        });
        bar.addEventListener('pointermove', function (event) {
            if (!drag || (event.pointerId !== drag.id)) {
                return;
            }

            // A few pixels first, so a click still opens the drawer; they
            // decide what the drag does until it ends.
            drag.way = drag.way || dragWay(event.clientX - drag.x, event.clientY - drag.y, drag.grip, !!taken);

            if (!drag.way) {
                return;
            }

            if (drag.way === 'row') {
                if (!drag.started) {
                    taken.start(drag.y);
                }

                drag.started = true;
                taken.to(event.clientX, event.clientY);
                return;
            }

            drag.started = true;
            bar.classList.add('is-dragging');
            show(drag.mode, moved(row.span, drag.mode, snapDays(event.clientX - drag.x, w)));
        });
        ['pointerup', 'pointercancel'].forEach(function (name) {
            bar.addEventListener(name, function (event) {
                if (drag && (event.pointerId === drag.id)) {
                    end(event);
                } else if (!drag && bar.hasAttribute('data-moved')) {
                    noClick(bar, true);
                }
            });
        });

        bar.addEventListener('keydown', function (event) {
            var step = keyMove(event.key, event.shiftKey, event.altKey);
            var press = (event.key === 'Enter') || (event.key === ' ');

            // Held down, Enter and Space are one press; Space, which takes
            // the row, waits while the dates are being saved.
            if (press && (event.repeat || (taken && (event.key === ' ') && busy()))) {
                event.preventDefault();
                return;
            }

            if (taken && !busy() && !drag && taken.key(event, keyed)) {
                return;
            }

            if (step) {
                event.preventDefault();

                if (busy()) {
                    return;
                }

                step.mode = row.span.one ? 'bar' : step.mode;

                // Another end chosen mid-way: the keys start again from there.
                if (!keyed || (keyed.mode !== step.mode)) {
                    if (keyed) {
                        putBack();
                    }

                    keyed = { mode: step.mode, delta: 0 };
                }

                keyed.delta += step.delta;
                show(keyed.mode, moved(row.span, keyed.mode, keyed.delta));
                window.clearTimeout(timer);
                timer = window.setTimeout(flush, 900);
                return;
            }

            if (event.key === 'Escape' && keyed) {
                event.preventDefault();
                window.clearTimeout(timer);
                keyed = null;
                leave();
                return;
            }

            if (press) {
                event.preventDefault();
                flush();
                ctx.open(item);
            }
        });
        bar.addEventListener('blur', function () {
            if (keyed) {
                flush();
            }

            if (taken && taken.held() && !drag) {
                taken.end(false, true);
            }
        });

        // The keys' move saved; the bar keeps the focus when the board is
        // read again.
        function flush() {
            var done = keyed;

            window.clearTimeout(timer);
            keyed = null;

            if (!done) {
                return;
            }

            if (document.activeElement === bar) {
                ctx.state.focusId = item.id;
            }

            save(done.mode, moved(row.span, done.mode, done.delta));
        }
    }

    // The click that follows a drag opens nothing. After Esc (over: false)
    // the button is still down: the click comes only once it is let go.
    function noClick(node, over) {
        node.setAttribute('data-moved', '1');

        if (over) {
            window.setTimeout(function () { node.removeAttribute('data-moved'); }, 0);
        }
    }

    // Whether a row may be moved up and down: as a card on the Board.
    function mayPlace(ctx, item) {
        return !!ctx.place && mayMove(item);
    }

    // A row held: it goes with the pointer, a line between the rows shows
    // where it lands; the drop is the Board's (ctx.place()). From the
    // keyboard, as a card there: Space picks it up, Up and Down choose the
    // place, on into the group above or below, Enter puts it down, Esc puts
    // it back.
    function carry(ctx, root, mark) {
        var k = ctx.k;
        var item = mark.row.item;
        var own = ctx.groups[mark.group];
        var line = null;
        var spot = null;
        var from = 0;
        var y = 0;
        var index = own.ids.indexOf(item.id);

        function draw() {
            var group = ctx.groups[spot.group];

            line.style.top = (ctx.body.getBoundingClientRect().top - ctx.frame.getBoundingClientRect().top + group.top + spot.index * ROW) + 'px';
        }

        function follow() {
            var by = y - from - ctx.body.getBoundingClientRect().top;

            [mark.pane, mark.lane].forEach(function (node) { node.style.transform = 'translateY(' + by + 'px)'; });
            spot = rowSpot(ctx.groups, mark.top + ROW / 2 + by);
            draw();
        }

        function begin() {
            spot = { group: mark.group, index: index };
            line = k.el('span', 'ws-btl-drop');
            ctx.frame.appendChild(line);
            root.classList.add('is-moving');
            mark.pane.classList.add('is-held');
            mark.lane.classList.add('is-held');
            ctx.hold(item);
            draw();
        }

        function say(text) {
            ctx.live.textContent = text;
        }

        return {
            held: function () { return !!line; },
            start: function (at) {
                from = at - ctx.body.getBoundingClientRect().top;
                begin();
                // The page scrolls under a pointer that rests.
                document.addEventListener('scroll', follow, true);
            },
            to: function (toX, toY) {
                y = toY;
                ctx.near(toX, y);
                follow();
            },
            // drop: put down where the line stands; keys: the bar keeps the focus.
            end: function (drop, keys) {
                var group = ctx.groups[spot.group];
                var between = drop ? dropBetween(group.column.items, group.ids, item.id, spotPlace(spot, mark.group, index)) : null;
                var columns = ctx.data.columns;

                document.removeEventListener('scroll', follow, true);
                line.remove();
                line = null;
                root.classList.remove('is-moving');
                [mark.pane, mark.lane].forEach(function (node) {
                    node.classList.remove('is-held');
                    node.style.transform = '';
                });

                if (!between) {
                    say(keys ? ctx.t('cb_cancel_move') : '');
                    ctx.hold(null);
                    return;
                }

                ctx.state.focusId = (document.activeElement === mark.bar) ? item.id : 0;
                ctx.state.said = keys ? ctx.t('cb_dropped', group.column.title) : '';
                ctx.place(item, columns.indexOf(own.column), columns.indexOf(group.column), between.after, between.before);
            },
            // Whether the key was one of the row's. dating: the keys are
            // moving the dates.
            key: function (event, dating) {
                if (!line) {
                    if ((event.key !== ' ') || dating) {
                        return false;
                    }

                    event.preventDefault();
                    begin();
                    say(ctx.t('cb_tl_lifted', item.title));
                    return true;
                }

                if (event.key === 'Tab') {
                    return false;
                }

                event.preventDefault();
                event.stopPropagation();

                if ((event.key === 'ArrowUp') || (event.key === 'ArrowDown')) {
                    var next = nextSpot(ctx.groups, mark.group, index, spot, (event.key === 'ArrowDown') ? 1 : -1);

                    if (next) {
                        var other = (next.group !== spot.group) ? ctx.t('cb_target', ctx.groups[next.group].column.title) + ' ' : '';

                        spot = next;
                        draw();
                        line.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                        say(other + ctx.t('cb_place_at', spotPlace(spot, mark.group, index) + 1, ctx.groups[spot.group].count + ((spot.group === mark.group) ? 0 : 1)));
                    }
                } else if ((event.key === 'Enter') || (event.key === ' ')) {
                    this.end(true, true);
                } else if (event.key === 'Escape') {
                    this.end(false, true);
                }

                return true;
            }
        };
    }

    // The row's title moves it too, with the mouse; a finger there scrolls
    // the page.
    function carryByTitle(ctx, root, mark) {
        var pane = mark.pane;
        var row = null;
        var drag = null;

        if (!mayPlace(ctx, mark.row.item)) {
            return;
        }

        row = carry(ctx, root, mark);

        function onKeyEsc(event) {
            if ((event.key === 'Escape') && drag) {
                event.preventDefault();
                event.stopPropagation();
                end(null);
            }
        }

        function end(event) {
            var done = drag;

            drag = null;
            document.removeEventListener('keydown', onKeyEsc, true);

            if (!done || !done.started) {
                return;
            }

            noClick(pane, !!event);
            row.end(!!event && (event.type !== 'pointercancel'), false);
        }

        pane.addEventListener('pointerdown', function (event) {
            if ((event.button !== 0) || (event.pointerType === 'touch')) {
                return;
            }

            drag = { x: event.clientX, y: event.clientY, started: false };
            pane.setPointerCapture(event.pointerId);
            document.addEventListener('keydown', onKeyEsc, true);
        });
        pane.addEventListener('pointermove', function (event) {
            if (!drag || (!drag.started && (dragWay(event.clientX - drag.x, event.clientY - drag.y, false, true) !== 'row'))) {
                return;
            }

            if (!drag.started) {
                row.start(drag.y);
            }

            drag.started = true;
            row.to(event.clientX, event.clientY);
        });
        ['pointerup', 'pointercancel'].forEach(function (name) {
            pane.addEventListener(name, function (event) {
                if (drag) {
                    end(event);
                } else if (pane.hasAttribute('data-moved')) {
                    noClick(pane, true);
                }
            });
        });
    }

    // Pointing at a row or a bar marks the row in both panes and lifts the
    // bar; after 400 ms on the bar a card under it names the task.
    function hover(ctx, body, paneRow, lane, bar, mark) {
        var timer = 0;
        var card = null;

        function on() {
            paneRow.classList.add('is-hover');
            lane.classList.add('is-hover');
            bar.classList.add('is-lifted');
        }

        function off() {
            window.clearTimeout(timer);
            paneRow.classList.remove('is-hover');
            lane.classList.remove('is-hover');
            bar.classList.remove('is-lifted');

            if (card) {
                card.remove();
                card = null;
            }
        }

        [paneRow, lane].forEach(function (node) {
            node.addEventListener('mouseenter', on);
            node.addEventListener('mouseleave', off);
        });
        bar.addEventListener('mouseenter', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                card = cardNode(ctx, mark);
                body.appendChild(card);

                // Near the grid's foot it opens above the bar, uncut.
                if (card.offsetTop + card.offsetHeight > body.offsetHeight) {
                    card.style.top = Math.max(0, mark.top + 4 - card.offsetHeight) + 'px';
                }
            }, CARD_DELAY);
        });
        bar.addEventListener('mouseleave', function () {
            window.clearTimeout(timer);

            if (card) {
                card.remove();
                card = null;
            }
        });
    }

    // The card of a bar pointed at: title, days and their count, the
    // column's chip and the faces; a rose line when it starts too early.
    function cardNode(ctx, mark) {
        var k = ctx.k;
        var item = mark.row.item;
        var count = mark.row.span.end - mark.row.span.start + 1;
        var card = k.el('div', 'ws-btl-card');
        var line = k.el('div', 'ws-btl-card-line');
        var chip = k.el('span', 'ws-btl-chip');
        var early = tooEarly(item, ctx.byId);

        card.setAttribute('role', 'tooltip');
        card.style.left = Math.max(0, mark.box.left) + 'px';
        card.style.top = (mark.top + ROW - 4) + 'px';
        card.appendChild(k.el('b', '', item.title));
        card.appendChild(k.el('div', '', daysText(ctx, item, mark.row.span) + (mark.row.span.one ? '' : ' · ' + ((count === 1) ? ctx.t('cb_tl_day') : ctx.t('cb_tl_days', count)))));
        chip.appendChild(columnDot(ctx, mark.row.column));
        chip.appendChild(document.createTextNode(mark.row.column.title));
        line.appendChild(chip);

        if ((item.assignees || []).length && ctx.k.avatarStack) {
            line.appendChild(ctx.k.avatarStack('ws-btl-faces', item.assignees, 4));
        }

        card.appendChild(line);

        if (early) {
            var warn = k.el('div', 'ws-btl-card-line ws-btl-card-early');

            warn.appendChild(k.icon('bi-exclamation-triangle-fill', ''));
            warn.appendChild(document.createTextNode(ctx.t('cb_tl_early', early.number)));
            card.appendChild(warn);
        }

        return card;
    }

    // The dependencies' arrows, drawn when both rows are on the grid.
    function arrows(ctx, marks, width, height) {
        var ns = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(ns, 'svg');

        svg.setAttribute('class', 'ws-btl-arrows');
        svg.setAttribute('width', String(width));
        svg.setAttribute('height', String(height));
        svg.setAttribute('aria-hidden', 'true');

        Object.keys(marks).forEach(function (id) {
            var to = marks[id];

            (to.row.item.blocked_by || []).forEach(function (fromId) {
                var from = marks[fromId];

                if (!from) {
                    return;
                }

                var clash = startsBefore(to.row.span, from.row.item, from.row.span);
                var x2 = to.box.left;
                var path = document.createElementNS(ns, 'path');
                var head = document.createElementNS(ns, 'polygon');

                path.setAttribute('d', arrowPath(from.box.left + from.box.width, from.y, x2, to.y));
                head.setAttribute('points', (x2 - 7) + ',' + (to.y - 4) + ' ' + (x2 - 1) + ',' + to.y + ' ' + (x2 - 7) + ',' + (to.y + 4));

                if (clash) {
                    path.setAttribute('class', 'is-early');
                    head.setAttribute('class', 'is-early');
                }

                svg.appendChild(path);
                svg.appendChild(head);
            });
        });

        return svg;
    }

    // Under 768 px: the tasks by week, no bars.
    function phoneList(root, ctx, sorted) {
        var k = ctx.k;
        var entries = [];
        var list = k.el('div', 'ws-btl-weeks');

        sorted.groups.forEach(function (group) {
            group.rows.forEach(function (row) { entries.push(row); });
        });

        weeks(entries, ctx.today, ctx.data.first_day).forEach(function (week) {
            var head = k.el('div', 'ws-btl-week-head');
            var dates = spanText(ctx, week.start, week.start + 6);

            head.appendChild(k.el('span', '', week.kind ? ctx.t('cb_tl_week_' + week.kind) : dates));

            if (week.kind) {
                head.appendChild(k.el('small', '', dates));
            }

            head.appendChild(k.el('span', 'ws-btl-count', String(week.rows.length)));
            list.appendChild(head);

            week.rows.forEach(function (row) {
                var item = row.item;
                var line = k.button('ws-btl-week-row');
                var mid = k.el('span', 'ws-btl-week-mid');
                var sub = k.el('span', 'ws-btl-week-sub', daysText(ctx, item, row.span));
                var late = lateText(ctx, item);
                var person = face(ctx, item, '26px');

                part(line, 'row:' + item.id);
                line.appendChild(columnDot(ctx, row.column));
                mid.appendChild(k.el('span', 'ws-btl-week-title', item.title));

                if (late) {
                    sub.appendChild(k.el('span', 'ws-btl-late', late));
                }

                mid.appendChild(sub);
                line.appendChild(mid);

                if (person) {
                    line.appendChild(person);
                }

                line.addEventListener('click', function () { ctx.open(item); });
                list.appendChild(line);
            });
        });

        root.appendChild(list);
    }

    // The fold row "No date" and, open, its rows: 50, then "Show more".
    // Open at first in the empty view; not drawn when every task has a date.
    function noDate(root, ctx, undated, open) {
        var k = ctx.k;

        if (!undated.length) {
            return;
        }

        var shown = noDateShown(ctx.state, open);
        var fold = k.button('ws-btl-nodate');

        part(fold, 'nodate');
        fold.setAttribute('aria-expanded', shown ? 'true' : 'false');
        fold.appendChild(k.icon(shown ? 'bi-chevron-down' : 'bi-chevron-right', 'ws-btl-chevron'));
        fold.appendChild(k.el('span', '', ctx.t('cb_tl_no_date')));
        fold.appendChild(k.el('span', 'ws-btl-count', String(undated.length)));
        fold.appendChild(k.el('small', '', ctx.t('cb_tl_no_date_line')));
        fold.addEventListener('click', function () {
            ctx.state.noDateOpen = !shown;
            draw(root.parentNode, ctx);
        });
        root.appendChild(fold);

        if (!shown) {
            return;
        }

        undated.slice(0, ctx.state.noDateShown).forEach(function (entry) {
            var item = entry.item;
            var line = k.button('ws-btl-nodate-row');
            var chip = k.el('span', 'ws-btl-chip');
            var person = face(ctx, item, '22px');

            part(line, 'row:' + item.id);
            line.appendChild(k.el('span', 'ws-btl-number', item.number));
            line.appendChild(k.el('span', 'ws-btl-title', item.title));
            chip.appendChild(columnDot(ctx, entry.column));
            chip.appendChild(document.createTextNode(entry.column.title));
            line.appendChild(chip);

            if (person) {
                line.appendChild(person);
            }

            line.addEventListener('click', function () { ctx.open(item); });
            root.appendChild(line);
        });

        if (undated.length > ctx.state.noDateShown) {
            var more = k.button('pg-button pg-button-quiet pg-button-sm ws-btl-more', ctx.t('cb_tl_more'));

            part(more, 'more');
            more.addEventListener('click', function () {
                // On to the first row it brings.
                ctx.state.focusPart = 'row:' + undated[ctx.state.noDateShown].item.id;
                ctx.state.noDateShown += NO_DATE_PAGE;
                draw(root.parentNode, ctx);
            });
            root.appendChild(more);
        }
    }

    window.PGWsTimeline = {
        SCALES: SCALES,
        MIN_BAR: MIN_BAR,
        dayNumber: dayNumber,
        dayWidth: dayWidth,
        scaleOf: scaleOf,
        weekStart: weekStart,
        span: span,
        barBox: barBox,
        rows: rows,
        tooEarly: tooEarly,
        weeks: weeks,
        range: range,
        arrowPath: arrowPath,
        snapDays: snapDays,
        moved: moved,
        keyMove: keyMove,
        mayMove: mayMove,
        dragWay: dragWay,
        rowSpot: rowSpot,
        spotPlace: spotPlace,
        nextSpot: nextSpot,
        dropBetween: dropBetween,
        dayDate: dayDate,
        moveRequest: moveRequest,
        focusAfter: focusAfter,
        focusedPart: focusedPart,
        steer: steer,
        carryByTitle: carryByTitle,
        barNode: barNode,
        dayText: dayText,
        spanText: spanText,
        daysText: daysText,
        freshState: freshState,
        savingRow: savingRow,
        settle: settle,
        noDateShown: noDateShown,
        draw: draw
    };
}());
