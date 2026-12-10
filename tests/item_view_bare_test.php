<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The bare item view page: a record view or product view drawn on its page
 * with no item asked for (/blog-detay) shows only its not-found text, so the
 * page gets a noindex robots meta (pg_sw_item_view_bare()); an e-mail body
 * marks nothing, the home page is never marked noindex this way.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _item_view_bare_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_item_view_bare_mark_and_clear()
{
	pg_sw_item_view_bare(false);
	pg_assert_false(pg_sw_item_view_bare(), 'cleared');
	pg_assert_true(pg_sw_item_view_bare(true), 'marked');
	pg_assert_true(pg_sw_item_view_bare(), 'read after the mark');
	pg_sw_item_view_bare(false);
	pg_assert_false(pg_sw_item_view_bare(), 'cleared again');
}

function test_item_view_bare_email_marks_nothing()
{
	pg_sw_item_view_bare(false);
	$prev = pg_sw_render_context(array('email' => true, 'page_id' => 9));
	$marked = pg_sw_item_view_bare(true);
	pg_sw_render_context($prev);
	pg_assert_false($marked, 'an e-mail body marks nothing');
	pg_assert_false(pg_sw_item_view_bare(), 'nothing kept');
}

function test_item_view_bare_wired()
{
	$widgets = _item_view_bare_source('includes/fn/widgets.php');
	pg_assert_contains("if (!\$asked && \$reference_code === '' && pg_sw_request_segment() === '') pg_sw_item_view_bare(true);", $widgets, 'record view marks the bare page');

	$catalog = _item_view_bare_source('includes/fn/widgets_catalog.php');
	pg_assert_contains("if (!\$p && \$product_address_name === '' && \$product_id_direct === 0 && pg_sw_request_segment() === '') {", $catalog, 'product view marks the bare page');

	$page = _item_view_bare_source('get_page_content.php');
	pg_assert_contains("pg_sw_item_view_bare(false);", $page, 'cleared before the widget pass');
	pg_assert_contains("\$pg_item_view_bare = (\$page_home != 'yes') && function_exists('pg_sw_item_view_bare') && pg_sw_item_view_bare();", $page, 'home page never marked');
	pg_assert_contains("(\$page_noindex == 1) || \$pg_head_closed || \$pg_item_view_bare", $page, 'robots meta reads it');
}
