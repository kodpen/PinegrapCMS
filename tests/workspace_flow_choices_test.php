<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a flow's boxes choose from (ws_flow_choices() in
 * includes/workspace/flow_catalogue.php, GET /workspace/flow-choices): the
 * kinds a person may add as the canvas palette offers them, the start events
 * with their filters and values, the channels with their columns and task
 * fields, the record kinds of a condition and a change, and the route that
 * reads the canvas's own config.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flow_ready.php');

// A canvas config as ws_flow_js_config() gives it to staff who build flows.
function ws_flow_choices_test_config($steps = array(), $extra = array())
{
	return $extra + array(
		'build'           => true,
		'member'          => false,
		'member_kinds'    => null,
		'workspace'       => true,
		'workspace_kinds' => ws_flow_kinds_workspace(),
		'steps'           => $steps + array('tables' => array(), 'mcp' => array(), 'reads' => array(), 'groups' => array(), 'agents' => array(),
			'list_pages' => array(), 'ai' => false, 'sms' => false, 'whatsapp' => false, 'assist' => false, 'no_order' => false),
		'subjects'        => array(array('key' => 'order', 'label' => 'Order')),
		'trigger_outputs' => array('kinds' => array('manual' => array()), 'events' => array()),
		'leave'           => array(array('order.cancelled', 'An order is cancelled')),
		'limits'          => array('nodes' => 200, 'notes' => 50, 'frames' => 20, 'leave' => 10, 'coord' => 100000, 'constants' => 20, 'web_fields' => 20),
	);
}

// The palette's rules: never a kind no new box is made of, nor one whose
// choices are empty for the person; a role-3 member their own kinds; with the
// Workspace off none that needs it; nobody who may not build any.
function test_workspace_flow_choice_kinds_follow_the_palette()
{
	$kinds = array_keys(ws_flow_kinds());
	$staff = ws_flow_choice_kinds($kinds, ws_flow_choices_test_config());

	pg_assert_false(in_array('start_action', $staff, true), 'no new scheduled action box');

	foreach (array('mcp', 'row', 'row_get', 'rows_get', 'row_add', 'row_set', 'ai', 'sms', 'whatsapp', 'agent', 'assist', 'no_order', 'record_get', 'records_find', 'contact_group', 'list_records') as $kind) {
		pg_assert_false(in_array($kind, $staff, true), $kind . ' waits for its choices');
	}

	pg_assert_true(in_array('condition', $staff, true));
	pg_assert_same(array_values(array_intersect($kinds, $staff)), $staff, 'in the catalogue\'s order');

	$tables = ws_flow_choice_kinds($kinds, ws_flow_choices_test_config(array('tables' => array(array('id' => 1, 'edit' => false)), 'ai' => true)));
	pg_assert_true(in_array('rows_get', $tables, true), 'a table they read');
	pg_assert_false(in_array('row_add', $tables, true), 'but none they change');
	pg_assert_true(in_array('ai', $tables, true));

	$member = ws_flow_choice_kinds($kinds, ws_flow_choices_test_config(array(), array('member' => true, 'member_kinds' => array('manual', 'post', 'mcp'))));
	pg_assert_same(array('manual', 'post'), $member);

	$off = ws_flow_choice_kinds($kinds, ws_flow_choices_test_config(array(), array('workspace' => false)));
	pg_assert_same(array(), array_values(array_intersect($off, ws_flow_kinds_workspace())), 'nothing that needs the Workspace');

	pg_assert_same(array(), ws_flow_choice_kinds($kinds, ws_flow_choices_test_config(array(), array('build' => false))));
}

// An event start: the setting its filter fills, its words, the column of a
// channel's board, and the values it gives after event and record_id.
function test_workspace_flow_choices_events_and_channels()
{
	$events = array(
		'list'     => array(
			'form.submitted'                 => array('label' => 'A form is sent', 'filter' => 'page'),
			'order.status_changed'           => array('label' => 'An order moves', 'filter' => 'status'),
			'workspace.task.column_changed'  => array('label' => 'A task comes to a column', 'filter' => 'stage', 'filter_label' => 'Column it comes to', 'per_channel' => true, 'channel' => true),
			'workspace.task.status_changed'  => array('label' => 'A task moves', 'filter' => 'task_status', 'filter_label' => 'Status', 'options' => array(array('done', 'Done'))),
			'contact.created'                => array('label' => 'A contact', 'filter' => ''),
			'order.shipped'                  => array('label' => 'An order is shipped', 'filter' => '', 'untracked' => array('label' => 'Also when no tracking number is entered')),
			'access.ending'                  => array('label' => 'Access ends', 'filter' => '', 'days_before' => array('first' => 7, 'max' => 90)),
		),
		'forms'    => array(array(12, 'Contact us')),
		'statuses' => array(array('shipped', 'Shipped')),
		'channels' => array(array(3, '#sales'), array(4, '🔒 board')),
		'stages'   => (object) array(4 => array(array(7, 'Doing', 'doing'))),
	);
	$config = ws_flow_choices_test_config(array('events' => $events, 'task_fields' => (object) array(4 => array(array('id' => 9, 'name' => 'Budget', 'type' => 'money', 'options' => (object) array())))));
	$config['trigger_outputs']['events'] = array('workspace.task.status_changed' => array(array('key' => 'record_id', 'type' => 'number', 'label' => 'Task'), array('key' => 'title', 'type' => 'text', 'label' => 'Title')));
	$choices = ws_flow_choices($config, array_keys(ws_flow_kinds()));
	$by = array();

	foreach ($choices['events'] as $event) {
		$by[$event['event']] = $event;
	}

	pg_assert_same('page_id', $by['form.submitted']['filter']);
	pg_assert_same(array(array('key' => '12', 'label' => 'Contact us')), $by['form.submitted']['options']);
	pg_assert_same('status', $by['order.status_changed']['filter']);
	pg_assert_same('shipped', $by['order.status_changed']['options'][0]['key']);
	pg_assert_same('status', $by['workspace.task.column_changed']['filter']);
	pg_assert_same(array(), $by['workspace.task.column_changed']['options'], 'a column is the channel\'s');
	pg_assert_true($by['workspace.task.column_changed']['per_channel'] && $by['workspace.task.column_changed']['channel']);
	pg_assert_same(null, $by['contact.created']['filter']);
	pg_assert_true($by['order.shipped']['untracked'], 'the start takes the setting');
	pg_assert_false($by['contact.created']['untracked']);
	pg_assert_true($by['access.ending']['days_before'], 'the start takes the number of days');
	pg_assert_false($by['order.shipped']['days_before']);
	pg_assert_same(array('event', 'record_id', 'title'), array_column($by['workspace.task.status_changed']['outputs'], 'key'), 'record_id once');
	pg_assert_true($by['workspace.task.status_changed']['task_fields']);
	pg_assert_false($by['contact.created']['task_fields']);

	pg_assert_same(array('sales', 'board'), array_column($choices['channels'], 'name'), 'names without the mark');
	pg_assert_same(array(array('id' => 7, 'name' => 'Doing', 'status' => 'doing')), $choices['channels'][1]['columns']);
	pg_assert_same('Budget', $choices['channels'][1]['task_fields'][0]['name']);
	pg_assert_same(array(), $choices['channels'][0]['task_fields']);
}

// A condition's and a change's record kinds with their fields and words,
// the comparisons, and every key the schema declares.
function test_workspace_flow_choices_records_and_shape()
{
	$fields = array('status' => array('kind' => 'enum', 'label' => 'Status', 'values' => array('open', 'done'), 'labels' => array('open' => 'Open', 'done' => 'Done'), 'column' => true));
	$config = ws_flow_choices_test_config(array(
		'records'   => (object) array('task' => array('label' => 'Task', 'tag' => 'task', 'fields' => $fields)),
		'changes'   => (object) array('order' => array('label' => 'Order', 'tag' => 'order', 'actions' => array('update'), 'fields' => $fields)),
		'operators' => (object) array('eq' => 'is', 'gt' => 'is more than'),
		'counts'    => array('gt', 'eq'),
		'repeats'   => (object) array('daily' => 'Every day'),
		'metrics'   => array(array('key' => 'orders_today', 'label' => 'Orders today', 'scope' => 'site')),
		'retry'     => array('kinds' => array('email'), 'max' => 5, 'after_max' => 10080),
	));
	$choices = ws_flow_choices($config, array_keys(ws_flow_kinds()));

	pg_assert_same(array_keys(ws_api_flow_choices_schema()), array_keys($choices), 'every key declared');
	pg_assert_same(array('nodes', 'notes', 'frames', 'leave', 'coord', 'constants', 'web_fields'), array_keys($choices['limits']));
	pg_assert_same(array(array('key' => 'open', 'label' => 'Open'), array('key' => 'done', 'label' => 'Done')), $choices['records'][0]['fields'][0]['values']);
	pg_assert_same(array('update'), $choices['changes'][0]['actions']);
	pg_assert_same(array('eq', 'gt'), array_column($choices['operators'], 'key'));
	pg_assert_same(array('gt', 'eq'), $choices['count_operators']);
	pg_assert_same('orders_today', $choices['counts'][0]['key']);
	pg_assert_same(array('event' => 'order.cancelled', 'label' => 'An order is cancelled'), $choices['leave'][0]);
	pg_assert_same(5, $choices['retry']['max']);
	pg_assert_same(array(), $choices['events'], 'no events where none can be had');
}

// A read tool for any workspace:read caller, answered from the canvas's
// own config so the API cannot offer what the panel does not.
function test_workspace_flow_choices_route()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	$route = $routes['workspace.flow_choices.get'] ?? null;
	pg_assert_true(is_array($route), 'the route is there');
	pg_assert_same('/workspace/flow-choices', $route['path']);
	pg_assert_same('workspace:read', $route['scope']);
	pg_assert_true(pg_mcp_route_is_offered($route), 'a tool');

	$function = new ReflectionFunction('ws_api_flow_choices_get');
	$source = implode('', array_slice(file($function->getFileName()), $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
	pg_assert_contains("ws_flow_js_config(\$viewer, 'flows')", $source);
	pg_assert_contains('ws_flow_choices($config, array_keys(ws_flow_kinds()), ws_change_reader_scopes())', $source);
}

// A part, an event or a record type narrows the answer; none sent leaves it
// whole, as the canvas and the clients read it.
function test_workspace_flow_choices_part()
{
	$choices = array(
		'build'     => true,
		'member'    => false,
		'workspace' => true,
		'kinds'     => array('task', 'post'),
		'events'    => array(array('event' => 'order.paid', 'outputs' => array()), array('event' => 'form.submitted', 'outputs' => array())),
		'records'   => array(array('type' => 'order', 'fields' => array()), array('type' => 'contact', 'fields' => array())),
		'changes'   => array(array('type' => 'order', 'fields' => array()), array('type' => 'product', 'fields' => array())),
		'limits'    => array('nodes' => 200),
	);

	pg_assert_same($choices, ws_flow_choices_part($choices), 'nothing sent: the whole answer');
	pg_assert_same($choices, ws_flow_choices_part($choices, 'nope'), 'an unknown part narrows nothing');

	$events = ws_flow_choices_part($choices, 'events');
	pg_assert_same(array('build', 'member', 'workspace', 'events'), array_keys($events));
	pg_assert_same(2, count($events['events']));

	$one = ws_flow_choices_part($choices, 'events', 'form.submitted');
	pg_assert_same(array(array('event' => 'form.submitted', 'outputs' => array())), $one['events']);
	pg_assert_same(array(), ws_flow_choices_part($choices, 'events', 'missing.event')['events'], 'no such event: an empty list');

	$typed = ws_flow_choices_part($choices, '', '', 'order');
	pg_assert_same(array('order'), array_column($typed['records'], 'type'));
	pg_assert_same(array('order'), array_column($typed['changes'], 'type'));
	pg_assert_same($choices['events'], $typed['events'], 'type leaves events alone');
	pg_assert_same(array('build', 'member', 'workspace', 'changes'), array_keys(ws_flow_choices_part($choices, 'changes', '', 'product')));
}

// The route's part values are the lists of the answer's schema but the three
// flags, and ws_flow_choice_parts() names the same.
function test_workspace_flow_choices_part_values_follow_the_schema()
{
	$parts = array_values(array_diff(array_keys(ws_api_flow_choices_schema()), array('build', 'member', 'workspace')));
	pg_assert_same($parts, ws_flow_choice_parts());

	$values = null;

	foreach (ws_api_routes() as $route) {
		if ($route['id'] === 'workspace.flow_choices.get') {
			foreach ($route['params'] as $param) {
				if ($param['name'] === 'part') {
					$values = $param['values'];
				}
			}
		}
	}

	pg_assert_same($parts, $values, 'the route offers every part');
}

// GET /workspace/flow-kinds reads one kind; GET /workspace/flow-templates
// one key or one group.
function test_workspace_flow_kinds_and_templates_narrowed()
{
	$catalogue = array(array('kind' => 'task'), array('kind' => 'post'), array('kind' => 'end'));
	pg_assert_same($catalogue, ws_flow_kind_catalogue_only($catalogue));
	pg_assert_same(array(array('kind' => 'post')), ws_flow_kind_catalogue_only($catalogue, 'post'));
	pg_assert_same(array(), ws_flow_kind_catalogue_only($catalogue, 'nope'));

	$templates = array(array('key' => 'a', 'category' => 'team'), array('key' => 'b', 'category' => 'sales'), array('key' => 'site_3', 'category' => 'saved'));
	pg_assert_same($templates, ws_api_flow_templates_only($templates, array()));
	pg_assert_same(array(array('key' => 'b', 'category' => 'sales')), ws_api_flow_templates_only($templates, array('category' => 'sales')));
	pg_assert_same(array(array('key' => 'site_3', 'category' => 'saved')), ws_api_flow_templates_only($templates, array('key' => 'site_3')));
	pg_assert_same(array(), ws_api_flow_templates_only($templates, array('key' => 'a', 'category' => 'sales')));
}
