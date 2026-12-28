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

require_once PG_FUNCTIONS_DIR . '/includes/panel/actions.php';

function panel_page_of_another_refused($page, $user)
{
	return pg_panel_other_person_refusal(array('page_person' => $page), $user) !== null;
}

function test_panel_page_of_another_rule()
{
	pg_assert_false(panel_page_of_another_refused(74, 74), 'the same person signed in again');
	pg_assert_true(panel_page_of_another_refused(74, 75), 'somebody else');
	pg_assert_true(panel_page_of_another_refused('74', '75'), 'numbers as text');
	pg_assert_false(panel_page_of_another_refused(0, 75), 'a page that names nobody');
	pg_assert_false(pg_panel_other_person_refusal(array(), 75) !== null, 'a page drawn before the update');
	pg_assert_false(panel_page_of_another_refused(74, 0), 'signed out is told as before');

	$refusal = pg_panel_other_person_refusal(array('page_person' => 74), 75);

	pg_assert_same('session', $refusal['code'], 'refused as an ended sign-in is, so every screen keeps its text');
	pg_assert_true($refusal['other'], 'and told apart from it');
}

function test_panel_page_of_another_is_judged_in_one_place()
{
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api.php');
	$judged = strpos($api, 'pg_panel_other_person_refusal(');

	pg_assert_true(($judged !== false) && ($judged < strpos($api, "if (\$panel_gate !== 'exempt')")) && ($judged < strpos($api, "\npg_panel_dispatch(")), 'before every action, an exempt one included');
}

function test_panel_page_of_another_is_named_by_the_shared_senders()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$workspace = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_same(4, substr_count($script, 'page_person: window.software_user || 0'), 'the renewal, both senders and the bell');
	pg_assert_contains('page_person: window.software_user || 0', $workspace, "the Workspace's requests");
	pg_assert_contains("form.append('page_person', window.software_user || 0)", $workspace, 'and its files');
	pg_assert_contains('(error.other || (error.answer && error.answer.other)) ? error.message', $workspace, 'a message that stayed in its box says why');
	pg_assert_contains('payload.page_person = window.software_user || 0', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/chat_backend.src.js'), "the panel's chat");
	pg_assert_contains('software_user = ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php'), 'printed with the page');
}
