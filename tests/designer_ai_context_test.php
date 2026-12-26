<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Context and allowance figures of the Page Design Studio's
 * Assistant (includes/designer_ai_context.php): tokens by kind, the share of
 * the window, the fold of older rounds, the month's allowance.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function designer_ai_context_test_talk()
{
	return array(
		array('role' => 'system', 'content' => str_repeat('s', 400)),
		array('role' => 'user', 'content' => str_repeat('p', 800)),
		array('role' => 'assistant', 'content' => '', 'tool_calls' => array(array('id' => 'c1', 'function' => array('name' => 'read_page', 'arguments' => '{"node":"n1"}')))),
		array('role' => 'tool', 'tool_call_id' => 'c1', 'content' => str_repeat('h', 400)),
		array('role' => 'assistant', 'content' => '', 'tool_calls' => array(array('id' => 'c2', 'function' => array('name' => 'read_guide', 'arguments' => '{}')))),
		array('role' => 'tool', 'tool_call_id' => 'c2', 'content' => str_repeat('r', 40)),
		array('role' => 'assistant', 'content' => '', 'tool_calls' => array(array('id' => 'c3', 'function' => array('name' => 'page_set', 'arguments' => '{}')))),
		array('role' => 'tool', 'tool_call_id' => 'c3', 'content' => str_repeat('o', 20)),
		array('role' => 'assistant', 'content' => str_repeat('a', 80)),
	);
}

function test_designer_ai_context_tokens()
{
	pg_assert_same(0, pg_design_ai_context_tokens(''), 'nothing is no token');
	pg_assert_same(1, pg_design_ai_context_tokens('abc'), 'a part of a token is one');
	pg_assert_same(2, pg_design_ai_context_tokens('çğüşöı.!'), 'characters are counted, not bytes');
}

function test_designer_ai_context_measure_kinds()
{
	$kinds = pg_design_ai_context_measure(designer_ai_context_test_talk(), 50);

	pg_assert_same(200 + 100, $kinds['pages'], 'the brief and the page read');
	pg_assert_same(10, $kinds['recipes'], 'a guide read is a recipe');
	pg_assert_same(5 + 20, $kinds['conversation'], 'another tool\'s answer, the words');
	pg_assert_same(100, $kinds['rules'], 'the system text is the standing instructions');
	pg_assert_same(50 + 4 + 1 + 1, $kinds['tools'], 'definitions and the calls\' arguments');
}

function test_designer_ai_context_view()
{
	$view = pg_design_ai_context_view(array('kinds' => array('conversation' => 400, 'pages' => 400, 'recipes' => 0, 'tools' => 200), 'window' => 1000));

	pg_assert_same(100, $view['percent'], 'the whole is the window');
	pg_assert_same('warning', $view['tone'], 'amber from 80');
	pg_assert_same(40, $view['kinds']['pages'], 'a kind\'s share');

	$view = pg_design_ai_context_view(array('kinds' => array('pages' => 790), 'window' => 1000));

	pg_assert_same(79, $view['percent'], 'under 80');
	pg_assert_same('normal', $view['tone'], 'not amber under 80');

	$view = pg_design_ai_context_view(null);

	pg_assert_same(0, $view['percent'], 'nothing measured yet');
	pg_assert_false($view['summarised'], 'nothing folded');
}

function test_designer_ai_context_fold()
{
	$talk = designer_ai_context_test_talk();
	$fold = pg_design_ai_context_fold($talk, array('- read an element on "Home"'), 2);

	pg_assert_same(2, $fold['folded'], 'two of four rounds folded');
	pg_assert_same('system', $fold['messages'][0]['role'], 'the system prompt stays');
	pg_assert_same($talk[1], $fold['messages'][1], 'the brief stays');
	pg_assert_true(strpos($fold['messages'][2]['content'], 'read an element on "Home"') !== false, 'the list stands in for the folded rounds');
	pg_assert_same($talk[6], $fold['messages'][3], 'the kept rounds start at an assistant call');
	pg_assert_same('c3', $fold['messages'][4]['tool_call_id'], 'a tool answer follows its call');
	pg_assert_same(6, count($fold['messages']), 'head, summary, two rounds');

	$none = pg_design_ai_context_fold(array_slice($talk, 0, 4), array(), 2);

	pg_assert_same(0, $none['folded'], 'one round is not folded');
}

function test_designer_ai_month_view()
{
	$now = mktime(12, 0, 0, 2, 10, 2026);
	$view = pg_design_ai_month_view(1000, 22400, $now);

	pg_assert_same(28000, $view['limit'], 'the day\'s limit times February\'s days');
	pg_assert_same(80, $view['percent'], 'the share used');
	pg_assert_same('warning', $view['tone'], 'amber from 80');

	pg_assert_same('danger', pg_design_ai_month_view(1000, 28000, $now)['tone'], 'red when used up');

	$none = pg_design_ai_month_view(0, 5000, $now);

	pg_assert_same(0, $none['limit'], 'no daily limit, no monthly one');
	pg_assert_same(0, $none['percent'], 'no percentage without a limit');
}

function test_designer_ai_usage_spent()
{
	pg_assert_false(pg_design_ai_usage_spent(null), 'nothing known');
	pg_assert_false(pg_design_ai_usage_spent(array('today' => array('limit' => 0, 'used' => 9000))), 'no daily limit');
	pg_assert_true(pg_design_ai_usage_spent(array('today' => array('limit' => 5000, 'used' => 5000))), 'the day used up');
}

function test_designer_ai_context_conversation_block_counts_as_conversation()
{
	$talk = pg_ai_data_block('conversation', str_repeat('t', 4000));
	$page = str_repeat('p', 8000);
	$kinds = pg_design_ai_context_measure(array(
		array('role' => 'system', 'content' => ''),
		array('role' => 'user', 'content' => "The conversation:\n" . $talk . "\n" . $page),
	));

	pg_assert_same(pg_design_ai_context_tokens($talk), $kinds['conversation'], 'the talk\'s conversation is Conversation');
	pg_assert_true(($kinds['pages'] >= 2000) && ($kinds['pages'] < 2010), 'the rest of the brief stays Pages read');
	pg_assert_same(0, pg_design_ai_context_talk_tokens($page), 'a brief without it');
}
