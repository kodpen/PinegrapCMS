<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on My Tasks' list, Board, add line and noticed
 * tasks (assets/js/workspace_my_tasks.js and the ws_tasks action of
 * includes/workspace/actions.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/home.php');

// The body of a top-level function of workspace_my_tasks.js, or ''.
function workspace_my_tasks_views_hunt_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_tasks.js');

	return preg_match('/\n    function ' . preg_quote($name, '/') . '\([^)]*\) \{\n(.*?)\n    \}\n/s', $source, $match) ? $match[1] : '';
}

// The ws_tasks case of the panel's Workspace actions, or ''.
function workspace_my_tasks_views_hunt_test_ws_tasks()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	return preg_match("/case 'ws_tasks':(.*?)case 'ws_board':/s", $source, $match) ? $match[1] : '';
}

// "Label" was picked out of the first 200 tasks read, so a labelled task
// further down was missing while the view's count had it.
function test_workspace_my_tasks_views_hunt_label_is_read_with_the_list()
{
	$case = workspace_my_tasks_views_hunt_test_ws_tasks();

	pg_assert_true($case !== '', 'the ws_tasks case is found');
	pg_assert_contains("'label'          => (int) (\$request['label'] ?? 0),", $case, 'a filter of the list itself');
	pg_assert_true(strpos($case, 'ws_tasks_for_label(') === false, 'not picked out of the rows read');
	pg_assert_contains('ws_tasks_view_counts($viewer, $filters, ', $case, 'the counts read the same filters');
}

// The list stopped at 200 tasks without a word while the view's count said
// more: the furthest due and every undated task were missing.
function test_workspace_my_tasks_views_hunt_list_reads_as_many_as_a_board()
{
	pg_assert_contains("'limit'          => WS_CHANNEL_BOARD_READ_LIMIT,", workspace_my_tasks_views_hunt_test_ws_tasks());
}

// The count beside My Tasks' name and Today's "Today and overdue" card read
// the site's day while the list's groups read the reader's own: a person in
// another time zone saw "Today 1" and no count.
function test_workspace_my_tasks_views_hunt_due_count_reads_the_readers_day()
{
	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_same(2, substr_count($actions, "ws_tasks_due_counts((int) \$viewer['id'], ws_task_reader_today())['due']"), 'ws_sync and ws_tasks');
	pg_assert_same(2, substr_count($actions, 'ws_tasks_due_counts('), 'and no other');
	pg_assert_contains("ws_tasks_due_counts((int) \$viewer['id'], ws_task_reader_today())['due']", pg_test_function_source('ws_side_payload'));

	$home = pg_test_function_source('ws_home');

	pg_assert_contains('$tasks_day = ws_task_reader_today();', $home);
	pg_assert_contains('ws_tasks_due_counts($me, $tasks_day)', $home);
	pg_assert_contains('ws_home_due_filters($tasks_day, 6)', $home);
	pg_assert_contains('ws_home_coming_filters($tasks_day)', $home);
	pg_assert_contains('ws_tasks_soon_last_day(7, $tasks_day)', $home, 'the pressing ones, as My Tasks counts them');

	foreach (array(ws_home_due_filters('2026-12-22', 6), ws_home_coming_filters('2026-12-22')) as $reads) {
		foreach ($reads as $filters) {
			pg_assert_same('2026-12-22', $filters['today'] ?? null, 'the rows say Today and overdue on the same day');
		}
	}
}

// Runs addLine() in Node over stand-in elements: $calls drive it with
// type(text), key(name), answer(index, result) and refused(index, message);
// what stands in the field, the note and the titles sent come back. Null
// without Node.
function workspace_my_tasks_views_hunt_test_add_line($calls)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "var window = {}, document = {};\n"
		. (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_tasks.js') . "\n"
		. <<<'JS'
function el(tag, className, text) {
	var names = {};
	return { value: '', readOnly: false, children: [], on: {}, text: text || '',
		classList: { add: function (n) { names[n] = 1; }, remove: function (n) { delete names[n]; }, contains: function (n) { return !!names[n]; } },
		appendChild: function (child) { this.children.push(child); return child; },
		setAttribute: function () {}, removeAttribute: function () {}, focus: function () {},
		addEventListener: function (name, act) { this.on[name] = act; } };
}
var sent = [], waiting = [], added = [], drawer = [], input = null, note = null;
var h = { el: function (tag, className, text) {
		var node = el(tag, className, text);
		if (tag === 'input') { input = node; }
		if (className === 'ws-mt-add-note') { note = node; }
		return node;
	},
	t: function (key) { return [key].concat([].slice.call(arguments, 1)).join('|'); },
	nextId: function (id) { return id; }, icon: function () { return el('i'); }, clear: function (node) { node.children = []; return node; },
	toast: function () {}, boot: function () { return { me: { id: 7 } }; },
	api: function (action, data) { sent.push(data.title); return new Promise(function (yes, no) { waiting.push([yes, no]); }); } };
window.PGWsMyTasks.addLine(h, { onAdded: function (id) { added.push(id); }, openDrawer: function (title, saved) { drawer.push(title); } });
function type(text) { if (!input.readOnly) { input.value = text; input.on.input(); } }
function key(name) { input.on.keydown({ key: name, preventDefault: function () {} }); }
function settle() { return new Promise(function (done) { setTimeout(done, 0); }); }
function answer(index, result) { waiting[index][0](result); return settle(); }
function refused(index, message) { waiting[index][1](new Error(message)); return settle(); }
JS
		. "\n(async function () {\n" . $calls . "\n"
		. "console.log(JSON.stringify({ field: input.value, locked: input.readOnly, note: note.children.map(function (line) { return line.text; }), sent: sent, added: added, drawer: drawer }));\n})();\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwsadd');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), 'Node printed JSON: ' . implode("\n", $out));

	return is_array($answer) ? $answer : array();
}

// Two tasks typed one after the other while the first was being saved: the
// second's words ran on after the first's, its Enter did nothing, and a
// refused first title was lost behind them.
function test_workspace_my_tasks_views_hunt_add_line_two_titles()
{
	$run = 'workspace_my_tasks_views_hunt_test_add_line';
	$two = "type('One'); key('Enter'); key('Enter');\n";
	$answer = $run($two);

	if ($answer === null) {
		return;
	}

	pg_assert_same('', $answer['field'], 'the field is free for the next title at once');
	pg_assert_same(array('One'), $answer['sent'], 'a double Enter makes one task');

	$answer = $run($two . "type('Two'); key('Enter'); type('Three'); await answer(0, { task_id: 5 });");
	pg_assert_same(array('One', 'Two'), $answer['sent'], 'the second title is saved once the first is');
	pg_assert_same(array(5), $answer['added']);

	$answer = $run($two . "type('Two'); key('Enter'); await answer(0, { task_id: 5 }); await answer(1, { task_id: 6 });");
	pg_assert_same(array(5, 6), $answer['added']);
	pg_assert_same(array('', false), array($answer['field'], $answer['locked']));

	$answer = $run($two . "await refused(0, 'No.');");
	pg_assert_same(array('One', array('No.')), array($answer['field'], $answer['note']), 'a refused title comes back');

	$answer = $run($two . "type('Two'); key('Enter'); await refused(0, 'No.');");
	pg_assert_same(array('Two', false, array('One')), array($answer['field'], $answer['locked'], $answer['sent']), 'the second title waits in the field');
	pg_assert_same(array('mt_add_lost|One|No.'), $answer['note'], 'the refusal names the first');

	$answer = $run($two . "type('Tw'); await refused(0, 'No.'); type('Two');");
	pg_assert_same(array('Two', array('mt_add_lost|One|No.')), array($answer['field'], $answer['note']), 'typing on does not take the lost title off the screen');

	$answer = $run($two . "await answer(0, { needs_confirm: true });");
	pg_assert_same(array('One', array('One')), array($answer['field'], $answer['drawer']), 'asked in the drawer, the title stays until it is saved');
}

// Opening a Board card took the coloured dot out of its channel column's
// chip as well: the chip's dot carries .ws-cb-dot too.
function test_workspace_my_tasks_views_hunt_opening_a_card_keeps_the_chip_dot()
{
	$read = workspace_my_tasks_views_hunt_test_function('read');

	pg_assert_contains('\'[data-ws-cb-card="task:\' + id + \'"] .pg-unread-dot\'', $read, 'the unread dot alone goes');
	pg_assert_true(strpos($read, '.ws-cb-dot') === false);
}

// Mark done refused (the task was deleted, or handed to somebody else, since
// the list was read) left the row standing, to be refused again.
function test_workspace_my_tasks_views_hunt_refused_mark_done_reads_the_list_again()
{
	$done = workspace_my_tasks_views_hunt_test_function('doneButton');
	$refused = (string) substr($done, (int) strpos($done, '.catch('));

	pg_assert_contains('h.fail(error);', $refused);
	pg_assert_contains("if (error && ('field' in error)) {\n", $refused, 'the server\'s refusal, not a lost connection');
	pg_assert_contains('again();', $refused);
}

// Mark done by keyboard in "With a notification" put the focus on a row of
// the list under it; a row opened there left the page with no focus at all,
// so closing the task sent a keyboard back to the page's start.
function test_workspace_my_tasks_views_hunt_notification_group_keeps_the_focus()
{
	pg_assert_contains("return node.closest('.ws-mt-noticed') ? 'noticed' : ", workspace_my_tasks_views_hunt_test_function('listKind'));
	pg_assert_contains("restoreFocus(box, 'noticed');", workspace_my_tasks_views_hunt_test_function('noticed'));
	pg_assert_same(2, substr_count(workspace_my_tasks_views_hunt_test_function('list'), "restoreFocus(box, 'list');"));
	pg_assert_contains('wanted.list !== kind', workspace_my_tasks_views_hunt_test_function('restoreFocus'));

	$read = workspace_my_tasks_views_hunt_test_function('read');

	pg_assert_contains('passFocus(node, id);', $read);
	pg_assert_true(strpos($read, 'passFocus(node, id);') < strpos($read, 'node.parentNode.removeChild(node);'), 'before the row goes');
}

// On a phone the group's Mark done circles were 28 px beside the list's 40,
// so its rows stood 12 px off the list's, its dates sat at the right edge
// and the unread dot fell under the title once the task had a label.
function test_workspace_my_tasks_views_hunt_notification_group_on_a_phone()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains("pane.classList.add('pg-round');", workspace_my_tasks_views_hunt_test_function('noticed'), 'the round look of the list, its touch size with it');
	pg_assert_contains("  .ws-mt-done.is-still {\n    width: var(--pg-icon-button-touch);\n    height: var(--pg-icon-button-touch);\n  }\n", $css, 'a closed task\'s state as wide as the circle');
	pg_assert_contains("  .ws-mt-row.is-noticed .ws-mt-meta {\n    margin-left: 0;\n  }\n", $css);
	pg_assert_contains("  .ws-mt-head > .ws-lb-dots,\n  .ws-mt-head > .ws-mt-meta {\n    order: 1;\n  }\n", $css, 'the title and its dot first');
}
