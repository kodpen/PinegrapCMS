<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a save says about an account's other ways in when somebody
 * else gives it another e-mail address, and for the button that removes them
 * (includes/fn/user_ways_in.php, edit_user.php, POST /users/{id}).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_ways_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');

// Runs $body in a PHP process of its own on a stubbed account 9 (role
// $account['role'], password algo $account['algo']) that has $ways. Answers
// the JSON $body prints, null when PHP cannot be started.
function user_ways_in_run(array $ways, array $account, $body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgways');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["ways"] = ' . var_export($ways, true) . ';' . "\n"
		. '$GLOBALS["account"] = ' . var_export($account + array('role' => 3, 'algo' => 2), true) . ';' . "\n"
		. '$GLOBALS["log"] = array(); $GLOBALS["removed"] = array();' . "\n"
		. <<<'PHP'
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) {
	if (!is_array($text)) { return $text; }
	$out = str_replace('{suffix:1}', $text['suffix'] ?? '', $text['string']);
	foreach ((array) $text['vars'] as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', $value, $out); }
	return $out;
}
function pg_log_lang($text) { return lang($text); }
function log_activity($text, $who) { $GLOBALS['log'][] = array($text, $who); }
function get_token_field() { return '<input type="hidden" name="token" value="t"/>'; }
function pg_password_select_columns() { return 'user_id, user_password, user_password_algo'; }
function pg_password_row_algo($row) { return (int) $row['user_password_algo']; }
function pg_signin_provider_label($key) { return ucfirst($key); }
function pg_signin_other_identities($user_id, $but) { return $GLOBALS['ways']['providers'] ?? array(); }
function pg_passkey_count($user_id) { return $GLOBALS['ways']['passkeys'] ?? 0; }
function pg_mfa_table_exists() { return true; }
function pg_mfa_enabled($user_id) { return !empty($GLOBALS['ways']['two_step']); }
function pg_signin_ways_in_remove($user_id, $remove, $keep = '') { $GLOBALS['removed'][] = array($user_id, $remove, $keep); $GLOBALS['ways'] = array(); return array(); }
function db_item($sql) {
	return (strpos($sql, "user_id = '9'") !== false)
		? array('user_username' => 'ada', 'user_role' => $GLOBALS['account']['role'], 'user_id' => 9, 'user_password' => 'x', 'user_password_algo' => $GLOBALS['account']['algo'])
		: null;
}
require PG_FUNCTIONS_DIR . '/includes/fn/user_ways_in.php';

PHP
		. $body);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$answer = ($code === 0) ? json_decode(implode("\n", $out), true) : null;

	return ($answer !== null) ? $answer : array('error' => implode("\n", $out));
}

// The notice an editor reads after account 9 went from old@ to $new.
function user_ways_in_notice_of(array $ways, array $account = array(), array $editor = array('id' => 1, 'role' => 0), $new = 'new@example.test')
{
	$answer = user_ways_in_run($ways, $account,
		'echo json_encode(array(pg_user_ways_in_notice(9, ' . var_export($editor, true) . ', "old@example.test", ' . var_export($new, true) . ')));');

	return ($answer === null) ? null : (isset($answer['error']) ? $answer['error'] : $answer[0]);
}

function test_user_ways_in_notice_names_each_kind()
{
	$start = 'The e-mail address of ada was changed, and the account keeps its other ways in: ';

	foreach (array(
		'Google. '                                     => array('providers' => array('google')),
		'1 passkey. '                                  => array('passkeys' => 1),
		'two-step sign-in. '                           => array('two_step' => true),
		'Google, Apple, 3 passkeys, two-step sign-in. ' => array('providers' => array('google', 'apple'), 'passkeys' => 3, 'two_step' => true),
	) as $names => $ways) {
		$notice = user_ways_in_notice_of($ways);

		if ($notice === null) {
			return;
		}

		pg_assert_contains($start . $names, $notice, trim($names));
		pg_assert_contains('name="pg_remove_ways_in"', $notice, 'with the button');
		pg_assert_contains('name="token"', $notice, 'and the CSRF token');
		pg_assert_contains('method="post"', $notice, 'as a POST');
		pg_assert_same(false, strpos($notice, '@'), 'no address in it');
	}
}

function test_user_ways_in_notice_is_silent()
{
	$ways = array('providers' => array('google'), 'passkeys' => 1);

	if (user_ways_in_notice_of($ways) === null) {
		return;
	}

	pg_assert_same('', user_ways_in_notice_of($ways, array(), array('id' => 9, 'role' => 0)), "one's own account");
	pg_assert_same('', user_ways_in_notice_of($ways, array(), array('id' => 1, 'role' => 0), 'old@example.test'), 'the same address');
	pg_assert_same('', user_ways_in_notice_of($ways, array(), array('id' => 1, 'role' => 0), ' Old@Example.test'), 'letter case and spaces are no change');
	pg_assert_same('', user_ways_in_notice_of(array()), 'a password alone');
}

function test_user_ways_in_refusal()
{
	foreach (array(0, 1, 2, 3) as $role) {
		pg_assert_same('', pg_user_ways_in_refusal(array('id' => 1, 'role' => 0), 9, $role, 2), 'an administrator, role ' . $role);
	}

	pg_assert_same('', pg_user_ways_in_refusal(array('id' => 1, 'role' => '1'), 9, '2', 2), 'a designer, a manager');
	pg_assert_same('rights', pg_user_ways_in_refusal(array('id' => 1, 'role' => 1), 9, 1, 2), 'not another designer');
	pg_assert_same('rights', pg_user_ways_in_refusal(array('id' => 1, 'role' => 2), 9, 0, 2), 'nor an administrator');
	pg_assert_same('rights', pg_user_ways_in_refusal(array('id' => 1, 'role' => 3), 9, 3, 2), 'a user nobody');
	pg_assert_same('own', pg_user_ways_in_refusal(array('id' => 9, 'role' => 0), 9, 0, 2), "one's own account");
	pg_assert_same('no_password', pg_user_ways_in_refusal(array('id' => 1, 'role' => 0), 9, 3, 3), 'no password to sign in with');
}

function test_user_ways_in_notice_without_the_button()
{
	$ways = array('passkeys' => 2);
	$rights = user_ways_in_notice_of($ways, array('role' => 2), array('id' => 1, 'role' => 2));

	if ($rights === null) {
		return;
	}

	pg_assert_contains('2 passkeys.', $rights, 'named without the rights');
	pg_assert_same(false, strpos($rights, '<'), 'without the button');

	$bare = user_ways_in_notice_of($ways, array('algo' => 3));
	pg_assert_contains('It has no password yet', $bare, 'an account without a password');
	pg_assert_same(false, strpos($bare, '<form'), 'has no button either');
}

function test_user_ways_in_press()
{
	$ways = array('providers' => array('microsoft'), 'passkeys' => 2, 'two_step' => true);
	$press = function ($editor, $id = 9) {
		return '$r = pg_user_ways_in_press(' . $id . ', ' . var_export($editor, true) . ', "boss"); echo json_encode(array($r["refusal"], $GLOBALS["removed"], $GLOBALS["log"], $r["message"]));';
	};

	$done = user_ways_in_run($ways, array(), $press(array('id' => 1, 'role' => 0)));

	if ($done === null) {
		return;
	}

	pg_assert_same(array('', array(array(9, array('passkeys', 'two_step', 'other_providers', 'sessions'), '')),
		array(array('other ways in removed from user (ada): Microsoft, 2 passkeys, two-step sign-in', 'boss')),
		'Removed from ada: Microsoft, 2 passkeys, two-step sign-in. The account was signed out everywhere.'), $done, 'removed and logged with who pressed it');

	$refused = user_ways_in_run($ways, array('role' => 2), $press(array('id' => 1, 'role' => 2)));
	pg_assert_same('rights', $refused[0], 'refused without the rights');
	pg_assert_same(array(), $refused[1], 'nothing removed');
	pg_assert_same(array(array('access denied to remove the other ways in of user (ada)', 'boss')), $refused[2], 'and logged');

	$own = user_ways_in_run($ways, array('role' => 0), $press(array('id' => 9, 'role' => 0)));
	pg_assert_same(array('own', array()), array_slice($own, 0, 2), "not one's own account");

	$bare = user_ways_in_run($ways, array('algo' => 3), $press(array('id' => 1, 'role' => 0)));
	pg_assert_same(array('no_password', array()), array_slice($bare, 0, 2), 'never the last way in');

	$none = user_ways_in_run(array(), array(), $press(array('id' => 1, 'role' => 0)));
	pg_assert_same(array('', array(), array()), array_slice($none, 0, 3), 'nothing left: nothing removed, nothing logged');

	$missing = user_ways_in_run($ways, array(), $press(array('id' => 1, 'role' => 0), 8));
	pg_assert_same(array('missing', array()), array_slice($missing, 0, 2), 'no such account');
}

// The screen's own order: the token before the removal, the address read
// before the save, the notice only named there.
function test_user_ways_in_edit_user_screen()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php');
	$start = strpos($source, "if (isset(\$_POST['pg_remove_ways_in'])) {");
	pg_assert_true($start !== false, 'the button has its handler');

	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$token = strpos($body, 'validate_token_field();');
	$press = strpos($body, 'pg_user_ways_in_press($id, $user,');
	pg_assert_true(($token !== false) && ($press !== false) && ($token < $press), 'the token is checked first');
	pg_assert_true(strpos($body, 'output_error(') > $press, 'a refusal ends the request');

	$read = strpos($source, '$was_email = (string) db_value(');
	$save = strpos($source, 'pg_user_update($audit_user_id, $_POST');
	$notice = strpos($source, 'pg_user_ways_in_notice($audit_user_id, $user, $was_email, $_POST[\'email\'])');
	pg_assert_true(($read !== false) && ($read < $save) && ($save < $notice), 'the old address is read before the save');
}

function test_user_ways_in_api_warning()
{
	$user = array('id' => 9, 'email' => 'new@example.test');
	pg_assert_same($user + array('warning' => 'x'), api_user_updated_present($user, 'x'), 'the update answers with it');
	pg_assert_same($user + array('warning' => null), api_user_updated_present($user, ''), 'null when there is nothing to say');
	pg_assert_same(api_user_schema() + array('warning' => 'string?'), api_user_updated_schema(), 'declared');

	$text = user_ways_in_run(array('providers' => array('google')), array(), 'echo json_encode(array(pg_user_ways_in_text(9, 1, "old@example.test", "new@example.test"), $GLOBALS["removed"]));');

	if ($text !== null) {
		pg_assert_same(array('The e-mail address of ada was changed, and the account keeps its other ways in: Google.', array()), $text, 'the same sentence, nothing removed');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');
	$start = strpos($source, 'function api_users_update(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	pg_assert_contains("pg_user_ways_in_text(\$id, (int)\$owner['id'], (string)\$row['user_email'], (string)\$fields['email'])", $body, 'asked with the stored and the sent address');
	pg_assert_same(false, strpos($body, 'pg_user_ways_in_press'), 'and removes nothing');
}
