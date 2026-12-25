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

// Name maps with a page in an archived folder (id 5) and two patterns.
function seo_link_router_parity_maps()
{
	return array(
		'pages' => array(
			'home' => array('id' => 1, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 1),
			'about' => array('id' => 2, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 1),
			'shop' => array('id' => 3, 'type' => 'catalog', 'layout_type' => 'custom', 'folder' => 1),
			'old' => array('id' => 5, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 9),
		),
		'files' => array(),
		'short_links' => array(),
		'products' => array('red-shirt' => 20),
		'product_groups' => array(),
		'home_page_id' => 1,
		'gone_pages' => array(5 => true),
		'short_link_patterns' => array('blog/*', 'News_*/archive'),
	);
}

function seo_link_router_parity_resolve($href)
{
	$maps = seo_link_router_parity_maps();
	$env = array('host' => 'example.com', 'path' => '/', 'software_directory' => 'pinegrap');
	$parsed = pg_link_parse($href, $env);

	if ($parsed['result'] !== null) {
		return array($parsed['result']['type'], $parsed['result']['id']);
	}

	$result = pg_link_seo_verdict(pg_link_resolve_item($parsed['item'], $maps), $parsed['item'], $maps);

	return array($result['type'], $result['id']);
}

// An address no name answers but a * pattern does is redirected at the 404,
// so it works; patterns compare without letter case and in a short link's
// stored form, as pg_short_link_match_in() does.
function test_seo_link_router_parity_address_a_pattern_answers_works()
{
	pg_assert_same(array('short_link', 0), seo_link_router_parity_resolve('/blog/2019/hello'), 'a pattern answers');
	pg_assert_same(array('short_link', 0), seo_link_router_parity_resolve('/BLOG/x'), 'without letter case');
	pg_assert_same(array('short_link', 0), seo_link_router_parity_resolve('/news%20old/archive/'), 'in the stored form');
	pg_assert_same(array('unknown', 0), seo_link_router_parity_resolve('/nothing'), 'no pattern answers');
	pg_assert_same(array('unknown', 0), seo_link_router_parity_resolve('/shop/nothing'), 'an unknown catalog item no pattern answers');
	pg_assert_same(array('page', 2), seo_link_router_parity_resolve('/about'), 'a page wins over a pattern');
	pg_assert_same(array('product', 20), seo_link_router_parity_resolve('/shop/red-shirt'), 'a product is untouched');
}

// A page in an archived folder or in the Recycle Bin answers 410 to every
// visitor who cannot edit it: a link to it leads nowhere, and no pattern is
// tried for it (that is only at a 404).
function test_seo_link_router_parity_archived_or_binned_page_is_broken()
{
	pg_assert_same(array('unknown', 0), seo_link_router_parity_resolve('/old'), 'a page gone from visitors');
	pg_assert_same(array('unknown', 0), seo_link_router_parity_resolve('/OLD/'), 'by any spelling');
	pg_assert_same(array('page', 1), seo_link_router_parity_resolve('/'), 'the home page is live');

	$maps = seo_link_router_parity_maps();
	$maps['short_link_patterns'] = array('*');
	$result = pg_link_seo_verdict(pg_link_resolve_item('old', $maps), 'old', $maps);
	pg_assert_same('unknown', $result['type'], 'no pattern for a page gone');
	pg_assert_same('gone', $result['class'], 'told apart from a name nothing answers');

	// Maps without the keys (the prototype viewer's) change nothing.
	unset($maps['gone_pages'], $maps['short_link_patterns']);
	pg_assert_same(array('type' => 'page', 'id' => 5, 'class' => 'page'), pg_link_seo_verdict(pg_link_resolve_item('old', $maps), 'old', $maps), 'no gone pages known');
}

// A file in the Recycle Bin is served to nobody but a signed-in editor
// (get_file.php reads the bin as a private folder): a link to it leads
// nowhere for a visitor, as a link to a deleted file does.
function test_seo_link_router_parity_binned_file_is_broken()
{
	$maps = seo_link_router_parity_maps();
	$maps['files'] = array('logo.png' => 10, 'old.pdf' => 11);
	$maps['gone_files'] = array(11 => true);

	$binned = pg_link_seo_verdict(pg_link_resolve_item('OLD.pdf', $maps), 'OLD.pdf', $maps);
	pg_assert_same(array('unknown', 0, 'gone'), array($binned['type'], $binned['id'], $binned['class']), 'a binned file');

	$live = pg_link_seo_verdict(pg_link_resolve_item('logo.png', $maps), 'logo.png', $maps);
	pg_assert_same(array('file', 10), array($live['type'], $live['id']), 'a file in a folder');
}

// get_page.php reads a path after a page's name only for a catalog, a
// catalog detail page, a form list view and a page of the system layout;
// any other page is looked up by the whole name, slash included, and
// answers 404 (/events/2026 on a calendar view of a custom layout, or
// /contact/ with only a slash).
function test_seo_link_router_parity_path_after_a_custom_page_is_broken()
{
	$maps = seo_link_router_parity_maps();
	$maps['pages']['events'] = array('id' => 6, 'type' => 'calendar view', 'layout_type' => 'custom', 'folder' => 1);
	$maps['pages']['contact'] = array('id' => 7, 'type' => 'standard', 'layout_type' => 'custom', 'folder' => 1);
	$maps['pages']['blog'] = array('id' => 8, 'type' => 'form list view', 'layout_type' => 'custom', 'folder' => 1);

	pg_assert_same('unknown', pg_link_resolve_item('events/2026', $maps)['type'], 'a path after a custom calendar view');
	pg_assert_same('unknown', pg_link_resolve_item('contact/', $maps)['type'], 'a slash after a custom page');
	pg_assert_same(array('page', 7), array_values(array_slice(pg_link_resolve_item('contact', $maps), 0, 2)), 'the custom page itself');
	pg_assert_same(array('page', 2), array_values(array_slice(pg_link_resolve_item('about/', $maps), 0, 2)), 'a slash after a system-layout page');
	pg_assert_same(array('page', 2), array_values(array_slice(pg_link_resolve_item('about/anything', $maps), 0, 2)), 'a path after a system-layout page');
	pg_assert_same(array('page', 3), array_values(array_slice(pg_link_resolve_item('shop/', $maps), 0, 2)), 'a slash after a custom catalog');
	pg_assert_same(array('page', 8), array_values(array_slice(pg_link_resolve_item('blog/', $maps), 0, 2)), 'a slash after a custom form list view');
}

// A product or product group switched off (or in the Recycle Bin, which
// switches it off) answers 410 on the shop's pages: a link to it leads
// nowhere, though its address is still a known name.
function test_seo_link_router_parity_off_sale_item_is_broken()
{
	$maps = seo_link_router_parity_maps();
	$maps['products'] = array('red-shirt' => 20, 'old-shirt' => 21);
	$maps['product_groups'] = array('shirts' => 20, 'old-shirts' => 21);
	$maps['gone_products'] = array(21 => true);
	$maps['gone_product_groups'] = array(21 => true);
	$verdict = function ($item) use ($maps) {
		$result = pg_link_seo_verdict(pg_link_resolve_item($item, $maps), $item, $maps);

		return array($result['type'], $result['id'], $result['class']);
	};

	pg_assert_same(array('unknown', 0, 'gone'), $verdict('shop/old-shirt'), 'a product off sale');
	pg_assert_same(array('unknown', 0, 'gone'), $verdict('shop/old-shirts'), 'a group off sale');
	pg_assert_same(array('product', 20, 'product'), $verdict('shop/red-shirt'), 'a product on sale');
	pg_assert_same(array('product_group', 20, 'product_group'), $verdict('shop/shirts'), 'a group on sale');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/link_resolve.php');
	$body = substr($source, (int) strpos($source, 'function pg_seo_link_maps()'));
	pg_assert_contains("\$maps['gone_products'][", $body, 'the SEO pass reads the products off sale');
	pg_assert_contains("\$maps['gone_product_groups'][", $body, 'and the groups off sale');
}

// An article taken off the site answers 404 at its address on the page that
// shows it, though the page itself is there.
function test_seo_link_router_parity_record_off_the_site_is_broken()
{
	pg_assert_same(
		array('refund-times' => true),
		pg_link_gone_record_names(array('Refund-Times', 'track-a-parcel', ''), array('Track-a-Parcel')),
		'a name a record on the site answers is not gone');

	$maps = pg_link_maps_fold(array(
		'pages' => array(
			'help-article' => array('id' => 1, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 1),
			'blog' => array('id' => 2, 'type' => 'form list view', 'layout_type' => 'system', 'folder' => 1),
			'help-article/refund-times/print' => array('id' => 3, 'type' => 'standard', 'layout_type' => 'system', 'folder' => 1),
		),
		'files' => array(),
		'short_links' => array(),
		'products' => array('gift' => 5),
		'product_groups' => array(),
		'home_page_id' => 0,
		'gone_records' => array(1 => array('refund-times' => true, 'refund-times/print' => true, 'gift' => true)),
	));
	$verdict = function ($item) use ($maps) {
		return pg_link_seo_verdict(pg_link_resolve_item($item, $maps, array('refund-times' => true)), $item, $maps)['class'];
	};

	pg_assert_same('gone', $verdict('help-article/refund-times'), 'withdrawn article');
	pg_assert_same('gone', $verdict('help-article/Refund-Times/'), 'another letter case, a slash at the end');
	pg_assert_same('gone', $verdict('pages/help-article/refund-times'), 'the old address format');
	pg_assert_same('page', $verdict('help-article/track-a-parcel'), 'article on the site');
	pg_assert_same('page', $verdict('help-article'), 'the page itself');
	pg_assert_same('page', $verdict('help-article/refund-times/print'), 'a page named with slashes');
	pg_assert_same('product', $verdict('help-article/gift'), 'a product of the same name');
	pg_assert_same('page', $verdict('blog/refund-times'), 'a page that does not show the record');
}
