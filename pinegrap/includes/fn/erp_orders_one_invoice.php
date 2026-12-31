<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One invoice for the selected orders: the window of Orders without an
 * Invoice (erp_orders_to_invoice.php). It shows what
 * erp_invoice_orders_review() answers before anything is written, and the
 * confirm hands the orders that were shown to erp_invoice_from_orders(),
 * which reads them again under their locks.
 *
 * Loaded where it is needed (require_once), not by functions.php; its caller
 * has loaded includes/erp/bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');

/**
 * The refused orders, each named under its reason. No list is cut: an order
 * left out is one somebody has to invoice another way. Pure.
 *
 * @param array $refused erp_invoice_order_refused() rows
 * @return string[] plain text, one line a reason
 */
function pg_erp_one_invoice_refused_texts(array $refused)
{
    $numbers = array();

    foreach ($refused as $row) {
        $numbers[(string) $row['error']][] = ((int) $row['order_number'] > 0) ? '#' . (int) $row['order_number'] : '';
    }

    $texts = array();

    foreach ($numbers as $reason => $list) {
        $named = pg_bulk_result_names(array_filter($list, 'strlen'), max(1, count($list)));
        $texts[] = (($named !== '') ? $named . ': ' : '') . $reason;
    }

    return $texts;
}

/**
 * The order ids the window's confirm posts, null when they cannot be read.
 * Which of them may stand on the invoice is erp_invoice_from_orders()' to
 * answer. Pure.
 *
 * @param mixed $posted the ids as the window holds them, separated by commas
 * @return int[]|null
 */
function pg_erp_one_invoice_posted_ids($posted)
{
    if (!is_string($posted) || (preg_match('/^[1-9][0-9]{0,9}(,[1-9][0-9]{0,9})*$/D', $posted) !== 1)) {
        return null;
    }

    return array_map('intval', explode(',', $posted));
}

/**
 * What the window shows of a selection. Writes nothing.
 *
 * @param int[]|null $order_ids null when more were selected than the list reads
 * @return array error (why no invoice can be written, '' when one can), rows (order_id, number, day,
 *               total and currency of each order on it, in the order of the paper), sum, currency,
 *               account (its name), opened (the day of the account's opening balance when an order
 *               is not newer than it, or ''), refused (erp_invoice_order_refused() rows)
 */
function pg_erp_one_invoice_review($order_ids)
{
    $shown = array('error' => '', 'rows' => array(), 'sum' => 0, 'currency' => '', 'account' => '', 'opened' => '', 'refused' => array());

    // Asked before the orders are read: the selection can be the whole list.
    $refusal = erp_invoice_order_count_refusal(($order_ids === null) ? ERP_INVOICE_ORDERS_MAX + 1 : count(erp_invoice_order_ids($order_ids)));

    if (($refusal === '') && !erp_invoice_line_orders_ready()) {
        $refusal = erp_notice_key('orders_need_update');
    }

    if ($refusal !== '') {
        return array('error' => erp_notice_text($refusal)) + $shown;
    }

    $review = erp_invoice_orders_review($order_ids);
    $shown['refused'] = $review['refused'];
    $shown['currency'] = $review['currency'];

    if (count($review['order_ids']) < 2) {
        return array('error' => erp_notice_text(erp_notice_key('orders_too_few'))) + $shown;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');

    $openings = erp_openings_dates($review['account_id']);
    $wrong = array();

    foreach ($review['order_ids'] as $order_id) {
        $order = $review['orders'][$order_id];
        $built = erp_order_invoice_build($order, $review['items'][$order_id]);
        $total = (int) $built['totals']['grand_total'];
        $day = date('Y-m-d', (int) $order['order_date']);

        if ($total !== $built['expected']) {
            $wrong[] = (int) $order['order_number'];
        }

        $shown['opened'] = $shown['opened'] ?: erp_opening_covers_day($review['account_id'], $day, $openings);
        $shown['sum'] += $total;
        $shown['rows'][] = array('order_id' => (int) $order_id, 'number' => (int) $order['order_number'], 'day' => $day, 'total' => $total);
    }

    if ($wrong) {
        $shown['error'] = erp_notice_text(erp_notice_key('orders_total_mismatch', array(implode(', ', $wrong))));
    }

    $shown['account'] = (string) db_value("SELECT title FROM erp_accounts WHERE id = '" . (int) $review['account_id'] . "' LIMIT 1");

    return $shown;
}

/**
 * The window's body. The attribute data-one-invoice marks an answer of this
 * function; its value is the number of orders the invoice will stand for, 0
 * when none can be written.
 *
 * @param array  $review     pg_erp_one_invoice_review()
 * @param string $issue_date Y-m-d
 * @param string $series     the series the number is taken from
 * @return string HTML
 */
function pg_erp_one_invoice_dialog_body(array $review, $issue_date, $series)
{
    $left = '';

    foreach (pg_erp_one_invoice_refused_texts($review['refused']) as $text) {
        $left .= '<li>' . h($text) . '</li>';
    }

    if ($left !== '') {
        $left = '<div class="col-12" data-one-invoice-refused><p class="pg-field-label mb-2">' . h(lang('Not on this invoice')) . '</p><ul class="pg-text-meta mb-0 ps-6">' . $left . '</ul></div>';
    }

    if ($review['error'] !== '') {
        return '<div data-one-invoice="0"><div class="row g-5"><div class="col-12"><p class="mb-0">' . h($review['error']) . '</p></div>' . $left . '</div></div>';
    }

    $rows = '';

    foreach ($review['rows'] as $row) {
        $rows .= '<tr><td>#' . (int) $row['number'] . '</td>'
            . '<td>' . h(prepare_form_data_for_output($row['day'], 'date', false)) . '</td>'
            . '<td class="text-end pg-tabular text-nowrap">' . h(erp_money_out_currency($row['total'], $review['currency'])) . '</td></tr>';
    }

    $facts = '';

    foreach (array(
        lang('Customer') => $review['account'],
        lang('Issue date') => prepare_form_data_for_output($issue_date, 'date', false),
        lang('Series') => $series,
    ) as $label => $value) {
        $facts .= '<div class="' . (($facts === '') ? 'col-12' : 'col-6') . ' sm:col-4"><p class="pg-field-label mb-1">' . h($label) . '</p><p class="mb-0 text-break">' . h($value) . '</p></div>';
    }

    $opened = ($review['opened'] === '') ? '' : '<div class="col-12"><div class="alert theme-warning small mb-0" role="status">' . h(lang(array(
        'string' => 'The account has an opening balance of {var:1}, and some of these orders are not newer. If that balance already holds them, this invoice counts them twice.',
        'vars' => array(prepare_form_data_for_output($review['opened'], 'date', false)),
    ))) . '</div></div>';

    return '<div data-one-invoice="' . count($review['rows']) . '">
            <input type="hidden" name="orders" value="' . implode(',', array_map('intval', array_column($review['rows'], 'order_id'))) . '">
            <div class="row g-5">
            ' . $facts . $opened . '
            <div class="col-12">
                <div class="table-responsive"><table class="table my-0">
                    <thead><tr><th scope="col">' . h(lang('Order')) . '</th><th scope="col">' . h(lang('Order Date')) . '</th><th scope="col" class="text-end">' . h(lang('Total')) . '</th></tr></thead>
                    <tbody>' . $rows . '</tbody>
                    <tfoot><tr><th scope="row" colspan="2">' . h(lang(array('string' => '{var:1} orders', 'vars' => array(pg_format_number(count($review['rows']), 0))))) . '</th><th class="text-end pg-tabular text-nowrap">' . h(erp_money_out_currency($review['sum'], $review['currency'])) . '</th></tr></tfoot>
                </table></div>
            </div>' . $left . '
            </div>
        </div>';
}

/**
 * The button of the bulk bar that opens the window.
 *
 * @return string HTML
 */
function pg_erp_one_invoice_button()
{
    return '<button type="button" class="no-submit pg-button pg-button-quiet" id="one_invoice_open" data-bs-toggle="dialog" data-bs-target="#one_invoice_dialog"><i class="bi bi-receipt" aria-hidden="true"></i>' . h(lang('One invoice for the selected orders')) . '</button>';
}

/**
 * The window and its script. The body is read when it opens, because the
 * selection can be the whole list.
 *
 * @param string $show the list's group, to come back to
 * @return string HTML
 */
function pg_erp_one_invoice_dialog($show)
{
    return '<dialog id="one_invoice_dialog" class="dialog" aria-labelledby="one_invoice_title" data-pg-question>
        <form method="post" action="erp_orders_to_invoice.php" class="disable_shortcut" id="one_invoice_form">
            ' . get_token_field() . '
            <input type="hidden" name="erp_action" value="one_invoice">
            <input type="hidden" name="show" value="' . h($show) . '">
            <div class="dialog-header">
                <h5 class="dialog-title" id="one_invoice_title">' . h(lang('One invoice for the selected orders')) . '</h5>
                <button type="button" class="btn-close no-submit" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body" id="one_invoice_body" aria-live="polite" data-loading="' . h(lang('Reading the selected orders…')) . '" data-failed="' . h(lang('The selected orders could not be read. Close this window and try again.')) . '"></div>
            <div class="dialog-footer">
                <button type="button" class="pg-button pg-button-quiet no-submit" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
                <button type="submit" class="pg-button pg-button-fill no-submit" id="one_invoice_confirm" disabled><i class="bi bi-receipt" aria-hidden="true"></i>' . h(lang('Write the invoice')) . '</button>
            </div>
        </form>
    </dialog>
    <script>
    // The window asks the server who may stand on the invoice; the confirm
    // posts the orders that were shown.
    (function () {
        var open = document.getElementById("one_invoice_open");
        var form = document.getElementById("one_invoice_form");
        var body = document.getElementById("one_invoice_body");
        var confirm = document.getElementById("one_invoice_confirm");
        var asked = 0;

        if (!open) { return; }

        open.addEventListener("click", function () {
            var turn = ++asked;
            var data = new FormData(document.form);
            data.set("erp_action", "one_invoice_review");
            confirm.disabled = true;
            body.textContent = body.getAttribute("data-loading");
            body.setAttribute("aria-busy", "true");

            fetch("erp_orders_to_invoice.php", { method: "POST", body: data, credentials: "same-origin", headers: { "X-Requested-With": "XMLHttpRequest" } })
                .then(function (response) {
                    if (!response.ok) { throw new Error(String(response.status)); }
                    return response.text();
                })
                .then(function (html) {
                    var answer = new DOMParser().parseFromString(html, "text/html").querySelector("[data-one-invoice]");

                    if (turn !== asked) { return; }
                    if (!answer) { throw new Error("answer"); }

                    body.removeAttribute("aria-busy");
                    body.textContent = "";
                    body.appendChild(document.importNode(answer, true));
                    confirm.disabled = (answer.getAttribute("data-one-invoice") === "0");
                })
                .catch(function () {
                    if (turn !== asked) { return; }
                    body.removeAttribute("aria-busy");
                    body.textContent = body.getAttribute("data-failed");
                });
        });

        form.addEventListener("submit", function () { confirm.disabled = true; });
    }());
    </script>';
}

/**
 * What the list says after the confirm: the invoice with its link, or why
 * none was written, and each order that fell out since the window showed it.
 * Pure but for lang().
 *
 * @param array $result erp_invoice_from_orders()
 * @return array list of array('type' => notice|warning|error, 'html' => string)
 */
function pg_erp_one_invoice_result(array $result)
{
    $said = array();

    if ($result['success']) {
        $number = '<a class="alert-link" href="edit_erp_invoice.php?id=' . (int) $result['invoice_id'] . '">' . h($result['full_number']) . '</a>';
        $said[] = array('type' => 'notice', 'html' => lang(array(
            'string' => 'Invoice {var:1} was written for {var:2} orders.',
            'vars' => array($number, h(pg_format_number(count($result['order_ids']), 0))),
        )));
    } else {
        $said[] = array('type' => 'error', 'html' => h($result['error']) . ' ' . h(lang('No invoice was written.')));
    }

    foreach (pg_erp_one_invoice_refused_texts($result['refused']) as $text) {
        $said[] = array('type' => $result['success'] ? 'warning' : 'error', 'html' => h($text));
    }

    return $said;
}
