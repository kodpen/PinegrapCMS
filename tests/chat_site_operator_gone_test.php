<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site chat while the person chosen under "Who answers visitors" cannot
 * answer (deleted or disabled): no bubble and no new chat, as when nobody is
 * chosen, while a chat already open goes on. chat.php is a URL-called file,
 * so its functions are read out of the source and run in a namespace of
 * their own, with stand-ins for the database, the session's chat and the
 * settings.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_scheme.php');

function chat_site_operator_gone_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php');
}

function chat_site_operator_gone_load()
{
	if (function_exists('PgTestChatOperator\pg_chat_site_enabled')) {
		return;
	}

	$code = 'namespace PgTestChatOperator;
		function state() { return $GLOBALS["chat_site_operator_gone"]; }
		function pg_chat_enabled() { return state()["chat"]; }
		function pg_chat_user_row($id) {
			$GLOBALS["chat_site_operator_gone"]["reads"]++;
			$rows = state()["users"];
			return isset($rows[$id]) ? $rows[$id] : null;
		}
		function pg_chat_presence($time) { return "online"; }
		function pg_chat_site_conversation() { return state()["conversation"]; }
		function pg_chat_site_identity() { return array("member" => false, "name" => "", "email" => ""); }
		function pg_chat_site_messages($id, $since) { return array(); }
		function pg_chat_site_token_ok($request) { return true; }
		function pg_chat_site_send($id, $body, $url) { return array("status" => "success", "ran" => "send"); }
		function pg_chat_site_poll($id, $since, $typing, $seen = true) { return array("status" => "success", "ran" => "poll"); }
		function pg_chat_site_attach($id, $name, $data) { return array("status" => "success", "ran" => "attach"); }
		';

	foreach (array('pg_chat_operator_row', 'pg_chat_operator_state', 'pg_chat_site_switched_on', 'pg_chat_site_enabled', 'pg_chat_site_continues', 'pg_chat_site_operator', 'pg_chat_site_operator_online', 'pg_chat_handle_site_action') as $name) {
		preg_match('/^function ' . $name . '\(.*?^\}/ms', chat_site_operator_gone_source(), $match);
		pg_assert_true(isset($match[0]), $name . '() is found in chat.php');
		$code .= "\n" . $match[0];
	}

	eval(str_replace(
		array("defined('CHAT_SITE_ENABLED')", "defined('CHAT_OPERATOR_USER_ID')", 'CHAT_SITE_ENABLED', 'CHAT_OPERATOR_USER_ID'),
		array('true', 'true', 'state()["bubble"]', 'state()["operator"]'),
		$code
	));
}

// The person chosen is $operator; accounts 101-199 are there, 201-299 are
// disabled, the rest are deleted. Each test takes ids of its own: a row is
// kept for the request.
function chat_site_operator_gone_set($operator, $conversation = null, $chat = true, $bubble = true)
{
	chat_site_operator_gone_load();

	$users = array();

	for ($i = 1; $i <= 99; $i++) {
		$users[100 + $i] = array('id' => 100 + $i, 'online_timestamp' => 1, 'user_disabled_at' => 0);
		$users[200 + $i] = array('id' => 200 + $i, 'online_timestamp' => 1, 'user_disabled_at' => 1700000000);
	}

	$GLOBALS['chat_site_operator_gone'] = array('operator' => $operator, 'chat' => $chat, 'bubble' => $bubble, 'conversation' => $conversation, 'users' => $users, 'reads' => 0);
}

function chat_site_operator_gone_call($name, array $arguments = array())
{
	return call_user_func_array('PgTestChatOperator\\' . $name, $arguments);
}

function chat_site_operator_gone_open_chat()
{
	return array('id' => 9, 'status' => 'open', 'target_last_read_id' => 0);
}

function test_chat_site_operator_state_says_who_cannot_answer()
{
	chat_site_operator_gone_set(101);

	pg_assert_same('', chat_site_operator_gone_call('pg_chat_operator_state', array(101)), 'an account that is there answers');
	pg_assert_same('none', chat_site_operator_gone_call('pg_chat_operator_state', array(0)), 'nobody is chosen');
	pg_assert_same('disabled', chat_site_operator_gone_call('pg_chat_operator_state', array(201)), 'a disabled account signs in nowhere');
	pg_assert_same('deleted', chat_site_operator_gone_call('pg_chat_operator_state', array(301)), 'a deleted account');
}

function test_chat_site_bubble_only_while_somebody_can_answer()
{
	foreach (array(102 => true, 0 => false, 202 => false, 302 => false) as $operator => $shown) {
		chat_site_operator_gone_set($operator);
		pg_assert_same($shown, chat_site_operator_gone_call('pg_chat_site_enabled'), 'operator ' . $operator);
	}

	chat_site_operator_gone_set(202);
	pg_assert_false(chat_site_operator_gone_call('pg_chat_site_operator_online'), 'a disabled person is not online, however recently seen');
}

// Asked on every page view: one read of the person's row in a request, and
// none while a switch is off or nobody is chosen.
function test_chat_site_bubble_reads_the_operator_once()
{
	chat_site_operator_gone_set(103);
	chat_site_operator_gone_call('pg_chat_site_enabled');
	chat_site_operator_gone_call('pg_chat_site_enabled');
	chat_site_operator_gone_call('pg_chat_site_operator_online');
	pg_assert_same(1, $GLOBALS['chat_site_operator_gone']['reads'], 'one read');

	foreach (array(array(104, null, false, true), array(104, null, true, false), array(0, null, true, true)) as $case) {
		chat_site_operator_gone_set($case[0], $case[1], $case[2], $case[3]);
		pg_assert_false(chat_site_operator_gone_call('pg_chat_site_enabled'));
		pg_assert_same(0, $GLOBALS['chat_site_operator_gone']['reads'], 'no read');
	}
}

function test_chat_site_new_chat_is_refused_while_nobody_can_answer()
{
	foreach (array(0, 203, 303) as $operator) {
		foreach (array('site_chat_bootstrap', 'site_chat_captcha', 'site_chat_send', 'site_chat_attach') as $action) {
			chat_site_operator_gone_set($operator);
			$answer = chat_site_operator_gone_call('pg_chat_handle_site_action', array($action, array('body' => 'Hello')));
			pg_assert_same('error', $answer['status'], $action . ' with operator ' . $operator);
			pg_assert_same(lang('Chat is not available right now.'), $answer['message'], $action . ' says why');
		}
	}
}

function test_chat_site_open_chat_goes_on_without_the_operator()
{
	foreach (array(0, 204, 304) as $operator) {
		foreach (array('site_chat_send' => 'send', 'site_chat_poll' => 'poll', 'site_chat_attach' => 'attach') as $action => $ran) {
			chat_site_operator_gone_set($operator, chat_site_operator_gone_open_chat());
			$answer = chat_site_operator_gone_call('pg_chat_handle_site_action', array($action, array('conversation_id' => 9)));
			pg_assert_same($ran, isset($answer['ran']) ? $answer['ran'] : '', $action . ' with operator ' . $operator);
		}

		$boot = chat_site_operator_gone_call('pg_chat_handle_site_action', array('site_chat_bootstrap', array()));
		pg_assert_same('success', $boot['status'], 'the window opens on the chat');
		pg_assert_same(9, $boot['data']['conversation']['id'], 'with its messages');
		pg_assert_false($boot['data']['operator_online'], 'the person shows as offline');
	}

	// A chat closed or deleted meanwhile: the poll still answers it.
	chat_site_operator_gone_set(204);
	$poll = chat_site_operator_gone_call('pg_chat_handle_site_action', array('site_chat_poll', array('conversation_id' => 9)));
	pg_assert_same('poll', isset($poll['ran']) ? $poll['ran'] : '', 'the page learns how the chat ended');

	// The switches stay absolute.
	chat_site_operator_gone_set(204, chat_site_operator_gone_open_chat(), true, false);
	$off = chat_site_operator_gone_call('pg_chat_handle_site_action', array('site_chat_poll', array('conversation_id' => 9)));
	pg_assert_same('error', $off['status'], 'with the bubble off nothing passes');
}

function test_chat_site_operator_gone_is_wired()
{
	preg_match('/^function pg_chat_render_site_widget\(.*?^\}/ms', chat_site_operator_gone_source(), $render);
	pg_assert_contains('if (!$member && !pg_chat_site_enabled() && !pg_chat_site_continues()) {', $render[0], 'the bubble stays for a visitor whose chat is open');

	preg_match('/^function pg_chat_user_row\(.*?^\}/ms', chat_site_operator_gone_source(), $row);
	pg_assert_contains("pg_user_has_disabled_at() ? ', user.user_disabled_at'", $row[0], 'the row says whether the account is disabled');

	$pane = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/contact.php');
	pg_assert_contains('pg_chat_operator_state($chat_operator_user_id)', $pane, 'Site Settings asks the same check');
	pg_assert_contains('id="chat_operator_user_id_warning"', $pane, 'the warning stands beside the field');
	pg_assert_contains('Choose someone else, or enable the account again.', $pane, 'and says what to do');
	pg_assert_false(strpos($pane, 'SELECT COUNT(*) FROM user') !== false, 'no check of its own');
}
