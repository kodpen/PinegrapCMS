<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Add a table" window of the writing box's Insert menu
 * (assets/js/workspace_table_window.js): which choice cards a box offers,
 * the foot button's word, when "Add sample rows" shows, the name a
 * starter fills, where a refusal is written, and the hooks in
 * workspace.js, the bundle list, the strings and the config. The Node
 * parts are skipped where Node cannot run.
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
function workspace_table_window_js_test_source($name = 'assets/js/workspace_table_window.js')
{
	$file = PG_FUNCTIONS_DIR . '/' . $name;

	return is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';
}

// One "function name(" of the window's script up to the closing brace at
// its own indent; '' when it is not there.
function workspace_table_window_js_test_function($name)
{
	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', workspace_table_window_js_test_source(), $match) ? $match[0] : '';
}

// Runs a script with Node and answers what it printed as JSON; null without
// Node.
function workspace_table_window_js_test_node($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgtwjs');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_workspace_table_window_js_choices()
{
	$code = '';

	foreach (array('choiceKeys', 'mainWord', 'samplesShown', 'nameAfterStarter', 'refusalField') as $name) {
		$part = workspace_table_window_js_test_function($name);
		pg_assert_true($part !== '', $name . '() is in the window\'s script');
		$code .= $part;
	}

	$result = workspace_table_window_js_test_node($code . '
var starters = [{ key: "contacts", name: "Contact pipeline", samples: true }, { key: "plain", name: "Plain", samples: false }];
console.log(JSON.stringify({
	channel: choiceKeys({ channel: true, excel: true }),
	direct: choiceKeys({ channel: false, excel: false }),
	noOffice: choiceKeys({ channel: true, excel: false }),
	none: choiceKeys(null),
	words: [mainWord("channel"), mainWord("small"), mainWord("excel")],
	samplesStarter: samplesShown(starters, "contacts"),
	samplesNone: samplesShown(starters, "plain"),
	samplesEmpty: samplesShown(starters, ""),
	samplesNoList: samplesShown(null, "contacts"),
	fillEmpty: nameAfterStarter("", starters, "", "contacts"),
	keepWritten: nameAfterStarter("Leads", starters, "", "contacts"),
	swapStarter: nameAfterStarter("Contact pipeline", starters, "contacts", "plain"),
	backToEmpty: nameAfterStarter("Contact pipeline", starters, "contacts", ""),
	spaces: nameAfterStarter("   ", starters, "", "plain"),
	fields: [refusalField("name"), refusalField("starter"), refusalField("channel_id"), refusalField("")]
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('channel', 'small', 'excel'), $result['channel'], 'a channel offers the three cards in the drawing\'s order');
	pg_assert_same(array('small'), $result['direct'], 'a direct message has no Channel table card and the small table is chosen');
	pg_assert_same(array('channel', 'small'), $result['noOffice'], 'no Excel card where no Office file may be posted');
	pg_assert_same(array('small'), $result['none'], 'nothing known: the small table only');
	pg_assert_same(array('tw_create_table', 'tw_insert', 'tw_create_file'), $result['words'], 'the foot\'s word follows the choice');
	pg_assert_true($result['samplesStarter'] === true, 'Add sample rows shows for a starter that has them');
	pg_assert_true($result['samplesNone'] === false && $result['samplesEmpty'] === false && $result['samplesNoList'] === false, 'and not for an empty table or a starter without rows');
	pg_assert_same('Contact pipeline', $result['fillEmpty'], 'an empty name takes the starter\'s');
	pg_assert_same('Leads', $result['keepWritten'], 'a written name stays');
	pg_assert_same('Plain', $result['swapStarter'], 'the old starter\'s name gives way to the new one\'s');
	pg_assert_same('', $result['backToEmpty'], 'back to an empty table, the starter\'s name goes');
	pg_assert_same('Plain', $result['spaces'], 'a name of spaces counts as empty');
	pg_assert_same(array('name', 'starter', 'name', 'name'), $result['fields'], 'a refusal is written under Start with or else under Name');
}

function test_workspace_table_window_js_wiring()
{
	$workspace = workspace_table_window_js_test_source('assets/js/workspace.js');
	$list = workspace_table_window_js_test_source('includes/asset_lists/js/workspace.txt');
	$php = workspace_table_window_js_test_source('includes/workspace/wtable_card.php');
	$screen = workspace_table_window_js_test_source('includes/workspace/screen.php');
	$script = workspace_table_window_js_test_source();

	pg_assert_true(strpos($list, "assets/js/workspace_table_window.js\n") !== false, 'the window\'s script is a source of the workspace bundle');
	pg_assert_true(strpos($list, 'workspace_table_window.js') < strpos($list, "assets/js/workspace.js\n"), 'and comes before workspace.js');
	pg_assert_true(strpos($workspace, "label: t('insert_table'), action: function () { self.tableWindow(officeHere); }") !== false, 'Insert\'s Table opens the window');
	pg_assert_true(strpos($workspace, 'window.PGWsTableWindow.open(window.PGWsKit,') !== false, 'tableWindow() opens it with the kit');
	pg_assert_true(strpos($workspace, "self.newOfficeFile('xlsx')") !== false, 'Excel file is today\'s new .xlsx');
	pg_assert_true(strpos($workspace, 'tablePicker') === false, 'the floating size picker is gone: the window holds it');
	pg_assert_true(strpos($script, "kit.api('ws_wtable_channel_new'") !== false, 'Channel table ends in the action that makes the table and its card');
	pg_assert_true(strpos($script, 'pg-start pg-start-choice') !== false, 'the choices are look A\'s choice cards');
	pg_assert_true(strpos($script, 'btn btn-') === false && strpos($script, 'form-text') === false, 'no Bootstrap buttons or old fields in the window');
	pg_assert_true(strpos($script, 'drawer drawer-bottom') !== false, 'a sheet from the bottom on a phone');
	pg_assert_true(strpos($screen, "'table_window' => function_exists('ws_wtable_window_js_config')") !== false, 'the config reaches the screen');
	pg_assert_true(strpos($screen, 'ws_wtable_window_js_strings()') !== false, 'and the strings do');

	foreach (array('tw_title', 'tw_channel', 'tw_channel_help', 'tw_small', 'tw_small_help', 'tw_excel', 'tw_excel_help', 'tw_name', 'tw_name_needed', 'tw_start_with', 'tw_empty_table', 'tw_samples', 'tw_create_table', 'tw_insert', 'tw_create_file') as $key) {
		pg_assert_true(strpos($php, "'" . $key . "'") !== false, 'the string ' . $key . ' is given to the script');
		pg_assert_true(strpos($script, "'" . $key . "'") !== false || strpos($script, "'tw_' + key") !== false, 'the script reads ' . $key);
	}
}

// Board T3: the paperclip holds files only, and a channel's table made in
// Data gets its card from the "⋯" menu of its screen.
function test_workspace_table_window_js_paperclip_files_only()
{
	$workspace = workspace_table_window_js_test_source('assets/js/workspace.js');
	$screen = workspace_table_window_js_test_source('workspace_wtables.php');
	$from = strpos($workspace, "var attach = button('pg-icon-button pg-icon-button-sm', '', 'bi-paperclip'");
	pg_assert_true($from !== false, 'the paperclip is in workspace.js');
	$attach = substr($workspace, $from, strpos($workspace, 'parts.push(attach);', $from) - $from);

	pg_assert_true(strpos($attach, "t('lib_from_device')") !== false && strpos($attach, "t('lib_from_manager')") !== false, 'From this device and From the file manager');
	pg_assert_same(2, substr_count($attach, '{ icon: '), 'and nothing else');

	foreach (array('cn_write', 'file_new_sheet', 'file_new_doc', 'newOfficeFile') as $gone) {
		pg_assert_true(strpos($attach, $gone) === false, $gone . ' is no longer under the paperclip');
	}

	pg_assert_true(strpos($screen, "'label' => lang('Show in the channel')") !== false, 'the table screen\'s menu offers Show in the channel');
	pg_assert_true(strpos($screen, "if (\$workspace_on && ws_wtable_card_post_check(\$viewer, \$table)['ok']) {") !== false, 'only where a card may be posted');
	pg_assert_true(strpos($screen, "case 'card_post':\n            // A channel's table that has no card posts one in its channel\n            // (wtable_card.php); the screen stays on the table.\n            \$result = ws_wtable_card_post(\$viewer, \$table);") !== false, 'and posts it through ws_wtable_card_post()');
}

// Enter in Name while "Create the table" is on its way sent the action a
// second time: two channel tables, each with its card.
function test_workspace_table_window_js_create_once_while_busy()
{
	$open = workspace_table_window_js_test_function('open');
	pg_assert_true($open !== '', 'open() is in the window\'s script');
	$from = strpos($open, 'function createTable() {');
	pg_assert_true($from !== false, 'createTable() is in open()');
	$create = substr($open, $from, strpos($open, "kit.api('ws_wtable_channel_new'", $from) - $from);

	pg_assert_true(preg_match('/function createTable\(\) \{\n(\s+\/\/[^\n]*\n)*\s+if \(main\.disabled\) \{\n\s+return;\n\s+\}/', $create) === 1, 'a create already on its way is not sent again (Enter in Name, the button)');
	pg_assert_true(strpos($create, 'busy(main, true);') !== false, 'the button is busy while the action runs');
}

// A double click on a size, on Insert or on "Create the file" closed the
// window twice and ran its result twice: two tables in the message, two
// .xlsx files posted.
function test_workspace_table_window_js_result_once()
{
	$code = workspace_table_window_js_test_function('firstOnly');
	pg_assert_true($code !== '', 'firstOnly() is in the window\'s script');

	$result = workspace_table_window_js_test_node($code . '
var runs = [];
var once = firstOnly(function (a, b) { runs.push(a + "x" + b); return "ran"; });
var first = once(2, 3);
var second = once(4, 5);
console.log(JSON.stringify({ runs: runs, first: first, second: second === undefined }));');

	if ($result !== null) {
		pg_assert_same(array('2x3'), $result['runs'], 'the wrapped function runs on the first call only, with its arguments');
		pg_assert_true($result['first'] === 'ran' && $result['second'], 'the first call answers what it answered, a later one nothing');
	}

	$open = workspace_table_window_js_test_function('open');
	pg_assert_true(strpos($open, 'var closeThen = firstOnly(function (next) {') !== false, 'the window is closed, and its result run, once');
}

// Cancel while "Create the table" was on its way: a refusal was written
// under Name in the window already removed, so the person was never told
// that no table was made.
function test_workspace_table_window_js_refusal_after_close()
{
	$code = workspace_table_window_js_test_function('refusalField') . workspace_table_window_js_test_function('refusalPlace');
	pg_assert_true(strpos($code, 'function refusalPlace(') !== false, 'refusalPlace() is in the window\'s script');

	$result = workspace_table_window_js_test_node($code . '
console.log(JSON.stringify({
	open: refusalPlace(true, { message: "Too long", field: "name" }),
	starter: refusalPlace(true, { message: "Choose", field: "starter" }),
	closed: refusalPlace(false, { message: "This channel has 500 tables", field: "channel_id" }),
	bare: refusalPlace(true, null),
	noMessage: refusalPlace(true, { field: "name" })
}));');

	if ($result !== null) {
		pg_assert_same('name', $result['open'], 'an open window writes the refusal under its field');
		pg_assert_same('starter', $result['starter'], 'a starter\'s under Start with');
		pg_assert_same('', $result['closed'], 'a window already closed leaves it to the page\'s message');
		pg_assert_same('', $result['bare'], 'so does a failure with no words');
		pg_assert_same('', $result['noMessage'], 'or one with no message');
	}

	$open = workspace_table_window_js_test_function('open');
	pg_assert_true(strpos($open, 'var place = refusalPlace(shown, error);') !== false, 'the action\'s failure goes where refusalPlace() says');
	pg_assert_true((bool) preg_match("/pgUI\\[win\\.kind\\]\\.on\\(win\\.node, 'hide', function \\(event\\) \\{.*?return;\\s*\\}\\s*shown = false;\\s*\\}\\);/s", $open), 'the window knows once it is closing, past the unsaved question');
}
