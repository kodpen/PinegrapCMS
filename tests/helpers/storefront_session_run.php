<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/api/storefront_session.php over an in-memory SQLite copy of
 * auth_tokens and prints what it answered or left as JSON. A process of its
 * own, because the stand-ins take names the test runner has.
 * Usage: php storefront_session_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_API_ENTRY', true);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

// "php storefront_session_run.php shipped": a key that is not the site's own.
$own = !isset($argv[1]) || ($argv[1] !== 'shipped');
define('ENCRYPTION_KEY', 'test-key');

if (!$own) {
	define('PG_ENCRYPTION_KEY_SHIPPED', hash('sha256', 'test-key'));
}

class Refused extends Exception {}

class S
{
	public static $pdo;
	public static $header = '';
	public static $app = array('id' => 7, 'name' => 'Shop app', 'owner' => array('id' => 1));
	public static $refusal = '';
	public static $before_update = null;
}

function api_row($sql) { $row = S::$pdo->query($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function api_rows($sql) { return S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function api_exec($sql)
{
	// Another request's exchange lands between this one's read and write.
	if ((S::$before_update !== null) && (strpos($sql, 'validator_hash') !== false)) {
		$other = S::$before_update;
		S::$before_update = null;
		$other();
	}

	return S::$pdo->exec($sql);
}
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity($text, $who = '') {}
function api_client_ip() { return '192.0.2.9'; }
function api_header($name) { return ($name === 'Pinegrap-Customer-Token') ? S::$header : ''; }
function api_current_app() { return S::$app; }
function api_fail($status, $code, $message) { throw new Refused($code); }
function pg_user_enabled_sql($alias = '') { return ' AND ' . $alias . '.user_disabled_at = 0'; }
function pg_auth_remembered_signin_refusal($user_id) { return S::$refusal; }
function pg_auth_token_revoke($selector) { S::$pdo->exec("DELETE FROM auth_tokens WHERE selector = '" . escape($selector) . "'"); }
function pg_auth_tokens_table_exists() { return true; }
function pg_auth_tokens_have_kind() { return true; }
function api_time($unix) { return gmdate('Y-m-d\TH:i:s\Z', $unix); }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');
require_once(dirname(dirname(__DIR__)) . '/pinegrap/includes/api/storefront_session.php');
require_once(dirname(dirname(__DIR__)) . '/pinegrap/includes/api/resources/storefront_customer.php');

function fresh()
{
	S::$pdo = new PDO('sqlite::memory:');
	S::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	S::$pdo->sqliteCreateFunction('GREATEST', 'max', 2);
	S::$pdo->exec('CREATE TABLE user (user_id INT, user_username TEXT, user_contact INT, user_disabled_at INT)');
	S::$pdo->exec("INSERT INTO user VALUES (1, 'staff', 11, 0), (2, 'member', 12, 0)");
	S::$pdo->exec("CREATE TABLE auth_tokens (selector TEXT PRIMARY KEY, validator_hash TEXT, user_id INT, expires_at INT, created_at INT,
		last_used_at INT, user_agent TEXT, ip_address TEXT, pinned INT DEFAULT 0, passkey_id INT DEFAULT 0, kind TEXT NOT NULL DEFAULT 'web')");
	S::$header = '';
	S::$app['id'] = 7;
	S::$refusal = '';
}

// The shopper a token gives, or the code it is refused with.
function shopper($token)
{
	S::$header = $token;

	try {
		return api_storefront_customer();
	} catch (Refused $e) {
		return $e->getMessage();
	}
}

function set($sql) { S::$pdo->exec('UPDATE auth_tokens SET ' . $sql); }
function rows() { return (int) S::$pdo->query('SELECT COUNT(*) FROM auth_tokens')->fetchColumn(); }

$out = array();

// Without a key of the site's own, nothing is opened, renewed or accepted.
if (!$own) {
	fresh();

	try {
		api_storefront_require_ready();
		$out['ready'] = 'yes';
	} catch (Refused $e) {
		$out['ready'] = $e->getMessage();
	}

	// A pair as it was given before.
	$now = time();
	$selector = str_repeat('a', 24);
	$first = api_storefront_refresh_first($selector, 2, $now, 7, ENCRYPTION_KEY);
	S::$pdo->exec("INSERT INTO auth_tokens (selector, validator_hash, user_id, expires_at, created_at, last_used_at, kind)
		VALUES ('" . $selector . "', '" . api_storefront_refresh_hash($first, 7, ENCRYPTION_KEY) . "', 2, " . ($now + 999999) . ", $now, $now, 'customer')");
	$out['token'] = shopper(api_storefront_access_token($selector, 7, $now + 600, ENCRYPTION_KEY));
	$out['refresh'] = api_storefront_session_exchange($selector . ':' . $first, S::$app)['error'];
	$out['restore'] = api_storefront_session_restore(array('session_id' => $selector));

	print json_encode($out);
	exit;
}

// A session whose secret begins with 0, as the columns that hold 0 do: the
// check below compares whole secrets, not how they begin. Opened again too
// when the second turned meanwhile: the lifetimes are counted from $opened.
do {
	fresh();
	$opened = time();
	$one = api_storefront_session_open(S::$app, 2);
} while ((substr($one['refresh_token'], 25, 1) !== '0') || (time() !== $opened));

$row = api_row('SELECT * FROM auth_tokens');
$out['row'] = array('kind' => $row['kind'], 'user_id' => (int) $row['user_id'], 'user_agent' => $row['user_agent']);
$secret = substr($one['refresh_token'], 25);
$out['clear_in_row'] = array_keys(array_filter($row, function ($value) use ($one, $secret) {
	return (strpos((string) $value, $one['access_token']) !== false) || (strpos((string) $value, $secret) !== false) || ((string) $value === hash('sha256', $secret));
}));
$out['lifetimes'] = array($one['access_expires'] - $opened, $one['refresh_expires'] - $opened);
$out['shopper'] = shopper($one['access_token']);
S::$header = '';
$out['guest'] = api_storefront_shopper();
$out['none'] = shopper('');
$out['expired'] = shopper(api_storefront_access_token($one['selector'], 7, time() - 1, ENCRYPTION_KEY));
S::$app['id'] = 8;
$out['other_application'] = shopper($one['access_token']);
S::$app['id'] = 7;
S::$pdo->exec('UPDATE user SET user_disabled_at = 5');
$out['disabled'] = shopper($one['access_token']);
S::$pdo->exec('UPDATE user SET user_disabled_at = 0');
set("kind = 'web'");
$out['web_row'] = shopper($one['access_token']);
set("kind = 'customer'");
S::$pdo->exec('DELETE FROM auth_tokens');
$out['revoked'] = shopper($one['access_token']);

// --- refresh -----------------------------------------------------------------

fresh();
$one = api_storefront_session_open(S::$app, 2);
$two = api_storefront_session_exchange($one['refresh_token'], S::$app);
$again = api_storefront_session_exchange($one['refresh_token'], S::$app);
$out['refresh_changes'] = ($two['refresh_token'] !== $one['refresh_token']) && is_array(shopper($two['access_token']));
$out['refresh_twice_error'] = $again['error'];
$out['refresh_twice_same'] = ($again['refresh_token'] === $two['refresh_token']);

set('expires_at = expires_at - 61');
$out['refresh_late_error'] = api_storefront_session_exchange($one['refresh_token'], S::$app)['error'];
$out['refresh_late_rows'] = rows();

fresh();
$one = api_storefront_session_open(S::$app, 2);
$won = null;
S::$before_update = function () use ($one, &$won) { $won = api_storefront_session_exchange($one['refresh_token'], S::$app); };
$lost = api_storefront_session_exchange($one['refresh_token'], S::$app);
$out['refresh_race_error'] = $lost['error'];
$out['refresh_race_same'] = is_array($won) && ($won['refresh_token'] === $lost['refresh_token']);

fresh();
$one = api_storefront_session_open(S::$app, 2);
S::$refusal = 'factor';
$out['refresh_factor_error'] = api_storefront_session_exchange($one['refresh_token'], S::$app)['error'];
S::$refusal = 'disabled';
$out['refresh_disabled_error'] = api_storefront_session_exchange($one['refresh_token'], S::$app)['error'];
S::$refusal = '';
set('expires_at = ' . (time() - 1));
$out['refresh_expired_error'] = api_storefront_session_exchange($one['refresh_token'], S::$app)['error'];

// --- ten rows a person -------------------------------------------------------

fresh();
S::$pdo->exec("INSERT INTO auth_tokens (selector, validator_hash, user_id, expires_at, created_at, last_used_at, kind) VALUES ('web', '', 2, 9, 1, 1, 'web'), ('other', '', 1, 9, 1, 1, 'customer')");

for ($i = 0; $i < 10; $i++) {
	S::$pdo->exec("INSERT INTO auth_tokens (selector, validator_hash, user_id, expires_at, created_at, last_used_at, kind)
		VALUES ('s" . $i . "', '', 2, 9, " . (100 + $i) . ", " . (($i === 0) ? 5000 : 0) . ", 'customer')");
}

api_storefront_session_open(S::$app, 2);
$count = function ($where) { return (int) S::$pdo->query('SELECT COUNT(*) FROM auth_tokens WHERE ' . $where)->fetchColumn(); };
$out['kept'] = $count("user_id = 2 AND kind = 'customer'");
$out['least_used_kept'] = $count("selector = 's1'") === 1;
$out['oldest_but_used_kept'] = $count("selector = 's0'") === 1;
$out['web_kept'] = $count("selector = 'web'");
$out['other_person_kept'] = $count("selector = 'other'");

// --- the retry's answer ------------------------------------------------------

fresh();
$one = api_storefront_session_open(S::$app, 2);
$stored = array('customer_token' => null, 'refresh_token' => null, 'session_id' => $one['selector']);
$tokens = function ($answer) { return array($answer['customer_token'], $answer['refresh_token']); };
$back = api_storefront_session_restore($stored);
$out['restored_refresh'] = ($back['refresh_token'] === $one['refresh_token']);
$out['restored_access'] = is_array(shopper($back['customer_token']));
S::$app['id'] = 8;
$out['restored_other_application'] = $tokens(api_storefront_session_restore($stored));
S::$app['id'] = 7;
api_storefront_session_exchange($one['refresh_token'], S::$app);
$out['restored_after_refresh'] = $tokens(api_storefront_session_restore($stored));
S::$pdo->exec('DELETE FROM auth_tokens');
$out['restored_after_sign_out'] = $tokens(api_storefront_session_restore($stored));

echo json_encode($out);
