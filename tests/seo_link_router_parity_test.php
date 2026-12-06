<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The SEO link graph judges a link working or broken as router.php answers
 * it: a short link the router passes over (in the Recycle Bin, a * pattern,
 * expired, used up, or whose destination is gone) is no destination, an
 * address only a * pattern answers is one, and a page in an archived folder
 * or in the Recycle Bin answers 410 to a visitor.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A short link row as the maps read it, live and permanent unless changed.
function seo_link_router_parity_row($changes = array())
{
	return array_merge(array(
		'name' => 'promo',
		'destination_type' => 'page',
		'page_name' => 'about',
		'file_name' => '',
		'recycled' => '0',
		'is_pattern' => '0',
		'link_mode' => 'permanent',
		'expires_at' => '0',
		'used_at' => '0',
	), $changes);
}

// The router answers an exact name only for a live link that still leads
// somewhere; before the steps that add a column the row simply lacks it.
function test_seo_link_router_parity_short_link_answers_as_the_router()
{
	$now = 1700000000;

	pg_assert_same('exact', pg_link_short_link_answers(seo_link_router_parity_row(), $now), 'a live link to a page');
	pg_assert_same('exact', pg_link_short_link_answers(array('name' => 'promo', 'destination_type' => 'url', 'page_name' => null), $now), 'a row before the later columns');
	pg_assert_same('exact', pg_link_short_link_answers(seo_link_router_parity_row(array('destination_type' => 'url', 'page_name' => null)), $now), 'a link to an address');
	pg_assert_same('exact', pg_link_short_link_answers(seo_link_router_parity_row(array('expires_at' => (string) ($now + 60))), $now), 'a link not yet expired');
	pg_assert_same('exact', pg_link_short_link_answers(seo_link_router_parity_row(array('link_mode' => 'once')), $now), 'a one-time link not yet used');

	pg_assert_same('', pg_link_short_link_answers(seo_link_router_parity_row(array('name' => '')), $now), 'a token link has no name');
	pg_assert_same('', pg_link_short_link_answers(seo_link_router_parity_row(array('recycled' => '1')), $now), 'a link in the Recycle Bin');
	pg_assert_same('', pg_link_short_link_answers(seo_link_router_parity_row(array('page_name' => null)), $now), 'a link whose page was deleted');
	pg_assert_same('', pg_link_short_link_answers(seo_link_router_parity_row(array('destination_type' => 'product', 'page_name' => null)), $now), 'a product link whose catalog page was deleted');
	pg_assert_same('', pg_link_short_link_answers(seo_link_router_parity_row(array('destination_type' => 'file', 'page_name' => null, 'file_name' => null)), $now), 'a link whose file was deleted');
	pg_assert_same('', pg_link_short_link_answers(seo_link_router_parity_row(array('expires_at' => (string) ($now - 60))), $now), 'an expired link');
	pg_assert_same('', pg_link_short_link_answers(seo_link_router_parity_row(array('link_mode' => 'once', 'used_at' => (string) ($now - 60))), $now), 'a one-time link already used');

	pg_assert_same('pattern', pg_link_short_link_answers(seo_link_router_parity_row(array('name' => 'blog/*', 'is_pattern' => '1', 'destination_type' => 'url')), $now), 'a pattern');
	pg_assert_same('', pg_link_short_link_answers(seo_link_router_parity_row(array('name' => 'blog/*', 'is_pattern' => '1', 'recycled' => '1')), $now), 'a pattern in the Recycle Bin');
	pg_assert_same('', pg_link_short_link_answers(seo_link_router_parity_row(array('name' => 'blog/*', 'is_pattern' => '1', 'expires_at' => (string) ($now - 60))), $now), 'an expired pattern');
	pg_assert_same('', pg_link_short_link_answers(seo_link_router_parity_row(array('name' => 'g/*', 'is_pattern' => '1', 'destination_type' => 'workspace_guest')), $now), 'a pattern to the workspace guest door');
}
