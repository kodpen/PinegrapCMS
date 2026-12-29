<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a browser two people sign in to: "Notifications on this device"
 * is on for the person whose news the site sends to it, not for whoever
 * looks (pg_panel_push_config() in includes/panel/notifications.php,
 * pg_push_subscription_exists_sql() in includes/push.php). GET /push/config
 * of the API answers by the same rule (api_push_config()).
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
	pg_assert_same(0, $count('https://push.example/a', 0), 'asked for nobody in particular');
	pg_assert_same(0, $count('https://push.example/b', 7));
}

function test_push_shared_browser_panel_asks_for_the_person()
{
	pg_assert_contains('pg_push_subscription_exists($request[\'endpoint\'], (int) $user[\'id\'])', pg_test_function_source('pg_panel_push_config'));
}

function test_push_shared_browser_no_lookup_leaves_the_person_out()
{
	foreach (array('pg_push_subscription_exists', 'pg_push_subscription_exists_sql') as $name) {
		$function = new ReflectionFunction($name);
		pg_assert_same(2, $function->getNumberOfRequiredParameters(), $name);
	}
}

/**
 * What api_push_config() answers a caller: the function itself, run beside
 * stand-ins for the request, over the rows given.
 */
function push_shared_browser_api_answer($user_id, array $params, array $rows)
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		eval('namespace PgPushConfigTest;
			class Answer extends \Exception { public $data; }
			function api_push_load() {}
			function pg_push_vapid_public_key() { return "key"; }
			function api_current_app() { return array("owner" => array("id" => $GLOBALS["pg_push_config_test"]["user"])); }
			function pg_push_subscription_exists($endpoint, $user_id) {
				foreach ($GLOBALS["pg_push_config_test"]["rows"] as $row) {
					if (($row[0] === $user_id) && ($row[1] === $endpoint)) { return true; }
				}
				return false;
			}
			function api_ok($data) { $answer = new Answer(); $answer->data = $data; throw $answer; }
			' . pg_test_function_source('api_push_config'));
	}

	$GLOBALS['pg_push_config_test'] = array('user' => $user_id, 'rows' => $rows);

	try {
		\PgPushConfigTest\api_push_config($params);
	} catch (\PgPushConfigTest\Answer $answer) {
		return $answer->data;
	}

	return null;
}

function test_push_shared_browser_api_answers_for_the_callers_own_device()
{
	$rows = array(array(7, 'https://push.example/a'));
	$asked = array('endpoint' => 'https://push.example/a');

	$own = push_shared_browser_api_answer(7, $asked, $rows);
	pg_assert_same(array('available' => true, 'public_key' => 'key', 'known' => true), $own, 'its holder');

	$other = push_shared_browser_api_answer(8, $asked, $rows);
	pg_assert_same(false, $other['known'], 'another account');
	pg_assert_same($other, push_shared_browser_api_answer(8, array('endpoint' => 'https://push.example/b'), $rows), 'the same answer as for an address nobody holds');

	foreach (array(array(), array('endpoint' => '')) as $params) {
		$none = push_shared_browser_api_answer(7, $params, $rows);
		pg_assert_same(false, $none['known'], 'no address');
	}
}
