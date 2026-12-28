<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Proofs of order lines: the versions an order's lines have, the lines that
// wait across orders, one version with its file, and the two things staff do
// on View Order, "Send a proof" and "Approve for the buyer". States are read
// from pg_order_proofs_of_orders(), the writes are the order screen's own
// (includes/fn/order_proof_panel.php) and the buyer is mailed as from there.
// A version is evidence: nothing here changes or removes one.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/record_numbers.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

// What GET /orders/{id} says of a line: its state and whether it waits, null
// for a line no proof is asked for. $line is a line of
// pg_order_proofs_of_orders(). Pure.
function api_order_proof_state_present($line) {

	if (!is_array($line) || ((string)$line['state'] === '')) {

		return null;

	}

	return array('state' => (string)$line['state'], 'waits' => (bool)$line['waits']);

}

function api_order_proof_state_schema() {

	return array('state' => 'string', 'waits' => 'boolean');

}

// One version. $files are the files rows by id; a file that is gone is null.
// Pure.
function api_order_proof_present($proof, $files, $base_url, $newest) {

	$file = isset($files[(int)$proof['file_id']]) ? $files[(int)$proof['file_id']] : null;

	$by = pg_order_proof_answered_by($proof);

	return array(
		'id'            => (int)$proof['id'],
		'order_id'      => (int)$proof['order_id'],
		'order_number'  => api_record_number($proof['order_number'] ?? ''),
		'order_item_id' => (int)$proof['order_item_id'],
		'version'       => (int)$proof['version'],
		'newest'        => (bool)$newest,
		'status'        => (string)$proof['status'],
		'file'          => ($file === null) ? null : array(
			'name' => (string)$file['name'],
			'size' => (int)$file['size'],
			'url'  => $base_url . '/orders/' . (int)$proof['order_id'] . '/proofs/' . (int)$proof['id'] . '/file'
		),
		'note'          => (string)$proof['note'],
		'sent_at'       => api_time((int)$proof['sent_at']),
		'answered_by'   => ($by !== '') ? $by : null,
		'answer_name'   => (string)$proof['answer_name'],
		'answer_note'   => (string)$proof['answer_note'],
		'answered_at'   => api_time((int)$proof['answered_at']),
		'reminders'     => (int)$proof['reminders'],
		'modified_at'   => api_time((int)$proof['updated_at'])
	);

}

// What api_order_proof_present() returns, declared for the OpenAPI document.
function api_order_proof_schema() {

	return array(
		'id'            => 'integer',
		'order_id'      => 'integer',
		'order_number'  => 'string?',
		'order_item_id' => 'integer',
		'version'       => 'integer',
		'newest'        => 'boolean',
		'status'        => 'string',
		'file'          => 'OrderProofFile?',
		'note'          => 'string',
		'sent_at'       => 'datetime?',
		'answered_by'   => 'string?',
		'answer_name'   => 'string',
		'answer_note'   => 'string',
		'answered_at'   => 'datetime?',
		'reminders'     => 'integer',
		'modified_at'   => 'datetime?'
	);

}

function api_order_proof_file_schema() {

	return array('name' => 'string', 'size' => 'integer', 'url' => 'string');

}

// The answer of a version sent or approved: the version, and whether the
// buyer was mailed.
function api_order_proof_written_schema() {

	return api_order_proof_schema() + array(
		'buyer_mailed'     => 'boolean',
		'not_mailed'       => 'string?',
		'not_mailed_text'  => 'string?'
	);

}

function api_order_proof_line_schema() {

	return array(
		'order_id'      => 'integer',
		'order_number'  => 'string',
		'order_item_id' => 'integer',
		'ship_to_id'    => 'integer?',
		'product_id'    => 'integer?',
		'name'          => 'string',
		'title'         => 'string',
		'quantity'      => 'integer',
		'state'         => 'string',
		'waits'         => 'boolean',
		'proofs'        => array('OrderProof')
	);

}

// The files of these versions, by id, in one query.
function api_order_proof_files($proofs) {

	$ids = array_filter(array_unique(array_map('intval', array_column($proofs, 'file_id'))));

	$files = array();

	if ($ids) {

		foreach (api_rows("SELECT id, name, size FROM files WHERE id IN (" . implode(',', $ids) . ")") as $row) {

			$files[(int)$row['id']] = $row;

		}

	}

	return $files;

}

// The columns a line is presented from, the same for one order and the list.
function api_order_proof_lines_select() {

	return "SELECT order_items.id, order_items.order_id, orders.order_number, order_items.ship_to_id, order_items.product_id,
			order_items.product_name, order_items.quantity, " . pg_order_line_title_sql() . " AS short_description
		FROM order_items
		INNER JOIN orders ON orders.id = order_items.order_id
		LEFT JOIN products ON products.id = order_items.product_id";

}

// Lines as the answer lists them, each with every version it has. A constant
// number of queries whatever the number of rows.
function api_order_proof_lines_present($rows) {

	require_once(dirname(__FILE__) . '/orders.php');

	$orders = pg_order_proofs_of_orders(array_column($rows, 'order_id'));

	$proofs = array();

	foreach ($rows as $row) {

		$line = $orders[(int)$row['order_id']]['lines'][(int)$row['id']] ?? null;

		$proofs = array_merge($proofs, ($line !== null) ? $line['proofs'] : array());

	}

	$files = api_order_proof_files($proofs);

	$base_url = api_order_label_base_url();

	$out = array();

	foreach ($rows as $row) {

		$line = $orders[(int)$row['order_id']]['lines'][(int)$row['id']] ?? null;

		if ($line === null) {

			continue;

		}

		$versions = array();

		foreach (array_values($line['proofs']) as $at => $proof) {

			$versions[] = api_order_proof_present($proof + array('order_number' => $row['order_number']), $files, $base_url, $at === 0);

		}

		$out[] = array(
			'order_id'      => (int)$row['order_id'],
			'order_number'  => (string)$row['order_number'],
			'order_item_id' => (int)$row['id'],
			'ship_to_id'    => ((int)$row['ship_to_id'] > 0) ? (int)$row['ship_to_id'] : null,
			'product_id'    => ((int)$row['product_id'] > 0) ? (int)$row['product_id'] : null,
			'name'          => (string)$row['product_name'],
			'title'         => pg_product_title_text($row['short_description']),
			'quantity'      => (int)$row['quantity'],
			'state'         => (string)$line['state'],
			'waits'         => (bool)$line['waits'],
			'proofs'        => $versions
		);

	}

	return $out;

}

// The condition of the waiting lines in one state, '' for all of them. A line
// that waits and has no open version is one to send a proof for. Pure.
function api_order_proofs_state_sql($state) {

	if ($state === '') {

		return '';

	}

	$open = "SELECT 1 FROM order_item_proofs WHERE (order_item_proofs.order_item_id = order_items.id) AND (order_item_proofs.status "
		. (($state === 'to_send') ? "IN ('sent', 'changes')" : "= '" . e($state) . "'") . ")";

	return " AND " . (($state === 'to_send') ? 'NOT ' : '') . "EXISTS (" . $open . ")";

}

// GET /order-proofs
function api_order_proofs_list($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

	$limit = (int)$params['limit'];

	$where = pg_order_proof_line_waits_sql('order_items') . api_order_proofs_state_sql((string)($params['state'] ?? ''));

	if (isset($params['cursor']) && ($params['cursor'] !== '')) {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where .= " AND (order_items.id < '" . (int)$cursor['i'] . "')";

	}

	// Before the upgrade nothing waits, and the state's table is not there.
	$rows = pg_order_proofs_ready()
		? api_rows(api_order_proof_lines_select() . " WHERE " . $where . " ORDER BY order_items.id DESC LIMIT " . ($limit + 1))
		: array();

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$next = api_cursor_encode(0, (int)$rows[$limit - 1]['id']);

	}

	api_ok_list(api_order_proof_lines_present($rows), $limit, $next);

}

// The order of a proof's address, or 404.
function api_order_proofs_order($id) {

	$order = api_row("SELECT id, order_number FROM orders WHERE id = '" . (int)$id . "' LIMIT 1");

	if ($order === null) {

		api_fail_not_found(lang('Order'));

	}

	return $order;

}

// GET /orders/{id}/proofs: the order's lines that are marked or have a
// version, in one page.
function api_orders_proofs($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

	$order = api_order_proofs_order($params['id']);

	$rows = api_rows(api_order_proof_lines_select() . "
		WHERE (order_items.order_id = '" . (int)$order['id'] . "')"
		. (isset($params['order_item_id']) ? " AND (order_items.id = '" . (int)$params['order_item_id'] . "')" : '')
		. pg_order_item_active_sql() . "
		ORDER BY order_items.ship_to_id, order_items.id");

	$out = api_order_proof_lines_present($rows);

	api_ok_list($out, max(1, count($out)), null);

}

// A version of the order of the address, or 404: a version of another order
// reads as one that is not there.
function api_order_proof_load($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

	$row = pg_order_proofs_ready() ? api_row("SELECT order_item_proofs.*, orders.order_number,
			(SELECT MAX(newer.version) FROM order_item_proofs AS newer WHERE newer.order_item_id = order_item_proofs.order_item_id) AS newest_version
		FROM order_item_proofs
		INNER JOIN orders ON orders.id = order_item_proofs.order_id
		WHERE (order_item_proofs.id = '" . (int)$params['proof_id'] . "') AND (order_item_proofs.order_id = '" . (int)$params['id'] . "')
		LIMIT 1") : null;

	if ($row === null) {

		api_fail_not_found(lang('Proof'));

	}

	return $row;

}

// GET /orders/{id}/proofs/{proof_id}
function api_orders_proofs_get($params) {

	require_once(dirname(__FILE__) . '/orders.php');

	$proof = api_order_proof_load($params);

	api_ok(api_order_proof_present($proof, api_order_proof_files(array($proof)), api_order_label_base_url(), (int)$proof['version'] === (int)$proof['newest_version']));

}

// GET /orders/{id}/proofs/{proof_id}/file: always a download, as whatever
// was uploaded is sent as it is.
function api_orders_proofs_file($params) {

	$proof = api_order_proof_load($params);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');

	$file = api_row("SELECT id, name FROM files WHERE id = '" . (int)$proof['file_id'] . "' LIMIT 1");

	// The one question every file door asks, for the application's owner.
	$path = (($file !== null) && !pg_file_refused((int)$file['id'], api_current_app()['owner'])) ? pg_file_reader_path($file['name']) : '';

	if ($path === '') {

		api_fail_not_found(lang('File'));

	}

	api_send_file($path, detect_mime_type($path), (string)$file['name']);

}

// The HTTP answer for a refusal of the model or the panel's door, by its code
// (pg_order_proof_refusal()): status, code and the field it is about. Pure.
function api_order_proof_refusal($code) {

	$map = array(
		'not_ready' => array(503, 'service_unavailable', null),
		'gone'      => array(404, 'not_found', null),
		'cart'      => array(409, 'order_incomplete', null),
		'cancelled' => array(409, 'order_cancelled', null),
		'given_back' => array(409, 'order_line_given_back', null),
		'booking_over' => array(409, 'order_booking_over', null),
		'newer'     => array(409, 'proof_changed', null),
		'meanwhile' => array(409, 'proof_changed', null),
		'answered'  => array(409, 'proof_answered', null),
		'often'     => array(409, 'proof_answered_often', null),
		'file'      => array(422, 'validation_failed', 'file_id'),
		'answer'    => array(422, 'validation_failed', 'answer'),
		'name'      => array(422, 'validation_failed', 'name'),
		'words'     => array(422, 'validation_failed', 'note'),
		'long'      => array(422, 'validation_failed', 'note'),
		'note'      => array(422, 'validation_failed', 'note')
	);

	return $map[(string)$code] ?? array(500, 'server_error', null);

}

// $file_field names the way the file came, for a file refused.
function api_order_proof_refuse($code, $message, $file_field = 'file_id') {

	$refusal = api_order_proof_refusal($code);

	api_fail($refusal[0], $refusal[1], $message, ($refusal[2] === 'file_id') ? $file_field : $refusal[2]);

}

// The file of the call: a form part, content_base64 with a name, or a file of
// Files, exactly one. Gives upload (as $_FILES gives one, null for a file of
// Files), file_id and field.
function api_order_proof_file_input($params) {

	require_once(dirname(__FILE__) . '/files.php');

	$part = ((api_send_hook() === null) && isset($_FILES['file']) && is_array($_FILES['file'])) ? $_FILES['file'] : null;

	$base64 = (string)($params['content_base64'] ?? '');

	$file_id = (int)($params['file_id'] ?? 0);

	$ways = (($part !== null) ? 1 : 0) + (($base64 !== '') ? 1 : 0) + (($file_id > 0) ? 1 : 0);

	// A form larger than the server takes arrives with nothing in it.
	if (($ways === 0) && (api_send_hook() === null) && (stripos((string)($_SERVER['CONTENT_TYPE'] ?? api_header('Content-Type')), 'multipart/form-data') !== false) && pg_post_body_discarded()) {

		api_fail(413, 'file_too_large', lang('The request was too large.'));

	}

	if ($ways !== 1) {

		api_fail_validation(lang('Send the file one way: as a form part named file, as content_base64 with name, or as file_id.'), 'file_id');

	}

	if ($file_id > 0) {

		// A file the application could not read by GET /files/{id} is not
		// handed to it through a proof; the owner's own right is asked with
		// the others (pg_order_proof_panel_file_refusal()).
		api_require_scope('files:read');

		if (api_row("SELECT files.id FROM files LEFT JOIN folder ON folder.folder_id = files.folder
			WHERE files.id = '" . $file_id . "' AND " . api_files_public_clause() . " LIMIT 1") === null) {

			api_fail_validation(lang('The file could not be found, or this application may not read it.'), 'file_id');

		}

		return array('upload' => null, 'file_id' => $file_id, 'field' => 'file_id');

	}

	if ($part !== null) {

		$error = is_array($part['error'] ?? null) ? UPLOAD_ERR_NO_FILE : (int)($part['error'] ?? UPLOAD_ERR_NO_FILE);

		if (($error === UPLOAD_ERR_NO_FILE) || (($error === UPLOAD_ERR_OK) && (!is_uploaded_file((string)$part['tmp_name']) || ((int)$part['size'] === 0)))) {

			api_fail_validation(lang('The file is empty.'), 'file');

		}

		if (trim((string)($params['name'] ?? '')) !== '') {

			$part['name'] = trim((string)$params['name']);

		}

		return array('upload' => $part, 'file_id' => 0, 'field' => 'file');

	}

	$name = trim((string)($params['name'] ?? ''));

	if ($name === '') {

		api_fail_validation(lang('Name the file, with its extension.'), 'name');

	}

	$limit = api_files_size_limit();

	// Line breaks some encoders add are still the file.
	$bytes = base64_decode((string)preg_replace('/[\r\n\t]+/', '', $base64), true);

	if ($bytes === false) {

		api_fail_validation(lang('content_base64 is not valid base64.'), 'content_base64');

	}

	if ($bytes === '') {

		api_fail_validation(lang('The file is empty.'), 'content_base64');

	}

	if (strlen($bytes) > $limit) {

		api_fail(413, 'file_too_large', lang(array('string' => 'The file is larger than the {var:1} bytes this site accepts.', 'vars' => $limit)));

	}

	$path = @tempnam(sys_get_temp_dir(), 'pgp');

	if (!is_string($path) || (@file_put_contents($path, $bytes) !== strlen($bytes))) {

		api_fail_server();

	}

	// The answer ends the request, so the copy goes as it ends.
	register_shutdown_function(function () use ($path) {

		if (is_file($path)) {

			@unlink($path);

		}

	});

	return array('upload' => array('name' => $name, 'tmp_name' => $path, 'size' => strlen($bytes), 'error' => UPLOAD_ERR_OK), 'file_id' => 0, 'field' => 'content_base64');

}

// One write under the order's shipping lock, as the order screen makes it: a
// shipment recorded beside it does not see half of a change. Then the buyer
// is told, and the answer says when no mail went.
function api_order_proof_write($order_id, $status, $file_field, $write) {

	require_once(dirname(__FILE__) . '/orders.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

	if (!pg_order_ship_mark_lock($order_id)) {

		api_fail(409, 'order_busy', pg_order_ship_mark_busy_text());

	}

	$result = call_user_func($write);

	pg_order_ship_mark_unlock($order_id);

	if (!$result['ok']) {

		api_order_proof_refuse($result['code'], $result['error'], $file_field);

	}

	$proof = api_rows_numbered(array($result['proof']))[0];

	$untold = pg_order_proof_tell_buyer($proof);

	$why = ($untold !== '') ? pg_order_proof_mail_problem($proof['id']) : '';

	api_ok(api_order_proof_present($proof, api_order_proof_files(array($proof)), api_order_label_base_url(), true) + array(
		'buyer_mailed'    => ($untold === ''),
		'not_mailed'      => ($untold !== '') ? (($why !== '') ? $why : 'failed') : null,
		'not_mailed_text' => ($untold !== '') ? $untold : null
	), $status);

}

// The application's owner as the panel's writers take the person.
function api_order_proof_person() {

	$owner = api_current_app()['owner'];

	return $owner + array('log_user' => (string)$owner['username']);

}

// POST /orders/{id}/proofs: "Send a proof".
function api_orders_proofs_send($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_panel.php');

	$order = api_order_proofs_order($params['id']);

	if (!pg_order_proofs_ready()) {

		api_order_proof_refuse('not_ready', pg_order_proof_refusal('not_ready'));

	}

	$order_id = (int)$order['id'];

	$item_id = (int)$params['order_item_id'];

	$line = pg_order_proof_line($item_id);

	if (($line === null) || ((int)$line['order_id'] !== $order_id)) {

		api_fail_validation(lang('The order line could not be found.'), 'order_item_id');

	}

	$note = (string)($params['note'] ?? '');

	$person = api_order_proof_person();

	$last = api_row("SELECT id, version FROM order_item_proofs WHERE order_item_id = '" . $item_id . "' ORDER BY version DESC LIMIT 1");

	$last = ($last !== null) ? $last : array('id' => 0, 'version' => 0);

	$problem = (isset($params['version_was']) && ((int)$params['version_was'] !== (int)$last['version'])) ? 'meanwhile' : pg_order_proof_send_problem($line, 1, trim($note));

	if ($problem !== '') {

		api_order_proof_refuse($problem, pg_order_proof_refusal($problem));

	}

	$file = api_order_proof_file_input($params);

	$refused = pg_order_proof_panel_file_refusal($file['upload'], $file['file_id'], $person);

	if ($refused !== '') {

		api_fail_validation($refused, $file['field']);

	}

	api_dry_run_stop('created', 'order_proof', array('order_id' => $order_id, 'order_item_id' => $item_id, 'version' => (int)$last['version'] + 1));

	api_order_proof_write($order_id, 201, $file['field'], function () use ($order_id, $item_id, $last, $file, $note, $person) {

		return pg_order_proof_panel_send($order_id, $item_id, (int)$last['id'], $file['upload'], $file['file_id'], $note, $person);

	});

}

// POST /orders/{id}/proofs/{proof_id}/approve: "Approve for the buyer". The
// address names the version, so one the caller has not seen is never approved.
function api_orders_proofs_approve($params) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_panel.php');

	$proof = api_order_proof_load($params);

	$person = api_order_proof_person();

	$note = trim((string)$params['note']);

	$problem = pg_order_proof_panel_changed($proof['order_id'], $proof['order_item_id'], $proof['id']);

	if ($problem === '') {

		$problem = pg_order_proof_answer_problem(pg_order_proof_line($proof['order_item_id']), $proof, 'approved', (int)$person['id'], '', $note,
			pg_order_proof_answers_since($proof['order_item_id'], time() - 3600));

	}

	if ($problem !== '') {

		api_order_proof_refuse($problem, pg_order_proof_refusal($problem));

	}

	api_dry_run_stop('updated', 'order_proof', array('id' => (int)$proof['id'], 'order_id' => (int)$proof['order_id'], 'version' => (int)$proof['version'], 'status' => 'approved'));

	api_order_proof_write((int)$proof['order_id'], 200, 'file_id', function () use ($proof, $note, $person) {

		return pg_order_proof_panel_approve($proof['order_id'], $proof['order_item_id'], $proof['id'], $note, $person);

	});

}
