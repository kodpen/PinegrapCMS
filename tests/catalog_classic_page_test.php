<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the catalog widgets built from a classic shop page (their
 * setting classic_page, includes/fn/catalog_classic_page.php): they carry
 * the classic page's blocks alone, from both layout sources, and a widget
 * built from the starter keeps what it had.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_classic_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_share_buttons.php');

// The widget the move makes of a shop page: from its own file, or from the
// stock layout without one.
function _test_ccp_widget($type, $file)
{
	$kind = ($type === 'catalog') ? 'catalog_listing' : 'catalog_item_view';
	$facts = array('type' => $type, 'cfg' => array(), 'tree' => array(), 'state' => array());
	$starters = array($kind => pg_sw_starters($kind)[0]['tree'] ?? array('type' => 'root', 'props' => array(), 'children' => array()));
	return $file
		? pg_ltd_type_file_widget(array('kind' => $kind), $facts, (string)file_get_contents(PG_FUNCTIONS_DIR . '/data/backups/english_default/layouts/' . $file . '.php'), $starters)
		: pg_ltd_type_widget(array('kind' => $kind), $facts, $starters);
}

// The blocks the site draws for a widget's stored tree.
function _test_ccp_drawn($widget)
{
	return pg_sw_default_parts_apply(json_encode($widget['tree']), $widget['cfg']['regionType'], $widget['cfg']);
}

function test_ccp_converted_pages_carry_only_classic_blocks()
{
	foreach (array(array('catalog', 999), array('catalog', 985), array('catalog', 0), array('catalog detail', 986), array('catalog detail', 1002), array('catalog detail', 0)) as $case) {
		$label = $case[0] . ' ' . $case[1];
		$widget = _test_ccp_widget($case[0], $case[1]);
		pg_assert_true(is_array($widget), $label . ': converts');
		$drawn = _test_ccp_drawn($widget);
		foreach (array('catalog.crumbs', 'product.related', 'Frequently bought together', '__variant_picker', 'no_variant_choice') as $added) {
			pg_assert_false(strpos($drawn, $added) !== false, $label . ': no ' . $added);
		}
		pg_assert_false(strpos($drawn, 'comments_block') !== false, $label . ': the comments stand on the page, under the feed icon');
	}
}

function test_ccp_other_widgets_keep_their_blocks()
{
	$list = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'loop_area', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'p', 'cssClass' => '', 'text' => 'A'), 'children' => array())))));
	pg_assert_contains('catalog.crumbs', pg_sw_default_parts_apply(json_encode($list), 'catalog_listing', array()));
	pg_assert_contains('product.related', pg_sw_default_parts_apply(json_encode($list), 'catalog_item_view', array()));
	pg_assert_same(null, pg_layout_type_stock_code('form list view'), 'another type is built from its starter');
}

function _test_ccp_attributes()
{
	return pg_classic_page_attributes(
		array(4 => array('label' => 'Color:', 'options' => array(10 => 'Mocha', 11 => 'Green')), 7 => array('label' => 'Size', 'options' => array(20 => 'One')), 8 => array('label' => 'Arms & legs', 'options' => array(30 => 'With', 31 => 'None'))),
		array(4 => array('default_option_id' => '11')), array(8 => array('id' => 31)));
}

// The option a page opens with: the group's default, the only one, none.
function test_ccp_preselected_option()
{
	$attributes = _test_ccp_attributes();
	pg_assert_same(array(4 => 11, 7 => 20), array_map('intval', pg_classic_page_picked($attributes)));
	pg_assert_same(array(4 => 10, 7 => 20, 8 => 30), array_map('intval', pg_classic_page_picked($attributes, array(4 => 10, 8 => 30))), 'the product a refused add to cart named');
	$attributes[0]['default_option_id'] = '99';
	pg_assert_same(array(7 => 20), array_map('intval', pg_classic_page_picked($attributes)), 'a default no product has');
	pg_assert_same(array('0', '1'), array_column($attributes[2]['options'], 'no_value'));
}

function test_ccp_option_rows()
{
	$row = '<i><!--pg-option-row--><div class="attribute_^^__choice_id^^">^^__choice_label^^<select>^^__choice_options_html^^</select></div><!--/pg-option-row--></i>';
	$attributes = _test_ccp_attributes();
	$html = pg_classic_page_option_rows($row, $attributes, pg_classic_page_picked($attributes));
	pg_assert_contains('<div class="attribute_4">Color:<select><option value="10">Mocha</option><option value="11" selected>Green</option></select></div>', $html);
	pg_assert_contains('<div class="attribute_8">Arms &amp; legs<select><option value=""></option><option value="30">With</option>', $html, 'nothing picked: an empty one first');
	pg_assert_same('<i></i>', pg_classic_page_option_rows($row, array(), array()));
}

// The option script finds a value by its class: the binding gives it.
function test_ccp_bound_elements_get_the_script_class()
{
	$node = pg_classic_page_node(array('type' => 'semantic', 'props' => array('tag' => 'h1', 'cssClass' => 'mine', '_bindings' => array('text' => '__short_description')), 'children' => array()));
	pg_assert_same('mine short_description', $node[0]['props']['cssClass']);
	$again = pg_classic_page_node($node[0]);
	pg_assert_same('mine short_description', $again[0]['props']['cssClass'], 'once');
	$row = pg_classic_page_node(array('type' => 'semantic', 'props' => array('tag' => 'div', '_bindings' => array('section' => 'variant_row')), 'children' => array()));
	pg_assert_same(array(3, 'attribute_^^__choice_id^^ attribute_row'), array(count($row), $row[1]['props']['cssClass']));
}

function test_ccp_groups_are_one_flat_list()
{
	$html = pg_classic_page_groups_html(array(
		array('id' => '37', 'name' => 'Shop', 'address_name' => 'shop', 'level' => 0),
		array('id' => '27', 'name' => 'Gifts & more', 'address_name' => 'gifts', 'level' => 1),
		array('id' => '28', 'name' => 'Office', 'address_name' => 'office', 'level' => 1),
	), '/shop-page/', '?previous_url_id=2', array('28', '27'));
	pg_assert_same('<li><a href="/shop-page/shop?previous_url_id=2"> Shop </a></li>'
		. '<li class="active"><a href="/shop-page/gifts?previous_url_id=2" style="padding-left: 2em"> Gifts &amp; more </a></li>'
		. '<li><a href="/shop-page/office?previous_url_id=2" style="padding-left: 2em"> Office </a></li>', $html, 'the first of the product\'s groups alone is marked');
}

function test_ccp_recipients_and_unbound()
{
	pg_assert_same('<option value="" selected></option><option value="myself">myself</option>', pg_classic_page_recipients(array('' => '', 'myself' => 'myself'), ''));
	pg_assert_same('<div class="details mt32"></div>', pg_classic_page_unbound('<div class="details mt32" data-pg-bind="text:details"></div>'));
}

// Groups and products stand in one order, whichever loop drew their cards.
function test_ccp_list_keeps_the_one_order()
{
	$list = pg_classic_page_list_of(array(
		array('type' => 'product group', 'id' => '27', 'name' => 'Gifts'),
		array('type' => 'product', 'id' => '45', 'name' => 'Pen'),
		array('type' => 'product group', 'id' => '28', 'name' => 'Office'),
		array('type' => 'product', 'id' => '28', 'name' => 'Same number as a group'),
	), 4, 4);
	pg_assert_same(array(array(27, 28), array(45, 28), false), array($list['groups'], $list['products'], $list['limited']));
	$list['cards'] = array('product' => array(28 => 'd', 45 => 'b'), 'product group' => array(27 => 'a', 28 => 'c'));
	pg_assert_same('abcd', pg_classic_page_cards($list));
	unset($list['cards']['product'][45]);
	pg_assert_same('acd', pg_classic_page_cards($list), 'a card that was not drawn leaves no gap');
}

// A search that found more than it lists says so over the list.
function test_ccp_search_that_lists_its_best()
{
	$rows = array(array('type' => 'product', 'id' => '1'));
	pg_assert_same('', pg_classic_page_best_note(pg_classic_page_list_of($rows, 1, 1), 'box'));
	pg_assert_contains('a &lt; b', pg_classic_page_best_note(pg_classic_page_list_of($rows, 1, 130), 'a < b'));
}

// The classic search form's names do not go along beside the widget's own.
function test_ccp_old_search_names()
{
	pg_assert_same(array('985_query', '985_submit', '985_clear', '985_simple_submit', '985_simple_clear'), pg_classic_page_search_names('985'));
}

// An old address is searched for; the widget's own search box wins over it.
function test_ccp_old_search_address()
{
	$renderer = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	pg_assert_contains("if (\$_pg_classic && \$search_query === '') \$search_query = pg_classic_page_old_query(", $renderer);
	$kept = $_GET;
	$_GET = array('query' => '', '985_query' => 'office');
	pg_assert_same('', pg_classic_page_old_query(985, true), 'the box was emptied');
	$_GET = $kept;
}

// The group of a page without a product prints neither its line nor a way to
// order one.
function test_ccp_group_without_a_product()
{
	$flags = array_merge(pg_civ_layout_flags(true, 0, 1, true, '/shop', true), pg_classic_page_no_product_flags());
	pg_assert_same(array(false, true, false, false, true), array($flags['has_products'], $flags['no_products'], $flags['has_product_row'], $flags['has_recipient_choice'], $flags['has_back_button']));
}

// The line of a donation whose amount the visitor types has no price.
function test_ccp_line_without_a_price()
{
	$lines = pg_classic_page_line_prices(array(array('__product_line_price_html' => '$0.00', '__product_line_name' => 'Gift')), array(array('id' => 5, 'amount_asked' => '1')), array(5 => 0), array());
	pg_assert_same('', $lines[0]['__product_line_price_html']);
}

// A converted shop page answers for its own type, a designed one never.
function test_ccp_answers_on_the_converted_page_alone()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');
	pg_assert_same(true, pg_converted_page_is(array('page_type' => 'catalog', 'page_home' => 'no'), 'catalog_listing'));
	pg_assert_same(false, pg_converted_page_is(array('page_type' => 'standard', 'page_home' => 'no'), 'catalog_listing'));
	pg_assert_same(false, pg_converted_page_is(array('page_type' => 'catalog detail', 'page_home' => 'no'), 'catalog_listing'));
}

// The classic page writes its feed icon, then its comments.
function test_ccp_comments_stand_under_the_feed_icon()
{
	$region = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'region', 'props' => array('regionType' => 'system', 'regionName' => ''), 'children' => array())));
	foreach (array('catalog', 'catalog detail') as $type) {
		$done = false;
		$tree = pg_ltd_type_comments($region, $done);
		$around = pg_page_type_around($type, 'bottom_left');
		$count = 0;
		$tree = pg_ltd_type_splice($tree, array('type' => 'shared_ref', 'props' => array('sharedId' => 5), 'children' => array()), $count, $around['after'], $around['before']);
		$kinds = array_map(function ($node) {
			return $node['props']['regionType'] ?? ($node['props']['_bindings']['href'] ?? ($node['props']['_bindings']['html'] ?? $node['type']));
		}, $tree['children']);
		pg_assert_same('shared_ref', $kinds[0], $type);
		pg_assert_same('comments_block', end($kinds), $type . ': ' . json_encode($kinds));
		pg_assert_contains('feed', json_encode($tree['children'][count($kinds) - 2]), $type . ': the icon right above');
	}
}

// A layout that ends its group links with a place on the page keeps it.
function test_ccp_group_links_keep_the_layouts_anchor()
{
	$file = '<ul><?php foreach($product_groups as $product_group): ?><li><a href="<?=h($product_group[\'url\'])?>#shelf-1"><?=h($product_group[\'name\'])?></a></li><?php endforeach ?></ul>';
	pg_assert_same('shelf-1', pg_layout_convert('catalog', $file)['cfg']['group_anchor'] ?? null);
	pg_assert_false(isset(pg_layout_convert('catalog', str_replace('#shelf-1', '', $file))['cfg']['group_anchor']));
}
