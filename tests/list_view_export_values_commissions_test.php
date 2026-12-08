<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the Commissions and Recurring Commission
 * Profiles lists (pg_commission_list_row(), pg_commission_profile_list_row()):
 * the amount in minor units, the start day and the moments from the record.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/commission_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $list_view_export_values_commissions_name => $list_view_export_values_commissions_value) {
	if (!defined($list_view_export_values_commissions_name)) {
		define($list_view_export_values_commissions_name, $list_view_export_values_commissions_value);
	}
}

function test_list_view_export_values_commissions()
{
	$cells = pg_commission_list_row(array(
		'id' => '7', 'affiliate_code' => 'A1', 'reference_code' => 'R1', 'status' => 'paid', 'amount' => '125050',
		'created_timestamp' => '1795000000', 'last_modified_timestamp' => '0', 'affiliate_name' => 'Ayşe',
		'order_number' => '1001', 'period' => null, 'product_name' => null, 'product_short_description' => null,
		'created_username' => 'ali', 'last_modified_username' => null,
	))['cells'];

	pg_assert_same(array('type' => 'money', 'value' => 125050), $cells['amount']['export'] ?? null, 'the amount in minor units');
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1795000000)), $cells['created']['export'] ?? null, 'the moment it was made');
	pg_assert_same(array('type' => 'text', 'value' => ''), $cells['last_modified']['export'] ?? null, 'no moment: an empty cell');
}

function test_list_view_export_values_commission_profiles()
{
	$profile = array(
		'id' => '3', 'affiliate_code' => 'A1', 'enabled' => '1', 'amount' => '990', 'start_date' => '2026-12-01', 'period' => 'monthly',
		'order_number' => '1001', 'product_name' => 'Box', 'product_short_description' => '', 'number_of_commissions' => '2',
		'created_timestamp' => '1795000000', 'last_modified_timestamp' => '1796000000', 'affiliate_name' => 'Ayşe',
		'created_username' => 'ali', 'last_modified_username' => 'veli',
	);
	$cells = pg_commission_profile_list_row($profile)['cells'];

	pg_assert_same(array('type' => 'money', 'value' => 990), $cells['amount']['export'] ?? null, 'the amount in minor units');
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-01'), $cells['start_date']['export'] ?? null, 'the start day, a date without a time');
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1795000000)), $cells['created']['export'] ?? null);
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1796000000)), $cells['last_modified']['export'] ?? null);

	$cells = pg_commission_profile_list_row(array('start_date' => '0000-00-00') + $profile)['cells'];
	pg_assert_same(array('type' => 'text', 'value' => ''), $cells['start_date']['export'] ?? null, 'no start day: an empty cell');
}
