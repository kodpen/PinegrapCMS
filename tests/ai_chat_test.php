<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reading of a chat answer every Pinegrap AI caller goes
 * through (pg_ai_chat_answer() in includes/translate/engine_ai.php): the
 * words of the first choice and whether the model stopped at the length
 * asked for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');

/**
 * A stand-in answer cut at the limit is told by finish_reason "length";
 * any other reason, or none, is a whole answer.
 */
function test_ai_chat_answer_cut()
{
	$cut = pg_ai_chat_answer(array('choices' => array(array('message' => array('content' => '{"pages": [{"name": "Ho'), 'finish_reason' => 'length'))));
	pg_assert_same(true, $cut['cut'], 'length is cut');
	pg_assert_same('{"pages": [{"name": "Ho', $cut['text'], 'the cut words are kept');

	$whole = pg_ai_chat_answer(array('choices' => array(array('message' => array('content' => '{"a":1}'), 'finish_reason' => 'stop'))));
	pg_assert_same(false, $whole['cut'], 'stop is whole');

	$none = pg_ai_chat_answer(array('choices' => array(array('message' => array('content' => 'Hi')))));
	pg_assert_same(false, $none['cut'], 'no reason is whole');
}

/**
 * Content parts are joined and the markers some models leave are taken off.
 */
function test_ai_chat_answer_text()
{
	$parts = pg_ai_chat_answer(array('choices' => array(array('message' => array('content' => array(array('type' => 'text', 'text' => 'One '), 'two'))))));
	pg_assert_same('One two', $parts['text'], 'parts joined');

	$think = pg_ai_chat_answer(array('choices' => array(array('message' => array('content' => '<think>hm</think> Answer')))));
	pg_assert_same('Answer', $think['text'], 'think block off');

	pg_assert_same(array('text' => '', 'cut' => false), pg_ai_chat_answer(null), 'no answer');
}

/**
 * Every way out of pg_ai_chat() carries the fourth key.
 */
function test_ai_chat_returns_cut()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');
	$start = strpos($source, 'function pg_ai_chat(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_same(substr_count($body, 'return array('), substr_count($body, "'cut' =>"), 'cut on every return');
}
