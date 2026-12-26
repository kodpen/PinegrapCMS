<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The warning on an unpaid order put on the customer's ERP account when that
 * account is past its credit limit or late to pay. Such an order is prepared
 * before it is paid, so whoever prepares it is told; nothing is held back.
 * The figures are the ERP's own (erp_credit_warning(),
 * erp_overdue_accounts()) and are named only to who may read account
 * balances; everybody else reads that the account needs attention.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php');

/**
 * What the reader is told of an account beyond that it needs attention, as
 * plain text. Pure.
 *
 * @param string $over    erp_credit_warning(), '' within the limit
 * @param int    $late    how many documents are overdue
 * @param string $amount  what is open of them, written with its currency
 * @param bool   $figures the reader may see account balances
 * @return string '' when they may not
 */
function pg_account_attention_text($over, $late, $amount, $figures)
{
    if (!$figures) {
        return '';
    }

    $parts = ((string) $over !== '') ? array((string) $over) : array();

    if ((int) $late > 0) {
        $parts[] = lang(array(
            'string' => ((int) $late === 1) ? '{var:1} overdue invoice, {var:2} open.' : '{var:1} overdue invoices, {var:2} open in all.',
            'vars' => array(pg_format_number((int) $late, 0), (string) $amount),
        ));
    }

    return implode(' ', $parts);
}

/**
 * The orders, among these, that are unpaid on an ERP account past its credit
 * limit or overdue. One whose gift cards left a part unpaid waits for that
 * part, so it is not told of. The orders, their accounts and the accounts' documents
 * are each read together, however many orders are asked.
 *
 * @param int[] $order_ids
 * @param mixed $user the signed-in user
 * @return array order id => account_id (0 for who may not open it), text
 *               (pg_account_attention_text()); empty without the ERP
 */
function pg_orders_account_attention(array $order_ids, $user)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));

    if (!$ids || !defined('ERP_ENABLED') || !ERP_ENABLED
        || !pg_schema_has('orders', 'erp_on_account') || !pg_schema_has('orders', 'erp_account_id') || !pg_schema_has('orders', 'paid_at')) {
        return array();
    }

    $orders = (array) db_items("SELECT id, erp_account_id FROM orders
        WHERE id IN (" . implode(',', $ids) . ") AND erp_account_id > 0 AND status IN ('complete', 'exported')
            AND " . pg_order_on_account_sql(true) . " AND " . pg_order_payment_waits_sql(false, false)
            . pg_order_gift_card_short_none_sql('orders', pg_order_gift_card_short_ready()));

    if (!$orders) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $account_ids = array_values(array_unique(array_map('intval', array_column($orders, 'erp_account_id'))));
    $accounts = (array) db_items("SELECT erp_accounts.*" . erp_credit_held_select() . " FROM erp_accounts WHERE id IN (" . implode(',', $account_ids) . ")");
    $late = erp_overdue_accounts($account_ids);
    $figures = pg_erp_account_list_allowed($user);
    $told = array();

    foreach ($accounts as $account) {
        $account_id = (int) $account['id'];
        // As the Accounts list: a limit is weighed on an active account.
        $over = ((string) $account['status'] === 'active') ? erp_credit_warning($account) : '';
        $documents = $late[$account_id] ?? array();

        if (($over !== '') || $documents) {
            $told[$account_id] = array(
                'account_id' => $figures ? $account_id : 0,
                'text' => pg_account_attention_text($over, count($documents), erp_money_out(erp_overdue_notify_total($documents)), $figures),
            );
        }
    }

    $out = array();

    foreach ($orders as $order) {
        if (isset($told[(int) $order['erp_account_id']])) {
            $out[(int) $order['id']] = $told[(int) $order['erp_account_id']];
        }
    }

    return $out;
}

/**
 * The warning over View Order's head.
 *
 * @param array|null $attention one order's of pg_orders_account_attention()
 * @return string HTML, '' for none
 */
function pg_account_attention_banner_html($attention)
{
    if (!is_array($attention)) {
        return '';
    }

    $link = ((int) $attention['account_id'] > 0)
        ? ' <a class="alert-link" href="edit_erp_account.php?id=' . (int) $attention['account_id'] . '">' . h(lang('Open the account')) . '</a>'
        : '';

    return '<div class="alert theme-warning d-flex align-items-center gap-3 pg-print-none" role="alert">
        <i class="bi bi-journal-text" aria-hidden="true"></i>
        <div class="flex-grow-1">
            <strong>' . h(lang('Account needs attention')) . '</strong>
            <div class="small">' . (($attention['text'] !== '') ? h($attention['text']) . ' ' : '')
                . h(lang('This order was put on the customer\'s account; it is not held back for this.')) . $link . '</div>
        </div>
    </div>';
}

/**
 * The warning beside an order of a pick wave.
 *
 * @param array $attention one order's of pg_orders_account_attention()
 * @return string HTML
 */
function pg_account_attention_wave_html(array $attention)
{
    return '<div class="mt-1"><span class="pg-pill pg-tone-amber h-auto max-w-100 py-1 lh-sm text-start text-wrap text-break">' . h(lang('Account needs attention')) . '</span>'
        . (($attention['text'] !== '') ? '<div class="small fg-secondary text-wrap text-break">' . h($attention['text']) . '</div>' : '') . '</div>';
}
