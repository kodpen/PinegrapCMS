<?php

// A message to the customer that did not leave is an answer nowhere: an
// e-mail, a WhatsApp or an SMS answer, and the mail that opened its
// conversation (includes/workspace/mail_later.php, mail.php).

require_once(__DIR__ . '/../pinegrap/includes/workspace/mail.php');
require_once(__DIR__ . '/../pinegrap/includes/workspace/mail_later.php');
require_once(__DIR__ . '/../pinegrap/includes/workspace/mail_send.php');
require_once(__DIR__ . '/../pinegrap/includes/workspace/mail_ai.php');
require_once(__DIR__ . '/../pinegrap/includes/workspace/frame.php');

function test_workspace_mail_not_left_opening_mail()
{
	$conversation = array('status' => 'waiting', 'first_reply_at' => 0, 'last_out_at' => 1000, 'last_in_at' => 0, 'message_id' => 50);
	$item = array('created_at' => 1000, 'message_id' => 50);

	pg_assert_same(array('status' => 'open', 'first_reply_at' => 0, 'last_out_at' => 0),
		ws_mail_undo_conversation_fields($conversation, $item, 0, '', 0), 'nothing else in it: it waits for the team, not for the customer');
	pg_assert_same('closed', ws_mail_undo_conversation_fields(array('status' => 'closed') + $conversation, $item, 0, '', 0)['status'], 'closed meanwhile');
	pg_assert_same(array('status' => 'waiting', 'first_reply_at' => 4000, 'last_out_at' => 4000),
		ws_mail_undo_conversation_fields(array('first_reply_at' => 4000, 'last_out_at' => 4000) + $conversation, $item, 4000, 'out', 4000), 'another answer left since');
	pg_assert_same(array('status' => 'open', 'first_reply_at' => 0, 'last_out_at' => 0),
		ws_mail_undo_conversation_fields(array('status' => 'open', 'last_in_at' => 3000) + $conversation, $item, 0, 'in', 0), 'the customer wrote since');

	pg_assert_same(array('status' => 'waiting', 'first_reply_at' => 0, 'last_out_at' => 9000),
		ws_mail_answer_leaves_fields(array('status' => 'open', 'last_out_at' => 0) + $conversation, $item, 0, 9000), 'Send again: sent now, and still the first answer to nobody');
	pg_assert_same(9000, ws_mail_answer_leaves_fields($conversation, array('message_id' => 51) + $item, 0, 9000)['first_reply_at'], 'another mail is an answer');

	pg_assert_false(strpos(pg_test_function_source('ws_mail_answer_conversation'), "\$conversation['message_id']"), 'the mail that opened it is not left out');
}

function test_workspace_mail_not_left_unknown_outcome()
{
	pg_assert_true(ws_mail_refused(array('send_state' => 'failed', 'sent_at' => 0)), 'it did not leave');
	pg_assert_false(ws_mail_refused(array('send_state' => 'failed', 'sent_at' => 900)), 'it may have left');
	pg_assert_false(ws_mail_refused(array('send_state' => 'sent', 'sent_at' => 900)));
	pg_assert_false(ws_mail_refused(array()), 'written before the state was kept');

	pg_assert_true(ws_mail_card_answer_left(array(array('send_state' => 'failed', 'user_id' => 3, 'created_at' => 500, 'sent_at' => 600)), 400), 'an unknown outcome is no refusal');
	pg_assert_false(ws_mail_card_answer_left(array(array('send_state' => 'failed', 'user_id' => 3, 'created_at' => 500, 'sent_at' => 0)), 400), 'a refusal');

	foreach (array('ws_mail_undo_conversation', 'ws_mail_first_other_answer') as $function) {
		pg_assert_contains('ws_mail_refused_sql()', pg_test_function_source($function), $function);
	}
}

function test_workspace_mail_not_left_whatsapp_and_sms()
{
	require_once(__DIR__ . '/../pinegrap/includes/fn/whatsapp_reply.php');

	$item = array('id' => 4, 'direction' => 'out', 'send_state' => 'queued', 'outbox_id' => 7);
	$failed = pg_whatsapp_reply_outcome_change($item, 7, 0, 'failed', 'Refused', 1000);
	$unknown = pg_whatsapp_reply_outcome_change($item, 7, 0, 'uncertain', 'No reply', 1000);

	pg_assert_same(array('failed', false), array($failed['set']['send_state'], isset($failed['set']['sent_at'])), 'refused: no time of leaving');
	pg_assert_same(array('failed', 1000), array($unknown['set']['send_state'], $unknown['set']['sent_at']), 'unknown: when it may have left');
	pg_assert_same('sent', pg_whatsapp_reply_outcome_change($item, 7, 0, 'sent', '', 1000)['set']['send_state']);
	pg_assert_same(null, pg_whatsapp_reply_outcome_change(array('send_state' => 'sent') + $item, 7, 0, 'uncertain', '', 1000), 'sent is final');

	$source = pg_test_function_source('pg_whatsapp_reply_outcome');
	pg_assert_contains('ws_mail_answer_outcome($item, $change[\'set\']', $source, 'the conversation follows the outcome');
	pg_assert_contains('ws_mail_answer_outcome($item, $change[\'set\']', pg_test_function_source('ws_mail_send_outcome'), 'by the e-mail answer\'s rule');
	pg_assert_contains('ws_mail_answer_leaves($item', pg_test_function_source('ws_mail_phone_resend'), 'Send again');

	// Sent again after an unknown outcome and then refused, nothing reached
	// the customer: the first try's time may not stand for the second.
	pg_assert_contains("send_state = 'queued', send_error = '', sent_at = 0", pg_test_function_source('ws_mail_phone_resend'), 'Send again forgets when the first try may have left');
	pg_assert_contains("\$item['sent_at'] = 0", pg_test_function_source('ws_mail_phone_resend'), 'on the row it hands on too');
}

function test_workspace_mail_not_left_assistant_reads_the_cards_rule()
{
	$row = array('id' => 4, 'channel_id' => 3, 'message_id' => 90, 'box_id' => 1, 'subject' => 'Order', 'status' => 'waiting', 'last_in_at' => 0, 'last_out_at' => 500, 'created_at' => 500);
	$failed = array(array('conversation_id' => 4, 'user_id' => 3, 'created_at' => 500, 'send_state' => 'failed', 'sent_at' => 0));

	pg_assert_false(ws_mail_ai_conversation_present($row, 'Sales', null, $failed)['answered'], 'a row from before: its only mail did not leave');
	pg_assert_true(ws_mail_ai_conversation_present($row, 'Sales', null, array(array('send_state' => 'sent') + $failed[0]))['answered']);
	pg_assert_true(ws_mail_ai_conversation_present($row, 'Sales')['answered'], 'its mails are no longer kept');

	foreach (array('ws_mail_items_map', 'ws_mail_ai_list') as $function) {
		pg_assert_contains('ws_mail_answer_outs(', pg_test_function_source($function), $function . ' reads the same rows');
	}
}

// With neither time set a conversation would stand last in every list.
function test_workspace_mail_not_left_keeps_its_place()
{
	pg_assert_same(700, ws_mail_last_at(array('last_in_at' => 0, 'last_out_at' => 0, 'created_at' => 700)), 'nothing came and nothing left: when it was written');
	pg_assert_same(600, ws_mail_last_at(array('last_in_at' => 600, 'last_out_at' => 500, 'created_at' => 700)), 'its last message, a phone\'s own time too');
	pg_assert_same('IF(GREATEST(last_in_at, last_out_at) > 0, GREATEST(last_in_at, last_out_at), created_at)', ws_mail_last_at_sql(), 'the same in SQL');

	$read = function ($file) {
		return (string) file_get_contents(__DIR__ . '/../pinegrap/includes/workspace/' . $file);
	};

	foreach (array('mail_list.php', 'mail_ai.php', 'api_mail.php') as $file) {
		pg_assert_contains('ws_mail_last_at_sql()', $read($file), $file);
		pg_assert_false(strpos($read($file), 'GREATEST(last_in_at, last_out_at)'), $file . ' has no order of its own');
	}
}
