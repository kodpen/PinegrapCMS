<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One buyer's statement of withdrawal: what was stated, read-only, and what
 * staff can do with it as its order stands now
 * (includes/fn/withdrawal_staff.php).
 *
 *   GET   id
 *   POST  id, action: return (ship_to_id, carrier_<id>, carrier_code_<id>,
 *         note_<id>), handled (handled_note) or refused (refused_note)
 *
 * "Cancel the order" leads to the order's own cancellation, which answers the
 * statement.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

$user = validate_user();
validate_ecommerce_access($user);
pg_shop_part_refuse('returns');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');

$posted = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
$request = $posted ? $_POST : $_GET;
$id = (isset($request['id']) && is_scalar($request['id'])) ? (int) $request['id'] : 0;
$statement = pg_withdrawal_load($id);

if (!$statement) {
    output_error(lang('The statement of withdrawal could not be found.') . ' <a href="view_returns.php?tab=withdrawals">' . h(lang('Withdrawals')) . '</a>');
}

pg_notification_record_opened('withdrawal', $id, $user);

$liveform = new liveform('view_withdrawal');
$here = PATH . SOFTWARE_DIRECTORY . '/view_withdrawal.php?id=' . $id;

if ($posted) {
    validate_token_field();

    $text = function ($name) {
        return (isset($_POST[$name]) && is_string($_POST[$name])) ? $_POST[$name] : '';
    };
    $action = $text('action');

    if ($action === 'return') {
        $ship_to_id = (int) $text('ship_to_id');
        $done = pg_withdrawal_open_return($id, $ship_to_id, array(
            'carrier' => $text('carrier_' . $ship_to_id), 'carrier_code' => $text('carrier_code_' . $ship_to_id), 'note' => $text('note_' . $ship_to_id)), (int) $user['id']);
        $notice = ($done['approved'] && $done['approved']['ok'] && !$done['approved']['mailed'])
            ? lang(array('string' => 'Return #{var:1} was opened, but the e-mail to the buyer could not be sent.', 'vars' => array($done['id'])))
            : lang(array('string' => 'Return #{var:1} was opened.', 'vars' => array($done['id'])));

        if ($done['ok'] && $done['approved'] && !$done['approved']['ok']) {
            $liveform->add_warning(h(lang(array('string' => 'Return #{var:1} was opened but not approved: approve it on its own screen.', 'vars' => array($done['id']))) . ' ' . $done['approved']['error']));
            $notice = '';
        }
    } elseif ($action === 'handled') {
        $done = pg_withdrawal_mark_handled($id, $text('handled_note'), (int) $user['id']);
        $notice = lang('The statement was marked as handled.');
    } elseif ($action === 'refused') {
        $done = pg_withdrawal_refuse($id, $text('refused_note'), (int) $user['id']);
        $notice = $done['mailed'] ? lang('The statement was refused. The buyer was told by e-mail.') : lang('The statement was refused, but the e-mail to the buyer could not be sent.');
    } else {
        $done = array('ok' => false, 'code' => '', 'error' => lang('Invalid request.'));
    }

    if (!$done['ok']) {
        $liveform->add_fields_to_session();
        $liveform->mark_error('_error', h($done['error']));
    } elseif ($notice !== '') {
        $liveform->add_notice(h($notice));
    }

    go($here);
}

$value = function ($field, $default) use ($liveform) {
    return $liveform->field_in_session($field) ? (string) $liveform->get_field_value($field) : (string) $default;
};
$standing = pg_withdrawal_standing($statement);
$status = (string) $statement['status'];
$waits = ($status === 'received');
$money_due = pg_withdrawals_money_due(array($statement))[$id];
$money_waits = $money_due['waits'] && (!$waits || pg_withdrawal_goods_awaited($standing));
$order = db_item("SELECT order_number, order_date FROM orders WHERE id = '" . (int) $statement['order_id'] . "'");
$order_number = (string) ($order['order_number'] ?? $statement['order_id']);
$sources = array(
    'link'    => lang('Through the link in an e-mail'),
    'lookup'  => lang('With the order number and e-mail address'),
    'account' => lang('Signed in to their account'),
    'panel'   => lang('Staff, from the panel'),
    'api'     => lang('An app, through the API'),
);
$email = pg_privacy_shown_address($statement['email'], 'words');
$note = (string) $statement['note'];
$kv = function (array $rows) {
    $html = '';

    foreach ($rows as $label => $cell) {
        $html .= ($cell === '') ? '' : '<dt>' . h($label) . '</dt><dd class="text-break">' . $cell . '</dd>';
    }

    return '<dl class="pg-kv mb-0">' . $html . '</dl>';
};

$returns = '';

foreach ($standing['returns'] as $return_id) {
    $returns .= '<div><a href="view_return.php?id=' . (int) $return_id . '">' . h(lang(array('string' => 'Return request #{var:1}', 'vars' => array($return_id)))) . '</a></div>';
}

$output_status = $kv(array(
    lang('Stated on') => h(pg_withdrawal_time_text($statement['submitted_at'])),
    lang('Money due by') => ($money_due['day'] === '') ? '' : h(pg_return_day_text($money_due['day'])) . ($money_waits ? '<span class="pg-kv-note">' . h(lang('It may wait until the goods are back or the buyer shows they were sent.')) . '</span>' : ''),
    lang('Confirmation to the buyer') => ((int) $statement['receipt_sent_at'] > 0) ? h(lang(array('string' => 'Sent {var:1}', 'vars' => array(pg_return_time_text($statement['receipt_sent_at']))))) : h(lang('Not sent yet')),
    lang('Answered on') => ((int) $statement['handled_at'] > 0) ? h(pg_return_time_text($statement['handled_at']))
        . (isset(pg_return_user_names(array($statement['handled_by']))[(int) $statement['handled_by']]) ? '<span class="pg-kv-note">' . h(pg_return_user_names(array($statement['handled_by']))[(int) $statement['handled_by']]) . '</span>' : '') : '',
));

echo pg_page_shell(array(
    'title'               => lang(array('string' => 'Withdrawal #{var:1}', 'vars' => array($id))),
    'extra classes'       => 'store pg-measure-edit',
    'icon'                => 'store',
    'heading'             => lang(array('string' => 'Withdrawal #{var:1}', 'vars' => array($id))),
    'heading_description' => lang(array('string' => 'Order {var:1}', 'vars' => array($order_number))),
    'cancel'              => array('enable' => 'true', 'url' => 'view_returns.php?tab=withdrawals', 'title' => lang('Withdrawals')),
    'breadcrumb'          => array(
        array('label' => lang('Returns'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_returns.php?tab=returns'),
        array('label' => lang('Withdrawals'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_returns.php?tab=withdrawals'),
        array('label' => '#' . $id),
    ),
)) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '
    ' . pg_screen_toolbar(array('secondary' => array(array('label' => lang('View Order'), 'url' => 'view_order.php?id=' . (int) $statement['order_id'], 'icon' => 'bi-receipt')))) . '
    <div class="row g-7">
        <div class="col-12 lg:col-8 2xl:col-9 order-1">' . pg_withdrawal_card_html(((int) $statement['whole'] === 1) ? lang('The whole order') : lang('Only some items'), pg_withdrawal_lines_html($statement) . (($note !== '') ? '
                    <div class="mt-5"><div class="small fg-secondary mb-1">' . h(lang('The customer\'s note')) . '</div><div class="border rounded-4 p-3 bg-1 text-break">' . nl2br(h($note)) . '</div></div>' : '') . (((string) $statement['staff_note'] !== '') ? '
                    <div class="mt-5"><div class="small fg-secondary mb-1">' . h(($status === 'refused') ? lang('Why it was refused') : lang('What was done')) . '</div><div class="border rounded-4 p-3 bg-1 text-break">' . nl2br(h($statement['staff_note'])) . '</div></div>' : ''))
            . ($waits ? pg_withdrawal_moves_html($statement, $standing, $value) : '') . '
        </div>
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                <section class="card mb-7">
                    <div class="card-body">
                        <div class="mb-5">' . pg_withdrawal_status_pill($status) . '</div>
                        ' . $output_status . '
                        ' . ($order && ($standing['order_status'] !== 'cancelled') ? '<p class="small fg-secondary mt-5 mb-0">' . h(pg_withdrawal_timing_text(pg_withdrawal_timing($statement))) . '</p>' : '') . '
                    </div>
                </section>
                <section class="card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Buyer')) . '</h2>
                    <div class="card-body">' . $kv(array(
                        lang('Name') => h($statement['name']),
                        lang('Email') => h($email),
                        lang('How it was made') => h($sources[(string) $statement['source']] ?? $statement['source']),
                        lang('Order Number') => '<a href="view_order.php?id=' . (int) $statement['order_id'] . '">' . h($order_number) . '</a>' . (($standing['order_status'] === 'cancelled') ? '<span class="pg-kv-note">' . h(lang('The order was cancelled.')) . '</span>' : ''),
                        lang('Returns') => $returns,
                    )) . '
                    </div>
                </section>
            </div>
        </div>
    </div>
</main>
<script>
    // A return code belongs to its carrier: one still the contracted code of
    // the carrier chosen before, or empty, becomes the new carrier\'s.
    document.querySelectorAll("[data-pg-return-codes]").forEach(function (carrier) {
        var code = document.getElementById(carrier.id.replace("carrier_", "carrier_code_"));
        var codes = JSON.parse(carrier.getAttribute("data-pg-return-codes"));
        var before = codes[carrier.value] || "";

        carrier.addEventListener("change", function () {
            if ((code.value.trim() === "") || (code.value.trim() === before)) {
                code.value = codes[carrier.value] || "";
            }

            before = codes[carrier.value] || "";
        });
    });
</script>' . output_footer();

$liveform->remove_form();
