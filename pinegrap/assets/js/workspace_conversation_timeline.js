/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the conversation timeline: the channel's current conversation
 * as one upright rail at the conversation's right edge, in its scrollbar's
 * place (a thin one under 992 px), or as a quiet well at the foot of
 * Channel info on the other tabs. On the rail the conversation reads from top to
 * bottom, oldest first; in the well from left to right. The layout is the
 * same along either axis (a turn's left and width are its top and height
 * on the rail). Each day is a column with its short date
 * over it; one writer's messages close together are a turn, turns with no
 * long wait between them stand side by side as one bar (a run), and the
 * space between two bars grows with the wait. A decision is the only mark
 * on the bars. An accent line under the bars shows the part of the
 * conversation on the screen.
 *
 * Pointing at a turn shows a card of its message: who wrote it, when, its
 * first words, and a shortcut row for every thing it carries (a note, a
 * task, a file, a picture, a table, a poll...) that opens that thing. A
 * click on the turn, or "Open the message", opens the message in the
 * conversation. Ctrl with the wheel zooms, Shift with the wheel moves
 * along; the plain wheel is left to the page.
 *
 * It reads ws_conversation_timeline (includes/workspace/
 * conversation_timeline.php) when a channel opens, and again when the
 * channel's sync saw a message, a vote or an answer change (at most once in
 * eight seconds). The current conversation only: never an earlier version.
 *
 * assets/js/workspace.js mounts it from drawCenter() and drawInfo() through
 * window.PGWsConversationTimeline.mount() and lends its helpers through
 * window.PGWsKit. Every text comes from the #ws-config block
 * (ws_conversation_timeline_js_strings()).
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // A wait this long, in seconds, starts a new run; one writer's messages
    // this close together are one turn.
    var BREAK = 1800;
    var JOIN = 120;

    // A turn weighs the square root of its messages plus one for every
    // TURN_SECONDS it lasts; a wait between runs the square root of its
    // halves of an hour. A weight of one is drawn as wide as the scale.
    var TURN_SECONDS = 240;
    var WAIT_SECONDS = 1800;

    // The layout in pixels: the room before the first and after the last
    // run, the room on either side of a day's hairline, the least, the
    // most and the fully zoomed out space between runs, the space a wait's
    // weight gets per scale, and a turn's least width, zoomed in and fully
    // out (under OUT_SCALE). The rail starts its first day after a gap as
    // wide as the one between two days (DAY_SIDE, the hairline, DAY_SIDE),
    // where that day's name stands like every other day's.
    var PAD_START = 6;
    var PAD_START_RAIL = 17;
    var PAD_END = 8;
    var DAY_SIDE = 8;
    var RUN_GAP = 8;
    var RUN_GAP_MAX = 26;
    var RUN_GAP_OUT = 3;
    var WAIT_PX = 1.4;
    var TURN_MIN = 6;
    var TURN_MIN_OUT = 2;
    var OUT_SCALE = 2;

    // The scale a strip opens at, the most it zooms in and the least it can
    // ever be.
    var SCALE_OPEN = 5.2;
    var SCALE_TOP = 48;
    var SCALE_LEAST = 0.05;

    // The most a strip that fills the rail is stretched.
    var SCALE_FIT_MOST = 100000;

    // A day's date needs this much column, its day number this much; the
    // date of a day cut at the left edge stands this far in, until this
    // much of the day is left.
    var DATE_ROOM_PX = 34;
    var DAY_ROOM_PX = 13;
    var STICKY_PX = 22;
    var STICKY_END_PX = 40;

    // On the rail a day's name is drawn this far before its point, in the
    // gap before the day (the rail's .ws-ctl-date margin-top in
    // backend.src.css).
    var DATE_LIFT_RAIL = 13;

    // A rail measured at less than this width is not drawn (the tab is not
    // the conversation): the timeline then stands in Channel info.
    var RAIL_PX = 8;

    // How long the card stays after the pointer left the turn and the
    // card, in milliseconds; the shortcut rows a card shows at most.
    var LINGER = 200;
    var ROWS = 4;

    // Where the viewer's zoom of a channel's strip is kept in the browser.
    var ZOOM_KEY = 'pg_ws_ctl_scale_';

    // The least time between two reads asked by the sync, and how long a
    // read is drawn again without asking, in milliseconds.
    var BRAKE = 8000;
    var FRESH = 60000;

    // The tile of each kind of shortcut row, and of the decision's line.
    var TOOL_ICONS = {
        decision: 'bi-bookmark-check', note: 'bi-journal-text', task: 'bi-check2-square', canvas: 'bi-easel',
        picture: 'bi-image', file: 'bi-file-earmark', voice: 'bi-mic', table: 'bi-table', poll: 'bi-bar-chart',
        question: 'bi-question-circle', approval: 'bi-patch-check', ack: 'bi-eye', status: 'bi-activity',
        checkin: 'bi-person-raised-hand', agent: 'bi-stars', more: 'bi-three-dots'
    };
    var TOOL_TONES = {
        decision: 'amber', note: 'amber', task: 'blue', canvas: 'teal', picture: 'violet', file: 'gray',
        voice: 'rose', table: 'teal', poll: 'blue', question: 'blue', approval: 'teal', ack: 'blue',
        status: 'teal', checkin: 'blue', agent: 'violet', more: 'gray'
    };

    // The colours a writer can be drawn in: the themes of their face in
    // the conversation (senderTone() in workspace.js).
    var THEMES = ['primary', 'info', 'warning', 'accent', 'danger', 'secondary', 'success', 'inverse'];

    var cache = { channelId: 0, data: null, readAt: 0, reading: null, braked: 0, fresh: {}, again: false, token: 0 };
    var views = {};
    var card = null;

    // ── Pure parts (tests/workspace_conversation_timeline_test.php) ──

    // The conversation in runs and turns: a run ends where a wait of BREAK
    // seconds or more begins, and where a new day begins when dayOf(at)
    // names the day of a time (such a run has day: true); a turn is one
    // writer's messages, each within JOIN seconds of the one before.
    // Indexes point into items. Pure.
    function timelineRuns(items, join, brk, dayOf) {
        var runs = [];
        var run = null;
        var turn = null;
        var day = null;

        join = (join === undefined) ? JOIN : join;
        brk = (brk === undefined) ? BREAK : brk;

        (items || []).forEach(function (item, index) {
            var before = index ? items[index - 1] : null;
            var wait = before ? Math.max(0, item.at - before.at) : 0;
            var key = dayOf ? dayOf(item.at) : '';
            var newDay = !!run && (key !== day);

            day = key;

            if (!run || (wait >= brk) || newDay) {
                run = { turns: [], day: newDay };
                runs.push(run);
                turn = null;
            }

            if (turn && (turn.s === item.s) && (wait <= join)) {
                turn.to = index;
                turn.end = item.at;
                return;
            }

            turn = { s: item.s, from: index, to: index, start: item.at, end: item.at, wait: before ? wait : 0 };
            run.turns.push(turn);
        });

        return runs;
    }

    // The strip laid out in pixels at a scale: every day as a column (its
    // hairline, where its first turn starts and its last ends, its first
    // and last message), every run as one bar of turns 1 px apart, the
    // space between two runs by the wait. Zoomed fully out (a scale under
    // OUT_SCALE) a turn may be 2 px and a space 3 px. lead is the room
    // before the first day (PAD_START when not given). Pure.
    function timelineLayout(runs, scale, lead) {
        var out = { width: 0, scale: scale, runs: [], days: [] };
        var zoomedOut = scale < OUT_SCALE;
        var x = (lead === undefined) ? PAD_START : lead;
        var day = null;

        (runs || []).forEach(function (run, index) {
            if (!run.turns.length) {
                return;
            }

            if (!day || run.day) {
                var line = null;

                if (day) {
                    x += DAY_SIDE;
                    line = x;
                    x += 1 + DAY_SIDE;
                }

                day = { line: line, first: x, end: x, from: run.turns[0].from, to: run.turns[0].from };
                out.days.push(day);
            } else {
                x += Math.round(Math.max(zoomedOut ? RUN_GAP_OUT : RUN_GAP, Math.min(RUN_GAP_MAX, Math.sqrt(run.turns[0].wait / WAIT_SECONDS) * scale * WAIT_PX)));
            }

            var left = x;
            var turns = [];

            run.turns.forEach(function (turn, at) {
                var weight = Math.sqrt(((turn.end - turn.start) / TURN_SECONDS) + (turn.to - turn.from + 1));
                var width = Math.max(zoomedOut ? TURN_MIN_OUT : TURN_MIN, Math.round(weight * scale));

                turns.push({ left: x, width: width, from: turn.from, to: turn.to, s: turn.s, first: !at, last: at === run.turns.length - 1 });
                x += width + 1;
            });

            x -= 1;
            day.end = x;
            day.to = run.turns[run.turns.length - 1].to;
            out.runs.push({ left: left, width: x - left, turns: turns, day: !!(index && run.day) });
        });

        out.width = out.runs.length ? x + PAD_END : 0;

        return out;
    }

    // The scales a strip zooms between: from the one that shows the whole
    // conversation in width pixels (never more than the opening scale, so
    // a short conversation stands at the left and does not stretch) to the
    // top; lead as timelineLayout takes it. Pure.
    function timelineZoomRange(runs, width, lead) {
        var low = SCALE_LEAST;
        var high = SCALE_OPEN;

        if (!(width > 0) || !runs.length) {
            return { low: SCALE_OPEN, top: SCALE_TOP };
        }

        if (timelineLayout(runs, high, lead).width <= width) {
            return { low: SCALE_OPEN, top: SCALE_TOP };
        }

        // A conversation of more turns than the well holds at their least
        // widths: the floor is the largest scale that still draws that
        // least strip, so the first zoom in shows a change.
        var room = width;

        if (timelineLayout(runs, low, lead).width > width) {
            room = timelineLayout(runs, low, lead).width;
        }

        for (var step = 0; step < 30; step++) {
            var middle = (low + high) / 2;

            if (timelineLayout(runs, middle, lead).width > room) {
                high = middle;
            } else {
                low = middle;
            }
        }

        return { low: low, top: SCALE_TOP };
    }

    // The scale at which the strip runs the well's whole length: the
    // largest whose layout still fits in length pixels, above the top
    // where it must (a conversation whole on the screen fills the rail).
    // lead as timelineLayout takes it. Pure.
    function timelineFitScale(runs, length, lead) {
        var low = SCALE_LEAST;
        var high = SCALE_TOP;

        if (!(length > 0) || !runs.length || (timelineLayout(runs, low, lead).width > length)) {
            return SCALE_LEAST;
        }

        while ((timelineLayout(runs, high, lead).width <= length) && (high < SCALE_FIT_MOST)) {
            low = high;
            high = high * 2;
        }

        for (var step = 0; step < 30; step++) {
            var middle = (low + high) / 2;

            if (timelineLayout(runs, middle, lead).width > length) {
                high = middle;
            } else {
                low = middle;
            }
        }

        return low;
    }

    // The message under a point of the strip: in the turn the point is on
    // or the nearest one (away: how far it is), the message at the point's
    // share of the turn. null on an empty strip. Pure.
    function timelinePick(layout, x) {
        var best = null;
        var distance = Infinity;

        layout.runs.forEach(function (run) {
            run.turns.forEach(function (turn) {
                var away = (x < turn.left) ? (turn.left - x) : ((x > turn.left + turn.width) ? (x - turn.left - turn.width) : 0);

                if (away < distance) {
                    distance = away;
                    best = turn;
                }
            });
        });

        if (!best) {
            return null;
        }

        var count = best.to - best.from + 1;
        var share = (x - best.left) / (best.width || 1);
        var index = best.from + Math.min(count - 1, Math.max(0, Math.floor(share * count)));

        return { turn: best, index: index, away: distance };
    }

    // Where a message stands on the strip: its share of its turn (left to
    // right) and the middle of it (x); null for a message not on it. Pure.
    function timelinePlace(layout, index) {
        var found = null;

        layout.runs.forEach(function (run) {
            run.turns.forEach(function (turn) {
                if ((index >= turn.from) && (index <= turn.to)) {
                    var count = turn.to - turn.from + 1;
                    var left = turn.left + ((index - turn.from) / count) * turn.width;
                    var right = turn.left + ((index - turn.from + 1) / count) * turn.width;

                    found = { turn: turn, x: (left + right) / 2, left: left, right: right };
                }
            });
        });

        return found;
    }

    // The stretch of the strip from one message to another, for the line
    // under the part on the screen; null when either is not on it. Pure.
    function timelineSpan(layout, first, last) {
        var from = timelinePlace(layout, Math.min(first, last));
        var to = timelinePlace(layout, Math.max(first, last));

        return (from && to) ? { left: from.left, right: to.right } : null;
    }

    // A point of the strip as the message under it and the point's share
    // of that message, so a zoom keeps the message under the pointer. Pure.
    function timelineAnchor(layout, x) {
        var found = timelinePick(layout, x);

        if (!found) {
            return null;
        }

        var place = timelinePlace(layout, found.index);

        return { index: found.index, share: Math.max(0, Math.min(1, (x - place.left) / ((place.right - place.left) || 1))) };
    }

    // A day's date as its column has room for it: the whole date, its day
    // number, or nothing. Pure.
    function timelineDayText(full, short, room) {
        if (room >= DATE_ROOM_PX) {
            return full;
        }

        return (room >= DAY_ROOM_PX) ? (short || '') : '';
    }

    // Where a day's date stands: at its first turn, or, once the strip is
    // scrolled and the date would stand in the cut end's fade or past it,
    // just inside the fade while enough of the day is left. lift is how far
    // before that point the date is drawn (DATE_LIFT_RAIL on the rail), so
    // its whole height stays past the fade. Pure.
    function timelineDayLeft(day, scrollLeft, lift) {
        var inside = scrollLeft + STICKY_PX + (lift || 0);

        if ((scrollLeft > 0) && (inside > day.first) && (scrollLeft < day.end - STICKY_END_PX)) {
            return inside;
        }

        return day.first;
    }

    // The message a run's or a day's step reaches (unit 'run' or 'day'):
    // forward the first of the next one (the last message at the end), back
    // the first of this one, or of the one before when already there. Pure.
    function timelineJump(layout, index, unit, direction) {
        var spans = (unit === 'day')
            ? layout.days.map(function (day) { return [day.from, day.to]; })
            : layout.runs.map(function (run) { return [run.turns[0].from, run.turns[run.turns.length - 1].to]; });
        var at = -1;

        spans.forEach(function (span, position) {
            if ((index >= span[0]) && (index <= span[1])) {
                at = position;
            }
        });

        if (at < 0) {
            return index;
        }

        if (direction > 0) {
            return (at + 1 < spans.length) ? spans[at + 1][0] : spans[at][1];
        }

        if (index > spans[at][0]) {
            return spans[at][0];
        }

        return at ? spans[at - 1][0] : index;
    }

    // The next zoom step in (direction 1) or out (-1) from a scale, within
    // the low and the top; a step that would stop just short of either end
    // goes to it. Pure.
    function timelineZoomStep(scale, direction, low, top) {
        var to = (direction > 0) ? scale * 1.5 : scale / 1.5;

        if ((direction > 0) && (to * 1.2 >= top)) {
            to = top;
        }

        if ((direction < 0) && (to / 1.2 <= low)) {
            to = low;
        }

        return Math.max(low, Math.min(top, to));
    }

    // The scale after a wheel's or a pinch's move of delta (up, or the
    // fingers apart, is negative), within the low and the top. Pure.
    function timelineZoomWheel(scale, delta, low, top) {
        return Math.max(low, Math.min(top, scale * Math.exp(-delta / 300)));
    }

    // The scroll that shows a stretch of the strip: as it is when the
    // stretch is in view, else the stretch in the middle, or its newest end
    // when it is wider than the view. Pure.
    function timelineFollow(scrollLeft, viewWidth, left, right) {
        if ((left >= scrollLeft) && (right <= scrollLeft + viewWidth)) {
            return scrollLeft;
        }

        if (right - left > viewWidth) {
            return Math.max(0, Math.round(right - viewWidth));
        }

        return Math.max(0, Math.round(((left + right) / 2) - (viewWidth / 2)));
    }

    // A wait in short words: 40 s, 12 min, 2 h 5 min, 3 d 4 h. Pure.
    function timelineWait(seconds, t) {
        var value = Math.max(0, Math.round(Number(seconds) || 0));

        if (value < 60) {
            return t('ctl_sec', value);
        }

        // Counted in whole minutes, so 59 min 40 s reads 1 h 0 min, never
        // 60 min, and the hours and days carry on from that count.
        var minutes = Math.round(value / 60);

        if (minutes < 60) {
            return t('ctl_min', minutes);
        }

        if (minutes < 1440) {
            return t('ctl_hour', Math.floor(minutes / 60), minutes % 60);
        }

        return t('ctl_day', Math.floor(minutes / 1440), Math.floor((minutes % 1440) / 60));
    }

    // The index of the message with this id or the nearest before it; -1
    // when every message is after it. Items are in the order of their ids.
    // Pure.
    function timelineIndexOf(items, id) {
        var low = 0;
        var high = items.length - 1;
        var found = -1;

        while (low <= high) {
            var middle = (low + high) >> 1;

            if (items[middle].id <= id) {
                found = middle;
                low = middle + 1;
            } else {
                high = middle - 1;
            }
        }

        return found;
    }

    // Where the message at an index of one read stands in the next: by its
    // id, else the nearest message before it, else the first. A long
    // conversation keeps only its newest messages, so every new one cuts
    // the oldest off and moves each index down; a deleted message moves the
    // ones after it. null for no index or nothing to stand on. Pure.
    function timelineKeep(before, after, index) {
        if ((index === null) || (index === undefined) || !before || !before[index] || !after || !after.length) {
            return null;
        }

        return Math.max(0, timelineIndexOf(after, before[index].id));
    }

    // A writer's initials: the first letters of their first two words (a
    // user name's parts count as words), an application's "(application)"
    // left out, in capitals as the page's language writes them.
    function timelineInitials(name) {
        var lang = (typeof document !== 'undefined' && document.documentElement) ? document.documentElement.lang : '';
        var words = String(name || '').replace(/\([^)]*\)/g, ' ').trim().split(/[\s._-]+/).filter(Boolean);
        // One word gives its first two letters, as the channel head's faces.
        var letters = (words.length === 1) ? words[0].slice(0, 2) : words.slice(0, 2).map(function (word) { return word.charAt(0); }).join('');

        // A language the browser refuses ("tr_TR") throws.
        try {
            return (letters || '?').toLocaleUpperCase(lang || undefined);
        } catch (e) {
            return (letters || '?').toUpperCase();
        }
    }

    // The colour a writer is drawn in: the theme the server gives them,
    // the one their face and their message take in the conversation; grey
    // (sys) for the system's lines and anyone not named. Pure.
    function timelineTone(person) {
        if (!person || (person.kind === 'system') || (Number(person.tone) < 0)) {
            return 'sys';
        }

        return (THEMES.indexOf(person.theme) !== -1) ? person.theme : 'sys';
    }

    // ── Time ──

    // The day of a time in the site's time zone, as 2026-11-21: one
    // formatter for every message, so a long strip lays out quickly.
    var dayFormat = null;

    function dayKey(at, h) {
        if (dayFormat === null) {
            try {
                dayFormat = new Intl.DateTimeFormat('en-CA', { timeZone: h.cfg.timezone || undefined, year: 'numeric', month: '2-digit', day: '2-digit' });
            } catch (error) {
                dayFormat = false;
            }
        }

        var date = new Date(at * 1000);

        return dayFormat ? dayFormat.format(date) : date.toDateString();
    }

    // The day before a day named as 2026-11-21; '' for any other name.
    function dayBefore(key) {
        var parts = String(key).split('-');

        if (parts.length !== 3) {
            return '';
        }

        return new Date(Date.UTC(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]) - 1)).toISOString().slice(0, 10);
    }

    // In the site's date order, clock and time zone; parts as
    // PGWsDates.text() takes them.
    function written(at, h, parts) {
        return window.PGWsDates.text(at, parts, h.cfg.timezone);
    }

    // Today, yesterday or an earlier day ('today', 'yesterday', '').
    function relativeDay(at, h) {
        var today = dayKey(Date.now() / 1000, h);
        var day = dayKey(at, h);

        if (day === today) {
            return 'today';
        }

        return (day === dayBefore(today)) ? 'yesterday' : '';
    }

    // The time of a message on its card: "Today 12:08", "Yesterday 16:20",
    // else the date with the time, the year too in an earlier year.
    function when(at, h) {
        var time = written(at, h, 'time');
        var near = relativeDay(at, h);

        if (near) {
            return h.t('ctl_' + near + '_at', time);
        }

        var thisYear = dayKey(at, h).slice(0, 4) === dayKey(Date.now() / 1000, h).slice(0, 4);

        return written(at, h, thisYear ? 'day_and_time' : 'date_and_time');
    }

    // A day's date over its column: "Today", "Yesterday" or the day and the
    // month, and the day number it shortens to (none for today and
    // yesterday).
    function dayWords(at, h) {
        var near = relativeDay(at, h);

        if (near) {
            return { full: h.t('ctl_' + near), short: '', now: near === 'today' };
        }

        return { full: written(at, h, 'day'), short: String(parseInt(written(at, h, 'iso').slice(8), 10)), now: false };
    }

    // ── Reading ──

    function fresh(channelId) {
        return (cache.channelId === channelId) && cache.data && ((Date.now() - cache.readAt) < FRESH);
    }

    function read(channelId) {
        var h = window.PGWsKit;

        if (cache.reading && (cache.channelId === channelId)) {
            return cache.reading;
        }

        if (cache.channelId !== channelId) {
            cache.data = null;
            cache.readAt = 0;
            cache.again = false;
        }

        // Each read has its token: one overtaken by another channel's read,
        // or by a cleared conversation (forget()), changes nothing.
        var token = ++cache.token;

        cache.channelId = channelId;
        cache.reading = h.api('ws_conversation_timeline', { channel_id: channelId }).then(function (data) {
            if (cache.token !== token) {
                return;
            }

            // What came since the strip was last drawn comes onto it live.
            var old = cache.data ? cache.data.items : [];
            var before = old.length ? old[old.length - 1].id : null;

            cache.reading = null;
            cache.data = data.timeline || null;
            cache.readAt = Date.now();
            cache.fresh = {};

            // The message a strip shows, by the keyboard or under its card,
            // stays the same message.
            Object.keys(views).forEach(function (place) {
                if (views[place].channelId === channelId) {
                    views[place].at = timelineKeep(old, cache.data ? cache.data.items : [], views[place].at);
                }
            });

            if ((before !== null) && cache.data) {
                cache.data.items.forEach(function (item) {
                    if (item.id > before) {
                        cache.fresh[item.id] = true;
                    }
                });
            }

            Object.keys(views).forEach(function (place) { draw(views[place]); });
            cache.fresh = {};

            if (cache.again) {
                cache.again = false;
                read(channelId);
            }
        }).catch(function () {
            if (cache.token !== token) {
                return;
            }

            cache.reading = null;
            cache.again = false;
            Object.keys(views).forEach(function (place) {
                if (views[place].channelId === channelId && !cache.data) {
                    views[place].holder.setAttribute('data-ws-ctl-state', 'failed');
                    views[place].track.setAttribute('aria-valuetext', window.PGWsKit.t('ctl_failed'));
                }
            });
        });

        return cache.reading;
    }

    // ── Drawing ──

    function toneOf(data, s) {
        return timelineTone(data.people[s]);
    }

    // The words a screen reader says for a message: who, when, the first
    // words, its mark and what it carries.
    function spoken(data, index, h) {
        var item = data.items[index];
        var person = data.people[item.s] || { name: '' };
        var parts = [person.name, when(item.at, h), item.text || h.t('ctl_no_text')];

        if (item.mark) {
            parts.push(h.t('ctl_tool_' + item.mark));
        }

        (item.tools || []).forEach(function (tool) {
            parts.push([h.t('ctl_tool_' + tool.k), tool.text, tool.result].filter(Boolean).join(': '));
        });

        return parts.filter(Boolean).join(' · ');
    }

    // The viewer's zoom of a channel's strip, kept in the browser; null
    // when none is kept or the browser keeps nothing.
    function savedZoom(channelId) {
        try {
            var value = parseFloat(window.localStorage.getItem(ZOOM_KEY + channelId));

            return (value > 0) ? value : null;
        } catch (error) {
            return null;
        }
    }

    function saveZoom(channelId, scale) {
        try {
            window.localStorage.setItem(ZOOM_KEY + channelId, String(Math.round(scale * 1000) / 1000));
        } catch (error) {
            // Without storage the zoom lasts while the screen is open.
        }
    }

    // ── The axis: across in the well, down on the rail ──

    // The port's length along the strip, and how far it is scrolled.
    function lengthOf(view) {
        return view.up ? view.port.clientHeight : view.port.clientWidth;
    }

    function scrollOf(view) {
        return view.up ? view.port.scrollTop : view.port.scrollLeft;
    }

    // Places a node along the strip: its start and, when given, its size.
    function setAlong(view, node, start, size) {
        node.style[view.up ? 'top' : 'left'] = start + 'px';

        if (size !== undefined) {
            node.style[view.up ? 'height' : 'width'] = size + 'px';
        }
    }

    // A pointer's place along the strip, and a box's start along it.
    function pointAlong(view, event) {
        return view.up ? event.clientY : event.clientX;
    }

    function startAlong(view, box) {
        return view.up ? box.top : box.left;
    }

    // Moves the strip in its well; the fades at a cut end and the dates
    // follow (the port's scroll event).
    function scrollTo(view, left) {
        var most = Math.max(0, view.full - lengthOf(view));
        var to = Math.round(Math.max(0, Math.min(most, left)));

        if (view.up) {
            view.port.scrollTop = to;
        } else {
            view.port.scrollLeft = to;
        }
    }

    // Zooms the strip, keeping the message anchor pixels into the well
    // (the middle by default) where it was.
    function zoomTo(view, scale, anchor) {
        var width = lengthOf(view);

        scale = Math.max(view.low, Math.min(view.top, scale));

        if (view.whole || !view.layout || !(width > 0) || (Math.abs(scale - view.scale) < 0.0005)) {
            return;
        }

        var at = (anchor === undefined) ? width / 2 : anchor;

        view.anchor = timelineAnchor(view.layout, scrollOf(view) + at);

        if (view.anchor) {
            view.anchor.at = at;
        }

        view.scale = scale;
        saveZoom(view.channelId, scale);
        draw(view);
    }

    // The wheel and a pinch zoom on every frame at most.
    function zoomSoon(view, scale, anchor) {
        view.wanted = { scale: scale, anchor: anchor };

        if (view.queued) {
            return;
        }

        view.queued = true;
        window.requestAnimationFrame(function () {
            var wanted = view.wanted;

            view.queued = false;
            view.wanted = null;

            if (wanted && views[view.place] === view) {
                zoomTo(view, wanted.scale, wanted.anchor);
            }
        });
    }

    // The fades at a cut end and the dates, as the strip stands in its
    // well.
    function placeDates(view) {
        var layout = view.layout;
        var scroll = scrollOf(view);

        view.port.classList.toggle('is-cut-l', !!layout && (scroll > 0));
        view.port.classList.toggle('is-cut-r', !!layout && (scroll + lengthOf(view) < layout.width - 1));

        if (!layout) {
            return;
        }

        layout.days.forEach(function (day) {
            if (day.node && !day.node.hidden) {
                setAlong(view, day.node, Math.round(timelineDayLeft(day, scroll, view.up ? DATE_LIFT_RAIL : 0)));
            }
        });
    }

    // A rail beside a conversation that has nothing to scroll: the whole
    // conversation is on the screen.
    function wholeOnScreen(view) {
        var pane = (view.up && view.hooks.pane) ? view.hooks.pane() : null;

        return !!pane && (pane.clientHeight > 0) && (pane.scrollHeight <= pane.clientHeight + 1);
    }

    function draw(view) {
        var h = window.PGWsKit;
        var data = (cache.channelId === view.channelId) ? cache.data : null;
        var width = lengthOf(view);
        var oldScroll = scrollOf(view);
        var oldFull = view.full;
        var atEnd = !oldFull || ((oldScroll + width) >= (oldFull - 2));

        h.clear(view.track);
        view.zoomOut.disabled = true;
        view.zoomIn.disabled = true;
        view.track.style.width = '';
        view.track.style.height = '';
        view.full = 0;
        view.marks = null;
        view.marksKey = '';

        if (view.legend) {
            view.legend.remove();
            view.legend = null;
        }

        view.layout = null;
        view.cursor = null;
        view.here = null;
        view.whole = false;
        view.holder.classList.remove('is-whole');
        view.holder.removeAttribute('data-ws-ctl-state');
        placeDates(view);

        if (!data) {
            view.holder.setAttribute('data-ws-ctl-state', 'reading');
            return;
        }

        if (!data.items.length) {
            view.holder.setAttribute('data-ws-ctl-state', 'empty');
            view.track.setAttribute('aria-valuetext', h.t('ctl_empty'));
            view.track.removeAttribute('aria-valuenow');
            return;
        }

        if (!(width > 0)) {
            return;
        }

        // It opens at the opening scale, or the viewer's own zoom, within
        // the whole conversation and the top.
        var runs = timelineRuns(data.items, JOIN, BREAK, function (at) { return dayKey(at, h); });
        var lead = view.up ? PAD_START_RAIL : PAD_START;
        var range = timelineZoomRange(runs, width, lead);

        view.low = range.low;
        view.top = range.top;
        view.scale = Math.max(view.low, Math.min(view.top, (view.scale === null) ? SCALE_OPEN : view.scale));

        // With the whole conversation on the screen the strip fills the
        // rail, the window is not drawn and the zoom rests; the kept zoom
        // is left as it is for when the conversation grows.
        view.whole = wholeOnScreen(view);
        view.holder.classList.toggle('is-whole', view.whole);

        var layout = timelineLayout(runs, view.whole ? timelineFitScale(runs, width, lead) : view.scale, lead);

        view.layout = layout;
        view.full = layout.width;
        view.track.style[view.up ? 'height' : 'width'] = layout.width + 'px';
        view.zoomOut.disabled = view.whole || !(view.scale > view.low * 1.001);
        view.zoomIn.disabled = view.whole || !(view.scale < view.top / 1.001);

        if (view.whole) {
            view.anchor = null;
        }

        // A day: the hairline before it, its date over its column.
        layout.days.forEach(function (day) {
            var words = dayWords(data.items[day.from].at, h);
            var text = timelineDayText(words.full, words.short, day.end - day.first);

            if (day.line !== null) {
                var line = h.el('div', 'ws-ctl-day');

                setAlong(view, line, day.line);
                view.track.appendChild(line);
            }

            day.node = h.el('span', 'ws-ctl-date' + (words.now ? ' is-now' : ''), text);
            day.node.hidden = !text;
            view.track.appendChild(day.node);
        });

        // A run: its turns side by side, rounded at its two ends; a turn
        // with a decision carries the diamond while the strip is not fully
        // zoomed out.
        layout.runs.forEach(function (run) {
            run.turns.forEach(function (turn) {
                var block = h.el('div', 'ws-ctl-turn' + (turn.first ? ' is-first' : '') + (turn.last ? ' is-last' : ''));

                block.setAttribute('data-tone', toneOf(data, turn.s));
                setAlong(view, block, turn.left, turn.width);

                for (var i = turn.from; i <= turn.to; i++) {
                    if ((data.items[i].mark === 'decision') && (layout.scale >= OUT_SCALE)) {
                        block.setAttribute('data-mark', 'decision');
                    }

                    // A turn a message just joined comes in.
                    if (cache.fresh[data.items[i].id]) {
                        block.classList.add('is-new');
                    }
                }

                turn.node = block;
                view.track.appendChild(block);
            });
        });

        // In Channel info the writers stand under the well as pills in
        // their colours; on the rail the card names them.
        if (view.place === 'info') {
            var names = h.el('div', 'ws-ctl-legend');

            data.people.forEach(function (person, index) {
                var chip = h.el('span', 'pg-pill', person.name);

                chip.setAttribute('data-tone', toneOf(data, index));
                chip.title = person.name;
                names.appendChild(chip);
            });

            if (data.cut) {
                names.appendChild(h.el('span', 'ws-ctl-legend-cut pg-text-meta', h.t('ctl_cut', data.items.length, data.total)));
            }

            view.legend = names;
            view.holder.appendChild(names);
        }

        view.cursor = h.el('div', 'ws-ctl-cursor');
        view.cursor.hidden = true;
        view.track.appendChild(view.cursor);
        view.here = h.el('div', 'ws-ctl-here');
        view.here.hidden = true;
        view.track.appendChild(view.here);

        // A zoom keeps the message under the pointer where it was; the
        // newest end stays in view as messages come; any other place keeps
        // its share of the strip.
        if (view.anchor) {
            var anchored = timelinePlace(layout, view.anchor.index);

            scrollTo(view, anchored ? (anchored.left + (view.anchor.share * (anchored.right - anchored.left)) - view.anchor.at) : oldScroll);
            view.anchor = null;
        } else if (atEnd) {
            scrollTo(view, layout.width);
        } else {
            scrollTo(view, oldFull ? (oldScroll * (layout.width / oldFull)) : layout.width);
        }

        placeDates(view);

        // A strip drawn for the first time follows the part on the screen.
        frame(view, !oldFull);

        var at = (view.at === null || view.at >= data.items.length) ? data.items.length - 1 : view.at;

        view.track.setAttribute('aria-valuemin', '1');
        view.track.setAttribute('aria-valuemax', String(data.items.length));
        view.track.setAttribute('aria-valuenow', String(at + 1));
        view.track.setAttribute('aria-valuetext', spoken(data, at, h));
        view.holder.title = data.cut ? h.t('ctl_cut', data.items.length, data.total) : '';

        if (view.showing && (view.at !== null)) {
            show(view, view.at, false, true);
        }
    }

    // The part of the conversation on the screen: an accent line under its
    // turns; a strip wider than its well follows it (follow) when the
    // conversation scrolls.
    function frame(view, follow) {
        var data = cache.data;
        var range = (view.hooks.visible && view.layout && view.here && data && (cache.channelId === view.channelId)) ? view.hooks.visible() : null;

        if (!view.here) {
            return;
        }

        // Messages came, went or the screen changed size: the rail leaves
        // or takes the whole-conversation state.
        if (view.up && (wholeOnScreen(view) !== view.whole)) {
            draw(view);
            return;
        }

        marks(view);

        if (!range) {
            view.here.hidden = true;
            return;
        }

        var first = timelineIndexOf(data.items, range[0]);
        var last = timelineIndexOf(data.items, range[1]);

        if (last < 0) {
            view.here.hidden = true;
            return;
        }

        first = Math.max(0, (first < 0) ? 0 : ((data.items[first].id < range[0]) ? first + 1 : first));

        var span = timelineSpan(view.layout, Math.min(first, last), last);

        if (!span) {
            view.here.hidden = true;
            return;
        }

        view.here.hidden = false;
        setAlong(view, view.here, Math.round(span.left), Math.max(view.up ? 12 : 4, Math.round(span.right - span.left)));

        if (follow && !view.dragging && (view.full > lengthOf(view))) {
            scrollTo(view, timelineFollow(scrollOf(view), lengthOf(view), span.left - 4, span.right + 4));
        }
    }

    // The counts on the rail: where the unread messages begin and where a
    // discussion has replies the reader has not seen, each a round badge
    // at its message (hooks.marks(): [{id, count, kind: 'unread' or
    // 'replies'}], the loaded messages only). Drawn anew only when they
    // change.
    function marks(view) {
        var h = window.PGWsKit;
        var data = cache.data;
        var list = (view.hooks.marks && view.layout && data) ? (view.hooks.marks() || []) : [];
        var key = list.map(function (mark) { return mark.kind + mark.id + ':' + mark.count; }).join(',');

        if (key === view.marksKey) {
            return;
        }

        (view.marks || []).forEach(function (node) { node.remove(); });
        view.marks = [];
        view.marksKey = key;

        list.forEach(function (mark) {
            var index = timelineIndexOf(data.items, mark.id);
            var place = (index >= 0) && (data.items[index].id === mark.id) ? timelinePlace(view.layout, index) : null;

            if (!place || !(mark.count > 0)) {
                return;
            }

            var words = h.t((mark.kind !== 'replies') ? 'ctl_unread' : ((mark.count === 1) ? 'ctl_new_replies_one' : 'ctl_new_replies'), mark.count);
            var badge = h.el('span', 'ws-ctl-count is-' + ((mark.kind === 'replies') ? 'replies' : 'unread'), (mark.count > 99) ? '99+' : String(mark.count));

            badge.setAttribute('role', 'img');
            badge.setAttribute('aria-label', words);
            badge.title = words;
            setAlong(view, badge, Math.round(place.x));
            view.track.appendChild(badge);
            view.marks.push(badge);
        });
    }

    // ── The card ──

    function cardNode(h) {
        if (card && document.body.contains(card)) {
            return card;
        }

        card = h.el('div', 'ws-ctl-card');
        card.hidden = true;
        card.view = null;
        card.timer = 0;
        document.body.appendChild(card);

        // The card stays while the pointer is on it, and a moment after.
        card.addEventListener('pointerenter', function () {
            window.clearTimeout(card.timer);
        });
        card.addEventListener('pointerleave', function (event) {
            if ((event.pointerType !== 'touch') && card.view) {
                linger(card.view);
            }
        });

        // In the card Tab goes from row to row; Escape, or Shift and Tab on
        // the first row, goes back to the strip; Tab after the last goes on
        // past the well.
        card.addEventListener('keydown', function (event) {
            var view = card.view;

            if (!view) {
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                view.track.focus();
                return;
            }

            if (event.key !== 'Tab') {
                return;
            }

            var stops = Array.prototype.slice.call(card.querySelectorAll('button'));
            var at = stops.indexOf(document.activeElement);

            if (event.shiftKey && (at === 0)) {
                event.preventDefault();
                view.track.focus();
            } else if (!event.shiftKey && (at === stops.length - 1)) {
                event.preventDefault();
                hide(view);
                focusAfter(view);
            }
        });

        card.addEventListener('focusout', function (event) {
            var view = card.view;
            var to = event.relatedTarget;

            if (view && !(to && (card.contains(to) || (to === view.track)))) {
                hide(view);
            }
        });

        // A tap or a click anywhere else hides it.
        document.addEventListener('pointerdown', function (event) {
            var view = card.view;

            if (view && !card.hidden && !card.contains(event.target) && !view.port.contains(event.target)) {
                hide(view);
            }
        }, true);

        return card;
    }

    // The first thing past the strip that takes the focus: a zoom button,
    // else what follows the well on the screen.
    function focusAfter(view) {
        var selector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
        var next = Array.prototype.filter.call(document.querySelectorAll(selector), function (node) {
            return (node !== view.track) && !(card && card.contains(node)) && (node.offsetParent !== null)
                && !!(view.track.compareDocumentPosition(node) & 4);
        })[0];

        (next || view.track).focus();
    }

    function linger(view) {
        if (!card) {
            return;
        }

        window.clearTimeout(card.timer);
        card.timer = window.setTimeout(function () {
            hide(view);
        }, LINGER);
    }

    // One shortcut row: the kind's tile and word, the thing's name, what
    // came of it, a chevron; the whole row opens the thing.
    function cardRow(h, kind, word, name, result, onOpen) {
        var row = h.el('button', 'ws-ctl-row');
        var tile = h.el('span', 'pg-icon-tile pg-tone-' + (TOOL_TONES[kind] || 'gray'));

        row.type = 'button';
        tile.appendChild(h.icon(TOOL_ICONS[kind] || 'bi-three-dots'));
        row.appendChild(tile);

        if (word) {
            row.appendChild(h.el('em', 'ws-ctl-row-kind', word));
        }

        row.appendChild(h.el('span', 'ws-ctl-row-name', name));

        if (result) {
            row.appendChild(h.el('small', 'ws-ctl-row-result pg-tabular', result));
        }

        row.appendChild(h.icon('bi-chevron-right', 'ws-ctl-row-go'));
        row.addEventListener('click', function (event) {
            event.preventDefault();
            onOpen();
        });

        return row;
    }

    // The card of one message, under the well (over it where the screen has
    // no room below), centred on the message; reveal moves a strip wider
    // than its well to the message first (the keyboard); again draws it
    // anew after a read.
    function show(view, index, reveal, again) {
        var h = window.PGWsKit;
        var data = cache.data;

        if (!data || !view.layout || !data.items[index]) {
            return;
        }

        var node = cardNode(h);
        var place = timelinePlace(view.layout, index);
        var key = view.place + ':' + index + ':' + cache.readAt;

        window.clearTimeout(node.timer);

        if (reveal && place && (view.full > lengthOf(view))) {
            scrollTo(view, timelineFollow(scrollOf(view), lengthOf(view), place.x - 24, place.x + 24));
        }

        if (!view.showing || (node.view !== view) || (node.key !== key) || again || node.hidden) {
            fill(view, node, index, h);
            node.key = key;
        }

        view.at = index;
        view.showing = true;
        node.view = view;

        // The turn pointed at comes forward, the others step back; in a
        // turn of several messages a playhead marks the one shown.
        Array.prototype.forEach.call(view.track.querySelectorAll('.ws-ctl-turn.is-on'), function (on) { on.classList.remove('is-on'); });
        view.track.classList.add('is-pointing');

        if (place && place.turn.node) {
            place.turn.node.classList.add('is-on');
        }

        if (view.cursor && place) {
            view.cursor.hidden = (place.turn.to === place.turn.from);
            setAlong(view, view.cursor, Math.round(place.x));
        }

        view.track.setAttribute('aria-valuenow', String(index + 1));
        view.track.setAttribute('aria-valuetext', spoken(data, index, h));

        node.hidden = false;
        node.classList.toggle('is-upright', view.up);

        var well = view.bar.getBoundingClientRect();
        var track = view.track.getBoundingClientRect();
        var x = track.left + (place ? place.x : track.width / 2);
        var wide = node.offsetWidth;
        var tall = node.offsetHeight;

        // On the rail the card stands to its left, level with the message.
        if (view.up) {
            var y = track.top + (place ? place.x : track.height / 2);

            node.style.left = Math.round(Math.max(8, well.left - 10 - wide)) + 'px';
            node.style.top = Math.round(Math.max(8, Math.min(window.innerHeight - tall - 8, y - tall / 2))) + 'px';
            return;
        }

        var left = Math.max(8, Math.min(window.innerWidth - wide - 8, x - wide / 2));
        var below = (well.bottom + 8 + tall) <= (window.innerHeight - 8);

        node.style.setProperty('--ws-ctl-from', below ? '-4px' : '4px');
        node.style.left = Math.round(left) + 'px';
        node.style.top = Math.round(below ? (well.bottom + 8) : (well.top - 8 - tall)) + 'px';
    }

    // What the card says of a message.
    function fill(view, node, index, h) {
        var data = cache.data;
        var item = data.items[index];
        var person = data.people[item.s] || { name: '' };
        var tools = item.tools || [];

        h.clear(node);
        node.setAttribute('data-tone', toneOf(data, item.s));

        // Who wrote it, on their initials in their colour, what they are
        // when not a person, and when.
        var head = h.el('div', 'ws-ctl-card-head');

        head.appendChild(h.el('span', 'pg-initials', timelineInitials(person.name)));
        head.appendChild(h.el('span', 'ws-ctl-card-name', person.name));

        if (person.kind && (person.kind !== 'person')) {
            head.appendChild(h.el('span', 'pg-pill', h.t('ctl_kind_' + person.kind)));
        }

        head.appendChild(h.el('span', 'ws-ctl-card-time pg-tabular', when(item.at, h)));
        node.appendChild(head);
        node.appendChild(h.el('p', 'ws-ctl-card-text' + (item.text ? '' : ' is-empty'), item.text || h.t('ctl_no_text')));

        // What the screen knows of the message beside the read: its
        // discussion and how many replies it has (hooks.chips()).
        var chips = view.hooks.chips ? (view.hooks.chips(item.id) || []) : [];

        if (chips.length) {
            var chipRow = h.el('div', 'ws-ctl-card-chips');

            chips.forEach(function (text) {
                chipRow.appendChild(h.el('span', 'pg-pill', text));
            });
            node.appendChild(chipRow);
        }

        // A decision or a note mark is a plain line: the message is the
        // decision.
        if (item.mark) {
            var mark = h.el('div', 'ws-ctl-card-mark');
            var tile = h.el('span', 'pg-icon-tile pg-tone-' + TOOL_TONES[item.mark === 'note' ? 'note' : 'decision']);

            tile.appendChild(h.icon(TOOL_ICONS[item.mark === 'note' ? 'note' : 'decision']));
            mark.appendChild(tile);
            mark.appendChild(h.el('span', '', [h.t('ctl_tool_' + item.mark), item.by ? h.t('ctl_marked_by', item.by) : ''].filter(Boolean).join(' · ')));
            node.appendChild(mark);
        }

        // What it carries, a shortcut row each; past four, one row for the
        // rest, which opens the message.
        if (tools.length) {
            var rows = h.el('div', 'ws-ctl-rows');
            var shown = (tools.length > ROWS) ? ROWS : tools.length;

            tools.slice(0, shown).forEach(function (tool) {
                rows.appendChild(cardRow(h, tool.k, h.t('ctl_tool_' + tool.k), tool.text || h.t('ctl_tool_' + tool.k), tool.result, function () {
                    openRow(view, index, tool);
                }));
            });

            if (tools.length > shown) {
                var more = cardRow(h, 'more', '', h.t('ctl_more', tools.length - shown), '', function () {
                    go(view, index);
                });

                more.classList.add('is-more');
                rows.appendChild(more);
            }

            node.appendChild(rows);
        }

        // The wait since the message before, and the way into the message.
        var foot = h.el('div', 'ws-ctl-card-foot');
        var open = h.el('button', 'ws-ctl-card-go', h.t('ctl_open'));

        foot.appendChild(h.el('span', 'ws-ctl-card-wait', index ? h.t('ctl_after', timelineWait(item.at - data.items[index - 1].at, h.t)) : ''));
        open.type = 'button';
        open.addEventListener('click', function () { go(view, index); });
        foot.appendChild(open);
        node.appendChild(foot);
    }

    function hide(view) {
        view.showing = false;

        if (card) {
            window.clearTimeout(card.timer);

            if (card.view === view) {
                card.hidden = true;
                card.view = null;
            }
        }

        if (view.cursor) {
            view.cursor.hidden = true;
        }

        view.track.classList.remove('is-pointing');
        Array.prototype.forEach.call(view.track.querySelectorAll('.ws-ctl-turn.is-on'), function (on) { on.classList.remove('is-on'); });
    }

    function go(view, index) {
        var data = cache.data;

        if (!data || !data.items[index]) {
            return;
        }

        hide(view);
        view.hooks.go(data.items[index].id);
    }

    // A shortcut row: the thing itself where it has a window of its own,
    // the message otherwise (workspace.js decides by the row's go).
    function openRow(view, index, tool) {
        var data = cache.data;

        if (!data || !data.items[index]) {
            return;
        }

        hide(view);

        if (view.hooks.open) {
            view.hooks.open(tool.go || 'message', tool, data.items[index].id);
        } else {
            view.hooks.go(data.items[index].id);
        }
    }

    // The message under the pointer; null off the strip.
    function pick(view, event) {
        if (!view.layout) {
            return null;
        }

        var box = view.track.getBoundingClientRect();
        var found = timelinePick(view.layout, pointAlong(view, event) - startAlong(view, box));

        return (found && (found.away <= 16)) ? found.index : null;
    }

    // ── Mounting ──

    function unmount(place) {
        var view = views[place];

        if (!view) {
            return;
        }

        delete views[place];

        if (view.observer) {
            view.observer.disconnect();
        }

        if (view.unwatch) {
            view.unwatch();
        }

        hide(view);

        if ((place === 'rail') && view.hooks.root) {
            view.hooks.root.classList.remove('ws-ctl-narrow');
        }
    }

    /**
     * Draws the strip of a channel's conversation into a holder.
     *
     * @param {HTMLElement} holder  where the strip goes
     * @param {object}      channel the channel as the screen holds it
     * @param {string}      place   'rail' (upright, beside the conversation) or
     *                              'info' (Channel info)
     * @param {object}      hooks   go(messageId); open(go, row, messageId) for a
     *                              card's shortcut row; visible() ([first, last]
     *                              message id on the screen, or null); chips(messageId)
     *                              (words for the card, or []); for 'rail' root (the
     *                              .ws-app, marked ws-ctl-narrow while the rail is not
     *                              drawn), pane() (whose scroll the window follows),
     *                              reach(messageId) (scrolls the conversation to a
     *                              message without opening it) and marks() (the counts)
     */
    function mount(holder, channel, place, hooks) {
        var h = window.PGWsKit;

        unmount(place);

        if (!h || !holder || !channel) {
            return;
        }

        var bar = h.el('div', 'ws-ctl-bar');
        var port = h.el('div', 'ws-ctl-port');
        var track = h.el('div', 'ws-ctl-track');
        var zoomBox = h.el('div', 'ws-ctl-zoom');
        var zoomOut = h.el('button', 'pg-icon-button pg-icon-button-sm');
        var zoomIn = h.el('button', 'pg-icon-button pg-icon-button-sm');
        var up = (place === 'rail');
        var view = {
            holder: holder, bar: bar, port: port, track: track, zoomOut: zoomOut, zoomIn: zoomIn, channelId: channel.id, place: place,
            hooks: hooks || {}, layout: null, at: null, showing: false, width: -1, scale: savedZoom(channel.id), low: SCALE_OPEN,
            top: SCALE_TOP, full: 0, anchor: null, queued: false, wanted: null, cursor: null, here: null, legend: null, up: up,
            marks: null, marksKey: '', dragging: false, whole: false
        };

        holder.classList.add('ws-ctl');
        holder.classList.toggle('ws-ctl-rail', up);
        holder.setAttribute('data-place', place);
        track.tabIndex = 0;
        track.setAttribute('role', 'slider');
        track.setAttribute('aria-label', h.t('ctl_label'));
        track.setAttribute('aria-orientation', up ? 'vertical' : 'horizontal');
        port.appendChild(track);
        bar.appendChild(port);

        // Zoom out and in, inside the well after a hairline; at the rail's
        // foot.
        [[zoomOut, 'bi-zoom-out', 'ctl_zoom_out', -1], [zoomIn, 'bi-zoom-in', 'ctl_zoom_in', 1]].forEach(function (one) {
            one[0].type = 'button';
            one[0].disabled = true;
            one[0].title = h.t(one[2]);
            one[0].setAttribute('aria-label', h.t(one[2]));
            one[0].appendChild(h.icon(one[1]));
            one[0].addEventListener('click', function () {
                zoomTo(view, timelineZoomStep(view.scale || SCALE_OPEN, one[3], view.low, view.top));
            });
            zoomBox.appendChild(one[0]);
        });

        bar.appendChild(zoomBox);
        holder.appendChild(bar);
        views[place] = view;

        port.addEventListener('scroll', function () {
            placeDates(view);
        }, { passive: true });

        var drag = null;
        var touches = {};
        var pinch = null;
        var pinched = false;

        function touchList() {
            return Object.keys(touches).map(function (id) { return touches[id]; });
        }

        function spread() {
            var list = touchList();

            return {
                distance: Math.max(1, Math.abs(list[0].x - list[1].x)),
                middle: ((list[0].x + list[1].x) / 2) - startAlong(view, port.getBoundingClientRect())
            };
        }

        function capture(event) {
            try {
                port.setPointerCapture(event.pointerId);
            } catch (error) {
                // Without capture the drag ends at the well's edge.
            }
        }

        // On the rail the window over the part on the screen is dragged:
        // the conversation follows it, to the message at its top.
        var hold = null;

        function holdMove(event) {
            var data = cache.data;
            var found = (data && view.layout) ? timelinePick(view.layout, hold.start + pointAlong(view, event) - hold.from) : null;

            if (found && view.hooks.reach && data.items[found.index]) {
                view.hooks.reach(data.items[found.index].id);
            }
        }

        // A mouse shows the card of the turn under it; a drag moves a strip
        // longer than its well along and opens nothing.
        port.addEventListener('pointermove', function (event) {
            if (hold) {
                holdMove(event);
                return;
            }

            if (event.pointerType === 'touch') {
                if (touches[event.pointerId]) {
                    touches[event.pointerId].x = pointAlong(view, event);
                }

                // Two fingers zoom around the point between them.
                if (pinch) {
                    var now = spread();

                    zoomSoon(view, pinch.scale * (now.distance / pinch.distance), now.middle);
                    return;
                }
            }

            if (drag) {
                var moved = pointAlong(view, event) - drag.x;

                if (drag.moved || (Math.abs(moved) > ((event.pointerType === 'touch') ? 6 : 4))) {
                    drag.moved = true;
                    scrollTo(view, drag.scroll - moved);
                    hide(view);
                }

                return;
            }

            if (event.pointerType === 'touch') {
                return;
            }

            var index = pick(view, event);

            if (index !== null) {
                show(view, index);
            } else if (view.showing) {
                linger(view);
            }
        });

        port.addEventListener('pointerleave', function (event) {
            if ((event.pointerType !== 'touch') && !drag && view.showing) {
                linger(view);
            }
        });

        port.addEventListener('pointerdown', function (event) {
            // A press anywhere inside the window holds it, also on a bar
            // drawn over it while pointed at.
            var windowBox = (up && view.here && !view.here.hidden) ? view.here.getBoundingClientRect() : null;
            var inWindow = !!windowBox && (event.clientY >= windowBox.top) && (event.clientY <= windowBox.bottom);

            if (inWindow && ((event.pointerType === 'touch') || (event.button === 0))) {
                event.preventDefault();
                hide(view);
                hold = { from: pointAlong(view, event), start: parseFloat(view.here.style.top) || 0 };
                view.dragging = true;
                view.here.classList.add('is-held');
                capture(event);
                return;
            }

            if (event.pointerType === 'touch') {
                touches[event.pointerId] = { x: pointAlong(view, event) };

                if (touchList().length === 2) {
                    drag = null;
                    hide(view);
                    pinch = { distance: spread().distance, scale: view.scale || SCALE_OPEN };
                    pinched = true;
                    return;
                }
            } else if (event.button !== 0) {
                return;
            }

            drag = { x: pointAlong(view, event), scroll: scrollOf(view), moved: false };
            capture(event);
        });

        function letGo() {
            hold = null;
            view.dragging = false;

            if (view.here) {
                view.here.classList.remove('is-held');
            }
        }

        // A click opens the message clicked; a tap shows its card, and a tap
        // on the card's row or its "Open the message" opens.
        port.addEventListener('pointerup', function (event) {
            if (hold) {
                letGo();
                return;
            }

            var dragged = drag && drag.moved;
            var index = pick(view, event);

            drag = null;

            if (event.pointerType === 'touch') {
                var wasPinch = pinched;

                delete touches[event.pointerId];
                pinch = null;
                pinched = pinched && (touchList().length > 0);

                if (!wasPinch && !dragged && (index !== null)) {
                    show(view, index);
                }

                return;
            }

            if (!dragged && (event.button === 0) && (index !== null)) {
                go(view, index);
            }
        });

        port.addEventListener('pointercancel', function () {
            letGo();
            drag = null;
            pinch = null;
            pinched = false;
            touches = {};
            hide(view);
        });

        // Ctrl or Cmd with the wheel (a pinch on a touchpad) zooms around
        // the pointer; Shift with the wheel, or a swipe along the strip,
        // moves along. In the well the plain wheel is left to the page; on
        // the rail, which stands in the conversation's scrollbar's place, a
        // wheel the rail does not take scrolls the conversation.
        bar.addEventListener('wheel', function (event) {
            var unit = (event.deltaMode === 1) ? 16 : ((event.deltaMode === 2) ? lengthOf(view) : 1);
            var down = event.deltaY * unit;
            var side = event.deltaX * unit;

            if (event.ctrlKey || event.metaKey) {
                event.preventDefault();

                if (view.layout) {
                    zoomSoon(view, timelineZoomWheel(view.wanted ? view.wanted.scale : view.scale, down, view.low, view.top), pointAlong(view, event) - startAlong(view, port.getBoundingClientRect()));
                }

                return;
            }

            var along = event.shiftKey ? (down || side) : (up ? down : ((Math.abs(side) > Math.abs(down)) ? side : 0));
            var most = view.full - lengthOf(view);
            var moves = (along < 0) ? (scrollOf(view) > 0) : (scrollOf(view) < most);

            if (along && (most > 0) && moves) {
                event.preventDefault();
                scrollTo(view, scrollOf(view) + along);
                hide(view);
                return;
            }

            var pane = (up && view.hooks.pane) ? view.hooks.pane() : null;

            if (pane && down && !event.shiftKey) {
                event.preventDefault();
                pane.scrollTop += down;
            }
        }, { passive: false });

        // From the keyboard: the arrows step a message, with Shift a run,
        // Page Up and Down a day, Home and End to the ends; Enter or Space
        // opens it; + and - zoom around the message shown, 0 shows the
        // whole conversation; Tab goes into the card's rows.
        track.addEventListener('keydown', function (event) {
            var data = cache.data;

            if (!data || !data.items.length || !view.layout) {
                return;
            }

            var last = data.items.length - 1;
            var at = (view.at === null) ? last : view.at;
            var to = null;
            var plain = !event.ctrlKey && !event.metaKey && !event.altKey;
            var shown = view.showing ? timelinePlace(view.layout, at) : null;

            if (plain && ((event.key === '+') || (event.key === '=') || (event.key === '-') || (event.key === '0'))) {
                event.preventDefault();
                zoomTo(view, (event.key === '0') ? view.low : timelineZoomStep(view.scale, (event.key === '-') ? -1 : 1, view.low, view.top), shown ? shown.x - scrollOf(view) : undefined);
                return;
            }

            if ((event.key === 'Tab') && !event.shiftKey && view.showing && card && (card.view === view)) {
                var first = card.querySelector('button');

                if (first) {
                    event.preventDefault();
                    first.focus();
                }

                return;
            }

            // On the rail the oldest message is at the top: Down goes on.
            if ((event.key === 'ArrowLeft') || (event.key === (up ? 'ArrowUp' : 'ArrowDown'))) {
                to = event.shiftKey ? timelineJump(view.layout, at, 'run', -1) : Math.max(0, at - 1);
            } else if ((event.key === 'ArrowRight') || (event.key === (up ? 'ArrowDown' : 'ArrowUp'))) {
                to = event.shiftKey ? timelineJump(view.layout, at, 'run', 1) : Math.min(last, at + 1);
            } else if ((event.key === 'PageUp') || (event.key === 'PageDown')) {
                to = timelineJump(view.layout, at, 'day', (event.key === 'PageUp') ? -1 : 1);
            } else if (event.key === 'Home') {
                to = 0;
            } else if (event.key === 'End') {
                to = last;
            } else if ((event.key === 'Enter') || (event.key === ' ')) {
                event.preventDefault();
                go(view, at);
                return;
            } else if (event.key === 'Escape') {
                if (view.showing) {
                    event.stopPropagation();
                    hide(view);
                }

                return;
            }

            if (to !== null) {
                event.preventDefault();
                show(view, to, true);
            }
        });

        track.addEventListener('focus', function () {
            if (track.matches(':focus-visible') && cache.data && cache.data.items.length) {
                show(view, (view.at === null) ? cache.data.items.length - 1 : view.at, true);
            }
        });

        track.addEventListener('blur', function (event) {
            if (!(event.relatedTarget && card && card.contains(event.relatedTarget))) {
                hide(view);
            }
        });

        // The strip is laid out again when its length changes; a rail that
        // is not drawn hands it to Channel info. The holder's
        // own box is measured, never the well's, so the switch cannot swing.
        if (window.ResizeObserver) {
            view.observer = new window.ResizeObserver(function (entries) {
                var box = entries[0].contentRect;
                var width = Math.round(up ? box.height : box.width);

                if (up) {
                    width = (box.width < RAIL_PX) ? 0 : width;
                }

                if (width === view.width) {
                    return;
                }

                view.width = width;

                if (up && view.hooks.root) {
                    view.hooks.root.classList.toggle('ws-ctl-narrow', !width);
                }

                draw(view);
            });
            view.observer.observe(holder);
        }

        // The line under the screen's part follows the conversation as it
        // scrolls, on every strip, and a strip wider than its well follows
        // the line.
        var pane = (up && view.hooks.pane) ? view.hooks.pane() : null;

        if (pane) {
            var queued = false;
            var onScroll = function () {
                if (queued) {
                    return;
                }

                queued = true;
                window.requestAnimationFrame(function () {
                    queued = false;
                    scrolled();
                });
            };

            pane.addEventListener('scroll', onScroll, { passive: true });
            view.unwatch = function () { pane.removeEventListener('scroll', onScroll); };
        }

        draw(view);

        if (!fresh(channel.id)) {
            read(channel.id);
        }
    }

    /**
     * The channel's sync saw a message, a vote or an answer change: the
     * strip reads again, at once for a new message, which comes onto it
     * live; for a vote or an answer at most once in eight seconds.
     *
     * @param {number}  channelId
     * @param {boolean} written a new message came
     */
    function changed(channelId, written) {
        if (cache.channelId !== channelId) {
            return;
        }

        if (written) {
            window.clearTimeout(cache.braked);
            cache.braked = 0;

            // A read on its way may have left the message out: one more
            // follows it.
            if (cache.reading) {
                cache.again = true;
                return;
            }

            read(channelId);
            return;
        }

        if (cache.braked) {
            return;
        }

        var wait = cache.readAt ? Math.max(0, BRAKE - (Date.now() - cache.readAt)) : 0;

        if (!wait) {
            read(channelId);
            return;
        }

        cache.braked = window.setTimeout(function () {
            cache.braked = 0;

            if (cache.channelId === channelId) {
                read(channelId);
            }
        }, wait);
    }

    /**
     * The channel's conversation was cleared: what the strip holds of it is
     * dropped, so the next mount reads the new one.
     *
     * @param {number} channelId
     */
    function forget(channelId) {
        if (cache.channelId === channelId) {
            window.clearTimeout(cache.braked);
            cache.braked = 0;
            cache.data = null;
            cache.readAt = 0;
            cache.reading = null;
            cache.again = false;
            cache.token++;
        }
    }

    /**
     * The messages on the screen moved (drawn, loaded, appended or
     * scrolled): the line under the screen's part follows on every strip,
     * and a strip wider than its well follows the line.
     */
    function scrolled() {
        Object.keys(views).forEach(function (place) {
            frame(views[place], true);
        });
    }

    window.PGWsConversationTimeline = {
        mount: mount,
        unmount: unmount,
        changed: changed,
        forget: forget,
        scrolled: scrolled
    };
})();
