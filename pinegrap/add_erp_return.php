<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - raise a return against an invoice.
 *
 * Every line of the original is listed with what is still returnable on it, so
 * a partial return is the same screen as a full one. Nothing is edited on the
 * original document: the return is its own paper, with its own number.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user)) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
include_once('liveform.class.php');
$liveform = new liveform('add_erp_return');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_invoices.php';

// One value only: an array (?invoice_id[]=x) cast to 1 and opened the
// first invoice.
$invoice_id = is_scalar($_REQUEST['invoice_id'] ?? null) ? (int) $_REQUEST['invoice_id'] : 0;

$invoice = ($invoice_id > 0)
    ? db_item("SELECT i.*, a.title AS account_title
        FROM erp_invoices i
        LEFT JOIN erp_accounts a ON i.account_id = a.id
        WHERE i.id = '" . $invoice_id . "' LIMIT 1")
    : null;

if (!is_array($invoice)) {
    output_error(lang('The invoice could not be found.') . ' <a href="' . h($list_url) . '">' . lang('Invoices') . '</a>', 404);
    exit();
}

$invoice_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id;

// Only an issued invoice takes a return: the form is not drawn, and not
// read, for a draft, a cancelled invoice or a return document.
if (($refusal = erp_return_refusal($invoice)) !== '') {
    $refused_url = ((string) $invoice['status'] === 'draft')
        ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice_draft.php?id=' . $invoice_id
        : $invoice_url;
    output_error(h($refusal) . ' <a href="' . h($refused_url) . '">' . lang('Invoice') . '</a>');
    exit();
}

// The refund the screen was opened after (view_return.php): the key its
// quantities are kept under, carried through the form so a refused save and
// a reload show them again.
$refund_key = is_string($_REQUEST['refund'] ?? null) ? $_REQUEST['refund'] : '';

// If the form has not been submitted yet, then show it.
if (!$_POST) {

    // The order the screen was opened from, carried to the form: one value
    // only, an array (?back_order[]=x) cast to 1.
    $back_order_id = is_scalar($_GET['back_order'] ?? null) ? (int) $_GET['back_order'] : 0;
    $lines = erp_returnable_lines($invoice_id);
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_kept.php');

    // Asked from an order that goes on: only what was refunded.
    $order_preset = null;

    if (($refund_key === '') && ($back_order_id > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_cover.php');
        $order_preset = erp_return_order_preset($invoice, $back_order_id);

        // No whole piece waits: kept parts that came back later may. Opened
        // as after their refund, the form knows whose they are.
        if (($order_preset === array()) || !erp_return_lines_left($lines)) {
            $waiting = erp_return_later_waiting($invoice, $lines, $back_order_id);

            if ($waiting['return_id'] > 0) {
                go(PATH . SOFTWARE_DIRECTORY . '/add_erp_return.php?' . http_build_query(array(
                    'invoice_id' => $invoice_id,
                    'back_order' => $back_order_id,
                    'refund'     => erp_return_hand_off_keep($invoice_id, $waiting['quantities'], $waiting['return_id']),
                )));
            }
        }
    }

    // Kept parts of a set that came back later: the set's own line may have
    // nothing left to return.
    $later = erp_return_later_parts($invoice, $lines, (int) erp_return_hand_off_return($invoice_id, $refund_key));

    if (!$later && !erp_return_lines_left($lines)) {
        output_error(lang('Everything on this invoice has already been returned.')
            . ' <a href="' . h($invoice_url) . '">' . lang('Invoice') . '</a>');
        exit();
    }

    // Opened from the invoice itself, not after a refund on the order: goods
    // the order did not send yet are given back there.
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_unsent.php');
    $unsent = (($refund_key === '') && ($back_order_id < 1)) ? erp_return_unsent($invoice, $lines) : array('units' => 0, 'lines' => null, 'orders' => array());

    if ($liveform->field_in_session('issue_date') == false) {
        $liveform->assign_field_value('issue_date', prepare_form_data_for_output(date('Y-m-d'), 'date'));

        // Everything back, because that is the common case; anything less is a
        // number the user lowers rather than a set of boxes they have to tick.
        // Sent here after a refund, the quantities are the ones refunded, so
        // the money and the document agree: kept in the session
        // (view_return.php) or named in the address (view_order.php).
        $preset_qty = (isset($_GET['qty']) && is_array($_GET['qty'])) ? $_GET['qty'] : null;

        if ($refund_key !== '') {
            $preset_qty = erp_return_hand_off_read($invoice_id, $refund_key);

            // Another session, or one that ended: everything left on the
            // invoice would credit goods whose money was not given back.
            if ($preset_qty === null) {
                $preset_qty = array();
                $liveform->add_warning(h(lang('The refunded quantities are no longer kept in this session, so the lines are empty. Enter the quantities that were refunded.')));
            }
        }

        if (($preset_qty === null) && ($back_order_id > 0)) {
            $preset_qty = $order_preset;

            if ($preset_qty === array()) {
                $liveform->add_warning(h(lang('The refund does not say which goods came back without a return invoice, so the lines are empty. Enter the quantities that came back.')));
            }
        }

        $decimal_mark = erp_decimal_comma() ? ',' : '.';

        foreach ($lines as $line) {
            // Each quantity is one number: an array (?qty[5][]=x) cast to 1
            // and put one back; it counts as none refunded on that line. A
            // line below zero starts empty: it comes back with the goods in
            // proportion (erp_return_credit_quantities()).
            $preset = $preset_qty[(int) $line['id']] ?? 0;
            $quantity = ($preset_qty !== null)
                ? min((float) $line['remaining_qty'], max(0, is_scalar($preset) ? (float) $preset : 0))
                : (((int) $line['line_total'] < 0) ? 0 : erp_return_unsent_preset($unsent, $line['id'], $line['remaining_qty']));
            // Written the way the box is read back (erp_quantity_in()): the
            // store's decimal mark and no grouping, so 1250,5 is not taken
            // for 1.25 nor 1.250 for one and a quarter.
            $liveform->assign_field_value('qty_' . (int) $line['id'],
                ($quantity > 0) ? rtrim(rtrim(number_format($quantity, 4, $decimal_mark, ''), '0'), $decimal_mark) : '');
        }
    }

    $chosen = array();

    foreach ($lines as $line) {
        $chosen[(int) $line['id']] = erp_quantity_in((string) $liveform->get_field_value('qty_' . (int) $line['id']));
    }

    // The parts of returned sets the buyer kept come off the document: said
    // beside the line, by the quantities the form opens with.
    $kept = erp_return_kept_lines($invoice, $lines, $chosen, erp_return_hand_off_return($invoice_id, $refund_key));
    $part_ids = array();

    foreach ($lines as $line) {
        $part_ids[(int) $line['id']] = array_merge(array_keys($kept[(int) $line['id']]['parts'] ?? array()), array_keys($later[(int) $line['id']] ?? array()));
    }

    $kept_names = erp_return_part_names($invoice, $lines, $part_ids);
    $output_lines = '';

    // Sizes of one product share their name: the code tells which line comes back.
    $codes = erp_line_product_codes($lines);

    // Opened from the invoice itself, not after a refund on the order.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
    $output_tickets = (($refund_key === '') && ($back_order_id < 1)) ? pg_return_erp_tickets_note($invoice, $user) : '';
    // Whose each line is, on an invoice of several orders.
    $order_numbers = (count($orders = erp_invoice_orders_from($invoice, $lines)) > 1) ? pg_return_order_numbers($orders) : array();
    $output_unsent = erp_return_unsent_html($unsent['units'], (int) $invoice['order_id'], ((int) $user['role'] < 3) || !empty($user['manage_ecommerce']),
        array_intersect_key($order_numbers, array_flip($unsent['orders'])));

    foreach ($lines as $line) {
        $returned = (float) $line['returned_qty'];
        $output_kept = '';

        foreach ($kept[(int) $line['id']]['parts'] ?? array() as $product_id => $part) {
            $output_kept .= '<div class="small fg-secondary">' . h(lang(array('string' => 'less {var:1} × {var:2} kept: {var:3}',
                'vars' => array($part['units'], $kept_names[(int) $line['id']][$product_id], erp_money_out_currency($part['amount'], (string) $invoice['currency']))))) . '</div>';
        }

        foreach ($later[(int) $line['id']] ?? array() as $product_id => $part) {
            $output_kept .= '<div class="small">' . h(lang(array('string' => 'Parts that come back: {var:1}',
                'vars' => array($part['units'] . ' × ' . $kept_names[(int) $line['id']][$product_id] . ' (' . erp_money_out_currency($part['amount'], (string) $invoice['currency']) . ')')))) . '</div>';
        }

        $output_lines .= '
            <tr>
                <td class="align-middle fg-secondary d-none sm:d-table-cell">' . (int) $line['line_no'] . '</td>
                <td class="align-middle">' . h($line['description']) . erp_line_code_html($codes[(int) $line['product_id']] ?? '', $line['description'])
                    . (isset($order_numbers[(int) $line['order_id']]) ? '<div class="small fg-secondary">' . h(lang(array('string' => 'Order #{var:1}', 'vars' => array((string) $order_numbers[(int) $line['order_id']])))) . '</div>' : '')
                    . (($returned > 0) ? '<div class="small fg-warning sm:d-none">' . lang('Already Returned') . ': ' . h(erp_quantity_text($returned)) . '</div>' : '') . $output_kept . '</td>
                <td class="align-middle text-end text-nowrap">' . erp_quantity_unit_html($line['quantity'], (string) $line['unit_code']) . '</td>
                <td class="align-middle text-end text-nowrap d-none sm:d-table-cell ' . (($returned > 0) ? 'fg-warning' : 'fg-secondary') . '">' . h(erp_quantity_text($returned)) . '</td>
                <td class="align-middle text-end text-nowrap d-none sm:d-table-cell">' . h(erp_price_out(erp_price_exact($line, 'unit_price'), (string) $invoice['currency'])) . '</td>
                <td class="align-middle" style="width:7rem;min-width:6rem">'
                    . (($line['remaining_qty'] > 0.00001)
                        ? $liveform->output_field(array(
                            'type' => 'text', 'name' => 'qty_' . (int) $line['id'],
                            'id' => 'qty_' . (int) $line['id'],
                            'class' => 'form-control form-control-sm text-end',
                            'inputmode' => 'decimal', 'maxlength' => '10', 'autocomplete' => 'off',
                            'aria-label' => lang('Returning')))
                            . (((int) $line['line_total'] < 0) ? '<div class="form-text">' . lang('Left empty or at 0, it comes back with the goods in proportion.') . '</div>' : '')
                        : '<span class="fg-secondary">&mdash;</span>') . '</td>
            </tr>';
    }

    echo
    pg_page_shell([
        'title' => lang('Return an Invoice'),
        'extra classes' => 'erp erp_invoices pg-measure-edit',
        'icon' => 'erp',
        'heading' => lang('Return an Invoice'),
        'heading_description' => lang('Give back what came back. The original is left as it was issued; this is a document of its own.'),
        'cancel' => array('enable' => 'true', 'url' => 'edit_erp_invoice.php?id=' . $invoice_id),
        'breadcrumb' => array(
            array('label' => lang('Invoices'), 'url' => $list_url),
            array('label' => $invoice['full_number'], 'url' => $invoice_url),
            array('label' => lang('Return an Invoice')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . $output_tickets . $output_unsent . '

            <form name="form" action="add_erp_return.php" method="post">
                ' . get_token_field() . '
                ' . (($back_order_id > 0) ? '<input type="hidden" name="back_order" value="' . $back_order_id . '" />' : '') . '
                ' . (($refund_key !== '') ? '<input type="hidden" name="refund" value="' . h($refund_key) . '" />' : '') . '
                <input type="hidden" name="invoice_id" value="' . $invoice_id . '" />

                <div class="row">
                <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">
                        ' . lang('Return an Invoice') . '
                    </h2>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-12 pg-field-span-3 my-3">
                                <label for="issue_date" class="form-label">' . lang('Date') . '</label>
                                ' . $liveform->output_field(array(
                                    'type' => 'text', 'id' => 'issue_date', 'data-pg-date' => '', 'name' => 'issue_date',
                                    'class' => 'form-control', 'size' => '10', 'maxlength' => '10',
                                    'autocomplete' => 'off')) . '
                                ' . get_date_picker_format() . pg_fields_script() . '
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">
                        ' . lang('Lines') . '
                    </h2>
                    <div class="card-body p-0 position-relative table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th class="d-none sm:d-table-cell" style="width:3rem">#</th>
                                    <th>' . lang('Description') . '</th>
                                    <th class="text-end">' . ((((string) $invoice['direction']) === 'purchase') ? lang('Bought') : lang('Sold')) . '</th>
                                    <th class="text-end d-none sm:d-table-cell">' . lang('Already Returned') . '</th>
                                    <th class="text-end d-none sm:d-table-cell">' . lang('Unit price') . '</th>
                                    <th class="text-end">' . lang('Returning') . '</th>
                                </tr>
                            </thead>
                            <tbody>' . $output_lines . '</tbody>
                        </table>
                    </div>
                    <div class="card-footer bg-reset border-0">
                        <div class="form-text">' . lang('Set a quantity to zero to leave that line out; a line below zero left at zero comes back with the goods in proportion. Returning everything gives back exactly what the invoice charged.') . '</div>
                    </div>
                </div>
                </div>
                <!-- The invoice being returned is read, not filled: it sits
                     beside the form, written after it, so on a narrow screen
                     it does not push the date and the lines down. -->
                <div class="col-12 lg:col-4 2xl:col-3 order-2">
                    <div class="position-sticky" style="top:3.3rem;">
                        <div class="card my-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Summary') . '</h2>
                            <div class="card-body pt-0">
                                <dl class="row mb-0">
                                    <dt class="sm:col-5 fg-secondary fw-normal">' . lang('Invoice') . '</dt><dd class="sm:col-7"><a href="' . h($invoice_url) . '">' . h($invoice['full_number']) . '</a></dd>
                                    <dt class="sm:col-5 fg-secondary fw-normal">' . lang('Account') . '</dt><dd class="sm:col-7 text-break">' . h((string) $invoice['account_title']) . '</dd>
                                    <dt class="sm:col-5 fg-secondary fw-normal">' . lang('Invoice Date') . '</dt><dd class="sm:col-7">' . h(prepare_form_data_for_output((string) $invoice['issue_date'], 'date')) . '</dd>
                                    <dt class="sm:col-5 fg-secondary fw-normal">' . lang('Invoice Total') . '</dt><dd class="sm:col-7 mb-0">' . h(erp_money_out_currency((int) $invoice['grand_total'], (string) $invoice['currency'])) . '</dd>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            <button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success"><i class="bi bi-arrow-return-left me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string' => 'Create the Return')) . '</span></button>
                        </div>
                    </div>
                </nav>
                </div>
                </div>
            </form>
        </div>
    </div>
</main>' .
    output_footer();

    $liveform->remove_form();

// Otherwise the form has been submitted so process it.
} else {

    validate_token_field();

    $returnable = erp_returnable_lines($invoice_id);

    // Every field of the form is one value, a quantity per line included. One
    // posted as an array counts as not given: (string) read an array date or
    // quantity as "Array" with a notice, (int) an array order to go back to
    // as order 1.
    pg_request_single_values(array_merge(array('issue_date', 'back_order'), array_map(function ($line) {
        return 'qty_' . (int) $line['id'];
    }, $returnable)));

    $liveform->add_fields_to_session();

    // Back to the form with the order it was opened from, so a refused date
    // or quantity still ends on the order's documents card once saved.
    $back_order_id = is_scalar($_POST['back_order'] ?? null) ? (int) $_POST['back_order'] : 0;
    $back = PATH . SOFTWARE_DIRECTORY . '/add_erp_return.php?invoice_id=' . $invoice_id
        . (($back_order_id > 0) ? '&back_order=' . $back_order_id : '')
        . (($refund_key !== '') ? '&refund=' . urlencode($refund_key) : '');

    $issue_date = trim((string) $liveform->get_field_value('issue_date'));

    if (($issue_date !== '') && (validate_date($issue_date) == false)) {
        $liveform->mark_error('issue_date', lang('Please enter a valid date.'));
        go($back);
    }

    $quantities = array();

    foreach ($returnable as $line) {
        // erp_quantity_in() reads 1.250,5 and 1,250 the way the store writes
        // them; it drops a minus sign, so a negative figure stays a line
        // that is not returned.
        $raw = trim((string) $liveform->get_field_value('qty_' . (int) $line['id']));
        $quantities[(int) $line['id']] = (($raw === '') || (strpos($raw, '-') !== false)) ? 0 : erp_quantity_in($raw);
    }

    $result = erp_invoice_return(array(
        'invoice_id' => $invoice_id,
        'quantities' => $quantities,
        'return_id' => erp_return_hand_off_return($invoice_id, $refund_key),
        'issue_date' => ($issue_date !== '') ? prepare_form_data_for_input($issue_date, 'date') : date('Y-m-d'),
        'created_by' => (int) $user['id'],
    ));

    if (!$result['success']) {
        $liveform->mark_error('_error', h($result['error']));
        go($back);
    }

    log_activity(lang(array('string' => 'erp return ({var:1}) was created', 'vars' => $result['full_number'])), $_SESSION['sessionusername']);

    $liveform->remove_form();

    // Asked from an order's documents card: back to the order, where the next
    // step (the money) is waiting.
    if ($back_order_id > 0) {
        $liveform_order = new liveform('view_order');
        $liveform_order->add_notice(lang(array('string' => 'Return {var:1} created.', 'vars' => h($result['full_number']))));
        go(PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . $back_order_id . '#erp_order_documents');
    }

    $liveform_document = new liveform('edit_erp_invoice');
    $liveform_document->add_notice(lang(array('string' => 'Return {var:1} created.', 'vars' => h($result['full_number']))));

    foreach (array_merge(erp_stock_shortage_warnings((int) $result['invoice_id']), erp_stock_fraction_warnings((int) $result['invoice_id'])) as $stock_warning) {
        $liveform_document->add_warning($stock_warning);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_measure.php');

    if (($measure_notice = erp_stock_measure_notice((int) $result['invoice_id'])) !== '') {
        $liveform_document->add_notice($measure_notice);
    }

    $repeat_warning = erp_invoice_recurring_returned_html(erp_invoice_recurrence_reaching($invoice_id), 'edit_erp_invoice.php?id=');

    if ($repeat_warning !== '') {
        $liveform_document->add_warning($repeat_warning);
    }

    go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . (int) $result['invoice_id']);
}
