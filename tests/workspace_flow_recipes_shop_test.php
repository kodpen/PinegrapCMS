<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ready setups of Orders, Cart and quotes and Forms
 * (includes/workspace/flow_recipes/orders.php, carts.php, forms.php): each
 * makes a flow with nothing left to fill but what the dialog asks, is
 * offered under its own start alone, and goes with that start.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_recipes_test.php');

// Each setup: its area, its start, its boxes in order (held ones after
// their box) and what the dialog still asks.
function flow_recipes_shop_test_list()
{
	return array(
		'shipment_delay'    => array('orders', 'event:shipment.problem', array('email', 'task_open', 'notify')),
		'pack_short'        => array('orders', 'event:order.pack_short', array('task_open', 'notify')),
		'marketplace_order' => array('orders', 'event:marketplace.order.imported', array('notify', 'task_open')),
		'big_order'         => array('orders', 'event:order.created', array('notify')),
		'order_again'       => array('orders', 'event:customer.reorder_due', array('email', 'notify')),
		'after_delivery'    => array('orders', 'event:order.delivered', array('delay', 'email')),
		'return_arrived'    => array('orders', 'event:order.return.received', array('task_open', 'email')),
		'proof_changes'     => array('orders', 'event:order.proof.changes_requested', array('task_open')),
		'quote_accepted'    => array('carts', 'event:erp.quote.accepted', array('task_open')),
		'quote_thanks'      => array('carts', 'event:erp.quote.accepted', array('email')),
		'quote_rejected'    => array('carts', 'event:erp.quote.rejected', array('task_open')),
		'quote_change'      => array('carts', 'event:erp.quote.change_requested', array('task_open')),
		'cart_quote'        => array('carts', 'event:cart_quote.created', array('notify', 'task_open')),
		'form_paid'         => array('forms', 'event:form.paid', array('task_open', 'notify')),
		'application'       => array('forms', 'event:application.decided', array('task_open')),
		'form_join_list'    => array('forms', 'event:form.submitted', array('record_get', 'condition', 'contact_group', 'email')),
	);
}

function flow_recipes_shop_test_kinds($steps)
{
	$out = array();

	foreach ($steps as $step) {
		$out = array_merge($out, array($step['kind']), flow_recipes_shop_test_kinds($step['steps'] ?? array()));
	}

	return $out;
}

// The boxes a recipe holds, held ones after their box.
function flow_recipes_shop_test_boxes($recipe)
{
	$out = array();

	foreach ($recipe['steps'] as $step) {
		$out[] = $step;

		foreach ($step['steps'] ?? array() as $inner) {
			$out[] = $inner;
		}
	}

	return $out;
}

function test_flow_recipes_shop_starts_and_boxes()
{
	$list = workspace_flow_recipes_test_by_key();

	foreach (flow_recipes_shop_test_list() as $key => $expected) {
		pg_assert_true(isset($list[$key]), $key . ' is a ready setup');

		if (isset($list[$key])) {
			pg_assert_same($expected, array($list[$key]['area'], $list[$key]['start'], flow_recipes_shop_test_kinds($list[$key]['steps'])), $key);
		}
	}
}

// Every value a box or a condition reads is one its start gives, and
// nothing is left to fill but the group a person picks.
function test_flow_recipes_shop_graphs_have_nothing_missing()
{
	$catalogue = ws_flow_quick_test_catalogue();
	$list = array_column($catalogue['recipes'], null, 'key');

	foreach (flow_recipes_shop_test_list() as $key => $expected) {
		if (!isset($list[$key])) {
			pg_assert_true(false, $key . ' is a ready setup');
			continue;
		}

		$steps = $list[$key]['steps'];

		if ($key === 'form_join_list') {
			$left = array_column(ws_flow_problems(ws_flow_quick_graph($catalogue, array('start' => $expected[1], 'steps' => $steps))['graph']), 'text');
			pg_assert_same(1, count($left), 'only the group is asked');
			pg_assert_contains('needs the contact group', $left[0] ?? '');
			$steps[1]['steps'][0]['config']['group_id'] = 3;
		}

		$when = array_map(function ($row) {
			return array('value' => ($row['value'] !== '') ? $row['value'] : '1000') + $row;
		}, $list[$key]['only_when']);
		$built = ws_flow_quick_graph($catalogue, array('start' => $expected[1], 'config' => $list[$key]['config'], 'only_when' => $when, 'steps' => $steps));

		pg_assert_same(array(true, array()), array($built['ok'], $built['ok'] ? ws_flow_problems($built['graph']) : array()), $key);
	}
}

// Under its own start and no other; without that start it is dimmed where
// the site has none and gone where the person may not wait for it.
function test_flow_recipes_shop_offered_only_with_their_start()
{
	$catalogue = ws_flow_quick_test_catalogue();
	$fill = ws_flow_quick_test_fill();

	foreach (flow_recipes_shop_test_list() as $key => $expected) {
		$under = array();

		foreach (array_keys($catalogue['starts']) as $start) {
			if (in_array($key, array_column(ws_flow_quick_recipes_for($catalogue, $start), 'key'), true)) {
				$under[] = $start;
			}
		}

		pg_assert_same(array($expected[1]), $under, $key);

		$left = array_diff_key($fill['events'], array(substr($expected[1], 6) => true));
		$person = workspace_flow_recipes_test_by_key(array('events' => $left, 'site' => workspace_flow_recipes_test_site(array('events' => array_keys($left)))));
		pg_assert_false(isset($person[$key]), $key . ' is not shown to who may not wait for its start');

		$site = workspace_flow_recipes_test_by_key(array('events' => $left, 'site' => workspace_flow_recipes_test_site(array('events' => array_keys($left), 'site_events' => array_keys($left)))));
		pg_assert_false(!empty($site[$key]['usable']), $key . ' cannot be used where the site has no such start');
	}
}

// How big an order is, is typed by the person; a parcel that came back is
// not late; only an accepted application has a next step.
function test_flow_recipes_shop_conditions()
{
	$list = workspace_flow_recipes_test_by_key();

	pg_assert_same(array(array('field' => 'record.total', 'op' => 'gt', 'value' => '')), $list['big_order']['only_when'] ?? null);
	pg_assert_same(array(array('field' => 'trigger.kind', 'op' => 'neq', 'value' => 'returned')), $list['shipment_delay']['only_when'] ?? null);
	pg_assert_same(array(array('field' => 'trigger.decision', 'op' => 'eq', 'value' => 'accepted')), $list['application']['only_when'] ?? null);

	// Both values are picked and read by their words.
	$outputs = ws_flow_event_outputs();
	$of = function ($event, $key) use ($outputs) {
		return array_column($outputs[$event], null, 'key')[$key];
	};

	pg_assert_same(ws_events_problem_kinds(), $of('shipment.problem', 'kind')['values'] ?? null);
	pg_assert_same(ws_events_problem_kinds(), $of('shipment.problem_resolved', 'kind')['values'] ?? null);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');

	foreach (array('decision', 'previous_decision') as $key) {
		$values = $of('application.decided', $key)['values'] ?? array();

		pg_assert_same(array('none', 'accepted', 'rejected', 'waitlisted', 'declined'), array_keys($values), $key);

		foreach (array_slice(array_keys($values), 1) as $word) {
			pg_assert_true(pg_application_decision_code($word) > 0, $word . ' is a decision the event names');
		}
	}
}

// What sells goes only to who agreed to it; the rest informs about the
// person's own order.
function test_flow_recipes_shop_purposes()
{
	$list = workspace_flow_recipes_test_by_key();
	$purposes = array();

	foreach (array_keys(flow_recipes_shop_test_list()) as $key) {
		foreach (flow_recipes_shop_test_boxes($list[$key] ?? array('steps' => array())) as $box) {
			if ($box['kind'] === 'email') {
				$purposes[$key] = $box['config']['purpose'];
				pg_assert_same('record_person', $box['config']['recipient'], $key);
			}
		}
	}

	pg_assert_same(array('shipment_delay' => 'info', 'order_again' => 'marketing', 'after_delivery' => 'info', 'return_arrived' => 'info', 'quote_thanks' => 'info', 'form_join_list' => 'marketing'), $purposes);

	// Joining asks the contact's own yes first.
	$join = $list['form_join_list'] ?? array('steps' => array(1 => array('config' => array('rule' => null))));
	pg_assert_same(array('type' => 'value', 'ref' => '{{node.step1.opt_in}}', 'op' => 'eq', 'value' => '1'), $join['steps'][1]['config']['rule']);
}

// The customer reads the quote's number alone: the record's title is worded
// in the staff's language, and a quote fills no {{customer}}.
function test_flow_recipes_shop_quote_thanks_reads_what_a_quote_has()
{
	$list = workspace_flow_recipes_test_by_key();
	$config = $list['quote_thanks']['steps'][0]['config'] ?? array('subject' => '', 'body' => '');
	$text = $config['subject'] . "\n" . $config['body'];

	pg_assert_contains('{{trigger.number}}', $text);
	pg_assert_false(strpos($text, '{{record_title}}') !== false);
	pg_assert_false(strpos($text, '{{customer}}') !== false);
}
