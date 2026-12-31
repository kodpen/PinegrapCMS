<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the values of what started a flow's run, {{trigger.<field>}}:
 * the fields each kind of start box declares (ws_flow_trigger_outputs()),
 * the reference check refusing a field the start does not give, and the
 * values filled from the run's context (ws_step_trigger_values()), escaped
 * for where the text lands like a box's values.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_conditions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');

// A box of the graph.
function ws_flow_trig_test_node($id, $kind, $config = array())
{
	return array('id' => $id, 'kind' => $kind, 'label' => '', 'x' => 0, 'y' => 0, 'config' => $config);
}

// The bad_reference problems of a start box followed by a post box saying $body.
function ws_flow_trig_test_refs($start, $body)
{
	$graph = array(
		'nodes' => array($start, ws_flow_trig_test_node('post_1', 'post', array('channel_id' => 5, 'body' => $body))),
		'edges' => array(array('from' => $start['id'], 'to' => 'post_1', 'on' => 'next')),
	);

	return array_values(array_filter(ws_flow_graph_check($graph), function ($problem) {
		return $problem['code'] === 'bad_reference';
	}));
}

function test_workspace_flow_trigger_outputs_per_start_kind()
{
	pg_assert_same(array(), ws_flow_trigger_outputs('manual', array()), 'started by hand: nothing');
	pg_assert_same(array(), ws_flow_trigger_outputs('schedule', array()), 'at a time: nothing');
	pg_assert_same(array('newcomer_id', 'newcomer_name', 'channel_id', 'channel_name'), array_column(ws_flow_trigger_outputs('join', array()), 'key'));
	pg_assert_same(array('event', 'record_id'), array_column(ws_flow_trigger_outputs('event', array('event' => '')), 'key'), 'no event chosen yet');
	pg_assert_same(array('event', 'record_id', 'title', 'status', 'status_text', 'previous_status', 'previous_status_text', 'priority', 'priority_text', 'channel_id', 'actor_id'),
		array_column(ws_flow_trigger_outputs('event', array('event' => 'workspace.task.status_changed')), 'key'));
	pg_assert_same(array('event', 'record_id', 'guest', 'text', 'channel_id', 'message_id'),
		array_column(ws_flow_trigger_outputs('event', array('event' => 'workspace.guest.message')), 'key'));

	foreach (ws_flow_event_outputs() as $event => $outputs) {
		foreach ($outputs as $output) {
			pg_assert_true(in_array($output['type'], ws_step_output_types(), true), $event . '.' . $output['key'] . ' has a known type');
			pg_assert_same(1, preg_match('/^[a-z_][a-z0-9_]{0,31}$/', $output['key']), $event . '.' . $output['key'] . ' is a field {{trigger.*}} can read');
		}
	}
}

function test_workspace_flow_trigger_reference_check()
{
	$event = ws_flow_trig_test_node('start', 'event', array('event' => 'workspace.task.completed'));

	pg_assert_same(array(), ws_flow_trig_test_refs($event, 'Done: {{trigger.title}} ({{trigger.record_id}}, {{trigger.event}})'), 'declared fields');

	$found = ws_flow_trig_test_refs($event, 'Who: {{trigger.newcomer_id}} {{trigger.newcomer_id}}');
	pg_assert_same(1, count($found), 'an unknown field, once');
	pg_assert_same('post_1', $found[0]['node']);
	pg_assert_contains('newcomer_id', $found[0]['text']);
	pg_assert_false(strpos($found[0]['text'], '{{') !== false, 'no raw token in the problem');

	pg_assert_same(1, count(ws_flow_trig_test_refs(ws_flow_trig_test_node('start', 'manual'), '{{trigger.event}}')), 'started by hand gives nothing');
	pg_assert_same(array(), ws_flow_trig_test_refs(ws_flow_trig_test_node('start', 'join', array('channel_id' => 0)), 'Hi {{trigger.newcomer_name}} in {{trigger.channel_name}}'));
	pg_assert_same(1, count(ws_flow_trig_test_refs(ws_flow_trig_test_node('start', 'join', array('channel_id' => 0)), '{{trigger.record_id}}')));
}

function test_workspace_flow_trigger_values_per_start_kind()
{
	$event = array('trigger' => 'event', 'event' => 'workspace.task.status_changed',
		'event_payload' => array('id' => 41, 'title' => 'Ship it', 'status' => 'done', 'previous_status' => 'open', 'priority' => 'high', 'channel_id' => 3, 'actor_id' => 7, 'assignees' => array(1, 2)));

	pg_assert_same(array('event' => 'workspace.task.status_changed', 'record_id' => '41', 'title' => 'Ship it', 'status' => 'done', 'status_text' => 'Done',
		'previous_status' => 'open', 'previous_status_text' => 'open', 'priority' => 'high', 'priority_text' => 'High', 'channel_id' => '3', 'actor_id' => '7'), ws_step_trigger_values($event, true));

	pg_assert_same(array('event' => 'workspace.task.status_changed', 'record_id' => '', 'title' => '', 'status' => '', 'status_text' => '', 'previous_status' => '', 'previous_status_text' => '',
		'priority' => '', 'priority_text' => '', 'channel_id' => '', 'actor_id' => ''), ws_step_trigger_values($event, false), 'an owner who may not see the record now: only the event');

	$order = array('trigger' => 'event', 'event' => 'order.status_changed', 'event_payload' => array('id' => 9, 'order_number' => 1009, 'status' => 'shipped', 'previous' => 'complete'));
	pg_assert_same(array('event' => 'order.status_changed', 'record_id' => '9', 'order_number' => '1009', 'status' => 'shipped', 'status_text' => 'shipped', 'previous' => 'complete', 'previous_text' => 'Complete',
		'follows_kind' => '', 'follows_kind_text' => '', 'follows_order_number' => ''), ws_step_trigger_values($order, true));
	$order['event_payload'] += array('follows_kind' => 'exchange', 'follows_order_id' => 4, 'follows_order_number' => '1004');
	pg_assert_same(array('exchange', 'Exchange', '1004'), array_slice(array_values(ws_step_trigger_values($order, true)), -3), 'a flow tells the order that follows another from a new sale');

	$join = array('trigger' => 'join', 'newcomer' => 12, 'join_channel_id' => 5);
	pg_assert_same(array('newcomer_id' => '12', 'newcomer_name' => 'Ayşe', 'channel_id' => '5', 'channel_name' => 'general'),
		ws_step_trigger_values($join, true, array('newcomer' => 'Ayşe', 'channel' => 'general')));

	pg_assert_same(array(), ws_step_trigger_values(array('trigger' => 'schedule', 'sched_run' => 4), true));
	pg_assert_same(array(), ws_step_trigger_values(array('trigger' => 'manual', 'event' => 'order.created', 'event_payload' => array('id' => 3)), true),
		'a run started by hand that carries an event declares no values');
}

// A field the context lacks is empty, never left as written.
function test_workspace_flow_trigger_value_missing_is_empty()
{
	$context = array('trigger' => 'event', 'event' => 'workspace.guest.message', 'event_payload' => array('id' => 3, 'channel_id' => 4, 'list' => array(1)));
	$values = array(WS_STEP_TRIGGER => ws_step_trigger_values($context, true));

	pg_assert_same('[][4][]', ws_step_fill_nodes('[{{trigger.guest}}][{{trigger.channel_id}}][{{trigger.nothing}}]', $values));
	pg_assert_same('[]', ws_step_fill_nodes('[{{trigger.guest}}]', array()), 'no trigger values at all');
	pg_assert_same(array('{{trigger.nothing}}'), ws_step_fill_missing('{{trigger.guest}} {{trigger.nothing}}', $values), 'an empty value is a value; an undeclared one is missing');
	pg_assert_same(array('{{trigger.guest}}'), ws_step_fill_missing('{{trigger.guest}}', array()));
}

// Escaped like a box's value: a word joiner after "<" in a message and a
// chat text, none in an e-mail (escaped where its HTML is written) or a
// generic webhook body (json_encode()); every "{" in all of them.
function test_workspace_flow_trigger_value_escaping()
{
	$j = "\u{2060}";
	$context = array('trigger' => 'event', 'event' => 'workspace.guest.message',
		'event_payload' => array('id' => 3, 'guest' => 'Bob <@user:1>', 'text' => '<b>hi</b> & {{customer}}', 'channel_id' => 4));
	$values = array(WS_STEP_TRIGGER => ws_step_trigger_values($context, true));

	$post = ws_step_fill_action('post', array('type' => 'post', 'channel_id' => 4, 'body' => '{{trigger.guest}}: {{trigger.text}}'), $values);
	pg_assert_same("Bob <{$j}@{$j}user:1>: <{$j}b>hi<{$j}/b> & {{$j}{{$j}customer}}", $post['body']);

	$mail = ws_step_fill_action('email', array('type' => 'email', 'to' => array('{{trigger.guest}}'), 'subject' => "From\n{{trigger.guest}}", 'body' => '{{trigger.text}}'), $values);
	pg_assert_same(array('{{trigger.guest}}'), $mail['to'], 'an address is never filled');
	pg_assert_same('From Bob <@user:1>', $mail['subject'], 'the subject stays on one line');
	pg_assert_same("<b>hi</b> & {{$j}{{$j}customer}}", $mail['body'], 'the e-mail HTML is escaped where it is written, not here');

	$hook = ws_step_fill_action('webhook', array('type' => 'webhook', 'format' => 'generic', 'url' => 'https://example.com/{{trigger.record_id}}', 'text' => '{{trigger.text}}'), $values);
	pg_assert_same('https://example.com/4', $hook['url'], 'a number goes into the path of a webhook address');
	$json = json_encode(array('text' => $hook['text']));
	pg_assert_same(array('text' => "<b>hi</b> & {{$j}{{$j}customer}}"), json_decode($json, true), 'one JSON string, read back as filled');

	$chat = ws_step_fill_action('webhook', array('type' => 'webhook', 'format' => 'text', 'text' => '{{trigger.guest}}'), $values);
	pg_assert_same("Bob <{$j}@user:1>", $chat['text']);
}

// The run's own values reach every step box, and the box try fills them
// from the run chosen.
function test_workspace_flow_trigger_values_wired()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');

	pg_assert_true(substr_count($source, '[WS_STEP_TRIGGER] = ws_step_trigger_values_for(') >= 2, 'ws_step_run() and ws_flow_box_try()');
}

// The reason and the way of a refund are codes: a condition offers them by
// name, a text says them as the return's screen does, and a flow that
// compares the code goes on as it did.
function test_workspace_flow_trigger_return_codes_have_words()
{
	$reasons = pg_return_reasons();

	foreach (array('order.return.approved', 'order.return.received', 'order.return.refunded') as $event) {
		$outputs = array_column(ws_flow_event_outputs()[$event], null, 'key');
		$values = ws_step_trigger_values(array('trigger' => 'event', 'event' => $event, 'event_payload' => array('id' => 3, 'reason' => 'changed_mind', 'refund_method' => 'manual')), true);

		pg_assert_same($reasons, $outputs['reason']['values'] ?? null, $event);
		pg_assert_same(array('changed_mind', $reasons['changed_mind']), array($values['reason'], $values['reason_text'] ?? null), $event);
	}

	$methods = pg_return_refund_methods();

	pg_assert_same($methods, $outputs['refund_method']['values']);
	pg_assert_same(array('manual', $methods['manual']), array($values['refund_method'], $values['refund_method_text']));
	pg_assert_same(array('', '', 'a_code_of_later'), array(ws_flow_trigger_worded('return_reason', ''), ws_flow_trigger_worded('refund_method', null), ws_flow_trigger_worded('return_reason', 'a_code_of_later')));

	$graph = array('nodes' => array(ws_flow_trig_test_node('start', 'event', array('event' => 'order.return.approved'))));
	$rule = array('ref' => '{{trigger.reason}}', 'op' => 'eq', 'value' => 'changed_mind');
	$held = ws_flow_condition_value_holds($rule, array(WS_STEP_TRIGGER => array('reason' => 'changed_mind')), $graph, null);

	pg_assert_true($held['holds'], 'the code is compared');
	pg_assert_contains($reasons['changed_mind'], $held['text'], 'and said by its name');
}

// A text value of an event is somebody's words, a name, a number, a moment
// or a link, or it is a stored code, which has a list of names. A new value
// goes into one of the two: here with its kind, or into ws_flow_code_lists().
function test_workspace_flow_trigger_every_code_has_its_list()
{
	$free = array(
		// Names and numbers people gave.
		'order_number', 'follows_order_number', 'exchange_order_number', 'last_order_number', 'remote_order_id', 'number', 'gib_number', 'invoice_number', 'reference_code', 'affiliate_code', 'supplier_tax_number',
		'name', 'title', 'username', 'profile_name', 'product_name', 'program_name', 'group_name', 'page_name', 'service_name', 'staff_name', 'place_name', 'desk_name', 'role_name', 'stage_name', 'previous_stage_name', 'flow_name',
		'carrier_name', 'recipient_names', 'still_to_come', 'affiliate_name', 'survey_name', 'supplier_title', 'programme', 'place', 'person', 'guest', 'customer', 'box', 'province', 'category', 'topic', 'skills',
		// Words, addresses and links.
		'comment', 'note', 'text', 'body', 'subject', 'description', 'sentence', 'products_text', 'tracking_numbers_text', 'email', 'address', 'customer_email', 'phone', 'customer_phone', 'from', 'tracking_url', 'reorder_url',
		// Days, moments, figures and a currency's own code.
		'delivery_date', 'skipped_date', 'refund_due_by', 'usual_days', 'next_charge_at', 'review_on', 'start_at', 'end_at', 'checked_in_at', 'issue_date', 'due_date', 'valid_until', 'date', 'completed_at', 'day', 'expires_at', 'currency',
	);
	// Free in one event, a code in another: the note given with a credit and
	// the name of its kind. Days and a name of one event alone.
	$here = array('credit.issued' => array('reason', 'source'), 'credit.expired' => array('reason', 'source'), 'credit.expiring' => array('reason', 'source'),
		'subscription.price_changed' => array('new_amount_date'), 'access.ending' => array('folder_name', 'last_day'));
	$lists = ws_flow_code_lists();

	foreach (ws_flow_event_outputs() as $event => $outputs) {
		$keys = array_column($outputs, null, 'key');

		pg_assert_same(count($outputs), count($keys), $event . ': no key twice');

		foreach ($outputs as $output) {
			if ($output['type'] !== 'text') {
				continue;
			}

			if (isset($output['as'])) {
				pg_assert_true(in_array($output['as'], array('moment', 'last_day', 'money'), true) || isset($lists[$output['as']]), $event . '.' . $output['key']);
			} elseif (!empty($output['values'])) {
				pg_assert_same($output['key'], $keys[$output['key'] . '_text']['from'] ?? '', $event . '.' . $output['key'] . ' has its name beside it for a text');
			} else {
				pg_assert_true(in_array($output['key'], $free, true) || in_array($output['key'], $here[$event] ?? array(), true), $event . '.' . $output['key'] . ' is a code without names, or belongs into this test\'s list');
			}
		}
	}

	foreach (array_keys($lists) as $list) {
		$names = ws_flow_code_names($list);

		pg_assert_true(count($names) > 1, $list);
		pg_assert_false(in_array('', $names, true), $list . ': every code has a name');
	}
}

// The codes the announcing code can hand on are the codes of the lists.
function test_workspace_flow_trigger_lists_hold_the_stored_codes()
{
	pg_assert_same(pg_subscription_statuses(), array_keys(ws_flow_code_names('subscription_status')));
	pg_assert_same(erp_cash_payment_methods(), array_keys(ws_flow_code_names('receipt_method')));
	pg_assert_same(array_values(api_user_roles()), array_keys(ws_flow_code_names('user_role')));
	pg_assert_same(array_values(array_diff(pg_mail_bounce_kinds(), array('complaint'))), array_keys(ws_flow_code_names('bounce_kind')), 'a complaint is an event of its own');
	pg_assert_same(array_values(array_diff(array_keys(pg_consent_log_purposes()), array('cookie'))), array_keys(ws_flow_code_names('consent_channel')), 'a cookie answer announces nothing');
	pg_assert_same(array(), array_diff(array_merge(...array_values(array_diff_key(pg_consent_log_purposes(), array('cookie' => 1)))), array_keys(ws_flow_code_names('consent_purpose'))));
	require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php');
	pg_assert_same(array(), array_diff(array_keys(mp_providers()), array_keys(ws_flow_code_names('marketplace'))), 'every marketplace connector');
	pg_assert_same(array(), array_diff(array_keys(ws_flow_code_names('booking_status')), pg_booking_statuses()));

	pg_assert_same(array(), array_diff(pg_consent_log_sources(), array('banner', 'import', 'erasure', 'upgrade'), array_keys(ws_flow_code_names('consent_source'))));

	$values = ws_step_trigger_values(array('trigger' => 'event', 'event' => 'subscription.failed', 'event_payload' => array('id' => 3, 'status' => 'past_due', 'previous_status' => 'active')), true);
	pg_assert_same(array('past_due', 'Payment due', 'active', 'Active'), array($values['status'], $values['status_text'], $values['previous_status'], $values['previous_status_text']));
}

// What an event is documented to carry has a name in its list: the list is
// of the codes announced, not of those a table keeps.
function test_workspace_flow_trigger_sample_codes_have_names()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');
	$payloads = api_webhook_event_payloads();
	$asked = 0;

	foreach (ws_flow_event_outputs() as $event => $outputs) {
		foreach ($outputs as $output) {
			$code = $payloads[$event]['sample'][$output['key']] ?? null;

			if (empty($output['values']) || !is_scalar($code) || ((string) $code === '')) {
				continue;
			}

			$asked++;
			pg_assert_true(isset($output['values'][$code]), $event . '.' . $output['key'] . ': ' . $code);
		}
	}

	pg_assert_true($asked > 40, 'the samples were asked');
}
