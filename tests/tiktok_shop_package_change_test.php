<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a TikTok Shop package whose id changes after import (a package
 * given to items imported under the order's id, a split in Seller Center):
 * each earlier package of the order that its detail no longer names comes
 * back from the pull as a CANCELLED package, so the importer cancels its
 * local order and gives its stock back before the new package takes it. An
 * order one of whose packages another order holds (a combine) keeps its
 * earlier packages.
 *
 * TikTok is never called and no database is read: the earlier map rows are
 * handed in as the lookup would answer them.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/tiktok_shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tiktok_shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');

function tiktok_change_order()
{
	return json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/tiktok_shop/orders-detail-split.json'), true)['data']['orders'][0];
}

function tiktok_change_row($order_id, $package_id, $status = 'AWAITING_SHIPMENT')
{
	return array('remote_order_id' => $order_id, 'remote_package_id' => $package_id, 'remote_status' => $status);
}

function test_tiktok_shop_package_ids_the_detail_names()
{
	$order = tiktok_change_order();

	pg_assert_same(array('1152321127278713301', '1152321127278713302'), pg_tiktok_shop_order_package_ids($order));

	// Items without a package id are named under the order's id.
	$order['packages'] = array();
	$order['line_items'][1]['package_id'] = '';

	pg_assert_same(array('1152321127278713301', '576461413038785800'), pg_tiktok_shop_order_package_ids($order));
}

function test_tiktok_shop_vanished_package_comes_back_cancelled()
{
	$order = tiktok_change_order();

	// Imported under the order's id while its items had no package; the
	// detail now names two packages and never the order's id again.
	$earlier = array(
		tiktok_change_row('576461413038785800', '576461413038785800'),
		tiktok_change_row('576461413038785800', '1152321127278713302'),
	);
	$vanished = pg_tiktok_shop_vanished_packages($order, $earlier);

	pg_assert_same(1, count($vanished));
	pg_assert_same('576461413038785800', $vanished[0]['remote_order_id']);
	pg_assert_same('576461413038785800', $vanished[0]['remote_package_id']);
	pg_assert_same('CANCELLED', $vanished[0]['remote_status']);
	pg_assert_same('cancelled', mp_tiktok_shop_order_stage($vanished[0]['remote_status']));
	// The order's update time, so the copy is never older than the row.
	pg_assert_same(1764602000, $vanished[0]['placed_at']);
	pg_assert_same(array(), $vanished[0]['lines']);

	// A row already cancelled, and another order's row, are left alone.
	pg_assert_same(array(), pg_tiktok_shop_vanished_packages($order, array(
		tiktok_change_row('576461413038785800', '1152321127278713200', 'CANCELLED'),
		tiktok_change_row('576461413038785111', '1152321127278713201'),
	)));

	// An order still waiting is not read.
	$order['status'] = 'ON_HOLD';
	pg_assert_same(array(), pg_tiktok_shop_vanished_packages($order, $earlier));
}

function test_tiktok_shop_combined_order_keeps_its_earlier_packages()
{
	$order = tiktok_change_order();

	// Another order holds one of this order's packages: a combine, whose
	// earlier packages are not cancelled.
	pg_assert_same(array(), pg_tiktok_shop_vanished_packages($order, array(
		tiktok_change_row('576461413038785800', '1152321127278713200'),
		tiktok_change_row('576461413038785111', '1152321127278713302'),
	)));
}

function test_tiktok_shop_pull_emits_the_vanished_package_first()
{
	$calls = array();
	$answers = array(array(200, 'orders-search-last.json'), array(200, 'orders-detail-split.json'));
	$call = function ($method, $path, $query = array(), $body = null, $options = array()) use (&$answers, &$calls) {
		$calls[] = $method . ' ' . $path;
		$next = array_shift($answers);
		$data = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/tiktok_shop/' . $next[1]), true);

		return array('ok' => true, 'status' => 200, 'data' => $data, 'error' => '', 'headers' => array());
	};
	$asked = array();
	$earlier = function ($order_ids, $package_ids) use (&$asked) {
		$asked = array($order_ids, $package_ids);

		return array(tiktok_change_row('576461413038785800', '576461413038785800'));
	};
	$account = array('id' => 4, 'provider' => 'tiktok_shop', 'pull_orders' => 1,
		'credentials' => array('shop' => 'GB:GCP_XF90igAAAABh00qsWgtvOiGFNqyubMt3', 'warehouse' => '7068517275539719942'));

	$result = mp_tiktok_shop_pull_orders($account, 1764599000, $call, 1764700000, $earlier);

	pg_assert_true($result['ok']);
	pg_assert_same(array(array('576461413038785800'), array('1152321127278713301', '1152321127278713302')), $asked);
	pg_assert_same(3, count($result['data']['packages']));

	$ordered = mp_order_cancellations_first($account, $result['data']['packages']);

	pg_assert_same('576461413038785800', $ordered[0]['remote_package_id']);
	pg_assert_same('CANCELLED', $ordered[0]['remote_status']);
}
