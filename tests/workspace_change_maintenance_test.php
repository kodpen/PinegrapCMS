<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the maintenance page turned on as a change
 * (includes/workspace/change_maintenance.php, pg_maintenance_write()): only a
 * person applies it, one function writes the mode, Undo opens the site again
 * while it is closed and never against what somebody chose since.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_leave.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_standing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/proposals.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function _change_maintenance_types()
{
	return ws_mp_kinds(true) + ws_change_types();
}

function _change_maintenance_scenes()
{
	static $scenes = null;

	if ($scenes === null) {
		$scenes = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_maintenance_run.php')), true);
		pg_assert_true(is_array($scenes), 'the scenes ran');
	}

	return $scenes;
}

// No leave, tier, job, flow, scheduled or bulk change closes a site.
function test_change_maintenance_only_a_person_presses()
{
	$types = _change_maintenance_types();
	$row = array('record_type' => 'maintenance_page', 'action' => 'update', 'record_id' => 1, 'fields' => json_encode(array(array('name' => 'on', 'from' => 0, 'to' => 1))));

	pg_assert_same(true, ws_change_person_only('maintenance_page', $types));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('maintenance_page', 'update', array('on'), $types));
	pg_assert_same('asks', ws_talk_leave_kinds()['maintenance_page']);
	pg_assert_same(false, ws_talk_leave_may('maintenance_page', 'update', array('on'), $types));
	pg_assert_same(false, ws_agent_applies_at_once(array($row), WS_TIER_IRREVERSIBLE, $types));
	pg_assert_same('', ws_assist_area_of('maintenance_page', 'update'));
	pg_assert_same(false, in_array('maintenance_page', ws_bulk_types(), true));
	pg_assert_true(in_array('maintenance_page', ws_scheduled_change_skipped(), true));
	pg_assert_contains("'maintenance_page'", pg_test_function_source('ws_scheduled_record_types'));
	pg_assert_same(array('update'), $types['maintenance_page']['actions']);
	pg_assert_same(array('on'), array_keys($types['maintenance_page']['fields']));
}

// An application holds no door to it, in a chain neither.
function test_change_maintenance_no_application_proposes()
{
	$types = _change_maintenance_types();
	$change = array('type' => 'maintenance_page', 'id' => 1, 'fields' => array('on' => true));

	pg_assert_same(0, ws_proposal_closed_change(array($change), $types));
	pg_assert_same(0, ws_proposal_closed_change(array(array('chain' => array($change))), $types));
	pg_assert_same(1, ws_ai_standing_id('maintenance_page'));
}

function test_change_maintenance_who_may()
{
	foreach (array(0 => true, 1 => true, 2 => true, 3 => false) as $role => $may) {
		pg_assert_same($may, ws_ai_tw_allowed(array('id' => 4, 'role' => $role, 'member' => true), 'maintenance_page', 1), 'role ' . $role);
	}

	$scenes = _change_maintenance_scenes();
	pg_assert_same(true, $scenes['open'], 'opening the site is not proposed');
	pg_assert_same(true, $scenes['member']);
	pg_assert_same('', $scenes['may']);
}

// The settings row holds keys: the record is the mode alone.
function test_change_maintenance_record_is_the_mode_alone()
{
	$scenes = _change_maintenance_scenes();
	pg_assert_same(array('id', '__on', '__mode', '__until'), array_keys($scenes['record']));
	pg_assert_same(null, $scenes['other id']);
	pg_assert_same(0, $scenes['ended'], 'a mode whose end has passed is off');
}

function test_change_maintenance_on_and_undone()
{
	$scenes = _change_maintenance_scenes();
	pg_assert_same(array(true, '1/0/203.0.113.7', 1, array('update config 0'), 1, 0, 5), $scenes['on'], 'on, told once, no longer the design\'s to end');
	pg_assert_same(array(false, '1/0/203.0.113.7'), $scenes['on twice']);
	pg_assert_same(array(true, '0/0/203.0.113.7', array('update config 0', 'update config 0'), 2, 0), $scenes['undo']);
	pg_assert_same(array(false, '0/0/203.0.113.7'), $scenes['undo twice']);
	pg_assert_same(array(false, '1/0/203.0.113.7'), $scenes['undo, a site member']);
	pg_assert_same(array(true, '1/0/203.0.113.7', 'Maintenance mode was switched on by the Site keeper, as its emergency step says.', true, '0/0/203.0.113.7'), $scenes['by the keeper'], 'the log names it, and a person takes it back');
	pg_assert_same(array('1/0/203.0.113.7', true, true), $scenes['an end ahead'], 'it does not open by itself; the end comes back');
	pg_assert_same(array(true, '1/0/203.0.113.7', true, true), $scenes['ended, on']);
}

function test_change_maintenance_undo_keeps_a_later_choice()
{
	$scenes = _change_maintenance_scenes();
	pg_assert_same(array(false, '0/0/203.0.113.7'), $scenes['off by hand']);
	pg_assert_same(array(false, '1/0/203.0.113.7'), $scenes['off and on by hand'], 'closed again by a person: it stays closed');
	pg_assert_same(array(false, true), $scenes['an end by hand']);
	pg_assert_same(array(true, '0/0/203.0.113.7'), $scenes['card saved as it was'], 'another setting saved on that screen is no choice about the mode');
	pg_assert_same(array(false, '0/0/203.0.113.7'), $scenes['opened elsewhere']);
	pg_assert_same(array(false, '1/0/203.0.113.7', true, '0/0/203.0.113.7'), $scenes['the first of two']);
}

function test_change_maintenance_refused_leaves_nothing_half_done()
{
	$scenes = _change_maintenance_scenes();
	pg_assert_same(array(false, '1/0/203.0.113.7', array()), $scenes['already on']);
	pg_assert_same(array(false, true, false, '0/0/203.0.113.7', array(), array(), 0), $scenes['row not written']);
	pg_assert_same(array(false, '0/0/203.0.113.7', array()), $scenes['mark not written'], 'no way back: not turned on');
	pg_assert_same(array(false, '1/0/203.0.113.7'), $scenes['undo not written']);
	pg_assert_same(array(true, '0/0/203.0.113.7'), $scenes['undo again'], 'and it can be pressed again');
	pg_assert_same(array(false, '1/0/203.0.113.7', 0), $scenes['closed by hand at the press'], 'the person\'s, not the change\'s');
}

// Undone whoever pressed Apply, by what was kept with the change alone.
function test_change_maintenance_undo_is_offered()
{
	$types = _change_maintenance_types();
	$row = array('record_type' => 'maintenance_page', 'action' => 'update', 'record_id' => 1, 'status' => 'applied', 'applied_by_kind' => 'user', 'decided_at' => time(),
		'fields' => json_encode(array(array('name' => 'on', 'from' => 0, 'to' => 1))), 'snapshot' => json_encode(array('task_undo' => array('mark' => str_repeat('a1', 16), 'on' => 0, 'until' => 0))));

	pg_assert_true(ws_agent_undo_open($row, time(), $types));
	pg_assert_true(ws_agent_undo_reverse($row, $types) !== null);
	pg_assert_same(null, ws_agent_undo_reverse(array('snapshot' => '') + $row, $types), 'nothing kept, nothing to offer');
	pg_assert_same(false, ws_change_no_way_back($row, $types), 'the card does not say it is for good');
}

// The way back is not held by the page it takes away: only page renders ask
// the gate, not the panel, the Workspace's screen or the address Undo posts to.
function test_change_maintenance_undo_door_is_open_while_closed()
{
	foreach (array('api.php', 'workspace.php', 'index.php', 'init.php', 'includes/workspace/actions.php', 'includes/workspace/bootstrap.php') as $file) {
		pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'pg_maintenance_gate('), $file);
	}

	pg_assert_contains('ws_mp_undo(', pg_test_function_source('ws_ai_tw_undo'));
}

// One function writes the mode for the card and the change.
function test_change_maintenance_one_writer()
{
	$card = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/maintenance.save.php');
	pg_assert_contains('pg_maintenance_write(', $card);
	pg_assert_same(false, strpos($card, "maintenance_mode = '"));
	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_maintenance.php'), 'UPDATE '));
}
