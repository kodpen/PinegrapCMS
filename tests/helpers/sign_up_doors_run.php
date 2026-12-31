<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the check half of a sign-up and of a membership's sign-up
 * (pg_member_register(), pg_member_activate()) with what they leave for after
 * the answer, over stand-ins for the database, the counters and the mail, and
 * prints what the form holds and what was done as JSON. A process of its own,
 * because the stand-ins take names the test runner has.
 * Usage: php sign_up_doors_run.php <json: on, table, door, form, accounts, contact, held;
 *        door username: form is the request's data; door link: and stands,
 *        others (contacts of the address), log (its consent rows), session>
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
require_once(__DIR__ . '/contact_since_none.php');

foreach (array('CAPTCHA' => false, 'STRONG_PASSWORD' => false, 'ORGANIZATION_NAME' => 'My Shop', 'EMAIL_ADDRESS' => 'shop@example.com', 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap',
	'URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'shop.example', 'FORGOT_PASSWORD_LINK' => true, 'MEMBER_ID_LABEL' => 'Member ID', 'OPT_IN_LABEL' => 'News?') as $name => $value) {
	define($name, $value);
}

class S
{
	public static $in;
	public static $done = array();
	public static $changed = 1;
	public static $pdo = null;
}

S::$in = json_decode((string) $argv[1], true) + array('on' => true, 'table' => true, 'door' => 'sign_up', 'form' => array(), 'accounts' => array(), 'contact' => null, 'held' => false);

class db { public static $con = null; }

function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => ((array) $text['vars'])[0], '{var:2}' => ((array) $text['vars'])[1] ?? '')) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function escape($text) { return addslashes((string) $text); }
function e($text) { return addslashes((string) $text); }
function pg_schema_has($table, $column = null) { return ($table !== 'email_confirmations') || S::$in['table']; }
function pg_config_text($name) { return S::$in['on'] ? '1' : ''; }
function pg_email_blocked($email) { return $email === 'blocked@example.org'; }
function validate_email_address($email) { return filter_var($email, FILTER_VALIDATE_EMAIL) !== false; }
function pg_name_too_long($text, $limit) { return strlen((string) $text) > $limit; }
function pg_password_refusal($password, $strong, $text) { return (strlen($password) < 8) ? $text : ''; }
function pg_tr_active() { return false; }
function pg_tr_text($text) { return $text; }
function pg_sms_opt_in_label() { return 'News by SMS?'; }
function pg_legal_kvkk_settings() { return array('consent' => ''); }
function pg_tr_script_url($url, $language = null) { return $url; }
function pg_site_lang($build, $own = false) { return $build(); }
function pg_ignore_user_abort($on) {}
function pg_login_throttle_enabled() { return false; }
function pg_cf_throttle_take($rows) { return array(); }
function get_page_type_url($type) { return false; }
function pg_sign_in_screen_url($type, $script) { return false; }
function waf_rate_hold_state($subject, $scope, $seconds) { return array('hits' => S::$in['held'] ? 1 : 0); }
function waf_rate_hold($subject, $scope) { S::$done[] = 'turn ' . $subject; }
function email($mail) { S::$done[] = 'mail ' . $mail['to'] . ' ' . $mail['subject'] . (empty($mail['secret']) ? '' : ' secret') . ' links ' . preg_match_all('/\?t=[0-9a-f]{64}/', $mail['body']); }
if (S::$in['door'] !== 'link') {
function pg_member_register_write($form, $opts, $email) { S::$done[] = 'account ' . $email; $form->remove(); return array('ok' => true, 'user_id' => 9, 'contact_id' => 8); }
}

function pg_member_activate_write($form, $opts, $contact_id, $email) { S::$done[] = 'membership ' . $email; return array('ok' => true, 'user_id' => 9, 'contact_id' => 8); }
function db_items($sql) { return S::$pdo ? S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) : array(); }
// No earlier request is held, so none is changed; every other write counts.
function mysqli_affected_rows_stand_in() { return S::$changed; }
function mysqli_insert_id_stand_in() { return (int) S::$pdo->lastInsertId(); }

function db_value($sql)
{
	if (strpos($sql, '_LOCK(') !== false) {
		return 1;
	}

	if ($sql === 'SELECT last_insert_rowid()') {
		return S::$pdo->query($sql)->fetchColumn();
	}

	if (strpos($sql, 'FROM user') === false) {
		throw new Exception('Not expected: ' . $sql);
	}

	// The columns' collation does not tell letter cases apart.
	foreach (S::$in['accounts'] as $account) {
		if (stripos($sql, "'" . $account . "'") !== false) {
			return 1;
		}
	}

	return 0;
}

function db_item($sql) { return (strpos($sql, 'FROM contacts') !== false) ? S::$in['contact'] : array(); }

function db_q($sql, $values = array())
{
	if (S::$pdo && (strpos($sql, 'consent_log') !== false)) {
		return S::$pdo->prepare($sql)->execute($values);
	}

	S::$changed = (strpos($sql, 'UPDATE IGNORE') === 0) ? 0 : 1;

	if (preg_match('/^INSERT IGNORE INTO (\w+)/', $sql, $table)) {
		S::$done[] = 'row ' . $table[1] . ' ' . (($table[1] === 'email_confirmations') ? $values[2] . ' ' . $values[3] : $values[2]);
	}

	return true;
}

define('PG_TEST_RUNNER', true);
require_once __DIR__ . '/source_reader.php';
require_once PG_FUNCTIONS_DIR . '/liveform.class.php';

// The product's own functions, without the lines that load a file this
// process gives another way.
function sign_up_doors_source($code) { return (string) preg_replace('/^\s*require_once\b.*$/m', '', $code); }

foreach (array(
	'includes/authentication.php' => array('pg_email_fold', 'pg_email_idn_ready', 'pg_email_domain_ascii', 'pg_email_one_spelling', 'pg_email_domain_spellings', 'pg_email_address_matches'),
	'includes/fn/forms.php'       => array('pg_liveform_single_values'),
	'includes/fn/auth.php'        => array('pg_liveform_email_spelling', 'pg_member_register', 'pg_member_email_repeat_ok', 'pg_member_text_lengths', 'pg_member_activate'),
) as $file => $names) {
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match);
		eval(sign_up_doors_source($match[0]));
	}
}

// What a door leaves for after the answer is kept and run once the answer is
// read.
foreach (array('account_existence', 'link_request', 'email_confirmation', 'membership_activation') as $file) {
	eval('?>' . str_replace(
		array('mysqli_affected_rows(db::$con)', 'register_shutdown_function(', 'pg_link_request_answer_out();'),
		array('mysqli_affected_rows_stand_in()', 'sign_up_doors_later(', ''),
		sign_up_doors_source(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php'))));
}

function sign_up_doors_later($function, ...$arguments) { S::$in['later'][] = array($function, $arguments); }

$_SESSION = array('software' => array('liveforms' => array()));

// The button of the link's page: "form" is what was entered, "stands" what
// the page holds. Answers the errors, or the stored contact and consents.
if (S::$in['door'] === 'link') {
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		echo json_encode(array('skipped' => true));
		exit;
	}

	require_once __DIR__ . '/contact_insert_stand_in.php';
	define('ENCRYPTION_KEY', 'a key of the test');
	define('REGISTRATION_CONTACT_GROUP_ID', 0);
	define('REMEMBER_ME', false);

	require_once __DIR__ . '/sqlite.php';
	require_once PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php';
	S::$pdo = pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return 900; }));
	$_SESSION['software'] += S::$in['session'] ?? array();
	S::$pdo->exec("CREATE TABLE contacts (id INTEGER PRIMARY KEY, first_name TEXT, last_name TEXT, email_address TEXT, opt_in TEXT, mobile_phone TEXT DEFAULT '', company TEXT DEFAULT '', timestamp INT)");
	S::$pdo->exec('CREATE TABLE consent_log (id INTEGER PRIMARY KEY, created_at INT, person_token TEXT, user_id INT, contact_id INT, channel TEXT, purpose TEXT, status TEXT, source TEXT, ip TEXT, user_agent TEXT)');

	function db($sql) { S::$pdo->exec($sql); }
	function pg_consent_log_ready() { return true; }
	function pg_consent_category_letters() { return array(); }
	function pg_contact_unasked_ready() { return false; }
	function pg_cf_contact_fields() { return array('mobile_phone' => 'Mobile', 'company' => 'Company'); }
	function pg_audit_label_of($table, $row) { return $row['email_address']; }
	function pg_log_lang($text) { return lang($text); }
	function pg_audit_site_record($action, $table, $id, $before = array(), $label = null) { S::$done[] = 'audit ' . $action . ' ' . $table . ' ' . $label; }
	function pg_audit_fetch($table, $id) { return array(); }
	function pg_lead_session_is_staff($software, $panel_access) { return !empty($software['ghost']); }
	function get_token_field() { return ''; }
	function pg_audience_door_join($contact_id, $group_id) {}
	function pg_sign_up_start_page_id() { return 0; }
	function create_member_user($data) { S::$done[] = 'account ' . $data['username']; return 9; }
	function get_unique_username($name) { return $name; }
	function pg_user_email_verified_stamp($user_id) {}
	function pg_ad_conversion_registration($user_id, $email) {}
	function pg_mail_bounce_clear($address) { S::$done[] = 'unblocked ' . $address; }
	function pg_session_sign_in($user_id, $username) {}
	function pg_login_set_device_cookie($user_id, $remember) {}
	function connect_user_to_order() {}
	function pg_member_registration_notice() {}
	function pg_announce_consent_changed($id, $row) {}
	function pg_consent_sms_contact_known($contact_id) { return strlen((string) S::$pdo->query('SELECT mobile_phone FROM contacts WHERE id = ' . (int) $contact_id)->fetchColumn()) > 9; }

	foreach (array(
		'includes/fn/privacy.php'         => array('pg_privacy_normalize_email', 'pg_privacy_person_token', 'pg_privacy_is_person_token', 'pg_consent_log_purposes', 'pg_consent_log_purpose_valid', 'pg_consent_log_statuses', 'pg_consent_log_sources', 'pg_consent_log_row', 'pg_consent_log_record', 'pg_consent_log_person_where', 'pg_consent_log_rows', 'pg_consent_log_current', 'pg_consent_log_change', 'pg_consent_log_changes', 'pg_consent_log_resubscribes', 'pg_consent_contact_opt_in', 'pg_consent_sms_answers', 'pg_consent_log_source_valid', 'pg_consent_log_submission', 'pg_consent_log_mail_waits', 'pg_consent_answer_origin', 'pg_consent_staff_session', 'pg_consent_log_answers', 'pg_consent_log_proving_sources'),
		'includes/fn/contact_unasked.php' => array('pg_contact_opt_in_columns', 'pg_contact_opt_in_sql', 'pg_contact_answered_sql', 'pg_contact_refused_sql'),
		'includes/fn/auth.php'            => array('pg_member_consent_answers', 'pg_member_sign_up_taken', 'pg_member_register_write'),
		'includes/fn/email_answers_unproven.php' => array('pg_email_unproven_opt_in', 'pg_email_opt_in_write', 'pg_email_answers_kept'),
		'includes/fn/email_preference_lists.php' => array('pg_email_contacts_where'),
	) as $file => $names) {
		$source = str_replace('mysqli_insert_id(db::$con)', 'mysqli_insert_id_stand_in()', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file));

		foreach ($names as $name) {
			preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match);
			eval(sign_up_doors_source($match[0]));
		}
	}

	foreach (S::$in['others'] ?? array() as $id => $opt_in) {
		S::$pdo->exec("INSERT INTO contacts (id, email_address, opt_in) VALUES (" . (int) $id . ", 'ada@example.org', '" . $opt_in . "')");
	}

	foreach (S::$in['log'] ?? array() as $said) {
		pg_consent_log_record($said + array('channel' => 'email', 'purpose' => 'marketing', 'email' => 'ada@example.org', 'announce' => false));
	}

	$said_before = count(S::$in['log'] ?? array());
	$row = array('id' => 1, 'email' => 'ada@example.org', 'created_at' => 500, 'data' => S::$in['form'] + array('address' => 'ada@example.org', 'answered_at' => 500));
	$form = new liveform('sign_up_confirmation');

	foreach (S::$in['stands'] + array('password' => 'Secret-1234', 'password_verify' => 'Secret-1234') as $name => $value) {
		$form->assign_field_value($name, $value);
	}

	if (!pg_sign_up_fields_ok($row, $form, false)) {
		echo json_encode(array('errors' => array_filter($form->field_error_texts()), 'done' => S::$done));
		exit;
	}

	pg_sign_up_confirm($row, str_repeat('a', 64), $form);

	echo json_encode(array(
		'contact'  => S::$pdo->query('SELECT first_name, last_name, opt_in, mobile_phone, company FROM contacts WHERE id = (SELECT MAX(id) FROM contacts)')->fetch(PDO::FETCH_ASSOC),
		'opt_ins'  => S::$pdo->query('SELECT opt_in FROM contacts ORDER BY id')->fetchAll(PDO::FETCH_COLUMN),
		'waits'    => pg_email_answers_kept(S::$pdo->query('SELECT * FROM consent_log')->fetchAll(PDO::FETCH_ASSOC), 9),
		'consents' => array_map(function ($consent) {
			return $consent['channel'] . ':' . $consent['purpose'] . ' ' . $consent['status'] . ' ' . $consent['source'] . ' ' . (((int) $consent['created_at'] === 500) ? 'then' : 'now');
		}, S::$pdo->query('SELECT * FROM consent_log WHERE id > ' . $said_before . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)),
		'done'     => S::$done,
	));
	exit;
}

if (S::$in['door'] === 'username') {
	echo json_encode(pg_sign_up_username_taken(array('email' => 'ada@example.org', 'data' => S::$in['form'])));
	exit;
}

$form = new liveform((S::$in['door'] === 'sign_up') ? 'register' : 'membership_entrance');

foreach (S::$in['form'] as $name => $value) {
	$form->assign_field_value($name, $value);
}

$answer = (S::$in['door'] === 'sign_up') ? pg_member_register($form, array('opt_in_asked' => true)) : pg_member_activate($form);
$before = S::$done;

$out = array(
	'answer' => $answer,
	'errors' => $form->field_error_texts(),
	'form'   => $_SESSION['software']['liveforms'],
	'before' => $before,
);

S::$done = array();

foreach (S::$in['later'] ?? array() as $work) {
	call_user_func_array($work[0], $work[1]);
}

$out['after'] = S::$done;

echo json_encode($out);
