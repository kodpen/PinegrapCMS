<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cost of stock finer than a hundredth: a screw bought at
 * 0.0085 (includes/erp/stock.php and every reader of a cost). The documents
 * are written by tests/helpers/erp_purchase_undone_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_value.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit_goods_lost.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_goods_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sales_watch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_erp.php');

// What a call answers on a site whose update has added the fine columns.
function erp_fine_stock_cost_updated($call)
{
	$state = &pg_schema_cache_state();
	$saved_state = $state;
	$saved_con = db::$con;

	// An object that is no mysqli link: a query on it is an error of its own.
	db::$con = new stdClass();
	$state = array('loaded' => true, 'file' => '', 'cache' => array('tables' => array(
		'erp_product_costs' => array('product_id', 'avg_cost', 'avg_cost_fine', 'last_cost', 'last_cost_fine'),
		'erp_stock_moves' => array('id', 'cost_total', 'unit_cost', 'unit_cost_fine'),
	), 'missing' => array()), 'forgotten' => array());

	try {
		return $call();
	} finally {
		db::$con = $saved_con;
		$state = $saved_state;
	}
}

// The rows after each step, with the documents changing the count.
function erp_fine_stock_cost_steps($steps, $shop = array())
{
	$shop += array('products' => array(1 => array('stock' => 0)), 'documents_on' => 1, 'whole' => 1);
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_purchase_undone_run.php') . ' '
		. escapeshellarg((string) json_encode($shop + array('steps' => $steps))) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), 'the documents are written: ' . mb_substr($text, 0, 600));

	return is_array($out) ? $out : array_fill(0, count($steps), array('costs' => array(), 'stock' => array(array('id' => 1, 'inventory_quantity' => 0)), 'moves' => array()));
}

// What the stock screen says the product's stock is worth.
function erp_fine_stock_cost_worth(array $after, $product_id = 1)
{
	$stock = array_column($after['stock'], 'inventory_quantity', 'id')[$product_id];

	return erp_stock_worth(($after['costs'][$product_id] ?? array('avg_cost' => 0)) + array('inventory' => 1, 'inventory_quantity' => $stock))['total'];
}

function erp_fine_stock_cost_sold(array $after)
{
	return array_sum(array_column(array_filter($after['moves'], function ($move) {
		return $move['kind'] === 'sale';
	}), 'cost_total'));
}

function test_erp_fine_stock_cost_ten_thousand_screws()
{
	$out = erp_fine_stock_cost_steps(array(array('buy', 1, array(10 => array(1, 10000, 8500)))));
	$cost = $out[0]['costs'][1];

	pg_assert_same(8500, erp_fine_stock_cost_worth($out[0]), '10,000 pieces at 0.0085 are worth 85.00');
	pg_assert_same(array('0.0085', '0.0085'), array(erp_price_exact($cost, 'avg_cost'), erp_price_exact($cost, 'last_cost')));
	pg_assert_same(array('1', '8500'), array((string) $cost['avg_cost'], (string) $cost['avg_cost_fine']), 'the old column keeps the hundredths');
	pg_assert_same('0.0085', erp_price_exact($out[0]['moves'][0], 'unit_cost'));

	// Below half a hundredth the old column is 0, and the cost is known all the same.
	$out = erp_fine_stock_cost_steps(array(array('buy', 1, array(10 => array(1, 10000, 4000))), array('sell', 2, array(20 => array(1, 1)))));
	pg_assert_same(4000, erp_fine_stock_cost_worth($out[0]), 'and at 0.004, 40.00');
	pg_assert_same(true, pg_stock_move_costed($out[1]['moves'][1]), 'one of them sold cost 0.00, which is not "not known"');
	pg_assert_same(erp_money_out(0), erp_stock_move_cost_texts($out[1]['moves'][1])['total']);
}

// Each sale rounded on its own would take 0.01, 100.00 for the lot.
function test_erp_fine_stock_cost_sold_one_by_one()
{
	$steps = array(array('buy', 1, array(10 => array(1, 1000, 850))));

	for ($i = 1; $i <= 200; $i++) {
		$steps[] = array('sell', 100 + $i, array(100 + $i => array(1, 1)));
	}

	$out = erp_fine_stock_cost_steps($steps);
	$last = end($out);
	pg_assert_same(170, erp_fine_stock_cost_sold($last), '200 screws at 0.0085');
	pg_assert_same(850, erp_fine_stock_cost_sold($last) + erp_fine_stock_cost_worth($last), 'what is left and what was sold come to what was paid');

	// A sale cancelled and one returned take their part of it with them.
	$out = erp_fine_stock_cost_steps(array_merge(array_slice($steps, 0, 41), array(array('cancel', 101), array('cancel', 102), array('give back', 900, array(103 => 1))), array_slice($steps, 41, 60)));
	$last = end($out);
	$sum = 0;

	foreach ($last['moves'] as $move) {
		$sum += ($move['kind'] === 'purchase') ? 0 : (($move['direction'] === 'out') ? 1 : -1) * $move['cost_total'];
	}

	pg_assert_true(abs($sum - 97 * 0.85) <= 0.5, '97 of them are still sold: ' . $sum);
}

// A few thousand purchases and sales: what is worked out on the way is rounded
// to a millionth, which a few thousand units turn into some hundredths.
function test_erp_fine_stock_cost_does_not_drift()
{
	foreach (array(3 => 50, 7 => 1000) as $seed => $most) {
		$out = erp_fine_stock_cost_steps(array(array('history', $seed, 3000, $most)));
		$sums = array_column($out[0]['moves'], 'cost_total', 'kind');
		$left = $sums['purchase'] - $sums['sale'];

		pg_assert_true($sums['purchase'] > 40000, 'goods were bought: ' . $sums['purchase']);
		pg_assert_true(abs(erp_fine_stock_cost_worth($out[0]) - $left) <= 3, 'at most ' . $most . ' a purchase: worth ' . erp_fine_stock_cost_worth($out[0]) . ', left of what was paid ' . $left);
	}
}

function test_erp_fine_stock_cost_purchase_undone()
{
	$screws = array('buy', 1, array(10 => array(1, 3000, 2550)));
	$dear = array('buy', 2, array(20 => array(1, 1000, 1200)));

	$out = erp_fine_stock_cost_steps(array($screws, $dear, array('cancel', 2), array('give back', 3, array(10 => 1)), array('give back', 4, array(10 => 2999))));
	pg_assert_same('0.009375', erp_price_exact($out[1]['costs'][1], 'avg_cost'));
	pg_assert_same(array('0.0085', '0.0085'), array(erp_price_exact($out[2]['costs'][1], 'avg_cost'), erp_price_exact($out[2]['costs'][1], 'last_cost')), 'the dear ones cancelled');
	pg_assert_same(array('0.0085', 2549), array(erp_price_exact($out[3]['costs'][1], 'avg_cost'), erp_fine_stock_cost_worth($out[3])), 'one given back: 2,999 at 0.0085 are 25.4915');
	pg_assert_same('0.0085', erp_price_exact($out[3]['moves'][3], 'unit_cost'), 'it goes back at its own cost, not at the 0.01 it was rounded to');
	pg_assert_same(array(), $out[4]['costs'], 'the last purchase given back whole takes the cost away');

	// A third of 100.00 keeps its price to the last piece.
	$out = erp_fine_stock_cost_steps(array(array('buy', 1, array(10 => array(1, 3, 10000))), array('give back', 2, array(10 => 1)), array('give back', 3, array(10 => 2)), array('cancel', 3)));
	pg_assert_same('33.333333', erp_price_exact($out[1]['costs'][1], 'avg_cost'));
	pg_assert_same(array(), $out[2]['costs']);
	pg_assert_same('33.333333', erp_price_exact($out[3]['costs'][1], 'avg_cost'));
}

// The parts of a set share its line by what they cost.
function test_erp_fine_stock_cost_parts_of_a_set()
{
	$out = erp_fine_stock_cost_steps(array(
		array('buy', 1, array(10 => array(1, 10000, 8500), 11 => array(2, 10000, 4000))),
		array('buy', 2, array(20 => array(9, 100, 1250))),
	), array('products' => array(1 => array(), 2 => array(), 9 => array('bundle' => 1)), 'components' => array(array(2, 20, 1, 10), array(2, 20, 2, 10))));

	pg_assert_same(array(850, 400), array_map('intval', array_column(array_slice($out[1]['moves'], 2), 'cost_total')), 'at 0.01 and 0.00 the first one took it all');
}

// Rows of before the update: 0 in the new column, and nothing is worth more
// or less than it was.
function test_erp_fine_stock_cost_rows_of_before()
{
	$old = array('inventory' => '1', 'inventory_quantity' => '250', 'closed_quantity' => 3, 'avg_cost' => '333', 'avg_cost_fine' => '0', 'last_cost' => '340', 'last_cost_fine' => '0');
	pg_assert_same(array(253 * 333, 3 * 333), array(erp_stock_worth($old)['total'], erp_stock_worth($old)['closed']));
	pg_assert_same(array(erp_money_out(333), erp_money_out(340)), array(erp_stock_cost_text($old, 'avg_cost'), erp_stock_cost_text($old, 'last_cost')));
	pg_assert_same(-5 * 333, erp_stock_count_value($old, -5, 'EUR'));

	// Bought before the update: its sale costs the old average, and a new
	// purchase is averaged with it exactly.
	$before = array('sql', 'INSERT INTO erp_product_costs (product_id, avg_cost, last_cost, costed_quantity, last_move_id) VALUES (1, 333, 333, 100, 1)');
	$out = erp_fine_stock_cost_steps(array($before, array('sell', 1, array(10 => array(1, 7))), array('buy', 2, array(20 => array(1, 7, 2338)))), array('products' => array(1 => array('stock' => 100))));
	pg_assert_same(7 * 333, erp_fine_stock_cost_sold($out[1]));
	pg_assert_same(93 * 333 + 2338, erp_fine_stock_cost_worth($out[2]));

	// The update has not run yet: hundredths, as before it.
	$out = erp_fine_stock_cost_steps(array(array('buy', 1, array(10 => array(1, 3, 10000))), array('sell', 2, array(20 => array(1, 0.5)))), array('old' => 1));
	pg_assert_same(array(3333, 0), array((int) $out[0]['costs'][1]['avg_cost'], (int) $out[0]['costs'][1]['avg_cost_fine']));
	pg_assert_same(1667, erp_fine_stock_cost_sold($out[1]));
}

function test_erp_fine_stock_cost_is_shown_with_the_decimals_it_has()
{
	$row = array('avg_cost' => '20378', 'avg_cost_fine' => '203784012', 'last_cost' => '1', 'last_cost_fine' => '8500');
	pg_assert_same(array('203.784', '0.0085'), array(erp_stock_cost_shown($row, 'avg_cost'), erp_stock_cost_shown($row, 'last_cost')));
	pg_assert_same('0.00001', erp_stock_cost_shown(array('avg_cost' => 0, 'avg_cost_fine' => 10), 'avg_cost'), 'never 0 for a cost that is not');
	pg_assert_same('0', erp_stock_cost_shown(array('avg_cost' => null), 'avg_cost'));

	pg_assert_same(array(array('number', '0.0085'), array('money', 1250)), array(erp_list_export_cost($row, 'last_cost'), erp_list_export_cost(array('avg_cost' => '1250'), 'avg_cost')), 'a list\'s file');
	pg_assert_same(array(array('v' => '0.0085', 't' => 'number'), 1250), array(erp_accountant_cost($row, 'last_cost'), erp_accountant_cost(array('avg_cost' => '1250'), 'avg_cost')), 'the accountant\'s pack');

	$hint = erp_product_line_cost($row + array('last_cost_date' => '0000-00-00'));
	pg_assert_same(array('203.784', '0.0085', 1), array($hint['avg_exact'], $hint['last_exact'], $hint['last']), 'the editor\'s price of a purchase');
	pg_assert_false(isset(erp_product_line_cost(array('avg_cost' => 5, 'last_cost' => 1250, 'last_cost_date' => '0000-00-00'))['last_exact']), 'nothing new for a cost of whole hundredths');
}

// The query's cost is erp_price_exact()'s, also where the two columns disagree.
function test_erp_fine_stock_cost_in_a_query()
{
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE c (avg_cost INTEGER, avg_cost_fine INTEGER)');
	$cost_sql = erp_fine_stock_cost_updated(function () {
		return pg_stock_cost_sql('avg_cost', 'c');
	});

	pg_assert_same(array('c.avg_cost', 'c.avg_cost'), array(pg_stock_cost_sql('avg_cost', 'c'), pg_stock_cost_columns('avg_cost', 'c')), 'before the update has run');
	pg_assert_same('m.unit_cost, m.unit_cost_fine', erp_fine_stock_cost_updated(function () {
		return pg_stock_cost_columns('unit_cost', 'm');
	}));

	foreach (array(array(1, 8500), array(0, 4000), array(1250, 0), array(20378, 203784012), array(2, 8500), array(0, 0), array(1, 5000), array(33333, 333333333), array(-1, -8500)) as $pair) {
		$pdo->exec('DELETE FROM c');
		$pdo->exec('INSERT INTO c VALUES (' . implode(', ', $pair) . ')');
		$sql = pg_stock_cost_number($pdo->query('SELECT ' . $cost_sql . ' FROM c')->fetchColumn());
		$exact = erp_price_exact(array('avg_cost' => $pair[0], 'avg_cost_fine' => $pair[1]), 'avg_cost');
		pg_assert_same((string) (erp_price_millionths($exact) / 10000), (string) $sql, json_encode($pair));
		pg_assert_same((int) erp_price_line_total($exact, 10000), pg_stock_cost_total(erp_price_millionths($exact) / 10000, 10000), json_encode($pair) . ' times 10,000');
	}
}

function test_erp_fine_stock_cost_readers()
{
	$screw = array('avg_cost' => '1', 'avg_cost_fine' => '8500');

	pg_assert_same(-8500, erp_stock_count_value($screw, -10000, 'EUR'), 'a count that misses 10,000');
	pg_assert_same(-4000, erp_stock_count_value(array('avg_cost' => '0', 'avg_cost_fine' => '4000'), -10000, 'EUR'), 'and of the ones at 0.004');
	pg_assert_same(8500, erp_stock_plan_dead(10000, '2025-01-01', '2025-01-01', '2026-01-01', 30, 0.85)['value'], 'dead stock');

	$goods = pg_return_goods_fold(array(), array(), array(), array(array('return_id' => 1, 'order_id' => 1, 'received_at' => 0, 'product_id' => 1, 'units' => 10000, 'cost' => '0.8500')));
	pg_assert_same(array(8500, 0), array($goods['lost'], $goods['uncosted']), 'goods that came back unfit');

	$lost = erp_profit_goods_lost_fold(array(array('held' => 4000) + $goods['lines'][0]), array(), array(array('delta' => -1000, 'created_at' => 0) + $screw), 'EUR');
	pg_assert_same(array(5100, 850), array($lost['returns']['amount'], $lost['picks']['amount']), 'less the 4,000 the cost of goods sold holds, and a short pick');

	pg_assert_same('cost', pg_sales_watch_price_reason(1, null, 1.49, 100, 1, 0.5), 'sold at 0.01, bought at 0.0149');
	pg_assert_same('', pg_sales_watch_price_reason(1, null, 0.85, 100, 1, 0.5));
	pg_assert_same(1, mp_pricing_floor(array('cost' => 0.4)), 'a cost below half a hundredth has a floor');
	pg_assert_same(mp_pricing_floor(array('cost' => 20379)), mp_pricing_floor(array('cost' => 20378.4012)), 'a floor is above the cost');
}

function test_erp_fine_stock_cost_order_profit()
{
	$input = array(
		'order' => array('id' => 1, 'status' => 'complete', 'total' => 20000, 'erp_invoice_id' => 0),
		'items' => array(array('id' => 5, 'product_id' => 7, 'quantity' => 10000, 'price' => 2, 'tax_total' => 0)),
		'averages' => array(7 => 1), 'averages_fine' => array(7 => 8500),
	);
	$cost = function (array $more) use ($input) {
		$out = erp_order_profit_product_rows($more + $input);

		return $out['incomplete'] ? 'incomplete' : array_sum(array_column($out['rows'], 'amount'));
	};

	pg_assert_same(8500, $cost(array()), '10,000 screws at 0.0085');
	pg_assert_same(4000, $cost(array('averages' => array(7 => 0), 'averages_fine' => array(7 => 4000))), 'at 0.004 the cost is known');

	// A set's part keeps hundredths; the average that rounds to them says which.
	$set = array('items' => array(array('id' => 5, 'product_id' => 30, 'quantity' => 100, 'price' => 200, 'tax_total' => 0)));
	pg_assert_same(8500, $cost($set + array('components' => array(5 => array(array('product_id' => 7, 'quantity' => 100, 'unit_cost' => 1))))));
	pg_assert_same(20000, $cost($set + array('components' => array(5 => array(array('product_id' => 7, 'quantity' => 100, 'unit_cost' => 2))))), 'sold when it cost 0.02: that stays');

	$invoiced = array('order' => array('erp_invoice_id' => 3) + $input['order'],
		'invoice_moves' => array(array('product_id' => 7, 'quantity' => '1', 'cost_total' => '0', 'unit_cost' => '0', 'unit_cost_fine' => '4000')));
	pg_assert_same(0, $cost($invoiced), 'a sale of one at 0.004 is costed by its invoice, at 0.00');
	unset($invoiced['invoice_moves'][0]['unit_cost_fine']);
	pg_assert_same('incomplete', $cost($invoiced + array('averages' => array(), 'averages_fine' => array())), 'one without a cost is not');
}

function test_erp_fine_stock_cost_opening()
{
	$products = array(3 => array('avg_cost' => null), 4 => array('avg_cost' => '813', 'avg_cost_fine' => '8131123'));
	$posted = array(3 => '0' . erp_number_separators()['decimal'] . '0085', 4 => erp_decimal_text('8.1311'));
	$updated = erp_fine_stock_cost_updated(function () use ($posted, $products) {
		return erp_openings_costs_read($posted, $products);
	});
	pg_assert_same(array('costs' => array(3 => '0.0085'), 'errors' => array()), $updated, 'a box left as it was drawn does not round the cost behind it');

	$read = erp_openings_costs_read($posted, $products);
	pg_assert_same(array(array(), array(3)), array($read['costs'], array_keys($read['errors'])), 'refused until the update has run');

	$read = erp_openings_costs_read(array(3 => '0' . erp_number_separators()['decimal'] . '00851'), $products);
	pg_assert_same(array(array(), array(3)), array($read['costs'], array_keys($read['errors'])), 'a fifth decimal is refused, not rounded');
}

// The stock is worth the same after the move, whatever is behind the point.
function test_erp_fine_stock_cost_base_move()
{
	$move = pg_base_move_record('USD', 'EUR', '0.80000000', 1000, array());
	$row = array('avg_cost' => '1', 'avg_cost_fine' => '8500', 'last_cost' => '0', 'last_cost_fine' => '4000');

	pg_assert_same(array(1, 6800), pg_base_move_erp_cost('1', '8500', '0.80000000'), '0.0085 USD are 0.0068 EUR');
	pg_assert_same(array(0, 3200), pg_base_move_erp_cost('0', '4000', '0.80000000'), 'a cost below half a hundredth is one');
	pg_assert_same(array(400, 0), pg_base_move_erp_cost('500', '0', '0.80000000'), 'whole hundredths');
	pg_assert_same(array(813, 8131123), pg_base_move_erp_cost('1001', '0', '0.81230000'), 'and their decimals');
	pg_assert_same(array(2, 16000), pg_base_move_erp_cost('2', '8500', '0.80000000'), 'a fine cost out of date is not read');
	pg_assert_same(array(0, 1), pg_base_move_erp_cost('0', '1', '0.02000000'), 'never nothing');
	pg_assert_same(array(0, 0), pg_base_move_erp_cost('0', '0', '0.80000000'));
	pg_assert_same(array(128, 1275000), pg_base_move_erp_cost('1', '8500', '150.00000000'), 'a unit cost keeps its fraction in yen');

	erp_fine_stock_cost_updated(function () use ($row, $move) {
		$values = pg_base_move_erp_values('erp_product_costs', $row, $move);
		pg_assert_same(array('avg_cost' => 1, 'avg_cost_fine' => 8500, 'last_cost' => 0, 'last_cost_fine' => 4000), $values['was'], 'the write looks for both columns');
		pg_assert_same(array('avg_cost_fine' => 6800, 'last_cost_fine' => 3200), $values['set'], 'though one of them stays');
		pg_assert_same(array('avg_cost', 'last_cost', 'avg_cost_fine', 'last_cost_fine'), pg_base_move_erp_columns('erp_product_costs'));
		pg_assert_same(array('cost_total', 'unit_cost', 'unit_cost_fine'), pg_base_move_erp_columns('erp_stock_moves'));
		pg_assert_same(array(), pg_base_move_erp_values('erp_product_costs', array('avg_cost' => '0', 'avg_cost_fine' => '0', 'last_cost' => '0', 'last_cost_fine' => '0'), $move)['set']);
	});
	pg_assert_same(array('avg_cost', 'last_cost'), pg_base_move_erp_columns('erp_product_costs'), 'before the update has run');
	pg_assert_same(6800, erp_stock_worth(array_combine(array('avg_cost', 'avg_cost_fine'), pg_base_move_erp_cost('1', '8500', '0.80000000')) + array('inventory' => 1, 'inventory_quantity' => 10000))['total'], '85.00 USD of screws are 68.00 EUR');
}
