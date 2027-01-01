<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the flow e-mail box writing to the person of the run's record
 * (includes/workspace/flow_mail_person.php): the settings kept, the record
 * a run is about (a contact of a run started by hand or for a customer, the
 * record of the event that started it, a received e-mail's conversation),
 * no typed address needed, and the unsubscribe link a marketing e-mail
 * carries.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_person.php');

function test_workspace_flow_mail_person_settings()
{
	$email = ws_step_config_normalize('email', array('recipient' => 'record_person', 'purpose' => 'marketing', 'subject' => 'Hi', 'body' => 'Text'));

	pg_assert_same(array('record_person', 'marketing'), array($email['recipient'], $email['purpose']));

	$odd = ws_step_config_normalize('email', array('recipient' => 'anyone', 'purpose' => 'spam'));

	pg_assert_same(array('typed', 'info'), array($odd['recipient'], $odd['purpose']), 'unknown values kept as typed and info');

	$problems = function ($config) {
		return ws_step_config_problems('email', ws_step_config_normalize('email', $config + array('subject' => 'Hi', 'body' => 'Text')), 'Mail');
	};

	pg_assert_same(array(), $problems(array('recipient' => 'record_person')), 'no address typed for the record\'s person');
	pg_assert_same(1, count($problems(array())), 'typed needs an address');

	$values = ws_flow_setting_values();

	pg_assert_same(array('typed', 'record_person'), $values['email.recipient'] ?? null, 'the catalogue names the recipients');
	pg_assert_same(array('info', 'marketing'), $values['email.purpose'] ?? null, 'and the purposes');
}

// The record a run is about, by how it started.
function test_workspace_flow_mail_person_source()
{
	pg_assert_same(array('contact', 7), ws_flow_mail_person_source('contact', 7, array()), 'a run started by hand for a contact');
	pg_assert_same(array('order', 12), ws_flow_mail_person_source('', 0, array('event' => 'order.shipped', 'event_payload' => array('id' => 12))), 'an order event');
	pg_assert_same(array('form', 3), ws_flow_mail_person_source('', 0, array('event' => 'form.submitted', 'event_payload' => array('id' => 3))), 'a submitted form');
	pg_assert_same(array('booking', 9), ws_flow_mail_person_source('', 0, array('event' => 'booking.confirmed', 'event_payload' => array('id' => 9))), 'a booking');
	pg_assert_same(array('mail', 4), ws_flow_mail_person_source('', 0, array('event' => 'workspace.mail.received', 'event_payload' => array('id' => 4, 'conversation_id' => 4, 'channel_id' => 2))), 'a received e-mail\'s conversation');
	pg_assert_same(array('', 0), ws_flow_mail_person_source('', 0, array('event' => 'stock.low', 'event_payload' => array('id' => 5))), 'a record with no person');
	pg_assert_same(array('', 0), ws_flow_mail_person_source('', 0, array('trigger' => 'schedule')), 'a run at a time');
	pg_assert_same(array('', 0), ws_flow_mail_person_source('', 0, array('event' => 'order.shipped', 'event_payload' => array())), 'an event without its id');

	$reserved = function ($payload) {
		return ws_flow_mail_person_source('', 0, array('event' => 'calendar_event.reserved', 'event_payload' => $payload + array('id' => 6)));
	};
	pg_assert_same(array('contact', 8), $reserved(array('contact_id' => 8, 'order_id' => 40)), 'a reservation writes to its contact');
	pg_assert_same(array('order', 40), $reserved(array('contact_id' => null, 'order_id' => 40)), 'else to its order\'s person');
	pg_assert_same(array('', 0), $reserved(array('contact_id' => null, 'order_id' => 0)), 'nobody');
}

function test_workspace_flow_mail_person_unsubscribe_footer()
{
	$url = 'https://example.com/email_preferences.php?id=x&sig=y';
	$plain = ws_flow_mail_unsubscribe_footer("Hello\n\n", 'plain_text', $url);

	pg_assert_same("Hello\n\nUpdate email preferences or unsubscribe:\n" . $url, $plain, 'a line at the end of plain text');

	$html = ws_flow_mail_unsubscribe_footer('<html><body><p>Hi</p></body></html>', 'html', $url);

	pg_assert_contains('<a href="https://example.com/email_preferences.php?id=x&amp;sig=y">', $html, 'a link in HTML');
	pg_assert_true(strpos($html, '</a></p></body>') !== false, 'before the body ends');
	pg_assert_same('<p>Hi</p>', ws_flow_mail_unsubscribe_footer('<p>Hi</p>', 'html', ''), 'no link without a key to sign it');
}

// The marketing check loads the İYS client itself: the flow run path does not,
// and a guarded call would skip an İYS refusal without a word.
function test_workspace_flow_mail_person_iys_refusal_is_reached()
{
	$source = pg_test_function_source('ws_flow_mail_marketing_refusal');

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');", $source, 'the İYS client is loaded');
	pg_assert_contains('if (pg_iys_email_refused($email)) {', $source, 'the refusal is asked every time');
	pg_assert_false(strpos($source, "function_exists('pg_iys_email_refused')") !== false, 'no guard that turns the check off');
}

// A visit cancelled while a flow waited: the reminder still went out.
function test_workspace_flow_mail_person_booking_cancelled()
{
	$read = function ($id, $status) {
		return json_encode(array('text' => 'read', 'data' => array('record_id' => $id, 'found' => 1, 'status' => $status, 'service' => 'Cut')));
	};

	pg_assert_true(ws_flow_cancelled_since('booking.confirmed', 7, 'cancelled', array()), 'nothing more about a visit that was cancelled');
	pg_assert_true(ws_flow_cancelled_since('booking.created', '7', 'cancelled', array($read(7, 'confirmed'), $read(8, 'cancelled'), '')), 'read before the cancel, or another booking');
	pg_assert_true(ws_flow_cancelled_since('booking.rescheduled', 7, 'cancelled', array()), 'a moved one as well');
	pg_assert_false(ws_flow_cancelled_since('booking.confirmed', 7, 'cancelled', array($read('7', 'cancelled'))), 'a flow that read it as cancelled has its own words for it');
	pg_assert_false(ws_flow_cancelled_since('booking.cancelled', 7, 'cancelled', array()), 'the flow for a cancelled booking writes');
	pg_assert_false(ws_flow_cancelled_since('booking.confirmed', 7, 'confirmed', array()), 'one that stands');
	pg_assert_false(ws_flow_cancelled_since('booking.confirmed', 7, 'no_show', array()), 'one whose person did not come');

	$order = json_encode(array('data' => array('record_id' => 7, 'found' => 1, 'status' => 'cancelled', 'order_number' => '1007')));
	pg_assert_true(ws_flow_cancelled_since('booking.confirmed', 7, 'cancelled', array($order)), 'an order of the same number is not the booking');

	foreach (array('order.created', 'order.product_ordered') as $event) {
		pg_assert_true(ws_flow_cancelled_since($event, 7, 'cancelled', array()), $event . ': a cancelled order');
		pg_assert_true(ws_flow_cancelled_since($event, 7, 'cancelled', array(str_replace('"cancelled"', '"complete"', $order), $read(7, 'cancelled'))), $event . ': read before the cancel, or a booking of the same number');
		pg_assert_false(ws_flow_cancelled_since($event, 7, 'cancelled', array($order)), $event . ': read as cancelled');
		pg_assert_false(ws_flow_cancelled_since($event, 7, 'complete', array()), $event . ': one that stands, or was restored');
	}

	pg_assert_false(ws_flow_cancelled_since('order.cancelled', 7, 'cancelled', array()), 'the flow for a cancelled order writes');

	foreach (array('ws_flow_mail_person', 'ws_step_sms_person') as $function) {
		pg_assert_contains("ws_flow_reservation_over_line(ws_flow_run_context(\$run), \$run)", pg_test_function_source($function), $function . ' asks with its run');
	}
}

// The person of a run three starts of the shop's own e-mails began, read by
// the real function in a process of its own.
function workspace_flow_mail_person_test_of($event, $payload, $world = array())
{
	require_once(__DIR__ . '/helpers/php_run.php');

	return pg_test_php_run('$world = ' . var_export($world + array('status' => 'complete', 'account' => '', 'ecommerce' => true), true) . ";\n"
		. '$event = ' . var_export($event, true) . "; \$payload = " . var_export($payload, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_value($sql) { global $world; if (strpos($sql, 'SELECT status FROM orders') === 0) { return $world['status']; } throw new Exception($sql); }
function db_item($sql) { return array('email' => 'billing@example.com', 'contact_id' => 5, 'type' => ''); }
function pg_contact_since_of($table, $id, $contact_id) { return (int) $contact_id; }
function pg_order_cancellation_mails_customer($row) { return true; }
function pg_auto_campaign_order_language($id) { return 'de'; }
function ws_flow_run_context($run) { return $run; }
function ws_step_record_get_read($owner, $kind, $id) { return array('id' => $id); }
function ws_flow_mail_credit_person($payload, $email) { global $world; return array('email' => ($world['account'] !== '') ? $world['account'] : $email, 'language' => ''); }
$source = str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/workspace/watch.php'));
preg_match('/^function ws_events_record_of\(.*?^\}/ms', $source, $match);
eval($match[0]);
require $pg_dir . '/includes/workspace/flow_mail_person.php';
echo json_encode(ws_flow_mail_person(array('id' => 1, 'ecommerce' => $world['ecommerce']), array('event' => $event, 'event_payload' => $payload) + ($world['run'] ?? array())));
PHP
	);
}

// What is written about an ordered product or a due review is in the
// order's language; a product's follow-up goes with its order.
function test_workspace_flow_mail_person_of_an_order_mail()
{
	$sent = workspace_flow_mail_person_test_of('order.product_ordered', array('id' => 7, 'product_id' => 3));

	if ($sent === null) {
		return;
	}

	pg_assert_same(array('email' => 'billing@example.com', 'contact_id' => 5, 'error' => '', 'language' => 'de'), $sent);
	pg_assert_same('de', workspace_flow_mail_person_test_of('order.review_due', array('id' => 7))['language'] ?? null);
	pg_assert_false(isset(workspace_flow_mail_person_test_of('order.created', array('id' => 7))['language']));

	$gone = workspace_flow_mail_person_test_of('order.product_ordered', array('id' => 7, 'product_id' => 3), array('status' => 'cancelled'));
	pg_assert_same(array('', 'The order was cancelled, so nothing was sent.'), array($gone['email'], $gone['error']));
	pg_assert_same('', workspace_flow_mail_person_test_of('order.review_due', array('id' => 7), array('status' => 'cancelled'))['error'], 'the review box says it itself');

	$placed = workspace_flow_mail_person_test_of('order.created', array('id' => 7), array('status' => 'cancelled'));
	pg_assert_same(array('', 'The order was cancelled, so nothing was sent.'), array($placed['email'], $placed['error']), 'a placed order cancelled since');
	$tried = workspace_flow_mail_person_test_of('order.created', array('id' => 7), array('status' => 'cancelled', 'run' => array('tried_reads' => array('{"data":{"record_id":7,"status":"cancelled","order_number":"1007"}}'))));
	pg_assert_same('billing@example.com', $tried['email'], 'a trial of the whole flow whose box read it as cancelled');
	pg_assert_same('billing@example.com', workspace_flow_mail_person_test_of('order.cancelled', array('id' => 7), array('status' => 'cancelled'))['email'], 'the flow for a cancelled order writes');
}

// The failure that ended a subscription: "update your card" went out beside
// "your subscription has ended".
function test_workspace_flow_mail_person_of_the_failure_that_ended_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_person.php');

	$line = function ($event, $status, $asked = false) {
		return ws_flow_reservation_over_line(array('event' => $event, 'event_payload' => array('id' => 4, 'status' => $status)), array('id' => 9, 'status_asked' => $asked));
	};

	pg_assert_contains('The failed charge ended the subscription, so nothing was sent.', $line('subscription.failed', 'ended'));
	pg_assert_same('', $line('subscription.failed', 'ended', true), 'a flow that asked about the status has words for it');
	pg_assert_same('', $line('subscription.failed', 'past_due', true));
	pg_assert_same('', $line('subscription.failed', 'past_due'), 'tried again');
	pg_assert_same('', $line('subscription.renewed', 'ended'), 'the last of a fixed number of payments');
	pg_assert_same('', $line('subscription.cancelled', 'cancelled'), 'the flow for the end writes');
}

// The Condition counts on the way to the box alone, whichever arm it is.
function test_workspace_flow_mail_person_status_asked_on_the_way()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_person.php');

	$graph = function ($ref) {
		$node = function ($id, $kind, $config = array()) {
			return array('id' => $id, 'kind' => $kind, 'config' => $config);
		};
		$edge = function ($from, $to, $on) {
			return array('from' => $from, 'to' => $to, 'on' => $on);
		};

		return array(
			'nodes' => array($node('start', 'event'), $node('asked', 'condition', array('rule' => array('type' => 'value', 'ref' => $ref, 'op' => 'eq', 'value' => 'ended'))),
				$node('wait', 'delay'), $node('yes', 'email'), $node('no', 'email'), $node('beside', 'email')),
			'edges' => array($edge('start', 'asked', 'next'), $edge('asked', 'wait', 'yes'), $edge('wait', 'yes', 'done'), $edge('asked', 'no', 'no'), $edge('start', 'beside', 'next')),
		);
	};

	foreach (array('{{trigger.status}}', '{{trigger.status_text}}', '{{trigger.status|none}}') as $ref) {
		pg_assert_true(ws_flow_status_asked($graph($ref), 'yes'), $ref . ': with a box between');
		pg_assert_true(ws_flow_status_asked($graph($ref), 'no'), $ref . ': the other arm');
		pg_assert_false(ws_flow_status_asked($graph($ref), 'beside'), $ref . ': another branch');
	}

	pg_assert_true(ws_flow_status_asked($graph('{{trigger.status}}'), 'yes', array('start' => 1, 'asked' => 1)));
	pg_assert_false(ws_flow_status_asked($graph('{{trigger.status}}'), 'yes', array('start' => 1)), 'a run that did not come by it');

	foreach (array('{{trigger.previous_status}}', '{{trigger.retry_count}}', '{{node.read.status}}') as $ref) {
		pg_assert_false(ws_flow_status_asked($graph($ref), 'yes'), $ref . ' is not the status of the start');
	}
}

// Store credit belongs to an account, which may have no contact.
function test_workspace_flow_mail_person_of_credit_without_a_contact()
{
	$sent = workspace_flow_mail_person_test_of('credit.expiring', array('id' => 3, 'customer_id' => null), array('account' => 'account@example.com'));

	if ($sent === null) {
		return;
	}

	pg_assert_same(array('account@example.com', '', 0), array($sent['email'], $sent['error'], $sent['contact_id']));
	pg_assert_same('', workspace_flow_mail_person_test_of('credit.expiring', array('id' => 3, 'customer_id' => null))['email'], 'an account without an address');
	pg_assert_same('', workspace_flow_mail_person_test_of('credit.expiring', array('id' => 3, 'customer_id' => null), array('account' => 'account@example.com', 'ecommerce' => false))['email'], 'an owner without the shop\'s right');
}
