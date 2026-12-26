<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the question whether a pre-order is out (includes/fn/preorder.php,
 * pg_preorder_out_lately()): the same answer as before the latest day sold was
 * kept, no read of the order lines for a shop that sells none, and every
 * writer of a line's day known.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/** What tests/helpers/preorder_out_run.php prints, or null without SQLite. */
function preorder_out_result()
{
	static $result = null;

	if (($result === null) && class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true) && function_exists('exec') && (PHP_BINARY !== '')) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . escapeshellarg(__DIR__ . '/helpers/preorder_out_run.php') . ' 2>&1', $lines);
		$result = json_decode(implode("\n", $lines), true);
		$result = is_array($result) ? $result : array('error' => implode("\n", $lines));
	}

	return $result;
}

function test_preorder_out_answers_as_before()
{
	$result = preorder_out_result();

	if ($result === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same('', $result['error'] ?? '');
	pg_assert_same(array(), array_slice($result['wrong'], 0, 5), 'a shape answered otherwise');
	pg_assert_true(($result['shapes'] > 6000) && ($result['yes'] > 1000) && ($result['yes'] < $result['shapes'] - 1000), 'both answers are well tried');
	pg_assert_same(array(90, 'orders.order_date', 0), $result['before the upgrade']);
}

function test_preorder_out_reads_the_lines_once_for_a_shop_without_one()
{
	$result = preorder_out_result();

	if ($result === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1, 0), $result['first'], 'the latest day is read, the orders are not');
	pg_assert_same(array(0, 2), $result['later'], 'the products and the kept day');
	pg_assert_same(0, $result['same request'], 'the clock went on, the answer serves');
	pg_assert_true($result['a minute on'] > 0, 'a long job asks again');
	pg_assert_true($result['other days'] > 0, 'another question is its own');
}

function test_preorder_out_knows_of_a_sale()
{
	$result = preorder_out_result();

	if ($result === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array('2027-04-30', true), $result['sold meanwhile'], 'sold while the lines were read');
	pg_assert_same(0, $result['notes again'], 'a day already kept is not written');
	pg_assert_same(0, $result['kept after a sale']);
	pg_assert_same(array(0, '2027-04-30'), $result['earlier day']);
	pg_assert_same(array('2027-05-20', true), $result['later day'], 'the day is raised before the line has it');
}

// The kept day is right only while nothing else gives a line one.
function test_preorder_out_one_writer_of_the_lines_day()
{
	$writers = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		// A statement ends at its closing quote; an INSERT's list of columns
		// stands in the same piece.
		if ((strpos($source, 'preorder_date') !== false) && preg_match_all('/\b(?:UPDATE|INTO)\s+`?order_items\b[^"]*/', $source, $found)) {
			foreach ($found[0] as $statement) {
				$set = preg_split('/\sWHERE\s/', $statement)[0];

				if (preg_match('/\bpreorder_date\b`?\s*[=,)]/', $set)) {
					$writers[] = $path;
				}
			}
		}
	}

	pg_assert_same(array('includes/fn/preorder.php'), $writers);
	$source = pg_test_function_source('pg_preorder_line_store');
	pg_assert_true(strpos($source, 'pg_preorder_day_sold_note(') < strpos($source, 'UPDATE order_items'), 'the day is raised first');
}
