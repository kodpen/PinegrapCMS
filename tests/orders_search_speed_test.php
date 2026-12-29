<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The search box of Commerce > Orders: over a long period the contacts,
 * users, lines and parcels are read once each, and find the very orders the
 * reading order by order finds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php';

// Both forms give the same orders for a word, and for a word left out with !.
function test_orders_search_both_readings_find_the_same_orders()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$some = array(
		1 => array('TRK0011' => array(1), '01,TRK' => array(1), 'Name at the sale' => array(1), 'cotton' => array(6), 'çay bar' => array(2), 'CODE' => array(3, 4), 'Gone' => array(5),
			'Saved title' => array(), 'No order' => array(), 'MI_4%' => array(7), 'zzz' => array(), 'weiss' => array(4, 7), '!zzz' => array(1, 2, 3, 4, 5, 6, 7, 8)),
		0 => array('cotton' => array(1, 6, 7), 'Name at the sale' => array(), 'CODE_3' => array(3)),
	);

	foreach ($some as $titles => $expected) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/orders_search_speed_run.php') . ' ' . $titles . ' 2>&1', $lines);
		$seen = json_decode(implode("\n", $lines), true);

		if (!pg_assert_true(is_array($seen), implode("\n", $lines))) {
			return;
		}

		pg_assert_same(array('read_before_a_word' => 0, 'tables' => true, 'looked_up' => false), $seen['long'], 'more than half of the orders');
		pg_assert_same(array('read_before_a_word' => 0, 'tables' => false, 'looked_up' => true), $seen['short'], 'half of them');
		$seen = $seen['words'];

		foreach ($seen as $word => $found) {
			pg_assert_same($found['looked_up'], $found['tables'], 'the word ' . $word);
		}

		foreach ($expected as $word => $ids) {
			pg_assert_same($ids, $seen[$word]['tables'], 'the orders of ' . $word);
		}
	}
}

// A word no date can hold leaves the date out; in doubt it is looked for.
function test_orders_search_date_is_asked_only_for_a_word_it_can_hold()
{
	$months = array(1 => 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara');

	foreach (array('', 'Ara', 'ara 2026', '2026', '24.12.2026', '24/12', 'Ağu', 'a', '%', 'kass', 'ışıkı', 'mars') as $word) {
		pg_assert_same(true, pg_order_page_list_date_can_hold($word, $months), $word);
	}

	foreach (array('Smith', 'MI000003', '20261', 'buyer', 'cotton tee') as $word) {
		pg_assert_same(false, pg_order_page_list_date_can_hold($word, $months), $word);
	}

	pg_assert_same(true, pg_order_page_list_date_can_hold('Sept', array('Sept')));
	pg_assert_same(true, pg_order_page_list_date_can_hold('janvi', array('janvi')), 'a longer month name');
}

// The two keys of a search column: 'can' leaves a column out for a word, and
// 'and' stands after the word inside the open subquery.
function test_list_search_column_can_and_and()
{
	$asked = array();
	$can = function ($answer) use (&$asked) {
		return function ($term) use (&$asked, $answer) {
			$asked[] = $term;

			return $answer;
		};
	};
	$plain = pg_list_search_where(array('x'), array('a.one'), array(), '');

	pg_assert_same($plain, pg_list_search_where(array('x'), array(array('expr' => 'a.one', 'can' => $can(true))), array(), ''), 'a plain column otherwise');
	pg_assert_same($plain, pg_list_search_where(array('x'), array('a.one', array('expr' => 'a.two', 'can' => $can(false))), array(), ''), 'left out');
	pg_assert_same(array('x', 'x'), $asked);

	$in = pg_list_search_where(array('x'), array(array('expr' => 'b.two', 'in' => 'a.id IN (SELECT b.id FROM b WHERE 1 = 1', 'and' => 'b.three = 1')), array(), '');
	pg_assert_contains("LIKE ?", $in['sql']);
	pg_assert_true(strpos($in['sql'], 'LIKE ?') < strpos($in['sql'], ' AND b.three = 1)'), $in['sql']);
	pg_assert_same(array('%x%'), $in['params']);

	pg_assert_same('(1 = 0)', pg_list_search_where(array('x'), array(array('expr' => 'a.one', 'can' => $can(false))), array(), '')['sql'], 'no column is left: no row');
}
