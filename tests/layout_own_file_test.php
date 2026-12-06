<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which file draws a page's custom layout (pg_layout_own_file()):
 * the page's own file only while the page is modified, the site is not
 * hosted and the file is there; a page marked modified whose file is
 * missing (a page copied in by the Migration screen, a restored database,
 * a deleted file) falls back to the generated layout instead of drawing
 * nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

function layout_own_file_test_dir()
{
	$dir = sys_get_temp_dir() . '/pglayoutown' . getmypid() . mt_rand();
	mkdir($dir);
	file_put_contents($dir . '/12.php', '<div>own</div>');

	return $dir;
}

function layout_own_file_test_clean($dir)
{
	foreach ((array) glob($dir . '/*') as $f) {
		@unlink($f);
	}
	@rmdir($dir);
}

// A modified page on a site that is not hosted draws its own file.
function test_layout_own_file_modified_page_with_file()
{
	$dir = layout_own_file_test_dir();

	pg_assert_same($dir . '/12.php', pg_layout_own_file($dir, 12, 1, false));
	pg_assert_same($dir . '/12.php', pg_layout_own_file($dir, '12', '1', false));

	layout_own_file_test_clean($dir);
}

// Unmodified, or on a hosted site, the generated layout is drawn even when
// a file is there.
function test_layout_own_file_unmodified_or_hosted()
{
	$dir = layout_own_file_test_dir();

	pg_assert_same('', pg_layout_own_file($dir, 12, 0, false), 'unmodified');
	pg_assert_same('', pg_layout_own_file($dir, 12, '0', false), 'unmodified');
	pg_assert_same('', pg_layout_own_file($dir, 12, 1, true), 'hosted');

	layout_own_file_test_clean($dir);
}

// Marked modified without its file, the page falls back to the generated
// layout: including a missing file drew an empty system region.
function test_layout_own_file_missing_file_falls_back()
{
	$dir = layout_own_file_test_dir();

	pg_assert_same('', pg_layout_own_file($dir, 13, 1, false), 'no file for page 13');
	pg_assert_same('', pg_layout_own_file($dir . '/none', 12, 1, false), 'no folder');
	pg_assert_same('', pg_layout_own_file($dir, '../12', 1, false), 'no path from the id');
	pg_assert_same('', pg_layout_own_file($dir, 0, 1, false));

	layout_own_file_test_clean($dir);
}

// A page whose type changes stops drawing the layout edited for its old
// type: a custom form's layout included as a form list view's drew the
// wrong markup and PHP warnings. The same type keeps its edited layout.
function test_layout_type_change_resets_modified()
{
	pg_assert_same("layout_modified = '0',", pg_layout_type_change_sql('custom form', 'form list view'));
	pg_assert_same("layout_modified = '0',", pg_layout_type_change_sql('shopping cart', 'express order'));
	pg_assert_same('', pg_layout_type_change_sql('custom form', 'custom form'), 'type kept');
	pg_assert_same('', pg_layout_type_change_sql('catalog', ''), 'no new type sent');
}

// Both places that change a page's type write it: the page screen and the
// Pages list's quick edit.
function test_layout_type_change_written_by_both_type_writers()
{
	$edit_page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php');
	pg_assert_true(strpos($edit_page, 'pg_layout_type_change_sql($current_page_type, $_POST[\'type\']') !== false, 'edit_page.php');

	$quick = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/list_table_edit.php');
	pg_assert_true(strpos($quick, 'pg_layout_type_change_sql($current, $type)') !== false, 'list_table_edit.php');
}
