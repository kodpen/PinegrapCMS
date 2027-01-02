<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the layouts of the widgets a bulk move makes from the classic
 * Menu, Menu Sequence, Login, Cart and Tag Cloud regions in a design that
 * keeps its classic theme (includes/fn/legacy_region_starters.php): they draw
 * the markup the region drew, which the theme's stylesheet and scripts know.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_region_starters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');

// A tree drawn as its widget draws it, white space between tags left out.
function _lrs_draw($tree, $flags, $values = array(), $kind = 'cart_link')
{
	_eo_apply_visibility_bindings($tree, $flags);
	$scope = pg_sw_finish_open(array('sid' => 7, 'kind' => $kind, 'email' => false));
	try {
		$html = _render_tree_node(_split_widget_tree($tree)['static_tree'], 0, 0);
		$html = pg_sw_finish_widget_html(_pg_member_apply_tokens(str_replace('<!--pg-loop-slot-->', '', $html), $values), $scope);
	} finally {
		pg_sw_finish_close();
	}
	return trim(preg_replace(array('/ data-pg-bind="[^"]*"/', '/>\s+</'), array('', '><'), $html));
}

function _lrs_item($id, $parent, $name, $page_id, $url = '', $class = null)
{
	return array('id' => $id, 'parent_id' => $parent, 'name' => $name, 'link_page_id' => $page_id, 'link_page_name' => $page_id ? 'p' . $page_id : '',
		'link_page_folder_id' => 1, 'link_url' => $url, 'link_target' => 'Same Window', 'security' => 0, 'class' => $class);
}

function test_lrs_only_a_design_on_bootstrap_gets_the_editors_starters()
{
	pg_assert_true(pg_lrs_keeps_classic_theme(array('style_layout' => 'custom', 'style_framework' => 'bootstrap5')), 'a classic style: its design becomes a Legacy one');
	pg_assert_true(pg_lrs_keeps_classic_theme(array('style_layout' => 'visual_designer', 'style_framework' => 'legacy')));
	pg_assert_false(pg_lrs_keeps_classic_theme(array('style_layout' => 'visual_designer', 'style_framework' => 'bootstrap5')));
	foreach (array('ad_region', 'comments', 'catalog_listing') as $kind) pg_assert_same(null, pg_lrs_kind_tree($kind), $kind . ' keeps the editor\'s starter');
}

// The classes the classic menu wrote, in its order.
function test_lrs_menu_item_classes()
{
	pg_assert_same('top_level current here first parent vip gold', pg_menu_item_class('vip gold', true, true, 'here', true, true));
	pg_assert_same('top_level', pg_menu_item_class(null, true, false, 'here', false, false));
	pg_assert_same('', pg_menu_item_class('', false, false, null, false, false));

	$rows = pg_sw_list_menu_rows(array(_lrs_item(1, 0, 'A', 10), _lrs_item(2, 0, 'B', 0, '', 'x'), _lrs_item(3, 2, 'C', 30)), 30, null, null, null, 'here');
	pg_assert_same(array('top_level first', 'top_level parent x'), array_column($rows[0], '__menu_item_class'));
	pg_assert_same('current here first', $rows[2][0]['__menu_item_class']);
}

function test_lrs_menu_draws_the_classic_list()
{
	$tree = pg_lrs_kind_tree('menu_region', array('class' => 'main'));
	pg_assert_true(pg_mw_has_classic_list($tree, 'site-menu'), 'the renderer knows the list');
	pg_assert_false(pg_mw_has_classic_list(pg_ltd_widget_tree('menu_region'), 'site-menu'), 'the editor\'s starter has none');
	pg_assert_true(pg_mw_has_classic_list(array('props' => array('id' => 'software_menu_site-menu')), 'site-menu'));
	pg_assert_false(pg_mw_has_classic_list(array('props' => array('id' => 'software_menu_other')), 'site-menu'), 'another menu\'s list');
	pg_assert_same('software_menu main', $tree['children'][0]['props']['cssClass']);

	$items = array(_lrs_item(1, 0, 'Home', 10), _lrs_item(2, 0, 'Shop', 0), _lrs_item(3, 2, 'Shoes', 0, '#shoes'), _lrs_item(4, 3, 'Boots', 40), _lrs_item(5, 4, 'Red', 50), _lrs_item(6, 5, 'Deep', 60));
	$by_parent = pg_mw_hold_anchors(pg_sw_list_menu_rows($items, 10), 'empty');
	$scope = pg_sw_finish_open(array('sid' => 7, 'kind' => 'menu_region', 'email' => false));
	try {
		$tpl = '';
		foreach (_split_widget_tree($tree)['loop_children'] as $child) $tpl .= _render_tree_node($child, 0, 0);
		pg_sw_list_publish('menu', array('menu.children' => $by_parent));
		$html = '';
		foreach ($by_parent[0] as $row) $html .= pg_sw_sweep_tokens(_pg_sw_fill_tokens($tpl, pg_sw_escape_token_values($row)));
		$html = pg_sw_finish_widget_html($html, $scope);
	} finally {
		pg_sw_finish_close();
	}
	// Nothing stands between two elements, as in the classic menu.
	$html = preg_replace('/ data-pg-bind="[^"]*"/', '', $html);
	$base = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
	pg_assert_same('<li class="top_level current first"><a class="top_level current first" href="' . $base . 'p10">Home</a></li>'
		. '<li class="top_level parent"><a class="top_level parent" href="javascript:void(0)">Shop</a><ul>'
		. '<li class="first parent"><a class="first parent" href="#shoes">Shoes</a><ul>'
		. '<li class="first parent"><a class="first parent" href="' . $base . 'p40">Boots</a><ul>'
		. '<li class="first parent"><a class="first parent" href="' . $base . 'p50">Red</a><ul>'
		. '<li class="first"><a class="first" href="' . $base . 'p60">Deep</a></li></ul></li></ul></li></ul></li></ul></li>', $html);
}

// An accordion's parents lead nowhere; a widget without the list as before.
function test_lrs_menu_addresses()
{
	$rows = pg_sw_list_menu_rows(array(_lrs_item(1, 0, 'A', 10), _lrs_item(2, 1, 'B', 0)), 0);
	pg_assert_same('pg-menu-void', pg_mw_hold_anchors($rows, 'parents')[0][0]['__menu_item_url']);
	pg_assert_same($rows[0][0]['__menu_item_url'], pg_mw_hold_anchors($rows, 'empty')[0][0]['__menu_item_url']);
	pg_assert_same('pg-menu-void', pg_mw_hold_anchors($rows, 'empty')[1][0]['__menu_item_url']);
	pg_assert_same('#', pg_mw_hold_anchors($rows)[1][0]['__menu_item_url']);
}

function test_lrs_menu_effect_script()
{
	$menu = array('name' => 'm"</script>', 'effect' => 'Pop-up', 'first_level_popup_position' => 'Bottom', 'second_level_popup_position' => 'Right');
	$script = pg_menu_effect_script($menu);
	pg_assert_contains('effect: "popup", first_level_popup_position: "bottom", second_level_popup_position: "right"', $script);
	pg_assert_same(1, substr_count($script, '</script>'), 'a name cannot end the script');
	pg_assert_contains('effect: "accordion"', pg_menu_effect_script(array('effect' => 'Accordion') + $menu));
	pg_assert_same('', pg_menu_effect_script(array('effect' => '') + $menu), 'no effect: nothing is printed');
}

function test_lrs_menu_sequence()
{
	$values = array('__previous_url' => '/a', '__next_url' => '/c');
	$tree = pg_lrs_kind_tree('menu_sequence_region');
	pg_assert_same('<div class="software_menu_sequence"><a class="previous" href="/a">&lt;</a><span>' . "\u{00A0}\u{00A0}\u{00A0}" . '</span><a class="next" href="/c">&gt;</a></div>',
		_lrs_draw($tree, array('in_sequence' => true, 'has_previous' => true), $values));
	pg_assert_same('<div class="software_menu_sequence"><a class="next" href="/c">&gt;</a></div>', _lrs_draw($tree, array('in_sequence' => true, 'has_previous' => false), $values));
	pg_assert_same('', _lrs_draw($tree, array('in_sequence' => false, 'has_previous' => false), $values));
}

function test_lrs_cart()
{
	$tree = pg_lrs_kind_tree('cart_link');
	pg_assert_same('<div class="software_cart_region empty"></div>', _lrs_draw($tree, array('cart_has_items' => false, 'cart_is_empty' => true)));
	$one = _lrs_draw($tree, array('cart_has_items' => true, 'cart_is_empty' => false), array('__cart_url' => '/cart', '__cart_count' => '1', '__cart_subtotal' => '₺299,95'));
	$two = _lrs_draw($tree, array('cart_has_items' => true, 'cart_is_empty' => false), array('__cart_url' => '/cart', '__cart_count' => '2', '__cart_subtotal' => '€10'));
	pg_assert_contains('<div class="software_cart_region full"><a class="cart-url" href="/cart">', $one);
	pg_assert_contains('<span class="cart-number-of-items">1</span><span class="items">' . lang(array('string' => 'Item{suffix:1}', 'suffix' => '')) . "\u{00A0}</span>" . '<span class="cart-subtotal-prices">₺299,95</span>', $one);
	pg_assert_contains('<span class="items">' . lang(array('string' => 'Item{suffix:1}', 'suffix' => 's')) . "\u{00A0}</span>", $two);
	pg_assert_same(1, substr_count($two, 'class="items"'));
}

// The region's header and footer are two halves of one piece of markup.
function test_lrs_login()
{
	$row = array('not_logged_in_header' => '<a href="{path}in"><i class="ti-user">&nbsp;</i> My Account</a>', 'not_logged_in_footer' => '', 'login_form' => 0,
		'logged_in_header' => '<a href="{path}me"><i class="ti-user">&nbsp;</i>', 'logged_in_footer' => '</a>&middot; <a href="{path}out">logout</a>');
	$tree = pg_lrs_kind_tree('login_region', $row);
	pg_assert_same('<div class="software_login_region"><a href="{path}in"><i class="ti-user">' . "\u{00A0}" . '</i> My Account</a></div>',
		str_replace('&nbsp;', "\u{00A0}", _lrs_draw($tree, array('is_signed_out' => true, 'is_signed_in' => false))));
	$in = _lrs_draw($tree, array('is_signed_out' => false, 'is_signed_in' => true, 'has_badge' => true),
		array('__user_username' => 'jane', '__user_badge' => 'Gold Member', '__user_badge_class' => pg_user_badge_class('Gold Member')));
	pg_assert_contains('<a href="{path}me"><i class="ti-user">' . "\u{00A0}" . '</i>', $in);
	pg_assert_contains('<span>jane</span><span class="software_badge Gold_Member">Gold Member</span>', $in);
	pg_assert_contains('<a href="{path}out">logout</a>', $in);
	pg_assert_same('', pg_user_badge_class(''));

	$form = _pg_member_controls(pg_lrs_kind_tree('login_region', array('login_form' => 1) + $row));
	pg_assert_same(array('email', 'password', 'remember_me'), array_values(array_map(function ($c) { return $c['name']; }, $form)), 'the fields the widget puts its form around');

	// Markup that cannot be read as elements is kept as written.
	$raw = _lrs_draw(pg_lrs_kind_tree('login_region', array('logged_in_header' => '<textarea>', 'logged_in_footer' => '</textarea>') + $row),
		array('is_signed_out' => false, 'is_signed_in' => true, 'has_badge' => false), array('__user_username' => 'jane'));
	pg_assert_contains('<textarea>', $raw);
	pg_assert_false(strpos($raw, 'pg-region') !== false, 'no placeholder on the page');

	pg_assert_same('', _lrs_draw(pg_lrs_kind_tree('login_region'), array('is_signed_out' => true)), 'a region that is gone drew nothing');
}

function test_lrs_tag_cloud()
{
	$tree = pg_lrs_kind_tree('tag_cloud_region');
	pg_assert_same('software_tag_cloud', $tree['children'][0]['props']['cssClass']);
	$link = $tree['children'][0]['children'][0]['children'][0];
	pg_assert_contains('style="font-size: 150% !important"', _pg_sw_fill_tokens(_render_tree_node($link, 0, 0), array('__tag_size' => '150')));
}

// The run asks for them, and tells what still changes its look.
function test_lrs_wiring()
{
	$run = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	pg_assert_contains('$classic ? pg_lrs_tree($t) : null', $run);
	pg_assert_contains('style_layout, style_framework', $run);
	$plan = pg_ltd_plan_style(array('frame' => array('designer' => array(), 'page_regions' => 0, 'widgets' => array(
		array('type' => 'menu', 'name' => 'Main', 'kind' => 'menu_region', 'key' => 'menu_name'),
		array('type' => 'ad', 'name' => 'Top', 'kind' => 'ad_region', 'key' => 'ad_region_name')))));
	$rows = array_column(pg_ltd_plan_groups(array('kind' => 'style', 'name' => 'S') + $plan)['editable'], null, 'key');
	pg_assert_same(array('Main'), $rows['widgets']['names']);
	pg_assert_same(array('Top'), $rows['new_look']['names']);
	pg_assert_contains(h($rows['new_look']['reason']), pg_ltd_plan_groups_html(pg_ltd_plan_groups(array('kind' => 'style', 'name' => 'S') + $plan)));
}
