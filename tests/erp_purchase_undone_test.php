<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the average cost once a purchase is undone, by a return or by a
 * cancellation, above all where documents change no stock count
 * (includes/erp/stock.php). The documents are written by
 * tests/helpers/erp_purchase_undone_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What each step leaves of each product: array(average or null, price the next purchase starts with).
function erp_purchase_undone_steps($steps, $shop = array())
{
	$shop += array('products' => array(1 => array('stock' => 1)));
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_purchase_undone_run.php') . ' '
		. escapeshellarg((string) json_encode($shop + array('steps' => $steps))) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), 'the documents are written: ' . mb_substr($text, 0, 600));

	return is_array($out) ? $out : array_fill(0, count($steps), array(1 => array('nothing', 'nothing'), 2 => array('nothing', 'nothing')));
}

function erp_purchase_undone_opening($cost)
{
	return array('sql', 'INSERT INTO erp_product_costs (product_id, avg_cost) VALUES (1, ' . $cost . ')');
}

function erp_purchase_undone_sold($units)
{
	return array('sql', 'UPDATE products SET inventory_quantity = inventory_quantity - ' . $units . ' WHERE id = 1');
}

function test_erp_purchase_returned_whole_leaves_no_cost()
{
	$out = erp_purchase_undone_steps(array(
		array('buy', 1, array(10 => array(1, 1, 180000))),
		array('give back', 2, array(10 => 1)),
		array('cancel', 2),
		array('give back', 3, array(10 => 1)),
		array('buy', 4, array(40 => array(1, 1, 200000))),
	));

	pg_assert_same(array(180000, 180000), $out[0][1]);
	pg_assert_same(array(null, 180000), $out[1][1], 'nothing is bought any more; the next purchase still starts with the last price');
	pg_assert_same(array(180000, 180000), $out[2][1], 'the return cancelled: the cost comes back as it was');
	pg_assert_same(array(null, 180000), $out[3][1]);
	pg_assert_same(array(200000, 200000), $out[4][1], 'the next purchase gives the cost alone');
}

function test_erp_purchase_returned_in_parts_keeps_its_cost_to_the_last_piece()
{
	// 100 over 3 pieces: the parts' costs are 33 and 67, the piece's is 33.
	$out = erp_purchase_undone_steps(array(
		array('buy', 1, array(10 => array(1, 3, 100))),
		array('give back', 2, array(10 => 1)),
		array('give back', 3, array(10 => 2)),
		array('cancel', 2),
	), array('products' => array(1 => array('stock' => 7))));

	pg_assert_same(array(33, 33), $out[1][1]);
	pg_assert_same(array(null, 33), $out[2][1]);
	pg_assert_same(array(33, 33), $out[3][1], 'one piece is bought again');
}

function test_erp_purchase_returned_beside_another_leaves_the_others_price()
{
	$two = array(
		array('buy', 1, array(10 => array(1, 10, 1000))),
		array('buy', 2, array(20 => array(1, 10, 2000))),
	);

	foreach (array('the count untouched' => 0, 'four sold since' => 4, 'raised by hand' => -10, 'all sold' => 10) as $case => $sold) {
		$out = erp_purchase_undone_steps(array_merge($two, array(
			erp_purchase_undone_sold($sold),
			array('give back', 3, array(20 => 10)),
			array('cancel', 3),
			array('cancel', 2),
		)), array('products' => array(1 => array('stock' => 10))));
		pg_assert_same(150, $out[1][1][0]);
		pg_assert_same(100, $out[3][1][0], $case . ': the other purchase stays');
		pg_assert_same(150, $out[4][1][0], $case . ': and the average as it was once the return is cancelled');
		pg_assert_same(array(100, 100), $out[5][1], $case . ': a cancelled purchase goes the same way');
	}

	$out = erp_purchase_undone_steps(array_merge($two, array(array('give back', 3, array(10 => 10)), array('give back', 4, array(20 => 5)), array('give back', 5, array(20 => 5)))),
		array('products' => array(1 => array('stock' => 10))));
	pg_assert_same(200, $out[2][1][0], 'the older one given back');
	pg_assert_same(200, $out[3][1][0]);
	pg_assert_same(array(null, 200), $out[4][1], 'and then the other in two parts');

	$out = erp_purchase_undone_steps(array_merge($two, array(array('give back', 3, array(10 => 5)), array('give back', 4, array(20 => 10)))),
		array('products' => array(1 => array('stock' => 10))));
	pg_assert_same(100, $out[3][1][0], 'half of the older one given back first');

	// The cost row is gone, for whatever reason: a cancelled purchase gives none.
	$out = erp_purchase_undone_steps(array_merge($two, array(array('sql', 'DELETE FROM erp_product_costs'), array('cancel', 2))));
	pg_assert_true(empty($out[3][1][0]), 'no cost comes from goods that go');
}

function test_erp_typed_cost_stays_when_the_purchase_goes()
{
	$out = erp_purchase_undone_steps(array(
		erp_purchase_undone_opening(50000),
		array('buy', 1, array(10 => array(1, 1, 90000))),
		erp_purchase_undone_sold(1),
		array('give back', 2, array(10 => 1)),
		array('cancel', 2),
		array('cancel', 1),
	));
	pg_assert_same(70000, $out[1][1][0]);
	pg_assert_same(50000, $out[3][1][0], 'the typed cost comes back, whatever was sold since');
	pg_assert_same(70000, $out[4][1][0]);
	pg_assert_same(array(50000, 0), $out[5][1], 'the cancelled purchase leaves it too');

	$out = erp_purchase_undone_steps(array(
		erp_purchase_undone_opening(100),
		array('buy', 1, array(10 => array(1, 10, 2000))),
		array('buy', 2, array(20 => array(1, 10, 3000))),
		array('give back', 3, array(20 => 4)),
		array('give back', 4, array(20 => 6)),
	), array('products' => array(1 => array('stock' => 10))));
	pg_assert_same(225, $out[2][1][0]);
	pg_assert_same(150, $out[4][1][0], 'a typed cost under two purchases');

	// Most of the stock sold since.
	$out = erp_purchase_undone_steps(array(
		erp_purchase_undone_opening(100),
		array('buy', 1, array(10 => array(1, 10, 9000))),
		erp_purchase_undone_sold(9),
		array('give back', 2, array(10 => 10)),
	), array('products' => array(1 => array('stock' => 10))));
	pg_assert_same(100, $out[3][1][0], 'a typed cost under a much dearer purchase');
}

// The same shop with documents that change the stock count, 10 pieces on hand.
function erp_purchase_undone_counted($steps, $products = array(1 => array('stock' => 10)), $shop = array())
{
	return erp_purchase_undone_steps($steps, $shop + array('documents_on' => 1, 'products' => $products));
}

function test_erp_returned_purchase_gives_uncosted_stock_no_cost_where_documents_count()
{
	$buy = array('buy', 1, array(10 => array(1, 10, 5000)));

	$out = erp_purchase_undone_counted(array($buy, array('give back', 2, array(10 => 10)), array('cancel', 2), array('cancel', 1)));
	pg_assert_same(array(500, 500), $out[0][1]);
	pg_assert_same(array(null, 500), $out[1][1], 'the other ten were never bought at 5.00; the next purchase still starts with it');
	pg_assert_same(array(500, 500), $out[2][1], 'the return cancelled');
	pg_assert_same(array(null, 0), $out[3][1], 'the purchase cancelled');

	$out = erp_purchase_undone_counted(array($buy, array('give back', 2, array(10 => 4)), array('give back', 3, array(10 => 6))));
	pg_assert_same(array(500, 500), $out[1][1], 'returned in two parts: six are still bought');
	pg_assert_same(array(null, 500), $out[2][1], 'and none after the second');

	foreach (array('sold' => 5, 'counted below what was bought' => 15, 'nothing left' => 20, 'found in a count' => -7) as $case => $units) {
		$out = erp_purchase_undone_counted(array($buy, erp_purchase_undone_sold($units), array('give back', 2, array(10 => 10))));
		pg_assert_same(array(null, 500), $out[2][1], $case);
	}

	$out = erp_purchase_undone_counted(array($buy, array('give back', 2, array(10 => 10))), array(1 => array('stock' => 0)));
	pg_assert_same(array(null, 500), $out[1][1], 'no other stock');

	$out = erp_purchase_undone_counted(array($buy, array('give back', 2, array(10 => 10))), array(1 => array('stock' => -4)));
	pg_assert_same(array(null, 500), $out[1][1], 'a count below zero');
}

function test_erp_returned_purchase_leaves_costed_stock_its_own_average_where_documents_count()
{
	foreach (array('untouched' => 0, 'sold' => 5, 'most of it sold' => 14, 'found in a count' => -7) as $case => $units) {
		$out = erp_purchase_undone_counted(array(
			erp_purchase_undone_opening(300),
			array('buy', 1, array(10 => array(1, 10, 5000))),
			erp_purchase_undone_sold($units),
			array('give back', 2, array(10 => 4)),
			array('give back', 3, array(10 => 6)),
			array('cancel', 3),
			array('cancel', 2),
			array('cancel', 1),
		));
		pg_assert_same(400, $out[1][1][0]);
		pg_assert_same(300, $out[4][1][0], $case . ': 3.00 again');
		pg_assert_same(400, $out[6][1][0], $case . ': both returns cancelled');
		pg_assert_same(array(300, 0), $out[7][1], $case . ': the purchase cancelled');
	}

	$two = array(array('buy', 1, array(10 => array(1, 10, 1000))), array('buy', 2, array(20 => array(1, 10, 2000))));

	foreach (array('untouched' => 0, 'sold' => 8, 'found in a count' => -7) as $case => $units) {
		$out = erp_purchase_undone_counted(array_merge($two, array(erp_purchase_undone_sold($units), array('give back', 3, array(20 => 10)), array('give back', 4, array(10 => 10)))), array(1 => array('stock' => 0)));
		pg_assert_same(array(150, 100, null), array($out[1][1][0], $out[3][1][0], $out[4][1][0]), $case . ': the later one, then the other');

		$out = erp_purchase_undone_counted(array_merge($two, array(erp_purchase_undone_sold($units), array('give back', 3, array(10 => 10)), array('give back', 4, array(20 => 10)))));
		pg_assert_same(array(133, 200, null), array($out[1][1][0], $out[3][1][0], $out[4][1][0]), $case . ': the older one beside uncosted stock');
	}
}

function test_erp_returned_purchase_where_documents_count_foreign_bundle_and_switch()
{
	$out = erp_purchase_undone_counted(array(
		array('buy', 1, array(10 => array(1, 3, 1000)), array('currency' => 'USD', 'rate' => 34.5678)),
		array('give back', 2, array(10 => 3)),
	));
	pg_assert_same(array(null, 11523), $out[1][1], 'bought in another currency');

	$out = erp_purchase_undone_counted(array(array('buy', 1, array(10 => array(3, 2, 900))), array('give back', 2, array(10 => 1)), array('give back', 3, array(10 => 1))),
		array(1 => array('stock' => 5), 2 => array('stock' => 5), 3 => array('bundle' => 1)), array('components' => array(array(1, 10, 1, 1), array(1, 10, 2, 2))));
	pg_assert_same(array(array(150, 150), array(150, 150)), array($out[1][1], $out[1][2]));
	pg_assert_same(array(array(null, 150), array(null, 150)), array($out[2][1], $out[2][2]), 'the parts of a bundle');

	// The purchase's own move says whether its goods are in the count.
	foreach (array(array(0, 1), array(1, 0)) as $switch) {
		foreach (array(null, 300) as $typed) {
			$out = erp_purchase_undone_counted(array(
				array('switch', $switch[0]),
				$typed ? erp_purchase_undone_opening($typed) : array('sql', 'DELETE FROM erp_product_costs'),
				array('buy', 1, array(10 => array(1, 10, 5000))),
				array('switch', $switch[1]),
				erp_purchase_undone_sold(3),
				array('give back', 2, array(10 => 10)),
			));
			pg_assert_same($typed, $out[5][1][0], 'the switch turned between: ' . json_encode(array($switch, $typed)));
		}
	}
}

function test_erp_sale_without_a_cost_says_so_among_the_movements()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');

	pg_assert_same(array('unit' => '—', 'total' => lang('Cost not known')), erp_stock_move_cost_texts(array('product_id' => 1, 'kind' => 'sale', 'unit_cost' => 0, 'cost_total' => 0)));
	pg_assert_same(erp_money_out(0), erp_stock_move_cost_texts(array('product_id' => 1, 'kind' => 'purchase', 'unit_cost' => 0, 'cost_total' => 0))['total'], 'goods bought at no price');
	pg_assert_same(erp_money_out(0), erp_stock_move_cost_texts(array('product_id' => 1, 'kind' => 'sale', 'unit_cost' => 0, 'cost_total' => 0), array(1 => 'service'))['total'], 'a service costs nothing');
	pg_assert_same(erp_money_out(1500), erp_stock_move_cost_texts(array('product_id' => 1, 'kind' => 'sale', 'unit_cost' => 500, 'cost_total' => 1500))['total']);
}

function test_erp_purchase_undone_untracked_foreign_and_bundle()
{
	$out = erp_purchase_undone_steps(array(
		array('buy', 1, array(10 => array(1, 2, 200))),
		array('buy', 2, array(20 => array(1, 1, 400))),
		array('give back', 3, array(20 => 1)),
		array('give back', 4, array(10 => 2)),
	), array('products' => array(1 => array('tracked' => 0))));
	pg_assert_same(200, $out[1][1][0]);
	pg_assert_same(100, $out[2][1][0], 'a product that tracks no stock');
	pg_assert_same(array(null, 400), $out[3][1]);

	$out = erp_purchase_undone_steps(array(
		array('buy', 1, array(10 => array(1, 3, 1000)), array('currency' => 'USD', 'rate' => 34.5678)),
		array('give back', 2, array(10 => 3)),
	));
	pg_assert_same(array(11523, 11523), $out[0][1]);
	pg_assert_same(array(null, 11523), $out[1][1], 'bought in another currency');

	$out = erp_purchase_undone_steps(array(
		array('buy', 1, array(10 => array(3, 2, 900))),
		array('give back', 2, array(10 => 1)),
		array('give back', 3, array(10 => 1)),
		array('cancel', 3),
	), array('products' => array(1 => array('stock' => 5), 2 => array('stock' => 5), 3 => array('bundle' => 1)), 'components' => array(array(1, 10, 1, 1), array(1, 10, 2, 2))));
	pg_assert_same(array(array(150, 150), array(150, 150)), array($out[1][1], $out[1][2]));
	pg_assert_same(array(array(null, 150), array(null, 150)), array($out[2][1], $out[2][2]), 'the parts of a bundle');
	pg_assert_same(array(array(150, 150), array(150, 150)), array($out[3][1], $out[3][2]));
}

// The averages alone of product 1, after each step.
function erp_purchase_undone_averages($stock, $steps, $shop = array())
{
	return array_map(function ($left) {
		return $left[1][0];
	}, erp_purchase_undone_counted($steps, array(1 => array('stock' => $stock)), $shop));
}

function test_erp_purchase_in_parts_undone_gives_the_average_from_before()
{
	$opening = erp_purchase_undone_opening(20000);
	$buy = array('buy', 1, array(10 => array(1, 24.35, 511350)));

	foreach (array('two sold' => 2, 'all sold' => 40, 'counted in since' => -24, 'more sold than was there' => 45) as $case => $units) {
		$out = erp_purchase_undone_averages(40, array($opening, $buy, erp_purchase_undone_sold($units), array('cancel', 1)));
		pg_assert_same(array(20378, 20000), array($out[1], $out[3]), $case . ': cancelled');

		$out = erp_purchase_undone_averages(40, array($opening, $buy, erp_purchase_undone_sold($units), array('give back', 2, array(10 => 24.35)), array('cancel', 2)));
		pg_assert_same(array(20000, 20378), array($out[3], $out[4]), $case . ': returned whole, and the return cancelled');

		$out = erp_purchase_undone_averages(40, array($opening, $buy, erp_purchase_undone_sold($units), array('give back', 2, array(10 => 4.35)), array('give back', 3, array(10 => 20))));
		pg_assert_same(array(20333, 20000), array($out[3], $out[4]), $case . ': returned in two parts');
	}

	$out = erp_purchase_undone_averages(40, array($opening, array('buy', 1, array(10 => array(1, 24.35, 0))), erp_purchase_undone_sold(2), array('cancel', 1)));
	pg_assert_same(array(12432, 20000), array($out[1], $out[3]), 'goods that cost nothing');

	$out = erp_purchase_undone_averages(40, array($opening, array('buy', 1, array(10 => array(1, 24.35, 14793)), array('currency' => 'USD', 'rate' => 34.5678)), erp_purchase_undone_sold(2), array('cancel', 1)));
	pg_assert_same(array(20379, 20000), array($out[1], $out[3]), 'bought in another currency, 5,113.61 at its rate');
}

function test_erp_purchase_in_parts_undone_beside_another()
{
	$first = array('buy', 1, array(10 => array(1, 24.35, 511350)));
	$second = array('buy', 2, array(20 => array(1, 10.5, 315000)));
	$third = array('buy', 3, array(30 => array(1, 8.25, 206250)));

	// A store that never counted anything: every purchase in parts is averaged alone.
	foreach (array(0, -5) as $stock) {
		pg_assert_same(array(21000, 30000, 21000), erp_purchase_undone_averages($stock, array($first, $second, array('cancel', 2))), 'the second of two');
		pg_assert_same(array(21000, 30000, 30000), erp_purchase_undone_averages($stock, array($first, $second, array('cancel', 1))), 'the first of two');
		pg_assert_same(array(21000, 30000, 25000, 30000, 21000), erp_purchase_undone_averages($stock, array($first, $second, $third, array('cancel', 3), array('cancel', 2))), 'the last of three: the price before it');
	}

	$out = erp_purchase_undone_averages(40, array(erp_purchase_undone_opening(20000), $first, $second, erp_purchase_undone_sold(3), array('cancel', 2)));
	pg_assert_same(array(20378, 22379, 20378), array($out[1], $out[2], $out[4]), 'the second one, on stock with a cost');

	foreach (array(array(2, 1), array(1, 2)) as $order) {
		$out = erp_purchase_undone_averages(40, array(erp_purchase_undone_opening(20000), $first, $second, array('cancel', $order[0]), array('cancel', $order[1])));
		pg_assert_same(20000, $out[4], 'both undone, on stock with a typed cost: ' . json_encode($order));
	}
}

function test_erp_purchase_in_parts_undone_under_a_later_one_where_nothing_was_sold()
{
	// array(stock, typed or bought cost, price of the later ten, the average before the undoing, after it).
	foreach (array(array(20000, 22000, 20703, 20400), array(30000, 22000, 25676, 28400), array(20000, 30000, 22303, 22000)) as $case) {
		foreach (array('typed', 'bought') as $how) {
			$start = ($how === 'typed') ? erp_purchase_undone_opening($case[0]) : array('buy', 9, array(90 => array(1, 40, 40 * $case[0])));
			$out = erp_purchase_undone_averages(($how === 'typed') ? 40 : 0, array($start,
				array('buy', 1, array(10 => array(1, 24.35, 511350))),
				array('buy', 2, array(20 => array(1, 10, 10 * $case[1]))),
				array('cancel', 1),
			));
			pg_assert_same(array($case[2], $case[3]), array($out[2], $out[3]), $how . ' ' . json_encode($case));
		}
	}

	// Returned in two parts, the second return cancelled.
	$out = erp_purchase_undone_averages(40, array(erp_purchase_undone_opening(30000),
		array('buy', 1, array(10 => array(1, 24.35, 511350))), array('buy', 2, array(20 => array(1, 10, 220000))),
		array('give back', 3, array(10 => 4.35)), array('give back', 4, array(10 => 20)), array('cancel', 4)));
	pg_assert_same(28400, $out[4], 'all of it back');
	pg_assert_same($out[3], $out[5], 'and the last return cancelled');
}

function test_erp_purchase_in_parts_undone_stays_in_range_where_the_count_moved()
{
	$steps = function ($between) {
		return array(
			erp_purchase_undone_opening(4110),
			array('buy', 1, array(10 => array(1, 16.27, 9762))),
			array('buy', 2, array(20 => array(1, 15.4, 12936))),
			$between,
			array('buy', 3, array(30 => array(1, 6.64, 12483))),
			array('cancel', 2),
		);
	};

	// All but two of 48 gone between the purchases: worked out over what is
	// left the average was above every cost that took part.
	foreach (array(
		'sold on an invoice' => array('sell', 8, array(80 => array(1, 46))),
		'a stock count' => array('count', 1, 2),
		'an order' => array('sql', 'INSERT INTO orders (id, order_date) VALUES (1, 4000000000); INSERT INTO order_items (order_id, product_id, quantity) VALUES (1, 1, 46); UPDATE products SET inventory_quantity = 2'),
	) as $case => $between) {
		$out = erp_purchase_undone_averages(48, $steps($between));
		pg_assert_true(($out[5] >= 600) && ($out[5] <= 4110), $case . ': ' . $out[5]);
	}
}

function test_erp_part_of_a_unit_returned_from_goods_that_were_counted()
{
	// The 24 are in the count: 74 units at 216.76 less 4.35 at 210.00.
	$out = erp_purchase_undone_averages(40, array(
		erp_purchase_undone_opening(20000),
		array('buy', 1, array(10 => array(1, 24, 504000))),
		array('buy', 2, array(20 => array(1, 10, 300000))),
		array('give back', 3, array(10 => 4.35)),
		array('cancel', 3),
	));
	pg_assert_same(array(21676, 21718, 21676), array($out[2], $out[3], $out[4]));
}

function test_erp_purchase_in_parts_undone_of_a_suppliers_product()
{
	// The units bought and not sold yet are read from the documents, the parts
	// among them: 10 at 100.00, 5.5 at 200.00 and 4 at 300.00, without the 5.5.
	$out = erp_purchase_undone_averages(900, array(
		array('sql', 'INSERT INTO supplier_feed_items (product_id) VALUES (1)'),
		array('buy', 1, array(10 => array(1, 10, 100000))),
		array('buy', 2, array(20 => array(1, 5.5, 110000))),
		array('buy', 3, array(30 => array(1, 4, 120000))),
		array('cancel', 2),
	));
	pg_assert_same(array(10000, 13548, 16923), array($out[1], $out[2], $out[3]));
	pg_assert_same(15714, $out[4], 'the other two alone');
}

function test_erp_purchase_undone_of_a_suppliers_product_whatever_documents_do_to_the_count()
{
	$feed = array('sql', 'INSERT INTO supplier_feed_items (product_id) VALUES (1)');
	$buys = array(
		array('buy', 1, array(10 => array(1, 10, 100000))),
		array('buy', 2, array(20 => array(1, 5, 100000))),
		array('buy', 3, array(30 => array(1, 4, 120000))),
	);
	// What is done => the averages after each step of it.
	$stories = array(
		'the middle one cancelled' => array(array(array('cancel', 2)), array(15714)),
		'three of it given back' => array(array(array('give back', 9, array(20 => 3))), array(16250)),
		'all of it given back, the return cancelled' => array(array(array('give back', 9, array(20 => 5)), array('cancel', 9)), array(15714, 16842)),
		'given back in two parts' => array(array(array('give back', 8, array(20 => 2)), array('give back', 9, array(20 => 3))), array(16471, 15714)),
		'the last one cancelled' => array(array(array('cancel', 3)), array(13333)),
		'all three cancelled' => array(array(array('cancel', 2), array('cancel', 1), array('cancel', 3)), array(15714, 30000, null)),
		'six sold, the middle one cancelled' => array(array(array('sell', 7, array(70 => array(1, 6))), array('cancel', 2)), array(16842, 14868)),
	);

	// The setting while they were bought, and while they are taken back.
	foreach (array(array(1, 1), array(0, 0), array(1, 0), array(0, 1)) as $setting) {
		foreach ($stories as $story => $case) {
			$out = erp_purchase_undone_averages(900, array_merge(array($feed, array('switch', $setting[0])), $buys, array(array('switch', $setting[1])), $case[0]));
			pg_assert_same(array(10000, 13333, 16842), array($out[2], $out[3], $out[4]));
			pg_assert_same($case[1], array_slice($out, 6), $story . ' ' . json_encode($setting));
		}
	}

	// A product of the shop's own is averaged over its count, which holds
	// nothing while documents do not change it.
	$out = erp_purchase_undone_averages(0, array_merge(array(array('switch', 0)), $buys, array(array('cancel', 2))));
	pg_assert_same(array(10000, 20000, 30000, 30000), array_slice($out, 1), 'no feed');
}

function test_erp_cancelled_return_puts_the_average_back()
{
	$buys = array(
		array('buy', 1, array(10 => array(1, 10, 100000))),
		array('buy', 2, array(20 => array(1, 5, 100000))),
		array('buy', 3, array(30 => array(1, 4, 120000))),
	);
	$last = function ($out) {
		return end($out);
	};

	// Nothing in stock, documents do not change it.
	$back = array(array('switch', 0), $buys[0], $buys[1], $buys[2], array('give back', 9, array(20 => 5)));
	$out = erp_purchase_undone_averages(0, array_merge($back, array(array('cancel', 9))));
	pg_assert_same(array(30000, 30000, 30000), array_slice($out, 3));

	// They change it, and all that was bought is sold.
	$out = erp_purchase_undone_averages(0, array(
		array('buy', 1, array(10 => array(1, 3, 45030))), array('sell', 7, array(70 => array(1, 2))),
		array('buy', 2, array(20 => array(1, 6, 62520))), array('sell', 8, array(80 => array(1, 7))),
		array('give back', 9, array(10 => 3)), array('cancel', 9),
	));
	pg_assert_same(array(11076, 10420, 11076), array_slice($out, 3));

	// What does not stand in the way.
	foreach (array(
		'a sale' => array(array('sell', 7, array(70 => array(1, 2)))),
		'a stock count' => array(array('count', 1, 33)),
		'both' => array(array('sell', 7, array(70 => array(1, 1))), array('count', 1, 2)),
		'a purchase cancelled in between' => array(array('buy', 4, array(40 => array(1, 7, 350000))), array('cancel', 4)),
		'one that was sold from before it was cancelled' => array(array('buy', 4, array(40 => array(1, 7, 350000))), array('sell', 7, array(70 => array(1, 5))), array('cancel', 4)),
		'another return cancelled in between' => array(array('give back', 8, array(10 => 4)), array('cancel', 8)),
	) as $case => $between) {
		foreach (array(0, 1) as $setting) {
			$before = erp_purchase_undone_averages(20, array(array('switch', $setting), $buys[0], $buys[1], $buys[2]))[3];
			$out = erp_purchase_undone_averages(20, array_merge(array(array('switch', $setting)), $buys, array(array('give back', 9, array(20 => 3))), $between, array(array('cancel', 9))));
			pg_assert_same($before, $last($out), $case . ', ' . $setting);
		}
	}

	// What does: worked out as on a store without the columns.
	$steps = array_merge($back, array(array('buy', 4, array(40 => array(1, 6, 240000))), array('cancel', 9)));
	pg_assert_same(erp_purchase_undone_averages(0, $steps, array('no_before' => 1)), erp_purchase_undone_averages(0, $steps), 'a purchase that stands');
	pg_assert_same(20000, $last(erp_purchase_undone_averages(0, array_merge($back, array(array('cancel', 9))), array('no_before' => 1))), 'before the columns');

	// Two returns of one purchase, cancelled in either order.
	foreach (array(array(8, 9), array(9, 8)) as $order) {
		$out = erp_purchase_undone_averages(0, array_merge(array(array('switch', 0)), $buys, array(
			array('give back', 8, array(20 => 2)), array('give back', 9, array(20 => 3)), array('cancel', $order[0]), array('cancel', $order[1]))));
		pg_assert_same(30000, $last($out), json_encode($order));
	}

	// Parts of a unit, a supplier's product, and the only purchase, whose cost went with it.
	$parts = array(erp_purchase_undone_opening(20000), array('buy', 1, array(10 => array(1, 24.35, 511350))), array('sell', 7, array(70 => array(1, 30))),
		array('buy', 2, array(20 => array(1, 10.5, 315000))), array('give back', 9, array(10 => 4.35)), array('cancel', 9));
	$out = erp_purchase_undone_averages(40, $parts);
	pg_assert_same($out[3], $out[5], 'parts of a unit');
	$out = erp_purchase_undone_averages(900, array_merge(array(array('sql', 'INSERT INTO supplier_feed_items (product_id) VALUES (1)'), array('switch', 0)), $buys,
		array(array('sell', 7, array(70 => array(1, 19))), array('give back', 9, array(20 => 5)), array('cancel', 9))));
	pg_assert_same(array(16842, 16842), array($out[4], $last($out)), 'a supplier feed');

	$only = array($buys[1], array('give back', 9, array(20 => 5)));
	pg_assert_same(array(20000, null, 20000), erp_purchase_undone_averages(0, array_merge($only, array(array('cancel', 9)))));
	$typed = erp_purchase_undone_averages(8, array_merge($only, array(erp_purchase_undone_opening(5000), array('cancel', 9))));
	pg_assert_same($last(erp_purchase_undone_averages(8, array_merge($only, array(erp_purchase_undone_opening(5000), array('cancel', 9))), array('no_before' => 1))), $last($typed), 'a cost typed since stays in');
}

function test_erp_average_before_stands_on_returns_to_the_supplier_alone()
{
	$out = erp_purchase_undone_counted(array(
		array('buy', 1, array(10 => array(1, 10, 100000))), array('buy', 2, array(20 => array(1, 2.5, 100000))),
		array('sell', 7, array(70 => array(1, 1))), array('give back', 9, array(20 => 1.25)), array('cancel', 9),
	), array(1 => array('stock' => 0)), array('whole' => 1));
	$kept = array_map(function ($move) {
		return array($move['kind'], ($move['average_before_fine'] === null) ? null : (int) $move['average_before_fine'], ($move['average_before_units'] === null) ? null : (float) $move['average_before_units']);
	}, end($out)['moves']);
	pg_assert_same(array(array('purchase', null, null), array('purchase', null, null), array('sale', null, null), array('purchase_return', 160000000, 12.5), array('cancel', null, null)), $kept);
}

function test_erp_average_without_parts_stays_between_the_known_costs()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');

	pg_assert_same(300, erp_stock_average_without_parts(250, 8.25, 8.25, 2063, 250, array(210, 300), true), 'nothing else on hand: the newest price that stands');
	pg_assert_same(148, erp_stock_average_without_parts(200, 20.5, 10.5, 2625, 250, array(100), true), 'the kept units are taken as they are');
	pg_assert_same(100, erp_stock_average_without_parts(100, 25.35, 24.35, 2192, 90, array(95), false), 'never above every known cost');
	pg_assert_same(50, erp_stock_average_without_parts(50, 25.35, 24.35, 2192, 90, array(95), false), 'never below zero');
	$purchase = array('quantity' => '24.3500', 'cost_total' => '511350', 'unit_cost' => 210000000, 'stock_wanted' => '0');
	$later = array(array('id' => '5', 'kind' => 'purchase', 'reverses_id' => '0', 'own' => '0', 'quantity' => '10.0000', 'cost_total' => '220000', 'stock_wanted' => '1', 'direction' => 'in', 'undone_kind' => null));
	pg_assert_same(284000000, erp_stock_average_replayed(256755245, 50.0, $purchase, $later, 24.35, false), 'in millionths');
	pg_assert_same(220000000, erp_stock_average_replayed(220000000, 10.0, $purchase, $later, 24.35, false), 'the later one was averaged over nothing');
	pg_assert_same(null, erp_stock_average_replayed(256755245, 9.0, $purchase, $later, 24.35, false), 'the count holds less than was bought');
	pg_assert_same(100, erp_stock_average_without_parts(100, 0.0, 24.35, 2192, 90, array(), false), 'nothing on hand');
}

// A product that follows a supplier's feed (8 at the default location) and
// has goods of the shop's own elsewhere: the average after each step.
function erp_purchase_undone_own_units($rows, $steps, $locations = array(1 => array('is_default' => 1), 2 => array(), 3 => array('closed_to_sale' => 1)))
{
	$setup = array(array('sql', 'INSERT INTO supplier_feed_items (product_id) VALUES (1)'));

	foreach ($rows as $location => $units) {
		$setup[] = array('sql', 'INSERT INTO product_stock VALUES (1, ' . $location . ', ' . $units . ')');
	}

	$out = erp_purchase_undone_steps(array_merge($setup, $steps), array('locations' => $locations, 'products' => array(1 => array('stock' => 8 + ($rows[2] ?? 0)))));

	return array_map(function ($products) {
		return $products[1][0];
	}, array_slice($out, count($setup)));
}

function test_erp_purchase_average_counts_the_own_units_of_a_feeds_product()
{
	$opening = erp_purchase_undone_opening(33000);
	$buy = array('buy', 1, array(10 => array(1, 1, 40000)));

	// 3 at 330 came in without a document; one more is bought at 400.
	pg_assert_same(array(33000, 34750), erp_purchase_undone_own_units(array(1 => 8, 2 => 3), array($opening, $buy)), '(3 x 330 + 400) / 4');
	pg_assert_same(139000, erp_stock_worth(array('inventory' => 1, 'inventory_quantity' => 12, 'avg_cost' => 34750, 'supplier_held' => true, 'own_quantity' => 4))['total'], 'the four are worth 1,390');
	pg_assert_same(array(33000, 34750, 33000), erp_purchase_undone_own_units(array(1 => 8, 2 => 3), array($opening, $buy, array('cancel', 1))), 'and the purchase cancelled');
	pg_assert_same(array(33000, 34750), erp_purchase_undone_own_units(array(1 => 8, 2 => 1, 3 => 2), array($opening, $buy)), 'those at a closed location are the shop\'s too');

	// Bought by a document and put at the other location: once, not twice.
	pg_assert_same(array(33000, 34750), erp_purchase_undone_own_units(array(1 => 8, 2 => 3), array(
		array('buy', 1, array(10 => array(1, 3, 99000))),
		array('buy', 2, array(20 => array(1, 1, 40000))),
	)));

	// More by the documents than lies elsewhere.
	pg_assert_same(array(33000, 34400), erp_purchase_undone_own_units(array(1 => 8, 2 => 3), array(
		array('buy', 1, array(10 => array(1, 4, 132000))),
		array('buy', 2, array(20 => array(1, 1, 40000))),
	)));
}

// The feed's count never weighs: with one location or none only the documents do.
function test_erp_purchase_average_of_a_feeds_product_with_one_location_or_none()
{
	foreach (array(array(), array(1 => array('is_default' => 1))) as $locations) {
		pg_assert_same(array(33000, 40000), erp_purchase_undone_own_units($locations ? array(1 => 8) : array(), array(
			erp_purchase_undone_opening(33000), array('buy', 1, array(10 => array(1, 1, 40000))),
		), $locations));
	}
}
