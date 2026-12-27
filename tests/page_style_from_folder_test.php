<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the style of a page that names none: a stored NULL, '' or 0 takes
 * the folder's style (get_activated_style(), get_preview_style()), and Create
 * Page stores 0 for a basic user.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');

// The style functions with the folder table faked: 1 is the root without a
// style; 2 has a classic style (20); 3 none, below 2; 4 a designer's style
// (40); 5 a classic one (20) and a mobile one (50); 6 none, no style above.
function _page_folder_style($function, $folder_id, $page_style, $mobile_style, $device)
{
	if (!function_exists('PgPageFolderStyle\\get_style')) {
		eval('namespace PgPageFolderStyle;
			function db_q($sql, $values) {
				$folders = array(1 => array(0, 0, null, 0), 2 => array(1, 1, 20, 0), 3 => array(2, 2, 0, 0),
					4 => array(1, 1, 40, 0), 5 => array(1, 1, 20, 50), 6 => array(1, 1, null, 0));
				$f = $folders[(int) $values[0]] ?? null;
				return (object) array("row" => $f ? array("folder_parent" => (string) $f[0], "folder_level" => (string) $f[1],
					"folder_style" => ($f[2] === null) ? null : (string) $f[2], "mobile_style_id" => (string) $f[3]) : null);
			}
			function mysqli_fetch_assoc($result) { return $result->row; }
			' . pg_test_function_source('get_style') . "\n" . pg_test_function_source('get_activated_style')
			. "\n" . pg_test_function_source('get_preview_style'));
	}

	$style = call_user_func('PgPageFolderStyle\\' . $function, array(
		'page_id' => 7,
		'folder_id' => $folder_id,
		'page_style_id' => $page_style,
		'page_mobile_style_id' => $mobile_style,
		'device_type' => $device,
	));

	return array((int) $style['id'], $style['device_type']);
}

function test_page_without_a_style_takes_its_folders()
{
	// What the row holds, and what a reader makes of NULL.
	foreach (array('NULL' => null, 'empty' => '', '0' => '0', 'int 0' => 0) as $label => $none) {
		foreach (array('get_activated_style', 'get_preview_style') as $function) {
			$at = $function . ', ' . $label . ': ';

			pg_assert_same(array(20, 'desktop'), _page_folder_style($function, 2, $none, '0', 'desktop'), $at . 'a classic style');
			pg_assert_same(array(40, 'desktop'), _page_folder_style($function, 4, $none, '0', 'desktop'), $at . 'a designer\'s style');
			pg_assert_same(array(20, 'desktop'), _page_folder_style($function, 3, $none, '0', 'desktop'), $at . 'the parent\'s style');
			pg_assert_same(array(50, 'mobile'), _page_folder_style($function, 5, $none, $none, 'mobile'), $at . 'the mobile style');
			pg_assert_same(array(20, 'desktop'), _page_folder_style($function, 3, $none, $none, 'mobile'), $at . 'no mobile style: the desktop one');
			pg_assert_same(array(0, 'desktop'), _page_folder_style($function, 6, $none, $none, 'desktop'), $at . 'no style anywhere');
		}
	}
}

function test_page_with_a_style_keeps_it()
{
	pg_assert_same(array(9, 'desktop'), _page_folder_style('get_activated_style', 2, '9', '0', 'desktop'));
	pg_assert_same(array(8, 'mobile'), _page_folder_style('get_activated_style', 5, '9', '8', 'mobile'));
	pg_assert_same(array(9, 'desktop'), _page_folder_style('get_activated_style', 2, '9', '0', 'mobile'), 'its own desktop style before the folder\'s');
}

function test_create_page_stores_no_style_for_a_basic_user()
{
	$posted = array('style' => '12', 'mobile_style_id' => '13');

	pg_assert_same(array('0', '0'), pg_page_form_new_page_styles(3, $posted), 'a style named in the request is not taken');
	pg_assert_same(array('0', '0'), pg_page_form_new_page_styles('3', array()));

	foreach (array(0, 1, 2) as $role) {
		pg_assert_same(array('12', '13'), pg_page_form_new_page_styles($role, $posted), 'role ' . $role);
		pg_assert_same(array('0', '0'), pg_page_form_new_page_styles($role, array('style' => '')), 'left at Default');
	}

	// The INSERT names both columns for every role.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_page.php');
	pg_assert_same(1, preg_match('/INSERT INTO page \([^)]*\bpage_style,\s+mobile_style_id,/', $source));
	pg_assert_contains("pg_page_form_new_page_styles(\$user['role'], \$_POST)", $source);
}

// A stored NULL also counts as "from the folder" where the database asks.
function test_audience_read_counts_a_page_with_a_null_style()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_audience.php');

	$asked = '';
	pg_audience_returning_in_use_read(function ($sql) use (&$asked) {
		$asked .= $sql;
		return array();
	}, array('live' => '1', 'tree' => 'page.page_tree_json', 'dialogs' => false));

	pg_assert_contains('page.page_style = 0 OR page.page_style IS NULL', $asked);
}
