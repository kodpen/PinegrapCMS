<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs product functions that write or read contacts.opt_in against a small
 * contacts table in SQLite and prints the table and the answers as JSON. A
 * process of its own, because the test runner has the real db().
 * Usage: php contact_unasked_run.php <json: ready, contacts, calls>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pg_unasked_input = json_decode((string) $argv[1], true);

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

require_once(__DIR__ . '/sqlite.php');
$pg_unasked_db = pg_test_sqlite();
pg_test_sqlite_function($pg_unasked_db, 'UNIX_TIMESTAMP', function () { return 500; }, 0);
pg_test_sqlite_function($pg_unasked_db, 'IF', function ($is, $then, $else) { return $is ? $then : $else; }, 3);
$pg_unasked_db->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT, opt_in INT NOT NULL DEFAULT 1, user INT DEFAULT 0, timestamp INT DEFAULT 0'
	. ', ' . implode(' TEXT, ', array('first_name', 'last_name', 'company', 'business_address_1', 'business_address_2', 'business_city', 'business_state', 'business_country', 'business_zip_code', 'business_phone', 'mobile_phone', 'description')) . ' TEXT'
	. ($pg_unasked_input['ready'] ? ', opt_in_unasked INT NOT NULL DEFAULT 0' : '') . ')');
$pg_unasked_db->exec('CREATE TABLE user (user_id INT, user_contact INT, user_email TEXT)');
$pg_unasked_db->exec('CREATE TABLE contact_groups (id INT, email_subscription INT)');
$pg_unasked_db->exec('INSERT INTO contact_groups VALUES (5, 0), (6, 1)');
$pg_unasked_db->exec('CREATE TABLE contacts_contact_groups_xref (contact_id INT, contact_group_id INT)');
$pg_unasked_db->exec('CREATE TABLE opt_in (contact_id INT, contact_group_id INT, opt_in INT)');

// SQLite has no INSERT ... SET: the same row as columns and values. The
// values written here hold no comma.
function insert_columns($sql)
{
	if (!preg_match('/^\s*INSERT INTO (\w+)\s+SET\s+(.*)$/s', $sql, $parts)) {
		return $sql;
	}

	$columns = array();

	foreach (explode(',', $parts[2]) as $pair) {
		list($column, $value) = explode('=', $pair, 2);
		$columns[trim($column)] = trim($value);
	}

	return 'INSERT INTO ' . $parts[1] . ' (' . implode(', ', array_keys($columns)) . ') VALUES (' . implode(', ', $columns) . ')';
}

function e($value) { return str_replace("'", "''", (string) $value); }
function db($sql) { global $pg_unasked_db; return $pg_unasked_db->query(insert_columns($sql)); }
function db_q($sql, $params = array()) { global $pg_unasked_db; $query = $pg_unasked_db->prepare(insert_columns($sql)); $query->execute($params); return $query; }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function fetch($result) { $row = $result->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function insert_id() { global $pg_unasked_db; return $pg_unasked_db->lastInsertId(); }
function output_error($message) { exit($message); }
function pg_schema_has($table, $column = '') { global $pg_unasked_input; return ($table === 'contacts') && ($column === 'opt_in_unasked') && $pg_unasked_input['ready']; }
function pg_audit_ready() { return false; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }
function pg_privacy_person_token($email) { return ''; }
function pg_audit_fetch_by($table, $column, $value) { return array(4 => array(), 9 => array()); }
function pg_audit_fetch_many($table, $ids) { return array(); }
function pg_session_signed_in() { return false; }
function pg_audit_record($action, $table, $id) { }
function pg_audit_record_many($action, $table, $rows) { }
function pg_audit_site_record_many($action, $table, $rows) { }
function pg_consent_log_answers($person, $answers, $source) { }
function pg_consent_log_ready() { return false; }
function pg_contact_of_address($address) { return 0; }
function api_exec($sql) { return db($sql); }
function escape($value) { return e($value); }

// What POST /customers and the shop import call around their writes. The
// consent log's rows and the API's answer are kept for the test.
function api_insert_id() { return insert_id(); }
function api_row($sql) { return db_item($sql); }
function api_current_app() { return array('name' => 'App', 'api_key' => 'k', 'owner' => array('id' => 1, 'role' => 0, 'username' => 'admin')); }
function api_customer_create_group_or_fail($owner, $sent) { return ((int) $sent > 0) ? db_item("SELECT id, 'List' AS name, email_subscription FROM contact_groups WHERE id = " . (int) $sent) : null; }
function api_customer_select() { return "SELECT * FROM contacts"; }
function api_customer_present($row) { return $row; }
function api_customer_exemptions_sent($params) { return null; }
function api_customer_rows_exemptions(array $rows) { return $rows; }
function api_dry_run_stop($verb, $object, $detail) { }
function api_ok($data, $status = 200) { global $pg_unasked_answer; $pg_unasked_answer = $data; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function log_activity($text, $user = '') { }
function pg_announce($event, $data, $options = array()) { }
function pg_announce_contact_group_members($group_id, $added, $removed, $name = '') { }
function pg_audit_created_rows($ids) { return array(); }
function pg_audit_actor() { return array('source' => ''); }
function ws_contact_opt_in_logged_back($plan) { }
function pg_consent_log_record($event) { global $pg_unasked_log; $pg_unasked_log[] = $event['status'] . ' ' . $event['email']; return 1; }
function pg_import_contact_lengths() { return array(); }
function pg_import_contact_joins_hold($contact_id, array $group_ids) { }

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/marketing_refusal.php');

// The other writers, out of the modules they are in.
foreach (array(
	'includes/fn/privacy.php' => array('pg_consent_contact_opt_in'),
	'includes/fn/core.php' => array('pg_csv_formula_starts', 'pg_csv_formula_unguard'),
	'includes/fn/list_paging.php' => array('pg_list_search_fold', 'pg_list_search_bare'),
	'includes/fn/contact_import.php' => array('pg_contact_import_refuse_address'),
	'includes/fn/mail_bounces.php' => array('pg_mail_bounce_withdraw_consent'),
	'includes/fn/mailchimp_opt_out.php' => array('pg_mailchimp_opt_out_query'),
	'includes/fn/custom_form.php' => array('pg_cf_group_is_list', 'pg_cf_new_contact_opt_in_sql', 'pg_cf_new_contact_keeps_opt_out', 'pg_cf_new_contact_keep_opt_out'),
	'includes/forms/contact_form.php' => array('pg_contact_form_sync_opt_in'),
	'includes/api/resources/customers.php' => array('api_customer_sync_opt_in', 'api_customer_log_opt_in', 'api_customer_opt_in_sent', 'api_customer_writable', 'api_customer_set_clauses', 'api_customers_create'),
	'includes/fn/contacts.php' => array('pg_contact_import_list_opt_outs', 'pg_contact_import_keep_list_opt_outs'),
	'includes/import/write_contact.php' => array('pg_import_contact_columns', 'pg_import_contact_values', 'pg_import_contact_pairs', 'pg_import_contact_from_columns', 'pg_import_contact_subscribed', 'pg_import_contact_unsubscribed', 'pg_import_contact_sms_record', 'pg_import_precheck_contact', 'pg_import_write_contact'),
	'includes/fn/email_campaign_create.php' => array('pg_email_campaign_find_recipients', 'pg_email_campaign_pick_recipients'),
	'includes/workspace/changes.php' => array('ws_change_contact_address_kept'),
	'includes/workspace/contact_opt_in_undo.php' => array('ws_contact_opt_in_set_sql', 'ws_contact_opt_in_others_back'),
) as $pg_unasked_file => $pg_unasked_names) {
	$pg_unasked_source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $pg_unasked_file));

	foreach ($pg_unasked_names as $pg_unasked_name) {
		preg_match('/^function ' . $pg_unasked_name . '\(.*?^}/ms', $pg_unasked_source, $pg_unasked_found);
		eval(str_replace(array('mysqli_fetch_assoc(', 'mysqli_insert_id(db::$con)'), array('fetch(', 'insert_id()'), $pg_unasked_found[0]));
	}
}

require(PG_FUNCTIONS_DIR . '/includes/import/shopify.php');
require(PG_FUNCTIONS_DIR . '/includes/import/squarespace.php');
require(PG_FUNCTIONS_DIR . '/includes/import/wix.php');

function validate_email_address($email) { return (bool) filter_var($email, FILTER_VALIDATE_EMAIL); }
function pg_mail_bounce_spellings($key) { return array($key); }
function pg_mail_bounce_in_list($addresses) { return "'" . implode("', '", array_map('e', $addresses)) . "'"; }

// A contact made as a sign-up, a checkout or a panel form makes it.
function make($id, $email, $asked, $answer)
{
	db("INSERT INTO contacts (id, email_address) VALUES (" . (int) $id . ", '" . e($email) . "')");
	db("UPDATE contacts SET " . pg_contact_opt_in_sql($asked, true, $answer) . " WHERE id = " . (int) $id);
}

// A contact written by a door that starts at the column's 1.
function arrive($id, $email)
{
	db("INSERT INTO contacts (id, email_address, opt_in) VALUES (" . (int) $id . ", '" . e($email) . "', 1)");

	return pg_email_keep_opt_out($id, $email);
}

// A contact a custom form makes: the row, the form's fields over it, then the
// opt-out of the address.
function form_contact($id, $email, $group_id, $fields = '', $asked = false)
{
	db("INSERT INTO contacts SET id = " . (int) $id . ", " . pg_cf_new_contact_opt_in_sql($group_id));
	db("UPDATE contacts SET " . $fields . "email_address = '" . e($email) . "' WHERE id = " . (int) $id);

	return pg_cf_new_contact_keep_opt_out($id, $asked, $group_id);
}

// POST /customers: the opt-in it answers with, and the new contact's own
// rows for the groups' lists.
function api_create($params)
{
	global $pg_unasked_answer;

	api_customers_create($params);

	return array((int) $pg_unasked_answer['opt_in'], array_map('strval', array_column(db_items("SELECT opt_in FROM opt_in WHERE contact_id = " . (int) $pg_unasked_answer['id']), 'opt_in')));
}

function leave_list($contact_id, $group_id)
{
	db("INSERT INTO opt_in (contact_id, contact_group_id, opt_in) VALUES (" . (int) $contact_id . ", " . (int) $group_id . ", 0)");
}

// A row of a shop's customers file, by its headings, through the shop's
// reader and the contact writer; the consent log rows it wrote.
function import_row($shop, $row, $mapping = array())
{
	global $pg_unasked_log;

	$pg_unasked_log = array();
	$item = ($shop === 'wix') ? pg_import_wix_contact(array_keys($row), array_values($row), 2) : call_user_func('pg_import_' . $shop . '_customer', $row, 2);
	pg_import_write_contact($item, array('user_id' => 1, 'mapping' => $mapping));

	return $pg_unasked_log;
}

function undo($plan, $id)
{
	db("UPDATE contacts SET " . ws_contact_opt_in_set_sql($plan) . " WHERE id = " . (int) $id);
}

function rows($sql_from) { return db_items($sql_from()); }

foreach ($pg_unasked_input['contacts'] as $pg_unasked_row) {
	db("INSERT INTO contacts (" . implode(', ', array_keys($pg_unasked_row)) . ") VALUES ('" . implode("', '", array_map('e', $pg_unasked_row)) . "')");
}

$pg_unasked_answers = array();

foreach ($pg_unasked_input['calls'] as $pg_unasked_call) {
	$pg_unasked_answers[] = call_user_func_array($pg_unasked_call[0], array_slice($pg_unasked_call, 1));
}

$pg_unasked_table = array();

foreach (db_items("SELECT * FROM contacts ORDER BY id") as $pg_unasked_row) {
	$pg_unasked_table[(int) $pg_unasked_row['id']] = (int) $pg_unasked_row['opt_in'] . (((int) ($pg_unasked_row['opt_in_unasked'] ?? 0) === 1) ? ' unasked' : '');
}

echo json_encode(array('answers' => $pg_unasked_answers, 'contacts' => $pg_unasked_table));
