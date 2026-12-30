<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Hand over the goods" of View Order: goods of a pre-order sold at the counter are in
 * the shop now and the buyer takes them (includes/fn/counter_handover.php).
 * With take_back=1 it is "Take the hand-over back", for one recorded by mistake.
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
pg_request_single_values(array('order_item_id', 'was', 'units', 'take_back'));

$item = (int) ($_REQUEST['order_item_id'] ?? 0);
$read = pg_counter_handover_read($item);

if ($read === null) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

$order = $read['order'];
$take_back = !empty($_REQUEST['take_back']);
$line = $take_back ? (pg_counter_handed_lines($order['id'])[$item] ?? null) : $read['line'];
$order_url = PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . (int) $order['id'] . '&send_to=' . urlencode(pg_send_to_url(''));
$target = new liveform('view_order');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    $units = (int) ($_POST['units'] ?? 0);
    $was = (int) ($_POST['was'] ?? 0);
    $refusal = $take_back
        ? pg_counter_take_back($item, $units, $was, (string) $_SESSION['sessionusername'])
        : pg_counter_hand_over($item, $units, $was, (string) $_SESSION['sessionusername']);

    if ($refusal !== '') {
        $target->mark_error('_error', h($refusal));
    } else {
        $vars = array($units, $line['name']);
        $target->add_notice(h($take_back
            ? lang(array('string' => 'The hand-over was taken back: {var:1} × {var:2}.', 'vars' => $vars))
            : lang(array('string' => 'Handed over: {var:1} × {var:2}.', 'vars' => $vars))));
    }

    go($order_url);
}

$refusal = $take_back
    ? pg_counter_take_back_refusal($order['id'], $line)
    : ((!$line || ($line['ready'] < 1)) ? pg_counter_handover_none_text($line) : '');

if ($refusal !== '') {
    $target->mark_error('_error', h($refusal));
    go($order_url);
}

$heading = $take_back ? lang('Take the hand-over back') : lang('Hand over the goods');
$most = $take_back ? $line['most'] : $line['ready'];

$order_name = lang(array('string' => 'Order {var:1}', 'vars' => array($order['order_number'])));
$options = '';

for ($units = $most; $units >= 1; $units--) {
    $options .= '<option value="' . $units . '">' . $units . '</option>';
}

echo
    pg_page_shell(array(
        'title'               => $heading,
        'extra classes'       => 'store pg-measure-edit',
        'icon'                => 'store',
        'heading'             => $heading,
        'heading_description' => h($order_name),
        'cancel'              => array('enable' => 'true', 'url' => $order_url),
        'breadcrumb'          => array(
            array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
            array('label' => $order_name, 'url' => h($order_url)),
            array('label' => $heading),
        ),
    )) . '
<main id="content" class="container-fluid">
    <form method="post" action="hand_over_goods.php" autocomplete="off">
        ' . get_token_field() . '
        <input type="hidden" name="order_item_id" value="' . $item . '">
        ' . ($take_back ? '<input type="hidden" name="take_back" value="1">' : '') . '
        <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '">
        <input type="hidden" name="was" value="' . (int) $line['shipped_quantity'] . '">
        <div class="card mb-7">
            <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Pre-order')) . '</h2>
            <div class="card-body pt-0">
                <dl class="pg-kv mb-5">
                    <div><dt>' . h(lang('Product')) . '</dt><dd class="text-break">' . h($line['name']) . '</dd></div>
                    <div><dt>' . h(lang('Handed over before')) . '</dt><dd>' . (int) $line['shipped_quantity'] . '</dd></div>
                    ' . ($take_back ? '' : '<div><dt>' . h(lang('Not in the shop yet')) . '</dt><dd>' . (int) $line['waits'] . '</dd></div>') . '
                </dl>
                <label class="pg-field-label" for="units">' . h($take_back ? lang('Units that were not handed over') : lang('Units handed over now')) . '</label>
                <select class="pg-input" id="units" name="units"' . ($take_back ? ' aria-describedby="units_help"' : '') . '>' . $options . '</select>
                ' . ($take_back ? '<div class="pg-field-help" id="units_help">' . h(lang('They wait for the buyer again and stay set aside for this order. The stock on sale does not change.')) . '</div>' : '') . '
            </div>
        </div>
        ' . pg_save_bar('
            <a class="pg-button pg-button-quiet" href="' . h($order_url) . '">' . h(lang('Cancel')) . '</a>
            <button type="submit" data-pg-save-shortcut class="pg-button pg-button-fill">' . h($heading) . '</button>') . '
    </form>
</main>' . output_footer();
