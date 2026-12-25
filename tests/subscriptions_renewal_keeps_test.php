<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a subscription's renewal order takes over from the first
 * order (includes/fn/subscription_renewal.php): the language it was placed
 * in, the buyer's tax exemption and checked VAT id, the taxed member state.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_renewal_language_is_the_first_orders()
{
	$order = array('legal_acceptance' => pg_order_legal_acceptance_in_language(null, array('contract'), 1767225600, 'de'));

	pg_assert_same('de', pg_subscription_renewal_language($order, array('de', 'fr')));
	pg_assert_same('', pg_subscription_renewal_language($order, array('fr')), 'a language the site no longer serves');
	pg_assert_same('', pg_subscription_renewal_language($order, array()), 'translations switched off');
	pg_assert_same('', pg_subscription_renewal_language(array('legal_acceptance' => null), array('de')), 'placed in the site\'s own language');
	pg_assert_same('', pg_subscription_renewal_language(array(), array('de')), 'without the column');
}

// The renewal order's own column gives the language to every later mail, and
// claims no document the customer did not see that day.
function test_renewal_order_keeps_the_language_without_documents()
{
	$json = pg_order_legal_acceptance_in_language(null, array(), 1767225600, 'de');
	$read = pg_order_legal_acceptance_read($json, '', 0, array('de'));

	pg_assert_same('de', $read['language']);
	pg_assert_same(array(), json_decode($json, true)['types']);
	pg_assert_same('de', pg_subscription_renewal_language(array('legal_acceptance' => $json), array('de')));

	$context = array('renewal' => true, 'legal_acceptance' => array('language' => 'de'));
	pg_assert_same('de', pg_order_complete_customer_language($context));
	pg_assert_same(false, pg_order_complete_keeps_legal_documents($context));
}

function test_renewal_takes_over_the_tax_details()
{
	pg_assert_same(
		array('tax_exempt' => 1, 'vat_id' => 'FR40303265045', 'vat_checked_at' => 1767225600, 'vat_request_id' => 'W1'),
		pg_subscription_renewal_tax_columns(array('tax_exempt' => '1', 'vat_id' => 'FR40303265045', 'vat_checked_at' => '1767225600', 'vat_request_id' => 'W1')));
	pg_assert_same(array('tax_exempt' => 0), pg_subscription_renewal_tax_columns(array('tax_exempt' => '0')), 'without the VAT columns');
}

// A German shop: the French business bears its VAT itself, but goods
// delivered in Germany are taxed there; a French consumer pays France's.
function test_renewal_line_is_taxed_where_the_checkout_taxes_it()
{
	$business = array('tax_exempt' => '1', 'vat_id' => 'FR40303265045');
	$consumer = array('tax_exempt' => '0', 'vat_id' => '');

	pg_assert_same('', pg_subscription_renewal_tax_country($business, 0, 'FR', 'DE', true, '2027-02-01'));
	pg_assert_same('DE', pg_subscription_renewal_tax_country($business, 12, 'DE', 'DE', true, '2027-02-01'));
	pg_assert_same('FR', pg_subscription_renewal_tax_country($consumer, 0, 'FR', 'DE', true, '2027-02-01'));
	pg_assert_same('', pg_subscription_renewal_tax_country(array('tax_exempt' => '1'), 12, 'DE', 'DE', true, '2027-02-01'), 'the tax-exempt box');
	pg_assert_same('', pg_subscription_renewal_tax_country($consumer, 0, 'US', 'US', true, '2027-02-01'), 'outside the EU');
	pg_assert_same('', pg_subscription_renewal_tax_country($consumer, 0, 'FR', 'DE', false, '2027-02-01'), 'tax switched off');
}

// The printed invoice and the app's order read complete recipients alone, so
// the parcel of a renewal stood on neither.
function test_renewal_recipient_is_a_complete_one()
{
	$columns = 'ship_to_name, salutation, first_name, last_name, company, address_1, address_2, city, state, zip_code, country, phone_number, address_verified, address_type, shipping_method_id, shipping_method_code';
	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT, ' . $columns . ', district, complete INT NOT NULL DEFAULT 0)');
	$pdo->exec("INSERT INTO ship_tos (id, order_id, first_name, city, district, shipping_method_id, complete) VALUES (4, 1, 'Ada', 'Izmir', 'Bornova', 8, 1)");

	foreach (array(false, true) as $index => $district) {
		$pdo->prepare(pg_subscription_renewal_recipient_sql($district))->execute(array(2 + $index, 4));
		$row = $pdo->query('SELECT * FROM ship_tos WHERE order_id = ' . (2 + $index))->fetch(PDO::FETCH_ASSOC);

		pg_assert_same(1, intval($row['complete']), 'complete, as the first order\'s');
		pg_assert_same(array('Ada', 'Izmir', 8), array($row['first_name'], $row['city'], intval($row['shipping_method_id'])));
		pg_assert_same($district ? 'Bornova' : null, $row['district'], 'the district where the column stands');
	}

	pg_assert_contains('pg_subscription_renewal_recipient_sql(', pg_test_function_source('pg_subscription_renewal_order_write'));
	pg_assert_contains("'complete' => 1", pg_test_function_source('pg_subscription_address_write_recipient'), 'and one that goes to a chosen address');
}
