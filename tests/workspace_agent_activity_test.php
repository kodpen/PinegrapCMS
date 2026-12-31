<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the agents' activity on the Agents card
 * (includes/workspace/agent_activity.php) that need no database: the request
 * values an agent is matched by in both shapes, the counts of 7 and 30 days,
 * the buttons a reader is offered, and the place hidden from a reader who
 * may not read the channel.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function test_workspace_agent_activity_keys()
{
	pg_assert_same(array('agent:4', 'app:4'), ws_agent_activity_keys(array('kind' => 'app', 'id' => 4)), 'both shapes of an app agent');
	pg_assert_same(array('model:7'), ws_agent_activity_keys(array('kind' => 'model', 'id' => 7)));
	pg_assert_same(array(), ws_agent_activity_keys(array('kind' => 'claude', 'id' => 1)));
	pg_assert_same(array(), ws_agent_activity_keys(array('kind' => 'app', 'id' => 0)));
	pg_assert_true(in_array(ws_agent_request_value(array('kind' => 'app', 'id' => 4)), ws_agent_activity_keys(array('kind' => 'app', 'id' => 4)), true), 'the value the queue writes is matched');
}

function test_workspace_agent_activity_agent_id()
{
	pg_assert_same(4, ws_agent_activity_agent_id('agent:4'));
	pg_assert_same(4, ws_agent_activity_agent_id('app:4'));
	pg_assert_same(12, ws_agent_activity_agent_id('model:12'));
	pg_assert_same(0, ws_agent_activity_agent_id('claude'));
	pg_assert_same(0, ws_agent_activity_agent_id('mcp'));
	pg_assert_same(0, ws_agent_activity_agent_id('app:0'));
	pg_assert_same(0, ws_agent_activity_agent_id('app:4x'));
}

function test_workspace_agent_activity_counts()
{
	$counts = ws_agent_activity_counts(array(
		array('agent' => 'app:4', 'status' => 'answered', 'week' => 1, 'n' => 3),
		array('agent' => 'agent:4', 'status' => 'answered', 'week' => 1, 'n' => 2),
		array('agent' => 'agent:4', 'status' => 'answered', 'week' => 0, 'n' => 5),
		array('agent' => 'agent:4', 'status' => 'queued', 'week' => 1, 'n' => 1),
		array('agent' => 'agent:4', 'status' => 'running', 'week' => 0, 'n' => 1),
		array('agent' => 'model:9', 'status' => 'failed', 'week' => '1', 'n' => '2'),
		array('agent' => 'claude', 'status' => 'answered', 'week' => 1, 'n' => 8),
	));

	pg_assert_same(array(4, 9), array_keys($counts), 'Claude is not a registry agent');
	pg_assert_same(array('waiting' => 1, 'answered' => 5, 'failed' => 0, 'cancelled' => 0), $counts[4]['d7'], 'both shapes summed');
	pg_assert_same(array('waiting' => 2, 'answered' => 10, 'failed' => 0, 'cancelled' => 0), $counts[4]['d30'], 'the week is within the month');
	pg_assert_same(2, $counts[9]['d7']['failed']);
	pg_assert_same(array(), ws_agent_activity_counts(array()));
}

function test_workspace_agent_activity_bucket()
{
	pg_assert_same('waiting', ws_agent_activity_bucket('queued'));
	pg_assert_same('waiting', ws_agent_activity_bucket('sent'));
	pg_assert_same('waiting', ws_agent_activity_bucket('running'));
	pg_assert_same('answered', ws_agent_activity_bucket('answered'));
	pg_assert_same('failed', ws_agent_activity_bucket('failed'));
	pg_assert_same('cancelled', ws_agent_activity_bucket('cancelled'));
}

function test_workspace_agent_activity_counts_text()
{
	pg_assert_same('no requests', ws_agent_activity_counts_text(array('waiting' => 0, 'answered' => 0, 'failed' => 0, 'cancelled' => 0)));
	pg_assert_same('1 waiting, 3 answered', ws_agent_activity_counts_text(array('waiting' => 1, 'answered' => 3, 'failed' => 0, 'cancelled' => 0)));
	pg_assert_same('2 failed, 1 cancelled', ws_agent_activity_counts_text(array('failed' => 2, 'cancelled' => 1)));
}

function test_workspace_agent_activity_actions()
{
	$asker = array('id' => 5, 'role' => 3);
	$admin = array('id' => 1, 'role' => 0);
	$other = array('id' => 6, 'role' => 1);
	$push = array('kind' => 'app', 'status' => 'active', 'door_kind' => 'push');
	$poll = array('kind' => 'app', 'status' => 'active', 'door_kind' => 'poll');
	$model = array('kind' => 'model', 'status' => 'active', 'door_kind' => '');
	$queued = array('status' => 'queued', 'requested_by' => 5, 'message_id' => 10, 'channel_id' => 2);
	$failed = array('status' => 'failed', 'requested_by' => 5, 'message_id' => 10, 'channel_id' => 2);

	pg_assert_same(array('cancel' => true, 'retry' => false, 'knock' => true), ws_agent_activity_actions($asker, $queued, $push));
	pg_assert_same(array('cancel' => true, 'retry' => false, 'knock' => true), ws_agent_activity_actions($admin, $queued, $push));
	pg_assert_same(array('cancel' => false, 'retry' => false, 'knock' => false), ws_agent_activity_actions($other, $queued, $push), 'a Designer who did not ask has none');
	pg_assert_same(array('cancel' => true, 'retry' => false, 'knock' => false), ws_agent_activity_actions($asker, $queued, $poll), 'a poll door is not knocked');
	pg_assert_same(array('cancel' => true, 'retry' => false, 'knock' => false), ws_agent_activity_actions($asker, $queued, $model));
	pg_assert_same(array('cancel' => true, 'retry' => false, 'knock' => false), ws_agent_activity_actions($asker, array('status' => 'running') + $queued, $push), 'a claimed one is cancelled, not knocked');
	pg_assert_same(array('cancel' => false, 'retry' => true, 'knock' => false), ws_agent_activity_actions($asker, $failed, $model));
	pg_assert_same(false, ws_agent_activity_actions($asker, array('message_id' => 0) + $failed, $push)['retry'], 'a wake has no message to ask again');
	pg_assert_same(false, ws_agent_activity_actions($asker, $failed, array('status' => 'paused') + $push)['retry'], 'a paused agent is not asked');
	pg_assert_same(false, ws_agent_activity_actions($asker, $queued, array('status' => 'paused') + $push)['knock']);
	pg_assert_same(array('cancel' => false, 'retry' => false, 'knock' => false), ws_agent_activity_actions($admin, array('status' => 'answered') + $queued, $push));
	pg_assert_same(array('cancel' => false, 'retry' => false, 'knock' => false), ws_agent_activity_actions(null, $queued, $push));
	pg_assert_same(array('cancel' => false, 'retry' => false, 'knock' => false), ws_agent_activity_actions($asker, $failed, $model, true, false), 'no Ask again for a reader who may no longer write in the channel');
	pg_assert_same(array('cancel' => true, 'retry' => false, 'knock' => true), ws_agent_activity_actions($asker, $queued, $push, true, false), 'Cancel and Knock now do not ask in the channel');
}

function test_workspace_agent_activity_place()
{
	$row = array('channel_id' => 3, 'message_id' => 40);

	pg_assert_same(array('name' => '#general', 'url' => 'workspace.php?channel=3&message=40'), ws_agent_activity_place($row, 'general', true));
	pg_assert_same(array('name' => '', 'url' => ''), ws_agent_activity_place($row, 'secret', false), 'no name and no link for a channel the reader may not read');
	pg_assert_same(array('name' => '', 'url' => ''), ws_agent_activity_place($row, null, true), 'a channel that is gone');
	pg_assert_same(array('name' => '#ops', 'url' => 'workspace.php?channel=3'), ws_agent_activity_place(array('message_id' => 0) + $row, 'ops', true), 'a wake has its channel only');
	pg_assert_same(array('name' => '', 'url' => ''), ws_agent_activity_place(array('channel_id' => 0, 'message_id' => 0), 'x', true));
}

function test_workspace_ai_usage_tokens()
{
	$t = function ($in, $out, $read = 0, $written = 0) {
		return array('in' => $in, 'out' => $out, 'cache_read' => $read, 'cache_written' => $written, 'advisor' => 0);
	};

	pg_assert_same($t(120, 30), ws_ai_usage_tokens(array('usage' => array('prompt_tokens' => 120, 'completion_tokens' => 30, 'total_tokens' => 150))), 'the OpenAI shape');
	pg_assert_same($t(7, 2), ws_ai_usage_tokens(array('usage' => array('input_tokens' => '7', 'output_tokens' => '2'))), 'input and output names');
	pg_assert_same($t(0, 0), ws_ai_usage_tokens(array('choices' => array())), 'no usage counts nothing');
	pg_assert_same($t(0, 0), ws_ai_usage_tokens(null));
	pg_assert_same($t(0, 5), ws_ai_usage_tokens(array('usage' => array('prompt_tokens' => -3, 'completion_tokens' => 5))), 'never below 0');
	pg_assert_same($t(0, 0), ws_ai_usage_tokens(array('usage' => 'many')));
}

function test_workspace_ai_usage_tokens_cached()
{
	// OpenAI chat completions: prompt_tokens already holds the cached part.
	pg_assert_same(array('in' => 2006, 'out' => 300, 'cache_read' => 1920, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'prompt_tokens' => 2006, 'completion_tokens' => 300, 'prompt_tokens_details' => array('cached_tokens' => 1920, 'audio_tokens' => 0),
	))), 'OpenAI: cached_tokens is read, prompt_tokens kept');

	// Responses: input_tokens holds input_tokens_details.cached_tokens.
	pg_assert_same(array('in' => 5000, 'out' => 40, 'cache_read' => 4096, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'input_tokens' => 5000, 'output_tokens' => 40, 'input_tokens_details' => array('cached_tokens' => 4096),
	))), 'Responses: cached_tokens from input_tokens_details');

	// Anthropic: input_tokens is only what came after the last cache mark.
	pg_assert_same(array('in' => 50 + 3000 + 200, 'out' => 90, 'cache_read' => 3000, 'cache_written' => 200, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'input_tokens' => 50, 'output_tokens' => 90, 'cache_read_input_tokens' => 3000, 'cache_creation_input_tokens' => 200,
		'cache_creation' => array('ephemeral_5m_input_tokens' => 200, 'ephemeral_1h_input_tokens' => 0),
	))), 'Anthropic: the cached parts are added to in');
	pg_assert_same(array('in' => 1250, 'out' => 10, 'cache_read' => 0, 'cache_written' => 1200, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'input_tokens' => 50, 'output_tokens' => 10, 'cache_read_input_tokens' => null, 'cache_creation_input_tokens' => 1200,
	))), 'Anthropic: a first request writes the cache');
	pg_assert_same(array('in' => 50, 'out' => 10, 'cache_read' => 0, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'input_tokens' => 50, 'output_tokens' => 10, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0,
	))), 'Anthropic: nothing cached');

	// Gemini's own shape: promptTokenCount holds cachedContentTokenCount.
	pg_assert_same(array('in' => 900, 'out' => 70, 'cache_read' => 512, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usageMetadata' => array(
		'promptTokenCount' => 900, 'candidatesTokenCount' => 60, 'thoughtsTokenCount' => 10, 'cachedContentTokenCount' => 512, 'totalTokenCount' => 970,
	))), 'Gemini: usageMetadata');

	// A cached figure larger than the input is held to it.
	pg_assert_same(array('in' => 10, 'out' => 1, 'cache_read' => 10, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'prompt_tokens' => 10, 'completion_tokens' => 1, 'prompt_tokens_details' => array('cached_tokens' => 99),
	))), 'never more cached than sent');
}

function test_workspace_ai_usage_tokens_openai_shape_with_anthropic_keys()
{
	// An OpenAI-compatible gateway in front of Claude (a custom address,
	// OpenRouter) answers prompt_tokens, which already holds the cached
	// part, and Anthropic's cache keys beside it: nothing is added twice.
	pg_assert_same(array('in' => 3250, 'out' => 90, 'cache_read' => 3000, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'prompt_tokens' => 3250, 'completion_tokens' => 90, 'total_tokens' => 3340,
		'cache_read_input_tokens' => 3000, 'cache_creation_input_tokens' => 200,
		'prompt_tokens_details' => array('cached_tokens' => 3000),
	))), 'prompt_tokens is the whole input');
	pg_assert_same(array('in' => 1000, 'out' => 5, 'cache_read' => 800, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'prompt_tokens' => 1000, 'completion_tokens' => 5, 'cache_read_input_tokens' => 800, 'cache_creation_input_tokens' => 0,
	))), 'the cache key read when no details came');
}

function test_workspace_ai_usage_tokens_thinking_left_out_of_the_answer()
{
	// Gemini's OpenAI address leaves the thinking out of completion_tokens;
	// only total_tokens holds it, and it is paid for as output.
	pg_assert_same(array('in' => 900, 'out' => 1460, 'cache_read' => 0, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'prompt_tokens' => 900, 'completion_tokens' => 60, 'total_tokens' => 2360,
	))), 'the rest of the total is thinking');
	pg_assert_same(array('in' => 900, 'out' => 1400, 'cache_read' => 512, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'prompt_tokens' => 900, 'total_tokens' => 2300, 'prompt_tokens_details' => array('cached_tokens' => 512),
	))), 'also when nothing else was answered');
	pg_assert_same(array('in' => 900, 'out' => 60, 'cache_read' => 0, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'prompt_tokens' => 900, 'completion_tokens' => 60, 'total_tokens' => 500,
	))), 'a total below its parts is left aside');
	pg_assert_same(array('in' => 900, 'out' => 0, 'cache_read' => 0, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'prompt_tokens' => 900, 'total_tokens' => 900,
	))), 'nothing answered');
	pg_assert_same(array('in' => 0, 'out' => 0, 'cache_read' => 0, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'total_tokens' => 900,
	))), 'a total alone does not say what it was');
	pg_assert_same(array('in' => 3250, 'out' => 90, 'cache_read' => 3000, 'cache_written' => 200, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'input_tokens' => 50, 'output_tokens' => 90, 'cache_read_input_tokens' => 3000, 'cache_creation_input_tokens' => 200, 'total_tokens' => 9000,
	))), 'Anthropic counts its thinking in output_tokens');
}

function test_workspace_ai_usage_tokens_deepseek_and_gemini_held()
{
	// DeepSeek: prompt_tokens = prompt_cache_hit_tokens + prompt_cache_miss_tokens.
	pg_assert_same(array('in' => 1200, 'out' => 30, 'cache_read' => 1024, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array(
		'prompt_tokens' => 1200, 'completion_tokens' => 30, 'prompt_cache_hit_tokens' => 1024, 'prompt_cache_miss_tokens' => 176,
	))), 'DeepSeek: the cache hit is read');

	// Gemini's own shape: a cached figure above the input is held to it.
	pg_assert_same(array('in' => 100, 'out' => 1, 'cache_read' => 100, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usageMetadata' => array(
		'promptTokenCount' => 100, 'candidatesTokenCount' => 1, 'cachedContentTokenCount' => 4096,
	))), 'Gemini: never more cached than sent');
}

// The advisor's tokens of a call come beside the usual figures, in none of
// them: read by themselves, held to the same range, added to nothing.
function test_workspace_ai_usage_tokens_advisor()
{
	$read = function ($usage) {
		return ws_ai_usage_tokens(array('usage' => $usage + array('prompt_tokens' => 900, 'completion_tokens' => 60, 'total_tokens' => 960)));
	};
	$with = function ($advisor) {
		return array('in' => 900, 'out' => 60, 'cache_read' => 0, 'cache_written' => 0, 'advisor' => $advisor);
	};

	pg_assert_same($with(41000), $read(array('advisor_tokens' => 41000)), 'the field is read and the other figures stay');
	pg_assert_same($with(0), $read(array('advisor_tokens' => 0)), 'the advisor was not asked');
	pg_assert_same($with(0), $read(array()), 'an answer without the field');
	pg_assert_same($with(0), $read(array('advisor_tokens' => -5)), 'never below 0');
	pg_assert_same($with(0), $read(array('advisor_tokens' => 'many')), 'words count nothing');
	pg_assert_same($with(0), $read(array('advisor_tokens' => array(7))), 'a list counts nothing');
	pg_assert_same($with(0), $read(array('advisor_tokens' => null)));
	pg_assert_same($with(12), $read(array('advisor_tokens' => '12')), 'a numeric string is read');
	pg_assert_same($with(12), $read(array('advisor_tokens' => 12.9)), 'a fraction is cut');
	pg_assert_same($with(WS_AI_TOKENS_MAX), $read(array('advisor_tokens' => 1e20)), 'held to the range of the others');

	pg_assert_same(array('in' => 80, 'out' => 9, 'cache_read' => 30, 'cache_written' => 0, 'advisor' => 5), ws_ai_usage_tokens(array('usage' => array(
		'input_tokens' => 50, 'output_tokens' => 9, 'cache_read_input_tokens' => 30, 'advisor_tokens' => 5,
	))), 'in the shape with the cache keys too');
	pg_assert_same(0, ws_ai_usage_tokens(array('usageMetadata' => array('promptTokenCount' => 10, 'candidatesTokenCount' => 1)))['advisor'], 'a provider without the field');
}

function test_workspace_ai_tokens_periods()
{
	$periods = ws_ai_tokens_periods(array(
		array('week' => 1, 'tokens_in' => '100', 'tokens_out' => '20', 'tokens_cached' => '60'),
		array('week' => '0', 'tokens_in' => 50, 'tokens_out' => 5),
		array('week' => 1, 'tokens_in' => null, 'tokens_out' => null),
		array('week' => 0, 'tokens_in' => 10, 'tokens_out' => 0, 'tokens_cached' => 99),
	));

	pg_assert_same(array('in' => 100, 'out' => 20, 'cached' => 60), $periods['d7']);
	pg_assert_same(array('in' => 160, 'out' => 25, 'cached' => 70), $periods['d30'], 'the week is within the month; never more cached than sent');
	pg_assert_same(array('d7' => array('in' => 0, 'out' => 0, 'cached' => 0), 'd30' => array('in' => 0, 'out' => 0, 'cached' => 0)), ws_ai_tokens_periods(array()));
}

// The agents' token line names what was read from the cache, once any was.
function test_workspace_ai_tokens_text_cached()
{
	pg_assert_same(lang(array('string' => '{var:1} in, {var:2} out', 'vars' => array('150', '25'))), ws_ai_tokens_text(array('in' => 150, 'out' => 25, 'cached' => 0)), 'nothing cached: as before');
	pg_assert_same(lang(array('string' => '{var:1} in ({var:2} from the cache), {var:3} out', 'vars' => array('160', '70', '25'))), ws_ai_tokens_text(array('in' => 160, 'out' => 25, 'cached' => 70)), 'the cached part of the input');
}

function test_workspace_agent_activity_tokens()
{
	$tokens = ws_agent_activity_tokens(array(
		array('agent' => 'model:9', 'status' => 'answered', 'week' => 1, 'tokens_in' => 10, 'tokens_out' => 4),
		array('agent' => 'model:9', 'status' => 'failed', 'week' => 0, 'tokens_in' => 6, 'tokens_out' => 0),
		array('agent' => 'app:4', 'status' => 'answered', 'week' => 1, 'tokens_in' => 0, 'tokens_out' => 0),
		array('agent' => 'ai', 'status' => 'answered', 'week' => 1, 'tokens_in' => 99, 'tokens_out' => 99),
	));

	pg_assert_same(array(9, 4), array_keys($tokens), 'Pinegrap AI is not a registry agent');
	pg_assert_same(array('in' => 10, 'out' => 4, 'cached' => 0), $tokens[9]['d7']);
	pg_assert_same(array('in' => 16, 'out' => 4, 'cached' => 0), $tokens[9]['d30'], 'every status counts');
}

function test_workspace_ai_tokens_text()
{
	$text = ws_ai_tokens_line(array('d7' => array('in' => 5, 'out' => 2), 'd30' => array('in' => 8, 'out' => 3)));

	pg_assert_true(strpos($text, '5') !== false && strpos($text, '8') !== false, 'both periods in the line');
}

function test_workspace_agent_token_limit_check()
{
	pg_assert_same(array('ok' => true, 'value' => 0, 'error' => ''), ws_agent_token_limit_check(''), 'empty is none');
	pg_assert_same(0, ws_agent_token_limit_check('0')['value']);
	pg_assert_same(250000, ws_agent_token_limit_check(' 250.000 ')['value'], 'thousands separators are read');
	pg_assert_same(4294967295, ws_agent_token_limit_check('4294967295')['value']);
	pg_assert_true(!ws_agent_token_limit_check('4294967296')['ok'], 'above the column');
	pg_assert_true(!ws_agent_token_limit_check('-5')['ok'], 'no negative');
	pg_assert_true(!ws_agent_token_limit_check('1e6')['ok'], 'no exponent');
	pg_assert_true(!ws_agent_token_limit_check('lots')['ok']);
}

function test_workspace_agent_token_limit_separators_group_thousands()
{
	pg_assert_same(1000, ws_agent_token_limit_check('1000')['value'], 'no separator');
	pg_assert_same(10000000, ws_agent_token_limit_check('10.000.000')['value'], 'points between thousands');
	pg_assert_same(50000, ws_agent_token_limit_check('50.000')['value'], 'one point between thousands');
	pg_assert_same(1000000, ws_agent_token_limit_check('1 000 000')['value'], 'spaces between thousands');
	pg_assert_same(250000, ws_agent_token_limit_check("250\u{00A0}000")['value'], 'a no-break space');
	pg_assert_same(250000, ws_agent_token_limit_check("250\u{202F}000")['value'], 'a narrow no-break space');
	pg_assert_same(4294967295, ws_agent_token_limit_check('4,294,967,295')['value'], 'the column\'s most with commas');

	foreach (array('1000.5', '50,00', '50.0000', '-5000', '5e4', '1 0 0', '1,,000', '4.294.967.296', '99999999999') as $typed) {
		$check = ws_agent_token_limit_check($typed);
		pg_assert_false($check['ok'], 'refused: ' . $typed);
		pg_assert_same(0, $check['value'], 'no value: ' . $typed);
	}
}

function test_workspace_agent_token_limit_field_takes_separators()
{
	// A number field posts "50,00" or "1 000 000" as empty in a form that
	// skips browser validation, and empty is saved as no limit.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');

	pg_assert_contains("\$input('token_limit', (string) \$limit, ' inputmode=\"numeric\"", $source, 'a text field with a number keyboard');
}

function test_whole_number_digits_reader()
{
	pg_assert_same('', pg_whole_number_digits('  '), 'blank is empty');
	pg_assert_same('12000', pg_whole_number_digits(' 12000 '), 'plain digits');
	pg_assert_same('1000000', pg_whole_number_digits('1.000.000'), 'grouped');
	pg_assert_same(null, pg_whole_number_digits('1000.5'), 'a fraction');
	pg_assert_same(null, pg_whole_number_digits('50,00'), 'a decimal comma');
	pg_assert_same(null, pg_whole_number_digits(array('5')), 'not a string');
	pg_assert_same('5', pg_whole_number_digits(5), 'an integer');
}

function test_workspace_agent_token_limit_reached()
{
	pg_assert_true(!ws_agent_token_limit_reached(1000000, 0), '0 is no limit');
	pg_assert_true(!ws_agent_token_limit_reached(999, 1000));
	pg_assert_true(ws_agent_token_limit_reached(1000, 1000), 'reaching is enough');
	pg_assert_true(ws_agent_token_limit_reached(1500, 1000));
}

function test_workspace_agent_month_start()
{
	$now = mktime(15, 30, 0, 11, 10, 2026);

	pg_assert_same(mktime(0, 0, 0, 11, 1, 2026), ws_agent_month_start($now));
	pg_assert_same(mktime(0, 0, 0, 1, 1, 2027), ws_agent_month_start(mktime(0, 0, 0, 1, 1, 2027)), 'the first second is in its own month');
	pg_assert_same(mktime(0, 0, 0, 12, 1, 2026), ws_agent_month_start(mktime(23, 59, 59, 12, 31, 2026)));
}

function test_workspace_agent_token_limit_sentence()
{
	$sentence = ws_agent_token_limit_sentence('Helper', 5000);

	pg_assert_true(strpos($sentence, 'Helper') !== false, 'names the assistant');
	pg_assert_true(preg_match('/5[.,]?000/', $sentence) === 1, 'names the limit');
}

function test_workspace_agent_activity_where()
{
	pg_assert_same("((agent IN ('agent:4', 'model:7')) OR (agent IN ('app:4') AND message_id > 0))",
		ws_agent_activity_where(array(array('kind' => 'app', 'id' => 4), array('kind' => 'model', 'id' => 7))),
		'an older app:<id> row counts only on a message: a proposal carries app:<api app id> with none');
	pg_assert_same("((agent IN ('model:7')))", ws_agent_activity_where(array(array('kind' => 'model', 'id' => 7))));
	pg_assert_same('', ws_agent_activity_where(array(array('kind' => 'claude', 'id' => 1))), 'no registry agent, no condition');
	pg_assert_same('', ws_agent_activity_where(array()));
}

function test_workspace_agent_activity_asked_again()
{
	$failed = array('id' => 20, 'status' => 'failed', 'message_id' => 10);
	$rows = array(
		array('id' => 31, 'status' => 'queued', 'message_id' => 10),
		$failed,
	);

	pg_assert_true(ws_agent_activity_asked_again($failed, $rows), 'a newer waiting request on the same message: asked again already');
	pg_assert_true(ws_agent_activity_asked_again($failed, array(array('id' => 31, 'status' => 'running', 'message_id' => 10))), 'a claimed one too');
	pg_assert_true(!ws_agent_activity_asked_again($failed, array(array('id' => 31, 'status' => 'failed', 'message_id' => 10))), 'a newer failed one is not waiting');
	pg_assert_true(!ws_agent_activity_asked_again($failed, array(array('id' => 31, 'status' => 'queued', 'message_id' => 11))), 'another message');
	pg_assert_true(!ws_agent_activity_asked_again($failed, array($failed)), 'itself');
	pg_assert_true(!ws_agent_activity_asked_again(array('message_id' => 0) + $failed, array(array('id' => 31, 'status' => 'queued', 'message_id' => 0))), 'wakes have no message');
}

function test_workspace_agent_activity_cancel_settles_flow_box()
{
	// The card's Cancel closes the request through the shared cancel, which
	// lets a flow's agent box waiting on it go on at once
	// (ws_step_agent_request_closed()), as every other cancel does.
	$fn = new ReflectionFunction('ws_agent_activity_cancel');
	$source = implode('', array_slice(file($fn->getFileName()), $fn->getStartLine() - 1, $fn->getEndLine() - $fn->getStartLine() + 1));

	pg_assert_true(strpos($source, 'ws_agent_request_cancel(') !== false, 'Cancel goes through ws_agent_request_cancel()');
	pg_assert_true(strpos($source, 'UPDATE ws_ai_requests') === false, 'no update of its own that skips the flow box');
}
