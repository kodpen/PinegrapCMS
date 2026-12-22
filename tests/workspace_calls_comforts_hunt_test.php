<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in Workspace calls after the call comforts
 * (assets/js/workspace_calls.js, includes/workspace/calls_settings.php):
 * the "You are muted" notice's Unmute is remembered, the call's own dialog
 * keeps the keyboard inside it, and the Calls card's connection test never
 * shows a browser's own error text.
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

// The body of one function of the call window's script, up to the next
// function of the same indent, or ''.
function workspace_calls_comforts_hunt_test_js($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_calls.js');
	$start = strpos($source, "\n    function " . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n    function ", $start + 1);

	return substr($source, $start, ($end === false) ? strlen($source) : ($end - $start));
}

function test_workspace_calls_comforts_hunt_the_muted_notice_unmute_is_remembered()
{
	$notice = workspace_calls_comforts_hunt_test_js('mutedDraw');

	pg_assert_contains('mute(false)', $notice, 'the notice\'s Unmute unmutes');
	pg_assert_contains('choicesSave({ muted: false })', $notice, 'and is remembered as the Mute button is, so the next call does not start muted again');
}

function test_workspace_calls_comforts_hunt_the_call_dialog_keeps_the_keyboard_inside()
{
	$dialog = workspace_calls_comforts_hunt_test_js('askDraw');

	pg_assert_contains("'aria-modal', 'true'", $dialog, 'the dialog says it is modal');
	pg_assert_contains("event.key === 'Tab'", $dialog, 'so Tab and Shift+Tab go round its own buttons and link, never to the page under the scrim');
}

function test_workspace_calls_comforts_hunt_the_connection_test_never_shows_browser_text()
{
	$script = ws_calls_settings_script();

	pg_assert_contains(json_encode(lang('Something went wrong. Please try again.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT), $script, 'a test that could not be run says so in the site\'s words');
	pg_assert_false(strpos($script, '(error && error.message) || words.none') !== false, 'a lost request (fetch\'s TypeError) or an answer that is not JSON never shows the browser\'s own text, nor reads as "Nothing answered"');
	pg_assert_contains('error.said', $script, 'only the server\'s own refusal is shown as it came');
}
