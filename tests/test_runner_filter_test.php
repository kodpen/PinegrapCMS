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
