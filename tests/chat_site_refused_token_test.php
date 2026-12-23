<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the site chat answers when the token does not match the session: that
 * cookies are needed where the browser sent none, else that the session has
 * expired. chat.php is a URL-called file, so its two functions are read out
 * of the source and run with a stand-in for the switch.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_scheme.php');

function chat_site_refused_token_enabled()
{
	return true;
}

function chat_site_refused_token_load()
{
	if (function_exists('chat_site_refused_token_run')) {
		return;
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/chat.php'));

	foreach (array('pg_chat_site_token_ok', 'pg_chat_handle_site_action') as $name) {
		preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $match);
		pg_assert_true(isset($match[0]), $name . '() is found in chat.php');
		eval(str_replace(
			array('function pg_chat_handle_site_action(', 'pg_chat_site_enabled()', 'pg_chat_site_token_ok('),
			array('function chat_site_refused_token_run(', 'chat_site_refused_token_enabled()', 'chat_site_refused_token_ok('),
			$match[0]
		));
	}
}

// The answer to a message sent with $token, the session's being "good".
function chat_site_refused_token_answer(array $cookies, $token)
{
	chat_site_refused_token_load();

	$kept = array($_COOKIE, isset($_SESSION) ? $_SESSION : null);
	$_COOKIE = $cookies;
	$_SESSION = array('software' => array('token' => 'good'));

	$answer = chat_site_refused_token_run('site_chat_send', array('token' => $token, 'body' => 'Hello'));

	$_COOKIE = $kept[0];
	$_SESSION = ($kept[1] === null) ? array() : $kept[1];

	return $answer;
}

function test_chat_site_without_cookies_names_the_cookies()
{
	$answer = chat_site_refused_token_answer(array(), 'other');

	pg_assert_same('error', $answer['status']);
	pg_assert_contains('This needs cookies', $answer['message']);
}

function test_chat_site_with_a_lost_session_asks_for_a_reload()
{
	$answer = chat_site_refused_token_answer(array('pg_ret' => '1'), 'other');

	pg_assert_same('error', $answer['status']);
	pg_assert_contains('Your session has expired. Reload the page', $answer['message']);
}
