<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reads kept while an order page is drawn (pg_db_keeping() in
 * includes/fn/core.php): what a cart of many lines asks the database, that
 * every answer is the one it had, and that no kept answer outlives a write of
 * the same request. The cart runs in tests/helpers/db_kept_reads_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function db_kept_reads_test_run($lines, $max = null)
{
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/db_kept_reads_run.php') . ' ' . (int) $lines . (($max === null) ? '' : (' ' . (int) $max)) . ' 2>&1', $output);
	$answer = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($answer), 'the cart is drawn: ' . (is_array($answer) ? '' : implode("\n", $output)));

	return $answer;
}

function test_db_kept_reads_change_no_answer_and_do_not_grow_with_the_lines()
{
	if (!in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : array(), true)) {
		return;
	}

	$few = db_kept_reads_test_run(8);
	$many = db_kept_reads_test_run(40);

	pg_assert_same($few['plain'], $few['kept'], 'the same answers with 8 lines');
	pg_assert_same($many['plain'], $many['kept'], 'the same answers with 40 lines');
	pg_assert_same(count($few['kept_ran']), count($many['kept_ran']), 'as many reads with 40 lines as with 8');
	pg_assert_true(count($many['plain_ran']) > count($few['plain_ran']), 'without it the reads grow');
	pg_assert_same(array_values(array_unique($many['kept_ran'])), $many['kept_ran'], 'nothing is asked twice');

	$countries = array_filter($many['kept_ran'], function ($sql) { return strpos($sql, "SELECT id FROM countries WHERE code = 'US'") === 0; });
	pg_assert_same(1, count($countries), 'a country is looked up once');
	pg_assert_same(0, $many['left'], 'nothing is kept after the page');
}

function test_db_kept_reads_stop_at_the_limit_with_the_same_answers()
{
	$rows = pg_db_keeping(function () {
		for ($i = 1; $i <= PG_DB_KEPT_MAX + 5; $i++) {
			pg_db_keep('db_value', 'SELECT a FROM b WHERE id = ' . $i, $i);
		}

		// A question already kept takes its other answers and a newer one.
		pg_db_keep('db_item', 'SELECT a FROM b WHERE id = 1', array('a' => 1));
		pg_db_keep('db_value', 'SELECT a FROM b WHERE id = 2', 'new');

		return array(count(pg_db_kept()['answers']), pg_db_kept_answer('db_value', 'SELECT a FROM b WHERE id = ' . PG_DB_KEPT_MAX),
			pg_db_kept_answer('db_value', 'SELECT a FROM b WHERE id = ' . (PG_DB_KEPT_MAX + 1)), pg_db_kept_answer('db_item', 'SELECT a FROM b WHERE id = 1'),
			pg_db_kept_answer('db_value', 'SELECT a FROM b WHERE id = 2'));
	});

	pg_assert_same(array(PG_DB_KEPT_MAX, array(PG_DB_KEPT_MAX), null, array(array('a' => 1)), array('new')), $rows, 'nothing more is kept past the limit');

	if (!in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : array(), true)) {
		return;
	}

	// The cart of 40 lines with room for 5 answers, and with room for none.
	foreach (array(5, 0) as $max) {
		$run = db_kept_reads_test_run(40, $max);
		pg_assert_same($max, $run['held'], 'answers held with a limit of ' . $max);
		pg_assert_same($run['plain'], $run['kept'], 'the same answers with a limit of ' . $max);
		pg_assert_same(array(true, '8.250', '9.000', 'Changed', '40', '39'), $run['saved'], 'a save is seen with a limit of ' . $max);
	}

	$run = db_kept_reads_test_run(40);
	pg_assert_true($run['held'] < PG_DB_KEPT_MAX, 'a cart of 40 lines stays under the limit');
}

function test_db_kept_reads_do_not_outlive_a_write()
{
	if (!in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : array(), true)) {
		return;
	}

	$run = db_kept_reads_test_run(8);

	pg_assert_same(array(true, '8.250', '9.000', 'Changed', '8', '7'), $run['saved'], 'a page that saves and draws again shows what it saved');
}

function test_db_kept_reads_words_of_a_write()
{
	foreach (array(
		'SELECT id FROM orders' => array(),
		'SHOW COLUMNS FROM config' => array(),
		"UPDATE order_items SET price = '1' WHERE id = '2'" => array('order_items'),
		'INSERT IGNORE INTO `ship_tos` (id) VALUES (1)' => array('ship_tos'),
		'REPLACE INTO files (id) VALUES (1)' => array('files'),
		"DELETE FROM order_items\nWHERE id = 3" => array('order_items'),
		'DELETE FROM banned' => array('banned'),
	) as $sql => $words) {
		pg_assert_same($words, pg_db_written_words($sql), $sql);
	}

	// Both tables of a joined update go.
	$joined = pg_db_written_words('UPDATE order_items JOIN ship_tos ON ship_tos.id = order_items.ship_to_id SET order_items.price = 1');
	pg_assert_true(in_array('order_items', $joined, true) && in_array('ship_tos', $joined, true), 'joined update');

	// What is not plain, and a lock another request may have held, drop all.
	foreach (array("SELECT GET_LOCK('a', 5)", 'SELECT id FROM orders WHERE id = 1 FOR UPDATE', 'TRUNCATE TABLE orders', 'START TRANSACTION', 'COMMIT', '(SELECT 1)') as $sql) {
		pg_assert_same(null, pg_db_written_words($sql), $sql);
	}
}

function test_db_kept_reads_keep_only_plain_reads()
{
	pg_assert_true(pg_db_keepable("\n SELECT id FROM offers WHERE start_date <= CURRENT_DATE()"), 'a plain read');

	foreach (array('SELECT NOW()', 'SELECT id FROM a ORDER BY RAND()', 'SELECT LAST_INSERT_ID()', "SELECT GET_LOCK('a', 1)", 'SELECT id FROM a FOR UPDATE',
		'SELECT id FROM a WHERE t < UNIX_TIMESTAMP()', 'SELECT @a := 1', "UPDATE a SET b = 1", 'SHOW TABLES') as $sql) {
		pg_assert_false(pg_db_keepable($sql), $sql);
	}
}

function test_db_kept_reads_outside_a_page_keep_nothing()
{
	pg_db_keep('db_value', 'SELECT 1 FROM a', '5');
	pg_assert_same(null, pg_db_kept_answer('db_value', 'SELECT 1 FROM a'), 'nothing is kept');

	$inside = pg_db_keeping(function () {
		pg_db_keep('db_value', 'SELECT 1 FROM a', null);
		$nested = pg_db_keeping(function () { return pg_db_kept_answer('db_value', 'SELECT 1 FROM a'); });
		pg_db_keep('db_value', "SELECT id FROM countries WHERE code = 'US'", '1');
		pg_db_kept_drop("SELECT GET_LOCK('a', 5)");

		return array($nested, pg_db_kept_answer('db_value', 'SELECT 1 FROM a'), pg_db_kept_answer('db_value', "SELECT id FROM countries WHERE code = 'US'"));
	});

	pg_assert_same(array(array(null), null, array('1')), $inside, 'an empty answer is kept too; a lock leaves the list of places');

	try {
		pg_db_keeping(function () { throw new RuntimeException('stop'); });
	} catch (RuntimeException $e) {
		pg_assert_false(pg_db_is_keeping(), 'a page that ends with an error keeps nothing after it');
	}
}

// Work that writes what stock or money rests on keeps nothing, then keeping
// goes on empty.
function test_db_kept_reads_stop_for_work_that_writes()
{
	$ask = function () { return pg_db_kept_answer('db_value', 'SELECT 1 FROM a'); };
	$keep = function ($value) { pg_db_keep('db_value', 'SELECT 1 FROM a', $value); };

	$seen = pg_db_keeping(function () use ($ask, $keep) {
		return pg_db_keeping(function () use ($ask, $keep) {
			$keep('before');
			$seen = pg_db_not_keeping(function () use ($ask, $keep) {
				$keep('inside');
				$seen = array($ask(), pg_db_is_keeping());
				// A helper's own run of reads opens and closes by itself.
				$seen[] = pg_db_keeping(function () use ($ask, $keep) { $keep('run'); return $ask(); });
				$seen[] = pg_db_not_keeping(function () { return 'nested'; });
				$seen[] = $ask();

				return $seen;
			});
			$seen[] = $ask();
			$seen[] = pg_db_kept()['open'];

			try {
				pg_db_not_keeping(function () { throw new RuntimeException('stop'); });
			} catch (RuntimeException $e) {
				$seen[] = pg_db_kept()['open'];
			}

			$keep('after');
			$seen[] = $ask();

			return $seen;
		});
	});

	pg_assert_same(array(null, false, array('run'), 'nested', null, null, 2, 2, array('after')), $seen, 'nothing is kept inside, and the page keeps again after it');
	pg_assert_false(pg_db_is_keeping(), 'and nothing after the page');
	pg_assert_same('plain', pg_db_not_keeping(function () { return 'plain'; }), 'outside a page it only runs');

	if (!in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : array(), true)) {
		return;
	}

	$run = db_kept_reads_test_run(8);
	pg_assert_same(array('5', '3', '1', '1'), $run['written'], 'what another request writes during the work is read inside it and after it');
}

// The payment check a page's drawing can start: from its lock to its unlock
// nothing is kept.
function test_db_kept_reads_stop_for_the_payment_check()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
	$seen = array();
	$note = function ($name, $answer) use (&$seen) {
		return function () use (&$seen, $name, $answer) {
			$seen[$name] = pg_db_is_keeping();
			return $answer;
		};
	};

	$state = pg_db_keeping(function () use ($note) {
		return pg_order_under_payment(7, array('lock' => $note('lock', true), 'order' => $note('order', array('id' => 7, 'status' => 'complete', 'order_number' => '9')), 'unlock' => $note('unlock', null)));
	});

	pg_assert_same('taken', $state, 'the answer comes through');
	pg_assert_same(array('lock' => false, 'order' => false, 'unlock' => false), $seen, 'nothing is kept while it runs');
}

// A recipient's shipping is worked out once for a save, after its last line.
function test_shipping_of_a_save_is_worked_out_once_a_recipient()
{
	foreach (array('includes/fn/cart_posted_lines.php' => '$shipping_due', 'shopping_cart.php' => '$pg_shipping_due', 'express_order.php' => '$pg_shipping_due') as $file => $list) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$collected = strpos($source, $list . '[] = ');
		$charged = strpos($source, 'pg_shipping_costs_update(' . $list . ')');
		pg_assert_true(($collected !== false) && ($charged > $collected), $file . ' charges the recipients after the lines');
	}
}
