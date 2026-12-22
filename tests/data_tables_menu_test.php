<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the main menu's Data tables row (slot 31): its place under
 * Automation flows, its gate (pg_data_user_may(), not the Workspace switch),
 * the screen it lights, the Workspace list left shut there, its name and its
 * icon.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The source of a PHP function of a product file, up to its closing brace.
function data_tables_menu_test_php($file, $name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$start = strpos($source, "\nfunction " . $name . '(');
	$end = ($start !== false) ? strpos($source, "\n}\n", $start) : false;

	return (($start !== false) && ($end !== false)) ? substr($source, $start, $end - $start) : '';
}

function test_data_tables_menu_row_sits_under_the_flows()
{
	$categories = pg_menu_categories();

	pg_assert_same(array(0, 26, 31, 23, 30, 24, 27, 28), $categories['']['slots'], 'under Automation flows, above the Workspace, under no heading');
	pg_assert_same('top', pg_menu_category_tone(31), 'the untitled block\'s tone');

	pg_assert_same(array(array('key' => '', 'label' => '', 'slots' => array(0, 26, 31))), array_slice(pg_menu_layout(array(31, 0, 26), $categories), 0, 1), 'a site whose Workspace is off: the Dashboard, the flows and Data tables');

	foreach (array(3, 13, 16, 17, 18, 19, 20) as $retired) {
		pg_assert_false($retired === 31, 'no retired slot is reused');
	}

	$listed = 0;

	foreach ($categories as $category) {
		$listed += count(array_keys($category['slots'], 31, true));
	}

	pg_assert_same(1, $listed, 'listed once');
}

function test_data_tables_menu_row_is_built_under_the_data_gate()
{
	$menu = pg_test_function_source('output_menu');

	$asked = strpos($menu, '$menu_data = pg_data_menu_row($user);');
	$workspace = strpos($menu, '// WORKSPACE. Slot 23');

	pg_assert_true(($asked !== false) && ($workspace !== false) && ($asked < $workspace), 'asked once, before the Workspace row');
	pg_assert_contains("if (\$menu_data !== null) {\n        \$menu_items[31] = \$menu_data;\n        \$menu_items[31]['id'] = 31;", $menu, 'built only for the people the gate lets in');

	$row = data_tables_menu_test_php('includes/fn/data_tables.php', 'pg_data_menu_row');

	pg_assert_contains('if (!pg_data_user_may($user)) {', $row, 'the row asks the Data gate');
	pg_assert_false(strpos($row, 'WORKSPACE_ENABLED') !== false, 'the switch is not asked');
	pg_assert_false((bool) preg_match('/(?<![a-z_])ws_enabled\(/', $row), 'nor the module\'s gate');

	// No member: no row, whatever else holds.
	pg_assert_same(null, pg_data_menu_row(array()), 'no user');
	pg_assert_same(null, pg_data_menu_row(array('id' => 0, 'role' => 0)), 'no account');
	pg_assert_same(null, pg_data_menu_row(array('id' => 5, 'role' => 3, 'manage_workspace' => 0)), 'a role-3 user without the Workspace right');
}

function test_data_tables_menu_row_fields()
{
	$row = data_tables_menu_test_php('includes/fn/data_tables.php', 'pg_data_menu_row');

	pg_assert_contains("'id'          => 31,", $row, 'slot 31');
	pg_assert_contains("'href'        => 'workspace_wtables.php',", $row, 'the Data screen');
	pg_assert_contains("'menu_icon'   => 'data',", $row, 'its own drawing');
	pg_assert_contains("'title'       => 'Data tables',", $row, 'the name');
	pg_assert_false(strpos($row, "'panel'") !== false, 'one screen, no panel');
	pg_assert_false(strpos($row, "'badge'") !== false, 'no count');

	pg_assert_true(pg_menu_icon('data', '', '') !== '', 'a drawing in pg_menu_icon()');
	pg_assert_contains('data-m="pop"', pg_menu_icon('data', '', ''), 'a move the stylesheet already has');
}

function test_data_tables_menu_row_lights_on_the_data_screen()
{
	$menu = pg_test_function_source('output_menu');

	pg_assert_contains("case 'workspace_wtables.php':\n            // Its own row; the Workspace's where the row is not built.\n            \$active_menu = isset(\$menu_items[31]) ? 31 : 23;", $menu, 'its own row, the Workspace\'s without it');
	pg_assert_contains("if ((\$ws_side_screen === 'wtables') && (\$menu_data !== null)) {\n                \$ws_side_screen = '';", $menu, 'the list stays shut on the Data screen');
	pg_assert_same('wtables', ws_side_screen('/pinegrap/workspace_wtables.php'), 'the list still knows the screen');

	// The Workspace list keeps its own Data entry.
	pg_assert_contains("'url' => \$base . 'workspace_wtables.php'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/nav.php'), 'the list\'s Data entry stays');
}
