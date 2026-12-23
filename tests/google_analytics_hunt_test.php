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

// The Google account the property was chosen through was disconnected: the
// cards say so at once beside the last figures, rather than drawing them as
// current until the next reading hours later.
function test_google_analytics_hunt_failure_text_says_the_account_is_gone()
{
	$state = pg_ga_state_parse(array('connection_id' => 7, 'property' => '123', 'fetched_at' => 100, 'report' => array('now' => array('activeUsers' => 1), 'daily' => array())));

	pg_assert_same('', pg_ga_failure_text($state), 'a good reading with its account says nothing');
	pg_assert_contains('no longer there', pg_ga_failure_text($state, false), 'without the account it says so');

	$state['fetch_error'] = 'HTTP 503: Backend Error';
	pg_assert_contains('HTTP 503', pg_ga_failure_text($state, true), 'Google\'s own error with the account there');
}

function test_google_analytics_hunt_cards_ask_for_the_account()
{
	foreach (array('includes/dashboard/widgets/widget_32.php', 'includes/dashboard/v2/cards/ga.php') as $file) {
		$source = google_analytics_hunt_test_source($file);
		pg_assert_contains('pg_ga_failure_text($state, is_array(pg_ga_connection($state)))', $source, $file . ' reads whether the account is still there');
		pg_assert_false(strpos($source, 'pg_ga_failure_text($state)') !== false, $file . ' has no call that leaves it out');
	}
}

// The page keeps "Stop using this property" while the account is gone, so
// the dashboard's card can be let go without connecting a new account.
function test_google_analytics_hunt_page_keeps_stop_without_the_account()
{
	$source = google_analytics_hunt_test_source('connections.php');

	pg_assert_contains("if (!pg_ga_ready() || (!is_array(\$ga_connection) && (\$ga_state['property'] === '')))", $source, 'the connect line only while no property is chosen');
	pg_assert_contains("lang('The Google account connected for Google Analytics is no longer there.')", $source, 'the chosen property says its account is gone');
}

// The job writes the account's absence without waiting for the cache window.
function test_google_analytics_hunt_refresh_checks_the_account_before_the_window()
{
	$source = google_analytics_hunt_test_source('includes/fn/google_analytics.php');
	$refresh = substr($source, strpos($source, 'function pg_ga_refresh('), 1500);

	pg_assert_true(strpos($refresh, 'pg_ga_connection($state)') < strpos($refresh, 'pg_ga_due('), 'the account is looked for before the window is read');
}

// A failed reading (a 503, a 429 quota answer, a timeout) leaves the time of
// the last good one, so the hourly job tries again on its next run instead
// of showing the error for the whole cache window.
function test_google_analytics_hunt_failed_reading_is_tried_again_within_the_hour()
{
	$failed = pg_ga_reading_changes(false, 'HTTP 503: Backend Error', null, 1800000000);
	pg_assert_same(array('fetch_error' => 'HTTP 503: Backend Error'), $failed, 'only the error is written');

	// The last good reading was due at 1800000000; that run failed.
	$state = pg_ga_state_merge(array('connection_id' => 7, 'property' => '123', 'fetched_at' => 1800000000 - PG_GA_TTL), $failed);
	pg_assert_same(1800000000 - PG_GA_TTL, $state['fetched_at'], 'the last good reading\'s time stays');
	pg_assert_true(pg_ga_due($state['fetched_at'], 1800000000 + 3600), 'the next hourly run reads again');

	$good = pg_ga_reading_changes(true, '', array('now' => array()), 1800000000);
	pg_assert_same(array('fetched_at' => 1800000000, 'fetch_error' => '', 'report' => array('now' => array())), $good, 'a good one writes its time and report');
}

// Google's tag IDs are upper case (G-XXXXXXXXXX); one typed in lower case was
// stored and printed as typed into the script address and gtag('config').
function test_google_analytics_hunt_tag_id_is_kept_in_upper_case()
{
	$taken = pg_ga_tag_input(array('google_analytics' => '1', 'google_analytics_web_property_id' => ' g-abc123x '));
	pg_assert_same(array(), $taken['errors'], 'a lower case ID is taken');
	pg_assert_same('G-ABC123X', $taken['values']['google_analytics_web_property_id'], 'stored in upper case');

	pg_assert_contains('strtoupper(pg_ga_tag_id(GOOGLE_ANALYTICS_WEB_PROPERTY_ID))', google_analytics_hunt_test_source('get_page_content.php'), 'an ID stored before prints in upper case');
}

// A product saved with only its Product ID / SKU was sent with an empty name.
function test_google_analytics_hunt_purchase_event_names_a_product_without_a_name()
{
	$order = array('order_number' => '7', 'total' => 500, 'shipping' => 0, 'tax' => 0);
	$items = array(array('product_name' => 'TS-01', 'short_description' => '', 'price' => 500, 'quantity' => 1));
	pg_assert_contains("item_name: 'TS-01'", pg_ga_purchase_event($order, $items, 'TRY', 'Shop'));
}
