<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source test for the classic express order and order preview pages: the
 * checkout button's PayPal label is translated, and the billing and
 * recipient boxes of the express order page are as wide as their columns.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function classic_checkout_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_classic_checkout_paypal_label_is_translated()
{
	foreach (array('get_express_order.php', 'get_order_preview.php') as $file) {
		$source = classic_checkout_test_source($file);
		pg_assert_true(strpos($source, 'data-paypal-label="Continue to PayPal"') === false, $file . ' prints no fixed English label');
		pg_assert_contains("data-paypal-label=\"' . h(lang('Continue to PayPal')) . '\"", $source, $file);
	}
}

function test_classic_checkout_pictures_are_in_the_package()
{
	foreach (array('get_express_order.php', 'get_order_preview.php') as $file) {
		preg_match_all("#SOFTWARE_DIRECTORY \\. '(/[a-z/]*images/[a-z0-9_./-]+)#", classic_checkout_test_source($file), $pictures);
		pg_assert_true(in_array('/assets/images/paypal.png', $pictures[1], true), $file . ' draws the PayPal picture');
		foreach ($pictures[1] as $picture) {
			pg_assert_true(is_file(PG_FUNCTIONS_DIR . $picture), $file . ' draws ' . $picture);
		}
	}
}

// The maxlength the system layout writes for a billing box.
function classic_checkout_test_width($source, $name)
{
	return preg_match("/'name' => '" . $name . "',\s*'maxlength' => ([^\n]+),\n/", $source, $match) ? $match[1] : null;
}

function test_express_order_system_layout_boxes_are_as_wide_as_their_columns()
{
	$source = classic_checkout_test_source('get_express_order.php');

	foreach (array('first_name', 'last_name', 'city', 'phone_number') as $field) {
		pg_assert_same("'50'", classic_checkout_test_width($source, 'billing_' . $field), $field);
	}
	foreach (array('address_1', 'address_2') as $field) {
		pg_assert_same('pg_address_line_length()', classic_checkout_test_width($source, 'billing_' . $field), $field);
	}
	pg_assert_same('pg_order_company_length()', classic_checkout_test_width($source, 'billing_company'), 'company');
	pg_assert_same("'100'", classic_checkout_test_width($source, 'billing_email_address'), 'email');

	// No address line of the page keeps a width of its own.
	pg_assert_same(0, preg_match("/address_[12]',\s*'maxlength'(?: => |, )'?\d/", $source), 'address lines ask pg_address_line_length()');
}

function test_express_order_system_layout_asks_the_tax_number_and_office()
{
	$source = classic_checkout_test_source('get_express_order.php');
	$email = strpos($source, "'name' => 'billing_email_address'");
	$number = strpos($source, "'name' => 'tax_number'");
	$office = strpos($source, "'name' => 'tax_office'");

	pg_assert_true($email !== false && $number !== false && $office !== false, 'both boxes are drawn');
	pg_assert_true(($email < $number) && ($number < $office), 'after the e-mail');
	$prepared = strpos($source, 'pg_vat_tax_boxes_prepare($form)');
	pg_assert_true(($prepared !== false) && ($prepared < $number), 'prepared before they are drawn');
	pg_assert_same('(string) pg_vat_tax_number_width(pg_erp_store_country())', classic_checkout_test_width($source, 'tax_number'), 'number');
	pg_assert_same("'100'", classic_checkout_test_width($source, 'tax_office'), 'office');
}
