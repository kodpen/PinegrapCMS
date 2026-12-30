<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A department that is split in two and then moved to the archive: its tasks
 * keep it when they are saved, everybody has a department of their own, its
 * former lead's repeating tasks still reach the people on them, a rule that
 * names it says that nobody was given the work, and its days off keep its
 * name.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/team_settings.php');

// One "function name(" of workspace_task_read.js.
function workspace_department_split_test_script($name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js'));

	return preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match) ? $match[0] : '';
}

// The hidden form's department select lists the departments in use; every
// save of the page sends the form whole, so an archived one has to be in it.
function test_workspace_department_split_task_keeps_its_archived_department()
{
	$keep = workspace_department_split_test_script('keepDepartment');

	pg_assert_true($keep !== '', 'keepDepartment() is in workspace_task_read.js');
	pg_assert_contains('keepDepartment(ctx);', workspace_department_split_test_script('page'), 'the page asks it before anything is saved');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgdept');
	file_put_contents($file, $keep . '
function run(department, values) {
	var select = { options: values.map(function (value) { return { value: value }; }), value: values[0],
		appendChild: function (option) { this.options.push(option); } };
	keepDepartment({ task: { department: department }, drawer: { fields: { department: select } },
		h: { el: function (tag, cls, text) { return { value: "", text: text }; } } });
	return [select.value, select.options.length];
}
console.log(JSON.stringify([run({ id: 1, name: "Old" }, ["0", "2"]), run({ id: 2, name: "Sales" }, ["0", "2"]), run(null, ["0", "2"])]));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);
	$result = json_decode(implode('', $out), true);

	pg_assert_same(array('1', 3), $result[0] ?? null, 'the archived department is put in and chosen');
	pg_assert_same(array('0', 2), $result[1] ?? null, 'one in use is left to the form');
	pg_assert_same(array('0', 2), $result[2] ?? null, 'a task of no department stays so');
}

function test_workspace_department_split_own_department()
{
	$row = function ($id, $primary, $archived) {
		return array('department_id' => (string) $id, 'is_primary' => (string) $primary, 'archived' => (string) $archived);
	};

	pg_assert_same(2, ws_settings_own_department_pick(array($row(2, 0, 0))), 'moved: the one left is theirs');
	pg_assert_same(3, ws_settings_own_department_pick(array($row(1, 1, 1), $row(3, 0, 0), $row(2, 0, 0))), 'the archived one gives way to the first in use');
	pg_assert_same(0, ws_settings_own_department_pick(array($row(1, 0, 0), $row(2, 1, 0))), 'a choice stays');
	pg_assert_same(0, ws_settings_own_department_pick(array($row(1, 1, 1))), 'nothing else to pass on to');
	pg_assert_same(0, ws_settings_own_department_pick(array()), 'in no department');
}

function test_workspace_department_split_repeat_of_a_former_lead()
{
	$team = array(1, 4, 9);

	pg_assert_same(4, ws_recurrence_actor_id(1, array(4, 9), $team, null, array()), 'nobody on it may be given work: made as the first of them');
	pg_assert_same(1, ws_recurrence_actor_id(1, array(4, 9), $team, null, array(9)), 'one of them may: the setter goes on');
	pg_assert_same(1, ws_recurrence_actor_id(1, array(1, 4), $team, null, array()), 'the setter is on it');
	pg_assert_same(1, ws_recurrence_actor_id(1, array(), $team, null, array()), 'nobody on it: a department\'s pool stays the setter\'s');
	pg_assert_same(1, ws_recurrence_actor_id(1, array(7), $team, null, array()), 'nobody of them on the team');
	pg_assert_same(9, ws_recurrence_actor_id(1, array(4, 9), $team, array(1, 9), array()), 'the first who may write in the channel');
	pg_assert_same(1, ws_recurrence_actor_id(1, array(4, 9), $team, array(1), array()), 'nobody of them writes in it');
}

function test_workspace_department_split_rule_of_a_task()
{
	pg_assert_same(5, ws_template_lead_pick(array('3', '5', '8'), array(5, 8)), 'the first lead who is on the team');
	pg_assert_same(0, ws_template_lead_pick(array(3), array(5)), 'none left');
	pg_assert_same(array('department_id' => 4, 'wanted' => false), ws_template_pool(array('id' => '4', 'archived' => '0')), 'the department\'s pool');
	pg_assert_same(array('department_id' => 0, 'wanted' => true), ws_template_pool(array('id' => '4', 'archived' => '1')), 'an archived one is told as nobody found');
	pg_assert_same(array('department_id' => 0, 'wanted' => true), ws_template_pool(null), 'so is one that is not there');
}

function test_workspace_department_split_days_off_name_the_archived_department()
{
	$departments = array(
		4 => array('id' => 4, 'name' => 'Sales & support', 'archived' => true),
		5 => array('id' => 5, 'name' => 'Sales', 'archived' => false),
	);

	pg_assert_same('Sales &amp; support ' . h(lang('(archived)')), ws_holidays_whom($departments, 4));
	pg_assert_same('Sales', ws_holidays_whom($departments, 5));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/workspace_team.php');

	pg_assert_contains('ws_holidays_list_rows($ws_departments, $ws_button, ', $source, 'the days off are read with every department');
	pg_assert_contains("ws_holidays_add_fields_html('holiday_add', \$ws_calendar_departments", $source, 'a new one is offered those in use');
}

// Channel settings and the plan item form send their department with every
// save: the stored one is in the list, chosen, and in no other record's.
function test_workspace_department_split_forms_keep_the_stored_department()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
	$options = preg_match('/\n    function departmentOptions\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match) ? $match[0] : '';

	pg_assert_true($options !== '', 'departmentOptions() is in workspace.js');
	pg_assert_contains("departmentOptions('', channel && channel.department)", $source, 'Channel settings names the channel\'s');
	pg_assert_contains("departmentOptions('', event ? { id: event.department_id", $source, 'the plan item form names the item\'s');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgdept');
	file_put_contents($file, 'var BOOT = { departments: [{ id: 2, name: "Sales" }] }; function t(key) { return key; }' . $options . '
console.log(JSON.stringify([departmentOptions("", { id: "1", name: "Old" }), departmentOptions("", { id: 2, name: "Sales" }), departmentOptions(), departmentOptions("", { id: 0, name: "" })]));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);
	$result = json_decode(implode('', $out), true);
	$in_use = array(array(0, 'no_department'), array(2, 'Sales'));

	pg_assert_same(array_merge($in_use, array(array(1, 'Old dept_archived'))), $result[0] ?? null, 'the stored one in the archive is added, marked');
	pg_assert_same($in_use, $result[1] ?? null, 'one in use stands once');
	pg_assert_same($in_use, $result[2] ?? null, 'a new record is offered those in use');
	pg_assert_same($in_use, $result[3] ?? null, 'none stored adds none');
}

// The name of an item's department goes with the item: one in use to anybody
// on the team, who reads them all; an archived one only to whoever may change
// the item, and none to a new or a people's item.
function test_workspace_department_split_plan_item_names_its_department()
{
	$row = array('id' => '4', 'name' => 'Sales and support', 'archived' => '1');

	pg_assert_same(array('id' => 4, 'name' => 'Sales and support'), ws_event_department_of('department', $row, true));
	pg_assert_same(null, ws_event_department_of('department', $row, false), 'the archive is not read out');
	pg_assert_same(array('id' => 4, 'name' => 'Sales'), ws_event_department_of('department', array('name' => 'Sales', 'archived' => '0') + $row, false));
	pg_assert_same(null, ws_event_department_of('people', $row, true));
	pg_assert_same(null, ws_event_department_of('department', null, true));

	$source = pg_test_function_source('ws_handle_action');
	pg_assert_contains('$event[\'department\'] = ws_event_department_of(', $source, 'ws_event_get answers it');
}
