<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a renamed file's old address: which short links leave their name
 * to a file, who may ask for the old address, what the rename says about it,
 * and the File Manager's question before a file that is named somewhere gets
 * a new name.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

function test_file_rename_link_leaves_its_name_to_a_file()
{
	$left = array('destination_type' => 'file', 'file_id' => '5', 'redirect_code' => '301', 'tracking_code' => 'renamed-file');
	$own = array('destination_type' => 'file', 'file_id' => '5', 'redirect_code' => '302', 'tracking_code' => '');

	pg_assert_true(pg_short_link_yields_to_file($left, 5), 'the file takes its old name back');
	pg_assert_true(pg_short_link_yields_to_file($left, 8), 'another file may have the name');
	pg_assert_true(pg_short_link_yields_to_file($left, 0), 'and a new one');
	pg_assert_true(pg_short_link_yields_to_file(array('redirect_code' => '0') + $left, 5), 'a private file\'s link too');

	pg_assert_true(pg_short_link_yields_to_file($own, 5), 'a redirect somebody made gives the name to its own file');
	pg_assert_false(pg_short_link_yields_to_file($own, 8), 'not to another');
	pg_assert_false(pg_short_link_yields_to_file($own, 0), 'nor to a new one');
	pg_assert_false(pg_short_link_yields_to_file(array('redirect_code' => '0') + $own, 5), 'a link that shows the file keeps its name');
	pg_assert_false(pg_short_link_yields_to_file(array('destination_type' => 'page', 'page_id' => '5', 'file_id' => '5', 'redirect_code' => '301', 'tracking_code' => 'renamed-file'), 5), 'a page\'s tracking code marks nothing');
}

function test_file_rename_mark_goes_with_a_save_of_the_link()
{
	pg_assert_same('', pg_short_link_tracking_code_kept('file', PG_SHORT_LINK_RENAMED_FILE), 'a link saved on its screen is somebody\'s own');
}

function test_file_rename_old_address_is_a_manager_area()
{
	foreach (array(0, 1, 2) as $role) {
		pg_assert_true(pg_explorer_file_redirect_asked(array('name_redirect' => '1'), $role), 'role ' . $role);
	}

	pg_assert_false(pg_explorer_file_redirect_asked(array('name_redirect' => '1'), 3), 'a basic user adds no short link');
	pg_assert_false(pg_explorer_file_redirect_asked(array('name_redirect' => '0'), 0), 'switched off');
	pg_assert_false(pg_explorer_file_redirect_asked(array(), 0), 'Bulk Rename asks nothing');
	pg_assert_false(pg_explorer_file_redirect_asked(array('name_redirect' => array('1')), 0), 'not text');
}

function test_file_rename_waits_for_the_upgrade()
{
	$renamed = pg_short_link_file_renamed(5, 'a.pdf', 'b.pdf', true, 1, true);

	pg_assert_same('schema', $renamed['skipped'], 'no link redirects before the step');
	pg_assert_same(301, $renamed['code'], 'a public file\'s old address redirects');

	$renamed = pg_short_link_file_renamed(5, 'a.pdf', 'b.pdf', true, 1, false);

	pg_assert_same(0, $renamed['code'], 'any other shows the file there, naming no new address');
	pg_assert_same('unchanged', pg_short_link_file_renamed(5, 'a.pdf', 'a.pdf', true, 1, true)['skipped'], 'the same name');
}

function test_file_rename_messages()
{
	$said = function ($result) {
		return pg_short_link_file_renamed_messages($result + array('from' => 'a.pdf', 'to' => 'b.pdf', 'added' => false, 'removed' => 0, 'skipped' => '', 'code' => 301), '/site/');
	};

	$public = $said(array('added' => true));
	pg_assert_same(1, count($public['notes']), 'one note');
	pg_assert_contains('/site/a.pdf', $public['notes'][0], 'the old address');
	pg_assert_contains('/site/b.pdf', $public['notes'][0], 'the new one');

	$private = $said(array('added' => true, 'code' => 0));
	pg_assert_same(1, count($private['notes']), 'one note');
	pg_assert_contains('/site/a.pdf', $private['notes'][0], 'the old address');
	pg_assert_false(strpos($private['notes'][0], '301') !== false, 'which is no redirect');

	$back = $said(array('removed' => 1, 'skipped' => 'off'));
	pg_assert_same(1, count($back['notes']), 'a removed redirect is told once');
	pg_assert_contains('/site/b.pdf', $back['notes'][0], 'by the address the file took back');

	pg_assert_same(1, count($said(array('skipped' => 'taken'))['warnings']), 'asked for and not added');
	pg_assert_same(1, count($said(array('skipped' => 'name'))['warnings']), 'a name no link can have');
	pg_assert_same(array('notes' => array(), 'warnings' => array()), $said(array('skipped' => 'off')), 'nothing to say');
}

function test_file_rename_doors_ask_and_keep()
{
	foreach (array('includes/explorer/handle_items.php' => 'pg_file_name_available($name, $item_id)', 'includes/explorer/handle_file_window.php' => 'pg_file_name_available($name, $file_id)', 'includes/forms/design_file_form.php' => 'pg_file_name_available($name, $id)', 'includes/fn/files.php' => 'pg_file_name_available($name)') as $door => $check) {
		pg_assert_contains($check, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $door), $door . ' lets a left name go');
	}

	foreach (array('handle_items.php', 'handle_file_window.php') as $door) {
		pg_assert_contains('pg_explorer_file_renamed_links($request, $user, ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/' . $door), $door);
	}

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains('askFileRename(item.id, item.name, value, renameItem, done);', $screen, 'the name typed in the list');
	pg_assert_contains('askFileRename(file.id, file.name, typed, function (answer) {', $screen, 'the file window');
	pg_assert_contains("if ((response.status !== 'success') || !response.total) { straight(); return; }", $screen, 'a file nobody names gets no question');
	pg_assert_contains('id="file_rename_redirect" checked', $screen, 'on by default, as a page\'s');
}
