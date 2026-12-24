<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Folder View system widget
 * (includes/fn/widgets_folder_view.php): the settings it reads, the rows of
 * the page's folder and of the folders below it, its flags and the places
 * the kind is registered in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_folder_view_widget_settings()
{
	pg_assert_same(array('pages' => true, 'files' => false), pg_fv_settings(null, array()), 'the classic defaults');
	pg_assert_same(array('pages' => false, 'files' => true), pg_fv_settings(array('pages' => '0', 'files' => '1'), array()), 'a converted page keeps its row');
	pg_assert_same(array('pages' => true, 'files' => false),
		pg_fv_settings(array('pages' => '0', 'files' => '1'), array('include_pages' => true, 'include_files' => false)), 'the widget\'s setting wins');
	pg_assert_same(array('pages' => false, 'files' => true),
		pg_fv_settings(null, array('include_pages' => '0', 'include_files' => '1')), 'stored as text');
}

// Folder 1 (the page's) holds folder 2 (with a page) and folder 3 (empty),
// archived folder 4 (with a page) and folder 5, which the visitor may not
// view but whose folder 6 holds a file; and its own two pages, one of them
// the page shown, and a file.
function _folder_view_test_data()
{
	return array(
		'folders' => array(
			1 => array(
				array('id' => 2, 'name' => 'Guides', 'archived' => 0, 'access' => 'public'),
				array('id' => 3, 'name' => 'Empty', 'archived' => 0, 'access' => 'public'),
				array('id' => 4, 'name' => 'Old', 'archived' => 1, 'access' => 'public'),
				array('id' => 5, 'name' => 'Members', 'archived' => 0, 'access' => 'private'),
			),
			5 => array(array('id' => 6, 'name' => 'Open', 'archived' => 0, 'access' => 'public')),
		),
		'pages' => array(
			1 => array(
				array('id' => 10, 'name' => 'about', 'title' => 'About & us', 'meta_description' => 'Who we are'),
				array('id' => 11, 'name' => 'docs', 'title' => '', 'meta_description' => ''),
			),
			2 => array(array('id' => 12, 'name' => 'setup guide', 'title' => '', 'meta_description' => '')),
			4 => array(array('id' => 13, 'name' => 'old', 'title' => '', 'meta_description' => '')),
			5 => array(array('id' => 14, 'name' => 'secret', 'title' => '', 'meta_description' => '')),
		),
		'files' => array(
			1 => array(array('name' => 'logo.png', 'description' => 'Logo', 'design' => 1)),
			6 => array(array('name' => 'brochure.pdf', 'description' => '', 'design' => 0)),
		),
		'view' => array(1 => true, 2 => true, 3 => true, 4 => true, 5 => false, 6 => true),
	);
}

function test_folder_view_widget_rows()
{
	$rows = pg_sw_list_folder_view_rows(1, _folder_view_test_data(), 11, '/');
	$names = array_map(function ($r) { return $r['__folder_item_name']; }, $rows[1]);
	pg_assert_same(array('Guides', 'Members', 'About & us', 'logo.png'), $names, 'folders first, then pages, then files; empty, archived and the shown page left out');
	pg_assert_same('2', $rows[1][0]['__folder_item_key'], 'a folder row is keyed by its id');
	pg_assert_same('1', $rows[1][0]['__folder_item_is_folder'], 'a folder');
	pg_assert_same('', $rows[1][0]['__folder_item_url'], 'a folder has no address');
	pg_assert_same('', $rows[1][2]['__folder_item_key'], 'a page lists nothing under it');
	pg_assert_same('/about', $rows[1][2]['__folder_item_url'], 'the page\'s address');
	pg_assert_same('Who we are', $rows[1][2]['__folder_item_description'], 'its description');
	pg_assert_same('1', $rows[1][3]['__folder_item_is_design'], 'a design file');
	pg_assert_same('private', $rows[1][1]['__folder_item_access'], 'the folder\'s access');
	pg_assert_same('/setup%20guide', $rows[2][0]['__folder_item_url'], 'the name in the address is encoded');
	pg_assert_false(isset($rows[5][1]), 'a folder the visitor may not view shows only its sub-folders');
	pg_assert_same('Open', $rows[5][0]['__folder_item_name'], 'kept for the levels');
	pg_assert_same('brochure.pdf', $rows[6][0]['__folder_item_name'], 'the file below it');
	pg_assert_false(isset($rows[3]) || isset($rows[4]), 'no rows for an empty or archived folder');
	pg_assert_same(array(), pg_sw_list_folder_view_rows(9, _folder_view_test_data(), 0), 'a folder without entries');
}

function test_folder_view_widget_flags()
{
	$on = array('pages' => true, 'files' => false);
	$off = array('pages' => false, 'files' => false);
	pg_assert_same(array('has_folder_items' => true, 'no_folder_items' => false, 'nothing_included' => false, 'has_start_page' => false),
		pg_fv_flags($on, array(array()), false), 'entries');
	pg_assert_same(array('has_folder_items' => false, 'no_folder_items' => true, 'nothing_included' => false, 'has_start_page' => true),
		pg_fv_flags($on, array(), true), 'nothing the visitor may see');
	pg_assert_same(array('has_folder_items' => false, 'no_folder_items' => false, 'nothing_included' => true, 'has_start_page' => false),
		pg_fv_flags($off, array(), false), 'neither pages nor files');
}

function test_folder_view_widget_registered()
{
	$labels = pg_sw_type_labels();
	pg_assert_true(isset($labels['folder_view']), 'panel label');
	$map = pg_sw_page_type_widgets();
	pg_assert_same('folder_view', $map['folder view'], 'stands in for the classic type');
	pg_assert_true(isset(pg_sw_kind_lists('folder_view')['folder_view.children']), 'offers the folder list');
	pg_assert_false(isset(pg_sw_kind_lists('menu_region')['folder_view.children']), 'only in its own kind');
	$designer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains("_render_system_widget_folder_view(", $designer, 'dispatched by _expand_system_widgets()');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("{ type: 'folder_view'", $js, 'in SW_TYPES');
	pg_assert_contains("case 'folder_view': {", $js, 'has a starter tree');
	pg_assert_contains("folder_view:       SW_FOLDER_VIEW_TOKEN_GROUPS", $js, 'has a token palette');
	pg_assert_contains("'folder_view.children': {", $js, 'the list source in the editor');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_folder_view.php');
	pg_assert_contains("_pg_inject_messages_node(\$tree, 'folder_view')", $source, 'Messages named after the classic liveform');
}

// A submitted form's upload (files.attachment = 1) is never listed: the
// visitor's file is refused to everyone else, and its name is theirs.
function test_folder_view_widget_files_sql_leaves_out_form_uploads()
{
	$sql = pg_fv_files_sql(7);
	pg_assert_true(strpos($sql, "(folder = '7')") !== false, 'the folder asked for');
	pg_assert_true(strpos($sql, '(attachment = 0)') !== false, 'no form upload');
	pg_assert_true(strpos(pg_fv_files_sql('7 OR 1'), "(folder = '7')") !== false, 'the id is an integer');
}

// The Recycle Bin and the Drafts folder are offline: what they hold is a
// deleted page (refused as archived) or a page not on the site yet, so
// neither they nor anything below them is listed, even to a viewer who may
// open them.
function test_folder_view_widget_leaves_out_offline_folders()
{
	$data = _folder_view_test_data();
	$data['folders'][1][] = array('id' => 7, 'name' => 'Recycle Bin', 'archived' => 0, 'access' => 'private');
	$data['folders'][1][] = array('id' => 8, 'name' => 'Drafts', 'archived' => 0, 'access' => 'private');
	$data['folders'][7] = array(array('id' => 9, 'name' => 'Deleted folder', 'archived' => 0, 'access' => 'private'));
	$data['pages'][7] = array(array('id' => 20, 'name' => 'deleted', 'title' => '', 'meta_description' => ''));
	$data['pages'][8] = array(array('id' => 21, 'name' => 'draft', 'title' => '', 'meta_description' => ''));
	$data['files'][9] = array(array('name' => 'old.pdf', 'description' => '', 'design' => 0));
	$data['view'] += array(7 => true, 8 => true, 9 => true);
	$data['offline'] = array(7 => true, 8 => true, 9 => true);
	$rows = pg_sw_list_folder_view_rows(1, $data, 11, '/');
	$names = array_map(function ($r) { return $r['__folder_item_name']; }, $rows[1]);
	pg_assert_same(array('Guides', 'Members', 'About & us', 'logo.png'), $names, 'neither the bin nor the drafts folder');
	pg_assert_false(isset($rows[7]) || isset($rows[8]) || isset($rows[9]), 'nothing of what they hold');
	pg_assert_same(array(), pg_sw_list_folder_view_rows(8, $data, 0, '/'), 'a page in the drafts folder lists nothing');
	pg_assert_same(array(7, 8, 9), pg_fv_offline_folder_ids(array(7, 9), 8), 'the bin\'s folders and the drafts folder');
	pg_assert_same(array(7), pg_fv_offline_folder_ids(array(7), 0), 'no drafts folder');
}

// The DKIM signing key, registered in a public folder by older
// installations, is never served (get_file.php answers 404), so its name is
// not listed either.
function test_folder_view_widget_files_sql_leaves_out_dkim_key()
{
	pg_assert_true(strpos(pg_fv_files_sql(7), "(LOWER(name) <> 'dkim.key')") !== false, 'no signing key');
}

// The Workspace's folder holds conversation and note files, refused by
// address to staff and to anybody who does not read the channel or the
// note (get_file.php), so it is left out with what is below it.
function test_folder_view_widget_leaves_out_workspace_folder()
{
	pg_assert_same(array(7, 8, 12), pg_fv_offline_folder_ids(array(7), 8, 12), 'with the Workspace folder');
	pg_assert_same(array(7), pg_fv_offline_folder_ids(array(7), 0, 0), 'no Workspace folder yet');
	$data = _folder_view_test_data();
	$data['folders'][1][] = array('id' => 12, 'name' => 'Workspace', 'archived' => 0, 'access' => 'private');
	$data['folders'][12] = array(array('id' => 13, 'name' => 'support-42', 'archived' => 0, 'access' => 'private'));
	$data['files'][13] = array(array('name' => 'passport.jpg', 'description' => '', 'design' => 0));
	$data['view'] += array(12 => true, 13 => true);
	$data['offline'] = array(12 => true);
	$rows = pg_sw_list_folder_view_rows(1, $data, 11, '/');
	pg_assert_false(isset($rows[12]) || isset($rows[13]), 'no conversation file');
	pg_assert_same(4, count($rows[1]), 'nor its folder');
}

// A panel team chat attachment (chat_messages.attachment_file_id of a
// 'backend' conversation) sits in the chat upload folder, the public top
// folder by default, with attachment = 0; get_file.php refuses it to
// everybody but the conversation's sides, so it is not listed. Before the
// chat tables the query asks nothing of them.
function test_folder_view_widget_files_sql_leaves_out_chat_attachments()
{
	$sql = pg_fv_files_sql(7, true);
	pg_assert_contains('(id NOT IN (SELECT m.attachment_file_id FROM chat_messages m', $sql, 'no chat attachment');
	pg_assert_contains("c.channel = 'backend'", $sql, 'only a panel conversation\'s');
	pg_assert_true(strpos(pg_fv_files_sql(7), 'chat_messages') === false, 'no chat tables yet');
	pg_assert_true(strpos(pg_fv_files_sql(7, false), 'chat_messages') === false, 'no chat tables yet');
}

// The folders whose files a page in folder 1 lists: its own and those below,
// none in or below an archived folder or one that is offline.
function test_folder_view_listed_folders()
{
	$folders = array(
		array('id' => 1, 'parent' => 0, 'archived' => 0),
		array('id' => 2, 'parent' => 1, 'archived' => 0),
		array('id' => 3, 'parent' => 2, 'archived' => 0),
		array('id' => 4, 'parent' => 1, 'archived' => 1),
		array('id' => 5, 'parent' => 4, 'archived' => 0),
		array('id' => 6, 'parent' => 1, 'archived' => 0),
		array('id' => 7, 'parent' => 6, 'archived' => 0),
		array('id' => 8, 'parent' => 0, 'archived' => 0),
	);

	pg_assert_same(array(1, 2, 3), array_keys(pg_fv_listed_folders(array(1), $folders, array(6))));
	pg_assert_same(array(3, 8), array_keys(pg_fv_listed_folders(array(3, 8, 3), $folders, array())));
	pg_assert_same(array(), pg_fv_listed_folders(array(4, 6, 99), $folders, array(6)), 'archived, offline and gone');
}

// "Where used" names the pages that list a file's folder: a document shown
// only by such a page was said to be used nowhere.
function test_folder_view_pages_count_for_usage()
{
	$usage = file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php');

	pg_assert_contains('pg_fv_pages_listing_file($usage_file)', $usage);
	pg_assert_contains("'label' => lang('Folder View')", $usage);
	pg_assert_same(array(), pg_fv_pages_listing_file(array('name' => 'cv.pdf', 'folder' => 3, 'attachment' => 1)), 'a form\'s upload');
	pg_assert_same(array(), pg_fv_pages_listing_file(array('name' => 'DKIM.key', 'folder' => 3, 'attachment' => 0)), 'the signing key');
}

// The search index takes every file a folder view page lists: one in a folder
// for members is not in what a visitor who is not signed in is shown.
function test_folder_view_listed_files_are_searched()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_folder_view.php');
	$listed = substr($source, strpos($source, 'function pg_fv_listed_file_names()'), 700);

	pg_assert_contains("(string)\$row['page_search'] === '1'", $listed);
	pg_assert_contains('pg_fv_files_sql($id, pg_fv_chat_ready())', $listed);
	pg_assert_contains('isset($listed_file_names[mb_strtolower($file[\'name\'])])', file_get_contents(PG_FUNCTIONS_DIR . '/update_search_index.php'));
}
