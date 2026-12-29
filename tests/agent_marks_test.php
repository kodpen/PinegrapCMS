<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the agent marks (includes/fn/agent_marks.php) and their files:
 * the mark of every provider's row, of an agent and of a model's reported
 * name; names nobody knows; each mark's file in both cuts, drawn without
 * letters or pictures and in a colour no other mark has; the Design examples
 * pattern that draws them all.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_marks.php');

function agent_marks_test_path($mark, $plain = false)
{
	return 'assets/images/agent-marks/' . $mark . ($plain ? '-plain' : '') . '.svg';
}

function test_agent_marks_every_provider_row()
{
	$marks = pg_agent_marks();
	$seen = array();

	foreach (ws_model_providers() as $id => $provider) {
		pg_assert_true(isset($marks[$provider['mark']]), $id . ' names a mark there is');
		pg_assert_same(agent_marks_test_path($provider['mark']), pg_agent_mark_file('assistant', $id), $id . ' is answered by its row');
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . pg_agent_mark_file('assistant', $id)), $id . ' has its file');

		if ($provider['mark'] === 'other') {
			pg_assert_same(array(), $provider['models'], $id . ' has no mark of its own, so no model name leads to it');
			continue;
		}

		pg_assert_false(isset($seen[$provider['mark']]), $id . ' shares its mark with no other row');
		$seen[$provider['mark']] = true;

		foreach ($provider['models'] as $beginning) {
			pg_assert_same(1, preg_match('/^[a-z0-9-]+-$/', $beginning), $beginning . ' is small letters up to a hyphen');
			pg_assert_same(agent_marks_test_path($provider['mark'], true), pg_agent_mark_file('model', $beginning . '9', 18), $beginning . ' leads to its row\'s mark');
		}

		if (empty($provider['hint_lang']) && $provider['models']) {
			pg_assert_same(agent_marks_test_path($provider['mark']), pg_agent_mark_file('model', $provider['model_hint']), 'the model the form of ' . $id . ' offers');
		}
	}
}

function test_agent_marks_assistant_and_agent()
{
	pg_assert_same(agent_marks_test_path('claude'), pg_agent_mark_file('assistant', 'claude'), 'the site\'s own Claude assistant');
	pg_assert_same(agent_marks_test_path('gemini'), pg_agent_mark_file('assistant', 'GEMINI'), 'capitals');
	pg_assert_same(agent_marks_test_path('other'), pg_agent_mark_file('assistant', 'nobody'), 'a provider not in the list is dashed');
	pg_assert_same(agent_marks_test_path('other'), pg_agent_mark_file('assistant', ''), 'and one with no name');
	pg_assert_same(agent_marks_test_path('agent'), pg_agent_mark_file('agent', ''), 'an agent without a picture has the chip');
	pg_assert_same(agent_marks_test_path('agent'), pg_agent_mark_file('agent', 'gemini'), 'whatever its name');
	pg_assert_same('', pg_agent_mark_file('person', 'gemini'), 'a person has no mark');
}

function test_agent_marks_models()
{
	$cases = array(
		'claude-opus-5' => 'claude', 'Claude Sonnet 5' => 'claude', 'claude' => 'claude', 'us.anthropic.claude-haiku-5-v1:0' => 'claude',
		'GPT-5.4' => 'chatgpt', 'openai/gpt-5.4-mini' => 'chatgpt', 'ChatGPT' => 'chatgpt', 'o3' => 'chatgpt',
		'GEMINI-3.8-FLASH' => 'gemini', 'models/gemini-3.8-flash' => 'gemini',
		'mistral:7b' => 'mistral', 'Codestral-latest' => 'mistral',
		'llama3.1' => 'llama', 'llama3.1:8b' => 'llama', 'meta-llama/Llama-4-Scout' => 'llama', 'meta.llama3-8b' => 'llama',
		'grok-4.7' => 'grok', 'deepseek-flash' => 'deepseek', 'command-r-plus' => 'command', 'cohere.command-r-v1:0' => 'command',
	);

	foreach ($cases as $name => $mark) {
		pg_assert_same(agent_marks_test_path($mark, true), pg_agent_mark_file('model', $name, 18), $name);
	}

	foreach (array('', '   ', '/', '-', 'openai/', 'qwen4-max', 'gptzero', 'o30-large', 'claudette', 'commander', 'my-gpt-5', 'llama', "\xff\xfe") as $name) {
		pg_assert_same(($name === 'llama') ? agent_marks_test_path('llama') : '', pg_agent_mark_file('model', $name), 'the name "' . bin2hex($name) . '"');
	}
}

function test_agent_marks_cut_by_size()
{
	foreach (array(56 => false, 35 => false, 34 => true, 26 => true, 18 => true) as $size => $plain) {
		pg_assert_same(agent_marks_test_path('grok', $plain), pg_agent_mark_file('assistant', 'xai', $size), $size . ' px');
	}
}

function test_agent_marks_files()
{
	$dir = PG_FUNCTIONS_DIR . '/assets/images/agent-marks/';
	$colours = array();
	$expected = array();

	foreach (array_keys(pg_agent_marks()) as $mark) {
		foreach (array('', '-plain') as $cut) {
			$expected[] = $mark . $cut . '.svg';
			$svg = (string) @file_get_contents($dir . $mark . $cut . '.svg');
			$xml = @simplexml_load_string($svg);

			pg_assert_true($xml !== false, $mark . $cut . ' is an SVG that parses');
			pg_assert_same('0 0 64 64', (string) $xml['viewBox'], $mark . $cut . ' stands on the 64 box');
			pg_assert_same(0, preg_match('/<(?:text|tspan|image|script|foreignObject|use)\b|href=|url\(/i', $svg), $mark . $cut . ' holds no letters, no picture and nothing from outside');
			pg_assert_same(($cut === '') && ($mark !== 'other'), strpos($svg, 'opacity=".12"') !== false, $mark . $cut . ': the facet only in the large cut');
			pg_assert_same(1, preg_match('/<polygon fill="[^"]+" stroke="(#[0-9a-f]{6})"/', $svg, $frame), $mark . $cut . ' has its hexagon');
			$colours[$mark][$cut] = $frame[1];
		}

		pg_assert_same($colours[$mark][''], $colours[$mark]['-plain'], $mark . ' has one colour');
	}

	$single = array_column($colours, '');
	pg_assert_same(count($single), count(array_unique($single)), 'no colour twice');

	$there = array_map('basename', (array) glob($dir . '*'));
	sort($there);
	sort($expected);
	pg_assert_same($expected, $there, 'no file without a mark');
}

function test_agent_marks_on_design_examples()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/look_examples.php');
	$html = pg_look_examples_agent_marks_pattern()['html'];

	foreach (array(56, 34, 26, 18) as $size) {
		pg_assert_same(count(pg_agent_marks()), substr_count($html, ' width="' . $size . '" height="' . $size . '"'), 'every mark at ' . $size . ' px');
		pg_assert_same(1, substr_count($html, '<span style="--bs-avatar-size:' . $size . 'px" class="avatar'), 'beside a person at ' . $size . ' px');
	}

	foreach (array_keys(pg_agent_marks()) as $mark) {
		pg_assert_same(1, substr_count($html, '/' . $mark . '.svg"'), $mark . ' once with its facet');
		pg_assert_same(3, substr_count($html, '/' . $mark . '-plain.svg"'), $mark . ' three times plain');
	}
}
