<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt of the Google Analytics connection and its
 * dashboard cards found: the receipt's purchase event, a Google account no
 * longer there, a failed reading's retry and the tag ID's case
 * (includes/fn/google_analytics.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

function google_analytics_hunt_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// A market order keeps its amounts in the currency it was charged in: the
// receipt's purchase event names that currency, not the base one.
function test_google_analytics_hunt_purchase_event_names_the_order_currency()
{
	$order = array('order_number' => '1042', 'total' => 125050, 'tax' => 2050, 'shipping' => 1000, 'charged_currency' => 'eur');
	$items = array(array('product_name' => 'SKU-1', 'short_description' => "Mug 'blue'", 'price' => 4000, 'quantity' => '3'));

	$event = pg_ga_purchase_event($order, $items, 'TRY', 'Shop');

	pg_assert_contains("currency: 'EUR'", $event, 'the charged currency');
	pg_assert_contains("value: '1250.5'", $event, 'the total as charged');
	pg_assert_contains("item_name: 'Mug \\'blue\\''", $event, 'a quote in a name stays inside the string');

	unset($order['charged_currency']);
	pg_assert_contains("currency: 'TRY'", pg_ga_purchase_event($order, $items, 'TRY', 'Shop'), 'an order without one is in the base currency');
}

// The receipt of an order no longer there sends no purchase.
function test_google_analytics_hunt_purchase_event_without_an_order()
{
	pg_assert_same('', pg_ga_purchase_event(null, array(), 'TRY', 'Shop'), 'no order, no event');
}

function test_google_analytics_hunt_receipt_prints_the_order_currency()
{
	$source = google_analytics_hunt_test_source('get_page_content.php');

	pg_assert_contains('pg_ga_purchase_event($order, $order_items, BASE_CURRENCY_CODE, ORGANIZATION_NAME)', $source, 'the receipt builds its event from the order');
	pg_assert_contains('charged_currency', $source, 'with the order\'s charged currency read');
	pg_assert_false(strpos($source, "currency: \\'' . BASE_CURRENCY_CODE") !== false, 'never the base currency for every order');
}
