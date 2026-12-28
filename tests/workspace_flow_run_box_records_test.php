<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the boxes of a flow's run as an application reads them
 * (ws_flow_boxes_unread(), includes/workspace/flow_scopes.php): a box that
 * reads a record, and one that passes on what such a box gave, by the scopes
 * that read the record.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');

// A graph of boxes given as id => array(kind, config).
// A person who sees every record, and an application of theirs with these scopes.
function ws_flow_box_records_reader($scopes)
{
	$whole = array_values(array_unique(array_merge(array('erp:read', 'erp_cash:read'), array_map('ws_change_own_scope', ws_change_types()), array_column(ws_change_named_kinds(), 'scope'))));

	return array_merge(array(array('scopes' => $whole, 'open' => array(), 'channels' => array('names' => array(), 'ids' => array()))), ($scopes === null) ? array() : array(array('scopes' => $scopes, 'open' => array())));
}

function ws_flow_box_records_read($steps, $graph, $scopes, $run = null)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');

	return ws_flow_steps_as_read(array(), $steps, $graph, $scopes, $run, ws_flow_box_records_reader($scopes));
}

function ws_flow_box_records_tried($tried, $graph, $scopes)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');

	return ws_flow_tried_as_read(array(), array($tried), $graph, $scopes, null, ws_flow_box_records_reader($scopes))[0];
}

function ws_flow_box_records_graph($boxes)
{
	$nodes = array();

	foreach ($boxes as $id => $box) {
		$nodes[] = array('id' => $id, 'kind' => $box[0], 'config' => $box[1]);
	}

	return array('nodes' => $nodes, 'edges' => array());
}

function ws_flow_box_records_step($node, $text, $data = array(), $status = 'done', $outcome = 'done')
{
	return array('id' => 1, 'node_id' => $node, 'pass' => 0, 'status' => $status, 'outcome' => $outcome, 'effect' => '', 'attempt' => 1,
		'ready_at' => 0, 'claimed_at' => 0, 'finished_at' => 9, 'result' => json_encode(array('text' => $text, 'data' => $data), JSON_UNESCAPED_UNICODE));
}

// The boxes of a graph held from an application with these scopes.
function ws_flow_box_records_held($boxes, $scopes, $run = null, $steps = array())
{
	return array_keys(ws_flow_boxes_unread(ws_flow_box_records_graph($boxes), $scopes, $run, $steps));
}

function ws_flow_box_records_run($context, $subject = '')
{
	return array('id' => 1, 'subject_type' => $subject, 'subject_id' => ($subject !== '') ? 5 : 0, 'context' => json_encode($context));
}

// Every kind of box says which records it reads by itself; one nobody
// thought of is held.
function test_workspace_flow_box_every_kind_is_named()
{
	foreach (array_keys(ws_flow_kinds()) as $kind) {
		pg_assert_true(ws_flow_box_reads($kind, array()) !== null, $kind);
	}

	pg_assert_same(null, ws_flow_box_reads('nosuch', array()));
	pg_assert_same(array('n'), ws_flow_box_records_held(array('n' => array('nosuch', array())), array('workspace:read')));

	$read = ws_flow_box_records_read(array(ws_flow_box_records_step('n', 'Zelda Quux', array('name' => 'Zelda'))),
		ws_flow_box_records_graph(array('n' => array('nosuch', array()))), array('workspace:read'));
	pg_assert_same(false, strpos($read[0]['result'], 'Zelda'));
	pg_assert_true(ws_flow_result_text($read[0]['result']) !== '');
}

// A box that reads a record is read with the scope of its kind.
function test_workspace_flow_box_reads_its_record_with_the_scope()
{
	$boxes = array(
		'contacts' => array(array('record_get', array('record' => 'contact')), 'customers:read'),
		'orders'   => array(array('records_find', array('record' => 'order')), 'orders:read'),
		'invoice'  => array(array('record_get', array('record' => 'erp_invoice')), 'erp:read'),
		'group'    => array(array('contact_group', array('group_id' => 4)), 'contact_groups:read'),
		'rule'     => array(array('condition', array('rule' => array('type' => 'record', 'record' => 'stock', 'id' => 3))), 'products:read'),
		'label'    => array(array('condition', array('rule' => array('type' => 'task_label', 'task' => '', 'label' => 3))), 'tasks:read'),
		'page'     => array(array('email', array('to' => 'x@example.com', 'page_id' => 3)), 'pages:read'),
		'campaign' => array(array('email', array('to' => '', 'recipient' => 'group', 'group_id' => 4)), 'contact_groups:read'),
	);

	foreach ($boxes as $name => $box) {
		pg_assert_same(array('b'), ws_flow_box_records_held(array('b' => $box[0]), array('workspace:read')), $name);
		pg_assert_same(array(), ws_flow_box_records_held(array('b' => $box[0]), array('workspace:read', $box[1])), $name);
	}

	// Every record a box may read has a scope that opens it.
	$all = array_merge(array_column(ws_change_named_kinds(), 'scope'), array_map('ws_change_own_scope', array_values(ws_change_types())));

	foreach (array_keys(ws_flow_record_get_fields()) as $record) {
		pg_assert_same(array(), ws_flow_box_records_held(array('b' => array('record_get', array('record' => $record))), $all), $record);
	}

	foreach (array_keys(ws_scheduled_record_types()) as $record) {
		pg_assert_same(array(), ws_flow_box_records_held(array('b' => array('condition', array('rule' => array('type' => 'record', 'record' => $record)))), $all), $record);
	}

	pg_assert_same(array('b'), ws_flow_box_records_held(array('b' => array('record_get', array('record' => 'nosuch'))), array('customers:read')));

	// A rule of the clock or a count reads no record.
	foreach (array('workday', 'weekdays', 'hours', 'metric') as $type) {
		pg_assert_same(array(), ws_flow_box_records_held(array('b' => array('condition', array('rule' => array('type' => $type)))), array('workspace:read')), $type);
	}
}

// What such a box gave is held where another box passes it on, through as
// many boxes and variables as lie between; its number is not.
function test_workspace_flow_box_passes_on_what_it_may_not_say()
{
	$boxes = array(
		'usev'  => array('notify', array('text' => 'Hi {{var.who|friend}}')),
		'rec'   => array('record_get', array('record' => 'contact')),
		'mail'  => array('email', array('to' => 'x@example.com', 'subject' => 'Hi {{node.rec.last_name|you}}')),
		'args'  => array('mcp', array('arguments' => '{"q":"{{node.rec.last_name}}"}')),
		'cond'  => array('condition', array('rule' => array('type' => 'value', 'ref' => '{{node.rec.last_name}}'))),
		'setv'  => array('set_variable', array('name' => 'who', 'op' => 'set', 'value' => '{{node.rec.last_name}}')),
		'ai'    => array('ai', array('prompt' => 'Say', 'text' => '{{node.rec.email}}')),
		'more'  => array('webhook', array('url' => 'https://example.com', 'text' => '{{node.ai.answer}}')),
		'line'  => array('notify', array('text' => '{{node.mail.text}}')),
		'num'   => array('notify', array('text' => 'No {{node.rec.record_id}}, sent {{node.mail.sent}}')),
		'plain' => array('notify', array('text' => 'Hello, it is {{date}}: {{count:tasks_open}} {{var.other}}')),
		'camp'  => array('email', array('to' => '', 'recipient' => 'typed', 'records' => 'rec')),
	);
	$held = ws_flow_box_records_held($boxes, array('workspace:read'));
	sort($held);
	pg_assert_same(array('ai', 'args', 'camp', 'cond', 'line', 'mail', 'more', 'rec', 'setv', 'usev'), $held);
	pg_assert_same(array(), ws_flow_box_records_held($boxes, array('workspace:read', 'customers:read')));
}

// A loop over such records counts them and gives none of them.
function test_workspace_flow_box_loop_over_records()
{
	$graph = ws_flow_box_records_graph(array(
		'find' => array('records_find', array('record' => 'contact')),
		'loop' => array('for_each', array('list' => '{{node.find.list}}')),
		'note' => array('notify', array('text' => '{{node.loop.item}}')),
		'end'  => array('for_each_end', array('for_each' => 'loop', 'collect' => '{{node.loop.item}}')),
	));
	$steps = array(
		ws_flow_box_records_step('find', 'Found 1', array('count' => 1, 'more' => 0, 'list' => '[{"last_name":"Quux"}]', 'sum' => '7')),
		ws_flow_box_records_step('loop', 'The list holds 1 item.', array('count' => 1, 'items' => '[{"last_name":"Quux"}]')),
		ws_flow_box_records_step('note', 'Let Quux know', array('told' => 1)),
		ws_flow_box_records_step('end', 'Went through 1 item', array('count' => 1, 'done' => 1, 'list' => '["Quux"]')),
	);
	$read = ws_flow_box_records_read($steps, $graph, array('workspace:read'));
	$data = array_map(function ($step) {
		return json_decode($step['result'], true)['data'];
	}, $read);

	pg_assert_same(false, strpos(json_encode($read), 'Quux'));
	pg_assert_same(array('count' => 1, 'more' => 0, 'list' => '[]'), $data[0]);
	pg_assert_same(array('count' => 1, 'items' => '[]'), $data[1]);
	pg_assert_same(array('told' => 1), $data[2]);
	pg_assert_same('The list holds 1 item.', ws_flow_result_text($read[1]['result']));
	pg_assert_same(ws_flow_kinds()['notify']['label'], ws_flow_result_text($read[2]['result']));
	pg_assert_same(lang('Records were looked for.'), ws_flow_result_text($read[0]['result']));
	pg_assert_same($read, ws_flow_box_records_read($read, $graph, array('workspace:read')));
	pg_assert_same($steps, ws_flow_box_records_read($steps, $graph, array('customers:read')));
	pg_assert_same($steps, ws_flow_box_records_read($steps, $graph, null));
}

// The box a contact's run starts at names the contact in its sentence.
function test_workspace_flow_box_start_that_names_its_contact()
{
	$graph = ws_flow_box_records_graph(array('n' => array('no_order', array('days' => 30))));
	$step = array(ws_flow_box_records_step('n', 'Started on its own for Zelda.'));
	$run = ws_flow_box_records_run(array('trigger' => 'no_order'), 'contact');

	pg_assert_same(lang('When a customer stops ordering'), ws_flow_result_text(ws_flow_box_records_read($step, $graph, array('workspace:read'), $run)[0]['result']));
	pg_assert_same('Started on its own for Zelda.', ws_flow_result_text(ws_flow_box_records_read($step, $graph, array('workspace:read', 'customers:read', 'orders:read'), $run)[0]['result']));
}

// The record a run started for is named by its kind; a run's own context
// tells it, else the graph's start box.
function test_workspace_flow_box_names_the_runs_record()
{
	$boxes = array(
		'start' => array('event', array('event' => 'customer.created')),
		'mail'  => array('email', array('to' => 'x@example.com', 'subject' => 'Hi {{trigger.first_name}}')),
		'who'   => array('email', array('to' => '', 'recipient' => 'record_person', 'subject' => 'Hi')),
		'title' => array('post', array('body' => 'New: {{record_title}}')),
		'num'   => array('notify', array('text' => 'No {{trigger.record_id}} {{event}}')),
	);
	$all = array('start', 'mail', 'who', 'title');

	pg_assert_same($all, ws_flow_box_records_held($boxes, array('workspace:read')));
	pg_assert_same(array(), ws_flow_box_records_held($boxes, array('customers:read')));

	$order = ws_flow_box_records_run(array('trigger' => 'chain', 'event' => 'order.created', 'event_payload' => array('id' => 3)));
	pg_assert_same(array('mail', 'who', 'title'), ws_flow_box_records_held(array('start' => array('manual', array())) + $boxes, array('customers:read'), $order));
	pg_assert_same(array(), ws_flow_box_records_held(array('start' => array('manual', array())) + $boxes, array('orders:read'), $order));

	// Started by hand, the run is about nothing.
	$hand = ws_flow_box_records_run(array('trigger' => 'manual'));
	pg_assert_same(array(), ws_flow_box_records_held(array('start' => array('manual', array())) + $boxes, array('workspace:read'), $hand));

	// Unless it was started for a contact; a task's title carries the name.
	$contact = ws_flow_box_records_run(array('trigger' => 'manual', 'subject_name' => 'Zelda'), 'contact');
	$task = array('start' => array('manual', array()), 't' => array('task', array('title' => 'Call')), 'o' => array('task_open', array('title' => 'Call')));
	pg_assert_same(array('t'), ws_flow_box_records_held($task, array('workspace:read', 'tasks:read'), $contact));
	pg_assert_same(array(), ws_flow_box_records_held($task, array('customers:read'), $contact));

	// So does the title the opened task has.
	$titles = array('t' => 'Call - Zelda', 'o' => 'Call');
	pg_assert_same(array('o' => 'Call'), ws_flow_titles_scoped($titles, array(), ws_flow_box_records_graph($task), array('tasks:read'), $contact));
	pg_assert_same($titles, ws_flow_titles_scoped($titles, array(), ws_flow_box_records_graph($task), null, $contact));

	// A context that cannot be read is not a run about nothing.
	pg_assert_same(array('mail', 'who', 'title'), ws_flow_box_records_held(array('start' => array('manual', array())) + $boxes, array('customers:read'), array('id' => 1)));

	// What another flow did, or a failed run told, may name any record.
	pg_assert_same(array('n'), ws_flow_box_records_held(array('n' => array('notify', array('text' => '{{source_result}}'))), array('customers:read'), $hand));
	$failed = ws_flow_box_records_run(array('trigger' => 'event', 'event' => 'workspace.flow.run.failed', 'event_payload' => array('sentence' => 'Zelda')));
	pg_assert_same(array('n'), ws_flow_box_records_held(array('n' => array('notify', array('text' => '{{message}}'))), array('workspace:read'), $failed));
}

// A record tagged in a box's text is named where the text is read.
function test_workspace_flow_box_with_a_tagged_record()
{
	$boxes = array('p' => array('post', array('body' => 'See <#contact:3> now')), 'q' => array('post', array('body' => 'Ask <@user:3>')));

	pg_assert_same(array('p'), ws_flow_box_records_held($boxes, array('workspace:read')));
	pg_assert_same(array(), ws_flow_box_records_held($boxes, array('customers:read')));
}

// An assistant's own words are passed on where every record of its job is
// read.
function test_workspace_flow_box_passes_on_an_assistants_words()
{
	$boxes = array('a' => array('assist', array('instruction' => 'Check')), 'n' => array('notify', array('text' => '{{node.a.summary}}')), 'c' => array('notify', array('text' => '{{node.a.count}}')));
	$items = json_encode(array(array('record_type' => 'contact', 'record_id' => 3), array('record_type' => 'contact_group', 'record_id' => 4)));
	$steps = array(ws_flow_box_records_step('a', 'Done', array('items' => $items, 'count' => 2, 'summary' => 'x')));

	pg_assert_same(array('n'), ws_flow_box_records_held($boxes, array('customers:read'), null, $steps));
	pg_assert_same(array(), ws_flow_box_records_held($boxes, array('customers:read', 'contact_groups:read'), null, $steps));
	pg_assert_same(array('n'), ws_flow_box_records_held($boxes, array('customers:read', 'contact_groups:read')));
}

// Trying a box, and a flow's trial, are read as the run is.
function test_workspace_flow_box_tried_as_the_run_is_read()
{
	$graph = ws_flow_box_records_graph(array('rec' => array('record_get', array('record' => 'contact')), 'mail' => array('email', array('subject' => '{{node.rec.last_name}}'))));
	$tried = array('node_id' => 'mail', 'kind' => 'email', 'said' => 'E-mail “Quux”', 'outcome' => 'done', 'refusal' => '', 'texts' => array(array('key' => 'subject', 'text' => 'Quux')), 'values' => array('sent' => 1));
	$read = ws_flow_box_records_tried($tried, $graph, array('workspace:read'));

	pg_assert_same(ws_flow_kinds()['email']['label'], $read['said']);
	pg_assert_same(array(), $read['texts']);
	pg_assert_same(array('sent' => 1), $read['values']);
	pg_assert_same($tried, ws_flow_box_records_tried($tried, $graph, array('customers:read')));
	pg_assert_same($tried, ws_flow_box_records_tried($tried, $graph, null));

	$refused = ws_flow_box_records_tried(array('said' => '', 'refusal' => 'Quux takes no mail') + $tried, $graph, array('workspace:read'));
	pg_assert_same('', $refused['said']);
	pg_assert_true($refused['refusal'] !== '');
	pg_assert_same(false, strpos(json_encode($refused), 'Quux'));

	$got = ws_flow_box_records_tried(array('node_id' => 'rec', 'said' => 'Reads', 'values' => array('record_id' => 3, 'found' => 1, 'last_name' => 'Quux')), $graph, array('workspace:read'));
	pg_assert_same(array('record_id' => 3, 'found' => 1), $got['values']);

	// A tag a value brought into the text.
	$graph = ws_flow_box_records_graph(array('p' => array('post', array('body' => 'x'))));
	$tagged = ws_flow_box_records_tried(array('node_id' => 'p', 'said' => 'Write “Quux”', 'texts' => array(array('key' => 'body', 'text' => 'See <#contact:3>'))), $graph, array('workspace:read'));
	pg_assert_same(false, strpos(json_encode($tagged), 'Quux'));
}

// The box a run's event carries is read as the run's own answer gives it;
// a run of a channel that is not public carries no words at all.
function test_workspace_flow_box_an_event_carries()
{
	$graph = ws_flow_box_records_graph(array('rec' => array('record_get', array('record' => 'contact')), 'mail' => array('email', array('subject' => '{{node.rec.last_name}}'))));
	$run = ws_flow_box_records_run(array('trigger' => 'manual'));
	$box = array('node_id' => 'mail', 'kind' => 'email', 'name' => 'Welcome', 'status' => 'failed', 'outcome' => null, 'outputs' => (object) array('sent' => 0, 'address' => 'q@example.com'), 'result' => 'q@example.com takes no mail');
	$payload = array('id' => 1, 'flow_name' => 'New customers', 'run' => array('id' => 1), 'result' => $box);
	$as = function ($payload, $scopes) use ($run, $graph) {
		return ws_flow_event_as_read($payload, $scopes, array(), $run, $graph, array(), ws_flow_box_records_reader($scopes));
	};
	$read = $as($payload, array('workspace:read'));

	pg_assert_same(false, strpos(json_encode($read), 'q@example.com'));
	pg_assert_same(ws_flow_kinds()['email']['label'], $read['result']['result']);
	pg_assert_same('{"sent":0}', json_encode($read['result']['outputs']));
	pg_assert_same('Welcome', $read['result']['name']);
	pg_assert_same('New customers', $read['flow_name']);
	pg_assert_same($payload, $as($payload, array('customers:read')));

	$waiting = array('waiting' => $box) + array_diff_key($payload, array('result' => 1));
	pg_assert_same(false, strpos(json_encode($as($waiting, array('workspace:read'))), 'q@example.com'));

	$silent = array('result' => array('outputs' => null, 'result' => null) + $box) + $payload;
	pg_assert_same($silent, $as($silent, array('workspace:read')));
	pg_assert_same(array('id' => 1), $as(array('id' => 1), array('workspace:read')));

	// A run that is gone tells nothing of what it was about.
	$gone = ws_flow_event_as_read(array('run' => array('id' => 0)) + $payload, array('customers:read'), array(), null, null, array(), ws_flow_box_records_reader(array('customers:read')));
	pg_assert_same(false, strpos(json_encode($gone), 'q@example.com'));
}

// The owner's inbox line of a run that ended quotes the box it failed at: it
// is judged by the run it is about, as the run's own answer is.
function test_workspace_flow_box_an_inbox_line_quotes()
{
	$graph = ws_flow_box_records_graph(array('rec' => array('record_get', array('record' => 'contact')), 'mail' => array('email', array('subject' => '{{node.rec.last_name}}'))));
	$run = array('id' => 7, 'status' => 'failed', 'flow_name' => 'New customers') + ws_flow_box_records_run(array('trigger' => 'manual'));
	$failed = array('node_id' => 'mail', 'status' => 'failed', 'outcome' => '', 'result' => ws_flow_result_pack('q@example.com takes no mail', array()));
	$told = 'Flow "New customers": q@example.com takes no mail';
	$without = array('workspace:read');

	$read = ws_flow_notice_scoped($told, $run, $graph, $failed, ws_flow_box_records_reader($without));
	pg_assert_same(false, strpos($read, 'q@example.com'));
	pg_assert_same(true, strpos($read, 'New customers') !== false && strpos($read, '7') !== false && strpos($read, ws_flow_kinds()['email']['label']) !== false);
	pg_assert_same($told, ws_flow_notice_scoped($told, $run, $graph, $failed, ws_flow_box_records_reader(array('customers:read'))));

	// A run that went on since may still be told of by the line of its failure.
	pg_assert_same(false, strpos(ws_flow_notice_scoped($told, array('status' => 'done') + $run, $graph, null, ws_flow_box_records_reader($without)), 'q@example.com'));
	pg_assert_same('', ws_flow_notice_scoped($told, array('status' => 'waiting') + $run, $graph, null, ws_flow_box_records_reader($without)));

	// Nothing is known of a run that is gone.
	pg_assert_same('', ws_flow_notice_scoped($told, null, null, null, ws_flow_box_records_reader(array('customers:read'))));

	// A flow that touches no record is told as it is.
	$plain = ws_flow_box_records_graph(array('say' => array('notify', array('message' => 'Hello'))));
	pg_assert_same($told, ws_flow_notice_scoped($told, $run, $plain, array('node_id' => 'say') + $failed, ws_flow_box_records_reader($without)));

	// An assistant's job says why it failed in words of its own.
	$job = ws_flow_box_records_graph(array('job' => array('assist', array())));
	pg_assert_same(false, strpos(ws_flow_notice_scoped($told, $run, $job, array('node_id' => 'job') + $failed, ws_flow_box_records_reader($without)), 'q@example.com'));
}

// A condition's sentence names the record its field is compared with too.
function test_workspace_flow_box_condition_on_a_field_that_points_at_a_record()
{
	$rule = array('type' => 'record', 'record' => 'product', 'id' => 3, 'op' => 'eq', 'value' => '4');
	$pointing = '';

	foreach (ws_scheduled_record_types() as $type => $info) {
		foreach (array_keys($info['fields']) as $field) {
			$kind = ws_change_names_kind($type, $field);

			if (($kind !== '') && !ws_change_kind_read($kind, array(ws_change_own_scope(ws_change_types()[$type])))) {
				$pointing = $kind;
				$reads = ws_flow_box_reads('condition', array('rule' => array('record' => $type, 'field' => $field) + $rule));
				pg_assert_true(in_array($kind, $reads, true) && (count($reads) === 2), $type . ' ' . $field);
			}
		}
	}

	pg_assert_true($pointing !== '', 'a field that points at another kind');
	pg_assert_same(array('product'), ws_flow_box_reads('condition', array('rule' => array('field' => 'name') + $rule)));
}
