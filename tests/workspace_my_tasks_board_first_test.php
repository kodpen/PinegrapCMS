<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how My Tasks opens and what its Board's cards do
 * (assets/js/workspace_my_tasks_board.js, startTasks() in workspace.js): the
 * Board until the List is picked, agent channels' tasks shown until switched
 * off, a dropped file taken by a card, a task just made that the list leaves
 * out opened from its toast; and "Start anyway?" asked from every task menu
 * (assets/js/workspace_task_links.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_my_tasks_board_first_source($name)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $name));
}

// Runs a script in Node with the named files loaded over a small window; it
// leaves its answer in out. Null when Node cannot run.
function workspace_my_tasks_board_first_node($files, $script)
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

	$source = "var store = {}, out = null;\n"
		. "global.window = { localStorage: { getItem: function (k) { return (k in store) ? store[k] : null; }, setItem: function (k, v) { store[k] = String(v); } } };\n";

	foreach ($files as $file) {
		$source .= workspace_my_tasks_board_first_source($file) . "\n";
	}

	$source .= $script . "\nPromise.resolve(out).then(function (value) { console.log(JSON.stringify(value)); });\n";
	$file = tempnam(sys_get_temp_dir(), 'pgmtb');
	file_put_contents($file, $source);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $out), true);
	pg_assert_true(($code === 0) && is_array($result), 'the script runs: ' . substr(implode("\n", $out), 0, 400));

	return is_array($result) ? $result : null;
}

function test_workspace_my_tasks_opens_as_the_board_until_the_list_is_picked()
{
	$out = workspace_my_tasks_board_first_node(array('workspace_my_tasks_board.js'), <<<'JS'
function node() { return { classList: { toggle: function () {} }, setAttribute: function () {}, appendChild: function () {}, addEventListener: function (name, press) { this.press = press; } }; }
var made = [];
var h = { t: String, icon: node, el: function () { var n = node(); made.push(n); return n; } };
var B = window.PGWsMyTasksBoard;
var picked = [];
function value() { return B.control(h, function (layout) { picked.push(layout); }).value(); }
out = [value()];
made.filter(function (n) { return n.press; })[0].press();
out.push(store['ws-tasks-layout'], value());
store['ws-tasks-layout'] = 'board';
out.push(value(), picked);
window.localStorage.getItem = function () { throw new Error('blocked'); };
out.push(value());
JS
	);

	if ($out !== null) {
		pg_assert_same(array('board', 'list', 'list', 'board', array('list'), 'board'), $out, 'the Board at first and without storage; a pick is kept');
	}
}

function test_workspace_my_tasks_agent_channels_are_shown_until_switched_off()
{
	$out = workspace_my_tasks_board_first_node(array('workspace_my_tasks_board.js'), <<<'JS'
var B = window.PGWsMyTasksBoard;
out = [B.agents(), B.agents(false), B.agents(), B.agents(true), B.agents()];
window.localStorage.getItem = window.localStorage.setItem = function () { throw new Error('blocked'); };
out.push(B.agents(), B.agents(false));
JS
	);

	if ($out !== null) {
		pg_assert_same(array(true, false, false, true, true, true, false), $out, 'on at first, the choice kept');
	}

	$source = workspace_my_tasks_board_first_source('workspace.js');

	pg_assert_contains("state.agent_channels = on ? 'include' : 'out';\n            taskAgentsAddress(false);", $source, 'a press takes agents=1 out of the address, so a reload keeps "off"');
	// The other screens keep the switch's meaning: off at first, theirs alone.
	pg_assert_contains("var agents = taskAgentsToggle(state.agent_channels === 'only', function (on) {", $source, 'the Planning Board');
	pg_assert_contains("var agents = taskAgentsToggle(state.agents, function (on) {", $source, 'the Work Calendar');
}

// The answer's list rows say what a card waits for and which channel takes
// its files; a card without a row waits for nothing and takes none.
function test_workspace_my_tasks_board_cards_carry_the_rows_blockers_and_channel()
{
	$out = workspace_my_tasks_board_first_node(array('workspace_my_tasks_board.js'), <<<'JS'
var B = window.PGWsMyTasksBoard;
out = [B.withTasks({ columns: [{ items: [{ id: 1 }, { id: 2 }] }, {}] }, [{ id: 1, channel_id: 4, blocked_by: [{ id: 9, number: 'G-9' }] }]).columns[0].items, B.withTasks(null, [])];
JS
	);

	if ($out !== null) {
		pg_assert_same(array(
			array('id' => 1, 'blocked_by' => array(array('id' => 9, 'number' => 'G-9')), 'channel_id' => 4),
			array('id' => 2, 'blocked_by' => array(), 'channel_id' => 0),
		), $out[0]);
		pg_assert_same(null, $out[1], 'no board, none');
	}
}

function test_workspace_my_tasks_board_card_takes_a_dropped_file()
{
	$board = workspace_my_tasks_board_first_source('workspace_board_channel.js');

	pg_assert_contains('files: true,', workspace_my_tasks_board_first_source('workspace_my_tasks_board.js'), 'My Tasks asks for files');
	pg_assert_contains("if ((item.kind === 'task') && takesDrops(self)) {", $board);
	pg_assert_contains("return self.source ? !!self.source.files : (prefs.view === 'board');", $board, 'a Data table\'s board takes none');
	pg_assert_contains('can_post: self.source ? (item.channel_id > 0)', $board, 'a task in no channel has nowhere to post a file');
}

function test_workspace_my_tasks_tells_a_made_task_the_list_leaves_out()
{
	$source = workspace_my_tasks_board_first_source('workspace.js');
	$tell = preg_match('/\n        function tellMade\(tasks\) \{\n.*?\n        \}\n/s', $source, $match) ? $match[0] : '';

	pg_assert_true($tell !== '', 'tellMade() found');
	pg_assert_contains('if (!made || !self.onSaved || !self.onSaved.saysMade) {', $source, 'the drawer leaves the toast to My Tasks');
	pg_assert_contains('self.onSaved(result.task_id, made);', $source);

	$out = workspace_my_tasks_board_first_node(array(), "var madeIds = [], said = [], opened = [];\n"
		. "function load() {}\nfunction t(key) { return key; }\n"
		. "var taskDrawer = { open: function (id) { opened.push(id); } };\n"
		. "function toast(message, kind, action) { said.push([message, action ? action.label : null]); if (action) { action.onClick(); } }\n"
		. $tell
		. "madeIds.push(3, 4); tellMade([{ id: 3 }]); tellMade([]); madeIds.push(5); tellMade();\nout = [said, opened];");

	if ($out !== null) {
		pg_assert_same(array(array(array('task_created', null), array('task_created', 'task_made_open'), array('task_created', 'task_made_open')), array(4, 5)), $out, 'one toast a task; "Open it" only where the list does not hold it');
	}
}

// A menu without the open tasks at hand reads them when "Start work" is
// pressed; a read that fails asks nothing.
function test_workspace_task_start_asks_with_the_blockers_read()
{
	$out = workspace_my_tasks_board_first_node(array('workspace_task_links.js'), <<<'JS'
var L = window.PGWsTaskLinks;
var log = [];
function helpers(answer) {
	return {
		t: function (key, value) { return key + (value ? ':' + value : ''); },
		ask: function (text) { log.push(text); return Promise.resolve(false); },
		api: function (action, data) { log.push([action, data.task_id]); return answer ? Promise.resolve({ task: answer }) : Promise.reject(new Error('x')); }
	};
}
var results = [];
out = L.confirmStart(L.reader(7), helpers({ blocked_by: [{ id: 2, number: 'G-2' }, { id: 3, number: 'G-3' }] })).then(function (yes) {
	results.push(yes);
	return L.confirmStart(L.reader(8), helpers({ blocked_by: [] }));
}).then(function (yes) {
	results.push(yes);
	return L.confirmStart(L.reader(9), helpers(null));
}).then(function (yes) {
	results.push(yes);
	return L.confirmStart([{ id: 2, number: 'G-2' }], helpers(null));
}).then(function (yes) {
	results.push(yes);
	return [results, log];
});
JS
	);

	if ($out !== null) {
		pg_assert_same(array(false, true, true, false), $out[0], 'asked only where the task waits');
		pg_assert_same(array(array('ws_task_get', 7), 'tl_start_confirm:G-2, G-3', array('ws_task_get', 8), array('ws_task_get', 9), 'tl_start_confirm:G-2'), $out[1]);
	}
}

function test_workspace_task_start_asks_from_every_card_menu()
{
	$source = workspace_my_tasks_board_first_source('workspace.js');

	pg_assert_contains('k.taskMenu(window.PGWsMyTasks.parts.menuTask(item), reload,', workspace_my_tasks_board_first_source('workspace_board_channel.js'), 'a channel\'s Board card');
	pg_assert_contains('taskMenu(window.PGWsMyTasks.parts.menuTask(item, item.blocked_by), load, extra);', $source, 'a card of My Tasks\' Board');
	pg_assert_contains("return taskMenu(window.PGWsMyTasks.parts.menuTask({\n                    id: parseInt(card.getAttribute('data-ws-task-card'), 10),", $source, 'a task card in the conversation');
	pg_assert_contains('taskMenu(window.PGWsMyTasks.parts.menuTask({ id: task.id,', $source, 'a bar of the Planning Board');
	pg_assert_contains('blocked_by: blockers || (window.PGWsTaskLinks ? window.PGWsTaskLinks.reader(item.id) : [])', workspace_my_tasks_board_first_source('workspace_my_tasks.js'), 'read once a start is pressed where the menu has none');
}
