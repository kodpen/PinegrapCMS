<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a company as the customer: its name stands beside the person's
 * on a carrier label and on the panel's returns, and the classic express
 * order page asks its tax number and tax office.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function company_buys_test_recipient($company)
{
	$shipment = pg_shipment_label_shipment(
		array('order_number' => '1001'),
		array('first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'company' => $company, 'address_1' => 'Depo Sokak 5', 'city' => 'Kadıköy', 'state' => 'İstanbul', 'zip_code' => '34710', 'country' => 'TR', 'phone_number' => '05321234567'),
		array(array('product_name' => 'Chair', 'quantity' => 100))
	);

	return $shipment;
}

function test_company_buys_label_recipient_carries_the_company()
{
	pg_assert_same('Örnek Ofis Ltd. Şti.', company_buys_test_recipient(' Örnek Ofis Ltd. Şti. ')['recipient']['company']);
	pg_assert_same('Ayşe Yılmaz', company_buys_test_recipient('Örnek Ofis Ltd. Şti.')['recipient']['name'], 'the person stays the name');
	pg_assert_same('', company_buys_test_recipient('')['recipient']['company'], 'a person');

	$alone = pg_shipment_label_shipment(array(), array('company' => 'Acme'), array());
	pg_assert_same('Acme', $alone['recipient']['name'], 'nobody named');
	pg_assert_same('', $alone['recipient']['company'], 'not written twice');
}

function test_company_buys_label_name_for_a_carrier_with_one_name_field()
{
	pg_assert_same('Ayşe Yılmaz - Acme', pg_label_recipient_name(array('name' => 'Ayşe Yılmaz', 'company' => 'Acme'), 100));
	pg_assert_same('Ayşe Yılmaz', pg_label_recipient_name(array('name' => 'Ayşe Yılmaz'), 100), 'no company key');
	pg_assert_same('Acme', pg_label_recipient_name(array('name' => '', 'company' => 'Acme'), 100));
	pg_assert_same('Ayşe Yılmaz - Şir', pg_label_recipient_name(array('name' => 'Ayşe Yılmaz', 'company' => 'Şirket'), 17), 'cut on a character, the person first');
	pg_assert_same('', pg_label_recipient_name(null, 100));
}

function test_company_buys_drivers_send_the_company()
{
	foreach (array('sendcloud', 'geliver', 'kargonomi') as $driver) {
		pg_label_load($driver);
	}

	$shipment = company_buys_test_recipient('Örnek Ofis');

	$address = pg_label_sendcloud_recipient_address($shipment['recipient']);
	pg_assert_same('Ayşe Yılmaz', $address['name']);
	pg_assert_same('Örnek Ofis', $address['company_name']);
	pg_assert_false(isset(pg_label_sendcloud_recipient_address(company_buys_test_recipient('')['recipient'])['company_name']), 'left out for a person');

	pg_assert_same('Ayşe Yılmaz - Örnek Ofis', pg_label_geliver_shipment_body($shipment, array('mode' => 'test'))['recipientAddress']['name']);
	pg_assert_same('Ayşe Yılmaz - Örnek Ofis', pg_label_kargonomi_shipment_body($shipment, array('warehouse_id' => '1'), 34, 1)['shipment']['buyer_name']);
}

function test_company_buys_returns_name_the_company()
{
	$order = array('billing_first_name' => 'Mehmet', 'billing_last_name' => 'Kaya', 'billing_company' => 'Örnek Ofis');

	pg_assert_same('Mehmet Kaya · Örnek Ofis', pg_return_customer_name($order));
	pg_assert_same('Mehmet Kaya', pg_return_customer_name(array('billing_company' => ' ') + $order));
	pg_assert_same('Örnek Ofis', pg_return_customer_name(array('billing_company' => 'Örnek Ofis')));
	pg_assert_same('', pg_return_customer_name(null), 'a deleted order');

	foreach (array('add_return.php', 'view_return.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('$customer = pg_return_customer_name($order);', $source, $file);
		pg_assert_contains('billing_company', $source, $file . ' reads the column');
	}
}

// The tax boxes are filled from the signed-in customer's contact, never over
// a typed value.
function test_company_buys_express_order_asks_the_tax_number()
{
	$template = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/express_order.php');
	pg_assert_contains('name="tax_number"', $template);
	pg_assert_contains('name="tax_office"', $template);
	pg_assert_true(strpos($template, 'pg_vat_tax_boxes_prepare($form)') < strpos($template, 'name="tax_number"'), 'prepared before they are drawn');

	$contact = array('tax_number' => '1234567890', 'tax_office' => 'Çankaya');
	pg_assert_same($contact, pg_vat_tax_boxes_values($contact, array()));
	pg_assert_same(array('tax_office' => 'Çankaya'), pg_vat_tax_boxes_values($contact, array('tax_number')), 'the typed number stands');
	pg_assert_same(array(), pg_vat_tax_boxes_values(null, array()), 'a guest');
	pg_assert_same(array('tax_number' => '1'), pg_vat_tax_boxes_values(array('tax_number' => '1', 'tax_office' => ''), array()));
}
