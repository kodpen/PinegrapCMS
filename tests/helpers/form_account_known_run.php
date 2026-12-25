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

$case = json_decode(base64_decode($argv[1]), true) + array('access' => false, 'binned' => false, 'enabled' => true, 'member' => '', 'pass' => 0, 'fee' => null, 'account' => 5);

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
function lang($text) { return is_array($text) ? str_replace('{var:1}', implode('', (array) $text['vars']), $text['string']) : $text; }
function pg_order_mail_lang($order, $build) { return $build(); }
function pg_form_payment_ready() { return true; }
function pg_form_payment_ended_sql($table = 'forms') { return "''"; }
function pg_email_address_sql($column, $address) { return $column . " = '" . $address . "'"; }
function db_value($sql) { return (strpos($sql, "'k@example.com'") !== false) ? state::$case['account'] : ''; }
function pg_site_lang($build, $own = false) { return $build(); }
function pg_user_enabled_sql($alias = '') { return ''; }
function pg_folder_binned($folder_id) { return state::$case['binned']; }
function pg_folder_private_access($folder_id, $user_id, $role) { return array('access' => state::$case['access'], 'expired' => false); }
function pg_cf_private_expiry_date($today, $days) { return ''; }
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
	if (strpos($sql, 'FROM forms') !== false) {
		return state::$case['fee'] ? state::$case['fee'] + array('page_id' => 3, 'fee_ended' => '') : null;
	}

	if (strpos($sql, 'FROM user') !== false) {
		return state::$case['enabled'] ? array('role' => 3, 'member_id' => state::$case['member']) : null;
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

foreach (array('form_account_mails', 'form_mails', 'form_payments', 'custom_form') as $file) {
	$sources .= str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php')) . "\n";
}

foreach (array('pg_form_account_private_left_out', 'pg_form_account_left_out', 'pg_form_account_known_turn', 'pg_form_account_known_mail',
	'pg_form_payment_state', 'pg_cf_quiz_passed', 'pg_cf_record_submitter_address', 'pg_form_account_fee_waits', 'pg_form_account_paid_mail') as $name) {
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

echo json_encode(array('mails' => state::$mails, 'waits' => $waits));
