<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hours of a consultancy on their way from the Workspace's
 * tasks to an ERP invoice (includes/workspace/task_time.php): what an hour
 * comes to on the invoice line, what the channel's card says of an invoice
 * and which days its draft form opens with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

// An hour at 1,500.00 split over three tasks was billed 1,485.00: each third
// of an hour went on its line as 0.33.
function test_hourly_consultant_split_hour_is_billed_as_an_hour()
{
	$sum = 0;

	foreach (array(20, 20, 20) as $minutes) {
		$sum += erp_line_total(150000, ws_task_time_hours($minutes));
	}

	pg_assert_true(abs($sum - 150000) <= 15, 'three times twenty minutes: ' . $sum);
	pg_assert_same(2505, erp_line_total(150000, ws_task_time_hours(1)), 'one minute');
}

// The quantity the line is stored with is the quantity it was priced with.
function test_hourly_consultant_hours_keep_the_stored_places()
{
	foreach (array(1, 7, 20, 50, 100, 1000) as $minutes) {
		pg_assert_same(erp_quantity_round($minutes / 60), ws_task_time_hours($minutes), $minutes . ' minutes');
	}
}
