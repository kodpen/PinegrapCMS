<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the main menu's active row (output_menu(), includes/fn/output.php):
 * every screen a menu row or panel entry links to, and every Workspace screen
 * the side list opens by itself on (ws_side_screen()), names the row it
 * belongs to in the file switch, so the row is marked while it is open.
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

/**
 * The files the active-row switch of output_menu() names.
 *
 * @return array file name => true
 */
function pg_test_menu_active_cases()
{
	$menu = pg_test_function_source('output_menu');
	$start = strpos($menu, 'switch ($file_name) {');
	pg_assert_true($start !== false, 'the switch is there');
	$end = strpos($menu, 'PAGE DESIGN STUDIO > Other', $start);
	pg_assert_true($end !== false, 'the switch ends before Other');

	preg_match_all("/case '([a-z0-9_]+\\.php)':/", substr($menu, $start, $end - $start), $matches);

	return array_fill_keys($matches[1], true);
}

function test_menu_linked_screens_mark_their_row()
{
	$menu = pg_test_function_source('output_menu');
	$cases = pg_test_menu_active_cases();

	preg_match_all("~OUTPUT_SOFTWARE_DIRECTORY \\. '/([a-z0-9_]+\\.php)~", $menu, $links);
	preg_match_all("~\\['href'\\] = '([a-z0-9_]+\\.php)'~", $menu, $rows);

	// view_sessions.php is in two rows' panels (Users and System tools) and
	// marked by neither; api.php is the Workspace list's endpoint, no screen.
	$unmarked = array('view_sessions.php' => true, 'api.php' => true);

	$missing = array();
	foreach (array_unique(array_merge($links[1], $rows[1])) as $file) {
		if (!isset($cases[$file]) && !isset($unmarked[$file]) && is_file(PG_FUNCTIONS_DIR . '/' . $file)) {
			$missing[] = $file;
		}
	}

	pg_assert_same(array(), $missing, 'a screen the menu links to lights a row');
}

function test_menu_workspace_screens_mark_the_workspace_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

	$cases = pg_test_menu_active_cases();
	$source = pg_test_function_source('ws_side_screen');
	preg_match_all("~'([a-z0-9_]+\\.php)'\\s*=>~", $source, $screens);
	pg_assert_true(count($screens[1]) > 10, 'the screens are read');

	foreach ($screens[1] as $file) {
		pg_assert_true(isset($cases[$file]), $file . ' lights the Workspace row');
	}
}
