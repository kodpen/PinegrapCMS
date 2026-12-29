<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an address in the United Kingdom: its labels and refusals say
 * County and Postcode (includes/fn/shipping.php and its twin in
 * frontend.src.js), and a postcode is kept the way it is written on an
 * envelope (includes/fn/address_lengths.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

function test_address_united_kingdom_words()
{
	foreach (array('GB', 'gb', 'United Kingdom', 'JE', 'GG', 'IM', 'Jersey', 'Guernsey', 'Isle of Man') as $country) {
		pg_assert_same(array('city' => 'City', 'state' => 'County', 'zip' => 'Postcode'), pg_address_labels($country), $country);
		pg_assert_same('County is required.', pg_address_required_error('state', $country), $country);
		pg_assert_same('Postcode is required.', pg_address_required_error('zip', $country), $country);
		pg_assert_same('Postcode', pg_address_text_fields($country)['zip_code'][1], $country);
	}

	foreach (array('US', 'DE', 'TR', '', null) as $country) {
		pg_assert_same(lang('Zip/Postal Code is required.'), pg_address_required_error('zip', $country));
		pg_assert_same('Zip Code', pg_address_text_fields($country)['zip_code'][1]);
	}
}

// A label takes the British words, or keeps its own for every other country.
function test_address_united_kingdom_labels()
{
	$words = pg_address_label_words();
	pg_assert_same('gb', pg_address_label_form('GB'));
	pg_assert_same('gb', pg_address_label_form('JE'));
	pg_assert_same('tr', pg_address_label_form('TR'));
	pg_assert_same('other', pg_address_label_form('US'));
	pg_assert_same('County*', pg_address_label_swap('State / Province*', $words['state'], 'gb'));
	pg_assert_same('State / Province', pg_address_label_swap('State', $words['state'], 'other'));

	foreach (array('Zip Code', 'Zip / Postal Code') as $own) {
		pg_assert_same('Postcode *', pg_address_label_swap($own . ' *', $words['zip'], 'gb'));
		pg_assert_same($own, pg_address_label_swap($own, $words['zip'], 'other'));
		pg_assert_same($own, pg_address_label_swap($own, $words['zip'], 'tr'));
	}

	pg_assert_same(null, pg_address_label_swap('Your ZIP', $words['zip'], 'gb'), 'a design\'s own words');
}

// A new site's exemption box names no sales tax: a British shop has VAT.
function test_united_kingdom_exempt_box_names_no_sales_tax()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php');
	$label = pg_install_seed_rows()['config']['']['ecommerce_tax_exempt_label']['string'];
	pg_assert_same('Check this box if you are exempt from tax.', $label);
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	$keys = pg_tr_seed_keys(pg_install_seed_rows(), function ($entry) { return $entry['string']; });
	pg_assert_true(in_array('Check this box if you are exempt from sales tax.', $keys, true), 'the wording older sites hold is still translated');
	pg_assert_same('Vergiden muafsanız bu kutuyu işaretleyin.', lang(array('string' => $label, 'language' => 'tr')));
}

// A designed form's zip label is found beside its control.
function test_address_united_kingdom_tree()
{
	$column = function ($name, $text) {
		return array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
			array('type' => 'semantic', 'props' => array('tag' => 'label', 'text' => $text), 'children' => array()),
			array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(array('name' => 'name', 'value' => $name))), 'children' => array()),
		));
	};
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		$column('city', 'City*'), $column('state', 'State / Province'), $column('zip_code', 'Zip Code *')));
	pg_widget_load('shipping_address');
	$named = function ($name) {
		return function ($node) use ($name) { return _pg_member_control_name($node) === $name; };
	};
	pg_address_labels_tree_stamp($tree, $named('city'), $named('state'), 'country', 'GB', array('TR'), pg_address_label_words(), $named('zip_code'));
	$texts = array();
	foreach ($tree['children'] as $child) {
		$texts[] = $child['children'][0]['props']['text'];
	}
	pg_assert_same(array('City*', 'County', 'Postcode *'), $texts);
}

function test_address_united_kingdom_postcode()
{
	foreach (array('sw1a1aa' => 'SW1A 1AA', 'SW1A  1AA' => 'SW1A 1AA', ' ls21 2ab ' => 'LS21 2AB', 'm11ae' => 'M1 1AE',
		'bt15gs' => 'BT1 5GS', 'EC1A1BB' => 'EC1A 1BB', 'gir0aa' => 'GIR 0AA') as $typed => $kept) {
		pg_assert_same($kept, pg_address_postcode_tidy($typed, 'GB'), $typed);
	}

	foreach (array('90210', 'sw1a', 'BFPO 57', '', 'sw1a1aa-x') as $typed) {
		pg_assert_same($typed, pg_address_postcode_tidy($typed, 'GB'), 'not a postcode: kept');
	}

	pg_assert_same('1234ab', pg_address_postcode_tidy('1234ab', 'NL'), 'another country');
}

// Every address form passes the check that puts the postcode right.
function test_address_united_kingdom_form()
{
	$form = new liveform('address_united_kingdom');
	$form->assign_field_value('billing_country', 'GB');
	$form->assign_field_value('billing_zip_code', 'sw1a1aa');
	pg_address_liveform_lengths($form, 'billing_');
	pg_assert_same('SW1A 1AA', $form->get_field_value('billing_zip_code'));
	$form->remove();

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/express_order.php');
	pg_assert_true(strpos($source, "pg_address_liveform_lengths(\$liveform, \$prefix);\n            \$zip_code = \$liveform->get(\$prefix . 'zip_code');") !== false);

	foreach (array('submit_order.php', 'express_order.php', 'billing_information.php', 'shipping_address_and_arrival.php',
		'includes/fn/address_book.php', 'includes/fn/order_billing.php', 'includes/fn/form_payment_buyer.php',
		'includes/fn/order_send_again_make.php', 'includes/api/resources/storefront_cart_shipping.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, "pg_address_required_error('zip',") !== false, $file);
		pg_assert_same(false, strpos($source, "lang('Zip/Postal Code is required.')"), $file);
	}
}

// The visual editor is told, and the scripts know the British words.
function test_address_united_kingdom_scripts()
{
	pg_assert_same(true, pg_address_labels_editor_config('GB', array())['gb']);
	pg_assert_same(false, pg_address_labels_editor_config('US', array())['gb']);
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.src.js');
	pg_assert_true(strpos($source, "add(properties.zip_code_id, 'zip');") !== false);
	$min = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.min.js');
	pg_assert_true(strpos($min, 'i(e.zip_code_id,"zip")') !== false);
	pg_assert_true(strpos($min, '-1!==software_$.inArray(e,["GB","JE","GG","IM"])?"gb":"other"') !== false);
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php'), '/^(GB|JE|GG|IM)$/.test(c.value)') !== false);
}
