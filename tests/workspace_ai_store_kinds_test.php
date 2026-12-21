<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the store's writes an assistant proposes
 * (includes/workspace/ai_store_kinds.php): the permission Pinegrap AI's
 * application needs for each kind and the words that ask for it, the moves a
 * return takes and the fields each reads, a gift card issued or deleted, and
 * both kinds asked one by one: never under a leave, never at once for a
 * channel agent, never undone from the card.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// The two kinds as ws_ai_store_kinds() makes them, without the tables'
// probes: the literal of its source is not needed, a stand-in catalogue is.
function workspace_ai_store_kinds_test_types()
{
	$scopes = ws_ai_store_scopes();

	return array(
		'return'    => array('actions' => array('update'), 'tier3' => array('status', 'note', 'amount', 'method', 'reference', 'carrier', 'tracking_number'), 'ask_always' => true, 'scope' => $scopes['return']['read'],
			'fields' => array('status' => array('enum', ws_ai_store_return_statuses(), 'Status', 'status'), 'note' => array('long', 2000, 'Note', 'decision_note'), 'amount' => array('money', 0, 'Refund amount', ''))),
		'gift_card' => array('actions' => array('create', 'delete'), 'tier3' => array('amount', 'expiration_date', 'notes'), 'ask_always' => true, 'scope' => $scopes['gift_card']['read'],
			'fields' => array('amount' => array('money', 4294967295, 'Amount', 'amount'), 'notes' => array('long', 2000, 'Notes', 'notes'))),
		'note'      => array('actions' => array('create'), 'fields' => array('title' => array('text', 255, 'Title', 'title'))),
	);
}

// Pinegrap AI proposes a return only with orders:read and orders:write, a
// gift card only with gift_cards:write; the refusal names what is missing
// and where it is granted, with Claude's insufficient_scope hint.
function test_ws_ai_store_scope_refusal_names_the_permission()
{
	pg_assert_same('', ws_ai_store_scope_refusal('return', array('orders:read', 'orders:write')), 'a return with both order permissions');
	pg_assert_same('', ws_ai_store_scope_refusal('gift_card', array('gift_cards:write')), 'a gift card with its write alone');
	pg_assert_same('', ws_ai_store_scope_refusal('product', array()), 'a kind of changes.php is not asked here');

	$refused = ws_ai_store_scope_refusal('return', array('orders:read'));
	pg_assert_contains('orders:write', $refused, 'the missing write is named');
	pg_assert_true(strpos($refused, 'orders:read ') === false, 'a permission held is not named');
	pg_assert_contains('Site Settings > Assistants and agents', $refused, 'where it is granted');
	pg_assert_contains(pg_agent_guide_hint('insufficient_scope')['hint'], $refused, 'with the hint Claude gets');

	pg_assert_contains('gift_cards:write', ws_ai_store_scope_refusal('gift_card', array('gift_cards:read', 'orders:write')), 'reading gift cards is not writing them');
}

// No assistant key holds gift_cards:read (spendable codes), so a gift card
// change is never asked for it: an application's proposal needs the write.
function test_ws_ai_store_gift_card_needs_no_read_of_codes()
{
	$scopes = ws_ai_store_scopes();

	pg_assert_contains('gift_cards:read', api_assistant_scopes_left_out(), 'assistants\' keys are made without gift_cards:read');
	pg_assert_false(in_array('gift_cards:read', $scopes['gift_card'], true), 'a gift card change never asks gift_cards:read');
	pg_assert_same(array('gift_cards:write'), ws_proposal_scopes(array(array('type' => 'gift_card')), workspace_ai_store_kinds_test_types()), 'an application\'s proposal asks the kind\'s own scope');
	pg_assert_same(array('orders:read'), ws_proposal_scopes(array(array('type' => 'return')), workspace_ai_store_kinds_test_types()), 'a return is read with orders:read');
}

// The moves a return takes: what staff may move it to, a refund only once
// received, a rejection with its note, each move with its own fields.
function test_ws_ai_store_return_refusal_moves()
{
	$moves = pg_return_staff_actions('requested');

	pg_assert_same('', ws_ai_store_return_refusal('requested', array('status' => 'approved', 'note' => 'Send it back'), $moves), 'a request approved');
	pg_assert_same('', ws_ai_store_return_refusal('requested', array('status' => 'rejected', 'note' => 'Past the window'), $moves), 'a request rejected with its reason');
	pg_assert_same(lang('Tell the customer why the return is rejected.'), ws_ai_store_return_refusal('requested', array('status' => 'rejected', 'note' => ' '), $moves), 'a rejection needs its note');
	pg_assert_same(lang('Choose the status the return moves to.'), ws_ai_store_return_refusal('requested', array('note' => 'x'), $moves), 'a change with no status');
	pg_assert_contains('carrier', ws_ai_store_return_refusal('requested', array('status' => 'rejected', 'note' => 'x', 'carrier' => 'ups'), $moves), 'a field the move does not read is named');
	pg_assert_true(ws_ai_store_return_refusal('requested', array('status' => 'refunded', 'amount' => 100, 'method' => 'manual'), $moves) !== '', 'a request is not refunded');
	pg_assert_true(ws_ai_store_return_refusal('closed', array('status' => 'approved'), pg_return_staff_actions('closed')) !== '', 'a closed return is not approved');
}

// A refund: a received return, a method of the two, an amount above 0 for
// the payment service (a recorded refund may give back nothing more).
function test_ws_ai_store_return_refusal_refund()
{
	$moves = pg_return_staff_actions('received');

	pg_assert_same('', ws_ai_store_return_refusal('received', array('status' => 'refunded', 'amount' => 2500, 'method' => 'driver'), $moves), 'a received return refunded through the payment service');
	pg_assert_same('', ws_ai_store_return_refusal('received', array('status' => 'refunded', 'amount' => 0, 'method' => 'manual', 'reference' => 'Bank 12'), $moves), 'a recorded refund of 0');
	pg_assert_same(lang('Choose how the money goes back: driver or manual.'), ws_ai_store_return_refusal('received', array('status' => 'refunded', 'amount' => 100), $moves), 'a refund needs its method');
	pg_assert_same(lang('The refund amount must be greater than 0.'), ws_ai_store_return_refusal('received', array('status' => 'refunded', 'amount' => 0, 'method' => 'driver'), $moves), 'the payment service refunds more than 0');
	pg_assert_same(lang('The refund amount must be greater than 0.'), ws_ai_store_return_refusal('received', array('status' => 'refunded', 'method' => 'manual'), $moves), 'a refund needs its amount');
	pg_assert_contains('reference', ws_ai_store_return_refusal('received', array('status' => 'closed', 'reference' => 'x'), $moves), 'a refund\'s field on a close is refused');
}

// A gift card issued holds an amount; one deleted was never spent from and
// is no customer's store credit.
function test_ws_ai_store_gift_card_refusal()
{
	pg_assert_same('', ws_ai_store_gift_card_refusal('create', null, array('amount' => 5000)), 'issued with an amount');
	pg_assert_same(lang('The amount must be greater than 0.'), ws_ai_store_gift_card_refusal('create', null, array('amount' => 0)), 'issued empty');
	pg_assert_same('', ws_ai_store_gift_card_refusal('delete', array('amount' => 5000, 'balance' => 5000, 'user_id' => 0), array()), 'deleted unspent');
	pg_assert_same(lang('A gift card that was spent from is not deleted.'), ws_ai_store_gift_card_refusal('delete', array('amount' => 5000, 'balance' => 1200, 'user_id' => 0), array()), 'spent from');
	pg_assert_same(lang('A store credit card is not deleted. Void it on the customer\'s screen.'), ws_ai_store_gift_card_refusal('delete', array('amount' => 5000, 'balance' => 5000, 'user_id' => 7), array()), 'a store credit');
	pg_assert_same(lang('That gift card could not be found.'), ws_ai_store_gift_card_refusal('delete', null, array()), 'no card');
}

// Both kinds are asked one by one: classed asks for a leave, tier 3 so the
// card offers no undo, and never applied at once for a channel agent even
// of tier 3, while another kind of that tier still is.
function test_ws_ai_store_kinds_always_ask()
{
	$types = workspace_ai_store_kinds_test_types();
	$leave = ws_talk_leave_kinds();

	foreach (array('return' => array('status'), 'gift_card' => array('amount')) as $kind => $fields) {
		pg_assert_same('asks', $leave[$kind] ?? '', $kind . ' is asked under a leave');
		$action = $types[$kind]['actions'][0];
		pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier($kind, $action, $fields, $types), $kind . ' is tier 3');

		$row = array('record_type' => $kind, 'record_id' => 4, 'action' => $action, 'fields' => json_encode(array(array('name' => $fields[0], 'from' => '', 'to' => 'x'))));
		pg_assert_false(ws_agent_applies_at_once(array($row), WS_TIER_IRREVERSIBLE, $types), $kind . ' waits for a person whatever the agent\'s tier');
		pg_assert_same(null, ws_agent_undo_reverse($row, $types), $kind . ' offers no undo');
	}

	$note = array('record_type' => 'note', 'record_id' => 0, 'action' => 'create', 'fields' => json_encode(array(array('name' => 'title', 'from' => '', 'to' => 'x'))));
	pg_assert_true(ws_agent_applies_at_once(array($note), WS_TIER_IRREVERSIBLE, $types), 'a kind without ask_always is still applied at once at its tier');
}

// The kinds join ws_change_types() through its hook, are checked by
// ws_change_check() and offered to Pinegrap AI through propose_change, which
// asks the application's permission before anything else of the change.
function test_ws_ai_store_kinds_are_wired()
{
	pg_assert_contains('ws_ai_store_kinds()', pg_test_function_source('ws_change_types'), 'ws_change_types() adds the kinds');
	pg_assert_contains('ws_ai_store_check(', pg_test_function_source('ws_change_check'), 'ws_change_check() checks them');
	pg_assert_contains('ws_ai_store_scope_refusal(', pg_test_function_source('ws_ai_propose_change'), 'propose_change asks the application\'s permission');
	pg_assert_true(function_exists('ws_change_write_return') && function_exists('ws_change_write_gift_card'), 'each kind has its writer');
}
