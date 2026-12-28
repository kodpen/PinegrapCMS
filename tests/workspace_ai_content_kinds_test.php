<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site content's writes an assistant proposes
 * (includes/workspace/ai_content_kinds.php): the permission Pinegrap AI's
 * application needs, a menu item's link and the items a delete takes, the
 * request a short link is read with, the folders a change may not touch,
 * the tiers a leave and a channel agent meet, and the hooks that join the
 * kinds to the change catalogue and to search_records.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai_site.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Pinegrap AI proposes a menu item, a short link or a folder only with
// pages:read and pages:write; the refusal names what is missing.
function test_ws_ai_content_scope_refusal_names_the_permission()
{
	foreach (array('menu_item', 'short_link', 'folder') as $kind) {
		pg_assert_same('', ws_ai_store_scope_refusal($kind, array('pages:read', 'pages:write')), $kind . ' with both page permissions');
		pg_assert_contains('pages:write', ws_ai_store_scope_refusal($kind, array('pages:read')), $kind . ' without the write');
	}

	$refused = ws_ai_store_scope_refusal('short_link', array());
	pg_assert_contains('pages:read and pages:write', $refused, 'both are named');
	pg_assert_contains('Site Settings > Assistants and agents', $refused, 'where it is granted');
}

// An application's proposal asks the kind's own read scope.
function test_ws_ai_content_proposals_ask_pages_read()
{
	$types = ws_ai_content_kinds();

	foreach (array('menu_item', 'short_link', 'folder') as $kind) {
		pg_assert_same(array('pages:read'), ws_proposal_scopes(array(array('type' => $kind)), $types), $kind);
	}
}

// A page clears the address and an address the page; both at once is refused.
function test_ws_ai_content_menu_link()
{
	pg_assert_same(array('link_page_id' => 12, 'link_url' => ''), ws_ai_content_menu_link(array('page_id' => 12)), 'a page');
	pg_assert_same(array('link_url' => '/contact', 'link_page_id' => 0), ws_ai_content_menu_link(array('url' => ' /contact ')), 'an address');
	pg_assert_true(isset(ws_ai_content_menu_link(array('page_id' => 3, 'url' => 'https://x.test'))['error']), 'both');
	pg_assert_same(array(), ws_ai_content_menu_link(array('name' => 'Home')), 'no link named leaves it');
	pg_assert_same(array('link_page_id' => 0, 'link_url' => ''), ws_ai_content_menu_link(array('page_id' => 0, 'url' => '')), 'both cleared');
}

// A delete takes the items under the item; a move under itself is refused.
function test_ws_ai_content_menu_tree()
{
	$parents = array(1 => 0, 2 => 1, 3 => 2, 4 => 0, 5 => 1);
	$branch = ws_ai_content_menu_branch($parents, 1);
	sort($branch);
	pg_assert_same(array(1, 2, 3, 5), $branch, 'the item and its branch');
	pg_assert_same(array(4), ws_ai_content_menu_branch($parents, 4), 'a leaf');
	pg_assert_true(ws_ai_content_menu_under_itself($parents, 1, 3), 'under its own grandchild');
	pg_assert_true(ws_ai_content_menu_under_itself($parents, 2, 2), 'under itself');
	pg_assert_false(ws_ai_content_menu_under_itself($parents, 2, 4), 'under another top item');
	pg_assert_false(ws_ai_content_menu_under_itself($parents, 2, 0), 'to the top');
}

// The stored destination with the change over it, the page named by what it
// is to a group or a product.
function test_ws_ai_content_short_link_request()
{
	$stored = array('destination_type' => 'page', 'page_id' => 7, 'product_group_id' => 0, 'product_id' => 0, 'url' => '', 'file_id' => 0, 'tracking_code' => 'spring');

	$request = ws_ai_content_short_link_request(array('tracking_code' => 'summer'), $stored);
	pg_assert_same('page', $request['destination_type'], 'the type kept');
	pg_assert_same(7, (int) $request['page_id'], 'the page kept');
	pg_assert_same('summer', $request['tracking_code'], 'the code changed');

	$request = ws_ai_content_short_link_request(array('destination_type' => 'product', 'product_id' => 9, 'page_id' => 30), $stored);
	pg_assert_same(30, (int) $request['catalog_detail_page_id'], 'a product\'s page is its detail page');

	$request = ws_ai_content_short_link_request(array('destination_type' => 'product_group', 'product_group_id' => 4, 'page_id' => 31), null);
	pg_assert_same(31, (int) $request['catalog_page_id'], 'a group\'s page is its catalog page');
	pg_assert_same('', $request['tracking_code'], 'a new link has no code unless given');
}

// A value the link's destination type does not keep was dropped: the card said
// it was applied and the link stayed as it was. It is refused by its name.
function test_ws_ai_content_short_link_value_of_another_type()
{
	pg_assert_same('page_id', ws_ai_content_short_link_unkept(array('page_id' => 7), 'url'), 'a page on a link to an address');
	pg_assert_same('tracking_code', ws_ai_content_short_link_unkept(array('tracking_code' => 'x'), 'file'), 'only a page reads a code');
	pg_assert_same('product_id', ws_ai_content_short_link_unkept(array('page_id' => 7, 'product_id' => 9), 'product_group'), 'a product on a group\'s link');
	pg_assert_same('url', ws_ai_content_short_link_unkept(array('url' => '/x'), 'page'), 'an address on a link to a page');

	pg_assert_same('', ws_ai_content_short_link_unkept(array('page_id' => 7, 'product_id' => 9, 'tracking_code' => 'x'), 'product'), 'all a product\'s link keeps');
	pg_assert_same('', ws_ai_content_short_link_unkept(array('url' => '/x', 'page_id' => 0, 'tracking_code' => ''), 'url'), 'an emptied field is no loss');
	pg_assert_same('', ws_ai_content_short_link_unkept(array('name' => 'spring', 'file_id' => 3), 'file'), 'its name and its file');

	$columns = ws_ai_content_short_link_columns(array('page_id' => 7), array('id' => 5, 'name' => 'spring', 'destination_type' => 'url', 'url' => '/x'));
	pg_assert_true(isset($columns['error']) && (strpos($columns['error'], 'destination_type') !== false), 'the refusal says which value to give with it');
}

// The top folder, the Recycle Bin and the drafts folder stay; a delete only
// of an empty folder; a new one names its parent.
function test_ws_ai_content_folder_refusal()
{
	$folder = array('folder_id' => 8, 'folder_parent' => 1);
	$system = array(90, 91);

	pg_assert_same('', ws_ai_content_folder_refusal('update', $folder, array('name' => 'Archive'), $system), 'renamed');
	pg_assert_same(lang('The folder must have a name.'), ws_ai_content_folder_refusal('update', $folder, array('name' => ' '), $system), 'no name');
	pg_assert_same('', ws_ai_content_folder_refusal('delete', $folder, array(), $system, 0), 'deleted empty');
	pg_assert_same(lang('Please delete all folders, pages, and files in this folder before deleting this folder.'), ws_ai_content_folder_refusal('delete', $folder, array(), $system, 2), 'not empty');
	pg_assert_true(ws_ai_content_folder_refusal('delete', array('folder_id' => 1, 'folder_parent' => 0), array(), $system) !== '', 'the top folder');
	pg_assert_true(ws_ai_content_folder_refusal('update', array('folder_id' => 90, 'folder_parent' => 1), array('name' => 'x'), $system) !== '', 'the Recycle Bin');
	pg_assert_same('', ws_ai_content_folder_refusal('create', null, array('name' => 'News', 'parent_id' => 1), $system), 'made');
	pg_assert_true(ws_ai_content_folder_refusal('create', null, array('name' => 'News'), $system) !== '', 'made without a parent');
	pg_assert_true(ws_ai_content_folder_refusal('create', null, array('name' => 'News', 'parent_id' => 91), $system) !== '', 'made in the bin');
	pg_assert_same(lang('That folder could not be found.'), ws_ai_content_folder_refusal('update', null, array('name' => 'x'), $system), 'no folder');
}

// A menu item and a folder may go at once under a leave; a short link's
// name or destination and every delete are asked.
function test_ws_ai_content_tiers()
{
	$types = ws_ai_content_kinds();
	$leave = ws_talk_leave_kinds();

	foreach (array('menu_item', 'short_link', 'folder') as $kind) {
		pg_assert_same('may', $leave[$kind] ?? '', $kind . ' is classed for a leave');
		pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier($kind, 'delete', array(), $types), $kind . ' delete is tier 3');
	}

	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('menu_item', 'update', array('name', 'page_id', 'new_window'), $types), 'an item renamed and relinked');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('menu_item', 'create', array('name', 'menu_id'), $types), 'an item made');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('folder', 'create', array('name', 'parent_id'), $types), 'a folder made');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('short_link', 'update', array('tracking_code'), $types), 'a link\'s tracking code');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('short_link', 'update', array('url'), $types), 'where a link leads');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('short_link', 'create', array('name'), $types), 'a new address');
}

// Every field fits its column (the setup SQL: names 100, addresses 255).
function test_ws_ai_content_limits_fit_their_columns()
{
	$types = ws_ai_content_kinds();

	pg_assert_same(100, $types['menu_item']['fields']['name'][1], 'menu_items.name');
	pg_assert_same(255, $types['menu_item']['fields']['url'][1], 'menu_items.link_url');
	pg_assert_same(100, $types['short_link']['fields']['name'][1], 'short_links.name');
	pg_assert_same(255, $types['short_link']['fields']['url'][1], 'short_links.url');
	pg_assert_same(100, $types['short_link']['fields']['tracking_code'][1], 'short_links.tracking_code');
	pg_assert_same(100, $types['folder']['fields']['name'][1], 'folder.folder_name');
}

// The kinds join the catalogue, its checks and rights, the records it reads,
// and search_records, which marks the ids it gives read.
function test_ws_ai_content_kinds_are_wired()
{
	pg_assert_contains('ws_ai_content_kinds()', pg_test_function_source('ws_change_types'), 'ws_change_types() adds the kinds');
	pg_assert_contains('ws_ai_content_check(', pg_test_function_source('ws_change_check'), 'ws_change_check() checks them');
	pg_assert_contains('ws_ai_content_allowed(', pg_test_function_source('ws_change_allowed'), 'ws_change_allowed() asks their rights');
	pg_assert_contains('ws_ai_content_record_of(', pg_test_function_source('ws_change_record'), 'ws_change_record() reads their code fields');
	pg_assert_contains('ws_ai_content_search(', pg_test_function_source('ws_record_site_search'), 'search_records reads them');
	pg_assert_contains('ws_ai_seen_record(', pg_test_function_source('ws_ai_content_rows'), 'and marks the ids read');

	foreach (array('menu_item', 'short_link', 'folder') as $kind) {
		pg_assert_true(function_exists('ws_change_write_' . $kind), $kind . ' has its writer');
		pg_assert_true(isset(ws_record_site_kind_info()[$kind]), $kind . ' is a kind search_records reads');
	}

	pg_assert_true(ws_record_site_right(array('role' => 3), 'menu_item'), 'a user reads the items of their menus');
	pg_assert_false(ws_record_site_right(array('role' => 3), 'short_link'), 'short links are a manager\'s');
	pg_assert_true(ws_record_site_right(array('role' => 2), 'folder'), 'folders from the manager role up');
}

// A guest's way into the Workspace is the Workspace's own: the short links
// screen and the Site API never list or change one, nor does an assistant.
function test_ws_ai_content_guest_link_is_not_a_short_link()
{
	$viewer = array('id' => 1, 'role' => 0);
	$guest = array('id' => 5, 'name' => '', 'destination_type' => 'workspace_guest', 'recycled' => 0);

	pg_assert_same(lang('Record not found.'), ws_ai_content_check($viewer, 'short_link', 'delete', $guest, array()), 'a guest link is not deleted');
	pg_assert_same(lang('Record not found.'), ws_ai_content_check($viewer, 'short_link', 'update', $guest, array('tracking_code' => 'x')), 'nor changed');
	pg_assert_contains("destination_type <> 'workspace_guest'", pg_test_function_source('ws_ai_content_rows'), 'search_records leaves guest links out');
}

// A user's own menus and folders are picked in the query, before its limit,
// not among the newest rows of the whole site.
function test_ws_ai_content_reach_is_in_the_query()
{
	$manager = array('id' => 4, 'role' => 2);
	$user = array('id' => 7, 'role' => 3);

	pg_assert_same('', ws_ai_content_menu_reach_sql($manager), 'a manager reaches every menu');
	pg_assert_same(" AND mi.menu_id IN (SELECT menu_id FROM users_menus_xref WHERE user_id = '7')", ws_ai_content_menu_reach_sql($user), 'a user the menus given to them');

	pg_assert_same('', ws_ai_content_folder_reach_sql($manager, array()), 'a manager reaches every folder');
	pg_assert_same(' AND folder_id IN (12,30)', ws_ai_content_folder_reach_sql($user, array('12', '30', '0', '12')), 'a user those they may edit');
	pg_assert_same(' AND 1 = 0', ws_ai_content_folder_reach_sql($user, array()), 'none given, none found');

	// The rights on a folder hold for every folder below it.
	$tree = array(array('id' => 12, 'parent_folder_id' => 1), array('id' => 30, 'parent_folder_id' => 12), array('id' => 31, 'parent_folder_id' => 30), array('id' => 40, 'parent_folder_id' => 1));
	pg_assert_same(' AND folder_id IN (12,30,31)', ws_ai_content_folder_reach_sql($user, array_merge(array(12), get_child_folders(12, $tree))), 'with the folders below it');

	$rows = pg_test_function_source('ws_ai_content_rows');
	pg_assert_contains('ws_ai_content_menu_reach_sql($viewer)', $rows, 'the menu items ask it');
	pg_assert_contains('ws_ai_content_folder_reach_sql($viewer, ', $rows, 'the folders ask it');
	pg_assert_contains('get_folders_that_user_has_access_to(', $rows, 'inherited rights counted');
	pg_assert_true(strpos($rows, 'array_filter(') === false, 'no row is dropped after the limit');
}
