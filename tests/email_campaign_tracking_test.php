<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ?t= tracking code an e-mail campaign puts on the links to
 * this site (pg_mail_page_tracking_codes() and pg_mail_query_has_tracking_code()
 * in includes/fn/mail.php): a link whose query merely contains the letters
 * "t=" inside another parameter (cat=, sort=, format=) still gets the code;
 * only a real t parameter keeps the link as it is. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_email_campaign_tracking_query_has_code()
{
	pg_assert_true(pg_mail_query_has_tracking_code('t=old'), 'only t');
	pg_assert_true(pg_mail_query_has_tracking_code('a=1&t=old'), 'after &');
	pg_assert_true(pg_mail_query_has_tracking_code('a=1&amp;t=old'), 'after &amp; in HTML');
	pg_assert_true(!pg_mail_query_has_tracking_code(''), 'no query');
	pg_assert_true(!pg_mail_query_has_tracking_code('cat=shoes'), 'cat= is not t=');
	pg_assert_true(!pg_mail_query_has_tracking_code('sort=price&amp;format=grid'), 'sort= and format= are not t=');
	pg_assert_true(!pg_mail_query_has_tracking_code('start=10'), 'start= is not t=');
}

function test_email_campaign_tracking_codes_on_lists()
{
	pg_assert_same(
		'<a href="/shop?cat=shoes&amp;t=C">A</a>',
		pg_mail_page_tracking_codes('<a href="/shop?cat=shoes">A</a>', 'C', 'example.com'),
		'a category link gets the code');
	pg_assert_same(
		'<a href="https://example.com/blog?start=10&amp;t=C">A</a>',
		pg_mail_page_tracking_codes('<a href="https://example.com/blog?start=10">A</a>', 'C', 'example.com'),
		'a paged link gets the code');
	pg_assert_same(
		'<a href="/a?x=1&amp;t=old">A</a>',
		pg_mail_page_tracking_codes('<a href="/a?x=1&amp;t=old">A</a>', 'C', 'example.com'),
		'a code already there is kept');
}

/**
 * The page's own #anchor stays in the mail and gets no code, and an address
 * without a scheme keeps its "//".
 */
function test_mail_tracking_codes_anchor_and_schemeless_address()
{
    $body = '<a href="#top">a</a><a href="//site.test/x">b</a><a href="//cdn.test/x">c</a>';

    pg_assert_same(
        '<a href="#top">a</a><a href="//site.test/x?t=code">b</a><a href="//cdn.test/x">c</a>',
        pg_mail_page_tracking_codes($body, 'code', 'site.test')
    );
}
