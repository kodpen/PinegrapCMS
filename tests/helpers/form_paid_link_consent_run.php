<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The press on the link in the payer's e-mail against small tables in
 * SQLite, for tests/form_paid_link_test.php: the product's giving and its
 * contact writer, with the e-mail opt-in, the lists and the consent log as
 * they are after it. A process of its own, because the test runner has the
 * real database functions.
 * Usage: php form_paid_link_consent_run.php <case as base64 JSON>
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
define('MEMBERSHIP_CONTACT_GROUP_ID', 9);

$case = json_decode(base64_decode($argv[1]), true);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$affected = 0;

foreach (array(
	'contacts (id INTEGER PRIMARY KEY, email_address TEXT, description TEXT, opt_in INT NOT NULL DEFAULT 1, opt_in_unasked INT NOT NULL DEFAULT 0, member_id TEXT, expiration_date TEXT, user INT, timestamp INT)',
	'user (user_id INT, user_contact INT, user_home INT)',
	'page (page_id INT)',
	'forms (id INT, user_id INT, contact_id INT, paid_at INT, gives_waiting TEXT)',
	'contact_groups (id INT, name TEXT, description TEXT, email_subscription INT)',
	'contacts_contact_groups_xref (contact_id INT, contact_group_id INT)',
	'opt_in (contact_id INT, contact_group_id INT, opt_in INT)',
	'consent_log (contact_id INT, what TEXT)',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}

$pdo->exec("INSERT INTO contact_groups VALUES (6, 'News', '', 1), (9, 'Members', '', " . (int) !empty($case['members_list']) . ')');
$pdo->exec("INSERT INTO forms VALUES (31, 0, 80, 100, '{}')");

foreach ($case['rows'] as $row) {
	$pdo->exec('INSERT INTO ' . $row);
}

// --- stand-ins ---------------------------------------------------------------

class db { public static $con = null; }

// Rows read at once: SQLite does not count the rows of a SELECT.
function pg_record_likes_forget_own($record_id) { return true; }
function run_give_claimed($form_id, $claim) { return $claim(); }
function db_q($sql, $params = array())
{
	global $pdo, $affected;

	$sql = str_replace(array('UNIX_TIMESTAMP()', 'FROM DUAL'), array('500', ''), $sql);

	// SQLite has no INSERT ... SET; the values written here hold no comma.
	if (preg_match('/^\s*INSERT INTO (\w+)\s+SET\s+(.*)$/s', $sql, $parts)) {
		$columns = array();

		foreach (explode(',', $parts[2]) as $pair) {
			list($column, $value) = explode('=', $pair, 2);
			$columns[trim($column)] = trim($value);
		}

		$sql = 'INSERT INTO ' . $parts[1] . ' (' . implode(', ', array_keys($columns)) . ') VALUES (' . implode(', ', $columns) . ')';
	}

	$query = $pdo->prepare($sql);
	$query->execute($params);
	$affected = $query->rowCount();

	return new ArrayObject(preg_match('/^\s*SELECT/i', $sql) ? $query->fetchAll(PDO::FETCH_ASSOC) : array());
}

function db($sql) { return db_q($sql); }
function db_items($sql) { return db_q($sql)->getArrayCopy(); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function run_query($con, $sql) { return db_q($sql); }
function run_affected($con) { global $affected; return $affected; }
function run_insert_id($con) { global $pdo; return (int) $pdo->lastInsertId(); }
function output_error($message) { exit($message); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return $text; }
function log_activity($text) { }
function pg_schema_has($table, $column = '') { return true; }
function pg_audience_ready() { return false; }
function pg_audience_group_is_dynamic($group_id) { return false; }
function pg_email_address_sql($column, $address) { return $column . " = '" . e($address) . "'"; }
function pg_form_payment_ended_sql($table = 'forms') { return "''"; }
function pg_form_payment_taken_back_sql($table = 'forms') { return '(1 = 0)'; }
function pg_form_gives_column($form_id) { return array('waits' => array(), 'not_given' => array()); }
function pg_form_gives_keep($form_id, $reference_code, array $wait) { }
function pg_form_give_private(array $form, $user_id) { return true; }
function pg_audit_fetch($table, $id) { return array(); }
function pg_audit_site_record($action, $table, $id, $before = array()) { }
function pg_announce_contact_created($id, $user = null, $address_over = false) { }
function pg_announce_contact_group_members($group_id, $joined) { consent_log($joined[0], 'joined ' . $group_id . ' at ' . (int) db_value("SELECT opt_in FROM contacts WHERE id = '" . (int) $joined[0] . "'")); }
function pg_volunteer_application_record($page_id, $form_id, $contact_id, $programmes = null) { }
function pg_cf_sms_answers($asked, $mobile, $answer, $countries) { return array(); }
function pg_sms_contact_countries($contact) { return array(); }

// The doors of the consent log and of the confirmation e-mail.
function consent_log($contact_id, $what) { db_q('INSERT INTO consent_log VALUES (?, ?)', array($contact_id, $what)); return 1; }
function pg_consent_log_answers($person, $answers, $source) { return consent_log($person['contact_id'] ?? 0, 'answer ' . json_encode($answers)); }
function pg_consent_log_record($event) { return consent_log($event['contact_id'] ?? 0, trim(($event['status'] ?? '') . ' ' . ($event['purpose'] ?? ''))); }
function pg_consent_log_ready() { return true; }
// The mails made up at the press are tried by tests/form_join_mail_test.php
// and tests/form_submitted_mail_test.php.
function pg_form_join_mail_make_up($contact_id, $group_id, $joined) { return 0; }
function pg_form_submitted_mail_later($contact_id, $group_id) {}
function pg_fs_hold_submission($form_id, $contact_id, $group_id, $by_staff = false) { return consent_log($contact_id, 'asked by mail'); }

// --- the product's functions -------------------------------------------------

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');
require_once(__DIR__ . '/contact_insert_stand_in.php');
require_once(__DIR__ . '/contact_since_none.php');

$sources = '';

foreach (array('form_gives', 'form_paid_link', 'custom_form', 'form_subscription', 'audience_doors', 'audiences', 'calendar_days', 'core', 'dates', 'privacy') as $file) {
	$path = PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php';
	$sources .= is_file($path) ? str_replace("\r\n", "\n", (string) file_get_contents($path)) . "\n" : '';
}

preg_match_all('/^function (\w+)\(.*?^\}$/ms', $sources, $found, PREG_SET_ORDER);

foreach ($found as $function) {
	if (function_exists($function[1]) || !preg_match('/^pg_(form_|fs_|cf_|contact_|audience_hand|calendar_days|consent_contact_opt_in)/', $function[1])) {
		continue;
	}

	$code = str_replace(
		array('mysqli_query(', 'mysqli_affected_rows(', 'mysqli_insert_id(', 'mysqli_num_rows(', 'pg_record_give_claimed(', PG_TEST_CONTACT_NUMBER_LOAD),
		array('run_query(', 'run_affected(', 'run_insert_id(', 'count(', 'run_give_claimed(', ''), $function[0]);

	$code = str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_join_mail.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_submitted_mail.php');"), '', $code);

	// The same call with one yes in it, to see that the tables would show it.
	if (($function[1] === 'pg_form_paid_link_give') && isset($case['yes'])) {
		foreach ($case['yes'] as $no => $yes) {
			$code = str_replace($no, $yes, $code, $changed);

			if ($changed !== 1) {
				exit('The call reads otherwise: ' . $no);
			}
		}
	}

	eval($code);
}

$answer = pg_form_paid_link_give(array(
	'record'  => array('id' => 31, 'page_id' => 4, 'reference_code' => 'AB12', 'contact_id' => 80),
	'address' => 'marie@example.fr', 'user_id' => 5,
	'wait'    => $case['wait'] + array('member_days' => 30, 'for_account' => 1),
));

// The press on the link of the mailing list's own e-mail, for the form's contact.
$confirmed = !empty($case['confirm']) ? pg_fs_confirm(80, (int) $case['wait']['group'], 'marie@example.fr') : null;

$contacts = array();

foreach (db_items('SELECT * FROM contacts ORDER BY id') as $row) {
	$contacts[(int) $row['id']] = array(((int) $row['opt_in'] ? 'yes' : 'no') . ((int) $row['opt_in_unasked'] ? ', not asked' : ''), (string) $row['member_id']);
}

$pairs = function ($sql) {
	return array_map(function ($row) { return implode(' ', $row); }, db_items($sql));
};

echo json_encode(array(
	'answer'   => $answer,
	'confirmed' => $confirmed,
	'contacts' => $contacts,
	'groups'   => $pairs('SELECT contact_id, contact_group_id FROM contacts_contact_groups_xref ORDER BY contact_id, contact_group_id'),
	'lists'    => $pairs('SELECT contact_id, contact_group_id, opt_in FROM opt_in ORDER BY contact_id, contact_group_id'),
	'log'      => $pairs('SELECT contact_id, what FROM consent_log ORDER BY rowid'),
));
