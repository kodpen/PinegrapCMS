<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the last step of the Marketplaces screen's Connect window: it
 * offers to start bringing orders in only for a new account that is still
 * paused, whose marketplace can bring orders in and whose Bring orders in
 * switch is on; its primary button turns on the drawer's own switch and
 * saves the drawer, so no second activation path exists.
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

function test_marketplace_connect_start_orders_offered_for_a_paused_account()
{
	pg_assert_true(pg_marketplace_offers_start_orders(array('status' => 'paused', 'pull_orders' => '1'), true));
}

function test_marketplace_connect_start_orders_not_offered_without_the_capability()
{
	pg_assert_true(!pg_marketplace_offers_start_orders(array('status' => 'paused', 'pull_orders' => '0'), false));
	pg_assert_true(!pg_marketplace_offers_start_orders(array('status' => 'paused', 'pull_orders' => '1'), false));
}

function test_marketplace_connect_start_orders_not_offered_when_on_or_switched_off()
{
	pg_assert_true(!pg_marketplace_offers_start_orders(array('status' => 'active', 'pull_orders' => '1'), true));
	pg_assert_true(!pg_marketplace_offers_start_orders(array('status' => 'paused', 'pull_orders' => '0'), true));
	pg_assert_true(!pg_marketplace_offers_start_orders(array(), true));
}

function test_marketplace_connect_start_orders_uses_the_drawer_switch()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/marketplace_settings.php');

	// The Connect window's last step posts nothing itself: its button turns
	// on the drawer's status switch and submits the drawer's form.
	pg_assert_true(strpos($source, 'data-mp-start-orders') !== false, 'the start button is there');
	pg_assert_true(strpos($source, 'getElementById("edit_status")') !== false, 'it uses the drawer switch');
	pg_assert_true(strpos($source, "'connected' => 1") !== false || strpos($source, '&connected=1') !== false, 'Connect redirects with the connected flag');
}
