<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One person's leave given from the Working calendar of Site Settings: the
 * add form's person beside the departments, the plan item written, who is
 * offered and who is refused, the leaves on the card's list without their
 * titles, "Give leave" on a team member's row, and the day menus of the
 * Planning Board and the Work Calendar.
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/team_settings.php');

function test_working_calendar_leave_input()
{
	$read = function ($whom, $more = array()) {
		return ws_holidays_settings_request(array('ws_holiday_add' => '1', 'ws_hol' => $more + array('from' => '2027-01-04', 'department_id' => $whom)))[1];
	};
	$leave = $read(ws_leave_person_value(12));

	pg_assert_same(array('', '12'), array($leave['department_id'], $leave['person_id']), 'a person is no department');
	pg_assert_same(array('3', ''), array($read('3')['department_id'], $read('3')['person_id']), 'a department is no person');
	pg_assert_same('0', $read('person-x')['person_id'], 'a broken person stays a person, never the whole company');

	pg_assert_same(array(), ws_holidays_settings_refused('holiday_add', $leave), 'the name is optional for a person');
	pg_assert_same(array('name'), array_keys(ws_holidays_settings_refused('holiday_add', $read('3'))), 'and asked for a department');
	pg_assert_same(array('from' => lang('Choose the first day of the leave.')), ws_holidays_settings_refused('holiday_add', $read('person-12', array('from' => ''))), 'the first day is asked');
	pg_assert_same(array('to'), array_keys(ws_holidays_settings_refused('holiday_add', $read('person-12', array('to' => '2027-01-03')))), 'the days are checked as before');
}

function test_working_calendar_leave_item()
{
	$checked = ws_holiday_input(array('person_id' => '12', 'from' => '2027-01-04', 'to' => '2027-01-05'));

	pg_assert_same(
		array('kind' => 'leave', 'scope' => 'people', 'people' => array(12), 'title' => '', 'start' => '2027-01-04', 'end' => '2027-01-05', 'all_day' => 1),
		ws_holiday_item($checked, 0, 12),
		'the record "Mark the day as leave" writes'
	);

	$checked = ws_holiday_input(array('name' => 'Founders day', 'from' => '2027-01-04'));

	pg_assert_same(array('holiday', 'department', 3), array_values(array_slice(ws_holiday_item($checked, 3, 0), 0, 3)));
	pg_assert_same(array('holiday', 'company', 0), array_values(array_slice(ws_holiday_item($checked, 0, 0), 0, 3)));
}

// The write and the list on stand-ins: people 1 to 3 are the team, 9 is not.
function test_working_calendar_leave_written_and_refused()
{
	$out = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		$saved = array(); $queries = array(); $led = array(2);
		function lang($text) { return is_array($text) ? $text["string"] : $text; }
		function ws_team_members() { return array(array("id" => 1, "name" => "Ada"), array("id" => 2, "name" => "Deniz"), array("id" => 3, "name" => "Kaya")); }
		function ws_team_ids() { return array(1, 2, 3); }
		function ws_led_people($id) { global $led; return $led; }
		function ws_event_save($viewer, $data) { global $saved; $saved[] = $data; return array("ok" => true, "error" => "", "event_id" => 5); }
		function db($sql) { global $queries; $queries[] = $sql; }
		function ws_date_or_null($day) { return ($day === "") ? null : $day; }
		function db_items($sql) { global $queries; $queries[] = $sql; return array(
			array("id" => 7, "starts_at" => 10, "ends_at" => 20, "user_id" => 1), array("id" => 7, "starts_at" => 10, "ends_at" => 20, "user_id" => 2)); }
		$access = file_get_contents($pg_dir . "/includes/workspace/access.php");
		foreach (array("ws_can_assign_to", "ws_assignable_ids", "ws_board_scope") as $name) {
			$from = strpos($access, "function " . $name . "(");
			eval(substr($access, $from, strpos($access, "\n}\n", $from) - $from + 3));
		}
		require $pg_dir . "/includes/workspace/workdays.php";
		$lead = array("id" => 1, "member" => true, "assign" => false, "board" => false, "settings" => true);
		$all = array("assign" => true, "board" => true) + $lead;
		$add = function ($viewer, $person) { return ws_holiday_add($viewer, array("name" => "", "from" => "2027-01-04", "to" => "", "person_id" => $person, "yearly" => true)); };
		$result = array(
			"offered_all" => array_keys(ws_leave_people($all)),
			"offered_lead" => array_keys(ws_leave_people($lead)),
			"led" => $add($lead, "2")["ok"], "not_led" => $add($lead, "3"), "gone" => $add($all, "9"), "broken" => $add($all, "0"),
		);
		$result["saved"] = $saved; $result["yearly"] = $queries; $queries = array();
		$led = array();
		$result["kept"] = ws_leaves_kept($lead);
		$result["sql"] = $queries[0];
		ws_leaves_kept($all, 7);
		$result["sql_one"] = $queries[1];
		echo json_encode($result);
	');

	if ($out === null) {
		return;
	}

	pg_assert_false(isset($out['error']), $out['error'] ?? '');
	pg_assert_same(array(1, 2, 3), $out['offered_all'], 'the assign right plans for the team');
	pg_assert_same(array(1, 2), $out['offered_lead'], 'a lead for themselves and those they lead');
	pg_assert_true($out['led']);
	pg_assert_same(array(false, 'You may only plan for yourself or for the people in the departments you lead.'), array($out['not_led']['ok'], $out['not_led']['error']));
	pg_assert_same(array(false, 'That person is not in the team.'), array($out['gone']['ok'], $out['gone']['error']), 'never written for the viewer instead');
	pg_assert_false($out['broken']['ok']);
	pg_assert_same(1, count($out['saved']), 'only the allowed leave is written');
	pg_assert_same(array('leave', 'people', array(2)), array($out['saved'][0]['kind'], $out['saved'][0]['scope'], $out['saved'][0]['people']));
	pg_assert_same(array(), $out['yearly'], 'a leave is never yearly');

	pg_assert_same(array(1, 2), $out['kept'][7]['people'], 'everybody the leave names');
	pg_assert_contains("user_id IN (1)", $out['sql'], 'narrowed to the plans the viewer may see');
	pg_assert_same(false, strpos($out['sql'], 'title'), 'the title is not even read');
	pg_assert_contains("ws_events.id = '7'", $out['sql_one']);
	pg_assert_same(false, strpos($out['sql_one'], 'user_id IN'), 'the board right sees everybody');
}

function test_working_calendar_leave_row()
{
	$at = strtotime('2027-01-04 00:00:00');
	$leave = array('id' => 7, 'starts_at' => $at, 'ends_at' => $at + 86399, 'people' => array(2, 3), 'title' => 'Hospital');
	$names = ws_leave_names($leave, array(2 => array('name' => 'Deniz <b>'), 3 => array('name' => 'Kaya')));
	$html = ws_leave_row_html($leave, $names, function ($action, $values, $class, $inner, $label) {
		return $action . ':' . $values['event_id'] . ':' . h($label);
	});

	pg_assert_contains('Deniz &lt;b&gt;, Kaya</span>', $html);
	pg_assert_contains(h(ws_team_fold_holiday_when($at, $at + 86399, false)), $html);
	pg_assert_contains('holiday_remove:7:' . h(lang('Remove')) . ': Deniz &lt;b&gt;, Kaya', $html);
	pg_assert_same(false, strpos($html, 'Hospital'), 'the title is not shown');
}

// A leave naming one person the viewer sees and one they do not: Remove takes
// both off, so the row, the label and the messages count the other.
function test_working_calendar_leave_counts_the_unseen()
{
	$out = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir);
		$sql_read = "";
		function ws_board_scope($viewer) { return $viewer["board"] ? true : array(2); }
		function db_items($sql) { global $sql_read; $sql_read = $sql; return array(array("id" => 7, "starts_at" => 10, "ends_at" => 20, "user_id" => 2, "named" => 2)); }
		require $pg_dir . "/includes/workspace/workdays.php";
		$kept = ws_leaves_kept(array("id" => 1, "board" => false));
		echo json_encode(array("leave" => $kept[7], "sql" => $sql_read));
	');

	if ($out === null) {
		return;
	}

	pg_assert_false(isset($out['error']), $out['error'] ?? '');
	pg_assert_same(array(2), $out['leave']['people'], 'only the one seen is named');
	pg_assert_same(1, $out['leave']['others'] ?? null, 'the other is counted');
	pg_assert_contains('COUNT(*)', $out['sql'], 'counted past the narrowed list');

	$people = array(2 => array('name' => 'Deniz'));
	$one = ws_leave_names($out['leave'], $people);
	pg_assert_same(lang(array('string' => '{var:1} and 1 other', 'vars' => 'Deniz')), $one);
	pg_assert_same(lang(array('string' => '{var:1} and {var:2} others', 'vars' => array('Deniz', 3))), ws_leave_names(array('others' => 3) + $out['leave'], $people));
	pg_assert_same('Deniz', ws_leave_names(array('people' => array(2)), $people), 'nobody else: the name alone');

	$html = ws_leave_row_html($out['leave'], $one, function ($action, $values, $class, $inner, $label) { return h($label); });
	pg_assert_same(2, substr_count($html, h($one)), 'on the row and on Remove');
}

function test_working_calendar_leave_list_order()
{
	$items = array(
		1 => array('starts_at' => 10, 'ends_at' => 20, 'yearly' => 1),
		2 => array('starts_at' => 80, 'ends_at' => 90, 'yearly' => 0),
		3 => array('starts_at' => 300, 'ends_at' => 310),
		4 => array('starts_at' => 90, 'ends_at' => 210),
	);

	pg_assert_same(array(4, 3, 1, 2), array_keys(ws_holidays_order($items, 200)), 'ahead, every year, over');
}

function test_working_calendar_leave_fields()
{
	$fields = function ($action, $people) {
		return ws_holidays_add_fields_html($action, array(array('id' => 3, 'name' => 'Sales')), function ($field) { return $field; }, 'x_', 'the_form', $people);
	};
	$html = $fields('holiday_add', array(12 => array('id' => 12, 'name' => 'Ada <b>')));

	pg_assert_contains('<option value="3">Sales</option><optgroup label="' . h(lang('A person')) . '"><option value="person-12">Ada &lt;b&gt;</option></optgroup>', $html);
	pg_assert_same(false, strpos($fields('holiday_add', array()), '<optgroup'), 'no empty group');
	pg_assert_same(false, strpos($fields('feed_add', array(12 => array('id' => 12, 'name' => 'Ada'))), 'person-'), 'a calendar address is nobody\'s leave');
}

function test_working_calendar_give_leave_button()
{
	$person = array('id' => 12, 'name' => 'Ada', 'excluded' => false);

	pg_assert_contains('data-bs-target="#pgset-ws-holiday-new" aria-controls="pgset-ws-holiday-new" data-pg-ws-give-leave="person-12"', ws_settings_person_row_html($person, '', true));
	pg_assert_same(false, strpos(ws_settings_person_row_html($person, ''), 'give-leave'), 'not for somebody the viewer may not plan for');
}

// A refusal is marked before the pane writes anything; the notices and the
// Site Log name the person, never the leave's name.
function test_working_calendar_leave_save_path()
{
	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/workspace_team.save.php');
	$mark = strpos($save, "ws_leave_person_refused(\$ws_viewer, \$ws_calendar[1]['person_id'])");

	pg_assert_true(($mark !== false) && ($mark < strpos($save, "if (\$liveform->check_form_errors()) {\n    return;\n}")));

	$post = pg_test_function_source('ws_holidays_settings_post');

	pg_assert_contains("foreach (ws_leaves_kept(\$viewer, max(1, ", $post, 'a leave is removed only by somebody who sees it');
	pg_assert_contains("'a leave of {var:1} was added to the working calendar', 'vars' => \$name", $post);
	pg_assert_contains("'The leave was removed: {var:1}.', 'vars' => h(\$name)", $post);
}

function test_working_calendar_leave_day_menus()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$from = strpos($source, 'function addHere(');

	pg_assert_contains("label: t('mark_leave_day'), action: function () { markLeave([member.id], date, load); }", substr($source, $from, 1200), 'the plus menu of a day box');
	pg_assert_contains("label: leaveLabel(), action: function () { markLeave(forWhom(), day.date, load); }", $source, 'the Work Calendar says whose');

	if (!function_exists('exec')) {
		return;
	}

	$from = strpos($source, "\n        function forWhom(");
	$to = strpos($source, "\n        }\n", strpos($source, 'function leaveLabel('));
	$script = 'var BOOT = {me: {id: 1}}, state = {person_id: 0}, out = [];'
		. 'function t(k, n) { return k + (n ? ":" + n : ""); } function person(id) { return id === 2 ? {name: "Deniz"} : null; }'
		. substr($source, $from, $to - $from + 11)
		. '[0, 1, 2, 3].forEach(function (id) { state.person_id = id; out.push(leaveLabel()); }); console.log(JSON.stringify(out));';
	$lines = array();
	@exec('node -e ' . escapeshellarg($script) . ' 2>&1', $lines, $code);

	if ($code === 127) {
		return;
	}

	pg_assert_same(array('mark_leave_day_mine', 'mark_leave_day_mine', 'mark_leave_day_of:Deniz', 'mark_leave_day'), json_decode(implode('', $lines), true), implode("\n", $lines));
}
