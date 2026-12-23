<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the way on from a page an e-mail's link opens when there is
 * nothing left to do on it (includes/fn/mail_link_landing.php), and for what
 * the quote, booking, invoice and subscription pages say weeks later.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');

function mail_link_landing_test_source($file)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
}

function test_mail_link_way_on_leads_to_the_site()
{
	$html = pg_mail_link_way_on_html();

	pg_assert_contains('href="' . h(PATH) . '"', $html, 'the home page');
	pg_assert_contains(h(lang('Visit the site')), $html, 'named');

	$shop = pg_mail_link_way_on_html('/shop?a=1&b="2"', lang('Continue Shopping'));
	pg_assert_contains('href="/shop?a=1&amp;b=&quot;2&quot;"', $shop, 'an escaped address');
	pg_assert_contains(h(lang('Continue Shopping')), $shop, 'its own words');
}

function test_mail_link_pages_end_with_a_way_on()
{
	foreach (array('tickets.php') as $file) {
		pg_assert_contains('pg_mail_link_', mail_link_landing_test_source($file), $file);
	}
}
