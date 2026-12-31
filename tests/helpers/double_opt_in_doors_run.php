<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends one form through a door with the product's own contact part, then
 * presses the button of the mailed link when asked to, against a small SQLite
 * database, and prints the contact as it stands after each and what was
 * announced, logged and mailed in between as JSON. A process of its own,
 * because the test runner has the real db().
 * Usage: php double_opt_in_doors_run.php <json: door (send, fee or staff),
 * double, group, refused, contact, holds, other, groups,
 * membership, fail, field (the form's opt_in field: asked, value, staff),
 * refuse (a refusal this many seconds after the send), refuse_by (its contact,
 * source, account), quiz_failed (the form's
 * quiz was not passed), hold (the address has used up its day),
 * twice (the button is pressed once more, or the payment recorded once more),
 * left (the member left the list), again (the form is sent once more),
 * refused_unpaid (a refusal of the address before the payment: contact, source,
 * account)>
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
define('MEMBERSHIP_CONTACT_GROUP_ID', 6);

// A write failing on purpose is logged by the product; only the JSON is read.
ini_set('error_log', (DIRECTORY_SEPARATOR === '\\') ? 'NUL' : '/dev/null');

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$pg_dd = json_decode((string) $argv[1], true) + array('door' => 'send', 'double' => 1, 'group' => 6, 'refused' => false, 'contact' => 0, 'groups' => array(), 'membership' => 0, 'fail' => 0, 'other' => false, 'field' => null, 'refuse' => 0, 'refuse_by' => array('own', 'account', 0), 'quiz_failed' => false, 'hold' => false, 'twice' => 0, 'left' => false, 'again' => 0, 'refused_unpaid' => false);
$pg_dd_trace = array();

$pg_dd_db = new PDO('sqlite::memory:');
$pg_dd_db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_dd_db->sqliteCreateFunction('UNIX_TIMESTAMP', function () { return 500; }, 0);
$pg_dd_db->exec("CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT DEFAULT '', first_name TEXT DEFAULT '', description TEXT DEFAULT '', opt_in INTEGER NOT NULL DEFAULT 1, opt_in_unasked INTEGER NOT NULL DEFAULT 0, mobile_phone TEXT DEFAULT '', home_country TEXT DEFAULT '', business_country TEXT DEFAULT '', member_id TEXT DEFAULT '', expiration_date TEXT DEFAULT '', user INTEGER DEFAULT 0, timestamp INTEGER DEFAULT 0);
	CREATE TABLE contact_groups (id INTEGER, name TEXT, email_subscription INTEGER, kind TEXT DEFAULT 'static');
	INSERT INTO contact_groups (id, name, email_subscription) VALUES (5, 'Guests', 0), (6, 'News', 1);
	CREATE TABLE contacts_contact_groups_xref (contact_id INTEGER, contact_group_id INTEGER);
	CREATE TABLE opt_in (contact_id INTEGER, contact_group_id INTEGER, opt_in INTEGER);
	CREATE TABLE consent_log (id INTEGER PRIMARY KEY, contact_id INTEGER, person_token TEXT DEFAULT '', user_id INTEGER DEFAULT 0, source TEXT DEFAULT '', channel TEXT, purpose TEXT, status TEXT, created_at INTEGER);
	CREATE TABLE user (user_id INTEGER, user_contact INTEGER, user_home TEXT, user_email TEXT, user_email_verified_at INTEGER);
	INSERT INTO user (user_id, user_contact, user_email, user_email_verified_at) VALUES (8, 70, 'ada@example.com', 400), (9, 70, 'ada@example.com', 0), (10, 70, 'else@example.com', 400);
	CREATE TABLE forms (id INTEGER PRIMARY KEY, contact_id INTEGER DEFAULT 0, gives_waiting TEXT);
	CREATE TABLE form_fields (id INTEGER, page_id INTEGER, type TEXT, multiple INTEGER, contact_field TEXT, office_use_only INTEGER, sort_order INTEGER);
	CREATE TABLE form_field_options (form_field_id INTEGER, page_id INTEGER);
	CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INTEGER, form_field_id INTEGER, data TEXT, file_id INTEGER);
	INSERT INTO form_fields VALUES (1, 4, 'email address', 0, 'email_address', 0, 1);
	INSERT INTO form_data VALUES (1, 31, 1, 'ada@example.com', 0);
	INSERT INTO forms (id) VALUES (31);");

// SQLite has no INSERT ... SET and no DUAL.
function dd_sql($sql)
{
	$sql = str_replace('FROM DUAL', '', $sql);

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

class db { public static $con = null; }

function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function db($sql) { global $pg_dd_db, $pg_dd_changed; $result = $pg_dd_db->query(dd_sql($sql)); $pg_dd_changed = $result->rowCount(); return $result; }

function db_q($sql, $values = array())
{
	global $pg_dd_db, $pg_dd_changed, $pg_dd;

	// The confirmation's opt-in, failing as often as the case says.
	if ((strpos($sql, "UPDATE contacts SET opt_in = '1'") === 0) && ($pg_dd['fail']-- > 0)) {
		return false;
	}

	$query = $pg_dd_db->prepare(dd_sql($sql));
	$query->execute($values);
	$pg_dd_changed = $query->rowCount();

	return $query;
}

function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function dd_query($con, $sql) { return db($sql); }
function dd_rows($result) { return count($result->fetchAll()); }
function dd_affected($con) { global $pg_dd_changed; return $pg_dd_changed; }
function dd_error($con) { return ''; }
function dd_insert_id($con) { global $pg_dd_db; return (int) $pg_dd_db->lastInsertId(); }
function output_error($message) { exit($message); }

// What stands beside the contact and its consent.
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text, $user = '') { }
function pg_schema_has($table, $column = '') { return true; }
function pg_audience_hand_sql($column = 'kind') { return $column . " = 'static'"; }
function pg_audience_group_is_dynamic($group_id) { return false; }
function pg_audit_fetch($table, $id) { return array(); }
function pg_audit_site_record($action, $table, $id, $before = array()) { }
function pg_audit_record($action, $table, $id, $before = array()) { }
function pg_volunteer_application_record($page_id, $form_id, $contact_id, $programmes = null) { }
function pg_volunteer_open_programme_ids($page_id) { return array(); }
function pg_calendar_days_later($days) { return 86400 * $days; }
function pg_lead_tie($kind, $contact_id, $id) { }
function pg_lead_became($kind, $contact_id, $id) { }
function pg_submitted_form_rule_hidden($page_id, $form_id) { return array(); }
function pg_contact_import_keep_list_opt_outs($contact_id, $address, $groups) { }
function pg_encryption_key_own() { return 'key'; }
function pg_tr_script_url($url, $language = '') { return $url; }
function pg_sms_contact_countries($contact) { return array(); }
function pg_consent_sms_number_known($number, $country) { return false; }
function pg_consent_sms_answers($asked, $known, $value) { return array(); }
function pg_consent_log_ready() { return true; }
function pg_privacy_person_token($email) { return ($email === '') ? '' : 'person ' . $email; }

// What is announced, logged and mailed, in its order; the join with the
// opt-in and the list's row a commercial welcome mail would read.
function dd_trace($what) { global $pg_dd_trace; $pg_dd_trace[] = $what; }
function pg_announce_contact_created($contact_id, $email = null, $held = false) { dd_trace('created'); }
function pg_announce_contact_group_members($group_id, $added)
{
	$left = db_value("SELECT COUNT(*) FROM opt_in WHERE (contact_id = '" . (int) $added[0] . "') AND (contact_group_id = '" . (int) $group_id . "') AND (opt_in = 0)");
	dd_trace('joined ' . $group_id . ' at ' . (int) db_value("SELECT opt_in FROM contacts WHERE id = '" . (int) $added[0] . "'") . ($left ? ', left' : ''));
}
function pg_fs_hold_submission($form_id, $contact_id, $group_id, $by_staff = false) { global $pg_dd_link; $pg_dd_link = array((int) $contact_id, (int) $group_id); dd_trace('link'); return ''; }
function pg_form_join_mail_make_up($contact_id, $group_id, $joined) { global $pg_dd_out; $pg_dd_out['made_up'][] = array($group_id, $joined); return 0; }
function pg_consent_log_record($event)
{
	db("INSERT INTO consent_log (contact_id, channel, purpose, status, created_at) VALUES ('" . (int) $event['contact_id'] . "', '" . e($event['channel']) . "', '" . e($event['purpose']) . "', '" . e($event['status']) . "', 500)");
	dd_trace($event['status'] . ' ' . $event['purpose']);

	return 1;
}
function pg_consent_log_answers($person, $answers, $source)
{
	foreach ($answers as $question => $yes) {
		list($channel, $purpose) = explode(':', $question);
		pg_consent_log_record(array('channel' => $channel, 'purpose' => $purpose, 'status' => $yes ? 'granted' : 'refused') + $person);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
function pg_user_email_verified_at_column() { return true; }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');

require_once(__DIR__ . '/contact_insert_stand_in.php');
require_once(__DIR__ . '/contact_since_none.php');

// The product's functions, out of the files they are in.
foreach (array(
	'includes/fn/privacy.php' => array('pg_consent_contact_opt_in'),
	'includes/fn/forms.php' => array('select_contact_field'),
	'includes/fn/custom_form.php' => array('pg_cf_group_is_list', 'pg_cf_new_contact_opt_in_sql', 'pg_cf_new_contact_keeps_opt_out', 'pg_cf_new_contact_keep_opt_out', 'pg_cf_sms_answers', 'pg_cf_opt_in_answer', 'pg_cf_type_has_options', 'pg_cf_contact_fields', 'pg_cf_contact_column', 'pg_cf_contact_sms'),
	'includes/fn/form_subscription.php' => array('pg_fs_opt_in_waits', 'pg_fs_ask_yes_alone', 'pg_fs_refused_since', 'pg_fs_hold_group', 'pg_fs_ask_by_mail', 'pg_fs_resubscribe', 'pg_fs_resubscribe_write', 'pg_fs_sign_up_opts_in', 'pg_fs_opt_in_write', 'pg_fs_group_opt_in_writes', 'pg_fs_granted_event', 'pg_fs_contact_email', 'pg_fs_is_member', 'pg_fs_subscribed', 'pg_fs_group_opt_in', 'pg_fs_global_opt_out', 'pg_fs_group', 'pg_fs_confirm_joined', 'pg_fs_confirm'),
	'includes/fn/form_gives.php' => array('pg_form_gives', 'pg_form_gives_later', 'pg_form_gives_waiting', 'pg_form_gives_ready', 'pg_form_gives_keep', 'pg_form_gives_column', 'pg_form_gives_kept', 'pg_form_gives_for_account', 'pg_form_gives_paid', 'pg_form_gives_paid_form', 'pg_form_membership_after_payment', 'pg_form_offer_open', 'pg_form_give_key_code', 'pg_form_give_private', 'pg_form_contact_part'),
	'includes/fn/form_finish.php' => array('pg_form_finish_answers'),
	'includes/fn/submission_customer.php' => array('pg_submission_customer_columns', 'pg_submission_customer_tie'),
) as $pg_dd_file => $pg_dd_names) {
	$pg_dd_source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $pg_dd_file));

	foreach ($pg_dd_names as $pg_dd_name) {
		preg_match('/^function ' . $pg_dd_name . '\(.*?^}/ms', $pg_dd_source, $pg_dd_found);
		eval(str_replace(
			array('mysqli_query(', 'mysqli_num_rows(', 'mysqli_affected_rows(', 'mysqli_insert_id(', 'mysqli_error(',
				"require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_join_mail.php');", PG_TEST_CONTACT_NUMBER_LOAD),
			array('dd_query(', 'dd_rows(', 'dd_affected(', 'dd_insert_id(', 'dd_error(', '', '', '', ''),
			$pg_dd_found[0]));
	}
}

/** The form's contact: opt-in, mark and groups. */
function dd_contact($contact_id)
{
	$row = db_item("SELECT opt_in, opt_in_unasked FROM contacts WHERE id = '" . (int) $contact_id . "'");

	return (int) $row['opt_in'] . (((int) $row['opt_in_unasked'] === 1) ? ' unasked' : '')
		. ' in ' . implode(',', array_column(db_items("SELECT contact_group_id FROM contacts_contact_groups_xref WHERE contact_id = '" . (int) $contact_id . "' ORDER BY contact_group_id"), 'contact_group_id'));
}

if ($pg_dd['refused']) {
	db("INSERT INTO contacts (id, email_address, opt_in) VALUES (70, 'ada@example.com', 0)");
}

// A signed-in visitor's own contact, holding this opt-in.
if ($pg_dd['contact']) {
	db("INSERT INTO contacts (id, email_address, opt_in) VALUES (71, 'ada@example.com', " . (int) ($pg_dd['holds'] ?? 0) . ")");
}

if ($pg_dd['left']) {
	db("INSERT INTO opt_in (contact_id, contact_group_id, opt_in) VALUES (71, 6, 0)");
}

// The form's opt-in field, as custom_form.php hands it on.
$pg_dd_field = array('sql' => '', 'asked' => false, 'waits' => false);

if ($pg_dd['field']) {
	list($pg_dd_asked, $pg_dd_value, $pg_dd_staff) = $pg_dd['field'];
	$pg_dd_held = pg_fs_opt_in_waits($pg_dd['double'], $pg_dd['group'], $pg_dd_asked, $pg_dd_value === 1, $pg_dd_staff);
	$pg_dd_field = array(
		'sql'   => $pg_dd_held ? '' : "opt_in = '" . $pg_dd_value . "', opt_in_unasked = '0', ",
		'asked' => $pg_dd_asked,
		'waits' => $pg_dd_held && $pg_dd_asked);
}

// Neither gives the form's group (custom_form.php, pg_form_finish_give()).
if ($pg_dd['quiz_failed'] || $pg_dd['hold']) {
	$pg_dd['group'] = 0;
}

if ($pg_dd['door'] === 'staff') {
	$pg_dd_contact = pg_submission_customer_tie(4, 31, 'AB12', true, 1, array('contact_id' => 0, 'address' => 'ada@example.com', 'groups' => $pg_dd['groups']));
} else do {
	$pg_dd_gives = pg_form_gives(array(
		'page_id' => 4, 'form_id' => 31, 'reference_code' => 'AB12', 'complete' => true, 'quiz_need' => 0,
		'contact_group_id' => $pg_dd['group'], 'double_opt_in' => $pg_dd['double'],
		'membership' => $pg_dd['membership'], 'membership_days' => 30, 'membership_start_page_id' => 0,
		'offer' => 0, 'offer_id' => 0, 'offer_days' => 0, 'offer_eligibility' => 'everyone',
		'private' => 0, 'private_folder_id' => 0, 'private_days' => 0, 'private_start_page_id' => 0,
		'fee_owed' => ($pg_dd['door'] === 'fee'),
	), array(
		'user_id' => 0, 'contact_id' => $pg_dd['contact'] ? 71 : '', 'connect' => true, 'for_someone_else' => $pg_dd['other'], 'email' => 'ada@example.com',
		'existing_user_found' => false, 'contact_groups' => $pg_dd['groups'], 'address_over' => $pg_dd['hold'], 'own_contact' => (bool) $pg_dd['contact'],
	), array('sql' => "email_address = 'ada@example.com', " . $pg_dd_field['sql'], 'opt_in_asked' => $pg_dd_field['asked'], 'opt_in_waits' => $pg_dd_field['waits'], 'sms_opt_in_asked' => false, 'sms_opt_in' => ''));
	$pg_dd_contact = (int) $pg_dd_gives['contact_id'];
} while ($pg_dd['again']-- > 0);

$pg_dd_out = array('sent' => dd_contact($pg_dd_contact));

if ($pg_dd['door'] === 'fee') {
	if ($pg_dd['refused_unpaid']) {
		list($pg_dd_of, $pg_dd_source_of, $pg_dd_by) = $pg_dd['refused_unpaid'];
		db("INSERT INTO consent_log (contact_id, person_token, user_id, source, channel, purpose, status, created_at) VALUES (" . (($pg_dd_of === 'own') ? $pg_dd_contact : 70) . ", 'person ada@example.com', " . (int) $pg_dd_by . ", '" . e($pg_dd_source_of) . "', 'email', 'marketing', 'refused', " . (time() + 60) . ")");
	}

	do {
		pg_form_gives_paid(array('id' => 31, 'page_id' => 4, 'reference_code' => 'AB12', 'user_id' => 0, 'contact_id' => $pg_dd_contact));
	} while ($pg_dd['twice']-- > 0);

	$pg_dd_out['paid'] = dd_contact($pg_dd_contact);
}

$pg_dd_out['send_trace'] = $pg_dd_trace;

if (!empty($pg_dd_link)) {
	$pg_dd_trace = array();
	$pg_dd_out['press'] = array();

	if ($pg_dd['refuse']) {
		list($pg_dd_of, $pg_dd_source_of, $pg_dd_by) = $pg_dd['refuse_by'];
		db("INSERT INTO consent_log (contact_id, person_token, user_id, source, channel, purpose, status, created_at) VALUES (" . (($pg_dd_of === 'own') ? $pg_dd_link[0] : 70) . ", 'person ada@example.com', " . (int) $pg_dd_by . ", '" . e($pg_dd_source_of) . "', 'email', 'marketing', 'refused', " . (500 + $pg_dd['refuse']) . ")");
		$pg_dd_out['refused_since'] = pg_fs_refused_since($pg_dd_link[0], $pg_dd_link[1], 'ada@example.com', 500);
	}

	do {
		$pg_dd_out['press'][] = pg_fs_confirm($pg_dd_link[0], $pg_dd_link[1], 'ada@example.com');
	} while ((end($pg_dd_out['press']) === false) && (count($pg_dd_out['press']) < 3));

	if ($pg_dd['twice'] > 0) {
		$pg_dd_trace[] = 'again';
		pg_fs_confirm($pg_dd_link[0], $pg_dd_link[1], 'ada@example.com');
	}

	$pg_dd_out['pressed'] = dd_contact($pg_dd_link[0]);
	$pg_dd_out['press_trace'] = $pg_dd_trace;
}

if ($pg_dd['refused']) {
	$pg_dd_out['other'] = dd_contact(70);
}

echo json_encode($pg_dd_out);
