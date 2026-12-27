<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// POST /orders/{id}/shipments/labels/{label_id}/cancel: the Cancel Label
// button of the order screen, through pg_shipment_label_cancel(). Loaded only
// by the call that uses it (includes/api/route_files.php).

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(__FILE__) . '/orders.php');

// The HTTP answer for a refusal of pg_shipment_label_cancel_check() or of
// pg_shipment_label_cancel(). Pure.
function api_order_label_cancel_refusal($result) {

	$map = array(
		'not_found'  => array(404, 'not_found'),
		'busy'       => array(409, 'label_busy'),
		'asked'      => array(409, 'label_unclear'),
		'cancelled'  => array(409, 'label_cancelled'),
		'no_service' => array(409, 'no_label_service')
	);

	$code = (string)$result['code'];

	if (isset($map[$code])) {

		return array($map[$code][0], $map[$code][1], (string)$result['error']);

	}

	return array(409, !empty($result['unclear']) ? 'label_unclear' : 'label_refused', (string)$result['error']);

}

function api_orders_label_cancel($params) {

	$where = "WHERE id = '" . (int)$params['label_id'] . "' AND order_id = '" . (int)$params['id'] . "' LIMIT 1";

	$row = pg_shipment_labels_ready() ? api_row("SELECT * FROM shipment_labels " . $where) : null;

	if ($row === null) {

		api_fail_not_found(lang('Shipping Label'));

	}

	$result = pg_shipment_label_cancel_check($row);

	if ($result['code'] === '') {

		api_dry_run_stop('cancelled', 'shipment_label', array(
			'order_id'  => (int)$row['order_id'],
			'label_id'  => (int)$row['id'],
			'driver'    => (string)$row['driver'],
			'number'    => (string)$row['number'],
			'is_return' => ((int)$row['is_return'] === 1)
		));

		$result = pg_shipment_label_cancel((int)$row['id']);

		$row = api_row("SELECT * FROM shipment_labels " . $where);

		// Another request cancelled it while the service was asked twice.
		if (empty($result['ok']) && ($row !== null) && ((string)$row['state'] === 'cancelled')) {

			$result = pg_shipment_label_cancel_check($row);

		}

	}

	if (empty($result['ok'])) {

		$refusal = api_order_label_cancel_refusal($result);

		api_fail($refusal[0], $refusal[1], $refusal[2]);

	}

	// Which application did it, beside the line the screen's own cancel writes.
	$app = api_current_app();

	log_activity(lang(array(
		'string' => 'Shipping label {var:1} of order {var:2} was cancelled through the API by the application {var:3} (key {var:4}).',
		'vars'   => array((int)$params['label_id'], (int)$params['id'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	if ($row === null) {

		api_fail_server();

	}

	api_ok(api_order_label_present($row, api_order_label_base_url()));

}
