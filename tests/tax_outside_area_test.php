<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line that says an order carries no tax because it was
 * delivered outside the shop's tax area: which lines count, that it never
 * stands beside a wrong reason, and where it is printed.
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
require_once PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php';

// The countries a German shop with zones for DE and FR names.
function tax_outside_area_test_countries(array $lines, $site = 'DE', $billing = array('country' => 'CH', 'state' => ''))
{
	return pg_tax_outside_countries($lines, $billing, $site, function ($country) {
		return in_array($country, array('DE', 'FR'), true);
	});
}

function tax_outside_area_test_line(array $with = array())
{
	return $with + array('price' => 5000, 'taxable' => '1', 'product_rate' => null, 'tax_class' => 'standard', 'tax_rate' => '0.000',
		'tax_total' => '0', 'tax_country' => '', 'pickup' => null, 'ship_to_id' => '4', 'ship_country' => 'CH', 'ship_state' => '');
}

function test_tax_outside_area_names_each_country_once()
{
	$lines = array(
		tax_outside_area_test_line(),
		tax_outside_area_test_line(array('ship_country' => 'NO')),
		tax_outside_area_test_line(array('ship_country' => 'ch')),
		tax_outside_area_test_line(array('ship_country' => 'DE', 'tax_rate' => '19.000', 'tax_total' => '950')),
	);

	pg_assert_same(array('CH', 'NO'), tax_outside_area_test_countries($lines));
	pg_assert_same(array('CH'), tax_outside_area_test_countries(array(tax_outside_area_test_line(array('ship_to_id' => '0', 'ship_country' => null)))), 'no recipient: the billing country');
}

function test_tax_outside_area_never_a_wrong_reason()
{
	$silent = array(
		'taxed' => array('tax_rate' => '19.000', 'tax_total' => '950'),
		'no rate kept: tax off, or an older order' => array('tax_rate' => null),
		'the shop\'s own country' => array('ship_country' => 'DE'),
		'a zone of 0 %' => array('ship_country' => 'FR'),
		'a product that is not taxed' => array('taxable' => '0'),
		'a product of 0 % everywhere' => array('product_rate' => '0.000'),
		'a zero-rate product in the EU' => array('tax_class' => 'zero', 'tax_country' => 'SE', 'ship_country' => 'SE'),
		'collected at the shop' => array('pickup' => '2'),
		'a free gift' => array('price' => 0),
		'a product deleted since' => array('taxable' => null),
		'no address' => array('ship_country' => ''),
	);

	foreach ($silent as $what => $with) {
		pg_assert_same(array(), tax_outside_area_test_countries(array(tax_outside_area_test_line($with))), $what);
	}

	pg_assert_same(array(), tax_outside_area_test_countries(array(tax_outside_area_test_line()), ''), 'the shop\'s country is not known');
}

function test_tax_outside_area_note_and_customer_billing()
{
	pg_assert_same('', pg_vat_outside_note(array()));

	$order = array('tax_exempt' => '0', 'vat_id' => '', 'outside_countries' => array('CH' => 'Switzerland'));
	$billing = pg_vat_customer_billing($order, true);
	pg_assert_same("No tax: delivered to Switzerland, outside the shop's tax area.", $billing['note']);
	pg_assert_contains('Switzerland, Norway', pg_vat_outside_note(array('CH' => 'Switzerland', 'NO' => 'Norway')), 'several addresses');
	pg_assert_false($billing['tax_exempt'], 'the order is not exempt');

	$vies = array('tax_exempt' => '1', 'vat_id' => 'FR40303265045', 'vat_checked_at' => '1762200000') + $order;
	pg_assert_contains('Reverse charge', pg_vat_customer_billing($vies, true)['note'], 'the reverse charge has its own note');
}

function test_tax_outside_area_invoice_note()
{
	$order = array('id' => '0', 'tax_exempt' => '0', 'vat_id' => '', 'outside_countries' => array('CH' => 'Switzerland'));

	pg_assert_contains('No tax: delivered to ', erp_order_invoice_notes($order, false));
	pg_assert_same('', erp_order_invoice_notes($order, true), 'a Turkish store writes its own');
	pg_assert_same(lang('Tax-Exempt'), erp_order_invoice_notes(array('tax_exempt' => '1') + $order, false), 'an exempt order');
}

// A zone's 0 and no zone are both a stored 0: once a zone lost a place,
// nobody can tell which it was for an earlier order.
function test_tax_outside_area_zone_that_lost_a_place()
{
	pg_assert_false(pg_store_tax_area_shrinks(array(1), array(), array(1, 2), array()), 'a country added');
	pg_assert_false(pg_store_tax_area_shrinks(array(1), array(5), array(1), array(5)), 'only the rate or the name');
	pg_assert_true(pg_store_tax_area_shrinks(array(1, 2), array(), array(1), array()), 'a country taken off');
	pg_assert_true(pg_store_tax_area_shrinks(array(1), array(5, 6), array(1), array(5)), 'a state taken off');
	pg_assert_true(pg_store_tax_area_shrinks(array(1), array(), array(1), array(5)), 'a whole country narrowed to a state');

	foreach (array('includes/fn/store_zones.php' => 1, 'includes/fn/store_regions.php' => 3) as $file => $calls) {
		$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($calls, preg_match_all('/(?<!function )pg_store_tax_area_take\(/', $code), $file . ' notes what it takes out');
	}

	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/vat_checkout.php');
	pg_assert_contains("(int) \$order['order_date'] <= (int) pg_config_text(PG_TAX_AREA_SHRUNK)", $code, 'an earlier order says nothing');
}

function test_tax_outside_area_printed_beside_the_reverse_charge()
{
	foreach (array('view_order.php', 'print_order.php') as $file) {
		pg_assert_contains('pg_vat_outside_note(pg_vat_order_outside_countries($id))', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
