<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the catalogue's part of the move to another base currency
 * (includes/fn/base_move_catalogue.php): what an amount, a tier text and a
 * variant rule set get, how an amount saved meanwhile is told, how the copy
 * and a batch are cut, what waits, and how the price history is read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_catalogue.php');

// A shop that moved from USD to EUR at 0.8 on second 1000.
function base_move_catalogue_test_move(array $more = array())
{
	return $more + pg_base_move_record('USD', 'EUR', '0.80000000', 1000, array());
}

function base_move_catalogue_test_values($table, array $row, array $copy, array $more = array())
{
	return pg_base_move_catalogue_values($table, $row, $copy, base_move_catalogue_test_move($more));
}

// An amount still as the copy has it is converted; none stays none.
function test_base_move_catalogue_amounts()
{
	$values = base_move_catalogue_test_values('products', array('price' => '2400', 'compare_at_price' => null, 'extra_shipping_cost' => '0'), array('price' => '2400', 'compare_at_price' => null, 'extra_shipping_cost' => '0'));

	pg_assert_same(array('price' => 2400), $values['was']);
	pg_assert_same(array('price' => 1920), $values['set']);
	pg_assert_same(false, $values['kept']);

	pg_assert_same(1, base_move_catalogue_test_values('products', array('price' => '10', 'compare_at_price' => null, 'extra_shipping_cost' => '0'), array('price' => 10, 'compare_at_price' => null, 'extra_shipping_cost' => 0), array('rate' => '0.02417000'))['set']['price'], 'never free');
	pg_assert_same(-400, base_move_catalogue_test_values('marketplace_price_rules', array('fixed' => '-500', 'step' => '0'), array('fixed' => -500, 'step' => 0))['set']['fixed'], 'a rule may take off');
}

// Value by value: a form posts back the amounts nobody touched.
function test_base_move_catalogue_saved_meanwhile_stays()
{
	$values = base_move_catalogue_test_values('products', array('price' => '3000', 'compare_at_price' => '5000', 'extra_shipping_cost' => '700'), array('price' => 2400, 'compare_at_price' => '5000', 'extra_shipping_cost' => '0'));

	pg_assert_same(array('compare_at_price' => 4000), $values['set'], 'the price and the new fee are of the new base');
	pg_assert_same(true, $values['kept']);

	$again = base_move_catalogue_test_values('products', array('price' => '1920', 'compare_at_price' => null, 'extra_shipping_cost' => '0'), array('price' => '2400', 'compare_at_price' => null, 'extra_shipping_cost' => '0'));
	pg_assert_same(array(), $again['set'], 'a converted row planned again');
}

function test_base_move_catalogue_tiers()
{
	$text = '0:3,10000:5,20050:10';

	pg_assert_same('0:3,8000:5,16040:10', pg_base_move_catalogue_tiers($text, $text, '0.80000000', 'EUR'));
	pg_assert_same('0:3,8000:7,30000:15', pg_base_move_catalogue_tiers('0:3,10000:7,30000:15', $text, '0.80000000', 'EUR'), 'a rung added meanwhile is of the new base');

	foreach (array('10000:5,x', '10000', '100.5:5', '10000:5,', ':5', '-100:5', '10000:5:6') as $broken) {
		pg_assert_same(null, pg_base_move_catalogue_tiers($broken, $broken, '0.80000000', 'EUR'), $broken);
	}

	$values = base_move_catalogue_test_values('offer_conditions', array('text_value' => '10000:5,x'), array('text_value' => '10000:5,x'));
	pg_assert_same(array(), $values['set']);
	pg_assert_same(true, $values['broken']);
}

// Multipliers and percentages stay, and so does everything unknown.
function test_base_move_catalogue_variant_rules()
{
	$rules = '{"version":1,"base":10000,"attributes":['
		. '{"attribute_id":3,"mode":"set","options":[{"option_id":7,"amount":12050},{"option_id":8,"amount":0}]},'
		. '{"attribute_id":4,"mode":"multiply","options":[{"option_id":9,"factor":1.15}]},'
		. '{"attribute_id":5,"mode":"adjust","options":[{"option_id":10,"amount":-500},{"option_id":11,"percent":12.5}]}],"note":"Größe"}';
	$moved = '{"version":1,"base":8000,"attributes":['
		. '{"attribute_id":3,"mode":"set","options":[{"option_id":7,"amount":9640},{"option_id":8,"amount":0}]},'
		. '{"attribute_id":4,"mode":"multiply","options":[{"option_id":9,"factor":1.15}]},'
		. '{"attribute_id":5,"mode":"adjust","options":[{"option_id":10,"amount":-400},{"option_id":11,"percent":12.5}]}],"note":"Größe"}';

	pg_assert_same($moved, pg_base_move_catalogue_variants($rules, '0.80000000', 'EUR'));

	foreach (array('{"version":1,"base":100', '[]', '"x"', '{"base":100}', '{"base":"a","attributes":[]}', '{"base":100,"attributes":[{"mode":"set"}]}', '{"base":100,"attributes":[{"mode":"set","options":[{"amount":"x"}]}]}') as $broken) {
		pg_assert_same(null, pg_base_move_catalogue_variants($broken, '0.80000000', 'EUR'), $broken);
	}

	$same = base_move_catalogue_test_values('product_groups', array('variant_price_rules' => $rules), array('variant_price_rules' => md5($rules)));
	pg_assert_same($moved, $same['set']['variant_price_rules']);
	pg_assert_same(array(), base_move_catalogue_test_values('product_groups', array('variant_price_rules' => $moved), array('variant_price_rules' => md5($rules)))['set']);
}

// The copy is cut into texts that fit config_text, each with its table.
function test_base_move_copy_is_cut()
{
	$rows = array();

	for ($id = 1; $id <= 9000; $id++) {
		$rows[] = array($id, (string) (2400 + $id), null, '0');
	}

	$texts = pg_base_move_copy_texts('products', $rows);
	$read = array();

	pg_assert_true(count($texts) > 1);

	foreach ($texts as $text) {
		pg_assert_true(strlen($text) <= PG_BASE_MOVE_COPY_BYTES);
		$copy = json_decode($text, true);
		pg_assert_same('products', $copy['table']);
		$read = array_merge($read, $copy['rows']);
	}

	pg_assert_same($rows, $read);
	pg_assert_same(array(), pg_base_move_copy_texts('zones', array()));
}

function base_move_copy_test_writes($table, array $rows, array $now, $bytes = PG_BASE_MOVE_COPY_BATCH_BYTES)
{
	return pg_base_move_copy_writes($table, pg_base_move_catalogue_tables()[$table], $rows, $now, function ($table, $row, $copy) {
		return base_move_catalogue_test_values($table, $row, $copy);
	}, 5000, $bytes);
}

// Rows with the same values share a write; an account's price names the
// account beside the product; a batch ends where the record would be full.
function test_base_move_copy_writes()
{
	$built = base_move_copy_test_writes('erp_account_prices', array(
		array(9, '500', 1), array(8, '500', 1), array(9, '500', 2), array(7, '500', 1),
	), array('9|1' => array('price' => '500'), '8|1' => array('price' => '500'), '9|2' => array('price' => '500'), '7|1' => array('price' => '600')));

	pg_assert_same(2, count($built['writes']));
	pg_assert_same(array(9, 8), $built['writes'][0]['ids']);
	pg_assert_same(array('account_id' => 1), $built['writes'][0]['where']);
	pg_assert_same('product_id', $built['writes'][0]['key']);
	pg_assert_same(array('erp_account_prices' => 3, 'kept' => 1), $built['counts']);
	pg_assert_same(4, $built['taken']);

	$query = pg_base_move_write_query($built['writes'][0]);
	pg_assert_true(strpos($query[0], 'WHERE product_id IN (9, 8) AND `account_id` = ?') !== false, $query[0]);
	pg_assert_same(array('400', '1', '500'), $query[1]);
	$missed = pg_base_move_missed_query($built['writes'][0]);
	pg_assert_true(strpos($missed[0], '`account_id` = ? AND NOT (`price` = ?)') !== false, 'the same product of another account is not missed');
	pg_assert_same(array('1', '400'), $missed[1]);

	$rows = array();
	$now = array();

	for ($id = 1; $id <= 300; $id++) {
		$rows[] = array($id, (string) (100000 + $id), (string) (200000 + $id), (string) (300000 + $id));
		$now[$id . '|'] = array('price' => (string) (100000 + $id), 'compare_at_price' => (string) (200000 + $id), 'extra_shipping_cost' => (string) (300000 + $id));
	}

	$built = base_move_copy_test_writes('products', $rows, $now);
	pg_assert_true(($built['taken'] > 50) && ($built['taken'] < 300));
	pg_assert_same($built['taken'], $built['counts']['products']);
	pg_assert_true(strlen(json_encode($built['writes'])) <= PG_BASE_MOVE_COPY_BATCH_BYTES);
	pg_assert_same(5000, $built['writes'][0]['set']['timestamp'], 'a sync that reads what changed sees the product');
	pg_assert_same(false, isset($built['writes'][0]['was']['timestamp']));
	pg_assert_same(1, base_move_copy_test_writes('products', $rows, $now, 1)['taken']);

	$gone = base_move_copy_test_writes('zones', array(array(4, '100', '0', '0', '0')), array());
	pg_assert_same(array(array(), array(), 1), array($gone['writes'], $gone['counts'], $gone['taken']), 'a row deleted since');
}

// An account's price finer than a hundredth keeps its two columns together:
// 0.085 is 9 hundredths and 85,000 millionths, and moves as 0.085.
function test_base_move_catalogue_fine_account_price()
{
	$pair = function ($price, $fine, $copy_price, $copy_fine, array $more = array()) {
		return base_move_catalogue_test_values('erp_account_prices', array('price' => $price, 'price_fine' => $fine), array('price' => $copy_price, 'price_fine' => $copy_fine), $more);
	};

	$moved = $pair('9', '85000', '9', '85000');
	pg_assert_same(array('price' => 9, 'price_fine' => 85000), $moved['was']);
	pg_assert_same(array('price' => 7, 'price_fine' => 68000), $moved['set'], '0.085 x 0.8 is 0.068');

	pg_assert_same(array('price' => 0, 'price_fine' => 3200), $pair('0', '4000', '0', '4000')['set'], '0.004 is a price, though its hundredths are 0');
	pg_assert_same(array('price' => 1, 'price_fine' => 6800), $pair('1', '8500', '1', '8500')['set']);
	pg_assert_same(array('price' => 4, 'price_fine' => 0), $pair('5', '50000', '5', '50000')['set'], 'whole hundredths keep no fine price');
	pg_assert_same(array('price' => 400, 'price_fine' => 0), $pair('500', '0', '500', '0')['set'], 'and move as they did');
	pg_assert_same(array('price' => 0, 'price_fine' => 100), $pair('0', '200', '0', '200', array('rate' => '0.02417000'))['set'], 'never free, and no more than four decimals');
	pg_assert_same(array('price' => 10, 'price_fine' => 0), $pair('9', '85000', '9', '85000', array('rate' => '1.17647059'))['set'], 'a price that comes out in hundredths');
	pg_assert_same(array('price' => 8, 'price_fine' => 0), $pair('10', '85000', '10', '85000')['set'], 'a fine price out of date is not read');

	// Whole units in a currency without decimals.
	pg_assert_same(array('price' => 1300, 'price_fine' => 0), $pair('9', '85000', '9', '85000', array('new' => 'JPY', 'rate' => '150.00000000'))['set']);
	pg_assert_same(array('price' => 100, 'price_fine' => 0), $pair('0', '4000', '0', '4000', array('new' => 'JPY', 'rate' => '110.00000000'))['set']);

	// A price saved since is of the new base, whichever column tells it.
	foreach (array($pair('9', '86000', '9', '85000'), $pair('12', '0', '9', '85000')) as $saved) {
		pg_assert_same(array(), $saved['set']);
		pg_assert_same(true, $saved['kept']);
	}

	pg_assert_same(array(), $pair('0', '0', '0', '0')['set']);
	pg_assert_same(array(), $pair('9', '85000', '9', '85000', array('rate' => '1.00000000'))['set'], 'a price that stays writes nothing');
}

// Both columns stand in the write and in its search for rows it missed, so a
// price saved between them never ends as half of each.
function test_base_move_catalogue_fine_account_price_write()
{
	$about = pg_base_move_catalogue_tables()['erp_account_prices'];
	$about['amounts'] = array('price', 'price_fine');
	$values = function ($table, $row, $copy) {
		return base_move_catalogue_test_values($table, $row, $copy);
	};

	$built = pg_base_move_copy_writes('erp_account_prices', $about, array(array(9, '500', '0', 1), array(8, '9', '85000', 1)),
		array('9|1' => array('price' => '500', 'price_fine' => '0'), '8|1' => array('price' => '9', 'price_fine' => '85000')), $values, 5000);

	pg_assert_same(array('price' => 500, 'price_fine' => 0), $built['writes'][0]['was']);
	pg_assert_same(array('price' => 7, 'price_fine' => 68000), $built['writes'][1]['set']);

	// A copy taken before the site had the column has one amount less a row.
	$before = pg_base_move_copy_writes('erp_account_prices', $about, array(array(9, '500', 1)), array('9|1' => array('price' => '500', 'price_fine' => '0')), $values, 5000);
	pg_assert_same(array('price' => 400, 'price_fine' => 0), $before['writes'][0]['set']);
}

function test_base_move_catalogue_fine_account_price_too_large()
{
	$move = base_move_catalogue_test_move(array('rate' => '41.37500000'));

	pg_assert_same(true, pg_base_move_catalogue_fits('erp_account_prices', array('price' => '9', 'price_fine' => '85000'), $move));
	pg_assert_same(true, pg_base_move_catalogue_fits('erp_account_prices', array('price' => '214748365', 'price_fine' => '2147483645000000'), $move), 'the highest a person can type');
	pg_assert_same(false, pg_base_move_catalogue_fits('erp_account_prices', array('price' => '899999999999999', 'price_fine' => '8999999999999985000'), $move));
}

// What the columns could not keep refuses the move when it is opened.
function test_base_move_catalogue_too_large()
{
	pg_assert_same(false, pg_base_move_catalogue_too_large('shipping_methods', array(99999999), '41.37500000'));
	pg_assert_same(true, pg_base_move_catalogue_too_large('shipping_methods', array(999999999), '41.37500000'));
	pg_assert_same(true, pg_base_move_catalogue_too_large('products', array(1, 99999999), '41.37500000'), 'a signed column');
	pg_assert_same(true, pg_base_move_catalogue_too_large('marketplace_price_rules', array(-99999999), '41.37500000'));
	pg_assert_same(false, pg_base_move_catalogue_too_large('erp_account_prices', array(99999999999), '41.37500000'));
	pg_assert_same(false, pg_base_move_catalogue_too_large('products', array(null, 0), '41.37500000'));
}

// A product saved by a request that began before the change is in the old
// base although it differs from the copy: its history row says so.
function test_base_move_catalogue_late_prices()
{
	$writes = pg_base_move_catalogue_late_writes(array(
		array('product_id' => '5', 'price' => '3000', 'currency' => 'USD', 'price_now' => '3000'),
		array('product_id' => '6', 'price' => '3000', 'currency' => 'USD', 'price_now' => '2400'),
		array('product_id' => '7', 'price' => '3000', 'currency' => 'EUR', 'price_now' => '3000'),
	), base_move_catalogue_test_move(), 5000);

	pg_assert_same(1, count($writes));
	pg_assert_same(array(array(5), array('price' => 3000), array('price' => 2400, 'timestamp' => 5000)), array($writes[0]['ids'], $writes[0]['was'], $writes[0]['set']));
}

// What works with prices waits from the opening until the part is through,
// and in a request that still counts in the old base.
function test_base_move_waits()
{
	$open = base_move_catalogue_test_move();
	$through = base_move_catalogue_test_move(array('done' => array('catalogue' => array())));

	pg_assert_same(true, pg_base_move_part_open($open, 'catalogue'));
	pg_assert_same(false, pg_base_move_part_open($through, 'catalogue'));
	pg_assert_same(true, pg_base_move_part_open($through, 'erp'), 'the price floor reads product costs');
	pg_assert_same(false, pg_base_move_part_open(array('finished' => 9) + $open, 'catalogue'), 'a move finished before this part existed');
	pg_assert_same(false, pg_base_move_part_open(null, 'catalogue'));

	pg_assert_same(true, pg_base_move_waits_for($open, 'catalogue', 'EUR', 'EUR'));
	pg_assert_same(false, pg_base_move_waits_for($through, 'catalogue', 'EUR', 'EUR'));
	pg_assert_same(true, pg_base_move_waits_for($through, 'catalogue', 'USD', 'EUR'));
	pg_assert_same(false, pg_base_move_waits_for(array('finished' => 9) + $through, 'catalogue', 'USD', 'USD'), 'the base was set back by hand');
	pg_assert_same(false, pg_base_move_waits_for(null, 'catalogue', 'USD', 'USD'));

	pg_assert_same(array('balances', 'catalogue', 'settings', 'orders', 'erp', 'sums'), pg_base_move_parts());
}

// Every way a price leaves the shop asks before it reads one.
function test_base_move_sends_wait()
{
	$asks = array(
		'includes/api/outbound/sync.php' => array('function mp_sync_push(' => "pg_base_move_waits('erp')", 'function mp_sync_buybox(' => "pg_base_move_waits('erp')"),
		'includes/fn/sales_watch.php' => array('function pg_sales_watch_price_check(' => "pg_base_move_waits('erp')"),
		'includes/fn/product_feeds.php' => array('function pg_product_feed_refresh(' => 'pg_base_move_waits()'),
		'includes/fn/supplier_feed_choice.php' => array('function pg_supplier_feed_reprice_tick(' => 'pg_base_move_waits()'),
		'includes/fn/price_history.php' => array('function pg_price_history_offer_pass_due(' => 'pg_base_move_waits()'),
		'includes/fn/parasut.php' => array('function parasut_sync_product(' => 'pg_base_move_waits()'),
		'mailchimp.php' => array('function mailchimp_sync(' => 'pg_base_move_waits()'),
	);

	foreach ($asks as $file => $functions) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($functions as $function => $call) {
			$body = substr($source, (int) strpos($source, $function));
			$end = strpos($body, "\n}");
			pg_assert_true(strpos(substr($body, 0, $end), $call) !== false, $file . ' ' . $function);
		}
	}
}

// A history row of the old base is read at the move's rate.
function test_base_move_catalogue_history_row()
{
	$move = base_move_catalogue_test_move();

	pg_assert_same(array('price' => 1920, 'currency' => 'EUR'), pg_price_history_rebased(array('price' => '2400', 'currency' => 'USD'), $move, 'EUR'));
	pg_assert_same(array('price' => '2400', 'currency' => 'EUR'), pg_price_history_rebased(array('price' => '2400', 'currency' => 'EUR'), $move, 'EUR'));
	pg_assert_same(array('price' => '2400', 'currency' => 'TRY'), pg_price_history_rebased(array('price' => '2400', 'currency' => 'TRY'), $move, 'EUR'), 'a base before the last one');
	pg_assert_same(array('price' => '2400', 'currency' => 'USD'), pg_price_history_rebased(array('price' => '2400', 'currency' => 'USD'), $move, 'TRY'), 'the base was changed again by hand');
	pg_assert_same(array('price' => '2400', 'currency' => 'USD'), pg_price_history_rebased(array('price' => '2400', 'currency' => 'USD'), null, 'EUR'));
}

// No row is written for a price the move carried over, nor for a save that
// left an unconverted one alone while the job runs.
function test_base_move_catalogue_history_changes()
{
	$newest = array(5 => array('price' => '2400', 'currency' => 'USD'));
	$open = base_move_catalogue_test_move();
	$through = base_move_catalogue_test_move(array('done' => array('catalogue' => array())));

	pg_assert_same(array(), pg_price_history_changes(array(5 => 1920), $newest, 'EUR', $through));
	pg_assert_same(array(), pg_price_history_changes(array(5 => 1920), $newest, 'EUR', $open));
	pg_assert_same(array(), pg_price_history_changes(array(5 => 2400), $newest, 'EUR', $open));
	pg_assert_same(array(5 => 2400), pg_price_history_changes(array(5 => 2400), $newest, 'EUR', $through));
	pg_assert_same(array(5 => 3000), pg_price_history_changes(array(5 => 3000), $newest, 'EUR', $open));
	pg_assert_same(array(5 => 2400), pg_price_history_changes(array(5 => 2400), $newest, 'EUR'), 'a base changed without the move');
}

// The recorder converts what a request of the old base has just saved.
function test_base_move_catalogue_request_of_the_old_base()
{
	pg_assert_same(0, pg_base_move_catalogue_settle(array(5 => 3000), 'EUR', base_move_catalogue_test_move()), 'a request of the new base');
	pg_assert_same(0, pg_base_move_catalogue_settle(array(5 => 3000), 'USD', null));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/price_history.php');
	pg_assert_true(strpos($source, 'pg_base_move_catalogue_settle($changes, $currency, $move)') !== false);
}

// The lines of a cart with a payment started are left by the very condition
// the orders' part marks the cart by.
function test_base_move_catalogue_paying_carts()
{
	$sql = pg_base_move_orders_paying_sql(100000);

	pg_assert_true(strpos($sql, 'orders.transaction_id') !== false);
	pg_assert_true(strpos(pg_base_move_catalogue_tables(100000)['order_items']['where'], "NOT (orders.type <> 'local' AND " . $sql . ')') !== false);
}

// A cart that waited for a payment in the old base and is priced again.
function test_base_move_catalogue_cart_leaves_the_old_base()
{
	$move = base_move_catalogue_test_move();

	pg_assert_same(true, pg_base_move_catalogue_cart_due('USD', '', 900, 'EUR', $move));
	pg_assert_same(true, pg_base_move_catalogue_cart_due('USD', 'GBP', 900, 'EUR', array('finished' => 2000) + $move), 'long after the job');
	pg_assert_same(false, pg_base_move_catalogue_cart_due('', 'GBP', 900, 'EUR', $move), 'the job converts it');
	pg_assert_same(false, pg_base_move_catalogue_cart_due('GBP', '', 900, 'EUR', $move));
	pg_assert_same(false, pg_base_move_catalogue_cart_due('USD', '', 1001, 'EUR', $move), 'a cart begun after, in a market with that currency');
	pg_assert_same(false, pg_base_move_catalogue_cart_due('USD', '', 900, 'USD', $move), 'the base was set back');
	pg_assert_same(false, pg_base_move_catalogue_cart_due('USD', '', 900, 'EUR', null));
}

// The market cart asks both: the donation lines of a cart whose old code it
// has just taken off, and no note while the prices may still be old, so the
// cart is priced again at its next reading.
function test_base_move_catalogue_market_cart_asks()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/market_cart.php');
	$point = substr($source, (int) strpos($source, 'function pg_market_cart_point('));
	$sync = substr($source, (int) strpos($source, 'function pg_market_cart_sync('));

	$written = strpos($point, 'UPDATE orders SET market_id');
	$once = strpos($point, 'mysqli_affected_rows(db::$con) === 1');
	$forgotten = strpos($point, 'pg_market_cart_forget($order_id)');
	$call = strpos($point, 'pg_base_move_catalogue_cart($order_id, $row[\'charged_currency\'], $target[\'currency\'])');
	pg_assert_true(($written !== false) && ($written < $once) && ($once < $forgotten) && ($forgotten < $call), 'at the rate of the new currency, by the request that wrote it');

	$read = strpos($sync, "pg_base_move_part_open(pg_base_move_now(), pg_base_move_sale_part())");
	$priced = strpos($sync, 'pg_market_cart_rework($order_id)');
	pg_assert_true(($read !== false) && ($read < $priced), 'asked before the cart is priced');
	pg_assert_true(strpos($sync, 'if ($behind && !$waits)') > $priced);
}
