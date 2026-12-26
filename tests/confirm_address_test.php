<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Confirm my address" (includes/fn/confirm_address.php): which
 * way its link goes in the session that asked, in another browser, in
 * another account and once it expired; the welcome e-mail's link; where the
 * button stands and who never sees it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_support_requests.php');

// The functions that read and write the account, with the database answered
// here. $GLOBALS['_confirm']: row (the user's), session user, sql, stamped,
// mails, drawn (the welcome page's body, {link} for its link).
function _confirm_load()
{
	if (function_exists('PgConfirmAddress\\pg_confirm_address_prove')) {
		return;
	}

	$source = '';

	foreach (array('pg_confirm_address_session_user', 'pg_confirm_address_account', 'pg_confirm_address_remember',
		'pg_confirm_address_store', 'pg_confirm_address_send', 'pg_confirm_address_prove') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	$welcome = pg_test_function_source('pg_account_email_send_welcome');

	eval('namespace PgConfirmAddress;
		const ORGANIZATION_NAME = "ACME";
		const EMAIL_ADDRESS = "site@example.com";
		const PG_FUNCTIONS_DIR = \PG_FUNCTIONS_DIR;
		class db { public static $con = null; }
		function pg_user_email_verified_at_column() { return $GLOBALS["_confirm"]["column"]; }
		function pg_user_enabled_sql() { return ""; }
		function pg_session_signed_in() { return !empty($_SESSION["sessionuserid"]); }
		function pg_password_reset_new_token() { return array("token" => "NewToken12345678", "hash" => hash("sha256", "NewToken12345678")); }
		function pg_confirm_address_link($token) { return "https://example.com/set-password?k=" . $token; }
		function pg_outside_mail_account_lang($role, $build) { return $build(); }
		function log_activity($text, $user = "") {}
		function pg_log_lang($text) { return ""; }
		function email($mail) { $GLOBALS["_confirm"]["mails"][] = $mail; return true; }
		function pg_user_email_verified_stamp($user_id) { $GLOBALS["_confirm"]["stamped"][] = $user_id; $GLOBALS["_confirm"]["row"]["user_email_verified_at"] = 1790000000; }
		function mysqli_affected_rows($con) { return $GLOBALS["_confirm"]["changed"]; }
		function db_item($sql) {
			$row = $GLOBALS["_confirm"]["row"];
			return (is_array($row) && preg_match("/user_id = \'(\d+)\'/", $sql, $m) && ((int) $m[1] === $row["user_id"])) ? $row : null;
		}
		function db($sql) {
			$GLOBALS["_confirm"]["sql"][] = $sql;
			$row = &$GLOBALS["_confirm"]["row"];
			$GLOBALS["_confirm"]["changed"] = 0;
			if (strpos($sql, "token = NULL") !== false) {
				if (preg_match("/token = \'([0-9a-f]{64})\'/", $sql, $m) && ($m[1] === $row["token"])) {
					$row["token"] = null;
					$GLOBALS["_confirm"]["changed"] = 1;
				}
			} elseif (preg_match("/token = \'([0-9a-f]{64})\'/", $sql, $m)) {
				$row["token"] = $m[1];
				$row["token_timestamp"] = time();
				$GLOBALS["_confirm"]["changed"] = 1;
			}
			return true;
		}
		function pg_account_email_setting($type, $kind, $widget) { return array("page_id" => $GLOBALS["_confirm"]["page"], "chosen" => 0, "subject" => "Hi"); }
		function pg_account_email_drawn($role, $page, $ctx, $subject, $fallback) {
			return array("Welcome", str_replace("{link}", "<a href=\"" . ($ctx["set_password_url"] ?? "") . "\">", $GLOBALS["_confirm"]["drawn"]));
		}
		function pg_account_email_has_link($body, $token) { return \pg_account_email_has_link($body, $token); }
		function pg_account_email_confirm_secret($body, $layout, $token) { return \pg_account_email_confirm_secret($body, $layout, $token); }
		' . $source . $welcome);
}

// A signed-in account 7 whose address is not proven, with nothing asked yet.
function _confirm_start($more = array())
{
	_confirm_load();
	$_SESSION = array('sessionuserid' => 7, 'software' => array());
	$GLOBALS['_confirm'] = $more + array('column' => true, 'page' => 5, 'drawn' => '{link}', 'sql' => array(), 'mails' => array(), 'stamped' => array(), 'changed' => 0,
		'row' => array('user_id' => 7, 'user_email' => 'ana@example.com', 'user_username' => 'ana', 'user_role' => 3,
			'user_email_verified_at' => 0, 'token' => null, 'token_timestamp' => 0));
}

function test_confirm_address_same_session_proves_and_spends_the_link()
{
	_confirm_start();
	\PgConfirmAddress\pg_confirm_address_send(7);

	$mail = $GLOBALS['_confirm']['mails'][0];
	pg_assert_same('ana@example.com', $mail['to'], 'the stored address');
	pg_assert_same(true, $mail['secret'], 'a live link');
	pg_assert_contains('?k=NewToken12345678', $mail['body']);
	pg_assert_false(strpos(json_encode($_SESSION), 'NewToken12345678') !== false, 'the session keeps no token');

	$GLOBALS['_confirm']['sql'] = array();
	pg_assert_same('proven', \PgConfirmAddress\pg_confirm_address_prove('NewToken12345678'));
	pg_assert_same(array(7), $GLOBALS['_confirm']['stamped']);
	pg_assert_same(null, $GLOBALS['_confirm']['row']['token'], 'the link is spent');
	pg_assert_same(1, count($GLOBALS['_confirm']['sql']), 'one write: the link');

	foreach (array('user_password', 'passkey', 'mfa', 'user_identities', 'auth_tokens') as $kept) {
		pg_assert_false(strpos($GLOBALS['_confirm']['sql'][0], $kept) !== false, $kept . ' stays');
	}

	pg_assert_same('again', \PgConfirmAddress\pg_confirm_address_prove('NewToken12345678'), 'the same link pressed twice');
	pg_assert_same(array(7), $GLOBALS['_confirm']['stamped'], 'proven once');
}

function test_confirm_address_another_browser_signed_out_sets_a_password()
{
	_confirm_start();
	\PgConfirmAddress\pg_confirm_address_send(7);
	$_SESSION = array('software' => array());
	$GLOBALS['_confirm']['sql'] = array();

	pg_assert_same('password', \PgConfirmAddress\pg_confirm_address_prove('NewToken12345678'));
	pg_assert_same(array(), $GLOBALS['_confirm']['sql'], 'opening it writes nothing');
	pg_assert_same(array(), $GLOBALS['_confirm']['stamped'], 'and proves nothing');
	pg_assert_same(true, pg_set_password_link_proves_email('NewToken12345678', 7, time(), 'key'), 'the new password proves it, as with Forgot password');

	// The same account signed in there, which asked for nothing.
	$_SESSION = array('sessionuserid' => 7, 'software' => array());
	pg_assert_same('password', \PgConfirmAddress\pg_confirm_address_prove('NewToken12345678'));
	pg_assert_same(array(), $GLOBALS['_confirm']['stamped']);
}

function test_confirm_address_another_account_signed_in_sets_a_password()
{
	_confirm_start();
	\PgConfirmAddress\pg_confirm_address_send(7);
	$_SESSION['sessionuserid'] = 8;
	$GLOBALS['_confirm']['sql'] = array();

	pg_assert_same('password', \PgConfirmAddress\pg_confirm_address_prove('NewToken12345678'));
	pg_assert_same(array(), $GLOBALS['_confirm']['sql']);
	pg_assert_same(array(), $GLOBALS['_confirm']['stamped']);

	$kept = pg_session_leave_account($_SESSION);
	pg_assert_false(isset($kept['software']['confirm_address']), 'another sign-in drops it');
}

function test_confirm_address_expired_or_replaced_link_ends_the_session_note()
{
	foreach (array('expired' => array('token_timestamp' => time() - 86401), 'a changed address or password' => array('token' => null),
		'a newer request' => array('token' => str_repeat('a', 64))) as $label => $change) {
		_confirm_start();
		\PgConfirmAddress\pg_confirm_address_send(7);
		$GLOBALS['_confirm']['row'] = $change + $GLOBALS['_confirm']['row'];
		$GLOBALS['_confirm']['sql'] = array();

		pg_assert_same('password', \PgConfirmAddress\pg_confirm_address_prove('NewToken12345678'), $label);
		pg_assert_same(array(), $GLOBALS['_confirm']['stamped'], $label);
		pg_assert_same(array(), $GLOBALS['_confirm']['sql'], $label);
		pg_assert_false(isset($_SESSION['software']['confirm_address']), $label . ': the note is gone');
	}

	// An unknown link leaves the note of the one that was asked for.
	_confirm_start();
	\PgConfirmAddress\pg_confirm_address_send(7);
	pg_assert_same('password', \PgConfirmAddress\pg_confirm_address_prove('AnotherToken1234'));
	pg_assert_true(isset($_SESSION['software']['confirm_address']));
}

function test_confirm_address_welcome_mail_carries_the_link_of_the_sign_up_session()
{
	_confirm_start();
	\PgConfirmAddress\pg_account_email_send_welcome(7, 'registration', 0);
	$mail = $GLOBALS['_confirm']['mails'][0];
	pg_assert_contains('?k=NewToken12345678', $mail['body']);
	pg_assert_same(true, $mail['secret'], 'a live link');
	pg_assert_same('proven', \PgConfirmAddress\pg_confirm_address_prove('NewToken12345678'), 'the first click');

	$plain = function ($label) {
		\PgConfirmAddress\pg_account_email_send_welcome(7, 'registration', 0);
		$mails = $GLOBALS['_confirm']['mails'];
		pg_assert_same(1, count($mails), $label . ': the mail still goes');
		pg_assert_false(strpos($mails[0]['body'], '?k=') !== false, $label . ': no link');
		pg_assert_true(empty($mails[0]['secret']), $label);
		pg_assert_same(array(), $GLOBALS['_confirm']['sql'], $label . ': nothing is written');
		pg_assert_false(isset($_SESSION['software']['confirm_address']), $label);
	};

	_confirm_start(array('drawn' => '<p>Hello</p>'));
	$plain('a page without the link');

	_confirm_start();
	$_SESSION = array();
	$plain('an application\'s sign-up, without a session');

	_confirm_start();
	$GLOBALS['_confirm']['row']['user_email_verified_at'] = 1790000000;
	$plain('proven by a provider');

	_confirm_start(array('page' => 0));
	\PgConfirmAddress\pg_account_email_send_welcome(7, 'registration', 0);
	pg_assert_same(array(array(), array()), array($GLOBALS['_confirm']['mails'], $GLOBALS['_confirm']['sql']), 'no welcome e-mail, nothing added');
}

function test_confirm_address_who_is_offered_the_button()
{
	_confirm_start();
	pg_assert_same('ana@example.com', \PgConfirmAddress\pg_confirm_address_account(7)['user_email'] ?? '');
	pg_assert_same(null, \PgConfirmAddress\pg_confirm_address_account(8), 'not the account signed in');

	$_SESSION['software']['logged_in_as_different_user'] = true;
	pg_assert_same(null, \PgConfirmAddress\pg_confirm_address_account(7), 'an operator signed in as the member');

	foreach (array('proven' => 1790000000, 'counted at the upgrade' => 1) as $label => $value) {
		_confirm_start();
		$GLOBALS['_confirm']['row']['user_email_verified_at'] = $value;
		pg_assert_same(null, \PgConfirmAddress\pg_confirm_address_account(7), $label);
		\PgConfirmAddress\pg_confirm_address_send(7);
		pg_assert_same(array(array(), array()), array($GLOBALS['_confirm']['mails'], $GLOBALS['_confirm']['sql']), $label . ': no mail');
	}

	_confirm_start(array('column' => false));
	pg_assert_same(null, \PgConfirmAddress\pg_confirm_address_account(7), 'a site without the column');
}

// Both sentences, and staff are told of nothing that stays theirs.
function test_confirm_address_mail_says_both_outcomes()
{
	$member = pg_confirm_address_outcomes(3);
	pg_assert_same(2, count($member));
	pg_assert_contains('nothing else changes', $member[0]);
	pg_assert_contains('new password', $member[1]);
	pg_assert_contains('passkeys', $member[1]);
	pg_assert_false(strpos(pg_confirm_address_outcomes(1)[1], 'passkeys') !== false, 'staff keep them');
}

function test_confirm_address_button_stands_by_the_address()
{
	$text = function ($bound) {
		return array('type' => 'content', 'props' => array('contentType' => 'paragraph', '_bindings' => array('text' => $bound)), 'children' => array());
	};
	$box = function ($tag, $children, $class = '') {
		return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => $class), 'children' => $children);
	};

	$tree = $box('root', array($box('div', array($text('username'), $text('email_address'), $text('full_name')))));
	pg_confirm_address_place($tree, '<b>x</b>');
	pg_assert_same('<b>x</b>', $tree['children'][0]['children'][2]['props']['html'] ?? '', 'right after the address');

	$tree = $box('root', array($box('table', array($box('tr', array($box('td', array($text('email_address')))))))));
	pg_confirm_address_place($tree, '<b>x</b>');
	pg_assert_same('<b>x</b>', $tree['children'][0]['children'][0]['children'][0]['children'][1]['props']['html'] ?? '', 'inside the cell');

	$tree = $box('root', array($box('p', array($box('span', array($text('email_address')))))));
	pg_confirm_address_place($tree, '<b>x</b>');
	pg_assert_same('<b>x</b>', $tree['children'][1]['props']['html'] ?? '', 'after the paragraph, never inside it');

	$tree = $box('root', array($box('ul', array($text('email_address')), 'list-group')));
	pg_confirm_address_place($tree, '<b>x</b>');
	pg_assert_same('<b>x</b>', $tree['children'][1]['props']['html'] ?? '', 'after a list');

	$tree = $box('root', array(array('type' => 'container', 'props' => array(), 'children' => array($text('username')))));
	pg_confirm_address_place($tree, '<b>x</b>');
	pg_assert_contains('<b>x', json_encode($tree), 'a page that shows no address still has it');
}

function test_confirm_address_button_in_the_support_requests()
{
	$view = array(array('url' => '', 'last_answer' => '', 'subject' => 'Mug', 'number' => '#T9', 'tone' => 'info', 'label' => 'Open'));
	$html = pg_support_request_account_html($view, 'The sentence', '<form>b</form>');
	pg_assert_true(strpos($html, 'The sentence') < strpos($html, '<form>b</form>'), 'under the sentence');
	pg_assert_true(strpos($html, '<form>b</form>') < strpos($html, 'Mug'), 'over the rows');
	pg_assert_false(strpos(pg_support_request_account_html($view, 'The sentence'), '<form') !== false);

	$loop = array('type' => 'loop_area', 'props' => array('source' => 'account.requests'), 'children' => array());
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'list-group pg-sw-requests'), 'children' => array($loop))));
	pg_support_request_account_unlink($tree, 'The sentence', '<form>b</form>');
	pg_assert_contains('<form>b', stripslashes(json_encode($tree['children'][0]['children'][1])), 'an opened page too');
}

// Both set password screens ask before they draw the form; the post, the
// limits and the stored address are account_security.php's.
function test_confirm_address_is_wired()
{
	foreach (array('_render_system_widget_set_password', 'pg_my_account_screen', '_render_system_widget_my_account') as $function) {
		pg_assert_contains('pg_confirm_address_', pg_test_function_source($function), $function);
	}

	pg_assert_contains('pg_confirm_address_open(', pg_test_read_source(PG_FUNCTIONS_DIR . '/get_set_password.php'));
	pg_assert_contains('pg_confirm_address_block(', pg_test_read_source(PG_FUNCTIONS_DIR . '/get_my_account.php'));
	pg_assert_contains('pg_confirm_address_block(', pg_test_read_source(PG_FUNCTIONS_DIR . '/privacy_request.php'));

	$post = pg_test_read_source(PG_FUNCTIONS_DIR . '/account_security.php');
	$token = strpos($post, 'validate_token_field();');
	$asked = strpos($post, "if (\$action === 'confirm_address') {");
	pg_assert_true(($token !== false) && ($asked !== false) && ($token < $asked), 'the form token first');

	$request = pg_test_function_source('pg_confirm_address_request');
	pg_assert_true(strpos($request, 'pg_password_reset_guard(') < strpos($request, 'pg_confirm_address_send('), 'the limits before the mail');
	pg_assert_false(strpos($request, '$_POST') !== false, 'no typed address is read');
}
