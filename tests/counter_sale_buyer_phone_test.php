<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the phone a counter sale (orders.type 'local') keeps of the
 * customer picked on Create Order, and for the senders that leave such an
 * order out: SMS surveys, a flow's SMS and WhatsApp boxes, the marketing SMS
 * consent lookup and the ad platforms.
 *
 * The functions that read the database are run as they are written, copied
 * into a namespace whose db_item() and pg_schema_has() answer from the test.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Calls a function that reads the database, on rows of the test's own.
 *
 * @param string $function
 * @param array  $rows      table name => the row db_item() answers from it
 * @param array  $arguments
 * @return mixed
 */
function counter_sale_buyer_phone_call($function, $rows, $arguments)
{
	$space = 'PgCounterSaleBuyerPhoneTest';

	if (!function_exists($space . '\\db_item')) {
		$code = 'namespace ' . $space . ';'
			. ' function db_item($sql) { return preg_match("/FROM (\\w+)/", $sql, $m) && isset($GLOBALS["pg_counter_sale_rows"][$m[1]]) ? $GLOBALS["pg_counter_sale_rows"][$m[1]] : null; }'
			. ' function db_value($sql) { return null; }'
			. ' function pg_order_mail_address($order_id) { return "buyer@example.com"; }'
			. ' function pg_schema_has($table, $column = null) { return true; }'
			. ' function pg_contact_of_person() { return 0; }'
			. ' function ws_step_record_get_read($owner, $kind, $id) { return array("id" => $id); }'
			. ' function ws_flow_run_context($run) { return array("event" => "order.created", "event_payload" => array("id" => 12)); }';

		foreach (array('pg_counter_sale_phone', 'pg_feedback_record_facts', 'pg_sms_checkout_order_sql', 'pg_counter_sale_left_out_sql', 'ws_flow_reservation_over_line', 'ws_step_sms_person', 'ws_step_whatsapp_person') as $name) {
			$code .= "\n" . pg_test_function_source($name);
		}

		eval($code);
	}

	$GLOBALS['pg_counter_sale_rows'] = $rows;

	return call_user_func_array($space . '\\' . $function, $arguments);
}

function test_counter_sale_is_an_order_of_type_local()
{
	pg_assert_true(pg_order_is_counter_sale(array('type' => 'local')));

	foreach (array('online', 'offline', 'marketplace', '', null) as $type) {
		pg_assert_false(pg_order_is_counter_sale(array('type' => $type)), var_export($type, true));
	}

	pg_assert_false(pg_order_is_counter_sale(array()), 'a site without the column');
	pg_assert_false(pg_order_is_counter_sale(null), 'no order');
}

// The order kept the buyer's name only, so the Orders list did not find the
// sale by the customer's number.
function test_counter_sale_phone_is_the_picked_customers()
{
	$contact = array('mobile_phone' => ' 0532 111 22 33 ', 'business_phone' => '02121112233', 'home_phone' => '');
	$picked = array('contact_id' => 5, 'account_id' => 7);

	pg_assert_same('0532 111 22 33', counter_sale_buyer_phone_call('pg_counter_sale_phone', array('contacts' => $contact, 'erp_accounts' => array('phone' => '03120000000')), array($picked)), 'the mobile phone, as written');
	pg_assert_same('02121112233', counter_sale_buyer_phone_call('pg_counter_sale_phone', array('contacts' => array_merge($contact, array('mobile_phone' => null))), array($picked)), 'else the business phone');
	pg_assert_same('03120000000', counter_sale_buyer_phone_call('pg_counter_sale_phone', array('contacts' => array('mobile_phone' => '', 'business_phone' => null, 'home_phone' => ''), 'erp_accounts' => array('phone' => '03120000000')), array($picked)), 'else the account\'s');
	pg_assert_same('03120000000', counter_sale_buyer_phone_call('pg_counter_sale_phone', array('erp_accounts' => array('phone' => '03120000000')), array(array('contact_id' => 0, 'account_id' => 7))), 'an account without a contact');
	pg_assert_same('', counter_sale_buyer_phone_call('pg_counter_sale_phone', array('contacts' => $contact), array(null)), 'a walk-in sale keeps none');
}

function test_counter_sale_completion_writes_the_phone()
{
	$source = pg_test_function_source('pg_local_order_complete');

	pg_assert_contains("billing_phone_number = '\" . e(pg_counter_sale_phone(\$phone_of)) . \"'", $source);
	pg_assert_contains('$phone_of = $account_open ? $customer', $source, 'of the picked customer');
}

function test_counter_sale_buyer_gets_no_sms_survey()
{
	foreach (array('order' => 'orders', 'ticket' => 'event_tickets') as $record => $table) {
		$row = array('phone' => '05321112233', 'contact_id' => 5, 'subject_id' => 0, 'state' => 'complete');
		$sale = counter_sale_buyer_phone_call('pg_feedback_record_facts', array($table => $row + array('type' => 'local')), array($record, 12));
		$own = counter_sale_buyer_phone_call('pg_feedback_record_facts', array($table => $row + array('type' => 'online')), array($record, 12));

		pg_assert_same('', $sale['phone'], $record . ': no number to survey');
		pg_assert_same('buyer@example.com', $sale['email'], $record . ': the e-mail survey stays');
		pg_assert_same('905321112233', $own['phone'], $record . ': the site\'s own order is surveyed');
	}
}

function test_counter_sale_buyer_gets_no_sms_nor_whatsapp_from_a_flow()
{
	$row = array('billing_phone_number' => '05321112233', 'email' => '', 'contact_id' => 5);

	foreach (array('ws_step_sms_person' => array(), 'ws_step_whatsapp_person' => array(false)) as $function => $more) {
		$arguments = array_merge(array(array('id' => 1), array()), $more);
		$sale = counter_sale_buyer_phone_call($function, array('orders' => $row + array('type' => 'local')), $arguments);
		$own = counter_sale_buyer_phone_call($function, array('orders' => $row + array('type' => 'online')), $arguments);

		pg_assert_same(array('', lang('This order is a counter sale: its buyer is not written to by SMS or WhatsApp.')), array($sale['number'], $sale['error']), $function . ' writes nothing and says why');
		pg_assert_same(array('905321112233', ''), array($own['number'], $own['error']), $function . ' writes to the site\'s own order');
	}

	pg_assert_same('', ws_step_sms_phone_of('order', $row + array('type' => 'local')));
}

// The one text a till buyer gets: what they booked at the till is moved or
// cancelled. The same sale stays out of surveys and flows.
function test_counter_sale_buyer_is_told_of_a_changed_event_alone()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_text.php');

	$sale = array('type' => 'local', 'order_number' => '12', 'billing_first_name' => '', 'billing_last_name' => '', 'billing_phone_number' => '+905321112233', 'billing_country' => 'TR');
	$facts = array('phone' => '+905321112233', 'contact_id' => 5, 'subject_id' => 0, 'state' => 'complete', 'type' => 'local');

	pg_assert_same('905321112233', pg_calendar_event_text_contact($sale, true)['number'], 'the notice of a changed event');
	pg_assert_same('', counter_sale_buyer_phone_call('pg_feedback_record_facts', array('orders' => $facts), array('order', 12))['phone'], 'no survey');
	pg_assert_same('', counter_sale_buyer_phone_call('ws_step_sms_person', array('orders' => $sale + array('email' => '', 'contact_id' => 5)), array(array('id' => 1), array()))['number'], 'no flow text');
}

// The number of the till is not the one the customer's checkout answer was
// about: the lookup stays on the latest order placed on the site.
function test_counter_sale_is_no_checkout_of_the_sms_consent()
{
	$sql = counter_sale_buyer_phone_call('pg_sms_checkout_order_sql', array(), array('orders'));

	pg_assert_contains("(orders.type <> 'local')", $sql, 'the order itself');
	pg_assert_contains("(latest.type <> 'local')", $sql, 'the latest one is looked for among the others');
}

function test_counter_sale_goes_to_no_ad_platform_with_its_phone()
{
	pg_assert_false(pg_ad_conversion_order_sendable('local'));
	pg_assert_true(pg_ad_conversion_order_sendable('online'));

	$event = pg_ad_conversion_event(
		array('service' => 'meta', 'event_name' => 'purchase', 'event_id' => 'x', 'person' => 1, 'detail' => json_encode(array('counter_sale' => true, 'value' => 1000, 'currency' => 'TRY'))),
		array('type' => 'local', 'billing_email_address' => '', 'billing_phone_number' => '05321112233', 'billing_country' => 'TR'));

	pg_assert_false(strpos((string) json_encode($event), pg_ad_conversion_hash_phone('05321112233', 'TR')), 'the event carries no phone');
}
