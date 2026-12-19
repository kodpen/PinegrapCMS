<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gate the marketplace account providers keep on Connections:
 * Amazon, eBay, eBay (sandbox), Etsy and TikTok Shop are set up for System
 * tools › Marketplaces, so their rows, drawers, writes and counts follow
 * that screen's gate; every other provider stays open to a manager.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

function test_connections_marketplace_gate_place_of_each_provider()
{
	foreach (array('amazon', 'ebay', 'ebay_sandbox', 'etsy', 'tiktok_shop') as $key) {
		pg_assert_same('marketplace_settings.php', pg_connections_provider_place($key), $key . ' keeps the Marketplaces screen\'s gate');
	}

	foreach (array('google', 'microsoft', 'github', 'dropbox', 'xero', 'quickbooks', 'parasut', 'apple', 'mcp_4', '') as $key) {
		pg_assert_true(pg_connections_provider_place($key) !== 'marketplace_settings.php', $key . ' keeps no marketplace gate');
	}
}

function test_connections_marketplace_gate_every_marketplace_provider_exists()
{
	$providers = pg_connect_providers();

	foreach (array('amazon', 'ebay', 'ebay_sandbox', 'etsy', 'tiktok_shop') as $key) {
		pg_assert_true(isset($providers[$key]), $key . ' is a provider of connected accounts');
	}
}

function test_connections_marketplace_gate_may_use()
{
	$with = array('connections.php' => 'Connections', 'marketplace_settings.php' => 'Marketplaces');
	$without = array('connections.php' => 'Connections');

	pg_assert_true(pg_connections_provider_may_use('ebay', $with, true), 'a manager with the Marketplaces screen sets eBay up');
	pg_assert_true(!pg_connections_provider_may_use('ebay', $without, true), 'a manager without the Marketplaces screen does not');
	pg_assert_true(!pg_connections_provider_may_use('tiktok_shop', $without, true), 'nor TikTok Shop');
	pg_assert_true(pg_connections_provider_may_use('google', $without, true), 'Google stays open to a manager');
	pg_assert_true(pg_connections_provider_may_use('github', $without, true), 'GitHub stays open to a manager');
}

function test_connections_marketplace_gate_rows_a_user_sees()
{
	$providers = array(
		'google' => array('label' => 'Google'),
		'amazon' => array('label' => 'Amazon'),
		'etsy'   => array('label' => 'Etsy'),
		'github' => array('label' => 'GitHub'),
	);

	pg_assert_same(array('google', 'amazon', 'etsy', 'github'),
		array_keys(pg_connections_screen_providers_for($providers, array('marketplace_settings.php' => 'Marketplaces'), true)),
		'with the Marketplaces screen every provider is listed, in order');

	pg_assert_same(array('google', 'github'),
		array_keys(pg_connections_screen_providers_for($providers, array(), true)),
		'without it the marketplace providers are left out');
}

function test_connections_marketplace_gate_counts_leave_hidden_rows_out()
{
	$providers = array('google' => array('label' => 'Google'), 'amazon' => array('label' => 'Amazon'), 'ebay' => array('label' => 'eBay'));
	$rows = array();

	foreach (pg_connections_screen_providers_for($providers, array(), true) as $key => $provider) {
		$rows['provider_' . $key] = array('kind' => 'provider', 'name' => $provider['label'], 'group' => 'providers', 'state' => 'not_connected',
			'search' => array($provider['label']));
	}

	$counts = pg_connections_screen_counts($rows);

	pg_assert_same(1, $counts['all'], 'All counts Google alone');
	pg_assert_same(1, $counts['not_connected'], 'Not connected counts Google alone');
	pg_assert_same(array(), pg_connections_screen_search($rows, 'amazon'), 'the search does not find Amazon');
}
