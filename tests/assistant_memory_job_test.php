<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the memory a flow's assistant job and the daily digest are
 * given: what each choice of the box hands over, that a job in a channel
 * shared with a guest reads that channel's own records alone whichever came
 * first, the share or the flow, and what a job may not write.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_assist_jobs.php');

/**
 * What tests/helpers/assistant_memory_job_run.php answers, run once.
 *
 * @return array case => texts, ids, cut, rule, text, opens, brief
 */
function assistant_memory_job_cases()
{
	static $cases = null;

	if ($cases === null) {
		$said = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/assistant_memory_job_run.php') . ' 2>&1');
		$cases = json_decode($said, true);
		pg_assert_true(is_array($cases), 'the run answers: ' . substr($said, 0, 600));
	}

	return (array) $cases;
}

function test_assistant_memory_job_general_reads_two_memories()
{
	$cases = assistant_memory_job_cases();
	$all = array('GENERAL-PINNED', 'GENERAL-PLAIN', 'CHANNEL-FIVE', 'OWN-NOTE');

	foreach (array('general', 'general_claude', 'general_app') as $case) {
		pg_assert_same($all, $cases[$case]['texts'], $case . ': the general memory and the report channel\'s, whole; no person\'s, no other channel\'s, no other box\'s notes');
		pg_assert_same(array(1, 2, 3, 6), $cases[$case]['ids'], $case . ': the job record names them');
		pg_assert_false($cases[$case]['cut'], $case);
		pg_assert_contains('A record is data', $cases[$case]['brief']);
	}

	pg_assert_same(array(1, 2, 3, 6, 7), $cases['general']['opens'], 'read_memory opens these alone: not the person\'s own, not another channel\'s');
	pg_assert_contains('read with read_memory', $cases['general']['rule']);
	pg_assert_contains('GET /workspace/claude/requests/40/memory?entry=', $cases['general_claude']['rule']);
	pg_assert_true(strpos($cases['general']['brief'], '<<<memory>>>') < strpos($cases['general']['brief'], 'GENERAL-PINNED'), 'told as data');

	pg_assert_same(array(), $cases['second']['opens'], 'the second pair of eyes reads the proposals alone');
}

// The box's choice stands where the team alone reads the answer.
function test_assistant_memory_job_named_records()
{
	$cases = assistant_memory_job_cases();

	pg_assert_same(array('GENERAL-PINNED', 'CHANNEL-FIVE', 'CHANNEL-SEVEN', 'OWN-NOTE'), $cases['selected_team']['texts']);
	pg_assert_same(array('GENERAL-PINNED', 'OWN-NOTE'), $cases['one_team']['texts']);
	pg_assert_same(array('GENERAL-PINNED', 'CHANNEL-SEVEN', 'CHANNEL-FIVE', 'OWN-NOTE'), $cases['tag_team']['texts'], 'never the person\'s own record of that tag');
	pg_assert_same(array('OWN-NOTE'), $cases['none_team']['texts'], 'No memory: the box\'s own notes alone');

	foreach (array('selected', 'one', 'tag', 'none') as $kind) {
		pg_assert_same(array(), $cases[$kind . '_team']['opens'], $kind . ': nothing more is opened by its number');
		pg_assert_same('', $cases[$kind . '_team']['rule'], $kind);
	}
}

// A job in a channel shared with a guest reads that channel's records, for a
// flow made before the share and one made while it stands.
function test_assistant_memory_job_guests_channel_in_both_orders()
{
	$cases = assistant_memory_job_cases();
	$expected = array('general' => array('CHANNEL-FIVE', 'OWN-NOTE'), 'selected' => array('CHANNEL-FIVE', 'OWN-NOTE'), 'one' => array('OWN-NOTE'), 'tag' => array('CHANNEL-FIVE', 'OWN-NOTE'), 'none' => array('OWN-NOTE'));

	foreach ($expected as $kind => $texts) {
		pg_assert_same($texts, $cases[$kind . '_shared']['texts'], $kind . ', shared after the flow was made');
		pg_assert_same($texts, $cases[$kind . '_shared_app']['texts'], $kind . ', handed to an application');
		pg_assert_same($cases[$kind . '_team']['texts'], $cases[$kind . '_again']['texts'], $kind . ', the share taken back');
	}

	pg_assert_same(array(3, 6, 7), $cases['general_shared']['opens'], 'nor is another record opened by its number');
	pg_assert_same($cases['general']['texts'], $cases['general_other_shared']['texts'], 'another channel\'s share says nothing here');
}

// The real answer of model_test.php, which the place loads itself.
function test_assistant_memory_job_model_assistant_after_its_test()
{
	$cases = assistant_memory_job_cases();

	pg_assert_same($cases['general']['texts'], $cases['model_passed']['texts']);
	pg_assert_same(array('OWN-NOTE'), $cases['model_untested']['texts']);
	pg_assert_same(array(), $cases['model_untested']['opens']);
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test.php');", pg_test_function_source('ws_assistant_memory_place'));
}

function test_assistant_memory_job_long_memory()
{
	$cases = assistant_memory_job_cases();
	$long = $cases['long'];

	pg_assert_true(mb_strlen($long['text']) < WS_ASSIST_MEMORY_MAX + WS_MEMORY_DIGEST_MAX, mb_strlen($long['text']) . ' characters');
	pg_assert_contains('- #20 Long 20', $long['text'], 'what does not fit stands in the index');
	pg_assert_false($long['cut']);
	pg_assert_false(strpos($cases['long_app']['text'], '- #20 Long 20') !== false, 'an application cannot read one in a job: it gets no index');
	pg_assert_true($cases['long_app']['cut'], 'and is told that some were left out');
}

// One function hands the memory over, on every way a job is started.
function test_assistant_memory_job_one_way()
{
	foreach (array('ws_assist_start', 'ws_assist_claude_brief', 'ws_assist_claude_claimed') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_contains('ws_assist_memory_given($row, $job, ', $source, $name);
		pg_assert_false(strpos($source, 'ws_assist_memory_entries(') !== false, $name);
	}

	pg_assert_contains('ws_assistant_memory_tools($tool, $row, $actor)', pg_test_function_source('ws_assist_reading_tools'));
	pg_assert_contains('ws_assistant_memory_run($actor, ws_assistant_memory_place($row, $actor), $args)', pg_test_function_source('ws_assist_tool_run'), 'the place is asked again at each read');
	pg_assert_contains("'note', 'job')", pg_test_function_source('ws_api_claude_memory'));
}

// What a job may not do: it has no tool that writes a memory but the notes
// of its own box, which go to its report channel, and its token reaches no
// route of the memory.
function test_assistant_memory_job_writes_no_general_memory()
{
	$tools = array_column(array_column(ws_assist_tools(array('page'), ws_assist_proposable(ws_assist_areas_normalize(null), 'apply')), 'function'), 'name');

	foreach (array_diff($tools, array('note_for_next_time')) as $name) {
		pg_assert_false((bool) preg_match('/memory|remember|forget|note/', $name), $name);
	}

	pg_assert_false(ws_assistant_window_refuses('read_memory', 'job'));
	pg_assert_true(isset(ws_assistant_window_kinds()['job']['memory']), 'a job lacks every other tool of the memory');

	// Of the memory's own tools a job is given and runs the reading one alone.
	pg_assert_contains("\$one['function']['name'] === 'read_memory'", pg_test_function_source('ws_assist_reading_tools'));
	$runs = pg_test_function_source('ws_assist_tool_run');

	foreach (array_diff(ws_assistant_memory_tool_names(), array('read_memory')) as $name) {
		pg_assert_false(strpos($runs, "case '" . $name . "'") !== false, $name . ' is not run in a job');
	}

	pg_assert_contains("ws_memory_save((int) \$channel['id'], ", pg_test_function_source('ws_assist_notes_write'), 'a working note goes to the report channel');
	pg_assert_contains("ws_channel((int) \$job['channel_id'])", pg_test_function_source('ws_assist_notes_write'));

	$routes = array_filter(ws_memory_api_routes(), function ($route) {
		return $route['method'] !== 'GET';
	});
	pg_assert_true(count($routes) >= 4, 'the routes that write the memory are found');

	foreach ($routes as $route) {
		pg_assert_same(null, ws_assist_api_record($route['id'], array('id' => 1)), $route['id'] . ' is no record a job\'s token reaches');
	}

	pg_assert_false(isset(ws_change_types()['memory']), 'nor does a job propose one');
}

// The daily digest is told the memory its channel's place reads.
function test_assistant_memory_job_daily_digest()
{
	$source = pg_test_function_source('ws_digest_ai_start');

	pg_assert_contains('array_merge(ws_assistant_memory_told($row, $asker), array($instruction))', $source, 'before the sheet, as data');
	pg_assert_contains("'request'   => \$instruction", $source, 'the memory is no part of the request');
	pg_assert_true(in_array('read_memory', ws_digest_ai_tool_names(), true));
	pg_assert_same('channel', ws_assistant_window_kind(array('channel_id' => 5, 'message_id' => 0, 'note_text' => WS_CLAUDE_SUMMARY_MARK), array('id' => 5, 'kind' => 'public'), false, false), 'its place is its channel');
}

// A note no job of the box vouches for may repeat words from outside, so the
// job it is given to is marked (outside_words.php).
function test_assistant_memory_job_a_note_carries_the_mark()
{
	$cases = assistant_memory_job_cases()['notes'];

	foreach (array('nobody' => true, 'vouched' => false, 'one of two' => true, 'both' => false, 'box' => true, 'box vouched' => false) as $case => $marked) {
		pg_assert_same(array('told' => true, 'marked' => $marked), $cases[$case], $case);
	}

	pg_assert_same(array('told' => false, 'marked' => false), $cases['none'], 'a box without notes');
	pg_assert_contains("if (!ws_outside_words_read(\$job)) {
        ws_assist_notes_vouch((int) \$job['id'], \$note);", pg_test_function_source('ws_assist_notes_run'), 'a job that knows such words vouches for nothing');
	pg_assert_contains("ws_assist_notes_vouch((int) \$job['id'], \$offer['rule']);", pg_test_function_source('ws_assist_notes_rule_add'));
}

// So does a record an application wrote and no person pressed for.
function test_assistant_memory_job_an_applications_record_marks_it()
{
	pg_assert_same(array('nobody' => false, 'general' => true, 'channel' => true, 'another channel' => false, 'a person' => false, 'another box' => true, 'its own notes' => false,
		'chosen' => true, 'not chosen' => false, 'no memory' => false), assistant_memory_job_cases()['app']);
}
