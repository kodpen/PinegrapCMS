<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a hunt of the system widget entity values found
 * (includes/fn/widgets_entity_fields.php): the member's business country
 * named in the page's language, and the order's tax exemption read as the
 * classic receipt reads it (the box, or a reverse charge VIES confirmed).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The member's business country is named as the classic my account page
// names it (pg_geo_country_label_site()), never the countries row's English
// name read on its own.
function test_widget_entity_fields_hunt_account_country_named()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/widgets_entity_fields.php');
	$start = strpos($source, 'function pg_sw_entity_account_read(');
	$end = strpos($source, 'function pg_sw_entity_account_tokens(');
	pg_assert_true($start !== false && $end !== false, 'the account reader is found');
	$reader = substr($source, $start, $end - $start);
	pg_assert_contains("pg_geo_country_label_site(\$row['business_country'])", $reader, 'named in the page language');
	pg_assert_true(strpos($reader, 'FROM countries') === false, 'no English name read on its own');

	// On a Turkish page the code reads as the Turkish name.
	$named = pg_tr_hold_language('tr', function () {
		return pg_geo_country_label_stored('DE', array('DE' => 'Germany'));
	});
	pg_assert_same('Almanya', $named);
}

// The box the store offers: yes only while it offers it.
function test_widget_entity_fields_hunt_tax_exempt_box()
{
	pg_assert_same('1', pg_sw_entity_order_tax_exempt('1', array(), true));
	pg_assert_same('', pg_sw_entity_order_tax_exempt('1', array(), false), 'box switched off');
	pg_assert_same('', pg_sw_entity_order_tax_exempt('0', array(), true), 'not ticked');
}

// A reverse charge VIES confirmed is tax-exempt as on the classic receipt,
// whether the store offers the box or not; not when every line was
// delivered in the seller's country.
function test_widget_entity_fields_hunt_tax_exempt_reverse_charge()
{
	$vat = array('vat_id' => 'DE123456789', 'vat_checked_at' => 1765000000, 'vat_request_id' => '');
	pg_assert_same('1', pg_sw_entity_order_tax_exempt('1', $vat, false), 'reverse charge without the box');
	pg_assert_same('1', pg_sw_entity_order_tax_exempt('1', $vat + array('vat_lines' => array('exempt' => 2, 'taxed' => 1)), true));
	pg_assert_same('', pg_sw_entity_order_tax_exempt('1', $vat + array('vat_lines' => array('exempt' => 0, 'taxed' => 2)), true), 'every line taxed at home');
	pg_assert_same('', pg_sw_entity_order_tax_exempt('0', $vat, true), 'an id kept on a taxed order');
}

// The order reader takes the order's VAT columns for it.
function test_widget_entity_fields_hunt_tax_exempt_read()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/widgets_entity_fields.php');
	$start = strpos($source, 'function pg_sw_entity_order_read(');
	$end = strpos($source, 'function pg_sw_entity_order_line_event(');
	$reader = substr($source, $start, $end - $start);
	pg_assert_contains('pg_sw_entity_order_tax_exempt(', $reader);
	pg_assert_contains('pg_vat_order_columns($id)', $reader);
}
