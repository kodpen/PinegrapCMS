<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the windows "Send a proof" and "Approve for the buyer" of View Order
 * post to: request (send or approve), order_id, item (the order line), newest
 * (the version the person saw, 0 for none), note and, to send, proof_file (an
 * upload) or proof_file_id (a file of Files). Goes back to the order, on the
 * line's block, with a notice or the refusal.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

if (pg_post_body_discarded()) {
    output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$user = validate_user();
validate_ecommerce_access($user);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    go(PATH . SOFTWARE_DIRECTORY . '/view_orders.php');
}

validate_token_field();

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
include_once('liveform.class.php');

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('request', 'order_id', 'item', 'newest', 'note', 'proof_file_id'));

$request = (string) ($_POST['request'] ?? '');
$order_id = (int) ($_POST['order_id'] ?? 0);
$item_id = (int) ($_POST['item'] ?? 0);
$newest = (int) ($_POST['newest'] ?? 0);
$note = (string) ($_POST['note'] ?? '');

if (!in_array($request, array('send', 'approve'), true) || ((int) db_value("SELECT COUNT(*) FROM orders WHERE id = '" . $order_id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// Two people at one line, and a parcel recorded at this moment, go one after
// the other: each reads what the one before wrote.
if (!pg_order_ship_mark_lock($order_id)) {
    $result = array('ok' => false, 'error' => pg_order_ship_mark_busy_text(), 'proof' => null);
} else {
    $result = ($request === 'send')
        ? pg_order_proof_panel_send($order_id, $item_id, $newest, $_FILES['proof_file'] ?? null, (int) ($_POST['proof_file_id'] ?? 0), $note, $user)
        : pg_order_proof_panel_approve($order_id, $item_id, $newest, $note, $user);
    pg_order_ship_mark_unlock($order_id);
}

$liveform = new liveform('view_order');

if ($result['ok']) {
    $version = array((int) $result['proof']['version']);
    $told = pg_order_proof_tell_buyer($result['proof']);
    $liveform->add_notice(h(($request === 'send')
        ? lang(array('string' => 'Version {var:1} of the proof was saved.', 'vars' => $version))
        : lang(array('string' => 'Version {var:1} of the proof was approved for the buyer.', 'vars' => $version))));

    if (!$told) {
        $liveform->add_warning(h(lang('No e-mail went to the buyer: tell them yourself.')));
    }
} else {
    $liveform->mark_error('_error', h($result['error']));
    // The window opens again with the words; a file has to be chosen again.
    $_SESSION['software']['order_proof_form'] = array('order_id' => $order_id, 'request' => $request, 'item' => $item_id, 'note' => mb_substr($note, 0, PG_ORDER_PROOF_TEXT_MAX, 'UTF-8'));
}

go(PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode(pg_send_to_url('')) . '#order_proof_' . $item_id);
