<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the trial of the flow box "Complete with an assistant"
 * (includes/workspace/assist_trial.php): every tool of a job is held by the
 * trial, a trial writes and sends nothing, its proposals are refused on
 * every path a proposal is applied by, the next three records, the cost
 * line, the arrow it would leave by and each record's row. The parts that
 * run queries are read from the source.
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
function workspace_flow_assist_trial_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// The code of one case of ws_assist_tool_run(): up to the next case.
function workspace_flow_assist_trial_test_case($name)
{
	$source = workspace_flow_assist_trial_test_source('ws_assist_tool_run');
	$at = strpos($source, "case '" . $name . "':");

	if ($at === false) {
		return '';
	}

	$next = strpos($source, 'case \'', $at + 6);

	return substr($source, $at, ($next === false) ? strlen($source) : $next - $at);
}

function test_workspace_flow_assist_trial_walks_every_tool()
{
	// Every tool a job can be given, with every kind of change offered.
	$changes = array('page' => array('update'), 'page_text' => array('update'), 'translation' => array('update'),
		'form_new' => array('create'), 'record_new' => array('create'), 'page_new' => array('create'), 'blog' => array('update'));
	$names = array_map(function ($tool) {
		return $tool['function']['name'];
	}, ws_assist_tools(array('page', 'blog'), $changes));

	pg_assert_same(array(), ws_assist_trial_unheld($names), 'every tool a job is given is held by the trial');

	// And every tool the job runs, whether the site offers it here or not.
	preg_match_all("~case '([a-z_]+)':~", workspace_flow_assist_trial_test_source('ws_assist_tool_run'), $cases);
	pg_assert_true(count($cases[1]) >= 10, 'the tools of ws_assist_tool_run() are read');
	pg_assert_same(array(), ws_assist_trial_unheld($cases[1]), 'every tool ws_assist_tool_run() runs is held by the trial');

	// A tool added later that the trial does not know fails the walk.
	pg_assert_same(array('send_mail'), ws_assist_trial_unheld(array('read_record', 'send_mail')), 'an unknown tool is named');
}

function test_workspace_flow_assist_trial_one_guard_for_writing_tools()
{
	$kinds = ws_assist_trial_tool_kinds();

	// The one guard: every proposal ends in propose_change, which keeps it
	// as a trial proposal.
	pg_assert_contains('ws_assist_trial_propose(', workspace_flow_assist_trial_test_case('propose_change'), 'propose_change holds a trial');

	$ends = array(
		'write_translation' => workspace_flow_assist_trial_test_case('write_translation'),
		'propose_page_text' => workspace_flow_assist_trial_test_case('propose_page_text'),
		'propose_rhythm'    => workspace_flow_assist_trial_test_case('propose_rhythm'),
		'propose_form'      => workspace_flow_assist_trial_test_source('ws_assist_fn_tool_run'),
		'propose_record'    => workspace_flow_assist_trial_test_source('ws_assist_rn_tool_run'),
		'mark_checks'       => workspace_flow_assist_trial_test_source('ws_assist_rn_tool_run'),
		'propose_page'      => workspace_flow_assist_trial_test_source('ws_assist_pn_tool_run'),
		'propose_task'      => workspace_flow_assist_trial_test_source('ws_assist_work_change'),
		'add_task_note'     => workspace_flow_assist_trial_test_source('ws_assist_work_change'),
	);

	foreach ($kinds as $name => $kind) {
		// A page tool writes the answer's list, which a trial keeps nothing of.
		if (isset(ws_assist_design_tool_kinds()[$name])) {
			$keep = workspace_flow_assist_trial_test_source('ws_assist_design_store');
			pg_assert_true(strpos($keep, "empty(\$job['trial'])") < strpos($keep, 'pg_design_ai_store_proposals('), $name . ' is kept by no trial');
			continue;
		}

		if (($kind === 'propose') && ($name !== 'propose_change')) {
			pg_assert_true(isset($ends[$name]), $name . ' is a known writing tool');
			pg_assert_contains("'propose_change'", $ends[$name], $name . ' ends in propose_change');
		}

		// A tool that sends or writes on its own counts and returns at its case.
		if (in_array($name, array('draw_picture', 'draw_canvas', 'edit_canvas', 'draw_3d', 'write_document'), true)) {
			pg_assert_contains('ws_assist_trial_held(', workspace_flow_assist_trial_test_source('ws_assist_making_run'), $name . ' is held where it is made');
		} elseif (in_array($name, array('make_live_page', 'edit_live_page'), true)) {
			pg_assert_contains('ws_assist_trial_held(', workspace_flow_assist_trial_test_source(($name === 'edit_live_page') ? 'ws_assist_live_edit' : 'ws_assist_live_run'), $name . ' is held where it is made');
		} elseif (in_array($name, array('draft_post', 'propose_scheduled_action'), true)) {
			pg_assert_contains('ws_assist_trial_held(', workspace_flow_assist_trial_test_source(($name === 'draft_post') ? 'ws_assist_work_post' : 'ws_assist_work_schedule'), $name . ' is held where it is made');
		} elseif ($name === 'propose_bulk_change') {
			pg_assert_contains('ws_assist_trial_held(', workspace_flow_assist_trial_test_source('ws_assist_bulk_run'), $name . ' is held where it is made');
		} elseif ($kind === 'send') {
			pg_assert_contains('ws_assist_trial_held(', workspace_flow_assist_trial_test_case($name), $name . ' is held at its own case');
		}
	}
}

function test_workspace_flow_assist_trial_writes_nothing()
{
	// The trial's own functions never write a record, send or post.
	$writes = array('ws_change_apply(', 'ws_change_write', 'ws_changes_store(', 'ws_assist_notes_write(', 'ws_assist_card_post(', 'ws_message_post', 'ws_post_message', 'pg_mail', 'ws_memory_save(');

	foreach (get_defined_functions()['user'] as $function) {
		if (strpos($function, 'ws_assist_trial_') !== 0) {
			continue;
		}

		$source = workspace_flow_assist_trial_test_source($function);

		foreach ($writes as $write) {
			pg_assert_false(strpos($source, $write) !== false, $function . ' does not call ' . $write);
		}
	}

	// A proposal is kept under the trial's job, never pending.
	$keep = workspace_flow_assist_trial_test_source('ws_assist_trial_keep');
	pg_assert_contains("'stale'", $keep, 'kept in a state no decision takes');
	pg_assert_false(strpos($keep, "'pending'") !== false, 'never pending');

	// A trial proposal is never waited for, applied at once or counted applied.
	$counts = ws_assist_counts(array(array('status' => 'proposed')), array(array('status' => 'stale')));
	pg_assert_same(0, $counts['pending'], 'the job does not wait for a trial proposal');
	pg_assert_same(0, $counts['applied'], 'nothing applied');
	pg_assert_contains("'pending'", workspace_flow_assist_trial_test_source('ws_assist_apply_at_once'), 'only a pending change is applied at once');

	// The trial's job belongs to no run and no box, so no run, cursor or
	// look of the real box reads it.
	$start = workspace_flow_assist_trial_test_source('ws_assist_trial_start');
	pg_assert_contains('ws_assist_trial_node(', $start, 'the job keeps a node of its own');
	pg_assert_same('~12', ws_assist_trial_node(12), 'a trial job\'s node');
}

function test_workspace_flow_assist_trial_refused_on_every_path()
{
	pg_assert_true(ws_assist_trial_refusal(array('assist_job_id' => 4), array('id' => 4, 'trial' => 1)) !== '', 'a trial proposal is refused');
	pg_assert_same('', ws_assist_trial_refusal(array('assist_job_id' => 5), array('id' => 5, 'trial' => 0)), 'a proposal of a real run is not');
	pg_assert_same('', ws_assist_trial_refusal(array('assist_job_id' => 0), array('trial' => 1)), 'nor one of no job');

	// The drawer shows it as a trial's, with no button to decide it.
	$context = workspace_flow_assist_trial_test_source('ws_assist_diff_context');
	pg_assert_contains('ws_assist_trial_is($job)', $context, 'the drawer knows a trial');
	pg_assert_contains("\$change['status'] = 'trial'", $context, 'and says so');

	// The check refuses it before anything else is read of it.
	$check = workspace_flow_assist_trial_test_source('ws_change_apply_check');
	$at = strpos($check, 'ws_assist_trial_refusal(');
	pg_assert_true($at !== false, 'ws_change_apply_check() asks the trial');
	pg_assert_true($at < strpos($check, "\$change['status'] !== 'pending'"), 'before the state of the proposal');

	// The panel's Apply, the API and MCP route, and Approve all go through it.
	pg_assert_contains('ws_change_apply_check(', workspace_flow_assist_trial_test_source('ws_change_apply'), 'the panel\'s Apply');
	pg_assert_contains('ws_change_apply(', workspace_flow_assist_trial_test_source('ws_handle_action'), 'the panel action');
	pg_assert_contains('ws_change_apply_check(', workspace_flow_assist_trial_test_source('ws_api_changes_apply'), 'the API and MCP route');
	pg_assert_contains('ws_change_apply_check(', workspace_flow_assist_trial_test_source('ws_assist_decide_all'), 'Approve all');
}

function test_workspace_flow_assist_trial_next_three()
{
	$ids = range(1, 8);
	$source = array(
		'count' => function ($conditions, $after) use ($ids) {
			return count(array_filter($ids, function ($id) use ($after) { return $id > $after; }));
		},
		'ids'   => function ($conditions, $after, $limit) use ($ids) {
			return array_slice(array_values(array_filter($ids, function ($id) use ($after) { return $id > $after; })), 0, $limit);
		},
	);

	$first = ws_assist_trial_pick($source, array(), 0);
	pg_assert_same(array(1, 2, 3), $first['ids'], 'the first three');
	pg_assert_same(8, $first['count'], 'every record the filters match');
	pg_assert_same(3, $first['next'], 'Next 3 starts after the third');

	$second = ws_assist_trial_pick($source, array(), $first['next']);
	pg_assert_same(array(4, 5, 6), $second['ids'], 'the next three');
	pg_assert_same(4, $second['from'], 'counted from the fourth');

	$third = ws_assist_trial_pick($source, array(), $second['next']);
	pg_assert_same(array(7, 8), $third['ids'], 'the last two');

	$again = ws_assist_trial_pick($source, array(), $third['next']);
	pg_assert_same(array(1, 2, 3), $again['ids'], 'then from the start again');
	pg_assert_true($again['again'], 'said to start again');
}

function test_workspace_flow_assist_trial_cost_and_arrow()
{
	pg_assert_same(3 * WS_ASSIST_TRIAL_TOKENS_RECORD, ws_assist_trial_estimate(array(), 3), 'no job before: the default');
	pg_assert_same(3000, ws_assist_trial_estimate(array(array('tokens' => 4000, 'looked' => 4), array('tokens' => 2000, 'looked' => 2)), 3), 'what a record cost before');
	pg_assert_same(1000, ws_assist_trial_estimate(array(array('tokens' => 900, 'looked' => 0)), 1), 'one job, one record');

	pg_assert_same('changed', ws_assist_trial_leaves(array('proposed' => 2, 'questions' => 1), false, false), 'proposals: once approved, Made changes');
	pg_assert_same('question', ws_assist_trial_leaves(array('proposed' => 0, 'questions' => 1), false, false), 'a question');
	pg_assert_same('partial', ws_assist_trial_leaves(array('proposed' => 0, 'questions' => 0), false, true), 'stopped by a limit');
	pg_assert_same('failed', ws_assist_trial_leaves(array('proposed' => 2, 'questions' => 0), true, false), 'failed');
	pg_assert_same('nothing', ws_assist_trial_leaves(array('proposed' => 0, 'questions' => 0), false, false), 'nothing to do');

	$graph = array(
		'nodes' => array(
			array('id' => 'a', 'kind' => 'assist', 'label' => 'Upkeep'),
			array('id' => 'm', 'kind' => 'email', 'label' => 'Summary'),
			array('id' => 'p', 'kind' => 'post', 'label' => ''),
			array('id' => 'q', 'kind' => 'notify', 'label' => 'Ask'),
			array('id' => 'e', 'kind' => 'end', 'label' => ''),
		),
		'edges' => array(
			array('from' => 'a', 'to' => 'm', 'on' => 'changed'),
			array('from' => 'm', 'to' => 'p', 'on' => 'done'),
			array('from' => 'p', 'to' => 'm', 'on' => 'done'),
			array('from' => 'a', 'to' => 'q', 'on' => 'question'),
			array('from' => 'a', 'to' => 'e', 'on' => 'always'),
		),
	);

	pg_assert_same(array('m', 'p'), array_column(ws_assist_trial_sends($graph, 'a', 'changed'), 'id'), 'the boxes after the arrow that send, once each');
	pg_assert_same(array('q'), array_column(ws_assist_trial_sends($graph, 'a', 'question'), 'id'), 'another arrow');
	pg_assert_same(array(), ws_assist_trial_sends($graph, 'a', 'nothing'), 'an arrow to nothing that sends');
}

function test_workspace_flow_assist_trial_rows()
{
	$items = array(
		array('id' => 1, 'position' => 1, 'record_type' => 'page', 'record_id' => 5, 'title' => 'Winter care', 'status' => 'proposed', 'note' => ''),
		array('id' => 2, 'position' => 2, 'record_type' => 'page', 'record_id' => 6, 'title' => 'Tomatoes', 'status' => 'nothing', 'note' => 'Up to date.'),
		array('id' => 3, 'position' => 3, 'record_type' => 'page', 'record_id' => 7, 'title' => 'Summer sale', 'status' => 'nothing', 'note' => ''),
		array('id' => 4, 'position' => 4, 'record_type' => 'page', 'record_id' => 8, 'title' => 'Old', 'status' => 'skipped', 'note' => ''),
		array('id' => 5, 'position' => 5, 'record_type' => 'page', 'record_id' => 9, 'title' => 'Broken', 'status' => 'failed', 'note' => 'No answer.'),
		array('id' => 6, 'position' => 6, 'record_type' => 'page', 'record_id' => 10, 'title' => 'Late', 'status' => 'left', 'note' => ''),
	);
	$changes = array(
		array('id' => 40, 'record_type' => 'page', 'record_id' => 5, 'status' => 'stale'),
		array('id' => 41, 'record_type' => 'page_tr', 'record_id' => 5, 'status' => 'stale'),
	);
	$lines = array(
		array('kind' => 'question', 'item' => 3, 'values' => array('text' => 'The sale is over; take it out of search?')),
		array('kind' => 'refused', 'item' => 1, 'values' => array()),
	);
	$rows = ws_assist_trial_rows($items, $changes, $lines, function ($type) {
		return ($type === 'page_tr') ? 'page' : $type;
	});

	pg_assert_same(array('ok', 'skip', 'question', 'skip', 'failed', 'skip'), array_column($rows, 'state'), 'each record\'s state');
	pg_assert_true($rows[5]['text'] !== $rows[1]['text'], 'a record not reached is not said to be up to date');
	pg_assert_same(40, $rows[0]['change'], 'See the difference opens its first proposal');
	pg_assert_contains('2', $rows[0]['text'], 'two proposals');
	pg_assert_contains('take it out of search', $rows[2]['text'], 'the question it would ask');
	pg_assert_contains('No answer.', $rows[4]['text'], 'why it would fail');
	pg_assert_same(1, ws_assist_trial_refused($lines), 'outside its permission');
}

// A new record has no record of its own to stand on: it is one change of the
// record its turn was about, or a row of its own, however many its fields.
function test_workspace_flow_assist_trial_rows_new_records()
{
	$fields = json_encode(array(array('name' => 'form', 'to' => 12), array('name' => 'answers', 'to' => array('Title' => 'Spring fair'))));
	$new = array('id' => 50, 'request_id' => 31, 'record_type' => 'record_new', 'action' => 'create', 'record_id' => 0, 'fields' => $fields);
	$items = array(
		array('id' => 1, 'record_type' => 'page', 'record_id' => 5, 'title' => 'Winter care', 'status' => 'nothing', 'note' => '', 'request_id' => 31),
		array('id' => 2, 'record_type' => 'page', 'record_id' => 6, 'title' => 'Tomatoes', 'status' => 'nothing', 'note' => '', 'request_id' => 32),
	);
	$one = lang(array('string' => 'It would propose {var:1} change{suffix:1}.', 'vars' => 1, 'suffix' => ''));

	$rows = ws_assist_trial_rows($items, array($new), array(), 'strval');
	pg_assert_same(array('ok', 'skip'), array_column($rows, 'state'), 'the record it was made for is not called up to date');
	pg_assert_same(array($one, 50), array($rows[0]['text'], $rows[0]['change']));

	// A job of its own reads no record: its two posts are two rows.
	$rows = ws_assist_trial_rows(array(), array($new, array('id' => 51) + $new), array(), 'strval');
	pg_assert_same(array(array('ok', $one, 50), array('ok', $one, 51)), array_map(function ($row) {
		return array($row['state'], $row['text'], $row['change']);
	}, $rows));
	pg_assert_same((string) ws_change_types()['record_new']['label'], $rows[0]['title']);

	// The job writes an item for what it proposes, for a new one too: record 0.
	$item = array('id' => 3, 'record_type' => 'record_new', 'record_id' => 0, 'title' => 'A record', 'status' => 'proposed', 'note' => '', 'request_id' => 0);
	pg_assert_same($rows, ws_assist_trial_rows(array($item), array($new, array('id' => 51) + $new), array(), 'strval'), 'an item of no record has no row');
	pg_assert_same($rows, ws_assist_trial_rows(array(array('request_id' => 31) + $item), array($new, array('id' => 51) + $new), array(), 'strval'), 'nor takes the new records of its turn');

	$rows = ws_assist_trial_rows(array_merge(array($items[0]), array($item)), array($new), array(), 'strval');
	pg_assert_same(array('Winter care'), array_column($rows, 'title'), 'the records of the list stay');

	$would = array('kind' => 'would', 'item' => 3, 'values' => array('thing' => 'page', 'name' => 'Order summary', 'changed' => 0));
	pg_assert_same(1, count(ws_assist_trial_rows(array($item), array(), array($would), 'strval')), 'what it would make beside it is still told');
}

// What a run would make is told: a row for each, the arrow of a change.
function test_workspace_flow_assist_trial_says_what_it_would_make()
{
	// Every tool that is held for making or sending, but for a question and the notes.
	foreach (ws_assist_trial_tool_kinds() as $name => $kind) {
		pg_assert_same(($kind === 'send') && !in_array($name, array('ask_question', 'note_for_next_time', 'keeper_note', 'name_stuck_cause', 'set_wake'), true), ws_assist_trial_would($name, array()) !== null, $name);
	}

	pg_assert_same(array('thing' => 'page', 'name' => 'Order summary', 'changed' => 0), ws_assist_trial_would('make_live_page', array('html' => '<p>x</p>', 'name' => " Order\n summary ")));
	pg_assert_same(120, mb_strlen(ws_assist_trial_would('write_document', array('title' => str_repeat('ü', 300)))['name']));
	pg_assert_same('', ws_assist_trial_would('write_document', array('title' => array('x')))['name']);

	$line = function ($name, $args, $item = 0) {
		return array('kind' => 'would', 'item' => $item, 'values' => ws_assist_trial_would($name, $args));
	};
	$items = array(array('id' => 7, 'position' => 1, 'record_type' => 'page', 'record_id' => 5, 'title' => 'Winter care', 'status' => 'nothing', 'note' => ''));
	$lines = array($line('make_live_page', array('name' => 'Order summary')), $line('propose_bulk_change', array('action' => 'update', 'records' => 9)), $line('draw_picture', array('name' => 'Cover'), 7));

	// One job without a record, then a list's record.
	$rows = ws_assist_trial_rows(array(), array(), array_slice($lines, 0, 2), 'strval');
	pg_assert_same(array('ok', 'ok'), array_column($rows, 'state'));
	pg_assert_contains('“Order summary”', $rows[0]['text']);
	pg_assert_contains('9', $rows[1]['text']);
	pg_assert_same(array(0, 0), array_column($rows, 'change'), 'no difference to open');

	$rows = ws_assist_trial_rows($items, array(), array($lines[2]), 'strval');
	pg_assert_same(array('Winter care', 'ok'), array($rows[0]['title'], $rows[0]['state']));
	pg_assert_contains('“Cover”', $rows[0]['text']);
	pg_assert_same(1, count($rows), 'on the record it is for alone');

	// The records a bulk change reaches are not called up to date.
	$items[] = array('id' => 8, 'position' => 2, 'record_type' => 'page', 'record_id' => 6, 'title' => 'Tomatoes', 'status' => 'nothing', 'note' => 'Up to date.');
	$rows = ws_assist_trial_rows($items, array(), array($line('propose_bulk_change', array('action' => 'update', 'records' => 2, 'type' => 'page', 'ids' => array(5, 9)))), 'strval');
	pg_assert_same(array('ok', 'skip', 'ok'), array_column($rows, 'state'), 'the one it reaches, the one it does not, the change itself');
	pg_assert_contains('1', $rows[0]['text']);
	pg_assert_same(array(0, 0, 0), array_column($rows, 'change'));
	array_pop($items);
	pg_assert_contains("'ids' => array_column(\$rows, 'id')", workspace_flow_assist_trial_test_source('ws_assist_bulk_run'), 'which records the change reaches is told to the trial');

	// Who is not told the job's words reads what it is, not its name.
	foreach (array(array('told' => false, 'sees' => array('page' => true)), array('told' => true, 'sees' => array())) as $reader) {
		$rows = ws_assist_trial_rows($items, array(), array($lines[0]), 'strval', $reader + array('closed' => array()));
		pg_assert_same(false, strpos($rows[1]['text'], 'Order summary'));
	}

	$read = workspace_flow_assist_trial_test_source('ws_assist_trial_read');
	pg_assert_contains("(string) \$line['kind'] === 'would'", $read, 'it counts for the arrow');
	pg_assert_same(false, strpos(json_encode(ws_assist_record_sentence(array('kind' => 'would', 'values' => $lines[0]['values']), array('place' => function () { return ''; }, 'title' => function () { return ''; })), JSON_UNESCAPED_UNICODE), 'Order summary'));
}

function test_workspace_flow_assist_trial_translation_texts_add_up()
{
	// write_translation adds a language's texts to those given before it in
	// the job; in a trial they are in the trial's own list.
	$trial = array('translation:update:7' => array('type' => 'translation', 'action' => 'update', 'id' => 7,
		'fields' => array('de' => array('t1' => 'Hallo')), 'product_ids' => array(), 'reason' => ''));
	$args = array('type' => 'translation', 'action' => 'update', 'id' => 7, 'field' => 'de', 'value' => array('t2' => 'Welt'));

	pg_assert_same(array('t1' => 'Hallo', 't2' => 'Welt'), ws_assist_trial_args($trial, $args)['value'], 'the texts of the call before are kept');
	pg_assert_same(array('t2' => 'Welt'), ws_assist_trial_args(array(), $args)['value'], 'the first call stands alone');

	// Another language, or a kind that is not a translation, is not merged.
	pg_assert_same(array('t2' => 'Welt'), ws_assist_trial_args($trial, array('field' => 'fr') + $args)['value'], 'another language starts its own texts');
	$page = array('type' => 'page', 'action' => 'update', 'id' => 7, 'field' => 'title', 'value' => 'New');
	pg_assert_same($page, ws_assist_trial_args($trial, $page), 'a page change is passed on as it is');
}
