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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quote_links.php');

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
	foreach (array('tickets.php', 'booking_manage.php', 'erp_invoice.php', 'erp_quote.php', 'cart_quote.php', 'confirm_subscription.php', 'open_paid_form.php', 'subscription_card.php') as $file) {
		pg_assert_contains('pg_mail_link_', mail_link_landing_test_source($file), $file);
	}
}

function test_mail_link_booking_whose_time_has_passed()
{
	$end = 1790000000;
	$row = array('id' => 7, 'end_at' => $end, 'manage_token' => str_repeat('b', 64));
	$token = pg_booking_manage_token(7, $row['manage_token'], 'key');

	pg_assert_true(pg_booking_manage_token_ended($token, $row, 'key', $end + 1), 'the right link, a past booking');
	pg_assert_false(pg_booking_manage_token_ended($token, $row, 'key', $end), 'not over yet');
	pg_assert_false(pg_booking_manage_token_ended(str_repeat('a', 64), $row, 'key', $end + 1), 'a wrong link learns nothing');
	pg_assert_false(pg_booking_manage_token_ended($token, array('manage_token' => '') + $row, 'key', $end + 1), 'no link kept');
	pg_assert_false(pg_booking_manage_token_valid($token, $row, 'key', $end + 1), 'and the link still opens nothing');
}

function test_mail_link_invoice_refusal_is_a_page_and_one_answer()
{
	$page = mail_link_landing_test_source('erp_invoice.php');

	pg_assert_false(strpos($page, "echo 'Not found'") !== false, 'no bare English words');
	pg_assert_contains('pg_secure_card(', $page, 'a card in the page\'s language');
	pg_assert_same(1, substr_count($page, 'http_response_code(404)'), 'the same answer whatever the reason');
}

function test_mail_link_expired_quote_names_its_last_day()
{
	pg_assert_contains('5/1/2026', erp_quote_link_expired_text('5/1/2026'), 'the date');
	pg_assert_same(lang('This quote can no longer be accepted through this link.'), erp_quote_link_expired_text(''), 'no date to name');
	pg_assert_contains('erp_quote_link_expired_text(', mail_link_landing_test_source('erp_quote.php'), 'on the page');
}

function test_mail_link_expired_cart_quote_names_its_last_day()
{
	pg_assert_contains('5/1/2026', pg_cart_quote_ended_text(array('state' => 'expired', 'valid_until' => 1), '5/1/2026'), 'the date');
	pg_assert_same(lang('This cart quote can no longer be used.'), pg_cart_quote_ended_text(array('state' => 'cancelled', 'valid_until' => 1), '5/1/2026'), 'a cancelled quote has no last day');
	pg_assert_same(lang('This cart quote can no longer be used.'), pg_cart_quote_ended_text(array('state' => 'expired', 'valid_until' => 0), ''), 'no date to name');
}
