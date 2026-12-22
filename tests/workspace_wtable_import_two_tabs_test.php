<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the key a workflow table's import form carries
 * (ws_wtable_import_form_key(), ws_wtable_import_form_is_for() in
 * includes/workspace/wtables.php): a session keeps one file, so a form drawn
 * for the file of another tab is told from the one kept now.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');

function test_workspace_wtable_import_form_of_another_tab_is_refused()
{
	$first = array('path' => '/tmp/pg_wtimport_a', 'file' => 'prices.csv', 'table' => 0);
	$second = array('path' => '/tmp/pg_wtimport_b', 'file' => 'prices.csv', 'table' => 0);

	pg_assert_true(ws_wtable_import_form_is_for($first, ws_wtable_import_form_key($first)), 'the form of the kept file');
	pg_assert_false(ws_wtable_import_form_is_for($second, ws_wtable_import_form_key($first)), 'a file of the same name read in another tab');
	pg_assert_false(ws_wtable_import_form_is_for(null, ws_wtable_import_form_key($first)), 'no file kept');
	pg_assert_false(ws_wtable_import_form_is_for($first, ''), 'a form without a key');
	pg_assert_false(ws_wtable_import_form_is_for($first, array('x')), 'a key sent as a list');
	pg_assert_same('', ws_wtable_import_form_key(null));
	pg_assert_true(strpos(ws_wtable_import_form_key($first), 'pg_wtimport') === false, 'the path is not told');
}

function test_workspace_wtable_import_screen_checks_the_form()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_same(2, substr_count($code, 'ws_wtable_import_form_is_for('), 'Import and Cancel both ask whose file is kept');
	pg_assert_contains('name="wt_kept"', $code);
}
