<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Saves the staff note of an order from its card on View Order and goes back
 * there. The card, the check and the write are
 * includes/fn/order_staff_note.php.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_staff_note.php');

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('order_id', 'staff_note', 'staff_note_was'));

$order_id = (int) ($_REQUEST['order_id'] ?? 0);
$order_url = PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode(pg_send_to_url(''));

// The note has no screen of its own; its address opened by hand is the order's.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    go($order_url);
}

validate_token_field();

$saved = pg_order_staff_note_save($order_id, $_POST['staff_note'] ?? '', (string) ($_POST['staff_note_was'] ?? ''));

if ($saved['status'] === 'missing') {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// The order opens again with the other person's note, and what was typed here
// beside it.
if ($saved['status'] === 'conflict') {
    $kept = new liveform('edit_order_staff_note');
    $kept->assign_field_value('order_id', (string) $order_id);
    $kept->assign_field_value('staff_note', pg_order_staff_note_text($_POST['staff_note'] ?? ''));
    go($order_url . '#order_staff_note');
}

$liveform = new liveform('view_order');

if ($saved['status'] === 'same') {
    $liveform->add_notice(h(lang('Nothing was changed.')));
} else {
    log_activity(lang(array('string' => 'The staff note of order ({var:1}) was changed.', 'vars' => array(db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'")))));
    $liveform->add_notice(h(($saved['stored'] === '') ? lang('The staff note has been removed.') : lang('The staff note has been saved.')));
}

go($order_url);
