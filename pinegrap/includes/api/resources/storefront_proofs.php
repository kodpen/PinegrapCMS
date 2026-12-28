<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The proofs of a signed-in shopper's own order over the storefront API: what
 * the order's answer says of each line, the file of a version, and the answer
 * to it. Whose order it is comes from the customer token alone; what is not
 * the shopper's own is answered as what does not exist.
 *
 * The rows and the answer are those of the website's page proof.php
 * (includes/fn/order_proofs_buyer.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// The proof of each line of an order that has or waits for one, by line id,
// in the same number of queries whatever the number of lines. $order:
// api_storefront_order_row().
function api_storefront_order_proofs($order, $number) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_buyer.php');
	require_once(dirname(__FILE__) . '/orders.php');

	$open = pg_order_proof_order_open($order['status']);
	$url = api_order_label_base_url() . '/storefront/customer/orders/' . (int)$number . '/proofs/';
	$lines = array();

	foreach (pg_order_proof_buyer_rows($order['id'], false) as $row) {

		// The newest version comes first and says where the line stands.
		if (!isset($lines[$row['line_id']])) {

			$lines[$row['line_id']] = array(
				'state'       => $row['state'],
				'state_label' => $row['label'],
				'waits'       => $row['waits'],
				'versions'    => array()
			);

		}

		if ($row['proof_id'] > 0) {

			$lines[$row['line_id']]['versions'][] = api_storefront_proof_present($row, $open, $url);

		}

	}

	return $lines;

}

// One version, from a row of pg_order_proof_buyer_rows(). $open: the order
// takes answers. Every key is named here. Pure.
function api_storefront_proof_present($row, $open, $url) {

	return array(
		'id'               => $row['proof_id'],
		'version'          => $row['version'],
		'newest'           => $row['newest'],
		'status'           => $row['state'],
		'status_label'     => $row['label'],
		'file'             => ($row['file_name'] === '') ? null : array('name' => $row['file_name'], 'url' => $url . $row['proof_id'] . '/file'),
		'note'             => $row['note'],
		'sent_at'          => api_time($row['sent_at']),
		'sent_at_unix'     => $row['sent_at'],
		'answered_by'      => ($row['answered_by'] !== '') ? $row['answered_by'] : null,
		'answer_name'      => $row['answer_name'],
		'answer_note'      => $row['answer_note'],
		'answered_at'      => api_time($row['answered_at']),
		'answered_at_unix' => $row['answered_at'],
		'can_answer'       => $open && $row['open'] && $row['newest'] && ($row['state'] === 'sent') && ($row['file_name'] !== '')
	);

}

// The shopper's order and the version of the address, or the 404. Who may not
// open the version's file (the one question every file door asks) neither
// reads nor answers it.
function api_storefront_proof_load($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_buyer.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');
	require_once(dirname(__FILE__) . '/storefront_account.php');

	$shopper = api_storefront_customer();
	$order = api_storefront_order_row($shopper['user_id'], $params['number']);

	foreach (pg_order_proof_buyer_rows($order['id'], false) as $row) {

		if (($row['proof_id'] > 0) && ($row['proof_id'] === (int)$params['id'])
			&& (($row['file_name'] === '') || !pg_file_refused($row['file_id'], array('id' => (int)$shopper['user_id'])))) {

			return array($order, $row);

		}

	}

	api_fail_not_found(lang('Proof'));

}

// GET /storefront/customer/orders/{number}/proofs/{id}/file: always a
// download, as whatever was uploaded is sent as it is.
function api_storefront_customer_proof_file($params) {

	$row = api_storefront_proof_load($params)[1];
	$path = pg_file_reader_path($row['file_name']);

	if ($path === '') {

		api_fail_not_found(lang('File'));

	}

	api_send_file($path, detect_mime_type($path), $row['file_name']);

}

// POST /storefront/customer/orders/{number}/proofs/{id}/answer
function api_storefront_customer_proof_answer($params) {

	list($order, $row) = api_storefront_proof_load($params);

	$rows = pg_order_proof_page_rows(array('id' => $row['line_id'], 'order_id' => $order['id']));
	$note = isset($params['note']) ? $params['note'] : '';
	$checked = pg_order_proof_buyer_check($rows, $row['proof_id'], $params['answer'], $params['name'], $note);

	api_storefront_proof_refuse($checked, $rows);

	// The same answer again: nothing is written, so a rehearsal gets the
	// answer of the call.
	if (empty($checked['repeat'])) {

		api_dry_run_stop('updated', 'order_proof', array('id' => $row['proof_id'], 'version' => $row['version'], 'status' => $params['answer']));

		api_storefront_proof_refuse(pg_order_proof_buyer_answer($rows, $row['proof_id'], $params['answer'], $params['name'], $note), $rows);

	}

	foreach (api_storefront_order_proofs($order, $params['number'])[$row['line_id']]['versions'] as $version) {

		if ($version['id'] === $row['proof_id']) {

			api_ok($version);

		}

	}

	api_fail_not_found(lang('Proof'));

}

// Ends the call when the answer was not taken, by the names of the panel's
// routes (api_order_proof_refusal()).
function api_storefront_proof_refuse($result, $rows) {

	if ($result['ok']) {

		return;

	}

	require_once(dirname(__FILE__) . '/order_proofs.php');

	// The version is there and the shopper's own; only its file is not.
	if (($result['code'] === 'gone') && !empty($rows) && ($rows[0]['file_name'] === '')) {

		api_fail(409, 'proof_file_gone', $result['error']);

	}

	api_order_proof_refuse($result['code'], $result['error']);

}

/* ----- Response shapes ---------------------------------------------------- */

function api_storefront_order_proof_schema() {

	return array(
		'state'       => 'string',
		'state_label' => 'string',
		'waits'       => 'boolean',
		'versions'    => 'StorefrontProof[]'
	);

}

function api_storefront_proof_schema() {

	return array(
		'id'               => 'integer',
		'version'          => 'integer',
		'newest'           => 'boolean',
		'status'           => 'string',
		'status_label'     => 'string',
		'file'             => 'StorefrontProofFile?',
		'note'             => 'string',
		'sent_at'          => 'datetime?',
		'sent_at_unix'     => 'integer',
		'answered_by'      => 'string?',
		'answer_name'      => 'string',
		'answer_note'      => 'string',
		'answered_at'      => 'datetime?',
		'answered_at_unix' => 'integer',
		'can_answer'       => 'boolean'
	);

}

function api_storefront_proof_file_schema() {

	return array('name' => 'string', 'url' => 'string');

}
