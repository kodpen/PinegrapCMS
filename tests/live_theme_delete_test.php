<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the file manager's refusal to bin or delete the site's live
 * theme: the theme activated for desktop or for mobile, on its own, in a
 * selection and inside a folder.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// A files row as the check reads it.
function live_theme_delete_row($id, $name, $desktop, $mobile)
{
	return array('id' => $id, 'name' => $name, 'activated_desktop_theme' => $desktop, 'activated_mobile_theme' => $mobile);
}

// The body of one function, or of one of its cases, out of its source.
function live_theme_delete_source($file, $from, $to = "\n}\n")
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/' . $file);
	$start = strpos($source, $from);
	pg_assert_true($start !== false, $from . ' found');

	return substr($source, $start, strpos($source, $to, $start) - $start);
}

function test_live_theme_delete_desktop_refused()
{
	$message = pg_recycle_live_theme_refusal(live_theme_delete_row(5, 'site.css', '1', '0'));

	pg_assert_contains('site.css', $message, 'names the file');
	pg_assert_contains('All Themes', $message, 'says where another theme is activated');
}

function test_live_theme_delete_mobile_refused()
{
	pg_assert_contains('phone.css', pg_recycle_live_theme_refusal(live_theme_delete_row(6, 'phone.css', '0', '1')), 'mobile');
	pg_assert_contains('phone.css', pg_recycle_live_theme_refusal(live_theme_delete_row(6, 'phone.css', 0, 1)), 'numbers as well as strings');
}

// A theme that is not live, and any other file, goes as before.
function test_live_theme_delete_other_files_pass()
{
	pg_assert_same('', pg_recycle_live_theme_refusal(live_theme_delete_row(7, 'old.css', '0', '0')), 'not activated');
	pg_assert_same('', pg_recycle_live_theme_refusal(live_theme_delete_row(8, 'photo.jpg', '', null)), 'empty columns');
	pg_assert_same('', pg_recycle_live_theme_refusal(false), 'no row');
}

// A theme already in the bin is named by its own name, not the parked one.
function test_live_theme_delete_binned_theme_own_name()
{
	$message = pg_recycle_live_theme_refusal(live_theme_delete_row(5, 'pgbin_5_site.css', '1', '0'));

	pg_assert_contains('site.css', $message, 'own name');
	pg_assert_false(strpos($message, 'pgbin_') !== false, 'no parked name');
}

// A folder is refused as a whole and says which theme holds it back.
function test_live_theme_delete_folder_refused()
{
	$message = pg_recycle_live_theme_folder_refusal('Design', array(
		live_theme_delete_row(5, 'site.css', '1', '0'),
		live_theme_delete_row(6, 'phone.css', '0', '1')));

	pg_assert_contains('Design', $message, 'names the folder');
	pg_assert_contains('site.css, phone.css', $message, 'names both themes');
	pg_assert_contains('All Themes', $message, 'says what to do');
	pg_assert_same('', pg_recycle_live_theme_folder_refusal('Design', array()), 'no live theme inside');
}

// In a selection only the live theme is refused: the case leaves the item
// before its row moves, and the loop goes on to the next one.
function test_live_theme_delete_bin_move_asks()
{
	$file_case = live_theme_delete_source('handle_recycle.php', "case 'file':", "case 'page':");
	pg_assert_contains('$errors[] = $live_theme_refusal;', $file_case, 'reported with the other refusals');
	pg_assert_true(strpos($file_case, 'pg_recycle_live_theme_refusal(') < strpos($file_case, 'UPDATE files'), 'asked before the move');

	$folder_case = live_theme_delete_source('handle_recycle.php', "case 'folder':", 'default:');
	pg_assert_true(strpos($folder_case, 'pg_recycle_live_theme_folder_refusal(') < strpos($folder_case, 'UPDATE folder'), 'folder asked before the move');

	pg_assert_same('partial', pg_explorer_bin_status(2, array('refused')), 'the others went');
}

function test_live_theme_delete_permanent_paths_ask()
{
	$recursive = live_theme_delete_source('recycle_bin.php', 'function pg_delete_folder_recursive(');
	pg_assert_true(strpos($recursive, 'pg_recycle_live_theme_refusal(') < strpos($recursive, 'pg_delete_file_record('), 'folder with its contents');

	$single = live_theme_delete_source('recycle_bin.php', 'function pg_recycle_hard_delete_item(');
	pg_assert_true(strpos($single, 'pg_recycle_live_theme_refusal(') < strpos($single, 'pg_delete_file_record('), 'one file');

	$files = live_theme_delete_source('handle_files.php', 'function pg_explorer_handle_delete_files(');
	pg_assert_true(strpos($files, 'pg_recycle_live_theme_refusal(') < strpos($files, 'DELETE FROM files'), 'a set of files');

	$recycle = live_theme_delete_source('recycle_pages_styles.php', 'function pg_recycle_file(');
	pg_assert_true(strpos($recycle, 'pg_recycle_live_theme_refusal(') < strpos($recycle, 'UPDATE files'), 'one file binned by another screen');

	pg_assert_contains('pg_recycle_live_theme_folder_refusal(', live_theme_delete_source('handle_recycle.php', 'function pg_explorer_handle_delete_check('), 'the folder delete window');
}

// "Where is it used?" lists the devices the theme is live for, linked only
// for those Edit Theme admits.
function test_live_theme_delete_usage_group()
{
	$group = pg_explorer_file_usage_live_theme_items(live_theme_delete_row(5, 'site.css', '1', '1'), true);
	pg_assert_same(array('Activated for Desktop', 'Activated for Mobile'), array_column($group, 'name'), 'both devices');
	pg_assert_same('view_themes.php', $group[0]['url'], 'linked');

	$group = pg_explorer_file_usage_live_theme_items(live_theme_delete_row(5, 'site.css', '0', '1'), false);
	pg_assert_same(array(array('name' => 'Activated for Mobile', 'note' => '', 'url' => '')), $group, 'mobile, no link');
	pg_assert_same(array(), pg_explorer_file_usage_live_theme_items(live_theme_delete_row(5, 'site.css', '0', '0'), true), 'not live');
}

// The detail panel's row, always there for a live theme.
function test_live_theme_delete_list_label()
{
	pg_assert_same('Activated for Desktop, Activated for Mobile', pg_explorer_live_theme_label(live_theme_delete_row(5, 'site.css', '1', '1')), 'both devices');
	pg_assert_same('', pg_explorer_live_theme_label(live_theme_delete_row(5, 'site.css', '0', '0')), 'not live');

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_list.php');
	pg_assert_same(2, substr_count($list, "\$payload['live_theme'] = pg_explorer_live_theme_label(\$row);"), 'a folder and the flat views');
	pg_assert_same(2, substr_count($list, 'files.activated_mobile_theme,'), 'both queries read the columns');
}

// The refusal offers All Themes to whom that screen opens.
function test_live_theme_delete_offers_all_themes()
{
	pg_assert_same('view_themes.php', pg_recycle_live_theme_url(true, array('role' => 1)), 'designer');
	pg_assert_same('', pg_recycle_live_theme_url(true, array('role' => 2)), 'manager');
	pg_assert_same('', pg_recycle_live_theme_url(false, array('role' => 0)), 'nothing refused');
}
