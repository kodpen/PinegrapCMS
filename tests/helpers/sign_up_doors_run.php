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
 *        door consents: answers, rows; door username: form is the request's data>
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

foreach (array('CAPTCHA' => false, 'STRONG_PASSWORD' => false, 'ORGANIZATION_NAME' => 'My Shop', 'EMAIL_ADDRESS' => 'shop@example.com', 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap',
	'URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'shop.example', 'FORGOT_PASSWORD_LINK' => true, 'MEMBER_ID_LABEL' => 'Member ID') as $name => $value) {
	define($name, $value);
}

class S
{
	public static $in;
	public static $done = array();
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
function pg_member_register_write($form, $opts, $email) { S::$done[] = 'account ' . $email; $form->remove(); return array('ok' => true, 'user_id' => 9, 'contact_id' => 8); }
function pg_member_activate_write($form, $opts, $contact_id, $email) { S::$done[] = 'membership ' . $email; return array('ok' => true, 'user_id' => 9, 'contact_id' => 8); }
function db_items($sql) { return array(); }
function mysqli_affected_rows_stand_in() { return 1; }

function db_value($sql)
{
	if (strpos($sql, '_LOCK(') !== false) {
		return 1;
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
	if (preg_match('/^INSERT IGNORE INTO (\w+)/', $sql, $table)) {
		S::$done[] = 'row ' . $table[1] . ' ' . (($table[1] === 'email_confirmations') ? $values[2] . ' ' . $values[3] : $values[1]);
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
	'includes/fn/auth.php'        => array('pg_liveform_email_spelling', 'pg_member_register', 'pg_member_username_free', 'pg_member_email_repeat_ok', 'pg_member_text_lengths', 'pg_member_activate'),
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

if (S::$in['door'] === 'consents') {
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');

	foreach (array('pg_consent_log_current', 'pg_consent_log_change', 'pg_consent_log_changes') as $name) {
		preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match);
		eval($match[0]);
	}

	function pg_consent_log_purpose_valid($channel, $purpose) { return true; }
	function pg_consent_log_rows($person) { return S::$in['rows'] ?? array(); }
	function pg_consent_log_record($event) { S::$done[] = $event; return 1; }

	pg_sign_up_consents(array('email' => 'ada@example.org', 'user_id' => 9), S::$in['answers'], 500);
	echo json_encode(S::$done);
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
