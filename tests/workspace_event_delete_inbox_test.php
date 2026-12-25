<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Starting soon" lines of a plan item that is deleted
 * (includes/workspace/schedule.php): they go with the item, so the inbox
 * badge does not count a line nobody can see.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function test_ws_event_delete_takes_its_inbox_lines_away()
{
	$source = pg_test_function_source('ws_event_delete');
	$lines = strpos($source, "ws_inbox_delete(\"kind = 'meeting_soon' AND event_id = '\" . (int) \$event_id . \"'\")");

	pg_assert_true($lines !== false, 'the lines go through ws_inbox_delete(), which tells the bell and the apps');
	pg_assert_true(strpos($source, 'ws_can_edit_event(') < $lines, 'only once the person may delete the item');
	pg_assert_true(strpos($source, 'ws_meetings_ready()') !== false, 'the column may not be there before the upgrade');
}
