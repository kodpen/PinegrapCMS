<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every completed sign-in leaves one line in the site log
 * (pg_session_sign_in(), pg_sign_in_log_text() in includes/authentication.php):
 * the roads that sign a person in are walked in the source, so a new one that
 * names no road, or writes a line of its own beside it, fails here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The roads that write no line here, and the only files that may name them.
function _sign_in_log_silent()
{
	return array(
		'goes_on'     => array('change_password.php'),
		'login_as'    => array('login_as_user.php'),
		'same_return' => array('get_file.php', 'includes/fn/auth.php'),
	);
}

function _sign_in_log_sources()
{
	static $sources = null;

	if ($sources !== null) {
		return $sources;
	}

	$sources = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			return !$file->isDir() || !in_array($file->getFilename(), array('data', 'local', 'vendor', 'phpmailer'), true);
		}));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$code = (string) file_get_contents($file->getPathname());

		if (preg_match('/pg_session_sign_in|pg_login_set_device_cookie|pg_post_password_signin|sessionuserid/', $code)) {
			$name = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

			// Without the comments, which name the functions too.
			$plain = '';
			foreach (token_get_all($code) as $token) {
				if (!is_array($token)) {
					$plain .= $token;
				} elseif (($token[0] !== T_COMMENT) && ($token[0] !== T_DOC_COMMENT)) {
					$plain .= $token[1];
				}
			}

			$sources[$name] = str_replace("\r\n", "\n", $plain);
		}
	}

	return $sources;
}

// file => the roads its calls of pg_session_sign_in() name, '?' for a call
// that names none.
function _sign_in_log_roads()
{
	$roads = array();

	foreach (_sign_in_log_sources() as $name => $code) {
		preg_match_all('/(?<!function )\bpg_session_sign_in\(([^;]*)\);/', $code, $calls);

		foreach ($calls[1] as $call) {
			// The array keys of the first two arguments are no roads.
			preg_match_all("/(?<!\[)'([a-z_]+)'/", $call, $named);
			$roads[$name] = array_merge($roads[$name] ?? array(), $named[1] ?: array('?'));
		}
	}

	return $roads;
}

function test_sign_in_log_every_road_is_named()
{
	$roads = _sign_in_log_roads();
	$unknown = pg_sign_in_log_text('no such road');

	foreach (array('index.php', 'membership_entrance.php', 'registration_entrance.php', 'mfa.php', 'signin.php', 'device_limit.php',
		'custom_form.php', 'submit_order.php', 'get_file.php', 'includes/fn/auth.php', 'includes/fn/passkeys.php') as $file) {
		pg_assert_true(!empty($roads[$file]), $file . ' is walked');
	}

	foreach ($roads as $file => $named) {
		foreach ($named as $road) {
			$silent = _sign_in_log_silent();

			if (isset($silent[$road])) {
				pg_assert_same('', pg_sign_in_log_text($road));
				pg_assert_true(in_array($file, $silent[$road], true), $file . ' may sign in without a line (' . $road . ')');
			} else {
				pg_assert_true(!in_array(pg_sign_in_log_text($road, array('x')), array('', $unknown), true),
					$file . ' names a road pg_sign_in_log_text() has a line for (' . $road . ')');
			}
		}
	}
}

// A file that mints a sign-in token signs the person in through the function
// that writes the line, and nothing else opens a session for an account.
function test_sign_in_log_no_other_way_in()
{
	foreach (_sign_in_log_sources() as $file => $code) {
		if (preg_match('/(?<!function )\bpg_login_set_device_cookie\(/', $code)) {
			pg_assert_true((bool) preg_match('/(?<!function )\b(pg_session_sign_in|pg_post_password_signin)\(/', $code), $file . ' mints a token and signs in');
		}

		// storefront_customer.php names the new account for one notice of a
		// request without a session, and takes it out again.
		if (!in_array($file, array('includes/authentication.php', 'includes/api/resources/storefront_customer.php'), true)) {
			pg_assert_same(0, preg_match('/\$_SESSION\[\'sessionuserid\'\]\s*=[^=]/', $code), $file . ' does not write the session user itself');
		}
	}
}

// One line: no screen writes one of these beside it.
function test_sign_in_log_is_written_in_one_place()
{
	foreach (_sign_in_log_sources() as $file => $code) {
		if ($file !== 'includes/authentication.php') {
			pg_assert_same(0, preg_match("/'(user (signed in|logged in'|logged into|was auto-logged in|opened an account)|User set password and was)/", $code), $file);
		}
	}

	$auth = _sign_in_log_sources();
	pg_assert_same(1, preg_match_all('/(?<!function )\bpg_sign_in_log\(/', $auth['includes/authentication.php']), 'called once');
}

function test_sign_in_log_roads_are_told_apart()
{
	$lines = array();

	foreach (array('password', 'remembered', 'reset_link', 'device_limit', 'new_account', 'form', 'order', 'installation', 'no such road') as $road) {
		$lines[] = pg_sign_in_log_text($road);
	}

	$lines[] = pg_sign_in_log_text('provider', array('Google'));
	$lines[] = pg_sign_in_log_text('passkey', array('My phone'));

	foreach (array('', 'remember_me', 'Google') as $first) {
		foreach (array('app', 'recovery', 'passkey', 'sms', 'setup') as $second) {
			$lines[] = pg_sign_in_log_text('two_step', array($first, $second, '7'));
		}
	}

	pg_assert_false(in_array('', $lines, true), 'none is empty');
	pg_assert_same(count($lines), count(array_unique($lines)), 'no two are the same');
	pg_assert_contains('My phone', pg_sign_in_log_text('passkey', array('My phone')));
	pg_assert_contains('Google', pg_sign_in_log_text('two_step', array('Google', 'app')));
}

function test_sign_in_log_second_step_knows_what_came_first()
{
	pg_assert_same('', pg_mfa_first_step(array('origin' => 'index.php', 'provider' => '')));
	pg_assert_same('', pg_mfa_first_step(array('origin' => 'index.php')), 'a record from before the update');
	pg_assert_same('Google', pg_mfa_first_step(array('origin' => 'index.php', 'provider' => 'Google')));
	pg_assert_same('remember_me', pg_mfa_first_step(array('origin' => 'remember_me')));
	pg_assert_same('', pg_mfa_first_step(null));
}

// A request without a session takes no user from the sign-in cookie: the
// condition of initialize_user() itself, asked with and without PG_NO_SESSION.
function test_sign_in_log_request_without_a_session_takes_no_user()
{
	if (!function_exists('PgSignInGate\\run')) {
		$auth = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php'));
		pg_assert_same(1, preg_match('/^    if \(\(REMEMBER_ME == true\)\n.*?\) \{$/ms', $auth, $match), 'the condition is found');

		eval('namespace PgSignInGate;
			const REMEMBER_ME = true;
			class state { public static $defined = array(); public static $cookie = ""; }
			function defined($name) { return in_array($name, state::$defined, true); }
			function pg_auth_anonymous_run() { return false; }
			function pg_auth_tokens_table_exists() { return true; }
			function pg_sign_in_cookie() { return state::$cookie; }
			function run() { ' . $match[0] . ' $_SESSION["sessionuserid"] = 5; } return $_SESSION["sessionuserid"] ?? 0; }');
	}

	$state = 'PgSignInGate\\state';
	$kept = isset($_SESSION) ? $_SESSION : array();

	$ask = function (array $defined, $cookie) use ($state) {
		$_SESSION = array();
		$state::$defined = $defined;
		$state::$cookie = $cookie;

		return call_user_func('PgSignInGate\\run');
	};

	$valid = str_repeat('a', 24) . ':' . str_repeat('b', 64);

	pg_assert_same(5, $ask(array(), $valid), 'a request with a session');

	foreach (array($valid, 'x', '') as $cookie) {
		pg_assert_same(0, $ask(array('PG_NO_SESSION'), $cookie), 'a request without one');
	}

	$_SESSION = $kept;
}

// The addresses that open a session only sometimes say so before init.php,
// behind a condition; the file server always opens one, so a private file
// asked for first still brings the browser back.
function test_sign_in_log_requests_with_a_session_keep_the_remembered_sign_in()
{
	foreach (array('page_view.php', 'queue.php', 'oauth.php', 'prototype.php') as $file) {
		$code = str_replace("
", "
", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
		pg_assert_same(0, preg_match("/^define\('PG_NO_SESSION'/m", $code), $file . ' defines it behind a condition');
		pg_assert_same(1, preg_match("/^[ \t]+define\('PG_NO_SESSION'/m", $code), $file);
	}

	$file = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_file.php');
	pg_assert_same(false, strpos($file, 'PG_NO_SESSION'));
	pg_assert_contains("\$returned ? 'remembered' : 'same_return'", $file);

	// Both parts of the prototype without a session empty the cookies first.
	$prototype = (string) file_get_contents(PG_FUNCTIONS_DIR . '/prototype.php');
	$before = substr($prototype, 0, (int) strpos($prototype, "include('init.php');"));
	pg_assert_same(substr_count($before, "define('PG_NO_SESSION', true);"), substr_count($before, '$_COOKIE = array();'));
}

// The speed figures leave staff out where the page is drawn, not by the user
// of the beacon, which has none.
function test_sign_in_log_speed_figures_ask_for_no_user()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_vitals.php');
	pg_assert_same(0, preg_match('/USER_LOGGED_IN|USER_ROLE|USER_ID|_SESSION/', $code));
	pg_assert_false(pg_vitals_beacon_wanted(array('rendered_html_page' => true, 'staff' => true)), 'staff get no beacon');
	pg_assert_true(pg_vitals_beacon_wanted(array('rendered_html_page' => true)));
}

// pg_auth_token_verify() with a clock and one row of its own.
function test_sign_in_log_one_return_of_several_tabs()
{
	if (!function_exists('PgSignInLog\\pg_auth_token_verify')) {
		$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/authentication.php'));
		$code = '';

		foreach (array('pg_auth_token_verify', 'pg_auth_token_row_is_web') as $name) {
			pg_assert_same(1, preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match), $name);
			$code .= $match[0] . "\n";
		}

		eval('namespace PgSignInLog;
			class mysqli {}
			class db { public static $con; public static $row; public static $changed = 0; public static $now = 0; public static $address = ""; }
			function time() { return db::$now; }
			function escape($text) { return $text; }
			function pg_auth_request_address() { return db::$address; }
			function pg_auth_token_revoke() {}
			function db_item() { return db::$row; }
			function mysqli_affected_rows() { return db::$changed; }
			function db($sql) {
				preg_match("/last_used_at < \'(\d+)\'\) AND \(created_at < \'(\d+)\'\)\) OR \(ip_address <> \'([^\']*)\'/", $sql, $m);
				$hit = ((db::$row["last_used_at"] < (int) $m[1]) && (db::$row["created_at"] < (int) $m[2])) || (db::$row["ip_address"] !== $m[3]);
				db::$changed = $hit ? 1 : 0;
				if ($hit) { db::$row["last_used_at"] = db::$now; db::$row["ip_address"] = db::$address; }
			}
			' . $code);
	}

	$class = 'PgSignInLog\\db';
	$connection = 'PgSignInLog\\mysqli';
	$class::$con = new $connection();
	$class::$row = array('validator_hash' => hash('sha256', str_repeat('b', 64)), 'user_id' => 5, 'expires_at' => 9000,
		'created_at' => 1000, 'last_used_at' => 0, 'ip_address' => '192.0.2.1');

	$ask = function ($now, $address, $validator = 'b') use ($class) {
		$class::$now = $now;
		$class::$address = $address;
		$user = call_user_func_array('PgSignInLog\\pg_auth_token_verify', array(str_repeat('a', 24) . ':' . str_repeat($validator, 64), &$returned));

		return array($user, $returned);
	};

	pg_assert_same(array(5, false), $ask(1001, '192.0.2.1'), 'right after the sign-in that made the token');
	pg_assert_same(array(5, true), $ask(2000, '192.0.2.1'), 'the browser comes back');
	pg_assert_same(array(5, false), $ask(2000, '192.0.2.1'), 'its second tab');
	pg_assert_same(array(5, false), $ask(2009, '192.0.2.1'), 'a slow third one');
	pg_assert_same(array(5, true), $ask(2010, '198.51.100.7'), 'the token from another address is always told');
	pg_assert_same(array(5, true), $ask(2100, '198.51.100.7'), 'the next return');
	pg_assert_same(array(false, false), $ask(3000, '192.0.2.1', 'c'), 'a token that does not match');
	pg_assert_same(array(false, false), $ask(9001, '192.0.2.1'), 'one that ran out');
}
