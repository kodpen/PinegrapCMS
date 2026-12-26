<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for workspace.flow.changed (includes/workspace/flow_change_events.php):
 * the body, the name only for a flow published once with a public home
 * channel, the catalogue line and scope, and, read from the source, that
 * each move of a flow (made, published, paused, resumed, deleted) is
 * announced once, after the write that made it took the row.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_versions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_change_events.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/webhook_payloads.php');

// The source of a function, comments taken out.
function ws_flow_change_events_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());
	$source = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

	return (string) preg_replace('~^\s*(//|\*|/\*).*$~m', '', $source);
}

// A flow row as a move leaves it.
function ws_flow_change_events_test_flow($extra = array())
{
	return $extra + array('id' => '9', 'owner_id' => '12', 'channel_id' => '14', 'name' => 'New order follow-up', 'status' => 'live', 'version_id' => '31');
}

// The body, in the order of its catalogue fields, with the name only with words.
function test_workspace_flow_change_events_body()
{
	$body = ws_flow_changed_body(ws_flow_change_events_test_flow(), 5, 'published', 12, true);

	pg_assert_same(array('id' => 9, 'channel_id' => 14, 'name' => 'New order follow-up', 'change' => 'published', 'status' => 'live', 'version' => 5, 'owner_id' => 12, 'by' => 12), $body);
	pg_assert_same(array_keys(ws_webhook_event_payloads()['workspace.flow.changed']['fields']), array_keys($body), 'the catalogue\'s fields');

	$made = ws_flow_changed_body(ws_flow_change_events_test_flow(array('channel_id' => '0', 'status' => 'draft', 'version_id' => '0')), null, 'made', 12, false);
	pg_assert_same(null, $made['channel_id'], 'no home channel');
	pg_assert_same(null, $made['name'], 'no words');
	pg_assert_same(null, $made['version'], 'not published yet');
}

// The name goes out only for a flow published once whose home is public.
function test_workspace_flow_change_events_words()
{
	$public = array('id' => 14, 'kind' => 'public');

	pg_assert_true(ws_flow_changed_words(ws_flow_change_events_test_flow(), $public));
	pg_assert_false(ws_flow_changed_words(ws_flow_change_events_test_flow(array('version_id' => '0')), $public), 'a draft never published');
	pg_assert_false(ws_flow_changed_words(ws_flow_change_events_test_flow(), array('id' => 14, 'kind' => 'private')), 'a private home');
	pg_assert_false(ws_flow_changed_words(ws_flow_change_events_test_flow(), null), 'no home');
}

// A flow another request deleted meanwhile tells only its deletion: a
// publish, pause or resume whose row is binned when read again is not
// announced after the deletion was.
function test_workspace_flow_change_events_binned_tells_only_deleted()
{
	foreach (ws_flow_change_kinds() as $change) {
		pg_assert_same($change === 'deleted', ws_flow_change_told($change, 'binned'), $change . ' on a binned flow');
	}

	pg_assert_true(ws_flow_change_told('published', 'live'));
	pg_assert_true(ws_flow_change_told('paused', 'paused'));
	pg_assert_true(ws_flow_change_told('made', 'draft'));
	pg_assert_false(ws_flow_change_told('renamed', 'live'), 'an unknown change');

	$source = ws_flow_change_events_test_source('ws_flow_announce_changed');
	pg_assert_true(strpos($source, "ws_flow_change_told(\$change, \$flow['status'])") !== false, 'the announcer asks it of the row read again');
}

// In the catalogue with its scope, short enough for the queue, never
// recorded for the workspace, and announced only for a known change.
function test_workspace_flow_change_events_catalogue()
{
	$event = 'workspace.flow.changed';

	pg_assert_true(isset(ws_webhook_events()[$event]), 'listed');
	pg_assert_same('workspace:read', ws_webhook_event_scopes()[$event]);
	pg_assert_true(strlen($event) <= 50, 'fits api_webhook_queue.event');
	pg_assert_false(in_array($event, pg_event_workspace_events(), true), 'not recorded for the workspace');
	pg_assert_same(array('made', 'published', 'paused', 'resumed', 'taken_over', 'deleted'), ws_flow_change_kinds());
	pg_assert_contains('in_array((string) $change, ws_flow_change_kinds(), true)', ws_flow_change_events_test_source('ws_flow_announce_changed'));
}

// Each move announces once, after the write that made it took the row.
function test_workspace_flow_change_events_each_move_once()
{
	$moves = array(
		'ws_flow_save'    => array("ws_flow_announce_changed(\$flow_id, 'made', (int) \$viewer['id']);", 'mysqli_insert_id(db::$con)'),
		'ws_flow_publish' => array("ws_flow_announce_changed(\$flow_id, 'published', (int) \$viewer['id']);", "UPDATE ws_flows SET status = 'live'"),
		'ws_flow_pause_write' => array("ws_flow_announce_changed(\$flow['id'], 'paused', (int) \$by);", 'mysqli_affected_rows(db::$con) < 1'),
		'ws_flow_resume'  => array("ws_flow_announce_changed(\$flow['id'], 'resumed', (int) \$viewer['id']);", 'mysqli_affected_rows(db::$con) < 1'),
		'ws_flow_bin_write' => array("ws_flow_announce_changed(\$flow['id'], 'deleted', (int) \$by);", '$binned = ((int) mysqli_affected_rows(db::$con) === 1);'),
	);

	foreach ($moves as $function => $expect) {
		$source = ws_flow_change_events_test_source($function);
		$write = strpos($source, $expect[1]);
		$announced = strpos($source, $expect[0]);

		pg_assert_same(1, substr_count($source, 'ws_flow_announce_changed('), $function . ': one place');
		pg_assert_true(($write !== false) && ($announced > $write), $function . ': after its write');
	}

	// A draft saved again is no move; a delete another request made first
	// is not told twice.
	$save = ws_flow_change_events_test_source('ws_flow_save');
	pg_assert_true(strpos($save, 'ws_flow_announce_changed(') < strpos($save, 'draft_rev = draft_rev + 1'), 'only the new flow');
	pg_assert_contains('if ($binned) {', ws_flow_change_events_test_source('ws_flow_bin_write'));

	// Only this file announces it.
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		if (basename($file) !== 'flow_change_events.php') {
			pg_assert_same(0, substr_count((string) file_get_contents($file), "pg_announce('workspace.flow.changed'"), basename($file) . ' does not announce it');
		}
	}
}
