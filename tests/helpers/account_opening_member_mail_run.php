<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the e-mail of pg_account_opening_order_mail() reads of a membership an
 * order sold a guest whose address has an account nobody proved: the product's
 * own functions over one order (50, contact 7) and that account (75, contact
 * 1), for tests/account_opening_test.php. Prints as JSON the member number and
 * whether the membership waits, in the e-mail and in the receipt before it, and
 * how many e-mails the same order makes without an address.
 * Usage: php account_opening_member_mail_run.php <the account's last day> <the order's contact's last day>
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOpeningMemberMail;

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

class state
{
	public static $audience = 'screen';
	public static $contacts = array();
	public static $told = array();
	public static $mails = 0;
}

state::$contacts = array(1 => array('member_id' => 'M-1', 'expiration_date' => $argv[1]), 7 => array('member_id' => 'M-7', 'expiration_date' => $argv[2]));

function lang($text) { return $text; }
function email($mail) { state::$told['body'] = $mail['body']; state::$mails++; }
function pg_order_receipt_audience($audience = null) { state::$audience = $audience ?? state::$audience; return state::$audience; }
function pg_order_paid_access_open_sql() { return ''; }
function pg_order_item_active_sql() { return ''; }
function pg_order_paid_access_waiting_lines($order_id) { return array(); }
function pg_credit_points_order_refunded($order_id) { return array('returned' => array()); }
function pg_order_folder_access_held(array $lines, array $returned) { return $lines; }
function pg_order_rights_contact_id($user_id, $contact_id) { return ((int) $user_id === 75) ? 1 : (int) $contact_id; }
function pg_contact_since_of($table, $id, $contact_id) { return (int) $contact_id; }
function db_value($sql) { return 'M-7'; }
function db_items($sql) { return array(array('order_item_id' => 5, 'membership_renewal' => 365, 'quantity' => 1)); }
function db_item($sql) { return (preg_match("/FROM contacts WHERE id = '(\d+)'/", $sql, $found) === 1) ? state::$contacts[(int) $found[1]] : null; }
function pg_order_access_waiting($order_id) { return array('reason' => pg_order_access_membership_waits($order_id, 7, 75) ? 'unproven' : ''); }
function pg_order_receipt_notes($order_id)
{
	return array('members' => (pg_order_access_waiting($order_id)['reason'] === '') ? array(5 => array('number' => 'M-7', 'where' => '', 'url' => '')) : array());
}
function pg_order_receipt_member_text($notes, $id) { return 'Member ID: ' . $notes['members'][$id]['number']; }
function pg_site_lang($build, $visitor = false) { return $build(); }
function pg_form_account_after_answer($do) { $do(); }

foreach (array('ORGANIZATION_NAME' => 'Shop', 'EMAIL_ADDRESS' => 'shop@example.com') as $name => $value) {
	define($name, $value);
}

require_once(__DIR__ . '/function_text.php');

foreach (array(
	'order_receipt_notes.php' => array('pg_order_receipt_member_after', 'pg_order_receipt_before_lines'),
	'order_access_account.php' => array('pg_order_access_membership_units', 'pg_order_access_membership_missing', 'pg_order_access_membership_waits'),
	'account_opening.php' => array('pg_account_opening_order_mail', 'pg_account_opening_order_mail_parts'),
	'order_completion.php' => array('pg_order_membership_lifetime', 'pg_order_membership_counted_end', 'pg_order_extended_until', 'pg_order_membership_renewal_until'),
) as $file => $names) {
	foreach ($names as $name) {
		// The modules a function reads for itself are the stand-ins above.
		eval('namespace PgOpeningMemberMail; ' . preg_replace('/^\s*require_once.*$/m', '', \pg_test_function_text('includes/fn/' . $file, $name)));
	}
}

pg_order_receipt_audience('customer');
state::$told['receipt_waits'] = pg_order_access_waiting(50)['reason'] !== '';
pg_order_receipt_audience('screen');
pg_account_opening_order_mail(50, 1001, 'a@example.com', array('user_id' => 0));
state::$told['page_waits'] = pg_order_access_waiting(50)['reason'] !== '';

state::$mails = 0;
pg_account_opening_order_mail(50, 1001, '', array('user_id' => 0));
state::$told['mails_without_address'] = state::$mails;

echo json_encode(state::$told);
