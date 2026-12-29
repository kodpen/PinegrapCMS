<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * A scheduled job joins the general job's list when its feature is switched
 * on (pg_cron_job_join()), and stays off where a person switched it off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The functions that put a job in the list, and the job of each.
function settings_job_joined_doors()
{
	return array(
		'pg_iys_job_switch_on'               => array('includes/iys/settings.php', 'iys_job'),
		'pg_ga_job_switch_on'                => array('includes/fn/google_analytics.php', 'google_analytics_job'),
		'pg_gsc_job_switch_on'               => array('includes/fn/search_console.php', 'seo_search_job'),
		'pg_return_reminder_job_switch_on'   => array('includes/fn/returns.php', 'return_reminder_job'),
		'pg_product_feed_job_switch_on'      => array('includes/fn/product_feeds.php', 'product_feed_job'),
		'pg_shipment_tracking_job_switch_on' => array('includes/fn/shipment_tracking.php', 'shipment_tracking_job'),
		'pg_workspace_job_switch_on'         => array('includes/fn/workspace_job.php', 'workspace_recurring_job'),
		'erp_stock_plan_job_switch_on'       => array('includes/erp/stock_plan.php', 'erp_stock_plan_job'),
	);
}

function settings_job_joined_body($file, $function)
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap' . '/' . $file);
	$from = strpos($source, 'function ' . $function . '(');

	pg_assert_true($from !== false, $function);

	return substr($source, $from, strpos($source, "\n}", $from) - $from);
}

function test_a_job_joins_the_list_once()
{
	pg_assert_same('backup_job,iys_job', pg_cron_list_with_job('backup_job', 'iys_job', false));
	pg_assert_same('iys_job', pg_cron_list_with_job('', 'iys_job', false));
	pg_assert_same(null, pg_cron_list_with_job('backup_job, iys_job', 'iys_job', false), 'in the list already: nothing to write');
}

function test_a_job_switched_off_stays_off_while_its_feature_stays_on()
{
	pg_assert_same(null, pg_cron_list_with_job('backup_job', 'iys_job', true));
	pg_assert_same(null, pg_cron_list_with_job('', 'iys_job', true));
}

function test_every_door_goes_through_the_one_rule()
{
	foreach (settings_job_joined_doors() as $function => $door) {
		$body = settings_job_joined_body($door[0], $function);

		$body = str_replace('PG_WORKSPACE_JOB,', "'workspace_recurring_job',", $body);
		pg_assert_contains("pg_cron_job_join('" . $door[1] . "', ", $body, $function);
		pg_assert_true(strpos($body, 'UPDATE config') === false, $function . ' writes no list of its own');
	}
}

// The list is read when it is written: as it stood when the request began,
// one save that switched two features on kept the second one's job alone.
function test_the_rule_reads_the_list_as_it_is_now()
{
	$body = settings_job_joined_body('includes/fn/cron.php', 'pg_cron_job_join');

	pg_assert_contains('SELECT job_dispatch_enabled, job_dispatch FROM config', $body);
	pg_assert_true(strpos($body, 'JOB_DISPATCH') === false);
}

function test_the_connections_say_whether_they_were_on()
{
	pg_assert_contains("pg_iys_job_switch_on(\$was_on)", settings_job_joined_body('includes/iys/settings.php', 'pg_iys_settings_save'));
	pg_assert_contains("pg_ga_job_switch_on(\$state['property'] !== '')", settings_job_joined_body('includes/fn/google_analytics.php', 'pg_ga_save_from_screen'));
	pg_assert_contains("pg_gsc_job_switch_on(\$before['property'] !== '')", settings_job_joined_body('includes/fn/search_console.php', 'pg_gsc_link'));
	pg_assert_contains("pg_cron_job_ran('return_reminder_job')", settings_job_joined_body('includes/fn/returns.php', 'pg_return_reminder_job_switch_on'));
}
