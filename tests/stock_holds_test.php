<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/stock_holds.php: the units free for an order (other
 * orders' live holds counted, expired rows and the order's own rows not), the
 * units an order needs held (plain lines, a bundle's components as one pool
 * with the same product bought alone, untracked and back-order products left
 * out), the sweep's statement, and the places outside the module that take an
 * order's or a product's rows along (delete_order.php, the product delete,
 * the general job, the migration step and get_tables()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/checkout_source.php');

// A hold row as the module reads it.
function stock_holds_test_row($order_id, $quantity, $expires_at)
{
	return array('order_id' => (string) $order_id, 'quantity' => (string) $quantity, 'expires_at' => (string) $expires_at);
}

// Other orders' live holds come off the stock.
function test_stock_holds_units_free_other_orders()
{
	$now = 1000;
	$holds = array(stock_holds_test_row(7, 2, 1500), stock_holds_test_row(8, 1, 1200));

	pg_assert_same(2, pg_stock_hold_units_free(5, $holds, 9, $now), 'five less three held');
	pg_assert_same(0, pg_stock_hold_units_free(3, $holds, 9, $now), 'all held');
	pg_assert_same(0, pg_stock_hold_units_free(2, $holds, 9, $now), 'never below 0');
	pg_assert_same(4, pg_stock_hold_units_free(4, array(), 9, $now), 'no holds: the stock');
	pg_assert_same(0, pg_stock_hold_units_free(-3, array(), 9, $now), 'stock below 0 counts as 0');
}

// A row that ran out counts for nothing from that second.
function test_stock_holds_units_free_expired()
{
	$holds = array(stock_holds_test_row(7, 2, 1000), stock_holds_test_row(8, 1, 999), stock_holds_test_row(6, 1, 1001));

	pg_assert_same(4, pg_stock_hold_units_free(5, $holds, 9, 1000), 'only the row still running counts');
	pg_assert_same(5, pg_stock_hold_units_free(5, $holds, 9, 2000), 'all ran out');
}

// The order's own rows are not counted against it.
function test_stock_holds_units_free_own_rows()
{
	$holds = array(stock_holds_test_row(9, 3, 1500), stock_holds_test_row(7, 1, 1500));

	pg_assert_same(4, pg_stock_hold_units_free(5, $holds, 9, 1000), 'own three not counted');
	pg_assert_same(1, pg_stock_hold_units_free(5, $holds, 0, 1000), 'no order: every hold counts');
}

// Stock as pg_stock_hold_order_needs() reads it.
function stock_holds_test_stock()
{
	return array(
		1 => array('tracked' => true, 'backorder' => false),
		2 => array('tracked' => true, 'backorder' => false),
		3 => array('tracked' => false, 'backorder' => false),
		4 => array('tracked' => true, 'backorder' => true),
	);
}

// Plain lines: tracked products without back orders, one entry per product,
// in id order.
function test_stock_holds_order_needs_plain_lines()
{
	$lines = array(
		array('product_id' => 2, 'quantity' => 1),
		array('product_id' => 1, 'quantity' => 2),
		array('product_id' => 2, 'quantity' => 3),
		array('product_id' => 3, 'quantity' => 4),
		array('product_id' => 4, 'quantity' => 5),
		array('product_id' => 9, 'quantity' => 1),
		array('product_id' => 1, 'quantity' => 0),
	);

	$needs = pg_stock_hold_order_needs($lines, stock_holds_test_stock());

	pg_assert_same(array(1 => 2, 2 => 4), $needs, 'two lines of product 2 add up; untracked, back order and unknown left out');
	pg_assert_same(array(1, 2), array_keys($needs), 'id order');
	pg_assert_same(array(), pg_stock_hold_order_needs(array(), stock_holds_test_stock()), 'no lines');
}

// A bundle line holds each tracked component for its quantity per bundle
// times the line's quantity; a component also bought alone is one pool.
function test_stock_holds_order_needs_bundle_one_pool()
{
	$lines = array(
		array('product_id' => 50, 'quantity' => 2, 'components' => array(
			array('product_id' => 2, 'quantity' => 3),
			array('product_id' => 1, 'quantity' => 1),
			array('product_id' => 3, 'quantity' => 5),
			array('product_id' => 4, 'quantity' => 1),
		)),
		array('product_id' => 2, 'quantity' => 1),
	);

	pg_assert_same(array(1 => 2, 2 => 7), pg_stock_hold_order_needs($lines, stock_holds_test_stock()), 'bundle 2 x (3 of 2, 1 of 1) plus 1 of 2 alone');

	$empty = array(array('product_id' => 50, 'quantity' => 1, 'components' => array()));

	pg_assert_same(array(), pg_stock_hold_order_needs($empty, stock_holds_test_stock()), 'a bundle with no contents holds nothing');
}

// The units a location holds are the stock the free units come from.
function test_stock_holds_location()
{
	$holds = array(stock_holds_test_row(7, 2, 1500));

	pg_assert_same(1, pg_stock_hold_units_free(pg_stock_available_at(array(1 => 3, 2 => 10), 1, 1, 13), $holds, 9, 1000), 'location 1 holds 3, 2 held there');
	pg_assert_same(0, pg_stock_hold_units_free(pg_stock_available_at(array(1 => 3), 2, 1, 3), $holds, 9, 1000), 'nothing at location 2');
	pg_assert_same(3, pg_stock_hold_units_free(pg_stock_available_at(array(), 1, 1, 5), $holds, 9, 1000), 'no rows yet: the total at the default');
	pg_assert_same(0, pg_stock_hold_location(0), 'no location stays 0');
	pg_assert_same(4, pg_stock_hold_location('4'), 'a location id');
	pg_assert_same(0, pg_stock_hold_location(-2), 'never below 0');
}

// The sweep deletes rows a day past their end, in batches.
function test_stock_holds_sweep_query()
{
	$sql = pg_stock_hold_sweep_query(200000, 500);

	pg_assert_contains('DELETE FROM stock_holds', $sql, 'deletes holds');
	pg_assert_contains('expires_at < 113600', $sql, 'a day before now');
	pg_assert_contains('LIMIT 500', $sql, 'in batches');
}

// A hold lasts fifteen minutes.
function test_stock_holds_minutes()
{
	pg_assert_same(15, PG_STOCK_HOLD_MINUTES, 'fifteen minutes');
	pg_assert_same('pg_stock_hold_12', pg_stock_hold_lock_name(12), 'the lock of a product');
	pg_assert_same('pg_stock_hold_' . substr(md5('shop'), 0, 16) . '_12', pg_stock_hold_lock_name(12, 'shop'), 'the database is part of the name');
	pg_assert_true(strlen(pg_stock_hold_lock_name(4294967295, str_repeat('x', 200))) <= 64, 'within 64 characters');
}

// The source of a file under pinegrap/.
function stock_holds_test_source($path)
{
	return pg_test_checkout_source($path);
}

// The places outside the module that know the holds.
function test_stock_holds_callers()
{
	$delete_order = stock_holds_test_source('delete_order.php');
	pg_assert_contains('pg_stock_hold_release(', $delete_order, 'a deleted order takes its rows');

	$builder = stock_holds_test_source('product_builder.php');
	pg_assert_contains('pg_stock_hold_forget_product($product_id)', $builder, 'a deleted product takes its rows');

	$job = stock_holds_test_source('job.php');
	pg_assert_contains('pg_stock_hold_sweep_daily()', $job, 'the general job sweeps');

	$functions = stock_holds_test_source('functions.php');
	pg_assert_contains("/includes/fn/stock_holds.php'", $functions, 'loaded with the modules');

	$migration = stock_holds_test_source('includes/migrations/2026.11.0.php');
	pg_assert_contains('upgrade_2026_11_0_stock_holds();', $migration, 'the step is called');
	pg_assert_contains("install_create_table('stock_holds'", $migration, 'created with the helper');
	pg_assert_contains('UNIQUE KEY uniq_order_product_location (order_id, product_id, location_id)', $migration, 'one row per order, product and location');

	$install = stock_holds_test_source('install/index.php');
	pg_assert_contains("'stock_holds',", $install, 'in get_tables()');

	// A hold is a claim, never a stock figure.
	$module = stock_holds_test_source('includes/fn/stock_holds.php');
	pg_assert_false(strpos($module, 'UPDATE products') !== false, 'no stock write');
	pg_assert_false(strpos($module, 'product_stock') !== false, 'no location stock read or write');
}

// Other orders' live holds summed per product; own and expired rows left out.
function test_stock_holds_held_by_others()
{
	$holds = array(
		array('product_id' => '4', 'order_id' => '7', 'quantity' => '2', 'expires_at' => '1500'),
		array('product_id' => '4', 'order_id' => '8', 'quantity' => '1', 'expires_at' => '1200'),
		array('product_id' => '5', 'order_id' => '9', 'quantity' => '3', 'expires_at' => '1500'),
		array('product_id' => '6', 'order_id' => '7', 'quantity' => '4', 'expires_at' => '1000'));

	pg_assert_same(array(4 => 3), pg_stock_hold_held_by_others($holds, 9, 1000), 'own and expired rows left out');
	pg_assert_same(array(4 => 3, 5 => 3), pg_stock_hold_held_by_others($holds, 0, 1000), 'no order: every live hold');
	pg_assert_same(array(), pg_stock_hold_held_by_others(array(), 9, 1000), 'no holds');
}

// The stock a check counts: unchanged with nothing held, else less the held units.
function test_stock_holds_less_held()
{
	pg_assert_same(5, pg_stock_hold_less_held(5, 0), 'nothing held: the stock');
	pg_assert_same(-2, pg_stock_hold_less_held(-2, 0), 'nothing held: the stock as it is');
	pg_assert_same(2, pg_stock_hold_less_held('5', 3), 'three held');
	pg_assert_same(0, pg_stock_hold_less_held(2, 3), 'never below 0');
}

// A bundle cart's stock pool less what other orders hold, tracked products only.
function test_stock_holds_bundle_stock_less_held()
{
	$stock = array(
		1 => array('tracked' => true, 'quantity' => 5, 'backorder' => false),
		2 => array('tracked' => false, 'quantity' => 0, 'backorder' => false),
		3 => array('tracked' => true, 'quantity' => 1, 'backorder' => false));

	$less = pg_bundle_stock_less_held($stock, array(1 => 2, 2 => 4, 3 => 3));

	pg_assert_same(3, $less[1]['quantity'], 'five less two held');
	pg_assert_same(0, $less[2]['quantity'], 'an untracked product is left as it is');
	pg_assert_same(0, $less[3]['quantity'], 'never below 0');
	pg_assert_same($stock, pg_bundle_stock_less_held($stock, array()), 'nothing held: the pool as it is');
}

// Both checks count the units free; the no-holds path keeps its statements.
function test_stock_holds_checks_read_units_free()
{
	$ecommerce = stock_holds_test_source('includes/fn/ecommerce.php');
	$start = strpos($ecommerce, 'function check_inventory(');
	$check = substr($ecommerce, $start, strpos($ecommerce, 'function check_reservations(') - $start);

	pg_assert_contains('$held = pg_stock_hold_held_for(array_column($products, \'id\'), $stock_location_id, $cart_order_id);', $check, 'other orders\' holds read once');
	pg_assert_contains('$product[\'inventory_quantity\'] = pg_stock_hold_less_held($product[\'inventory_quantity\'], isset($held[$product[\'id\']]) ? $held[$product[\'id\']] : 0);', $check, 'counted after the location');
	pg_assert_contains('$at_location = pg_stock_quantity_at($product[\'id\'], $stock_location_id, $product[\'inventory_quantity\']);', $check, 'the location read stays');
	pg_assert_contains('pg_bundle_check_inventory($liveform, $cart_order_id, $bundle_ids);', $check, 'a bundle cart goes to its check');
	pg_assert_contains('$stock = pg_cart_line_stock_allowance($order_item[\'quantity\'], $product[\'inventory_quantity\'], $product[\'starting_inventory_quantity\'], $product[\'minimum_quantity\']);', $check, 'each line against the units left');
	pg_assert_contains('remove_order_item($order_item[\'id\']);', $check, 'nothing left: the line goes');
	pg_assert_contains('if ($stock[\'allowed\'] < $order_item[\'quantity\']) {', $check, 'too many: the line is cut');
	pg_assert_contains('$product[\'inventory_quantity\'] = $product[\'inventory_quantity\'] - $order_item[\'quantity\'];', $check, 'lines share the units');
	pg_assert_true(strpos($check, '$at_location = pg_stock_quantity_at(') < strpos($check, 'pg_stock_hold_less_held('), 'holds come off the location\'s stock');

	$bundles = stock_holds_test_source('includes/fn/bundles.php');
	$start = strpos($bundles, 'function pg_bundle_check_inventory(');
	$check = substr($bundles, $start, strpos($bundles, 'function pg_bundle_return_stock(') - $start);

	pg_assert_contains('$stock = pg_bundle_stock_at_location($stock, $at_location);', $check, 'the location read stays');
	pg_assert_contains('$held = pg_stock_hold_held_for(array_keys($stock), $location_id, $order_id);', $check, 'other orders\' holds read once');
	pg_assert_contains('$stock = pg_bundle_stock_less_held($stock, $held);', $check, 'other orders\' holds come off the pool');
	pg_assert_contains('$allowance = pg_bundle_cart_allowance($lines, $stock);', $check, 'one pool for the lines');
	pg_assert_true(strpos($check, 'pg_bundle_stock_at_location(') < strpos($check, 'pg_bundle_stock_less_held(') && strpos($check, 'pg_bundle_stock_less_held(') < strpos($check, 'pg_bundle_cart_allowance('), 'location, then holds, then the allowance');
}

// The part of a source between two markers.
function stock_holds_test_between($source, $from, $to)
{
	$start = strpos($source, $from);
	pg_assert_true($start !== false, 'marker found: ' . $from);
	$end = strpos($source, $to, (int) $start);
	pg_assert_true($end !== false, 'marker found: ' . $to);

	return substr($source, (int) $start, (int) $end - (int) $start);
}

// The submit places the hold once every check passed, right before the
// payment; not enough sends the visitor back with the check's notice.
function test_stock_holds_submit_places_before_payment()
{
	$submit = stock_holds_test_source('submit_order.php');
	$place = strpos($submit, '$stock_hold = pg_stock_hold_place($stock_hold_order_id);');
	$checks_done = strpos($submit, '// if an error or notice exists, then send user back to previous screen');
	$payment = strpos($submit, "switch (\$liveform->get_field_value('payment_method')) {\n            // is credit/debit card payment method was selected");

	pg_assert_true($place !== false, 'the hold is placed');
	pg_assert_true(($checks_done !== false) && ($checks_done < $place), 'after every check');
	pg_assert_true(($payment !== false) && ($place < $payment), 'before the payment is asked for');
	pg_assert_same(1, substr_count($submit, 'pg_stock_hold_place('), 'placed once');

	$refused = stock_holds_test_between($submit, '$stock_hold = pg_stock_hold_place(', "header('Location: ");
	pg_assert_contains("if (\$stock_hold['placed']) {\n            return \$stock_hold;", $refused, 'what is there is held');
	pg_assert_contains("if (!\$stock_hold['placed']) {", $refused, 'not enough is refused');
	pg_assert_contains('check_inventory($liveform);', $refused, 'the check cuts or removes the line');
	pg_assert_contains('$liveform->check_form_notices() == FALSE', $refused, 'a lock not got still gives a notice');

	// A payment's return is not held again: the payment may already be
	// taken, and one that outlived its hold completes as before.
	$guard = stock_holds_test_between($submit, '$stock_hold_order_id = ', '$stock_hold = pg_stock_hold_place(');
	pg_assert_contains("!pg_payment_is_return_mode(\$_GET['mode'] ?? '')", $guard, 'not on a payment\'s return');
}

// A payment's return checks neither the stock nor other orders' holds: the
// payment may already be taken, and a return that outlived its own hold
// completes as it was submitted.
function test_stock_holds_return_checks_no_stock()
{
	$submit = stock_holds_test_source('submit_order.php');
	$checks = stock_holds_test_between($submit, '// Check min and max quantity requirements for products.', 'check_reservations($liveform);');
	pg_assert_same(1, preg_match('/if \(!\$payment_returned\) \{\s*check_inventory\(\$liveform\);\s*$/', $checks), 'the stock is checked on a submit only');
}

// Every way back to the checkout after the hold, a failed or refused payment
// included (in the request or on the 3-D Secure return), releases it.
function test_stock_holds_submit_releases_on_way_back()
{
	$submit = stock_holds_test_source('submit_order.php');
	// From the payment on; the refusal above it is released by the placing.
	$from = strpos($submit, "switch (\$liveform->get_field_value('payment_method')) {\n            // is credit/debit card payment method was selected");
	$to = strpos($submit, '$order_number = pg_order_complete(');
	$part = substr($submit, (int) $from, (int) $to - (int) $from);
	$back = "header('Location: ' . URL_SCHEME . HOSTNAME . PATH . get_page_name(\$page_id));";

	pg_assert_true(substr_count($part, $back) > 10, 'the ways back are found');

	// Three ways back keep the units: another request is paying for the order,
	// it is not known whether the order was paid, or a charge had no answer.
	$kept = array(
		'busy'    => "h(pg_payment_wait_busy_sentence()));\n        " . $back,
		'unclear' => "if (!\$payment_answer['unclear']) {\n                pg_stock_hold_release(\$stock_hold_order_id);\n            }\n\n            " . $back,
	);

	$kept['unanswered'] = "h(\$sentence));\n            " . $back;

	foreach ($kept as $label => $way) {
		pg_assert_same(1, substr_count($part, $way), $label);
	}

	pg_assert_same(substr_count($part, $back) - count($kept), preg_match_all('/pg_stock_hold_release\(\$stock_hold_order_id\);\s*' . preg_quote($back, '/') . '/', $part), 'each other way back releases the hold first');

	$checks = stock_holds_test_between($submit, '// if an error or notice exists, then send user back to previous screen', '$stock_hold_order_id = ');
	pg_assert_contains('pg_stock_hold_release_left((int) ($_SESSION[\'ecommerce\'][\'order_id\'] ?? 0));', $checks, 'a refused submit or return frees an earlier hold');
}

// A payment that was left gives its units back at the cart; one nobody knows
// the result of does not, and a definite answer ends that.
function test_stock_holds_unclear_payment_outlasts_the_cart()
{
	$submit = stock_holds_test_source('submit_order.php');
	$answered = strpos($submit, "pg_stock_hold_unclear(\$payment_order_id, \$payment_answer['unclear']);");
	pg_assert_true(($answered !== false) && ($answered < strpos($submit, "if (!\$payment_answer['success']) {")), 'every answer says whether it is known');

	// A submit placed the units again, without the mark. The first payment's
	// answer is the answer of this submit, so the same line marks them.
	$earlier = strpos($submit, "\$payment_answer = \$payment_earlier['answer'];");
	pg_assert_true(($earlier !== false) && ($earlier < $answered), 'an earlier payment that still gives no answer is marked too');
	pg_assert_same(false, strpos(substr($submit, $earlier, $answered - $earlier), 'pg_stock_hold_release'), 'nothing frees them before');

	$busy = stock_holds_test_between($submit, 'if (!pg_payment_order_lock($payment_order_id)) {', 'exit();');
	pg_assert_contains('pg_stock_hold_unclear($payment_order_id, true);', $busy, 'the other request may be paying');
}

// A second request that came in between keeps the units only while the first
// one may still take the money: refused for good, they go at once.
function test_stock_holds_refused_first_request_frees_them_after_a_second()
{
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 ' . escapeshellarg(__DIR__ . '/helpers/stock_hold_two_requests_run.php') . ' 2>&1', $out);
	$run = json_decode(implode("\n", $out), true);

	pg_assert_same(array('second came in between' => 1, 'first refused' => 0, 'unclear' => 1, 'another cart opened' => 1, 'left' => 0, 'ran out' => 0), $run['steps'] ?? null, implode("\n", $out));
	pg_assert_same(0, $run['other'] ?? null, 'the other cart was only left');

	$failed = stock_holds_test_between(stock_holds_test_source('submit_order.php'), "if (!\$payment_answer['success']) {", 'exit();');
	pg_assert_contains('pg_stock_hold_release($stock_hold_order_id);', $failed, 'a refusal frees them whatever the visit noted');
}

// The same rule at every other way back to the cart: the storefront API and
// the saved cart, in this visit or another one. The service says that the
// payment was refused: the units are free. A payment merely left holds
// nothing for the visit that started it.
function test_stock_holds_unclear_payment_outlasts_every_way_back()
{
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 ' . escapeshellarg(__DIR__ . '/helpers/stock_hold_ways_back_run.php') . ' 2>&1', $out);
	$run = json_decode(implode("\n", $out), true);
	$closed = '409 cart_being_paid';

	foreach (array(
		'api'           => array('unclear' => array($closed, 2), 'then refused' => array('drawn', 0), 'nobody to ask' => array('drawn', 2), 'left' => array($closed, 2)),
		'another visit' => array('unclear' => array('closed', 2), 'then refused' => array('opened', 0), 'nobody to ask' => array('opened', 2), 'left' => array('closed', 2)),
		'own payment'   => array('unclear' => array('opened', 2), 'then refused' => array('opened', 0), 'nobody to ask' => array('opened', 2), 'left' => array('opened', 0)),
	) as $way => $expected) {
		// Placing lifts the mark; the try that ends without an answer sets it.
		$expected += array(
			'submitted again' => array(2, 0, 0, 'unclear'), 'still unclear' => $expected['unclear'],
			'charged again'   => array(2, 0, 1, 'unclear'), 'charge unclear' => $expected['nobody to ask'],
			'another order'   => 5,
		);

		foreach ($expected as $step => $value) {
			pg_assert_same($value, $run[$way][$step] ?? null, $way . ', ' . $step . ': ' . implode("\n", $out));
		}
	}
}

// Completion deletes the order's holds once every line has taken its stock
// (a bundle's components through pg_bundle_take_stock() inside the line).
function test_stock_holds_completion_releases_with_take()
{
	$completion = stock_holds_test_source('includes/fn/order_completion.php');
	$lines = stock_holds_test_between($completion, 'function pg_order_complete_lines(', 'function pg_order_receipt_bcc');
	$take = strpos($lines, 'pg_order_complete_line_stock($product,');
	$release = strpos($lines, 'pg_stock_hold_release($order_id);');

	pg_assert_true(($take !== false) && ($release !== false) && ($take < $release), 'released after the takes');
	pg_assert_true($release < strpos($lines, 'pg_stock_oversold_warn('), 'in the same pass, before the warning');

	$bundles = stock_holds_test_source('includes/fn/bundles.php');
	pg_assert_same(1, substr_count($bundles . $completion, 'pg_bundle_take_stock($line'), 'a bundle takes only inside the line stage');
}

// The visitor's return to the cart frees the order's holds.
function test_stock_holds_cart_return_releases()
{
	foreach (array('get_shopping_cart.php', 'get_express_order.php') as $path) {
		pg_assert_contains('pg_stock_hold_release_left((int) ($_SESSION[\'ecommerce\'][\'order_id\'] ?? 0));', stock_holds_test_source($path), $path . ' releases');
	}
}

// The designer's cart and express order widgets free the hold on render as
// the classic pages do, but only on a real visit: the designer's Preview
// reads the operator's own cart and writes nothing.
function test_stock_holds_widget_cart_return_releases()
{
	$source = stock_holds_test_source('includes/fn/widgets_cart.php');
	$cart = stock_holds_test_between($source, 'function _render_system_widget_shopping_cart(', 'check_inventory($_pg_cart_form_lf)');
	$express = stock_holds_test_between($source, 'function _render_system_widget_express_order(', 'check_inventory($_eo_lf)');

	pg_assert_contains('if ($_pg_cart_write) pg_stock_hold_release_left((int) ($_SESSION[\'ecommerce\'][\'order_id\'] ?? 0));', $cart, 'the cart widget releases');
	pg_assert_contains('if ($_eo_write) pg_stock_hold_release_left((int) ($_SESSION[\'ecommerce\'][\'order_id\'] ?? 0));', $express, 'the express order widget releases');
	pg_assert_true(strpos($express, 'pg_stock_hold_release_left(') > strpos($express, 'exit();'), 'a payment return is forwarded before any release');
}

// A line's notice names the holds only when other checkouts hold units of a
// product the line needs and there was stock for them to take.
function test_stock_holds_line_held()
{
	$stock = array(4 => 3, 5 => 0, 6 => 2);
	$held = array(4 => 3, 5 => 2);

	pg_assert_true(pg_stock_hold_line_held(array(4), $stock, $held), 'the last units held');
	pg_assert_true(pg_stock_hold_line_held(array('6', '4'), $stock, $held), 'a bundle: one component held is enough');
	pg_assert_true(!pg_stock_hold_line_held(array(5), $stock, $held), 'no stock: the holds took nothing');
	pg_assert_true(!pg_stock_hold_line_held(array(6), $stock, $held), 'nothing held');
	pg_assert_true(!pg_stock_hold_line_held(array(7), $stock, $held), 'an unknown product');
	pg_assert_true(!pg_stock_hold_line_held(array(4), $stock, array()), 'no holds: the notice as before');
}

// Edit Product's line: shown while units are held, and says so when they
// reach the stock.
function test_stock_holds_screen_line()
{
	pg_assert_same(array('show' => false, 'none_free' => false), pg_stock_hold_screen_line(0, 5), 'nothing held: no line');
	pg_assert_same(array('show' => true, 'none_free' => false), pg_stock_hold_screen_line(2, 5), 'some held');
	pg_assert_same(array('show' => true, 'none_free' => true), pg_stock_hold_screen_line(5, 5), 'every unit held');
	pg_assert_same(array('show' => true, 'none_free' => true), pg_stock_hold_screen_line('3', '0'), 'stock gone meanwhile');
	pg_assert_same(array('show' => false, 'none_free' => false), pg_stock_hold_screen_line(-1, 5), 'below 0 counts as nothing');
}

// Both checks add the holds' words to their notices, and Edit Product's
// stock box draws the line.
function test_stock_holds_notice_callers()
{
	$ecommerce = stock_holds_test_source('includes/fn/ecommerce.php');
	$check = stock_holds_test_between($ecommerce, 'function check_inventory(', 'function check_reservations(');
	pg_assert_contains('$product[\'stock_before_holds\'] = $product[\'inventory_quantity\'];', $check, 'the stock before the holds is kept');
	pg_assert_same(3, substr_count($check, '. $held_words);'), 'every notice of a line gets the words');

	$bundles = stock_holds_test_source('includes/fn/bundles.php');
	$check = stock_holds_test_between($bundles, 'function pg_bundle_check_inventory(', 'function pg_bundle_return_stock(');
	pg_assert_contains('$held = pg_stock_hold_held_for(array_keys($stock), $location_id, $order_id);', $check, 'the holds read once');
	pg_assert_same(3, substr_count($check, '. $held_words);'), 'every notice of a line gets the words');

	$builder = stock_holds_test_source('product_builder.php');
	$render = stock_holds_test_between($builder, 'function pg_pb_render_stock_quantity(', 'function pg_pb_bin_location_ids(');
	pg_assert_same(2, substr_count($render, "' . \$held_line . '"), 'both layouts draw the line');
	pg_assert_contains('pg_stock_hold_units_held((int) $product_id)', $builder, 'the live holds of every order and location');
}

// A bundle whose Backorder is off (its cached backorder false) cannot be sold
// beyond its components' stock, so it holds every tracked component, even
// one that takes back orders on its own (as pg_bundle_cart_allowance()
// limits it); a bundle that takes back orders holds none of those.
function test_stock_holds_order_needs_bundle_without_backorder()
{
	$components = array(
		array('product_id' => 4, 'quantity' => 2),
		array('product_id' => 3, 'quantity' => 1),
		array('product_id' => 1, 'quantity' => 1),
	);

	$off = array(array('product_id' => 50, 'quantity' => 3, 'backorder' => false, 'components' => $components));
	pg_assert_same(array(1 => 3, 4 => 6), pg_stock_hold_order_needs($off, stock_holds_test_stock()), 'the back-order component is held; the untracked one is not');

	$on = array(array('product_id' => 50, 'quantity' => 3, 'backorder' => true, 'components' => $components));
	pg_assert_same(array(1 => 3), pg_stock_hold_order_needs($on, stock_holds_test_stock()), 'a bundle that takes back orders');

	$alone = array(array('product_id' => 4, 'quantity' => 2), array('product_id' => 50, 'quantity' => 1, 'backorder' => false, 'components' => $components));
	pg_assert_same(array(1 => 1, 4 => 2), pg_stock_hold_order_needs($alone, stock_holds_test_stock()), 'the component bought alone still takes back orders and is not held');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/stock_holds.php');
	pg_assert_contains("\$line['backorder'] = ((string) \$row['backorder'] === '1');", $source, 'the cart read passes the bundle\'s cached backorder');
}

// A line's take frees what it took from the order's holds at once: the units
// left the stock, so a hold kept for them until the end of completion (the
// forms, e-mails and campaigns of every line) counted them a second time and
// refused other shoppers units that were really free.
function test_stock_holds_after_take()
{
	$held = array(4 => 3, 9 => 1);

	$answer = pg_stock_hold_after_take($held, array(4 => 2));
	pg_assert_same(array(4 => 1, 9 => 1), $answer['held'], 'two of three taken');
	pg_assert_same(array(4 => 2), $answer['lower'], 'the row is lowered by the take');
	pg_assert_same(array(), $answer['delete'], 'nothing gone yet');

	$answer = pg_stock_hold_after_take($answer['held'], array(4 => 1, 9 => 5, 7 => 2));
	pg_assert_same(array(), $answer['held'], 'the rest taken, more than held counts as all');
	pg_assert_same(array(4, 9), $answer['delete'], 'rows taken in full go');
	pg_assert_same(array(), $answer['lower'], 'a product not held is left alone');

	$answer = pg_stock_hold_after_take(array(), array(4 => 2));
	pg_assert_same(array('held' => array(), 'delete' => array(), 'lower' => array()), $answer, 'no holds: nothing to do');

	$answer = pg_stock_hold_after_take(array(4 => 2), array(4 => 0));
	pg_assert_same(array(4 => 2), $answer['held'], 'nothing taken leaves the hold');
}

// Completion frees each line's units from the order's holds right after the
// line's stock stage, before its forms, e-mails and campaigns run.
function test_stock_holds_completion_frees_each_take()
{
	$completion = stock_holds_test_source('includes/fn/order_completion.php');
	$lines = stock_holds_test_between($completion, 'function pg_order_complete_lines(', 'function pg_order_receipt_bcc');
	$take = strpos($lines, 'pg_order_complete_line_stock($product,');
	$freed = strpos($lines, 'pg_stock_hold_taken($order_id, $stock_held, $product);');

	pg_assert_contains('$stock_held = pg_stock_hold_order_held($order_id);', $lines, 'the order\'s holds read once');
	pg_assert_true(($take !== false) && ($freed !== false) && ($take < $freed), 'freed after the take');
	pg_assert_true($freed < strpos($lines, 'pg_order_complete_line_gift_cards('), 'before the line\'s e-mails');
}
