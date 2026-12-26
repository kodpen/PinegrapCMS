<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_account_address_changed() of
 * includes/fn/account_address_changed.php over an in-memory SQLite copy of
 * the sign-in tokens and prints which sessions and devices are left and
 * which mails went, as JSON. The product's functions are read from their
 * files and declared in a namespace, where stand-ins take the place of the
 * database and of email(). A process of its own, because the test runner has
 * the real ones.
 * Usage: php account_address_changed_run.php <json: old, new, proven,
 *        session, cookie, device, mail, panel>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgAccountAddress;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';

class state
{
	public static $pdo;
	public static $input;
	public static $mails = array();
	public static $holder = '';
	public static $log = array();
	public static $requests = array();
}

state::$input = json_decode((string) $argv[1], true) + array('proven' => true, 'session' => 0, 'cookie' => '', 'device' => null, 'mail' => 'sent', 'panel' => false);

define('ORGANIZATION_NAME', 'Example Shop');
define('HOSTNAME_SETTING', 'shop.example.com');
define('EMAIL_ADDRESS', 'info@shop.example.com');

function db($sql) { return state::$pdo->query($sql); }
function db_values($sql) { return db($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { state::$log[] = $text; }
function pg_auth_push_bound() { return false; }
function pg_auth_token_web_sql() { return ''; }
function pg_auth_token_unpinned_sql() { return ' AND pinned = 0'; }
function pg_sign_in_cookie_selector() { return state::$input['cookie']; }
function pg_sign_in_cookie_former_here() { return false; }
function api_current_device() { return state::$input['device']; }
function api_devices_ready() { return true; }
function api_pairings_forget_user($user_id) {}
function pg_oauth_codes_forget_user($user_id) {}
function api_device_revoke($id) { db('DELETE FROM api_devices WHERE id = ' . (int) $id); }
function pg_auth_token_revoke($selector) { db("DELETE FROM auth_tokens WHERE selector = '" . escape($selector) . "'"); }
function pg_panel_entry_open($user_id) { return state::$input['panel']; }
function pg_staff_lang($build) { state::$holder = 'staff'; return $build(); }
function pg_outside_mail_lang($person, $build) { state::$holder = $person; return $build(); }

// The support requests' part has its own test (support_request_address_test.php).
function pg_support_request_address_lines($user_id, $old_address) { state::$requests[] = 'lines ' . $user_id . ' ' . $old_address; }
function pg_support_requests_follow_account($user_id) { state::$requests[] = 'follow ' . $user_id; }

function email($properties)
{
	if (state::$input['mail'] === 'throws') {
		throw new \RuntimeException('no mail server');
	}

	state::$mails[] = $properties;

	return state::$input['mail'] === 'sent';
}

$wanted = array(
	'includes/authentication.php' => array('pg_email_idn_ready', 'pg_email_domain_ascii', 'pg_email_one_spelling'),
	'includes/fn/email_address_moved.php' => array('pg_email_given'),
	'includes/fn/auth.php' => array('pg_account_current_selector', 'pg_auth_token_revoke_user'),
	'includes/fn/mfa.php' => array('pg_mfa_revoke_other_sessions'),
	'includes/api/devices.php' => array('api_devices_revoke_user'),
	'includes/fn/account_address_changed.php' => array('pg_account_address_changed', 'pg_account_address_end_sessions', 'pg_account_address_tell_old', 'pg_account_address_mail_text'),
);

foreach ($wanted as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/' . $file));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			$body = (string) preg_replace('/^\s*require_once\(.*$/m', '', $match[0]);
			$body = str_replace(array("function_exists('api_current_device')", 'catch (Throwable'), array('true', 'catch (\Throwable'), $body);
			eval('namespace PgAccountAddress; ' . $body);
		}
	}
}

// Account 1 (ana): browsers a, b, a pinned one c, devices 11 and 12. Account
// 2, staff: browser s, device 21.
state::$pdo = new \PDO('sqlite::memory:');
state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
db('CREATE TABLE user (user_id INT, user_contact INT)');
db('INSERT INTO user VALUES (1, 41), (2, 0)');
db('CREATE TABLE auth_tokens (selector TEXT, user_id INT, pinned INT)');
db('CREATE TABLE api_devices (id INT, user_id INT)');
db('INSERT INTO api_devices VALUES (11, 1), (12, 1), (21, 2)');

foreach (array('a' => array(1, 0), 'b' => array(1, 0), 'c' => array(1, 1), 'd' => array(2, 0)) as $letter => $row) {
	db("INSERT INTO auth_tokens VALUES ('" . str_repeat($letter, 24) . "', " . $row[0] . ', ' . $row[1] . ')');
}

state::$input['cookie'] = str_repeat(state::$input['cookie'], 24);
$_SESSION = state::$input['session'] ? array('sessionuserid' => state::$input['session']) : array();

$changed = pg_account_address_changed(1, state::$input['old'], state::$input['new'], state::$input['proven']);

echo json_encode(array(
	'changed'  => $changed,
	'sessions' => implode('', array_map(function ($s) { return $s[0]; }, db_values('SELECT selector FROM auth_tokens ORDER BY selector'))),
	'devices'  => array_map('intval', db_values('SELECT id FROM api_devices ORDER BY id')),
	'mails'    => state::$mails,
	'language' => state::$holder,
	'log'      => state::$log,
	'requests' => state::$requests,
));
