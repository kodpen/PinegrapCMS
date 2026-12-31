<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Imports customers files through the shops' readers and the contact writer
 * into an in-memory SQLite copy of the tables they read, and asks the SMS
 * campaign's own question (pg_sms_marketing_permission()) for the contacts'
 * numbers. A process of its own, because the test runner has the real db().
 * Prints one JSON object the tests of tests/import_sms_consent_test.php read.
 * Usage: php import_sms_consent_run.php <the site's country, an ISO code> [tax_exempt | erased]
 * With tax_exempt it runs import_tax_exempt_run.php on its tables instead,
 * with erased privacy_imports_run.php.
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
require_once(__DIR__ . '/contact_since_none.php');
define('ECOMMERCE', true);
define('PATH', '/');

// PHP 8.4 has a class of its own for SQLite, and 8.5 deprecates the method
// PDO had for it.
$own_class = class_exists('Pdo\\Sqlite');
$driver = $own_class ? 'Pdo\\Sqlite' : 'PDO';
$add_function = $own_class ? 'createFunction' : 'sqliteCreateFunction';
$pdo = new $driver('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->$add_function('UNIX_TIMESTAMP', 'time', 0);
$pdo->$add_function('NUMBER_BARE', function ($text) { return str_replace(pg_sms_number_separators(), '', (string) $text); }, 1);

foreach (array(
	'imports (id INTEGER PRIMARY KEY, kind, status)',
	'import_items (id INTEGER PRIMARY KEY, import_id INTEGER, kind, item_id INTEGER, source_key)',
	'contacts (id INTEGER PRIMARY KEY AUTOINCREMENT, first_name, last_name, email_address, company, business_address_1, business_address_2, business_city, business_state, business_country, business_zip_code, business_phone, mobile_phone, description, home_country, opt_in INTEGER, opt_in_unasked INTEGER, iys_sms_status, user, timestamp)',
	'consent_log (id INTEGER PRIMARY KEY, created_at INTEGER, person_token, user_id INTEGER, contact_id INTEGER, channel, purpose, status, source, ip, user_agent)',
	'orders (id INTEGER PRIMARY KEY, contact_id INTEGER, order_date INTEGER DEFAULT 0, type, status, billing_phone_number, billing_country, follows_kind TEXT DEFAULT \'\')',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}

// SQLite has no INSERT ... SET: the same row as columns and values. The
// values written here hold no comma. The REPLACE() of every separator of a
// number (pg_sms_number_sql()) is deeper than SQLite's parser goes.
function pg_test_statement($sql)
{
	$sql = str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql);
	$sql = (string) preg_replace("/(?:REPLACE\\()+([\\w.]+)(?:, '[^']*', ''\\))+/", 'NUMBER_BARE($1)', $sql);

	if (!preg_match('/^\s*(INSERT (?:OR IGNORE )?INTO \w+)\s+SET\s+(.*)$/s', $sql, $parts)) {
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

	$query = $pdo->prepare(pg_test_statement($sql));
	$query->execute(array_values($params));

	return $query;
}
function db($sql) { return db_q($sql); }
function db_items($sql) { return (strpos($sql, 'SHOW COLUMNS') === 0) ? array() : db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_q($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function insert_id() { global $pdo; return $pdo->lastInsertId(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) $text['vars']) as $i => $value) {
		$text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']);
	}

	return $text['string'];
}
function pg_format_number($number, $decimals) { return number_format($number, $decimals); }
function pg_schema_has($table, $column = '') { return true; }
function pg_audit_ready() { return ($GLOBALS['argv'][2] ?? '') === 'tax_exempt'; }
function pg_audit_created_rows($ids) { return array(); }
function pg_audit_record_many($action, $table, $rows) { }
function pg_import_column_lengths($rows) { return array(); }
function pg_contact_of_address($address) { return ($address === '') ? 0 : (int) db_value("SELECT id FROM contacts WHERE email_address = '" . e($address) . "' ORDER BY id LIMIT 1"); }
function pg_contact_import_joins_add($joins, $contact_id, $group_ids) { return $joins; }
function pg_contact_import_refuse_address($address, $contact_id, array $unaudited) { return array(); }
function pg_privacy_is_person_token($token) { return strpos((string) $token, 'token:') === 0; }
function pg_privacy_person_token($email) { return ((string) $email === '') ? '' : 'token:' . $email; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }

require_once(__DIR__ . '/contact_insert_stand_in.php');

// The functions of modules that need the whole site, taken out of them.
foreach (array(
	'includes/fn/consent.php' => array('pg_consent_category_letters'),
	'includes/fn/privacy.php' => array('pg_consent_contact_opt_in', 'pg_consent_log_purposes', 'pg_consent_log_purpose_valid', 'pg_consent_log_statuses', 'pg_consent_log_sources', 'pg_consent_log_source_valid', 'pg_consent_log_submission', 'pg_consent_log_row', 'pg_consent_log_ready', 'pg_consent_log_record', 'pg_consent_log_person_where', 'pg_consent_log_rows', 'pg_consent_log_current'),
	'includes/fn/core.php' => array('pg_csv_formula_starts', 'pg_csv_formula_unguard'),
	'includes/fn/list_paging.php' => array('pg_list_search_fold', 'pg_list_search_bare'),
) as $file => $names) {
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found);
		eval(str_replace(array('mysqli_insert_id(db::$con)', PG_TEST_CONTACT_NUMBER_LOAD), array('insert_id()', ''), $found[0]));
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/shopify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/wix.php');

// The writer takes the new row's id from SQLite, so it is loaded here, and
// the framework's own loading of it is left out.
eval('?>' . str_replace(array('mysqli_insert_id(db::$con)', PG_TEST_CONTACT_NUMBER_LOAD), array('insert_id()', ''), (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/import/write_contact.php')));
foreach (array('privacy_imports', 'import_check', 'importers') as $module) {
	eval('?>' . preg_replace('/^\s*require_once\((?:\$file|PG_FUNCTIONS_DIR \. \'\/includes\/(?:fn\/(?:importers|import_check|privacy_imports)|import\/write_contact)\.php\')\);$/m', '', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'))));
}

pg_sms_site_country((string) $argv[1]);
db("INSERT INTO imports VALUES (1, 'shopify', 'done'), (2, 'shopify', 'running'), (3, 'wix', 'running')");

// One row through the run's own step; $import_id 2 is the later upload.
function pg_test_import($row, $import_id = 1)
{
	$import = array('id' => $import_id, 'kind' => ($import_id === 3) ? 'wix' : 'shopify', 'user_id' => 1, 'mapping' => array());

	if ($import_id === 3) {
		$item = pg_import_wix_contact(array_keys($row), array_values($row), 2);

		foreach (array_filter(pg_import_wix_contact_guess(array_keys($row)), 'strlen') as $part => $column) {
			$import['mapping']['contact_' . $part] = $column;
		}
	} else {
		$item = pg_import_shopify_customer($row, 2);
	}

	return pg_import_write($import, pg_import_related_ids($import), $item);
}

function pg_test_row($id, $email, $phone, $sms, $country = '')
{
	$row = array('customer id' => "'" . $id, 'first name' => 'Ada', 'last name' => 'Test', 'email' => $email, 'accepts email marketing' => 'yes', 'default address country code' => $country, 'phone' => $phone);

	return ($sms === null) ? $row : $row + array('accepts sms marketing' => $sms);
}

function pg_test_log($contact_id)
{
	return array_map(function ($row) {
		return implode(' ', $row);
	}, db_items("SELECT channel, status, source FROM consent_log WHERE contact_id = '" . (int) $contact_id . "' ORDER BY id"));
}

// Another helper that works on the same tables and stubs.
if (($argv[2] ?? '') === 'tax_exempt') {
	require __DIR__ . '/import_tax_exempt_run.php';
	exit;
}

if (($argv[2] ?? '') === 'erased') {
	require __DIR__ . '/privacy_imports_run.php';
	exit;
}

// An answer the person gave on the site itself, the newest of theirs.
function pg_test_answer($contact_id, $email, $status)
{
	pg_consent_log_record(array('channel' => 'sms', 'purpose' => 'marketing', 'status' => $status, 'source' => 'account', 'email' => $email, 'contact_id' => $contact_id, 'ip' => '', 'user_agent' => ''));
}

$out = array();

// ---- What each cell writes, and what the campaign says of the number ----
$cells = array('yes' => 'yes', 'no' => 'no', 'empty' => '', 'other' => 'pending', 'none' => null);
$n = 0;

foreach ($cells as $name => $cell) {
	$n++;
	$made = pg_test_import(pg_test_row(100 + $n, $name . '@example.com', '+4479110001' . $n . $n, $cell, 'GB'));
	$out['cell'][$name] = array('log' => pg_test_log($made['id']), 'refusal' => pg_sms_marketing_permission('4479110001' . $n . $n), 'counted' => $made['counted']);
}

// ---- The spelling of the number ----
foreach (array(
	'british' => array("07911 000 201", 'GB', '447911000201'),
	'guarded' => array("'+447911000202", 'GB', '447911000202'),
	'american' => array('(415) 555-2671', 'US', '14155552671'),
	'turkish' => array('0532 000 00 03', 'TR', '905320000003'),
	'no_country' => array('07911 000 204', '', '447911000204'),
) as $name => $case) {
	$n++;
	$made = pg_test_import(pg_test_row(100 + $n, $name . '@example.com', $case[0], 'yes', $case[1]));
	$out['number'][$name] = array('refusal' => pg_sms_marketing_permission($case[2]), 'counted' => $made['counted']);
}

// ---- No number ----
$out['lost_yes'] = pg_test_import(pg_test_row(201, 'lostyes@example.com', '', 'yes', 'GB'));
$out['lost_no'] = pg_test_import(pg_test_row(202, 'lostno@example.com', '', 'no', 'GB'));
$out['lost_word'] = pg_test_import(pg_test_row(203, 'lostword@example.com', '12', 'yes', 'GB'));
$out['kept_no'] = pg_test_log(pg_test_import(pg_test_row(204, 'keptno@example.com', '12', 'no', 'GB'))['id']);
$out['lost_log'] = array_merge(pg_test_log($out['lost_yes']['id']), pg_test_log($out['lost_no']['id']), pg_test_log($out['lost_word']['id']));

// ---- Uploaded again ----
$first = pg_test_import(pg_test_row(301, 'again@example.com', '+447911000301', 'yes', 'GB'));
pg_test_import(pg_test_row(301, 'again@example.com', '+447911000301', 'yes', 'GB'), 2);
$out['again_yes'] = pg_test_log($first['id']);
$out['again_no'] = pg_test_import(pg_test_row(301, 'again@example.com', '+447911000301', 'no', 'GB'), 2)['reason'];
$out['again_no_refusal'] = pg_sms_marketing_permission('447911000301');
pg_test_answer($first['id'], 'again@example.com', 'granted');
pg_test_import(pg_test_row(301, 'again@example.com', '+447911000301', 'no', 'GB'), 2);
$out['again_no_after_a_new_yes'] = pg_sms_marketing_permission('447911000301');

// ---- A no given here, then the old shop's yes ----
$here = pg_test_import(pg_test_row(302, 'here@example.com', '+447911000302', 'yes', 'GB'));
pg_test_answer($here['id'], 'here@example.com', 'refused');
pg_test_import(pg_test_row(302, 'here@example.com', '+447911000302', 'yes', 'GB'), 2);
$out['here_no'] = pg_sms_marketing_permission('447911000302');
db("DELETE FROM contacts WHERE id = '" . (int) $here['id'] . "'");
db("DELETE FROM import_items WHERE item_id = '" . (int) $here['id'] . "'");
$out['here_no_new_contact'] = pg_test_import(pg_test_row(302, 'here@example.com', '+447911000302', 'yes', 'GB'), 2);
$out['here_no_new_contact_refusal'] = pg_sms_marketing_permission('447911000302');

// The number of another contact who refused.
$other = pg_test_import(pg_test_row(303, 'refuser@example.com', '+447911000303', 'no', 'GB'));
pg_test_import(pg_test_row(304, 'partner@example.com', '07911 000303', 'yes', 'GB'));
$out['other_no'] = pg_sms_marketing_permission('447911000303');

// ---- A contact without an address ----
$bare = pg_test_import(pg_test_row(305, '', '+447911000305', 'yes', 'GB'));
$out['bare_yes'] = pg_sms_marketing_permission('447911000305');
pg_test_import(pg_test_row(305, '', '+447911000399', 'no', 'GB'), 2);
$out['bare_other_number'] = pg_sms_marketing_permission('447911000305');
pg_test_import(pg_test_row(305, '', '07911 000305', 'no', 'GB'), 2);
$out['bare_no'] = pg_sms_marketing_permission('447911000305');

// ---- A contact of the site that no import made ----
db("INSERT INTO contacts (id, first_name, email_address, mobile_phone, business_country, home_country, opt_in, iys_sms_status) VALUES (900, 'Own', 'own@example.com', '+447911000900', 'GB', '', 1, '')");
pg_test_answer(900, 'own@example.com', 'granted');
pg_test_import(pg_test_row(306, 'own@example.com', '', 'no', 'GB'), 2);
$out['own_no_number'] = pg_sms_marketing_permission('447911000900');
pg_test_import(pg_test_row(306, 'own@example.com', '+447911000900', 'no', 'GB'), 2);
$out['own_no'] = pg_sms_marketing_permission('447911000900');

// ---- Wix ----
foreach (array('Subscribed' => '447911000401', 'Unsubscribed' => '447911000402', 'Never subscribed' => '447911000403') as $status => $number) {
	$made = pg_test_import(array('First Name' => 'Ada', 'Email 1' => $number . '@example.com', 'Phone 1' => '+' . $number, 'Labels' => '', 'Email subscriber status' => 'Subscribed', 'SMS subscriber status' => $status), 3);
	$out['wix'][$status] = pg_test_log($made['id']);
}

// ---- The report ----
$report = array('lines' => array(), 'more' => 0);
$out['report_none'] = pg_import_report_counted(pg_import_report_count($report, ''));
foreach (array('sms_yes_lost', 'sms_no_lost', 'sms_no_lost') as $what) {
	$report = pg_import_report_count($report, $what);
}
$out['report'] = pg_import_report_counted(json_decode((string) json_encode($report), true));

echo json_encode($out);
