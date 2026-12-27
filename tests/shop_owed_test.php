<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a shop that is switched off still owes: each part stays
 * open while it holds something and is closed as before without
 * (pg_shop_part_open()), and every door of such a part asks that one
 * question after the person's rights.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_owed.php');

function shop_owed_test_run($rows, $shop_on = false, $missing = array(), $erp_on = false)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/shop_owed_run.php') . ' '
		. escapeshellarg(json_encode(array('shop_on' => $shop_on, 'rows' => (object) $rows, 'missing' => $missing, 'erp_on' => $erp_on))) . ' 2>&1', $lines);
	$said = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($said), implode("\n", $lines));

	return (array) $said;
}

function shop_owed_test_open($said)
{
	return array_keys(array_filter($said['open']));
}

function test_shop_owed_nothing_held_stays_closed()
{
	// Baskets alone, a gift card nobody owns: a shop that never sold.
	$said = shop_owed_test_run(array('orders' => array('incomplete'), 'gift_cards' => array(0)));

	pg_assert_same(array(), shop_owed_test_open($said));
	pg_assert_same(array('orders', 'returns', 'subscriptions', 'parcels', 'credit', 'products'), $said['refused']);
	pg_assert_same(null, $said['menu'], 'no menu row');
	pg_assert_same(5, $said['asked'], 'each part is asked once, a part nobody knows not at all');

	foreach ($said['scopes'] as $scope => $held) {
		pg_assert_same(array(false, false, false), $held, $scope);
	}

	foreach ($said['queries'] as $sql) {
		pg_assert_contains(' LIMIT 1', $sql, 'one row');
		pg_assert_false(stripos($sql, 'COUNT(') !== false, 'never a count');
	}
}

function test_shop_owed_each_part_opens_by_what_it_holds()
{
	foreach (array(
		'orders'        => array('orders' => array('incomplete', 'complete')),
		'returns'       => array('order_returns' => array('closed')),
		'subscriptions' => array('subscriptions' => array('paused')),
		'parcels'       => array('shipping_tracking_numbers' => array('1Z')),
		'credit'        => array('gift_cards' => array(0, 12)),
	) as $part => $rows) {
		$said = shop_owed_test_run($rows);
		pg_assert_same(array($part), shop_owed_test_open($said), $part . ' alone');
		pg_assert_false(in_array($part, $said['refused'], true), $part . ' is not refused');
	}

	pg_assert_same(array('returns'), shop_owed_test_open(shop_owed_test_run(array('order_withdrawals' => array('received')))), 'a buyer\'s online withdrawal opens the returns');

	foreach (array('exported', 'cancelled') as $status) {
		pg_assert_same(array('orders'), shop_owed_test_open(shop_owed_test_run(array('orders' => array($status)))), $status);
	}
}

function test_shop_owed_asks_nothing_while_the_shop_is_on()
{
	$said = shop_owed_test_run(array(), true);

	pg_assert_same(6, count(shop_owed_test_open($said)), 'every part is open');
	pg_assert_same(0, $said['asked'], 'without a query');
	pg_assert_same(false, $said['shut']['orders.create'], 'orders are created');
}

// Create Order and Add Local Order: open while the shop or the ERP is on.
// POST /orders follows the shop alone.
function test_shop_owed_counter_by_the_two_switches()
{
	foreach (array(array(true, true, true), array(true, false, true), array(false, true, true), array(false, false, false)) as $case) {
		list($shop_on, $erp_on, $open) = $case;
		$said = shop_owed_test_run(array('orders' => array('complete')), $shop_on, array(), $erp_on);
		$name = 'shop ' . ($shop_on ? 'on' : 'off') . ', ERP ' . ($erp_on ? 'on' : 'off');

		pg_assert_same($open, $said['counter'], $name);
		pg_assert_same(0, $said['counter_asked'], $name . ': no query');
		pg_assert_same(!$shop_on, $said['shut']['orders.create'], $name . ': POST /orders');
	}

	pg_assert_contains("if (!pg_shop_part_open('counter') && (\$request !== 'search_products')) {", pg_test_read_source(PG_FUNCTIONS_DIR . '/add_order.php'));

	foreach (array('erp_dashboard', 'view_orders') as $screen) {
		pg_assert_contains("pg_shop_part_open('counter')", pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen . '.php'), $screen);
	}
}

function test_shop_owed_before_the_tables_are_there()
{
	$said = shop_owed_test_run(array(), false, array('order_returns', 'subscriptions', 'shipping_tracking_numbers', 'gift_cards'));

	pg_assert_same(array(), shop_owed_test_open($said));
	pg_assert_same(1, $said['asked'], 'the orders alone');
}

function test_shop_owed_menu_leads_to_what_is_open()
{
	$menu = shop_owed_test_run(array('orders' => array('complete'), 'order_returns' => array('requested')))['menu'];

	pg_assert_same('view_orders.php', $menu['href']);
	pg_assert_same(2, $menu['badge'], 'the orders to ship');

	foreach (array('view_orders.php', 'view_returns.php', 'view_pick_waves.php', 'pack.php') as $screen) {
		pg_assert_contains($screen, $menu['data-bs-content']);
	}

	foreach (array('view_subscriptions.php', 'add_order.php', 'view_cart_quotes.php', 'status=incomplete') as $screen) {
		pg_assert_false(strpos($menu['data-bs-content'], $screen) !== false, $screen . ' is not offered');
	}

	$output = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_contains("if ((ECOMMERCE !== true) && USER_MANAGE_ECOMMERCE) {", $output, 'to whoever may open them');
}

// The API: an order the shop has is read and worked on, none is created, and
// a person without the store right holds none of it.
function test_shop_owed_api_scopes()
{
	$said = shop_owed_test_run(array('orders' => array('complete')));

	pg_assert_same(array(true, true, false), $said['scopes']['orders:read']);
	pg_assert_same(array(true, true, false), $said['scopes']['orders:write']);
	pg_assert_same(array(false, false, false), $said['scopes']['products:read']);
	pg_assert_same(array(false, false, false), $said['scopes']['storefront:cart']);
	pg_assert_same(array(false, false, false), $said['scopes']['customers:addresses']);
	pg_assert_same(array('orders.create' => true, 'orders.ship' => false, 'orders.refund.record' => false, 'returns.update' => false, 'cart_quotes.create' => true), $said['shut']);
	pg_assert_same(false, $said['read_shut']);

	$said = shop_owed_test_run(array('subscriptions' => array('active')));
	pg_assert_same(array(true, true, false), $said['scopes']['customers:addresses']);
	pg_assert_same(array(false, false, false), $said['scopes']['orders:write']);
}

// Every write under orders:write is either named as one that serves an order
// the shop has, or one of those that sell.
function test_shop_owed_api_writes_are_all_known()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	$sells = array();
	$ids = array();

	foreach (api_schema() as $route) {
		if ($route['scope'] === 'orders:write') {
			$ids[] = $route['id'];

			if (!pg_shop_owed_writes($route['id'])) {
				$sells[] = $route['id'];
			}
		}
	}

	sort($sells);
	pg_assert_same(array('cart_quotes.cancel', 'cart_quotes.create', 'cart_quotes.link', 'orders.create', 'returns.exchange_order'), $sells);
	pg_assert_true(count($ids) === 20, 'a new route is sorted here: ' . implode(', ', $ids));

	foreach (array('/includes/api/bootstrap.php', '/includes/mcp/tools.php') as $file) {
		pg_assert_contains('api_require_route($route);', pg_test_read_source(PG_FUNCTIONS_DIR . $file), $file);
	}

	pg_assert_contains('api_route_shop_shut($route)', pg_test_function_source('pg_mcp_routes_for'), 'no tool either');
}

// The rights are asked first; no door asks the switch itself.
function test_shop_owed_doors_ask_the_one_question()
{
	foreach (array('view_subscriptions' => 'subscriptions', 'view_returns' => 'returns', 'view_return' => 'returns', 'add_return' => 'orders') as $screen => $part) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen . '.php');
		pg_assert_contains("validate_ecommerce_access(\$user);\n\npg_shop_part_refuse('" . $part . "');", $source, $screen);
		pg_assert_false(strpos($source, "defined('ECOMMERCE')") !== false, $screen . ' does not ask the switch');
	}

	pg_assert_same(2, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/order_return.php'), "pg_shop_part_refuse('orders');"), 'the label and the request');
	pg_assert_contains("pg_shop_part_refuse('orders');", pg_test_read_source(PG_FUNCTIONS_DIR . '/order_invoice_print.php'));
	pg_assert_contains("if (pg_shop_part_open('returns')) {\n    \$result = pg_return_remind_refunds();", pg_test_read_source(PG_FUNCTIONS_DIR . '/return_reminder_job.php'));
	pg_assert_contains("if (pg_shop_part_open('parcels')) {", pg_test_read_source(PG_FUNCTIONS_DIR . '/shipment_tracking_job.php'));

	$webhook = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/carrier_webhook.php');
	pg_assert_contains("|| (\$stored === '') || !pg_shop_part_open('parcels')) {\n        pg_carrier_webhook_answer(403, array('status' => 'off'));", $webhook);

	$pick = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
	pg_assert_contains("!empty(\$user['manage_packing'])) && pg_shop_part_open('orders');", $pick, 'the right first');

	$bell = pg_test_function_source('pg_notification_visible');
	pg_assert_contains("return \$rights['manage_ecommerce'] && (isset(\$parts[\$action]) ? pg_shop_part_open(\$parts[\$action])", $bell, 'the right first');
}

function test_shop_owed_my_account_sections()
{
	$account = pg_test_function_source('_pg_my_account_extras');

	foreach (array('orders' => 2, 'credit' => 1, 'subscriptions' => 1) as $part => $times) {
		pg_assert_same($times, substr_count($account, "if ((\$viewer['id'] > 0) && pg_shop_part_open('" . $part . "')) {"), $part);
	}

	pg_assert_contains("if (\$shop && (\$viewer['id'] > 0)) {", $account, 'nobody refers a customer to a closed shop');
}

function test_shop_owed_store_credit_says_what_to_do()
{
	pg_assert_same('', pg_shop_owed_credit_text(0, 'shop@example.com'), 'nothing left to ask about');
	pg_assert_contains('shop@example.com', pg_shop_owed_credit_text(5000, ' shop@example.com '));
	pg_assert_true(pg_shop_owed_credit_text(5000, '') !== '');

	pg_assert_contains('&lt;b&gt;', pg_credit_account_convert_html(array('enabled' => false, 'shown' => false, 'closed_info' => '<b>')), 'in place of the points form, escaped');
	pg_assert_same('', pg_credit_account_convert_html(array('enabled' => false, 'shown' => false, 'closed_info' => '')));
	pg_assert_contains('pg_shop_off_refuse();', pg_test_read_source(PG_FUNCTIONS_DIR . '/convert_reward_points.php'), 'points stay points');
}

function test_shop_owed_panel_search_finds_the_orders()
{
	$rights = array('role' => 3, 'manage_ecommerce' => true, 'orders_open' => true);
	$gates = pg_panel_search_chip_gates($rights);

	pg_assert_true($gates['orders']);
	pg_assert_false($gates['ecommerce'], 'no product, no offer');
	pg_assert_false(pg_panel_search_chip_gates(array('orders_open' => false) + $rights)['orders'], 'none held');
	pg_assert_false(pg_panel_search_chip_gates(array('manage_ecommerce' => false) + $rights)['orders'], 'the right is asked');
	pg_assert_true(pg_panel_search_chip_gates(array('ecommerce_module' => true, 'orders_open' => false) + $rights)['orders'], 'the shop on');
}
