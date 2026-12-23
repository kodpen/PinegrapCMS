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
