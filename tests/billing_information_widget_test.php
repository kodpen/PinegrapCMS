<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Billing Information system widget
 * (includes/fn/widgets_billing_information.php): the values the form opens
 * with, the page row the settings write, the flags, the handler's page
 * check and the places the kind is registered in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_billing_information_widget_start_values()
{
	$order = array('billing_first_name' => 'Ada', 'billing_city' => '', 'referral_source_code' => '', 'opt_in' => '1', 'tax_exempt' => '0');
	$contact = array('first_name' => 'Grace', 'business_city' => 'Izmir', 'lead_source' => 'web', 'tax_number' => '123', 'tax_office' => 'Konak');
	$v = pg_bi_start_values($order, $contact, false);
	pg_assert_same('Ada', $v['billing_first_name'], 'the order wins');
	pg_assert_same('Izmir', $v['billing_city'], 'else the contact');
	pg_assert_same('web', $v['referral_source'], 'the referral source falls back to the lead source');
	pg_assert_same('', $v['custom_field_1'], 'custom fields come only from the order');
	pg_assert_same('', $v['tax_number'], 'no tax number from the contact of another person');
	pg_assert_same('123', pg_bi_start_values(array('billing_first_name' => 'GRACE') + $order, $contact, false)['tax_number'], 'tax number from the contact');
	pg_assert_same('1', $v['opt_in'], 'opt-in from the order');
	pg_assert_same('', $v['tax_exempt'], 'not exempt');
	pg_assert_same('1', $v['update_contact'], 'update my contact starts on');
	$v = pg_bi_start_values(null, null, true);
	pg_assert_same('', $v['update_contact'], 'unless the visitor turned it off');
	pg_assert_same('', $v['billing_email_address'], 'no order, no contact');
}

function test_billing_information_widget_page_row_changes()
{
	pg_assert_same(array(), pg_bi_page_row_changes(array('next_page_id' => 4, 'po_number' => 1), array()), 'untouched settings keep the classic row');
	pg_assert_same(array('po_number' => 0, 'custom_field_1_label' => 'Gift note'),
		pg_bi_page_row_changes(array('po_number' => '1', 'custom_field_1_label' => ''), array('po_number' => false, 'custom_field_1_label' => ' Gift note ')), 'changed values');
	pg_assert_same(array(), pg_bi_page_row_changes(array('next_page_id' => '9', 'custom_field_2_required' => '1'), array('next_page_id' => 9, 'custom_field_2_required' => true)), 'same values, no write');
	pg_assert_same(array('next_page_id' => 3), pg_bi_page_row_changes(null, array('next_page_id' => 3, 'nothing' => 1)), 'a new row');
}

function test_billing_information_widget_flags()
{
	$f = pg_bi_flags(array('custom_field_1_label' => 'Note', 'custom_field_2_label' => '', 'po_number' => '1', 'form' => '0'), true, false, true, false);
	pg_assert_true($f['has_custom_field_1'] && !$f['has_custom_field_2'] && $f['has_po_number'], 'fields by the page row');
	pg_assert_false($f['has_custom_form'] || $f['can_update_contact'] || $f['has_tax_exempt'], 'parts that are off');
	pg_assert_true($f['shows_opt_in'] && $f['has_referral_sources'], 'opt-in and referral');
}

function test_billing_information_widget_registered()
{
	$labels = pg_sw_type_labels();
	pg_assert_true(isset($labels['billing_information']), 'panel label');
	$map = pg_sw_page_type_widgets();
	pg_assert_same('billing_information', $map['billing information'], 'stands in for the classic type');
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');
	pg_assert_same(1, preg_match("/'billing information' +=> 'billing_information_pages'/", $src), 'the handler takes a designed page with a row');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("{ type: 'billing_information'", $js, 'in SW_TYPES');
	pg_assert_contains("case 'billing_information': {", $js, 'has a starter tree');
}

// The classic billing screen reads ?value_<id> only as one string: an array
// (value_<id>[]=) reached trim() and stopped the checkout page on PHP 8.
// The handler's custom field errors go through lang() like the others.
function test_billing_information_query_value_and_custom_field_errors()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_billing_information.php');
	pg_assert_contains("is_string(\$_GET['value_' . \$field['id']])", $screen, 'an array value is not trimmed');
	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/billing_information.php');
	pg_assert_false(strpos($handler, "' is required.'") !== false, 'no untranslated "is required."');
	pg_assert_contains("lang(array('string' => '{var:1} is required.', 'vars' => h(\$custom_field_1_label)))", $handler, 'custom field 1');
	pg_assert_contains("lang(array('string' => '{var:1} is required.', 'vars' => h(\$custom_field_2_label)))", $handler, 'custom field 2');
}

// The starter tree draws the tax number box with maxlength 11 (a Turkish
// id). A store outside Turkey takes an EU VAT id with its prefix
// (NL123456789B01 is 14 characters), as the classic page and the express
// order widget do.
function test_billing_information_widget_tax_number_box_fits_vat_id()
{
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(
			array('name' => 'type', 'value' => 'text'), array('name' => 'name', 'value' => 'tax_number'), array('name' => 'maxlength', 'value' => '11'))), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(
			array('name' => 'name', 'value' => 'tax_office'), array('name' => 'maxlength', 'value' => '100'))), 'children' => array()),
	));
	$tr = $tree;
	pg_bi_fit_tax_number($tr, 'TR');
	pg_assert_same($tree, $tr, 'a Turkish store keeps the box');
	pg_bi_fit_tax_number($tree, 'DE');
	pg_assert_same(array('name' => 'maxlength', 'value' => '20'), $tree['children'][0]['props']['_attrs'][2], 'widened to the column');
	pg_assert_same(array('name' => 'maxlength', 'value' => '100'), $tree['children'][1]['props']['_attrs'][1], 'the tax office box is left alone');
}

// A guest's tax number lives only on the order's contact: coming back to the
// billing step from the order preview showed the box empty, and the next
// submit wrote that empty value over the contact's number.
function test_billing_information_widget_guest_tax_number()
{
	$order = array('billing_first_name' => 'Ada');
	$v = pg_bi_start_values($order, array(), false, array('tax_number' => 'DE123456789', 'tax_office' => 'Berlin'));
	pg_assert_same('DE123456789', $v['tax_number'], 'from the order\'s contact');
	pg_assert_same('Berlin', $v['tax_office'], 'tax office too');
	$v = pg_bi_start_values($order, array('tax_number' => '123'), false, array('tax_number' => 'DE123456789'));
	pg_assert_same('123', $v['tax_number'], 'a member\'s own card wins');
	pg_assert_same('', pg_bi_start_values($order, array(), false)['tax_number'], 'no card, no number');
}

// opt_in_displayed=true tells the handler the visitor answered the e-mail
// box, and a consent row is written. A tree without the box (deleted, or in
// a dropped block) posted it too, and an untouched checkout was logged as a
// refusal.
function test_billing_information_widget_opt_in_displayed()
{
	pg_assert_same('true', pg_bi_opt_in_displayed(true, true), 'offered and drawn');
	pg_assert_same('', pg_bi_opt_in_displayed(true, false), 'offered but not drawn: no answer');
	pg_assert_same('false', pg_bi_opt_in_displayed(false, false), 'a contact already opted in keeps the opt-in');
	pg_assert_same('false', pg_bi_opt_in_displayed(false, true), 'not offered');
}
