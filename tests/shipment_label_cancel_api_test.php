<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * POST /orders/{id}/shipments/labels/{label_id}/cancel: the order screen's
 * own cancel run with a service played by a stand-in. Only a clear yes of
 * the service cancels the label; a lost answer is named as such.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/order_label_cancel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

if (!function_exists('api_time')) {
	function api_time($unix)
	{
		return ((int) $unix > 0) ? gmdate('Y-m-d\\TH:i:s\\Z', (int) $unix) : null;
	}
}

require_once(__DIR__ . '/helpers/label_cancel_run.php');

function test_label_cancel_api_cancels_once()
{
	pg_label_cancel\start(array('success' => true, 'reference' => 'shp-77'));

	pg_label_cancel\run::$dry = true;
	$said = pg_label_cancel\call();
	pg_assert_same(array('dry', 'cancelled', 42), array($said[0], $said[1], $said[2]['label_id']));
	pg_assert_same(array(array(), 'active', array()), array(pg_label_cancel\run::$asked, pg_label_cancel\state(), pg_label_cancel\run::$log), 'a dry run asks and writes nothing');

	pg_label_cancel\run::$dry = false;
	$said = pg_label_cancel\call();
	pg_assert_same(array(200, 'cancelled', 42), array($said[0], $said[1], $said[2]['id']));
	pg_assert_true($said[2]['cancelled_at'] !== null);
	pg_assert_same(array(array('geliver', 'cancel', 'shp-77')), pg_label_cancel\run::$asked);
	pg_assert_same(array(array(42), array('TRK2'), 2), array(pg_label_cancel\run::$cost, pg_label_cancel\run::$kept, count(pg_label_cancel\run::$log)), 'the cost, the number and the site log as on the screen, and the application by name');

	pg_assert_same(array(409, 'label_cancelled'), array_slice(pg_label_cancel\call(), 0, 2));
	pg_assert_same(1, count(pg_label_cancel\run::$asked), 'the service is not asked twice');
}

function test_label_cancel_api_failures()
{
	$cases = array(
		array(array('success' => false, 'error' => 'collected'), 'label_refused'),
		array(array('success' => false, 'unclear' => true, 'error' => 'timeout'), 'label_unclear'),
	);

	foreach ($cases as $case) {
		pg_label_cancel\start($case[0]);

		pg_assert_same(array(409, $case[1]), array_slice(pg_label_cancel\call(), 0, 2));
		pg_assert_same(array('active', array(), null, array()), array(pg_label_cancel\state(), pg_label_cancel\run::$cost, pg_label_cancel\run::$kept, pg_label_cancel\run::$log), $case[1] . ' changes nothing');
	}

	// Another request cancelled it while the service was being asked.
	pg_label_cancel\start(array('success' => false, 'error' => 'no such shipment'));
	pg_label_cancel\run::$during = "UPDATE shipment_labels SET state = 'cancelled'";
	pg_assert_same(array(409, 'label_cancelled'), array_slice(pg_label_cancel\call(), 0, 2));
}

function test_label_cancel_one_at_a_time()
{
	pg_label_cancel\start(array('success' => true));
	pg_label_cancel\run::$taken = true;
	pg_assert_same(array(409, 'label_busy'), array_slice(pg_label_cancel\call(), 0, 2), 'another create or cancel of the address runs');
	pg_assert_same(array(array(), 'active', array('GET')), array(pg_label_cancel\run::$asked, pg_label_cancel\state(), pg_label_cancel\run::$locks), 'the service is not asked');

	pg_label_cancel\run::$taken = false;
	pg_label_cancel\run::$locks = array();
	pg_label_cancel\call();
	pg_assert_same(array(1, array('GET', 'RELEASE')), array(count(pg_label_cancel\run::$asked), pg_label_cancel\run::$locks), 'asked once, the lock let go');
}

function test_label_cancel_api_refuses_before_the_service()
{
	pg_label_cancel\start(array('success' => true), array('state' => 'asked'));
	pg_assert_same(array(409, 'label_unclear'), array_slice(pg_label_cancel\call(), 0, 2));
	pg_label_cancel\run::$dry = true;
	pg_assert_same(array(409, 'label_unclear'), array_slice(pg_label_cancel\call(), 0, 2), 'the rehearsal is refused too');

	pg_label_cancel\run::$dry = false;
	pg_assert_same(404, pg_label_cancel\call(43)[0]);
	pg_assert_same(404, pg_label_cancel\call(42, 8)[0], 'a label of another order');
	pg_assert_same(array(), pg_label_cancel\run::$asked);

	pg_label_cancel\start(array('success' => true));
	pg_label_cancel\run::$can = false;
	pg_assert_same(array(409, 'no_label_service'), array_slice(pg_label_cancel\call(), 0, 2));
	pg_assert_same(array(array(), 'active'), array(pg_label_cancel\run::$asked, pg_label_cancel\state()));
}

function test_label_cancel_api_route()
{
	foreach (api_schema() as $row) {
		if ($row['id'] === 'orders.labels.cancel') {
			$route = $row;
		}

		if ($row['id'] === 'orders.labels.create') {
			$create = $row;
		}
	}

	pg_assert_same(array('POST', '/orders/{id}/shipments/labels/{label_id}/cancel'), array($route['method'], $route['path']));

	foreach (array('scope', 'moves_money', 'dry_run', 'returns') as $same) {
		pg_assert_same($create[$same], $route[$same], 'as the label\'s create: ' . $same);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/route_files.php');
	pg_assert_same('order_label_cancel', api_route_file('orders.labels.cancel'));
	pg_assert_same('orders', api_route_file('orders.labels.create'), 'read by its own call alone');
}
