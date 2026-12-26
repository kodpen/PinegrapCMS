<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reads the parts of a drawn page share, worked out once a page
 * (pg_page_drawing(), pg_page_read() in includes/fn/core.php): the offers,
 * the layout and the comments of a designed product page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function page_reads_once_run()
{
	static $answer = null;

	if ($answer === null) {
		$lines = array();
		$status = 0;
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/page_reads_once_run.php') . ' 2>&1', $lines, $status);
		$answer = json_decode(implode("\n", $lines), true);

		if (($status !== 0) || !is_array($answer)) {
			$answer = array('error' => implode("\n", $lines));
		}
	}

	return $answer;
}

// Red without pg_page_drawing(): the offers are read three times, the page's
// settings three times, the layout and the thread's product twice.
function test_page_reads_once_a_page()
{
	if (!in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : array(), true)) {
		return;
	}

	$answer = page_reads_once_run();
	pg_assert_same('', $answer['error'] ?? '', 'the helper runs');
	pg_assert_same($answer['plain'], $answer['drawn'], 'the page draws the same');
	pg_assert_same(array(900, 900, 900), array_map('intval', array_column($answer['drawn']['prices'], '10')), 'the offer that needs no cart');
	pg_assert_true($answer['drawn']['own_offers'], 'the visitor\'s own offers in a market are there too');
	pg_assert_same(array(), array_filter(array_count_values($answer['drawn_ran']), function ($times) { return $times > 1; }), 'no statement runs twice');
	pg_assert_true(count($answer['drawn_ran']) * 2 <= count($answer['plain_ran']), count($answer['drawn_ran']) . ' statements in place of ' . count($answer['plain_ran']));
}

// A write is seen by the next question, and a visitor with a cart gets the
// prices of that cart while everybody's stay everybody's.
function test_page_reads_follow_a_write_and_the_visitor()
{
	if (!in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : array(), true)) {
		return;
	}

	$seen = page_reads_once_run()['changed'] ?? array();
	pg_assert_same(array(900, 'Review', 700, 'Question', 500, 700, 700), array_map(function ($value) {
		return is_numeric($value) ? intval($value) : $value;
	}, $seen));
}

function test_page_read_keeps_only_while_the_page_is_drawn()
{
	$runs = 0;
	$read = function () use (&$runs) { return ++$runs; };

	pg_assert_same(array(1, 2), array(pg_page_read('SELECT 1 FROM a_table', $read), pg_page_read('SELECT 1 FROM a_table', $read)), 'outside a page');

	$seen = pg_page_drawing(function () use ($read) {
		$seen = array(pg_page_read('SELECT 1 FROM a_table', $read), pg_page_read('SELECT 1 FROM a_table', $read));
		// Another table, a read and the end of the kept order page leave it.
		pg_db_kept_drop('UPDATE other SET a = 1');
		pg_db_kept_drop('SELECT 1 FROM a_table');
		pg_db_keeping(function () { });
		$seen[] = pg_page_read('SELECT 1 FROM a_table', $read);
		pg_db_kept_drop('UPDATE a_table SET a = 1');
		$seen[] = pg_page_read('SELECT 1 FROM a_table', $read);
		pg_db_kept_drop("SELECT GET_LOCK('a', 5)");
		$seen[] = pg_page_read('SELECT 1 FROM a_table', $read);

		return $seen;
	});
	pg_assert_same(array(3, 3, 3, 4, 5), $seen);
	pg_assert_same(6, pg_page_read('SELECT 1 FROM a_table', $read), 'the next page asks again');
}

function test_page_read_keeps_no_answer_worked_out_around_a_write()
{
	$runs = 0;
	$seen = pg_page_drawing(function () use (&$runs) {
		$read = function () use (&$runs) {
			if (++$runs === 1) {
				pg_db_kept_drop('UPDATE a_table SET a = 1');
			}

			return $runs;
		};

		return array(pg_page_read('a_table', $read), pg_page_read('a_table', $read), pg_page_read('a_table', $read));
	});
	pg_assert_same(array(1, 2, 2), $seen);

	try {
		pg_page_drawing(function () { throw new RuntimeException('stop'); });
	} catch (RuntimeException $e) {
		pg_assert_same(null, pg_db_kept()['page'], 'a page that ends with an error keeps nothing after it');
	}
}

// The parts of the product page ask through the kept answers, and only the
// page a visitor asked for is drawn inside pg_page_drawing().
function test_page_reads_are_wired()
{
	$catalog = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

	foreach (array('_render_system_widget_catalog_item_view', '_civ_get_cross_sell_items', '_pg_build_product_jsonld') as $name) {
		pg_assert_true(preg_match('/^function ' . $name . '\(.*?^\}/ms', $catalog, $body) === 1, $name);
		pg_assert_true(strpos($body[0], 'pg_page_offer_prices(') !== false, $name . ' asks for the kept offers');
		pg_assert_true(strpos($body[0], 'get_discounted_product_prices(') === false, $name . ' reads no offers itself');
	}

	pg_assert_true(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php'), 'pg_page_drawing(function') !== false, 'get_page.php');
}
