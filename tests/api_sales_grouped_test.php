<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for GET /reports/sales with group_by
 * (includes/api/resources/reports.php): the groups give the Order Report's
 * figures, amounts of two currencies are never added, an order of two offers
 * stands under both, the rest of a long list is a row of its own and no level
 * names a person. Each shop is grouped by helpers/api_sales_grouped_run.php.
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

// A shop's answers by group_by; null where the run is not possible.
function api_sales_grouped_test_run($shop)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/api_sales_grouped_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
	$answers = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answers), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	return is_array($answers) ? $answers : null;
}

// Every group's orders and base figures are the Order Report's: the rows of a
// group (one a currency) come together as the report's one.
function api_sales_grouped_test_same_as_report($answer, $what)
{
	$groups = array();

	foreach ($answer['groups'] as $row) {
		$key = (($row['country'] !== null) && array_key_exists('region', $answer) ? $row['country'] . '/' : '') . (string) $row['group'];
		$groups[$key] = $groups[$key] ?? array(0, 0, 0);
		$groups[$key][0] += $row['orders'];
		$groups[$key][1] += $row['base_total'];
		$groups[$key][2] += $row['base_net_sales'];
		pg_assert_same($row['total'], $row['subtotal'] - $row['discount'] + $row['tax'] + $row['shipping'] - $row['gift_card_discount'] + $row['surcharge'] + $row['installment_charges'], $what . ': a row adds up to its total');
		pg_assert_same($row['net_sales'], $row['subtotal'] - $row['discount'] - $row['gift_cards_sold'], $what . ': net sales');
	}

	ksort($groups);
	$report = $answer['report'];
	ksort($report);
	pg_assert_same($report, $groups, $what . ' as the Order Report');
}

function api_sales_grouped_test_order($id, $subtotal, $values = array())
{
	$order = $values + array('id' => $id, 'order_number' => 1000 + $id, 'subtotal' => $subtotal);
	$order['total'] = $subtotal - ($order['discount'] ?? 0) + ($order['tax'] ?? 0) + ($order['shipping'] ?? 0);

	return $order;
}

// The groups' names with their orders and total, in the answer's order.
function api_sales_grouped_test_rows($answer)
{
	return array_map(function ($row) {
		return array($row['name'], $row['currency'], $row['orders'], $row['total']);
	}, $answer['groups']);
}

// A shop in the United States selling by state, with sales tax.
function test_api_sales_grouped_of_a_shop_in_the_united_states()
{
	$us = array('billing_country' => 'US', 'currency_code' => 'USD', 'payment_method' => 'Credit/Debit Card');
	$answers = api_sales_grouped_test_run(array(
		'base' => 'USD',
		'countries' => array(array('id' => 1, 'code' => 'US', 'name' => 'United States'), array('id' => 2, 'code' => 'CA', 'name' => 'Canada')),
		'orders' => array(
			api_sales_grouped_test_order(1, 10000, $us + array('billing_state' => 'TX', 'tax' => 825, 'utm_source' => 'google', 'special_offer_code' => 'SPRING')),
			api_sales_grouped_test_order(2, 20000, $us + array('billing_state' => 'CA', 'tax' => 1450, 'discount' => 500, 'utm_source' => 'Google', 'status' => 'exported', 'special_offer_code' => 'spring')),
			api_sales_grouped_test_order(3, 3000, array('payment_method' => 'PayPal Express Checkout') + $us + array('billing_state' => 'TX', 'tax' => 248, 'utm_source' => 'newsletter')),
			// A province of another country with the same letters, a free
			// order without a payment, and one that is not a sale.
			api_sales_grouped_test_order(4, 700, array('billing_country' => 'CA', 'billing_state' => 'TX')),
			api_sales_grouped_test_order(5, 0, array('billing_country' => 'US')),
			api_sales_grouped_test_order(6, 90000, $us + array('billing_state' => 'TX', 'status' => 'cancelled')),
		),
		'ask' => array('region' => 50, 'country' => 50, 'utm_source' => 50, 'payment_method' => 50, 'status' => 50, 'offer_code' => 50, 'currency' => 50),
	));

	if ($answers === null) {
		return;
	}

	foreach ($answers as $group_by => $answer) {
		api_sales_grouped_test_same_as_report($answer + (($group_by === 'region') ? array('region' => true) : array()), $group_by);
		pg_assert_same(0, $answer['groups_left_out'], $group_by . ': nothing left out');
	}

	pg_assert_same(array(
		array('CA, United States', 'USD', 1, 20950),
		array('TX, United States', 'USD', 2, 14073),
		array('TX, Canada', 'USD', 1, 700),
		array('United States', 'USD', 1, 0),
	), api_sales_grouped_test_rows($answers['region']), 'by state, the largest first; a country without a state by its own name');
	pg_assert_same(array('TX', 'US'), array($answers['region']['groups'][1]['group'], $answers['region']['groups'][1]['country']));
	pg_assert_same('', $answers['region']['groups'][3]['group'], 'a country is known, its state is not');

	pg_assert_same(array('United States', 'Canada'), array_column($answers['country']['groups'], 'name'));
	pg_assert_same(array(array('google', 'USD', 2, 31775), array('newsletter', 'USD', 1, 3248), array('[Not Specified]', 'USD', 2, 700)), api_sales_grouped_test_rows($answers['utm_source']), 'one group for two spellings, the orders without a value last');
	pg_assert_same(null, $answers['utm_source']['groups'][2]['group']);
	pg_assert_same(null, $answers['utm_source']['groups'][0]['country']);
	pg_assert_same('None', $answers['payment_method']['groups'][2]['name'], 'no payment method, as the screen names it');
	pg_assert_same(array('Exported', 'Complete'), array_column($answers['status']['groups'], 'name'));
	pg_assert_same('SPRING', $answers['offer_code']['groups'][0]['group'], 'the code as typed');
	pg_assert_same('USD money (USD)', $answers['currency']['groups'][0]['name']);
}

// A shop in Germany selling to eight countries in three currencies.
function api_sales_grouped_test_eu_shop()
{
	$orders = array();
	$items = array();

	foreach (array('DE', 'FR', 'AT', 'IT', 'ES', 'SE', 'DK', 'PL') as $number => $country) {
		$charged = array('SE' => array('SEK', 0.09), 'PL' => array('PLN', 0.23))[$country] ?? array('', 0);
		$orders[] = api_sales_grouped_test_order($number + 1, 10000 + $number, array('billing_country' => $country, 'charged_currency' => $charged[0], 'charged_rate' => $charged[1],
			'currency_code' => $charged[0] ?: 'EUR', 'referral_source_code' => 'ref-' . $number, 'utm_campaign' => ($number < 6) ? 'Winter' : ''));
	}

	// A Swede paid in euros too, and one of the Swedish orders sold a card.
	$orders[] = api_sales_grouped_test_order(9, 5000, array('billing_country' => 'SE', 'currency_code' => 'EUR', 'utm_campaign' => 'winter', 'referral_source_code' => 'ref-5'));
	$items[] = array('id' => 1, 'order_id' => 6, 'product_id' => 2, 'price' => 4005);
	$items[] = array('id' => 2, 'order_id' => 6, 'product_id' => 1, 'price' => 6000);

	return array(
		'base' => 'EUR',
		'countries' => array(array('id' => 1, 'code' => 'SE', 'name' => 'Sweden')),
		'products' => array(array('id' => 1, 'name' => 'CHAIR'), array('id' => 2, 'name' => 'CARD', 'gift_card' => 1)),
		'orders' => $orders,
		'order_items' => $items,
	);
}

function test_api_sales_grouped_never_adds_two_currencies()
{
	$answers = api_sales_grouped_test_run(api_sales_grouped_test_eu_shop() + array('ask' => array('country' => 50, 'utm_campaign' => 50, 'currency' => 50, 'referral_source' => 3)));

	if ($answers === null) {
		return;
	}

	foreach (array('country', 'utm_campaign', 'currency') as $group_by) {
		api_sales_grouped_test_same_as_report($answers[$group_by], $group_by);
	}

	$sweden = array_values(array_filter($answers['country']['groups'], function ($row) {
		return $row['group'] === 'SE';
	}));
	pg_assert_same(array(array('Sweden', 'EUR', 1, 5000), array('Sweden', 'SEK', 1, 10005)), api_sales_grouped_test_rows(array('groups' => $sweden)), 'Sweden is a row in euros and one in kronor');
	pg_assert_same(array(4005, 6000, 900, 540), array($sweden[1]['gift_cards_sold'], $sweden[1]['net_sales'], $sweden[1]['base_total'], $sweden[1]['base_net_sales']), 'the card is taken off in kronor, and in the base at the rate');

	pg_assert_same(array(
		array('Winter', 'EUR', 6, 55010),
		array('Winter', 'SEK', 1, 10005),
		array('[Not Specified]', 'EUR', 1, 10006),
		array('[Not Specified]', 'PLN', 1, 10007),
	), api_sales_grouped_test_rows($answers['utm_campaign']));

	// Three of eight referral codes: the rest is one row a currency.
	$rest = array_values(array_filter($answers['referral_source']['groups'], function ($row) {
		return $row['rest'];
	}));
	pg_assert_same(5, $answers['referral_source']['groups_left_out']);
	pg_assert_same(array(array('Other', 'EUR', 4, 35003), array('Other', 'SEK', 1, 10005), array('Other', 'PLN', 1, 10007)), api_sales_grouped_test_sorted($rest), 'the rest by currency');
	pg_assert_same(null, $rest[0]['group']);
	pg_assert_same(9, array_sum(array_column($answers['referral_source']['groups'], 'orders')), 'no order is lost');
}

// The rest rows in EUR, SEK, PLN order.
function api_sales_grouped_test_sorted($rows)
{
	$sorted = array();

	foreach (array('EUR', 'SEK', 'PLN') as $code) {
		foreach (api_sales_grouped_test_rows(array('groups' => $rows)) as $row) {
			if ($row[1] === $code) {
				$sorted[] = $row;
			}
		}
	}

	return $sorted;
}

// Order 1 stands under three offers by each of the marks, order 2 under one,
// order 3 under none; the offer of a line saved for later marks nothing.
function test_api_sales_grouped_by_offer()
{
	$shop = array(
		'base' => 'USD',
		'offers' => array(array('id' => 5, 'code' => 'SPRING'), array('id' => 6, 'code' => 'FREESHIP'), array('id' => 7, 'code' => 'GIFT')),
		'products' => array(array('id' => 2, 'name' => 'CARD', 'gift_card' => 1)),
		'orders' => array(
			api_sales_grouped_test_order(1, 10000, array('discount' => 1000, 'discount_offer_id' => 5)),
			api_sales_grouped_test_order(2, 4000, array('discount' => 100, 'discount_offer_id' => 5)),
			api_sales_grouped_test_order(3, 2000),
		),
		'order_items' => array(
			array('id' => 1, 'order_id' => 1, 'offer_id' => 7, 'product_id' => 2, 'price' => 10000),
			array('id' => 2, 'order_id' => 3, 'offer_id' => 7, 'saved_for_later' => 1),
		),
		'ship_tos' => array(array('id' => 1, 'order_id' => 1, 'offer_id' => 6)),
	);
	$answers = api_sales_grouped_test_run($shop + array('ask' => array('offer' => 50)));

	if ($answers === null) {
		return;
	}

	api_sales_grouped_test_same_as_report($answers['offer'], 'offer');
	pg_assert_same(array(
		array('SPRING', 'USD', 2, 12900),
		array('FREESHIP', 'USD', 1, 9000),
		array('GIFT', 'USD', 1, 9000),
		array('No offer applied', 'USD', 1, 2000),
	), api_sales_grouped_test_rows($answers['offer']));
	pg_assert_same('5', $answers['offer']['groups'][0]['group'], 'an offer is told by its id');

	// Two offers left out hold the same order: the rest counts it once, its
	// gift card too.
	$cut = api_sales_grouped_test_run($shop + array('ask' => array('offer' => 1)))['offer'];
	pg_assert_same(2, $cut['groups_left_out']);
	pg_assert_same(array(array('SPRING', 'USD', 2, 12900), array('No offer applied', 'USD', 1, 2000), array('Other', 'USD', 1, 9000)), api_sales_grouped_test_rows($cut));
	pg_assert_same(9000, $cut['groups'][2]['gift_cards_sold']);
	pg_assert_same(0, $cut['groups'][2]['base_net_sales']);
}

// Carts are summed from their lines, as without group_by; a window without an
// order is an answer without a row.
function test_api_sales_grouped_carts_and_an_empty_window()
{
	// Order 3 is opened by a refused Add to cart and holds no line; order 4 has
	// one saved for later alone.
	$answers = api_sales_grouped_test_run(array(
		'base' => 'GBP',
		'statuses' => array('incomplete'),
		'orders' => array(
			array('id' => 1, 'status' => 'incomplete', 'utm_medium' => 'cpc'),
			array('id' => 2, 'status' => 'complete', 'total' => 100),
			array('id' => 3, 'status' => 'incomplete', 'utm_medium' => 'cpc'),
			array('id' => 4, 'status' => 'incomplete', 'utm_medium' => 'email'),
			array('id' => 5, 'status' => 'incomplete'),
		),
		'order_items' => array(
			array('id' => 1, 'order_id' => 1, 'price' => 300, 'quantity' => 2, 'tax_total' => 120),
			array('id' => 2, 'order_id' => 4, 'price' => 500, 'saved_for_later' => 1),
		),
		'ask' => array('utm_medium' => 50, 'offer' => 50, 'status' => 50),
	));

	if ($answers === null) {
		return;
	}

	pg_assert_same(array(array('cpc', 'GBP', 1, 720), array('email', 'GBP', 1, 0)), api_sales_grouped_test_rows($answers['utm_medium']));

	// The groups add up to the carts of the report's own totals.
	foreach ($answers as $group_by => $answer) {
		pg_assert_same($answer['counted'], array_sum(array_column($answer['groups'], 'orders')), $group_by . ': as many carts as the report counts');
	}

	pg_assert_same(2, $answers['utm_medium']['counted']);

	$empty = api_sales_grouped_test_run(array('base' => 'GBP', 'ask' => array('offer' => 50, 'country' => 50)));
	pg_assert_same(array(array(), array()), array($empty['offer']['groups'], $empty['country']['groups']));
}

// The database is asked the same number of times however many groups there are.
function test_api_sales_grouped_query_count_does_not_grow()
{
	$counts = array();

	foreach (array(3, 60) as $size) {
		$orders = array();

		for ($id = 1; $id <= $size; $id++) {
			$orders[] = api_sales_grouped_test_order($id, 100 * $id, array('utm_term' => 'term ' . $id, 'discount_offer_id' => $id));
		}

		$answers = api_sales_grouped_test_run(array('base' => 'USD', 'orders' => $orders, 'ask' => array('utm_term' => 2, 'offer' => 2)));

		if ($answers === null) {
			return;
		}

		pg_assert_same($size - 2, $answers['utm_term']['groups_left_out']);
		$counts[] = array($answers['utm_term']['queries'], $answers['offer']['queries']);
	}

	pg_assert_same($counts[0], $counts[1], 'queries of 3 and of 60 groups');
}

// The values are a closed list without a person or a card, the same in the
// route and in the handler, and the screen reads its columns from the same
// function.
function test_api_sales_grouped_levels_name_no_person()
{
	$levels = api_reports_sales_levels();

	pg_assert_same(array('offer', 'offer_code', 'referral_source', 'payment_method', 'country', 'region', 'currency', 'status', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'), array_keys($levels));

	foreach ($levels as $group_by => $columns) {
		foreach ($columns as $level) {
			pg_assert_true(preg_match('/name|email|phone|fax|address|zip|cardholder|card_|ip_|custom|po_number|company|city/', $level) === 0, $group_by . ' names nobody');
			pg_assert_true(($level === 'offer') || (strpos(pg_order_report_level_column($level), 'orders.') === 0), $level . ' has a column');
		}
	}

	pg_assert_same('', pg_order_report_level_column('cardholder'), 'a level that names a person is the screen\'s alone');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order_report.php');
	pg_assert_contains('return pg_order_report_level_column($summarize_by);', $screen, 'the screen\'s columns');
	pg_assert_contains('return pg_order_report_level_name($summarize_by_name, $summarize_by);', $screen, 'the screen\'s names');

	$schema = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	pg_assert_contains("array('name' => 'group_by', 'in' => 'query', 'type' => 'enum', 'values' => array('" . implode("', '", array_keys($levels)) . "')", $schema, 'the route takes the same list');
}
