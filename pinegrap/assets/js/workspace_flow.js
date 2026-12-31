/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the flow canvas (workspace_flows.php): the person's flows and
 * the live ones their channels may run in a list on the left, the flow drawn
 * in the middle, the settings of what is selected on the right.
 *
 * A flow is boxes and the arrows between them. A box is HTML on a layer
 * moved and scaled with one CSS transform; the arrows are cubic curves in an
 * SVG on the same layer, from a box's right port to the next box's left one.
 * An arrow is an "after" arrow: the box it leads to waits for the box it
 * leaves. Places are canvas units snapped to a 16 px grid, kept in the graph
 * the store keeps (includes/workspace/flows.php, ws_flow_graph_normalize());
 * the notes a graph may carry are kept as they are and not drawn yet.
 *
 * Every change is saved as the draft 1.5 s after the last one, and when the
 * window loses focus or the page is left; a save names the draft_rev it was
 * made on, so a draft changed on another screen is never written over (the
 * screen offers to load it again). The server answers what stops the draft
 * from being published; those boxes are outlined and the list of problems
 * leads to them. Publishing is a question the person answers.
 *
 * The outline view lists the boxes in the order of their arrows with all of
 * their settings and "Connect to..." controls: everything the canvas does,
 * without dragging, for phones (it is the default under 768 px) and for
 * screen readers. Somebody who may only run a flow sees it read-only.
 *
 * A live flow is run from the toolbar (a question first, then one start: the
 * request carries a token kept until an answer says what became of it, so a
 * double click or a request sent again starts one run). "Flow runs" lists the
 * runs in the side panel; a run opened there is drawn on the canvas as it
 * went: the graph of the version it follows, each box with its state as a
 * mark and a word, a waiting task box with a link to its task. Nothing can be
 * changed while a run is shown; the draft and the editing tools come back when
 * it is closed, and a change still on its way is saved meanwhile. An open run
 * is read again on a timer that slows while nothing changes and stops once the
 * run ends or the tab is hidden; what changed is told to screen readers.
 *
 * A flow is shared from the "⋯" menu (includes/workspace/flow_shares.php):
 * its owner sees whom it is shared with, changes a person's level (view, run,
 * edit), takes a share back, and adds people (the people picker the note
 * share uses) or a channel; everybody else who reaches the flow sees the same
 * list read-only. A flow shared with the person is listed under "Shared with
 * me" with what they may do with it. A person shared at edit edits the graph
 * as its owner does, but the home channel and deleting stay the owner's.
 *
 * window.PGWsFlow.embed(host, boot) draws one flow read-only in another
 * place of the Workspace (a flow draft's card in a channel): the canvas
 * without its chrome, one at a time (embed()).
 *
 * window.PGWsFlow.mount(root, boot, options) draws the editor into any
 * element (one flow alone with options.single, for a layer over a channel)
 * and gives { destroy(), flush() }; start() is mount() on the address.
 *
 * window.PGWsFlow.drafts lets the Assistant column show a flow it drafted on
 * the Flows screen's canvas: here() (this is that screen), free() (nothing
 * on it waits to be saved or read), leave() (saves, asking when it cannot)
 * and show(id, notes).
 *
 * assets/js/workspace.js starts it (window.PGWsFlow.start()) with the team
 * it has loaded and lends it its helpers through window.PGWsKit. Every text
 * comes from the #ws-config block (ws_flow_js_strings()); names and texts
 * the people wrote are written with textContent.
 *
 * Served minified as assets/js/workspace_flow.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The canvas core (assets/js/pg_graph_canvas.js): the grid, the
    // geometry helpers, the undo history and the viewport. A flow box is a
    // card of its own size, handed to the core by the adapter's size().
    var G = window.PGGraphCanvas;
    var GRID = G.GRID;
    var BOX_W = 196;
    var BOX_H = 72;
    // The free gap kept between a chosen box and the card over the canvas.
    var CARD_GAP = 24;
    // The label of each kind of template setting (ws_flow_template_setting_types()).
    var SETTINGS = { channel: 'fl_tpl_set_channel', person: 'fl_tpl_set_person', time: 'fl_tpl_set_time', url: 'fl_tpl_set_url', address: 'fl_tpl_set_address', table: 'fl_tpl_set_table', text: 'fl_tpl_set_text',
        page: 'fl_records_page', group: 'fl_tpl_set_group', subject: 'fl_email_subject', day: 'fl_tpl_set_day', form: 'fl_tpl_set_form', cells: 'fl_tpl_set_cells', roles: 'fl_tpl_set_roles', place: 'fl_tpl_set_place' };
    var SAVE_DELAY = 1500;
    // Browsers refuse a keepalive request body over 64 KiB; the action and
    // the token ride on top of the draft.
    var KEEPALIVE_BYTES = 60000;
    // While a box's settings are typed in, the data threads, the outline's
    // reads and the undo step wait until no key came for SETTLE_DELAY ms
    // (settle()): in a big flow each of them takes longer than a keystroke.
    var SETTLE_DELAY = 200;
    // The recipes of the flow window's bar (drawBar()): the one filled
    // button, quiet ones beside it, icon buttons for the tools.
    var BAR_FILL = 'pg-button pg-button-fill pg-button-sm';
    var BAR_QUIET = 'pg-button pg-button-quiet pg-button-sm';
    var BAR_ICON = 'pg-icon-button';

    // An open run is read again after POLL_FIRST ms, then each look that
    // finds nothing new waits POLL_GROW times longer, up to POLL_MAX; a
    // look that got no answer waits twice as long each time, up to
    // POLL_FAIL_MAX, and one the server refused is not made again
    // (pollFailed()). The screen's ws_tick, which
    // carries the runs on, is sent at most once in TICK_GAP ms.
    var POLL_FIRST = 2000;
    var POLL_GROW = 1.5;
    var POLL_MAX = 30000;
    var POLL_FAIL_MAX = 60000;
    var TICK_GAP = 20000;

    // How a run and a box of it stand (ws_flow_run_statuses(),
    // ws_flow_step_statuses()): the word and the mark beside the colour.
    var RUN_STATES = {
        running: ['fl_run_running', 'bi-arrow-repeat'],
        waiting: ['fl_run_waiting', 'bi-hourglass-split'],
        done: ['fl_run_done', 'bi-check-circle-fill'],
        failed: ['fl_run_failed', 'bi-x-octagon-fill'],
        cancelled: ['fl_run_cancelled_state', 'bi-slash-circle'],
        left: ['fl_run_left_state', 'bi-box-arrow-right']
    };
    var STEP_STATES = {
        ready: ['fl_step_ready', 'bi-hourglass'],
        running: ['fl_step_running', 'bi-arrow-repeat'],
        waiting: ['fl_step_waiting', 'bi-hourglass-split'],
        done: ['fl_step_done', 'bi-check-circle-fill'],
        failed: ['fl_step_failed', 'bi-x-octagon-fill'],
        skipped: ['fl_step_skipped', 'bi-skip-forward'],
        none: ['fl_step_none', 'bi-circle']
    };

    // What each kind of box is (its line icon is FLOW_ICONS[kind] of
    // workspace.js, K.flowIcon()): its name, its group (start,
    // values, logic, people, message or system, which gives its colour:
    // --wsf-kind of .wsf-group-<group> in backend.src.css), whether an arrow
    // may lead into it, and the outcomes an arrow may leave it on (the first
    // is the one a new arrow takes), as ws_flow_kinds() has them.
    var KINDS = {
        manual: { name: 'fl_kind_manual', group: 'start', into: false, out: ['next'] },
        schedule: { name: 'fl_kind_schedule', group: 'start', into: false, out: ['next'] },
        event: { name: 'fl_kind_event', group: 'start', into: false, out: ['next'] },
        join: { name: 'fl_kind_join', group: 'start', into: false, out: ['next'] },
        row: { name: 'fl_kind_row', group: 'start', into: false, out: ['next'] },
        no_order: { name: 'fl_kind_no_order', group: 'start', into: false, out: ['next'] },
        web: { name: 'fl_kind_web', group: 'start', into: false, out: ['next'] },
        mention: { name: 'fl_kind_mention', group: 'start', into: false, out: ['next'] },
        task: { name: 'fl_kind_task', group: 'people', into: true, out: ['done', 'cancelled', 'timeout'] },
        post: { name: 'fl_kind_post', group: 'message', into: true, out: ['done', 'failed'] },
        email: { name: 'fl_kind_email', group: 'message', into: true, out: ['done', 'failed'] },
        sms: { name: 'fl_kind_sms', group: 'message', into: true, out: ['done', 'failed'] },
        whatsapp: { name: 'fl_kind_whatsapp', group: 'message', into: true, out: ['done', 'failed'] },
        notify: { name: 'fl_kind_notify', group: 'message', into: true, out: ['done', 'failed'] },
        task_open: { name: 'fl_kind_task_open', group: 'people', into: true, out: ['done', 'failed'] },
        webhook: { name: 'fl_kind_webhook', group: 'system', into: true, out: ['done', 'failed'] },
        web_check: { name: 'fl_kind_web_check', group: 'system', into: true, out: ['done', 'failed'] },
        task_digest: { name: 'fl_kind_task_digest', group: 'people', into: true, out: ['done', 'failed'] },
        report: { name: 'fl_kind_report', group: 'message', into: true, out: ['done', 'failed'] },
        checkin: { name: 'fl_kind_checkin', group: 'people', into: true, out: ['done', 'failed'] },
        start_action: { name: 'fl_kind_start_action', group: 'system', into: true, out: ['done', 'failed'] },
        start_flow: { name: 'fl_kind_start_flow', group: 'system', into: true, out: ['done', 'failed'] },
        change: { name: 'fl_kind_change', group: 'system', into: true, out: ['done', 'failed'] },
        lead: { name: 'fl_kind_lead', group: 'people', into: true, out: ['done', 'failed'] },
        mcp: { name: 'fl_kind_mcp', group: 'system', into: true, out: ['done', 'failed', 'rejected', 'expired', 'withdrawn'] },
        row_add: { name: 'fl_kind_row_add', group: 'system', into: true, out: ['done', 'failed'] },
        row_set: { name: 'fl_kind_row_set', group: 'system', into: true, out: ['done', 'failed'] },
        row_get: { name: 'fl_kind_row_get', group: 'system', into: true, out: ['done', 'failed'] },
        rows_get: { name: 'fl_kind_rows_get', group: 'system', into: true, out: ['done', 'failed'] },
        record_get: { name: 'fl_kind_record_get', group: 'system', into: true, out: ['done', 'failed'] },
        records_find: { name: 'fl_kind_records_find', group: 'system', into: true, out: ['done', 'failed'] },
        list_records: { name: 'fl_kind_list_records', group: 'system', into: true, out: ['done', 'failed'] },
        contact_group: { name: 'fl_kind_contact_group', group: 'system', into: true, out: ['done', 'failed'] },
        // A classifying Pinegrap AI box leaves on its named outcomes instead
        // (kindOf(), ws_step_ai_arrow_outcomes()).
        ai: { name: 'fl_kind_ai', group: 'system', into: true, out: ['done', 'failed'] },
        agent: { name: 'fl_kind_agent', group: 'system', into: true, out: ['done', 'failed'] },
        // An assistant's job leaves on how the job ended
        // (ws_step_assist_outcomes()).
        // Pinegrap AI writes a post where the site keeps its posts
        // (flow_post_box.php).
        write_post: { name: 'fl_kind_write_post', group: 'assist', into: true, out: ['done', 'failed'] },
        assist: { name: 'fl_kind_assist', group: 'assist', into: true, out: ['changed', 'nothing', 'question', 'partial', 'rejected', 'failed'] },
        approval: { name: 'fl_kind_approval', group: 'people', into: true, out: ['approved', 'rejected', 'expired', 'withdrawn', 'failed'] },
        condition: { name: 'fl_kind_condition', group: 'logic', into: true, out: ['yes', 'no'] },
        // A split leaves on each of its arms, by its place (kindOf(),
        // ws_flow_split_arrow_outcomes()).
        split: { name: 'fl_kind_split', group: 'logic', into: true, out: ['arm_1', 'arm_2'] },
        delay: { name: 'fl_kind_delay', group: 'logic', into: true, out: ['done'] },
        // A variable of the flow set, or added to (flow_set_variable.php).
        set_variable: { name: 'fl_kind_set_variable', group: 'logic', into: true, out: ['done', 'failed'] },
        end: { name: 'fl_kind_end', group: 'logic', into: true, out: [] },
        // A loop: the boxes the each arrow of a For each box leads into run
        // once per item, up to its End for each box (`loop` as the server's).
        for_each: { name: 'fl_kind_for_each', group: 'logic', into: true, out: ['each', 'failed'], loop: 'start' },
        for_each_end: { name: 'fl_kind_for_each_end', group: 'logic', into: true, out: ['done'], loop: 'end' },
        // A value box: no arrows, its values reach the boxes through threads.
        constants: { name: 'fl_kind_constants', group: 'values', into: false, out: [], pure: true },
        value: { name: 'fl_kind_value', group: 'values', into: false, out: [], pure: true }
    };

    // What an arrow is taken on, as its box says it.
    var OUTCOMES = {
        done: 'fl_on_done',
        cancelled: 'fl_on_cancelled',
        failed: 'fl_on_failed',
        yes: 'fl_on_yes',
        no: 'fl_on_no',
        approved: 'fl_on_approved',
        rejected: 'fl_on_rejected',
        expired: 'fl_on_expired',
        withdrawn: 'fl_on_withdrawn',
        timeout: 'fl_on_timeout',
        each: 'fl_on_each',
        other: 'fl_on_other',
        changed: 'fl_on_changed',
        nothing: 'fl_on_nothing',
        question: 'fl_on_question',
        partial: 'fl_on_partial',
        always: 'fl_on_always'
    };

    // What a share lets its holder do (ws_flow_share_levels()), lowest first.
    var LEVELS = {
        view: 'fl_level_view',
        run: 'fl_level_run',
        edit: 'fl_level_edit'
    };

    // What the palette adds: every kind but those no new box is made of
    // (ws_flow_kinds_not_offered(): start_action), which a flow holding one
    // keeps and changes.
    var PALETTE = [
        ['manual', 'fl_add_manual'],
        ['schedule', 'fl_kind_schedule'],
        ['event', 'fl_kind_event'],
        ['join', 'fl_kind_join'],
        ['row', 'fl_kind_row'],
        ['no_order', 'fl_kind_no_order'],
        ['web', 'fl_kind_web'],
        ['mention', 'fl_kind_mention'],
        ['task', 'fl_add_task'],
        ['condition', 'fl_kind_condition'],
        ['split', 'fl_kind_split'],
        ['delay', 'fl_kind_delay'],
        ['set_variable', 'fl_kind_set_variable'],
        ['for_each', 'fl_kind_for_each'],
        ['for_each_end', 'fl_kind_for_each_end'],
        ['post', 'fl_add_post'],
        ['email', 'fl_add_email'],
        ['sms', 'fl_kind_sms'],
        ['whatsapp', 'fl_kind_whatsapp'],
        ['notify', 'fl_kind_notify'],
        ['task_open', 'fl_kind_task_open'],
        ['webhook', 'fl_kind_webhook'],
        ['web_check', 'fl_kind_web_check'],
        ['task_digest', 'fl_kind_task_digest'],
        ['report', 'fl_kind_report'],
        ['checkin', 'fl_kind_checkin'],
        ['start_flow', 'fl_kind_start_flow'],
        ['change', 'fl_kind_change'],
        ['lead', 'fl_kind_lead'],
        ['mcp', 'fl_kind_mcp'],
        ['row_add', 'fl_kind_row_add'],
        ['row_set', 'fl_kind_row_set'],
        ['row_get', 'fl_kind_row_get'],
        ['rows_get', 'fl_kind_rows_get'],
        ['record_get', 'fl_kind_record_get'],
        ['records_find', 'fl_kind_records_find'],
        ['list_records', 'fl_kind_list_records'],
        ['contact_group', 'fl_kind_contact_group'],
        ['ai', 'fl_kind_ai'],
        ['agent', 'fl_kind_agent'],
        ['write_post', 'fl_kind_write_post'],
        ['assist', 'fl_kind_assist'],
        ['approval', 'fl_kind_approval'],
        ['end', 'fl_add_end'],
        ['constants', 'fl_kind_constants'],
        ['value', 'fl_kind_value']
    ];

    // The flow list's filter chips: every flow, the four ways to start,
    // and the drafts.
    var CHIPS = [
        ['', 'fl_chip_all'],
        ['time', 'fl_chip_time'],
        ['manual', 'fl_chip_manual'],
        ['event', 'fl_chip_event'],
        ['join', 'fl_chip_join'],
        ['draft', 'fl_chip_draft']
    ];

    // The palette's groups in their order, with their headings. The End box
    // is a group of its own here (paletteGroupOf()); on the canvas it keeps
    // the logic group's colour.
    var PALETTE_GROUPS = [
        ['start', 'fl_group_start'],
        ['message', 'fl_group_message'],
        ['people', 'fl_group_people'],
        ['assist', 'fl_group_assist'],
        ['logic', 'fl_group_logic'],
        ['records', 'fl_group_records'],
        ['system', 'fl_group_system'],
        ['end', 'fl_add_end'],
        ['values', 'fl_group_values']
    ];

    // The palette's sections in the order a flow is built: what starts it,
    // the steps after it, what ends it, and the value boxes, which stand
    // outside the order (no arrow joins them). Each: its key, its number
    // ('' for none), its heading, its hint and its groups.
    var PALETTE_STAGES = [
        ['first', '1', 'fl_stage_first', 'fl_stage_first_hint', ['start']],
        ['steps', '2', 'fl_stage_steps', 'fl_stage_steps_hint', ['message', 'people', 'assist', 'logic', 'records', 'system']],
        ['last', '3', 'fl_stage_last', 'fl_stage_last_hint', ['end']],
        ['aside', '', 'fl_stage_aside', 'fl_stage_aside_hint', ['values']]
    ];

    // The boxes listed under Records and tables in the palette; on the
    // canvas they keep the system group's colour (KINDS).
    var PALETTE_RECORDS = ['change', 'contact_group', 'record_get', 'records_find', 'list_records', 'row_add', 'row_get', 'row_set', 'rows_get'];

    // The palette's groups folded at first: the steps used less often and
    // the values.
    var PALETTE_FOLDED = { assist: true, logic: true, records: true, system: true, values: true };

    // The add rail's group buttons (drawPaletteRail()) in the palette's
    // order, each with the line icon of a box of its group: each opens the
    // list at its group. Start and End are found under "+".
    var RAIL_GROUPS = [
        ['message', 'post'],
        ['people', 'checkin'],
        ['assist', 'assist'],
        ['logic', 'condition'],
        ['records', 'row_get'],
        ['system', 'webhook'],
        ['values', 'constants']
    ];

    // The add list at an arrow (board B1): the three kinds offered first by
    // the box before, a fixed table (no use is counted). Each row lists one
    // more kind, taken when one of the three is not offered to the person.
    var OFTEN_NEXT = {
        message: ['delay', 'condition', 'task', 'email'],
        delay: ['condition', 'post', 'task', 'email'],
        other: ['delay', 'condition', 'email', 'task']
    };

    // The outcomes a box takes when it fails or runs out: a box whose other
    // outcomes all have an arrow shows no "+" for these.
    var SIDE_OUTCOMES = ['failed', 'cancelled', 'timeout', 'expired', 'withdrawn'];

    // A column of the flow's layout (WS_FLOW_LAYOUT_STEP_X and _Y of
    // ws_flow_auto_layout()); a box added at an arrow whose ends stand
    // closer than INSERT_GAP moves the boxes after it one column right.
    // Top to bottom a step is a row of LAYOUT_DOWN_STEP
    // (WS_FLOW_LAYOUT_DOWN_STEP) and the gap INSERT_GAP_DOWN.
    var LAYOUT_STEP_X = 288;
    var LAYOUT_STEP_Y = 128;
    var INSERT_GAP = 260;
    var LAYOUT_DOWN_STEP = 176;
    var INSERT_GAP_DOWN = 224;

    // Where the boxes copied (Ctrl+C, Copy) are kept in the browser, so they
    // may be pasted into another flow.
    var CLIP_KEY = 'pg_flow_clip';
    // The map card (px), its clear edge, the boxes from which it shows by
    // itself, and where its choice is kept.
    var MAP = { w: 172, h: 104, pad: 6, boxes: 12 };
    var MAP_KEY = 'pg_wsf_map';
    // Under this canvas width the strip has its narrow shape (drawStrip()).
    var STRIP_NARROW = 480;
    // How long the pointer rests on an arrow before its "+" shows (ms).
    var PLUS_REST = 250;

    // The box whose line icon stands for a way to start in the flow list.
    var START_BOXES = { time: 'schedule', manual: 'manual', event: 'event', join: 'join', web: 'web' };

    var K = null;
    var CFG = {};
    var FL = {};
    var BOOT = {};
    var t = null;
    var el = null;
    var uid = 0;
    // The window and document listeners are added once (bindWindow()) and
    // do nothing while no editor is mounted.
    var windowBound = false;

    var state = {
        flows: [],
        flow: null,         // the flow open: its brief, version, problems
        graph: null,        // what is drawn: the draft, or the live graph read-only
        edit: false,
        problems: [],
        warnings: [],       // what may be published but a reader should know
        selected: null,     // { type: node | edge, id }
        addAt: null,        // the add list's place: { edge } an arrow's index, or { from, on, point } after a box
        addQuery: '',       // its search
        addGroup: '',       // its group chip pressed
        edgeMids: [],       // each arrow's middle on the canvas, by its index
        pop: '',            // the bar's window open: '', flow (the name's) or problems
        popFlow: null,      // the flow that window belongs to
        view: { x: 40, y: 40, k: 1 },
        outline: false,
        threads: true,      // the data threads shown (the "Data threads" toggle)
        binding: null,      // a thread on its way: { from, token } until a field takes it
        dotTap: null,       // the last tap on a value dot, for the second
        dirty: false,
        changes: 0,         // counts every change, to tell one made while a request ran
        history: null,      // the open flow's steps for undo and redo (historyOf())
        saving: null,
        leaveSent: -1,      // state.changes a keepalive save carried while its answer was lost
        saveTimer: 0,
        settleTimer: 0,     // settle() once the typing pauses
        settleHistory: false,
        settleThreads: false,
        arriving: 0,        // the timer that opens a placed template's setup panel
        saveError: '',
        conflict: '',
        refocus: '',
        listing: false,     // the flow list shown full width, no flow open
        chip: '',           // the flow list's chip: a way to start, 'draft', '' for all
        query: '',          // what the flow list is searched for
        paletteQuery: '',   // what the palette is searched for
        paletteFolded: null, // the palette's groups folded by the person (PALETTE_FOLDED at first)
        paletteChange: false, // the start kinds unfolded under the start's "Change"
        paletteOver: false, // the panel opened over the canvas from its rail on a narrow window
        sideTab: 'settings', // the chosen box's tab: settings, links or try
        sideTabFlow: null,  // the flow sideTab was chosen in
        closing: false,     // Close giving its box the focus, not choosing it
        tap: null,
        panel: '',          // 'runs' while the side panel lists the runs
        section: '',        // 'action' while a scheduled action is drawn read-only, 'templates' in the gallery
        galleryInto: null,  // the flow the gallery was opened to fill, null for a new one
        scheduled: null,    // the scheduled actions the list ends with: refused (count)
        runs: { flow: 0, items: [], next: null, loading: false, error: '' }, // error: why the last load failed
        run: null,          // the run shown on the canvas (ws_flow_run_get)
        trial: null,        // the draft tried from its start (ws_flow_trial), nothing kept
        counts: null,       // a live flow's counts over its boxes (ws_flow_counts), the pill chosen
        stash: null,        // what the run view put aside: the draft, selection, view, edit
        starting: false,    // a start is being asked or sent
        startToken: null,   // { flow, value } kept until a start is answered
        opening: {},        // run ids whose ws_flow_run_get from the list is on its way
        openSeq: 0,         // the run asked for last; an older answer is not shown
        // busy: the id of the run a look is on its way for; note: why the
        // run shown is not being read ({ lost, text }), null while it is.
        poll: { timer: 0, delay: POLL_FIRST, busy: 0, note: null },
        flagPoll: { timer: 0, delay: POLL_FIRST, run: 0, busy: 0, lost: 0 },
        tickAt: 0,
        share: null,        // the Share dialog open: { flow, data (ws_flow_shares), busy }
        // A patch of Pinegrap AI opened onto the flow (ws_flow_ai_marks()):
        // { change, boxes: { id: 'added' | 'changed' }, order: [id] }, null
        // when none or the viewer hid its marks.
        marks: null,
        // A flow an assistant just drafted in its talk (draftShow()):
        // { flow, notes }, null once hidden or another flow is shown.
        sketch: null,
        // An editor mounted on this page (mount(), start()); while it runs no
        // drawing is embedded elsewhere, as both would share this state.
        screen: false,
        // The editor mounted: { root, single, onClose, instance }, null when
        // none. single: one flow in a layer over another screen (mount()).
        mounted: null,
        // The drawing embedded elsewhere (embed()): its instance, null when
        // none; tries holds each box's dry run by its id ({ said, failed }).
        embed: null,
        tries: null
    };

    var ui = {};

    // ── Small helpers ──────────────────────────────────────────────────

    var snap = G.snap;
    var clamp = G.clamp;
    var svgEl = G.svgEl;
    var curve = G.curve;
    var freeId = G.freeId;
    var typing = G.typing;
    var bytes = G.bytes;

    // Undo and redo: the open flow's graph as JSON text before each change
    // (historyOf(), historyRecord(), historyStep() of the core).
    var historyOf = G.historyOf;
    var historyRecord = G.historyRecord;
    var historyStep = G.historyStep;

    function coord(value) {
        var limit = (FL.limits && FL.limits.coord) || 100000;

        return clamp(snap(value), -limit, limit);
    }

    function nodeById(id) {
        return state.graph.nodes.filter(function (node) { return node.id === id; })[0] || null;
    }

    function kindOf(node) {
        var kind = KINDS[node.kind] || { name: 'fl_box', into: true, out: [] };

        // A Pinegrap AI box that classifies leaves on each outcome it names,
        // by its place, then on other (ws_step_ai_arrow_outcomes()).
        if ((node.kind === 'ai') && node.config && (node.config.mode === 'classify')) {
            return { name: kind.name, group: kind.group, into: true, out: aiClasses(node.config).map(function (name, index) { return 'class_' + (index + 1); }).concat(['other', 'failed']) };
        }

        // A split leaves on each of its arms.
        if ((node.kind === 'split') && node.config) {
            return { name: kind.name, group: kind.group, into: true, out: splitArms(node.config).map(function (arm, index) { return 'arm_' + (index + 1); }) };
        }

        return kind;
    }

    // What an arrow is taken on, in words: a classifying Pinegrap AI box's
    // outcome by the name it gives it, a split's arm by its name.
    function outcomeText(node, on) {
        var match = /^class_([1-9][0-9]?)$/.exec(on || '');
        var arm = /^arm_([1-9])$/.exec(on || '');

        if (match) {
            return aiClasses(node ? node.config : null)[parseInt(match[1], 10) - 1] || t('fl_ai_class_n', match[1]);
        }

        if (arm) {
            return (splitArms(node ? node.config : null)[parseInt(arm[1], 10) - 1] || {}).name || splitLetter(parseInt(arm[1], 10) - 1);
        }

        return t(OUTCOMES[on] || 'fl_on_done');
    }

    // The classes of a box (and of its outline entry) that give it its
    // kind's look and its group's colour; an unknown kind has no group.
    function kindClasses(kind) {
        return KINDS[kind] ? 'wsf-node-' + kind + ' wsf-group-' + KINDS[kind].group : 'wsf-node-unknown';
    }

    function person(id) {
        return (BOOT.people || []).filter(function (member) { return member.id === id; })[0] || null;
    }

    // The title as written: a task's, a wait-for-task's and an approval's
    // from its settings, which may hold values ({{node.<id>.<field>}}).
    function rawTitle(node) {
        return ((node.kind === 'task') || (node.kind === 'task_open') || (node.kind === 'approval')) ? (node.config.title || node.label || '') : (node.label || '');
    }

    // The title as the canvas, the outline, the Connect to lists and a run
    // name the box: in a run the title of the task it opened; else each
    // value as the value picker names it (the box giving it › the value),
    // or, for a value no box of the flow gives, the box's kind name in place
    // of the whole title.
    function titleOf(node) {
        var title = rawTitle(node);
        var step = (title.indexOf('{{') === -1) ? null : stepOf(node.id);

        if (step && step.title) {
            return step.title;
        }

        return (title.indexOf('{{') === -1) ? title : (namedTitle(title) || t(kindOf(node).name));
    }

    // A title's values by name, '' when one of them is given by no box. The
    // box giving a value is named by its own title only when that holds no
    // value, so two titles naming each other's values read each other once.
    function namedTitle(title) {
        var named = true;
        var out = title.replace(VALUE_TOKEN, function (token, id) {
            var from = id ? nodeById(id) : state.graph.nodes.filter(function (other) { return !kindOf(other).into && !kindOf(other).pure; })[0];
            var value = from ? boxValues(from).filter(function (item) { return item.token === tokenBare(token); })[0] : null;
            var own = from ? rawTitle(from) : '';

            if (!value) {
                named = false;
                return token;
            }

            return '[' + (((own === '') || (own.indexOf('{{') !== -1)) ? t(kindOf(from).name) : own) + ' › ' + value.label + ']';
        });

        return named ? out : '';
    }

    function nameOf(node) {
        return titleOf(node) || t(kindOf(node).name);
    }

    function announce(text) {
        canvas.announce(text);
    }

    // The flow is the person's to change, whether or not a run is shown
    // meanwhile: its draft keeps being saved.
    function drafting() {
        return !!(state.flow && (state.flow.access === 'edit'));
    }

    // The draft: what is drawn, or what the run view put aside.
    function draftOf() {
        return state.stash ? state.stash.graph : state.graph;
    }

    // A moment of a run (ISO 8601 in UTC, or milliseconds) in the site's
    // zone, as pg_short_time_text() writes it: "22.12.2026 12:45", or
    // "12/22/2026 12:45 PM" on a site with the month first and the 12-hour
    // clock. The order and the clock are those the page's date picker was
    // given (get_date_picker_format()); the day first and 24 hours when it
    // has none. A zone the browser does not know falls back to its own.
    function when(iso) {
        var date = iso ? new Date(iso) : null;
        var picker = ((typeof datetimepicker_options === 'object') && datetimepicker_options) || {};
        var shape = { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' };
        var at = {};
        var format;
        var hour;

        if (!date || isNaN(date.getTime())) {
            return '';
        }

        try {
            format = new Intl.DateTimeFormat('en-GB', Object.assign({ timeZone: CFG.timezone || undefined }, shape));
        } catch (error) {
            format = new Intl.DateTimeFormat('en-GB', shape);
        }

        format.formatToParts(date).forEach(function (part) {
            at[part.type] = part.value;
        });
        hour = parseInt(at.hour, 10);

        return ((String(picker.dateFormat || '').charAt(0) === 'm') ? at.month + '/' + at.day + '/' : at.day + '.' + at.month + '.') + at.year + ' '
            + ((String(picker.timeFormat || '').charAt(0) === 'h') ? ((hour % 12) || 12) + ':' + at.minute + ((hour < 12) ? ' AM' : ' PM') : at.hour + ':' + at.minute);
    }

    function personName(id) {
        return person(id) ? person(id).name : '#' + id;
    }

    // Who started a run: a person, or nobody (0) for one an event, a time,
    // a web address or another flow began.
    function startedBy(run) {
        return run.started_by ? t('fl_run_by', personName(run.started_by)) : t('fl_run_alone');
    }

    // The graph as the editor keeps it: every part there, a box's settings
    // an object, the notes and frames in their kept shape.
    function graphOf(source) {
        var graph = { v: 1, nodes: [], edges: [], notes: [], frames: [], leave: [] };

        (source && source.nodes || []).forEach(function (node) {
            var config = (node.config && !Array.isArray(node.config)) ? JSON.parse(JSON.stringify(node.config)) : {};

            graph.nodes.push({ id: String(node.id || ''), kind: String(node.kind || ''), label: String(node.label || ''), x: +node.x || 0, y: +node.y || 0, config: config });
        });

        (source && source.edges || []).forEach(function (edge) {
            var kept = { from: String(edge.from || ''), to: String(edge.to || ''), on: String(edge.on || '') };

            // An arrow that leads back keeps its count (ws_flow_graph_normalize()):
            // 0 while none is given, for the graph check to name.
            if ((edge.back !== undefined) && (edge.back !== null) && (edge.back !== '') && (edge.back !== false)) {
                kept.back = /^[0-9]+$/.test(String(edge.back)) ? parseInt(edge.back, 10) : 0;
            }

            graph.edges.push(kept);
        });

        ((source && Array.isArray(source.notes)) ? source.notes : []).forEach(function (note) {
            graph.notes.push({ id: String(note.id || ''), text: String(note.text || ''), x: +note.x || 0, y: +note.y || 0,
                w: +note.w || 0, h: +note.h || 0, by: String(note.by || ''), day: String(note.day || '') });
        });

        ((source && Array.isArray(source.frames)) ? source.frames : []).forEach(function (frame) {
            graph.frames.push({ id: String(frame.id || ''), name: String(frame.name || ''), x: +frame.x || 0, y: +frame.y || 0,
                w: +frame.w || 0, h: +frame.h || 0, folded: frame.folded === true });
        });

        ((source && Array.isArray(source.leave)) ? source.leave : []).forEach(function (rule) {
            graph.leave.push({ event: String((rule && rule.event) || '') });
        });

        // The flow's variables (ws_flow_variables_normalize()), kept only
        // when there are some.
        if (source && Array.isArray(source.variables) && source.variables.length) {
            graph.variables = source.variables.map(function (item) {
                return { name: String((item && item.name) || ''), kind: (item && (item.kind === 'text')) ? 'text' : 'number', start: String((item && (item.start !== undefined)) ? item.start : '') };
            });
        }

        // Top to bottom is a key of the graph (ws_flow_graph_normalize());
        // left to right is no key.
        if (source && (source.layout === 'down')) {
            graph.layout = 'down';
        }

        return graph;
    }

    // The boxes in the order of their arrows: the start first, then each box
    // once every box before it is placed; ties and loops by their place.
    function orderedNodes() {
        var nodes = state.graph.nodes;
        var into = {};
        var next = {};
        var byPlace = function (a, b) {
            return ((a.kind === 'manual') ? 0 : 1) - ((b.kind === 'manual') ? 0 : 1) || (a.y - b.y) || (a.x - b.x);
        };

        nodes.forEach(function (node) {
            into[node.id] = 0;
            next[node.id] = [];
        });

        state.graph.edges.forEach(function (edge) {
            if ((into[edge.to] !== undefined) && next[edge.from] && (edge.from !== edge.to) && !leadsBack(edge) && (next[edge.from].indexOf(edge.to) === -1)) {
                next[edge.from].push(edge.to);
                into[edge.to]++;
            }
        });

        var ready = nodes.filter(function (node) { return into[node.id] === 0; }).sort(byPlace);
        var out = [];

        while (ready.length) {
            var node = ready.shift();

            out.push(node);
            next[node.id].forEach(function (id) {
                if (--into[id] === 0) {
                    ready.push(nodeById(id));
                }
            });
            ready.sort(byPlace);
        }

        return out.concat(nodes.filter(function (node) { return out.indexOf(node) === -1; }).sort(byPlace));
    }

    // ── Arrows that lead back ──────────────────────────────────────────

    // Whether an arrow leads back to a box before it (flow_returns.php): it
    // keeps a count, 0 while none is given. Such an arrow orders no box.
    function leadsBack(edge) {
        return !!edge && (edge.back !== undefined);
    }

    // The boxes reached from box `id` over arrows that lead on, never
    // going on from `stop`; with the box itself.
    function reachedFrom(edges, id, stop) {
        var seen = {};
        var queue = [id];

        seen[id] = true;

        while (queue.length) {
            var at = queue.shift();

            if (at === stop) {
                continue;
            }

            edges.forEach(function (edge) {
                if ((edge.from === at) && !leadsBack(edge) && !seen[edge.to]) {
                    seen[edge.to] = true;
                    queue.push(edge.to);
                }
            });
        }

        return seen;
    }

    // Whether an arrow from box `from` to box `to` would lead back: `to`
    // comes before `from` (the arrows that lead on go from it to `from`).
    function wouldLeadBack(edges, from, to) {
        return (from !== to) && !!reachedFrom(edges, to, from)[from];
    }

    // The arrows of a graph that lead back, as ws_flow_returns() lists
    // them: each with its place in edges, its count (0 while none is given)
    // and the boxes it runs again, its end first (none when its end does
    // not lead to its start). Pure.
    function flowReturns(edges) {
        var out = [];

        (edges || []).forEach(function (edge, index) {
            if (!leadsBack(edge)) {
                return;
            }

            var seen = reachedFrom(edges, edge.to, edge.from);

            out.push({ edge: index, from: edge.from, to: edge.to, on: edge.on, times: (+edge.back > 0) ? +edge.back : 0, boxes: seen[edge.from] ? Object.keys(seen) : [] });
        });

        return out;
    }

    // The return arrow that runs box `id` again, null for none: the first
    // whose boxes hold it, as a run walks them (ws_flow_returns_walked()).
    function returnOf(id, edges) {
        return flowReturns(edges || state.graph.edges).filter(function (item) { return item.times > 0 && item.boxes.indexOf(id) !== -1; })[0] || null;
    }

    // "↺ 3" on a return arrow's pill; "↺ ?" while it has no count.
    function backPill(edge) {
        return '\u21ba ' + ((+edge.back > 0) ? String(+edge.back) : '?');
    }

    // An arrow that leads back in words: "then back to <box>, at most 3
    // times", or that it still needs its count.
    function backLine(edge) {
        var to = nodeById(edge.to);
        var name = to ? nameOf(to) : edge.to;

        return (+edge.back > 0) ? t('fl_back_line', name, String(+edge.back)) : t('fl_back_line_none', name);
    }

    // The count of a return arrow: "At most [n] times", 1 to
    // WS_FLOW_BACK_MAX, required. Typing folds into one undo step; the
    // arrow's pill follows at once.
    function backCount(edge, refocus) {
        var input = el('input', 'pg-input pg-input-sm wsf-number wsf-back-count');

        input.type = 'number';
        input.min = '1';
        input.max = String(BACK_MAX);
        input.step = '1';
        input.required = true;
        input.value = (+edge.back > 0) ? String(+edge.back) : '';
        input.disabled = !state.edit;
        input.setAttribute('data-refocus', refocus);
        input.setAttribute('aria-invalid', (+edge.back > 0) ? 'false' : 'true');
        input.addEventListener('input', function () {
            var value = parseInt(input.value, 10);

            edge.back = (value > 0) ? Math.min(BACK_MAX, value) : 0;
            input.setAttribute('aria-invalid', (edge.back > 0) ? 'false' : 'true');
            changed(false);
            drawEdges();
        });
        // Left, the field shows the count kept (99 is kept as BACK_MAX).
        input.addEventListener('change', function () {
            input.value = (edge.back > 0) ? String(edge.back) : '';
        });

        return input;
    }

    // The count's row: "At most", the number, "times".
    function backCountRow(edge, refocus) {
        var row = el('div', 'wsf-back-row');
        var input = backCount(edge, refocus);
        var label = el('label', 'pg-field-label mb-0', t('fl_back_at_most'));

        label.htmlFor = input.id = 'wsf-f' + (++uid);
        row.appendChild(label);
        row.appendChild(input);
        row.appendChild(el('span', 'small', t('fl_back_times')));

        return row;
    }

    // Who a task box goes to, in words.
    function ruleLabel(rule) {
        var match = /^(department|user):([0-9]+)$/.exec(rule || '');

        if (rule === 'creator') {
            return t('fl_assign_creator');
        }

        if (rule === 'department_lead') {
            return t('tpl_assign_lead');
        }

        if (rule === 'event_person') {
            return t('fl_assign_event_person');
        }

        if (match && (match[1] === 'department')) {
            var department = (BOOT.departments || []).filter(function (item) { return item.id === +match[2]; })[0];

            return t('tpl_assign_dept', department ? department.name : '#' + match[2]);
        }

        if (match) {
            return person(+match[2]) ? person(+match[2]).name : '#' + match[2];
        }

        return t('tpl_assign_none');
    }

    // What the step boxes choose from (ws_flow_js_config()).
    function stepLists() {
        var steps = FL.steps || {};

        return {
            metrics: steps.metrics || [],
            digest: steps.digest_only || {},
            targets: steps.targets || [],
            changes: steps.changes || {},
            records: steps.records || {},
            operators: steps.operators || {},
            counts: steps.counts || [],
            repeats: steps.repeats || {},
            events: steps.events || null,
            tables: steps.tables || [],
            task_fields: steps.task_fields || {},
            where: steps.where || { operators: {}, types: {}, most: 10, limit: 50 },
            reads: steps.reads || [],
            groups: steps.groups || [],
            no_order: !!steps.no_order,
            ai: !!steps.ai,
            posts: steps.posts || [],
            posts_why: steps.posts_why || null,
            sms: !!steps.sms,
            whatsapp: steps.whatsapp || null,
            agents: steps.agents || [],
            assist: steps.assist || null,
            mcp: steps.mcp || [],
            // Why a list is empty and what is said of a chosen value it does
            // not hold, by list (ws_flow_lists_form()).
            lists: steps.lists || {},
            // The shop's currency, beside its amounts (shopMoney()).
            currency: steps.currency || ''
        };
    }

    // Up to two names, then how many more.
    function peopleText(ids) {
        var people = ids.map(function (id) { return person(id) ? person(id).name : '#' + id; });

        return (people.length > 2) ? t('fl_people_more', people.slice(0, 2).join(', '), people.length - 2) : people.join(', ');
    }

    // Whether a start on a shipment hears one without a tracking number too,
    // in words, or the days before the last day of access one waits for; ''
    // for every other box.
    function startNote(node) {
        var events = (node.kind === 'event') ? stepLists().events : null;
        var info = events ? events.list[node.config.event] : null;

        if (info && info.days_before) {
            return t('fl_days_before_meta', node.config.days_before || info.days_before.first);
        }

        return (info && info.untracked) ? (node.config.untracked ? info.untracked.on : info.untracked.off) : '';
    }

    // "2027-01-05" in the site's date order: 05.01.2027 or 01/05/2027. Read at
    // noon UTC and written in UTC, so no time zone moves the day.
    function siteDay(day) {
        return window.PGWsDates.text(Date.parse(day + 'T12:00:00Z') / 1000, 'date', 'UTC');
    }

    // The channel a box names, as its drawer's list says it (channelPick()):
    // none while no channel is chosen, and one the person does not read
    // named as such.
    function channelMeta(config, none) {
        var channel = (BOOT.channels || []).filter(function (item) { return (item.id === config.channel_id) && !item.archived; })[0];

        return channel ? t('fl_post_meta', channel.name) : (config.channel_id ? t('fl_share_hidden') : none);
    }

    function metaOf(node) {
        var config = node.config || {};

        if (node.kind === 'constants') {
            var names = (config.rows || []).map(function (row) { return row.key; }).filter(Boolean);

            return names.length ? names.join(', ') : t('fl_constants_none');
        }

        if (node.kind === 'value') {
            return derivedRule(config.rule).label;
        }

        if (node.kind === 'manual') {
            var subject = (FL.subjects || []).filter(function (item) { return item.key === config.subject; })[0];

            return subject ? t('fl_starts_on', subject.label) : t('fl_manual_meta');
        }

        if (node.kind === 'task') {
            var people = (config.assignees || []).map(function (id) { return person(id) ? person(id).name : '#' + id; });
            var who = people.length ? ((people.length > 2) ? t('fl_people_more', people.slice(0, 2).join(', '), people.length - 2) : people.join(', ')) : ruleLabel(config.assign);

            var meta = ((config.due_in === '') || (config.due_in === undefined) || (config.due_in === null)) ? who : t('fl_due_meta', who, config.due_in);

            return (config.timeout > 0) ? t('fl_timeout_meta', meta, config.timeout) : meta;
        }

        if (node.kind === 'post') {
            if (config.channel_id === -1) {
                return t('fl_post_meta_joined');
            }

            return channelMeta(config, t('fl_post_no_channel'));
        }

        if (node.kind === 'email') {
            return mailSubjectLine(config.subject, mailRecipientMeta(config));
        }

        if (node.kind === 'sms') {
            if (config.recipient === 'record_person') {
                return t((config.purpose === 'marketing') ? 'fl_email_person_marketing' : 'fl_email_person_info');
            }

            return config.to ? t('fl_email_meta', config.to) : t('fl_sms_no_to');
        }

        if (node.kind === 'whatsapp') {
            if (!config.template) {
                return t('fl_wa_no_template');
            }

            return (config.recipient === 'record_person') ? t('fl_email_person_info') : (config.to ? t('fl_email_meta', config.to) : t('fl_sms_no_to'));
        }

        if (node.kind === 'notify') {
            return (config.user_ids || []).length ? peopleText(config.user_ids) : t('fl_notify_nobody');
        }

        if (node.kind === 'task_open') {
            return (config.assignees || []).length ? peopleText(config.assignees) : t('fl_task_open_meta');
        }

        if ((node.kind === 'checkin') || (node.kind === 'report') || (node.kind === 'task_digest')) {
            if ((node.kind === 'task_digest') && (config.mode !== 'channel')) {
                return t('fl_digest_mine');
            }

            return channelMeta(config, (node.kind === 'report') ? (config.to || t('fl_report_nowhere')) : t('fl_post_no_channel'));
        }

        if (node.kind === 'start_flow') {
            var chained = chainTargets().filter(function (item) { return item.id === config.flow_id; })[0];

            return chained ? chained.name : (config.flow_id ? '#' + config.flow_id : t('fl_chain_none'));
        }

        if (node.kind === 'start_action') {
            var target = stepLists().targets.filter(function (item) { return item.id === config.target_id; })[0];

            return target ? target.name : (config.target_id ? '#' + config.target_id : t('fl_start_none'));
        }

        if (node.kind === 'condition') {
            return conditionMeta(config.rule || {}, node);
        }

        if (node.kind === 'delay') {
            // Its date by the value's name, as its chip reads.
            return delayText(Object.assign({}, config, { at: valueLabel(node, String(config.at || '').trim()) }));
        }

        if ((node.kind === 'for_each') && (config.mode === 'count')) {
            var times = (config.count || '').trim();

            return times ? t('fl_loop_count_meta', /^\d+$/.test(times) ? times : valueLabel(node, times)) : t('fl_loop_no_count');
        }

        if (node.kind === 'for_each') {
            return config.list ? valueLabel(node, config.list) : t('fl_loop_no_list');
        }

        if (node.kind === 'for_each_end') {
            var looped = nodeById(config.for_each || '');

            return (looped && (looped.kind === 'for_each')) ? t('fl_loop_end_meta', nameOf(looped)) : t('fl_loop_pick');
        }

        if (node.kind === 'approval') {
            var asked = channelMeta(config, t('fl_approval_no_channel'));

            return (config.channel_id && (config.approvers || []).length) ? asked + ' · ' + peopleText(config.approvers) : asked;
        }

        if (node.kind === 'schedule') {
            return config.date ? siteDay(config.date) + ' ' + window.PGWsDates.clock(config.time) + ' · ' + (stepLists().repeats[config.repeat] || '') : t('fl_when_none');
        }

        if (node.kind === 'event') {
            var events = stepLists().events;
            var happening = (events && events.list[config.event]) ? events.list[config.event].label : config.event;
            var column = (events && events.list[config.event] && events.list[config.event].per_channel && config.status)
                ? channelStages(config.channel_id).filter(function (stage) { return String(stage[0]) === String(config.status); })[0] : null;


            return happening ? [happening, column ? column[1] : '', startNote(node)].filter(Boolean).join(' · ') : t('fl_when_none');
        }

        if (node.kind === 'lead') {
            return config.private ? t('fl_lead_meta_private') : t('fl_lead_meta');
        }

        if (node.kind === 'row') {
            return rowMeta(config);
        }

        if (node.kind === 'no_order') {
            return t('fl_no_order_meta', config.days || 30);
        }

        if (node.kind === 'web') {
            return webFieldKeys(config).join(', ') || t('fl_web_meta');
        }

        if ((node.kind === 'row_add') || (node.kind === 'row_set') || (node.kind === 'row_get') || (node.kind === 'rows_get')) {
            return rowWriteMeta(node);
        }

        if (node.kind === 'record_get') {
            return recordGetMeta(node);
        }

        if (node.kind === 'records_find') {
            return recordsFindMeta(node);
        }

        if (node.kind === 'list_records') {
            return recordsMeta(node);
        }

        if (node.kind === 'contact_group') {
            return contactGroupMeta(node);
        }

        if (node.kind === 'ai') {
            return aiMeta(node);
        }

        if (node.kind === 'write_post') {
            return postBoxMeta(node);
        }

        if (node.kind === 'split') {
            return splitMeta(node);
        }

        if (node.kind === 'set_variable') {
            return setVariableMeta(node);
        }

        if (node.kind === 'agent') {
            return agentMeta(node);
        }

        if (node.kind === 'assist') {
            return assistMeta(node);
        }

        if (node.kind === 'join') {
            return channelMeta(config, t('fl_join_any'));
        }

        if (node.kind === 'mention') {
            return channelMeta(config, t('fl_mention_pick'));
        }

        if (node.kind === 'change') {
            var kind = stepLists().changes[config.record];
            var what = kind ? kind.label : (config.record || t('fl_change_none'));
            var step = state.run ? stepOf(node.id) : null;
            // In a run, the number the box changed once it has.
            var id = ((step && step.outputs) || {}).record_id || config.id;

            if (id) {
                what = /^\d+$/.test(String(id)) ? what + ' #' + id : t('fl_record_meta', what, valueLabel(node, String(id)));
            }

            return what + ((config.action === 'delete') ? ' · ' + t('fl_change_delete') : '');
        }

        if (node.kind === 'mcp') {
            var called = mcpServer(config.server_id);

            if (!config.server_id) {
                return t('fl_mcp_none');
            }

            var where = called ? '@' + called.alias : '#' + config.server_id;

            if (!config.tool) {
                return where;
            }

            if (!mcpToolAsks(config)) {
                return where + ' · ' + config.tool;
            }

            // A tool that asks first names the channel its owner is asked in.
            return where + ' · ' + config.tool + ' · ' + channelMeta(config, t('fl_approval_no_channel'));
        }

        if ((node.kind === 'webhook') || (node.kind === 'web_check')) {
            return config.url ? hostOf(config.url) : t('fl_url_none');
        }

        return (node.kind === 'end') ? t('fl_end_meta') : '';
    }

    // The host of an address, for the words, as ws_scheduled_host(): what
    // stands before and after it is not for reading. Pure.
    function hostOf(url) {
        return String(url).trim().replace(/^[a-z][a-z0-9+.-]*:\/\//i, '').split(/[\/?#\\]/)[0].split('@').pop().replace(/:.*$/, '');
    }

    // ── Start ──────────────────────────────────────────────────────────

    // The flow, the box and the run an address names (?flow=, ?box=,
    // ?run=): a draft card's "Open on the canvas", a run's card in a channel.
    function addressOptions(search) {
        return {
            flow: parseInt((/[?&]flow=([0-9]+)/.exec(search || '') || [])[1], 10) || 0,
            box: (/[?&]box=([a-z0-9_]+)(&|$)/.exec(search || '') || [])[1] || '',
            run: parseInt((/[?&]run=([0-9]+)/.exec(search || '') || [])[1], 10) || 0,
            // ?quick=1 opens the quick setup on its first stage, ?quick=<key>
            // on that recipe (Communication › Automatic sends).
            quick: (/[?&]quick=([a-z0-9_]{1,64})(&|$)/.exec(search || '') || [])[1] || ''
        };
    }

    // The Flows screen: the editor with its flow list, on what the address
    // names.
    function start(root, boot) {
        return mount(root, boot, addressOptions(window.location.search));
    }

    // The editor drawn into root, one at a time on a page (a second mount()
    // destroys the first, and an embedded drawing ends first). options:
    //   flow     the flow to open (0: the flow list, or with single the ways
    //            to start a new flow)
    //   box      a box of it to select
    //   run      a run of it to show
    //   single   one flow, in a layer over another screen: no flow list, no
    //            New flow, the address and the page's back arrow left alone;
    //            the way back to the list calls onClose
    //   onClose  called when a single editor would go back to the list (the
    //            flow deleted, or one that cannot be opened)
    //   onShow   called with { id, name } each time a flow is shown and as
    //            its name is changed (the layer's title)
    //   home     with single and no flow: the channel a new flow is made
    //            with as its home (Add › Flow in a channel's composer)
    // Returns { destroy(), flush() }, null without the Workspace kit:
    // destroy() stops the run's looks and the timers, saves what is unsaved
    // and empties root, giving the save's promise; flush() saves what is
    // unsaved and resolves true once nothing is left unsaved (false after
    // a failed save or against a newer draft).
    function mount(root, boot, options) {
        if (!window.PGWsKit || !root) {
            return null;
        }

        if (state.mounted) {
            state.mounted.instance.destroy();
        }

        if (state.embed) {
            state.embed.destroy();
        }

        options = options || {};
        K = window.PGWsKit;
        CFG = K.cfg || {};
        FL = CFG.flows || {};
        BOOT = boot || {};
        t = K.t;
        el = K.el;

        var instance = {
            destroy: function () {
                if (!state.mounted || (state.mounted.instance !== instance)) {
                    return Promise.resolve();
                }

                return unmount();
            },
            flush: function () {
                if (!state.mounted || (state.mounted.instance !== instance)) {
                    return Promise.resolve(true);
                }

                return flush().then(function () {
                    return !(state.dirty || state.saveError || state.conflict);
                });
            }
        };

        Object.keys(ui).forEach(function (key) {
            delete ui[key];
        });
        mountState();
        state.screen = true;
        state.mounted = { root: root, single: !!options.single, onClose: (typeof options.onClose === 'function') ? options.onClose : null, onShow: (typeof options.onShow === 'function') ? options.onShow : null, home: options.single ? (parseInt(options.home, 10) || 0) : 0, instance: instance, ready: !!FL.ready };
        K.clear(root);

        if (!FL.ready) {
            root.appendChild(el('div', 'alert theme-warning', t('fl_not_ready')));
            return instance;
        }

        state.outline = !!(window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches);
        state.threads = threadsShown();
        state.mapChoice = mapChosen();
        layout(root);
        bindCanvas();
        bindWindow();

        var asked = parseInt(options.flow, 10) || 0;
        var askedBox = String(options.box || '');
        var askedRun = parseInt(options.run, 10) || 0;
        var askedQuick = String(options.quick || '');

        // The flow asked for opens with its box or its run; one that cannot
        // be opened (deleted, out of reach) shows the list instead (a
        // single editor closes).
        function openAsked() {
            open(asked).then(function () {
                var box = function () {
                    if (askedBox && state.flow && (state.flow.id === asked) && nodeById(askedBox)) {
                        select({ type: 'node', id: askedBox }, { reveal: true, focus: true });
                    }
                };

                // With a run, the box is selected in the run shown (a
                // failed run's card opens on the box it failed at).
                if (askedRun && state.flow && (state.flow.id === asked)) {
                    var shown = openLastRun({ id: askedRun, flow_id: asked });

                    if (askedBox && shown) {
                        shown.then(function () {
                            if (state.run && (state.run.id === askedRun)) {
                                box();
                            }
                        });
                    }

                    return;
                }

                box();
            });
        }

        if (singleFlow()) {
            if (asked) {
                openAsked();
            } else if (FL.build) {
                showGallery(null);
            } else {
                showNone();
            }

            return instance;
        }

        K.api('ws_flow_list').then(function (data) {
            // The list read what its cell of the Workspace list counted.
            if (window.PGWsSide && window.PGWsSide.notices && (typeof data.cell_notices === 'number')) {
                window.PGWsSide.notices('flows', data.cell_notices, data.menu_notices);
            }

            if (!state.mounted || (state.mounted.instance !== instance)) {
                return;
            }

            state.flows = data.flows || [];
            state.scheduled = data.scheduled || null;
            drawList();

            // The flow the address names opens, else the flow list (an old
            // ?view=scheduled address too: the list ends with the scheduled
            // actions).
            if (asked) {
                openAsked();
            } else {
                showNone();

                // The address asked for the quick setup: it opens over the
                // list once, and the address forgets it.
                if (askedQuick && quickOffered()) {
                    setAddress('');
                    openQuick(null, (askedQuick === '1') ? '' : askedQuick);
                }
            }
        }).catch(function (error) {
            if (!state.mounted || (state.mounted.instance !== instance)) {
                return;
            }

            K.fail(error);
            showNone();
        });

        return instance;
    }

    // What one editor holds of the module's state, as a new one starts
    // (a single editor may follow the Flows screen's on a page, or another).
    function mountState() {
        state.flows = [];
        state.flow = null;
        state.graph = null;
        state.edit = false;
        state.problems = [];
        state.warnings = [];
        state.selected = null;
        state.view = { x: 40, y: 40, k: 1 };
        state.binding = null;
        state.dirty = false;
        state.history = null;
        state.saving = null;
        state.leaveSent = -1;
        state.saveError = '';
        state.conflict = '';
        state.refocus = '';
        state.listing = false;
        state.panel = '';
        state.section = '';
        state.galleryInto = null;
        state.scheduled = null;
        state.runs = { flow: 0, items: [], next: null, loading: false, error: '' };
        state.run = null;
        state.stash = null;
        state.starting = false;
        state.startToken = null;
        state.opening = {};
        state.poll = { timer: 0, delay: POLL_FIRST, busy: 0, note: null };
        state.flagPoll = { timer: 0, delay: POLL_FIRST, run: 0, busy: 0, lost: 0 };
        state.share = null;
        state.marks = null;
        state.sketch = null;
        state.tries = null;
        state.trial = null;

        if (state.counts) {
            window.clearTimeout(state.counts.timer);
        }

        state.counts = null;
    }

    // The editor taken off the page: the run's looks and the timers stop,
    // what is unsaved is sent (the promise given), the canvas and the
    // dialogs it made let go, root is emptied and the page's back arrow
    // goes. The listeners of the window stay, idle until the next mount().
    function unmount() {
        var mounted = state.mounted;
        var saved;

        stopPoll();
        window.clearTimeout(state.flagPoll.timer);
        window.clearTimeout(state.settleTimer);
        window.clearTimeout(state.arriving);
        window.clearTimeout(state.saveTimer);
        window.clearTimeout(state.counts ? state.counts.timer : 0);
        state.counts = null;
        state.settleTimer = 0;
        state.arriving = 0;
        state.saveTimer = 0;

        // A blank flow made in a single editor opened for a new one (home),
        // left as it was made, is not kept, as leaving it on the Flows
        // screen does not keep it; a flow it was opened on stays.
        if (mounted.ready && mounted.home) {
            dropUntouched();
        }

        saved = mounted.ready ? flush().catch(function () {}) : Promise.resolve();

        if (mounted.ready) {
            canvas.destroy();
        }

        [ui.shareModal, ui.templateModal].forEach(function (modal) {
            if (modal && modal.parentNode) {
                modal.parentNode.removeChild(modal);
            }
        });
        ui.shareModal = null;
        ui.templateModal = null;
        K.clear(mounted.root);

        if (!mounted.single) {
            K.viewBack(null);
        }

        state.mounted = null;
        state.screen = false;
        state.listing = false;

        return saved;
    }

    // The flow shown, told to whoever mounted the editor (onShow).
    function shownFlow(flow) {
        if (state.mounted && state.mounted.onShow) {
            state.mounted.onShow({ id: flow.id, name: flow.name });
        }
    }

    // A single editor: one flow in a layer over another screen.
    function singleFlow() {
        return !!(state.mounted && state.mounted.single);
    }

    // The page's back arrow (K.viewBack()); a single editor leaves the page's
    // arrow alone and puts its way back into its own bar.
    function viewBack(label, onBack, refocusKey) {
        if (!singleFlow()) {
            K.viewBack(label, onBack, refocusKey);
            return;
        }

        if (!label || !ui.bar) {
            return;
        }

        var back = K.lookButton('pg-button pg-button-ghost pg-button-sm', label, 'bi-arrow-left');

        back.setAttribute('data-refocus', refocusKey || 'back');
        back.addEventListener('click', onBack);
        ui.bar.appendChild(back);
    }

    // The address names the flow open (search: '?flow=<id>', '' for none),
    // so a reload opens it again; a single editor leaves the page's address
    // as it is.
    function setAddress(search) {
        if (singleFlow()) {
            return;
        }

        try {
            window.history.replaceState(null, '', window.location.pathname + search);
        } catch (error) {
            // An address that cannot be changed changes nothing else.
        }
    }

    function layout(root) {
        ui.root = root;
        ui.bar = el('nav', 'pg-toolbar navigation mb-3 wsf-bar');
        ui.bar.setAttribute('aria-label', t('fl_toolbar'));
        // The boxes a patch of Pinegrap AI added or changed, each leading to
        // its box.
        ui.marksBox = el('div', 'wsf-ai-marks d-none');
        ui.marksBox.setAttribute('role', 'region');
        ui.marksBox.setAttribute('aria-label', t('fl_ai_title'));
        // A flow an assistant drafted: check it before publishing, and what
        // the assistant said of it.
        ui.sketchBox = el('div', 'wsf-ai-marks wsf-ai-sketch d-none');
        ui.sketchBox.setAttribute('role', 'region');
        ui.sketchBox.setAttribute('aria-label', t('fl_ai_drafted_region'));
        ui.conflictBox = el('div', 'alert theme-warning d-flex flex-wrap align-items-center gap-3 py-3 d-none');
        // While a run is shown: which, and the way back to the flow.
        ui.runBox = el('div', 'wsf-run-bar d-none');
        ui.app = el('div', 'wsf-app');
        // "Add a box": the rail and the list's card, floating over the
        // canvas's top left (drawPalette()); on a phone a sheet.
        ui.palette = el('div', 'wsf-palette');
        ui.palette.addEventListener('keydown', function (event) {
            if ((event.key === 'Escape') && state.paletteOver) {
                event.stopPropagation();
                foldPalette(false, true);
            }
        });
        ui.main = el('div', 'wsf-main');
        // The add list at a place on the canvas (openAdd()).
        ui.addPop = el('div', 'wsf-add-pop d-none');
        ui.addPop.id = 'wsf-add-pop';
        ui.addPop.setAttribute('role', 'dialog');
        ui.addPop.setAttribute('aria-label', t('fl_add_here'));
        ui.addPop.addEventListener('keydown', addKey);
        // On a phone, in both views: the one button that opens the left panel
        // as a sheet of the full height (foldPalette()).
        ui.addBox = K.button('pg-button pg-button-quiet pg-button-sm wsf-add-box md:d-none d-none', t('fl_palette'), 'bi-plus-lg');
        ui.addBox.setAttribute('aria-controls', 'wsf-palette-panel');
        ui.addBox.addEventListener('click', function () { foldPalette(true, true); });
        ui.main.appendChild(ui.addBox);
        // The four areas F6 goes round are named regions: the bar, the left
        // panel, this one and the right panel.
        ui.main.setAttribute('role', 'region');
        ui.main.setAttribute('aria-label', t('fl_view'));
        // The list's card closes on a click on the canvas beside it.
        ui.main.addEventListener('pointerdown', function (event) {
            if (state.paletteOver && !ui.palette.contains(event.target)) {
                foldPalette(false, false);
            }

            if (state.addAt && !ui.addPop.contains(event.target)) {
                closeAdd(false);
            }
        });
        // The chosen box's panel: a card over the canvas's right edge, open
        // only while a box, an arrow, a thread or a run is chosen.
        ui.side = el('aside', 'wsf-side');
        ui.side.id = 'wsf-side';
        ui.side.setAttribute('aria-label', t('fl_settings'));
        ui.live = el('div', 'visually-hidden');
        ui.live.setAttribute('aria-live', 'polite');
        // The flow list, full width in place of the editor while no flow
        // is open: a search field, the chips and the table.
        ui.flows = el('section', 'wsf-flows d-none');
        ui.flows.setAttribute('aria-label', t('fl_nav'));

        layoutStage();
        ui.outlineBox = el('div', 'wsf-outline d-none');
        ui.outlineBox.setAttribute('role', 'region');
        ui.outlineBox.setAttribute('aria-label', t('fl_outline'));
        // A scheduled action drawn read-only (showAction()), in place of
        // the canvas.
        ui.scheduled = el('div', 'ws-pane ws-sa-view h-100 d-none');
        ui.scheduled.setAttribute('role', 'region');
        ui.scheduled.setAttribute('aria-label', t('sa_title'));
        // The setup panel of a template just placed, over the canvas or, on a
        // phone, the list a flow opens as there.
        ui.setup = el('section', 'wsf-setup d-none');
        ui.setup.setAttribute('aria-labelledby', 'wsf-setup-title');
        ui.main.appendChild(ui.setup);
        ui.main.appendChild(ui.stage);
        ui.main.appendChild(ui.palette);
        ui.main.appendChild(ui.addPop);
        ui.main.appendChild(ui.outlineBox);
        ui.main.appendChild(ui.scheduled);
        // The ways to start a flow and the template gallery, in place of
        // the canvas.
        ui.gallery = el('div', 'wsf-gallery d-none');
        ui.gallery.setAttribute('role', 'region');
        ui.gallery.setAttribute('aria-label', t('fl_tpl_title'));
        ui.main.appendChild(ui.gallery);

        ui.app.appendChild(ui.main);
        ui.app.appendChild(ui.side);
        // On a phone the chosen box's panel is a sheet over a scrim; a tap
        // on the scrim closes it.
        ui.scrim = el('div', 'wsf-scrim');
        ui.scrim.addEventListener('click', closeSide);
        ui.app.appendChild(ui.scrim);
        ui.side.addEventListener('keydown', sideKey);
        root.addEventListener('keydown', areaKey);
        root.addEventListener('pointerdown', popOutside, true);

        root.appendChild(ui.bar);
        root.appendChild(ui.conflictBox);
        root.appendChild(ui.runBox);
        root.appendChild(ui.marksBox);
        root.appendChild(ui.sketchBox);
        root.appendChild(ui.flows);
        root.appendChild(ui.app);
        root.appendChild(ui.live);

        applyView();
    }

    // The stage the canvas is drawn on: a viewport, the layer it moves and
    // scales, on the layer the arrows under the boxes, the empty-canvas
    // line and the bottom strip; the screen (layout()) and an embedded
    // drawing (embed()) both build it here.
    function layoutStage() {
        ui.viewport = el('div', 'pgc-viewport');
        ui.viewport.tabIndex = -1;
        ui.viewport.setAttribute('role', 'application');
        ui.viewport.setAttribute('aria-roledescription', t('fl_canvas'));
        ui.viewport.setAttribute('aria-label', t('fl_canvas_help'));
        ui.layer = el('div', 'pgc-layer');
        ui.svg = svgEl('svg', 'pgc-edges');
        ui.svg.setAttribute('aria-hidden', 'true');
        ui.svg.setAttribute('width', '1');
        ui.svg.setAttribute('height', '1');
        ui.svg.innerHTML = '<defs>'
            + '<marker id="wsf-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path class="pgc-arrowhead" d="M0 0L10 5L0 10z"/></marker>'
            + '<marker id="wsf-arrow-on" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path class="pgc-arrowhead-on" d="M0 0L10 5L0 10z"/></marker>'
            + '<marker id="wsf-arrow-bad" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path class="wsf-arrowhead-bad" d="M0 0L10 5L0 10z"/></marker>'
            + '<marker id="wsf-arrow-taken" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path class="wsf-arrowhead-taken" d="M0 0L10 5L0 10z"/></marker>'
            + '</defs>';
        ui.temp = svgEl('path', 'pgc-edge-temp pgc-hidden');
        ui.svg.appendChild(ui.temp);
        ui.boxes = el('div', 'pgc-boxes');
        // Frames lie behind the arrows and boxes, notes over them
        // (drawDecor()).
        ui.frames = el('div', 'wsf-frames');
        ui.notes = el('div', 'wsf-notes');
        ui.layer.appendChild(ui.frames);
        ui.layer.appendChild(ui.svg);
        ui.layer.appendChild(ui.boxes);
        ui.layer.appendChild(ui.notes);
        // The "+" of the arrow pointed at or chosen, and the dashed "+"
        // after each box with a free outcome (drawPluses()): they open the
        // add list there.
        ui.edgePlus = K.button('wsf-plus wsf-edge-plus d-none', '', 'bi-plus-lg', t('fl_add_on_arrow'));
        ui.edgePlus.tabIndex = -1;
        ui.edgePlus.addEventListener('pointerenter', function () { window.clearTimeout(ui.plusTimer); });
        ui.edgePlus.addEventListener('pointerleave', edgePlusLater);
        ui.edgePlus.addEventListener('click', function () {
            var index = parseInt(ui.edgePlus.getAttribute('data-edge-plus'), 10);

            openAdd({ edge: index }, state.edgeMids[index]);
        });
        ui.outPluses = el('div', 'wsf-out-pluses');
        ui.layer.appendChild(ui.outPluses);
        ui.layer.appendChild(ui.edgePlus);
        // The tools of several boxes chosen, under them (drawSeveral()).
        ui.several = el('div', 'pg-floatbar wsf-several d-none');
        ui.several.setAttribute('role', 'toolbar');
        ui.several.setAttribute('aria-label', t('fl_several_tools'));
        ui.layer.appendChild(ui.several);
        ui.viewport.appendChild(ui.layer);

        ui.empty = el('div', 'wsf-empty d-none', t('fl_empty_canvas'));
        // The bottom strip (drawStrip()), redrawn with the bar.
        ui.strip = el('div', 'wsf-strip');
        ui.strip.setAttribute('role', 'group');
        ui.strip.setAttribute('aria-label', t('fl_strip'));
        ui.zoomLabel = el('span', 'wsf-zoom-label', '100%');

        ui.stage = el('div', 'pgc-stage');
        ui.stage.appendChild(ui.viewport);
        ui.stage.appendChild(ui.empty);
        ui.stage.appendChild(ui.strip);
        // The map at the bottom left (drawMap()): the whole flow small, the
        // part on screen framed; a drag on it moves the canvas.
        ui.map = el('div', 'wsf-map d-none');
        ui.map.setAttribute('role', 'img');
        ui.map.setAttribute('aria-label', t('fl_map'));
        ui.mapBoxes = el('div', 'wsf-map-boxes');
        ui.mapView = el('div', 'wsf-map-view');
        ui.map.appendChild(ui.mapBoxes);
        ui.map.appendChild(ui.mapView);
        ui.map.addEventListener('pointerdown', mapPress);
        ui.map.addEventListener('pointermove', mapMove);
        ui.stage.appendChild(ui.map);
        drawStrip();
        stripWatch();

        // The strip takes its narrow shape by the canvas's own width, not
        // the window's: drawn again when the stage crosses STRIP_NARROW.
        if (window.ResizeObserver) {
            new window.ResizeObserver(function () {
                if (stripNarrow() !== !!ui.stripNarrow) {
                    drawStrip();
                }
            }).observe(ui.stage);
        }
    }

    // Whether the canvas is narrower than the strip's whole shape: under
    // STRIP_NARROW px, a stage not laid out (0 px) counted wide.
    function stripNarrow() {
        var width = ui.stage ? ui.stage.clientWidth : 0;

        return !state.embed && (width > 0) && (width < STRIP_NARROW);
    }

    // The map stands above the strip when the strip reaches under it (the
    // narrow shape always; the whole strip on a canvas of a tablet or
    // beside the side card): the map's 16 px inset, its width and 8 px. The
    // strip's own place is watched, not what may move it (the canvas's
    // width, a card opened or closed, other tools in the strip): the
    // browser reports each time the strip enters or leaves the map's
    // column. Above, below and at the right the edge is far away, so only
    // the left one counts; a strip not laid out (0 px) lifts nothing.
    function stripWatch() {
        if (!window.IntersectionObserver) {
            return;
        }

        // Kept here: it reports once more after an embedded drawing is gone.
        var strip = ui.strip;

        new window.IntersectionObserver(function (entries) {
            var last = entries[entries.length - 1];

            strip.classList.toggle('wsf-strip-lift', (last.boundingClientRect.width > 0) && (last.intersectionRatio < 1));
        }, { root: ui.stage, rootMargin: '9999px 9999px 9999px -' + (16 + MAP.w + 8) + 'px', threshold: [0, 1] }).observe(strip);
    }

    // The strip centred over the canvas's bottom: Undo and Redo while the
    // draft is edited; zoom out, the percent, zoom in and Fit; Tidy, the
    // data threads, Note and Map. An embedded drawing has the zoom and Fit
    // alone. Icon buttons with their names as tooltips, a pressed one by
    // its quiet fill. On a canvas under STRIP_NARROW px the tools used less
    // go under More (stripMore()): Undo, Redo, the percent, Fit and Tidy
    // as an icon stay. The tools sit in a row that scrolls sideways
    // (.wsf-strip-row); More stands after it, so its menu is not clipped.
    function drawStrip() {
        var narrow = stripNarrow();
        var row = el('div', 'wsf-strip-row');
        var more = [];

        K.clear(ui.strip);
        ui.stripNarrow = narrow;
        ui.strip.classList.toggle('wsf-strip-narrow', narrow);
        ui.strip.appendChild(row);
        ui.undo = null;
        ui.redo = null;

        if (state.edit && !state.embed) {
            ui.undo = stripButton('fl_undo', 'bi-arrow-counterclockwise', function () { undo(true); });
            ui.undo.setAttribute('data-refocus', 'undo redo');
            row.appendChild(ui.undo);
            ui.redo = stripButton('fl_redo', 'bi-arrow-clockwise', function () { undo(false); });
            ui.redo.setAttribute('data-refocus', 'redo undo');
            row.appendChild(ui.redo);
            row.appendChild(stripDivider());
        }

        var zoomOut = function () { zoomBy(1 / 1.2); };
        var zoomIn = function () { zoomBy(1.2); };

        if (narrow) {
            more.push(['fl_zoom_in', 'bi-plus-lg', zoomIn], ['fl_zoom_out', 'bi-dash-lg', zoomOut]);
        } else {
            row.appendChild(stripButton('fl_zoom_out', 'bi-dash-lg', zoomOut));
        }

        row.appendChild(ui.zoomLabel);

        if (!narrow) {
            row.appendChild(stripButton('fl_zoom_in', 'bi-plus-lg', zoomIn));
        }

        row.appendChild(stripButton('fl_fit', 'bi-arrows-fullscreen', function () { fit(); }));

        ui.tidy = null;
        ui.mapButton = null;
        ui.threadsButton = null;
        ui.layoutButtons = [];

        // The threads are drawn on the canvas only; the list says in words
        // what each box reads.
        if (!state.embed && state.flow) {
            if (!narrow || addable()) {
                row.appendChild(stripDivider());
            }

            if (addable()) {
                if (narrow) {
                    ui.tidy = stripButton('fl_tidy', 'bi-magic', tidy);
                    ui.tidy.classList.add('wsf-tidy');
                } else {
                    ui.tidy = K.lookButton('pg-button pg-button-ghost pg-button-sm wsf-tidy', t('fl_tidy'), 'bi-magic');
                    ui.tidy.title = t('fl_tidy_hint');
                    ui.tidy.addEventListener('click', tidy);
                }

                ui.tidy.setAttribute('data-refocus', 'tidy');
                row.appendChild(ui.tidy);

                if (!narrow) {
                    row.appendChild(layoutChoice());
                }
            }

            if (narrow) {
                more.push(['fl_threads', 'bi-bezier2', threadsToggle, 'threads']);

                if (addable()) {
                    more.push(['fl_note_add_row', 'bi-sticky', addNote]);
                    more.push(['fl_layout_down', 'bi-arrow-down', function () { layoutSwitch(!laidDown()); }, 'layout']);
                }

                more.push(['fl_map', 'bi-map', mapToggle, 'map']);
            } else {
                row.appendChild(threadsButton());

                if (addable()) {
                    row.appendChild(stripButton('fl_note_add', 'bi-sticky', addNote));
                }

                ui.mapButton = stripButton('fl_map', 'bi-map', mapToggle);
                ui.mapButton.setAttribute('data-refocus', 'map');
                row.appendChild(ui.mapButton);
            }
        }

        if (more.length) {
            ui.strip.appendChild(stripMore(more));
        }

        drawMap();
    }

    // More on the narrow strip: the look's menu opening upwards over the
    // strip, one row a tool ([key, icon, action, checked-row name]); the
    // data threads and the map are checked rows. Esc closes it and gives
    // the focus back to More (the menu's own keys).
    function stripMore(rows) {
        var wrap = el('div', 'pg-menu-wrap wsf-strip-more');
        var button = stripButton('fl_strip_more', 'bi-three-dots');
        var menu = el('ul', 'menu pg-menu-end');

        button.setAttribute('data-bs-toggle', 'menu');
        button.setAttribute('data-bs-placement', 'top-end');
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('data-refocus', 'strip-more');
        menu.setAttribute('role', 'menu');
        menu.setAttribute('aria-label', t('fl_strip_more'));
        rows.forEach(function (row) {
            var item = K.button('menu-item pg-link-body-emphasis', t(row[0]), row[1]);
            var line = el('li');

            line.setAttribute('role', 'none');
            item.setAttribute('role', 'menuitem');
            item.setAttribute('data-strip-tool', row[0]);

            if (row[3]) {
                item.appendChild(K.icon('bi-check-lg', 'menu-item-check'));
                item.setAttribute('role', 'menuitemcheckbox');

                if (row[3] === 'threads') {
                    ui.threadsButton = item;
                    stripPressed(item, state.threads);
                } else if (row[3] === 'layout') {
                    // Checked while the boxes go top to bottom.
                    item.setAttribute('data-layout', 'down');
                    ui.layoutButtons.push(item);
                    stripPressed(item, laidDown());
                } else {
                    ui.mapButton = item;
                }
            }

            item.addEventListener('click', row[2]);
            line.appendChild(item);
            menu.appendChild(line);
        });
        wrap.appendChild(button);
        wrap.appendChild(menu);

        return wrap;
    }

    // A strip tool pressed or not: a button by aria-pressed (its quiet
    // fill), a checked row of More by aria-checked and its tick.
    function stripPressed(button, on) {
        if (button.getAttribute('role') === 'menuitemcheckbox') {
            button.setAttribute('aria-checked', on ? 'true' : 'false');
            button.classList.toggle('selected', !!on);
        } else {
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
        }
    }

    // The layout beside Tidy: two icons, "Left to right" and "Top to
    // bottom", the flow's own one pressed (a key of the graph, so a
    // version keeps its own).
    function layoutChoice() {
        var group = el('div', 'pg-seg pg-seg-icons wsf-layout');

        group.setAttribute('role', 'group');
        group.setAttribute('aria-label', t('fl_layout'));

        [[false, 'fl_layout_right', 'bi-arrow-right', 'right'], [true, 'fl_layout_down', 'bi-arrow-down', 'down']].forEach(function (item) {
            var choice = K.lookButton('pg-seg-item', '', item[2]);

            choice.appendChild(el('span', 'pg-seg-label', t(item[1])));
            choice.title = t(item[1]);
            choice.setAttribute('data-layout', item[3]);
            choice.setAttribute('data-refocus', 'layout-' + item[3]);
            choice.addEventListener('click', function () { layoutSwitch(item[0]); });
            ui.layoutButtons.push(choice);
            group.appendChild(choice);
        });

        layoutMark();

        return group;
    }

    // The layout's buttons (and More's row) pressed as the graph says;
    // called again when an undo brings the other layout back.
    function layoutMark() {
        (ui.layoutButtons || []).forEach(function (button) {
            stripPressed(button, (button.getAttribute('data-layout') === 'down') === laidDown());
        });
    }

    // The other layout chosen: asked once whether the boxes are laid out
    // again (Tidy over the whole flow, in the same undo step); kept as
    // they stand, only the arrows' ends move.
    function layoutSwitch(down) {
        if (!addable() || (laidDown() === down) || state.tidying) {
            return;
        }

        K.ask(t('fl_layout_ask'), t('fl_layout_again'), false, null, { cancel: t('fl_layout_keep') }).then(function (again) {
            if (!addable() || (laidDown() === down) || state.tidying) {
                return;
            }

            if (down) {
                state.graph.layout = 'down';
            } else {
                delete state.graph.layout;
            }

            if (again) {
                tidy(null, true);
                return;
            }

            changed(true);
            layoutMark();
            announce(t(down ? 'fl_layout_down_now' : 'fl_layout_right_now'));
        });
    }

    function stripButton(key, iconName, action) {
        var button = K.button('pg-icon-button pg-icon-button-sm', '', iconName, t(key));

        if (action) {
            button.addEventListener('click', action);
        }

        return button;
    }

    function stripDivider() {
        var divider = el('span', 'wsf-strip-divider');

        divider.setAttribute('aria-hidden', 'true');

        return divider;
    }

    // ── The list ───────────────────────────────────────────────────────

    function drawList() {
        if (state.listing) {
            drawRows();
        }
    }

    // How many flows each chip holds among those the search finds.
    function listCounts(flows, query) {
        var counts = {};

        CHIPS.forEach(function (chip) {
            counts[chip[0]] = flows.filter(function (flow) { return listMatches(flow, chip[0], query); }).length;
        });

        return counts;
    }

    // Whether a flow shows under a chip and a search: its name, its start
    // sentence or its home channel holds every word searched for. With the
    // Workspace off (FL.workspace) the home is not shown, so not searched.
    function listMatches(flow, chip, query) {
        if (chip === 'draft' ? (flow.status !== 'draft') : (chip && (flow.start !== chip))) {
            return false;
        }

        var text = K.foldText([flow.name, flow.start_text, (FL.workspace !== false) ? flow.channel_name : ''].join(' '));

        return K.foldText(query).split(/\s+/).every(function (word) {
            return !word || (text.indexOf(word) !== -1);
        });
    }

    // How a flow starts in the list: its sentence, else its kind's name.
    function startSentence(flow) {
        if (flow.start_text) {
            return flow.start_text;
        }

        return START_BOXES[flow.start] ? t(KINDS[START_BOXES[flow.start]].name) : t('fl_list_no_start');
    }

    // The flow list in place of the editor: a search field, the chips (a
    // toolbar of toggle buttons, each count in its name) and the table.
    function drawFlows() {
        K.clear(ui.flows);

        var tools = el('div', 'wsf-flows-tools');
        var search = el('input', 'pg-input pg-input-sm wsf-flows-search');

        search.type = 'search';
        search.value = state.query;
        search.setAttribute('aria-label', t('fl_list_search'));
        search.placeholder = t('fl_list_search');
        search.setAttribute('data-refocus', 'flows-search');
        search.addEventListener('input', function () {
            state.query = search.value;
            drawRows();
        });
        tools.appendChild(search);
        ui.chips = el('div', 'pg-seg pg-seg-wrap');
        ui.chips.setAttribute('role', 'toolbar');
        ui.chips.setAttribute('aria-label', t('fl_list_filter'));
        tools.appendChild(ui.chips);
        ui.flows.appendChild(tools);
        ui.flowsTools = tools;

        var table = el('table', 'table wsf-flow-table');
        var head = el('tr');

        table.appendChild(el('caption', 'visually-hidden', t('fl_nav')));
        // The home channel is the Workspace's: no column with it off.
        ['fl_col_flow', 'fl_col_start', 'fl_col_state', 'fl_flag_last'].concat((FL.workspace !== false) ? ['fl_col_channel'] : []).forEach(function (key) {
            var cell = el('th', '', t(key));

            cell.setAttribute('scope', 'col');
            head.appendChild(cell);
        });
        table.appendChild(el('thead')).appendChild(head);
        ui.rows = el('tbody');
        table.appendChild(ui.rows);
        // The table scrolls in its own box on a narrow main area, so the
        // page never scrolls sideways and the last column stays reachable.
        ui.flowsScroll = ui.flows.appendChild(el('div', 'table-responsive wsf-flow-scroll'));
        ui.flowsScroll.appendChild(table);
        // In place of the table when it would have no row: the look's
        // empty screen (no flow yet) or "Nothing found" (searched).
        ui.flowsNone = el('div', 'wsf-flows-none');
        ui.flows.appendChild(ui.flowsNone);

        // Staff's scheduled actions the conversion refused (a converted
        // one is a row of the table).
        ui.scheduledGroups = el('div', 'wsf-sched-groups');
        ui.flows.appendChild(ui.scheduledGroups);
        drawRows();
        drawScheduled();
    }

    // The group the flow list ends with (ws_flows_scheduled_rows()): "Not
    // converted", the cards of the scheduled actions the conversion refused
    // (scheduledList() in workspace.js, which lists only those rows here).
    // Not shown without such rows.
    function drawScheduled() {
        var groups = state.scheduled;

        K.clear(ui.scheduledGroups);

        if (!groups) {
            return;
        }

        if (groups.refused > 0) {
            var refused = el('section', 'wsf-sched-group wsf-sched-refused');
            var cards = el('div');

            refused.setAttribute('aria-labelledby', 'wsf-sched-refused');
            var title = el('h2', 'h6 wsf-sched-title', t('fl_refused_title', groups.refused));

            // Back from an action drawn on the canvas, the group's heading
            // takes the focus.
            title.id = 'wsf-sched-refused';
            title.tabIndex = -1;
            title.setAttribute('data-refocus', 'sched-refused');
            refused.appendChild(title);
            refused.appendChild(el('p', 'small fg-secondary', t('fl_refused_help')));
            refused.appendChild(cards);
            ui.scheduledGroups.appendChild(refused);
            K.scheduledList(cards);
        }
    }

    // The chips and the rows, drawn again as the search or a chip changes;
    // the search field keeps the focus.
    function drawRows() {
        var counts = listCounts(state.flows, state.query);
        var flows = state.flows.filter(function (flow) { return listMatches(flow, state.chip, state.query); });

        K.clear(ui.chips);
        CHIPS.forEach(function (chip) {
            var button = K.lookButton('pg-seg-item', t(chip[1]), '');

            button.appendChild(el('em', 'pg-seg-count', String(counts[chip[0]])));
            button.setAttribute('aria-pressed', (state.chip === chip[0]) ? 'true' : 'false');
            button.setAttribute('data-refocus', 'chip-' + (chip[0] || 'all'));
            button.addEventListener('click', function () {
                state.chip = chip[0];
                state.refocus = 'chip-' + (chip[0] || 'all');
                drawRows();
                refocus();
            });
            ui.chips.appendChild(button);
        });

        K.clear(ui.rows);
        flows.forEach(function (flow) {
            ui.rows.appendChild(flowRow(flow));
        });

        drawFlowsNone(flows.length);
    }

    // What stands in place of an empty table. No flow yet: no search, no
    // chips, no head row, but one card with the empty screen; its filled
    // button is the screen's one New flow (the bar keeps Quick setup). A
    // search or a chip that finds nothing: "Nothing found" with Clear.
    function drawFlowsNone(shown) {
        var none = !state.flows.length;

        K.clear(ui.flowsNone);
        if (ui.bar) {
            ui.bar.querySelectorAll('.wsf-bar-new').forEach(function (node) {
                node.hidden = none;
            });
        }

        if (ui.flowsTools) {
            ui.flowsTools.classList.toggle('d-none', none);
        }

        if (ui.flowsScroll) {
            ui.flowsScroll.classList.toggle('d-none', !shown);
        }

        if (shown) {
            return;
        }

        if (!none) {
            ui.flowsNone.appendChild(K.barEmptyFound(t('fl_list_none_match'), function () {
                state.query = '';
                state.chip = '';
                state.refocus = 'flows-search';
                drawFlows();
                refocus();
            }));

            return;
        }

        var card = el('div', 'card pg-card wsf-flows-first');

        card.appendChild(K.emptyScreen({
            tone: 'violet',
            icon: 'bi-diagram-3',
            title: t('fl_none_title'),
            text: FL.build ? t('fl_none_build_text') : t('fl_none_run_text'),
            action: (FL.build && !singleFlow()) ? { label: t('fl_new'), icon: 'bi-plus-lg', fill: true, onClick: newFlow } : null
        }));
        ui.flowsNone.appendChild(card);
    }

    // One flow of the table: its name (the row's header, a button that
    // opens it), how it starts, its state, its last run and its home
    // channel. A click anywhere on the row opens it too. The flow of an owner
    // who is gone that the person does not reach (no access) is a row only:
    // its name and state, Take over, and Delete once the owner's account was
    // deleted.
    function flowRow(flow) {
        var opens = !!flow.access;
        var row = el('tr', opens ? 'wsf-flow-row' : '');
        var name = el('th', 'wsf-flow-name');
        var link = el(opens ? 'button' : 'span', opens ? 'wsf-flow-open' : '', flow.name);
        var startCell = el('td', 'wsf-flow-start');
        // The icon and sentence sit side by side in a wrapper: the cell
        // itself stays a table cell, as tall as its row.
        var starts = startCell.appendChild(el('div', 'wsf-flow-start-in'));
        var stateCell = el('td');
        var last = el('td', 'wsf-flow-last');
        var channel = el('td', '', flow.channel_name ? '#' + flow.channel_name : '—');

        if (opens) {
            link.type = 'button';
            link.setAttribute('data-refocus', 'row-' + flow.id);
            link.addEventListener('click', function () {
                openFromList(flow);
            });
        }

        name.setAttribute('scope', 'row');
        name.appendChild(link);

        // An unread line about one of its finished runs: the look's unread
        // dot after the name, named with the number of lines; opening the
        // flow reads them (ws_flow_get).
        if (flow.notice > 0) {
            var dot = el('span', 'pg-unread-dot wsf-flow-dot');

            dot.title = t('fl_notices', flow.notice);
            dot.setAttribute('role', 'img');
            dot.setAttribute('aria-label', dot.title);
            name.appendChild(dot);
            row.classList.add('is-noticed');
        }

        // Somebody else's flow says what the person may do with it.
        if (!flow.mine && LEVELS[flow.access]) {
            name.appendChild(el('span', 'wsf-list-level', t(LEVELS[flow.access])));
        }

        // Nobody runs a flow whose owner is gone: who may take it over does so
        // here, anybody else reads who may.
        if (flow.owner_gone) {
            name.appendChild(el('span', 'wsf-list-level', t((flow.owner_state === 'deleted') ? 'fl_owner_gone' : 'fl_owner_left')));

            if (flow.take) {
                var take = K.lookButton('pg-button pg-button-quiet pg-button-sm wsf-flow-take', t('fl_take'), 'bi-person-check');

                take.setAttribute('aria-label', t('fl_take') + ': ' + flow.name);
                take.setAttribute('data-refocus', 'take-' + flow.id);
                take.addEventListener('click', function () { takeOver(flow, take); });
                name.appendChild(take);
            } else if (flow.status !== 'draft') {
                name.appendChild(el('span', 'wsf-list-level', t('fl_take_who')));
            }
        }

        if (START_BOXES[flow.start]) {
            starts.appendChild(K.flowIcon(START_BOXES[flow.start], 'wsf-group-start'));
        }

        starts.appendChild(el('span', '', opens ? startSentence(flow) : '—'));

        // The record it starts on is not there any more: it never starts.
        if (opens && flow.start_gone) {
            var gone = startCell.appendChild(el('div', 'wsf-flow-gone small fg-danger'));

            gone.appendChild(K.icon('bi-exclamation-triangle'));
            gone.appendChild(el('span', '', flow.start_gone));
        }

        stateCell.appendChild(statusBadge(flow, true));

        if (flow.gone_bin) {
            var bin = K.button('pg-icon-button pg-icon-button-sm ms-2', '', 'bi-trash', t('fl_bin') + ': ' + flow.name);

            bin.addEventListener('click', function () { binGone(flow); });
            stateCell.appendChild(bin);
        }

        if (flow.last_run) {
            last.appendChild(runFlag(flow.last_run, {
                key: 'table-flag-' + flow.id,
                label: t('fl_flag_last') + ': ' + flow.name,
                open: function (run) {
                    openFromList(flow).then(function (opened) {
                        if (opened) {
                            openLastRun(run);
                        }
                    });
                }
            }));
        } else {
            last.appendChild(el('span', 'fg-secondary', opens ? (flow.no_run || t('fl_list_never')) : '—'));
        }

        var cells = [[startCell, 'fl_col_start'], [stateCell, 'fl_col_state'], [last, 'fl_flag_last']];

        // The home channel's cell only while the Workspace is on, as the
        // table's head has its column.
        if (FL.workspace !== false) {
            cells.push([channel, 'fl_col_channel']);
        }

        row.appendChild(name);
        cells.forEach(function (cell) {
            cell[0].setAttribute('data-label', t(cell[1]));
            row.appendChild(cell[0]);
        });

        row.addEventListener('click', function (event) {
            if (opens && !(event.target && event.target.closest && event.target.closest('button, a, input'))) {
                openFromList(flow);
            }
        });

        return row;
    }

    // The flow of an owner who is gone, taken over from its row: the person's
    // own and paused, it opens on the canvas to be looked through and
    // published.
    function takeOver(flow, button) {
        K.ask(t('fl_take_ask', flow.name), t('fl_take')).then(function (yes) {
            if (!yes) {
                return null;
            }

            button.disabled = true;

            return K.api('ws_flow_take', { flow_id: flow.id }).then(function (data) {
                keepEntry(data.flow);

                return openFromList(data.flow);
            }).then(function (opened) {
                if (opened) {
                    K.toast(t('fl_taken'), 'success');
                    // The closing question gives the focus back last.
                    whenDialogsClosed(function () {
                        state.refocus = 'name';
                        refocus();
                    });
                }
            });
        }).catch(function (error) {
            button.disabled = false;
            K.fail(error);
        });
    }

    // The stopped flow of a deleted account, deleted from its row.
    function binGone(flow) {
        K.ask(t('fl_bin_ask', flow.name), t('fl_bin'), true).then(function (yes) {
            if (!yes) {
                return;
            }

            K.api('ws_flow_bin', { flow_id: flow.id }).then(function () {
                state.flows = state.flows.filter(function (item) { return item.id !== flow.id; });
                drawFlows();
                K.toast(t('fl_binned'), 'success');
                whenDialogsClosed(function () {
                    state.refocus = 'flows-search new';
                    refocus();
                });
            }).catch(K.fail);
        });
    }

    // A flow opened from the list; the flow's name takes the focus.
    function openFromList(flow) {
        state.refocus = 'name';

        return open(flow.id);
    }

    // The list shown full width, or the editor in its place.
    function listing(on) {
        state.listing = on;
        // The list's bar and its search and chips take the rounder look;
        // an open flow's bar keeps the editor's.
        ui.bar.classList.toggle('pg-round', on);
        ui.flows.classList.toggle('pg-round', on);
        ui.flows.classList.toggle('d-none', !on);
        ui.app.classList.toggle('d-none', on);
    }

    // Back to the flow list from a flow: what is unsaved is saved first,
    // and the flow's row takes the focus.
    function showList() {
        var id = state.flow ? state.flow.id : 0;

        leaveFlow().then(function (go) {
            if (!go) {
                refocus();
                return;
            }

            window.clearTimeout(state.saveTimer);
            state.refocus = 'row-' + id + ' flows-search';

            // A name or home changed while the flow was open shows in its row;
            // a new flow left untouched, dropped on the way, stays out.
            if (state.flow && state.flows.some(function (item) { return item.id === state.flow.id; })) {
                keepEntry(state.flow);
            }

            showNone();
        }).catch(K.fail);
    }

    // The status in the bar: the panel's pill, live in teal, paused in
    // amber, a draft in gray (ui/look-type-and-recipes.md).
    function statusPill(flow) {
        var tone = { live: 'teal', paused: 'amber' }[flow.status] || 'gray';
        var text = (flow.status === 'live') ? t('fl_status_live', flow.version) : ((flow.status === 'paused') ? t('fl_status_paused', flow.version) : t('fl_status_draft'));

        return el('span', 'pg-pill pg-tone-' + tone + ' wsf-status', text);
    }

    function statusBadge(flow, small) {
        var text = t('fl_status_draft');
        var tone = 'secondary';

        if (flow.status === 'live') {
            text = t('fl_status_live', flow.version);
            tone = 'success';
        } else if (flow.status === 'paused') {
            text = t('fl_status_paused', flow.version);
            tone = 'warning';
        }

        return el('span', 'badge rounded-pill wsf-status theme-' + tone + (small ? ' wsf-status-sm' : ''), text);
    }

    function listEntry(flow) {
        keepEntry(flow);
        drawList();
    }

    // The flow's row in the list, from the flow's own answer (ws_flow_detail()
    // gives the list's start words and home channel name too); what an answer
    // does not carry stays as the list had it.
    function keepEntry(flow) {
        var brief = { id: flow.id, name: flow.name, status: flow.status, access: flow.access, mine: flow.mine, channel_id: flow.channel_id, draft_rev: flow.draft_rev, version: flow.version, start: flow.start, start_text: flow.start_text, channel_name: flow.channel_name, no_run: flow.no_run, start_gone: flow.start_gone, owner_gone: flow.owner_gone, owner_state: flow.owner_state, take: flow.take, gone_bin: flow.gone_bin, last_run: null };
        var found = false;

        state.flows = state.flows.map(function (item) {
            if (item.id === flow.id) {
                found = true;
                // The flow's own answer carries no runs: its last one stays.
                brief.last_run = item.last_run || null;
                ['start_text', 'channel_name', 'owner_gone', 'owner_state', 'take', 'gone_bin', 'no_run', 'start_gone'].forEach(function (key) {
                    if (brief[key] === undefined) {
                        brief[key] = item[key];
                    }
                });
                return brief;
            }

            return item;
        });

        if (!found) {
            state.flows.unshift(brief);
        }
    }

    // The flow list, no flow open; a single editor has no list: it closes
    // (onClose).
    function showNone() {
        if (singleFlow()) {
            if (state.mounted.onClose) {
                state.mounted.onClose();
            }

            return;
        }

        clearScreen();
        listing(true);
        drawFlows();
        refocus();
    }

    // No flow open, nothing drawn: what the list and the template gallery
    // start from.
    function clearScreen() {
        closeSetup();
        endRun();
        endTrial();
        endCounts();
        state.panel = '';
        state.flow = null;
        state.graph = graphOf(null);
        K.clear(ui.bar);
        viewBack(null);
        newFlowButton();

        // The address no longer names a flow, so a reload does not ask for
        // one that is gone.
        setAddress('');

        state.section = '';
        ui.scheduled.classList.add('d-none');
        ui.gallery.classList.add('d-none');
        ui.sketchBox.classList.add('d-none');
        ui.app.classList.add('wsf-nothing');
        ui.app.classList.add('wsf-no-palette');
        ui.addBox.classList.add('d-none');
        K.clear(ui.side);
        K.clear(ui.boxes);
        drawEdges();
        K.clear(ui.palette);
        ui.empty.textContent = FL.build ? t('fl_none_build') : t('fl_none_run');
        ui.empty.classList.remove('d-none');
        ui.stage.classList.remove('d-none');
        ui.outlineBox.classList.add('d-none');
    }

    // ── Opening, creating ──────────────────────────────────────────────

    // Before another flow opens: what is still unsaved is saved. Changes
    // that cannot be saved (a save that failed, a draft changed on another
    // screen) are left behind only when the person says so.
    // next: the flow opened instead (the same one is not left behind).
    function leaveFlow(next) {
        return leaveAsked().then(function (go) {
            if (go) {
                dropUntouched(next);
            }

            return go;
        });
    }

    function leaveAsked() {
        return flush().then(function () {
            if (!state.flow || !drafting() || !(state.dirty || state.saveError || state.conflict)) {
                return true;
            }

            return K.ask(t('fl_leave_ask'), t('fl_leave'), true);
        });
    }

    // A blank canvas left as it was made - never published, still
    // untitled, nothing drawn on it - is not kept: leaving it deletes it
    // without asking, so New flow tried and left adds no empty row.
    function dropUntouched(next) {
        var flow = state.flow;
        var graph = flow ? draftOf() : null;

        if (!flow || (+flow.id === +next) || !flow.manage || (flow.status !== 'draft') || (flow.version > 0) || (flow.name !== t('fl_untitled'))
            || graph.nodes.length || graph.edges.length || (graph.notes || []).length) {
            return;
        }

        state.flows = state.flows.filter(function (item) { return item.id !== flow.id; });
        K.api('ws_flow_bin', { flow_id: flow.id }).catch(function () {
            // Kept after all: it is an ordinary draft in the list.
        });
    }

    // ── Starting a flow, the template gallery ──────────────────────────

    // In place of the canvas: the ways to start a new flow (an empty canvas
    // or a template), or, with into (a flow with no boxes yet), the
    // templates to place on that flow. The templates come grouped by their
    // category (ws_flow_templates()); a card shows the signs of its boxes,
    // its title and line, how it starts, how many boxes and data threads it
    // has, and Use.
    function showGallery(into) {
        leaveFlow(into).then(function (go) {
            if (!go) {
                refocus();
                return;
            }

            var focus = state.refocus;

            window.clearTimeout(state.saveTimer);
            state.refocus = '';
            clearScreen();
            listing(false);
            backToList();
            state.refocus = focus;
            state.section = 'templates';
            state.galleryInto = into;
            K.clear(ui.gallery);
            ui.empty.classList.add('d-none');
            ui.stage.classList.add('d-none');
            ui.gallery.classList.remove('d-none');

            if (into) {
                // Opened from a flow: the arrow goes back to that flow.
                viewBack(t('fl_tpl_back'), function () {
                    open(into);
                }, 'tpl-back');
            } else {
                ui.gallery.appendChild(el('h2', 'h5 mb-5', t('fl_tpl_start')));

                var starts = el('div', 'wsf-starts mb-7');
                var empty = el('button', 'wsf-start-card');

                empty.type = 'button';
                empty.setAttribute('data-refocus', 'tpl-empty');
                empty.appendChild(K.icon('bi-square'));
                empty.appendChild(el('span', 'wsf-start-title', t('fl_tpl_empty')));
                empty.appendChild(el('span', 'wsf-start-help', t('fl_tpl_empty_help')));
                empty.addEventListener('click', createFlow);
                starts.appendChild(empty);

                if (FL.ai_start) {
                    starts.appendChild(aiStartCard());
                }

                ui.gallery.appendChild(starts);
            }

            ui.gallery.appendChild(el('h2', 'h5 mb-5', t('fl_tpl_title')));

            Object.keys(FL.template_categories || {}).forEach(function (category) {
                var items = (FL.templates || []).filter(function (template) { return template.category === category; });

                if (!items.length) {
                    return;
                }

                var grid = el('div', 'wsf-tpl-grid mb-7');

                ui.gallery.appendChild(el('h3', 'wsf-tpl-category', FL.template_categories[category]));
                items.forEach(function (template) {
                    grid.appendChild(templateCard(template, into));
                });
                ui.gallery.appendChild(grid);
            });

            refocus();
        }).catch(K.fail);
    }

    // The card that opens the assistant: its talk gets the guide of a new
    // flow and three examples that fill its field (pgAssistantPanel.guide()),
    // in a layer over a channel too: the column stands in the layer. Whoever
    // may not ask an assistant, and a site with none, see the card dimmed with the reason in place of the button.
    // The card holds no field: a flow is asked for in one place.
    function aiStartCard() {
        var start = FL.ai_start;
        // Dimmed, it wears a template card's classes, whose dimmed look is
        // the gallery's.
        var card = el('div', 'wsf-start-card wsf-start-ai' + (start.ready ? '' : ' wsf-tpl-card is-off'));
        var mark = el('span', 'wsf-tpl-icons');

        mark.appendChild(K.icon('bi-stars'));
        card.setAttribute('role', 'group');
        card.setAttribute('aria-label', t('fl_ai_start'));
        card.appendChild(start.ready ? K.icon('bi-stars') : mark);
        card.appendChild(el('span', 'wsf-start-title wsf-tpl-name', t('fl_ai_start')));
        card.appendChild(el('span', 'wsf-start-help wsf-tpl-help', t('fl_ai_start_help')));

        if (!start.ready) {
            card.setAttribute('aria-disabled', 'true');
            card.appendChild(el('p', 'wsf-tpl-off mb-0', start.why));

            return card;
        }

        var go = K.lookButton('pg-button pg-button-fill pg-button-sm align-self-start', t('fl_ai_start_go'), 'bi-stars');

        go.setAttribute('data-refocus', 'tpl-ai');
        go.addEventListener('click', function () {
            if (window.pgAssistantPanel) {
                window.pgAssistantPanel.guide({ text: t('fl_ai_start_guide'), examples: start.examples || [] }, go);
            }
        });
        card.appendChild(go);

        return card;
    }

    // ── A flow the assistant drafted, shown on this canvas ─────────────

    // The Flows screen itself, by a person who builds flows: a layer over
    // another screen keeps its one flow.
    function draftHere() {
        return !!(state.mounted && !state.mounted.single && FL.build && ui.root && ui.root.isConnected);
    }

    // Nothing on the canvas would be written over or taken from sight: no
    // unsaved change, no run read or tried, no dialog open.
    function draftFree() {
        return draftHere() && !(state.dirty || state.saving || state.saveError || state.conflict || state.run || state.trial || state.starting)
            && !document.querySelector('dialog[open]');
    }

    // Before a drafted flow is made at the person's word: what is unsaved is
    // saved, and what cannot be is left only when they say so. Resolves
    // false when they stay.
    function draftLeave() {
        return leaveAsked();
    }

    // The flow made of a draft on the canvas, with the strip that asks for
    // every box to be checked and what the assistant said of it (notes). A
    // column that lies over the canvas gives way; the focus goes to the
    // strip unless the person is writing to the assistant.
    function draftShow(id, notes) {
        return K.api('ws_flow_get', { flow_id: id }).then(function (data) {
            dropUntouched(id);
            state.sketch = { flow: data.flow.id, notes: notes || [] };
            show(data.flow);

            if (window.pgAssistantPanel && window.pgAssistantPanel.aside) {
                window.pgAssistantPanel.aside();
            }

            var focused = document.activeElement;

            if (!(focused && focused.closest && focused.closest('#assistant_panel') && focused.matches('textarea, input'))) {
                state.refocus = 'ai-drafted';
                refocus();
            }

            return true;
        });
    }

    // A draft opened from another screen: the assistant's column there left
    // its notes in the tab (pg_assistant_cards.js), for the strip of this
    // flow. They are taken once.
    function draftHanded(id) {
        var handed = null;

        try {
            handed = JSON.parse(window.sessionStorage.getItem('pg_flow_drafted') || 'null');
            window.sessionStorage.removeItem('pg_flow_drafted');
        } catch (error) {
            return;
        }

        if (handed && (parseInt(handed.flow, 10) === id) && Array.isArray(handed.notes)) {
            state.sketch = { flow: id, notes: handed.notes.map(String) };
        }
    }

    // A ready-made flow as a card: the signs of its boxes (marks), its title
    // and line, how it starts, and Use, which it gives back; the quick
    // setup's ready setups are drawn by it too (PGWsFlow.offerCard()). One
    // this site cannot run (offer.usable false, ws_flow_template_usable())
    // is drawn dimmed, with the sentence on what to turn on in place of Use.
    // badge is a node over the title, or none.
    function offerCard(offer, marks, start, counts, badge) {
        var card = el('div', 'wsf-tpl-card');
        var icons = el('div', 'wsf-tpl-icons');
        var meta = el('div', 'wsf-tpl-meta');
        var use = null;

        icons.setAttribute('aria-hidden', 'true');
        marks.forEach(function (mark) {
            icons.appendChild(mark);
        });
        card.appendChild(icons);

        if (badge) {
            card.appendChild(badge);
        }

        card.appendChild(el('h4', 'wsf-tpl-name', offer.title));

        [offer.help, offer.note].filter(Boolean).forEach(function (line) {
            card.appendChild(el('p', 'wsf-tpl-help', line));
        });

        [start].concat(counts || []).filter(Boolean).forEach(function (text, index) {
            meta.appendChild(el('span', (index === 0) ? 'wsf-tpl-start' : '', text));
        });
        card.appendChild(meta);

        if (offer.usable === false) {
            var off = el('p', 'wsf-tpl-off');

            card.classList.add('is-off');
            card.setAttribute('aria-disabled', 'true');
            off.appendChild(K.icon('bi-lock'));
            off.appendChild(document.createTextNode(' ' + offer.unusable_reason));
            card.appendChild(off);
        } else {
            use = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_tpl_use'), 'bi-plus-lg');
            use.setAttribute('aria-label', t('fl_tpl_use') + ': ' + offer.title);
        }

        return { card: card, use: use };
    }

    function templateCard(template, into) {
        var start = KINDS[template.start];
        var drawn = offerCard(template, template.graph.nodes.map(function (node) { return K.flowIcon(node.kind); }), start ? t(start.name) : '',
            [(template.boxes === 1) ? t('fl_tpl_boxes_one') : t('fl_tpl_boxes', template.boxes)].concat(template.threads ? [t('fl_tpl_threads', template.threads)] : []), template.saved ? savedMark(template) : null);
        var card = drawn.card;
        var use = drawn.use;

        if (!use) {
            if (template.saved && template.saved.edit) {
                card.appendChild(savedTools(template));
            }

            return card;
        }

        use.setAttribute('data-refocus', 'tpl-' + template.key);
        use.addEventListener('click', function () {
            use.disabled = true;
            useTemplate(template, into).then(function () {
                use.disabled = false;
            });
        });

        if (!template.saved) {
            card.appendChild(use);

            return card;
        }

        card.appendChild(template.saved.edit ? savedTools(template, use) : use);

        return card;
    }

    // The foot of a template saved on the site: Use when it can be used,
    // then edit and delete for its saver or a Manager and above
    // (saved.edit).
    function savedTools(template, use) {
        var foot = el('div', 'd-flex flex-wrap align-items-center gap-2 mt-auto');
        var edit = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-pencil', t('fl_tpl_edit') + ': ' + template.title);
        var bin = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-trash', t('fl_tpl_delete') + ': ' + template.title);

        if (use) {
            foot.appendChild(use);
        }

        edit.setAttribute('data-refocus', 'tpl-edit-' + template.key);
        edit.addEventListener('click', function () { templateDialog(template); });
        bin.setAttribute('data-refocus', 'tpl-bin-' + template.key);
        bin.addEventListener('click', function () { binTemplate(template, bin); });
        foot.appendChild(edit);
        foot.appendChild(bin);

        return foot;
    }

    // The mark of a template saved on the site: its own group (team, site,
    // sales), as the gallery files all of them under "Saved on this site".
    function savedMark(template) {
        var badge = el('span', 'badge rounded-pill badge-subtle theme-secondary border align-self-start');

        badge.title = t('fl_tpl_site_mark');
        badge.appendChild(K.icon('bi-bookmark-star', 'me-1'));
        badge.appendChild(el('span', '', (FL.template_categories || {})[template.saved.category] || ''));

        return badge;
    }

    // ── Saving a flow as a template, changing a saved one ──────────────

    // The dialog of a template's title, line and group: for the flow open
    // in the editor (no template) or for a saved template of the gallery.
    // Built once; each opening fills it.
    function templateModal() {
        if (ui.templateModal) {
            return ui.templateModal;
        }

        var modal = el('dialog', 'dialog wsf-tpl-modal');
        var form = el('form');
        var head = el('div', 'dialog-header');
        var title = el('h2', 'dialog-title fs-md');
        var cross = el('button', 'btn-close');
        var body = el('div', 'dialog-body');
        var foot = el('div', 'dialog-footer');
        var cancel = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_tpl_cancel'), '');
        var submit = K.button('pg-button pg-button-fill pg-button-sm', '');
        var error = el('div', 'alert theme-danger small py-2 mb-0 d-none');
        var categories = Object.keys(FL.template_categories || {}).filter(function (key) { return key !== 'saved'; });
        var name = el('input', 'pg-input pg-input-sm');
        var line = el('input', 'pg-input pg-input-sm');
        var group = K.select(categories.map(function (key) { return [key, FL.template_categories[key]]; }), categories[0] || '');

        modal.id = 'wsf-tpl-dialog';
        modal.tabIndex = -1;
        modal.setAttribute('aria-labelledby', 'wsf-tpl-dialog-title');
        title.id = 'wsf-tpl-dialog-title';
        cross.type = 'button';
        cross.setAttribute('aria-label', t('fl_tpl_cancel'));
        cross.setAttribute('data-bs-dismiss', 'dialog');
        cancel.setAttribute('data-bs-dismiss', 'dialog');
        submit.type = 'submit';
        error.setAttribute('role', 'alert');
        name.type = line.type = 'text';
        name.maxLength = 160;
        name.required = true;
        line.maxLength = 255;
        name.setAttribute('data-field', 'title');
        line.setAttribute('data-field', 'help');
        group.setAttribute('data-field', 'category');
        head.appendChild(title);
        head.appendChild(cross);
        body.appendChild(el('p', 'small fg-secondary wsf-tpl-modal-help'));
        body.appendChild(field(t('fl_tpl_name'), name));
        body.appendChild(field(t('fl_tpl_line'), line));
        body.appendChild(field(t('fl_tpl_group'), group));
        body.appendChild(error);
        foot.appendChild(cancel);
        foot.appendChild(submit);
        form.appendChild(head);
        form.appendChild(body);
        form.appendChild(foot);
        modal.appendChild(form);
        document.body.appendChild(modal);

        // The fields are the person's to fill whether or not a flow is open
        // for editing (field() follows state.edit).
        [name, line, group].forEach(function (control) { control.disabled = false; });

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            if (ui.templateSend) {
                ui.templateSend();
            }
        });

        // What follows a change (the gallery drawn again) waits for the
        // dialog to be closed: while it is open the page behind it takes no
        // focus.
        pgUI.dialog.on(modal, 'hidden', function () {
            var after = ui.templateAfter;

            ui.templateSend = ui.templateAfter = null;

            if (after) {
                whenDialogsClosed(after);
            } else {
                refocus();
            }
        });

        ui.templateModal = modal;
        ui.templateParts = { title: title, help: body.querySelector('.wsf-tpl-modal-help'), name: name, line: line, group: group, submit: submit, error: error };

        return modal;
    }

    // Opens the dialog: with a template, to change that saved template;
    // without, to keep the open flow's draft as a template of the site
    // (its unsaved changes are saved first, as the server reads the draft).
    function templateDialog(template) {
        var flow = template ? null : state.flow;
        var modal = templateModal();
        var parts = ui.templateParts;
        var busy = false;

        if (!template && !flow) {
            return;
        }

        parts.title.textContent = template ? t('fl_tpl_edit') : t('fl_tpl_save');
        parts.help.textContent = t('fl_tpl_save_help');
        parts.help.classList.toggle('d-none', !!template);
        parts.submit.textContent = template ? t('fl_tpl_change_do') : t('fl_tpl_save_do');
        parts.name.value = template ? template.title : flow.name;
        parts.line.value = template ? template.help : '';
        parts.group.value = template ? template.saved.category : (parts.group.options[0] ? parts.group.options[0].value : '');
        parts.error.classList.add('d-none');
        parts.submit.disabled = false;
        [parts.name, parts.line, parts.group].forEach(function (control) { control.classList.remove('is-invalid'); });
        state.refocus = template ? 'tpl-edit-' + template.key : 'more';

        ui.templateSend = function () {
            if (busy) {
                return;
            }

            var data = { title: parts.name.value, help: parts.line.value, category: parts.group.value };
            var request = template
                ? K.api('ws_flow_template_update', Object.assign({ key: template.key }, data))
                : flush().then(function () {
                    if ((state.flow !== flow) || state.dirty || state.saveError || state.conflict) {
                        throw new Error(state.saveError || state.conflict || t('fl_unsaved'));
                    }

                    return K.api('ws_flow_template_save', Object.assign({ flow_id: flow.id }, data));
                });

            busy = true;
            parts.submit.disabled = true;
            parts.error.classList.add('d-none');
            [parts.name, parts.line, parts.group].forEach(function (control) { control.classList.remove('is-invalid'); });

            request.then(function (answer) {
                busy = false;
                parts.submit.disabled = false;
                FL.templates = templatesKept(FL.templates, answer.template, template);

                if (template && (state.section === 'templates')) {
                    ui.templateAfter = function () {
                        state.refocus = 'tpl-edit-' + answer.template.key;
                        showGallery(state.galleryInto);
                    };
                }

                pgUI.dialog.hide(modal);
                K.toast(template ? t('fl_tpl_changed') : t('fl_tpl_saved'), 'success');
            }).catch(function (failure) {
                busy = false;
                parts.submit.disabled = false;

                var bad = failure.field ? modal.querySelector('[data-field="' + failure.field + '"]') : null;

                parts.error.textContent = failure.message || t('fl_unsaved');
                parts.error.classList.remove('d-none');

                if (bad) {
                    bad.classList.add('is-invalid');
                }

                (bad || parts.submit).focus();
            });
        };

        pgUI.dialog.show(modal);
        parts.name.focus();
        parts.name.select();
    }

    // fn once no dialog is open: the question asked or the template dialog
    // fades out before it closes, and until then the page behind it takes
    // no focus.
    function whenDialogsClosed(fn) {
        var open = document.querySelector('dialog[open]');

        if (!open) {
            fn();
            return;
        }

        open.addEventListener('close', function () { whenDialogsClosed(fn); }, { once: true });
    }

    // The gallery's list as the server now has it: a saved or changed
    // template first (the latest changed come first), a deleted one (old
    // without entry) gone. A new list; the one given stays as it was.
    function templatesKept(list, entry, old) {
        var kept = (list || []).filter(function (item) {
            return !(old && (item.key === old.key)) && !(entry && (item.key === entry.key));
        });

        return entry ? [entry].concat(kept) : kept;
    }

    function binTemplate(template, control) {
        K.ask(t('fl_tpl_delete_ask', template.title), t('fl_tpl_delete'), true).then(function (yes) {
            if (!yes) {
                control.focus();
                return null;
            }

            control.disabled = true;

            return K.api('ws_flow_template_bin', { key: template.key }).then(function () {
                FL.templates = templatesKept(FL.templates, null, template);
                K.toast(t('fl_tpl_deleted'), 'success');
                whenDialogsClosed(function () {
                    state.refocus = 'tpl-' + ((FL.templates || []).filter(function (item) { return item.saved; })[0] || { key: '' }).key + ' tpl-empty tpl-back';
                    showGallery(state.galleryInto);
                });
            });
        }).catch(function (error) {
            control.disabled = false;
            K.fail(error);
        });
    }

    // The template's boxes and arrows on the canvas: on the flow it was
    // asked for, else on a new flow named after it. Saved as any change.
    function useTemplate(template, into) {
        var place = function () {
            state.graph = graphOf(template.graph);
            state.selected = null;
            state.refocus = 'box-' + template.graph.nodes[0].id;
            drawPalette();
            drawAll();
            fit();
            changed(true);
            refocus();
            arrive(template);
        };

        var create = function () {
            return K.api('ws_flow_create', Object.assign({ name: template.title, graph: graphOf(template.graph) }, newHome())).then(function (data) {
                state.refocus = 'box-' + template.graph.nodes[0].id;
                show(data.flow);
                refocus();
                arrive(template);
            }).catch(K.fail);
        };

        // A flow that got boxes meanwhile (another screen) is not written
        // over: the template becomes a flow of its own.
        if (into) {
            return open(into).then(function (opened) {
                if (!opened) {
                    return null;
                }

                if (state.edit && !state.graph.nodes.length) {
                    place();
                    return null;
                }

                return create();
            });
        }

        return create();
    }

    // ── Placing a template, its setup panel ────────────────────────────

    function stillMotion() {
        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    // A line drawn from its start to its end in ms, after at.
    function grow(path, at, ms) {
        var length = path.getTotalLength ? path.getTotalLength() : 0;

        if (!length) {
            return;
        }

        path.style.strokeDasharray = length + ' ' + length;
        path.style.strokeDashoffset = String(length);
        path.getBoundingClientRect();
        path.style.transition = 'stroke-dashoffset ' + ms + 'ms ease-out ' + at + 'ms';
        path.style.strokeDashoffset = '0';
        window.setTimeout(function () {
            path.style.transition = '';
            path.style.strokeDasharray = '';
            path.style.strokeDashoffset = '';
        }, at + ms + 50);
    }

    // The data threads of a template are the ones its fields hold
    // (ws_flow_template_threads(): from, to, the setting), drawn with the
    // canvas (drawData()): each gives the lines drawn for it.
    function drawThreads(threads) {
        return threads.map(function (thread) {
            var at = '[data-from="' + String(thread.from).replace(/"/g, '') + '"][data-to="' + String(thread.to).replace(/"/g, '')
                + '"][data-field="' + String(thread.key).replace(/"/g, '') + '"]';

            return Array.prototype.slice.call(ui.svg.querySelectorAll('.wsf-thread' + at));
        });
    }

    // The template's boxes, arrows and threads appear at the times of
    // template.motion (ws_flow_template_motion()), all at once with reduced
    // motion; then the setup panel slides in.
    function arrive(template) {
        var motion = template.motion || { boxes: [], arrows: [], threads: [], panel: 0 };
        var still = stillMotion();
        var flow = state.flow;
        var paths = drawThreads(motion.threads || []);

        if (!flow) {
            return;
        }

        if (!still) {
            motion.boxes.forEach(function (item) {
                var box = ui.boxes.querySelector('.pgc-node[data-node="' + item.id + '"]');

                if (box) {
                    box.style.animationDelay = item.at + 'ms';
                    box.style.animationDuration = item.ms + 'ms';
                    box.classList.add('wsf-arrive');
                    box.addEventListener('animationend', function () {
                        box.classList.remove('wsf-arrive');
                        box.style.animationDelay = '';
                        box.style.animationDuration = '';
                    }, { once: true });
                }
            });

            motion.arrows.forEach(function (item) {
                var line = ui.svg.querySelector('.pgc-edge[data-edge="' + item.edge + '"] .pgc-edge-line');

                if (line) {
                    line.classList.add('wsf-arrow-hold');
                    window.setTimeout(function () { line.classList.remove('wsf-arrow-hold'); }, item.at + item.ms);
                    grow(line, item.at, item.ms);
                }
            });

            motion.threads.forEach(function (item, index) {
                (paths[index] || []).forEach(function (path) {
                    grow(path, item.at, item.ms);
                });
            });
        }

        if (!(template.settings || []).length) {
            return;
        }

        state.arriving = window.setTimeout(function () {
            if (state.flow === flow) {
                setupPanel(template);
            }
        }, still ? 0 : motion.panel);
    }

    function closeSetup() {
        window.clearTimeout(state.arriving);

        if (ui.setup) {
            K.clear(ui.setup);
            ui.setup.classList.add('d-none');
        }
    }

    // What a setting holds now: the value of its first box on the canvas.
    function settingValue(setting) {
        var target = setting.targets[0];
        var node = nodeById(target[0]);

        return node ? node.config[target[1]] : null;
    }

    // The tables a template's table setting offers, of those the person
    // reaches (ws_flow_row_tables()): only those whose rows they may change
    // once one of its boxes adds or changes rows, as the server refuses any
    // other (ws_flow_template_table_refusal()). A template that asks which
    // answer goes into which column needs a record link column besides, one
    // that asks which column is which a column for each
    // (ws_flow_template_roles_tables(), the template's tables).
    function setupTables(template, setting) {
        var kinds = {};

        (template.graph.nodes || []).forEach(function (node) { kinds[node.id] = node.kind; });

        var writes = setting.targets.some(function (target) { return (kinds[target[0]] === 'row_add') || (kinds[target[0]] === 'row_set'); });

        var answered = asksAnswers(template);

        return stepLists().tables.filter(function (table) {
            return (!writes || !!table.edit) && (!template.tables || (template.tables.indexOf(table.id) !== -1)) && (!answered || (!!answerLinkColumn(table.columns, {}) && !!answerColumns(table).length));
        });
    }

    function asksAnswers(template) {
        return (template.settings || []).some(function (setting) { return setting.type === 'cells'; });
    }

    // The columns of a table the setup asks an answer for
    // (ws_flow_template_cell_types()).
    function answerColumns(table) {
        return ((table && table.columns) || []).filter(function (column) { return (FL.template_cell_types || []).indexOf(column.type) !== -1; });
    }

    // The answer offered for each column at first: the one named as the
    // column is, each once. Column id => field id.
    function answersByName(columns, outputs) {
        var picked = {};
        var used = {};

        columns.forEach(function (column) {
            var match = outputs.filter(function (output) { return !used[output.key] && (K.foldText(output.label) === K.foldText(column.name)); })[0];

            if (match) {
                used[match.key] = true;
                picked[column.id] = answerField(match);
            }
        });

        return picked;
    }

    // The field a value form_answer_<field id> gives the answer of.
    function answerField(output) {
        return parseInt(String(output.key).replace('form_answer_', ''), 10) || 0;
    }

    // Which answer goes into which column: a list of the form's answers for
    // each column of the table, drawn again as another form or table is
    // chosen, and the column that keeps the submission's link.
    function setupCells(answers) {
        var box = el('div', 'wsf-setup-cells');

        box.setAttribute('role', 'group');
        box.setAttribute('aria-label', t(SETTINGS.cells));
        box.tabIndex = -1;
        box.redraw = function () {
            var form = recordForm({ record: 'form', page_id: answers.form });
            var table = stepLists().tables.filter(function (item) { return item.id === answers.table; })[0];
            var columns = answerColumns(table);
            // The answers alone: a column is told a field, not the title
            // beside it (form_answer_<field id>_title).
            var outputs = form ? form.outputs.filter(function (output) { return /^form_answer_\d+$/.test(output.key); }) : [];

            K.clear(box);
            answers.cells = {};

            if (!form || !table) {
                box.appendChild(el('div', 'pg-field-help', t('fl_tpl_cells_first')));
                return;
            }

            answers.cells = answersByName(columns, outputs);
            columns.forEach(function (column) {
                var pick = K.select([['0', t('fl_tpl_cells_none')]].concat(outputs.map(function (output) {
                    return [String(answerField(output)), output.label];
                })), String(answers.cells[column.id] || 0));

                pick.addEventListener('change', function () {
                    if (pick.value === '0') {
                        delete answers.cells[column.id];
                    } else {
                        answers.cells[column.id] = parseInt(pick.value, 10);
                    }
                });
                box.appendChild(field(column.name, pick));
            });

            var link = answerLinkColumn(table.columns, {});

            box.appendChild(el('div', 'pg-field-help', t('fl_tpl_cells_help')));

            if (link) {
                box.appendChild(el('div', 'pg-field-help', String(formWords().link || '').replace('%s', function () { return link.name; })));
            }
        };
        box.redraw();

        return box;
    }

    // The column or choice each role of a template stands at in a table: the
    // one it stood at before, while the table has it or one of the same name;
    // else, for a role never answered, the one named as the role is, or the
    // only one of a type no other role takes. A role left out is asked.
    // before: role => { value, name }, role => value given back.
    function rolesAt(roles, before, columns) {
        var at = {};
        var used = {};

        roles.forEach(function (role) {
            var column = role.of && columns.filter(function (item) { return item.id === at[role.of]; })[0];
            var offered = roleOffers(role, columns, column).filter(function (item) { return !used[(role.of || '') + ':' + item.value]; });
            var was = before[role.key];
            var named = function (name) { return offered.filter(function (item) { return K.foldText(item.name) === K.foldText(name); })[0]; };
            var found;

            if (was) {
                found = offered.filter(function (item) { return (item.value === was.value) && (item.name === was.name); })[0] || named(was.name);
            } else {
                var rivals = roles.filter(function (item) { return !role.of && !item.of && item.types.some(function (type) { return role.types.indexOf(type) !== -1; }); });

                found = named(role.label) || (((offered.length === 1) && (rivals.length === 1)) ? offered[0] : null);
            }

            if (found) {
                at[role.key] = found.value;
                used[(role.of || '') + ':' + found.value] = true;
            }
        });

        return at;
    }

    // What a role may be answered with: the columns of its types, or the
    // choices of the status column given for the role it hangs on.
    function roleOffers(role, columns, column) {
        if (role.of) {
            return ((column && column.options && column.options.choices) || []).map(function (choice) { return { value: choice.key, name: choice.label }; });
        }

        return columns.filter(function (item) { return role.types.indexOf(item.type) !== -1; }).map(function (item) { return { value: item.id, name: item.name }; });
    }

    // Which column is which: a list of the table's columns for each role,
    // and of the status column's choices for the roles that are one of them,
    // drawn again as another table or status column is chosen.
    function setupRoles(setting, answers) {
        var box = el('div', 'wsf-setup-cells');
        var chosen = {};
        var draw = function (focus) {
            var table = stepLists().tables.filter(function (item) { return item.id === answers.table; })[0];
            var columns = (table && table.columns) || [];

            K.clear(box);
            answers.roles = {};

            if (!table) {
                box.appendChild(el('div', 'pg-field-help', t('fl_tpl_roles_first')));
                return;
            }

            answers.roles = rolesAt(setting.roles, chosen, columns);
            setting.roles.forEach(function (role) {
                var column = role.of && columns.filter(function (item) { return item.id === answers.roles[role.of]; })[0];
                var offered = roleOffers(role, columns, column);
                var keep = function (value) {
                    var item = offered.filter(function (one) { return String(one.value) === String(value); })[0];

                    chosen[role.key] = item || { value: '', name: '' };
                };
                var pick = K.select([['', t(role.of ? 'fl_tpl_roles_choice' : 'fl_tpl_roles_column')]].concat(offered.map(function (item) {
                    return [String(item.value), item.name];
                })), String(answers.roles[role.key] || ''));

                if (answers.roles[role.key]) {
                    keep(answers.roles[role.key]);
                }

                pick.setAttribute('data-role', role.key);
                pick.addEventListener('change', function () {
                    keep(pick.value);

                    // Its choices follow a status column.
                    if (setting.roles.some(function (item) { return item.of === role.key; })) {
                        draw(role.key);
                    } else if (chosen[role.key].name === '') {
                        delete answers.roles[role.key];
                    } else {
                        answers.roles[role.key] = chosen[role.key].value;
                    }
                });
                box.appendChild(field(role.label, pick));

                if (focus === role.key) {
                    pick.focus();
                }
            });
        };

        box.setAttribute('role', 'group');
        box.setAttribute('aria-label', t(SETTINGS.roles));
        box.tabIndex = -1;
        box.redraw = function () { draw(''); };
        box.redraw();

        return box;
    }

    // panel holds the drawn controls that name the table's columns, which
    // follow the form and the table.
    function setupControl(setting, answers, template, panel) {
        var type = setting.type;
        var value = settingValue(setting);
        var control;
        var followed = function () {
            [panel.cells, panel.roles].forEach(function (drawn) {
                if (drawn) {
                    drawn.redraw();
                }
            });
        };

        answers[type] = value;

        // A box with no channel yet is offered the flow's home, the channel
        // a flow opened from a channel lives in.
        if (type === 'channel') {
            if (!value && noChannels()) {
                control = emptyList(t(SETTINGS[type] || type), stepLists().lists.channels.why, '');
                control.setAttribute('data-setting', type);

                return control;
            }

            answers.channel = value || (state.flow && state.flow.channel_id) || 0;
            control = channelPick({ channel_id: answers.channel }, t('fl_post_pick'));
            control.addEventListener('change', function () { answers.channel = parseInt(control.value, 10) || 0; });
        } else if (type === 'text') {
            control = el('textarea', 'pg-input pg-input-sm');
            control.rows = 3;
            control.maxLength = 4000;
            control.value = value || '';
            control.addEventListener('input', function () { answers.text = control.value; });
        } else if (type === 'table') {
            // The table's own columns and rows are cleared by the server on
            // a change (ws_flow_template_apply()), as the box form does.
            var offered = setupTables(template, setting);
            var known = offered.some(function (table) { return table.id === value; });

            control = K.select([[0, t('fl_row_table_pick')]].concat(offered.map(function (table) { return [table.id, table.name]; })), known ? value : 0);
            answers.table = known ? value : 0;
            control.addEventListener('change', function () {
                answers.table = parseInt(control.value, 10) || 0;
                followed();
            });
        } else if (type === 'form') {
            // The forms whose submissions the person may read
            // (ws_flow_form_answer_forms()).
            var forms = (recordRead({ record: 'form' }) || {}).forms || [];

            answers.form = forms.some(function (item) { return item.id === value; }) ? value : 0;
            control = K.select([[0, t('fl_tpl_form_pick')]].concat(forms.map(function (item) { return [item.id, item.name]; })), answers.form);
            control.addEventListener('change', function () {
                answers.form = parseInt(control.value, 10) || 0;
                followed();
            });
        } else if (type === 'cells') {
            control = panel.cells = setupCells(answers);
        } else if (type === 'roles') {
            control = panel.roles = setupRoles(setting, answers);
        } else if (type === 'person') {
            control = el('div', 'wsf-people-list');
            control.setAttribute('role', 'group');
            answers.person = (value || []).slice();
            (BOOT.people || []).forEach(function (member) {
                var row = el('label', 'wsf-person');
                var check = el('input', 'check m-0');

                check.type = 'checkbox';
                check.checked = answers.person.indexOf(member.id) !== -1;
                check.addEventListener('change', function () {
                    answers.person = answers.person.filter(function (id) { return id !== member.id; });

                    if (check.checked) {
                        answers.person.push(member.id);
                    }
                });
                row.appendChild(check);
                row.appendChild(document.createTextNode(member.name));
                control.appendChild(row);
            });
        } else if (type === 'time') {
            control = dateInput('time', value, function (typed) { answers.time = typed; });
        } else if ((type === 'page') || (type === 'group')) {
            // The list pages a records box may read, the contact groups an
            // e-mail box may send to, those a contact group box may change;
            // the server checks each on publish.
            var changes = setting.targets.some(function (target) {
                return (template.graph.nodes || []).some(function (node) { return (node.id === target[0]) && (node.kind === 'contact_group'); });
            });
            var choices = (type === 'page')
                ? recordsPages().map(function (item) { return [item.id, item.title ? item.title + ' (' + item.name + ')' : item.name]; })
                : (changes ? stepLists().groups : mailGroups()).map(function (item) { return [item.id, item.name]; });
            var listed = choices.some(function (item) { return item[0] === value; });

            answers[type] = listed ? value : 0;
            control = K.select([[0, t((type === 'page') ? 'fl_records_page_pick' : 'fl_email_group_pick')]].concat(choices), answers[type]);
            control.addEventListener('change', function () { answers[type] = parseInt(control.value, 10) || 0; });
        } else if (type === 'place') {
            // Where the person may write a post, asked while there are
            // several (ws_flow_template_places()).
            answers.place = setting.places.some(function (item) { return item.id === value; }) ? value : 0;
            control = K.select([[0, t('fl_post_box_home_pick')]].concat(setting.places.map(function (item) { return [item.id, item.name]; })), answers.place);
            control.addEventListener('change', function () { answers.place = parseInt(control.value, 10) || 0; });
        } else if (type === 'day') {
            // A weekly start keeps its days as a list; the setup asks one.
            var day = (Array.isArray(value) && value.length) ? value[0] : 1;

            answers.day = day;
            control = K.select([1, 2, 3, 4, 5, 6, 7].map(function (item) { return [item, t(DAYS[item])]; }), day);
            control.addEventListener('change', function () { answers.day = parseInt(control.value, 10) || 0; });
        } else {
            control = el('input', 'pg-input pg-input-sm');
            control.type = (type === 'url') ? 'url' : 'text';
            control.value = value || '';

            if (type === 'subject') {
                control.maxLength = 250;
            }

            control.addEventListener('input', function () { answers[type] = control.value; });
        }

        control.setAttribute('data-setting', type);

        // A list page's help says which records a run leaves out.
        var help = { address: 'fl_email_to_help', place: 'fl_post_box_home_help', page: 'fl_records_only_new_help', table: template.tables ? 'fl_tpl_table_roles_help' : (asksAnswers(template) ? 'fl_tpl_table_link_help' : '') }[type];

        return field(t(SETTINGS[type] || type), control, help ? t(help) : '');
    }

    // The template's few settings, then Open on canvas (the answers into the
    // draft) or Publish now (into the draft, then published). The server
    // checks the answers again (ws_flow_template_setup()).
    function setupPanel(template) {
        var answers = {};
        var panel = { cells: null, roles: null };
        var flow = state.flow;
        var error = el('div', 'wsf-setup-error d-none');
        var actions = el('div', 'wsf-setup-actions');
        var openIt = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_tpl_open'), 'bi-bounding-box');
        var publishIt = K.lookButton('pg-button pg-button-fill pg-button-sm', t('fl_tpl_publish'), 'bi-send');
        var close = K.button('pg-icon-button pg-icon-button-sm wsf-setup-close', '', 'bi-x-lg', t('close'));
        var title = el('h2', 'wsf-setup-title', t('fl_tpl_setup'));

        closeSetup();
        // The first box took the focus as the flow was placed, which chose
        // it: its settings open over the canvas's right edge, where this
        // panel stands, so it is let go.
        select(null);
        title.id = 'wsf-setup-title';
        close.setAttribute('aria-label', t('fl_tpl_close'));
        close.addEventListener('click', closeSetup);
        ui.setup.appendChild(close);
        ui.setup.appendChild(title);
        ui.setup.appendChild(el('p', 'wsf-setup-help', t('fl_tpl_setup_help', template.title)));
        template.settings.forEach(function (setting) {
            var asked = setupControl(setting, answers, template, panel);

            // What was refused is no longer said once it is answered.
            asked.addEventListener('change', function () {
                var refused = asked.querySelector('.is-invalid');

                if (refused) {
                    refused.classList.remove('is-invalid');
                    error.classList.add('d-none');
                }
            });
            ui.setup.appendChild(asked);
        });
        error.setAttribute('role', 'alert');
        ui.setup.appendChild(error);

        var send = function (publishing) {
            var control = publishing ? publishIt : openIt;

            openIt.disabled = publishIt.disabled = true;
            error.classList.add('d-none');
            Array.prototype.forEach.call(ui.setup.querySelectorAll('.is-invalid'), function (item) { item.classList.remove('is-invalid'); });

            flush().then(function () {
                if ((state.flow !== flow) || state.dirty || state.saveError || state.conflict) {
                    throw new Error(state.saveError || state.conflict || t('fl_unsaved'));
                }

                return K.api('ws_flow_template_setup', { flow_id: flow.id, draft_rev: flow.draft_rev, key: template.key, answers: answers, publish: publishing });
            }).then(function (data) {
                var view = { x: state.view.x, y: state.view.y, k: state.view.k };

                state.refocus = publishing ? 'status' : 'box-' + template.graph.nodes[0].id;
                show(data.flow);
                state.view = view;
                applyView();

                if (data.publish_error) {
                    K.toast(data.publish_error, 'danger');
                } else if (data.published) {
                    K.toast(t('fl_tpl_published'), 'success');
                }
            }).catch(function (failure) {
                openIt.disabled = publishIt.disabled = false;

                if (failure.field === 'changed_meanwhile') {
                    closeSetup();
                    conflict(failure.message);
                    return;
                }

                var bad = failure.field ? ui.setup.querySelector('[data-setting="' + failure.field + '"]') : null;

                error.textContent = failure.message || t('fl_unsaved');
                error.classList.remove('d-none');

                if (bad) {
                    bad.classList.add('is-invalid');
                }

                (bad || control).focus();
            });
        };

        openIt.addEventListener('click', function () { send(false); });
        publishIt.addEventListener('click', function () { send(true); });
        actions.appendChild(openIt);
        actions.appendChild(publishIt);
        ui.setup.appendChild(actions);
        ui.setup.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.stopPropagation();
                closeSetup();
                ui.viewport.focus();
            }
        });
        ui.setup.classList.remove('d-none');

        var first = ui.setup.querySelector('[data-setting]');

        (first && first.matches('input, select') ? first : (ui.setup.querySelector('input') || openIt)).focus();
    }

    // ── A scheduled action on the canvas ───────────────────────────────

    // The boxes of a scheduled action (ws_scheduled_graph()) in the group
    // colours of the flow boxes that will keep them: its "when" a start, a
    // condition logic, its step a task, a follow-up the start of another
    // action.
    var ACTION_KINDS = {
        when: 'wsf-group-start',
        condition: 'wsf-group-logic',
        step: 'wsf-group-people',
        follow: 'wsf-group-system'
    };

    // A staff member's scheduled action drawn read-only in place of the
    // flow list (Show on canvas on a card of its "Not converted" group): its "when", conditions, step
    // and follow-ups as boxes with the arrows between them, on a canvas
    // that scrolls; the actions that start it, those it starts and its
    // retry as chips above. Nothing is changed here: Edit (options.edit)
    // opens it as a flow on the canvas, Back shows the flow list again,
    // its "Not converted" group in view. The boxes
    // are a list in the order of the arrows for the keyboard and screen
    // readers, each with all of its text.
    function showAction(item, graph, options) {
        // An answer that comes once the person has left the list is not shown.
        if (!state.listing) {
            return;
        }

        var nodes = (graph && graph.nodes) || [];
        var chips = (graph && graph.chips) || {};
        var pad = 24;
        var width = Math.max.apply(null, [0].concat(nodes.map(function (node) { return node.x + BOX_W; }))) + 2 * pad;
        var height = Math.max.apply(null, [0].concat(nodes.map(function (node) { return node.y + BOX_H; }))) + 2 * pad;
        var byId = {};

        options = options || {};
        listing(false);
        state.section = 'action';
        K.clear(ui.bar);
        K.clear(ui.scheduled);
        ui.empty.classList.add('d-none');
        ui.stage.classList.add('d-none');
        ui.scheduled.classList.remove('d-none');

        viewBack(t('sa_canvas_back'), function () {
            state.refocus = 'sched-refused flows-search';
            showNone();
        }, 'sa-back');
        ui.bar.appendChild(el('span', 'fw-semibold wsf-name-text', item.name));
        ui.bar.appendChild(el('span', 'ws-sa-state ws-sa-state-' + item.status, item.status_label));
        ui.bar.appendChild(el('span', 'pg-toolbar-grow'));

        if (options.edit) {
            var edit = K.lookButton(BAR_QUIET, t('edit'), 'bi-pencil');
            edit.addEventListener('click', options.edit);
            ui.bar.appendChild(edit);
        }

        ui.scheduled.appendChild(el('h2', 'h5 mb-1', item.name));
        ui.scheduled.appendChild(el('p', 'small fg-secondary', t('sa_canvas_help')));

        var chipRow = el('div', 'ws-sa-graph-chips');
        var chip = function (iconName, text) {
            var part = el('span', 'badge rounded-pill badge-subtle theme-secondary border ws-sa-graph-chip');

            part.appendChild(K.icon(iconName, 'me-1'));
            part.appendChild(document.createTextNode(text));
            chipRow.appendChild(part);
        };
        var names = function (list) {
            return list.map(function (other) { return other.name; }).join(', ');
        };

        if ((chips.starters || []).length) {
            chip('bi-box-arrow-in-right', t('sa_started_by') + ': ' + names(chips.starters));
        }

        if ((chips.started || []).length) {
            chip('bi-box-arrow-right', t('sa_canvas_starts') + ': ' + names(chips.started));
        }

        if ((chips.self_retry || []).length) {
            var outcomes = chips.self_retry.filter(function (label) { return label; });

            chip('bi-arrow-counterclockwise', outcomes.length ? t('sa_canvas_retry_on', outcomes.join(', ')) : t('sa_canvas_retry'));
        }

        if (chipRow.children.length) {
            ui.scheduled.appendChild(chipRow);
        }

        var stage = el('div', 'pgc-stage ws-sa-graph');
        var layer = el('div', 'ws-sa-graph-layer');
        var svg = svgEl('svg', 'pgc-edges');
        var boxes = el('div');

        stage.style.height = Math.min(height + 2, 560) + 'px';
        layer.style.width = width + 'px';
        layer.style.height = height + 'px';
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('width', String(width));
        svg.setAttribute('height', String(height));
        svg.innerHTML = '<defs><marker id="ws-sa-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path class="pgc-arrowhead" d="M0 0L10 5L0 10z"/></marker></defs>';
        boxes.setAttribute('role', 'list');
        boxes.setAttribute('aria-label', t('sa_canvas_label'));

        nodes.forEach(function (node) {
            var box = el('div', 'pgc-node wsf-card ' + (ACTION_KINDS[node.kind] || ''));
            var text = node.kind_label + ': ' + node.label + (node.meta ? '. ' + node.meta : '');

            byId[node.id] = node;
            box.tabIndex = 0;
            box.setAttribute('role', 'listitem');
            box.setAttribute('aria-label', text);
            box.title = node.label + (node.meta ? '\n' + node.meta : '');

            if (node.kind !== 'when') {
                box.appendChild(port('in'));
            }

            cardFace(box, K.icon(node.icon), node.kind_label);
            box.querySelector('.wsf-node-title').textContent = node.label;
            box.querySelector('.wsf-node-meta').textContent = node.meta;

            if (node.kind !== 'follow') {
                box.appendChild(port('out'));
            }

            place(box, { x: node.x + pad, y: node.y + pad });
            boxes.appendChild(box);
        });

        ((graph && graph.edges) || []).forEach(function (edge) {
            var from = byId[edge.from];
            var to = byId[edge.to];

            if (!from || !to) {
                return;
            }

            var path = curve(from.x + pad + BOX_W, from.y + pad + BOX_H / 2, to.x + pad, to.y + pad + BOX_H / 2);
            var line = svgEl('path', 'pgc-edge-line');

            line.setAttribute('d', path.d);
            line.style.markerEnd = 'url(#ws-sa-arrow)';
            svg.appendChild(line);

            // A follow-up's arrow says on which outcome it is taken, beside
            // the box it leads to.
            if (edge.label) {
                var label = svgEl('text', 'pgc-edge-label');

                label.setAttribute('x', String(to.x + pad - 8));
                label.setAttribute('y', String(to.y + pad + BOX_H / 2 - 8));
                label.setAttribute('text-anchor', 'end');
                label.textContent = edge.label;
                svg.appendChild(label);
            }
        });

        layer.appendChild(svg);
        layer.appendChild(boxes);
        stage.appendChild(layer);
        ui.scheduled.appendChild(stage);
        back.focus();
    }

    // fallback: the flow opened instead when this one cannot be.
    function open(id, fallback) {
        return leaveFlow(id).then(function (go) {
            if (!go) {
                refocus();
                return false;
            }

            return K.api('ws_flow_get', { flow_id: id }).then(function (data) {
                // Opened, its finished runs' lines were read: the Flows cell
                // follows, and its row in the list loses its dot.
                if (window.PGWsSide && window.PGWsSide.notices && (typeof data.cell_notices === 'number')) {
                    window.PGWsSide.notices('flows', data.cell_notices, data.menu_notices);
                }

                (state.flows || []).forEach(function (item) {
                    if ((parseInt(item.id, 10) || 0) === (parseInt(id, 10) || 0)) {
                        item.notice = 0;
                    }
                });

                show(data.flow);

                return true;
            });
        }).catch(function (error) {
            state.refocus = '';
            K.fail(error);

            if (!state.flow && fallback && (fallback !== id)) {
                return open(fallback);
            }

            if (!state.flow) {
                showNone();
            }

            return false;
        });
    }

    function show(flow) {
        var same = !!(state.flow && (state.flow.id === flow.id));

        settle();
        window.clearTimeout(state.saveTimer);
        closeSetup();
        endRun();
        endTrial();
        state.openSeq++;

        // The runs panel stays open while the same flow is shown again
        // (after Publish or Pause); another flow starts without it.
        if (!same) {
            endCounts();
            state.panel = '';
            state.runs = { flow: flow.id, items: [], next: null, loading: false, error: '' };
        }

        state.flow = flow;
        state.edit = (flow.access === 'edit');

        draftHanded(flow.id);

        // The notes of a drafted flow go with that flow only.
        if (state.sketch && (state.sketch.flow !== flow.id)) {
            state.sketch = null;
        }

        // Somebody who only reaches the flow reads its live graph, or the
        // draft, read-only, of a flow never published.
        state.graph = graphOf(state.edit ? flow.draft : (flow.graph || flow.draft));
        state.problems = flow.problems || [];
        state.warnings = flow.warnings || [];
        state.marks = marksOf(flow);
        state.selected = null;
        state.binding = null;

        // Shown again after Publish or Pause, the flow keeps its steps;
        // another flow starts with none.
        if (!same || !state.history) {
            state.history = historyOf(flow.id, JSON.stringify(state.graph));
        } else {
            state.history.now = JSON.stringify(state.graph);
        }

        state.dirty = false;
        state.saveError = '';
        state.conflict = '';
        state.section = '';
        ui.scheduled.classList.add('d-none');
        ui.gallery.classList.add('d-none');
        listing(false);
        ui.app.classList.remove('wsf-nothing');
        ui.app.classList.toggle('wsf-readonly', !state.edit);
        ui.conflictBox.classList.add('d-none');

        setAddress('?flow=' + flow.id);
        shownFlow(flow);

        listEntry(flow);
        drawBar();
        drawPalette();
        drawAll();
        fit();
    }

    // What a new flow is made with beyond its name and boxes: the home
    // channel of a single editor opened from a channel (mount()'s home); a
    // role-3 member's own flow has none (ws_flow_member_flow_refusal()).
    function newHome() {
        var home = state.mounted ? state.mounted.home : 0;

        return (home > 0) && !FL.member ? { channel_id: home } : {};
    }

    function createFlow() {
        leaveFlow().then(function (go) {
            if (!go) {
                return null;
            }

            return K.api('ws_flow_create', Object.assign({ name: t('fl_untitled'), graph: graphOf(null) }, newHome())).then(function (data) {
                show(data.flow);

                if (ui.name) {
                    ui.name.focus();
                    ui.name.select();
                }
            });
        }).catch(K.fail);
    }

    // ── The toolbar ────────────────────────────────────────────────────

    // "New flow", what the flow list is for, in its bar's first slot; an
    // open flow's bar has none (drawBar()). From 576 px the worded pill and
    // "Quick setup"; under it the round filled icon button and "⋯" holding
    // "Quick setup". An empty list hides both "New flow" (drawFlowsNone()):
    // its card's button is the screen's one "new".
    function newFlowButton() {
        if (!FL.build || singleFlow()) {
            return;
        }

        var create = K.lookButton(BAR_FILL + ' wsf-bar-new d-none sm:d-inline-flex', t('fl_new'), 'bi-plus-lg');
        var round = K.button('pg-icon-button pg-icon-button-fill wsf-bar-new sm:d-none', '', 'bi-plus-lg', t('fl_new'));

        create.setAttribute('data-refocus', 'new');
        [create, round].forEach(function (node) {
            node.addEventListener('click', newFlow);
            ui.bar.appendChild(node);
        });

        if (quickOffered()) {
            var quick = quickButton(BAR_QUIET);

            quick.classList.add('d-none', 'sm:d-inline-flex');
            ui.bar.appendChild(quick);
            ui.bar.appendChild(quickMenu());
        }
    }

    // "⋯" of the flow list's bar under 576 px, with "Quick setup".
    function quickMenu() {
        var wrap = el('span', 'pg-menu-wrap ws-more sm:d-none');
        var opener = K.button(BAR_ICON, '', 'bi-three-dots', t('fl_more'));
        var item = K.button('menu-item pg-link-body-emphasis', t('fl_quick_title'), 'bi-magic');
        var menu = el('ul', 'menu pg-menu-end');

        opener.setAttribute('data-bs-toggle', 'menu');
        opener.setAttribute('data-bs-strategy', 'fixed');
        opener.setAttribute('aria-haspopup', 'menu');
        opener.setAttribute('aria-expanded', 'false');
        item.addEventListener('click', function () { openQuick(opener); });
        menu.appendChild(el('li')).appendChild(item);
        wrap.appendChild(opener);
        wrap.appendChild(menu);

        return wrap;
    }

    // New flow: with templates or the assistant to offer, the ways to start
    // come first.
    function newFlow() {
        if ((FL.templates || []).length || FL.ai_start) {
            showGallery(null);
        } else {
            createFlow();
        }
    }

    // "Quick setup" (assets/js/workspace_flow_quick.js): a flow built by
    // choices, offered to whoever builds flows beside New flow; the server
    // serves its catalogue as FL.quick.
    function quickOffered() {
        return !!(FL.build && FL.quick && window.PGWsFlowQuick && !singleFlow());
    }

    function quickButton(className) {
        var button = K.lookButton(className, t('fl_quick_title'), 'bi-magic');

        button.addEventListener('click', function () { openQuick(button); });

        return button;
    }

    // recipe: a recipe's key to open on, its start chosen and its steps
    // added ('' or none: the first stage).
    function openQuick(opener, recipe) {
        leaveFlow().then(function (go) {
            if (!go) {
                return;
            }

            window.PGWsFlowQuick.open(K, FL.quick, {
                recipe: recipe || '',
                operators: stepLists().operators,
                forms: (stepLists().events || {}).forms || [],
                home: newHome().channel_id || 0,
                onDone: quickMade,
                onClose: function () {
                    if (opener && document.body.contains(opener)) {
                        opener.focus();
                    }
                }
            });
        }).catch(K.fail);
    }

    // The flow the quick setup made opens on the canvas, as one New flow
    // makes; a publish the server refused leaves it a draft and says why.
    function quickMade(result) {
        if (!result || !result.flow || !state.mounted) {
            return;
        }

        keepEntry(result.flow);
        show(result.flow);

        if (result.publish_error) {
            K.toast(t('fl_quick_not_started', result.publish_error), 'warning');
        } else if (result.published) {
            K.toast(t('fl_quick_started'), 'success');
        }
    }

    // The page's back arrow goes back to the flow list; a single editor has
    // none (the layer around it closes it).
    function backToList() {
        if (!singleFlow()) {
            K.viewBack(t('fl_list_back'), showList, 'flows');
        }
    }

    // A live flow whose start box is "At a time": Run now in place of Run,
    // through that box (ws_flow_run_now()).
    function timeStarted() {
        return !!(state.flow && (state.flow.start === 'time'));
    }

    // A flow that may be run now: live, published, and the person's to edit
    // or to run (ws_flow_run_start_check() decides the rest). One that starts
    // at a time only where the server offers Run now (run_now: whoever may
    // change it, while its time start still runs).
    function runnable() {
        var flow = state.flow;

        if (!flow || (flow.status !== 'live') || !(flow.version > 0)) {
            return false;
        }

        // An event, a channel join or the flow's web address starts it, not
        // a person: the server refuses Run for it ("not started by hand").
        if (flow.start && (flow.start !== 'manual') && (flow.start !== 'time')) {
            return false;
        }

        return timeStarted() ? !!flow.run_now : ((flow.access === 'edit') || (flow.access === 'run'));
    }

    // Run starts the live version: quiet beside Publish, filled where the
    // bar has no Publish (somebody who runs the flow, or edits it without
    // publishing it).
    function runButton(filled) {
        ui.runButton = null;

        if (!runnable()) {
            return;
        }

        var now = timeStarted();
        var run = barButton(filled ? BAR_FILL : BAR_QUIET, t(now ? 'fl_run_now' : 'fl_run'), now ? 'bi-lightning' : 'bi-play');

        run.title = t(now ? 'fl_run_now_help' : 'fl_run_help');
        run.setAttribute('data-refocus', 'run');
        run.disabled = (state.starting === 'send');
        run.addEventListener('click', startRun);
        ui.runButton = run;
        ui.bar.appendChild(run);
    }

    // The runs, or one of them, shown in the side panel. A box or an arrow
    // selected meanwhile takes the panel over (the outline aside) while
    // state.panel stays 'runs', so the list is back once nothing is selected.
    function runsShown() {
        return !!(state.run || ((state.panel === 'runs') && (!state.selected || state.outline)));
    }

    // "Flow runs" says by being pressed what the side panel shows; drawn
    // again with the side panel, which a selection redraws alone.
    function markRunsButton() {
        var runs = ui.bar ? ui.bar.querySelector('[data-refocus="runs"]') : null;

        if (runs) {
            pressedLook(runs, runsShown());
        }
    }

    // "Flow runs": the runs in the side panel, pressed while they or one of
    // them is shown. A flow never published has none.
    function runsButton() {
        if (!state.flow || !(state.flow.version > 0)) {
            return;
        }

        var shown = runsShown();
        var runs = barButton(BAR_QUIET, '', 'bi-clock-history');

        // Its words from 1280 px up; narrower, its icon with the words as
        // its name and tooltip, so the bar keeps to one row longer.
        runs.appendChild(el('span', 'd-none xl:d-inline', t('fl_runs')));
        runs.title = t('fl_runs');
        runs.setAttribute('aria-label', t('fl_runs'));
        pressedLook(runs, shown);
        runs.setAttribute('aria-controls', ui.side.id);
        runs.setAttribute('data-refocus', 'runs');
        runs.addEventListener('click', toggleRuns);
        ui.bar.appendChild(runs);
    }

    // The bar of an open flow, in three parts: at the left the flow itself
    // (its name, status pill and save state), in the middle the view
    // (Canvas or List), at the right what is done with it (the problems,
    // its runs, Run, Publish and "⋯"). Undo, Redo and the data threads are
    // on the canvas's bottom strip, redrawn with the bar (drawStrip()).
    // "New flow" is the flow list's, not the window's.
    function drawBar() {
        var flow = state.flow;
        var publishing = state.edit && flow.manage;

        K.clear(ui.bar);
        backToList();

        if (state.edit) {
            ui.name = el('input', 'pg-input pg-input-sm wsf-name');
            ui.name.type = 'text';
            ui.name.maxLength = 160;
            ui.name.value = flow.name;
            ui.name.setAttribute('aria-label', t('fl_name'));
            ui.name.setAttribute('data-refocus', 'name');
            ui.name.addEventListener('input', function () {
                if (ui.name.value.trim() !== '') {
                    flow.name = ui.name.value.trim();
                    shownFlow(flow);
                    changed(false);
                }
            });
            ui.bar.appendChild(ui.name);
        } else {
            var nameText = el('span', 'fw-semibold wsf-name-text', flow.name);

            ui.name = null;
            nameText.tabIndex = -1;
            nameText.setAttribute('data-refocus', 'name');
            ui.bar.appendChild(nameText);
        }

        if (state.popFlow !== flow.id) {
            state.pop = '';
            state.popFlow = flow.id;
        }

        ui.pops = {};
        ui.bar.appendChild(barWindow('flow', K.button('pg-icon-button pg-icon-button-sm wsf-name-more', '', 'bi-chevron-down', t('fl_flow_about')), t('fl_flow_about'), function () { openPop('flow'); }));

        // Publish and Pause redraw the bar; the focus then goes to the
        // status they changed.
        ui.status = statusPill(flow);
        // Under 768 px the pill is a dot: its words (and the save state,
        // drawState()) stay its tooltip and, visually hidden, its text.
        ui.status.setAttribute('data-words', ui.status.textContent);
        ui.status.title = ui.status.textContent;
        ui.status.tabIndex = -1;
        ui.status.setAttribute('data-refocus', 'status');
        ui.bar.appendChild(ui.status);

        ui.unpublished = el('span', 'small fg-secondary wsf-unpublished d-none', t('fl_unpublished'));
        ui.bar.appendChild(ui.unpublished);
        ui.save = el('span', 'small fg-secondary wsf-save');
        ui.save.setAttribute('role', 'status');
        ui.bar.appendChild(ui.save);

        // Somebody who only reads the flow has no save state: the bar says
        // in its place why nothing can be changed. A run shown says so in
        // its own bar above the canvas.
        if (!state.edit && !state.run && !state.trial) {
            ui.bar.appendChild(el('span', 'small fg-secondary wsf-read-only', t('fl_read_only')));
        }

        ui.bar.appendChild(viewSwitch());

        drawStrip();

        ui.sideProblems = null;

        // While the draft is tried, the bar says so and how to end it;
        // nothing else is done with the flow meanwhile.
        if (state.trial) {
            trialBar();
            barRows();
            ui.publish = null;

            if (state.pop) {
                openPop(state.pop);
            }

            return;
        }

        if (state.edit) {
            ui.problemButton = barButton(BAR_QUIET, '', '');
            ui.bar.appendChild(barWindow('problems', ui.problemButton, t('fl_problems_list'), showProblems));
            ui.sideProblems = ui.pops.problems.pop;
        }

        runsButton();
        countsButton();
        tryButton();
        runButton(!publishing);

        // Only the owner publishes: a published flow runs with the owner's
        // rights, so a colleague shared at edit changes the draft and the
        // server refuses them a publish (ws_flow_publish_check()).
        // Publish and ⋯ end the bar's first row where it takes two rows
        // (768 to 1199 px): the break before them is drawn only there.
        ui.bar.appendChild(el('span', 'wsf-bar-break'));

        if (publishing) {
            ui.publish = barButton(BAR_FILL + ' wsf-bar-end', t('fl_publish'), 'bi-send');
            ui.publish.addEventListener('click', publish);
            ui.bar.appendChild(ui.publish);
        } else {
            ui.publish = null;

            if (state.edit) {
                ui.bar.appendChild(el('span', 'small fg-secondary wsf-publish-owner wsf-bar-end', t('fl_publish_owner')));
            }
        }

        moreMenu();
        barRows();
        drawState();

        if (state.pop) {
            openPop(state.pop);
        }
    }

    // The view switch and the tools after it, up to Publish, held in one
    // group (.wsf-bar-tools). From 768 px it draws no box of its own, so the
    // bar lays them out as before; under 768 px it is the bar's second row,
    // one line that scrolls sideways under the head row (the flow, its
    // state, Publish, ⋯). "Add a box" joins it there.
    function barRows() {
        var view = null;

        Array.prototype.forEach.call(ui.bar.children, function (child) {
            if (!view && child.classList.contains('wsf-view')) {
                view = child;
            }
        });

        if (!view) {
            return;
        }

        var tools = el('div', 'wsf-bar-tools');

        ui.bar.insertBefore(tools, view);

        while (tools.nextSibling && !tools.nextSibling.classList.contains('wsf-bar-break')) {
            tools.appendChild(tools.nextSibling);
        }

        if (ui.addBox && !state.embed && !state.trial) {
            tools.appendChild(ui.addBox);
        }
    }

    // A window of the bar under its button: the flow's facts under the
    // chevron beside its name, the problems under their button. One is open
    // at a time; the button again, Esc (the focus back on the button) or a
    // press outside it closes it.
    function barWindow(kind, button, label, open) {
        var wrap = el('span', 'pg-menu-wrap wsf-pop-wrap');
        var pop = el('section', 'wsf-pop wsf-pop-' + kind + ' d-none');

        pop.id = 'wsf-pop-' + kind;
        pop.setAttribute('role', 'dialog');
        pop.setAttribute('aria-label', label);
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('aria-controls', pop.id);
        button.setAttribute('data-refocus', 'pop-' + kind);
        button.addEventListener('click', function () {
            if (state.pop === kind) {
                openPop('');
            } else {
                open();
            }
        });
        // Esc in the window or on its button while it is open.
        wrap.addEventListener('keydown', function (event) {
            if ((event.key === 'Escape') && !event.defaultPrevented && (state.pop === kind)) {
                event.preventDefault();
                event.stopPropagation();
                openPop('', true);
            }
        });
        wrap.appendChild(button);
        wrap.appendChild(pop);
        ui.pops[kind] = { button: button, pop: pop };

        return wrap;
    }

    // The bar's window of that kind opened ('' closes the open one), drawn
    // afresh as it opens; back puts the focus on the button of the one closed.
    function openPop(kind, back) {
        var was = state.pop;

        state.pop = (kind && ui.pops && ui.pops[kind]) ? kind : '';
        Object.keys(ui.pops || {}).forEach(function (name) {
            var item = ui.pops[name];
            var on = name === state.pop;

            item.button.setAttribute('aria-expanded', on ? 'true' : 'false');
            item.pop.classList.toggle('d-none', !on);

            if (on) {
                K.clear(item.pop);

                if (name === 'flow') {
                    sideFlow(item.pop);
                } else {
                    drawProblems();
                }

                placePop(item.pop);
            }
        });

        if (back && was && ui.pops[was]) {
            var to = ui.pops[was].button;

            // Under 768 px the flow's card opens from ⋯, its chevron hidden.
            if (to.offsetParent === null) {
                to = ui.bar.querySelector('[data-refocus="more"]') || to;
            }

            to.focus();
        }
    }

    // A press outside the open window and its button closes it.
    function popOutside(event) {
        var item = state.pop && ui.pops ? ui.pops[state.pop] : null;

        if (item && !item.pop.contains(event.target) && !item.button.contains(event.target)) {
            openPop('');
        }
    }

    // A window kept inside the screen, 16 px from either side.
    function placePop(pop) {
        pop.style.left = '';
        pop.style.right = '';

        var rect = pop.getBoundingClientRect();
        var room = document.documentElement.clientWidth;
        var shift = (rect.right > room - 16) ? (room - 16 - rect.right) : ((rect.left < 16) ? (16 - rect.left) : 0);

        if (shift) {
            pop.style.left = (pop.offsetLeft + shift) + 'px';
            pop.style.right = 'auto';
        }
    }

    // A button of the bar in the panel's look: its icon, then its label;
    // or the icon only, the label its name and its tooltip.
    function barButton(className, label, iconName, iconOnly) {
        var button = el('button', className);

        button.type = 'button';

        if (iconName) {
            button.appendChild(K.icon(iconName));
        }

        if (iconOnly) {
            button.title = label;
            button.setAttribute('aria-label', label);
        } else if (label) {
            button.appendChild(document.createTextNode(label));
        }

        return button;
    }

    // A toggle of the bar pressed or not: said by aria-pressed, shown by
    // the quiet fill of an icon button, or by the accent ink of a quiet
    // one (it has its fill at rest).
    function pressedLook(button, on) {
        button.setAttribute('aria-pressed', on ? 'true' : 'false');

        if (button.classList.contains('pg-button')) {
            button.classList.toggle('fg-primary', on);
        }
    }

    // A control of the bar that may be pressed or not, drawn dimmed while
    // it cannot: the panel's icon button has no look of its own for that.
    function dimmed(button, off) {
        button.disabled = off;
        button.classList.toggle('opacity-50', off && button.classList.contains('pg-icon-button'));
    }

    // Canvas or List: the flow drawn, or its boxes in the order of their
    // arrows (the outline, the default under 768 px). The middle of the
    // bar; the choice is kept until the screen is left.
    function viewSwitch() {
        // Centred between the two ends of the bar; under 768 px it starts
        // its row, wherever the bar wraps. Where the bar is short of room
        // it gives way first: its icons only, the labels kept for screen
        // readers (.pg-seg-icons), so Publish and ⋯ stay on the first row.
        var group = el('div', 'pg-seg pg-seg-icons md:mx-auto wsf-view');

        group.setAttribute('role', 'group');
        group.setAttribute('aria-label', t('fl_view'));

        [[false, 'fl_canvas', 'bi-diagram-3', 'view-canvas'], [true, 'fl_view_list', 'bi-list-ol', 'view-list']].forEach(function (item) {
            var choice = barButton('pg-seg-item', '', item[2]);

            choice.appendChild(el('span', 'pg-seg-label', t(item[1])));
            choice.title = t(item[1]);

            choice.setAttribute('aria-pressed', (state.outline === item[0]) ? 'true' : 'false');
            choice.setAttribute('data-refocus', item[3]);

            if (item[0]) {
                choice.title = t('fl_outline_help');
            }

            choice.addEventListener('click', function () {
                if (state.outline === item[0]) {
                    return;
                }

                state.outline = item[0];
                state.refocus = item[3];
                drawBar();
                drawAll();

                if (!state.outline) {
                    fit();
                }
            });
            group.appendChild(choice);
        });

        return group;
    }

    // "⋯": Pause or Resume while the draft is edited, the flow's shares for
    // everybody who reaches it (to change for its owner, to read for the
    // others), keeping it as a template, and deleting it for its owner
    // alone.
    function moreMenu() {
        var flow = state.flow;
        var more = el('div', 'pg-menu-wrap wsf-bar-end');
        var moreButton = barButton(BAR_ICON, t('fl_more'), 'bi-three-dots', true);
        var menu = el('ul', 'menu pg-menu-end');

        moreButton.setAttribute('data-bs-toggle', 'menu');
        moreButton.setAttribute('data-bs-placement', 'bottom-end');
        moreButton.setAttribute('aria-expanded', 'false');
        moreButton.setAttribute('data-refocus', 'more');

        // Under 768 px the chevron beside the name gives way: its card opens
        // from here, the menu's first row.
        var about = K.button('menu-item pg-link-body-emphasis', t('fl_flow_about'), 'bi-info-circle');
        var aboutRow = el('li', 'md:d-none');

        about.setAttribute('aria-controls', 'wsf-pop-flow');
        about.addEventListener('click', function () {
            openPop('flow');

            // Its chevron hidden, the card takes the focus: Esc in it closes
            // it and gives the focus back to ⋯ (openPop()).
            if (ui.pops.flow) {
                ui.pops.flow.pop.tabIndex = -1;
                ui.pops.flow.pop.focus();
            }
        });
        aboutRow.appendChild(about);
        menu.appendChild(aboutRow);

        if (state.edit && (flow.status === 'live')) {
            var pause = K.button('menu-item pg-link-body-emphasis', t('fl_pause'), 'bi-pause-circle');

            pause.addEventListener('click', function () { act('ws_flow_pause', pause, t('fl_paused')); });
            menu.appendChild(el('li')).appendChild(pause);
        } else if (state.edit && (flow.status === 'paused') && flow.manage && (flow.resumes !== false)) {
            // Live again on the version it was paused at; Publish would make
            // the same draft a new version. Not on one an earlier owner
            // published: that flow is published anew.
            var resume = K.button('menu-item pg-link-body-emphasis', t('fl_resume'), 'bi-play-circle');

            resume.addEventListener('click', function () { resumeFlow(resume); });
            menu.appendChild(el('li')).appendChild(resume);
        }

        if (shareOffered()) {
            var share = K.button('menu-item pg-link-body-emphasis', flow.manage ? t('fl_share') : t('fl_shared_with'), flow.manage ? 'bi-share' : 'bi-people');

            share.setAttribute('data-wsf-share', '');
            share.addEventListener('click', openShares);
            menu.appendChild(el('li')).appendChild(share);
        }

        // Keeping the draft as a template of the site: for those who build
        // flows, on a flow they edit (ws_flow_template_save() refuses one
        // without boxes, said in the dialog).
        if (FL.template_save && state.edit) {
            var keep = K.button('menu-item pg-link-body-emphasis', t('fl_tpl_save'), 'bi-bookmark-plus');

            keep.addEventListener('click', function () { templateDialog(null); });
            menu.appendChild(el('li')).appendChild(keep);
        }

        if (flow.manage && state.edit) {
            var bin = K.button('menu-item pg-link-body-emphasis', t('fl_bin'), 'bi-trash');

            bin.addEventListener('click', binFlow);
            menu.appendChild(el('li')).appendChild(bin);
        }

        // Nothing in it but the card's row (a member's own flow they only
        // read): ⋯ only where the chevron gives way.
        if (menu.lastChild === aboutRow) {
            more.classList.add('md:d-none');
        } else {
            var line = el('li', 'md:d-none');

            line.appendChild(el('hr', 'menu-divider'));
            menu.insertBefore(line, aboutRow.nextSibling);
        }

        more.appendChild(moreButton);
        more.appendChild(menu);
        ui.bar.appendChild(more);
    }

    // The shares in "⋯": for everybody but a role-3 member on their own
    // flow, which nobody else reaches.
    function shareOffered() {
        return !memberOwn();
    }

    // The save state, the problem count and whether Publish may be pressed.
    function drawState() {
        if (!state.edit || !ui.save) {
            return;
        }

        var count = state.problems.length;
        var text = t('fl_saved');

        dimmed(ui.undo, !undoable(true));
        dimmed(ui.redo, !undoable(false));

        // A live or paused flow whose draft holds what its version does not.
        ui.unpublished.classList.toggle('d-none', !((state.flow.status !== 'draft') && (state.flow.changed || state.dirty)));

        if (state.saving) {
            text = t('fl_saving');
        } else if (state.dirty || state.saveError || state.conflict) {
            text = t('fl_unsaved');
        }

        ui.save.textContent = text;

        // Saved: a tick before the words, as the drawing has it.
        if (text === t('fl_saved')) {
            ui.save.insertBefore(K.icon('bi-check2', 'me-1'), ui.save.firstChild);
        }

        ui.save.title = state.saveError || '';

        if (ui.status) {
            ui.status.title = ui.status.getAttribute('data-words') + ' · ' + text;
        }
        ui.save.classList.toggle('fg-danger', !!(state.saveError || state.conflict));
        ui.save.classList.toggle('fg-secondary', !(state.saveError || state.conflict));

        if (state.saveError && !state.saving) {
            var retry = K.lookButton('pg-button pg-button-ghost pg-button-sm ms-1', t('fl_retry'), '');
            retry.addEventListener('click', function () {
                state.saveError = '';
                state.dirty = true;
                save();
            });
            ui.save.appendChild(retry);
        }

        // Warnings alone open the list too, but leave Publish as it is.
        var warned = state.warnings.length;

        // Problems in rose, warnings quiet with an amber mark, none a quiet
        // word that cannot be pressed.
        K.clear(ui.problemButton);
        ui.problemButton.className = 'pg-button pg-button-sm wsf-problems-button ' + (count ? 'pg-button-danger' : (warned ? 'pg-button-quiet' : 'pg-button-ghost'));
        ui.problemButton.appendChild(K.icon(count ? 'bi-exclamation-triangle' : (warned ? 'bi-exclamation-circle fg-warning' : 'bi-check2-circle')));
        // Under 768 px the icon and the count alone; the words stay the
        // button's name, visually hidden.
        ui.problemButton.appendChild(el('span', 'wsf-problems-words', count ? t('fl_problems', count) : (warned ? t('fl_warnings', warned) : t('fl_no_problems'))));

        if (count || warned) {
            var number = el('span', 'wsf-problems-count', String(count || warned));

            number.setAttribute('aria-hidden', 'true');
            ui.problemButton.appendChild(number);
        }

        if (!ui.publish) {
            return;
        }

        var allowed = !count && !state.conflict && ((state.flow.status !== 'live') || state.flow.changed || state.dirty);

        ui.publish.disabled = !allowed;
        ui.publish.title = count ? t('fl_publish_blocked') : '';
    }

    // ── Drawing ────────────────────────────────────────────────────────

    function drawAll() {
        ui.stage.classList.toggle('d-none', state.outline);
        ui.outlineBox.classList.toggle('d-none', !state.outline);
        ui.app.classList.toggle('wsf-outlined', state.outline);
        drawCanvas();

        // The side panel before the outline: a focus asked for in the side
        // (the title of a run shown) is found there before the outline's
        // drawing gives it up.
        drawSettings(true);
        drawOutline();
        drawProblems();
        drawMarks();
        drawSketch();
        drawState();
    }

    function drawCanvas() {
        K.clear(ui.boxes);
        // The ports sit on the head and the foot of a box top to bottom.
        ui.viewport.classList.toggle('wsf-down', laidDown());
        layoutMark();
        state.foldedAway = foldedAway();

        orderedNodes().forEach(function (node) {
            var box = boxNode(node);

            box.classList.toggle('d-none', !!state.foldedAway[node.id]);
            ui.boxes.appendChild(box);
        });

        drawDecor();

        drawEdges();
        drawFlag();
        ui.empty.textContent = state.edit ? t('fl_empty_canvas') : '';
        ui.empty.classList.toggle('d-none', state.graph.nodes.length > 0);
        drawPalette();
        markSelected();
        markProblems();
        mapLater();
    }

    // A box of the core (box()): its ports, focus and name are the core's;
    // its kind's head, title and line under it are the flow's.
    function boxNode(node) {
        var kind = kindOf(node);
        var box = canvas.box(node, {
            className: 'wsf-card ' + kindClasses(node.kind),
            into: kind.into,
            out: kind.out.length > 0,
            fill: function (box) {
                cardFace(box, K.flowIcon(node.kind), t(kind.name));
                box.querySelector('.wsf-node-head').appendChild(K.icon('bi-exclamation-triangle-fill', 'wsf-node-warn'));
            }
        });

        fillBox(box, node);

        return box;
    }

    // A box's face as a card: the kind's icon on a tile in its group's
    // colour, beside it three lines, the kind (with the marks a box carries),
    // the title and what it does.
    function cardFace(box, icon, kindName) {
        var tile = el('span', 'pg-icon-tile wsf-node-tile');
        var text = el('div', 'wsf-node-text');
        var head = el('div', 'wsf-node-head');

        tile.setAttribute('aria-hidden', 'true');
        tile.appendChild(icon);
        head.appendChild(el('span', 'wsf-node-kind', kindName));
        text.appendChild(head);
        text.appendChild(el('div', 'wsf-node-title'));
        text.appendChild(el('div', 'wsf-node-meta'));
        box.appendChild(tile);
        box.appendChild(text);
    }

    // A task needs a title, so an empty one shows as missing; a start or an
    // end without a name of its own shows what it does in its place.
    // A box with no title of its own: a task (or an unknown kind) shows it
    // as missing; any other box is headed by its short line in its place.
    function titleMissing(node) {
        return !titleOf(node) && ((node.kind === 'task') || (node.kind === 'task_open') || !KINDS[node.kind]);
    }

    // The words a box is headed by on its card and in the outline: its
    // title, "Untitled" for a task without one, else its short line.
    function headingOf(node) {
        return titleOf(node) || (titleMissing(node) ? t('fl_untitled_box') : metaOf(node));
    }

    // What a box is called to a screen reader: its kind, then its title and
    // what it does, without a sign for the one it does not have.
    function boxLabel(kindName, title, meta) {
        return [kindName, [title, meta].filter(Boolean).join('. ')].filter(Boolean).join(': ');
    }

    function fillBox(box, node) {
        var title = titleOf(node);
        var meta = metaOf(node);
        var missing = titleMissing(node);
        var titleNode = box.querySelector('.wsf-node-title');
        var note = startNote(node);
        var under = (title || missing) ? meta : '';
        var heading = headingOf(node);

        // At the end of one line the card's width would cut the note off: it
        // stands under the event, or first under a title of the box's own.
        if (note) {
            var happening = meta.slice(0, -(' · ' + note).length);

            heading = title || happening;
            under = title ? note + ' · ' + happening : note;
        }

        titleNode.textContent = heading;
        titleNode.classList.toggle('wsf-placeholder', missing);
        box.querySelector('.wsf-node-meta').textContent = under;
        // Each line is cut to the card's width: the tooltip holds them whole,
        // then the box's problems and warnings (markProblems()).
        box.setAttribute('data-face', [t(kindOf(node).name), heading, under].filter(Boolean).join('\n'));
        boxTip(box);
        box.setAttribute('aria-label', boxLabel(t(kindOf(node).name), title || (missing ? t('fl_untitled_box') : ''), meta));
        paintMark(box, box.querySelector('.wsf-node-head'), node);
        paintTry(box, node);
        paintRun(box, node);
        paintTrial(box, node);
        paintCounts(box, node);
    }

    // A box as the run shown left it: the tone, mark and word of its state,
    // its result in the line under the title, and in that line the link to
    // the task a waiting box waits for. Without a run, nothing of it.
    function paintRun(box, node) {
        var head = box.querySelector('.wsf-node-head');
        var meta = box.querySelector('.wsf-node-meta');
        var badge = head.querySelector('.wsf-run-badge');
        var passMark = head.querySelector('.wsf-run-pass');

        Object.keys(STEP_STATES).forEach(function (key) {
            box.classList.remove('wsf-run-' + key);
        });

        if (badge) {
            badge.remove();
        }

        if (passMark) {
            passMark.remove();
        }

        // A value box writes no step: its value is worked out when a box
        // reading it runs, so it is never "not reached".
        if (!state.run || kindOf(node).pure) {
            return;
        }

        var step = stepOf(node.id);
        var status = step ? step.status : 'none';
        var result = (step && step.result) || '';

        var pass = passText(node, step);

        box.classList.add('wsf-run-' + (STEP_STATES[status] ? status : 'none'));
        head.appendChild(runBadge(STEP_STATES, status));

        // A box a loop ran more than once: which of its rounds this is.
        if (pass) {
            head.appendChild(el('span', 'pg-pill wsf-run-pass', pass));
        }

        if (step && (step.status === 'waiting') && taskShown(step)) {
            K.clear(meta);
            meta.appendChild(taskLink(step, node, 'wsf-run-task', 'run-task-' + node.id));
        } else if (result) {
            meta.textContent = result;
        }

        box.title = [box.getAttribute('data-face'), result].filter(Boolean).join('\n');
        box.setAttribute('aria-label', box.getAttribute('aria-label') + ' ' + stepWord(status) + '.' + (pass ? ' ' + pass + '.' : '') + (result ? ' ' + result : ''));
    }

    // The pass of a box a return arrow runs again, as the run shown left it:
    // "2 of 5" for its second time of at most five (the first and the
    // arrow's four returns); of a box in a loop's body, "Round 2 of 5" of
    // the rounds the loop has begun. '' for any other box, or one not reached.
    function passText(node, step) {
        var back = step ? returnOf(node.id) : null;
        var rounds = back ? null : runRounds(node.id);

        return back ? t('fl_run_pass', String((step.pass || 0) + 1), String(back.times + 1)) : (rounds ? t('fl_run_round', String(rounds.shown), String(rounds.total)) : '');
    }

    function place(box, item) {
        canvas.place(box, item);
    }

    // Where a loop's frame goes: around its For each box, its body and its
    // End box, with room for the label above and the data rows below. Null
    // for a loop with no box in it.
    function loopFrame(loop, id) {
        var ids = loop.body.length ? [id].concat(loop.body, loop.end ? [loop.end] : []) : [];
        var nodes = ids.map(nodeById).filter(Boolean);

        if (!nodes.length) {
            return null;
        }

        var left = Math.min.apply(null, nodes.map(function (node) { return node.x; })) - LOOP_PAD.side;
        var top = Math.min.apply(null, nodes.map(function (node) { return node.y; })) - LOOP_PAD.top;
        var right = Math.max.apply(null, nodes.map(function (node) { return node.x + BOX_W; })) + LOOP_PAD.side;
        var bottom = Math.max.apply(null, nodes.map(function (node) { return node.y + BOX_H; })) + LOOP_PAD.bottom;

        return { x: left, y: top, width: right - left, height: bottom - top };
    }

    // Each loop's extent as a light frame in the logic group's colour under
    // the arrows, named "Repeated for each item"; it takes no pointer.
    function drawLoops() {
        if (!state.graph) {
            return;
        }

        var loops = flowLoops();

        Object.keys(loops).forEach(function (id) {
            var frame = loopFrame(loops[id], id);

            if (!frame) {
                return;
            }

            var group = svgEl('g', 'wsf-loop wsf-group-logic');
            var rect = svgEl('rect', 'wsf-loop-frame');
            var label = svgEl('text', 'wsf-loop-label');

            group.setAttribute('data-loop', id);
            group.style.pointerEvents = 'none';
            rect.setAttribute('x', String(frame.x));
            rect.setAttribute('y', String(frame.y));
            rect.setAttribute('width', String(frame.width));
            rect.setAttribute('height', String(frame.height));
            rect.setAttribute('rx', '12');
            rect.style.fill = 'color-mix(in srgb, var(--wsf-kind) 6%, transparent)';
            rect.style.stroke = 'color-mix(in srgb, var(--wsf-kind) 60%, transparent)';
            rect.style.strokeWidth = '1.5';
            rect.style.strokeDasharray = '6 4';
            label.setAttribute('x', String(frame.x + 12));
            label.setAttribute('y', String(frame.y + 16));
            label.style.fill = 'var(--wsf-kind)';
            label.style.fontSize = '11px';
            label.textContent = t('fl_loop_body');
            group.appendChild(rect);
            group.appendChild(label);
            ui.svg.appendChild(group);
        });
    }

    // What a return arrow goes round: its boxes (its two ends when its end
    // does not lead to its start) with their data rows below.
    function backFrame(back) {
        var nodes = (back.boxes.length ? back.boxes : [back.from, back.to]).map(nodeById).filter(Boolean);
        var left = Math.min.apply(null, nodes.map(function (node) { return node.x; }));
        var top = Math.min.apply(null, nodes.map(function (node) { return node.y; }));
        var right = Math.max.apply(null, nodes.map(function (node) { return node.x + BOX_W; }));
        var bottom = Math.max.apply(null, nodes.map(function (node) { return node.y + BOX_H; })) + DATA_ROW.half;

        return { x: left, y: top, w: right - left, h: bottom - top };
    }

    function drawEdges() {
        Array.prototype.slice.call(ui.svg.querySelectorAll('.pgc-edge, .wsf-thread, .wsf-loop')).forEach(function (node) {
            node.remove();
        });

        drawLoops();
        state.edgeMids = [];

        var returns = {};

        if (state.graph) {
            flowReturns(state.graph.edges).forEach(function (item) {
                returns[item.edge] = item;
            });
        }

        (state.graph ? state.graph.edges : []).forEach(function (edge, index) {
            var from = nodeById(edge.from);
            var to = nodeById(edge.to);
            var away = state.foldedAway || {};

            // An arrow of a box in a folded frame is hidden with the box.
            if (!from || !to || away[from.id] || away[to.id]) {
                return;
            }

            var back = returns[index] || null;
            var drawn = canvas.edge(index, from, to, back ? { around: backFrame(back) } : undefined);
            var path = drawn.path;
            var group = drawn.group;

            // A return arrow takes no "+": a box goes on an arrow that leads on.
            if (back) {
                group.classList.add('wsf-edge-back');
                edgePill(group, path, (edgeNamed(from, edge.on) ? outcomeText(from, edge.on) + ' \u00b7 ' : '') + backPill(edge));

                // In a run, taken once a box it leads back to ran again.
                if (state.run && (state.run.steps || []).some(function (step) { return (step.node_id === edge.to) && ((step.pass || 0) > 0); })) {
                    group.classList.add('wsf-edge-taken');
                }

                return;
            }

            state.edgeMids[index] = { x: path.mx, y: path.my };

            // In a run, an arrow its box ended on was taken.
            var step = state.run ? stepOf(edge.from) : null;

            if (step && (step.status === 'done') && step.outcome && ((step.outcome === edge.on) || (edge.on === 'always'))) {
                group.classList.add('wsf-edge-taken');
            }

            // In a trial, an arrow a walked box left on.
            if (state.trial && state.trial.marked && (state.trial.marked.taken.indexOf(index) !== -1)) {
                group.classList.add('wsf-edge-taken');
            }

            if (edgeNamed(from, edge.on)) {
                edgePill(group, path, outcomeText(from, edge.on));
            }
        });

        if (ui.outPluses) {
            drawPluses();
        }

        markSelected();
        markProblems();
    }

    // An arrow names its outcome when its box has more than one (done or
    // failed, yes or no, a class of the AI box, a split's arm), and on
    // always, each and other, which say how it is taken; the only outcome of
    // a box goes unnamed.
    function edgeNamed(from, on) {
        return (kindOf(from).out.length > 1) || (on === 'cancelled') || (on === 'failed') || (on === 'always') || (on === 'each') || (on === 'other') || /^(class|arm)_/.test(on || '');
    }

    // The outcome's name on a pill at the middle of its arrow, measured
    // when the canvas is shown, else told by its length (the List view
    // draws the hidden canvas too).
    function edgePill(group, path, text) {
        var pill = svgEl('rect', 'pgc-edge-pill');
        var label = svgEl('text', 'pgc-edge-label');
        var width = 0;

        label.setAttribute('x', String(path.mx));
        label.setAttribute('y', String(path.my + 4));
        label.setAttribute('text-anchor', 'middle');
        label.textContent = text;
        group.appendChild(pill);
        group.appendChild(label);

        try {
            width = label.getComputedTextLength();
        } catch (e) {
            width = 0;
        }

        width = Math.ceil(width || (text.length * 6.2)) + 14;
        pill.setAttribute('x', String(path.mx - width / 2));
        pill.setAttribute('y', String(path.my - 9));
        pill.setAttribute('width', String(width));
        pill.setAttribute('height', '18');
        pill.setAttribute('rx', '9');
    }

    // ── Data threads ───────────────────────────────────────────────────

    // The fields of a box a run fills with values, as ws_flow_node_texts()
    // reads them, with the words the side panel names them by and the most
    // they hold. A condition reads the one value its rule compares
    // (fieldTexts()). The fields that decide where something goes (addresses,
    // recipients) are not among them, so a value never goes there.
    var VALUE_FIELDS = {
        task: [['title', 'fl_title', 200], ['description', 'fl_description', 8000]],
        post: [['body', 'fl_post_body', 4000]],
        email: [['subject', 'fl_email_subject', 250], ['body', 'fl_email_body', 20000]],
        sms: [['text', 'fl_sms_text', 900]],
        // A variable's label takes its number (the fourth item).
        whatsapp: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20].map(function (n) {
            return ['v' + n, 'fl_wa_var', 1000, n];
        }).concat([['fallback_subject', 'fl_email_subject', 250], ['fallback_body', 'fl_email_body', 20000]]),
        notify: [['text', 'fl_notify_text', 500]],
        task_open: [['title', 'fl_title', 200], ['description', 'fl_description', 8000]],
        webhook: [['text', 'fl_post_body', 4000], ['url', 'fl_url', 2000]],
        mcp: [['arguments', 'fl_mcp_arguments', 20000]],
        row_set: [['row', 'fl_rows_row', 200]],
        row_get: [['row', 'fl_rows_row', 200]],
        record_get: [['id', 'fl_record_id', 200]],
        contact_group: [['contact', 'fl_group_contact', 200]],
        change: [['id', 'fl_change_id', 200]],
        ai: [['prompt', 'fl_ai_prompt', 4000], ['text', 'fl_ai_text', 20000]],
        write_post: [['prompt', 'fl_post_box_prompt', 4000]],
        assist: [['instruction', 'fl_assist_instruction', 4000]],
        task_digest: [['subject', 'fl_email_subject', 250], ['intro', 'fl_digest_intro', 2000]],
        report: [['title', 'fl_report_title', 160]],
        checkin: [['question', 'fl_checkin_question', 500]],
        approval: [['title', 'fl_title', 200], ['text', 'fl_description', 4000]],
        value: [['a', 'fl_derived_a', 500], ['b', 'fl_derived_b', 500], ['c', 'fl_derived_with', 500]],
        for_each: [['list', 'fl_loop_list', 200], ['count', 'fl_loop_count', 200]],
        for_each_end: [['collect', 'fl_loop_collect', 200]],
        delay: [['at', 'fl_delay_at', 200]],
        set_variable: [['value', 'fl_var_value', 1000]]
    };

    // The most times one arrow leads back (WS_FLOW_BACK_MAX).
    var BACK_MAX = 50;

    // How many tones a type's threads take turns in (.wsf-tone-<type>-<n>).
    var THREAD_TONES = { number: 3, text: 3 };

    // The row under a box: a field chip's and a value dot's full width, the
    // gap between them, where the row starts and ends inside the box, and
    // the ring's size; all 14 px high, half under the box's bottom edge. A dot
    // with less than `name` px beside its ring shows the ring alone. A
    // thread bends at most `deep` px further down to pass under a box, and
    // runs `upright` px straight down from its dot and straight up into its
    // chip, so it never crosses a name beside them.
    var DATA_ROW = { field: 76, out: 84, gap: 4, left: 8, half: 7, ring: 14, name: 16, deep: 160, upright: 12 };

    // A loop's frame around its boxes: beside them, above (its label) and
    // below (their data rows).
    var LOOP_PAD = { side: 16, top: 28, bottom: 32 };

    // Where the chips (fields first) and the dots of a box's row go: at full
    // width while they fit within the box. Short of room, the last `open`
    // dots (values no thread takes yet, drawn while their box is selected)
    // shrink to their ring, their name on hover, so the chips and the dots
    // in use keep readable labels; still short, all share the box's width
    // (a dot never narrower than its ring, the label then cut, its full name
    // on hover), so the row is never wider than its box. Each slot is
    // { left, width } from the box's left edge.
    function dataRowSlots(fields, outs, open) {
        var room = BOX_W - 2 * DATA_ROW.left;
        var count = fields + outs;
        var gaps = Math.max(0, count - 1) * DATA_ROW.gap;
        var full = fields * DATA_ROW.field + outs * DATA_ROW.out + gaps;
        var slots = { field: [], out: [] };
        var at = DATA_ROW.left;
        var width = 0;
        var step = 0;
        var widths = [];
        var shared = 0;
        var i;

        open = Math.min(Math.max(0, open || 0), outs);

        if (full <= room) {
            for (i = 0; i < count; i++) {
                widths.push((i < fields) ? DATA_ROW.field : DATA_ROW.out);
            }
        } else if (open > 0) {
            shared = count - open;
            width = shared ? Math.min(DATA_ROW.out, Math.floor((room - gaps - open * DATA_ROW.ring) / shared)) : 0;

            // Rings that would still run past the box (many values, as an
            // assistant's job box gives) share the row as the rest do.
            if ((!shared || (width >= DATA_ROW.ring)) && (open * DATA_ROW.ring + gaps <= room)) {
                for (i = 0; i < count; i++) {
                    widths.push((i >= count - open) ? DATA_ROW.ring : ((i < fields) ? Math.min(DATA_ROW.field, width) : width));
                }
            }
        }

        if (widths.length) {
            for (i = 0; i < count; i++) {
                slots[(i < fields) ? 'field' : 'out'].push({ left: at, width: widths[i] });
                at += widths[i] + DATA_ROW.gap;
            }

            return slots;
        }

        width = Math.max(DATA_ROW.ring, Math.floor((room - gaps) / count));
        step = (count > 1) ? Math.min(width + DATA_ROW.gap, (room - width) / (count - 1)) : 0;

        for (i = 0; i < count; i++) {
            slots[(i < fields) ? 'field' : 'out'].push({ left: DATA_ROW.left + Math.round(i * step), width: width });
        }

        return slots;
    }

    // A thread hanging from (x1, y1) to (x2, y2): upright for its first and
    // last DATA_ROW.upright px, between them a cubic curve whose control points
    // stand right below its ends, two thirds of sag px below the lower end
    // (so it bottoms out about sag / 2 below it). When the curve would pass
    // under one of the boxes given ({ x, y } of their top left corner, the
    // two it joins left out), it hangs deeper, 16 px at a time, until it
    // passes below them all, at most DATA_ROW.deep px more; past that (a box
    // far below) it keeps its own sag. Gives the path and the sag taken.
    function threadPath(x1, y1, x2, y2, sag, boxes) {
        var a = y1 + DATA_ROW.upright;
        var b = y2 + DATA_ROW.upright;
        var control = function (depth) {
            return Math.max(a, b) + Math.round(depth * 2 / 3);
        };
        var crosses = function (depth) {
            var cy = control(depth);

            return boxes.some(function (box) {
                var left = box.x - 4;
                var right = box.x + BOX_W + 4;
                var top = box.y - 4;
                var bottom = box.y + BOX_H + DATA_ROW.ring;

                for (var n = 1; n < 24; n++) {
                    var u = n / 24;
                    var v = 1 - u;
                    var x = v * v * v * x1 + 3 * u * v * v * x1 + 3 * u * u * v * x2 + u * u * u * x2;
                    var y = v * v * v * a + 3 * u * v * (v + u) * cy + u * u * u * b;

                    if ((x > left) && (x < right) && (y > top) && (y < bottom)) {
                        return true;
                    }
                }

                return false;
            });
        };
        var depth = sag;

        while (crosses(depth) && (depth < sag + DATA_ROW.deep)) {
            depth += 16;
        }

        if (crosses(depth)) {
            depth = sag;
        }

        var cy = control(depth);

        return { d: 'M' + x1 + ' ' + y1 + ' V' + a + ' C' + x1 + ' ' + cy + ' ' + x2 + ' ' + cy + ' ' + x2 + ' ' + b + ' V' + y2, sag: depth };
    }

    function fieldTexts(node) {
        var config = node.config || {};

        if (node.kind === 'condition') {
            var rule = config.rule || {};

            if ((rule.type === 'task_label') && (typeof rule.task === 'string') && rule.task) {
                return [{ key: 'rule', label: t('fl_cond_task_ref'), text: rule.task }];
            }

            return ((rule.type === 'value') && (typeof rule.ref === 'string') && rule.ref) ? [{ key: 'rule', label: t('fl_cond_value_ref'), text: rule.ref }] : [];
        }

        // A table box's cells read values too; a value goes into one of
        // them through its column's field, never by a thread dropped on the
        // box, which would write it outside the JSON (openFields()).
        var cells = ((node.kind === 'row_add') || (node.kind === 'row_set')) && (typeof config.cells === 'string')
            ? [{ key: 'cells', label: t('fl_rows_cells'), text: config.cells }] : [];

        // So do a read's conditions, kept as JSON as the cells are.
        if (((node.kind === 'row_get') || (node.kind === 'rows_get') || (node.kind === 'records_find')) && (typeof config.where === 'string') && config.where) {
            cells.push({ key: 'where', label: t((node.kind === 'records_find') ? 'fl_find_where' : 'fl_rows_where'), text: config.where });
        }

        return (VALUE_FIELDS[node.kind] || []).filter(function (item) {
            return (typeof config[item[0]] === 'string')
                // A For each box reads its list, or in count mode its count
                // (ws_flow_loop_source_key()).
                && ((node.kind !== 'for_each') || (item[0] === ((config.mode === 'count') ? 'count' : 'list')))
                && ((node.kind !== 'delay') || (config.mode === 'until'));
        }).map(function (item) {
            return { key: item[0], label: (item.length > 3) ? t(item[1], item[3]) : t(item[1]), text: config[item[0]] };
        }).concat(cells);
    }

    // The fields of a box one more value may go into: every one of its
    // kind, a condition's only while it compares no value yet.
    function openFields(node) {
        var config = node.config || {};

        if (node.kind === 'condition') {
            var rule = config.rule || {};

            return ((rule.type === 'value') && !rule.ref) ? [{ key: 'rule', label: t('fl_cond_value_ref'), text: '', max: 0 }] : [];
        }

        // A loop's box reads one value: its field is open while empty.
        return (VALUE_FIELDS[node.kind] || []).filter(function (item) {
            return ((node.kind !== 'value') || ((item[0] !== 'b') || derivedRule(config.rule).two) && ((item[0] !== 'c') || derivedRule(config.rule).three))
                // A delay box reads a date only while it waits until one.
                && ((node.kind !== 'delay') || (config.mode === 'until'));
        }).filter(function (item) {
            return ((node.kind !== 'for_each') || (item[0] === ((config.mode === 'count') ? 'count' : 'list'))) && (!kindOf(node).loop || !config[item[0]]);
        }).map(function (item) {
            return { key: item[0], label: (item.length > 3) ? t(item[1], item[3]) : t(item[1]), text: (typeof config[item[0]] === 'string') ? config[item[0]] : '', max: item[2] };
        });
    }

    // Where a value of a box may go: the open fields of every box that may
    // read it from that box (valueSources(), so the boxes after it, and any
    // box for what started the run; a value box only what derivedOffer()
    // lets it read), except those already holding it.
    function bindTargets(from, token) {
        var out = [];

        state.graph.nodes.forEach(function (node) {
            var source = valueSources(node)[token];

            if (!source || (source.node.id !== from) || ((node.kind === 'value') && !derivedOffer(node)(from))) {
                return;
            }

            openFields(node).forEach(function (item) {
                if (!holdsToken(item.text, token) && fieldTakes(node, item.key, source)) {
                    out.push({ node: node, key: item.key, label: item.label, text: item.text, max: item.max });
                }
            });
        });

        return out;
    }

    // A value put into a field at its end, after a space, as "Add value"
    // writes it as a chip; a condition compares it, its comparison back to
    // "is" when that does not fit the value's type.
    function bindValue(from, token, to, key) {
        var target = bindTargets(from, token).filter(function (item) { return (item.node.id === to) && (item.key === key); })[0];

        if (!target) {
            return false;
        }

        var node = target.node;
        var source = valueSources(node)[token];

        if (key === 'rule') {
            node.config.rule.ref = token;

            if (valueOps(source.value).indexOf(node.config.rule.op) === -1) {
                node.config.rule.op = valueOps(source.value)[0];
            }
        } else {
            var text = ((node.kind === 'webhook') && (key === 'url')) ? urlWithValue(target.text, token)
                : target.text + ((target.text && !/\s$/.test(target.text)) ? ' ' : '') + token;

            if (text.length > target.max) {
                K.toast(t('fl_thread_full'), 'secondary');
                return false;
            }

            node.config[key] = text;
        }

        refreshNode(node);
        drawSettings();
        announce(t('fl_thread_bound', nameOf(source.node) + ' › ' + source.value.label, nameOf(node) + ' › ' + target.label));

        return true;
    }

    // The one space that set a removed value apart, from the text before
    // and after it: [1, 0] the one before it when nothing but a space, a
    // line break, a punctuation mark or the end follows, [0, 1] the one
    // after it at the start of a line, else [0, 0]. A no-break space counts
    // as a space (a text box types one at a line's end).
    function tokenGap(before, after) {
        before = String(before).replace(/\u00a0/g, ' ');
        after = String(after).replace(/\u00a0/g, ' ');

        if (/ $/.test(before) && /^($|[\s.,;:!?)\]])/.test(after)) {
            return [1, 0];
        }

        return (((before === '') || /\n$/.test(before)) && (after.charAt(0) === ' ')) ? [0, 1] : [0, 0];
    }

    // A text without the places it reads a (bare) token, with or without a
    // fallback; the rest stays, less the space that set the value apart
    // (tokenGap()).
    function withoutToken(text, token) {
        var out = '';
        var last = 0;
        var match;

        text = String(text);
        VALUE_TOKEN.lastIndex = 0;

        while ((match = VALUE_TOKEN.exec(text)) !== null) {
            if (tokenBare(match[0]) !== token) {
                continue;
            }

            var before = text.slice(last, match.index);
            var end = match.index + match[0].length;
            var gap = tokenGap(out + before, text.slice(end));

            out += gap[0] ? before.slice(0, -1) : before;
            last = end + gap[1];
        }

        return out + text.slice(last);
    }

    // A thread taken out of the field it goes into: the field no longer
    // reads the value (a condition compares none). False when it did not.
    function unbindThread(to, key, token) {
        var node = nodeById(to);
        var config = node ? (node.config || {}) : {};

        if (key === 'rule') {
            if (!config.rule || (typeof config.rule.ref !== 'string') || (tokenBare(config.rule.ref) !== token)) {
                return false;
            }

            config.rule.ref = '';

            return true;
        }

        if ((typeof config[key] !== 'string') || !holdsToken(config[key], token)) {
            return false;
        }

        config[key] = withoutToken(config[key], token);

        return true;
    }

    // A box deleted takes the values read from it out of every field of
    // the other boxes; how many fields lost one.
    function dropValuesOf(id) {
        var count = 0;

        state.graph.nodes.forEach(function (node) {
            if (node.id === id) {
                return;
            }

            fieldTexts(node).forEach(function (item) {
                var tokens = [];
                var match;

                VALUE_TOKEN.lastIndex = 0;

                while ((match = VALUE_TOKEN.exec(item.text)) !== null) {
                    if ((match[1] === id) && (tokens.indexOf(tokenBare(match[0])) === -1)) {
                        tokens.push(tokenBare(match[0]));
                    }
                }

                if (tokens.filter(function (token) { return unbindThread(node.id, item.key, token); }).length) {
                    count++;
                }
            });
        });

        return count;
    }

    // What names a thread for its selection, its hit path and its menus:
    // the box and field it goes into and the value it reads.
    function threadKey(thread) {
        return thread.to + ' ' + thread.field + ' ' + thread.token;
    }

    function threadByKey(key) {
        return dataThreads().filter(function (thread) { return threadKey(thread) === key; })[0] || null;
    }

    // One thread per value: a removed one is announced by the value it read
    // and the field it went into.
    function threadName(thread) {
        return thread.label + ' → ' + nameOf(nodeById(thread.to)) + (thread.fieldLabel ? ' › ' + thread.fieldLabel : '');
    }

    // One thread for each value a field of a box holds, read from the
    // references kept in the fields: nothing else stores them, so a removed
    // chip takes its thread with it. A value no box before gives has no
    // source (from ''); one whose box is no longer in the flow is gone too.
    // Threads of one type take turns in its tones.
    function dataThreads() {
        var threads = [];
        var tones = {};

        if (!state.graph) {
            return threads;
        }

        orderedNodes().forEach(function (node) {
            var sources = null;

            fieldTexts(node).forEach(function (item) {
                var seen = {};
                var match;

                if (item.text.indexOf('{{') === -1) {
                    return;
                }

                sources = sources || valueSources(node);
                VALUE_TOKEN.lastIndex = 0;

                while ((match = VALUE_TOKEN.exec(item.text)) !== null) {
                    var token = tokenBare(match[0]);

                    if (seen[token]) {
                        continue;
                    }

                    seen[token] = true;

                    var source = sources[token];
                    var type = (source && THREAD_TONES[source.value.type]) ? source.value.type : 'text';

                    tones[type] = (tones[type] || 0) + 1;
                    threads.push({
                        token: token,
                        fallback: tokenFallback(match[0]),
                        from: source ? source.node.id : '',
                        to: node.id,
                        field: item.key,
                        fieldLabel: item.label,
                        label: source ? nameOf(source.node) + ' › ' + source.value.label : token.slice(2, -2),
                        value: source ? source.value.label : '',
                        type: type,
                        tone: (tones[type] - 1) % THREAD_TONES[type],
                        skipped: !!(source && source.skipped),
                        gone: !source && !!match[1] && !nodeById(match[1])
                    });
                }
            });
        });

        return threads;
    }

    // The name beside a value dot's ring: with no room for a readable piece of
    // it only while the dot is pointed at, when it opens to its full width; a
    // lone letter would stand between two rings, half under the next one. An
    // open value is drawn a little see-through: not then, or the rings its
    // name lies over would show through it.
    function dotName(dot, label, width) {
        if (width >= DATA_ROW.ring + DATA_ROW.name) {
            return;
        }

        label.style.display = 'none';
        dot.addEventListener('mouseenter', function () {
            label.style.display = '';
            dot.style.opacity = '1';
        });
        dot.addEventListener('mouseleave', function () {
            label.style.display = 'none';
            dot.style.opacity = '';
        });
    }

    function toneClass(thread) {
        return 'wsf-tone-' + thread.type + '-' + thread.tone;
    }

    // The threads on the canvas: under each box a row of the fields it fills
    // (chips, first) and of the values it gives (dots), never wider than the
    // box (dataRowSlots()); chips in the order of the boxes they read from,
    // dots in the order of the boxes they reach, left to right, so threads
    // cross less. From each dot a 1 px line to the chip of each field it
    // fills, hanging below both by 10 px + 0.06 of its span, deeper where it
    // would pass under another box (threadPath()). The threads of one dot
    // leave it a few px apart, the one going farthest on the left (it sags
    // more, so they do not cross near the dot); threads between the same two
    // boxes hang 4 px apart. The row is hidden from screen readers: the
    // outline says the same in words.
    function drawData() {
        Array.prototype.slice.call(ui.layer.querySelectorAll('.wsf-thread, .wsf-data, .wsf-data-mark')).forEach(function (node) {
            node.remove();
        });

        var every = dataThreads();
        var focus = state.threads ? null : threadFocus();
        var touches = function (thread) {
            return (focus.indexOf(String(thread.to)) !== -1) || (!!thread.from && (focus.indexOf(String(thread.from)) !== -1));
        };
        var threads = focus ? every.filter(touches) : every;
        var binding = state.binding;
        var rows = {};
        var row = function (id) {
            return (rows[id] = rows[id] || { fields: [], outs: [], ends: {}, labels: {}, values: {}, open: {} });
        };
        var slot = function (id, part, key) {
            var item = rows[id];

            item.slots = item.slots || dataRowSlots(item.fields.length, item.outs.length, item.outs.filter(function (token) {
                return item.values[token] && item.values[token].unused;
            }).length);

            return item.slots[part][(part === 'out') ? item.outs.indexOf(key) : item.fields.indexOf(key)];
        };
        // Where the boxes at the other ends of a chip or a dot stand, on
        // average: the row is laid out in that order.
        var reach = function (id, key) {
            var others = rows[id].ends[key].slice(1).map(nodeById).filter(Boolean);

            return others.length ? others.reduce(function (sum, node) { return sum + node.x; }, 0) / others.length : Infinity;
        };
        var add = function (map, key, thread) {
            (map[key] = map[key] || []).push(thread);
        };
        var leaving = {};
        var reaching = {};
        var pairs = {};

        threads.forEach(function (thread) {
            var into = row(thread.to);

            if (into.fields.indexOf(thread.field) === -1) {
                into.fields.push(thread.field);
            }

            into.ends[thread.field] = (into.ends[thread.field] || [thread.to]).concat(thread.from ? [thread.from] : []);

            if (thread.from) {
                var from = row(thread.from);

                if (from.outs.indexOf(thread.token) === -1) {
                    from.outs.push(thread.token);
                }

                from.ends[thread.token] = (from.ends[thread.token] || [thread.from]).concat([thread.to]);
                add(leaving, thread.from + ' ' + thread.token, thread);
                add(reaching, thread.to + ' ' + thread.field, thread);
                add(pairs, thread.from + ' ' + thread.to, thread);
                from.values[thread.token] = from.values[thread.token] || thread;
            }

            into.labels[thread.field] = into.labels[thread.field] || thread;
        });

        // In a draft a thread may start from any value of the box chosen or
        // pointed at, and from every dot already drawn.
        var live = (state.edit && !state.run) ? (focus || threadFocus()).map(nodeById).filter(Boolean) : [];

        live.forEach(function (live) {
            boxValues(live).forEach(function (value) {
                var item = row(live.id);

                if (item.outs.indexOf(value.token) === -1) {
                    item.outs.push(value.token);
                    item.ends[value.token] = [live.id];
                    item.values[value.token] = { value: value.label, type: THREAD_TONES[value.type] ? value.type : 'text', tone: 0, unused: true };
                }
            });
        });

        // A thread being drawn: every field it may go into lights up.
        var targets = binding ? bindTargets(binding.from, binding.token) : [];

        targets.forEach(function (target) {
            var item = row(target.node.id);

            if (item.fields.indexOf(target.key) === -1) {
                item.fields.push(target.key);
                item.ends[target.key] = [target.node.id];
                item.labels[target.key] = { fieldLabel: target.label, type: 'text', tone: 0 };
            }

            item.ends[target.key].push(binding.from);
            item.open[target.key] = true;
        });

        Object.keys(rows).forEach(function (id) {
            ['fields', 'outs'].forEach(function (part) {
                var order = rows[id][part].slice();

                rows[id][part].sort(function (a, b) {
                    return (reach(id, a) - reach(id, b)) || (order.indexOf(a) - order.indexOf(b));
                });
            });
        });

        Object.keys(rows).forEach(function (id) {
            var node = nodeById(id);
            var box = ui.boxes.querySelector('.pgc-node[data-node="' + id + '"]');

            if (!node || !box) {
                return;
            }

            rows[id].fields.forEach(function (key) {
                var bad = threads.some(function (thread) { return (thread.to === id) && (thread.field === key) && !thread.from; });
                var label = rows[id].labels[key];
                var chip = el('span', 'wsf-data wsf-data-field ' + toneClass(label) + (bad ? ' wsf-data-bad' : '') + (rows[id].open[key] ? ' wsf-data-target' : ''), label.fieldLabel);
                var at = slot(id, 'field', key);

                chip.style.left = at.left + 'px';
                chip.style.setProperty('--wsf-w', at.width + 'px');
                chip.title = label.fieldLabel;
                chip.setAttribute('data-ends', rows[id].ends[key].join(' '));
                chip.setAttribute('aria-hidden', 'true');

                if (rows[id].open[key]) {
                    chip.setAttribute('data-bind', id + ' ' + key);
                }

                // Its menu removes the threads going into it.
                if (state.edit && !state.run && K.onContext) {
                    K.onContext(chip, function () {
                        return threadRemovals(threads.filter(function (thread) { return (thread.to === id) && (thread.field === key); }), function (thread) {
                            return thread.label;
                        });
                    });
                }

                box.appendChild(chip);
            });

            rows[id].outs.forEach(function (token) {
                var value = rows[id].values[token];
                var dot = el('span', 'wsf-data wsf-data-out ' + toneClass(value) + (value.unused ? ' wsf-data-unused' : ''));
                var at = slot(id, 'out', token);

                dot.appendChild(el('span', 'wsf-data-ring', (value.type === 'number') ? '#' : 'T'));
                dotName(dot, dot.appendChild(el('span', 'wsf-data-label', value.value)), at.width);
                dot.style.left = at.left + 'px';
                dot.style.setProperty('--wsf-w', at.width + 'px');
                dot.title = value.value;
                dot.setAttribute('data-ends', rows[id].ends[token].join(' '));
                dot.setAttribute('aria-hidden', 'true');

                if (state.edit && !state.run) {
                    liveDot(dot, node, token, threads);
                }

                box.appendChild(dot);
            });
        });

        var start = {};
        var end = {};
        var span = function (thread) {
            return Math.abs(nodeById(thread.to).x - nodeById(thread.from).x);
        };

        Object.keys(leaving).forEach(function (key) {
            var list = leaving[key].sort(function (a, b) { return span(b) - span(a); });

            list.forEach(function (thread, index) {
                start[threads.indexOf(thread)] = (index - (list.length - 1) / 2) * 4;
            });
        });

        Object.keys(reaching).forEach(function (key) {
            var list = reaching[key].sort(function (a, b) { return nodeById(a.from).x - nodeById(b.from).x; });

            list.forEach(function (thread, index) {
                end[threads.indexOf(thread)] = (index - (list.length - 1) / 2) * 6;
            });
        });

        threads.forEach(function (thread, index) {
            var from = thread.from ? nodeById(thread.from) : null;
            var to = nodeById(thread.to);

            if (thread.gone && to && rows[to.id]) {
                goneThread(thread, to, slot(to.id, 'field', thread.field));
            }

            if (!from || !to || !rows[from.id] || !rows[to.id]) {
                return;
            }

            var field = slot(to.id, 'field', thread.field);
            var x1 = from.x + slot(from.id, 'out', thread.token).left + DATA_ROW.half + start[index];
            var x2 = to.x + field.left + field.width / 2 + end[index];
            var y1 = from.y + BOX_H + DATA_ROW.half;
            var y2 = to.y + BOX_H + DATA_ROW.half;
            var sag = 10 + 0.06 * Math.abs(x2 - x1) + 4 * pairs[from.id + ' ' + to.id].indexOf(thread);
            var others = state.graph.nodes.filter(function (node) { return (node !== from) && (node !== to); });
            var path = svgEl('path', 'wsf-thread ' + toneClass(thread) + (thread.skipped ? ' wsf-thread-skipped' : ''));

            path.setAttribute('d', threadPath(x1, y1, x2, y2, sag, others).d);
            path.setAttribute('data-from', from.id);
            path.setAttribute('data-to', to.id);
            path.setAttribute('data-field', thread.field);
            path.setAttribute('data-ends', from.id + ' ' + to.id);
            ui.svg.appendChild(path);
            threadHit(path, thread);
        });

        markThreads(every, focus, rows);

        return targets.length;
    }

    // The thread of a value whose box is not in the flow (written by the
    // API, an AI draft or an old draft; deleting a box takes its values
    // out of the fields): red and dashed, a short loose end hanging from
    // the chip.
    function goneThread(thread, to, field) {
        var x2 = to.x + field.left + field.width / 2;
        var y2 = to.y + BOX_H + DATA_ROW.half;
        var path = svgEl('path', 'wsf-thread wsf-thread-gone');

        path.setAttribute('d', 'M ' + (x2 - 16) + ' ' + (y2 + 22) + ' Q ' + x2 + ' ' + (y2 + 18) + ' ' + x2 + ' ' + y2);
        path.setAttribute('data-to', to.id);
        path.setAttribute('data-field', thread.field);
        path.setAttribute('data-ends', to.id);
        ui.svg.appendChild(path);
        threadHit(path, thread);
    }

    // A thread takes the pointer through a wider path on the same route,
    // invisible: hovered the thread is drawn thicker, clicked it is selected
    // (canvas pointerPress()) to be removed. The stylesheet keeps .wsf-thread
    // out of the pointer's way, so the hit path takes it inline.
    function threadHit(line, thread) {
        if (!state.edit || state.run) {
            return;
        }

        var hit = svgEl('path', 'wsf-thread wsf-thread-hit');
        var key = threadKey(thread);
        var selected = !!(state.selected && (state.selected.type === 'thread') && (state.selected.id === key));
        var lit = function (on) {
            line.style.strokeWidth = (on || selected) ? '2.5px' : '';
        };

        if (selected) {
            line.style.stroke = 'var(--ws-accent)';
            lit(true);
        }

        hit.setAttribute('d', line.getAttribute('d'));
        hit.setAttribute('data-thread', key);
        hit.setAttribute('data-ends', line.getAttribute('data-ends'));
        hit.style.fill = 'none';
        hit.style.stroke = 'transparent';
        hit.style.strokeWidth = '10px';
        hit.style.strokeDasharray = 'none';
        hit.style.pointerEvents = 'stroke';
        hit.style.cursor = 'pointer';
        hit.addEventListener('pointerenter', function () { lit(true); });
        hit.addEventListener('pointerleave', function () { lit(false); });

        var title = svgEl('title', '');

        title.textContent = threadName(thread);
        hit.appendChild(title);
        ui.svg.appendChild(hit);
    }

    // A dot a thread may be drawn from: dragged to a field chip, tapped twice
    // (or its menu's Fork, a long press on a touch screen) to choose the
    // field with the next tap; the menu's "Pass to a field…" asks for it.
    function liveDot(dot, node, token, threads) {
        dot.classList.add('wsf-data-live');
        dot.setAttribute('data-node', node.id);
        dot.setAttribute('data-token', token);
        dot.title = (dot.title ? dot.title + '\n' : '') + t('fl_thread_dot');

        if (state.binding && (state.binding.from === node.id) && (state.binding.token === token)) {
            dot.classList.add('wsf-data-hot');
        }

        if (K.onContext) {
            K.onContext(dot, function () {
                var leaving = threads.filter(function (thread) { return (thread.from === node.id) && (thread.token === token); });

                return [
                    { label: t('fl_thread_fork'), icon: 'bi-bezier2', action: function () { startBinding(node.id, token); } },
                    { label: t('fl_thread_pass'), icon: 'bi-keyboard', action: function () { askBind(node, token); } }
                ].concat(leaving.length ? ['-'] : [], threadRemovals(leaving, function (thread) {
                    return nameOf(nodeById(thread.to)) + ' › ' + thread.fieldLabel;
                }));
            });
        }
    }

    // A thread on its way from a value: the fields it may go into light up
    // until one is chosen, the thread is let go, or Esc.
    function startBinding(from, token, quiet) {
        state.binding = { from: from, token: token };
        ui.viewport.classList.add('wsf-binding');

        if (!drawData()) {
            K.toast(t('fl_thread_none'), 'secondary');
            endBinding();
            return false;
        }

        if (!quiet) {
            announce(t('fl_thread_pick'));
        }

        return true;
    }

    function endBinding() {
        if (!state.binding) {
            return;
        }

        state.binding = null;
        ui.viewport.classList.remove('wsf-binding');
        drawData();
    }

    // A thread followed by the pointer: from the dot, hanging as a drawn one.
    function hangingPath(x1, y1, x2, y2) {
        return 'M' + x1 + ' ' + y1 + ' Q' + ((x1 + x2) / 2) + ' ' + (Math.max(y1, y2) + 10 + 0.06 * Math.abs(x2 - x1)) + ' ' + x2 + ' ' + y2;
    }

    // "Pass a value to a field" for the keyboard (V) and a dot's menu: one of
    // the box's values into a field it may go into.
    function askBind(node, token) {
        if (!state.edit || state.run || !node) {
            return;
        }

        var values = boxValues(node);
        var body = el('div');
        var value = K.select(values.map(function (item) { return [item.token, item.label]; }), token || (values[0] ? values[0].token : ''));
        var into = K.select([], '');
        var fill = function () {
            K.clear(into);
            bindTargets(node.id, value.value).forEach(function (target) {
                var option = el('option', '', nameOf(target.node) + ' › ' + target.label);

                option.value = target.node.id + ' ' + target.key;
                into.appendChild(option);
            });
        };

        if (values.length) {
            fill();
        }

        if (!into.options.length) {
            K.toast(t('fl_thread_none'), 'secondary');
            return;
        }

        value.className = into.className = 'pg-input';
        value.addEventListener('change', fill);
        body.appendChild(field(t('fl_cond_value_ref'), value));
        body.appendChild(field(t('fl_thread_field'), into));

        K.ask(t('fl_thread_title', nameOf(node)), t('fl_thread_add'), false, body).then(function (yes) {
            if (yes && into.value) {
                var parts = into.value.split(' ');

                bindValue(node.id, value.value, parts[0], parts[1]);
            }

            state.selected = { type: 'node', id: node.id };
            markSelected();
            focusSelected();
        });
    }

    // The boxes whose threads are drawn while the strip's Data threads is not
    // pressed: the one a thread is being drawn from, the box chosen (a chosen
    // thread: the box it goes into) and the box pointed at (state.pointed).
    function threadFocus() {
        var selected = state.selected;
        var ids = [];

        if (state.binding) {
            ids.push(String(state.binding.from));
        }

        if (selected && (selected.type === 'node')) {
            ids.push(String(selected.id));
        } else if (selected && (selected.type === 'thread')) {
            ids.push(String(selected.id).split(' ')[0]);
        }

        if (state.pointed) {
            ids.push(String(state.pointed));
        }

        return ids;
    }

    // A box that reads values and whose threads are not drawn carries one
    // mark on its bottom edge: a dot per value in the value's colour (red for
    // one no box before it gives), then "2 values"; not one showing a row of
    // its own (a dot a thread of the box in hand leaves), which takes that
    // place. Pointing at the box draws its threads (pointThreads()). Hidden
    // from screen readers: the outline says what each box reads.
    function markThreads(threads, focus, rows) {
        if (!focus) {
            return;
        }

        var reads = {};

        threads.forEach(function (thread) {
            var id = String(thread.to);

            if ((focus.indexOf(id) === -1) && !(rows && rows[id])) {
                (reads[id] = reads[id] || []).push(thread);
            }
        });

        Object.keys(reads).forEach(function (id) {
            var box = ui.boxes.querySelector('.pgc-node[data-node="' + id + '"]');
            var count = reads[id].length;
            var text = (count === 1) ? t('fl_values_one') : t('fl_values_mark', count);

            if (!box) {
                return;
            }

            var mark = el('span', 'wsf-data-mark');

            reads[id].slice(0, 5).forEach(function (thread) {
                mark.appendChild(el('span', 'wsf-data-mark-dot ' + (thread.from ? toneClass(thread) : 'wsf-data-bad')));
            });

            mark.appendChild(el('span', 'wsf-data-mark-label', text));
            mark.title = text;
            mark.setAttribute('aria-hidden', 'true');
            box.appendChild(mark);
        });
    }

    // Pointing at a box draws its threads; they go 200 ms after the pointer
    // leaves it (to another box: that box's at once). Not while a thread is
    // being drawn, whose box stays in hand.
    function pointThreads(id) {
        id = id ? String(id) : '';
        window.clearTimeout(state.pointTimer);

        var apply = function () {
            if (state.binding || ((state.pointed || '') === id)) {
                return;
            }

            state.pointed = id;

            if (!state.threads) {
                drawData();
            }
        };

        if (id) {
            apply();
        } else {
            state.pointTimer = window.setTimeout(apply, 200);
        }
    }

    // The strip's "Data threads": pressed, every thread of the flow is
    // drawn; not pressed (the start), only those of the box in hand
    // (threadFocus()). The choice is kept in this browser.
    function threadsShown() {
        try {
            return window.localStorage.getItem('pg_wsf_threads') === 'all';
        } catch (error) {
            return false;
        }
    }

    function threadsButton() {
        var button = stripButton('fl_threads', 'bi-bezier2', threadsToggle);

        ui.threadsButton = button;
        stripPressed(button, state.threads);
        button.setAttribute('data-refocus', 'threads');

        return button;
    }

    // Data threads on the strip or in its More menu: shown or not, the
    // choice kept.
    function threadsToggle() {
        state.threads = !state.threads;

        if (ui.threadsButton) {
            stripPressed(ui.threadsButton, state.threads);
        }

        drawData();

        try {
            window.localStorage.setItem('pg_wsf_threads', state.threads ? 'all' : 'focus');
        } catch (error) {
            // Not kept: not pressed again next time.
        }
    }

    // What each box reads, in words under its heading in the outline: the
    // canvas's threads for a screen reader and a phone.
    function drawReads(threads) {
        Array.prototype.forEach.call(ui.outlineBox.querySelectorAll('.wsf-outline-item[data-node]'), function (item) {
            var id = item.getAttribute('data-node');
            var reads = threads.filter(function (thread) { return thread.to === id; });
            var old = item.querySelector('.wsf-outline-reads');

            if (old) {
                old.remove();
            }

            if (!reads.length) {
                return;
            }

            var list = el('ul', 'wsf-outline-reads list-unstyled small');

            list.setAttribute('aria-label', t('fl_threads'));
            reads.forEach(function (thread) {
                var line = el('li', toneClass(thread) + (thread.from ? '' : ' wsf-data-bad'));
                var text = t('fl_thread_line', thread.fieldLabel, thread.label);

                // A run shown: the value the thread brought in it.
                if (!thread.from) {
                    text += ' ' + t(thread.gone ? 'fl_values_gone' : 'fl_values_missing');
                } else if (state.run) {
                    var value = runValue(thread);

                    text = t('fl_run_pair', text, value.note || value.text);
                } else if (thread.fallback) {
                    text += ' (' + t('fl_values_writes', thread.fallback) + ')';
                } else if (thread.skipped) {
                    text += ' (' + t('fl_values_skipped') + ')';
                }

                line.appendChild(K.icon(thread.from ? 'bi-arrow-return-right' : 'bi-exclamation-triangle', 'wsf-outline-read-icon'));
                line.appendChild(el('span', '', text));

                // The keyboard's and the screen reader's way to remove a
                // thread; the focus goes to the box's title after it, or
                // to its line in the outline when its settings are closed.
                if (state.edit && !state.run) {
                    var remove = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_thread_remove_short'), 'bi-x-lg');

                    remove.setAttribute('aria-label', t('fl_thread_remove_of', thread.label));
                    remove.title = remove.getAttribute('aria-label');
                    remove.addEventListener('click', function () {
                        state.refocus = 'title-' + id + ' outline-open-' + id;
                        removeSelected({ type: 'thread', id: threadKey(thread) });
                    });
                    line.appendChild(remove);
                }

                list.appendChild(line);
            });

            item.insertBefore(list, item.querySelector('.wsf-outline-head').nextSibling);
        });
    }

    // What the palette offers: an MCP box only while there is a server the
    // person may call with a tool that reads (ws_step_mcp_form_servers()), a
    // row box or a box that reads a row only while there is a table they
    // read (ws_flow_row_tables()),
    // a box that adds or changes a row only while there is one they change,
    // a box on customers who stopped ordering only to whoever reads orders
    // and contacts (ws_flow_no_order_refusal()), a "Write a post" box only
    // while Pinegrap AI is ready and there is a place they may write in.
    function paletteItems() {
        var mcp = stepLists().mcp.length > 0;
        var tables = stepLists().tables.length > 0;
        var writable = rowWriteTables().length > 0;

        return PALETTE.filter(function (item) {
            return memberKind(item[0]) && ((item[0] !== 'mcp') || mcp) && (((item[0] !== 'row') && (item[0] !== 'row_get') && (item[0] !== 'rows_get')) || tables)
                && ((item[0] !== 'no_order') || stepLists().no_order)
                && (((item[0] !== 'record_get') && (item[0] !== 'records_find')) || (stepLists().reads.length > 0))
                && ((item[0] !== 'list_records') || (((FL.steps || {}).list_pages || []).length > 0))
                && ((item[0] !== 'contact_group') || (stepLists().groups.length > 0))
                && ((item[0] !== 'ai') || stepLists().ai)
                && ((item[0] !== 'write_post') || (stepLists().ai && (stepLists().posts.length > 0)))
                && ((item[0] !== 'sms') || stepLists().sms)
                && ((item[0] !== 'whatsapp') || !!stepLists().whatsapp)
                && ((item[0] !== 'agent') || (stepLists().agents.length > 0))
                && ((item[0] !== 'assist') || !!stepLists().assist)
                && (((item[0] !== 'row_add') && (item[0] !== 'row_set')) || writable);
        });
    }

    // May the person add a box of this kind? A role-3 member builds their
    // own flows from the kinds the server lists (ws_flow_member_kinds());
    // staff from every kind. With the Workspace off (FL.workspace) nobody
    // adds a box that needs it (ws_flow_kinds_workspace()).
    function memberKind(kind) {
        return (!FL.member_kinds || (FL.member_kinds.indexOf(kind) !== -1))
            && ((FL.workspace !== false) || ((FL.workspace_kinds || []).indexOf(kind) === -1));
    }

    // A role-3 member's own flow: no home channel, no shares (the server
    // refuses both, flow_member.php).
    function memberOwn() {
        return !!(FL.member && state.flow && state.flow.manage);
    }

    // The outline's buttons that add a box (the palette draws its own rows,
    // paletteRow()).
    function paletteButtons(className) {
        return paletteItems().map(function (item) {
            var add = K.button(className, t(item[1]));

            add.insertBefore(K.flowIcon(item[0], ''), add.firstChild);

            // One box starts a flow; a second would be a problem to fix.
            if (startTaken(item[0])) {
                add.disabled = true;
                add.title = t('fl_one_start');
            }

            add.addEventListener('click', function () { addItem(item[0]); });
            // They take the focus when the last box there is removed.
            add.setAttribute('data-refocus', 'outline-add-' + item[0]);

            return add;
        });
    }

    // The box that starts the flow, null before it has one.
    function startNode() {
        return state.graph.nodes.filter(function (node) { return KINDS[node.kind] && (KINDS[node.kind].group === 'start'); })[0] || null;
    }

    // Is this a box that starts a flow, while the flow has one already?
    function startTaken(kind) {
        return !!(KINDS[kind] && (KINDS[kind].group === 'start') && startNode());
    }

    // The palette group a kind of box is listed under: its colour group,
    // but the End box under its own, the last section of the palette, and
    // the boxes that read or write records and table rows under Records and
    // tables (on the canvas they keep the system colour, KINDS).
    function paletteGroupOf(kind) {
        if (kind === 'end') {
            return 'end';
        }

        if (PALETTE_RECORDS.indexOf(kind) !== -1) {
            return 'records';
        }

        return KINDS[kind] ? KINDS[kind].group : '';
    }

    // The palette's groups in their order, each with the items whose name
    // holds every word searched for; a group with none is left out.
    function paletteGroups(items, query) {
        var words = K.foldText(query).split(/\s+/).filter(Boolean);

        return PALETTE_GROUPS.map(function (group) {
            return {
                group: group[0],
                items: items.filter(function (item) {
                    var name = K.foldText(t(item[1]));

                    return (paletteGroupOf(item[0]) === group[0]) && words.every(function (word) { return name.indexOf(word) !== -1; });
                })
            };
        }).filter(function (group) { return group.items.length > 0; });
    }

    // The palette's sections in their order, each with its groups that
    // paletteGroups() kept; a section with none is left out.
    function paletteStages(groups) {
        return PALETTE_STAGES.map(function (stage) {
            return {
                stage: stage[0],
                number: stage[1],
                heading: stage[2],
                groups: groups.filter(function (group) { return stage[4].indexOf(group.group) !== -1; })
            };
        }).filter(function (stage) { return stage.groups.length > 0; });
    }

    // A section's hint, its heading's tooltip.
    function stageHint(stage) {
        return t(PALETTE_STAGES.filter(function (item) { return item[0] === stage; })[0][3]);
    }

    // The words naming the box that starts this flow ("This flow: …"), ''
    // while it has none: the start row's name for a screen reader.
    function stageStart() {
        var start = startNode();

        return start ? t('fl_palette_this_flow', t(kindOf(start).name)) : '';
    }

    // Is a group of boxes unfolded? Start and End always; the others as the
    // person left them (PALETTE_FOLDED at first); every group a search
    // found something in.
    function paletteGroupOpen(group, query) {
        if ((group === 'start') || (group === 'end') || String(query || '').trim()) {
            return true;
        }

        return !(state.paletteFolded || PALETTE_FOLDED)[group];
    }

    // The rail's groups the person can add a box of (a member's kinds, the
    // Workspace off): a group with none offered has no button.
    function railGroups(items) {
        return RAIL_GROUPS.filter(function (group) {
            return items.some(function (item) { return paletteGroupOf(item[0]) === group[0]; });
        });
    }

    // The folded groups once a group is opened from the rail or its heading:
    // that group unfolded, the others as the person left them (as at first
    // while untouched). A new map; PALETTE_FOLDED is never changed.
    function paletteUnfold(folded, group) {
        var from = folded || PALETTE_FOLDED;
        var next = {};

        Object.keys(from).forEach(function (key) { next[key] = from[key]; });
        next[group] = false;

        return next;
    }

    // What the Start section lists: without a start box, every start kind
    // offered; with one, that box as one row (current) and the other kinds
    // only while "Change" is open or a search found them.
    function startRows(items, query) {
        var start = startNode();

        if (!start) {
            return { current: '', rows: items };
        }

        return {
            current: start.kind,
            rows: (state.paletteChange || String(query || '').trim()) ? items.filter(function (item) { return item[0] !== start.kind; }) : []
        };
    }

    // The list's card beside the rail open or not (state.paletteOver).
    function setPaletteClasses() {
        ui.app.classList.toggle('wsf-palette-over', !!state.paletteOver);

        var plus = ui.palette.querySelector('.wsf-palette-rail-open');

        if (plus) {
            plus.setAttribute('aria-expanded', state.paletteOver ? 'true' : 'false');
        }
    }

    // The list of boxes as a card beside the rail: "+" or a group's icon
    // opens it; Esc (the focus back on "+"), Close, "+" again, a box added
    // or a click on the canvas closes it. On a phone the same card is the
    // full-height sheet the "Add a box" button opens. Nothing is kept in
    // the browser: the canvas opens with the card closed.
    function foldPalette(open, focus) {
        state.paletteOver = !!open;
        setPaletteClasses();

        if (focus) {
            var target = ui.palette.querySelector(open ? '.wsf-palette-search' : '.wsf-palette-rail-open');

            // On a phone the sheet closes onto its "Add a box" button.
            if (!open && (!target || (target.offsetParent === null))) {
                target = ui.addBox;
            }

            if (target) {
                target.focus();
            }
        }
    }

    // A group's icon on the rail: the card opens with the search cleared,
    // that group unfolded at the top of the list and its heading focused.
    function openPaletteAt(group) {
        var search = ui.palette.querySelector('.wsf-palette-search');

        state.paletteQuery = '';
        state.paletteFolded = paletteUnfold(state.paletteFolded, group);

        if (search) {
            search.value = '';
        }

        drawPaletteGroups();
        foldPalette(true, false);

        var head = ui.palette.querySelector('[data-refocus="palette-group-' + group + '"]');

        if (head) {
            ui.paletteGroups.scrollTop += head.getBoundingClientRect().top - ui.paletteGroups.getBoundingClientRect().top;
            head.focus({ preventScroll: true });
        }
    }

    // "Add a box" on the canvas: the rail floating at its top left (a
    // filled "+" and an icon for each group) and, beside it, the list as a
    // card: its head with Close, Start from a template (while the flow is
    // empty), a search field, the numbered sections, the hint at the foot.
    // Only whoever edits the flow has it.
    function drawPalette() {
        if (state.embed) {
            return;
        }

        var shown = !!(state.edit && state.flow);

        K.clear(ui.palette);
        ui.paletteStart = null;
        ui.app.classList.toggle('wsf-no-palette', !shown);
        ui.addBox.classList.toggle('d-none', !shown);

        if (!shown) {
            state.paletteOver = false;
            setPaletteClasses();
            return;
        }

        drawPaletteRail();

        var panel = el('div', 'wsf-palette-panel');
        var head = el('div', 'wsf-palette-top');
        var title = el('h2', 'wsf-palette-title', t('fl_palette'));
        var close = K.button('pg-icon-button pg-icon-button-sm wsf-palette-close', '', 'bi-x-lg', t('fl_palette_close'));

        panel.id = 'wsf-palette-panel';
        panel.setAttribute('role', 'region');
        panel.setAttribute('aria-labelledby', 'wsf-palette-title');
        title.id = 'wsf-palette-title';
        close.addEventListener('click', function () { foldPalette(false, true); });
        head.appendChild(title);
        head.appendChild(close);
        panel.appendChild(head);
        templateButton(panel);

        var search = el('input', 'pg-input pg-input-sm wsf-palette-search');

        search.type = 'search';
        search.value = state.paletteQuery;
        search.placeholder = t('fl_palette_search');
        search.setAttribute('aria-label', t('fl_palette_search'));
        search.setAttribute('data-refocus', 'palette-search');
        search.addEventListener('input', function () {
            state.paletteQuery = search.value;
            drawPaletteGroups();
        });
        panel.appendChild(search);
        ui.paletteGroups = el('div', 'wsf-palette-groups');
        panel.appendChild(ui.paletteGroups);

        var tip = el('p', 'wsf-palette-tip pg-text-meta');

        tip.id = 'wsf-palette-tip';
        tip.appendChild(K.icon('bi-hand-index', 'me-1'));
        tip.appendChild(document.createTextNode(t('fl_palette_tip')));
        panel.appendChild(tip);
        ui.palette.appendChild(panel);
        setPaletteClasses();
        drawPaletteGroups();
    }

    // The rail: "+" opens and closes the card; each group's icon, its name
    // as tooltip, opens it at that group. A group the person can add no box
    // of has no icon.
    function drawPaletteRail() {
        var rail = el('div', 'wsf-palette-rail');
        var open = K.button('pg-button pg-button-fill wsf-palette-rail-open', '', 'bi-plus-lg', t('fl_palette'));

        rail.setAttribute('role', 'group');
        rail.setAttribute('aria-label', t('fl_palette'));
        open.setAttribute('aria-controls', 'wsf-palette-panel');
        open.setAttribute('data-refocus', 'palette-open');
        open.addEventListener('click', function () { foldPalette(!state.paletteOver, true); });
        rail.appendChild(open);
        railGroups(paletteItems()).forEach(function (group) {
            var name = t(PALETTE_GROUPS.filter(function (item) { return item[0] === group[0]; })[0][1]);
            var go = el('button', 'pg-icon-button wsf-palette-rail-group wsf-group-' + ((group[0] === 'records') ? 'system' : group[0]));

            go.type = 'button';
            go.title = name;
            go.setAttribute('aria-label', name);
            go.setAttribute('aria-controls', 'wsf-palette-panel');
            go.setAttribute('data-refocus', 'palette-rail-' + group[0]);
            go.appendChild(K.flowIcon(group[1]));
            go.addEventListener('click', function () { openPaletteAt(group[0]); });
            rail.appendChild(go);
        });
        ui.palette.appendChild(rail);
    }

    // The sections, numbered in the order a flow is built, each heading's
    // hint as its tooltip; the start as one row once the flow has one; the
    // groups of steps and the values folding.
    function drawPaletteGroups() {
        var query = state.paletteQuery;
        var stages = paletteStages(paletteGroups(paletteItems(), query));
        var hasStart = !!startNode();

        K.clear(ui.paletteGroups);
        ui.paletteStart = null;

        // The start's row is drawn even when a search finds no other start.
        if (hasStart && !stages.some(function (stage) { return stage.stage === 'first'; })) {
            stages.unshift({ stage: 'first', number: '1', heading: 'fl_stage_first', groups: [{ group: 'start', items: [] }] });
        }

        stages.forEach(function (stage) {
            var section = el('div', 'wsf-palette-stage wsf-stage-' + stage.stage);

            if (stage.number) {
                var head = el('h3', 'wsf-palette-stage-head');
                var number = el('span', 'wsf-palette-stage-num', stage.number);

                head.id = 'wsf-palette-stage-' + stage.stage;
                head.title = stageHint(stage.stage);
                number.setAttribute('aria-hidden', 'true');
                head.appendChild(number);
                head.appendChild(el('span', '', t(stage.heading)));
                section.setAttribute('role', 'group');
                section.setAttribute('aria-labelledby', head.id);
                section.appendChild(head);
            }

            if (stage.stage === 'first') {
                drawStartSection(section, stage.groups[0].items, query);
            } else {
                stage.groups.forEach(function (group) {
                    // A section of one group (End) needs no group heading;
                    // Values, outside the numbered order, has only its own.
                    if ((stage.groups.length > 1) || !stage.number) {
                        drawPaletteFold(section, group, query);
                    } else {
                        group.items.forEach(function (item) {
                            section.appendChild(paletteRow(item));
                        });
                    }
                });
            }

            ui.paletteGroups.appendChild(section);
        });

        if (!stages.length) {
            ui.paletteGroups.appendChild(el('p', 'pg-text-meta fg-secondary', t('fl_palette_none')));
        }
    }

    // Start: the box that starts this flow as one row with "Change", which
    // unfolds the other start kinds; choosing one swaps it (swapStart()).
    // Without a start, the start kinds as rows that add one.
    function drawStartSection(section, items, query) {
        var shown = startRows(items, query);

        if (!shown.current) {
            shown.rows.forEach(function (item) {
                section.appendChild(paletteRow(item));
            });
            return;
        }

        var row = el('div', 'wsf-palette-current wsf-group-start');
        var name = el('span', 'wsf-palette-name', t(KINDS[shown.current].name));
        var change = K.button('pg-button pg-button-ghost pg-button-sm wsf-palette-change', t('fl_start_change'));
        var list = el('div', 'wsf-palette-swaps');

        ui.paletteStart = row;
        row.setAttribute('aria-label', stageStart());
        row.appendChild(paletteTile(shown.current));
        row.appendChild(name);
        list.id = 'wsf-palette-swaps';
        list.setAttribute('role', 'group');
        list.setAttribute('aria-label', t('fl_start_change_to'));
        change.setAttribute('aria-expanded', state.paletteChange ? 'true' : 'false');
        change.setAttribute('aria-controls', list.id);
        change.setAttribute('data-refocus', 'palette-change');
        change.addEventListener('click', function () {
            state.paletteChange = !state.paletteChange;
            drawPaletteGroups();

            var again = ui.palette.querySelector('[data-refocus="palette-change"]');

            if (again) {
                again.focus();
            }
        });
        row.appendChild(change);
        section.appendChild(row);
        shown.rows.forEach(function (item) {
            var swap = paletteRow(item, true);

            swap.addEventListener('click', function () { swapStart(item[0]); });
            list.appendChild(swap);
        });

        if (shown.rows.length) {
            section.appendChild(list);
        }
    }

    // A group that folds: its heading a button with aria-expanded, the
    // count of its boxes while folded.
    function drawPaletteFold(section, group, query) {
        var open = paletteGroupOpen(group.group, query);
        var wrap = el('div', 'wsf-palette-group');
        var toggle = el('button', 'wsf-palette-head');
        var rows = el('div', 'wsf-palette-rows');

        toggle.type = 'button';
        rows.id = 'wsf-palette-' + group.group;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.setAttribute('aria-controls', rows.id);
        toggle.setAttribute('data-refocus', 'palette-group-' + group.group);
        toggle.appendChild(K.icon(open ? 'bi-chevron-down' : 'bi-chevron-right', 'wsf-palette-chevron'));
        toggle.appendChild(el('span', '', t(PALETTE_GROUPS.filter(function (item) { return item[0] === group.group; })[0][1])));

        if (!open) {
            toggle.appendChild(el('span', 'wsf-palette-count', String(group.items.length)));
        }

        toggle.addEventListener('click', function () {
            state.paletteFolded = paletteUnfold(state.paletteFolded, group.group);
            state.paletteFolded[group.group] = open;
            drawPaletteGroups();

            var again = ui.palette.querySelector('[data-refocus="palette-group-' + group.group + '"]');

            if (again) {
                again.focus();
            }
        });
        wrap.appendChild(toggle);

        if (open) {
            group.items.forEach(function (item) {
                rows.appendChild(paletteRow(item));
            });
            wrap.appendChild(rows);
        }

        section.appendChild(wrap);
    }

    // A box's tile: its line icon in its group's tone.
    function paletteTile(kind) {
        var tile = el('span', 'pg-icon-tile wsf-palette-tile');

        tile.appendChild(K.flowIcon(kind));

        return tile;
    }

    // One 32 px row: the tile and the name; a click adds the box, a drag
    // drops it where it should go. A swap row (the start kinds under
    // "Change") is not dragged.
    function paletteRow(item, swap) {
        var row = el('button', 'wsf-palette-item wsf-group-' + ((paletteGroupOf(item[0]) === 'end') ? 'logic' : (KINDS[item[0]] ? KINDS[item[0]].group : '')));
        var name = t(item[1]);

        row.type = 'button';
        row.title = name;
        row.appendChild(paletteTile(item[0]));
        row.appendChild(el('span', 'wsf-palette-name', name));
        row.setAttribute('data-refocus', (swap ? 'palette-swap-' : 'palette-add-') + item[0]);

        if (swap) {
            return row;
        }

        row.setAttribute('aria-describedby', 'wsf-palette-tip');
        row.addEventListener('click', function () { addItem(item[0]); });
        row.draggable = true;
        row.addEventListener('dragstart', function (event) {
            event.dataTransfer.setData('text/plain', 'wsf:' + item[0]);
            event.dataTransfer.effectAllowed = 'copy';
        });

        return row;
    }

    // "Change" on the start's row: the start box becomes a box of another
    // start kind in place, its id, place, title and arrows kept, its
    // settings those of the new kind; one undo step. A start whose settings
    // were filled in asks first, since they go.
    function swapStart(kind) {
        var node = startNode();

        if (!state.edit || !node || (node.kind === kind) || !memberKind(kind) || !KINDS[kind] || (KINDS[kind].group !== 'start')) {
            return;
        }

        var go = startFilled(node.config, newConfig(node.kind)) ? K.ask(t('fl_start_change_ask', t(kindOf(node).name), t(KINDS[kind].name)), t('fl_start_change'), false) : Promise.resolve(true);

        go.then(function (yes) {
            if (!yes || (startNode() !== node)) {
                return;
            }

            node.kind = kind;
            node.config = newConfig(kind);
            state.paletteChange = false;
            state.selected = { type: 'node', id: node.id };
            changed(true);
            focusSelected();
            announce(t('fl_start_changed', t(KINDS[kind].name)));
        });
    }

    // Were a start box's settings filled in? A setting counts when it holds
    // something (not '', 0, false, an empty list) other than what a new box
    // of its kind starts with.
    function startFilled(config, fresh) {
        return Object.keys(config || {}).some(function (key) {
            var value = config[key];
            var empty = (value === '') || (value === 0) || (value === false) || (value === null)
                || (Array.isArray(value) && !value.length) || ((typeof value === 'object') && (value !== null) && !Object.keys(value).length);

            return !empty && (JSON.stringify(value) !== JSON.stringify((fresh || {})[key]));
        });
    }

    // "Start from a template" above the boxes, while the flow has none: the
    // template is placed on this flow's canvas.
    function templateOffered() {
        return !!((FL.templates || []).length && !state.graph.nodes.length && !state.run);
    }

    function templateButton(parent) {
        if (!templateOffered()) {
            return;
        }

        var pick = el('button', 'wsf-palette-item wsf-palette-template');

        pick.type = 'button';
        var tile = el('span', 'pg-icon-tile wsf-palette-tile');

        tile.appendChild(K.icon('bi-grid-1x2'));
        pick.appendChild(tile);
        pick.appendChild(el('span', 'wsf-palette-name', t('fl_tpl_from_template')));

        var into = state.flow.id;

        pick.setAttribute('data-refocus', 'palette-template');
        pick.addEventListener('click', function () {
            showGallery(into);
        });
        parent.appendChild(pick);
    }

    // ── Marks of a patch from Pinegrap AI ──────────────────────────────

    // The marks of the patch the flow carries, unless the viewer hid that
    // patch's marks in this browser.
    function marksOf(flow) {
        var given = flow.ai_marks;

        if (!state.edit || !given || !given.boxes || !given.boxes.length || marksHidden(given.change_id)) {
            return null;
        }

        var marks = { change: given.change_id, boxes: {}, order: [] };

        given.boxes.forEach(function (box) {
            marks.boxes[box.id] = (box.mark === 'added') ? 'added' : 'changed';
            marks.order.push(box.id);
        });

        return marks;
    }

    function marksHidden(change) {
        try {
            return window.localStorage.getItem('pg_wsf_marks_hidden') === String(change);
        } catch (error) {
            return false;
        }
    }

    function hideMarks() {
        try {
            window.localStorage.setItem('pg_wsf_marks_hidden', String(state.marks.change));
        } catch (error) {
            // Not kept: the marks come back when the flow is opened again.
        }

        state.marks = null;
        drawAll();
        announce(t('fl_ai_hidden'));
        ui.viewport.focus({ preventScroll: true });
    }

    function markOf(id) {
        return (state.marks && !state.run && state.marks.boxes[id]) || '';
    }

    // A box (on the canvas or in the outline) a patch added or changed: its
    // outline, a badge in its heading and the word in its name.
    function paintMark(box, head, node) {
        var mark = markOf(node.id);
        var badge = head.querySelector('.wsf-ai-badge');

        box.classList.toggle('wsf-ai-added', mark === 'added');
        box.classList.toggle('wsf-ai-changed', mark === 'changed');

        if (badge) {
            badge.remove();
        }

        if (!mark) {
            return;
        }

        badge = el('span', 'wsf-ai-badge', t(mark === 'added' ? 'fl_ai_added' : 'fl_ai_changed'));
        badge.insertBefore(K.icon('bi-stars'), badge.firstChild);
        badge.title = t(mark === 'added' ? 'fl_ai_added_long' : 'fl_ai_changed_long');
        head.appendChild(badge);

        if (box.hasAttribute('aria-label')) {
            box.setAttribute('aria-label', box.getAttribute('aria-label') + ' ' + badge.title + '.');
        }
    }

    // A box's dry run in an embedded drawing (ws_flow_card_tries(), which
    // writes nothing): what it would do, or why it would not run (red), in
    // the line under its title, the line it replaces kept as that line's
    // title. Without a dry run the line stays as the canvas draws it.
    function paintTry(box, node) {
        var tried = state.tries ? state.tries[node.id] : null;
        var meta = box.querySelector('.wsf-node-meta');

        meta.classList.toggle('fg-danger', !!(tried && tried.failed));

        if (!tried || !tried.said) {
            return;
        }

        meta.title = meta.textContent;
        meta.textContent = tried.said;
        box.setAttribute('aria-label', box.getAttribute('aria-label') + ' ' + tried.said);
    }

    // Over the canvas: what the patch added or changed, each box a button
    // that selects it, and the way to hide the marks.
    function drawMarks() {
        K.clear(ui.marksBox);

        var ids = state.marks ? state.marks.order.filter(function (id) { return !!markOf(id) && !!nodeById(id); }) : [];

        ui.marksBox.classList.toggle('d-none', !ids.length);

        if (!ids.length) {
            return;
        }

        var text = el('span', 'wsf-ai-marks-text');

        text.appendChild(K.icon('bi-stars', 'me-1'));
        text.appendChild(document.createTextNode(t('fl_ai_marked')));
        ui.marksBox.appendChild(text);

        ids.forEach(function (id) {
            var node = nodeById(id);
            var go = K.button('pg-button pg-button-ghost pg-button-sm wsf-ai-go', '', state.marks.boxes[id] === 'added' ? 'bi-plus-circle' : 'bi-pencil');

            go.appendChild(nameText(node));
            go.title = t(state.marks.boxes[id] === 'added' ? 'fl_ai_added_long' : 'fl_ai_changed_long');
            go.addEventListener('click', function () {
                if (nodeById(id)) {
                    select({ type: 'node', id: id }, { reveal: true, focus: true });
                }
            });
            ui.marksBox.appendChild(go);
        });

        var hide = K.lookButton('pg-button pg-button-ghost pg-button-sm ms-auto', t('fl_ai_hide'), '');

        hide.addEventListener('click', hideMarks);
        ui.marksBox.appendChild(hide);
    }

    function drawSketch() {
        K.clear(ui.sketchBox);

        var shown = !!(state.sketch && state.flow && state.edit && (state.sketch.flow === state.flow.id));

        ui.sketchBox.classList.toggle('d-none', !shown);

        if (!shown) {
            return;
        }

        var text = el('p', 'wsf-ai-marks-text mb-0');
        var hide = K.lookButton('pg-button pg-button-ghost pg-button-sm ms-auto', t('fl_ai_drafted_hide'), '');

        text.tabIndex = -1;
        text.setAttribute('data-refocus', 'ai-drafted');
        text.appendChild(K.icon('bi-stars', 'me-1'));
        text.appendChild(document.createTextNode(t('fl_ai_drafted')));
        ui.sketchBox.appendChild(text);
        hide.addEventListener('click', function () {
            state.sketch = null;
            drawSketch();

            if (ui.name) {
                ui.name.focus();
            }
        });
        ui.sketchBox.appendChild(hide);

        if (state.sketch.notes.length) {
            var notes = el('ul', 'wsf-ai-sketch-notes mb-0');

            state.sketch.notes.forEach(function (note) {
                notes.appendChild(el('li', '', note));
            });
            ui.sketchBox.appendChild(notes);
        }
    }

    function markSelected() {
        drawData();
        canvas.mark(state.selected);
        drawSeveral();
    }

    // The draft's problems on its boxes; a run's boxes are those of its
    // version, so none is marked there.
    function markProblems() {
        var byNode = {};
        var byEdge = {};

        var warnings = {};

        (state.run ? [] : state.problems).forEach(function (problem) {
            if (problem.node) {
                (byNode[problem.node] = byNode[problem.node] || []).push(problem.text);
            }

            if ((problem.edge !== null) && (problem.edge !== undefined)) {
                byEdge[problem.edge] = true;
            }
        });

        // A warning is told on its box, which is not outlined for it.
        (state.run ? [] : state.warnings).forEach(function (warning) {
            if (warning.node) {
                (warnings[warning.node] = warnings[warning.node] || []).push(warning.text);
            }
        });

        Array.prototype.forEach.call(ui.root.querySelectorAll('[data-node]'), function (box) {
            var texts = byNode[box.getAttribute('data-node')];
            var told = (texts || []).concat(warnings[box.getAttribute('data-node')] || []);

            box.classList.toggle('wsf-bad', !!texts);

            if (!state.run) {
                box.setAttribute('data-told', told.join('\n'));
                boxTip(box);
            }
        });

        Array.prototype.forEach.call(ui.root.querySelectorAll('[data-assist-left]'), function (part) {
            var node = nodeById(part.getAttribute('data-assist-left'));

            if (node) {
                fillAssistLeft(part, node);
            }
        });

        Array.prototype.forEach.call(ui.svg.querySelectorAll('.pgc-edge'), function (group) {
            group.classList.toggle('wsf-bad', !!byEdge[group.getAttribute('data-edge')]);
        });
    }

    // A box's tooltip: its card's lines whole (data-face), then what the
    // check told of it (data-told).
    function boxTip(box) {
        box.title = [box.getAttribute('data-face'), state.run ? '' : box.getAttribute('data-told')].filter(Boolean).join('\n');
    }

    // ── Settings ───────────────────────────────────────────────────────

    // The longest help, in characters, that stands under a field as its
    // one line in the panel's 320 px card (about 50 of the small text fit).
    var HELP_LINE = 44;

    // A field's help as the panel shows it: a text that fits one line stands
    // under the field; a longer one opens whole from the "?" beside the
    // field's name, its first sentence under the field when that fits one
    // line. Pure.
    function helpSplit(text) {
        var help = String(text || '').trim();
        var first = help.match(/^[\s\S]*?[.!?…](?=\s|$)/);

        if (Array.from(help).length <= HELP_LINE) {
            return { line: help, more: '' };
        }

        first = first ? first[0] : '';

        return { line: (first && (first !== help) && (Array.from(first).length <= HELP_LINE)) ? first : '', more: help };
    }

    // The "?" at the right of a field's name and the small window it opens
    // over the panel with the field's whole help; Esc, the "?" again or a
    // press outside closes it. Returns [button, window].
    function helpAsk(id, text) {
        var ask = K.button('pg-icon-button pg-icon-button-sm wsf-help-ask', '', 'bi-question-circle', t('fl_help_more'));
        var pop = el('div', 'wsf-help-pop small d-none', text);
        var outside = function (event) {
            if (!pop.contains(event.target) && !ask.contains(event.target)) {
                close(false);
            }
        };
        var close = function (focus) {
            pop.classList.add('d-none');
            ask.setAttribute('aria-expanded', 'false');
            document.removeEventListener('pointerdown', outside, true);

            if (focus) {
                ask.focus();
            }
        };
        var keys = function (event) {
            if ((event.key === 'Escape') && !pop.classList.contains('d-none')) {
                event.preventDefault();
                event.stopPropagation();
                close(true);
            }
        };

        pop.id = id + '-more';
        pop.setAttribute('role', 'note');
        ask.setAttribute('aria-controls', pop.id);
        ask.setAttribute('aria-expanded', 'false');
        ask.addEventListener('click', function () {
            if (!pop.classList.contains('d-none')) {
                close(false);
                return;
            }

            pop.classList.remove('d-none');
            ask.setAttribute('aria-expanded', 'true');
            document.addEventListener('pointerdown', outside, true);
        });
        ask.addEventListener('keydown', keys);
        pop.addEventListener('keydown', keys);

        return [ask, pop];
    }

    // The code of the shop's currency for an amount kept in it, '' for a
    // plain number and for an amount in a currency of its own. The server
    // marks a value, a count or a field that holds one (money).
    function shopMoney(item) {
        return (item && item.money) ? stepLists().currency : '';
    }

    // The currency beside a box that takes an amount, read out with it. The
    // box is wrapped where it stands (with what is drawn round it, `box`);
    // without a code it stays as it is. Gives what stands in its place.
    function currencyBeside(input, code, box) {
        var part = box || input;

        if (!code) {
            return part;
        }

        var group = el('div', 'input-group input-group-sm');
        var said = el('span', 'input-group-text', code);

        said.id = 'wsf-c' + (++uid);

        if (part.parentNode) {
            part.parentNode.replaceChild(group, part);
        }

        group.appendChild(part);
        group.appendChild(said);
        input.setAttribute('aria-describedby', ((input.getAttribute('aria-describedby') || '') + ' ' + said.id).trim());

        return group;
    }

    // A labelled control with an optional help (helpSplit()). A tick (a
    // checkbox, .pg-checkbox) stands before its label on one line, the help
    // under the label; any other control stands under its label.
    function field(label, control, help) {
        var wrap = el('div', 'mb-5');
        var id = 'wsf-f' + (++uid);
        var tick = control.tagName === 'INPUT' && control.type === 'checkbox';
        var parts = helpSplit(help);
        var caption = el('label', tick ? 'small' : 'pg-field-label', label);
        var head = caption;
        var words = wrap;
        var asked = null;
        var described = [];

        caption.htmlFor = id;
        control.id = id;
        control.disabled = control.disabled || !state.edit;

        if (parts.more) {
            asked = helpAsk(id, parts.more);
            head = el('div', 'wsf-field-head' + (tick ? '' : ' mb-1'));
            caption.classList.remove('mb-1');
            caption.classList.add('mb-0');
            head.appendChild(caption);
            head.appendChild(asked[0]);
            wrap.classList.add('position-relative');
        }

        if (tick) {
            var line = el('div', 'd-flex align-items-start gap-3');

            words = el('div', 'flex-fill min-w-0');
            control.classList.add('mt-1');
            line.appendChild(control);
            line.appendChild(words);
            words.appendChild(head);
            wrap.appendChild(line);
        } else {
            wrap.appendChild(head);
            wrap.appendChild(control);
        }

        if (asked) {
            head.parentNode.insertBefore(asked[1], head.nextSibling);
        }

        if (parts.line) {
            var note = el('div', 'pg-field-help' + (parts.more ? ' text-truncate' : ''), parts.line);

            note.id = id + '-help';
            described.push(note.id);
            words.appendChild(note);
        }

        if (asked) {
            described.push(asked[1].id);
        }

        if (described.length) {
            control.setAttribute('aria-describedby', described.join(' '));
        }

        return wrap;
    }

    function textInput(value, max, onInput, multi) {
        var input = el(multi ? 'textarea' : 'input', 'pg-input pg-input-sm');

        if (multi) {
            input.rows = 3;
        } else {
            input.type = 'text';
        }

        input.maxLength = max;
        input.value = value || '';
        input.addEventListener('input', function () { onInput(input.value); });

        return input;
    }

    // A date, time or date-and-time input on the panel's one control (the
    // kit's dateField(), pgDateField() in workspace.js): the native input
    // keeps the ISO value the step's config stores (2026-10-26, 17:05,
    // 2026-10-26T17:05) and workspace.js draws the typed box once the input
    // is in the page. The box writes the input with a change event, never an
    // input event; a native input fires a change too.
    function dateInput(type, value, onValue) {
        var input = el('input', 'pg-input pg-input-sm');

        K.dateField(input, type);
        input.value = value || '';
        input.addEventListener('change', function () { onValue(input.value); });

        return input;
    }

    // ── Values a box writes in ({{node.<id>.<field>}}, {{trigger.<field>}}) ──

    // What the server reads as a value (WS_STEP_VALUE_PATTERN, the
    // reference check): a box's field, or one of what started the run; it
    // may end in "|" and what to write when the value is empty (group 4,
    // its "\", "{", "}" and "|" escaped with "\").
    var VALUE_TOKEN = /\{\{(?:node\.([a-z][a-z0-9_]{0,31})\.([a-z_][a-z0-9_]{0,31})|trigger\.([a-z_][a-z0-9_]{0,31}))(?:\|((?:[^\\{}\r\n]|\\[\\{}|]){0,400}))?\}\}/g;

    // A variable of the flow a text reads (WS_FLOW_VARIABLE_PATTERN): its
    // name, then "|" and what to write when it is empty, escaped as above.
    var VAR_TOKEN = /\{\{var\.[a-z][a-z0-9_]{0,31}(?:\|(?:[^\\{}\r\n]|\\[\\{}|]){0,400})?\}\}/g;

    // The longest fallback, in characters (WS_STEP_FALLBACK_LENGTH).
    var FALLBACK_LENGTH = 100;

    // A token without its fallback: the value it reads. Ids and fields
    // hold no "|", so the first one starts the fallback.
    function tokenBare(token) {
        var at = token.indexOf('|');

        return (at === -1) ? token : token.slice(0, at) + '}}';
    }

    // What a token writes when its value is empty, unescaped; '' for none.
    function tokenFallback(token) {
        var at = token.indexOf('|');

        return (at === -1) ? '' : token.slice(at + 1, -2).replace(/\\([\\{}|])/g, '$1');
    }

    // A token with a fallback, as ws_step_value_token() writes it: one
    // line, cut to FALLBACK_LENGTH characters, escaped; none when empty.
    function tokenWith(token, fallback) {
        var text = Array.from(String(fallback || '').replace(/[\r\n]+/g, ' ').trim()).slice(0, FALLBACK_LENGTH).join('');
        var bare = tokenBare(token);

        return text ? bare.slice(0, -2) + '|' + text.replace(/[\\{}|]/g, '\\$&') + '}}' : bare;
    }

    // Does a text read the value of a (bare) token, with or without a
    // fallback? Its field ends at "}}" or "|".
    function holdsToken(text, token) {
        var head = token.slice(0, -2);

        return (String(text).indexOf(head + '}}') !== -1) || (String(text).indexOf(head + '|') !== -1);
    }

    // The arrows of the graph once each, as ws_flow_graph_check() reads
    // them: id => ids an arrow leads into, and id => id => true for an arrow
    // taken whenever its box is done (on always, or on its only outcome).
    function arrowMaps() {
        var next = {};
        var always = {};

        state.graph.nodes.forEach(function (node) {
            next[node.id] = [];
            always[node.id] = {};
        });

        state.graph.edges.forEach(function (edge) {
            if (!next[edge.from] || !next[edge.to] || (edge.from === edge.to) || leadsBack(edge)) {
                return;
            }

            var out = kindOf(nodeById(edge.from)).out;

            if ((edge.on === 'always') || ((out.length === 1) && (edge.on === out[0]))) {
                always[edge.from][edge.to] = true;
            }

            if (next[edge.from].indexOf(edge.to) === -1) {
                next[edge.from].push(edge.to);
            }
        });

        return { next: next, always: always };
    }

    // The boxes some arrows lead from to a box (ws_flow_boxes_before()).
    function boxesBefore(into, id) {
        var before = {};
        var queue = [id];

        while (queue.length) {
            (into[queue.shift()] || []).forEach(function (from) {
                if (!before[from]) {
                    before[from] = true;
                    queue.push(from);
                }
            });
        }

        return before;
    }

    // The boxes that have surely run, done, whenever a box runs, as
    // ws_flow_sure_before() decides it: a value of any other box before it
    // is empty when that box was skipped. A box on a loop is left out.
    function sureBefore(maps) {
        var into = {};
        var left = {};
        var queue = [];
        var order = [];
        var sure = {};

        Object.keys(maps.next).forEach(function (id) {
            into[id] = [];
        });
        Object.keys(maps.next).forEach(function (from) {
            maps.next[from].forEach(function (to) {
                into[to].push(from);
            });
        });
        Object.keys(into).forEach(function (id) {
            left[id] = into[id].length;

            if (!left[id]) {
                queue.push(id);
            }
        });

        while (queue.length) {
            var id = queue.shift();

            order.push(id);
            maps.next[id].forEach(function (to) {
                if (--left[to] === 0) {
                    queue.push(to);
                }
            });
        }

        order.forEach(function (id) {
            var before = boxesBefore(into, id);
            var set = null;
            var grew = true;

            into[id].forEach(function (from) {
                var both = {};

                Object.keys(sure[from]).forEach(function (key) {
                    if (!set || set[key]) {
                        both[key] = true;
                    }
                });
                set = both;
            });
            set = set || {};
            set[id] = true;

            while (grew) {
                grew = false;
                Object.keys(before).forEach(function (other) {
                    if (set[other]) {
                        return;
                    }

                    if (into[other].some(function (from) { return set[from] && maps.always[from][other]; })) {
                        Object.keys(sure[other]).forEach(function (key) {
                            set[key] = true;
                        });
                        grew = true;
                    }
                });
            }

            sure[id] = set;
        });

        return sure;
    }

    // What a box gives the boxes after it, as the server declares it
    // (ws_flow_trigger_outputs(), ws_flow_node_fields()): a start box what
    // started the run, any other its text, outcome, status and outputs, a
    // web check's by its mode, a report's counts by the counts it sends.
    function boxValues(node) {
        var outputs = FL.trigger_outputs || {};
        var list = [];
        var keys = {};
        var add = function (token, item) {
            if (!keys[item.key]) {
                keys[item.key] = true;
                list.push({ token: '{{' + token + item.key + '}}', key: item.key, label: item.label, type: item.type || 'text', list: !!item.list, column: item.column || null, values: item.values || null, money: !!item.money });
            }
        };

        // A derived value box gives one value of its rule's type
        // (ws_flow_derived_outputs()).
        if (node.kind === 'value') {
            add('node.' + node.id + '.', { key: 'value', label: t('fl_derived_value'), type: derivedRule(node.config.rule).type });

            return list;
        }

        // A constants box gives its rows (ws_flow_constants_outputs()).
        if (kindOf(node).pure) {
            (node.config.rows || []).forEach(function (row) {
                if (/^[a-z_][a-z0-9_]{0,31}$/.test(row.key || '')) {
                    add('node.' + node.id + '.', { key: row.key, label: row.key, type: (row.type === 'number') ? 'number' : 'text' });
                }
            });

            return list;
        }

        if (!kindOf(node).into) {
            ((outputs.kinds || {})[node.kind] || []).forEach(function (item) { add('trigger.', item); });

            if (node.kind === 'event') {
                ((outputs.events || {})[node.config.event] || []).forEach(function (item) { add('trigger.', item); });
                taskFieldValues(node.config).forEach(function (item) { add('trigger.', item); });
            }

            if (node.kind === 'row') {
                rowCellValues(node.config, false).forEach(function (item) { add('trigger.', item); });
            }

            if (node.kind === 'web') {
                (node.config.fields || []).forEach(function (item) {
                    if (/^[a-z_][a-z0-9_]{0,31}$/.test(item.key || '')) {
                        add('trigger.', { key: item.key, label: item.key, type: (item.type === 'number') ? 'number' : 'text' });
                    }
                });
            }

            return list;
        }

        var prefix = 'node.' + node.id + '.';
        var mode = (node.config.mode === 'ssl') ? 'ssl' : 'status';

        add(prefix, { key: 'text', label: t('fl_values_text') });
        add(prefix, { key: 'outcome', label: t('fl_values_outcome') });
        add(prefix, { key: 'status', label: t('fl_values_status') });
        ((FL.outputs || {})[node.kind] || []).forEach(function (item) {
            if (!item.mode || (item.mode === mode)) {
                add(prefix, item);
            }
        });

        // A For each box gives the fields of an item it names
        // (ws_flow_loop_outputs()).
        if (node.kind === 'for_each') {
            var named = (/\.(rows|list|sums)\}\}\s*$/.test(String(node.config.list || '')) && rowsItemLabels(node)) || {};

            (node.config.fields || []).forEach(function (key) {
                if (/^[a-z_][a-z0-9_]{0,31}$/.test(key)) {
                    add(prefix, { key: key, label: named[key] || key });
                }
            });
        }

        // An approval box that asks for an answer gives it (ws_step_outputs()).
        if ((node.kind === 'approval') && ['text', 'number'].indexOf(node.config.answer) !== -1) {
            add(prefix, { key: 'answer', type: 'text', label: t('fl_approval_answer_out') });
            add(prefix, { key: 'answer_number', type: 'number', label: t('fl_approval_answer_number_out') });
            add(prefix, { key: 'decided_by', type: 'number', label: t('fl_approval_decided_by') });
        }

        // A box that reads a row gives each cell of its table
        // (ws_step_outputs()).
        if (node.kind === 'row_get') {
            rowCellValues(node.config, true).forEach(function (item) { add(prefix, item); });
        }

        // A box that reads rows gives the totals of its table's number
        // columns (ws_step_rows_get_outputs()).
        if (node.kind === 'rows_get') {
            rowsTotalValues(node.config).forEach(function (item) { add(prefix, item); });
        }

        // A Pinegrap AI box that extracts gives the value as a number and
        // whether it found one (ws_step_ai_outputs()).
        if ((node.kind === 'ai') && (node.config.mode === 'extract')) {
            add(prefix, { key: 'number', type: 'number', label: t('fl_ai_number') });
            add(prefix, { key: 'found', type: 'number', label: t('fl_ai_found') });
        }

        // A box that reads a record gives the fields of its kind.
        if (node.kind === 'record_get') {
            var read = recordRead(node.config);

            (read ? read.outputs : []).forEach(function (item) { add(prefix, item); });
            ((recordForm(node.config) || {}).outputs || []).forEach(function (item) { add(prefix, item); });
        }

        if (node.kind === 'report') {
            (node.config.metrics || []).forEach(function (item) {
                var key = String(item.key || '') + (((parseInt(item.param, 10) || 0) > 0) ? '_' + parseInt(item.param, 10) : '');
                var metric = stepLists().metrics.filter(function (one) { return one.key === item.key; })[0];

                if (/^[a-z_][a-z0-9_]{0,31}$/.test(key)) {
                    add(prefix, { key: key, label: metric ? metric.label : item.key });
                }
            });
        }

        return list;
    }

    // What "Add value" says when it has nothing to offer: the start and the
    // boxes before this one by name when some are connected before it but
    // give no value here (a manual start gives none), else that nothing is
    // connected before it yet.
    function valuesNone(node) {
        var maps = arrowMaps();
        var into = {};

        Object.keys(maps.next).forEach(function (id) {
            into[id] = [];
        });
        Object.keys(maps.next).forEach(function (from) {
            maps.next[from].forEach(function (to) {
                into[to].push(from);
            });
        });

        var before = boxesBefore(into, node.id);
        var names = orderedNodes().filter(function (other) {
            return before[other.id] && (other.id !== node.id);
        }).map(nameOf);

        if (!names.length) {
            return t('fl_values_none');
        }

        return t('fl_values_none_before', names.slice(0, 3).join(', ') + ((names.length > 3) ? ', …' : ''));
    }

    // The values a box may write in: what started the run, then each box
    // before it in arrow order, one that may not have run marked (its
    // values are then empty).
    function valueGroups(node) {
        var maps = arrowMaps();
        var into = {};
        var sure = null;
        var groups = [];

        Object.keys(maps.next).forEach(function (id) {
            into[id] = [];
        });
        Object.keys(maps.next).forEach(function (from) {
            maps.next[from].forEach(function (to) {
                into[to].push(from);
            });
        });

        var before = boxesBefore(into, node.id);
        // A derived value box has no place among the arrows: it may read any
        // box, checked at the boxes that read it.
        var reader = node.kind === 'value';
        // A box outside a loop reads neither its body's boxes nor the item
        // (ws_flow_loop_problems()); the End box reads the body's values.
        var loops = flowLoops();
        var inside = loopOf(loops, node.id);

        orderedNodes().forEach(function (other) {
            // A value box gives to every box, read whenever it is.
            var pure = !!kindOf(other).pure;
            var start = !kindOf(other).into && !pure;

            if ((other.id === node.id) || (!start && !pure && !reader && !before[other.id])) {
                return;
            }

            var values = boxValues(other);
            var held = loopOf(loops, other.id);

            if (!reader && held && (held !== inside) && (loops[held].end !== node.id)) {
                return;
            }

            if (!reader && (other.kind === 'for_each') && (other.id !== inside)) {
                values = values.filter(function (value) {
                    return (value.key !== 'index') && (value.key !== 'item') && ((other.config.fields || []).indexOf(value.key) === -1);
                });
            }

            if (!values.length) {
                return;
            }

            sure = sure || sureBefore(maps);
            groups.push({ node: other, values: values, skipped: !start && !pure && !reader && !!sure[node.id] && !sure[node.id][other.id] });
        });

        return groups;
    }

    // Which boxes a derived value box may be given a value of ("Add value",
    // a thread dropped on it), as a test of a box id. Its value is worked out
    // when a box reads it, so a box it reads must come before every box that
    // reads it, directly or through other value boxes, as the server checks
    // there (ws_flow_derived_sources()); a value box that reads it would read
    // itself (ws_flow_derived_loops()). What started the run and a constants
    // box come first anyway. Any box while nothing reads it.
    function derivedOffer(node) {
        var reads = {};
        var chain = {};
        var grew = true;

        state.graph.nodes.forEach(function (other) {
            var ids = {};

            fieldTexts(other).forEach(function (item) {
                var match;

                VALUE_TOKEN.lastIndex = 0;

                while ((match = VALUE_TOKEN.exec(item.text)) !== null) {
                    if (match[1]) {
                        ids[match[1]] = true;
                    }
                }
            });
            reads[other.id] = ids;
        });

        chain[node.id] = true;

        while (grew) {
            grew = false;
            state.graph.nodes.forEach(function (other) {
                if ((other.kind === 'value') && !chain[other.id] && Object.keys(reads[other.id]).some(function (id) { return chain[id]; })) {
                    chain[other.id] = true;
                    grew = true;
                }
            });
        }

        var maps = arrowMaps();
        var into = {};
        var shared = null;

        Object.keys(maps.next).forEach(function (id) {
            into[id] = [];
        });
        Object.keys(maps.next).forEach(function (from) {
            maps.next[from].forEach(function (to) {
                into[to].push(from);
            });
        });
        state.graph.nodes.forEach(function (other) {
            if (kindOf(other).pure || !Object.keys(reads[other.id]).some(function (id) { return chain[id]; })) {
                return;
            }

            var before = boxesBefore(into, other.id);

            shared = shared ? Object.keys(shared).reduce(function (out, id) {
                if (before[id]) {
                    out[id] = true;
                }

                return out;
            }, {}) : before;
        });

        return function (id) {
            var other = nodeById(id);

            if (!other || chain[id]) {
                return false;
            }

            return !shared || !kindOf(other).into || !!kindOf(other).pure || !!shared[id];
        };
    }

    // token => the box that gives it, the value and whether that box may be
    // skipped.
    function valueSources(node) {
        var sources = {};

        valueGroups(node).forEach(function (group) {
            group.values.forEach(function (value) {
                sources[value.token] = { node: group.node, value: value, skipped: group.skipped };
            });
        });

        return sources;
    }

    // token => what its chip reads and whether the box may be skipped; a
    // variable of the flow by its name under "Variables".
    function valueNames(node) {
        var names = {};
        var sources = valueSources(node);

        flowVariables().forEach(function (item) {
            names['{{var.' + item.name + '}}'] = { label: t('fl_values_variables') + ' › ' + item.name, skipped: false };
        });

        Object.keys(sources).forEach(function (token) {
            names[token] = { label: nameOf(sources[token].node) + ' › ' + sources[token].value.label, skipped: sources[token].skipped };
        });

        return names;
    }

    // A setting with each value in it named as its chip reads; a value no box
    // gives (any more) is left as "…", never shown as its code.
    function valueLabel(node, text) {
        var written = String(text || '');

        if (written.indexOf('{{') === -1) {
            return written;
        }

        var names = valueNames(node);
        var named = function (token) {
            var name = names[tokenBare(token)];

            return name ? name.label : '…';
        };

        return written.replace(VALUE_TOKEN, named).replace(VAR_TOKEN, named);
    }

    // The loops of the graph, as ws_flow_loops() finds them: for each For
    // each box its End box (the first naming it, '' for none), the boxes its
    // each arrows lead into and its body, the boxes reached from them short
    // of the End box and of any box after it.
    function flowLoops() {
        var ends = {};
        var next = {};
        var out = {};

        state.graph.nodes.forEach(function (node) {
            var loop = (node.config || {}).for_each;

            if ((node.kind === 'for_each_end') && loop && !ends[loop]) {
                ends[loop] = node.id;
            }
        });
        // An arrow that leads back neither starts nor ends a body.
        state.graph.edges.forEach(function (edge) {
            if (!leadsBack(edge)) {
                (next[edge.from] = next[edge.from] || []).push([edge.to, edge.on]);
            }
        });

        state.graph.nodes.forEach(function (node) {
            if (node.kind !== 'for_each') {
                return;
            }

            var end = ends[node.id] || '';
            var each = [];
            var after = {};
            var body = {};
            var list = [];
            var queue = end ? [end] : [];

            (next[node.id] || []).forEach(function (arrow) {
                if ((arrow[1] === 'each') && (each.indexOf(arrow[0]) === -1)) {
                    each.push(arrow[0]);
                }
            });

            while (queue.length) {
                (next[queue.shift()] || []).forEach(function (arrow) {
                    if (!after[arrow[0]]) {
                        after[arrow[0]] = true;
                        queue.push(arrow[0]);
                    }
                });
            }

            var take = function (to) {
                if ((to !== end) && (to !== node.id) && !body[to] && !after[to]) {
                    body[to] = true;
                    list.push(to);
                    queue.push(to);
                }
            };

            each.forEach(take);

            while (queue.length) {
                (next[queue.shift()] || []).forEach(function (arrow) {
                    take(arrow[0]);
                });
            }

            out[node.id] = { end: end, each: each, body: list };
        });

        return out;
    }

    // The For each box whose body holds a box, '' outside every loop.
    function loopOf(loops, id) {
        return Object.keys(loops).filter(function (key) {
            return loops[key].body.indexOf(id) !== -1;
        })[0] || '';
    }

    // Whether a value holds a list a For each box may go through: a
    // webhook's answer, the list an End for each box gathered, the rows a
    // box read (ws_step_rows_get_list()), the records a box found and their
    // sums (ws_step_records_find_outputs()), or a list column's cell
    // (ws_flow_row_cell_text()).
    function listValue(source) {
        return ((source.node.kind === 'webhook') && (source.value.key === 'body'))
            || ((source.node.kind === 'for_each_end') && (source.value.key === 'list'))
            || ((source.node.kind === 'rows_get') && (source.value.key === 'rows'))
            || ((source.node.kind === 'records_find') && ((source.value.key === 'list') || (source.value.key === 'sums')))
            || !!source.value.list;
    }

    // Whether a field of a box may take a value: a For each box's list a
    // list, an End box's gathered value one of its loop's body.
    function fieldTakes(node, key, source) {
        if ((node.kind === 'for_each') && (key === 'list')) {
            return listValue(source);
        }

        // A count is a number.
        if ((node.kind === 'for_each') && (key === 'count')) {
            return source.value.type === 'number';
        }

        if ((node.kind === 'for_each_end') && (key === 'collect')) {
            var loop = flowLoops()[node.config.for_each || ''];

            return !!loop && (loop.body.indexOf(source.node.id) !== -1);
        }

        // A webhook's address takes a number only, in its path or query.
        if ((node.kind === 'webhook') && (key === 'url')) {
            return source.value.type === 'number';
        }

        return true;
    }

    // Does a field take a "When empty, write" text? A loop's list and the
    // value its End box gathers are read as they are (ws_step_value_single()).
    function fieldFallback(node, key) {
        return !(((node.kind === 'for_each') && ((key === 'list') || (key === 'count'))) || ((node.kind === 'for_each_end') && (key === 'collect')));
    }

    // An address with a value put at its end: after its path's "/" when it
    // has only a host, so the value never lands in the host.
    function urlWithValue(url, token) {
        var rest = url.replace(/^[a-z][a-z0-9+.-]*:\/\//i, '');

        return url + (/[\/?#]/.test(rest) ? '' : '/') + token;
    }

    // A value as the builder reads it, with what it writes when empty; one
    // no box before gives keeps its token, marked (the reference check
    // names it a problem). A skipped box's value is dashed until it has a
    // fallback. `bare`: the field takes no fallback, so none is offered.
    function valueChip(token, names, bare) {
        var name = names[tokenBare(token)];
        var fallback = tokenFallback(token);
        var label = name ? name.label : tokenBare(token).slice(2, -2);
        var chip = el('span', 'wsf-chip' + (name ? ((name.skipped && !fallback) ? ' wsf-chip-skipped' : '') : ' wsf-chip-bad'), fallback ? t('fl_values_else', label, fallback) : label);
        var title = name ? (fallback ? t('fl_values_writes', fallback) : (name.skipped ? t('fl_values_skipped') : tokenBare(token))) : t('fl_values_missing');

        chip.contentEditable = 'false';
        chip.setAttribute('data-token', token);
        // A recipient's word takes no "When empty, write" text.
        chip.title = (name && !name.word && state.edit && !bare) ? title + ' ' + t('fl_values_empty_tap') : title;

        // In a draft a × removes it, its thread with it; valuesText() reads
        // the chip's token, never this. The keyboard has the caret beside
        // the chip and the outline's Remove.
        if (state.edit) {
            var remove = el('span', 'wsf-chip-remove', '×');

            remove.title = t('fl_thread_remove');
            remove.setAttribute('aria-hidden', 'true');
            remove.style.marginLeft = '4px';
            remove.style.cursor = 'pointer';
            chip.appendChild(remove);
        }

        return chip;
    }

    // Asks what a chip's value writes when it is empty, and keeps it in the
    // chip's token (per thread: each place has its own).
    function askFallback(chip, names, done) {
        var body = el('div');
        var input = el('input', 'pg-input');
        var token = chip.getAttribute('data-token');

        input.type = 'text';
        input.maxLength = FALLBACK_LENGTH;
        input.value = tokenFallback(token);
        body.appendChild(field(t('fl_values_empty_text'), input, t('fl_values_empty_help')));

        K.ask(t('fl_values_empty_ask'), t('fl_values_empty_set'), false, body).then(function (yes) {
            if (yes && chip.parentNode) {
                chip.parentNode.replaceChild(valueChip(tokenWith(token, input.value), names), chip);
                done();
            }
        });
    }

    // The recipient words among a field's value names ('^^name^^' keys),
    // bare: ['name', ...].
    function valueWords(names) {
        return Object.keys(names).filter(function (token) {
            return names[token].word;
        }).map(function (token) {
            return token.slice(2, -2);
        });
    }

    // A text cut into what is drawn as typed ({ text }) and what as a chip
    // ({ token }): a value (VALUE_TOKEN) and, in an e-mail's texts, one of
    // the words it fills per recipient as ^^word^^. Pure.
    function valueParts(text, words) {
        var source = VALUE_TOKEN.source + '|' + VAR_TOKEN.source + (words.length ? '|\\^\\^(?:' + words.join('|') + ')\\^\\^' : '');
        var pattern = new RegExp(source, 'g');
        var parts = [];
        var at = 0;
        var match;

        text = String(text || '');

        while ((match = pattern.exec(text)) !== null) {
            if (match.index > at) {
                parts.push({ text: text.slice(at, match.index) });
            }

            parts.push({ token: match[0] });
            at = match.index + match[0].length;
        }

        if (at < text.length) {
            parts.push({ text: text.slice(at) });
        }

        return parts;
    }

    function drawValues(input, text, names, bare) {
        var lines = function (part) {
            part.split('\n').forEach(function (line, index) {
                if (index) {
                    input.appendChild(el('br'));
                }

                if (line !== '') {
                    input.appendChild(document.createTextNode(line));
                }
            });
        };

        K.clear(input);
        valueParts(text, valueWords(names)).forEach(function (part) {
            if (part.token) {
                input.appendChild(valueChip(part.token, names, bare));
            } else {
                lines(part.text);
            }
        });

        // A line break at the end shows only with one more after it, which
        // valuesText() does not read.
        if (text.slice(-1) === '\n') {
            input.appendChild(el('br'));
        }
    }

    // The text with its tokens, as saved: a chip gives its token, a line
    // break "\n" (none on a single line), the break that ends a block or
    // the box nothing.
    function valuesText(input, multi) {
        var out = '';
        var walk = function (parent) {
            Array.prototype.forEach.call(parent.childNodes, function (child, index) {
                if (child.nodeType === 3) {
                    out += child.nodeValue.replace(/ /g, ' ');
                } else if (child.nodeType !== 1) {
                    return;
                } else if (child.hasAttribute('data-token')) {
                    out += child.getAttribute('data-token');
                } else if (child.nodeName === 'BR') {
                    out += Array.prototype.slice.call(parent.childNodes, index + 1).some(function (after) {
                        return (after.nodeType === 1) || ((after.nodeType === 3) && (after.nodeValue !== ''));
                    }) ? '\n' : '';
                } else {
                    if (/^(DIV|P|LI)$/.test(child.nodeName) && (out !== '') && (out.slice(-1) !== '\n')) {
                        out += '\n';
                    }

                    walk(child);
                }
            });
        };

        walk(input);

        return multi ? out : out.replace(/[\r\n]+/g, ' ');
    }

    // A text a box writes in, with its values as chips: the builder never
    // types an id. Pasted or saved tokens become chips too. `bare`: the
    // field takes no "When empty, write" text (fieldFallback()).
    function valueInput(node, value, max, onInput, multi, bare) {
        var input = el('div', 'pg-input pg-input-sm wsf-values' + (multi ? ' wsf-values-multi' : ''));
        var names = Object.assign(valueNames(node), mailWordNames(node), mailFieldNames(node));
        var words = valueWords(names);
        var last = value || '';
        var range = null;
        var keep = function () {
            var selection = window.getSelection();

            if (selection && selection.rangeCount && input.contains(selection.getRangeAt(0).startContainer)) {
                range = selection.getRangeAt(0).cloneRange();
            }
        };
        var caret = function (place) {
            var selection = window.getSelection();

            input.focus();
            selection.removeAllRanges();
            selection.addRange(place);
            range = place.cloneRange();
        };
        // The node next to a chip, empty text passed over, and the text it
        // stands for there: a line break, the field's start or end (''), a
        // chip's token.
        var beside = function (chip, back) {
            var near = back ? chip.previousSibling : chip.nextSibling;

            while (near && (near.nodeType === 3) && (near.nodeValue === '')) {
                near = back ? near.previousSibling : near.nextSibling;
            }

            return near;
        };
        var besideText = function (near) {
            if (!near) {
                return '';
            }

            if (near.nodeType === 3) {
                return near.nodeValue;
            }

            return (near.nodeName === 'BR') ? '\n' : (near.getAttribute('data-token') || 'x');
        };
        var atEnd = function () {
            var place = document.createRange();

            place.selectNodeContents(input);
            place.collapse(false);

            if (input.lastChild && (input.lastChild.nodeName === 'BR')) {
                place.setStartBefore(input.lastChild);
                place.collapse(true);
            }

            return place;
        };
        // The chip right before (or after) a collapsed caret, empty text
        // between skipped: the browser does not always delete one.
        var chipBeside = function (back) {
            var selection = window.getSelection();

            if (!selection || !selection.rangeCount || !selection.isCollapsed || !input.contains(selection.anchorNode)) {
                return null;
            }

            var at = selection.anchorNode;
            var offset = selection.anchorOffset;
            var near;

            if (at.nodeType === 3) {
                if (back ? (offset > 0) : (offset < at.nodeValue.length)) {
                    return null;
                }

                near = back ? at.previousSibling : at.nextSibling;
            } else {
                near = at.childNodes[back ? offset - 1 : offset] || null;
            }

            while (near && (near.nodeType === 3) && (near.nodeValue === '')) {
                near = back ? near.previousSibling : near.nextSibling;
            }

            return (near && (near.nodeType === 1) && near.hasAttribute('data-token')) ? near : null;
        };
        var redraw = function (text) {
            drawValues(input, text, names, bare);
            caret(atEnd());
        };
        // A value or a recipient's word typed whole becomes its chip, the
        // caret after it; the text saved is the same.
        var typedChips = function () {
            var walker = document.createTreeWalker(input, NodeFilter.SHOW_TEXT);
            var texts = [];

            while (walker.nextNode()) {
                if (!walker.currentNode.parentNode.closest('.wsf-chip')) {
                    texts.push(walker.currentNode);
                }
            }

            texts.forEach(function (node) {
                var parts = valueParts(node.nodeValue, words);
                var chip = null;

                if (!parts.some(function (part) { return part.token; })) {
                    return;
                }

                parts.forEach(function (part) {
                    var made = part.token ? valueChip(part.token, names, bare) : document.createTextNode(part.text);

                    node.parentNode.insertBefore(made, node);

                    if (part.token) {
                        chip = made;
                    }
                });
                node.parentNode.removeChild(node);

                var place = document.createRange();

                place.setStartAfter(chip);
                place.collapse(true);
                caret(place);
            });
        };
        var changed = function () {
            typedChips();

            var text = valuesText(input, multi);

            if (text.length > max) {
                redraw(last);
                return;
            }

            last = text;
            onInput(text);
        };

        input.setAttribute('role', 'textbox');
        input.setAttribute('aria-multiline', multi ? 'true' : 'false');
        input.contentEditable = state.edit ? 'true' : 'false';

        if (!state.edit) {
            input.setAttribute('aria-readonly', 'true');
        }

        drawValues(input, last, names, bare);

        input.addEventListener('keydown', function (event) {
            var chip = ((event.key === 'Backspace') || (event.key === 'Delete')) ? chipBeside(event.key === 'Backspace') : null;

            if (chip) {
                var place = document.createRange();

                event.preventDefault();
                place.setStartBefore(chip);
                place.collapse(true);
                chip.parentNode.removeChild(chip);
                caret(place);
                changed();
            } else if (event.key === 'Enter') {
                event.preventDefault();

                if (multi) {
                    document.execCommand('insertLineBreak');
                }
            } else if ((event.ctrlKey || event.metaKey) && /^[biu]$/i.test(event.key)) {
                event.preventDefault();
            }
        });
        input.addEventListener('paste', function (event) {
            var text = ((event.clipboardData || window.clipboardData).getData('text') || '').replace(/\r\n?/g, '\n');

            event.preventDefault();
            document.execCommand('insertText', false, multi ? text : text.replace(/\n+/g, ' '));

            if (valueParts(text, words).some(function (part) { return part.token; })) {
                redraw(valuesText(input, multi));
                changed();
            }
        });
        input.addEventListener('drop', function (event) { event.preventDefault(); });
        input.addEventListener('click', function (event) {
            var chip = (event.target.nodeType === 1) ? event.target.closest('.wsf-chip') : null;

            if (state.edit && chip && input.contains(chip) && event.target.closest('.wsf-chip-remove')) {
                var token = tokenBare(chip.getAttribute('data-token'));
                var prev = beside(chip, true);
                var next = beside(chip, false);
                var gap = tokenGap(besideText(prev), besideText(next));
                var caption = document.getElementById(input.getAttribute('aria-labelledby') || '');

                // The space that set the value apart goes with it, as when
                // the thread is removed (withoutToken()).
                if (gap[0]) {
                    prev.nodeValue = prev.nodeValue.slice(0, -1);
                } else if (gap[1]) {
                    next.nodeValue = next.nodeValue.slice(1);
                }

                chip.parentNode.removeChild(chip);
                changed();
                announce(t('fl_removed', threadName({
                    label: names[token] ? names[token].label : token.slice(2, -2),
                    to: node.id,
                    fieldLabel: caption ? caption.textContent.trim() : ''
                })));
            } else if (state.edit && chip && input.contains(chip) && !bare && names[tokenBare(chip.getAttribute('data-token'))] && !names[tokenBare(chip.getAttribute('data-token'))].word) {
                askFallback(chip, names, changed);
            }
        });
        input.addEventListener('input', changed);
        input.addEventListener('keyup', keep);
        input.addEventListener('mouseup', keep);
        input.addEventListener('blur', keep);

        // Puts a value where the caret was, else at the end; `plain`: a
        // word the run fills ({{date}}) goes in as typed text.
        input.wsfInsert = function (token, plain) {
            var place = (range && input.contains(range.startContainer)) ? range : atEnd();
            var chip = plain ? document.createTextNode(token) : valueChip(token, names, bare);
            var after = document.createTextNode('');

            place.deleteContents();
            place.insertNode(chip);
            chip.parentNode.insertBefore(after, chip.nextSibling);
            place = document.createRange();
            place.setStart(after, 0);
            place.collapse(true);
            caret(place);
            changed();
        };

        return input;
    }

    // The kinds whose texts the run fills with {{date}} and the other words
    // of scheduled actions (ws_step_scheduled_texts() and a task's
    // ws_flow_task_texts()). A derived value fills only {{date}}, {{time}}
    // and {{weekday}} (ws_flow_derived_words()). In any other box such a
    // word stays as typed: a table cell, MCP arguments, a check-in's question.
    var WORD_KINDS = ['post', 'email', 'sms', 'whatsapp', 'notify', 'task', 'task_open', 'webhook', 'task_digest', 'report', 'approval'];

    // The words "Add value" offers under "Always", each a [word, label key]:
    // {{date}} and {{time}} where the run fills them (WORD_KINDS), with
    // {{weekday}} in a derived value box (ws_flow_derived_words()); none in
    // any other box, where they would stay as typed.
    function alwaysWords(kind) {
        var words = [['{{date}}', 'fl_word_date'], ['{{time}}', 'fl_word_time']];

        if (kind === 'value') {
            return words.concat([['{{weekday}}', 'fl_word_weekday']]);
        }

        return (WORD_KINDS.indexOf(kind) >= 0) ? words : [];
    }

    // The ^^fields^^ an e-mail box's texts fill for each recipient
    // (ws_flow_mail_words()), as value names: '^^name^^' => its chip.
    function mailWordNames(node) {
        var names = {};

        if (node.kind === 'email') {
            ((FL.steps || {}).mail_words || []).forEach(function (word) {
                names['^^' + word.key + '^^'] = { label: t('fl_values_recipient') + ' › ' + word.label, word: true };
            });
        }

        return names;
    }

    // The fields an e-mail box builds from the record of what started the
    // run (ws_flow_mail_family_words()): [{ key, label, word }], none for
    // another start.
    function mailFields(node) {
        var start = startNode();

        if ((node.kind !== 'email') || !start || (start.kind !== 'event')) {
            return [];
        }

        return ((FL.steps || {}).mail_fields || {})[start.config.event] || [];
    }

    // What the group is called: the start's event, since the start's own
    // values stand in a group under the box's name.
    function mailFieldsName() {
        var start = startNode();
        var info = ((stepLists().events || {}).list || {})[start.config.event];

        return (info && info.label) || nameOf(start);
    }

    // The same as value names, each chip under the start box's name as those
    // of its own values are.
    function mailFieldNames(node) {
        var names = {};

        mailFields(node).forEach(function (one) {
            names['^^' + one.key + '^^'] = { label: nameOf(startNode()) + ' › ' + one.label, word: true };
        });

        return names;
    }

    // One group of the "Add value" list: its head, an optional note, a pick
    // per item ({ label, word, token }) that puts its token in.
    function valuesListGroup(list, title, note, items, pick) {
        var head = el('div', 'wsf-values-group', title);

        if (note) {
            head.appendChild(el('span', 'fw-normal fg-secondary ms-2', note));
        }

        list.appendChild(head);
        items.forEach(function (item) {
            var button = K.button('wsf-values-pick', item.label);

            if (item.word) {
                button.appendChild(el('span', 'fg-secondary ms-2', item.word));
            }

            button.addEventListener('mousedown', function (event) { event.preventDefault(); });
            button.addEventListener('click', function () { pick(item); });
            list.appendChild(button);
        });
    }

    // Whether the values offered hold a box's own sentence ("What it did"),
    // which may name a record or a channel the text's readers cannot open. A
    // start's field or a constant that is only keyed "text" is not one.
    function offersResult(groups) {
        return groups.some(function (group) {
            var kind = kindOf(group.node);

            return !!kind.into && !kind.pure && group.values.some(function (one) { return one.key === 'text'; });
        });
    }

    // A field of a box's text with "Add value", a small button inside the
    // field: the list says what a value is, then an e-mail's recipient
    // words, what started the run and the boxes before it (each value a chip
    // put in the text), and last the words the run always fills; with
    // `takes`, only the values it accepts ({ node, value }); `bare`: it
    // takes no "When empty, write" text.
    function valueField(node, label, value, max, onInput, multi, help, takes, bare) {
        var input = valueInput(node, value, max, onInput, multi, bare);
        var wrap = field(label, input, help);
        var caption = wrap.querySelector('label');

        // A label names a form control only; the text box is a div.
        caption.id = input.id + '-label';
        caption.removeAttribute('for');
        caption.addEventListener('click', function () { input.focus(); });
        input.setAttribute('aria-labelledby', caption.id);

        if (!state.edit) {
            return wrap;
        }

        var holder = el('div', 'wsf-values-box');
        var add = K.button('pg-icon-button pg-icon-button-sm wsf-values-add', '', 'bi-braces', t('fl_values_add'));
        var list = el('div', 'wsf-values-list d-none');
        var close = function (focus) {
            list.classList.add('d-none');
            add.setAttribute('aria-expanded', 'false');

            if (focus) {
                add.focus();
            }
        };
        var put = function (item) {
            close(false);
            input.wsfInsert(item.token, !!item.plain);
        };

        list.id = input.id + '-values';
        list.setAttribute('role', 'group');
        list.setAttribute('aria-label', t('fl_values_add'));
        add.setAttribute('aria-controls', list.id);
        add.setAttribute('aria-expanded', 'false');
        add.addEventListener('mousedown', function (event) {
            // The caret stays where the value goes.
            event.preventDefault();
        });
        add.addEventListener('click', function () {
            if (!list.classList.contains('d-none')) {
                close(false);
                return;
            }

            var offer = (node.kind === 'value') ? derivedOffer(node) : null;
            var groups = valueGroups(node).filter(function (group) {
                return !offer || offer(group.node.id);
            }).map(function (group) {
                return takes ? { node: group.node, skipped: group.skipped, values: group.values.filter(function (one) { return takes({ node: group.node, value: one }); }) } : group;
            }).filter(function (group) {
                return group.values.length > 0;
            });
            var words = mailWordNames(node);
            var always = alwaysWords(node.kind);

            K.clear(list);
            list.appendChild(el('p', 'small fg-secondary mb-1 px-1', t('fl_values_what')));

            if (offersResult(groups)) {
                list.appendChild(el('p', 'small fg-secondary mb-1 px-1', t('fl_values_result')));
            }

            if (!takes && Object.keys(words).length) {
                valuesListGroup(list, t('fl_values_recipient'), t('fl_values_each'), Object.keys(words).map(function (token) {
                    return { label: words[token].label.split(' › ').pop(), token: token };
                }), put);
            }

            // What the box builds from the start's record as it sends.
            if (!takes && mailFields(node).length) {
                valuesListGroup(list, mailFieldsName(), t('fl_values_at_send'), mailFields(node).map(function (one) {
                    return { label: one.label, word: one.word, token: '^^' + one.key + '^^' };
                }), put);
            }

            if (!groups.length) {
                list.appendChild(el('div', 'small fg-secondary px-1', valuesNone(node)));
            }

            groups.forEach(function (group) {
                valuesListGroup(list, nameOf(group.node), group.skipped ? t('fl_values_skipped') : '', group.values.map(function (one) {
                    return { label: one.label, token: one.token };
                }), put);
            });

            if (!takes && flowVariables().length) {
                valuesListGroup(list, t('fl_values_variables'), '', flowVariables().map(function (item) {
                    return { label: item.name, word: t(VAR_KINDS[item.kind] || 'fl_var_number'), token: '{{var.' + item.name + '}}' };
                }), put);
            }

            if (!takes && always.length) {
                valuesListGroup(list, t('fl_values_always'), '', always.map(function (word) {
                    return { label: t(word[1]), word: word[0], token: word[0], plain: true };
                }), put);
            }

            list.classList.remove('d-none');
            add.setAttribute('aria-expanded', 'true');

            var first = list.querySelector('button');

            if (first) {
                first.focus();
            }
        });
        list.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close(true);
            }
        });

        input.parentNode.insertBefore(holder, input);
        holder.appendChild(input);
        holder.appendChild(add);
        holder.parentNode.insertBefore(list, holder.nextSibling);

        return wrap;
    }

    // The chosen box's settings drawn again where they show: the card over
    // the canvas, and the List view's open box. cardOnly: the card alone,
    // for a caller that draws the List view itself or changed no box.
    function drawSettings(cardOnly) {
        var selected = state.selected;

        // A box's settings drawn outside the canvas draw themselves again.
        if (state.form) {
            state.form.draw();
            return;
        }

        if (state.embed) {
            embedSelected();
            return;
        }

        // Before the focus is given back below: a control asked for may be
        // one of the new form.
        if (state.outline && !cardOnly) {
            drawOutlineForm();
        }

        K.clear(ui.side);
        ui.app.classList.toggle('wsf-side-chosen', !!(selected && !state.outline && !state.run && !state.trial));
        ui.app.classList.remove('wsf-side-open');

        if (!state.flow) {
            return;
        }

        if (state.trial) {
            trialSide();
        } else if (state.run) {
            runSide();
        } else if (countShown()) {
            countsSide();
        } else if ((state.panel === 'runs') && (!selected || state.outline)) {
            runsSide();
        } else if (selected && (selected.type === 'node') && nodeById(selected.id) && !state.outline) {
            sideNode(nodeById(selected.id));
        } else if (selected && (selected.type === 'edge') && state.graph.edges[selected.id] && !state.outline) {
            sideEdge(selected.id);
        } else if (selected && (selected.type === 'thread') && threadByKey(selected.id) && !state.outline) {
            sideThread(threadByKey(selected.id));
        }

        // Nothing chosen: no card; the flow's facts are in the name's window.
        ui.app.classList.toggle('wsf-side-open', !!ui.side.firstChild);
        markRunsButton();
        refocus();
    }

    // ── The right panel of a chosen box, arrow or thread ───────────────

    // The tabs a chosen box's panel shows: Settings and Connections, and
    // Try for the flow's owner editing it (ws_flow_box_try with their rights).
    function sideTabs(canTry, kind) {
        var tabs = (kind === 'assist') ? ['settings', 'perm', 'limits', 'outputs', 'links'] : ['settings', 'links'];

        return canTry ? tabs.concat(['try']) : tabs;
    }

    // The tab a key moves to in the tab list: Left / Right step round,
    // Home / End go to the ends; '' for any other key.
    function sideTabKey(tabs, current, key) {
        var at = tabs.indexOf(current);

        if (key === 'ArrowRight') {
            return tabs[(at + 1) % tabs.length];
        }

        if (key === 'ArrowLeft') {
            return tabs[(at - 1 + tabs.length) % tabs.length];
        }

        if (key === 'Home') {
            return tabs[0];
        }

        if (key === 'End') {
            return tabs[tabs.length - 1];
        }

        return '';
    }

    // The arrows into a box and out of it, in the graph's order: the
    // Connections tab's count, its lists and the foot line read them.
    function sideLinks(node) {
        var edges = state.graph.edges;

        return {
            before: edges.filter(function (edge) { return (edge.to === node.id) && nodeById(edge.from); }).map(function (edge) { return edge.from; }),
            after: edges.map(function (edge, index) { return { edge: edge, index: index }; }).filter(function (item) { return (item.edge.from === node.id) && nodeById(item.edge.to); })
        };
    }

    // The tab shown: the one last chosen while boxes are chosen one after
    // another in the same flow, else Settings; Try only where it is offered.
    function sideTabNow(tabs) {
        if ((state.sideTabFlow !== (state.flow && state.flow.id)) || (tabs.indexOf(state.sideTab) === -1)) {
            state.sideTab = 'settings';
            state.sideTabFlow = state.flow && state.flow.id;
        }

        return state.sideTab;
    }

    // The head of the panel: the tile, the kind in small capitals, the name,
    // then ⋯ (when it holds anything) and Close.
    function sideHead(tile, kind, name, items, noClose) {
        var head = el('div', 'wsf-side-head');
        var words = el('div', 'wsf-side-words');
        var title = el('h2', 'wsf-side-name pg-title-status');
        var close = K.button('pg-icon-button pg-icon-button-sm wsf-side-close', '', 'bi-x-lg', t('close'));

        head.appendChild(tile);
        words.appendChild(el('div', 'wsf-side-kind', kind));
        title.id = 'wsf-side-name';
        title.appendChild(name);
        words.appendChild(title);
        head.appendChild(words);

        if (items.length) {
            var wrap = el('div', 'pg-menu-wrap');
            var more = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-three-dots', t('fl_more'));
            var menu = el('ul', 'menu pg-menu-end');

            more.setAttribute('data-bs-toggle', 'menu');
            more.setAttribute('data-bs-placement', 'bottom-end');
            more.setAttribute('aria-expanded', 'false');
            more.setAttribute('data-refocus', 'side-more');
            items.forEach(function (item) {
                var entry = K.button('menu-item pg-link-body-emphasis', item[0], item[1]);

                entry.addEventListener('click', item[2]);
                menu.appendChild(el('li')).appendChild(entry);
            });
            wrap.appendChild(more);
            wrap.appendChild(menu);
            head.appendChild(wrap);
        }

        if (!noClose) {
            close.setAttribute('data-refocus', 'side-close');
            close.addEventListener('click', closeSide);
            head.appendChild(close);
        }
        return head;
    }

    // Esc in the chosen box's panel: the focus back on its box on the
    // canvas; on a phone the sheet closes. A menu or a list open in the
    // panel takes its own Esc first.
    function sideKey(event) {
        if ((event.key !== 'Escape') || event.defaultPrevented || !state.selected || state.run || state.outline
            || (event.target.closest && event.target.closest('.pg-menu-wrap'))) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches) {
            closeSide();
            return;
        }

        var box = (state.selected.type === 'node') ? ui.boxes.querySelector('[data-node="' + state.selected.id + '"]') : null;

        (box || ui.viewport).focus({ preventScroll: true });
    }

    // F6 / Shift+F6: the next or previous area of the window, the bar, the
    // left panel, the canvas (its chosen box) and the right panel; an area
    // with nothing to focus is passed over.
    function areaKey(event) {
        if ((event.key !== 'F6') || !state.flow || state.embed || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }

        // The list's card while it is open; the rail is reached with Tab
        // from the canvas's area.
        var panel = ui.palette.querySelector('.wsf-palette-panel');
        var areas = [ui.bar, (panel && (panel.offsetParent !== null)) ? panel : null, state.outline ? ui.outlineBox : ui.main, ui.side].filter(Boolean);
        var at = areas.map(function (area) { return area.contains(document.activeElement); }).indexOf(true);
        var step = event.shiftKey ? -1 : 1;

        event.preventDefault();

        var from = (at >= 0) ? at : ((step > 0) ? -1 : areas.length);

        for (var tries = 1; tries <= areas.length; tries++) {
            var area = areas[(((from + step * tries) % areas.length) + areas.length) % areas.length];
            var target = areaTarget(area);

            if (target) {
                target.focus({ preventScroll: area === ui.main });
                return;
            }
        }
    }

    // What an area gives the focus to: on the canvas the chosen box, else
    // the canvas itself; elsewhere its first control that can be seen.
    function areaTarget(area) {
        if (area === ui.main) {
            var box = (state.selected && (state.selected.type === 'node')) ? ui.boxes.querySelector('[data-node="' + state.selected.id + '"]') : null;

            return box || ((ui.viewport && ui.viewport.offsetParent) ? ui.viewport : null);
        }

        return Array.prototype.filter.call(area.querySelectorAll('button, input, select, textarea, [tabindex="0"]'), function (item) {
            return !item.disabled && (item.offsetParent !== null) && (item.tabIndex >= 0);
        })[0] || null;
    }

    // The name's window (the chevron beside the flow's name): what starts
    // the flow, its boxes and arrows, the last run and how far it is
    // published; the live/draft hint; the home channel; the keys folded.
    function sideFlow(box) {
        var flow = state.flow;
        var facts = el('dl', 'wsf-side-facts');
        var start = startNode();
        var last = lastRunOf(flow.id);
        var published = el('dd', '');

        var fact = function (label, value) {
            facts.appendChild(el('dt', 'fg-secondary', label));
            facts.appendChild((typeof value === 'string') ? el('dd', '', value) : value);
        };

        fact(t('fl_side_start'), start ? t(kindOf(start).name) : t('fl_side_start_none'));
        fact(t('fl_side_size'), t((state.graph.nodes.length === 1) ? 'fl_side_counts_one' : 'fl_side_counts', state.graph.nodes.length, state.graph.edges.length));

        if (last) {
            var flag = el('dd', '');

            flag.appendChild(runFlag(last, { key: 'side-flag', label: t('fl_flag_last') + ': ' + flow.name, open: function (run) {
                openPop('');
                return openLastRun(run);
            } }));
            fact(t('fl_flag_last'), flag);
        } else {
            fact(t('fl_flag_last'), flow.no_run || t('fl_list_never'));
        }

        published.appendChild(statusPill(flow));

        if ((flow.status !== 'draft') && (flow.changed || state.dirty)) {
            published.appendChild(el('span', 'pg-text-meta fg-secondary ms-2', t('fl_unpublished')));
        }

        fact(t('fl_side_published'), published);
        box.appendChild(facts);
        box.appendChild(el('p', 'pg-text-meta fg-secondary', state.edit ? flowHelp() : t('fl_read_only')));

        homeField(box);
        leaveField(box);
        variablesField(box);

        var keys = el('details', 'pg-text-meta wsf-keys');
        var list = el('ul', 'mb-0 ps-5 fg-secondary');

        keys.appendChild(el('summary', 'fw-semibold', t('fl_keys')));
        ['tab', 'areas', 'windows', 'rail', 'add', 'arrows', 'several', 'copy', 'connect', 'thread', 'delete', 'undo', 'enter', 'zoom', 'pan', 'escape'].forEach(function (key) {
            list.appendChild(el('li', '', t('fl_key_' + key)));
        });
        keys.appendChild(list);
        box.appendChild(keys);
    }

    // The problems and warnings of the flow in the window under their
    // button, each with "Go to the box" (or the arrow it names); refilled as
    // the server's check comes back, while the window is open.
    function drawProblems() {
        var box = ui.sideProblems;

        if (!box || (state.pop !== 'problems') || !state.edit) {
            return;
        }

        K.clear(box);
        box.appendChild(el('h3', 'wsf-side-sub', state.problems.length ? t('fl_problems', state.problems.length) : t('fl_no_problems')));
        box.appendChild(problemList(state.problems, 'wsf-problem', 'bi-exclamation-triangle'));

        if (state.warnings.length) {
            box.appendChild(el('h3', 'wsf-side-sub', t('fl_warnings', state.warnings.length)));
            box.appendChild(problemList(state.warnings, 'wsf-problem wsf-warning', 'bi-exclamation-circle'));
        }
    }

    // Problems in the bar: their list opens under the button; the focus on
    // the first one's "Go to the box", else its heading.
    function showProblems() {
        openPop('problems');

        var first = ui.sideProblems && (ui.sideProblems.querySelector('.wsf-problem-go') || ui.sideProblems.querySelector('h3'));

        if (first) {
            if (first.tagName === 'H3') {
                first.tabIndex = -1;
            }

            first.focus();
        }
    }

    // The field each problem of an assistant's job is about
    // (ws_step_assist_problem_list()): the tab of the box's panel that holds
    // it and the data-refocus keys of its control, tried in turn (the box's
    // id follows each).
    var ASSIST_PROBLEM_FIELDS = {
        assistant: { tab: 'settings', keys: ['assist-who-'] },
        instruction: { tab: 'settings', keys: ['assist-instruction-'] },
        memory: { tab: 'settings', keys: ['assist-memory-pick-', 'assist-memory-add-'] },
        channel: { tab: 'limits', keys: ['assist-report-'] },
        deciders: { tab: 'limits', keys: ['assist-deciders-'] },
        records: { tab: 'settings', keys: ['assist-source-'] }
    };

    // Where a problem of a box leads (pure): the tab and the refocus keys,
    // null for a problem that names no field the panel knows.
    function problemPlace(problem, node) {
        var place = (node && (node.kind === 'assist') && problem && problem.field) ? ASSIST_PROBLEM_FIELDS[problem.field] : null;

        if (!place) {
            return null;
        }

        // The memory choice itself when it shows neither a tag nor entries.
        var keys = place.keys.concat((problem.field === 'memory') ? ['assist-memory-' + (((node.config || {}).memory || {}).kind || 'none') + '-'] : []);

        return { tab: place.tab, refocus: keys.map(function (key) { return key + node.id; }).join(' ') };
    }

    // The box's problems that name a field (state.problems), in their order.
    function fieldProblems(id) {
        return (state.run ? [] : state.problems).filter(function (problem) {
            return (problem.node === id) && !!problemPlace(problem, nodeById(id));
        });
    }

    // "Go to the box" of a problem: the box chosen and brought into sight;
    // for a problem that names a field, its panel open on the tab holding
    // it, the field scrolled into view with the focus; else the box focused.
    function goToProblem(problem) {
        var node = nodeById(problem.node);
        var place = state.outline ? null : problemPlace(problem, node);

        if (!place) {
            select({ type: 'node', id: problem.node }, { reveal: true, focus: true });
            return;
        }

        state.sideTab = place.tab;
        state.sideTabFlow = state.flow && state.flow.id;
        state.refocus = place.refocus;
        select({ type: 'node', id: node.id }, { reveal: true });

        // The control focused (refocus()); a disabled one (one assistant
        // to choose from, a read-only draft) is still scrolled to.
        var at = ui.side.contains(document.activeElement) ? document.activeElement : null;

        place.refocus.split(' ').forEach(function (key) {
            at = at || ui.side.querySelector('[data-refocus="' + key + '"]');
        });

        if (at) {
            at.scrollIntoView({ block: 'center', inline: 'nearest' });
        }
    }

    // A list of problems or warnings: its words, then "Go to the box" (or
    // to the arrow) choosing what it names.
    function problemList(problems, className, icon) {
        var list = el('ul', 'list-unstyled mb-0');

        problems.forEach(function (problem, index) {
            var row = el('li', className);
            var go = null;

            row.appendChild(K.icon(icon));
            row.appendChild(el('span', 'wsf-problem-text', problem.text));

            if (problem.node && nodeById(problem.node)) {
                go = K.button('pg-button pg-button-ghost pg-button-sm wsf-problem-go', t('fl_go_box'));
                go.addEventListener('click', function () {
                    openPop('');
                    goToProblem(problem);
                });
            } else if ((problem.edge !== null) && (problem.edge !== undefined) && state.graph.edges[problem.edge]) {
                go = K.button('pg-button pg-button-ghost pg-button-sm wsf-problem-go', t('fl_go_arrow'));
                go.addEventListener('click', function () {
                    openPop('');
                    select({ type: 'edge', id: problem.edge }, { reveal: true });
                });
            }

            if (go) {
                go.setAttribute('data-refocus', 'problem-' + className.length + '-' + index);
                go.setAttribute('aria-describedby', 'wsf-problem-' + className.length + '-' + index);
                row.lastChild.id = 'wsf-problem-' + className.length + '-' + index;
                row.appendChild(go);
            }

            list.appendChild(row);
        });

        return list;
    }

    // Close: nothing chosen, the focus back on the box on the canvas (on
    // the canvas itself for an arrow or a thread).
    function closeSide() {
        var was = state.selected;

        select(null);

        var box = (was && (was.type === 'node')) ? ui.boxes.querySelector('[data-node="' + was.id + '"]') : null;

        state.closing = !!box && (document.activeElement !== box);
        (box || ui.viewport).focus({ preventScroll: true });
        state.closing = false;
    }

    function sideTile(kind, icon) {
        var tile = el('span', 'pg-icon-tile pg-icon-tile-lg wsf-side-tile' + (kind ? ' wsf-group-' + ((kind === 'end') ? 'logic' : (KINDS[kind] ? KINDS[kind].group : '')) : ''));

        tile.appendChild(kind ? K.flowIcon(kind) : K.icon(icon));

        return tile;
    }

    // A chosen box: its head, the three tabs and the foot line.
    function sideNode(node) {
        var tabs = sideTabs(!!(state.edit && state.flow && state.flow.manage), node.kind);
        var shown = sideTabNow(tabs);
        var links = sideLinks(node);
        var items = [];

        if (state.edit && kindOf(node).into) {
            items.push([t('fl_duplicate'), 'bi-copy', function () { duplicateNode(node); }]);
        }

        if (state.edit) {
            items.push([t('fl_remove_box'), 'bi-trash', function () { removeSelected({ type: 'node', id: node.id }); }]);
        }

        ui.side.appendChild(sideHead(sideTile(node.kind), t(kindOf(node).name), nameText(node), items));

        // Four or five tabs wrap in a narrow panel rather than running past it.
        var list = el('div', 'pg-seg pg-seg-wrap wsf-side-tabs');
        var panel = el('div', 'wsf-side-panel');

        list.setAttribute('role', 'tablist');
        list.setAttribute('aria-label', t('fl_settings'));
        panel.id = 'wsf-side-panel';
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', 'wsf-side-tab-' + shown);
        tabs.forEach(function (tab) {
            // An assistant's job box names its settings Job and adds
            // Permissions, Limits and approval, and Outputs.
            var button = el('button', 'pg-seg-item', t({ settings: (node.kind === 'assist') ? 'fl_assist_tab_job' : 'fl_side_tab_settings', perm: 'fl_assist_tab_perm', limits: 'fl_assist_tab_limits', outputs: 'fl_assist_tab_outputs', links: 'fl_side_tab_links', try: 'fl_side_tab_try' }[tab]));
            var on = tab === shown;

            button.type = 'button';
            button.id = 'wsf-side-tab-' + tab;
            button.setAttribute('role', 'tab');
            button.setAttribute('aria-selected', on ? 'true' : 'false');
            button.setAttribute('aria-controls', panel.id);
            button.setAttribute('data-refocus', 'side-tab-' + tab);
            button.tabIndex = on ? 0 : -1;

            if (tab === 'links') {
                button.appendChild(el('span', 'pg-seg-count', String(links.before.length + links.after.length)));
            }

            // A tab holding a field a problem is about carries the box's mark.
            var marked = fieldProblems(node.id).filter(function (problem) { return problemPlace(problem, node).tab === tab; }).length;

            if (marked) {
                button.appendChild(K.icon('bi-exclamation-triangle-fill', 'fg-danger ms-1 wsf-tab-warn'));
                button.appendChild(el('span', 'visually-hidden', t('fl_problems', marked)));
            }

            button.addEventListener('click', function () { showSideTab(tab); });
            button.addEventListener('keydown', function (event) {
                var next = sideTabKey(tabs, tab, event.key);

                if (next) {
                    event.preventDefault();
                    showSideTab(next);
                }
            });
            list.appendChild(button);
        });
        ui.side.appendChild(list);

        if (shown === 'links') {
            panel.appendChild(linksTab(node, links));
        } else if ((shown === 'try') && (node.kind === 'assist') && window.PGWsFlowAssistTrial) {
            // An assistant's job is tried on its first records (workspace_flow_assist_trial.js).
            window.PGWsFlowAssistTrial.draw(panel, node, { K: K, flow: state.flow, flush: flush, toJob: function () { showSideTab('settings'); } });
        } else if (shown === 'try') {
            tryField(panel, node);
        } else if (shown === 'outputs') {
            panel.appendChild(assistOutputs());
        } else if (shown === 'perm') {
            assistPermissions(panel, node);
        } else if (shown === 'limits') {
            assistLimits(panel, node);
        } else {
            panel.appendChild(nodeForm(node, true));
        }

        ui.side.appendChild(panel);
        ui.side.appendChild(sideFoot(links));
    }

    function showSideTab(tab) {
        state.sideTab = tab;
        state.refocus = 'side-tab-' + tab;
        drawSettings();
    }

    // Connections: the boxes before, each a row that chooses it; the arrows
    // after with their outcome and ×; Add an arrow under them.
    function linksTab(node, links) {
        var box = el('div', 'wsf-links');

        if (kindOf(node).into) {
            box.appendChild(el('h3', 'wsf-side-sub', t('fl_side_before')));

            if (!links.before.length) {
                box.appendChild(el('p', 'pg-text-meta fg-secondary', t('fl_after_none')));
            }

            links.before.forEach(function (id) {
                box.appendChild(linkRow(nodeById(id)));
            });
        }

        if (!kindOf(node).out.length) {
            return box;
        }

        box.appendChild(el('h3', 'wsf-side-sub', t('fl_side_after')));

        if (!links.after.length) {
            box.appendChild(el('p', 'pg-text-meta fg-secondary', t('fl_then_none')));
        }

        links.after.forEach(function (item) {
            var row = linkRow(nodeById(item.edge.to));

            if (kindOf(node).out.length > 1) {
                row.appendChild(outcomeSelect(item.edge));
            }

            if (state.edit) {
                var remove = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg');

                nameLabel(remove, 'fl_remove_arrow_to', nodeById(item.edge.to));
                remove.title = remove.getAttribute('aria-label');
                remove.addEventListener('click', function () {
                    state.refocus = 'connect-' + node.id;
                    removeSelected({ type: 'edge', id: item.index });
                });
                row.appendChild(remove);
            }

            box.appendChild(row);
        });

        if (!state.edit) {
            return box;
        }

        var targets = candidates(node);
        var group = el('div', 'wsf-link-add');
        var pick = K.select([['', t('fl_connect_pick')]].concat(targets.map(function (target) { return [target.id, nameOf(target)]; })), '');
        var add = K.button('pg-button pg-button-ghost pg-button-sm', t('fl_side_add_arrow'), 'bi-plus-lg');

        pick.className = 'pg-input pg-input-sm wsf-connect';
        nameLabel(pick, 'fl_connect_title', node);
        pick.setAttribute('data-refocus', 'connect-' + node.id);
        add.disabled = !targets.length;
        add.addEventListener('click', function () {
            if (pick.value) {
                state.refocus = 'connect-' + node.id;
                connect(node, nodeById(pick.value));
            }
        });
        group.appendChild(pick);
        group.appendChild(add);
        box.appendChild(group);

        return box;
    }

    // A row naming another box by its tile and name; a click chooses it.
    function linkRow(other) {
        var row = el('div', 'wsf-link-row');
        var go = el('button', 'wsf-link-go');

        go.type = 'button';
        go.appendChild(paletteTile(other.kind));
        go.lastChild.classList.add('wsf-group-' + ((other.kind === 'end') ? 'logic' : kindOf(other).group));
        go.appendChild(nameText(other, 'wsf-palette-name'));
        go.setAttribute('data-refocus', 'link-' + other.id);
        go.addEventListener('click', function () { chooseBox(other.id); });
        row.appendChild(go);

        return row;
    }

    // The foot line: the box before (the first by arrow order) and how many
    // come after, each choosing that box.
    function sideFoot(links) {
        var foot = el('div', 'wsf-side-foot pg-text-meta');

        if (links.before.length) {
            var before = nodeById(links.before[0]);
            var back = el('button', 'wsf-side-foot-go');

            back.type = 'button';
            back.appendChild(el('span', 'fg-secondary', t('fl_side_before')));
            back.appendChild(nameText(before));
            back.addEventListener('click', function () { chooseBox(before.id); });
            foot.appendChild(back);
        }

        if (links.after.length) {
            var next = nodeById(links.after[0].edge.to);
            var on = el('button', 'wsf-side-foot-go wsf-side-foot-after');

            on.type = 'button';
            on.appendChild(el('span', 'fg-secondary', t('fl_side_after')));

            if (links.after.length > 1) {
                on.appendChild(el('span', '', (links.after.length === 1) ? t('fl_side_boxes_one') : t('fl_side_boxes', links.after.length)));
            } else {
                on.appendChild(nameText(next));
            }

            on.appendChild(K.icon('bi-chevron-right'));
            on.addEventListener('click', function () { chooseBox(next.id); });
            foot.appendChild(on);
        }

        return foot;
    }

    // Another box chosen from the panel: selected, brought into sight, its
    // panel open on the same tab.
    function chooseBox(id) {
        select({ type: 'node', id: id }, { reveal: true, focus: true });
    }

    // ⋯ › Duplicate: the box and its settings, no arrows, right of it where
    // there is room, selected; one undo step. A start box has none.
    function duplicateNode(node) {
        if (!state.edit || !kindOf(node).into) {
            return;
        }

        var limits = FL.limits || {};

        if (state.graph.nodes.length >= (limits.nodes || 100)) {
            K.toast(t('fl_too_many_boxes', limits.nodes || 100), 'warning');
            return;
        }

        var copy = copiedNode(node, state.graph.nodes);

        state.graph.nodes.push(copy);
        state.selected = { type: 'node', id: copy.id };
        changed(true);
        focusSelected();
        announce(t('fl_duplicated', nameOf(copy)));
    }

    // A copy of a box: a free id of its kind, its title and settings (a deep
    // copy), placed right of it, moved down past any box in the way.
    function copiedNode(node, nodes) {
        var x = node.x + BOX_W + GRID * 2;
        var y = node.y;
        var taken = function () {
            return nodes.some(function (other) { return (Math.abs(other.x - x) < BOX_W) && (Math.abs(other.y - y) < BOX_H); });
        };

        for (var tries = 0; taken() && (tries < 60); tries++) {
            y += BOX_H + GRID * 2;
        }

        return { id: freeId(node.kind, nodes), kind: node.kind, label: node.label, x: x, y: y, config: JSON.parse(JSON.stringify(node.config || {})) };
    }

    // ── Several boxes (board B2) ───────────────────────────────────────

    // The boxes of ids (pure), in the graph's order, as deep copies, with
    // the arrows among them only.
    function clipOf(nodes, edges, ids) {
        var copy = function (value) { return JSON.parse(JSON.stringify(value)); };

        return {
            nodes: nodes.filter(function (node) { return ids.indexOf(node.id) !== -1; }).map(copy),
            edges: edges.filter(function (edge) { return (ids.indexOf(edge.from) !== -1) && (ids.indexOf(edge.to) !== -1); }).map(copy)
        };
    }

    // The boxes of a clip put into a graph of nodes (pure): each a new id
    // as a box added gets one, the arrows and the threads among them on the
    // new ids. options: keep (a thread read from a box left out stays: the
    // same flow), start (the flow has a start box: one in the clip is left
    // out, its arrows with it), dx (how far right of their place); a row
    // lower while one would cover a box. Answers { nodes, edges, skipped }.
    function pasteClip(clip, nodes, options) {
        var ids = {};
        var made = [];
        var skipped = 0;

        clip.nodes.forEach(function (node) {
            if (options.start && KINDS[node.kind] && (KINDS[node.kind].group === 'start')) {
                skipped++;
                return;
            }

            ids[node.id] = freeId(node.kind, nodes.concat(made));
            made.push({ id: ids[node.id], kind: node.kind, label: node.label, x: node.x + (options.dx || 0), y: node.y, config: node.config || {} });
        });

        // A thread read from a box copied reads its copy; one read from a
        // box left out stays (keep) or goes with the space before it.
        var tokens = function (text) {
            var gone = [];

            text = text.replace(VALUE_TOKEN, function (token, from) {
                if (!from || ids[from]) {
                    return from ? token.replace('{{node.' + from + '.', '{{node.' + ids[from] + '.') : token;
                }

                if (!options.keep) {
                    gone.push(token);
                }

                return token;
            });

            gone.forEach(function (token) {
                text = withoutToken(text, tokenBare(token));
            });

            return text;
        };
        var walk = function (value) {
            if (typeof value === 'string') {
                return tokens(value);
            }

            if (value && (typeof value === 'object')) {
                Object.keys(value).forEach(function (key) {
                    value[key] = walk(value[key]);
                });
            }

            return value;
        };
        var covers = function (dy) {
            return made.some(function (one) {
                return nodes.some(function (other) { return (Math.abs(other.x - one.x) < BOX_W) && (Math.abs(other.y - one.y - dy) < BOX_H); });
            });
        };
        var dy = 0;

        for (var tries = 0; covers(dy) && (tries < 60); tries++) {
            dy += BOX_H + GRID * 2;
        }

        made.forEach(function (one) {
            one.y += dy;
            one.config = walk(JSON.parse(JSON.stringify(one.config)));
        });

        return {
            nodes: made,
            edges: clip.edges.filter(function (edge) { return ids[edge.from] && ids[edge.to]; }).map(function (edge) {
                var copy = JSON.parse(JSON.stringify(edge));

                copy.from = ids[edge.from];
                copy.to = ids[edge.to];

                return copy;
            }),
            skipped: skipped
        };
    }

    // ── Notes and frames ───────────────────────────────────────────────
    // Neither is read by a run or by the check (ws_flow_graph_normalize()
    // keeps them, limits in FL.limits). A note is a card of text over the
    // boxes, edited in place and resized at its corner; a frame a named
    // rectangle behind them, drawn round several boxes, moved by its head
    // with the boxes inside and folded into one row.
    var NOTE_SIZE = { w: 208, h: 128, minW: 144, minH: 80 };
    var FRAME_PAD = { side: 24, top: 48, bottom: 24 };
    var FRAME_ROW = 40;

    function noteById(id) {
        return state.graph.notes.filter(function (note) { return note.id === id; })[0] || null;
    }

    function frameById(id) {
        return state.graph.frames.filter(function (frame) { return frame.id === id; })[0] || null;
    }

    // A free id for a note or frame: its prefix and the next number.
    function decorId(list, prefix) {
        var taken = {};
        var n = 1;

        list.forEach(function (item) { taken[item.id] = true; });

        while (taken[prefix + n]) {
            n++;
        }

        return prefix + n;
    }

    // The boxes a frame holds: those whose middle lies in its rectangle.
    function frameInside(frame) {
        return framedIn(frame, state.graph.nodes);
    }

    function framedIn(frame, nodes) {
        return nodes.filter(function (node) {
            var mx = node.x + BOX_W / 2;
            var my = node.y + BOX_H / 2;

            return (mx >= frame.x) && (mx <= frame.x + frame.w) && (my >= frame.y) && (my <= frame.y + frame.h);
        });
    }

    // The ids of the boxes a folded frame hides.
    function foldedAway() {
        var away = {};

        (state.graph ? state.graph.frames : []).forEach(function (frame) {
            if (frame.folded) {
                frameInside(frame).forEach(function (node) { away[node.id] = true; });
            }
        });

        return away;
    }

    function drawDecor() {
        if (!ui.frames || !state.graph) {
            return;
        }

        K.clear(ui.frames);
        K.clear(ui.notes);
        state.graph.frames.forEach(function (frame) { ui.frames.appendChild(frameEl(frame)); });
        state.graph.notes.forEach(function (note) { ui.notes.appendChild(noteEl(note)); });
    }

    function placeDecor(node, item, height) {
        node.style.left = item.x + 'px';
        node.style.top = item.y + 'px';
        node.style.width = item.w + 'px';
        node.style.height = (height || item.h) + 'px';
    }

    // The day a note was written (Y-m-d) as its head says it: "31 Dec", the
    // year too when it is not this year's; '' for no day.
    function noteDay(day) {
        var date = day ? new Date(day + 'T12:00:00') : null;
        var shape = { day: 'numeric', month: 'short' };

        if (!date || isNaN(date)) {
            return '';
        }

        if (date.getFullYear() !== new Date().getFullYear()) {
            shape.year = 'numeric';
        }

        return date.toLocaleDateString(CFG.locale || undefined, shape);
    }

    // A note: its writer's first name and day over the text; while the
    // draft may change, the text edited in place, its × and the corner.
    function noteEl(note) {
        var card = el('div', 'wsf-note');
        var head = el('div', 'wsf-note-head');
        var text = el('textarea', 'wsf-note-text');

        card.setAttribute('data-note', note.id);
        head.appendChild(el('span', 'wsf-note-by', [note.by, noteDay(note.day)].filter(Boolean).join(' · ')));
        text.value = note.text;
        text.maxLength = 2000;
        text.setAttribute('aria-label', t('fl_note'));
        text.readOnly = !addable();
        text.addEventListener('input', function () {
            note.text = text.value;
            changed(false);
        });
        text.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.stopPropagation();
                text.blur();
                ui.viewport.focus({ preventScroll: true });
            }
        });
        card.appendChild(head);
        card.appendChild(text);

        if (addable()) {
            var remove = K.button('pg-icon-button pg-icon-button-sm wsf-note-remove', '', 'bi-x-lg', t('fl_note_remove'));
            var grip = el('span', 'wsf-note-grip');

            remove.addEventListener('click', function () { removeDecor('notes', note.id); });
            head.appendChild(remove);
            grip.setAttribute('title', t('fl_note_size'));
            card.appendChild(grip);
        }

        placeDecor(card, { x: note.x, y: note.y, w: note.w || NOTE_SIZE.w, h: note.h || NOTE_SIZE.h });

        return card;
    }

    // A moment's day as Y-m-d on the person's own clock. The ISO string would
    // give the UTC day, which east of Greenwich is still yesterday for the
    // first hours after midnight.
    function localDay(at) {
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };

        return at.getFullYear() + '-' + pad(at.getMonth() + 1) + '-' + pad(at.getDate());
    }

    // Note on the strip: a note in the middle of what the canvas shows,
    // signed with the person's first name and today; its text focused.
    function addNote() {
        var limit = (FL.limits && FL.limits.notes) || 200;

        if (!addable()) {
            return;
        }

        if (state.graph.notes.length >= limit) {
            K.toast(t('fl_too_many_notes', limit), 'warning');
            return;
        }

        var rect = ui.viewport.getBoundingClientRect();
        var middle = canvasPoint(rect.left + rect.width / 2, rect.top + rect.height / 2);
        var note = {
            id: decorId(state.graph.notes, 'note_'),
            text: '',
            x: coord(middle.x - NOTE_SIZE.w / 2),
            y: coord(middle.y - NOTE_SIZE.h / 2),
            w: NOTE_SIZE.w,
            h: NOTE_SIZE.h,
            by: String((BOOT.me && BOOT.me.name) || '').trim().split(/\s+/)[0] || '',
            day: localDay(new Date())
        };

        state.graph.notes.push(note);
        changed(true);
        focusDecor('[data-note="' + note.id + '"] .wsf-note-text');
    }

    function focusDecor(selector) {
        var field = ui.layer.querySelector(selector);

        if (field) {
            field.focus({ preventScroll: true });
        }
    }

    // A frame: its head with the fold, the name edited in place, the count
    // of its boxes and its ×; folded, the head alone.
    function frameEl(frame) {
        var box = el('div', 'wsf-frame' + (frame.folded ? ' wsf-frame-folded' : ''));
        var head = el('div', 'wsf-frame-head');
        var name = el('input', 'wsf-frame-name');
        var count = frameInside(frame).length;
        var fold = K.button('pg-icon-button pg-icon-button-sm wsf-frame-fold', '', frame.folded ? 'bi-chevron-right' : 'bi-chevron-down', t(frame.folded ? 'fl_frame_open' : 'fl_frame_fold'));

        box.setAttribute('data-frame', frame.id);
        fold.setAttribute('aria-expanded', frame.folded ? 'false' : 'true');
        fold.disabled = !addable();
        fold.addEventListener('click', function () {
            frame.folded = !frame.folded;
            changed(true);
            focusDecor('[data-frame="' + frame.id + '"] .wsf-frame-fold');
        });
        name.type = 'text';
        name.value = frame.name;
        name.maxLength = 160;
        name.placeholder = t('fl_frame');
        name.setAttribute('aria-label', t('fl_frame_name'));
        name.readOnly = !addable();
        name.addEventListener('input', function () {
            frame.name = name.value;
            changed(false);
        });
        name.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') || (event.key === 'Escape')) {
                event.preventDefault();
                event.stopPropagation();
                name.blur();
                ui.viewport.focus({ preventScroll: true });
            }
        });
        head.appendChild(fold);
        head.appendChild(name);
        head.appendChild(el('span', 'pg-text-meta wsf-frame-count', (count === 1) ? t('fl_boxes_count_one') : t('fl_boxes_count', count)));

        if (addable()) {
            var remove = K.button('pg-icon-button pg-icon-button-sm wsf-frame-remove', '', 'bi-x-lg', t('fl_frame_remove'));

            remove.addEventListener('click', function () { removeDecor('frames', frame.id); });
            head.appendChild(remove);
        }

        box.appendChild(head);
        placeDecor(box, frame, frame.folded ? FRAME_ROW : 0);

        return box;
    }

    // Frame in the tools of several boxes: a frame round them, its name
    // focused; one undo step.
    function frameBoxes() {
        var nodes = canvas.chosen().map(nodeById).filter(Boolean);
        var limit = (FL.limits && FL.limits.frames) || 30;

        if (!addable() || (nodes.length < 2)) {
            return;
        }

        if (state.graph.frames.length >= limit) {
            K.toast(t('fl_too_many_frames', limit), 'warning');
            return;
        }

        var frame = Object.assign({ id: decorId(state.graph.frames, 'frame_'), name: '', folded: false }, frameRound(nodes));

        state.graph.frames.push(frame);
        canvas.choose([]);
        changed(true);
        announce(t('fl_frame_added'));
        focusDecor('[data-frame="' + frame.id + '"] .wsf-frame-name');
    }

    // The rectangle round boxes, with room for the frame's head.
    function frameRound(nodes) {
        var left = Math.min.apply(null, nodes.map(function (node) { return node.x; })) - FRAME_PAD.side;
        var top = Math.min.apply(null, nodes.map(function (node) { return node.y; })) - FRAME_PAD.top;
        var right = Math.max.apply(null, nodes.map(function (node) { return node.x + BOX_W; })) + FRAME_PAD.side;
        var bottom = Math.max.apply(null, nodes.map(function (node) { return node.y + BOX_H; })) + FRAME_PAD.bottom;

        return { x: coord(left), y: coord(top), w: Math.round(right - left), h: Math.round(bottom - top) };
    }

    // Tidy on the strip: the boxes placed again by the server's layout
    // (ws_flow_tidy(): columns, or rows top to bottom, by the longest way
    // in), or only the boxes chosen when there are several; frames drawn
    // again round their boxes, notes left. One undo step; the whole flow
    // is fitted after. With switched (the layout just changed), the whole
    // flow, and the switch is that step even when no box moves.
    function tidy(event, switched) {
        var flow = state.flow;
        var button = ui.tidy;
        var chosen = switched ? [] : canvas.chosen();

        if (!addable() || state.tidying) {
            return;
        }

        state.tidying = true;

        if (button) {
            button.disabled = true;
        }
        K.api('ws_flow_tidy', { flow_id: flow.id, graph: draftOf(), chosen: chosen }).then(function (data) {
            if ((state.flow !== flow) || !addable()) {
                return;
            }

            if (!tidyPlaces(state.graph, data.places || {}) && !switched) {
                announce(t('fl_tidy_none'));
                return;
            }

            changed(true);

            if (chosen.length < 2) {
                fit();
            }

            layoutMark();
            announce(t(switched ? (laidDown() ? 'fl_layout_down_now' : 'fl_layout_right_now') : 'fl_tidied'));
        }).catch(function (error) {
            // The layout chosen stays; the boxes keep their places.
            if (switched && (state.flow === flow)) {
                changed(true);
            }

            K.toast(error.message, 'danger');
        }).then(function () {
            state.tidying = false;

            if (button) {
                button.disabled = false;
            }
        });
    }

    // Tidy's places (id => [x, y]) put on the boxes of graph: each frame
    // drawn again round the boxes it held before, its name and fold kept; a
    // frame holding none stays. Answers how many boxes moved.
    function tidyPlaces(graph, places) {
        var held = graph.frames.map(function (frame) { return framedIn(frame, graph.nodes); });
        var moved = 0;

        graph.nodes.forEach(function (node) {
            var place = places[node.id];

            if (place && ((node.x !== place[0]) || (node.y !== place[1]))) {
                node.x = coord(place[0]);
                node.y = coord(place[1]);
                moved++;
            }
        });

        graph.frames.forEach(function (frame, index) {
            if (held[index].length) {
                Object.assign(frame, frameRound(held[index]));
            }
        });

        return moved;
    }

    // The map's choice kept in this browser: 'on', 'off', or '' to show it
    // from MAP.boxes boxes up.
    function mapChosen() {
        try {
            var kept = window.localStorage.getItem(MAP_KEY);

            return ((kept === 'on') || (kept === 'off')) ? kept : '';
        } catch (error) {
            return '';
        }
    }

    function mapShown() {
        if (!ui.map || state.embed || state.outline || !state.flow || !state.graph) {
            return false;
        }

        return state.mapChoice ? (state.mapChoice === 'on') : (state.graph.nodes.length >= MAP.boxes);
    }

    // Map on the strip: the map shown or hidden, the choice kept.
    function mapToggle() {
        state.mapChoice = mapShown() ? 'off' : 'on';

        try {
            window.localStorage.setItem(MAP_KEY, state.mapChoice);
        } catch (error) {
            // Not kept: the map follows the count of boxes next time.
        }

        drawMap();
    }

    // The map drawn once the view or the boxes settle (one frame later).
    function mapLater() {
        if (ui.map && !state.mapFrame) {
            state.mapFrame = window.requestAnimationFrame ? window.requestAnimationFrame(drawMap) : window.setTimeout(drawMap, 16);
        }
    }

    function drawMap() {
        state.mapFrame = 0;

        if (!ui.map) {
            return;
        }

        var shown = mapShown();

        ui.map.classList.toggle('d-none', !shown);

        if (ui.mapButton) {
            stripPressed(ui.mapButton, shown);
        }

        if (!shown) {
            return;
        }

        var rect = ui.viewport.getBoundingClientRect();
        var away = state.foldedAway || {};
        var drawn = mapDrawing(state.graph.nodes.filter(function (node) { return !away[node.id]; }), state.view, { w: rect.width, h: rect.height });

        K.clear(ui.mapBoxes);
        drawn.boxes.forEach(function (box) {
            var block = el('span', 'wsf-map-box');

            placeDecor(block, box);
            ui.mapBoxes.appendChild(block);
        });
        placeDecor(ui.mapView, drawn.view);
        ui.map.mapDrawing = drawn;
    }

    // The map's drawing: the boxes and the part of the canvas the viewport
    // shows (port: its width and height in px at view v) scaled into the
    // card, MAP.pad px clear; a canvas point p is at { x: x + p.x * k,
    // y: y + p.y * k } on the card.
    function mapDrawing(nodes, v, port) {
        var seen = { x: -v.x / v.k, y: -v.y / v.k, w: port.w / v.k, h: port.h / v.k };
        var left = seen.x;
        var top = seen.y;
        var right = seen.x + seen.w;
        var bottom = seen.y + seen.h;

        nodes.forEach(function (node) {
            left = Math.min(left, node.x);
            top = Math.min(top, node.y);
            right = Math.max(right, node.x + BOX_W);
            bottom = Math.max(bottom, node.y + BOX_H);
        });

        var k = Math.min((MAP.w - 2 * MAP.pad) / Math.max(1, right - left), (MAP.h - 2 * MAP.pad) / Math.max(1, bottom - top));
        var x = (MAP.w - (right - left) * k) / 2 - left * k;
        var y = (MAP.h - (bottom - top) * k) / 2 - top * k;
        var at = function (item) {
            return { x: Math.round(x + item.x * k), y: Math.round(y + item.y * k), w: Math.max(2, Math.round(item.w * k)), h: Math.max(2, Math.round(item.h * k)) };
        };

        return {
            k: k,
            x: x,
            y: y,
            boxes: nodes.map(function (node) { return at({ x: node.x, y: node.y, w: BOX_W, h: BOX_H }); }),
            view: at(seen)
        };
    }

    // A press or drag on the map puts the point under the pointer in the
    // middle of the canvas.
    function mapPress(event) {
        if ((event.button !== 0) || !ui.map.mapDrawing) {
            return;
        }

        event.preventDefault();
        ui.map.setPointerCapture(event.pointerId);
        mapMove(event);
    }

    function mapMove(event) {
        var drawn = ui.map.mapDrawing;

        if (!drawn || !ui.map.hasPointerCapture || !ui.map.hasPointerCapture(event.pointerId)) {
            return;
        }

        var card = ui.map.getBoundingClientRect();
        var port = ui.viewport.getBoundingClientRect();
        var v = state.view;

        v.x = port.width / 2 - (event.clientX - card.left - ui.map.clientLeft - drawn.x) / drawn.k * v.k;
        v.y = port.height / 2 - (event.clientY - card.top - ui.map.clientTop - drawn.y) / drawn.k * v.k;
        applyView();
    }

    // A note's or frame's × (a frame's boxes stay); one undo step.
    function removeDecor(part, id) {
        state.graph[part] = state.graph[part].filter(function (item) { return item.id !== id; });
        changed(true);
        ui.viewport.focus({ preventScroll: true });
    }

    // A press on a note (moved), its corner (resized) or a frame's head
    // (moved with its boxes), while the draft may change.
    function decorPress(event, drag) {
        var target = event.target;
        var grip = target.closest('.wsf-note-grip');
        var card = target.closest('.wsf-note[data-note]');
        var head = target.closest('.wsf-frame-head');

        if ((!card && !head) || !addable() || (event.button === 1)) {
            return;
        }

        drag.start = canvasPoint(event.clientX, event.clientY);
        event.preventDefault();

        if (card) {
            drag.note = noteById(card.getAttribute('data-note'));
            drag.node = card;
            drag.kind = grip ? 'note-size' : 'note';
            drag.from = { x: drag.note.x, y: drag.note.y, w: drag.note.w || NOTE_SIZE.w, h: drag.note.h || NOTE_SIZE.h };
            return;
        }

        drag.frame = frameById(head.parentNode.getAttribute('data-frame'));
        drag.node = head.parentNode;
        drag.kind = 'frame';
        drag.from = { x: drag.frame.x, y: drag.frame.y };
        drag.inside = frameInside(drag.frame).map(function (node) { return { item: node, x: node.x, y: node.y }; });
    }

    function decorDrag(event, drag) {
        if ((drag.kind !== 'note') && (drag.kind !== 'note-size') && (drag.kind !== 'frame')) {
            return false;
        }

        var point = canvasPoint(event.clientX, event.clientY);
        var dx = point.x - drag.start.x;
        var dy = point.y - drag.start.y;

        if (drag.kind === 'note-size') {
            drag.note.w = Math.max(NOTE_SIZE.minW, Math.round(snap(drag.from.w + dx)));
            drag.note.h = Math.max(NOTE_SIZE.minH, Math.round(snap(drag.from.h + dy)));
            placeDecor(drag.node, drag.note);
        } else if (drag.kind === 'note') {
            drag.note.x = coord(drag.from.x + dx);
            drag.note.y = coord(drag.from.y + dy);
            drag.note.w = drag.from.w;
            drag.note.h = drag.from.h;
            placeDecor(drag.node, drag.note);
        } else {
            drag.frame.x = coord(drag.from.x + dx);
            drag.frame.y = coord(drag.from.y + dy);
            placeDecor(drag.node, drag.frame, drag.frame.folded ? FRAME_ROW : 0);
            drag.inside.forEach(function (one) {
                one.item.x = coord(one.x + (drag.frame.x - drag.from.x));
                one.item.y = coord(one.y + (drag.frame.y - drag.from.y));
                place(ui.boxes.querySelector('[data-node="' + one.item.id + '"]'), one.item);
            });
            drawEdges();
        }

        return true;
    }

    // The drag let go: a note or frame moved is one undo step.
    function decorRelease(drag) {
        if ((drag.kind !== 'note') && (drag.kind !== 'note-size') && (drag.kind !== 'frame')) {
            return false;
        }

        if (drag.moved) {
            changed(false, true);
            drawSeveral();
        } else if (drag.kind === 'note') {
            focusDecor('[data-note="' + drag.note.id + '"] .wsf-note-text');
        }

        return true;
    }

    // The core chose several boxes (several() of the core; [] when they
    // went): the panel closes while they are chosen, their tools show.
    function severalChosen(ids) {
        if (ids.length) {
            state.selected = null;
            state.tap = null;
        }

        drawSettings();
        drawSeveral();
    }

    // The ids the copy keys act on: the boxes chosen, else the box selected.
    function chosenIds() {
        var ids = canvas.chosen();

        if (ids.length) {
            return ids;
        }

        return (state.selected && (state.selected.type === 'node') && nodeById(state.selected.id)) ? [state.selected.id] : [];
    }

    // The tools under several boxes chosen: how many, Duplicate, Copy and
    // Delete; Copy alone while the draft cannot change.
    function drawSeveral() {
        if (!ui.several) {
            return;
        }

        var nodes = canvas.chosen().map(nodeById).filter(Boolean);

        K.clear(ui.several);
        ui.several.classList.toggle('d-none', (nodes.length < 2) || !!state.embed || !!state.outline);

        if (nodes.length < 2) {
            return;
        }

        var tool = function (key, icon, action) {
            var button = K.lookButton('pg-button pg-button-ghost pg-button-sm', t(key), icon);

            button.addEventListener('click', action);
            ui.several.appendChild(button);
        };

        ui.several.appendChild(el('span', 'pg-text-meta wsf-several-count', (nodes.length === 1) ? t('fl_boxes_count_one') : t('fl_boxes_count', nodes.length)));

        if (addable()) {
            tool('fl_duplicate', 'bi-copy', duplicateBoxes);
        }

        tool('fl_copy', 'bi-clipboard', copyBoxes);

        if (addable()) {
            tool('fl_frame', 'bi-bounding-box', frameBoxes);
            tool('fl_delete_boxes', 'bi-trash', removeSeveral);
        }

        ui.several.style.left = Math.min.apply(null, nodes.map(function (node) { return node.x; })) + 'px';
        ui.several.style.top = (Math.max.apply(null, nodes.map(function (node) { return node.y; })) + BOX_H + 12) + 'px';
    }

    // Boxes added from a clip (Duplicate, Paste): new ids, their arrows and
    // threads among them, chosen; one undo step. A start box is left out of
    // a flow that has one; a kind not offered here (another version, a
    // member's flow) is left out too.
    function addClip(clip, dx, keep, done) {
        clip.nodes = clip.nodes.filter(function (node) { return KINDS[node.kind] && memberKind(node.kind); });

        var made = pasteClip(clip, state.graph.nodes, { keep: keep, start: !!startNode(), dx: dx });
        var limits = FL.limits || {};

        if (made.skipped) {
            K.toast(t('fl_paste_no_start'), 'secondary');
        }

        if (!made.nodes.length) {
            return;
        }

        if (state.graph.nodes.length + made.nodes.length > (limits.nodes || 100)) {
            K.toast(t('fl_too_many_boxes', limits.nodes || 100), 'warning');
            return;
        }

        state.graph.nodes = state.graph.nodes.concat(made.nodes);
        state.graph.edges = state.graph.edges.concat(made.edges);

        if (made.nodes.length > 1) {
            state.selected = null;
            canvas.choose(made.nodes.map(function (node) { return node.id; }));
            drawSettings();
        } else {
            state.selected = { type: 'node', id: made.nodes[0].id };
        }

        changed(true);
        focusSelected();

        if (made.nodes.length > 1) {
            ui.viewport.focus({ preventScroll: true });
        }

        announce((made.nodes.length === 1) ? t(done[0]) : t(done[1], made.nodes.length));
    }

    // Duplicate (Ctrl+D): the boxes chosen with the arrows and threads
    // among them, right of them; one box as ⋯ › Duplicate makes it.
    function duplicateBoxes() {
        var ids = chosenIds();

        if (!addable() || !ids.length) {
            return;
        }

        if (ids.length === 1) {
            duplicateNode(nodeById(ids[0]));
            return;
        }

        var clip = clipOf(state.graph.nodes, state.graph.edges, ids);
        var xs = clip.nodes.map(function (node) { return node.x; });

        addClip(clip, Math.max.apply(null, xs) + BOX_W + GRID * 2 - Math.min.apply(null, xs), true, ['fl_duplicated_boxes_one', 'fl_duplicated_boxes']);
    }

    // Copy (Ctrl+C): the boxes chosen kept in the browser, with the flow
    // they came from, so they may be pasted here or into another flow.
    function copyBoxes() {
        var ids = chosenIds();

        if (!ids.length || !state.flow) {
            return false;
        }

        var clip = clipOf(state.graph.nodes, state.graph.edges, ids);

        clip.flow = state.flow.id;

        try {
            window.localStorage.setItem(CLIP_KEY, JSON.stringify(clip));
        } catch (error) {
            K.toast(t('fl_copy_failed'), 'warning');
            return true;
        }

        var copied = (ids.length === 1) ? t('fl_copied_one') : t('fl_copied', ids.length);

        K.toast(copied, 'secondary');
        announce(copied);

        return true;
    }

    // Paste (Ctrl+V): the boxes copied, at their place or a row lower; a
    // thread read from a box not copied stays only in the flow it came from.
    function pasteBoxes() {
        var clip = null;

        try {
            clip = JSON.parse(window.localStorage.getItem(CLIP_KEY) || 'null');
        } catch (error) {
            clip = null;
        }

        if (!addable() || !clip || !Array.isArray(clip.nodes) || !Array.isArray(clip.edges)) {
            return false;
        }

        addClip(clip, 0, clip.flow === state.flow.id, ['fl_pasted_one', 'fl_pasted']);

        return true;
    }

    // Delete with several boxes chosen: they go with their arrows, and the
    // values the other boxes read from them; one undo step.
    function removeSeveral() {
        var ids = canvas.chosen();

        if (!addable() || !ids.length) {
            return;
        }

        state.graph.nodes = state.graph.nodes.filter(function (node) { return ids.indexOf(node.id) === -1; });
        state.graph.edges = state.graph.edges.filter(function (edge) { return (ids.indexOf(edge.from) === -1) && (ids.indexOf(edge.to) === -1); });
        ids.forEach(dropValuesOf);
        state.problems = state.problems.filter(function (problem) { return (problem.edge === null) || (problem.edge === undefined); });
        state.selected = null;
        canvas.choose([]);
        changed(true);
        announce((ids.length === 1) ? t('fl_removed_boxes_one') : t('fl_removed_boxes', ids.length));
        ui.viewport.focus({ preventScroll: true });
    }

    // The arrow keys with several boxes chosen: they move together.
    function moveSeveral(dx, dy) {
        canvas.chosen().map(nodeById).filter(Boolean).forEach(function (item) {
            item.x = coord(item.x + dx);
            item.y = coord(item.y + dy);
            place(ui.boxes.querySelector('[data-node="' + item.id + '"]'), item);
        });
        drawEdges();
        drawSeveral();
        changed(false);
    }

    // An arrow or a thread chosen: the same head, no tabs.
    function sideEdge(index) {
        var edge = state.graph.edges[index];
        var name = el('span', '', nameOf(nodeById(edge.from)) + ' › ' + nameOf(nodeById(edge.to)));
        var items = state.edit ? [[t('fl_remove_arrow'), 'bi-trash', function () { removeSelected({ type: 'edge', id: index }); }]] : [];

        ui.side.appendChild(sideHead(sideTile('', 'bi-arrow-right'), t('fl_arrow'), name, items));
        ui.side.appendChild(edgeForm(index));
    }

    function sideThread(thread) {
        var items = (state.edit && !state.run) ? [[t('fl_thread_remove'), 'bi-trash', function () { removeSelected({ type: 'thread', id: threadKey(thread) }); }]] : [];

        ui.side.appendChild(sideHead(sideTile('', 'bi-bezier2'), t('fl_thread_one'), el('span', '', thread.label), items));
        ui.side.appendChild(threadForm(thread));
    }

    // A control drawn again takes the focus back: state.refocus names it by
    // its data-refocus, or names several, space-separated, tried in turn
    // (one hidden or disabled is passed over).
    function refocus() {
        if (!state.refocus) {
            return;
        }

        var keys = state.refocus.split(' ');

        state.refocus = '';

        for (var i = 0; i < keys.length; i++) {
            var key = '[data-refocus="' + keys[i] + '"]';
            // The page's back arrow sits outside the root, in the breadcrumb strip.
            var target = keys[i] ? (ui.root.querySelector(key) || document.querySelector('#ws-view-back' + key)) : null;

            if (target && !target.disabled && target.getClientRects().length) {
                target.focus();
                return;
            }
        }
    }

    // A live flow runs its published version while the draft is changed;
    // only a flow never published runs nothing yet.
    function flowHelp() {
        var flow = state.flow;

        return (flow && (flow.status === 'live') && (flow.version > 0)) ? t('fl_flow_help_live') : t('fl_flow_help');
    }

    // The flow's home channel; a role-3 member's own flow has none, said in
    // its place. With the Workspace off there are no channels to choose
    // from: no field, and a home chosen earlier stays as it is.
    function homeField(box) {
        if (FL.workspace === false) {
            return;
        }

        if (memberOwn()) {
            box.appendChild(field(t('fl_home'), el('p', 'small fg-secondary mb-0', t('fl_member_no_home'))));
            return;
        }

        // "Only you" is the owner's to read; somebody the flow is shared with
        // reads that it has no home.
        var channels = [[0, state.flow.manage ? t('fl_home_none') : t('fl_home_none_other')]];

        (BOOT.channels || []).forEach(function (channel) {
            if (((channel.kind === 'public') || (channel.kind === 'private')) && !channel.archived) {
                channels.push([channel.id, '#' + channel.name]);
            }
        });

        // A home the person does not read (a flow shared with them) is named
        // as such rather than shown as no home at all.
        if (state.flow.channel_id && !channels.some(function (option) { return option[0] === state.flow.channel_id; })) {
            channels.push([state.flow.channel_id, t('fl_share_hidden')]);
        }

        var home = K.select(channels, state.flow.channel_id || 0);

        // The home decides who may run the flow: its owner moves it, a person
        // the flow is shared with at edit does not.
        home.disabled = !state.flow.manage;
        home.addEventListener('change', function () {
            var id = parseInt(home.value, 10) || 0;
            var named = (BOOT.channels || []).filter(function (channel) { return channel.id === id; })[0];

            state.flow.channel_id = id;
            // The list's Home channel column names it as the server would:
            // a channel the person does not read is not named.
            state.flow.channel_name = named ? named.name : '';
            changed(false);
        });
        box.appendChild(field(t('fl_home'), home, (state.edit && !state.flow.manage) ? t('fl_home_owner_only') : t('fl_home_help')));
    }

    // "Leaving the flow" in the name's window: rules "if this happens, the
    // run ends", each an event that names a person or a record (FL.leave);
    // a run about the same contact or record then ends as left
    // (flow_leave.php). Kept on the graph, so published with a version.
    function leaveField(box) {
        var offered = FL.leave || [];
        var limit = (FL.limits && FL.limits.leave) || 10;
        var part = el('div', 'wsf-leave mb-5');
        var named = {};

        if (!state.graph.leave) {
            state.graph.leave = [];
        }

        if (!offered.length && !state.graph.leave.length) {
            return;
        }

        offered.forEach(function (pair) { named[pair[0]] = pair[1]; });

        function draw() {
            var rules = state.graph.leave;
            var taken = rules.map(function (rule) { return rule.event; });

            K.clear(part);
            part.appendChild(el('h3', 'wsf-side-sub', t('fl_exit')));
            part.appendChild(el('p', 'pg-text-meta fg-secondary mb-2', t('fl_exit_help')));

            rules.forEach(function (rule, index) {
                var row = el('div', 'wsf-link-row');

                row.appendChild(K.icon('bi-box-arrow-right'));
                row.appendChild(el('span', 'flex-grow-1', named[rule.event] || rule.event));

                if (state.edit) {
                    var remove = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('fl_exit_remove', named[rule.event] || rule.event));

                    remove.addEventListener('click', function () {
                        state.graph.leave.splice(index, 1);
                        changed(true);
                        draw();
                        (part.querySelector('select') || part).focus();
                    });
                    row.appendChild(remove);
                }

                part.appendChild(row);
            });

            if (state.edit && (rules.length < limit)) {
                var free = offered.filter(function (pair) { return taken.indexOf(pair[0]) < 0; });
                var group = el('div', 'wsf-link-add');
                var pick = K.select([['', t('fl_exit_pick')]].concat(free), '');
                var add = K.button('pg-button pg-button-ghost pg-button-sm', t('fl_exit_add'), 'bi-plus-lg');

                pick.className = 'pg-input pg-input-sm wsf-connect';
                pick.setAttribute('aria-label', t('fl_exit_pick'));
                add.addEventListener('click', function () {
                    if (!pick.value) {
                        pick.focus();
                        return;
                    }

                    state.graph.leave.push({ event: pick.value });
                    changed(true);
                    announce(t('fl_exit_added', named[pick.value] || pick.value));
                    draw();
                    part.querySelector('select').focus();
                });
                group.appendChild(pick);
                group.appendChild(add);
                part.appendChild(group);
            }

            if ((state.flow.left_30 !== null) && (state.flow.left_30 !== undefined)) {
                part.appendChild(el('p', 'pg-text-meta fg-secondary mt-2 mb-0', t('fl_exit_count', state.flow.left_30)));
            }
        }

        part.tabIndex = -1;
        draw();
        box.appendChild(part);
    }

    // A box's settings; the outline adds its connections, Try and Remove
    // under them, the right panel has tabs and a menu for those (settingsOnly).
    function nodeForm(node, settingsOnly) {
        var box = el('div', 'wsf-form');
        var config = node.config;

        var titled = (node.kind === 'task') || (node.kind === 'task_open') || (node.kind === 'approval');
        var title = textInput(rawTitle(node), titled ? 200 : 160, function (value) {
            if (titled) {
                config.title = value;
            }

            node.label = value.slice(0, 160);
            refreshNode(node);
        });

        title.setAttribute('data-refocus', 'title-' + node.id);

        // The quick setup makes a start box with no title of its own.
        if (!settingsOnly || !KINDS[node.kind] || (KINDS[node.kind].group !== 'start')) {
            box.appendChild(field(t('fl_title'), title));
        }

        if (node.kind === 'manual') {
            var subject = K.select([['', t('fl_subject_none')]].concat((FL.subjects || []).map(function (item) { return [item.key, item.label]; })), config.subject || '');

            subject.addEventListener('change', function () {
                config.subject = subject.value;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_subject'), subject, t('fl_subject_help')));
        }

        if (node.kind === 'task') {
            taskFields(box, node);
        }

        if (node.kind === 'post') {
            postFields(box, node);
        }

        if (node.kind === 'email') {
            emailFields(box, node);
        }

        if (node.kind === 'sms') {
            smsFields(box, node);
        }

        if (node.kind === 'whatsapp') {
            whatsappFields(box, node);
        }

        if (node.kind === 'notify') {
            notifyFields(box, node);
        }

        if (node.kind === 'task_open') {
            taskOpenFields(box, node);
        }

        if ((node.kind === 'webhook') || (node.kind === 'web_check')) {
            urlFields(box, node);
        }

        if (node.kind === 'task_digest') {
            digestFields(box, node);
        }

        if (node.kind === 'report') {
            reportFields(box, node);
        }

        if (node.kind === 'checkin') {
            checkinFields(box, node);
        }

        if (node.kind === 'start_action') {
            startFields(box, node);
        }

        if (node.kind === 'change') {
            changeFields(box, node);
        }

        if (node.kind === 'lead') {
            leadFields(box, node);
        }

        if (node.kind === 'mcp') {
            mcpFields(box, node);
        }

        if ((node.kind === 'row_add') || (node.kind === 'row_set')) {
            rowWriteFields(box, node);
        }

        if (node.kind === 'row_get') {
            rowGetFields(box, node);
        }

        if (node.kind === 'rows_get') {
            rowsGetFields(box, node);
        }

        if (node.kind === 'record_get') {
            recordGetFields(box, node);
        }

        if (node.kind === 'records_find') {
            recordsFindFields(box, node);
        }

        if (node.kind === 'list_records') {
            recordsFields(box, node);
        }

        if (node.kind === 'contact_group') {
            contactGroupFields(box, node);
        }

        if (node.kind === 'ai') {
            aiFields(box, node);
        }

        if (node.kind === 'write_post') {
            postBoxFields(box, node);
        }

        if (node.kind === 'agent') {
            agentFields(box, node);
        }

        // The Job part; the side panel shows the Outputs part on a tab of
        // its own.
        if (node.kind === 'assist') {
            assistFields(box, node);

            if (!settingsOnly) {
                assistPermissions(box, node);
                assistLimits(box, node);
                box.appendChild(assistOutputs());
            }
        }

        if (node.kind === 'condition') {
            conditionFields(box, node);
        }

        if (node.kind === 'split') {
            splitFields(box, node);
        }

        if (node.kind === 'set_variable') {
            setVariableFields(box, node);
        }

        if (node.kind === 'delay') {
            delayFields(box, node);
        }

        if (node.kind === 'constants') {
            constantsFields(box, node);
        }

        if (node.kind === 'value') {
            derivedFields(box, node);
        }

        if (node.kind === 'start_flow') {
            chainFields(box, node);
        }

        if (node.kind === 'for_each') {
            loopFields(box, node);
        }

        if (node.kind === 'for_each_end') {
            loopEndFields(box, node);
        }

        if (node.kind === 'approval') {
            approvalFields(box, node);
        }

        retryFields(box, node);
        hoursFields(box, node);

        if (node.kind === 'schedule') {
            scheduleFields(box, node);
        }

        if (node.kind === 'event') {
            eventFields(box, node);
        }

        if (node.kind === 'join') {
            channelField(box, node, t('fl_join_channel'), t('fl_join_any'), 'any');
        }

        if (node.kind === 'mention') {
            mentionFields(box, node);
        }

        if (node.kind === 'row') {
            rowFields(box, node);
        }

        if (node.kind === 'no_order') {
            noOrderFields(box, node);
        }

        if (node.kind === 'web') {
            webFields(box, node);
            webAddressField(box);
        }

        if (KINDS[node.kind] && (KINDS[node.kind].group === 'start')) {
            tellField(box, node);
        }

        if (state.edit && !settingsOnly) {
            // Only the owner: the box is looked at with their rights; an
            // assistant's job is tried on its first records (workspace_flow_assist_trial.js).
            if (state.flow && state.flow.manage && (node.kind === 'assist') && window.PGWsFlowAssistTrial) {
                window.PGWsFlowAssistTrial.draw(box, node, { K: K, flow: state.flow, flush: flush, toJob: function () { box.scrollIntoView({ block: 'start' }); } });
            } else if (state.flow && state.flow.manage) {
                tryField(box, node);
            }

            box.appendChild(connections(node));

            var remove = K.lookButton('pg-button pg-button-danger pg-button-sm', t('fl_remove_box'), 'bi-trash');
            remove.addEventListener('click', function () { removeSelected({ type: 'node', id: node.id }); });
            box.appendChild(remove);
        }

        return box;
    }

    // What the box would do, asked of the server (ws_flow_box_try) without
    // anything being sent or written: the draft is saved first, since the
    // server tries the box as the draft keeps it. The runs to read the
    // {{node.*}} values from are listed when the list is first opened.
    function tryField(box, node) {
        var flow = state.flow;
        var wrap = el('div', 'wsf-try border-top pt-5 mb-5');
        var runs = K.select([['0', t('fl_try_no_run')]], '0');
        var go = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_try'), 'bi-eye');
        var out = el('div', 'wsf-try-out small mt-3');
        var listed = false;

        go.title = t('fl_try_help');
        out.setAttribute('aria-live', 'polite');

        runs.addEventListener('focus', function () {
            if (listed) {
                return;
            }

            listed = true;
            K.api('ws_flow_runs_list', { flow_id: flow.id, before_id: 0 }).then(function (data) {
                (data.runs || []).forEach(function (run) {
                    var option = document.createElement('option');

                    option.value = String(run.id);
                    option.textContent = t('fl_try_run_item', run.id, runWord(run.status));
                    runs.appendChild(option);
                });
            }).catch(function () {
                listed = false;
            });
        });

        go.addEventListener('click', function () {
            go.disabled = true;
            out.textContent = '';

            flush().then(function () {
                return K.api('ws_flow_box_try', { flow_id: flow.id, node_id: node.id, run_id: Number(runs.value) || 0 });
            }).then(function (data) {
                drawTry(out, data.try || {}, node);
            }).catch(function (error) {
                out.appendChild(el('div', 'fg-danger', (error && error.message) || t('error_generic')));
            }).then(function () {
                go.disabled = false;
            });
        });

        wrap.appendChild(field(t('fl_try_run'), runs, t('fl_try_help')));
        wrap.appendChild(go);
        wrap.appendChild(out);
        box.appendChild(wrap);
    }

    // The answer of ws_flow_box_try in words: what the box would do, why it
    // would fail, its texts filled in, the values left empty, its next times
    // and the arrow it would leave on.
    function drawTry(out, tried, node) {
        if (tried.said) {
            out.appendChild(el('div', 'fw-semibold text-break', tried.said));
        }

        if (tried.refusal) {
            out.appendChild(el('div', 'fg-danger', t('fl_try_fails', tried.refusal)));
        }

        // A field left empty draws no box.
        (tried.texts || []).filter(function (text) { return text.text; }).forEach(function (text) {
            var shown = el('div', 'border rounded-4 p-3 mt-1 text-break', whereSaid(node, text.text));

            shown.style.whiteSpace = 'pre-wrap';
            out.appendChild(shown);
        });

        if ((tried.empty || []).length) {
            out.appendChild(el('div', 'fg-secondary mt-1', t('fl_try_empty', tried.empty.join(', '))));
        }

        if ((tried.next || []).length) {
            out.appendChild(el('div', 'mt-1', t('fl_try_next', tried.next.join(' · '))));
        }

        if (tried.outcome && OUTCOMES[tried.outcome]) {
            out.appendChild(el('div', 'fg-secondary mt-1', t('fl_try_outcome', t(OUTCOMES[tried.outcome]))));
        }
    }

    function taskFields(box, node) {
        var config = node.config;
        var options = [['people', t('fl_assign_people')], ['creator', t('fl_assign_creator')], ['event_person', t('fl_assign_event_person')],
            ['department_lead', t('tpl_assign_lead')], ['none', t('tpl_assign_none')]];

        (BOOT.departments || []).forEach(function (department) {
            options.push(['department:' + department.id, t('tpl_assign_dept', department.name)]);
        });

        var current = (config.assignees && config.assignees.length) ? 'people' : (config.assign || 'none');

        if (!options.some(function (option) { return option[0] === current; })) {
            options.push([current, ruleLabel(current)]);
        }

        var who = K.select(options, current);
        var people = el('div', 'wsf-people mt-3');

        // The team's ticks are built once "The people I pick" is chosen: a
        // box given by a rule does not carry one tick per member in the DOM.
        var showPeople = function () {
            if (!people.firstChild) {
                peopleList(node, people);
            }
        };

        if (current === 'people') {
            showPeople();
        } else {
            people.classList.add('d-none');
        }

        // "The person the event names" asks who gets the task when the event
        // names nobody on the team; the publish check requires one.
        var fallback = el('div', 'wsf-people mt-3');
        var showFallback = function () {
            if (!fallback.firstChild) {
                fallback.appendChild(el('div', 'pg-field-label', t('fl_assign_fallback')));
                peopleList(node, fallback, 'fallback', 20, t('fl_assign_fallback'));
                fallback.appendChild(el('div', 'pg-field-help', t('fl_assign_fallback_help')));
            }
        };

        if (current === 'event_person') {
            showFallback();
        } else {
            fallback.classList.add('d-none');
        }

        who.addEventListener('change', function () {
            people.classList.toggle('d-none', who.value !== 'people');
            fallback.classList.toggle('d-none', who.value !== 'event_person');

            if (who.value === 'people') {
                config.assign = '';
                showPeople();
            } else {
                config.assign = who.value;
                config.assignees = [];
                Array.prototype.forEach.call(people.querySelectorAll('input[type="checkbox"]'), function (check) { check.checked = false; });
            }

            if (who.value === 'event_person') {
                config.fallback = config.fallback || [];
                showFallback();
            } else {
                config.fallback = [];
                Array.prototype.forEach.call(fallback.querySelectorAll('input[type="checkbox"]'), function (check) { check.checked = false; });
            }

            refreshNode(node);
        });

        var whoField = field(t('fl_assign'), who, t('fl_assign_help'));

        whoField.appendChild(people);
        whoField.appendChild(fallback);
        box.appendChild(whoField);

        var due = el('input', 'pg-input pg-input-sm wsf-number');

        due.type = 'number';
        due.min = '0';
        due.max = '3650';
        due.step = '1';
        due.value = (config.due_in === '' || config.due_in === undefined || config.due_in === null) ? '' : String(config.due_in);
        due.addEventListener('input', function () {
            config.due_in = (due.value === '') ? '' : clamp(parseInt(due.value, 10) || 0, 0, 3650);
            refreshNode(node);
        });
        box.appendChild(field(t('fl_due_in'), due, t('fl_due_help')));

        // Hours the box waits for its task before it leaves on timeout
        // (ws_flow_timeout_hours()); the task itself stays open.
        var timeout = el('input', 'pg-input pg-input-sm wsf-number');

        timeout.type = 'number';
        timeout.min = '1';
        timeout.max = '720';
        timeout.step = '1';
        timeout.value = (config.timeout === '' || config.timeout === undefined || config.timeout === null) ? '' : String(config.timeout);
        timeout.addEventListener('input', function () {
            config.timeout = (timeout.value === '') ? '' : clamp(parseInt(timeout.value, 10) || 1, 1, 720);
            refreshNode(node);
        });
        box.appendChild(field(t('fl_timeout'), timeout, t('fl_timeout_help')));

        var priorities = BOOT.priorities || {};
        var priority = K.select(Object.keys(priorities).map(function (key) { return [key, priorities[key]]; }), config.priority || 'normal');

        priority.addEventListener('change', function () {
            config.priority = priority.value;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_priority'), priority));
        taskLabelsField(box, node);

        // The home channel's board: the column the task opens in.
        stageField(box, node, (state.flow && state.flow.channel_id) || 0);

        box.appendChild(valueField(node, t('fl_description'), config.description, 8000, function (value) {
            config.description = value;
            refreshNode(node);
        }, true, t('fl_description_help')));
    }

    // The columns of a channel's own board (ws_events_channel_stages()), as
    // [id, name, status] rows in the board's order; none for a board that
    // made none or a channel not chosen.
    function channelStages(channelId) {
        var events = stepLists().events;
        var stages = (events && events.stages) || {};

        return ((channelId > 0) && stages[channelId]) ? stages[channelId] : [];
    }

    // The column a task box opens its task in, of the open columns of the
    // channel's own board (ws_channel_stage_for_new_task()), 0 for the first
    // "To do"; drawn only for a board with columns of its own.
    function stageField(box, node, channelId) {
        var config = node.config;
        var stages = channelStages(channelId).filter(function (stage) { return (stage[2] !== 'done') && (stage[2] !== 'cancelled'); });

        if (!stages.length) {
            return;
        }

        var options = [[0, t('fl_board_col_first')]].concat(stages.map(function (stage) { return [stage[0], stage[1]]; }));

        if (config.stage_id && !stages.some(function (stage) { return stage[0] === config.stage_id; })) {
            options.push([config.stage_id, t('fl_board_col_gone')]);
        }

        var pick = K.select(options, config.stage_id || 0);

        pick.addEventListener('change', function () {
            config.stage_id = parseInt(pick.value, 10) || 0;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_board_col'), pick, t('fl_board_col_help')));
    }

    // A post box: the channel the owner writes in and the message. The store
    // checks the owner may write there.
    // The channels a step box may name, the first option for none, then the
    // options given first ([value, label] pairs: the channel joined), and
    // one the person does not read named as such.
    function channelPick(config, none, first) {
        var channels = [[0, none]].concat(first || []);

        (BOOT.channels || []).forEach(function (channel) {
            if (((channel.kind === 'public') || (channel.kind === 'private')) && !channel.archived) {
                channels.push([channel.id, (channel.kind === 'private' ? '🔒 ' : '#') + channel.name]);
            }
        });

        if (config.channel_id && !channels.some(function (option) { return option[0] === config.channel_id; })) {
            channels.push([config.channel_id, t('fl_share_hidden')]);
        }

        return K.select(channels, config.channel_id || 0);
    }

    // Whether the person has no channel to choose, and what is said of it is
    // known: somebody who builds no flows is given no reasons.
    function noChannels() {
        return !!(stepLists().lists.channels || {}).why && !(BOOT.channels || []).some(function (channel) {
            return ((channel.kind === 'public') || (channel.kind === 'private')) && !channel.archived;
        });
    }

    // The field of a channel select (channelPick()). With no channel to
    // choose it says why: in the place of the select for a box that needs a
    // channel, under it for one that goes on without
    // (optional), never where "any channel" is an answer (optional 'any').
    function channelChoice(label, pick, config, optional, help) {
        var none = noChannels() && !config.channel_id && (optional !== 'any') && (pick.options.length < 2);
        var why = none ? stepLists().lists.channels.why : null;

        if (why && !optional) {
            return emptyList(label, why, '');
        }

        var wrap = field(label, pick, help);

        listNote(wrap, pick, why ? why.text : '');

        return wrap;
    }

    // Whether the flow starts when somebody joins a channel: its post boxes
    // may then write in the channel joined (-1), as the server allows
    // (ws_flow_starts_on_join()).
    function startsOnJoin() {
        return state.graph.nodes.some(function (item) { return item.kind === 'join'; });
    }

    function postFields(box, node) {
        var config = node.config;
        var pick = channelPick(config, t('fl_post_pick'), (startsOnJoin() || (config.channel_id === -1)) ? [[-1, t('fl_post_joined')]] : []);

        pick.addEventListener('change', function () {
            config.channel_id = parseInt(pick.value, 10) || 0;
            refreshNode(node);
        });
        box.appendChild(channelChoice(t('fl_post_channel'), pick, config));
        box.appendChild(valueField(node, t('fl_post_body'), config.body, 4000, function (value) {
            config.body = value;
            refreshNode(node);
        }, true));
    }

    // An e-mail box: typed addresses, or the person of the run's record
    // (read when the box runs, never typed) with why it writes to them;
    // subject and text, sent from the site.
    function emailFields(box, node) {
        var config = node.config;
        var person = config.recipient === 'record_person';
        var group = config.recipient === 'group';
        var ways = [['typed', t('fl_email_typed')], ['record_person', t('fl_email_person')]];

        // A group's campaign takes no BCC (one copy for every contact), so
        // its field is not drawn: a BCC kept from before, or typed before
        // the recipient was switched to a group, is emptied, or the box
        // could not be saved for a field nobody sees.
        if (group && config.bcc && (state.edit || state.form)) {
            config.bcc = '';
            refreshNode(node);
        }

        // A contact group while the person may send campaigns to one, or
        // when the box writes to one already.
        if (group || (mailGroups().length > 0)) {
            ways.push(['group', t('fl_email_group')]);
        }

        var recipient = K.select(ways, group ? 'group' : (person ? 'record_person' : 'typed'));

        recipient.addEventListener('change', function () {
            config.recipient = recipient.value;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_email_recipient'), recipient));

        if (group) {
            emailGroupFields(box, node);
        } else if (person) {
            var purpose = K.select([['info', t('fl_email_purpose_info')], ['marketing', t('fl_email_purpose_marketing')]], (config.purpose === 'marketing') ? 'marketing' : 'info');

            purpose.addEventListener('change', function () {
                config.purpose = purpose.value;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_email_purpose'), purpose, t('fl_email_purpose_help')));
        } else {
            box.appendChild(field(t('fl_email_to'), textInput(config.to, 2000, function (value) {
                config.to = value;
                refreshNode(node);
            }), t('fl_email_to_help')));
        }

        box.appendChild(valueField(node, t('fl_email_subject'), config.subject, 250, function (value) {
            config.subject = value;
            refreshNode(node);
        }, false));
        // The body: a text of its own, or a page filled as a campaign fills
        // one (a converted campaign profile, the API, or chosen here). A
        // contact group is written to with a text only
        // (ws_flow_mail_group_problems()), so it gets no choice; a page it
        // still holds is shown, to be seen and taken away.
        var hasPage = (parseInt(config.page_id, 10) || 0) > 0;
        var asPage = !group && (hasPage || !!emailAsPage[node.id]);

        if (!group) {
            box.appendChild(emailBodyChoice(node, asPage));
        }

        if (asPage || hasPage) {
            box.appendChild(emailPageField(node, group));
        }

        if (!asPage) {
            box.appendChild(valueField(node, t('fl_email_body'), config.body, 20000, function (value) {
                config.body = value;
                refreshNode(node);
            }, true));
        }

        emailSenderFields(box, node, group);
    }

    // Boxes switched to "Page" before a page is chosen, and the page a box
    // last held before it was switched to "Text", by box id: the choice
    // survives a redraw and switching back brings the page back.
    var emailAsPage = {};
    var emailLastPage = {};

    // Text or Page, as the look's segmented control.
    function emailBodyChoice(node, asPage) {
        var config = node.config;
        var wrap = el('div', 'mb-5');
        var label = el('div', 'pg-field-label', t('fl_email_body_as'));
        var seg = el('div', 'pg-seg');

        label.id = 'wsf-f' + (++uid);
        seg.setAttribute('role', 'group');
        seg.setAttribute('aria-labelledby', label.id);

        [['text', t('fl_email_body_text')], ['page', t('fl_email_body_page')]].forEach(function (way) {
            var item = K.lookButton('pg-seg-item', way[1], '');
            var on = (way[0] === 'page') === asPage;

            item.setAttribute('aria-pressed', on ? 'true' : 'false');
            item.setAttribute('data-refocus', 'email-body-' + way[0] + '-' + node.id);
            item.disabled = !state.edit;
            item.addEventListener('click', function () {
                if (on) {
                    return;
                }

                if (way[0] === 'page') {
                    emailAsPage[node.id] = true;
                    config.page_id = emailLastPage[node.id] || 0;
                } else {
                    emailAsPage[node.id] = false;
                    emailLastPage[node.id] = parseInt(config.page_id, 10) || 0;
                    config.page_id = 0;
                }

                refreshNode(node);
                drawSettings();
            });
            seg.appendChild(item);
        });

        wrap.appendChild(label);
        wrap.appendChild(seg);

        return wrap;
    }

    // The page a box sends: its name opening the page in a new tab, a pill
    // when it is not there to send, and Choose or Change through the
    // panel's picker (pg_picker.js, kind page); nothing chosen yet says so.
    function emailPageField(node, group) {
        var config = node.config;
        var id = parseInt(config.page_id, 10) || 0;
        var wrap = el('div', 'mb-5');
        var label = el('div', 'pg-field-label', t('fl_email_body_page'));
        var row = el('div', 'wsf-link-row');
        var go = el(id > 0 ? 'a' : 'span', 'wsf-link-go text-decoration-none');
        var tile = el('span', 'pg-icon-tile wsf-palette-tile wsf-group-message');
        var name = el('span', 'wsf-palette-name text-truncate', id > 0 ? '#' + id : t('fl_email_page_none'));

        tile.appendChild(K.icon('bi-file-earmark-text', ''));
        go.appendChild(tile);
        go.appendChild(name);

        if (id <= 0) {
            name.classList.add('fg-secondary');
        }

        row.appendChild(go);

        label.id = 'wsf-f' + (++uid);
        row.setAttribute('role', 'group');
        row.setAttribute('aria-labelledby', label.id);

        // A group's page can only be taken away.
        if (state.edit && group) {
            var drop = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_email_page_remove'), '');

            drop.setAttribute('data-refocus', 'email-page-' + node.id);
            drop.addEventListener('click', function () {
                config.page_id = 0;
                refreshNode(node);
                drawSettings();
            });
            row.appendChild(drop);
        }

        if (state.edit && window.pgPicker && window.pgPicker.open && !group) {
            var choose = K.lookButton('pg-button pg-button-quiet pg-button-sm', t(id > 0 ? 'fl_email_page_change' : 'fl_email_page_choose'), '');

            choose.setAttribute('data-refocus', 'email-page-' + node.id);
            choose.addEventListener('click', function () {
                window.pgPicker.open({ kind: 'page', value: id > 0 ? id : '', title: t('fl_email_page_choose') }).then(function (item) {
                    var picked = item ? (parseInt(item.value, 10) || 0) : 0;

                    if (picked <= 0) {
                        return;
                    }

                    pageInfos[picked] = { text: String(item.text || ''), state: 'ok' };
                    emailAsPage[node.id] = true;
                    config.page_id = picked;
                    refreshNode(node);
                    drawSettings();
                });
            });
            row.appendChild(choose);
        }

        wrap.appendChild(label);
        wrap.appendChild(row);
        wrap.appendChild(el('div', 'pg-field-help', t(group ? 'fl_email_page_group' : 'fl_email_page_help')));

        if (id > 0) {
            pageInfo(id, function (info) {
                var shown = (info.state === 'ok') || (info.state === 'binned') || (info.state === 'offline');
                var pill = {
                    missing: ['rose', t('fl_email_page_missing')],
                    hidden: ['gray', t('fl_email_page_hidden')],
                    binned: ['amber', t('fl_email_page_binned')],
                    offline: ['amber', t('fl_email_page_offline')]
                }[info.state];

                if (shown && info.text) {
                    name.textContent = info.text;
                    go.href = String((CFG.urls || {}).files || '/') + encodeURIComponent(info.text);
                    go.target = '_blank';
                    go.rel = 'noopener';
                    go.title = t('fl_email_page_open');
                    go.appendChild(K.icon('bi-box-arrow-up-right', 'fg-secondary'));
                }

                if (pill) {
                    go.appendChild(el('span', 'pg-pill pg-tone-' + pill[0] + ' ms-auto flex-shrink-0', pill[1]));
                }
            });
        }

        return wrap;
    }

    // What the picker endpoint tells of a page id (picker.php, request
    // resolve): {text, state}, asked once a page and kept; done runs when it
    // is known, at once when it already is. Nothing is told when the
    // endpoint is not on this screen or does not answer.
    var pageInfos = {};

    function pageInfo(id, done) {
        if (pageInfos[id] && pageInfos[id].state) {
            done(pageInfos[id]);

            return;
        }

        var holder = document.getElementById('pg_picker_config');
        var endpoint = '';

        try {
            endpoint = String((JSON.parse(holder ? holder.textContent : '{}') || {}).endpoint || '');
        } catch (error) {
            endpoint = '';
        }

        if (!endpoint || !window.fetch) {
            return;
        }

        window.fetch(endpoint + '?kind=page&request=resolve&values%5B%5D=' + encodeURIComponent(String(id)), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (body) {
                var item = (body && body.items && body.items[0]) || null;

                if (item && item.state) {
                    pageInfos[id] = { text: String(item.text || ''), state: String(item.state) };
                    done(pageInfos[id]);
                }
            })
            .catch(function () {});
    }

    // What a folded Sender row shows while closed: the box's own From name,
    // else its From address, else the site's name it sends with. Pure.
    function senderShown(config, site) {
        return String(config.from_name || '').trim() || String(config.from_email || '').trim() || String(site || '');
    }

    // An e-mail box's own sender, as a campaign's: From name and address,
    // Reply-to and BCC, each empty for the site's own; no BCC for a contact
    // group. Folded away until one is set; folded, its row shows who sends.
    function emailSenderFields(box, node, group) {
        var config = node.config;
        var keys = [['from_name', t('fl_email_from_name'), t('fl_email_from_name_help')], ['from_email', t('fl_email_from_email'), t('fl_email_from_email_help')],
            ['reply_to', t('fl_email_reply_to'), '']].concat(group ? [] : [['bcc', t('fl_email_bcc'), t('fl_email_bcc_help')]]);
        var fold = el('details', 'wsf-fold mb-5');
        var summary = el('summary', 'wsf-fold-head small fw-semibold');
        var shown = el('span', 'wsf-fold-shows fw-normal fg-secondary text-truncate', senderShown(config, (FL.steps || {}).mail_sender));

        fold.open = keys.some(function (key) { return !!config[key[0]]; });
        summary.appendChild(el('i', 'bi bi-chevron-right'));
        summary.appendChild(el('span', '', t('fl_email_sender')));
        summary.appendChild(shown);
        fold.appendChild(summary);

        keys.forEach(function (key) {
            var input = textInput(config[key[0]], 100, function (value) {
                config[key[0]] = value;
                shown.textContent = senderShown(config, (FL.steps || {}).mail_sender);
                refreshNode(node);
            });

            if (key[0] !== 'from_name') {
                input.type = 'email';
            }

            fold.appendChild(field(key[1], input, key[2]));
        });

        box.appendChild(fold);
    }

    // An SMS box: a typed mobile number, or the person of the run's record
    // (their mobile number read when the box runs) with why it writes to
    // them; the text, queued through the site's SMS settings.
    function smsFields(box, node) {
        var config = node.config;
        var person = config.recipient === 'record_person';
        var recipient = K.select([['typed', t('fl_sms_typed')], ['record_person', t('fl_email_person')]], person ? 'record_person' : 'typed');

        recipient.addEventListener('change', function () {
            config.recipient = recipient.value;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_email_recipient'), recipient));

        if (!person) {
            box.appendChild(field(t('fl_sms_to'), textInput(config.to, 200, function (value) {
                config.to = value;
                refreshNode(node);
            }), t('fl_sms_to_help')));
        }

        var purpose = K.select([['info', t('fl_email_purpose_info')], ['marketing', t('fl_email_purpose_marketing')]], (config.purpose === 'marketing') ? 'marketing' : 'info');

        purpose.addEventListener('change', function () {
            config.purpose = purpose.value;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_email_purpose'), purpose, t('fl_sms_purpose_help')));
        box.appendChild(valueField(node, t('fl_sms_text'), config.text, 900, function (value) {
            config.text = value;
            refreshNode(node);
        }, true));
    }

    // A WhatsApp box: a typed mobile number or the person of the run's
    // record, one approved template of the account, a value for each of its
    // variables, and the e-mail sent in its place when there is no number or
    // the message cannot be queued. Each variable is a row of its own named
    // by its place and where it sits, never by Meta's {{1}}; a row carries
    // data-wa-var and data-wa-part for the template designer's variable
    // chips to take over.
    function whatsappFields(box, node) {
        var config = node.config;
        var person = config.recipient === 'record_person';
        // false while WhatsApp is not set up on the site (switched off or
        // never saved): the box says so rather than that the account has no
        // template.
        var lists = stepLists().whatsapp;
        var ready = !!lists;
        var templates = (ready && lists.templates) || [];
        var recipient = K.select([['typed', t('fl_sms_typed')], ['record_person', t('fl_email_person')]], person ? 'record_person' : 'typed');

        recipient.addEventListener('change', function () {
            config.recipient = recipient.value;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_email_recipient'), recipient));

        if (!person) {
            box.appendChild(field(t('fl_sms_to'), textInput(config.to, 200, function (value) {
                config.to = value;
                refreshNode(node);
            }), t('fl_sms_to_help')));
        }

        var chosen = null;
        var choices = [['', t('fl_wa_template_pick')]];

        templates.forEach(function (template) {
            choices.push([template.key, template.name + ' · ' + template.language]);

            if (template.key === config.template) {
                chosen = template;
            }
        });

        // A template the account no longer offers stays named, so the box
        // is not emptied silently; publishing says what is wrong with it.
        if (config.template && !chosen) {
            choices.push([config.template, config.template.replace('|', ' · ')]);
        }

        var pick = K.select(choices, config.template || '');

        pick.addEventListener('change', function () {
            var next = templates.filter(function (template) {
                return template.key === pick.value;
            })[0];

            config.template = pick.value;

            // The variables the new template has no row for are emptied:
            // a hidden value would still be read when the flow is checked,
            // and a box it names that is gone would stop publishing with no
            // field to fix.
            if (next || !pick.value) {
                for (var n = (next ? next.vars.length : 0) + 1; n <= 20; n++) {
                    config['v' + n] = '';
                }
            }

            refreshNode(node);
            drawSettings();
        });
        var templateField = field(t('fl_wa_template'), pick, templates.length ? t('fl_wa_template_help') : '');

        // With no template to choose, why, in a line under the select:
        // WhatsApp not set up on the site, or an account with no approved
        // template the box can fill.
        if (!templates.length) {
            var why = el('div', 'pg-field-help', ready ? t('fl_wa_none') : t('fl_wa_off'));

            why.id = pick.id + '-why';
            pick.setAttribute('aria-describedby', why.id);
            templateField.appendChild(why);
        }

        box.appendChild(templateField);

        if (chosen && chosen.vars.length) {
            var vars = el('div', 'wsf-wa-vars');

            vars.appendChild(el('div', 'pg-field-label', t('fl_wa_vars')));
            chosen.vars.forEach(function (variable) {
                var key = 'v' + variable.n;
                var row = valueField(node, variable.label, config[key], 1000, function (value) {
                    config[key] = value;
                    refreshNode(node);
                });

                // The variable as a chip naming what it stands for, before
                // where it sits; never Meta's {{n}}.
                var caption = row.querySelector('label');

                if (caption && window.pgVarChips) {
                    caption.insertBefore(document.createTextNode(' '), caption.firstChild);
                    caption.insertBefore(window.pgVarChips.chip(variable.chip || t('fl_wa_var', variable.n)), caption.firstChild);
                } else if (caption) {
                    caption.textContent = (variable.chip || t('fl_wa_var', variable.n)) + ' · ' + variable.label;
                }

                row.classList.replace('mb-5', 'mb-3');
                row.setAttribute('data-wa-var', String(variable.n));
                row.setAttribute('data-wa-part', variable.part);
                vars.appendChild(row);
            });
            vars.appendChild(el('div', 'pg-field-help mb-5', t('fl_wa_vars_help')));
            box.appendChild(vars);
        }

        var fallback = el('input', 'pg-checkbox');

        fallback.type = 'checkbox';
        fallback.checked = !!config.fallback;
        fallback.addEventListener('change', function () {
            config.fallback = fallback.checked ? 1 : 0;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_wa_fallback'), fallback, t('fl_wa_fallback_help')));

        if (!config.fallback) {
            return;
        }

        if (!person) {
            box.appendChild(field(t('fl_wa_fallback_to'), textInput(config.fallback_to, 2000, function (value) {
                config.fallback_to = value;
                refreshNode(node);
            })));
        }

        box.appendChild(valueField(node, t('fl_email_subject'), config.fallback_subject, 250, function (value) {
            config.fallback_subject = value;
            refreshNode(node);
        }));
        box.appendChild(valueField(node, t('fl_email_body'), config.fallback_body, 20000, function (value) {
            config.fallback_body = value;
            refreshNode(node);
        }, true));
    }

    // A notify box: the people told and the line they read.
    function notifyFields(box, node) {
        var config = node.config;

        box.appendChild(field(t('fl_notify_who'), peopleList(node, el('div', 'wsf-people'), 'user_ids', 50)));
        box.appendChild(valueField(node, t('fl_notify_text'), config.text, 500, function (value) {
            config.text = value;
            refreshNode(node);
        }, false));
    }

    // A task opened without waiting: its people, channel, due day, priority
    // and description; the title is the box's.
    function taskOpenFields(box, node) {
        var config = node.config;

        box.appendChild(field(t('fl_assign_people'), peopleList(node, el('div', 'wsf-people'), 'assignees', 20)));

        var pick = channelPick(config, t('fl_task_no_channel'));

        pick.addEventListener('change', function () {
            config.channel_id = parseInt(pick.value, 10) || 0;
            config.stage_id = 0;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(channelChoice(t('fl_task_channel'), pick, config, true));
        stageField(box, node, config.channel_id || 0);

        var due = el('input', 'pg-input pg-input-sm wsf-number');

        due.type = 'number';
        due.min = '0';
        due.max = '3650';
        due.value = (config.due_in === '' || config.due_in === undefined || config.due_in === null) ? '' : String(config.due_in);
        due.addEventListener('input', function () {
            config.due_in = (due.value === '') ? '' : clamp(parseInt(due.value, 10) || 0, 0, 3650);
            refreshNode(node);
        });
        box.appendChild(field(t('fl_due_in'), due, t('fl_task_open_due_help')));

        var priorities = BOOT.priorities || {};
        var priority = K.select(Object.keys(priorities).map(function (key) { return [key, priorities[key]]; }), config.priority || 'normal');

        priority.addEventListener('change', function () {
            config.priority = priority.value;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_priority'), priority));
        taskLabelsField(box, node);
        box.appendChild(valueField(node, t('fl_description'), config.description, 8000, function (value) {
            config.description = value;
            refreshNode(node);
        }, true));
    }

    // Does the box call an outside address the owner before knew? From a
    // take-over until the new owner publishes, while the address is the one
    // of the published version.
    function outsideKnown(node) {
        var published = (state.flow && state.flow.graph && state.flow.graph.nodes) || [];

        return !!(state.edit && state.flow && state.flow.outside_known) && (['webhook', 'web_check'].indexOf(node.kind) !== -1) && !!node.config.url
            && published.some(function (item) { return (item.id === node.id) && (item.config.url === node.config.url); });
    }

    // A webhook or a web check: the https address, then what each needs.
    function urlFields(box, node) {
        var config = node.config;
        var known = el('p', 'pg-field-help mb-0');
        // Follows the address and the text as they are typed.
        var tellKnown = function () {
            known.hidden = !outsideKnown(node);
            known.textContent = ((node.kind === 'webhook') && config.text) ? t('fl_outside_known_sent') : t('fl_outside_known');
        };

        if (node.kind === 'webhook') {
            // A number of a box before may go into the path or query; only
            // numbers are offered, and the host takes none (the server
            // refuses one there).
            var address = valueField(node, t('fl_url'), config.url, 2000, function (value) {
                config.url = value.trim();
                tellKnown();
                refreshNode(node);
            }, false, t('fl_hook_url_help'), function (item) {
                return item.value.type === 'number';
            });

            box.appendChild(address);
        } else {
            box.appendChild(field(t('fl_url'), textInput(config.url, 2000, function (value) {
                config.url = value.trim();
                tellKnown();
                refreshNode(node);
            }), t('fl_url_help')));
        }

        box.lastChild.appendChild(known);
        tellKnown();

        if (node.kind === 'webhook') {
            var format = K.select([['generic', t('fl_hook_generic')], ['text', t('fl_hook_text')], ['discord', t('fl_hook_discord')]], config.format || 'generic');

            format.addEventListener('change', function () {
                config.format = format.value;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_hook_format'), format, t('fl_hook_help')));
            box.appendChild(valueField(node, t('fl_post_body'), config.text, 4000, function (value) {
                config.text = value;
                tellKnown();
                refreshNode(node);
            }, true));

            return;
        }

        var mode = K.select([['status', t('fl_check_status')], ['ssl', t('fl_check_ssl')]], config.mode || 'status');
        var more = el('div');
        var draw = function () {
            K.clear(more);

            if (config.mode === 'ssl') {
                more.appendChild(field(t('fl_check_days'), numberInput(config.days, 1, 365, function (value) { config.days = value || 14; })));
                return;
            }

            more.appendChild(field(t('fl_check_contains'), textInput(config.contains, 200, function (value) {
                config.contains = value;
                refreshNode(node);
            })));
            more.appendChild(field(t('fl_check_max_ms'), numberInput(config.max_ms, 0, 60000, function (value) { config.max_ms = value; }), t('fl_check_max_ms_help')));

            var redirect = el('input', 'pg-checkbox');

            redirect.type = 'checkbox';
            redirect.checked = !!config.redirect;
            redirect.addEventListener('change', function () {
                config.redirect = redirect.checked;
                refreshNode(node);
            });
            more.appendChild(field(t('fl_check_redirect'), redirect));
        };

        mode.addEventListener('change', function () {
            config.mode = mode.value;
            draw();
            refreshNode(node);
        });
        box.appendChild(field(t('fl_check_mode'), mode));
        box.appendChild(more);
        draw();

        function numberInput(value, min, max, set) {
            var input = el('input', 'pg-input pg-input-sm wsf-number');

            input.type = 'number';
            input.min = String(min);
            input.max = String(max);
            input.value = String(value || '');
            input.addEventListener('input', function () {
                set(clamp(parseInt(input.value, 10) || 0, min, max));
                refreshNode(node);
            });

            return input;
        }
    }

    // A channel picker whose choice goes to config.channel_id; optional for
    // a box that works without one.
    function channelField(box, node, label, none, optional) {
        var pick = channelPick(node.config, none);

        pick.addEventListener('change', function () {
            node.config.channel_id = parseInt(pick.value, 10) || 0;
            refreshNode(node);
        });
        box.appendChild(channelChoice(label, pick, node.config, optional));

        return pick;
    }

    // The channel a mention of the flow by name starts it in, and what counts.
    function mentionFields(box, node) {
        var pick = channelPick(node.config, t('fl_mention_pick'));

        pick.addEventListener('change', function () {
            node.config.channel_id = parseInt(pick.value, 10) || 0;
            refreshNode(node);
        });
        box.appendChild(channelChoice(t('fl_mention_channel'), pick, node.config, false, t('fl_mention_help')));
    }

    // A tick whose state goes to config[key].
    function tickField(box, node, key, label, onChange) {
        var tick = el('input', 'pg-checkbox');

        tick.type = 'checkbox';
        tick.checked = !!node.config[key];
        tick.addEventListener('change', function () {
            node.config[key] = tick.checked;
            refreshNode(node);

            if (onChange) {
                onChange();
            }
        });
        box.appendChild(field(label, tick));

        return tick;
    }

    // The task e-mail: each person their own open tasks, or a channel's;
    // the filter, subject and opening lines; what they missed, and the
    // assistant's recap of it.
    function digestFields(box, node) {
        var config = node.config;
        var mode = K.select([['mine', t('fl_digest_mine')], ['channel', t('fl_digest_channel')]], config.mode || 'mine');
        var only = K.select(Object.keys(stepLists().digest).map(function (key) { return [key, stepLists().digest[key]]; }), config.only || 'open');

        mode.addEventListener('change', function () {
            config.mode = mode.value;
            refreshNode(node);
        });
        only.addEventListener('change', function () {
            config.only = only.value;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_digest_mode'), mode));
        channelField(box, node, t('fl_digest_channel_pick'), t('fl_task_no_channel'), true);
        box.appendChild(field(t('fl_digest_who'), peopleList(node, el('div', 'wsf-people'), 'user_ids', 50), t('fl_digest_who_help')));
        box.appendChild(field(t('fl_digest_only'), only));
        box.appendChild(valueField(node, t('fl_email_subject'), config.subject, 250, function (value) {
            config.subject = value;
            refreshNode(node);
        }, false));
        box.appendChild(valueField(node, t('fl_digest_intro'), config.intro, 2000, function (value) {
            config.intro = value;
            refreshNode(node);
        }, true));

        var ai = null;

        tickField(box, node, 'missed', t('fl_digest_missed'), function () {
            if (!config.missed) {
                config.ai = false;
            }

            if (ai) {
                ai.checked = !!config.ai;
                ai.disabled = !state.edit || !config.missed;
            }
        });
        ai = tickField(box, node, 'ai', t('fl_digest_ai'));
        ai.disabled = !state.edit || !config.missed;
    }

    // A summary of counts: which counts, and where it goes.
    function reportFields(box, node) {
        var config = node.config;
        var list = el('div', 'wsf-people-list');
        var chosen = (config.metrics || []).map(function (item) { return item.key; });

        list.setAttribute('role', 'group');
        list.setAttribute('aria-label', t('fl_report_counts'));
        stepLists().metrics.forEach(function (metric) {
            var row = el('label', 'wsf-person');
            var check = el('input', 'check m-0');

            check.type = 'checkbox';
            check.checked = chosen.indexOf(metric.key) !== -1;
            check.disabled = !state.edit;
            check.addEventListener('change', function () {
                var items = (config.metrics || []).filter(function (item) { return item.key !== metric.key; });

                if (check.checked) {
                    items.push({ key: metric.key, param: 0 });
                }

                config.metrics = items.slice(0, 20);
                refreshNode(node);
            });
            row.appendChild(check);
            row.appendChild(document.createTextNode(metric.label));
            list.appendChild(row);
        });

        box.appendChild(valueField(node, t('fl_report_title'), config.title, 160, function (value) {
            config.title = value;
            refreshNode(node);
        }, false));
        // What a count takes in, for one its name does not tell.
        box.appendChild(field(t('fl_report_counts'), list, stepLists().metrics.filter(function (metric) {
            return metric.help;
        }).map(function (metric) {
            return metric.label + ': ' + metric.help;
        }).join(' ')));
        channelField(box, node, t('fl_post_channel'), t('fl_task_no_channel'), true);
        reportToField(box, node);
    }

    // A summary's e-mail addresses; a role-3 member's own flow sends it to
    // a channel only, so they have none (addresses kept from their staff
    // days are marked on the box by the server, to be cleared here).
    function reportToField(box, node) {
        var config = node.config;

        if (memberOwn() && !String(config.to || '').trim()) {
            return;
        }

        box.appendChild(field(t('fl_email_to'), textInput(config.to, 2000, function (value) {
            config.to = value;
            refreshNode(node);
        }), memberOwn() ? t('fl_member_report_to') : t('fl_report_where_help')));
    }

    // A check-in: the channel asked and the question.
    function checkinFields(box, node) {
        channelField(box, node, t('fl_post_channel'), t('fl_post_pick'));
        box.appendChild(valueField(node, t('fl_checkin_question'), node.config.question, 500, function (value) {
            node.config.question = value;
            refreshNode(node);
        }, false, t('fl_checkin_help')));
    }

    // A submitted form's customer brought into a channel: whether a channel
    // it opens is private, and who is put in it.
    function leadFields(box, node) {
        var config = node.config;
        var closed = el('input', 'pg-checkbox');

        closed.type = 'checkbox';
        closed.checked = !!config.private;
        closed.disabled = !state.edit;
        closed.addEventListener('change', function () {
            config.private = closed.checked;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_lead_private'), closed, t('fl_lead_help')));
        box.appendChild(field(t('fl_lead_people'), peopleList(node, el('div', 'wsf-people'), 'user_ids', 50)));
    }

    // ── The MCP box ────────────────────────────────────────────────────

    // A server an MCP box may call, as the form offers it, null when the
    // person may not call it (off, no tool that reads, no account).
    function mcpServer(id) {
        return stepLists().mcp.filter(function (item) { return item.id === id; })[0] || null;
    }

    // Whether the box's tool asks its owner before each call (rule approve,
    // ws_step_mcp_tool_asks()): the run waits for the owner's approval.
    function mcpToolAsks(config) {
        var server = mcpServer(config.server_id);

        return !!(server && config.tool && (server.asks.indexOf(config.tool) !== -1));
    }

    // Why the box's tool may not run, '' when it may or none is chosen yet:
    // the refusals of ws_step_mcp_tool_problem() and ws_step_mcp_check(); a
    // tool that asks first needs the channel its owner is asked in.
    function mcpToolProblem(config) {
        if (!config.server_id) {
            return '';
        }

        var server = mcpServer(config.server_id);

        // A server out of reach is said under the server itself.
        if (!server || !config.tool) {
            return '';
        }

        if (server.asks.indexOf(config.tool) !== -1) {
            return (parseInt(config.channel_id, 10) > 0) ? '' : t('fl_approval_no_channel');
        }

        return server.tools.some(function (tool) { return tool.name === config.tool; }) ? '' : t('fl_mcp_tool_off', config.tool, server.alias);
    }

    // Why the arguments are no JSON object, '' when they are one or empty:
    // read with each value empty, as ws_step_mcp_arguments() reads them, so
    // a value written outside quotes leaves no object.
    function mcpArgumentsProblem(text) {
        var bare = String(text || '').replace(VALUE_TOKEN, '').trim();
        var parsed = null;

        if (bare === '') {
            return '';
        }

        try {
            parsed = (bare.charAt(0) === '{') ? JSON.parse(bare) : null;
        } catch (error) {
            parsed = null;
        }

        return (parsed && (typeof parsed === 'object') && !Array.isArray(parsed)) ? '' : t('fl_mcp_arguments_bad');
    }

    // A tool of a connected MCP server: the server, the tool and its
    // arguments as a JSON object, values of the run put inside quotes. A
    // tool that asks first also takes the channel its owner approves each
    // call in and the hours they have (channel_id, closes_in, as an
    // approval box's); a box without them keeps its config as it came.
    function mcpFields(box, node) {
        var config = node.config;
        var servers = stepLists().mcp;
        var toolWrap = el('div');
        var askWrap = el('div');
        var about = el('div', 'pg-field-help');
        var note = el('div', 'small fg-danger mb-5');
        var argNote = el('div', 'small fg-danger mb-5');
        var tell = function () {
            var server = mcpServer(config.server_id);
            var tool = server ? server.tools.filter(function (item) { return item.name === config.tool; })[0] : null;

            about.textContent = tool ? tool.description : '';
            note.textContent = mcpToolProblem(config);
            argNote.textContent = mcpArgumentsProblem(config.arguments);
        };
        var drawAsk = function () {
            K.clear(askWrap);

            if (!mcpToolAsks(config)) {
                return;
            }

            var room = channelPick(config, t('fl_post_pick'));

            room.setAttribute('data-refocus', 'mcp-channel-' + node.id);
            room.addEventListener('change', function () {
                config.channel_id = parseInt(room.value, 10) || 0;
                tell();
                refreshNode(node);
            });
            askWrap.appendChild(channelChoice(t('fl_approval_channel'), room, config));
            closesField(askWrap, node);
        };
        var drawTools = function () {
            // No server to take a tool of.
            if (!servers.length && !config.tool) {
                return;
            }

            var server = mcpServer(config.server_id);
            var list = server ? server.tools : [];
            var asks = server ? server.asks : [];
            var known = list.map(function (item) { return item.name; }).concat(asks);
            var choices = [['', t('fl_mcp_tool_pick')]].concat(list.map(function (item) { return [item.name, item.name]; }), asks.map(function (name) {
                return [name, name + ' · ' + t('fl_kind_approval')];
            }));

            if (config.tool && (known.indexOf(config.tool) === -1)) {
                choices.push([config.tool, config.tool]);
            }

            var tools = K.select(choices, config.tool || '');

            tools.setAttribute('data-refocus', 'mcp-tool-' + node.id);
            tools.addEventListener('change', function () {
                config.tool = tools.value;
                drawAsk();
                tell();
                refreshNode(node);
            });
            K.clear(toolWrap);
            toolWrap.appendChild(field(t('fl_mcp_tool'), tools, t('fl_mcp_tool_help')));
            toolWrap.appendChild(about);
        };

        note.setAttribute('role', 'status');
        argNote.setAttribute('role', 'status');
        box.appendChild(listChoice('mcp', t('fl_mcp_server'), '', t('fl_mcp_server_pick'), servers.map(function (item) {
            return [item.id, '@' + item.alias + (item.name ? ' · ' + item.name : '')];
        }), config.server_id, 'mcp-server-' + node.id, function (value) {
            var server = mcpServer(parseInt(value, 10) || 0);

            config.server_id = parseInt(value, 10) || 0;

            // A tool of the server before stays only where this one has it.
            if (!server || (!server.tools.some(function (item) { return item.name === config.tool; }) && (server.asks.indexOf(config.tool) === -1))) {
                config.tool = '';
            }

            refreshNode(node);
            drawSettings();
        }));
        box.appendChild(toolWrap);
        box.appendChild(askWrap);
        box.appendChild(note);
        box.appendChild(valueField(node, t('fl_mcp_arguments'), config.arguments, 20000, function (value) {
            config.arguments = value;
            argNote.textContent = mcpArgumentsProblem(value);
            refreshNode(node);
        }, true, t('fl_mcp_arguments_help')));
        box.appendChild(argNote);
        drawTools();
        drawAsk();
        tell();
    }

    // Another scheduled action, started now or some minutes later.
    // The flows a box may start: those the person runs or changes, other
    // than the one open; the server takes only a live one started by hand
    // (ws_flow_chain_check()).
    function chainTargets() {
        var open = state.flow ? state.flow.id : 0;

        return state.flows.filter(function (item) {
            return (item.id !== open) && ((item.access === 'run') || (item.access === 'edit'));
        });
    }

    // A box that starts another flow and goes on without waiting for it.
    function chainFields(box, node) {
        var config = node.config;

        box.appendChild(listChoice('flows', t('fl_chain_flow'), t('fl_chain_help'), t('fl_chain_pick'), idsAndNames(chainTargets()), config.flow_id, 'chain-flow-' + node.id, function (value) {
            config.flow_id = parseInt(value, 10) || 0;
            refreshNode(node);
            drawSettings();
        }));
    }

    // A For each box: what it goes through (a list, or a count: Repeat N
    // times); for a list the one value holding it, where the list sits in
    // it and the fields of an item it gives by name; for a count the number
    // of times, 1 to 50, or one value (ws_flow_loop_normalize()).
    function loopFields(box, node) {
        var config = node.config;
        var mode = K.select([['list', t('fl_loop_mode_list')], ['count', t('fl_loop_mode_count')]], (config.mode === 'count') ? 'count' : 'list');

        mode.setAttribute('data-refocus', 'loop-mode-' + node.id);
        mode.addEventListener('change', function () {
            config.mode = mode.value;

            // An item of a count has no fields to name.
            if (config.mode === 'count') {
                config.fields = [];
            }

            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_loop_mode'), mode));

        if (config.mode === 'count') {
            box.appendChild(valueField(node, t('fl_loop_count'), config.count || '', 200, function (value) {
                config.count = value.trim();
                refreshNode(node);
            }, false, t('fl_loop_count_help'), function (source) {
                return fieldTakes(node, 'count', source);
            }, !fieldFallback(node, 'count')));

            return;
        }

        var fields = textInput((config.fields || []).join(', '), 400, function (value) {
            config.fields = [];
            value.split(',').forEach(function (part) {
                var key = part.trim().toLowerCase().replace(/[^a-z0-9_]/g, '').slice(0, 32);

                if (key && (config.fields.indexOf(key) === -1) && (config.fields.length < 10)) {
                    config.fields.push(key);
                }
            });
            refreshNode(node);
        });
        var path = textInput(config.path || '', 200, function (value) {
            config.path = value.replace(/[^A-Za-z0-9_.\-]/g, '');
            refreshNode(node);
        });

        box.appendChild(valueField(node, t('fl_loop_list'), config.list || '', 200, function (value) {
            config.list = value.trim();
            refreshNode(node);
        }, false, t('fl_loop_list_help'), function (source) {
            return fieldTakes(node, 'list', source);
        }, !fieldFallback(node, 'list')));
        box.appendChild(field(t('fl_loop_path'), path, t('fl_loop_path_help')));
        var named = rowsItemLabels(node);

        box.appendChild(field(t('fl_loop_fields'), fields, t('fl_loop_fields_help') + (named ? ' ' + t('fl_rows_item_help', Object.keys(named).map(function (key) {
            return key + ' (' + named[key] + ')';
        }).join(', ')) : '')));
    }

    // An End for each box: the loop it ends, and the one value of its body
    // gathered per item into its list.
    function loopEndFields(box, node) {
        var config = node.config;
        var options = [['', t('fl_loop_pick')]].concat(state.graph.nodes.filter(function (other) {
            return other.kind === 'for_each';
        }).map(function (other) {
            return [other.id, nameOf(other)];
        }));
        var pick = K.select(options, config.for_each || '');

        pick.addEventListener('change', function () {
            config.for_each = pick.value;
            drawEdges();
            refreshNode(node);
        });
        box.appendChild(field(t('fl_loop_ends'), pick));
        box.appendChild(valueField(node, t('fl_loop_collect'), config.collect || '', 200, function (value) {
            config.collect = value.trim();
            refreshNode(node);
        }, false, t('fl_loop_collect_help'), function (source) {
            return fieldTakes(node, 'collect', source);
        }, !fieldFallback(node, 'collect')));
    }

    function startFields(box, node) {
        var config = node.config;
        var delay = el('input', 'pg-input pg-input-sm wsf-number');

        delay.type = 'number';
        delay.min = '0';
        delay.max = '10080';
        delay.value = String(config.delay || 0);
        delay.addEventListener('input', function () {
            config.delay = clamp(parseInt(delay.value, 10) || 0, 0, 10080);
            refreshNode(node);
        });
        box.appendChild(listChoice('targets', t('fl_start_target'), '', t('fl_start_pick'), idsAndNames(stepLists().targets), config.target_id, 'start-target-' + node.id, function (value) {
            config.target_id = parseInt(value, 10) || 0;
            refreshNode(node);
            drawSettings();
        }));
        box.appendChild(field(t('fl_start_delay'), delay, t('fl_start_delay_help')));
    }

    // How long a delay box waits, in words: "2 hours", or that none is set;
    // in until mode "until <date>", with the time before or after it; a time of day
    // follows as ", at 09:00", alone as "until the next 09:00".
    function delayText(config) {
        var amount = parseInt(config.amount, 10);
        var clock = window.PGWsDates.clock(config.time);

        if (clock) {
            var plain = Object.assign({}, config, { time: '' });

            if ((config.mode !== 'until') && !(amount > 0)) {
                return t('fl_delay_next_time', clock);
            }

            return t('fl_delay_at_time', delayText(plain), clock);
        }

        if (config.mode === 'until') {
            var at = String(config.at || '').trim();
            var until = at ? t('fl_delay_until', at) : t('fl_delay_none');

            return (at && (amount > 0)) ? t((config.side === 'after') ? 'fl_delay_until_after' : 'fl_delay_until_before', delayText({ amount: amount, unit: config.unit }), at) : until;
        }

        var words = {
            minutes: ['fl_delay_minute', 'fl_delay_minutes'],
            hours: ['fl_delay_hour', 'fl_delay_hours'],
            days: ['fl_delay_day', 'fl_delay_days']
        }[config.unit] || ['fl_delay_minute', 'fl_delay_minutes'];

        if (!(amount > 0)) {
            return t('fl_delay_none');
        }

        return (amount === 1) ? t(words[0]) : t(words[1], amount);
    }

    // A delay box: for a time, how long it waits and the unit counted in;
    // until a date, the date (a value) and how long before or after it. At most 90
    // days (WS_FLOW_DELAY_MAX minutes).
    function delayFields(box, node) {
        var config = node.config;
        var until = config.mode === 'until';
        var mode = K.select([['for', t('fl_delay_mode_for')], ['until', t('fl_delay_mode_until')]], until ? 'until' : 'for');
        var amount = el('input', 'pg-input pg-input-sm wsf-number');
        var unit = K.select([
            ['minutes', t('fl_delay_unit_minutes')],
            ['hours', t('fl_delay_unit_hours')],
            ['days', t('fl_delay_unit_days')]
        ], config.unit || 'minutes');

        mode.addEventListener('change', function () {
            config.mode = mode.value;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_delay_mode'), mode));

        if (until) {
            box.appendChild(valueField(node, t('fl_delay_at'), config.at || '', 200, function (value) {
                config.at = value;
                refreshNode(node);
            }, false, t('fl_delay_at_help')));

            // Which side of the date its time lies on; before, as in boxes
            // drawn before the choice.
            var side = K.select([['before', t('fl_delay_side_before')], ['after', t('fl_delay_side_after')]], (config.side === 'after') ? 'after' : 'before');

            side.addEventListener('change', function () {
                config.side = side.value;
                refreshNode(node);
                redrawAmount();
            });
            box.appendChild(field(t('fl_delay_side'), side));
        }

        // The amount's field: with a time of day it may be 0, as its help says.
        var amountField = function () {
            amount.min = (until || config.time) ? '0' : '1';

            return field(t(!until ? 'fl_delay_amount' : ((config.side === 'after') ? 'fl_delay_after' : 'fl_delay_before')), amount, until ? '' : t(config.time ? 'fl_delay_help_time' : 'fl_delay_help'));
        };

        amount.type = 'number';
        amount.max = '129600';
        amount.value = (config.amount === '' || config.amount === undefined) ? '' : String(config.amount);
        amount.addEventListener('input', function () {
            config.amount = (amount.value === '') ? '' : clamp(parseInt(amount.value, 10) || 0, 0, 999999);
            refreshNode(node);
        });
        unit.addEventListener('change', function () {
            config.unit = unit.value;
            refreshNode(node);
        });

        var amountShown = box.appendChild(amountField());
        var redrawAmount = function () {
            var before = amountShown;

            amountShown = before.parentNode.insertBefore(amountField(), before);
            before.remove();
        };

        box.appendChild(field(t('fl_delay_unit'), unit));

        // A time of day the wait's end moves on to, in the site's zone
        // (ws_flow_delay_at_time()); empty for none. The change comes as the
        // field is left or its calendar moved: only the amount's field is
        // drawn again, or the control pressed next and the calendar would go
        // with the form.
        var clock = dateInput('time', config.time, function (typed) {
            var was = !!config.time;

            config.time = /^([01]?\d|2[0-3]):[0-5]\d$/.test(typed) ? typed : '';
            refreshNode(node);

            if (was !== !!config.time) {
                redrawAmount();
            }
        });

        box.appendChild(field(t('fl_delay_time'), clock, t('fl_delay_time_help')));

        // Until a date: whether a moment already passed lets the boxes
        // after it start (the default, as boxes drawn before) or ends the run.
        if (until) {
            var passed = K.select([['go', t('fl_delay_passed_go')], ['end', t('fl_delay_passed_end')]], (config.passed === 'end') ? 'end' : 'go');

            passed.addEventListener('change', function () {
                config.passed = passed.value;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_delay_passed'), passed));
        }
    }

    // How many times a step box tries again on its own after a failure,
    // and the minutes before each try (ws_flow_retry_normalize()).
    // A constants box's rows: a name (the key a thread reads), a type and a
    // value each; a name keeps to small letters, digits and _ as it is typed.
    function constantsFields(box, node) {
        var config = node.config;
        var list = el('div', 'wsf-constants');

        config.rows = Array.isArray(config.rows) ? config.rows : [];
        list.setAttribute('role', 'group');
        list.setAttribute('aria-label', t('fl_constants_rows'));

        config.rows.forEach(function (row, index) {
            var line = el('div', 'wsf-constant');
            var name = textInput(row.key, 32, function (value) {
                var clean = value.toLowerCase().replace(/\s+/g, '_').replace(/[^a-z0-9_]/g, '').slice(0, 32);

                row.key = clean;

                if (name.value !== clean) {
                    name.value = clean;
                }

                refreshNode(node);
            });
            var type = K.select([['text', t('fl_constants_text')], ['number', t('fl_constants_number')]], (row.type === 'number') ? 'number' : 'text');
            var value = textInput(row.value, 500, function (text) {
                row.value = text;
                refreshNode(node);
            });
            var remove = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('fl_constants_remove', row.key || String(index + 1)));

            name.placeholder = t('fl_constants_name');
            name.setAttribute('aria-label', t('fl_constants_name'));
            name.setAttribute('data-refocus', 'constant-' + node.id + '-' + index);
            type.setAttribute('aria-label', t('fl_constants_type'));
            type.addEventListener('change', function () {
                row.type = type.value;
                value.inputMode = (row.type === 'number') ? 'decimal' : 'text';
                refreshNode(node);
            });
            value.placeholder = t('fl_constants_value');
            value.setAttribute('aria-label', t('fl_constants_value'));
            value.inputMode = (row.type === 'number') ? 'decimal' : 'text';
            remove.addEventListener('click', function () {
                config.rows.splice(index, 1);
                state.refocus = 'constants-add-' + node.id;
                refreshNode(node);
                drawSettings();
            });

            line.appendChild(name);
            line.appendChild(type);
            line.appendChild(value);
            line.appendChild(remove);
            list.appendChild(line);
        });

        box.appendChild(el('div', 'pg-field-label', t('fl_constants_rows')));
        box.appendChild(list);

        var add = K.lookButton('pg-button pg-button-quiet pg-button-sm mb-5', t('fl_constants_add'), 'bi-plus-lg');

        add.setAttribute('data-refocus', 'constants-add-' + node.id);
        add.disabled = config.rows.length >= ((FL.limits && FL.limits.constants) || 20);
        add.addEventListener('click', function () {
            config.rows.push({ key: '', type: 'text', value: '' });
            state.refocus = 'constant-' + node.id + '-' + (config.rows.length - 1);
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(add);
        box.appendChild(el('p', 'small fg-secondary', t('fl_constants_help')));
    }

    // A derived value box's rule (FL.derived, ws_flow_derived_rules()): its
    // label, the type of the value it gives and whether it reads a second
    // and a third value; an unknown one as join, as the server keeps it.
    function derivedRule(key) {
        var rules = (FL.derived || {}).rules || [];
        var rule = rules.filter(function (item) { return item.key === key; })[0] || rules.filter(function (item) { return item.key === 'join'; })[0];

        return rule || { key: 'join', label: key || '', type: 'text', two: true, three: false };
    }

    // A derived value box: its rule, the values it works from (with value
    // chips) and what the rule takes beside them.
    function derivedFields(box, node) {
        var config = node.config;
        var lists = FL.derived || {};
        var operators = stepLists().operators;
        var rule = derivedRule(config.rule);
        var pick = K.select((lists.rules || []).map(function (item) { return [item.key, item.label]; }), rule.key);

        pick.addEventListener('change', function () {
            config.rule = pick.value;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_derived_rule'), pick));
        box.appendChild(valueField(node, t((rule.key === 'calculate') ? 'fl_derived_formula' : 'fl_derived_a'), config.a || '', 500, function (value) {
            config.a = value;
            refreshNode(node);
        }, false));

        if (rule.key === 'calculate') {
            derivedFunctions(box, lists.functions || []);
        }

        if (rule.key === 'compare') {
            var op = K.select((lists.operators || []).map(function (key) { return [key, operators[key] || key]; }), config.op || 'eq');

            op.addEventListener('change', function () {
                config.op = op.value;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_derived_op'), op));
        }

        if (rule.two) {
            var second = { add_days: 'fl_derived_days', replace: 'fl_derived_find', cut: 'fl_derived_length', split: 'fl_derived_split' }[rule.key] || 'fl_derived_b';

            box.appendChild(valueField(node, t(second), config.b || '', 500, function (value) {
                config.b = value;
                refreshNode(node);
            }, false));
        }

        if (rule.three) {
            box.appendChild(valueField(node, t((rule.key === 'split') ? 'fl_derived_part' : 'fl_derived_with'), config.c || '', 500, function (value) {
                config.c = value;
                refreshNode(node);
            }, false));
        }

        if ((rule.key === 'round') || (rule.key === 'calculate')) {
            var places = K.select([0, 1, 2, 3, 4, 5, 6].map(function (n) { return [String(n), String(n)]; }), String(config.places || 0));

            places.addEventListener('change', function () {
                config.places = parseInt(places.value, 10) || 0;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_derived_places'), places));
        }

        if (rule.key === 'date_format') {
            var format = K.select((lists.formats || []).map(function (item) { return [item.key, item.label]; }), config.format || 'Y-m-d');

            format.addEventListener('change', function () {
                config.format = format.value;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_derived_format'), format));
        }

        box.appendChild(el('p', 'small fg-secondary', t('fl_derived_help')));
    }

    // The calculate rule's help: the calculator's functions
    // (ws_calc_function_help()), each name with what it does on hover.
    function derivedFunctions(box, functions) {
        var help = el('p', 'small fg-secondary', t('fl_derived_formula_help') + ' ');

        functions.forEach(function (item, index) {
            var name = el('code', '', item.name);

            name.title = item.help;
            help.appendChild(name);

            if (index < functions.length - 1) {
                help.appendChild(document.createTextNode(', '));
            }
        });
        box.appendChild(help);
    }

    function retryFields(box, node) {
        var retry = (FL.steps || {}).retry || {};

        if ((retry.kinds || []).indexOf(node.kind) < 0) {
            return;
        }

        var config = node.config;
        var max = retry.max || 7;
        var afterMax = retry.after_max || 10080;
        var times = el('input', 'pg-input pg-input-sm wsf-number');
        var after = el('input', 'pg-input pg-input-sm wsf-number');

        times.type = 'number';
        times.min = '0';
        times.max = String(max);
        times.step = '1';
        times.value = String(config.retry || 0);
        times.addEventListener('input', function () {
            config.retry = clamp(parseInt(times.value, 10) || 0, 0, max);
            refreshNode(node);
        });
        after.type = 'number';
        after.min = '1';
        after.max = String(afterMax);
        after.step = '1';
        after.value = (config.retry_after === '' || config.retry_after === undefined || config.retry_after === null) ? '' : String(config.retry_after);
        after.addEventListener('input', function () {
            config.retry_after = (after.value === '') ? '' : clamp(parseInt(after.value, 10) || 1, 1, afterMax);
            refreshNode(node);
        });
        // Work somebody else does is not done twice (flow_retry.php).
        box.appendChild(field(t('fl_self_retry'), times, ((retry.work || []).indexOf(node.kind) < 0) ? t('fl_self_retry_help') : t('fl_self_retry_work_help')));
        box.appendChild(field(t('fl_self_retry_after'), after, t('fl_self_retry_after_help')));
    }

    // The sending hours as kept (ws_flow_hours_normalize()): off, Monday to
    // Friday, 09:00 to 20:00, waiting for the next hour that fits. Pure.
    function hoursOf(config) {
        var hours = (config && config.hours && typeof config.hours === 'object') ? config.hours : {};

        return {
            on: !!hours.on,
            days: Array.isArray(hours.days) ? hours.days.slice() : [1, 2, 3, 4, 5],
            from: hours.from || '09:00',
            to: hours.to || '20:00',
            outside: hours.outside === 'skip' ? 'skip' : 'wait'
        };
    }

    // What the folded row shows: off, or the hours. Pure.
    function hoursShown(hours) {
        return hours.on ? hours.from + '–' + hours.to : t('fl_hours_off');
    }

    // Sending hours of a box that sends (Post a message, Send an e-mail, an
    // SMS, a WhatsApp message): a folded row, off at first; on, the days,
    // from and to in the site's time zone and what it does outside them.
    function hoursFields(box, node) {
        if (((FL.steps || {}).hours_kinds || []).indexOf(node.kind) < 0) {
            return;
        }

        var hours = hoursOf(node.config);
        var fold = el('details', 'wsf-fold mb-5');
        var summary = el('summary', 'wsf-fold-head small fw-semibold');
        var shown = el('span', 'wsf-fold-shows fw-normal fg-secondary text-truncate', hoursShown(hours));
        var on = el('input', 'check m-0');
        var parts = el('div', hours.on ? '' : 'd-none');
        var days = el('div', 'wsf-people-list');
        var outside = K.select([['wait', t('fl_hours_wait')], ['skip', t('fl_hours_skip')]], hours.outside);
        var keep = function () {
            node.config.hours = hours;
            shown.textContent = hoursShown(hours);
            parts.classList.toggle('d-none', !hours.on);
            refreshNode(node);
        };

        fold.open = hours.on;
        summary.appendChild(el('i', 'bi bi-chevron-right'));
        summary.appendChild(el('span', '', t('fl_hours')));
        summary.appendChild(shown);
        fold.appendChild(summary);

        on.type = 'checkbox';
        on.checked = hours.on;
        on.addEventListener('change', function () {
            hours.on = on.checked;
            keep();
        });
        fold.appendChild(field(t('fl_hours_on'), on, t('fl_hours_help')));

        days.setAttribute('role', 'group');
        days.setAttribute('aria-label', t('fl_hours_days'));
        [1, 2, 3, 4, 5, 6, 7].forEach(function (day) {
            var row = el('label', 'wsf-person');
            var check = el('input', 'check m-0');

            check.type = 'checkbox';
            check.checked = hours.days.indexOf(day) !== -1;
            check.disabled = !state.edit;
            check.addEventListener('change', function () {
                hours.days = hours.days.filter(function (item) { return item !== day; });

                if (check.checked) {
                    hours.days.push(day);
                }

                hours.days.sort();
                keep();
            });
            row.appendChild(check);
            row.appendChild(document.createTextNode(t(DAYS[day])));
            days.appendChild(row);
        });
        parts.appendChild(field(t('fl_hours_days'), days));

        [['from', 'fl_cond_from'], ['to', 'fl_cond_to']].forEach(function (pair) {
            parts.appendChild(field(t(pair[1]), dateInput('time', hours[pair[0]], function (typed) {
                hours[pair[0]] = typed;
                keep();
            })));
        });

        outside.addEventListener('change', function () {
            hours.outside = outside.value;
            keep();
        });
        parts.appendChild(field(t('fl_hours_outside'), outside));
        fold.appendChild(parts);
        box.appendChild(fold);
    }

    // Who may be asked for approval in a channel (ws_flow_approvers), kept
    // for a minute: their ids, null while they are not known. A first call
    // asks the server and calls `then` with the answer in place.
    function approversOf(channelId, then) {
        var kept = state.approvers = state.approvers || {};
        var known = kept[channelId];

        if (!channelId || !state.edit) {
            return null;
        }

        if (!known || (Date.now() - known.at > 60000)) {
            var asked = kept[channelId] = { at: Date.now(), ids: known ? known.ids : null };

            K.api('ws_flow_approvers', { channel_id: channelId }).then(function (data) {
                var changed = JSON.stringify(asked.ids) !== JSON.stringify(data.people);

                asked.ids = data.people;

                if (changed) {
                    then();
                }
            }).catch(function () {
                // The whole team is offered; publishing says who cannot.
            });
        }

        return kept[channelId].ids;
    }

    // An approval box: the channel it asks in, the people asked, the text,
    // whether one approval or all of them settle it, and the hours it gives
    // them (WS_STEP_APPROVAL_CLOSES_MAX); the title is the box's.
    function approvalFields(box, node) {
        var config = node.config;
        var rule = K.select([['any', t('fl_approval_any')], ['all', t('fl_approval_all')]], config.rule || 'any');

        var pick = channelField(box, node, t('fl_approval_channel'), t('fl_post_pick'));
        var who = el('div', 'wsf-people');

        // Those who may answer in the channel; everybody while none is picked
        // or the answer is not here.
        var people = function () {
            var known = approversOf(config.channel_id, people);

            K.clear(who);
            peopleList(node, who, 'approvers', 50, t('fl_approval_who'), null, known);
        };

        people();
        pick.addEventListener('change', people);
        box.appendChild(field(t('fl_approval_who'), who, t('fl_approval_who_help')));
        box.appendChild(valueField(node, t('fl_description'), config.text, 4000, function (value) {
            config.text = value;
            refreshNode(node);
        }, true));
        rule.addEventListener('change', function () {
            config.rule = rule.value;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_approval_rule'), rule));
        closesField(box, node);

        // What Approve asks for (answer, answer_label): the box then gives
        // the answer, its number and who gave it (ws_step_outputs()).
        var answer = K.select([['none', t('fl_approval_answer_none')], ['text', t('fl_approval_answer_text')], ['number', t('fl_approval_answer_number')]], config.answer || 'none');

        answer.addEventListener('change', function () {
            config.answer = answer.value;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_approval_answer'), answer, t('fl_approval_answer_help')));

        if ((config.answer || 'none') !== 'none') {
            var question = el('input', 'pg-input pg-input-sm');

            question.type = 'text';
            question.maxLength = 120;
            question.value = config.answer_label || '';
            question.addEventListener('input', function () {
                config.answer_label = question.value;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_approval_answer_label'), question));
        }
    }

    // The hours an approval request stays open (closes_in, '' for no
    // deadline, else 1 to WS_STEP_APPROVAL_CLOSES_MAX): the approval box's
    // and that of an MCP box whose tool asks first.
    function closesField(box, node) {
        var config = node.config;
        var closes = el('input', 'pg-input pg-input-sm wsf-number');

        closes.type = 'number';
        closes.min = '1';
        closes.max = '720';
        closes.value = (config.closes_in === '' || config.closes_in === undefined || config.closes_in === null) ? '' : String(config.closes_in);
        closes.addEventListener('input', function () {
            config.closes_in = (closes.value === '') ? '' : clamp(parseInt(closes.value, 10) || 1, 1, 720);
            refreshNode(node);
        });
        box.appendChild(field(t('fl_approval_closes'), closes, t('fl_approval_closes_help')));
    }

    // A time the flow starts at: its first day and time, how it repeats, the
    // days of a weekly one and its last day, as a scheduled action's "when".
    function scheduleFields(box, node) {
        var config = node.config;
        var date = dateInput('date', config.date, function (typed) {
            config.date = typed;
            refreshNode(node);
        });
        var clock = dateInput('time', config.time, function (typed) {
            config.time = typed;
            refreshNode(node);
        });
        var repeats = stepLists().repeats;
        var repeat = K.select(Object.keys(repeats).map(function (key) { return [key, repeats[key]]; }), config.repeat || 'none');

        repeat.addEventListener('change', function () {
            config.repeat = repeat.value;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_when_date'), date, t('fl_when_help')));
        box.appendChild(field(t('fl_when_time'), clock));
        box.appendChild(field(t('fl_when_repeat'), repeat));

        if (['none', 'workdays'].indexOf(config.repeat || 'none') === -1) {
            var every = el('input', 'pg-input pg-input-sm wsf-number');

            every.type = 'number';
            every.min = '1';
            every.max = '720';
            every.value = String(config.every || 1);
            every.addEventListener('input', function () {
                config.every = clamp(parseInt(every.value, 10) || 1, 1, 720);
                refreshNode(node);
            });
            box.appendChild(field(t('fl_when_every'), every));
        }

        if (config.repeat === 'weekly') {
            var days = el('div', 'wsf-people-list');

            days.setAttribute('role', 'group');
            days.setAttribute('aria-label', t('fl_cond_weekdays'));
            [1, 2, 3, 4, 5, 6, 7].forEach(function (day) {
                var row = el('label', 'wsf-person');
                var check = el('input', 'check m-0');

                check.type = 'checkbox';
                check.checked = (config.days || []).indexOf(day) !== -1;
                check.disabled = !state.edit;
                check.addEventListener('change', function () {
                    var chosen = (config.days || []).filter(function (item) { return item !== day; });

                    if (check.checked) {
                        chosen.push(day);
                    }

                    config.days = chosen.sort();
                    refreshNode(node);
                });
                row.appendChild(check);
                row.appendChild(document.createTextNode(t(DAYS[day])));
                days.appendChild(row);
            });
            box.appendChild(field(t('fl_cond_weekdays'), days));
        }

        if ((config.repeat || 'none') !== 'none') {
            var until = dateInput('date', config.until, function (typed) {
                config.until = typed;
                refreshNode(node);
            });

            box.appendChild(field(t('fl_when_until'), until, t('fl_when_until_help')));
        }
    }

    // Something happening on the site: the event, narrowed to a form, the
    // status it moves to, or a channel, as the event rule takes it.
    function eventFields(box, node) {
        var config = node.config;
        var events = stepLists().events || { list: {}, forms: [], statuses: [] };
        var options = [['', t('fl_event_pick')]].concat(Object.keys(events.list).map(function (key) { return [key, events.list[key].label]; }));

        if (config.event && !events.list[config.event]) {
            options.push([config.event, config.event]);
        }

        var pick = K.select(options, config.event || '');
        var info = events.list[config.event] || null;

        pick.addEventListener('change', function () {
            config.event = pick.value;
            config.page_id = 0;
            config.status = '';
            config.channel_id = 0;
            delete config.untracked;
            delete config.days_before;

            // On for a box that starts hearing shipments now; a box kept
            // without the setting stays as it was.
            if (events.list[config.event] && events.list[config.event].untracked) {
                config.untracked = true;
            }

            if (events.list[config.event] && events.list[config.event].days_before) {
                config.days_before = events.list[config.event].days_before.first;
            }

            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_event'), pick, t('fl_event_help')));

        if (!info) {
            return;
        }

        if (info.filter === 'page') {
            var form = K.select([[0, t('fl_event_any_form')]].concat(events.forms || []), config.page_id || 0);

            form.addEventListener('change', function () {
                config.page_id = parseInt(form.value, 10) || 0;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_event_form'), form));
        }

        // A board's columns are a channel's: the channel first, then its
        // own columns (ws_events_channel_stages()).
        if (info.per_channel) {
            stageFilterFields(box, node, info);
            return;
        }

        if ((info.filter === 'status') || info.options) {
            var values = (info.filter === 'status') ? (events.statuses || []) : info.options;
            var status = K.select([['', info.any || t('fl_event_any_status')]].concat(values), config.status || '');

            status.addEventListener('change', function () {
                config.status = status.value;
                refreshNode(node);
            });
            box.appendChild(field(info.filter_label || t('fl_event_status'), status));
        }

        if (info.untracked) {
            var untracked = el('input', 'pg-checkbox');

            untracked.type = 'checkbox';
            untracked.checked = !!config.untracked;
            untracked.addEventListener('change', function () {
                if (untracked.checked) {
                    config.untracked = true;
                } else {
                    delete config.untracked;
                }

                refreshNode(node);
            });
            box.appendChild(field(info.untracked.label, untracked, info.untracked.help));
        }

        if (info.days_before) {
            box.appendChild(field(t('fl_days_before'), daysInput(node, 'days_before', info.days_before.first, info.days_before.max), t('fl_days_before_help')));
        }

        if (info.channel) {
            channelField(box, node, t('fl_event_channel'), t('fl_event_any_channel'), 'any');
        }
    }

    // The channel of "A task comes to a column" and the column, of the
    // columns its board made; changing the channel clears the column.
    function stageFilterFields(box, node, info) {
        var config = node.config;
        var place = channelPick(config, t('fl_event_any_channel'));

        place.addEventListener('change', function () {
            config.channel_id = parseInt(place.value, 10) || 0;
            config.status = '';
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_event_channel'), place));

        var columns = channelStages(config.channel_id);

        if (!config.channel_id || !columns.length) {
            box.appendChild(el('div', 'pg-field-help', t(config.channel_id ? 'fl_event_col_none' : 'fl_event_col_channel_first')));
            return;
        }

        var options = [['', info.any || t('fl_event_any_status')]].concat(columns.map(function (stage) { return [String(stage[0]), stage[1]]; }));

        if (config.status && !columns.some(function (stage) { return String(stage[0]) === String(config.status); })) {
            options.push([String(config.status), t('fl_board_col_gone')]);
        }

        var column = K.select(options, config.status ? String(config.status) : '');

        column.addEventListener('change', function () {
            config.status = column.value;
            refreshNode(node);
        });
        box.appendChild(field(info.filter_label || t('fl_event_status'), column));
    }

    // What happens to a row that starts a row box's flow (ws_flow_row_whats()).
    var ROW_WHATS = { created: 'fl_row_created', updated: 'fl_row_updated', deleted: 'fl_row_deleted' };

    // The table a row box waits on, of those the person reads; null for none.
    function rowTable(config) {
        return stepLists().tables.filter(function (table) { return table.id === config.table_id; })[0] || null;
    }

    // A row box in a few words: what happens, the table, the column a change
    // has to write.
    function rowMeta(config) {
        var table = rowTable(config);

        if (!config.table_id) {
            return t('fl_row_none');
        }

        var column = table ? table.columns.filter(function (item) { return item.id === config.column_id; })[0] : null;

        return t(ROW_WHATS[config.what] || 'fl_row_created') + ' · ' + (table ? table.name : '#' + config.table_id) + (column ? ' · ' + column.name : '');
    }

    // The values of a row's cells a row box gives beside the server's own
    // (ws_flow_row_outputs()): one per column of its table, by the column's
    // name; a list column's is a JSON list a For each box goes through. A
    // choice, money or a date has a second one, as the table writes it. A
    // row start box (joined false) gives no lookup and no rollup.
    function rowCellValues(config, joined) {
        var table = rowTable(config);
        var out = [];

        (table ? table.columns : []).forEach(function (column) {
            if (!joined && (['lookup', 'rollup'].indexOf(column.type) !== -1)) {
                return;
            }

            out.push({ key: 'cell_' + column.id, label: column.name, type: ((column.type === 'number') || (column.type === 'money')) ? 'number' : 'text', list: column.type === 'list' });

            if (cellWritten(table, column)) {
                out.push({ key: 'cell_' + column.id + '_text', label: t('fl_row_written', column.name), type: 'text' });
            }
        });

        return out;
    }

    // Whether a column has a value as its table writes it
    // (ws_flow_row_written_type()): a choice, money, a date, and a lookup or
    // rollup that shows one of them, or a column of a table the person does
    // not read: the flow runs as its owner, who may.
    function cellWritten(table, column) {
        var options = column.options || {};
        var other = 0;

        if (column.type === 'lookup') {
            other = ((table.columns.filter(function (item) { return item.id === options.link; })[0] || {}).options || {}).table || 0;
        } else if (column.type === 'rollup') {
            if (options.op === 'count') {
                return false;
            }

            other = options.table;
        } else {
            return ['status', 'money', 'date'].indexOf(column.type) !== -1;
        }

        var from = rowTable({ table_id: other });
        var shown = from ? from.columns.filter(function (item) { return item.id === options.column; })[0] : null;

        return !from || (!!shown && (['status', 'money', 'date'].indexOf(shown.type) !== -1));
    }

    // A row box's table, what happens to the row, and for a change the
    // column it has to write.
    function rowFields(box, node) {
        var config = node.config;
        var what = K.select(Object.keys(ROW_WHATS).map(function (key) { return [key, t(ROW_WHATS[key])]; }), config.what || 'created');

        what.addEventListener('change', function () {
            config.what = what.value;
            config.column_id = 0;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(tableChoice(node, 'tables', t('fl_row_table_help'), function () {
            config.column_id = 0;
        }));
        box.appendChild(field(t('fl_row_what'), what));

        var table = rowTable(config);

        if ((config.what !== 'updated') || !table) {
            return;
        }

        var column = K.select([[0, t('fl_row_any_column')]].concat(table.columns.map(function (item) { return [item.id, item.name]; })), config.column_id || 0);

        column.addEventListener('change', function () {
            config.column_id = parseInt(column.value, 10) || 0;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_row_column'), column, t('fl_row_column_help')));
    }

    // A start's number of days, 1 to max, kept in the setting `key`. Leaving
    // the field shows the number that is kept.
    function daysInput(node, key, first, max) {
        var days = el('input', 'pg-input pg-input-sm wsf-number');

        days.type = 'number';
        days.min = '1';
        days.max = String(max);
        days.value = String(node.config[key] || first);
        days.addEventListener('input', function () {
            node.config[key] = clamp(parseInt(days.value, 10) || 1, 1, max);
            refreshNode(node);
        });
        days.addEventListener('change', function () {
            days.value = String(node.config[key] || first);
        });

        return days;
    }

    // A box on customers who stopped ordering: the days since their last
    // order (1 to WS_FLOW_NO_ORDER_DAYS_MAX).
    function noOrderFields(box, node) {
        box.appendChild(field(t('fl_no_order_days'), daysInput(node, 'days', 30, 3650), t('fl_no_order_days_help')));
    }

    // The names a web address box reads, as the server keeps them
    // (ws_flow_web_normalize()).
    function webFieldKeys(config) {
        return (config.fields || []).map(function (item) { return item.key || ''; }).filter(function (key) {
            return /^[a-z_][a-z0-9_]{0,31}$/.test(key);
        });
    }

    // A web address box's fields: a name (small letters, digits and _ as it
    // is typed) and a type each, at most FL.limits.web_fields.
    function webFields(box, node) {
        var config = node.config;
        var list = el('div', 'wsf-constants');

        config.fields = Array.isArray(config.fields) ? config.fields : [];
        list.setAttribute('role', 'group');
        list.setAttribute('aria-label', t('fl_web_fields'));

        config.fields.forEach(function (item, index) {
            var line = el('div', 'wsf-constant');
            // A name the server keeps: no digit first (ws_flow_web_normalize()
            // drops such a field when the flow is saved).
            var name = textInput(item.key, 32, function (value) {
                var clean = value.toLowerCase().replace(/\s+/g, '_').replace(/[^a-z0-9_]/g, '').replace(/^[0-9]+/, '').slice(0, 32);

                item.key = clean;

                if (name.value !== clean) {
                    name.value = clean;
                }

                refreshNode(node);
            });
            var type = K.select([['text', t('fl_constants_text')], ['number', t('fl_constants_number')]], (item.type === 'number') ? 'number' : 'text');
            var remove = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('fl_constants_remove', item.key || String(index + 1)));

            name.placeholder = t('fl_web_field_name');
            name.setAttribute('aria-label', t('fl_web_field_name'));
            name.setAttribute('data-refocus', 'web-field-' + node.id + '-' + index);
            type.setAttribute('aria-label', t('fl_constants_type'));
            type.addEventListener('change', function () {
                item.type = type.value;
                refreshNode(node);
            });
            remove.addEventListener('click', function () {
                config.fields.splice(index, 1);
                state.refocus = 'web-add-' + node.id;
                refreshNode(node);
                drawSettings();
            });

            // A name, a type and its remove button: the constants' row has
            // a value column besides, which would leave the name a third of
            // the side panel and cut it after a few letters.
            line.style.gridTemplateColumns = 'minmax(0, 1fr) 6.5rem auto';
            line.appendChild(name);
            line.appendChild(type);
            line.appendChild(remove);
            list.appendChild(line);
        });

        box.appendChild(el('div', 'pg-field-label', t('fl_web_fields')));
        box.appendChild(list);

        var add = K.lookButton('pg-button pg-button-quiet pg-button-sm mb-5', t('fl_web_field_add'), 'bi-plus-lg');

        add.setAttribute('data-refocus', 'web-add-' + node.id);
        add.disabled = config.fields.length >= ((FL.limits && FL.limits.web_fields) || 20);
        add.addEventListener('click', function () {
            config.fields.push({ key: '', type: 'text' });
            state.refocus = 'web-field-' + node.id + '-' + (config.fields.length - 1);
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(add);
        box.appendChild(el('p', 'small fg-secondary', t('fl_web_fields_help')));
    }

    // The flow's web address (ws_flow_web_address action): only to whoever
    // may edit the flow, read when the box is drawn; Copy puts it on the
    // clipboard (a phone selects a read-only field badly), and making it
    // again ends the old one, after a question in the workspace's dialog.
    function webAddressField(box) {
        var flow = state.flow;
        var url = el('input', 'pg-input pg-input-sm font-monospace');
        var tools = el('div', 'd-flex flex-wrap gap-2 mt-2');
        var copy = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_copy'), 'bi-clipboard');
        var renew = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_web_address_make'), 'bi-arrow-repeat');
        var known = el('p', 'small fg-warning mt-2 mb-0');
        var show = function (address) {
            url.value = address || '';
            url.placeholder = t('fl_web_address_none');
            copy.hidden = !address;
            // The line stays until the address is renewed after a take-over.
            known.hidden = !address || !flow.web_known;
            renew.lastChild.textContent = address ? t('fl_web_address_renew') : t('fl_web_address_make');
        };
        var make = function () {
            renew.disabled = true;
            K.api('ws_flow_web_address', { flow_id: flow.id, renew: 1 }).then(function (data) {
                renew.disabled = false;
                flow.web_known = '';
                show(data.url);
            }).catch(function (error) {
                renew.disabled = false;
                K.fail(error);
            });
        };

        if (!state.edit || !flow || !flow.id) {
            return;
        }

        url.readOnly = true;
        url.setAttribute('aria-label', t('fl_web_address'));
        url.addEventListener('focus', function () { url.select(); });
        copy.addEventListener('click', function () {
            if (url.value) {
                K.copyText(url.value);
            }
        });
        renew.addEventListener('click', function () {
            if (!url.value) {
                make();

                return;
            }

            K.ask(t('fl_web_address_renew_confirm'), t('fl_web_address_renew'), true).then(function (yes) {
                if (yes) {
                    make();
                }
            });
        });
        var holder = field(t('fl_web_address'), url, t('fl_web_address_help'));

        known.appendChild(K.icon('bi-exclamation-triangle'));
        known.appendChild(document.createTextNode(' ' + t('fl_web_known_line')));
        holder.appendChild(known);
        tools.appendChild(copy);
        tools.appendChild(renew);
        holder.appendChild(tools);
        box.appendChild(holder);
        show('');
        K.api('ws_flow_web_address', { flow_id: flow.id }).then(function (data) {
            show(data.url);
        }).catch(function () {});
    }

    // When a run tells the flow's owner it ended (ws_flow_tell_normalize()):
    // every run is kept as no key, as the server keeps it.
    function tellField(box, node) {
        var tell = K.select([
            ['every', t('fl_tell_every')],
            ['failures', t('fl_tell_failures')],
            ['never', t('fl_tell_never')]
        ], node.config.tell || 'every');

        tell.addEventListener('change', function () {
            if (tell.value === 'every') {
                delete node.config.tell;
            } else {
                node.config.tell = tell.value;
            }

            refreshNode(node);
        });
        box.appendChild(field(t('fl_tell'), tell, t('fl_tell_help')));
    }

    // ── Boxes that add or change a row ─────────────────────────────────

    // The tables such a box may write in: those the person may change rows
    // of (ws_flow_row_tables(), edit), as ws_step_row_check() asks, with a
    // column that keeps what is written (ws_flow_table_writable()).
    function rowWriteTables() {
        return stepLists().tables.filter(function (table) { return !!table.edit && (rowWriteColumns(table).length > 0); });
    }

    function rowWriteTable(config) {
        return rowWriteTables().filter(function (table) { return table.id === config.table_id; })[0] || null;
    }

    // The columns it writes: all but formulas, which are worked out.
    function rowWriteColumns(table) {
        return table ? table.columns.filter(function (column) { return ['formula', 'lookup', 'rollup'].indexOf(column.type) === -1; }) : [];
    }

    // A lookup or rollup is worked out per page from another table, after
    // the conditions and the sort: neither is offered to them.
    function rowQueryColumns(table) {
        return table ? table.columns.filter(function (column) { return ['lookup', 'rollup'].indexOf(column.type) === -1; }) : [];
    }

    // A box's cells as an object, column id => value; null for a text that
    // is no JSON object (a value outside quotes, written over the API).
    function rowCells(text) {
        var cells;

        if (!text) {
            return {};
        }

        try {
            cells = JSON.parse(text);
        } catch (error) {
            return null;
        }

        return (cells && (typeof cells === 'object') && !Array.isArray(cells)) ? cells : null;
    }

    // Its table, and the row a change or a read finds: its number, its id
    // (a value by its name) or the last row.
    function rowWriteMeta(node) {
        var config = node.config;
        var table = rowTable(config);
        var row = valueLabel(node, (config.row || '').trim());

        if (!config.table_id) {
            return t('fl_row_none');
        }

        var name = table ? table.name : '#' + config.table_id;

        // A read by conditions names how many it has.
        if ((node.kind === 'rows_get') || ((node.kind === 'row_get') && (config.by === 'match'))) {
            var count = whereList(config.where).length;

            return count ? t('fl_rows_meta_where', name, count) : name;
        }

        if ((node.kind !== 'row_set') && (node.kind !== 'row_get')) {
            return name;
        }

        var by = rowWay(config);

        if (by === 'last') {
            return t('fl_rows_meta_last', name);
        }

        if (!row) {
            return name;
        }

        return (by === 'id') ? t('fl_rows_meta_id', name, row) : t('fl_rows_meta', name, row);
    }

    // Money's decimals, as the table keeps its column (2 unless it says).
    function cellPlaces(column) {
        var places = parseInt((column.options || {}).decimals, 10);

        return isNaN(places) ? 2 : Math.max(0, Math.min(places, 6));
    }

    // A cell as its field shows it: money in minor units as an amount, a
    // number with the site's decimal mark (siteShown()); an amount added to
    // the cell ("+1250") keeps its plus.
    function cellShown(column, value) {
        if ((value === null) || (value === undefined)) {
            return '';
        }

        if (((column.type === 'number') || (column.type === 'money')) && (typeof value === 'string') && /^\+-?\d+(\.\d+)?$/.test(value.trim())) {
            return '+' + cellShown(column, Number(value.trim().slice(1)));
        }

        if ((column.type === 'money') && (typeof value === 'number')) {
            return siteShown((value / Math.pow(10, cellPlaces(column))).toFixed(cellPlaces(column)));
        }

        // A row link is the linked row's id, never grouped as a figure.
        if ((typeof value === 'number') && (column.type !== 'row')) {
            return siteShown(value);
        }

        // A list one item a line, numbers the site's way.
        if ((column.type === 'list') && Array.isArray(value)) {
            return value.map(function (item) { return (typeof item === 'number') ? siteShown(item) : String(item); }).join('\n');
        }

        return (typeof value === 'object') ? JSON.stringify(value) : String(value);
    }

    // What a field typed keeps, as the table takes it: nothing for an empty
    // field, a number typed the site's way as a number (siteNumber(); money
    // in minor units, rounded), a text otherwise; a value from a box before
    // stays a text the run fills. A number or money typed after "+" is added
    // to what the row holds: kept as "+" and its machine form ("+1250").
    function cellKept(column, text) {
        var typed = text.trim();

        if (typed === '') {
            return undefined;
        }

        if (((column.type === 'number') || (column.type === 'money')) && (typed.charAt(0) === '+')) {
            var amount = siteNumber(typed.slice(1).trim());

            if (amount === null) {
                return typed;
            }

            return '+' + ((column.type === 'money') ? Math.round(Number(amount) * Math.pow(10, cellPlaces(column))) : Number(amount));
        }

        if (((column.type === 'number') && (siteNumber(typed) !== null)) || (((column.type === 'person') || (column.type === 'row')) && /^\d+$/.test(typed))) {
            return Number((column.type === 'number') ? siteNumber(typed) : typed);
        }

        if ((column.type === 'money') && (siteNumber(typed) !== null)) {
            return Math.round(Number(siteNumber(typed)) * Math.pow(10, cellPlaces(column)));
        }

        // A list one item a line, kept as a list; a value from a box before
        // (a list a box read) stays a text the run fills, which the table
        // reads as a JSON list or one item a line.
        if (column.type === 'list') {
            return /\{\{/.test(typed) ? typed : typed.split(/\r\n|\r|\n/).map(function (item) {
                var number = ((column.options || {}).of === 'number') ? siteNumber(item.trim()) : null;

                return (number !== null) ? Number(number) : item.trim();
            }).filter(function (item) { return item !== ''; });
        }

        return (column.type === 'text') ? text : typed;
    }

    // One cell written, or left out; the other cells stay as they are, so
    // a column of another table, kept from the API, is never lost.
    function setCell(node, id, value) {
        var cells = rowCells(node.config.cells) || {};

        if (value === undefined) {
            delete cells[id];
        } else {
            cells[id] = value;
        }

        node.config.cells = Object.keys(cells).length ? JSON.stringify(cells) : '';
        refreshNode(node);
    }

    // The field of one column: a choice for a checkbox and a status, a kind
    // and a number for a record link, else a text taking values.
    function cellField(node, column, value) {
        var id = String(column.id);
        var options = column.options || {};

        if ((column.type === 'checkbox') || (column.type === 'status')) {
            var current = ((value === null) || (value === undefined)) ? '' : String(value);
            var choices = (column.type === 'checkbox') ? [['true', t('fl_change_yes')], ['false', t('fl_change_no')]]
                : (options.choices || []).map(function (choice) { return [String(choice.key), choice.label]; });

            if (current && !choices.some(function (choice) { return choice[0] === current; })) {
                choices.push([current, current]);
            }

            var pick = K.select([['', t('fl_rows_unset')]].concat(choices), current);

            pick.setAttribute('data-refocus', 'rows-cell-' + node.id + '-' + id);
            pick.addEventListener('change', function () {
                setCell(node, id, (pick.value === '') ? undefined : ((column.type === 'checkbox') ? (pick.value === 'true') : pick.value));
            });

            return field(column.name, pick);
        }

        if (column.type === 'link') {
            return linkField(node, column, value);
        }

        var help = { money: t('fl_rows_cell_money_help'), date: t(options.time ? 'fl_rows_time_help' : 'fl_rows_date_help'), person: t('fl_rows_person_help'), list: t('fl_rows_list_help'), row: t('fl_rows_row_help') }[column.type] || '';

        return valueField(node, column.name, cellShown(column, value), 4000, function (text) {
            setCell(node, id, cellKept(column, text));
        }, (column.type === 'text') || (column.type === 'list'), help);
    }

    // A record link: its kind (one of the column's, when it names any) and
    // its number, kept once both are given.
    function linkField(node, column, value) {
        var id = String(column.id);
        var link = { kind: (value && value.kind) ? String(value.kind) : '', id: (value && (value.id !== undefined)) ? String(value.id) : '' };
        var kinds = (column.options || {}).kinds || [];
        var wrap = el('fieldset', 'mb-5');
        var keep = function () {
            setCell(node, id, (link.kind && link.id.trim()) ? { kind: link.kind, id: /^\d+$/.test(link.id.trim()) ? Number(link.id.trim()) : link.id.trim() } : undefined);
        };
        var kind;

        if (kinds.length) {
            kind = K.select([['', t('fl_rows_unset')]].concat(kinds.map(function (item) { return [item, item]; })
                .concat(((link.kind !== '') && (kinds.indexOf(link.kind) === -1)) ? [[link.kind, link.kind]] : [])), link.kind);
            kind.addEventListener('change', function () {
                link.kind = kind.value;
                keep();
            });
        } else {
            kind = textInput(link.kind, 32, function (text) {
                link.kind = text.trim();
                keep();
            });
        }

        kind.setAttribute('data-refocus', 'rows-link-' + node.id + '-' + id);
        wrap.appendChild(el('legend', 'pg-field-label', column.name));
        wrap.appendChild(field(t('fl_rows_link_kind'), kind));
        wrap.appendChild(valueField(node, t('fl_rows_link_id'), link.id, 200, function (text) {
            link.id = text;
            keep();
        }, false));

        return wrap;
    }

    // The ways a row box finds its row (ws_step_row_bys()) as the list
    // offers them: its number in the table first, the way of a new box; a
    // read also by conditions (ws_step_row_get_bys()).
    function rowByOptions(kind) {
        var ways = [['position', t('fl_rows_by_position')], ['number', t('fl_rows_by_number')], ['key', t('fl_rows_by_key')], ['id', t('fl_rows_by_id')], ['last', t('fl_rows_by_last')]];

        return (kind === 'row_get') ? ways.concat([['match', t('fl_rows_by_match')]]) : ways;
    }

    // The way a row box's settings keep (ws_step_row_way()): none or an
    // unknown one is by its id, as a box saved before the choice meant.
    function rowWay(config) {
        return (['id', 'position', 'number', 'key', 'last', 'match'].indexOf(config.by) !== -1) ? config.by : 'id';
    }

    // How a box that reads or changes a row finds it, then its row: a number
    // or one value for the first two ways, nothing for the last row. A read
    // box says what a missing row gives, its found value named as the value
    // list names it.
    function rowByField(box, node) {
        var config = node.config;
        var by = rowWay(config);
        var pick = K.select(rowByOptions(node.kind), by);
        var found = ((FL.outputs || {}).row_get || []).filter(function (item) { return item.key === 'found'; })[0];
        var missing = t('fl_rows_get_missing_help', found ? found.label : 'found');

        pick.setAttribute('data-refocus', 'rows-by-' + node.id);
        pick.addEventListener('change', function () {
            config.by = pick.value;

            if ((config.by === 'last') || (config.by === 'match')) {
                config.row = '';
            } else if ((node.kind === 'row_get') && (config.by === 'position') && !String(config.row || '').trim()) {
                config.row = '1';
            }

            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_rows_by'), pick, (by === 'last') ? t('fl_rows_last_help') : ((by === 'match') ? t('fl_rows_match_help') + ' ' + missing : '')));

        if (by === 'last') {
            return;
        }

        // The first row that meets conditions: the conditions in its place.
        if (by === 'match') {
            whereFields(box, node);
            return;
        }

        var help = t({ position: 'fl_rows_position_help', number: 'fl_rows_number_help', key: 'fl_rows_key_help' }[by] || 'fl_rows_id_help');

        if (node.kind === 'row_get') {
            help += ' ' + missing;
        }

        box.appendChild(valueField(node, t('fl_rows_row'), config.row, 200, function (value) {
            config.row = value;
            refreshNode(node);
        }, false, help));
    }

    // A box that reads a row: a table the person reads (ws_flow_row_tables(),
    // as ws_step_row_get_check() asks at view) and the row, found by its
    // number, its id or as the last row. Its cells are offered to the boxes
    // after it (boxValues()).
    function rowGetFields(box, node) {
        var config = node.config;

        box.appendChild(tableChoice(node, 'tables', t('fl_rows_read_help'), function () {
            // Conditions name the columns of the table they were made on.
            config.where = '';
        }));
        rowByField(box, node);
    }

    // The conditions a box keeps, a JSON list of column, op and value
    // (ws_wtable_where_list()); a text it cannot read is none. named: the
    // column is a record field's key, not a table column's number.
    function whereList(text, named) {
        var list;

        try {
            list = text ? JSON.parse(text) : [];
        } catch (error) {
            list = [];
        }

        return (Array.isArray(list) ? list : []).filter(function (item) {
            return item && (typeof item === 'object') && !Array.isArray(item);
        }).map(function (item) {
            return { column: named ? ((typeof item.column === 'string') ? item.column : '') : (parseInt(item.column, 10) || 0), op: (typeof item.op === 'string') ? item.op : '', value: ((item.value === undefined) || (item.value === null)) ? '' : String(item.value) };
        });
    }

    // Is a text one value of the run alone, as a condition takes it?
    function oneValue(text) {
        return /^\{\{[^{}]+\}\}$/.test(String(text).trim());
    }

    // A condition's value as its field shows it (ws_wtable_where_value()):
    // money kept in minor units shown as an amount, a number with the
    // site's decimal mark; a value of the run as it is.
    function whereShown(column, value) {
        if (!oneValue(value) && (column.type === 'money') && /^-?\d+$/.test(value)) {
            return cellShown(column, Number(value));
        }

        return (!oneValue(value) && ((column.type === 'number') || (column.type === 'formula'))) ? siteShown(value) : value;
    }

    // A condition's value as the box keeps it: an amount typed the site's
    // way in minor units, a number as a machine figure (siteNumber()), the
    // rest as typed.
    function whereKept(column, text) {
        var typed = text.trim();
        var number = (!oneValue(typed) && ['money', 'number', 'formula'].indexOf(column.type) !== -1) ? siteNumber(typed) : null;

        if (number === null) {
            return typed;
        }

        return (column.type === 'money') ? String(Math.round(Number(number) * Math.pow(10, cellPlaces(column)))) : number;
    }

    // The value a condition compares with, by its column: a status and a
    // checkbox chosen from what they hold, anything else typed or one
    // value of the run.
    function whereValueField(node, column, item, keep) {
        var current = String(item.value || '');

        if ((column.type === 'status') || (column.type === 'checkbox')) {
            var choices = (column.type === 'checkbox')
                ? ((node.kind === 'records_find') ? [['1', t('fl_find_yes')], ['0', t('fl_find_no')]] : [['1', t('fl_rows_where_ticked')], ['0', t('fl_rows_where_unticked')]])
                : [['', t('fl_rows_where_value')]].concat(((column.options || {}).choices || []).map(function (choice) { return [String(choice.key), choice.label]; }));

            if (current && !choices.some(function (choice) { return choice[0] === current; })) {
                choices.push([current, current]);
            }

            var pick = K.select(choices, (column.type === 'checkbox') ? ((current === '0') ? '0' : '1') : current);

            pick.addEventListener('change', function () {
                item.value = pick.value;
                keep();
            });

            return field(t('fl_rows_where_value'), pick);
        }

        var help = { money: t('fl_rows_money_help'), date: t(((column.options || {}).time) ? 'fl_rows_time_help' : 'fl_rows_date_help') }[column.type] || '';

        help = ((node.kind === 'records_find') && (column.type === 'number')) ? t('fl_find_number_help') : help;

        var wrap = valueField(node, t('fl_rows_where_value'), whereShown(column, current), 500, function (text) {
            item.value = whereKept(column, text);
            keep();
        }, false, help);
        var input = wrap.querySelector('.wsf-values');
        var holder = wrap.querySelector('.wsf-values-box');

        if (holder) {
            holder.classList.add('flex-fill', 'min-w-0');
        }

        currencyBeside(input, shopMoney(column), holder);

        return wrap;
    }

    // A tried box's conditions in words, a line each: the column's name, the
    // comparison and the value. Any other text of a box comes back as it is.
    function whereSaid(node, text) {
        var finds = !!node && (node.kind === 'records_find');

        if ((!finds && (!node || (node.kind !== 'rows_get'))) || (String(text).charAt(0) !== '[')) {
            return text;
        }

        var columns = finds ? ((recordRead(node.config) || {}).where || []) : rowQueryColumns(rowTable(node.config));
        var operators = stepLists().where.operators;

        return whereList(text, finds).map(function (item) {
            var column = columns.filter(function (one) { return one.id === item.column; })[0] || { name: '#' + item.column, type: '' };
            var value = String(item.value || '');

            if ((item.op === 'empty') || (item.op === 'not_empty')) {
                value = '';
            } else if (column.type === 'checkbox') {
                value = finds ? t((value === '0') ? 'fl_find_no' : 'fl_find_yes') : t((value === '0') ? 'fl_rows_where_unticked' : 'fl_rows_where_ticked');
            } else if (column.type === 'status') {
                value = (((column.options || {}).choices || []).filter(function (choice) { return String(choice.key) === value; })[0] || { label: value }).label;
            } else {
                value = whereShown(column, value);
            }

            return (column.name + ' ' + (operators[item.op] || item.op) + ' ' + value).trim();
        }).join('\n') || text;
    }

    // A box's conditions (ws_flow_js_where()): how they join, then each its
    // column, a comparison that column's type takes and, unless it asks for
    // an empty cell, the value it compares with; at most ten. A box that
    // finds records compares its kind's fields, each named by its key.
    function whereFields(box, node) {
        var config = node.config;
        var finds = (node.kind === 'records_find');
        var table = finds ? recordRead(config) : rowTable(config);
        var columns = finds ? ((table || {}).where || []) : rowQueryColumns(table);
        var info = stepLists().where;
        var list = whereList(config.where, finds);
        var keep = function () {
            config.where = list.length ? JSON.stringify(list) : '';
            refreshNode(node);
        };

        box.appendChild(el('div', 'pg-field-label', t(finds ? 'fl_find_where' : 'fl_rows_where')));

        if (list.length > 1) {
            var join = K.select([['all', t('fl_rows_where_all')], ['any', t('fl_rows_where_any')]], (config.match === 'any') ? 'any' : 'all');

            join.setAttribute('data-refocus', 'rows-match-' + node.id);
            join.addEventListener('change', function () {
                config.match = join.value;
                refreshNode(node);
            });
            box.appendChild(field(t(finds ? 'fl_find_match' : 'fl_rows_where_match'), join));
        }

        list.forEach(function (item, index) {
            var column = columns.filter(function (one) { return one.id === item.column; })[0] || null;
            var ops = column ? (info.types[column.type] || []) : [];
            var wrap = el('fieldset', 'mb-5');
            var line = el('div', 'wsf-constant wsf-where');
            var pick = K.select([[0, t(finds ? 'fl_find_field' : 'fl_rows_where_column')]].concat(columns.map(function (one) { return [one.id, one.name]; }))
                .concat((item.column && !column) ? [[item.column, '#' + item.column]] : []), item.column || 0);
            var op = K.select(ops.concat(((item.op !== '') && (ops.indexOf(item.op) === -1)) ? [item.op] : []).map(function (key) {
                return [key, info.operators[key] || key];
            }), item.op);
            var remove = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('fl_rows_where_remove'));

            pick.setAttribute('aria-label', t(finds ? 'fl_find_field' : 'fl_rows_where_column'));
            pick.setAttribute('data-refocus', 'rows-where-' + node.id + '-' + index);
            pick.disabled = !state.edit;
            pick.addEventListener('change', function () {
                var next = columns.filter(function (one) { return String(one.id) === pick.value; })[0] || null;
                var takes = next ? (info.types[next.type] || []) : [];

                item.column = next ? next.id : 0;
                item.op = (takes.indexOf(item.op) !== -1) ? item.op : (takes[0] || '');
                // A checkbox is compared with ticked until it is chosen otherwise.
                item.value = (next && (next.type === 'checkbox')) ? '1' : '';
                keep();
                drawSettings();
            });
            op.setAttribute('aria-label', t('fl_rows_where_op'));
            op.disabled = !state.edit || !column;
            op.addEventListener('change', function () {
                item.op = op.value;
                keep();
                drawSettings();
            });
            remove.disabled = !state.edit;
            remove.addEventListener('click', function () {
                list.splice(index, 1);
                state.refocus = 'rows-where-add-' + node.id;
                keep();
                drawSettings();
            });

            line.appendChild(pick);
            line.appendChild(remove);
            line.appendChild(op);
            wrap.appendChild(line);

            if (column && (item.op !== 'empty') && (item.op !== 'not_empty')) {
                wrap.appendChild(whereValueField(node, column, item, keep));
            }

            box.appendChild(wrap);
        });

        var add = K.lookButton('pg-button pg-button-quiet pg-button-sm mb-5', t('fl_rows_where_add'), 'bi-plus-lg');

        add.setAttribute('data-refocus', 'rows-where-add-' + node.id);
        add.disabled = !state.edit || !table || (list.length >= (info.most || 10));
        add.addEventListener('click', function () {
            var first = columns[0] || null;

            list.push({ column: first ? first.id : 0, op: first ? ((info.types[first.type] || [])[0] || '') : '', value: (first && (first.type === 'checkbox')) ? '1' : '' });
            state.refocus = 'rows-where-' + node.id + '-' + (list.length - 1);
            keep();
            drawSettings();
        });
        box.appendChild(add);

        if (!list.length && ((node.kind === 'rows_get') || (finds && table))) {
            box.appendChild(el('p', 'small fg-secondary', t(finds ? 'fl_find_none' : 'fl_rows_where_none')));
        }
    }

    // A box that reads rows: a table the person reads, its conditions, the
    // column its list is sorted by and which way, and how many rows the
    // list holds (ws_step_rows_get_normalize()). Its count, totals and
    // list are offered to the boxes after it (boxValues()).
    function rowsGetFields(box, node) {
        var config = node.config;
        var table = rowTable(config);
        var columns = rowQueryColumns(table);
        var most = stepLists().where.limit || 50;

        box.appendChild(tableChoice(node, 'tables', t('fl_rows_get_help'), function () {
            // Conditions and a sort name the columns of the table they were made on.
            config.where = '';
            config.sort = 0;
        }));
        whereFields(box, node);

        var sort = K.select([[0, t('fl_rows_sort_table')]].concat(columns.map(function (one) { return [one.id, one.name]; }))
            .concat((config.sort && !columns.some(function (one) { return one.id === config.sort; })) ? [[config.sort, '#' + config.sort]] : []), config.sort || 0);
        var dir = K.select([['asc', t('fl_rows_dir_asc')], ['desc', t('fl_rows_dir_desc')]], (config.dir === 'desc') ? 'desc' : 'asc');
        var limit = el('input', 'pg-input pg-input-sm wsf-number');

        sort.setAttribute('data-refocus', 'rows-sort-' + node.id);
        sort.addEventListener('change', function () {
            config.sort = parseInt(sort.value, 10) || 0;
            refreshNode(node);
        });
        dir.addEventListener('change', function () {
            config.dir = dir.value;
            refreshNode(node);
        });
        limit.type = 'number';
        limit.min = '1';
        limit.max = String(most);
        limit.value = String(config.limit || most);
        limit.addEventListener('input', function () {
            var typed = parseInt(limit.value, 10);

            config.limit = isNaN(typed) ? most : Math.max(1, Math.min(most, typed));
            refreshNode(node);
        });
        box.appendChild(field(t('fl_rows_sort'), sort));
        box.appendChild(field(t('fl_rows_dir'), dir, t('fl_rows_dir_help')));
        box.appendChild(field(t('fl_rows_limit'), limit, t('fl_rows_limit_help')));
    }

    // The totals a box that reads rows gives beside its count and list
    // (ws_step_rows_get_outputs()): the sum, average, smallest and largest
    // value of each number, money and formula column of its table, one of
    // money a second time as the table writes the amount.
    function rowsTotalValues(config) {
        var table = rowTable(config);
        var words = { sum: 'fl_rows_sum', avg: 'fl_rows_avg', min: 'fl_rows_min', max: 'fl_rows_max' };
        var out = [];

        (table ? table.columns : []).forEach(function (column) {
            if (['number', 'money', 'formula'].indexOf(column.type) !== -1) {
                Object.keys(words).forEach(function (what) {
                    var label = t(words[what], column.name);

                    out.push({ key: what + '_' + column.id, label: label, type: 'number' });

                    if (column.type === 'money') {
                        out.push({ key: what + '_' + column.id + '_text', label: t('fl_row_written', label), type: 'text' });
                    }
                });
            }
        });

        return out;
    }

    // The fields of an item of the list a For each box walks, named as its
    // table names them when the list is the rows a box read: the row's id
    // and number and one per column (ws_step_rows_get_items()), or as the
    // record's kind names them when it is the records a box found; else null.
    function rowsItemLabels(loop) {
        var match = /^\{\{node\.([a-z][a-z0-9_]{0,31})\.(rows|list|sums)\}\}$/.exec(String((loop.config || {}).list || '').trim());
        var source = match ? nodeById(match[1]) : null;

        if (source && (source.kind === 'records_find')) {
            return recordsItemLabels(source.config, match[2]);
        }

        var table = (source && (source.kind === 'rows_get') && (match[2] === 'rows')) ? rowTable(source.config) : null;

        if (!table) {
            return null;
        }

        var labels = { row_id: t('fl_rows_item_row'), position: t('fl_rows_item_position') };

        table.columns.forEach(function (column) {
            labels['cell_' + column.id] = column.name;

            if (cellWritten(table, column)) {
                labels['cell_' + column.id + '_text'] = t('fl_row_written', column.name);
            }
        });

        return labels;
    }

    // The kind of record a read box reads, as the person may read it
    // (ws_flow_record_get_kinds()), or null.
    function recordRead(config) {
        return stepLists().reads.filter(function (item) { return item.kind === config.record; })[0] || null;
    }

    // The form picked on a box that reads a submitted form, whose answers it
    // gives one by one (ws_flow_form_answer_forms()), or null.
    function recordForm(config) {
        var read = (config.record === 'form') ? recordRead(config) : null;

        return ((read && read.forms) || []).filter(function (item) { return item.id === (parseInt(config.page_id, 10) || 0); })[0] || null;
    }

    // The words of that form's field and of the link a new row keeps
    // (ws_flow_form_answer_words()), none for whoever reads no form.
    function formWords() {
        return (recordRead({ record: 'form' }) || {}).words || {};
    }

    // Do a box's cells read a form's answer (ws_flow_form_answer_boxes())?
    function readsAnswers(cells) {
        return /\{\{node\.[a-z][a-z0-9_]*\.form_answer_\d/.test(JSON.stringify(cells || {}));
    }

    // The column a new row made from a form's answers keeps the submission's
    // link in, as the server picks it (ws_flow_form_answer_link_columns()):
    // the first empty record link column taking submitted forms, one that
    // takes nothing else before the others. Null for none.
    function answerLinkColumn(columns, cells) {
        var free = columns.filter(function (column) {
            var kinds = (column.options || {}).kinds || [];

            return (column.type === 'link') && (cells[column.id] === undefined) && (!kinds.length || (kinds.indexOf('form') !== -1));
        });

        return free.filter(function (column) { return ((column.options || {}).kinds || []).length === 1; })[0] || free[0] || null;
    }

    // Under an Add a row box's columns: where the row keeps the link to the
    // submission its answers come from, or that no column can keep it
    // (ws_flow_form_answer_link_check()). Nothing without an answer, nor
    // when the box links a submitted form itself. Drawn again with
    // the box as a cell is set (refreshNode()).
    var answerNote = null;

    function drawAnswerNote(note, node, columns) {
        var cells = rowCells(node.config.cells) || {};
        var linked = Object.keys(cells).some(function (id) { return cells[id] && (cells[id].kind === 'form'); });
        var column = answerLinkColumn(columns, cells);
        var shown = readsAnswers(cells) && !linked;

        note.classList.toggle('d-none', !shown);
        note.classList.toggle('fg-danger', !column);
        note.classList.toggle('fg-secondary', !!column);
        note.textContent = !shown ? '' : (column ? String(formWords().link || '').replace('%s', function () { return column.name; }) : (formWords().no_link || ''));
    }

    // Its kind, and the record it names by its number or its value.
    function recordGetMeta(node) {
        var config = node.config;
        var read = recordRead(config);
        var id = valueLabel(node, (config.id || '').trim());

        if (!config.record) {
            return t('fl_record_none');
        }

        var form = recordForm(config);
        var name = form ? form.name : (read ? read.label : config.record);

        return id ? t('fl_record_meta', name, id) : name;
    }

    // A box that reads a record: a kind the person reads, as
    // ws_step_record_get_check() asks it, and the record, by its number or
    // one value. Its fields are offered to the boxes after it (boxValues()).
    function recordGetFields(box, node) {
        var config = node.config;

        box.appendChild(listChoice('reads', t('fl_record_kind'), t('fl_record_kind_help'), t('fl_record_kind_pick'), stepLists().reads.map(function (item) {
            return [item.kind, item.label];
        }), config.record, 'record-kind-' + node.id, function (value) {
            config.record = (value === '0') ? '' : value;
            config.page_id = 0;
            refreshNode(node);
            drawSettings();
        }));

        if (config.record === 'form') {
            recordFormField(box, node);
        }

        box.appendChild(valueField(node, t('fl_record_id'), config.id, 200, function (value) {
            config.id = value;
            refreshNode(node);
        }, false, t('fl_record_id_help')));
    }

    // The form whose answers the box gives one by one; none picked, it reads
    // any form's submission and gives its answers as one text.
    function recordFormField(box, node) {
        var config = node.config;
        var words = formWords();
        var id = parseInt(config.page_id, 10) || 0;
        var forms = (recordRead(config) || {}).forms || [];
        var options = [['0', words.none || '']].concat(forms.map(function (item) { return [String(item.id), item.name]; }));

        if (id && !recordForm(config)) {
            options.push([String(id), '#' + id]);
        }

        var pick = K.select(options, String(id));

        pick.setAttribute('data-refocus', 'record-form-' + node.id);
        pick.addEventListener('change', function () {
            config.page_id = parseInt(pick.value, 10) || 0;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(words.form || '#', pick, words.help || ''));
    }

    // Its kind, and how many conditions it has.
    function recordsFindMeta(node) {
        var config = node.config;
        var read = recordRead(config);

        if (!config.record) {
            return t('fl_record_none');
        }

        var form = recordForm(config);
        var name = form ? form.name : (read ? read.label : config.record);
        var count = whereList(config.where, true).length;

        return count ? t('fl_find_meta', name, count) : name;
    }

    // The fields of an item of the list a box that finds records gives
    // (ws_step_records_find_items()), or of its sums, by their names.
    function recordsItemLabels(config, list) {
        var read = recordRead(config);
        var labels = { record_id: t('fl_record_id') };

        if (list === 'sums') {
            return { currency: t('fl_find_currency'), amount: t('fl_find_amount') };
        }

        if (!read || (list !== 'list')) {
            return null;
        }

        read.outputs.concat((recordForm(config) || {}).outputs || []).forEach(function (item) {
            if (item.key !== 'found') {
                labels[item.key] = item.label;
            }
        });

        return labels;
    }

    // A box that finds records: a kind the person reads, its conditions,
    // which end of the records comes first, how many its list holds and the
    // amount it sums (ws_step_records_find_normalize()). Its count, list
    // and sums are offered to the boxes after it (boxValues()).
    function recordsFindFields(box, node) {
        var config = node.config;
        var read = recordRead(config);
        var most = stepLists().where.limit || 50;

        box.appendChild(listChoice('reads', t('fl_record_kind'), t('fl_find_help'), t('fl_record_kind_pick'), stepLists().reads.map(function (item) {
            return [item.kind, item.label];
        }), config.record, 'find-kind-' + node.id, function (value) {
            config.record = (value === '0') ? '' : value;
            // Conditions and a sum name the fields of the kind they were made on.
            config.page_id = 0;
            config.where = '';
            config.sum = '';
            refreshNode(node);
            drawSettings();
        }));

        if (config.record === 'form') {
            recordFormField(box, node);
        }

        whereFields(box, node);

        var dir = K.select([['desc', t('fl_find_dir_desc')], ['asc', t('fl_find_dir_asc')]], (config.dir === 'asc') ? 'asc' : 'desc');
        var limit = el('input', 'pg-input pg-input-sm wsf-number');
        var sums = ((read || {}).sums || []).map(function (item) { return [item.key, item.label]; });

        dir.addEventListener('change', function () {
            config.dir = dir.value;
            refreshNode(node);
        });
        limit.type = 'number';
        limit.min = '1';
        limit.max = String(most);
        limit.value = String(config.limit || most);
        limit.addEventListener('input', function () {
            var typed = parseInt(limit.value, 10);

            config.limit = isNaN(typed) ? most : Math.max(1, Math.min(most, typed));
            refreshNode(node);
        });
        box.appendChild(field(t('fl_find_dir'), dir));
        box.appendChild(field(t('fl_find_limit'), limit, t('fl_find_limit_help')));

        if (sums.length || config.sum) {
            var known = sums.some(function (item) { return item[0] === config.sum; });
            var sum = K.select([['', t('fl_find_sum_none')]].concat(sums, (config.sum && !known) ? [[config.sum, config.sum]] : []), config.sum || '');

            sum.addEventListener('change', function () {
                config.sum = sum.value;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_find_sum'), sum, t('fl_find_sum_help')));
        }
    }

    // The list pages a records box may read (ws_flow_records_pages()).
    function recordsPages() {
        return (FL.steps || {}).list_pages || [];
    }

    // The contact groups an e-mail box may write to (ws_flow_mail_groups()).
    function mailGroups() {
        return (FL.steps || {}).mail_groups || [];
    }

    // A records box's page as offered, or null.
    function recordsPage(config) {
        return recordsPages().filter(function (item) { return item.id === (parseInt(config.page_id, 10) || 0); })[0] || null;
    }

    // Its page, by title, and whether it reads only the new records.
    function recordsMeta(node) {
        var config = node.config;
        var id = parseInt(config.page_id, 10) || 0;
        var page = recordsPage(config);

        if (id <= 0) {
            return t('fl_records_none');
        }

        var name = page ? (page.title || page.name) : '#' + id;

        return config.only_new ? t('fl_records_meta_new', name) : name;
    }

    // A box that reads the records of a list page: a page everybody may
    // open (ws_step_list_records_check()), and the option of only the
    // records new since the last run, with what it leaves out
    // (ws_flow_records_left_out_note()).
    function recordsFields(box, node) {
        var config = node.config;

        box.appendChild(listChoice('list_pages', t('fl_records_page'), t('fl_records_page_help'), t('fl_records_page_pick'), recordsPages().map(function (item) {
            return [item.id, item.title ? item.title + ' (' + item.name + ')' : item.name];
        }), config.page_id, 'records-page-' + node.id, function (value) {
            config.page_id = parseInt(value, 10) || 0;
            refreshNode(node);
            drawSettings();
        }));

        var only = el('input', 'pg-checkbox');

        only.type = 'checkbox';
        only.checked = !!config.only_new;
        only.addEventListener('change', function () {
            config.only_new = only.checked ? 1 : 0;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_records_only_new'), only, t('fl_records_only_new_help')));
    }

    // Its contact group, by name.
    // Whom an e-mail box writes to, as its card's short line says it.
    function mailRecipientMeta(config) {
        if (config.recipient === 'group') {
            return mailGroupMeta(config);
        }

        if (config.recipient === 'record_person') {
            return t((config.purpose === 'marketing') ? 'fl_email_person_marketing' : 'fl_email_person_info');
        }

        return config.to ? t('fl_email_meta', config.to) : t('fl_email_no_to');
    }

    // An e-mail box's short line: its subject on one line, a value or a
    // recipient's word in it as "…", then whom it writes to; the recipient
    // alone while the subject is empty. Pure.
    function mailSubjectLine(subject, recipient) {
        var text = String(subject || '').replace(VALUE_TOKEN, '…').replace(/\^\^[a-z_][a-z0-9_]*\^\^/g, '…').replace(/\s+/g, ' ').trim();

        return text ? text + ' · ' + recipient : recipient;
    }

    function mailGroupMeta(config) {
        var group = mailGroups().filter(function (item) { return item.id === (parseInt(config.group_id, 10) || 0); })[0];

        return (group || config.group_id) ? t('fl_email_group_meta', group ? group.name : '#' + config.group_id) : t('fl_email_group_pick');
    }

    // An e-mail box written to a contact group, sent as an e-mail campaign
    // (ws_flow_mail_group_do()): the group, why, and the records box of the
    // flow whose records are drawn after the text.
    function emailGroupFields(box, node) {
        var config = node.config;

        box.appendChild(listChoice('mail_groups', t('fl_email_group'), t('fl_email_group_help'), t('fl_email_group_pick'), idsAndNames(mailGroups()), config.group_id, 'email-group-' + node.id, function (value) {
            config.group_id = parseInt(value, 10) || 0;
            refreshNode(node);
            drawSettings();
        }));

        var purpose = K.select([['info', t('fl_email_purpose_info')], ['marketing', t('fl_email_purpose_marketing')]], (config.purpose === 'marketing') ? 'marketing' : 'info');

        purpose.addEventListener('change', function () {
            config.purpose = purpose.value;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_email_purpose'), purpose));

        var boxes = [['', t('fl_email_records_none')]].concat(state.graph.nodes.filter(function (item) {
            return item.kind === 'list_records';
        }).map(function (item) { return [item.id, titleOf(item)]; }));
        var records = K.select(boxes, config.records || '');

        records.addEventListener('change', function () {
            config.records = records.value;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_email_records'), records, t('fl_email_records_help')));
    }

    // A contact group box's group as the person may change it
    // (ws_step_contact_group_choices()), or null.
    function contactGroup(config) {
        return stepLists().groups.filter(function (item) { return item.id === config.group_id; })[0] || null;
    }

    // What it does to which group.
    function contactGroupMeta(node) {
        var config = node.config;
        var group = contactGroup(config);

        if (!config.group_id) {
            return t('fl_group_none');
        }

        return t((config.way === 'remove') ? 'fl_group_meta_remove' : 'fl_group_meta_add', group ? group.name : '#' + config.group_id);
    }

    // A box that adds a contact to a group or takes one out
    // (ws_step_contact_group_check()): a group filled by hand, add or take
    // out, and the contact by its number or one value; empty is the
    // contact of the run's record.
    function contactGroupFields(box, node) {
        var config = node.config;

        box.appendChild(listChoice('groups', t('fl_group'), t('fl_group_help'), t('fl_group_pick'), idsAndNames(stepLists().groups), config.group_id, 'contact-group-' + node.id, function (value) {
            config.group_id = parseInt(value, 10) || 0;
            refreshNode(node);
            drawSettings();
        }));

        var way = K.select([['add', t('fl_group_add')], ['remove', t('fl_group_remove')]], (config.way === 'remove') ? 'remove' : 'add');

        way.setAttribute('data-refocus', 'contact-group-way-' + node.id);
        way.addEventListener('change', function () {
            config.way = way.value;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_group_way'), way));
        box.appendChild(valueField(node, t('fl_group_contact'), config.contact || '', 200, function (value) {
            config.contact = value;
            refreshNode(node);
        }, false, t('fl_group_contact_help')));
    }

    // The outcomes a Pinegrap AI box names, as the server keeps them.
    function aiClasses(config) {
        return ((config && Array.isArray(config.classes)) ? config.classes : []).filter(function (name) { return typeof name === 'string'; });
    }

    // What a Pinegrap AI box may do: mode, its name, its help; an unknown
    // mode is write, as the server keeps it.
    var AI_MODES = [
        ['write', 'fl_ai_mode_write', 'fl_ai_mode_help_write'],
        ['summarize', 'fl_ai_mode_summarize', 'fl_ai_mode_help_summarize'],
        ['extract', 'fl_ai_mode_extract', 'fl_ai_mode_help_extract'],
        ['classify', 'fl_ai_mode_classify', 'fl_ai_mode_help_classify']
    ];

    function aiMode(mode) {
        return AI_MODES.filter(function (item) { return item[0] === mode; })[0] || AI_MODES[0];
    }

    // Its mode, and for classify the outcomes it chooses from.
    function aiMeta(node) {
        var config = node.config;
        var mode = t(aiMode(config.mode)[1]);
        var names = aiClasses(config).filter(function (name) { return name.trim() !== ''; });

        return ((config.mode === 'classify') && names.length) ? mode + ': ' + names.join(', ') : mode;
    }

    // A Pinegrap AI box (flow_ai_box.php): what it does, the prompt and the
    // text it reads (both take values; only they are sent), the outcomes a
    // classifying box chooses from, each an arrow of its own, and the hours
    // it waits for the answer.
    function aiFields(box, node) {
        var config = node.config;
        var mode = aiMode(config.mode);
        var pick = K.select(AI_MODES.map(function (item) { return [item[0], t(item[1])]; }), mode[0]);

        if (!Array.isArray(config.classes)) {
            config.classes = [];
        }

        pick.setAttribute('data-refocus', 'ai-mode-' + node.id);
        pick.addEventListener('change', function () {
            config.mode = pick.value;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_ai_mode'), pick, t(mode[2])));
        box.appendChild(valueField(node, t('fl_ai_prompt'), config.prompt || '', 4000, function (value) {
            config.prompt = value;
            refreshNode(node);
        }, true, (config.mode === 'extract') ? t('fl_ai_prompt_help_extract') : t('fl_ai_prompt_help')));
        box.appendChild(valueField(node, t('fl_ai_text'), config.text || '', 20000, function (value) {
            config.text = value;
            refreshNode(node);
        }, true, t('fl_ai_text_help')));

        if (config.mode === 'classify') {
            var list = el('div', 'wsf-ai-classes mb-2');

            config.classes.forEach(function (name, index) {
                var line = el('div', 'input-group input-group-sm mb-1');
                var input = textInput(name, 60, function (value) {
                    config.classes[index] = value;
                    refreshNode(node);
                });
                var remove = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('fl_ai_class_remove', name || String(index + 1)));

                input.setAttribute('aria-label', t('fl_ai_class_n', String(index + 1)));
                input.setAttribute('data-refocus', 'ai-class-' + node.id + '-' + index);
                remove.disabled = !state.edit;
                remove.addEventListener('click', function () {
                    config.classes.splice(index, 1);
                    // An arrow on a later outcome moves up with it; one on
                    // the outcome taken away is taken away.
                    state.graph.edges = state.graph.edges.filter(function (edge) {
                        return !((edge.from === node.id) && (edge.on === 'class_' + (index + 1)));
                    });
                    state.graph.edges.forEach(function (edge) {
                        var match = (edge.from === node.id) ? /^class_([1-9][0-9]?)$/.exec(edge.on) : null;

                        if (match && (parseInt(match[1], 10) > index + 1)) {
                            edge.on = 'class_' + (parseInt(match[1], 10) - 1);
                        }
                    });
                    changed(true);
                    state.refocus = 'ai-class-add-' + node.id;
                    drawSettings();
                });
                line.appendChild(input);
                line.appendChild(remove);
                list.appendChild(line);
            });

            box.appendChild(el('div', 'pg-field-label', t('fl_ai_classes')));
            box.appendChild(list);

            var add = K.lookButton('pg-button pg-button-quiet pg-button-sm mb-2', t('fl_ai_class_add'), 'bi-plus-lg');

            add.setAttribute('data-refocus', 'ai-class-add-' + node.id);
            add.disabled = !state.edit || (config.classes.length >= 8);
            add.addEventListener('click', function () {
                config.classes.push('');
                state.refocus = 'ai-class-' + node.id + '-' + (config.classes.length - 1);
                refreshNode(node);
                drawSettings();
            });
            box.appendChild(add);
            box.appendChild(el('p', 'small fg-secondary', t('fl_ai_classes_help')));
        }

        aiHoursField(box, node);
    }

    // The hours a box waits for Pinegrap AI's answer.
    function aiHoursField(box, node) {
        var config = node.config;
        var hours = el('input', 'pg-input pg-input-sm wsf-number');

        hours.type = 'number';
        hours.min = '1';
        hours.max = '720';
        hours.value = String(config.closes_in || 24);
        hours.disabled = !state.edit;
        hours.addEventListener('input', function () {
            config.closes_in = clamp(parseInt(hours.value, 10) || 24, 1, 720);
            refreshNode(node);
        });
        box.appendChild(field(t('fl_ai_closes'), hours, t('fl_ai_closes_help')));
    }

    // The name of the place a "Write a post" box writes in; '' for none
    // chosen while the site has several.
    function postBoxHome(config) {
        var homes = stepLists().posts;
        var home = homes.filter(function (item) { return item.id === config.home; })[0] || null;

        if (config.home) {
            return home ? home.name : '#' + config.home;
        }

        return (homes.length === 1) ? homes[0].name : '';
    }

    // Where it writes, and whether the post goes live unread.
    function postBoxMeta(node) {
        var place = postBoxHome(node.config) || t('fl_post_box_home_none');

        return node.config.publish ? place + ' · ' + t('fl_post_box_live') : place;
    }

    // What "Where" draws: the places to choose from, or none (options null)
    // while there is no place, and the line under it: why there is none, that
    // the chosen place is gone (it stays chosen until another one is), or
    // what is to be known of it. Pure.
    function postBoxWhere(homes, home, why) {
        if (!homes.length && why) {
            return { options: null, note: why.text };
        }

        var options = homes.map(function (item) { return [item.id, item.name]; });
        var chosen = homes.filter(function (item) { return item.id === home; })[0] || null;

        if (!home || (homes.length > 1)) {
            options.unshift([0, t((homes.length === 1) ? 'fl_post_box_home_only' : 'fl_post_box_home_pick')]);
        }

        if (home && !chosen) {
            options.push([home, '#' + home]);
        }

        chosen = chosen || ((homes.length === 1) && !home ? homes[0] : null);

        return { options: options, note: chosen ? (chosen.note || '') : (home ? t('fl_post_box_home_gone') : '') };
    }

    // ── A list a box chooses from (flow_box_lists.php) ─────────────────

    // What the field of a list draws: the entries to choose from ([value,
    // name]), or none (options null) while the list is empty; the line under
    // it, why it is empty or that the chosen value is gone; and that value's
    // name. The value stays chosen until another one is. about is the list's
    // stepLists().lists entry; pick the words of the first entry. Pure.
    function listWhere(items, chosen, about, pick) {
        var none = !chosen || (String(chosen) === '0');
        var known = !none && items.some(function (item) { return String(item[0]) === String(chosen); });
        var unfit = (!none && !known && about.unfit && about.unfit[chosen]) || null;
        var name = none ? '' : (unfit ? unfit.name : (/^\d+$/.test(String(chosen)) ? '#' + chosen : String(chosen)));

        if (!items.length && about.why && !(unfit && !unfit.text)) {
            return { options: null, note: about.why.text, name: name };
        }

        return {
            options: [[0, pick]].concat(items, (none || known) ? [] : [[chosen, name]]),
            note: (none || known) ? '' : (unfit ? unfit.text : (about.gone || '')),
            name: name
        };
    }

    // The field of a list: a select with its line, or the reason and the way
    // out. picked is handed the value chosen, '0' for none.
    function listChoice(list, label, help, pick, items, chosen, refocus, picked) {
        var about = stepLists().lists[list] || {};
        var where = listWhere(items, chosen, about, pick);

        if (!where.options) {
            return emptyList(label, about.why, where.name);
        }

        var control = K.select(where.options, chosen || 0);
        var wrap = field(label, control, help);

        control.setAttribute('data-refocus', refocus);
        control.addEventListener('change', function () { picked(control.value); });
        listNote(wrap, control, where.note);

        return wrap;
    }

    // The table of a box that reads or writes rows; changed clears what
    // belonged to the table before.
    function tableChoice(node, list, help, changed) {
        var tables = (list === 'tables_edit') ? rowWriteTables() : stepLists().tables;

        return listChoice(list, t('fl_row_table'), help, t('fl_row_table_pick'), idsAndNames(tables), node.config.table_id, 'rows-table-' + node.id, function (value) {
            node.config.table_id = parseInt(value, 10) || 0;
            changed();
            refreshNode(node);
            drawSettings();
        });
    }

    function idsAndNames(items) {
        return items.map(function (item) { return [item.id, item.name]; });
    }

    // A line under a field's select that its reader hears with it.
    function listNote(wrap, control, text) {
        if (!text) {
            return;
        }

        var note = el('div', 'small mt-1', text);

        note.id = control.id + '-note';
        control.setAttribute('aria-describedby', ((control.getAttribute('aria-describedby') || '') + ' ' + note.id).trim());
        wrap.appendChild(note);
    }

    // The sentence in the place of the select, under the name of what is
    // chosen all the same, with the screen that ends it in a tab of its own:
    // the canvas may hold changes not saved yet.
    function emptyList(label, why, chosen) {
        var wrap = el('div', 'mb-5');

        wrap.setAttribute('role', 'group');
        wrap.setAttribute('aria-label', label);
        wrap.appendChild(el('div', 'pg-field-label', label));

        if (chosen) {
            wrap.appendChild(el('div', 'mb-1', chosen));
        }

        wrap.appendChild(el('div', 'small', why.text));

        if (why.url) {
            var way = el('a', 'pg-button pg-button-quiet pg-button-sm mt-3', why.label);

            way.href = why.url;
            way.target = '_blank';
            way.rel = 'noopener';
            wrap.appendChild(way);
        }

        return wrap;
    }

    // A "Write a post" box (flow_post_box.php): the place on the site it
    // writes in, what the post is about (takes values), the switch that puts
    // the post on the site unread, and the hours it waits for the answer.
    // With one place to write in, a box that names none writes there.
    function postBoxFields(box, node) {
        var config = node.config;
        var where = postBoxWhere(stepLists().posts, config.home || 0, stepLists().posts_why);
        var publish = el('input', 'pg-checkbox');

        if (where.options) {
            var pick = K.select(where.options, config.home || 0);
            var place = field(t('fl_post_box_home'), pick, t('fl_post_box_home_help'));

            pick.setAttribute('data-refocus', 'post-box-home-' + node.id);
            pick.addEventListener('change', function () {
                config.home = parseInt(pick.value, 10) || 0;
                refreshNode(node);
                drawSettings();
            });

            listNote(place, pick, where.note);
            box.appendChild(place);
        } else {
            box.appendChild(emptyList(t('fl_post_box_home'), stepLists().posts_why, config.home ? '#' + config.home : ''));
        }

        box.appendChild(valueField(node, t('fl_post_box_prompt'), config.prompt || '', 4000, function (value) {
            config.prompt = value;
            refreshNode(node);
        }, true, t('fl_post_box_prompt_help')));

        publish.type = 'checkbox';
        publish.checked = config.publish === true;
        publish.setAttribute('data-refocus', 'post-box-publish-' + node.id);
        publish.addEventListener('change', function () {
            config.publish = publish.checked;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_post_box_publish'), publish, t('fl_post_box_publish_help')));
        aiHoursField(box, node);
    }

    // The arms of a Split box, as the server keeps them.
    function splitArms(config) {
        return ((config && Array.isArray(config.arms)) ? config.arms : []).filter(function (arm) { return arm && (typeof arm === 'object'); });
    }

    // The letter an arm is called by at its place: A to E.
    function splitLetter(index) {
        return String.fromCharCode(65 + Math.max(0, Math.min(25, index)));
    }

    // The name a new arm starts with: the first letter no arm goes by, so
    // an arm added after one was removed is not called as another. Pure.
    function splitNewName(arms) {
        var taken = arms.map(function (arm, index) {
            return (String(arm.name || '').trim() || splitLetter(index)).toUpperCase();
        });
        var index = 0;

        while (taken.indexOf(splitLetter(index)) !== -1) {
            index++;
        }

        return splitLetter(index);
    }

    // The arms and their shares: A 50% · B 50%.
    function splitMeta(node) {
        return splitArms(node.config).map(function (arm, index) {
            return t('fl_split_arm_share', (String(arm.name || '').trim() || splitLetter(index)), String(parseInt(arm.share, 10) || 0));
        }).join(' · ');
    }

    // The shares of the arms added up. Pure.
    function splitTotal(arms) {
        return arms.reduce(function (sum, arm) { return sum + (parseInt(arm.share, 10) || 0); }, 0);
    }

    // The arrows of a box after the arm at a place is taken away: one on
    // that arm goes, one on a later arm moves up with it. Pure.
    function splitEdgesWithout(edges, id, index) {
        return edges.filter(function (edge) {
            return !((edge.from === id) && (edge.on === 'arm_' + (index + 1)));
        }).map(function (edge) {
            var match = (edge.from === id) ? /^arm_([1-9])$/.exec(edge.on) : null;

            return (match && (parseInt(match[1], 10) > index + 1)) ? Object.assign({}, edge, { on: 'arm_' + (parseInt(match[1], 10) - 1) }) : edge;
        });
    }

    // A Split box (flow_split.php): its arms, two to five, each a name and a
    // share in whole percent, each an arrow of its own; the total says
    // whether the shares add up to 100.
    function splitFields(box, node) {
        var config = node.config;
        var list = el('div', 'wsf-split-arms mb-2');
        var total = el('p', 'small mb-2');

        if (!Array.isArray(config.arms)) {
            config.arms = [];
        }

        function showTotal() {
            var sum = splitTotal(config.arms);

            total.textContent = t('fl_split_total', String(sum));
            total.className = 'small mb-2 ' + ((sum === 100) ? 'fg-secondary' : 'fg-danger');
        }

        config.arms.forEach(function (arm, index) {
            var line = el('div', 'input-group input-group-sm mb-1');
            var name = textInput(arm.name || '', 60, function (value) {
                arm.name = value;
                refreshNode(node);
            });
            var share = el('input', 'pg-input pg-input-sm wsf-number');
            var remove = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('fl_split_arm_remove', arm.name || splitLetter(index)));

            name.setAttribute('aria-label', t('fl_split_arm_n', splitLetter(index)));
            name.setAttribute('data-refocus', 'split-arm-' + node.id + '-' + index);
            share.type = 'number';
            share.min = '1';
            share.max = '99';
            share.value = String(parseInt(arm.share, 10) || 0);
            share.disabled = !state.edit;
            share.setAttribute('aria-label', t('fl_split_share_n', arm.name || splitLetter(index)));
            share.addEventListener('input', function () {
                arm.share = clamp(parseInt(share.value, 10) || 0, 0, 100);
                showTotal();
                refreshNode(node);
            });
            // Left, the field shows the share kept (33.5 is kept as 33).
            share.addEventListener('change', function () {
                share.value = String(arm.share);
            });
            remove.disabled = !state.edit || (config.arms.length <= 2);
            remove.addEventListener('click', function () {
                config.arms.splice(index, 1);
                state.graph.edges = splitEdgesWithout(state.graph.edges, node.id, index);
                changed(true);
                state.refocus = 'split-arm-add-' + node.id;
                drawSettings();
            });
            line.appendChild(name);
            line.appendChild(share);
            line.appendChild(el('span', 'input-group-text', '%'));
            line.appendChild(remove);
            list.appendChild(line);
        });

        box.appendChild(el('div', 'pg-field-label', t('fl_split_arms')));
        box.appendChild(list);
        showTotal();
        box.appendChild(total);

        var add = K.lookButton('pg-button pg-button-quiet pg-button-sm mb-2', t('fl_split_arm_add'), 'bi-plus-lg');

        add.setAttribute('data-refocus', 'split-arm-add-' + node.id);
        add.disabled = !state.edit || (config.arms.length >= 5);
        add.addEventListener('click', function () {
            config.arms.push({ name: splitNewName(config.arms), share: 0 });
            state.refocus = 'split-arm-' + node.id + '-' + (config.arms.length - 1);
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(add);
        box.appendChild(el('p', 'small fg-secondary', t('fl_split_help')));
    }

    // ── The flow's variables (flow_variables.php, flow_set_variable.php) ──

    // A variable's kind in words.
    var VAR_KINDS = { number: 'fl_var_number', text: 'fl_var_text' };

    // The variables the draft declares, as the graph keeps them.
    function flowVariables() {
        return (state.graph && Array.isArray(state.graph.variables)) ? state.graph.variables : [];
    }

    // The stored value of a variable of the live version now, with who
    // changed it last (ws_flow_variables_shown()); null for one the live
    // version does not hold.
    function variableStored(name) {
        return ((state.flow && state.flow.variables) || []).filter(function (item) { return item.name === name; })[0] || null;
    }

    // A variable's value as it is shown: a number with the site's decimal
    // mark (siteShown()), a text as it is. Pure.
    function variableShown(kind, value) {
        return (kind === 'text') ? String(value) : siteShown(value);
    }

    // A variable's value as typed, kept as the server keeps it: a number
    // read the site's way (siteNumber(): 1.500 is 1500 where a comma marks
    // decimals) with up to 18 whole digits, null when it is none; a text
    // as typed. Pure.
    function variableTyped(kind, text) {
        var number = (kind === 'text') ? null : siteNumber(text);

        if (kind === 'text') {
            return String(text);
        }

        return ((number !== null) && /^-?0*\d{1,18}(\.\d+)?$/.test(number)) ? number : null;
    }

    // What a Set a variable box does, on the box: "count + 1", "city = …".
    function setVariableMeta(node) {
        var config = node.config || {};
        var sign = { add: ' + ', subtract: ' − ' }[config.op] || ' = ';

        if (!config.name) {
            return t('fl_var_pick');
        }

        return config.name + sign + (String(config.value || '').replace(VALUE_TOKEN, '…').replace(VAR_TOKEN, '…').trim() || '…');
    }

    // A Set a variable box: the variable, then Set to, Add or Subtract and
    // the value, which takes the run's values and the variables.
    function setVariableFields(box, node) {
        var config = node.config;
        var declared = flowVariables();
        var options = [['', t('fl_var_pick')]].concat(declared.map(function (item) { return [item.name, item.name + ' (' + t(VAR_KINDS[item.kind] || 'fl_var_number') + ')']; }));

        if (config.name && !declared.some(function (item) { return item.name === config.name; })) {
            options.push([config.name, config.name]);
        }

        var pick = K.select(options, config.name || '');
        var kind = (declared.filter(function (item) { return item.name === config.name; })[0] || {}).kind || 'number';

        pick.setAttribute('data-refocus', 'var-pick-' + node.id);
        pick.addEventListener('change', function () {
            config.name = pick.value;

            // A text takes no sum.
            if (((declared.filter(function (item) { return item.name === config.name; })[0] || {}).kind === 'text') && (config.op !== 'set')) {
                config.op = 'set';
            }

            state.refocus = 'var-pick-' + node.id;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_var_variable'), pick, declared.length ? '' : t('fl_var_none')));

        var group = el('div', 'pg-seg mb-5');

        group.setAttribute('role', 'group');
        group.setAttribute('aria-label', t('fl_var_op'));
        [['set', 'fl_var_set'], ['add', 'fl_var_add_op'], ['subtract', 'fl_var_subtract']].forEach(function (item) {
            var choice = K.lookButton('pg-seg-item', t(item[1]), '');

            choice.setAttribute('aria-pressed', ((config.op || 'set') === item[0]) ? 'true' : 'false');
            choice.setAttribute('data-refocus', 'var-op-' + node.id + '-' + item[0]);
            choice.disabled = !state.edit || ((item[0] !== 'set') && (kind === 'text'));
            choice.addEventListener('click', function () {
                config.op = item[0];
                state.refocus = 'var-op-' + node.id + '-' + item[0];
                refreshNode(node);
                drawSettings();
            });
            group.appendChild(choice);
        });
        box.appendChild(group);

        box.appendChild(valueField(node, ((config.op || 'set') === 'set') ? t('fl_var_value') : t('fl_var_amount'), config.value || '', 1000, function (value) {
            config.value = value;
            refreshNode(node);
        }, false, t('fl_var_box_help')));
    }

    // "Variables" in the name's window: one row a variable (its name, kind
    // and value now, when and by whom it last changed), "Add a variable"
    // and, for one the live version holds, a pencil that corrects its value
    // (a Site Log line). Declared on the graph, so a version keeps its own;
    // publishing writes a new one at its start value.
    function variablesField(box) {
        var limit = (FL.limits && FL.limits.variables) || 20;
        var part = el('div', 'wsf-variables mb-5');

        if (!state.edit && !flowVariables().length) {
            return;
        }

        function correct(item, stored) {
            var body = el('div');
            var input = el('input', 'pg-input');

            input.type = 'text';
            input.maxLength = 255;
            input.value = variableShown(stored.kind, stored.value);
            body.appendChild(field(t('fl_var_value'), input, t('fl_var_correct_help')));

            K.ask(t('fl_var_correct', item.name), t('fl_var_correct_set'), false, body).then(function (yes) {
                if (!yes) {
                    return;
                }

                // What is no number goes as typed, for the server to refuse.
                var typed = variableTyped(stored.kind, input.value);

                K.api('ws_flow_variable_set', { flow_id: state.flow.id, name: item.name, value: (typed === null) ? input.value : typed }).then(function (data) {
                    state.flow.variables = data.variables || [];
                    announce(t('fl_var_corrected', item.name));
                    draw();
                }).catch(K.fail);
            });
        }

        function draw() {
            var declared = flowVariables();

            K.clear(part);
            part.appendChild(el('h3', 'wsf-side-sub', t('fl_values_variables')));
            part.appendChild(el('p', 'pg-text-meta fg-secondary mb-2', t('fl_var_help')));

            declared.forEach(function (item, index) {
                var row = el('div', 'wsf-link-row');
                var words = el('div', 'flex-grow-1 min-w-0');
                var stored = variableStored(item.name);
                var same = stored && (stored.kind === item.kind);
                var by = stored ? (stored.changed_by_name || (stored.changed_run ? t('fl_var_by_run', String(stored.changed_run)) : '')) : '';

                row.appendChild(K.icon((item.kind === 'text') ? 'bi-fonts' : 'bi-123'));
                words.appendChild(el('div', 'text-truncate', item.name + ' · ' + t(VAR_KINDS[item.kind] || 'fl_var_number')));
                words.appendChild(el('div', 'pg-text-meta fg-secondary text-truncate', same
                    ? t('fl_var_now', stored.value === '' ? '—' : variableShown(stored.kind, stored.value)) + (stored.changed_at ? ' · ' + when(stored.changed_at * 1000) + (by ? ' · ' + by : '') : '')
                    : t('fl_var_start_shown', (item.start === '') ? '—' : variableShown(item.kind, item.start))));
                words.title = words.textContent;
                row.appendChild(words);

                if (state.edit && same) {
                    var pencil = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-pencil', t('fl_var_correct', item.name));

                    pencil.addEventListener('click', function () { correct(item, stored); });
                    row.appendChild(pencil);
                }

                if (state.edit) {
                    var remove = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('fl_var_remove', item.name));

                    remove.addEventListener('click', function () {
                        state.graph.variables.splice(index, 1);

                        if (!state.graph.variables.length) {
                            delete state.graph.variables;
                        }

                        changed(true);
                        draw();
                        (part.querySelector('input') || part).focus();
                    });
                    row.appendChild(remove);
                }

                part.appendChild(row);
            });

            if (state.edit && (declared.length < limit)) {
                var group = el('div', 'wsf-link-add flex-wrap');
                var name = el('input', 'pg-input pg-input-sm wsf-connect');
                var kind = K.select([['number', t('fl_var_number')], ['text', t('fl_var_text')]], 'number');
                var start = el('input', 'pg-input pg-input-sm wsf-connect');
                var add = K.button('pg-button pg-button-ghost pg-button-sm', t('fl_var_add'), 'bi-plus-lg');
                var note = el('p', 'pg-field-help w-100 mb-0', t('fl_var_name_help'));

                name.type = 'text';
                name.maxLength = 32;
                name.placeholder = t('fl_var_name');
                name.setAttribute('aria-label', t('fl_var_name'));
                kind.className = 'pg-input pg-input-sm';
                kind.setAttribute('aria-label', t('fl_var_kind'));
                start.type = 'text';
                start.maxLength = 255;
                start.placeholder = t('fl_var_start');
                start.setAttribute('aria-label', t('fl_var_start'));
                note.id = 'wsf-var-name-help';
                name.setAttribute('aria-describedby', note.id);
                add.addEventListener('click', function () {
                    var typed = name.value.trim();
                    var number = (kind.value === 'number');
                    var value = start.value.trim();

                    if (!/^[a-z][a-z0-9_]{0,31}$/.test(typed) || declared.some(function (item) { return item.name === typed; })) {
                        note.textContent = declared.some(function (item) { return item.name === typed; }) ? t('fl_var_name_taken') : t('fl_var_name_help');
                        note.classList.add('fg-danger');
                        name.focus();
                        return;
                    }

                    if (number && (value !== '')) {
                        value = variableTyped('number', value);
                    }

                    if (value === null) {
                        note.textContent = t('fl_var_start_number');
                        note.classList.add('fg-danger');
                        start.focus();
                        return;
                    }

                    state.graph.variables = declared.concat([{ name: typed, kind: kind.value, start: number ? (value || '0') : value }]);
                    changed(true);
                    announce(t('fl_var_added', typed));
                    draw();
                    part.querySelector('input').focus();
                });
                group.appendChild(name);
                group.appendChild(kind);
                group.appendChild(start);
                group.appendChild(add);
                group.appendChild(note);
                part.appendChild(group);
            }
        }

        part.tabIndex = -1;
        draw();
        box.appendChild(part);
    }

    // The agent an agent box asks, from the list the server sent.
    function agentOf(config) {
        return stepLists().agents.filter(function (item) { return item.id === config.agent_id; })[0] || null;
    }

    // The agent's handle and the channel it is asked in.
    function agentMeta(node) {
        var config = node.config;
        var agent = agentOf(config);

        if (!config.agent_id) {
            return t('fl_agent_pick');
        }

        return (agent ? '@' + agent.handle : '#' + config.agent_id) + (config.channel_id ? ' · ' + channelMeta(config, '') : '');
    }

    // An agent box (flow_agent_box.php): the agent, the channel it is asked
    // in (one where it is allowed and the owner may write), the prompt,
    // which takes values, and the hours it waits for the answer.
    function agentFields(box, node) {
        var config = node.config;
        var agents = stepLists().agents;
        var agent = agentOf(config);

        box.appendChild(listChoice('agents', t('fl_agent'), t('fl_agent_help'), t('fl_agent_pick'), agents.map(function (item) {
            return [item.id, '@' + item.handle + (item.name ? ' (' + item.name + ')' : '')];
        }), config.agent_id, 'agent-pick-' + node.id, function (value) {
            var chosen;

            config.agent_id = parseInt(value, 10) || 0;
            chosen = agentOf(config);

            // A channel the new agent is not allowed in is no choice.
            if (!chosen || (chosen.channel_ids.indexOf(config.channel_id) < 0)) {
                config.channel_id = (chosen && (chosen.channel_ids.length === 1)) ? chosen.channel_ids[0] : 0;
            }

            refreshNode(node);
            drawSettings();
        }));

        var ids = agent ? agent.channel_ids : [];
        var places = [[0, t('fl_agent_channel_pick')]].concat((BOOT.channels || []).filter(function (item) {
            return ids.indexOf(item.id) >= 0;
        }).map(function (item) { return [item.id, '#' + item.name]; }));

        if (config.channel_id && (ids.indexOf(config.channel_id) < 0)) {
            var known = (BOOT.channels || []).filter(function (item) { return item.id === config.channel_id; })[0];

            places.push([config.channel_id, known ? '#' + known.name : t('fl_share_hidden')]);
        }

        var where = K.select(places, config.channel_id || 0);

        where.setAttribute('data-refocus', 'agent-channel-' + node.id);
        where.disabled = !state.edit;
        where.addEventListener('change', function () {
            config.channel_id = parseInt(where.value, 10) || 0;
            refreshNode(node);
        });

        // With no agent to ask there is no channel to ask one in.
        if (agents.length || config.channel_id) {
            box.appendChild(field(t('fl_agent_channel'), where, t('fl_agent_channel_help')));
        }

        box.appendChild(valueField(node, t('fl_ai_prompt'), config.prompt || '', 4000, function (value) {
            config.prompt = value;
            refreshNode(node);
        }, true, t('fl_agent_prompt_help')));

        var hours = el('input', 'pg-input pg-input-sm wsf-number');

        hours.type = 'number';
        hours.min = '1';
        hours.max = '720';
        hours.value = String(config.closes_in || 24);
        hours.disabled = !state.edit;
        hours.addEventListener('input', function () {
            config.closes_in = clamp(parseInt(hours.value, 10) || 24, 1, 720);
            refreshNode(node);
        });
        box.appendChild(field(t('fl_ai_closes'), hours, t('fl_agent_closes_help')));
    }

    // What an assistant's job box offers (ws_step_assist_form()): the
    // assistants the person may use and the memory entries they read; none
    // while the site runs no such jobs.
    function assistLists() {
        var assist = stepLists().assist || {};

        return {
            assistants: assist.assistants || [],
            memory: assist.memory || [],
            general: !!assist.general,
            sources: assist.sources || [],
            filters: assist.filters || [],
            days: assist.look_days || 30,
            // The chips of "Translation missing" (ws_assist_list_offer()).
            languages: ((assist.filters || []).filter(function (item) { return item.kind === 'translation_missing'; })[0] || {}).languages || [],
            permissions: assist.permissions || null
        };
    }

    function assistOf(config) {
        return assistLists().assistants.filter(function (item) { return item.key === config.assistant; })[0] || null;
    }

    // The Permissions tab (assets/js/workspace_flow_assist_perm.js) with the
    // canvas's helpers; the forms a records area narrows to are the list's
    // form sources.
    function assistPermissions(panel, node) {
        if (!window.PGWsFlowAssistPerm) {
            return;
        }

        window.PGWsFlowAssistPerm.draw(panel, node, {
            K: K,
            offer: assistLists().permissions,
            forms: assistLists().sources.filter(function (item) { return /^form:\d+$/.test(item.key); }).map(function (item) {
                return { id: parseInt(item.key.slice(5), 10), label: item.label };
            }),
            edit: state.edit,
            changed: function () { refreshNode(node); },
            redraw: function (focus) {
                state.refocus = focus || '';
                drawSettings();
            }
        });
    }

    // The Limits and approval tab
    // (assets/js/workspace_flow_assist_limits.js) with the canvas's helpers.
    function assistLimits(panel, node) {
        if (!window.PGWsFlowAssistLimits) {
            return;
        }

        var assist = stepLists().assist || {};

        window.PGWsFlowAssistLimits.draw(panel, node, {
            K: K,
            bounds: assist.limits || { changes_max: 200, made_max: 20, made: 5, time_min: 1, time_max: 120, steps_max: 12, tokens_max: 10000000, closes_max: 720 },
            records_max: assist.records_max || 50,
            made_folders: assist.made_folders || [],
            edit: state.edit,
            // "Second pair of eyes" in Decisions
            // (assets/js/workspace_flow_assist_second.js).
            second: window.PGWsFlowAssistSecond ? function (id) { return window.PGWsFlowAssistSecond.limitsField(node, assistSecondHelpers(node), id); } : null,
            channelPick: function (config) { return channelPick(config, t('fl_post_pick')); },
            // The reason, with its way out, while there is no channel; or null.
            channelNone: function (label, config) { return (!config.channel_id && noChannels()) ? emptyList(label, stepLists().lists.channels.why, '') : null; },
            // The people list writing a holder's key (the deciders' ids).
            peoplePick: function (holder, key, max, label) {
                return peopleList({ kind: 'assist', config: holder }, el('div', 'wsf-people'), key, max, label, function () { refreshNode(node); });
            },
            changed: function () { refreshNode(node); },
            redraw: function (focus) {
                state.refocus = focus || '';
                drawSettings();
            }
        });
    }

    // "<assistant> · One job · <preset>", or the records a run looks at.
    function assistMeta(node) {
        var config = node.config;
        var who = assistOf(config);

        if (!config.assistant) {
            return t('fl_assist_pick');
        }

        var offer = assistLists().permissions;

        // The preset of the Permissions tab in place of the level.
        if (offer && window.PGWsFlowAssistPerm) {
            var preset = window.PGWsFlowAssistPerm.presetName(config, offer, t);

            return (config.mode === 'list') ? t('fl_assist_meta_list_preset', who ? who.name : config.assistant, config.per_run || 20, preset)
                : t('fl_assist_meta_preset', who ? who.name : config.assistant, preset);
        }

        return t((config.mode === 'list') ? 'fl_assist_meta_list' : 'fl_assist_meta', who ? who.name : config.assistant, config.per_run || 20);
    }

    // What of the memory goes to the assistant, as ws_step_assist_memory_kinds().
    var ASSIST_MEMORY = [['none', 'fl_assist_mem_none'], ['general', 'fl_assist_mem_general'], ['selected', 'fl_assist_mem_selected'], ['one', 'fl_assist_mem_one'], ['tag', 'fl_assist_mem_tag']];

    // The arrows of an assistant's job box, each with the tone of its dot.
    var ASSIST_ARROWS = [['changed', 'teal', 'fl_assist_when_changed'], ['nothing', 'gray', 'fl_assist_when_nothing'], ['question', 'violet', 'fl_assist_when_question'],
        ['partial', 'amber', 'fl_assist_when_partial'], ['rejected', 'rose', 'fl_assist_when_rejected'], ['failed', 'rose', 'fl_assist_when_failed']];

    // An assistant's job box (flow_assist_box.php), its Job tab: who does
    // it (with today's counter under it), the instruction, which takes
    // values, the memory handed over whole and the channel the work card
    // goes to. Nothing is saved here but the box's settings.
    function assistFields(box, node) {
        var config = node.config;
        var lists = assistLists();
        var who = assistOf(config);
        var options = [['', t('fl_assist_pick')]].concat(lists.assistants.map(function (item) { return [item.key, item.name]; }));

        if (config.assistant && !who) {
            options.push([config.assistant, config.assistant]);
        }

        var pick = K.select(options, config.assistant || '');

        // One that may not be chosen now (Claude before its connection is
        // set up) stays in the list, dimmed, its reason beside its name.
        lists.assistants.forEach(function (item) {
            var option = item.off ? pick.querySelector('option[value="' + item.key + '"]') : null;

            if (option) {
                option.disabled = true;
                option.textContent = item.name + ' · ' + item.off;
            }
        });

        // App agents and MCP agents each under their group's name.
        var groups = {};

        lists.assistants.forEach(function (item) {
            var option = item.group ? pick.querySelector('option[value="' + item.key + '"]') : null;

            if (option) {
                groups[item.group] = groups[item.group] || pick.appendChild(el('optgroup'));
                groups[item.group].label = item.group;
                groups[item.group].appendChild(option);
            }
        });

        pick.setAttribute('data-refocus', 'assist-who-' + node.id);
        pick.disabled = !state.edit || (options.length < 2);
        pick.addEventListener('change', function () {
            config.assistant = pick.value;
            refreshNode(node);
            drawSettings();
        });

        var whoField = field(t('fl_assist_who'), pick);

        // With none to choose, why, in a line under the select.
        if (!lists.assistants.length) {
            whoField.appendChild(el('div', 'pg-field-help', t('fl_assist_none')));
        }

        // What the assistant tells of itself, under the field: today's
        // counter or an agent's tier and state, then why one is asleep and
        // that the job waits for it. Beside the select it would take its
        // room from the assistant's name.
        var told = [];

        ['meta', 'why'].forEach(function (key) {
            if (who && who[key]) {
                var line = el('div', 'pg-field-help', who[key]);

                line.id = pick.id + '-' + key;
                told.push(line.id);
                whoField.appendChild(line);
            }
        });

        if (told.length) {
            pick.setAttribute('aria-describedby', told.join(' '));
        }

        box.appendChild(whoField);
        assistSecond(box, node);
        assistKindField(box, node);

        if (config.mode === 'list') {
            assistRecordsField(box, node);
        }

        var instruction = valueField(node, t((config.mode === 'list') ? 'fl_assist_instruction_each' : 'fl_assist_instruction'), config.instruction || '', 4000, function (value) {
            config.instruction = value;
            refreshNode(node);
        }, true, t('fl_assist_instruction_help'));

        var said = instruction.querySelector('[aria-labelledby]');

        if (said) {
            said.setAttribute('data-refocus', 'assist-instruction-' + node.id);
        }

        box.appendChild(instruction);
        assistReady(instruction, node);
        assistMemoryField(box, node);
        assistOutside(box, node);
        assistChecksNote(box);
    }

    // The job of a ready setup in the quick setup (flow_quick_assist.php):
    // the preset sets the rest, so only the instruction and the channel the
    // work card goes to are asked.
    function assistBrief(node) {
        var config = node.config;
        var box = el('div', 'wsf-form');
        var report = channelPick(config, t('fl_post_pick'));

        report.setAttribute('data-refocus', 'assist-report-' + node.id);
        report.addEventListener('change', function () {
            config.channel_id = parseInt(report.value, 10) || 0;
            refreshNode(node);
        });
        box.appendChild(valueField(node, t('fl_quick_assist_do'), config.instruction || '', 4000, function (value) {
            config.instruction = value;
            refreshNode(node);
        }, true, t('fl_quick_assist_help')));
        box.appendChild(channelChoice(t('fl_assist_report'), report, config));

        return box;
    }

    // The note under the instruction: its lines starting with "[ ]" are a
    // checklist the assistant marks for each record (assist_record_new.php).
    // The instruction's field is found by its caption, as it is drawn by
    // valueField() and the ready instructions may wrap it.
    function assistChecksNote(box) {
        var captions = [t('fl_assist_instruction'), t('fl_assist_instruction_each')];
        var wrap = null;

        box.querySelectorAll('.pg-field-label').forEach(function (label) {
            if (!wrap && captions.indexOf(label.textContent) !== -1) {
                wrap = label.closest('.mb-5');
            }
        });

        if (wrap) {
            wrap.appendChild(el('div', 'pg-field-help wsf-assist-checks-note', t('fl_assist_checks_note')));
        }
    }

    // The canvas's helpers for the second assistant
    // (assets/js/workspace_flow_assist_second.js).
    function assistSecondHelpers(node) {
        return {
            K: K,
            assistants: assistLists().assistants,
            edit: state.edit,
            field: field,
            changed: function () { refreshNode(node); },
            redraw: function (focus) {
                state.refocus = focus || '';
                drawSettings();
            }
        };
    }

    // "If it does not answer" and "Second pair of eyes" on the Job tab.
    function assistSecond(box, node) {
        if (window.PGWsFlowAssistSecond && node.config.assistant) {
            window.PGWsFlowAssistSecond.jobFields(box, node, assistSecondHelpers(node));
        }
    }

    // "Ready instructions" over the instruction
    // (assets/js/workspace_flow_assist_ready.js) with the canvas's helpers.
    function assistReady(wrap, node) {
        if (window.PGWsFlowAssistReady) {
            window.PGWsFlowAssistReady.attach(wrap, node, {
                K: K,
                items: (stepLists().assist || {}).ready || [],
                edit: state.edit,
                changed: function () { refreshNode(node); },
                redraw: function (focus) {
                    state.refocus = focus || '';
                    drawSettings();
                }
            });
        }
    }

    // "Sources it may look at" (assets/js/workspace_flow_assist_outside.js)
    // with the canvas's helpers.
    function assistOutside(box, node) {
        var assist = stepLists().assist || {};

        if (!window.PGWsFlowAssistOutside || !assist.outside) {
            return;
        }

        window.PGWsFlowAssistOutside.draw(box, node, {
            K: K,
            offer: assist.outside,
            edit: state.edit,
            changed: function () { refreshNode(node); },
            redraw: function (focus) {
                state.refocus = focus || '';
                drawSettings();
            }
        });
    }

    // "Kind of job": one job, or over a list of records.
    function assistKindField(box, node) {
        var config = node.config;
        var part = el('div', 'mb-5');
        var seg = el('div', 'pg-seg');

        part.appendChild(el('div', 'pg-field-label', t('fl_assist_kind')));
        seg.setAttribute('role', 'group');
        seg.setAttribute('aria-label', t('fl_assist_kind'));
        [['single', 'fl_assist_kind_single'], ['list', 'fl_assist_kind_list']].forEach(function (pair) {
            var choice = K.lookButton('pg-seg-item', t(pair[1]), '');

            choice.setAttribute('aria-pressed', ((config.mode || 'single') === pair[0]) ? 'true' : 'false');
            choice.setAttribute('data-refocus', 'assist-kind-' + pair[0] + '-' + node.id);
            choice.disabled = !state.edit;
            choice.addEventListener('click', function () {
                config.mode = pair[0];
                state.refocus = 'assist-kind-' + pair[0] + '-' + node.id;
                refreshNode(node);
                drawSettings();
            });
            seg.appendChild(choice);
        });
        part.appendChild(seg);
        box.appendChild(part);
    }

    // The editor's Preview of a list, by box: the settings it was asked
    // with, the answer (count, titles) and whether its titles are shown.
    var assistPreviews = {};

    function assistPreviewKey(config) {
        return JSON.stringify([config.source || '', config.filters || [], !!config.resume, config.per_run || 20]);
    }

    // Asks the server how many records the list holds and the first titles
    // a run would take (ws_assist_list_preview()); no assistant is asked.
    function assistPreviewAsk(node) {
        var config = node.config;
        var key = assistPreviewKey(config);
        var held = assistPreviews[node.id];

        if (!state.flow || !state.flow.id || !config.source || (held && (held.key === key))) {
            return;
        }

        assistPreviews[node.id] = { key: key, count: null, titles: [], error: '', open: !!(held && held.open) };
        K.api('ws_flow_assist_preview', {
            flow_id: state.flow.id,
            node_id: node.id,
            config: { source: config.source, filters: config.filters || [], resume: config.resume !== false, per_run: config.per_run || 20 }
        }).then(function (data) {
            var now = assistPreviews[node.id];

            if (now && (now.key === key)) {
                now.count = data.count || 0;
                now.titles = data.titles || [];
                drawSettings();
            }
        }).catch(function (error) {
            var now = assistPreviews[node.id];

            if (now && (now.key === key)) {
                now.count = 0;
                now.error = (error && error.message) || t('error_generic');
                drawSettings();
            }
        });
    }

    // The sources of a group ("Site upkeep") under its heading, after the
    // others.
    function assistSourceGroups(pick, sources, value) {
        var groups = {};

        Array.prototype.slice.call(pick.options).forEach(function (option) {
            var item = sources.filter(function (one) { return one.key === option.value; })[0];

            if (item && item.group) {
                if (!groups[item.group]) {
                    groups[item.group] = el('optgroup', '');
                    groups[item.group].label = item.group;
                    pick.appendChild(groups[item.group]);
                }

                groups[item.group].appendChild(option);
            }
        });
        pick.value = value;
    }

    // "Which records": Preview at the right, the source, the filters as
    // removable chips with the add row of the memory entries, then the two
    // switches and the number a run.
    function assistRecordsField(box, node) {
        var config = node.config;
        var lists = assistLists();
        var part = el('div', 'mb-5');
        var head = el('div', 'wsf-field-head mb-1');
        var label = el('label', 'pg-field-label mb-0', t('fl_assist_records'));
        var source = lists.sources.filter(function (item) { return item.key === config.source; })[0] || null;
        // A source of a group says its count instead of its kind.
        var options = [['', t('fl_assist_source_pick')]].concat(lists.sources.map(function (item) { return [item.key, item.label + ' · ' + (item.group ? item.count : item.kind)]; }));
        var pick = K.select(options, config.source || '');
        var filterOf = function (kind) {
            return lists.filters.filter(function (item) { return item.kind === kind; })[0] || null;
        };
        var chipText = function (filter) {
            var known = filterOf(filter.kind);

            // A filter with a number of its own draws it, as the server's
            // words do; the list's label holds only the default number.
            if (filter.kind === 'not_looked') {
                return t('fl_assist_filter_days', filter.days || lists.days);
            }

            if ((filter.kind === 'asked') && filter.times) {
                return t('fl_assist_filter_times', filter.times);
            }

            return known ? known.label : filter.kind;
        };
        // "Translation missing": the languages it looks at, as toggle chips
        // under the filters (none chosen: every language).
        var languageChips = function (filter) {
            var row = el('div', 'wsf-assist-chips mt-2');

            filter.languages = Array.isArray(filter.languages) ? filter.languages : [];
            row.setAttribute('role', 'group');
            row.setAttribute('aria-label', t('fl_assist_filter_languages'));
            lists.languages.forEach(function (language) {
                var on = filter.languages.indexOf(language.code) !== -1;
                var chip = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', on ? 'bi-check-lg' : '');

                chip.appendChild(el('span', 'text-truncate', language.code.toUpperCase()));
                chip.title = language.label;
                chip.setAttribute('aria-pressed', on ? 'true' : 'false');
                chip.setAttribute('data-refocus', 'assist-filter-language-' + node.id + '-' + language.code);
                chip.disabled = !state.edit;
                chip.addEventListener('click', function () {
                    filter.languages = on ? filter.languages.filter(function (code) { return code !== language.code; }) : filter.languages.concat([language.code]);
                    state.refocus = 'assist-filter-language-' + node.id + '-' + language.code;
                    refreshNode(node);
                    drawSettings();
                });
                row.appendChild(chip);
            });

            return row;
        };

        config.filters = Array.isArray(config.filters) ? config.filters : [];

        if (config.source && !source) {
            options.push([config.source, config.source]);
            K.clear(pick);
            options.forEach(function (option) {
                var item = el('option', '', option[1]);

                item.value = option[0];
                pick.appendChild(item);
            });
            pick.value = config.source;
        }

        assistSourceGroups(pick, lists.sources, config.source || '');
        pick.id = 'wsf-assist-source-' + node.id;
        label.htmlFor = pick.id;
        pick.setAttribute('data-refocus', 'assist-source-' + node.id);
        pick.disabled = !state.edit;
        pick.addEventListener('change', function () {
            var now = lists.sources.filter(function (item) { return item.key === pick.value; })[0] || null;

            config.source = pick.value;
            // A filter the new source does not take goes with the old one.
            config.filters = config.filters.filter(function (filter) {
                return !now || (now.filters.indexOf(filter.kind) !== -1);
            });
            refreshNode(node);
            drawSettings();
        });
        head.appendChild(label);

        // Preview (N) at the right of the label, its titles under the source.
        var preview = assistPreviews[node.id];

        if (config.source) {
            assistPreviewAsk(node);
            preview = assistPreviews[node.id];

            var count = (preview && (preview.count !== null)) ? preview.count : '…';
            var show = K.lookButton('pg-button pg-button-ghost pg-button-sm ms-auto', t('fl_assist_preview', count), 'bi-eye');

            show.setAttribute('aria-expanded', (preview && preview.open) ? 'true' : 'false');
            show.setAttribute('data-refocus', 'assist-preview-' + node.id);
            show.addEventListener('click', function () {
                if (assistPreviews[node.id]) {
                    assistPreviews[node.id].open = !assistPreviews[node.id].open;
                }

                state.refocus = 'assist-preview-' + node.id;
                drawSettings();
            });
            head.appendChild(show);
        }

        part.appendChild(head);
        part.appendChild(pick);

        if (preview && preview.open && (preview.count !== null)) {
            var shown = el('div', 'wsf-assist-preview mt-2');

            if (preview.error) {
                shown.appendChild(el('div', 'pg-field-help fg-danger', preview.error));
            } else if (!preview.titles.length) {
                shown.appendChild(el('div', 'pg-field-help', t('fl_assist_preview_none')));
            } else {
                preview.titles.forEach(function (title) {
                    shown.appendChild(el('div', 'pg-text-meta text-truncate', title));
                });

                if (preview.count > preview.titles.length) {
                    shown.appendChild(el('div', 'pg-field-help', t('fl_assist_preview_more', preview.count - preview.titles.length)));
                }
            }

            part.appendChild(shown);
        }

        // The filters, each a chip taken out by its ×.
        var chips = el('div', 'wsf-assist-chips mt-2');

        config.filters.forEach(function (filter, index) {
            var chip = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', 'bi-funnel');

            chip.appendChild(el('span', 'text-truncate', chipText(filter)));
            chip.appendChild(K.icon('bi-x'));
            chip.title = chipText(filter);
            chip.setAttribute('aria-label', t('fl_assist_mem_remove', chipText(filter)));
            chip.disabled = !state.edit;
            chip.addEventListener('click', function () {
                config.filters.splice(index, 1);
                state.refocus = 'assist-filter-add-' + node.id;
                refreshNode(node);
                drawSettings();
            });
            chips.appendChild(chip);
        });
        part.appendChild(chips);

        config.filters.forEach(function (filter) {
            if ((filter.kind === 'translation_missing') && lists.languages.length) {
                part.appendChild(languageChips(filter));
            }
        });

        // The filters a site upkeep source takes, in a line.
        if (source && source.help) {
            part.appendChild(el('div', 'pg-field-help mt-2', source.help));
        }

        var free = lists.filters.filter(function (filter) {
            return (!source || (source.filters.indexOf(filter.kind) !== -1))
                && !config.filters.some(function (one) { return one.kind === filter.kind; });
        });

        if (state.edit && free.length) {
            var group = el('div', 'wsf-link-add');
            var add = K.select([['', t('fl_assist_filter_pick')]].concat(free.map(function (filter) {
                return [filter.kind, filter.days ? t('fl_assist_filter_days', lists.days) : filter.label];
            })), '');
            var button = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_assist_filter_add'), 'bi-plus-lg');

            add.className = 'pg-input pg-input-sm wsf-connect';
            add.setAttribute('aria-label', t('fl_assist_filter_pick'));
            add.setAttribute('data-refocus', 'assist-filter-add-' + node.id);
            button.addEventListener('click', function () {
                if (!add.value) {
                    add.focus();
                    return;
                }

                config.filters.push((add.value === 'translation_missing') ? { kind: add.value, days: 0, languages: [] } : { kind: add.value, days: (add.value === 'not_looked') ? lists.days : 0 });
                state.refocus = 'assist-filter-add-' + node.id;
                refreshNode(node);
                drawSettings();
            });
            group.appendChild(add);
            group.appendChild(button);
            part.appendChild(group);
        }

        // "Continue where it left off"; the records a run takes are set on
        // the Limits and approval tab.
        var resume = K.form.switchRow(t('fl_assist_resume'), config.resume !== false);
        var row = el('div', 'wsf-assist-row');

        resume.row.classList.add('wsf-assist-switch', 'small');
        resume.input.disabled = !state.edit;
        resume.input.setAttribute('data-refocus', 'assist-resume-' + node.id);
        resume.input.addEventListener('change', function () {
            config.resume = resume.input.checked;
            refreshNode(node);
        });
        row.appendChild(resume.row);
        part.appendChild(row);

        var skip = K.form.switchRow(t('fl_assist_skip'), config.skip_same !== false);

        skip.row.classList.add('wsf-assist-switch', 'small');
        skip.input.disabled = !state.edit;
        skip.input.setAttribute('data-refocus', 'assist-skip-' + node.id);
        skip.input.addEventListener('change', function () {
            config.skip_same = skip.input.checked;
            refreshNode(node);
        });
        part.appendChild(skip.row);
        box.appendChild(part);
    }

    // What a box's job leaves out of what it reads: its report channel, and
    // the chosen records, each reason a line, by the names
    // this person may read (ws_assist_memory_warnings()): as of the last save.
    function fillAssistLeft(part, node) {
        var memory = (node.config || {}).memory || {};
        var lines = [];

        state.warnings.forEach(function (warning) {
            if ((warning.node === node.id) && (warning.code === 'readings_left_out')) {
                lines.push(t((warning.held === 'guest') ? 'fl_assist_held_guest' : 'fl_assist_held_place'));
            }

            if ((warning.node !== node.id) || (warning.code !== 'memory_left_out')) {
                return;
            }

            if (!warning.left) {
                lines = lines.concat((memory.kind === 'tag') ? [t('fl_assist_mem_left_tag')] : []);
                return;
            }

            (memory.ids || []).forEach(function (id) {
                var entry = assistLists().memory.filter(function (item) { return item.id === id; })[0];
                var name = entry ? '“' + entry.title + '”' : '#' + id;

                if (warning.left.readers.indexOf(id) !== -1) {
                    lines.push(t('fl_assist_mem_left_readers', name));
                } else if (warning.left.assistant.indexOf(id) !== -1) {
                    lines.push(t('fl_assist_mem_left_assistant', name));
                }
            });
        });
        K.clear(part);
        lines.forEach(function (line) {
            var row = el('div', 'd-flex gap-2 small mt-2 text-break');

            row.appendChild(K.icon('bi-exclamation-circle fg-warning flex-shrink-0'));
            row.appendChild(el('span', '', line));
            part.appendChild(row);
        });
    }

    // Memory: the segmented choice, then the entries chosen as chips with
    // the add row under them (as the leave rules have) or the tag, and a line
    // on which memory the job reads.
    function assistMemoryField(box, node) {
        var config = node.config;
        var memory = config.memory = config.memory || { kind: 'none', ids: [], tag: '' };
        var entries = assistLists().memory;
        var part = el('div', 'mb-5');
        var seg = el('div', 'pg-seg pg-seg-wrap');
        var titleOf = function (id) {
            var entry = entries.filter(function (item) { return item.id === id; })[0];

            return entry ? entry.title : '#' + id;
        };

        memory.ids = memory.ids || [];
        part.appendChild(el('div', 'pg-field-label', t('fl_assist_memory')));
        seg.setAttribute('role', 'group');
        seg.setAttribute('aria-label', t('fl_assist_memory'));
        ASSIST_MEMORY.forEach(function (pair) {
            var choice = K.lookButton('pg-seg-item', t(pair[1]), '');

            choice.setAttribute('aria-pressed', (memory.kind === pair[0]) ? 'true' : 'false');
            choice.setAttribute('data-refocus', 'assist-memory-' + pair[0] + '-' + node.id);
            choice.disabled = !state.edit;
            choice.addEventListener('click', function () {
                memory.kind = pair[0];
                memory.ids = (pair[0] === 'selected') ? memory.ids : ((pair[0] === 'one') ? memory.ids.slice(0, 1) : []);
                memory.tag = (pair[0] === 'tag') ? (memory.tag || '') : '';
                state.refocus = 'assist-memory-' + pair[0] + '-' + node.id;
                refreshNode(node);
                drawSettings();
            });
            seg.appendChild(choice);
        });
        part.appendChild(seg);

        // Which memory the job reads (ws_assist_memory_given()).
        if (memory.kind !== 'none') {
            part.appendChild(el('div', 'pg-field-help mt-1', t((memory.kind === 'general') ? 'fl_assist_mem_general_help' : 'fl_assist_mem_named_help')));
        }

        if (memory.kind === 'tag') {
            var tags = [];

            entries.forEach(function (entry) {
                (entry.tags || []).forEach(function (tag) {
                    if (tags.indexOf(tag) === -1) {
                        tags.push(tag);
                    }
                });
            });

            if (memory.tag && (tags.indexOf(memory.tag) === -1)) {
                tags.push(memory.tag);
            }

            var tag = K.select([['', t('fl_assist_tag_pick')]].concat(tags.map(function (one) { return [one, '#' + one]; })), memory.tag || '');

            tag.className = 'pg-input pg-input-sm mt-2';
            tag.disabled = !state.edit;
            tag.setAttribute('aria-label', t('fl_assist_tag_pick'));
            tag.setAttribute('data-refocus', 'assist-memory-pick-' + node.id);
            tag.addEventListener('change', function () {
                memory.tag = tag.value;
                refreshNode(node);
            });
            part.appendChild(tag);
        }

        if ((memory.kind === 'selected') || (memory.kind === 'one')) {
            var chips = el('div', 'wsf-assist-chips mt-2');
            var most = (memory.kind === 'one') ? 1 : 20;

            memory.ids.forEach(function (id, index) {
                var chip = K.lookButton('pg-button pg-button-quiet pg-button-sm', '', 'bi-bookmark-fill');

                // A long title is cut; its whole name is the chip's label.
                chip.appendChild(el('span', 'text-truncate lh-sm', titleOf(id)));
                chip.appendChild(K.icon('bi-x'));
                chip.title = titleOf(id);
                chip.setAttribute('aria-label', t('fl_assist_mem_remove', titleOf(id)));
                chip.disabled = !state.edit;
                chip.addEventListener('click', function () {
                    memory.ids.splice(index, 1);
                    state.refocus = 'assist-memory-add-' + node.id;
                    refreshNode(node);
                    drawSettings();
                });
                chips.appendChild(chip);
            });

            part.appendChild(chips);

            var free = entries.filter(function (entry) { return memory.ids.indexOf(entry.id) === -1; });

            if (state.edit && (memory.ids.length < most) && free.length) {
                var group = el('div', 'wsf-link-add');
                var add = K.select([['', t('fl_assist_mem_pick')]].concat(free.map(function (entry) { return [String(entry.id), entry.title]; })), '');
                var button = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_assist_mem_add'), 'bi-plus-lg');

                add.className = 'pg-input pg-input-sm wsf-connect';
                add.setAttribute('aria-label', t('fl_assist_mem_pick'));
                add.setAttribute('data-refocus', 'assist-memory-add-' + node.id);
                button.addEventListener('click', function () {
                    if (!add.value) {
                        add.focus();
                        return;
                    }

                    memory.ids.push(parseInt(add.value, 10));
                    state.refocus = 'assist-memory-add-' + node.id;
                    refreshNode(node);
                    drawSettings();
                });
                group.appendChild(add);
                group.appendChild(button);
                part.appendChild(group);
            } else if (!entries.length) {
                part.appendChild(el('div', 'pg-field-help mt-1', t('fl_assist_mem_empty')));
            }
        }

        var left = el('div', 'wsf-assist-left');

        left.setAttribute('data-assist-left', node.id);
        left.setAttribute('role', 'status');
        fillAssistLeft(left, node);
        part.appendChild(left);

        // "Keep working notes" (assist_notes.php): on unless turned off.
        var notes = K.form.switchRow(t('fl_assist_notes'), config.notes !== false);

        notes.row.classList.add('wsf-assist-switch', 'small', 'mt-3');
        notes.input.disabled = !state.edit;
        notes.input.setAttribute('data-refocus', 'assist-notes-' + node.id);
        notes.input.addEventListener('change', function () {
            config.notes = notes.input.checked;
            refreshNode(node);
        });
        part.appendChild(notes.row);

        if (window.PGWsFlowAssistNotes) {
            window.PGWsFlowAssistNotes.draw(part, node, { K: K, flow: state.flow });
        }

        box.appendChild(part);
    }

    // The Outputs tab: the values the next boxes read, each by its key in
    // the code tone, then the arrows with a dot in their tone and when each
    // is taken. Nothing to set.
    function assistOutputs() {
        var box = el('div', 'wsf-links wsf-assist-outputs mb-5');

        box.appendChild(el('h3', 'wsf-side-sub', t('fl_assist_outputs_head')));
        ((FL.outputs || {}).assist || []).forEach(function (output) {
            var row = el('div', 'wsf-link-row');

            row.appendChild(el('span', 'pg-code-chip', output.key));
            row.appendChild(el('span', 'pg-text-meta flex-grow-1', output.label));
            box.appendChild(row);
        });
        box.appendChild(el('h3', 'wsf-side-sub mt-4', t('fl_assist_arrows')));
        ASSIST_ARROWS.forEach(function (arrow) {
            var row = el('div', 'wsf-link-row');

            row.appendChild(el('span', 'pg-pill pg-tone-' + arrow[1], t(OUTCOMES[arrow[0]])));
            row.appendChild(el('span', 'pg-text-meta flex-grow-1', t(arrow[2])));
            box.appendChild(row);
        });
        box.appendChild(el('p', 'pg-text-meta fg-secondary mt-2 mb-0', t('fl_assist_arrows_help')));

        return box;
    }

    // A box that adds or changes a row: its table, the row a change names,
    // then a field per column. Cells the form cannot show (a table not
    // among those the person changes, or a text that is no JSON object)
    // are shown as their JSON, so a box built over the API saves unchanged.
    function rowWriteFields(box, node) {
        var config = node.config;
        var table = rowWriteTable(config);

        box.appendChild(tableChoice(node, 'tables_edit', t('fl_rows_table_help'), function () {
            // Column ids are one table's: its cells do not fit another.
            config.cells = '';
        }));

        if (node.kind === 'row_set') {
            rowByField(box, node);
        }

        if (!config.table_id) {
            return;
        }

        var cells = rowCells(config.cells);

        if (!table || (cells === null)) {
            var bad = el('div', 'small fg-danger mb-5');

            bad.setAttribute('role', 'status');
            bad.textContent = (cells === null) ? t('fl_rows_json_bad') : '';
            box.appendChild(el('div', 'small fg-secondary mb-2', t('fl_rows_json_why')));
            box.appendChild(valueField(node, t('fl_rows_json'), config.cells, 20000, function (value) {
                config.cells = value;
                bad.textContent = (rowCells(value) === null) ? t('fl_rows_json_bad') : '';
                refreshNode(node);
            }, true, t('fl_rows_json_help')));
            box.appendChild(bad);

            return;
        }

        var columns = rowWriteColumns(table);
        var group = el('fieldset', 'wsf-rows-cells');

        group.appendChild(el('legend', 'pg-field-label', t('fl_rows_cells')));
        group.appendChild(el('div', 'pg-field-help mt-0 mb-2', columns.length ? t((node.kind === 'row_set') ? 'fl_rows_set_help' : 'fl_rows_add_help') : t('fl_rows_no_columns')));
        columns.forEach(function (column) {
            group.appendChild(cellField(node, column, cells[column.id]));
        });

        if (node.kind === 'row_add') {
            var note = el('div', 'small mb-5 d-none');

            note.setAttribute('role', 'status');
            group.appendChild(note);
            answerNote = { id: node.id, draw: function () { drawAnswerNote(note, node, columns); } };
            answerNote.draw();
        }

        box.appendChild(group);
    }

    // The days of the week by number, 1 Monday - 7 Sunday.
    var DAYS = { 1: 'fl_day_mon', 2: 'fl_day_tue', 3: 'fl_day_wed', 4: 'fl_day_thu', 5: 'fl_day_fri', 6: 'fl_day_sat', 7: 'fl_day_sun' };

    // What a condition box's rule is, in a few words on the box.
    function conditionMeta(rule, node) {
        var lists = stepLists();

        if (rule.type === 'value') {
            var named = rule.ref ? valueNames(node)[rule.ref] : null;

            return named ? named.label : (rule.ref ? rule.ref.slice(2, -2) : t('fl_cond_none'));
        }

        if (rule.type === 'task_label') {
            var label = flowLabels().filter(function (item) { return item.id === rule.label; })[0];

            return label ? t('fl_cond_label') + ': ' + label.name : t('fl_cond_none');
        }

        if (rule.type === 'workday') {
            return t('fl_cond_workday');
        }

        if (rule.type === 'weekdays') {
            return (rule.days || []).map(function (day) { return t(DAYS[day]); }).join(', ') || t('fl_cond_none');
        }

        if (rule.type === 'hours') {
            return (window.PGWsDates.clock(rule.from) || '?') + ' – ' + (window.PGWsDates.clock(rule.to) || '?');
        }

        if (rule.type === 'metric') {
            var metric = lists.metrics.filter(function (item) { return item.key === rule.metric; })[0];

            return metric ? metric.label : (rule.metric || t('fl_cond_none'));
        }

        if (rule.type === 'record') {
            var record = lists.records[rule.record];
            var meta = (record && record.fields[rule.field]) ? record.fields[rule.field].label : rule.field;

            return (record ? record.label : (rule.record || '')) + (rule.id ? ' #' + rule.id : '') + (meta ? ' · ' + meta : '');
        }

        return t('fl_cond_none');
    }

    // A condition: its kind of rule, then that rule's settings, as the
    // scheduled form takes them. Somebody who may not change the flow reads
    // no record number and no value (ws_flow_condition_masked()).
    function conditionFields(box, node) {
        var config = node.config;
        var rule = config.rule = (config.rule && typeof config.rule === 'object') ? config.rule : { type: '' };
        var types = [['', t('fl_cond_pick')], ['workday', t('fl_cond_workday')], ['weekdays', t('fl_cond_weekdays')], ['hours', t('fl_cond_hours')], ['metric', t('fl_cond_metric')], ['record', t('fl_cond_record')], ['value', t('fl_cond_value_rule')], ['task_label', t('fl_cond_task_label')]];
        var type = K.select(types, rule.type || '');
        var changed = function () {
            refreshNode(node);
        };

        type.addEventListener('change', function () {
            config.rule = { type: type.value };

            if (type.value === 'weekdays') {
                config.rule.days = [1, 2, 3, 4, 5];
            } else if (type.value === 'hours') {
                config.rule.from = '09:00';
                config.rule.to = '18:00';
            } else if ((type.value === 'metric') || (type.value === 'record') || (type.value === 'value')) {
                config.rule.op = (type.value === 'metric') ? 'gt' : 'eq';
                config.rule.value = '';
            }

            if (type.value === 'value') {
                config.rule.ref = '';
            }

            if (type.value === 'task_label') {
                config.rule.task = '';
                config.rule.label = 0;
            }

            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_cond_kind'), type, t('fl_cond_help')));

        if (rule.type === 'weekdays') {
            var days = el('div', 'wsf-people-list');

            days.setAttribute('role', 'group');
            days.setAttribute('aria-label', t('fl_cond_weekdays'));
            [1, 2, 3, 4, 5, 6, 7].forEach(function (day) {
                var row = el('label', 'wsf-person');
                var check = el('input', 'check m-0');

                check.type = 'checkbox';
                check.checked = (rule.days || []).indexOf(day) !== -1;
                check.disabled = !state.edit;
                check.addEventListener('change', function () {
                    var chosen = (rule.days || []).filter(function (item) { return item !== day; });

                    if (check.checked) {
                        chosen.push(day);
                    }

                    rule.days = chosen.sort();
                    changed();
                });
                row.appendChild(check);
                row.appendChild(document.createTextNode(t(DAYS[day])));
                days.appendChild(row);
            });
            box.appendChild(field(t('fl_cond_weekdays'), days));
        }

        if (rule.type === 'hours') {
            [['from', 'fl_cond_from'], ['to', 'fl_cond_to']].forEach(function (pair) {
                var key = pair[0];
                var clock = dateInput('time', rule[key], function (typed) {
                    rule[key] = typed;
                    changed();
                });

                box.appendChild(field(t(pair[1]), clock));
            });
        }

        if (rule.type === 'metric') {
            conditionMetric(box, node, rule);
        }

        if (rule.type === 'record') {
            conditionRecord(box, node, rule);
        }

        if (rule.type === 'value') {
            conditionValueRule(box, node, rule);
        }

        if (rule.type === 'task_label') {
            conditionLabelRule(box, node, rule);
        }
    }

    // The labels a box may name (ws_flow_labels_offered()): the team's, then
    // each channel's the person reads.
    function flowLabels() {
        return (FL.steps || {}).labels || [];
    }

    // A label as a list names it: a channel's after its channel's name.
    function flowLabelName(label) {
        var channel = label.channel_id ? (BOOT.channels || []).filter(function (item) { return item.id === label.channel_id; })[0] : null;

        return (label.channel_id ? '#' + (channel ? channel.name : label.channel_id) + ' › ' : '') + label.name;
    }

    // A task's label looked for: the task a number of the run names (a
    // number value of a box before this one, or of what started the run),
    // and the label (ws_flow_condition_normalize() task_label).
    function conditionLabelRule(box, node, rule) {
        var options = [['', t('fl_cond_task_pick')]];
        var known = {};

        valueGroups(node).forEach(function (group) {
            group.values.forEach(function (value) {
                if (value.type === 'number') {
                    known[value.token] = true;
                    options.push([value.token, nameOf(group.node) + ' › ' + value.label + (group.skipped ? ' (' + t('fl_values_skipped') + ')' : '')]);
                }
            });
        });

        if (rule.task && !known[rule.task]) {
            options.push([rule.task, rule.task.slice(2, -2)]);
        }

        var task = K.select(options, rule.task || '');

        task.addEventListener('change', function () {
            rule.task = task.value;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_cond_task_ref'), task, (options.length > 1) ? t('fl_cond_task_help') : t('fl_values_none')));

        var labels = [['0', t('fl_cond_label_pick')]].concat(flowLabels().map(function (label) { return [String(label.id), flowLabelName(label)]; }));

        if (rule.label && !flowLabels().some(function (label) { return label.id === rule.label; })) {
            labels.push([String(rule.label), '#' + rule.label]);
        }

        var label = K.select(labels, String(rule.label || 0));

        label.addEventListener('change', function () {
            rule.label = parseInt(label.value, 10) || 0;
            refreshNode(node);
        });
        box.appendChild(field(t('fl_cond_label'), label, flowLabels().length ? '' : t('fl_labels_none')));
    }

    // The labels a task box puts on the task it opens, ticked from the
    // offered ones, 10 at most (ws_flow_task_labels_normalize()); one no
    // longer offered stays ticked until it is taken off.
    function taskLabelsField(box, node) {
        var config = node.config;
        var chosen = config.labels = Array.isArray(config.labels) ? config.labels : [];
        var list = el('div', 'wsf-people-list');
        var offered = flowLabels().slice();

        chosen.forEach(function (id) {
            if (!offered.some(function (label) { return label.id === id; })) {
                offered.push({ id: id, name: '#' + id, channel_id: 0 });
            }
        });

        list.setAttribute('role', 'group');
        list.setAttribute('aria-label', t('fl_task_labels'));
        offered.forEach(function (label) {
            var row = el('label', 'wsf-person');
            var check = el('input', 'check m-0');

            check.type = 'checkbox';
            check.checked = chosen.indexOf(label.id) !== -1;
            check.disabled = !state.edit;
            check.addEventListener('change', function () {
                var now = config.labels.filter(function (id) { return id !== label.id; });

                if (check.checked && (now.length < 10)) {
                    now.push(label.id);
                }

                check.checked = now.indexOf(label.id) !== -1;
                config.labels = now;
                refreshNode(node);
            });
            row.appendChild(check);
            row.appendChild(document.createTextNode(flowLabelName(label)));
            list.appendChild(row);
        });
        box.appendChild(field(t('fl_task_labels'), offered.length ? list : el('div', 'fg-secondary', t('fl_labels_none')), offered.length ? t('fl_task_labels_help') : ''));
    }

    // The comparisons a value takes by its type (ws_flow_condition_value_operators()).
    var VALUE_OPS = { number: ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty'], text: ['eq', 'neq', 'contains', 'empty', 'not_empty'] };

    // The comparisons a value takes: a task field those of a workflow table
    // column of its type (ws_wtable_where_type_operators()) a value rule
    // keeps, one of a few values a text's without "contains", any other
    // value its type's.
    function valueOps(value) {
        if (value && value.column) {
            var all = VALUE_OPS.number.concat(['contains']);

            return (stepLists().where.types[value.column.type] || ['eq']).filter(function (op) { return all.indexOf(op) !== -1; });
        }

        if (value && value.values) {
            return VALUE_OPS.text.filter(function (op) { return op !== 'contains'; });
        }

        return VALUE_OPS[(value && (value.type === 'number')) ? 'number' : 'text'];
    }

    // A task's event narrowed to one channel gives that channel's own task
    // fields, in the order of its "Task fields" window
    // (ws_flow_task_field_outputs()).
    function taskFieldValues(config) {
        var named = /^workspace\.task\./.test(config.event || '') && ((parseInt(config.channel_id, 10) || 0) > 0);

        return (named ? (stepLists().task_fields[config.channel_id] || []) : []).map(function (one) {
            return { key: 'task_field_' + one.id, label: one.name, type: ((one.type === 'number') || (one.type === 'money')) ? 'number' : 'text', column: one };
        });
    }

    // Whether the flow starts on a task's event, whose channel's task
    // fields a condition may compare.
    function startsOnTask() {
        return state.graph.nodes.some(function (one) { return (one.kind === 'event') && /^workspace\.task\./.test(one.config.event || ''); });
    }

    // The value a task field is compared with, kept as a workflow table
    // condition keeps it: a status and a checkbox chosen from what they
    // hold (whereValueField()), money typed the site's way in minor units, a
    // number as a machine figure (whereKept()).
    function conditionFieldValue(box, node, rule, column) {
        if ((column.type === 'status') || (column.type === 'checkbox')) {
            box.appendChild(whereValueField(node, column, rule, function () { refreshNode(node); }));
            return;
        }

        var input = textInput(whereShown(column, String(rule.value || '')), 500, function (typed) {
            rule.value = whereKept(column, typed);
            refreshNode(node);
        });
        var help = { money: t('fl_rows_money_help'), date: t(((column.options || {}).time) ? 'fl_rows_time_help' : 'fl_rows_date_help') }[column.type] || '';

        box.appendChild(field(t('fl_cond_value'), input, help));
    }

    // A value of the run compared: what started it or a box before this one
    // (the values "Add value" offers), the comparison its type takes, and
    // what it is compared with; a number's a number.
    function conditionValueRule(box, node, rule) {
        var options = [['', t('fl_cond_value_ref_pick')]];
        var values = {};
        var fields = [];

        valueGroups(node).forEach(function (group) {
            group.values.forEach(function (value) {
                values[value.token] = value;

                // A task field is listed under "Task fields", by its name.
                if (value.column) {
                    fields.push([value.token, value.label]);
                    return;
                }

                options.push([value.token, nameOf(group.node) + ' › ' + value.label + (group.skipped ? ' (' + t('fl_values_skipped') + ')' : '')]);
            });
        });

        // The flow's variables, read when the box runs.
        flowVariables().forEach(function (item) {
            var token = '{{var.' + item.name + '}}';

            values[token] = { token: token, key: item.name, type: item.kind, label: item.name };
            options.push([token, t('fl_values_variables') + ' › ' + item.name]);
        });

        if (rule.ref && !values[rule.ref]) {
            options.push([rule.ref, rule.ref.slice(2, -2)]);
        }

        var pick = K.select(options, rule.ref || '');
        var picked = values[rule.ref] || null;
        var ops = valueOps(picked);

        // A comparison kept from before the value had its list stays shown.
        if (rule.op && picked && picked.values && (ops.indexOf(rule.op) === -1)) {
            ops = ops.concat([rule.op]);
        }

        if (fields.length) {
            var group = el('optgroup');

            group.label = t('fl_cond_task_fields');
            fields.forEach(function (one) {
                var item = el('option', '', one[1]);

                item.value = one[0];
                item.selected = (one[0] === rule.ref);
                group.appendChild(item);
            });
            pick.appendChild(group);
        }

        pick.addEventListener('change', function () {
            rule.ref = pick.value;

            if (valueOps(values[rule.ref]).indexOf(rule.op) === -1) {
                rule.op = valueOps(values[rule.ref])[0];
            }

            // A task field's value is kept as its column keeps it; a checkbox
            // is compared with ticked until it is chosen otherwise.
            if (values[rule.ref] && values[rule.ref].column) {
                rule.value = (values[rule.ref].column.type === 'checkbox') ? '1' : '';
            }

            // One of a few values: what was typed for another value goes.
            if (values[rule.ref] && values[rule.ref].values && !values[rule.ref].values[rule.value]) {
                rule.value = '';
            }

            refreshNode(node);
            drawSettings();
        });
        // The note says where the task fields come from while the start waits for a task's event.
        box.appendChild(field(t('fl_cond_value_ref'), pick, (options.length + fields.length > 1) ? (startsOnTask() ? t('fl_cond_task_fields_note') : '') : t('fl_values_none')));

        var operators = stepLists().operators;
        var words = stepLists().where.operators;
        var choices = ops.map(function (key) { return [key, operators[key] || words[key] || key]; });

        if (picked && picked.column) {
            conditionCompare(box, node, rule, choices, { kind: 'field' });

            if ((rule.op !== 'empty') && (rule.op !== 'not_empty')) {
                conditionFieldValue(box, node, rule, picked.column);
            }

            return;
        }

        // One of a few values is picked by its label, as a record's status is.
        if (picked && picked.values) {
            conditionCompare(box, node, rule, choices, { kind: 'enum', values: Object.keys(picked.values), labels: picked.values });

            return;
        }

        conditionCompare(box, node, rule, choices, (picked && (picked.type === 'number')) ? { kind: 'number', money: picked.money } : null);
    }

    // A count compared with a number; a count of a channel's tasks reads one
    // channel, or every one, and a count measured against a number (products
    // low in stock) takes that number.
    function conditionMetric(box, node, rule) {
        var lists = stepLists();
        var options = [['', t('fl_cond_metric_pick')]].concat(lists.metrics.map(function (item) { return [item.key, item.label]; }));

        if (rule.metric && !lists.metrics.some(function (item) { return item.key === rule.metric; })) {
            options.push([rule.metric, rule.metric]);
        }

        var metric = K.select(options, rule.metric || '');
        var info = lists.metrics.filter(function (item) { return item.key === rule.metric; })[0];

        metric.addEventListener('change', function () {
            var picked = lists.metrics.filter(function (item) { return item.key === metric.value; })[0];

            rule.metric = metric.value;
            // A number to measure against starts at 5, the threshold a
            // converted scheduled action carried.
            rule.param = (picked && (picked.scope === 'threshold')) ? 5 : 0;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_cond_metric'), metric, (info && info.help) || ''));

        if (info && (info.scope === 'channel')) {
            var place = channelPick({ channel_id: rule.param || 0 }, t('fl_cond_any_channel'));

            place.addEventListener('change', function () {
                rule.param = parseInt(place.value, 10) || 0;
                refreshNode(node);
            });
            box.appendChild(field(t('fl_task_channel'), place));
        }

        if (info && (info.scope === 'threshold')) {
            var most = el('input', 'pg-input pg-input-sm wsf-number');

            most.type = 'number';
            most.min = '0';
            most.max = '1000000';
            most.value = String(rule.param || 0);
            most.addEventListener('input', function () {
                rule.param = Math.max(0, parseInt(most.value, 10) || 0);
                refreshNode(node);
            });
            box.appendChild(field(t('fl_cond_threshold'), most));
        }

        conditionCompare(box, node, rule, lists.counts.map(function (op) { return [op, lists.operators[op] || op]; }), (info && info.money) ? { kind: 'number', money: true } : null);
    }

    // A field of a record compared with a value.
    function conditionRecord(box, node, rule) {
        var lists = stepLists();
        var options = [['', t('fl_change_pick')]];

        Object.keys(lists.records).forEach(function (key) {
            options.push([key, lists.records[key].label]);
        });

        if (rule.record && !lists.records[rule.record]) {
            options.push([rule.record, rule.record]);
        }

        var kind = K.select(options, rule.record || '');
        var record = lists.records[rule.record] || null;
        var id = el('input', 'pg-input pg-input-sm wsf-number');

        kind.addEventListener('change', function () {
            rule.record = kind.value;
            rule.field = '';
            rule.value = '';
            refreshNode(node);
            drawSettings();
        });
        id.type = 'number';
        id.min = '1';
        id.value = rule.id ? String(rule.id) : '';
        id.addEventListener('input', function () {
            rule.id = Math.max(0, parseInt(id.value, 10) || 0);
            refreshNode(node);
        });
        box.appendChild(field(t('fl_change_kind'), kind));
        box.appendChild(field(t('fl_change_id'), id, state.edit ? t('fl_cond_id_help') : t('fl_cond_hidden')));

        var fields = record ? record.fields : {};
        var names = Object.keys(fields).filter(function (name) { return fields[name].column; });
        var pick = K.select([['', t('fl_cond_field_pick')]].concat(names.map(function (name) { return [name, fields[name].label]; })), rule.field || '');

        if (rule.field && (names.indexOf(rule.field) === -1)) {
            pick.appendChild(new Option(rule.field, rule.field, true, true));
        }

        pick.addEventListener('change', function () {
            rule.field = pick.value;
            rule.value = '';
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_cond_field'), pick));

        var meta = fields[rule.field] || null;
        var ops = Object.keys(lists.operators).filter(function (op) {
            return ((op !== 'within') && (op !== 'overdue')) || (meta && ((meta.kind === 'date') || (meta.kind === 'datetime')));
        });

        conditionCompare(box, node, rule, ops.map(function (op) { return [op, lists.operators[op]]; }), meta);
    }

    // How the value is compared, and the value: a field's choices where it
    // has them, else the value as the field holds it (conditionValue()). No
    // value for "is empty", its twin and "has gone by".
    function conditionCompare(box, node, rule, ops, meta) {
        var op = K.select(ops, rule.op || (ops[0] ? ops[0][0] : ''));

        op.addEventListener('change', function () {
            rule.op = op.value;
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_cond_op'), op));

        // A task field draws its own value (conditionFieldValue()).
        if ((rule.op === 'empty') || (rule.op === 'not_empty') || (rule.op === 'overdue') || (meta && (meta.kind === 'field'))) {
            return;
        }

        var input;

        if (meta && (meta.kind === 'enum') && ((rule.op === 'eq') || (rule.op === 'neq'))) {
            var listed = (meta.values || []);

            // A value typed before the list was there stays shown as it is.
            if (rule.value && (listed.indexOf(rule.value) === -1)) {
                listed = listed.concat([rule.value]);
            }

            input = K.select([['', t('fl_cond_value_pick')]].concat(listed.map(function (item) {
                return [item, (meta.labels && meta.labels[item]) ? meta.labels[item] : item];
            })), rule.value || '');
            input.addEventListener('change', function () {
                rule.value = input.value;
                refreshNode(node);
            });
        } else {
            // "Falls within the next days" takes a number of days.
            input = conditionValue((rule.op === 'within') ? null : meta, rule.value, function (value) {
                rule.value = value;
                refreshNode(node);
            });
        }

        box.appendChild(field(t('fl_cond_value'), input, (rule.op === 'within') ? t('fl_cond_within_help') : ''));
        currencyBeside(input, shopMoney(meta));
    }

    // The site's decimal mark (ws_flow_js_config()): ',' where the panel writes 1.234,5.
    function siteDecimal() {
        return (FL.decimal === ',') ? ',' : '.';
    }

    // A number typed the site's way, read as ws_calc_number() reads it: with
    // both marks the last one marks the decimals; a lone mark before groups
    // of three digits groups thousands, unless it is the site's decimal mark
    // written once (Turkish 1,500 is 1.5, 1.500 is 1500, 1.250,5 is 1250.5).
    // Gives a machine number as text, or null when the text is no number.
    function siteNumber(text) {
        var match = /^([+-]?)(\d[\d.,]*)$/.exec(String(text).replace(/[\s\u00a0]/g, ''));
        var decimal = '.';

        if (!match) {
            return null;
        }

        var digits = match[2];
        var dot = digits.lastIndexOf('.');
        var comma = digits.lastIndexOf(',');

        if ((dot !== -1) && (comma !== -1)) {
            decimal = (dot > comma) ? '.' : ',';
        } else if ((dot !== -1) || (comma !== -1)) {
            var mark = (dot !== -1) ? '.' : ',';
            var parts = digits.split(mark);
            // The first group holds one to three digits and no leading
            // nought, as on the server: 0.125 and 1234.567 group no
            // thousands.
            var grouped = /^[1-9][0-9]{0,2}$/.test(parts[0]) && parts.slice(1).every(function (part) { return part.length === 3; });

            decimal = (grouped && ((parts.length > 2) || (mark !== siteDecimal()))) ? ((mark === '.') ? ',' : '.') : mark;

            if ((parts.length > 2) && (decimal === mark)) {
                return null;
            }
        }

        // Trailing zeros of the decimals go: Turkish 1,500 is kept as 1.5.
        digits = digits.split((decimal === '.') ? ',' : '.').join('').replace(decimal, '.').replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');

        return /^\d+(\.\d+)?$/.test(digits) ? ((match[1] === '-') ? '-' : '') + digits : null;
    }

    // A machine number shown with the site's decimal mark and no grouping,
    // so it reads back as the same number (Turkish 1.234 shown as 1,234).
    function siteShown(value) {
        var text = String(value);

        return ((siteDecimal() === ',') && /^-?\d+\.\d+$/.test(text)) ? text.replace('.', ',') : text;
    }

    // A value a field is compared with, kept as the record keeps it and as
    // the scheduled form sends it (saValueInput() in workspace.js): an amount
    // shown as a decimal and kept in minor units (changeInput()), yes or no
    // as '1' or '0', a day as YYYY-MM-DD, a moment as YYYY-MM-DD HH:MM:00, a
    // decimal typed the site's way kept as a machine number (siteNumber()),
    // anything else as typed: a value of the run's number stays as typed,
    // read the site's way by ws_flow_typed_number(). Always text: the store
    // would keep a true or false as '' (ws_flow_text()).
    function conditionValue(meta, value, onChange) {
        var kind = meta ? meta.kind : '';
        var input;

        if (kind === 'money') {
            return changeInput(meta, value, function (minor) {
                onChange(String(minor));
            });
        }

        if (kind === 'bool') {
            input = K.select([['1', t('fl_change_yes')], ['0', t('fl_change_no')]], (String(value) === '1') ? '1' : '0');
            input.addEventListener('change', function () {
                onChange(input.value);
            });

            return input;
        }

        if ((kind === 'date') || (kind === 'datetime')) {
            return dateInput((kind === 'date') ? 'date' : 'datetime-local', (kind === 'date') ? value : String(value || '').replace(' ', 'T').slice(0, 16), function (typed) {
                onChange(((kind === 'date') || (typed === '')) ? typed : typed.replace('T', ' ').slice(0, 16) + ':00');
            });
        }

        input = textInput(value, 500, function (typed) {
            if (kind === 'decimal') {
                typed = (siteNumber(typed) === null) ? typed : siteNumber(typed);
            }

            onChange(typed);
        });

        if (kind === 'decimal') {
            input.value = siteShown(value || '');
        }

        return input;
    }

    // A record changed: its kind, update or delete, its number, and for an
    // update the fields with their new values. Somebody who may not change
    // the flow reads the kind, the action and the names of the fields only
    // (ws_flow_graph_present()).
    function changeFields(box, node) {
        var config = node.config;
        var kinds = stepLists().changes;
        var options = [['', t('fl_change_pick')]];

        // A kind no box can change is named only where the box holds it
        // (ws_flow_change_offers()).
        Object.keys(kinds).forEach(function (key) {
            if ((kinds[key].offered !== false) || (config.record === key)) {
                options.push([key, kinds[key].label]);
            }
        });

        if (config.record && !kinds[config.record]) {
            options.push([config.record, config.record]);
        }

        var kind = K.select(options, config.record || '');
        var info = kinds[config.record] || null;
        var actions = (info ? info.actions : ['update', 'delete']).map(function (action) {
            return [action, t((action === 'delete') ? 'fl_change_delete' : 'fl_change_update')];
        });
        var action = K.select(actions, config.action || 'update');

        config.fields = (config.fields && !Array.isArray(config.fields)) ? config.fields : {};
        kind.addEventListener('change', function () {
            config.record = kind.value;
            config.fields = {};
            config.action = 'update';
            refreshNode(node);
            drawSettings();
        });
        action.addEventListener('change', function () {
            config.action = action.value;

            if (config.action === 'delete') {
                config.fields = {};
            }

            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_change_kind'), kind));
        box.appendChild(field(t('fl_change_action'), action));

        // The record by its number or by one value of the run, such as the
        // order that started it (ws_step_change_id_setting()).
        if (state.edit) {
            box.appendChild(valueField(node, t('fl_change_id'), (typeof config.id === 'string') ? config.id : (config.id ? String(config.id) : ''), 200, function (value) {
                config.id = /^\s*[0-9]{1,10}\s*$/.test(value) ? parseInt(value, 10) : value;
                refreshNode(node);
            }, false, t('fl_change_id_help')));
        } else {
            box.appendChild(el('p', 'pg-field-help mt-0', t('fl_change_hidden')));
        }

        if (config.action !== 'delete') {
            changeValues(box, node, info);
        }

        changeAskFields(box, node);
    }

    // Whether a change box completes a submission, which writes to people.
    function changeFinishes(config) {
        return (config.record === 'form') && (config.action !== 'delete') && !!config.fields && [true, 1, '1', 'true', 'yes'].indexOf(config.fields.complete) !== -1;
    }

    // A role-3 member's own flow proposes its change on an approval request
    // to its owner (ws_step_change_ask()), and so does anybody's that
    // completes a submission: the channel it asks in and the hours it stays
    // open (channel_id, closes_in, as an approval box's).
    function changeAskFields(box, node) {
        var finishes = changeFinishes(node.config);

        if (!memberOwn() && !finishes) {
            return;
        }

        channelField(box, node, t('fl_approval_channel'), t('fl_post_pick'));
        box.appendChild(el('p', 'pg-field-help mt-0', t(finishes ? 'fl_change_form_help' : 'fl_change_ask_help')));
        closesField(box, node);
    }

    // The fields of an update, one row each, and a list to add another from.
    function changeValues(box, node, info) {
        var config = node.config;
        var fields = info ? info.fields : {};
        var list = el('div', 'wsf-change-fields');

        Object.keys(config.fields).forEach(function (name) {
            var meta = fields[name] || { kind: 'text', label: name, values: [], labels: {} };
            var input = changeInput(meta, config.fields[name], function (value) {
                var finished = changeFinishes(config);

                config.fields[name] = value;
                refreshNode(node);

                if (changeFinishes(config) !== finished) {
                    drawSettings();
                }
            });
            var row = field(meta.label, input);

            currencyBeside(input, shopMoney(meta));

            if (state.edit) {
                var remove = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_change_remove'), 'bi-x');

                remove.addEventListener('click', function () {
                    delete config.fields[name];
                    refreshNode(node);
                    drawSettings();
                });
                row.appendChild(remove);
            }

            list.appendChild(row);
        });

        box.appendChild(list);

        var left = Object.keys(fields).filter(function (name) {
            return !(name in config.fields) && (fields[name].kind !== 'answers');
        });

        if (!state.edit || !left.length) {
            return;
        }

        var add = K.select([['', t('fl_change_add')]].concat(left.map(function (name) { return [name, fields[name].label]; })), '');

        add.addEventListener('change', function () {
            var meta = fields[add.value];

            if (!meta) {
                return;
            }

            config.fields[add.value] = (meta.kind === 'bool') ? false : ((meta.kind === 'enum') ? (meta.values[0] || '') : '');
            refreshNode(node);
            drawSettings();
        });
        box.appendChild(field(t('fl_change_fields'), add, t('fl_change_fields_help')));
    }

    // One field's new value as the change catalogue takes it: a choice, yes
    // or no, an amount in minor units shown as a decimal, or text.
    function changeInput(meta, value, onChange) {
        var input;

        if (meta.kind === 'enum') {
            var offered = (meta.values || []).map(function (item) {
                return [item, (meta.labels && meta.labels[item]) ? meta.labels[item] : item];
            });
            var kept = (value === null || value === undefined) ? '' : String(value);

            // A value that is none of the choices is said as it is, nothing
            // chosen among them: the browser would show the first choice.
            if ((meta.values || []).map(String).indexOf(kept) === -1) {
                offered.unshift([kept, (kept === '') ? t('fl_cond_value_pick') : kept]);
            }

            input = K.select(offered, kept);
            input.addEventListener('change', function () { onChange(input.value); });
        } else if (meta.kind === 'bool') {
            input = K.select([['1', t('fl_change_yes')], ['0', t('fl_change_no')]], (value === true || value === 1 || value === '1') ? '1' : '0');
            input.addEventListener('change', function () { onChange(input.value === '1'); });
        } else if (meta.kind === 'answers') {
            input = el('input', 'pg-input pg-input-sm');
            input.type = 'text';
            input.value = t('fl_change_answers');
            input.disabled = true;
        } else if ((meta.kind === 'money') && meta.thousandths) {
            input = dinarInput(value, onChange, meta.thousandths);
        } else if (meta.kind === 'money') {
            input = el('input', 'pg-input pg-input-sm');
            input.type = 'number';
            input.step = '0.01';
            input.min = '0';
            input.value = (value === '' || value === null || value === undefined) ? '' : (parseInt(value, 10) / 100).toFixed(2);
            input.addEventListener('input', function () {
                onChange((input.value === '') ? '' : Math.round(parseFloat(input.value) * 100));
            });
        } else {
            input = textInput((value === null || value === undefined) ? '' : String(value), (meta.kind === 'long') ? 20000 : 4000, onChange, meta.kind === 'long');
        }

        return input;
    }

    // An amount in a currency counted in thousandths: a text box, as a number
    // box drops the site's decimal comma. "1.250" is kept as 125; a third
    // decimal other than 0 is kept as it was typed, marked in the box with the
    // sentence that tells the limit, and refused by name when the flow is
    // published (ws_flow_condition_money_problems(), ws_change_value()).
    function dinarInput(value, onChange, thousandths) {
        var kept = (value === null || value === undefined) ? '' : String(value);
        var input = el('input', 'pg-input pg-input-sm');
        var note = el('div', 'pg-field-help pg-field-error', thousandths.note);

        note.setAttribute('role', 'alert');

        function mark() {
            var number = siteNumber(input.value);
            var refused = (input.value.trim() !== '') && ((number === null) || /\.\d{3,}$/.test(number));

            input.classList.toggle('is-invalid', refused);
            input.setAttribute('aria-invalid', refused ? 'true' : 'false');

            if (!refused && note.parentNode) {
                note.parentNode.removeChild(note);
            } else if (refused && input.parentNode && !note.parentNode) {
                // Under the currency beside the box too (currencyBeside()).
                var shown = input.closest('.input-group') || input;

                shown.parentNode.insertBefore(note, shown.nextSibling);
            }

            return refused;
        }

        input.type = 'text';
        input.inputMode = 'decimal';
        input.autocomplete = 'off';
        input.value = /^\d+$/.test(kept) ? siteShown((parseInt(kept, 10) / 100).toFixed(3)) : kept;
        input.addEventListener('input', function () {
            var number = siteNumber(input.value);

            // Letters keep nothing, as in the box of any other currency.
            onChange((number === null) ? '' : (mark() ? input.value.trim() : Math.round(Number(number) * 100)));
            mark();
        });
        mark();

        return input;
    }

    // The team as ticks, with a filter once it is long, drawn into wrap: the
    // ids go into the box's settings under key (assignees by default), at
    // most max of them.
    function peopleList(node, wrap, key, max, label, saved, only) {
        var config = node.config;
        var list = el('div', 'wsf-people-list');

        key = key || 'assignees';
        max = max || 20;

        var chosen = config[key] || [];
        // only: the ids offered, null for everybody. Somebody chosen already
        // stays in the list, to be taken off.
        var team = (BOOT.people || []).filter(function (member) {
            return !only || (only.indexOf(member.id) !== -1) || (chosen.indexOf(member.id) !== -1);
        });

        list.setAttribute('role', 'group');
        list.setAttribute('aria-label', label || t('fl_assign_people'));

        if (team.length > 8) {
            var filter = el('input', 'pg-input pg-input-sm mb-1');

            filter.type = 'search';
            filter.placeholder = t('fl_people_filter');
            filter.setAttribute('aria-label', t('fl_people_filter'));
            filter.disabled = !state.edit;
            filter.addEventListener('input', function () {
                var query = K.foldText(filter.value.trim());

                Array.prototype.forEach.call(list.children, function (row) {
                    row.classList.toggle('d-none', query !== '' && K.foldText(row.textContent).indexOf(query) === -1);
                });
            });
            wrap.appendChild(filter);
        }

        team.forEach(function (member) {
            var row = el('label', 'wsf-person');
            var check = el('input', 'check m-0');

            check.type = 'checkbox';
            check.checked = chosen.indexOf(member.id) !== -1;
            check.disabled = !state.edit;
            check.addEventListener('change', function () {
                var ids = (config[key] || []).filter(function (id) { return id !== member.id; });

                if (check.checked) {
                    ids.push(member.id);
                }

                config[key] = ids.slice(0, max);

                // Ticking the box's own people drops its rule; its fallback
                // people belong to the rule and keep it.
                if ((node.kind === 'task') && (key === 'assignees')) {
                    config.assign = '';
                }
                (saved || refreshNode)(node);
            });
            row.appendChild(check);

            if (member.avatar) {
                row.appendChild(K.avatar(member, 'var(--ws-avatar-xs)'));
            }

            row.appendChild(document.createTextNode(member.name));

            if (only && (only.indexOf(member.id) === -1)) {
                row.appendChild(el('span', 'small fg-secondary', '(' + t('fl_approval_who_out') + ')'));
            }

            list.appendChild(row);
        });

        if (only && !team.length) {
            wrap.appendChild(el('p', 'small fg-secondary mb-0', t('fl_approval_who_none')));
        }

        wrap.appendChild(list);

        return wrap;
    }

    // The name of another box in a form, marked so that it follows a rename
    // (refreshNode()).
    function nameText(node, className) {
        var text = el('span', className || '', nameOf(node));

        text.setAttribute('data-name-of', node.id);

        return text;
    }

    // A label built from another box's name, marked the same way.
    function nameLabel(control, key, node) {
        control.setAttribute('aria-label', t(key, nameOf(node)));
        control.setAttribute('data-label-of', node.id);
        control.setAttribute('data-label-key', key);
    }

    // The arrows of a box, and the way to add one without dragging.
    function connections(node) {
        var box = el('div', 'wsf-links mb-5');
        var into = state.graph.edges.filter(function (edge) { return edge.to === node.id && nodeById(edge.from); });

        if (kindOf(node).into) {
            var after = el('div', 'small fg-secondary mb-3', into.length ? '' : t('fl_after_none'));

            into.forEach(function (edge, index) {
                if (index) {
                    after.appendChild(document.createTextNode(', '));
                }

                after.appendChild(nameText(nodeById(edge.from)));
            });

            box.appendChild(el('div', 'pg-field-label', t('fl_after')));
            box.appendChild(after);
        }

        if (!kindOf(node).out.length) {
            return box;
        }

        box.appendChild(el('div', 'pg-field-label', t('fl_then')));

        var list = el('ul', 'list-unstyled mb-3');

        state.graph.edges.forEach(function (edge, index) {
            if ((edge.from !== node.id) || !nodeById(edge.to)) {
                return;
            }

            var row = el('li', 'wsf-link' + (leadsBack(edge) ? ' wsf-link-back' : ''));

            if (leadsBack(edge)) {
                row.appendChild(K.icon('bi-arrow-counterclockwise'));
                row.appendChild(el('span', 'wsf-link-name text-truncate', backLine(edge)));
            } else {
                row.appendChild(K.icon('bi-arrow-right'));
                row.appendChild(nameText(nodeById(edge.to), 'wsf-link-name text-truncate'));
            }

            var remove = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg');

            nameLabel(remove, 'fl_remove_arrow_to', nodeById(edge.to));
            remove.title = remove.getAttribute('aria-label');
            remove.addEventListener('click', function () {
                state.refocus = 'connect-' + node.id;
                removeSelected({ type: 'edge', id: index });
            });
            row.appendChild(remove);

            // The outcome goes on its own line under the name: its longest
            // choice then never squeezes the name out of a narrow panel.
            if (kindOf(node).out.length > 1) {
                row.appendChild(outcomeSelect(edge));
            }

            // Its count, where the List view sets it.
            if (leadsBack(edge)) {
                row.appendChild(backCountRow(edge, 'link-back-' + edge.from + '-' + edge.to));
            }

            list.appendChild(row);
        });

        if (!list.children.length) {
            list.appendChild(el('li', 'small fg-secondary', t('fl_then_none')));
        }

        box.appendChild(list);

        var targets = candidates(node);
        var group = el('div', 'input-group input-group-sm');
        var pick = K.select([['', t('fl_connect_pick')]].concat(targets.map(function (target) { return [target.id, nameOf(target)]; })), '');
        var add = K.lookButton('pg-button pg-button-quiet', t('fl_connect_add'), 'bi-plus-lg');

        pick.classList.add('wsf-connect');
        nameLabel(pick, 'fl_connect_title', node);
        pick.setAttribute('data-refocus', 'connect-' + node.id);
        add.disabled = !targets.length;
        add.addEventListener('click', function () {
            if (pick.value) {
                state.refocus = 'connect-' + node.id;
                connect(node, nodeById(pick.value));
            }
        });
        group.appendChild(pick);
        group.appendChild(add);
        box.appendChild(group);

        return box;
    }

    // The outcomes an arrow may leave a box on: its own, and always for a
    // box that is not a start (ws_flow_arrow_outcomes()).
    function arrowOutcomes(node) {
        var kind = kindOf(node);

        // A For each box never leaves on always: one arrow enters its loop,
        // one leaves it when the list cannot be read.
        return (kind.into && kind.out.length && (kind.loop !== 'start')) ? kind.out.concat(['always']) : kind.out;
    }

    function outcomeSelect(edge) {
        var from = nodeById(edge.from);
        var pick = K.select((from ? arrowOutcomes(from) : [edge.on]).map(function (on) { return [on, outcomeText(from, on)]; }), edge.on);

        pick.className = 'pg-input pg-input-sm wsf-link-on';
        pick.setAttribute('aria-label', onLabel(from));
        pick.setAttribute('data-refocus', 'on-' + edge.from + '-' + edge.to);
        pick.disabled = !state.edit;
        pick.addEventListener('change', function () {
            edge.on = pick.value;
            state.refocus = 'on-' + edge.from + '-' + edge.to;
            changed(true);
        });

        return pick;
    }

    // How the outcome picker of an arrow is called: a task is done or
    // cancelled, a step box done or failed.
    function onLabel(from) {
        return (from && (from.kind === 'task')) ? t('fl_on') : t('fl_on_box');
    }

    function edgeForm(index) {
        var edge = state.graph.edges[index];
        var box = el('div', 'wsf-form');

        if (leadsBack(edge)) {
            // A return arrow: what it runs again, and how many times at most.
            box.appendChild(el('p', 'small mb-3', t('fl_back_text', nameOf(nodeById(edge.from)), nameOf(nodeById(edge.to)))));
            box.appendChild(el('div', 'mb-5')).appendChild(backCountRow(edge, 'back-' + edge.from + '-' + edge.to));
        } else {
            box.appendChild(el('p', 'small mb-3', t('fl_arrow_text', nameOf(nodeById(edge.from)), nameOf(nodeById(edge.to)))));
        }

        if (nodeById(edge.from) && (kindOf(nodeById(edge.from)).out.length > 1)) {
            box.appendChild(field(onLabel(nodeById(edge.from)), outcomeSelect(edge)));
        }

        if (state.edit) {
            var remove = K.lookButton('pg-button pg-button-danger pg-button-sm', t('fl_remove_arrow'), 'bi-trash');
            remove.addEventListener('click', function () { removeSelected({ type: 'edge', id: index }); });
            box.appendChild(remove);
        }

        return box;
    }

    // A thread selected: what it brings where, and the way to remove it.
    function threadForm(thread) {
        var box = el('div', 'wsf-form');
        var text = t('fl_thread_line', nameOf(nodeById(thread.to)) + ' › ' + thread.fieldLabel, thread.label);

        box.appendChild(el('p', 'small mb-3', thread.from ? text : text + ' ' + t(thread.gone ? 'fl_values_gone' : 'fl_values_missing')));

        if (state.edit && !state.run) {
            var remove = K.lookButton('pg-button pg-button-danger pg-button-sm', t('fl_thread_remove'), 'bi-trash');

            remove.addEventListener('click', function () { removeSelected({ type: 'thread', id: threadKey(thread) }); });
            box.appendChild(remove);
        }

        return box;
    }

    // The menu items that remove threads: one names none, several each
    // name theirs (`name`).
    function threadRemovals(threads, name) {
        return threads.map(function (thread) {
            return {
                label: (threads.length > 1) ? t('fl_thread_remove_of', name(thread)) : t('fl_thread_remove'),
                icon: 'bi-x-lg',
                action: function () { removeSelected({ type: 'thread', id: threadKey(thread) }); }
            };
        });
    }

    // ── The outline ────────────────────────────────────────────────────

    // The heading under the kind, as the canvas card heads the box
    // (headingOf()): two untitled e-mail boxes read apart by their lines.
    function outlineTitle(node) {
        return headingOf(node) || '';
    }

    // The box whose settings the outline shows: the one selected.
    function outlineOpen() {
        return (state.selected && (state.selected.type === 'node')) ? state.selected.id : '';
    }

    function drawOutline() {
        K.clear(ui.outlineBox);

        if (!state.outline || !state.flow) {
            return;
        }

        // A run shown is read only: the bar over it says so, not this help.
        if (!state.run) {
            ui.outlineBox.appendChild(el('p', 'small fg-secondary', t('fl_outline_help')));
        }

        var list = el('ol', 'wsf-outline-list');
        var open = outlineOpen();

        (state.run ? runOrder() : orderedNodes()).forEach(function (node) {
            var item = el('li', 'wsf-outline-item ' + kindClasses(node.kind));
            var head = el('h3', 'wsf-outline-head');
            // Outside a run the heading opens the box's settings: only the
            // open box's form is drawn, a big flow has hundreds of controls.
            var label = state.run ? head : head.appendChild(el('button', 'wsf-outline-toggle'));
            // The box's card face: its tile, then the kind over the title.
            var tile = label.appendChild(el('span', 'pg-icon-tile wsf-node-tile'));
            var words = label.appendChild(el('span', 'wsf-outline-text'));

            item.setAttribute('data-node', node.id);
            tile.setAttribute('aria-hidden', 'true');
            tile.appendChild(K.flowIcon(node.kind));
            words.appendChild(el('span', 'wsf-outline-kind', t(kindOf(node).name)));
            words.appendChild(el('span', 'wsf-outline-title', outlineTitle(node)));

            if (!state.run) {
                label.type = 'button';
                label.setAttribute('aria-expanded', (node.id === open) ? 'true' : 'false');
                label.setAttribute('data-refocus', 'outline-open-' + node.id);
                label.appendChild(K.icon((node.id === open) ? 'bi-chevron-up' : 'bi-chevron-down', 'wsf-outline-chevron ms-auto'));
                label.addEventListener('click', function () {
                    state.refocus = 'outline-open-' + node.id;
                    select((node.id === outlineOpen()) ? null : { type: 'node', id: node.id });
                });
            }

            paintMark(item, head, node);
            item.appendChild(head);

            // The arrows that lead back from it, in words (the open box's
            // arrows with their count are in its form).
            state.graph.edges.forEach(function (edge) {
                if (leadsBack(edge) && (edge.from === node.id) && nodeById(edge.to) && (state.run || (node.id !== open))) {
                    var line = item.appendChild(el('p', 'small fg-secondary mb-1 wsf-outline-back'));

                    line.appendChild(K.icon('bi-arrow-counterclockwise'));
                    line.appendChild(document.createTextNode(' ' + backLine(edge)));
                }
            });

            // A run shown: how each box went, in words, in place of its
            // settings. The heading takes the focus when a control of the
            // box goes with a redraw (keepFocus()), as a canvas box does.
            if (state.run) {
                var step = stepOf(node.id);

                head.tabIndex = -1;
                head.setAttribute('data-refocus', 'outline-box-' + node.id);
                item.classList.add(kindOf(node).pure ? 'wsf-run-value' : ('wsf-run-' + ((step && STEP_STATES[step.status]) ? step.status : 'none')));
                item.appendChild(outlineRun(node, step));
            } else if (node.id === open) {
                item.appendChild(nodeForm(node));
            }
            list.appendChild(item);
        });

        if (!list.children.length) {
            list.appendChild(el('li', 'small fg-secondary', state.edit ? t('fl_empty_canvas') : ''));
        }

        ui.outlineBox.appendChild(list);
        // drawCanvas() marked the problem boxes before these entries were
        // drawn: an entry is outlined red as its card is.
        markProblems();
        drawReads(dataThreads());

        if (state.edit) {
            // On a phone one "Add a box" button opens the left panel as a
            // sheet in place of this row (ui.addBox).
            var adds = el('div', 'd-none md:d-flex flex-wrap gap-3 mb-5');

            adds.setAttribute('role', 'group');
            adds.setAttribute('aria-label', t('fl_palette'));
            paletteButtons('pg-button pg-button-quiet pg-button-sm').forEach(function (add) {
                adds.appendChild(add);
            });
            ui.outlineBox.appendChild(adds);
        }

        refocus();
    }

    // The open box's form drawn again in its place, the rest of the list as
    // it is: the scroll stays, a fold opened stays open, and the focus goes
    // to the control asked for (state.refocus), else back to the one it was
    // on, with its caret and the letters typed in it.
    function drawOutlineForm() {
        var id = state.run ? '' : outlineOpen();
        var node = id ? nodeById(id) : null;
        var old = node ? ui.outlineBox.querySelector('.wsf-outline-item[data-node="' + id + '"] > .wsf-form') : null;

        if (!old) {
            return;
        }

        var inside = old.contains(document.activeElement);
        var kept = (inside && !state.refocus) ? formFocus(old, document.activeElement) : null;
        var folds = formFolds(old);
        var form = nodeForm(node);
        var scrolls = [];

        for (var up = old.parentNode; up; up = up.parentNode) {
            if (up.scrollTop) {
                scrolls.push([up, up.scrollTop]);
            }
        }

        // The calendars of the old form's date fields go with it; the new
        // ones are drawn at once, for the focus to find them (the kit draws
        // a field that arrives after this turn).
        if (window.pgFields) {
            Array.prototype.forEach.call(old.querySelectorAll('.pg-field-native'), window.pgFields.destroy);
        }

        old.parentNode.replaceChild(form, old);

        if (window.pgFields) {
            window.pgFields.init(form);
        }

        Array.prototype.forEach.call(form.querySelectorAll('details'), function (fold) {
            fold.open = fold.open || !!folds[foldName(fold)];
        });
        scrolls.forEach(function (place) { place[0].scrollTop = place[1]; });

        // A control that went with the change leaves the focus to the box's
        // heading.
        if (inside && !(kept && formRefocus(form, kept))) {
            state.refocus = (state.refocus ? state.refocus + ' ' : '') + 'outline-open-' + id;
        }
    }

    function foldName(fold) {
        var name = fold.querySelector('summary span');

        return name ? name.textContent : '';
    }

    // The folds open in a form, by their names.
    function formFolds(form) {
        var open = {};

        Array.prototype.forEach.call(form.querySelectorAll('details'), function (fold) {
            open[foldName(fold)] = fold.open;
        });

        return open;
    }

    // What a control of a form is called, the same each time the form is
    // drawn: its data-refocus, else its type and its label.
    function controlName(control) {
        // A date's typed box points at its label (aria-labelledby).
        var by = document.getElementById(control.getAttribute('aria-labelledby') || '') || (control.labels && control.labels[0]);
        var label = control.getAttribute('aria-label') || (by ? by.textContent : '');

        return control.getAttribute('data-refocus') || [control.tagName, control.type || '', label || (control.tagName === 'BUTTON' ? control.textContent : '')].join('|');
    }

    function formControls(form, name) {
        return Array.prototype.filter.call(form.querySelectorAll('input, select, textarea, button, summary, a[href], [contenteditable="true"], [tabindex]'), function (control) {
            return controlName(control) === name;
        });
    }

    // The control of a form with the focus: its name and its place among
    // those of that name, and in a text field the letters and the caret.
    function formFocus(form, control) {
        var name = controlName(control);
        var typed = (control.tagName === 'TEXTAREA') || ((control.tagName === 'INPUT') && (['checkbox', 'radio', 'button', 'submit', 'file', 'range', 'color'].indexOf(control.type) === -1));
        var kept = { name: name, at: formControls(form, name).indexOf(control), typed: typed, value: typed ? control.value : '', start: null, end: null, top: control.scrollTop };

        // An e-mail or number field has no caret to read.
        if (typed) {
            try {
                kept.start = control.selectionStart;
                kept.end = control.selectionEnd;
            } catch (error) {
                kept.start = null;
            }
        }

        return kept;
    }

    // The focus given to the same control of the form drawn again, without
    // a scroll. False when it is gone or cannot take it.
    function formRefocus(form, kept) {
        var control = formControls(form, kept.name)[kept.at];

        if (!control || control.disabled) {
            return false;
        }

        if (kept.typed && (control.value !== kept.value)) {
            control.value = kept.value;
        }

        control.focus({ preventScroll: true });

        if (kept.typed && (kept.start !== null)) {
            control.setSelectionRange(kept.start, kept.end);
        }

        control.scrollTop = kept.top;

        return document.activeElement === control;
    }

    // ── Changing the graph ─────────────────────────────────────────────

    // The words of a box changed: its face, the outline's heading and the
    // other forms that name it (arrows into and out of it, "Connect to..."
    // lists and their labels) follow; nothing is drawn again (the field
    // being written in keeps its focus).
    function refreshNode(node) {
        var name = nameOf(node);

        // Where the row of an Add a row box keeps a submission's link.
        if (answerNote && (answerNote.id === node.id)) {
            answerNote.draw();
        }

        Array.prototype.forEach.call(ui.root.querySelectorAll('.pgc-node[data-node="' + node.id + '"]'), function (box) {
            fillBox(box, node);
        });

        // The values it reads may have changed, and its name is in the
        // outline's lines of the boxes it gives to: drawn again once the
        // typing pauses (settle()).
        state.settleThreads = true;

        Array.prototype.forEach.call(ui.outlineBox.querySelectorAll('[data-node="' + node.id + '"] > .wsf-outline-head .wsf-outline-title'), function (title) {
            title.textContent = outlineTitle(node);
        });

        Array.prototype.forEach.call(ui.root.querySelectorAll('[data-name-of="' + node.id + '"], .wsf-connect option[value="' + node.id + '"]'), function (text) {
            text.textContent = name;
        });

        Array.prototype.forEach.call(ui.root.querySelectorAll('[data-label-of="' + node.id + '"]'), function (control) {
            var label = t(control.getAttribute('data-label-key'), name);

            control.setAttribute('aria-label', label);

            if (control.title) {
                control.title = label;
            }
        });

        changed(false);
    }

    // Something changed: drawn again when boxes or arrows came or went, and
    // saved a moment after the last change. The canvas hidden behind the
    // outline is drawn when it is shown again (drawAll()). A change to the
    // graph is a step to undo; one neither structural nor its own step (a
    // box dropped) folds into a close one before it.
    function changed(structure, step) {
        if (state.form) {
            state.form.changed();
            return;
        }

        if (!state.edit) {
            return;
        }

        saver.changed();
        mapLater();

        // A change that folds (typing, an arrow-key move) is recorded once
        // the changes pause; one that is its own step first records what
        // came before it, then itself.
        if (!structure && !step) {
            state.settleHistory = !!state.history;
            window.clearTimeout(state.settleTimer);
            state.settleTimer = window.setTimeout(settle, SETTLE_DELAY);
        } else {
            settle();

            if (state.history) {
                historyRecord(state.history, JSON.stringify(state.graph), false, Date.now());
            }
        }

        if (structure) {
            // The first box placed, or the last one removed, takes the
            // template entry away or brings it back; a start box placed or
            // removed changes the first section's hint and which start boxes
            // may be added.
            if ((!!ui.palette.querySelector('.wsf-palette-template') !== templateOffered())
                || ((ui.paletteStart ? ui.paletteStart.getAttribute('aria-label') : '') !== stageStart())) {
                drawPalette();
            }

            if (!state.outline) {
                drawCanvas();
            }

            drawOutline();
            drawSettings(true);
            drawMarks();
        }

        drawState();
        saver.later();
    }

    // The changes paused (or something needs them settled now: a step of its
    // own, undo, a run or another flow shown): the undo step and the data
    // threads put off while typing are made, once.
    function settle() {
        window.clearTimeout(state.settleTimer);
        state.settleTimer = 0;

        if (state.settleHistory) {
            state.settleHistory = false;

            if (state.edit && state.history && state.flow && (state.history.flow === state.flow.id)) {
                historyRecord(state.history, JSON.stringify(state.graph), true, Date.now());
                drawState();
            }
        }

        if (state.settleThreads) {
            state.settleThreads = false;
            drawData();
            drawReads(dataThreads());
        }
    }

    // Undo (back) or redo may be pressed: the draft open for editing, no
    // run shown, no box on its way and a step to go to.
    function undoable(back) {
        var history = state.history;

        // A change waiting to be recorded (settle()) is a step back already
        // and leaves nothing to redo.
        return !!(state.edit && state.flow && !state.run && !canvas.dragging() && history && (history.flow === state.flow.id)
            && (back ? (history.past.length || state.settleHistory) : (history.future.length && !state.settleHistory)));
    }

    // The graph one step back or forward, saved as any change; a box
    // selected stays selected while it is there, an arrow (selected by its
    // place in the list) does not.
    function undo(back) {
        settle();

        if (!undoable(back)) {
            return;
        }

        var graph = graphOf(JSON.parse(historyStep(state.history, back)));
        var selected = state.selected;
        var pressed = (document.activeElement === ui.undo) || (document.activeElement === ui.redo);
        var onCanvas = !state.outline && ui.viewport.contains(document.activeElement);

        state.graph = graph;
        state.binding = null;
        state.selected = (selected && (selected.type === 'node') && nodeById(selected.id)) ? selected : null;

        changed(true);

        // The button that went grey gives the focus to the other one.
        if (pressed && document.activeElement && document.activeElement.disabled) {
            (back ? ui.redo : ui.undo).focus();
        }

        // Undone from the canvas by key: the canvas was drawn again, so the
        // box still selected takes the focus back, else the canvas does, and
        // its keys (arrows, Delete, C) keep working.
        if (onCanvas && !ui.viewport.contains(document.activeElement)) {
            var box = state.selected ? ui.viewport.querySelector('[data-refocus="box-' + state.selected.id + '"]') : null;

            (box || ui.viewport).focus({ preventScroll: true });
        }

        announce(t(back ? 'fl_undone' : 'fl_redone'));
    }

    // A free place near the middle of what is shown, below any box there.
    // With the canvas hidden (the outline), right of the last box instead,
    // so a flow built in the outline reads left to right on the canvas.
    function freePlace() {
        var rect = ui.viewport.getBoundingClientRect();
        var x = coord((rect.width / 2 - state.view.x) / state.view.k - BOX_W / 2);
        var y = coord((rect.height / 3 - state.view.y) / state.view.k - BOX_H / 2);

        if (!rect.width && state.graph.nodes.length) {
            var last = state.graph.nodes.reduce(function (a, b) { return (b.x > a.x) ? b : a; });

            x = coord(last.x + BOX_W + GRID * 5);
            y = last.y;
        }

        var taken = function () {
            return state.graph.nodes.some(function (node) {
                return (Math.abs(node.x - x) < GRID * 4) && (Math.abs(node.y - y) < GRID * 3);
            });
        };

        // Down by whole grid steps: a box's height is no multiple of it.
        for (var tries = 0; taken() && (tries < 60); tries++) {
            y += Math.ceil(BOX_H / GRID) * GRID + GRID * 2;
        }

        return { x: x, y: y };
    }

    // The settings a new box of this kind starts with; a table, a server or
    // an agent is taken when there is only one to take.
    // The channel a new message, check-in or approval box starts at: the
    // flow's home when it is a channel the person may post in (one of
    // theirs, not archived, as channelPick() offers), else none.
    function homeChannelId() {
        var home = (state.flow && state.flow.channel_id) || 0;

        return (BOOT.channels || []).some(function (channel) {
            return home && (channel.id === home) && ((channel.kind === 'public') || (channel.kind === 'private')) && !channel.archived;
        }) ? home : 0;
    }

    function newConfig(kind) {
        var config = {};

        if (kind === 'task') {
            config = { title: '', description: '', assignees: [], assign: 'creator', due_in: '', priority: 'normal', timeout: '', stage_id: 0, labels: [] };
        } else if (kind === 'manual') {
            config = { subject: '' };
        } else if (kind === 'post') {
            config = { channel_id: homeChannelId(), body: '' };
        } else if (kind === 'email') {
            config = { to: '', subject: '', body: '', page_id: 0, recipient: 'typed', purpose: 'info', group_id: 0, records: '', from_name: '', from_email: '', reply_to: '', bcc: '' };
        } else if (kind === 'sms') {
            config = { to: '', recipient: 'typed', purpose: 'info', text: '' };
        } else if (kind === 'whatsapp') {
            config = { to: '', recipient: 'typed', template: '', fallback: 0, fallback_to: '', fallback_subject: '', fallback_body: '' };
        } else if (kind === 'notify') {
            config = { user_ids: [], text: '' };
        } else if (kind === 'task_open') {
            config = { title: '', description: '', assignees: [], channel_id: 0, due_in: '', priority: 'normal', stage_id: 0, labels: [] };
        } else if (kind === 'webhook') {
            config = { url: '', format: 'generic', text: '' };
        } else if (kind === 'web_check') {
            config = { url: '', mode: 'status', redirect: false, contains: '', max_ms: 0, days: 14 };
        } else if (kind === 'task_digest') {
            config = { mode: 'mine', channel_id: 0, user_ids: [], only: 'open', subject: '', intro: '', missed: false, ai: false };
        } else if (kind === 'report') {
            config = { title: '', metrics: [], channel_id: 0, to: '' };
        } else if (kind === 'checkin') {
            config = { channel_id: homeChannelId(), question: '' };
        } else if (kind === 'start_action') {
            config = { target_id: 0, delay: 0 };
        } else if (kind === 'change') {
            config = memberOwn() ? { record: '', action: 'update', id: 0, fields: {}, channel_id: 0, closes_in: '' } : { record: '', action: 'update', id: 0, fields: {} };
        } else if (kind === 'constants') {
            config = { rows: [{ key: '', type: 'text', value: '' }] };
        } else if (kind === 'value') {
            config = { rule: 'join', a: '', b: '', op: 'eq', places: 0, format: 'Y-m-d' };
        } else if (kind === 'lead') {
            config = { private: false, user_ids: [] };
        } else if (kind === 'mcp') {
            // The one server there is is taken; of several, none yet.
            var servers = stepLists().mcp;

            config = { server_id: (servers.length === 1) ? servers[0].id : 0, tool: '', arguments: '', channel_id: 0, closes_in: '' };
        } else if (kind === 'condition') {
            config = { rule: { type: 'workday' } };
        } else if (kind === 'delay') {
            config = { amount: 1, unit: 'hours' };
        } else if (kind === 'start_flow') {
            config = { flow_id: 0 };
        } else if (kind === 'for_each') {
            config = { list: '', path: '', fields: [], mode: 'list', count: '' };
        } else if (kind === 'for_each_end') {
            // The loop that has no End box yet, when there is one such.
            var loops = flowLoops();
            var open = Object.keys(loops).filter(function (id) { return !loops[id].end; });

            config = { for_each: (open.length === 1) ? open[0] : '', collect: '' };
        } else if (kind === 'approval') {
            config = { channel_id: homeChannelId(), title: '', text: '', approvers: [], rule: 'any', closes_in: '' };
        } else if (kind === 'schedule') {
            config = { date: localDay(new Date()), time: '09:00', repeat: 'none', every: 1, days: [], until: '' };
        } else if (kind === 'event') {
            config = { event: '', page_id: 0, status: '', channel_id: 0 };
        } else if ((kind === 'join') || (kind === 'mention')) {
            config = { channel_id: 0 };
        } else if (kind === 'no_order') {
            config = { days: 30 };
        } else if (kind === 'web') {
            config = { fields: [] };
        } else if (kind === 'row') {
            // The one table there is is taken; of several, none yet.
            var tables = stepLists().tables;

            config = { table_id: (tables.length === 1) ? tables[0].id : 0, what: 'created', column_id: 0 };
        } else if ((kind === 'row_add') || (kind === 'row_set')) {
            var writable = rowWriteTables();

            config = { table_id: (writable.length === 1) ? writable[0].id : 0, cells: '' };

            // A change names its row by its number in the table, left for
            // the person to choose: a write never falls on row 1 unasked.
            if (kind === 'row_set') {
                config.by = 'position';
                config.row = '';
            }
        } else if (kind === 'row_get') {
            var readable = stepLists().tables;

            // A read starts on the first row, a whole box at once.
            config = { table_id: (readable.length === 1) ? readable[0].id : 0, by: 'position', row: '1' };
        } else if (kind === 'rows_get') {
            var listed = stepLists().tables;

            // Every row of the one table there is, a whole box at once.
            config = { table_id: (listed.length === 1) ? listed[0].id : 0, match: 'all', where: '', sort: 0, dir: 'asc', limit: stepLists().where.limit || 50 };
        } else if (kind === 'record_get') {
            config = { record: '', id: '', page_id: 0 };
        } else if (kind === 'records_find') {
            config = { record: '', page_id: 0, match: 'all', where: '', dir: 'desc', limit: stepLists().where.limit || 50, sum: '' };
        } else if (kind === 'list_records') {
            var pages = recordsPages();

            // The one list page there is.
            config = { page_id: (pages.length === 1) ? pages[0].id : 0, only_new: 0 };
        } else if (kind === 'contact_group') {
            var groups = stepLists().groups;

            // The one group there is, and the contact of the run's record.
            config = { group_id: (groups.length === 1) ? groups[0].id : 0, way: 'add', contact: '' };
        } else if (kind === 'ai') {
            config = { mode: 'write', prompt: '', text: '', classes: [], closes_in: 24 };
        } else if (kind === 'write_post') {
            var homes = stepLists().posts;

            // The one place there is; a draft until a person switches it on.
            config = { home: (homes.length === 1) ? homes[0].id : 0, prompt: '', publish: false, closes_in: 24 };
        } else if (kind === 'set_variable') {
            // The flow's only variable, if it has one, set.
            var declared = flowVariables();

            config = { name: (declared.length === 1) ? declared[0].name : '', op: 'set', value: '' };
        } else if (kind === 'split') {
            // Two arms, half the runs each.
            config = { arms: [{ name: 'A', share: 50 }, { name: 'B', share: 50 }] };
        } else if (kind === 'agent') {
            var agents = stepLists().agents;
            var only = (agents.length === 1) ? agents[0] : null;

            config = { agent_id: only ? only.id : 0, channel_id: (only && (only.channel_ids.length === 1)) ? only.channel_ids[0] : 0, prompt: '', closes_in: 24 };
        } else if (kind === 'assist') {
            var helpers = assistLists().assistants;

            // As ws_step_assist_normalize() keeps an empty box; the report
            // goes to the flow's channel at first.
            helpers = helpers.filter(function (item) { return !item.off; });
            config = { assistant: (helpers.length === 1) ? helpers[0].key : '', mode: 'single', instruction: '', memory: { kind: assistLists().general ? 'general' : 'none', ids: [], tag: '' },
                channel_id: homeChannelId(), source: '', filters: [], resume: true, per_run: 20, skip_same: true, closes_in: 24 };
        }

        return config;
    }

    // ── Adding where a box goes (board B1) ─────────────────────────────

    // The kinds offered first after a box of this kind ('' for none): the
    // table's row of a message, of a Wait or else the other one, its first
    // three kinds among those offered.
    function oftenNext(before, offered) {
        var row = (before === 'delay') ? OFTEN_NEXT.delay : ((KINDS[before] && (KINDS[before].group === 'message')) ? OFTEN_NEXT.message : OFTEN_NEXT.other);

        return row.filter(function (kind) { return offered.indexOf(kind) !== -1; }).slice(0, 3);
    }

    // The first outcome of a box that leads on and has no arrow, '' when
    // each has one: outs its outcomes in order (kindOf().out).
    function freeOutcome(outs, id, edges) {
        return (outs || []).filter(function (on) {
            return (SIDE_OUTCOMES.indexOf(on) === -1) && !edges.some(function (edge) { return (edge.from === id) && (edge.on === on) && !leadsBack(edge); });
        })[0] || '';
    }

    // The kinds the add list offers at a place: a box an arrow may lead
    // into; on an arrow, one that also leads on, so the arrow goes on past
    // it. items are the palette's ([kind, name]).
    function addKinds(items, onArrow) {
        return items.filter(function (item) {
            var kind = KINDS[item[0]];

            return kind && kind.into && (!onArrow || (kind.out.length > 0));
        });
    }

    // The ids an arrow leads to from a box, that box among them, never
    // through stop (the box the new one comes after).
    function downstream(edges, id, stop) {
        var seen = {};
        var queue = [id];

        seen[id] = true;

        while (queue.length) {
            var at = queue.shift();

            edges.forEach(function (edge) {
                if ((edge.from === at) && (edge.to !== stop) && !seen[edge.to] && !leadsBack(edge)) {
                    seen[edge.to] = true;
                    queue.push(edge.to);
                }
            });
        }

        return Object.keys(seen);
    }

    // A box added on the arrow at index (pure): the arrow cut in two, its
    // first half into the new box on the arrow's outcome, the second from
    // the new box on out (its first outcome; none for a box that ends the
    // flow) to the arrow's end. When the gap between the two ends is under
    // INSERT_GAP, the arrow's end and every box after it move one column
    // right; with down (top to bottom), under INSERT_GAP_DOWN, one row
    // lower. Answers the new box's place, the arrows, how far each moved
    // box goes (by id) and along which axis ('x' or 'y'); null for no
    // such arrow.
    function insertOnEdge(nodes, edges, index, id, out, down) {
        var edge = edges[index];
        var find = function (key) { return nodes.filter(function (node) { return node.id === key; })[0] || null; };
        var from = (edge && !leadsBack(edge)) ? find(edge.from) : null;
        var to = edge ? find(edge.to) : null;

        // A box goes on an arrow that leads on, never on one that leads back.
        if (!from || !to) {
            return null;
        }

        var shift = down ? (((to.y - (from.y + BOX_H)) < INSERT_GAP_DOWN) ? LAYOUT_DOWN_STEP : 0)
            : (((to.x - (from.x + BOX_W)) < INSERT_GAP) ? LAYOUT_STEP_X : 0);
        var moved = {};

        if (shift) {
            downstream(edges, to.id, from.id).forEach(function (key) {
                moved[key] = shift;
            });
        }

        var cut = edges.map(function (item, at) {
            if (at !== index) {
                return item;
            }

            var first = {};

            Object.keys(item).forEach(function (key) { first[key] = item[key]; });
            first.to = id;

            return first;
        });

        if (out) {
            cut.push({ from: id, to: to.id, on: out });
        }

        if (down) {
            return {
                x: Math.round(((from.x + to.x) / 2) / GRID) * GRID,
                y: Math.round(((from.y + BOX_H + to.y + shift) / 2 - BOX_H / 2) / GRID) * GRID,
                edges: cut,
                moved: moved,
                axis: 'y'
            };
        }

        return {
            x: Math.round(((from.x + BOX_W + to.x + shift) / 2 - BOX_W / 2) / GRID) * GRID,
            y: Math.round(((from.y + to.y) / 2) / GRID) * GRID,
            edges: cut,
            moved: moved,
            axis: 'x'
        };
    }

    // Where a box added after another goes: one column right of it, a row
    // lower for each box standing there; with down (top to bottom), one
    // row under it, a column further right for each box standing there.
    function placeAfter(nodes, from, down) {
        var x = from.x + (down ? 0 : LAYOUT_STEP_X);
        var y = from.y + (down ? LAYOUT_DOWN_STEP : 0);
        var taken = function () {
            return nodes.some(function (node) {
                return (node !== from) && (Math.abs(node.x - x) < BOX_W) && (Math.abs(node.y - y) < BOX_H);
            });
        };

        for (var tries = 0; taken() && (tries < 60); tries++) {
            if (down) {
                x += LAYOUT_STEP_X;
            } else {
                y += LAYOUT_STEP_Y;
            }
        }

        return { x: x, y: y };
    }

    // May a box be added at a place on this canvas? The draft edited, not
    // a run shown nor a drawing embedded elsewhere.
    function addable() {
        return !!(state.edit && state.flow && !state.run && !state.embed && state.graph);
    }

    // Whether the flow's boxes go top to bottom (the graph's layout key).
    function laidDown() {
        return !!(state.graph && (state.graph.layout === 'down'));
    }

    // The middle of a box's "+": 12 px beside its right edge, or under its
    // foot top to bottom (past the data row's half under it).
    function plusSpot(node) {
        return laidDown() ? { x: node.x + BOX_W / 2, y: node.y + BOX_H + DATA_ROW.half + 16 } : { x: node.x + BOX_W + 22, y: node.y + BOX_H / 2 };
    }

    // The "+" after each box with an outcome that leads on and has no
    // arrow, dashed, beside its right edge (under its foot, top to
    // bottom); drawn again with the arrows.
    // The arrow's "+" goes back to the arrow chosen, or away.
    function drawPluses() {
        K.clear(ui.outPluses);

        if (!addable()) {
            ui.edgePlus.classList.add('d-none');
            return;
        }

        state.graph.nodes.forEach(function (node) {
            var on = freeOutcome(kindOf(node).out, node.id, state.graph.edges);

            if (!on) {
                return;
            }

            var plus = K.button('wsf-plus wsf-out-plus', '', 'bi-plus-lg', t('fl_add_after', nameOf(node)));

            plus.tabIndex = -1;
            plus.setAttribute('data-plus-node', node.id);
            plus.setAttribute('data-plus-on', on);
            var spot = plusSpot(node);

            plus.style.left = (spot.x - 10) + 'px';
            plus.style.top = (spot.y - 10) + 'px';
            plus.addEventListener('click', function () {
                openAdd({ from: node.id, on: on }, plusSpot(node));
            });
            ui.outPluses.appendChild(plus);
        });

        edgePlusAt(null);
    }

    // The arrow's "+" at the middle of the arrow at index; null: at the
    // arrow chosen, else hidden.
    function edgePlusAt(index) {
        var chosen = (state.selected && (state.selected.type === 'edge')) ? state.selected.id : null;
        var at = (index === null) ? chosen : index;
        var mid = (at === null) ? null : state.edgeMids[at];

        window.clearTimeout(ui.plusTimer);
        ui.edgePlus.classList.toggle('d-none', !mid || !addable());

        if (mid) {
            ui.edgePlus.setAttribute('data-edge-plus', String(at));
            ui.edgePlus.style.left = (mid.x - 10) + 'px';
            ui.edgePlus.style.top = (mid.y - 10) + 'px';
        }
    }

    // The pointer left an arrow or its "+": the "+" goes a moment later,
    // so it can be reached from the arrow.
    function edgePlusLater() {
        window.clearTimeout(ui.plusTimer);
        ui.plusTimer = window.setTimeout(function () { edgePlusAt(null); }, 400);
    }

    // The add list opened at a place: on the arrow at an index ({ edge }),
    // or after a box on an outcome ({ from, on }, with point where an
    // arrow's end was dropped). anchor is the canvas point it opens under.
    function openAdd(at, anchor) {
        if (!addable() || !at || !anchor) {
            return;
        }

        if (state.paletteOver) {
            foldPalette(false, false);
        }

        state.addAt = at;
        state.addQuery = '';
        state.addGroup = '';
        drawAdd();
        ui.addPop.classList.remove('d-none');

        // Under the place, kept inside the canvas; above it when there is
        // no room below.
        var main = ui.main.getBoundingClientRect();
        var view = ui.viewport.getBoundingClientRect();
        var x = view.left - main.left + anchor.x * state.view.k + state.view.x;
        var y = view.top - main.top + anchor.y * state.view.k + state.view.y;
        var width = ui.addPop.offsetWidth || 280;
        var height = ui.addPop.offsetHeight || 360;
        var top = (y + 16 + height > main.height - 8) ? Math.max(8, y - 16 - height) : y + 16;

        ui.addPop.style.left = Math.max(8, Math.min(x - width / 2, main.width - width - 8)) + 'px';
        ui.addPop.style.top = top + 'px';

        var search = ui.addPop.querySelector('.wsf-add-search');

        if (search) {
            search.focus({ preventScroll: true });
        }
    }

    // The add list closed; back puts the focus on the canvas, on the box
    // or arrow it opened at.
    function closeAdd(back) {
        if (!state.addAt) {
            return;
        }

        var at = state.addAt;

        state.addAt = null;
        ui.addPop.classList.add('d-none');
        K.clear(ui.addPop);

        if (back) {
            var box = at.from ? ui.viewport.querySelector('[data-refocus="box-' + at.from + '"]') : null;

            (box || ui.viewport).focus({ preventScroll: true });
        }
    }

    // The add list: the search ("/" reaches it), the rows, the hint that
    // an arrow's end dropped on the canvas opens it too.
    function drawAdd() {
        K.clear(ui.addPop);

        var find = el('div', 'wsf-add-find');
        var search = el('input', 'pg-input pg-input-sm wsf-add-search');
        var key = el('kbd', 'wsf-add-key', '/');

        search.type = 'search';
        search.value = state.addQuery;
        search.placeholder = t('fl_palette_search');
        search.setAttribute('aria-label', t('fl_palette_search'));
        search.setAttribute('aria-controls', 'wsf-add-list');
        search.addEventListener('input', function () {
            state.addQuery = search.value;
            drawAddList();
        });
        key.setAttribute('aria-hidden', 'true');
        find.appendChild(search);
        find.appendChild(key);
        ui.addPop.appendChild(find);
        ui.addList = el('div', 'wsf-add-list');
        ui.addList.id = 'wsf-add-list';
        ui.addPop.appendChild(ui.addList);
        ui.addPop.appendChild(el('p', 'wsf-palette-tip pg-text-meta', t('fl_add_drop_tip')));
        drawAddList();
    }

    // The kinds offered here and the kind of the box before.
    function addOffer() {
        var at = state.addAt || {};
        var edge = (at.edge !== undefined) ? state.graph.edges[at.edge] : null;
        var before = nodeById(edge ? edge.from : (at.from || ''));

        return { items: addKinds(paletteItems(), !!edge), before: before ? before.kind : '' };
    }

    // Typed words: every box whose name holds them. Else "Often next",
    // then the groups as chips with their counts, the one pressed showing
    // its boxes under them.
    function drawAddList() {
        var offer = addOffer();
        var words = K.foldText(state.addQuery).split(/\s+/).filter(Boolean);

        K.clear(ui.addList);

        if (words.length) {
            var found = offer.items.filter(function (item) {
                var name = K.foldText(t(item[1]));

                return words.every(function (word) { return name.indexOf(word) !== -1; });
            });

            found.forEach(function (item) { ui.addList.appendChild(addRow(item)); });

            if (!found.length) {
                ui.addList.appendChild(el('p', 'pg-text-meta fg-secondary wsf-add-none', t('fl_palette_none')));
            }

            return;
        }

        var kinds = offer.items.map(function (item) { return item[0]; });
        var often = oftenNext(offer.before, kinds);

        if (often.length) {
            ui.addList.appendChild(el('h3', 'wsf-palette-stage-head', t('fl_add_often')));
            often.forEach(function (kind) {
                ui.addList.appendChild(addRow(offer.items[kinds.indexOf(kind)]));
            });
        }

        var chips = el('div', 'wsf-add-chips');
        var rows = el('div', 'wsf-palette-rows');

        ui.addList.appendChild(el('h3', 'wsf-palette-stage-head', t('fl_add_all')));
        chips.setAttribute('role', 'group');
        chips.setAttribute('aria-label', t('fl_add_all'));
        PALETTE_GROUPS.forEach(function (group) {
            var items = offer.items.filter(function (item) { return paletteGroupOf(item[0]) === group[0]; });

            if (!items.length) {
                return;
            }

            var on = state.addGroup === group[0];
            var chip = K.button('pg-button pg-button-quiet pg-button-sm wsf-add-chip', t(group[1]));

            chip.appendChild(el('span', 'wsf-palette-count', String(items.length)));
            chip.setAttribute('aria-pressed', on ? 'true' : 'false');
            chip.setAttribute('data-add-group', group[0]);
            chip.addEventListener('click', function () {
                state.addGroup = on ? '' : group[0];
                drawAddList();

                var again = ui.addList.querySelector('[data-add-group="' + group[0] + '"]');

                if (again) {
                    again.focus();
                }
            });
            chips.appendChild(chip);

            if (on) {
                items.forEach(function (item) { rows.appendChild(addRow(item)); });
            }
        });
        ui.addList.appendChild(chips);
        ui.addList.appendChild(rows);
    }

    // A row of the add list: the box's tile and name; a click or Enter adds it here.
    function addRow(item) {
        var row = el('button', 'wsf-palette-item wsf-add-item wsf-group-' + ((paletteGroupOf(item[0]) === 'end') ? 'logic' : KINDS[item[0]].group));
        var name = t(item[1]);

        row.type = 'button';
        row.title = name;
        row.setAttribute('data-add-kind', item[0]);
        row.appendChild(paletteTile(item[0]));
        row.appendChild(el('span', 'wsf-palette-name', name));
        row.addEventListener('click', function () { addHere(item[0]); });

        return row;
    }

    // The add list's keys: Esc closes it, Enter in the search adds the
    // first box listed, the up and down arrows go from row to row.
    function addKey(event) {
        var rows = Array.prototype.slice.call(ui.addPop.querySelectorAll('.wsf-add-item'));
        var search = ui.addPop.querySelector('.wsf-add-search');
        var at = rows.indexOf(document.activeElement);

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closeAdd(true);
        } else if ((event.key === 'Enter') && (event.target === search) && rows.length) {
            event.preventDefault();
            addHere(rows[0].getAttribute('data-add-kind'));
        } else if ((event.key === 'ArrowDown') && rows.length) {
            event.preventDefault();
            rows[Math.min(at + 1, rows.length - 1)].focus();
        } else if ((event.key === 'ArrowUp') && (at !== -1)) {
            event.preventDefault();
            (at ? rows[at - 1] : search).focus();
        }
    }

    // A box of this kind added where the list was opened, in one undo
    // step: on an arrow, the arrow cut in two and the boxes after it moved
    // when there is no room (insertOnEdge()); after a box, joined to it on
    // the outcome, at the dropped end or one column right.
    function addHere(kind) {
        var at = state.addAt;
        var limits = FL.limits || {};

        if (!addable() || !at || !KINDS[kind] || !memberKind(kind)) {
            return;
        }

        if (state.graph.nodes.length >= (limits.nodes || 100)) {
            K.toast(t('fl_too_many_boxes', limits.nodes || 100), 'warning');
            return;
        }

        var node = { id: freeId(kind, state.graph.nodes), kind: kind, label: '', x: 0, y: 0, config: newConfig(kind) };
        var out = kindOf(node).out[0] || '';

        if (at.edge !== undefined) {
            var plan = insertOnEdge(state.graph.nodes, state.graph.edges, at.edge, node.id, out, laidDown());

            if (!plan) {
                closeAdd(true);
                return;
            }

            state.graph.nodes.forEach(function (item) {
                if (plan.moved[item.id]) {
                    item[plan.axis] = coord(item[plan.axis] + plan.moved[item.id]);
                }
            });
            node.x = coord(plan.x);
            node.y = coord(plan.y);
            state.graph.edges = plan.edges;
        } else {
            var from = nodeById(at.from);

            if (!from || !kindOf(node).into) {
                closeAdd(true);
                return;
            }

            var spot = at.point || placeAfter(state.graph.nodes, from, laidDown());

            node.x = coord(spot.x);
            node.y = coord(spot.y);
            state.graph.edges.push({ from: from.id, to: node.id, on: at.on });
        }

        state.graph.nodes.push(node);
        closeAdd(false);
        state.selected = { type: 'node', id: node.id };
        changed(true);
        focusSelected();
        announce(t('fl_added', t(KINDS[kind].name)));
    }

    // An arrow drawn from a box's port and let go on the empty canvas
    // (dropped() of the core): the add list opens there, and the box
    // chosen is joined on the first outcome free, else the first.
    function arrowDropped(from, port, point) {
        var outs = kindOf(from).out;

        if (!outs.length) {
            return;
        }

        state.selected = { type: 'node', id: from.id };
        markSelected();
        openAdd({ from: from.id, on: port || freeOutcome(outs, from.id, state.graph.edges) || outs[0], point: { x: point.x, y: point.y - BOX_H / 2 } }, point);
    }

    // A on the canvas: the add list on the arrow chosen, or after the box
    // chosen on its first free outcome (else its first).
    function addAtSelected() {
        var selected = state.selected;

        if (!addable() || !selected) {
            return false;
        }

        if (selected.type === 'edge') {
            if (leadsBack(state.graph.edges[selected.id])) {
                return false;
            }

            openAdd({ edge: selected.id }, state.edgeMids[selected.id]);
            return true;
        }

        var node = (selected.type === 'node') ? nodeById(selected.id) : null;
        var outs = node ? kindOf(node).out : [];

        if (!outs.length) {
            return false;
        }

        openAdd({ from: node.id, on: freeOutcome(outs, node.id, state.graph.edges) || outs[0] }, plusSpot(node));

        return true;
    }

    // "/" on the canvas: the search of the add list when it is open, else
    // of the list of boxes beside the rail.
    function searchBoxes() {
        if (state.addAt) {
            ui.addPop.querySelector('.wsf-add-search').focus();
            return true;
        }

        if (!addable()) {
            return false;
        }

        foldPalette(true, true);

        return true;
    }

    function addItem(kind, at) {
        if (!state.edit || !state.flow || !memberKind(kind)) {
            return;
        }

        var limits = FL.limits || {};

        if (state.graph.nodes.length >= (limits.nodes || 100)) {
            K.toast(t('fl_too_many_boxes', limits.nodes || 100), 'warning');
            return;
        }

        var place = at || freePlace();
        var config = newConfig(kind);
        var node = { id: freeId(kind, state.graph.nodes), kind: kind, label: '', x: place.x, y: place.y, config: config };

        state.graph.nodes.push(node);
        state.selected = { type: 'node', id: node.id };
        state.refocus = state.outline ? 'title-' + node.id : '';
        changed(true);
        focusSelected();
        announce(t('fl_added', t(KINDS[kind].name)));

        // A box added from the list's card closes it.
        if (state.paletteOver) {
            foldPalette(false, false);
        }
    }

    // Whether an arrow may go from one box to another, as the store checks
    // it: not into itself, not into the start, not twice on one outcome.
    // on: the outcome the arrow leaves by (the "+" pulled, the core's
    // port), else the box's first.
    function canConnect(from, to, on) {
        var outcome = on || kindOf(from).out[0];

        return !!(from && to && outcome && (from.id !== to.id) && kindOf(to).into
            && !state.graph.edges.some(function (edge) { return edge.from === from.id && edge.to === to.id && edge.on === outcome; }));
    }

    function candidates(from) {
        return orderedNodes().filter(function (node) { return canConnect(from, node); });
    }

    function connect(from, to, on) {
        if (!canConnect(from, to, on)) {
            return false;
        }

        var edge = { from: from.id, to: to.id, on: on || kindOf(from).out[0] };

        // An arrow to a box before it leads back: it is chosen, its count
        // asked for on its form (required, none given yet).
        if (wouldLeadBack(state.graph.edges, from.id, to.id)) {
            edge.back = 0;
            state.graph.edges.push(edge);
            state.selected = { type: 'edge', id: state.graph.edges.length - 1 };
            state.refocus = 'back-' + from.id + '-' + to.id;
            changed(true);
            announce(t('fl_connected_back', nameOf(from), nameOf(to)));

            return true;
        }

        state.graph.edges.push(edge);
        changed(true);
        announce(t('fl_connected', nameOf(from), nameOf(to)));

        return true;
    }

    // "Connect to..." for the keyboard: the boxes an arrow may lead to.
    function askConnect(node) {
        if (!state.edit || !node || !kindOf(node).out.length) {
            return;
        }

        var targets = candidates(node);

        if (!targets.length) {
            K.toast(t('fl_connect_none'), 'secondary');
            return;
        }

        var pick = K.select(targets.map(function (target) { return [target.id, t(kindOf(target).name) + ': ' + nameOf(target)]; }), targets[0].id);

        pick.className = 'pg-input';
        pick.setAttribute('aria-label', t('fl_connect_title', nameOf(node)));

        var answer = K.ask(t('fl_connect_title', nameOf(node)), t('fl_connect_add'), false, pick).then(function (yes) {
            if (yes) {
                connect(node, nodeById(pick.value));
            }
        });

        // The dialog takes the focus once it is shown; the list then takes it
        // from the dialog, so the arrow keys choose at once.
        var dialog = document.getElementById('ws-ask');
        var closed = Promise.resolve();

        if (dialog) {
            pgUI.dialog.on(dialog, 'shown', function () {
                pick.focus();
            }, { once: true });

            closed = new Promise(function (resolve) {
                pgUI.dialog.on(dialog, 'hidden', resolve, { once: true });
            });
        }

        // The arrow redraws the box while the dialog holds the page inert,
        // and the dialog's close returns the focus to the box it replaced:
        // the redrawn box takes it once the dialog is gone.
        Promise.all([answer, closed]).then(function () {
            state.selected = { type: 'node', id: node.id };
            markSelected();
            focusSelected();
        });
    }

    function removeSelected(target) {
        var selected = target || state.selected;

        if (!state.edit || !selected) {
            return;
        }

        var selectedEdge = (state.selected && (state.selected.type === 'edge')) ? state.graph.edges[state.selected.id] : null;

        if (selected.type === 'node') {
            var node = nodeById(selected.id);

            if (!node) {
                return;
            }

            // In the outline the button that removed the box goes with it:
            // the next box's title takes the focus, or the buttons that add
            // one when no box is left.
            if (state.outline && !state.refocus) {
                var order = orderedNodes();
                var near = order[order.indexOf(node) + 1] || order[order.indexOf(node) - 1];

                state.refocus = (near ? 'title-' + near.id + ' ' : '') + 'outline-add-task';
            }

            // Its arrows go with it, and so do its threads: the fields of
            // the other boxes no longer read its values. One undo brings
            // them back together.
            var fields = dropValuesOf(node.id);

            state.graph.nodes = state.graph.nodes.filter(function (item) { return item !== node; });
            state.graph.edges = state.graph.edges.filter(function (edge) { return edge.from !== node.id && edge.to !== node.id; });
            announce(fields ? t((fields === 1) ? 'fl_removed_values_one' : 'fl_removed_values', nameOf(node), fields) : t('fl_removed', nameOf(node)));
        } else if (selected.type === 'edge') {
            state.graph.edges.splice(selected.id, 1);
            announce(t('fl_removed', t('fl_arrow')));
        } else if (selected.type === 'thread') {
            var thread = threadByKey(selected.id);

            if (!thread || !unbindThread(thread.to, thread.field, thread.token)) {
                return;
            }

            announce(t('fl_removed', threadName(thread)));
        }

        // The problems named the old places of the arrows; the next save
        // tells them again.
        state.problems = state.problems.filter(function (problem) { return (problem.edge === null) || (problem.edge === undefined); });

        if (!target || (state.selected && (state.selected.type === selected.type) && (state.selected.id === selected.id))) {
            state.selected = null;
        } else if (selectedEdge) {
            // An arrow is selected by its place in the list: the selection
            // follows the arrow it was, and goes when a removed box took it.
            var index = state.graph.edges.indexOf(selectedEdge);

            state.selected = (index === -1) ? null : { type: 'edge', id: index };
        }

        var keep = state.refocus;

        changed(true);

        // The control that removed it is gone: the canvas takes the focus.
        if (!keep && !state.outline) {
            ui.viewport.focus({ preventScroll: true });
        }
    }

    function moveSelected(dx, dy) {
        var selected = state.selected;
        var item = (selected && (selected.type === 'node')) ? nodeById(selected.id) : null;

        if (!item || !state.edit) {
            return;
        }

        item.x = coord(item.x + dx);
        item.y = coord(item.y + dy);
        place(ui.boxes.querySelector('[data-node="' + item.id + '"]'), item);
        drawEdges();
        reveal(selected);
        changed(false);
    }

    // ── Saving ─────────────────────────────────────────────────────────

    // The draft as saved, also while a run is shown over it.
    function payload() {
        // A role-3 member's own flow has no home: one kept from their staff
        // days goes with the first save rather than refusing it.
        var data = { flow_id: state.flow.id, draft_rev: state.flow.draft_rev, channel_id: memberOwn() ? 0 : (state.flow.channel_id || 0), graph: draftOf() };

        if (String(state.flow.name || '').trim() !== '') {
            data.name = state.flow.name;
        }

        return data;
    }

    // The draft's autosave (autosave() of the core): its state is kept on
    // state (dirty, changes, saving, saveError, conflict, leaveSent,
    // saveTimer), which the bar and the switches read.
    var saver = G.autosave({
        record: state,
        delay: SAVE_DELAY,
        keepaliveBytes: KEEPALIVE_BYTES,
        ready: function () {
            return drafting() && !!state.flow;
        },
        send: function (options) {
            var flow = state.flow;

            return K.api('ws_flow_save', payload(), options).then(function (data) {
                flow.draft_rev = data.draft_rev;
                flow.changed = true;

                if (state.flow === flow) {
                    state.problems = data.problems || [];
                    state.warnings = data.warnings || [];

                    // A run shown keeps the canvas; the draft's problems are
                    // drawn once it is closed.
                    if (!state.run) {
                        drawProblems();
                        markProblems();
                    }
                }
            });
        },
        size: function () {
            return bytes(JSON.stringify(payload()));
        },
        isConflict: function (error) {
            return error.field === 'changed_meanwhile';
        },
        conflict: function (message) {
            conflict(message);
        },
        failed: function () {
            return t('fl_unsaved');
        },
        drawn: function () {
            drawState();
        }
    });

    // options: { keepalive } for the save sent as the page is left.
    function save(options) {
        return saver.save(options);
    }

    // What is still unsaved, saved before another flow is opened.
    function flush() {
        return saver.flush();
    }

    // The page is hidden or being left (leaving): the last changes on a
    // keepalive request (leave() of the core).
    function saveOnLeave(leaving) {
        saver.leave(leaving);
    }

    function conflict(message) {
        state.conflict = message || t('fl_conflict');
        K.clear(ui.conflictBox);
        ui.conflictBox.appendChild(K.icon('bi-exclamation-triangle'));
        ui.conflictBox.appendChild(el('span', 'flex-grow-1', state.conflict));

        var reload = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_reload'), 'bi-arrow-clockwise');

        reload.addEventListener('click', function () {
            state.dirty = false;
            state.saveError = '';
            state.conflict = '';
            state.refocus = 'name';
            // The draft read again is the first step: undo never brings
            // back what was written over on the other screen.
            state.history = null;
            open(state.flow.id);
        });
        ui.conflictBox.appendChild(reload);
        ui.conflictBox.classList.remove('d-none');
        drawState();
    }

    // ── Publish, pause, delete ─────────────────────────────────────────

    function publish() {
        save().then(function () {
            if (state.problems.length || state.dirty || state.conflict) {
                drawState();
                return;
            }

            var n = (state.flow.version || 0) + 1;
            var known = webAddressAsked(startNode(), state.graph.nodes);

            K.ask(t('fl_publish_ask', n), t('fl_publish_do', n), false, known && known.words, known).then(function (yes) {
                if (yes) {
                    act('ws_flow_publish', ui.publish, t('fl_published', n), known ? yes : '');
                }
            });
        });
    }

    // What becomes of the web address after the flow was taken over, asked
    // once, before the flow goes live: the owner before knew it. null where
    // nothing is asked (start: the start box of what goes live, nodes: its
    // boxes, of which those that call an outside address the owner before
    // knew are counted).
    function webAddressAsked(start, nodes) {
        var outside = nodes.filter(outsideKnown).length;
        var words = el('div');

        if ((state.flow.web_known !== 'owed') || !start || (start.kind !== 'web')) {
            return null;
        }

        words.appendChild(el('p', 'mb-0', t('fl_web_known_ask')));

        if (outside) {
            words.appendChild(el('p', 'pg-field-help mb-0', t('fl_outside_known_ask', outside)));
        }

        return {
            words: words,
            answers: [
                { value: 'renew', label: t('fl_web_address_renew'), help: t('fl_web_known_renew'), fill: true },
                { value: 'keep', label: t('fl_web_known_keep'), help: t('fl_web_known_keep_help') }
            ]
        };
    }

    // Resume asks nothing of its own; the web address of an owner before is
    // asked about as Publish asks.
    function resumeFlow(control) {
        var nodes = (state.flow.graph && state.flow.graph.nodes) || [];
        var known = webAddressAsked(nodes.filter(function (node) { return node.kind === 'web'; })[0], nodes);

        if (!known) {
            act('ws_flow_resume', control, t('fl_resumed'));

            return;
        }

        K.ask(t('fl_resume_ask'), t('fl_resume'), false, known.words, known).then(function (yes) {
            if (yes) {
                act('ws_flow_resume', control, t('fl_resumed'), yes);
            }
        });
    }

    // Publish and Pause. What is still unsaved is saved first, so the
    // request acts on the draft the screen shows; changes that could not be
    // saved stop it. A change made while the request runs stays on the
    // screen and is saved as usual: the answer then brings only the flow's
    // new status and version, not its draft.
    // answer: what becomes of a web address the owner before knew
    // (webAddressAsked()), '' where nothing was asked.
    function act(action, control, done, answer) {
        var flow = state.flow;

        control.disabled = true;

        flush().then(function () {
            if ((state.flow !== flow) || state.dirty || state.saveError || state.conflict) {
                control.disabled = false;
                drawState();

                if (state.flow === flow) {
                    K.toast(state.saveError || state.conflict || t('fl_unsaved'), 'danger');
                }

                return null;
            }

            var mark = state.changes;

            return K.api(action, { flow_id: flow.id, draft_rev: flow.draft_rev, web_address: answer || '' }).then(function (data) {
                if (state.flow !== flow) {
                    listEntry(data.flow);
                } else if ((state.changes !== mark) || state.dirty || state.saving) {
                    flow.status = data.flow.status;
                    flow.version = data.flow.version;
                    flow.graph = data.flow.graph;
                    // How the live version starts decides Run or Run now.
                    flow.start = data.flow.start;
                    flow.run_now = data.flow.run_now;
                    flow.web_known = data.flow.web_known;
                    flow.outside_known = data.flow.outside_known;
                    // Its row's start words follow the live version.
                    flow.start_text = data.flow.start_text;
                    flow.changed = true;
                    listEntry(flow);
                    redrawBar();
                } else {
                    var view = { x: state.view.x, y: state.view.y, k: state.view.k };

                    show(data.flow);
                    state.view = view;
                    applyView();

                    // Publish's question may still be fading over the page.
                    whenDialogsClosed(function () {
                        state.refocus = 'status';
                        refocus();
                    });
                }

                K.toast(done + ((answer === 'renew') ? ' ' + t('fl_web_known_renewed') : ''), 'success');
            });
        }).catch(function (error) {
            control.disabled = false;

            if (error.field === 'changed_meanwhile') {
                conflict(error.message);
            } else if (error.field === 'web_address') {
                // Taken over since the flow was opened here: the next press asks.
                flow.web_known = 'owed';
                K.fail(error);
            } else {
                K.fail(error);
            }
        });
    }

    // The bar drawn again while the person may be at work elsewhere on the
    // screen: focus inside the bar stays on the same control (the name
    // being typed keeps its caret), a control that is gone, or a focus lost
    // to a closed dialog, hands it to the status; focus outside the bar is
    // left alone.
    function redrawBar() {
        var active = document.activeElement;
        var inBar = !!(active && ui.bar.contains(active));
        var lost = !active || (active === document.body);
        var key = inBar ? (active.getAttribute('data-refocus') || '') : '';
        var caret = (key === 'name') ? [active.selectionStart, active.selectionEnd] : null;

        drawBar();

        if (inBar || lost) {
            state.refocus = (key ? key + ' ' : '') + 'status';
            refocus();
        }

        if (caret && ui.name && (document.activeElement === ui.name)) {
            ui.name.setSelectionRange(caret[0], caret[1]);
        }
    }

    function binFlow() {
        var flow = state.flow;

        K.ask(t('fl_bin_ask', flow.name), t('fl_bin'), true).then(function (yes) {
            if (!yes) {
                return;
            }

            window.clearTimeout(state.saveTimer);
            state.dirty = false;

            K.api('ws_flow_bin', { flow_id: flow.id }).then(function () {
                state.flows = state.flows.filter(function (item) { return item.id !== flow.id; });
                state.flow = null;
                drawList();
                K.toast(t('fl_binned'), 'success');

                showNone();

                // The menu that deleted it is gone: the list's search, or
                // "New flow", takes the focus once the question has closed.
                whenDialogsClosed(function () {
                    state.refocus = 'flows-search new';
                    refocus();
                });
            }).catch(K.fail);
        });
    }

    // ── Shares ─────────────────────────────────────────────────────────

    // The Share dialog, made once: a title, the list and the controls drawn
    // into its body, and Close. The focus goes back to the menu that opened
    // it.
    function shareModal() {
        if (ui.shareModal) {
            return ui.shareModal;
        }

        var modal = el('dialog', 'dialog wsf-share-modal');
        var content = modal;
        var head = el('div', 'dialog-header');
        var title = el('h2', 'dialog-title fs-md');
        var cross = el('button', 'btn-close');
        var foot = el('div', 'dialog-footer');
        var close = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_share_close'), '');

        modal.id = 'wsf-share';
        modal.tabIndex = -1;
        modal.setAttribute('aria-labelledby', 'wsf-share-title');
        title.id = 'wsf-share-title';
        cross.type = 'button';
        cross.setAttribute('aria-label', t('fl_share_close'));
        cross.setAttribute('data-bs-dismiss', 'dialog');
        close.setAttribute('data-bs-dismiss', 'dialog');
        head.appendChild(title);
        head.appendChild(cross);
        foot.appendChild(close);
        content.appendChild(head);
        content.appendChild(el('div', 'dialog-body wsf-share-body'));
        content.appendChild(foot);
        document.body.appendChild(modal);

        pgUI.dialog.on(modal, 'hidden', function () {
            state.share = null;
            state.refocus = 'more';
            refocus();
        });

        ui.shareModal = modal;

        return modal;
    }

    // The shares are read when the dialog opens, so a change made elsewhere
    // meanwhile is shown.
    function openShares() {
        var flow = state.flow;

        if (!flow) {
            return;
        }

        K.api('ws_flow_shares', { flow_id: flow.id }).then(function (data) {
            if (state.flow !== flow) {
                return;
            }

            var modal = shareModal();

            state.share = { flow: flow, data: data, busy: false };
            modal.querySelector('.dialog-title').textContent = t('fl_share_title', flow.name);
            drawShares();
            pgUI.dialog.show(modal);
        }).catch(K.fail);
    }

    // A share sent, or taken back: the answer carries the list as it is now.
    // focus: the data-share-focus key of the control that takes the focus
    // once the list is drawn again.
    function shareRequest(action, data, focus) {
        var share = state.share;

        if (!share || share.busy) {
            return Promise.resolve(null);
        }

        share.busy = true;
        data.flow_id = share.flow.id;

        return K.api(action, data).then(function (answer) {
            if (state.share !== share) {
                return null;
            }

            share.data = answer;
            share.busy = false;
            drawShares(focus);

            return answer;
        }).catch(function (error) {
            share.busy = false;

            if (state.share === share) {
                drawShares(focus);
            }

            K.fail(error);

            return null;
        });
    }

    function shareName(share) {
        if (share.target_type === 'channel') {
            return share.name ? '#' + share.name : t('fl_share_hidden');
        }

        return share.name || ('#' + share.target_id);
    }

    // One row of the list: who, what they may do, and for the owner the
    // level to change and the way to take the share back.
    function shareRow(share, manage) {
        var row = el('li', 'wsf-share-row');
        var who = el('span', 'wsf-share-who');
        var name = shareName(share);
        var member = (share.target_type === 'user') ? person(share.target_id) : null;

        if (share.target_type === 'user') {
            who.appendChild(member ? K.avatar(member, '1.5rem') : K.icon('bi-person-circle'));
        } else {
            who.appendChild(K.icon('bi-hash'));
        }

        who.appendChild(el('span', 'text-truncate', name));
        row.appendChild(who);

        var level = el('span', 'wsf-share-level');

        if (manage && (share.target_type === 'user')) {
            var pick = K.select(Object.keys(LEVELS).map(function (key) { return [key, t(LEVELS[key])]; }), share.level);

            pick.setAttribute('aria-label', t('fl_share_level') + ': ' + name);
            pick.setAttribute('data-share-focus', 'level-' + share.id);
            pick.addEventListener('change', function () {
                var chosen = pick.value;

                shareRequest('ws_flow_share_set', { target_type: 'user', target_id: share.target_id, level: chosen }, 'level-' + share.id).then(function (answer) {
                    if (answer) {
                        announce(t('fl_share_changed', name, t(LEVELS[chosen])));
                    }
                });
            });
            level.appendChild(pick);
        } else {
            level.appendChild(el('span', 'small', t(LEVELS[share.level] || LEVELS.view)));
        }

        // What it gives now, when that is less than it was given.
        if (share.effective_level === '') {
            level.appendChild(el('span', 'pg-field-help d-block m-0', t('fl_share_gone')));
        } else if ((share.target_type === 'user') && (share.effective_level !== share.level)) {
            level.appendChild(el('span', 'pg-field-help d-block m-0', t('fl_share_as_run')));
        }

        row.appendChild(level);

        if (manage) {
            var remove = K.button('pg-icon-button pg-icon-button-sm wsf-share-remove', '', 'bi-x-lg', t('fl_share_remove', name));

            remove.setAttribute('data-share-focus', 'remove-' + share.id);
            remove.addEventListener('click', function () {
                // The focus goes to the row below, or the one above, or the
                // people picker once the row is gone.
                var rows = (state.share ? state.share.data.shares : []).map(function (item) { return item.id; });
                var at = rows.indexOf(share.id);
                var next = rows[at + 1] || rows[at - 1] || 0;

                shareRequest('ws_flow_share_remove', { share_id: share.id }, next ? 'remove-' + next : 'add-people').then(function (answer) {
                    if (answer) {
                        K.toast(t('fl_share_removed', name), 'success');
                        announce(t('fl_share_removed', name));
                    }
                });
            });
            row.appendChild(remove);
        }

        return row;
    }

    // The dialog's body: what sharing does, whom the flow is shared with
    // (its owner first), and for the owner the people and the channel to
    // share it with next.
    function drawShares(focus) {
        var share = state.share;
        var body = ui.shareModal ? ui.shareModal.querySelector('.dialog-body') : null;

        if (!share || !body) {
            return;
        }

        var data = share.data || {};
        var manage = !!data.manage;
        var shares = data.shares || [];
        var owner = person(data.owner_id);

        K.clear(body);
        body.appendChild(el('p', 'small fg-secondary', manage ? t('fl_share_help') : t('fl_share_read_help')));
        body.appendChild(el('div', 'wsf-side-title', t('fl_share_list')));

        var list = el('ul', 'list-unstyled wsf-share-list mb-5');
        var first = el('li', 'wsf-share-row');
        var who = el('span', 'wsf-share-who');

        who.appendChild(owner ? K.avatar(owner, '1.5rem') : K.icon('bi-person-circle'));
        who.appendChild(el('span', 'text-truncate', owner ? owner.name : '#' + data.owner_id));
        first.appendChild(who);
        first.appendChild(el('span', 'wsf-share-level small fg-secondary', t('fl_share_owner')));
        list.appendChild(first);

        shares.forEach(function (item) {
            list.appendChild(shareRow(item, manage));
        });

        body.appendChild(list);

        if (!shares.length) {
            body.appendChild(el('p', 'small fg-secondary', t('fl_share_none')));
        }

        // A share in a channel only while the Workspace is on; one made
        // earlier is still listed and may be taken back.
        if (manage) {
            body.appendChild(sharePeople(shares, data.owner_id));

            if (FL.workspace !== false) {
                body.appendChild(shareChannel(shares));
            }
        }

        if (focus) {
            var target = body.querySelector('[data-share-focus="' + focus + '"]');

            if (target) {
                target.focus();
            }
        }
    }

    // People to share the flow with: the note share's people picker, the
    // team but the owner and the people it is shared with already, and the
    // level they all get.
    function sharePeople(shares, ownerId) {
        var box = el('div', 'wsf-share-add mb-5');
        var taken = {};

        shares.forEach(function (item) {
            if (item.target_type === 'user') {
                taken[item.target_id] = true;
            }
        });

        var others = (BOOT.people || []).map(function (member) { return member.id; }).filter(function (id) {
            return (id !== ownerId) && !taken[id];
        });

        box.appendChild(el('div', 'wsf-side-title', t('fl_share_people')));

        if (!others.length || !K.peoplePicker) {
            return box;
        }

        var picker = K.peoplePicker([], others);
        var row = el('div', 'd-flex flex-wrap align-items-center gap-3 mt-3');
        var level = K.select(Object.keys(LEVELS).map(function (key) { return [key, t(LEVELS[key])]; }), 'run');
        var add = K.lookButton('pg-button pg-button-fill pg-button-sm', t('fl_share'), 'bi-share');

        picker.setAttribute('role', 'group');
        picker.setAttribute('aria-label', t('fl_share_people'));
        level.classList.add('w-auto');
        level.setAttribute('aria-label', t('fl_share_level'));
        add.setAttribute('data-share-focus', 'add-people');
        add.addEventListener('click', function () {
            var ids = picker.value();
            var chosen = level.value;
            var names = [];

            if (!ids.length) {
                K.toast(t('fl_share_pick'), 'warning');
                return;
            }

            // One share a person, one after another: the answer to the last
            // carries the list with all of them.
            ids.reduce(function (chain, id) {
                return chain.then(function (ok) {
                    if (!ok) {
                        return false;
                    }

                    return shareRequest('ws_flow_share_set', { target_type: 'user', target_id: id, level: chosen }, 'add-people').then(function (answer) {
                        if (answer) {
                            names.push(person(id) ? person(id).name : '#' + id);
                        }

                        return !!answer;
                    });
                });
            }, Promise.resolve(true)).then(function () {
                if (names.length) {
                    K.toast(t('fl_share_added', names.join(', ')), 'success');
                    announce(t('fl_share_added', names.join(', ')));
                }
            });
        });

        box.appendChild(picker);
        row.appendChild(level);
        row.appendChild(add);
        box.appendChild(row);

        return box;
    }

    // A channel to share the flow in, for its readers to look at: the public
    // and private channels the person is in or may read, as the note share
    // offers them, but the ones it is shared in already.
    function shareChannel(shares) {
        var box = el('div', 'wsf-share-add');
        var taken = {};

        shares.forEach(function (item) {
            if (item.target_type === 'channel') {
                taken[item.target_id] = true;
            }
        });

        var channels = (BOOT.channels || []).filter(function (channel) {
            return ((channel.kind === 'public') || (channel.kind === 'private')) && !channel.archived
                && (channel.joined || (channel.kind === 'public')) && !taken[channel.id];
        });

        box.appendChild(el('div', 'wsf-side-title', t('fl_share_channel')));

        if (!channels.length) {
            return box;
        }

        var row = el('div', 'd-flex flex-wrap align-items-center gap-3');
        var choice = K.select(channels.map(function (channel) {
            return [channel.id, (channel.kind === 'private' ? '🔒 ' : '#') + channel.name];
        }), channels[0].id);
        var add = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_share'), 'bi-hash');

        choice.classList.add('w-auto', 'max-w-100');
        choice.setAttribute('aria-label', t('fl_share_channel'));
        row.appendChild(choice);
        row.appendChild(el('span', 'small fg-secondary', t(LEVELS.view)));
        add.setAttribute('data-share-focus', 'add-channel');
        add.addEventListener('click', function () {
            var id = parseInt(choice.value, 10) || 0;
            var picked = channels.filter(function (channel) { return channel.id === id; })[0];

            if (!id) {
                return;
            }

            shareRequest('ws_flow_share_set', { target_type: 'channel', target_id: id, level: 'view' }, 'add-channel').then(function (answer) {
                if (answer) {
                    K.toast(t('fl_share_added', '#' + (picked ? picked.name : id)), 'success');
                    announce(t('fl_share_added', '#' + (picked ? picked.name : id)));
                }
            });
        });
        row.appendChild(add);
        box.appendChild(row);

        return box;
    }

    // ── Runs ───────────────────────────────────────────────────────────

    function runOpen(run) {
        return !!(run && ((run.status === 'running') || (run.status === 'waiting')));
    }

    // The rows of a box in the run shown, a row for each pass of it.
    function runRows(id) {
        return state.run ? (state.run.steps || []).filter(function (step) { return step.node_id === id; }) : [];
    }

    // The box of the run shown at the round picked for its loop (null when
    // that round did not reach it), else at its last one.
    function stepOf(id) {
        var rows = runRows(id);
        var picked = pickedRound(id);

        return ((picked === null) ? rows : rows.filter(function (step) { return (step.pass || 0) === picked; })).pop() || null;
    }

    // What the boxes that run round together share: the For each box of a
    // body, the return arrow of the boxes it runs again; '' outside both.
    function roundKey(id) {
        var back = returnOf(id);

        return loopOf(flowLoops(), id) || (back ? back.from + '>' + back.to : '');
    }

    // The pass picked for a box's loop, null while none is: the run's last.
    function pickedRound(id) {
        var picks = state.rounds || {};
        var pass = Object.keys(picks).length ? picks[roundKey(id)] : undefined;

        return (pass === undefined) ? null : pass;
    }

    // The rounds of a box a loop ran more than once: the one shown and how
    // many the loop has begun, counted from one, and the passes of the box
    // before and after it (null for none). Null for any other box.
    function runRounds(id) {
        var rows = runRows(id);
        var key = (rows.length && ((state.run.steps || []).some(function (step) { return (step.pass || 0) > 0; }))) ? roundKey(id) : '';

        if (!key) {
            return null;
        }

        var passes = state.run.steps.filter(function (step) { return roundKey(step.node_id) === key; }).map(function (step) { return step.pass || 0; });
        var own = rows.map(function (step) { return step.pass || 0; });
        // The passes of a return arrow count from 0, a loop's from 1.
        var from = returnOf(id) ? 0 : 1;
        var total = Math.max.apply(null, passes) + 1 - from;
        var picked = pickedRound(id);
        var shown = (picked === null) ? own[own.length - 1] : picked;
        var before = own.filter(function (pass) { return pass < shown; });
        var after = own.filter(function (pass) { return pass > shown; });

        return (total < 2) ? null : { shown: shown + 1 - from, total: total, before: before.length ? before[before.length - 1] : null, after: after.length ? after[0] : null };
    }

    // One pick for every box of a loop, so the values a box received are
    // those of the round shown. The box's last round lets go of the pick:
    // the run is followed again.
    function pickRound(id, pass, focus) {
        var rows = runRows(id);
        var node = nodeById(id);

        state.rounds = state.rounds || {};

        if (!rows.length || (pass >= (rows[rows.length - 1].pass || 0))) {
            delete state.rounds[roundKey(id)];
        } else {
            state.rounds[roundKey(id)] = pass;
        }

        var rounds = runRounds(id);
        var step = stepOf(id);

        state.refocus = focus;
        drawRunViews();
        refocus();
        announce(t('fl_run_pair', t('fl_run_round', String(rounds.shown), String(rounds.total)), (node ? nameOf(node) + ' ' : '') + stepWord(step ? step.status : 'none')));
    }

    // "Round 2 of 5" of a box with the way to the round before and the one
    // after; null for a box run once. name: the place it is drawn in, for
    // the focus.
    function roundPicker(node, name) {
        var rounds = runRounds(node.id);

        if (!rounds) {
            return null;
        }

        var wrap = el('div', 'd-flex flex-wrap align-items-center gap-2 my-2 wsf-run-rounds');

        wrap.setAttribute('role', 'group');
        wrap.setAttribute('aria-label', t('fl_run_rounds'));
        wrap.appendChild(el('span', 'pg-pill', t('fl_run_round', String(rounds.shown), String(rounds.total))));

        [['before', 'fl_run_round_before', 'bi-chevron-left'], ['after', 'fl_run_round_after', 'bi-chevron-right']].forEach(function (way, index, ways) {
            var button = K.lookButton('pg-button pg-button-quiet pg-button-sm', t(way[1]), way[2]);

            button.disabled = rounds[way[0]] === null;
            button.setAttribute('data-refocus', name + '-' + way[0]);
            button.addEventListener('click', function () {
                // At either end the button pressed goes off: the other one.
                pickRound(node.id, rounds[way[0]], name + '-' + way[0] + ' ' + name + '-' + ways[1 - index][0]);
            });
            wrap.appendChild(button);
        });

        return wrap;
    }

    // The row of box `id` a reader shown at `reader`'s row reads: inside a
    // loop the row of the same pass, else the box's last one.
    function runStepOf(id, reader) {
        var pass = reader ? (reader.pass || 0) : 0;
        var same = (pass || (reader && (pickedRound(id) === 0))) ? (state.run.steps || []).filter(function (step) { return (step.node_id === id) && ((step.pass || 0) === pass); }).pop() : null;

        return same || stepOf(id);
    }

    function runWord(status) {
        return RUN_STATES[status] ? t(RUN_STATES[status][0]) : String(status || '');
    }

    function stepWord(status) {
        return STEP_STATES[status] ? t(STEP_STATES[status][0]) : String(status || '');
    }

    // A state as a mark and a word in its tone: never the colour alone.
    function runBadge(states, status) {
        var known = states[status];
        var badge = el('span', 'wsf-run-badge wsf-run-' + (known ? status : 'none'));

        badge.appendChild(K.icon(known ? known[1] : 'bi-question-circle'));
        badge.appendChild(document.createTextNode(known ? t(known[0]) : String(status || '')));

        return badge;
    }

    // A value box in a run's words: a neutral mark in place of a state, as
    // it writes no step of its own (paintRun()).
    function stepBadge(node, step) {
        if (kindOf(node).pure) {
            var badge = el('span', 'wsf-run-badge wsf-run-value');

            badge.appendChild(K.icon('bi-calculator'));
            badge.appendChild(document.createTextNode(t('fl_group_values')));

            return badge;
        }

        return runBadge(STEP_STATES, step ? step.status : 'none');
    }

    // The boxes of a run in arrow order, the steps first and the value
    // boxes after them.
    function runOrder() {
        var nodes = orderedNodes();

        return nodes.filter(function (node) { return !kindOf(node).pure; }).concat(nodes.filter(function (node) { return kindOf(node).pure; }));
    }

    // The marks of a trial on the canvas (ws_flow_trial's steps, of which
    // the first `shown` are walked): each walked box done with its outcome,
    // a Wait passed, a message with nobody to go to idle (it walks on but
    // sends nothing), a box that would fail failed; the step in turn next.
    // The arrows a walked box left on are taken: its outcome's, and always
    // unless it failed. Pure.
    function trialMarks(steps, shown, edges) {
        var marks = {};
        var taken = [];
        var list = steps || [];
        var walked = Math.min(Math.max(0, shown || 0), list.length);

        list.slice(0, walked).forEach(function (step) {
            var failed = step.status === 'failed';

            marks[step.node_id] = { state: failed ? 'failed' : ((step.kind === 'delay') ? 'passed' : (step.idle ? 'idle' : 'done')), outcome: step.outcome || '' };
        });

        if (steps && (walked < list.length)) {
            marks[list[walked].node_id] = { state: 'next', outcome: '' };
        }

        (edges || []).forEach(function (edge, index) {
            var mark = marks[edge.from];

            if (mark && (mark.state !== 'next') && mark.outcome && ((edge.on === mark.outcome) || ((edge.on === 'always') && (mark.state !== 'failed')))) {
                taken.push(index);
            }
        });

        return { marks: marks, taken: taken };
    }

    // A run's flag (assets/js/workspace_flow_flag.js, in the workspace
    // bundle so the run's card in a channel draws the same one).
    function runFlag(run, options) {
        return window.PGWsFlowFlag.runFlag(run, options);
    }

    // The last run of a flow in the list, null for none.
    function lastRunOf(flowId) {
        var entry = state.flows.filter(function (item) { return item.id === flowId; })[0];

        return (entry && entry.last_run) || null;
    }

    // A run read, started or cancelled is the last one of its flow when no
    // later one is known: its flag in the list and on the canvas follows it.
    function noteLastRun(run) {
        var changed = false;

        if (!run || !run.id) {
            return;
        }

        state.flows.forEach(function (entry) {
            if ((entry.id !== run.flow_id) || (entry.last_run && (entry.last_run.id > run.id))) {
                return;
            }

            var brief = {};

            Object.keys(run).forEach(function (key) {
                brief[key] = ((key === 'steps') || (key === 'graph')) ? null : run[key];
            });

            if (JSON.stringify(entry.last_run) !== JSON.stringify(brief)) {
                entry.last_run = brief;
                changed = true;
            }
        });

        if (changed) {
            keepFocus(function () {
                drawList();
                drawFlag();
            });
        }
    }

    // The box the canvas flag stands above: the end box farthest right, else
    // the box farthest right (lowest of those) that is not a value box.
    function lastBox() {
        var best = null;

        state.graph.nodes.forEach(function (node) {
            if (kindOf(node).pure) {
                return;
            }

            var rank = [(node.kind === 'end') ? 1 : 0, node.x, node.y];

            if (!best || (rank[0] > best.rank[0]) || ((rank[0] === best.rank[0]) && ((rank[1] > best.rank[1]) || ((rank[1] === best.rank[1]) && (rank[2] > best.rank[2]))))) {
                best = { node: node, rank: rank };
            }
        });

        return best ? best.node : null;
    }

    // The flow's last run as a flag above its last box, while no run is
    // shown on the canvas (that one marks every box itself).
    function drawFlag() {
        if (ui.flag) {
            ui.flag.remove();
            ui.flag = null;
        }

        var run = flagRun();
        var node = run ? lastBox() : null;

        scheduleFlagLook();

        if (!node) {
            return;
        }

        ui.flag = runFlag(run, {
            key: 'canvas-flag',
            open: openLastRun,
            stop: stopLastRun
        });
        ui.flag.classList.add('wsf-flag-canvas');
        placeFlag();
        ui.boxes.appendChild(ui.flag);
    }

    // The run the canvas flag shows: the flow's last one while no run is
    // shown on the canvas, null for none.
    function flagRun() {
        return (state.flow && !state.run) ? lastRunOf(state.flow.id) : null;
    }

    // The next look at the run of the canvas flag, spaced as the looks at a
    // run shown are (schedulePoll()); a flag drawn again leaves the look on
    // its way where it is. None once the run ended, once the server refused
    // it, while a run is shown on the canvas or while the tab is hidden.
    function scheduleFlagLook(delay) {
        var look = state.flagPoll;
        var run = flagRun();
        var wanted = (runOpen(run) && (look.lost !== run.id) && (document.visibilityState !== 'hidden')) ? run.id : 0;

        if (wanted && (delay === undefined) && look.timer && (look.run === wanted)) {
            return;
        }

        window.clearTimeout(look.timer);
        look.timer = 0;

        if (look.run !== wanted) {
            look.run = wanted;
            look.delay = POLL_FIRST;
        }

        if (wanted) {
            look.timer = window.setTimeout(function () {
                look.timer = 0;
                lookAtFlagRun(wanted);
            }, (delay === undefined) ? look.delay : delay);
        }
    }

    // Reads a run for its flag. A run still open is drawn again for the time
    // it has taken, unless its result is unfolded.
    function lookAtFlagRun(id) {
        var look = state.flagPoll;

        if (look.busy === id) {
            return Promise.resolve();
        }

        look.busy = id;

        return K.api('ws_flow_run_get', { run_id: id }).then(function (data) {
            var before = JSON.stringify(flagRun());

            look.busy = 0;
            noteLastRun(data.run);

            var same = JSON.stringify(flagRun()) === before;

            look.delay = same ? Math.min(POLL_MAX, Math.round(look.delay * POLL_GROW)) : POLL_FIRST;

            if (same && runOpen(flagRun()) && ui.flag && !ui.flag.querySelector('[aria-expanded="true"]')) {
                keepFocus(drawFlag);
            }

            if (data.due) {
                tick(false);
            }
        }, function (error) {
            look.busy = 0;

            // Refused by the server (pollFailed()): not asked for again.
            if (error && (error.code !== undefined)) {
                look.lost = id;
            } else {
                look.delay = Math.min(POLL_FAIL_MAX, look.delay * 2);
            }
        }).then(function () {
            if (state.flagPoll === look) {
                scheduleFlagLook();
            }
        });
    }

    function placeFlag() {
        var node = ui.flag ? lastBox() : null;

        if (node) {
            place(ui.flag, node);
        }
    }

    // The link of a flag: the run on the canvas, with the list of runs
    // open behind it (openRun() shows a run only while it is).
    function openLastRun(run) {
        if (!state.flow || (state.flow.id !== run.flow_id)) {
            return;
        }

        if (state.run) {
            closeRun('runs');
        } else if (!runsShown()) {
            state.panel = 'runs';
            state.selected = null;
            markSelected();
            loadRuns(false);
            drawBar();
            drawSettings();
        }

        return openRun(run.id);
    }

    // Stop on a running run's flag: asked first, as Cancel the run is.
    function stopLastRun(run, control) {
        askCancel().then(function (yes) {
            if (!yes) {
                refocus();
                return null;
            }

            control.disabled = true;

            return K.api('ws_flow_run_cancel', { run_id: run.id }).then(function (data) {
                K.toast(t('fl_run_cancelled'), 'success');
                noteLastRun(data.run);
            });
        }).catch(function (error) {
            control.disabled = false;
            K.fail(error);

            // Refused: the run may have ended meanwhile.
            return lookAtFlagRun(run.id);
        });
    }

    // Whether a box's task is linked: it opened one, and the Workspace,
    // whose screens show tasks, is on.
    function taskShown(step) {
        return !!step.task_id && (FL.workspace !== false);
    }

    // The task a box opened: a link to it on the tasks screen, which opens
    // the Workspace's task drawer in place; a change made there reads the
    // run again at once (the task done moves the run on).
    function taskLink(step, node, className, key) {
        var link = el('a', className, t('fl_run_task'));

        link.href = ((CFG.urls && CFG.urls.tasks) || 'workspace_tasks.php') + '?task=' + step.task_id;
        link.setAttribute('aria-label', t('fl_run_task_of', nameOf(node)));
        link.setAttribute('data-refocus', key);
        link.addEventListener('click', function (event) {
            if (event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || !K.openTask) {
                return;
            }

            event.preventDefault();
            K.openTask(step.task_id, null, function () {
                tick(true);
            });
        });

        return link;
    }

    function narrow() {
        return !!(window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches);
    }

    // Draws part of the screen again while the person may be at work in it:
    // a control that went with the drawing hands the focus to the one drawn
    // in its place (its data-refocus name), or to its box (on the canvas or
    // in the outline); in a run's side panel or outline, to the box shown or
    // the run's title, so a control the run no longer has (Cancel once it
    // ended, a task link once the box moved on) never drops the focus to the
    // page. A focus the caller asked for (state.refocus) comes first.
    function keepFocus(draw) {
        var active = document.activeElement;
        var wanted = state.refocus;
        var keys = [];

        if (active && (active !== document.body) && ui.root.contains(active)) {
            var box = active.closest('.pgc-node[data-node]');
            var item = active.closest('.wsf-outline-item[data-node]');

            if (active.getAttribute('data-refocus')) {
                keys.push(active.getAttribute('data-refocus'));
            }

            if (box) {
                keys.push('box-' + box.getAttribute('data-node'));
            }

            if (state.run && item) {
                keys.push('outline-box-' + item.getAttribute('data-node'));
            }

            if (state.run && (ui.side.contains(active) || ui.outlineBox.contains(active))) {
                if (active.closest('.wsf-run-step')) {
                    keys.push('step');
                }

                keys.push('run-title');
            }

            // A control of the bar over the canvas that went with the
            // drawing (Try again once the run is read again) hands the
            // focus to the bar's Close.
            if (state.run && ui.runBox.contains(active)) {
                keys.push('run-close');
            }
        }

        state.refocus = '';
        draw();

        var lost = !!active && (!document.activeElement || (document.activeElement === document.body) || !document.body.contains(active));

        state.refocus = wanted || (lost ? keys.join(' ') : '');
        refocus();
    }

    // "Flow runs" pressed: the list in the side panel, or back from it (and
    // from a run shown) to the flow. The list hidden by a selection is
    // shown again: one press always does what the button's state says.
    function toggleRuns() {
        state.openSeq++;

        if (state.run) {
            state.refocus = 'runs';
            closeRun('');
            return;
        }

        state.panel = runsShown() ? '' : 'runs';

        if (state.panel) {
            state.selected = null;
            markSelected();

            // The button lists every run, never a count's narrowed list.
            if (state.runs.filter) {
                state.runs = { flow: state.flow.id, items: [], next: null, loading: false, error: '' };
            }

            loadRuns(false);
        }

        // On a phone the side panel is under the canvas: its title takes the
        // focus, which brings the list into sight.
        state.refocus = (state.panel && narrow()) ? 'runs-title runs' : 'runs';
        drawBar();
        drawSettings();
    }

    // The runs of the flow, newest first, a page at a time; more: the next
    // page after those listed.
    function loadRuns(more) {
        var flow = state.flow;
        var list = state.runs;

        if (!flow || list.loading) {
            return;
        }

        if (list.flow !== flow.id) {
            state.runs = list = { flow: flow.id, items: [], next: null, loading: false, error: '' };
        }

        if (!more && !list.filter) {
            loadStartsWaiting(flow);
        }

        loadRunList(list, Object.assign({ flow_id: flow.id }, list.filter ? { node: list.filter.node, state: list.filter.state, days: list.filter.days } : { status: list.status || '' }), more, function () {
            return (state.runs === list) && (state.panel === 'runs') && !state.run && (!state.selected || state.outline);
        });
    }

    // How many joins wait to start the flow, read again as its list of runs
    // is: the flow may have been open for hours. Only a flow that starts on a
    // join says a number. A read that failed leaves the one read last.
    function loadStartsWaiting(flow) {
        if (!flow.starts_waiting) {
            return;
        }

        K.api('ws_flow_get', { flow_id: flow.id }).then(function (data) {
            if ((state.flow !== flow) || !data.flow) {
                return;
            }

            flow.starts_waiting = data.flow.starts_waiting;

            if ((state.panel === 'runs') && !state.run && (!state.selected || state.outline)) {
                keepFocus(function () { drawSettings(true); });
            }
        }).catch(function () {});
    }

    // A page of runs read into its list, the flow's (loadRuns()) or a
    // count's (loadCountRuns()); more: the page after those listed. shown()
    // says whether the side panel still shows this very list: the answer of
    // one replaced, closed or covered by a box's settings meanwhile draws nothing, says nothing and
    // leaves the focus alone.
    function loadRunList(list, query, more, shown) {
        if (list.loading) {
            return;
        }

        list.loading = true;
        list.error = '';
        list.more = !!more;

        K.api('ws_flow_runs_list', Object.assign({ before_id: more ? (list.next || 0) : 0 }, query)).then(function (data) {
            var runs = data.runs || [];

            list.items = more ? list.items.concat(runs) : runs;
            list.next = data.next || null;
            list.read = true;

            // The older page's first run takes the focus from the button
            // that brought it, which may be gone.
            if (more && runs.length && shown()) {
                state.refocus = 'run-' + runs[0].id;
            }
        }).catch(function (error) {
            // Kept for the side panel, which says it with a way to load
            // again (sideRunList()).
            list.error = (error && error.message) || t('error_generic');

            if (shown()) {
                state.refocus = more ? 'runs-retry' : state.refocus;
                K.fail(error);
            }
        }).then(function () {
            list.loading = false;

            if (shown()) {
                keepFocus(function () { drawSettings(true); });
            }
        });
    }

    // A run read or started: its line in the list follows it.
    function rememberRun(run) {
        var list = state.runs;
        var brief = {};
        var found = false;

        noteLastRun(run);

        // A list narrowed to a count, to the open or to the failed runs is
        // read as the server finds them.
        if (!state.flow || (list.flow !== run.flow_id) || list.filter || list.status) {
            return;
        }

        Object.keys(run).forEach(function (key) {
            brief[key] = ((key === 'steps') || (key === 'graph')) ? null : run[key];
        });

        list.items = list.items.map(function (item) {
            if (item.id === run.id) {
                found = true;
                // A run read alone carries no contact's name; the list did.
                brief.about = brief.about || item.about || '';
                return brief;
            }

            return item;
        });

        if (!found) {
            list.items.unshift(brief);
            list.items.sort(function (a, b) { return b.id - a.id; });
        }
    }

    // Which count the runs list is narrowed to, and the way to every run.
    function runsFilterLine(list) {
        var line = el('p', 'small fg-secondary d-flex flex-wrap align-items-center gap-2');
        var every = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_counts_every_run'));

        line.appendChild(el('span', 'text-break', t('fl_counts_only', list.filter.label)));
        every.setAttribute('data-refocus', 'runs-every');
        every.addEventListener('click', function () {
            state.runs = { flow: state.flow.id, items: [], next: null, loading: false, error: '' };
            state.refocus = 'runs-title';
            loadRuns(false);
            drawSettings();
        });
        line.appendChild(every);

        return line;
    }

    // The filters over the list, which runs it shows: all, those still going,
    // or the failed ones; one pressed reads the list again.
    function runsStatusLine(list) {
        var line = el('div', 'pg-seg wsf-runs-filter');

        line.setAttribute('role', 'group');
        line.setAttribute('aria-label', t('fl_runs_filter'));

        [['', 'fl_list_all_runs'], ['open', 'fl_runs_open'], ['failed', 'fl_run_failed']].forEach(function (filter) {
            var button = K.lookButton('pg-seg-item', t(filter[1]), '');

            button.setAttribute('aria-pressed', ((list.status || '') === filter[0]) ? 'true' : 'false');
            button.setAttribute('data-refocus', 'runs-filter-' + (filter[0] || 'all'));
            button.addEventListener('click', function () {
                state.runs = { flow: state.flow.id, items: [], next: null, loading: false, error: '', status: filter[0] };
                state.refocus = 'runs-filter-' + (filter[0] || 'all');
                loadRuns(false);
                drawSettings();
            });
            line.appendChild(button);
        });

        return line;
    }

    // "Try the failed ones again", for the flow's owner: which box and which
    // days, and before anything is done how many runs that is and what doing
    // the box a second time may do, as the server counts it. node and days
    // are what the question begins with.
    function askFailedAgain(node, days, button) {
        var flow = state.flow;
        var names = [];

        button.disabled = true;

        K.api('ws_flow_counts', { flow_id: flow.id, days: 30 }).then(function (data) {
            var failed = ((data.counts || {}).boxes || []).filter(function (item) { return item.failed > 0; });

            names = failed.map(function (item) {
                var known = nodeById(item.node);

                return [item.node, known ? nameOf(known) : item.node];
            });

            if (!names.some(function (item) { return item[0] === node; })) {
                node = names.length ? names[0][0] : '';
            }

            return node ? K.api('ws_flow_runs_again', { flow_id: flow.id, node: node, days: days, check: 1 }) : null;
        }).then(function (first) {
            button.disabled = false;

            if (state.flow !== flow) {
                return;
            }

            if (!first) {
                K.toast(t('fl_again_none'), 'info');
                return;
            }

            openFailedAgain(flow, names, first);
        }).catch(function (error) {
            button.disabled = false;
            K.fail(error);
        });
    }

    // The question itself: names are the boxes that failed, first the
    // server's answer for the one it begins with.
    function openFailedAgain(flow, names, first) {
        var part = K.form;
        var form = el('div');
        var said = el('p', 'mt-3 mb-2');
        var warning = el('p', 'mb-0 fg-secondary');
        var box = part.select(names, first.node);
        var from = part.input('date', first.from);
        var to = part.input('date', first.to);
        var asked = 0;

        // What was counted, and the button only while there is a run to try.
        var show = function (data) {
            var dialog = form.closest('dialog');
            var ok = dialog ? dialog.querySelector('[data-ws-ask-ok]') : null;

            said.textContent = data ? data.said : t('loading');
            warning.textContent = data ? data.warning : '';

            if (ok) {
                ok.disabled = !data || !(data.runs > 0);
            }
        };

        // Another box or other days: counted again, the last choice's answer
        // alone drawn.
        var look = function () {
            var seq = ++asked;

            show(null);

            K.api('ws_flow_runs_again', { flow_id: flow.id, node: box.value, from: from.value, to: to.value, check: 1 }).then(function (data) {
                if (seq === asked) {
                    show(data);
                }
            }).catch(function (error) {
                if (seq === asked) {
                    show({ runs: 0, said: (error && error.message) || t('error_generic'), warning: '' });
                }
            });
        };

        said.setAttribute('role', 'status');
        part.keepDays(from, to);
        form.appendChild(part.field(t('fl_again_box'), box));
        form.appendChild(part.pair(part.field(t('fl_again_from'), from), part.field(t('fl_again_to'), to)));
        form.appendChild(said);
        form.appendChild(warning);
        [box, from, to].forEach(function (control) { control.addEventListener('change', look); });

        K.ask(t('fl_again'), t('fl_again_ok'), false, form, { run: function () {
            return K.api('ws_flow_runs_again', { flow_id: flow.id, node: box.value, from: from.value, to: to.value }).then(function (answer) {
                K.toast(answer.said, 'success');
            });
        } }).then(function (yes) {
            state.refocus = 'runs-again runs-title counts-title';

            if (yes && (state.flow === flow)) {
                refreshAfterAgain();
            }

            refocus();
        });
        show(first);
    }

    // The list that stood behind the question, read again: the runs tried
    // again are no failed ones any more.
    function refreshAfterAgain() {
        if (countShown()) {
            loadCountRuns(false);
        } else if (state.panel === 'runs') {
            loadRuns(false);
        }

        loadCounts();
    }

    function failedAgainButton(node, days) {
        var button = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_again'), 'bi-arrow-repeat');

        button.setAttribute('data-refocus', 'runs-again');
        button.addEventListener('click', function () { askFailedAgain(node, days, button); });

        return button;
    }

    // What an empty list of every run says. The server knows whether the
    // flow never ran or its runs were swept (ws_flow_no_run_text()).
    function noRunText() {
        var known = state.flow.no_run;

        return (known && (known !== t('fl_list_never'))) ? known + '. ' + t('fl_runs_kept') : t('fl_runs_none');
    }

    function runsSide() {
        var list = state.runs;
        var head = el('div', 'wsf-side-title', t('fl_runs_title'));

        head.id = 'wsf-runs-title';
        head.tabIndex = -1;
        head.setAttribute('data-refocus', 'runs-title');
        ui.side.appendChild(head);

        if (list.filter) {
            ui.side.appendChild(runsFilterLine(list));
        } else {
            ui.side.appendChild(runsStatusLine(list));
        }

        if (!list.filter && state.flow.starts_waiting && (state.flow.starts_waiting.count > 0)) {
            ui.side.appendChild(el('p', 'small fg-secondary', t((state.flow.status === 'paused') ? 'fl_runs_waiting_paused' : 'fl_runs_waiting', state.flow.starts_waiting.count, state.flow.starts_waiting.hourly)));
        }

        if (state.flow.manage && list.items.length && (list.filter ? (list.filter.state === 'failed') : (list.status === 'failed'))) {
            ui.side.appendChild(el('div', 'mb-3')).appendChild(failedAgainButton(list.filter ? list.filter.node : '', list.filter ? list.filter.days : 30));
        }

        var more = sideRunList(list, head, {
            none: list.filter ? t('fl_counts_none') : ({ open: t('fl_runs_none_open'), failed: t('fl_runs_none_failed') }[list.status] || noRunText()),
            more: 'pg-button pg-button-ghost pg-button-sm',
            load: loadRuns,
            row: function (run, item) {
                var top = el('span', 'wsf-run-item-top');

                top.appendChild(runBadge(RUN_STATES, run.status));
                top.appendChild(el('span', 'fw-semibold', t('fl_run_name', run.id)));
                top.appendChild(el('span', 'ms-auto small fg-secondary', t('fl_run_version', run.version)));
                item.appendChild(top);

                if (run.about) {
                    item.appendChild(el('span', 'wsf-run-item-about text-truncate', run.about));
                }

                item.appendChild(el('span', 'wsf-run-item-line', startedBy(run)));
                item.appendChild(el('span', 'wsf-run-item-line', t('fl_run_at', when(run.started_at))));
                item.appendChild(el('span', 'wsf-run-item-line', run.finished_at ? t('fl_run_ended', when(run.finished_at)) : t('fl_run_open')));
            }
        });

        if (more) {
            ui.side.appendChild(more);
        }
    }

    // A list of runs under its title (head) in the side panel, each opening
    // its run. own is what the list has of its own: none, its words for no
    // run; row(run, item), which fills a run's button; load(more), which
    // reads a page; more, the look of its "more" button. That button is given
    // back for the caller to place, null when there is no older page.
    function sideRunList(list, head, own) {
        // A load that failed is not "none": the reason, and a way to do the
        // same load again. The redraw shows "Loading…" at once, which the
        // load itself does not draw.
        var failure = function () {
            var line = el('p', 'small fg-danger', t('fl_runs_failed') + ' ' + list.error);
            var retry = K.lookButton('pg-button pg-button-ghost pg-button-sm ms-1', t('fl_retry'), '');

            retry.setAttribute('data-refocus', 'runs-retry');
            retry.addEventListener('click', function () {
                own.load(list.more);
                state.refocus = head.getAttribute('data-refocus');
                drawSettings();
            });
            line.appendChild(retry);
            ui.side.appendChild(line);
        };

        if (!list.items.length) {
            if (list.error) {
                failure();
            } else {
                ui.side.appendChild(el('p', 'small fg-secondary', (list.loading || !list.read) ? t('loading') : own.none));
            }

            return null;
        }

        var rows = el('ul', 'list-unstyled mb-3 wsf-run-list');

        rows.setAttribute('aria-labelledby', head.id);

        list.items.forEach(function (run) {
            var item = el('button', 'wsf-run-item');

            item.type = 'button';
            item.disabled = !!state.opening[run.id];
            item.setAttribute('data-refocus', 'run-' + run.id);
            own.row(run, item);
            item.addEventListener('click', function () {
                openRun(run.id);
            });
            rows.appendChild(el('li')).appendChild(item);
        });

        ui.side.appendChild(rows);

        if (list.error) {
            failure();
        }

        // Where the older page failed, its Try again stands for the button.
        if (!list.next || (list.error && list.more)) {
            return null;
        }

        var more = K.lookButton(own.more, t('fl_runs_more'), 'bi-chevron-down');

        more.setAttribute('data-refocus', 'runs-more');
        more.disabled = list.loading;
        more.addEventListener('click', function () {
            more.disabled = true;
            own.load(true);
        });

        return more;
    }

    // A run from the list, read with its boxes, then shown: only while it is
    // still the one asked for last and the list is still open. Its button
    // is disabled while the request runs, drawn so again if the list is
    // redrawn meanwhile (sideRunList()).
    function openRun(id) {
        var seq = ++state.openSeq;
        var busy = function (on) {
            var item = ui.side.querySelector('.wsf-run-item[data-refocus="run-' + id + '"]');

            if (on) {
                state.opening[id] = true;
            } else {
                delete state.opening[id];
            }

            if (item) {
                item.disabled = on;
            }
        };

        busy(true);

        return K.api('ws_flow_run_get', { run_id: id }).then(function (data) {
            busy(false);

            if ((seq !== state.openSeq) || state.run || !(runsShown() || countShown())) {
                return;
            }

            // A run opened from a count's list goes back to it when closed.
            if (countShown()) {
                state.counts.back = true;
            }

            state.refocus = 'run-title';
            showRun(data.run, !!data.due);
        }).catch(function (error) {
            busy(false);

            if (seq === state.openSeq) {
                state.refocus = 'run-' + id;
                refocus();
                K.fail(error);
            }
        });
    }

    // The run on the canvas: the graph of its version, read-only, with how
    // each box went. The draft, the selection and the view are put aside;
    // the draft goes on being saved while it waits (payload()).
    function showRun(run, due) {
        if (!run || !state.flow || (run.flow_id !== state.flow.id)) {
            return;
        }

        state.openSeq++;
        settle();
        endTrial();

        if (!state.stash) {
            state.stash = { graph: state.graph, selected: state.selected, view: { x: state.view.x, y: state.view.y, k: state.view.k }, edit: state.edit };
        }

        stopPoll();
        state.run = run;
        state.rounds = {};
        state.poll.note = null;
        state.edit = false;
        state.graph = graphOf(run.graph);
        state.selected = null;
        state.panel = 'runs';
        state.poll.delay = POLL_FIRST;
        rememberRun(run);
        ui.app.classList.add('wsf-run-view', 'wsf-readonly');
        canvas.cancel();
        drawRunBar();
        drawBar();
        drawAll();
        fit();
        announce(t('fl_run_pair', t('fl_run_name', run.id), runWord(run.status)));

        if (due) {
            tick(false);
        }

        schedulePoll();
    }

    // The run view ends without drawing anything (another flow is shown).
    function endRun() {
        stopPoll();
        state.run = null;
        state.rounds = {};
        state.poll.note = null;
        state.stash = null;

        if (ui.app) {
            ui.app.classList.remove('wsf-run-view');
            ui.runBox.classList.add('d-none');
        }
    }

    // Back from a run to the flow: the draft, the selection, the view and the
    // editing tools as they were; panel: 'runs' keeps the list open.
    function closeRun(panel) {
        var stash = state.stash;

        state.openSeq++;
        endRun();

        if (!panel && state.counts && state.counts.back) {
            panel = state.counts.chosen ? 'counts' : '';
            state.counts.back = false;
        }

        // The list asked for shows in the side panel only with nothing
        // selected; back to the flow, the box selected before comes back.
        if (stash) {
            state.graph = stash.graph;
            state.selected = panel ? null : stash.selected;
            state.edit = stash.edit;
        }

        state.panel = panel;
        ui.app.classList.toggle('wsf-readonly', !state.edit);
        drawBar();
        drawAll();

        if (stash) {
            state.view = stash.view;
            applyView();
        } else {
            fit();
        }

        if (panel) {
            loadRuns(false);
        }
    }

    // The bar over the canvas while a run is shown.
    function drawRunBar() {
        var run = state.run;

        K.clear(ui.runBox);
        ui.runBox.classList.toggle('d-none', !run);

        if (!run) {
            return;
        }

        var close = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_run_close'), 'bi-x-lg');

        ui.runBox.appendChild(runBadge(RUN_STATES, run.status));
        ui.runBox.appendChild(el('span', 'flex-grow-1', t('fl_run_shown', run.id, run.version)));
        close.setAttribute('data-refocus', 'run-close');
        close.addEventListener('click', function () {
            state.refocus = 'runs';
            closeRun('');
        });
        ui.runBox.appendChild(close);

        // Why the run is not being read (pollFailed()), on a line of its own
        // under the bar: the server's refusal, after which what is shown is
        // the run as last read, or a look that got no answer, tried again
        // on its own or at once from here.
        var note = state.poll.note;

        if (!note) {
            return;
        }

        var line = el('div', 'w-100 small ' + (note.lost ? 'fg-danger' : 'fg-secondary'), note.lost ? (note.text + ' ' + t('fl_run_lost')) : note.text);

        if (!note.lost) {
            var retry = K.lookButton('pg-button pg-button-ghost pg-button-sm ms-1', t('fl_retry'), '');

            retry.setAttribute('data-refocus', 'run-retry');
            retry.addEventListener('click', function () {
                state.poll.delay = POLL_FIRST;
                schedulePoll(0);
            });
            line.appendChild(retry);
        }

        ui.runBox.appendChild(line);
    }

    // The side panel of a run: the run, then the box selected or its boxes.
    function runSide() {
        var run = state.run;
        var head = el('div', 'wsf-side-title', t('fl_run_name', run.id));
        var facts = el('ul', 'list-unstyled small fg-secondary my-3 wsf-run-facts');
        var tools = el('div', 'd-flex flex-wrap gap-3 mb-5');
        // A run the server no longer answers for (pollFailed()) is not said
        // to be still going: it shows as it was last read.
        var lost = !!(state.poll.note && state.poll.note.lost);

        head.tabIndex = -1;
        head.setAttribute('data-refocus', 'run-title');
        ui.side.appendChild(head);
        ui.side.appendChild(runBadge(RUN_STATES, run.status));

        [t('fl_run_version', run.version), startedBy(run), t('fl_run_at', when(run.started_at)),
            run.finished_at ? t('fl_run_ended', when(run.finished_at)) : (lost ? t('fl_run_lost') : t('fl_run_open'))].forEach(function (text) {
            facts.appendChild(el('li', '', text));
        });
        ui.side.appendChild(facts);

        if (run.can_cancel) {
            var cancel = K.lookButton('pg-button pg-button-danger pg-button-sm', t('fl_run_cancel'), 'bi-x-circle');

            cancel.setAttribute('data-refocus', 'run-cancel');
            cancel.addEventListener('click', function () { cancelRun(cancel); });
            tools.appendChild(cancel);
        }

        var all = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_run_all'), 'bi-clock-history');

        all.setAttribute('data-refocus', 'run-all');
        all.addEventListener('click', function () {
            state.refocus = 'runs-title';
            closeRun('runs');
        });
        tools.appendChild(all);
        ui.side.appendChild(tools);

        // The outline beside it says how every box went already.
        if (state.outline) {
            return;
        }

        var selected = (state.selected && (state.selected.type === 'node')) ? nodeById(state.selected.id) : null;

        ui.side.appendChild(selected ? stepDetail(selected) : stepList());
    }

    // How one box went in the run.
    function stepDetail(node) {
        var step = stepOf(node.id);
        var wrap = el('div', 'wsf-run-step');
        var title = el('div', 'wsf-side-title', t(kindOf(node).name));
        var facts = el('ul', 'list-unstyled small fg-secondary my-3 wsf-run-facts');

        title.tabIndex = -1;
        title.setAttribute('data-refocus', 'step');
        wrap.appendChild(title);
        wrap.appendChild(el('div', 'fw-semibold mb-1', nameOf(node)));
        wrap.appendChild(stepBadge(node, step));

        var rounds = roundPicker(node, 'run-round');

        if (rounds) {
            wrap.appendChild(rounds);
        }

        [metaOf(node), (step && step.started_at) ? t('fl_run_at', when(step.started_at)) : '', (step && step.finished_at) ? t('fl_run_ended', when(step.finished_at)) : ''].forEach(function (text) {
            if (text) {
                facts.appendChild(el('li', '', text));
            }
        });
        wrap.appendChild(facts);

        if (step && step.result) {
            wrap.appendChild(el('div', 'pg-field-label', t('fl_run_result')));
            wrap.appendChild(el('p', 'small wsf-run-result', step.result));
        }

        assistRecords(node, step).forEach(function (record) {
            wrap.appendChild(record);
        });

        var fixes = emptyFixes(node, step);

        if (fixes) {
            wrap.appendChild(fixes);
        }

        var reads = runReads(node);

        if (reads) {
            wrap.appendChild(reads);
        }

        if (step && taskShown(step)) {
            wrap.appendChild(taskLink(step, node, 'pg-button pg-button-quiet pg-button-sm', 'step-task'));
        }

        // A failed box (one that stopped half way too) is tried again or
        // skipped by the flow's owner, in whose name it runs; a run done or
        // cancelled takes neither. The server mends the last round, so an
        // earlier one offers neither.
        if (state.flow && state.flow.manage && step && (step === runRows(node.id).pop()) && (step.status === 'failed') && (['done', 'cancelled', 'left'].indexOf(state.run.status) < 0)) {
            var mend = el('div', 'd-flex flex-wrap gap-3 mt-3');
            var retry = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_step_retry'), 'bi-arrow-repeat');
            var skip = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_step_skip'), 'bi-skip-forward');

            retry.setAttribute('data-refocus', 'step-retry');
            skip.setAttribute('data-refocus', 'step-skip');
            retry.addEventListener('click', function () { mendStep(node, 'retry', [retry, skip]); });
            skip.addEventListener('click', function () { mendStep(node, 'skip', [retry, skip]); });
            mend.appendChild(retry);
            mend.appendChild(skip);
            wrap.appendChild(mend);
        }

        return wrap;
    }

    // A box that failed on values its texts read empty (steps[].empty_values,
    // flow_failure_reason.php): per value, "When empty, write" for whoever
    // edits the flow, which opens the value's fallback in the draft, and
    // Open the box, which selects the box that gave it. Null for none.
    function emptyFixes(node, step) {
        var list = (step && (step.status === 'failed') && step.empty_values) || [];

        if (!list.length) {
            return null;
        }

        var wrap = el('div', 'd-flex flex-column gap-2 mt-3 wsf-run-fixes');

        list.forEach(function (item, index) {
            var row = el('div', 'd-flex flex-wrap align-items-center gap-2');

            if (list.length > 1) {
                row.appendChild(el('span', 'small fg-secondary w-100', t('fl_reason_value', item.name, item.box)));
            }

            if (state.stash && state.stash.edit && item.token) {
                var fix = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_reason_fallback'), 'bi-input-cursor-text');

                fix.setAttribute('data-refocus', 'reason-fix-' + index);
                fix.addEventListener('click', function () { fixEmpty(node, item); });
                row.appendChild(fix);
            }

            if (item.node_id && nodeById(item.node_id)) {
                var open = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_reason_open'), 'bi-box-arrow-in-right');

                open.setAttribute('data-refocus', 'reason-open-' + index);
                open.addEventListener('click', function () {
                    select({ type: 'node', id: item.node_id }, { reveal: true, focus: true });
                });
                row.appendChild(open);
            }

            wrap.appendChild(row);
        });

        return wrap;
    }

    // The entries of a box, in its pass, in the run's assist list: one for
    // each job, oldest first.
    function assistJobs(node, step) {
        var pass = (step && step.pass) || 0;

        return (node.kind === 'assist') && step && state.run ? (state.run.assist || []).filter(function (one) {
            return (one.node_id === node.id) && ((one.pass || 0) === pass);
        }) : [];
    }

    // The job records of a box, the latest try first.
    function assistRecords(node, step) {
        return assistJobs(node, step).reverse().map(function (one) {
            return assistRecord(node, step, one);
        }).filter(Boolean);
    }

    // The job record of an assistant box in the run shown (the run's assist
    // list, assist_record.php): a head with the run's time and version and
    // the job's state, six figures as the figure grid draws them, the log a
    // row a line (its time, a tile by the line's kind, the sentence with its
    // details, the tokens it cost) in an area of its own that scrolls, and
    // Open the work card. A job that never started says why in place of the
    // log. Null for another kind, or a box with no record yet. A box tried
    // again has a job for each try: the one given, else the latest.
    function assistRecord(node, step, one) {
        var found = one || assistJobs(node, step).pop();
        var record = found && found.record;

        if (!record) {
            return null;
        }

        var wrap = el('section', 'pg-card-inner wsf-assist-record');
        var head = el('div', 'wsf-assist-record-head');
        var tile = el('span', 'pg-icon-tile pg-tone-violet');
        var words = el('div', 'wsf-assist-record-words');

        tile.setAttribute('aria-hidden', 'true');
        tile.appendChild(K.icon('bi-clock-history'));
        head.appendChild(tile);
        words.appendChild(el('span', 'wsf-assist-record-kicker', (found.job ? t('fl_assist_record_try', found.job) + ' · ' : '') + t('fl_assist_record_head', when(state.run.started_at), state.run.version)));
        words.appendChild(el('strong', 'wsf-assist-record-title', record.title || t('fl_assist_record')));
        head.appendChild(words);

        if (record.pill) {
            head.appendChild(el('span', 'pg-pill pg-tone-' + record.pill.tone, record.pill.label));
        }

        wrap.setAttribute('aria-label', t('fl_assist_record'));
        wrap.appendChild(head);

        if ((record.figures || []).length) {
            var grid = el('div', 'pg-figure-grid wsf-assist-figures');

            record.figures.forEach(function (figure) {
                var cell = el('div', 'pg-figure-grid-cell');

                cell.setAttribute('data-figure', figure.key);
                cell.appendChild(el('span', 'pg-figure-value', figure.value));
                cell.appendChild(el('span', 'pg-figure-label', figure.label));
                grid.appendChild(cell);
            });
            wrap.appendChild(grid);
        }

        // The advisor's tokens stand apart: they are in no figure above.
        if (record.advisor > 0) {
            wrap.appendChild(el('p', 'pg-text-meta pg-tabular wsf-assist-advisor', t('fl_assist_record_advisor', record.advisor_text)));
        }

        if (record.empty) {
            wrap.appendChild(el('p', 'pg-text-2 wsf-assist-record-empty', record.empty));
        } else {
            var log = el('div', 'wsf-assist-log');

            log.setAttribute('role', 'list');
            log.tabIndex = 0;
            log.setAttribute('aria-label', t('fl_assist_record_log'));

            (record.lines || []).forEach(function (line) {
                var row = el('div', 'wsf-assist-line' + (line.tone ? ' pg-tone-' + line.tone : '') + ' wsf-assist-' + line.kind + (line.under ? ' wsf-assist-line-under' : ''));
                var mark = el('span', 'pg-icon-tile wsf-assist-line-tile' + (line.tone ? ' pg-tone-' + line.tone : ''));
                var text = el('span', 'wsf-assist-line-text', line.text);

                row.setAttribute('role', 'listitem');
                row.appendChild(el('time', 'pg-tabular wsf-assist-line-time', line.time));
                mark.setAttribute('aria-hidden', 'true');
                mark.appendChild(K.icon(line.icon));
                row.appendChild(mark);

                if (line.detail) {
                    text.appendChild(el('span', 'pg-text-meta', ' · ' + line.detail));
                }

                row.appendChild(text);

                // The tokens the line cost and, under them, the advisor's,
                // named for a screen reader.
                if (line.tokens || line.advisor) {
                    var cost = el('span', 'pg-text-meta pg-tabular wsf-assist-line-tokens', line.tokens ? line.tokens_text : '');
                    var said = line.tokens ? [t('fl_assist_record_tokens', line.tokens_text)] : [];

                    if (line.advisor) {
                        said.push(t('fl_assist_record_advisor', line.advisor_text));
                        cost.appendChild(el('span', 'wsf-assist-line-advisor', t('fl_assist_record_advisor_short', line.advisor_text)));
                    }

                    cost.title = said.join(' · ');
                    cost.setAttribute('aria-label', cost.title);
                    row.appendChild(cost);
                }

                log.appendChild(row);
            });
            wrap.appendChild(log);
        }

        var foot = el('div', 'wsf-assist-record-foot');
        var footed = false;

        // Undo this run: every change the job applied that the reader may
        // still undo, newest first (assist_card.php).
        if ((record.undo_run > 0) && (FL.workspace !== false)) {
            var undo = el('button', 'pg-button pg-button-quiet pg-button-sm');

            undo.type = 'button';
            undo.appendChild(K.icon('bi-arrow-counterclockwise'));
            undo.appendChild(document.createTextNode(t('fl_assist_undo_run')));
            undo.setAttribute('data-refocus', 'assist-undo-' + node.id + (found.job ? '-' + found.job : ''));
            undo.addEventListener('click', function () {
                assistUndoRun(undo, record);
            });
            foot.appendChild(undo);
            foot.appendChild(el('span', 'pg-text-meta', t('fl_assist_undo_within')));
            footed = true;
        }

        if (record.card_url && (FL.workspace !== false)) {
            var link = el('a', 'pg-button pg-button-ghost pg-button-sm', t('fl_assist_record_card'));

            link.href = record.card_url;
            link.setAttribute('data-refocus', 'assist-card-' + node.id + (found.job ? '-' + found.job : ''));
            foot.appendChild(link);
            footed = true;
        }

        if (footed) {
            wrap.appendChild(foot);
        }

        return wrap;
    }

    // Undo this run, asked first; the run is read again after, so the
    // record and the figures show what was put back.
    function assistUndoRun(button, record) {
        var run = state.run;

        K.ask(t('fl_assist_undo_ask', record.undo_run), t('fl_assist_undo_run'), true).then(function (yes) {
            if (!yes || !run) {
                return;
            }

            button.disabled = true;
            K.api('ws_assist_undo_run', { job_id: record.job_id }).then(function (answer) {
                K.toast(answer.text, answer.failed ? 'warning' : 'success');

                // A run on which nothing changed is not drawn anew.
                if (answer.failed) {
                    button.disabled = false;
                }

                return K.api('ws_flow_run_get', { run_id: run.id });
            }).then(function (data) {
                if (data && state.run && (state.run.id === run.id)) {
                    applyRun(data.run);
                }
            }).catch(function (error) {
                button.disabled = false;
                K.fail(error);
            });
        });
    }

    // Back from the run to the draft on the failed box, its "When empty,
    // write…" asked for the value where its texts read it (askFallback()). A
    // draft that no longer has the box, or no longer reads the value there,
    // says so and keeps what it could select.
    function fixEmpty(node, item) {
        closeRun('');

        if (!state.edit || !nodeById(node.id)) {
            K.toast(t('fl_reason_gone'), 'warning');
            return;
        }

        select({ type: 'node', id: node.id }, { reveal: true });

        var chip = Array.prototype.filter.call(ui.app.querySelectorAll('.wsf-chip[data-token]'), function (one) {
            return tokenBare(one.getAttribute('data-token')) === item.token;
        })[0];

        if (!chip) {
            K.toast(t('fl_reason_gone'), 'warning');
            return;
        }

        chip.click();
    }

    // Tries a failed box again or skips it, after asking: a box tried again
    // may post or send once more. Both buttons wait for the answer, and the
    // server changes the box only from failed, so a second click does
    // nothing twice.
    function mendStep(node, how, controls) {
        var run = state.run;

        K.ask(t(how === 'retry' ? 'fl_step_retry_ask' : 'fl_step_skip_ask', nameOf(node)), t(how === 'retry' ? 'fl_step_retry' : 'fl_step_skip'), how === 'skip').then(function (yes) {
            if (!yes || !state.run || (state.run.id !== run.id)) {
                state.refocus = 'step-' + how + ' step';
                refocus();
                return null;
            }

            controls.forEach(function (control) { control.disabled = true; });

            return K.api('ws_flow_step_mend', { run_id: run.id, node_id: node.id, how: how }).then(function (data) {
                K.toast(t(how === 'retry' ? 'fl_step_retried' : 'fl_step_skipped_by_hand'), 'success');
                state.refocus = 'step';
                applyRun(data.run);
                refocus();
                state.poll.delay = POLL_FIRST;
                schedulePoll();
            }).catch(function (error) {
                controls.forEach(function (control) { control.disabled = false; });
                K.fail(error);

                // Changed meanwhile, most likely: the run as it is now.
                state.poll.delay = POLL_FIRST;
                schedulePoll(0);
            });
        });
    }

    // The boxes of the run in the order of their arrows, each with its state;
    // one picked is selected on the canvas.
    function stepList() {
        var wrap = el('div');
        var list = el('ul', 'list-unstyled wsf-run-steps');

        wrap.appendChild(el('p', 'small fg-secondary mb-3', t('fl_run_pick')));
        list.setAttribute('aria-label', t('fl_run_boxes'));

        var values = false;

        // The value boxes come after the steps, under their own heading.
        runOrder().forEach(function (node) {
            var step = stepOf(node.id);
            var row = K.button('wsf-run-step-row', '');
            var pure = !!kindOf(node).pure;

            if (pure && !values) {
                values = true;
                list.appendChild(el('li', 'wsf-run-values small fw-semibold fg-secondary mt-3 mb-1', t('fl_group_values')));
            }

            row.appendChild(K.flowIcon(node.kind));

            row.setAttribute('data-refocus', 'run-step-' + node.id);
            row.appendChild(el('span', 'wsf-run-step-name', nameOf(node)));

            if (!pure) {
                row.appendChild(stepBadge(node, step));
            }

            row.addEventListener('click', function () {
                select({ type: 'node', id: node.id }, { reveal: true, focus: true });
            });
            list.appendChild(el('li')).appendChild(row);
        });

        wrap.appendChild(list);

        return wrap;
    }

    // A box of the run in the outline: its state, what it does, its result
    // and the link to a waiting box's task, all in words.
    function outlineRun(node, step) {
        var box = el('div', 'wsf-run-outline');
        var meta = metaOf(node);

        var badgeLine = box.appendChild(el('p', 'mb-1'));
        var rounds = roundPicker(node, 'run-oround-' + node.id);
        var pass = rounds ? '' : passText(node, step);

        badgeLine.appendChild(stepBadge(node, step));

        if (pass) {
            badgeLine.appendChild(el('span', 'pg-pill wsf-run-pass', pass));
        }

        if (rounds) {
            box.appendChild(rounds);
        }

        // An untitled box's heading is already its short line.
        if (meta && (meta !== headingOf(node))) {
            box.appendChild(el('p', 'small fg-secondary mb-1', meta));
        }

        if (step && step.result) {
            box.appendChild(el('p', 'small mb-1 wsf-run-result', step.result));
        }

        assistRecords(node, step).forEach(function (record) {
            box.appendChild(record);
        });

        var fixes = emptyFixes(node, step);

        if (fixes) {
            box.appendChild(fixes);
        }

        if (step && (step.status === 'waiting') && taskShown(step)) {
            box.appendChild(taskLink(step, node, 'pg-button pg-button-quiet pg-button-sm', 'run-otask-' + node.id));
        }

        return box;
    }

    // The value a thread brought in the run shown, as the server fills it
    // (ws_step_node_values()): the box's sentence, outcome and status, else
    // the value it kept (steps[].outputs); a constants box's row; a derived
    // value named, not worked out again. A box not
    // reached or skipped gives nothing. What started the run is not in the
    // run's answer: unknown, named rather than given.
    function runValue(thread, fallback) {
        var value = runValueOf(thread);
        var instead = (fallback === undefined) ? thread.fallback : fallback;

        // An empty value is filled by its fallback, as ws_step_value_of().
        return (thread.from && instead && !value.unknown && (value.text === '')) ? { text: instead } : value;
    }

    function runValueOf(thread) {
        var match = /^\{\{node\.([a-z0-9_]+)\.([a-z0-9_]+)\}\}$/.exec(thread.token);

        if (!thread.from) {
            return { text: '', note: t(thread.gone ? 'fl_values_gone' : 'fl_values_missing') };
        }

        if (!match) {
            return { text: '', note: t('fl_run_value_trigger'), unknown: true };
        }

        var node = nodeById(match[1]);
        var key = match[2];

        if (node && (node.kind === 'constants')) {
            var row = ((node.config || {}).rows || []).filter(function (item) { return item.key === key; })[0];

            return row ? { text: String(row.value) } : { text: '', note: t('fl_run_value_empty') };
        }

        // A derived value is worked out as a box reads it; the run's answer
        // does not hold it.
        if (node && (node.kind === 'value')) {
            return { text: '', note: t('fl_run_value_derived'), unknown: true };
        }

        var reader = thread.to ? stepOf(thread.to) : null;

        // A For each box's place, item and fields at the pass shown.
        if (node && (node.kind === 'for_each') && (key !== 'count') && (key !== 'items')) {
            return loopValueOf(stepOf(match[1]), reader, key);
        }

        var step = runStepOf(match[1], reader);

        if (!step) {
            return { text: '', note: t('fl_run_value_unreached') };
        }

        if (step.status === 'skipped') {
            return { text: '', note: t('fl_run_value_skipped') };
        }

        var value = (key === 'text') ? step.result : (((key === 'outcome') || (key === 'status')) ? step[key] : (step.outputs || {})[key]);

        if ((value === null) || (value === undefined) || (value === '')) {
            return { text: '', note: t((['done', 'failed'].indexOf(step.status) < 0) ? 'fl_run_value_pending' : 'fl_run_value_empty') };
        }

        // An outcome and a status are codes: the list of values says them in
        // words (shown), the filled field keeps what the box really read.
        if (key === 'outcome') {
            return { text: String(value), shown: OUTCOMES[value] || /^(class|arm)_/.test(value) ? outcomeText(node, value) : String(value) };
        }

        return (key === 'status') ? { text: String(value), shown: stepWord(value) } : { text: String(value) };
    }

    // A value a For each box gives the boxes of its loop at the pass the
    // reader is shown by, as ws_flow_loop_item_values() works it out from
    // the items the box kept. Items held back from this reader or cut short
    // cannot be read: named so, never empty, so no fallback is put in.
    function loopValueOf(step, reader, key) {
        var pass = reader ? (reader.pass || 0) : 0;
        var unknown = { text: '', note: t('fl_run_value_item'), unknown: true };
        var items = null;

        if (!step || !pass) {
            return step ? unknown : { text: '', note: t('fl_run_value_unreached') };
        }

        if (key === 'index') {
            return { text: String(pass) };
        }

        try {
            items = JSON.parse((step.outputs || {}).items);
        } catch (error) {
            items = null;
        }

        if (!Array.isArray(items) || (items.length < pass)) {
            return unknown;
        }

        var item = items[pass - 1];
        var value = (key === 'item') ? item : ((item && (typeof item === 'object') && !Array.isArray(item)) ? item[key] : null);

        if (typeof value === 'boolean') {
            return { text: value ? '1' : '0' };
        }

        return { text: ((value === null) || (value === undefined)) ? '' : ((typeof value === 'object') ? JSON.stringify(value) : String(value)) };
    }

    // A field as the run filled it: each value in place of its reference,
    // nothing for one the run gave none, a value of what started the run
    // named in brackets.
    function runFilled(text, threads) {
        return text.replace(VALUE_TOKEN, function (token) {
            var thread = threads.filter(function (item) { return item.token === tokenBare(token); })[0];
            var value = thread ? runValue(thread, tokenFallback(token)) : { text: '' };

            return value.unknown ? '[' + thread.label + ']' : value.text;
        });
    }

    // What a box of the run received, field by field: each thread into it
    // with its value, the field as filled once the box ran, and the field
    // as written (its template) on request. Null for a box that reads
    // nothing.
    function runReads(node) {
        var threads = dataThreads().filter(function (thread) { return thread.to === node.id; });
        var step = stepOf(node.id);
        var ran = !!step && (['running', 'waiting', 'done', 'failed'].indexOf(step.status) >= 0);
        var shown = state.runTemplates = state.runTemplates || {};

        if (!threads.length) {
            return null;
        }

        var wrap = el('div', 'wsf-run-reads mt-3');

        wrap.appendChild(el('div', 'pg-field-label', t('fl_run_values')));

        fieldTexts(node).forEach(function (item) {
            var reads = threads.filter(function (thread) { return thread.field === item.key; });
            var id = node.id + '.' + item.key;

            if (!reads.length) {
                return;
            }

            var list = el('ul', 'wsf-outline-reads list-unstyled small');

            wrap.appendChild(el('div', 'small fw-semibold', item.label));
            list.setAttribute('aria-label', item.label);
            reads.forEach(function (thread) {
                var value = runValue(thread);
                var line = el('li', toneClass(thread) + (thread.from ? '' : ' wsf-data-bad'));

                line.appendChild(K.icon(thread.from ? 'bi-arrow-return-right' : 'bi-exclamation-triangle', 'wsf-outline-read-icon'));
                line.appendChild(el('span', '', thread.label + ': '));
                line.appendChild(el('span', value.note ? 'fst-italic' : 'fg-body wsf-run-result', value.note || value.shown || value.text));
                list.appendChild(line);
            });
            wrap.appendChild(list);

            if (ran) {
                wrap.appendChild(el('div', 'small fg-secondary', t('fl_run_filled')));
                wrap.appendChild(el('p', 'small mb-1 wsf-run-result', runFilled(item.text, reads)));
            }

            var toggle = K.lookButton('pg-button pg-button-ghost pg-button-sm mb-2', t(shown[id] ? 'fl_run_template_hide' : 'fl_run_template_show'), '');

            toggle.setAttribute('aria-expanded', shown[id] ? 'true' : 'false');
            toggle.setAttribute('data-refocus', 'run-template-' + id);
            toggle.addEventListener('click', function () {
                shown[id] = !shown[id];
                state.refocus = 'run-template-' + id;
                drawSettings();
                refocus();
            });
            wrap.appendChild(toggle);

            if (shown[id]) {
                wrap.appendChild(el('p', 'small fg-secondary font-monospace mb-2 wsf-run-result', item.text));
            }
        });

        return wrap;
    }

    // The run read again drawn where it shows: the boxes in place, the
    // arrows, the outline, the side panel and the bar over the canvas.
    function drawRunViews() {
        Array.prototype.forEach.call(ui.boxes.querySelectorAll('.pgc-node[data-node]'), function (box) {
            var node = nodeById(box.getAttribute('data-node'));

            if (node) {
                fillBox(box, node);
            }
        });

        drawEdges();
        drawRunBar();
        drawOutline();
        drawSettings();
    }

    // A run read again: what changed is drawn, and told to screen readers
    // in a few words. Answers whether anything changed.
    function applyRun(run) {
        var before = state.run;
        var told = [];

        if (!before || !run || (before.id !== run.id)) {
            return false;
        }

        (run.steps || []).forEach(function (step) {
            var was = (before.steps || []).filter(function (item) { return item.node_id === step.node_id; }).pop();
            var node = nodeById(step.node_id);

            if (!was || (was.status !== step.status)) {
                told.push(t('fl_run_pair', node ? nameOf(node) : step.name, stepWord(step.status)));
            }
        });

        if (before.status !== run.status) {
            told.push(t('fl_run_pair', t('fl_run_name', run.id), runWord(run.status)));
        }

        // An assistant box's job record moves on while its box still waits.
        var changed = !!told.length || (before.can_cancel !== run.can_cancel) || (JSON.stringify(before.steps) !== JSON.stringify(run.steps))
            || (JSON.stringify(before.assist || []) !== JSON.stringify(run.assist || []));

        state.run = run;
        rememberRun(run);

        if (changed) {
            keepFocus(drawRunViews);
        }

        if (told.length) {
            announce(told.join('. '));
        }

        if (!runOpen(run)) {
            stopPoll();
        }

        return changed;
    }

    function stopPoll() {
        window.clearTimeout(state.poll.timer);
        state.poll.timer = 0;
    }

    // The next look at the run shown, none once it ended, once the server
    // refused it (pollFailed()) or while the tab is hidden (it looks again
    // when shown, bindWindow()).
    function schedulePoll(delay) {
        stopPoll();

        if (!runOpen(state.run) || (state.poll.note && state.poll.note.lost) || (document.visibilityState === 'hidden')) {
            return;
        }

        state.poll.timer = window.setTimeout(pollRun, (delay === undefined) ? state.poll.delay : delay);
    }

    // A look at another run still on its way (the run shown was changed
    // meanwhile) holds nothing up: busy names the run its look is for, and
    // only a look at the same run waits for that one's answer, which
    // schedules the next.
    function pollRun() {
        var run = state.run;

        state.poll.timer = 0;

        if (!runOpen(run) || (state.poll.busy === run.id) || (document.visibilityState === 'hidden')) {
            return;
        }

        state.poll.busy = run.id;

        K.api('ws_flow_run_get', { run_id: run.id }).then(function (data) {
            pollDone(run);

            if (!state.run || (state.run.id !== run.id)) {
                pollResume();
                return;
            }

            // Read again after looks that got no answer: their word goes
            // from the bar, which applyRun() redraws only on a change.
            var noted = !!state.poll.note;

            state.poll.note = null;

            var changed = applyRun(data.run);

            if (noted && !changed) {
                keepFocus(drawRunBar);
            }

            state.poll.delay = changed ? POLL_FIRST : Math.min(POLL_MAX, Math.round(state.poll.delay * POLL_GROW));

            if (data.due) {
                tick(false);
            }

            schedulePoll();
        }).catch(function (error) {
            pollDone(run);

            if (!state.run || (state.run.id !== run.id)) {
                pollResume();
                return;
            }

            pollFailed(error);
        });
    }

    // A look at the run shown that failed. An error api() read from the
    // server's JSON answer carries a code ('' or one): the server refused
    // the run (it went with its binned flow, its channel is no longer read,
    // the session ended or its token changed), and asking again would only
    // be refused again. The run stays as it was last read, says why, offers
    // no Cancel and is not read again. A look that got no answer (the
    // network, a server error page that is not JSON) has no code: it is
    // tried again, waiting twice as long each time, and the bar says so
    // until a look succeeds; told to screen readers once.
    function pollFailed(error) {
        if (error && (error.code !== undefined)) {
            state.poll.note = { lost: true, text: error.message || t('error_generic') };
            state.run.can_cancel = false;
            keepFocus(drawRunViews);
            announce(state.poll.note.text + ' ' + t('fl_run_lost'));
            return;
        }

        var first = !state.poll.note;

        state.poll.note = { lost: false, text: t('fl_run_unreached') };
        state.poll.delay = Math.min(POLL_FAIL_MAX, state.poll.delay * 2);

        if (first) {
            keepFocus(drawRunBar);
            announce(state.poll.note.text);
        }

        schedulePoll();
    }

    // A look at run has come back: busy is cleared only while it still names
    // that run, so a look at another run sent meanwhile keeps its mark.
    function pollDone(run) {
        if (state.poll.busy === run.id) {
            state.poll.busy = 0;
        }
    }

    // A look answered for a run no longer shown: the run shown now keeps
    // being read, should its own next look have been passed over.
    function pollResume() {
        if (!state.poll.timer && (state.poll.busy !== (state.run && state.run.id))) {
            schedulePoll();
        }
    }

    // The screen's tick carries the runs on (ws_scheduled_run()); the run
    // shown is read again once it is back. force: a task of the run was just
    // changed in the drawer, so the gap between two ticks does not hold it.
    function tick(force) {
        var now = Date.now();

        if (!force && (now - state.tickAt < TICK_GAP)) {
            return;
        }

        state.tickAt = now;
        K.api('ws_tick').catch(function () {}).then(function () {
            if (runOpen(state.run)) {
                state.poll.delay = POLL_FIRST;
                schedulePoll(0);
            }
        });
    }

    // A token for one start (ws_flow_start_token_valid(): letters, digits
    // and . _ : -, at most 56).
    function startToken() {
        var random = new Uint8Array(12);

        if (window.crypto && window.crypto.getRandomValues) {
            window.crypto.getRandomValues(random);
        } else {
            for (var i = 0; i < random.length; i++) {
                random[i] = Math.floor(Math.random() * 256);
            }
        }

        return 'canvas.' + Array.prototype.map.call(random, function (value) { return ('0' + value.toString(16)).slice(-2); }).join('');
    }

    // The optional customer of a run, asked under Run's question: a search
    // among the contacts the person reads (ws_ref_search), one picked at a
    // time. The server checks the pick again (ws_flow_run_contact_check()).
    // options: help, the line under the search; onPick(found), told of each
    // pick (the trial's record).
    function customerPicker(options) {
        var picked = { id: 0 };
        var wrap = el('div', 'wsf-run-customer');
        var id = 'wsf-run-customer-' + Date.now();
        var label = el('label', 'pg-field-label', t('fl_run_customer'));
        var input = el('input', 'pg-input pg-input-sm');
        var help = el('div', 'pg-field-help', (options && options.help) || t('fl_run_customer_help'));
        var list = el('div', 'list-group mt-1 d-none');
        var chip = el('div', 'd-flex align-items-center gap-2 mt-1 d-none');
        var serial = 0;

        label.htmlFor = id;
        input.id = id;
        input.type = 'search';
        input.autocomplete = 'off';
        help.id = id + '-help';
        input.setAttribute('aria-describedby', help.id);

        function pick(found) {
            picked.id = found ? found.id : 0;
            K.clear(chip);
            list.classList.add('d-none');
            input.value = '';
            input.classList.toggle('d-none', !!found);
            chip.classList.toggle('d-none', !found);

            if (!found) {
                input.focus();
                return;
            }

            var clear = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg');

            clear.setAttribute('aria-label', t('fl_run_customer_clear'));
            clear.title = t('fl_run_customer_clear');
            clear.addEventListener('click', function () {
                pick(null);
            });
            chip.appendChild(el('span', 'bi bi-person-vcard'));
            chip.appendChild(el('span', 'fw-semibold', found.label));
            chip.appendChild(clear);
            clear.focus();

            if (options && options.onPick) {
                options.onPick(found);
            }
        }

        input.addEventListener('input', K.debounce(function () {
            var mine = ++serial;
            var query = input.value.trim();

            if (query === '') {
                list.classList.add('d-none');
                return;
            }

            K.api('ws_ref_search', { type: 'contact', q: query }).then(function (data) {
                if (mine !== serial) {
                    return;
                }

                K.clear(list);
                (data.items || []).forEach(function (found) {
                    var item = K.button('list-group-item list-group-item-action small text-start', found.label + (found.meta ? ' · ' + found.meta : ''));

                    item.addEventListener('click', function () {
                        pick(found);
                    });
                    list.appendChild(item);
                });

                if (!list.firstChild) {
                    list.appendChild(el('div', 'list-group-item small fg-secondary', t('fl_run_customer_none')));
                }

                list.classList.remove('d-none');
            }).catch(K.fail);
        }, 250));
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                list.classList.add('d-none');
            }
        });

        [label, input, chip, list, help].forEach(function (node) {
            wrap.appendChild(node);
        });

        return { node: wrap, picked: picked };
    }

    // ── Counts: where a live flow's runs are, over its boxes ───────────

    // The days the counts are read over: ended runs are kept 30 days
    // (WS_FLOW_RUNS_KEEP), so no longer choice is offered.
    var COUNTS_DAYS = [7, 30];
    var COUNTS_FIRST = 30;
    // How often the counts shown are read again.
    var COUNTS_EVERY = 60000;

    // A box's pills from its line of ws_flow_counts (null when no run
    // reached it): runs waiting now, passes done and passes failed in the
    // days, each only when there is one; a start's passes are runs started.
    function countPills(line, start) {
        var out = [];

        if (!line) {
            return out;
        }

        [['waiting', 'amber', 'fl_counts_waiting'], ['passed', 'gray', start ? 'fl_counts_started' : 'fl_counts_passed'], ['failed', 'rose', 'fl_counts_failed']].forEach(function (item) {
            var n = +line[item[0]] || 0;

            if (n > 0) {
                out.push({ state: item[0], n: n, tone: item[1], text: item[2] });
            }
        });

        return out;
    }

    // The runs of a pill in the side panel, unless a selection took it over.
    function countShown() {
        return !!(!state.run && (state.panel === 'counts') && state.counts && state.counts.chosen && (!state.selected || state.outline));
    }

    // Counts are read by whoever reads the flow's runs, on a flow with a
    // live version, while neither a run nor a trial is shown.
    function canCount() {
        return !!(state.flow && (state.flow.version > 0) && !state.run && !state.trial && !state.embed);
    }

    // "Counts" in the bar, pressed while they are shown; beside it the days.
    function countsButton() {
        if (!canCount()) {
            return;
        }

        var on = !!(state.counts && (state.counts.flow === state.flow.id));
        var button = barButton(BAR_QUIET, '', 'bi-bar-chart');

        button.appendChild(el('span', 'd-none xl:d-inline', t('fl_counts')));
        button.title = t('fl_counts_help');
        button.setAttribute('aria-label', t('fl_counts'));
        button.setAttribute('data-refocus', 'counts');
        pressedLook(button, on);
        button.addEventListener('click', toggleCounts);
        ui.bar.appendChild(button);

        if (on) {
            ui.bar.appendChild(countsDays());
        }
    }

    // The days counted, as a segmented choice.
    function countsDays() {
        var group = el('div', 'pg-seg wsf-counts-days');

        group.setAttribute('role', 'group');
        group.setAttribute('aria-label', t('fl_counts_days'));

        COUNTS_DAYS.forEach(function (days) {
            var choice = barButton('pg-seg-item', t('fl_counts_days_n', days), '');

            choice.setAttribute('aria-pressed', (state.counts.days === days) ? 'true' : 'false');
            choice.setAttribute('data-refocus', 'counts-days-' + days);
            choice.addEventListener('click', function () {
                if (state.counts.days === days) {
                    return;
                }

                state.counts.days = days;
                state.counts.chosen = null;
                state.refocus = 'counts-days-' + days;

                if (state.panel === 'counts') {
                    state.panel = '';
                }

                drawBar();
                drawSettings();
                loadCounts();
            });
            group.appendChild(choice);
        });

        return group;
    }

    function toggleCounts() {
        if (state.counts) {
            endCounts();
            state.refocus = 'counts';
            drawBar();
            paintCountsAll();
            drawSettings();
            announce(t('fl_counts_hidden'));
            return;
        }

        state.counts = { flow: state.flow.id, days: COUNTS_FIRST, data: null, error: '', seq: 0, timer: 0, chosen: null, list: null, back: false };
        state.refocus = 'counts';
        drawBar();
        loadCounts();
    }

    // The counts put away: the timer stopped, their panel closed. Nothing
    // is drawn.
    function endCounts() {
        var counts = state.counts;

        if (!counts) {
            return;
        }

        window.clearTimeout(counts.timer);
        state.counts = null;

        if (state.panel === 'counts') {
            state.panel = '';
        }
    }

    // The counts read again (ws_flow_counts), then every COUNTS_EVERY ms
    // while they are shown; a look is skipped while the page is hidden or a
    // run or trial covers the canvas. Only the last question asked is drawn.
    function loadCounts() {
        var counts = state.counts;
        var seq;

        if (!counts) {
            return;
        }

        window.clearTimeout(counts.timer);
        counts.timer = window.setTimeout(loadCounts, COUNTS_EVERY);

        if (document.hidden || !canCount()) {
            return;
        }

        seq = ++counts.seq;
        K.api('ws_flow_counts', { flow_id: counts.flow, days: counts.days }).then(function (data) {
            if ((state.counts !== counts) || (seq !== counts.seq)) {
                return;
            }

            var lines = {};

            ((data.counts && data.counts.boxes) || []).forEach(function (line) {
                lines[line.node] = line;
            });
            counts.data = lines;
            counts.error = '';
            keepFocus(paintCountsAll);
        }).catch(function (error) {
            if ((state.counts !== counts) || (seq !== counts.seq)) {
                return;
            }

            // Kept, so the pills read last stay; said once.
            if (!counts.error) {
                counts.error = (error && error.message) || t('error_generic');
                K.fail(error);
            }
        });
    }

    function paintCountsAll() {
        if (!ui.boxes) {
            return;
        }

        Array.prototype.forEach.call(ui.boxes.querySelectorAll('.pgc-node[data-node]'), function (box) {
            var node = nodeById(box.getAttribute('data-node'));

            if (node) {
                paintCounts(box, node);
            }
        });
    }

    // The pills over a box: each a button listing its runs in the panel.
    function paintCounts(box, node) {
        var old = box.querySelector('.wsf-counts');
        var counts = state.counts;

        if (old) {
            old.remove();
        }

        if (!counts || !counts.data || !canCount() || kindOf(node).pure) {
            return;
        }

        var pills = countPills(counts.data[node.id], kindOf(node).group === 'start');

        if (!pills.length) {
            return;
        }

        var wrap = el('div', 'wsf-counts');

        pills.forEach(function (pill) {
            var label = t(pill.text, pill.n);
            var button = el('button', 'pg-pill pg-tone-' + pill.tone + ' wsf-count', label);
            var chosen = (state.panel === 'counts') && counts.chosen && (counts.chosen.node === node.id) && (counts.chosen.state === pill.state);

            button.type = 'button';
            button.setAttribute('aria-label', t('fl_counts_of', label, nameOf(node)));
            button.setAttribute('aria-pressed', chosen ? 'true' : 'false');
            button.setAttribute('data-refocus', 'count-' + node.id + '-' + pill.state);
            button.addEventListener('click', function (event) {
                event.stopPropagation();
                openCount(node, pill);
            });
            wrap.appendChild(button);
        });

        box.appendChild(wrap);
    }

    // A pill pressed: its runs in the panel, a page of 20 at a time; the
    // same pill again closes them.
    function openCount(node, pill) {
        var counts = state.counts;
        var chosen = counts.chosen;

        if (chosen && (state.panel === 'counts') && (chosen.node === node.id) && (chosen.state === pill.state)) {
            closeCount();
            return;
        }

        counts.chosen = { node: node.id, state: pill.state, n: pill.n, label: t(pill.text, pill.n), days: counts.days };
        counts.list = { items: [], next: null, loading: false, error: '' };
        state.openSeq++;
        state.panel = 'counts';
        state.selected = null;
        markSelected();
        state.refocus = 'counts-title';
        paintCountsAll();
        drawSettings();
        loadCountRuns(false);
    }

    function closeCount() {
        var chosen = state.counts ? state.counts.chosen : null;

        if (state.counts) {
            state.counts.chosen = null;
        }

        state.panel = '';
        paintCountsAll();
        state.refocus = chosen ? 'count-' + chosen.node + '-' + chosen.state : '';
        drawSettings();
    }

    // The runs of the count chosen; more: the next page.
    function loadCountRuns(more) {
        var counts = state.counts;
        var chosen = counts && counts.chosen;
        var list = counts && counts.list;

        if (!chosen || !list) {
            return;
        }

        loadRunList(list, { flow_id: counts.flow, node: chosen.node, state: chosen.state, days: chosen.days }, more, function () {
            return (state.counts === counts) && (counts.list === list) && countShown();
        });
    }

    // What a run of the list did at the box: when its Wait looks again or
    // since when it waits, when it passed or failed there.
    function countRunLine(run) {
        var at = run.at || {};

        if (at.status === 'waiting') {
            return at.wake_at ? t('fl_counts_wakes', when(at.wake_at)) : t('fl_counts_since', when(at.since));
        }

        return at.finished_at ? t((at.status === 'failed') ? 'fl_counts_failed_at' : 'fl_counts_passed_at', when(at.finished_at)) : '';
    }

    // The panel of a count: the box and the count, its runs (the record's
    // name, or the run's number when it is about nobody the person reads),
    // each opening the run; more, and all of them in Flow runs.
    function countsSide() {
        var counts = state.counts;
        var chosen = counts.chosen;
        var list = counts.list;
        var node = nodeById(chosen.node);
        var top = el('div', 'd-flex align-items-start gap-2 mb-3');
        var heading = el('div', 'flex-grow-1 min-w-0');
        var head = el('div', 'wsf-side-title', chosen.label);
        var close = K.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('fl_counts_close'));

        head.id = 'wsf-counts-title';
        head.tabIndex = -1;
        head.setAttribute('data-refocus', 'counts-title');
        heading.appendChild(el('div', 'small fg-secondary text-truncate', node ? nameOf(node) : ''));
        heading.appendChild(head);
        close.setAttribute('aria-label', t('fl_counts_close'));
        close.title = t('fl_counts_close');
        close.addEventListener('click', closeCount);
        top.appendChild(heading);
        top.appendChild(close);
        ui.side.appendChild(top);

        if (chosen.state !== 'waiting') {
            ui.side.appendChild(el('p', 'small fg-secondary mb-2', t('fl_counts_days_n', chosen.days)));
        }

        var more = sideRunList(list, head, {
            none: t('fl_counts_none'),
            more: 'pg-button pg-button-quiet pg-button-sm',
            load: loadCountRuns,
            row: function (run, item) {
                var row = el('span', 'wsf-run-item-top');
                var said = countRunLine(run);

                row.appendChild(el('span', 'fw-semibold text-truncate', run.about || t('fl_run_name', run.id)));
                row.appendChild(K.icon('bi-chevron-right', 'ms-auto fg-secondary'));
                item.appendChild(row);

                if (said) {
                    item.appendChild(el('span', 'wsf-run-item-line', said));
                }
            }
        });

        if (!list.items.length) {
            return;
        }

        var foot = el('div', 'd-flex flex-wrap align-items-center gap-2');

        if (more) {
            foot.appendChild(more);
        }

        var all = K.lookButton('pg-button pg-button-ghost pg-button-sm ms-auto', t('fl_counts_all'), 'bi-clock-history');

        all.setAttribute('data-refocus', 'counts-all');
        all.addEventListener('click', function () {
            openCountInRuns(chosen);
        });
        foot.appendChild(all);

        if (state.flow.manage && (chosen.state === 'failed')) {
            foot.appendChild(failedAgainButton(chosen.node, chosen.days));
        }

        ui.side.appendChild(foot);
    }

    // "Open all in Flow runs": the runs list narrowed to the count, with
    // the way back to every run.
    function openCountInRuns(chosen) {
        var node = nodeById(chosen.node);

        state.openSeq++;
        state.runs = { flow: state.flow.id, items: [], next: null, loading: false, error: '',
            filter: { node: chosen.node, state: chosen.state, days: chosen.days, label: (node ? nameOf(node) + ' · ' : '') + chosen.label } };
        state.counts.chosen = null;
        state.panel = 'runs';
        state.refocus = 'runs-title';
        paintCountsAll();
        loadRuns(false);
        drawBar();
        drawSettings();
    }

    // ── The trial: the draft tried from its start ──────────────────────

    // How a box of the trial is marked on the canvas and in the panel: its
    // tone (a run state's), its mark and its word.
    var TRIAL_MARKS = {
        done: ['done', 'bi-check-circle-fill', 'fl_trial_walked'],
        passed: ['skipped', 'bi-skip-forward', 'fl_trial_passed'],
        idle: ['waiting', 'bi-exclamation-triangle-fill', 'fl_trial_idle'],
        failed: ['failed', 'bi-x-octagon-fill', 'fl_trial_failed'],
        next: ['running', 'bi-arrow-right-circle', 'fl_trial_next']
    };

    // The texts of a message read as its heading in a preview.
    var TRIAL_HEADS = ['subject', 'fallback_subject', 'title'];

    // Try is the flow owner's while they edit the draft, as a box's Try
    // tab is: the server looks at every box with the owner's rights.
    function canTry() {
        return !!(state.flow && state.edit && state.flow.manage && !state.run && !state.trial && !state.embed && state.graph);
    }

    // "Try" in the bar, beside Run.
    function tryButton() {
        if (!canTry()) {
            return;
        }

        var button = barButton(BAR_QUIET, t('fl_trial'), 'bi-play-circle');

        button.title = t('fl_trial_help');
        button.setAttribute('data-refocus', 'trial');
        button.addEventListener('click', startTrial);
        ui.bar.appendChild(button);
    }

    // The bar while the draft is tried: that nothing is sent, and the way
    // back to editing it.
    function trialBar() {
        var note = el('span', 'small fw-semibold fg-primary wsf-trial-note');
        var end = barButton(BAR_FILL, t('fl_trial_end'), 'bi-x-lg');

        note.appendChild(K.icon('bi-eye', 'me-1'));
        note.appendChild(document.createTextNode(t('fl_trial_on')));
        end.setAttribute('data-refocus', 'trial-end');
        end.addEventListener('click', closeTrial);
        ui.bar.appendChild(note);
        ui.bar.appendChild(end);
    }

    // The trial begins once the draft is saved, as the server walks the
    // draft it keeps; the canvas is read-only until it ends.
    function startTrial() {
        var flow = state.flow;

        if (!canTry()) {
            return;
        }

        settle();
        flush().then(function () {
            if ((state.flow !== flow) || !canTry()) {
                return;
            }

            state.trial = { flow: flow.id, edit: state.edit, record: null, outcomes: {}, answer: null, marked: trialMarks(null, 0, []), shown: 0, busy: false, seq: 0, error: '', runs: [] };
            state.edit = false;
            state.selected = null;
            state.panel = '';
            canvas.cancel();
            ui.app.classList.add('wsf-trial', 'wsf-readonly');
            state.refocus = 'trial-title';
            drawBar();
            drawAll();
            announce(t('fl_trial_on'));
            loadTrial(0);
            loadTrialRuns();
        }).catch(K.fail);
    }

    // The trial ends without drawing anything (another flow, a run shown);
    // gives what it was, null when none was on.
    function endTrial() {
        var trial = state.trial;

        if (!trial) {
            return null;
        }

        state.trial = null;
        state.edit = trial.edit;

        if (ui.app) {
            ui.app.classList.remove('wsf-trial');
            ui.app.classList.toggle('wsf-readonly', !state.edit);
        }

        return trial;
    }

    // "End the trial": back to the draft, Try focused.
    function closeTrial() {
        if (!endTrial()) {
            return;
        }

        state.refocus = 'trial';
        drawBar();
        drawAll();
        announce(t('fl_trial_ended_note'));
    }

    // The walk asked of the server again (ws_flow_trial) with the record and
    // the outcomes chosen; `shown` steps are walked once it answers. Only
    // the last question asked is drawn.
    function loadTrial(shown) {
        var trial = state.trial;
        var seq = ++trial.seq;
        var record = trial.record || {};

        trial.busy = true;
        trial.error = '';
        keepFocus(drawTrialViews);

        K.api('ws_flow_trial', { flow_id: state.flow.id, run_id: record.run_id || 0, contact_id: record.contact_id || 0, outcomes: JSON.stringify(trial.outcomes) }).then(function (data) {
            if ((state.trial !== trial) || (seq !== trial.seq)) {
                return;
            }

            trial.busy = false;
            trial.answer = data.trial || { steps: [], skipped: [], state: 'failed' };
            trial.shown = Math.min(shown, trial.answer.steps.length);
            keepFocus(drawTrialViews);
        }).catch(function (error) {
            if ((state.trial !== trial) || (seq !== trial.seq)) {
                return;
            }

            trial.busy = false;
            trial.answer = null;
            trial.error = (error && error.message) || t('error_generic');
            keepFocus(drawTrialViews);
        });
    }

    // The flow's last five runs, offered first as the trial's record.
    function loadTrialRuns() {
        var trial = state.trial;

        if (!(state.flow.version > 0)) {
            return;
        }

        K.api('ws_flow_runs_list', { flow_id: state.flow.id, before_id: 0 }).then(function (data) {
            if (state.trial === trial) {
                trial.runs = (data.runs || []).slice(0, 5);
                keepFocus(function () { drawSettings(true); });
            }
        }).catch(function () {});
    }

    // The marks, the arrows taken and the panel as the trial now stands.
    function drawTrialViews() {
        var trial = state.trial;

        if (!trial) {
            return;
        }

        trial.marked = trialMarks(trial.answer ? trial.answer.steps : null, trial.shown, state.graph.edges);

        Array.prototype.forEach.call(ui.boxes.querySelectorAll('.pgc-node[data-node]'), function (box) {
            var node = nodeById(box.getAttribute('data-node'));

            if (node) {
                fillBox(box, node);
            }
        });

        drawEdges();
        drawSettings();
    }

    // A box as the trial left it: the tone, mark and word of its mark (a
    // condition's outcome in place of the word). paintRun() has taken the
    // last ones off.
    function paintTrial(box, node) {
        var mark = (state.trial && state.trial.marked) ? state.trial.marked.marks[node.id] : null;

        if (!mark) {
            return;
        }

        var badge = trialBadge(node, mark);

        var step = (mark.state === 'idle') ? trialStepOf(node.id) : null;
        var note = (step && step.said) || '';

        box.classList.add('wsf-run-' + TRIAL_MARKS[mark.state][0]);
        box.querySelector('.wsf-node-head').appendChild(badge);
        box.setAttribute('aria-label', box.getAttribute('aria-label') + ' ' + badge.textContent + '.' + (note ? ' ' + note : ''));

        // Why it sends nothing, under its title in place of its short line.
        if (note) {
            box.querySelector('.wsf-node-meta').textContent = note;
            box.title = [box.getAttribute('data-face'), note].join('\n');
        }
    }

    // The trial's answer for a box, null before it is walked.
    function trialStepOf(id) {
        var steps = (state.trial && state.trial.answer) ? state.trial.answer.steps : [];

        return steps.filter(function (step) { return step.node_id === id; })[0] || null;
    }

    // A trial's mark as a mark and a word, never the colour alone: a box
    // with outcomes of its own says the one it left on.
    function trialBadge(node, mark) {
        var look = TRIAL_MARKS[mark.state];
        var named = (mark.state === 'done') && mark.outcome && node && edgeNamed(node, mark.outcome);
        var badge = el('span', 'wsf-run-badge wsf-run-' + look[0]);

        badge.appendChild(K.icon(look[1]));
        badge.appendChild(document.createTextNode(named ? outcomeText(node, mark.outcome) : t(look[2])));

        return badge;
    }

    // The trial's panel: the record, then the steps walked, the one in
    // turn, Next step and To the end.
    function trialSide() {
        var trial = state.trial;
        var head = el('div', 'wsf-side-title', t('fl_trial_title'));

        head.tabIndex = -1;
        head.setAttribute('data-refocus', 'trial-title');
        ui.side.appendChild(head);
        ui.side.appendChild(el('p', 'small fg-secondary mb-4', t('fl_trial_lead')));
        ui.side.appendChild(trialRecord(trial));
        ui.side.appendChild(trialSteps(trial));
    }

    // Who the trial is about: the record chosen, the last runs' records
    // first, a contact search after them.
    function trialRecord(trial) {
        var wrap = el('section', 'wsf-trial-record mb-5');
        var current = el('div', 'd-flex align-items-center gap-2 small mb-3');
        var record = trial.record;

        wrap.appendChild(el('div', 'small fw-semibold mb-1', t('fl_trial_record')));
        current.appendChild(K.icon(record ? (record.run_id ? 'bi-clock-history' : 'bi-person-vcard') : 'bi-dash-circle'));
        current.appendChild(el('span', 'flex-grow-1 text-break', record ? record.label : t('fl_trial_record_none')));

        if (record) {
            var clear = K.lookButton('pg-button pg-button-ghost pg-button-sm', t('fl_trial_record_clear'));

            clear.setAttribute('data-refocus', 'trial-record');
            clear.addEventListener('click', function () {
                chooseRecord(null);
            });
            current.appendChild(clear);
        }

        wrap.appendChild(current);

        if (trial.runs.length) {
            var runs = el('div', 'd-flex flex-wrap gap-2 mb-3');

            runs.setAttribute('role', 'group');
            runs.setAttribute('aria-label', t('fl_trial_recent'));
            wrap.appendChild(el('div', 'small fg-secondary mb-1', t('fl_trial_recent')));
            trial.runs.forEach(function (run) {
                var label = t('fl_try_run_item', run.id, runWord(run.status));
                var pick = K.lookButton('pg-button pg-button-quiet pg-button-sm', label);

                pick.title = t('fl_run_at', when(run.started_at));
                pick.setAttribute('data-refocus', 'trial-run-' + run.id);
                pressedLook(pick, !!(record && (record.run_id === run.id)));
                pick.addEventListener('click', function () {
                    chooseRecord({ run_id: run.id, label: label });
                });
                runs.appendChild(pick);
            });
            wrap.appendChild(runs);
        }

        wrap.appendChild(customerPicker({
            help: t('fl_trial_customer_help'),
            onPick: function (found) {
                if (found) {
                    chooseRecord({ contact_id: found.id, label: found.label });
                }
            }
        }).node);

        return wrap;
    }

    // Another record starts the trial over: the outcomes chosen were for
    // the walk of the one before.
    function chooseRecord(record) {
        state.trial.record = record;
        state.trial.outcomes = {};
        state.refocus = 'trial-title';
        loadTrial(0);
    }

    // The steps walked, each in its Try's words; the one in turn named;
    // then Next step and To the end, or how the run would end.
    function trialSteps(trial) {
        var wrap = el('section', 'wsf-trial-steps');
        var answer = trial.answer;
        var steps = answer ? answer.steps : [];
        var tools = el('div', 'd-flex flex-wrap gap-2 mt-3');
        var line = el('p', 'small mb-0');

        line.setAttribute('aria-live', 'polite');
        wrap.appendChild(el('div', 'small fw-semibold mb-1', t('fl_trial_steps')));

        if (trial.error) {
            var retry = K.lookButton('pg-button pg-button-ghost pg-button-sm ms-1', t('fl_retry'));

            line.className = 'small fg-danger mb-0';
            line.textContent = trial.error;
            retry.setAttribute('data-refocus', 'trial-retry');
            retry.addEventListener('click', function () {
                loadTrial(trial.shown);
            });
            line.appendChild(retry);
            wrap.appendChild(line);

            return wrap;
        }

        if (!answer) {
            line.className = 'small fg-secondary mb-0';
            line.textContent = t('fl_trial_loading');
            wrap.appendChild(line);

            return wrap;
        }

        var list = el('ol', 'list-unstyled mb-0 wsf-trial-list');

        steps.slice(0, trial.shown).forEach(function (step, index) {
            list.appendChild(trialStep(trial, step, index));
        });

        if (trial.shown < steps.length) {
            var next = steps[trial.shown];
            var item = el('li', 'd-flex align-items-center gap-2 small fg-secondary wsf-trial-step');

            item.appendChild(trialBadge(nodeById(next.node_id), { state: 'next', outcome: '' }));
            item.appendChild(el('span', 'text-break', next.name || next.label));
            list.appendChild(item);
        }

        wrap.appendChild(list);

        var done = trial.shown >= steps.length;
        var step = K.lookButton('pg-button pg-button-fill pg-button-sm', t('fl_trial_step'), 'bi-arrow-right');
        var all = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_trial_all'), 'bi-skip-end');

        step.setAttribute('data-refocus', 'trial-step trial-again');
        all.setAttribute('data-refocus', 'trial-all trial-again');
        step.disabled = done || trial.busy;
        all.disabled = done || trial.busy;
        step.addEventListener('click', function () {
            walkTrial(trial.shown + 1);
        });
        all.addEventListener('click', function () {
            walkTrial(steps.length);
        });

        if (!done) {
            tools.appendChild(step);
            tools.appendChild(all);
        } else {
            var again = K.lookButton('pg-button pg-button-quiet pg-button-sm', t('fl_trial_again'), 'bi-arrow-counterclockwise');

            line.textContent = t('fl_trial_result', runWord(answer.state)) + ((answer.skipped || []).length ? ' ' + t('fl_trial_skipped', answer.skipped.length) : '');
            again.setAttribute('data-refocus', 'trial-again trial-step');
            again.addEventListener('click', function () {
                walkTrial(0);
            });
            wrap.appendChild(line);
            tools.appendChild(again);
        }

        wrap.appendChild(tools);

        return wrap;
    }

    // One step walked: its mark, its box's name, what it would do, why it
    // would fail, the values it lacks; the outcome a person would choose,
    // to change; Preview for a message.
    function trialStep(trial, step, index) {
        var node = nodeById(step.node_id);
        var mark = trial.marked.marks[step.node_id] || { state: (step.status === 'failed') ? 'failed' : 'done', outcome: step.outcome };
        var item = el('li', 'small mb-3 wsf-trial-step');
        var top = el('div', 'd-flex align-items-center gap-2 mb-1');

        top.appendChild(trialBadge(node, mark));
        top.appendChild(el('span', 'fw-semibold text-break', step.name || step.label));
        item.appendChild(top);

        // A message with nobody to go to says why in the warning's tone.
        if (step.said) {
            item.appendChild(el('div', (mark.state === 'idle') ? 'fg-warning text-break' : 'text-break', step.said));
        }

        if (step.refusal) {
            item.appendChild(el('div', 'fg-danger text-break', t('fl_try_fails', step.refusal)));
        }

        if ((step.empty || []).length) {
            item.appendChild(el('div', 'fg-secondary', t('fl_try_empty', step.empty.join(', '))));
        }

        if ((step.choices || []).length > 1) {
            var choice = K.select(step.choices.map(function (on) { return [on, outcomeText(node, on)]; }), step.outcome);
            var chosen = field(t('fl_trial_outcome'), choice, t('fl_trial_outcome_help'));

            chosen.classList.remove('mb-5');
            chosen.classList.add('mt-2');
            choice.setAttribute('data-refocus', 'trial-choice-' + step.node_id);
            choice.addEventListener('change', function () {
                trial.outcomes[step.node_id] = choice.value;
                state.refocus = 'trial-choice-' + step.node_id;
                loadTrial(index + 1);
            });
            item.appendChild(chosen);
        }

        if (node && (kindOf(node).group === 'message') && (step.texts || []).length) {
            var preview = K.lookButton('pg-button pg-button-ghost pg-button-sm mt-1', t('fl_trial_preview'), 'bi-envelope-open');

            preview.addEventListener('click', function () {
                previewStep(trial, step);
            });
            item.appendChild(preview);
        }

        return item;
    }

    // Next step and To the end walk on; 0 starts over. The steps walked
    // are told to screen readers.
    function walkTrial(shown) {
        var trial = state.trial;
        var steps = trial.answer ? trial.answer.steps : [];
        var from = trial.shown;

        trial.shown = Math.min(Math.max(0, shown), steps.length);
        state.refocus = (trial.shown >= steps.length) ? 'trial-again' : 'trial-step';
        keepFocus(drawTrialViews);
        announce(steps.slice(from, trial.shown).map(function (step) {
            return t('fl_run_pair', step.name || step.label, step.refusal ? t('fl_trial_failed') : t(step.idle ? 'fl_trial_idle' : 'fl_trial_walked'));
        }).join('. ') || t('fl_trial_on'));
    }

    // A message as its person would get it: its heading, then its words,
    // filled with the record's values; what only a real send knows is
    // named under it.
    function previewStep(trial, step) {
        var card = el('div', 'border rounded-4 p-4 wsf-trial-preview');

        (step.texts || []).forEach(function (text) {
            var shown = el('div', (TRIAL_HEADS.indexOf(text.key) !== -1) ? 'fw-semibold mb-2 text-break' : 'mb-2 text-break', text.text);

            shown.style.whiteSpace = 'pre-wrap';
            card.appendChild(shown);
        });

        if ((step.empty || []).length) {
            card.appendChild(el('div', 'small fg-secondary', t('fl_try_empty', step.empty.join(', '))));
        }

        K.ask(trial.record ? t('fl_trial_preview_for', step.name || step.label, trial.record.label) : t('fl_trial_preview_title', step.name || step.label), t('fl_trial_preview_close'), false, card, { info: true });
    }

    // Does a graph open tasks: a task, task_open or approval box? Run's
    // question speaks of tasks only then. Pure.
    function opensTasks(graph) {
        return ((graph && graph.nodes) || []).some(function (node) {
            return ['task', 'task_open', 'approval'].indexOf(node.kind) !== -1;
        });
    }

    // Run: asked first, then started once. A second click while it is asked
    // or sent does nothing; the token goes with the request and is kept
    // until the server answers it, so a start sent again after an answer was
    // lost gets the run the first one started instead of a second run. A
    // customer picked makes the run about them: a run for them still open
    // is answered instead of a second one. A flow that starts at a time is
    // run now through its start box (ws_flow_run_now()), asked the same way
    // and with no customer; its answer says whether Run now stays (a flow
    // that starts once has had its run).
    function startRun() {
        var flow = state.flow;

        if (state.starting || !runnable()) {
            return;
        }

        state.starting = 'ask';

        var now = timeStarted();
        var tasks = opensTasks(flow.graph);
        var customer = (FL.run_customer && !now) ? customerPicker({ help: t(tasks ? 'fl_run_customer_help' : 'fl_run_customer_help_plain') }) : null;

        K.ask(t(now ? 'fl_run_now_ask' : (tasks ? 'fl_run_ask' : 'fl_run_ask_plain'), flow.name, flow.version), t('fl_run_do'), false, customer ? customer.node : null).then(function (yes) {
            if (!yes || (state.flow !== flow)) {
                state.starting = false;
                state.refocus = 'run';
                refocus();
                return null;
            }

            if (!state.startToken || (state.startToken.flow !== flow.id)) {
                state.startToken = { flow: flow.id, value: startToken() };
            }

            state.starting = 'send';

            if (ui.runButton) {
                ui.runButton.disabled = true;
            }

            // start_token, not token: K.api() sends the CSRF token as token,
            // and a data key of that name would replace it.
            // contact_id 0: a run about nobody.
            var sent = now
                ? K.api('ws_flow_run_now', { flow_id: flow.id, start_token: state.startToken.value })
                : K.api('ws_flow_run_start', { flow_id: flow.id, start_token: state.startToken.value, contact_id: customer ? customer.picked.id : 0 });

            return sent.then(function (data) {
                state.startToken = null;
                state.starting = false;

                if (now) {
                    flow.run_now = !!data.run_now;
                }

                K.toast(data.started ? t('fl_run_started') : t('fl_run_again'), 'success');

                if (data.run && (state.flow === flow)) {
                    state.refocus = 'run-title';
                    showRun(data.run, false);
                } else if (now && !flow.run_now && (state.flow === flow)) {
                    drawBar();
                } else if (ui.runButton) {
                    ui.runButton.disabled = false;
                }
            });
        }).catch(function (error) {
            // An answer of the server ends this start; a request that got
            // none (error.field unset) keeps its token for the next click.
            if (error && (error.field !== undefined)) {
                state.startToken = null;
            }

            state.starting = false;

            if (ui.runButton) {
                ui.runButton.disabled = false;
            }

            K.fail(error);
        });
    }

    // Cancel the run is asked as any question is (K.ask()), but its way out
    // reads Keep running: a second Cancel beside Cancel the run read as the
    // same answer.
    function askCancel() {
        return K.ask(t('fl_run_cancel_ask'), t('fl_run_cancel'), true, null, { cancel: t('fl_run_keep') });
    }

    function cancelRun(control) {
        var run = state.run;

        askCancel().then(function (yes) {
            if (!yes || !state.run || (state.run.id !== run.id)) {
                state.refocus = 'run-cancel run-title';
                refocus();
                return null;
            }

            control.disabled = true;

            return K.api('ws_flow_run_cancel', { run_id: run.id }).then(function (data) {
                K.toast(t('fl_run_cancelled'), 'success');

                if (!data.run) {
                    state.refocus = 'runs-title runs';
                    closeRun('runs');
                    return;
                }

                state.refocus = 'run-title';
                applyRun(data.run);
                refocus();
            }).catch(function (error) {
                control.disabled = false;
                K.fail(error);

                // Ended meanwhile, most likely: the run as it is now.
                state.poll.delay = POLL_FIRST;
                schedulePoll(0);
            });
        });
    }

    // ── Selection and view ─────────────────────────────────────────────

    function select(selected, options) {
        var open = outlineOpen();

        // A second tap opens the settings only while its box stayed chosen.
        if (state.tap && !(selected && (selected.type === 'node') && (selected.id === state.tap.item.id))) {
            state.tap = null;
        }

        // A box chosen alone (Tab, the panel) lets several chosen go.
        if (selected && canvas.chosen().length) {
            canvas.choose([]);
        }

        state.selected = selected;
        markSelected();
        drawSettings(true);

        // An arrow chosen keeps its "+" shown.
        if (ui.edgePlus) {
            edgePlusAt(null);
        }

        // The outline draws the form of the box selected only.
        if (state.outline && !state.run && (outlineOpen() !== open)) {
            drawOutline();
        }

        if (options && options.reveal) {
            if (state.outline) {
                var item = selected && ui.outlineBox.querySelector('[data-node="' + selected.id + '"] input');

                if (item) {
                    item.focus();
                }

                return;
            }

            reveal(selected);
        }

        // A box pressed is brought out when the press ends without a move
        // (pointerRelease()), so the canvas never slides under the pointer.
        if (selected && (selected.type === 'node') && !canvas.dragging()) {
            clearCard(nodeById(selected.id));
        }

        if (options && options.focus) {
            focusSelected();
        }
    }

    // A chosen box under the card over the canvas's right edge: the canvas
    // moved left until the box sits in the free part beside the card.
    function clearCard(node) {
        if (!node || state.embed || state.outline || !ui.app || !ui.app.classList.contains('wsf-side-open')
            || (window.getComputedStyle(ui.side).position !== 'absolute')) {
            return;
        }

        var port = ui.viewport.getBoundingClientRect();
        var v = state.view;
        var left = node.x * v.k + v.x;
        var shift = clearOfCard(left, left + BOX_W * v.k, ui.side.getBoundingClientRect().left - port.left - CARD_GAP, CARD_GAP);

        if (shift) {
            v.x -= shift;
            applyView();
        }
    }

    // How far the canvas moves left so a box from left to right (px in the
    // viewport) ends before free, the card's edge less its gap; never so far
    // that the box passes the margin at the left edge. 0 when it is clear.
    function clearOfCard(left, right, free, margin) {
        if (right <= free) {
            return 0;
        }

        return Math.max(0, Math.min(right - free, left - margin));
    }

    function focusSelected() {
        var selected = state.selected;

        if (!selected || state.outline || (selected.type !== 'node')) {
            return;
        }

        var target = ui.boxes.querySelector('[data-node="' + selected.id + '"]');

        if (target && (document.activeElement !== target)) {
            target.focus({ preventScroll: true });
        }
    }

    // The selected box brought into sight when it is outside the viewport.
    function reveal(selected) {
        var item = null;

        if (selected && (selected.type === 'node')) {
            item = nodeById(selected.id);
        } else if (selected && (selected.type === 'edge') && state.graph.edges[selected.id]) {
            item = nodeById(state.graph.edges[selected.id].from);
        }

        if (!item) {
            return;
        }

        canvasView.reveal(item);
    }

    // The canvas (create() of the core): pan and zoom on state.view, which
    // fit(), a pinch and the run view put a new view in; its boxes, arrows,
    // box moves and arrows drawn from a port; the pointer and the keys, with
    // the flow's own drag (a data thread) and keys in the hooks below.
    var canvasAdapter = {
        ui: ui,
        // The kit's t() is lent when the screen starts, after this runs.
        text: function () {
            return t.apply(null, arguments);
        },
        boxRole: function () {
            return t('fl_box');
        },
        item: nodeById,
        size: function () {
            return { w: BOX_W, h: BOX_H };
        },
        // A flow laid out top to bottom: arrows from a box's foot to the
        // next box's head.
        down: laidDown,
        editable: function () {
            return !!state.edit;
        },
        coord: coord,
        select: function (selected) {
            select(selected);
        },
        // A box moved may change which box is the last.
        placed: function (node) {
            if (ui.flag && (node !== ui.flag)) {
                placeFlag();
            }
        },
        edges: function () {
            drawEdges();
        },
        moved: function () {
            changed(false, true);
            drawSeveral();
        },
        // Several boxes chosen together; none in an embedded drawing (embed()).
        several: severalChosen,
        canConnect: canConnect,
        connected: arrowDrawn,
        dropped: arrowDropped,
        view: function (next) {
            if (next) {
                state.view = next;
            }

            mapLater();

            return state.view;
        },
        items: function () {
            return state.graph ? state.graph.nodes : [];
        },
        // Fit leaves the boxes beside the side card (a run's, a trial's, the
        // chosen box's) where it lies over the canvas: opened, a run's
        // waiting box was fitted under its card.
        covered: function (rect) {
            var side = (ui.side && !state.outline) ? ui.side.getBoundingClientRect() : null;

            if (!side || !side.width || !side.height || (side.left <= rect.left) || (side.left >= rect.right) || (side.bottom <= rect.top) || (side.top >= rect.bottom)) {
                return null;
            }

            return { right: rect.right - side.left + 16 };
        },
        // A link on a box (the task of a waiting box) and the last run's
        // flag keep their own clicks and keys (Enter follows the link,
        // opens the fold).
        ownClicks: '.pgc-node a[href], .wsf-counts button, .wsf-flag-canvas, .wsf-edge-plus, .wsf-several, .wsf-note-text, .wsf-note button, .wsf-frame-head input, .wsf-frame-head button',
        press: pointerPress,
        move: pointerDrag,
        release: pointerRelease,
        cancel: dropDrag,
        key: canvasKey
    };
    var canvas = G.create(canvasAdapter);
    var canvasView = canvas.view;
    var applyView = canvasView.apply;
    var zoomAt = canvasView.zoomAt;
    var zoomBy = canvasView.zoomBy;
    var fit = canvasView.fit;
    var canvasPoint = canvasView.point;

    // ── Pointer and keyboard ───────────────────────────────────────────

    function bindCanvas() {
        var viewport = ui.viewport;

        canvas.bind();

        // A box pointed at shows its data threads (pointThreads()).
        ui.boxes.addEventListener('pointerover', function (event) {
            var box = event.target.closest ? event.target.closest('.pgc-node[data-node]') : null;

            pointThreads(box ? box.getAttribute('data-node') : '');
        });

        // An arrow pointed at shows its "+" at its middle (edgePlusAt())
        // once the pointer rests on it a moment: a pointer crossing arrows
        // or pressing one at once to choose it gets no "+" in its way.
        ui.svg.addEventListener('pointerover', function (event) {
            var edge = event.target.closest ? event.target.closest('.pgc-edge[data-edge]') : null;

            if (edge && !canvas.dragging()) {
                window.clearTimeout(ui.plusTimer);
                ui.plusTimer = window.setTimeout(function () {
                    if (!canvas.dragging()) {
                        edgePlusAt(parseInt(edge.getAttribute('data-edge'), 10));
                    }
                }, PLUS_REST);
            }
        });

        ui.svg.addEventListener('pointerout', function (event) {
            if (event.relatedTarget !== ui.edgePlus) {
                edgePlusLater();
            }
        });

        ui.boxes.addEventListener('pointerout', function (event) {
            var to = event.relatedTarget;

            if (!to || !to.closest || !to.closest('.pgc-node[data-node]')) {
                pointThreads('');
            }
        });

        viewport.addEventListener('dragover', function (event) {
            if (state.edit) {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'copy';
            }
        });

        viewport.addEventListener('drop', function (event) {
            var data = event.dataTransfer.getData('text/plain') || '';

            if (!state.edit || (data.indexOf('wsf:') !== 0)) {
                return;
            }

            event.preventDefault();

            var kind = data.slice(4);
            var point = canvasPoint(event.clientX, event.clientY);

            if (KINDS[kind]) {
                addItem(kind, { x: coord(point.x - BOX_W / 2), y: coord(point.y - BOX_H / 2) });
            }
        });

        viewport.addEventListener('focusin', function (event) {
            var box = event.target.closest('[data-node]');

            // Close in the right panel gives the box the focus without
            // choosing it again.
            if (state.closing) {
                state.closing = false;
                return;
            }

            if (box && !canvas.dragging()) {
                var selected = { type: 'node', id: box.getAttribute('data-node') };

                if (!state.selected || (state.selected.type !== selected.type) || (state.selected.id !== selected.id)) {
                    select(selected);
                }
            }
        });
    }

    // A pointer down on the canvas (press() of the core): a data thread
    // pressed or drawn; 'pan' for Space and the middle button; a box, its
    // port, an arrow and the empty canvas are the core's. False when a
    // thread waiting for its field was put in the field pressed.
    function pointerPress(event, drag, space) {
        var target = event.target;
        var box = target.closest('.pgc-node[data-node]');
        var wire = target.closest('[data-thread]');
        var dot = target.closest('.wsf-data-live');
        var bind = target.closest('[data-bind]');
        var ring = dot ? dot.querySelector('.wsf-data-ring').getBoundingClientRect() : null;

        // A thread waiting for its field: a lit field takes it, anything
        // else lets it go.
        if (state.binding && bind && !space && (event.button !== 1)) {
            var place = bind.getAttribute('data-bind').split(' ');

            bindValue(state.binding.from, state.binding.token, place[0], place[1]);
            endBinding();
            event.preventDefault();
            return false;
        }

        if (state.binding && !(dot && (dot.getAttribute('data-node') === state.binding.from) && (dot.getAttribute('data-token') === state.binding.token))) {
            endBinding();
        }

        var plus = target.closest('.wsf-out-plus');

        // The box's problem mark: a press that does not move goes to the
        // field of its first problem (pointerRelease()).
        drag.warn = !!(box && target.closest('.wsf-node-warn'));

        if (space || (event.button === 1)) {
            drag.kind = 'pan';
        } else if (plus && addable() && nodeById(plus.getAttribute('data-plus-node'))) {
            // A box's "+": pulled, the core's arrow from that box on the
            // outcome it stands for (its port); not moved, its add list.
            drag.kind = 'plus';
            drag.from = nodeById(plus.getAttribute('data-plus-node'));
            drag.port = plus.getAttribute('data-plus-on');
            drag.plus = plus;
            event.preventDefault();
        } else if (dot) {
            drag.kind = 'thread';
            drag.from = nodeById(dot.getAttribute('data-node'));
            drag.token = dot.getAttribute('data-token');
            drag.start = canvasPoint(ring.left + ring.width / 2, ring.bottom);
            event.preventDefault();

            if (!state.selected || (state.selected.type !== 'node') || (state.selected.id !== drag.from.id)) {
                select({ type: 'node', id: drag.from.id });
            }

            if (box) {
                box.focus({ preventScroll: true });
            }
        } else if (wire && !box) {
            drag.kind = 'none';
            select({ type: 'thread', id: wire.getAttribute('data-thread') });
            ui.viewport.focus({ preventScroll: true });
        } else {
            decorPress(event, drag);
        }

        return true;
    }

    // A thread drawn (move() of the core); a note or frame moved.
    function pointerDrag(event, drag) {
        if (drag.kind === 'plus') {
            // Past the core's 4 px: from now on the core's arrow being
            // drawn, its next move draws it.
            drag.kind = 'connect';
            return;
        }

        if (decorDrag(event, drag)) {
            return;
        }

        if (drag.kind === 'thread') {
            if (!state.binding && !startBinding(drag.from.id, drag.token, true)) {
                canvas.hold(null);
                return;
            }

            var end = canvasPoint(event.clientX, event.clientY);
            var hit = document.elementFromPoint(event.clientX, event.clientY);
            var hot = hit && hit.closest ? hit.closest('[data-bind]') : null;

            ui.temp.setAttribute('d', hangingPath(drag.start.x, drag.start.y, end.x, end.y));
            ui.temp.classList.add('wsf-temp-thread');
            ui.temp.classList.remove('pgc-hidden');
            Array.prototype.forEach.call(ui.boxes.querySelectorAll('.wsf-data-target.wsf-data-hot'), function (node) { node.classList.remove('wsf-data-hot'); });

            if (hot) {
                hot.classList.add('wsf-data-hot');
            }
        }
    }

    // The drag's pointer up (release() of the core).
    function pointerRelease(event, drag) {
        if (drag.kind === 'plus') {
            // The captured pointer sends its click to the canvas, not to
            // the "+": the press that did not move opens the add list here.
            if (event.type === 'pointerup') {
                drag.plus.click();
            }

            return;
        }

        if (decorRelease(drag)) {
            return;
        }

        if (drag.kind === 'thread') {
            ui.temp.classList.add('pgc-hidden');
            ui.temp.classList.remove('wsf-temp-thread');

            if (drag.moved) {
                var hit = document.elementFromPoint(event.clientX, event.clientY);
                var into = hit && hit.closest ? hit.closest('[data-bind]') : null;

                if (into && state.binding && (event.type === 'pointerup')) {
                    var place = into.getAttribute('data-bind').split(' ');

                    bindValue(drag.from.id, drag.token, place[0], place[1]);
                }

                endBinding();
            } else {
                // The second tap on a dot (the captured pointer sends no
                // dblclick) starts the thread; the next tap on a field ends it.
                var at = Date.now();

                if (state.dotTap && (state.dotTap.token === drag.token) && (state.dotTap.from === drag.from.id) && (at - state.dotTap.time < 450)) {
                    state.dotTap = null;
                    startBinding(drag.from.id, drag.token);
                } else {
                    state.dotTap = { from: drag.from.id, token: drag.token, time: at };
                }
            }

            return;
        }

        if (drag.item && !drag.moved && drag.warn && fieldProblems(drag.item.id).length) {
            state.tap = null;
            goToProblem(fieldProblems(drag.item.id)[0]);
            return;
        }

        if (drag.item && !drag.moved) {
            clearCard(drag.item);

            // A second tap on the same box opens its settings (the captured
            // pointer sends no dblclick to the box itself).
            var now = Date.now();

            if (state.tap && (state.tap.item === drag.item) && (now - state.tap.time < 450)) {
                state.tap = null;
                focusField();
            } else {
                state.tap = { item: drag.item, time: now };
            }
        } else if (drag.empty && !drag.moved && state.selected) {
            select(null);
            ui.viewport.focus({ preventScroll: true });
        }
    }

    // An arrow drawn from a box's port released on a box (connected() of
    // the core): the box the arrow leaves is selected, whether or not the
    // arrow may go there (itself, the start, an arrow already drawn), so
    // its highlight and settings show what the keys now act on.
    function arrowDrawn(from, to, on) {
        state.selected = { type: 'node', id: from.id };

        if (!connect(from, to, on)) {
            markSelected();
            drawSettings();
        }

        // An arrow that leads back is chosen, its count's field in focus.
        if (state.selected.type === 'edge') {
            refocus();
            return;
        }

        focusSelected();
    }

    // A drag cut short (cancel() of the core: Esc, a second finger): a
    // thread being drawn is dropped; the core put back a box being moved.
    function dropDrag() {
        ui.temp.classList.remove('wsf-temp-thread');
        endBinding();
    }

    // Enter: the first field of what is selected; in a run, its task, or
    // else how it went.
    function focusField() {
        if (state.embed) {
            return;
        }

        if (state.run) {
            state.refocus = 'step-task step';
            refocus();
            return;
        }

        // Enter on a box: its Settings tab's first field.
        if (state.sideTab !== 'settings') {
            state.sideTab = 'settings';
            drawSettings();
        }

        var field = ui.side.querySelector('.wsf-side-panel input, .wsf-side-panel textarea, .wsf-side-panel select, input, textarea, select');

        if (field && !state.outline) {
            field.focus();
        }
    }

    // A key on the canvas (key() of the core, before its own: arrows that
    // move nothing pan, + and − zoom, 0 fits).
    function canvasKey(event) {
        var key = event.key;
        var step = event.shiftKey ? GRID * 4 : GRID;
        var selected = state.selected;
        var handled = true;

        // A key between two taps on a box (C and its dialog) makes them two
        // clicks, not the double tap that opens the box's settings.
        state.tap = null;

        // A drawing embedded elsewhere is read only: its keys are the
        // core's (pan, zoom, fit), and Esc lets the box selected go.
        if (state.embed) {
            if ((key === 'Escape') && selected) {
                select(null);
                ui.viewport.focus({ preventScroll: true });
                return true;
            }

            return false;
        }

        var several = canvas.chosen().length > 1;
        var copyKey = (event.ctrlKey || event.metaKey) && !event.shiftKey ? key.toLowerCase() : '';

        if (copyKey === 'c') {
            handled = copyBoxes();
        } else if (copyKey === 'v') {
            handled = pasteBoxes();
        } else if (copyKey === 'd') {
            duplicateBoxes();
        } else if (several && ((key === 'ArrowLeft') || (key === 'ArrowRight') || (key === 'ArrowUp') || (key === 'ArrowDown')) && addable()) {
            moveSeveral((key === 'ArrowLeft') ? -step : (key === 'ArrowRight') ? step : 0, (key === 'ArrowUp') ? -step : (key === 'ArrowDown') ? step : 0);
        } else if (several && ((key === 'Delete') || (key === 'Backspace'))) {
            removeSeveral();
        } else if (((key === 'ArrowLeft') || (key === 'ArrowRight') || (key === 'ArrowUp') || (key === 'ArrowDown'))
            && selected && (selected.type === 'node') && state.edit && !event.ctrlKey && !event.metaKey) {
            moveSelected((key === 'ArrowLeft') ? -step : (key === 'ArrowRight') ? step : 0, (key === 'ArrowUp') ? -step : (key === 'ArrowDown') ? step : 0);
        } else if ((key === 'Delete') || (key === 'Backspace')) {
            removeSelected();
        } else if (((key === 'c') || (key === 'C')) && !event.ctrlKey && !event.metaKey && selected && (selected.type === 'node')) {
            askConnect(nodeById(selected.id));
        } else if (((key === 'v') || (key === 'V')) && !event.ctrlKey && !event.metaKey && selected && (selected.type === 'node')) {
            askBind(nodeById(selected.id));
        } else if (((key === 'a') || (key === 'A')) && !event.ctrlKey && !event.metaKey && addAtSelected()) {
            // The add list opened at the box or arrow chosen.
        } else if ((key === '/') && searchBoxes()) {
            // The search of the add list, or of the list beside the rail.
        } else if ((key === 'Escape') && state.binding) {
            endBinding();
        } else if ((key === 'Enter') && selected) {
            focusField();
        } else if ((key === 'Escape') && (canvas.dragging() || selected)) {
            canvas.cancel();
            select(null);
            ui.viewport.focus({ preventScroll: true });
        } else {
            handled = false;
        }

        return handled;
    }

    function bindWindow() {
        if (windowBound) {
            return;
        }

        windowBound = true;

        // Space held on the canvas is the core's (create()).
        document.addEventListener('keydown', function (event) {
            if (!state.screen) {
                return;
            }

            if ((event.ctrlKey || event.metaKey) && ((event.key === 's') || (event.key === 'S')) && drafting()) {
                event.preventDefault();
                save();
            }

            // Ctrl+Z, Ctrl+Y and Ctrl+Shift+Z on the screen; a text field
            // keeps the browser's own undo, a dialog over it its keys.
            var redo = (event.key === 'y') || (event.key === 'Y') || (((event.key === 'z') || (event.key === 'Z')) && event.shiftKey);

            if ((event.ctrlKey || event.metaKey) && !event.altKey && (redo || (event.key === 'z') || (event.key === 'Z')) && !typing(event.target)
                && ((event.target === document.body) || ui.root.contains(event.target)) && !state.section && ui.gallery.classList.contains('d-none') && undoable(!redo)) {
                event.preventDefault();
                undo(!redo);
            }
        });

        window.addEventListener('blur', function () {
            if (state.screen && state.dirty) {
                save();
            }
        });

        // A hidden tab saves what is on its way and stops looking at the run
        // shown; shown again, it looks at once.
        document.addEventListener('visibilitychange', function () {
            if (!state.screen) {
                return;
            }

            if (document.visibilityState === 'hidden') {
                saveOnLeave(false);
                stopPoll();
                scheduleFlagLook();
            } else if (runOpen(state.run)) {
                state.poll.delay = POLL_FIRST;
                schedulePoll(0);
            } else {
                scheduleFlagLook(0);
            }
        });

        window.addEventListener('pagehide', function () {
            if (state.screen) {
                saveOnLeave(true);
            }
        });

        window.addEventListener('beforeunload', function (event) {
            if (!state.screen || !drafting() || !state.flow) {
                return;
            }

            // After a failed save or against a newer draft the person is
            // asked first; pagehide sends the last changes if they leave.
            if (!state.saveError && !state.conflict) {
                saveOnLeave(true);
            }

            // Changes that are not on their way (a failed save, a newer
            // draft, a draft too large to send as the page closes) are not
            // lost silently.
            if (state.dirty || state.saveError || state.conflict) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
    }

    // ── Embedded read-only drawing ─────────────────────────────────────

    // A flow drawn read-only in another place of the Workspace (a flow
    // draft's card in a channel) by this canvas: the stage and its zoom
    // buttons only, no toolbar, palette, side panel, outline or run bar,
    // nothing saved, none of the screen's document keys; the boxes, arrows,
    // meta lines, data rows and threads as the canvas draws them, the
    // threads always shown, the view fitted to the flow. The state is the
    // canvas's own, so one drawing lives at a time: a second embed() ends
    // the first, whose host shows again what it showed before, and none is
    // drawn while the Flows screen runs on the page. boot:
    //   graph     the graph at its places ({ nodes, edges }); a node may
    //             carry said and failed (its dry run) and mark
    //   mark      [{ id, mark: 'added' | 'changed' }] (ws_flow_patch_marks())
    //   tries     { <box id>: { said, failed } } (ws_flow_card_tries())
    //   config    the drawing's config (ws_flow_js_config()'s part), when
    //             the page's own has no flows
    //   strings   texts beside the page's own
    //   people    the team, for the boxes that name people
    //   channels  the channels the person reads, for the boxes that name
    //             one (a post, approval or check-in box)
    //   departments the departments, for the boxes that assign to one
    //   onSelect  called with the box picked (embedNode()), null for none
    //   onClose   called once the drawing is gone
    // Returns { destroy(), fit(), select(id) }, null when it cannot draw.
    function embed(host, boot) {
        var kit = window.PGWsKit;

        if (!host || !kit || state.screen) {
            return null;
        }

        if (state.embed) {
            state.embed.destroy();
        }

        boot = boot || {};
        K = kit;
        CFG = K.cfg || {};
        FL = boot.config || CFG.flows || {};
        BOOT = { people: boot.people || [], channels: boot.channels || [], departments: boot.departments || [] };
        el = K.el;
        t = embedText(boot.strings);

        var source = boot.graph || {};
        var shown = Array.prototype.slice.call(host.childNodes);
        var wrap = el('div', 'wsf-embed wsf-readonly');
        var instance = {
            picked: '',
            onSelect: (typeof boot.onSelect === 'function') ? boot.onSelect : null,
            destroy: function () {
                if (state.embed !== instance) {
                    return;
                }

                canvas.destroy();
                wrap.remove();
                shown.forEach(function (node) {
                    host.appendChild(node);
                });
                state.embed = null;
                canvasAdapter.several = severalChosen;
                state.graph = null;
                state.tries = null;
                state.marks = null;
                state.selected = null;
                Object.keys(ui).forEach(function (key) {
                    delete ui[key];
                });

                if (typeof boot.onClose === 'function') {
                    boot.onClose();
                }
            },
            fit: function () {
                if (state.embed === instance) {
                    fit();
                }
            },
            select: function (id) {
                if (state.embed === instance) {
                    select((id && nodeById(String(id))) ? { type: 'node', id: String(id) } : null, { reveal: true });
                }
            }
        };

        state.graph = graphOf(source);
        state.tries = embedTries(source, boot.tries);
        state.marks = embedMarks(source, boot.mark);
        state.flow = null;
        state.edit = false;
        state.run = null;
        state.stash = null;
        state.problems = [];
        state.warnings = [];
        state.selected = null;
        state.binding = null;
        state.outline = false;
        state.threads = false;
        state.view = { x: 40, y: 40, k: 1 };
        state.embed = instance;
        canvasAdapter.several = null;

        Object.keys(ui).forEach(function (key) {
            delete ui[key];
        });

        shown.forEach(function (node) {
            node.remove();
        });

        // The arrowheads the screen sets on .wsf-app, which an embed is not.
        wrap.style.position = 'relative';
        wrap.style.height = '100%';
        wrap.style.setProperty('--pgc-marker', 'url(#wsf-arrow)');
        wrap.style.setProperty('--pgc-marker-on', 'url(#wsf-arrow-on)');
        ui.root = wrap;
        layoutStage();
        ui.live = el('div', 'visually-hidden');
        ui.live.setAttribute('aria-live', 'polite');
        wrap.appendChild(ui.stage);
        wrap.appendChild(ui.live);
        host.appendChild(wrap);

        // The wheel is the drawing's only while it has the focus (a click on
        // it, Tab into it): until then it scrolls the page around it, so a
        // channel scrolls past a card nobody opened. A press gives the focus.
        wrap.addEventListener('wheel', function (event) {
            if (!wrap.contains(document.activeElement)) {
                event.stopPropagation();
            }
        }, { capture: true });
        wrap.addEventListener('pointerdown', function () {
            if (!wrap.contains(document.activeElement)) {
                ui.viewport.focus({ preventScroll: true });
            }
        }, { capture: true });

        bindCanvas();
        applyView();
        drawCanvas();
        fit();

        return instance;
    }

    // The page's texts, with the boot's beside them.
    function embedText(strings) {
        if (!strings) {
            return K.t;
        }

        return function (key) {
            if (!Object.prototype.hasOwnProperty.call(strings, key)) {
                return K.t.apply(null, arguments);
            }

            var text = String(strings[key]);

            Array.prototype.slice.call(arguments, 1).forEach(function (value, index) {
                text = text.split('{' + (index + 1) + '}').join(String(value));
                // {s1}: the English plural's ending beside the count {1}.
                text = text.split('{s' + (index + 1) + '}').join((String(value) === '1') ? '' : 's');
            });

            return text;
        };
    }

    // Each box's dry run by its id: the boot's tries, else what its node
    // carries.
    function embedTries(source, given) {
        var tries = {};
        var keep = function (id, tried) {
            if (tried && ((tried.said !== undefined && tried.said !== '') || tried.failed)) {
                tries[String(id)] = { said: String(tried.said || ''), failed: !!tried.failed };
            }
        };

        (source.nodes || []).forEach(function (node) {
            if (node && (node.id !== undefined)) {
                keep(node.id, node);
            }
        });

        Object.keys(given || {}).forEach(function (id) {
            keep(id, given[id]);
        });

        return tries;
    }

    // The boxes a patch added or changed, as marksOf() gives them on the
    // screen; null when none.
    function embedMarks(source, given) {
        var marks = { change: 0, boxes: {}, order: [] };
        var keep = function (id, mark) {
            if ((mark !== 'added') && (mark !== 'changed')) {
                return;
            }

            id = String(id);

            if (!marks.boxes[id]) {
                marks.order.push(id);
            }

            marks.boxes[id] = mark;
        };

        (source.nodes || []).forEach(function (node) {
            if (node && (node.id !== undefined)) {
                keep(node.id, node.mark);
            }
        });

        (Array.isArray(given) ? given : []).forEach(function (item) {
            if (item && (item.id !== undefined)) {
                keep(item.id, item.mark);
            }
        });

        return marks.order.length ? marks : null;
    }

    // The box picked, told to the embed's owner once per change of box.
    function embedSelected() {
        var instance = state.embed;
        var selected = state.selected;
        var node = (selected && (selected.type === 'node')) ? nodeById(selected.id) : null;
        var id = node ? node.id : '';

        if (instance.picked === id) {
            return;
        }

        instance.picked = id;

        if (instance.onSelect) {
            instance.onSelect(node ? embedNode(node) : null);
        }
    }

    // A box as the embed's owner hears of it: its graph fields, its name
    // and kind as the canvas shows them, its mark and its dry run.
    function embedNode(node) {
        var tried = (state.tries && state.tries[node.id]) || null;

        return {
            id: node.id,
            kind: node.kind,
            label: node.label,
            config: JSON.parse(JSON.stringify(node.config || {})),
            name: nameOf(node),
            kindName: t(kindOf(node).name),
            mark: markOf(node.id),
            said: tried ? tried.said : '',
            failed: !!(tried && tried.failed)
        };
    }

    // ── A box's settings outside the canvas ────────────────────────────

    // boxForm() draws one box's settings (nodeForm()) in another screen,
    // such as the quick setup dialog, so a field is described once. The
    // field code reads this file's state, ui, K, FL and BOOT, so a form has
    // its own of each, swapped in while it is drawn and while one of its
    // listeners runs (formScope()): an editor mounted beside it keeps its
    // own. Its state's form hands drawSettings() and changed() to the form.
    // The try and web address fields, the only ones that answer later, are
    // not drawn in it (settingsOnly, no start box).
    var formScoped = null;

    function formScope(scope, fn, self, args) {
        if (formScoped === scope) {
            return fn.apply(self, args);
        }

        var saved = { scoped: formScoped, state: state, ui: ui, K: K, CFG: CFG, FL: FL, BOOT: BOOT, t: t, el: el, add: EventTarget.prototype.addEventListener };
        var add = saved.add;

        formScoped = scope;
        state = scope.state;
        ui = scope.ui;
        K = scope.K;
        CFG = scope.CFG;
        FL = scope.FL;
        BOOT = scope.BOOT;
        t = scope.t;
        el = scope.el;
        // A listener added while the form is drawn runs in its scope too.
        EventTarget.prototype.addEventListener = function (type, listener, options) {
            var own = (typeof listener === 'function') ? function () { return formScope(scope, listener, this, arguments); } : listener;

            return add.call(this, type, own, options);
        };

        try {
            return fn.apply(self, args);
        } finally {
            EventTarget.prototype.addEventListener = saved.add;
            formScoped = saved.scoped;
            state = saved.state;
            ui = saved.ui;
            K = saved.K;
            CFG = saved.CFG;
            FL = saved.FL;
            BOOT = saved.BOOT;
            t = saved.t;
            el = saved.el;
        }
    }

    // The kit and lists a form outside the canvas reads: the editor's when
    // one is mounted, else the kit's and those given.
    function formBoot(boot) {
        var kit = window.PGWsKit;
        var given = boot || {};
        var cfg = kit.cfg || {};

        return {
            K: kit,
            CFG: cfg,
            FL: given.config || cfg.flows || {},
            // Every list a box's form reads: the task boxes' Priority list
            // was empty without the priorities.
            BOOT: { people: given.people || BOOT.people || [], channels: given.channels || BOOT.channels || [], departments: given.departments || BOOT.departments || [],
                priorities: given.priorities || BOOT.priorities || {}, me: given.me || BOOT.me || null },
            t: kit.t,
            el: kit.el
        };
    }

    // One box's settings drawn into host. options:
    //   graph     the graph the box is in ({ nodes, edges }), whose earlier
    //             boxes give the values it may write in; changed in place
    //   node      the box's id
    //   brief     an assistant's job as a ready setup brings it: only what
    //             it should do and where it reports (assistBrief())
    //   flows     the flows a box may start (state.flows' shape), else the
    //             editor's list
    //   boot      people, channels, departments, config, else the editor's
    //   onChange  called with the box after each change of its settings
    // Returns { node, redraw(), destroy() }, null without the kit or the box.
    function boxForm(host, options) {
        options = options || {};

        if (!host || !window.PGWsKit || !options.graph || !Array.isArray(options.graph.nodes)) {
            return null;
        }

        var node = options.graph.nodes.filter(function (item) { return item.id === options.node; })[0];

        if (!node) {
            return null;
        }

        var scope = formBoot(options.boot);
        var form = {
            draw: function () { draw(); },
            changed: function () {
                if (typeof options.onChange === 'function') {
                    options.onChange(node);
                }
            }
        };

        node.config = (node.config && (typeof node.config === 'object') && !Array.isArray(node.config)) ? node.config : {};
        options.graph.edges = Array.isArray(options.graph.edges) ? options.graph.edges : [];
        scope.ui = { root: host, side: host, outlineBox: document.createElement('div') };
        scope.state = {
            graph: options.graph,
            edit: true,
            flow: { id: 0, manage: true, channel_id: 0 },
            flows: options.flows || (state.flows || []).slice(),
            selected: { type: 'node', id: node.id },
            outline: false,
            refocus: '',
            form: form
        };

        // The focus stays on the control it was on (by its data-refocus, or
        // its place among the form's controls) when the form is drawn again.
        function draw() {
            var controls = function () { return Array.prototype.slice.call(host.querySelectorAll('input, select, textarea, button, [contenteditable="true"]')); };
            var at = host.contains(document.activeElement) ? controls().indexOf(document.activeElement) : -1;

            formScope(scope, function () {
                K.clear(host);
                host.appendChild(options.brief ? assistBrief(node) : nodeForm(node, true));

                if (state.refocus) {
                    refocus();
                } else if (at !== -1) {
                    var same = controls()[at];

                    if (same && !same.disabled) {
                        same.focus();
                    }
                }
            });
        }

        draw();

        return {
            node: node,
            redraw: draw,
            destroy: function () {
                scope.state.form = null;
                host.textContent = '';
            }
        };
    }

    // A kind as the canvas shows it: its name, group (its colour) and the
    // outcome a new arrow leaves it on; null for none.
    function boxKind(kind) {
        var info = KINDS[kind];

        return info ? { kind: kind, name: (t || window.PGWsKit.t)(info.name), group: info.group, out: info.out[0] || '' } : null;
    }

    // A new box's settings as the palette gives them, in a graph's context
    // (the loop an End for each box closes); boot as boxForm()'s.
    function boxConfig(kind, graph, boot) {
        if (!KINDS[kind] || !window.PGWsKit) {
            return {};
        }

        var scope = formBoot(boot);

        scope.ui = {};
        scope.state = { graph: graph || { nodes: [], edges: [] }, edit: true, flow: { id: 0, manage: true, channel_id: 0 }, flows: [], form: { draw: function () {}, changed: function () {} } };

        return formScope(scope, function () {
            return JSON.parse(JSON.stringify(newConfig(kind) || {}));
        });
    }

    // Whether the palette offers a kind to this person on this site (an
    // MCP box with a server, a row box with a table, Pinegrap AI set up).
    function boxOffered(kind, boot) {
        if (!window.PGWsKit) {
            return false;
        }

        var scope = formBoot(boot);

        scope.ui = {};
        scope.state = { graph: { nodes: [], edges: [] }, edit: true, flow: null, flows: [], form: null };

        return formScope(scope, function () {
            return paletteItems().some(function (item) { return item[0] === kind; });
        });
    }

    // What a box does in a few words, as the canvas writes it under its
    // name (metaOf()); graph the one the box is in, whose boxes name the
    // values it reads, boot as boxForm()'s.
    function boxMeta(node, graph, boot) {
        if (!node || !KINDS[node.kind] || !window.PGWsKit) {
            return '';
        }

        var scope = formBoot(boot);

        scope.ui = {};
        scope.state = { graph: graph || { nodes: [node], edges: [] }, edit: false, flow: null, flows: state.flows || [], form: null };

        return formScope(scope, function () {
            return String(metaOf({ id: node.id, kind: node.kind, label: node.label || '', config: node.config || {} }) || '');
        });
    }

    window.PGWsFlow = { currencyBeside: currencyBeside, start: start, mount: mount, showAction: showAction, runFlag: runFlag, embed: embed, boxForm: boxForm, boxKind: boxKind, boxConfig: boxConfig, boxOffered: boxOffered, boxMeta: boxMeta, offerCard: offerCard, drafts: { here: draftHere, free: draftFree, leave: draftLeave, show: draftShow } };
})();
