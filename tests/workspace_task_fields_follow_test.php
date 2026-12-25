<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what is open behind the window "Task fields" following a change
 * of a channel's fields (follow(), assets/js/workspace_task_fields.js): one
 * round of readings at a time, a busy follower asked again, one that left
 * the page forgotten, a hidden tab waiting, the word of another tab; and the
 * places that take part.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// What $steps prints as JSON after the script ran in Node with a small page:
// word(id) is a change made in another tab, wait(ms) a promise; null without
// Node.
function workspace_task_fields_follow_test_run($steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = <<<'JS'
var heard = {};
var document = { hidden: false, addEventListener: function (name, run) { heard[name] = run; } };
var window = { addEventListener: function (name, run) { heard[name] = run; } };
function word(id) { heard.storage({ key: 'ws-task-fields', newValue: id + ':1:0.5' }); }
function wait(ms) { return new Promise(function (done) { setTimeout(done, ms); }); }
JS
		. "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_fields.js')
		. "\nvar follow = window.PGWsTaskFields.follow;\n(async function () {\n" . $steps . "\n})().then(function (said) { console.log(JSON.stringify(said)); process.exit(0); });\n";
	$file = tempnam(sys_get_temp_dir(), 'pgwsfollow');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$said = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($said), 'Node printed the answer: ' . implode("\n", $out));

	return is_array($said) ? $said : array();
}

function test_workspace_task_fields_follow_ten_saves_read_one_round_at_a_time()
{
	$said = workspace_task_fields_follow_test_run(<<<'JS'
var now = 0, most = 0, rounds = 0;
follow({ isConnected: true }, function () {
	rounds++; now++; most = Math.max(most, now);
	return wait(30).then(function () { now--; });
});
for (var i = 0; i < 10; i++) { word(4); }
await wait(150);
return { most: most, rounds: rounds, now: now };
JS
	);

	if ($said === null) {
		return;
	}

	pg_assert_same(1, $said['most'], 'never two readings side by side');
	pg_assert_same(2, $said['rounds'], 'the first save at once, the nine after it together');
}

function test_workspace_task_fields_follow_waits_for_who_is_busy_and_survives_a_failure()
{
	$said = workspace_task_fields_follow_test_run(<<<'JS'
var busy = 0, failed = 0, late = [], gone = 0, page = { isConnected: true };
follow({ isConnected: true }, function (channels) { busy++; if (busy < 2) { return false; } late = channels; return null; });
follow({ isConnected: true }, function () { failed++; return Promise.reject(new Error('no line')); });
follow(page, function () { gone++; return null; });
word(4);
page.isConnected = false;
await wait(20);
word(5);
await wait(1200);
word(6);
await wait(20);
return { busy: busy, failed: failed, late: late, gone: gone };
JS
	);

	if ($said === null) {
		return;
	}

	pg_assert_same(1, $said['gone'], 'what left the page is asked no more');
	pg_assert_same(3, $said['failed'], 'a reading that failed does not stop the next');
	pg_assert_true($said['busy'] >= 2, 'the busy one is asked again');
}

function test_workspace_task_fields_follow_a_hidden_tab_reads_when_it_is_looked_at()
{
	$said = workspace_task_fields_follow_test_run(<<<'JS'
var asked = [];
follow({ isConnected: true }, function (channels) { asked.push(channels); return null; });
document.hidden = true;
word(4); word(9); word(4);
await wait(10);
var hidden = asked.length;
document.hidden = false;
heard.visibilitychange();
await wait(10);
return { hidden: hidden, asked: asked };
JS
	);

	if ($said === null) {
		return;
	}

	pg_assert_same(0, $said['hidden']);
	pg_assert_same(array(array(4, 9)), $said['asked'], 'once, with every channel changed meanwhile');
}

function test_workspace_task_fields_follow_every_place_takes_part()
{
	foreach (array('workspace.js' => 3, 'workspace_board_channel.js' => 1, 'workspace_task_read.js' => 1) as $file => $times) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);

		pg_assert_same($times, substr_count($source, 'PGWsTaskFields.follow('), $file);
	}

	pg_assert_contains('return self.taskListInto(body, filters);', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'the Board tab\'s List is handed what reads it in place');
	pg_assert_contains('fields: true,', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_tasks_board.js'), 'My Tasks\' Board shows fields; a Data table\'s does not');
}

function test_workspace_task_fields_follow_limits_of_a_look()
{
	pg_assert_true(WS_TASK_FIELD_CARDS_TOUCHED < 50, 'room is left for other changed messages of the look');
	pg_assert_contains('var CARDS_ASKED_MAX = ' . WS_SYNC_CARDS_MAX . ';', pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}
