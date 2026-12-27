<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a meeting on the plan from its invitation to what follows it:
 * the people /meeting invites, the notice of a meeting moved or joined late
 * (includes/workspace/meetings.php), a repeating plan's reminder
 * (personal_plans.php), the last day of the two plan drawers, and what a
 * meeting note brings to a channel.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php');
require_once(__DIR__ . '/helpers/php_run.php');

// The start of a run in a process of its own: a plan item, the lines its
// notice wrote, and a team, in place of the database.
function workspace_meeting_story_stubs()
{
	return <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WS_MEETING_REMIND_MINUTES', 10);
$event = array(); $lines = array(); $people = array(); $notified = array(); $deleted = array(); $updates = array();
function e($text) { return addslashes((string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db($sql) { global $updates; $updates[] = $sql; return true; }
function db_item($sql) { global $event; return $event; }
function db_values($sql)
{
	global $lines, $people;
	return (strpos($sql, 'FROM ws_inbox') !== false) ? $lines : $people;
}
function ws_is_team_member($id) { return in_array((int) $id, array(1, 2, 3), true); }
function ws_notify($user_id, $kind, $data) { global $notified; $notified[] = array($user_id, $kind, $data['event_id'] ?? ($data['plan_id'] ?? 0)); return 1; }
function ws_inbox_delete($where) { global $deleted; $deleted[] = $where; }
PHP;
}

// Runs ws_meeting_link_set() over an item as it was and as it is now.
function workspace_meeting_story_saved($current, $now, $people, $lines)
{
	$event = $now + array('id' => 9, 'scope' => 'people', 'title' => 'Budget', 'meeting_url' => 'https://meet.example.test/a', 'reminded_at' => 0);

	return pg_test_php_run(workspace_meeting_story_stubs() . '
$event = ' . var_export($event, true) . ';
$people = ' . var_export($people, true) . ';
$lines = ' . var_export($lines, true) . ';
require $pg_dir . "/includes/workspace/meetings.php";
ws_meeting_link_set(9, ' . var_export($current, true) . ', $event["meeting_url"], $event["starts_at"]);
echo json_encode(array("notified" => $notified, "deleted" => $deleted, "armed" => strpos($updates[0], "reminded_at = 0") !== false));');
}

// The line of the first time says "Starting soon" of a meeting that is not,
// and while it is unread the notice at the new time would be folded into it.
function test_workspace_meeting_moved_after_its_notice_is_told_again()
{
	$start = time() + 300;
	$run = workspace_meeting_story_saved(
		array('remind_at' => $start - 600, 'reminded_at' => $start - 600),
		array('starts_at' => $start + 86400, 'ends_at' => $start + 90000),
		array(1, 2),
		array(1, 2)
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(true, $run['armed'] ?? $run, 'armed for the new time');
	pg_assert_same(array("kind = 'meeting_soon' AND event_id = '9'"), $run['deleted'], 'the lines of the old time are taken away');
	pg_assert_same(array(), $run['notified'], 'nobody is told before the new time');
}

function test_workspace_meeting_late_colleague_is_told_and_one_taken_off_is_not_kept()
{
	$start = time() + 300;
	$current = array('remind_at' => $start - 600, 'reminded_at' => $start - 600);
	$now = array('starts_at' => $start, 'ends_at' => $start + 3600, 'reminded_at' => $start - 600);
	$run = workspace_meeting_story_saved($current, $now, array(1, 3), array(1, 2));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(3, 'meeting_soon', 9)), $run['notified'] ?? $run, 'only the one added after the notice');
	pg_assert_same(array("kind = 'meeting_soon' AND event_id = '9' AND user_id IN (2)"), $run['deleted'], 'the line of the one taken off goes');

	$run = workspace_meeting_story_saved($current, $now, array(1, 2), array(1, 2));
	pg_assert_same(array(array(), array()), array($run['notified'], $run['deleted']), 'a save that changes nobody tells nobody');

	$run = workspace_meeting_story_saved($current, array('ends_at' => time() - 60) + $now, array(1, 2, 3), array(1, 2));
	pg_assert_same(array(), $run['notified'], 'a meeting that is over tells nobody');

	$run = workspace_meeting_story_saved($current, $now, array(1, 2, 3), array());
	pg_assert_same(array(), $run['notified'], 'a notice that went to nobody starts nothing');

	$run = workspace_meeting_story_saved(array('reminded_at' => 0) + $current, $now, array(1, 2, 3), array());
	pg_assert_same(array(array(), array()), array($run['notified'], $run['deleted']), 'before the notice nothing is told');
}

// A weekly plan: last week's reminder, still unread, must not swallow this
// week's.
function test_workspace_plan_reminder_replaces_the_unread_one()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plans.php');
	$start = strpos($source, 'function ws_personal_plan_reminders_run(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$delete = strpos($body, "ws_inbox_delete(\"user_id = '\" . (int) \$plan['user_id'] . \"' AND kind = 'plan_reminder' AND plan_id = '\" . (int) \$plan['id'] . \"' AND read_at = 0\")");

	pg_assert_true($delete !== false, 'the unread line of an earlier time is taken away');
	pg_assert_true(($delete !== false) && ($delete < strpos($body, "ws_notify((int) \$plan['user_id'], 'plan_reminder'")), 'before the new one is written');
}

// The last day goes along with the first, in both plan drawers.
function test_workspace_plan_drawers_keep_the_length_in_days()
{
	$kit = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$mine = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_calendar.js');

	pg_assert_true(strpos($kit, 'part.keepDays(start, end);') !== false, '"Add to the plan" keeps it');
	pg_assert_true(strpos($mine, 'part.keepDays(first, last);') !== false, '"New plan" keeps it');

	if (!preg_match('/\n        keepDays: (function \(first, last\) \{.*?\n        \}),\n/s', $kit, $match)) {
		pg_assert_true(false, 'formParts.keepDays() is there');
		return;
	}

	if (!function_exists('exec')) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgkeep');
	file_put_contents($file, 'process.env.TZ = "Europe/Berlin";
var shown = 0;
function dateShown() { shown++; }
var keepDays = ' . $match[1] . ';
function run(from, to, moves) {
	var heard, first = { value: from, addEventListener: function (type, run) { heard = run; } }, last = { value: to };
	keepDays(first, last);
	moves.forEach(function (move) {
		if (move.last !== undefined) { last.value = move.last; return; }
		first.value = move.first;
		heard();
	});
	return last.value;
}
console.log(JSON.stringify([
	run("2026-12-23", "2026-12-23", [{ first: "2026-12-21" }]),
	run("2026-12-23", "2026-12-23", [{ first: "2027-01-04" }]),
	run("2027-03-26", "2027-03-29", [{ first: "2027-03-27" }]),
	run("2026-12-23", "2026-12-23", [{ last: "2026-12-24" }, { first: "2026-12-28" }]),
	run("2026-12-23", "2026-12-24", [{ first: "" }, { first: "2026-12-30" }]),
	run("2026-12-23", "", [{ first: "2026-12-30" }]),
	shown > 0
]));');
	$lines = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	if ($code === 127) {
		return;
	}

	pg_assert_same(array('2026-12-21', '2027-01-04', '2027-03-30', '2026-12-29', '2026-12-31', '2026-12-30', true), json_decode(implode('', $lines), true), 'earlier, later, over a clock change, after a new last day, over an emptied field, without a last day');
}

// /meeting invites whom /task would assign: a tag, or a username typed.
function test_workspace_meeting_command_invites_typed_names_and_the_team_only()
{
	$team = array(array('id' => 3, 'username' => 'zehra'), array('id' => 5, 'username' => 'ayse.yilmaz'), array('id' => 7, 'username' => 'Çağrı'));
	$now = strtotime('2026-10-21 15:00:00');
	$viewer = array('id' => 3);
	$data = ws_command_meeting_people($viewer, ws_command_meeting_data('16:00 Budget @ayse.yilmaz, @cagri <@user:99>', $now), $team);

	pg_assert_same(array(3, 5, 7), $data['people'], 'the writer, the typed names; nobody outside the team');
	pg_assert_same('Budget', $data['title'], 'their names leave the title');

	$data = ws_command_meeting_people($viewer, ws_command_meeting_data('16:00 Drinks @home', $now), $team);
	pg_assert_same(array(3), $data['people'], 'a word nobody is called');
	pg_assert_same('Drinks @home', $data['title'], 'stays in the title');
	pg_assert_same(array('home'), $data['typed_unknown'] ?? null, 'and is told in the live line');

	$away = ws_command_away_data('2026-10-22 Trip', '2026-10-21');
	pg_assert_same($away, ws_command_meeting_people($viewer, $away, $team), 'leave is left as it is');
}

// An action item is read as /task reads its line.
function test_workspace_meeting_action_item_reads_as_task_does()
{
	$team = array(array('id' => 5, 'username' => 'ayse.yilmaz'));
	$parsed = ws_meeting_action_task(array('id' => 3), 'Send the offer @ayse.yilmaz 30.12 14:30', null, $team);

	pg_assert_same('Send the offer', $parsed['title'], 'the title');
	pg_assert_same(array(5), $parsed['assignees'], 'the typed name is the one on the task');

	$data = ws_meeting_task_data($parsed, null);
	pg_assert_same(array('12-30', '14:30'), array(substr((string) $data['due_date'], 5), substr((string) ($data['due_time'] ?? ''), 0, 5)), 'the hour is kept');
	pg_assert_same(false, array_key_exists('due_time', ws_meeting_task_data(ws_meeting_action_task(array('id' => 3), 'Call them 30.12', null, $team), null)), 'no hour, none sent');
}

// The tags go on the note as it is then, not on the text read before.
function test_workspace_meeting_note_tags_leave_other_words_alone()
{
	$marks = array(
		array('line' => 2, 'was' => '| Send it | <@user:5> |', 'now' => '| Send it <#task:7> | <@user:5> |'),
		array('line' => 3, 'was' => '| Call | |', 'now' => '| Call <#task:8> | |'),
	);

	pg_assert_same(
		"New first line\n::: Action items\n| Send it <#task:7> | <@user:5> |\n| Call them | |",
		ws_meeting_lines_marked("New first line\n::: Action items\n| Send it | <@user:5> |\n| Call them | |", $marks),
		'a row found on its line; one changed meanwhile left alone'
	);
	pg_assert_same(
		"a\nb\nc\nd\n| Send it <#task:7> | <@user:5> |\n| Call <#task:8> | |",
		ws_meeting_lines_marked("a\nb\nc\nd\n| Send it | <@user:5> |\n| Call | |", $marks),
		'rows found where they moved to'
	);
	pg_assert_same("- [ ] x <#task:1>\n- [ ] x <#task:2>", ws_meeting_lines_marked("- [ ] x\r\n- [ ] x", array(
		array('line' => 0, 'was' => '- [ ] x', 'now' => '- [ ] x <#task:1>'),
		array('line' => 1, 'was' => '- [ ] x', 'now' => '- [ ] x <#task:2>'),
	)), 'two rows that say the same');

	$run = pg_test_php_run(workspace_meeting_story_stubs() . '
$reads = 0; $saves = array();
function ws_note_for($viewer, $id, $need) { global $reads; $reads++; return array("id" => $id, "revision" => $reads, "body" => ($reads > 1 ? "Added meanwhile\n" : "") . "- [ ] Call"); }
function ws_note_save($viewer, $data) { global $saves; $saves[] = $data; return array("ok" => count($saves) > 1, "conflict" => count($saves) === 1); }
require $pg_dir . "/includes/workspace/meetings.php";
ws_meeting_note_mark(array("id" => 1), 4, array(array("line" => 0, "was" => "- [ ] Call", "now" => "- [ ] Call <#task:8>")));
echo json_encode($saves);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		array('note_id' => 4, 'body' => '- [ ] Call <#task:8>', 'revision' => 1),
		array('note_id' => 4, 'body' => "Added meanwhile\n- [ ] Call <#task:8>", 'revision' => 2),
	), $run, 'a save landing in between is read again');
}
