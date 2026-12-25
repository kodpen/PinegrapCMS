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

	// Moves from before the units were kept, and most of the stock sold.
	$out = erp_purchase_undone_steps(array(
		erp_purchase_undone_opening(100),
		array('buy', 1, array(10 => array(1, 10, 9000))),
		array('sql', 'UPDATE erp_stock_moves SET stock_after = 0'),
		erp_purchase_undone_sold(9),
		array('give back', 2, array(10 => 10)),
	), array('products' => array(1 => array('stock' => 10))));
	pg_assert_true((int) $out[4][1][0] > 0, 'never taken away: ' . json_encode($out[4]));
}

function test_erp_purchase_undone_where_documents_count_stock()
{
	$shop = array('documents_on' => 1, 'products' => array(1 => array('stock' => 0)));
	$out = erp_purchase_undone_steps(array(
		array('buy', 1, array(10 => array(1, 1, 180000))),
		array('give back', 2, array(10 => 1)),
	), $shop);
	pg_assert_same(array(180000, 180000), $out[1][1], 'the count is at nothing, and so is the value');

	$out = erp_purchase_undone_steps(array(
		array('buy', 1, array(10 => array(1, 1, 180000))),
		array('switch', 0),
		array('give back', 2, array(10 => 1)),
	), $shop);
	pg_assert_same(array(180000, 180000), $out[2][1], 'the return takes the piece off the count the purchase raised');

	$out = erp_purchase_undone_steps(array(
		array('buy', 1, array(10 => array(1, 1, 180000))),
		array('switch', 1),
		array('give back', 2, array(10 => 1)),
	));
	pg_assert_same(array(null, 180000), $out[2][1], 'the purchase raised no count, so its return lowers none');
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
