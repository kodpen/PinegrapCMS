<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tag of an e-mail conversation's card (<#message:N>,
 * includes/workspace/message_refs.php): its label is the e-mail's subject
 * and its line the sender, the mailbox and the time, for a reader of its
 * channel only; which messages are such a card; the chip, the plain words
 * and the export; and the <<<message N>>> mark an answer was left with.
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

// What a reader of the channel was given of message 42, an e-mail's card.
function workspace_message_ref_mail_test_ref($subject, $state = 'shown', array $over = array())
{
	return ws_message_ref(42, $state, array_merge(array(
		'channel_id' => 7, 'channel' => 'support', 'place' => '#support', 'sender' => 'Ayşe Yılmaz', 'timestamp' => 0,
		'kind' => 'message', 'file_kind' => '', 'poll' => false, 'text' => 'Where is my order?',
		'mail' => array('subject' => $subject, 'box' => 'Help desk'),
	), $over), '/pg/');
}

function test_workspace_message_ref_mail_reads_as_its_subject()
{
	$ref = workspace_message_ref_mail_test_ref('Sipariş #1045 nerede?');

	pg_assert_same('Sipariş #1045 nerede?', $ref['label'], 'the subject');
	pg_assert_same('Ayşe Yılmaz · Help desk', $ref['meta'], 'sender and mailbox');
	pg_assert_true($ref['message']['mail'], 'the card draws it as an e-mail');
	pg_assert_same('Help desk', $ref['message']['place'], 'the mailbox is its place');
	pg_assert_same('/pg/workspace.php?channel=7&message=42', $ref['url']);
	pg_assert_same('Sipariş #1045 nerede? (' . lang(array('string' => '{var:1} in {var:2}', 'vars' => array('Ayşe Yılmaz', 'Help desk'))) . ': “Where is my order?”)', $ref['plain']);

	$timed = workspace_message_ref_mail_test_ref('Hello', 'shown', array('timestamp' => 1700000000));
	pg_assert_same('Ayşe Yılmaz · Help desk · ' . ws_time_label(1700000000), $timed['meta'], 'then the time');

	pg_assert_same('Ayşe Yılmaz · #support', workspace_message_ref_mail_test_ref('Hello', 'shown', array('mail' => array('subject' => 'Hello', 'box' => '')))['meta'], 'a mailbox that is gone: the channel');
}

function test_workspace_message_ref_mail_other_messages_keep_their_number()
{
	$ref = workspace_message_ref_mail_test_ref('', 'shown', array('mail' => null));

	pg_assert_same(ws_message_ref_label(42), $ref['label']);
	pg_assert_same('Ayşe Yılmaz · #support', $ref['meta']);
	pg_assert_false($ref['message']['mail']);
}

function test_workspace_message_ref_mail_subject_cut_and_empty()
{
	pg_assert_same(60, WS_MESSAGE_REF_SUBJECT);
	$label = workspace_message_ref_mail_test_ref(str_repeat('çok ğüş ', 40))['label'];
	pg_assert_true(mb_strlen($label) <= 60, 'at most 60 letters');
	pg_assert_same('…', mb_substr($label, -1));
	pg_assert_same(lang('(no subject)'), workspace_message_ref_mail_test_ref(" \n ")['label']);
	pg_assert_same('a b', workspace_message_ref_mail_test_ref("a\r\n b")['label'], 'one line');
}

// Nothing of the e-mail for anybody who does not read its channel, or once
// it was deleted, whatever was read of it.
function test_workspace_message_ref_mail_hidden_and_gone_say_nothing()
{
	foreach (array('hidden', 'gone') as $state) {
		$ref = workspace_message_ref_mail_test_ref('Secret salary', $state);

		pg_assert_same(ws_message_ref_label(42), $ref['label'], $state . ': its number');

		foreach (array('Secret', 'Ay', 'Help') as $word) {
			pg_assert_false(strpos(json_encode($ref, JSON_UNESCAPED_UNICODE), $word) !== false, $state . ' says nothing of ' . $word);
		}
	}
}

// A subject is written outside the team: it is drawn as words on every door.
function test_workspace_message_ref_mail_subject_is_words_only()
{
	$refs = array('message:42' => workspace_message_ref_mail_test_ref('<b>Ölçü & "fiyat"</b> [x]] <#order:7>'));
	$label = $refs['message:42']['label'];

	pg_assert_same(0, count(ws_tokens($label)), 'no tag of its own');
	pg_assert_contains('‹#order:7›', $label, 'its words stay readable');

	$html = ws_render_body('See <#message:42>', $refs);
	pg_assert_contains('<span>' . h($label) . '</span>', $html, 'escaped in the chip');
	pg_assert_false(strpos($html, '<b>') !== false, 'no markup of its own');
	pg_assert_contains('title="' . h($label . ' · Ayşe Yılmaz · Help desk') . '"', $html, 'sender and mailbox under it');

	$export = ws_note_export_tokens('See <#message:42>', $refs, 'https://example.com');
	pg_assert_contains('(x))', $export, 'its brackets do not end the link');
	pg_assert_contains('](https://example.com/pg/workspace.php?channel=7&message=42)', $export);
}

// Which message is an e-mail's card: the conversation's own message alone.
function test_workspace_message_ref_mail_of_the_card_only()
{
	$item = array('direction' => 'in', 'transport' => 'imap', 'subject' => 'Re: Offer', 'conversation' => array('id' => 5, 'message_id' => 42, 'box_id' => 3, 'subject' => 'Offer'));
	$row = array('id' => 42, 'sender_kind' => 'mail', 'sender_id' => 9);

	pg_assert_same(array('subject' => 'Offer', 'box' => 'Help desk'), ws_message_ref_mail($row, $item, array(3 => 'Help desk')), 'the conversation\'s subject and mailbox');
	pg_assert_same(array('subject' => 'Offer', 'box' => ''), ws_message_ref_mail($row, $item, array()), 'a mailbox that is gone');
	pg_assert_same(null, ws_message_ref_mail(array('id' => 43) + $row, $item, array()), 'a later mail or a file of it');
	pg_assert_same(null, ws_message_ref_mail(array('sender_kind' => 'user') + $row, $item, array()), 'a person\'s message');
	pg_assert_same(null, ws_message_ref_mail($row, null, array()), 'a mail that is gone');
	pg_assert_same(null, ws_message_ref_mail($row, array('conversation' => null) + $item, array()));
	pg_assert_same(null, ws_message_ref_mail($row, array('transport' => 'whatsapp') + $item, array()), 'a WhatsApp conversation has no subject');
}

// The subject is read only for messages the reader was found to read.
function test_workspace_message_ref_mail_behind_the_right()
{
	$source = pg_test_function_source('ws_message_refs_resolve');
	$right = strpos($source, 'ws_channels_readable(');
	$read = strpos($source, 'ws_message_ref_mail_boxes(');

	pg_assert_true(($right !== false) && ($read !== false) && ($right < $read), 'the right first');
	pg_assert_contains('ws_message_rows_senders(array_values($shown))', $source, 'the mails of shown messages only');
}

// The mark a model copies from the blocks its data stands in.
function test_workspace_message_ref_marks_become_tags()
{
	pg_assert_same('See <#message:5863>.', ws_message_ref_marks_as_tags('See <<<message 5863>>>.'));
	pg_assert_same('See <#message:5863>.', ws_message_ref_marks_as_tags('See <<<message 5863>>.'), 'two closing brackets');
	pg_assert_same('<#message:1><#message:22>', ws_message_ref_marks_as_tags('<<<Message #1>>><<<message 22 >>'));
	pg_assert_same('şu <#message:7> ve <#message:8>', ws_message_ref_marks_as_tags('şu <<<message 7>>> ve <#message:8>'));

	foreach (array('<<<message>>>', '<<<message 7>', '<<message 7>>', '<<<message 0>>>', '<<<message 12345678901>>>', '<<<order 7>>>', '7 >> 5') as $kept) {
		pg_assert_same($kept, ws_message_ref_marks_as_tags($kept), $kept . ' stays');
	}

	pg_assert_same('Bak: <#message:5863>', ws_ai_clean('@ai Bak: <<<message 5863>>'), 'every answer passes here before it is stored');
	pg_assert_contains('ws_ai_clean(', pg_test_function_source('ws_ai_deliver'));
}
