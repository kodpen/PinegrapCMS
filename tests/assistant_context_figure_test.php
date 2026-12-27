<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Context figure of a talk (includes/workspace/
 * assistant_talk_context.php, ws_talk_context()): what the next step sends
 * against the assistant's window, the tools a step is sent and never every
 * tool the site could offer, the talk's limit measured against the
 * conversation alone, the ring that names what filled it, and the words
 * handed to the column's scripts, of which no key has two texts.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai_context.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * ws_talk_context() of a talk with these turns, in a process of its own
 * where the database, the tools and the system text are the test's: a
 * request that names a product is sent every tool, any other the few.
 *
 * @param string  $assistant
 * @param array[] $turns ws_talk_turns()
 * @param array   $talk  more of the talk's row
 * @param string  $call  the arguments after the talk and its person
 * @return array the figure, asked (the rows and states the tools were asked with)
 */
function assistant_context_figure_run($assistant, $turns, $talk = array(), $call = '')
{
	$code = '$folder = sys_get_temp_dir() . "/pgctxfig" . getmypid();
		mkdir($folder . "/includes/workspace", 0777, true);
		define("PG_FUNCTIONS_DIR", $folder);
		// No file of the tools is read: the tools are given here.
		file_put_contents($folder . "/includes/workspace/ai_tool_files.php", "<?php\n");
		file_put_contents($folder . "/includes/workspace/ai_request_asks.php", "<?php\nfunction ws_ai_groups_kept(\$request, \$earlier) { return \$earlier; }\n");
		// No talk here goes on from an earlier one.
		file_put_contents($folder . "/includes/workspace/assistant_talk_continue.php", "<?php\nfunction ws_talk_whole(\$viewer, \$channel, \$request = null) { return \$channel; }\n");
		file_put_contents($folder . "/includes/workspace/ai_change_kinds.php", "<?php\nfunction ws_ai_change_kinds_start() { return array(); }\n");
		copy($pg_dir . "/includes/workspace/assistant_talk_context.php", $folder . "/includes/workspace/assistant_talk_context.php");
		register_shutdown_function(function () use ($folder) {
			array_map("unlink", glob($folder . "/includes/workspace/*.php"));
			rmdir($folder . "/includes/workspace"); rmdir($folder . "/includes"); rmdir($folder);
		});
		$turns = ' . var_export($turns, true) . ';
		$asked = array();
		function tool_rows($n) { return array_fill(0, $n, array("type" => "function", "function" => array("name" => "t", "description" => str_repeat("d", 1600)))); }
		function ws_ai_tools($row) { global $asked; $asked[] = array($row); return tool_rows(71); }
		function ws_assistant_window_of($row) { return "talk"; }
		function ws_assistant_window_tools($tools, $kind) { return $tools; }
		function ws_ai_tools_offered($row, $state, $tools) { global $asked; $asked[count($asked) - 1][] = $state; return array_slice($tools, 0, (strpos((string) $state["request"], "product") !== false) ? 71 : 6); }
		function ws_ai_viewer($id) { return array("id" => $id, "member" => 1); }
		function ws_talk_person_words($text, $tag = "") { return $text; }
		function ws_talk_rows_words($rows, $key) { return array_column($rows, $key); }
		function ws_talk_screen_groups($tag) { return ($tag === "") ? array() : array($tag); }
		function ws_ai_readable_types($asker) { return array(); }
		function ws_record_ai_kinds($row, $asker) { return array(); }
		function ws_ai_system_prompt($row, $asker, $readable) { return str_repeat("s", 7000); }
		function ws_model_agent_row($id) { return ($id === 5) ? array("id" => 5) : null; }
		function ws_model_run_as($agent, $work) { return $work(); }
		function ws_talk_model_id($assistant) { return (strpos($assistant, "model:") === 0) ? (int) substr($assistant, 6) : 0; }
		function pg_config_text($name) { return ""; }
		function db_item($sql) { return (strpos($sql, "SUM(") !== false) ? array("sent" => 0, "cached" => 0) : array("id" => 9, "channel_id" => 4, "message_id" => 1, "page_id" => 3, "ai_state" => null); }
		function ws_ai_tokens_cached_ready() { return true; }
		$source = (string) file_get_contents($pg_dir . "/includes/workspace/assistant_talk_told.php");
		// The turns are the test\'s: the reader of the database is set aside.
		eval("?>" . str_replace("function ws_talk_told_turns(", "function ws_talk_told_turns_read(", $source));
		function ws_talk_told_turns($asker, $channel, $before = 0) { global $turns; return $turns; }
		$view = ws_talk_context(' . var_export($talk + array('id' => 4, 'assistant' => $assistant, 'created_by' => 2), true) . ', array("id" => 2)' . $call . ');
		echo json_encode(array($view, $asked));';
	$out = pg_test_php_run($code);

	pg_assert_true(is_array($out) && !isset($out['error']), 'the figure is counted: ' . substr((string) ($out['error'] ?? 'PHP cannot be started again'), 0, 600));

	return $out;
}

function assistant_context_figure_turn($id, $words, $answer = 'Hello! How can I help?')
{
	return array('id' => $id, 'last' => $id + 1, 'at' => 1767000000 + $id, 'place' => '', 'words' => $words, 'answer' => $answer, 'cards' => array());
}

function test_assistant_context_figure_first_line_reads_a_few_percent()
{
	foreach (array('ai', 'model:5') as $assistant) {
		list($view, $asked) = assistant_context_figure_run($assistant, array(assistant_context_figure_turn(1, 'hello')));

		pg_assert_true(($view['percent'] > 0) && ($view['percent'] < 10), $assistant . ': a few percent, not ' . $view['percent']);
		pg_assert_same('success', $view['tone'], $assistant . ': not amber');
		pg_assert_same(131072, $view['window'], $assistant . ': against what it can read');
		pg_assert_same(1750, $view['kinds']['rules'], $assistant . ': the standing instructions are sent too');
		pg_assert_same($view['tokens'], array_sum($view['kinds']), $assistant . ': the kinds are the whole');
		pg_assert_same('hello', $asked[0][1]['request'], $assistant . ': the tools of the request\'s own words');
		pg_assert_same(0, (int) $asked[0][0]['page_id'], $assistant . ': the talk\'s tools, not the Studio\'s');
		pg_assert_same(1, count($asked), $assistant . ': the tool list is drawn once');
	}

	// Claude's tools and standing text are its own.
	list($view, $asked) = assistant_context_figure_run('claude', array(assistant_context_figure_turn(1, 'hello')));
	pg_assert_same(array(1, 200000, 0, 0), array($view['percent'], $view['window'], $view['kinds']['tools'], $view['kinds']['rules']), 'Claude: the conversation alone');
	pg_assert_same(array(), $asked, 'Claude: no tool list is drawn');

	// A model assistant that is gone is sent nothing.
	list($view) = assistant_context_figure_run('model:6', array(assistant_context_figure_turn(1, 'hello')));
	pg_assert_same(0, $view['kinds']['tools'], 'no tool of an assistant that is gone');
}

function test_assistant_context_figure_follows_the_tools_sent()
{
	list($few) = assistant_context_figure_run('ai', array(assistant_context_figure_turn(1, 'hello')));
	list($all, $asked) = assistant_context_figure_run('ai', array(assistant_context_figure_turn(1, 'hello'), assistant_context_figure_turn(3, 'change the product')));

	pg_assert_same(array('hello'), $asked[0][1]['groups_kept'], 'the earlier lines are asked for the groups a line goes on with');
	list(, $on_report) = assistant_context_figure_run('ai', array(array('asked_on' => 'panel:visitors.php') + assistant_context_figure_turn(1, 'hello')));
	pg_assert_same(array('panel:visitors.php'), $on_report[0][1]['groups_kept'], 'the screen it was asked on is asked too');
	pg_assert_true($all['kinds']['tools'] > 10 * $few['kinds']['tools'], 'a request that is sent more tools reads more');
	pg_assert_true($all['percent'] > $few['percent'], 'and so does the whole');

	// Nothing told yet: 0 %, and no tool list drawn for it.
	list($none, $asked) = assistant_context_figure_run('ai', array());
	pg_assert_same(array(0, true), array($none['percent'], $none['fresh']));
	pg_assert_same(array(), $asked);

	// The Studio counts its own tools: the talk's are not drawn for it.
	list($studio, $asked) = assistant_context_figure_run('ai', array(assistant_context_figure_turn(1, 'hello')), array(), ', 0, false');
	pg_assert_same(array(), $asked);
	pg_assert_same($few['kinds']['conversation'], $studio['kinds']['conversation']);
}

function test_assistant_context_figure_limit_measures_the_conversation()
{
	$turns = array();

	for ($i = 1; $i < 20; $i += 2) {
		$turns[] = assistant_context_figure_turn($i, 'question ' . $i, str_repeat('answer ', 400));
	}

	list($before) = assistant_context_figure_run('ai', $turns);
	list($compressed) = assistant_context_figure_run('ai', $turns, array('assistant_compact_after' => ws_talk_compress_mark($turns)));
	list($small) = assistant_context_figure_run('ai', $turns, array('assistant_compact_tokens' => 3000));

	pg_assert_same(32768, $before['limit'], 'the limit is the conversation\'s');
	pg_assert_same((int) floor($before['kinds']['conversation'] * 100 / 32768), $before['told'], 'measured against the conversation alone');
	pg_assert_false($before['shortened']);
	pg_assert_true($compressed['told'] < $before['told'] / 2, 'Compress lowers it');
	pg_assert_true($compressed['kinds']['conversation'] < $before['kinds']['conversation'] / 2);
	pg_assert_true($compressed['shortened']);

	// "/autocompact 3000": the conversation keeps under it, whatever the tools weigh.
	pg_assert_same(3000, $small['limit']);
	pg_assert_true(($small['kinds']['conversation'] <= 3000) && ($small['kinds']['conversation'] > 1500), 'shortened to the size set, no further');
	pg_assert_true($small['told'] <= 100);
}

function test_assistant_context_figure_view()
{
	$view = ws_talk_context_view(array('conversation' => 500, 'tools' => 300), 1000, 0, 2000);

	pg_assert_same(array(80, 'warning', 1000, 2000, 25), array($view['percent'], $view['tone'], $view['window'], $view['limit'], $view['told']));
	pg_assert_same(1, ws_talk_context_view(array('conversation' => 3), 100000, 0, 2000)['percent'], 'something told is never 0 %');
	pg_assert_same(0, ws_talk_context_view(array(), 100000, 0, 2000)['percent']);
}

function test_assistant_context_figure_no_key_has_two_texts()
{
	$talk = pg_assistant_panel_words();
	$context = pg_assistant_panel_context_words();

	foreach (array_intersect_key($context, $talk) as $key => $text) {
		pg_assert_same($talk[$key], $text, 'the key "' . $key . '" has one text');
	}

	$merged = $talk + $context;
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_context.js');
	$filled = array('tokens', 'cache_figure', 'ring_shows');

	preg_match_all('/words(?:\.([a-z_]+)|\["([a-z_]+)"\])/', $script, $used, PREG_SET_ORDER);
	pg_assert_true(count($used) > 10, 'the script\'s words are found');

	foreach ($used as $one) {
		$key = ($one[1] !== '') ? $one[1] : $one[2];
		pg_assert_true(isset($merged[$key]), 'the word "' . $key . '" is handed over');
		pg_assert_false(strpos((string) $merged[$key], '{var:') !== false, $key);
		pg_assert_true(in_array($key, $filled, true) || (strpos((string) $merged[$key], '{') === false), 'nothing left to fill in "' . $key . '"');
	}

	pg_assert_same(lang('More actions'), $merged['more_actions']);
}

function assistant_context_figure_node($script, $calls)
{
	$version = array();
	$node = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $version, $node);
	}

	$tmp = ($node === 0) ? @tempnam(sys_get_temp_dir(), 'pgctxfig') : false;

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, $script . "\nconsole.log(JSON.stringify(" . $calls . '));');
	$out = array();
	$status = 1;
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);
	pg_assert_same(0, $status, implode("\n", array_slice($out, 0, 8)));

	return json_decode((string) end($out), true);
}

// The ring is the fullest of the three, and says which one that is: the
// column's script and the Studio's alike.
function test_assistant_context_figure_ring_names_what_filled_it()
{
	$usage = function ($today, $month, $tone = 'success') {
		return array('today' => array('limit' => 100, 'percent' => $today, 'tone' => $tone), 'month' => array('limit' => 3000, 'percent' => $month, 'tone' => 'success'));
	};
	$cases = array(
		array(4, null, array('percent' => 4, 'spent' => false, 'which' => 'context')),
		array(0, null, array('percent' => 0, 'spent' => false, 'which' => 'context')),
		array(4, $usage(60, 20), array('percent' => 60, 'spent' => false, 'which' => 'today')),
		array(4, $usage(10, 85), array('percent' => 85, 'spent' => false, 'which' => 'month')),
		array(90, $usage(60, 20), array('percent' => 90, 'spent' => false, 'which' => 'context')),
		array(95, $usage(100, 20, 'danger'), array('percent' => 100, 'spent' => true, 'which' => 'today')),
		// No daily limit: the figures are no share of anything.
		array(4, array('today' => array('limit' => 0, 'percent' => 0), 'month' => array('limit' => 0, 'percent' => 0)), array('percent' => 4, 'spent' => false, 'which' => 'context')),
	);
	$column = 'var window = {};' . (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_context.js');
	$studio = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');
	$start = strpos($studio, '    function ringOf(');

	pg_assert_true($start !== false, 'the Studio\'s ring has its own choice');
	$studio = substr($studio, (int) $start, strpos($studio, "\n    }\n", (int) $start) + 7 - (int) $start);

	foreach (array('column' => array($column, 'window.pgAssistantContext.ring'), 'Studio' => array('function pct(n) { return Math.max(0, Math.min(100, Math.round(Number(n) || 0))); }' . $studio, 'ringOf')) as $name => $one) {
		$said = assistant_context_figure_node($one[0], json_encode(array_map(function ($case) {
			return array($case[0], $case[1]);
		}, $cases)) . '.map(function (c) { return ' . $one[1] . '(c[0], c[1]); })');

		if ($said !== null) {
			pg_assert_same(array_column($cases, 2), $said, 'the ' . $name . '\'s ring');
		}
	}
}

// A Studio request's Tools are those its step is sent, and its standing
// text is a kind of its own.
function test_assistant_context_figure_studio()
{
	$step = pg_test_function_source('pg_design_ai_context_step');

	pg_assert_contains('ws_ai_tools_offered($row, $state)', $step, 'the tools the step is sent');
	pg_assert_false(strpos($step, 'ws_ai_tools($row)') !== false, 'never every tool');

	$kinds = pg_design_ai_context_measure(array(array('role' => 'system', 'content' => str_repeat('s', 400)), array('role' => 'user', 'content' => 'brief')), 50);
	pg_assert_same(100, $kinds['rules']);
	pg_assert_same(0, $kinds['conversation']);
	pg_assert_same(10, pg_design_ai_context_view(array('kinds' => array('rules' => 100), 'window' => 1000))['kinds']['rules']);

	pg_assert_contains('ws_talk_context($talk, $viewer, 0, false)', pg_test_function_source('pg_design_ai_tab_head'), 'the talk\'s tools are not drawn for the tab');
}
