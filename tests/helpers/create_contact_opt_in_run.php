<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Creates contacts as Create Contact does, with the functions it calls in
 * their order, against a contacts table and a consent log in SQLite, and
 * prints what each case left as JSON. A process of its own, because the test
 * runner has the real db().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

// A notice of a newer PHP must not stand before the JSON.
error_reporting(E_ALL & ~E_DEPRECATED);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ENCRYPTION_KEY', 'a key of the tests');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
$pdo->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY AUTOINCREMENT, email_address TEXT, opt_in INTEGER NOT NULL DEFAULT 1, opt_in_unasked INTEGER NOT NULL DEFAULT 0)');
$pdo->exec('CREATE TABLE consent_log (id INTEGER PRIMARY KEY, created_at INTEGER, person_token, user_id INTEGER, contact_id INTEGER, channel, purpose, status, source, ip, user_agent)');

function db_q($sql, $params = array())
{
	global $pdo;

	$query = $pdo->prepare($sql);
	$query->execute(array_values($params));

	return $query;
}
function db($sql) { return db_q($sql); }
function db_items($sql) { return (strpos($sql, 'SHOW COLUMNS') === 0) ? array() : db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_q($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function insert_id() { global $pdo; return (int) $pdo->lastInsertId(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = '') { return true; }
function pg_audit_actor() { return array('source' => 'panel'); }
function pg_audit_fetch_by($table, $column, $value) { return array(); }
function pg_audit_record_many($action, $table, $rows) { }
function pg_announce_consent_changed($id, $row) { $GLOBALS['steps'][] = 'consent ' . $row['status']; }

require_once(__DIR__ . '/contact_insert_stand_in.php');

// Functions of modules that need the whole site, taken out of them.
foreach (array(
	'includes/fn/consent.php' => array('pg_consent_category_letters'),
	'includes/fn/privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_consent_log_current', 'pg_consent_log_change', 'pg_consent_log_mail_waits', 'pg_consent_contact_opt_in', 'pg_consent_log_purposes', 'pg_consent_log_purpose_valid', 'pg_consent_log_statuses', 'pg_consent_log_sources', 'pg_consent_log_source_valid', 'pg_consent_log_submission', 'pg_consent_log_row', 'pg_consent_log_ready', 'pg_consent_log_record'),
) as $file => $names) {
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found)) {
			eval(str_replace(array('mysqli_insert_id(db::$con)', PG_TEST_CONTACT_NUMBER_LOAD), array('insert_id()', ''), $found[0]));
		}
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

function on_file($id, $email, $opt_in, $unasked = 0)
{
	db_q('INSERT INTO contacts (id, email_address, opt_in, opt_in_unasked) VALUES (?, ?, ?, ?)', array($id, $email, $opt_in, $unasked));
}

function said($email, $status, $source, $contact_id)
{
	pg_consent_log_record(array('channel' => 'email', 'purpose' => 'marketing', 'status' => $status, 'source' => $source, 'email' => $email, 'contact_id' => $contact_id, 'created_at' => 1000, 'ip' => '', 'user_agent' => '', 'announce' => false));
}

// The save of add_contact.php.
function create($post)
{
	$email = (string) ($post['email_address'] ?? '');
	$answer = pg_contact_form_new_opt_in($post);
	$refused = pg_contact_form_address_refused($email);
	$columns = array('email_address' => $email) + pg_contact_form_new_opt_in_columns($answer, $refused);

	db_q('INSERT INTO contacts (' . implode(', ', array_keys($columns)) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')', $columns);

	$id = insert_id();
	$kept = pg_contact_form_new_opt_in_keep($id, $email, $answer);
	$GLOBALS['steps'][] = 'created';
	pg_contact_form_new_opt_in_pass_on($id, $email, $answer, $refused, $kept);

	return $refused;
}

$before = array(
	'new address'               => function ($a) { },
	'a subscriber on file'      => function ($a) { on_file(1, $a, 1); },
	'one nobody asked on file'  => function ($a) { on_file(1, $a, 0, 1); },
	'one opted out on file'     => function ($a) { on_file(1, $a, 0); on_file(2, $a, 1); said($a, 'refused', 'unsubscribe', 1); },
	'opted out, not in the log' => function ($a) { on_file(1, $a, 0); },
	'opted out, contact gone'   => function ($a) { said($a, 'refused', 'unsubscribe', 900); },
	'a file\'s no, contact gone' => function ($a) { said($a, 'refused', 'import', 900); },
	'came back, contact gone'   => function ($a) { said($a, 'refused', 'unsubscribe', 900); said($a, 'granted', 'account', 900); },
);
$out = array();

foreach ($before as $case => $make) {
	foreach (array('not asked' => array('opt_in' => ''), 'agreed' => array('opt_in' => '1'), 'refused' => array('opt_in' => '0'), 'no field' => array()) as $choice => $post) {
		db('DELETE FROM contacts');
		db('DELETE FROM consent_log');
		// The stored address differs in case from the one typed.
		$make('ada@example.com');
		$last = (int) db_value('SELECT MAX(id) FROM consent_log');
		$steps = array();
		$told = create($post + array('email_address' => 'Ada@example.com'));
		$out[$case][$choice] = array(
			'contacts' => array_map(function ($row) { return $row['opt_in'] . (((int) $row['opt_in_unasked'] === 1) ? ' unasked' : ''); }, db_items('SELECT opt_in, opt_in_unasked FROM contacts ORDER BY id')),
			'log'      => array_map(function ($row) { return $row['status'] . ' ' . $row['source']; }, db_items('SELECT status, source FROM consent_log WHERE id > ' . $last . ' ORDER BY id')),
			'steps'    => implode(', ', $steps),
			'told'     => $told,
		);
	}
}

// Without an address there is nobody else to reach and nothing to log.
foreach (array('', '1', '0') as $choice) {
	db('DELETE FROM contacts');
	db('DELETE FROM consent_log');
	on_file(1, '', 0);
	on_file(2, '', 1);
	create(array('opt_in' => $choice));
	$out['no address'][] = implode(', ', array_map(function ($row) { return $row['opt_in'] . (((int) $row['opt_in_unasked'] === 1) ? ' unasked' : ''); }, db_items('SELECT opt_in, opt_in_unasked FROM contacts ORDER BY id')))
		. ' / ' . (int) db_value('SELECT COUNT(*) FROM consent_log');
}

echo json_encode($out);
