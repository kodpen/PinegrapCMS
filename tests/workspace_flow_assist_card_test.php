<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the work card of the "Complete with an assistant" flow box
 * (includes/workspace/assist_card.php): the card's data in each state for
 * a reader, a reader who may decide nothing, Approve all leaving what the
 * reader may not decide, Stop keeping what is done, the card of a job with
 * nothing to do, the outputs within the runner's limits, and the wiring
 * that makes the card the job's one message. The parts that run queries
 * are read from the source.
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
function workspace_flow_assist_card_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// A job row as the card reads it.
function workspace_flow_assist_card_test_job($fields = array())
{
	return $fields + array(
		'id' => 9, 'flow_id' => 3, 'run_id' => 40, 'node_id' => 'job', 'mode' => 'list', 'status' => 'running', 'outcome' => '', 'error' => '',
		'config' => json_encode(array('box_title' => 'Blog upkeep', 'flow_name' => 'Daily upkeep')), 'log' => '', 'summary' => '',
		'decide_until' => 0, 'started_at' => 1000, 'finished_at' => 0, 'tokens_in' => 0, 'tokens_out' => 0, 'left_over' => 0,
	);
}

// Items from a list of status => how many, page records numbered from 1.
function workspace_flow_assist_card_test_items($statuses)
{
	$items = array();
	$id = 0;

	foreach ($statuses as $status) {
		$id++;
		$items[] = array('id' => $id, 'position' => $id, 'record_type' => 'page', 'record_id' => $id, 'title' => 'Page ' . $id, 'status' => $status[0],
			'note' => '', 'question' => $status[1] ?? '');
	}

	return $items;
}

// A change of record $id and its entry as ws_changes_map() gives it.
function workspace_flow_assist_card_test_change($id, $status, $can = true, $by = '')
{
	return array(
		array('id' => 100 + $id, 'record_type' => 'page', 'record_id' => $id, 'status' => $status, 'error' => ''),
		array('id' => 100 + $id, 'type_label' => 'Page', 'reason' => 'Shorter meta description', 'can_apply' => $can, 'can_dismiss' => $can, 'decided_by' => $by),
	);
}

function workspace_flow_assist_card_test_reader($fields = array())
{
	return $fields + array('told' => true, 'sees' => array('page' => true, 'form' => true), 'may_stop' => true, 'run_url' => '', 'actor' => 'Ayşe', 'stopped_by' => '');
}

// Changes and their entries keyed as ws_assist_card_data() takes them.
function workspace_flow_assist_card_test_changes($list)
{
	$changes = array();
	$entries = array();

	foreach ($list as $pair) {
		$changes[] = $pair[0];
		$entries[$pair[0]['id']] = $pair[1];
	}

	return array($changes, $entries);
}

function test_workspace_flow_assist_card_states()
{
	pg_assert_same('working', ws_assist_card_state(array('status' => 'running', 'outcome' => ''), 3));
	pg_assert_same('working', ws_assist_card_state(array('status' => 'queued', 'outcome' => ''), 0));
	pg_assert_same('waiting', ws_assist_card_state(array('status' => 'waiting', 'outcome' => ''), 3));
	pg_assert_same('failed', ws_assist_card_state(array('status' => 'failed', 'outcome' => 'failed'), 3));
	pg_assert_same('unfinished', ws_assist_card_state(array('status' => 'done', 'outcome' => 'partial'), 3));
	pg_assert_same('unfinished', ws_assist_card_state(array('status' => 'stopped', 'outcome' => ''), 3), 'a run cancelled under it');
	pg_assert_same('done', ws_assist_card_state(array('status' => 'done', 'outcome' => 'changed'), 3));
	pg_assert_same('done', ws_assist_card_state(array('status' => 'done', 'outcome' => 'nothing'), 3), 'records looked at, nothing to change');
	pg_assert_same('empty', ws_assist_card_state(array('status' => 'done', 'outcome' => 'nothing'), 0), 'nothing to look at');

	pg_assert_same(array('label' => 'Working', 'tone' => 'blue'), ws_assist_card_pill('working', '', array()));
	pg_assert_same(array('label' => '3 proposals · 1 question', 'tone' => 'amber'), ws_assist_card_pill('waiting', '', array('pending' => 3, 'questions' => 1)));
	pg_assert_same(array('label' => '1 proposal', 'tone' => 'amber'), ws_assist_card_pill('waiting', '', array('pending' => 1, 'questions' => 0)));
	pg_assert_same(array('label' => '5 changes applied', 'tone' => 'teal'), ws_assist_card_pill('done', 'changed', array('applied' => 5)));
	pg_assert_same(array('label' => 'Undone', 'tone' => 'gray'), ws_assist_card_pill('done', 'changed', array('applied' => 0, 'undone' => 2)), 'every applied change was put back');
	pg_assert_same(array('label' => '1 change applied · 1 undone', 'tone' => 'gray'), ws_assist_card_pill('done', 'changed', array('applied' => 1, 'undone' => 1)), 'a publication taken back, its draft stays');
	pg_assert_same(array('label' => 'Made', 'tone' => 'teal'), ws_assist_card_pill('done', 'changed', array('applied' => 0), true), 'a job that only made things');
	pg_assert_same(array('label' => 'Rejected', 'tone' => 'rose'), ws_assist_card_pill('done', 'rejected', array()));
	pg_assert_same(array('label' => 'Nothing to do', 'tone' => 'gray'), ws_assist_card_pill('done', 'nothing', array()));
	pg_assert_same(array('label' => 'Has a question', 'tone' => 'violet'), ws_assist_card_pill('done', 'question', array()));
	pg_assert_same(array('label' => 'Left unfinished', 'tone' => 'amber'), ws_assist_card_pill('unfinished', 'partial', array()));
	pg_assert_same(array('label' => 'Failed', 'tone' => 'rose'), ws_assist_card_pill('failed', 'failed', array()));
}

// A box without a name of its own; a duty of the Site keeper goes by its own.
function test_workspace_flow_assist_card_title()
{
	$title = function ($config, $actor) {
		$job = workspace_flow_assist_card_test_job(array('config' => json_encode($config), 'actor_id' => $actor));

		return ws_assist_card_data($job, workspace_flow_assist_card_test_items(array(array('running'))), array(), array(), workspace_flow_assist_card_test_reader(), 2000)['title'];
	};

	pg_assert_same('Follow the orders', $title(array('box_title' => '', 'flow_name' => 'Follow the orders'), PG_SITE_KEEPER_ID));
	pg_assert_same(lang('Complete with an assistant'), $title(array('box_title' => '', 'flow_name' => 'Follow the orders'), 3));
	pg_assert_same(lang('Complete with an assistant'), $title(array(), PG_SITE_KEEPER_ID));
	pg_assert_same('Blog upkeep', $title(array('box_title' => 'Blog upkeep', 'flow_name' => 'Daily upkeep'), 3));
}

// A record the reader could not open goes by "A record", without what was
// asked, noted, proposed and checked of it; the others stay as they are.
function test_workspace_flow_assist_card_records_not_the_readers()
{
	$items = workspace_flow_assist_card_test_items(array(array('proposed'), array('question'), array('proposed')));
	$changes = array();
	$entries = array();

	foreach ($items as $n => $item) {
		$items[$n] = array('title' => 'Title-' . $n, 'question' => json_encode(array('text' => 'Ask-' . $n, 'choices' => array('Pick-' . $n))), 'note' => 'Note-' . $n) + $item;

		if ((string) $item['status'] === 'proposed') {
			$changes[] = array('id' => 40 + $n, 'record_type' => $item['record_type'], 'record_id' => $item['record_id'], 'status' => 'pending', 'error' => '');
			$entries[40 + $n] = array('id' => 40 + $n, 'type_label' => 'Kind', 'reason' => 'Why-' . $n);
		}
	}

	$job = workspace_flow_assist_card_test_job(array('status' => 'waiting'));
	$closed = array((string) $items[0]['record_type'] => array((int) $items[0]['record_id'], (int) $items[1]['record_id']));
	$html = function ($reader) use ($job, $items, $changes, $entries) {
		return ws_assist_card_html(ws_assist_card_data($job, $items, $changes, $entries, workspace_flow_assist_card_test_reader($reader), 2000));
	};

	$all = $html(array());
	$some = $html(array('closed' => $closed));

	foreach (array('Title-0', 'Why-0', 'Title-1', 'Ask-1', 'Pick-1') as $words) {
		pg_assert_contains($words, $all);
		pg_assert_false(strpos($some, $words) !== false, $words);
	}

	pg_assert_contains(lang('A record'), $some);
	pg_assert_contains('Title-2', $some);
	pg_assert_contains('Why-2', $some);
}

// Working: the progress, the record in hand, a row for each record
// touched, the unchanged ones folded, Stop for who may stop it.
function test_workspace_flow_assist_card_working()
{
	$items = workspace_flow_assist_card_test_items(array(array('applied'), array('proposed'), array('skipped'), array('skipped'), array('nothing'), array('running'), array('queued'), array('queued'), array('queued')));
	list($changes, $entries) = workspace_flow_assist_card_test_changes(array(workspace_flow_assist_card_test_change(1, 'applied', true, 'Erdal'), workspace_flow_assist_card_test_change(2, 'pending')));
	$card = ws_assist_card_data(workspace_flow_assist_card_test_job(), $items, $changes, $entries, workspace_flow_assist_card_test_reader(), 2000);

	pg_assert_same('working', $card['state']);
	pg_assert_same('Blog upkeep', $card['title']);
	pg_assert_same(array('done' => 5, 'total' => 9, 'percent' => 55), $card['progress']);
	pg_assert_same('5 / 9 records · reading Page 6', $card['line']);
	pg_assert_same(array('Page 1', 'Page 2', '1 record', '2 records'), array_column($card['rows'], 'title'));
	pg_assert_same(array('Applied', 'Proposal'), array(($card['rows'][0]['pill']['label']), $card['rows'][1]['pill']['label']));
	pg_assert_same(array('Looked at, up to date', 'Not changed, skipped'), array($card['rows'][2]['line'], $card['rows'][3]['line']));
	pg_assert_same(array(), $card['rows'][1]['buttons'], 'decisions are asked for once the records are done');
	pg_assert_true($card['foot']['stop']);

	$html = ws_assist_card_html($card);
	pg_assert_contains('data-ws-assist="stop"', $html);
	pg_assert_contains('What is done stays. The records left wait for the next run.', $html);
	pg_assert_contains('aria-valuenow="55"', $html);

	$card = ws_assist_card_data(workspace_flow_assist_card_test_job(), $items, $changes, $entries, workspace_flow_assist_card_test_reader(array('told' => true, 'may_stop' => false)), 2000);
	pg_assert_false($card['foot']['stop'], 'Stop only for who may edit the flow or cancel its run');
	pg_assert_false(strpos(ws_assist_card_html($card), 'data-ws-assist="stop"') !== false);

	// One job: what it reads, no bar.
	$single = ws_assist_card_data(workspace_flow_assist_card_test_job(array('mode' => 'single')), workspace_flow_assist_card_test_items(array(array('running'))), array(), array(), workspace_flow_assist_card_test_reader(), 2000);
	pg_assert_same(null, $single['progress']);
	pg_assert_same('Reading Page 1', $single['line']);
}

// Waiting: the sentence, a row for each proposal with See the difference and the
// buttons the reader may use, the question with its choices as text, the
// foot with what the reader may decide and the time left.
function test_workspace_flow_assist_card_waiting()
{
	$statuses = array(array('proposed'), array('proposed'), array('proposed'), array('question', json_encode(array('text' => 'Take it out of search?', 'choices' => array('Take out', 'Add a note'))))) ;

	for ($i = 0; $i < 14; $i++) {
		$statuses[] = array('nothing');
	}

	$statuses[] = array('skipped');
	$statuses[] = array('skipped');
	list($changes, $entries) = workspace_flow_assist_card_test_changes(array(workspace_flow_assist_card_test_change(1, 'pending'), workspace_flow_assist_card_test_change(2, 'pending'), workspace_flow_assist_card_test_change(3, 'pending', false)));
	$entries[103]['can_dismiss'] = true;
	$job = workspace_flow_assist_card_test_job(array('status' => 'waiting', 'decide_until' => 2000 + 23 * 3600 + 1800));
	$card = ws_assist_card_data($job, workspace_flow_assist_card_test_items($statuses), $changes, $entries, workspace_flow_assist_card_test_reader(), 2000);

	pg_assert_same('waiting', $card['state']);
	pg_assert_same('3 proposals · 1 question', $card['pill']['label']);
	pg_assert_same('Looked at 20 records: 3 waiting for a yes, 16 up to date.', $card['line']);
	pg_assert_same(3, count($card['rows']), 'a row a proposal, the unchanged ones in the sentence');
	pg_assert_same(array('diff', 'apply', 'dismiss'), $card['rows'][0]['buttons']);
	pg_assert_same(array('diff', 'dismiss'), $card['rows'][2]['buttons'], 'only what the reader may do');
	pg_assert_same('Page · Shorter meta description', $card['rows'][0]['line']);
	pg_assert_same(array(array('item_id' => 4, 'may_answer' => false, 'closed' => false, 'title' => 'Page 4', 'text' => 'Take it out of search?', 'choices' => array('Take out', 'Add a note'))), $card['questions']);
	pg_assert_same(2, $card['foot']['approve']);
	pg_assert_same(3, $card['foot']['dismiss']);
	pg_assert_same('1 of them wait for another person.', $card['foot']['others']);
	pg_assert_same('23 hours left', $card['foot']['time_left']);
	pg_assert_same('12 minutes left', ws_assist_card_time_left(2000 + 750, 2000));
	pg_assert_same('', ws_assist_card_time_left(1000, 2000), 'past its deadline');

	$html = ws_assist_card_html($card);
	pg_assert_contains('data-ws-assist="apply-all" data-count="2"', $html);
	pg_assert_contains('data-ws-assist="dismiss-all"', $html);
	pg_assert_contains('Choices: Take out · Add a note', $html, 'the choices as plain text, no button');
	pg_assert_contains('data-ws-assist="diff" data-change="101"', $html);
	pg_assert_contains('aria-label="Approve the change to Page 1"', $html);
}

// A yes that a person's own card asks about first asks on the work card too.
function test_workspace_flow_assist_card_yes_carries_its_question()
{
	list($changes, $entries) = workspace_flow_assist_card_test_changes(array(workspace_flow_assist_card_test_change(1, 'pending'), workspace_flow_assist_card_test_change(2, 'pending')));
	$entries[101] += array('status' => 'pending', 'warning' => 'It keeps its number & stays.');
	$entries[102] += array('status' => 'pending', 'warning' => '');
	$card = ws_assist_card_data(workspace_flow_assist_card_test_job(array('status' => 'waiting')), workspace_flow_assist_card_test_items(array(array('proposed'), array('proposed'))), $changes, $entries, workspace_flow_assist_card_test_reader(), 2000);
	$html = ws_assist_card_html($card);

	pg_assert_contains('data-ws-assist="apply" data-change="101" data-asks="It keeps its number &amp; stays."', $html);
	pg_assert_contains('data-ws-assist="apply" data-change="102" title=', $html, 'nothing to ask, no question');
	pg_assert_same(1, substr_count($html, 'data-asks='), 'only the yes asks');

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_assist.js');
	pg_assert_same(2, substr_count($script, 'asksFirst(shown.h, button, shown.node)') + substr_count($script, 'asksFirst(h, button, row)'), 'the row and the drawer');
}

// A reader who may decide none sees each row's state and whom it waits
// for, and no button but See the difference.
function test_workspace_flow_assist_card_reader_decides_none()
{
	list($changes, $entries) = workspace_flow_assist_card_test_changes(array(workspace_flow_assist_card_test_change(1, 'pending', false), workspace_flow_assist_card_test_change(2, 'pending', false)));
	$job = workspace_flow_assist_card_test_job(array('status' => 'waiting', 'decide_until' => 9000));
	$card = ws_assist_card_data($job, workspace_flow_assist_card_test_items(array(array('proposed'), array('proposed'))), $changes, $entries,
		workspace_flow_assist_card_test_reader(array('told' => true, 'sees' => array('page' => false), 'may_stop' => false)), 2000);
	$html = ws_assist_card_html($card);

	pg_assert_same(array('diff'), $card['rows'][0]['buttons']);
	pg_assert_same('Proposal', $card['rows'][0]['pill']['label']);
	pg_assert_same('A record', $card['rows'][0]['title'], 'a record of a kind the reader does not see is not named');
	pg_assert_same('Page', $card['rows'][0]['line'], 'nor are its values');
	pg_assert_same(0, $card['foot']['approve'] + $card['foot']['dismiss']);
	pg_assert_same('Waiting for Ayşe to decide.', $card['foot']['others']);
	pg_assert_false(strpos($html, 'data-ws-assist="apply') !== false);
	pg_assert_false(strpos($html, 'data-ws-assist="dismiss') !== false);
}

// Done: each row with what became of it, the foot's figures, Run record.
function test_workspace_flow_assist_card_done()
{
	list($changes, $entries) = workspace_flow_assist_card_test_changes(array(workspace_flow_assist_card_test_change(1, 'applied', false, 'Erdal'), workspace_flow_assist_card_test_change(2, 'dismissed', false)));
	$changes[1]['error'] = 'Closed unanswered.';
	$statuses = array(array('applied'), array('rejected'), array('left'), array('left'));

	for ($i = 0; $i < 14; $i++) {
		$statuses[] = array('nothing');
	}

	$job = workspace_flow_assist_card_test_job(array('status' => 'done', 'outcome' => 'changed', 'tokens_in' => 18000, 'tokens_out' => 200, 'finished_at' => 1252, 'left_over' => 1));
	$card = ws_assist_card_data($job, workspace_flow_assist_card_test_items($statuses), $changes, $entries, workspace_flow_assist_card_test_reader(array('run_url' => '/pinegrap/workspace_flows.php?flow=3&run=40&box=job')), 2000);

	pg_assert_same('done', $card['state']);
	pg_assert_same('1 change applied', $card['pill']['label']);
	pg_assert_same('Applied · approved by Erdal', $card['rows'][0]['line']);
	pg_assert_same(null, $card['rows'][0]['pill']);
	pg_assert_same(array('label' => 'Dismissed', 'tone' => 'rose'), $card['rows'][1]['pill']);
	pg_assert_same('Closed unanswered.', $card['rows'][1]['line']);
	pg_assert_same(2, count($card['rows']), 'what was left and what is up to date are in the foot');
	pg_assert_same('16 looked at · 14 up to date · ' . ws_assist_card_number(18200) . ' tokens · 4 min 12 s · 3 left for the next run', $card['foot']['stats']);

	$html = ws_assist_card_html($card);
	pg_assert_contains('href="/pinegrap/workspace_flows.php?flow=3&amp;run=40&amp;box=job"', $html);
	pg_assert_contains('Run record', $html);
	pg_assert_same('48 s', ws_assist_card_duration(48));

	// A reader who may not see the run has no link to it.
	$card = ws_assist_card_data($job, workspace_flow_assist_card_test_items($statuses), $changes, $entries, workspace_flow_assist_card_test_reader(), 2000);
	pg_assert_false(strpos(ws_assist_card_html($card), 'Run record') !== false);
}

// Left unfinished and failed: the pill, the reason, the rows so far.
function test_workspace_flow_assist_card_unfinished_and_failed()
{
	$log = ws_assist_log_line(array('t' => 1, 'kind' => 'started', 'values' => array(), 'tokens' => 0, 'item' => 0))
		. ws_assist_log_line(array('t' => 2, 'kind' => 'stopped', 'values' => array('why' => 'person', 'left' => 3, 'by' => 7), 'tokens' => 0, 'item' => 0));
	list($changes, $entries) = workspace_flow_assist_card_test_changes(array(workspace_flow_assist_card_test_change(1, 'dismissed', false)));
	$job = workspace_flow_assist_card_test_job(array('status' => 'done', 'outcome' => 'partial', 'log' => $log, 'finished_at' => 1010));
	$card = ws_assist_card_data($job, workspace_flow_assist_card_test_items(array(array('rejected'), array('left'), array('left'), array('left'))), $changes, $entries,
		workspace_flow_assist_card_test_reader(array('stopped_by' => 'Erdal')), 2000);

	pg_assert_same('unfinished', $card['state']);
	pg_assert_same(array('label' => 'Left unfinished', 'tone' => 'amber'), $card['pill']);
	pg_assert_same('Stopped by Erdal.', $card['line']);
	pg_assert_same(array('Page 1'), array_column($card['rows'], 'title'));
	pg_assert_contains('3 left for the next run', $card['foot']['stats']);

	foreach (array('time' => 'The job\'s time ran out.', 'changes' => 'The job reached its limit of changes.', 'tokens' => 'The assistant\'s tokens ran out.', 'run' => 'The run was cancelled.') as $why => $said) {
		pg_assert_same($said, ws_assist_card_stop_reason(array(array('kind' => 'stopped', 'values' => array('why' => $why))), ''), $why);
	}

	$failed = ws_assist_card_data(workspace_flow_assist_card_test_job(array('status' => 'failed', 'outcome' => 'failed', 'error' => 'The assistant could not be reached.')),
		workspace_flow_assist_card_test_items(array(array('failed'))), array(), array(), workspace_flow_assist_card_test_reader(), 2000);

	pg_assert_same('failed', $failed['state']);
	pg_assert_same('The assistant could not be reached.', $failed['line']);
	pg_assert_same(array('label' => 'Failed', 'tone' => 'rose'), $failed['rows'][0]['pill']);
}

// A job with nothing to look at: the head and one sentence.
function test_workspace_flow_assist_card_nothing_to_do()
{
	$job = workspace_flow_assist_card_test_job(array('status' => 'done', 'outcome' => 'nothing', 'finished_at' => 1000));
	$card = ws_assist_card_data($job, array(), array(), array(), workspace_flow_assist_card_test_reader(), 2000);
	$html = ws_assist_card_html($card);

	pg_assert_same('empty', $card['state']);
	pg_assert_same(array('label' => 'Nothing to do', 'tone' => 'gray'), $card['pill']);
	pg_assert_same('There was nothing to look at in this run.', $card['line']);
	pg_assert_same(array(), $card['rows']);
	pg_assert_false(strpos($html, 'ws-assist-rows') !== false);
	pg_assert_false(strpos($html, 'ws-assist-stats') !== false, 'no figures');

	// One job says what the assistant answered.
	$single = ws_assist_card_data(workspace_flow_assist_card_test_job(array('mode' => 'single', 'status' => 'done', 'outcome' => 'nothing', 'summary' => 'All posts are current. Nothing to change. More.')),
		array(), array(), array(), workspace_flow_assist_card_test_reader(), 2000);
	pg_assert_same('All posts are current. Nothing to change.', $single['line']);
}

// A run of the Site keeper that had no room left to check every address says how many, whatever came of it.
function test_workspace_flow_assist_card_says_what_was_not_checked()
{
	$line = function ($more) {
		return ws_assist_card_data(workspace_flow_assist_card_test_job(array('mode' => 'single', 'status' => 'done', 'outcome' => 'nothing', 'summary' => 'All posts are current.') + $more),
			array(), array(), array(), workspace_flow_assist_card_test_reader(), 2000)['line'];
	};
	$said = 'Addresses not checked, as this run had no room left for them: 2. Nothing of them was used.';

	pg_assert_contains($said, $line(array('config' => json_encode(array('no_room' => array('https://a.example/1', 'https://a.example/2'))))));
	pg_assert_same('All posts are current.', $line(array()));
}

// What comes from records and the assistant is escaped.
function test_workspace_flow_assist_card_escapes()
{
	$items = workspace_flow_assist_card_test_items(array(array('question', json_encode(array('text' => '<img src=x onerror=1>', 'choices' => array('<b>')))))) ;
	$items[0]['title'] = '<script>alert(1)</script>';
	$job = workspace_flow_assist_card_test_job(array('status' => 'waiting', 'config' => json_encode(array('box_title' => '"><i>'))));
	$html = ws_assist_card_html(ws_assist_card_data($job, $items, array(), array(), workspace_flow_assist_card_test_reader(), 2000));

	pg_assert_false(strpos($html, '<script>') !== false);
	pg_assert_false(strpos($html, '<img') !== false);
	pg_assert_false(strpos($html, '<b>') !== false);
	pg_assert_false(strpos($html, '"><i>') !== false);
	pg_assert_contains('&lt;script&gt;', $html);
}

// A change none of the job's items stands for has a row of its own, so
// "Approve all" never decides one the card does not name.
function test_workspace_flow_assist_card_names_all_that_waits()
{
	$items = workspace_flow_assist_card_test_items(array(array('applied'), array('running'), array('nothing')));
	list($changes, $entries) = workspace_flow_assist_card_test_changes(array(workspace_flow_assist_card_test_change(1, 'applied'), workspace_flow_assist_card_test_change(2, 'pending')));
	$publish = array('id' => 300, 'record_type' => 'page_publish', 'record_id' => 7, 'status' => 'pending', 'error' => '', 'title' => 'Peppers in a pot', 'address' => '/peppers-in-a-pot',
		'fields' => json_encode(array(array('name' => 'published', 'from' => false, 'to' => true))));
	$changes[] = $publish;
	$entries[300] = array('id' => 300, 'type_label' => 'Publish a draft', 'reason' => 'It is ready', 'can_apply' => true, 'can_dismiss' => true);
	$changes[1]['title'] = 'Page 2';

	pg_assert_same(array(102, 300), array_column(ws_assist_card_unlisted($items, $changes), 'id'), 'one left in hand by a stopped job, one without an item');

	$reader = workspace_flow_assist_card_test_reader(array('sees' => array('page' => true, 'page_publish' => true)));
	$card = ws_assist_card_data(workspace_flow_assist_card_test_job(array('status' => 'waiting')), $items, $changes, $entries, $reader, 2000);

	pg_assert_same(array('Page 1', 'Page 2', 'Peppers in a pot'), array_column($card['rows'], 'title'));
	pg_assert_same('Approving puts it on the site. · /peppers-in-a-pot · Publish a draft · It is ready', $card['rows'][2]['line']);
	pg_assert_same(array('diff', 'apply', 'dismiss'), $card['rows'][2]['buttons']);

	$listed = array_filter($card['rows'], function ($row) {
		return in_array('apply', $row['buttons'], true);
	});
	pg_assert_same($card['foot']['approve'], count($listed), 'a row for each change Approve all takes');

	// While it works the record in hand has no row yet.
	$card = ws_assist_card_data(workspace_flow_assist_card_test_job(), $items, $changes, $entries, $reader, 2000);
	pg_assert_false(in_array('Page 2', array_column($card['rows'], 'title'), true));

	// A stopped job's proposal is still decided on its card.
	$card = ws_assist_card_data(workspace_flow_assist_card_test_job(array('status' => 'stopped')), $items, $changes, $entries, $reader, 2000);
	pg_assert_same(array('diff', 'apply', 'dismiss'), $card['rows'][1]['buttons']);

	// One the reader may not open is listed without its name and address.
	$card = ws_assist_card_data(workspace_flow_assist_card_test_job(array('status' => 'waiting')), $items, $changes, $entries, array('closed' => array('page_publish' => array(7))) + $reader, 2000);
	pg_assert_same(array('A record', 'Publish a draft'), array($card['rows'][2]['title'], $card['rows'][2]['line']));
}

// What a yes puts on the site is said on the row.
function test_workspace_flow_assist_card_says_what_goes_on_the_site()
{
	$change = function ($type, $name, $to) {
		return array('record_type' => $type, 'fields' => json_encode(array(array('name' => $name, 'from' => null, 'to' => $to))));
	};

	pg_assert_same('Approving puts it on the site.', ws_assist_card_goes_live($change('page_publish', 'published', true)));
	pg_assert_same('', ws_assist_card_goes_live($change('page_publish', 'published', false)));
	pg_assert_same('Once made, it is put on the site too, or waits here for a second yes.', ws_assist_card_goes_live($change('page_new', 'publish', true)));
	pg_assert_same('', ws_assist_card_goes_live($change('page_new', 'publish', false)));
	pg_assert_same('', ws_assist_card_goes_live(array('record_type' => 'page', 'fields' => '')));
}

// Approve all decides the changes the card listed as it was pressed.
function test_workspace_flow_assist_card_approve_all_takes_what_was_listed()
{
	pg_assert_same(array(4, 6), ws_assist_decide_all_listed(array(4, 5, 6), '4,6,9'));
	pg_assert_same(array(), ws_assist_decide_all_listed(array(4, 5), ''));
	pg_assert_same(array(4, 5), ws_assist_decide_all_listed(array(4, 5), null), 'a page opened before the update sends none');
	pg_assert_contains('ws_assist_decide_all_listed(', workspace_flow_assist_card_test_source('ws_assist_decide_all'));
	pg_assert_contains("listed: listed", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_assist.js'));
}

// Approve all and Dismiss all decide one by one through the change routes,
// each with its own check: what the reader may not decide is left, and
// said.
function test_workspace_flow_assist_card_decide_all()
{
	$decided = array();
	$counts = ws_assist_decide_each(array(1, 2, 3, 4, 5), function ($id) {
		return in_array($id, array(1, 3, 4), true);
	}, function ($id) use (&$decided) {
		$decided[] = $id;

		return $id !== 4;
	});

	pg_assert_same(array(1, 3, 4), $decided, 'only what the check lets through is decided');
	pg_assert_same(array('done' => 2, 'waiting' => 0, 'left' => 2, 'failed' => 1, 'nothing' => 0, 'writing' => 0, 'refused' => 0), $counts);
	pg_assert_same('2 changes applied. 1 could not be applied: the record changed meanwhile. 2 left for others to decide.', ws_assist_decide_all_text(true, 2, 2, 1));
	pg_assert_same('1 change dismissed.', ws_assist_decide_all_text(false, 1, 0, 0));

	// An approval that only waits for the other deciders is counted apart
	// and never as applied.
	$waits = ws_assist_decide_each(array(1, 2, 3), function ($id) {
		return true;
	}, function ($id) {
		return ($id === 3) ? true : 'waiting';
	});

	pg_assert_same(array('done' => 1, 'waiting' => 2, 'left' => 0, 'failed' => 0, 'nothing' => 0, 'writing' => 0, 'refused' => 0), $waits);
	pg_assert_same('2 approved, waiting for the other deciders.', ws_assist_decide_all_text(true, 0, 0, 0, 2), 'nothing applied is not said');
	pg_assert_same('1 change applied. 2 approved, waiting for the other deciders.', ws_assist_decide_all_text(true, 1, 0, 0, 2));
	pg_assert_same('0 changes applied.', ws_assist_decide_all_text(true, 0, 0, 0, 0));
	pg_assert_contains("ws_change_apply(\$viewer, \$id)", workspace_flow_assist_card_test_source('ws_assist_decide_all'));
	pg_assert_contains('answer.waiting', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_assist.js'), 'the toast is a warning while approvals wait');

	$all = workspace_flow_assist_card_test_source('ws_assist_decide_all');
	pg_assert_contains('ws_change_apply_check($viewer, $id)', $all, 'today\'s check, never weaker');
	pg_assert_contains('ws_change_apply($viewer, $id)', $all);
	pg_assert_contains('ws_change_dismiss_check($viewer, $id)', $all);
	pg_assert_contains('ws_change_dismiss($viewer, $id)', $all);
	pg_assert_contains("AND status = 'pending'", $all, 'the job\'s pending changes only');
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', $all);
	pg_assert_contains("case 'ws_assist_decide_all':", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
	pg_assert_contains('\'waiting\' => $result[\'waiting\']', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), 'the answer carries the waiting count to the toast');
	pg_assert_true(isset(pg_panel_actions()['ws_assist_decide_all']));
	pg_assert_true(isset(pg_panel_actions()['ws_assist_stop']));
}

// Stop leaves the records not handed over for the next run and keeps what
// is done: the record in hand finishes, a question or a proposal stays.
function test_workspace_flow_assist_card_stop_keeps_what_is_done()
{
	$stop = workspace_flow_assist_card_test_source('ws_assist_job_stop');
	pg_assert_contains("SET status = 'left' WHERE job_id = '\" . (int) \$job['id'] . \"' AND status = 'queued'", $stop, 'only the queued records');
	pg_assert_contains("'by' => (int) \$by", $stop, 'who stopped it is kept');
	pg_assert_contains("status IN ('question', 'proposed')", workspace_flow_assist_card_test_source('ws_assist_item_done'), 'the record in hand keeps what it got');

	$card = workspace_flow_assist_card_test_source('ws_assist_card_stop');
	pg_assert_contains("ws_assist_card_reader(\$viewer, \$job)['may_stop']", workspace_flow_assist_card_test_source('ws_assist_card_stop_check'));
	pg_assert_contains('ws_assist_card_stop_check($viewer, $job)', $card);
	pg_assert_contains("ws_assist_job_stop(\$job, 'person', (int) \$viewer['id'])", $card);
	pg_assert_contains('ws_flow_run_cancel_allowed($access', workspace_flow_assist_card_test_source('ws_assist_card_reader'), 'who may cancel the run, or edit the flow');

	// Stopped with a change applied: the job ended on it, the rows stay.
	list($changes, $entries) = workspace_flow_assist_card_test_changes(array(workspace_flow_assist_card_test_change(1, 'applied', false, 'Erdal')));
	$job = workspace_flow_assist_card_test_job(array('status' => 'done', 'outcome' => 'changed', 'finished_at' => 1100));
	$card = ws_assist_card_data($job, workspace_flow_assist_card_test_items(array(array('applied'), array('left'), array('left'))), $changes, $entries, workspace_flow_assist_card_test_reader(), 2000);

	pg_assert_same('done', $card['state']);
	pg_assert_same('Applied · approved by Erdal', $card['rows'][0]['line']);
	pg_assert_contains('2 left for the next run', $card['foot']['stats']);
}

// A made file that was not saved: the card says why in every state it can end
// in, and says nothing of another refusal.
function test_workspace_flow_assist_card_says_why_a_file_was_not_saved()
{
	$log = function ($values) {
		return ws_assist_log_line(array('t' => 1, 'kind' => 'refused', 'values' => $values, 'tokens' => 0, 'item' => 0));
	};
	$line = function ($job, $items = array()) {
		return ws_assist_card_data(workspace_flow_assist_card_test_job($job + array('finished_at' => 1010)), workspace_flow_assist_card_test_items($items), array(), array(), workspace_flow_assist_card_test_reader(), 2000)['line'];
	};
	$public = $log(array('tool' => 'made_folder', 'action' => 'create', 'why' => 'public'));
	$right = $log(array('tool' => 'made_folder', 'action' => 'create', 'why' => 'right'));

	foreach (array(array('done', 'nothing', array()), array('done', 'nothing', array(array('nothing'))), array('done', 'partial', array(array('left'))), array('failed', 'failed', array()), array('waiting', '', array(array('nothing')))) as $end) {
		$job = array('status' => $end[0], 'outcome' => $end[1]);
		pg_assert_contains('any visitor may open the folder now.', $line($job + array('log' => $public), $end[2]), json_encode($end));
		pg_assert_contains('may not add files to the folder.', $line($job + array('log' => $right), $end[2]), json_encode($end));
		pg_assert_false(strpos($line($job + array('log' => $log(array('tool' => 'draw_picture', 'action' => 'create'))), $end[2]), 'was not saved'));
	}
}

// The box's values: every declared one, the items a For each box walks, the
// texts within the runner's limits, the card's message.
function test_workspace_flow_assist_card_outputs()
{
	$items = array();

	for ($i = 1; $i <= 70; $i++) {
		$items[] = array('title' => str_repeat('ş', 200) . $i, 'record_type' => 'form', 'record_id' => $i, 'url' => '/blog/post-' . $i, 'state' => ($i % 3) ? 'applied' : 'nothing', 'question' => str_repeat('q', 400));
	}

	$job = array('mode' => 'list', 'applied' => 47, 'proposed' => 47, 'rejected' => 0, 'looked' => 70, 'skipped' => 0, 'left_over' => 3, 'tokens_in' => 10, 'tokens_out' => 5,
		'started_at' => 100, 'finished_at' => 352, 'summary' => '', 'error' => '', 'message_id' => 812);
	$data = ws_assist_result_data($job, $items);

	pg_assert_same(array_column(ws_step_assist_outputs(), 'key'), array_keys($data));
	pg_assert_same(812, $data['card'], 'the work card');
	pg_assert_same(252, $data['duration']);

	$walk = ws_flow_loop_items($data['items']);
	pg_assert_true($walk['ok'], 'a For each box walks the items');
	pg_assert_true(count($walk['items']) <= WS_FLOW_LOOP_ITEMS_MAX);
	pg_assert_same(array('title', 'action', 'record_type', 'record_id', 'url', 'state'), array_keys($walk['items'][0]));

	foreach (array('report', 'titles', 'questions', 'items') as $key) {
		pg_assert_true(strlen($data[$key]) <= WS_FLOW_LOOP_LIST_BYTES, $key . ' within 16 KB');
	}

	pg_assert_true(mb_check_encoding($data['report'], 'UTF-8'), 'cut on a character');
}

// The card is the job's one message: posted at the start, its proposals
// under it, no answer or failure posted for the job, drawn for each reader
// and read again as the job moves.
function test_workspace_flow_assist_card_wiring()
{
	$start = workspace_flow_assist_card_test_source('ws_assist_job_start');
	$begin = workspace_flow_assist_card_test_source('ws_assist_job_begin');
	pg_assert_contains('ws_assist_card_post(ws_assist_job($job_id), $channel, $config) > 0', $begin);
	pg_assert_true(strpos($begin, 'if (!$quiet && !$card())') < strpos($begin, 'ws_assist_list_start('), 'posted before the list is written');
	pg_assert_true(strpos($begin, 'ws_assist_list_start(') < strpos($begin, 'if ($quiet && !$card())'), 'a quiet list posts it once a record is found');
	pg_assert_contains("'box_title'", $start);
	pg_assert_contains("'flow_name'", $start);

	$deliver = workspace_flow_assist_card_test_source('ws_ai_deliver');
	pg_assert_true(strpos($deliver, 'ws_assist_deliver(') < strpos($deliver, 'ws_talk_answer_send('), 'no answer is posted for a job');
	pg_assert_contains('ws_changes_store($row, $card, $rows);', workspace_flow_assist_card_test_source('ws_assist_deliver'), 'proposals under the card');
	pg_assert_contains("\$writer = (!\$job && (", workspace_flow_assist_card_test_source('ws_ai_finish_fail'), 'no failure post for a job');
	pg_assert_contains("\$job = ((int) (\$row['assist_job_id'] ?? 0) > 0);", workspace_flow_assist_card_test_source('ws_ai_finish_fail'));
	pg_assert_contains("'feedback'    => (\$deleted || isset(\$extra['assist'][\$id])) ? null", pg_test_function_source('ws_message_payload'), 'no Right or Wrong under a card');

	pg_assert_contains("ws_assist_card_touch((int) \$job_id, in_array((string) \$kind, array('record_read', 'skipped', 'memory_read', 'looked'), true));", workspace_flow_assist_card_test_source('ws_assist_log'), 'each step draws the card again');
	pg_assert_contains('ws_assist_card_touch((int) $job[\'id\'], true);', workspace_flow_assist_card_test_source('ws_assist_job_advance'), 'and the record taken up');

	$payloads = workspace_flow_assist_card_test_source('ws_message_payloads');
	pg_assert_contains("ws_assist_cards_map(\$viewer, \$ids, \$extra['changes'])", $payloads);
	$payload = workspace_flow_assist_card_test_source('ws_message_payload');
	pg_assert_contains("isset(\$extra['assist'][\$id])) ? array()", $payload, 'its proposals are drawn on the card, not under it');

	pg_assert_contains('ws_assist_card_writer(', workspace_flow_assist_card_test_source('ws_assist_card_post'));
	$post = workspace_flow_assist_card_test_source('ws_assist_card_writer');
	pg_assert_contains('ws_model_running($model);', $post, 'a model assistant writes through its own application');
	pg_assert_contains('ws_assistant_writer(ws_ai_owner()', $post);

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_contains('window.PGWsAssist.node(message, self, featureHelpers())', $js);
	pg_assert_contains('message.flow_run || message.assist', $js, 'never folded as a plain application line');
	pg_assert_contains('assets/js/workspace_assist.js', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/asset_lists/js/workspace.txt'));

	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_assist.js');
	pg_assert_contains("'ws_ai_change_apply'", $card, 'a row\'s approve is today\'s route');
	pg_assert_contains("'ws_ai_change_dismiss'", $card);
	pg_assert_contains("'ws_assist_diff'", $card, 'See the difference opens the proposal\'s drawer');
}

// A job its run left (the run was cancelled while proposals waited) keeps
// those proposals decidable on its card: the card said "Left unfinished"
// with the rows and no way to decide them.
function test_workspace_flow_assist_card_run_ended_keeps_proposals_decidable()
{
	list($change, $entry) = workspace_flow_assist_card_test_change(1, 'pending');
	$job = workspace_flow_assist_card_test_job(array('status' => 'stopped', 'log' => ws_assist_log_line(array('t' => 1, 'kind' => 'stopped', 'values' => array('why' => 'run'), 'tokens' => 0, 'item' => 0))));
	$card = ws_assist_card_data($job, workspace_flow_assist_card_test_items(array(array('proposed'))), array($change), array(101 => $entry), workspace_flow_assist_card_test_reader(), 2000);

	pg_assert_same('unfinished', $card['state']);
	pg_assert_same('The run was cancelled.', $card['line']);
	pg_assert_same(array('diff', 'apply', 'dismiss'), $card['rows'][0]['buttons']);

	// While the job works a proposal is only shown.
	$working = ws_assist_card_data(workspace_flow_assist_card_test_job(), workspace_flow_assist_card_test_items(array(array('proposed'))), array($change), array(101 => $entry), workspace_flow_assist_card_test_reader(), 2000);
	pg_assert_same(array(), $working['rows'][0]['buttons']);
}

function test_workspace_flow_assist_card_a_new_record_goes_by_its_title()
{
	$fields = array(
		array('name' => 'form', 'label' => 'Collection', 'to' => 'News'),
		array('name' => 'answers', 'label' => 'Section', 'to' => 'Science'),
		array('name' => 'answers', 'label' => 'Headline', 'to' => 'A new rose'),
	);

	pg_assert_same('A new rose', ws_assist_card_new_name($fields, 'answers', array('Headline')));
	pg_assert_same('Science', ws_assist_card_new_name($fields, 'answers', array()), 'a form without a title field');
	pg_assert_same('Science', ws_assist_card_new_name(array_slice($fields, 0, 2), 'answers', array('Headline')), 'a title its reader is not shown');
	pg_assert_same('', ws_assist_card_new_name($fields, 'title', array()));
	pg_assert_same(array(), ws_assist_card_title_labels(array('record_type' => 'product_new', 'fields' => '')));
}
