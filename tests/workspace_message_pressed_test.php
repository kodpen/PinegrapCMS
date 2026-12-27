<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the site writes for a press on a card: held to no writing
 * speed and not counted as the person's own, while their own messages are as
 * before (ws_message_pressed(), includes/workspace/messages.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_apply.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Messages of one person: $GLOBALS['wmp'] holds how many they typed in the
// last minute and what was written, each with its tag.
function workspace_message_pressed_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$source = "namespace wmp_test;\n"
		. 'const WS_MESSAGE_MAX = 4000; const WS_MESSAGES_A_MINUTE = ' . WS_MESSAGES_A_MINUTE . '; const WS_MESSAGE_UNATTENDED = "unattended";'
		. 'function lang($text) { return is_array($text) ? $text["string"] : $text; }'
		. 'function ws_can_post_channel($viewer, $channel) { return true; }'
		. 'function ws_tokens_normalise($text) { return $text; }'
		. 'function ws_mentions_typed_channel($text, $channel) { return $text; }'
		. 'function ws_message_unattended_ready() { return true; }'
		. 'function ws_flow_writing() { return 0; }'
		. 'function ws_messages_typed_lately($user_id, $now = null) { return count(array_keys($GLOBALS["wmp"], "", true)); }'
		. 'function ws_change_erp_readonly_refusal($viewer, $type) { return ""; }'
		. 'function send($options = array()) { $checked = ws_message_send_check(array("id" => 5), array("id" => 1), "words", $options);'
		. ' if ($checked["ok"]) { $GLOBALS["wmp"][] = ws_message_unattended_tag($options, 0); } return $checked["ok"]; }';

	foreach (array('ws_message_pressed', 'ws_message_unattended_tag', 'ws_rate_limited', 'ws_message_send_check') as $function) {
		$source .= "\n" . pg_test_function_source($function);
	}

	eval($source);
}

function test_workspace_message_pressed_is_not_the_persons_writing()
{
	workspace_message_pressed_load();
	$GLOBALS['wmp'] = array();

	for ($sent = 0; $sent < WS_MESSAGES_A_MINUTE; $sent++) {
		pg_assert_true(wmp_test\send(), 'their own message ' . $sent);
	}

	pg_assert_false(wmp_test\send(), 'one more of their own is refused, as before');

	// Four cards pressed: each writes its thing and its decision line.
	foreach (array('task', 'product', 'channel_note', 'note_word') as $card) {
		$was = wmp_test\ws_message_pressed(true);
		pg_assert_true(wmp_test\send(), $card . ' is written');
		wmp_test\ws_message_pressed($was);
		pg_assert_true(wmp_test\send(array('kind' => 'decision', 'unattended' => true)), 'and its decision line');
	}

	pg_assert_same(WS_MESSAGES_A_MINUTE, wmp_test\ws_messages_typed_lately(5), 'none of it is counted');
	pg_assert_false(wmp_test\send(), 'their own next message is still refused');
	unset($GLOBALS['wmp']);
}

// Every line the site writes for a decision made with a button, and the two
// places a change is checked and written in.
function test_workspace_message_pressed_every_place()
{
	foreach (array('ws_change_apply', 'ws_agent_undo_said', 'ws_bulk_finish', 'ws_change_chain_told', 'ws_mcp_call_run', 'ws_quick_edit_save', 'ws_quick_create_save', 'ws_task_time_invoice') as $function) {
		preg_match_all("/ws_message_send\(.*'kind' => 'decision'.*/", pg_test_function_source($function), $lines);
		pg_assert_true($lines[0] !== array(), $function . ' writes a decision line');

		foreach ($lines[0] as $line) {
			pg_assert_contains("'unattended' => true", $line, $function);
		}
	}

	foreach (array('ws_change_check', 'ws_change_write') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains('ws_message_pressed(true);', $source, $function);
		pg_assert_contains('} finally {', $source, $function . ' gives it back whatever happens');
	}
}
