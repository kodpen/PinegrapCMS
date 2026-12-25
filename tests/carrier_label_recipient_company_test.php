<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the company on a carrier label's request body: Shippo in its
 * own field, Basit Kargo and Aras beside the person in their one name
 * field, the length each is sent, and a company that names nobody new.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('shippo', 'basitkargo', 'aras', 'sendcloud', 'geliver', 'kargonomi') as $carrier_label_recipient_company_driver) {
	pg_label_load($carrier_label_recipient_company_driver);
}

function carrier_label_recipient_company_test_shipment($company, $first_name = 'Ayşe', $last_name = 'Yılmaz', $return = false)
{
	return pg_shipment_label_shipment(
		array('order_number' => '1001', 'currency' => 'TRY'),
		array('first_name' => $first_name, 'last_name' => $last_name, 'company' => $company, 'address_1' => 'Depo Sokak 5', 'city' => 'Kadıköy', 'state' => 'İstanbul', 'zip_code' => '34710', 'country' => 'TR', 'phone_number' => '05321234567'),
		array(array('product_name' => 'Chair', 'quantity' => 1)),
		'',
		$return
	);
}

function carrier_label_recipient_company_test_shippo($shipment)
{
	return pg_label_shippo_shipment_body($shipment, array('sender_name' => 'Shop', 'sender_country' => 'DE'))['address_to'];
}

function carrier_label_recipient_company_test_basitkargo($shipment)
{
	return pg_label_basitkargo_order_body($shipment, array(), 'ECONOMIC')['client']['name'];
}

function carrier_label_recipient_company_test_aras($shipment)
{
	return pg_label_aras_order($shipment, array('username' => 'u', 'password' => 'p'), '1001123456')['ReceiverName'];
}

function test_carrier_label_recipient_company_is_sent()
{
	foreach (array(false, true) as $return) {
		$shipment = carrier_label_recipient_company_test_shipment('Örnek Ofis Ltd. Şti.', 'Ayşe', 'Yılmaz', $return);
		$to = carrier_label_recipient_company_test_shippo($shipment);

		pg_assert_same('Ayşe Yılmaz', $to['name'], 'Shippo, the person');
		pg_assert_same('Örnek Ofis Ltd. Şti.', isset($to['company']) ? $to['company'] : null, 'Shippo, the company');
		pg_assert_same('Ayşe Yılmaz - Örnek Ofis Ltd. Şti.', carrier_label_recipient_company_test_basitkargo($shipment), 'Basit Kargo');
	}

	// Aras makes no return labels.
	pg_assert_same('Ayşe Yılmaz - Örnek Ofis Ltd. Şti.', carrier_label_recipient_company_test_aras(carrier_label_recipient_company_test_shipment('Örnek Ofis Ltd. Şti.')), 'Aras');
}

// Empty, nobody named, or the person's name again, in any letter case.
function test_carrier_label_recipient_company_is_not_said_twice()
{
	$cases = array(
		array(carrier_label_recipient_company_test_shipment(''), 'Ayşe Yılmaz'),
		array(carrier_label_recipient_company_test_shipment('Ayşe Yılmaz'), 'Ayşe Yılmaz'),
		array(carrier_label_recipient_company_test_shipment(' AYŞE YILMAZ '), 'Ayşe Yılmaz'),
		array(carrier_label_recipient_company_test_shipment('Örnek Ofis', '', ''), 'Örnek Ofis'),
	);

	foreach ($cases as $index => $case) {
		list($shipment, $name) = $case;
		$to = carrier_label_recipient_company_test_shippo($shipment);

		pg_assert_same($name, $to['name'], 'Shippo ' . $index);
		pg_assert_false(isset($to['company']), 'Shippo, no company field ' . $index);
		pg_assert_same($name, carrier_label_recipient_company_test_basitkargo($shipment), 'Basit Kargo ' . $index);
		pg_assert_same($name, carrier_label_recipient_company_test_aras($shipment), 'Aras ' . $index);
		pg_assert_false(isset(pg_label_sendcloud_recipient_address($shipment['recipient'])['company_name']), 'Sendcloud ' . $index);
		pg_assert_same($name, pg_label_geliver_shipment_body($shipment, array('mode' => 'test'))['recipientAddress']['name'], 'Geliver ' . $index);
		pg_assert_same($name, pg_label_kargonomi_shipment_body($shipment, array('warehouse_id' => '1'), 34, 1)['shipment']['buyer_name'], 'Kargonomi ' . $index);
	}
}

function test_carrier_label_recipient_company_is_what_a_limit_cuts()
{
	// FedEx, one of Shippo's carriers, takes 35 characters of a company.
	$long = carrier_label_recipient_company_test_shipment(str_repeat('ş', 50));
	$to = carrier_label_recipient_company_test_shippo($long);
	pg_assert_same(str_repeat('ş', 35), isset($to['company']) ? $to['company'] : null, 'Shippo');
	pg_assert_same('Ayşe Yılmaz - ' . str_repeat('ş', 50), carrier_label_recipient_company_test_basitkargo($long), 'Basit Kargo takes it whole');

	// The longest names an order holds: 50 letters each.
	$shipment = carrier_label_recipient_company_test_shipment(str_repeat('ş', 50), str_repeat('ö', 50), str_repeat('ü', 30));
	pg_assert_same(str_repeat('ö', 50) . ' ' . str_repeat('ü', 30) . ' - ' . str_repeat('ş', 16), carrier_label_recipient_company_test_aras($shipment), 'Aras, 100 characters');

	$person = str_repeat('ö', 50) . ' ' . str_repeat('ü', 50);
	$shipment = carrier_label_recipient_company_test_shipment('Acme', str_repeat('ö', 50), str_repeat('ü', 50));
	pg_assert_same($person, carrier_label_recipient_company_test_aras($shipment), 'Aras, the person whole');
	pg_assert_same($person . ' - Acme', carrier_label_recipient_company_test_basitkargo($shipment), 'Basit Kargo');
}
