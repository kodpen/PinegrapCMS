<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Flows that have run for a while (#19186, #19187, #19188, #19189): a flow
 * whose runs were swept says so, a start whose record is gone is named and
 * told of once, failed runs are found and tried again together, and what is
 * kept of a person goes with them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_flows_upkeep_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// #19186: "Not run yet" only where it is known; else the days runs are kept,
// and the day of the last start on its own where the anchor knows it.
function test_workspace_flows_upkeep_no_run_text()
{
	$now = mktime(12, 0, 0, 12, 24, 2026);
	$day = 86400;

	pg_assert_same('Not run yet', ws_flow_no_run_text(false, 0, 0, $now), 'never published');
	pg_assert_same('Not run yet', ws_flow_no_run_text(false, $now - 29 * $day, 0, $now), 'published within the days runs are kept');
	pg_assert_same('No run in the last 30 days', ws_flow_no_run_text(false, $now - 90 * $day, 0, $now));

	$started = mktime(9, 0, 0, 11, 19, 2026);
	pg_assert_same('No run in the last 30 days; last started on ' . pg_short_time_text($started, 'date'), ws_flow_no_run_text(false, $now - 90 * $day, $started, $now), 'the site\'s own date form');
	pg_assert_same('No run to show', ws_flow_no_run_text(true, $now - 90 * $day, 0, $now), 'a run the person may not read is not "none"');

	pg_assert_contains("ws_flows_no_run_texts(", workspace_flows_upkeep_test_source('ws_flow_list_words'), 'the flow opened');
	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	pg_assert_contains("'no_run'       => \$no_run[(int) \$row['id']] ?? ''", $actions, 'the Flows list');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_contains("flow.no_run || t('fl_list_never')", $js);
	pg_assert_contains('none: noRunText()', $js);
}
