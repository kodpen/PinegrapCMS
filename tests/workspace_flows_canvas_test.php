<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the flows screen (workspace_flows.php, assets/js/workspace_flow.js):
 * its panel actions in api.php's table with the Workspace's gate, the texts
 * the canvas script reads (every key it uses handed over by
 * ws_flow_js_strings(), every English source a Turkish key, which
 * tools/check_lang.php does not read for ws_js_template()), the graph and
 * list entries the screen is answered with, and the run view: its actions go
 * through the runner's own checks and writes and answer with the API's run
 * presenters, which the panel can load, and the states it draws are the
 * runner's. The shares of a flow go through the share writers' own checks
 * and answer with the API's share presenter; every fl_ text handed over is
 * read by a script. What the run view and the runs list show when a read
 * fails is run under Node, with the script's own functions (skipped without
 * Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/language_map.php');

// Function definitions only: the panel table, the templates' assign rules
// the store reads, the store, the runner, the API's run presenters (behind
// the gate the API's own panel screens open), and ws_js_template() from the
// screen helpers.
if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_member.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_shares.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

// The actions the canvas sends.
function ws_flows_canvas_test_actions()
{
	return array('ws_flow_approvers', 'ws_flow_list', 'ws_flow_get', 'ws_flow_create', 'ws_flow_save', 'ws_flow_publish', 'ws_flow_pause', 'ws_flow_resume', 'ws_flow_bin',
		'ws_flow_run_start', 'ws_flow_runs_list', 'ws_flow_run_get', 'ws_flow_run_cancel',
		'ws_flow_shares', 'ws_flow_share_set', 'ws_flow_share_remove');
}

// Every action is a row of the Workspace family: its handler checks the
// session and the form token, the module decides who may do what.
function test_workspace_flows_canvas_actions_are_listed_with_the_workspace_gate()
{
	$actions = pg_panel_actions();

	foreach (ws_flows_canvas_test_actions() as $action) {
		pg_assert_true(isset($actions[$action]), $action . ' listed');

		if (!isset($actions[$action])) {
			continue;
		}

		pg_assert_same('workspace.php', $actions[$action]['file'], $action . ' file');
		pg_assert_same('pg_panel_ws', $actions[$action]['handler'], $action . ' handler');
		pg_assert_true($actions[$action]['exempt'] && $actions[$action]['token'] && $actions[$action]['write'], $action . ' exempt, token, write');
		pg_assert_same('exempt', pg_panel_gate($action), $action . ' gate');
	}
}

// Each action is answered by a case of ws_handle_action().
function test_workspace_flows_canvas_actions_have_a_case()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	foreach (ws_flows_canvas_test_actions() as $action) {
		pg_assert_contains("case '" . $action . "':", $source, $action);
	}
}

// The body of ws_flow_js_strings(), as written.
function ws_flows_canvas_test_strings_source()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
	$start = strpos($source, 'function ws_flow_js_strings()');
	$end = strpos($source, "\n}\n", (int) $start);

	return (($start !== false) && ($end !== false)) ? substr($source, $start, $end - $start) : '';
}

function test_workspace_flows_canvas_texts_are_translated()
{
	$body = ws_flows_canvas_test_strings_source();
	$keys = pg_test_language_map();

	pg_assert_true($body !== '', 'ws_flow_js_strings() found');
	pg_assert_true(count($keys) > 0, 'Turkish map read');

	preg_match_all("/(?:lang|ws_js_template)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $body, $matches);

	pg_assert_true(count($matches[1]) > 50, 'texts found');

	foreach ($matches[1] as $text) {
		$text = str_replace("\\'", "'", $text);
		pg_assert_true(is_array($keys) && array_key_exists($text, $keys), 'a Turkish key: ' . $text);
	}
}

// Every fl_ key the scripts read is handed over, the keyboard rows built
// from their names included.
function test_workspace_flows_canvas_script_keys_are_handed_over()
{
	$strings = ws_flow_js_strings();
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$channels = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	// The run's flag, shared by the canvas and the channel screen.
	$channels .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_flag.js');

	preg_match_all("/'(fl_[a-z_]+)'/", $script . $channels, $matches);

	$used = array_diff(array_unique($matches[1]), array('fl_key_'));

	foreach (array('tab', 'arrows', 'connect', 'delete', 'enter', 'zoom', 'pan', 'escape') as $key) {
		pg_assert_contains("'" . $key . "'", $script, 'keyboard row ' . $key);
		$used[] = 'fl_key_' . $key;
	}

	foreach ($used as $key) {
		pg_assert_true(isset($strings[$key]), 'handed over: ' . $key);
	}

	pg_assert_contains('{1}', $strings['fl_status_live'], 'the version number is a hole the script fills');
}

// A box's settings go out as an object, an end's empty ones too, so the
// script never meets a list where it reads keys.
function test_workspace_flows_canvas_graph_keeps_settings_objects()
{
	$graph = ws_flow_graph_normalize(array('nodes' => array(
		array('id' => 'manual_1', 'kind' => 'manual', 'x' => 0, 'y' => 0),
		array('id' => 'end_1', 'kind' => 'end', 'x' => 288, 'y' => 0),
	), 'edges' => array(array('from' => 'manual_1', 'to' => 'end_1'))));

	$json = json_encode(ws_flow_graph_present($graph));

	pg_assert_contains('"id":"end_1","kind":"end","label":"","x":288,"y":0,"config":{}', $json, 'end settings an object');
	pg_assert_contains('"config":{"subject":""}', $json, 'start settings');
	pg_assert_contains('"on":"next"', $json, 'the arrow leaves the start on next');
	pg_assert_contains('"notes":[]', $json, 'notes a list');
}

function test_workspace_flows_canvas_brief_is_typed()
{
	$flow = array('id' => '12', 'name' => 'Onboarding', 'status' => 'live', 'access' => 'run', 'owner_id' => '4', 'channel_id' => '9', 'draft_rev' => '3', 'version_id' => '30');
	$brief = ws_flow_brief(array('id' => 7), $flow, 2);

	pg_assert_same(array('id' => 12, 'name' => 'Onboarding', 'status' => 'live', 'access' => 'run', 'mine' => false, 'channel_id' => 9, 'draft_rev' => 3, 'version' => 2, 'start' => ''), $brief);
	pg_assert_true(ws_flow_brief(array('id' => 4), $flow, 0)['mine'], 'the owner\'s own');

	foreach (array('time', 'manual', 'event', 'join') as $start) {
		pg_assert_same($start, ws_flow_brief(array('id' => 7), $flow, 2, $start)['start'], 'start ' . $start);
	}
}

// A flow opened on the screen says how it starts, so the list keeps the kind
// after a save: the draft of a flow never published, by its start box. The
// answer carries the list's words too (ws_flow_list_words()), which read the
// name of a home channel and the events catalog an event start names: no
// home here, and the event start's kind from the graph the answer reads.
function test_workspace_flows_canvas_detail_carries_the_start_kind()
{
	foreach (array('schedule' => 'time', 'manual' => 'manual', 'event' => 'event', 'join' => 'join') as $kind => $start) {
		$draft = array('v' => 1, 'nodes' => array(
			array('id' => 'start_1', 'kind' => $kind, 'x' => 0, 'y' => 0),
			array('id' => 'end_1', 'kind' => 'end', 'x' => 288, 'y' => 0),
		), 'edges' => array(array('from' => 'start_1', 'to' => 'end_1')));
		$flow = array('id' => '12', 'name' => 'Onboarding', 'status' => 'draft', 'access' => 'view', 'owner_id' => '4', 'channel_id' => '0',
			'draft_rev' => '3', 'version_id' => '0', 'draft' => json_encode($draft));

		pg_assert_same($start, ($kind === 'event') ? ws_flow_start_kind(ws_flow_start_graph($flow, null)) : ws_flow_detail(array('id' => 7), $flow)['start'], 'detail start of a ' . $kind . ' box');
	}

	$flow['draft'] = json_encode(array('v' => 1, 'nodes' => array(), 'edges' => array()));
	pg_assert_same('', ws_flow_detail(array('id' => 7), $flow)['start'], 'no start box: empty');
}

// The list action hands each flow its start kind, and the screen keeps it
// in a saved flow's entry; the flow list's chips narrow by it (the select
// they replaced is gone).
function test_workspace_flows_canvas_list_filters_by_start_kind()
{
	$actions = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$list = substr($actions, strpos($actions, "case 'ws_flow_list':"), 4000);

	pg_assert_contains("\$start['kind']", $list, 'the list hands each flow its start');

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$entry = substr($script, strpos($script, 'function keepEntry(flow)'), 1000);

	pg_assert_contains('start: flow.start', $entry, 'a saved flow keeps its start kind');
	pg_assert_contains('start_text: flow.start_text, channel_name: flow.channel_name', $entry, 'and the list\'s start words and home channel name');
	pg_assert_false(strpos($script, 'function startFilter()') !== false, 'no start select');

	foreach (array('time', 'manual', 'event', 'join', 'draft') as $chip) {
		pg_assert_contains("['" . $chip . "', 'fl_chip_", $script, 'a chip for ' . $chip);
	}
}

// The flow list: each chip counts the flows the search finds, a chip and
// the search narrow the rows, the chips are toggle buttons with the count
// in their name, each row's header a button that opens the flow, and a
// flow without a sentence says its kind.
function test_workspace_flows_canvas_list_chips_count_and_filter()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	preg_match('/^    var CHIPS = \[.*?\];$/ms', $source, $chips);
	preg_match('/^    var START_BOXES = .*?;$/m', $source, $boxes);
	pg_assert_true(!empty($chips) && !empty($boxes), 'the chips and start boxes are declared');

	$result = ws_flows_canvas_test_node(
		array('listCounts', 'listMatches', 'startSentence', 'drawRows', 'drawFlowsNone', 'flowRow', 'statusBadge'),
		($chips[0] ?? '') . "\n" . ($boxes[0] ?? '') . "\n" . <<<'JS'
var KINDS = { manual: { name: 'fl_kind_manual' }, schedule: { name: 'fl_kind_schedule' }, event: { name: 'fl_kind_event' }, join: { name: 'fl_kind_join' } };
var LEVELS = { view: 'fl_level_view' };
var FL = { build: true };
K.flowIcon = function (kind) { return new FakeNode('svg', 'ws-flow-icon ' + kind); };
function runFlag(run) { return el('div', 'wsf-flag', 'flag ' + run.id); }
function refocus() {}
function openLastRun() {}
var opened = [];
function openFromList(flow) { opened.push(flow.id); return Promise.resolve(true); }
var flows = [
    { id: 1, name: 'Morning report', status: 'live', version: 3, start: 'time', start_text: 'Every day 09:00', channel_name: 'sales', mine: true, access: 'edit', last_run: { id: 9 } },
    { id: 2, name: 'Welcome', status: 'draft', version: 0, start: 'join', start_text: '', channel_name: '', mine: true, access: 'edit', last_run: null },
    { id: 3, name: 'Low stock', status: 'paused', version: 1, start: 'event', start_text: 'When a product runs low in stock', channel_name: 'shop', mine: false, access: 'view', last_run: null },
    { id: 4, name: 'Refund', status: 'draft', version: 0, start: 'manual', start_text: 'By hand', channel_name: 'sales', mine: true, access: 'edit', last_run: null },
    { id: 5, name: 'Empty', status: 'draft', version: 0, start: '', start_text: '', channel_name: '', mine: true, access: 'edit', last_run: null }
];
function ids(chip, query) { return flows.filter(function (flow) { return listMatches(flow, chip, query); }).map(function (flow) { return flow.id; }); }
state = { flows: flows, chip: '', query: '' };
ui.chips = new FakeNode('div');
ui.rows = new FakeNode('tbody');
ui.flowsNone = new FakeNode('div');
ui.flowsTools = new FakeNode('div');
ui.flowsScroll = new FakeNode('div');
K.emptyScreen = function (spec) { return el('div', 'ws-empty-screen', [spec.title, spec.text, spec.action ? spec.action.label : ''].join('|')); };
K.barEmptyFound = function (text, onClear) { var box = el('div', 'ws-empty-screen', 'found|' + text); box.clear = onClear; return box; };
function singleFlow() { return false; }
function newFlow() {}
function drawFlows() { drawRows(); }
var out = {};
out.counts = listCounts(flows, '');
out.searched = listCounts(flows, 'SALES');
out.time = ids('time', '');
out.draft = ids('draft', '');
out.search = ids('', 'stock low');
flows.push({ id: 6, name: 'Teklif onayı', status: 'draft', version: 0, start: 'manual', start_text: '', channel_name: 'İzmir', mine: true, access: 'edit', last_run: null });
out.turkish = [ids('', 'ONAYI'), ids('', 'onayi'), ids('', 'Onayı'), ids('', 'İZMİR'), ids('', 'izmir')];
flows.pop();
out.searchChannel = ids('manual', 'sales');
out.sentences = flows.map(startSentence);
drawRows();
out.chips = ui.chips.children.map(function (chip) { return [textOf(chip), chip.getAttribute('aria-pressed')]; });
out.rows = ui.rows.children.length;
var first = ui.rows.children[0];
out.header = [first.children[0].tag, first.children[0].getAttribute('scope'), first.children[0].children[0].tag, textOf(first.children[0].children[0])];
out.cells = first.children.slice(1).map(function (cell) { return [cell.getAttribute('data-label'), textOf(cell)]; });
out.level = textOf(ui.rows.children[2].children[0]);
ui.chips.children[5].click();
out.afterChip = [state.chip, ui.rows.children.length, ui.chips.children[5].getAttribute('aria-pressed'), ui.chips.children[0].getAttribute('aria-pressed')];
state.query = 'nothing like it';
drawRows();
out.none = [ui.rows.children.length, textOf(ui.flowsNone), ui.flowsScroll.className, ui.flowsTools.className];
ui.flowsNone.children[0].clear();
out.cleared = [state.query, state.chip, ui.rows.children.length, ui.flowsNone.children.length, ui.flowsScroll.className];
var all = flows.slice();
flows.length = 0;
drawRows();
out.empty = [ui.rows.children.length, textOf(ui.flowsNone), ui.flowsScroll.className, ui.flowsTools.className];
FL.build = false;
drawRows();
out.emptyRun = textOf(ui.flowsNone);
FL.build = true;
all.forEach(function (flow) { flows.push(flow); });
first.children[0].children[0].click();
out.opened = opened;
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_true(is_array($result), 'the script printed its result');

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('' => 5, 'time' => 1, 'manual' => 1, 'event' => 1, 'join' => 1, 'draft' => 3), $result['counts'], 'every chip counts its flows');
	pg_assert_same(array('' => 2, 'time' => 1, 'manual' => 1, 'event' => 0, 'join' => 0, 'draft' => 1), $result['searched'], 'the counts follow the search');
	pg_assert_same(array(1), $result['time'], 'Time: flows started at a time');
	pg_assert_same(array(2, 4, 5), $result['draft'], 'Draft: the drafts, however they start');
	pg_assert_same(array(3), $result['search'], 'every word searched for, in any order, any case');
	pg_assert_same(array(array(6), array(6), array(6), array(6), array(6)), $result['turkish'], 'Turkish I, İ, ı and i fold alike in the search');
	pg_assert_same(array(4), $result['searchChannel'], 'the home channel is searched, within the chip');
	pg_assert_same(array('Every day 09:00', 'fl_kind_join', 'When a product runs low in stock', 'By hand', 'fl_list_no_start'), $result['sentences'], 'a flow without a sentence says its kind');
	pg_assert_same(array(array('fl_chip_all 5', 'true'), array('fl_chip_time 1', 'false'), array('fl_chip_manual 1', 'false'), array('fl_chip_event 1', 'false'), array('fl_chip_join 1', 'false'), array('fl_chip_draft 3', 'false')), $result['chips'], 'chips: toggle buttons, the count in the name');
	pg_assert_same(5, $result['rows'], 'a row per flow');
	pg_assert_same(array('th', 'row', 'button', 'Morning report'), $result['header'], 'the row\'s header is a button with the flow\'s name');
	pg_assert_same(array(
		array('fl_col_start', 'Every day 09:00'),
		array('fl_col_state', 'fl_status_live 3'),
		array('fl_flag_last', 'flag 9'),
		array('fl_col_channel', '#sales'),
	), $result['cells'], 'how it starts, state, last run, home channel, each named for stacked rows');
	pg_assert_contains('fl_level_view', $result['level'], 'somebody else\'s flow says what the person may do');
	pg_assert_same(array('draft', 3, 'true', 'false'), $result['afterChip'], 'a chip narrows the rows and is pressed');
	pg_assert_same(array(0, 'found|fl_list_none_match', 'd-none', ''), $result['none'], 'nothing found says so, with Clear, in place of the table');
	pg_assert_same(array('', '', 5, 0, ''), $result['cleared'], 'Clear brings every flow back');
	pg_assert_same(array(0, 'fl_none_title|fl_none_build_text|fl_new', 'd-none', 'd-none'), $result['empty'], 'no flow yet: the empty screen with New flow, no head row, no search or chips');
	pg_assert_same('fl_none_title|fl_none_run_text|', $result['emptyRun'], 'somebody who only runs flows gets no button');
	pg_assert_same(array(1), $result['opened'], 'the row\'s button opens the flow');
}

// The palette is the editor's left column, "Add a box", laid out in the
// order a flow is built: 1 what starts it, 2 the steps after it (message,
// people and tasks, logic, records and tables, system), 3 what ends it, then
// the value boxes, which no arrow joins. Each section's hint is its heading's
// tooltip. With a start box the first section is that box as one row; the
// other start kinds show only under its Change or when searched for. The
// steps' groups fold (logic, records, system and values folded at first),
// and a search unfolds them. A search keeps the boxes whose name holds every
// word. Nothing floats over the canvas.
function test_workspace_flows_canvas_palette_groups()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	preg_match('/^    var PALETTE_GROUPS = \[.*?\];$/ms', $source, $groups);
	preg_match('/^    var PALETTE_STAGES = \[.*?\];$/ms', $source, $stages);
	preg_match('/^    var PALETTE = \[.*?\];$/ms', $source, $palette);
	preg_match('/^    var PALETTE_RECORDS = \[.*?\];$/m', $source, $records);
	preg_match('/^    var PALETTE_FOLDED = \{.*?\};$/m', $source, $folded);
	preg_match('/^    var KINDS = \{.*?\n    \};$/ms', $source, $kinds);
	pg_assert_true(!empty($groups) && !empty($stages) && !empty($palette) && !empty($kinds) && !empty($records) && !empty($folded), 'the groups, the sections, the palette and the kinds are declared');
	pg_assert_false(strpos($source, "ui.stage.appendChild(ui.palette)") !== false, 'the palette does not float over the canvas');
	pg_assert_false(strpos($source, 'listToggle') !== false, 'the flow list is no longer a column of the editor');

	$result = ws_flows_canvas_test_node(
		array('paletteGroups', 'paletteGroupOf', 'paletteStages', 'stageHint', 'stageStart', 'startTaken', 'startNode', 'kindOf', 'paletteGroupOpen', 'startRows', 'startFilled'),
		($groups[0] ?? '') . "\n" . ($stages[0] ?? '') . "\n" . ($palette[0] ?? '') . "\n" . ($kinds[0] ?? '') . "\n" . ($records[0] ?? '') . "\n" . ($folded[0] ?? '') . "\n" . <<<'JS'
var names = { fl_add_manual: 'Started by hand', fl_kind_schedule: 'At a time', fl_add_task: 'Task', fl_kind_condition: 'Condition', fl_add_email: 'E-mail', fl_kind_webhook: 'Webhook', fl_kind_value: 'Value', fl_kind_constants: 'Constants', fl_add_end: 'End' };
t = function (key, value) { return (names[key] || key) + ((value === undefined) ? '' : ' ' + value); };
function shape(groups) { return groups.map(function (group) { return group.group + ':' + group.items.map(function (item) { return item[0]; }).join(','); }); }
function stagesOf(stages) { return stages.map(function (stage) { return stage.stage + ':' + stage.groups.map(function (group) { return group.group; }).join(','); }); }
state = { graph: { nodes: [] }, paletteFolded: null, paletteChange: false };
function kinds(items) { return items.map(function (item) { return item[0]; }).join(','); }
var starts = PALETTE.filter(function (item) { return paletteGroupOf(item[0]) === 'start'; });
var out = {};
out.records = shape(paletteGroups(PALETTE, '')).filter(function (line) { return /^(records|system):/.test(line); });
out.open = ['start', 'message', 'people', 'assist', 'logic', 'records', 'system', 'end', 'values'].map(function (group) { return paletteGroupOpen(group, ''); });
out.openSearched = paletteGroupOpen('system', 'web');
state.paletteFolded = { message: true, logic: false, records: true, system: true, values: true };
out.openChosen = [paletteGroupOpen('message', ''), paletteGroupOpen('logic', ''), paletteGroupOpen('records', '')];
state.paletteFolded = null;
out.rowsNoStart = kinds(startRows(starts, '').rows) === kinds(starts);
out.order = shape(paletteGroups(PALETTE, '')).map(function (line) { return line.split(':')[0]; });
out.firstItems = shape(paletteGroups(PALETTE, '')).slice(0, 2);
out.endItems = shape(paletteGroups(PALETTE, '')).slice(-2);
out.search = shape(paletteGroups(PALETTE, 'TIME'));
out.words = shape(paletteGroups(PALETTE, 'by hand'));
out.none = paletteGroups(PALETTE, 'nothing like it').length;
names.fl_add_end = 'Bitiş';
names.fl_add_task = 'Bir tablo satırı';
out.turkish = [shape(paletteGroups(PALETTE, 'BİTİŞ')), shape(paletteGroups(PALETTE, 'bitis')), shape(paletteGroups(PALETTE, 'TABLO SATIRI')), shape(paletteGroups(PALETTE, 'satiri'))];
out.stages = stagesOf(paletteStages(paletteGroups(PALETTE, '')));
out.stagesFound = stagesOf(paletteStages(paletteGroups(PALETTE, 'TIME')));
out.hint = stageHint('first');
out.noStart = stageStart();
out.stepsHint = stageHint('steps');
out.free = [startTaken('schedule'), startTaken('task')];
state.graph.nodes = [{ id: 'task_1', kind: 'task' }, { id: 'schedule_1', kind: 'schedule' }];
out.started = [stageStart(), stageHint('first')];
var rows = startRows(starts, '');
out.rowsStarted = [rows.current, rows.rows.length];
state.paletteChange = true;
rows = startRows(starts, '');
out.rowsChange = [rows.current, rows.rows.length === starts.length - 1, rows.rows.some(function (item) { return item[0] === 'schedule'; })];
state.paletteChange = false;
out.rowsSearched = startRows(starts, 'by').rows.length === starts.length - 1;
out.filled = [
    startFilled({}, { subject: '' }),
    startFilled({ subject: '' }, { subject: '' }),
    startFilled({ channel_id: 0, fields: [], rule: {} }, { channel_id: 0 }),
    startFilled({ time: '09:00', repeat: 'none' }, { time: '09:00', repeat: 'none' }),
    startFilled({ subject: 'New lead' }, { subject: '' }),
    startFilled({ channel_id: 4 }, { channel_id: 0 }),
    startFilled({ days: [1] }, { days: [] })
];
out.taken = [startTaken('manual'), startTaken('event'), startTaken('task'), startTaken('end')];
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_true(is_array($result), 'the script printed its result');

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('start', 'message', 'people', 'assist', 'logic', 'records', 'system', 'end', 'values'), $result['order'], 'groups in the order a flow is built');
	pg_assert_same(array('records:change,row_add,row_set,row_get,rows_get,record_get,records_find,list_records,contact_group', 'system:webhook,web_check,start_flow,mcp,ai,agent'), $result['records'], 'the boxes on records and table rows have a group of their own, out of System');
	pg_assert_same(array(true, true, true, false, false, false, false, true, false), $result['open'], 'at first Message and People are open, Assistant, Logic, Records and tables, System and Values folded');
	pg_assert_same(true, $result['openSearched'], 'a search unfolds the groups');
	pg_assert_same(array(false, true, false), $result['openChosen'], 'a group stays as the person folded it');
	pg_assert_same(true, $result['rowsNoStart'], 'no start box yet: every start kind is a row');
	pg_assert_same(array('schedule', 0), $result['rowsStarted'], 'with a start: one row naming it, no other start kind');
	pg_assert_same(array('schedule', true, false), $result['rowsChange'], 'Change lists the other start kinds');
	pg_assert_same(true, $result['rowsSearched'], 'a search lists them too');
	pg_assert_same(array(false, false, false, false, true, true, true), $result['filled'], 'Change asks first only for a start whose settings were filled in');
	pg_assert_same(array('start:manual,schedule,event,join,row,no_order,web,mention', 'message:post,email,sms,whatsapp,notify,report'), $result['firstItems'], 'each group keeps the palette\'s order');
	pg_assert_same(array('end:end', 'values:constants,value'), $result['endItems'], 'the End box has its own group, the value boxes come last');
	pg_assert_same(array('start:schedule'), $result['search'], 'a search keeps the boxes whose name holds it, any case');
	pg_assert_same(array('start:manual'), $result['words'], 'every word searched for');
	pg_assert_same(0, $result['none'], 'nothing found: no group');
	pg_assert_same(array(array('end:end'), array('end:end'), array('people:task'), array('people:task')), $result['turkish'], 'Turkish I, İ, ı and i fold alike in the box search');
	pg_assert_same(array('first:start', 'steps:message,people,assist,logic,records,system', 'last:end', 'aside:values'), $result['stages'], 'first, steps, last, then the boxes outside the order');
	pg_assert_same(array('first:start'), $result['stagesFound'], 'a section with nothing found is left out');
	pg_assert_same('fl_stage_first_hint', $result['hint'], 'no start box yet: which boxes start a flow');
	pg_assert_same('', $result['noStart'], 'and no line naming a start');
	pg_assert_same('fl_stage_steps_hint', $result['stepsHint'], 'each section its hint');
	pg_assert_same(array(false, false), $result['free'], 'no start box yet: every start box may be added');
	pg_assert_same(array('fl_palette_this_flow At a time', 'fl_stage_first_hint'), $result['started'], 'with a start: This flow: <kind>, the hint unchanged');
	pg_assert_same(array(true, true, false, false), $result['taken'], 'with a start: every other start box is refused, the steps are not');
}

// The add rail and the bottom strip (FE2): a group button for each group
// the person can add a box of, in the palette's order, each with a box's
// line icon of that group; a group opened from the rail unfolds and leaves
// the others as they were. The list is a card beside the rail, no column
// and no fold kept in the browser; Undo, Redo, the zoom, Fit and the data
// threads sit on the strip, not the bar.
function test_workspace_flows_canvas_add_rail_and_strip()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	preg_match('/^    var PALETTE_GROUPS = \[.*?\];$/ms', $source, $groups);
	preg_match('/^    var PALETTE_RECORDS = \[.*?\];$/m', $source, $records);
	preg_match('/^    var PALETTE_FOLDED = \{.*?\};$/m', $source, $folded);
	preg_match('/^    var RAIL_GROUPS = \[.*?\];$/ms', $source, $rail);
	preg_match('/^    var KINDS = \{.*?\n    \};$/ms', $source, $kinds);
	pg_assert_true(!empty($rail), 'the rail\'s groups are declared');
	pg_assert_false(strpos($source, 'pg_wsf_palette') !== false, 'the palette\'s fold is no longer kept in the browser');
	pg_assert_false(strpos($source, 'ui.bar.appendChild(threadsButton())') !== false, 'the data threads leave the bar');
	pg_assert_false(strpos($source, 'ui.bar.appendChild(ui.undo)') !== false, 'Undo leaves the bar');
	pg_assert_true(strpos(ws_flows_canvas_test_function('drawStrip'), 'row.appendChild(ui.undo)') !== false, 'Undo is on the strip');
	pg_assert_true(strpos($source, 'ui.main.appendChild(ui.palette)') !== false, 'the rail floats over the canvas, not in a column');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_false(strpos($css, 'wsf-palette-folded') !== false, 'no folded column left in the stylesheet');
	pg_assert_true((bool) preg_match('/\n\.wsf-app \{\n  position: relative;\n  display: grid;\n  grid-template-columns: minmax\(0, 1fr\);/', $css), 'the canvas runs from edge to edge');

	$result = ws_flows_canvas_test_node(
		array('railGroups', 'paletteUnfold', 'paletteGroupOf', 'paletteGroupOpen'),
		($groups[0] ?? '') . "\n" . ($records[0] ?? '') . "\n" . ($folded[0] ?? '') . "\n" . ($rail[0] ?? '') . "\n" . ($kinds[0] ?? '') . "\n" . <<<'JS'
var out = {};
var all = Object.keys(KINDS).map(function (kind) { return [kind, '']; });
out.all = railGroups(all).map(function (group) { return group[0]; });
out.icons = railGroups(all).map(function (group) { return paletteGroupOf(group[1]) === group[0]; });
out.member = railGroups([['post', ''], ['task', ''], ['value', '']]).map(function (group) { return group[0]; });
state = { paletteFolded: null };
state.paletteFolded = paletteUnfold(state.paletteFolded, 'system');
out.unfolded = ['message', 'logic', 'records', 'system', 'values'].map(function (group) { return paletteGroupOpen(group, ''); });
state.paletteFolded.message = true;
state.paletteFolded = paletteUnfold(state.paletteFolded, 'values');
out.kept = ['message', 'system', 'values'].map(function (group) { return paletteGroupOpen(group, ''); });
out.same = paletteUnfold(PALETTE_FOLDED, 'logic') !== PALETTE_FOLDED && PALETTE_FOLDED.logic === true;
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('message', 'people', 'assist', 'logic', 'records', 'system', 'values'), $result['all'], 'seven groups on the rail, in the palette\'s order, no start and no end');
	pg_assert_same(array(true, true, true, true, true, true, true), $result['icons'], 'each group\'s icon is a box of that group');
	pg_assert_same(array('message', 'people', 'values'), $result['member'], 'a group with no box offered has no button');
	pg_assert_same(array(true, false, false, true, false), $result['unfolded'], 'the group opened from the rail unfolds, the others as at first');
	pg_assert_same(array(false, true, true), $result['kept'], 'a group the person folded stays folded');
	pg_assert_same(true, $result['same'], 'the first folds are not changed');
}

// The strip by the canvas's own width (#13685): under 480 px the tools used
// less go under More, so the strip fits a 320 px phone; on a wide canvas it
// is drawn whole as before. A reader has no edit tools in either shape; an
// embedded drawing keeps the zoom and Fit alone.
function test_workspace_flows_canvas_strip_narrow_shape()
{
	$result = ws_flows_canvas_test_node(
		array('drawStrip', 'stripNarrow', 'stripMore', 'stripPressed', 'stripButton', 'stripDivider', 'threadsButton', 'threadsToggle', 'layoutChoice', 'layoutMark'),
		"var STRIP_NARROW = 480;\n" . <<<'JS'
K.button = function (className, label, icon, title) {
    var node = new FakeNode('button', className, label);
    if (icon) { node.appendChild(new FakeNode('i', 'bi ' + icon)); }
    if (title) { node.title = title; node.setAttribute('aria-label', title); }
    return node;
};
var edit = true, mapOn = false;
function addable() { return edit; }
function mapShown() { return mapOn; }
function drawMap() { if (ui.mapButton) { stripPressed(ui.mapButton, mapShown()); } }
function drawData() {}
function undo() {} function zoomBy() {} function fit() {} function tidy() {} function addNote() {} function mapToggle() {} function layoutSwitch() {}
function laidDown() { return !!(state.graph && (state.graph.layout === 'down')); }
ui.zoomLabel = el('span', 'wsf-zoom-label', '100%');
// A tool of the strip by its name: an icon button by its label, the
// percent, a divider, Tidy with its word, More.
function shape(node) {
    if (node.className.indexOf('wsf-strip-divider') !== -1) { return '|'; }
    if (node.className.indexOf('wsf-zoom-label') !== -1) { return '%'; }
    if (node.className.indexOf('wsf-strip-more') !== -1) { return 'more:' + node.children[0].getAttribute('aria-label'); }
    if (node.className.indexOf('pg-button-ghost') !== -1) { return 'word:' + node.textContent; }
    return node.getAttribute('aria-label');
}
function draw(width, flags) {
    ui.stage = { clientWidth: width };
    ui.strip = el('div', 'wsf-strip');
    state = { edit: flags.edit, embed: !!flags.embed, flow: flags.embed ? null : { id: 1 }, threads: !!flags.threads, graph: { layout: flags.down ? 'down' : undefined } };
    edit = flags.edit;
    mapOn = !!flags.map;
    drawStrip();
    var row = ui.strip.children[0];
    var out = { cls: ui.strip.className, row: row.className, tools: row.children.map(shape).concat(ui.strip.children.slice(1).map(shape)), menu: [], checked: [] };
    var more = ui.strip.children[1];
    if (more) {
        var menu = more.children[1];
        out.toggle = [more.children[0].getAttribute('data-bs-toggle'), more.children[0].getAttribute('data-bs-placement'), more.children[0].getAttribute('aria-expanded')];
        out.menuRole = menu.getAttribute('role');
        menu.children.forEach(function (line) {
            var item = line.children[0];
            out.menu.push(item.textContent);
            out.checked.push(item.getAttribute('role') === 'menuitemcheckbox' ? item.getAttribute('aria-checked') : null);
        });
    }
    return out;
}
var out = {
    wideEditor: draw(900, { edit: true }),
    narrowEditor: draw(336, { edit: true, threads: true }),
    narrowReader: draw(336, { edit: false, map: true }),
    wideReader: draw(900, { edit: false }),
    notLaidOut: draw(0, { edit: true }),
    edge: [draw(479, { edit: true }).cls, draw(480, { edit: true }).cls],
    embed: draw(336, { edit: false, embed: true })
};
// The checked rows follow a press from the menu.
draw(336, { edit: true });
ui.threadsButton.click();
out.threadsPressed = [state.threads, ui.threadsButton.getAttribute('aria-checked'), ui.threadsButton.className];
mapOn = true;
drawMap();
out.mapPressed = ui.mapButton.getAttribute('aria-checked');
// The layout beside Tidy: the flow's own one pressed, again after an undo.
draw(900, { edit: true });
out.layoutRight = ui.layoutButtons.map(function (button) { return [button.getAttribute('data-layout'), button.title, button.getAttribute('aria-pressed')]; });
state.graph.layout = 'down';
layoutMark();
out.layoutDown = ui.layoutButtons.map(function (button) { return button.getAttribute('aria-pressed'); });
draw(336, { edit: true, down: true });
out.layoutRow = ui.layoutButtons.map(function (button) { return [button.getAttribute('role'), button.getAttribute('aria-checked')]; });
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('fl_undo', 'fl_redo', '|', 'fl_zoom_out', '%', 'fl_zoom_in', 'fl_fit', '|', 'word:fl_tidy', 'fl_layout', 'fl_threads', 'fl_note_add', 'fl_map'), $result['wideEditor']['tools'], 'a wide canvas: the strip as before, the layout beside Tidy');
	pg_assert_same('wsf-strip', $result['wideEditor']['cls'], 'the wide shape is not marked narrow');
	pg_assert_same('wsf-strip-row', $result['wideEditor']['row'], 'the tools sit in the scrolling row');
	pg_assert_same(array(), $result['wideEditor']['menu'], 'no More on a wide canvas');

	pg_assert_same(array('fl_undo', 'fl_redo', '|', '%', 'fl_fit', '|', 'fl_tidy', 'more:fl_strip_more'), $result['narrowEditor']['tools'], 'a narrow canvas: Undo, Redo, the percent, Fit, Tidy as an icon, More');
	pg_assert_same('wsf-strip wsf-strip-narrow', $result['narrowEditor']['cls'], 'the narrow shape is marked');
	pg_assert_same(array('fl_zoom_in', 'fl_zoom_out', 'fl_threads', 'fl_note_add_row', 'fl_layout_down', 'fl_map'), $result['narrowEditor']['menu'], 'More: Zoom in, Zoom out, Data threads, Add a note, Top to bottom, Map');
	pg_assert_same(array(null, null, 'true', null, 'false', 'false'), $result['narrowEditor']['checked'], 'the data threads, the layout and the map are checked rows');
	pg_assert_same(array('menu', 'top-end', 'false'), $result['narrowEditor']['toggle'], 'More opens the look\'s menu upwards');
	pg_assert_same('menu', $result['narrowEditor']['menuRole']);

	pg_assert_same(array('%', 'fl_fit', 'more:fl_strip_more'), $result['narrowReader']['tools'], 'a reader on a narrow canvas: the percent, Fit, More');
	pg_assert_same(array('fl_zoom_in', 'fl_zoom_out', 'fl_threads', 'fl_map'), $result['narrowReader']['menu'], 'a reader\'s More: no note');
	pg_assert_same(array(null, null, 'false', 'true'), $result['narrowReader']['checked'], 'the map shown is a checked row');
	pg_assert_same(array('fl_zoom_out', '%', 'fl_zoom_in', 'fl_fit', '|', 'fl_threads', 'fl_map'), $result['wideReader']['tools'], 'a reader on a wide canvas: as before');

	pg_assert_same('wsf-strip', $result['notLaidOut']['cls'], 'a stage not laid out yet is counted wide');
	pg_assert_same(array('wsf-strip wsf-strip-narrow', 'wsf-strip'), $result['edge'], 'narrow under 480 px');
	pg_assert_same(array('fl_zoom_out', '%', 'fl_zoom_in', 'fl_fit'), $result['embed']['tools'], 'an embedded drawing keeps the zoom and Fit alone at any width');

	pg_assert_same(array(true, 'true', 'menu-item pg-link-body-emphasis selected'), $result['threadsPressed'], 'Data threads from More: shown, the row checked');
	pg_assert_same('true', $result['mapPressed'], 'the map shown checks its row');
	pg_assert_same(array(array('right', 'fl_layout_right', 'true'), array('down', 'fl_layout_down', 'false')), $result['layoutRight'], 'Left to right and Top to bottom, the flow\'s own one pressed');
	pg_assert_same(array('false', 'true'), $result['layoutDown'], 'pressed again as the graph says');
	pg_assert_same(array(array('menuitemcheckbox', 'true')), $result['layoutRow'], 'narrow: Top to bottom is a checked row of More');
}

// The map stands above a strip that reaches under it. The strip's own place
// is watched, so a box's card or a column that moves it needs no call here.
// In a browser: tests/js/flows_canvas.js, "map and strip".
function test_workspace_flows_canvas_strip_place_is_watched()
{
	$result = ws_flows_canvas_test_node(array('stripWatch'), <<<'JS'
var MAP = { w: 172 }, watched = null;
ui.stage = el('div', 'wsf-stage');
ui.strip = el('div', 'wsf-strip');
stripWatch();
window.IntersectionObserver = function (tell, options) { watched = { tell: tell, options: options }; this.observe = function (node) { watched.node = node; }; };
stripWatch();
// The answers after the browser's reports of [width, share clear of the map's column].
function after(reports) {
    watched.tell(reports.map(function (report) { return { boundingClientRect: { width: report[0] }, intersectionRatio: report[1] }; }));
    return ui.strip.classList.contains('wsf-strip-lift');
}
console.log(JSON.stringify({
    root: watched.options.root === ui.stage, node: watched.node === ui.strip, margin: watched.options.rootMargin, threshold: watched.options.threshold,
    seen: [after([[400, 1]]), after([[400, 0.7]]), after([[400, 0.7], [400, 1]]), after([[400, 1], [400, 0.999]]), after([[0, 0]])]
}));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_true($result['root'] && $result['node'], 'the strip is watched inside the canvas');
	pg_assert_same('9999px 9999px 9999px -196px', $result['margin'], 'only the map\'s column counts: its 16 px inset, its 172 px and 8 px');
	pg_assert_same(array(0, 1), $result['threshold'], 'told when the strip starts to reach in, is clear again, and is first laid out');
	pg_assert_same(array(false, true, false, true, false), $result['seen'], 'clear, reaching in, the last report counts, by a hair, not laid out');
}

// The strip is never wider than the canvas less 8 px a side; what still does
// not fit scrolls sideways on one line with no scrollbar; on the narrow shape
// the map stands above the strip (#13685).
function test_workspace_flows_canvas_strip_width_limit_css()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_true((bool) preg_match('/\n\.wsf-strip \{[^}]*\n  right: 8px;[^}]*\n  left: 8px;[^}]*\n  width: fit-content;\n  max-width: calc\(100% - 16px\);[^}]*\n  margin-inline: auto;/', $css), 'the strip is centred and 8 px inside the canvas');
	pg_assert_false((bool) preg_match('/\n\.wsf-strip \{[^}]*transform:/', $css), 'no translate: a strip too wide can no longer hang out on both sides');
	pg_assert_true((bool) preg_match('/\n\.wsf-strip-row \{[^}]*\n  min-width: 0;\n  overflow-x: auto;\n  overflow-y: hidden;\n  scrollbar-width: none;\n  white-space: nowrap;\n\}/', $css), 'the tools scroll sideways on one line, no scrollbar');
	pg_assert_true((bool) preg_match('/\n\.wsf-strip-row::-webkit-scrollbar \{\n  display: none;\n\}/', $css), 'no scrollbar in WebKit either');
	pg_assert_true((bool) preg_match('/\n\.wsf-strip-narrow ~ \.wsf-map,\n\.wsf-strip-lift ~ \.wsf-map \{\n  bottom: 68px;\n\}/', $css), 'the map above the narrow strip: 16 + 44 + 8 px');
	pg_assert_true((bool) preg_match('/\n\.wsf-strip:has\(> \.wsf-strip-more\.show\) \{\n  z-index: 6;\n\}/', $css), 'More open lies over the map');
	pg_assert_true((bool) preg_match('/\n\.wsf-empty \{[^}]*\n  width: max-content;\n  max-width: min\(26rem, calc\(100% - 32px\)\);/', $css), 'the empty canvas\'s hint takes the canvas\'s width, not half of it');
}

// The chosen box's panel is a card over the canvas, open only while
// something is chosen; with nothing chosen the flow's facts sit in the
// name's window and the problems in a list under their button; a box under
// the card is moved left into the free part, never past the left margin.
function test_workspace_flows_canvas_side_card_and_windows()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$settings = ws_flows_canvas_test_function('drawSettings');
	pg_assert_false(strpos($settings, 'sideFlow(') !== false, 'nothing chosen draws no panel');
	pg_assert_contains("toggle('wsf-side-open'", $settings);
	pg_assert_contains("barWindow('flow'", ws_flows_canvas_test_function('drawBar'));
	pg_assert_contains("barWindow('problems'", ws_flows_canvas_test_function('drawBar'));
	pg_assert_contains("'windows'", ws_flows_canvas_test_function('sideFlow'));
	pg_assert_contains('clearCard(drag.item)', ws_flows_canvas_test_function('pointerRelease'));
	pg_assert_false(strpos($source, 'ui.problemButton.disabled') !== false, '"No problems" opens its list too');
	pg_assert_contains("'fl_key_windows'", ws_flows_canvas_test_strings_source());

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_true((bool) preg_match('/\n\.wsf-app:not\(\.wsf-side-open\) \.wsf-side \{\n  display: none;\n\}/', $css), 'the card is closed with nothing chosen');

	$result = ws_flows_canvas_test_node(array('clearOfCard'), <<<'JS'
console.log(JSON.stringify([clearOfCard(100, 296, 600, 24), clearOfCard(500, 696, 600, 24), clearOfCard(60, 256, 200, 24), clearOfCard(10, 206, 100, 24)]));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array(0, 96, 36, 0), $result, 'clear of the card: no move, moved by the overlap, stopped at the left margin, never right');
}

// The right panel of a chosen box: Settings and Connections, Try for the
// owner editing the flow; the tab list's keys step round and go to the
// ends; the arrows in and out in the graph's order (the Connections count
// and the foot line); Duplicate copies a box with its settings and no
// arrows, right of it and past any box in the way.
function test_workspace_flows_canvas_side_panel_helpers()
{
	$result = ws_flows_canvas_test_node(
		array('sideTabs', 'sideTabKey', 'sideLinks', 'copiedNode', 'nodeById', 'freeId'),
		<<<'JS'
var GRID = 16, BOX_W = 208, BOX_H = 80;
state.graph = {
    nodes: [{ id: 'manual_1', kind: 'manual', x: 0, y: 0, label: '', config: {} }, { id: 'task_1', kind: 'task', x: 240, y: 0, label: 'Call', config: { title: 'Call', assignees: [4] } }, { id: 'end_1', kind: 'end', x: 480, y: 0, label: '', config: {} }, { id: 'task_2', kind: 'task', x: 480, y: 120, label: '', config: {} }],
    edges: [{ from: 'manual_1', to: 'task_1', on: 'next' }, { from: 'task_1', to: 'task_2', on: 'cancelled' }, { from: 'task_1', to: 'end_1', on: 'done' }, { from: 'task_1', to: 'gone_1', on: 'timeout' }]
};
var out = {};
out.tabs = [sideTabs(true), sideTabs(false)];
var tabs = sideTabs(true);
out.keys = [sideTabKey(tabs, 'settings', 'ArrowRight'), sideTabKey(tabs, 'try', 'ArrowRight'), sideTabKey(tabs, 'settings', 'ArrowLeft'), sideTabKey(tabs, 'links', 'Home'), sideTabKey(tabs, 'links', 'End'), sideTabKey(tabs, 'links', 'Enter')];
var links = sideLinks(state.graph.nodes[1]);
out.links = [links.before, links.after.map(function (item) { return item.edge.to + '@' + item.index; })];
var copy = copiedNode(state.graph.nodes[1], state.graph.nodes);
copy.config.assignees.push(9);
out.copy = [copy.id, copy.kind, copy.label, copy.x, copy.y, state.graph.nodes[1].config.assignees.length];
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array(array('settings', 'links', 'try'), array('settings', 'links')), $result['tabs'], 'Try only for the owner editing the flow');
	pg_assert_same(array('links', 'settings', 'try', 'settings', 'try', ''), $result['keys'], 'Left and Right step round, Home and End go to the ends, other keys do nothing');
	pg_assert_same(array(array('manual_1'), array('task_2@1', 'end_1@2')), $result['links'], 'the arrows in and out in the graph\'s order, an arrow to a missing box left out');
	pg_assert_same(array('task_3', 'task', 'Call', 480, 224, 1), $result['copy'], 'a copy: a free id, its title and settings (not shared), right of it, past the boxes in the way');
}

// A box panel's fields (FE5): a help that fits a line stands under the
// field, a longer one opens from the "?" with its first sentence under the
// field when that fits; an e-mail's recipient words are chips beside the
// values; "Always" offers only the words the box's run fills; the folded
// Sender row shows who sends.
function test_workspace_flows_canvas_panel_fields()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$constants = '';

	foreach (array('VALUE_TOKEN', 'WORD_KINDS', 'HELP_LINE') as $name) {
		pg_assert_true((bool) preg_match('/^( *)var ' . $name . ' = [^\n]*;\n/m', $source, $found), 'workspace_flow.js has ' . $name);
		$constants .= $found[0];
	}

	$result = ws_flows_canvas_test_node(
		array('helpSplit', 'valueParts', 'valueWords', 'mailWordNames', 'alwaysWords', 'senderShown'),
		$constants . <<<'JS'
var FL = { steps: { mail_words: [{ key: 'name', label: 'Name' }, { key: 'first_name', label: 'First name' }] } };
var long = 'The order\'s customer or the guest. Marketing goes only to a person who agreed to it.';
var run = 'An https address outside this network, or one the site may reach through its proxy server today.';
var names = mailWordNames({ kind: 'email' });
var out = {};
out.help = [helpSplit('Empty: the organization\'s name.'), helpSplit(long), helpSplit(run), helpSplit(''), helpSplit(null)];
out.names = [Object.keys(names), names['^^name^^'].label, Object.keys(mailWordNames({ kind: 'sms' }))];
out.words = valueWords(Object.assign({ '{{trigger.x}}': { label: 'x' } }, names));
out.parts = [
    valueParts('Hi ^^name^^, {{node.form_1.email}} and ^^city^^', ['name', 'first_name']),
    valueParts('Hi ^^name^^', []),
    valueParts('{{trigger.who|nobody}}', ['name']),
    valueParts('', ['name'])
];
out.always = [alwaysWords('email'), alwaysWords('value'), alwaysWords('row_set')];
out.sender = [senderShown({}, 'Kodpen'), senderShown({ from_name: ' Shop ' }, 'Kodpen'), senderShown({ from_email: 'a@b.c' }, 'Kodpen'), senderShown({}, undefined)];
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('line' => 'Empty: the organization\'s name.', 'more' => ''), $result['help'][0], 'a short help stands as its line');
	pg_assert_same(array('line' => 'The order\'s customer or the guest.', 'more' => 'The order\'s customer or the guest. Marketing goes only to a person who agreed to it.'), $result['help'][1], 'a long one: its first sentence under the field, all of it behind the "?"');
	pg_assert_same('', $result['help'][2]['line'], 'no line when even the first sentence is longer than one');
	pg_assert_true($result['help'][2]['more'] !== '', 'all of it behind the "?"');
	pg_assert_same(array('line' => '', 'more' => ''), $result['help'][3], 'no help, nothing');
	pg_assert_same(array('line' => '', 'more' => ''), $result['help'][4], 'nor for null');
	pg_assert_same(array(array('^^name^^', '^^first_name^^'), 'fl_values_recipient › Name', array()), $result['names'], 'recipient words only in an e-mail box, named Recipient › word');
	pg_assert_same(array('name', 'first_name'), $result['words'], 'the words among the names');
	pg_assert_same(array(
		array(array('text' => 'Hi '), array('token' => '^^name^^'), array('text' => ', '), array('token' => '{{node.form_1.email}}'), array('text' => ' and ^^city^^')),
		array(array('text' => 'Hi ^^name^^')),
		array(array('token' => '{{trigger.who|nobody}}')),
		array(),
	), $result['parts'], 'values and the known words are chips; an unknown word and words outside an e-mail stay text');
	pg_assert_same(array(
		array(array('{{date}}', 'fl_word_date'), array('{{time}}', 'fl_word_time')),
		array(array('{{date}}', 'fl_word_date'), array('{{time}}', 'fl_word_time'), array('{{weekday}}', 'fl_word_weekday')),
		array(),
	), $result['always'], 'date and time where the run fills them, the weekday in a derived value, none in a table cell');
	pg_assert_same(array('Kodpen', 'Shop', 'a@b.c', ''), $result['sender'], 'the From name, else the address, else the site\'s name');
}

// An arrow carries its outcome's name when its box has more than one
// outcome, and always on always, each, other, cancelled and failed; the only
// outcome of a box (a post's done, a start's next) goes unnamed.
function test_workspace_flows_canvas_arrow_names()
{
	$result = ws_flows_canvas_test_node(
		array('edgeNamed', 'kindOf', 'aiClasses'),
		<<<'JS'
KINDS = { post: { name: 'p', group: 'message', into: true, out: ['done'] }, manual: { name: 'm', group: 'start', into: false, out: ['next'] }, condition: { name: 'c', group: 'logic', into: true, out: ['yes', 'no'] }, ai: { name: 'a', group: 'logic', into: true, out: ['done', 'failed'] } };
var post = { kind: 'post', config: {} };
var cond = { kind: 'condition', config: {} };
var ai = { kind: 'ai', config: { mode: 'classify', classes: ['Sales', 'Help'] } };
console.log(JSON.stringify([edgeNamed(post, 'done'), edgeNamed(post, 'always'), edgeNamed({ kind: 'manual', config: {} }, 'next'), edgeNamed(cond, 'yes'), edgeNamed(cond, 'no'), edgeNamed(ai, 'class_1'), edgeNamed({ kind: 'gone', config: {} }, 'failed'), edgeNamed({ kind: 'gone', config: {} }, 'done')]));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array(false, true, false, true, true, true, true, false), $result, 'named where the box has several outcomes and on always, each, other, cancelled, failed');
}

// A Split box leaves on each of its arms, named on the arrow by the arm's
// name (its letter when unnamed); taking an arm away takes its arrow and
// moves the later arms' arrows up; the box's line lists the shares.
function test_workspace_flows_canvas_split_arms()
{
	$result = ws_flows_canvas_test_node(
		array('edgeNamed', 'kindOf', 'aiClasses', 'outcomeText', 'splitArms', 'splitLetter', 'splitMeta', 'splitTotal', 'splitEdgesWithout'),
		<<<'JS'
KINDS = { split: { name: 'fl_kind_split', group: 'logic', into: true, out: ['arm_1', 'arm_2'] } };
var split = { id: 's1', kind: 'split', config: { arms: [{ name: 'Short', share: 20 }, { name: '', share: 30 }, { name: 'Long', share: 50 }] } };
var edges = [{ from: 's1', to: 'a', on: 'arm_1' }, { from: 's1', to: 'b', on: 'arm_2' }, { from: 's1', to: 'c', on: 'arm_3' }, { from: 'x', to: 'y', on: 'arm_3' }];
console.log(JSON.stringify({
	out: kindOf(split).out,
	named: [edgeNamed(split, 'arm_1'), edgeNamed({ kind: 'split', config: { arms: [{ name: 'A', share: 100 }] } }, 'arm_1')],
	words: [outcomeText(split, 'arm_1'), outcomeText(split, 'arm_2'), outcomeText(split, 'arm_4')],
	total: splitTotal(split.config.arms),
	meta: splitMeta(split),
	edges: splitEdgesWithout(edges, 's1', 1)
}));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('arm_1', 'arm_2', 'arm_3'), $result['out'], 'one outcome per arm');
	pg_assert_same(array(true, true), $result['named'], 'an arm is always named on its arrow');
	pg_assert_same(array('Short', 'B', 'D'), $result['words'], 'the arm by its name, else its letter');
	pg_assert_same(100, $result['total']);
	pg_assert_true(strpos($result['meta'], 'fl_split_arm_share') !== false, 'the line lists each arm with its share');
	pg_assert_same(array(
		array('from' => 's1', 'to' => 'a', 'on' => 'arm_1'),
		array('from' => 's1', 'to' => 'c', 'on' => 'arm_2'),
		array('from' => 'x', 'to' => 'y', 'on' => 'arm_3'),
	), $result['edges'], 'the arm taken away loses its arrow; later arms move up; other boxes keep theirs');
}

// The flow list says how each flow starts in a short sentence: a time box
// by its time alone ("Every day 09:00", no "from" date), any other start in
// the words the API's start_text gives; no start box, nothing.
function test_workspace_flows_canvas_list_start_sentence_per_kind()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');

	$viewer = array('id' => 5, 'member' => true, 'role' => 3);
	$none = function () {
		return false;
	};
	$graph = function ($kind, $config = array()) {
		return ws_flow_graph_normalize(array(
			'nodes' => array(array('id' => 'start', 'kind' => $kind, 'config' => $config), array('id' => 'stop', 'kind' => 'end')),
			'edges' => array(array('from' => 'start', 'to' => 'stop')),
		));
	};
	$at = function ($repeat, $extra = array()) {
		return array('type' => 'at', 'date' => '2030-01-07', 'time' => '09:00', 'repeat' => $repeat) + $extra;
	};

	pg_assert_same(lang(array('string' => 'Every day {var:1}', 'vars' => '09:00')), ws_flow_start_short($at('daily')), 'daily');
	pg_assert_same(lang(array('string' => 'Every {var:1} days {var:2}', 'vars' => array(3, '09:00'))), ws_flow_start_short($at('daily', array('every' => 3))), 'every 3 days');
	pg_assert_same(lang(array('string' => 'Every working day {var:1}', 'vars' => '09:00')), ws_flow_start_short($at('workdays')), 'working days');
	pg_assert_same(lang(array('string' => 'Every {var:1} {var:2}', 'vars' => array(lang('Monday'), '09:00'))), ws_flow_start_short($at('weekly', array('days' => array(1)))), 'weekly');
	pg_assert_same(lang(array('string' => 'Every month on day {var:1} {var:2}', 'vars' => array(7, '09:00'))), ws_flow_start_short($at('monthly')), 'monthly');
	pg_assert_same(lang(array('string' => 'Every year on {var:1} {var:2}', 'vars' => array('07.01', '09:00'))), ws_flow_start_short($at('yearly')), 'yearly');
	pg_assert_same(lang('Every hour'), ws_flow_start_short($at('hourly')), 'hourly');
	pg_assert_same(lang(array('string' => 'Every {var:1} minutes', 'vars' => 15)), ws_flow_start_short($at('minutes', array('every' => 15))), 'minutes');
	pg_assert_same(lang(array('string' => 'On {var:1} at {var:2}', 'vars' => array('07.01.2030', '09:00'))), ws_flow_start_short($at('none')), 'once');
	pg_assert_same('', ws_flow_start_short(array('type' => 'join')), 'not a time: no short words');

	pg_assert_same(lang('By hand'), ws_flow_start_sentence($viewer, $graph('manual'), $none), 'by hand');
	pg_assert_same(lang(array('string' => 'Every day {var:1}', 'vars' => '09:00')), ws_flow_start_sentence($viewer, $graph('schedule', array('date' => '2030-01-07', 'time' => '09:00', 'repeat' => 'daily')), $none), 'a time box');
	pg_assert_same(lang('At a time'), ws_flow_start_sentence($viewer, $graph('schedule'), $none), 'a time box not filled in');
	pg_assert_same(lang('When somebody joins a public channel'), ws_flow_start_sentence($viewer, $graph('join'), $none), 'join');
	pg_assert_same(lang('When somebody joins a channel'), ws_flow_start_sentence($viewer, $graph('join', array('channel_id' => 7)), $none), 'a channel not read is not named');
	pg_assert_same('', ws_flow_start_sentence($viewer, ws_flow_graph_empty(), $none), 'no start box');
}

// The list action hands each flow its start sentence and its home
// channel's name, read for the whole list at once.
function test_workspace_flows_canvas_list_carries_sentence_and_channel()
{
	$actions = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$list = substr($actions, strpos($actions, "case 'ws_flow_list':"), 5000);

	pg_assert_contains('ws_flows_starts($viewer, $rows)', $list, 'starts read once for the list');
	pg_assert_contains("'start_text'", $list, 'the start sentence');
	pg_assert_contains("'channel_name'", $list, 'the home channel\'s name');
	pg_assert_contains('ws_flows_channel_names($viewer, $rows)', $list, 'channel names read once for the list');
}

// A save always names the draft it was made on: without draft_rev,
// ws_flow_save_check() would skip its "changed meanwhile" check and a stale
// screen would write over a draft saved elsewhere. Only the three fields a
// save may change are passed on.
function test_workspace_flows_canvas_save_fields_always_carry_draft_rev()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_same(array('draft_rev' => 0), ws_action_flow_fields(array()), 'nothing sent: draft_rev 0');
	pg_assert_same(array('draft_rev' => 0), ws_action_flow_fields(array('action' => 'ws_flow_save', 'token' => 'x', 'flow_id' => 7, 'status' => 'live')), 'other keys dropped');

	$graph = array('v' => 1, 'nodes' => array(), 'edges' => array(), 'notes' => array());

	pg_assert_same(
		array('draft_rev' => 5, 'name' => 'Onboarding', 'channel_id' => 3, 'graph' => $graph),
		ws_action_flow_fields(array('flow_id' => 7, 'draft_rev' => '5', 'name' => 'Onboarding', 'channel_id' => 3, 'graph' => $graph)),
		'name, channel and graph kept, draft_rev an integer'
	);
}

// A 409 from the store (a draft saved meanwhile elsewhere) reaches the screen
// as field changed_meanwhile, which its conflict banner listens for; any other
// refusal keeps the store's own field.
function test_workspace_flows_canvas_refusal_tells_a_conflict_apart()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	$conflict = ws_action_flow_refused(array('ok' => false, 'error' => 'Changed meanwhile.', 'status' => 409, 'field' => 'draft_rev'));
	$refused = ws_action_flow_refused(array('ok' => false, 'error' => 'Too large.', 'status' => 422, 'field' => 'graph'));

	pg_assert_same(array('status' => 'error', 'message' => 'Changed meanwhile.', 'field' => 'changed_meanwhile'), $conflict, '409');
	pg_assert_same(array('status' => 'error', 'message' => 'Too large.', 'field' => 'graph'), $refused, '422');
}

// A record's drawer draws no channel sidebar: the flows config tells it
// nothing, so the order, product and contact screens read nothing for it.
function test_workspace_flows_canvas_record_drawer_gets_no_flows_config()
{
	pg_assert_same(array('nav' => false), ws_flow_js_config(array('id' => 4, 'member' => true, 'role' => 3), 'record'));
}

// The body of one function of a file, as written.
function ws_flows_canvas_test_function_source($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');
	$end = ($start !== false) ? strpos($source, "\n}\n", $start) : false;

	return (($start !== false) && ($end !== false)) ? substr($source, $start, $end - $start) : '';
}

// The source of one case of ws_handle_action(), up to the next case.
function ws_flows_canvas_test_case_source($action)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($source, "case '" . $action . "':");
	$end = ($start !== false) ? strpos($source, "\n        case '", $start + 10) : false;

	return (($start !== false) && ($end !== false)) ? substr($source, $start, $end - $start) : '';
}

// The run actions decide nothing themselves: the runner's check-and-write
// functions refuse what they refuse (the API's run routes call the same),
// and the answer is the API's presenter.
function test_workspace_flows_canvas_run_actions_use_the_runner()
{
	$flow = "ws_flow_for(\$viewer, (int) (\$request['flow_id'] ?? 0), 'view')";
	$expected = array(
		'ws_flow_run_start'  => array($flow, '$fields = ws_action_flow_run_fields($request);', 'ws_flow_run_start($viewer, $flow, $fields)', 'ws_action_flow_run_answer('),
		'ws_flow_runs_list'  => array($flow, 'ws_flow_runs_list($viewer, $flow,', 'ws_action_flow_run_present('),
		'ws_flow_run_get'    => array('ws_action_flow_run_answer(', 'ws_scheduled_due()'),
		'ws_flow_run_cancel' => array('ws_flow_run_for($viewer,', 'ws_flow_run_cancel($viewer, $run)', 'ws_action_flow_run_answer('),
	);

	foreach ($expected as $action => $needles) {
		$case = ws_flows_canvas_test_case_source($action);

		pg_assert_true($case !== '', $action . ' case found');

		foreach ($needles as $needle) {
			pg_assert_contains($needle, $case, $action . ': ' . $needle);
		}

		pg_assert_false(strpos($case, 'ws_flow_access(') !== false, $action . ' asks no access of its own');
	}

	pg_assert_contains('ws_api_flow_run_present(', ws_flows_canvas_test_function_source('includes/workspace/actions.php', 'ws_action_flow_run_present'), 'the API presenter answers');
	pg_assert_contains('ws_flow_run_for(', ws_flows_canvas_test_function_source('includes/workspace/actions.php', 'ws_action_flow_run_answer'), 'a run is read again through its access');
}

// A start passes on only the client's token, sent as start_token, and as it
// came: a token of the wrong shape meets ws_flow_run_start_check()'s refusal
// rather than being dropped, which would start a run without one. The
// request's `token` is the CSRF token api.php checks and never becomes the
// run's (64 hex characters, over the runner's 56, or one start key for every
// start of a session).
function test_workspace_flows_canvas_run_start_fields_carry_only_the_token()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	$csrf = str_repeat('ab', 32);

	pg_assert_same(array(), ws_action_flow_run_fields(array('flow_id' => 5, 'action' => 'ws_flow_run_start')), 'no token sent');
	pg_assert_same(array(), ws_action_flow_run_fields(array('flow_id' => 5, 'action' => 'ws_flow_run_start', 'token' => $csrf)), 'the CSRF token is not a run token');
	pg_assert_same(array('token' => 'canvas.0a1b'), ws_action_flow_run_fields(array('flow_id' => 5, 'token' => $csrf, 'start_token' => 'canvas.0a1b', 'status' => 'done')), 'the start token alone');
	pg_assert_same(array('token' => array('x')), ws_action_flow_run_fields(array('start_token' => array('x'))), 'a wrong shape passed on as it came');
	pg_assert_false(ws_flow_start_token_valid(ws_action_flow_run_fields(array('start_token' => array('x')))['token']), 'which the runner refuses');
	pg_assert_true(ws_flow_start_token_valid('canvas.' . str_repeat('0f', 12)), 'the canvas token shape is valid');
	pg_assert_false(ws_flow_start_token_valid($csrf), 'a CSRF token is not one');
}

// The canvas sends its start token under its own name, never as `token`,
// which workspace.js's api() fills with the CSRF token and a data key of the
// same name would overwrite.
function test_workspace_flows_canvas_run_start_sends_start_token()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$start = strpos($script, "K.api('ws_flow_run_start', {");
	$call = ($start !== false) ? substr($script, $start, (int) strpos($script, '}', $start) - $start) : '';

	pg_assert_true($call !== '', 'the start request found');
	pg_assert_contains('start_token:', $call, 'the start token under its own name');
	pg_assert_false((bool) preg_match('/[{,]\s*token\s*:/', $call), 'no data key named token');
}

// The times of a run as the API writes them (api_time()), from a function the
// panel has: 0 is no time.
function test_workspace_flows_canvas_run_times_are_iso_utc()
{
	pg_assert_same(null, ws_flow_time(0), 'none');
	pg_assert_same(null, ws_flow_time(''), 'empty');
	pg_assert_same('2026-10-14T17:46:40Z', ws_flow_time(1792000000), 'a moment');
	pg_assert_same('2026-10-14T17:46:40Z', ws_flow_time('1792000000'), 'as the row keeps it');

	foreach (array('ws_api_flow_run_present', 'ws_api_flow_run_step_present') as $presenter) {
		$body = ws_flows_canvas_test_function_source('includes/workspace/api_flows.php', $presenter);

		pg_assert_true($body !== '', $presenter . ' found');
		pg_assert_false(strpos($body, 'api_time(') !== false, $presenter . ' needs nothing only the API loads');
	}
}

// A run and its boxes as the canvas is answered: the API's shape, field for
// field, built without the database.
function test_workspace_flows_canvas_run_answer_is_the_api_shape()
{
	$graph = ws_flow_graph_normalize(array('nodes' => array(
		array('id' => 'manual_1', 'kind' => 'manual', 'label' => 'Return asked', 'x' => 0, 'y' => 0),
		array('id' => 'task_1', 'kind' => 'task', 'label' => 'Take it back', 'x' => 288, 'y' => 0, 'config' => array('title' => 'Take it back')),
		array('id' => 'end_1', 'kind' => 'end', 'x' => 576, 'y' => 0),
	), 'edges' => array(array('from' => 'manual_1', 'to' => 'task_1'), array('from' => 'task_1', 'to' => 'end_1', 'on' => 'done'))));
	$run = array('id' => '12', 'flow_id' => '7', 'version_id' => '30', 'status' => 'waiting', 'access' => 'read', 'started_by' => '4', 'actor_id' => '1',
		'context' => json_encode(array('trigger' => 'manual', 'node' => 'manual_1', 'channel_id' => 11, 'flow_name' => 'Returns')), 'boxes_run' => '1',
		'started_at' => '1792000000', 'updated_at' => '1792000060', 'finished_at' => '0');
	$steps = array(
		array('node_id' => 'manual_1', 'status' => 'done', 'outcome' => 'next', 'effect' => '', 'attempt' => '1', 'ready_at' => '1792000000', 'claimed_at' => '1792000000', 'finished_at' => '1792000000', 'result' => ws_flow_result_pack('Started by Ayşe.')),
		array('node_id' => 'task_1', 'status' => 'waiting', 'outcome' => '', 'effect' => 'task:41', 'attempt' => '1', 'ready_at' => '1792000000', 'claimed_at' => '1792000001', 'finished_at' => '0', 'result' => ws_flow_result_pack('task T-41 opened', array('task_id' => 41))),
	);

	$full = ws_api_flow_run_present(array('id' => 4, 'role' => 0, 'member' => true, 'contacts' => true, 'ecommerce' => true), $run, 2, $steps, $graph);
	$brief = ws_api_flow_run_present(array('id' => 9), $run, 2);

	pg_assert_same(array_keys(ws_api_flow_run_schema()), array_keys($full), 'run fields');
	pg_assert_same(array_keys(ws_api_flow_run_step_schema()), array_keys($full['steps'][1]), 'box fields');
	pg_assert_same(array(12, 'waiting', 11, '2026-10-14T17:46:40Z', null), array($full['id'], $full['status'], $full['channel_id'], $full['started_at'], $full['finished_at']), 'typed, times in UTC');
	pg_assert_true($full['can_cancel'], 'its starter may cancel it');
	pg_assert_false($brief['can_cancel'], 'another reader may not');
	pg_assert_same(null, $brief['steps'], 'a listing carries no boxes');
	pg_assert_same('task T-41 opened', $full['result'], 'the flag shows the open box, the latest');
	pg_assert_same('', $brief['result'], 'a listing gets its results passed in');
	pg_assert_same('Done.', ws_api_flow_run_present(array('id' => 9), $run, 2, null, null, 'Done.')['result']);
	pg_assert_same(array('task_1', 'waiting', 41, 'task T-41 opened', '2026-10-14T17:46:41Z'), array($full['steps'][1]['node_id'], $full['steps'][1]['status'], $full['steps'][1]['task_id'], $full['steps'][1]['result'], $full['steps'][1]['started_at']), 'the waiting box and its task');
	pg_assert_contains('"config":{}', json_encode($full['graph']), 'the graph as the canvas reads it');
}

// The states the canvas draws for a run and its boxes are the runner's, and
// a box the run has not reached yet has its own word.
function test_workspace_flows_canvas_run_states_are_the_runners()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$read = function ($name) use ($script) {
		$start = strpos($script, 'var ' . $name . ' = {');
		$end = ($start !== false) ? strpos($script, '};', $start) : false;

		preg_match_all('/^\s+([a-z]+): \[/m', (($start !== false) && ($end !== false)) ? substr($script, $start, $end - $start) : '', $found);

		return $found[1];
	};

	pg_assert_same(array_keys(ws_flow_run_statuses()), $read('RUN_STATES'), 'run states');
	pg_assert_same(array_merge(array_keys(ws_flow_step_statuses()), array('none')), $read('STEP_STATES'), 'box states, and none');
}

// Every fl_ text ws_flow_js_strings() hands over is read by a script: by its
// literal name, or as a keyboard row built from its name.
function test_workspace_flows_canvas_every_text_is_read()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$channels = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	// The run's flag, shared by the canvas and the channel screen.
	$channels .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_flag.js');
	// The quick setup's dialog.
	$channels .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_quick.js');
	// The assistant box's Permissions tab.
	$channels .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_perm.js');
	// Its Limits and approval tab.
	$channels .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_limits.js');
	// Its Job tab's outside sources.
	$channels .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_outside.js');
	$channels .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_second.js');
	$channels .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_ready.js');
	$channels .= (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_notes.js');

	preg_match_all("/'(fl_[a-z_]+)'\\s*=>/", ws_flows_canvas_test_strings_source(), $handed);

	pg_assert_true(count($handed[1]) > 50, 'keys found');
	pg_assert_same(array_keys(ws_flow_js_strings()), $handed[1], 'every key written once, in order');

	foreach ($handed[1] as $key) {
		$row = (strpos($key, 'fl_key_') === 0) && (strpos($script, "'" . substr($key, 7) . "'") !== false);

		pg_assert_true($row || (strpos($script . $channels, "'" . $key . "'") !== false), 'read by a script: ' . $key);
	}

	foreach (array('fl_share', 'fl_shared_with', 'fl_level_view', 'fl_level_run', 'fl_level_edit') as $key) {
		pg_assert_true(isset(ws_flow_js_strings()[$key]), 'handed over: ' . $key);
	}
}

// The share actions decide nothing themselves: the share writers' checks
// refuse what they refuse (the API's share routes call the same), and the
// list is the store's, in the API's shape.
function test_workspace_flows_canvas_share_actions_use_the_share_writers()
{
	$flow = "ws_flow_for(\$viewer, (int) (\$request['flow_id'] ?? 0), 'view')";
	$expected = array(
		'ws_flow_shares'       => array($flow, 'ws_action_flow_shares_answer('),
		'ws_flow_share_set'    => array($flow, 'ws_flow_share_set($viewer, $flow, ws_action_flow_share_fields($request))', 'ws_action_flow_shares_answer('),
		'ws_flow_share_remove' => array($flow, "ws_flow_share_remove(\$viewer, \$flow, (int) (\$request['share_id'] ?? 0))", 'ws_action_flow_shares_answer('),
	);

	foreach ($expected as $action => $needles) {
		$case = ws_flows_canvas_test_case_source($action);

		pg_assert_true($case !== '', $action . ' case found');

		foreach ($needles as $needle) {
			pg_assert_contains($needle, $case, $action . ': ' . $needle);
		}

		pg_assert_false(strpos($case, 'ws_flow_access(') !== false, $action . ' asks no access of its own');
	}

	$answer = ws_flows_canvas_test_function_source('includes/workspace/actions.php', 'ws_action_flow_shares_answer');

	pg_assert_contains('ws_flow_shares_list($viewer, $flow)', $answer, 'the store lists them');
	pg_assert_contains('ws_api_flow_share_present', $answer, 'in the API\'s shape');
	pg_assert_contains('ws_flow_share_manager($viewer, $flow)', $answer, 'with whether the person manages them');
}

// Only what a share may carry is passed on: the kind, the id and the level.
function test_workspace_flows_canvas_share_fields()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_same(array('target_type' => '', 'target_id' => 0, 'level' => 'view'), ws_action_flow_share_fields(array()), 'nothing sent');
	pg_assert_same(
		array('target_type' => 'user', 'target_id' => 12, 'level' => 'edit'),
		ws_action_flow_share_fields(array('flow_id' => 4, 'token' => 'x', 'target_type' => 'user', 'target_id' => '12', 'level' => 'edit', 'owner_id' => 9)),
		'the three fields, the id an integer'
	);
}

// The canvas sends the share actions and draws a share's level with the
// level texts, and shows the dialog's controls to whoever manages the shares.
function test_workspace_flows_canvas_share_dialog_is_drawn_by_the_script()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	// The list is read with ws_flow_shares; every change goes through
	// shareRequest(), which sends it and draws the list from the answer.
	foreach (array("K.api('ws_flow_shares'", "shareRequest('ws_flow_share_set'", "shareRequest('ws_flow_share_remove'") as $call) {
		pg_assert_contains($call, $script);
	}

	$start = strpos($script, 'function shareRequest(');
	$request = ($start !== false) ? substr($script, $start, (int) strpos($script, "\n    }\n", $start) - $start) : '';

	pg_assert_contains('K.api(action, data)', $request, 'shareRequest() sends the action');
	pg_assert_contains('share.data = answer', $request, 'and keeps the list it answers');

	pg_assert_contains('data.manage', $script, 'the controls follow the answer');
	pg_assert_contains('flow.manage', $script, 'the menu item follows the flow');
}

// One top-level function of workspace_flow.js, as written: from its line to
// the closing brace at its own indent ('' when it is not there).
function ws_flows_canvas_test_script_function($script, $name)
{
	if (!preg_match('/^( *)function ' . preg_quote($name, '/') . '\(/m', $script, $found, PREG_OFFSET_CAPTURE)) {
		return '';
	}

	$close = "\n" . $found[1][0] . "}\n";
	$end = strpos($script, $close, $found[0][1]);

	return ($end !== false) ? substr($script, $found[0][1], $end - $found[0][1] + strlen($close)) : '';
}

// Stand-ins for what the canvas functions read of the page and of the
// Workspace kit: elements that keep their children, text and listeners,
// K.api answering from a queue, timers kept to be fired by hand, t() that
// gives the key with its values.
function ws_flows_canvas_test_stage()
{
	return <<<'JS'
var calls = [], answers = [], failed = [], announced = [], timers = [];
function FakeNode(tag, className, text) {
    var self = this;
    this.tag = tag;
    this.className = className || '';
    this.textContent = ((text === undefined) || (text === null)) ? '' : String(text);
    this.children = [];
    this.attrs = {};
    this.listeners = {};
    this.disabled = false;
    this.classList = {
        add: function (name) { self.mark(name, true); },
        remove: function (name) { self.mark(name, false); },
        toggle: function (name, on) { self.mark(name, (on === undefined) ? !self.classList.contains(name) : !!on); },
        contains: function (name) { return (' ' + self.className + ' ').indexOf(' ' + name + ' ') !== -1; }
    };
}
FakeNode.prototype.mark = function (name, on) {
    var list = this.className.split(/\s+/).filter(function (item) { return item && (item !== name); });
    if (on) { list.push(name); }
    this.className = list.join(' ');
};
FakeNode.prototype.appendChild = function (child) { this.children.push(child); return child; };
FakeNode.prototype.setAttribute = function (name, value) { this.attrs[name] = String(value); };
FakeNode.prototype.getAttribute = function (name) { return Object.prototype.hasOwnProperty.call(this.attrs, name) ? this.attrs[name] : null; };
FakeNode.prototype.addEventListener = function (type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); };
FakeNode.prototype.click = function () { (this.listeners.click || []).forEach(function (fn) { fn({ button: 0 }); }); };
FakeNode.prototype.querySelector = function () { return null; };
FakeNode.prototype.querySelectorAll = function () { return []; };
FakeNode.prototype.contains = function () { return false; };
function textOf(node) { return [node.textContent].concat(node.children.map(textOf)).join(' ').replace(/\s+/g, ' ').trim(); }
function buttonsOf(node) { return node.children.reduce(function (all, child) { return all.concat(buttonsOf(child)); }, (node.tag === 'button') ? [node] : []); }
var el = function (tag, className, text) { return new FakeNode(tag, className, text); };
var t = function () { return Array.prototype.slice.call(arguments).join(' '); };
var K = {
    el: el,
    clear: function (node) { node.children = []; node.textContent = ''; return node; },
    icon: function (name) { return new FakeNode('i', 'bi ' + (name || '')); },
    button: function (className, label) { return new FakeNode('button', className, label); },
    lookButton: function (className, label) { return new FakeNode('button', className, label); },
    fail: function (error) { failed.push(error && error.message); },
    toast: function () {},
    api: function (action) { calls.push(action); var next = answers.shift(); return next ? next() : new Promise(function () {}); }
};
var window = {
    setTimeout: function (fn, ms) { timers.push({ fn: fn, ms: ms, live: true }); return timers.length; },
    clearTimeout: function (id) { if (id && timers[id - 1]) { timers[id - 1].live = false; } }
};
var document = { visibilityState: 'visible', activeElement: null, body: new FakeNode('body') };
var ui = { root: new FakeNode('div'), runBox: new FakeNode('div', 'wsf-run-bar d-none'), side: new FakeNode('aside'), app: new FakeNode('div'), outlineBox: new FakeNode('div'), boxes: new FakeNode('div') };
var state = {};
function live() { return timers.filter(function (timer) { return timer.live; }).map(function (timer) { return timer.ms; }); }
function fire() { var timer = timers.filter(function (item) { return item.live; }).pop(); timer.live = false; timer.fn(); }
function settle() { return new Promise(function (resolve) { setImmediate(resolve); }); }
// A refusal read from the server's JSON answer, as workspace.js's api() throws it.
function refused(message) { var error = new Error(message); error.field = ''; error.code = ''; error.stale = false; return Promise.reject(error); }
function keepFocus(draw) { draw(); }
function announce(text) { announced.push(text); }
function runBadge(states, status) { return el('span', 'wsf-run-badge', status); }
function personName(id) { return 'person ' + id; }
function when(value) { return String(value); }
var RUN_STATES = {};
JS;
}

// Runs the functions named, cut from workspace_flow.js as written (its
// POLL_* timings with them), after the stand-ins and before $script, and
// returns what $script prints as JSON. null without Node.
function ws_flows_canvas_test_node(array $names, $script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	// The canvas core's helpers (assets/js/pg_graph_canvas.js) are looked
	// up after the flow canvas's own functions.
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js') . "\n" . (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_graph_canvas.js'));
	$body = ws_flows_canvas_test_stage() . "\n";

	// The kit's Turkish-aware fold, taken from workspace.js as the page has it.
	$kit = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$body .= ws_flows_canvas_test_script_function($kit, 'foldText') . "K.foldText = foldText;\n";

	preg_match_all('/^ *var POLL_[A-Z_]+ = [0-9.]+;$/m', $source, $timings);
	$body .= implode("\n", $timings[0]) . "\n";

	// The token helpers every reader of a value token calls, and the flow's
	// variables, which every value list offers.
	$names = array_unique(array_merge($names, array('tokenBare', 'tokenFallback', 'tokenWith', 'holdsToken', 'flowVariables', 'leadsBack'), in_array('runValue', $names, true) ? array('runValueOf', 'runStepOf', 'loopValueOf') : array()));

	// A box of a run is read at the round picked for its loop.
	if (array_intersect(array('stepOf', 'passText'), $names)) {
		$names = array_unique(array_merge($names, array('stepOf', 'runRows', 'pickedRound', 'roundKey', 'runRounds', 'flowLoops', 'loopOf', 'returnOf', 'flowReturns', 'reachedFrom')));
	}

	preg_match('/^ *var VAR_TOKEN = [^\n]*;\n/m', $source, $variable);
	$body .= $variable[0] ?? '';

	// A setting's line names its values, whose token a script may bring itself.
	if (in_array('valueLabel', $names, true) && (strpos($script, 'var VALUE_TOKEN') === false)) {
		preg_match('/^ *var VALUE_TOKEN = [^\n]*;\n/m', $source, $value);
		$body .= $value[0] ?? '';
	}


	// A field splits its help (helpSplit(), the "?" of helpAsk()); a value
	// text cuts its chips out with valueParts() and an e-mail's words.
	if (in_array('field', $names, true) || in_array('valueField', $names, true)) {
		$names = array_unique(array_merge($names, array('helpSplit', 'helpAsk')));
		preg_match('/^ *var HELP_LINE = [^\n]*;\n/m', $source, $line);
		$body .= $line[0] ?? '';
	}

	if (array_intersect(array('drawValues', 'valueInput', 'valueField'), $names)) {
		$names = array_unique(array_merge($names, array('valueParts', 'valueWords', 'mailWordNames')));
	}

	foreach ($names as $name) {
		$function = ws_flows_canvas_test_script_function($source, $name);

		pg_assert_true($function !== '', 'workspace_flow.js has ' . $name . '()');
		$body .= $function . "\n";
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwsflow');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $body . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A look at an open run that the server refuses (the flow binned with its
// runs, the channel no longer read, the session ended: a JSON answer, which
// api() gives a code) is final: no further look, and the bar over the canvas
// says why and that the run is no longer followed. A look that got no answer
// (a network failure, a server error page without JSON) is tried again,
// later each time, with a word in the bar that goes once a look succeeds.
// Before, a refusal stopped the looks without a word, and the run kept
// showing as still going with its Cancel.
function test_workspace_flows_canvas_run_poll_failures_are_told()
{
	$result = ws_flows_canvas_test_node(
		array('runOpen', 'stopPoll', 'schedulePoll', 'pollRun', 'pollDone', 'pollResume', 'pollFailed', 'drawRunBar', 'runSide', 'startedBy'),
		<<<'JS'
function applyRun(run) { state.run = run; return false; }
function drawRunViews() { drawRunBar(); K.clear(ui.side); runSide(); }
function closeRun() {}
function tick() {}
function fresh() {
    state = { run: { id: 12, flow_id: 7, status: 'running', version: 2, can_cancel: true, started_by: 4, started_at: 'a', finished_at: null, steps: [] }, poll: { timer: 0, delay: POLL_FIRST, busy: 0 }, outline: true, refocus: '' };
    timers = [];
    announced = [];
    K.clear(ui.runBox);
    K.clear(ui.side);
}
(async function () {
    var out = {};

    fresh();
    answers.push(function () { return refused('That run could not be found.'); });
    pollRun();
    await settle();
    out.refused = { looks: live(), bar: textOf(ui.runBox), side: textOf(ui.side), sideButtons: buttonsOf(ui.side).map(textOf), told: announced.length, cancel: state.run.can_cancel };
    schedulePoll(0);
    out.refused.again = live();

    fresh();
    answers.push(function () { return Promise.reject(new TypeError('Failed to fetch')); });
    pollRun();
    await settle();
    out.unreached = { looks: live(), bar: textOf(ui.runBox), told: announced.length };
    answers.push(function () { return Promise.reject(new Error('Something went wrong.')); });
    fire();
    await settle();
    out.unreached.second = live();
    out.unreached.toldOnce = announced.length;
    answers.push(function () { return Promise.resolve({ run: state.run, due: false }); });
    fire();
    await settle();
    out.unreached.healed = textOf(ui.runBox);
    out.unreached.next = live().length;

    console.log(JSON.stringify(out));
})();
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_true(is_array($result), 'the script printed its result');

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array(), $result['refused']['looks'], 'a refusal is not read again');
	pg_assert_contains('That run could not be found.', $result['refused']['bar'], 'the bar says why');
	pg_assert_contains('fl_run_lost', $result['refused']['bar'], 'and that the run is no longer followed');
	pg_assert_true($result['refused']['told'] > 0, 'screen readers are told');
	pg_assert_false($result['refused']['cancel'], 'a run that cannot be read offers no Cancel');
	pg_assert_false(in_array('fl_run_cancel', $result['refused']['sideButtons'], true), 'nor does its side panel');
	pg_assert_false(strpos($result['refused']['side'], 'fl_run_open') !== false, 'the side panel no longer says it is still going');
	pg_assert_contains('fl_run_lost', $result['refused']['side'], 'but that it is shown as last read');
	pg_assert_same(array(), $result['refused']['again'], 'a tab shown again or the screen\'s tick does not read it again');

	pg_assert_same(array(4000), $result['unreached']['looks'], 'no answer: read again later');
	pg_assert_contains('fl_run_unreached', $result['unreached']['bar'], 'the bar says it is tried again');
	pg_assert_same(1, $result['unreached']['told'], 'screen readers are told');
	pg_assert_same(array(8000), $result['unreached']['second'], 'a server error page waits longer still');
	pg_assert_same(1, $result['unreached']['toldOnce'], 'told once while it lasts');
	pg_assert_false(strpos($result['unreached']['healed'], 'fl_run_unreached') !== false, 'the word goes once a look succeeds');
	pg_assert_same(1, $result['unreached']['next'], 'and the run keeps being read');
}

// The runs list that could not be loaded says so, with the reason and a
// way to load it again, instead of "This flow has not run yet."
function test_workspace_flows_canvas_runs_list_failure_is_told()
{
	$result = ws_flows_canvas_test_node(
		array('loadRuns', 'loadStartsWaiting', 'noRunText', 'runsStatusLine', 'runsSide', 'startedBy', 'loadRunList', 'sideRunList'),
		<<<'JS'
function drawSettings() { K.clear(ui.side); runsSide(); }
function openRun() {}
state = { flow: { id: 7 }, panel: 'runs', run: null, selected: null, outline: false, opening: {}, refocus: '', runs: { flow: 7, items: [], next: null, loading: false } };
(async function () {
    var out = {};

    answers.push(function () { return refused('That flow could not be found.'); });
    loadRuns(false);
    await settle();
    drawSettings();
    out.failed = textOf(ui.side);
    // The filters All, Open and Failed stand over the list.
    var retry = buttonsOf(ui.side).filter(function (node) { return textOf(node).indexOf('fl_retry') !== -1; });
    out.buttons = retry.length;
    answers.push(function () { return Promise.resolve({ runs: [{ id: 31, flow_id: 7, status: 'done', version: 2, started_by: 4, started_at: 'a', finished_at: 'b' }], next: null }); });

    if (retry.length) {
        retry[0].click();
    }

    out.again = textOf(ui.side);
    await settle();
    drawSettings();
    out.loaded = textOf(ui.side);
    out.calls = calls.length;

    console.log(JSON.stringify(out));
})();
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_true(is_array($result), 'the script printed its result');

	if (!is_array($result)) {
		return;
	}

	pg_assert_false(strpos($result['failed'], 'fl_runs_none') !== false, 'a failed load is not "has not run yet"');
	pg_assert_contains('That flow could not be found.', $result['failed'], 'the reason');
	pg_assert_contains('fl_retry', $result['failed'], 'a way to load it again');
	pg_assert_same(1, $result['buttons'], 'one button');
	pg_assert_contains('loading', $result['again'], 'loading again shows at once');
	pg_assert_contains('fl_run_name 31', $result['loaded'], 'then the runs');
	pg_assert_same(2, $result['calls'], 'read twice');
}

// A flow that starts on a join says over its runs how many wait for their
// turn, read again as the list is; a flow with no number says nothing.
function test_workspace_flows_canvas_runs_say_how_many_wait()
{
	$result = ws_flows_canvas_test_node(
		array('loadRuns', 'loadStartsWaiting', 'noRunText', 'runsStatusLine', 'runsSide', 'startedBy', 'loadRunList', 'sideRunList'),
		<<<'JS'
function drawSettings() { K.clear(ui.side); runsSide(); }
function openRun() {}
function keepFocus(work) { work(); }
var list = function () { return { flow: 7, items: [], next: null, loading: false }; };
state = { flow: { id: 7, status: 'live', starts_waiting: { count: 240, hourly: 60 } }, panel: 'runs', run: null, selected: null, outline: false, opening: {}, refocus: '', runs: list() };
(async function () {
    var out = {};

    answers.push(function () { return Promise.resolve({ flow: { starts_waiting: { count: 180, hourly: 60 } } }); });
    answers.push(function () { return Promise.resolve({ runs: [], next: null }); });
    drawSettings();
    out.opened = textOf(ui.side);
    loadRuns(false);
    await settle();
    out.read = textOf(ui.side);
    out.calls = calls.length;
    state.flow.status = 'paused';
    drawSettings();
    out.paused = textOf(ui.side);
    state.flow.starts_waiting = { count: 0, hourly: 60 };
    drawSettings();
    out.none = textOf(ui.side);
    state.flow.starts_waiting = null;
    state.runs = list();
    answers.push(function () { return Promise.resolve({ runs: [], next: null }); });
    loadRuns(false);
    await settle();
    out.other = calls.length - out.calls;

    console.log(JSON.stringify(out));
})();
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_true(is_array($result), 'the script printed its result');

	if (!is_array($result)) {
		return;
	}

	pg_assert_contains('fl_runs_waiting 240 60', $result['opened']);
	pg_assert_contains('fl_runs_waiting 180 60', $result['read'], 'the number of now');
	pg_assert_same(2, $result['calls'], 'the flow and its runs');
	pg_assert_contains('fl_runs_waiting_paused 180 60', $result['paused']);
	pg_assert_false(strpos($result['none'], 'fl_runs_waiting') !== false, 'nobody waits');
	pg_assert_same(1, $result['other'], 'a flow with no joins reads its runs alone');
}

// The two lists of runs in the side panel, the flow's and a count's, are read
// and drawn by the same part: loading until the first answer, a page after
// the other, a failed load told with its reason and a way to do the same load
// again (the older page too, with the runs read before kept), and the late
// answer of a list replaced meanwhile left aside. Each keeps its rows' words.
function test_workspace_flows_canvas_both_run_lists_share_load_more_and_retry()
{
	$result = ws_flows_canvas_test_node(
		array('loadRuns', 'loadStartsWaiting', 'noRunText', 'runsStatusLine', 'runsSide', 'startedBy', 'loadCountRuns', 'countsSide', 'countRunLine', 'countShown', 'loadRunList', 'sideRunList'),
		<<<'JS'
var asked = [];
K.api = function (action, query) {
    return new Promise(function (resolve, reject) { asked.push({ query: query, resolve: resolve, reject: reject }); });
};
function openRun() {}
function closeCount() {}
function openCountInRuns() {}
function nodeById() { return null; }
function run(id) { return { id: id, flow_id: 7, status: 'done', version: 2, started_by: 4, started_at: 'a', finished_at: 'b', at: { status: 'done', finished_at: 'c' } }; }
function empty() { return { flow: 7, items: [], next: null, loading: false, error: '' }; }
var LISTS = {
    runs: { load: loadRuns, side: runsSide, renew: function () { state.runs = empty(); } },
    counts: { load: loadCountRuns, side: countsSide, renew: function () { state.counts.list = empty(); state.counts.chosen = { node: 'box_1', state: 'passed', n: 3, label: '3 passed', days: 7 }; } }
};
var current;
function drawSettings() { K.clear(ui.side); current.side(); }
function button(word) { return buttonsOf(ui.side).filter(function (node) { return textOf(node).indexOf(word) === 0; })[0] || null; }
async function go(name) {
    var out = {};

    current = LISTS[name];
    asked = [];
    failed = [];
    state = { flow: { id: 7 }, panel: name, run: null, selected: null, outline: false, opening: {}, refocus: '', runs: empty(), counts: { flow: 7, days: 7 } };
    current.renew();

    drawSettings();
    out.before = textOf(ui.side);
    current.load(false);
    current.load(false);
    out.once = asked.length;
    out.first = asked[0].query;
    asked[0].reject(new Error('No answer.'));
    await settle();
    out.failed = { text: textOf(ui.side), told: failed.length, retry: !!button('fl_retry') };
    button('fl_retry').click();
    out.again = textOf(ui.side);
    asked[1].resolve({ runs: [run(9), run(8)], next: 8 });
    await settle();
    out.loaded = textOf(ui.side);

    button('fl_runs_more').click();
    out.more = asked[2].query.before_id;
    asked[2].reject(new Error('Gone away.'));
    await settle();
    out.moreFailed = { text: textOf(ui.side), more: !!button('fl_runs_more'), focus: state.refocus };
    button('fl_retry').click();
    out.moreAgain = { text: textOf(ui.side), waits: !!button('fl_runs_more') && button('fl_runs_more').disabled, before: asked[3].query.before_id };
    asked[3].resolve({ runs: [run(7)], next: null });
    await settle();
    out.all = { text: textOf(ui.side), more: !!button('fl_runs_more'), focus: state.refocus, items: (name === 'runs' ? state.runs : state.counts.list).items.map(function (item) { return item.id; }) };

    // Two loads of lists replaced since: one answers late, one fails late.
    current.renew();
    current.load(false);
    current.renew();
    current.load(false);
    current.renew();
    current.load(false);
    asked[6].resolve({ runs: [run(20)], next: null });
    await settle();
    state.refocus = '';
    failed = [];
    asked[4].resolve({ runs: [run(5)], next: null });
    asked[5].reject(new Error('Too late.'));
    await settle();
    out.lateDrawn = textOf(ui.side);
    drawSettings();
    out.late = { text: textOf(ui.side), told: failed.length, focus: state.refocus };

    // A box chosen while the list loads: its settings are left alone.
    current.renew();
    current.load(false);
    drawSettings();
    state.selected = { type: 'node', id: 'box_1' };
    K.clear(ui.side);
    asked[7].reject(new Error('Covered.'));
    await settle();
    out.covered = [textOf(ui.side), failed.length];
    state.selected = null;
    drawSettings();
    out.uncovered = textOf(ui.side);

    current.renew();
    current.load(false);
    asked[8].resolve({ runs: [], next: null });
    await settle();
    out.none = textOf(ui.side);

    return out;
}
(async function () {
    console.log(JSON.stringify({ runs: await go('runs'), counts: await go('counts') }));
})();
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_true(is_array($result), 'the script printed its result');

	if (!is_array($result)) {
		return;
	}

	$none = array('runs' => 'fl_runs_none', 'counts' => 'fl_counts_none');
	$line = array('runs' => 'fl_run_ended b', 'counts' => 'fl_counts_passed_at c');

	foreach ($result as $name => $list) {
		$has = function ($text, $word) {
			return strpos($text, $word) !== false;
		};

		pg_assert_contains('loading', $list['before'], $name . ': loading before the first answer');
		pg_assert_false($has($list['before'], $none[$name]), $name . ': not "none" before it');
		pg_assert_same(1, $list['once'], $name . ': one load at a time');
		pg_assert_same(array(7, 0), array($list['first']['flow_id'], $list['first']['before_id']), $name . ': the first page');
		pg_assert_contains('fl_runs_failed No answer.', $list['failed']['text'], $name . ': a failed load says so and why');
		pg_assert_false($has($list['failed']['text'], $none[$name]), $name . ': a failed load is not "none"');
		pg_assert_same(1, $list['failed']['told'], $name . ': and is told once');
		pg_assert_true($list['failed']['retry'], $name . ': with a retry');
		pg_assert_contains('loading', $list['again'], $name . ': the retry shows it loads');
		pg_assert_contains('fl_run_name 9', $list['loaded'], $name . ': then the runs');
		pg_assert_contains($line[$name], $list['loaded'], $name . ': in the words of its own rows');
		pg_assert_same(8, $list['more'], $name . ': more asks for the runs before the last');
		pg_assert_contains('fl_run_name 9', $list['moreFailed']['text'], $name . ': an older page that failed keeps the runs read');
		pg_assert_contains('fl_runs_failed Gone away.', $list['moreFailed']['text'], $name . ': and says so');
		pg_assert_false($list['moreFailed']['more'], $name . ': its retry stands for the button');
		pg_assert_same('runs-retry', $list['moreFailed']['focus'], $name . ': and takes the focus');
		pg_assert_same(8, $list['moreAgain']['before'], $name . ': the retry asks for the same page');
		pg_assert_true($list['moreAgain']['waits'], $name . ': the button waits meanwhile');
		pg_assert_false($has($list['moreAgain']['text'], 'fl_runs_failed'), $name . ': the failure goes');
		pg_assert_same(array(9, 8, 7), $list['all']['items'], $name . ': the older page follows');
		pg_assert_false($list['all']['more'], $name . ': no more after the last page');
		pg_assert_same('run-7', $list['all']['focus'], $name . ': its first run takes the focus');
		pg_assert_contains('fl_run_name 20', $list['lateDrawn'], $name . ': the newest list stays drawn');
		pg_assert_contains('fl_run_name 20', $list['late']['text'], $name . ': a late answer does not replace it');
		pg_assert_false($has($list['late']['text'], 'fl_run_name 5'), $name . ': nor adds to it');
		pg_assert_same(array(0, ''), array($list['late']['told'], $list['late']['focus']), $name . ': nor says anything or takes the focus');
		pg_assert_same(array('', 0), $list['covered'], $name . ': a box chosen meanwhile keeps the panel');
		pg_assert_contains('fl_runs_failed Covered.', $list['uncovered'], $name . ': the list back says what failed');
		pg_assert_contains($none[$name], $list['none'], $name . ': no run, in its own words');
	}

	pg_assert_same(array('box_1', 'passed', 7), array($result['counts']['first']['node'], $result['counts']['first']['state'], $result['counts']['first']['days']), 'the count\'s own runs');
	pg_assert_false(isset($result['runs']['first']['node']), 'the flow\'s runs are not narrowed');
}

// The value a condition box compares a record's field with is kept as the
// record keeps it, as the scheduled form sends it: an amount typed as 100 is
// 10000 minor units (and 10000 is shown as 100.00), yes or no '1' or '0', a
// day YYYY-MM-DD, a moment YYYY-MM-DD HH:MM:00, a decimal with a dot. What
// was typed used to be kept as it was, so "Price is more than 100" held for
// any price over 1.00. A count measured against a number asks for that
// number, 5 to start with, as the scheduled form does; it used to stay 0,
// which counts only the products out of stock.
function test_workspace_flows_canvas_condition_values_are_kept_as_the_field_holds_them()
{
	$result = ws_flows_canvas_test_node(
		array('field', 'textInput', 'dateInput', 'stepLists', 'changeInput', 'channelPick', 'siteDecimal', 'siteNumber', 'siteShown', 'shopMoney', 'currencyBeside', 'conditionValue', 'conditionCompare', 'conditionMetric'),
		<<<'JS'
var uid = 0;
var FL = {};
var BOOT = { channels: [] };
state = { edit: true };
// workspace.js's pgDateField(): the native type (the control's hook aside).
K.dateField = function (input, type) { input.type = type; return input; };
K.select = function (options, value) {
    var node = new FakeNode('select');
    options.forEach(function (option) {
        var item = new FakeNode('option', '', option[1]);
        item.value = String(option[0]);
        node.appendChild(item);
    });
    node.value = String(value);
    return node;
};
function refreshNode() {}
function drawSettings() {}
// The controls of the fields drawn into a box, in order.
function controls(box) { return box.children.map(function (wrap) { return wrap.children[1]; }); }
function enter(control, value) {
    control.value = value;
    // A select and a date box announce a change, a text box its input.
    (control.listeners[((control.tag === 'select') || !control.listeners.input) ? 'change' : 'input'] || []).forEach(function (fn) { fn(); });
}
// A field of a kind compared by op: the value control as drawn for what is
// kept, then what is kept once value is entered into it.
function compare(kind, op, kept, value) {
    var box = new FakeNode('div');
    var rule = { type: 'record', record: 'product', id: 12, field: 'f', op: op, value: kept };
    conditionCompare(box, { config: { rule: rule } }, rule, [[op, op]], { kind: kind, label: 'F', values: [], labels: {} });
    var control = controls(box)[1];
    var out = { tag: control ? control.tag : '', type: control ? (control.type || '') : '', shown: control ? control.value : null, options: control ? control.children.map(function (item) { return item.value; }) : [] };
    if (control) {
        enter(control, value);
    }
    out.kept = rule.value;
    return out;
}
var out = {
    money: compare('money', 'gt', '10000', '100'),
    cents: compare('money', 'lt', '', '12.5'),
    yes: compare('bool', 'eq', '', '1'),
    no: compare('bool', 'eq', '1', '0'),
    day: compare('date', 'gt', '', '2026-11-01'),
    moment: compare('datetime', 'lt', '2026-10-26 14:30:00', '2026-11-01T09:15'),
    decimal: compare('decimal', 'gte', '', '18,5'),
    text: compare('text', 'contains', '', 'Ankara'),
    days: compare('date', 'within', '7', '10'),
    overdue: compare('date', 'overdue', '', '')
};
// A Turkish site: a comma marks the decimals, a dot groups thousands.
FL.decimal = ',';
out.turkish = ['1,500', '1.500', '1.250,5', '18,5', '1.5', '-0,25', '1.000.50', 'abc'].map(function (typed) { return compare('decimal', 'gte', '', typed).kept; });
out.turkishShown = compare('decimal', 'gte', '1.234', '1,234').shown;
FL.decimal = '.';
out.english = ['1,500', '1.5', '1,250.5'].map(function (typed) { return compare('decimal', 'gte', '', typed).kept; });
FL.steps = {
    metrics: [{ key: 'tasks_open', label: 'Open tasks', scope: 'channel' }, { key: 'stock_low', label: 'Products low in stock', scope: 'threshold' }],
    counts: ['gt'],
    operators: { gt: 'is more than' }
};
var rule = { type: 'metric', metric: '', param: 0, op: 'gt', value: '' };
var box = new FakeNode('div');
conditionMetric(box, { config: { rule: rule } }, rule);
enter(controls(box)[0], 'stock_low');
out.picked = rule.param;
box = new FakeNode('div');
conditionMetric(box, { config: { rule: rule } }, rule);
out.threshold = { label: textOf(box.children[1].children[0]), shown: controls(box)[1].value, type: controls(box)[1].type || '' };
enter(controls(box)[1], '3');
out.threshold.kept = rule.param;
enter(controls(box)[0], 'tasks_open');
out.channel = rule.param;
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_true(is_array($result), 'the script printed its result');

	if (!is_array($result)) {
		return;
	}

	pg_assert_same('100.00', $result['money']['shown'], 'minor units shown as a decimal');
	pg_assert_same('10000', $result['money']['kept'], 'an amount typed as 100 kept in minor units');
	pg_assert_same('1250', $result['cents']['kept'], 'and 12.5 as 1250');
	pg_assert_same(array('select', array('1', '0')), array($result['yes']['tag'], $result['yes']['options']), 'yes or no picked from two');
	pg_assert_same('1', $result['yes']['kept'], 'yes kept as "1"');
	pg_assert_same('1', $result['no']['shown'], '"1" shown as yes');
	pg_assert_same('0', $result['no']['kept'], 'no kept as "0"');
	pg_assert_same('date', $result['day']['type'], 'a day picked as a date');
	pg_assert_same('2026-11-01', $result['day']['kept'], 'kept as YYYY-MM-DD');
	pg_assert_same(array('datetime-local', '2026-10-26T14:30'), array($result['moment']['type'], $result['moment']['shown']), 'a moment picked as one');
	pg_assert_same('2026-11-01 09:15:00', $result['moment']['kept'], 'kept as the record keeps it');
	pg_assert_same('18.5', $result['decimal']['kept'], 'a decimal comma kept as a dot');
	pg_assert_same(array('1.5', '1500', '1250.5', '18.5', '1.5', '-0.25', '1.000.50', 'abc'), $result['turkish'], 'a Turkish number kept as the machine number it means; no number kept as typed');
	pg_assert_same('1,234', $result['turkishShown'], 'a kept decimal shown the Turkish way, so it reads back the same');
	pg_assert_same(array('1500', '1.5', '1250.5'), $result['english'], 'an English comma groups thousands');
	pg_assert_same(array('text', 'Ankara'), array($result['text']['type'], $result['text']['kept']), 'a text as typed');
	pg_assert_same(array('text', '10'), array($result['days']['type'], $result['days']['kept']), '"falls within the next days" takes a number of days');
	pg_assert_same('', $result['overdue']['tag'], '"has gone by" takes no value');

	pg_assert_same(5, $result['picked'], 'a count against a number starts at 5');
	pg_assert_same(array('fl_cond_threshold', '5', 'number'), array($result['threshold']['label'], $result['threshold']['shown'], $result['threshold']['type']), 'and asks for it');
	pg_assert_same(3, $result['threshold']['kept'], 'what is typed is kept');
	pg_assert_same(0, $result['channel'], 'a count of a channel\'s tasks starts at every channel');
}

// "Add value" offers what started the run and the boxes before the box, in
// arrow order, each with the fields the server lets {{node.*}} and
// {{trigger.*}} read: a web check's by its mode, a report's counts by the
// counts it sends, an event's by the event. A box after the reader, the box
// itself and a start that gives nothing are not offered. A box that may not
// have run is marked as the reference check warns about it
// (ws_flow_sure_before()): a condition's branch, not the boxes every way in
// passes. Before, the builder typed {{node.<id>.<field>}} with ids the
// canvas never shows.
function test_workspace_flows_canvas_value_picker_offers_the_boxes_before()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf', 'valueGroups'),
		<<<'JS'
var KINDS = {
    event: { into: false, out: ['next'] },
    manual: { into: false, out: ['next'] },
    web_check: { name: 'Check a web address', into: true, out: ['done', 'failed'] },
    condition: { name: 'Condition', into: true, out: ['yes', 'no'] },
    report: { name: 'Report', into: true, out: ['done', 'failed'] },
    post: { name: 'Post', into: true, out: ['done', 'failed'] },
    email: { name: 'Email', into: true, out: ['done', 'failed'] }
};
var FL = {
    outputs: { web_check: [{ key: 'status_code', label: 'Status code', mode: 'status' }, { key: 'days_left', label: 'Days left', mode: 'ssl' }], report: [{ key: 'message_id', label: 'Message' }], post: [{ key: 'message_id', label: 'Message' }], condition: [], email: [{ key: 'sent', label: 'Sent' }] },
    trigger_outputs: { kinds: { event: [{ key: 'event', label: 'What happened' }, { key: 'record_id', label: 'Record' }], manual: [] }, events: { 'order.created': [{ key: 'order_number', label: 'Order number' }, { key: 'record_id', label: 'Again' }] } },
    steps: { metrics: [{ key: 'tasks_open', label: 'Open tasks' }] }
};
function box(id, kind, config, y) { return { id: id, kind: kind, label: '', config: config || {}, x: 0, y: y }; }
function groups(id) {
    return valueGroups(nodeById(id)).map(function (group) {
        return group.node.id + (group.skipped ? ' skipped' : '') + ': ' + group.values.map(function (value) { return value.token.slice(2, -2) + '=' + value.label; }).join(', ');
    });
}
state = { graph: { nodes: [
    box('event_1', 'event', { event: 'order.created' }, 0),
    box('web_check_1', 'web_check', { mode: 'ssl' }, 1),
    box('report_1', 'report', { metrics: [{ key: 'tasks_open', param: 4 }, { key: 'Bad-key', param: 0 }] }, 2),
    box('condition_1', 'condition', {}, 3),
    box('post_1', 'post', {}, 4),
    box('email_1', 'email', {}, 5)
], edges: [
    { from: 'event_1', to: 'web_check_1', on: 'next' },
    { from: 'web_check_1', to: 'report_1', on: 'done' },
    { from: 'report_1', to: 'condition_1', on: 'done' },
    { from: 'condition_1', to: 'post_1', on: 'yes' },
    { from: 'post_1', to: 'email_1', on: 'done' },
    { from: 'condition_1', to: 'email_1', on: 'no' }
] } };
var out = { email: groups('email_1'), web: groups('web_check_1') };
state.graph.nodes[0] = box('manual_1', 'manual', {}, 0);
state.graph.edges[0].from = 'manual_1';
out.manual = groups('web_check_1');
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		'event_1: trigger.event=What happened, trigger.record_id=Record, trigger.order_number=Order number',
		'web_check_1: node.web_check_1.text=fl_values_text, node.web_check_1.outcome=fl_values_outcome, node.web_check_1.status=fl_values_status, node.web_check_1.days_left=Days left',
		'report_1: node.report_1.text=fl_values_text, node.report_1.outcome=fl_values_outcome, node.report_1.status=fl_values_status, node.report_1.message_id=Message, node.report_1.tasks_open_4=Open tasks',
		'condition_1: node.condition_1.text=fl_values_text, node.condition_1.outcome=fl_values_outcome, node.condition_1.status=fl_values_status',
		'post_1 skipped: node.post_1.text=fl_values_text, node.post_1.outcome=fl_values_outcome, node.post_1.status=fl_values_status, node.post_1.message_id=Message',
	), $result['email'], 'the start, then every box before in arrow order; a branch marked');
	pg_assert_same(array('event_1: trigger.event=What happened, trigger.record_id=Record, trigger.order_number=Order number'), $result['web'], 'the first box after the start reads only the start');
	pg_assert_same(array(), $result['manual'], 'a start that gives nothing is not offered');
}

// A condition on a value (data-passing D7) offers the values "Add value"
// does, a branch that may be skipped marked; a number's comparisons include
// more and less, a text's "contains"; choosing a text value after "is more
// than" goes back to "is". The box reads the value's name.
function test_workspace_flows_canvas_condition_value_rule()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf', 'valueGroups', 'valueSources', 'valueNames',
			'field', 'textInput', 'changeInput', 'siteDecimal', 'siteNumber', 'siteShown', 'shopMoney', 'currencyBeside', 'conditionValue', 'conditionCompare', 'conditionValueRule', 'valueOps', 'startsOnTask', 'conditionFieldValue', 'conditionMeta'),
		<<<'JS'
var uid = 0;
var DAYS = {};
var VALUE_OPS = { number: ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty'], text: ['eq', 'neq', 'contains', 'empty', 'not_empty'] };
var KINDS = {
    manual: { into: false, out: ['next'] },
    web_check: { name: 'Check a web address', into: true, out: ['done', 'failed'] },
    condition: { name: 'Condition', into: true, out: ['yes', 'no'] },
    post: { name: 'Post', into: true, out: ['done', 'failed'] }
};
var FL = {
    outputs: { web_check: [{ key: 'status_code', type: 'number', label: 'Status code', mode: 'status' }], post: [{ key: 'message_id', type: 'number', label: 'Message' }], condition: [] },
    trigger_outputs: { kinds: { manual: [] }, events: {} },
    steps: { operators: { eq: 'is', neq: 'is not', gt: 'is more than', gte: 'is at least', lt: 'is less than', lte: 'is at most', contains: 'contains', empty: 'is empty', not_empty: 'is not empty' } }
};
K.select = function (options, value) {
    var node = new FakeNode('select');
    options.forEach(function (option) {
        var item = new FakeNode('option', '', option[1]);
        item.value = String(option[0]);
        node.appendChild(item);
    });
    node.value = String(value);
    return node;
};
var redrawn = 0;
function refreshNode() {}
function drawSettings() { redrawn++; }
function box(id, kind, y) { return { id: id, kind: kind, label: '', config: {}, x: 0, y: y }; }
state = { edit: true, graph: { nodes: [box('manual_1', 'manual', 0), box('web_check_1', 'web_check', 1), box('post_1', 'post', 2), box('condition_1', 'condition', 3), box('condition_2', 'condition', 4)], edges: [
    { from: 'manual_1', to: 'web_check_1', on: 'next' },
    { from: 'web_check_1', to: 'post_1', on: 'done' },
    { from: 'web_check_1', to: 'condition_1', on: 'failed' },
    { from: 'post_1', to: 'condition_1', on: 'done' }
] } };
function controls(box) { return box.children.map(function (wrap) { return wrap.children[1]; }); }
function options(select) { return select.children.map(function (item) { return item.value + '=' + item.textContent; }); }
var rule = { type: 'value', ref: '{{node.web_check_1.status_code}}', op: 'gt', value: '' };
var node = nodeById('condition_1');
node.config.rule = rule;
var form = new FakeNode('div');
conditionValueRule(form, node, rule);
var out = { values: options(controls(form)[0]), ops: options(controls(form)[1]).map(function (item) { return item.split('=')[0]; }), meta: conditionMeta(rule, node) };
// A number typed on a Turkish site stays as typed: the server reads it the
// site's way (ws_flow_typed_number()).
FL.decimal = ',';
var typed = controls(form)[2];
typed.value = '1,500';
typed.listeners.input.forEach(function (fn) { fn(); });
out.typed = rule.value;
var pick = controls(form)[0];
pick.value = '{{node.web_check_1.text}}';
pick.listeners.change.forEach(function (fn) { fn(); });
out.after = { ref: rule.ref, op: rule.op, redrawn: redrawn };
form = new FakeNode('div');
conditionValueRule(form, node, rule);
out.textOps = options(controls(form)[1]).map(function (item) { return item.split('=')[0]; });
form = new FakeNode('div');
conditionValueRule(form, nodeById('condition_2'), { type: 'value', ref: '', op: 'eq', value: '' });
out.alone = options(controls(form)[0]).length;
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		'=fl_cond_value_ref_pick',
		'{{node.web_check_1.text}}=Check a web address › fl_values_text',
		'{{node.web_check_1.outcome}}=Check a web address › fl_values_outcome',
		'{{node.web_check_1.status}}=Check a web address › fl_values_status',
		'{{node.web_check_1.status_code}}=Check a web address › Status code',
		'{{node.post_1.text}}=Post › fl_values_text (fl_values_skipped)',
		'{{node.post_1.outcome}}=Post › fl_values_outcome (fl_values_skipped)',
		'{{node.post_1.status}}=Post › fl_values_status (fl_values_skipped)',
		'{{node.post_1.message_id}}=Post › Message (fl_values_skipped)',
	), $result['values'], 'the boxes before, a branch marked');
	pg_assert_same(array('eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty'), $result['ops'], 'a number\'s comparisons');
	pg_assert_same('Check a web address › Status code', $result['meta'], 'the box reads the value\'s name');
	pg_assert_same('1,500', $result['typed'], 'a typed number kept as typed, not with its comma made a dot');
	pg_assert_same(array('ref' => '{{node.web_check_1.text}}', 'op' => 'eq', 'redrawn' => 1), $result['after'], 'a text after "is more than" goes back to "is"');
	pg_assert_same(array('eq', 'neq', 'contains', 'empty', 'not_empty'), $result['textOps'], 'a text\'s comparisons');
	pg_assert_same(1, $result['alone'], 'a box with nothing before offers no value');
}

// A value of the start that is one of a few (where a submitted form's record
// came from) is picked by its label; a value left from another field goes.
function test_workspace_flows_canvas_condition_one_of_a_few()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf', 'valueGroups', 'valueSources', 'valueNames',
			'field', 'textInput', 'changeInput', 'siteDecimal', 'siteNumber', 'siteShown', 'shopMoney', 'currencyBeside', 'conditionValue', 'conditionCompare', 'conditionValueRule', 'valueOps', 'startsOnTask', 'conditionFieldValue', 'conditionMeta'),
		<<<'JS'
var uid = 0;
var VALUE_OPS = { number: ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty'], text: ['eq', 'neq', 'contains', 'empty', 'not_empty'] };
var KINDS = { event: { into: false, out: ['next'] }, condition: { name: 'Condition', into: true, out: ['yes', 'no'] } };
var FL = {
    outputs: { condition: [] },
    trigger_outputs: { kinds: { event: [{ key: 'record_id', type: 'number', label: 'Record' }] }, events: { 'form.submitted': [{ key: 'source', type: 'text', label: 'Where from', values: { site: 'Sent on the site', order: 'Made by an order' } }] } },
    steps: { operators: { eq: 'is', neq: 'is not', contains: 'contains', empty: 'is empty', not_empty: 'is not empty' }, where: { operators: {}, types: {} }, task_fields: {} }
};
K.select = function (options, value) {
    var node = new FakeNode('select');
    options.forEach(function (option) {
        var item = new FakeNode('option', '', option[1]);
        item.value = String(option[0]);
        node.appendChild(item);
    });
    node.value = String(value);
    return node;
};
function refreshNode() {}
function drawSettings() {}
state = { edit: true, graph: { nodes: [{ id: 'start', kind: 'event', label: '', config: { event: 'form.submitted' }, x: 0, y: 0 }, { id: 'cond', kind: 'condition', label: '', config: {}, x: 0, y: 1 }], edges: [{ from: 'start', to: 'cond', on: 'next' }] } };
function controls(box) { return box.children.map(function (wrap) { return wrap.children[1]; }); }
function options(select) { return select.children.map(function (item) { return item.value + '=' + item.textContent; }); }
var rule = { type: 'value', ref: '{{trigger.record_id}}', op: 'gt', value: '7' };
var node = nodeById('cond');
node.config.rule = rule;
var form = new FakeNode('div');
conditionValueRule(form, node, rule);
var pick = controls(form)[0];
pick.value = '{{trigger.source}}';
pick.listeners.change.forEach(function (fn) { fn(); });
var out = { rule: [rule.op, rule.value] };
form = new FakeNode('div');
conditionValueRule(form, node, rule);
out.ops = options(controls(form)[1]).map(function (item) { return item.split('=')[0]; });
out.values = options(controls(form)[2]);
var value = controls(form)[2];
value.value = 'order';
value.listeners.change.forEach(function (fn) { fn(); });
out.kept = rule.value;
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('eq', ''), $result['rule'], 'the number typed for another value is gone');
	pg_assert_same(array('eq', 'neq', 'empty', 'not_empty'), $result['ops']);
	pg_assert_same(array('=fl_cond_value_pick', 'site=Sent on the site', 'order=Made by an order'), $result['values'], 'in words');
	pg_assert_same('order', $result['kept'], 'kept by its key');
}

// A condition on a task field: a start that waits for a task's event in one
// channel lists that channel's fields under "Task fields", each compared as
// a workflow table column of its type: a status chosen from its choices,
// money typed the site's way kept in minor units.
function test_workspace_flows_canvas_condition_task_field()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf', 'valueGroups',
			'field', 'textInput', 'changeInput', 'siteDecimal', 'siteNumber', 'siteShown', 'shopMoney', 'currencyBeside', 'conditionValue', 'conditionCompare', 'conditionValueRule', 'valueOps', 'startsOnTask', 'conditionFieldValue',
			'whereValueField', 'whereShown', 'whereKept', 'cellPlaces', 'cellShown', 'oneValue'),
		<<<'JS'
var uid = 0;
var VALUE_OPS = { number: ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty'], text: ['eq', 'neq', 'contains', 'empty', 'not_empty'] };
var KINDS = { event: { into: false, out: ['next'] }, condition: { name: 'Condition', into: true, out: ['yes', 'no'] } };
var FL = {
    decimal: ',',
    outputs: { condition: [] },
    trigger_outputs: { kinds: { event: [{ key: 'event', label: 'What happened' }] }, events: { 'workspace.task.status_changed': [{ key: 'title', label: 'Title' }] } },
    steps: {
        operators: { eq: 'is', neq: 'is not', gt: 'is more than', contains: 'contains', empty: 'is empty', not_empty: 'is not empty' },
        where: { operators: { starts: 'starts with' }, types: { money: ['eq', 'neq', 'lt', 'gt', 'lte', 'gte', 'empty', 'not_empty'], status: ['eq', 'neq', 'empty', 'not_empty'] } },
        task_fields: { 5: [{ id: 12, name: 'Budget', type: 'money', options: { decimals: 2 } }, { id: 16, name: 'Stage', type: 'status', options: { choices: [{ key: 'review', label: 'Review' }, { key: 'approved', label: 'Approved' }] } }] }
    }
};
K.select = function (options, value) {
    var node = new FakeNode('select');
    options.forEach(function (option) {
        var item = new FakeNode('option', '', option[1]);
        item.value = String(option[0]);
        node.appendChild(item);
    });
    node.value = String(value);
    return node;
};
function refreshNode() {}
function drawSettings() {}
state = { edit: true, graph: { nodes: [
    { id: 'event_1', kind: 'event', label: 'Start', config: { event: 'workspace.task.status_changed', channel_id: 5 }, x: 0, y: 0 },
    { id: 'condition_1', kind: 'condition', label: '', config: {}, x: 0, y: 1 }
], edges: [{ from: 'event_1', to: 'condition_1', on: 'next' }] } };
function controls(box) { return box.children.map(function (wrap) { return wrap.children[1]; }); }
var node = nodeById('condition_1');
var out = {};
var rule = { type: 'value', ref: '{{trigger.task_field_16}}', op: 'contains', value: '' };
node.config.rule = rule;
var form = new FakeNode('div');
conditionValueRule(form, node, rule);
var group = controls(form)[0].children.filter(function (item) { return item.tag === 'optgroup'; })[0];
out.group = group ? [group.label].concat(group.children.map(function (item) { return item.value + '=' + item.textContent + (item.selected ? '*' : ''); })) : [];
out.flat = controls(form)[0].children.filter(function (item) { return item.tag === 'option'; }).map(function (item) { return item.value; });
out.statusOps = controls(form)[1].children.map(function (item) { return item.value; });
out.statusValues = controls(form)[2].children.map(function (item) { return item.value; });
rule = { type: 'value', ref: '{{trigger.task_field_12}}', op: 'gt', value: '' };
node.config.rule = rule;
form = new FakeNode('div');
conditionValueRule(form, node, rule);
var typed = controls(form)[2];
typed.value = '10.000';
typed.listeners.input.forEach(function (fn) { fn(); });
out.money = rule.value;
state.graph.nodes[0].config.channel_id = 0;
out.anyChannel = boxValues(state.graph.nodes[0]).map(function (item) { return item.key; });
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('fl_cond_task_fields', '{{trigger.task_field_12}}=Budget', '{{trigger.task_field_16}}=Stage*'), $result['group'], 'the channel\'s fields under "Task fields", in order');
	pg_assert_same(array('', '{{trigger.event}}', '{{trigger.title}}'), $result['flat'], 'the start\'s own values above them');
	pg_assert_same(array('eq', 'neq', 'empty', 'not_empty'), $result['statusOps'], 'a status\'s comparisons as a table column\'s');
	pg_assert_same(array('', 'review', 'approved'), $result['statusValues'], 'a status chosen from its choices');
	pg_assert_same('1000000', $result['money'], 'money typed the site\'s way kept in minor units');
	pg_assert_same(array('event', 'title'), $result['anyChannel'], 'a start on any channel gives no task fields');
}

// The data threads drawn on the canvas are read from the references the
// fields hold (Flows T1): one per value and field, from the box that gives
// it (a start box for what started the run), typed and toned by type in
// turn; a value no box before gives has no source, one from a branch that
// may be skipped is marked; a value written twice in a field is one thread,
// in two fields two. A condition on a value reads its one value.
function test_workspace_flows_canvas_data_threads_come_from_the_fields()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$constants = '';

	foreach (array('VALUE_TOKEN', 'VALUE_FIELDS', 'THREAD_TONES') as $name) {
		pg_assert_true((bool) preg_match('/^( *)var ' . $name . ' = (?:[^\n]*;\n|\{\n.*?\n\1\};\n)/ms', $source, $found), 'workspace_flow.js has ' . $name);
		$constants .= $found[0];
	}

	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf', 'valueGroups', 'valueSources',
			'fieldTexts', 'dataThreads'),
		$constants . <<<'JS'
var KINDS = {
    event: { name: 'Event', into: false, out: ['next'] },
    web_check: { name: 'Check a web address', into: true, out: ['done', 'failed'] },
    condition: { name: 'Condition', into: true, out: ['yes', 'no'] },
    post: { name: 'Post', into: true, out: ['done', 'failed'] },
    email: { name: 'Email', into: true, out: ['done', 'failed'] }
};
var FL = {
    outputs: { web_check: [{ key: 'status_code', type: 'number', label: 'Status code', mode: 'status' }], post: [{ key: 'message_id', type: 'number', label: 'Message' }], condition: [], email: [] },
    trigger_outputs: { kinds: { event: [{ key: 'event', label: 'What happened' }] }, events: { 'order.created': [{ key: 'order_number', type: 'text', label: 'Order number' }] } },
    steps: {}
};
function box(id, kind, config, y) { return { id: id, kind: kind, label: '', config: config || {}, x: 0, y: y }; }
state = { graph: { nodes: [
    box('event_1', 'event', { event: 'order.created' }, 0),
    box('web_check_1', 'web_check', { mode: 'status' }, 1),
    box('condition_1', 'condition', { rule: { type: 'value', ref: '{{node.web_check_1.status_code}}' } }, 2),
    box('post_1', 'post', { body: 'Code {{node.web_check_1.status_code}} {{node.web_check_1.status_code}}, {{node.web_check_1.text}}, {{node.gone_1.text}} {{node.email_1.text}}' }, 3),
    box('email_1', 'email', { subject: 'Order {{trigger.order_number}}', body: '{{node.post_1.message_id}} {{node.web_check_1.status_code}}' }, 4)
], edges: [
    { from: 'event_1', to: 'web_check_1', on: 'next' },
    { from: 'web_check_1', to: 'condition_1', on: 'done' },
    { from: 'condition_1', to: 'post_1', on: 'yes' },
    { from: 'condition_1', to: 'email_1', on: 'no' },
    { from: 'post_1', to: 'email_1', on: 'done' }
] } };
console.log(JSON.stringify(dataThreads().map(function (thread) {
    return [thread.from, thread.to, thread.field, thread.fieldLabel, thread.label, thread.type + '-' + thread.tone, thread.skipped ? 'skipped' : '', thread.gone ? 'gone' : ''].join(' | ');
})));
JS
	);

	if ($result === null) {
		return;
	}

	// A box that is gone gives a thread with no source, marked gone; a box
	// that is there but comes later gives none.
	pg_assert_same(array(
		'web_check_1 | condition_1 | rule | fl_cond_value_ref | Check a web address › Status code | number-0 |  | ',
		'web_check_1 | post_1 | body | fl_post_body | Check a web address › Status code | number-1 |  | ',
		'web_check_1 | post_1 | body | fl_post_body | Check a web address › fl_values_text | text-0 |  | ',
		' | post_1 | body | fl_post_body | node.gone_1.text | text-1 |  | gone',
		' | post_1 | body | fl_post_body | node.email_1.text | text-2 |  | ',
		'event_1 | email_1 | subject | fl_email_subject | Event › Order number | text-0 |  | ',
		'post_1 | email_1 | body | fl_email_body | Post › Message | number-2 | skipped | ',
		'web_check_1 | email_1 | body | fl_email_body | Check a web address › Status code | number-0 |  | ',
	), $result, 'one thread per value and field, from the box that gives it');

	// Drawn red and dashed (goneThread()).
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_true((bool) preg_match('/\n\.wsf-thread-gone \{[^}]*stroke: var\(--pg-danger\);[^}]*stroke-dasharray:/', $css), 'a gone thread is red and dashed');
	pg_assert_true(strpos($source, "'wsf-thread wsf-thread-gone'") !== false, 'the gone thread is drawn with its class');
}

// A thread drawn from a value (Flows T2) may go into the fields of the boxes
// that may read it, never a field already holding it, never an address
// (VALUE_FIELDS has none), a condition's only while it compares nothing; a
// start's value may go into any box. Dropped, the token goes at the end of
// the field after a space; a condition compares it, its comparison back to
// "is" when a number's "more than" does not fit a text; a value that does
// not fit the field's maximum is refused.
function test_workspace_flows_canvas_thread_binds_into_the_fields_after()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$constants = '';

	foreach (array('VALUE_FIELDS', 'VALUE_OPS') as $name) {
		pg_assert_true((bool) preg_match('/^( *)var ' . $name . ' = (?:[^\n]*;\n|\{\n.*?\n\1\};\n)/ms', $source, $found), 'workspace_flow.js has ' . $name);
		$constants .= $found[0];
	}

	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf', 'valueGroups', 'valueSources',
			'openFields', 'listValue', 'fieldTakes', 'bindTargets', 'valueOps', 'bindValue'),
		$constants . <<<'JS'
var KINDS = {
    event: { name: 'Event', into: false, out: ['next'] },
    web_check: { name: 'Check', into: true, out: ['done', 'failed'] },
    condition: { name: 'Condition', into: true, out: ['yes', 'no'] },
    post: { name: 'Post', into: true, out: ['done', 'failed'] },
    email: { name: 'Email', into: true, out: ['done', 'failed'] }
};
var FL = {
    outputs: { web_check: [{ key: 'status_code', type: 'number', label: 'Status code', mode: 'status' }], post: [{ key: 'message_id', type: 'number', label: 'Message' }], condition: [], email: [] },
    trigger_outputs: { kinds: { event: [{ key: 'event', type: 'text', label: 'What happened' }] }, events: {} },
    steps: {}
};
var toasts = [];
K.toast = function (text) { toasts.push(text); };
var refreshed = [];
function refreshNode(node) { refreshed.push(node.id); }
function drawSettings() {}
function box(id, kind, config, y) { return { id: id, kind: kind, label: '', config: config || {}, x: 0, y: y }; }
state = { graph: { nodes: [
    box('event_1', 'event', {}, 0),
    box('web_check_1', 'web_check', { mode: 'status', url: 'https://example.com' }, 1),
    box('condition_1', 'condition', { rule: { type: 'value', ref: '', op: 'gt' } }, 2),
    box('post_1', 'post', { body: 'Code {{node.web_check_1.status_code}}' }, 3),
    box('email_1', 'email', { to: 'a@example.com', subject: 'Hi', body: '' }, 4)
], edges: [
    { from: 'event_1', to: 'web_check_1', on: 'next' },
    { from: 'web_check_1', to: 'condition_1', on: 'done' },
    { from: 'condition_1', to: 'post_1', on: 'yes' },
    { from: 'post_1', to: 'email_1', on: 'done' }
] } };
var where = function (from, token) { return bindTargets(from, token).map(function (item) { return item.node.id + '.' + item.key; }); };
var out = {
    status: where('web_check_1', '{{node.web_check_1.status_code}}'),
    text: where('web_check_1', '{{node.web_check_1.text}}'),
    trigger: where('event_1', '{{trigger.event}}'),
    message: where('post_1', '{{node.post_1.message_id}}'),
    later: where('email_1', '{{node.email_1.text}}')
};
out.subject = bindValue('web_check_1', '{{node.web_check_1.text}}', 'email_1', 'subject');
out.body = bindValue('web_check_1', '{{node.web_check_1.text}}', 'email_1', 'body');
out.rule = bindValue('web_check_1', '{{node.web_check_1.text}}', 'condition_1', 'rule');
out.twice = bindValue('web_check_1', '{{node.web_check_1.text}}', 'email_1', 'body');
out.address = bindValue('web_check_1', '{{node.web_check_1.text}}', 'email_1', 'to');
nodeById('email_1').config.subject = new Array(240).join('x');
out.full = bindValue('event_1', '{{trigger.event}}', 'email_1', 'subject');
out.config = { subject: nodeById('email_1').config.subject.length, body: nodeById('email_1').config.body, rule: nodeById('condition_1').config.rule };
out.refreshed = refreshed;
out.toasts = toasts;
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('condition_1.rule', 'email_1.subject', 'email_1.body'), $result['status'], 'a value goes into the fields of the boxes after it, not one holding it');
	pg_assert_same(array('condition_1.rule', 'post_1.body', 'email_1.subject', 'email_1.body'), $result['text'], 'another value of the box may go into the same field');
	pg_assert_same(array('condition_1.rule', 'post_1.body', 'email_1.subject', 'email_1.body'), $result['trigger'], 'what started the run may go into any box');
	pg_assert_same(array('email_1.subject', 'email_1.body'), $result['message'], 'not into a box before it');
	pg_assert_same(array(), $result['later'], 'the last box gives to nobody');
	pg_assert_same(array(true, true, true, false, false, false), array($result['subject'], $result['body'], $result['rule'], $result['twice'], $result['address'], $result['full']), 'bound, refused twice, into an address and over the maximum');
	pg_assert_same(array('subject' => 239, 'body' => '{{node.web_check_1.text}}', 'rule' => array('type' => 'value', 'ref' => '{{node.web_check_1.text}}', 'op' => 'eq')), $result['config'], 'at the end after a space; a condition compares it as text');
	pg_assert_same(array('email_1', 'email_1', 'condition_1'), $result['refreshed'], 'each bound box is redrawn');
	pg_assert_same(array('fl_thread_full'), $result['toasts'], 'a full field says so');
}

// A constants box (Flows T3) has no arrows: every box is offered its named
// rows, typed, never "empty if skipped"; it is offered nothing itself and is
// not taken for the start.
function test_workspace_flows_canvas_constants_are_offered_to_every_box()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf', 'valueGroups'),
		<<<'JS'
var KINDS = {
    manual: { name: 'Manual', into: false, out: ['next'] },
    condition: { name: 'Condition', into: true, out: ['yes', 'no'] },
    post: { name: 'Post', into: true, out: ['done', 'failed'] },
    constants: { name: 'Constants', into: false, out: [], pure: true }
};
var FL = { outputs: { post: [], condition: [] }, trigger_outputs: { kinds: { manual: [] }, events: {} }, steps: {} };
function box(id, kind, config, y) { return { id: id, kind: kind, label: '', config: config || {}, x: 0, y: y }; }
state = { graph: { nodes: [
    box('manual_1', 'manual', {}, 0),
    box('condition_1', 'condition', {}, 1),
    box('post_1', 'post', {}, 2),
    box('constants_1', 'constants', { rows: [{ key: 'rate', type: 'number', value: '18' }, { key: '', type: 'text', value: 'x' }, { key: 'sign', type: 'text', value: 'Hi' }] }, 3)
], edges: [
    { from: 'manual_1', to: 'condition_1', on: 'next' },
    { from: 'condition_1', to: 'post_1', on: 'yes' }
] } };
var groups = function (id) {
    return valueGroups(nodeById(id)).filter(function (group) { return group.node.id === 'constants_1'; }).map(function (group) {
        return (group.skipped ? 'skipped ' : '') + group.values.map(function (value) { return value.token + ':' + value.type; }).join(', ');
    });
};
console.log(JSON.stringify({ post: groups('post_1'), condition: groups('condition_1'), itself: valueGroups(nodeById('constants_1')).map(function (group) { return group.node.id; }) }));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('{{node.constants_1.rate}}:number, {{node.constants_1.sign}}:text'), $result['post'], 'its named rows, never skipped');
	pg_assert_same($result['post'], $result['condition'], 'the same to the first box');
	pg_assert_same(array(), $result['itself'], 'a box reads nothing of itself, and the start gives nothing');
}

// A derived value box reads any box, wherever it stands, and gives one value
// of its rule's type; a rule of one input has no second field to fill.
function test_workspace_flows_canvas_derived_box_reads_any_box()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf', 'valueGroups', 'derivedRule', 'openFields'),
		"var VALUE_FIELDS = { post: [['body', 'fl_post_body', 4000]], value: [['a', 'fl_derived_a', 500], ['b', 'fl_derived_b', 500]] };\n" . <<<'JS'
var KINDS = {
    manual: { name: 'Manual', into: false, out: ['next'] },
    condition: { name: 'Condition', into: true, out: ['yes', 'no'] },
    post: { name: 'Post', into: true, out: ['done', 'failed'] },
    value: { name: 'Derived value', into: false, out: [], pure: true }
};
var FL = {
    outputs: { post: [{ key: 'message_id', type: 'number', label: 'Message' }], condition: [] },
    trigger_outputs: { kinds: { manual: [] }, events: {} },
    steps: {},
    derived: { rules: [{ key: 'join', label: 'Join', type: 'text', two: true }, { key: 'round', label: 'Round', type: 'number', two: false }] }
};
function box(id, kind, config, y) { return { id: id, kind: kind, label: '', config: config || {}, x: 0, y: y }; }
state = { graph: { nodes: [
    box('manual_1', 'manual', {}, 0),
    box('condition_1', 'condition', {}, 1),
    box('post_1', 'post', {}, 2),
    box('post_2', 'post', {}, 3),
    box('value_1', 'value', { rule: 'round', a: '', b: '' }, 4),
    box('value_2', 'value', { rule: 'nothing', a: '', b: '' }, 5)
], edges: [
    { from: 'manual_1', to: 'condition_1', on: 'next' },
    { from: 'condition_1', to: 'post_1', on: 'yes' },
    { from: 'condition_1', to: 'post_2', on: 'no' }
] } };
var read = function (id) {
    return valueGroups(nodeById(id)).map(function (group) { return (group.skipped ? 'skipped ' : '') + group.node.id; });
};
console.log(JSON.stringify({
    value: read('value_1'),
    post: read('post_2'),
    gives: boxValues(nodeById('value_1')).map(function (value) { return value.token + ':' + value.type; }).concat(boxValues(nodeById('value_2')).map(function (value) { return value.type; })),
    fields: openFields(nodeById('value_1')).map(function (item) { return item.key; }).concat(openFields(nodeById('value_2')).map(function (item) { return item.key; }))
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('condition_1', 'post_1', 'post_2', 'value_2'), $result['value'], 'every other box, none marked skipped');
	pg_assert_same(array('condition_1', 'value_1', 'value_2'), $result['post'], 'a box reads it wherever it stands');
	pg_assert_same(array('{{node.value_1.value}}:number', 'text'), $result['gives'], 'its value, of its rule\'s type; an unknown rule as join');
	pg_assert_same(array('a', 'a', 'b'), $result['fields'], 'round reads one value, join two');
}

// The run view (Flows T4) lists what each box received: every thread into
// a field with the value it brought in the run (a box's kept value, its
// sentence, a constants row; empty for a box skipped or not reached, not
// yet for one still going; what started the run named, never guessed), the
// field as filled once the box ran, and the field as written on request.
function test_workspace_flows_canvas_run_lists_the_values_received()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$constants = '';

	foreach (array('VALUE_TOKEN', 'VALUE_FIELDS', 'THREAD_TONES') as $name) {
		pg_assert_true((bool) preg_match('/^( *)var ' . $name . ' = (?:[^\n]*;\n|\{\n.*?\n\1\};\n)/ms', $source, $found), 'workspace_flow.js has ' . $name);
		$constants .= $found[0];
	}

	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf', 'valueGroups', 'valueSources',
			'fieldTexts', 'dataThreads', 'toneClass', 'stepOf', 'runValue', 'runFilled', 'runReads', 'outcomeText'),
		$constants . <<<'JS'
var OUTCOMES = { done: 'fl_on_done' };
var KINDS = {
    manual: { name: 'Manual', into: false, out: ['next'] },
    web_check: { name: 'Check', into: true, out: ['done', 'failed'] },
    condition: { name: 'Condition', into: true, out: ['yes', 'no'] },
    email: { name: 'Email', into: true, out: ['done', 'failed'] },
    post: { name: 'Post', into: true, out: ['done', 'failed'] },
    task: { name: 'Task', into: true, out: ['done'] },
    constants: { name: 'Constants', into: false, out: [], pure: true }
};
var FL = {
    outputs: { web_check: [{ key: 'status_code', type: 'number', label: 'Status code' }], email: [{ key: 'sent', type: 'number', label: 'Sent' }], post: [{ key: 'message_id', type: 'number', label: 'Message' }], condition: [], task: [] },
    trigger_outputs: { kinds: { manual: [{ key: 'who', type: 'text', label: 'Who' }] }, events: {} },
    steps: {}
};
var redrawn = 0;
function drawSettings() { redrawn++; }
function refocus() {}
function box(id, kind, config, y) { return { id: id, kind: kind, label: '', config: config || {}, x: 0, y: y }; }
state = { graph: { nodes: [
    box('manual_1', 'manual', {}, 0),
    box('web_check_1', 'web_check', {}, 1),
    box('condition_1', 'condition', {}, 2),
    box('email_1', 'email', { subject: 'Hi', body: '{{node.web_check_1.outcome}}' }, 3),
    box('post_1', 'post', { body: 'Code {{node.web_check_1.status_code}}: {{node.web_check_1.text}} {{node.constants_1.sign}} {{node.email_1.sent}} {{trigger.who}}' }, 4),
    box('task_1', 'task', { title: '{{node.post_1.message_id}}' }, 5),
    box('constants_1', 'constants', { rows: [{ key: 'sign', type: 'text', value: 'Bye' }] }, 6)
], edges: [
    { from: 'manual_1', to: 'web_check_1', on: 'next' },
    { from: 'web_check_1', to: 'condition_1', on: 'done' },
    { from: 'condition_1', to: 'email_1', on: 'yes' },
    { from: 'condition_1', to: 'post_1', on: 'no' },
    { from: 'email_1', to: 'post_1', on: 'done' },
    { from: 'post_1', to: 'task_1', on: 'done' }
] }, run: { id: 4, steps: [
    { node_id: 'manual_1', status: 'done', outcome: 'next', result: '', outputs: {} },
    { node_id: 'web_check_1', status: 'done', outcome: 'done', result: 'Reached the address', outputs: { status_code: 200 } },
    { node_id: 'condition_1', status: 'done', outcome: 'no', result: '', outputs: {} },
    { node_id: 'email_1', status: 'skipped', outcome: '', result: '', outputs: {} },
    { node_id: 'post_1', status: 'running', outcome: null, result: '', outputs: {} }
] } };
var post = runReads(nodeById('post_1'));
var before = textOf(post);
buttonsOf(post)[0].click();
console.log(JSON.stringify({
    post: before,
    toggled: [redrawn, textOf(runReads(nodeById('post_1')))],
    email: textOf(runReads(nodeById('email_1'))),
    task: textOf(runReads(nodeById('task_1'))),
    nothing: runReads(nodeById('web_check_1'))
}));
JS
	);

	if ($result === null) {
		return;
	}

	$post = 'fl_run_values fl_post_body Check › Status code: 200 Check › fl_values_text: Reached the address Constants › sign: Bye Email › Sent: fl_run_value_skipped Manual › Who: fl_run_value_trigger '
		. 'fl_run_filled Code 200: Reached the address Bye [Manual › Who] fl_run_template_show';
	pg_assert_same($post, $result['post'], 'each thread with its value, the field as filled');
	pg_assert_same(array(1, str_replace('fl_run_template_show', 'fl_run_template_hide', $post) . ' ' . 'Code {{node.web_check_1.status_code}}: {{node.web_check_1.text}} {{node.constants_1.sign}} {{node.email_1.sent}} {{trigger.who}}'),
		$result['toggled'], 'the template on request');
	pg_assert_same('fl_run_values fl_email_body Check › fl_values_outcome: fl_on_done fl_run_template_show', $result['email'], 'a skipped box: its values, no filled field');
	pg_assert_same('fl_run_values fl_title Post › Message: fl_run_value_pending fl_run_template_show', $result['task'], 'a box not reached: no filled field');
	pg_assert_same(null, $result['nothing'], 'a box that reads nothing lists nothing');
}

// Undo and redo on the canvas keep the graph as JSON text before each
// change: close changes that are not structural (typing, arrow-key moves)
// fold into one step, a structural one is a step of its own, a new change
// drops what was undone, and the oldest steps go past HISTORY_MAX.
function test_workspace_flows_canvas_history_steps()
{
	$result = ws_flows_canvas_test_node(
		array('historyOf', 'historyRecord', 'historyStep'),
		<<<'JS'
var HISTORY_MAX = 3, HISTORY_FOLD = 1000;
var h = historyOf(7, 'a');
var same = historyRecord(h, 'a', true, 100);
historyRecord(h, 'b', false, 100);
historyRecord(h, 'c', true, 200);
historyRecord(h, 'd', true, 900);
historyRecord(h, 'e', true, 2500);
var folded = h.past.slice();
var back = [historyStep(h, true), historyStep(h, true), historyStep(h, true), historyStep(h, true)];
var forward = historyStep(h, false);
historyRecord(h, 'x', true, 2600);
var dropped = [h.future.length, historyStep(h, false)];
historyRecord(h, 'y', false, 2700);
historyRecord(h, 'z', false, 2700);
console.log(JSON.stringify({ same: same, folded: folded, back: back, forward: forward, dropped: dropped, past: h.past, now: h.now }));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(false, $result['same'], 'the same graph is no step');
	pg_assert_same(array('a', 'b', 'd'), $result['folded'], 'close typing folds, a pause or a structural change starts a step');
	pg_assert_same(array('d', 'b', 'a', null), $result['back'], 'undo goes back step by step, then stops');
	pg_assert_same('b', $result['forward'], 'redo comes forward again');
	pg_assert_same(array(0, null), $result['dropped'], 'a new change drops what was undone');
	pg_assert_same(array('b', 'x', 'y'), $result['past'], 'only the last steps are kept');
	pg_assert_same('z', $result['now'], 'the graph as it is');
}

// The MCP box: the palette offers it only while a server is listed for the
// person; its form takes a tool that asks first once it has the channel its
// owner is asked in, and tells one no longer on and
// arguments that are no JSON object (each value read as empty, a value
// outside quotes leaves none), as the server's check does.
function test_workspace_flows_canvas_mcp_box()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$constants = '';

	foreach (array('VALUE_TOKEN', 'PALETTE') as $name) {
		pg_assert_true((bool) preg_match('/^( *)var ' . $name . ' = (?:[^\n]*;\n|\[\n.*?\n\1\];\n)/ms', $source, $found), 'workspace_flow.js has ' . $name);
		$constants .= $found[0];
	}

	$result = ws_flows_canvas_test_node(
		array('stepLists', 'rowWriteTables', 'memberKind', 'paletteItems', 'mcpServer', 'mcpToolAsks', 'mcpToolProblem', 'mcpArgumentsProblem'),
		$constants . <<<'JS'
var FL = { steps: {} };
var none = paletteItems().map(function (item) { return item[0]; }).indexOf('mcp');
FL.steps.mcp = [{ id: 7, alias: 'docs', name: 'Docs', tools: [{ name: 'search', description: 'Finds pages' }], asks: ['create_page'] }];
var offered = paletteItems().map(function (item) { return item[0]; }).indexOf('mcp');
console.log(JSON.stringify({
    none: none,
    offered: offered > -1,
    tools: [
        mcpToolProblem({ server_id: 7, tool: 'search' }),
        mcpToolProblem({ server_id: 7, tool: 'create_page' }),
        mcpToolProblem({ server_id: 7, tool: 'create_page', channel_id: 5, closes_in: 24 }),
        mcpToolProblem({ server_id: 7, tool: 'gone' }),
        mcpToolProblem({ server_id: 9, tool: 'search' }),
        mcpToolProblem({ server_id: 0, tool: '' }),
        mcpToolProblem({ server_id: 7, tool: '' })
    ],
    asks: [
        mcpToolAsks({ server_id: 7, tool: 'create_page' }),
        mcpToolAsks({ server_id: 7, tool: 'search' }),
        mcpToolAsks({ server_id: 9, tool: 'create_page' }),
        mcpToolAsks({ server_id: 7, tool: '' })
    ],
    args: [
        mcpArgumentsProblem(''),
        mcpArgumentsProblem('{"q": "{{node.a.text}}", "n": 2}'),
        mcpArgumentsProblem('{"q": "{{trigger.name}}"}'),
        mcpArgumentsProblem('{"n": {{node.a.text}}}'),
        mcpArgumentsProblem('[1, 2]'),
        mcpArgumentsProblem('"x"'),
        mcpArgumentsProblem('{oops')
    ]
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(-1, $result['none'], 'no server, no MCP box in the palette');
	pg_assert_true($result['offered'], 'a server listed: the palette offers it');
	pg_assert_same(array('', 'fl_approval_no_channel', '', 'fl_mcp_tool_off gone docs', '', '', ''), $result['tools'], 'a tool that asks first runs once it has its channel');
	pg_assert_same(array(true, false, false, false), $result['asks'], 'only a tool the server lists as asking first asks');
	pg_assert_same(array('', '', '', 'fl_mcp_arguments_bad', 'fl_mcp_arguments_bad', 'fl_mcp_arguments_bad', 'fl_mcp_arguments_bad'), $result['args']);

	// The lists come with the flows config, built by the steps' helper with
	// the person's account on an OAuth server.
	$config = ws_flows_canvas_test_function_source('includes/workspace/flows.php', 'ws_flow_js_config');
	pg_assert_contains("\$steps['mcp'] = ws_flow_mcp_offered(\$viewer)", $config);
	pg_assert_contains('ws_step_mcp_form_servers(ws_mcp_active_servers()', ws_flows_canvas_test_function_source('includes/workspace/flow_box_lists.php', 'ws_flow_mcp_offered'));
	pg_assert_contains('ws_mcp_oauth_account($server, (int) $viewer[\'id\'])', ws_flows_canvas_test_function_source('includes/workspace/flow_box_lists.php', 'ws_flow_mcp_account'));
}


// A role-3 member's palette offers only the kinds the server lists
// (ws_flow_member_kinds(), handed over as FL.member_kinds); staff's, every
// kind; a box of a refused kind is not added on a member's canvas either.
function test_workspace_flows_canvas_member_palette()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));

	pg_assert_true((bool) preg_match('/^( *)var PALETTE = \[\n.*?\n\1\];\n/ms', $source, $found), 'workspace_flow.js has PALETTE');

	$member = ws_flow_js_member('member');
	$result = ws_flows_canvas_test_node(
		array('stepLists', 'rowWriteTables', 'memberKind', 'paletteItems'),
		$found[0] . 'var FL = { steps: { mcp: [{ id: 1 }] } };
var kinds = function () { return paletteItems().map(function (item) { return item[0]; }); };
var staff = kinds();
FL.member_kinds = ' . json_encode($member['member_kinds']) . ';
console.log(JSON.stringify({ staff: staff, member: kinds(), add: [memberKind("webhook"), memberKind("post")] }));'
	);

	if ($result === null) {
		return;
	}

	pg_assert_true(in_array('webhook', $result['staff'], true) && in_array('mcp', $result['staff'], true), 'staff keep every kind');
	pg_assert_same(array(), array_values(array_diff($result['member'], ws_flow_member_kinds())), 'a member is offered no refused kind');
	pg_assert_true(in_array('post', $result['member'], true) && in_array('manual', $result['member'], true), 'a member is offered their kinds');
	pg_assert_same(array(false, true), $result['add'], 'a refused kind is not added');
}

// A row box (a workflow table's row starts the flow) is offered only while
// the person reads a table; it reads what happens and the table, and gives
// the server's values (table, row, who) and one per column of its table, by
// the column's name. A table no longer in the list is named by its id and
// gives no cells.
function test_workspace_flows_canvas_row_box()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'stepLists', 'rowWriteTables', 'memberKind', 'paletteItems', 'rowTable', 'rowMeta', 'rowCellValues', 'cellWritten', 'boxValues'),
		<<<'JS'
var KINDS = { row: { into: false, out: ['next'] }, mcp: { into: true, out: ['done', 'failed'] }, post: { into: true, out: ['done', 'failed'] } };
var PALETTE = [['row', 'fl_kind_row'], ['post', 'fl_add_post'], ['mcp', 'fl_kind_mcp']];
var ROW_WHATS = { created: 'fl_row_created', updated: 'fl_row_updated', deleted: 'fl_row_deleted' };
var FL = {
    trigger_outputs: { kinds: { row: [{ key: 'table_id', label: 'Table' }, { key: 'row_id', label: 'Row' }] }, events: {} },
    steps: { tables: [{ id: 4, name: 'Deals', columns: [{ id: 7, name: 'Customer', type: 'text' }, { id: 9, name: 'Amount', type: 'money' }] }] }
};
function keys(list) { return list.map(function (item) { return item.token.slice(2, -2) + '=' + item.label + ':' + item.type; }); }
var row = { id: 'row_1', kind: 'row', config: { table_id: 4, what: 'updated', column_id: 9 } };
var out = {
    palette: paletteItems().map(function (item) { return item[0]; }),
    meta: rowMeta(row.config),
    values: keys(boxValues(row)),
    none: rowMeta({ table_id: 0, what: 'created', column_id: 0 }),
    gone: rowMeta({ table_id: 8, what: 'deleted', column_id: 0 }),
    goneValues: keys(boxValues({ id: 'row_2', kind: 'row', config: { table_id: 8, what: 'created', column_id: 0 } }))
};
FL.steps.tables = [];
out.empty = paletteItems().map(function (item) { return item[0]; });
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('row', 'post'), $result['palette'], 'a row box while a table is read; no MCP server, no MCP box');
	pg_assert_same(array('post'), $result['empty'], 'no table read: no row box');
	pg_assert_same('fl_row_updated · Deals · Amount', $result['meta']);
	pg_assert_same('fl_row_none', $result['none']);
	pg_assert_same('fl_row_deleted · #8', $result['gone'], 'a table no longer read is named by its id');
	pg_assert_same(array('trigger.table_id=Table:text', 'trigger.row_id=Row:text', 'trigger.cell_7=Customer:text', 'trigger.cell_9=Amount:number', 'trigger.cell_9_text=fl_row_written Amount:text'), $result['values']);
	pg_assert_same(array('trigger.table_id=Table:text', 'trigger.row_id=Row:text'), $result['goneValues']);
}

// The boxes that add or change a row: offered while the person may change
// rows of a table, the tables to pick only those; their cells kept as the
// JSON object the server reads, one column at a time, money typed as an
// amount and kept in minor units, a value from a box before kept as a text;
// cells the form cannot read (null) are left to their JSON field. A value
// is threaded from the cells but never dropped into them.
function test_workspace_flows_canvas_table_write_boxes()
{
	$result = ws_flows_canvas_test_node(
		array('kindOf', 'stepLists', 'rowWriteTables', 'rowWriteTable', 'rowWriteColumns', 'memberKind', 'paletteItems', 'rowTable', 'rowWay', 'rowCells', 'valueLabel', 'rowWriteMeta', 'cellPlaces', 'siteDecimal', 'siteNumber', 'siteShown', 'cellShown', 'cellKept', 'setCell', 'fieldTexts', 'openFields'),
		<<<'JS'
var KINDS = { row: { into: false, out: ['next'] }, row_add: { into: true, out: ['done', 'failed'] }, row_set: { into: true, out: ['done', 'failed'] } };
var PALETTE = [['row', 'fl_kind_row'], ['row_add', 'fl_kind_row_add'], ['row_set', 'fl_kind_row_set']];
var VALUE_FIELDS = { row_set: [['row', 'fl_rows_row', 200]] };
var FL = { steps: { tables: [
    { id: 4, name: 'Deals', edit: true, columns: [{ id: 7, name: 'Customer', type: 'text' }, { id: 9, name: 'Amount', type: 'money', options: { decimals: 2 } }, { id: 11, name: 'Total', type: 'formula' }] },
    { id: 5, name: 'Read only', edit: false, columns: [] }
] } };
function valueNames() { return { '{{node.add.row_id}}': { label: 'Add › Row' } }; }
function refreshNode() {}
var amount = { id: 9, type: 'money', options: { decimals: 2 } };
var node = { id: 'set', kind: 'row_set', config: { table_id: 4, row: '{{node.add.row_id}}', cells: '{"7":"Ada","15":"kept"}' } };
setCell(node, '9', cellKept(amount, '12.5'));
var afterMoney = node.config.cells;
setCell(node, '7', cellKept({ id: 7, type: 'text' }, ' '));
var out = {
    palette: paletteItems().map(function (item) { return item[0]; }),
    tables: rowWriteTables().map(function (table) { return table.id; }),
    columns: rowWriteColumns(rowWriteTable({ table_id: 4 })).map(function (column) { return column.id; }),
    readOnly: rowWriteTable({ table_id: 5 }),
    cells: [rowCells(''), rowCells('{"3": {{trigger.x}}}'), rowCells('[1]'), rowCells('{"3":"a"}')],
    afterMoney: afterMoney,
    afterEmpty: node.config.cells,
    kept: [cellKept(amount, '{{trigger.amount}}'), cellKept({ type: 'number' }, '3.5'), cellKept({ type: 'person' }, '12'), cellKept({ type: 'date' }, ' 2026-11-02 '), cellKept({ type: 'text' }, ' a b ')],
    shown: [cellShown(amount, 1250), cellShown(amount, '{{trigger.amount}}'), cellShown({ type: 'number' }, null)],
    meta: [rowWriteMeta(node), rowWriteMeta({ kind: 'row_set', config: { table_id: 4, row: '12' } }), rowWriteMeta({ kind: 'row_add', config: { table_id: 8, cells: '' } }), rowWriteMeta({ kind: 'row_add', config: { table_id: 0 } })],
    texts: fieldTexts(node).map(function (item) { return item.key; }),
    open: openFields(node).map(function (item) { return item.key; }),
    openAdd: openFields({ kind: 'row_add', config: { cells: '' } }).length
};
FL.decimal = ',';
out.turkish = [cellKept(amount, '1.250,5'), cellKept(amount, '1.250'), cellKept(amount, '12,5'), cellKept({ type: 'number' }, '1,5'), cellKept({ type: 'number' }, '1.500'), cellShown(amount, 125050), cellShown({ type: 'number' }, 1.234)];
FL.decimal = '.';
out.english = [cellKept(amount, '1,250.5'), cellKept({ type: 'number' }, '1,500')];
FL.steps.tables[0].edit = false;
out.noEdit = paletteItems().map(function (item) { return item[0]; });
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('row', 'row_add', 'row_set'), $result['palette']);
	pg_assert_same(array('row'), $result['noEdit'], 'no table to change: no box that writes one');
	pg_assert_same(array(4), $result['tables'], 'only tables the person may change');
	pg_assert_same(array(7, 9), $result['columns'], 'a formula column is not written');
	pg_assert_same(null, $result['readOnly']);
	pg_assert_same(array(array(), null, null, array('3' => 'a')), $result['cells'], 'a value outside quotes or a list is no object');
	pg_assert_same('{"7":"Ada","9":1250,"15":"kept"}', $result['afterMoney'], 'money in minor units; a column the form does not show is kept');
	pg_assert_same('{"9":1250,"15":"kept"}', $result['afterEmpty'], 'an empty field leaves its column out');
	pg_assert_same(array('{{trigger.amount}}', 3.5, 12, '2026-11-02', ' a b '), $result['kept']);
	pg_assert_same(array('12.50', '{{trigger.amount}}', ''), $result['shown']);
	pg_assert_same(array(125050, 125000, 1250, 1.5, 1500, '1250,50', '1,234'), $result['turkish'], 'a Turkish figure read the site\'s way, shown the same way');
	pg_assert_same(array(125050, 1500), $result['english'], 'an English comma groups thousands');
	pg_assert_same(array('fl_rows_meta_id Deals Add › Row', 'fl_rows_meta_id Deals 12', '#8', 'fl_row_none'), $result['meta'], 'boxes saved before the choice name ids');
	pg_assert_same(array('row', 'cells'), $result['texts'], 'the cells\' values are threaded');
	pg_assert_same(array('row'), $result['open'], 'a value is never dropped into the JSON');
	pg_assert_same(0, $result['openAdd']);
}

// A box that reads a row: offered while the person reads a table, even one
// they may not change; its row named by its number or one value; it gives
// the boxes after it the row, found and each cell of its table.
function test_workspace_flows_canvas_row_get_box()
{
	$result = ws_flows_canvas_test_node(
		array('kindOf', 'stepLists', 'rowWriteTables', 'memberKind', 'paletteItems', 'rowTable', 'rowWay', 'rowCellValues', 'cellWritten', 'valueLabel', 'rowWriteMeta', 'boxValues', 'taskFieldValues', 'fieldTexts'),
		<<<'JS'
var KINDS = { row: { into: false, out: ['next'] }, row_add: { into: true, out: ['done', 'failed'] }, row_get: { into: true, out: ['done', 'failed'] } };
var PALETTE = [['row', 'fl_kind_row'], ['row_add', 'fl_kind_row_add'], ['row_get', 'fl_kind_row_get']];
var VALUE_FIELDS = { row_get: [['row', 'fl_rows_row', 200]] };
var FL = { outputs: { row_get: [{ key: 'row_id', type: 'number', label: 'Row' }, { key: 'found', type: 'number', label: 'Row found (1 or 0)' }] }, steps: { tables: [
    { id: 5, name: 'Counters', edit: false, columns: [{ id: 7, name: 'Name', type: 'text' }, { id: 9, name: 'Count', type: 'number' },
        { id: 10, name: 'Deal', type: 'row', options: { table: 6 } }, { id: 11, name: 'Stage', type: 'lookup', options: { link: 10, column: 3 } }, { id: 12, name: 'Note', type: 'lookup', options: { link: 10, column: 4 } },
        { id: 13, name: 'Sum', type: 'rollup', options: { table: 6, column: 5, op: 'sum' } }, { id: 14, name: 'How many', type: 'rollup', options: { table: 6, column: 5, op: 'count' } }, { id: 15, name: 'Unread', type: 'rollup', options: { table: 8, column: 5, op: 'sum' } }] },
    { id: 6, name: 'Deals', edit: false, columns: [{ id: 3, name: 'Stage', type: 'status' }, { id: 4, name: 'Note', type: 'text' }, { id: 5, name: 'Amount', type: 'money' }] }
] } };
function valueNames() { return {}; }
var node = { id: 'get', kind: 'row_get', config: { table_id: 5, row: '12' } };
var out = {
    palette: paletteItems().map(function (item) { return item[0]; }),
    values: boxValues(node).map(function (item) { return item.token + ':' + item.type; }),
    started: rowCellValues({ table_id: 5 }, false).map(function (item) { return item.key; }),
    meta: [rowWriteMeta(node), rowWriteMeta({ kind: 'row_get', config: { table_id: 0, row: '' } })],
    texts: fieldTexts(node).map(function (item) { return item.key; })
};
FL.steps.tables = [];
out.none = paletteItems().map(function (item) { return item[0]; });
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('row', 'row_get'), $result['palette'], 'a table read but not changed: the read box, no write box');
	pg_assert_same(array(), $result['none'], 'no table read: no read box');
	pg_assert_same(array(
		'{{node.get.text}}:text', '{{node.get.outcome}}:text', '{{node.get.status}}:text',
		'{{node.get.row_id}}:number', '{{node.get.found}}:number', '{{node.get.cell_7}}:text', '{{node.get.cell_9}}:number', '{{node.get.cell_10}}:text',
		'{{node.get.cell_11}}:text', '{{node.get.cell_11_text}}:text', '{{node.get.cell_12}}:text',
		'{{node.get.cell_13}}:text', '{{node.get.cell_13_text}}:text', '{{node.get.cell_14}}:text',
		'{{node.get.cell_15}}:text', '{{node.get.cell_15_text}}:text',
	), $result['values'], 'the row, found and every cell of its table, one that shows a choice, money or a table not read also as its table writes it');
	pg_assert_same(array('cell_7', 'cell_9', 'cell_10'), $result['started'], 'a row start box gives no lookup and no rollup');
	pg_assert_same(array('fl_rows_meta_id Counters 12', 'fl_row_none'), $result['meta'], 'a box saved before the choice names an id');
	pg_assert_same(array('row'), $result['texts'], 'its row reads a value');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$fields = ws_flows_canvas_test_script_function($source, 'rowGetFields');

	pg_assert_contains("tableChoice(node, 'tables',", $fields, 'every table the person reads is offered');
	pg_assert_contains("rowByField(box, node);", $fields, 'the way and the row follow the table');
	pg_assert_contains("rowGetFields(box, node);", $source, 'the settings draw it');
}

// How a row box finds its row on the canvas: the ways in the list, the
// way a box keeps (an unknown one by its id), its line on the box, the help
// naming found as the value list names it, and a new box's settings: a read
// starts on the first row, a change waits for its row.
function test_workspace_flows_canvas_row_choice()
{
	$result = ws_flows_canvas_test_node(
		array('stepLists', 'rowTable', 'rowWay', 'rowByOptions', 'valueLabel', 'rowWriteMeta'),
		<<<'JS'
var FL = { steps: { tables: [{ id: 5, name: 'Counters', edit: true, columns: [] }] } };
var names = { '{{node.loop.index}}': { label: 'Repeat › Item number' } };
function valueNames() { return names; }
function meta(config, kind) { return rowWriteMeta({ id: 'get', kind: kind || 'row_get', config: config }); }
console.log(JSON.stringify({
    options: rowByOptions().map(function (item) { return item[0]; }),
    ways: [rowWay({ by: 'position' }), rowWay({ by: 'last' }), rowWay({}), rowWay({ by: 'nearest' })],
    meta: [
        meta({ table_id: 5, by: 'position', row: '1' }),
        meta({ table_id: 5, by: 'id', row: '14' }),
        meta({ table_id: 5, by: 'last', row: '' }),
        meta({ table_id: 5, by: 'position', row: '{{node.loop.index}}' }),
        meta({ table_id: 5, by: 'position', row: '' }, 'row_set'),
        meta({ table_id: 5, by: 'last' }, 'row_add')
    ]
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('position', 'number', 'key', 'id', 'last'), $result['options'], 'its place in the table first');
	pg_assert_same(array('position', 'last', 'id', 'id'), $result['ways']);
	pg_assert_same(array(
		'fl_rows_meta Counters 1',
		'fl_rows_meta_id Counters 14',
		'fl_rows_meta_last Counters',
		'fl_rows_meta Counters Repeat › Item number',
		'Counters',
		'Counters',
	), $result['meta']);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$field = ws_flows_canvas_test_script_function($source, 'rowByField');

	pg_assert_contains("t('fl_rows_get_missing_help', found ? found.label : 'found')", $field, 'a missing row names found as the value list names it');
	pg_assert_contains("if (by === 'last') {\n            return;\n        }", $field, 'the last row has no row field');
	pg_assert_contains("config.row = '';", $field, 'choosing the last row clears the row');
	pg_assert_contains("rowByField(box, node);", ws_flows_canvas_test_script_function($source, 'rowWriteFields'), 'a change finds its row the same way');
	pg_assert_contains("config = { table_id: (readable.length === 1) ? readable[0].id : 0, by: 'position', row: '1' };", $source, 'a new read box reads the first row');
	pg_assert_contains("config.by = 'position';\n                config.row = '';", $source, 'a new change box waits for its row');
}

// A box that reads rows: offered while the person reads a table; its
// conditions kept as the JSON list the server reads, a money value typed as
// an amount and kept in minor units, a value of the run as it is; its line
// names how many conditions it has; it gives its count, its list (which a
// For each box takes, naming the fields of a row after its table) and the
// totals of each number, money and formula column. Read a row finds its row
// by conditions too, a change does not.
function test_workspace_flows_canvas_rows_get_box()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'stepLists', 'rowWriteTables', 'memberKind', 'paletteItems', 'rowTable', 'rowWay', 'rowByOptions', 'rowCellValues', 'cellWritten', 'rowsTotalValues', 'rowsItemLabels',
			'valueLabel', 'rowWriteMeta', 'whereList', 'oneValue', 'whereShown', 'whereKept', 'cellPlaces', 'siteDecimal', 'siteNumber', 'siteShown', 'cellShown', 'boxValues', 'taskFieldValues', 'fieldTexts', 'listValue', 'fieldTakes'),
		<<<'JS'
var KINDS = { rows_get: { into: true, out: ['done', 'failed'] }, row_get: { into: true, out: ['done', 'failed'] }, for_each: { into: true, out: ['each', 'failed'] } };
var PALETTE = [['row_get', 'fl_kind_row_get'], ['rows_get', 'fl_kind_rows_get']];
var VALUE_FIELDS = { row_get: [['row', 'fl_rows_row', 200]] };
var FL = { outputs: { rows_get: [{ key: 'count', type: 'number', label: 'Rows found' }, { key: 'rows', type: 'text', label: 'The rows as a list' }] }, steps: { tables: [
    { id: 5, name: 'Stock', edit: false, columns: [{ id: 7, name: 'Name', type: 'text' }, { id: 9, name: 'Count', type: 'number' }, { id: 11, name: 'Price', type: 'money', options: { decimals: 2 } }, { id: 12, name: 'Total', type: 'formula' }, { id: 13, name: 'State', type: 'status' }] }
] } };
var where = '[{"column":9,"op":"lt","value":"5"},{"column":7,"op":"eq","value":"{{trigger.cell_3}}"}]';
var rows = { id: 'rows', kind: 'rows_get', config: { table_id: 5, match: 'all', where: where, sort: 0, dir: 'asc', limit: 50 } };
var loop = { id: 'each', kind: 'for_each', config: { list: '{{node.rows.rows}}', fields: ['cell_7', 'cell_13_text', 'row_id', 'other'] } };
state = { graph: { nodes: [rows, loop], edges: [] } };
var price = { id: 11, type: 'money', options: { decimals: 2 } };
var out = {
    palette: paletteItems().map(function (item) { return item[0]; }),
    values: boxValues(rows).map(function (item) { return item.token + ':' + item.type + ':' + item.label; }),
    loop: boxValues(loop).filter(function (item) { return /cell_|row_id|other/.test(item.key); }).map(function (item) { return item.key + ':' + item.label; }),
    takes: [fieldTakes(loop, 'list', { node: rows, value: { key: 'rows', type: 'text' } }), fieldTakes(loop, 'list', { node: rows, value: { key: 'count', type: 'number' } })],
    meta: [rowWriteMeta(rows), rowWriteMeta({ kind: 'rows_get', config: { table_id: 5, where: '' } }), rowWriteMeta({ kind: 'row_get', config: { table_id: 5, by: 'match', where: where } }), rowWriteMeta({ kind: 'rows_get', config: { table_id: 0 } })],
    texts: fieldTexts(rows).map(function (item) { return item.key; }),
    readTexts: fieldTexts({ kind: 'row_get', config: { by: 'match', row: '', where: where } }).map(function (item) { return item.key; }),
    lists: [whereList(''), whereList('{'), whereList('{"column":1}'), whereList('[{"column":"9","op":"gt","value":5},[1],null,{"op":"empty"}]')],
    ways: [rowByOptions('row_get').map(function (item) { return item[0]; }), rowByOptions('row_set').map(function (item) { return item[0]; }), rowWay({ by: 'match' })],
    kept: [whereKept(price, '12.5'), whereKept(price, '{{trigger.cell_3}}'), whereKept({ type: 'number' }, '3.50'), whereKept({ type: 'text' }, ' Un '), whereKept({ type: 'date' }, '2026-11-09')],
    shown: [whereShown(price, '1250'), whereShown(price, '{{trigger.cell_3}}'), whereShown({ type: 'text' }, 'Un')]
};
FL.decimal = ',';
out.turkish = [whereKept(price, '12,50'), whereKept({ type: 'number' }, '2,5'), whereShown(price, '1250'), whereShown({ type: 'number' }, '2.5')];
FL.steps.tables = [];
out.none = paletteItems().map(function (item) { return item[0]; });
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('row_get', 'rows_get'), $result['palette'], 'a table read but not changed');
	pg_assert_same(array(), $result['none'], 'no table read: no read box');
	pg_assert_same(array(
		'{{node.rows.text}}:text:fl_values_text', '{{node.rows.outcome}}:text:fl_values_outcome', '{{node.rows.status}}:text:fl_values_status',
		'{{node.rows.count}}:number:Rows found', '{{node.rows.rows}}:text:The rows as a list',
		'{{node.rows.sum_9}}:number:fl_rows_sum Count', '{{node.rows.avg_9}}:number:fl_rows_avg Count', '{{node.rows.min_9}}:number:fl_rows_min Count', '{{node.rows.max_9}}:number:fl_rows_max Count',
		'{{node.rows.sum_11}}:number:fl_rows_sum Price', '{{node.rows.sum_11_text}}:text:fl_row_written fl_rows_sum Price', '{{node.rows.avg_11}}:number:fl_rows_avg Price', '{{node.rows.avg_11_text}}:text:fl_row_written fl_rows_avg Price', '{{node.rows.min_11}}:number:fl_rows_min Price', '{{node.rows.min_11_text}}:text:fl_row_written fl_rows_min Price', '{{node.rows.max_11}}:number:fl_rows_max Price', '{{node.rows.max_11_text}}:text:fl_row_written fl_rows_max Price',
		'{{node.rows.sum_12}}:number:fl_rows_sum Total', '{{node.rows.avg_12}}:number:fl_rows_avg Total', '{{node.rows.min_12}}:number:fl_rows_min Total', '{{node.rows.max_12}}:number:fl_rows_max Total',
	), $result['values'], 'the count, the list, and the totals of the number, money and formula columns');
	pg_assert_same(array('cell_7:Name', 'cell_13_text:fl_row_written State', 'row_id:fl_rows_item_row', 'other:other'), $result['loop'], 'a For each box names the fields of a row after its table');
	pg_assert_same(array(true, false), $result['takes'], 'a For each box goes through the list, not the count');
	pg_assert_same(array('fl_rows_meta_where Stock 2', 'Stock', 'fl_rows_meta_where Stock 2', 'fl_row_none'), $result['meta']);
	pg_assert_same(array('where'), $result['texts'], 'its conditions\' values are threaded');
	pg_assert_same(array('row', 'where'), $result['readTexts'], 'a read by conditions keeps its empty row field, as the last row does');
	pg_assert_same(array(array(), array(), array(), array(array('column' => 9, 'op' => 'gt', 'value' => '5'), array('column' => 0, 'op' => 'empty', 'value' => ''))), $result['lists'], 'a text it cannot read is no condition');
	pg_assert_same(array(array('position', 'number', 'key', 'id', 'last', 'match'), array('position', 'number', 'key', 'id', 'last'), 'match'), $result['ways'], 'only a read finds its row by conditions');
	pg_assert_same(array('1250', '{{trigger.cell_3}}', '3.5', 'Un', '2026-11-09'), $result['kept'], 'money in minor units, a value of the run as it is');
	pg_assert_same(array('12.50', '{{trigger.cell_3}}', 'Un'), $result['shown']);
	pg_assert_same(array('1250', '2.5', '12,50', '2,5'), $result['turkish'], 'typed and shown the site\'s way');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_contains('rowsGetFields(box, node);', $source, 'the settings draw it');
	pg_assert_contains('whereFields(box, node);', ws_flows_canvas_test_script_function($source, 'rowsGetFields'));
	pg_assert_contains("if (by === 'match') {\n            whereFields(box, node);\n            return;\n        }", ws_flows_canvas_test_script_function($source, 'rowByField'), 'a read by conditions draws them in place of its row');
	pg_assert_contains("config = { table_id: (listed.length === 1) ? listed[0].id : 0, match: 'all', where: '', sort: 0, dir: 'asc', limit: stepLists().where.limit || 50 };", $source, 'a new box reads every row of the one table there is');

	$fields = ws_flows_canvas_test_script_function($source, 'whereFields');

	pg_assert_contains("config.where = list.length ? JSON.stringify(list) : '';", $fields, 'kept as the JSON list the server reads');
	pg_assert_contains('info.types[column.type]', $fields, 'a column offers the comparisons its type takes');
	pg_assert_contains('(list.length >= (info.most || 10))', $fields, 'at most ten conditions');
}

// "Add value" with nothing to offer names what comes before the box when
// something does (a manual start gives no value), else says nothing is
// connected before it.
function test_workspace_flows_canvas_values_none_names_the_start()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'arrowMaps', 'boxesBefore', 'valuesNone'),
		<<<'JS'
var KINDS = { manual: { name: 'fl_kind_manual', into: false, out: ['next'] }, row_get: { name: 'fl_kind_row_get', into: true, out: ['done', 'failed'] }, post: { name: 'fl_kind_post', into: true, out: ['done', 'failed'] } };
function box(id, kind, label, y) { return { id: id, kind: kind, label: label, config: {}, x: 0, y: y }; }
state = { graph: { nodes: [box('manual_1', 'manual', '', 0), box('row_get_1', 'row_get', 'UN', 1), box('post_1', 'post', '', 2)], edges: [
    { from: 'manual_1', to: 'row_get_1', on: 'next' }
] } };
console.log(JSON.stringify({ connected: valuesNone(nodeById('row_get_1')), alone: valuesNone(nodeById('post_1')), start: valuesNone(nodeById('manual_1')) }));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same('fl_values_none_before fl_kind_manual', $result['connected'], 'behind a manual start: the start is named');
	pg_assert_same('fl_values_none', $result['alone'], 'nothing before it: connect it first');
	pg_assert_same('fl_values_none', $result['start']);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_contains("list.appendChild(el('div', 'small fg-secondary px-1', valuesNone(node)));", ws_flows_canvas_test_script_function($source, 'valueField'));
}

// "Add value" says once that a box's sentence may name what the text's readers
// cannot open, and only where such a sentence is offered: not behind a start
// alone, nor for a start's field or a constant that is only keyed "text", nor
// in a field that takes numbers only.
function test_workspace_flows_canvas_values_say_what_a_result_may_name()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'valueGroups', 'offersResult', 'flowLoops', 'loopOf'),
		<<<'JS'
var KINDS = {
    web: { name: 'Web', into: false, out: ['next'] },
    constants: { name: 'Constants', into: false, pure: true, out: [] },
    post: { name: 'Post', into: true, out: ['done', 'failed'] },
    email: { name: 'Email', into: true, out: ['done', 'failed'] }
};
var FL = { outputs: { post: [{ key: 'message_id', label: 'Message', type: 'number' }], email: [] }, trigger_outputs: { kinds: {}, events: {} } };
function box(id, kind, config, y) { return { id: id, kind: kind, label: '', config: config, x: 0, y: y }; }
state = { graph: { nodes: [
    box('web_1', 'web', { fields: [{ key: 'text', type: 'text' }] }, 0),
    box('constants_1', 'constants', { rows: [{ key: 'text', type: 'text', value: 'a' }] }, 1),
    box('post_1', 'post', {}, 2),
    box('email_1', 'email', {}, 3)
], edges: [{ from: 'web_1', to: 'post_1', on: 'next' }, { from: 'post_1', to: 'email_1', on: 'done' }] } };
var first = valueGroups(nodeById('post_1'));
var later = valueGroups(nodeById('email_1'));
console.log(JSON.stringify({
    keyed: first.map(function (group) { return group.node.id + ':' + group.values[0].key; }),
    first: offersResult(first),
    later: offersResult(later),
    numbers: offersResult(later.map(function (group) {
        return { node: group.node, values: group.values.filter(function (one) { return one.type === 'number'; }) };
    })),
    none: offersResult([])
}));
JS
	);

	if ($result !== null) {
		pg_assert_same(array('web_1:text', 'constants_1:text'), $result['keyed'], 'the first box is offered two fields keyed "text"');
		pg_assert_same(false, $result['first'], 'neither is a box\'s sentence');
		pg_assert_same(true, $result['later'], 'the box after a post is offered its sentence');
		pg_assert_same(false, $result['numbers'], 'a field of numbers is not');
		pg_assert_same(false, $result['none'], 'an empty list neither');
	}

	$field = ws_flows_canvas_test_script_function((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'), 'valueField');

	pg_assert_same(1, substr_count($field, "t('fl_values_result')"), 'the line stands once in the list');
	pg_assert_true((bool) preg_match("/if \(offersResult\(groups\)\) \{\s*list\.appendChild\([^\n]*t\('fl_values_result'\)/", $field), 'under its condition');
	pg_assert_contains("'fl_values_result'    => lang(", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php'), 'its words reach the canvas');
}

// The groups of the flow boxes and their colours (dark theme as the visual
// spec gives them; workspace-flows-visual-spec.md), in their listing order.
function ws_flows_canvas_test_groups()
{
	return array(
		'start' => array('#6fdca6', array('manual', 'schedule', 'event', 'join', 'row', 'no_order', 'web', 'mention')),
		'values' => array('#e58fd0', array('constants', 'value')),
		'logic' => array('#e9b44c', array('condition', 'split', 'delay', 'set_variable', 'end', 'for_each', 'for_each_end')),
		'people' => array('#b49cff', array('task', 'task_open', 'checkin', 'approval', 'task_digest', 'lead')),
		'assist' => array('#d29cff', array('write_post', 'assist')),
		'message' => array('#6ea8ff', array('post', 'email', 'sms', 'whatsapp', 'notify', 'report')),
		'system' => array('#45c4d6', array('web_check', 'webhook', 'change', 'start_flow', 'start_action', 'mcp', 'row_add', 'row_set', 'row_get', 'rows_get', 'record_get', 'records_find', 'list_records', 'contact_group', 'ai', 'agent'))
	);
}

// WCAG contrast ratio of two #rrggbb colours.
function ws_flows_canvas_test_contrast($one, $two)
{
	$light = function ($hex) {
		$sum = 0;

		foreach (array(array(1, .2126), array(3, .7152), array(5, .0722)) as $part) {
			$value = hexdec(substr($hex, $part[0], 2)) / 255;
			$sum += $part[1] * (($value <= .03928) ? $value / 12.92 : pow(($value + .055) / 1.055, 2.4));
		}

		return $sum;
	};
	$a = $light($one);
	$b = $light($two);

	return (max($a, $b) + .05) / (min($a, $b) + .05);
}

// Every kind of box has exactly one group, the plan's, and a box and its
// outline entry carry the group's class; the palette offers no kind
// without one. Before, only four kinds had a colour of their own.
function test_workspace_flows_canvas_every_kind_has_one_group()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));

	pg_assert_true((bool) preg_match('/\n    var KINDS = \{\n.*?\n    \};\n/s', $source, $kinds), 'KINDS is in the script');
	pg_assert_true((bool) preg_match('/\n    var PALETTE = \[\n.*?\n    \];\n/s', $source, $palette), 'PALETTE is in the script');
	pg_assert_contains("className: 'wsf-card ' + kindClasses(node.kind)", $source, 'a box takes its group class (canvas.box())');
	pg_assert_contains("el('li', 'wsf-outline-item ' + kindClasses(node.kind))", $source, 'an outline entry takes its group class');

	$result = ws_flows_canvas_test_node(
		array('kindClasses'),
		$kinds[0] . $palette[0] . <<<'JS'
var out = { groups: {}, classes: {}, palette: PALETTE.map(function (item) { return item[0]; }) };
Object.keys(KINDS).forEach(function (kind) {
    out.groups[kind] = KINDS[kind].group;
    out.classes[kind] = kindClasses(kind);
});
out.unknown = kindClasses('nothing');
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	$expected = array();

	foreach (ws_flows_canvas_test_groups() as $group => $entry) {
		foreach ($entry[1] as $kind) {
			pg_assert_false(isset($expected[$kind]), $kind . ' is in one group only');
			$expected[$kind] = $group;
		}
	}

	ksort($expected);
	$given = $result['groups'];
	ksort($given);
	pg_assert_same($expected, $given, 'each kind in its group, none left out');

	foreach ($result['classes'] as $kind => $classes) {
		pg_assert_same('wsf-node-' . $kind . ' wsf-group-' . $expected[$kind], $classes, $kind . "'s classes");
	}

	pg_assert_same('wsf-node-unknown', $result['unknown'], 'an unknown kind has no group');
	pg_assert_same(array(), array_values(array_diff($result['palette'], array_keys($expected))), 'every kind the palette adds has a group');
}

// Each kind of box leaves on the outcomes the server lets an arrow leave
// it on (ws_flow_kinds()), in its order: the first is a new arrow's. An MCP
// box with a tool that asks first also leaves on how its request ended.
function test_workspace_flows_canvas_kinds_leave_on_the_servers_outcomes()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));

	pg_assert_true((bool) preg_match('/\n    var KINDS = \{\n.*?\n    \};\n/s', $source, $kinds), 'KINDS is in the script');

	$result = ws_flows_canvas_test_node(
		array(),
		$kinds[0] . <<<'JS'
var out = {};
Object.keys(KINDS).forEach(function (kind) { out[kind] = KINDS[kind].out; });
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	$server = ws_flow_kinds();

	pg_assert_true(isset($server['mcp']), 'the server has the MCP box');

	// A kind the canvas does not build yet (the table boxes) is left out.
	// A Pinegrap AI box's arrows follow its settings: the canvas holds a
	// writing box's, kindOf() a classifying box's (ws_step_ai_arrow_outcomes()).
	foreach (array_intersect_key($server, $result) as $kind => $info) {
		// A Split box's follow its arms: the canvas holds a new box's two,
		// kindOf() the rest (ws_flow_split_arrow_outcomes()).
		if ($kind === 'ai') {
			$outcomes = array_values(array_diff(ws_step_ai_arrow_outcomes(ws_step_ai_normalize(array())), array('always')));
		} elseif ($kind === 'split') {
			$outcomes = array_values(array_diff(ws_flow_split_arrow_outcomes(ws_flow_split_normalize(array('arms' => array(array('share' => 50), array('share' => 50))))), array('always')));
		} else {
			$outcomes = array_values((array) $info['outcomes']);
		}

		pg_assert_same($outcomes, $result[$kind], $kind . "'s outcomes");
	}

	$kind_of = substr($source, (int) strpos($source, 'function kindOf('), 900);
	pg_assert_contains("(node.config.mode === 'classify')", $kind_of, 'a classifying AI box leaves on its named outcomes');
	pg_assert_contains("concat(['other', 'failed'])", $kind_of);

	pg_assert_same(array(), array_values(array_diff(array_keys($result), array_keys($server))), 'the canvas has no kind the server lacks');

	pg_assert_same(array('done', 'failed', 'rejected', 'expired', 'withdrawn'), $result['mcp'] ?? null, 'the MCP box leaves on how its request ended');
}

// Each group's colour is set once per theme: dark the spec's, light a
// deeper tone readable on white (4.5:1); a box is a 196 x 72 card with the
// hairline, its group's colour on its tile, kind and port, never on its
// border or as a left stripe, a value box dashed; flow arrows 1.75 px
// #7d8696 with a filled head; the scheduled-action drawing uses the groups
// and the card too.
function test_workspace_flows_canvas_group_colours()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	foreach (ws_flows_canvas_test_groups() as $group => $entry) {
		pg_assert_true((bool) preg_match('/\n\.wsf-group-' . $group . ' \{ --wsf-kind: light-dark\((#[0-9a-f]{6}), (#[0-9a-f]{6})\); \}/', $css, $tones), $group . ' has a colour for each theme');
		pg_assert_same(1, preg_match_all('/\.wsf-group-' . $group . ' \{ --wsf-kind/', $css), $group . "'s colour is set once");
		pg_assert_true(ws_flows_canvas_test_contrast($tones[1], '#ffffff') >= 4.5, $group . ' light ' . $tones[1] . ' keeps 4.5:1 on white');
		pg_assert_same($entry[0], $tones[2], $group . "'s dark colour is the spec's");
	}

	pg_assert_false((bool) preg_match('/\.wsf-node-(manual|task|end|constants|value) \{ --wsf-kind/', $css), 'no colour per kind');
	pg_assert_true((bool) preg_match('/\n\.pgc-node\.wsf-card \{[^}]*\}/', $css, $box), 'a flow box is a card');
	pg_assert_contains("  width: 196px;\n  height: 72px;\n", $box[0], 'of 196 x 72 px');
	pg_assert_contains('  border: 1px solid var(--pg-border-color-translucent);', $box[0], 'with the hairline');
	pg_assert_contains('  border-radius: 13px;', $box[0], 'rounded 13 px');
	pg_assert_contains('  box-shadow: var(--pg-shadow-card);', $box[0], 'and the card shadow');
	pg_assert_false(strpos($box[0], 'border-left') !== false, 'no left stripe');
	pg_assert_contains(".pg-icon-tile.wsf-node-tile {\n  --pg-tone: var(--wsf-kind, var(--pg-tone-gray));\n  width: 30px;\n  height: 30px;\n}", $css, "the tile takes its group's colour");
	pg_assert_contains('.pgc-node[class*="wsf-group-"] { --pgc-node-accent: var(--wsf-kind); }', $css, "a box's port takes its group's colour");
	pg_assert_false((bool) preg_match('/\n\.wsf-outline-item \{[^}]*border-left/', $css), 'no left stripe on a List view entry either');
	pg_assert_contains(".pgc-node.wsf-group-values {\n  border-style: dashed;\n}", $css, 'a value box is dashed');
	pg_assert_contains('  --pgc-ring: #7c3aed;', $css, 'the selection ring');
	pg_assert_contains('  --pgc-ring: #a78bfa;', $css, 'the dark selection ring');
	pg_assert_contains(".pgc-edge-line {\n  fill: none;\n  stroke: var(--pgc-line, #7d8696);\n  stroke-width: 2;\n  marker-end: var(--pgc-marker, none);\n}", $css, 'control arrows');
	pg_assert_contains(":is(.wsf-app, .wsf-embed) .pgc-edge:not(.pgc-selected) .pgc-edge-line {\n  stroke-width: 1.75;\n}", $css, 'flow arrows 1.75 px');
	pg_assert_contains("  --pgc-marker: url(#wsf-arrow);\n", $css, "the Flows canvas's arrowhead");
	pg_assert_contains('.pgc-arrowhead { fill: var(--pgc-line, #7d8696); }', $css, 'a filled head');
	pg_assert_contains('.pgc-edge.wsf-edge-taken .pgc-edge-line', $css, 'the run view keeps its taken arrows');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_true((bool) preg_match('/var ACTION_KINDS = \{(.*?)\};/s', $source, $actions), 'ACTION_KINDS is in the script');
	preg_match_all("/'wsf-group-([a-z]+)'/", $actions[1], $used);
	pg_assert_same(4, count($used[1]), 'every scheduled-action box has a group');
	pg_assert_same(array(), array_values(array_diff($used[1], array_keys(ws_flows_canvas_test_groups()))), 'only groups the CSS colours');
	pg_assert_contains("el('div', 'pgc-node wsf-card ' + (ACTION_KINDS[node.kind] || ''))", $source, 'the scheduled-action drawing draws the card');
	pg_assert_contains("className: 'wsf-card ' + kindClasses(node.kind),", $source, 'a flow box is the card');
	pg_assert_true((bool) preg_match("/size: function \\(\\) \\{\\n\\s+return \\{ w: BOX_W, h: BOX_H \\};/", $source), 'the core places, fits and routes the card at its size');
}

// A value dot with no room for a readable piece of its name shows its ring
// alone, the name only while pointed at: before, the first letter of each
// open value stood between the rings of a selected Ask Pinegrap AI box, half
// under the next ring.
function test_workspace_flows_canvas_narrow_dot_is_its_ring_alone()
{
	$result = ws_flows_canvas_test_node(array('dataRowSlots', 'dotName'), ws_flows_canvas_test_sizes() . <<<'JS'
var row = dataRowSlots(0, 4, 3).out;
var look = function (width) {
    var heard = {};
    var dot = { style: { opacity: '' }, addEventListener: function (name, run) { heard[name] = run; } };
    var label = { style: { display: '' } };
    var seen = [];

    dotName(dot, label, width);
    seen.push(label.style.display);
    ['mouseenter', 'mouseleave'].forEach(function (name) {
        if (heard[name]) { heard[name](); }
        seen.push(label.style.display + dot.style.opacity);
    });

    return seen;
};
console.log(JSON.stringify({ used: look(row[0].width), open: look(row[1].width), cut: look(24), room: look(44) }));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('', '', ''), $result['used'], 'a value in use keeps its name');
	pg_assert_same(array('none', '1', 'none'), $result['open'], 'an open value beside it is its ring, its name while pointed at');
	pg_assert_same(array('none', '1', 'none'), $result['cut'], 'no lone letter beside a ring');
	pg_assert_same(array('', '', ''), $result['room'], 'a name with room for a few letters stays');
}

// The flow canvas's own sizes as its script has them: the card's BOX_W and
// BOX_H, and DATA_ROW.
function ws_flows_canvas_test_sizes()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));

	preg_match_all('/^    var (BOX_W|BOX_H) = [0-9]+;$/m', $source, $boxes);
	preg_match_all('/^    var DATA_ROW = [^\n]+;$/m', $source, $rows);
	pg_assert_same(3, count($boxes[0]) + count($rows[0]), 'the box and row sizes are in the scripts');

	return implode("\n", array_merge($boxes[0], $rows[0])) . "\n";
}

// The row under a box never grows wider than its box: for 1 to 6 values
// given, with no, one or two fields read, every chip and dot lies within
// the box's width, none overlaps the next while they fit, and a dot is
// never narrower than its ring. Before, the chips (76 px) and dots (84 px)
// went on in one row, so a box giving four values ("Ask for approval")
// spread it under its neighbours.
function test_workspace_flows_canvas_data_row_stays_within_the_box()
{
	$result = ws_flows_canvas_test_node(array('dataRowSlots'), ws_flows_canvas_test_sizes() . <<<'JS'
var out = { box: BOX_W, ring: DATA_ROW.ring, rows: [] };
[0, 1, 2].forEach(function (fields) {
    [1, 2, 3, 4, 5, 6].forEach(function (outs) {
        out.rows.push({ fields: fields, outs: outs, slots: dataRowSlots(fields, outs) });
    });
});
out.two = dataRowSlots(0, 2);
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	foreach ($result['rows'] as $row) {
		$name = $row['fields'] . ' fields, ' . $row['outs'] . ' values';
		$all = array_merge($row['slots']['field'], $row['slots']['out']);

		pg_assert_same($row['fields'], count($row['slots']['field']), $name . ': a slot per field');
		pg_assert_same($row['outs'], count($row['slots']['out']), $name . ': a slot per value');

		foreach ($all as $index => $slot) {
			pg_assert_true($slot['left'] >= 0 && $slot['left'] + $slot['width'] <= $result['box'], $name . ': item ' . $index . ' within the box');
			pg_assert_true($slot['width'] >= $result['ring'], $name . ': item ' . $index . ' at least a ring wide');

			if ($index > 0) {
				pg_assert_true($slot['left'] >= $all[$index - 1]['left'] + $all[$index - 1]['width'], $name . ': item ' . $index . ' after the one before');
			}
		}
	}

	pg_assert_same(array(array('left' => 8, 'width' => 84), array('left' => 96, 'width' => 84)), $result['two']['out'], 'two values keep their full width');
}

// Short of room, the values no thread takes yet (drawn while their box is
// selected, last in the row) shrink to their ring so the chips and the
// dots in use keep their labels: "Post a message" selected with a field
// read and four values open cut every label to a letter before (#4060).
function test_workspace_flows_canvas_data_row_open_dots_shrink_first()
{
	$result = ws_flows_canvas_test_node(array('dataRowSlots'), ws_flows_canvas_test_sizes() . <<<'JS'
console.log(JSON.stringify({
    box: BOX_W,
    ring: DATA_ROW.ring,
    field: DATA_ROW.field,
    out: DATA_ROW.out,
    open: dataRowSlots(1, 4, 4),
    some: dataRowSlots(1, 4, 2),
    fits: dataRowSlots(0, 2, 2),
    many: dataRowSlots(2, 6, 1),
    sixteen: dataRowSlots(0, 16, 16)
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(14, $result['ring'], 'a value ring is 14 px');
	pg_assert_same(array(array('left' => 8, 'width' => 76)), $result['open']['field'], 'the field chip keeps its whole width');
	pg_assert_same(array(14, 14, 14, 14), array_column($result['open']['out'], 'width'), 'the open values shrink to their ring');

	$some = array_column($result['some']['out'], 'width');
	pg_assert_same(array(14, 14), array_slice($some, 2), 'the open values shrink to their ring');
	pg_assert_true(($some[0] >= 44) && ($some[1] >= 44), 'values in use keep room for their label: ' . implode(', ', $some));
	pg_assert_same(array($result['out'], $result['out']), array_column($result['fits']['out'], 'width'), 'a row that fits keeps every label');

	pg_assert_same(16, count($result['sixteen']['out']), 'sixteen open values, a slot each');

	foreach (array('open', 'some', 'many', 'sixteen') as $name) {
		$all = array_merge($result[$name]['field'], $result[$name]['out']);

		foreach ($all as $index => $slot) {
			pg_assert_true($slot['left'] + $slot['width'] <= $result['box'] - 8 + 1, $name . ': item ' . $index . ' within the box');
			pg_assert_true($slot['width'] >= $result['ring'], $name . ': item ' . $index . ' at least a ring wide');
		}
	}
}

// Ports and value dots are drawn small and taken by a target of at least
// 24 x 24 px (#4060): a 10 px arrow port, 12 px on hover; a 14 px ring with
// an 8 px icon, the row 14 px high.
function test_workspace_flows_canvas_dots_are_small_with_a_large_target()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$rule = function ($selector) use ($css) {
		pg_assert_true((bool) preg_match('/\n' . preg_quote($selector, '/') . ' \{([^}]*)\}/', $css, $found), $selector . ' is styled');

		return $found[1] ?? '';
	};
	$px = function ($body, $property) {
		return preg_match('/\n  ' . preg_quote($property, '/') . ': (-?[0-9.]+)px;/', $body, $found) ? (float) $found[1] : null;
	};

	$port = $rule('.pgc-port');
	pg_assert_same(10.0, $px($port, 'width'), 'an arrow port is 10 px wide');
	pg_assert_same(10.0, $px($port, 'height'), 'and 10 px high');
	pg_assert_contains('transform: scale(1.2);', $rule('.pgc-port-out:hover'), '12 px on hover');
	$inset = -$px($rule('.pgc-port::before'), 'inset');
	pg_assert_true(10 + 2 * $inset >= 24, 'the port is taken by a 24 px target');

	$ring = $rule('.wsf-data-ring');
	pg_assert_same(14.0, $px($ring, 'width'), 'a value ring is 14 px');
	pg_assert_same(8.0, $px($ring, 'font-size'), 'with an 8 px icon');
	pg_assert_contains('position: relative;', $ring, 'the ring holds its target');
	$inset = -$px($rule('.wsf-data-ring::before'), 'inset');
	pg_assert_true(14 + 2 * $inset >= 24, 'the ring is taken by a 24 px target');
	pg_assert_same(14.0, $px($rule('.wsf-data'), 'height'), 'the row is as high as the ring');
}

// The Next row of the side panel stays inside it (#4059): the target's name
// is cut with an ellipsis, the outcome select goes under it and may shrink,
// and the panel never scrolls sideways.
function test_workspace_flows_canvas_next_row_fits_the_panel()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_true((bool) preg_match('/\n\.wsf-side \{[^}]*overflow-x: hidden;/', $css), 'the side panel does not scroll sideways');
	pg_assert_true((bool) preg_match('/\n\.wsf-link \{[^}]*flex-wrap: wrap;[^}]*min-width: 0;/', $css), 'a Next row wraps');
	pg_assert_true((bool) preg_match('/\n\.wsf-link-name \{[^}]*min-width: 0;/', $css), 'the name may shrink');
	pg_assert_true((bool) preg_match('/\n\.wsf-link-on \{[^}]*flex: 1 1 100%;[^}]*min-width: 0;/', $css), 'the outcome goes on its own line and may shrink');
	pg_assert_contains("nameText(nodeById(edge.to), 'wsf-link-name text-truncate')", $source, 'the name is cut with an ellipsis');
	pg_assert_contains("pick.className = 'pg-input pg-input-sm wsf-link-on';", $source, 'the outcome select is no longer as wide as its longest choice');
	pg_assert_false(strpos($source, "form-control-sm w-auto';") !== false, 'no w-auto outcome select');
}

// A thread that would pass under another box hangs deeper until it passes
// below it; one that passes clear keeps its sag, and so does one whose box
// lies too far down to hang below.
function test_workspace_flows_canvas_thread_bends_around_a_box()
{
	$result = ws_flows_canvas_test_node(array('threadPath'), ws_flows_canvas_test_sizes() . <<<'JS'
var y = 81;
console.log(JSON.stringify({
    clear: threadPath(104, y, 704, y, 46, []),
    below: threadPath(104, y, 704, y, 46, [{ x: 300, y: 400 }]),
    under: threadPath(104, y, 704, y, 46, [{ x: 300, y: 40 }]),
    deep: threadPath(104, y, 704, y, 46, [{ x: 300, y: 110 }])
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(46, $result['clear']['sag'], 'nothing in the way: its own sag');
	// It leaves the dot straight down and enters the chip straight up: 12 px
	// upright at each end, the curve between them with its control points
	// right below the ends, so it never crosses a name beside them.
	pg_assert_same('M104 81 V93 C104 124 704 124 704 93 V81', $result['clear']['d'], 'upright ends, the curve below the chord');
	pg_assert_same(46, $result['below']['sag'], 'a box far below is not in the way');
	pg_assert_true($result['under']['sag'] > 46, 'a box in the way: it hangs deeper');
	// The curve's lowest point is three quarters of the way from the upright
	// ends' level to its control points; it passes below the box and its
	// data row (40 + 72 + 18).
	preg_match('/ C[0-9.]+ ([0-9.]+) /', $result['under']['d'], $control);
	pg_assert_true(93 + 0.75 * ((float) $control[1] - 93) > 130, 'and passes below the box');
	pg_assert_same(46, $result['deep']['sag'], 'a box too far down to pass below: its own sag');
}

// The row as drawn: a box's chips and dots within its width, a value no
// thread takes drawn only while its box is selected, and the dots in the
// order of the boxes they reach. With the strip's Data threads not pressed
// (the start) only the threads of the box chosen or pointed at are drawn,
// and a box reading values whose threads are not drawn carries the
// "N values" mark; nothing is dimmed. Before, every thread was drawn all the
// time and those of other boxes dimmed.
function test_workspace_flows_canvas_data_row_drawing()
{
	$result = ws_flows_canvas_test_node(array('dataRowSlots', 'dotName', 'threadPath', 'toneClass', 'drawData', 'threadFocus', 'markThreads', 'pointThreads'), ws_flows_canvas_test_sizes() . <<<'JS'
var THREAD_TONES = { number: 3, text: 3 };
var drawn = {};
var nodes = [
    { id: 'a', kind: 'approval', x: 0, y: 0 },
    { id: 'b', kind: 'task', x: 640, y: 0 },
    { id: 'c', kind: 'post', x: 320, y: 0 }
];
function nodeById(id) { return nodes.filter(function (node) { return node.id === id; })[0] || null; }
function thread(token, to, field) { return { token: token, from: 'a', to: to, field: field, fieldLabel: field, value: token, type: 'text', tone: 0, skipped: false }; }
var extra = [];
function dataThreads() { return [thread('t1', 'b', 'title'), thread('t2', 'b', 'text'), thread('t3', 'c', 'text'), thread('t4', 'b', 'title')].concat(extra); }
function boxValues() { return ['t1', 't2', 't3', 't4', 't5', 't6'].map(function (token) { return { token: token, label: token, type: 'text' }; }); }
function bindTargets() { return []; }
function liveDot() {}
function threadHit() {}
function svgEl(tag, className) { return new FakeNode(tag, className); }
FakeNode.prototype.style = null;
ui.layer = new FakeNode('div');
ui.svg = new FakeNode('svg');
ui.boxes.querySelector = function (selector) {
    var id = /data-node="([^"]+)"/.exec(selector)[1];
    return (drawn[id] = drawn[id] || new FakeNode('div', 'pgc-node'));
};
var made = el;
el = function (tag, className, text) {
    var node = made(tag, className, text);
    node.style = { setProperty: function (name, value) { node.style[name] = value; } };
    return node;
};
state.graph = { nodes: nodes };
state.edit = true;
function row(id) {
    return (drawn[id] ? drawn[id].children : []).filter(function (item) { return item.className.indexOf('wsf-data-mark') === -1; }).map(function (item) {
        return { kind: item.className.indexOf('wsf-data-out') !== -1 ? 'out' : 'field', left: parseInt(item.style.left, 10), width: parseInt(item.style['--wsf-w'], 10), name: item.title, unused: item.className.indexOf('wsf-data-unused') !== -1 };
    });
}
function mark(id) {
    var found = (drawn[id] ? drawn[id].children : []).filter(function (item) { return item.className === 'wsf-data-mark'; })[0];
    return found ? { dots: found.children.length - 1, text: found.title, hidden: found.getAttribute('aria-hidden') } : null;
}
function redraw() { drawn = {}; ui.svg.children = []; drawData(); }
state.threads = true;
redraw();
var out = { plain: row('a'), reader: row('b'), paths: ui.svg.children.length, allMark: mark('b') };
state.selected = { type: 'node', id: 'a' };
redraw();
out.selected = row('a');
state.threads = false;
state.selected = null;
redraw();
out.rest = { a: row('a'), b: row('b'), c: row('c'), paths: ui.svg.children.length, markB: mark('b'), markC: mark('c'), markA: mark('a') };
drawn = {};
ui.svg.children = [];
pointThreads('c');
out.pointed = { a: row('a').map(function (item) { return item.name; }), c: row('c').filter(function (item) { return !item.unused; }).map(function (item) { return item.name; }), paths: ui.svg.children.length, markB: mark('b'), markC: mark('c') };
drawn = {};
ui.svg.children = [];
pointThreads('');
out.leaving = { timers: live(), still: ui.svg.children.length };
fire();
out.left = { paths: ui.svg.children.length, markC: mark('c') };
state.selected = { type: 'node', id: 'b' };
redraw();
out.chosen = { a: row('a').map(function (item) { return item.name; }), b: row('b').filter(function (item) { return !item.unused; }).map(function (item) { return item.name; }), open: row('b').filter(function (item) { return item.unused; }).length, paths: ui.svg.children.length, markC: mark('c') };
// The chosen box reads a value of c, which reads one of a: c shows the dot
// its thread leaves, not its mark under it.
extra = [{ token: 't7', from: 'c', to: 'b', field: 'note', fieldLabel: 'note', value: 't7', type: 'number', tone: 0, skipped: false }];
redraw();
out.giving = { c: row('c').map(function (item) { return item.name; }), markC: mark('c') };
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	foreach (array('plain', 'reader', 'selected') as $part) {
		foreach ($result[$part] as $item) {
			pg_assert_true($item['left'] >= 0 && $item['left'] + $item['width'] <= 196, $part . ': ' . $item['name'] . ' within the box');
		}
	}

	pg_assert_same(array('t3', 't1', 't2', 't4'), array_column($result['plain'], 'name'), 'the dot reaching the nearer box first');
	pg_assert_same(array(false, false, false, false), array_column($result['plain'], 'unused'), 'unused values not drawn while the box is not selected');
	pg_assert_same(array('title', 'text'), array_column($result['reader'], 'name'), 'the reading box shows a chip per field');
	pg_assert_same(4, $result['paths'], 'a thread per value and field');
	pg_assert_same(6, count($result['selected']), 'selected: its unused values too');
	pg_assert_same(array(true, true), array_slice(array_column($result['selected'], 'unused'), 4), 'the unused ones last');
	pg_assert_same(null, $result['allMark'], 'every thread drawn: no mark');

	pg_assert_same(array(), $result['rest']['a'], 'at rest: no row of dots');
	pg_assert_same(array(), $result['rest']['b'], 'at rest: no chips');
	pg_assert_same(0, $result['rest']['paths'], 'at rest: no thread');
	pg_assert_same(array('dots' => 3, 'text' => 'fl_values_mark 3', 'hidden' => 'true'), $result['rest']['markB'], 'a box reading three values: three dots and its count');
	pg_assert_same(array('dots' => 1, 'text' => 'fl_values_one', 'hidden' => 'true'), $result['rest']['markC'], 'one value: its own words');
	pg_assert_same(null, $result['rest']['markA'], 'a box reading nothing: no mark');

	pg_assert_same(array('t3'), $result['pointed']['a'], 'pointed: only the dot its thread leaves on the other box');
	pg_assert_same(array('text'), $result['pointed']['c'], 'pointed: its own chip');
	pg_assert_same(1, $result['pointed']['paths'], 'pointed: only its thread');
	pg_assert_same(null, $result['pointed']['markC'], 'the pointed box shows its chips, not its mark');
	pg_assert_same(3, $result['pointed']['markB']['dots'], 'the other reading box keeps its mark');
	pg_assert_same(array(200), $result['leaving']['timers'], 'leaving the box: its threads go after 200 ms');
	pg_assert_same(0, $result['left']['paths'], 'then they are gone');
	pg_assert_same(1, $result['left']['markC']['dots'], 'and its mark is back');

	pg_assert_same(array('t1', 't2', 't4'), $result['chosen']['a'], 'chosen: the dots it reads from');
	pg_assert_same(array('title', 'text'), $result['chosen']['b'], 'chosen: its chips');
	pg_assert_same(6, $result['chosen']['open'], 'and its own unused values, so a thread can be drawn from one');
	pg_assert_same(3, $result['chosen']['paths'], 'chosen: its threads in, none of the others');
	pg_assert_same(1, $result['chosen']['markC']['dots'], 'another reading box keeps its mark');
	pg_assert_same(array('t7'), $result['giving']['c'], 'a reading box giving the chosen one a value shows its dot');
	pg_assert_same(null, $result['giving']['markC'], 'and no mark under it');
}

// Every kind of box has a line icon of its own in workspace.js's set (16 ×
// 16 view, drawn by flowIcon() as an SVG the screen reader skips); the
// canvas draws boxes, palette, outline, template cards and run steps with
// it, and the mini window of a draft with the same paths. Before, each kind
// had a Bootstrap icon, and the mini window none.
function test_workspace_flows_canvas_kinds_have_line_icons()
{
	$flow = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$host = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	pg_assert_true((bool) preg_match('/\n    var KINDS = \{\n.*?\n    \};\n/s', $flow, $kinds), 'KINDS is in the canvas script');
	pg_assert_true((bool) preg_match('/\n    var PALETTE = \[\n.*?\n    \];\n/s', $flow, $palette), 'PALETTE is in the canvas script');
	pg_assert_true((bool) preg_match('/\n    var FLOW_ICONS = \{\n.*?\n    \};\n/s', $host, $icons), 'FLOW_ICONS is in workspace.js');
	pg_assert_false(strpos($kinds[0] . $palette[0], "'bi-") !== false, 'no Bootstrap icon left on a kind');

	foreach (array("cardFace(box, K.flowIcon(node.kind), t(kind.name))", "tile.appendChild(K.flowIcon(node.kind))", "K.flowIcon(item[0], '')") as $use) {
		pg_assert_contains($use, $flow, 'the canvas draws ' . $use);
	}

	pg_assert_contains('flowIcon: flowIcon,', $host, 'the kit lends flowIcon()');
	pg_assert_contains('flowIconPaths(node.kind).forEach', $host, 'the mini window draws the same icon');

	$result = ws_flows_canvas_test_node(array(), $kinds[0] . $icons[0]
		. ws_flows_canvas_test_script_function($host, 'flowIconPaths') . ws_flows_canvas_test_script_function($host, 'flowIcon') . <<<'JS'
document.createElementNS = function (ns, tag) { var node = new FakeNode(tag); node.ns = ns; return node; };
var made = flowIcon('approval', 'me-1');
console.log(JSON.stringify({
    kinds: Object.keys(KINDS),
    icons: Object.keys(FLOW_ICONS),
    paths: FLOW_ICONS,
    unknown: flowIconPaths('nothing'),
    made: { tag: made.tag, ns: made.ns, attrs: made.attrs, paths: made.children.map(function (path) { return path.attrs.d; }) }
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(), array_values(array_diff($result['kinds'], $result['icons'])), 'every kind has its icon');
	pg_assert_same(array(), array_values(array_diff($result['icons'], $result['kinds'])), 'no icon for a kind that is not there');

	foreach ($result['paths'] as $kind => $paths) {
		pg_assert_true(count($paths) > 0, $kind . ' has a path');

		foreach ($paths as $d) {
			pg_assert_true((bool) preg_match('/^M[0-9. ]+[MLHVCSQTAZmlhvcsqtaz0-9 .-]*$/', $d), $kind . ': a path: ' . $d);
			// Every absolute point stays in the 16 × 16 view.
			preg_match('/^M([0-9.]+) ([0-9.]+)/', $d, $first);
			pg_assert_true($first[1] >= 0 && $first[1] <= 16 && $first[2] >= 0 && $first[2] <= 16, $kind . ': starts in the view');
		}
	}

	pg_assert_same(array('M2.5 2.5h11v11h-11z'), $result['unknown'], 'an unknown kind: a plain square');
	pg_assert_same('svg', $result['made']['tag']);
	pg_assert_same('http://www.w3.org/2000/svg', $result['made']['ns']);
	pg_assert_same(array('class' => 'ws-flow-icon me-1', 'viewBox' => '0 0 16 16', 'width' => '16', 'height' => '16', 'aria-hidden' => 'true', 'focusable' => 'false'), $result['made']['attrs']);
	pg_assert_same($result['paths']['approval'], $result['made']['paths'], 'its paths drawn');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_true((bool) preg_match('/\n\.ws-flow-icon \{[^}]*width: 16px;[^}]*stroke: currentColor;[^}]*stroke-width: 1\.5;/', $css), 'drawn 16 px with a 1.5 px stroke in the colour around it');
}

// Saved templates in the gallery: a saved or changed one comes first (the
// latest changed first), a deleted one goes; a saved card carries the mark
// of its own group, and edit and delete only for whoever may change it; a
// built-in card stays a card with Use alone. The editor's ⋯ offers "Save as
// template" behind the config's template_save.
function test_workspace_flows_canvas_saved_templates()
{
	$result = ws_flows_canvas_test_node(array('templatesKept', 'offerCard', 'templateCard', 'savedMark', 'savedTools'), <<<'JS'
var KINDS = { manual: { name: 'fl_kind_manual' } };
var FL = { template_categories: { team: 'Team', site: 'Site', sales: 'Sales', saved: 'Saved on this site' } };
K.flowIcon = function (kind) { return new FakeNode('svg', 'ws-flow-icon ' + kind); };
var edited = [], binned = [];
function templateDialog(template) { edited.push(template.key); }
function binTemplate(template) { binned.push(template.key); }
function useTemplate() { return Promise.resolve(); }
function card(key, saved) {
    return { key: key, category: saved ? 'saved' : 'team', title: 'T ' + key, help: 'line', start: 'manual', boxes: 1, threads: 0,
        graph: { nodes: [{ id: 'a', kind: 'manual' }] }, saved: saved || undefined };
}
var list = [card('site_2', { category: 'sales', edit: true }), card('morning')];
var out = {};
function keys(items) { return items.map(function (item) { return item.key; }); }
out.saved = keys(templatesKept(list, card('site_3', { category: 'team', edit: true }), null));
out.changed = keys(templatesKept([card('morning'), card('site_2', { category: 'sales', edit: true })], card('site_2', { category: 'site', edit: true }), card('site_2')));
out.deleted = keys(templatesKept(list, null, card('site_2')));
out.unchanged = keys(list);
var mine = templateCard(card('site_2', { category: 'sales', edit: true }), null);
var theirs = templateCard(card('site_4', { category: 'team', edit: false }), null);
var builtin = templateCard(card('morning'), null);
out.mine = [mine.children[1].className, textOf(mine.children[1]), buttonsOf(mine).length];
out.theirs = [textOf(theirs.children[1]), buttonsOf(theirs).length];
out.builtin = [builtin.children[1].tag, buttonsOf(builtin).length];
buttonsOf(mine)[1].click();
buttonsOf(mine)[2].click();
out.edited = edited;
out.binned = binned;
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('site_3', 'site_2', 'morning'), $result['saved'], 'a saved template comes first');
	pg_assert_same(array('site_2', 'morning'), $result['changed'], 'a changed template moves first, once');
	pg_assert_same(array('morning'), $result['deleted'], 'a deleted template goes');
	pg_assert_same(array('site_2', 'morning'), $result['unchanged'], 'the list handed in is not changed');
	pg_assert_contains('badge', $result['mine'][0], 'a saved card is marked');
	pg_assert_same('Sales', $result['mine'][1], 'with its own group');
	pg_assert_same(3, $result['mine'][2], 'Use, edit and delete for whoever may change it');
	pg_assert_same(array('Team', 1), $result['theirs'], 'Use alone for the others');
	pg_assert_same(array('h4', 1), $result['builtin'], 'a built-in card has no mark and Use alone');
	pg_assert_same(array('site_2'), $result['edited'], 'edit opens the dialog for that template');
	pg_assert_same(array('site_2'), $result['binned'], 'delete asks for that template');

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$more = ws_flows_canvas_test_script_function($script, 'moreMenu');

	pg_assert_contains('FL.template_save', $more, 'Save as template only where the config allows it');
	pg_assert_contains("'ws_flow_template_save'", $script, 'the save goes through the panel action');
	pg_assert_contains("'ws_flow_template_update'", $script, 'the change goes through the panel action');
	pg_assert_contains("'ws_flow_template_bin'", $script, 'the delete goes through the panel action');
	pg_assert_contains("'template_save'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php'), 'the config says whether templates may be saved');
}

// Repeat N times: a For each box in count mode reads and offers its count,
// never its list, takes a number value for it, without a fallback, and
// says how many times it repeats.
function test_workspace_flows_canvas_for_each_count()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));

	pg_assert_true((bool) preg_match('/\n    var KINDS = \{\n.*?\n    \};\n/s', $source, $kinds), 'KINDS is in the script');
	pg_assert_true((bool) preg_match('/\n    var VALUE_FIELDS = \{\n.*?\n    \};\n/s', $source, $fields), 'VALUE_FIELDS is in the script');

	$result = ws_flows_canvas_test_node(
		array('kindOf', 'fieldTexts', 'openFields', 'fieldTakes', 'fieldFallback'),
		$kinds[0] . $fields[0] . <<<'JS'
var count = { id: 'repeat', kind: 'for_each', config: { list: '{{node.hook.body}}', path: '', fields: [], mode: 'count', count: '{{node.get.cell_9}}' } };
var list = { id: 'each', kind: 'for_each', config: { list: '', path: '', fields: [], mode: 'list', count: '' } };
var empty = { id: 'empty', kind: 'for_each', config: { list: '', path: '', fields: [], mode: 'count', count: '' } };
console.log(JSON.stringify({
    texts: fieldTexts(count).map(function (item) { return item.key + '=' + item.text; }),
    listOpen: openFields(list).map(function (item) { return item.key; }),
    countOpen: openFields(empty).map(function (item) { return item.key; }),
    filled: openFields(count).length,
    takes: [fieldTakes(count, 'count', { node: { kind: 'row_get' }, value: { key: 'cell_9', type: 'number' } }), fieldTakes(count, 'count', { node: { kind: 'row_get' }, value: { key: 'cell_3', type: 'text' } })],
    fallback: fieldFallback(count, 'count')
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('count={{node.get.cell_9}}'), $result['texts'], 'the list it no longer reads is not threaded');
	pg_assert_same(array('list'), $result['listOpen']);
	pg_assert_same(array('count'), $result['countOpen']);
	pg_assert_same(0, $result['filled'], 'its one value taken, the field closes');
	pg_assert_same(array(true, false), $result['takes'], 'a count takes a number');
	pg_assert_false($result['fallback']);

	$fields = ws_flows_canvas_test_script_function($source, 'loopFields');

	pg_assert_contains("t('fl_loop_mode_count')", $fields);
	pg_assert_contains("config.fields = [];", $fields, 'a count gives no fields');
	pg_assert_contains("t('fl_loop_count_help')", $fields);
	pg_assert_contains("t('fl_loop_count_meta'", $source, 'the box says how many times');
}

// For each / End for each on the canvas (data-passing D9): the canvas finds
// a loop's body as ws_flow_loops() does; a box outside the loop is offered
// neither the body's values nor the item; a For each box's list takes only a
// list (a webhook's answer, an End box's list), the End box's gathered value
// only a body box's, each field one value; a For each box never leaves on
// always; the frame goes around the loop's boxes.
function test_workspace_flows_canvas_for_each_loop()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));

	pg_assert_true((bool) preg_match('/\n    var KINDS = \{\n.*?\n    \};\n/s', $source, $kinds), 'KINDS is in the script');
	pg_assert_true((bool) preg_match('/\n    var VALUE_FIELDS = \{\n.*?\n    \};\n/s', $source, $fields), 'VALUE_FIELDS is in the script');
	pg_assert_contains("loopFields(box, node);", $source, 'a For each box has its form');
	pg_assert_contains("loopEndFields(box, node);", $source, 'an End for each box has its form');
	pg_assert_contains("drawLoops();", $source, 'the loops are drawn with the arrows');

	$graph = array(
		'nodes' => array(
			array('id' => 'manual_1', 'kind' => 'manual', 'config' => array()),
			array('id' => 'webhook_1', 'kind' => 'webhook', 'config' => array()),
			array('id' => 'for_each_1', 'kind' => 'for_each', 'config' => array('list' => '', 'path' => '', 'fields' => array('sku'))),
			array('id' => 'post_1', 'kind' => 'post', 'config' => array()),
			array('id' => 'email_1', 'kind' => 'email', 'config' => array()),
			array('id' => 'for_each_end_1', 'kind' => 'for_each_end', 'config' => array('for_each' => 'for_each_1', 'collect' => '')),
			array('id' => 'notify_1', 'kind' => 'notify', 'config' => array()),
		),
		'edges' => array(
			array('from' => 'manual_1', 'to' => 'webhook_1', 'on' => 'next'),
			array('from' => 'webhook_1', 'to' => 'for_each_1', 'on' => 'done'),
			array('from' => 'for_each_1', 'to' => 'post_1', 'on' => 'each'),
			array('from' => 'post_1', 'to' => 'email_1', 'on' => 'done'),
			array('from' => 'email_1', 'to' => 'for_each_end_1', 'on' => 'done'),
			array('from' => 'for_each_end_1', 'to' => 'notify_1', 'on' => 'done'),
			array('from' => 'for_each_1', 'to' => 'notify_1', 'on' => 'failed'),
		),
	);
	$nodes = array();

	foreach ($graph['nodes'] as $index => $node) {
		$nodes[] = $node + array('label' => '', 'x' => 240 * $index, 'y' => 100);
	}

	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf',
			'valueGroups', 'valueSources', 'openFields', 'listValue', 'fieldTakes', 'bindTargets', 'arrowOutcomes', 'loopFrame'),
		$kinds[0] . $fields[0] . 'var BOX_W = 208; var BOX_H = 80; var LOOP_PAD = { side: 16, top: 28, bottom: 32 };' . "\n"
		. 'var FL = { outputs: ' . json_encode(array_map(function ($kind) { return $kind['outputs']; }, ws_flow_kinds())) . ', trigger_outputs: { kinds: {} }, steps: {} };' . "\n"
		. 'state = { graph: { nodes: ' . json_encode($nodes) . ', edges: ' . json_encode($graph['edges']) . ' } };' . "\n" . <<<'JS'
function keys(id) {
    return valueGroups(nodeById(id)).map(function (group) {
        return group.node.id + ':' + group.values.map(function (value) { return value.key; }).join(',');
    });
}
function targets(from, token) {
    return bindTargets(from, token).map(function (item) { return item.node.id + '.' + item.key; });
}
var loops = flowLoops();
var out = {
    loops: loops,
    inside: keys('email_1'),
    end: keys('for_each_end_1'),
    after: keys('notify_1'),
    list: targets('webhook_1', '{{node.webhook_1.body}}'),
    status: targets('webhook_1', '{{node.webhook_1.status}}'),
    collect: targets('post_1', '{{node.post_1.message_id}}'),
    outcomes: { start: arrowOutcomes(nodeById('for_each_1')), end: arrowOutcomes(nodeById('for_each_end_1')) },
    frame: loopFrame(loops.for_each_1, 'for_each_1')
};
nodeById('for_each_end_1').config.collect = '{{node.post_1.message_id}}';
out.full = openFields(nodeById('for_each_end_1')).length;
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	$server = ws_flow_loops($graph);

	pg_assert_same(array_keys($server), array_keys($result['loops']), 'the same loops as the server');
	pg_assert_same($server['for_each_1']['end'], $result['loops']['for_each_1']['end'], 'the same End box');
	pg_assert_same($server['for_each_1']['each'], $result['loops']['for_each_1']['each'], 'the same each arrows');
	pg_assert_same($server['for_each_1']['body'], $result['loops']['for_each_1']['body'], 'the same body');
	pg_assert_same(array('post_1', 'email_1'), $result['loops']['for_each_1']['body'], 'the body: between For each and its End');

	pg_assert_contains('for_each_1:text,outcome,status,count,index,item,sku', implode(' ', $result['inside']), 'inside, the item and its fields');
	pg_assert_contains('post_1:', implode(' ', $result['inside']), 'inside, the boxes before in the body');
	pg_assert_contains('for_each_1:text,outcome,status,count', implode(' ', $result['end']), 'the End box: no item');
	pg_assert_contains('post_1:', implode(' ', $result['end']), 'the End box reads the body');
	pg_assert_false(strpos(implode(' ', $result['after']), 'post_1:') !== false, 'after the loop, no body box');
	pg_assert_contains('for_each_end_1:text,outcome,status,count,done,failed,list', implode(' ', $result['after']), 'after the loop, the End box\'s outputs');

	pg_assert_true(in_array('for_each_1.list', $result['list'], true), 'a webhook\'s answer goes into the list');
	pg_assert_false(in_array('for_each_1.list', $result['status'], true), 'a status is no list');
	pg_assert_same(array('for_each_end_1.collect'), array_values(array_filter($result['collect'], function ($target) { return strpos($target, 'for_each') === 0; })), 'a body value is gathered');
	pg_assert_same(0, $result['full'], 'a gathered value is one value');

	pg_assert_same(array('each', 'failed'), $result['outcomes']['start'], 'a For each box never leaves on always');
	pg_assert_same(array('done', 'always'), $result['outcomes']['end'], 'an End box leaves as any box');
	pg_assert_same(array('x' => 480 - 16, 'y' => 100 - 28, 'width' => (240 * 5 + 208 + 16) - (240 * 2 - 16), 'height' => 80 + 28 + 32), array('x' => $result['frame']['x'], 'y' => $result['frame']['y'], 'width' => $result['frame']['width'], 'height' => $result['frame']['height']), 'the frame around For each, the body and the End box');
}

// The body of one function of the flow canvas script, for source checks.
function ws_flows_canvas_test_function($name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));

	return preg_match('/\n    function ' . preg_quote($name, '/') . '\(.*?\n    \}\n/s', $source, $match) ? $match[0] : '';
}

// A value box writes no step of its own, so a run shown gives it no state
// (it used to say "not reached" even after the run ended) and lists it
// after the steps, under its own heading.
function test_workspace_flows_canvas_run_skips_value_boxes()
{
	$paint = ws_flows_canvas_test_function('paintRun');
	$badge = ws_flows_canvas_test_function('stepBadge');
	$list = ws_flows_canvas_test_function('stepList');
	$order = ws_flows_canvas_test_function('runOrder');

	pg_assert_contains('if (!state.run || kindOf(node).pure) {', $paint, 'a value box on the canvas takes no run badge');
	pg_assert_contains("if (kindOf(node).pure) {", $badge, 'a value box in words gets a neutral mark');
	pg_assert_contains("t('fl_group_values')", $badge, 'the neutral mark names the values group');
	pg_assert_contains('runOrder().forEach', $list, 'the side list puts the steps first');
	pg_assert_contains("t('fl_group_values')", $list, 'the value boxes come under their own heading');
	pg_assert_contains('if (!pure) {', $list, 'a value box row carries no state');
	pg_assert_contains('.concat(nodes.filter(function (node) { return kindOf(node).pure; }))', $order, 'value boxes go after the steps');
	pg_assert_contains("(state.run ? runOrder() : orderedNodes())", ws_flows_canvas_test_function('drawOutline'), 'the run outline puts the steps first');
	pg_assert_contains('stepBadge(node, step)', ws_flows_canvas_test_function('outlineRun'), 'the run outline marks a value box neutrally');
}

// Typing in a big flow: each key updates the box's face and name only;
// the data threads, the outline's reads and the undo step wait until the
// typing pauses (settle()), once. Each key used to redraw every thread and
// write the whole graph as JSON.
function test_workspace_flows_canvas_typing_settles_once()
{
	$refresh = ws_flows_canvas_test_function('refreshNode');
	$changed = ws_flows_canvas_test_function('changed');
	$settle = ws_flows_canvas_test_function('settle');

	pg_assert_true($refresh !== '' && $changed !== '' && $settle !== '', 'the functions are in the script');
	pg_assert_true(strpos($refresh, 'drawData()') === false && strpos($refresh, 'dataThreads()') === false, 'a key draws no thread');
	pg_assert_contains('state.settleThreads = true;', $refresh, 'the threads wait for the pause');
	pg_assert_contains('state.settleTimer = window.setTimeout(settle, SETTLE_DELAY);', $changed, 'a folding change waits for the pause');
	pg_assert_true(substr_count($changed, 'JSON.stringify(state.graph)') === 1, 'only a step of its own is written at once');
	pg_assert_contains('drawData();', $settle, 'the threads are drawn at the pause');
	pg_assert_contains('drawReads(dataThreads());', $settle, 'the reads are drawn at the pause');
	pg_assert_contains('historyRecord(state.history, JSON.stringify(state.graph), true, Date.now());', $settle, 'one undo step per pause');
	pg_assert_true((bool) preg_match('/var SETTLE_DELAY = (\d+);/', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'), $delay) && $delay[1] >= 150 && $delay[1] <= 300, 'the pause is 150-300 ms');

	foreach (array('undo', 'show', 'showRun') as $name) {
		pg_assert_contains('settle();', ws_flows_canvas_test_function($name), $name . '() settles what waits first');
	}

	pg_assert_contains('state.settleHistory', ws_flows_canvas_test_function('undoable'), 'a waiting change can be undone');
}

// The outline draws the form of the open (selected) box only: a flow of 97
// boxes drew 686 controls at once.
function test_workspace_flows_canvas_outline_draws_the_open_form_only()
{
	$outline = ws_flows_canvas_test_function('drawOutline');
	$select = ws_flows_canvas_test_function('select');

	pg_assert_contains('} else if (node.id === open) {', $outline, 'only the open box gets its form');
	pg_assert_true(substr_count($outline, 'nodeForm(node)') === 1, 'no other form is drawn');
	pg_assert_contains("label.setAttribute('aria-expanded'", $outline, 'the heading says whether the box is open');
	pg_assert_contains('drawOutline();', $select, 'selecting another box opens its form');
}

// A List view entry of a box with a problem is outlined red as its canvas
// card is: the entries are drawn after drawCanvas() marked the problems, so
// the outline marks its own once its list is in place.
function test_workspace_flows_canvas_outline_marks_problem_boxes()
{
	$outline = ws_flows_canvas_test_function('drawOutline');
	$appended = strpos($outline, 'ui.outlineBox.appendChild(list);');
	$marked = strrpos($outline, 'markProblems();');

	pg_assert_true($appended !== false, 'the outline appends its list');
	pg_assert_true(($marked !== false) && ($marked > $appended), 'the outline marks the problem boxes after its list is in place');
}

// The run notice's address (workspace_flows.php?flow=…&run=…) opens the
// flow with that run shown.
function test_workspace_flows_canvas_address_opens_a_run()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));

	pg_assert_contains('[?&]run=([0-9]+)', ws_flows_canvas_test_script_function($source, 'addressOptions'));
	pg_assert_contains('addressOptions(window.location.search)', ws_flows_canvas_test_script_function($source, 'start'));
	pg_assert_contains('openLastRun({ id: askedRun, flow_id: asked })', ws_flows_canvas_test_script_function($source, 'mount'));
}

// A live flow's right panel with nothing chosen says changes stay in the
// draft; the cancel dialog's way out reads Keep running, not a second Cancel.
function test_workspace_flows_canvas_live_hint_and_cancel_dialog()
{
	pg_assert_contains("state.edit ? flowHelp() : t('fl_read_only')", ws_flows_canvas_test_function('sideFlow'));
	pg_assert_contains("(flow.status === 'live') && (flow.version > 0)) ? t('fl_flow_help_live')", ws_flows_canvas_test_function('flowHelp'));
	pg_assert_contains("t('fl_run_keep')", ws_flows_canvas_test_function('askCancel'));
	pg_assert_contains('askCancel()', ws_flows_canvas_test_function('cancelRun'));
	pg_assert_contains('askCancel()', ws_flows_canvas_test_function('stopLastRun'));
	pg_assert_contains("'fl_flow_help_live'", ws_flows_canvas_test_strings_source());
	pg_assert_contains("'fl_run_keep'", ws_flows_canvas_test_strings_source());
}

// A title with values reads as the value picker names them; a value no box
// gives leaves the box's kind name; the settings keep the title as written.
function test_workspace_flows_canvas_titles_name_their_values()
{
	pg_assert_contains('textInput(rawTitle(node)', ws_flows_canvas_test_function('nodeForm'));

	$out = ws_flows_canvas_test_node(array('rawTitle', 'titleOf', 'namedTitle', 'stepOf'), <<<'JS'
var VALUE_TOKEN = /\{\{(?:node\.([a-z][a-z0-9_]{0,31})\.([a-z_][a-z0-9_]{0,31})|trigger\.([a-z_][a-z0-9_]{0,31}))\}\}/g;
var KINDS = { manual: { name: 'Started by hand', into: false }, task: { name: 'Task', into: true }, approval: { name: 'Approval', into: true }, constants: { name: 'Constants', into: false, pure: true } };
function kindOf(node) { return KINDS[node.kind]; }
state.graph = { nodes: [
    { id: 'start', kind: 'manual', label: '', config: {} },
    { id: 'd30', kind: 'constants', label: 'Counter', config: {} },
    { id: 't1', kind: 'task', label: '', config: { title: 'Finish (counter {{node.d30.value}}) for {{trigger.name}}' } },
    { id: 't2', kind: 'approval', label: '', config: { title: 'Stock {{node.gone.qty}}' } },
    { id: 't3', kind: 'task', label: '', config: { title: 'After {{node.t1.task_id}}' } },
    { id: 't4', kind: 'task', label: '', config: { title: 'Plain' } }
] };
function nodeById(id) { return state.graph.nodes.filter(function (node) { return node.id === id; })[0] || null; }
function boxValues(node) {
    var keys = { start: [['trigger.', 'name', 'Name']], d30: [['node.d30.', 'value', 'value']], t1: [['node.t1.', 'task_id', 'Task']] }[node.id] || [];
    return keys.map(function (key) { return { token: '{{' + key[0] + key[1] + '}}', key: key[1], label: key[2] }; });
}
var drawn = state.graph.nodes.map(function (node) { return [titleOf(node), rawTitle(node)]; });
state.run = { steps: [{ node_id: 't1', title: 'Finish (counter 3) for Ali' }, { node_id: 't3', title: null }, { node_id: 't4', title: null }] };
drawn.push(state.graph.nodes.map(titleOf));
console.log(JSON.stringify(drawn));
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Finish (counter [Counter › value]) for [Started by hand › Name]', 'Finish (counter {{node.d30.value}}) for {{trigger.name}}'), $out[2]);
	pg_assert_same('Approval', $out[3][0], 'a value no box gives: the kind name');
	pg_assert_same('After [Task › Task]', $out[4][0], 'a box whose title holds values is named by its kind');
	pg_assert_same('Plain', $out[5][0]);

	// In a run the box is named by the task it opened; one that opened none
	// the reader sees keeps the name of the canvas.
	pg_assert_same('Finish (counter 3) for Ali', $out[6][2], 'the filled title');
	pg_assert_same('After [Task › Task]', $out[6][4], 'no title given');
	pg_assert_same('Plain', $out[6][5]);
}

// A typed number is read by the site's separators (siteNumber()), never by
// turning the first comma into a dot: Turkish 1,500 (1.5) was kept as 1.500,
// which the server reads as fifteen hundred, and 1.250,5 as 1.250.5.
function test_workspace_flows_canvas_typed_numbers_read_the_site_way()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');

	pg_assert_same(0, preg_match_all("/replace\\(\\s*(',' *, *'\\.'|\\/,\\/)/", $source), 'no comma made a dot');

	foreach (array('conditionValue', 'cellKept') as $name) {
		pg_assert_true(strpos(ws_flows_canvas_test_script_function($source, $name), 'siteNumber(') !== false, $name . '() reads by siteNumber()');
	}
}

// A lone mark groups thousands only after a first group of one to three
// digits without a leading nought, as ws_calc_number() and
// ws_flow_typed_number() read it: 0.125 on a Turkish site was read as 125
// while the server ran the flow with 0.125.
function test_workspace_flows_canvas_site_number_leading_nought()
{
	$result = ws_flows_canvas_test_node(array('siteDecimal', 'siteNumber'), <<<'JS'
var FL = { decimal: ',' };
var out = {};
out.turkish = ['0.125', '1234.567', '012.345', '1.234', '1.234.567', '-0.125', '0,125', '1,500'].map(siteNumber);
FL.decimal = '.';
out.english = ['0,125', '1234,567', '1,234', '1,234,567', '0.125', '0,125,000'].map(siteNumber);
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('0.125', '1234.567', '012.345', '1234', '1234567', '-0.125', '0.125', '1.5'), $result['turkish'], 'Turkish: no thousands grouped after a leading nought or four digits');
	pg_assert_same(array('0.125', '1234.567', '1234', '1234567', '0.125', null), $result['english'], 'English: the same first-group test');
}

// Every start box shows the tell choice; every run is kept as no key, as
// the server keeps it (ws_flow_tell_normalize()).
function test_workspace_flows_canvas_start_box_tell_choice()
{
	pg_assert_contains("(KINDS[node.kind].group === 'start')) {\n            tellField(box, node);", ws_flows_canvas_test_function('nodeForm'));

	$tell = ws_flows_canvas_test_function('tellField');

	pg_assert_contains("['failures', t('fl_tell_failures')]", $tell);
	pg_assert_contains("node.config.tell || 'every'", $tell);
	pg_assert_contains('delete node.config.tell;', $tell);
	pg_assert_contains("field(t('fl_tell'), tell, t('fl_tell_help'))", $tell);

	foreach (array('fl_tell', 'fl_tell_every', 'fl_tell_failures', 'fl_tell_never', 'fl_tell_help') as $key) {
		pg_assert_contains("'" . $key . "'", ws_flows_canvas_test_strings_source());
	}
}

// The setup panel asks a message's words in a box of their own, as long as
// a post box keeps them, and offers the flow's home as the channel of a box
// that has none yet: a flow opened from a channel posts there.
function test_workspace_flows_canvas_template_text_and_home()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$strings = ws_flow_js_strings();

	pg_assert_contains("text: 'fl_tpl_set_text'", $script, 'the words have their label');
	pg_assert_true(isset($strings['fl_tpl_set_text']), 'the label is handed over');
	pg_assert_contains("} else if (type === 'text') {\n            control = el('textarea', 'pg-input pg-input-sm');", $script, 'a box for the words');
	pg_assert_contains('control.maxLength = 4000;', $script, 'as long as a post box keeps');
	pg_assert_contains('answers.channel = value || (state.flow && state.flow.channel_id) || 0;', $script, 'the home channel offered');
}

// The setup panel of a saved template asks the table of its row boxes with
// a picker of the tables the person reaches: only those whose rows they may
// change once a box adds or changes rows, every table read for a row start.
function test_workspace_flows_canvas_template_table_picker()
{
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$strings = ws_flow_js_strings();

	pg_assert_true(strpos($script, "table: 'fl_tpl_set_table'") !== false, 'the table setting has its label');
	pg_assert_true(strpos($script, "type === 'table'") !== false, 'the setup panel draws a table picker');
	pg_assert_true(isset($strings['fl_tpl_set_table']), 'the label is handed over');

	$result = ws_flows_canvas_test_node(
		array('stepLists', 'setupTables', 'asksAnswers'),
		<<<'JS'
var FL = { steps: { tables: [{ id: 4, name: 'Deals', edit: true, columns: [] }, { id: 5, name: 'Read only', edit: false, columns: [] }] } };
var graph = { nodes: [{ id: 'start', kind: 'row' }, { id: 'add', kind: 'row_add' }] };
var out = {
    start: setupTables({ graph: graph }, { type: 'table', targets: [['start', 'table_id']] }).map(function (table) { return table.id; }),
    write: setupTables({ graph: graph }, { type: 'table', targets: [['start', 'table_id'], ['add', 'table_id']] }).map(function (table) { return table.id; })
};
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(4, 5), $result['start'], 'a row start reads any table reached');
	pg_assert_same(array(4), $result['write'], 'a row written: only tables the person may change');
}

// A value's "When empty, write" fallback is kept in its token: the parser
// reads it, a thread keeps its from and to, and the token written back is
// the one the server reads (ws_step_value_token()).
function test_workspace_flows_canvas_value_token_fallback()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$constants = '';

	foreach (array('VALUE_TOKEN', 'FALLBACK_LENGTH', 'VALUE_FIELDS', 'THREAD_TONES') as $name) {
		pg_assert_true((bool) preg_match('/^( *)var ' . $name . ' = (?:[^\n]*;\n|\{\n.*?\n\1\};\n)/ms', $source, $found), 'workspace_flow.js has ' . $name);
		$constants .= $found[0];
	}

	$result = ws_flows_canvas_test_node(
		array('nodeById', 'kindOf', 'rawTitle', 'titleOf', 'namedTitle', 'nameOf', 'orderedNodes', 'stepLists', 'arrowMaps', 'boxesBefore', 'sureBefore', 'boxValues', 'taskFieldValues', 'flowLoops', 'loopOf', 'valueGroups', 'valueSources',
			'fieldTexts', 'dataThreads'),
		$constants . <<<'JS'
var KINDS = {
    manual: { name: 'Manual', into: false, out: ['next'] },
    condition: { name: 'Condition', into: true, out: ['yes', 'no'] },
    post: { name: 'Post', into: true, out: ['done', 'failed'] }
};
var FL = { outputs: { post: [{ key: 'message_id', type: 'number', label: 'Message' }], condition: [] }, trigger_outputs: { kinds: {}, events: {} }, steps: {} };
function box(id, kind, config, y) { return { id: id, kind: kind, label: '', config: config || {}, x: 0, y: y }; }
var odd = tokenWith('{{node.post_1.message_id}}', 'a}} | b \\ {c');
state = { graph: { nodes: [
    box('start', 'manual', {}, 0),
    box('condition_1', 'condition', { rule: { type: 'workday' } }, 1),
    box('post_1', 'post', { body: 'Hi' }, 2),
    box('post_2', 'post', { body: 'Id ' + odd + ' and {{node.post_1.message_id}}' }, 3)
], edges: [
    { from: 'start', to: 'condition_1', on: 'next' },
    { from: 'condition_1', to: 'post_1', on: 'yes' },
    { from: 'condition_1', to: 'post_2', on: 'no' },
    { from: 'post_1', to: 'post_2', on: 'done' }
] } };
VALUE_TOKEN.lastIndex = 0;
var match = VALUE_TOKEN.exec('x ' + odd + ' y');
console.log(JSON.stringify({
    odd: odd,
    whole: match[0] === odd,
    groups: [match[1], match[2], match[4]],
    bare: tokenBare(odd),
    fallback: tokenFallback(odd),
    none: tokenWith(odd, '  '),
    line: tokenWith('{{trigger.count}}', 'a\nb'),
    cut: Array.from(tokenFallback(tokenWith('{{node.a.b}}', new Array(151).join('ş')))).length,
    holds: [holdsToken('x ' + odd, '{{node.post_1.message_id}}'), holdsToken('{{node.post_1.message_idx}}', '{{node.post_1.message_id}}')],
    threads: dataThreads().map(function (thread) { return [thread.from, thread.to, thread.token, thread.fallback, thread.skipped ? 'skipped' : ''].join(' | '); })
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same('{{node.post_1.message_id|a\\}\\} \\| b \\\\ \\{c}}', $result['odd'], 'escaped as the server writes it');
	pg_assert_same(ws_step_value_token('post_1', 'message_id', 'a}} | b \\ {c'), $result['odd'], 'the same token as ws_step_value_token()');
	pg_assert_same(true, $result['whole'], 'the parser reads the whole token');
	pg_assert_same(array('post_1', 'message_id', 'a\\}\\} \\| b \\\\ \\{c'), $result['groups']);
	pg_assert_same('{{node.post_1.message_id}}', $result['bare']);
	pg_assert_same('a}} | b \\ {c', $result['fallback']);
	pg_assert_same('{{node.post_1.message_id}}', $result['none'], 'an empty fallback is none');
	pg_assert_same('{{trigger.count|a b}}', $result['line'], 'one line');
	pg_assert_same(100, $result['cut'], 'cut to its length');
	pg_assert_same(array(true, false), $result['holds']);
	pg_assert_same(array('post_1 | post_2 | {{node.post_1.message_id}} | a}} | b \\ {c | skipped'), $result['threads'], 'one thread, from and to kept, the first fallback');
}

// A box inside a For each loop is shown in the run view at the pass it is
// shown by (its last row): the loop's place, item and fields are read from
// the For each row's items at that pass, and a value of another body box
// from that box's row of the same pass. When the items are held back or
// cannot be read, the value is named as one that cannot be shown for this
// item, never empty, and its fallback is not put in its place. Before,
// these values read the For each row's outputs, which hold only count and
// items, so they showed as empty or as their fallback.
function test_workspace_flows_canvas_run_loop_values()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'stepOf', 'runValue'),
		<<<'JS'
function box(id, kind, config) { return { id: id, kind: kind, label: '', config: config || {}, x: 0, y: 0 }; }
function thread(field, fallback, to) { return { from: 'for_each_1', to: to || 'post_1', token: '{{node.for_each_1.' + field + '}}', fallback: fallback || '' }; }
var items = JSON.stringify([{ ad: 'Bir' }, { ad: '' }, { ad: 'Üç', n: true }]);
function run(passes, outputs) {
    var steps = [{ node_id: 'for_each_1', pass: 0, status: 'done', outcome: 'each', result: '', outputs: outputs }];
    passes.forEach(function (pass) {
        steps.push({ node_id: 'notify_1', pass: pass, status: 'done', outcome: 'done', result: '', outputs: { told: 'n' + pass } });
        steps.push({ node_id: 'post_1', pass: pass, status: 'done', outcome: 'done', result: '', outputs: {} });
    });
    return { id: 9, steps: steps };
}
state = { graph: { nodes: [
    box('for_each_1', 'for_each', { list: '{{node.c.l}}', path: '', fields: ['ad', 'n'] }),
    box('notify_1', 'notify', {}),
    box('post_1', 'post', {})
], edges: [] }, run: run([1, 2, 3], { count: 3, items: items }) };
var out = { last: [runValue(thread('index')), runValue(thread('ad', 'adsız')), runValue(thread('item')), runValue(thread('n')), runValue(thread('count'))] };
state.run = run([1, 2], { count: 3, items: items });
out.second = [runValue(thread('index')), runValue(thread('ad', 'adsız'))];
state.run.steps.push({ node_id: 'notify_1', pass: 3, status: 'done', outcome: 'done', result: '', outputs: { told: 'n3' } });
out.same = runValue({ from: 'notify_1', to: 'post_1', token: '{{node.notify_1.told}}', fallback: '' });
state.run = run([1, 2, 3], { count: 3 });
out.held = [runValue(thread('ad', 'adsız')), runValue(thread('index'))];
state.run = run([1, 2, 3], { count: 3, items: '[{"ad":"Bi' });
out.cut = runValue(thread('ad', 'adsız'));
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array('text' => '3'), array('text' => 'Üç'), array('text' => '{"ad":"Üç","n":true}'), array('text' => '1'), array('text' => '3')), $result['last']);
	pg_assert_same(array(array('text' => '2'), array('text' => 'adsız')), $result['second'], 'an empty field takes its fallback, as the run did');
	pg_assert_same(array('text' => 'n2'), $result['same'], 'a body box read at the pass shown');
	$unknown = array('text' => '', 'note' => 'fl_run_value_item', 'unknown' => true);
	pg_assert_same(array($unknown, array('text' => '3')), $result['held'], 'held items: not shown, no fallback; the place is the pass');
	pg_assert_same($unknown, $result['cut']);
}

// The list of a For each box and the value its End box gathers are read as
// they are: their chips offer no "When empty, write…" and say nothing of
// it. Before, a click opened it and the box then failed the graph check.
function test_workspace_flows_canvas_loop_fields_take_no_fallback()
{
	$result = ws_flows_canvas_test_node(
		array('fieldFallback', 'valueChip'),
		<<<'JS'
state = { edit: true };
FakeNode.prototype.style = {};
var names = { '{{node.c.l}}': { label: 'Constants › l', skipped: false } };
console.log(JSON.stringify({
    takes: [fieldFallback({ kind: 'for_each' }, 'list'), fieldFallback({ kind: 'for_each_end' }, 'collect'), fieldFallback({ kind: 'post' }, 'body'), fieldFallback({ kind: 'for_each' }, 'path')],
    bare: valueChip('{{node.c.l}}', names, true).title,
    tap: valueChip('{{node.c.l}}', names).title
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(false, false, true, true), $result['takes']);
	pg_assert_same('{{node.c.l}}', $result['bare']);
	pg_assert_same('{{node.c.l}} fl_values_empty_tap', $result['tap']);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_contains("bare && names[tokenBare(", ws_flows_canvas_test_script_function($source, 'valueInput'), 'a click asks for a fallback only where the field takes one');
}

// A data thread is only its token in the field's text: removing the thread
// (Delete on it, its menus, the chip's ×, the outline's Remove) takes every
// place that field reads the value, with or without a fallback, and keeps
// the rest of the text; the one space that set the value apart goes with
// it. A condition's compared value is emptied. Before, nothing removed a
// thread but the caret beside the chip in the side panel.
function test_workspace_flows_canvas_thread_is_removed_from_its_field()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	pg_assert_true((bool) preg_match('/^( *)var VALUE_TOKEN = [^\n]*;\n/m', $source, $found), 'workspace_flow.js has VALUE_TOKEN');

	$result = ws_flows_canvas_test_node(
		array('nodeById', 'tokenGap', 'withoutToken', 'unbindThread'),
		$found[0] . <<<'JS'
var a = '{{node.web_check_1.outcome}}';
state = { graph: { nodes: [
    { id: 'post_1', kind: 'post', config: { body: 'Result: {{node.web_check_1.outcome}} and {{node.web_check_1.outcome|none}}, code {{node.web_check_1.status_code}}' } },
    { id: 'condition_1', kind: 'condition', config: { rule: { type: 'value', ref: '{{node.web_check_1.outcome}}', op: 'eq', value: 'up' } } }
], edges: [] } };
console.log(JSON.stringify({
    texts: [
        withoutToken('Result: {{node.web_check_1.outcome}} done', a),
        withoutToken('{{node.web_check_1.outcome}} first', a),
        withoutToken('last {{node.web_check_1.outcome|x}}', a),
        withoutToken('line\n{{node.web_check_1.outcome}} next', a),
        withoutToken('({{node.web_check_1.outcome}})', a),
        withoutToken('{"a":"{{node.web_check_1.outcome}}","b":"{{node.web_check_1.code}}"}', a),
        withoutToken('{{node.web_check_1.outcome_x}} stays', a)
    ],
    body: unbindThread('post_1', 'body', a),
    rule: unbindThread('condition_1', 'rule', a),
    again: unbindThread('post_1', 'body', a),
    config: [nodeById('post_1').config.body, nodeById('condition_1').config.rule]
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(
		'Result: done',
		'first',
		'last',
		"line\nnext",
		'()',
		'{"a":"","b":"{{node.web_check_1.code}}"}',
		'{{node.web_check_1.outcome_x}} stays',
	), $result['texts'], 'the token goes, the text stays');
	pg_assert_same(array(true, true, false), array($result['body'], $result['rule'], $result['again']), 'removed once');
	pg_assert_same(array('Result: and, code {{node.web_check_1.status_code}}', array('type' => 'value', 'ref' => '', 'op' => 'eq', 'value' => 'up')), $result['config'], 'every place the field reads it, with or without a fallback');
}

// Deleting a box takes the values read from it out of every field that
// reads them (#4058): the rest of each text stays, the count of fields is
// told. The thread's hit path takes the pointer from the script (the
// stylesheet keeps .wsf-thread out of its way), and Delete removes a
// selected thread.
function test_workspace_flows_canvas_deleting_a_box_removes_its_values()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$constants = '';

	foreach (array('VALUE_TOKEN', 'VALUE_FIELDS') as $name) {
		pg_assert_true((bool) preg_match('/^( *)var ' . $name . ' = (?:[^\n]*;\n|\{\n.*?\n\1\};\n)/ms', $source, $found), 'workspace_flow.js has ' . $name);
		$constants .= $found[0];
	}

	$result = ws_flows_canvas_test_node(
		array('nodeById', 'fieldTexts', 'tokenGap', 'withoutToken', 'unbindThread', 'dropValuesOf'),
		$constants . <<<'JS'
state = { graph: { nodes: [
    { id: 'web_check_1', kind: 'web_check', config: {} },
    { id: 'post_1', kind: 'post', config: { body: 'Site {{node.web_check_1.outcome}} ({{node.web_check_1.status_code}}) {{node.web_check_2.outcome}}' } },
    { id: 'value_1', kind: 'value', config: { a: '{{node.web_check_1.outcome}}', b: 'x' } },
    { id: 'condition_1', kind: 'condition', config: { rule: { type: 'value', ref: '{{node.web_check_1.status_code}}' } } },
    { id: 'email_1', kind: 'email', config: { subject: 'Hi', body: '{{node.web_check_10.outcome}}' } }
], edges: [] } };
var count = dropValuesOf('web_check_1');
console.log(JSON.stringify({
    count: count,
    post: nodeById('post_1').config.body,
    value: nodeById('value_1').config.a,
    rule: nodeById('condition_1').config.rule.ref,
    email: nodeById('email_1').config.body
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(3, $result['count'], 'three fields lost a value');
	pg_assert_same('Site () {{node.web_check_2.outcome}}', $result['post']);
	pg_assert_same('', $result['value']);
	pg_assert_same('', $result['rule']);
	pg_assert_same('{{node.web_check_10.outcome}}', $result['email'], 'another box with a longer id keeps its value');

	$remove = ws_flows_canvas_test_script_function($source, 'removeSelected');
	pg_assert_contains('dropValuesOf(node.id)', $remove, 'deleting a box removes its values');
	pg_assert_contains("selected.type === 'thread'", $remove, 'Delete removes a selected thread');
	pg_assert_contains("pointerEvents = 'stroke'", ws_flows_canvas_test_script_function($source, 'threadHit'), 'the hit path takes the pointer from the script');
	pg_assert_true(strpos($source, 'state.gone') === false, 'no red thread from the place of a box deleted in this session');
}

// A chip's × takes the space that set the value apart, by the same rule as
// removing its thread (tokenGap(), #4236), and names the field it left;
// the outline's Remove falls back to the box's outline line when its
// settings are closed (#4235); an Undo by key from the canvas hands the
// focus back to the box or the canvas drawn again (#3981).
function test_workspace_flows_canvas_chip_remove_gap_and_focus()
{
	$result = ws_flows_canvas_test_node(
		array('tokenGap'),
		<<<'JS'
console.log(JSON.stringify([
    tokenGap('Bildirim ', ', tamam'),
    tokenGap('Bildirim ', ''),
    tokenGap('Bildirim ', ' x'),
    tokenGap('', ' first'),
    tokenGap('line\n', ' next'),
    tokenGap('a ', 'b'),
    tokenGap('(', ')')
]));
JS
	);

	if ($result !== null) {
		pg_assert_same(array(array(1, 0), array(1, 0), array(1, 0), array(0, 1), array(0, 1), array(0, 0), array(0, 0)), $result, 'the space before, after or none');
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));

	pg_assert_true((bool) preg_match('/wsf-chip-remove\'\)\) \{.*?tokenGap\(.*?threadName\(\{/s', $source), 'the chip × applies tokenGap() and announces like the thread');
	pg_assert_true(strpos($source, "state.refocus = 'title-' + id + ' outline-open-' + id;") !== false, 'the outline Remove falls back to the box line');
	pg_assert_true((bool) preg_match('/var onCanvas = [^\n]*viewport\.contains\(document\.activeElement\).*?\(box \|\| ui\.viewport\)\.focus\(/s', $source), 'undo by key gives the focus back on the canvas');
}

// The editor is mountable: PGWsFlow.mount(root, boot, options) draws it into
// any element and gives { destroy(), flush() }; start() is mount() with the
// flow, box and run the address names. The window listeners are added once
// and do nothing while no editor is mounted. A single-flow editor (a layer
// over a channel) reads no flow list, never changes the address or the
// page's back arrow, and its way back to the list calls onClose. destroy()
// saves what is on its way, stops the run's looks and the timers, frees
// the screen for an embedded drawing, and gives the page back its arrow.
function test_workspace_flows_canvas_editor_mounts_and_destroys()
{
	$result = ws_flows_canvas_test_node(
		array('addressOptions', 'start', 'mount', 'mountState', 'unmount', 'singleFlow', 'bindWindow', 'viewBack', 'backToList', 'setAddress', 'showNone', 'clearScreen'),
		<<<'JS'
var listeners = { window: {}, document: {} };
window.addEventListener = function (type, fn) { (listeners.window[type] = listeners.window[type] || []).push(fn); };
document.addEventListener = function (type, fn) { (listeners.document[type] = listeners.document[type] || []).push(fn); };
window.location = { search: '?flow=7&box=post_2&run=31', pathname: '/workspace_flows.php' };
var addressed = [], backs = [], opened = [], log = [], cleared = [];
window.history = { replaceState: function (a, b, url) { addressed.push(url); } };
window.matchMedia = function () { return { matches: false }; };
window.clearTimeout = function (id) { if (id) { cleared.push(id); } };
K.viewBack = function (label) { backs.push(label || null); };
K.cfg = { flows: { ready: true, build: true } };
K.t = t;
window.PGWsKit = K;
var CFG = {}, FL = {}, BOOT = {}, windowBound = false;
var flushes = 0, leaves = 0, polls = 0, destroyed = 0;
var canvas = { destroy: function () { destroyed++; } };
function layout(root) {
    ui.root = root;
    ['bar', 'flows', 'app', 'side', 'boxes', 'palette', 'scheduled', 'gallery', 'problemBox', 'sketchBox', 'stage', 'empty', 'outlineBox', 'viewport'].forEach(function (key) { ui[key] = el('div'); });
    root.appendChild(ui.bar);
}
function bindCanvas() { log.push('bindCanvas'); }
function threadsShown() { return true; }
function mapChosen() { return ''; }
function open(id) { opened.push(id); state.flow = { id: id, access: 'edit' }; return Promise.resolve(true); }
function nodeById(id) { return { id: id }; }
function select(selected) { log.push('select ' + selected.id); }
function openLastRun(run) { log.push('run ' + run.id); state.run = { id: run.id }; return Promise.resolve(); }
function drawList() { log.push('list'); }
function drawFlows() {}
function showGallery(into) { log.push('gallery ' + into); }
var drops = 0;
function dropUntouched() { drops++; }
function closeSetup() {}
function endRun() {}
function graphOf() { return { nodes: [], edges: [] }; }
function drawEdges() {}
function newFlowButton() {}
function listing(on) { state.listing = on; }
function refocus() {}
function stopPoll() { polls++; }
function settle() {}
function flush() { flushes++; return Promise.resolve(); }
function saveOnLeave() { leaves++; }
function save() {}
function drafting() { return !!(state.flow && (state.flow.access === 'edit')); }
function undoable() { return false; }
function typing() { return false; }
function runOpen() { return false; }
function schedulePoll() {}
function counts() { var out = {}; ['document', 'window'].sort().forEach(function (on) { Object.keys(listeners[on]).forEach(function (type) { out[on + ' ' + type] = listeners[on][type].length; }); }); var sorted = {}; Object.keys(out).sort().forEach(function (key) { sorted[key] = out[key]; }); return sorted; }
function unload() { var asked = false; listeners.window.beforeunload.forEach(function (fn) { fn({ preventDefault: function () { asked = true; } }); }); return asked; }
state = { embed: null, mounted: null, screen: false, poll: { timer: 0, delay: 0, busy: 0, note: null }, saveTimer: 4, settleTimer: 5, arriving: 6 };
(async function () {
    var out = {};
    var root = new FakeNode('div');
    var ended = 0;

    out.noKit = (function () { window.PGWsKit = null; var none = mount(root, {}, {}); window.PGWsKit = K; return none; })();
    out.address = addressOptions('?run=3&flow=12&box=email_4');
    out.noAddress = addressOptions('');
    out.quickAddress = [addressOptions('?quick=1').quick, addressOptions('?quick=thank_then_review&x=1').quick, addressOptions('?quick=A<b').quick];
    state.embed = { destroy: function () { ended++; state.embed = null; } };
    answers.push(function () { return Promise.resolve({ flows: [{ id: 7 }], scheduled: null }); });
    var full = start(root, { people: [] });
    await settle(); await settle(); await settle();
    out.full = { calls: calls.slice(), opened: opened.slice(), log: log.slice(), screen: state.screen, embedEnded: ended, api: Object.keys(full).sort() };
    state.dirty = true;
    out.full.asks = unload();
    listeners.window.pagehide[0]();
    out.full.leaves = leaves;

    calls = []; opened = []; log = []; backs = []; addressed = []; cleared = [];
    var done = full.destroy();
    out.destroyed = { promise: !!(done && done.then), drops: drops, flushes: flushes, polls: polls, canvas: destroyed, cleared: cleared.sort(), root: root.children.length, screen: state.screen, mounted: state.mounted, backs: backs.slice() };
    out.after = { asks: unload() };
    listeners.window.pagehide[0]();
    listeners.window.blur[0]();
    out.after.leaves = leaves;
    out.after.again = full.destroy() !== undefined;

    var closes = 0;
    state.dirty = false;
    backs = [];
    var one = mount(root, {}, { flow: 9, box: 'task_1', single: true, onClose: function () { closes++; } });
    await settle(); await settle();
    out.single = { home: state.mounted.home, calls: calls.slice(), opened: opened.slice(), log: log.slice(), backs: backs.slice(), addressed: addressed.slice() };
    backToList();
    viewBack('fl_tpl_back', function () {}, 'tpl-back');
    showNone();
    out.single.afterNone = { closes: closes, backs: backs.slice(), addressed: addressed.slice(), listing: !!state.listing, bar: textOf(ui.bar) };
    state.saveError = 'x';
    out.single.flushed = await one.flush();
    state.saveError = '';
    out.single.clean = await one.flush();
    out.listeners = counts();

    log = [];
    var two = mount(root, {}, { single: true, home: '6' });
    out.replaced = { drops: drops, home: state.mounted.home, flushes: flushes, log: log.slice() };
    two.destroy();
    out.replaced.dropsAfter = drops;
    log = [];
    FL.build = false;
    K.cfg = { flows: { ready: true, build: false } };
    mount(root, {}, { single: true, onClose: function () { closes++; } });
    out.noBuild = { closes: closes };
    console.log(JSON.stringify(out));
})();
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_true(is_array($result), 'the script printed its result');

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(null, $result['noKit'], 'nothing is mounted without the Workspace kit');
	pg_assert_same(array('flow' => 12, 'box' => 'email_4', 'run' => 3, 'quick' => ''), $result['address'], 'the address names a flow, a box and a run');
	pg_assert_same(array('flow' => 0, 'box' => '', 'run' => 0, 'quick' => ''), $result['noAddress'], 'an empty address names none');
	pg_assert_same(array('1', 'thank_then_review', ''), $result['quickAddress'], 'the quick setup and a recipe by the address; anything else names none');
	pg_assert_same(array('ws_flow_list'), $result['full']['calls'], 'the Flows screen reads its list');
	pg_assert_same(array(7), $result['full']['opened'], 'start() opens the flow the address names');
	pg_assert_same(array('bindCanvas', 'list', 'run 31', 'select post_2'), $result['full']['log'], 'then its run, and its box in the run shown');
	pg_assert_true($result['full']['screen'], 'the screen is taken');
	pg_assert_same(1, $result['full']['embedEnded'], 'an embedded drawing ends first');
	pg_assert_same(array('destroy', 'flush'), $result['full']['api'], 'mount() gives destroy() and flush()');
	pg_assert_true($result['full']['asks'], 'leaving the page with changes asks while mounted');
	pg_assert_same(2, $result['full']['leaves'], 'beforeunload and pagehide save while mounted');

	pg_assert_true($result['destroyed']['promise'], 'destroy() gives the save on its way');
	pg_assert_same(0, $result['destroyed']['drops'], 'the Flows screen\'s editor keeps a blank flow on destroy (its list holds it)');
	pg_assert_same(1, $result['destroyed']['flushes'], 'destroy() saves what is unsaved');
	pg_assert_same(1, $result['destroyed']['polls'], 'destroy() stops the run\'s looks');
	pg_assert_same(1, $result['destroyed']['canvas'], 'the canvas lets its listeners go');
	pg_assert_same(array(4, 5, 6), $result['destroyed']['cleared'], 'the save, settle and setup timers are stopped');
	pg_assert_same(0, $result['destroyed']['root'], 'the root is emptied');
	pg_assert_false($result['destroyed']['screen'], 'the screen is free for an embedded drawing');
	pg_assert_same(null, $result['destroyed']['mounted'], 'no editor is mounted');
	pg_assert_same(array(null), $result['destroyed']['backs'], 'the page\'s back arrow is taken away');
	pg_assert_false($result['after']['asks'], 'the window listeners do nothing once destroyed');
	pg_assert_same(2, $result['after']['leaves'], 'pagehide and blur do nothing once destroyed');
	pg_assert_true($result['after']['again'], 'a second destroy() is harmless');

	pg_assert_same(array(), $result['single']['calls'], 'a single-flow editor reads no flow list');
	pg_assert_same(array(9), $result['single']['opened'], 'it opens the flow it is given');
	pg_assert_same(array('bindCanvas', 'select task_1'), $result['single']['log'], 'and its box');
	pg_assert_same(array(), $result['single']['backs'], 'it leaves the page\'s back arrow alone');
	pg_assert_same(array(), $result['single']['addressed'], 'and the address');
	pg_assert_same(1, $result['single']['afterNone']['closes'], 'its way back to the list calls onClose');
	pg_assert_same(array(), $result['single']['afterNone']['backs'], 'no back arrow, no list');
	pg_assert_same(array(), $result['single']['afterNone']['addressed'], 'the address stays');
	pg_assert_false($result['single']['afterNone']['listing'], 'the list is not shown');
	pg_assert_contains('fl_tpl_back', $result['single']['afterNone']['bar'], 'a way back inside the editor goes into its bar');
	pg_assert_false($result['single']['flushed'], 'flush() says when changes stay unsaved');
	pg_assert_true($result['single']['clean'], 'and when all is saved');
	pg_assert_same(array('document keydown' => 1, 'document visibilitychange' => 1, 'window beforeunload' => 1, 'window blur' => 1, 'window pagehide' => 1), $result['listeners'], 'the window listeners are added once');

	pg_assert_same(4, $result['replaced']['flushes'], 'mounting again destroys the editor mounted');
	pg_assert_same(0, $result['replaced']['drops'], 'a single editor opened on a flow keeps it when destroyed');
	pg_assert_same(1, $result['replaced']['dropsAfter'], 'one opened for a new flow drops its blank flow when destroyed');
	pg_assert_same(0, $result['single']['home'], 'no home unless one is given');
	pg_assert_same(6, $result['replaced']['home'], 'as a number');
	pg_assert_same(array('bindCanvas', 'gallery null'), $result['replaced']['log'], 'a single editor with no flow starts at the ways to start one');
	pg_assert_same(2, $result['noBuild']['closes'], 'and closes for somebody who cannot build');
}

// The whole editor's config on any Workspace page (the layer over a channel):
// panel action ws_flow_editor_config, a row of the Workspace family (the
// member gate the Flows screen has), answered with the flows part of the
// screen's own config and the canvas texts, nothing narrower or wider.
function test_workspace_flows_canvas_editor_config_action()
{
	$actions = pg_panel_actions();

	pg_assert_true(isset($actions['ws_flow_editor_config']), 'ws_flow_editor_config listed');

	if (isset($actions['ws_flow_editor_config'])) {
		pg_assert_same('pg_panel_ws', $actions['ws_flow_editor_config']['handler'], 'the Workspace handler');
		pg_assert_same('exempt', pg_panel_gate('ws_flow_editor_config'), 'the Workspace gate');
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$case = strpos($source, "case 'ws_flow_editor_config':");

	pg_assert_true($case !== false, 'a case answers it');
	pg_assert_contains('ws_flow_editor_config($viewer)', (string) substr($source, (int) $case, 300), 'with the viewer the member gate let in');

	pg_assert_true(function_exists('ws_flow_editor_config'), 'ws_flow_editor_config() exists');

	$flows = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
	$start = strpos($flows, 'function ws_flow_editor_config(');
	$body = ($start !== false) ? substr($flows, $start, strpos($flows, "\n}\n", $start) - $start) : '';

	pg_assert_contains("ws_flow_js_config(\$viewer, 'flows')", $body, 'the Flows screen\'s config, its rights and builder kinds');
	pg_assert_contains('ws_flow_js_strings()', $body, 'and its texts');
}

// The layer over a channel (flowLayer() in workspace.js): the whole editor
// mounted with single, named by the flow it shows, the page beneath inert
// and its Ctrl+K idle, Escape only once the editor lets it go, Close saving
// first and asking as leaving the page does, full screen in the stylesheet.
function test_workspace_flows_canvas_layer_wiring()
{
	$kit = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$layer = ws_flows_canvas_test_script_function($kit, 'flowLayer');
	$close = ws_flows_canvas_test_script_function($kit, 'flowLayerClose');
	$end = ws_flows_canvas_test_script_function($kit, 'flowLayerEnd');

	pg_assert_true($layer !== '' && $close !== '' && $end !== '', 'flowLayer(), flowLayerClose() and flowLayerEnd() are there');
	pg_assert_contains("api('ws_flow_editor_config'", ws_flows_canvas_test_script_function($kit, 'flowEditorConfig'), 'the editor\'s config, once a page');
	pg_assert_contains('window.PGWsFlow.mount(open.body', $layer, 'the editor mounted in the layer');
	pg_assert_contains('single: true', $layer, 'one flow, no list, no address');
	pg_assert_contains('onShow: function (flow)', $layer, 'the bar named by the flow shown');
	pg_assert_contains("t('fl_layer_screen')", $layer, 'the way to the Flows screen');
	pg_assert_contains('flowScreenAddress(flowId, options)', $layer, 'with its box or run');
	pg_assert_contains('node.inert = true', $layer, 'the page beneath inert');
	pg_assert_contains("(node.tagName !== 'DIALOG')", $layer, 'not the dialogs over the editor');
	pg_assert_contains('event.defaultPrevented', $layer, 'Escape is the editor\'s first');
	pg_assert_contains("document.querySelector('dialog[open]')", $layer, 'a dialog keeps Escape');
	pg_assert_contains('open.instance.flush()', $close, 'Close saves first');
	pg_assert_contains("ask(t('fl_leave_ask'), t('fl_leave'), true)", $close, 'and asks when changes stay unsaved');
	pg_assert_contains('open.instance.destroy()', $end, 'the editor destroyed');
	pg_assert_contains('open.opener.focus(', $end, 'the focus back on the opener');
	pg_assert_contains('flowLayer: flowLayer', ws_flows_canvas_test_script_function($kit, 'shareKit'), 'lent to the screens');
	pg_assert_contains("if (flowLayerOpen) {\n                    event.preventDefault();", $kit, 'Ctrl+K idle while the layer is open');
	pg_assert_contains('flowScripts()', $kit, 'the draft card and the layer load the canvas scripts once');

	$flow = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	pg_assert_contains('state.mounted.onShow({ id: flow.id, name: flow.name })', ws_flows_canvas_test_script_function($flow, 'shownFlow'), 'the editor tells the flow it shows');
	pg_assert_contains('shownFlow(flow);', ws_flows_canvas_test_script_function($flow, 'show'), 'as each flow is shown');

	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_true((bool) preg_match('/\.ws-flow-layer \{[^}]*position: fixed;[^}]*inset: 0;/', $css), 'full screen on every width');
	pg_assert_contains("'fl_layer_screen'", ws_flows_canvas_test_strings_source(), 'its text handed over');
}

/**
 * The ways in to a flow from a Workspace page open the layer, not the Flows
 * screen: the draft card's box link, the run card's Open the run, a
 * scheduled action's Edit and the flows made by Duplicate or from a draft;
 * on the Flows screen itself they still go by the address.
 */
function test_workspace_flows_canvas_layer_ways_in()
{
	$kit = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$go = ws_flows_canvas_test_script_function($kit, 'flowGo');
	$link = ws_flows_canvas_test_script_function($kit, 'flowLinkOpens');
	$opened = ws_flows_canvas_test_script_function($kit, 'flowOpened');
	$edit = ws_flows_canvas_test_script_function($kit, 'scheduledEdit');

	pg_assert_true($go !== '' && $link !== '', 'flowGo() and flowLinkOpens() are there');
	pg_assert_contains("if (CFG.mode === 'flows') {\n            window.location.href = flowScreenAddress(flowId, options);", $go, 'the Flows screen keeps its own editor');
	pg_assert_contains('flowLayer(flowId, options);', $go, 'elsewhere the layer');
	pg_assert_contains('event.preventDefault();', $link, 'a plain click opens the layer');
	pg_assert_contains('event.ctrlKey || event.metaKey', $link, 'a new tab follows the address');
	pg_assert_contains('flowGo(result.flow_id)', $opened, 'a made flow opens in the layer');
	pg_assert_contains('flowGo(result.flow_id, { opener: trigger });', $edit, 'an Edit converted opens in the layer');
	pg_assert_contains("flowGo(run.flow_id, (run.status === 'failed') && card.box ? { run: run.id, box: card.box } : { run: run.id });", $kit, 'Open the run in the layer, a failed one on the box it failed at');
	pg_assert_contains('flowGo(item.flow.id, { opener: edit });', $kit, 'Edit of a converted action in the layer');
	pg_assert_contains('flowLinkOpens(link, view.flow_id, { box: node.id });', $kit, 'a draft card\'s box in the layer');
	pg_assert_contains('flowLinkOpens(flow, change.flow_id);', $kit, 'an applied draft\'s flow in the layer');

	foreach (['flowOpened', 'scheduledEdit'] as $name) {
		pg_assert_true(strpos(ws_flows_canvas_test_script_function($kit, $name), 'window.location.href') === false, $name . '() leaves the page no more');
	}
}

/**
 * Add › New flow in a channel's composer: staff who build flows, outside a
 * thread, in a public or private channel; the layer opens with no flow and
 * this channel as the home, the ways to start one first; every way to make
 * the flow (empty canvas, template, Pinegrap AI) sends that home, never for
 * a role-3 member's own flow; a blank one left untouched is not kept.
 */
function test_workspace_flows_canvas_layer_new_flow()
{
	$kit = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$layer = ws_flows_canvas_test_script_function($kit, 'flowLayer');

	pg_assert_contains("(CFG.flows && CFG.flows.nav && CFG.flows.scheduled && !self.isThread && !self.era && ((self.channel.kind === 'public') || (self.channel.kind === 'private')))", $kit, 'the Add item\'s gate');
	pg_assert_contains("flowLayer(0, { home: self.channel.id, opener: insert });", $kit, 'the layer on a new flow homed here');
	pg_assert_contains('!((flowId > 0) || (home > 0))', $layer, 'no flow needs a home');
	pg_assert_contains('home: flowId ? 0 : home,', $layer, 'the home handed to the editor');
	pg_assert_contains('open.link.href = flowScreenAddress(flow.id);', $layer, 'the bar\'s link follows the flow made');

	$flow = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$mount = ws_flows_canvas_test_script_function($flow, 'mount');

	pg_assert_contains("home: options.single ? (parseInt(options.home, 10) || 0) : 0", $mount, 'a home only for a single editor');
	pg_assert_contains('showGallery(null);', $mount, 'the ways to start a flow first');
	pg_assert_contains('(home > 0) && !FL.member ? { channel_id: home } : {}', ws_flows_canvas_test_script_function($flow, 'newHome'), 'no home for a member\'s own flow');
	pg_assert_contains('newHome()', ws_flows_canvas_test_script_function($flow, 'createFlow'), 'the empty canvas');
	pg_assert_contains('newHome()', ws_flows_canvas_test_script_function($flow, 'useTemplate'), 'a template');
	pg_assert_contains('dropUntouched();', ws_flows_canvas_test_script_function($flow, 'unmount'), 'a blank one left as made is not kept');
}

// With no flow open (the template gallery, the flow list) the main column
// takes the whole width (#9219): the side panel is taken out of the grid,
// not only hidden, at every width the grid has a side column.
function test_workspace_flows_canvas_nothing_open_takes_the_whole_width()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_true((bool) preg_match('/\n\.wsf-app\.wsf-no-palette\.wsf-nothing \{\n  grid-template-columns: minmax\(0, 1fr\);\n\}/', $css), 'one column with no flow open');
	pg_assert_true((bool) preg_match('/\n\.wsf-app\.wsf-nothing \.wsf-side \{\n  display: none;\n\}/', $css), 'the side panel leaves the grid');
	pg_assert_false(strpos($css, ".wsf-app.wsf-nothing .wsf-side {\n  visibility: hidden;") !== false, 'the side column is no longer kept empty');
	// Three classes outweigh the two of the narrower media rules, wherever they sit.
	pg_assert_false((bool) preg_match('/\.wsf-app\.wsf-nothing[^{]*\{[^}]*19rem/', $css), 'no side column kept');
}

// A new box that writes into a channel (message, check-in, approval) starts
// at the flow's home channel when the person may post there (#9218): a
// flow made from a channel writes back to it unless changed. No home, a
// home the person does not read or an archived one leaves the choice open.
function test_workspace_flows_canvas_new_box_starts_at_the_home_channel()
{
	$out = ws_flows_canvas_test_node(array('newConfig', 'homeChannelId'), <<<'JS'
var BOOT = { channels: [
    { id: 2, kind: 'public', name: 'autumn-catalog', archived: false },
    { id: 3, kind: 'private', name: 'team', archived: false },
    { id: 4, kind: 'public', name: 'old', archived: true },
    { id: 5, kind: 'dm', name: 'ada', archived: false }
] };
function channels(home) {
    state = { flow: home === null ? null : { id: 1, channel_id: home } };
    return ['post', 'checkin', 'approval', 'task_open'].map(function (kind) { return newConfig(kind).channel_id; });
}
console.log(JSON.stringify({ home: channels(2), private: channels(3), none: channels(0), archived: channels(4), direct: channels(5), unread: channels(9), noflow: channels(null) }));
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(2, 2, 2, 0), $out['home'], 'message, check-in and approval start at the home channel');
	pg_assert_same(array(3, 3, 3, 0), $out['private'], 'a private home channel too');
	pg_assert_same(array(0, 0, 0, 0), $out['none'], 'no home: none chosen');
	pg_assert_same(array(0, 0, 0, 0), $out['archived'], 'an archived home: none chosen');
	pg_assert_same(array(0, 0, 0, 0), $out['direct'], 'a direct conversation is no box channel');
	pg_assert_same(array(0, 0, 0, 0), $out['unread'], 'a home the person does not read: none chosen');
	pg_assert_same(array(0, 0, 0, 0), $out['noflow'], 'no flow: none chosen');
}

// The add list at an arrow (FE6, board B1): "Often next" is a fixed table
// by the box before (after a message: Wait, Condition, Task; after a Wait:
// Condition, a message, Task; else Wait, Condition, an e-mail), a kind not
// offered giving its place to the row's next. A box added on an arrow cuts
// it in two on its first outcome; when the arrow's ends stand closer than
// 260 px, its end and every box after it move one column (288 px) right,
// the box before and the boxes beside untouched. A "+" stands after a box
// while an outcome that leads on has no arrow.
function test_workspace_flows_canvas_add_at_an_arrow()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$consts = '';

	foreach (array('OFTEN_NEXT', 'SIDE_OUTCOMES', 'LAYOUT_STEP_X', 'LAYOUT_STEP_Y', 'INSERT_GAP', 'LAYOUT_DOWN_STEP', 'INSERT_GAP_DOWN', 'BOX_W', 'BOX_H') as $name) {
		preg_match('/^    var ' . $name . ' = .*?;$/ms', $source, $found);
		pg_assert_true(!empty($found), $name . ' is declared');
		$consts .= ($found[0] ?? '') . "\n";
	}

	preg_match('/^    var KINDS = \{.*?\n    \};$/ms', $source, $kinds);

	$result = ws_flows_canvas_test_node(
		array('oftenNext', 'freeOutcome', 'addKinds', 'downstream', 'insertOnEdge', 'placeAfter'),
		"var GRID = 16;\n" . $consts . ($kinds[0] ?? '') . "\n" . <<<'JS'
var out = {};
var all = Object.keys(KINDS);
out.message = oftenNext('email', all);
out.wait = oftenNext('delay', all);
out.other = oftenNext('condition', all);
out.none = oftenNext('', all);
out.noPost = oftenNext('delay', all.filter(function (kind) { return kind !== 'post'; }));
var edges = [{ from: 'a', to: 'b', on: 'done' }, { from: 'b', to: 'c', on: 'yes' }, { from: 'x', to: 'c', on: 'done' }];
out.free = [freeOutcome(['done', 'failed'], 'a', edges), freeOutcome(['done', 'failed'], 'c', edges), freeOutcome(['yes', 'no'], 'b', edges), freeOutcome([], 'z', edges)];
out.arrow = addKinds([['manual', ''], ['email', ''], ['end', ''], ['value', ''], ['condition', '']], true).map(function (item) { return item[0]; });
out.loose = addKinds([['manual', ''], ['email', ''], ['end', ''], ['value', '']], false).map(function (item) { return item[0]; });
var nodes = [{ id: 'a', x: 0, y: 0 }, { id: 'b', x: 288, y: 0 }, { id: 'c', x: 576, y: 64 }, { id: 'x', x: 0, y: 256 }, { id: 'n', x: 1000, y: 1000 }];
var close = insertOnEdge(nodes, edges, 0, 'n', 'yes');
out.close = close;
var wide = insertOnEdge([{ id: 'a', x: 0, y: 0 }, { id: 'b', x: 576, y: 32 }], [{ from: 'a', to: 'b', on: 'next' }], 0, 'n', 'done');
out.wide = wide;
out.end = insertOnEdge(nodes, edges, 0, 'n', '').edges;
out.missing = insertOnEdge(nodes, edges, 9, 'n', 'done');
out.after = placeAfter(nodes, nodes[0]);
out.afterFree = placeAfter(nodes, nodes[2]);
var tall = [{ id: 'a', x: 0, y: 0 }, { id: 'b', x: 0, y: 176 }, { id: 'c', x: 288, y: 352 }, { id: 'n', x: 1000, y: 1000 }];
out.downClose = insertOnEdge(tall, [{ from: 'a', to: 'b', on: 'done' }, { from: 'b', to: 'c', on: 'done' }], 0, 'n', 'done', true);
out.downWide = insertOnEdge([{ id: 'a', x: 0, y: 0 }, { id: 'b', x: 32, y: 400 }], [{ from: 'a', to: 'b', on: 'done' }], 0, 'n', 'done', true);
out.downAfter = placeAfter(tall, tall[0], true);
out.downAfterFree = placeAfter(tall, tall[2], true);
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('delay', 'condition', 'task'), $result['message'], 'after a message: Wait, Condition, Task');
	pg_assert_same(array('condition', 'post', 'task'), $result['wait'], 'after a Wait: Condition, a message, Task');
	pg_assert_same(array('delay', 'condition', 'email'), $result['other'], 'else: Wait, Condition, an e-mail');
	pg_assert_same(array('delay', 'condition', 'email'), $result['none'], 'with no box before: the other row');
	pg_assert_same(array('condition', 'task', 'email'), $result['noPost'], 'a kind not offered gives its place to the row\'s next');
	pg_assert_same(array('', 'done', 'no', ''), $result['free'], 'the first outcome that leads on with no arrow; failed never counts');
	pg_assert_same(array('email', 'condition'), $result['arrow'], 'on an arrow: no start, no value, no end');
	pg_assert_same(array('email', 'end'), $result['loose'], 'after an outcome: the end too');
	pg_assert_same(array(
		array('from' => 'a', 'to' => 'n', 'on' => 'done'),
		array('from' => 'b', 'to' => 'c', 'on' => 'yes'),
		array('from' => 'x', 'to' => 'c', 'on' => 'done'),
		array('from' => 'n', 'to' => 'b', 'on' => 'yes'),
	), $result['close']['edges'], 'the arrow is cut in two on the new box\'s first outcome');
	pg_assert_same(array('b' => 288, 'c' => 288), $result['close']['moved'], 'the arrow\'s end and the boxes after it move one column right');
	pg_assert_same(array(288, 0), array($result['close']['x'], $result['close']['y']), 'the new box stands between the two');
	pg_assert_same(array(), $result['wide']['moved'], 'with room enough nothing moves');
	pg_assert_same(array(288, 16), array($result['wide']['x'], $result['wide']['y']), 'in the middle of the gap, on the grid');
	pg_assert_same(3, count($result['end']), 'a box that ends the flow takes the arrow\'s first half only');
	pg_assert_same(null, $result['missing'], 'no such arrow: nothing');
	pg_assert_same(array('x' => 288, 'y' => 128), $result['after'], 'after a box: one column right, a row lower past a box there');
	pg_assert_same(array('x' => 864, 'y' => 64), $result['afterFree'], 'a free place: the same row');
	pg_assert_same('x', $result['close']['axis'], 'left to right the boxes move along x');
	pg_assert_same(array('b' => 176, 'c' => 176), $result['downClose']['moved'], 'top to bottom the arrow\'s end and the boxes after it move one row down');
	pg_assert_same('y', $result['downClose']['axis'], 'along y');
	pg_assert_same(array(0, 176), array($result['downClose']['x'], $result['downClose']['y']), 'the new box stands between the two, one under the other');
	pg_assert_same(array(), $result['downWide']['moved'], 'top to bottom with room enough nothing moves');
	pg_assert_same(array(16, 208), array($result['downWide']['x'], $result['downWide']['y']), 'in the middle of the gap, on the grid');
	pg_assert_same(array('x' => 288, 'y' => 176), $result['downAfter'], 'after a box top to bottom: one row under, a column further right past a box there');
	pg_assert_same(array('x' => 288, 'y' => 528), $result['downAfterFree'], 'a free place: the same column');
}

// Several boxes copied (FE7, board B2): clipOf() takes the boxes chosen in
// the graph's order, deep copies, with the arrows among them only.
// pasteClip() gives them new ids as a box added gets them, the arrows and
// the threads among them follow the new ids; a thread from a box left out
// stays when pasted into the same flow, else it goes with its space; a
// start box is left out of a flow that has one, its arrows with it; the
// copies stand dx to the right, a row lower while one would cover a box.
function test_workspace_flows_canvas_several_boxes_copied()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$consts = '';

	foreach (array('BOX_W', 'BOX_H', 'VALUE_TOKEN') as $name) {
		preg_match('/^    var ' . $name . ' = .*?;$/ms', $source, $found);
		pg_assert_true(!empty($found), $name . ' is declared');
		$consts .= ($found[0] ?? '') . "\n";
	}

	preg_match('/^    var KINDS = \{.*?\n    \};$/ms', $source, $kinds);

	$result = ws_flows_canvas_test_node(
		array('clipOf', 'pasteClip', 'freeId', 'withoutToken', 'tokenGap'),
		"var GRID = 16;\n" . $consts . ($kinds[0] ?? '') . "\n" . <<<'JS'
var out = {};
var nodes = [
    { id: 's', kind: 'manual', label: 'Start', x: 0, y: 0, config: {} },
    { id: 'a', kind: 'email', label: 'Mail', x: 288, y: 0, config: { body: 'Hi {{node.s.name}} and {{node.a.x}}' } },
    { id: 'b', kind: 'condition', label: '', x: 576, y: 0, config: { rule: { type: 'value', ref: '{{node.a.status}}' } } },
    { id: 'c', kind: 'task', label: 'Do', x: 576, y: 200, config: { title: 'For {{node.b.result|none}} by {{node.s.who}}' } }
];
var edges = [{ from: 's', to: 'a', on: 'next' }, { from: 'a', to: 'b', on: 'done' }, { from: 'b', to: 'c', on: 'yes' }, { from: 'a', to: 'c', on: 'failed' }];
var clip = clipOf(nodes, edges, ['c', 'a', 's']);
out.clip = [clip.nodes.map(function (node) { return node.id; }), clip.edges];
clip.nodes[1].config.body = 'changed';
out.deep = nodes[1].config.body;
clip = clipOf(nodes, edges, ['c', 'a', 's']);
var same = pasteClip(clip, nodes, { keep: true, start: true, dx: 0 });
out.same = same;
var other = pasteClip(clip, [], { keep: false, start: false, dx: 0 });
out.other = other;
var two = pasteClip(clipOf(nodes, edges, ['a', 'b']), nodes, { keep: false, start: true, dx: 516 });
out.two = [two.nodes.map(function (node) { return [node.id, node.x, node.y]; }), two.nodes[1].config.rule.ref, two.edges];
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array(array('s', 'a', 'c'), array(array('from' => 's', 'to' => 'a', 'on' => 'next'), array('from' => 'a', 'to' => 'c', 'on' => 'failed'))), $result['clip'], 'the boxes in the graph\'s order, the arrows among them');
	pg_assert_same('Hi {{node.s.name}} and {{node.a.x}}', $result['deep'], 'a copy, not the boxes themselves');
	pg_assert_same(array(
		array('id' => 'email_1', 'kind' => 'email', 'label' => 'Mail', 'x' => 288, 'y' => 104, 'config' => array('body' => 'Hi {{node.s.name}} and {{node.email_1.x}}')),
		array('id' => 'task_1', 'kind' => 'task', 'label' => 'Do', 'x' => 576, 'y' => 304, 'config' => array('title' => 'For {{node.b.result|none}} by {{node.s.who}}')),
	), $result['same']['nodes'], 'into the same flow: new ids, threads among them follow, threads from outside stay, a row lower past the boxes there');
	pg_assert_same(array(array('from' => 'email_1', 'to' => 'task_1', 'on' => 'failed')), $result['same']['edges'], 'the start box left out with its arrow');
	pg_assert_same(1, $result['same']['skipped'], 'one start box left out');
	pg_assert_same(array('manual_1', 'email_1', 'task_1'), array_column($result['other']['nodes'], 'id'), 'a flow with no start takes it');
	pg_assert_same('Hi {{node.manual_1.name}} and {{node.email_1.x}}', $result['other']['nodes'][1]['config']['body'], 'the start box taken: its threads follow it');
	pg_assert_same('For by {{node.manual_1.who}}', $result['other']['nodes'][2]['config']['title'], 'into another flow a thread from a box left out goes with its space, its fallback too');
	pg_assert_same(array(0, 0), array($result['other']['nodes'][0]['x'], $result['other']['nodes'][0]['y']), 'an empty flow: at the same place');
	pg_assert_same(array(array('from' => 'manual_1', 'to' => 'email_1', 'on' => 'next'), array('from' => 'email_1', 'to' => 'task_1', 'on' => 'failed')), $result['other']['edges'], 'the arrows follow the new ids');
	pg_assert_same(array(array(array('email_1', 804, 0), array('condition_1', 1092, 0)), '{{node.email_1.status}}', array(array('from' => 'email_1', 'to' => 'condition_1', 'on' => 'done'))), $result['two'], 'duplicated: dx to the right, a condition\'s value follows too');
}

// Tidy's places put on the boxes (FE9, tidyPlaces()): the boxes moved are
// counted, each frame drawn again round the boxes it held, a frame holding
// none left; the map's drawing (mapDrawing()) holds the boxes and the part
// on screen inside the 172 by 104 card.
function test_workspace_flows_canvas_tidy_and_map()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$consts = '';

	foreach (array('BOX_W', 'BOX_H', 'FRAME_PAD', 'MAP') as $name) {
		preg_match('/^    var ' . $name . ' = .*?;$/ms', $source, $found);
		pg_assert_true(!empty($found), $name . ' is declared');
		$consts .= ($found[0] ?? '') . "\n";
	}

	$result = ws_flows_canvas_test_node(
		array('tidyPlaces', 'framedIn', 'frameRound', 'coord', 'snap', 'clamp', 'mapDrawing'),
		"var GRID = 16;\nvar FL = {};\n" . $consts . <<<'JS'
var out = {};
var graph = {
    nodes: [{ id: 'a', x: 0, y: 0 }, { id: 'b', x: 400, y: 0 }, { id: 'c', x: 800, y: 400 }],
    frames: [{ id: 'f1', name: 'Mine', folded: true, x: -24, y: -48, w: 640, h: 200 }, { id: 'f2', name: '', folded: false, x: 5000, y: 5000, w: 100, h: 100 }]
};
out.moved = tidyPlaces(graph, { a: [96, 96], b: [384, 96], c: [800, 400], gone: [0, 0] });
out.nodes = graph.nodes.map(function (node) { return [node.id, node.x, node.y]; });
out.frames = graph.frames;
var drawn = mapDrawing([{ x: 0, y: 0 }, { x: 2000, y: 1000 }], { x: 0, y: 0, k: 1 }, { w: 800, h: 600 });
out.map = { boxes: drawn.boxes, view: drawn.view, inside: drawn.boxes.concat([drawn.view]).every(function (r) { return (r.x >= 0) && (r.y >= 0) && (r.x + r.w <= MAP.w) && (r.y + r.h <= MAP.h); }) };
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(2, $result['moved'], 'two boxes moved; one already in place, a gone id ignored');
	pg_assert_same(array(array('a', 96, 96), array('b', 384, 96), array('c', 800, 400)), $result['nodes'], 'the places put on the boxes');
	pg_assert_same(array('id' => 'f1', 'name' => 'Mine', 'folded' => true, 'x' => 80, 'y' => 48, 'w' => 532, 'h' => 144), $result['frames'][0], 'the frame round its two boxes again (its corner on the grid), name and fold kept');
	pg_assert_same(array('id' => 'f2', 'name' => '', 'folded' => false, 'x' => 5000, 'y' => 5000, 'w' => 100, 'h' => 100), $result['frames'][1], 'an empty frame stays');
	pg_assert_true($result['map']['inside'], 'every block and the frame of the view inside the card');
	pg_assert_same(6, $result['map']['boxes'][0]['x'], 'a wide flow: the first box at the clear edge, the height centred');
	pg_assert_true($result['map']['boxes'][0]['y'] > 6, 'centred in height');
	pg_assert_same($result['map']['boxes'][0]['x'], $result['map']['view']['x'], 'the view starts where the first box does');
}

// The trial on the canvas (trialMarks()): the steps walked so far wear a
// mark (a Wait "passed", a failed box failed, the rest done with their
// outcome), the step in turn "next", and the arrows a walked box left on
// are taken; nothing after the step in turn is marked.
function test_workspace_flows_canvas_trial_marks()
{
	$result = ws_flows_canvas_test_node(
		array('trialMarks'),
		<<<'JS'
var steps = [
    { node_id: 's', kind: 'manual', status: 'done', outcome: 'next' },
    { node_id: 'w', kind: 'delay', status: 'done', outcome: 'done' },
    { node_id: 'c', kind: 'condition', status: 'done', outcome: 'no' },
    { node_id: 'm', kind: 'email', status: 'failed', outcome: 'failed' },
    { node_id: 'e', kind: 'end', status: 'done', outcome: '' }
];
var edges = [
    { from: 's', to: 'w', on: 'next' },
    { from: 'w', to: 'c', on: 'done' },
    { from: 'c', to: 'x', on: 'yes' },
    { from: 'c', to: 'm', on: 'no' },
    { from: 'm', to: 'e', on: 'failed' },
    { from: 'm', to: 'y', on: 'done' },
    { from: 'm', to: 'z', on: 'always' }
];
var out = {};
out.none = trialMarks(steps, 0, edges);
out.three = trialMarks(steps, 3, edges);
out.all = trialMarks(steps, 9, edges);
out.empty = trialMarks(null, 2, edges);
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('marks' => array('s' => array('state' => 'next', 'outcome' => '')), 'taken' => array()), $result['none'], 'nothing walked: the start is in turn');
	pg_assert_same(array(
		's' => array('state' => 'done', 'outcome' => 'next'),
		'w' => array('state' => 'passed', 'outcome' => 'done'),
		'c' => array('state' => 'done', 'outcome' => 'no'),
		'm' => array('state' => 'next', 'outcome' => ''),
	), $result['three']['marks'], 'three walked, a Wait passed, the e-mail in turn');
	pg_assert_same(array(0, 1, 3), $result['three']['taken'], 'the arrows left on: the condition on no, never on yes');
	pg_assert_same(array('state' => 'failed', 'outcome' => 'failed'), $result['all']['marks']['m'], 'a box that would fail');
	pg_assert_same(array(0, 1, 3, 4), $result['all']['taken'], 'a failed box leaves on its failed arrow only, never on always');
	pg_assert_same(array('state' => 'done', 'outcome' => ''), $result['all']['marks']['e'], 'the end walked');
	pg_assert_same(array('marks' => array(), 'taken' => array()), $result['empty'], 'no answer yet: no marks');
}

// A message the trial walks past with nobody to go to (step idle) is
// marked idle, not done, and its arrow on done is still taken; TRIAL_MARKS
// draws idle in the warning's tone with its own word.
function test_workspace_flows_canvas_trial_marks_idle()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_contains("idle: ['waiting', 'bi-exclamation-triangle-fill', 'fl_trial_idle'],", $source, 'idle wears the warning tone');
	pg_assert_contains("'fl_trial_idle'", ws_flows_canvas_test_strings_source(), 'its word is handed over');

	$result = ws_flows_canvas_test_node(
		array('trialMarks'),
		<<<'JS'
var steps = [
    { node_id: 's', kind: 'manual', status: 'done', outcome: 'next' },
    { node_id: 'm', kind: 'email', status: 'done', outcome: 'done', idle: true },
    { node_id: 'n', kind: 'email', status: 'done', outcome: 'done', idle: false }
];
var edges = [{ from: 's', to: 'm', on: 'next' }, { from: 'm', to: 'n', on: 'done' }];
console.log(JSON.stringify(trialMarks(steps, 3, edges)));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('state' => 'idle', 'outcome' => 'done'), $result['marks']['m'], 'nobody to write to: idle');
	pg_assert_same(array('state' => 'done', 'outcome' => 'done'), $result['marks']['n'], 'a real send: done');
	pg_assert_same(array(0, 1), $result['taken'], 'the walk goes on past it');
}

// The List view heads a box as its canvas card does (headingOf()): its
// title, "Untitled" for a task without one, else the box's short line, so
// two untitled e-mail boxes read apart.
function test_workspace_flows_canvas_outline_heading()
{
	$result = ws_flows_canvas_test_node(
		array('titleMissing', 'headingOf', 'outlineTitle'),
		<<<'JS'
var KINDS = { email: {}, task: {}, end: {} };
function titleOf(node) { return node.label || ''; }
function metaOf(node) { return node.meta || ''; }
console.log(JSON.stringify([
    outlineTitle({ kind: 'email', label: 'Thank them', meta: 'To the record' }),
    outlineTitle({ kind: 'email', label: '', meta: 'To team@example.com' }),
    outlineTitle({ kind: 'task', label: '', meta: 'Nobody yet' }),
    outlineTitle({ kind: 'gone', label: '', meta: '' }),
    outlineTitle({ kind: 'end', label: '', meta: '' })
]));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('Thank them', 'To team@example.com', 'fl_untitled_box', 'fl_untitled_box', ''), $result, 'the heading alone under the kind, with no leading dot');
}

// The trial's panel (trialSteps()): the steps walked in their Try's words,
// the one in turn named, Next step walking one and To the end the rest;
// at the end how the run would end, Start over and a message's Preview.
// An outcome chosen for a person's box asks the walk again with it and
// walks on from the box after it.
function test_workspace_flows_canvas_trial_panel()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	preg_match('/^    var TRIAL_MARKS = .*?;$/ms', $source, $marks);
	pg_assert_true(!empty($marks), 'TRIAL_MARKS is declared');

	$result = ws_flows_canvas_test_node(
		array('trialMarks', 'trialSteps', 'trialStep', 'trialBadge', 'walkTrial', 'loadTrial', 'previewStep'),
		($marks[0] ?? '') . "\n" . <<<'JS'
var sent = [];
var TRIAL_HEADS = ['subject'];
var KIND = { manual: { group: 'start', out: ['next'] }, task: { group: 'people', out: ['done', 'cancelled'] }, email: { group: 'message', out: ['done', 'failed'] }, end: { group: 'logic', out: [] } };
var nodes = { s: { id: 's', kind: 'manual' }, t: { id: 't', kind: 'task' }, m: { id: 'm', kind: 'email' }, e: { id: 'e', kind: 'end' } };
function nodeById(id) { return nodes[id] || null; }
function kindOf(node) { return KIND[node.kind]; }
function edgeNamed(node, on) { return kindOf(node).out.length > 1; }
function outcomeText(node, on) { return 'on:' + on; }
function runWord(status) { return 'state:' + status; }
function field(label, control) { var wrap = el('div', 'mb-5', label); wrap.appendChild(control); return wrap; }
document.createTextNode = function (text) { return new FakeNode('#text', '', text); };
FakeNode.prototype.style = {};
K.lookButton = function (className, label) { return new FakeNode('button', className, label); };
K.select = function (options, value) { var node = new FakeNode('select'); node.value = value; node.options = options; return node; };
K.ask = function (title) { sent.push('ask ' + title); return Promise.resolve(true); };
K.api = function (action, data) { sent.push(action + ' ' + JSON.stringify(data)); var next = answers.shift(); return next ? next() : new Promise(function () {}); };
function drawTrialViews() { state.trial.marked = trialMarks(state.trial.answer ? state.trial.answer.steps : null, state.trial.shown, state.graph.edges); K.clear(ui.side); ui.side.appendChild(trialSteps(state.trial)); }
function find(node, test) { if (test(node)) { return node; } for (var i = 0; i < node.children.length; i++) { var found = find(node.children[i], test); if (found) { return found; } } return null; }
function answer(outcome) {
    return Promise.resolve({ trial: { record: null, state: 'done', skipped: ['x'], steps: [
        { node_id: 's', kind: 'manual', name: 'Start', status: 'done', outcome: 'next', choices: [], said: 'Started by hand', refusal: '', texts: [], empty: [] },
        { node_id: 't', kind: 'task', name: 'Call', status: 'done', outcome: outcome, choices: ['done', 'cancelled'], said: 'A task', refusal: '', texts: [], empty: [] },
        { node_id: 'm', kind: 'email', name: 'Mail', status: 'done', outcome: 'done', choices: [], said: 'An e-mail', refusal: '', texts: [{ key: 'subject', text: 'Hello' }, { key: 'body', text: 'Hi' }], empty: ['node.x'] },
        { node_id: 'e', kind: 'end', name: 'End', status: 'done', outcome: '', choices: [], said: '', refusal: '', texts: [], empty: [] }
    ] } });
}
state = { flow: { id: 7 }, graph: { edges: [{ from: 's', to: 't', on: 'next' }, { from: 't', to: 'm', on: 'done' }, { from: 't', to: 'e', on: 'cancelled' }, { from: 'm', to: 'e', on: 'done' }] }, refocus: '',
    trial: { record: { contact_id: 5, label: 'Ada' }, outcomes: {}, answer: null, shown: 0, busy: false, seq: 0, error: '', runs: [] } };
(async function () {
    var out = {};

    answers.push(function () { return answer('done'); });
    loadTrial(0);
    out.loading = textOf(ui.side);
    await settle();
    out.first = { text: textOf(ui.side), buttons: buttonsOf(ui.side).map(textOf) };
    find(ui.side, function (node) { return node.textContent === 'fl_trial_step'; }).click();
    out.one = { text: textOf(ui.side), taken: state.trial.marked.taken, told: announced.slice() };
    find(ui.side, function (node) { return node.textContent === 'fl_trial_all'; }).click();
    out.end = { text: textOf(ui.side), buttons: buttonsOf(ui.side).map(textOf), taken: state.trial.marked.taken };
    find(ui.side, function (node) { return node.textContent === 'fl_trial_preview'; }).click();
    var choice = find(ui.side, function (node) { return node.tag === 'select'; });
    choice.value = 'cancelled';
    answers.push(function () { return answer('cancelled'); });
    choice.listeners.change[0]();
    await settle();
    out.chosen = { shown: state.trial.shown, taken: state.trial.marked.taken, outcomes: state.trial.outcomes };
    out.sent = sent;
    console.log(JSON.stringify(out));
})();
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_contains('fl_trial_loading', $result['loading'], 'the walk asked: a word while it comes');
	pg_assert_contains('fl_trial_next Start', $result['first']['text'], 'nothing walked: the start is in turn');
	pg_assert_same(array('fl_trial_step', 'fl_trial_all'), $result['first']['buttons'], 'Next step and To the end');
	pg_assert_contains('Started by hand', $result['one']['text'], 'a walked step in its Try words');
	pg_assert_contains('fl_trial_next Call', $result['one']['text'], 'the task in turn');
	pg_assert_same(array(0), $result['one']['taken'], 'the start\'s arrow taken');
	pg_assert_contains('fl_trial_walked', implode(' ', $result['one']['told']), 'the step walked is told');
	pg_assert_contains('fl_trial_result state:done', $result['end']['text'], 'at the end: how the run would end');
	pg_assert_contains('fl_trial_skipped 1', $result['end']['text'], 'and the boxes not reached');
	pg_assert_same(array('fl_trial_preview', 'fl_trial_again'), $result['end']['buttons'], 'Preview for the e-mail, Start over');
	pg_assert_same(array(0, 1, 3), $result['end']['taken'], 'the task on done, the e-mail on done');
	pg_assert_contains('ask fl_trial_preview_for Mail Ada', implode("\n", $result['sent']), 'the preview names the record\'s person');
	pg_assert_same(array('t' => 'cancelled'), $result['chosen']['outcomes'], 'the outcome chosen is kept');
	pg_assert_same(2, $result['chosen']['shown'], 'walked on from the box after it');
	pg_assert_same(array(0, 2), $result['chosen']['taken'], 'the task now leaves on cancelled');
	pg_assert_contains('ws_flow_trial {"flow_id":7,"run_id":0,"contact_id":5,"outcomes":"{\"t\":\"cancelled\"}"}', implode("\n", $result['sent']), 'asked again with the record and the outcome');
}

// A live flow's counts over a box (countPills()): runs waiting now (amber),
// passes done (plain) and failed (rose) in the days, a start's passes said
// as runs started; nothing for a box no run reached.
function test_workspace_flows_canvas_count_pills()
{
	$result = ws_flows_canvas_test_node(
		array('countPills'),
		<<<'JS'
var out = {};
out.box = countPills({ node: 'w', waiting: 12, passed: 116, failed: 0 }, false);
out.start = countPills({ node: 's', waiting: 0, passed: 128, failed: 0 }, true);
out.failed = countPills({ node: 'm', waiting: 0, passed: 113, failed: 3 }, false);
out.none = countPills(null, false);
out.empty = countPills({ node: 'x', waiting: 0, passed: 0, failed: 0 }, false);
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array(
		array('state' => 'waiting', 'n' => 12, 'tone' => 'amber', 'text' => 'fl_counts_waiting'),
		array('state' => 'passed', 'n' => 116, 'tone' => 'gray', 'text' => 'fl_counts_passed'),
	), $result['box'], 'waiting first, then passed; no failed pill at 0');
	pg_assert_same(array(array('state' => 'passed', 'n' => 128, 'tone' => 'gray', 'text' => 'fl_counts_started')), $result['start'], 'a start says how many started');
	pg_assert_same(array('state' => 'failed', 'n' => 3, 'tone' => 'rose', 'text' => 'fl_counts_failed'), $result['failed'][1], 'failed in rose');
	pg_assert_same(array(), $result['none'], 'no line: no pills');
	pg_assert_same(array(), $result['empty'], 'all at 0: no pills');
}

// An e-mail box's short line on its card and as the List view's head:
// its subject on one line, a value or a recipient's word in it as "…",
// then whom it writes to; the recipient alone while there is no subject.
function test_workspace_flows_canvas_email_line_leads_with_the_subject()
{
	preg_match('/^    var VALUE_TOKEN = .*;$/m', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'), $token);

	$result = ws_flows_canvas_test_node(
		array('metaOf', 'mailRecipientMeta', 'mailSubjectLine', 'mailGroupMeta'),
		($token[0] ?? '') . "\n" . <<<'JS'
var BOOT = { channels: [] };
var FL = {};
function mailGroups() { return [{ id: 4, name: 'Members' }]; }
var out = {};
out.typed = metaOf({ kind: 'email', config: { to: 'a@b.test', subject: 'Your order\n {{trigger.order_number}} is on its way' } });
out.word = metaOf({ kind: 'email', config: { recipient: 'record_person', subject: 'Hello ^^first_name^^' } });
out.group = metaOf({ kind: 'email', config: { recipient: 'group', group_id: 4, subject: 'News' } });
out.none = metaOf({ kind: 'email', config: { to: 'a@b.test', subject: '  ' } });
out.empty = metaOf({ kind: 'email', config: {} });
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same('Your order … is on its way · fl_email_meta a@b.test', $result['typed'], 'the subject first, on one line, a value as …');
	pg_assert_same('Hello … · fl_email_person_info', $result['word'], 'a recipient\'s word as …');
	pg_assert_same('News · fl_email_group_meta Members', $result['group'], 'a contact group after the subject');
	pg_assert_same('fl_email_meta a@b.test', $result['none'], 'no subject: the recipient alone');
	pg_assert_same('fl_email_no_to', $result['empty'], 'nothing set: no address yet');
}

// Run's question speaks of tasks only when the live version opens some (a
// task, task_open or approval box); the customer's help line likewise.
function test_workspace_flows_canvas_run_question_names_tasks_only_with_a_task_box()
{
	$result = ws_flows_canvas_test_node(
		array('opensTasks'),
		<<<'JS'
var out = {};
out.task = opensTasks({ nodes: [{ kind: 'manual' }, { kind: 'task' }] });
out.open = opensTasks({ nodes: [{ kind: 'task_open' }] });
out.approval = opensTasks({ nodes: [{ kind: 'approval' }] });
out.mail = opensTasks({ nodes: [{ kind: 'manual' }, { kind: 'email' }, { kind: 'end' }] });
out.none = opensTasks(null);
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('task' => true, 'open' => true, 'approval' => true, 'mail' => false, 'none' => false), $result, 'tasks only with a task, task_open or approval box');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$start = substr($source, (int) strpos($source, '    function startRun() {'), 2000);

	pg_assert_contains("var tasks = opensTasks(flow.graph);", $start, 'the live graph decides');
	pg_assert_contains("(tasks ? 'fl_run_ask' : 'fl_run_ask_plain')", $start, 'the question without tasks');
	pg_assert_contains("t(tasks ? 'fl_run_customer_help' : 'fl_run_customer_help_plain')", $start, 'the customer\'s help without tasks');

	$strings = ws_flow_js_strings();

	pg_assert_true(isset($strings['fl_run_ask_plain'], $strings['fl_run_customer_help_plain']), 'the plain texts are handed over');
	pg_assert_false(strpos($strings['fl_run_ask_plain'], 'task') !== false, 'the plain question names no task');
}

// A box's settings drawn outside the canvas (Quick setup's step, through
// boxForm()) read the editor's lists: the task boxes' Priority list had no
// choice there, the priorities being left out of formBoot().
function test_workspace_flows_canvas_form_outside_keeps_the_priorities()
{
	$result = ws_flows_canvas_test_node(array('formBoot'), <<<'JS'
window.PGWsKit = { cfg: {}, t: function (key) { return key; }, el: function () {} };
var BOOT = { people: [{ id: 1, name: 'Ada' }], channels: [], departments: [], priorities: { low: 'Low', normal: 'Normal' }, me: { id: 1, name: 'Ada' } };
var mounted = formBoot();
var given = formBoot({ priorities: { high: 'High' } });
console.log(JSON.stringify({ mounted: mounted.BOOT.priorities, me: mounted.BOOT.me, given: given.BOOT.priorities, people: mounted.BOOT.people.length }));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('low' => 'Low', 'normal' => 'Normal'), $result['mounted'] ?? null, 'the editor\'s priorities reach a form outside the canvas');
	pg_assert_same(array('id' => 1, 'name' => 'Ada'), $result['me'] ?? null, 'and the person using it');
	pg_assert_same(array('high' => 'High'), $result['given'] ?? null, 'priorities given win');
	pg_assert_same(1, $result['people'], 'the people still reach it');
}

// The job record of an assistant box in the run shown, drawn from the run's
// assist list for the box's pass: the head with the run's time and version,
// the six figures, a row a line with its time, tile, sentence, details and
// tokens, the work card's link; a job that never started says why in place
// of the log; another kind, or another pass, draws nothing. A run read
// again whose records moved on counts as changed, so it is drawn again.
function test_workspace_flows_canvas_run_draws_the_job_record()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'stepOf', 'assistJobs', 'assistRecords', 'assistRecord', 'applyRun', 'runOpen', 'stopPoll'),
		<<<'JS'
function rememberRun() {}
var CFG = {};
var FL = {};
var drawn = 0;
function drawRunViews() { drawn++; }
function nameOf(node) { return node.id; }
function stepWord(status) { return status; }
function runWord(status) { return status; }
var figures = ['looked', 'skipped', 'applied', 'rejected', 'tokens', 'duration'].map(function (key) { return { key: key, label: key, value: '1' }; });
var record = { job_id: 9, state: 'done', pill: { label: '5 changes applied', tone: 'teal' }, title: 'Pinegrap AI', figures: figures, empty: '', card_url: 'workspace.php?channel=2&message=70', lines: [
    { time: '09:00:02', kind: 'started', icon: 'bi-stars', tone: 'violet', text: 'Job started', detail: 'Pinegrap AI · One job', tokens: 0, tokens_text: '0' },
    { time: '09:01:44', kind: 'refused', icon: 'bi-shield-x', tone: 'rose', text: 'Outside its permission', detail: 'not done', tokens: 0, tokens_text: '0' },
    { time: '09:02:30', kind: 'folded', icon: 'bi-arrows-collapse', tone: '', text: '21 records read or skipped, folded', detail: '', tokens: 1240, tokens_text: '1,240' }
] };
state = { graph: { nodes: [{ id: 'assist_1', kind: 'assist' }, { id: 'post_1', kind: 'post' }], edges: [] }, poll: {}, run: { id: 4, status: 'running', started_at: 'Dec 3, 09:00', version: 4, steps: [
    { node_id: 'assist_1', pass: 0, status: 'done' }, { node_id: 'post_1', pass: 0, status: 'done' }
], assist: [{ node_id: 'assist_1', pass: 0, record: record }] } };
var card = assistRecord(nodeById('assist_1'), stepOf('assist_1'));
var lines = card.children.filter(function (child) { return child.className === 'wsf-assist-log'; })[0];
var asked = JSON.parse(JSON.stringify(record));
asked.advisor = 41000; asked.advisor_text = '41,000';
asked.lines[1].advisor = 17000; asked.lines[1].advisor_text = '17,000';
asked.lines[2].advisor = 24000; asked.lines[2].advisor_text = '24,000';
var advised = assistRecord(nodeById('assist_1'), stepOf('assist_1'), { record: asked });
var never = JSON.parse(JSON.stringify(record));
never.figures = []; never.lines = []; never.empty = 'This run started no job.'; never.pill = null; never.card_url = '';
state.run.assist = [{ node_id: 'assist_1', pass: 0, record: never }];
var empty = assistRecord(nodeById('assist_1'), stepOf('assist_1'));
var otherPass = assistRecord(nodeById('assist_1'), { node_id: 'assist_1', pass: 2 });
state.run.assist = [{ node_id: 'assist_1', pass: 0, job: 1, record: never }, { node_id: 'assist_1', pass: 0, job: 2, record: record }];
var tries = assistRecords(nodeById('assist_1'), stepOf('assist_1')).map(function (one) { return textOf(one).split(' ').slice(0, 2).join(' '); });
state.run.assist = [{ node_id: 'assist_1', pass: 0, record: never }];
var before = state.run;
var moved = JSON.parse(JSON.stringify(before));
moved.assist[0].record.empty = 'The job has not started yet.';
var changed = applyRun(moved);
console.log(JSON.stringify({
    text: textOf(card),
    classes: card.children.map(function (child) { return child.className; }),
    rows: lines.children.map(function (row) { return [row.className, row.children[0].tag, row.children[1].className, row.children.length]; }),
    role: [lines.attrs.role, lines.tabIndex],
    tokens: lines.children[2].children[3].attrs['aria-label'],
    advisor: [advised.children[2].className, textOf(advised.children[2]), textOf(advised.children[3].children[0].children[2]), advised.children[3].children[0].children.length,
        advised.children[3].children[1].children[3].attrs['aria-label'], textOf(advised.children[3].children[2].children[3]), advised.children[3].children[2].children[3].attrs['aria-label']],
    link: card.children[3].children[0].href,
    empty: [textOf(empty), empty.children.map(function (child) { return child.className; })],
    none: [assistRecord(nodeById('post_1'), stepOf('post_1')), otherPass],
    changed: [changed, drawn],
    tries: tries
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('fl_assist_record_try 2', 'fl_assist_record_try 1'), $result['tries'], 'a box tried again shows each try\'s job, the latest first');
	pg_assert_same('fl_assist_record_head Dec 3, 09:00 4 Pinegrap AI 5 changes applied 1 looked 1 skipped 1 applied 1 rejected 1 tokens 1 duration '
		. '09:00:02 Job started · Pinegrap AI · One job 09:01:44 Outside its permission · not done 09:02:30 21 records read or skipped, folded 1,240 fl_assist_record_card', $result['text']);
	pg_assert_same(array('wsf-assist-record-head', 'pg-figure-grid wsf-assist-figures', 'wsf-assist-log', 'wsf-assist-record-foot'), array_slice($result['classes'], 0, 4));
	pg_assert_same(array(
		array('wsf-assist-line pg-tone-violet wsf-assist-started', 'time', 'pg-icon-tile wsf-assist-line-tile pg-tone-violet', 3),
		array('wsf-assist-line pg-tone-rose wsf-assist-refused', 'time', 'pg-icon-tile wsf-assist-line-tile pg-tone-rose', 3),
		array('wsf-assist-line wsf-assist-folded', 'time', 'pg-icon-tile wsf-assist-line-tile', 4),
	), $result['rows'], 'a row a line, its tone on the row and the tile; tokens only where it cost some');
	pg_assert_same(array('list', 0), $result['role'], 'the log scrolls in its own area, reachable by Tab');
	pg_assert_same('fl_assist_record_tokens 1,240', $result['tokens']);
	pg_assert_same(array('pg-text-meta pg-tabular wsf-assist-advisor', 'fl_assist_record_advisor 41,000', 'Job started · Pinegrap AI · One job', 3,
		'fl_assist_record_advisor 17,000', '1,240 fl_assist_record_advisor_short 24,000', 'fl_assist_record_tokens 1,240 · fl_assist_record_advisor 24,000'), $result['advisor'],
		'the advisor under the figures and on the lines that used it, after their tokens; the record without it above has neither');
	pg_assert_same('workspace.php?channel=2&message=70', $result['link']);
	pg_assert_same(array('fl_assist_record_head Dec 3, 09:00 4 Pinegrap AI This run started no job.', array('wsf-assist-record-head', 'pg-text-2 wsf-assist-record-empty')), $result['empty']);
	pg_assert_same(array(null, null), $result['none'], 'another kind or another pass draws nothing');
	pg_assert_same(array(true, 1), $result['changed'], 'a record that moved on is drawn again');
}

// "Ready instructions": a text that needs the records of a list says so in a
// muted line under its row; picked while the job is "One job", the menu
// offers "Over a list" and, taken, leads to "Which records" (the control
// "Go to the box" focuses for the records' problem). Declined, the job stays
// one job with the text written.
function test_workspace_flows_canvas_ready_instruction_offers_a_list()
{
	$ready = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_ready.js');

	$result = ws_flows_canvas_test_node(array(), <<<'JS'
var asked = [];
var answer = true;
FakeNode.prototype.insertBefore = function (child) { this.children.push(child); child.parentNode = this; return child; };
FakeNode.prototype.focus = function () {};
FakeNode.prototype.closest = function () { return this.head || null; };
var window = { confirm: function (text) { asked.push(text); return answer; } };
var el = function (tag, className, text) { return new FakeNode(tag, className, text); };
var K = {
    t: function () { return Array.prototype.slice.call(arguments).join(' '); },
    el: el,
    icon: function (name) { return new FakeNode('i', 'bi ' + (name || '')); },
    button: function (className, label) { return new FakeNode('button', className, label); }
};
JS
		. "
" . $ready . "
" . <<<'JS'
var items = [
    { key: 'post', icon: 'bi-journal-text', label: 'Update a blog post', text: 'Read the post.', records: true, suits: 'a blog or a collection' },
    { key: 'translation', icon: 'bi-translate', label: 'Write the missing translation', text: 'Translate.', records: false, suits: '' }
];
function draw(mode) {
    var node = { id: 'job', config: { mode: mode, instruction: '' } };
    var wrap = new FakeNode('div');
    var head = new FakeNode('div', 'wsf-field-head');
    var caption = new FakeNode('label');
    var seen = { changed: 0, redraw: [] };
    caption.head = head;
    wrap.appendChild(head);
    head.parentNode = wrap;
    wrap.querySelector = function () { return caption; };
    window.PGWsFlowAssistReady.attach(wrap, node, { K: K, items: items, edit: true, changed: function () { seen.changed++; }, redraw: function (focus) { seen.redraw.push(focus); } });
    var list = wrap.children.filter(function (child) { return child.className.indexOf('wsf-values-list') !== -1; })[0];
    return { node: node, seen: seen, picks: list.children.filter(function (child) { return child.tag === 'button'; }) };
}
var out = {};
var one = draw('single');
out.lines = one.picks.map(function (pick) { return pick.children.filter(function (child) { return child.tag === 'span'; }).map(function (child) { return [child.className, child.textContent]; }); });
one.picks[0].click();
out.taken = [one.node.config.mode, one.node.config.instruction, one.seen.redraw, asked.slice()];
asked = [];
answer = false;
var kept = draw('single');
kept.picks[0].click();
out.kept = [kept.node.config.mode, kept.node.config.instruction, kept.seen.redraw];
asked = [];
var list = draw('list');
list.picks[0].click();
out.list = [list.node.config.mode, list.seen.redraw, asked.length];
var plain = draw('single');
plain.picks[1].click();
out.plain = [plain.node.config.mode, plain.seen.redraw, asked.length];
out.pure = [window.PGWsFlowAssistReady.pure.offersList(items[0], ''), window.PGWsFlowAssistReady.pure.offersList(items[0], 'list'), window.PGWsFlowAssistReady.pure.offersList(items[1], 'single')];
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		pg_assert_true(false, 'node ran the ready menu');
		return;
	}

	pg_assert_same(array(array(array('d-block small fg-secondary', 'fl_assist_ready_needs a blog or a collection')), array()), $result['lines'], 'a muted line under the row that needs records only');
	pg_assert_same(array('list', 'Read the post.', array('assist-source-job'), array('fl_assist_ready_list_ask')), $result['taken'], 'taken: Over a list, on to Which records');
	pg_assert_same(array('single', 'Read the post.', array('assist-ready-job')), $result['kept'], 'declined: one job, the text written');
	pg_assert_same(array('list', array('assist-ready-job'), 0), $result['list'], 'already over a list: nothing asked');
	pg_assert_same(array('single', array('assist-ready-job'), 0), $result['plain'], 'a text that needs no list: nothing asked');
	pg_assert_same(array(true, false, false), $result['pure']);
}

// An assistant's job's problem names its field (ws_step_assist_problem_list()):
// "Go to the box" opens the tab holding it and focuses its control by the
// data-refocus key each field lists, and those keys are drawn.
function test_workspace_flows_canvas_problem_goes_to_its_field()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$limits = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_limits.js');

	preg_match('/^    var ASSIST_PROBLEM_FIELDS = \{.*?\n    \};$/ms', $source, $fields);
	pg_assert_true(!empty($fields), 'ASSIST_PROBLEM_FIELDS is declared');

	$result = ws_flows_canvas_test_node(
		array('problemPlace'),
		($fields[0] ?? '') . "\n" . <<<'JS'
var job = { id: 'job', kind: 'assist', config: { memory: { kind: 'tag' } } };
var out = {};
['assistant', 'instruction', 'memory', 'channel', 'deciders', 'records', 'other'].forEach(function (field) {
    out[field] = problemPlace({ node: 'job', field: field }, job);
});
out.post = problemPlace({ node: 'p', field: 'channel' }, { id: 'p', kind: 'post', config: {} });
out.none = problemPlace({ node: 'job' }, job);
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		pg_assert_true(false, 'node ran the problem places');
		return;
	}

	pg_assert_same(array('tab' => 'limits', 'refocus' => 'assist-report-job'), $result['channel'], 'the report channel: Limits and approval');
	pg_assert_same(array('tab' => 'limits', 'refocus' => 'assist-deciders-job'), $result['deciders'], 'who decides: Limits and approval');
	pg_assert_same(array('tab' => 'settings', 'refocus' => 'assist-who-job'), $result['assistant']);
	pg_assert_same(array('tab' => 'settings', 'refocus' => 'assist-instruction-job'), $result['instruction']);
	pg_assert_same(array('tab' => 'settings', 'refocus' => 'assist-memory-pick-job assist-memory-add-job assist-memory-tag-job'), $result['memory']);
	pg_assert_same(array('tab' => 'settings', 'refocus' => 'assist-source-job'), $result['records']);
	pg_assert_same(null, $result['other'], 'a field it does not know: the box as before');
	pg_assert_same(null, $result['post'], 'another kind: the box as before');
	pg_assert_same(null, $result['none']);

	// Every key is one a control of the panel carries.
	foreach (array("'assist-who-' + node.id", "'assist-instruction-' + node.id", "'assist-memory-pick-' + node.id", "'assist-memory-add-' + node.id", "'assist-source-' + node.id") as $key) {
		pg_assert_contains("setAttribute('data-refocus', " . $key . ')', $source, $key);
	}

	pg_assert_contains("report.id = 'assist-report-' + node.id;", $limits);
	pg_assert_contains("var id = 'assist-deciders-' + node.id;", $limits, 'drawn with that id (field())');
	pg_assert_contains("report.setAttribute('data-refocus', report.id);", $limits);

	// The list's "Go to the box", the tab's mark and the box's mark lead there.
	pg_assert_contains('goToProblem(problem);', $source, '"Go to the box"');
	pg_assert_contains("'fg-danger ms-1 wsf-tab-warn'", $source, 'the tab carries the mark');
	pg_assert_contains("goToProblem(fieldProblems(drag.item.id)[0]);", $source, 'the box\'s mark');
}

// Arrows that lead back on the canvas: the editor keeps an
// arrow's count as the store does; an arrow drawn to a box before its start
// leads back, asked for its count (none yet); such an arrow orders no box,
// takes no box on it and leaves its outcome free for an arrow that goes on;
// its boxes are the ones ws_flow_returns() runs again; the List view writes
// it in words, its pill "↺ n", and a run shows a returned box's pass.
function test_workspace_flows_canvas_return_arrows()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$consts = '';

	foreach (array('SIDE_OUTCOMES', 'LAYOUT_STEP_X', 'LAYOUT_STEP_Y', 'INSERT_GAP', 'LAYOUT_DOWN_STEP', 'INSERT_GAP_DOWN', 'BOX_W', 'BOX_H') as $name) {
		preg_match('/^    var ' . $name . ' = .*?;$/ms', $source, $found);
		$consts .= ($found[0] ?? '') . "\n";
	}

	$result = ws_flows_canvas_test_node(
		array('graphOf', 'orderedNodes', 'reachedFrom', 'wouldLeadBack', 'flowReturns', 'returnOf', 'backPill', 'backLine', 'passText', 'freeOutcome', 'downstream', 'insertOnEdge'),
		"var GRID = 16;\n" . $consts . <<<'JS'
var out = {};
var source = { nodes: [
    { id: 'start', kind: 'manual', x: 0, y: 0 },
    { id: 'work', kind: 'task', x: 288, y: 0 },
    { id: 'check', kind: 'condition', x: 576, y: 0 },
    { id: 'after', kind: 'task', x: 864, y: 0 }
], edges: [
    { from: 'start', to: 'work', on: 'next' },
    { from: 'work', to: 'check', on: 'done' },
    { from: 'check', to: 'after', on: 'yes' },
    { from: 'check', to: 'work', on: 'no', back: '4' },
    { from: 'after', to: 'start', on: 'done', back: 'x' }
] };
var graph = graphOf(source);
out.kept = graph.edges.map(function (edge) { return edge.back === undefined ? null : edge.back; });
state = { graph: graph, run: null };
function nodeById(id) { return state.graph.nodes.filter(function (node) { return node.id === id; })[0] || null; }
function nameOf(node) { return node.id; }
out.order = orderedNodes().map(function (node) { return node.id; });
out.leads = [wouldLeadBack(graph.edges, 'check', 'work'), wouldLeadBack(graph.edges, 'work', 'check'), wouldLeadBack(graph.edges, 'after', 'work'), wouldLeadBack(graph.edges, 'work', 'work')];
out.returns = flowReturns(graph.edges).map(function (item) { return [item.edge, item.from, item.to, item.times, item.boxes]; });
out.returnOf = [returnOf('check') && returnOf('check').edge, returnOf('after'), returnOf('start')];
out.pill = [backPill(graph.edges[3]), backPill(graph.edges[4])];
out.line = [backLine(graph.edges[3]), backLine(graph.edges[4])];
out.free = [freeOutcome(['yes', 'no'], 'check', graph.edges), freeOutcome(['done'], 'after', graph.edges)];
out.downstream = downstream(graph.edges, 'check', 'x');
out.onBack = insertOnEdge(graph.nodes, graph.edges, 3, 'n', 'done');
out.pass = [passText(graph.nodes[1], { pass: 1 }), passText(graph.nodes[1], { pass: 0 }), passText(graph.nodes[1], null), passText(graph.nodes[3], { pass: 2 })];
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array(null, null, null, 4, 0), $result['kept'], 'a count as digits is a number, one that is no number 0 for the check to name; an arrow that leads on keeps none');
	pg_assert_same(array('start', 'work', 'check', 'after'), $result['order'], 'an arrow that leads back orders no box: the List view keeps the flow\'s order');
	pg_assert_same(array(true, false, true, false), $result['leads'], 'an arrow to a box before its start leads back; one to a box after it, or into itself, does not');
	pg_assert_same(array(array(3, 'check', 'work', 4, array('work', 'check')), array(4, 'after', 'start', 0, array('start', 'work', 'check', 'after'))), $result['returns'], 'each return arrow with its count and the boxes it runs again, its end first');
	pg_assert_same(array(3, null, null), $result['returnOf'], 'a box is run again by an arrow with a count');
	pg_assert_same(array("\u{21BA} 4", "\u{21BA} ?"), $result['pill'], 'the pill: ↺ and the count, ? while none is given');
	pg_assert_same(array('fl_back_line work 4', 'fl_back_line_none start'), $result['line'], 'the List view: then back to the box, at most n times');
	pg_assert_same(array('no', 'done'), $result['free'], 'an outcome a return arrow sits on is still free for an arrow that goes on');
	pg_assert_same(array('check', 'after'), $result['downstream'], 'the boxes after a box: not back over a return arrow');
	pg_assert_same(null, $result['onBack'], 'no box goes on an arrow that leads back');
	pg_assert_same(array('fl_run_pass 2 5', 'fl_run_pass 1 5', '', ''), $result['pass'], 'a returned box in a run: its pass of at most count + 1; none for a box not reached or not returned');
}

// A variable's number in the name's window is typed and shown the site's
// way and kept as a machine number, so a value shown and saved again stays
// the same; what is no number is told apart.
function test_workspace_flows_canvas_variable_numbers()
{
	$result = ws_flows_canvas_test_node(array('siteDecimal', 'siteNumber', 'siteShown', 'variableShown', 'variableTyped'), <<<'JS'
var FL = { decimal: ',' };
var out = {};
var kept = ['1.125', '-0.5', '1500', '0'];
var typed = ['12,5', '1.500', '1.500,5', '-3', '0', 'many', '', '1234567890123456789'];
function twice(value) { return variableTyped('number', variableShown('number', value)); }
out.comma = typed.map(function (one) { return variableTyped('number', one); });
out.commaTwice = kept.map(twice);
out.shown = variableShown('number', '1.125');
FL.decimal = '.';
out.dot = ['12.5', '1,500', '1.500'].map(function (one) { return variableTyped('number', one); });
out.dotTwice = kept.map(twice);
out.text = [variableTyped('text', '1.500'), variableShown('text', '1.5')];
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('12.5', '1500', '1500.5', '-3', '0', null, null, null), $result['comma']);
	pg_assert_same(array('1.125', '-0.5', '1500', '0'), $result['commaTwice'], 'shown and typed again');
	pg_assert_same('1,125', $result['shown']);
	pg_assert_same(array('12.5', '1500', '1.5'), $result['dot']);
	pg_assert_same(array('1.125', '-0.5', '1500', '0'), $result['dotTwice']);
	pg_assert_same(array('1.500', '1.5'), $result['text'], 'a text stays as typed');
}

// An arm added after another was removed takes a letter no arm goes by: the
// arms B and C were joined by a second C, which stopped the publishing.
function test_workspace_flows_canvas_split_new_arm_name()
{
	$result = ws_flows_canvas_test_node(array('splitLetter', 'splitNewName'), <<<'JS'
function named(names) { return splitNewName(names.map(function (name) { return { name: name, share: 50 }; })); }
console.log(JSON.stringify([named(['A', 'B']), named(['B', 'C']), named(['a', 'Long', 'b']), named(['Long', '']), named(['A', 'B', 'C', 'E'])]));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array('C', 'A', 'C', 'A', 'D'), $result);
}

// A return arrow's count and an arm's share show, once left, the number the
// flow keeps: 99 returns stood in the field while 50 were kept.
function test_workspace_flows_canvas_numbers_shown_as_kept()
{
	$result = ws_flows_canvas_test_node(array('backCount', 'splitFields', 'splitLetter', 'splitNewName', 'splitTotal', 'splitEdgesWithout', 'textInput', 'clamp'), <<<'JS'
var BACK_MAX = 50;
state = { edit: true, graph: { edges: [] } };
function changed() {}
function drawEdges() {}
function refreshNode() {}
function drawSettings() {}
K.lookButton = K.lookButton || function () { return new FakeNode('button'); };
function type(input, value) {
    input.value = value;
    input.listeners.input.forEach(function (fn) { fn(); });
    (input.listeners.change || []).forEach(function (fn) { fn(); });
    return input.value;
}
function find(node, wanted) {
    return node.children.reduce(function (found, child) { return found.concat((child.type === wanted) ? [child] : [], find(child, wanted)); }, []);
}
var edge = { from: 'b', to: 'a', on: 'no', back: 3 };
var out = { back: ['99', '7', '-2'].map(function (value) { return [type(backCount(edge, 'x'), value), edge.back]; }) };
var node = { id: 's', kind: 'split', config: { arms: [{ name: 'A', share: 50 }, { name: 'B', share: 50 }] } };
var box = new FakeNode('div');
splitFields(box, node);
out.share = ['33.5', '150', ''].map(function (value) { return [type(find(box, 'number')[0], value), node.config.arms[0].share]; });
console.log(JSON.stringify(out));
JS
	);

	if (!is_array($result)) {
		return;
	}

	pg_assert_same(array(array('50', 50), array('7', 7), array('', 0)), $result['back']);
	pg_assert_same(array(array('33', 33), array('100', 100), array('0', 0)), $result['share']);
}

// A box a loop ran more than once is shown at its last round, or at the
// round picked, which every box of the loop shares: its row, the values it
// received and the marks follow. The box's last round lets go of the pick.
function test_workspace_flows_canvas_run_rounds()
{
	$result = ws_flows_canvas_test_node(
		array('nodeById', 'stepOf', 'passText', 'runValue', 'pickRound'),
		<<<'JS'
function box(id, kind) { return { id: id, kind: kind, label: '', config: {}, x: 0, y: 0 }; }
function row(id, pass, text) { return { node_id: id, pass: pass, status: 'done', outcome: 'done', result: text, outputs: {} }; }
function nameOf(node) { return node.id; }
function drawRunViews() {}
function stepWord(status) { return status; }
function refocus() {}
var told = [];
function announce(text) { told.push(text); }
state = { rounds: {}, graph: { nodes: [box('each', 'for_each'), box('a', 'notify'), box('b', 'post'), box('w', 'task'), box('c', 'condition')], edges: [
    { from: 'each', to: 'a', on: 'each' }, { from: 'a', to: 'b', on: 'yes' },
    { from: 'w', to: 'c', on: 'done' }, { from: 'c', to: 'w', on: 'no', back: 3 }
] }, run: { id: 9, steps: [row('each', 0, ''), row('a', 1, 'a1'), row('b', 1, 'b1'), row('a', 2, 'a2'), row('b', 2, 'b2'), row('a', 3, 'a3'),
    row('w', 0, 'w0'), row('c', 0, 'c0'), row('w', 1, 'w1'), row('c', 1, 'c1')] } };
function look() {
    return ['a', 'b', 'w', 'c'].map(function (id) { return (stepOf(id) || {}).result || ''; }).join(' ');
}
function read(from, to) { return runValue({ from: from, to: to, token: '{{node.' + from + '.text}}', fallback: '' }).text; }
var out = { keys: ['each', 'a', 'b', 'w', 'c'].map(roundKey), last: look(), a: runRounds('a'), b: runRounds('b'), each: runRounds('each'), w: runRounds('w'),
    text: [passText(nodeById('a'), stepOf('a')), passText(nodeById('w'), stepOf('w')), passText(nodeById('each'), stepOf('each'))] };
pickRound('a', 1, 'x');
out.first = look();
out.firstRead = read('a', 'b');
pickRound('b', 2, 'x');
out.lastOfB = [look(), Object.keys(state.rounds).length];
pickRound('w', 0, 'x');
out.back = [look(), read('w', 'c'), runRounds('c')];
pickRound('w', 1, 'x');
out.off = [look(), Object.keys(state.rounds).length];
state.rounds[roundKey('a')] = 3;
out.unreached = [stepOf('b'), runRounds('b')];
out.told = told[0];
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('', 'each', 'each', 'c>w', 'c>w'), $result['keys'], 'the boxes that run round together share a key');
	pg_assert_same('a3 b2 w1 c1', $result['last'], 'nothing picked: each box at its last round');
	pg_assert_same(array('shown' => 3, 'total' => 3, 'before' => 2, 'after' => null), $result['a']);
	pg_assert_same(array('shown' => 2, 'total' => 3, 'before' => 1, 'after' => null), $result['b'], 'a box the last round has not reached');
	pg_assert_same(null, $result['each'], 'a For each box runs once');
	pg_assert_same(array('shown' => 2, 'total' => 2, 'before' => 0, 'after' => null), $result['w'], 'the passes of a return arrow count from 0');
	pg_assert_same(array('fl_run_round 3 3', 'fl_run_pass 2 4', ''), $result['text']);
	pg_assert_same('a1 b1 w1 c1', $result['first'], 'one pick for the whole loop, the other loop untouched');
	pg_assert_same('a1', $result['firstRead'], 'the value received in that round');
	pg_assert_same(array('a3 b2 w1 c1', 0), $result['lastOfB'], 'its last round follows the run again');
	pg_assert_same('a3 b2 w0 c0', $result['back'][0]);
	pg_assert_same('w0', $result['back'][1], 'the first round of a return arrow reads its own values');
	pg_assert_same(1, $result['back'][2]['after']);
	pg_assert_same(array('a3 b2 w1 c1', 0), $result['off']);
	pg_assert_same(array(null, array('shown' => 3, 'total' => 3, 'before' => 2, 'after' => null)), $result['unreached'], 'a round that did not reach the box says so, with the way back');
	pg_assert_contains('fl_run_round 1 3', $result['told']);
}

// The address of a webhook or web check box on the canvas: its host alone.
function test_workspace_flows_canvas_address_shows_its_host()
{
	$result = ws_flows_canvas_test_node(array('hostOf'), <<<'JS'
console.log(JSON.stringify(['https://example.com/a/b?c=d', 'HTTPS://example.com:8443', 'https://one:two@example.com/a', 'https://example.com?c=d', 'https://example.com#e', 'example.com/a'].map(hostOf)));
JS
	);

	if ($result !== null) {
		pg_assert_same(array_fill(0, 6, 'example.com'), $result);
	}
}
