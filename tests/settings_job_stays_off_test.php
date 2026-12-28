<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A scheduled job switched off under Updates and maintenance stays off when
 * Accounting or E-Commerce is saved: only the save that switches the feature
 * on puts its job in the general job's list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The condition of the if that holds a call, as written.
function settings_job_stays_off_test_condition($file, $call)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$at = strrpos($source, $call . '();');

	pg_assert_true($at !== false, $file . ' calls ' . $call);

	$start = strrpos(substr($source, 0, (int) $at), "\n    if (");

	return (string) strtok(substr($source, (int) $start + 1), "\n");
}

function test_settings_job_stays_off_accounting()
{
	pg_assert_contains('!ERP_ENABLED', settings_job_stays_off_test_condition('includes/settings/accounting.save.php', 'erp_stock_plan_job_switch_on'),
		'the stock record\'s job joins the list when the module is switched on, not on every save');
}

function test_settings_job_stays_off_product_feeds()
{
	pg_assert_contains('if ($switched_on)', settings_job_stays_off_test_condition('includes/fn/product_feeds.php', 'pg_product_feed_job_switch_on'),
		'the feeds\' job joins the list when a feed is switched on');
}

function test_settings_job_stays_off_shipment_tracking()
{
	pg_assert_contains('if ($tracking)', settings_job_stays_off_test_condition('includes/fn/carrier_labels.php', 'pg_shipment_tracking_job_switch_on'));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/carrier_labels.php');

	pg_assert_same(1, preg_match('/^function pg_label_settings_save\(.*?^\}/ms', $source, $m));
	pg_assert_contains("\$decision['enabled'] && empty(pg_label_settings(\$key)['enabled'])", $m[0] ?? '', 'the tracking job joins the list when a service is switched on');
	pg_assert_true(strpos($m[0] ?? '', "empty(pg_label_settings(\$key)['enabled'])") < strpos($m[0] ?? '', 'pg_label_settings_store('), 'asked before the new state is stored');
}
