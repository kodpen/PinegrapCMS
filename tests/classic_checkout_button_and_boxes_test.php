<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source test for the classic express order and order preview pages: the
 * checkout button's PayPal label is translated and the pictures they
 * draw are in the package.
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
