<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Making a Bootstrap 5 trial again, after the earlier trial was deleted
 * outside the card, takes back the earlier trial's leftovers. That path asks
 * the Recycle Bin whether the earlier trial is still kept there
 * (pg_recycle_style_record()), which reaches pg_recycle_ready() in
 * recycle_bin.php. The Make endpoint (legacy_to_designer.php) loads neither
 * file, so the module loads both before the call.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_bootstrap_trial.php');

function test_lbst_make_loads_recycle_bin_before_earlier_trial_check()
{
	$code = pg_test_function_source('_pg_lbs_trial_make');
	$call = strpos($code, 'pg_recycle_style_record($old)');
	$styles = strpos($code, "/includes/explorer/recycle_pages_styles.php'");
	$bin = strpos($code, "/includes/explorer/recycle_bin.php'");

	pg_assert_true($call !== false, 'the make checks the bin for the earlier trial');
	pg_assert_true(($styles !== false) && ($styles < $call), 'recycle_pages_styles.php is loaded before the check');
	pg_assert_true(($bin !== false) && ($bin < $call), 'recycle_bin.php is loaded before the check');
}

// The endpoint loads neither file itself, so the module must.
function test_lbst_make_endpoint_relies_on_module()
{
	$endpoint = pg_test_read_source(PG_FUNCTIONS_DIR . '/legacy_to_designer.php');
	pg_assert_true(strpos($endpoint, 'pg_lbs_trial_make(') !== false, 'the endpoint makes the trial');
	pg_assert_true(strpos($endpoint, 'recycle_pages_styles.php') === false, 'the endpoint does not load the bin itself');
}
