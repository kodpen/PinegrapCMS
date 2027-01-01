<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the job record of the "Complete with an assistant" flow box in
 * the run view (includes/workspace/assist_record.php): every log kind's
 * sentence, the figures, a reader who may not read a record, the folded
 * line at the log's limits, the tokens of each record, the empty record,
 * the card of a job stopped while its proposals wait, and the wiring that
 * gives the record only to who may see the run. The parts that run
 * queries are read from the source.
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

// A function's source without its comment lines.
function workspace_flow_assist_record_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

function workspace_flow_assist_record_test_line($t, $kind, $values = array(), $item = 0, $tokens = 0)
{
	return array('t' => $t, 'kind' => $kind, 'values' => $values, 'tokens' => $tokens, 'item' => $item);
}

// A list job's log with a line of every kind, its items and its changes.
function workspace_flow_assist_record_test_job($fields = array())
{
	$l = 'workspace_flow_assist_record_test_line';
	$lines = array(
		$l(1000, 'started', array('assistant' => 'ai', 'mode' => 'list', 'source' => 'page', 'taken' => 6, 'left_over' => 3, 'again' => false)),
		$l(1002, 'memory_read', array('ids' => array(4, 5), 'cut' => true)),
		$l(1003, 'skipped', array('record_type' => 'page', 'record_id' => 2, 'title' => 'Page 2'), 2),
		$l(1003, 'skipped', array('record_type' => 'page', 'record_id' => 3, 'title' => 'Page 3'), 3),
		$l(1003, 'skipped', array('record_type' => 'page', 'record_id' => 4, 'title' => 'Page 4'), 4),
		$l(1004, 'record_read', array('record_type' => 'page', 'record_id' => 1, 'title' => 'Page 1'), 1),
		$l(1010, 'proposed', array('change' => 51, 'record_type' => 'page', 'record_id' => 1), 1),
		$l(1011, 'refused', array('tool' => 'propose_change', 'record_type' => 'product', 'action' => 'update', 'record_id' => 8)),
		$l(1012, 'refused', array('tool' => 'read_record', 'record_type' => 'order', 'action' => 'read', 'record_id' => 9)),
		$l(1013, 'refused', array('tool' => 'ask_question', 'record_type' => 'page', 'action' => 'other', 'record_id' => 6)),
		$l(1014, 'record_read', array('record_type' => 'form', 'record_id' => 5, 'title' => 'Summer campaign'), 5),
		$l(1015, 'question', array('record_type' => 'form', 'record_id' => 5), 5),
		$l(1016, 'failed', array('error' => 'The assistant could not be reached.'), 6),
		$l(1017, 'stopped', array('why' => 'person', 'left' => 2, 'by' => 7)),
		$l(1018, 'waiting', array('pending' => 1, 'until' => 0)),
		$l(1100, 'decided', array('change' => 51, 'status' => 'applied')),
		$l(1101, 'decided', array('change' => 52, 'status' => 'dismissed')),
		$l(1102, 'decided', array('closed' => 2)),
		$l(1103, 'ended', array('outcome' => 'changed')),
	);

	return $fields + array(
		'id' => 9, 'flow_id' => 3, 'run_id' => 40, 'node_id' => 'job', 'mode' => 'list', 'status' => 'done', 'outcome' => 'changed', 'error' => '',
		'config' => '{}', 'log' => implode('', array_map('ws_assist_log_line', $lines)), 'summary' => '', 'message_id' => 70,
		'decide_until' => 0, 'started_at' => 1000, 'finished_at' => 1252, 'tokens_in' => 18000, 'tokens_out' => 200, 'left_over' => 3,
	);
}

function workspace_flow_assist_record_test_items()
{
	$items = array();

	foreach (array(array('nothing', 1240), array('skipped', 0), array('skipped', 0), array('skipped', 0), array('question', 420), array('failed', 0)) as $index => $item) {
		$items[] = array('id' => $index + 1, 'position' => $index + 1, 'record_type' => ($index === 4) ? 'form' : 'page', 'record_id' => $index + 1,
			'title' => ($index === 4) ? 'Summer campaign' : 'Page ' . ($index + 1), 'status' => $item[0], 'tokens' => $item[1]);
	}

	return $items;
}

function workspace_flow_assist_record_test_changes()
{
	return array(
		array('id' => 51, 'record_type' => 'page', 'record_id' => 1, 'status' => 'applied'),
		array('id' => 52, 'record_type' => 'page', 'record_id' => 1, 'status' => 'dismissed'),
	);
}

function workspace_flow_assist_record_test_reader($fields = array())
{
	return $fields + array('told' => true, 'sees' => array('page' => true, 'form' => true, 'product' => true), 'assistant' => 'Pinegrap AI', 'memory' => array('Brand voice'),
		'names' => array(7 => 'Erdal'), 'errors' => true, 'card_url' => 'workspace.php?channel=2&message=70');
}

// A proposal another one replaced did not fail, and one that was left aside
// was replaced by nothing.
function test_workspace_flow_assist_record_a_replaced_proposal()
{
	$context = array('title' => function ($type, $id) { return 'Page ' . $id; }, 'place' => function () { return ''; }, 'change' => function ($id) { return array('page', 1); }, 'names' => array());
	$said = function ($values) use ($context) {
		$sentence = ws_assist_record_sentence(workspace_flow_assist_record_test_line(1, 'decided', array('change' => 51) + $values), $context);

		return $sentence['text'] . ' · ' . implode(' · ', $sentence['detail']);
	};

	pg_assert_same('A newer proposal took its place · Page 1 · change #51', $said(array('status' => 'replaced')));
	pg_assert_same('The proposal was left aside · Page 1 · change #51', $said(array('status' => 'replaced', 'aside' => 1)));
	pg_assert_same('Change not applied · Page 1 · change #51', $said(array('status' => 'failed')), 'one that failed still says so');
	pg_assert_same('The change was dismissed · Page 1 · change #51', $said(array('status' => 'dismissed')));

	// The two places that replace one, and the one that leaves its own aside.
	pg_assert_contains("'status' => 'replaced'));", pg_test_function_source('ws_assist_replace_older'));
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_try.php');
	pg_assert_contains("\$first['id'], 'status' => 'replaced'));", pg_test_function_source('ws_keeper_try_answered'));
	pg_assert_contains("\$second['id'], 'status' => 'replaced', 'aside' => 1));", pg_test_function_source('ws_keeper_try_ends'));

	foreach (array('tr', 'de', 'es', 'fr') as $code) {
		foreach (array('a' => 'A newer proposal took its place', 't' => 'The proposal was left aside') as $shard => $key) {
			$words = (array) json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $code . '/' . $shard . '.json'), true);
			pg_assert_true(!empty($words[$key]), $code . ': ' . $key);
		}
	}
}

// Every kind of line as a sentence with its details, the skipped records in
// a row read as one row, each with its time, tile and tone.
function test_workspace_flow_assist_record_sentences()
{
	$record = ws_assist_record_data(workspace_flow_assist_record_test_job(), workspace_flow_assist_record_test_items(), workspace_flow_assist_record_test_changes(),
		workspace_flow_assist_record_test_reader(), 2000);
	$said = array_map(function ($row) {
		return $row['text'] . (($row['detail'] !== '') ? ' · ' . $row['detail'] : '');
	}, $record['lines']);

	pg_assert_same(array(
		'Job started · Pinegrap AI · 6 of 9 records in line · mode: Proposes',
		'Memory read · Brand voice (+1) · the rest did not fit',
		'[2–4/6] Skipped · not changed since the last look',
		'[1/6] Record read · Page 1',
		'Change proposed · Page 1 · change #51',
		'Outside its permission · wanted to change Product #8 · not done',
		'Outside its permission · wanted to read A record · not done',
		'Outside its permission · wanted to work on a record other than the one in hand · not done',
		'[5/6] Record read · Summer campaign',
		'Question asked · Summer campaign',
		'[6/6] Failed · Page 6 · The assistant could not be reached.',
		'Stopped · Stopped by Erdal · 2 left for the next run',
		'Waiting for a decision · 1 proposal',
		'The change was applied · Page 1 · change #51',
		'The change was dismissed · Page 1 · change #52',
		'Closed unanswered · 2 proposals',
		'Job ended · Made changes',
	), $said);

	$row = $record['lines'][0];
	pg_assert_same(array(date('H:i:s', 1000), 1000, 'started', 'bi-stars', 'violet'), array($row['time'], $row['t'], $row['kind'], $row['icon'], $row['tone']));
	pg_assert_same(array('', 'amber', 'rose', 'violet', 'rose', 'teal', ''), array($record['lines'][3]['tone'], $record['lines'][4]['tone'], $record['lines'][5]['tone'],
		$record['lines'][9]['tone'], $record['lines'][10]['tone'], $record['lines'][13]['tone'], $record['lines'][14]['tone']), 'refused rose, question violet, proposal amber, applied teal');

	// One job: no places, its assistant and "One job".
	$single = ws_assist_record_rows(array(workspace_flow_assist_record_test_line(1, 'started', array('assistant' => 'ai', 'mode' => 'single')),
		workspace_flow_assist_record_test_line(2, 'record_read', array('record_type' => 'page', 'record_id' => 1, 'title' => 'Page 1'), 1),
		workspace_flow_assist_record_test_line(3, 'ended', array('outcome' => 'nothing', 'empty' => true))),
		array(1 => array('position' => 1, 'record_type' => 'page', 'record_id' => 1, 'title' => 'Page 1', 'tokens' => 0)), 1,
		array('assistant' => 'Claude helper', 'list' => false, 'memory' => array(), 'names' => array(), 'errors' => true, 'change' => function () { return array(); }), array('page' => true));
	pg_assert_same(array('Job started', 'Claude helper · One job · mode: Proposes'), array($single[0]['text'], $single[0]['detail']));
	pg_assert_same('Record read', $single[1]['text']);
	pg_assert_same('Nothing to do · nothing to look at', $single[2]['detail']);

	foreach (array('time' => 'The job\'s time ran out', 'changes' => 'The job reached its limit of changes', 'tokens' => 'The assistant\'s tokens ran out') as $why => $text) {
		$sentence = ws_assist_record_sentence(workspace_flow_assist_record_test_line(1, 'stopped', array('why' => $why)), array('title' => 'strval', 'place' => function () { return ''; }));
		pg_assert_same(array('Stopped', array($text)), array($sentence['text'], $sentence['detail']), $why);
	}
}

// A question's end: answered, left, or closed by a personal data erasure,
// each with who did it.
function test_workspace_flow_assist_record_question_closed()
{
	$context = array('title' => function ($type, $id) { return $type . ' ' . $id; }, 'place' => function () { return ''; }, 'names' => array(7 => 'Ada'));

	foreach (array('Question answered' => array('leave' => false), 'Question left' => array('leave' => true), 'Question closed by a personal data erasure' => array('leave' => true, 'erased' => true)) as $text => $values) {
		$sentence = ws_assist_record_sentence(workspace_flow_assist_record_test_line(1, 'answered', $values + array('record_type' => 'contact', 'record_id' => 8, 'by' => 7)), $context);
		pg_assert_same(array($text, array('contact 8', 'Ada')), array($sentence['text'], $sentence['detail']));
	}
}

// The six figures, the state's pill, the card's link; an open job counts
// its time up to its last step and its requests' tokens as they stand.
function test_workspace_flow_assist_record_figures()
{
	$record = ws_assist_record_data(workspace_flow_assist_record_test_job(), workspace_flow_assist_record_test_items(), workspace_flow_assist_record_test_changes(),
		workspace_flow_assist_record_test_reader(), 2000);

	pg_assert_same(array('looked' => '6', 'skipped' => '3', 'applied' => '1', 'rejected' => '1', 'tokens' => ws_assist_card_number(18200), 'duration' => '4:12'),
		array_column($record['figures'], 'value', 'key'));
	pg_assert_same(array('looked at', 'skipped', 'applied', 'rejected', 'tokens', 'duration'), array_column($record['figures'], 'label'));
	pg_assert_same(array('label' => '1 change applied', 'tone' => 'teal'), $record['pill']);
	pg_assert_same(array('done', 'changed', 'Pinegrap AI', 'workspace.php?channel=2&message=70', ''), array($record['state'], $record['outcome'], $record['title'], $record['card_url'], $record['empty']));

	$open = ws_assist_record_data(workspace_flow_assist_record_test_job(array('status' => 'running', 'outcome' => '', 'finished_at' => 0, 'updated_at' => 4700, 'tokens_in' => 0, 'tokens_out' => 0)),
		workspace_flow_assist_record_test_items(), array(), workspace_flow_assist_record_test_reader(array('tokens' => 2400)), 9000);
	pg_assert_same(array('working', ws_assist_card_number(2400), '1:01:40'), array($open['state'], $open['figures'][4]['value'], $open['figures'][5]['value']));

	pg_assert_same(array('0:00', '0:59', '4:12', '1:00:00'), array(ws_assist_record_duration(-3), ws_assist_record_duration(59), ws_assist_record_duration(252), ws_assist_record_duration(3600)));
}

// A reader who may not read records of a kind reads "A record", with no
// title from the log; one who may not see the flow's reasons reads no
// failure's reason.
function test_workspace_flow_assist_record_reader_may_not_read()
{
	$record = ws_assist_record_data(workspace_flow_assist_record_test_job(), workspace_flow_assist_record_test_items(), workspace_flow_assist_record_test_changes(),
		workspace_flow_assist_record_test_reader(array('told' => true, 'sees' => array('page' => false, 'form' => true), 'errors' => false)), 2000);
	$text = json_encode($record['lines']);

	pg_assert_false(strpos($text, 'Page 1') !== false, 'no page title');
	pg_assert_false(strpos($text, 'could not be reached') !== false, 'no reason');
	pg_assert_same('A record', $record['lines'][3]['detail']);
	pg_assert_same('A record · change #51', $record['lines'][4]['detail']);
	pg_assert_same('Summer campaign', $record['lines'][8]['detail'], 'a kind the reader reads keeps its title');
	pg_assert_same('A record', $record['lines'][10]['detail']);

	// A title from the assistant is drawn as text by the canvas: kept as it
	// is here, escaped where it is drawn (textContent).
	$items = workspace_flow_assist_record_test_items();
	$items[0]['title'] = '<img src=x onerror=1>';
	$escaped = ws_assist_record_data(workspace_flow_assist_record_test_job(), $items, array(), workspace_flow_assist_record_test_reader(), 2000);
	pg_assert_same('<img src=x onerror=1>', $escaped['lines'][3]['detail']);
	pg_assert_false(strpos(pg_test_function_source('ws_assist_record_data'), 'innerHTML') !== false);
}

// The assistant's words of a record are for who opens it, by its kind's right
// and by the record itself; its notes on the whole job for who opens them all.
function test_workspace_flow_assist_record_words_of_a_record()
{
	$l = 'workspace_flow_assist_record_test_line';
	$log = implode('', array_map('ws_assist_log_line', array(
		$l(1000, 'started', array('assistant' => 'ai', 'mode' => 'list', 'source' => 'page', 'taken' => 6)),
		$l(1001, 'record_read', array('record_type' => 'page', 'record_id' => 1, 'title' => 'Page 1'), 1),
		$l(1002, 'checks', array('met' => 1, 'of' => 2, 'missed' => 'Word one'), 1),
		$l(1003, 'second', array('change' => 51, 'ok' => false, 'reason' => 'Word two', 'name' => 'Claude')),
		$l(1004, 'not_applied', array('change' => 51, 'error' => 'Word three'), 1),
		$l(1005, 'note', array('note' => 'Word four')),
		$l(1006, 'rule_offered', array('rule' => 'Word five')),
		$l(1007, 'failed', array('error' => 'Word six'), 1),
	)));
	$text = function ($reader) use ($log) {
		return json_encode(ws_assist_record_data(workspace_flow_assist_record_test_job(array('log' => $log)), workspace_flow_assist_record_test_items(),
			workspace_flow_assist_record_test_changes(), workspace_flow_assist_record_test_reader($reader), 2000)['lines']);
	};
	$whole = $text(array());

	foreach (array('Page 1', 'Word one', 'Word two', 'Word three', 'Word four', 'Word five', 'Word six') as $words) {
		pg_assert_true(strpos($whole, $words) !== false, $words);
	}

	foreach (array(array('told' => true, 'sees' => array('page' => false, 'form' => true)), array('closed' => array('page' => array(1)))) as $at => $reader) {
		$told = $text($reader);
		pg_assert_false(strpos($told, 'Page 1') !== false, 'the name, case ' . $at);
		pg_assert_false(strpos($told, 'Word ') !== false, 'case ' . $at . ': ' . $told);
		pg_assert_contains('A record', $told);
		pg_assert_false(strpos($told, '\"\"') !== false, 'no empty quotes');
	}

	// Another record of the job is closed: this one's words stay, the notes go.
	$told = $text(array('closed' => array('page' => array(2))));
	pg_assert_true((strpos($told, 'Word one') !== false) && (strpos($told, 'Word six') !== false));
	pg_assert_false((strpos($told, 'Word four') !== false) || (strpos($told, 'Word five') !== false));

	pg_assert_contains('ws_assist_card_closed($viewer, $job, ', pg_test_function_source('ws_assist_records_of_run'));

	// The API's answer asks for the person it names the records for; with
	// nobody to read for, no kind is open.
	$source = pg_test_function_source('ws_assist_api_job_answer');
	pg_assert_contains('$names ? ws_assist_record_kinds($names) : array()', $source);
	pg_assert_contains('$names ? ws_assist_card_closed($names, $job, ', $source);

	$nobody = ws_assist_api_job_questions(array(array('id' => 1, 'position' => 1, 'record_type' => 'page', 'record_id' => 4, 'title' => 'Word one', 'status' => 'question',
		'question' => json_encode(array('text' => 'Word two', 'choices' => array('Word three'))), 'answer' => 'Word four')), array('told' => true, 'sees' => array(), 'closed' => array()));
	pg_assert_same(1, count($nobody));
	pg_assert_same(false, strpos(json_encode($nobody), 'Word'), 'nobody is told a word');
}

// Past 500 lines or 64 KB the oldest record_read and skipped lines of
// finished items fold into one line with a count and their tokens, which
// the record reads as one row.
function test_workspace_flow_assist_record_folded_line()
{
	$log = array();

	for ($i = 1; $i <= 520; $i++) {
		$log = ws_assist_log_add($log, ($i % 2) ? 'record_read' : 'skipped', array('record_type' => 'page', 'record_id' => $i, 'title' => 'Page ' . $i), 10, $i, 1000 + $i, array(520));
	}

	pg_assert_same(WS_ASSIST_LOG_LINES, count($log));
	pg_assert_same(array('folded' => 21), $log[0]['values']);
	pg_assert_same(210, $log[0]['tokens'], 'the folded lines\' tokens');

	$rows = ws_assist_record_rows($log, array(), 520, array('list' => true), array('page' => true));
	pg_assert_same(array('folded', '21 records read or skipped, folded', '', 'bi-arrows-collapse', 210), array($rows[0]['kind'], $rows[0]['text'], $rows[0]['detail'], $rows[0]['icon'], $rows[0]['tokens']));

	// The bytes: long titles fold earlier.
	$long = array();

	for ($i = 1; $i <= 100; $i++) {
		$long = ws_assist_log_add($long, 'record_read', array('record_type' => 'page', 'record_id' => $i, 'title' => str_repeat('x', 1000)), 0, $i, $i, array());
	}

	pg_assert_true(strlen((string) json_encode($long)) <= WS_ASSIST_LOG_BYTES);
	pg_assert_true(isset($long[0]['values']['folded']) && ($long[0]['values']['folded'] > 30));

	// The log of the database folds with each item's tokens on its line.
	pg_assert_contains('ws_assist_record_item_tokens($lines, $spent)', workspace_flow_assist_record_test_source('ws_assist_log'));
}

// Each request's tokens go onto its record's item and the job's sum; the
// record draws them on the record's read line, once, a folded line keeping
// what it was given.
function test_workspace_flow_assist_record_item_tokens()
{
	$l = 'workspace_flow_assist_record_test_line';
	$lines = array($l(1, 'record_read', array(), 1), $l(2, 'proposed', array(), 1), $l(3, 'proposed', array(), 2), $l(4, 'question', array(), 2), $l(5, 'record_read', array(), 3, 99));

	pg_assert_same(array(1240, 0, 910, 0, 99), array_column(ws_assist_record_item_tokens($lines, array(1 => 1240, 2 => 910, 3 => 5)), 'tokens'),
		'its read line, else its first line; a line with tokens keeps them');

	$folded = array($l(1, 'record_read', array('folded' => 3), 0, 300), $l(2, 'proposed', array(), 1));
	pg_assert_same(array(300, 0), array_column(ws_assist_record_item_tokens($folded, array(1 => 100)), 'tokens'), 'folded: not counted twice');

	$source = workspace_flow_assist_record_test_source('ws_assist_request_tokens');
	pg_assert_contains('UPDATE ws_assist_items SET tokens', $source);
	pg_assert_contains('ws_assist_job_tokens_set($job_id)', $source);
	pg_assert_contains('ws_assist_request_tokens($row);', workspace_flow_assist_record_test_source('ws_assist_answered'));
	pg_assert_contains('ws_assist_request_tokens($row);', workspace_flow_assist_record_test_source('ws_assist_request_failed'));
}

// The advisor's tokens of a request's calls add up on its job's config, each
// request by itself; an odd value kept there counts nothing.
function test_workspace_flow_assist_record_advisor_added()
{
	$config = ws_assist_advisor_added(array('box_title' => 'Look'), 31, 12000);
	$config = ws_assist_advisor_added($config, 31, 5000);
	$config = json_decode((string) json_encode(ws_assist_advisor_added($config, 32, 24000)), true);

	pg_assert_same(array('box_title' => 'Look', 'advisor_tokens' => array(31 => 17000, 32 => 24000)), $config, 'two calls of a request, then another request');
	pg_assert_same(array(31 => 17000, 32 => 24000), ws_assist_advisor_tokens((string) json_encode($config)));
	pg_assert_same(WS_AI_TOKENS_MAX, ws_assist_advisor_added(array('advisor_tokens' => array(31 => WS_AI_TOKENS_MAX)), 31, 5)['advisor_tokens'][31], 'held to the range');
	pg_assert_same(array(4 => 7), ws_assist_advisor_tokens(array('advisor_tokens' => array(1 => -5, 2 => 'many', 3 => array(9), 4 => '7', 5 => 0))));

	foreach (array('', null, '{}', 'x', array('advisor_tokens' => 'many')) as $none) {
		pg_assert_same(array(), ws_assist_advisor_tokens($none));
	}

	$source = workspace_flow_assist_record_test_source('ws_ai_usage_add');
	pg_assert_contains("ws_assist_advisor_add(\$request_id, \$tokens['advisor'])", $source);
	pg_assert_true(strpos($source, 'ws_assist_advisor_add') < strpos($source, "\$tokens['in'] + \$tokens['out']"), 'also of a call that counted no other token');
	pg_assert_contains('ws_assist_config_change($job_id', workspace_flow_assist_record_test_source('ws_assist_advisor_add'), 'two workers both keep theirs');
	pg_assert_contains('BINARY log = ?', workspace_flow_assist_record_test_source('ws_assist_advisor_put'), 'a line added meanwhile stays');
	pg_assert_contains('ws_assist_advisor_put($job_id, $item', workspace_flow_assist_record_test_source('ws_assist_request_tokens'));
}

// They stand on the item's line that shows its tokens, replace what an
// earlier request of the item left, and leave every other line as it was.
function test_workspace_flow_assist_record_advisor_line()
{
	$l = 'workspace_flow_assist_record_test_line';
	$lines = array($l(1, 'proposed', array(), 1), $l(2, 'record_read', array(), 1), $l(3, 'question', array(), 2), $l(4, 'waiting'));
	$put = ws_assist_advisor_on_line(ws_assist_advisor_on_line($lines, 1, 17000), 2, 24000);

	pg_assert_same(array(null, 17000, 24000, null), array_map(function ($line) {
		return $line['advisor'] ?? null;
	}, $put), 'its read line, else its first line');
	pg_assert_same(array(0, 0, 0, 0), array_column($put, 'tokens'), 'the tokens are not touched');
	pg_assert_same(600, ws_assist_advisor_on_line($put, 1, 600)[1]['advisor'], 'a later request of the item');
	pg_assert_same($lines, ws_assist_advisor_on_line(ws_assist_advisor_on_line($put, 1, 0), 2, 0), 'none: the line is the one before');
	pg_assert_same($lines, ws_assist_advisor_on_line($lines, 9, 5), 'an item without a line');

	$folded = array($l(1, 'record_read', array('folded' => 3), 0, 300), $l(2, 'proposed', array(), 1));
	pg_assert_same($folded, ws_assist_advisor_on_line($folded, 1, 5), 'its read line is in the sum already');
}

// A folded line carries its records' sum, and the line just added keeps its
// own; a log where nobody was asked stays as it was.
function test_workspace_flow_assist_record_advisor_folded()
{
	$log = array();

	for ($i = 1; $i <= WS_ASSIST_LOG_LINES + 3; $i++) {
		$log = ws_assist_log_add($log, 'record_read', array('record_id' => $i), 10, $i, 1000 + $i, array(), ($i === 1) ? 0 : 1000 * $i);
	}

	pg_assert_same(array('folded' => 4), $log[0]['values']);
	pg_assert_same(array(40, 9000), array($log[0]['tokens'], $log[0]['advisor']), 'the sum of lines 1 to 4, the first without one');
	pg_assert_same(1000 * (WS_ASSIST_LOG_LINES + 3), end($log)['advisor']);

	$rows = ws_assist_record_rows($log, array(), 0, array('list' => true), array('page' => true));
	pg_assert_same(array('folded', 9000), array($rows[0]['kind'], $rows[0]['advisor']));
	pg_assert_same(false, isset(ws_assist_log_add(array(), 'record_read', array(), 10, 1, 1)[0]['advisor']));
	pg_assert_contains("(int) (\$last['advisor'] ?? 0)", workspace_flow_assist_record_test_source('ws_assist_log'));
}

// The record says them apart: under the figures the job's sum, on a line its
// own, and neither changes the tokens. Without them the record is the one
// before.
function test_workspace_flow_assist_record_advisor_shown()
{
	$plain = workspace_flow_assist_record_test_job();
	$lines = ws_assist_log_lines($plain['log']);
	$lines[2]['advisor'] = 3000;
	$lines[3]['advisor'] = 4000;
	$lines = ws_assist_advisor_on_line(ws_assist_advisor_on_line($lines, 1, 17000), 6, 500);
	$job = array('config' => '{"advisor_tokens":{"31":17000,"32":24000}}', 'log' => implode('', array_map('ws_assist_log_line', $lines))) + $plain;
	$read = function ($job) {
		return ws_assist_record_data($job, workspace_flow_assist_record_test_items(), workspace_flow_assist_record_test_changes(), workspace_flow_assist_record_test_reader(), 2000);
	};
	$with = $read($job);
	$without = $read($plain);
	$sum = lang(array('string' => 'Advisor: {var:1} tokens', 'vars' => ws_assist_card_number(41000)));

	pg_assert_same(array(41000, 0), array($with['advisor'], $without['advisor']));
	pg_assert_same($without['figures'], $with['figures'], 'in no figure of the record');
	pg_assert_same(array_column($without['lines'], 'tokens'), array_column($with['lines'], 'tokens'));
	pg_assert_same(array(2 => 7000, 3 => 17000, 10 => 500), array_filter(array_column($with['lines'], 'advisor')), 'skipped records in a row add theirs');
	pg_assert_same(array(), array_filter(array_column($without['lines'], 'advisor')));

	$html = ws_assist_record_html($with, 'Job record');
	pg_assert_contains('wsf-assist-advisor">' . h($sum) . '</p>', $html);
	pg_assert_same(3, substr_count($html, 'wsf-assist-line-advisor'));
	pg_assert_contains('title="' . h(lang(array('string' => '{var:1} tokens', 'vars' => ws_assist_card_number(1240)))) . ' · ' . h(lang(array('string' => 'Advisor: {var:1} tokens', 'vars' => ws_assist_card_number(17000)))) . '"', $html);
	pg_assert_same(false, strpos(ws_assist_record_html($without, 'Job record'), 'advisor'));
}

// A job that never started says why in place of the log; a box that
// started no job says its step's reason, or a plain line to who may not
// see it.
function test_workspace_flow_assist_record_empty()
{
	$job = workspace_flow_assist_record_test_job(array('status' => 'failed', 'outcome' => 'failed', 'log' => '', 'error' => 'The assistant cannot write in the report channel.'));
	$record = ws_assist_record_data($job, array(), array(), workspace_flow_assist_record_test_reader(), 2000);

	pg_assert_same(array(array(), 'The assistant cannot write in the report channel.', 6), array($record['lines'], $record['empty'], count($record['figures'])));
	pg_assert_same('The job never started.', ws_assist_record_data($job, array(), array(), workspace_flow_assist_record_test_reader(array('errors' => false)), 2000)['empty']);
	pg_assert_same('The job has not started yet.', ws_assist_record_data(workspace_flow_assist_record_test_job(array('status' => 'running', 'log' => '')), array(), array(),
		workspace_flow_assist_record_test_reader(), 2000)['empty']);

	$step = array('status' => 'done', 'outcome' => 'nothing', 'result' => ws_flow_result_pack('A job of this box is still open, so this run started none.'));
	pg_assert_same('A job of this box is still open, so this run started none.', ws_assist_record_none($step, true)['empty']);
	pg_assert_same('This run started no job.', ws_assist_record_none($step, false)['empty']);
	pg_assert_same(null, ws_assist_record_none(array('status' => 'waiting', 'result' => ''), true), 'a box still to start shows none');
}

// The record is the answer of a run the reader reaches (ws_flow_run_for());
// a failure's reason is for who edits the flow; the card's link for who
// reads its channel.
function test_workspace_flow_assist_record_only_for_who_sees_the_run()
{
	$answer = workspace_flow_assist_record_test_source('ws_action_flow_run_answer');
	pg_assert_true(strpos($answer, 'ws_flow_run_for($viewer') < strpos($answer, 'ws_assist_records_of_run($viewer, $run'), 'read after the run is reached');
	pg_assert_contains('if (!$run) {', $answer);

	$records = workspace_flow_assist_record_test_source('ws_assist_records_of_run');
	pg_assert_contains("(string) (\$run['access'] ?? '') === 'edit'", $records);
	pg_assert_contains("WHERE run_id = '\" . (int) \$run['id']", $records);
	pg_assert_contains('ws_assist_record_reader($viewer, $job, $edit)', $records);

	$reader = workspace_flow_assist_record_test_source('ws_assist_record_reader');
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', $reader);
	pg_assert_contains('ws_memory_can_read($viewer, $row)', $reader);
	pg_assert_contains("'errors'    => (bool) \$edit", $reader);
}

// A job a person stopped whose proposals still wait says on its card that
// it was stopped.
function test_workspace_flow_assist_record_card_stopped_while_waiting()
{
	$log = ws_assist_log_line(workspace_flow_assist_record_test_line(1, 'started', array()))
		. ws_assist_log_line(workspace_flow_assist_record_test_line(2, 'stopped', array('why' => 'person', 'left' => 3, 'by' => 7)));
	$job = array('id' => 9, 'flow_id' => 3, 'run_id' => 40, 'node_id' => 'job', 'mode' => 'list', 'status' => 'waiting', 'outcome' => '', 'error' => '',
		'config' => '{}', 'log' => $log, 'summary' => '', 'decide_until' => 0, 'started_at' => 1000, 'finished_at' => 0, 'tokens_in' => 0, 'tokens_out' => 0, 'left_over' => 0);
	$items = array(array('id' => 1, 'position' => 1, 'record_type' => 'page', 'record_id' => 1, 'title' => 'Page 1', 'status' => 'proposed', 'note' => '', 'question' => ''));
	$card = ws_assist_card_data($job, $items, array(array('id' => 51, 'record_type' => 'page', 'record_id' => 1, 'status' => 'pending', 'error' => '')), array(),
		array('told' => true, 'sees' => array('page' => true), 'may_stop' => false, 'run_url' => '', 'actor' => 'Ayşe', 'stopped_by' => 'Erdal'), 2000);

	pg_assert_same('waiting', $card['state']);
	pg_assert_same('Stopped by Erdal. Looked at 1 record: 1 waiting for a yes, 0 up to date.', $card['line']);
}

// An outside read is "Outside its permission" only when the job's permission
// did not allow it (off the list, a redirect off it, a private address, a
// port of its own); a listed address that failed, or an MCP service that
// failed or answers later, is a source not read with its reason, and an
// unknown reason never reads as a permission refusal.
function test_workspace_flow_assist_record_source_not_read_reason()
{
	$said = function ($refused) {
		$line = ws_assist_record_source_read(array('source' => 'web', 'name' => 'tarimtakvimi.org/aylik', 'refused' => $refused));

		return $line['text'] . ' · ' . implode(' · ', $line['detail']);
	};

	foreach (array('not_listed', 'redirect_out', 'private', 'port') as $refused) {
		pg_assert_same('Outside its permission · wanted to read tarimtakvimi.org/aylik · not done', $said($refused), $refused);
	}

	pg_assert_same('Source not read · tarimtakvimi.org/aylik · answered with an error', $said('status'));
	pg_assert_same('Source not read · tarimtakvimi.org/aylik · could not be reached', $said('failed'));
	pg_assert_same('Source not read · tarimtakvimi.org/aylik · not text', $said('type'));
	pg_assert_same('Source not read · tarimtakvimi.org/aylik · redirects too many times or to nowhere', $said('redirect_bad'));
	pg_assert_same('Source not read · tarimtakvimi.org/aylik · the service answers later', $said('later'));
	pg_assert_same('Source not read · tarimtakvimi.org/aylik', $said('something_new'));

	$mcp = ws_assist_record_sentence(array('kind' => 'source_read', 'values' => array('source' => 'mcp', 'name' => 'depo · search', 'refused' => 'later')),
		array('title' => function () { return ''; }, 'place' => function () { return ''; }));
	pg_assert_same('Source not read', $mcp['text']);
}

// A search of the web is kept as a source_read line whose source is "search":
// it is drawn as a search, a page or a service really read as a source.
function test_workspace_flow_assist_record_search_is_no_source()
{
	$line = function ($values) {
		return ws_assist_log_line(array('t' => 1000, 'kind' => 'source_read', 'values' => $values, 'tokens' => 0, 'item' => 0));
	};
	$job = array('id' => 9, 'mode' => 'one', 'status' => 'done', 'outcome' => 'nothing', 'started_at' => 1000, 'finished_at' => 1010, 'log' => ws_assist_log_line(array('t' => 1000, 'kind' => 'started', 'values' => array(), 'tokens' => 0, 'item' => 0))
		. $line(array('source' => 'search', 'name' => 'olive <b>harvest</b> & "dates"', 'bytes' => 2150, 'cut' => false))
		. $line(array('source' => 'search', 'name' => 'olive prices', 'refused' => 'failed'))
		. $line(array('source' => 'web', 'name' => 'olives.example/harvest', 'bytes' => 2150, 'cut' => false))
		. $line(array('source' => 'mcp', 'name' => 'depo · search', 'bytes' => 2150, 'cut' => false))
		. $line(array('name' => 'old.example/page', 'bytes' => 2150)));
	$record = ws_assist_record_data($job, array(), array(), array('assistant' => 'Pinegrap AI'), 1010);
	$rows = array_map(function ($row) {
		return array($row['kind'], $row['icon'], $row['text'], $row['detail']);
	}, array_slice($record['lines'], 1));

	pg_assert_same(array(
		array('web_searched', 'bi-globe', 'Searched the web', 'olive <b>harvest</b> & "dates"'),
		array('web_searched', 'bi-globe', 'The web was not searched', 'olive prices'),
		array('source_read', 'bi-link-45deg', 'Source read', 'olives.example/harvest · 2.1 KB · untrusted data'),
		array('source_read', 'bi-link-45deg', 'Source read', 'depo · search · 2.1 KB · untrusted data'),
		array('source_read', 'bi-link-45deg', 'Source read', 'old.example/page · 2.1 KB · untrusted data'),
	), $rows);

	$html = ws_assist_record_html($record, 'Job record');
	pg_assert_contains('olive &lt;b&gt;harvest&lt;/b&gt; &amp; ', $html);
	pg_assert_false(strpos($html, '<b>harvest') !== false, 'the words are drawn as text');
	pg_assert_same(3, substr_count($html, 'Source read'), 'a search is counted among no sources');
}

function test_workspace_flow_assist_record_an_article_sent_back_for_its_sources_words()
{
	$said = function ($values) { return ws_assist_record_sentence(array('kind' => 'refused', 'values' => array('tool' => 'propose_change', 'why' => 'own_words') + $values), array('place' => function () { return ''; }, 'title' => function () { return ''; }, 'assistant' => 'A', 'list' => false, 'memory' => array(), 'names' => array())); };
	$words = $said(array('words' => 18, 'title' => 1));
	pg_assert_same('Sent back once: it repeated a source word for word', $words['text']);
	pg_assert_contains('18', implode(' ', $words['detail']));
	$title = $said(array('words' => 0, 'title' => 1));
	pg_assert_same(array('Sent back once: its title is the title of a source', array()), array($title['text'], $title['detail']));
}
