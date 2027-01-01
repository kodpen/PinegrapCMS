<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One person's leave, from who gives it to who feels it: a leave for somebody
 * no longer on the team is refused and not written for whoever gives it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The check of every writer on stand-ins: people 1 to 3 are the team, 9 left
// it, and item 7 names 9 alone.
function test_person_leave_hunt_somebody_gone_is_never_the_writer()
{
	$out = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		function lang($text) { return is_array($text) ? $text["string"] : $text; }
		function ws_date_or_null($day) { return ($day === "") ? null : $day; }
		function ws_team_ids() { return array(1, 2, 3); }
		function ws_event_named_ids($id) { return ($id === 7) ? array(9) : array(); }
		function ws_can_assign_to($viewer, $people) { return true; }
		function ws_event_kinds() { return array("leave" => "Leave", "meeting" => "Meeting"); }
		function ws_event_contacts_ready() { return false; }
		function ws_can_edit_event($viewer, $event) { return true; }
		function ws_event_edit_right_of($viewer, $event) { return "full"; }
		function ws_leave_covered_refusal($people, $start, $end, $current) { return ""; }
		function db_item($sql) { return array("id" => 7, "kind" => "leave"); }
		$code = "";
		foreach (array("people" => array("ws_people_asked"), "schedule" => array("ws_event_save_check")) as $file => $names) {
			$text = str_replace("\r\n", "\n", file_get_contents($pg_dir . "/includes/workspace/" . $file . ".php"));
			foreach ($names as $name) {
				$from = strpos($text, "\nfunction " . $name . "(");
				$code .= substr($text, $from, strpos($text, "\n}\n", $from) - $from + 3);
			}
		}
		eval($code);
		$check = function ($people, $id = 0) {
			$done = ws_event_save_check(array("id" => 1, "member" => true, "settings" => true),
				array("id" => $id, "kind" => "leave", "scope" => "people", "people" => $people, "start" => "2027-01-04", "all_day" => 1));
			return $done["ok"] ? array_values($done["item"]["people"]) : array($done["field"], $done["error"]);
		};
		echo json_encode(array("gone" => $check(array(9)), "both" => $check(array(9, 2)), "nobody" => $check(array()), "kept" => $check(array(9), 7)));
	');

	if ($out === null) {
		return;
	}

	pg_assert_false(isset($out['error']), $out['error'] ?? '');
	pg_assert_same(array('people', 'That person is not in the team.'), $out['gone'], 'refused, not written for the one who gives it');
	pg_assert_same(array(2), $out['both'], 'somebody gone is left out beside others, as before');
	pg_assert_same(array(1), $out['nobody'], 'nobody named: the writer, as before');
	pg_assert_same(array(9), $out['kept'], 'an item that names them already stays theirs');
}

/**
 * Runs saves and removals of one leave over ws_leave_tell() with an inbox of
 * its own. Person 3 is who the leave is about, 1 and 2 plan for them.
 *
 * @param string $steps PHP that calls $tell($actor, $before, $after) with $state(...)
 * @return array|null the lines left unread: user id => [kind, told]
 */
function person_leave_hunt_test_inbox($steps)
{
	return pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		$lines = array(); $next = 0;
		function lang($text) { return is_array($text) ? $text["string"] : $text; }
		function e($text) { return $text; }
		function ws_meetings_ready() { return true; }
		function ws_is_team_member($id) { return true; }
		function ws_push_batch_done($queued) {}
		// No other leave, and nobody in a department.
		$others = array(); $may = true;
		function ws_events_between($from, $to) { global $others; return $others; }
		function ws_users_department_ids($ids) { return array_fill_keys($ids, array()); }
		function ws_event_applies($event, $user_id, $departments) { return in_array($user_id, $event["people"], true); }
		function ws_rights_for_id($id) { return array("id" => $id); }
		function ws_can_assign_to($rights, $ids) { global $may; return $may; }
		function pg_schema_has($table, $column) { return true; }
		function who($where) { return preg_match("/user_id = \'(\d+)\'/", $where, $match) ? (int) $match[1] : 0; }
		function ws_inbox_delete($where) { global $lines; unset($lines[who($where)]); }
		function ws_notify($user_id, $kind, $data) { global $lines, $next; $lines[$user_id] = array("id" => ++$next, "kind" => $kind, "actor" => $data["actor_id"], "told" => null); return $next; }
		function db_value($sql) { global $lines; $line = $lines[who($sql)] ?? null; return ($line && ($line["kind"] === "leave_entered") && (strpos($sql, "actor_id = \'" . $line["actor"] . "\'") !== false)) ? $line["id"] : null; }
		function db_item($sql) { global $lines; $line = $lines[who($sql)] ?? null; return ($line && (strpos($sql, "\'" . $line["kind"] . "\'") !== false)) ? array("text" => json_encode($line["told"])) : null; }
		function db($sql) { global $lines; foreach ($lines as $id => $line) { if (strpos($sql, "VALUES (\'" . $line["id"] . "\'") !== false) { preg_match("/0, \'(.*)\', \'\d+\'\)$/s", trim($sql), $match); $lines[$id]["told"] = json_decode($match[1], true); } } }
		require $pg_dir . "/includes/workspace/leave_told.php";
		$state = function ($maker, $start, $end, $title = "Leave") { return array("maker" => $maker, "people" => array(3), "start" => $start, "end" => $end, "title" => $title, "note" => ""); };
		$tell = function ($actor, $before, $after) { ws_leave_tell(array("id" => $actor), 7, $before, $after); };
		' . $steps . '
		echo json_encode(array("lines" => array_map(function ($line) { return array($line["kind"], $line["told"]); }, $lines)));
	');
}

// The person's own leave, made shorter by the lead, then removed by them: no
// one else is to hear, and the unread line about it goes all the same.
function test_person_leave_hunt_line_goes_with_what_the_person_did()
{
	$out = person_leave_hunt_test_inbox('
		$tell(2, $state(3, "2027-01-11", "2027-01-15"), $state(3, "2027-01-11", "2027-01-12"));
		if (array_keys($lines) !== array(3)) { echo "{}"; exit(1); }
		$tell(3, $state(3, "2027-01-11", "2027-01-12"), null);');

	if ($out === null) {
		return;
	}

	pg_assert_false(isset($out['error']), $out['error'] ?? '');
	pg_assert_same(array(), $out['lines'], 'nothing unread of a leave they removed themselves');

	$out = person_leave_hunt_test_inbox('
		$tell(2, $state(3, "2027-01-11", "2027-01-15"), $state(3, "2027-01-11", "2027-01-12"));
		$tell(3, $state(3, "2027-01-11", "2027-01-12"), $state(3, "2027-01-11", "2027-01-12"));');

	pg_assert_same(array(3), array_keys($out['lines'] ?? array()), 'a save that changes nothing leaves the line');
}

// Two changes before the line was read: "(was …)" names the days the reader
// last knew, not those of a line that was replaced unseen.
function test_person_leave_hunt_was_names_days_the_reader_knew()
{
	$out = person_leave_hunt_test_inbox('
		$first = $state(1, "2027-01-11", "2027-01-15"); $second = $state(1, "2027-01-11", "2027-01-13"); $third = $state(1, "2027-01-12", "2027-01-14");
		$tell(3, $first, $second); $tell(3, $second, $third);
		$seen = $lines[1]; $tell(3, $third, $state(1, "2027-01-12", "2027-01-14", "Dentist"));
		$title = $lines[1]; $tell(3, $state(1, "2027-01-12", "2027-01-14", "Dentist"), $first);
		$lines = array(1 => $seen, 2 => $title, 3 => $lines[1]);');

	if ($out === null) {
		return;
	}

	pg_assert_false(isset($out['error']), $out['error'] ?? '');
	pg_assert_same(array('2027-01-11', '2027-01-15'), $out['lines'][1][1]['was'] ?? null, 'moved twice');
	pg_assert_same(array('2027-01-11', '2027-01-15'), $out['lines'][2][1]['was'] ?? null, 'and its title changed after that');
	pg_assert_same(array(array('2027-01-11', '2027-01-15'), false), array($out['lines'][3][1]['days'], isset($out['lines'][3][1]['was'])), 'back to the days the reader knew');
}

// Another leave of the person over some of the days: the line names the free
// ones, counted from the days the reader knew, and is not written without any.
function test_person_leave_hunt_line_names_only_days_that_became_free()
{
	$other = '$other = function ($start, $end) { return array("id" => 8, "kind" => "leave", "all_day" => 1, "people" => array(3), "starts_at" => strtotime($start . " 00:00:00"), "ends_at" => strtotime($end . " 23:59:59")); };
		$first = $state(1, "2027-01-12", "2027-01-16"); $short = $state(1, "2027-01-12", "2027-01-13");';
	$runs = array(
		'removed, one more covers the end'      => array('$others = array($other("2027-01-15", "2027-01-20")); $tell(1, $first, null);', array(3 => array('leave_removed', array(array('2027-01-12', '2027-01-14'))))),
		'removed, the same leave stands'        => array('$tell(1, null, $first); $others = array($other("2027-01-12", "2027-01-16")); $tell(1, $first, null);', array()),
		'shortened unread, then removed'        => array('$tell(2, $first, $short); $others = array($other("2027-01-12", "2027-01-13")); $tell(2, $short, null);', array(3 => array('leave_removed', array(array('2027-01-14', '2027-01-16'))))),
		'shortened, the rest is covered'        => array('$others = array($other("2027-01-14", "2027-01-16")); $tell(1, $first, $short);', array()),
		'removed by the person, for its maker'  => array('$others = array($other("2027-01-15", "2027-01-16")); $tell(3, $first, null);', array(1 => array('leave_removed', array(array('2027-01-12', '2027-01-14'))))),
		'a maker who may not plan for them now' => array('$may = false; $others = array($other("2027-01-15", "2027-01-16")); $tell(3, $first, null);', array(1 => array('leave_removed', null))),
	);

	foreach ($runs as $name => $run) {
		$out = person_leave_hunt_test_inbox($other . $run[0]);

		if ($out === null) {
			return;
		}

		pg_assert_false(isset($out['error']), $name . ': ' . ($out['error'] ?? ''));
		pg_assert_same($run[1], array_map(function ($line) {
			return array($line[0], $line[1]['free'] ?? null);
		}, $out['lines'] ?? array()), $name);
	}
}

// The assistants read who may change a plan item: a leave too by the person
// it is about and by their lead (ws_event_edit_right()).
function test_person_leave_hunt_assistants_know_who_corrects_a_leave()
{
	$guide = ws_change_types()['plan_item']['guide'] ?? '';

	pg_assert_contains("its department's lead changes one", $guide);
	pg_assert_contains('a leave also the person it names alone and the lead of everybody it names, its days, title and note only', $guide);
}
