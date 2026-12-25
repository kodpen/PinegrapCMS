<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a customer project followed through the Workspace, from its
 * channel template to its archive: what the parts do to each other (leave and
 * a task's save, a repeat and the archive, a template and the links and
 * sub-tasks of the channel it is taken from).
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

function workspace_project_story_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = pg_test_read_source_lines($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// Runs code on stubs in a PHP process of its own; its JSON answer, null when
// PHP cannot be started again.
function workspace_project_story_test_run($script)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgstory');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "<?php\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);

	return is_array($result) ? $result : array('output' => implode("\n", $output));
}

function test_workspace_project_leave_does_not_stop_a_change_of_words()
{
	$current = array('status' => 'doing', 'start_date' => null, 'due_date' => '2027-01-01', 'estimate_minutes' => 60, 'department_id' => 0);
	$same = array('start_date' => '0000-00-00') + $current;

	pg_assert_same(array(), ws_assignment_told($current, array(5, 7), $same, array(5, 7)), 'nobody new, no other day');
	pg_assert_same(array(), ws_assignment_told($current, array(5, 7), $same, array(5)), 'taken off');
	pg_assert_same(array(9), ws_assignment_told($current, array(5, 7), $same, array(5, 7, 9)), 'the one brought on');
}

function test_workspace_project_a_change_of_days_or_load_asks_for_everybody()
{
	$current = array('status' => 'doing', 'start_date' => null, 'due_date' => '2027-01-01', 'estimate_minutes' => 60, 'department_id' => 0);

	foreach (array('start_date' => '2026-12-30', 'due_date' => '2027-01-02', 'estimate_minutes' => 90, 'department_id' => 2) as $field => $value) {
		pg_assert_same(array(5, 7), ws_assignment_told($current, array(5, 7), array($field => $value) + $current, array(5, 7)), $field);
	}

	pg_assert_same(array(5), ws_assignment_told(null, array(), $current, array(5)), 'a new task');
	pg_assert_same(array(5), ws_assignment_told(array('status' => 'done') + $current, array(5), $current, array(5)), 'a closed one opened');

	$check = workspace_project_story_test_source('ws_assignment_check');
	pg_assert_contains('ws_assignment_told(', $check);
	pg_assert_same(2, substr_count($check, 'foreach ($told as $user_id) {'), 'the department and the days are told of them alone');
}

function test_workspace_project_template_keeps_the_order_of_the_tasks()
{
	// 8 is due first but waits for 6, which waits for 9.
	pg_assert_same(array(9 => array(), 6 => array(0), 8 => array(1), 4 => array()),
		ws_template_tasks_in_order(array(8, 6, 9, 4), array(8 => array(6), 6 => array(9))));
	pg_assert_same(array(3 => array(), 5 => array(), 7 => array(0, 1)),
		ws_template_tasks_in_order(array(3, 5, 7), array(7 => array(3, 5, 99))), 'a task that is not in the template is no link');
	pg_assert_same(array(1, 2), array_keys(ws_template_tasks_in_order(array(1, 2), array(1 => array(2), 2 => array(1)))), 'a loop ends');
	pg_assert_same(array(), ws_template_tasks_in_order(array(), array()));

	$draft = workspace_project_story_test_source('ws_template_from_channel');
	pg_assert_contains("'depends_on'       => \$after", $draft);
	pg_assert_contains('ws_task_links_map(', $draft);
}

function test_workspace_project_template_takes_a_sub_task_as_its_item()
{
	$rows = array(
		array('id' => 12, 'parent_task_id' => 6, 'description' => 'Budget'),
		array('id' => 6, 'parent_task_id' => 0, 'description' => "List\n\n- [ ] Goals\n- [ ] Budget"),
		array('id' => 13, 'parent_task_id' => 6, 'description' => 'Reworded since'),
		array('id' => 14, 'parent_task_id' => 99, 'description' => 'Goals'),
	);

	pg_assert_same(array(6, 13, 14), array_column(ws_template_rows_without_items($rows), 'id'));
	pg_assert_contains('ws_template_rows_without_items(', workspace_project_story_test_source('ws_template_from_channel'));
}

function test_workspace_project_repeat_stays_in_its_archived_channel()
{
	pg_assert_same(array('id' => 2, 'archived_at' => 0), ws_channel_unarchived(array('id' => 2, 'archived_at' => 99)));
	pg_assert_same(null, ws_channel_unarchived(null));

	$spawn = workspace_project_story_test_source('ws_recurrence_spawn');
	pg_assert_contains('ws_channel_unarchived(', workspace_project_story_test_source('ws_recurrence_actor'));
	pg_assert_contains("'channel_archived' => true", $spawn);

	$run = workspace_project_story_test_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function ws_tokens_normalise($text) { return $text; }
function ws_channel($id) { return array('id' => (int) $id, 'archived_at' => 99); }
function ws_channel_unarchived($channel) { return array('archived_at' => 0) + $channel; }
function ws_can_post_channel($viewer, $channel) { return ($channel['archived_at'] === 0) && ($viewer['id'] === 7); }
require PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php';
$data = array('title' => 'Report', 'channel_id' => 2);
echo json_encode(array(
	ws_task_validate(array('id' => 7), $data)['ok'],
	ws_task_validate(array('id' => 7), $data + array('channel_archived' => true))['ok'],
	ws_task_validate(array('id' => 8), $data + array('channel_archived' => true))['ok'],
));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(false, true, false), $run, json_encode($run));
	}
}

function test_workspace_project_no_done_line_in_an_archived_channel()
{
	pg_assert_true((bool) preg_match('/\(\$task\[\'channel_id\'\]\)\[\'archived_at\'\] \?\? 0\) === 0\)\) \{\s+ws_message_system\(/',
		workspace_project_story_test_source('ws_task_set_status')), 'the line is written only while the channel is open');
}

function test_workspace_project_no_approval_reminder_where_no_answer_is_taken()
{
	$run = workspace_project_story_test_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
class db { public static $con = null; }
function mysqli_affected_rows_stub() { return 1; }
$told = array();
function db($sql) { return true; }
function db_items($sql) { return (strpos($sql, 'reminded_at = 0') !== false) ? array(array('id' => 5, 'channel_id' => 2, 'message_id' => 9, 'created_by' => 1)) : array(); }
function db_values($sql) { return array(7, 8); }
function ws_message($id) { return array('id' => $id, 'deleted_at' => 0); }
function ws_channel($id) { return array('id' => $id); }
function ws_rights_for_id($id) { return array('id' => $id); }
function ws_can_post_channel($viewer, $channel) { return $viewer['id'] === 7; }
function ws_notify($user_id, $kind, $data) { global $told; $told[] = $user_id; }
$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');
$start = strpos($source, 'function ws_approvals_run(');
$body = substr($source, $start, strpos($source, "\n}", $start) - $start + 2);
define('WS_APPROVAL_REMIND_BEFORE', 86400);
function ws_approvals_ready() { return true; }
eval(str_replace('mysqli_affected_rows(db::$con)', 'mysqli_affected_rows_stub()', $body));
$result = ws_approvals_run();
echo json_encode(array('told' => $told, 'reminded' => $result['reminded']));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array('told' => array(7), 'reminded' => 1), $run, json_encode($run));
	}
}

function test_workspace_project_task_page_offers_no_file_where_none_may_be_posted()
{
	pg_assert_contains("'can_post' => ws_can_post_channel(\$viewer, \$channel)", workspace_project_story_test_source('ws_task_detail'));
	pg_assert_contains("ws_can_post_channel(\$viewer, ws_channel(\$task['channel_id']))", workspace_project_story_test_source('ws_subtask_list_parts'));

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');
	pg_assert_same(5, substr_count($script, 'mayPost('), 'the cover, its change, the file tile and the Files link ask it');
}
