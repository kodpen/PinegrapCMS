<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a condition on the record that starts a flow
 * (includes/workspace/draft_start_condition.php): "tell me of orders over
 * 5.000 TL" is handed from propose_scheduled_action to a ready setup or to
 * propose_flow, and neither drafts it without the condition. The runs are
 * PHP processes of their own (tests/helpers/scheduled_draft_change_run.php,
 * tests/helpers/change_currency_run.php); no model is asked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function draft_start_test_run($ask, $helper = 'scheduled_draft_change_run')
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/' . $helper . '.php') . ' ' . escapeshellarg(base64_encode(json_encode($ask))), $lines);
	$run = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($run), 'the run answered: ' . substr(implode("\n", $lines), 0, 400));

	return (array) $run;
}

function draft_start_test_draft($conditions = array(), $text = 'Yeni sipariş', $when = array('type' => 'event', 'event' => 'order.created'))
{
	return array('name' => 'x', 'when' => $when, 'conditions' => $conditions, 'action' => array('type' => 'notify', 'user_ids' => array(1), 'text' => $text), 'follow' => array(), 'missing' => 'Tutar denetlenemiyor.');
}

function test_draft_start_condition_is_offered_to_the_drafting_call()
{
	$asked = draft_start_test_run(array('draft' => draft_start_test_draft()))['asked'];
	pg_assert_contains('{"type":"record","asks":"..."}', $asked);
	pg_assert_contains('never write that it cannot be checked', $asked);
}

function test_draft_start_condition_is_handed_over()
{
	$sentence = '5.000 TL üstü sipariş gelince bana haber ver.';

	// Named by the drafting call, or left out by it as in the issue.
	foreach (array(array(array('type' => 'record', 'asks' => 'toplamı 5.000 TL üstü')), array()) as $conditions) {
		$run = draft_start_test_run(array('sentence' => $sentence, 'draft' => draft_start_test_draft($conditions, '5.000 TL üstü sipariş geldi')));
		pg_assert_same(0, $run['drafted'], 'no draft without the amount');
		pg_assert_contains('5.000 TL', $run['told']);
		pg_assert_contains('Never write that the condition cannot be checked', $run['told']);
		pg_assert_contains('/flows?quick=big_order', $run['told'], 'the ready setup with its address');

		foreach (array('quick=paid', 'quick=thanks', 'quick=erp') as $other) {
			pg_assert_false(strpos($run['told'], $other) !== false, 'not ' . $other);
		}

		pg_assert_same(array('propose_flow'), $run['loaded'], 'the flow tool is given');
		pg_assert_contains('Otherwise call propose_flow', $run['told']);
		pg_assert_contains('{{trigger.record_id}}', $run['told'], 'with the boxes named');
		pg_assert_contains('propose_flow', $run['again']['error'] ?? '', 'the same sentence is not drafted again');
	}

	$run = draft_start_test_run(array('no_ready' => true, 'sentence' => $sentence, 'draft' => draft_start_test_draft()));
	pg_assert_contains(' Call propose_flow', $run['told'], 'nothing ready: a flow');

	// A condition with no sum: no setup of an amount is named.
	$run = draft_start_test_run(array('sentence' => 'Almanya\'dan sipariş gelince haber ver.', 'draft' => draft_start_test_draft(array(array('type' => 'record', 'asks' => 'ülkesi Almanya')))));
	pg_assert_same(0, $run['drafted']);
	pg_assert_contains('ülkesi Almanya', $run['told']);
	pg_assert_false(strpos($run['told'], 'big_order') !== false);

	// A start at a time goes to the box that finds records.
	$run = draft_start_test_run(array('sentence' => 'Her sabah büyük siparişleri yaz.', 'draft' => draft_start_test_draft(array(array('type' => 'record', 'asks' => 'büyük')), 'x', array('type' => 'at', 'date' => '2027-01-05', 'time' => '09:00', 'repeat' => 'daily'))));
	pg_assert_contains('records_find', $run['told']);
}

function test_draft_start_condition_without_a_turn_or_the_tool()
{
	foreach (array(array('steps' => 6), array('no_flow' => true)) as $case) {
		$ask = $case + array('sentence' => '5.000 TL üstü sipariş gelince haber ver.', 'draft' => draft_start_test_draft());
		$run = draft_start_test_run($ask);
		pg_assert_contains('quick=big_order', $run['told'], 'a ready setup needs no turn');
		pg_assert_false(stripos($run['told'], 'call propose_flow') !== false);
		pg_assert_contains('Flows canvas', draft_start_test_run($ask + array('no_ready' => true))['told'], 'else where it is built');
	}
}

function test_draft_start_condition_on_a_road_with_no_step_after()
{
	// A caller that is no step of the assistant drafts at the highest step:
	// nothing follows, so no tool is named that nobody could call.
	foreach (array(false, true) as $no_ready) {
		$run = draft_start_test_run(array('steps' => PHP_INT_MAX - 1, 'no_ready' => $no_ready, 'sentence' => '5.000 TL üstü sipariş gelince haber ver.', 'draft' => draft_start_test_draft()));
		pg_assert_same(0, $run['drafted']);
		pg_assert_same(array(), $run['loaded'], 'no tool is given');
		pg_assert_contains('built on the Flows canvas', $run['told']);
		pg_assert_false(strpos($run['told'], 'propose_flow') !== false, 'propose_flow is not named');
	}
}

function test_draft_start_condition_leaves_the_others_alone()
{
	$metric = array(array('type' => 'metric', 'metric' => 'sales_today', 'op' => 'gt', 'value' => 5000));

	foreach (array(
		array('Sipariş gelince bana haber ver.', array()),
		array('Yeni sipariş gelince 50 TL\'lik kupon görevi aç.', array()),
		array('Sipariş gelince "500 TL üstü kargo bedava" başlıklı bir görev aç.', array()),
		array('Yeni müşteri gelince “5.000 TL üstü” diye yaz.', array()),
		array('Sipariş gelince günlük satış 5.000 TL\'yi geçerse yaz.', $metric),
	) as $case) {
		$run = draft_start_test_run(array('sentence' => $case[0], 'draft' => draft_start_test_draft($case[1])));
		pg_assert_same(1, $run['drafted'], $case[0]);
		pg_assert_same(array(), $run['loaded'], $case[0]);
	}

	// A sum in a sentence that starts at a time is a text or a count.
	$run = draft_start_test_run(array('sentence' => 'Her sabah satış 5.000 TL üstündeyse yaz.', 'draft' => draft_start_test_draft(array(), 'x', array('type' => 'at', 'date' => '2027-01-05', 'time' => '09:00', 'repeat' => 'daily'))));
	pg_assert_same(1, $run['drafted']);
}

function test_draft_start_condition_the_sums_that_compare()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/draft_start_condition.php');

	foreach (array('5.000 TL üstü sipariş gelince', '500 doların üstünde sipariş gelince', '5.000 TL ve üstü', 'Toplamı 2.000 liradan fazla olan siparişler', 'toplamı 400 TL\'yi geçerse', '400 TL\'yi aşan', '100 TL altında',
		'5.000 TL\'den büyük siparişler', 'en az 5.000 TL', '₺5.000 üzeri', 'orders over $500', 'an order of $500 or more', 'when the total passes 500 dollars', 'at least €50', 'less than 20 euros') as $text) {
		pg_assert_same(1, count(ws_draft_start_sums($text)), $text);
	}

	foreach (array('50 TL\'lik kupon', 'fiyatı 400 TL yap', '3 günden fazla bekleyen sipariş', 'stok 5 altına inince', '"5.000 TL üstü" yaz', '500 TL geciken ödeme', 'a $20 voucher', '') as $text) {
		pg_assert_same(0, count(ws_draft_start_sums($text)), $text);
	}
}

function test_draft_start_condition_in_propose_flow()
{
	$start = array('id' => 'start', 'kind' => 'event', 'settings' => array('event' => 'order.created'));
	$tell = array('id' => 'tell', 'kind' => 'notify', 'settings' => array('text' => 'x'));
	$check = array('id' => 'check', 'kind' => 'condition', 'settings' => array('rule' => array('type' => 'value', 'ref' => '{{node.read.total}}', 'op' => 'gt', 'value' => '5000')));
	$read = array('id' => 'read', 'kind' => 'record_get', 'settings' => array('record' => 'order'));
	$ask = function ($request, $boxes, $state = array()) {
		return draft_start_test_run(array('do' => 'flow', 'request' => $request, 'state' => $state, 'args' => array('name' => 'x', 'currency' => 'TRY', 'boxes' => $boxes)), 'change_currency_run');
	};
	$request = '5.000 TL üstü sipariş gelince bana haber ver.';

	$run = $ask($request, array($start, $tell));
	pg_assert_same(null, $run['draft'], 'not drafted without the condition');
	pg_assert_contains('"5.000 TL"', $run['answer']['error'] ?? '');
	pg_assert_contains('condition box', $run['answer']['error'] ?? '');

	pg_assert_true(!empty($ask($request, array($start, $tell), array('flow_start_asked' => 1))['draft']), 'asked once');
	$run = $ask($request, array($start, $read, $check, $tell));
	pg_assert_same('96.89', $run['draft']['data']['graph']['nodes'][2]['config']['rule']['value'] ?? null, 'the right one, converted');
	pg_assert_contains('“Open as a flow”', $run['answer']['note'], 'the button by its name');
	pg_assert_contains('amount as money alone', $run['answer']['note']);

	pg_assert_true(!empty($ask('Sipariş gelince 50 TL\'lik kupon görevi aç', array($start, $tell))['draft']), 'a sum that compares nothing');
	pg_assert_true(!empty($ask($request, array(array('id' => 'start', 'kind' => 'manual', 'settings' => array()), $tell))['draft']), 'no event starts it');
}

/** A flow drafted again in one answer leaves one card. */
function test_draft_start_condition_a_flow_drafted_twice()
{
	$flow = function ($name, $value) {
		return array('name' => $name, 'boxes' => array(array('id' => 'check', 'kind' => 'condition', 'settings' => array('rule' => array('type' => 'metric', 'metric' => 'sales_today', 'op' => 'gt', 'value' => $value)))));
	};
	$ask = function ($first, $then) {
		return draft_start_test_run(array('do' => 'flow', 'request' => 'x', 'args' => $first, 'then' => $then, 'graph' => array('nodes' => array())), 'change_currency_run');
	};
	$values = function ($run) {
		return array_map(function ($draft) {
			return $draft['data']['graph']['nodes'][0]['config']['rule']['value'];
		}, $run['drafts']);
	};

	$run = $ask($flow('Büyük sipariş', '3'), array($flow('büyük  sipariş ', '5')));
	pg_assert_same(array('5'), $values($run), 'the same name: the later one alone');
	pg_assert_contains('that one is gone', $run['then'][0]['note']);
	pg_assert_false(strpos($run['answer']['note'], 'that one is gone') !== false, 'the first replaces nothing');

	$run = $ask($flow('A', '1'), array($flow('B', '2'), $flow('C', '3'), $flow('A', '4')));
	pg_assert_same(array('4', '2'), $values($run), 'two flows stand, and one of them can still be mended');
	pg_assert_contains('At most 2', $run['then'][1]['error'] ?? '');

	$run = $ask($flow('', '1'), array($flow('', '2')));
	pg_assert_same(2, count($run['drafts']), 'no name says nothing');

	// Changes to one flow: only what covers the earlier changes replaces them.
	$set = function ($ids, $flow_id = 4) {
		return array('flow_id' => $flow_id, 'changes' => array_map(function ($id) {
			return array('op' => 'set', 'id' => $id, 'label' => 'x');
		}, $ids));
	};
	pg_assert_same(1, count($ask($set(array('a')), array($set(array('a', 'b'))))['drafts']));
	pg_assert_same(2, count($ask($set(array('a', 'b')), array($set(array('a'))))['drafts']), 'no part of the first is lost');
	pg_assert_same(2, count($ask($set(array('a')), array($set(array('a'), 5)))['drafts']), 'another flow');
	$run = $ask($set(array('a', 'b')), array($set(array('c')), $set(array('d')), $set(array('c'))));
	pg_assert_contains('At most 2', $run['then'][1]['error'] ?? '', 'a third is still refused');
	pg_assert_same(true, $run['then'][2]['ok'] ?? false);
}
