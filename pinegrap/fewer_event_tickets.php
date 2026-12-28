<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Fewer pieces" of View Order: the reservation line of an order that awaits
 * its payment keeps fewer tickets (includes/fn/event_ticket_fewer.php). Each
 * number to choose stands with what the order then comes to.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_fewer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/save_bar.php');

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('order_item_id', 'was', 'total', 'keep', 'tell'));

$item = (int) ($_REQUEST['order_item_id'] ?? 0);
$read = pg_event_ticket_fewer_read($item);

if ($read === null) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

$line = $read['line'];
$order = $read['order'];
$order_url = PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . (int) $order['id'] . '&send_to=' . urlencode(pg_send_to_url(''));
$target = new liveform('view_order');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    $done = pg_event_ticket_fewer($item, (int) ($_POST['was'] ?? 0), (int) ($_POST['total'] ?? 0), (int) ($_POST['keep'] ?? 0), ($_POST['tell'] ?? '') === '1', (string) $_SESSION['sessionusername']);

    if ($done['refusal'] !== '') {
        $target->mark_error('_error', pg_event_ticket_fewer_refusal_html($done['refusal'], $done['read'], $user));
        go($order_url);
    }

    $target->add_notice(h(lang(array('string' => 'The reservation was made smaller. To be paid now: {var:1}.', 'vars' => array(pg_order_money($order, $done['amounts']['total']))))
        . (($done['told'] === 'told') ? ' ' . lang('The buyer is told by e-mail.') : '')));

    if ($done['told'] !== 'told') {
        $target->add_warning(h(lang('The buyer was not told: they may still pay the old amount. Call them, or write to them from the order.')));
    }

    go($order_url);
}

$refusal = pg_event_ticket_fewer_refusal($read);

if ($refusal !== '') {
    $target->mark_error('_error', pg_event_ticket_fewer_refusal_html($refusal, $read, $user));
    go($order_url);
}

$was = (int) $line['quantity'];
$number = (int) $line['recurrence_number'];
$order_name = lang(array('string' => 'Order {var:1}', 'vars' => array($order['order_number'])));
$options = '';

for ($keep = $was - 1; $keep >= 1; $keep--) {
    $amounts = pg_event_ticket_fewer_amounts($order, $read['lines'], array($item => $keep), $read['step']);
    $options .= '<option value="' . $keep . '">' . h(lang(array('string' => '{var:1} instead of {var:2}', 'vars' => array($keep, $was))) . ' · ' . pg_order_money($order, $amounts['total'])) . '</option>';
}

echo
    pg_page_shell(array(
        'title'               => lang('Fewer pieces'),
        'extra classes'       => 'store pg-measure-edit',
        'icon'                => 'store',
        'heading'             => lang('Fewer pieces'),
        'heading_description' => h($order_name),
        'cancel'              => array('enable' => 'true', 'url' => $order_url),
        'breadcrumb'          => array(
            array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
            array('label' => $order_name, 'url' => h($order_url)),
            array('label' => lang('Fewer pieces')),
        ),
    )) . '
<main id="content" class="container-fluid">
    <form method="post" action="fewer_event_tickets.php" autocomplete="off">
        ' . get_token_field() . '
        <input type="hidden" name="order_item_id" value="' . $item . '">
        <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '">
        <input type="hidden" name="was" value="' . $was . '">
        <input type="hidden" name="total" value="' . (int) $order['total'] . '">
        <div class="card mb-7">
            <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Reservation')) . '</h2>
            <div class="card-body pt-0">
                <dl class="pg-kv mb-5">
                    <div><dt>' . h(lang('Tickets')) . '</dt><dd class="text-break">' . h($was . ' × ' . $line['title']) . '</dd></div>
                    <div><dt>' . h(lang('Date')) . '</dt><dd class="text-break">' . h(pg_event_ticket_move_when(pg_calendar_event_notice_side((int) $line['calendar_event_id'], $number), $number)) . '</dd></div>
                    <div><dt>' . h(lang('To be paid')) . '</dt><dd class="text-break">' . h(pg_order_money($order, (int) $order['total'])) . '</dd></div>
                </dl>
                <label class="pg-field-label" for="keep">' . h(lang('Tickets that stay, and what is then to be paid')) . '</label>
                <select class="pg-input" id="keep" name="keep">' . $options . '</select>
                <p class="pg-text-meta mt-3 mb-5">' . h(lang('The last tickets of the reservation become void, and their places are free again.')) . '</p>
                ' . ((pg_order_paid_mail_to($order) !== '')
                    ? '<label class="d-flex align-items-center gap-2" for="tell"><input type="checkbox" class="pg-switch" id="tell" name="tell" value="1" checked><span>' . h(lang('Tell the buyer the new amount by e-mail')) . '</span></label>'
                    : '<div class="alert theme-warning mb-0">' . h(lang('No e-mail can go to the buyer. Tell them the new amount yourself, or they pay the old one.')) . '</div>') . '
            </div>
        </div>
        ' . pg_save_bar('
            <a class="pg-button pg-button-quiet" href="' . h($order_url) . '">' . h(lang('Cancel')) . '</a>
            <button type="submit" data-pg-save-shortcut class="pg-button pg-button-fill">' . h(lang('Save')) . '</button>') . '
    </form>
</main>' . output_footer();
