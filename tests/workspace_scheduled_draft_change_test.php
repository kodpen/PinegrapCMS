<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a record changed at a set time asked of propose_scheduled_action
 * (includes/workspace/scheduled_draft.php): it is handed to propose_flow,
 * whose box "Change a record" makes the change, and no reminder is drafted in
 * its place. Each run is a PHP process of its own
 * (tests/helpers/scheduled_draft_change_run.php); no model is asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function scheduled_draft_change_test_run($ask, $helper = 'scheduled_draft_change_run')
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/' . $helper . '.php') . ' ' . escapeshellarg(base64_encode(json_encode($ask))), $lines);
	$run = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($run), 'the run answered: ' . implode("\n", $lines));

	return (array) $run;
}

function scheduled_draft_change_test_draft($action, $follow = array())
{
	return array('name' => 'x', 'when' => array('type' => 'at', 'date' => '2027-01-05', 'time' => '09:00', 'repeat' => 'none'), 'conditions' => array(), 'action' => $action, 'follow' => $follow, 'missing' => '');
}

function scheduled_draft_change_test_product()
{
	return array('type' => 'change', 'record' => 'product', 'action' => 'update');
}

function test_scheduled_draft_change_is_offered_to_the_drafting_call()
{
	$asked = scheduled_draft_change_test_run(array('draft' => scheduled_draft_change_test_draft(scheduled_draft_change_test_product())))['asked'];

	pg_assert_contains('"type":"change"', $asked, 'a record change is an answer it may give');
	pg_assert_contains('{"record":"product","what":"Product","action":["update"]}', $asked, 'with the kinds the box takes');
	pg_assert_contains('"record":"contact"', $asked, 'one this person may not change too: the site says so, not the model');

	foreach (array('product_new', 'setting', 'only_persons') as $kind) {
		pg_assert_false(strpos($asked, '"record":"' . $kind . '"') !== false, 'not a kind the box does not take: ' . $kind);
	}
}

function test_scheduled_draft_change_goes_to_the_flow_tool()
{
	$run = scheduled_draft_change_test_run(array('draft' => scheduled_draft_change_test_draft(scheduled_draft_change_test_product())));

	pg_assert_same(0, $run['drafted'], 'no reminder drafted');
	pg_assert_true(empty($run['state']['proposals']['scheduled']), 'no card');
	pg_assert_same(array('propose_flow'), $run['loaded'], 'the flow tool given, whatever the words of the request');
	pg_assert_same(array('flow'), $run['state']['tools_loaded'], 'and kept for the next step');
	pg_assert_contains('Call propose_flow', $run['told'], 'the conversation is told to');
	pg_assert_contains('14 dolar', $run['told'], 'with the same request');
	pg_assert_contains('2027-01-05', $run['told'], 'and when it runs');
	pg_assert_same(2, $run['steps'], 'one step taken');

	$follow = array(array('on' => 'done', 'do' => scheduled_draft_change_test_product()));
	$run = scheduled_draft_change_test_run(array('draft' => scheduled_draft_change_test_draft(array('type' => 'post', 'channel_id' => 3, 'body' => 'x'), $follow)));
	pg_assert_same(0, $run['drafted'], 'a change that follows something else as well');
	pg_assert_contains('propose_flow', $run['told'], 'is a flow');
}

function test_scheduled_draft_change_does_not_go_round()
{
	$run = scheduled_draft_change_test_run(array('draft' => scheduled_draft_change_test_draft(scheduled_draft_change_test_product())));

	pg_assert_contains('propose_flow', $run['again']['error'] ?? '', 'the same sentence is not drafted again');
	pg_assert_true(!empty($run['another']['ok']), 'another one of the request is');
	pg_assert_true(isset($run['third']['error']), 'the one handed over counts among the two');
}

function test_scheduled_draft_change_without_a_turn_or_the_tool()
{
	$draft = scheduled_draft_change_test_draft(scheduled_draft_change_test_product());

	pg_assert_contains('Call propose_flow', scheduled_draft_change_test_run(array('steps' => 5, 'draft' => $draft))['told'], 'one turn with tools left');

	foreach (array('no turn left' => array('steps' => 6), 'no flow tool here' => array('no_flow' => true)) as $case => $ask) {
		$run = scheduled_draft_change_test_run($ask + array('draft' => $draft));
		pg_assert_false(strpos($run['told'], 'Call propose_flow') !== false, $case . ': not sent to it');
		pg_assert_contains('Change a record', $run['told'], $case . ': the box that does it is named');
		pg_assert_contains('Never say that it cannot be done', $run['told'], $case . ': nor said to be impossible');
	}
}

function test_scheduled_draft_change_that_cannot_be_made()
{
	$run = scheduled_draft_change_test_run(array('draft' => scheduled_draft_change_test_draft(array('type' => 'change', 'record' => 'contact', 'action' => 'update'))));
	pg_assert_contains('Ada may not change', $run['told'], 'a person without the right');
	pg_assert_same(array(), $run['loaded'], 'is not sent to the flow tool');

	$kinds = array('no kind listed' => array('record' => ''), 'a kind no run changes' => array('record' => 'setting'), 'an action the kind does not take' => array('record' => 'product', 'action' => 'delete'));

	foreach ($kinds as $case => $change) {
		$run = scheduled_draft_change_test_run(array('draft' => scheduled_draft_change_test_draft($change + array('type' => 'change', 'action' => 'update'))));
		pg_assert_contains('does not make this change', $run['told'], $case);
		pg_assert_same(0, $run['drafted'], $case . ': no reminder in its place');
	}
}

function test_scheduled_draft_change_typed_without_a_conversation()
{
	$result = scheduled_draft_change_test_run(array('do' => 'typed', 'draft' => scheduled_draft_change_test_draft(scheduled_draft_change_test_product())))['result'];
	pg_assert_same(false, $result['ok'], 'no draft');
	pg_assert_contains('Flows canvas', $result['error'], 'where to do it');
	pg_assert_contains('Change a record', $result['error'], 'with which box');

	$result = scheduled_draft_change_test_run(array('do' => 'typed', 'draft' => scheduled_draft_change_test_draft(array('type' => 'change', 'record' => 'contact'))))['result'];
	pg_assert_same('You may not change a record of this kind.', $result['error'], 'nor for one without the right');
}

function test_scheduled_draft_change_leaves_the_others_alone()
{
	$run = scheduled_draft_change_test_run(array('draft' => scheduled_draft_change_test_draft(array('type' => 'notify', 'user_ids' => array(1), 'text' => 'Fiyatı değiştir'))));
	pg_assert_same(1, $run['drafted'], 'a reminder asked for is drafted');
	pg_assert_same(array(), $run['loaded'], 'without the flow tool');
}

// The words of such a request call for no flow group: only loading it does.
function test_scheduled_draft_change_flow_tool_reaches_the_next_step()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	$request = '5 Ocak 2027 sabah 9\'da kupanın fiyatını 14 dolar yap.';
	pg_assert_false(in_array('flow', ws_ai_tool_groups_called($request, false, array()), true), 'not by its words');

	$loaded = ws_ai_load_tools_groups(array('propose_flow'), array('propose_flow', 'read_flow'), array());
	pg_assert_true(in_array('flow', ws_ai_tool_groups_called($request, false, $loaded['loaded']), true), 'once loaded');
}

// The amounts of the two requests, as propose_flow takes them.
function test_scheduled_draft_change_money_of_the_flow()
{
	$box = function ($minor) {
		return array(array('id' => 'set', 'kind' => 'change', 'settings' => array('record' => 'product', 'action' => 'update', 'id' => 3, 'fields' => array('price' => $minor))));
	};
	$price = function ($run) {
		return $run['draft']['data']['graph']['nodes'][0]['config']['fields']['price'] ?? null;
	};

	$run = scheduled_draft_change_test_run(array('do' => 'flow', 'request' => 'fiyatı 14 dolar olsun', 'args' => array('name' => 'x', 'boxes' => $box(1400))), 'change_currency_run');
	pg_assert_same(1400, $price($run), '14 dollars in minor units');

	$run = scheduled_draft_change_test_run(array('do' => 'flow', 'request' => 'fiyatını 400 TL yap', 'args' => array('name' => 'x', 'currency' => 'TRY', 'boxes' => $box(40000))), 'change_currency_run');
	pg_assert_same(775, $price($run), '400 lira converted, in minor units');
	pg_assert_contains('₺400.00', $run['draft']['notes'][0] ?? '', 'and the card says both');

	$run = scheduled_draft_change_test_run(array('do' => 'flow', 'request' => 'fiyatını 400 TL yap', 'args' => array('name' => 'x', 'boxes' => $box(40000))), 'change_currency_run');
	pg_assert_same(null, $run['draft'], 'never 400 dollars for 400 lira');
}

// The tool itself sends such a request to propose_flow, so that most never
// come here.
function test_scheduled_draft_change_is_told_in_the_tool()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_draft.php');

	$told = ws_scheduled_draft_ai_tool(function ($name, $description) {
		return $description;
	});
	pg_assert_contains('A record changed at a set time', $told, 'what is no scheduled action');
	pg_assert_contains('draft it with propose_flow', $told, 'and which tool drafts it');
}

function test_scheduled_draft_leaves_its_row_on_the_work_list()
{
	$write = array('type' => 'post', 'channel_id' => 3, 'body' => 'Good morning');
	$run = scheduled_draft_change_test_run(array('draft' => scheduled_draft_change_test_draft($write)));
	pg_assert_same(1, $run['drafted']);
	pg_assert_same(array(array('propose_scheduled_action', 'drafted')), $run['rows'] ?? array(), 'a draft kept');

	$run = scheduled_draft_change_test_run(array('draft' => array('missing' => '', 'name' => '')));
	pg_assert_same(0, $run['drafted']);
	pg_assert_same(array(array('propose_scheduled_action', 'error')), $run['rows'] ?? array(), 'one that was not made');

	$run = scheduled_draft_change_test_run(array('draft' => scheduled_draft_change_test_draft(scheduled_draft_change_test_product())));
	pg_assert_same(array(), $run['rows'] ?? array(), 'a flow is drafted in its place, with a row of its own');
}
