<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a hunt of the flow's Pinegrap AI box found
 * (includes/workspace/flow_ai_box.php): a classifying box's outcomes keep
 * their places, so a blank or repeated name no longer moves later arrows
 * onto the wrong outcome; extract's "found" written as text; a JSON answer
 * with a brace in the words after it; thousands set apart by spaces; a
 * bare name in a code fence with a language; and a filled text too long
 * for the step's result, which left the model an empty text.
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

// The canvas keeps a blank or repeated outcome in its place, each with a
// port (class_N) of its own. The box keeps every place too: dropping one
// moved Complaint from class_3 onto class_2, the blank slot's arrow.
function test_workspace_flow_ai_box_hunt_classes_keep_places()
{
	$config = ws_step_config_normalize('ai', array('mode' => 'classify', 'text' => '{{trigger.body}}', 'classes' => array('Refund', '', 'Complaint')));

	pg_assert_same(array('Refund', '', 'Complaint'), $config['classes'], 'a blank slot keeps its place');
	pg_assert_same('class_3', ws_step_ai_parse($config, '{"class": "Complaint"}')['outcome'], 'Complaint stays on its own arrow');
	pg_assert_same(array('class_1', 'class_2', 'class_3', 'other', 'failed', 'always'), ws_step_ai_arrow_outcomes($config));

	$twice = ws_step_config_normalize('ai', array('mode' => 'classify', 'text' => 'x', 'classes' => array('Refund', 'REFUND', 'Complaint', 'Other', array('x'))));

	pg_assert_same(array('Refund', 'REFUND', 'Complaint', 'Other', ''), $twice['classes'], 'a repeated name, other and a list keep their places');
	pg_assert_same('class_3', ws_step_ai_parse($twice, 'Complaint')['outcome']);
	pg_assert_same('class_1', ws_step_ai_parse($twice, 'refund')['outcome'], 'the first of a repeated name');
	pg_assert_same('other', ws_step_ai_parse($twice, 'other')['outcome'], 'a slot named other never takes other\'s place');
	pg_assert_same('other', ws_step_ai_parse($config, '"."')['outcome'], 'an answer of nothing but marks names no blank slot');
}

// A blank, repeated or "other" name is refused at publishing instead.
function test_workspace_flow_ai_box_hunt_class_problems()
{
	$problems = function ($classes) {
		return ws_step_config_problems('ai', ws_step_config_normalize('ai', array('mode' => 'classify', 'text' => 'x', 'classes' => $classes)), '“AI”');
	};

	pg_assert_same(array(), $problems(array('Refund', 'Complaint', 'iade', 'Işık')));
	pg_assert_same(1, count($problems(array('Refund', '  ', 'Complaint'))), 'a blank name');
	pg_assert_contains('2', $problems(array('Refund', '', 'Complaint'))[0], 'names the place');
	pg_assert_same(1, count($problems(array('Refund', 'refund'))), 'a name given twice');
	pg_assert_same(1, count($problems(array('İade', 'iade'))), 'twice by the Turkish rule');
	pg_assert_same(1, count($problems(array('Refund', 'Other'))), 'other is an outcome of its own');

	// The model is never sent a blank slot.
	$config = ws_step_config_normalize('ai', array('mode' => 'classify', 'text' => 'x', 'classes' => array('Refund', '', 'Complaint')));
	$messages = ws_step_ai_messages($config, '', 'x', 'English');

	pg_assert_contains('["Refund","Complaint"]', $messages[0]['content']);
	pg_assert_contains('Refund, Complaint, else', ws_step_ai_text(array('mode' => 'classify') + $config));
}

// Extract's found written as text: "false" and "no" are no.
function test_workspace_flow_ai_box_hunt_found_text()
{
	$extract = ws_step_config_normalize('ai', array('mode' => 'extract', 'prompt' => 'the total', 'text' => 'x'));

	foreach (array('"false"', '"no"', '0', 'null', 'false', '"0"') as $said) {
		pg_assert_same(0, ws_step_ai_parse($extract, '{"found": ' . $said . ', "value": "12", "number": 12}')['data']['found'], 'found ' . $said);
	}

	foreach (array('"true"', '"yes"', '1', 'true') as $said) {
		pg_assert_same(1, ws_step_ai_parse($extract, '{"found": ' . $said . ', "value": "12", "number": 12}')['data']['found'], 'found ' . $said);
	}
}

// A brace in the words after the JSON object no longer hides it.
function test_workspace_flow_ai_box_hunt_json_brace_after()
{
	$extract = ws_step_config_normalize('ai', array('mode' => 'extract', 'prompt' => 'the total', 'text' => 'x'));
	$read = ws_step_ai_parse($extract, '{"found": true, "value": "PG-1042", "number": null} (as written in {order})');

	pg_assert_true($read['ok']);
	pg_assert_same('PG-1042', $read['data']['answer']);
	pg_assert_same('1042', $read['data']['number']);
	pg_assert_same(array('a' => 1), ws_step_ai_json("```json\n{\"a\": 1}\n```"));
	pg_assert_same(null, ws_step_ai_json('no object } here {'));
}

// Thousands set apart by a space or a no-break space.
function test_workspace_flow_ai_box_hunt_number_spaces()
{
	pg_assert_same('1234.56', ws_step_ai_number_in('1 234,56 TL'));
	pg_assert_same('1234567', ws_step_ai_number_in("1\u{00A0}234\u{00A0}567 €"));
	pg_assert_same('-1234.5', ws_step_ai_number_in('-1 234,5'));
	pg_assert_same('1042', ws_step_ai_number_in('PG-1042'), 'a code is unchanged');
	pg_assert_same('12', ws_step_ai_number_in('12 kg'), 'a figure before a word');
	pg_assert_same('10200300', ws_step_ai_number_in('10 200 300'));
}

// Space-set groups that do not all fit thousands are not one number.
function test_workspace_flow_ai_box_hunt_number_phone()
{
	pg_assert_same('532', ws_step_ai_number_in('532 123 4567'), 'a phone number is not 532123');
	pg_assert_same('532', ws_step_ai_number_in('532 123 45 67'));
	pg_assert_same('12', ws_step_ai_number_in('12 345 6'));
}

// A found flag in the site's language counts as yes.
function test_workspace_flow_ai_box_hunt_true_words()
{
	pg_assert_same(true, ws_step_ai_true('evet'));
	pg_assert_same(true, ws_step_ai_true(' Evet '));
	pg_assert_same(true, ws_step_ai_true('yes'));
	pg_assert_same(true, ws_step_ai_true(true));
	pg_assert_same(false, ws_step_ai_true('false'));
	pg_assert_same(false, ws_step_ai_true('no'));
	pg_assert_same(false, ws_step_ai_true('hayır'));
	pg_assert_same(false, ws_step_ai_true(0));
	pg_assert_same(false, ws_step_ai_true(null));
}

// A bare name in a code fence with a language names its outcome.
function test_workspace_flow_ai_box_hunt_fenced_name()
{
	$config = ws_step_config_normalize('ai', array('mode' => 'classify', 'text' => 'x', 'classes' => array('Refund', 'Complaint')));

	pg_assert_same('class_2', ws_step_ai_parse($config, "```text\nComplaint\n```")['outcome']);
	pg_assert_same('class_1', ws_step_ai_parse($config, "```\nRefund\n```")['outcome']);
	pg_assert_same('class_2', ws_step_ai_parse($config, "```json\n{\"class\": \"Complaint\"}\n```")['outcome']);
}

// A filled text too long for the step's result is cut on a letter until it
// fits: before, the result left it out and the model read an empty text.
function test_workspace_flow_ai_box_hunt_long_text_kept()
{
	$text = str_repeat("Çok uzun bir müşteri iletisi \"alıntı\"\n", 3000);
	$kept = ws_step_ai_kept('Summarize {{trigger.body}}', $text);
	$packed = json_decode(ws_flow_result_pack(lang('No answer yet: {var:1} The box asks again within the hour.'), $kept), true);

	pg_assert_true(is_string($packed['data']['text'] ?? null), 'the text stays in the result');
	pg_assert_true(mb_strlen($packed['data']['text']) > 1000, 'most of it');
	pg_assert_true(mb_check_encoding($packed['data']['text'], 'UTF-8'), 'cut on a letter');
	pg_assert_same(0, strpos($text, $kept['text']), 'its start');
	pg_assert_same(WS_STEP_AI_PROMPT_MAX, mb_strlen(ws_step_ai_kept(str_repeat('ş', 5000), '')['prompt']), 'the prompt cut to its limit');
	pg_assert_same('short', ws_step_ai_kept('p', 'short')['text']);
	pg_assert_contains('ws_step_ai_kept(', pg_test_function_source('ws_step_ai_wait'));
}
