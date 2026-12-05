<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the SEO screen's save module (includes/settings/seo.save.php): a
 * site-wide JSON-LD that is not valid JSON is refused the way every other
 * field the operator has to correct is, before anything is written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The field is marked, so the dialog answers status "invalid" with the
// sentence; output_error() answered it with a 500 after the config row had
// been written. The IndexNow key and its file are saved on IndexNow's page of
// Connections now, so this module touches no file.
function test_settings_seo_save_jsonld_marked_before_writes()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/settings/seo.save.php');

	$mark = strpos($source, "mark_error('custom_jsonld'");

	pg_assert_true($mark !== false, 'invalid JSON-LD marks its field');
	pg_assert_false(strpos($source, 'output_error(') !== false, 'the module does not stop the request');

	pg_assert_false(strpos($source, 'indexnow_key =') !== false, 'the SEO save no longer writes the IndexNow key');

	foreach (array('db("UPDATE config') as $write) {
		$at = strpos($source, $write);

		pg_assert_true(($at !== false) && ($mark < $at), 'marked before ' . $write);
	}
}

// Structured data › Shipping rate: a box with no figure in it ("abc", "-")
// was read as 0 and told Google that every product ships free; a negative
// figure became 0 the same way. Both are refused now; blank stays "not told".
function test_settings_seo_save_shipping_rate_refuses_what_it_cannot_read()
{
	pg_assert_same(-1, pg_merchant_shipping_rate_minor(''), 'blank is not told');
	pg_assert_same(-1, pg_merchant_shipping_rate_minor('  '), 'spaces are blank');
	pg_assert_same(0, pg_merchant_shipping_rate_minor('0'), 'zero is free shipping');
	pg_assert_same(1250, pg_merchant_shipping_rate_minor('12,50'), 'a comma decimal');
	pg_assert_same(1250, pg_merchant_shipping_rate_minor('12.50'), 'a dot decimal');
	pg_assert_same(125000, pg_merchant_shipping_rate_minor('1.250,00'), 'grouped thousands');
	pg_assert_same(1250, pg_merchant_shipping_rate_minor('₺12,50'), 'a currency sign');
	pg_assert_same(null, pg_merchant_shipping_rate_minor('abc'), 'no figure is refused');
	pg_assert_same(null, pg_merchant_shipping_rate_minor('-'), 'a lone minus is refused');
	pg_assert_same(null, pg_merchant_shipping_rate_minor('-5'), 'a negative rate is refused');

	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/settings/seo.save.php');
	$mark = strpos($source, "mark_error('merchant_shipping_rate'");

	pg_assert_true($mark !== false, 'an unreadable rate marks its field');
	pg_assert_true($mark < strpos($source, 'db("UPDATE config'), 'marked before the config row is written');
}
