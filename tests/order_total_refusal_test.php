<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The largest amount of an order (pg_order_amount_max()) and every place that
 * takes, keeps or moves one: more is refused with words, and what the widened
 * columns hold is neither refused nor cut.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_checks.php');

// The columns before their upgrade, or a database that cannot be read.
function test_order_total_past_the_narrow_columns_is_refused()
{
	pg_assert_same('', pg_order_total_refusal(array()));
	pg_assert_same('', pg_order_total_refusal(array(2147483647, 2147483647)), 'the top figure itself fits');
	pg_assert_true(pg_order_total_refusal(array(2147483648, 100)) !== '', 'a subtotal that gift cards pay for');
	pg_assert_true(pg_order_total_refusal(array(100, 2500000000)) !== '', 'a total with tax');
}

function test_order_total_with_the_wide_columns()
{
	$most = PG_ORDER_AMOUNT_MAX;

	foreach (array(2147483647, 2147483648, $most - 1, $most) as $total) {
		pg_assert_same('', pg_order_total_refusal(array(100, $total), $most), 'taken: ' . $total);
	}

	$refusal = pg_order_total_refusal(array($most + 1, 100), $most);
	pg_assert_true(strpos($refusal, '10') !== false, 'the words name the most');
	pg_assert_true(pg_order_total_refusal(array(100, 1.0e19), $most) !== '', 'a figure no integer holds');
}

function test_order_amount_max_has_room_for_the_sums_made_of_it()
{
	pg_assert_true(PG_ORDER_AMOUNT_MAX * 9000 <= 9007199254740991, 'a report of nine thousand such orders, read by JavaScript');
	pg_assert_true(is_int(PG_ORDER_AMOUNT_MAX * 1000000), 'times a rate of six decimals');
}

function test_order_amount_max_follows_the_columns()
{
	pg_assert_same(PG_ORDER_AMOUNT_MAX, pg_order_amount_max_from_types(array('bigint(20)', 'bigint', 'bigint(20) unsigned'), 8));
	pg_assert_same(2147483647, pg_order_amount_max_from_types(array('bigint(20)', 'int(11)'), 8), 'one table still to be widened');
	pg_assert_same(2147483647, pg_order_amount_max_from_types(array('bigint(20)', ''), 8), 'a type that cannot be read');
	pg_assert_same(2147483647, pg_order_amount_max_from_types(array(), 8));
	pg_assert_same(2147483647, pg_order_amount_max_from_types(array('bigint(20)'), 4), 'a 32-bit PHP');
}

// Each place with the columns as an upgraded shop has them, and before.
function test_order_amounts_past_the_old_limit_where_they_go()
{
	foreach (array('bigint(20)' => PG_ORDER_AMOUNT_MAX, 'int(11)' => 2147483647) as $type => $most) {
		$out = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_amount_max_run.php') . ' ' . escapeshellarg($type) . ' 2>&1', $out);
		$got = json_decode(implode("\n", $out), true);
		$wide = ($type === 'bigint(20)');

		pg_assert_true(is_array($got), implode("\n", $out));
		pg_assert_same($most, $got['max'], $type . ': the most');
		pg_assert_same(array(true, true, 'above_max'), $got['fee'], $type . ': a form\'s fee just under, at and above it');
		pg_assert_same(array('', $wide ? '' : 'The amount is too large.', 'The amount is too large.'), $got['donation'], $type . ': a gift of 10,000,000, 30,000,000 and the most');
		pg_assert_same($wide ? 3000000000 : null, $got['subscription'], $type . ': a subscription\'s changed amount');
		pg_assert_same(!$wide, $got['line_too_large'], $type . ': a cart line moved to another base currency');
		pg_assert_same($wide ? 80000000000 : 2147483647, $got['visit'], $type . ': a visit\'s order total moved');
		pg_assert_same(array(4294967295, $wide ? 9007199254740991 : 4294967295), $got['balances'], $type . ': a gift card, a commission');
		pg_assert_same(array(987654321098, 42), $got['rhythm'], $type . ': an order in the buying rhythm\'s walk');
		pg_assert_same(array(7), $got['contacts'], $type . ': its contact');
	}
}
