/**
 * Pinegrap - Enterprise Website Platform
 *
 * The scenarios of the Flows canvas harness (tests/js/flows_canvas.js): what
 * a person does on the canvas, and what the screen and the requests it sends
 * must show for it. First what any box-and-arrow canvas does (drawing, view,
 * selection, moving, connecting, removing, keys, undo, data threads, the
 * outline, saving), then what the flows screen adds (palette, box forms,
 * problems, publish, read-only access, the ⋯ menu, runs).
 *
 * A scenario is { name, run(h), fixture, width, height, touch, motion }: run gets
 * the driver of flows_canvas.js (h: open, click, drag, press, moveTo,
 * release, key, type, wheel, pinch, dropFrom, answer, leave, hide, blur,
 * waitFor, until, settle, probe, state, saves, store, t, and the checks ok,
 * same, near, need, eventually); fixture names the store's fixture
 * (flows_canvas_store.js, draft by default); width and height the window
 * (1440 x 900); touch makes it a touch screen; motion keeps the fades of
 * dialogs and toasts, which are off otherwise.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

'use strict';

const GRID = 16;
const BOX_W = 196;
const BOX_H = 72;
const SAVE_DELAY = 1500;

const BOX = (id) => '#ws-root .pgc-node[data-node="' + id + '"]';
const PORT = (id, side) => BOX(id) + ' .pgc-port-' + side;
const ARROW = (index) => '#ws-root .pgc-edge[data-edge="' + index + '"] .pgc-edge-hit';
const VIEWPORT = '#ws-root [role="application"]';
const SIDE = '#wsf-side';
const BAR = '#ws-root .wsf-bar';
const PALETTE = '#ws-root .wsf-palette';
const STRIP = '#ws-root .wsf-strip';
const RAIL_OPEN = '#ws-root .wsf-palette-rail-open';
const OUTLINE = '#ws-root .wsf-outline';

const snap = (value) => Math.round(value / GRID) * GRID;

function nodeIn(graph, id) {
    return (graph && graph.nodes || []).filter((node) => node.id === id)[0] || null;
}

function arrows(graph) {
    return (graph && graph.edges || []).map((edge) => edge.from + '>' + edge.to + ':' + edge.on);
}

// A box clicked: selected, and its box has the focus.
async function pick(h, id) {
    await h.click(BOX(id));
    await h.waitFor(id + ' is selected', (harness, box) => {
        const state = harness.state();
        const focus = harness.focused();

        return state.selected && (state.selected.id === box) && focus && (focus.node === box);
    }, 3000, id);
}

// The save number count, arrived and answered.
async function saveNumber(h, count, label, timeout) {
    await h.until(label || ('save ' + count + ' is sent'), () => h.saves().length >= count, timeout || (SAVE_DELAY + 2500));
    await h.settle();

    return h.saves()[count - 1];
}

// The flow list's names, in their order.
function listNames(h) {
    return h.page(() => Array.prototype.map.call(document.querySelectorAll('#ws-root .wsf-flow-row .wsf-flow-open'), (node) => node.textContent));
}

// Back to the flow list by the page's back arrow, then another flow opened
// from its row.
async function openOther(h, name) {
    await h.click('#ws-view-back');
    await h.waitFor('the flow list shown', () => !!document.querySelector('#ws-root .wsf-nothing'), 3000);
    await h.settle();
    await h.click({ css: '#ws-root .wsf-flow-row .wsf-flow-open', text: name });
}

// What has the focus ({} for nothing but the page).
async function focus(h) {
    return (await h.probe('focused')) || {};
}

// The draft as the store keeps it now.
function draft(h, id) {
    return h.store.flows.get(id || 7).draft;
}

module.exports = [

    // ── Drawing and the view ───────────────────────────────────────────

    {
        name: 'opens the first own flow and draws its boxes and arrows',
        run: async (h) => {
            await h.open();

            const graph = draft(h);
            const view = await h.probe('view');
            const boxes = await h.probe('boxes');
            const edges = await h.probe('edges');
            const state = await h.state();

            h.same('the list asked, then the first own flow', h.store.calls.map((call) => call.action).filter((action) => action !== 'ws_tick'), ['ws_bootstrap', 'ws_flow_list', 'ws_flow_get']);
            h.same('flow 7 opened', h.store.callsOf('ws_flow_get')[0].data, { flow_id: 7 });
            h.same('the address names it', state.search, '?flow=7');
            h.same('the name to edit', state.name, 'Customer onboarding');
            h.same('every box drawn, in the order of the arrows', boxes.map((box) => box.id), ['manual_1', 'task_1', 'end_1', 'task_2']);

            graph.nodes.forEach((node) => {
                const box = boxes.filter((item) => item.id === node.id)[0];

                h.same(node.id + ' where the graph has it', box && [box.x, box.y], [node.x, node.y]);
                h.near(node.id + ' is ' + BOX_W + ' units wide', box && box.w, BOX_W * view.k, 1);
                h.near(node.id + ' is ' + BOX_H + ' units high', box && box.h, BOX_H * view.k, 1);
            });

            h.same('a task shows its title, a start and an end what they do', boxes.map((box) => box.title), [h.t('fl_manual_meta'), 'Call the customer', h.t('fl_end_meta'), 'Send the welcome pack']);
            h.ok('a box is named for screen readers by its kind and title', boxes[1].label.indexOf(h.t('fl_kind_task') + ': Call the customer.') === 0, boxes[1].label);
            h.same('an arrow for each', edges.map((edge) => edge.index), [0, 1]);

            graph.edges.forEach((edge, index) => {
                const from = boxes.filter((box) => box.id === edge.from)[0].screen;
                const to = boxes.filter((box) => box.id === edge.to)[0].screen;
                const drawn = edges[index];

                h.ok('arrow ' + index + ' leaves the right side of ' + edge.from, (Math.abs(drawn.from.x - from.right) <= 2) && (Math.abs(drawn.from.y - (from.top + from.bottom) / 2) <= 2), drawn.from);
                h.ok('arrow ' + index + ' ends at the left side of ' + edge.to, (Math.abs(drawn.to.x - to.left) <= 2) && (Math.abs(drawn.to.y - (to.top + to.bottom) / 2) <= 2), drawn.to);
            });

            h.same('the save state', state.save, h.t('fl_saved'));
            h.same('the server\'s one problem', state.problems && state.problems.text, h.t('fl_problems', 1));

            const lone = boxes.filter((box) => box.id === 'task_2')[0];

            h.ok('the box no arrow reaches is outlined', lone && lone.bad);
            h.ok('its tooltip ends saying why, in the server\'s words', !!lone && lone.tip.endsWith('\n' + h.store.flows.get(7).problems.map((problem) => problem.text).join('\n')), lone && lone.tip);
            h.same('nothing chosen: no panel', state.side, '');
            h.same('the list', await listNames(h), ['Customer onboarding', 'Weekly report', 'Stock check']);
            h.ok('the palette is shown to whoever may edit', state.palette);
        }
    },

    {
        name: 'the zoom buttons and keys zoom about the middle; 0 fits everything in sight',
        run: async (h) => {
            await h.open();

            const fitted = await h.probe('view');
            const boxes = await h.probe('boxes');

            h.ok('fit: every box inside the canvas', boxes.every((box) => box.inside), boxes.filter((box) => !box.inside).map((box) => box.id));
            h.ok('fit: not larger than 125%', fitted.k <= 1.25 + 1e-9, fitted.k);

            const rect = await h.probe('rect', VIEWPORT);
            const middle = { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 };
            const before = await h.probe('canvasPoint', middle.x, middle.y);

            await h.click({ label: h.t('fl_zoom_in') });

            const zoomed = await h.probe('view');
            const after = await h.probe('canvasPoint', middle.x, middle.y);

            // The scale is read from the computed matrix, which keeps about six digits.
            h.near('Zoom in: 1.2 times', zoomed.k, Math.min(2, fitted.k * 1.2), 1e-5);
            h.ok('the middle stays where it was', (Math.abs(after.x - before.x) < 0.5) && (Math.abs(after.y - before.y) < 0.5), { before: before, after: after });
            h.same('the label says so', (await h.state()).zoom, Math.round(zoomed.k * 100) + '%');

            for (let i = 0; i < 12; i++) {
                await h.click({ label: h.t('fl_zoom_in') });
            }

            h.same('at most 200%', (await h.state()).zoom, '200%');

            for (let i = 0; i < 20; i++) {
                await h.click({ label: h.t('fl_zoom_out') });
            }

            h.same('at least 25%', (await h.state()).zoom, '25%');

            await pick(h, 'task_1');
            await h.key('+');
            h.near('+ zooms in', (await h.probe('view')).k, 0.3, 1e-6);
            await h.key('-');
            h.near('- zooms out', (await h.probe('view')).k, 0.25, 1e-6);

            // The chosen box's card lies over the canvas's right: Fit keeps
            // the boxes clear of it, and takes the whole canvas once it closes.
            await h.key('0');

            const card = await h.probe('rect', SIDE);
            const beside = await h.probe('boxes');

            h.ok('0 fits beside the open card', !!card && beside.every((box) => box.inside && (box.screen.right <= card.left)), { card: card, boxes: beside.map((box) => box.screen) });
            await h.key('Escape');
            await h.waitFor('Esc closes the card', (harness, side) => !harness.rect(side), 3000, SIDE);
            await h.key('0');

            const again = await h.probe('view');

            h.ok('0 fits again', (Math.abs(again.k - fitted.k) < 1e-6) && (Math.abs(again.x - fitted.x) < 0.5) && (Math.abs(again.y - fitted.y) < 0.5), { fitted: fitted, again: again });
            await h.click({ label: h.t('fl_zoom_in') });
            await h.click({ label: h.t('fl_fit') });

            const button = await h.probe('view');

            h.ok('Fit to the screen fits again', (Math.abs(button.k - fitted.k) < 1e-6) && (Math.abs(button.x - fitted.x) < 0.5), { fitted: fitted, button: button });
            await h.sleep(SAVE_DELAY + 300);
            h.same('the view is never saved', h.saves().length, 0);
        }
    },

    {
        name: 'Ctrl+wheel and a pinch zoom about the pointer; wheel, drag, Space+drag and the middle button pan',
        run: async (h) => {
            await h.open();

            const spot = await h.probe('empty');

            h.need('an empty place on the canvas', spot);

            const under = await h.probe('canvasPoint', spot.x, spot.y);
            const k0 = (await h.probe('view')).k;

            await h.wheel(spot, 0, -100, 'Control');

            const k1 = (await h.probe('view')).k;
            const kept = await h.probe('canvasPoint', spot.x, spot.y);

            h.near('Ctrl+wheel zooms in', k1, Math.min(2, k0 * Math.exp(0.2)), 1e-5);
            h.ok('the point under the pointer stays', (Math.abs(kept.x - under.x) < 0.5) && (Math.abs(kept.y - under.y) < 0.5), { under: under, kept: kept });

            const v1 = await h.probe('view');

            await h.wheel(spot, 30, 50);

            const v2 = await h.probe('view');

            h.same('the wheel pans', [Math.round(v2.x - v1.x), Math.round(v2.y - v1.y), v2.k], [-30, -50, v1.k]);

            const boxesBefore = (await h.probe('boxes')).map((box) => [box.id, box.x, box.y]);
            const empty = await h.probe('empty');

            await h.drag(empty, { x: empty.x + 120, y: empty.y + 60 });

            const v3 = await h.probe('view');

            h.same('dragging the empty canvas pans', [Math.round(v3.x - v2.x), Math.round(v3.y - v2.y)], [120, 60]);
            h.same('the boxes keep their places', (await h.probe('boxes')).map((box) => [box.id, box.x, box.y]), boxesBefore);

            // Space held over the canvas: dragging a box pans.
            await pick(h, 'task_1');

            const v4 = await h.probe('view');

            await h.drag(BOX('task_2'), { x: (await h.probe('point', BOX('task_2'))).x - 80, y: (await h.probe('point', BOX('task_2'))).y - 40 }, { hold: ' ' });

            const v5 = await h.probe('view');

            h.same('Space+drag on a box pans', [Math.round(v5.x - v4.x), Math.round(v5.y - v4.y)], [-80, -40]);
            h.same('the box stays', [(await h.probe('box', 'task_2')).x, (await h.probe('box', 'task_2')).y], [320, 176]);

            // Esc lets the box go: the card closes and end_1 is in reach.
            await h.key('Escape');
            await h.drag(BOX('end_1'), { x: (await h.probe('point', BOX('end_1'))).x + 40, y: (await h.probe('point', BOX('end_1'))).y + 24 }, { button: 'middle' });

            const v6 = await h.probe('view');

            h.same('the middle button pans', [Math.round(v6.x - v5.x), Math.round(v6.y - v5.y)], [40, 24]);
            h.same('end_1 stays', [(await h.probe('box', 'end_1')).x, (await h.probe('box', 'end_1')).y], [640, 0]);

            // The measures and the gesture share one layout: touch emulation
            // resizes the panel's tap targets, which moves the canvas.
            await h.touchScreen(true);

            const centre = await h.probe('empty');
            const before = await h.probe('canvasPoint', centre.x, centre.y);

            await h.pinch(centre, 100, 150);

            const v7 = await h.probe('view');
            const after = await h.probe('canvasPoint', centre.x, centre.y);

            await h.touchScreen(false);

            h.near('a pinch zooms by the fingers\' spread', v7.k, Math.min(2, v6.k * 1.5), 0.02);
            h.ok('the point between the fingers stays', (Math.abs(after.x - before.x) < 2) && (Math.abs(after.y - before.y) < 2), { before: before, after: after });
            await h.sleep(SAVE_DELAY + 300);
            h.same('panning and zooming save nothing', h.saves().length, 0);
        }
    },

    // ── Selecting, moving, saving ──────────────────────────────────────

    {
        name: 'a click selects a box; the arrow keys move it on the grid; the draft is saved 1.5 s after the last change',
        run: async (h) => {
            await h.open();
            await pick(h, 'task_1');

            let state = await h.state();

            h.same('its settings in the side panel', state.side, h.t('fl_kind_task'));
            h.same('the title field holds its title', await h.page((harness, label) => harness.find({ labelled: label, within: '#wsf-side' }).value, h.t('fl_title')), 'Call the customer');

            await h.key('ArrowRight');
            await h.key('ArrowRight');
            await h.key('ArrowDown', 'Shift');

            const typed = Date.now();
            const moved = await h.probe('box', 'task_1');

            h.same('16 units a key, 64 with Shift', [moved.x, moved.y], [352, 64]);

            const edges = await h.probe('edges');

            h.ok('the arrow into it follows', (Math.abs(edges[0].to.x - moved.screen.left) <= 2) && (Math.abs(edges[0].to.y - (moved.screen.top + moved.screen.bottom) / 2) <= 2), edges[0].to);
            h.ok('the arrow out of it follows', (Math.abs(edges[1].from.x - moved.screen.right) <= 2), edges[1].from);
            h.same('still the box that has the focus', (await focus(h)).node, 'task_1');
            await h.sleep(900);
            h.same('nothing saved while changes come', h.saves().length, 0);
            h.same('the save state says so', (await h.state()).save, h.t('fl_unsaved'));

            const first = await saveNumber(h, 1);

            h.ok('saved 1.5 s after the last change', (first.at - typed >= SAVE_DELAY - 100) && (first.at - typed <= SAVE_DELAY + 900), (first.at - typed) + ' ms');
            h.same('the save names the draft it was made on', first.data.draft_rev, 3);
            h.same('with the flow, its name and home', [first.data.flow_id, first.data.name, first.data.channel_id], [7, 'Customer onboarding', 0]);
            h.same('the box at its new place', [nodeIn(first.data.graph, 'task_1').x, nodeIn(first.data.graph, 'task_1').y], [352, 64]);
            h.same('nothing else moved', first.data.graph.nodes.filter((node) => node.id !== 'task_1').map((node) => [node.id, node.x, node.y]), [['manual_1', 0, 0], ['end_1', 640, 0], ['task_2', 320, 176]]);
            h.ok('not as a keepalive request', !first.keepalive);
            state = await h.state();
            h.same('saved', state.save, h.t('fl_saved'));

            await h.key('ArrowLeft');

            const second = await saveNumber(h, 2);

            h.same('the next save names the draft_rev the last one was answered with', second.data.draft_rev, 4);
            h.same('one save per pause', h.saves().length, 2);
        }
    },

    {
        name: 'Tab moves from box to box in the order of the arrows, and a box that takes the focus is selected',
        run: async (h) => {
            await h.open();
            await pick(h, 'task_1');
            await h.key('Tab', 'Shift');

            const order = [];

            for (let i = 0; i < 4; i++) {
                const focused = await focus(h);
                const state = await h.state();

                order.push(focused.node);
                h.same('the box with the focus is selected (' + focused.node + ')', state.selected && state.selected.id, focused.node);

                if (i < 3) {
                    await h.key('Tab');
                }
            }

            h.same('start, task, end, then the box no arrow reaches', order, ['manual_1', 'task_1', 'end_1', 'task_2']);
            await h.key('Escape');

            const state = await h.state();

            h.same('Esc lets the selection go', state.selected, null);
            h.same('the canvas keeps the focus', (await focus(h)).role, 'application');
        }
    },

    {
        name: 'dragging a box moves it on the grid and its arrows follow; Esc while dragging puts it back',
        run: async (h) => {
            await h.open();

            const k = (await h.probe('view')).k;
            const start = await h.probe('point', BOX('task_1'));

            await h.drag(BOX('task_1'), { x: start.x + 50, y: start.y + 37 });

            const moved = await h.probe('box', 'task_1');
            const expected = [snap(320 + 50 / k), snap(0 + 37 / k)];

            h.same('snapped to the 16-unit grid', [moved.x, moved.y], expected);
            h.ok('selected by the drag', moved.current);

            const edges = await h.probe('edges');

            h.ok('the arrows follow', (Math.abs(edges[0].to.x - moved.screen.left) <= 2) && (Math.abs(edges[1].from.x - moved.screen.right) <= 2), edges);

            const save = await saveNumber(h, 1);

            h.same('saved where it was dropped', [nodeIn(save.data.graph, 'task_1').x, nodeIn(save.data.graph, 'task_1').y], expected);

            const there = await h.probe('point', BOX('task_2'));

            await h.drag(BOX('task_2'), { x: there.x + 90, y: there.y + 60 }, { cancel: 'Escape' });

            h.same('Esc puts it back', [(await h.probe('box', 'task_2')).x, (await h.probe('box', 'task_2')).y], [320, 176]);
            h.same('and lets the selection go', (await h.state()).selected, null);
            await h.sleep(SAVE_DELAY + 400);
            h.same('nothing more to save', h.saves().length, 1);
        }
    },

    // ── Connecting and removing ────────────────────────────────────────

    {
        name: 'dragging from a box\'s port to another box draws an arrow on its first outcome; the server\'s problems follow',
        run: async (h) => {
            await h.open();
            await h.drag(PORT('task_1', 'out'), BOX('task_2'));

            const edges = await h.probe('edges');

            h.same('a third arrow', edges.length, 3);
            h.ok('from the port to the box', (Math.abs(edges[2].to.x - (await h.probe('box', 'task_2')).screen.left) <= 2), edges[2]);
            h.same('the box it leaves stays selected', (await h.state()).selected, { type: 'node', id: 'task_1' });
            await h.eventually('told to screen readers', (harness, text) => harness.live().indexOf(text) !== -1, 2000, h.t('fl_connected', 'Call the customer', 'Send the welcome pack'));

            const save = await saveNumber(h, 1);

            h.same('saved on the task\'s first outcome', arrows(save.data.graph), ['manual_1>task_1:next', 'task_1>end_1:done', 'task_1>task_2:done']);
            h.same('the server\'s answer clears the problem', (await h.state()).problems.text, h.t('fl_no_problems'));
            h.ok('and its outline', !(await h.probe('box', 'task_2')).bad);

            await h.drag(PORT('task_1', 'out'), BOX('end_1'));
            h.same('no second arrow on the same outcome', (await h.probe('edges')).length, 3);
            h.same('the box it leaves is selected', (await h.state()).selected, { type: 'node', id: 'task_1' });
            await h.drag(PORT('task_2', 'out'), BOX('task_2'));
            h.same('no arrow into itself', (await h.probe('edges')).length, 3);
            await h.sleep(SAVE_DELAY + 400);
            h.same('nothing more to save', h.saves().length, 1);
        }
    },

    {
        name: 'C asks which box to connect to: the list has the focus, Add draws the arrow, Cancel none; the box keeps the focus',
        run: async (h) => {
            await h.open();
            await pick(h, 'task_1');
            await h.key('c');

            const dialog = await h.waitFor('the question opens', (harness) => harness.dialog(), 4000);

            h.same('it asks about the box', dialog.text, h.t('fl_connect_title', 'Call the customer'));
            h.same('only the boxes an arrow may go to', dialog.options.map((option) => option.value), ['task_2']);
            h.same('named by kind and title', dialog.options[0].text, h.t('fl_kind_task') + ': Send the welcome pack');
            await h.waitFor('the list takes the focus', (harness) => harness.focused() && (harness.focused().tag === 'select') && harness.focused().dialog, 3000);
            await h.answer(h.t('fl_connect_add'));
            h.same('the arrow drawn', (await h.probe('edges')).length, 3);
            await h.eventually('the box has the focus again', (harness) => harness.focused() && (harness.focused().node === 'task_1') && (harness.focused().role === 'group'), 2000);
            await pick(h, 'task_1');
            await h.key('c');
            await h.waitFor('none left to connect to: a toast says so', (harness, text) => harness.toasts.some((toast) => toast.text === text), 3000, h.t('fl_connect_none'));
            h.same('no question then', await h.dialog(), null);

            await h.key('Tab', 'Shift');
            h.same('the start box', (await focus(h)).node, 'manual_1');
            await h.key('c');

            const second = await h.waitFor('the question opens', (harness) => harness.dialog(), 4000);

            h.same('the start may lead to the end and the second task', second.options.map((option) => option.value).sort(), ['end_1', 'task_2']);
            await h.answer(h.t('cancel'));
            h.same('Cancel draws nothing', (await h.probe('edges')).length, 3);
            await h.eventually('the start box has the focus again', (harness) => harness.focused() && (harness.focused().node === 'manual_1'), 2000);

            const save = await saveNumber(h, 1);

            h.same('one arrow saved', arrows(save.data.graph), ['manual_1>task_1:next', 'task_1>end_1:done', 'task_1>task_2:done']);
        }
    },

    {
        name: 'the side panel lists a box\'s arrows: Connect to... adds one, the cross takes one away, and its control keeps the focus',
        run: async (h) => {
            await h.open();
            await pick(h, 'task_1');
            await h.click({ css: '#wsf-side-tab-links' });

            const connect = SIDE + ' select.wsf-connect';

            h.same('Connect to... offers the boxes an arrow may go to', await h.page((harness, css) => Array.prototype.map.call(document.querySelector(css).options, (option) => option.value), connect), ['', 'task_2']);
            h.need('task_2 chosen', await h.probe('pick', connect, 'task_2'));
            await h.click({ text: h.t('fl_side_add_arrow'), within: SIDE });
            await h.waitFor('the arrow drawn', (harness) => harness.edges().length === 3, 3000);
            await h.waitFor('the list has the focus again', (harness) => harness.focused() && (harness.focused().refocus === 'connect-task_1'), 3000);
            h.same('the side panel lists both arrows', await h.page(() => Array.prototype.map.call(document.querySelectorAll('#wsf-side .wsf-link-row:has(.wsf-link-on, .pg-icon-button) .wsf-link-go [data-name-of]'), (node) => node.getAttribute('data-name-of'))), ['end_1', 'task_2']);
            await h.click({ label: h.t('fl_remove_arrow_to', h.t('fl_kind_end')), within: SIDE });
            await h.waitFor('the arrow to the end goes', (harness) => harness.edges().length === 2, 3000);
            await h.waitFor('Connect to... has the focus', (harness) => harness.focused() && (harness.focused().refocus === 'connect-task_1'), 3000);

            const save = await saveNumber(h, 1);

            h.same('saved', arrows(save.data.graph), ['manual_1>task_1:next', 'task_1>task_2:done']);
            h.same('one save for both', h.saves().length, 1);
        }
    },

    {
        name: 'the chosen box\'s panel: its head, the tabs and their keys, the foot line, Duplicate, Close and Esc give the focus back, F6 goes round the areas',
        run: async (h) => {
            await h.open();
            await pick(h, 'task_1');

            const head = await h.page(() => {
                const side = document.querySelector('#wsf-side');

                return [side.querySelector('.wsf-side-kind').textContent, side.querySelector('.wsf-side-name').textContent, Array.prototype.map.call(side.querySelectorAll('[role="tab"]'), (tab) => tab.id.replace('wsf-side-tab-', '') + ':' + tab.getAttribute('aria-selected')), side.querySelector('#wsf-side-tab-links .pg-seg-count').textContent];
            });

            h.same('the kind, the name, three tabs with Settings open, the arrows counted', head, [h.t('fl_kind_task'), 'Call the customer', ['settings:true', 'links:false', 'try:false'], '2']);
            await h.click({ css: '#wsf-side-tab-settings' });
            await h.key('ArrowRight');
            h.ok('Right shows Connections, the tab keeps the focus', await h.page(() => (document.activeElement.id === 'wsf-side-tab-links') && (document.activeElement.getAttribute('aria-selected') === 'true') && !!document.querySelector('#wsf-side .wsf-link-row')));
            await h.key('End');
            h.ok('End shows Try', await h.page(() => document.activeElement.id === 'wsf-side-tab-try'));
            await h.key('Home');
            h.same('the foot line names the box before and the one after', await h.page(() => Array.prototype.map.call(document.querySelectorAll('#wsf-side .wsf-side-foot [data-name-of]'), (node) => node.getAttribute('data-name-of'))), ['manual_1', 'end_1']);
            await h.click({ css: '#wsf-side-tab-links' });
            await h.click({ css: '#wsf-side .wsf-side-foot-after' });
            await h.waitFor('end_1 is selected', (harness) => harness.state().selected && (harness.state().selected.id === 'end_1'), 3000);
            h.ok('the box chosen is brought out from under the card', await h.page(() => document.querySelector('#ws-root [data-node="end_1"]').getBoundingClientRect().right <= document.querySelector('#wsf-side').getBoundingClientRect().left));
            h.ok('the next box opens on the tab last chosen', await h.page(() => document.querySelector('#wsf-side-tab-links').getAttribute('aria-selected') === 'true'));
            await pick(h, 'task_1');
            await h.click({ css: '#wsf-side [data-refocus="side-more"]' });
            await h.click({ text: h.t('fl_duplicate'), within: SIDE });
            await h.waitFor('a copy, chosen', (harness) => harness.state().selected && (harness.state().selected.id === 'task_3'), 3000);

            const save = await saveNumber(h, 1);
            const copy = nodeIn(save.data.graph, 'task_3');

            h.same('the copy keeps the title and settings, no arrow', [copy && copy.config.title, arrows(save.data.graph).filter((arrow) => arrow.indexOf('task_3') !== -1)], ['Call the customer', []]);
            await h.click({ css: '#wsf-side-tab-settings' });
            await h.key('Escape');
            h.ok('Esc in the panel: the focus on the box, still chosen', await h.page(() => (document.activeElement.getAttribute('data-node') === 'task_3') && !!document.querySelector('#wsf-side .wsf-side-head')));
            await h.key('F6');
            h.ok('F6 from the canvas: the right panel', await h.page(() => document.querySelector('#wsf-side').contains(document.activeElement)));
            await h.key('F6');
            h.ok('F6 again: the bar', await h.page(() => document.querySelector('#ws-root .wsf-bar').contains(document.activeElement)));
            await h.key('F6', 'Shift');
            h.ok('Shift+F6: back to the right panel', await h.page(() => document.querySelector('#wsf-side').contains(document.activeElement)));
            await h.click({ css: '#wsf-side .wsf-side-close' });
            h.ok('Close: the card closed, the focus on the box', await h.page(() => (document.activeElement.getAttribute('data-node') === 'task_3') && (getComputedStyle(document.querySelector('#wsf-side')).display === 'none')));
            h.same('nothing chosen', (await h.state()).selected, null);
        }
    },

    {
        name: 'on a phone a box chosen on the canvas opens its panel as a sheet from the bottom, a tap on the scrim closes it; Add a box opens the left panel as a page',
        width: 390,
        run: async (h) => {
            await h.open();
            await h.click({ text: h.t('fl_canvas'), within: BAR });
            await h.page(() => document.querySelector('#ws-root [data-node="task_1"]').focus());
            await h.waitFor('task_1 chosen', (harness) => harness.state().selected && (harness.state().selected.id === 'task_1'), 3000);

            const sheet = await h.page(() => {
                const side = document.querySelector('#wsf-side').getBoundingClientRect();

                return [getComputedStyle(document.querySelector('#wsf-side')).position, Math.round(side.bottom) === window.innerHeight, side.height <= window.innerHeight * 0.85 + 1, getComputedStyle(document.querySelector('#ws-root .wsf-scrim')).display];
            });

            h.same('a fixed sheet at the bottom, at most 85 % high, over the scrim', sheet, ['fixed', true, true, 'block']);
            await h.page(() => document.querySelector('#ws-root .wsf-scrim').click());
            h.same('the scrim closes it: nothing chosen', (await h.state()).selected, null);
            await h.click({ css: '#ws-root .wsf-add-box' });

            const page = await h.page(() => {
                const palette = document.querySelector('#ws-root .wsf-palette').getBoundingClientRect();

                return [getComputedStyle(document.querySelector('#ws-root .wsf-palette')).position, Math.round(palette.height) === window.innerHeight, Math.round(palette.width) === window.innerWidth, document.activeElement.classList.contains('wsf-palette-search')];
            });

            h.same('Add a box opens the left panel as a page of the full height, the search focused', page, ['fixed', true, true, true]);
            await h.click({ css: '#ws-root [data-refocus="palette-add-task"]' });
            await h.waitFor('the box added and chosen', (harness) => harness.state().selected && (harness.state().selected.id === 'task_3'), 3000);
            h.ok('the page closes, the box opens as a sheet', await h.page(() => (getComputedStyle(document.querySelector('#ws-root .wsf-palette')).display === 'none') && (getComputedStyle(document.querySelector('#wsf-side')).position === 'fixed')));
            await h.page(() => document.querySelector('#ws-root .wsf-scrim').click());
            await h.click({ text: h.t('fl_view_list'), within: BAR });
            h.ok('List: one Add a box button, not a row of every kind', await h.page(() => (document.querySelector('#ws-root .wsf-add-box').offsetParent !== null) && !document.querySelector('#ws-root .wsf-outline [data-refocus^="outline-add-"]').offsetParent));
            h.ok('nothing scrolls sideways', await h.page(() => document.documentElement.scrollWidth <= window.innerWidth));
        }
    },

    {
        name: 'an arrow\'s outcome is chosen in the side panel; an arrow taken on a cancelled task says so on itself',
        run: async (h) => {
            await h.open();
            await h.click(ARROW(1));
            h.same('the arrow selected', (await h.state()).selected, { type: 'edge', id: 1 });

            const outcome = { labelled: h.t('fl_on'), within: SIDE };

            h.same('a task\'s arrow may leave on its outcomes or always', await h.page((harness, spec) => Array.prototype.map.call(harness.find(spec).options, (option) => option.value), outcome), ['done', 'cancelled', 'timeout', 'always']);
            h.need('cancelled chosen', await h.probe('pick', outcome, 'cancelled'));
            await h.waitFor('the arrow says so', (harness, text) => harness.edges()[1] && (harness.edges()[1].label === text), 3000, h.t('fl_on_cancelled'));
            h.same('an arrow on done says nothing', (await h.probe('edges'))[0].label, '');
            await h.eventually('the outcome list keeps the focus', (harness) => harness.focused() && (harness.focused().refocus === 'on-task_1-end_1'), 2000);

            const save = await saveNumber(h, 1);

            h.same('saved on its outcome', arrows(save.data.graph), ['manual_1>task_1:next', 'task_1>end_1:cancelled']);
        }
    },

    {
        name: 'Delete removes the box selected with its arrows, or the arrow selected; the canvas keeps the focus',
        run: async (h) => {
            await h.open();
            await h.click(ARROW(1));

            let state = await h.state();

            h.same('a click on an arrow selects it', state.selected, { type: 'edge', id: 1 });
            h.same('its settings in the side panel', state.side, h.t('fl_arrow'));
            h.same('the canvas has the focus', (await focus(h)).role, 'application');
            await h.key('Delete');
            h.same('the arrow goes', (await h.probe('edges')).length, 1);
            await h.eventually('told', (harness, text) => harness.live().indexOf(text) !== -1, 2000, h.t('fl_removed', h.t('fl_arrow')));

            await pick(h, 'task_1');
            await h.key('Delete');
            state = await h.state();
            h.same('the box goes', (await h.probe('boxes')).map((box) => box.id), ['manual_1', 'end_1', 'task_2']);
            h.same('with its arrows', (await h.probe('edges')).length, 0);
            h.same('nothing selected', state.selected, null);
            h.same('the canvas has the focus', (await focus(h)).role, 'application');

            const save = await saveNumber(h, 1);

            h.same('saved without them', [save.data.graph.nodes.map((node) => node.id), arrows(save.data.graph)], [['manual_1', 'end_1', 'task_2'], []]);
        }
    },

    {
        name: 'Ctrl+Z undoes a change and Ctrl+Y does it again, each saved; the strip\'s buttons follow',
        run: async (h) => {
            await h.open();

            const undoDisabled = () => h.page((harness, label) => harness.find({ label: label, within: '#ws-root .wsf-strip' }).disabled, h.t('fl_undo'));

            h.ok('Undo and Redo are on the bottom strip, not the bar', !(await h.probe('find', { label: h.t('fl_undo'), within: BAR })));

            h.ok('nothing to undo yet', await undoDisabled());
            await pick(h, 'task_1');
            await h.key('ArrowRight');
            await h.key('ArrowRight');
            h.same('moved', (await h.probe('box', 'task_1')).x, 352);
            h.ok('Undo may be pressed', !(await undoDisabled()));
            await h.key('z', 'Control');
            h.same('Ctrl+Z: both moves made close together go back as one', (await h.probe('box', 'task_1')).x, 320);
            await h.eventually('told', (harness, text) => harness.live().indexOf(text) !== -1, 2000, h.t('fl_undone'));
            await h.key('y', 'Control');
            h.same('Ctrl+Y: done again', (await h.probe('box', 'task_1')).x, 352);

            await pick(h, 'task_2');
            await h.key('Delete');
            h.same('task_2 removed', (await h.probe('box', 'task_2')), null);
            await h.click({ label: h.t('fl_undo') });
            await h.waitFor('Undo brings it back', (harness) => !!harness.box('task_2'), 2000);
            h.same('where it was', [(await h.probe('box', 'task_2')).x, (await h.probe('box', 'task_2')).y], [320, 176]);

            const save = await saveNumber(h, 1);

            h.same('the last state is saved', [nodeIn(save.data.graph, 'task_1').x, !!nodeIn(save.data.graph, 'task_2')], [352, true]);
        }
    },

    {
        name: 'data threads: none at rest but a mark on the box reading values; the box in hand shows its threads, a value dragged onto a field is put in it; the strip button draws them all and is kept',
        fixture: 'threads',
        run: async (h) => {
            await h.open();

            const threads = () => h.page(() => Array.prototype.map.call(document.querySelectorAll('#ws-root .pgc-edges .wsf-thread:not(.wsf-thread-hit)'), (path) => [path.getAttribute('data-from'), path.getAttribute('data-to'), path.getAttribute('data-field')]));

            h.same('at rest no thread', await threads(), []);
            h.ok('the reading box carries the values mark', !!(await h.probe('find', { css: BOX('task_2') + ' .wsf-data-mark' })));

            await pick(h, 'end_1');
            h.same('a box chosen draws none of the threads that do not touch it', await threads(), []);
            await pick(h, 'task_1');
            h.same('chosen: its thread, from the task to the field reading it', await threads(), [['task_1', 'task_2', 'description']]);
            h.ok('the field shows as a chip under the box', !!(await h.probe('find', { css: BOX('task_2') + ' .wsf-data-field', text: h.t('fl_description') })));
            h.ok('the value as a dot under the box giving it', !!(await h.probe('find', { css: BOX('task_1') + ' .wsf-data-out' })));

            const ends = await h.page(() => {
                const path = document.querySelector('#ws-root .pgc-edges .wsf-thread:not(.wsf-thread-hit)');
                const matrix = path.getScreenCTM();
                const a = new DOMPoint(path.getPointAtLength(0).x, path.getPointAtLength(0).y).matrixTransform(matrix);
                const b = new DOMPoint(path.getPointAtLength(path.getTotalLength()).x, path.getPointAtLength(path.getTotalLength()).y).matrixTransform(matrix);
                const dot = document.querySelector('#ws-root .pgc-node[data-node="task_1"] .wsf-data-out .wsf-data-ring').getBoundingClientRect();
                const chip = document.querySelector('#ws-root .pgc-node[data-node="task_2"] .wsf-data-field').getBoundingClientRect();

                return { from: Math.hypot(a.x - (dot.left + dot.width / 2), a.y - dot.bottom), to: Math.hypot(b.x - (chip.left + chip.width / 2), b.y - chip.bottom) };
            });

            h.ok('it hangs from under the dot to under the chip', (ends.from < 3) && (ends.to < 3), ends);


            // Fitted, the first boxes are under the palette: the canvas is
            // moved clear of it first.
            const empty = await h.probe('empty');

            await h.drag(empty, { x: empty.x + 200, y: empty.y });
            await h.press(BOX('task_1') + ' .wsf-data-out .wsf-data-ring');
            await h.moveTo({ x: (await h.probe('point', BOX('task_1'))).x + 40, y: (await h.probe('point', BOX('task_1'))).y + 90 }, { steps: 4 });
            await h.waitFor('the fields that may take the value light up', (harness) => !!document.querySelector('#ws-root .wsf-data-target[data-bind="task_2 title"]'), 3000);
            h.same('only fields of the boxes after it, not one holding it already', await h.page(() => Array.prototype.map.call(document.querySelectorAll('#ws-root .wsf-data-target[data-bind]'), (chip) => chip.getAttribute('data-bind'))), ['task_2 title']);
            await h.moveTo('#ws-root .wsf-data-target[data-bind="task_2 title"]', { steps: 6 });
            await h.release();
            await h.waitFor('a second thread', (harness) => document.querySelectorAll('#ws-root .pgc-edges .wsf-thread:not(.wsf-thread-hit)').length === 2, 3000);

            const save = await saveNumber(h, 1);

            h.same('the value put at the end of the field', nodeIn(save.data.graph, 'task_2').config.title, 'Send the welcome pack {{node.task_1.task_id}}');
            h.same('the server finds nothing wrong with it', (await h.state()).problems.text, h.t('fl_no_problems'));

            await h.key('Escape');
            await h.moveTo(await h.probe('empty'), { steps: 4 });
            await h.waitFor('nothing in hand: no thread', (harness) => !document.querySelector('#ws-root .pgc-edges .wsf-thread:not(.wsf-thread-hit)'), 3000);
            await h.click({ label: h.t('fl_threads'), within: STRIP });
            h.same('pressed, every thread is drawn', (await threads()).length, 2);
            await h.open();
            h.same('still every one when the screen is opened again', (await threads()).length, 2);
            h.same('the toggle says so', await h.page((harness, label) => harness.find({ label: label, within: '#ws-root .wsf-strip' }).getAttribute('aria-pressed'), h.t('fl_threads')), 'true');
            h.ok('and the bar has no such toggle', !(await h.probe('find', { label: h.t('fl_threads'), within: BAR })));
        }
    },

    // ── The outline ────────────────────────────────────────────────────

    {
        name: 'the outline view lists the boxes in the order of their arrows with their settings, and connects and adds without the canvas',
        run: async (h) => {
            await h.open();
            await h.click({ text: h.t('fl_view_list'), within: BAR });

            let state = await h.state();

            h.ok('the outline in place of the canvas', state.outline && !state.canvas, state);
            h.same('List pressed, Canvas not', await h.page((harness, texts) => texts.map((text) => harness.find({ text: text, within: '#ws-root .wsf-bar .wsf-view' }).getAttribute('aria-pressed')), [h.t('fl_view_list'), h.t('fl_canvas')]), ['true', 'false']);
            await h.eventually('List keeps the focus', (harness) => harness.focused() && (harness.focused().refocus === 'view-list'), 2000);
            h.ok('no data threads toggle with the list: the strip is the canvas\'s', await h.page(() => document.querySelector('#ws-root .wsf-strip').offsetParent === null));
            h.same('the boxes in the order of their arrows', await h.page(() => Array.prototype.map.call(document.querySelectorAll('#ws-root .wsf-outline-item'), (item) => item.getAttribute('data-node'))), ['manual_1', 'task_1', 'end_1', 'task_2']);
            h.ok('each heading opens its settings, none open yet', await h.page(() => Array.prototype.every.call(document.querySelectorAll('#ws-root .wsf-outline-item'), (item) => !!item.querySelector('.wsf-outline-toggle[aria-expanded="false"]') && !item.querySelector('input, select'))));
            await h.click(OUTLINE + ' .wsf-outline-item[data-node="task_1"] .wsf-outline-toggle');
            await h.waitFor('task_1\'s settings open', (harness) => !!document.querySelector('#ws-root .wsf-outline-item[data-node="task_1"] select.wsf-connect'), 3000);
            h.same('only that box\'s settings', await h.page(() => Array.prototype.filter.call(document.querySelectorAll('#ws-root .wsf-outline-item'), (item) => !!item.querySelector('input, select')).map((item) => item.getAttribute('data-node'))), ['task_1']);

            const connect = OUTLINE + ' .wsf-outline-item[data-node="task_1"] select.wsf-connect';

            h.need('task_2 chosen', await h.probe('pick', connect, 'task_2'));
            await h.click({ text: h.t('fl_connect_add'), within: OUTLINE + ' .wsf-outline-item[data-node="task_1"]' });
            await h.waitFor('the arrow listed', (harness) => document.querySelectorAll('#ws-root .wsf-outline-item[data-node="task_1"] .wsf-link').length === 2, 3000);
            await h.click({ text: h.t('fl_add_task'), within: OUTLINE });
            await h.waitFor('the new task\'s title has the focus', (harness) => harness.focused() && (harness.focused().refocus === 'title-task_3'), 3000);
            await h.type('Book the training');
            h.ok('its heading follows the title', (await h.page(() => document.querySelector('#ws-root .wsf-outline-item[data-node="task_3"] .wsf-outline-title').textContent)).indexOf('Book the training') !== -1);

            const save = await saveNumber(h, 1);
            const added = nodeIn(save.data.graph, 'task_3');

            h.same('saved: the arrow and the task', [arrows(save.data.graph).indexOf('task_1>task_2:done') !== -1, added && added.config.title], [true, 'Book the training']);
            h.same('placed right of the last box', added && [added.x, added.y], [snap(640 + BOX_W + GRID * 5), 0]);

            await h.click({ text: h.t('fl_canvas'), within: BAR });
            state = await h.state();
            h.ok('the canvas again', state.canvas && !state.outline, state);
            h.same('drawn with the new box', (await h.probe('boxes')).map((box) => box.id).sort(), ['end_1', 'manual_1', 'task_1', 'task_2', 'task_3']);
            h.ok('and fitted', (await h.probe('boxes')).every((box) => box.inside));
        }
    },

    {
        name: 'on a phone the outline is the canvas and nothing scrolls sideways',
        width: 390,
        height: 844,
        touch: true,
        run: async (h) => {
            await h.open();

            const state = await h.state();

            h.ok('the outline shown, the canvas not', state.outline && !state.canvas, state);
            h.ok('no sideways scroll', await h.page(() => document.documentElement.scrollWidth <= window.innerWidth), await h.page(() => [document.documentElement.scrollWidth, window.innerWidth]));
            await openOther(h, 'Weekly report');
            await h.until('the flow opens', () => h.store.callsOf('ws_flow_get').length === 2, 3000);
            await h.settle();
            h.ok('the list closes again', await h.page(() => !document.querySelector('#ws-root .wsf-nothing')));
            h.same('the other flow', (await h.state()).name, 'Weekly report');
            h.ok('still no sideways scroll', await h.page(() => document.documentElement.scrollWidth <= window.innerWidth), await h.page(() => [document.documentElement.scrollWidth, window.innerWidth]));
        }
    },

    // ── Saving against the server ──────────────────────────────────────

    {
        name: 'a draft saved meanwhile elsewhere is not written over: the save is refused, the screen offers to load it again',
        run: async (h) => {
            await h.open();

            const flow = h.store.flows.get(7);
            const elsewhere = JSON.parse(JSON.stringify(flow.draft));

            nodeIn(elsewhere, 'task_1').config.title = 'Call the customer again';
            nodeIn(elsewhere, 'task_1').label = 'Call the customer again';
            await h.store.keep(flow, elsewhere);
            flow.draft_rev = 4;

            await pick(h, 'task_1');
            await h.key('ArrowRight');

            const refused = await saveNumber(h, 1);

            h.same('the save names the draft it was made on', refused.data.draft_rev, 3);

            const state = await h.state();

            h.ok('the screen says so', state.conflict.indexOf(h.t('fl_conflict')) !== -1, state.conflict);
            h.ok('with a way to load it again', state.conflict.indexOf(h.t('fl_reload')) !== -1, state.conflict);
            h.same('the save state', state.save, h.t('fl_unsaved'));
            h.ok('Publish waits', !state.publish || state.publish.disabled, state.publish);
            await h.key('ArrowRight');
            await h.sleep(SAVE_DELAY + 500);
            h.same('nothing is sent over the newer draft', h.saves().length, 1);

            await h.click({ text: h.t('fl_reload'), within: '#ws-root' });
            await h.until('read again', () => h.store.callsOf('ws_flow_get').length === 2, 3000);
            await h.settle();

            const again = await h.state();

            h.same('the newer draft drawn', (await h.probe('box', 'task_1')).title, 'Call the customer again');
            h.same('where it was there', (await h.probe('box', 'task_1')).x, 320);
            h.same('the warning goes', again.conflict, '');
            h.same('saved', again.save, h.t('fl_saved'));
            h.same('the name takes the focus', (await focus(h)).refocus, 'name');
        }
    },

    {
        name: 'a change made just before the tab is hidden or the page is left goes out as a keepalive save',
        run: async (h) => {
            await h.open();
            await pick(h, 'task_1');
            await h.key('ArrowRight');
            await h.hide();

            const hidden = await saveNumber(h, 1, 'saved as the tab is hidden', 1000);

            h.ok('as a keepalive request', hidden.keepalive);
            h.same('with the change', nodeIn(hidden.data.graph, 'task_1').x, 336);
            await h.hide(false);
            await h.key('ArrowRight');

            const dialogs = await h.leave();

            await h.until('saved as the page is left', () => h.saves().length >= 2, 2000);
            await h.sleep(300);
            h.same('one save as the page is left, not one each from beforeunload and pagehide', h.saves().length, 2);
            h.ok('as a keepalive request', h.saves()[1].keepalive);
            h.same('on the draft_rev the last save was answered with', h.saves()[1].data.draft_rev, 4);
            h.same('with the change', nodeIn(h.saves()[1].data.graph, 'task_1').x, 352);
            h.same('nobody is asked to stay', dialogs.map((dialog) => dialog.type), []);
        }
    },

    {
        name: 'a draft too large for a keepalive request: a hidden tab saves it as usual, leaving asks first',
        fixture: 'big',
        run: async (h) => {
            await h.open();
            h.ok('the draft is over 60 000 bytes', JSON.stringify(draft(h)).length > 60000, JSON.stringify(draft(h)).length);
            await pick(h, 'task_1');
            await h.key('ArrowRight');
            await h.hide();

            const hidden = await saveNumber(h, 1, 'saved as the tab is hidden', 1000);

            h.ok('not as a keepalive request', !hidden.keepalive);
            await h.hide(false);
            await h.key('ArrowRight');

            const dialogs = await h.leave();

            h.same('leaving asks first', dialogs.map((dialog) => dialog.type), ['beforeunload']);
            h.same('no keepalive save of it', h.saves().filter((save) => save.keepalive).length, 0);
        }
    },

    {
        name: 'Ctrl+S and leaving the window save at once; a failed save is said and tried again from its Retry',
        run: async (h) => {
            await h.open();
            await pick(h, 'task_1');
            await h.key('ArrowRight');

            const pressed = Date.now();

            await h.key('s', 'Control');

            const first = await saveNumber(h, 1, 'Ctrl+S saves', 800);

            h.ok('at once', first.at - pressed < 600, (first.at - pressed) + ' ms');
            await h.key('ArrowRight');
            await h.blur();
            await saveNumber(h, 2, 'the window losing the focus saves', 800);

            h.store.next('ws_flow_save', (request, store) => store.errorPage());
            await h.key('ArrowRight');
            await saveNumber(h, 3);

            let state = await h.state();

            h.same('the save state says it is not saved', state.save.indexOf(h.t('fl_unsaved')), 0);
            h.ok('with a Retry', !!(await h.probe('find', { text: h.t('fl_retry'), within: BAR })));
            await h.sleep(SAVE_DELAY + 500);
            h.same('not tried again on its own', h.saves().length, 3);
            await h.click({ text: h.t('fl_retry'), within: BAR });

            const retried = await saveNumber(h, 4, 'Retry saves', 1000);

            state = await h.state();
            h.same('saved', state.save, h.t('fl_saved'));
            h.same('the change it carried', nodeIn(retried.data.graph, 'task_1').x, 368);
        }
    },

    {
        name: 'going back to the list for another flow saves the change on its way first',
        run: async (h) => {
            await h.open();
            await pick(h, 'task_1');
            await h.key('ArrowRight');
            await openOther(h, 'Weekly report');
            await h.until('the other flow asked', () => h.store.callsOf('ws_flow_get').length === 2, 3000);
            await h.settle();

            const order = h.store.calls.map((call) => call.action + ((call.data.flow_id !== undefined) ? ' ' + call.data.flow_id : '')).filter((call) => /^ws_flow_(save|get)/.test(call));

            h.same('the save of flow 7, then flow 8', order, ['ws_flow_get 7', 'ws_flow_save 7', 'ws_flow_get 8']);
            h.same('the other flow shown', (await h.state()).name, 'Weekly report');
            h.same('the moved box saved', nodeIn(draft(h, 7), 'task_1').x, 336);
        }
    },

    {
        name: 'back on the list, a flow\'s row keeps how it starts and its home channel, the search finds it by that channel, and a name or home changed on its canvas shows',
        run: async (h) => {
            const row = (name) => h.page((harness, text) => {
                const open = Array.prototype.filter.call(document.querySelectorAll('#ws-root .wsf-flow-row .wsf-flow-open'), (node) => node.textContent === text)[0];

                return open ? Array.prototype.map.call(open.closest('tr').querySelectorAll('.wsf-flow-start, td:last-child'), (cell) => cell.textContent) : null;
            }, name);
            const back = async () => {
                await h.click('#ws-view-back');
                await h.waitFor('the flow list shown', () => !!document.querySelector('#ws-root .wsf-nothing'), 3000);
                await h.settle();
            };
            const search = async (text) => {
                await h.click({ css: '#ws-root .wsf-flows-search' });
                await h.key('a', 'Control');
                await h.key('Backspace');
                await h.type(text);
                await h.settle();
            };

            await h.openList();
            h.same('the list says how it starts and names its home', await row('Weekly report'), ['By hand', '#general']);
            await h.click({ css: '#ws-root .wsf-flow-row .wsf-flow-open', text: 'Weekly report' });
            await h.waitFor('the flow draws', (harness) => harness.settled() && !document.querySelector('#ws-root .wsf-nothing'), 3000);
            await h.settle();
            await back();
            h.same('back from its canvas, the row still says both', await row('Weekly report'), ['By hand', '#general']);
            await search('general');
            h.same('the search finds it by its home channel', await listNames(h), ['Weekly report']);

            await h.click({ css: '#ws-root .wsf-flow-row .wsf-flow-open', text: 'Weekly report' });
            await h.waitFor('the flow draws', (harness) => harness.settled() && !document.querySelector('#ws-root .wsf-nothing'), 3000);
            await h.settle();
            await h.click({ css: BAR + ' .wsf-name' });
            await h.key('a', 'Control');
            await h.type('Weekly summary');
            await h.click({ css: BAR + ' .wsf-name-more' });
            await h.page((harness, text) => {
                const home = harness.find({ labelled: text, within: '#wsf-pop-flow' });

                home.value = '11';
                home.dispatchEvent(new Event('change', { bubbles: true }));
            }, h.t('fl_home'));
            await back();
            h.same('the home changed is saved on the way', [h.store.flows.get(8).name, h.store.flows.get(8).channel_id], ['Weekly summary', 11]);
            await search('sales');
            h.same('the row has the new name and home, found by it', [await listNames(h), await row('Weekly summary')], [['Weekly summary', 'Stock check'], ['By hand', '#sales']]);
        }
    },

    // ── What the flows screen adds ─────────────────────────────────────

    {
        name: 'the palette adds a box, selected, where there is room; dragged from the palette it lands where it is dropped',
        run: async (h) => {
            await h.open();
            await h.click({ css: RAIL_OPEN });
            h.same('one start: one row naming it, no start kind to add', await h.page(() => {
                const panel = document.querySelector('#ws-root .wsf-palette');
                const current = panel.querySelector('.wsf-palette-current');

                return [!!current && current.textContent, panel.querySelectorAll('[data-refocus^="palette-add-"]').length > 0, !!panel.querySelector('[data-refocus="palette-add-manual"], [data-refocus="palette-add-schedule"]')];
            }), [h.t('fl_kind_manual') + h.t('fl_start_change'), true, false]);
            h.same('Message and People open, Logic, Records and tables, System and Values folded with their counts', await h.page(() => Array.prototype.map.call(document.querySelectorAll('#ws-root .wsf-palette-head'), (head) => head.getAttribute('aria-expanded') + (head.querySelector('.wsf-palette-count') ? '#' : ''))), ['true', 'true', 'false#', 'false#', 'false#', 'false#']);
            h.ok('every box row is 32 px high', await h.page(() => Array.prototype.every.call(document.querySelectorAll('#ws-root .wsf-palette-groups .wsf-palette-item'), (row) => Math.round(row.getBoundingClientRect().height) === 32)));
            await h.click({ css: '#ws-root [data-refocus="palette-group-logic"]' });
            h.ok('a folded group opens, its heading keeps the focus', await h.page(() => (document.activeElement.getAttribute('data-refocus') === 'palette-group-logic') && (document.activeElement.getAttribute('aria-expanded') === 'true') && !!document.querySelector('#ws-root [data-refocus="palette-add-condition"]')));
            h.ok('the palette is laid out start, steps, end, then the value boxes', JSON.stringify(await h.page(() => Array.prototype.map.call(document.querySelectorAll('#ws-root .wsf-palette-stage'), (stage) => stage.className.replace(/.*wsf-stage-/, '')))) === JSON.stringify(['first', 'steps', 'last', 'aside']));
            await h.click({ text: h.t('fl_add_task'), within: PALETTE });
            await h.waitFor('a new box, selected', (harness) => harness.state().selected && (harness.state().selected.id === 'task_3'), 3000);
            h.same('it has the focus', (await focus(h)).node, 'task_3');
            await h.eventually('told', (harness, text) => harness.live().indexOf(text) !== -1, 2000, h.t('fl_added', h.t('fl_kind_task')));

            const placed = await h.probe('box', 'task_3');

            h.ok('on the grid', (placed.x % GRID === 0) && (placed.y % GRID === 0), placed);
            h.ok('clear of the other boxes', (await h.probe('boxes')).filter((box) => box.id !== 'task_3').every((box) => (Math.abs(box.x - placed.x) >= GRID * 4) || (Math.abs(box.y - placed.y) >= GRID * 3)), placed);
            h.same('an untitled task shows as one', placed.title, h.t('fl_untitled_box'));
            await h.click({ labelled: h.t('fl_title'), within: SIDE });
            await h.type('Book the training');
            h.same('the box takes the title as it is typed', (await h.probe('box', 'task_3')).title, 'Book the training');

            // The card open first: the spot is found beside it.
            await h.click({ css: RAIL_OPEN });

            const spot = await h.probe('empty');
            const at = await h.probe('canvasPoint', spot.x, spot.y);

            await h.dropFrom({ text: h.t('fl_add_post'), within: PALETTE }, spot);
            await h.waitFor('the dropped box', (harness) => !!harness.box('post_1'), 3000);

            const dropped = await h.probe('box', 'post_1');

            h.same('centred where it was dropped, on the grid', [dropped.x, dropped.y], [snap(at.x - BOX_W / 2), snap(at.y - BOX_H / 2)]);

            const save = await saveNumber(h, 1);

            h.same('both saved', [nodeIn(save.data.graph, 'task_3') && nodeIn(save.data.graph, 'task_3').config.title, nodeIn(save.data.graph, 'post_1') && nodeIn(save.data.graph, 'post_1').kind], ['Book the training', 'post']);
            h.ok('the server finds what the post box lacks', (await h.state()).problems.text !== h.t('fl_no_problems'));
        }
    },

    {
        name: 'the Wait box\'s settings: a time of day, and until a date what a passed moment does; the choice is saved',
        fixture: 'wait',
        run: async (h) => {
            await h.open();
            await pick(h, 'delay_1');

            const fields = await h.page(() => Array.prototype.map.call(document.querySelectorAll('#wsf-side .pg-field-label'), (label) => label.textContent.trim()));

            h.ok('Time of day and If the moment has passed are offered', (fields.indexOf(h.t('fl_delay_time')) !== -1) && (fields.indexOf(h.t('fl_delay_passed')) !== -1), fields);
            h.ok('the box says when it ends', (await h.page(() => document.querySelector('#ws-root [data-node="delay_1"]').textContent)).indexOf(h.t('fl_delay_at_time', h.t('fl_delay_until_before', h.t('fl_delay_day'), '2026-12-01 18:30'), '09:00')) !== -1);
            await h.page((label) => {
                const select = Array.prototype.filter.call(document.querySelectorAll('#wsf-side select'), (node) => Array.prototype.some.call(node.options, (option) => option.value === 'end'))[0];

                select.value = 'end';
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });

            const save = await saveNumber(h, 1);

            await h.page(() => {
                const side = document.querySelector('#wsf-side .wsf-side-body') || document.querySelector('#wsf-side');

                side.scrollTop = side.scrollHeight;
                Array.prototype.forEach.call(document.querySelectorAll('#wsf-side *'), (node) => {
                    if (node.scrollHeight > node.clientHeight + 4) {
                        node.scrollTop = node.scrollHeight;
                    }
                });
            });
            h.same('End the run is kept with the time of day', [nodeIn(save.data.graph, 'delay_1').config.passed, nodeIn(save.data.graph, 'delay_1').config.time], ['end', '09:00']);
        }
    },

    {
        name: 'on a phone the Wait box\'s settings fit the sheet, nothing scrolls sideways',
        fixture: 'wait',
        width: 390,
        run: async (h) => {
            await h.open();
            await h.click({ text: h.t('fl_canvas'), within: BAR });
            await h.page(() => document.querySelector('#ws-root [data-node="delay_1"]').focus());
            await h.waitFor('delay_1 chosen', (harness) => harness.state().selected && (harness.state().selected.id === 'delay_1'), 3000);
            await h.page(() => {
                const field = Array.prototype.filter.call(document.querySelectorAll('#wsf-side select'), (node) => Array.prototype.some.call(node.options, (option) => option.value === 'end'))[0];

                field.scrollIntoView({ block: 'center' });
            });
            h.ok('the passed choice is in the sheet', await h.page(() => Array.prototype.some.call(document.querySelectorAll('#wsf-side select'), (node) => Array.prototype.some.call(node.options, (option) => option.value === 'end'))));
            h.ok('nothing scrolls sideways', await h.page(() => document.documentElement.scrollWidth <= window.innerWidth));
        }
    },

    {
        name: 'a box panel\'s fields: a long help behind its "?", Add value inside the field with Recipient and Always, the recipient\'s word a chip, the folded Sender showing who sends',
        fixture: 'mail',
        run: async (h) => {
            await h.open();
            await pick(h, 'email_1');

            const why = await h.page((harness, label) => {
                const head = Array.prototype.filter.call(document.querySelectorAll('#wsf-side .wsf-field-head'), (node) => node.querySelector('label').textContent.trim() === label)[0];
                const wrap = head && head.parentNode;

                const note = wrap && wrap.querySelector('.form-text');

                return wrap ? { ask: !!wrap.querySelector('.wsf-help-ask'), line: note ? note.textContent : '', lines: note ? Math.round(note.getBoundingClientRect().height / parseFloat(getComputedStyle(note).lineHeight)) : 0, shut: wrap.querySelector('.wsf-help-pop').classList.contains('d-none') } : null;
            }, h.t('fl_email_purpose'));

            h.ok('Why carries a "?", its window shut, at most one line of help under it', !!why && why.ask && why.shut && (why.lines <= 1) && (h.t('fl_email_purpose_help').indexOf(why.line) === 0), why);

            const lines = await h.page(() => Array.prototype.map.call(document.querySelectorAll('#wsf-side .form-text'), (note) => Math.round(note.getBoundingClientRect().height / parseFloat(getComputedStyle(note).lineHeight))));

            h.ok('no help under a field runs over one line', lines.every((count) => count <= 1), lines);
            await h.click({ css: '#wsf-side .wsf-help-ask' });
            h.ok('the "?" opens the whole help over the panel', await h.page((harness, text) => {
                const pop = document.querySelector('#wsf-side .wsf-help-pop');

                return !pop.classList.contains('d-none') && (pop.textContent === text) && (getComputedStyle(pop).position === 'absolute');
            }, h.t('fl_email_purpose_help')));
            await h.key('Escape');
            h.ok('Esc shuts it, the focus on its "?", the box still chosen', await h.page(() => document.querySelector('#wsf-side .wsf-help-pop').classList.contains('d-none') && document.activeElement.classList.contains('wsf-help-ask')));
            h.same('the panel stays open', (await h.state()).selected && (await h.state()).selected.id, 'email_1');

            const subject = await h.page(() => {
                const input = document.querySelector('#wsf-side .wsf-values');
                const wrap = input.closest('.mb-5');

                return { chips: Array.prototype.map.call(input.querySelectorAll('.wsf-chip'), (chip) => chip.getAttribute('data-token')), hint: !!wrap.querySelector('.form-text'), add: !!input.parentNode.querySelector('.wsf-values-add') };
            });

            h.same('the subject: its recipient word a chip, no hint under it, Add value inside', subject, { chips: ['^^name^^'], hint: false, add: true });
            await h.click({ css: '#wsf-side .wsf-values-add' });

            const list = await h.page(() => {
                const shown = document.querySelector('#wsf-side .wsf-values-list:not(.d-none)');

                return shown ? { first: shown.firstChild.textContent, groups: Array.prototype.map.call(shown.querySelectorAll('.wsf-values-group'), (head) => head.firstChild.textContent) } : null;
            });

            h.same('the list: what a value is, Recipient first, Always last', list, { first: h.t('fl_values_what'), groups: [h.t('fl_values_recipient'), h.t('fl_values_none'), h.t('fl_values_always')].filter((name) => name !== h.t('fl_values_none')) });
            await h.click({ text: 'First name', within: '#wsf-side .wsf-values-list' });

            const save = await saveNumber(h, 1);

            h.same('the word is kept as typed', nodeIn(save.data.graph, 'email_1').config.subject, 'Welcome, ^^name^^^^first_name^^');
            h.same('the folded Sender shows the site\'s name', await h.page(() => document.querySelector('#wsf-side .wsf-fold-shows').textContent), 'Organizasyonum');
        }
    },

    {
        name: 'Change on the start row makes the start another kind in place, its arrows kept, one undo step',
        run: async (h) => {
            await h.open();
            await h.click({ css: RAIL_OPEN });
            await h.click({ text: h.t('fl_start_change'), within: PALETTE });
            h.ok('Change unfolds the other start kinds, the focus kept on it', await h.page(() => (document.activeElement.getAttribute('data-refocus') === 'palette-change') && (document.activeElement.getAttribute('aria-expanded') === 'true') && !!document.querySelector('#ws-root [data-refocus="palette-swap-schedule"]') && !document.querySelector('#ws-root [data-refocus="palette-swap-manual"]')));
            await h.click({ css: '#ws-root [data-refocus="palette-swap-schedule"]' });
            await h.waitFor('the start is At a time', (harness, text) => document.querySelector('#ws-root .wsf-palette-current .wsf-palette-name').textContent === text, 3000, h.t('fl_kind_schedule'));

            const save = await saveNumber(h, 1);
            const start = nodeIn(save.data.graph, 'manual_1');

            h.same('same box, new kind, its settings the new kind\'s', [start && start.kind, start && start.x, start && start.y, start && start.config.repeat], ['schedule', 0, 0, 'none']);
            h.same('its arrow kept', arrows(save.data.graph).filter((arrow) => arrow.indexOf('manual_1>') === 0), ['manual_1>task_1:next']);
            h.same('the row names the new start', await h.page(() => document.querySelector('#ws-root .wsf-palette-current .wsf-palette-name').textContent), h.t('fl_kind_schedule'));
            await h.key('z', 'Control');
            await h.eventually('one undo brings the start by hand back', (harness, text) => document.querySelector('#ws-root .wsf-palette-current .wsf-palette-name').textContent === text, 3000, h.t('fl_kind_manual'));
        }
    },

    {
        name: 'the add rail floats over the canvas: + opens the list as a card beside it, a group\'s icon opens it at that group, Esc or a click on the canvas closes it',
        width: 1024,
        run: async (h) => {
            await h.open();

            const rail = await h.page(() => {
                const palette = document.querySelector('#ws-root .wsf-palette');
                const stage = document.querySelector('#ws-root .pgc-stage').getBoundingClientRect();
                const box = palette.querySelector('.wsf-palette-rail').getBoundingClientRect();

                return [Math.round(box.width), Math.round(box.left - stage.left), Math.round(box.top - stage.top), getComputedStyle(palette.querySelector('.wsf-palette-panel')).display, palette.querySelectorAll('.wsf-palette-rail-group').length, window.localStorage.getItem('pg_wsf_palette')];
            });

            h.same('a 48 px rail 14 px in from the canvas\'s top left, the list closed, six groups, nothing kept', rail, [48, 14, 14, 'none', 6, null]);
            h.ok('the canvas starts at the window\'s left edge of the editor', await h.page(() => Math.round(document.querySelector('#ws-root .pgc-stage').getBoundingClientRect().left) === Math.round(document.querySelector('#ws-root .wsf-app').getBoundingClientRect().left)));
            await h.click({ css: RAIL_OPEN });

            const over = await h.page(() => {
                const panel = document.querySelector('#ws-root .wsf-palette-panel');

                return [Math.round(panel.getBoundingClientRect().width), document.activeElement.classList.contains('wsf-palette-search'), document.querySelector('#ws-root .wsf-palette-rail-open').getAttribute('aria-expanded')];
            });

            h.same('+ opens the 264 px card, the search focused', over, [264, true, 'true']);
            await h.key('Escape');
            h.ok('Esc closes it, the focus back on +', await h.page(() => (getComputedStyle(document.querySelector('#ws-root .wsf-palette-panel')).display === 'none') && document.activeElement.classList.contains('wsf-palette-rail-open')));
            await h.click({ css: '#ws-root [data-refocus="palette-rail-logic"]' });
            h.ok('a group\'s icon opens the card at that group, unfolded and focused', await h.page(() => (getComputedStyle(document.querySelector('#ws-root .wsf-palette-panel')).display === 'flex') && (document.activeElement.getAttribute('data-refocus') === 'palette-group-logic') && (document.activeElement.getAttribute('aria-expanded') === 'true')));

            const empty = await h.probe('empty');

            await h.drag(empty, { x: empty.x + 1, y: empty.y });
            h.ok('a click on the canvas closes it', await h.page(() => getComputedStyle(document.querySelector('#ws-root .wsf-palette-panel')).display === 'none'));
            await h.click({ css: RAIL_OPEN });
            await h.click({ css: '#ws-root [data-refocus="palette-add-task"]' });
            await h.waitFor('the box added', (harness) => harness.state().selected && (harness.state().selected.id === 'task_3'), 3000);
            h.ok('a box added closes it', await h.page(() => getComputedStyle(document.querySelector('#ws-root .wsf-palette-panel')).display === 'none'));
            h.same('the chosen box\'s card is 320 px wide, 14 px in from the canvas\'s right edge', await h.page(() => {
                const side = document.querySelector('#wsf-side').getBoundingClientRect();
                const main = document.querySelector('#ws-root .wsf-main').getBoundingClientRect();

                return [Math.round(side.width), Math.round(main.right - side.right)];
            }), [320, 14]);
            h.ok('the box chosen is clear of the card', await h.page(() => document.querySelector('#ws-root [data-node="task_3"]').getBoundingClientRect().right <= document.querySelector('#wsf-side').getBoundingClientRect().left));
            await h.page(() => document.querySelector('#ws-root [data-node="task_3"]').focus());
            await h.key('F6', 'Shift');
            h.ok('Shift+F6 from the canvas passes over the closed card to the bar', await h.page(() => document.querySelector('#ws-root .wsf-bar').contains(document.activeElement)));
            h.ok('nothing scrolls sideways', await h.page(() => document.documentElement.scrollWidth <= window.innerWidth));
        }
    },

    {
        name: 'a box added where it goes: the "+" of an arrow opens the add list, the box cuts the arrow and the boxes after it move over in one undo step; an arrow\'s end dropped on the canvas opens it too',
        run: async (h) => {
            await h.open();
            h.same('a dashed "+" after the box with a free outcome only', await h.page(() => Array.prototype.map.call(document.querySelectorAll('#ws-root .wsf-out-plus'), (plus) => plus.getAttribute('aria-label'))), [h.t('fl_add_after', 'Send the welcome pack')]);
            await h.click(ARROW(1));
            h.ok('the arrow chosen shows its "+"', await h.page(() => !document.querySelector('#ws-root .wsf-edge-plus').classList.contains('d-none')));
            await h.click({ css: '#ws-root .wsf-edge-plus' });

            const list = await h.page(() => [
                !document.querySelector('#wsf-add-pop').classList.contains('d-none'),
                document.activeElement.classList.contains('wsf-add-search'),
                Array.prototype.map.call(document.querySelectorAll('#wsf-add-pop .wsf-add-item'), (row) => row.getAttribute('data-add-kind')),
                document.querySelectorAll('#wsf-add-pop .wsf-add-chip').length > 0,
                Math.round(document.querySelector('#wsf-add-pop').getBoundingClientRect().width)
            ]);

            h.same('a 280 px list, its search focused, after a task: Wait, Condition, an e-mail, then the groups', list, [true, true, ['delay', 'condition', 'email'], true, 280]);
            await h.click({ css: '#wsf-add-pop [data-add-kind="delay"]' });
            await h.waitFor('the new box, selected', (harness) => harness.state().selected && (harness.state().selected.id === 'delay_1'), 3000);
            h.same('the arrow cut in two, the end moved one column right', [(await h.probe('box', 'delay_1')).x, (await h.probe('box', 'end_1')).x, (await h.probe('box', 'task_2')).x], [624, 928, 320]);
            h.ok('the list closed', await h.page(() => document.querySelector('#wsf-add-pop').classList.contains('d-none')));

            let save = await saveNumber(h, 1);

            h.same('saved cut', arrows(save.data.graph), ['manual_1>task_1:next', 'task_1>delay_1:done', 'delay_1>end_1:done']);
            await h.key('z', 'Control');
            h.same('one undo takes it all back', [(await h.probe('boxes')).length, (await h.probe('edges')).length, (await h.probe('box', 'end_1')).x], [4, 2, 640]);

            const empty = await h.probe('empty');

            await h.drag(PORT('task_2', 'out'), empty);
            h.ok('an arrow\'s end let go on the canvas opens the list', await h.page(() => !document.querySelector('#wsf-add-pop').classList.contains('d-none') && document.activeElement.classList.contains('wsf-add-search')));
            await h.type(h.t('fl_kind_condition').slice(0, 4));
            await h.key('Enter');
            await h.waitFor('the box joined', (harness) => harness.state().selected && (harness.state().selected.id === 'condition_1'), 3000);
            save = await saveNumber(h, 2);
            h.ok('joined on the free outcome', arrows(save.data.graph).indexOf('task_2>condition_1:done') !== -1, arrows(save.data.graph));
            await h.key('a');
            h.ok('A opens the list after the box chosen', await h.page(() => !document.querySelector('#wsf-add-pop').classList.contains('d-none')));
            await h.key('Escape');
            h.ok('Esc closes it, the box keeps the focus', await h.page(() => document.querySelector('#wsf-add-pop').classList.contains('d-none') && (document.activeElement.getAttribute('data-node') === 'condition_1')));
            await h.key('/');
            h.ok('/ reaches the search of the boxes', await h.page(() => document.activeElement.classList.contains('wsf-palette-search')));
            await h.key('Escape');
            await h.moveTo({ css: ARROW(0) });
            await h.eventually('an arrow pointed at a moment shows its "+"', (harness) => !document.querySelector('#ws-root .wsf-edge-plus').classList.contains('d-none'), 2000);
            await h.click({ css: '#ws-root .wsf-edge-plus' });
            h.same('after the start: Wait, Condition, an e-mail', await h.page(() => Array.prototype.map.call(document.querySelectorAll('#wsf-add-pop .wsf-add-item'), (row) => row.getAttribute('data-add-kind'))), ['delay', 'condition', 'email']);
            await h.click({ css: '#wsf-add-pop [data-add-group="message"]' });
            h.ok('a group\'s chip shows its boxes', await h.page(() => (document.querySelector('#wsf-add-pop [data-add-group="message"]').getAttribute('aria-pressed') === 'true') && !!document.querySelector('#wsf-add-pop [data-add-kind="post"]')));
            h.ok('nothing scrolls sideways', await h.page(() => document.documentElement.scrollWidth <= window.innerWidth));
        }
    },

    {
        name: 'the "+" after a box pulled draws an arrow from the outcome it stands for: on a box the arrow is joined, on the empty canvas the add list opens there; a press that does not move opens the list; by mouse and by touch',
        run: async (h) => {
            const PLUS = { css: '#ws-root .wsf-out-plus' };
            const saved = (arrow, label) => h.until(label, () => {
                const last = h.saves()[h.saves().length - 1];

                return !!last && (arrows(last.data.graph).indexOf(arrow) !== -1);
            }, SAVE_DELAY + 2500);
            const listOpen = () => h.page(() => !document.querySelector('#wsf-add-pop').classList.contains('d-none'));

            await h.open();

            const view = await h.probe('view');

            await h.drag(PLUS, { css: BOX('end_1') });
            h.same('the canvas did not pan', await h.probe('view'), view);
            h.ok('no add list on a box', !(await listOpen()));

            await saved('task_2>end_1:done', 'the arrow joined on the outcome of the "+", saved');
            h.same('the box the arrow leaves is selected', (await h.state()).selected, { type: 'node', id: 'task_2' });
            h.same('its "+" is gone', await h.page(() => document.querySelectorAll('#ws-root .wsf-out-plus').length), 0);
            await h.key('z', 'Control');
            h.same('one undo takes the arrow away', (await h.probe('edges')).length, 2);

            const empty = await h.probe('empty');

            await h.drag(PLUS, empty);
            h.same('the canvas did not pan', await h.probe('view'), view);
            h.ok('let go on the empty canvas, the add list opens', (await listOpen()) && (await h.page(() => document.activeElement.classList.contains('wsf-add-search'))));
            await h.click({ css: '#wsf-add-pop [data-add-kind="delay"]' });
            await h.waitFor('the new box, selected', (harness) => harness.state().selected && (harness.state().selected.id === 'delay_1'), 3000);
            await saved('task_2>delay_1:done', 'the new box joined on the free outcome, saved');
            await h.key('z', 'Control');
            h.same('undone', (await h.probe('boxes')).length, 4);

            await h.click(PLUS);
            h.ok('a press that does not move opens the add list', await listOpen());
            await h.key('Escape');
            h.ok('Esc closes it', !(await listOpen()));

            await h.touchScreen(true);

            const plus = await h.at(PLUS);
            const end = await h.at({ css: BOX('task_1') });
            const touched = await h.probe('view');

            await h.touchDrag(plus, end);
            h.same('by touch the canvas did not pan', await h.probe('view'), touched);
            await saved('task_2>task_1:done', 'by touch the arrow is joined, saved');
            await h.touchScreen(false);
        }
    },

    {
        name: 'several boxes: Shift+click, the Shift+drag rectangle and Ctrl+A choose them, a drag moves them together, Duplicate, Copy and Paste keep their arrows and threads, Delete, each one undo step',
        fixture: 'threads',
        run: async (h) => {
            const chosen = () => h.page(() => Array.prototype.map.call(document.querySelectorAll('#ws-root .pgc-node.pgc-selected'), (box) => box.getAttribute('data-node')));
            const tools = () => h.page(() => {
                const bar = document.querySelector('#ws-root .wsf-several');

                return bar.classList.contains('d-none') ? null : Array.prototype.map.call(bar.children, (child) => child.textContent.trim());
            });

            await h.open();
            await pick(h, 'task_1');
            await h.click(BOX('task_2'), { modifiers: ['Shift'] });
            h.same('Shift+click adds the box to the one selected', await chosen(), ['task_1', 'task_2']);
            h.same('their tools float under them', await tools(), [h.t('fl_boxes_count', 2), h.t('fl_duplicate'), h.t('fl_copy'), h.t('fl_frame'), h.t('fl_delete_boxes')]);
            h.ok('the panel is closed', await h.page(() => !document.querySelector('#ws-root .wsf-side-open')));

            await h.drag(BOX('task_1'), { x: (await h.at(BOX('task_1'))).x + 64, y: (await h.at(BOX('task_1'))).y + 32 });
            h.same('a drag moves them together', [(await h.probe('box', 'task_1')).x, (await h.probe('box', 'task_2')).x, (await h.probe('box', 'end_1')).x], [384, 704, 960]);
            await h.key('ArrowRight');
            h.same('an arrow key moves them a grid step', [(await h.probe('box', 'task_1')).x, (await h.probe('box', 'task_2')).x], [400, 720]);

            await h.key('d', 'Control');
            h.same('Ctrl+D: the copies chosen', await chosen(), ['task_3', 'task_4']);

            let save = await saveNumber(h, 1);

            h.ok('the arrow among them kept, none to the boxes left out', arrows(save.data.graph).indexOf('task_3>task_4:done') !== -1 && arrows(save.data.graph).length === 4, arrows(save.data.graph));
            h.same('the thread among them reads the copy', nodeIn(save.data.graph, 'task_4').config.description, 'After task {{node.task_3.task_id}}');
            await h.key('z', 'Control');
            h.same('one undo takes the copies away', (await h.probe('boxes')).length, 4);

            await h.key('a', 'Control');
            h.same('Ctrl+A chooses all', (await chosen()).length, 4);
            await h.key('c', 'Control');
            await h.key('Escape');
            h.same('Esc lets them go', await chosen(), []);
            await h.key('v', 'Control');
            h.same('Ctrl+V: the start box is not pasted into a flow that has one', (await chosen()).length, 3);
            h.same('pasted under the boxes there', (await h.probe('boxes')).length, 7);
            await h.key('Delete');
            h.same('Delete removes the boxes chosen', (await h.probe('boxes')).length, 4);
            await h.key('z', 'Control');
            h.same('one undo brings them back', (await h.probe('boxes')).length, 7);
            await h.key('z', 'Control');

            const left = await h.page(() => {
                const one = document.querySelector('#ws-root .pgc-node[data-node="task_2"]').getBoundingClientRect();
                const two = document.querySelector('#ws-root .pgc-node[data-node="end_1"]').getBoundingClientRect();

                return { x: one.left - 24, y: one.bottom + 24, ex: two.left + 8, ey: two.top + 8 };
            });

            await h.click({ x: left.x, y: left.y });
            await h.drag({ x: left.x, y: left.y }, { x: left.ex, y: left.ey }, { modifiers: ['Shift'] });
            h.same('the Shift+drag rectangle chooses the boxes it touches', await chosen(), ['task_2', 'end_1']);
            h.ok('the rectangle is gone', await h.page(() => document.querySelector('#ws-root .pgc-lasso').classList.contains('pgc-hidden')));
            await h.click({ x: left.x, y: left.y });
            h.same('a click on the empty canvas lets them go', await chosen(), []);
        }
    },

    {
        name: 'notes and frames: Frame round several boxes, its name, a drag of its head moves its boxes, fold and undo; Note on the strip, its text, moved and resized',
        fixture: 'threads',
        run: async (h) => {
            const FRAME = '#ws-root .wsf-frame[data-frame="frame_1"]';
            const NOTE = '#ws-root .wsf-note[data-note="note_1"]';
            const focusIs = (css) => h.page((harness, selector) => !!(document.activeElement && document.activeElement.matches(selector)), css);
            const toCanvas = () => h.page(() => document.querySelector('#ws-root [role="application"]').focus());
            let saves = 0;

            await h.open();
            await pick(h, 'task_1');
            await h.click(BOX('task_2'), { modifiers: ['Shift'] });
            await h.click({ css: '#ws-root .wsf-several button', text: h.t('fl_frame') });
            h.ok('a frame round them, its name focused', await focusIs(FRAME + ' .wsf-frame-name'));
            h.same('it counts its boxes', await h.page((harness, css) => document.querySelector(css + ' .wsf-frame-count').textContent, FRAME), h.t('fl_boxes_count', 2));
            await h.type('Welcome');
            await h.key('Enter');

            let save = await saveNumber(h, ++saves);
            let frame = save.data.graph.frames[0];

            h.same('the frame is kept with its name', [save.data.graph.frames.length, frame.name, frame.folded], [1, 'Welcome', false]);
            h.ok('it lies round both boxes', frame.x < nodeIn(save.data.graph, 'task_1').x && frame.x + frame.w > nodeIn(save.data.graph, 'task_2').x + BOX_W, frame);

            const before = { frame: frame.x, box: nodeIn(save.data.graph, 'task_1').x, end: nodeIn(save.data.graph, 'end_1').x };
            const head = await h.at({ css: FRAME + ' .wsf-frame-count' });

            await h.drag({ x: head.x, y: head.y }, { x: head.x + 96, y: head.y });
            save = await saveNumber(h, ++saves);
            frame = save.data.graph.frames[0];
            h.ok('a drag of its head moves it', frame.x > before.frame, frame);
            h.same('its boxes move with it', nodeIn(save.data.graph, 'task_1').x - before.box, frame.x - before.frame);
            h.same('a box outside stays', nodeIn(save.data.graph, 'end_1').x, before.end);

            await h.click({ label: h.t('fl_frame_fold') });
            h.ok('folded, its boxes are hidden', await h.page((harness, css) => document.querySelector(css).classList.contains('d-none'), BOX('task_1')));
            h.ok('folded, it is one row', await h.page((harness, css) => document.querySelector(css).getBoundingClientRect().height < 48, FRAME));
            save = await saveNumber(h, ++saves);
            h.same('the fold is kept', save.data.graph.frames[0].folded, true);
            await toCanvas();
            await h.key('z', 'Control');
            h.ok('one undo opens it again', await h.page((harness, css) => !document.querySelector(css).classList.contains('d-none'), BOX('task_1')));

            await h.click({ label: h.t('fl_note_add') });
            h.ok('Note adds a note, its text focused', await focusIs(NOTE + ' .wsf-note-text'));
            await h.type('Ask the team first');
            save = await saveNumber(h, ++saves);

            let note = save.data.graph.notes[0];

            h.same('the note is kept', [note.id, note.text, note.w, note.h], ['note_1', 'Ask the team first', 208, 128]);
            h.ok('with its day', /^\d{4}-\d{2}-\d{2}$/.test(note.day), note.day);

            const grip = await h.at({ css: NOTE + ' .wsf-note-grip' }, { force: true });

            await h.drag({ x: grip.x - 2, y: grip.y - 2 }, { x: grip.x + 80, y: grip.y + 48 }, { force: true });
            save = await saveNumber(h, ++saves);
            note = save.data.graph.notes[0];
            h.ok('resized at its corner', (note.w > 208) && (note.h > 128), note);

            const by = await h.at({ css: NOTE + ' .wsf-note-head' }, { dx: -40 });

            await h.drag({ x: by.x, y: by.y }, { x: by.x, y: by.y + 96 });
            save = await saveNumber(h, ++saves);
            h.ok('moved by its head', save.data.graph.notes[0].y > note.y, save.data.graph.notes[0]);

            await h.click({ label: h.t('fl_note_remove') });
            save = await saveNumber(h, ++saves);
            h.same('its × removes it', save.data.graph.notes.length, 0);
        }
    },

    {
        name: 'the problems the server finds are listed, each leading to its box; an arrow it names is outlined',
        fixture: 'problems',
        run: async (h) => {
            await h.open();

            let state = await h.state();

            h.same('three problems', state.problems.text, h.t('fl_problems', 3));
            h.ok('Publish waits', state.publish && state.publish.disabled, state.publish);

            const edges = await h.probe('edges');

            h.same('the arrow the server names is outlined, no other', edges.map((edge) => edge.bad), [false, false, true]);
            h.ok('nothing chosen: no card', await h.page(() => getComputedStyle(document.querySelector('#wsf-side')).display === 'none'));
            await h.click({ css: '#ws-root .wsf-name-more' });
            h.same('the name\'s window holds the flow\'s facts', await h.page(() => Array.prototype.map.call(document.querySelectorAll('#wsf-pop-flow .wsf-side-facts dt'), (dt) => dt.textContent)), [h.t('fl_side_start'), h.t('fl_side_size'), h.t('fl_flag_last'), h.t('fl_side_published')]);
            await h.key('Escape');
            h.ok('Esc closes it, the focus back on the chevron', await h.page(() => document.querySelector('#wsf-pop-flow').classList.contains('d-none') && document.activeElement.classList.contains('wsf-name-more')));
            await pick(h, 'task_1');
            await h.click({ css: '#ws-root .wsf-problems-button' });
            state = await h.state();
            h.same('Problems opens its list under the button, the box stays chosen', [await h.page(() => !document.querySelector('#wsf-pop-problems').classList.contains('d-none')), state.selected && state.selected.id], [true, 'task_1']);
            h.same('the server\'s words', state.problemList, h.store.flows.get(7).problems.map((problem) => problem.text));
            await h.waitFor('the first problem\'s Go to the box has the focus', (harness) => harness.focused() && /wsf-problem-go/.test(document.activeElement.className), 3000);
            await h.key('Enter');
            await h.waitFor('its box selected and focused', (harness) => harness.state().selected && (harness.state().selected.id === 'task_2') && (harness.focused().node === 'task_2'), 3000);
            h.ok('in sight, the list closed', (await h.probe('box', 'task_2')).inside && await h.page(() => document.querySelector('#wsf-pop-problems').classList.contains('d-none')));
            await h.click({ labelled: h.t('fl_title'), within: SIDE });
            await h.type('Send the welcome pack');
            await saveNumber(h, 1);
            state = await h.state();
            h.same('the title fixed, two problems left', state.problems.text, h.t('fl_problems', 2));
        }
    },

    {
        name: 'Publish waits for the problems, then asks and publishes the draft as the next version',
        run: async (h) => {
            await h.open();
            h.ok('Publish waits while there is a problem', (await h.state()).publish.disabled);
            await pick(h, 'task_1');
            await h.click({ css: '#wsf-side-tab-links' });
            h.need('task_2 chosen', await h.probe('pick', SIDE + ' select.wsf-connect', 'task_2'));
            await h.click({ text: h.t('fl_side_add_arrow'), within: SIDE });
            await saveNumber(h, 1);
            h.ok('Publish may be pressed once none is left', !(await h.state()).publish.disabled);
            await h.click({ text: h.t('fl_publish'), within: BAR });

            const dialog = await h.answer(h.t('fl_publish_do', 1));

            h.same('it asks first, naming the version', dialog.text, h.t('fl_publish_ask', 1));
            await h.until('published', () => h.store.callsOf('ws_flow_publish').length === 1, 3000);
            await h.settle();
            h.same('on the draft the screen shows', h.store.callsOf('ws_flow_publish')[0].data, { flow_id: 7, draft_rev: 4, web_address: '' });
            await h.waitFor('the toolbar says so', (harness, text) => harness.state().status === text, 3000, h.t('fl_status_live', 1));
            await h.waitFor('a toast says so', (harness, text) => harness.toasts.some((toast) => toast.text === text), 3000, h.t('fl_published', 1));
            h.ok('nothing left to publish', (await h.state()).publish.disabled);
            await h.eventually('the status has the focus', (harness) => harness.focused() && (harness.focused().refocus === 'status'), 2000);

            h.ok('Pause is not on the bar, the ⋯ menu closed', !(await h.probe('find', { text: h.t('fl_pause'), within: BAR })));
            await h.click({ label: h.t('fl_more'), within: BAR });
            await h.click({ text: h.t('fl_pause'), within: BAR });
            await h.until('paused', () => h.store.callsOf('ws_flow_pause').length === 1, 3000);
            await h.waitFor('the pill says so', (harness, text) => harness.state().status === text, 3000, h.t('fl_status_paused', 1));
            await h.eventually('the status has the focus', (harness) => harness.focused() && (harness.focused().refocus === 'status'), 2000);
            await h.click({ label: h.t('fl_more'), within: BAR });
            h.ok('Resume in its place', !!(await h.probe('find', { text: h.t('fl_resume'), within: BAR })) && !(await h.probe('find', { text: h.t('fl_pause'), within: BAR })));
            await h.click({ text: h.t('fl_resume'), within: BAR });
            await h.until('live again', () => h.store.callsOf('ws_flow_resume').length === 1, 3000);
            await h.waitFor('the pill says so', (harness, text) => harness.state().status === text, 3000, h.t('fl_status_live', 1));
        }
    },

    {
        name: 'an answer that comes while its question still fades: the focus goes to the status after Publish, to the list\'s search after Delete',
        motion: true,
        run: async (h) => {
            await h.open('?flow=8');
            await pick(h, 'task_1');
            await h.key('ArrowRight');
            await saveNumber(h, 1);
            await h.click({ text: h.t('fl_publish'), within: BAR });
            await h.answer(h.t('fl_publish_do', 3));
            await h.waitFor('published', (harness, text) => harness.state().status === text, 3000, h.t('fl_status_live', 3));
            await h.eventually('the status has the focus', (harness) => harness.focused() && (harness.focused().refocus === 'status'), 2000);

            await h.click({ label: h.t('fl_more'), within: BAR });
            await h.click({ text: h.t('fl_bin'), within: BAR });
            await h.answer(h.t('fl_bin'));
            await h.waitFor('the flow list shown', () => !!document.querySelector('#ws-root .wsf-nothing'), 3000);
            await h.eventually('the list\'s search has the focus', (harness) => harness.focused() && (harness.focused().refocus === 'flows-search'), 2000);
        }
    },

    {
        name: 'a flow the person may only run is drawn read-only: no palette, no moving, no removing',
        run: async (h) => {
            await h.open('?flow=9');

            const state = await h.state();

            h.ok('read-only', state.readOnly && !state.palette, state);
            h.ok('the toolbar says so', !!(await h.probe('find', { css: '#ws-root .wsf-bar span', text: h.t('fl_read_only') })));
            h.same('the name is not a field', await h.page(() => !!document.querySelector('#ws-root input.wsf-name')), false);
            h.ok('Run is offered', !!(await h.probe('find', { text: h.t('fl_run'), within: BAR })));

            const start = await h.probe('point', BOX('task_1'));

            await h.drag(BOX('task_1'), { x: start.x + 60, y: start.y + 40 });
            h.same('a box does not move', [(await h.probe('box', 'task_1')).x, (await h.probe('box', 'task_1')).y], [320, 0]);
            await h.drag(PORT('task_1', 'out'), BOX('manual_1'));
            h.same('no arrow drawn', (await h.probe('edges')).length, 2);
            await pick(h, 'task_1');

            const view = await h.probe('view');

            await h.key('ArrowRight');
            h.same('an arrow key moves the view instead', [(await h.probe('box', 'task_1')).x, Math.round((await h.probe('view')).x - view.x)], [320, -32]);
            await h.key('Delete');
            h.same('Delete removes nothing', (await h.probe('boxes')).length, 3);
            h.ok('its settings cannot be changed', await h.page(() => Array.prototype.every.call(document.querySelectorAll('#wsf-side input, #wsf-side select, #wsf-side textarea'), (control) => control.disabled)));
            await h.sleep(SAVE_DELAY + 300);
            h.same('nothing saved', h.saves().length, 0);
        }
    },

    {
        name: 'the ⋯ menu: Share lists who has the flow and gives the focus back; Delete asks, bins the flow and shows the list',
        run: async (h) => {
            await h.open();
            await h.click({ label: h.t('fl_more'), within: BAR });
            await h.click({ text: h.t('fl_share'), within: BAR });
            await h.until('the shares read', () => h.store.callsOf('ws_flow_shares').length === 1, 3000);

            const dialog = await h.waitFor('the Share dialog opens', (harness) => harness.dialog(), 4000);

            h.same('named after the flow', await h.page(() => document.querySelector('dialog[open] .dialog-title').textContent), h.t('fl_share_title', 'Customer onboarding'));
            h.ok('the owner listed first', dialog.text.indexOf('Ayşe Demir') !== -1 && dialog.text.indexOf(h.t('fl_share_owner')) !== -1, dialog.text);
            h.ok('nobody else yet', dialog.text.indexOf(h.t('fl_share_none')) !== -1, dialog.text);
            await h.answer(h.t('fl_share_close'));
            await h.eventually('the ⋯ button has the focus again', (harness) => harness.focused() && (harness.focused().refocus === 'more'), 2000);

            await h.click({ label: h.t('fl_more'), within: BAR });
            await h.click({ text: h.t('fl_bin'), within: BAR });

            const asked = await h.answer(h.t('fl_bin'));

            h.same('it asks first', asked.text, h.t('fl_bin_ask', 'Customer onboarding'));
            await h.until('binned', () => h.store.callsOf('ws_flow_bin').length === 1, 3000);
            await h.waitFor('the flow list shown', () => !!document.querySelector('#ws-root .wsf-nothing'), 3000);
            await h.settle();
            h.same('no other flow opened, the address names none', [h.store.callsOf('ws_flow_get').length, (await h.state()).search], [1, '']);
            h.same('gone from the list', await listNames(h), ['Weekly report', 'Stock check']);
            await h.eventually('a toast says so', (harness, text) => harness.toasts.some((toast) => toast.text === text), 3000, h.t('fl_binned'));
            await h.eventually('the list\'s search has the focus', (harness) => harness.focused() && (harness.focused().refocus === 'flows-search'), 2000);
        }
    },

    {
        name: 'the ⋯ menu: Save as template keeps the draft; the gallery shows it as the site\'s, edit renames it, delete removes it',
        run: async (h) => {
            await h.open('?flow=7');
            await h.click({ label: h.t('fl_more'), within: BAR });
            await h.click({ text: h.t('fl_tpl_save'), within: BAR });

            const dialog = await h.waitFor('the template dialog opens', (harness) => harness.dialog(), 4000);

            h.same('it is the template dialog', dialog.id, 'wsf-tpl-dialog');
            h.same('the title is the flow\'s name, selected', await h.page(() => [document.activeElement.value, document.activeElement.selectionEnd]), ['Customer onboarding', 'Customer onboarding'.length]);
            await h.page(() => {
                const field = document.querySelector('dialog[open] [data-field="help"]');

                field.value = 'Welcome a new customer';
                document.querySelector('dialog[open] [data-field="category"]').value = 'sales';
            });
            await h.answer(h.t('fl_tpl_save_do'));
            h.same('saved through the panel action', h.store.callsOf('ws_flow_template_save').map((call) => [call.data.title, call.data.help, call.data.category]), [['Customer onboarding', 'Welcome a new customer', 'sales']]);
            await h.eventually('a toast says so', (harness, text) => harness.toasts.some((toast) => toast.text === text), 3000, h.t('fl_tpl_saved'));
            await h.eventually('the ⋯ button has the focus again', (harness) => harness.focused() && (harness.focused().refocus === 'more'), 2000);
            h.ok('New flow is the list\'s, not the window\'s', !(await h.probe('find', { text: h.t('fl_new'), within: BAR })));

            await h.click('#ws-view-back');
            await h.waitFor('the flow list shown', () => !!document.querySelector('#ws-root .wsf-nothing'), 3000);
            await h.settle();
            await h.click({ text: h.t('fl_new'), within: BAR });
            await h.waitFor('the gallery opens', () => !!document.querySelector('#ws-root .wsf-tpl-card'), 4000);
            h.same('the saved card, marked with its group', await h.page(() => Array.prototype.map.call(document.querySelectorAll('#ws-root .wsf-tpl-card'), (card) => [card.querySelector('.wsf-tpl-name').textContent, (card.querySelector('.badge') || {}).textContent || ''])), [['Customer onboarding', 'Sales']]);

            await h.click({ label: h.t('fl_tpl_edit') + ': Customer onboarding' });
            await h.waitFor('the template dialog opens', (harness) => harness.dialog(), 4000);
            await h.page(() => { document.querySelector('dialog[open] [data-field="title"]').value = 'Onboarding'; });
            await h.answer(h.t('fl_tpl_change_do'));
            h.same('changed through the panel action', h.store.callsOf('ws_flow_template_update').map((call) => [call.data.key, call.data.title]), [['site_1', 'Onboarding']]);
            await h.waitFor('the card renamed', () => !!document.querySelector('#ws-root .wsf-tpl-name') && document.querySelector('#ws-root .wsf-tpl-name').textContent === 'Onboarding', 4000);
            await h.eventually('its edit button has the focus', (harness) => harness.focused() && (harness.focused().refocus === 'tpl-edit-site_1'), 2000);

            await h.click({ label: h.t('fl_tpl_delete') + ': Onboarding' });

            const asked = await h.answer(h.t('fl_tpl_delete'));

            h.same('it asks first', asked.text, h.t('fl_tpl_delete_ask', 'Onboarding'));
            await h.until('binned', () => h.store.callsOf('ws_flow_template_bin').length === 1, 3000);
            await h.waitFor('the card gone', () => !document.querySelector('#ws-root .wsf-tpl-card'), 4000);
            await h.eventually('a toast says so', (harness, text) => harness.toasts.some((toast) => toast.text === text), 3000, h.t('fl_tpl_deleted'));
            await h.eventually('Empty canvas has the focus', (harness) => harness.focused() && (harness.focused().refocus === 'tpl-empty'), 2000);
        }
    },

    {
        name: 'with no flow yet the screen says how to start, and New flow is all it offers',
        fixture: 'empty',
        run: async (h) => {
            await h.open();

            const state = await h.state();

            h.same('it says how to start', await h.page(() => document.querySelector('#ws-root .wsf-flows-none .ws-empty-screen-text').textContent), h.t('fl_none_build_text'));
            h.ok('no head row, no search over the empty list', await h.page(() => document.querySelector('#ws-root .wsf-flow-scroll').classList.contains('d-none') && document.querySelector('#ws-root .wsf-flows-tools').classList.contains('d-none')));
            h.ok('no box to add, no flow tools', !state.name && !state.problems && (await h.page(() => !document.querySelector('#ws-root .wsf-palette button'))), state);
            h.ok('New flow offered on its card, not a second time in the bar', !!(await h.probe('find', { text: h.t('fl_new'), within: '#ws-root .wsf-flows-none' })) && !(await h.probe('find', { text: h.t('fl_new'), within: BAR })));
            h.same('the address names no flow', state.search, '');
            h.same('only the list asked', h.store.calls.map((call) => call.action).filter((action) => action !== 'ws_tick'), ['ws_bootstrap', 'ws_flow_list']);
        }
    },

    {
        name: 'New flow makes an empty draft and puts its name in the field; left untouched, it is not kept',
        run: async (h) => {
            await h.openList();
            await h.click({ text: h.t('fl_new'), within: BAR });
            await h.until('created', () => h.store.callsOf('ws_flow_create').length === 1, 3000);
            await h.settle();
            h.same('named as an untitled flow, no box', h.store.callsOf('ws_flow_create')[0].data, { name: h.t('fl_untitled'), graph: { v: 1, nodes: [], edges: [], notes: [], frames: [], leave: [] } });

            const state = await h.state();

            h.same('the new flow shown', [state.name, state.search], [h.t('fl_untitled'), '?flow=20']);
            h.same('the empty canvas says what to do', state.empty, h.t('fl_empty_canvas'));
            h.same('its name has the focus, selected', await h.page(() => [document.activeElement.classList.contains('wsf-name'), document.activeElement.selectionStart, document.activeElement.selectionEnd]), [true, 0, h.t('fl_untitled').length]);
            h.same('the server says it has no start', state.problems.text, h.t('fl_problems', 1));
            await h.click('#ws-view-back');
            await h.waitFor('the flow list shown', () => !!document.querySelector('#ws-root .wsf-nothing'), 3000);
            await h.settle();
            h.same('the untouched blank flow deleted on the way', h.store.callsOf('ws_flow_bin').map((call) => call.data.flow_id), [20]);
            h.ok('not in the list', (await listNames(h)).indexOf(h.t('fl_untitled')) === -1, await listNames(h));
        }
    },

    {
        name: 'Run asks, then starts one run whatever the clicks, and shows it box by box; a lost answer is asked again with the same token',
        run: async (h) => {
            await h.open('?flow=8');
            h.store.hold('ws_flow_run_start');
            await h.click({ text: h.t('fl_run'), within: BAR });

            const dialog = await h.answer(h.t('fl_run_do'));

            h.same('it asks first', dialog.text, h.t('fl_run_ask', 'Weekly report', 2));
            await h.until('the start sent', () => h.store.callsOf('ws_flow_run_start').length === 1, 2000);
            await h.click({ text: h.t('fl_run'), within: BAR }, { force: true });
            await h.sleep(400);
            h.same('a click while it is sent starts nothing', [h.store.callsOf('ws_flow_run_start').length, await h.dialog()], [1, null]);

            const token = h.store.callsOf('ws_flow_run_start')[0].data.start_token;

            h.ok('a start token of its own, not the form token', /^canvas\.[0-9a-f]{24}$/.test(token), token);
            h.store.release('ws_flow_run_start');
            await h.waitFor('the run shown', (harness) => harness.state().runBar !== '', 3000);

            let state = await h.state();

            h.ok('the bar names the run and its version', state.runBar.indexOf(h.t('fl_run_shown', 42, 2)) !== -1, state.runBar);
            h.ok('read-only while it is shown', state.readOnly && !state.palette, state);
            h.same('each box with its state', (await h.probe('boxes')).map((box) => [box.id, box.run]), [['manual_1', 'done'], ['task_1', 'none'], ['end_1', 'none']]);
            h.ok('in words too', (await h.probe('box', 'manual_1')).label.indexOf(h.t('fl_step_done')) !== -1, (await h.probe('box', 'manual_1')).label);
            await h.waitFor('a toast says it started', (harness, text) => harness.toasts.some((toast) => toast.text === text), 3000, h.t('fl_run_started'));
            await h.click({ text: h.t('fl_run_close'), within: '#ws-root .wsf-run-bar' });
            state = await h.state();
            h.ok('Close brings the draft back to edit', !state.readOnly && state.palette && !state.runBar, state);

            // The start reached the server, its answer did not.
            h.store.next('ws_flow_run_start', async (request, store) => {
                await store.base('ws_flow_run_start', request);
                return store.drop();
            });
            await h.click({ text: h.t('fl_run'), within: BAR });
            await h.answer(h.t('fl_run_do'));
            await h.waitFor('the lost answer is told', (harness) => harness.toasts.some((toast) => toast.tone === 'danger'), 3000);
            await h.settle();
            await h.click({ text: h.t('fl_run'), within: BAR });
            await h.answer(h.t('fl_run_do'));
            await h.until('asked again', () => h.store.callsOf('ws_flow_run_start').length === 3, 3000);
            await h.settle();

            const calls = h.store.callsOf('ws_flow_run_start');

            h.ok('with the same token', calls[2].data.start_token === calls[1].data.start_token, calls.map((call) => call.data.start_token));
            h.ok('a new token for a new start', calls[1].data.start_token !== calls[0].data.start_token);
            h.same('one run for it', h.store.runs.size, 4);
            await h.waitFor('the toast says it was started already', (harness, text) => harness.toasts.some((toast) => toast.text === text), 3000, h.t('fl_run_again'));
            h.ok('that run shown', (await h.state()).runBar.indexOf(h.t('fl_run_shown', 43, 2)) !== -1, (await h.state()).runBar);
        }
    },

    {
        name: 'Flow runs lists the runs; a run opened is drawn as it went, read again until it ends, and the change is told',
        run: async (h) => {
            await h.open('?flow=8');
            await h.click({ text: h.t('fl_runs'), within: BAR });
            await h.until('the runs asked', () => h.store.callsOf('ws_flow_runs_list').length === 1, 3000);
            await h.settle();
            h.same('newest first', await h.page(() => Array.prototype.map.call(document.querySelectorAll('#wsf-side .wsf-run-item .fw-semibold'), (node) => node.textContent)), [h.t('fl_run_name', 41), h.t('fl_run_name', 40)]);
            await h.click({ has: h.t('fl_run_name', 41), css: '#wsf-side .wsf-run-item' });
            await h.waitFor('the run shown', (harness) => harness.state().runBar !== '', 3000);
            h.same('each box as it went', (await h.probe('boxes')).map((box) => [box.id, box.run]), [['manual_1', 'done'], ['task_1', 'waiting'], ['end_1', 'none']]);
            h.ok('the waiting box links its task', !!(await h.probe('find', { css: BOX('task_1') + ' a.wsf-run-task' })));
            h.same('the arrow its start took', (await h.probe('edges')).map((edge) => edge.taken), [true, false]);
            h.same('the run\'s title has the focus', (await focus(h)).refocus, 'run-title');

            const opened = Date.now();

            await h.until('read again on a timer', () => h.store.callsOf('ws_flow_run_get').length >= 2, 4000);
            h.ok('about 2 s later', h.store.callsOf('ws_flow_run_get')[1].at - opened >= 1500, (h.store.callsOf('ws_flow_run_get')[1].at - opened) + ' ms');

            const run = h.store.runs.get(41);

            run.steps[1].status = 'done';
            run.steps[1].outcome = 'done';
            run.steps[1].finished_at = '2026-10-29T10:00:00Z';
            run.steps[1].result = 'Done by Mehmet Kaya';
            run.steps.push({ node_id: 'end_1', status: 'done', outcome: null, task_id: null, started_at: '2026-10-29T10:00:00Z', finished_at: '2026-10-29T10:00:00Z', result: '' });
            run.status = 'done';
            run.finished_at = '2026-10-29T10:00:00Z';

            await h.waitFor('the change drawn', (harness) => harness.box('task_1').run === 'done', 8000);
            h.same('every box as it ended', (await h.probe('boxes')).map((box) => [box.id, box.run]), [['manual_1', 'done'], ['task_1', 'done'], ['end_1', 'done']]);
            await h.eventually('told to screen readers', (harness, text) => harness.live().indexOf(text) !== -1, 2000, h.t('fl_run_pair', 'Write the report', h.t('fl_step_done')));

            const reads = h.store.callsOf('ws_flow_run_get').length;

            await h.sleep(4000);
            h.same('not read again once it ended', h.store.callsOf('ws_flow_run_get').length, reads);
        }
    },

    {
        name: 'the flag of an open run follows it: read again on a timer, not in a hidden tab, not once it ended',
        run: async (h) => {
            const reads = () => h.store.callsOf('ws_flow_run_get').length;
            const run = h.store.runs.get(41);
            const hide = (state) => h.page((value) => {
                Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => value });
                document.dispatchEvent(new Event('visibilitychange'));
            }, state);

            run.status = 'running';
            await h.open('?flow=8');
            await h.eventually('the flag of the open run', () => !!document.querySelector('.wsf-flag-canvas.wsf-flag-running'), 3000);
            h.same('no run is shown', h.store.callsOf('ws_flow_runs_list').length, 0);
            await h.until('read again on a timer', () => reads() >= 1, 5000);

            await hide('hidden');

            const kept = reads();

            await h.sleep(4000);
            h.ok('not read in a hidden tab', reads() <= kept + 1, String(reads() - kept));
            run.status = 'done';
            run.finished_at = '2026-10-29T10:00:00Z';
            await hide('visible');
            await h.eventually('shown again, it looks at once', () => !!document.querySelector('.wsf-flag-canvas.wsf-flag-done'), 1500);

            const last = reads();

            await h.sleep(4000);
            h.same('not read again once it ended', reads(), last);
        }
    },

    {
        name: 'Stop on the flag of a run that ended meanwhile is refused, and the flag then says how it ended',
        run: async (h) => {
            const run = h.store.runs.get(41);

            run.status = 'running';
            run.can_cancel = true;
            await h.open('?flow=8');
            await h.eventually('Stop on the flag', () => !!document.querySelector('.wsf-flag-canvas button.pg-button-ghost'), 3000);
            await h.click({ css: '.wsf-flag-canvas button.pg-button-ghost' });
            run.status = 'done';
            run.finished_at = '2026-10-29T10:00:00Z';
            await h.click({ text: h.t('fl_run_cancel'), css: '.modal button, dialog button' });
            await h.until('the refused cancel', () => h.store.callsOf('ws_flow_run_cancel').length === 1, 3000);
            const refused = h.store.callsOf('ws_flow_run_cancel')[0].at;

            await h.eventually('the flag as it ended', () => !!document.querySelector('.wsf-flag-canvas.wsf-flag-done'), 1500);
            h.same('read once for it', h.store.callsOf('ws_flow_run_get').filter((call) => call.at >= refused).length, 1);
        }
    },

    // ── The editor in a layer over another screen ──────────────────────

    {
        name: 'the layer: the whole editor over the page, the page inert, the address kept; Escape lets a box go, then closes and saves first',
        run: async (h) => {
            await h.openList();

            const address = await h.page(() => window.location.search);
            const LAYER = '.ws-flow-layer';

            await h.page(() => {
                // A control of the page outside the editor the layer
                // replaces (a channel's card on a channel page).
                var opener = document.createElement('button');

                opener.type = 'button';
                opener.textContent = 'Open';
                document.getElementById('content').appendChild(opener);
                opener.setAttribute('data-test-opener', '1');
                opener.focus();
                window.PGWsKit.flowLayer(7, { box: 'task_1' });
            });
            await h.waitFor('the flow drawn in the layer', () => !!document.querySelector('.ws-flow-layer .pgc-node[data-node="task_1"]'), 8000);
            await h.sleep(400);

            const opened = await h.page(() => {
                var layer = document.querySelector('.ws-flow-layer');
                var box = layer.getBoundingClientRect();

                return {
                    title: layer.querySelector('.ws-flow-layer-title').textContent,
                    link: layer.querySelector('.ws-flow-layer-bar a').getAttribute('href'),
                    full: (box.left === 0) && (box.top === 0) && (box.width === window.innerWidth) && (box.height === window.innerHeight),
                    inert: document.getElementById('content') ? document.getElementById('content').closest('[inert]') !== null : null,
                    palette: !!layer.querySelector('.wsf-palette .wsf-palette-stage'),
                    focus: !!(document.activeElement && layer.contains(document.activeElement)),
                    selected: !!layer.querySelector('.pgc-node[data-node="task_1"].pgc-selected, .pgc-node[data-node="task_1"][aria-selected="true"]'),
                    newFlow: !!Array.prototype.filter.call(layer.querySelectorAll('.wsf-bar button'), function (b) { return b.textContent.indexOf(window.PGWsKit.t('fl_new')) !== -1; }).length,
                    list: !!layer.querySelector('.wsf-flows:not(.d-none)'),
                    stage: layer.querySelector('.pgc-stage').getBoundingClientRect().height
                };
            });

            h.same('named by its flow', opened.title, 'Customer onboarding');
            h.ok('the Flows screen link names the flow and its box', /\?flow=7&box=task_1$/.test(opened.link), opened.link);
            h.ok('full screen', opened.full, opened);
            h.same('the page beneath inert', opened.inert, true);
            h.ok('the palette and the canvas, no list, no New flow', opened.palette && !opened.list && !opened.newFlow, opened);
            h.ok('the focus inside', opened.focus, opened);
            h.ok('the box asked for selected', opened.selected, opened);
            h.ok('the canvas fills the layer', opened.stage > 400, opened);
            h.same('the address as it was', await h.page(() => window.location.search), address);

            const saves = h.saves().length;

            await h.page(() => document.querySelector('.ws-flow-layer .pgc-node[data-node="task_1"]').focus());
            await h.key('ArrowRight');
            await h.key('Escape');
            await h.sleep(400);
            h.ok('Escape lets the box go first, the layer stays', await h.page(() => !!document.querySelector('.ws-flow-layer') && !document.querySelector('.ws-flow-layer .pgc-node.pgc-selected')));
            await h.key('Escape');
            await h.waitFor('the layer closes', () => !document.querySelector('.ws-flow-layer'), 4000);
            h.same('the change saved before it closed', h.saves().length, saves + 1);
            h.same('saved on flow 7', h.saves()[saves].data.flow_id, 7);
            h.same('the moved box', nodeIn(h.saves()[saves].data.graph, 'task_1').x, 336);

            const closed = await h.page(() => ({
                inert: document.querySelectorAll('[inert]').length,
                focus: !!(document.activeElement && document.activeElement.getAttribute('data-test-opener')),
                scroll: document.documentElement.classList.contains('ws-flow-layer-on')
            }));

            h.same('the page live again', closed.inert, 0);
            h.ok('the focus back on the opener', closed.focus, closed);
            h.ok('the page scrolls again', !closed.scroll, closed);
        }
    },

    {
        name: 'the layer on a phone: full screen, the outline, nothing scrolls sideways; Close closes it',
        width: 390,
        height: 844,
        touch: true,
        run: async (h) => {
            await h.openList();
            await h.page(() => window.PGWsKit.flowLayer(8));
            await h.waitFor('the flow drawn in the layer', () => !!document.querySelector('.ws-flow-layer .wsf-outline:not(.d-none)'), 8000);
            await h.sleep(400);

            const shown = await h.page(() => {
                var layer = document.querySelector('.ws-flow-layer');

                return { title: layer.querySelector('.ws-flow-layer-title').textContent, width: layer.getBoundingClientRect().width, inner: window.innerWidth, wide: layer.scrollWidth <= layer.clientWidth && document.documentElement.scrollWidth <= window.innerWidth };
            });

            h.same('named by its flow', shown.title, 'Weekly report');
            h.same('as wide as the screen', shown.width, shown.inner);
            h.ok('no sideways scroll', shown.wide, shown);
            await h.click('[data-ws-flow-layer-close]');
            await h.waitFor('the layer closes', () => !document.querySelector('.ws-flow-layer'), 4000);
        }
    },

    {
        name: 'the layer on a new flow (Add › New flow in a channel): the ways to start first, the flow made with that home, left blank it is not kept',
        run: async (h) => {
            await h.openList();
            await h.page(() => window.PGWsKit.flowLayer(0, { home: 3 }));
            await h.waitFor('the ways to start in the layer', () => !!document.querySelector('.ws-flow-layer .wsf-gallery:not(.d-none) .wsf-start-card'), 8000);

            const before = await h.page(() => document.querySelector('.ws-flow-layer-bar a').getAttribute('href'));

            h.ok('the Flows screen link names no flow yet', before.indexOf('?flow=') === -1, before);
            await h.page(() => document.querySelector('.ws-flow-layer [data-refocus="tpl-empty"]').click());
            await h.until('created', () => h.store.callsOf('ws_flow_create').length === 1, 3000);

            const made = h.store.callsOf('ws_flow_create')[0].data;

            h.same('made with the channel as its home', Number(made.channel_id), 3);
            await h.waitFor('the empty canvas in the layer', () => !!document.querySelector('.ws-flow-layer .wsf-palette button'), 4000);

            const id = await h.page(() => (document.querySelector('.ws-flow-layer-bar a').getAttribute('href').match(/\?flow=(\d+)/) || [])[1] || '');

            h.ok('the link names the new flow', id !== '', id);
            await h.click('[data-ws-flow-layer-close]');
            await h.waitFor('the layer closes', () => !document.querySelector('.ws-flow-layer'), 4000);
            await h.until('the blank flow binned', () => h.store.callsOf('ws_flow_bin').length === 1, 3000);
            h.same('the new one', String(h.store.callsOf('ws_flow_bin')[0].data.flow_id), id);
        }
    },

    {
        name: 'the List view\'s open form follows a change: arms added and removed, a choice pressed, fields shown and hidden, the focus, the caret, the typed letters, a fold and the scroll kept',
        width: 390,
        height: 844,
        touch: true,
        run: async (h) => {
            const flow = h.store.flows.get(7);
            const node = (id, kind, x, config) => ({ id: id, kind: kind, label: '', x: x, y: 0, config: config });

            flow.draft = {
                v: 1,
                nodes: [
                    node('manual_1', 'manual', 0, { subject: '' }),
                    node('split_1', 'split', 320, { arms: [{ name: 'A', share: 50 }, { name: 'B', share: 50 }] }),
                    node('set_variable_1', 'set_variable', 640, { name: '', op: 'add', value: '1' }),
                    node('delay_1', 'delay', 960, { mode: 'for', amount: 1, unit: 'days', time: '', at: '', passed: 'go' }),
                    node('email_1', 'email', 1280, { recipient: 'typed', to: 'team@example.com', subject: 'Hello', body: 'Hello' }),
                    node('end_1', 'end', 1600, {})
                ],
                edges: [
                    { from: 'manual_1', to: 'split_1', on: 'next' }, { from: 'split_1', to: 'set_variable_1', on: 'arm_1' },
                    { from: 'set_variable_1', to: 'delay_1', on: 'done' }, { from: 'delay_1', to: 'email_1', on: 'done' }, { from: 'email_1', to: 'end_1', on: 'done' }
                ],
                notes: []
            };
            await h.open();

            const item = (id) => OUTLINE + ' .wsf-outline-item[data-node="' + id + '"]';
            const openBox = async (id) => {
                await h.page((harness, css) => document.querySelector(css).click(), item(id) + ' .wsf-outline-toggle');
                await h.waitFor(id + ' is open', (harness, css) => !!document.querySelector(css), 3000, item(id) + ' > .wsf-form');
            };
            // A control pressed as the keyboard does: focused, then clicked.
            const press = (css) => h.page((harness, at) => {
                const control = document.querySelector(at);

                control.focus();
                control.click();
            }, css);
            const count = (css) => h.page((harness, at) => document.querySelectorAll(at).length, css);
            const focus = () => h.page((harness) => (harness.focused() || {}).refocus || '');
            const names = item('split_1') + ' [data-refocus^="split-arm-split_1-"]';

            await openBox('split_1');
            await press('[data-refocus="split-arm-add-split_1"]');
            h.same('a new arm has its row', await count(names), 3);
            h.same('its name has the focus', await focus(), 'split-arm-split_1-2');
            await h.page((harness, css) => {
                const rows = document.querySelectorAll(css);

                rows[rows.length - 1].parentNode.querySelector('button').focus();
                rows[rows.length - 1].parentNode.querySelector('button').click();
            }, names);
            h.same('the arm removed goes', await count(names), 2);
            h.same('Add an arm has the focus', await focus(), 'split-arm-add-split_1');

            await openBox('set_variable_1');
            await press('[data-refocus="var-op-set_variable_1-set"]');
            h.same('the choice pressed is shown pressed', await h.page(() => ['set', 'add'].map((op) => document.querySelector('[data-refocus="var-op-set_variable_1-' + op + '"]').getAttribute('aria-pressed'))), ['true', 'false']);
            h.same('and keeps the focus', await focus(), 'var-op-set_variable_1-set');

            // A select without a name of its own: the focus comes back by its label.
            await openBox('delay_1');

            const fields = await count(item('delay_1') + ' > .wsf-form .pg-field-label');
            const kept = await h.page((harness, css) => {
                const mode = Array.prototype.filter.call(document.querySelectorAll(css + ' select'), (one) => one.querySelector('option[value="until"]'))[0];
                mode.focus({ preventScroll: true });
                document.querySelector(css).scrollIntoView();

                const before = document.querySelector(css).getBoundingClientRect().top;

                mode.value = 'until';
                mode.dispatchEvent(new Event('change', { bubbles: true }));

                const now = document.activeElement;

                return {
                    moved: Math.round(document.querySelector(css).getBoundingClientRect().top - before),
                    drawn: !document.contains(mode),
                    focus: (now.tagName === 'SELECT') && !!now.querySelector('option[value="until"]') && now.value
                };
            }, item('delay_1'));

            h.same('drawn again: the same select focused, nothing scrolled', kept, { moved: 0, drawn: true, focus: 'until' });
            h.ok('the fields of the choice shown', (await count(item('delay_1') + ' > .wsf-form .pg-field-label')) > fields);

            // A list that changes the form while a person types in another field.
            await openBox('email_1');

            const typed = await h.page((harness, css) => {
                const title = Array.prototype.filter.call(document.querySelectorAll(css + ' input[type="text"]'), (one) => one.getAttribute('data-refocus') === 'title-email_1')[0];
                const way = Array.prototype.filter.call(document.querySelectorAll(css + ' select'), (one) => one.querySelector('option[value="record_person"]'))[0];

                document.querySelector(css + ' details').open = true;
                title.focus();
                title.value = 'Thank them';
                title.setSelectionRange(2, 5);
                way.value = 'record_person';
                way.dispatchEvent(new Event('change', { bubbles: true }));

                const now = document.activeElement;

                return [document.contains(title), now.getAttribute('data-refocus'), now.value, now.selectionStart, now.selectionEnd, document.querySelector(css + ' details').open];
            }, item('email_1'));

            h.same('the field typed in keeps its focus, its letters and its caret, the open fold stays open', typed, [false, 'title-email_1', 'Thank them', 2, 5, true]);
            h.ok('no sideways scroll', await h.page(() => document.documentElement.scrollWidth <= window.innerWidth));
        }
    },

    // The map and the strip share the canvas's bottom: whatever moves the
    // strip (a box's card, another column, the window), neither covers the
    // other, and the map comes back down once the strip is clear of it.
    ...[834, 1024, 1180, 1440].map((width) => ({
        name: 'map and strip at ' + width + ' px: neither covers the other with a box\'s card open and closed, the map off and on, a column beside the canvas, by mouse and by touch',
        width: width,
        height: 768,
        run: async (h) => {
            const places = () => h.page(() => {
                const map = document.querySelector('#ws-root .wsf-map').getBoundingClientRect();
                const strip = document.querySelector('#ws-root .wsf-strip');
                const box = strip.getBoundingClientRect();

                return {
                    covered: Math.max(0, Math.min(map.right, box.right) - Math.max(map.left, box.left)) * Math.max(0, Math.min(map.bottom, box.bottom) - Math.max(map.top, box.top)),
                    lifted: strip.classList.contains('wsf-strip-lift'),
                    under: box.left < map.right + 8
                };
            });
            // The answer comes with the frame after the one that moved the strip.
            const clear = async (label) => {
                await h.page(() => new Promise((done) => window.setTimeout(done, 120)));

                const seen = await places();

                h.ok(label + ': the map is not on the strip', seen.covered === 0, seen);
                h.same(label + ': the map is lifted only over a strip that reaches under it', seen.lifted, seen.under);
            };
            const map = { css: STRIP + ' [data-refocus="map"]' };
            const column = (room) => h.page((harness, px) => { document.querySelector('#ws-root .wsf-app').style.marginInlineEnd = px; }, room);

            await h.open();

            for (const touch of [false, true]) {
                const by = touch ? 'touch' : 'mouse';

                await h.touchScreen(touch);

                if (!(await h.page(() => !document.querySelector('#ws-root .wsf-map').classList.contains('d-none')))) {
                    await h.click(map, { force: true });
                }

                await clear(by + ', the map on');
                await pick(h, 'task_1');
                await h.waitFor('the card is open', () => !!document.querySelector('#ws-root .wsf-side-open'));
                await clear(by + ', the card open');
                await h.click(map, { force: true });
                await h.click(map, { force: true });
                await clear(by + ', the map off and on beside the card');
                // The box has the focus again, so Esc closes its card.
                await h.page((harness, box) => document.querySelector(box).focus(), BOX('task_1'));
                await h.key('Escape');
                await h.waitFor('the card is closed', () => !document.querySelector('#ws-root .wsf-side-open'));
                await clear(by + ', the card closed');
                await column('160px');
                await clear(by + ', a column beside the canvas');
                await column('');
                await clear(by + ', the column gone');
            }

            await h.touchScreen(false);
        }
    }))
];
