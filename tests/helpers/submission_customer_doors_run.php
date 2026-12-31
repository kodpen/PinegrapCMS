<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Makes one submission of a form through a door that names its customer - the
 * box of Add a submission, the external API, a proposed record change - with
 * the product's own check, tie and write against a small SQLite database, and
 * prints what came of it as JSON. A process of its own, because the test
 * runner has the real db().
 * Usage: php submission_customer_doors_run.php <json: door (panel, api or
 * workspace), contact_id, address, user, and optionally author, scopes, dry,
 * complete, fields, merged (contact id => the one it went into)>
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
require(__DIR__ . '/contact_since_none.php');

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$pg_doors = json_decode((string) $argv[1], true) + array('author' => 0, 'scopes' => array('forms:write', 'customers:read'), 'dry' => false, 'complete' => true, 'merged' => array());
$pg_doors_events = $pg_doors_mails = $pg_doors_asked = array();

require_once(__DIR__ . '/sqlite.php');
$pg_doors_db = pg_test_sqlite();
pg_test_sqlite_function($pg_doors_db, 'UNIX_TIMESTAMP', function () { return 500; }, 0);
$pg_doors_db->exec("CREATE TABLE user (user_id INTEGER, user_username TEXT, user_role INTEGER, user_manage_forms TEXT, user_contact INTEGER);
	CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT, first_name TEXT, last_name TEXT, company TEXT, business_country TEXT, mobile_phone TEXT, home_phone TEXT, business_phone TEXT, home_city TEXT, business_city TEXT, opt_in INTEGER DEFAULT 1);
	CREATE TABLE contacts_contact_groups_xref (contact_id INTEGER, contact_group_id INTEGER);
	CREATE TABLE users_contact_groups_xref (user_id INTEGER, contact_group_id INTEGER);
	CREATE TABLE contact_groups (id INTEGER, name TEXT, kind TEXT);
	CREATE TABLE page (page_id INTEGER, page_name TEXT, page_folder INTEGER);
	CREATE TABLE custom_form_pages (page_id INTEGER, form_name TEXT, enabled INTEGER, contact_group_id INTEGER, double_opt_in INTEGER);
	CREATE TABLE form_fields (id INTEGER, page_id INTEGER, name TEXT, label TEXT, type TEXT, contact_field TEXT, multiple INTEGER DEFAULT 0, required INTEGER DEFAULT 0, office_use_only INTEGER DEFAULT 0);
	CREATE TABLE form_field_options (id INTEGER, page_id INTEGER, form_field_id INTEGER, value TEXT, sort_order INTEGER DEFAULT 0);
	CREATE TABLE forms (id INTEGER PRIMARY KEY, page_id INTEGER, complete INTEGER, user_id INTEGER, reference_code TEXT, submitted_timestamp INTEGER, last_modified_user_id INTEGER, last_modified_timestamp INTEGER, contact_id INTEGER DEFAULT 0, ip_address INTEGER DEFAULT 0);
	CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INTEGER, form_field_id INTEGER, data TEXT, name TEXT, file_id INTEGER DEFAULT 0);
	INSERT INTO user VALUES (1, 'manager', 2, 'no', 0), (2, 'colleague', 2, 'no', 0), (3, 'customer', 3, 'no', 30), (5, 'grouped', 3, 'yes', 0), (6, 'forms-only', 3, 'yes', 0);
	INSERT INTO contacts (id, email_address, first_name) VALUES (30, 'c@example.com', 'Ada'), (31, 'c@example.com', 'Ben'), (32, 'other@example.com', 'Cem');
	INSERT INTO contact_groups VALUES (8, 'Mine', 'hand');
	INSERT INTO contacts_contact_groups_xref VALUES (30, 8), (32, 8);
	INSERT INTO users_contact_groups_xref VALUES (5, 8);
	CREATE TABLE aclfolder (aclfolder_user INTEGER, aclfolder_folder INTEGER, aclfolder_rights INTEGER, expiration_date TEXT);
	CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER);
	CREATE TABLE audit_log (id INTEGER PRIMARY KEY, entity_type TEXT, entity_id INTEGER, action TEXT, after_json TEXT, request_id TEXT, label TEXT, created_at INTEGER);
	INSERT INTO aclfolder VALUES (5, 1, 2, '0000-00-00'), (6, 1, 2, '0000-00-00');
	INSERT INTO folder VALUES (1, 0);
	INSERT INTO page VALUES (7, 'repair', 1);
	INSERT INTO custom_form_pages VALUES (7, 'Repair request', 1, 0, 0)");

$pg_doors_fields = $pg_doors['fields'] ?? array(array('name' => 'topic'), array('name' => 'email', 'type' => 'email address', 'contact_field' => 'email_address'));

foreach ($pg_doors_fields as $pg_doors_i => $pg_doors_field) {
	$pg_doors_db->prepare('INSERT INTO form_fields (id, page_id, name, label, type, contact_field) VALUES (?, 7, ?, ?, ?, ?)')->execute(array(
		$pg_doors_i + 1, $pg_doors_field['name'], $pg_doors_field['name'], $pg_doors_field['type'] ?? 'text box', $pg_doors_field['contact_field'] ?? ''));
}

// SQLite has no BINARY type; a BLOB compares byte by byte as it does.
function doors_sql($sql) { return str_ireplace(array('AS BINARY', 'TRUE = FALSE'), array('AS BLOB', '1 = 0'), $sql); }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function db($sql) { global $pg_doors_db; return $pg_doors_db->query(doors_sql($sql)); }
function db_q($sql, $values = array()) { global $pg_doors_db; $query = $pg_doors_db->prepare(doors_sql($sql)); $query->execute($values); return $query; }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function doors_rows($result) { return count($result->fetchAll()); }
function doors_assoc($result) { $row = $result->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function doors_row($result) { return $result->fetch(PDO::FETCH_NUM); }
function doors_insert_id() { global $pg_doors_db; return (int) $pg_doors_db->lastInsertId(); }
function output_error($message) { doors_end(array('error' => $message)); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }

function lang($text)
{
	return is_array($text) ? str_replace(array('{var:1}', '{var:2}', '{var:3}'), array_pad((array) $text['vars'], 3, ''), $text['string']) : $text;
}

// The answers and the refusals of the box, as the screen's form holds them.
class liveform
{
	public $values = array();
	public $errors = array();

	public function __construct($name = '', $id = 0) { }
	public function remove_form() { }
	public function assign_field_value($name, $value) { $this->values[$name] = $value; }
	public function get_field_value($name) { return $this->values[$name] ?? ''; }
	public function mark_error($name, $error = '') { $this->errors[$name] = $error; }
	public function field_error_texts() { return $this->errors; }
}

// What stands beside the customer: the answers' own checks, the API's frame,
// the folder rights. The writes and what is sent are kept for the test.
function pg_submitted_form_fields($page_id) { return db_items("SELECT * FROM form_fields WHERE page_id = '" . (int) $page_id . "' ORDER BY id"); }
function pg_submitted_form_create_check($liveform, $fields, $page_id, $complete, $office, $pretty, $files) { }
function pg_submitted_form_field_writable($field, $office) { return true; }
function pg_submitted_form_save_value($liveform, $form_id, $field) { db_q('INSERT INTO form_data (form_id, form_field_id, data, name) VALUES (?, ?, ?, ?)', array($form_id, $field['id'], (string) $liveform->get_field_value($field['id']), $field['name'])); }
function pg_page_person_edit_access($page_id, $page_folder, $user_id, $role) { return ($role < 3) || pg_folder_edit_access($page_folder, $user_id, $role); }
function pg_folder_hidden($id, $person = null) { return false; }
function pg_audit($action, $type, $id, $before, $after, $label = '') { return (bool) db_q('INSERT INTO audit_log (entity_type, entity_id, action, label) VALUES (?, ?, ?, ?)', array($type, $id, $action, $label)); }
function pg_form_page_sql($alias = 'page') { return '1 = 1'; }
function generate_form_reference_code() { return 'ABC123'; }
function check_if_pretty_urls_are_enabled($page_id) { return false; }
function pg_record_revisions_forget($id) { }
function pg_application_entry_record($page_id, $form_id) { }
function pg_volunteer_application_record($page_id, $form_id, $contact_id, $programmes = null) { }
function pg_cf_quiz_rescore($form_id) { }
function pg_tr_records_saved($page_id, $user_id) { }
function pg_coll_field_kinds($page_id) { return array(); }
function pg_audience_hand_sql($column = 'kind') { return $column . " = 'hand'"; }
function pg_user_enabled_sql($alias = '') { return ''; }
function pg_person_name($first, $last, $country = '') { return trim($first . ' ' . $last); }
function pg_schema_has($table, $column = '') { return false; }
function pg_lead_tie($kind, $contact_id, $id) { global $pg_doors_events; $pg_doors_events[] = array('lead'); }
function pg_lead_became($kind, $contact_id, $id) { global $pg_doors_events; $pg_doors_events[] = array('lead'); }
function pg_row_own_name($name, $id) { return $name; }
function pg_audit_ready() { return true; }
function log_activity($text, $user = '') { }
function ws_change_log($text) { }
function ws_ai_agenda_form_answers_refusal($fields, $answers, $complete) { return ''; }
function ws_ai_agenda_form_rows_refusal($fields, $answers, $kinds, $refuse) { return ''; }
function pg_announce($event, $data = array(), $options = array()) { global $pg_doors_events; $pg_doors_events[] = array($event, $data, !isset($options['listeners']) || $options['listeners']); }

// The sender's copy asks for the address as mail.php and form_mails.php do.
function pg_send_custom_form_notifications($page_id, $form_id, $contact_id)
{
	global $pg_doors_mails;
	$pg_doors_mails[] = array('contact_id' => (int) $contact_id, 'address' => pg_submission_customer_address($form_id));
}

function api_current_app() { global $pg_doors; return array('name' => 'App', 'api_key' => 'k', 'owner' => $pg_doors['user'] + array('username' => 'owner')); }
function api_form_owner_filter($owner, $column) { return ''; }
function api_row($sql) { return db_item($sql); }
function api_exec($sql) { return db($sql); }
function api_form_answer_choices($id, $fields, $items) { return array(); }
function api_form_upload_files_check($uploads, $fields, $owner, $form_id, $kinds) { return array(); }
function api_form_rows_refusal($answers, $names, $id, $form_id, $owner) { return ''; }
function api_form_submission_owned($form_id, $id, $owner) { return db_item("SELECT * FROM forms WHERE id = '" . (int) $id . "'"); }
function api_form_submission_values($ids) { return array(); }
function api_form_submission_values_out($row, $values, $single, $owner) { return $values; }
function api_form_submission_present($row, $values) { return array('id' => (int) $row['id'], 'contact_id' => ((int) $row['contact_id'] > 0) ? (int) $row['contact_id'] : null); }
function api_form_sender_left_present($left, $may) { return array(); }
function api_require_scope($scope) { global $pg_doors; if (!in_array($scope, $pg_doors['scopes'], true)) { doors_end(array('error' => $scope, 'field' => 'scope', 'status' => 403)); } }
function api_fail($status, $code, $message) { doors_end(array('error' => $message, 'status' => $status)); }
function api_fail_not_found($what) { doors_end(array('error' => $what, 'status' => 404)); }
function api_fail_validation($message, $field = '') { doors_end(array('error' => $message, 'field' => $field, 'status' => 422)); }
function api_dry_run_stop($verb, $what, $detail) { global $pg_doors; if ($pg_doors['dry']) { doors_end(array('would' => $detail)); } }
function api_ok($data, $status = 200) { doors_end(array('answer' => $data, 'status' => $status)); }

function api_form_submission_answers($items, $fields, $choices, $site, &$uploads, &$removed)
{
	$by_name = array_column($fields, 'id', 'name');
	$out = array();

	foreach ($items as $item) {
		$out[(int) $by_name[$item['name']]] = $item['value'];
	}

	return $out;
}

/** The outcome, with the database as it stands, and out. */
function doors_end($out)
{
	global $pg_doors_events, $pg_doors_mails;

	$rows = array_map(function ($row) {
		return array('user_id' => (int) $row['user_id'], 'contact_id' => (int) $row['contact_id'], 'last' => (int) $row['last_modified_user_id'], 'complete' => (int) $row['complete']);
	}, db_items('SELECT * FROM forms ORDER BY id'));
	$list = function ($user_id, $proven) {
		return count(db_values('SELECT id FROM forms WHERE ' . pg_submission_customer_account_sql($user_id, $proven, ($proven === '') ? array() : array(30, 31))));
	};

	echo json_encode($out + array(
		'forms'     => $rows,
		'answers'   => db_values('SELECT data FROM form_data ORDER BY id'),
		'contacts'  => (int) db_value('SELECT COUNT(*) FROM contacts'),
		'groups'    => (int) db_value('SELECT COUNT(*) FROM contacts_contact_groups_xref'),
		'events'    => $pg_doors_events,
		'mails'     => $pg_doors_mails,
		'customer'  => $list(3, 'c@example.com'),
		'unproven'  => $list(3, ''),
		'manager'   => $list(1, ''),
		'colleague' => $list(2, ''),
	));
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_subscription.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_picture.php');

// The doors, the write and the contact rights, out of the files they are in.
foreach (array(
	'includes/fn/auth.php' => array('pg_contact_group_rights_kept', 'pg_contact_group_rights_drop', 'pg_contact_group_rights_of', 'pg_can_open_contact', 'validate_contact_access', 'validate_contacts_access', 'validate_contact_group_access'),
	'includes/fn/forms.php' => array('validate_email_address', 'pg_viewer_email_match_sql'),
	'includes/fn/submitted_form_writes.php' => array('pg_submitted_form_create', 'pg_submitted_form_typed_announce'),
	'includes/api/resources/forms.php' => array('api_form_author_is_staff', 'api_form_submission_create'),
	'includes/workspace/ai_agenda_kinds.php' => array('ws_ai_agenda_form_page', 'ws_ai_agenda_form_name', 'ws_ai_agenda_form_customer', 'ws_ai_agenda_form_check', 'ws_ai_agenda_form_write'),
) as $pg_doors_file => $pg_doors_names) {
	$pg_doors_source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $pg_doors_file));

	foreach ($pg_doors_names as $pg_doors_name) {
		preg_match('/^function &?' . $pg_doors_name . '\(.*?^}/ms', $pg_doors_source, $pg_doors_found);
		eval(str_replace(
			array('mysqli_fetch_assoc(', 'mysqli_fetch_row(', 'mysqli_num_rows(', 'mysqli_insert_id(db::$con)',
				"require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');", "include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');"),
			array('doors_assoc(', 'doors_row(', 'doors_rows(', 'doors_insert_id()', '', ''),
			$pg_doors_found[0]));
	}
}

function ws_ai_agenda_form_load() { }

// Contacts merged away since, each into the one that stayed.
foreach ($pg_doors['merged'] as $pg_doors_gone => $pg_doors_stayed) {
	db_q('INSERT INTO audit_log (entity_type, entity_id, action, after_json, request_id) VALUES (?, ?, ?, ?, ?)', array('contact', $pg_doors_gone, 'delete', '', 'r1'));
	db_q('INSERT INTO audit_log (entity_type, entity_id, action, after_json, request_id) VALUES (?, ?, ?, ?, ?)', array('contact', $pg_doors_stayed, 'merge', json_encode(array('merged_ids' => (string) $pg_doors_gone)), 'r1'));
	db('DELETE FROM contacts WHERE id = ' . (int) $pg_doors_gone);
}

$pg_doors_answers = array('topic' => 'Broken', 'email' => $pg_doors['address']);
$pg_doors_answers = array_intersect_key($pg_doors_answers, array_flip(array_column($pg_doors_fields, 'name')));
$pg_doors_named = ($pg_doors['contact_id'] === null) ? array() : array('contact_id' => $pg_doors['contact_id']);

if ($pg_doors['door'] === 'api') {
	$pg_doors_values = array();

	foreach ($pg_doors_answers as $pg_doors_name => $pg_doors_value) {
		$pg_doors_values[] = array('name' => $pg_doors_name, 'value' => $pg_doors_value);
	}

	api_form_submission_create(array('id' => 7, 'values' => $pg_doors_values, 'complete' => $pg_doors['complete'], 'send_notifications' => true)
		+ $pg_doors_named + (($pg_doors['author'] > 0) ? array('author_user_id' => $pg_doors['author']) : array()));
}

if ($pg_doors['door'] === 'workspace') {
	$pg_doors_viewer = array('id' => $pg_doors['user']['id'], 'role' => $pg_doors['user']['role'], 'contacts' => ($pg_doors['user']['role'] < 3) || $pg_doors['user']['manage_contacts']);
	$pg_doors_values = array('form_id' => 7, 'answers' => $pg_doors_answers, 'complete' => $pg_doors['complete']) + $pg_doors_named;
	$pg_doors_checked = ws_ai_agenda_form_check($pg_doors_viewer, 'create', null, $pg_doors_values);

	if ($pg_doors_checked !== '') {
		// The write meets the same refusal by itself.
		$pg_doors_done = ws_ai_agenda_form_write($pg_doors_viewer, 'create', null, $pg_doors_values);
		doors_end(array('error' => $pg_doors_checked, 'again' => $pg_doors_done['error']));
	}

	doors_end(ws_ai_agenda_form_write($pg_doors_viewer, 'create', null, $pg_doors_values));
}

// Add a submission: the choice of the box, then the save.
$pg_doors_fields = pg_submitted_form_fields(7);
$pg_doors_live = new liveform();

foreach ($pg_doors_fields as $pg_doors_field) {
	$pg_doors_live->assign_field_value($pg_doors_field['id'], $pg_doors_answers[$pg_doors_field['name']] ?? '');
}

$pg_doors_live->assign_field_value('customer', (string) $pg_doors['contact_id']);
$pg_doors_live->assign_field_value('customer_address', $pg_doors['address']);
$pg_doors_customer = pg_submission_customer_check($pg_doors_live, $pg_doors['user'], 7, $pg_doors_fields);

if ($pg_doors_live->errors) {
	doors_end(array('error' => reset($pg_doors_live->errors)));
}

$pg_doors_made = pg_submitted_form_create($pg_doors_live, $pg_doors_fields, 7, $pg_doors['complete'], $pg_doors['user']['id'], true, false, array(), true, $pg_doors_customer);
pg_submitted_form_typed_announce(7, $pg_doors_made['id'], 'Repair request', $pg_doors_made['reference_code'], $pg_doors['complete'], true, $pg_doors_made['contact_id']);
doors_end(array('id' => $pg_doors_made['id']));
