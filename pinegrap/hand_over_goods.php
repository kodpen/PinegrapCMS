<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Hand over" of View Order: goods of a pre-order sold at the counter are in
 * the shop now and the buyer takes them (includes/fn/counter_handover.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
include_once('liveform.class.php');

$user = validate_user();
validate_ecommerce_access($user);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/save_bar.php');

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('order_item_id', 'was', 'units'));

$item = (int) ($_REQUEST['order_item_id'] ?? 0);
$read = pg_counter_handover_read($item);

if ($read === null) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

$line = $read['line'];
$order = $read['order'];
$order_url = PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . (int) $order['id'] . '&send_to=' . urlencode(pg_send_to_url(''));
$target = new liveform('view_order');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    $units = (int) ($_POST['units'] ?? 0);
    $refusal = pg_counter_hand_over($item, $units, (int) ($_POST['was'] ?? 0), (string) $_SESSION['sessionusername']);

    if ($refusal !== '') {
        $target->mark_error('_error', h($refusal));
    } else {
        $target->add_notice(h(lang(array('string' => 'Handed over: {var:1} × {var:2}.', 'vars' => array($units, $line['name'])))));
    }

    go($order_url);
}

if (!$line || ($line['ready'] < 1)) {
    $target->mark_error('_error', h(lang('Nothing of this line is waiting to be handed over now.')));
    go($order_url);
}

$order_name = lang(array('string' => 'Order {var:1}', 'vars' => array($order['order_number'])));
$options = '';

for ($units = $line['ready']; $units >= 1; $units--) {
    $options .= '<option value="' . $units . '">' . $units . '</option>';
}

echo
    pg_page_shell(array(
        'title'               => lang('Hand over the goods'),
        'extra classes'       => 'store pg-measure-edit',
        'icon'                => 'store',
        'heading'             => lang('Hand over the goods'),
        'heading_description' => h($order_name),
        'cancel'              => array('enable' => 'true', 'url' => $order_url),
        'breadcrumb'          => array(
            array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
            array('label' => $order_name, 'url' => h($order_url)),
            array('label' => lang('Hand over the goods')),
        ),
    )) . '
<main id="content" class="container-fluid">
    <form method="post" action="hand_over_goods.php" autocomplete="off">
        ' . get_token_field() . '
        <input type="hidden" name="order_item_id" value="' . $item . '">
        <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '">
        <input type="hidden" name="was" value="' . (int) $line['shipped_quantity'] . '">
        <div class="card mb-7">
            <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Pre-order')) . '</h2>
            <div class="card-body pt-0">
                <dl class="pg-kv mb-5">
                    <div><dt>' . h(lang('Product')) . '</dt><dd class="text-break">' . h($line['name']) . '</dd></div>
                    <div><dt>' . h(lang('Handed over before')) . '</dt><dd>' . (int) $line['shipped_quantity'] . '</dd></div>
                    <div><dt>' . h(lang('Not in the shop yet')) . '</dt><dd>' . (int) $line['waits'] . '</dd></div>
                </dl>
                <label class="pg-field-label" for="units">' . h(lang('Units handed over now')) . '</label>
                <select class="pg-input" id="units" name="units">' . $options . '</select>
            </div>
        </div>
        ' . pg_save_bar('
            <a class="pg-button pg-button-quiet" href="' . h($order_url) . '">' . h(lang('Cancel')) . '</a>
            <button type="submit" data-pg-save-shortcut class="pg-button pg-button-fill">' . h(lang('Hand over the goods')) . '</button>') . '
    </form>
</main>' . output_footer();
