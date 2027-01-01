<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a pre-order whose day is moved (includes/fn/preorder_day_move.php):
 * the order lines that wait take the new day and keep it once their goods are
 * in, and every writer of a product's pre-order day goes through it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_day_move.php');

/** tests/helpers/preorder_day_move_run.php, run once. Null without pdo_sqlite. */
function _preorder_day_move_run()
{
	static $answer = null;

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');

		return null;
	}

	if ($answer === null) {
		$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/preorder_day_move_run.php') . ' 2>&1');
		$answer = json_decode($out, true);
		pg_assert_true(is_array($answer), 'the run answers: ' . substr($out, 0, 400));
		$answer = (array) $answer;
	}

	return $answer;
}

/** The days of the run's lines, in days from today, with these in place of the ones sold with. */
function _preorder_day_move_days($run, array $moved)
{
	return array_replace($run['sold'], $moved);
}

function test_preorder_day_move_waiting_lines_take_the_day()
{
	$run = _preorder_day_move_run();

	if (!$run) {
		return;
	}

	$later = _preorder_day_move_days($run, array('waits' => 70, 'a part was given' => 70, 'a set' => 70));
	pg_assert_same(array(3, $later), $run['later'], 'the lines that wait, a set with them; none that has its goods, was sent, is a year old or of an earlier run');
	pg_assert_same(array(0, $later), $run['again'], 'the same save again writes nothing');
	pg_assert_contains(': 3.', $run['said'], 'how many lines were written is said');

	$earlier = _preorder_day_move_days($run, array('waits' => 10, 'a part was given' => 10));
	pg_assert_same(array(3, $earlier), $run['earlier'], 'an earlier day too; the set waits for its other part');
	pg_assert_same(1, $run['file'][0]);
	pg_assert_same(50, $run['file'][1]['a file'], 'a file that is not open yet');
	pg_assert_same(20, $run['file'][1]['a file that opened'], 'an opened one keeps its day');
}

function test_preorder_day_move_both_or_neither()
{
	$run = _preorder_day_move_run();

	if (!$run) {
		return;
	}

	pg_assert_same(array(false, $run['file'][1], 10), $run['refused'], 'lines that cannot be written: the product keeps its day');
	pg_assert_true($run['thrown'], 'a save that fails leaves no transaction open');
}

function test_preorder_day_move_taken_off_and_on_again()
{
	$run = _preorder_day_move_run();

	if (!$run) {
		return;
	}

	pg_assert_same(array(0, $run['file'][1]), $run['taken off'], 'taken off, the lines keep the last day');
	pg_assert_same(array(0, $run['file'][1]), $run['second run'], 'a second pre-order is not a moved one');
	pg_assert_same(10, $run['second run moved'][1]['waits'], 'nor do its moves reach the lines of the first');
}

function test_preorder_day_move_what_is_a_move()
{
	$runs = array('preorder' => '1', 'preorder_date' => '2027-01-20');
	$to = function ($day, $on = 1) {
		return array('preorder' => $on, 'preorder_date' => $day);
	};

	pg_assert_true(pg_preorder_day_moves($runs, $to('2027-03-10'), '2027-01-01'), 'later');
	pg_assert_true(pg_preorder_day_moves($runs, $to('2027-01-05'), '2027-01-01'), 'earlier');
	pg_assert_false(pg_preorder_day_moves($runs, $to('2027-01-20'), '2027-01-01'), 'the same day');
	pg_assert_false(pg_preorder_day_moves($runs, $to('2027-03-10'), '2027-01-20'), 'its day has come: nothing waits');
	pg_assert_false(pg_preorder_day_moves($runs, $to(null, 0), '2027-01-01'), 'taken off');
	pg_assert_false(pg_preorder_day_moves(array('preorder' => '0') + $runs, $to('2027-03-10'), '2027-01-01'), 'turned on');
	pg_assert_false(pg_preorder_day_moves($runs, null, '2027-01-01'), 'a save without it');
	pg_assert_false(pg_preorder_day_moves(false, $to('2027-03-10'), '2027-01-01'), 'no product');
}

// Whoever writes products.preorder_date of a product that may have orders
// does it through pg_preorder_day_save(). A file that begins to write the day
// has to be added here, with that call.
function test_preorder_day_move_every_door()
{
	$through = array('includes/api/resources/products.php', 'includes/workspace/product_reach_fields.php', 'product_builder.php');
	// The columns' own reader, and a copy: a new product, which has no orders.
	$others = array('includes/fn/preorder.php', 'includes/fn/product_copy_parts.php');
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$name = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($name, -4) !== '.php') || (strpos($name, 'data/') === 0) || (strpos($name, 'includes/migrations/') === 0)
			|| (strpos((string) file_get_contents($file->getPathname()), 'preorder') === false)) {
			continue;
		}

		$code = php_strip_whitespace($file->getPathname());

		if (preg_match('/pg_preorder_from_post\(|api_products_preorder_(read|param)\(|UPDATE products\b[^;]*\bpreorder_date\s*=/', $code)) {
			$found[] = $name;
			pg_assert_same(in_array($name, $through, true), strpos($code, 'pg_preorder_day_save(') !== false, $name . ' writes the day through pg_preorder_day_save()');
		}
	}

	sort($found);
	$expected = array_merge($through, $others);
	sort($expected);
	pg_assert_same($expected, $found, 'the files that write a pre-order day');
}
