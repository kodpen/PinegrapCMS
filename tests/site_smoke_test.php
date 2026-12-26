<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site smoke's pure parts (tools/site_smoke.php): which answers
 * of the site fail, how a form is read and filled, which links lead to a
 * record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(PG_FUNCTIONS_DIR) . '/tools/site_smoke.php');

function site_smoke_test_page($id, $body = 'Hello')
{
	return "<!DOCTYPE html>\n<html lang=\"en\"><head><script>var software_page_id = " . $id . ";</script></head><body>" . $body . "</body></html>\n";
}

function test_site_smoke_the_page_asked_for_answers()
{
	$html = 'text/html; charset=utf-8';

	pg_assert_same(248, site_smoke_page_id(site_smoke_test_page(248)));
	pg_assert_same(0, site_smoke_page_id('<html></html>'));

	pg_assert_same('', site_smoke_failure(200, $html, site_smoke_test_page(248), array(248)));
	pg_assert_same('', site_smoke_failure(200, $html, site_smoke_test_page(902)), 'any page may answer');
	pg_assert_same('', site_smoke_failure(200, 'application/xml', '<rss></rss>', array(248)), 'a feed is no page');
	pg_assert_same('', site_smoke_failure(404, $html, site_smoke_test_page(902), array(), array(404)), 'a refusal that may come');
}

// The software's error page is seen whatever its status and words.
function test_site_smoke_an_error_page_fails()
{
	$html = 'text/html; charset=utf-8';

	pg_assert_same('page 902 answered instead of page 248', site_smoke_failure(200, $html, site_smoke_test_page(902, 'Fehler'), array(248)), 'the error page with status 200');
	pg_assert_same('not a whole page: An unexpected error occurred.', site_smoke_failure(200, $html, 'An unexpected error occurred.', array(248)), 'the bare line after the headers went out');
	pg_assert_same('not a whole page: Cart', site_smoke_failure(200, $html, '<html><body><h1>Cart</h1>'), 'a page that stops half way');
	pg_assert_same('status 404', site_smoke_failure(404, $html, site_smoke_test_page(902), array(248)));
	pg_assert_same('status 429', site_smoke_failure(429, $html, site_smoke_test_page(902), array(), array(403, 404)));
}

function test_site_smoke_forms_are_read_and_filled()
{
	$forms = site_smoke_forms('<form method="get"><input name="query"></form>'
		. '<form action="/pinegrap/billing_information.php" method="POST">'
		. '<input type="hidden" name="token" value="a&amp;b"><input name="billing_first_name" value=""><input name="billing_city" value="İzmir">'
		. '<select name="billing_country"><option value="">-</option><option value="US">USA</option></select>'
		. '<select name="size"><option>S</option><option selected>M</option></select>'
		. '<input type="radio" name="method" value="3"><input type="radio" name="method" value="4">'
		. '<input type="checkbox" name="terms" value="1"><input type="checkbox" name="opt_in" value="1" checked>'
		. '<input name="off" value="x" disabled><textarea name="note">n</textarea>'
		. '<button type="submit" name="submit_purchase_now" value="1">Pay</button></form>');

	pg_assert_same(2, count($forms));
	pg_assert_same('get', $forms[0]['method']);
	pg_assert_same('/pinegrap/billing_information.php', $forms[1]['action']);
	pg_assert_same(array('submit_purchase_now'), $forms[1]['buttons']);

	$filled = site_smoke_filled($forms[1]);
	ksort($filled);

	pg_assert_same(array('billing_city' => 'İzmir', 'billing_country' => 'US', 'billing_first_name' => 'Site', 'method' => '3', 'note' => 'n', 'opt_in' => '1', 'size' => 'M', 'token' => 'a&b'), $filled, 'no button is pressed and no single box is ticked');
}

function test_site_smoke_links_that_lead_to_a_record()
{
	$names = array('blog' => 0, 'shop' => 1, 'my page' => 2);
	$html = '<a href="/blog">Blog</a><a href="/blog/first?send_to=%2F">1</a><a href="/blog/second">2</a><a class="x" href="/shop?rss=true&amp;a=1">Feed</a>'
		. '<a href="/my%20page/a#top">3</a><a href="/pinegrap/logout.php?x=1">Out</a><a href="https://example.test/blog/x">Away</a><a href="/shop/remove?token=abc">Token</a>';

	pg_assert_same(array('blog/' => '/blog/first?send_to=%2F', 'shop?' => '/shop?rss=true&a=1', 'my page/' => '/my%20page/a'), site_smoke_record_links($html, $names));
}

// The buyer never presses the button that places the order.
function test_site_smoke_places_no_order()
{
	$source = (string) file_get_contents(dirname(PG_FUNCTIONS_DIR) . '/tools/site_smoke.php');

	pg_assert_same(0, preg_match('/submit_purchase_now|submit\(\'(order_preview|express_order|submit_order)\.php/', $source));
}
