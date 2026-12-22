<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the catalog listing's "Pagination" setting and the card's flag
 * for a featured product: pg_catalog_paging_on(), what a listing without
 * page links drops from its layout (_pg_catalog_binding_disabled()), the
 * card under catalog_item_is_featured, and the designer's twins.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_clp_configs()
{
	return array(
		array(array(), true),
		array(array('pagination' => true), true),
		array(array('pagination' => '1'), true),
		array(array('pagination' => ''), true),
		array(array('pagination' => null), true),
		array(array('pagination' => false), false),
		array(array('pagination' => 0), false),
		array(array('pagination' => '0'), false),
	);
}

function _test_clp_nodes()
{
	$el = function ($bindings) {
		return array('type' => 'semantic', 'props' => array('tag' => 'a', '_bindings' => $bindings), 'children' => array());
	};
	return array(
		'page links'  => array(array('type' => 'loop_area', 'props' => array('source' => 'paging.pages'), 'children' => array()), true),
		'previous'    => array($el(array('eo_visible_if' => 'has_prev_page')), true),
		'next'        => array($el(array('eo_visible_if' => 'has_next_page')), true),
		'more'        => array($el(array('eo_visible_if' => 'has_more_pages')), true),
		'next link'   => array($el(array('href' => '__next_page_url')), true),
		'prev link'   => array($el(array('href' => '__prev_page_url')), true),
		'cards'       => array(array('type' => 'loop_area', 'props' => array(), 'children' => array()), false),
		'other list'  => array(array('type' => 'loop_area', 'props' => array('source' => 'catalog.active_filters'), 'children' => array()), false),
		'detail link' => array($el(array('href' => '__detail_url')), false),
		'mark'        => array($el(array('eo_visible_if' => 'catalog_item_is_featured')), false),
		'plain'       => array(array('type' => 'semantic', 'props' => array('tag' => 'p'), 'children' => array()), false),
	);
}

function test_catalog_paging_on()
{
	foreach (_test_clp_configs() as $case) {
		pg_assert_same($case[1], pg_catalog_paging_on($case[0]), json_encode($case[0]));
	}
	pg_assert_true(pg_catalog_paging_on(null), 'no settings');
}

function test_catalog_paging_off_drops()
{
	$context = array('search_ui_enabled' => true, 'filters_ui_enabled' => true);
	foreach (_test_clp_nodes() as $name => $case) {
		pg_assert_same($case[1], _pg_catalog_binding_disabled($case[0], $context + array('paging_ui_enabled' => false)), $name . ', off');
		pg_assert_same(false, _pg_catalog_binding_disabled($case[0], $context + array('paging_ui_enabled' => true)), $name . ', on');
		pg_assert_same(false, _pg_catalog_binding_disabled($case[0], $context), $name . ', a caller that does not say');
	}
}

// The renderer: page 1 whatever the address asks, one page at most.
function test_catalog_paging_wiring()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	pg_assert_contains('$paging_on      = pg_catalog_paging_on($cfg);', $source);
	pg_assert_contains('$current_page   = ($paging_on && isset($_GET[$page_param])) ?', $source);
	pg_assert_contains("'paging_ui_enabled'    => \$paging_on,", $source);
	$cap = strpos($source, 'if (!$paging_on) $total_pages = min(1, $total_pages);');
	$use = strpos($source, '$paging = pg_sw_list_paging($page_param, $current_page, $total_pages);');
	pg_assert_true($cap !== false && $use !== false && $cap < $use, 'capped before the flags and links are made');
}

// A mark under the flag is drawn on a featured row's card only, for a
// product with or without a rating, and for a group.
function test_catalog_featured_card()
{
	$mark = array('type' => 'semantic', 'props' => array('tag' => 'span', 'text' => 'Most chosen', '_bindings' => array('eo_visible_if' => 'catalog_item_is_featured')), 'children' => array());
	$name = array('type' => 'semantic', 'props' => array('tag' => 'h3', 'text' => 'Name'), 'children' => array());
	$cards = _pg_catalog_card_templates(array($mark, $name));
	pg_assert_same(true, $cards['row_flagged']);
	$plain = array('is_bundle' => false, 'has_bundle_saving' => false);
	foreach (array(true, false) as $rated) {
		$html = _pg_catalog_card_for($cards, $rated, $plain, pg_catalog_row_flags(array('__featured' => '1')));
		pg_assert_contains('Most chosen', $html);
		pg_assert_false(strpos($html, 'pg-vis') !== false, 'no marker');
		$html = _pg_catalog_card_for($cards, $rated, $plain, pg_catalog_row_flags(array('__featured' => '0')));
		pg_assert_false(strpos($html, 'Most chosen') !== false, 'not featured');
		pg_assert_contains('Name', $html);
	}
	$group = _pg_catalog_card_for($cards, false, array('no_rating' => false) + $plain, pg_catalog_row_flags(array('__featured' => '1')));
	pg_assert_contains('Most chosen', $group, 'a featured group');
}

// The designer's twins under Node, its switch and its flag.
function test_catalog_paging_designer_twins()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("['catalog_item_is_featured',", $js, 'the flag is offered');
	pg_assert_contains('data-sw-cfg="pagination" data-sw-cfg-kind="bool"\' + (_swCatalogPagingOn(_cfg)', $js, 'the switch');

	pg_assert_contains("'.pagination > .sd-wrap.sd-binding-off > ' + _SD_FX_EL + ' { opacity:.42; filter:grayscale(1); }'", $js, 'an item in a wrapper without a box fades itself');

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return;
	$body = '';
	foreach (array('_sdCatalogBindingDisabled', '_swCatalogPagingOn') as $name) {
		$a = strpos($js, "\n    function " . $name . '(');
		pg_assert_true($a !== false, $name);
		$body .= substr($js, $a, strpos($js, "\n    }\n", $a) - $a + 6);
	}
	$configs = array();
	foreach (_test_clp_configs() as $case) $configs[] = (object) $case[0];
	$nodes = array();
	foreach (_test_clp_nodes() as $case) $nodes[] = $case[0];
	$script = 'var configs = ' . json_encode($configs) . ', nodes = ' . json_encode($nodes) . ";\n"
		. "var ask = function (region, value) { return nodes.map(function (n) { return _sdCatalogBindingDisabled(n, { regionType: region, search_enabled: true, stock_filter_enabled: true, pagination: value }); }); };\n"
		. "console.log(JSON.stringify([configs.map(_swCatalogPagingOn), ask('catalog_listing', false), ask('catalog_listing', undefined), ask('form_list_view', false)]));\n";
	$file = @tempnam(sys_get_temp_dir(), 'pgclp');
	if ($file === false) return;
	file_put_contents($file, $body . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$printed = implode("\n", $out);
	pg_assert_same(0, $code, $printed);
	$res = json_decode($printed, true);
	$want = array();
	foreach (_test_clp_configs() as $case) $want[] = $case[1];
	pg_assert_same($want, $res[0], 'the same settings switch it off');
	$want = array();
	foreach (_test_clp_nodes() as $case) $want[] = $case[1];
	pg_assert_same($want, $res[1], 'the same nodes fade');
	pg_assert_same(array_fill(0, count($want), false), $res[2], 'none while it is on');
	pg_assert_same(array_fill(0, count($want), false), $res[3], 'none in another widget');
}
