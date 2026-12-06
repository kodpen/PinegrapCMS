<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel Data table's card in the conversation
 * (assets/js/workspace_table_card.js): the table screen's addresses the
 * card opens, which menu items a reader gets, the "+N columns" words, the
 * foot's words, the status chip's colour, and the hooks in workspace.js,
 * the bundle lists and the strings. The Node parts are skipped where Node
 * cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of a file under pinegrap/, '' when it is not there.
function workspace_table_card_js_test_source($name = 'assets/js/workspace_table_card.js')
{
	$file = PG_FUNCTIONS_DIR . '/' . $name;

	return is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';
}

// One "function name(" of the card's script up to the closing brace at its
// own indent; '' when it is not there.
function workspace_table_card_js_test_function($name)
{
	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', workspace_table_card_js_test_source(), $match) ? $match[0] : '';
}

// Runs a script with Node and answers what it printed as JSON; null without
// Node.
function workspace_table_card_js_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgtcjs');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

// A t() that names the key and its values, as the tests read the words.
function workspace_table_card_js_test_t()
{
	return 'function t(key) { var rest = Array.prototype.slice.call(arguments, 1); return rest.length ? key + "(" + rest.join(",") + ")" : key; }' . "\n";
}

function test_workspace_table_card_js_urls_and_menu()
{
	$url = workspace_table_card_js_test_function('tableUrl');
	$menu = workspace_table_card_js_test_function('menuItems') . workspace_table_card_js_test_function('mayAddRow');

	pg_assert_true($url !== '' && $menu !== '' && strpos($menu, 'function mayAddRow') !== false, 'tableUrl() and menuItems() are in the card\'s script');

	$result = workspace_table_card_js_test_node($url . $menu . '
var card = { url: "/pg/workspace_wtables.php?id=7", state: "live", can_write: true, columns: [{ id: 1, name: "Name", type: "text" }] };
console.log(JSON.stringify({
	open: tableUrl(card, "open"),
	newRow: tableUrl(card, "new_row"),
	download: tableUrl(card, "download"),
	bin: tableUrl(card, "bin"),
	none: tableUrl({ url: "" }, "open"),
	writer: menuItems(card),
	reader: menuItems({ state: "live", can_write: false, columns: card.columns }),
	noColumns: menuItems({ state: "live", can_write: true, columns: [] }),
	binned: menuItems({ state: "binned", can_write: false, can_restore: true }),
	gone: menuItems({ state: "gone" }),
	nothing: menuItems(null)
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same('/pg/workspace_wtables.php?id=7', $result['open'], 'Open goes to the table\'s screen');
	pg_assert_same('/pg/workspace_wtables.php?id=7#ws-wt-row-form', $result['newRow'], 'New row opens the screen\'s row drawer empty');
	pg_assert_same('/pg/workspace_wtables.php?id=7&download=xlsx', $result['download'], 'Download as Excel is the screen\'s export');
	pg_assert_same('/pg/workspace_wtables.php?view=deleted', $result['bin'], 'Restore leads to Deleted tables');
	pg_assert_same('', $result['none'], 'no address, nothing to open');
	pg_assert_same(array('open', 'new_row', 'download', 'copy'), $result['writer'], 'a writer gets the drawing\'s four items in order');
	pg_assert_same(array('open', 'download', 'copy'), $result['reader'], 'a reader gets no New row');
	pg_assert_same(array('open', 'download', 'copy'), $result['noColumns'], 'a table with no column has no row drawer, so no New row');
	pg_assert_same(array(), $result['binned'], 'a binned table has no menu');
	pg_assert_same(array(), $result['gone'], 'a deleted table has no menu');
	pg_assert_same(array(), $result['nothing'], 'no card, no menu');
}

function test_workspace_table_card_js_words()
{
	$more = workspace_table_card_js_test_function('moreColumns');
	$ago = workspace_table_card_js_test_function('agoWords');
	$foot = workspace_table_card_js_test_function('footWords');
	$chip = workspace_table_card_js_test_function('chipColor');

	pg_assert_true($more !== '' && $ago !== '' && $foot !== '' && $chip !== '', 'the word helpers are in the card\'s script');

	$result = workspace_table_card_js_test_node(workspace_table_card_js_test_t() . $more . $ago . $foot . $chip . '
var now = 1000000;
var day = function (seconds) { return "day" + seconds; };
console.log(JSON.stringify({
	moreNone: moreColumns({ more_columns: 0 }, t),
	moreOne: moreColumns({ more_columns: 1 }, t),
	moreThree: moreColumns({ more_columns: 3 }, t),
	justNow: agoWords(now - 30, now, t, day),
	minute: agoWords(now - 60, now, t, day),
	minutes: agoWords(now - 300, now, t, day),
	hours: agoWords(now - 7200, now, t, day),
	days: agoWords(now - 3 * 86400, now, t, day),
	older: agoWords(now - 8 * 86400, now, t, day),
	never: agoWords(0, now, t, day),
	foot: footWords({ row_count: 14, changed_by: { id: 3, name: "Ayşe" }, changed_at: now - 300 }, t, now, day),
	footOne: footWords({ row_count: 1, changed_by: null, changed_at: 0 }, t, now, day),
	footEmpty: footWords({ row_count: 0, changed_at: now }, t, now, day),
	chip: chipColor("#1a2B3c"),
	chipBad: chipColor("red; background: url(x)"),
	chipNone: chipColor("")
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same('', $result['moreNone'], 'four columns or fewer say nothing more');
	pg_assert_same('tc_more_column(1)', $result['moreOne'], 'one hidden column in the singular');
	pg_assert_same('tc_more_columns(3)', $result['moreThree'], 'three hidden columns as "+3 columns"');
	pg_assert_same('tc_just_now', $result['justNow'], 'under a minute is just now');
	pg_assert_same('tc_minute_ago(1)', $result['minute'], 'one minute in the singular');
	pg_assert_same('tc_minutes_ago(5)', $result['minutes'], 'minutes');
	pg_assert_same('tc_hours_ago(2)', $result['hours'], 'hours');
	pg_assert_same('tc_days_ago(3)', $result['days'], 'days');
	pg_assert_same('day' . (1000000 - 8 * 86400), $result['older'], 'past a week, the date');
	pg_assert_same('', $result['never'], 'no moment, no words');
	pg_assert_same(array('tc_rows(14)', 'tc_changed_by(Ayşe)', 'tc_minutes_ago(5)'), $result['foot'], 'the foot: rows, who changed it, when');
	pg_assert_same(array('tc_row(1)'), $result['footOne'], 'one row, nobody named, no time');
	pg_assert_same(array('tc_rows(0)', 'tc_just_now'), $result['footEmpty'], 'an empty table still counts its rows');
	pg_assert_same('#1a2B3c', $result['chip'], 'a hex colour colours the chip');
	pg_assert_same('', $result['chipBad'], 'anything else is never written into a style');
	pg_assert_same('', $result['chipNone'], 'no colour, the grey chip');
}

function test_workspace_table_card_js_wiring()
{
	$workspace = workspace_table_card_js_test_source('assets/js/workspace.js');
	$list = workspace_table_card_js_test_source('includes/asset_lists/js/workspace.txt');
	$css = workspace_table_card_js_test_source('includes/asset_lists/css/backend.txt');
	$strings = workspace_table_card_js_test_source('includes/workspace/wtable_card.php');
	$script = workspace_table_card_js_test_source();

	pg_assert_true(strpos($list, "assets/js/workspace_table_card.js\n") !== false, 'the card\'s script is a source of the workspace bundle');
	pg_assert_true(strpos($list, 'workspace_table_card.js') < strpos($list, "assets/js/workspace.js\n"), 'and comes before workspace.js');
	pg_assert_true(strpos($css, 'assets/css/backend_ws_table_card.src.css') !== false, 'its rules are a source of backend.min.css');
	pg_assert_true(strpos($workspace, 'message.table_card && window.PGWsTableCard') !== false, 'a message with a table card draws it');
	pg_assert_true(strpos($workspace, 'window.PGWsTableCard.card(window.PGWsKit, card,') !== false, 'tableCardNode() calls the card with the kit');
	pg_assert_true(strpos($script, "kit.el('div', 'pg-card ws-tc-card')") !== false, 'the card is look A\'s plain card');
	pg_assert_true(strpos($script, 'btn btn-') === false, 'no Bootstrap buttons in the card');

	foreach (array('tc_open', 'tc_menu', 'tc_new_row', 'tc_download', 'tc_copy_link', 'tc_restore', 'tc_empty', 'tc_binned', 'tc_gone', 'tc_rows_region', 'tc_more_column', 'tc_more_columns', 'tc_row', 'tc_rows', 'tc_changed_by', 'tc_just_now', 'tc_minute_ago', 'tc_minutes_ago', 'tc_hour_ago', 'tc_hours_ago', 'tc_day_ago', 'tc_days_ago') as $key) {
		pg_assert_true(strpos($strings, "'" . $key . "'") !== false, 'the string ' . $key . ' is given to the script');
	}

	if (function_exists('ws_wtable_card_js_strings')) {
		$given = ws_wtable_card_js_strings();
		pg_assert_true(strpos((string) $given['tc_rows'], '{1}') !== false, 'the row count is a hole the script fills');
	}
}
