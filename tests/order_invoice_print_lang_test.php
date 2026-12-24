<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The customer's invoice print (order_invoice_print.php): its refusals are
 * translated, and the page names the visitor's language rather than a fixed
 * "tr".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_invoice_print_errors_translated()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/order_invoice_print.php');

	pg_assert_same(0, preg_match("/output_error\\('/", $source), 'no output_error() with a bare English literal');

	foreach (array('E-commerce is not enabled on this site.', 'Order id is missing.', 'Order not found.') as $text) {
		pg_assert_contains("output_error(lang('" . $text . "')", $source, $text);
	}
}

function test_order_invoice_print_html_language()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/order_invoice_print.php');

	pg_assert_same(false, strpos($source, '<html lang="tr">') !== false, 'no fixed Turkish language');
	pg_assert_contains("<html lang=\"<?= h(lang(array('info' => true))) ?>\"<?= pg_tr_dir_attr(lang(array('info' => true))) ?>>", $source, 'the visitor language');
}

function test_order_invoice_print_names_a_product_in_the_visitors_language()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/order_invoice_print.php');

	pg_assert_same(2, substr_count($source, "pg_tr_data_text((string)\$it['short_description'])"), 'the lines charged today and the later ones');
}

// A longer language (German) pushed the Total column out of the card on a
// phone; the page has a rule for narrow screens.
function test_order_invoice_print_fits_a_phone()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_invoice_print.php');
	pg_assert_true(preg_match('~@media screen and \(max-width:600px\)\{(.*?)\n    \}~s', $src, $rule) === 1, 'a rule for narrow screens');
	pg_assert_true(strpos((string) ($rule[1] ?? ''), '.totals{width:100%') !== false, 'the totals take the full width');
}
