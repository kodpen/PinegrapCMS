<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The units an order's refunds gave back, by returns and by lines on the
 * order screen, and what follows from them for reviews, review requests and
 * surveys (pg_order_line_given_back_sql(), pg_review_order_refunded()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An SQLite connection with the functions MySQL has and SQLite may not.
// Null without pdo_sqlite.
function _refunded_units_db()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$own = class_exists('Pdo\\Sqlite');
	$class = $own ? 'Pdo\\Sqlite' : 'PDO';
	$add = $own ? 'createFunction' : 'sqliteCreateFunction';
	$db = new $class('sqlite::memory:');
	$db->$add('CONCAT', function () {
		return implode('', func_get_args());
	});
	$db->$add('GREATEST', function ($a, $b) {
		return max((int) $a, (int) $b);
	}, 2);
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, quantity INT)');
	$db->exec('CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, refunded_at INT, refund_amount INT)');
	$db->exec('CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)');
	$db->exec('CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT, notes TEXT)');

	return $db;
}

// Every shape of note and return: the units in SQL, held to the line's
// quantity, are those pg_credit_points_units_taken() counts.
function test_refunded_units_sql_agrees_with_the_counter()
{
	$db = _refunded_units_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	// notes; returns as units => refund amount, null for one not refunded;
	// what line 12 (of three units) gave back.
	$cases = array(
		'nothing'                               => array(array(), array(), 0),
		'one unit by lines'                     => array(array('lines:12=1'), array(), 1),
		'with points and shipping'              => array(array('points:5 lines:112=3,12=2,-1=1'), array(), 2),
		'two refunds by lines'                  => array(array('lines:12=1', 'lines:12=2'), array(), 3),
		'another line, the shipping alone'      => array(array('lines:112=1', 'lines:-1=1'), array(), 0),
		'invoiced: the order lines count'       => array(array('lines@77:12=3 points-lines:12=1,31=1'), array(), 1),
		'invoiced before the order lines'       => array(array('lines@77:12=3'), array(), 0),
		'text after the list, a fraction'       => array(array('lines:12=2.00 more', 'lines:12=1 more'), array(), 3),
		'an amount without lines'               => array(array(null, ''), array(), 0),
		'a paid return'                         => array(array(), array(array(2, 500)), 2),
		'the same unit by lines and recorded'   => array(array('lines:12=1'), array(array(1, 0)), 1),
		'recorded units above those by lines'   => array(array('lines:12=1'), array(array(2, 0)), 2),
		'another unit by a paid return'         => array(array('lines:12=1'), array(array(1, 500)), 2),
		'every way at once'                     => array(array('lines:12=1'), array(array(1, 500), array(1, 0)), 2),
		'a return not refunded'                 => array(array('lines:12=1'), array(array(2, null)), 1),
	);
	$id = 0;

	foreach ($cases as $label => $case) {
		$db->exec('DELETE FROM order_items');
		$db->exec('DELETE FROM order_returns');
		$db->exec('DELETE FROM order_return_items');
		$db->exec('DELETE FROM order_refunds');
		$db->exec('INSERT INTO order_items VALUES (12, 5, 3)');
		// Another order's refund never counts.
		$db->exec("INSERT INTO order_refunds (order_id, refund_type, notes) VALUES (6, 'refund', 'lines:12=3')");
		$counts = array('screen' => 0, 'paid' => 0, 'recorded' => 0);

		foreach ($case[0] as $note) {
			$db->prepare("INSERT INTO order_refunds (order_id, refund_type, notes) VALUES (5, 'refund', ?)")->execute(array($note));
		}

		$counts['screen'] = pg_credit_points_screen_noted($case[0])[12] ?? 0;

		foreach ($case[1] as $return) {
			$id++;
			$db->prepare('INSERT INTO order_returns VALUES (?, 5, ?, ?)')->execute(array($id, ($return[1] === null) ? 0 : 1, (int) $return[1]));
			$db->prepare('INSERT INTO order_return_items VALUES (?, 12, ?)')->execute(array($id, $return[0]));

			if ($return[1] !== null) {
				$counts[$return[1] > 0 ? 'paid' : 'recorded'] += $return[0];
			}
		}

		$units = (int) $db->query('SELECT ' . pg_order_line_given_back_sql('order_items', true, true, true) . ' FROM order_items')->fetchColumn();
		pg_assert_same($case[2], $units, $label);
		pg_assert_same(pg_credit_points_units_taken(3, $counts), min(3, $units), $label . ': as the counter reads it');
	}
}

// What the database lacks is not asked.
function test_refunded_units_sql_before_the_columns()
{
	pg_assert_same('', pg_order_line_given_back_sql('l', false, false), 'neither');
	pg_assert_same(pg_order_line_refunded_sql('l'), pg_order_line_given_back_sql('l', false, true), 'no returns');
	pg_assert_same(pg_order_line_returned_sql('l'), pg_order_line_given_back_sql('l', true, false), 'no notes');
	pg_assert_false(strpos(pg_order_line_given_back_sql('l', true, true, false), 'refund_amount') !== false, 'every return counts as paid');
}

// Only the digits of a pair are cast: an UPDATE under a strict sql_mode
// refuses the rest of the list as a number.
function test_refunded_units_cast_digits_alone()
{
	$db = _refunded_units_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$db->exec('INSERT INTO order_items VALUES (12, 5, 3)');
	$db->exec("INSERT INTO order_refunds (order_id, refund_type, notes) VALUES (5, 'refund', 'lines:12=2,13=1')");
	$sql = str_replace('AS UNSIGNED', 'AS TEXT', pg_order_line_refunded_sql('order_items'));
	$sql = preg_replace('/COALESCE\(SUM\((.+)\), 0\) FROM/', '($1) FROM', $sql);
	pg_assert_same('2', (string) $db->query('SELECT ' . $sql . ' FROM order_items')->fetchColumn());
}

// Both ways a line's money goes back make one call, once the refund is
// written: the note it is read from is on that row.
function test_refunded_units_both_ways_have_the_same_follow_up()
{
	require_once(__DIR__ . '/helpers/source_reader.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');

	foreach (array('pg_return_refund_book', 'pg_order_refund_book') as $way) {
		$source = pg_test_function_source($way);
		pg_assert_same(1, substr_count($source, 'pg_review_order_refunded('), $way);
		pg_assert_true(strpos($source, 'INSERT INTO order_refunds') < strpos($source, 'pg_review_order_refunded('), $way . ': after the refund row');
		pg_assert_false(strpos($source, 'pg_review_request_cancel(') !== false, $way . ': by the one function');
	}

	pg_assert_contains('return pg_return_refund_book(', pg_test_function_source('pg_return_refund'), 'a return is booked there');
	pg_assert_contains('pg_order_refund_book(', pg_test_function_source('pg_order_refund_send_locked'), 'a refund of the order too');

	$follow = pg_test_function_source('pg_review_order_refunded');
	pg_assert_contains('pg_review_refresh_order($order_id);', $follow, 'the ratings');
	pg_assert_contains('if (pg_return_order_fully_refunded($order_id)) {', $follow, 'an order with a unit left keeps its request');
	pg_assert_contains('pg_review_request_cancel($order_id);', $follow);
	pg_assert_contains("pg_feedback_cancel_record('order', \$order_id);", $follow);
	pg_assert_contains("pg_order_line_given_back_sql('order_items')", pg_test_function_source('pg_return_order_fully_refunded'), 'both ways count');
	pg_assert_contains("pg_order_line_given_back_sql('order_items'", pg_test_function_source('pg_review_refunded_quantity_sql'), 'and for the review');
}
