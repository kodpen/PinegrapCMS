<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's duties as flows (site_keeper_duties.php): the
 * box that names its duty, the start box a duty's wakes give, the day a
 * rhythm counts from, one flow a duty, and the one private channel the
 * keeper reads and writes in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');

function site_keeper_duties_test_at($repeat, $more = array())
{
	return $more + array('type' => 'at', 'repeat' => $repeat, 'every' => 1, 'time' => '08:30');
}

function site_keeper_duties_test_duty($more = array())
{
	return $more + array('key' => '9f2c41ab77de0315', 'text' => "Look at the products\nand mend their texts", 'name' => '', 'can' => true, 'assistant' => 'ai', 'tokens_run' => 5000,
		'wakes' => array(site_keeper_duties_test_at('weekly', array('days' => array(1)))), 'areas' => array('products' => 'apply'), 'scope' => array(), 'after_web' => false, 'publish' => false, 'outside_texts' => false,
		'tier3' => array(), 'reads' => array(), 'web' => array(), 'web_search' => false, 'mcp' => array(), 'services' => array());
}

// The box's id is one a flow takes, and gives the key back.
function test_site_keeper_duty_is_named_by_its_box()
{
	foreach (array('a', '9f2c41ab77de0315', str_repeat('7', 30)) as $key) {
		$id = ws_site_keeper_duty_node($key);
		pg_assert_true(ws_flow_node_id_valid($id), $id);
		pg_assert_same($key, ws_site_keeper_duty_of(array('nodes' => array(array('id' => 'start', 'kind' => 'schedule'), array('id' => $id, 'kind' => 'assist')))));
	}

	foreach (array('', 'A1', 'a-b', "a\n", str_repeat('7', 31)) as $key) {
		pg_assert_same('', ws_site_keeper_duty_node($key), (string) json_encode($key));
	}

	pg_assert_same('', ws_site_keeper_duty_of(array('nodes' => array(array('id' => 'd_a', 'kind' => 'task'), array('id' => 'box', 'kind' => 'assist')))));
}

function test_site_keeper_duty_starts_at_a_time_before_an_event()
{
	$event = array('type' => 'event', 'event' => 'order.created');
	$at = site_keeper_duties_test_at('daily');

	pg_assert_same(1, ws_site_keeper_duty_start(array($event, $at, $at)));
	pg_assert_same(0, ws_site_keeper_duty_start(array($event, $event)));
	pg_assert_same(null, ws_site_keeper_duty_start(array()));
}

// A day of the month is kept over short months: the rhythm counts from the
// last month that had it.
function test_site_keeper_duty_counts_from_a_day_that_was()
{
	$noon = function ($day) {
		return (int) strtotime($day . ' 12:00:00');
	};
	$monthly = function ($day) {
		return site_keeper_duties_test_at('monthly', array('day' => $day));
	};

	pg_assert_same('2026-12-27', ws_site_keeper_duty_date(site_keeper_duties_test_at('daily'), $noon('2026-12-27')));
	pg_assert_same('2026-12-27', ws_site_keeper_duty_date($monthly(27), $noon('2026-12-27')));
	pg_assert_same('2026-10-31', ws_site_keeper_duty_date($monthly(31), $noon('2026-12-27')));
	pg_assert_same('2026-12-30', ws_site_keeper_duty_date($monthly(30), $noon('2027-01-05')), 'over the year');
	pg_assert_same('2027-01-31', ws_site_keeper_duty_date($monthly(31), $noon('2027-03-02')));
}

function test_site_keeper_duty_graph_has_one_start_and_one_box()
{
	$graph = ws_site_keeper_duty_graph(site_keeper_duties_test_duty(), 12, '2026-12-27');
	list($start, $box) = $graph['nodes'];

	pg_assert_same(array(2, 1), array(count($graph['nodes']), count($graph['edges'])));
	pg_assert_same(array('schedule', '2026-12-27', '08:30', 'weekly', array(1)), array($start['kind'], $start['config']['date'], $start['config']['time'], $start['config']['repeat'], $start['config']['days']));
	pg_assert_same(array('assist', 'd_9f2c41ab77de0315', 'ai', 12), array($box['kind'], $box['id'], $box['config']['assistant'], $box['config']['channel_id']));
	pg_assert_same(array('kind' => 'number', 'value' => 5000), $box['config']['tokens']);

	// Every area by its name: one left out would take the box's own default.
	pg_assert_same(array('products'), array_keys(array_filter($box['config']['areas'], function ($level) {
		return $level !== 'off';
	})));
	pg_assert_same($graph, ws_flow_graph_normalize((string) json_encode($graph)), 'reads back as it was written');

	$event = ws_site_keeper_duty_graph(site_keeper_duties_test_duty(array('wakes' => array(array('type' => 'event', 'event' => 'order.created', 'status' => '', 'page_id' => 0, 'channel_id' => 0)))), 12, '2026-12-27');
	pg_assert_same(array('event', 'order.created'), array($event['nodes'][0]['kind'], $event['nodes'][0]['config']['event']));
	pg_assert_same(null, ws_site_keeper_duty_graph(site_keeper_duties_test_duty(array('wakes' => array())), 12, '2026-12-27'));
	pg_assert_same('Look at the products', ws_site_keeper_duty_name(site_keeper_duties_test_duty()));
}

// Two flows of one duty: the newest live one stays.
function test_site_keeper_one_flow_a_duty()
{
	$row = function ($id, $status, $node) {
		return array('id' => (string) $id, 'status' => $status, 'graph' => array('nodes' => array(array('id' => $node, 'kind' => 'assist'))));
	};
	$sorted = ws_site_keeper_flows_sorted(array($row(1, 'live', 'd_a'), $row(2, 'live', 'd_a'), $row(3, 'paused', 'd_a'), $row(4, 'paused', 'd_b'), $row(5, 'draft', 'box')));

	pg_assert_same(array('a' => '2', 'b' => '4'), array_map(function ($flow) {
		return $flow['id'];
	}, $sorted['by_key']));
	$over = array_column($sorted['over'], 'id');
	sort($over);
	pg_assert_same(array('1', '3', '5'), $over);
}

// It writes in the one it reports to and reads none, that one included.
function test_site_keeper_writes_in_one_channel_and_reads_none()
{
	$keeper = array('id' => PG_SITE_KEEPER_ID, 'role' => 2, 'member' => true, 'report_channel' => 12);
	$channel = function ($id, $kind) {
		return array('id' => (string) $id, 'kind' => $kind, 'archived_at' => '0');
	};

	foreach (array('private', 'public') as $kind) {
		pg_assert_same(array(true, false), array(ws_can_post_channel($keeper, $channel(12, $kind)), ws_can_read_channel($keeper, $channel(12, $kind))), $kind);
		pg_assert_same(array(false, false), array(ws_can_post_channel($keeper, $channel(13, $kind)), ws_can_read_channel($keeper, $channel(13, $kind))), $kind . ', another one');
	}

	pg_assert_same(false, ws_can_post_channel(array('report_channel' => 0) + $keeper, $channel(0, 'private')), 'none chosen is no channel');
	pg_assert_same(false, ws_can_post_channel($keeper, array('archived_at' => '5') + $channel(12, 'private')));
	pg_assert_same(false, ws_site_keeper_duty_graph(site_keeper_duties_test_duty(), 12, '2026-12-27')['nodes'][1]['config']['notes'], 'nor the notes its members may change');
	pg_assert_same(array(false, true), array(ws_site_keeper_channel_note($channel(12, 'public')) === '', ws_site_keeper_channel_note($channel(12, 'private')) === ''));
}
