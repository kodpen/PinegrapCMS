<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a note's picture whose file does not load (assets/js/workspace.js):
 * mediaMissing() gives the card's icon, the file's name and the words, the
 * listener is caught on the way down and leaves the note's text alone, the
 * writing box hides Edit the picture on such a card, and the words are
 * translated.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/workspace_command_picker_js_test.php');

// The card is built from the link's words, else the address's last part.
function test_workspace_note_media_missing_parts()
{
	$function = workspace_command_picker_js_test_function('mediaMissing');
	pg_assert_true($function !== '', 'mediaMissing() is found');

	$script = "'use strict';\nvar S = { media_missing: 'This file is not available.' };\n"
		. workspace_command_picker_js_test_function('t') . $function
		. "console.log(JSON.stringify([\n"
		. "  mediaMissing('Cat photo', 'https://example.com/cat.jpg'),\n"
		. "  mediaMissing('  ', 'https://example.com/my%20cat.jpg'),\n"
		. "  mediaMissing('', 'https://example.com/a%zz.png'),\n"
		. "  mediaMissing(null, 'https://example.com/cat.jpg?v=2'),\n"
		. "  mediaMissing('', '')\n"
		. "]));\n";
	$answer = workspace_command_picker_js_test_node($script);

	if ($answer === null) {
		return;
	}

	$card = function ($name) {
		return array('icon' => 'bi-file-earmark-image', 'name' => $name, 'text' => 'This file is not available.');
	};

	pg_assert_same(array($card('Cat photo'), $card('my cat.jpg'), $card('a%zz.png'), $card('cat.jpg'), $card('')), $answer);
}

// Caught on the way down, only for a note's picture, never writing the text.
function test_workspace_note_media_missing_wiring()
{
	$source = workspace_command_picker_js_test_source();
	$at = strpos($source, "document.addEventListener('error', function (event) {");
	pg_assert_true($at !== false, 'the error listener is there');

	$end = strpos($source, '}, true);', (int) $at);
	pg_assert_true($end !== false, 'the listener is caught on the way down');

	$body = substr($source, (int) $at, (int) $end - (int) $at);
	pg_assert_true(strpos($body, "closest('.ws-media-image')") !== false, 'only a note picture is replaced');
	pg_assert_true(strpos($body, 'data-markup') === false, "the card's text is not written");
	pg_assert_true(strpos($body, 'fetch(') === false, 'no request is added');

	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_true(strpos($css, '.ws-rich-block-media:has(.ws-media-gone) [data-ws-media-action]') !== false, 'Edit the picture is hidden');

	pg_assert_same('This file is not available.', ws_js_strings()['media_missing'] ?? null, 'the words are sent to the screen');
}
