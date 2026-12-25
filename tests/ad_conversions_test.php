<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/ad_conversions.php: the consent reader's three inputs
 * (notice on, the stored answer, the service's box), consent taken back, a
 * marketplace order and a counter sale never sent, a payment service's
 * message completing the order (no visitor cookie read), a second completion
 * (no second event), the purchase event and its hashing, the outcome of a
 * send, and the places outside the module that call it.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

function ad_conversions_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// A connected service's settings as the module reads them.
function ad_conversions_test_settings(array $more = array())
{
	return $more + array('connected' => true, 'events' => array('purchase'), 'person_notice_off' => false, 'without_person' => array());
}

// The consent reader: notice off and box off, notice off and box on, notice
// on and no answer, yes, no.
function test_ad_conversions_consent_reader()
{
	pg_assert_false(pg_ad_conversion_consent_by(false, array(), false), 'notice off, box off');
	pg_assert_true(pg_ad_conversion_consent_by(false, array(), true), 'notice off, box on');
	pg_assert_false(pg_ad_conversion_consent_by(false, array('marketing' => true), false), 'notice off: a stored yes does not count');
	pg_assert_false(pg_ad_conversion_consent_by(true, array(), false), 'notice on, no answer');
	pg_assert_false(pg_ad_conversion_consent_by(true, array(), true), 'notice on, no answer: the box acts only while the notice is off');
	pg_assert_true(pg_ad_conversion_consent_by(true, array('marketing' => true), false), 'notice on, yes');
	pg_assert_false(pg_ad_conversion_consent_by(true, array('marketing' => false), true), 'notice on, no');
	pg_assert_false(pg_ad_conversion_consent_by(true, array('analytics' => true), false), 'statistics is not marketing');
}

// Consent taken back: the row loses the ids and the person, as long as it
// was not sent.
function test_ad_conversions_consent_taken_back()
{
	pg_assert_same(array('ids' => null, 'person' => 0), pg_ad_conversion_withdrawn_values(), 'ids cleared, no person');

	$changes = array(array('channel' => 'cookie', 'purpose' => 'analytics', 'status' => 'refused'));
	pg_assert_false(pg_ad_conversion_marketing_refused($changes), 'statistics refused only');

	$changes[] = array('channel' => 'cookie', 'purpose' => 'marketing', 'status' => 'refused');
	pg_assert_true(pg_ad_conversion_marketing_refused($changes), 'marketing refused');
	pg_assert_false(pg_ad_conversion_marketing_refused(array(array('channel' => 'cookie', 'purpose' => 'marketing', 'status' => 'granted'))), 'marketing granted');
	pg_assert_false(pg_ad_conversion_marketing_refused(null), 'a malformed answer');

}

// Marketing refused after a row was due: the row is not sent without the
// person unless the service sends that event without the person; a row
// still waiting for the order only loses the ids, completion decides.
function test_ad_conversions_withdraw_plan()
{
	$settings = array(
		'meta_capi' => pg_ad_conversion_settings_parse('{"connected":true,"events":["purchase","add_to_cart"],"without_person":["purchase"]}'),
		'ga4_mp' => pg_ad_conversion_settings_parse('{"connected":true,"events":["purchase","add_to_cart"]}'),
		'tiktok_events' => pg_ad_conversion_settings_parse('{"connected":true,"events":["purchase"],"without_person":["purchase"]}'),
	);

	$rows = array(
		array('id' => '1', 'service' => 'ga4_mp', 'event' => 'purchase', 'status' => '0', 'person' => '1'),
		array('id' => '2', 'service' => 'ga4_mp', 'event' => 'purchase', 'status' => '1', 'person' => '1'),
		array('id' => '3', 'service' => 'tiktok_events', 'event' => 'purchase', 'status' => '1', 'person' => '1'),
		array('id' => '4', 'service' => 'meta_capi', 'event' => 'purchase', 'status' => '1', 'person' => '1'),
		array('id' => '5', 'service' => 'ga4_mp', 'event' => 'add_to_cart', 'status' => '1', 'person' => '1'),
		array('id' => '6', 'service' => 'ga4_mp', 'event' => 'refund', 'status' => '1', 'person' => '0'),
		array('id' => '7', 'service' => 'ga4_mp', 'event' => 'begin_checkout', 'status' => '2', 'person' => '1'),
	);

	pg_assert_same(array(1 => 'clear', 2 => 'give_up', 3 => 'clear', 4 => 'give_up', 5 => 'give_up'), pg_ad_conversion_withdraw_plan($rows, $settings),
		'waiting: cleared; due: given up unless the service sends that purchase without the person, never Meta; a visitor event given up; no person or sent: left');

	$module = ad_conversions_test_source('includes/fn/ad_conversions.php');
	$start = strpos($module, 'function pg_ad_conversion_consent_changed(');
	$end = strpos($module, 'function pg_ad_conversion_sender(');
	pg_assert_contains('pg_ad_conversion_withdraw_plan(', substr($module, $start, $end - $start), 'consent taken back reads the plan');
}

// A Lead or a sign-up has no order: the session keeps its event ids, so a
// refusal of marketing on the banner finds the row and gives it up as it
// gives up a cart's due row. The list keeps the latest few, once each.
function test_ad_conversions_session_events()
{
	$held = pg_ad_conversion_session_events_add(null, array('meta_capi' => 'lead-F1', 'ga4_mp' => 'lead-F1', 'tiktok_events' => ''));
	pg_assert_same(array(array('service' => 'meta_capi', 'event_id' => 'lead-F1'), array('service' => 'ga4_mp', 'event_id' => 'lead-F1')), $held, 'each service\'s row, none without an id');

	$again = pg_ad_conversion_session_events_add($held, array('meta_capi' => 'lead-F1'));
	pg_assert_same(2, count($again), 'a row already held is held once');

	$many = array();
	for ($i = 1; $i <= PG_AD_CONVERSION_SESSION_EVENTS_MAX + 5; $i++) {
		$many = pg_ad_conversion_session_events_add($many, array('ga4_mp' => 'reg-' . $i));
	}
	pg_assert_same(PG_AD_CONVERSION_SESSION_EVENTS_MAX, count($many), 'at most the limit');
	pg_assert_same('reg-' . (PG_AD_CONVERSION_SESSION_EVENTS_MAX + 5), $many[PG_AD_CONVERSION_SESSION_EVENTS_MAX - 1]['event_id'], 'the latest kept');
	pg_assert_same(array(), pg_ad_conversion_session_events_add('junk', array()), 'a damaged session value');
	pg_assert_same(array(array('service' => 'ga4_mp', 'event_id' => 'reg-1')), pg_ad_conversion_session_events_add(array(array('service' => 'ga4_mp', 'event_id' => 'reg-1'), 'x', array('service' => 1)), array()), 'a damaged entry dropped');

	$module = ad_conversions_test_source('includes/fn/ad_conversions.php');
	$write = substr($module, strpos($module, 'function pg_ad_conversion_visitor_write('), 2000);
	pg_assert_contains('pg_ad_conversion_session_events_add(', $write, 'an event without an order is held in the session');
	$start = strpos($module, 'function pg_ad_conversion_consent_changed(');
	$changed = substr($module, $start, strpos($module, 'function pg_ad_conversion_sender(') - $start);
	pg_assert_contains('PG_AD_CONVERSION_SESSION_EVENTS', $changed, 'a refusal reads the held events');
	pg_assert_contains('order_id = 0 AND service = ? AND event_id = ?', $changed, 'found by their own key, never another visitor\'s');
}

// A marketplace order is never sent; a counter sale never from the site's
// checkout (its own path below).
function test_ad_conversions_marketplace_order()
{
	pg_assert_false(pg_ad_conversion_order_sendable('marketplace'), 'marketplace');
	pg_assert_false(pg_ad_conversion_order_sendable('local'), 'counter sale not through the checkout path');
	pg_assert_true(pg_ad_conversion_order_sendable('online'), 'site order');
	pg_assert_true(pg_ad_conversion_order_sendable(''), 'a site without the type column');
	pg_assert_true(pg_ad_conversion_order_sendable(null), 'no type read');
}

// The ids kept for each service, from the visitor's cookies.
function test_ad_conversions_ids_per_service()
{
	$cookies = array('_fbp' => 'fb.1.1700000000.123', '_fbc' => 'fb.1.1700000000.AbC', '_ga' => 'GA1.1.111.222', '_ttp' => 'tt-ABC', 'other' => 'x');

	pg_assert_same(array('fbp' => 'fb.1.1700000000.123', 'fbc' => 'fb.1.1700000000.AbC', 'ip' => '203.0.113.5', 'user_agent' => 'Agent'), pg_ad_conversion_ids_for('meta_capi', $cookies, '203.0.113.5', 'Agent'), 'Meta');
	pg_assert_same(array('client_id' => '111.222', 'ip' => '203.0.113.5', 'user_agent' => 'Agent'), pg_ad_conversion_ids_for('ga4_mp', $cookies, '203.0.113.5', 'Agent'), 'GA4');
	pg_assert_same(array('ttp' => 'tt-ABC', 'ip' => '203.0.113.5', 'user_agent' => 'Agent'), pg_ad_conversion_ids_for('tiktok_events', $cookies, '203.0.113.5', 'Agent'), 'TikTok');
	pg_assert_same(array('ip' => '', 'user_agent' => ''), pg_ad_conversion_ids_for('meta_capi', array('_fbp' => array('x'), '_fbc' => "a\nb"), '', ''), 'unreadable cookies left out');
	pg_assert_same('', pg_ad_conversion_ga_client_id('GA1.2'), 'a short _ga');
	pg_assert_same('5.6', pg_ad_conversion_ga_client_id('GA1.3.5.6'), 'any domain depth');
}

// At the payment step a consenting buyer gets a status 0 row per connected
// service that takes the purchase; without consent none, and a row kept
// earlier loses its ids.
function test_ad_conversions_payment_step_plan()
{
	$settings = array(
		'meta_capi' => ad_conversions_test_settings(),
		'ga4_mp' => ad_conversions_test_settings(array('person_notice_off' => true)),
		'tiktok_events' => ad_conversions_test_settings(array('events' => array())),
	);

	pg_assert_same(array('meta_capi' => 'keep', 'ga4_mp' => 'keep'), pg_ad_conversion_payment_step_plan(true, array('marketing' => true), $settings), 'notice on, yes');
	pg_assert_same(array('meta_capi' => 'withdraw', 'ga4_mp' => 'withdraw'), pg_ad_conversion_payment_step_plan(true, array('marketing' => false), $settings), 'notice on, no');
	pg_assert_same(array('meta_capi' => 'withdraw', 'ga4_mp' => 'keep'), pg_ad_conversion_payment_step_plan(false, array(), $settings), 'notice off: the box decides');
	pg_assert_same(array(), pg_ad_conversion_payment_step_plan(true, array('marketing' => true), array('meta_capi' => ad_conversions_test_settings(array('connected' => false)))), 'not connected');
}

// Completion queues what the payment step kept and never reads a cookie: a
// payment service's message completes the order with the rows as they are.
function test_ad_conversions_completion_plan()
{
	$settings = array(
		'meta_capi' => ad_conversions_test_settings(),
		'ga4_mp' => ad_conversions_test_settings(array('without_person' => array('purchase'))),
		'tiktok_events' => ad_conversions_test_settings(),
	);

	$_COOKIE['_fbp'] = 'fb.1.1.999';

	$rows = array('meta_capi' => array('status' => '0', 'person' => '1'));

	pg_assert_same(array('meta_capi' => 'due', 'ga4_mp' => 'insert'), pg_ad_conversion_completion_plan($rows, $settings), 'kept row due, a row without the person where the setting asks');

	$rows = array('meta_capi' => array('status' => '0', 'person' => '0'), 'ga4_mp' => array('status' => '0', 'person' => '0'));

	pg_assert_same(array('meta_capi' => 'give_up', 'ga4_mp' => 'due'), pg_ad_conversion_completion_plan($rows, $settings), 'consent taken back: given up, or due without the person');

	unset($_COOKIE['_fbp']);

	$module = ad_conversions_test_source('includes/fn/ad_conversions.php');
	$start = strpos($module, 'function pg_ad_conversion_order_completed(');
	$end = strpos($module, "\n}\n", $start);
	pg_assert_true(($start !== false) && ($end !== false), 'completion found');
	pg_assert_false(strpos(substr($module, $start, $end - $start), '$_COOKIE') !== false, 'completion reads no cookie');
}

// A second completion: nothing is queued twice.
function test_ad_conversions_second_completion()
{
	$settings = array('meta_capi' => ad_conversions_test_settings(array('without_person' => array('purchase'))));

	pg_assert_same(array(), pg_ad_conversion_completion_plan(array('meta_capi' => array('status' => '1', 'person' => '1')), $settings), 'already due');
	pg_assert_same(array(), pg_ad_conversion_completion_plan(array('meta_capi' => array('status' => '2', 'person' => '0')), $settings), 'already sent');

	$sql = pg_ad_conversion_insert_sql();
	pg_assert_contains('INSERT IGNORE', $sql, 'the unique key holds a second row back');

	// The call sits after pg_order_complete()'s lock: only the request that
	// completed the order reaches it.
	$completion = ad_conversions_test_source('includes/fn/order_completion.php');
	$lock = strpos($completion, 'if (mysqli_affected_rows(db::$con) < 1) {');
	$call = strpos($completion, 'pg_ad_conversion_order_completed(');
	pg_assert_true(($lock !== false) && ($call !== false) && ($call > $lock), 'called after the lock');
}

// The purchase event: amounts turned into decimals only here, the e-mail and
// phone hashed, the ids only with the person.
function test_ad_conversions_purchase_event()
{
	$detail = pg_ad_conversion_purchase_detail(12345, 'TRY', 'R-77', 1700000000, array(
		array('product_name' => 'SKU-1', 'quantity' => '2', 'price' => '5000'),
		array('product_name' => 'SKU-2', 'quantity' => '1', 'price' => '2345'),
	));

	pg_assert_same(12345, $detail['value'], 'minor units kept');
	pg_assert_same(array(array('id' => 'SKU-1', 'quantity' => 2, 'price' => 5000), array('id' => 'SKU-2', 'quantity' => 1, 'price' => 2345)), $detail['contents'], 'contents');

	$row = array('event' => 'purchase', 'event_id' => 'R-77', 'person' => '1', 'ids' => json_encode(array('fbp' => 'fb.1', 'ip' => '203.0.113.5')), 'detail' => json_encode($detail));
	$order = array('billing_email_address' => ' Ali@Example.COM ', 'billing_phone_number' => '+90 (532) 111 22 33');
	$event = pg_ad_conversion_event($row, $order);

	pg_assert_same('purchase', $event['event'], 'name');
	pg_assert_same('R-77', $event['event_id'], 'event id');
	pg_assert_same('123.45', $event['value'], 'decimal in the body');
	pg_assert_same('50.00', $event['contents'][0]['price'], 'line price decimal');
	pg_assert_same(hash('sha256', 'ali@example.com'), $event['user']['email_sha256'], 'e-mail normalised and hashed');
	pg_assert_same(hash('sha256', '905321112233'), $event['user']['phone_sha256'], 'phone digits hashed');
	pg_assert_same('fb.1', $event['user']['fbp'], 'ids with the person');
	pg_assert_false(strpos(json_encode($event), 'example.com') !== false, 'no plain e-mail');

	$row['person'] = '0';
	pg_assert_same(array(), pg_ad_conversion_event($row, $order)['user'], 'without the person nothing about them');

	pg_assert_same('R-77', pg_ad_conversion_purchase_event_id('R-77'), 'the order reference');
	pg_assert_same(64, strlen(pg_ad_conversion_purchase_event_id(str_repeat('a', 80))), 'cut to the column');
	pg_assert_same('-0.05', pg_ad_conversion_decimal(-5), 'negative');
	pg_assert_same('', pg_ad_conversion_hash_email('not an address'), 'no hash of a non-address');
	pg_assert_same('', pg_ad_conversion_hash_phone('12'), 'no hash of too short a phone');
	pg_assert_same(hash('sha256', '905321112233'), pg_ad_conversion_hash_phone('00905321112233'), 'leading 00 dropped');
}

// A phone typed the local way gets the billing country's calling code (#13809).
function test_ad_conversions_phone_country()
{
	pg_assert_same('905321234567', pg_ad_conversion_phone_digits('0532 123 45 67', 'TR'), 'Turkish trunk 0 dropped, 90 added');
	pg_assert_same('905321234567', pg_ad_conversion_phone_digits('532 123 45 67', 'tr'), 'no trunk: 90 added');
	pg_assert_same('905321234567', pg_ad_conversion_phone_digits('90 532 123 45 67', 'TR'), 'already with 90: kept');
	pg_assert_same('905321234567', pg_ad_conversion_phone_digits('+90 (0532) 123 45 67', 'TR'), 'a trunk 0 after the code dropped');
	pg_assert_same('447911123456', pg_ad_conversion_phone_digits('+44 7911 123456', 'TR'), 'a + number keeps its own code');
	pg_assert_same('447911123456', pg_ad_conversion_phone_digits('0044 7911 123456', 'TR'), 'a 00 number keeps its own code');
	pg_assert_same('447911123456', pg_ad_conversion_phone_digits('07911 123456', 'GB'), 'British trunk 0');
	pg_assert_same('16505551212', pg_ad_conversion_phone_digits('(650)555-1212', 'US'), 'Meta\'s own example');
	pg_assert_same('16505551212', pg_ad_conversion_phone_digits('1 650 555 1212', 'US'), 'NANP trunk 1');
	pg_assert_same('390612345678', pg_ad_conversion_phone_digits('06 1234 5678', 'IT'), 'Italy keeps its leading 0');
	pg_assert_same('79161234567', pg_ad_conversion_phone_digits('8 916 123-45-67', 'RU'), 'Russian trunk 8');
	pg_assert_same('36301234567', pg_ad_conversion_phone_digits('06 30 123 4567', 'HU'), 'Hungarian trunk 06');
	pg_assert_same('05321234567', pg_ad_conversion_phone_digits('0532 123 45 67', ''), 'no country: as typed');
	pg_assert_same('05321234567', pg_ad_conversion_phone_digits('0532 123 45 67', 'Turkey'), 'not a code: as typed');
	pg_assert_same('', pg_ad_conversion_phone_digits('0 12', 'TR'), 'too short');
	pg_assert_same(hash('sha256', '905321234567'), pg_ad_conversion_hash_phone('0532 123 45 67', 'TR'), 'Meta hash with the code');

	$row = array('event' => 'purchase', 'event_id' => 'R-78', 'person' => '1', 'detail' => json_encode(array('value' => 100)));
	$order = array('billing_email_address' => 'a@example.com', 'billing_phone_number' => '0532 123 45 67', 'billing_country' => 'TR');
	pg_assert_same(hash('sha256', '905321234567'), pg_ad_conversion_event($row, $order)['user']['phone_sha256'], 'the event reads the billing country');
}

// What a send's outcome writes to the row.
function test_ad_conversions_after_attempt()
{
	$row = array('attempts' => '0');

	$done = pg_ad_conversion_after_attempt($row, array('ok' => true, 'status' => 200, 'error' => ''), 1000);
	pg_assert_same(2, $done['status'], 'sent');
	pg_assert_same(null, $done['ids'], 'ids dropped once sent');
	pg_assert_same(1000, $done['sent_at'], 'sent time');

	$retry = pg_ad_conversion_after_attempt($row, array('ok' => false, 'status' => 503, 'error' => 'busy'), 1000);
	pg_assert_same(1, $retry['status'], 'tried again');
	pg_assert_same(1060, $retry['next_attempt_at'], 'after the backoff');
	pg_assert_false(array_key_exists('ids', $retry), 'ids kept for the retry');

	$refused = pg_ad_conversion_after_attempt($row, array('ok' => false, 'status' => 400, 'error' => str_repeat('x', 600)), 1000);
	pg_assert_same(3, $refused['status'], 'a refused body is not tried again');
	pg_assert_same(null, $refused['ids'], 'ids dropped');
	pg_assert_same(500, strlen($refused['last_error']), 'error cut to the column');

	$last = pg_ad_conversion_after_attempt(array('attempts' => (string) (api_webhook_max_attempts() - 1)), array('ok' => false, 'status' => 0, 'error' => 'timeout'), 1000);
	pg_assert_same(3, $last['status'], 'given up after the last attempt');
}

// The sweep: thirty days, whatever the status.
function test_ad_conversions_sweep()
{
	$sql = pg_ad_conversion_sweep_sql(100 * 86400, 500);
	pg_assert_contains('DELETE FROM ad_conversion_events', $sql, 'deletes');
	pg_assert_contains('created_at < ' . (70 * 86400), $sql, 'thirty days back');
	pg_assert_false(strpos($sql, 'status') !== false, 'whatever the status');
	pg_assert_contains('LIMIT 500', $sql, 'in batches');
}

// The places outside the module.
function test_ad_conversions_wiring()
{
	pg_assert_contains("/includes/fn/ad_conversions.php'", ad_conversions_test_source('functions.php'), 'loaded with the modules');
	pg_assert_contains('pg_ad_conversion_payment_step(', ad_conversions_test_source('submit_order.php'), 'the payment step');
	pg_assert_contains('pg_ad_conversion_dispatch(', ad_conversions_test_source('job.php'), 'the general job');
	pg_assert_contains('pg_ad_conversion_consent_changed(', ad_conversions_test_source('consent_answer.php'), 'consent taken back');

	$migration = ad_conversions_test_source('includes/migrations/2026.11.0.php');
	pg_assert_contains('upgrade_2026_11_0_ad_conversion_events();', $migration, 'the step is called');
	pg_assert_contains("install_create_table('ad_conversion_events'", $migration, 'created with the helper');
	pg_assert_contains('UNIQUE KEY uniq_service_event (service, event_id)', $migration, 'the unique key');
	pg_assert_contains("'ad_conversion_events',", ad_conversions_test_source('install/index.php'), 'in get_tables()');

	$tables = pg_privacy_erase_tables();
	pg_assert_same(array('order_id' => 'order_ids', 'id' => 'ad_conversion_ids'), $tables['ad_conversion_events']['find'], 'erased by the person\'s orders and, for rows without one, by the hashed e-mail');
	pg_assert_same('delete', $tables['ad_conversion_events']['action'], 'deleted');
	pg_assert_true(isset(pg_privacy_export_sections()['ad_conversions']), 'exported');
}

// The choices every service page writes: only the events it offers, the
// purchase alone without the person, the forms only with Lead offered,
// counter sales off unless switched on.
function test_ad_conversions_choices_merge()
{
	$all = pg_ad_conversion_all_events();
	pg_assert_same(array('purchase', 'refund', 'add_to_cart', 'begin_checkout', 'complete_registration', 'lead'), $all, 'the six events in page order');

	$merged = pg_ad_conversion_choices_merge(array('purchase', 'lead', 'add_to_cart'), array(
		'events' => array('lead', 'refund', 'purchase', 'evil'),
		'without_person' => array('purchase', 'lead'),
		'lead_forms' => array('12', 'x', 4),
		'person_notice_off' => '1',
		'counter_sales' => '1',
	));
	pg_assert_same(array('purchase', 'lead'), $merged['events'], 'offered only, in page order');
	pg_assert_same(array('purchase'), $merged['without_person'], 'only the purchase goes without the person');
	pg_assert_same(array(12, 4), $merged['lead_forms'], 'forms as page ids');
	pg_assert_true($merged['person_notice_off'], 'the box');
	pg_assert_true($merged['counter_sales'], 'counter sales on');

	$none = pg_ad_conversion_choices_merge(array('purchase'), array('lead_forms' => array(5)));
	pg_assert_same(array(), $none['events'], 'nothing ticked');
	pg_assert_same(array(), $none['lead_forms'], 'no Lead offered, no forms kept');
	pg_assert_false($none['counter_sales'], 'counter sales off by default');

	$old = pg_ad_conversion_settings_parse('{"connected":true,"events":["purchase","refund"]}');
	pg_assert_false($old['counter_sales'], 'a row saved before the switch sends no counter sale');
	pg_assert_same(array('purchase', 'refund'), $old['events'], 'and keeps its events');
}

// Counter sales: only to a connected service with the purchase ticked and
// the switch on; the row is due at once, with no ids and no person.
function test_ad_conversions_counter_sale_rows()
{
	$settings = array(
		'meta_capi' => ad_conversions_test_settings(array('counter_sales' => true)),
		'ga4_mp' => ad_conversions_test_settings(array('counter_sales' => true)),
		'tiktok_events' => ad_conversions_test_settings(array('counter_sales' => true, 'events' => array('lead'))),
		'other' => ad_conversions_test_settings(array('counter_sales' => true, 'connected' => false)),
	);
	pg_assert_same(array('ga4_mp'), pg_ad_conversion_counter_sale_plan($settings), 'switch on, purchase ticked, connected; never Meta');
	pg_assert_same(array(), pg_ad_conversion_counter_sale_plan(array('ga4_mp' => ad_conversions_test_settings())), 'switch off: nothing, as before');

	$detail = pg_ad_conversion_purchase_detail(12550, 'TRY', '1042', 1763600000, array(array('product_name' => 'SKU-1', 'quantity' => 2, 'price' => 5000)));
	$rows = pg_ad_conversion_counter_sale_rows(array('meta_capi', 'ga4_mp'), 77, 'R7K2Q9', $detail, 1763600000);
	pg_assert_same(2, count($rows), 'one row per service');
	pg_assert_same(array('meta_capi', 'purchase', 77, 'R7K2Q9'), array_slice($rows[0], 0, 4), 'a purchase with the order reference');
	pg_assert_same(null, $rows[0][4], 'no ids');
	pg_assert_same(0, $rows[0][6], 'no person');
	pg_assert_same(1, $rows[0][7], 'due at once');
	pg_assert_true(json_decode($rows[0][5], true)['counter_sale'], 'marked as a counter sale');
	pg_assert_same(array(), pg_ad_conversion_counter_sale_rows(array('meta_capi'), 77, '', $detail, 1), 'no reference, no row');

	// Whatever a row says, a counter sale is built without the person.
	$row = array('event' => 'purchase', 'event_id' => 'R7K2Q9', 'person' => 1, 'ids' => json_encode(array('fbp' => 'fb.1.2.3', 'fbclid' => 'x', 'ip' => '203.0.113.9')), 'detail' => $rows[0][5]);
	$event = pg_ad_conversion_event($row, array('billing_email_address' => 'buyer@example.com', 'billing_phone_number' => '+90 532 111 22 33'));
	pg_assert_same(array(), $event['user'], 'no e-mail, phone, browser or click id');
	pg_assert_true($event['counter_sale'], 'the sender is told');
	pg_assert_same('125.50', $event['value'], 'the amount goes');

	$site = pg_ad_conversion_event(array('event' => 'purchase', 'person' => 0, 'detail' => json_encode($detail)), array());
	pg_assert_false($site['counter_sale'], 'a site purchase is not a counter sale');
}

// The till's completion queues the counter sale, after its claim.
function test_ad_conversions_counter_sale_place()
{
	$local = ad_conversions_test_source('includes/fn/local_order.php');
	$claim = strpos($local, 'if (mysqli_affected_rows(db::$con) !== 1) {');
	$call = strpos($local, 'pg_ad_conversion_counter_sale_completed($order_id, (int) $totals[\'gross\'], $order_number);');
	pg_assert_true($call !== false, 'pg_local_order_complete() queues it');
	pg_assert_true(($claim !== false) && ($call > $claim), 'after the claim, so a second completion never reaches it');

	$module = ad_conversions_test_source('includes/fn/ad_conversions.php');
	$body = substr($module, (int) strpos($module, 'function pg_ad_conversion_counter_sale_completed('), 2000);
	pg_assert_contains("!== 'local'", $body, 'only a counter sale');
	pg_assert_false(strpos($body, '$_COOKIE') !== false || strpos($body, 'ad_click_ids') !== false, 'no cookie or click id read');
}

// An order priced in its market's currency (orders.charged_currency) keeps its
// amounts in that currency: the purchase and begin checkout carry its code,
// never the base one beside the market's figures.
function test_ad_conversions_order_currency()
{
	pg_assert_same('EUR', pg_ad_conversion_order_currency(array('charged_currency' => 'EUR'), 'TRY'), 'a market order in euros');
	pg_assert_same('EUR', pg_ad_conversion_order_currency(array('charged_currency' => 'eur '), 'TRY'), 'the code as stored, tidied');
	pg_assert_same('TRY', pg_ad_conversion_order_currency(array('charged_currency' => ''), 'TRY'), 'a base order');
	pg_assert_same('TRY', pg_ad_conversion_order_currency(array(), 'TRY'), 'a site without the column');

	$module = ad_conversions_test_source('includes/fn/ad_conversions.php');

	foreach (array('pg_ad_conversion_order_completed', 'pg_ad_conversion_counter_sale_completed', 'pg_ad_conversion_begin_checkout') as $name) {
		$start = strpos($module, 'function ' . $name . '(');
		$end = strpos($module, "\n}\n", (int) $start);
		$body = substr($module, (int) $start, (int) $end - (int) $start);

		pg_assert_contains('pg_ad_conversion_order_currency($order', $body, $name . ' reads the order\'s currency');
		// The base code is only the fallback of an order without one.
		pg_assert_false(strpos($body, "BASE_CURRENCY_CODE : '', ") !== false, $name . ' does not label the order with the base currency');
	}

	$start = strpos($module, 'function pg_ad_conversion_order_row(');
	pg_assert_contains('charged_currency', substr($module, (int) $start, 900), 'the order row reads charged_currency');
}

// A row the payment step kept for a service that was disconnected, or whose
// Purchase switch was turned off, before the order completed is given up at
// completion, so the buyer's ids are dropped instead of waiting for the
// 30-day sweep.
function test_ad_conversions_completion_service_gone()
{
	$rows = array(
		'meta_capi' => array('status' => '0', 'person' => '1'),
		'ga4_mp' => array('status' => '0', 'person' => '1'),
		'tiktok_events' => array('status' => '2', 'person' => '1'),
	);
	$settings = array(
		'meta_capi' => pg_ad_conversion_settings_parse(''),
		'ga4_mp' => ad_conversions_test_settings(array('events' => array('add_to_cart'))),
		'tiktok_events' => pg_ad_conversion_settings_parse(''),
	);

	pg_assert_same(array('meta_capi' => 'stopped', 'ga4_mp' => 'stopped'), pg_ad_conversion_completion_plan($rows, $settings), 'disconnected, or Purchase off: given up; a sent row left');
	pg_assert_same(array(), pg_ad_conversion_completion_plan(array(), $settings), 'no row: nothing written');
}
