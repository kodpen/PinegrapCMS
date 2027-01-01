<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Correct the tax number" of View Order: the tax number and tax office a
 * placed order keeps, until a document was issued from it. The rules and the
 * write are includes/fn/order_tax_edit.php.
 *
 * Called with ?order_id= and, as View Order, &send_to=.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/save_bar.php');

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('order_id', 'tax_number', 'tax_office', 'tax_number_was', 'tax_office_was'));

$order_id = (int) ($_REQUEST['order_id'] ?? 0);
$order = ($order_id > 0) ? db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' LIMIT 1") : null;

if (!is_array($order)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

$liveform = new liveform('edit_order_tax_number');
$order_url = PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode(pg_send_to_url(''));

// Back to the order with a message there; nothing typed here is kept.
$leave = function ($refusal, $notice = '') use ($liveform, $order_url) {
    $liveform->remove_form();
    $target = new liveform('view_order');

    if ($refusal !== '') {
        $target->mark_error('_error', h($refusal));
    } else {
        $target->add_notice(h($notice));
    }

    go($order_url);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    // What was typed comes back with a refusal.
    $liveform->add_fields_to_session();

    $saved = pg_order_tax_edit_save(
        $order_id,
        array('tax_number' => $_POST['tax_number'] ?? '', 'tax_office' => $_POST['tax_office'] ?? ''),
        array('tax_number' => $_POST['tax_number_was'] ?? '', 'tax_office' => $_POST['tax_office_was'] ?? '')
    );

    // The form can answer a busy moment, not an order that is closed.
    if ($saved['refusal'] === 'busy') {
        $liveform->mark_error('_error', h(pg_order_tax_edit_refusal_text('busy')));
        go(pg_order_tax_edit_url($order_id));
    }

    if ($saved['refusal'] !== '') {
        $leave(pg_order_tax_edit_refusal_text($saved['refusal']));
    }

    if ($saved['error'] !== '') {
        $liveform->mark_error('tax_number', h($saved['error']));
        go(pg_order_tax_edit_url($order_id));
    }

    // The other person's number is named; saved again, the typed one replaces it.
    if ($saved['conflict']) {
        $now = trim($saved['stored']['tax_number'] . ' ' . $saved['stored']['tax_office']);
        $liveform->mark_error('tax_number', h(($now === '')
            ? lang('The tax number was emptied by somebody else while this form was open. Save again to put yours there.')
            : lang(array('string' => 'The tax number was changed by somebody else while this form was open and now reads: {var:1}. Save again to put yours in its place.', 'vars' => array($now)))));
        $liveform->assign_field_value('tax_number_was', $saved['stored']['tax_number']);
        $liveform->assign_field_value('tax_office_was', $saved['stored']['tax_office']);
        go(pg_order_tax_edit_url($order_id));
    }

    if (!$saved['changed']) {
        $leave('', lang('Nothing was changed.'));
    }

    if ($saved['stored']['tax_number'] !== '') {
        $notice = lang('The tax number has been saved.');
    } else {
        $notice = pg_order_tax_names_other($order, pg_order_tax_card($order_id, (int) $order['contact_id']))
            ? lang('The order goes by no tax number.')
            : lang('The order goes by the tax number on the contact card again.');
    }

    if (!empty($saved['invoice']['done'])) {
        $notice .= ' ' . lang('The invoice that waited for it has been issued.');
    }

    $leave('', $notice);
}

$refusal = pg_order_tax_ready() ? pg_order_tax_edit_refusal((string) $order['status'], pg_order_tax_edit_document($order)) : 'status';

if ($refusal !== '') {
    $leave(pg_order_tax_edit_refusal_text($refusal));
}

if (!$liveform->field_in_session('tax_number')) {
    foreach (pg_order_tax_own($order) as $name => $value) {
        $liveform->assign_field_value($name, $value);
        $liveform->assign_field_value($name . '_was', $value);
    }
}

$contact = pg_order_tax_card($order_id, (int) $order['contact_id']);
$card = pg_order_tax_pair(null, $contact);
$empty_help = pg_order_tax_names_other($order, $contact)
    ? lang('The order names another person than the contact card: left empty, it goes by no tax number.')
    : lang('Leave it empty and the order goes by the tax number on the contact card again.');
$number_label = (pg_erp_store_country() === 'TR') ? lang('VKN / TCKN') : lang('Tax number');

echo
    pg_page_shell(array(
        'title'               => lang('Correct the tax number'),
        'extra classes'       => 'store pg-measure-edit',
        'icon'                => 'store',
        'heading'             => lang('Correct the tax number'),
        'heading_description' => h(lang(array('string' => 'Order {var:1}', 'vars' => array($order['order_number'])))),
        'cancel'              => array('enable' => 'true', 'url' => $order_url),
        'breadcrumb'          => array(
            array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
            array('label' => lang(array('string' => 'Order {var:1}', 'vars' => array($order['order_number']))), 'url' => h($order_url)),
            array('label' => lang('Correct the tax number')),
        ),
    )) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    <form method="post" action="edit_order_tax_number.php" autocomplete="off">
        ' . get_token_field() . '
        <input type="hidden" name="order_id" value="' . $order_id . '">
        <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '">
        <input type="hidden" name="tax_number_was" value="' . h($liveform->get_field_value('tax_number_was')) . '">
        <input type="hidden" name="tax_office_was" value="' . h($liveform->get_field_value('tax_office_was')) . '">
        <div class="row g-7">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Tax number of the order')) . '</h2>
                    <div class="card-body">
                        <p class="form-text mt-0 mb-5">' . h(lang('The order keeps this number itself. The contact card and the ERP account stay as they are.')) . '</p>
                        <div class="mb-5">
                            <label class="form-label" for="tax_number">' . h($number_label) . '</label>
                            ' . $liveform->output_field(array('type' => 'text', 'name' => 'tax_number', 'id' => 'tax_number', 'class' => 'form-control', 'maxlength' => (string) pg_vat_tax_number_width(pg_order_tax_edit_country($order)), 'spellcheck' => 'false', 'autocomplete' => 'off', 'aria-describedby' => 'tax_number_help')) . '
                            <div class="form-text" id="tax_number_help">' . h($empty_help) . '</div>
                        </div>
                        <div class="mb-5">
                            <label class="form-label" for="tax_office">' . h(lang('Tax Office')) . '</label>
                            ' . $liveform->output_field(array('type' => 'text', 'name' => 'tax_office', 'id' => 'tax_office', 'class' => 'form-control', 'maxlength' => '100', 'autocomplete' => 'off')) . '
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <div class="position-sticky" style="top:3.3rem;">
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Contact card')) . '</h2>
                        <div class="card-body pt-0">
                            <dl class="pg-kv">
                                <div><dt>' . h($number_label) . '</dt><dd class="text-break">' . h(($card['tax_number'] !== '') ? $card['tax_number'] : lang('None')) . '</dd></div>
                                ' . (($card['tax_office'] !== '') ? '<div><dt>' . h(lang('Tax Office')) . '</dt><dd class="text-break">' . h($card['tax_office']) . '</dd></div>' : '') . '
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
            ' . pg_save_bar('
                <a class="pg-button pg-button-quiet" href="' . h($order_url) . '">' . h(lang('Cancel')) . '</a>
                <button type="submit" data-pg-save-shortcut class="pg-button pg-button-fill">' . h(lang('Save')) . '</button>') . '
        </div>
    </form>
</main>' . output_footer();

$liveform->remove_form();
