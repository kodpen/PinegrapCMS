<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the sign-in cookie of an install that shares its host with others
 * (includes/fn/sign_in_cookie.php): its name and path, the sign-in of before
 * the install had a name of its own, and what a sign-out clears. A small
 * browser keeps the cookies between the requests, which run in processes of
 * their own (helpers/sign_in_cookie_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/sign_in_cookie.php')) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/sign_in_cookie.php';
}

function _sign_in_token($letter)
{
	return str_repeat($letter, 24) . ':' . str_repeat('0', 64);
}

function _sign_in_row($letter, array $change = array())
{
	return $change + array('selector' => str_repeat($letter, 24), 'validator_hash' => hash('sha256', str_repeat('0', 64)),
		'user_id' => 1, 'expires_at' => time() + 9000, 'kind' => 'web');
}

function _sign_in_shop_key()
{
	return pg_session_install_name('auth', '/shop/');
}

/**
 * One request at an install. $jar holds the browser's cookies, "name path" =>
 * value, and takes what the answer sets and clears.
 *
 * @param array  $jar
 * @param string $folder PATH
 * @param array  $rows   the install's auth_tokens, left as the request left them
 * @param array  $steps  what the request does
 * @param array  $more   uri, session, https, table
 * @return array answers, sent, rows, queries, cookies
 */
function _sign_in_request(array &$jar, $folder, array &$rows, array $steps, array $more = array())
{
	$ask = $more + array('uri' => $folder . 'about', 'session' => array(), 'https' => false, 'table' => true);
	$ask += array('folder' => $folder, 'rows' => $rows, 'steps' => $steps, 'cookies' => array());

	// The longest path first, and PHP keeps the first of a name.
	$sent = array();
	foreach ($jar as $cookie => $value) {
		list($name, $path) = explode(' ', $cookie);
		if (strpos($ask['uri'], $path) === 0) {
			$sent[] = array(strlen($path), substr($name, 9, -1), $value);
		}
	}
	rsort($sent);
	foreach ($sent as $cookie) {
		$ask['cookies'] += array($cookie[1] => $cookie[2]);
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/sign_in_cookie_run.php') . ' '
		. escapeshellarg(base64_encode(json_encode($ask))) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), 'the request answers: ' . implode(' ', $lines));

	if (!is_array($answer)) {
		return array('answers' => array(), 'sent' => array(), 'rows' => array(), 'queries' => 0, 'cookies' => array());
	}

	foreach ($answer['sent'] as $cookie) {
		if ($cookie['value'] === '') {
			unset($jar[$cookie['name'] . ' ' . $cookie['path']]);
		} else {
			$jar[$cookie['name'] . ' ' . $cookie['path']] = $cookie['value'];
		}
	}

	$rows = $answer['rows'];

	return $answer;
}

function test_sign_in_cookie_root_is_unchanged()
{
	$jar = array();
	$rows = array();
	$expires = time() + 500;

	$answer = _sign_in_request($jar, '/', $rows, array(array('set', array('row' => _sign_in_row('a'), 'value' => _sign_in_token('a'), 'expires' => $expires))));
	pg_assert_same(array(array('name' => 'software[auth]', 'value' => _sign_in_token('a'), 'expires' => $expires, 'path' => '/', 'secure' => false, 'httponly' => true)), $answer['sent']);
	pg_assert_same(0, $answer['queries'], 'nothing is looked up');

	$answer = _sign_in_request($jar, '/', $rows, array(array('read'), array('clear')));
	pg_assert_same(array(_sign_in_token('a')), $answer['answers']);
	pg_assert_same(array(), $jar);
	pg_assert_same(1, count($answer['sent']));
	pg_assert_same(0, $answer['queries']);

	// A cookie of no row here is cleared as it always was.
	$jar = array('software[auth] /' => _sign_in_token('f'));
	_sign_in_request($jar, '/', $rows, array(array('clear')));
	pg_assert_same(array(), $jar);
}

function test_sign_in_cookie_subfolder_has_its_own_name_and_path()
{
	$jar = array();
	$rows = array();
	$name = 'software[' . _sign_in_shop_key() . ']';

	pg_assert_same(1, preg_match('/^auth_[0-9a-f]{10}$/', _sign_in_shop_key()));

	$answer = _sign_in_request($jar, '/shop/', $rows, array(array('set', array('row' => _sign_in_row('a'), 'value' => _sign_in_token('a'), 'expires' => 0))), array('https' => true));
	pg_assert_same(array(array('name' => $name, 'value' => _sign_in_token('a'), 'expires' => 0, 'path' => '/shop/', 'secure' => true, 'httponly' => true)), $answer['sent'], 'and no software[auth]');
	pg_assert_same(array(_sign_in_token('a')), _sign_in_request($jar, '/shop/', $rows, array(array('read')))['answers']);
	pg_assert_same(array(''), _sign_in_request($jar, '/', $rows, array(array('read')))['answers'], 'the root does not get it');
}

function test_sign_in_cookie_is_the_hosts_path_where_a_rewrite_hides_the_folder()
{
	$jar = array();
	$rows = array(_sign_in_row('a'));
	$set = array(array('set', array('row' => _sign_in_row('a'), 'value' => _sign_in_token('a'), 'expires' => 0)));
	$name = 'software[' . _sign_in_shop_key() . ']';

	_sign_in_request($jar, '/shop/', $rows, $set, array('uri' => '/about'));
	pg_assert_same(array($name . ' /'), array_keys($jar));

	_sign_in_request($jar, '/shop/', $rows, $set);
	_sign_in_request($jar, '/shop/', $rows, array(array('clear')));
	pg_assert_same(array(), $jar, 'a sign-out clears both');
}

function test_sign_in_cookie_of_before_is_taken_over_once()
{
	$jar = array('software[auth] /' => _sign_in_token('a'));
	$rows = array(_sign_in_row('a'));
	$name = 'software[' . _sign_in_shop_key() . ']';

	$answer = _sign_in_request($jar, '/shop/', $rows, array(array('read'), array('read')));
	pg_assert_same(array(_sign_in_token('a'), _sign_in_token('a')), $answer['answers'], 'nobody is signed out');
	pg_assert_same(array(array('name' => $name, 'value' => _sign_in_token('a'), 'expires' => 0, 'path' => '/shop/', 'secure' => false, 'httponly' => true)), $answer['sent'], 'sent once');

	$answer = _sign_in_request($jar, '/shop/', $rows, array(array('read')));
	pg_assert_same(array(_sign_in_token('a')), $answer['answers']);
	pg_assert_same(array(), $answer['sent']);
	pg_assert_same(0, $answer['queries'], 'its own cookie is not looked up here');

	// The browser is closed: the one that lasts until then is gone.
	unset($jar[$name . ' /shop/']);
	pg_assert_same(array(_sign_in_token('a')), _sign_in_request($jar, '/shop/', $rows, array(array('read')))['answers'], 'a remembered browser comes back');
}

function test_sign_in_cookie_of_another_install_is_neither_taken_nor_cleared()
{
	$other = array('software[auth] /' => _sign_in_token('b'));
	$jar = $other;
	$rows = array(_sign_in_row('a'));

	$answer = _sign_in_request($jar, '/shop/', $rows, array(array('read'), array('clear')));
	pg_assert_same(array(''), $answer['answers']);
	pg_assert_same($other, $jar);

	$set = array(array('set', array('row' => _sign_in_row('c'), 'value' => _sign_in_token('c'), 'expires' => 0)));
	_sign_in_request($jar, '/shop/', $rows, $set);
	pg_assert_same(_sign_in_token('b'), $jar['software[auth] /'], 'nor by a sign-in');

	_sign_in_request($jar, '/shop/', $rows, array(array('read'), array('logout')), array('session' => array('sessionusername' => 'x', 'sessionuserid' => 1)));
	pg_assert_same($other, $jar, 'nor by a sign-out');
}

function test_sign_in_cookie_of_before_goes_only_with_a_valid_row()
{
	$rows_of = array(
		'expired' => array(_sign_in_row('a', array('expires_at' => time() - 5))),
		'another second half' => array(_sign_in_row('a', array('validator_hash' => hash('sha256', 'x')))),
		'a customer application' => array(_sign_in_row('a', array('kind' => 'customer'))),
	);

	foreach ($rows_of as $what => $rows) {
		$jar = array('software[auth] /' => _sign_in_token('a'));
		$answer = _sign_in_request($jar, '/shop/', $rows, array(array('read')));
		pg_assert_same(array(''), $answer['answers'], $what);
		pg_assert_same(array(), $answer['sent'], $what);
	}

	foreach (array('', 'x', "a' OR 1=1 -- :" . str_repeat('0', 64), strtoupper(_sign_in_token('a')), _sign_in_token('a') . "\n") as $value) {
		$jar = array('software[auth] /' => $value);
		$rows = array(_sign_in_row('a'));
		$answer = _sign_in_request($jar, '/shop/', $rows, array(array('read')));
		pg_assert_same(array(array(''), 0), array($answer['answers'], $answer['queries']), json_encode($value));
	}

	// The files are here and the table is not yet.
	$jar = array('software[auth] /' => _sign_in_token('a'));
	$rows = array();
	pg_assert_same(array(''), _sign_in_request($jar, '/shop/', $rows, array(array('read')), array('table' => false))['answers']);
	pg_assert_same(1, count($jar));
}

function test_sign_in_cookie_sign_out_clears_the_installs_own_and_the_one_of_before()
{
	$session = array('sessionusername' => 'x', 'sessionuserid' => 1, 'software' => array('auth_selector' => str_repeat('a', 24), 'auth_user_id' => 1));
	$jar = array('software[auth] /' => _sign_in_token('a'));
	$rows = array(_sign_in_row('a'), _sign_in_row('b'));

	// Taken over first, then signed out by a later request; the row is gone
	// by the time the cookies are cleared.
	_sign_in_request($jar, '/shop/', $rows, array(array('read')));
	pg_assert_same(2, count($jar));
	_sign_in_request($jar, '/shop/', $rows, array(array('logout')), array('session' => $session));
	pg_assert_same(array(), $jar);
	pg_assert_same(array(str_repeat('b', 24)), array_column($rows, 'selector'), 'its token is revoked');

	// In one request.
	$jar = array('software[auth] /' => _sign_in_token('a'));
	$rows = array(_sign_in_row('a'));
	_sign_in_request($jar, '/shop/', $rows, array(array('logout')), array('session' => $session));
	pg_assert_same(array(), $jar);
	pg_assert_same(array(), $rows);
}

function test_sign_in_cookie_sign_out_at_one_install_leaves_the_other()
{
	$session = array('sessionusername' => 'x', 'sessionuserid' => 1);
	$sign_in = function ($letter) {
		return array(array('set', array('row' => _sign_in_row($letter), 'value' => _sign_in_token($letter), 'expires' => time() + 500)));
	};
	$jar = array();
	$root = array();
	$shop = array();
	_sign_in_request($jar, '/', $root, $sign_in('a'));
	_sign_in_request($jar, '/shop/', $shop, $sign_in('b'));

	$left = $jar;
	_sign_in_request($left, '/shop/', $shop, array(array('logout')), array('session' => $session));
	pg_assert_same(array(_sign_in_token('a')), _sign_in_request($left, '/', $root, array(array('read')))['answers']);
	pg_assert_same(array(''), _sign_in_request($left, '/shop/', $shop, array(array('read')))['answers']);

	_sign_in_request($jar, '/', $root, array(array('logout')), array('session' => $session));
	pg_assert_same(array('software[' . _sign_in_shop_key() . '] /shop/'), array_keys($jar), 'and the other way round');
}

function test_sign_in_cookie_sign_in_replaces_the_one_of_before()
{
	$jar = array('software[auth] /' => _sign_in_token('a'));
	$rows = array(_sign_in_row('a'));

	// A new password: the tokens go, a new one comes.
	$answer = _sign_in_request($jar, '/shop/', $rows, array(array('revoke_user', 1),
		array('set', array('row' => _sign_in_row('c'), 'value' => _sign_in_token('c'), 'expires' => 0)), array('read')));
	pg_assert_same(array('software[' . _sign_in_shop_key() . '] /shop/' => _sign_in_token('c')), $jar);
	pg_assert_same(array(''), $answer['answers'], 'the one of before is not issued again after it');
}

function test_sign_in_cookie_a_revoked_token_stays_revoked()
{
	// This browser was taken over; its token is revoked on another device.
	$jar = array('software[auth] /' => _sign_in_token('a'));
	$rows = array(_sign_in_row('a'), _sign_in_row('b'));
	_sign_in_request($jar, '/shop/', $rows, array(array('read')));
	unset($jar['software[' . _sign_in_shop_key() . '] /shop/']);
	$rows = array(_sign_in_row('b'));
	$session = array('sessionuserid' => 1, 'software' => array('auth_selector' => str_repeat('a', 24), 'auth_user_id' => 1));

	$answer = _sign_in_request($jar, '/shop/', $rows, array(array('binding'), array('read')), array('session' => $session));
	pg_assert_true($answer['answers'][0] !== '', 'the session ends');
	pg_assert_same('', $answer['answers'][1], 'and the token does not come back');
	pg_assert_same(array(), $answer['sent']);

	// Revoked earlier in the same request.
	$rows = array(_sign_in_row('a'));
	$answer = _sign_in_request($jar, '/shop/', $rows, array(array('revoke', str_repeat('a', 24)), array('read')));
	pg_assert_same(array(array(''), array()), array($answer['answers'], $answer['sent']));
}

function test_sign_in_cookie_signing_out_other_devices_keeps_this_one()
{
	$jar = array('software[auth] /' => _sign_in_token('a'));
	$rows = array(_sign_in_row('a'), _sign_in_row('b'));

	// Another device goes; this browser, taken over in the request, stays.
	$session = array('sessionuserid' => 1, 'software' => array('auth_selector' => str_repeat('a', 24), 'auth_user_id' => 1));
	_sign_in_request($jar, '/shop/', $rows, array(array('read'), array('revoke', str_repeat('b', 24))), array('session' => $session));
	pg_assert_same(array(str_repeat('a', 24)), array_column($rows, 'selector'));
	pg_assert_same(array(_sign_in_token('a')), _sign_in_request($jar, '/shop/', $rows, array(array('read')))['answers']);
}

function test_sign_in_cookie_sent_knows_every_installs_name()
{
	pg_assert_same(true, pg_sign_in_cookie_sent(array('software' => array('auth' => 'x'))));
	pg_assert_same(true, pg_sign_in_cookie_sent(array('software' => array(_sign_in_shop_key() => 'x'))));
	pg_assert_same(false, pg_sign_in_cookie_sent(array('software' => array('device_type' => 'x', 'author' => 'x', 0 => 'x'))));
	pg_assert_same(false, pg_sign_in_cookie_sent(array('software' => 'auth')));
	pg_assert_same(false, pg_sign_in_cookie_sent(array()));
}

function test_sign_in_cookie_is_named_nowhere_else()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(data|files|layouts)/|(^|/)(phpmailer|vendor|libraries)/~', $path)) {
			continue;
		}

		$source = (string) file_get_contents((string) $file);

		if ((strpos($source, 'software[auth') !== false)
			|| preg_match('/\[\s*[\'"]software[\'"]\s*\]\s*\[\s*[\'"]auth[\'"]\s*\]/', $source)) {
			$found[] = $path;
		}
	}

	pg_assert_same(array('includes/fn/sign_in_cookie.php'), $found, 'read through pg_sign_in_cookie(), written through pg_sign_in_cookie_set() and pg_sign_in_cookie_clear()');
}
