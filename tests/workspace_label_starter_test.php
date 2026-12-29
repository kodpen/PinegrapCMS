<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the first labels offered while a channel and the team have none
 * (includes/workspace/labels.php, assets/js/workspace_task_labels.js): the
 * set's names and tones, when it is offered, which chips are still missing,
 * which line the picker says under its search, and the places that draw it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');

// Runs `$code` in Node with window.PGWsTaskLabels loaded as L; its `out`
// comes back decoded. Null when Node cannot run.
function workspace_label_starter_node($code)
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

	$script = "var window = {}, document = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_labels.js') . "\n"
		. "var L = window.PGWsTaskLabels, out = null;\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';

	$file = @tempnam(sys_get_temp_dir(), 'pglb');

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

function test_workspace_label_starter_set()
{
	pg_assert_same(array(
		array('name' => 'Design', 'tone' => 'blue'),
		array('name' => 'Content', 'tone' => 'violet'),
		array('name' => 'Store', 'tone' => 'green'),
		array('name' => 'Customer', 'tone' => 'amber'),
		array('name' => 'Idea', 'tone' => 'teal'),
		array('name' => 'Problem', 'tone' => 'rose'),
	), ws_label_starter_set(), 'six names in the panel\'s language, each with its tone');

	foreach (ws_label_starter_set() as $item) {
		pg_assert_true(in_array($item['tone'], ws_label_tones(), true), $item['name'] . ' wears one of the eight tones');
	}
}

function test_workspace_label_starter_offered()
{
	pg_assert_true(ws_label_starter_offered(0, true), 'no label at all, and the reader may make one: offered');
	pg_assert_true(!ws_label_starter_offered(0, false), 'who may not make a label is not offered the set');
	pg_assert_true(!ws_label_starter_offered(1, true), 'one label, archived ones counted, and the picker is today\'s');
}

function test_workspace_label_starter_left()
{
	$out = workspace_label_starter_node(
		"var set = [{ name: 'Design', tone: 'blue' }, { name: 'Content', tone: 'violet' }, { name: 'Store', tone: 'green' }];\n"
		. "out = [\n"
		. "  L.starterLeft(set, { team: [], channel: [] }).map(function (i) { return i.name; }),\n"
		. "  L.starterLeft(set, { team: [], channel: [{ id: 4, name: 'design' }] }).map(function (i) { return i.name; }),\n"
		. "  L.starterLeft(set, { team: [{ id: 5, name: 'Store' }], channel: [{ id: 4, name: 'Design' }, { id: 6, name: 'Content' }] }).length,\n"
		. "  L.starterLeft(null, { team: [], channel: [] }).length\n"
		. "];"
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Design', 'Content', 'Store'), $out[0], 'nothing made yet: the whole set');
	pg_assert_same(array('Content', 'Store'), $out[1], 'a chip made leaves the set, case not counted');
	pg_assert_same(0, $out[2], 'all made: the set is gone');
	pg_assert_same(0, $out[3], 'no set: nothing to offer');
}

function test_workspace_label_starter_empty_line()
{
	$out = workspace_label_starter_node(
		"var set = [{ name: 'Design', tone: 'blue' }];\n"
		. "out = [\n"
		. "  L.emptyLine({ empty: true }, set, ''),\n"
		. "  L.emptyLine({ empty: true }, [], ''),\n"
		. "  L.emptyLine({ empty: false }, [], ''),\n"
		. "  L.emptyLine({ empty: true }, set, 'Des'),\n"
		. "  L.emptyLine({ empty: false }, set, '')\n"
		. "];"
	);

	if ($out === null) {
		return;
	}

	pg_assert_same('start', $out[0], 'no label and the set offered: "No labels yet. Start with these:"');
	pg_assert_same('none_yet', $out[1], 'who may not make labels: "No labels yet." alone');
	pg_assert_same('nothing', $out[2], 'labels exist but none shown: today\'s "No label matches."');
	pg_assert_same('nothing', $out[3], 'a typed search is today\'s picker');
	pg_assert_same('start', $out[4], 'the set kept while the picker stays open, after the first chip');
}

function test_workspace_label_starter_places()
{
	$labels = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');
	$script = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_labels.js');
	$board = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');

	pg_assert_true(strpos($labels, "'starter'") !== false, 'ws_labels hands the set to the picker');
	pg_assert_true(strpos($script, "'ws_label_save'") !== false, 'a chip is made with ws_label_save');
	pg_assert_true(strpos($script, "scope: 'channel'") !== false, 'a chip is made in the channel');
	pg_assert_true(strpos($board, 'PGWsTaskLabels.makeButton(') !== false, '"By label" with no label offers "Make labels"');

	foreach (array('lb_start', 'lb_none_yet', 'lb_add_all', 'lb_make_labels') as $key) {
		pg_assert_true(strpos($labels, "'" . $key . "'") !== false, $key . ' is among the labels\' words (ws_labels_js_strings())');
	}
}

// A press after a failed one makes only the labels still missing: the
// store refuses a name the channel holds, so a press that sent the made
// ones again could never finish the set.
function test_workspace_label_starter_retry_skips_made()
{
	$out = workspace_label_starter_node(
		"var sent = [];\n"
		. "var h = { api: function (action, data) {\n"
		. "  if (action === 'ws_labels') { return Promise.resolve({ team: [], channel: [{ id: 1, name: 'Design' }] }); }\n"
		. "  sent.push(data.name);\n"
		. "  return Promise.resolve({ label: { id: 2, name: data.name } });\n"
		. "} };\n"
		. "var print = console.log; console.log = function () {};\n"
		. "L.makeStarter(h, 7, [{ name: 'Design', tone: 'blue' }, { name: 'Content', tone: 'violet' }]).then(function (made) {\n"
		. "  print(JSON.stringify({ sent: sent, made: made && made.name }));\n"
		. "});"
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('sent' => array('Content'), 'made' => 'Content'), $out, 'a label the channel holds is not sent again');
}

// A label a colleague put on the task while it was open was lost when the
// picker sent the whole set it knew.
function test_workspace_label_picker_sends_what_changed()
{
	$out = workspace_label_starter_node("out = L.moved ? [L.moved([1, 2], [1, 2, 3]), L.moved([1, 2], [2]), L.moved([], [4]), L.moved([5], [5])] : null;");

	if ($out !== null || function_exists('exec')) {
		pg_assert_same(array(
			array('add' => 3, 'remove' => 0),
			array('add' => 0, 'remove' => 1),
			array('add' => 4, 'remove' => 0),
			array('add' => 0, 'remove' => 0),
		), $out, 'the label put on or taken off, not the set');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_labels.js');
	pg_assert_false(strpos($source, 'labels: chosen') !== false, 'the picker never writes the whole set');
	pg_assert_same(array(1, 2, 3), ws_task_labels_moved(array(1, 2), 3, 0), 'the colleague\'s label (2) stays beside the new one');
}
