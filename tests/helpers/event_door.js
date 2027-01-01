/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs assets/js/event_check_in.js without a browser for
 * tests/event_check_in_door_test.php: just enough of a page, a clock that
 * moves only when the scenario waits, the camera scanner (pg_qr_scan.js)
 * with a browser's reader whose codes the scenario sets, and a server whose answers it writes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
'use strict';

const fs = require('fs');
const path = require('path');

let now = 1000000;
let timers = [];
let timerId = 0;

function later(fn, ms, every) {
    timers.push({ id: ++timerId, at: now + (ms || 0), fn: fn, every: every ? ms : 0 });

    return timerId;
}

function drop(id) {
    timers = timers.filter(function (timer) { return timer.id !== id; });
}

function settle() {
    return new Promise(function (resolve) { setImmediate(resolve); });
}

async function wait(ms) {
    const until = now + ms;

    await settle();

    for (;;) {
        const due = timers.filter(function (timer) { return timer.at <= until; }).sort(function (a, b) { return (a.at - b.at) || (a.id - b.id); })[0];

        if (!due) {
            break;
        }

        now = Math.max(now, due.at);

        if (due.every) {
            due.at = now + due.every;
        } else {
            drop(due.id);
        }

        due.fn();
        await settle();
    }

    now = until;
}

function element(tag) {
    const classes = new Set();
    const heard = {};
    const el = {
        tag: tag, value: '', disabled: false, children: [], style: {}, attributes: {}, own: '',
        classList: {
            add: function (name) { classes.add(name); },
            remove: function (name) { classes.delete(name); },
            contains: function (name) { return classes.has(name); },
            toggle: function (name, on) { if (on) { classes.add(name); } else { classes.delete(name); } }
        },
        addEventListener: function (name, fn) { (heard[name] = heard[name] || []).push(fn); },
        fire: function (name) { (heard[name] || []).forEach(function (fn) { fn({ preventDefault: function () {} }); }); },
        appendChild: function (child) { el.children.push(child); return child; },
        setAttribute: function (name, value) { el.attributes[name] = value; },
        getAttribute: function (name) { return el.attributes[name] || null; },
        querySelector: function () { return label; },
        scrollIntoView: function () { el.scrolled = (el.scrolled || 0) + 1; },
        focus: function () { el.focused = (el.focused || 0) + 1; },
        blur: function () {},
        play: function () { return Promise.resolve(); }
    };
    const label = (tag === 'label') ? null : element('label');

    Object.defineProperty(el, 'className', {
        get: function () { return Array.from(classes).join(' '); },
        set: function (value) { classes.clear(); String(value).split(/\s+/).filter(Boolean).forEach(function (name) { classes.add(name); }); }
    });
    Object.defineProperty(el, 'textContent', {
        get: function () { return el.own + el.children.map(function (child) { return child.textContent; }).join(' '); },
        set: function (value) { el.own = String(value); el.children = []; }
    });

    return el;
}

const byId = {};
const sent = [];
const every = [];
let codes = [];
let answer = function () { return { ok: true }; };

['check_in', 'check_in_pick', 'check_in_work', 'check_in_counts', 'check_in_video', 'check_in_camera', 'check_in_code_form', 'check_in_code',
    'check_in_hint', 'check_in_answer', 'check_in_undo', 'check_in_search', 'check_in_results', 'check_in_answer_pill', 'check_in_answer_awaiting',
    'check_in_answer_title', 'check_in_answer_detail', 'check_in_notes', 'check_in_said', 'check_in_member', 'check_in_list_note', 'check_in_more',
    'check_in_reload', 'check_in_csv', 'check_in_excel', 'check_in_show_all', 'check_in_show_not_in', 'check_in_show_in',
    'check_in_answer_timing', 'check_in_entries_card', 'check_in_entries', 'check_in_entries_list', 'check_in_day_over', 'check_in_day_over_text',
    'check_in_day_open'].forEach(function (id) { byId[id] = element('div'); });

// The words are their own keys, so a scenario names the text it expects.
byId.check_in.attributes['data-texts'] = JSON.stringify(['scan', 'stop', 'aim', 'failed', 'none', 'check_in', 'move', 'checked_in',
    'undo', 'undone', 'checking', 'several', 'several_help', 'more', 'loading', 'list_failed', 'entry_in'].reduce(function (all, key) { all[key] = key; return all; }, { camera: { refused: 'refused', taken: 'taken', reader: 'no reader' } }));
byId.check_in_pick.value = 'e-12-4';
byId.check_in_answer.classList.add('d-none');
byId.check_in_show_all.attributes['aria-pressed'] = 'true';

const pageDocument = element('document');

byId.check_in_video.readyState = 4;
byId.check_in_video.videoWidth = 640;
byId.check_in_video.videoHeight = 480;

pageDocument.hidden = false;
pageDocument.getElementById = function (id) { return byId[id] || null; };
pageDocument.createElement = element;

const pageNavigator = {
    vibrate: function () {},
    mediaDevices: { getUserMedia: function () { return Promise.resolve({ getTracks: function () { return []; } }); } }
};
const pageWindow = {
    setTimeout: function (fn, ms) { return later(fn, ms, false); },
    clearTimeout: drop,
    setInterval: function (fn, ms) { return later(fn, ms, true); },
    clearInterval: drop,
    addEventListener: function () {},
    matchMedia: function () { return { matches: door.touch === true }; },
    location: { pathname: '/event_check_in.php' },
    history: { replaceState: function () {} },
    software_token: 'token',
    pgPanelToken: { ask: function (request) { return request(); } },
    BarcodeDetector: class {
        static getSupportedFormats() { return Promise.resolve(['qr_code']); }
        detect() { return Promise.resolve(codes.map(function (code) { return (typeof code === 'string') ? { rawValue: code } : code; })); }
    }
};

// An answer of null is a request the server never answers.
function pageFetch(url, options) {
    const values = {};

    options.body.forEach(function (value, name) { values[name] = value; });

    every.push(values);

    // What the page reads by itself is no action of the helper's.
    if ((values.request !== 'counts') && (values.request !== 'list')) {
        sent.push(values);
    }

    const given = answer(values);

    if (given === null) {
        return new Promise(function (resolve, reject) {
            if (options.signal) {
                options.signal.addEventListener('abort', function () { reject(new Error('aborted')); });
            }
        });
    }

    return Promise.resolve({ json: function () { return Promise.resolve(given); } });
}

const PageDate = { now: function () { return now; } };

// The panel script's own timer helper, as the page has it.
const panelTimer = ['pg_one_at_a_time', 'pg_poll_while_visible'].map(function (name) {
    const text = fs.readFileSync(path.join(path.dirname(process.argv[2]), 'backend.src.js'), 'utf8').replace(/\r\n/g, '\n');

    return new RegExp('^function ' + name + '\\(.*?^\\}', 'ms').exec(text)[0];
}).join('\n');
pageWindow.pg_poll_while_visible = new Function('window', 'document', 'Date', panelTimer + '\nreturn pg_poll_while_visible;')(pageWindow, pageDocument, PageDate);

const start = function () {
    [path.join(path.dirname(process.argv[2]), 'pg_qr_scan.js'), process.argv[2]].forEach(function (file) {
        new Function('window', 'document', 'navigator', 'fetch', 'Date', fs.readFileSync(file, 'utf8'))(
            pageWindow, pageDocument, pageNavigator, pageFetch, PageDate);
    });
};

const door = {
    wait: wait,
    sent: sent,
    el: function (id) { return byId['check_in_' + id]; },
    see: function (list) { codes = list; },
    // The telephone's screen goes off or comes back.
    hide: function (off) { pageDocument.hidden = off; pageDocument.fire('visibilitychange'); },
    server: function (fn) { answer = fn; },
    // The browser gives no camera, for this reason (an error's name).
    noCamera: function (name) { pageNavigator.mediaDevices.getUserMedia = function () { return Promise.reject(Object.assign(new Error('camera'), { name: name })); }; },
    // A row of the list as the server sends it.
    row: function (id, name, state, more) {
        return Object.assign({ id: id, line: id, name: name, of: 'ticket 1 of 1', came: '', state: state, pill: (state === 'used') ? 'In' : '', tone: 'teal', note: '' }, more || {});
    },
    rows: function () { return byId.check_in_results.children.map(function (row) { return row.textContent.replace(/\s+/g, ' ').trim(); }); },
    button: function (index) { return byId.check_in_results.children[index].children.filter(function (part) { return part.tag === 'button'; })[0]; },
    asked: function (request) { return every.filter(function (v) { return v.request === request; }); },
    // What the answer card says, '' while it is hidden.
    says: function () { return byId.check_in_answer.classList.contains('d-none') ? '' : byId.check_in_answer_title.textContent; },
    camera: async function () { byId.check_in_camera.fire('click'); await wait(300); },
    // The server's answer to a scan of a valid ticket.
    valid: function (id, name) {
        return { ok: true, answer: 'valid', text: { pill: 'Checked in', title: 'Valid ticket', detail: name || '', tone: 'teal' }, ticket: { id: id, state: 'used' }, counts: { text: '1 of 2' } };
    }
};

// A page drawn for a user who may not undo has no undo button.
const scenario = fs.readFileSync(process.argv[3], 'utf8');

if (scenario.indexOf('door.noUndo()') === 0) {
    delete byId.check_in_undo;
}

door.noUndo = function () {};
start();

(new (Object.getPrototypeOf(async function () {}).constructor)('door', scenario))(door).then(function (result) {
    console.log(JSON.stringify(result));
}, function (error) {
    console.log(error.stack);
    process.exit(1);
});
