<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a browser two people sign in to: "Notifications on this device"
 * is on for the person whose news the site sends to it, not for whoever
 * looks (pg_panel_push_config() in includes/panel/notifications.php,
 * pg_push_subscription_exists_sql() in includes/push.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/push.php');

if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(PG_FUNCTIONS_DIR . '/includes/panel/notifications.php');

function test_push_shared_browser_is_known_for_its_own_person()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE push_subscriptions (user_id INTEGER, endpoint_hash TEXT)');
	$db->exec("INSERT INTO push_subscriptions VALUES (7, '" . hash('sha256', 'https://push.example/a') . "')");

	$count = function ($endpoint, $user_id) use ($db) {
		return (int) $db->query(pg_push_subscription_exists_sql($endpoint, $user_id))->fetchColumn();
	};

	pg_assert_same(1, $count('https://push.example/a', 7), 'the person it was turned on by');
	pg_assert_same(0, $count('https://push.example/a', 8), 'a colleague at the same computer');
	pg_assert_same(1, $count('https://push.example/a', 0), 'asked for nobody in particular');
	pg_assert_same(0, $count('https://push.example/b', 7));
}

function test_push_shared_browser_panel_asks_for_the_person()
{
	pg_assert_contains('pg_push_subscription_exists($request[\'endpoint\'], (int) $user[\'id\'])', pg_test_function_source('pg_panel_push_config'));
}
