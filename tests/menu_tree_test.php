<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the menu tree the classic menu renderers draw from:
 * pg_menu_tree_from_rows() (includes/fn/content.php), and the renderers
 * themselves, get_menu_content() and get_menu_sequence(), which read a menu
 * once per request through pg_menu_tree() instead of a query for every level
 * and every item.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Rows keep the order they came in under each parent; the counts are handed
// through as they are, so an item counted with children another menu holds
// stays a parent.
function test_menu_tree_from_rows()
{
	$rows = array(
		array('id' => '5', 'parent_id' => '0', 'name' => 'First'),
		array('id' => '7', 'parent_id' => '5', 'name' => 'Under first'),
		array('id' => '6', 'parent_id' => '0', 'name' => 'Second'),
		array('id' => '9', 'parent_id' => '5', 'name' => 'Also under first'),
		array('id' => '8', 'parent_id' => '99', 'name' => 'Orphan'),
	);

	$tree = pg_menu_tree_from_rows($rows, array(5 => 2, 6 => 1));

	pg_assert_same(array('First', 'Second'), array_column($tree['children'][0], 'name'), 'top level in the order given');
	pg_assert_same(array('Under first', 'Also under first'), array_column($tree['children'][5], 'name'), 'children in the order given');
	pg_assert_same('Orphan', $tree['children'][99][0]['name'], 'an item whose parent is gone is kept under that id, never reached from the top');
	pg_assert_false(isset($tree['children'][6]), 'no children of its own in this menu');
	pg_assert_same(1, $tree['counts'][6], 'yet counted as a parent, as the per-item count did');
	pg_assert_same('5', $tree['children'][0][0]['id'], 'rows are kept as they came');

	pg_assert_same(array('children' => array(), 'counts' => array()), pg_menu_tree_from_rows(array(), array()), 'an empty menu');
}

// The source of one function, up to the next top-level function.
function menu_tree_test_function_source($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$from = strpos($source, 'function ' . $name . '(');

	if ($from === false) {
		return '';
	}

	$next = preg_match('/\nfunction [a-z_]+\(/', $source, $match, PREG_OFFSET_CAPTURE, $from + 10);

	return $next ? substr($source, $from, $match[0][1] - $from) : substr($source, $from);
}

// Neither renderer asks the database while it walks the menu: both read the
// tree, which reads the menu in two queries (its items, in printing order,
// and the children counted across every menu).
function test_menu_tree_renderers_read_the_tree()
{
	foreach (array('includes/fn/content.php' => 'get_menu_content', 'includes/fn/designer.php' => 'get_menu_sequence') as $file => $function) {
		$section = menu_tree_test_function_source($file, $function);

		pg_assert_true($section !== '', $function . ' is there');
		pg_assert_contains('pg_menu_tree($menu_id)', $section, $function . ' reads the tree');
		pg_assert_false(stripos($section, 'FROM menu_items') !== false, $function . ' queries no menu items itself');
		pg_assert_false(strpos($section, 'mysqli_query') !== false, $function . ' runs no query of its own');
	}

	$tree = menu_tree_test_function_source('includes/fn/content.php', 'pg_menu_tree');

	pg_assert_contains('ORDER BY menu_items.sort_order, menu_items.id', $tree, 'printing order, ties by id');
	pg_assert_same(1, preg_match('/SELECT parent_id, COUNT\(\*\) AS children\s+FROM menu_items\s+WHERE parent_id IN \(/', $tree), 'children counted by parent only, in any menu');
	pg_assert_same(2, substr_count($tree, 'db_items('), 'two queries for a menu');
}

// A page name may hold ?, # or %, so the classic menu links to it as an
// encoded path, as every other page link does; the parent picker lists items
// in the order the site prints them.
function test_menu_page_link_is_encoded()
{
	$section = menu_tree_test_function_source('includes/fn/content.php', 'get_menu_content');

	pg_assert_contains("OUTPUT_PATH . h(encode_url_path(\$menu_item['link_page_name']))", $section, 'the link is the encoded page name');
	pg_assert_contains("PATH . encode_url_path(\$menu_item['link_page_name'])", $section, 'the prefetch note is the same address');
	pg_assert_same('/faq%3F', '/' . encode_url_path('faq?'), 'a question mark stays part of the name');

	$options = menu_tree_test_function_source('includes/fn/content.php', 'get_menu_item_options');

	pg_assert_contains('ORDER BY sort_order, id', $options, 'parent picker in printing order');
}

// The menu items screen lists a menu depth first from the top level, each row
// with its depth (1 = top), from the one query that reads the whole menu.
function test_menu_tree_flatten()
{
	$rows = array(
		array('id' => '5', 'parent_id' => '0', 'name' => 'First'),
		array('id' => '7', 'parent_id' => '5', 'name' => 'Under first'),
		array('id' => '10', 'parent_id' => '7', 'name' => 'Deep'),
		array('id' => '6', 'parent_id' => '0', 'name' => 'Second'),
		array('id' => '9', 'parent_id' => '5', 'name' => 'Also under first'),
		array('id' => '8', 'parent_id' => '99', 'name' => 'Orphan'),
	);

	$flat = pg_menu_tree_flatten($rows);

	pg_assert_same(array('First', 'Under first', 'Deep', 'Also under first', 'Second'), array_column($flat, 'name'), 'depth first, siblings in the order given');
	pg_assert_same(array(1, 2, 3, 2, 1), array_column($flat, 'level'), 'level counts from 1 at the top');
	pg_assert_same('Under first', $flat[1]['name'], 'rows keep their own fields');
	pg_assert_false(in_array('Orphan', array_column($flat, 'name'), true), 'an item whose parent is not in the menu is left out');

	pg_assert_same(array(), pg_menu_tree_flatten(array()), 'an empty menu');
}

// Siblings with the same sort_order come in by id from the query
// (ORDER BY sort_order, id) and keep that order.
function test_menu_tree_flatten_keeps_tie_order()
{
	$rows = array(
		array('id' => '3', 'parent_id' => '0', 'name' => 'A'),
		array('id' => '4', 'parent_id' => '0', 'name' => 'B'),
		array('id' => '11', 'parent_id' => '0', 'name' => 'C'),
	);

	pg_assert_same(array('3', '4', '11'), array_column(pg_menu_tree_flatten($rows), 'id'), 'ties in the order given');
}

// A parent loop is never reached from the top; an item listed twice (a loop
// back to an item already shown) is shown once.
function test_menu_tree_flatten_stops_on_a_loop()
{
	$rows = array(
		array('id' => '1', 'parent_id' => '0', 'name' => 'Top'),
		array('id' => '2', 'parent_id' => '3', 'name' => 'Loop A'),
		array('id' => '3', 'parent_id' => '2', 'name' => 'Loop B'),
		array('id' => '1', 'parent_id' => '1', 'name' => 'Top again'),
	);

	$flat = pg_menu_tree_flatten($rows);

	pg_assert_same(array('Top'), array_column($flat, 'name'), 'loops are left out and an item is shown once');
}

// The screen reads the menu once instead of a query per level and per item.
function test_menu_items_screen_reads_the_menu_once()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_menu_items.php');

	pg_assert_true(strpos($source, 'pg_menu_tree_flatten(') !== false, 'the screen flattens one read');
	pg_assert_false(strpos($source, 'SELECT COUNT(*) FROM menu_items WHERE parent_id') !== false, 'no child count per item');
}

// On a phone the list fits the screen: the date columns step aside below md,
// the link breaks inside its cell, and what is left scrolls inside the card
// instead of the whole page (#8994).
function test_menu_items_screen_fits_a_phone()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_menu_items.php');

	pg_assert_contains('<div class="card-body p-0 position-relative table-responsive">', $source, 'the table scrolls inside its card');
	pg_assert_contains('<th scope="col" class="d-none md:d-table-cell">\' . lang(\'Created\') . \'</th>', $source, 'Created header hidden below md');
	pg_assert_contains('<th scope="col" class="d-none md:d-table-cell">\' . lang(\'Last Modified\') . \'</th>', $source, 'Last Modified header hidden below md');
	pg_assert_same(4, substr_count($source, 'd-none md:d-table-cell'), 'both date headers and both date cells');
	pg_assert_contains('<td class="align-middle text-break">\' . h($link_to_value) . $output_link_note . \'</td>', $source, 'a long address breaks inside its cell');
}

// Which item a menu draws: one linked to a page that is gone never; one with
// security on, or linked to an offline page (Recycle Bin, drafts), only for
// a visitor who may view the page; one linked to no page always.
function test_menu_item_shown()
{
	$item = function ($page_id, $page, $folder = 1, $security = 0) {
		return array('link_page_id' => $page_id, 'link_page_name' => $page, 'link_page_folder_id' => $folder, 'security' => $security);
	};
	$may_view = function ($folder) { return (int) $folder !== 9; };
	$offline = function ($folder) { return in_array((int) $folder, array(8, 9), true); };

	pg_assert_true(pg_menu_item_shown($item(10, 'about'), $may_view, $offline), 'a public page');
	pg_assert_true(pg_menu_item_shown($item(0, null), $may_view, $offline), 'a heading or a URL');
	pg_assert_false(pg_menu_item_shown($item(10, null), $may_view, $offline), 'a deleted page is never a link');
	pg_assert_false(pg_menu_item_shown($item(10, 'members', 9, 1), $may_view, $offline), 'security on, the visitor may not view it');
	pg_assert_true(pg_menu_item_shown($item(10, 'members', 9, 1)), 'security on, no check given');
	pg_assert_false(pg_menu_item_shown($item(10, 'old', 9), $may_view, $offline), 'an offline page, security off, the visitor may not view it');
	pg_assert_true(pg_menu_item_shown($item(10, 'draft', 8), $may_view, $offline), 'an offline page a manager may view');
	pg_assert_true(pg_menu_item_shown($item(10, 'members', 9, 0), $may_view), 'security off and no offline check: as before');
	pg_assert_same('noopener', pg_menu_link_rel('_blank'), 'a new window gets noopener');
	pg_assert_same('', pg_menu_link_rel(''), 'the same window gets none');
}

// The classic menu asks the same question and gives a new window noopener;
// the current item is the first by id, as the Menu widget marks it.
function test_menu_classic_uses_item_shown()
{
	$section = menu_tree_test_function_source('includes/fn/content.php', 'get_menu_content');

	pg_assert_contains("pg_menu_item_shown(\$menu_item, function (\$folder_id) { return check_view_access(\$folder_id) == true; }, 'pg_menu_page_offline')", $section, 'the item check');
	pg_assert_contains('target="_blank" rel="\' . pg_menu_link_rel(\'_blank\') . \'"', $section, 'a new window with noopener');

	$sequence = menu_tree_test_function_source('includes/fn/designer.php', 'get_menu_sequence');

	pg_assert_contains("!pg_menu_page_offline(\$menu_item['link_page_folder_id'])", $sequence, 'an offline page is no step of the sequence');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains('WHERE (link_page_id = ?) AND (menu_id = ?) ORDER BY id LIMIT 1', $page, 'the current item is the first by id');
}

// The pencil on each item of a classic menu opens Edit Menu Item, which
// refuses a user not granted the menu: the menu is drawn in edit mode only
// for a user who may edit it, as its own edit frame already was.
function test_menu_classic_item_pencils_follow_menu_rights()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains("\$menu_editable = (\$mode == 'edit') && ((\$user['role'] < 3) || in_array(\$menu_id, get_items_user_can_edit('menus', \$user['id'])));", $page, 'the rights are read once');
	pg_assert_contains('get_menu_content($menu_id, 0, $current_menu_item_id, $menu_editable, $menu_item_edit_context)', $page, 'the items get pencils only with the rights');
	pg_assert_contains('if ($menu_editable) {', $page, 'the edit frame asks the same');
}

// The menu items screen names an item the site leaves out for its page:
// a page deleted for good, or one in the Recycle Bin or the drafts folder.
function test_menu_item_link_note()
{
	$offline = function ($folder) { return (int) $folder === 9; };

	pg_assert_same('', pg_menu_item_link_note(array('link_page_id' => '0', 'link_page_exists' => null, 'link_page_folder_id' => null), $offline), 'a URL item has no note');
	pg_assert_same('', pg_menu_item_link_note(array('link_page_id' => '5', 'link_page_exists' => '5', 'link_page_folder_id' => '2'), $offline), 'a published page has no note');
	pg_assert_same(lang('Page deleted'), pg_menu_item_link_note(array('link_page_id' => '5', 'link_page_exists' => null, 'link_page_folder_id' => null), $offline), 'a page deleted for good');
	pg_assert_same(lang('Page not published'), pg_menu_item_link_note(array('link_page_id' => '5', 'link_page_exists' => '5', 'link_page_folder_id' => '9'), $offline), 'a page in the bin or drafts');
}

function test_menu_items_screen_shows_link_note()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_menu_items.php');

	pg_assert_contains("pg_menu_item_link_note(\$menu_item, 'pg_menu_page_offline')", $screen, 'the Link cell asks the note');
	pg_assert_contains('LEFT JOIN page ON page.page_id = menu_items.link_page_id', $screen, 'the page is read with the items');
}
