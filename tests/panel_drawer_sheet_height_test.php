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
