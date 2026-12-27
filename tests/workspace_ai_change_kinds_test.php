<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rules of a kind of change given when needed
 * (ai_change_kinds.php): which kinds a request's words name, and the first
 * call for a kind not told, which is answered with its rules and makes no
 * card. How big a step is: workspace_ai_step_size_test.php.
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');

// The gate as it runs for a person who may change every kind but an order.
function ws_ai_change_kinds_test_gate($row, &$state, $kinds, $given = array(), $bulk = false)
{
	if (!function_exists('ws_ai_change_kinds_test_gate_run')) {
		$source = str_replace(
			array('function ws_ai_change_kinds_gate(', 'ws_ai_asker($row)', 'ws_ai_change_kinds_allowed($asker, $channel_id)', 'ws_ai_change_kinds_rules($asker, $channel_id, array($kind), $bulk)'),
			array('function ws_ai_change_kinds_test_gate_run(', "array('id' => 3)", "array_diff_key(ws_change_types(), array('order' => 1))", "((\$bulk ? 'BULK ' : '') . 'RULES OF ' . \$kind)"),
			pg_test_function_source('ws_ai_change_kinds_gate')
		);
		eval($source);
	}

	return ws_ai_change_kinds_test_gate_run($row, $state, $kinds, $given, $bulk);
}

function test_ws_ai_change_kinds_named_by_the_words()
{
	$types = ws_change_types();
	$first = function ($words) use ($types) {
		return ws_ai_change_kinds_named($words, $types)[0] ?? '';
	};

	foreach (array(
		'Kırmızı kupanın STOĞUNU 50 yap' => 'stock', 'Fiyatı 90 olsun' => 'product', 'Yüzde 10 indirim kuponu oluştur' => 'offer', 'Siparişi teslim edildi yap' => 'order',
		'Etkinliği cumaya al' => 'calendar_event', 'Move the event to Friday' => 'calendar_event', 'Son blog yazımın başlığını değiştir' => 'form', 'Add a short link' => 'short_link',
		'Kargo ücretini 60 yap' => 'shipping_method',
	) as $words => $kind) {
		pg_assert_same($kind, $first($words), $words);
	}

	pg_assert_same(array('stock'), ws_ai_change_kinds_named('Kask ürününün stokunu 20 yap', $types), 'a product named for its stock is the stock alone');
	pg_assert_true(in_array('product', ws_ai_change_kinds_named('Ürünün fiyatını 90, stokunu 20 yap', $types), true), 'with its price as well');
	pg_assert_same(array(), ws_ai_change_kinds_named('Onu cumaya al', $types), 'none');
	pg_assert_same(array('x'), ws_ai_change_kinds_named('Zımbayı düzelt', array('x' => array('label' => 'X', 'words' => array('zımba')))), 'a new kind brings its words in its row');
}

function test_ws_ai_change_kinds_first_call_gets_the_rules()
{
	$state = array('change_kinds' => array('stock'));
	$told = ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 2), $state, array('product'), array('price' => 50));

	pg_assert_same('RULES OF product', $told['rules']);
	pg_assert_false(isset($told['error']), 'no failed try');
	pg_assert_true(ws_ai_holds_answer('propose_change', $told), 'an answer of the same turn waits');
	pg_assert_true(ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 2), $state, array('product')) !== null, 'a second call of the turn was written before they were read');
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 3), $state, array('product')), 'the next step goes on');
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 0), $state, array('stock')), 'a kind the request started with');
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 0), $state, array('order')), 'a kind not theirs is refused by the call\'s own checks, without its rules');
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 0), $state, array('no_such')), 'and one that is none');

	$none = array();
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('id' => 1, 'ai_steps' => 0), $none, array('product')), 'a flow\'s job and a request begun before were given every rule');
}

function test_ws_ai_change_kinds_a_chain_and_a_bulk_change()
{
	$state = array('change_kinds' => array('product', 'task'));
	$told = ws_ai_change_kinds_test_gate(array('ai_steps' => 1), $state, array('contact', 'form', 'contact'));
	pg_assert_same("RULES OF contact\nRULES OF form", $told['rules'], 'every kind of a chain at once');

	pg_assert_same('BULK RULES OF product', ws_ai_change_kinds_test_gate(array('ai_steps' => 1), $state, array('product'), array(), true)['rules'], 'a product\'s bulk rules come with the first bulk call');
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('ai_steps' => 2), $state, array('product'), array(), true));
	pg_assert_same(null, ws_ai_change_kinds_test_gate(array('ai_steps' => 1), $state, array('task'), array(), true), 'a task\'s stand in the tool');
}

// The rules never use up the request: with no turn left to call again the
// call is checked as it is, but an amount is not guessed.
function test_ws_ai_change_kinds_on_the_last_turn()
{
	$state = array('change_kinds' => array());
	$row = array('id' => 1, 'ai_steps' => ws_ai_request_turns(array(), array()) - 2);

	pg_assert_same(null, ws_ai_change_kinds_test_gate($row, $state, array('contact'), array('first_name' => 'Ada')));
	pg_assert_contains('No turn is left', ws_ai_change_kinds_test_gate($row, $state, array('product'), array('price' => 50))['error']);
}

function test_ws_ai_change_kinds_are_asked_before_a_card()
{
	foreach (array('ws_ai_propose_change', 'ws_ai_propose_bulk', 'ws_ai_propose_chain') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_true((strpos($source, 'ws_ai_change_kinds_gate(') > 0) && (strpos($source, 'ws_ai_change_kinds_gate(') < strpos($source, "['proposals']['changes'][")), $function);
	}
}
