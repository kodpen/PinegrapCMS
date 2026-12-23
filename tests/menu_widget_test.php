<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Menu system widget (includes/fn/widgets_menu.php) and its
 * sub-item lists (includes/fn/widgets_lists_menu.php): the rows a menu
 * gives, the item of the page shown, hidden items, the window of a link,
 * the lists drawn level by level, and the places the kind is registered in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A menu as pg_menu_tree() reads it: Home, Shop (Shoes (Boots), Bags),
// Members (security on, page in folder 9), Help (a URL in a new window).
function _mw_items()
{
	$item = function ($id, $parent, $name, $page_id = 0, $page = '', $url = '', $target = 'Same Window', $security = 0, $folder = 1) {
		return array('id' => $id, 'parent_id' => $parent, 'name' => $name, 'link_page_id' => $page_id,
			'link_page_name' => $page, 'link_page_folder_id' => $folder, 'link_url' => $url,
			'link_target' => $target, 'security' => $security, 'class' => '');
	};
	return array(
		$item(1, 0, 'Home', 10, 'home'),
		$item(2, 0, 'Shop'),
		$item(3, 2, 'Shoes', 30, 'shoes'),
		$item(4, 3, 'Boots', 40, 'boots'),
		$item(5, 2, 'Bags', 50, 'bags'),
		$item(6, 0, 'Members', 60, 'members', '', 'Same Window', 1, 9),
		$item(7, 6, 'Directory', 70, 'directory'),
		$item(8, 0, 'Help', 0, '', 'https://example.com/help?a=1&b=2', 'New Window'),
	);
}

function _mw_base()
{
	return defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
}

function test_menu_widget_rows()
{
	$rows = pg_sw_list_menu_rows(_mw_items(), 40);
	pg_assert_same(array(0, 3, 2, 6), array_keys($rows), 'levels by the item they sit under');
	pg_assert_same(array('Home', 'Shop', 'Members', 'Help'), array_column($rows[0], '__menu_item_name'), 'top level in stored order');
	$sources = pg_sw_list_sources();
	$tokens = array_map(function ($pair) { return $pair[0]; }, $sources['menu.children']['tokens']);
	pg_assert_same($tokens, array_keys($rows[0][0]), 'a row carries exactly the descriptor\'s tokens, the name first');

	$shop = $rows[0][1];
	pg_assert_same('#', $shop['__menu_item_url'], 'an item that links nowhere');
	pg_assert_same('1', $shop['__menu_item_has_children'], 'has sub-items');
	pg_assert_same('1', $shop['__menu_item_holds_current'], 'holds the item of the page shown');
	pg_assert_same('1', $rows[2][0]['__menu_item_holds_current'], 'so does every item above it');
	pg_assert_same('1', $rows[3][0]['__menu_item_is_current'], 'the item of the page shown');
	pg_assert_same('', $rows[3][0]['__menu_item_has_children'], 'a leaf');
	pg_assert_same(_mw_base() . 'home', $rows[0][0]['__menu_item_url'], 'a page link');

	$help = $rows[0][3];
	pg_assert_same('https://example.com/help?a=1&b=2', $help['__menu_item_url'], 'a URL, raw: the pass escapes it');
	pg_assert_same('_blank', $help['__menu_item_target'], 'a new window');
	pg_assert_same('', $shop['__menu_item_target'], 'never for an item that links nowhere');
	pg_assert_same('noopener', $help['__menu_item_rel'], 'a new window gets noopener');
	pg_assert_same('', $shop['__menu_item_rel'], 'no rel without a new window');

	// A page name may hold ?, # or %: it is encoded as a path, as the
	// classic menu links it.
	$items = _mw_items();
	$items[0]['link_page_name'] = 'faq?#100%';
	$rows = pg_sw_list_menu_rows($items, 0);
	pg_assert_same(_mw_base() . 'faq%3F%23100%25', $rows[0][0]['__menu_item_url'], 'a page name encoded as a path');
}

function test_menu_widget_rows_access_and_names()
{
	$rows = pg_sw_list_menu_rows(_mw_items(), 0, function ($folder) { return (int)$folder !== 9; },
		function ($name) { return strtoupper($name); });
	pg_assert_same(array('HOME', 'SHOP', 'HELP'), array_column($rows[0], '__menu_item_name'), 'a protected page the visitor may not view is left out, names translated');
	pg_assert_false(isset($rows[6]), 'with everything under it');
	pg_assert_same('', implode('', array_column($rows[0], '__menu_item_is_current')), 'no page: no current item');

	$loop = _mw_items();
	$loop[0]['parent_id'] = 4;
	$loop[] = array('id' => 9, 'parent_id' => 9, 'name' => 'Self', 'link_page_id' => 0, 'link_page_name' => '', 'link_url' => '', 'link_target' => '', 'security' => 0);
	$rows = pg_sw_list_menu_rows($loop, 10);
	pg_assert_same(array('Home'), array_column($rows[4], '__menu_item_name'), 'stored parents that loop end the walk');
	pg_assert_same(array(), pg_sw_list_menu_rows(null, 1), 'no menu');
}

// A deleted page is never a link; an offline page (Recycle Bin, drafts) is
// left out, security on or off, for a visitor who may not view it.
function test_menu_widget_rows_offline_and_deleted()
{
	$items = _mw_items();
	$items[0]['link_page_name'] = null;
	$items[2]['link_page_folder_id'] = 9;
	$rows = pg_sw_list_menu_rows($items, 0, function ($folder) { return (int)$folder !== 9; }, null,
		function ($folder) { return (int)$folder === 9; });
	pg_assert_same(array('Shop', 'Help'), array_column($rows[0], '__menu_item_name'), 'the deleted page and the protected one are left out');
	pg_assert_same(array('Bags'), array_column($rows[2], '__menu_item_name'), 'the offline page is left out with its sub-items');
	pg_assert_false(isset($rows[3]), 'nothing under the offline page');

	$rows = pg_sw_list_menu_rows($items, 0, function ($folder) { return true; }, null, function ($folder) { return (int)$folder === 9; });
	pg_assert_same(array('Shoes', 'Bags'), array_column($rows[2], '__menu_item_name'), 'a manager still sees the offline page');
	pg_assert_same(array('Shop', 'Members', 'Help'), array_column($rows[0], '__menu_item_name'), 'not the deleted one');
}

function test_menu_widget_target_stamp()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'a', '_bindings' => array('href' => '__menu_item_url')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'a', 'target' => '_self', '_bindings' => array('href' => '__menu_item_url')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'a', '_bindings' => array('href' => '__cart_url')), 'children' => array()),
	));
	pg_mw_stamp_targets($tree);
	pg_assert_same('^^__menu_item_target^^', $tree['children'][0]['props']['target'], 'an item\'s link takes its window');
	pg_assert_same('_self', $tree['children'][1]['props']['target'], 'a window the designer set stays');
	pg_assert_false(isset($tree['children'][2]['props']['target']), 'other links are left');
	pg_assert_same('^^__menu_item_rel^^', $tree['children'][0]['props']['rel'], 'an item\'s link takes its rel');
	pg_assert_false(isset($tree['children'][2]['props']['rel']), 'other links keep theirs');
}

// What the renderer does: the main loop over the top level, a list of the
// sub-items in each row and one more inside it, then the finish pass.
function test_menu_widget_lists_drawn()
{
	$link = function ($class) {
		return array('type' => 'semantic', 'props' => array('tag' => 'a', 'cssClass' => $class, 'text' => 'x', 'href' => '#',
			'_bindings' => array('href' => '__menu_item_url', 'text' => '__menu_item_name')), 'children' => array());
	};
	$list = function ($children) {
		return array('type' => 'loop_area', 'props' => array('source' => 'menu.children'), 'children' => $children);
	};
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'ul', 'cssClass' => 'top'), 'children' => array(
			array('type' => 'loop_area', 'props' => array(), 'children' => array(
				array('type' => 'semantic', 'props' => array('tag' => 'li', 'cssClass' => 'item'), 'children' => array(
					$link('l1'),
					$list(array($link('l2'), $list(array($link('l3'))))),
				)),
			)),
		)),
	));
	pg_mw_stamp_targets($tree);
	$by_parent = pg_sw_list_menu_rows(_mw_items(), 0);

	$scope = pg_sw_finish_open(array('sid' => 91, 'kind' => 'menu_region', 'email' => false));
	try {
		$split = _split_widget_tree($tree);
		$tpl = '';
		foreach ($split['loop_children'] as $child) $tpl .= _render_tree_node($child, 0, 0);
		pg_assert_same(array('menu.children' => true), pg_sw_list_wanted('menu'), 'the widget drew a menu list');
		pg_sw_list_publish('menu', array('menu.children' => $by_parent));
		$rows = '';
		foreach ($by_parent[0] as $row) {
			$rows .= pg_sw_sweep_tokens(_pg_sw_fill_tokens(trim($tpl), pg_sw_escape_token_values($row)));
		}
		$html = str_replace('<!--pg-loop-slot-->', $rows, trim(_render_tree_node($split['static_tree'], 0, 0)));
		$html = pg_sw_finish_widget_html($html, $scope);
	} finally {
		pg_sw_finish_close();
	}

	preg_match_all('#class="(l[123])"[^>]*>([^<]*)<#', $html, $m);
	pg_assert_same(array('l1', 'l1', 'l2', 'l3', 'l2', 'l1', 'l2', 'l1'), $m[1], 'the levels nest');
	pg_assert_same(array('Home', 'Shop', 'Shoes', 'Boots', 'Bags', 'Members', 'Directory', 'Help'), $m[2], 'each row lists its own sub-items');
	pg_assert_contains('href="https://example.com/help?a=1&amp;b=2" target="_blank" rel="noopener"', $html, 'escaped once, with its window and noopener');
	pg_assert_false(strpos($html, '<!--pg-') !== false, 'no marker left');
	pg_assert_false(strpos($html, '^^') !== false, 'no token left');
}

function test_menu_widget_registered()
{
	$labels = pg_sw_type_labels();
	pg_assert_true(isset($labels['menu_region']), 'panel label');
	pg_assert_same(array('menu.children'), array_keys(pg_sw_kind_lists('menu_region')), 'offers the sub-item list');
	pg_assert_false(isset(pg_sw_kind_lists('catalog_listing')['menu.children']), 'no other kind does');
	$designer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains("_render_system_widget_menu_region(", $designer, 'dispatched by _expand_system_widgets()');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("{ type: 'menu_region'", $js, 'in SW_TYPES');
	pg_assert_contains("case 'menu_region': {", $js, 'has a starter tree');
	pg_assert_contains("menu_region:       SW_MENU_REGION_TOKEN_GROUPS", $js, 'has a token palette');
	pg_assert_contains("comments_recent: 1, menu_region: 1,", $js, 'draws no Messages block');
}

// A menu item's page that is a draft or in the recycle bin (folder 5 here) is
// shown only to who may view it, even with the item's access switch off.
function test_menu_item_to_a_page_off_the_site()
{
	$visitor = function ($folder) { return (int)$folder === 1; };
	$staff   = function ($folder) { return true; };
	$item = array('link_page_name' => 'launch', 'link_page_folder_id' => 5, 'security' => 0);
	$off = function ($ids) { return function ($folder) use ($ids) { return in_array((int)$folder, $ids, true); }; };

	pg_assert_false(pg_menu_item_shown($item, $visitor, $off(array(5, 7))), 'a draft is not linked for a visitor');
	pg_assert_true(pg_menu_item_shown($item, $staff, $off(array(5, 7))), 'staff who may view the draft see it');
	pg_assert_true(pg_menu_item_shown($item, $visitor, $off(array())), 'not off the site, switch off: shown');
	pg_assert_true(pg_menu_item_shown(array('link_page_name' => 'about', 'link_page_folder_id' => 3, 'security' => 0), $visitor, $off(array(5))), 'switch off: shown');
	pg_assert_false(pg_menu_item_shown(array('link_page_name' => 'about', 'link_page_folder_id' => 3, 'security' => 1), $visitor, $off(array(5))), 'switch on: the folder decides');
	pg_assert_true(pg_menu_item_shown(array('link_page_name' => '', 'link_page_folder_id' => 0, 'security' => 1), $visitor, $off(array(5))), 'no page: shown');

	$items = _mw_items();
	$items[2]['link_page_folder_id'] = 5;
	$rows = pg_sw_list_menu_rows($items, 0, $visitor, null, $off(array(5)));
	pg_assert_same(array('Bags'), array_column($rows[2], '__menu_item_name'), 'the draft and what is under it are left out');
	pg_assert_false(isset($rows[3]));
}

// The item of the page shown is one the visitor sees: a hidden item with a
// lower id, or one under a hidden item, left the whole menu unmarked.
function test_menu_widget_current_item_is_shown()
{
	$item = function ($id, $parent, $page_id, $folder = 1, $security = 0) {
		return array('id' => $id, 'parent_id' => $parent, 'name' => 'I' . $id, 'link_page_id' => $page_id,
			'link_page_name' => $page_id ? 'p' . $page_id : '', 'link_page_folder_id' => $folder, 'link_url' => '',
			'link_target' => 'Same Window', 'security' => $security, 'class' => '');
	};
	// 1 (members only) > 2 (page 50); 3 > 4 (page 50); 5 (page 50); 6 sits under an item that is gone.
	$items = array($item(1, 0, 60, 9, 1), $item(2, 1, 50), $item(3, 0, 0), $item(5, 0, 50), $item(4, 3, 50), $item(6, 99, 70));
	$visitor = function ($folder) { return (int)$folder !== 9; };
	$staff = function ($folder) { return true; };

	pg_assert_same(4, pg_menu_shown_current_id($items, 50, $visitor), 'the first by id the visitor sees');
	pg_assert_same(2, pg_menu_shown_current_id($items, 50, $staff), 'who sees every item gets the first of all');
	pg_assert_same(0, pg_menu_shown_current_id($items, 70, $visitor), 'an item no level draws is not the current one');
	pg_assert_same(0, pg_menu_shown_current_id($items, 0, $visitor), 'no page');
	pg_assert_same(0, pg_menu_shown_current_id(null, 50), 'no menu');

	$rows = pg_sw_list_menu_rows($items, 50, $visitor);
	pg_assert_same('1', $rows[3][0]['__menu_item_is_current'], 'the widget marks it');
	pg_assert_same('1', $rows[0][0]['__menu_item_holds_current'], 'and the item above it');

	pg_assert_contains('pg_menu_shown_current_id(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php'), 'the classic menu asks the same');
}

function _mw_links($node, $class)
{
	$found = array();
	if (isset($node['props']['cssClass'], $node['props']['tag']) && $node['props']['tag'] === 'a'
		&& in_array($class, explode(' ', $node['props']['cssClass']), true)) {
		$found[] = $node;
	}
	foreach (isset($node['children']) ? $node['children'] : array() as $child) {
		$found = array_merge($found, _mw_links($child, $class));
	}
	return $found;
}

// The starter's link of an item without sub-items carries the item's address
// and name beside its condition, and one saved without them gets them back.
function test_menu_widget_starter_plain_link()
{
	require_once PG_FUNCTIONS_DIR . '/includes/designer_import.php';
	require_once PG_FUNCTIONS_DIR . '/includes/fn/widgets_region_starters.php';

	$tree = pg_ltd_widget_tree('menu_region');
	$whole = array('href' => '__menu_item_url', 'text' => '__menu_item_name', 'show_if' => '__menu_item_has_children');
	$links = _mw_links($tree, 'nav-link');
	pg_assert_same($whole, $links[0]['props']['_bindings'], 'address, name and condition');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$at = strpos($js, "case 'menu_region': {");
	pg_assert_contains('p[k] = Object.assign({}, p[k], extra[k]);', substr($js, $at, 2500), 'the editor\'s starter joins them too');

	$saved = array('type' => 'root', 'props' => array(), 'children' => array($links[0], $links[1], $links[0], $links[0]));
	$saved['children'][0]['props']['_bindings'] = array('show_if' => '__menu_item_has_children');
	$saved['children'][2]['props']['_bindings'] = array('show_if' => '__menu_item_has_children');
	$saved['children'][2]['props']['href'] = '/offers';
	$saved['children'][3]['props']['_bindings'] = array('show_if' => '__menu_item_has_children');
	$saved['children'][3]['props']['_bindParams']['show_if']['op'] = 'not_empty';
	pg_mw_heal_starter_links($saved);
	pg_assert_same('__menu_item_url', $saved['children'][0]['props']['_bindings']['href'], 'a saved starter link gets its address');
	pg_assert_same('__menu_item_name', $saved['children'][0]['props']['_bindings']['text'], 'and its name');
	pg_assert_same($links[1], $saved['children'][1], 'the toggle stays');
	pg_assert_false(isset($saved['children'][2]['props']['_bindings']['href']), 'a link with an address of its own stays');
	pg_assert_false(isset($saved['children'][3]['props']['_bindings']['href']), 'so does one with another condition');
}

// An item's anchor names a part of the page: the suffix the widget's own ids
// and anchors take on each row would lead it nowhere.
function test_menu_widget_item_anchor_kept()
{
	$items = array(
		array('id' => 1, 'parent_id' => 0, 'name' => 'Contact', 'link_page_id' => 0, 'link_page_name' => '', 'link_url' => '#contact', 'link_target' => '', 'security' => 0),
		array('id' => 2, 'parent_id' => 1, 'name' => 'Map', 'link_page_id' => 0, 'link_page_name' => '', 'link_url' => '#map', 'link_target' => '', 'security' => 0),
	);
	$rows = pg_mw_hold_anchors(pg_sw_list_menu_rows($items, 0));
	$html = pg_mw_open_anchors(pg_sw_uniquify_loop_row_ids('<a href="' . $rows[0][0]['__menu_item_url'] . '">x</a><button data-bs-target="#sub"></button><a href="#sub">y</a>', 7, 1, 2));
	pg_assert_contains('<a href="#contact">', $html, 'the item\'s anchor');
	pg_assert_contains('href="#sub_pgw7r1_pgw7r1002"', $html, 'the design\'s own anchor follows its row');
	pg_assert_same('#', pg_mw_hold_anchors(pg_sw_list_menu_rows(array(array('id' => 3, 'parent_id' => 0, 'name' => 'Head')), 0))[0][0]['__menu_item_url'], 'an item without a link');

	$list = array('type' => 'loop_area', 'props' => array('source' => 'menu.children'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'a', 'cssClass' => 'sub', 'text' => 'x', 'href' => '#',
			'_bindings' => array('href' => '__menu_item_url', 'text' => '__menu_item_name')), 'children' => array()),
	));
	$scope = pg_sw_finish_open(array('sid' => 92, 'kind' => 'menu_region', 'email' => false));
	try {
		$tpl = _render_tree_node($list, 0, 0);
		pg_sw_list_publish('menu', array('menu.children' => $rows));
		$html = pg_sw_uniquify_loop_row_ids(pg_sw_sweep_tokens(_pg_sw_fill_tokens($tpl, pg_sw_escape_token_values($rows[0][0]))), 92, 1, 0);
		$html = pg_sw_finish_widget_html($html, $scope);
	} finally {
		pg_sw_finish_close();
	}
	pg_assert_contains('href="#map"', $html, 'a sub-item\'s anchor');
	pg_assert_false(strpos($html, 'pg-menu-anchor') !== false, 'no held word left');
}

// The ready layout draws three levels, as the classic menu does: the items
// of the third were on no page once a site's menu became a widget.
function test_menu_widget_starter_third_level()
{
	require_once PG_FUNCTIONS_DIR . '/includes/designer_import.php';
	require_once PG_FUNCTIONS_DIR . '/includes/fn/widgets_region_starters.php';

	$by_parent = pg_sw_list_menu_rows(_mw_items(), 0);
	$tree = pg_ltd_widget_tree('menu_region');
	pg_mw_stamp_targets($tree);
	$scope = pg_sw_finish_open(array('sid' => 93, 'kind' => 'menu_region', 'email' => false));
	try {
		$split = _split_widget_tree($tree);
		$tpl = '';
		foreach ($split['loop_children'] as $child) $tpl .= _render_tree_node($child, 0, 0);
		pg_sw_list_publish('menu', array('menu.children' => $by_parent));
		$rows = '';
		foreach ($by_parent[0] as $row) $rows .= pg_sw_sweep_tokens(_pg_sw_fill_tokens($tpl, pg_sw_escape_token_values($row)));
		$html = pg_sw_finish_widget_html($rows, $scope);
	} finally {
		pg_sw_finish_close();
	}

	preg_match_all('#<a [^>]*>([^<]*)</a>#', $html, $m);
	pg_assert_same(array('Home', 'Shop', 'Shoes', 'Boots', 'Bags', 'Members', 'Directory', 'Help'), $m[1], 'every item once, the third level under the second');
	pg_assert_same(1, substr_count($html, 'list-unstyled ps-3'), 'an item without sub-items draws no empty list');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$at = strpos($js, "case 'menu_region': {");
	pg_assert_same(2, substr_count(substr($js, $at, strpos($js, "case 'affiliate_sign_up_form': {", $at) - $at), "source: 'menu.children'"), 'the editor\'s starter too');
}

// The addresses of rows stored before the save made them whole, and how each
// is drawn: one that leads right already stays letter for letter.
function _mw_stored_addresses()
{
	$path = defined('PATH') ? PATH : '/';

	return array(
		'about-us#team'               => $path . 'about-us#team',
		'about-us'                    => $path . 'about-us',
		'blog/first-post?a=1&b=2'     => $path . 'blog/first-post?a=1&b=2',
		' brochure.pdf '              => $path . 'brochure.pdf',
		'www.example.com'             => 'https://www.example.com',
		'WWW.example.com/a?b=1#c'     => 'https://WWW.example.com/a?b=1#c',
		'/about-us?x=1#team'          => '/about-us?x=1#team',
		' /about-us'                  => ' /about-us',
		'/'                           => '/',
		'//cdn.example.com/a.pdf'     => '//cdn.example.com/a.pdf',
		'\\about-us'                 => '\\about-us',
		'#team'                       => '#team',
		'#'                           => '#',
		'?page=2'                     => '?page=2',
		'./a'                         => './a',
		'../a'                        => '../a',
		'{path}about-us'              => '{path}about-us',
		'mailto:info@example.com'     => 'mailto:info@example.com',
		'tel:+905551112233'           => 'tel:+905551112233',
		'https://example.com/a?b=1#c' => 'https://example.com/a?b=1#c',
		'HTTP://example.com'          => 'HTTP://example.com',
		'javascript:void(0)'          => 'javascript:void(0)',
	);
}

function test_menu_item_old_address_drawn_whole()
{
	foreach (_mw_stored_addresses() as $stored => $drawn) {
		pg_assert_same($drawn, pg_menu_item_url_whole($stored, defined('PATH') ? PATH : '/'), var_export($stored, true));

		$rows = pg_sw_list_menu_rows(array(array('id' => 1, 'parent_id' => 0, 'name' => 'A', 'link_page_id' => 0, 'link_page_name' => '', 'link_url' => $stored, 'link_target' => '', 'security' => 0)), 0);
		pg_assert_same($drawn, $rows[0][0]['__menu_item_url'], 'the Menu widget: ' . var_export($stored, true));
	}

	pg_assert_same('', pg_menu_item_url_whole('', '/'), 'no address stays none');
	pg_assert_same('  ', pg_menu_item_url_whole('  ', '/'), 'and so do spaces');
	pg_assert_same('/shop/about-us', pg_menu_item_url_whole('about-us', '/shop/'), 'a site in a folder');

	$long = str_repeat('a', 255);
	pg_assert_same('/' . $long, pg_menu_item_url_whole($long, '/'), 'drawn whole at the column limit too');

	$classic = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
	pg_assert_contains("\$link_url = pg_menu_item_url_whole(\$menu_item['link_url'], PATH);", $classic, 'the classic menu');
	pg_assert_contains('$output_link_href = h($link_url);', $classic, 'prints it');
	pg_assert_contains('pg_speculation_note(array($link_url));', $classic, 'and prefetches it');
	pg_assert_contains("pg_menu_item_url_whole(\$row['link_url'], PATH)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/menus.php'), 'the API says where the item leads');
}
