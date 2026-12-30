<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every API route that can have an order paid, and so have its
 * gift cards made, asks the one gate an app connected by sign-in meets
 * (api_orders_payment_cards_gate()): the routes are found by walking the
 * code from each handler, so a route added later is found too.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

// function => what it is written with, of every function of the shop, the ERP
// and the API: 'body' and 'names', the functions it names, in a string too.
function api_sign_in_gift_cards_test_functions()
{
	static $functions = null;

	if ($functions !== null) {
		return $functions;
	}

	$functions = array();
	$files = array();

	foreach (array('fn', 'erp', 'api') as $folder) {
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
			if (substr((string) $file, -4) === '.php') {
				$files[] = (string) $file;
			}
		}
	}

	foreach ($files as $file) {
		// A top-level function closes with a brace in the first column.
		preg_match_all('/^function &?(\w+)\(.*?^\}/ms', (string) pg_test_read_source($file), $found, PREG_SET_ORDER);

		foreach ($found as $match) {
			$code = '';

			foreach (token_get_all('<?php ' . $match[0]) as $token) {
				$code .= !is_array($token) ? $token : (in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true) ? ' ' : $token[1]);
			}

			preg_match_all('/\b[a-z][a-z0-9]*_\w+(?=\s*\()|(?<=\')[a-z][a-z0-9]*_\w+(?=\')/', $code, $names);
			$functions[$match[1]] = array('body' => $code, 'names' => array_diff(array_unique($names[0]), array($match[1])));
		}
	}

	return $functions;
}

// function => the function it calls on its shortest way to one that makes gift
// cards ('' for those), for every function at most $steps calls away from it.
// The lists of routes name every handler, so no way goes through them.
function api_sign_in_gift_cards_test_ways($steps = 10)
{
	$ways = array_fill_keys(array('pg_order_mark_paid', 'pg_order_gift_card_short_paid', 'pg_order_paid_access_open', 'pg_order_gift_cards_send', 'pg_order_gift_cards_make'), '');
	$callers = array();

	foreach (api_sign_in_gift_cards_test_functions() as $name => $function) {
		if (!in_array($name, array('api_schema', 'api_all_routes', 'erp_api_routes'), true)) {
			foreach ($function['names'] as $called) {
				$callers[$called][] = $name;
			}
		}
	}

	for ($step = 0, $last = array_keys($ways); ($step < $steps) && $last; $step++) {
		$next = array();

		foreach ($last as $called) {
			foreach ($callers[$called] ?? array() as $name) {
				if (!isset($ways[$name])) {
					$ways[$name] = $called;
					$next[] = $name;
				}
			}
		}

		$last = $next;
	}

	return $ways;
}

// The routes that reach the payment of an order and ask no gate, each with
// why none of its calls pays one.
function api_sign_in_gift_cards_test_reviewed()
{
	return array(
		'orders.update' => 'a restored order keeps the payment it had; the cards wait for a person',
		'orders.refund.record' => 'money goes back, no invoice is closed by it',
		'customers.subscriptions.address' => 'the renewal is only previewed',
		'customers.subscriptions.addresses' => 'the renewal is only previewed',
		'erp.invoices.cancel' => 'a cancelled return asks for more, never for less',
		'erp.invoices.free_over_allocated' => 'the invoice is paid before the call too',
		'erp.receipts.unallocate' => 'money is taken off the invoice',
		'storefront.checkout.confirm' => 'a cart that holds a gift card, or a set with one, is refused (api_storefront_checkout_gift_card())',
	) + array_fill_keys(array('storefront.cart.create', 'storefront.cart.get', 'storefront.cart.lines.add', 'storefront.cart.lines.update', 'storefront.cart.lines.delete_post',
		'storefront.cart.coupon', 'storefront.cart.coupon.delete_post', 'storefront.cart.shipping', 'storefront.cart.shipping_methods',
		'storefront.checkout.create', 'storefront.checkout.get', 'storefront.checkout.update', 'storefront.checkout.documents', 'storefront.checkout.payment_intent', 'storefront.payment_methods'),
		'only looks at a payment the shopper made and completes no order (api_storefront_cart_payment_look())');
}

function test_api_sign_in_gift_cards_every_route_that_pays_an_order_asks_the_gate()
{
	$functions = api_sign_in_gift_cards_test_functions();
	$reviewed = api_sign_in_gift_cards_test_reviewed();
	$ways = api_sign_in_gift_cards_test_ways();
	$ungated = array();
	$gated = array();
	$reached = array();

	// With the call of the card fields, which api_schema() has only while Stripe is offered.
	foreach (array_merge(api_schema(), api_storefront_pay_intent_routes(), erp_api_routes()) as $route) {
		$id = (string) $route['id'];

		if (!is_string($route['handler'] ?? null) || !isset($ways[$route['handler']])) {
			continue;
		}

		for ($way = array($route['handler']); $ways[end($way)] !== '';) {
			$way[] = $ways[end($way)];
		}

		$reached[] = $id;

		if (!empty($route['moves_money'])) {
			continue;
		}

		$body = $functions[$route['handler']]['body'];
		$gate = preg_match('/\b(api_orders_payment_cards_gate|erp_api_invoice_cards_gate|erp_api_order_invoice_cards_gate)\(/', $body, $at, PREG_OFFSET_CAPTURE) ? $at[0][1] : false;

		if ($gate !== false) {
			$gated[] = $id;
			pg_assert_true(!empty($route['moves_money_path']), $id . " asks the gate: mark it 'moves_money_path' => true");
			pg_assert_true(($stop = strrpos($body, 'api_dry_run_stop(')) !== false && ($gate < $stop), $id . ' asks the gate before the dry run stops');
			continue;
		}

		if (!isset($reviewed[$id])) {
			$ungated[] = $id . ' (' . implode(' > ', $way) . ')';
		}
	}

	pg_assert_same(array(), $ungated, 'These routes can have an order paid, which makes its gift cards, and an app connected by sign-in may not make any. '
		. 'Before api_dry_run_stop() call api_orders_payment_cards_gate() with the orders the call would pay (erp_api_invoice_cards_gate() for an invoice) '
		. "and mark the route 'moves_money_path' => true; or mark it 'moves_money' => true; or, when no call of it pays an order, name it with the reason in api_sign_in_gift_cards_test_reviewed()");

	sort($gated);
	pg_assert_same(array('erp.invoices.return', 'erp.orders.invoice', 'erp.receipts.allocate', 'erp.waybills.invoice', 'orders.payment.record'), $gated, 'the routes that ask the gate');
	pg_assert_same(array(), array_values(array_diff(array_keys($reviewed), $reached)), 'a reviewed route that reaches no payment any more is taken off the list');

	foreach (array('erp.receipts.create', 'erp.cheques.create', 'erp.cheques.step', 'orders.create') as $id) {
		pg_assert_true(in_array($id, $reached, true), $id . ' is found by the walk');
	}
}

// A cheque and a receipt move money whatever they pay, so the whole tool is
// refused to a connection by sign-in; the REST API keeps the route.
function test_api_sign_in_gift_cards_a_cheque_is_refused_whole()
{
	$routes = erp_api_routes();
	$scopes = array_values(array_unique(array_column($routes, 'scope')));

	foreach (array('erp.cheques.create', 'erp.cheques.step', 'erp.receipts.create') as $id) {
		$refusal = pg_mcp_closed_tool_refusal($routes, $scopes, false, pg_mcp_tool_name($id));
		pg_assert_same(array(403, 'moves_money_closed'), array_slice((array) $refusal, 0, 2), $id);
		pg_assert_true(in_array($id, array_column(pg_mcp_routes_for($routes, $scopes, false, true), 'id'), true), $id . ' stays a tool of an application key');
		pg_assert_false(in_array($id, array_column(pg_mcp_routes_for($routes, $scopes, false, false), 'id'), true), $id . ' is no tool of a sign-in');
	}
}

// A line of a bank statement is matched on the panel's screen alone; what a
// route would one day post meets the gate through the walk above.
function test_api_sign_in_gift_cards_no_route_matches_a_statement_line()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');
	preg_match_all('/^function (\w+)\(/m', $source, $bank);
	pg_assert_true(count($bank[1]) > 5, 'the statement\'s functions were read');
	pg_assert_contains('erp_post_receipt(', $source, 'a matched line posts a receipt');

	foreach (api_sign_in_gift_cards_test_functions() as $name => $function) {
		if (preg_match('/^(api|erp_api)_/', $name)) {
			pg_assert_same(array(), array_values(array_intersect($function['names'], $bank[1])), $name . '() reaches no statement line');
		}
	}
}
