<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs one function of includes/fn/email_address_moved.php with the database
 * replaced by stand-ins and prints what it asked, wrote and answered as
 * JSON. A process of its own, because the test runner has the real db().
 * Usage: php email_address_moved_run.php <json: call, args, values, items>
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

define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');

$pg_moved_input = json_decode((string) $argv[1], true);
$_SESSION = array();
$pg_moved_seen = array('writes' => array(), 'audit' => array());

require_once(__DIR__ . '/email_sql.php');

function _pg_moved_sql($sql) { return pg_test_email_sql_plain(trim((string) preg_replace('/\s+/', ' ', (string) $sql))); }
function e($value) { return addslashes((string) $value); }
function escape($value) { return e($value); }
function escape_like($value) { return str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $value); }

function db_value($sql)
{
	global $pg_moved_input, $pg_moved_seen;
	$pg_moved_seen['values'][] = _pg_moved_sql($sql);
	return array_shift($pg_moved_input['values']);
}

function db_items($sql)
{
	global $pg_moved_input, $pg_moved_seen;
	$pg_moved_seen['reads'][] = _pg_moved_sql($sql);
	return array_shift($pg_moved_input['items']);
}

function db($sql)
{
	global $pg_moved_seen;
	$pg_moved_seen['writes'][] = _pg_moved_sql($sql);
}

function pg_schema_has($table, $column = '')
{
	global $pg_moved_input;
	return !in_array($table . '.' . $column, $pg_moved_input['missing'] ?? array(), true);
}

// The account that makes a visitor's change (input user), whose stored
// address and proof the values answer.
function pg_session_signed_in() { global $pg_moved_input; return !empty($pg_moved_input['user']); }
function pg_session_user_id($session) { global $pg_moved_input; return $pg_moved_input['user']; }
function pg_user_email_verified_at_column() { return true; }

function db_item($sql) { return null; }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function validate_email_address($email) { return strpos((string) $email, '@') !== false; }
function pg_email_preferences_signature_valid($email, $signature) { return in_array($signature, array('good', '7-good'), true); }
function pg_email_preferences_signature_contact($signature) { return (int) $signature; }
function pg_contact_of_address($address) { return (int) db_value('contact of ' . $address); }
function get_token_field() { return '<input type="hidden" name="token" value="t">'; }

function pg_consent_log_answers(array $person, array $answers, $source)
{
	global $pg_moved_seen;
	$pg_moved_seen['consent'][] = array($person, $answers, $source);
}

// What staff's change tells the consent log (includes/fn/consent_staff.php).
function pg_audit_actor() { return array('source' => 'panel'); }
function pg_consent_log_ready() { return true; }
function pg_consent_log_current(array $rows) { return array(); }
function pg_consent_log_change($last, $answer) { return $answer ? 'granted' : 'refused'; }
function pg_privacy_person_token($email) { return 'token of ' . $email; }

function pg_consent_log_record(array $event)
{
	global $pg_moved_seen;
	$pg_moved_seen['staff'][] = $event['status'] . ' ' . $event['source'] . ' ' . $event['contact_id'] . ' ' . $event['person_token'];

	return 1;
}

function pg_booking_ready() { return pg_schema_has('bookings', 'hold_until'); }
function pg_stock_notify_ready() { return pg_schema_has('stock_notify', 'sent_at'); }
function pg_audit_ready() { return pg_schema_has('audit_log'); }

function pg_audit_fetch_by($table, $column, $value)
{
	return array(4 => array('id' => 4), 9 => array('id' => 9));
}

function pg_audit_record_many($action, $table, array $rows)
{
	global $pg_moved_seen;
	$pg_moved_seen['audit'][] = array('panel', array_keys($rows));
}

function pg_audit_site_record_many($action, $table, array $rows)
{
	global $pg_moved_seen;
	$pg_moved_seen['audit'][] = array('site', array_keys($rows));
}

function db_q($sql, $params = array())
{
	global $pg_moved_seen;
	$pg_moved_seen['writes'][] = array(_pg_moved_sql($sql), $params);

	return true;
}

require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

// The Workspace's part of a contact's write, out of the module it is in.
if ($pg_moved_input['call'] === 'ws_change_contact_address_kept') {
	preg_match('/^function ws_change_contact_address_kept\(.*?^}/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php'), $pg_moved_source);
	eval($pg_moved_source[0]);
}

// The recipient's contact, out of the module it is in.
if ($pg_moved_input['call'] === 'pg_contact_of_recipient') {
	preg_match('/^function pg_contact_of_recipient\(.*?^}/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php'), $pg_moved_source);
	eval($pg_moved_source[0]);
}

$pg_moved_seen['answer'] = call_user_func_array($pg_moved_input['call'], $pg_moved_input['args']);

echo json_encode($pg_moved_seen);
