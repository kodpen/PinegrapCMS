<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mail-merge field ^^recipient_names^^ of the "Order Shipped"
 * and "Order Delivered" e-mails (includes/fn/shipping.php): whom it names,
 * when it is empty, and that a buyer's own text does no harm in an HTML
 * mail, a plain one or a subject.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');

function shipment_recipient_names_test_address($id, $first = '', $last = '', $company = '', $ship_to = '')
{
	return array('id' => (string) $id, 'first_name' => $first, 'last_name' => $last, 'company' => $company, 'ship_to_name' => $ship_to);
}

function shipment_recipient_names_test_merge($content, $names, $format)
{
	return replace_variables(array('content' => $content, 'fields' => pg_shipment_merge_fields(array(), $names), 'format' => $format));
}

function test_shipment_recipient_name_of_one_address()
{
	$cases = array(
		array('Ava Miller', array('Ava', 'Miller', 'Miller LLC', 'Mum'), 'the person first'),
		array('Ava', array(' Ava ', '', 'Miller LLC', 'Mum'), 'one half of a name is a name'),
		array('Miller LLC', array('', ' ', 'Miller LLC', 'Mum'), 'no person: the company'),
		array('Mum', array('', '', '', 'Mum'), 'neither: what the buyer called the address'),
		array('', array('', '', '', ''), 'nothing typed'),
		array('Ava Bcc: x@example.com', array("Ava\r\nBcc:", "x@example.com\0", '', ''), 'no line break or control character'),
		array('Ava Miller', array("Ava\xE2\x80\xA8", "\tMiller", '', ''), 'nor a Unicode line separator'),
		array('Şule Iğdır', array('Şule', 'Iğdır', '', ''), 'letters outside ASCII stay'),
	);

	foreach ($cases as $case) {
		$name = pg_shipment_recipient_name(shipment_recipient_names_test_address(1, $case[1][0], $case[1][1], $case[1][2], $case[1][3]));
		pg_assert_same($case[0], $name, $case[2]);
	}

	pg_assert_same('', pg_shipment_recipient_name(array()), 'a row without the columns');
	pg_assert_same('Miller', pg_shipment_recipient_name(array('first_name' => "\xFF", 'last_name' => 'Miller')), 'bytes that are no text are left out');
}

function test_shipment_recipient_names_text()
{
	$addresses = array(
		shipment_recipient_names_test_address(11, 'Ava', 'Miller'),
		shipment_recipient_names_test_address(12, '', '', 'Acme, Inc.'),
		shipment_recipient_names_test_address(13, 'Ava', 'Miller'),
		shipment_recipient_names_test_address(14, '', '', '', ''),
	);

	pg_assert_same('Ava Miller', pg_shipment_recipient_names_text($addresses, array(11), array(11, 12, 13)), 'the e-mail of one address names that one');
	pg_assert_same('Acme, Inc., Ava Miller', pg_shipment_recipient_names_text($addresses, array('13', '12'), array(11, 12, 13)), 'of several: all, in the order of the order page');
	pg_assert_same('Ava Miller, Acme, Inc., Ava Miller', pg_shipment_recipient_names_text($addresses, array(11, 12, 13), array()), 'two of one name stay two; more than one mailed address is enough');
	pg_assert_same('', pg_shipment_recipient_names_text($addresses, array(11), array(11)), 'the others get nothing: one address');
	pg_assert_same('Ava Miller', pg_shipment_recipient_names_text($addresses, array(11), array(12)), 'the mailed address counts by itself');
	pg_assert_same('', pg_shipment_recipient_names_text(array($addresses[0]), array(11, 11), array(11)), 'an order with one address');
	pg_assert_same('Ava Miller', pg_shipment_recipient_names_text($addresses, array(11, 14), array()), 'an address without any name adds no empty place');
	pg_assert_same('', pg_shipment_recipient_names_text(array(), array(11), array(11, 12)), 'addresses that are gone');

	$thirty = array();

	for ($i = 1; $i <= 30; $i++) {
		$thirty[] = shipment_recipient_names_test_address($i, 'Recipient', 'With A Long Surname ' . $i);
	}

	$names = explode(', ', pg_shipment_recipient_names_text($thirty, range(1, 30), array()));
	pg_assert_same(array(30, 'Recipient With A Long Surname 30'), array(count($names), $names[29]), 'thirty at once, nothing cut off');
}

function test_shipment_addresses_that_get_something()
{
	$lines = array(
		array('id' => '1', 'ship_to_id' => '11'), array('id' => '2', 'ship_to_id' => '11'),
		array('id' => '3', 'ship_to_id' => '12'), array('id' => '4', 'ship_to_id' => '13'),
		array('id' => '5', 'ship_to_id' => '14'), array('id' => '6', 'ship_to_id' => '0'),
		array('id' => '7', 'ship_to_id' => '15'),
	);
	$read = function (array $line) {
		return pg_units_to_send(array('type' => 'online', 'order_date' => 1000), array($line + array('id' => 1)), 1000, 60)[1];
	};
	$units = array(
		1 => $read(array('quantity' => 2, 'refunded' => 2)),
		2 => $read(array('quantity' => 1)),
		3 => $read(array('quantity' => 2, 'refunded' => 2)),
		4 => $read(array('quantity' => 1, 'tracked' => true, 'refunded' => 1, 'returned' => 1)),
		6 => $read(array('quantity' => 1)),
		7 => $read(array('quantity' => 0)),
	);

	pg_assert_same(array(11, 13), pg_shipment_sent_addresses($lines, $units),
		'one unit left is enough; all given back before sending, saved for later (no units), nothing ordered and no address do not count; a parcel that came back had been sent');

	$old = pg_units_to_send(array('type' => 'online', 'order_date' => 1000), array(array('id' => 1, 'quantity' => 1)), 1000 + 400 * 86400, 60);
	pg_assert_same(array(11), pg_shipment_sent_addresses(array($lines[0]), $old), 'an old order with nothing recorded still counts its addresses');
}

function test_shipment_recipient_names_field_is_always_there()
{
	pg_assert_same(array('name' => 'recipient_names', 'data' => ''), pg_shipment_merge_fields(array())[3], 'empty, not missing');
	pg_assert_same('Ava Miller', array_column(pg_shipment_merge_fields(array(), 'Ava Miller'), 'data', 'name')['recipient_names']);

	$line = 'Sent.[[ For: ^^recipient_names^^.|| Thank you.]]';
	pg_assert_same('Sent. For: Ava Miller.', shipment_recipient_names_test_merge($line, 'Ava Miller', 'plain_text'));
	pg_assert_same('Sent. Thank you.', shipment_recipient_names_test_merge($line, '', 'plain_text'), 'the else part');
}

function test_shipment_recipient_names_are_the_buyers_own_text()
{
	$name = pg_shipment_recipient_name(array('first_name' => '<script>alert(1)</script>', 'last_name' => 'O\'Neil & Sons "Ltd"'));
	$html = shipment_recipient_names_test_merge('<p>^^recipient_names^^</p>', $name, 'html');

	pg_assert_same(false, strpos($html, '<script'), 'no markup of a name in an HTML mail');
	pg_assert_contains('&lt;script&gt;', $html);
	pg_assert_same('For ' . $name, shipment_recipient_names_test_merge('For ^^recipient_names^^', $name, 'plain_text'), 'as typed in a plain one');

	$subject = shipment_recipient_names_test_merge('For ^^recipient_names^^', pg_shipment_recipient_name(array('first_name' => "Ava\r\nBcc: x@example.com")), 'plain_text');
	pg_assert_same(0, preg_match('/[\r\n]/', $subject), 'one line in a subject');

	foreach (array('^^tracking_url^^', '[[a||b]]', '^^recipient_names^^') as $typed) {
		pg_assert_same('For ' . $typed . '.', shipment_recipient_names_test_merge('For ^^recipient_names^^.', $typed, 'plain_text'), 'a name is not read as a field: ' . $typed);
	}
}

// The values every receiver of the event gets, a webhook too, name no person;
// a flow gets the names from pg_event_workspace_payload().
function test_shipment_recipient_names_stay_out_of_the_webhook()
{
	pg_assert_same(array('tracking_numbers_text', 'carrier_name', 'tracking_url'), array_keys(pg_shipment_event_values(pg_shipment_merge_fields(array(), 'Ava Miller'))));
	pg_assert_same(false, strpos(json_encode(pg_shipment_event_values(pg_shipment_merge_fields(array(), 'Ava Miller'))), 'Ava'));
}

function test_shipment_mail_fields_are_listed_on_the_profile_form()
{
	foreach (array('order_shipped', 'order_delivered') as $action) {
		$rows = pg_email_campaign_profile_action_rows($action);
		pg_assert_same(array('show', '', 'show'), array($rows['shipment_fields'], $rows['subscription_fields'], $rows['standard_schedule']), $action);
	}

	pg_assert_same('', pg_email_campaign_profile_action_rows('order_completed')['shipment_fields'], 'another order action has none of them');

	$sent = array_merge(array('order_number'), array_column(pg_shipment_merge_fields(array()), 'name'), array('pickup_place'));
	pg_assert_same($sent, array_keys(pg_email_campaign_profile_shipment_fields()), 'the form lists the fields the mails fill in');
}
