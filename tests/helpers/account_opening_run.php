<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The parts of custom_form.php and submit_order.php that open an account, and
 * what the next page and the mails draw of it, for tests/account_opening_test.php:
 * the product's own lines with stand-ins for the database, the session and the
 * mail. Prints as JSON what the visitor got. A process of its own, because the
 * test runner has the real functions.
 * Usage: php account_opening_run.php <case as base64 JSON>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgAccountOpening;

if (PHP_SAPI !== 'cli') {
	exit;
}

// hidden: the setting; address: none, known, unproven, blocked or held;
// next_open: the form's next page is open to everybody.
$case = json_decode(base64_decode($argv[1]), true) + array('door' => 'form', 'hidden' => true, 'address' => 'none', 'kiosk' => false,
	'staff' => false, 'user_email' => '', 'next_open' => true, 'next' => 0, 'asks' => 1, 'member' => '', 'waits' => false, 'ghost' => false);

foreach (array('PG_FUNCTIONS_DIR' => dirname(dirname(__DIR__)) . '/pinegrap', 'PATH' => '/', 'URL_SCHEME' => 'https://', 'HOSTNAME' => 'shop.example.com',
	'ORGANIZATION_NAME' => 'Shop', 'EMAIL_ADDRESS' => 'shop@example.com', 'REGISTRATION_CONTACT_GROUP_ID' => 0, 'USER_LOGGED_IN' => $case['staff'] || ($case['user_email'] !== ''),
	'USER_EMAIL_ADDRESS' => $case['user_email'], 'USER_ID' => 3) as $name => $value) {
	define($name, $value);
}

class state
{
	public static $case;
	public static $made = 0;
	public static $sign_ins = 0;
	public static $cookies = 0;
	public static $mails = array();
	public static $after = array();
	public static $location = '';
	public static $told_known = 0;
	public static $kept = array();
	public static $record = null;
}

state::$case = $case;
$_SESSION = $case['kiosk'] ? array('software' => array('kiosk' => array('enabled' => true))) : array('software' => array());
$_POST = array('page_id' => 3);

// --- stand-ins ---------------------------------------------------------------

function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_config_text($name) { return state::$case['hidden'] ? '1' : ''; }
function pg_user_has_panel_access() { return state::$case['staff']; }
function pg_tr_suspend() { return false; }
function pg_site_lang($build, $own = false) { return $build(); }
function pg_email_one_spelling($email) { return $email; }
function pg_email_address_sql($column, $address) { return $column; }
function pg_email_blocked($email) { return state::$case['address'] === 'blocked'; }
function pg_user_email_verified_at_column() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function get_unique_username($name) { return $name; }
function create_member_user($data) { return state::$made = 9; }
function pg_set_password_link_issue($user_id) { return true; }
function pg_set_password_link($user_id) { return 'https://shop.example.com/set-password?k=' . str_repeat('ab', 32); }
function pg_ad_conversion_registration($user_id, $email) {}
function pg_session_sign_in($user_id, $username, $how) { state::$sign_ins++; $_SESSION['sessionuserid'] = $user_id; }
function pg_login_set_device_cookie($user_id, $remember, $cookie = true) { state::$cookies++; }
function connect_user_to_order() {}
function pg_ignore_user_abort($on) {}
function pg_finish_request() { return false; }
function pg_log_lang($text) { return ''; }
function log_activity($text, $user = '') {}
function email($mail) { state::$mails[] = array($mail['to'], $mail['subject'], $mail['body']); return true; }
function pg_page_view_access($page_id, $page_folder) { return state::$case['next_open']; }
function pg_form_sent_once_remember($url) {}
function build_url($url) { return $url['url'] . '?' . http_build_query($url['parameters']); }
function get_page_name($page_id) { return 'thank-you'; }
function pg_sw_page_widget($page_id, $type) { return false; }
function output_error($text) { exit($text); }
function header($line) { state::$location = $line; }
function register_shutdown_function($work) { state::$after[] = $work; }
function pg_order_access_opens_account($switch, $lines) { return (bool) $switch; }
function pg_order_receipt_notes($order_id) { return array('members' => (state::$case['member'] !== '') ? array(5 => array('number' => state::$case['member'])) : array()); }
function pg_order_receipt_before_lines($given = null) { return $given !== true; }
function pg_order_receipt_member_text($notes, $id) { return '  Member ID: ' . $notes['members'][$id]['number'] . "\n"; }
function pg_order_access_waiting($order_id) { return array('reason' => state::$case['waits'] ? 'unproven' : ''); }
function pg_order_rights_user_id($order) { return (int) $order['user_id']; }
function db($sql) { if (strpos($sql, 'UPDATE forms') !== false) { state::$record = state::$made; } return true; }
function db_item($sql) { return array('id' => 7, 'user_id' => 9, 'contact_id' => 0, 'type' => ''); }

function db_value($sql)
{
	if (strpos($sql, 'auto_registration') !== false) {
		return state::$case['asks'];
	}

	if (strpos($sql, 'FROM page') !== false) {
		return state::$case['next'];
	}

	return ((strpos($sql, 'FROM user') !== false) && in_array(state::$case['address'], array('known', 'unproven'), true)) ? 5 : '';
}

function db_q($sql, $values = array())
{
	if (strpos($sql, 'page_type') !== false) {
		return new \ArrayIterator(array(array('page_type' => 'standard')));
	}

	return new \ArrayIterator(in_array(state::$case['address'], array('known', 'unproven'), true)
		? array(array('user_id' => 5, 'user_email_verified_at' => (state::$case['address'] === 'known') ? 1 : 0)) : array());
}

function mysqli_fetch_assoc($rows) { return $rows->valid() ? $rows->current() : null; }

// Counted here; what it sends is tests/form_account_test.php's.
function pg_form_record_link_keep($user_id, $email, $url, $records) { state::$kept[] = $records; return true; }
function pg_order_made_forms_unnamed($order_id) { return array(4 => 0); }
function pg_form_account_known_mail($user_id, $email, $form) { state::$told_known++; }

// --- the product's lines -----------------------------------------------------

function source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

function between($text, $from, $to)
{
	$start = strpos($text, $from);
	$end = ($start === false) ? false : strpos($text, $to, $start);

	if ($end === false) {
		exit('not found: ' . $from . ' .. ' . $to);
	}

	return preg_replace('/^\s*require_once\(.*$/m', '', substr($text, $start, $end - $start));
}

require_once(__DIR__ . '/function_text.php');
\pg_test_functions_define(array(
	'includes/fn/account_opening.php' => array_keys(\pg_test_functions_of_file('includes/fn/account_opening.php')),
	'includes/fn/account_existence.php' => array('pg_account_existence_hidden'),
	'includes/fn/form_account.php' => array_keys(\pg_test_functions_of_file('includes/fn/form_account.php')),
	'includes/fn/form_account_mails.php' => array('pg_form_account_after_answer', 'pg_form_account_tell_new', 'pg_form_account_tell_known', 'pg_form_account_own_mail_due', 'pg_form_account_link_carried'),
	'includes/fn/custom_form.php' => array('pg_cf_email_is_someone_else', 'pg_cf_new_account_recipient', 'pg_cf_new_account_for_submitter', 'pg_cf_new_account_email', 'pg_cf_new_account_mailing',
		'pg_cf_new_account_link_mailed', 'pg_cf_new_account_link', 'pg_cf_new_account_plain_text', 'pg_cf_new_account_html', 'pg_cf_confirmation_shows_message'),
	'includes/fn/auth.php' => array('pg_order_receipt_audience', 'pg_order_new_account_for_customer', 'pg_order_receipt_new_account', 'pg_order_new_account_entry', 'pg_order_new_account_link_mailed',
		'pg_order_new_account_email', 'pg_order_new_account_drawn_for_customer', 'pg_order_new_account_link', 'pg_order_new_account_block'),
	'includes/fn/privacy.php' => array('pg_privacy_is_person_token'),
	'includes/fn/order_completion.php' => array('pg_order_auto_register_none', 'pg_order_auto_register_action', 'pg_order_auto_register'),
), 'PgAccountOpening', function ($code) { return preg_replace('/^\s*require_once.*$/m', '', $code); });

function pg_form_part_confirmation($page_id, $widget_id)
{
	return array();
}

function form_block($html)
{
	return $html
		? pg_cf_new_account_html(pg_cf_new_account_email(8), pg_cf_new_account_link(8), pg_cf_new_account_for_submitter(), pg_cf_new_account_link_mailed(8)) . pg_account_opening_block(pg_account_opening_form_told(8), true)
		: pg_cf_new_account_plain_text(pg_cf_new_account_email(8), pg_cf_new_account_link(8), true, pg_cf_new_account_link_mailed(8)) . pg_account_opening_block(pg_account_opening_form_told(8), false);
}

function order_block($html)
{
	return pg_order_new_account_block(pg_order_new_account_email(), pg_order_new_account_link(), pg_order_new_account_drawn_for_customer(), $html, $html && pg_order_new_account_link_mailed())
		. pg_account_opening_block(pg_account_opening_order_told(), $html);
}

$drawn = array();

if ($case['door'] === 'form') {
	$form = source('custom_form.php');
	$auto_registration = $case['asks'];
	$contact_group_id = $offer_id = $membership = $private = 0;
	$sql_update_contact = $contact_id = $user_id = '';
	$form_address_outcome = ($case['address'] === 'held') ? 'hold' : '';
	$form_id = 8;
	$connect_to_contact = 'false';
	$quiz_passed = true;
	$form_fee = null;
	$private_folder_id = $private_days = $membership_days = 0;
	$confirmation_type = ($case['next'] > 0) ? 'page' : 'message';
	$confirmation_page_id = $case['next'];
	$send_to = '/form';
	$sent_form = array('widget' => 0);
	$reference_code = 'AB12';

	eval('namespace PgAccountOpening; ' . between($form, '    // What the page asked for, whatever', "    if (\$form_address_outcome !== '') {"));
	$submitter_email_address = 'a@example.com';
	eval('namespace PgAccountOpening; ' . between($form, '    $auto_registration_existing_user_found = false;', "    // What the form gives: the offer's key code"));
	// The sender's copy.
	pg_cf_new_account_mailing(true);
	$drawn['copy'] = form_block(false);
	pg_cf_new_account_recipient(false);
	$drawn['watcher'] = form_block(true);
	pg_cf_new_account_recipient(true);
	pg_cf_new_account_mailing(false);
	eval('namespace PgAccountOpening; ' . between($form, '    // The note of every address is the same', '    // If the user is allowed to select to be a watcher'));
	eval('namespace PgAccountOpening; ' . between($form, '    if (pg_cf_confirmation_shows_message($confirmation_type, $confirmation_page_id)', "\n// else an error does exist"));
	$session = $_SESSION;
	$drawn['page'] = form_block(true);
	$drawn['page again'] = isset($_SESSION['software']['custom_form_auto_registration'][8]);
	$_SESSION = $session;
	$drawn['message'] = pg_form_account_message_html();
} else {
	$order = source('submit_order.php');
	$auto_registration = $case['asks'];
	$ghost = $case['ghost'];
	$products = $return_customer = array();
	$contact_id = 0;
	$user_id = '';
	$billing_email_address = 'a@example.com';
	$registration = pg_order_auto_register_none();
	eval('namespace PgAccountOpening; ' . between($order, '    // On a site that does not say whether', "    // The affiliate's commission is a value of the order"));

	foreach (array('customer', 'store') as $audience) {
		pg_order_receipt_audience($audience);
		pg_order_receipt_new_account($registration['account']);
		$drawn[$audience] = order_block(false);
		$drawn[$audience . ' same'] = pg_account_opening_same_receipt(7);
	}

	pg_order_receipt_new_account(false);
	pg_order_receipt_audience('screen');

	if (!empty($registration['account']['one_answer'])) {
		pg_account_opening_order_mail(7, 1001, $billing_email_address, $registration['account']);
	}

	eval('namespace PgAccountOpening; ' . between($order, '    // An account opened in kiosk mode is handed over', '    // The order is on the account now'));
	$session = $_SESSION;
	$drawn['page'] = order_block(true);
	$drawn['page same'] = pg_account_opening_same_receipt(7);
	$drawn['order account'] = $user_id;
}

$before = count(state::$mails);

foreach (state::$after as $work) {
	$work();
}

echo json_encode(array(
	'seen' => array('session' => $session, 'location' => state::$location, 'sign_ins' => state::$sign_ins, 'cookies' => state::$cookies, 'drawn' => $drawn, 'mails before the answer' => $before),
	'made' => state::$made,
	'mails' => state::$mails,
	'told_known' => state::$told_known,
	'kept' => state::$kept,
	'record' => state::$record,
));
