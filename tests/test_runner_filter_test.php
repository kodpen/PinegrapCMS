<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How tools/test.php finds what to run: which test files a filter matches,
 * read as text, and which functions a test file has just declared, read from
 * the end of PHP's own list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_runner_filter_matches_a_file_by_its_name_or_its_tests()
{
	$source = "<?php\n// The refund of a gift card.\nfunction cart_helper_total() {}\n"
		. "function test_cart_Total_is_whole() {}\nif (true) {\n\tfunction  test_cart_empty() {}\n}\n";

	pg_assert_true(pg_test_file_is_wanted('cart_test.php', $source, ''), 'no filter');
	pg_assert_true(pg_test_file_is_wanted('cart_test.php', $source, 'cart_test'), 'the file name');
	pg_assert_true(pg_test_file_is_wanted('cart_test.php', $source, 'total_is'), 'a test, under the lower case name PHP lists');
	pg_assert_true(pg_test_file_is_wanted('cart_test.php', $source, 'cart_empty'), 'a test declared under a condition');
	pg_assert_false(pg_test_file_is_wanted('cart_test.php', $source, 'refund'), 'a word of a comment');
	pg_assert_false(pg_test_file_is_wanted('cart_test.php', $source, 'helper_total'), 'a function that is no test');
	pg_assert_false(pg_test_file_is_wanted('cart_test.php', $source, 'Total_is'), 'the filter itself keeps its case');
}

// PHP adds a new function at the end of the list, however it is declared.
function test_runner_filter_new_functions_are_the_end_of_the_list()
{
	$before = get_defined_functions()['user'];

	eval('if (true) { function pg_runner_filter_z() { function pg_runner_filter_inner() {} } }
		function pg_runner_filter_a() {}
		$closure = function () {}; $closure();');
	pg_runner_filter_z();

	$after = get_defined_functions()['user'];
	$count = count($before);

	pg_assert_same($before, array_slice($after, 0, $count), 'the functions before keep their places');
	pg_assert_same(
		array('pg_runner_filter_a', 'pg_runner_filter_z', 'pg_runner_filter_inner'),
		pg_test_functions_after($after, $count, $before[$count - 1]),
		'the new ones follow in the order they were declared');
}

function test_runner_filter_a_list_in_another_order_stops_the_run()
{
	pg_assert_same(array('c'), pg_test_functions_after(array('a', 'b', 'c'), 2, 'b'), 'in order');
	pg_assert_same(array('a'), pg_test_functions_after(array('a'), 0, ''), 'nothing filed yet');
	pg_assert_same(array(), pg_test_functions_after(array('a', 'b'), 2, 'b'), 'nothing new');

	foreach (array(array('a', 'c', 'b'), array('a')) as $functions) {
		$stopped = false;

		try {
			pg_test_functions_after($functions, 2, 'b');
		} catch (RuntimeException $exception) {
			$stopped = true;
		}

		pg_assert_true($stopped, implode(' ', $functions));
	}
}

// A run in parts gives every file to one of them, whatever their number.
function test_runner_parts_share_out_every_file_once()
{
	foreach (array(0, 1, PG_TEST_PART_FILES - 1, PG_TEST_PART_FILES, PG_TEST_PART_FILES + 1, 1234) as $count) {
		$files = array();

		for ($index = 0; $index < $count; $index++) {
			$files[] = 'file_' . $index . '_test.php';
		}

		$given = array();

		for ($part = 0; $part < ceil($count / PG_TEST_PART_FILES); $part++) {
			$share = pg_test_part_files($files, $part);
			pg_assert_true(count($share) > 0, $count . ' files: part ' . $part . ' has some');
			$given = array_merge($given, $share);
		}

		pg_assert_same($files, $given, $count . ' files');
	}
}

// The parts' answers as one: red for a test that failed, a part that ended
// early or with another exit code, and a file left out or run twice.
function test_runner_parts_are_red_where_one_run_would_be()
{
	$told = function ($files, $passed, $failed = 0, $red = array()) {
		return array('passed' => $passed, 'failed' => $failed, 'errors' => 0, 'assertions' => 10, 'red' => $red, 'slow' => array(), 'files' => $files);
	};
	$answer = function ($code, $told) {
		return array('code' => $code, 'told' => $told);
	};
	$files = array('a_test.php', 'b_test.php');
	$first = $answer(0, $told(array('a_test.php'), 3));

	$total = pg_test_parts_total(array($first, $answer(0, $told(array('b_test.php'), 2))), $files, '');
	pg_assert_same(array(5, 0, 20, array()), array($total['passed'], $total['failed'], $total['assertions'], $total['problems']), 'all green');

	$total = pg_test_parts_total(array($first, $answer(1, $told(array('b_test.php'), 1, 1, array('b_test.php test_b()')))), $files, '');
	pg_assert_same(array(4, 1, array('b_test.php test_b()'), array()), array($total['passed'], $total['failed'], $total['red'], $total['problems']), 'a test failed');

	foreach (array(
		'ended early' => array($answer(255, null), 'part 2 ended before its last test (exit code 255)'),
		'ended early with code 0' => array($answer(0, null), 'part 2 ended before its last test (exit code 0)'),
		'another exit code' => array($answer(139, $told(array('b_test.php'), 2)), 'part 2 ended with exit code 139'),
		'a file left out' => array($answer(0, $told(array(), 0)), 'b_test.php was given to 0 parts'),
		'a file run twice' => array($answer(0, $told(array('a_test.php', 'b_test.php'), 5)), 'a_test.php was given to 2 parts'),
	) as $name => $case) {
		$total = pg_test_parts_total(array($first, $case[0]), $files, '');
		pg_assert_same(array($case[1]), $total['problems'], $name);
	}

	$total = pg_test_parts_total(array($answer(0, $told(array('a_test.php'), 0)), $answer(0, $told(array('b_test.php'), 0))), $files, 'nothing');
	pg_assert_same(array('No tests matched: nothing'), $total['problems'], 'a filter that matches nothing');
}
