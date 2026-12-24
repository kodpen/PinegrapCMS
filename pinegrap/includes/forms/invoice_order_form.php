<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Invoice an Order screen (add_erp_invoice.php) in the wide layout: the
 * form column with the Order card (the order picker), the sticky status
 * column with the Summary (how many orders wait for an invoice, how many of
 * them still await payment, what the invoice takes from the order, the way
 * to a typed invoice) and the sticky save bar with Create the Invoice. The
 * screen keeps its gates, the order query, the form tag and the POST.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * How many orders wait for an invoice, how many of those are still awaiting
 * payment (pg_order_awaiting_payment()), and how many the picker lists.
 *
 * The picker lists the newest $limit orders. When it is full, more may wait
 * than it shows, so the screen's count query ($all) gives the two counts.
 *
 * @param array      $open_orders The orders rows the picker offers
 * @param int        $limit       The most rows the picker's query returns (0: no limit)
 * @param array|null $all         ['orders' => n, 'awaiting' => n] over every order
 *                                waiting, read when the list is full; null if not read
 * @return array  ['orders' => int, 'awaiting' => int, 'listed' => int]
 */
function pg_invoice_order_form_counts($open_orders, $limit = 0, $all = null)
{
    $counts = array('orders' => 0, 'awaiting' => 0, 'listed' => 0);

    foreach ((array) $open_orders as $order) {
        if (!is_array($order)) {
            continue;
        }

        $counts['orders']++;

        if (pg_order_awaiting_payment($order)) {
            $counts['awaiting']++;
        }
    }

    $counts['listed'] = $counts['orders'];

    if (((int) $limit > 0) && ($counts['listed'] >= (int) $limit) && is_array($all)
        && ((int) ($all['orders'] ?? 0) >= $counts['listed'])) {
        $counts['orders'] = (int) $all['orders'];
        $counts['awaiting'] = (int) ($all['awaiting'] ?? 0);
    }

    return $counts;
}

/**
 * The notice shown on the new invoice when its order's money has not
 * arrived: the invoice then has no payment date until the payment is
 * recorded (erp_order_payment_date()).
 *
 * @param array|null $order orders row: status, payment_method, transaction_id,
 *                          paid_at, order_date, type, erp_on_account (optional)
 * @return string  The notice, plain text; '' when the order is paid
 */
function pg_invoice_order_form_created_notice($order)
{
    // The payment date follows paid_at alone: a part the gift cards left
    // unpaid does not take it off.
    if (!is_array($order) || !pg_order_payment_not_arrived($order)) {
        return '';
    }

    if ((int) ($order['erp_on_account'] ?? 0) === 1) {
        return lang('This order was put on the customer\'s account; the invoice has no payment date until it is paid.');
    }

    if (pg_order_payment_may_pend((string) ($order['payment_method'] ?? ''), (string) ($order['transaction_id'] ?? ''))) {
        return lang('This order\'s payment is still pending with its payment service; the invoice has no payment date yet.');
    }

    if (pg_order_card_uncharged($order)) {
        return lang('The card of this order has not been charged yet; the invoice has no payment date yet.');
    }

    return lang('This order is still awaiting its bank transfer; the invoice has no payment date yet.');
}

/**
 * The form column: the Order card with the picker and its help line.
 *
 * @param string $order_field The picker, already HTML (liveform output_field())
 * @return string  HTML
 */
function pg_invoice_order_form_card($order_field)
{
    return '
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Order') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <label for="order_id" class="form-label">' . lang('Order') . '</label>
                                    ' . $order_field . '
                                    <div class="form-text">' . lang('Completed orders that are linked to a contact or an account and have not been invoiced yet. Orders still awaiting payment are marked.') . '</div>
                                </div>
                            </div>
                        </div>';
}

/**
 * The sticky status column: the Summary with the order counts, what the
 * invoice takes from the order, and a link to type an invoice in instead.
 *
 * @param array  $counts     pg_invoice_order_form_counts(); with more orders than
 *                           listed, a note says older ones are invoiced from their screen;
 *                           with before, outside (orders kept out), books_start (Y-m-d)
 *                           and can_mark: pg_invoice_order_form_kept_out()
 * @param string $manual_url The typed invoice screen (add_erp_manual_invoice.php)
 * @return string  HTML
 */
function pg_invoice_order_form_status($counts, $manual_url)
{
    $orders = (int) ($counts['orders'] ?? 0);
    $awaiting = (int) ($counts['awaiting'] ?? 0);
    $listed = (int) ($counts['listed'] ?? $orders);

    return '
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Summary') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <dl class="mb-3">'
        . pg_invoice_order_form_status_row(lang('Orders to invoice'), (string) $orders, false)
        . pg_invoice_order_form_status_row(lang('Awaiting payment'), ($awaiting > 0) ? '<span class="badge theme-warning">' . $awaiting . '</span>' : '0', true) . '
                                        </dl>' . pg_invoice_order_form_kept_out($counts) . (($orders > $listed)
            ? '
                                        <p class="form-text mt-0">' . lang(array('string' => 'The list shows the newest {var:1} of them. Invoice an older order from its order screen.', 'vars' => $listed)) . '</p>'
            : '') . '
                                        <p class="form-text mt-0">' . lang('The invoice takes its figures from the order. Shipping and any surcharge become lines; an order discount is spread over the lines it applied to.') . '</p>
                                        <p class="form-text">' . lang('For a sale outside the shop or a supplier\'s bill, type the invoice in instead:') . '</p>
                                        <a href="' . h($manual_url) . '" class="btn btn-sm btn-outline theme-secondary w-100"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>' . lang('New Invoice') . '</a>
                                    </div>
                                </div>
                            </div>
                        </div>';
}

/**
 * How many orders without an invoice are not offered, for which reason, and
 * the way to see them; the same screen marks several orders at once. Pure but
 * for lang() and the site's date format.
 *
 * @param array $counts  orders, before, outside, books_start (Y-m-d), can_mark
 *                       (the mark's column is there)
 * @return string  HTML
 */
function pg_invoice_order_form_kept_out($counts)
{
    $lines = array();
    $before = (int) ($counts['before'] ?? 0);
    $outside = (int) ($counts['outside'] ?? 0);

    if ($before > 0) {
        $lines[] = array('before', lang(array('string' => '{var:1} order(s) placed before {var:2}, the day the books start, are not offered.', 'vars' => array(pg_format_number($before, 0), prepare_form_data_for_output((string) ($counts['books_start'] ?? ''), 'date', false)))));
    }

    if ($outside > 0) {
        $lines[] = array('outside', lang(array('string' => '{var:1} order(s) invoiced outside Pinegrap are not offered.', 'vars' => array(pg_format_number($outside, 0)))));
    }

    $html = '';

    foreach ($lines as $line) {
        $html .= '
                                        <p class="form-text mt-0">' . h($line[1]) . ' <a href="erp_orders_to_invoice.php?show=' . $line[0] . '">' . lang('See them') . '</a></p>';
    }

    if (((int) ($counts['orders'] ?? 0) > 0) && !empty($counts['can_mark'])) {
        $html .= '
                                        <p class="form-text mt-0">' . lang('Were some orders invoiced elsewhere?') . ' <a href="erp_orders_to_invoice.php">' . lang('Mark several at once') . '</a></p>';
    }

    return $html;
}

/**
 * One Summary row of the status column: a label and its value.
 *
 * @param string $label The label, plain text
 * @param string $value The value, already HTML
 * @param bool   $last  False draws the line under the row
 * @return string  HTML
 */
function pg_invoice_order_form_status_row($label, $value, $last = true)
{
    return '
                                            <div class="d-flex justify-content-between gap-3 py-2' . ($last ? '' : ' border-bottom') . '">
                                                <dt class="fw-normal">' . h($label) . '</dt>
                                                <dd class="mb-0 fw-bold text-end">' . $value . '</dd>
                                            </div>';
}

/**
 * The screen row: the form column, the status column and the sticky save
 * bar with Create the Invoice, disabled while no order waits.
 *
 * @param string $columns     pg_invoice_order_form_card() . pg_invoice_order_form_status()
 * @param bool   $can_create  At least one order can be picked
 * @return string  HTML
 */
function pg_invoice_order_form_layout($columns, $can_create)
{
    return '
                    <div class="row">' . $columns . '
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class="btn-group flex-wrap justify-content-center">
                                        <button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success"' . ($can_create ? '' : ' disabled') . '><i class="bi bi-receipt me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Create the Invoice') . '</span></button>
                                    </div>
                                </div>
                            </nav>
                        </div>
                    </div>';
}
