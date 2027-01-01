<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the share buttons of a page (includes/fn/page_share_buttons.php):
 * the types and settings that show them, the markup both the classic and a
 * converted page print, the element a converted page holds and where the
 * move and the editor put it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_share_buttons.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_feed_icon.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_plan.php');

function _psb_simple($services = array('facebook', 'email'))
{
	return array('type' => 'simple', 'services' => $services);
}

// One line, so the indentation of the source is not compared.
function _psb_flat($html)
{
	return trim(preg_replace('/>\s+</', '><', preg_replace('/\s+/', ' ', $html)));
}

// The stored body of $nodes as a visitor's page pass leaves it.
function _psb_pass($nodes, $facts)
{
	$html = _render_tree_node(array('type' => 'root', 'props' => array(), 'children' => $nodes), 0, 0);
	$prev = pg_page_record_begin();
	$html = pg_page_record_mark($html);
	$placed = pg_page_share_placed($html);
	$html = pg_page_facts_apply($html, true, $facts);
	pg_page_record_end($prev);
	return array($html, $placed);
}

function test_page_share_types_and_settings()
{
	foreach (pg_page_share_types() as $type) {
		pg_assert_true(pg_page_share_may($type, 'bottom_left', _psb_simple()), $type);
	}
	pg_assert_same(12, count(pg_page_share_types()));
	foreach (array('login', 'shopping cart', 'search results', '') as $type) {
		pg_assert_false(pg_page_share_may($type, 'bottom_left', _psb_simple()), $type);
	}
	pg_assert_false(pg_page_share_may('catalog', 'disabled', _psb_simple()), 'the design has them off');
	pg_assert_false(pg_page_share_may('catalog', 'top_left', _psb_simple(array())), 'no service is on');
	pg_assert_true(pg_page_share_may('catalog', 'top_left', array('type' => 'advanced', 'services' => array())), 'the site has its own code');
}

function test_page_share_simple_markup()
{
	$style = 'display:inline-block;padding:4px 11px;border-radius:3px;color:#fff;font-family:sans-serif;font-size:13px;text-decoration:none;font-weight:500;background:';
	$box = '<div style="float:left;margin-right:8px;padding-top:.5em;padding-bottom:.5em">';
	$want = '<div class="software_social_networking" style="float: left; margin-top: 1em; margin-bottom: 1em">'
		. $box . '<a href="https://www.facebook.com/sharer/sharer.php?u=https%3A%2F%2Fa.test%2Fshop%3Fb%3D1" target="_blank" rel="noopener" style="' . $style . '#1877f2;">Facebook</a></div>'
		. $box . '<a href="mailto:?body=https%3A%2F%2Fa.test%2Fshop%3Fb%3D1" style="' . $style . '#555;">Email</a></div>'
		. '<div style="clear: both"></div></div><div style="clear: both"></div>';
	pg_assert_same($want, _psb_flat(pg_page_share_buttons_html('top_left', 'https://a.test/shop?b=1', '', _psb_simple())));
	pg_assert_contains('style="float: right;', pg_page_share_buttons_html('bottom_right', 'https://a.test/', '', _psb_simple()));

	$with_feed = _psb_flat(pg_page_share_buttons_html('bottom_left', 'https://a.test/', '/shop?rss=true', _psb_simple()));
	pg_assert_contains('margin-bottom: 1em"><div style="float: left; margin-right: 14px; padding-top: .5em"><a href="/shop?rss=true"><img src="', $with_feed, 'the RSS icon stands first in the buttons');
}

function test_page_share_own_code()
{
	$advanced = array('type' => 'advanced', 'services' => array());
	$code = '<a href="https://s.test/?u={url}">S</a><RSS><a href="{rss_url}">R</a></RSS>';
	pg_assert_same('<div class="software_social_networking" style="float: right; margin-top: 1em; margin-bottom: 1em"><a href="https://s.test/?u=https://a.test/?a=1&amp;b=$1">S</a></div><div style="clear: both"></div>',
		_psb_flat(pg_page_share_buttons_html('bottom_right', 'https://a.test/?a=1&b=$1', '', $advanced, $code)), 'no feed, no part between the rss tags');
	pg_assert_contains('<a href="/shop?rss=true">R</a>', pg_page_share_buttons_html('bottom_right', 'https://a.test/', '/shop?rss=true', $advanced, $code));
	pg_assert_same('', pg_page_share_buttons_html('bottom_right', 'https://a.test/', '', $advanced, ''), 'no code, nothing');
}

// The element is a place the page prints the buttons in, and goes with them.
function test_page_share_element_of_a_converted_page()
{
	list($html, $placed) = _psb_pass(array(pg_page_share_node()), array('__page_share' => '1'));
	pg_assert_true($placed);
	pg_assert_same(pg_page_share_slot(), trim($html), 'nothing around the buttons, and not the picture of the canvas');

	list($html) = _psb_pass(array(pg_page_share_node()), array());
	pg_assert_same('', trim($html), 'no buttons, nothing of the element');

	list(, $placed) = _psb_pass(array(), array('__page_share' => '1'));
	pg_assert_false($placed, 'a page without the element asks for none');

	$prev = pg_page_record_begin();
	$typed = '<p>{pg-rh:__page_share}</p>';
	pg_assert_false(pg_page_share_placed($typed), 'the same words in a comment are no element');
	pg_assert_same($typed, pg_page_facts_apply($typed, true, array('__page_share' => '1')));
	pg_page_record_end($prev);

	// Drawn apart from a page: a converted common region, a pop-up.
	pg_assert_same('<p></p>', pg_page_facts_apply('<p>{pg-rh:__page_share}</p>', true));
}

// Who may edit the page reads its tree: the site's own code is not in it.
function test_page_share_element_keeps_the_sites_code_out()
{
	$node = pg_page_share_node();
	pg_assert_same('__page_share', $node['props']['_bindings']['html']);
	pg_assert_false(strpos($node['props']['html'], 'href'), 'a picture of the buttons, no link');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_share_buttons.php');
	$from = strpos($source, 'function pg_page_share_node()');
	pg_assert_false(strpos(substr($source, $from, strpos($source, "\n}\n", $from) - $from), 'pg_page_share_code'));
}

// The icon stands in the buttons while the page shows them, else alone.
function test_page_share_takes_the_rss_icon_in()
{
	$around = pg_page_type_around('order form', 'bottom_left');
	pg_assert_same(array(0, 2), array(count($around['before']), count($around['after'])));

	list($html) = _psb_pass($around['after'], array('__page_feed' => '/exam?rss=true', '__page_share' => '1'));
	pg_assert_same(pg_page_share_slot(), trim($html));
	list($html) = _psb_pass($around['after'], array('__page_feed' => '/exam?rss=true'));
	pg_assert_contains('software_rss_link', $html);
	pg_assert_false(strpos($html, '__page_share'));
}

function test_page_share_place_in_the_tree()
{
	$share = pg_page_share_node();
	foreach (array('top_left', 'top_right') as $position) {
		$around = pg_page_type_around('photo gallery', $position);
		pg_assert_same(array(array($share), array()), array($around['before'], $around['after']), $position);
	}
	foreach (array('bottom_left', 'bottom_right', 'disabled') as $position) {
		$around = pg_page_type_around('photo gallery', $position);
		pg_assert_same(array(array(), array($share)), array($around['before'], $around['after']), $position);
	}
	pg_assert_same(array('before' => array(), 'after' => array()), pg_page_type_around('login', 'top_left'), 'a type with no buttons');

	$own = array('type' => 'region', '_id' => 'n7', 'props' => array('regionType' => 'system', 'regionName' => ''), 'children' => array());
	$text = array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => 'After'), 'children' => array());
	$ref = array('type' => 'shared_ref', 'props' => array('sharedId' => 5), 'children' => array());
	$around = pg_page_type_around('order form', 'top_right');
	$count = 0;
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'container', 'props' => array(), 'children' => array($own, $text))));
	$out = pg_ltd_type_splice($tree, $ref, $count, $around['after'], $around['before']);
	$kids = $out['children'][0]['children'];
	pg_assert_same(array('custom_html', 'shared_ref', 'software_rss_link', 'paragraph'), array_map(function ($n) {
		return $n['type'] === 'shared_ref' ? 'shared_ref' : ($n['props']['contentType'] ?? $n['props']['cssClass']);
	}, $kids), 'above the widget, the RSS icon under it');
	pg_assert_same('n7', $kids[1]['_id'], 'the widget takes the region\'s id');
}

// The tree the move writes is one the editor saves.
function test_page_share_element_passes_the_save()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	$tree = array('type' => 'root', 'props' => (object) array(), 'children' => array(pg_page_share_node()));
	$check = _validate_and_clean_tree_json(json_encode($tree));
	pg_assert_true($check['ok'], json_encode($check['error'] ?? ''));
	$clean = json_decode($check['cleaned_json'], true);
	pg_assert_same(pg_page_share_node()['props'], $clean['children'][0]['props']);
}

function test_page_share_one_function_for_both_pages()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_same(2, substr_count($page, 'pg_page_share_buttons_html('), 'the System region and the converted page');
	pg_assert_same(0, substr_count($page, 'social_networking_code'));
	pg_assert_same(1, substr_count($page, '= pg_page_share_may($page_type, $social_networking_position, pg_page_share_settings());'));
}

// "Convert to design elements" in the editor gives the move's tree.
function test_page_share_editor_convert()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_same(2, substr_count($js, '_sdClassicKeepAround(selectedNode);'), 'from the starter and from a layout file');
	pg_assert_same(2, preg_match_all('/_sdClassicKeepComments\(selectedNode\);\s+_sdClassicKeepAround\(selectedNode\);/', $js), 'the comments follow the buttons and the icon');
	pg_assert_contains("'classicAround' => ((int)\$user['role'] <= 1) ? pg_page_type_arounds(", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php'));

	$from = strpos($js, 'function _sdClassicKeepAround(');
	$code = substr($js, $from, strpos($js, "\n    }\n", $from) + 6 - $from);
	$out = array();
	$exit = 1;
	@exec('node --version 2>&1', $out, $exit);
	if ($exit !== 0) {
		return;
	}
	$box = pg_page_type_box('calendar view', array());
	$around = pg_page_type_around('calendar view', 'bottom_left') + array('box' => $box['props']);
	$script = $code . '
var around = ' . json_encode($around) . ';
var _design = { classicAround: { 9: around } }, id = 0, drawn = 0;
var gid = function () { return "g" + (++id); };
var render = function () { drawn++; };
var _pgActivePage = function () { return { page_id: 9 }; };
var _backfillIds = function (n) { n._id = gid(); };
var findParent = function (n, root) { return root.children.indexOf(n) === -1 ? null : root; };
var ref = { _id: "r", type: "shared_ref", props: { sharedId: 3 }, children: [] }, comments = { type: "region", props: {} };
var tree = { type: "root", children: [ref, comments] };
_sdClassicKeepAround(ref);
var first = tree.children;
_design = { classicAround: {} };
tree = { type: "root", children: [ref] };
_sdClassicKeepAround(ref);
_sdClassicKeepAround(null);
console.log(JSON.stringify({ kids: first, alone: tree.children.length, drawn: drawn, own: around.after[0]._id === undefined }));';
	$file = tempnam(sys_get_temp_dir(), 'pgpsb');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $exit);
	unlink($file);
	pg_assert_same(0, $exit, implode("\n", array_slice($out, 0, 8)));
	$r = json_decode(implode("\n", $out), true);
	pg_assert_same(4, count($r['kids']), 'the box, the buttons, the icon, the comments');
	pg_assert_same('software_calendar_view', $r['kids'][0]['props']['cssClass']);
	pg_assert_same('r', $r['kids'][0]['children'][0]['_id']);
	pg_assert_same('__page_share', $r['kids'][1]['props']['_bindings']['html']);
	pg_assert_same('software_rss_link', $r['kids'][2]['props']['cssClass']);
	pg_assert_same('region', $r['kids'][3]['type']);
	pg_assert_same(array(1, 1, true), array($r['alone'], $r['drawn'], $r['own']));
}
