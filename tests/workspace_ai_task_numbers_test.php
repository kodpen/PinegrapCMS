<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task searched for by its number as the screens write it
 * (includes/workspace/task_numbers.php) by Pinegrap AI's search_records and
 * the # list: one number or a list, a number not found named as such, a
 * task the filters leave out never said to be missing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/task_numbers.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_numbers.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/search_ai.php');

// search_records over made-up tasks: each query's answer. Task 18 is hidden
// from the asker, 28 is done, 30 is named by its title alone.
function pg_test_task_numbers_search($queries, $args = array('status' => 'open'))
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
require $pg_dir . "/../tests/helpers/sqlite.php";
$pdo = pg_test_sqlite();
function e($text) { return str_replace("\'", "\'\'", (string) $text); }
function escape_like($text) { return $text; }
function pg_trim_letters($text, $letters) { return trim($text, $letters); }
function lang($text) { return ($text === "T") ? "G" : $text; }
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function ws_task_live_sql($alias = "") { return (($alias !== "") ? $alias . "." : "") . "recycled_at = 0"; }
function ws_task_statuses() { return array("todo" => "To do", "done" => "Done", "cancelled" => "Cancelled"); }
function ws_can_see_task($asker, $task) { return ((int) $task["id"] !== 18); }
function ws_ai_seen_add(&$state, $text) { $state["seen"][] = $text; }
function ws_refs_resolve($asker, $tokens) {
	$out = array();
	foreach ($tokens as $token) { $out["task:" . $token["id"]] = array("known" => ($token["id"] !== 18), "label" => "G-" . $token["id"], "meta" => "", "status" => ""); }
	return $out;
}
$pdo->exec("CREATE TABLE ws_tasks (id INT, title TEXT, status TEXT, due_date TEXT, channel_id INT DEFAULT 0, recycled_at INT DEFAULT 0)");
foreach (array(array(10, "Paint", "todo"), array(13, "Shelf", "todo"), array(17, "Lamp", "todo"), array(18, "Pay", "todo"), array(28, "Door", "done"), array(30, "After G-17 the rest", "todo")) as $row) {
	$pdo->exec("INSERT INTO ws_tasks (id, title, status, due_date) VALUES (" . $row[0] . ", \'" . $row[1] . "\', \'" . $row[2] . "\', \'2026-12-0" . ($row[0] % 9 + 1) . "\')");
}
$pdo->exec("INSERT INTO ws_tasks (id, title, status, recycled_at) VALUES (40, \'Gone\', \'todo\', 5)");
for ($id = 101; $id <= 130; $id++) { $pdo->exec("INSERT INTO ws_tasks (id, title, status) VALUES (" . $id . ", \'Row\', \'todo\')"); }
require $pg_dir . "/includes/workspace/search_ai.php";
$out = array();
foreach (' . var_export($queries, true) . ' as $query) {
	$state = array();
	$told = ws_search_ai_records(array("id" => 7), $state, "task", mb_substr($query, 0, 100), array("query" => $query) + ' . var_export($args, true) . ');
	$out[] = array("ids" => array_map(function ($tag) { return (int) preg_replace("/\D/", "", $tag); }, array_column($told["results"], "tag")), "seen" => count($state["seen"] ?? array())) + $told;
}
echo json_encode($out);');
}

function test_ws_task_numbers_asked_reads_one_number_or_a_list()
{
	foreach (array(
		'G-17' => array(17 => 'G-17'), ' t-17 ' => array(17 => 't-17'), '#17' => array(17 => '#17'), '17' => array(17 => '17'),
		'G-10, G-13, G-17' => array(10 => 'G-10', 13 => 'G-13', 17 => 'G-17'),
		'G-10, G-13 ve G-17' => array(10 => 'G-10', 13 => 'G-13', 17 => 'G-17'),
		'T-10 and T-13' => array(10 => 'T-10', 13 => 'T-13'), 'G-10 G-13' => array(10 => 'G-10', 13 => 'G-13'),
		'G-10; #13, G-10' => array(10 => 'G-10', 13 => '#13'), '10, 13' => array(10 => '10', 13 => '13'),
		'17,5' => array(), '2026 12' => array(), 'G-17 lamp' => array(), 'and' => array(), 'G-0' => array(), '' => array(), 'A-4 paper' => array(),
	) as $typed => $numbers) {
		pg_assert_same($numbers, ws_task_numbers_asked((string) $typed), json_encode((string) $typed));
	}
}

function test_a_filtered_search_finds_a_task_by_its_written_number()
{
	list($one, $sign, $bare) = pg_test_task_numbers_search(array('G-17', '#17', '17'));

	pg_assert_same(array(17, 30), $one['ids'], 'the task, then the title that holds the words');
	pg_assert_same(array(array(17), array(17)), array($sign['ids'], $bare['ids']));
	pg_assert_same(2, $one['count']);
	pg_assert_same(2, $one['seen'], 'a change may be proposed for them');
	pg_assert_false(isset($one['not_found']) || isset($one['outside_filters']));

	// No task has the number: a title that holds it is still found.
	pg_assert_same(array(30), pg_test_task_numbers_search(array('After G-17'))[0]['ids']);
}

function test_a_list_of_numbers_is_one_search_and_names_what_it_did_not_find()
{
	list($told) = pg_test_task_numbers_search(array('G-10, G-13, G-17, G-18, G-28, G-40 ve G-99'));

	pg_assert_same(array(10, 13, 17), array_values(array_intersect(array(10, 13, 17), $told['ids'])));
	pg_assert_same(array(3, 3), array(count($told['ids']), $told['count']));
	pg_assert_same(array('G-18', 'G-40', 'G-99'), $told['not_found'], 'hidden, in the bin and never made read the same');
	pg_assert_same(array(array('<#task:28>', 'done')), array_map(function ($task) {
		return array($task['tag'], $task['status']);
	}, $told['outside_filters']), 'a finished task is there');
	pg_assert_same(4, $told['seen']);
	pg_assert_contains('not_found', $told['note']);
	pg_assert_contains('outside_filters', $told['note']);
	pg_assert_false(isset($told['not_looked_for']));

	// Nothing under the filters, and still not said to be missing.
	list($told) = pg_test_task_numbers_search(array('G-28'));
	pg_assert_same(array(0, array('<#task:28>')), array($told['count'], array_column($told['outside_filters'], 'tag')));
	pg_assert_false(isset($told['not_found']));
}

// The list is read from the whole query, not from the first 100 characters
// of it, which end in the middle of a number.
function test_a_long_list_of_numbers_is_read_whole_up_to_one_page()
{
	$numbers = function ($from, $to) {
		return implode(', ', array_map(function ($id) {
			return 'G-' . $id;
		}, range($from, $to)));
	};
	list($page, $over) = pg_test_task_numbers_search(array($numbers(101, 120), $numbers(101, 123)));

	pg_assert_same(20, count(array_intersect(range(101, 120), $page['ids'])));
	pg_assert_false(isset($page['not_found']) || isset($page['not_looked_for']));
	pg_assert_same(20, count(array_intersect(range(101, 120), $over['ids'])));
	pg_assert_same(array('G-121', 'G-122', 'G-123'), $over['not_looked_for']);
	pg_assert_false(isset($over['not_found']), 'one not looked for is not missing');
}

// Without a filter a list goes the same way; one number is found by the
// # list's search, which reads it in the screens' writing too.
function test_a_search_without_filters_reads_the_numbers_too()
{
	list($told) = pg_test_task_numbers_search(array('G-10, G-28, G-99'), array());

	pg_assert_same(array(10, 28), $told['ids']);
	pg_assert_same(array('G-99'), $told['not_found']);
	pg_assert_contains("(\$type === 'task') && (count(ws_task_numbers_asked((string) (\$args['query'] ?? ''))) > 1)", pg_test_function_source('ws_ai_tool_run'));
	pg_assert_contains('ws_task_number_asked($query)', pg_test_function_source('ws_ref_search'));
}
