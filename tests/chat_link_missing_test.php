<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the link of a chat e-mail or a bell line (?chat=N) whose conversation
 * is deleted, cleared by its retention rule or not the reader's: the talk's
 * place says so instead of asking the reader to choose a conversation.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A function of the chat script, up to its closing brace at the same indent.
function chat_link_missing_function($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/chat_backend.src.js');

	return preg_match('/^    function ' . $name . '\(.*?^    }$/ms', $source, $m) ? $m[0] : '';
}

/**
 * Opens conversation 9 by its address and gives what the talk's place shows.
 *
 * @param string $open JSON of the conversation already open, null for none
 * @param string $list JSON of the reader's conversations
 * @return string|null null without node
 */
function chat_link_missing_shown($open, $list)
{
	$file = tempnam(sys_get_temp_dir(), 'pgchat');
	file_put_contents($file, 'var hasTalk = true, frame = {}, shown = "";
var STR = { choose_conversation: "choose", conversation_missing: "missing" };
var state = { conversation: ' . $open . ' };
var panel = { textContent: "", appendChild: function (node) { shown = node; } };
var root = { classList: { remove: function () {} } };
function el(tag, name, text) { return text; }
function openConversationView(talk) { shown = "talk " + talk.id; }
function api(action, data, done) { done({ status: "success", data: { conversations: ' . $list . ' } }); }
' . chat_link_missing_function('renderEmptyTalk') . "\n" . chat_link_missing_function('openById') . '
openById(9);
process.stdout.write(shown);
');
	$lines = array();
	$code = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);

	return ($code === 127) ? null : implode("\n", $lines);
}

function test_chat_link_to_a_missing_conversation_says_so()
{
	$missing = function_exists('exec') ? chat_link_missing_shown('null', '[{ "id": 4 }]') : null;

	if ($missing === null) {
		pg_assert_true(true, 'node is not here');
		return;
	}

	pg_assert_same('missing', $missing);
	pg_assert_same('talk 9', chat_link_missing_shown('null', '[{ "id": 4 }, { "id": 9 }]'), 'one of the list opens');
	pg_assert_same('', chat_link_missing_shown('{ "id": 4 }', '[]'), 'a talk opened meanwhile stays');
}

function test_chat_link_missing_has_its_sentence()
{
	require_once(PG_FUNCTIONS_DIR . '/chat.php');

	pg_assert_same(lang('This conversation could not be found, or it is not yours to read.'), pg_chat_panel_strings()['conversation_missing'] ?? '');
}
