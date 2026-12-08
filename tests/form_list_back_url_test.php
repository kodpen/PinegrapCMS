<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_form_list_back_url() in includes/fn/forms.php: the send_to a
 * form list view's item links carry is the current address without its own
 * send_to, so repeated hops through item pages do not nest send_to without
 * end and crawlers meet a bounded URL space.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An address without send_to is kept as it is.
function test_form_list_back_url_unchanged()
{
	pg_assert_same('/blog', pg_form_list_back_url('/blog'));
	pg_assert_same('/blog-view?r=ABC&page=2', pg_form_list_back_url('/blog-view?r=ABC&page=2'));
	pg_assert_same('/blog#top', pg_form_list_back_url('/blog#top'));
}

// The request's own send_to is dropped, wherever it stands; the rest stays.
function test_form_list_back_url_drops_send_to()
{
	pg_assert_same('/blog-view?r=JYF30O89MS', pg_form_list_back_url('/blog-view?r=JYF30O89MS&send_to=%2Fblog-view%3Fr%3DQQ5OPM7N6M%26send_to%3D%252Fproduct'));
	pg_assert_same('/blog-view?r=A&b=1', pg_form_list_back_url('/blog-view?send_to=%2Fx&r=A&send_to=%2Fy&b=1'));
	pg_assert_same('/blog-view?r=A#c', pg_form_list_back_url('/blog-view?r=A&send_to=%2Fx#c'));
}

// A query holding only send_to leaves no "?".
function test_form_list_back_url_only_send_to()
{
	pg_assert_same('/blog-view', pg_form_list_back_url('/blog-view?send_to=%2Fx'));
	pg_assert_same('/blog-view', pg_form_list_back_url('/blog-view?send_to'));
}

// Spellings PHP also reads as send_to are dropped; look-alikes are kept.
function test_form_list_back_url_php_name_spellings()
{
	pg_assert_same('/p', pg_form_list_back_url('/p?send.to=1&send%5Fto=2&send_to[]=3&send+to=4'));
	pg_assert_same('/p?send_tox=1&xsend_to=2', pg_form_list_back_url('/p?send_tox=1&xsend_to=2'));
}

// Walking item pages repeatedly gives the same address each time.
function test_form_list_back_url_hops_do_not_grow()
{
	$list = '/blog-view?r=A';
	$item = $list . '&send_to=' . urlencode(pg_form_list_back_url('/blog-view?r=B&send_to=%2Fblog'));
	$next = $list . '&send_to=' . urlencode(pg_form_list_back_url($item));

	pg_assert_same('/blog-view?r=A&send_to=%2Fblog-view%3Fr%3DA', $next);
}
