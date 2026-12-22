<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Overloaded part of Team Pulse
 * (includes/dashboard/v2/cards/team.php, the rule it shares with dashboard
 * widget 30) and the Firewall card's "Turn on the firewall" link while the
 * firewall is off (cards/firewall.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/team.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/firewall.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/team.php');

if (!defined('PG_DASHBOARD_WIDGETS')) {
	define('PG_DASHBOARD_WIDGETS', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_30.php');

if (!defined('PG_SETTINGS_MENU')) {
	define('PG_SETTINGS_MENU', true);
}

include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

/**
 * A row of ws_board(): one person and today's cell.
 */
function dashboard_v2_team_parts_row($id, $name, $minutes, $capacity, $tasks = 1, $extra = array())
{
	$cell = array(
		'capacity' => $capacity,
		'minutes'  => $minutes,
		'tasks'    => array_fill(0, $tasks, array('id' => 1)),
		'leave'    => !empty($extra['leave']),
		'events'   => isset($extra['events']) ? $extra['events'] : array(),
	);

	return array(
		'person' => array('id' => $id, 'name' => $name, 'gone' => !empty($extra['gone']), 'presence' => 'online'),
		'cells'  => array($cell),
	);
}

// The part is in the registry and starts off.
function test_dashboard_v2_team_overloaded_in_the_registry()
{
	$parts = pg_dashboard_v2_card_parts();

	pg_assert_same(0, $parts['team']['overloaded']['default'] ?? null, 'Overloaded starts off');
	pg_assert_same(lang('Overloaded'), $parts['team']['overloaded']['label'] ?? null);
	pg_assert_same(array('overloaded' => false), pg_dashboard_v2_parts_on('team', null));
}

// Widget 30's rule: planned minutes over the day's capacity, above 100%,
// heaviest first; the reader, a person who left, one on leave or on a visit
// and a day with no capacity are not counted.
function test_dashboard_team_overloaded_rule()
{
	$rows = array(
		dashboard_v2_team_parts_row(1, 'Reader', 900, 480, 3),
		dashboard_v2_team_parts_row(2, 'Ada Lovelace', 648, 480, 4),
		dashboard_v2_team_parts_row(3, 'Exactly Full', 480, 480, 2),
		dashboard_v2_team_parts_row(4, 'Grace Hopper', 960, 480, 6),
		dashboard_v2_team_parts_row(5, 'On Leave', 900, 480, 3, array('leave' => true)),
		dashboard_v2_team_parts_row(6, 'Visiting', 900, 480, 3, array('events' => array(array('kind' => 'visit', 'title' => 'Acme', 'time' => '')))),
		dashboard_v2_team_parts_row(7, 'Left', 900, 480, 3, array('gone' => true)),
		dashboard_v2_team_parts_row(8, 'No Capacity', 300, 0, 1),
		dashboard_v2_team_parts_row(9, 'Just Over', 483, 480, 1),
		dashboard_v2_team_parts_row(10, 'Meeting Day', 600, 480, 1, array('events' => array(array('kind' => 'meeting', 'title' => 'Stand-up', 'time' => '09:00')))),
	);
	$rows[] = array('person' => array('id' => 11, 'name' => 'No Cell'), 'cells' => array());

	$over = pg_dashboard_team_overloaded($rows, 1);

	pg_assert_same(array('Grace Hopper', 'Ada Lovelace', 'Meeting Day', 'Just Over'), array_map(function ($item) {
		return $item['person']['name'];
	}, $over), 'heaviest first, only those above 100%');
	pg_assert_same(array(200, 135, 125, 101), array_column($over, 'load'));
	pg_assert_same(6, $over[0]['tasks']);
	pg_assert_same(4, $over[1]['tasks']);
	pg_assert_same(101, pg_dashboard_team_load(array('capacity' => 480, 'minutes' => 483)), '100.6% rounds to 101');
	pg_assert_same(100, pg_dashboard_team_load(array('capacity' => 480, 'minutes' => 482)), '100.4% rounds to 100, not over');
	pg_assert_same(0, pg_dashboard_team_load(array('capacity' => 0, 'minutes' => 300)));
	pg_assert_same(array(), pg_dashboard_team_overloaded(array(), 1));
}

// The part's rows: at most five, the person, "N tasks planned today" and the
// load at the end, each opening the planning board.
function test_dashboard_v2_team_overloaded_part()
{
	$over = array();
	foreach (array(210, 190, 160, 150, 140, 120) as $i => $load) {
		$over[] = array('person' => array('id' => $i + 2, 'name' => 'Person ' . $i, 'presence' => 'away'), 'load' => $load, 'tasks' => ($i === 1) ? 1 : 3);
	}

	$part = pg_dashboard_v2_team_overloaded($over);

	pg_assert_same(lang('Overloaded'), $part['title']);
	pg_assert_same(5, count($part['rows']), 'five at most');
	pg_assert_same('Person 0', $part['rows'][0]['text']);
	pg_assert_same(pg_dashboard_v2_person($over[0]['person']), $part['rows'][0]['person']);
	pg_assert_same(lang(array('string' => '{var:1} task{suffix:1} planned today', 'vars' => '3', 'suffix' => array('s'))), $part['rows'][0]['note']);
	pg_assert_same(lang(array('string' => '{var:1} task{suffix:1} planned today', 'vars' => '1', 'suffix' => array(''))), $part['rows'][1]['note'], 'one task');
	pg_assert_same(lang(array('string' => '{var:1}%', 'vars' => '210')), $part['rows'][0]['value']);
	pg_assert_same('workspace_board.php', $part['rows'][0]['url']);
	pg_assert_same('Person 4', $part['rows'][4]['text']);

	pg_assert_same(array(), pg_dashboard_v2_team_overloaded(array())['rows'], 'nobody over: no rows, nothing drawn');
}

// The part is read only while it is on, and widget 30 counts with the same
// rule.
function test_dashboard_v2_team_overloaded_read_only_when_on()
{
	$card = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/team.php');
	$widget = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_30.php');

	pg_assert_contains("if (!empty(\$parts['overloaded']))", $card);
	pg_assert_contains("pg_dashboard_team_overloaded(\$board['rows'], \$me)", $card);
	pg_assert_contains("pg_dashboard_team_overloaded(\$board['rows'], \$me)", $widget, 'widget 30 reads the shared rule');
}

// "Turn on the firewall" follows the off line only while the firewall is
// off, and only for a reader who may open the firewall settings.
function test_dashboard_v2_firewall_turn_on_link()
{
	$off = pg_dashboard_v2_firewall_mode('off', true);
	pg_assert_same(lang('The firewall is off: only sign-in lockouts are recorded.'), $off['text']);
	pg_assert_same(lang('Turn on the firewall'), $off['link']);
	pg_assert_same('settings_firewall.php#pgset-waf', $off['url']);

	$denied = pg_dashboard_v2_firewall_mode('off', false);
	pg_assert_same(lang('The firewall is off: only sign-in lockouts are recorded.'), $denied['text'], 'the line stays');
	pg_assert_same('', $denied['link'] . $denied['url'], 'no link for a reader who may not open the setting');

	foreach (array('monitor', 'block') as $mode) {
		$on = pg_dashboard_v2_firewall_mode($mode, true);
		pg_assert_same('', $on['text'] . $on['link'] . $on['url'], $mode . ': no line, no link');
	}
}

// The role: the card asks the firewall category's own gate (the settings
// dialog's manager door), only while the firewall is off; a role 2 reader
// opens it, a role 3 reader never gets the card at all.
function test_dashboard_v2_firewall_link_gate()
{
	$card = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/firewall.php');

	pg_assert_contains("\$may_open = pg_settings_may_open('firewall', \$user);", $card);
	pg_assert_contains("if ((int) \$user['role'] >= 3) {\n        return array('status' => 'denied');", $card, 'the card itself is a manager\'s');
	pg_assert_true(pg_settings_gate_open('', array('manager' => true)), 'a manager opens a category with no gate of its own');
	pg_assert_true(!pg_settings_gate_open('', array('manager' => false, 'workspace' => true, 'mail' => true)), 'a member does not');
}
