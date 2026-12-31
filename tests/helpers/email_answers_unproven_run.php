<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the marketing answers of an address against contacts, user, opt_in and
 * consent_log tables in SQLite, with the product's own functions, and prints
 * the tables as JSON. A process of its own, because the test runner has the
 * real db().
 * Usage: php email_answers_unproven_run.php <json: contacts, proven, signed_in, calls>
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
define('ENCRYPTION_KEY', 'test-key');

$pg_unproven_input = json_decode((string) $argv[1], true);
$_SESSION = array();

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

require __DIR__ . '/sqlite.php';

$pg_unproven_db = pg_test_sqlite();
pg_test_sqlite_function($pg_unproven_db, 'UNIX_TIMESTAMP', function () { return 500; }, 0);
$pg_unproven_db->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT, opt_in INT, opt_in_unasked INT DEFAULT 0, timestamp INT, iys_email_status TEXT, mobile_phone TEXT DEFAULT \'\', home_country TEXT, business_country TEXT)');
$pg_unproven_db->exec('CREATE TABLE user (user_id INT, user_contact INT, user_email TEXT, user_email_verified_at INT)');
$pg_unproven_db->exec("CREATE TABLE contact_groups (id INT, email_subscription INT, email_subscription_type TEXT)");
$pg_unproven_db->exec("INSERT INTO contact_groups VALUES (8, 1, 'open'), (9, 1, 'closed')");
$pg_unproven_db->exec('CREATE TABLE opt_in (contact_id INT, contact_group_id INT, opt_in INT)');
$pg_unproven_db->exec('CREATE TABLE consent_log (id INTEGER PRIMARY KEY, created_at INT, user_id INT, contact_id INT, person_token TEXT, channel TEXT, purpose TEXT, status TEXT, source TEXT, ip TEXT, user_agent TEXT)');

function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function db_q($sql, $params = array()) { return db($sql); }
function db($sql) { global $pg_unproven_db; return $pg_unproven_db->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function pg_schema_has($table, $column = '') { return true; }
function pg_contact_since_sql($table, $contacts, $alias = '', $keep = '') { return ''; }
function pg_session_signed_in() { global $pg_unproven_input; return !empty($pg_unproven_input['signed_in']); }
function pg_session_user_id($session) { return 5; }
function pg_user_email_verified_at_column() { return true; }
function pg_lead_session_is_staff($software, $strict) { return !empty($software['staff']); }
function pg_audience_door_join($contact_id, $group_id) { return true; }
function pg_mail_bounce_clear($email) { global $pg_unproven_out; $pg_unproven_out['lifted'][] = $email; }
function pg_audit_fetch_many($table, $ids) { return array(); }
function pg_audit_record_many($action, $table, $rows) { }
function pg_audit_fetch($table, $id) { return array(); }
function pg_audit_fetch_by($table, $column, $value) { return array(); }
function pg_audit_site_record($action, $table, $id, $before) { global $pg_unproven_out; $pg_unproven_out['audit'][] = $id; }
function pg_audit_site_record_many($action, $table, $rows) { }

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');

$pg_unproven_privacy = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php'));

foreach (array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_consent_contact_opt_in', 'pg_consent_staff_session', 'pg_consent_log_person_where', 'pg_consent_log_rows', 'pg_consent_log_current',
	'pg_consent_log_purposes', 'pg_consent_log_purpose_valid', 'pg_consent_log_change', 'pg_consent_log_mail_waits', 'pg_consent_log_changes', 'pg_consent_answer_origin', 'pg_consent_log_proving_sources', 'pg_consent_log_resubscribes', 'pg_consent_log_answers',
	'pg_consent_checkout_answers', 'pg_consent_checkout_person', 'pg_consent_log_checkout', 'pg_consent_sms_start', 'pg_consent_sms_start_for') as $pg_unproven_name) {
	if (!function_exists($pg_unproven_name) && preg_match('/^function ' . $pg_unproven_name . '\(.*?^}/ms', $pg_unproven_privacy, $pg_unproven_found)) {
		eval($pg_unproven_found[0]);
	}
}

function pg_consent_log_ready() { return true; }
function pg_consent_category_letters() { return array(); }
function pg_sms_number($input, $country = '') { return preg_match('/^(?:\+?90|0)?(5\d{9})$/D', str_replace(' ', '', (string) $input), $found) ? ('90' . $found[1]) : ''; }
function pg_sms_contact_countries($contact) { return array((string) ($contact['home_country'] ?? ''), (string) ($contact['business_country'] ?? '')); }
function validate_email_address($email) { return strpos((string) $email, '@') > 0; }

// A second apart, as the visits are.
function pg_consent_log_record(array $event)
{
	static $now = 1000;
	db("INSERT INTO consent_log (created_at, user_id, contact_id, person_token, channel, purpose, status, source) VALUES ('" . (int) ($event['created_at'] ?? ++$now) . "', '" . (int) ($event['user_id'] ?? 0) . "', '" . (int) ($event['contact_id'] ?? 0)
		. "', '" . e(pg_privacy_person_token($event['email'] ?? '')) . "', '" . e($event['channel']) . "', '" . e($event['purpose']) . "', '" . e($event['status']) . "', '" . e($event['source']) . "')");

	return 1;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');

// The link pressed: the proof, then what follows it.
function prove()
{
	db("UPDATE user SET user_email_verified_at = 500 WHERE user_id = 5");
	pg_email_answers_kept_apply(5);
}

// Another door's answer, as the consent log has it.
function logged($status, $source, $user_id = 0, $contact_id = 0)
{
	pg_consent_log_record(array('channel' => 'email', 'purpose' => 'marketing', 'status' => $status, 'email' => 'ada@example.com', 'user_id' => $user_id, 'contact_id' => $contact_id, 'source' => $source));
}

// An answer given before the site's encryption key was reset; from then on the
// old key stands in the row of the kept ones.
function logged_before_reset($status, $source, $user_id = 0, $contact_id = 0)
{
	global $pg_unproven_kept_keys;
	logged($status, $source, $user_id, $contact_id);
	db("UPDATE consent_log SET person_token = '" . pg_privacy_person_token('ada@example.com', 'old-key') . "' WHERE id = (SELECT MAX(id) FROM consent_log)");
	$pg_unproven_kept_keys = pg_person_keys_with('', 'old-key', ENCRYPTION_KEY);
}

function pg_config_text($name)
{
	global $pg_unproven_kept_keys;
	return ($name === PG_PERSON_KEYS_ROW) ? (string) $pg_unproven_kept_keys : '';
}

// form_subscription.php's own reader, for a group.
function refused_since($contact_id, $since)
{
	if (!function_exists('pg_fs_refused_since') && preg_match('/^function pg_fs_refused_since\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_subscription.php')), $found)) {
		eval($found[0]);
	}

	return array(pg_email_refused_since($contact_id, 'ada@example.com', $since), pg_fs_refused_since($contact_id, 8, 'ada@example.com', $since));
}

// A refusal IYS reports, given at that time.
function iys_refusal($at)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');
	pg_iys_apply_change(array('email' => 'ada@example.com', 'status' => 'refused', 'at' => $at));
}

function staff() { $_SESSION['software'] = array('staff' => true); }

// What a sign-up writes to its new contact 3.
function sign_up($answer)
{
	$written = pg_email_unproven_opt_in(true, true, $answer, 'ada@example.com');
	db("INSERT INTO contacts (id, email_address, opt_in, opt_in_unasked) VALUES (3, 'ada@example.com', '" . $written['columns']['opt_in'] . "', '" . ($written['columns']['opt_in_unasked'] ?? 0) . "')");

	if ($written['kept']) {
		pg_email_answer_keep(5, 3, 'ada@example.com', 'marketing', true);
	}

	return $written['kept'];
}

// The SMS box's last answer, as the consent log has it.
function logged_sms($status, $source, $user_id = 0, $contact_id = 0)
{
	pg_consent_log_record(array('channel' => 'sms', 'purpose' => 'marketing', 'status' => $status, 'email' => 'ada@example.com', 'user_id' => $user_id, 'contact_id' => $contact_id, 'source' => $source));
}

// The posted form of a checkout.
class PgUnprovenForm
{
	public $values = array();

	public function get_field_value($name) { return $this->values[$name] ?? ''; }
}

// A signed-in buyer's checkout that does not update contact 3. Each box as it
// was drawn, left alone ('leave') or answered ('1', '0'), null for one the
// page did not draw. $typed: the billing address and phone.
function checkout_alone($email, $sms = null, $typed = array(), $new_contact = false)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');

	if ($new_contact) {
		db("INSERT INTO contacts (id, email_address, opt_in, opt_in_unasked) VALUES (3, '', 0, 1)");
	}

	$contact = $new_contact ? array() : db_item("SELECT * FROM contacts WHERE id = 3");
	$start = array('email' => pg_marketing_box_value('email', $contact, '1'), 'sms' => pg_marketing_box_value('sms', $contact, '1'));
	$form = new PgUnprovenForm();
	$form->values = array(
		'billing_email_address' => $typed[0] ?? 'ada@example.com',
		'billing_phone_number'  => $typed[1] ?? '0532 123 45 67',
		'opt_in_displayed'      => ($email !== null) ? 'true' : '',
		'opt_in'                => ($email === 'leave') ? $start['email'] : (string) $email,
		'opt_in_sms_shown'      => ($sms !== null) ? '1' : '',
		'opt_in_sms'            => ($sms === 'leave') ? $start['sms'] : (string) $sms,
	);
	pg_checkout_opt_in_alone($form, 3, $new_contact, 5, !$new_contact);

	return $start['email'] . '/' . $start['sms'];
}

// The SMS box of a checkout that updates the contact, or a guest's.
function checkout_sms($answer, $signed_in = true, $typed = 'ada@example.com')
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');
	$user_id = $signed_in ? 5 : 0;
	$start = pg_marketing_box_value('sms', $signed_in ? db_item("SELECT * FROM contacts WHERE id = 3") : array(), '1');
	$written = pg_checkout_opt_in(false, false, '', 3, $typed, $user_id);
	db("UPDATE contacts SET email_address = '" . e($typed) . "' WHERE id = 3");
	pg_consent_log_checkout($typed, $user_id, 3, '', false, 0,
		pg_checkout_sms_answers($written, array('sms:marketing' => ((($answer === 'leave') ? $start : $answer) === '1')), 3, $typed, $user_id));

	return $start;
}

// What a checkout writes to the order's contact 3: the box as it was drawn,
// left alone ('leave') or answered ('1', '0').
function checkout($answer, $signed_in = true, $new_contact = false)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');
	$user_id = $signed_in ? 5 : 0;

	if ($new_contact) {
		db("INSERT INTO contacts (id, email_address, opt_in, opt_in_unasked) VALUES (3, '', 0, 0)");
	}

	$start = pg_marketing_box_value('email', ($signed_in && !$new_contact) ? db_item("SELECT * FROM contacts WHERE id = 3") : array(), '1');
	$posted = ($answer === 'leave') ? $start : $answer;
	$written = pg_checkout_opt_in(true, $new_contact, $posted, 3, 'ada@example.com', $user_id);
	db("UPDATE contacts SET " . $written['set'] . "email_address = 'ada@example.com' WHERE id = 3");
	pg_checkout_opt_in_spread($written, 3, 'ada@example.com', $user_id);

	if ($written['answered']) {
		$status = ($posted === '1') ? 'granted' : 'refused';

		if (db_value("SELECT status FROM consent_log WHERE purpose = 'marketing' ORDER BY id DESC LIMIT 1") !== $status) {
			logged($status, 'checkout', $user_id, 3);
		}
	}

	return $start;
}

$pg_unproven_out = array('lifted' => array(), 'audit' => array(), 'answers' => array());

db("INSERT INTO user VALUES (5, 3, 'ada@example.com', '" . (!empty($pg_unproven_input['proven']) ? 1 : 0) . "')");

foreach ($pg_unproven_input['contacts'] as $pg_unproven_id => $pg_unproven_opt_in) {
	db("INSERT INTO contacts (id, email_address, opt_in) VALUES ('" . (int) $pg_unproven_id . "', 'ada@example.com', '" . (int) $pg_unproven_opt_in . "')");
}

foreach ($pg_unproven_input['calls'] as $pg_unproven_call) {
	$pg_unproven_out['answers'][] = call_user_func_array($pg_unproven_call[0], array_slice($pg_unproven_call, 1));
}

foreach (db_items("SELECT * FROM contacts ORDER BY id") as $pg_unproven_row) {
	$pg_unproven_out['contacts'][(int) $pg_unproven_row['id']] = $pg_unproven_row['opt_in'] . ((int) $pg_unproven_row['opt_in_unasked'] ? ' unasked' : '');
}

$pg_unproven_out['log'] = array_map(function ($row) {
	return (($row['channel'] === 'sms') ? 'sms ' : '') . $row['purpose'] . ' ' . $row['status'] . ' ' . $row['source'];
}, db_items("SELECT * FROM consent_log ORDER BY id"));
$pg_unproven_out['lists'] = array_map(function ($row) {
	return $row['contact_id'] . ' ' . $row['contact_group_id'] . ' ' . $row['opt_in'];
}, db_items("SELECT * FROM opt_in"));

echo json_encode($pg_unproven_out);
