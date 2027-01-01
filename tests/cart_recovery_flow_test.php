<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the touch an automation flow's reminder of a left cart leaves
 * (includes/fn/cart_recovery_flow.php): one a message that really went out,
 * by e-mail, SMS or WhatsApp, to the cart's customer, in a run the left cart
 * started; and for the flow's name in the figures.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/cart_recovery_flow_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery_figures.php');

// The touches as "order channel source:id", null where SQLite is missing.
function cart_recovery_flow_test_touches(array $steps)
{
	$run = pg_test_cart_recovery_flow_run($steps);

	if ($run === null) {
		return null;
	}

	pg_assert_same('', (string) ($run['error'] ?? ''), 'the run printed its answer');

	return array_map(function ($row) {
		return $row['order_id'] . ' ' . $row['channel'] . ' ' . $row['source_type'] . ':' . $row['source_id'] . (((int) $row['clicked_at'] > 0) ? ' clicked' : '');
	}, (array) ($run['touches'] ?? array()));
}

function cart_recovery_flow_test_sms($reference, $status = 'queued')
{
	return array('sql' => "INSERT INTO sms_outbox (reference, status) VALUES ('" . $reference . "', '" . $status . "')");
}

function cart_recovery_flow_test_mail($answer, array $config = array('recipient' => 'record_person'), $event = 'order.abandoned')
{
	return array('mail' => array('context' => array('event' => $event, 'event_payload' => array('id' => 7)), 'config' => $config), 'answer' => $answer);
}

function cart_recovery_flow_test_expect(array $expected, array $steps, $why)
{
	$touches = cart_recovery_flow_test_touches($steps);

	if ($touches !== null) {
		pg_assert_same($expected, $touches, $why);
	}
}

function test_cart_recovery_flow_sms_and_whatsapp_leave_a_touch_when_sent()
{
	cart_recovery_flow_test_expect(array('7 sms flow:3'), array(cart_recovery_flow_test_sms('flow:30:0:n1'), array('sms' => array('sent'))), 'an SMS that went out');
	cart_recovery_flow_test_expect(array('7 whatsapp flow:3'), array(array('sql' => "INSERT INTO whatsapp_outbox (reference) VALUES ('flow:30:0:w1')"), array('whatsapp' => array('sent'))), 'a WhatsApp message that went out');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_sms('flow:30:0:n1'), array('sms' => array('refused'))), 'a refused message is no touch');
}

function test_cart_recovery_flow_second_reminder_and_second_try()
{
	cart_recovery_flow_test_expect(array('7 sms flow:3', '7 sms flow:3'), array(cart_recovery_flow_test_sms('flow:30:0:n1'), cart_recovery_flow_test_sms('flow:30:0:n2'), array('sms' => array('sent', 'sent'))), 'two reminders of one run are two touches');
	cart_recovery_flow_test_expect(array('7 sms flow:3', '7 sms flow:3'), array(cart_recovery_flow_test_sms('flow:30:0:n1'), cart_recovery_flow_test_sms('flow:30:1:n1'), array('sms' => array('sent', 'sent'))), 'so are two passes of one box');
	cart_recovery_flow_test_expect(array('7 sms flow:3'), array(cart_recovery_flow_test_sms('flow:30:0:n1'), array('sms' => array('later')), array('sql' => 'UPDATE sms_outbox SET send_after = 0'), array('sms' => array('sent'))), 'sent on its second try: one touch');
	cart_recovery_flow_test_expect(array('7 sms flow:3'), array(cart_recovery_flow_test_sms('flow:30:0:n1'), array('sms' => array('sent'), 'both' => true), array('sms' => array('sent'))), 'two passes at the same time: one touch');
	cart_recovery_flow_test_expect(array('7 sms flow:3'), array(cart_recovery_flow_test_sms('flow:30:0:n1'), array('sms' => array('sent')), array('sql' => "INSERT OR IGNORE INTO sms_outbox (reference) VALUES ('flow:30:0:n1')"), array('sms' => array('sent'))), 'the box taken up again after a stop: one touch');
}

function test_cart_recovery_flow_only_the_customer_of_a_cart_still_left()
{
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_sms('flow:30:0:n3'), array('sms' => array('sent'))), 'a typed number is a notice to somebody else');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_sms('flow:31:0:n1'), array('sms' => array('sent'))), 'a run another event started');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_sms('flow:99:0:n1'), array('sms' => array('sent'))), 'a run that is gone');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_sms('smscampaign:30:0:n1'), array('sms' => array('sent'))), 'a message of no flow');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_sms('flow:30:0:n1'), array('sql' => "UPDATE orders SET status = 'complete' WHERE id = 7"), array('sms' => array('sent'))), 'ordered while the message waited');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_sms('flow:30:0:n1'), array('sql' => 'UPDATE orders SET last_modified_timestamp = ' . time() . ' WHERE id = 7'), array('sms' => array('sent'))), 'taken up again while the message waited');
}

function test_cart_recovery_flow_mail_is_a_touch_when_it_left()
{
	cart_recovery_flow_test_expect(array('7 email flow:3'), array(cart_recovery_flow_test_mail('sent')), 'sent at once');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_mail('queued')), 'waiting in the queue: not yet');
	cart_recovery_flow_test_expect(array('7 email flow:3'), array(cart_recovery_flow_test_mail('queued'), array('outcome' => 'sent')), 'the queue sent it');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_mail('queued'), array('outcome' => 'failed')), 'the queue gave it up');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_mail('queued'), array('outcome' => 'suppressed')), 'a blocked address');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_mail('refused')), 'refused');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_mail('sent', array('to' => 'team@example.com'))), 'a typed address');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_mail('sent', array('recipient' => 'record_person'), 'order.completed')), 'another start');
	cart_recovery_flow_test_expect(array(), array(cart_recovery_flow_test_mail('queued'), array('sql' => "UPDATE orders SET status = 'complete' WHERE id = 7"), array('outcome' => 'sent')), 'ordered while the mail waited');
	cart_recovery_flow_test_expect(array('7 email flow:3', '7 email flow:3 clicked'), array(cart_recovery_flow_test_mail('sent'), cart_recovery_flow_test_mail('sent'), array('restored' => 7)), 'two mails are two touches; the link marks the last');
}

// Every other source is written once an order, as before.
function test_cart_recovery_flow_other_sources_stay_once()
{
	foreach (array(array('email', 'campaign'), array('whatsapp', 'template'), array('page', 'popup')) as $source) {
		$touch = array('touch' => array(7, $source[0], $source[1], 5));
		cart_recovery_flow_test_expect(array('7 ' . $source[0] . ' ' . $source[1] . ':5'), array($touch, $touch), $source[1] . ': the second writes nothing');
	}
}

// Two touches of one flow on one cart: two sent, one cart each way.
function test_cart_recovery_flow_figures()
{
	$from = 1800000000;
	$touch = function ($channel, $at, $more = array()) use ($from) {
		return $more + array('order_id' => 1, 'channel' => $channel, 'source_type' => 'flow', 'source_id' => 3, 'sent_at' => $from + $at, 'clicked_at' => 0, 'restored_at' => 0, 'recovered' => 0, 'completed_total' => 0);
	};

	$f = pg_cart_recovery_figures(array($touch('email', 10, array('clicked_at' => $from + 15)), $touch('sms', 20), $touch('email', 30, array('clicked_at' => $from + 40, 'recovered' => 1, 'completed_total' => 5000))), $from, $from + 86400, 0);

	pg_assert_same(array(1, 1, 1, 5000), array($f['reached'], $f['returned'], $f['recovered'], $f['revenue']), 'one cart');
	pg_assert_same(array('flow:3:email', 'flow:3:sms'), array_keys($f['messages']), 'a flow has a row a channel');
	pg_assert_same(array('source_type' => 'flow', 'source_id' => 3, 'channel' => 'email', 'sent' => 2, 'reached' => 1, 'returned' => 1, 'recovered' => 1, 'revenue' => 5000), $f['messages']['flow:3:email'], 'both mails, one cart');
	pg_assert_same(array('sms', 1, 0), array($f['messages']['flow:3:sms']['channel'], $f['messages']['flow:3:sms']['sent'], $f['messages']['flow:3:sms']['recovered']), 'its SMS apart');
	pg_assert_same('Automation flow #3', pg_cart_recovery_source_label('flow', 3), 'a deleted flow keeps its number');
}

function test_cart_recovery_flow_name_and_deleted_flow()
{
	$message = function ($id) {
		return array('source_type' => 'flow', 'source_id' => $id, 'channel' => 'email');
	};
	$run = pg_test_cart_recovery_flow_run(array(array('labels' => array('a' => $message(3), 'b' => $message(4), 'c' => $message(9)))));

	if ($run !== null) {
		pg_assert_same(array('Remind of the cart', 'Automation flow #4', 'Automation flow #9'), $run['labels'] ?? $run, 'its name; a deleted and a gone one by number');
	}
}

// The box's id is found whole, changed for the reference, or cut by it.
function test_cart_recovery_flow_box_of_a_reference()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery_flow.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_sms_box.php');

	$long = str_repeat('box', 25);
	$graph = json_encode(array('nodes' => array(
		array('id' => 'a b', 'config' => array('recipient' => 'record_person')),
		array('id' => $long, 'config' => array('recipient' => 'record_person')),
		array('id' => 'n1', 'config' => array('recipient' => 'typed')),
		array('id' => 'n11', 'config' => array('recipient' => 'record_person')),
	)));

	foreach (array('a b' => true, $long => true, 'n1' => false, 'n11' => true, 'gone' => false) as $id => $expected) {
		$found = pg_cart_recovery_flow_reference(ws_step_sms_reference(30, $id, 2));
		pg_assert_same(30, $found['run_id'], $id . ': its run');
		pg_assert_same($expected, pg_cart_recovery_flow_to_customer($graph, $found), $id . ': to the customer or not');
	}

	pg_assert_same(null, pg_cart_recovery_flow_reference('order:30:0:n1'), 'another message');
	pg_assert_false(pg_cart_recovery_flow_to_customer('not a graph', array('run_id' => 1, 'node' => 'n1', 'cut' => false)), 'an unreadable version');
}

// A waiting reminder follows a new site address, as any mail of the site.
function test_cart_recovery_flow_mail_follows_a_new_site_address()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php');

	$moved = array('old@example.com' => 'new@example.com');
	$mail = array('from_email_address' => 'old@example.com');

	pg_assert_same('new@example.com', pg_mail_queue_sender_moved($mail + array('on_outcome' => 'cart_reminder'), $moved)['from_email_address'], 'a reminder');
	pg_assert_same(null, pg_mail_queue_sender_moved($mail + array('on_outcome' => 'workspace_mail'), $moved), "a mailbox's mail keeps its own");
}
