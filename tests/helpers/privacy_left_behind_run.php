<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Lets contacts go (deleted, merged, changed) over an in-memory SQLite copy
 * of their tables with the product's own functions, asks a personal data
 * request afterwards, and prints what each answers as JSON. The functions
 * are read from their files and declared in a namespace, where stand-ins
 * take the place of the db() family. A process of its own, because the test
 * runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyLeftBehind;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';
define('PG_FUNCTIONS_DIR', $root);
define('ENCRYPTION_KEY', 'a key for the test');

class state
{
	public static $pdo;
	public static $reads = array();
	public static $said = array();
	public static $fail = '';
}

// --- stand-ins ---------------------------------------------------------------

function ask($sql)
{
	// SQLite reads BINARY as a number type.
	$sql = str_replace('AS BINARY)', 'AS BLOB)', $sql);

	state::$reads[] = $sql;

	if ((state::$fail === 'read') && (strpos($sql, 'FROM contacts') !== false)) {
		throw new \RuntimeException('no answer');
	}

	return state::$pdo->query($sql);
}

function db_items($sql) { return ask($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_values($sql) { return ask($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity($text, $user = '') { state::$said[] = $text; }
function error_log($text) { state::$said[] = $text; }
function pg_error_throws($set = null) { return false; }
function pg_schema_has($table, $column = null) { return in_array($table, array('contacts', 'user', 'orders', 'sms_outbox', 'whatsapp_outbox', 'waiting_tickets', 'feedback_responses', 'email_recipients', 'audit_log', 'ws_mail_conversations'), true) && !in_array($column, array('type', 'reference'), true); }
function pg_audit_ready() { return true; }
function pg_contact_since_list(array $contact_ids) { return array(); }
function pg_email_one_spelling($address) { return (string) $address; }
function pg_email_spellings(array $addresses) { return array_map('mb_strtolower', $addresses); }
function pg_email_addresses_sql($column, array $addresses) { return $column . " IN ('" . implode("', '", array_map(__NAMESPACE__ . '\\e', $addresses)) . "')"; }
function pg_mail_bounce_spellings_of($addresses) { return $addresses; }
function pg_feedback_person_hashes(array $people) { return array_map('sha1', array_map('strval', $people)); }
function pg_privacy_normalize_actor($actor) { return (string) $actor; }
function pg_privacy_address_only_forms(array $emails, array $user_ids, $meant) { return array(); }

// The fold in SQL is nested deeper than SQLite reads: a function of its own.
function pg_sms_number_sql($column) { return 'PLAIN(' . $column . ')'; }

// The entries of pg_privacy_erase_tables() the tables here stand for.
function pg_privacy_erase_tables()
{
	return array(
		'sms_outbox'         => array('find' => array('recipient' => 'phones')),
		'whatsapp_outbox'    => array('find' => array('recipient' => 'phones', 'contact_id' => 'contact_ids')),
		'waiting_tickets'    => array('find' => array('email' => 'emails', 'phone' => 'phones')),
		'feedback_responses' => array('find' => array('person_hash' => 'feedback_hashes')),
		'email_recipients'   => array('find' => array('email_address' => 'emails')),
	);
}

function pg_audit($action, $type, $id = 0, array $before = array(), array $after = array(), $label = '')
{
	if (state::$fail === 'write') {
		return false;
	}

	$row = pg_audit_row($action, $type, $id, $before, $after, $label, 5000);
	state::$pdo->prepare('INSERT INTO audit_log (created_at, action, entity_type, entity_id, after_json) VALUES (?, ?, ?, ?, ?)')->execute(array($row['created_at'], $row['action'], $row['entity_type'], $row['entity_id'], $row['after_json']));

	return true;
}

// --- the product's functions -------------------------------------------------

require_once($root . '/includes/fn/sms.php');
require_once($root . '/includes/fn/ad_conversions.php');
\pg_sms_site_country('DE');

$wanted = array(
	'privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_privacy_erase_where', 'pg_privacy_erase_named_orders_where', 'pg_privacy_erase_order_ids'),
	'privacy_export.php' => array('pg_privacy_export_seed', 'pg_privacy_export_merge', 'pg_privacy_export_is_empty', 'pg_privacy_export_find', '_pg_privacy_export_users', 'pg_privacy_export_phones',
		'_pg_privacy_export_in', '_pg_privacy_export_any', '_pg_privacy_export_ids', '_pg_privacy_export_column'),
	'privacy_people.php' => null,
	'privacy_old_numbers.php' => null,
	'privacy_merged.php' => null,
	'privacy_former.php' => null,
	'contact_merged_into.php' => null,
	'contact_number_since.php' => array('pg_contact_since_erased', 'pg_contact_since_erased_ids'),
	'person_marks.php' => null,
	'privacy_numbers.php' => null,
	'privacy_tied_records.php' => null,
	'privacy_left_behind.php' => null,
	'privacy_number_talks.php' => null,
	'contacts.php' => array('pg_contact_left_behind', 'pg_contact_left_behind_batch'),
	'audit.php' => null,
);

$declared = array();

foreach ($wanted as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($root . '/includes/fn/' . $file));

	if ($names === null) {
		preg_match_all('/^function (\w+)\(/m', $source, $found);
		$names = $found[1];
	}

	foreach ($names as $name) {
		if (!function_exists(__NAMESPACE__ . '\\' . $name) && preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
			// The files these name are read above; a function named as a
			// string is looked for outside the namespace.
			$code = preg_replace('/^\s*require_once\(.*$/m', '', $match[0]);
			// Each site of this run has a trail of its own.
			$code = ($name === 'pg_contact_since_erased') ? str_replace('static $lines', '$lines', $code) : $code;
			$declared[$name] = str_replace(array("array_map('pg_", "array_map('e'"), array("array_map(__NAMESPACE__ . '\\pg_", "array_map(__NAMESPACE__ . '\\e'"), $code);
		}
	}
}

// In one piece: PHP 7.1 tells the closures of two evals on one line
// apart by where their text lay in memory, and may run one for the other.
eval('namespace ' . __NAMESPACE__ . '; ' . implode("\n", $declared));

// --- the tables --------------------------------------------------------------

/** A fresh shop. $contacts: id => name, address, mobile. */
function shop(array $contacts, array $records = array())
{
	require_once(__DIR__ . '/sqlite.php');
	state::$pdo = pg_test_sqlite();
	pg_test_sqlite_function(state::$pdo, 'CONCAT_WS', function () {
		$parts = func_get_args();
		return implode((string) array_shift($parts), $parts);
	});
	pg_test_sqlite_function(state::$pdo, 'PLAIN', function ($phone) {
		return str_replace(\pg_sms_number_separators(), '', (string) $phone);
	});

	foreach (array(
		'CREATE TABLE contacts (id INT, first_name TEXT, last_name TEXT, email_address TEXT, mobile_phone TEXT, home_phone TEXT, business_phone TEXT, home_country TEXT, business_country TEXT)',
		'CREATE TABLE user (user_id INT, user_username TEXT, user_email TEXT, user_contact INT)',
		'CREATE TABLE orders (id INT, billing_first_name TEXT, billing_last_name TEXT, billing_email_address TEXT, billing_phone_number TEXT, billing_country TEXT, contact_id INT, user_id INT)',
		'CREATE TABLE sms_outbox (id INT, recipient TEXT)',
		'CREATE TABLE whatsapp_outbox (id INT, recipient TEXT, contact_id INT)',
		'CREATE TABLE waiting_tickets (id INT, name TEXT, email TEXT, phone TEXT, contact_id INT)',
		'CREATE TABLE feedback_responses (id INT, person_hash TEXT, contact_id INT)',
		'CREATE TABLE email_recipients (id INT, email_address TEXT, contact_id INT)',
		'CREATE TABLE form_data (form_id INT, form_field_id INT, data TEXT)',
		'CREATE TABLE ws_mail_conversations (id INT, box_id INT, customer_email TEXT, customer_name TEXT, customer_phone TEXT, contact_id INT, user_id INT)',
		'CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INT, request_id TEXT, action TEXT, entity_type TEXT, entity_id INT, label TEXT, before_json TEXT, after_json TEXT)',
	) as $sql) {
		state::$pdo->exec($sql);
	}

	foreach ($contacts as $id => $one) {
		state::$pdo->prepare("INSERT INTO contacts VALUES (?, ?, 'Kaya', ?, ?, '', '', ?, '')")->execute(array($id, $one[0], $one[1], $one[2] ?? '', $one[3] ?? ''));
	}

	foreach ($records as $sql) {
		state::$pdo->exec('INSERT INTO ' . $sql);
	}

	state::$said = array();
	state::$fail = '';
}

/** The rows of some contacts, as a door reads them before its write. */
function rows(array $ids)
{
	return array_column(state::$pdo->query('SELECT * FROM contacts WHERE id IN (' . implode(',', $ids) . ')')->fetchAll(\PDO::FETCH_ASSOC), null, 'id');
}

/** Deletes contacts as a door does, and gives the lines written. */
function gone(array $ids, $kept = 0)
{
	$before = rows($ids);
	state::$pdo->exec('DELETE FROM contacts WHERE id IN (' . implode(',', $ids) . ')');
	pg_contact_left_behind($before + ($kept ? rows(array($kept)) : array()), $kept);

	return lines();
}

/** Changes a contact, and gives the lines written. */
function change($id, $column, $value)
{
	$before = rows(array($id));
	state::$pdo->prepare('UPDATE contacts SET ' . $column . ' = ? WHERE id = ?')->execute(array($value, $id));
	pg_contact_left_behind($before);

	return lines();
}

/** The marks of each line, by name. */
function lines()
{
	$names = array();

	foreach (array('home@example.com', 'solo@example.com', 'own@example.com') as $email) {
		$names[pg_privacy_person_token($email)] = $email;
	}

	foreach (array('491711234567', '491719999999') as $number) {
		$names[pg_privacy_number_token($number)] = $number;
	}

	return array_map(function ($line) use ($names) {
		return array_map(function ($mark) use ($names) {
			return $names[$mark] ?? $mark;
		}, json_decode($line, true)['marks']);
	}, state::$pdo->query("SELECT after_json FROM audit_log WHERE action = 'leave'")->fetchAll(\PDO::FETCH_COLUMN));
}

/** What a request answers. */
function request(array $input)
{
	$found = pg_privacy_export_find($input);
	$phones = pg_privacy_person_numbers($found);
	$where = pg_privacy_address_where('sms_outbox', 'recipient', $phones, pg_privacy_number_meant($found, $phones));
	$chat = pg_privacy_address_where('whatsapp_outbox', 'recipient', $phones, pg_privacy_number_meant($found, $phones));

	return array(
		'choose' => !empty($found['choose']),
		'names'  => isset($found['people']) ? array_column($found['people']['people'], 'name') : null,
		'asked'  => $found['people']['number']['left'] ?? 0,
		'by'     => $found['people']['number']['kept']['by'] ?? ($found['people']['kept']['by'] ?? null),
		'sms'    => ($where !== '') ? array_map('intval', db_values('SELECT id FROM sms_outbox WHERE ' . $where . ' ORDER BY id')) : array(),
		'chats'  => ($chat !== '') ? array_map('intval', db_values('SELECT id FROM whatsapp_outbox WHERE ' . $chat . ' ORDER BY id')) : array(),
	);
}

$out = array();
$order = "orders VALUES (11, '', '', 'home@example.com', '', '', 0, 0)";
$sms = "sms_outbox VALUES (21, '491711234567'), (22, '491711234567')";
$two = array(1 => array('Ayla', 'home@example.com'), 2 => array('Bora', 'home@example.com'));
$phones = array(1 => array('Ayla', 'ayla@example.com', '0171 123 45 67', 'DE'), 2 => array('Bora', 'bora@example.com', '+49 (0)171-1234567'));

// --- an address ---
shop($two, array($order));
$out['deleted'] = gone(array(1));
$out['deleted_asks'] = request(array('email' => 'home@example.com'));
$out['deleted_line'] = state::$pdo->query('SELECT action, entity_type, entity_id, after_json FROM audit_log')->fetch(\PDO::FETCH_ASSOC);

shop($two, array("orders VALUES (11, 'Cem', 'Ak', 'home@example.com', '', '', 0, 0)"));
$out['named_record'] = gone(array(1));

shop($two, array("email_recipients VALUES (5, 'home@example.com', 1)"));
$out['record_of_the_gone'] = gone(array(1));

shop(array(1 => array('Ayla', 'solo@example.com', '0171 1234567', 'DE')), array("orders VALUES (11, '', '', 'solo@example.com', '', '', 0, 0)", $sms));
$out['alone'] = gone(array(1));

shop(array(1 => array('Ayla', 'home@example.com')), array($order, "user VALUES (9, 'bora', 'home@example.com', 0)"));
$out['account_holds'] = gone(array(1));

shop(array(1 => array('Ayla', 'home@example.com')), array($order, "user VALUES (9, 'ayla', 'home@example.com', 1)"));
$out['own_account'] = change(1, 'email_address', 'own@example.com');

shop($two, array($order));
$out['changed_address'] = change(1, 'email_address', 'own@example.com');

shop($two, array($order));
$out['same_address'] = change(1, 'email_address', 'HOME@example.com');

// --- a merge: 1 goes into 3 ---
shop($two + array(3 => array('Ayla', 'home@example.com')), array($order));
$out['merged_same_address'] = gone(array(1), 3);

shop($phones + array(3 => array('Ayla', 'ayla@example.com', '0171 9999999', 'DE')), array($sms));
$out['merged_other_number'] = gone(array(1), 3);

shop($phones + array(3 => array('Ayla', 'ayla@example.com', '00491711234567')), array($sms));
$out['merged_same_number'] = gone(array(1), 3);

// --- a number ---
shop($phones, array($sms, "whatsapp_outbox VALUES (31, '491711234567', 1), (32, '491711234567', 2), (33, '491711234567', 0)"));
$out['living'] = request(array('contact_id' => 2));
$out['living_ticked'] = request(array('contact_id' => 2, 'number_only' => true));
$out['changed_number'] = change(1, 'mobile_phone', '0171 9999999');
$out['changed_number_asks'] = request(array('contact_id' => 2));
$out['changed_number_ticked'] = request(array('contact_id' => 2, 'number_only' => true));
$out['retyped_number'] = count(change(2, 'mobile_phone', '0049 171 1234567'));

shop($phones, array($sms));
$out['deleted_number'] = gone(array(1));

shop($phones);
$out['number_without_records'] = gone(array(1));
$out['living_without_records'] = request(array('contact_id' => 2));

shop(array(1 => array('Ayla', 'ayla@example.com', '0171 1234567', 'DE')), array($sms));
$out['number_of_one'] = request(array('contact_id' => 1));

// A switchboard: thirty people, whose messages all name their contact.
$desk = array();
$named = array();
foreach (range(1, 30) as $id) {
	$desk[$id] = array('P' . $id, 'p' . $id . '@example.com', '+49 171 1234567');
	$named[] = "whatsapp_outbox VALUES (" . (100 + $id) . ", '491711234567', " . $id . ")";
}
shop($desk, $named);
$out['switchboard'] = request(array('contact_id' => 7));

pg_privacy_shared_mark(array(pg_privacy_number_token('491719999999')));
$out['marked_by_a_rule'] = lines();
pg_privacy_shared_mark(array('', ''));
$out['marked_none'] = count(lines());

// --- two contacts of one number in one run of the passive contacts rule ---
foreach (array('first' => array(1, 2), 'last' => array(2, 1)) as $turn => $ids) {
	shop($phones, array($sms));
	pg_contact_left_behind_batch(true);

	foreach ($ids as $id) {
		$found = pg_privacy_export_find(array('contact_id' => $id));
		$out['run_' . $turn][] = request(array('contact_id' => $id))['sms'];
		pg_privacy_shared_mark(array_map(__NAMESPACE__ . '\\pg_privacy_number_token', pg_privacy_number_left($found)['numbers']), 5000);
		$before = rows(array($id));
		state::$pdo->exec('DELETE FROM contacts WHERE id = ' . $id);
		pg_contact_left_behind($before);
	}

	pg_contact_left_behind_batch(false);
	$out['run_' . $turn . '_lines'] = lines();
}

// --- and of one address ---
foreach (array('first' => array(1, 2), 'last' => array(2, 1)) as $turn => $ids) {
	shop($two, array($order));
	pg_contact_left_behind_batch(true);

	foreach ($ids as $id) {
		$found = pg_privacy_export_find(array('contact_id' => $id));
		$whose = pg_privacy_whose($found);
		$out['address_run_' . $turn][] = pg_privacy_address_where('orders', 'billing_email_address', $found['person']['emails'], $whose);
		pg_privacy_shared_mark(pg_privacy_address_marks($found['person']['emails'], $whose['own'], pg_privacy_address_left_by()), 5000);
		$before = rows(array($id));
		state::$pdo->exec('DELETE FROM contacts WHERE id = ' . $id);
		pg_contact_left_behind($before);
	}

	pg_contact_left_behind_batch(false);
	$out['address_run_' . $turn . '_lines'] = lines();
}

// --- a batch ---
$many = array(500 => array('Bora', 'home@example.com', '+491711234567'));
foreach (range(1, 60) as $id) {
	$many[$id] = array('Ayla', 'home@example.com', '0171 1234567', 'DE');
}
shop($many, array($order, $sms));
state::$reads = array();
pg_contact_left_behind_batch(true);
foreach (range(1, 60) as $id) {
	gone(array($id));
}
$out['batch_open'] = count(state::$reads);
pg_contact_left_behind_batch(false);
$out['batch'] = lines();
$out['batch_reads'] = count(preg_grep('/ FROM contacts WHERE /', state::$reads));
$out['batch_all'] = count(state::$reads);

// --- a failure never stops the caller, and is said ---
foreach (array('write', 'read') as $how) {
	shop($two, array($order));
	state::$fail = $how;
	$before = array(1 => array('email_address' => 'home@example.com'));
	state::$pdo->exec('DELETE FROM contacts WHERE id = 1');
	pg_contact_left_behind($before);
	$out['fail_' . $how] = array('went_on' => true, 'said' => state::$said);
}

// --- a Workspace conversation ---
shop($phones, array("ws_mail_conversations VALUES (41, 1, '', 'Somebody', '491711234567', 0, 0)"));
$out['talk_of_nobody'] = gone(array(1));
shop($phones, array("ws_mail_conversations VALUES (42, 1, '', 'Somebody', '491711234567', 2, 0)"));
$out['talk_of_a_contact'] = gone(array(1));
shop($phones, array("ws_mail_conversations VALUES (41, 1, '', 'Somebody', '491711234567', 99, 0)"));
$out['talk_of_the_gone'] = gone(array(1));

echo json_encode($out);
