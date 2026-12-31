<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Forms sent signed out with the address of an account, for
 * tests/form_account_test.php: the product's own decision and its hourly
 * hold, with stand-ins for the database, the clock and email(). Prints the
 * e-mails as JSON. A process of its own, because the test runner has the
 * real functions.
 * Usage: php form_account_known_run.php <case as base64 JSON>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgFormAccountKnown;

if (PHP_SAPI !== 'cli') {
	exit;
}

$case = json_decode(base64_decode($argv[1]), true) + array('access' => false, 'binned' => false, 'enabled' => true, 'member' => '', 'member_end' => '', 'folder_end' => '', 'pass' => 0, 'fee' => null, 'account' => 5, 'kept' => '', 'folder' => 4, 'left' => false, 'offer' => 'SPRING');

foreach (array('PG_FUNCTIONS_DIR' => dirname(dirname(__DIR__)) . '/pinegrap', 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap', 'URL_SCHEME' => 'https://',
	'HOSTNAME_SETTING' => 'shop.example.com', 'ORGANIZATION_NAME' => 'Shop', 'EMAIL_ADDRESS' => 'shop@example.com') as $name => $value) {
	define($name, $value);
}

class state
{
	public static $case;
	public static $now = 1800003599;
	public static $rate = array();
	public static $mails = array();
}

state::$case = $case;

// --- stand-ins ---------------------------------------------------------------

function time() { return state::$now; }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad((array) $text['vars'], 2, ''), $text['string']) : $text; }
function get_absolute_time($time) { return date('Y-m-d', $time['timestamp']); }
function pg_order_mail_lang($order, $build) { return $build(); }
function pg_form_payment_ready() { return true; }
function pg_contact_since_sql($table, $contacts, $alias = '', $keep = '') { return ''; }
function pg_form_payment_ended_sql($table = 'forms') { return "''"; }
function pg_form_payment_taken_back_sql($table = 'forms') { return '0'; }
function pg_email_address_sql($column, $address) { return $column . " = '" . $address . "'"; }
function pg_schema_has($table, $column) { return true; }
function pg_encryption_key_own() { return 'key'; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }
function db_value($sql)
{
	if (strpos($sql, 'gives_waiting') !== false) {
		return state::$case['kept'];
	}

	if (strpos($sql, 'FROM aclfolder') !== false) {
		return state::$case['folder_end'];
	}

	if (strpos($sql, 'FROM folder') !== false) {
		return state::$case['folder'];
	}

	if (strpos($sql, 'FROM offers') !== false) {
		return state::$case['offer'];
	}

	return (strpos($sql, "'k@example.com'") !== false) ? state::$case['account'] : '';
}
function pg_site_lang($build, $own = false) { return $build(); }
function pg_user_enabled_sql($alias = '') { return ''; }
function pg_folders_right_refused_ids($ids, $person) { return state::$case['left'] ? $ids : array(); }
function pg_folder_binned($folder_id) { return state::$case['binned']; }
function pg_folder_private_access($folder_id, $user_id, $role) { return array('access' => state::$case['access'], 'expired' => false); }
function get_page_name($page_id) { return 'newsletter'; }
function encode_url_path($path) { return $path; }
function _pg_sw_page_base() { return '/'; }
function pg_sw_page_is_visual($page_id) { return true; }
function pg_url_with_send_to($url, $back) { return $url; }
function pg_tr_script_url($url) { return $url; }
function pg_sw_sign_in_url($back, $fallback, $type, $designed, $page_id) { return '/sign-in?send_to=' . urlencode($back); }
function email($mail) { state::$mails[] = $mail; return true; }

function db_items($sql) { return array(array('id' => 1, 'type' => 'email address', 'contact_field' => '', 'data' => 'k@example.com')); }

function db_item($sql)
{
	if (strpos($sql, 'FROM aclfolder') !== false) {
		return state::$case['folder_end'] ? array('rights' => 1, 'expiration_date' => state::$case['folder_end']) : null;
	}

	if (strpos($sql, 'FROM forms') !== false) {
		return state::$case['fee'] ? state::$case['fee'] + array('id' => 8, 'page_id' => 3, 'reference_code' => 'AB12', 'contact_id' => 80, 'fee_ended' => '', 'member_id' => '') : null;
	}

	if (strpos($sql, 'FROM user') !== false) {
		return state::$case['enabled'] ? array('role' => 3, 'member_id' => state::$case['member'], 'expiration_date' => state::$case['member_end']) : null;
	}

	return null;
}

function waf_rate_hold($subject, $scope) { state::$rate[$subject . $scope] = array('hits' => 1, 'window_start' => time()); }

function waf_rate_hold_state($subject, $scope, $seconds)
{
	$row = state::$rate[$subject . $scope] ?? null;

	return ($row && ($row['window_start'] + $seconds > time())) ? $row : array('hits' => 0, 'window_start' => 0);
}

function waf_rate_record($subject, $scope, $seconds)
{
	$start = time() - (time() % $seconds);
	$row = state::$rate[$subject . $scope] ?? array('hits' => 0, 'window_start' => $start);
	$hits = ($row['window_start'] < $start) ? 1 : $row['hits'] + 1;
	state::$rate[$subject . $scope] = array('hits' => $hits, 'window_start' => $start);

	return $hits;
}

// --- the product's functions -------------------------------------------------

$sources = '';

foreach (array('form_account_mails', 'form_gives', 'form_paid_link', 'form_mails', 'form_payments', 'custom_form') as $file) {
	$sources .= str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php')) . "\n";
}

foreach (array('pg_form_account_private_left_out', 'pg_form_account_left_out', 'pg_form_account_known_turn', 'pg_form_account_known_mail',
	'pg_form_payment_state', 'pg_cf_quiz_passed', 'pg_cf_record_submitter_address', 'pg_form_gives_ready', 'pg_form_gives_column', 'pg_form_gives_kept', 'pg_form_gives_has_days', 'pg_form_account_fee_gift', 'pg_form_account_member_left_out', 'pg_form_account_given_since', 'pg_cf_private_expiry_date',
	'pg_form_account_fee_waits', 'pg_form_account_paid_link', 'pg_form_account_paid_mail', 'pg_form_account_gift_missing', 'pg_form_account_staff_line', 'pg_form_account_waits_line', 'pg_form_account_not_given_line', 'pg_form_paid_link_token', 'pg_form_paid_link_url', 'pg_form_paid_link_state') as $name) {
	if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $sources, $match)) {
		eval('namespace PgFormAccountKnown; ' . $match[0]);
	}
}

foreach ($case['forms'] as $form) {
	pg_form_account_known_mail(5, 'k@example.com', $form + array('page_id' => 3));
	state::$now += $case['pass'];
}

$waits = pg_form_account_fee_waits(8);
pg_form_account_paid_mail(8, array());

$gift = pg_form_account_fee_gift(8);

echo json_encode(array('mails' => state::$mails, 'waits' => $waits, 'gives' => $gift['wait'] ?? array(), 'signed' => pg_form_paid_link_state(array('f' => 8, 's' => pg_form_paid_link_token(8, $gift['paid_at'] ?? 0, 'k@example.com', 'key')), $gift, array('user_id' => 5, 'proven' => true), 'key'), 'staff' => pg_form_account_staff_line(8)));
