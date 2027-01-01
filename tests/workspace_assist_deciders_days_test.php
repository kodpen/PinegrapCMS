<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an assistant's job that waits while the people who decide on it
 * change (includes/workspace/assist_deciders.php, assist_deciders_told.php,
 * assist_decide_record.php, assist_card.php): no approval is lost or counted
 * for what is closed, and the card, the line in the bell and a refusal say
 * who stands in the way.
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
require_once(__DIR__ . '/helpers/php_run.php');

// Five people who each approve 120 proposals write more lines than the log
// keeps of a job's work: none of the approvals goes, nor the line that starts
// them again.
function test_workspace_assist_deciders_days_log_keeps_approvals()
{
	$log = ws_assist_log_add(array(), 'not_applied', array('change' => 1, 'waits' => 1), 0, 0, 1);
	$lines = array();

	foreach (array(4, 5, 6, 7, 8) as $by) {
		for ($change = 1; $change <= 120; $change++) {
			$lines[] = array('t' => 1, 'kind' => 'approved', 'values' => array('change' => $change, 'by' => $by), 'tokens' => 0, 'item' => 0);
		}
	}

	$log = ws_assist_log_add(array_merge($log, $lines), 'decided', array('change' => 1, 'status' => 'applied'), 0, 0, 2);

	pg_assert_same(602, count($log));
	pg_assert_same('not_applied', $log[0]['kind']);
	pg_assert_same(array(4, 5, 6, 7, 8), ws_assist_approvals_of($log, 1));
	pg_assert_same(array(4, 5, 6, 7, 8), ws_assist_approvals_of($log, 120));

	// What is no decision of a person is held to the limit as before.
	for ($i = 1; $i <= WS_ASSIST_LOG_LINES + 5; $i++) {
		$log[] = array('t' => 3, 'kind' => 'decided', 'values' => array('change' => $i, 'status' => 'applied'), 'tokens' => 0, 'item' => 0);
	}

	$log = ws_assist_log_add($log, 'ended', array('outcome' => 'changed'), 0, 0, 4);
	pg_assert_same(601 + WS_ASSIST_LOG_LINES, count($log));
	pg_assert_same(array(4, 5, 6, 7, 8), ws_assist_approvals_of($log, 60));
	pg_assert_same('ended', $log[count($log) - 1]['kind']);

	// Shortened in place of the text it was read as, or a line another press
	// added meanwhile would go.
	pg_assert_contains('WHERE id = ? AND log = ?', pg_test_function_source('ws_assist_log'));
}
