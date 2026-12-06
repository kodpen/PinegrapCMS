<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the push pending list inside a person's quiet hours
 * (pg_panel_push_held() in includes/panel/notifications.php): a Workspace
 * bell row is left out of the banners while its own push is held for the
 * range's end; panel rows are not, and nothing is held outside the range.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');

function test_push_held_workspace_row_inside_quiet_hours()
{
	pg_assert_true(pg_panel_push_held(array('action' => 'workspace'), 3600), 'workspace row while quiet');
}

function test_push_held_nothing_outside_quiet_hours()
{
	pg_assert_false(pg_panel_push_held(array('action' => 'workspace'), 0), 'workspace row outside the range');
}

function test_push_held_panel_rows_stay()
{
	pg_assert_false(pg_panel_push_held(array('action' => 'order'), 3600), 'order row while quiet');
	pg_assert_false(pg_panel_push_held(array('action' => 'form'), 3600), 'form row while quiet');
	pg_assert_false(pg_panel_push_held(array(), 3600), 'row with no action');
	pg_assert_false(pg_panel_push_held('not a row', 3600), 'not a row');
}

// The pending action asks the quiet range once and skips the legacy
// Workspace list while it runs.
function test_push_pending_reads_quiet_hours()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');

	pg_assert_true(strpos($source, 'ws_quiet_hours_delay($user[\'id\'])') !== false, 'quiet range asked');
	pg_assert_true(strpos($source, 'pg_panel_push_held($notification, $quiet)') !== false, 'rows filtered');
	pg_assert_true(strpos($source, '($quiet <= 0) && (count($array) < 3)') !== false, 'legacy list skipped while quiet');
}
