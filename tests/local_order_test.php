<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the local order completion shared by the counter screen and the
 * external API (includes/fn/local_order.php): the line refusals, the way of
 * paying, the checks a completion and a dry run make before any write, and
 * source pins that the screen hands its session cart to the shared function.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/pinegrap/includes/fn/local_order.php');

function local_order_test_line($id, $product_id, $quantity, $extra = array())
{
	return array_merge(array(
		'id' => $id,
		'product_id' => $product_id,
		'quantity' => $quantity,
		'enabled' => 1,
		'inventory' => 0,
		'inventory_quantity' => 0,
		'rate' => 20.0,
		'net' => 1000 * $quantity,
		'tax' => 200 * $quantity,
		'amount' => 1000 * $quantity,
		'include_tax' => 0,
		'gross' => 1200 * $quantity,
	), $extra);
}

function test_local_order_line_errors_none()
{
	$lines = array(
		local_order_test_line(1, 10, 3),
		local_order_test_line(2, 11, 2, array('inventory' => 1, 'inventory_quantity' => 2)),
	);

	pg_assert_same(array(), pg_local_order_line_errors($lines), 'untracked and within the stock');
}

function test_local_order_line_errors_switched_off()
{
	$errors = pg_local_order_line_errors(array(local_order_test_line(5, 10, 1, array('enabled' => 0))));

	pg_assert_same(array(5), array_keys($errors), 'the line is named');
	pg_assert_contains('switched off', $errors[5]);
}

// One product on two lines counts its units together: 2 + 3 of a stock of 4
// names both lines; a switched-off line is not counted against the stock.
function test_local_order_line_errors_units_counted_together()
{
	$stock = array('inventory' => 1, 'inventory_quantity' => 4);
	$errors = pg_local_order_line_errors(array(
		local_order_test_line(1, 10, 2, $stock),
		local_order_test_line(2, 10, 3, $stock),
		local_order_test_line(3, 11, 1),
	));

	pg_assert_same(array(1, 2), array_keys($errors), 'both lines of the product');
	pg_assert_contains('4', $errors[1], 'the stock is named');

	$sold_out = pg_local_order_line_errors(array(local_order_test_line(7, 12, 1, array('inventory' => 1, 'inventory_quantity' => 0))));
	pg_assert_contains('out of stock', $sold_out[7]);
}

// A bundle line takes its components' units: a component on a line of its
// own and inside a bundle is counted once against its stock, so the till
// cannot sell more of it than the shelf holds. Product 10 (stock 3, no back
// orders) is 2 per bundle 50; bundle 50 caches a stock of 1.
function test_local_order_line_errors_bundle_shares_component_stock()
{
	$contents = array(50 => array(
		array('product_id' => 10, 'quantity' => 2, 'name' => 'A-1', 'short_description' => 'Cup', 'inventory' => 1, 'inventory_quantity' => 3, 'backorder' => 0),
		array('product_id' => 11, 'quantity' => 1, 'name' => 'B-1', 'short_description' => 'Saucer', 'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 0),
	));
	$bundle = array('inventory' => 1, 'inventory_quantity' => 1, 'backorder' => 0);
	$cup = array('inventory' => 1, 'inventory_quantity' => 3, 'backorder' => 0);

	pg_assert_same(array(), pg_local_order_line_errors(array(
		local_order_test_line(1, 50, 1, $bundle),
		local_order_test_line(2, 10, 1, $cup),
	), $contents), 'one bundle (2 cups) and one cup alone fit a stock of 3');

	$errors = pg_local_order_line_errors(array(
		local_order_test_line(1, 50, 1, $bundle),
		local_order_test_line(2, 10, 2, $cup),
	), $contents);
	pg_assert_same(array(1, 2), array_keys($errors), 'both lines of the cup are named');
	pg_assert_contains('Cup', $errors[1], 'the bundle line names the component it lacks');

	// The bundle alone past its components' stock is refused too.
	$alone = pg_local_order_line_errors(array(local_order_test_line(1, 50, 2, $bundle)), $contents);
	pg_assert_same(array(1), array_keys($alone), 'two bundles need 4 cups');

	// A bundle that takes back orders (its cache: the choice and every tracked
	// component taking them) is not limited; the cup's own line still is.
	$contents_bo = $contents;
	$contents_bo[50][0]['backorder'] = 1;
	$backorder = pg_local_order_line_errors(array(
		local_order_test_line(1, 50, 2, array('backorder' => 1) + $bundle),
		local_order_test_line(2, 10, 1, $cup),
	), $contents_bo);
	pg_assert_same(array(2), array_keys($backorder), 'only the line without back orders');

	// A bundle with no contents cannot be sold.
	$empty = pg_local_order_line_errors(array(local_order_test_line(1, 50, 1, $bundle)), array(50 => array()));
	pg_assert_same(array(1), array_keys($empty), 'an empty bundle');
}

function test_local_order_pay_method()
{
	foreach (array('cash', 'card', 'transfer', 'cheque', 'other', 'later', 'split') as $method) {
		pg_assert_same($method, pg_local_order_pay_method($method), $method);
	}

	foreach (array('', 'CASH', 'bitcoin', null, array('cash'), 1) as $raw) {
		pg_assert_same('later', pg_local_order_pay_method($raw), var_export($raw, true));
	}
}

function test_local_order_check_empty()
{
	$user = array('id' => 1, 'role' => 0);

	foreach (array(0, 9) as $order_id) {
		$res = pg_local_order_check($user, $order_id, array(), array('pay_method' => 'card'));
		pg_assert_false($res['ok'], 'refused');
		pg_assert_same('warning', $res['level']);
	}

	// Lines checked before they are written (the API) need no order yet.
	pg_assert_true(pg_local_order_check($user, 0, array(local_order_test_line(1, 10, 1)), array('pay_method' => 'card'))['ok'], 'unwritten lines');
}

function test_local_order_check_line_errors()
{
	$res = pg_local_order_check(array('id' => 1, 'role' => 0), 9, array(local_order_test_line(4, 10, 1, array('enabled' => 0))), array('pay_method' => 'card'));

	pg_assert_false($res['ok'], 'refused');
	pg_assert_same(array(4), array_keys($res['line_errors']), 'per line');
	// A product switched off (or deleted) is named as such, not as stock
	// the shelf lacks.
	pg_assert_same('This product has been switched off; remove it from the cart.', $res['message'], 'the reason of the line');

	$both = pg_local_order_check(array('id' => 1, 'role' => 0), 9, array(local_order_test_line(4, 10, 1, array('enabled' => 0)), local_order_test_line(5, 11, 2, array('inventory' => 1, 'inventory_quantity' => 1))), array('pay_method' => 'card'));
	pg_assert_same(array(4, 5), array_keys($both['line_errors']), 'both lines');
	pg_assert_same('Some lines no longer fit the stock. Correct them and complete the sale again.', $both['message'], 'stock named with a stock line');
}

function test_local_order_check_passes()
{
	$lines = array(local_order_test_line(1, 10, 2), local_order_test_line(2, 11, 1));

	foreach (array('card', 'later', 'cash', '') as $method) {
		$res = pg_local_order_check(array('id' => 1, 'role' => 0), 9, $lines, array('pay_method' => $method, 'received' => 0));
		pg_assert_true($res['ok'], $method);
		pg_assert_same(null, $res['split'], $method . ': no split');
	}

	// Cash covering the total, or more (change due), passes.
	$res = pg_local_order_check(array('id' => 1, 'role' => 0), 9, $lines, array('pay_method' => 'cash', 'received' => 5000));
	pg_assert_true($res['ok'], 'change due');
}

// A split payment is recorded in the ERP's tills: refused before any write
// while the ERP is off.
function test_local_order_check_split_needs_the_erp()
{
	if (local_sale_erp_on()) {
		return;
	}

	$res = pg_local_order_check(array('id' => 1, 'role' => 0), 9, array(local_order_test_line(1, 10, 1)), array('pay_method' => 'split', 'pay_parts' => '[]'));

	pg_assert_false($res['ok'], 'refused');
	pg_assert_contains('ERP cash right', $res['message']);
}

function test_local_order_screen_hands_over_its_cart()
{
	$sale = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/local_sale.php');
	$order = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/local_order.php');

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');", $sale, 'the screen loads the module');
	pg_assert_contains('pg_local_order_complete($user, local_sale_order_id(), local_sale_customer(), $input)', $sale, 'the session cart and customer are handed over');
	pg_assert_contains("if (\$res['code'] === 'completed') {", $sale, 'a cart completed meanwhile is let go');
	pg_assert_contains("\$_SESSION['ecommerce']['local_sale_payment'] = array(", $sale, 'the till and the way of paying are remembered');
	pg_assert_same(0, substr_count($order, '$_SESSION'), 'the shared completion reads no session');

	// The claim comes before every write and the check before the claim.
	$check = strpos($order, '$checked = pg_local_order_check(');
	$claim = strpos($order, "UPDATE orders SET status = 'complete', type = 'local'");
	$number = strpos($order, '$order_number = local_sale_next_order_number();');
	pg_assert_true(($check !== false) && ($claim !== false) && ($check < $claim), 'checked, then claimed');
	pg_assert_true(($number !== false) && ($claim < $number), 'claimed, then numbered');
	pg_assert_contains("pg_announce('order.created', array('id' => \$order_id, 'order_number' => (string) \$order_number, 'notes' => '',", $order, 'order.created');
}

// A gift card line (one a cart held before the counter refused them) is
// refused by the completion and the API with the reason, not as a stock
// shortfall; switched off, it says so first.
function test_local_order_gift_card_line_is_refused()
{
	$reason = local_sale_product_refusal(array('gift_card' => 1));
	$errors = pg_local_order_line_errors(array(
		local_order_test_line(1, 10, 1),
		local_order_test_line(2, 40, 1, array('gift_card' => '1')),
		local_order_test_line(3, 41, 1, array('gift_card' => '1', 'enabled' => 0)),
	));

	pg_assert_same(array(2, 3), array_keys($errors), 'the gift card lines are named');
	pg_assert_same($reason, $errors[2], 'with the reason');
	pg_assert_contains('switched off', $errors[3], 'switched off first');

	$res = pg_local_order_check(array('id' => 1, 'role' => 0), 9, array(local_order_test_line(1, 10, 1), local_order_test_line(2, 40, 1, array('gift_card' => '1'))), array('pay_method' => 'card'));
	pg_assert_false($res['ok'], 'refused');
	pg_assert_same($reason, $res['message'], 'the reason on top');
	pg_assert_same(array(2), array_keys($res['line_errors']), 'on its line');

	$stock = pg_local_order_check(array('id' => 1, 'role' => 0), 9, array(local_order_test_line(1, 10, 2, array('inventory' => 1, 'inventory_quantity' => 1))), array('pay_method' => 'card'));
	pg_assert_contains('no longer fit the stock', $stock['message'], 'a stock shortfall keeps its words');

	$api = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/api/resources/orders_create.php');
	$refuse = strpos($api, '$refusal = local_sale_product_refusal($product);');
	pg_assert_contains('inventory, inventory_quantity, backorder, taxable, tax_rate, gift_card', $api, 'the API reads the column');
	pg_assert_true(($refuse !== false) && ($refuse < strpos($api, '$rows[] = array_merge(')), 'the API refuses before a line is kept');
}

// The counter runs the site checkout's line stages and their follow-up for
// the buyer, not the operator its user_id names: a membership, folder
// access, reward points and contact groups were skipped.
function test_local_order_runs_the_site_line_stages()
{
	$order = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/local_order.php');
	$from = strpos($order, '// 5. What each line does');
	$block = ($from === false) ? '' : substr($order, $from, (int) strpos($order, '// 6. Tell whoever', $from) - $from);

	pg_assert_true($block !== '', 'the step is found');
	pg_assert_contains("\$buyer_id = pg_order_rights_user_id(array('type' => 'local', 'contact_id' => \$contact_id));", $block, 'the buyer\'s account');
	pg_assert_contains('$collected = pg_order_complete_lines($order_id, $site_lines,', $block, 'the line stages');
	pg_assert_contains("'user_id' => (\$buyer_id > 0) ? \$buyer_id : '',", $block, 'for the buyer');
	pg_assert_contains("'contact_id' => \$contact_id,", $block, 'and the buyer\'s contact');
	pg_assert_contains('pg_order_complete_private_access($buyer_id);', $block, 'the store\'s private folder');
	pg_assert_contains("pg_order_complete_rewards((\$buyer_id > 0) ? \$buyer_id : '', \$contact_id, \$collected['reward_points'], \$order_number, \$buyer_email)", $block, 'the reward points');
	pg_assert_contains('pg_order_complete_contact_groups($contact_id, $contact_groups);', $block, 'the contact groups');
	pg_assert_contains("pg_order_rights_given_record(array('id' => \$order_id, 'type' => 'local', 'order_number' => \$order_number), \$buyer_id);", $block, 'whom it gave them to');

	// The order is numbered and its customer written before the stages run.
	$customer = strpos($order, "contact_id = '\" . (int) \$contact_id . \"',");
	pg_assert_true(($customer !== false) && ($from !== false) && ($customer < $from), 'the customer first');
}

// A counter sale's rights belong to its buyer; a site order's to its user.
function test_local_order_rights_user()
{
	pg_assert_same(5, pg_order_rights_user_id(array('id' => 1, 'type' => '', 'contact_id' => 9, 'user_id' => '5')), 'a site order: its user');
	pg_assert_same(0, pg_order_rights_user_id(array('id' => 1, 'type' => 'local', 'contact_id' => 0, 'user_id' => '5')), 'a walk-in counter sale: nobody, not the operator');
	pg_assert_same(0, pg_order_rights_user_id(array('id' => 1, 'type' => null, 'contact_id' => 0, 'user_id' => '')), 'a guest order');

	$completion = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$points = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points.php');

	pg_assert_contains("pg_order_rights_contact_account_sql(\"'\" . \$contact_id . \"'\")", $completion, 'the contact\'s account');

	// What a cancellation, a restore and a refunded return take back follows
	// the same account.
	pg_assert_contains('pg_order_folder_access_take_back(pg_order_folder_access_lines($order[\'id\']), pg_order_rights_user_id($order), $order[\'id\']);', $completion, 'cancelled access');
	pg_assert_same(3, substr_count($completion, 'pg_order_rights_user_id($order)'), 'cancelled, restored and refunded access');
	pg_assert_contains(' . pg_order_given_orders_sql($user_id) . ', $completion, 'another order holding the access');
	pg_assert_contains('? pg_credit_points_account($order) : 0;', $points, 'cancelled points: the account of the sale');
	pg_assert_contains('$user_id = is_array($order) ? pg_credit_points_account($order) : 0;', $points, 'refunded points too');
	pg_assert_same(0, substr_count($points, "pg_credit_points_take_back(\$order['user_id']"), 'never the order\'s user_id');
}

// The order screen offers a refund as store credit by the buyer's account,
// never by the operator's who rang the sale up.
function test_local_order_screen_offers_credit_to_the_buyer()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_contains("\$order_customer_id = pg_order_rights_user_id(array('id' => (int) \$id) + \$row);", $screen, 'the account the order belongs to');
	pg_assert_same(2, substr_count($screen, 'pg_credit_refund_possible($order_customer_id)'), 'the refund card and the cancel window ask with it');
	pg_assert_same(0, preg_match('/pg_credit_refund_possible\(\$row/', $screen), 'never the order\'s user_id');
}

// The tax rate (or a price) changes while the cart is open at the till: the
// total the operator read out is not the one the sale would be written at.
function test_local_order_check_refuses_a_total_that_moved()
{
	$user = array('id' => 1, 'role' => 0);
	$lines = array(local_order_test_line(1, 10, 3));

	$moved = pg_local_order_check($user, 9, $lines, array('pay_method' => 'cash', 'received' => 0, 'shown_total' => '3540'));
	pg_assert_false($moved['ok'], '35.40 was shown, 36.00 would be charged');
	pg_assert_same('total', $moved['code']);
	pg_assert_contains('36', $moved['message'], 'the total now is named');

	pg_assert_true(pg_local_order_check($user, 9, $lines, array('pay_method' => 'cash', 'shown_total' => '3600'))['ok'], 'the total shown');

	// POST /orders and the form without the script show no total.
	pg_assert_true(pg_local_order_check($user, 9, $lines, array('pay_method' => 'cash'))['ok'], 'not given');
	pg_assert_true(pg_local_order_check($user, 9, $lines, array('pay_method' => 'cash', 'shown_total' => ''))['ok'], 'given empty');

	$root = dirname(__DIR__) . '/pinegrap/';
	pg_assert_contains("'shown_total' => (string) (\$_POST['shown_total'] ?? '')", (string) file_get_contents($root . 'add_order.php'), 'the screen hands it over');
	// Read as the request leaves: a scan still on its way moves the total first.
	pg_assert_contains("body.append('shown_total', state.total);", (string) file_get_contents($root . 'assets/js/add_order.js'), 'the script sends it');
}

// Two sales completed at once each found the last units free and both stood:
// twelve calls for the last three units made six sales. The stock is read,
// checked and taken under one lock.
function test_local_order_complete_holds_the_stock_lock()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/local_order.php');
	$code = substr($source, strpos($source, 'function pg_local_order_complete('));

	$taken = strpos($code, 'SELECT GET_LOCK(');
	$read = strpos($code, '$lines = local_sale_lines(');
	$stock = strpos($code, "'stock_source' => 'local_sale'");
	$released = strrpos($code, 'SELECT RELEASE_LOCK(');

	pg_assert_true(($taken !== false) && ($taken < $read), 'taken before the stock is read');
	pg_assert_true(($stock !== false) && ($stock < $released), 'given back after the lines took theirs');
	pg_assert_same(6, substr_count($code, 'SELECT RELEASE_LOCK('), 'given back on every way out before that');
}

function test_local_order_stock_lock_held()
{
	pg_assert_true(pg_local_order_stock_lock_held('1'), 'the lock');
	pg_assert_false(pg_local_order_stock_lock_held('0'), 'the wait ran out');
	pg_assert_true(pg_local_order_stock_lock_held(null), 'a server that hands no lock out does not stop the till');
}
