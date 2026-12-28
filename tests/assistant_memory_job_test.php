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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_readers.php');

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

// Of the chosen records those every reader of the report channel may open:
// the general memory's, a public channel's and its own.
function test_assistant_memory_job_named_records()
{
	$cases = assistant_memory_job_cases();

	pg_assert_same(array('GENERAL-PINNED', 'CHANNEL-FIVE', 'CHANNEL-SIX', 'OWN-NOTE'), $cases['selected_team']['texts'], 'not another private channel\'s');
	pg_assert_same(1, $cases['selected_team']['left'], 'the run\'s line says that one was left out');
	pg_assert_same(array(0, 5, 6), $cases['selected_team']['of'], 'whose memory it read stays with the job');
	pg_assert_same(array('GENERAL-PINNED', 'OWN-NOTE'), $cases['closed']['texts'], 'nor a channel\'s the assistant is not let into');
	pg_assert_same(array('GENERAL-PINNED', 'OWN-NOTE'), $cases['one_team']['texts']);
	pg_assert_same(array('GENERAL-PINNED', 'CHANNEL-SIX', 'CHANNEL-FIVE', 'OWN-NOTE'), $cases['tag_team']['texts'], 'never the person\'s own record of that tag');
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

// Every other reading of a job (messages, notes, tasks, files of a channel)
// asks for the same places: 5 is its private report channel, 9 the
// discussion about it, 6 public, 7 private.
function test_assistant_memory_job_other_readings_ask_every_place()
{
	$cases = assistant_memory_job_cases();

	foreach (array('reads_nothing', 'same') as $name) {
		pg_assert_same(array(5, 6, 9), $cases['draws_' . $name], $name . ': the report channel is the only place');
	}

	foreach (array('public', 'private', 'team', 'value', 'variable', 'joined', 'home') as $name) {
		pg_assert_same(array(6), $cases['draws_' . $name], $name . ': what everybody reads alone');
	}

	pg_assert_same(array(), $cases['draws_private_guest'], 'a guest reads one of them');
	pg_assert_same(array(6), $cases['draws_public_guest'], 'a guest of another channel says nothing here');

	$place = array('alone' => false, 'channel' => 5, 'told' => 5, 'outsider' => false, 'task' => 0, 'claude' => true, 'job' => false);
	pg_assert_true(array($place, array('channel' => 9, 'claude' => false) + $place) == $cases['place_of_a_request'], 'a talk and an agent\'s request have one place, and only a job gets more');
	pg_assert_contains("['also']", pg_test_function_source('ws_ai_drawn_page_readers'), 'who reads a page drawn for the answer');
	pg_assert_contains("(ws_api_asked_key() === '')) ? ws_assist_api_job() : null", pg_test_function_source('ws_api_placed'), 'an application at work on a job');
}

// A note kept with the box follows the same readers: those of the channel its
// job reported to, and of the memory that job read.
function test_assistant_memory_job_kept_notes_follow_the_readers()
{
	$cases = assistant_memory_job_cases();

	pg_assert_true(in_array('KEPT-NOTE', $cases['kept_own_same']['texts'], true), 'the report channel is the only place');
	pg_assert_same(array(0, 5), $cases['kept_own_same']['of'], 'whose memory it may repeat goes on with the job that is handed it');
	pg_assert_false(in_array('KEPT-NOTE', $cases['kept_own_public']['texts'], true), 'its words go where not everybody may open the channel');
	pg_assert_false(in_array('KEPT-NOTE', $cases['kept_moved_same']['texts'], true), 'kept while the box reported to another private channel');
	pg_assert_false(in_array('KEPT-NOTE', $cases['kept_moved_public']['texts'], true));
}

// The readers of a job are those of every channel its outputs are written in.
function test_assistant_memory_job_every_place_reads_it()
{
	$cases = assistant_memory_job_cases();
	$whole = array('GENERAL-PINNED', 'CHANNEL-FIVE', 'CHANNEL-SIX', 'OWN-NOTE');

	foreach (array('reads_nothing', 'same') as $name) {
		pg_assert_same($whole, $cases['to_' . $name . '_selected']['texts'], $name . ': e-mail, a webhook, own words and a discussion of the channel add no reader');
		pg_assert_same(array(1, 2, 3, 6, 7), $cases['to_' . $name . '_general']['opens'], $name);
		pg_assert_same(array(), $cases['warned_' . $name], $name);
	}

	foreach (array('private', 'public', 'team', 'value', 'variable', 'joined', 'home') as $name) {
		pg_assert_same(array('GENERAL-PINNED', 'CHANNEL-SIX'), $cases['to_' . $name . '_selected']['texts'], $name . ': the report channel\'s own are left out, its working notes too');
		pg_assert_same(1, $cases['to_' . $name . '_selected']['left'], $name);
		pg_assert_same(array('GENERAL-PINNED', 'GENERAL-PLAIN'), $cases['to_' . $name . '_general']['texts'], $name);
		pg_assert_same(array(1, 2), $cases['to_' . $name . '_general']['opens'], $name . ': nor by its number');
	}

	foreach (array('private', 'value', 'variable', 'joined', 'home') as $name) {
		pg_assert_same(array(), $cases['to_' . $name . '_guest']['texts'], $name . ': a guest in a place that is not the only one leaves nothing');
		pg_assert_same(array(), $cases['to_' . $name . '_guest']['opens'], $name);
	}
}

// The box is told by the records' numbers, and nothing stops the flow.
function test_assistant_memory_job_left_out_is_a_warning()
{
	$cases = assistant_memory_job_cases();

	foreach (array('private', 'public', 'team', 'value', 'variable', 'home') as $name) {
		$held = $cases['warned_' . $name][0];
		pg_assert_same(array('readings_left_out', 'place', true), array($held['code'], $held['held'], $held['warning']), $name . ': nor the report channel itself');
		$told = $cases['warned_' . $name][1];
		pg_assert_same('memory_left_out', $told['code'], $name);
		pg_assert_true($told['warning'], $name);
		pg_assert_same(array('readers' => array(3), 'assistant' => array()), $told['left'], $name);
		pg_assert_contains('#3', $told['text'], $name);
		pg_assert_false(strpos($told['text'], 'Lunch') !== false, 'never by its title');
	}

	pg_assert_same(array('readers' => array(5), 'assistant' => array(8)), $cases['warned_closed'][0]['left'], 'and which reason each has');
	pg_assert_same(array(), $cases['warned_joined'], 'the channel joined is known only at the run');
	pg_assert_same(null, $cases['warned_tag'][0]['left'], 'a tag names none');
	pg_assert_false(strpos($cases['warned_tag'][0]['text'], '#') !== false);
	pg_assert_same(array(), $cases['warned_general']);
	pg_assert_same(array('guest', 'place', ''), array($cases['held_guest'], $cases['held_place'], $cases['held_same']), 'the run says the same');

	foreach (array('flows.php', 'flow_catalogue.php') as $file) {
		pg_assert_contains('ws_step_assist_left_warnings(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file);
	}
}

// A share made while a run is under way: the box about to write there waits
// for the flow's person.
function test_assistant_memory_job_share_while_the_run_is_under_way()
{
	$cases = assistant_memory_job_cases();

	pg_assert_same(array(0), $cases['run_read']['of']);
	pg_assert_false($cases['hold_team']['waits'], 'before the share it writes');
	pg_assert_same(array(0, 5), $cases['joined_of'], 'what it may have read of its report channel is kept as well');
	pg_assert_true($cases['hold_loop']['waits'], 'every job of the run is asked, however many a loop made');
	pg_assert_true($cases['hold_joined']['waits'], 'the channel joined after it had read');
	pg_assert_false($cases['hold_joined_orders']['waits'], 'orders are of no channel');
	pg_assert_true($cases['hold_shared']['waits'], 'the share is asked again before the post');
	pg_assert_same(array(3), $cases['hold_shared']['asked'][0]['approvers']);
	pg_assert_same(array(false, false, true), $cases['asked_again'], 'the answer kept for the process is forgotten where a job is handed its memory');
	pg_assert_contains('ws_channel_share_open(null, true);', pg_test_function_source('ws_digest_ai_start'));
	pg_assert_same(5, $cases['hold_shared']['asked'][0]['channel'], 'asked in the report channel');
	pg_assert_contains('SAID', $cases['hold_shared']['asked'][0]['text']);
	pg_assert_false($cases['hold_let_out']['waits'], 'let out, it writes');
	pg_assert_true($cases['hold_other_text']['waits'], 'another text is asked again');
	pg_assert_true($cases['hold_unasked']['waits'], 'the mark alone lets nothing out');
	pg_assert_false($cases['hold_email']['waits'], 'an e-mail is the person\'s own sending');
	pg_assert_false($cases['hold_own_words']['waits'], 'a box that writes no value of the job');
	pg_assert_true($cases['hold_both_shared']['waits']);
	pg_assert_false(strpos($cases['hold_both_shared']['asked'][0]['text'], 'SAID') !== false, 'the words are not shown where a guest reads the request');
	pg_assert_false($cases['hold_share_ended']['waits'], 'an ended share counts the same way');
	pg_assert_true($cases['hold_unknown']['waits'], 'a job that does not say what it read');
	pg_assert_false(strpos($cases['hold_unknown']['asked'][0]['text'], 'SAID') !== false);
	pg_assert_false($cases['hold_nothing_read']['waits']);
	pg_assert_same(1, $cases['given_nothing']['left']);
	pg_assert_false($cases['hold_given_nothing']['waits'], 'a job whose chosen record was left out read nothing of it');

	foreach (array('ws_step_run', 'ws_flow_step_task') as $name) {
		pg_assert_contains('ws_assist_post_hold($run, $step, $node, $graph, $owner, ', pg_test_function_source($name), $name);
	}

	pg_assert_contains('!ws_flow_step_let_out($step)', pg_test_function_source('ws_step_run'), 'a call let out is no call approved');
	pg_assert_contains("if (ws_flow_step_let_out(\$step) !== '') {", pg_test_function_source('ws_flow_approval_recheck'));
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

// The records of a tag are counted among those the flow's person may read
// and that hold this very tag: 201 newer ones of a closed channel, or of a
// tag that differs by its accents alone, push none of them out.
function test_assistant_memory_job_tag_reads_past_what_is_closed()
{
	$cases = assistant_memory_job_cases();
	$read = array('TAGGED-GENERAL', 'TAGGED-PINNED', 'TAGGED-OLD');

	foreach (array('tag_past_closed', 'tag_past_alike') as $case) {
		pg_assert_same($read, $cases[$case]['texts'], $case . ': the general one first, then the pinned one; no expired one');
		pg_assert_same(array(12, 11, 10), $cases[$case]['ids'], $case);
		pg_assert_false($cases[$case]['cut'], $case);
		pg_assert_same(0, $cases[$case]['left'], $case . ': what the person may not read is not told of');
	}

	pg_assert_same(200, WS_ASSIST_MEMORY_RECORDS_MAX);
	pg_assert_same(200, count($cases['tag_most']['ids']));
	pg_assert_false($cases['tag_most']['cut'], 'all of them were handed over');
	pg_assert_same(200, count($cases['tag_over']['ids']), 'no more than one job is handed');
	pg_assert_true($cases['tag_over']['cut'], 'and the job is told that some were left out');
}

// They are counted among those every reader of the answer may open, whoever
// that is; the ones left out are counted, and nothing more is told of them.
function test_assistant_memory_job_tag_reads_past_what_readers_may_not_open()
{
	$cases = assistant_memory_job_cases();
	$handed = array(
		'tag_past_readers'   => array(12, 11, 10, 14),
		'tag_past_report'    => array(12, 11, 10),
		'tag_past_guest'     => array(14),
		'tag_past_assistant' => array(12, 11, 10, 14),
	);

	foreach ($handed as $case => $ids) {
		$sorted = $cases[$case]['ids'];
		sort($ids);
		sort($sorted);
		pg_assert_same($ids, $sorted, $case);
		pg_assert_false($cases[$case]['cut'], $case);
		pg_assert_false($cases[$case]['unlooked'], $case);
	}

	pg_assert_same($handed['tag_past_readers'], $cases['tag_past_readers']['ids'], 'the general one first, then the pinned one, then the newest');
	pg_assert_same(201, $cases['tag_past_readers']['left']);
	pg_assert_same(array('ids' => $handed['tag_past_readers'], 'left' => 201), $cases['tag_past_readers_app'], 'an application is handed the same');
	pg_assert_same(0, $cases['tag_past_person']['left'], 'what the person may not read is not counted');
	pg_assert_same(202, $cases['tag_past_report']['left'], 'the report channel\'s own, where the answer goes to another channel too');
	pg_assert_same(204, $cases['tag_past_guest']['left'], 'with a guest among the readers the report channel\'s alone is handed over');
	pg_assert_same(201, $cases['tag_past_assistant']['left']);
	pg_assert_same(array('readings_left_out', 'memory_left_out'), $cases['tag_warned'], 'the box says so too');
}

// However many records a tag has, a run looks at a bounded number, those
// left out hide none of those handed over, and the bound is said.
function test_assistant_memory_job_tag_looks_at_so_many()
{
	$cases = assistant_memory_job_cases();

	pg_assert_same(10000, WS_ASSIST_MEMORY_LOOKED_MAX);
	pg_assert_same(array(12, 11, 10, 14), $cases['tag_many_left']['ids']);
	pg_assert_same(10000, $cases['tag_many_left']['left']);
	pg_assert_true($cases['tag_many_left']['unlooked']);
	pg_assert_false($cases['tag_many_left']['cut'], 'nothing was left out for want of room');
	pg_assert_true($cases['tag_many_alike']['unlooked'], 'a tag that differs by its accents is looked at to be told apart');
	pg_assert_contains('Not every entry of the tag was looked at.', $cases['tag_many_alike']['brief']);
	pg_assert_same(array(12, 11, 10, 14), $cases['tag_many_seen']['ids']);
	pg_assert_false($cases['tag_many_seen']['unlooked'], 'exactly as many as are looked at');

	$line = ws_assist_record_sentence(array('kind' => 'memory_read', 'values' => array('ids' => array(4), 'cut' => false, 'left' => 3, 'unlooked' => true)), array('title' => 'strval', 'place' => 'strval'));
	pg_assert_same('not every record of the tag was looked at', end($line['detail']));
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
