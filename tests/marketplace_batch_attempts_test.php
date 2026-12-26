<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the count of attempts of a marketplace batch: the lease counts
 * it before the marketplace is called, so a process that ends during the
 * call sends the batch as often as the limit says and no more, and what the
 * marketplace answers costs what it always cost.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _marketplace_batch_attempts_run(array $words)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/marketplace_queue_run.php') . ' ' . implode(' ', array_map('escapeshellarg', $words)) . ' 2>&1', $lines);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), implode(' ', $words) . ': ' . substr(implode("\n", $lines), 0, 500));

	return is_array($out) ? $out : null;
}

function test_marketplace_batch_attempts_process_that_ends_during_the_call()
{
	foreach (array('stock', 'falling', 'create', 'update') as $kind) {
		$out = _marketplace_batch_attempts_run(array('killed', $kind));

		if ($out === null) {
			continue;
		}

		pg_assert_same(6, count($out['told']), $kind . ': sent as often as the limit says');
		pg_assert_same(array('waiting', 1, ''), array($out['rows'][0][0], (int) $out['rows'][0][1], $out['rows'][0][2]), $kind . ': counted, and due again');
		pg_assert_same(array('failed', 6), array($out['rows'][7][0], (int) $out['rows'][7][1]), $kind . ': then failed, unsent');
		pg_assert_same('The job ended before the answer of the marketplace was recorded.', $out['rows'][7][2], $kind . ': with the reason');
	}
}

// The attempts a line had, and what each answer leaves: a refusal and a wait
// that was not the line's fault cost none, "ask later" costs one.
function test_marketplace_batch_attempts_answers_cost_what_they_did()
{
	foreach (array(
		array('stock', 2, 'refused', 'failed', 2), array('create', 2, 'refused', 'failed', 2), array('update', 2, 'refused', 'failed', 2),
		array('stock', 2, 'later', 'waiting', 3), array('create', 2, 'later', 'waiting', 3), array('update', 2, 'later', 'waiting', 3),
		array('stock', 5, 'later', 'failed', 6),
		array('stock', 2, 'deferred', 'waiting', 2),
		array('stock', 2, 'left_out', 'failed', 2), array('update', 2, 'left_out', 'failed', 2),
		// Its last try: a refusal must not look like tries used up, which
		// mp_sync_revive() sends again.
		array('stock', 5, 'refused', 'failed', 5), array('stock', 5, 'left_out', 'failed', 5),
	) as $case) {
		$out = _marketplace_batch_attempts_run(array('answered', $case[0], (string) $case[1], $case[2]));

		if ($out !== null) {
			pg_assert_same(array($case[3], $case[4]), array($out['row'][0], (int) $out['row'][1]), implode(' ', $case));
		}
	}
}
