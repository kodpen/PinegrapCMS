<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the links between workspace tasks
 * (includes/workspace/task_links.php, assets/js/workspace_task_links.js):
 * the list a task waits for after the API's blocked_by replaces it keeps the
 * links the reader cannot see and so counts them against the limit; a task
 * named as waiting for itself is told so; and the drawer's open blockers
 * follow a link added or taken off, so starting the task asks first only
 * while it really waits.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_links.php');

function workspace_task_links_hunt_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// The list after a replace: the wanted ids, plus the current links the
// reader cannot see, which ws_task_links_set() keeps.
function test_task_links_after_set_keeps_hidden_links()
{
	pg_assert_same(array(5, 6), ws_task_links_after_set(array(1, 2), array(), array(5, 6)), 'nothing hidden');
	pg_assert_same(array(2, 5), ws_task_links_after_set(array(1, 2), array(2), array(5)), 'the hidden link stays');
	pg_assert_same(array(2, 5), ws_task_links_after_set(array(1, 2), array(2), array(2, 5)), 'a hidden link named again is counted once');
	pg_assert_same(array(), ws_task_links_after_set(array(), array(9), array()), 'a hidden task that is not linked is no link');
	pg_assert_same(array(3), ws_task_links_after_set(array(), array(), array(3, 3, 0, -1)), 'repeats and bad ids dropped');
}

// The check counts the list after the replace, not only the wanted ids, so
// ws_task_links_set() is never stopped by the limit half way, after some
// links were already taken off.
function test_task_links_check_counts_the_kept_links()
{
	$source = workspace_task_links_hunt_source('includes/workspace/task_links.php');
	$check = substr($source, strpos($source, 'function ws_task_links_check('));
	$check = substr($check, 0, strpos($check, "\n}\n"));

	pg_assert_contains('ws_task_links_after_set(', $check, 'the check counts the list after the replace');
}

// The check names a task that waits for itself as such, as the drawer does.
function test_task_links_check_self_message()
{
	$source = workspace_task_links_hunt_source('includes/workspace/task_links.php');
	$check = substr($source, strpos($source, 'function ws_task_links_check('));
	$check = substr($check, 0, strpos($check, "\n}\n"));

	pg_assert_contains("'self'", $check, 'the self answer is told apart');
	pg_assert_contains("lang('A task cannot wait for itself.')", $check);
}

// Runs the drawer's twin in Node; null when Node cannot run.
function workspace_task_links_hunt_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgtl');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . workspace_task_links_hunt_source('assets/js/workspace_task_links.js') . "\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The open tasks in front, in the shape ws_task_links_open_map() gives the
// task's brief: what the status menu asks about before starting it.
function test_task_links_js_open_blockers()
{
	$links = array(
		'blocked_by' => array(
			array('id' => 4, 'number' => '#4', 'title' => 'A', 'open' => true, 'visible' => true),
			array('id' => 5, 'number' => '#5', 'title' => 'B', 'open' => false, 'visible' => true),
			array('id' => 6, 'number' => '#6', 'title' => '', 'open' => true, 'visible' => false),
		),
		'blocks' => array(array('id' => 9, 'number' => '#9', 'open' => true)),
	);

	$got = workspace_task_links_hunt_node('console.log(JSON.stringify([window.PGWsTaskLinks.openBlockers(' . json_encode($links) . '), window.PGWsTaskLinks.openBlockers({ blocked_by: [] }), window.PGWsTaskLinks.openBlockers(null)]));');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('id' => 4, 'number' => '#4'), array('id' => 6, 'number' => '#6')), $got[0], 'open ones only, hidden ones too');
	pg_assert_same(array(), $got[1]);
	pg_assert_same(array(), $got[2]);
}

// A link added or taken off in the drawer sets the task's open blockers, so
// the status menu asks before In progress only while the task waits.
function test_task_links_drawer_updates_blocked_by()
{
	$script = workspace_task_links_hunt_source('assets/js/workspace_task_links.js');
	$changed = substr($script, strpos($script, 'function changed(links)'));
	$changed = substr($changed, 0, strpos($changed, "\n        }\n"));

	pg_assert_contains('task.blocked_by = openBlockers(links);', $changed);
}
