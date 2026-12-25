<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the setting "Also when no tracking number is entered" of a flow
 * started by a shipment: which start boxes keep it, which events it lets
 * through, who else hears such an event, and what the box says.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_leave.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_flow.php');

function test_workspace_flow_shipment_untracked_is_kept_by_the_start_box()
{
	$on = ws_flow_anchor_normalize('event', array('event' => 'order.shipped', 'untracked' => true));

	pg_assert_same(true, $on['untracked'] ?? null);
	pg_assert_same(true, ws_flow_anchor_rule('event', $on)['untracked'] ?? null, 'and by the rule the flow waits with');
	pg_assert_same($on, ws_flow_anchor_normalize('event', $on), 'saved again as it is');

	// A flow drawn before the setting stays without it, byte for byte.
	$before = array('event' => 'order.shipped', 'page_id' => 0, 'status' => '', 'channel_id' => 0);

	pg_assert_same($before, ws_flow_anchor_normalize('event', $before));
	pg_assert_same($before, ws_flow_anchor_normalize('event', $before + array('untracked' => false)), 'off is no key');
	pg_assert_false(array_key_exists('untracked', ws_flow_anchor_normalize('event', array('event' => 'order.created', 'untracked' => true))), 'no other event takes it');
	pg_assert_false(array_key_exists('untracked', ws_flow_anchor_normalize('event', array('event' => 'order.delivered', 'untracked' => true))));
}

function test_workspace_flow_shipment_untracked_lets_the_event_through()
{
	$off = array('type' => 'event', 'event' => 'order.shipped');
	$on = $off + array('untracked' => true);
	$numbered = array('id' => 7, 'ship_to_id' => 11, 'tracking_numbers' => array('1Z999AA10123456784'));
	$unnumbered = array('id' => 7, 'ship_to_id' => 11, 'tracking_numbers' => array(), 'untracked' => 1);

	pg_assert_true(ws_events_rule_matches($off, 'order.shipped', $numbered));
	pg_assert_true(ws_events_rule_matches($on, 'order.shipped', $numbered), 'on adds, it takes nothing away');
	pg_assert_false(ws_events_rule_matches($off, 'order.shipped', $unnumbered), 'a flow drawn before runs as it did');
	pg_assert_true(ws_events_rule_matches($on, 'order.shipped', $unnumbered));

	pg_assert_true(ws_starts_still_meant(array($on), array('event' => 'order.shipped', 'payload' => $unnumbered)), 'a start that waited its turn');
	pg_assert_false(ws_starts_still_meant(array($off), array('event' => 'order.shipped', 'payload' => $unnumbered)), 'the setting was switched off meanwhile');
}

function test_workspace_flow_shipment_untracked_takes_nobody_out()
{
	$leave = array(array('event' => 'order.shipped'));

	pg_assert_same(0, ws_flow_leave_rule($leave, 'order.shipped', array('id' => 7)));
	pg_assert_same(-1, ws_flow_leave_rule($leave, 'order.shipped', array('id' => 7, 'untracked' => 1)), 'a leave rule still waits for a number');

	$source = workspace_flow_shipment_untracked_source('ws_events_process');

	pg_assert_true(strpos($source, 'ws_events_untracked($payload)') < strpos($source, "ws_flow_wake((string)"), 'no waiting box hears it');
	pg_assert_true(strpos($source, 'ws_events_untracked($payload)') < strpos($source, "ws_watch_write((string)"), 'no channel is told');
}

// The source of a function of watch.php, up to its closing brace.
function workspace_flow_shipment_untracked_source($name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php'));
	$start = strpos($source, "\nfunction " . $name . '(');

	return substr($source, (int) $start, strpos($source, "\n}\n", (int) $start) - (int) $start);
}

function test_workspace_flow_shipment_untracked_a_converted_profile_has_it()
{
	$shipped = pg_profile_flow_start(array('action' => 'order_shipped', 'action_item_id' => 0));

	pg_assert_same(true, $shipped['start']['untracked'] ?? null, 'the profile wrote for every mark');
	pg_assert_false(array_key_exists('untracked', pg_profile_flow_start(array('action' => 'order_delivered', 'action_item_id' => 0))['start']));

	$line = function ($config) {
		return pg_profile_flow_box_line(array('kind' => 'event', 'config' => $config));
	};

	pg_assert_contains(lang('tracked or not'), $line($shipped['start']), 'the dry run says it');
	pg_assert_contains(lang('only when tracked'), $line(array_diff_key($shipped['start'], array('untracked' => 1))));
}

function test_workspace_flow_shipment_untracked_is_said()
{
	$text = function ($rule) {
		return ws_scheduled_rule_text(array(), $rule + array('type' => 'event', 'event' => 'order.shipped', 'status' => ''));
	};

	pg_assert_contains(lang('tracked or not'), $text(array('untracked' => true)));
	pg_assert_contains(lang('only when tracked'), $text(array()));

	pg_assert_same('boolean', ws_api_flow_choices_schema()['events'][0]['untracked'] ?? null, 'the API names it beside the start\'s other settings');
}

// A flow set up in the quick form is new, so it hears both; the test's
// catalogue is the one start alone.
function test_workspace_flow_shipment_untracked_in_a_quick_flow()
{
	$built = function ($event) {
		$start = array('key' => 'event:' . $event, 'kind' => 'event', 'event' => $event, 'label' => 'Start', 'name' => 'Start', 'record' => 'order', 'fields' => array());

		return ws_flow_quick_graph(array('starts' => array('event:' . $event => $start), 'groups' => array(array('kinds' => array('notify')))),
			array('start' => 'event:' . $event, 'steps' => array(array('kind' => 'notify', 'config' => array('user_ids' => array(5), 'text' => 'Sent')))));
	};

	pg_assert_same(true, $built('order.shipped')['graph']['nodes'][0]['config']['untracked'] ?? null);
	pg_assert_false(array_key_exists('untracked', $built('order.created')['graph']['nodes'][0]['config']));
}

// The canvas: on when the event is picked, gone when it is switched off.
function test_workspace_flow_shipment_untracked_on_the_canvas()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js'));
	$start = (int) strpos($source, "\n    function eventFields(");
	$fields = substr($source, $start, (int) strpos($source, "\n    }\n", $start) - $start);

	pg_assert_contains("if (events.list[config.event] && events.list[config.event].untracked) {\n                config.untracked = true;", $fields);
	pg_assert_contains('untracked.checked = !!config.untracked;', $fields, 'a box without the key is drawn off');
	pg_assert_contains('delete config.untracked;', $fields);
	pg_assert_contains('(node.config.untracked ? info.untracked.on : info.untracked.off)', $source, 'the box says which it is');
}

// A draft sent over the API and one Pinegrap AI makes keep only the settings
// the catalogue names, and both read what this one means there.
function test_workspace_flow_shipment_untracked_is_in_the_catalogue()
{
	$settings = array_column(array_column(ws_flow_kind_catalogue(), null, 'kind')['event']['settings'], null, 'key');

	pg_assert_same('boolean', $settings['untracked']['type']);
	pg_assert_true(in_array('untracked', ws_flow_ai_setting_keys(ws_flow_kind_catalogue())['event'], true), 'a patch may set it');
	pg_assert_contains('without a tracking number', ws_flow_ai_catalogue_text(ws_flow_ai_catalogue_hints(ws_flow_kind_catalogue(), array())), 'Pinegrap AI reads what it means');
}
