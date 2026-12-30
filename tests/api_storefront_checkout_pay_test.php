<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a checkout of the storefront API charges and how it is paid: the
 * website's own figures under the API's names, the methods no card number has
 * to pass through, the documents with the total they were printed with, and
 * who the shop's rules take for the buyer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/route_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout_pay.php');

function _storefront_pay_line($price, $quantity, $tax = 0, $extra = array())
{
	return $extra + array('price' => $price, 'quantity' => $quantity, 'tax_total' => $tax, 'recurring' => 0, 'recurring_start_date' => '', 'start_days' => 0, 'gift_card' => 0);
}

// Each is an order placed on the website from the same cart: lines, order
// discount, shipping, applied cards, surcharge per cent, whether the prices
// hold their tax; then subtotal, discount, tax, shipping, gift card, total,
// card surcharge, total with it.
function test_storefront_checkout_totals_are_what_the_website_charges()
{
	$chairs = _storefront_pay_line(3995, 3, 989, array('tax_rate' => '8.250'));
	$cases = array(
		'goods, tax and shipping' => array(array($chairs), 0, 2520, 0, 2.5, 0, array(11985, 0, 989, 2520, 0, 15494, 387, 15881)),
		'an order discount' => array(array($chairs), 1199, 2520, 0, 0, 0, array(11985, 1199, 890, 2520, 0, 14196, 0, 14196)),
		'a discount, a gift card and a surcharge' => array(array($chairs), 1199, 2520, 500, 1.337, 0, array(11985, 1199, 890, 2520, 500, 13696, 183, 13879)),
		'a gift card that pays all' => array(array($chairs), 0, 2520, 900000, 2.5, 0, array(11985, 0, 989, 2520, 15494, 0, 0, 0)),
		'the prices hold their tax' => array(array(array('tax_total' => 913) + $chairs), 0, 2520, 0, 0, 1, array(11985, 0, 913, 2520, 0, 14505, 0, 14505))
	);

	foreach ($cases as $name => $case) {
		$website = pg_express_order_charged_totals($case[0], $case[1], $case[2], $case[3], $case[4], '2026-12-27', false, false, 1, $case[5]);
		$told = api_storefront_checkout_totals_present($website, $case[5]);

		pg_assert_same(array_keys(api_storefront_checkout_totals_schema()), array_keys($told), $name);
		pg_assert_same((bool) $case[5], $told['tax_included'], $name);
		unset($told['tax_included']);
		pg_assert_same($case[6], array_map('intval', array_values($told)), $name);
	}
}

function test_storefront_checkout_totals_have_one_place()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout.php') . file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout_pay.php');
	$action = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/commerce.php');

	pg_assert_same(1, substr_count($source, 'pg_express_order_items_totals('), 'the API');
	pg_assert_same(1, substr_count($action, 'pg_express_order_items_totals('), 'the page\'s own reading of its totals');

	foreach (array('pg_percent_of(', 'pg_order_tax_added(', 'pg_gift_card_applied_discount(', 'ECOMMERCE_SURCHARGE_PERCENTAGE', 'array_sum(') as $step) {
		pg_assert_false(strpos($source, $step) !== false, 'the API works out no ' . $step);
	}
}

function test_storefront_payment_methods_take_no_card_number()
{
	$services = array('stripe', 'paypal', 'iyzico');

	pg_assert_same('card_fields', api_storefront_payment_kind('Credit/Debit Card', 'stripe', 'stripe', true, $services));
	pg_assert_same('', api_storefront_payment_kind('Credit/Debit Card', '', 'iyzico', true, $services), 'a card typed into the site\'s own form');
	pg_assert_same('', api_storefront_payment_kind('Credit/Debit Card', '', '', false, $services), 'a gateway without a driver');
	pg_assert_same('redirect', api_storefront_payment_kind('PayPal Checkout', '', 'paypal', true, $services));
	pg_assert_same('', api_storefront_payment_kind('PayPal Checkout', '', 'paypal', false, $services), 'its driver starts nothing');
	pg_assert_same('', api_storefront_payment_kind('PayPal Express Checkout', 'stripe', '', false, $services), 'no driver starts it');
	pg_assert_same('offline', api_storefront_payment_kind('Offline Payment', '', '', false, array()));

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'storefront.') === 0) {
			pg_assert_same(array(), array_values(array_intersect(array('card_number', 'card_verification_number', 'cvc', 'expiration'), array_column($route['params'], 'name'))), $route['id']);
		}
	}
}

// No payment service is offered to an application; the confirm finds what it
// takes in the same rows.
function test_storefront_payment_services_not_offered()
{
	pg_assert_same(array(), api_storefront_payment_services());

	foreach (array('stripe', 'paytr', 'paypal', 'iyzico', 'pay_with_iyzico') as $driver) {
		pg_assert_same('', api_storefront_payment_kind('Credit/Debit Card', $driver, $driver, true, api_storefront_payment_services()), $driver . ' for a card');
		pg_assert_same('', api_storefront_payment_kind('Another method', '', $driver, true, api_storefront_payment_services()), $driver . '\'s page');
	}

	$pay = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout_pay.php');
	$confirm = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_confirm.php');

	pg_assert_true(strpos($pay, "pg_payment_can(\$driver, 'authorize'), api_storefront_payment_services())") !== false, 'the list asks the one function');
	pg_assert_same(1, substr_count($confirm, 'api_storefront_payment_rows($order_id, $checkout)'), 'the confirm reads the list');
	pg_assert_same(false, strpos($confirm, 'pg_payment_checkout_methods('), 'and no other');
}

// Over every setting of the shop that changes the ways to pay: the confirm
// takes what the list offers and nothing else, and what it lists for the
// website alone says why. With the services as they are offered, then with
// Stripe among them.
function test_storefront_payment_list_and_confirm_are_one_answer()
{
	_storefront_payment_ways('', false);
	_storefront_payment_ways('stripe', true);
}

function _storefront_payment_ways($service, $offers_stripe)
{
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_payment_ways_run.php') . ' ' . $service . ' 2>&1', $lines);
	$cases = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($cases) && (count($cases) === 2048), substr(implode("\n", $lines), 0, 500));

	$met = array();
	$cards = 0;

	foreach ((array) $cases as $case) {
		$is = implode(' ', array_keys(array_filter($case['is'])));

		foreach ($case['confirmed'] as list($method, $answer)) {
			if (!$case['is']['due']) {
				// A gift card covers the whole sum: no way is listed, none is asked.
				$expected = 'taken ';
			} elseif ($method === '') {
				$expected = '422 method';
			} else {
				$expected = in_array($case['listed'][$method] ?? '', array('offline', 'card_fields'), true) ? 'taken ' . $method : '409 payment_method_unavailable';
			}

			pg_assert_same($expected, $answer, $is . ': ' . $method);
			$met[$answer] = true;
		}

		pg_assert_true($case['is']['due'] || ($case['listed'] === array()), $is . ': nothing is due');

		foreach ($case['listed'] as $method => $kind) {
			pg_assert_true(($kind === 'offline') || ($method . ' ' . $kind === 'Credit/Debit Card card_fields') || (($kind === 'website') && ($case['messages'][$method] !== '')), $is . ': ' . $method . ' ' . $kind);
		}

		// Offline payment by the shop's settings as they are now.
		$offered = $case['is']['due'] && $case['is']['offline'] && (!$case['is']['specific'] || $case['is']['allowed']);
		$kind = ($case['is']['texts'] && $case['is']['handed']) ? 'website' : 'offline';
		pg_assert_same($offered ? $kind : '', $case['listed']['Offline Payment'] ?? '', $is);

		// A card, once Stripe is offered, where the shop's card gateway is Stripe with its keys stored;
		// one that is only saved for a subscription is the website's.
		$card = ($offers_stripe && $case['is']['due'] && $case['is']['stripe'] && $case['is']['keys']) ? ($case['is']['later'] ? 'website' : 'card_fields') : '';
		pg_assert_same($card, $case['listed']['Credit/Debit Card'] ?? '', $is . ': card');
		$cards += ($card === 'card_fields') ? 1 : 0;

		foreach (array('PayPal Express Checkout', 'Pay With Iyzico', 'PayPal Checkout', 'PayTR') as $method) {
			pg_assert_same(false, isset($case['listed'][$method]), $is . ': ' . $method);
		}
	}

	pg_assert_same($offers_stripe ? 5 : 4, count($met), 'each answer was met');
	pg_assert_same($offers_stripe ? 128 : 0, $cards);
}

function test_storefront_payment_method_tells_its_own_total()
{
	$totals = array('total' => 15494, 'card_surcharge' => 387, 'total_with_card' => 15881);
	$card = api_storefront_payment_method_present('Credit/Debit Card', 'Card', 'card_fields', $totals);
	$offline = api_storefront_payment_method_present('Offline Payment', 'Transfer', 'offline', $totals);
	$early = api_storefront_payment_method_present('Credit/Debit Card', 'Card', 'card_fields', null);

	pg_assert_same(array_keys(api_storefront_payment_method_schema()), array_keys($card));
	pg_assert_same(array(387, 15881), array($card['surcharge'], $card['total']));
	pg_assert_same(array(0, 15494), array($offline['surcharge'], $offline['total']), 'the surcharge is the card\'s');
	pg_assert_same(array(null, null), array($early['surcharge'], $early['total']), 'no sum while something is missing');
}

function test_storefront_checkout_documents_name_their_total()
{
	$labels = array('preinfo' => 'Form', 'contract' => 'Contract', 'kvkk' => 'Notice');
	$rows = api_storefront_checkout_documents_present(array('preinfo' => '<p>1</p>', 'contract' => '<p>2</p>'), $labels, array('full_url' => 'https://example.com/n', 'consent' => 'Yes'), 15494);

	foreach ($rows as $row) {
		pg_assert_same(array_keys(api_storefront_checkout_document_schema()), array_keys($row));
		pg_assert_same(15494, $row['total']);
	}

	pg_assert_same(array(true, true, false), array_column($rows, 'required'), 'a consent is no condition of the order');
	pg_assert_same(array(), api_storefront_checkout_documents_present(array(), $labels, array('full_url' => '', 'consent' => ''), 0), 'a shop that shows none');
}

function test_storefront_checkout_reads_write_no_acceptance()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout_pay.php');

	pg_assert_false(preg_match('/legal_acceptance|pg_legal_documents_store|api_exec\(|db_q\(|pg_payment_call\(/', $source) === 1, 'nothing is accepted and no payment service is asked');

	foreach (api_schema() as $route) {
		if (in_array($route['id'], array('storefront.payment_methods', 'storefront.checkout.documents'), true)) {
			pg_assert_same(array('GET', true, false), array($route['method'], $route['cart_token'], $route['mcp']), $route['id']);
			pg_assert_same('storefront_checkout_pay', api_route_file($route['id']));
			pg_assert_true(function_exists($route['handler']));
		}
	}
}

// The visitor of an API request is the application's, never the shopper.
function test_storefront_checkout_rules_ask_who_is_buying()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');

	$kept = $_SESSION['ecommerce'] ?? null;
	$_SESSION['ecommerce'] = array('order_id' => 5);
	$asked = array();

	try {
		foreach (array('customer' => array('id' => 7, 'contact_id' => 70), 'guest' => array('id' => 0, 'contact_id' => 0), 'guest with a contact' => array('id' => 0, 'contact_id' => 70)) as $name => $buyer) {
			pg_buyer($buyer + array('member' => false));
			$asked[$name] = array(pg_credit_checkout_user(), pg_minimum_order_customer(), pg_checkout_exempt_contact(5));
		}
	} finally {
		pg_buyer(false);
		$_SESSION['ecommerce'] = $kept;
	}

	pg_assert_same(array('customer' => array(7, 70, 70), 'guest' => array(0, 0, 0), 'guest with a contact' => array(0, 0, 0)), $asked);
}
