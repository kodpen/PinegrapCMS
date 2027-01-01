<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the giving of a form's record to an account
 * (includes/fn/record_sender_give.php) over a small database, with stand-ins
 * for the log, the audit trail and the paid form's gift, and prints what
 * happened as JSON. A process of its own, because the test runner has the
 * real functions.
 * Usage: php record_sender_give_run.php <json: steps, a list of [record,
 *        account, giver's role]; between (SQL another request runs once the
 *        checks of the last step are done), waits, had, fails (a piece of a
 *        statement that fails)>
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

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_TEST_RUNNER', true);

class db { public static $con = null; }

class S
{
	public static $in;
	public static $pdo;
	public static $changed = 0;
	public static $done = array();
}

S::$in = json_decode((string) $argv[1], true) + array('between' => '', 'waits' => false, 'had' => false, 'fails' => '');

require_once __DIR__ . '/source_reader.php';
require_once __DIR__ . '/function_text.php';
require_once __DIR__ . '/sqlite.php';
S::$pdo = pg_test_sqlite();

function test_changed() { return S::$changed; }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}', '{var:3}'), (array) $text['vars'] + array('', '', ''), $text['string']) : $text; }
function pg_person_name($first, $last) { return trim($first . ' ' . $last); }
function pg_schema_has($table, $column = null) { return true; }
function pg_audit_ready() { return true; }
function pg_user_enabled_sql($alias = '') { return ' AND ' . $alias . '.user_disabled_at = 0'; }
function pg_email_address_matches($a, $b) { return strtolower(trim($a)) === strtolower(trim($b)); }
function pg_proven_email_address($user_id, $email) { return ((int) $user_id === 8) ? '' : $email; }
function pg_form_account_fee_waits($form_id) { return S::$in['waits'] ? 'ana@example.org' : ''; }
function pg_form_account_fee_gift($form_id) { return array('kept' => true, 'had' => S::$in['had'], 'user_id' => 9, 'not_given' => array()); }
function pg_form_gives_keep($form_id, $code, $wait) { S::$done[] = 'gift emptied ' . $form_id; }
function pg_record_likes_forget_own($record_id) { return true; }
function pg_record_rich_text_given($form_id) { return true; }
function pg_record_sender_follow($form_id, $page_id) { S::$done[] = 'follows ' . $form_id . ' page ' . $page_id; return true; }
function pg_audit($action, $type, $id, $before, $after, $label) { S::$done[] = 'audit ' . $action . ' ' . $id . ' ' . $before['user_id'] . '>' . $after['user_id'] . ' ' . $label; return true; }
function log_activity($text, $user) { S::$done[] = 'log ' . $user . ': ' . $text; }
function db_q($sql, $values = array())
{
	if ($sql === 'START TRANSACTION') {
		// What another request writes between the checks and the claim.
		if (S::$in['between'] !== '') {
			S::$pdo->exec(S::$in['between']);
			S::$in['between'] = '';
		}

		$sql = 'BEGIN';
	}

	if ((S::$in['fails'] !== '') && (strpos($sql, S::$in['fails']) === 0)) {
		return false;
	}

	$done = S::$pdo->prepare($sql);
	$ok = $done->execute($values);
	S::$changed = $done->rowCount();

	return $ok;
}
function db_items($sql) { return S::$pdo->query(str_replace(' FOR UPDATE', '', $sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return is_array($row) ? reset($row) : null; }

foreach (array('pg_can_open_user' => 'auth', 'pg_user_picker_text' => 'user_picker', 'pg_support_request_account_addresses' => 'support_requests', 'pg_support_request_address_proven' => 'support_requests') as $name => $file) {
	eval(pg_test_function_text('includes/fn/' . $file . '.php', $name));
}

eval('?>' . str_replace('mysqli_affected_rows(db::$con)', 'test_changed()',
	(string) preg_replace('/^\s*require_once\b.*$/m', '', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/record_sender_give.php'))));

foreach (array(
	'CREATE TABLE forms (id INTEGER PRIMARY KEY, page_id INT, user_id INT, contact_id INT, reference_code TEXT)',
	'CREATE TABLE custom_form_pages (page_id INT, form_name TEXT)',
	'CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_username TEXT, user_email TEXT, user_role INT, user_contact INT, user_disabled_at INT DEFAULT 0)',
	'CREATE TABLE contacts (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, email_address TEXT, business_country TEXT)',
	'CREATE TABLE ws_mail_conversations (id INTEGER PRIMARY KEY, source TEXT, source_id INT, customer_email TEXT, user_id INT, contact_id INT)',
	"INSERT INTO custom_form_pages VALUES (3, 'Workshop')",
	// 1 a guest's; 2 names another person; 3 has an account; 4 its account is
	// deleted; 5 a guest order's, under a contact of its own; 6 names the contact
	// of another account.
	"INSERT INTO forms VALUES (1, 3, 0, 0, 'AA11'), (2, 3, 0, 44, 'BB22'), (3, 3, 7, 70, 'CC33'), (4, 3, 99, 0, 'DD44'), (5, 3, 0, 91, 'EE55'), (6, 3, 0, 70, 'FF66')",
	"INSERT INTO user VALUES (1, 'boss', 'boss@example.org', 0, 0, 0), (2, 'mia', 'mia@example.org', 2, 0, 0), (7, 'jonas', 'jonas@example.org', 3, 70, 0),
		(8, 'nora', 'nora@example.org', 3, 80, 0), (9, 'ana', 'ana@example.org', 3, 90, 0), (10, 'gone', 'gone@example.org', 3, 0, 1700000000)",
	"INSERT INTO contacts VALUES (90, 'Ana', 'Lima', 'ana@example.org', ''), (91, 'Ana', 'Lima', 'ANA@example.org', ''), (44, 'Tom', 'Reed', 'tom@example.org', ''), (70, 'Jonas', '', 'ana@example.org', '')",
	"INSERT INTO ws_mail_conversations VALUES (21, 'form', 1, 'Ana@example.org', 0, 0), (22, 'form', 1, 'other@example.org', 0, 0), (23, 'form', 1, 'nora@example.org', 0, 0), (24, 'form', 2, 'ana@example.org', 0, 0)",
) as $sql) {
	S::$pdo->exec($sql);
}

$out = array();

foreach (S::$in['steps'] as $step) {
	$given = pg_record_give($step[0], $step[1], array('id' => 1, 'role' => $step[2]), 'clerk');
	$out[] = $given['state'] . (($given['name'] !== '') ? ' ' . $given['name'] : '');
}

$column = function ($sql) {
	return array_map(function ($row) { return implode('/', $row); }, db_items($sql));
};

echo json_encode(array('out' => $out, 'forms' => $column('SELECT user_id, contact_id FROM forms ORDER BY id'),
	'requests' => $column('SELECT user_id, contact_id FROM ws_mail_conversations ORDER BY id'), 'done' => S::$done));
