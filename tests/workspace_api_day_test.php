<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace API's plan items and the owner's day
 * (includes/workspace/api_day.php): the field a refused plan item write
 * names and the tasks the day lists as due.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// A timed item whose end comes before its start on the same day is refused on
// its times: the end time is the field to change, not the end date.
function test_ws_api_plan_item_refused_end_names_the_time_on_one_day()
{
	$timed = array('kind' => 'meeting', 'all_day' => 0, 'start' => '2026-12-07', 'end' => '2026-12-07', 'start_time' => '14:00', 'end_time' => '10:00');

	pg_assert_same('end_time', ws_api_plan_item_refused_field('end', $timed), 'one day, timed: the end time');
	pg_assert_same('end_time', ws_api_plan_item_refused_field('end', array('end' => '') + $timed), 'no end day is the start day');
	pg_assert_same('end_date', ws_api_plan_item_refused_field('end', array('end' => '2026-12-06') + $timed), 'an end day before the start day: the end date');
	pg_assert_same('end_date', ws_api_plan_item_refused_field('end', array('all_day' => 1, 'end' => '2026-12-06') + $timed), 'all day: the end date');
	pg_assert_same('end_date', ws_api_plan_item_refused_field('end', array('kind' => 'leave', 'end' => '2026-12-06') + $timed), 'leave is all day');
	pg_assert_same('end_date', ws_api_plan_item_refused_field('end'), 'without the request: the end date');
	pg_assert_same('start_date', ws_api_plan_item_refused_field('start', $timed), 'the start keeps its name');
}

function test_ws_api_plan_item_refusal_hands_the_request_over()
{
	$fn = new ReflectionFunction('ws_api_plan_item_refused');
	$source = implode('', array_slice(file($fn->getFileName()), $fn->getStartLine() - 1, $fn->getEndLine() - $fn->getStartLine() + 1));

	pg_assert_true(strpos($source, 'ws_api_plan_item_refused_field($result[\'field\'], $data)') !== false, 'the refusal reads the request');
	pg_assert_same(2, $fn->getNumberOfParameters(), 'the routes hand the request over');
}
