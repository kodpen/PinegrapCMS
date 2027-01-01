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
