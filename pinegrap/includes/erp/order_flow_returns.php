<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the return invoices on the order screen's documents card.
 *
 * Drawn inside the card's invoice step, under the invoice they take back, so
 * that they are read by whoever reads the card: erp_order_flow_card() is
 * asked for only behind the ERP's own access.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * The return invoices written against an order's invoice, in the order they
 * were made. A cancelled one keeps its number in the register and is listed
 * with that state; erp_invoice_returns(), which counts what was taken back,
 * leaves it out. Of an invoice several orders share only those that gave back
 * a line of the order asked about: the others are their own orders'.
 *
 * @param array|null $invoice   erp_invoices row: id, order_id, status
 * @param int        $order_id  The order whose card is drawn
 * @return array  With own, the order's part in minor units, on a shared invoice
 */
function erp_order_flow_returns($invoice, $order_id = 0)
{
    if (!is_array($invoice) || ((int) ($invoice['id'] ?? 0) <= 0) || ((string) ($invoice['status'] ?? '') === 'draft')) {
        return array();
    }

    $shared = ((int) $order_id > 0) && erp_invoice_shares_order($invoice, $order_id);
    $lines = "FROM erp_invoice_items l WHERE l.invoice_id = erp_invoices.id AND l.order_id = '" . (int) $order_id . "'";

    return (array) db_items("SELECT id, full_number, issue_date, currency, grand_total, status"
            . ($shared ? ", (SELECT COALESCE(SUM(" . erp_invoice_line_payable_sql('l') . "), 0) " . $lines . ") AS own" : '') . "
        FROM erp_invoices
        WHERE parent_invoice_id = '" . (int) $invoice['id'] . "'
          AND doc_type = 'return'" . ($shared ? "
          AND EXISTS (SELECT 1 " . $lines . ")" : '') . "
        ORDER BY issue_date ASC, id ASC");
}

/**
 * One row for each return invoice: its number, day, amount and state, and the
 * way to it. One that gave back lines of other orders too names this order's
 * part.
 *
 * @param array $returns  From erp_order_flow_returns()
 * @return string  HTML, empty when there is none
 */
function erp_order_flow_returns_rows(array $returns)
{
    $output = '';

    foreach ($returns as $return) {
        $status = (string) $return['status'];
        $url = (($status === 'draft') ? 'edit_erp_invoice_draft.php?id=' : 'edit_erp_invoice.php?id=') . (int) $return['id'];
        $currency = strtoupper(trim((string) $return['currency']));
        $part = (isset($return['own']) && ((int) $return['own'] !== (int) $return['grand_total']))
            ? ' · ' . lang(array('string' => 'this order\'s part {var:1}', 'vars' => array(erp_money_out_currency((int) $return['own'], $currency)))) : '';
        $number = (($status === 'draft') || (trim((string) $return['full_number']) === '')) ? '' : (string) $return['full_number'];

        $output .= '
                            <li class="d-flex flex-wrap align-items-center gap-3 py-3 border-top">
                                <div class="flex-grow-1 min-w-0" style="flex-basis: 10rem">
                                    <div class="text-break">' . h(trim(lang('Return invoice') . ' ' . $number)) . '</div>
                                    <div class="small fg-secondary">' . h(prepare_form_data_for_output((string) $return['issue_date'], 'date', false)) . ' · '
                                        . h(erp_money_out_currency((int) $return['grand_total'], $currency) . $part) . '</div>
                                </div>
                                ' . pg_pill(erp_invoice_status_label($status), ($status === 'cancelled') ? 'secondary' : 'success') . '
                                <a href="' . h($url) . '" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('View')) . '</a>
                            </li>';
    }

    return ($output !== '') ? '<ul class="list-unstyled mb-0 mt-3">' . $output . '
                        </ul>' : '';
}

/**
 * Whether the card names the return form for an order: on its step's button,
 * or beside the cancellation of a paper invoice the customer may hold. Pure.
 *
 * @param array|null $state  From erp_order_flow_state()
 * @return bool
 */
function erp_order_flow_return_offered($state)
{
    $step = (array) ($state['steps']['reverse'] ?? array());
    $urls = array_merge(array($step['goto']['url'] ?? ''), array_column((array) ($step['links'] ?? array()), 'url'));

    foreach ($urls as $url) {
        if (strpos((string) $url, 'add_erp_return.php') === 0) {
            return true;
        }
    }

    return false;
}

/**
 * Why everything still left on an order's invoice is not returned in one go,
 * or ''. A refund of part of the money does not say which lines came back,
 * so that return is written on its form. On an invoice it shares, the order is
 * measured by its own part. Reads the database for a shared invoice alone.
 *
 * @param array|null $state  From erp_order_flow_state()
 * @return string
 */
function erp_order_flow_return_refusal($state)
{
    if (!erp_order_flow_return_offered($state)) {
        return lang('This step is not available for the order any more; the screen has been refreshed.');
    }

    $invoice = (array) $state['invoice'];
    $refunded = erp_order_flow_refunded((array) $state['order']);
    $order_id = (int) ($state['order']['id'] ?? 0);
    // On an invoice of several orders the order is measured by its own lines.
    $sold = erp_invoice_shares_order($invoice, $order_id) ? erp_invoice_order_sold((int) $invoice['id'], $order_id) : (int) $invoice['grand_total'];

    if (((string) $state['order']['status'] !== 'cancelled') && ($refunded < $sold)) {
        $currency = strtoupper(trim((string) $invoice['currency']));

        return lang(array('string' => '{var:1} of the {var:2} on the invoice was refunded, which does not say what came back: choose the lines on the return form.', 'vars' => array(erp_money_out_currency($refunded, $currency), erp_money_out_currency($sold, $currency))));
    }

    return '';
}

/**
 * Writes the return invoice of everything still left on an order's invoice,
 * dated today: the quantities the return form opens with. A line below zero
 * comes back with the goods in proportion, as there. Of an invoice the order
 * shares, only its own lines: the other orders' goods stay sold.
 *
 * @param array $state  From erp_order_flow_state()
 * @param int   $user_id
 * @return array  As erp_order_flow_run()
 */
function erp_order_flow_return_rest($state, $user_id)
{
    $refusal = erp_order_flow_return_refusal($state);
    $result = array('success' => false, 'error' => $refusal);

    if ($refusal === '') {
        $quantities = array();
        $order_id = (int) ($state['order']['id'] ?? 0);
        $shared = erp_invoice_shares_order((array) $state['invoice'], $order_id);

        foreach (erp_returnable_lines((int) $state['invoice']['id']) as $line) {
            if ($shared && ((int) $line['order_id'] !== $order_id)) {
                continue;
            }

            $quantities[(int) $line['id']] = ((int) $line['line_total'] < 0) ? 0 : (float) $line['remaining_qty'];
        }

        $result = erp_invoice_return(array(
            'invoice_id' => (int) $state['invoice']['id'],
            'quantities' => $quantities,
            'issue_date' => date('Y-m-d'),
            'created_by' => (int) $user_id,
        ));
    }

    if (!$result['success']) {
        return array('success' => false, 'messages' => array(), 'error' => (string) $result['error']);
    }

    $return_id = (int) $result['invoice_id'];
    log_activity(pg_log_lang(array('string' => 'erp return ({var:1}) was created', 'vars' => $result['full_number'])));

    return array(
        'success' => true,
        'error' => '',
        'messages' => array_merge(array(lang(array('string' => 'Return {var:1} created.', 'vars' => $result['full_number']))), erp_stock_shortage_warnings($return_id), erp_stock_fraction_warnings($return_id)),
        'made' => array('type' => 'invoice', 'id' => $return_id),
    );
}
