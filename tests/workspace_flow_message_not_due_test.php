<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an SMS or a WhatsApp message to the person of a run's record
 * (ws_step_sms_person(), ws_step_whatsapp_person()) in a run one of the
 * shop's automatic e-mails' moments started: it asks what the e-mail box asks
 * before it writes, and finds the number of whoever left a cart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Who the two boxes of a left cart's run write to, read by the real
 * functions in a process of its own.
 *
 * @param array $world cart (its row, null for a gone one), phone (typed in the
 *                     cart), mobile (the contact's), lapsed, readable
 * @return array|null sms, whatsapp (with an e-mail in its place), said (why
 *                    the WhatsApp box sent nothing, '' when something goes)
 */
function workspace_flow_message_persons(array $world)
{
	return pg_test_php_run('$world = ' . var_export($world + array('cart' => array(), 'phone' => '', 'mobile' => '', 'lapsed' => false, 'readable' => true), true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('ECOMMERCE', true);
$world['cart'] += array('id' => 7, 'status' => 'incomplete', 'contact_id' => 5, 'order_date' => 1, 'reference_code' => 'CARTCODE77', 'contact_email_address' => 'ece@example.com');

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes((string) $text); }
function db_item($sql) {
	global $world;
	if (strpos($sql, 'orders.reference_code') !== false) { return $world['cart']; }
	if (strpos($sql, 'mobile_phone') !== false) { return array('mobile_phone' => $world['mobile'], 'home_country' => 'TR', 'business_country' => ''); }
	if (strpos($sql, 'billing_phone_number') !== false) { return array('billing_phone_number' => $world['phone'], 'billing_country' => 'TR', 'type' => ''); }
	if (strpos($sql, 'billing_email_address') !== false) { return array('email' => '', 'contact_id' => 5, 'type' => ''); }
	throw new Exception('db_item: ' . $sql);
}
function db_value($sql) {
	if (strpos($sql, 'SELECT orders.id FROM orders WHERE') === 0) { return 7; }
	if (strpos($sql, 'SELECT id FROM email_campaigns') === 0) { return null; }
	throw new Exception('db_value: ' . $sql);
}
function pg_contact_since_rows($table, $rows) { return $rows; }
function pg_contact_since_of($table, $id, $contact_id) { return (int) $contact_id; }
function pg_cart_left_ordered_since($order) { return false; }
function pg_abandoned_order_lines_sql($active) { return '1 = 1'; }
function pg_order_item_active_sql() { return ''; }
function pg_abandoned_order_places_lapsed($id) { global $world; return $world['lapsed']; }
function pg_email_campaign_account_disabled($action, $email) { return false; }
function pg_auto_campaign_order_language($id) { return ''; }
function pg_order_cancellation_mails_customer($row) { return true; }
function pg_order_is_counter_sale($row) { return false; }
function pg_sms_contact_countries($row) { return array((string) ($row['home_country'] ?? '')); }
function pg_sms_number($number, $countries = array()) { return preg_replace('/\D+/', '', (string) $number); }
function ws_step_record_get_read($owner, $kind, $id) { global $world; return $world['readable'] ? array('id' => $id) : null; }
function ws_flow_run_context($run) { return json_decode($run['context'], true); }

$texts = array();

foreach (array('flow_mail_person', 'flow_mail_fields', 'flow_mail_fields_cart', 'flow_sms_box', 'flow_whatsapp_box') as $file) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'));
	preg_match_all('/^function (\w+)\(.*?^\}/ms', (string) preg_replace('/^\s*require_once\(.*$/m', '', $source), $found, PREG_SET_ORDER);

	foreach ($found as $function) {
		$texts[] = function_exists($function[1]) ? '' : $function[0];
	}
}

$texts[] = (string) (preg_match('/^function ws_events_record_of\(.*?^\}/ms', str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/includes/workspace/watch.php')), $found) ? $found[0] : '');
eval(implode("\n", $texts));

$run = array('id' => 9, 'subject_type' => 'contact', 'subject_id' => 5, 'context' => json_encode(array('event' => 'order.abandoned', 'event_payload' => array('id' => 7, 'found_at' => 1900000000))));
$whatsapp = ws_step_whatsapp_person(array('id' => 1), $run, true);

echo json_encode(array(
	'sms'      => ws_step_sms_person(array('id' => 1), $run),
	'whatsapp' => $whatsapp,
	'said'     => ws_step_whatsapp_nothing_goes($whatsapp, true) ? ws_step_whatsapp_nothing_said($whatsapp, true) : '',
));
PHP
	);
}

function test_workspace_flow_message_is_not_sent_for_a_cart_that_was_ordered()
{
	$worlds = array(
		'The cart was ordered or is no longer there, so nothing was sent.' => array('cart' => array('status' => 'complete')),
		'The cart holds nothing that can be ordered now, so nothing was sent.' => array('lapsed' => true),
	);

	foreach ($worlds as $why => $world) {
		$got = workspace_flow_message_persons($world + array('phone' => '+90 532 111 22 44'));

		if ($got === null) {
			return;
		}

		pg_assert_same('', $got['error'] ?? '', 'the boxes ran');
		pg_assert_same(array('', $why), array($got['sms']['number'], $got['sms']['error']), 'the SMS');
		pg_assert_same(array('', ''), array($got['whatsapp']['number'], $got['whatsapp']['email']), 'no WhatsApp message, and no e-mail in its place');
		pg_assert_same($why, $got['said'], 'the run says it once');
	}
}

function test_workspace_flow_message_goes_while_the_cart_is_left()
{
	$got = workspace_flow_message_persons(array('phone' => '+90 532 111 22 44', 'mobile' => '+90 532 999 99 99'));

	if ($got === null) {
		return;
	}

	pg_assert_same(array('905321112244', ''), array($got['sms']['number'], $got['sms']['error']), 'the number typed in the cart comes first');
	pg_assert_same(array('905321112244', 'ece@example.com', ''), array($got['whatsapp']['number'], $got['whatsapp']['email'], $got['said']));
}

function test_workspace_flow_message_of_an_owner_who_may_not_read()
{
	$got = workspace_flow_message_persons(array('readable' => false, 'phone' => '+90 532 111 22 44'));

	if ($got === null) {
		return;
	}

	pg_assert_same('The flow\'s owner may not read the record the run is about, so no SMS was sent.', $got['sms']['error']);
	pg_assert_contains('so no WhatsApp message was sent.', $got['said']);
}

// A cart is left before the billing step as often as after it, so most carts
// hold no number; the e-mail of the same run goes to the contact.
function test_workspace_flow_message_finds_the_contacts_number()
{
	$got = workspace_flow_message_persons(array('mobile' => '+90 532 999 99 99'));

	if ($got === null) {
		return;
	}

	pg_assert_same(array('905329999999', ''), array($got['sms']['number'], $got['sms']['error']));
	pg_assert_same('905329999999', $got['whatsapp']['number']);

	$none = workspace_flow_message_persons(array('mobile' => '+90 532 999 99 99', 'cart' => array('contact_id' => 0)));
	pg_assert_same('', $none['sms']['number'], 'a cart left by whoever had the contact\'s number before');
	pg_assert_contains('no mobile number', $none['sms']['error']);
}
