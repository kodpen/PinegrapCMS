<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on the Marketplaces screen (marketplace_settings.php):
 * the Test environment pill of an eBay sandbox account, the account a link
 * to a removed account selects, the Pricing tab's line naming the tab its
 * switch is on, and the rows Remove marketplace deletes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_status.php');

function marketplace_settings_hunt_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/marketplace_settings.php');
}

function test_marketplace_settings_test_environment_of_each_marketplace()
{
	// Trendyol's test environment is "stage", eBay's "sandbox".
	pg_assert_true(pg_marketplace_test_environment(array('environment' => 'stage')), 'Trendyol stage');
	pg_assert_true(pg_marketplace_test_environment(array('environment' => 'sandbox')), 'eBay sandbox');
	pg_assert_true(!pg_marketplace_test_environment(array('environment' => 'production')), 'live');
	pg_assert_true(!pg_marketplace_test_environment(array()), 'no environment field');
	pg_assert_true(!pg_marketplace_test_environment(array('environment' => '')), 'empty');
	pg_assert_true(!pg_marketplace_test_environment(array('environment' => array('stage'))), 'a list');
	pg_assert_true(!pg_marketplace_test_environment(null), 'no credentials');
}

function test_marketplace_settings_selected_account_falls_back_to_the_first()
{
	pg_assert_same(7, pg_marketplace_selected_id(7, array(3, 7)), 'an existing account');
	pg_assert_same(3, pg_marketplace_selected_id(0, array(3, 7)), 'none asked');
	pg_assert_same(3, pg_marketplace_selected_id(99, array(3, 7)), 'a removed account');
	pg_assert_same(3, pg_marketplace_selected_id(-1, array('3', '7')), 'a negative id');
	pg_assert_same(0, pg_marketplace_selected_id(5, array()), 'no account at all');
}

function test_marketplace_settings_screen_uses_the_helpers()
{
	$source = marketplace_settings_hunt_source();

	pg_assert_true(strpos($source, 'pg_marketplace_test_environment($selected[\'credentials\'])') !== false, 'the pill asks the helper');
	pg_assert_true(strpos($source, "=== 'stage')") === false, 'no Trendyol-only compare');
	pg_assert_true(strpos($source, 'pg_marketplace_selected_id(') !== false, 'the selection asks the helper');
}

function test_marketplace_settings_pricing_tab_names_the_account_tab()
{
	$source = marketplace_settings_hunt_source();

	// The drawer's first tab reads "Account" since the ease round.
	pg_assert_true(strpos($source, 'Switch on Send prices on the Account tab for these to go out.') !== false, 'names the Account tab');
	pg_assert_true(strpos($source, 'on the Connection tab') === false, 'no tab called Connection');
}

function test_marketplace_settings_remove_deletes_the_account_rows()
{
	$source = marketplace_settings_hunt_source();

	$at = strpos($source, "if (\$action === 'delete' && \$account) {");
	pg_assert_true($at !== false, 'the remove action is there');

	$block = substr($source, $at, strpos($source, 'DELETE FROM marketplace_accounts', $at) - $at);

	foreach (array('marketplace_sync_queue', 'marketplace_product_map', 'marketplace_category_map', 'marketplace_remote_products') as $table) {
		pg_assert_true(strpos($block, 'DELETE FROM ' . $table . ' WHERE account_id') !== false, $table . ' is emptied for the account');
	}
}
