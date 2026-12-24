<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a job that writes the repeats that have come due in batches
 * (pg_cron_due_batch(), includes/fn/cron.php): it asks to come back while
 * repeats are left, looks past the ones that fail, and never asks for ever.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cron.php');

// One job run over $repeats (true: it can be written, false: it fails), the
// oldest first as the ERP's own run reads them. Written ones leave the list.
function cron_due_batch_run(array &$repeats, array &$limits = array())
{
	return pg_cron_due_batch(function ($limit) use (&$repeats, &$limits) {
		$limits[] = $limit;
		$round = array('written' => 0, 'skipped' => 0, 'errors' => array());

		foreach (array_slice($repeats, 0, $limit, true) as $id => $good) {
			if ($good) {
				$round['written']++;
				unset($repeats[$id]);
			} else {
				$round['errors'][] = '#' . $id;
			}
		}

		return $round;
	}, function () use (&$repeats) {
		return count($repeats);
	}, 50);
}

// Eighty flats, a repeating invoice each, due on one day: thirty were
// written and mailed a day late, every month.
function test_cron_due_batch_eighty_repeats_come_back_for_the_rest()
{
	$repeats = array_fill(1, 80, true);

	$first = cron_due_batch_run($repeats);
	pg_assert_same(50, $first['written'], 'a batch');
	pg_assert_true($first['more'], 'thirty are left');

	$second = cron_due_batch_run($repeats);
	pg_assert_same(30, $second['written'], 'the rest');
	pg_assert_false($second['more'], 'nothing is left');
}

function test_cron_due_batch_failing_repeats_do_not_ask_again()
{
	$repeats = array(1 => false, 2 => true, 3 => false);
	$run = cron_due_batch_run($repeats);

	pg_assert_same(1, $run['written'], 'the good one');
	pg_assert_same(array('#1', '#3'), $run['errors'], 'the failing ones are said');
	pg_assert_false($run['more'], 'and wait for the next day');
}

// Failing repeats keep their old date, so they stay first in the list.
function test_cron_due_batch_looks_past_a_batch_that_only_fails()
{
	$repeats = array_fill(1, 60, false) + array_fill(61, 10, true);
	$limits = array();
	$run = cron_due_batch_run($repeats, $limits);

	pg_assert_same(array(50, 100), $limits, 'the second look reaches further');
	pg_assert_same(10, $run['written'], 'the good ones behind them are written');
	pg_assert_same(60, count($run['errors']), 'each failure is said once');
	pg_assert_false($run['more'], 'nothing that can be written is left');
}

function test_cron_due_batch_nothing_due()
{
	$repeats = array();
	$run = cron_due_batch_run($repeats);

	pg_assert_same(0, $run['written'], 'nothing');
	pg_assert_false($run['more'], 'nothing to come back for');
}

// A row another run holds is neither written nor failed: no reason to come
// back every minute.
function test_cron_due_batch_without_progress_does_not_ask_again()
{
	$run = pg_cron_due_batch(function ($limit) {
		return array('written' => 0, 'skipped' => 0, 'errors' => array());
	}, function () {
		return 3;
	}, 50);

	pg_assert_false($run['more'], 'no progress, no hurry');
}

function test_cron_due_batch_both_recurring_jobs_come_back()
{
	foreach (array('erp_invoice_recurring_job', 'erp_expense_recurring_job') as $job) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $job . '.php');

		pg_assert_contains('pg_cron_due_batch(', $source, $job . ' runs in batches');
		pg_assert_contains("pg_cron_due_again('" . $job . "', 60)", $source, $job . ' comes back in a minute');
	}
}
