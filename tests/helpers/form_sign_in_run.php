<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A browser's requests to the binding block of initialize_user() after a
 * form's own sign-in, for tests/form_account_test.php: the product's own
 * functions over an in-memory SQLite copy of auth_tokens, with stand-ins for
 * mysqli, the db() family and setcookie(). Prints as JSON what each request
 * left. A process of its own, because the test runner has the real functions.
 * Usage: php form_sign_in_run.php <steps as base64 JSON>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgFormSignIn;

if (PHP_SAPI !== 'cli') {
	exit;
}

ob_start();

$steps = json_decode(base64_decode($argv[1]), true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PATH', '/');

class db { public static $con = true; }
class_alias(db::class, 'db');

class state
{
	public static $pdo;
	public static $table = true;
	public static $limit = 0;
	public static $strict = false;
	public static $cookies = 0;
	public static $browser = array();
}

// --- stand-ins ---------------------------------------------------------------

function db($sql) { return state::$pdo->query($sql); }
function mysqli_query($con, $sql) { return db($sql); }
function mysqli_fetch_assoc($result) { $row = $result->fetch(\PDO::FETCH_ASSOC); return $row ? $row : null; }
function db_item($sql) { return mysqli_fetch_assoc(db($sql)); }
function db_value($sql) { $value = db($sql)->fetchColumn(); return ($value === false) ? null : $value; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function headers_sent() { return false; }
function session_status() { return PHP_SESSION_NONE; }
function session_unset() { $_SESSION = array(); }
function session_destroy() { return true; }
function pg_session_install_open() {}
function pg_session_end_clear_cache() {}
function pg_session_sign_in_stamp($user_id) {}
function pg_auth_push_bound() { return false; }
function pg_auth_request_address() { return '192.0.2.9'; }
function pg_auth_anonymous_run() { return false; }
function pg_auth_tokens_table_exists() { return state::$table; }
function pg_auth_token_web_sql($prefix = '') { return ''; }
function pg_device_limit() { return state::$limit; }
function pg_device_limit_strict() { return state::$strict; }
function pg_remember_me_lifetime() { return 31536000; }
function pg_login_as_broken() { return false; }
function log_activity($text, $user = '') {}
function pg_log_lang($text) { return ''; }

// The browser: an empty value or a past time takes a cookie away.
function setcookie($name, $value = '', $expires = 0, $path = '', $domain = '', $secure = false, $httponly = false)
{
	if (!preg_match('/^software\[(auth\w*)\]$/', $name, $match)) {
		return true;
	}

	if ($value === '') {
		unset(state::$browser[$match[1]]);
	} else {
		state::$cookies++;
		state::$browser[$match[1]] = $value;
	}

	return true;
}

// --- the product's functions -------------------------------------------------

function source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

foreach (array('session_install', 'sign_in_cookie') as $module) {
	$code = preg_replace(array('/^<\?php/', '/^require_once\(.*$/m'), '', source('includes/fn/' . $module . '.php'));
	// The stand-in opens the session instead.
	eval('namespace PgFormSignIn; ' . preg_replace('/^function pg_session_install_open\(.*?^\}$/ms', '', $code));
}

$wanted = array(
	'includes/authentication.php' => array('pg_auth_token_row_is_web', 'pg_auth_token_revoke', 'pg_session_bind_token', 'pg_session_unbind_token',
		'pg_session_token_binding_broken', 'pg_session_sign_in', 'pg_session_leave_account'),
	'includes/fn/request_scheme.php' => array('pg_forwarded_https', 'pg_forwarded_https_header', 'pg_forwarded_first_hop_https'),
	'includes/fn/auth.php' => array('pg_account_current_selector', 'pg_auth_token_create', 'pg_device_session_ttl', 'pg_login_set_device_cookie'),
	'includes/fn/form_account.php' => array('pg_form_account_mark', 'pg_form_account_opened_session'),
);

foreach ($wanted as $file => $names) {
	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', source($file), $match)) {
			eval('namespace PgFormSignIn; ' . $match[0]);
		}
	}
}

// The block every request passes through, from initialize_user().
$auth = source('includes/fn/auth.php');
$from = (int) strpos($auth, "    if (isset(\$_SESSION['sessionuserid']) && \$_SESSION['sessionuserid']\n        && !pg_auth_anonymous_run()");
$block = substr($auth, $from, (int) strpos($auth, "\n    \$user = null;\n", $from) - $from);
eval('namespace PgFormSignIn; function request() {' . $block . '}');

// The sign-in custom_form.php makes for the account it has just opened.
$form = source('custom_form.php');
$from = (int) strpos($form, 'pg_session_sign_in($user_id, $username, \'form\');');
$call = substr($form, $from, (int) strpos($form, 'require_once(', $from) - $from);
eval('namespace PgFormSignIn; function form_sign_in($user_id, $username) {' . $call . '}');

// --- the requests ------------------------------------------------------------

state::$pdo = new \PDO('sqlite::memory:');
state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
// As text: the product compares it with quoted numbers, which SQLite sorts
// after every integer.
state::$pdo->sqliteCreateFunction('GREATEST', function ($a, $b) { return (string) max((int) $a, (int) $b); }, 2);
state::$pdo->exec('CREATE TABLE auth_tokens (selector TEXT, validator_hash TEXT, user_id INT, expires_at INT, created_at INT,
	last_used_at INT, user_agent TEXT, ip_address TEXT)');

$_SERVER['REQUEST_URI'] = '/page';
$_SESSION = array();
$answers = array();

foreach ($steps as $step) {
	$_COOKIE = state::$browser ? array('software' => state::$browser) : array();
	state::$cookies = 0;

	switch ($step[0]) {
		case 'limit':
			state::$limit = $step[1];
			state::$strict = !empty($step[2]);
			break;
		case 'table':
			state::$table = $step[1];
			break;
		case 'form':
			form_sign_in(5, 'alice');
			break;
		case 'password':
			// The order of the sign-in screen: the row first.
			pg_login_set_device_cookie(5, !empty($step[1]));
			pg_session_sign_in(5, 'alice');
			break;
		case 'other_device':
			pg_auth_token_create(5, 9000);
			db("UPDATE auth_tokens SET created_at = created_at + 5 WHERE rowid = (SELECT MAX(rowid) FROM auth_tokens)");
			break;
		case 'request':
			request();
			break;
		case 'row':
			db('UPDATE auth_tokens SET ' . $step[1]);
			break;
		case 'end_row':
			pg_auth_token_revoke((string) ($_SESSION['software']['auth_selector'] ?? ''));
			break;
		case 'session_gone':
			$_SESSION = array();
			break;
	}

	$bound = (string) ($_SESSION['software']['auth_selector'] ?? '');
	$row = db_item("SELECT * FROM auth_tokens WHERE selector = '" . $bound . "'");
	$answers[] = array(
		'user'    => (int) ($_SESSION['sessionuserid'] ?? 0),
		'cookies' => state::$cookies,
		'browser' => count(state::$browser),
		'rows'    => (int) db_value('SELECT COUNT(*) FROM auth_tokens'),
		'bound'   => is_array($row) && ((int) $row['user_id'] === 5),
		'left'    => is_array($row) ? (int) $row['expires_at'] - time() : 0,
		'used'    => is_array($row) && ((int) $row['last_used_at'] > 0),
	);
}

$noise = ob_get_clean();
echo json_encode($answers) . $noise;
