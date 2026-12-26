<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the conversations of a personal data export
 * (includes/fn/privacy_export_mail.php): every mailbox is read, and one the
 * person making the export cannot open gives no subject and no text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export_mail.php');

// Operator 1 reads the channels of every box, 2 none, 3 the sales box's.
function privacy_export_mail_test_run($operator, array $sections = array(), array $reads = array())
{
	$conversation = function ($id, $box, array $more) {
		return $more + array('id' => $id, 'box_id' => $box, 'channel_id' => $box * 10, 'subject' => 'Subject ' . $id, 'status' => 'open', 'customer_name' => 'Name ' . $id, 'first_in_at' => 100 + $id, 'last_in_at' => 200 + $id);
	};
	$rows = array(
		'operator' => $operator,
		'sections' => $sections,
		'reads'    => $reads + array(1 => array(10, 20, 30, 40, 50), 2 => array(), 3 => array(20)),
		'tables'   => array(
			'ws_mail_boxes' => array(
				array('id' => 1, 'name' => 'Support', 'settings' => '{"support":1}', 'channel_id' => 10),
				array('id' => 2, 'name' => 'Sales', 'settings' => '{"support":0}', 'channel_id' => 20),
				array('id' => 3, 'name' => 'WhatsApp', 'settings' => '{"support":0}', 'transport' => 'whatsapp', 'channel_id' => 30),
				array('id' => 4, 'name' => 'SMS', 'settings' => '{"support":0}', 'transport' => 'sms', 'channel_id' => 40),
			),
			'ws_mail_conversations' => array(
				$conversation(1, 1, array('customer_email' => 'ada@example.com')),
				$conversation(2, 2, array('customer_email' => 'ada@example.com')),
				$conversation(3, 3, array('customer_phone' => '+905550001122')),
				$conversation(4, 2, array('customer_email' => 'mert@example.com')),
				$conversation(5, 2, array('contact_id' => 7)),
				// Of nobody the export reads: only the channel matters here.
				$conversation(6, 3, array('channel_id' => 50)),
				$conversation(7, 4, array()),
				$conversation(8, 2, array()),
			),
			'ws_mail_items' => array(
				array('id' => 11, 'conversation_id' => 1, 'direction' => 'in', 'body_text' => 'Text 1', 'send_state' => ''),
				array('id' => 12, 'conversation_id' => 2, 'direction' => 'in', 'body_text' => 'Text 2', 'send_state' => ''),
				array('id' => 13, 'conversation_id' => 2, 'direction' => 'out', 'body_text' => 'Draft 2', 'send_state' => 'draft'),
				array('id' => 14, 'conversation_id' => 3, 'direction' => 'in', 'body_text' => 'Text 3', 'send_state' => ''),
				array('id' => 15, 'conversation_id' => 6, 'box_id' => 3, 'direction' => 'in', 'rfc_message_hash' => hash('sha256', 'whatsapp:w1')),
				array('id' => 16, 'conversation_id' => 7, 'box_id' => 4, 'direction' => 'out'),
				array('id' => 17, 'conversation_id' => 8, 'box_id' => 2, 'direction' => 'out', 'outbox_id' => 61),
			),
			'ws_messages' => array(
				array('id' => 21, 'sender_kind' => 'mail', 'sender_id' => 12, 'file_id' => 31, 'file_name' => 'File 2.pdf', 'deleted_at' => 0),
			),
		),
	);
	$in = tempnam(sys_get_temp_dir(), 'pg_exportmail_');
	file_put_contents($in, json_encode($rows, JSON_UNESCAPED_UNICODE));
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_export_mail_run.php') . ' < ' . escapeshellarg($in) . ' 2>&1', $lines);
	unlink($in);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answers: ' . substr(implode("\n", $lines), 0, 600));

	return $out;
}

function test_privacy_export_conversations_of_every_mailbox()
{
	$out = privacy_export_mail_test_run(1);

	pg_assert_same(array(1), array_map('intval', array_column($out['support_requests']['rows'], 'id')), 'the support box');
	pg_assert_same(array(2, 3, 5), array_map('intval', array_column($out['conversations']['rows'], 'id')), 'the plain boxes, by address, number and contact; nobody else\'s');

	$row = $out['conversations']['rows'][0];
	pg_assert_same('Sales', $row['box']);
	pg_assert_same('Subject 2', $row['subject']);
	pg_assert_same(array('Text 2'), array_column($row['mails'], 'body_text'), 'no draft');
	pg_assert_same('File 2.pdf', $row['mails'][0]['files'][0]['file_name']);
	pg_assert_same('Text 3', $out['conversations']['rows'][1]['mails'][0]['body_text'], 'the phone conversation');
	pg_assert_same('', $out['line'], 'nothing is held back');
}

function test_privacy_export_conversations_of_a_closed_mailbox()
{
	foreach (array(2, 0) as $operator) {
		$out = privacy_export_mail_test_run($operator);

		pg_assert_same(array(1), array_map('intval', array_column($out['support_requests']['rows'], 'id')), 'a support box is listed');
		pg_assert_same(array(2, 3, 5), array_map('intval', array_column($out['conversations']['rows'], 'id')), 'a plain box is listed');
		pg_assert_same('ada@example.com', $out['conversations']['rows'][0]['customer_email']);
		pg_assert_same(202, (int) $out['conversations']['rows'][0]['last_in_at']);
		pg_assert_same('Sales', $out['conversations']['rows'][0]['box']);
		pg_assert_false((bool) preg_match('/Subject|Text \d|Name|File/', json_encode(array($out['support_requests'], $out['conversations']))), 'no subject, text, name or file');
		pg_assert_contains('without name, subject, text and files', $out['line']);
	}
}

function test_privacy_export_conversations_mixed()
{
	$out = privacy_export_mail_test_run(3);

	pg_assert_true($out['support_requests']['rows'][0]['without_text']);
	pg_assert_same('Subject 2', $out['conversations']['rows'][0]['subject']);
	pg_assert_true($out['conversations']['rows'][1]['without_text']);
	pg_assert_contains('without name, subject, text and files', $out['line']);
}

// The rows of the sections that repeat a mailbox's messages.
function privacy_export_mail_test_sections()
{
	$whatsapp = function ($id, $wamid) {
		return array('id' => $id, 'wamid' => $wamid, 'received_at' => 100, 'from_number' => '905550001122', 'profile_name' => 'Name', 'type' => 'image', 'body' => 'Text', 'media_mime' => 'File/png');
	};

	return array(
		'whatsapp_received' => array('rows' => array($whatsapp(41, 'w1'), $whatsapp(42, 'w2')), 'truncated' => false),
		'sms'  => array('rows' => array(
			array('id' => 51, 'kind' => 'reply', 'recipient' => '+905550001122', 'body' => 'Text', 'reference' => 'wsr:16:0'),
			array('id' => 52, 'kind' => 'order', 'recipient' => '+905550001122', 'body' => 'Shipped', 'reference' => 'order:1'),
		), 'truncated' => false),
		'mail' => array('rows' => array(
			array('id' => 61, 'mail_type' => 'workspace', 'recipient' => 'ada@example.com', 'subject' => 'Subject'),
			array('id' => 62, 'mail_type' => 'order', 'recipient' => 'ada@example.com', 'subject' => 'Your order'),
		), 'truncated' => false),
	);
}

function test_privacy_export_messages_of_an_open_mailbox()
{
	$sections = privacy_export_mail_test_sections();
	$out = privacy_export_mail_test_run(1, $sections);

	pg_assert_same(array('Text', 'Text'), array_column($out['whatsapp_received']['rows'], 'body'));
	pg_assert_false(isset($out['whatsapp_received']['rows'][0]['wamid']), 'only read to find the message');
	pg_assert_same($sections['sms'], $out['sms']);
	pg_assert_same($sections['mail'], $out['mail']);
	pg_assert_same('', $out['line']);
}

function test_privacy_export_messages_of_a_closed_mailbox()
{
	foreach (array(2, 0) as $operator) {
		$out = privacy_export_mail_test_run($operator, privacy_export_mail_test_sections());

		pg_assert_same(array('id' => 41, 'received_at' => 100, 'from_number' => '905550001122', 'without_text' => true), $out['whatsapp_received']['rows'][0]);
		pg_assert_true($out['whatsapp_received']['rows'][1]['without_text'], 'one no conversation holds follows the mailbox');
		pg_assert_false((bool) preg_match('/Subject|Text|Name|File/', json_encode(array($out['whatsapp_received'], $out['sms'], $out['mail']))));
		pg_assert_same('Shipped', $out['sms']['rows'][1]['body'], 'an SMS of the shop is no mailbox\'s');
		pg_assert_same('Your order', $out['mail']['rows'][1]['subject']);
		pg_assert_contains('cannot open in the Workspace', $out['line']);
	}
}

// A conversation moved to another channel is asked by where it is now.
function test_privacy_export_messages_follow_their_conversation()
{
	$out = privacy_export_mail_test_run(4, privacy_export_mail_test_sections(), array(4 => array(30)));

	pg_assert_true($out['whatsapp_received']['rows'][0]['without_text'], 'its conversation is in a channel they do not read');
	pg_assert_same('Text', $out['whatsapp_received']['rows'][1]['body'], 'the mailbox\'s own channel');
}

function test_privacy_export_messages_ask_one_function()
{
	$asks = 'pg_privacy_export_open_channels(';
	pg_assert_contains($asks, pg_test_function_source('pg_privacy_export_conversations'));
	pg_assert_contains($asks, pg_test_function_source('pg_privacy_export_mailbox_sections'));
	pg_assert_same(1, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export_mail.php'), 'ws_can_read_channel('));
}

function test_privacy_export_document_says_so()
{
	$closed = pg_privacy_export_closed_row(array('id' => 4, 'subject' => 'Secret', 'customer_email' => 'ada@example.com'), 'Sales');
	$part = array('rows' => array($closed), 'truncated' => false);

	$document = pg_privacy_export_document(array(), array('conversations' => $part), array('time' => 0));
	pg_assert_contains(h($document['closed_conversations']), pg_privacy_export_summary_html($document), 'the summary says it too');
	pg_assert_true($document['sections']['conversations']['rows'][0]['without_text']);
	pg_assert_false(isset(pg_privacy_export_document(array(), array(), array('time' => 0))['closed_conversations']), 'nothing held back, nothing said');
}
