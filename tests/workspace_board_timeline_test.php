<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Board tab's "Timeline" view: the pure parts of
 * assets/js/workspace_board_timeline.js run in Node (the scale's day and
 * week widths, the 8 px minimum bar, the rows grouped by column, the
 * "starts too early" rule, the phone list's weeks), the links the board
 * puts on its cards (ws_channel_board_with_links()) and the third view in
 * the toolbar.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board.php');

// Runs `$code` in Node with window.PGWsTimeline loaded as T; its `out`
// comes back decoded. Null when Node cannot run.
function workspace_board_timeline_node($code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$script = "var window = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_timeline.js') . "\n"
		. "var T = window.PGWsTimeline, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$file = @tempnam(sys_get_temp_dir(), 'pgtl');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_board_timeline_scale_widths()
{
	$out = workspace_board_timeline_node("out = [T.dayWidth('week'), T.dayWidth('month'), Math.round(T.dayWidth('quarter') * 7), T.dayWidth('nonsense'), T.scaleOf('year')];");

	if ($out === null) {
		return;
	}

	pg_assert_same(array(75, 30, 80, 30, 'month'), $out, 'a day is 75 px on Week, 30 on Month; a week 80 on Quarter; an unknown scale is Month');
}

function test_workspace_board_timeline_bar_box()
{
	$code = "var d = T.dayNumber('2026-11-25');\n"
		. "out = [T.barBox({ start: d, end: d + 3 }, d, 30), T.barBox({ start: d, end: d }, d, 80 / 7), T.MIN_BAR];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('left' => 2, 'width' => 116), $out[0], 'four days of 30 px: 2 px free at both ends');
	pg_assert_same(8, $out[1]['width'], 'a one-day bar on Quarter is drawn 8 px wide');
	pg_assert_same(8, $out[2], 'the minimum is 8 px');
}

function test_workspace_board_timeline_span_and_week()
{
	$code = "out = [T.span({ start_date: '2026-11-25', due_date: '2026-11-28' }), T.span({ due_date: '2026-11-30' }), T.span({ start_date: '2026-11-24', due_date: null }), T.span({ due_date: '0000-00-00' }),\n"
		. "T.weekStart(T.dayNumber('2026-11-26')) === T.dayNumber('2026-11-23'), T.weekStart(T.dayNumber('2026-11-23')) === T.dayNumber('2026-11-23'), T.weekStart(T.dayNumber('2026-11-29')) === T.dayNumber('2026-11-23')];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(false, $out[0]['one'], 'both dates: a bar');
	pg_assert_same(3, $out[0]['end'] - $out[0]['start'], 'from start to due');
	pg_assert_same(true, $out[1]['one'], 'a due date alone: a diamond');
	pg_assert_same($out[1]['start'], $out[1]['end'], 'on that day');
	pg_assert_same(true, $out[2]['one'], 'a start date alone: a diamond');
	pg_assert_same(null, $out[3], 'a 0000-00-00 date is none');
	pg_assert_same(array(true, true, true), array_slice($out, 4), 'a week starts on Monday, Sunday belongs to it');
}

function test_workspace_board_timeline_rows_by_column()
{
	$code = "var cols = [\n"
		. "  { key: 'todo', items: [{ id: 3, due_date: '2026-12-01' }, { id: 1, start_date: '2026-11-25', due_date: '2026-11-28' }, { id: 2 }] },\n"
		. "  { key: 'doing', items: [{ id: 5 }] },\n"
		. "  { key: 'waiting', items: [{ id: 6, start_date: '2026-11-20', due_date: '2026-11-30' }, { id: 4, start_date: '2026-11-20', due_date: '2026-11-22' }] }\n"
		. "];\n"
		. "var r = T.rows(cols);\n"
		. "out = { groups: r.groups.map(function (g) { return [g.column.key, g.rows.map(function (x) { return x.item.id; })]; }), undated: r.undated.map(function (x) { return [x.column.key, x.item.id]; }) };";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('todo', array(1, 3)), array('waiting', array(4, 6))), $out['groups'], 'a group a column with dated tasks, by start then due; a column without one is left out');
	pg_assert_same(array(array('todo', 2), array('doing', 5)), $out['undated'], 'the tasks without a date wait apart, in the columns\' order');
}

function test_workspace_board_timeline_starts_too_early()
{
	$code = "var by = {\n"
		. "  138: { id: 138, start_date: '2026-11-20', due_date: '2026-11-27' },\n"
		. "  150: { id: 150, due_date: '2026-11-30' }\n"
		. "};\n"
		. "out = [\n"
		. "  !!T.tooEarly({ start_date: '2026-11-24', due_date: '2026-12-01', blocked_by: [138] }, by),\n"
		. "  !!T.tooEarly({ start_date: '2026-11-27', due_date: '2026-12-01', blocked_by: [138] }, by),\n"
		. "  !!T.tooEarly({ start_date: '2026-11-28', due_date: '2026-12-01', blocked_by: [138] }, by),\n"
		. "  !!T.tooEarly({ start_date: '2026-11-24', due_date: '2026-12-01', blocked_by: [999] }, by),\n"
		. "  !!T.tooEarly({ due_date: '2026-11-30', blocked_by: [150] }, by),\n"
		. "  !!T.tooEarly({ blocked_by: [138] }, by)\n"
		. "];";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, true, false), $out, 'starting on or before the due day of the task waited for is too early; a task not on the board or no date is not');
}

function test_workspace_board_timeline_phone_weeks()
{
	// Today Thursday 26 November 2026.
	$code = "var today = T.dayNumber('2026-11-26');\n"
		. "function e(id, s, d, open) { var item = { id: id, start_date: s, due_date: d, open: open !== false }; return { item: item, span: T.span(item) }; }\n"
		. "var w = T.weeks([e(1, '2026-11-25', '2026-11-28'), e(2, null, '2026-12-01'), e(3, '2026-11-14', '2026-11-24'), e(4, '2026-11-10', '2026-11-18', false), e(5, '2026-12-08', null), e(6, '2026-11-20', '2026-11-26')], today);\n"
		. "out = w.map(function (x) { return [x.kind, x.rows.map(function (r) { return r.item.id; })]; });";
	$out = workspace_board_timeline_node($code);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('last', array(4)),
		array('this', array(3, 6, 1)),
		array('next', array(2)),
		array('', array(5)),
	), $out, 'by the week of the due date (the start without one); a late open task in this week, a finished one in its own; weeks in time order');
}

function test_workspace_board_timeline_links_on_cards()
{
	$columns = array(
		array('key' => 'todo', 'items' => array(array('id' => 1), array('id' => 2))),
		array('key' => 'doing', 'items' => array(array('id' => 3))),
	);
	$links = array(
		1 => array('blocked_by' => array(), 'blocks' => array(3)),
		2 => array('blocked_by' => array(77), 'blocks' => array()),
		3 => array('blocked_by' => array(1, 77), 'blocks' => array()),
	);
	$out = ws_channel_board_with_links($columns, $links);

	pg_assert_same(array(), $out[0]['items'][0]['blocked_by'], 'a task waiting for nothing');
	pg_assert_same(array(), $out[0]['items'][1]['blocked_by'], 'a task waited for that is not on the board draws no arrow');
	pg_assert_same(array(1), $out[1]['items'][0]['blocked_by'], 'only the tasks on the board are kept');

	$card = ws_channel_board_task_card(array('id' => 9, 'number' => 'T-9', 'title' => 'x', 'status' => 'todo', 'status_label' => 'To do', 'priority' => 'normal', 'open' => true, 'start_date' => '2026-11-25', 'due_date' => '2026-11-28'), '2026-11-26', array());

	pg_assert_same('2026-11-25', $card['start_date'], 'the card carries its start date for the bar');
}

function test_workspace_board_timeline_toolbar()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/workspace_board_channel.txt');
	$strings = ws_channel_board_js_strings();

	pg_assert_true(strpos($js, "['timeline', t('cb_view_timeline')]") !== false, 'the Segmented control holds a third view');
	pg_assert_true(strpos($js, "VIEWS = ['board', 'list', 'timeline']") !== false, 'the kept view may be Timeline');
	pg_assert_true(strpos($js, "SCALE_KEY = 'ws-board-scale'") !== false, 'the scale is kept per browser');
	pg_assert_true(strpos($list, "workspace_board_timeline.js\nassets/js/workspace_board_channel.js") !== false, 'the timeline script is bundled before the board');

	foreach (array('cb_view_timeline', 'cb_tl_scale_week', 'cb_tl_scale_month', 'cb_tl_scale_quarter', 'cb_tl_no_date', 'cb_tl_empty', 'cb_tl_early', 'cb_tl_week_this') as $key) {
		pg_assert_true(isset($strings[$key]), 'the board has the word ' . $key);
	}
}
