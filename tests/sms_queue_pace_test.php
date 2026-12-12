<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pace of the SMS queue: what one pass of pg_sms_queue_run()
 * may still take (a time budget, marketing messages capped per pass, service
 * messages first), how many numbers of a campaign are sent before their
 * messages expire, and a campaign's result without its expired messages
 * counted as queued. No database and no provider.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');

// Inside the budget and under the marketing cap: both lanes, service first.
function test_sms_queue_pass_lanes_both_while_under_the_cap()
{
	pg_assert_same(pg_sms_queue_lanes(), pg_sms_queue_pass_lanes(0, 0.0, 15));
	pg_assert_same(pg_sms_queue_lanes(), pg_sms_queue_pass_lanes(59, 14.9, 15));
}

// Sixty marketing messages taken: only service messages for the rest of the
// pass, which a waiting code still reaches.
function test_sms_queue_pass_lanes_service_only_at_the_cap()
{
	$lanes = pg_sms_queue_lanes();

	pg_assert_same(60, pg_sms_queue_marketing_per_pass());
	pg_assert_same(array($lanes[0]), pg_sms_queue_pass_lanes(60, 3.0, 15));
	pg_assert_same(array($lanes[0]), pg_sms_queue_pass_lanes(61, 3.0, 15));
}

// The time budget ends the pass whatever was taken; no fixed count of ten.
function test_sms_queue_pass_lanes_none_past_the_budget()
{
	pg_assert_same(array(), pg_sms_queue_pass_lanes(0, 15.0, 15));
	pg_assert_same(array(), pg_sms_queue_pass_lanes(0, 20.5, 15));
	pg_assert_same(pg_sms_queue_lanes(), pg_sms_queue_pass_lanes(10, 1.0, 15), 'an eleventh message is taken');
}

// With the general job every minute and sixty marketing messages a pass, the
// six hours of a campaign message reach 21,600 numbers.
function test_sms_campaign_reach_within_the_expiry()
{
	pg_assert_same(21600, pg_sms_campaign_reach(50000));
	pg_assert_same(21600, pg_sms_campaign_reach(21601));
	pg_assert_same(21600, pg_sms_campaign_reach(21600));
	pg_assert_same(500, pg_sms_campaign_reach(500));
	pg_assert_same(0, pg_sms_campaign_reach(0));
}

// The pace and the job's interval are parameters: a pass every five minutes
// reaches a fifth of it.
function test_sms_campaign_reach_other_pace()
{
	pg_assert_same(4320, pg_sms_campaign_reach(50000, 60, 300, 21600));
	pg_assert_same(3600, pg_sms_campaign_reach(50000, 10, 60, 21600));
	pg_assert_same(50000, pg_sms_campaign_reach(50000, 60, 0, 21600), 'no interval: no estimate cut');
}

// Expired messages are neither queued, waiting nor failed in the result.
function test_sms_campaign_result_counts_leave_expired_out()
{
	$counts = pg_sms_campaign_result_counts(5000, array('sent' => 3500, 'queued' => 10, 'sending' => 2, 'failed' => 30, 'uncertain' => 1, 'expired' => 1457));

	pg_assert_same(array('queued' => 3543, 'sent' => 3500, 'waiting' => 12, 'failed' => 31, 'expired' => 1457), $counts);
}

function test_sms_campaign_result_counts_without_expired()
{
	$counts = pg_sms_campaign_result_counts(40, array('sent' => 40));

	pg_assert_same(array('queued' => 40, 'sent' => 40, 'waiting' => 0, 'failed' => 0, 'expired' => 0), $counts);
	pg_assert_same(0, pg_sms_campaign_result_counts(3, array('expired' => 9))['queued'], 'never below zero');
}

// The job and Run now call the pass by its time budget alone.
function test_sms_queue_run_called_by_time_budget()
{
	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/job.php'), 'pg_sms_queue_run(15, $sms_marketing)') !== false, 'job.php');
	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/messages_sends.php'), 'pg_sms_queue_run(20)') !== false, 'Run now');
}
