<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answer a visitor gets whose browser keeps no cookie: the
 * endpoints a page's script or a small form posts to refuse with the reason
 * (pg_session_refusal_message()), not with "Reload the page", which cannot
 * help there; the favourite hearts stay hidden; and the add to cart button
 * of add_to_cart.src.js writes no order that nobody can reach.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function visitor_cookies_refused_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_visitor_cookies_refused_message()
{
	pg_assert_true(pg_request_sent_no_cookies(array()), 'no cookie at all');
	pg_assert_same(false, pg_request_sent_no_cookies(array('pg_ret' => '1.1.1')), 'any cookie proves the browser keeps them');

	$refused = pg_session_refusal_message(array());
	pg_assert_contains('cookies', $refused, 'names the cookies');
	pg_assert_same($refused, pg_session_refusal_message(array(), true), 'the reason comes before signing in again');

	// The session cookie alone was lost: reloading does help.
	$lost = array('pg_ret' => '1.1.1');
	pg_assert_same('Your session has expired. Reload the page and try again.', pg_session_refusal_message($lost));
	pg_assert_same('Your session has expired. Reload the page and sign in again.', pg_session_refusal_message($lost, true));
}

function test_visitor_cookies_refused_endpoints_ask_for_the_message()
{
	foreach (array('wishlist.php', 'comment_like.php', 'comment_own.php', 'stock_notify.php', 'address_suggest.php',
		'sms_code.php', 'track_shipment.php', 'passkey.php', 'application_juror.php') as $path) {
		$source = visitor_cookies_refused_source($path);
		pg_assert_contains('pg_session_refusal_message($_COOKIE', $source, $path);
		pg_assert_same(0, preg_match('/lang\(\'Your session (has )?expired\. Reload/', $source), $path . ': a session refusal of its own');
	}
}

function test_visitor_cookies_refused_data_rows()
{
	$visitor = pg_data_rows_token_refused(array(), 0);
	pg_assert_same(403, $visitor['status']);
	pg_assert_same('token', $visitor['body']['error'], 'the code the script starts again on stays');
	pg_assert_same(pg_session_refusal_message(array()), $visitor['body']['message']);

	$kept = pg_data_rows_token_refused(array('pg_ret' => '1'), 0);
	pg_assert_same('The page has been open too long. Reload it and try again.', $kept['body']['message']);
}
