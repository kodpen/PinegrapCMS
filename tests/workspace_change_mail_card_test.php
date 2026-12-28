<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card of a proposed e-mail answer and of a conversation's
 * status and holder (includes/workspace/change_mail_card.php): what stops an
 * answer proposed earlier, and what the card names.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_mail_card.php');

// The items of a proposed answer as they are stored.
function workspace_change_mail_card_test_items($seen = array())
{
	return array(
		array('name' => 'conversation_id', 'from' => '', 'to' => 78, 'seen' => $seen + array('to' => 'ali@customer.example', 'mail' => 40,
			'label' => 'Where is my order? · Ali', 'box' => 'Support', 'others' => array('partner@customer.example'))),
		array('name' => 'text', 'from' => '', 'to' => 'Tomorrow.'),
		array('name' => 'send', 'from' => '', 'to' => true),
	);
}

// The answer stands only on what it was proposed on; the sentence is read by
// a whole channel, so it names nobody.
function test_ws_change_mail_reply_moved()
{
	$seen = array('to' => 'ali@customer.example', 'mail' => 40);

	pg_assert_same('', ws_change_mail_reply_moved_text($seen, 'Ali@customer.example', ''), 'nothing came');

	$texts = array(
		'the customer wrote again'  => ws_change_mail_reply_moved_text($seen, 'ali@customer.example', 'in'),
		'somebody answered'         => ws_change_mail_reply_moved_text($seen, 'ali@customer.example', 'out'),
		'the address is another'    => ws_change_mail_reply_moved_text($seen, 'new@customer.example', ''),
	);

	pg_assert_same(3, count(array_unique(array_filter($texts))), 'each has its own words');

	foreach ($texts as $case => $text) {
		pg_assert_false(strpos($text, '@'), $case . ': no address');
		pg_assert_true(mb_strlen($text) <= 255, $case . ': fits the row');
	}
}

// Kept when it is proposed, compared before it is written.
function test_ws_change_mail_reply_wired()
{
	pg_assert_contains('ws_change_mail_reply_fill($asker', pg_test_function_source('ws_changes_input'));
	pg_assert_contains('ws_change_mail_reply_moved($viewer, $fields)', pg_test_function_source('ws_change_apply_record_check'));

	$moved = pg_test_function_source('ws_change_mail_reply_moved');
	pg_assert_contains("!empty(\$values['send'])", $moved, 'a draft is kept all the same');
	pg_assert_contains('ws_mail_drafts_excluded_sql()', $moved, 'a colleague\'s draft is no answer');
	pg_assert_contains('ws_mail_auto_reply_sql()', $moved, 'nor is the automatic one');
	pg_assert_contains("=== 'no_customer'", pg_test_function_source('ws_change_mail_reply_fill'), 'no draft where no e-mail can go');
}

// The card names the conversation and its mailbox, who the answer goes to
// and who read the last e-mail but does not get this one.
function test_ws_change_mail_reply_rows()
{
	$fields = workspace_change_mail_card_test_items();
	$drawn = array();

	foreach ($fields as $field) {
		$drawn[] = array('name' => $field['name'], 'label' => $field['name'], 'from' => '', 'to' => (string) $field['to'], 'html' => '');
	}

	$rows = array_column(ws_change_mail_reply_rows($fields, $drawn), null, 'name');
	pg_assert_same('Where is my order? · Ali · Support', $rows['conversation_id']['to'], 'not its number');
	pg_assert_same('ali@customer.example', $rows['reply_to']['to']);
	pg_assert_same('partner@customer.example', $rows['reply_left_out']['to']);
	pg_assert_same('Tomorrow.', $rows['text']['to']);

	$alone = array_column(ws_change_mail_reply_rows(workspace_change_mail_card_test_items(array('others' => array())), $drawn), null, 'name');
	pg_assert_false(isset($alone['reply_left_out']), 'nobody is left out');

	// One proposed before the rows were kept is drawn as it was.
	unset($fields[0]['seen']);
	pg_assert_same($drawn, ws_change_mail_reply_rows($fields, $drawn));
}

// An answer is proposed only for a conversation the assistant listed or
// read: a number made up would write to another customer.
function test_ws_ai_mk_reply_guessed()
{
	$state = array('seen' => array('mail_state:78', 'product:79'));

	pg_assert_false(ws_ai_mk_reply_guessed('mail_reply', 'conversation_id', 78, $state), 'one it read');
	pg_assert_false(ws_ai_mk_reply_guessed('mail_reply', 'conversation_id', '78', $state));
	pg_assert_true(ws_ai_mk_reply_guessed('mail_reply', 'conversation_id', 79, $state), 'another record of that number');
	pg_assert_true(ws_ai_mk_reply_guessed('mail_reply', 'conversation_id', 0, $state));
	pg_assert_true(ws_ai_mk_reply_guessed('mail_reply', 'conversation_id', array(78), array()));
	pg_assert_false(ws_ai_mk_reply_guessed('mail_reply', 'text', 'Hello', $state), 'its other fields are not asked');
	pg_assert_false(ws_ai_mk_reply_guessed('note', 'conversation_id', 79, $state), 'nor is another kind');
	pg_assert_contains('ws_ai_mk_reply_guessed($type, $field, $value, $state)', pg_test_function_source('ws_ai_propose_refusal'));
}

// Given to somebody who is away, a conversation goes to their stand-in: the
// card says so before Apply, one or many.
function test_ws_ai_mk_goes_text()
{
	pg_assert_same('Ayşe', ws_ai_mk_goes_text('Ayşe', ''), 'they hold it themselves');
	$text = ws_ai_mk_goes_text('Ayşe', 'Mehmet');
	pg_assert_contains('Ayşe', $text);
	pg_assert_true(strpos($text, 'Mehmet') === 0, 'who gets it comes first');

	$item = array('name' => 'holder', 'from' => 'none', 'to' => '801', 'seen' => array('goes' => 802));
	pg_assert_same(802, ws_change_mail_state_goes(array($item)));
	pg_assert_same(0, ws_change_mail_state_goes(array(array('seen' => array()) + $item)));
	pg_assert_same(0, ws_change_mail_state_goes(array(array('name' => 'status', 'from' => 'open', 'to' => 'closed'))));
}

// A conversation of a list the stand-in holds already is left out as one
// that holds the value; one that is refused is named.
function test_ws_ai_mk_bulk_one_of_many()
{
	$record = array('__label' => 'Where is my order? · Ali');
	$same = ws_mail_conversation_error_text('nothing');

	pg_assert_same(null, ws_ai_mk_bulk_refused($record, $same), 'nothing to change is no refusal');
	pg_assert_same('', ws_ai_mk_bulk_refused($record, ''));
	pg_assert_same('Where is my order? · Ali: No.', ws_ai_mk_bulk_refused($record, 'No.'));
	pg_assert_contains('ws_ai_mk_bulk_refused(', pg_test_function_source('ws_ai_mk_bulk_input'));
	pg_assert_contains("ws_mail_conversation_error_text('nothing')", pg_test_function_source('ws_ai_mk_bulk_write'), 'nor when it is applied');
}

// "Answer it and close it" is two cards of one answer: the first, applied,
// sets the conversation to waiting, and the second still closes it.
function test_ws_change_mail_state_answered_here()
{
	$item = array('name' => 'status', 'from' => 'open', 'to' => 'closed');
	$waiting = array('id' => 78, 'status' => 'waiting');
	$sent = array(workspace_change_mail_card_test_items());
	$draft = workspace_change_mail_card_test_items();
	$draft[2]['to'] = false;

	pg_assert_true(ws_change_mail_state_answered_by($item, $waiting, $sent));
	pg_assert_false(ws_change_mail_state_answered_by($item, $waiting, array()), 'a colleague set it to waiting');
	pg_assert_false(ws_change_mail_state_answered_by($item, $waiting, array($draft)), 'nothing was sent');
	pg_assert_false(ws_change_mail_state_answered_by($item, array('id' => 79) + $waiting, $sent), 'another conversation');
	pg_assert_false(ws_change_mail_state_answered_by($item, array('status' => 'closed') + $waiting, $sent), 'closed since');
	pg_assert_false(ws_change_mail_state_answered_by(array('to' => 'open') + $item, $waiting, $sent), 'only a close');
	pg_assert_false(ws_change_mail_state_answered_by(array('name' => 'holder') + $item, $waiting, $sent));
	pg_assert_contains('ws_change_mail_state_answered_here($change, $item, $record)', pg_test_function_source('ws_change_apply_record_check'));
}

// The same customer writes the same subject to two mailboxes: a card of a
// status or a holder says which one it is about.
function test_ws_change_mail_state_names_its_mailbox()
{
	$fields = array(array('name' => 'status', 'from' => 'open', 'to' => 'closed', 'seen' => array('box' => 'Support')));
	$drawn = array(array('name' => 'status', 'label' => 'Status', 'from' => 'Open', 'to' => 'Closed', 'html' => ''));
	$rows = array_column(ws_change_mail_state_rows($fields, $drawn), null, 'name');

	pg_assert_same('Closed', $rows['status']['to']);
	pg_assert_same('Support', $rows['mailbox']['to']);
	pg_assert_same(lang('Mailbox'), $rows['mailbox']['label']);

	unset($fields[0]['seen']);
	pg_assert_same($drawn, ws_change_mail_state_rows($fields, $drawn), 'one proposed before it was kept');
	pg_assert_same('Order · Ali · Support', ws_ai_mk_label_boxed(array('__label' => 'Order · Ali'), array('name' => 'Support')));
	pg_assert_same('Order · Ali', ws_ai_mk_label_boxed(array('__label' => 'Order · Ali'), null));
}

// The assistant names in its answer what the card shows: the conversation by
// its name, who takes it over, who is not copied in.
function test_ws_change_mail_told_as_the_card_shows_it()
{
	$items = workspace_change_mail_card_test_items();
	$items[0]['seen'] = array('to' => 'ali@customer.example', 'mail' => 5, 'label' => 'Order · Ali', 'box' => 'Support', 'others' => array('partner@customer.example'));

	pg_assert_same('Order · Ali · Support', ws_change_mail_told('mail_reply', $items[0], '78', false));
	pg_assert_same('', ws_change_mail_told('mail_reply', $items[0], '78', true), 'the name is left to the card');
	pg_assert_same('78', ws_change_mail_told('mail_reply', array('name' => 'conversation_id', 'to' => 78), '78', false));
	pg_assert_same('Tomorrow', ws_change_mail_told('mail_reply', array('name' => 'text', 'to' => 'Tomorrow'), 'Tomorrow', false));
	pg_assert_contains('ws_change_mail_told($type, $item, $shown[\'to\'], $others)', pg_test_function_source('ws_change_card_told'));

	$said = ws_change_card_told_note(array(array('field' => 'reply_to', 'label' => 'To')));
	pg_assert_false(strpos($said, 'submission') !== false, 'an answer to an e-mail is no submission');
}
