<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A panel page stays the page of the person it was drawn for. When somebody
 * else is signed in in the same browser meanwhile, a request of that page is
 * refused as after an ended sign-in, and what was typed stays on the page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/panel/dashboard.php';

function test_panel_page_of_another_rule()
{
	pg_assert_false(pg_panel_page_of_another(74, 74), 'the same person signed in again');
	pg_assert_true(pg_panel_page_of_another(74, 75), 'somebody else');
	pg_assert_true(pg_panel_page_of_another('74', '75'), 'numbers as text');
	pg_assert_false(pg_panel_page_of_another(0, 75), 'a page that names nobody');
	pg_assert_false(pg_panel_page_of_another(array(74), 75), 'not a number');
}

function test_panel_page_of_another_is_asked()
{
	$handler = pg_test_function_source('pg_panel_session_token');
	$judged = strpos($handler, 'pg_panel_page_of_another(');

	pg_assert_true(($judged !== false) && ($judged < strpos($handler, 'initialize_token()')), 'judged before a token is given');
	pg_assert_contains("'code' => 'session'", $handler, 'refused as an ended sign-in is, so every screen keeps its text');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_contains("action: 'session_token', user: window.software_user || 0", $script, 'the page names its person');
	pg_assert_contains('software_user = ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php'), 'printed with the page');
}
