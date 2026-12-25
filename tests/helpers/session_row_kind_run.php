<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the product's own functions on auth_tokens over an in-memory SQLite
 * copy of the table and prints what each answered or left as JSON. The
 * functions are read from their files and declared in a namespace, where
 * stand-ins take the place of mysqli and of the db() family. A process of its
 * own, because the test runner has the real ones.
 * Usage: php session_row_kind_run.php <with|without>  (the kind column)
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgSessionRowKind;

if (PHP_SAPI !== 'cli') {
	exit;
}

$with_kind = (($argv[1] ?? '') === 'with');
$root = dirname(dirname(__DIR__)) . '/pinegrap';

class db { public static $con = true; }

class state
{
	public static $pdo;
	public static $with_kind;
	public static $errno = 0;
	public static $queries = 0;
	public static $devices = array();
}

// --- stand-ins ---------------------------------------------------------------

function mysqli_query($con, $sql)
{
	state::$queries++;
	state::$errno = 0;

	try {
		return state::$pdo->query($sql);
	} catch (\PDOException $e) {
		state::$errno = (strpos($e->getMessage(), 'no such column') !== false) ? 1054 : 1064;
		return false;
	}
}

function mysqli_errno($con) { return state::$errno; }
function mysqli_fetch_assoc($result) { $row = $result->fetch(\PDO::FETCH_ASSOC); return $row ? $row : null; }

// A query that names a column that is not there ends the request in the
// product; here it ends the run.
function db($sql) { return state::$pdo->query($sql); }
function db_item($sql) { return mysqli_fetch_assoc(db($sql)); }
function db_values($sql) { return db($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
function db_q($sql, $params = array()) { $q = state::$pdo->prepare($sql); $q->execute($params); return $q; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function pg_schema_has($table, $column = null) { return ($column !== 'kind') || state::$with_kind; }
function pg_auth_tokens_table_exists() { return true; }
function pg_auth_tokens_have_passkey() { return true; }
function pg_passkeys_table_exists() { return true; }
function pg_auth_push_bound() { return false; }
function pg_auth_request_address() { return '192.0.2.9'; }
function pg_login_as_broken() { return false; }
function pg_sign_in_cookie() { return $_COOKIE['software']['auth'] ?? ''; }
function pg_sign_in_cookie_selector() { return explode(':', pg_sign_in_cookie(), 2)[0]; }
function pg_sign_in_cookie_former_here() { return false; }
function api_devices_revoke_user($user_id) { state::$devices[] = (int) $user_id; }
function waf_is_ip($ip) { return true; }
function waf_ip_subject($ip) { return $ip; }
function waf_escape($value) { return escape($value); }
function waf_staff_address_window() { return 86400; }
function waf_user_id_is_staff($user_id) { return (int) $user_id === 1; }

// --- the product's functions -------------------------------------------------

$wanted = array(
	'includes/authentication.php' => array('pg_auth_token_row_is_web', 'pg_auth_token_verify', 'pg_auth_token_revoke', 'pg_session_token_binding_broken'),
	'includes/fn/auth.php' => array('pg_account_current_selector', 'pg_auth_token_count', 'pg_device_limit_pick_evictions', 'pg_device_limit_evictable', 'pg_auth_tokens_have_pin',
		'pg_auth_tokens_have_kind', 'pg_auth_token_web_sql', 'pg_auth_token_unpinned_sql', 'pg_auth_token_pinned', 'pg_auth_token_revoke_user', 'pg_auth_token_revoke_selectors'),
	'includes/fn/mfa.php' => array('pg_mfa_revoke_other_sessions'),
	'includes/fn/passkeys.php' => array('pg_passkeys_forget', 'pg_passkey_sessions_end'),
	'waf.php' => array('waf_address_has_staff_sign_in'),
);

foreach ($wanted as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/' . $file));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			// The API's device file is replaced by the stand-in above.
			eval('namespace PgSessionRowKind; ' . preg_replace('/^\s*require_once\(.*$/m', '', $match[0]));
		}
	}
}

// --- the table ---------------------------------------------------------------

state::$with_kind = $with_kind;

function fill($rows)
{
	state::$pdo = new \PDO('sqlite::memory:');
	state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
	state::$pdo->sqliteCreateFunction('GREATEST', 'max', 2);
	state::$pdo->exec('CREATE TABLE user (user_id INT, user_role INT)');
	state::$pdo->exec('INSERT INTO user VALUES (1, 0), (2, 3)');
	state::$pdo->exec('CREATE TABLE user_passkeys (id INT, user_id INT)');
	state::$pdo->exec('CREATE TABLE auth_tokens (selector TEXT, validator_hash TEXT, user_id INT, expires_at INT, created_at INT,
		last_used_at INT, ip_address TEXT, pinned INT, passkey_id INT' . (state::$with_kind ? ", kind TEXT NOT NULL DEFAULT 'web'" : '') . ')');

	foreach ($rows as $letter => $row) {
		$row += array('user' => 1, 'kind' => 'web', 'pinned' => 0, 'passkey' => 0, 'ip' => '192.0.2.1', 'age' => 100);

		if (!state::$with_kind && ($row['kind'] !== 'web')) {
			continue;
		}

		state::$pdo->exec("INSERT INTO auth_tokens VALUES ('" . selector($letter) . "', '" . hash('sha256', validator()) . "', " . $row['user'] . ", "
			. (time() + 9000) . ", " . (time() - $row['age']) . ", 0, '" . $row['ip'] . "', " . $row['pinned'] . ", " . $row['passkey']
			. (state::$with_kind ? ", '" . $row['kind'] . "'" : '') . ")");
	}

	$_COOKIE = array();
	$_SESSION = array();
}

function selector($letter) { return str_repeat($letter, 24); }
function validator() { return str_repeat('0', 64); }

// The first letters of the rows left.
function left()
{
	return implode('', array_map(function ($s) { return $s[0]; }, db_values('SELECT selector FROM auth_tokens ORDER BY selector')));
}

$out = array();
$web = array('kind' => 'web');
$customer = array('kind' => 'customer');

// Two browsers, a the older, and two customer tokens, the newer pinned.
$sample = array('a' => $web + array('age' => 900), 'b' => $web, 'c' => $customer, 'd' => $customer + array('pinned' => 1, 'age' => 5));

fill($sample);
$out['web_cookie'] = pg_auth_token_verify(selector('a') . ':' . validator());
$out['customer_cookie'] = pg_auth_token_verify(selector('c') . ':' . validator());
$out['customer_untouched'] = (int) db_value("SELECT COUNT(*) FROM auth_tokens WHERE selector = '" . selector('c') . "' AND last_used_at = 0");

foreach (array('web' => 'a', 'customer' => 'c') as $name => $letter) {
	$_SESSION = array('sessionuserid' => 1, 'software' => array('auth_selector' => selector($letter), 'auth_user_id' => 1));
	$out[$name . '_binding'] = pg_session_token_binding_broken();
}

fill($sample);
$out['devices'] = pg_auth_token_count(1);
$out['evicted'] = array_map(function ($s) { return $s[0]; }, pg_device_limit_evictable(1, 1));

pg_auth_token_revoke_user(1);
$out['password_change_leaves'] = left();

fill($sample + array('e' => $web + array('pinned' => 1), 'f' => $web + array('user' => 2)));
$out['pinned'] = array(pg_auth_token_pinned(selector('e')), pg_auth_token_pinned(selector('d')));
pg_auth_token_revoke_user(1, true);
$out['sign_out_everywhere_leaves'] = left();

fill($sample);
$_COOKIE['software']['auth'] = selector('b') . ':' . validator();
pg_mfa_revoke_other_sessions(1);
$out['mfa_change_leaves'] = left();

fill($sample);
$_COOKIE['software']['auth'] = selector('c') . ':' . validator();
pg_mfa_revoke_other_sessions(1);
$out['mfa_change_customer_cookie_leaves'] = left();

$passkeys = array('a' => $web + array('passkey' => 7), 'b' => $web + array('passkey' => 7, 'pinned' => 1), 'c' => $customer + array('passkey' => 7, 'pinned' => 1), 'd' => $web);
fill($passkeys);
pg_passkey_sessions_end(1, 7);
$out['passkey_removed_leaves'] = left();
fill($passkeys);
pg_passkeys_forget(1);
$out['passkeys_forgotten_leaves'] = left();

fill(array('a' => $web + array('ip' => '192.0.2.1'), 'c' => $customer + array('ip' => '192.0.2.2')));
state::$queries = 0;
$out['staff_browser_address'] = waf_address_has_staff_sign_in('192.0.2.1');
$out['staff_address_queries'] = state::$queries;
$out['staff_application_address'] = waf_address_has_staff_sign_in('192.0.2.2');

echo json_encode($out);
