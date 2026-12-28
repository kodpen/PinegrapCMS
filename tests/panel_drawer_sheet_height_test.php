<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the market drawer (includes/fn/markets.php) and the
 * application programme's Add drawer (view_application_programs.php): on a
 * phone they open as a sheet from the bottom, and without a height of their
 * own Bootstrap's 30vh left a few rows of their fields in sight. They set
 * --pg-drawer-height: 88vh, as the other tall sheets of the panel do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_panel_drawer_sheet_height_market_drawer()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/markets.php');

	pg_assert_contains('style="width:min(520px,100%);--pg-drawer-height:88vh"', $src, 'the market drawer is a tall sheet on a phone');
}

function test_panel_drawer_sheet_height_programme_add_drawer()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_application_programs.php');

	pg_assert_contains('id="aprog_add" aria-labelledby="aprog_add_title" style="width:min(480px,100%);--pg-drawer-height:88vh"', $src, 'the Add programme drawer is a tall sheet on a phone');
}

// Every drawer of a programme's screen turns into a sheet on a phone: Add
// reviewer, the note of Settle and Let it in, and the decision e-mails.
function test_panel_drawer_sheet_height_programme_screen()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	preg_match_all('~<dialog class="drawer drawer-end"[^>]*>~', $src, $drawers);
	pg_assert_same(3, count($drawers[0]));

	foreach ($drawers[0] as $drawer) {
		pg_assert_contains('--pg-drawer-height:', $drawer, 'a sheet of 30% of the screen shows a field or none');
	}
}
