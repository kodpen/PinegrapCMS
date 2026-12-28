<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who is told what an assistant's job wrote in its own words
 * (includes/workspace/assist_told.php): what a job keeps of what it was given
 * to read, who may read all of it, and what everybody else reads instead.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');
require_once(__DIR__ . '/helpers/function_text.php');

function _assist_told_job($read, $assistant = 'ai')
{
	return array('id' => 1, 'assistant' => $assistant, 'config' => json_encode(($read === null) ? array() : array('read' => $read)));
}

function _assist_told_opens($ids)
{
	return function ($rows) use ($ids) {
		return !array_diff(array_column($rows, 'record_id'), $ids);
	};
}

function test_workspace_assist_told_reads()
{
	pg_assert_same(array('product:35'), ws_assist_told_reads('read_record', array('type' => 'product', 'id' => 35), array()));
	pg_assert_same(array('customers:read'), ws_assist_told_reads('search_records', array('type' => 'contact'), array()));
	pg_assert_same(array('orders:read', 'pages:read'), ws_assist_told_reads('search_records', array('type' => 'all'), array('order', 'label', 'page')));
	pg_assert_same(array('orders:read'), ws_assist_told_reads('read_report', array('report' => 'customer_value'), array()));
	pg_assert_same(array('erp:read'), ws_assist_told_reads('read_module', array('kind' => 'invoices'), array()));
	pg_assert_same(array('other'), ws_assist_told_reads('read_report', array('report' => 'no-such'), array()));
	pg_assert_same(array('other'), ws_assist_told_reads('list_mail', array(), array()));
	pg_assert_same(array('other'), ws_assist_told_reads('a_tool_added_later', array(), array()), 'a tool nobody placed is not known');
	pg_assert_same(array(), ws_assist_told_reads('propose_change', array('type' => 'product', 'id' => 3), array()));
	pg_assert_same(array('page:7'), ws_assist_told_reads('read_page', array('page_id' => 7), array()));
	pg_assert_same(array('page:7'), ws_assist_told_reads('page_set', array('page_id' => '7'), array()), 'a change answers with the page too');
	pg_assert_same(array('other'), ws_assist_told_reads('find_collections', array(), array()));
	pg_assert_same(array(), ws_assist_told_reads('draw_3d', array(), array()));
	pg_assert_same(array('products:read'), ws_assist_told_reads('propose_bulk_change', array('type' => 'product'), array()));
	pg_assert_same(array(), ws_assist_told_reads('draft_post', array(), array()));
}

function test_workspace_assist_told_start()
{
	$run = array('subject_type' => 'order', 'subject_id' => 7);

	pg_assert_same(array(), ws_assist_told_start(array(), 'Look.', array('kind' => 'none'), array()));
	pg_assert_same(array('order:7'), ws_assist_told_start($run, 'Look.', array('kind' => 'none'), array()));
	pg_assert_same(array('other'), ws_assist_told_start(array(), 'Read {{trigger.comment}}', array('kind' => 'none'), array()));
	pg_assert_same(array('other'), ws_assist_told_start(array(), 'Look.', array('kind' => 'one'), array()));
	pg_assert_same(array('orders:read'), ws_assist_told_start(array(), 'Look.', array(), array('read' => array('orders:read'))), 'a second try knows what the first read');
	pg_assert_same(array('other'), ws_assist_told_start(array(), 'Look.', array(), array('mode' => 'single')), 'of an older try nothing is known');
}

function test_workspace_assist_told_open()
{
	$store = array('id' => 4, 'role' => 3, 'ecommerce' => true, 'contacts' => false);
	$both = array('contacts' => true) + $store;
	$none = _assist_told_opens(array());

	pg_assert_true(ws_assist_told_open($store, _assist_told_job(array()), $none), 'a job that read nothing');
	pg_assert_true(ws_assist_told_open($store, _assist_told_job(array('orders:read', 'products:read')), $none));
	pg_assert_false(ws_assist_told_open($store, _assist_told_job(array('orders:read', 'customers:read')), $none), 'all of it, not some');
	pg_assert_false(ws_assist_told_open($both, _assist_told_job(array('customers:read')), $none), 'contacts of a user role go by their group');
	pg_assert_true(ws_assist_told_open(array('role' => 2) + $both, _assist_told_job(array('customers:read')), $none));

	// A right that says nothing of a single record, and what is not known.
	foreach (array('pages:read', 'files:read', 'tasks:read', 'workspace:read', 'visitors:read', 'gift_cards:read', 'other') as $key) {
		pg_assert_false(ws_assist_told_open(array('role' => 0) + $both, _assist_told_job(array($key)), $none), $key);
	}

	pg_assert_true(ws_assist_told_open($store, _assist_told_job(array('page:5')), _assist_told_opens(array(5))));
	pg_assert_false(ws_assist_told_open($store, _assist_told_job(array('page:5', 'task:6')), _assist_told_opens(array(5))));
	pg_assert_false(ws_assist_told_open($both, _assist_told_job(null), $none), 'a job from before kept nothing');
	pg_assert_false(ws_assist_told_open($both, _assist_told_job(array(), 'claude'), $none), 'its reads are not seen here');
}

// The run's readers and the job's deciders are told whatever it read, and a
// message is written in the job's words only where the whole channel is.
function test_workspace_assist_told_by_run_and_channel()
{
	if (!function_exists('PgTestAssistTold\\ws_assist_told')) {
		$own = '
			class S { public static $run = "", $decides = 0, $outsider = false, $keeper = 77; }
			function pg_user_id_is_keeper($id) { return (int) $id === S::$keeper; }
			function ws_site_keeper_may($viewer) { return ($viewer["role"] ?? 3) === 0; }
			function ws_flow_run($id) { return array("id" => $id); }
			function ws_flow($id) { return array("id" => $id, "owner_id" => $id); }
			function ws_flow_run_access($viewer) { return ($viewer["id"] === 9) ? S::$run : ""; }
			function ws_assist_reply_may($viewer) { return $viewer["id"] === S::$decides; }
			function ws_channel($id) { return array("id" => $id); }
			function ws_change_channel_outsider() { return S::$outsider; }
			function ws_team_ids() { return array(1, 4, 9); }
			function ws_ai_viewers($ids) { return array(1 => array("id" => 1, "role" => 0, "ecommerce" => true), 4 => array("id" => 4, "role" => 3, "ecommerce" => true), 9 => array("id" => 9, "role" => 3, "reads" => false)); }
			function ws_can_read_channel($person) { return $person["reads"] ?? true; }
			function ws_assist_rows_reach($viewer, $rows) { return array(); }
		';
		eval('namespace PgTestAssistTold;' . $own . implode("\n", pg_test_functions_followed(array('ws_assist_told', 'ws_assist_told_channel'), $own)));
	}

	$job = array('run_id' => 3, 'flow_id' => 2, 'channel_id' => 5, 'actor_id' => 1);
	$orders = _assist_told_job(array('orders:read')) + $job;
	$other = _assist_told_job(array('other')) + $job;
	$nine = array('id' => 9, 'role' => 3);

	pg_assert_false(\PgTestAssistTold\ws_assist_told($nine, $orders));
	pg_assert_false(\PgTestAssistTold\ws_assist_told(null, $orders));
	pg_assert_true(\PgTestAssistTold\ws_assist_told(array('id' => 1), array('run_id' => 0) + $other), 'a trial is its own person\'s rights');
	\PgTestAssistTold\S::$run = 'read';
	pg_assert_true(\PgTestAssistTold\ws_assist_told($nine, $other), 'who may open the run');
	pg_assert_false(\PgTestAssistTold\ws_assist_told($nine, $orders), 'the run opens, what was read by a right they lack does not');
	pg_assert_false(\PgTestAssistTold\ws_assist_told($nine, _assist_told_job(array('order:7')) + $job), 'nor of one record');
	pg_assert_true(\PgTestAssistTold\ws_assist_told($nine, _assist_told_job(null) + $job), 'of an older job nothing is known');
	\PgTestAssistTold\S::$run = '';
	\PgTestAssistTold\S::$decides = 9;
	pg_assert_true(\PgTestAssistTold\ws_assist_told($nine, $other), 'who decides on the job');
	pg_assert_true(\PgTestAssistTold\ws_assist_told($nine, array('actor_id' => 9, 'flow_id' => 9) + $other), 'their own flow');
	pg_assert_false(\PgTestAssistTold\ws_assist_told($nine, array('actor_id' => 9) + $other), 'a flow that went to somebody else');
	\PgTestAssistTold\S::$decides = 0;

	// A run of the Site keeper, which has no flow of anybody.
	$keeper = array('actor_id' => 77);
	$admin = array('id' => 4, 'role' => 0);
	pg_assert_true(\PgTestAssistTold\ws_assist_told($admin, $keeper + $other), 'the administrators, whatever the watchers gave it');
	pg_assert_true(\PgTestAssistTold\ws_assist_told($admin, $keeper + _assist_told_job(array('task:6', 'tasks:read')) + $job));
	pg_assert_false(\PgTestAssistTold\ws_assist_told(array('reads' => false) + $admin, $keeper + _assist_told_job(array('other', 'task:6')) + $job), 'its tasks stand in a channel they are not in');
	pg_assert_false(\PgTestAssistTold\ws_assist_told(array('reads' => false) + $admin, $keeper + _assist_told_job(array('tasks:read')) + $job));
	pg_assert_true(\PgTestAssistTold\ws_assist_told(array('reads' => false) + $admin, $keeper + $other), 'no task, no channel to ask');
	pg_assert_false(\PgTestAssistTold\ws_assist_told($nine, $keeper + $other));
	pg_assert_false(\PgTestAssistTold\ws_assist_told(array('id' => 9, 'role' => 1, 'ecommerce' => true), $keeper + $orders), 'one who could open all it read is no administrator');
	\PgTestAssistTold\S::$run = 'edit';
	pg_assert_false(\PgTestAssistTold\ws_assist_told($nine, $keeper + $other), 'nor does a run of anybody count here');
	\PgTestAssistTold\S::$run = '';
	pg_assert_false(\PgTestAssistTold\ws_assist_told($admin, $other), 'a job of a person is as before');

	pg_assert_true(\PgTestAssistTold\ws_assist_told_channel($orders), 'the one without the right does not read the channel');
	pg_assert_false(\PgTestAssistTold\ws_assist_told_channel($other));
	pg_assert_false(\PgTestAssistTold\ws_assist_told_channel($keeper + $orders), 'the Site keeper\'s words are never a message, whoever reads the channel today');
	\PgTestAssistTold\S::$outsider = true;
	pg_assert_false(\PgTestAssistTold\ws_assist_told_channel($orders), 'a guest reads there too');
	\PgTestAssistTold\S::$outsider = false;
}

// A job's words are read on its card, which asks who reads. The search of
// the messages asks who reads the channel alone, so it reads no job.
function test_workspace_assist_told_search_reads_no_job()
{
	pg_assert_same(false, strpos(pg_test_function_text('includes/workspace/messages.php', 'ws_message_search'), 'ws_assist_jobs'));
}

function test_workspace_assist_told_card_and_reason()
{
	$job = array('id' => 1, 'status' => 'failed', 'outcome' => 'failed', 'mode' => 'single', 'error' => 'Words of a record.', 'summary' => 'Words of a record.', 'config' => '{"failed_by":"limit"}', 'log' => '');
	$line = function ($job, $told) {
		return ws_assist_card_data($job, array(), array(), array(), array('told' => $told, 'sees' => array(), 'may_stop' => false, 'run_url' => '', 'actor' => '', 'stopped_by' => ''), 1000)['line'];
	};
	$done = array('status' => 'done', 'outcome' => 'changed', 'applied' => 1) + $job;

	pg_assert_same('Words of a record.', $line($job, true));
	pg_assert_same('The job reached a limit.', $line($job, false));
	pg_assert_same('Words of a record.', $line($done, true));
	pg_assert_same('It read records you may not open, so what it wrote is not shown.', $line($done, false));

	// Words that are held back are no run that had nothing to look at.
	$found = array('status' => 'done', 'outcome' => 'nothing') + $job;
	$keeper = array('actor_id' => PG_SITE_KEEPER_ID);
	pg_assert_same('Words of a record.', $line($found, true));
	pg_assert_same('It read records you may not open, so what it wrote is not shown.', $line($found, false));
	pg_assert_same('There was nothing to look at in this run.', $line(array('summary' => '') + $found, false));
	pg_assert_same('It wrote down what it found. The administrators read it on the Site keeper\'s screen.', $line($keeper + $found, false));
	pg_assert_same('The job reached a limit. The administrators read more on the Site keeper\'s screen.', $line($keeper + $job, false));
	pg_assert_same('Words of a record.', $line($keeper + $job, true));
	pg_assert_same('It read records you may not open, so what it wrote is not shown.', ws_assist_told_held($keeper, true), 'an administrator who is not in its report channel');

	pg_assert_same('limit', ws_assist_told_kind('x', true, array('x'), array()));
	pg_assert_same('provider', ws_assist_told_kind('x', false, array('x'), array('y')));
	pg_assert_same('right', ws_assist_told_kind('y', false, array('x'), array('y')));
	pg_assert_same('', ws_assist_told_kind('Words of a record.', false, array('x'), array('y')), 'the assistant\'s own words have no kind');
	pg_assert_same('The assistant could not do the job.', ws_assist_told_reason(array('config' => '{}')));
}

// A note of a job the channel is not told stays with the box, and the job
// that is given it is asked for what the note's job read.
function test_workspace_assist_told_notes_kept_with_the_box()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_readers.php');

	if (!function_exists('PgTestAssistKept\\ws_assist_notes_write')) {
		$own = '
			class S { public static $told = false, $saved = 0, $jobs = array(); }
			function ws_assist_told_channel() { return S::$told; }
			function ws_memory_save() { S::$saved++; }
			function ws_memory_check($viewer, $channel, $input) { return array("ok" => true, "values" => $input); }
			function ws_memory_ready() { return true; }
			function function_exists($name) { return true; }
			function ws_channel($id) { return array("id" => $id); }
			function ws_assist_notes_entry() { return null; }
			function ws_assist_job_places() { return array("channels" => array(5), "outside" => false); }
			function ws_thread_parent_channel() { return null; }
			function ws_assist_job($id) { return S::$jobs[$id]; }
			function ws_assist_job_settings() { return array("notes" => true); }
			function ws_assist_config_change($id, $change) { S::$jobs[$id]["config"] = json_encode($change(json_decode(S::$jobs[$id]["config"], true))); return true; }
			function db_items() { return array_values(array_filter(S::$jobs, function ($job) { return strpos($job["config"], "kept_notes") !== false; })); }
			function e($text) { return $text; }
			function db_value() { return 1; }
			function ws_outside_words_mark($job) { ws_assist_config_change($job["id"], function ($config) { return array("outside_words" => 1) + $config; }); }
		';
		eval('namespace PgTestAssistKept;' . $own . implode("\n", pg_test_functions_followed(array('ws_assist_notes_write', 'ws_assist_notes_with', 'ws_assist_told_keep', 'ws_assist_read_open', 'ws_assist_record_kept_from', 'ws_assist_memory_note'), $own)));
	}

	$job = function ($id, $config) {
		return array('id' => $id, 'flow_id' => 2, 'node_id' => 'n1', 'channel_id' => 5, 'actor_id' => 1, 'config' => json_encode($config));
	};
	\PgTestAssistKept\S::$jobs = array(1 => $job(1, array('read' => array('orders:read'))), 2 => $job(2, array('read' => array())), 3 => $job(3, array('read' => array())));

	\PgTestAssistKept\ws_assist_notes_write(\PgTestAssistKept\S::$jobs[1], 'Of an order.', array(), 'user', 1);
	pg_assert_same(0, \PgTestAssistKept\S::$saved, 'nothing in the channel\'s memory');

	$given = \PgTestAssistKept\ws_assist_notes_with(array(), \PgTestAssistKept\S::$jobs[2], array());
	pg_assert_same(array(array('id' => 0, 'channel_id' => 5, 'title' => 'Working notes', 'text' => '- Of an order.')), $given);
	pg_assert_same(array('orders:read'), json_decode(\PgTestAssistKept\S::$jobs[2]['config'], true)['read'], 'the words cannot travel on');
	pg_assert_same(1, json_decode(\PgTestAssistKept\S::$jobs[2]['config'], true)['outside_words'] ?? 0, 'and a note nobody vouches for marks the job');

	// The same note again is kept once, by the job that wrote it last, and
	// past the limit the oldest goes.
	\PgTestAssistKept\ws_assist_notes_write(\PgTestAssistKept\S::$jobs[2], 'Of an order.', array(), 'user', 1);
	pg_assert_false(isset(json_decode(\PgTestAssistKept\S::$jobs[1]['config'], true)['kept_notes']));

	for ($i = 1; $i <= WS_ASSIST_NOTES_MAX; $i++) {
		\PgTestAssistKept\ws_assist_notes_write(\PgTestAssistKept\S::$jobs[3], 'Note ' . $i, array(), 'user', 1);
	}

	pg_assert_same(WS_ASSIST_NOTES_MAX, count(json_decode(\PgTestAssistKept\S::$jobs[3]['config'], true)['kept_notes']));
	pg_assert_false(isset(json_decode(\PgTestAssistKept\S::$jobs[2]['config'], true)['kept_notes']));

	\PgTestAssistKept\S::$told = true;
	\PgTestAssistKept\ws_assist_notes_write(\PgTestAssistKept\S::$jobs[3], 'Of a page open to all.', array(), 'user', 1);
	pg_assert_same(1, \PgTestAssistKept\S::$saved, 'a note the channel is told goes on as before');
}

// In a run the words of a job not told are held in its box, its sentence and
// the tries before it, and where a variable or a loop holds them whole.
function test_workspace_assist_told_boxes_of_a_run()
{
	$graph = array('nodes' => array(array('id' => 'a', 'kind' => 'assist', 'config' => array()), array('id' => 'v', 'kind' => 'set_variable', 'config' => array('name' => 'kept'))));
	$steps = array(
		array('id' => 1, 'node_id' => 'a', 'outcome' => 'failed', 'result' => json_encode(array('text' => 'Failed: Her words.', 'data' => array('summary' => 'Her words.', 'error' => 'Her words.', 'looked' => 2, 'earlier' => array(array('at' => 1, 'why' => 'Her words.')))))),
		array('id' => 2, 'node_id' => 'v', 'outcome' => 'done', 'result' => json_encode(array('text' => 'Set kept to “Her words.”.', 'data' => array('value' => 'Her words.')))),
	);
	$held = ws_assist_steps_told($steps, $graph, array('words' => array('Her words.' => ''), 'lost' => array()), array(1 => array('summary' => '', 'error' => '')));

	pg_assert_false(strpos(json_encode($held), 'Her words'));
	pg_assert_same(2, json_decode($held[0]['result'], true)['data']['looked'], 'the figures stay');

	$source = pg_test_function_source('ws_assist_result_as_read');
	pg_assert_contains('ws_assist_told($viewer, $job)', $source, 'asked for every reader of a run');
}
