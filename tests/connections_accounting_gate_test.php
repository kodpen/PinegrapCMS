<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gate the accounting account providers keep on Connections:
 * Xero, QuickBooks and Paraşüt are set up for Site Settings › Accounting, so
 * their rows, drawers, writes and counts follow that category's gate, the
 * one their own pages on Connections ask (connections_accounting_may_manage()).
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

function test_connections_accounting_gate_place_of_each_provider()
{
	foreach (array('xero', 'quickbooks', 'parasut') as $key) {
		pg_assert_true(strpos(pg_connections_provider_place($key), '#settings/accounting/') === 0, $key . ' keeps the Accounting category\'s gate');
	}

	foreach (array('google', 'microsoft', 'github', 'dropbox', 'apple', 'mcp_4', '') as $key) {
		pg_assert_same('', pg_connections_provider_place($key), $key . ' stays open to a manager');
	}
}

function test_connections_accounting_gate_every_accounting_provider_exists()
{
	$providers = pg_connect_providers();

	foreach (array('xero', 'quickbooks', 'parasut') as $key) {
		pg_assert_true(isset($providers[$key]), $key . ' is a provider of connected accounts');
	}
}

function test_connections_accounting_gate_may_use()
{
	$tools = array('connections.php' => 'Connections');

	pg_assert_true(pg_connections_provider_may_use('xero', $tools, true, array('accounting' => true)), 'a manager who may open Accounting sets Xero up');
	pg_assert_true(!pg_connections_provider_may_use('xero', $tools, true, array('accounting' => false)), 'one who may not does not');
	pg_assert_true(!pg_connections_provider_may_use('quickbooks', $tools, true, array()), 'nor QuickBooks');
	pg_assert_true(!pg_connections_provider_may_use('parasut', $tools, true, array()), 'nor Paraşüt');
	pg_assert_true(pg_connections_provider_may_use('google', $tools, true, array()), 'Google stays open to a manager');
	pg_assert_true(pg_connections_provider_may_use('dropbox', $tools, true, array()), 'Dropbox stays open to a manager');
}

function test_connections_accounting_gate_rows_a_user_sees()
{
	$providers = array(
		'google'     => array('label' => 'Google'),
		'xero'       => array('label' => 'Xero'),
		'quickbooks' => array('label' => 'QuickBooks'),
		'github'     => array('label' => 'GitHub'),
	);

	pg_assert_same(array('google', 'xero', 'quickbooks', 'github'),
		array_keys(pg_connections_screen_providers_for($providers, array(), true, array('accounting' => true))),
		'with Accounting every provider is listed, in order');

	pg_assert_same(array('google', 'github'),
		array_keys(pg_connections_screen_providers_for($providers, array(), true, array())),
		'without it the accounting providers are left out');
}

function test_connections_accounting_gate_registry_rows()
{
	$registry = pg_connections_registry();
	$tools = array('connections.php' => 'Connections');

	foreach (array('xero', 'quickbooks') as $id) {
		pg_assert_true(pg_connections_screen_service_may_use($registry[$id], $tools, true, array('accounting' => true)), $id . '\'s row shows with Accounting');
		pg_assert_true(!pg_connections_screen_service_may_use($registry[$id], $tools, true, array()), $id . '\'s row is left out without it');
	}

	pg_assert_true(pg_connections_screen_service_may_use($registry['google_drive'], $tools, true, array()), 'a Google account\'s row is not');
}

function test_connections_accounting_gate_counts_leave_hidden_rows_out()
{
	$providers = array('google' => array('label' => 'Google'), 'xero' => array('label' => 'Xero'), 'quickbooks' => array('label' => 'QuickBooks'));
	$rows = array();

	foreach (pg_connections_screen_providers_for($providers, array(), true, array()) as $key => $provider) {
		$rows['provider_' . $key] = array('kind' => 'provider', 'name' => $provider['label'], 'group' => 'providers', 'state' => 'not_connected',
			'search' => array($provider['label']));
	}

	$counts = pg_connections_screen_counts($rows);

	pg_assert_same(1, $counts['all'], 'All counts Google alone');
	pg_assert_same(array(), pg_connections_screen_search($rows, 'xero'), 'the search does not find Xero');
}
