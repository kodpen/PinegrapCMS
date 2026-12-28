<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a page opened from an old e-mail says when the thing it was
 * about is gone (includes/fn/mail_link_gone.php): the web version of a deleted
 * campaign, a deleted event's e-mail, a removed or switched-off product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php');
}

// A recipient's tab was opened from the e-mail: "Go back" has nowhere to go.
function test_mail_link_gone_web_version()
{
	if (!function_exists('pg_mail_web_version_gone_html')) {
		pg_assert_true(false, 'pg_mail_web_version_gone_html() exists');

		return;
	}

	$html = pg_mail_web_version_gone_html();

	pg_assert_contains('<a href="' . h(defined('PATH') ? PATH : '/') . '">', $html, 'a link to the site');
	pg_assert_true(strpos($html, 'history.go') === false, 'no dead "Go back"');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_email_campaign.php');

	pg_assert_same(3, substr_count($source, 'output_error(pg_mail_web_version_gone_html(), 410);'), 'an unknown code, a missing campaign and a plain text one');
}

// The e-mail of a place in a deleted event: the site no longer knows its date.
function test_mail_link_gone_event_note()
{
	if (!function_exists('pg_mail_web_version_event_note')) {
		pg_assert_true(false, 'pg_mail_web_version_event_note() exists');

		return;
	}

	$dated = '<html><body class="a"><p>See you on ^^calendar_event_start_date_and_time^^</p></body></html>';
	$noted = pg_mail_web_version_event_note($dated);

	pg_assert_true(strpos($noted, '<html><body class="a"><p ') === 0, 'the note is the first thing in the body');
	pg_assert_contains('<p>See you on ^^calendar_event_start_date_and_time^^</p></body></html>', $noted, 'the e-mail stays as it was');

	$bare = '<p>^^calendar_event_date_and_time_range^^</p>';
	pg_assert_true(substr(pg_mail_web_version_event_note($bare), -strlen($bare)) === $bare, 'before an e-mail without a body tag');

	$undated = '<body><p>Thank you for your booking.</p></body>';
	pg_assert_same($undated, pg_mail_web_version_event_note($undated), 'an e-mail that names no date needs no note');
}

// A deleted event gives false: its dates are empty, never read off false.
function test_mail_link_gone_event_dates_are_empty()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/campaign_merge_fields.php';

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_email_campaign.php');

	pg_assert_contains('$body = pg_mail_web_version_event_note($body);', $source, 'the note is added');

	foreach (array('date_and_time_range', 'start_date_and_time', 'end_date_and_time') as $key) {
		pg_assert_contains("'" . $key . "'", pg_test_function_source('pg_campaign_merge_fields'), $key);
	}

	pg_assert_contains("is_array(\$event) ? (string) (\$event[\$part] ?? '') : ''", pg_test_function_source('pg_campaign_merge_fields'), 'empty without an event');
	pg_assert_contains("(\$dates['calendar_event_start_date_and_time'] ?? null) === ''", $source, 'an empty date is an event that is gone');
}

// A review request and a stock notice open the product's page: once the
// product is removed or switched off, the page still leads to the shop.
function test_mail_link_gone_product_way_on()
{
	if (!function_exists('pg_catalog_item_gone_link_html')) {
		pg_assert_true(false, 'pg_catalog_item_gone_link_html() exists');

		return;
	}

	$shop = pg_catalog_item_gone_link_html('/shop?a=1&b=2');
	pg_assert_contains('href="/shop?a=1&amp;b=2"', $shop, 'the shop page');
	pg_assert_contains(h(lang('Continue Shopping')), $shop, 'named as the shop');

	$home = pg_catalog_item_gone_link_html('');
	pg_assert_contains('href="' . h(defined('PATH') ? PATH : '/') . '"', $home, 'the home page of a site without a shop page');
	pg_assert_contains(h(lang('Visit the site')), $home, 'named as the site');
}

function test_mail_link_gone_product_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog_detail.php');

	foreach (array('404', '410') as $code) {
		pg_assert_same(1, preg_match('/return pg_catalog_gone_answer_html\(\$form, error\(.*, ' . $code . '\)\) \. pg_catalog_item_gone_link_html\(pg_wishlist_widget_shop_url\(0\)\);/', $source), 'the ' . $code . ' message leads on');
	}
}
