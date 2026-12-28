<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A job of the flow box "Complete with an assistant" reads what the person it
 * runs for may read, also over the external API: a read with the job's token
 * runs as that person within the application's own scopes
 * (includes/workspace/api_assist_jobs.php), and a kind of record whose change
 * names no record is still asked of the person (ws_assist_gate_tag()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');

// a kind of record is asked of the person whether or not its change names one
function test_workspace_assist_job_person_tag_of_a_kind()
{
	$types = array('stock' => array('tag' => 'product'), 'booking' => array('tag' => ''), 'note' => array('tag' => ''), 'cart_quote' => array('tag' => ''));
	$kinds = array('booking' => array(), 'cart_quote' => array(), 'product' => array());

	pg_assert_same('product', ws_assist_gate_tag('stock', $types, $kinds), 'a change of its record');
	pg_assert_same('booking', ws_assist_gate_tag('booking', $types, $kinds));
	pg_assert_same('cart_quote', ws_assist_gate_tag('cart_quote', $types, $kinds));
	pg_assert_same('', ws_assist_gate_tag('note', $types, $kinds), 'no record to read');
	pg_assert_same('order', ws_assist_gate_tag('order', $types, $kinds), 'a kind no change knows is itself');
	pg_assert_contains('ws_assist_gate_tag($type, $types, ws_record_kinds())', pg_test_function_source('ws_assist_gate'));
}

// whose rows a read has: the one's who sees fewer, refused where that cannot be told
function test_workspace_assist_job_person_reader_of_two()
{
	$staff = array('id' => 1, 'role' => 1);
	$member = array('id' => 5, 'role' => 3);

	pg_assert_same($member, ws_api_asked_reader($staff, $member), 'the rows of the one who sees fewer');
	pg_assert_same($member, ws_api_asked_reader($member, $staff));
	pg_assert_same($member, ws_api_asked_reader($member, $member));
	pg_assert_same(null, ws_api_asked_reader(array('id' => 6) + $member, $member), 'two people of whom neither sees every row');
}

// ws_assist_api_as_person() with what lies outside it answered here
function _workspace_assist_job_person_load()
{
	if (function_exists('PgTestJobPerson\\ws_assist_api_as_person')) {
		return;
	}

	$own = '
		class S { public static $app; public static $scopes; public static $people; public static $opens; }

		function api_current_app($app = null) { if ($app !== null) { S::$app = $app; } return S::$app; }
		function api_current_scopes($scopes = null) { if ($scopes !== null) { S::$scopes = $scopes; } return S::$scopes; }
		function api_load_owner($id) { return S::$people[$id] ?? null; }
		function api_effective_scopes($granted, $person) { return array_values(array_intersect($granted, $person["may"])); }
		function api_route_scope($route, $granted) { return \\api_route_scope($route, $granted); }
		function api_has_scope($granted, $needed) { return \\api_has_scope($granted, $needed); }
		function ws_viewer($person) { return $person; }
		function ws_assist_record_ref($viewer, $type, $id) { return in_array($viewer["both"]["viewer"]["id"], S::$opens, true) ? array("label" => "x") : null; }
	';

	eval('namespace PgTestJobPerson;' . $own . implode("\n", pg_test_functions_followed(array('ws_assist_api_as_person'), $own)));
}

// A call of an application of $owner's for a job of $actor's: 1 and 2 are
// staff, 3 and 4 are not. Who opens a task: $opens.
function _workspace_assist_job_person_call($owner, $actor, $scope, $record, $opens = array())
{
	_workspace_assist_job_person_load();
	$all = array('orders:read', 'bookings:read', 'tasks:read');
	$orders = array('orders:read', 'customers:read', 'tasks:read');
	\PgTestJobPerson\S::$people = array(1 => array('id' => 1, 'role' => 0, 'may' => $all), 2 => array('id' => 2, 'role' => 2, 'may' => $all),
		3 => array('id' => 3, 'role' => 3, 'may' => $orders), 4 => array('id' => 4, 'role' => 3, 'may' => $orders));
	$person = \PgTestJobPerson\S::$people[$owner];
	\PgTestJobPerson\S::$app = array('id' => 7, 'owner' => $person, 'scopes' => $person['may']);
	\PgTestJobPerson\S::$scopes = $person['may'];
	\PgTestJobPerson\S::$opens = $opens;

	return \PgTestJobPerson\ws_assist_api_as_person(array('actor_id' => $actor, 'channel_id' => 9), array('scope' => $scope), $record);
}

// the rows are those both read, with no scope one of them lacks
function test_workspace_assist_job_person_rows_of_both()
{
	pg_assert_true(_workspace_assist_job_person_call(1, 3, 'orders:read', array('order', 0)));
	pg_assert_same(3, \PgTestJobPerson\S::$app['owner']['id'], 'the owner is staff: the person\'s rows');
	pg_assert_same(7, \PgTestJobPerson\S::$app['id'], 'the application stays the caller');
	pg_assert_same(array('orders:read', 'tasks:read'), \PgTestJobPerson\S::$scopes, 'no scope the application or the person lacks');
	pg_assert_true(_workspace_assist_job_person_call(3, 1, 'orders:read', array('order', 0)));
	pg_assert_same(3, \PgTestJobPerson\S::$app['owner']['id'], 'the person is staff: the owner\'s rows');
	pg_assert_same(true, \PgTestJobPerson\S::$app['asked']);
	pg_assert_contains("if (!empty(\$app['asked'])) {\n        return;", pg_test_function_source('ws_api_claude_asker_reads'), 'and Claude\'s own rule does not set the person again');
	pg_assert_true(_workspace_assist_job_person_call(3, 3, 'orders:read', array('order', 5)), 'the owner\'s own job reads as before');
}

// what one of the two may not read is refused, a list and by id alike
function test_workspace_assist_job_person_refused()
{
	foreach (array(0, 5) as $id) {
		pg_assert_false(_workspace_assist_job_person_call(1, 3, 'bookings:read', array('booking', $id)), 'the person lacks the right');
		pg_assert_same(1, \PgTestJobPerson\S::$app['owner']['id'], 'nothing is changed by a refusal');
		pg_assert_false(_workspace_assist_job_person_call(3, 1, 'bookings:read', array('booking', $id)), 'the owner lacks it');
		pg_assert_false(_workspace_assist_job_person_call(3, 4, 'orders:read', array('order', $id)), 'neither sees every row');
		pg_assert_false(_workspace_assist_job_person_call(1, 8, 'orders:read', array('order', $id)), 'the person\'s account is closed');
	}
}

// a task is asked of both, also of two of the staff
function test_workspace_assist_job_person_task_asked_of_both()
{
	pg_assert_true(_workspace_assist_job_person_call(1, 2, 'tasks:read', array('task', 0)));
	pg_assert_same(2, \PgTestJobPerson\S::$app['owner']['id']);
	pg_assert_same(array(1, 9), array(\PgTestJobPerson\S::$app['both']['owner']['id'], \PgTestJobPerson\S::$app['both']['channel']), 'the list asks the owner as well');
	pg_assert_false(_workspace_assist_job_person_call(1, 2, 'tasks:read', array('task', 5)), 'the owner does not see it');
	pg_assert_true(_workspace_assist_job_person_call(1, 2, 'tasks:read', array('task', 5), array(1)));
}

// Channel 1 is read by person 1 alone, 2 by person 2 alone, 3 by both and 9
// by person 2 alone, which is the job's own.
function _workspace_assist_job_person_tasks()
{
	if (function_exists('PgTestJobTasks\\ws_can_see_task')) {
		return;
	}

	$own = '
		function ws_channel_membership($channel, $person) { return in_array($person, array(1 => array(1), 2 => array(2), 3 => array(1, 2), 9 => array(2))[$channel], true); }
		function ws_channel($id) { return array("id" => $id, "kind" => "private"); }
		function ws_task_assignee_ids($id) { return array(); }
		function ws_lead_task_departments($id) { return array(); }
		function ws_timeline_channels($viewer) { return array_filter(array(1 => 1, 2 => 1, 3 => 1, 9 => 1), function ($id) use ($viewer) { return ws_channel_membership($id, $viewer["id"]); }, ARRAY_FILTER_USE_KEY); }
		function ws_viewer($person) { return array("id" => $person["id"], "member" => true, "board" => true, "role" => 3); }
		function defined($name) { return false; }
	';

	eval('namespace PgTestJobTasks;' . $own . implode("\n", pg_test_functions_followed(array('ws_can_see_task', 'ws_viewer_with', 'ws_api_tasks_both_sql', 'ws_api_task_seen_sql'), $own)));
}

// a task of a channel only one of the two reads is seen by neither road
function test_workspace_assist_job_person_tasks_both_see()
{
	_workspace_assist_job_person_tasks();
	$viewer = \PgTestJobTasks\ws_viewer_with(array('owner' => array('id' => 1), 'channel' => 9), \PgTestJobTasks\ws_viewer(array('id' => 2)));
	$sees = function ($channel, $creator = 7) use ($viewer) {
		return \PgTestJobTasks\ws_can_see_task($viewer, array('id' => 50, 'channel_id' => $channel, 'creator_id' => $creator, 'department_id' => 0));
	};

	pg_assert_false($sees(1), 'the owner\'s alone');
	pg_assert_false($sees(2), 'the person\'s alone');
	pg_assert_false($sees(2, 2), 'also one the person made');
	pg_assert_true($sees(3));
	pg_assert_true($sees(9), 'the job\'s own channel');
	pg_assert_true($sees(0), 'of no channel: both hold the board');

	$sql = \PgTestJobTasks\ws_api_tasks_both_sql($viewer);
	pg_assert_same(2, count($sql));
	pg_assert_contains('t.channel_id IN (2,3,9)', $sql[0], 'the person\'s');
	pg_assert_contains('t.channel_id IN (1,3)', $sql[1], 'and the owner\'s');
	pg_assert_contains("OR t.channel_id = '9')", $sql[1]);
	pg_assert_same(array(), \PgTestJobTasks\ws_api_tasks_both_sql(\PgTestJobTasks\ws_viewer(array('id' => 2))), 'any other reader asks nothing more');
}

// the records a change is about: its own, and those a task's note or file names
function test_workspace_assist_job_person_change_targets()
{
	pg_assert_same(array(array('product', 5)), ws_assist_api_change_targets(array('type' => 'product', 'id' => '5', 'fields' => array('name' => 'x'))));
	pg_assert_same(array(array('task', 8)), ws_assist_api_change_targets(array('type' => 'task_note', 'action' => 'create', 'fields' => array('task_id' => array(8), 'text' => 'x'))));
	pg_assert_same(array(array('task', 8), array('file', 3)), ws_assist_api_change_targets(array('type' => 'task_file', 'action' => 'create', 'fields' => array('task_id' => '8', 'file_id' => 3))));
	pg_assert_same(array(), ws_assist_api_change_targets(array('type' => 'note', 'action' => 'create', 'fields' => array('title' => 'x'))), 'a new record names none');
	pg_assert_same(array(), ws_assist_api_change_targets(array('type' => array('x'), 'id' => array(1), 'fields' => 'x')), 'what is no change is left to its own check');
}

// ws_assist_api_targets_stop() for a job of person 2 in channel 9; the gate
// opens what the person reads: every record but 40.
function _workspace_assist_job_person_change($owner, $changes, $also = array())
{
	if (!function_exists('PgTestJobTargets\\ws_assist_api_targets_stop')) {
		$own = '
			const WS_ASSIST_API_PROPOSE_ROUTE = "propose";
			class S { public static $owner; }
			class Refused extends \Exception {}
			function api_current_app() { return array("owner" => S::$owner); }
			function ws_change_types() { return array("product" => array("tag" => "product"), "stock" => array("tag" => "product"), "task" => array("tag" => "task"), "task_note" => array("tag" => "task"), "comment" => array("tag" => ""), "note" => array("tag" => "")); }
			function ws_record_kinds() { return array("product" => array()); }
			function ws_ai_viewer($id) { return array("id" => $id); }
			function ws_assist_api_reader($job, $viewer) { return empty($job["also"]) ? $viewer : array("answers_in" => array(), "opens" => $job["also"]); }
			function ws_viewer($person) { return $person; }
			function ws_assist_gate($job, $type, $action, $id) { return ($action === "read") && ($id !== 40) ? "read" : "off"; }
			function ws_assist_record_ref($viewer, $type, $id) { $second = $viewer["both"]["viewer"] ?? $viewer; return in_array($id, $second["opens"], true) ? array("label" => "Its name") : null; }
			function ws_assist_api_refuse($job, $route, $type, $action, $id, $field = null) { throw new Refused($type . " " . $id . " " . $field); }
		';
		eval('namespace PgTestJobTargets;' . $own . implode("\n", pg_test_functions_followed(array('ws_assist_api_targets_stop', 'ws_viewer_with'), $own)));
	}

	\PgTestJobTargets\S::$owner = $owner + array('id' => 1, 'role' => 1, 'opens' => array(5, 40));

	try {
		\PgTestJobTargets\ws_assist_api_targets_stop(array('id' => 1, 'actor_id' => 2, 'channel_id' => 9, 'also' => $also), $changes);
	} catch (\PgTestJobTargets\Refused $refused) {
		return $refused->getMessage();
	}

	return 'goes on';
}

// a change names only a record both the person and the owner may open
function test_workspace_assist_job_person_change_of_a_closed_record()
{
	$one = function ($type, $id, $owner = array(), $more = array()) {
		return _workspace_assist_job_person_change($owner, array($more + array('type' => $type, 'action' => 'update', 'id' => $id)));
	};

	pg_assert_same('goes on', $one('product', 5));
	pg_assert_same('product 40 changes[0]', $one('product', 40), 'closed to the person');
	pg_assert_same('product 6 changes[0]', $one('product', 6), 'closed to the application\'s owner');
	pg_assert_same('stock 6 changes[0]', $one('stock', 6), 'by the record its kind is about');
	pg_assert_same('task 6 changes[0]', $one('task_note', 0, array(), array('fields' => array('task_id' => array(6)))), 'a note on a task');
	pg_assert_same('goes on', $one('product', 6, array('id' => 2)), 'the owner\'s own job');
	pg_assert_same('task 6 changes[0]', _workspace_assist_job_person_change(array('id' => 2), array(array('type' => 'task', 'id' => 6)), array(5)), 'a task not everybody may see who reads the job\'s answer');
	pg_assert_same('goes on', _workspace_assist_job_person_change(array('id' => 2), array(array('type' => 'task', 'id' => 5)), array(5)));
	pg_assert_same('goes on', $one('comment', 3), 'a kind with no record to look up: the staff read all of them');
	pg_assert_same('comment 3 changes[0]', $one('comment', 3, array('role' => 3)), 'of another owner that cannot be told');
	pg_assert_same('goes on', $one('note', 0), 'a new record');
	pg_assert_same('product 0 changes[0]', $one('product', 0, array(), array('action' => 'bulk')), 'many records by a rule');
	pg_assert_same('product 6 chain[1]', _workspace_assist_job_person_change(array(), array(array('chain' => array(array('type' => 'product', 'id' => 5), array('type' => 'product', 'id' => 6))))), 'a chain\'s step');
	pg_assert_same('goes on', $one('nothing', 6), 'an unknown kind is refused by its own check');
}

// refused before anything of the record is looked up, in the words of a read
function test_workspace_assist_job_person_change_refusal_tells_nothing()
{
	$propose = pg_test_function_source('ws_assist_api_changes_propose');
	$stop = strpos($propose, 'ws_assist_api_targets_stop($job, $sent);');

	pg_assert_true(($stop !== false) && ($stop < strpos($propose, 'ws_changes_input(')), 'before the check that reads the record');
	pg_assert_true($stop < strpos($propose, 'api_dry_run_stop('), 'a rehearsal too');
	pg_assert_contains("api_fail(403, 'outside_permission', lang('Outside its permission'), \$field);", pg_test_function_source('ws_assist_api_refuse'));
	pg_assert_same(array('id' => 7, 'type' => 'note', 'action' => 'create', 'record_id' => 12, 'status' => 'applied'), ws_assist_api_change_present(array('id' => '7', 'record_type' => 'note', 'action' => 'create', 'record_id' => '12', 'status' => 'applied', 'snapshot' => '{"title":"x"}', 'fields' => '[]')), 'a new record\'s answer: its number, nothing it holds');
}

// a refusal names no file the application's owner may not open
function test_workspace_assist_job_person_refusal_says_files_by_number()
{
	$own = '
		class S { public static $owner; }
		function api_current_app() { return array("owner" => S::$owner); }
		function ws_cp_file($id) { return array("name" => "plan-" . $id . ".pdf"); }
	';
	eval('namespace PgTestJobSaid;' . $own . implode("\n", pg_test_functions_followed(array('ws_assist_api_error_said'), $own)));
	$sent = array(array('type' => 'form', 'id' => 3, 'fields' => array('files' => array('Cover' => 12, 'Plan' => array('id' => 5)))));
	$said = function ($owner) use ($sent) {
		\PgTestJobSaid\S::$owner = $owner;

		return \PgTestJobSaid\ws_assist_api_error_said(array('actor_id' => 2), $sent, 'Cover takes a picture; plan-12.pdf is not one.');
	};

	pg_assert_same('Cover takes a picture; #12 is not one.', $said(array('id' => 4, 'role' => 3)));
	pg_assert_same('Cover takes a picture; plan-12.pdf is not one.', $said(array('id' => 1, 'role' => 1)), 'the staff open every file');
	pg_assert_same('Cover takes a picture; plan-12.pdf is not one.', $said(array('id' => 2, 'role' => 3)), 'the owner\'s own job');
	pg_assert_contains('ws_assist_api_error_said($job, $sent, $checked[\'error\'])', pg_test_function_source('ws_assist_api_changes_propose'));
}

// every read with a job's token passes it, before the handler runs
function test_workspace_assist_job_person_asked_of_every_read()
{
	pg_assert_contains('!ws_assist_api_as_person($job, $route, $record)', pg_test_function_source('ws_assist_api_gate'));
	pg_assert_contains('$filters[\'seen_sql\'] = ws_api_tasks_both_sql($viewer);', pg_test_function_source('ws_api_tasks_list'), 'left out by the query, so no page has a gap');
}
