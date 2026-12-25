<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the state of an e-mail conversation as a proposed change
 * (includes/workspace/ai_mail_kinds.php): the holder's words, what a
 * proposal is laid against, the refusals, the bulk card's title, and an
 * Undo that gives each conversation back what it had and leaves alone one
 * that was changed since.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

// A conversation's row.
function workspace_ai_mail_kinds_test_row($fields = array())
{
	return $fields + array('id' => 78, 'box_id' => 2, 'channel_id' => 9, 'subject' => 'Report domain: example.test', 'customer_name' => 'DMARC Reports',
		'customer_email' => 'dmarc@example.test', 'status' => 'open', 'assignee_id' => 0, 'last_in_at' => 1000);
}

// The kind as ws_change_types() holds it, without the tables.
function workspace_ai_mail_kinds_test_types()
{
	return array('mail_state' => array('label' => 'E-mail conversation', 'tag' => '', 'actions' => array('update'), 'names' => array('__label'),
		'fields' => array('status' => array('enum', array('open', 'waiting', 'closed'), 'Status', 'status'), 'holder' => array('text', 20, 'Held by', '__holder'))));
}

// me is the person who asked, a tag its id; an empty value is no holder.
function test_ws_ai_mk_holder()
{
	pg_assert_same('5', ws_ai_mk_holder('me', 5));
	pg_assert_same('5', ws_ai_mk_holder(' Me ', 5));
	pg_assert_same('none', ws_ai_mk_holder('nobody', 5));
	pg_assert_same('none', ws_ai_mk_holder(0, 5));
	pg_assert_same('12', ws_ai_mk_holder('<@user:12>', 5));
	pg_assert_same('12', ws_ai_mk_holder(12, 5));
	pg_assert_same('zehra', ws_ai_mk_holder('Zehra', 5), 'a name is left for the check to refuse');
	pg_assert_same('', ws_ai_mk_holder('', 5), 'nothing given is not nobody');
	pg_assert_same(array('status' => 'closed', 'holder' => '5'), ws_ai_mk_fields(array('status' => 'closed', 'holder' => 'me'), 5));
	pg_assert_same(array('status' => 'closed'), ws_ai_mk_fields(array('status' => 'closed'), 5), 'a holder not named is not added');
	pg_assert_same(array('status' => 'closed', 'assign' => 'none'), ws_ai_mk_changes(array('status' => 'closed', 'holder' => 'none'), 5));
	pg_assert_same(array('assign' => '5'), ws_ai_mk_changes(array('holder' => 'me'), 5), 'an application\'s me is who applies it');
	pg_assert_same('Me', ws_ai_mk_show('mail_state', 'holder', 'me'), 'and is not shown as nobody');
}

// Named by its subject and its sender, never by its number.
function test_ws_ai_mk_label_and_decision_name()
{
	$row = ws_ai_mk_record_of(workspace_ai_mail_kinds_test_row());
	pg_assert_same('Report domain: example.test · DMARC Reports', $row['__label']);
	pg_assert_same('none', $row['__holder']);
	pg_assert_same('7', ws_ai_mk_record_of(workspace_ai_mail_kinds_test_row(array('assignee_id' => '7')))['__holder']);
	pg_assert_same('Hello · a@b.test', ws_ai_mk_label(array('subject' => " Hello\n", 'customer_name' => '', 'customer_email' => 'a@b.test')));
	pg_assert_true(mb_strlen(ws_ai_mk_label(array('subject' => str_repeat('ü', 255), 'customer_name' => str_repeat('ş', 255)))) <= 118, 'a long subject and sender fit the 120 characters of a record\'s name');

	$kind = workspace_ai_mail_kinds_test_types()['mail_state'];
	pg_assert_same('E-mail conversation', ws_change_decision_name($kind, 'mail_state', '', 78), 'unnamed, no number either');
	pg_assert_contains('Report domain', ws_change_decision_name($kind, 'mail_state', $row['__label'], 78));
}

// A decision names a conversation where its channel is, not elsewhere.
function test_ws_ai_mk_decision_named_in_its_channel()
{
	$row = workspace_ai_mail_kinds_test_row();
	$viewer = array('id' => 5);
	pg_assert_true(ws_change_decision_named($viewer, 'mail_state', $row, array('id' => 9, 'kind' => 'public', 'created_by' => 1)));
	pg_assert_false(ws_change_decision_named($viewer, 'mail_state', $row, array('id' => 8, 'kind' => 'public', 'created_by' => 5)));
	pg_assert_true(ws_change_decision_named($viewer, 'mail_state', $row, array('id' => 8, 'kind' => 'assistant', 'created_by' => 5)), 'the person\'s own talk');
}

// The field it changes, or a new mail, since the proposal moves it; the
// other field does not, so two cards of one answer can both be applied.
function test_ws_ai_mk_state_moves()
{
	$row = ws_ai_mk_record_of(workspace_ai_mail_kinds_test_row());
	$status = array('field' => 'status', 'was' => array(78 => 'open|1000'));
	$holder = array('field' => 'holder', 'was' => array(78 => 'none|1000'));
	pg_assert_true(ws_ai_mk_unmoved($status, 78, $row));
	pg_assert_true(ws_ai_mk_unmoved($holder, 78, $row));
	pg_assert_false(ws_ai_mk_unmoved($status, 78, array('status' => 'waiting') + $row), 'answered since');
	pg_assert_false(ws_ai_mk_unmoved($holder, 78, array('__holder' => '4') + $row), 'taken since');
	pg_assert_true(ws_ai_mk_unmoved($status, 78, array('__holder' => '4') + $row), 'the other card of the answer');
	pg_assert_false(ws_ai_mk_unmoved($status, 78, array('last_in_at' => 1001) + $row), 'the customer wrote again');
	pg_assert_false(ws_ai_mk_unmoved($status, 79, $row), 'one that was not proposed');

	// The single card keeps the newest mail beside its field.
	$item = ws_change_item_kept('mail_state', array('name' => 'status', 'from' => 'open', 'to' => 'closed'), $row);
	pg_assert_false(ws_change_item_moved('mail_state', $item, $row));
	pg_assert_true(ws_change_item_moved('mail_state', $item, array('last_in_at' => 1001) + $row), 'the customer wrote again');
}

// A plain box is refused by its name and the switch's.
function test_ws_ai_mk_plain_box_refused()
{
	pg_assert_same('', ws_ai_mk_box_refusal(array('name' => 'Support', 'settings' => '{"support":true}')));
	pg_assert_same('', ws_ai_mk_box_refusal(array('name' => 'Old', 'settings' => '')), 'a box saved before the switch is one');
	$refusal = ws_ai_mk_box_refusal(array('name' => 'Personal', 'settings' => '{"support":false}'));
	pg_assert_contains('Personal', $refusal);
	pg_assert_contains(lang('Support box'), $refusal);
}

// Pinegrap AI: the permission, and only conversations it was given.
function test_ws_ai_mk_bulk_refusal()
{
	$scopes = array('workspace:read', 'workspace:write');
	$bulk = array('type' => 'mail_state', 'ids' => '78, 74,78');
	pg_assert_same(array(78, 74), ws_ai_mk_ids($bulk['ids']));
	pg_assert_same(array(), ws_ai_mk_ids(array(array(1), 'x', -4)));
	pg_assert_same('', ws_ai_mk_bulk_refusal($bulk, array('mail_state:78', 'mail_state:74'), $scopes));
	pg_assert_contains('list_mail', ws_ai_mk_bulk_refusal($bulk, array('mail_state:78', 'product:74'), $scopes));
	pg_assert_contains('workspace:write', ws_ai_mk_bulk_refusal($bulk, array('mail_state:78', 'mail_state:74'), array('workspace:read')));
	pg_assert_same('', ws_ai_mk_bulk_refusal(array('type' => 'product', 'ids' => '4'), array(), array()), 'another kind is not asked here');
	pg_assert_contains('workspace:write', ws_ai_wk_scope_refusal('mail_state', 'status', 'closed', array('workspace:read')));
}

// Only a list, one field and one value; refused before anything is read.
function test_ws_ai_mk_bulk_input_shape()
{
	$asker = array('id' => 5, 'member' => true);
	$bulk = array('type' => 'mail_state', 'scope' => 'ids', 'ids' => array(78), 'field' => 'status', 'operation' => 'set', 'value' => 'closed');

	foreach (array(array('scope' => 'all'), array('ids' => ''), array('field' => 'subject'), array('operation' => 'values'), array('action' => 'delete'),
		array('value' => 'done'), array('ids' => range(1, WS_AI_MAIL_BULK_MAX + 1))) as $wrong) {
		$answer = ws_ai_mk_bulk_input($asker, $wrong + $bulk);
		pg_assert_false($answer['ok'], json_encode(array_keys($wrong)));
		pg_assert_true($answer['error'] !== '');
	}
}

function test_ws_ai_mk_summary()
{
	pg_assert_same('Close 25 conversations', ws_ai_mk_summary(array('field' => 'status', 'value' => 'closed'), 25));
	pg_assert_same('Close 1 conversation', ws_ai_mk_summary(array('field' => 'status', 'value' => 'closed'), 1));
	pg_assert_same('Open 3 conversations again', ws_ai_mk_summary(array('field' => 'status', 'value' => 'open'), 3));
	pg_assert_same('Set 3 conversations to waiting for the customer', ws_ai_mk_summary(array('field' => 'status', 'value' => 'waiting'), 3));
	pg_assert_same('Leave 3 conversations with nobody', ws_ai_mk_summary(array('field' => 'holder', 'value' => 'none'), 3));
	pg_assert_same('Closed', ws_ai_mk_show('mail_state', 'status', 'closed'));
	pg_assert_same('Nobody', ws_ai_mk_show('mail_state', 'holder', 'none'));
	pg_assert_same(null, ws_ai_mk_show('product', 'status', 'closed'));
}

// What it had, and what it was given: a stand-in, not the person named.
function test_ws_ai_mk_undo_gives_back_what_it_had()
{
	$row = workspace_ai_mail_kinds_test_row(array('assignee_id' => '4'));
	$journal = ws_ai_mk_journal($row, array('status' => 'closed', 'closed_at' => 5, 'assignee_id' => 9));
	pg_assert_same(array('open', 4, 'closed', 9), $journal);

	$now = array('status' => 'closed', 'assignee_id' => '9', 'last_in_at' => 1000) + $row;
	pg_assert_same(array('as_it_was' => true, 'status' => 'open', 'assign' => '4'), ws_ai_mk_back($journal, $now));
	pg_assert_same(null, ws_ai_mk_back($journal, array('status' => 'open') + $now), 'opened since');
	pg_assert_same(null, ws_ai_mk_back($journal, array('assignee_id' => '5') + $now), 'handed on since');

	$status = ws_ai_mk_journal(workspace_ai_mail_kinds_test_row(), array('status' => 'closed'));
	pg_assert_same(array('as_it_was' => true, 'status' => 'open'), ws_ai_mk_back($status, workspace_ai_mail_kinds_test_row(array('status' => 'closed', 'assignee_id' => 6))), 'whoever took it since keeps it');

	$held = ws_ai_mk_journal(workspace_ai_mail_kinds_test_row(), array('assignee_id' => 5));
	pg_assert_same(array('as_it_was' => true, 'assign' => 'none'), ws_ai_mk_back($held, workspace_ai_mail_kinds_test_row(array('assignee_id' => 5))), 'back to nobody');

	pg_assert_contains("empty(\$changes['as_it_was']) && function_exists('ws_mail_away_stand_in')", pg_test_function_source('ws_mail_conversation_check'), 'given back to the holder itself');
}

// Undo is open whoever applied it, for 7 days, one conversation or many.
function test_ws_ai_mk_undo_open()
{
	$types = workspace_ai_mail_kinds_test_types();
	$now = 1000000;
	$row = array('record_type' => 'mail_state', 'action' => 'bulk', 'record_id' => 0, 'status' => 'applied', 'applied_by_kind' => 'user', 'decided_at' => $now - 60,
		'fields' => '{"type":"mail_state"}', 'snapshot' => json_encode(array('undo' => array(78 => array('open', 0, 'closed', 0)))));

	pg_assert_true(ws_agent_undo_open($row, $now), 'the person who pressed Apply may undo it');
	pg_assert_false(ws_agent_undo_open(array('record_type' => 'product') + $row, $now), 'another kind only when it was applied at once');
	pg_assert_false(ws_agent_undo_open(array('decided_at' => $now - WS_AGENT_UNDO_SECONDS - 1) + $row, $now));
	pg_assert_false(ws_agent_undo_open(array('status' => 'undone') + $row, $now));

	pg_assert_same(array(78 => array('open', 0, 'closed', 0)), ws_ai_mk_undo_of($row));
	pg_assert_same('bulk', ws_agent_undo_reverse($row, $types)['action']);
	pg_assert_same(null, ws_agent_undo_reverse(array('snapshot' => '{"done":0}') + $row, $types), 'nothing was changed');

	$one = array('action' => 'update', 'record_id' => 78, 'fields' => json_encode(array(array('name' => 'status', 'from' => 'open', 'to' => 'closed')))) + $row;
	pg_assert_same('update', ws_agent_undo_reverse($one, $types)['action']);

	pg_assert_true(ws_talk_leave_may('mail_state', 'update', array('status', 'holder'), $types), 'it can be undone, so a leave may apply it');
	pg_assert_true(ws_talk_leave_row_may($row, $types), 'so may many on one card');
	pg_assert_false(ws_talk_leave_may('product', 'bulk', array(), $types), 'any other bulk change is asked');
	pg_assert_false(ws_agent_applies_at_once(array($row), WS_TIER_REVERSIBLE, $types), 'an application\'s agent never applies many at once');
}

// What the card says after Apply and after Undo.
function test_ws_ai_mk_card_words()
{
	$change = array('id' => 4, 'type' => 'mail_state', 'type_label' => 'E-mail conversation', 'action' => 'bulk', 'action_label' => 'Bulk change', 'record_label' => 'Close 25 conversations',
		'fields' => array(array('label' => 'Hello · A', 'from' => 'Open', 'to' => 'Closed', 'html' => '')), 'status' => 'applied', 'decided' => '15:24', 'can_undo' => true,
		'bulk' => array('total' => 25, 'delete' => false, 'create' => false, 'mine' => true, 'undone' => '',
			'progress' => array('done' => 23, 'skipped' => 2, 'failed' => 0, 'total' => 25, 'errors' => array(ws_ai_mk_moved_text(array('moved' => 2))))));

	$card = ws_talk_change_card($change, '');
	pg_assert_true($card['can_undo']);
	pg_assert_same(24, $card['more']);
	pg_assert_contains('2 conversations changed after this was proposed', $card['note']);

	$change['status'] = 'undone';
	$change['bulk']['undone'] = ws_ai_mk_undone_text(22, 1);
	$card = ws_talk_change_card($change, '');
	pg_assert_false($card['can_undo']);
	pg_assert_same('22 conversations have their status and holder back. 1 was changed since or cannot be put back, and stays as it is.', $card['note']);
	pg_assert_same('', ws_ai_mk_moved_text(array()));
}

// No sentence of the kind carries a conversation's number.
function test_ws_ai_mk_no_number_in_a_sentence()
{
	$write = pg_test_function_source('ws_ai_mk_bulk_write');
	pg_assert_true(strpos($write, "'#'") === false, 'a refusal is told by its reason');
	pg_assert_true(strpos($write, "['lines']") === false, 'the decision lists no record');
	pg_assert_true(strpos($write, 'ws_ai_mk_allowed(') < strpos($write, 'ws_ai_mk_write('), 'the right is asked again');
	pg_assert_true(strpos($write, 'ws_ai_mk_unmoved(') < strpos($write, 'ws_ai_mk_write('), 'so is what it holds');

	$set = pg_test_function_source('ws_ai_mk_write');
	pg_assert_true(strpos($set, '$keep(') < strpos($set, 'ws_mail_conversation_set('), 'what it had is kept before it is written');
}
