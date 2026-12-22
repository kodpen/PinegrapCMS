<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow's boxes that write to the record's person when the record
 * is an order a marketplace sold: the e-mail, SMS and WhatsApp boxes send
 * nothing and say why, the e-mail in WhatsApp's place stays away too, the
 * shop's own order is written to, and an address typed into the box is not
 * looked at.
 *
 * The functions that read the order are run as they are written, copied into
 * a namespace whose db_item(), ws_step_record_get_read() and
 * ws_flow_run_context() answer from the test instead of a database.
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
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Calls one of the boxes' person functions on a run about an order.
 *
 * @param string $function ws_flow_mail_person, ws_step_sms_person or ws_step_whatsapp_person
 * @param string $type     orders.type
 * @param array  $more     the arguments after the owner and the run
 * @return array
 */
function workspace_flow_marketplace_buyer_test_person($function, $type, $more = array())
{
	$space = 'PgFlowMarketplaceBuyerTest';

	if (!function_exists($space . '\\db_item')) {
		$code = 'namespace ' . $space . ';'
			. ' function db_item($sql) { return array("type" => $GLOBALS["pg_flow_buyer_test_type"], "email" => "buyer@example.com", "billing_phone_number" => "05321112233", "contact_id" => 5); }'
			. ' function ws_step_record_get_read($owner, $kind, $id) { return array("id" => $id); }'
			. ' function ws_flow_run_context($run) { return array("event" => "order.shipped", "event_payload" => array("id" => 12)); }';

		foreach (array('ws_flow_mail_person', 'ws_step_sms_person', 'ws_step_whatsapp_person') as $name) {
			$code .= "\n" . pg_test_function_source($name);
		}

		eval($code);
	}

	$GLOBALS['pg_flow_buyer_test_type'] = $type;

	return call_user_func_array($space . '\\' . $function, array_merge(array(array('id' => 1), array()), $more));
}

function test_workspace_flow_marketplace_buyer_is_an_order_a_marketplace_sold()
{
	pg_assert_true(ws_flow_marketplace_buyer('order', array('type' => 'marketplace')));

	foreach (array('online', 'offline', '', null) as $type) {
		pg_assert_false(ws_flow_marketplace_buyer('order', array('type' => $type)), 'the shop\'s own order');
	}

	pg_assert_false(ws_flow_marketplace_buyer('order', null), 'no order');
	pg_assert_false(ws_flow_marketplace_buyer('contact', array('type' => 'marketplace')), 'only an order has such a buyer');
}

function test_workspace_flow_marketplace_buyer_gets_no_email()
{
	$person = workspace_flow_marketplace_buyer_test_person('ws_flow_mail_person', 'marketplace');

	pg_assert_same(array('', ws_flow_marketplace_buyer_line()), array($person['email'], $person['error']), 'nothing sent, and the run says why');

	$own = workspace_flow_marketplace_buyer_test_person('ws_flow_mail_person', 'online');

	pg_assert_same(array('email' => 'buyer@example.com', 'contact_id' => 5, 'error' => ''), $own, 'the shop\'s own order is written to');
}

function test_workspace_flow_marketplace_buyer_gets_no_sms()
{
	$person = workspace_flow_marketplace_buyer_test_person('ws_step_sms_person', 'marketplace');

	pg_assert_same(array('', ws_flow_marketplace_buyer_line()), array($person['number'], $person['error']));

	$own = workspace_flow_marketplace_buyer_test_person('ws_step_sms_person', 'online');

	pg_assert_same(array('905321112233', ''), array($own['number'], $own['error']));
}

function test_workspace_flow_marketplace_buyer_gets_no_whatsapp_nor_the_email_in_its_place()
{
	$person = workspace_flow_marketplace_buyer_test_person('ws_step_whatsapp_person', 'marketplace', array(true));

	pg_assert_same(array('', '', ws_flow_marketplace_buyer_line()), array($person['number'], $person['email'], $person['error']));
	pg_assert_true(ws_step_whatsapp_nothing_goes($person, true), 'the box ends though it may send an e-mail in its place');
	pg_assert_true(ws_step_whatsapp_nothing_goes($person, false));

	$own = workspace_flow_marketplace_buyer_test_person('ws_step_whatsapp_person', 'online', array(true));

	pg_assert_same(array('905321112233', 'buyer@example.com', ''), array($own['number'], $own['email'], $own['error']));
	pg_assert_false(ws_step_whatsapp_nothing_goes($own, true));

	$no_number = array('number' => '', 'email' => 'buyer@example.com', 'error' => 'No number.', 'email_error' => '');

	pg_assert_false(ws_step_whatsapp_nothing_goes($no_number, true), 'without a number the e-mail goes in its place');
	pg_assert_true(ws_step_whatsapp_nothing_goes($no_number, false), 'and nothing when the box asks for none');
}

// An address or a number typed into the box is the flow author's own choice:
// the record is read only for a box that writes to the record's person.
function test_workspace_flow_marketplace_buyer_typed_address_is_not_looked_at()
{
	foreach (array('ws_step_run', 'ws_flow_box_try') as $function) {
		$source = pg_test_function_source($function);

		foreach (array('email' => 'ws_flow_mail_person', 'sms' => 'ws_step_sms_person', 'whatsapp' => 'ws_step_whatsapp_person') as $kind => $reader) {
			$gate = "if ((\$kind === '" . $kind . "') && ((\$config['recipient'] ?? '') === 'record_person')) {";

			pg_assert_contains($gate, $source, $function . ' ' . $kind);
			pg_assert_same(1, substr_count($source, $reader . '('), $function . ' reads the person of ' . $kind . ' once');
			pg_assert_true(strpos($source, $gate) < strpos($source, $reader . '('), $function . ' reads the person inside the gate');
		}

		pg_assert_contains('ws_step_whatsapp_nothing_goes(', $source, $function . ' ends the WhatsApp box the same way');
	}

	$typed = ws_step_whatsapp_fallback_to(array('recipient' => 'typed', 'fallback_to' => 'shop@example.com', 'category' => 'UTILITY'), '', function () {
		return 'refused';
	}, ws_flow_marketplace_buyer_line());

	pg_assert_same(array(array('shop@example.com'), ''), array($typed['to'], $typed['error']), 'the typed address in WhatsApp\'s place');
}
