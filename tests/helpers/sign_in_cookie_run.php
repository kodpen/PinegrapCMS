<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One request of tests/sign_in_cookie_test.php at an install in the given
 * folder with the given auth_tokens rows. Runs the product's own functions,
 * read from their files into a namespace where stand-ins take the place of
 * mysqli, of the db() family and of setcookie(), and prints as JSON what each
 * step answered, the cookies sent and the rows left. A process of its own, as
 * PATH lasts for a whole request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgSignInCookie;

if (PHP_SAPI !== 'cli') {
	exit;
}

ob_start();

$ask = json_decode(base64_decode($argv[1]), true);
$root = dirname(dirname(__DIR__)) . '/pinegrap';

define('PG_FUNCTIONS_DIR', $root);
define('PATH', $ask['folder']);

class db { public static $con = true; }
class_alias(db::class, 'db');

class state
{
	public static $rows = array();
	public static $table = true;
	public static $sent = array();
	public static $queries = 0;
}

// --- stand-ins ---------------------------------------------------------------

function db($sql)
{
	state::$queries++;

	if (!state::$table) {
		return false;
	}

	if (preg_match("/^DELETE FROM auth_tokens WHERE (selector|user_id) = '([^']*)'/", $sql, $match)) {
		state::$rows = array_values(array_filter(state::$rows, function ($row) use ($match) {
			return (string) $row[$match[1]] !== $match[2];
		}));
		return true;
	}

	if (preg_match("/^SELECT \* FROM auth_tokens WHERE selector = '([^']*)'/", $sql, $match)) {
		return new \ArrayIterator(array_values(array_filter(state::$rows, function ($row) use ($match) {
			return $row['selector'] === $match[1];
		})));
	}

	return true;
}

function mysqli_query($con, $sql) { return db($sql); }
function mysqli_fetch_assoc($result) { return ($result instanceof \ArrayIterator) ? $result->current() : null; }
function db_item($sql) { return mysqli_fetch_assoc(db($sql)); }
function escape($value) { return addslashes((string) $value); }
function headers_sent() { return false; }
function session_unset() { $_SESSION = array(); }
function session_destroy() { return true; }
function pg_auth_push_bound() { return false; }
function pg_auth_request_address() { return '192.0.2.9'; }
function pg_auth_tokens_table_exists() { return state::$table; }
function pg_login_as_broken() { return false; }
function pg_session_end_clear_cache() {}
function api_devices_revoke_user($user_id) {}
function log_activity($text, $user = '') {}
function pg_log_lang($text) { return ''; }

function setcookie($name, $value = '', $expires = 0, $path = '', $domain = '', $secure = false, $httponly = false)
{
	if (strpos($name, 'software[auth') === 0) {
		state::$sent[] = array('name' => $name, 'value' => $value, 'expires' => $expires, 'path' => $path, 'secure' => $secure, 'httponly' => $httponly);
	}

	return true;
}

// --- the product's functions -------------------------------------------------

function source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

foreach (array('session_install', 'sign_in_cookie') as $module) {
	eval('namespace PgSignInCookie; ' . preg_replace(array('/^<\?php/', '/^require_once\(.*$/m'), '', source('includes/fn/' . $module . '.php')));
}

$wanted = array(
	'includes/authentication.php' => array('pg_auth_token_row_is_web', 'pg_auth_token_verify', 'pg_auth_token_revoke', 'pg_session_token_binding_broken'),
	'includes/fn/request_scheme.php' => array('pg_forwarded_https', 'pg_forwarded_https_header', 'pg_forwarded_first_hop_https'),
	'includes/fn/auth.php' => array('pg_auth_token_revoke_user', 'pg_logout_token_plan'),
	'includes/fn/forms.php' => array('logout'),
);

foreach ($wanted as $file => $names) {
	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', source($file), $match)) {
			eval('namespace PgSignInCookie; ' . preg_replace('/^\s*require_once\(.*$/m', '', $match[0]));
		}
	}
}

// --- the request -------------------------------------------------------------

state::$rows = $ask['rows'];
state::$table = $ask['table'];
$_SERVER['REQUEST_URI'] = $ask['uri'];
$_SERVER['SERVER_PORT'] = '80';
$_SESSION = $ask['session'];
$_COOKIE = $ask['cookies'] ? array('software' => $ask['cookies']) : array();

if ($ask['https']) {
	$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
}

$answers = array();

foreach ($ask['steps'] as $step) {
	$argument = $step[1] ?? null;

	switch ($step[0]) {
		case 'read':
			$answers[] = pg_sign_in_cookie();
			break;
		case 'set':
			state::$rows[] = $argument['row'];
			pg_sign_in_cookie_set($argument['value'], $argument['expires']);
			break;
		case 'clear':
			pg_sign_in_cookie_clear();
			break;
		case 'revoke':
			pg_auth_token_revoke($argument);
			break;
		case 'revoke_user':
			pg_auth_token_revoke_user($argument);
			break;
		case 'binding':
			$answers[] = pg_session_token_binding_broken();
			break;
		case 'logout':
			logout();
			break;
	}
}

$noise = ob_get_clean();
echo json_encode(array('answers' => $answers, 'sent' => state::$sent, 'rows' => state::$rows, 'queries' => state::$queries,
	'cookies' => $_COOKIE['software'] ?? array())) . $noise;
