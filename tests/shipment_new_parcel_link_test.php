<?php
/**
 * Pinegrap - tests: the parcel a shipping notice links to when a second one
 * is added to an address that already had one.
 */

if (!defined('PG_TEST_RUNNER')) {
	exit(1);
}

function shipment_new_parcel_link_test_url($new, $views = null)
{
	$views = $views ?: array(
		array('number' => 'AB1', 'carrier_name' => 'DHL', 'url' => 'https://example.com/ab1'),
		array('number' => 'AB2', 'carrier_name' => 'UPS', 'url' => 'https://example.com/ab2'),
		array('number' => 'AB3', 'carrier_name' => '', 'url' => ''),
	);

	return array_column(pg_shipment_merge_fields($views, '', $new), 'data', 'name');
}

function test_shipment_notice_links_to_the_parcel_it_is_about()
{
	$fields = shipment_new_parcel_link_test_url(array('AB2'));

	pg_assert_same('https://example.com/ab2', $fields['tracking_url'], 'the new parcel, not the one already told');
	pg_assert_same('AB1, AB2, AB3', $fields['tracking_numbers'], 'every number is still named');
	pg_assert_same('https://example.com/ab2', shipment_new_parcel_link_test_url(array(' ab2 '))['tracking_url'], 'however it was typed');
	pg_assert_same('https://example.com/ab1', shipment_new_parcel_link_test_url(array('AB1', 'AB2'))['tracking_url'], 'two new ones: the first');
	pg_assert_same('https://example.com/ab1', shipment_new_parcel_link_test_url(array())['tracking_url'], 'nothing new: the first parcel');
	pg_assert_same('', shipment_new_parcel_link_test_url(array('AB3'))['tracking_url'], 'a new parcel without a link lends no other parcel\'s');
}

// The text and WhatsApp messages take the first of the numbers they are handed.
function test_shipment_text_links_to_the_first_number_it_is_handed()
{
	$source = 'define(\'PG_FUNCTIONS_DIR\', ' . var_export(dirname(__DIR__) . '/pinegrap', true) . ');' . "\n"
		. pg_test_function_source('pg_sms_order_shipped_fields') . <<<'PHP'

function pg_shipment_methods($ids) { return array(7 => ''); }
function pg_shipping_default_carrier() { return ''; }
function pg_shipment_rows($id) { return array(array('number' => 'AB1'), array('number' => 'AB2'), array('number' => 'AB9')); }
function pg_shipment_view($row, $method, $default) {
	return array('number' => $row['number'], 'carrier_name' => 'Carrier ' . $row['number'], 'url' => 'https://example.com/' . $row['number']);
}
echo json_encode(array(
	pg_sms_order_shipped_fields(7, array('ab2', 'AB1')),
	pg_sms_order_shipped_fields(7, array('AB1', 'AB2'))['tracking_url'],
	pg_sms_order_shipped_fields(7, array('GONE', 'AB2'))['tracking_url'],
	pg_sms_order_shipped_fields(7, array()),
));
PHP;
	$run = pg_test_php_run($source);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('carrier' => 'Carrier AB2', 'tracking_number' => 'AB1, AB2', 'tracking_url' => 'https://example.com/AB2'), $run[0], 'the new one first, both named');
	pg_assert_same('https://example.com/AB1', $run[1]);
	pg_assert_same('https://example.com/AB2', $run[2], 'a number the address does not have is passed over');
	pg_assert_same(array('carrier' => '', 'tracking_number' => '', 'tracking_url' => ''), $run[3]);
}

function test_shipment_notice_is_handed_the_new_numbers()
{
	$save = file_get_contents(dirname(__DIR__) . '/pinegrap/update_order.php');

	pg_assert_contains("pg_shipment_mail_fields(array((int) \$shipped_recipient['id']), \$new_numbers)", $save, 'the event');
	pg_assert_contains('pg_shipment_mail_fields($shipped_ids, $order_new_numbers)', $save, 'the e-mail');
	pg_assert_same(2, substr_count($save, "\$shipped_recipient['id'], \$told_numbers)"), 'the text and WhatsApp messages');
}

// A marketplace's second parcel: the event names it and links to it.
function test_shipment_event_of_a_marketplace_parcel_links_to_it()
{
	// pg_shipment_mail_fields() loads the module of returned parcels from here.
	$source = "define('PG_FUNCTIONS_DIR', " . var_export(dirname(__DIR__) . '/pinegrap', true) . ");\n";

	foreach (array('mp_order_apply_tracking', 'mp_order_tracking_announced', 'pg_shipment_mail_fields', 'pg_shipment_merge_fields', 'pg_shipment_event_values') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	$source .= <<<'PHP'

function e($text) { return $text; }
function db_value($sql) { return (strpos($sql, 'ship_date') !== false) ? '2026-12-01' : 7; }
function pg_shipment_number_clean($number) { return trim($number); }
function pg_shipment_record($order_id, $ship_to_id, $number) { return array('created' => true, 'number' => $number); }
function mp_order_tracking_method() {}
function pg_erp_auto_invoice() {}
function pg_shipment_api_parcels() { return array(); }
function pg_shipping_default_carrier() { return ''; }
function pg_shipment_methods($ids) { return array(7 => ''); }
function pg_shipment_rows($id) { return array(array('number' => 'AB1'), array('number' => 'AB2')); }
function pg_shipment_view($row, $method, $default) {
	return array('number' => $row['number'], 'carrier_name' => 'Carrier ' . $row['number'], 'url' => 'https://example.com/' . $row['number']);
}
function pg_shipment_recipient_names($ids) { return ''; }
function pg_shipment_still_to_come($ids) { return ''; }
function pg_announce($event, $payload) { $GLOBALS['told'][] = $payload; }
mp_order_apply_tracking(3, array('tracking' => array('number' => 'AB2')));
mp_order_apply_tracking(3, array('tracking' => array('number' => 'AB1')));
echo json_encode($GLOBALS['told']);
PHP;
	$told = pg_test_php_run($source);

	if ($told === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array('AB2'), $told[0]['tracking_numbers']);
	pg_assert_same('https://example.com/AB2', $told[0]['tracking_url'], 'the parcel announced, not the first one');
	pg_assert_same('AB1, AB2', $told[0]['tracking_numbers_text'], 'every number is still named');
	pg_assert_same('https://example.com/AB1', $told[1]['tracking_url']);
}

function test_shipment_event_of_shipworks_is_handed_its_number()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/shipworks.php');

	pg_assert_contains("pg_shipment_mail_fields(array((int) \$ship_to_id), array(\$recorded['number']))", $source);
}
