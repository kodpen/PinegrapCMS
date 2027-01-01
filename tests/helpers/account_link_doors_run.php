<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the links that give a form's record to an account and that change an
 * account's address (includes/fn/form_record_account.php,
 * account_address_link.php) over a small database, with stand-ins for the
 * mail, the counters and what follows a change, and prints what happened as
 * JSON. A process of its own, because the test runner has the real functions.
 * Usage: php account_link_doors_run.php <json: door (record, address), and what
 *        the door's part below reads>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

foreach (array('PG_FUNCTIONS_DIR' => dirname(dirname(__DIR__)) . '/pinegrap', 'PG_TEST_RUNNER' => true, 'ORGANIZATION_NAME' => 'My Shop', 'EMAIL_ADDRESS' => 'shop@example.com', 'PATH' => '/',
	'SOFTWARE_DIRECTORY' => 'pinegrap', 'URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'shop.example', 'FORGOT_PASSWORD_LINK' => true) as $name => $value) {
	define($name, $value);
}

class db { public static $con = null; }

class S
{
	public static $in;
	public static $pdo;
	public static $changed = 0;
	public static $done = array();
	public static $bodies = array();
	public static $later = array();
	public static $held = array();
	public static $now = 1000;
}

S::$in = json_decode((string) $argv[1], true) + array('hidden' => true, 'staff' => false, 'session' => 0);
$_SESSION = array('sessionuserid' => S::$in['session'], 'sessionusername' => 'ana@example.org');

require_once __DIR__ . '/source_reader.php';
require_once __DIR__ . '/sqlite.php';
S::$pdo = pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return S::$now; }));

function test_time() { return S::$now; }
function test_changed() { return S::$changed; }
function test_later($function, ...$arguments) { S::$later[] = array($function, $arguments); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', ((array) $text['vars'])[0], $text['string']) : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function escape($text) { return e($text); }
function pg_config_text($name) { return S::$in['hidden'] ? '1' : ''; }
function pg_schema_has($table, $column = null) { return true; }
function pg_user_has_panel_access() { return S::$in['staff']; }
function pg_user_enabled_sql($alias = '') { return ' AND user_disabled_at = 0'; }
function pg_email_address_sql($column, $email) { return 'LOWER(' . $column . ") = '" . e(strtolower(trim((string) $email))) . "'"; }
function pg_email_address_matches($a, $b) { return ($a !== '') && (strtolower($a) === strtolower($b)); }
function pg_email_spellings($emails) { return array_map('strtolower', $emails); }
function pg_tr_active() { return false; }
function pg_tr_script_url($url, $language = null) { return $url; }
function pg_site_lang($build, $own = false) { return $build(); }
function pg_log_lang($text) { return lang($text); }
function log_activity($text, $user = '') { S::$done[] = 'log'; }
function get_page_type_url($type) { return false; }
function pg_sign_in_screen_url($type, $script) { return false; }
function waf_rate_hold_state($subject, $scope, $seconds) { return array('hits' => isset(S::$held[$subject]) ? 1 : 0); }
function waf_rate_hold($subject, $scope) { S::$held[$subject] = true; }
function waf_rate_record($subject, $scope, $seconds) { S::$held[$subject . $scope] = (S::$held[$subject . $scope] ?? 0) + 1; return S::$held[$subject . $scope]; }
function email($mail) { S::$done[] = 'mail ' . $mail['to'] . ' ' . $mail['subject']; S::$bodies[] = $mail['body']; return true; }
function db_q($sql, $values = array())
{
	$done = S::$pdo->prepare(str_replace(array('INSERT IGNORE', 'UPDATE IGNORE'), array('INSERT OR IGNORE', 'UPDATE OR IGNORE'), $sql));
	$ok = $done->execute($values);
	S::$changed = $done->rowCount();

	return $ok;
}
function db_values($sql) { return S::$pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return (strpos($sql, '_LOCK(') !== false) ? 1 : (db_values($sql)[0] ?? null); }
function db_items($sql) { return S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function pg_record_likes_forget_own($record_id) { return true; }
function pg_record_give_claimed($form_id, $claim) { return $claim(); }
function pg_record_sender_follow($form_id, $page_id) { S::$done[] = 'follows ' . $form_id . ' page ' . $page_id; return true; }
function pg_email_account_proven($user_id) { return (int) db_value('SELECT user_email_verified_at FROM user WHERE user_id = ' . (int) $user_id) > 0; }
function pg_user_reset_link_clear_sql($email) { return 'token = NULL, user_email_verified_at = 0,'; }
function pg_audit_fetch($table, $id) { return array(); }
function pg_audit_site_record($action, $table, $id, $before) { S::$done[] = 'audit ' . $table . ' ' . $id; }
function pg_contacts_going_along($rows, $contact_id) { return array_map('intval', array_column($rows, 'id')); }
function pg_email_move_bookings($user_id, $old, $new) {}
function pg_email_move_waiting_mail($old, $new) {}
function pg_email_keep_opt_out($contact_id, $email, $site) {}
function pg_confirm_address_session_user() { return (int) S::$in['session']; }
function pg_account_address_changed($user_id, $old, $new, $was_proven) { S::$done[] = 'changed ' . $old . ' > ' . $new . ($was_proven ? ' proven' : ''); return true; }
function pg_user_email_verified_stamp($user_id) { S::$pdo->exec('UPDATE user SET user_email_verified_at = 5 WHERE user_id = ' . (int) $user_id); }

foreach (array('account_existence', 'link_request', 'email_confirmation', 'account_opening', 'order_made_forms', 'form_record_account', 'account_address_link') as $file) {
	eval('?>' . str_replace(
		array('mysqli_affected_rows(db::$con)', 'register_shutdown_function(', 'pg_link_request_answer_out();', 'time()'),
		array('test_changed()', 'test_later(', '', 'test_time()'),
		(string) preg_replace('/^\s*require_once\b.*$/m', '', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php'))));
}

S::$pdo->exec('CREATE TABLE email_confirmations (id INTEGER PRIMARY KEY, kind TEXT, user_id INT, email TEXT, data TEXT, token_hash TEXT, refuse_hash TEXT, created_at INT, expires_at INT, UNIQUE (kind, email, user_id))');
S::$pdo->exec('CREATE TABLE membership_activations (id INTEGER PRIMARY KEY, user_id INT, expires_at INT)');
S::$pdo->exec('CREATE TABLE forms (id INTEGER PRIMARY KEY, page_id INT, user_id INT, made_by_order_item_id INT DEFAULT 0)');
S::$pdo->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT)');
S::$pdo->exec("CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_email TEXT, user_username TEXT, user_contact INT DEFAULT 0, user_disabled_at INT DEFAULT 0, user_email_verified_at INT DEFAULT 0, token TEXT)");
S::$pdo->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, first_name TEXT, email_address TEXT, user INT, timestamp INT)');

$row = function ($sql) { return array_map('strval', db_values($sql)); };

// steps: keep [user, letter, records], open [user, letter], pass [seconds];
// a letter stands for a link's token.
if (S::$in['door'] === 'record') {
	S::$pdo->exec('INSERT INTO forms (id, page_id, user_id, made_by_order_item_id) VALUES (1, 3, 0, 0), (2, 3, 0, 0), (3, 3, 7, 0), (4, 3, 0, 21), (5, 3, 6, 21), (6, 3, 0, 22)');
	S::$pdo->exec('INSERT INTO order_items (id, order_id) VALUES (21, 50), (22, 51)');
	$out = array();

	foreach (S::$in['steps'] as $step) {
		if ($step[0] === 'keep') {
			$out[] = pg_form_record_link_keep($step[1], 'u' . $step[1] . '@example.org', 'https://shop.example/set-password?k=' . str_repeat($step[2], 64), $step[3]);
		} elseif ($step[0] === 'open') {
			$out[] = pg_form_record_link_open($step[1], str_repeat($step[2], 64));
		} else {
			S::$now += $step[1];
		}
	}

	echo json_encode(array('out' => $out, 'owners' => $row('SELECT user_id FROM forms ORDER BY id'), 'done' => S::$done, 'left' => count(db_items('SELECT id FROM email_confirmations')),
		'order' => array_keys(pg_order_made_forms_unnamed(50))));
	exit;
}

// typed: the addresses asked for, one after another; press: confirm, refuse
// or '' at the newest request's page; taken: another account has it by then.
S::$pdo->exec("INSERT INTO user (user_id, user_email, user_username, user_contact, user_email_verified_at) VALUES (1, 'ana@example.org', 'ana@example.org', 41, " . (int) (S::$in['proven'] ?? 1) . "), (2, 'known@example.org', 'bob', 0, 1)");
S::$pdo->exec("INSERT INTO contacts (id, first_name, email_address) VALUES (41, 'Ana', 'ana@example.org'), (42, 'Ana', 'ana@example.org'), (43, 'Bob', 'known@example.org')");
$waits = $told = array();
$stored = S::$in['stored'] ?? 'ana@example.org';
S::$pdo->exec("UPDATE user SET user_email = '" . $stored . "' WHERE user_id = 1");

foreach (S::$in['typed'] as $typed) {
	$waits[] = pg_account_address_waits($stored, $typed);

	if (end($waits)) {
		$told[] = pg_account_address_ask(1, $stored, $typed);
	}
}

$before = S::$done;

foreach (S::$later as $work) {
	call_user_func_array($work[0], $work[1]);
}

$pressed = array();
preg_match_all('/\?t=([0-9a-f]{64})/', implode("\n", S::$bodies), $tokens);

if (!empty(S::$in['taken'])) {
	S::$pdo->exec("INSERT INTO user (user_id, user_email, user_username) VALUES (3, '" . S::$in['taken'] . "', 'third')");
}

foreach (S::$in['press'] ?? array() as $press) {
	$token = array_slice($tokens[1], ($press === 'confirm') ? -2 : -1)[0];
	$request = pg_email_confirmation_by_token('address', $token);
	$state = pg_link_request_state($request, $token, S::$now);
	$pressed[] = $state . ' ' . ((($press === 'confirm') && ($state === 'confirm')) ? (int) pg_account_address_confirm($request, $token) : '');

	if ($press === 'refuse') {
		pg_link_request_claim('email_confirmations', $request['id'], $token);
	}
}

echo json_encode(array('waits' => $waits, 'told' => $told, 'before' => $before, 'done' => S::$done, 'bodies' => S::$bodies, 'links' => count($tokens[1]), 'pressed' => $pressed,
	'account' => db_item('SELECT user_email, user_username, user_email_verified_at > 0 AS proven FROM user WHERE user_id = 1'),
	'contacts' => $row('SELECT email_address FROM contacts ORDER BY id'), 'session' => $_SESSION['sessionusername']));
