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
 * leaves it out.
 *
 * @param array|null $invoice  erp_invoices row: id, status
 * @return array
 */
function erp_order_flow_returns($invoice)
{
    if (!is_array($invoice) || ((int) ($invoice['id'] ?? 0) <= 0) || ((string) ($invoice['status'] ?? '') === 'draft')) {
        return array();
    }

    return (array) db_items("SELECT id, full_number, issue_date, currency, grand_total, status
        FROM erp_invoices
        WHERE parent_invoice_id = '" . (int) $invoice['id'] . "'
          AND doc_type = 'return'
        ORDER BY issue_date ASC, id ASC");
}

/**
 * One row for each return invoice: its number, day, amount and state, and the
 * way to it.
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
        $number = (($status === 'draft') || (trim((string) $return['full_number']) === '')) ? '' : (string) $return['full_number'];

        $output .= '
                            <li class="d-flex flex-wrap align-items-center gap-3 py-3 border-top">
                                <div class="flex-grow-1 min-w-0" style="flex-basis: 10rem">
                                    <div class="text-break">' . h(trim(lang('Return invoice') . ' ' . $number)) . '</div>
                                    <div class="small fg-secondary">' . h(prepare_form_data_for_output((string) $return['issue_date'], 'date', false)) . ' · '
                                        . h(erp_money_out_currency((int) $return['grand_total'], strtoupper(trim((string) $return['currency'])))) . '</div>
                                </div>
                                ' . pg_pill(erp_invoice_status_label($status), ($status === 'cancelled') ? 'secondary' : 'success') . '
                                <a href="' . h($url) . '" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('View')) . '</a>
                            </li>';
    }

    return ($output !== '') ? '<ul class="list-unstyled mb-0 mt-3">' . $output . '
                        </ul>' : '';
}
