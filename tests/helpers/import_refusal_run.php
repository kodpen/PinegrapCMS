<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the three importers' own question about an address that answered
 * before against an in-memory SQLite copy of the tables it reads (the
 * answers the audit trail alone holds are copied into the consent log first,
 * as the upgrade step does, and the trail is emptied): the shop
 * import writes its contacts, the rows of Import Contacts and Import Users are
 * asked through the function both screens call. A process of its own, because
 * the test runner has the real db(). Prints one JSON object the tests of
 * tests/import_refusal_test.php read.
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
define('ECOMMERCE', true);
define('PATH', '/');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach (array(
	'contacts (id INTEGER PRIMARY KEY AUTOINCREMENT, first_name, last_name, email_address, company, business_address_1, business_address_2, business_city, business_state, business_country, business_zip_code, business_phone, mobile_phone, description, opt_in INTEGER, opt_in_unasked INTEGER, user, timestamp)',
	'consent_log (id INTEGER PRIMARY KEY, created_at INTEGER, person_token, user_id INTEGER, contact_id INTEGER, channel, purpose, status, source, ip, user_agent)',
	'audit_log (id INTEGER PRIMARY KEY, created_at INTEGER, source, action, entity_type, entity_id INTEGER, label, before_json, after_json)',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}

// SQLite has no INSERT ... SET: the same row as columns and values. The
// values written here hold no comma.
function pg_test_statement($sql)
{
	$sql = str_replace('UNIX_TIMESTAMP()', "'1'", $sql);

	if (!preg_match('/^\s*(INSERT INTO \w+)\s+SET\s+(.*)$/s', $sql, $parts)) {
		return $sql;
	}

	$columns = array();

	foreach (explode(',', $parts[2]) as $pair) {
		list($column, $value) = explode('=', $pair, 2);
		$columns[trim($column)] = trim($value);
	}

	return $parts[1] . ' (' . implode(', ', array_keys($columns)) . ') VALUES (' . implode(', ', $columns) . ')';
}

function db_q($sql, $params = array())
{
	global $pdo;

	// A write of the log the server refuses.
	if (!empty($GLOBALS['log_fails']) && (strpos($sql, 'INSERT INTO consent_log') === 0)) {
		return false;
	}

	$query = $pdo->prepare(pg_test_statement($sql));
	$query->execute(array_values($params));

	return $query;
}
function db($sql) { return db_q($sql); }
// SQLite's parser is too small for the query of a number's holders: it gets
// every contact with a phone, which PHP then reads as after MySQL.
function db_items($sql) { $sql = (strpos($sql, 'SELECT id, first_name, last_name, mobile_phone,') === 0) ? "SELECT * FROM contacts WHERE mobile_phone != ''" : $sql; return (strpos($sql, 'SHOW COLUMNS') === 0) ? array() : db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_q($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function insert_id() { global $pdo; return (int) $pdo->lastInsertId(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? strtr($text['string'], array_combine(array('{var:1}', '{var:2}', '{var:3}'), array_pad(array_values($text['vars']), 3, ''))) : $text; }
function pg_format_number($number, $decimals) { return number_format($number, $decimals); }
function pg_schema_has($table, $column = '') { return true; }
function pg_audit_created_rows($ids) { return array(); }
function pg_audit_record_many($action, $table, $rows) { }
function pg_import_column_lengths($rows) { return array(); }
function pg_contact_of_address($address) { return ($address === '') ? 0 : (int) db_value("SELECT id FROM contacts WHERE email_address = '" . e($address) . "' ORDER BY id LIMIT 1"); }
function pg_contact_import_joins_add($joins, $contact_id, $group_ids) { return $joins; }

function pg_audit_actor() { return array('source' => $GLOBALS['actor']); }
function pg_announce_consent_changed($id, $row) { $GLOBALS['told'][] = $id; }
function _pg_privacy_erase_shared_emails($emails, $scope) { return array_values(array_intersect($emails, array('erased_held@example.org'))); }

require_once(__DIR__ . '/contact_insert_stand_in.php');

// Functions of modules that need the whole site, taken out of them.
foreach (array(
	'includes/fn/consent.php' => array('pg_consent_category_letters'),
	'includes/fn/privacy.php' => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_privacy_erase_audit_entry', 'pg_consent_log_current', 'pg_consent_log_change', 'pg_consent_log_mail_waits', 'pg_consent_contact_opt_in', 'pg_consent_log_purposes', 'pg_consent_log_purpose_valid', 'pg_consent_log_statuses', 'pg_consent_log_sources', 'pg_consent_log_source_valid', 'pg_consent_log_submission', 'pg_consent_log_row', 'pg_consent_log_ready', 'pg_consent_log_record'),
	'includes/fn/privacy_export.php' => array('pg_privacy_export_phones'),
	'includes/fn/audit.php' => array('pg_audit_ready', 'pg_audit_limits', 'pg_audit_json_flags', 'pg_audit_json', 'pg_audit_value', 'pg_audit_diff', 'pg_audit_secret_key', 'pg_audit_compact', 'pg_audit_json_text', 'pg_audit_redact', 'pg_audit_row'),
	'includes/fn/contact_import.php' => array('pg_contact_import_opt_in', 'pg_contact_import_row_opt_in', 'pg_contact_import_hold_refusal'),
	'includes/fn/core.php' => array('pg_csv_formula_starts', 'pg_csv_formula_unguard'),
	'includes/fn/list_paging.php' => array('pg_list_search_fold', 'pg_list_search_bare'),
	'includes/fn/importers.php' => array('pg_import_report_count', 'pg_import_report_counted', 'pg_import_report_made'),
) as $file => $names) {
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found)) {
			eval(str_replace(array('mysqli_insert_id(db::$con)', PG_TEST_CONTACT_NUMBER_LOAD), array('insert_id()', ''), $found[0]));
		}
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_erased_marks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_check.php');
eval('?>' . str_replace(array('mysqli_insert_id(db::$con)', PG_TEST_CONTACT_NUMBER_LOAD), array('insert_id()', ''), (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/import/write_contact.php')));
require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_trail.php');
pg_sms_site_country('GB');

// What happened to an address before, a second apart. $clock[0] is the time.
$clock = array(1000);

function pg_test_said($address, $status, $source, $contact_id, $channel = 'email')
{
	global $clock;

	pg_consent_log_record(array('channel' => $channel, 'purpose' => 'marketing', 'status' => $status, 'source' => $source, 'email' => $address, 'contact_id' => $contact_id, 'created_at' => ++$clock[0], 'ip' => '', 'user_agent' => ''));
}

function pg_test_trail($action, $type, $id, $before, $after, $label, $source = 'panel')
{
	global $clock;

	$row = array('source' => $source) + pg_audit_row($action, $type, $id, $before, $after, $label, ++$clock[0]);
	db_q("INSERT INTO audit_log (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", $row);
}

function pg_test_staff($address, $was, $now, $source = 'panel')
{
	pg_test_trail('update', 'contact', 50, array('opt_in' => $was, 'opt_in_unasked' => 0), array('opt_in' => $now, 'opt_in_unasked' => 0), $address, $source);
}

function pg_test_erase(array $addresses, array $shared = array())
{
	$tokens = array_map('pg_privacy_person_token', $addresses);
	pg_test_trail('erase', 'person', 0, array(), pg_privacy_erase_audit_entry(array('tokens' => $tokens, 'user_ids' => array(), 'contact_ids' => array(50)), array(), 1, array_map('pg_privacy_person_token', $shared)), '');
}

// Contact 50 is gone in every case; contact 60 is on file.
db("INSERT INTO contacts (id, email_address, opt_in, opt_in_unasked) VALUES (60, 'moved@example.com', 1, 0)");

$cases = array(
	'nothing' => function ($a) { },
	'unsubscribed' => function ($a) { pg_test_said($a, 'granted', 'signup', 50); pg_test_said($a, 'refused', 'unsubscribe', 50); },
	'complaint' => function ($a) { pg_test_said($a, 'refused', 'complaint', 50); },
	'came_back' => function ($a) { pg_test_said($a, 'refused', 'unsubscribe', 50); pg_test_said($a, 'granted', 'account', 50); },
	'file_no' => function ($a) { pg_test_said($a, 'refused', 'import', 50); },
	'file_no_on_file' => function ($a) { pg_test_said($a, 'refused', 'import', 60); },
	'own_then_file_no' => function ($a) { pg_test_said($a, 'refused', 'unsubscribe', 50); pg_test_said($a, 'refused', 'import', 51); },
	'own_then_file_yes' => function ($a) { pg_test_said($a, 'refused', 'unsubscribe', 50); pg_test_said($a, 'granted', 'import', 51); },
	'yes_then_file_no' => function ($a) { pg_test_said($a, 'granted', 'signup', 50); pg_test_said($a, 'refused', 'import', 50); },
	'pending' => function ($a) { pg_test_said($a, 'refused', 'unsubscribe', 50); pg_test_said($a, 'pending', 'form', 50); },
	'staff_no' => function ($a) { pg_test_staff($a, 1, 0); },
	'staff_no_unasked' => function ($a) { pg_test_trail('update', 'contact', 50, array('opt_in' => 0, 'opt_in_unasked' => 1), array('opt_in' => 0, 'opt_in_unasked' => 0), $a); },
	'staff_mark_back' => function ($a) { pg_test_trail('update', 'contact', 50, array('opt_in' => 1, 'opt_in_unasked' => 0), array('opt_in' => 0, 'opt_in_unasked' => 1), $a); },
	'staff_no_api' => function ($a) { pg_test_staff($a, 1, 0, 'api'); },
	'staff_yes_after' => function ($a) { pg_test_said($a, 'refused', 'unsubscribe', 50); pg_test_staff($a, 0, 1); },
	'staff_then_person' => function ($a) { pg_test_staff($a, 1, 0); pg_test_said($a, 'granted', 'signup', 50); },
	'staff_name_only' => function ($a) { pg_test_trail('update', 'contact', 50, array('first_name' => 'A'), array('first_name' => 'B'), $a); },
	'erased' => function ($a) { pg_test_said($a, 'granted', 'signup', 50); pg_test_erase(array($a)); },
	'erased_second' => function ($a) { pg_test_erase(array('first.' . $a, $a)); },
	'erased_shared' => function ($a) { pg_test_erase(array('first.' . $a, $a), array($a)); },
	'erased_file_yes' => function ($a) { pg_test_erase(array($a)); pg_test_said($a, 'granted', 'import', 51); },
	'erased_signed_up' => function ($a) { pg_test_erase(array($a)); pg_test_said($a, 'granted', 'signup', 51); },
	'other_channel' => function ($a) { pg_test_said($a, 'refused', 'message', 50, 'sms'); },
	'sms_file_no' => function ($a) { pg_test_said($a, 'refused', 'import', 50, 'sms'); },
	'sms_own_then_file_no' => function ($a) { pg_test_said($a, 'refused', 'message', 50, 'sms'); pg_test_said($a, 'refused', 'import', 51, 'sms'); },
);

foreach ($cases as $name => $before) {
	$before($name . '@example.com');
}

// The upgrade step's copy, in two ranges and once more; then the trail goes.
$last = (int) db_value('SELECT MAX(id) FROM audit_log');
$copied = array(pg_consent_trail_copy(0, 4) + pg_consent_trail_copy(4, $last), pg_consent_trail_copy(0, $last));
db('DELETE FROM audit_log');

$out = array('rows' => array(), 'shop' => array(), 'copied' => $copied);
$counted = array('lines' => array(), 'more' => 0);

foreach (array_keys($cases) as $n => $name) {
	// Written in capitals: the address is folded.
	$address = strtoupper($name) . '@Example.com';
	$opted_in = function ($has_column) use ($address) {
		$row = pg_contact_import_hold_refusal(pg_contact_import_row_opt_in($has_column ? array('opt_in' => 'yes') : array(), '1'), $address, $has_column);

		return ($row['values']['opt_in'] === '1') ? 'in' : ('out' . ($row['held'] ? '' : ' not counted') . (($row['values']['opt_in_unasked'] === '0') ? '' : ' unasked'));
	};
	$out['rows'][$name] = array('column' => $opted_in(true), 'switch' => $opted_in(false));

	$last = (int) db_value('SELECT MAX(id) FROM consent_log');
	$made = pg_import_write_contact(array('data' => array('first_name' => 'Ada', 'email_address' => $address, 'mobile_phone' => '+44791100' . (1000 + $n), 'opt_in' => true, 'sms_opt_in' => true)), array('user_id' => 1));
	$counted = pg_import_report_count($counted, $made['counted']);
	$out['shop'][$name] = array(
		'contact' => implode(' ', db_item("SELECT opt_in, opt_in_unasked FROM contacts WHERE id = '" . $made['id'] . "'")),
		'written' => array_column(db_items("SELECT channel || ' ' || status AS row FROM consent_log WHERE id > " . $last . " ORDER BY id"), 'row'),
		'reason'  => $made['reason'],
	);
}

$no = pg_contact_import_hold_refusal(pg_contact_import_row_opt_in(array('opt_in' => 'no'), ''), 'unsubscribed@example.com', true);
$empty = pg_contact_import_hold_refusal(pg_contact_import_row_opt_in(array('opt_in' => ''), ''), 'unsubscribed@example.com', true);
$bare = pg_contact_import_hold_refusal(pg_contact_import_row_opt_in(array('opt_in' => 'yes'), ''), '', true);
$out['left'] = array($no['held'], $no['refused'], $empty['held'], $empty['values']['opt_in_unasked'], $bare['values']['opt_in']);
$out['report'] = pg_import_report_counted(json_decode((string) json_encode($counted), true));

// What the writers of includes/fn/consent_staff.php add from now on. The
// contacts of the rows are on file (50) or named by the case.
db('DELETE FROM contacts');
$actor = 'panel';
$told = array();
$from = 0;
$scope = function (array $emails, array $phones = array()) { return array('emails' => $emails, 'phones' => $phones, 'contact_ids' => array(50)); };
$live = array(
	'staff_no'        => function ($a) { pg_consent_log_staff(50, $a, false, array('source' => 'panel', 'announce' => false)); },
	'staff_again'     => function ($a) { pg_consent_log_staff(50, 'staff_no@example.org', false); },
	'staff_yes'       => function ($a) { pg_consent_log_staff(50, $a, true); },
	'application'     => function ($a) { $GLOBALS['actor'] = 'api'; pg_consent_log_staff(50, $a, false); $GLOBALS['actor'] = 'panel'; },
	'visitor'         => function ($a) { $GLOBALS['actor'] = 'site'; pg_consent_log_staff(50, $a, false); $GLOBALS['actor'] = 'job'; pg_consent_log_staff(50, $a, false); $GLOBALS['actor'] = 'panel'; },
	'no_address'      => function ($a) { pg_consent_log_staff(50, ' ', false); },
	'moved'           => function ($a) { pg_test_said('before.' . $a, 'refused', 'unsubscribe', 50); $GLOBALS['from'] = (int) db_value('SELECT MAX(id) FROM consent_log'); pg_consent_log_staff(50, $a, false); },
	'over_a_file_no'  => function ($a) { pg_test_said($a, 'refused', 'import', 50); $GLOBALS['from'] = (int) db_value('SELECT MAX(id) FROM consent_log'); pg_consent_log_staff(50, $a, false); },
	'many'            => function ($a) { pg_consent_log_staff_many(array(array('contact_id' => 1, 'email' => $a), array('contact_id' => 2, 'email' => 'two.' . $a), array('contact_id' => 3, 'email' => strtoupper($a))), false); },
	'not_written'     => function ($a) { $GLOBALS['log_fails'] = true; pg_consent_log_staff(50, $a, false); $GLOBALS['log_fails'] = false; },
	'own_answer_kept' => function ($a) { pg_test_said($a, 'refused', 'unsubscribe', 0); $GLOBALS['from'] = (int) db_value('SELECT MAX(id) FROM consent_log'); pg_consent_log_staff(50, $a, false); },
	'erased'          => function ($a) { pg_consent_log_erasure($GLOBALS['scope'](array($a), array('447911001111')), array()); },
	'erased_twice'    => function ($a) { pg_consent_log_erasure($GLOBALS['scope'](array('erased@example.org'), array('447911001111')), array()); },
	'erased_marked'   => function ($a) { pg_consent_log_erasure($GLOBALS['scope'](array($a), array('447911002222')), array(pg_privacy_person_token($a), pg_privacy_number_token('447911002222'))); },
	'erased_held'     => function ($a) { db("INSERT INTO contacts (id, mobile_phone, business_country) VALUES (70, '07911 003333', 'GB')"); pg_consent_log_erasure($GLOBALS['scope'](array($a), array('447911003333')), array()); },
);
$out['live'] = array();
$out['told'] = array();

foreach ($live as $name => $write) {
	$from = (int) db_value('SELECT MAX(id) FROM consent_log');
	$told = array();
	// A second answer of the contact would else be measured by its last one.
	db('UPDATE consent_log SET contact_id = 0 WHERE contact_id = 50');
	$write($name . '@example.org');
	$rows = db_items("SELECT id, channel || ' ' || status || ' ' || source || ' ' || contact_id AS row FROM consent_log WHERE id > " . $from . " ORDER BY id");
	$out['told'][$name] = count($told);
	$asked = ($name === 'staff_again') ? 'staff_no' : (($name === 'erased_twice') ? 'erased' : $name);
	$out['live'][$name] = array(
		implode(', ', array_map(function ($row) use ($told) { return $row['row'] . ((strpos($row['row'], 'erasure') || in_array((int) $row['id'], $told, true)) ? '' : ' quiet'); }, $rows)),
		pg_marketing_refused_before($asked . '@example.org', 'email', true) ? 'out' : 'in',
	);
}

// Answers given under two keys the site had before (the older one kept from an
// earlier reset); the names of the cases say what holds now.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
$kept_row = '';
function pg_config_text($name) { return ($name === PG_PERSON_KEYS_ROW) ? ($GLOBALS['kept_row'] ?? '') : ''; }
$old = array(pg_person_keys_with('', 'the first key', 'the second key'), 'the second key');
$old[0] = pg_person_keys_without(pg_person_keys_with($old[0], 'the second key', ENCRYPTION_KEY), 'the second key');
$under = function ($key, $address, $status, $source, $channel = 'email', $number = '') {
	db_q('INSERT INTO consent_log (created_at, person_token, user_id, contact_id, channel, purpose, status, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', array(1, ($number !== '') ? pg_privacy_number_token($number, $key) : pg_privacy_person_token($address, $key), 0, 0, $channel, 'marketing', $status, $source));
};
$under('the first key', 'first@reset.example', 'refused', 'unsubscribe');
$under('the second key', 'second@reset.example', 'refused', 'complaint');
$under('the second key', 'gone@reset.example', 'refused', 'erasure');
$under('the second key', '', 'refused', 'erasure', 'sms', '447911004444');
$under('the first key', '', 'refused', 'erasure', 'sms', '447911005555');
$under('the second key', 'back@reset.example', 'refused', 'unsubscribe');
pg_test_said('back@reset.example', 'granted', 'signup', 0);
$under('the second key', 'file@reset.example', 'refused', 'unsubscribe');
pg_test_said('file@reset.example', 'granted', 'import', 0);
$under('a key nobody kept', 'lost@reset.example', 'refused', 'unsubscribe');
$asked = function () {
	$answers = array();

	foreach (array('first', 'second', 'gone', 'back', 'file', 'lost', 'new') as $name) {
		$answers[$name] = pg_marketing_refused_before(strtoupper($name) . '@reset.example', 'email', true) ? 'out' : 'in';
	}

	foreach (array('447911004444', '447911005555', '447911006666') as $number) {
		$answers[$number] = pg_marketing_refused_before('', 'sms', true, $number) ? 'out' : 'in';
	}

	return $answers;
};
$out['key_not_kept'] = $asked();
$kept_row = $old[0];
$out['key_kept'] = $asked();

// An import after the reset, to its end: contact, e-mail and SMS.
$out['key_import'] = array();

foreach (array('first', 'gone', 'new') as $n => $name) {
	$made = pg_import_write_contact(array('data' => array('first_name' => 'Ada', 'email_address' => $name . '@reset.example', 'mobile_phone' => '+' . array('447911007777', '447911004444', '447911008888')[$n], 'opt_in' => true, 'sms_opt_in' => true)), array('user_id' => 1));
	$last = db_items("SELECT channel || ' ' || status AS row FROM consent_log WHERE contact_id = '" . $made['id'] . "' ORDER BY id");
	$out['key_import'][$name] = array(db_item("SELECT opt_in FROM contacts WHERE id = '" . $made['id'] . "'")['opt_in'] . '', array_column($last, 'row'));
}

// Staff turn an answer: compared with the one under the earlier key, written
// under the present one.
$from = (int) db_value('SELECT MAX(id) FROM consent_log');
$out['key_staff'] = array(pg_consent_log_staff_many(array(array('contact_id' => 0, 'email' => 'second@reset.example')), false), pg_consent_log_staff_many(array(array('contact_id' => 0, 'email' => 'second@reset.example')), true));
$out['key_staff'][] = array_column(db_items("SELECT person_token FROM consent_log WHERE id > " . $from), 'person_token') === array(pg_privacy_person_token('second@reset.example'));
$kept_row = '';

$out['number'] = array(pg_marketing_refused_before('', 'sms', true, '447911001111'), pg_marketing_refused_before('other@example.org', 'sms', true, '447911001111'), pg_marketing_refused_before('', 'sms', true, '447911002222'));
$out['traced'] = (int) db_value("SELECT COUNT(*) FROM consent_log WHERE (ip != '') OR (user_agent != '')");

echo json_encode($out);
