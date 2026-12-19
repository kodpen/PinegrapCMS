<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in what an assistant is told of a talk
 * (includes/workspace/assistant_talk_told.php): a read of the talk that
 * filters most of a page of rows away still reads on to older lines, and
 * a limit only shown is not said to be "set".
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_assistant_talk_told_hunt_read_goes_on_past_a_filtered_page()
{
	// A full page of rows read, none asked on the place looked for.
	$ids = range(500, 301);
	$next = ws_talk_read_next(array('lines' => array(), 'more' => false), $ids, 200);

	pg_assert_true($next['more'], 'older rows are left to read');
	pg_assert_same(301, $next['before'], 'read on from before the oldest row read');

	// A short page: the talk's start was reached.
	$short = ws_talk_read_next(array('lines' => array(array('id' => 12)), 'more' => false), array(14, 13, 12), 200);
	pg_assert_false($short['more']);
	pg_assert_same(0, $short['before']);

	// Picked to the most: before the last line picked.
	$full = ws_talk_read_next(array('lines' => array(array('id' => 90), array('id' => 80)), 'more' => true), range(100, 60), 200);
	pg_assert_true($full['more']);
	pg_assert_same(80, $full['before']);

	pg_assert_contains('ws_talk_read_next(', pg_test_function_source('ws_talk_read_lines'));
}

function test_workspace_assistant_talk_told_hunt_shown_limit_is_not_said_set()
{
	pg_assert_contains("\$view['cut'] && (\$parsed['do'] === 'set')", pg_test_function_source('ws_talk_limit_set'), 'only a value just set is said to be cut');
}
