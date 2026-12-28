<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the books still hold open with a person about to be erased, for
 * whoever runs the erasure to settle first. An order takes its buyer from
 * the contact on it, and the erasure takes the contact off, so nobody could
 * invoice it any more: while such an order waits for its invoice the erasure
 * does not begin (pg_contact_orders_to_invoice()). A deposit still held stays
 * on the account, which then says "Deleted customer": it can be given back,
 * but nothing says to whom. Nor can a balance be reminded of, collected or
 * paid back once the account has no name and no address. Both are named, and
 * hold nothing.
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

/**
 * Reads it. Before the erasure writes.
 *
 * @param array $scope order_ids and account_ids, see pg_privacy_erase_scope()
 * @return array the scope with to_invoice (order id => its number as a
 *               person reads it), held_deposits (text: how much is
 *               held; receipts: the ids of the receipts it came with), one
 *               for each account and currency, and open_balances
 *               (pg_privacy_open_balance() with the account's id); all
 *               empty while the ERP module is off
 */
function pg_privacy_open_books_scope(array $scope)
{
    $scope['to_invoice'] = array();
    $scope['held_deposits'] = array();
    $scope['open_balances'] = array();

    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return $scope;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $rows = erp_held_deposit_rows($scope['account_ids']);

    foreach (erp_held_deposit_sums($rows) as $account_id => $currencies) {
        foreach ($currencies as $code => $sum) {
            $scope['held_deposits'][] = array(
                'text'     => implode('', erp_held_deposit_staff_texts(array($code => $sum['amount']))),
                'receipts' => array_column(array_filter($rows, function ($row) use ($account_id, $code) {
                    return ($row['account_id'] === $account_id) && ($row['currency'] === (string) $code);
                }), 'cash_id'),
            );
        }
    }

    if ($scope['account_ids'] && pg_schema_has('erp_accounts', 'balance_fc')) {
        $base = erp_base_currency();

        foreach ((array) db_items("SELECT id, currency, balance, balance_fc FROM erp_accounts WHERE " . _pg_privacy_export_in('id', $scope['account_ids']) . " ORDER BY id") as $row) {
            $id = (int) $row['id'];
            $own = !in_array((string) $row['currency'], array('', $base), true) && ((int) $row['balance_fc'] !== 0);
            $code = $own ? (string) $row['currency'] : $base;
            // A deposit held is money of the person's too, and has its own line above.
            $open = (int) $row[$own ? 'balance_fc' : 'balance'] - erp_held_deposit_position($id, $own ? $code : '');

            if ($open !== 0) {
                $scope['open_balances'][] = array('account' => $id, 'text' => pg_privacy_open_balance($open, erp_money_out_currency($open, $code, false)));
            }
        }
    }

    if (!pg_schema_has('orders', 'erp_invoice_id') || !pg_schema_has('erp_accounts', 'contact_id')) {
        return $scope;
    }

    foreach (array_chunk($scope['order_ids'], 500) as $ids) {
        foreach ((array) db_items(pg_privacy_orders_to_invoice_sql(_pg_privacy_export_in('orders.id', $ids), erp_order_kept_out_facts())) as $row) {
            $scope['to_invoice'][(int) $row['id']] = ((string) $row['order_number'] !== '') ? (string) $row['order_number'] : '#' . (int) $row['id'];
        }
    }

    return $scope;
}

/**
 * What is open on an account, and what to do about it first. Pure.
 *
 * @param int    $open positive is owed by the person
 * @param string $sum  the same as text, without a sign
 * @return string
 */
function pg_privacy_open_balance($open, $sum)
{
    return lang(array(
        'string' => ($open > 0)
            ? 'The person still owes you {var:1}. After the erasure the account has no name and no address to remind or to collect from. Collect it or write it off first.'
            : 'You owe the person {var:1}. After the erasure the account no longer says whose money it is. Pay it back first.',
        'vars' => $sum,
    ));
}

/**
 * The orders that still wait for an invoice and have their buyer from the
 * contact alone. One with an account of its own on it (a counter sale)
 * keeps that, and can be invoiced afterwards too. Pure.
 *
 * @param string $orders the condition that names the person's orders
 * @param array  $facts  erp_order_kept_out_facts()
 * @return string
 */
function pg_privacy_orders_to_invoice_sql($orders, array $facts)
{
    return 'SELECT orders.id, orders.order_number
        FROM orders
        LEFT JOIN contacts ON contacts.id = orders.contact_id
        WHERE ' . $orders . '
          AND ' . erp_order_to_invoice_sql('waiting', 'orders', $facts) . '
          AND ' . erp_order_has_buyer_sql() . '
          AND COALESCE(orders.erp_account_id, 0) = 0
        ORDER BY orders.id';
}

/**
 * What the erasure says of it before it runs, each record linked. Pure.
 *
 * @param array $scope to_invoice, held_deposits, open_balances
 * @return string '' for none
 */
function pg_privacy_open_books_html(array $scope)
{
    $html = '';
    $orders = (array) ($scope['to_invoice'] ?? array());

    if ($orders) {
        $links = array();

        foreach (array_slice($orders, 0, 100, true) as $id => $number) {
            $links[] = '<a href="view_order.php?id=' . (int) $id . '">' . h($number) . '</a>';
        }

        $html .= _pg_privacy_open_books_line(lang('Not invoiced yet: after the erasure no invoice can be issued for these orders, and they leave the list of orders without an invoice. Invoice them first.'), $links, count($orders));
    }

    foreach ((array) ($scope['held_deposits'] ?? array()) as $held) {
        $links = array();

        foreach (array_slice($held['receipts'], 0, 100) as $id) {
            $links[] = '<a href="erp_receipt.php?id=' . (int) $id . '">' . h(lang(array('string' => 'Receipt #{var:1}', 'vars' => (int) $id))) . '</a>';
        }

        $html .= _pg_privacy_open_books_line($held['text'] . ' ' . lang('After the erasure the account no longer says whose deposit it is. Give it back first.'), $links, count($held['receipts']));
    }

    foreach ((array) ($scope['open_balances'] ?? array()) as $open) {
        $html .= _pg_privacy_open_books_line($open['text'], array('<a href="edit_erp_account.php?id=' . (int) $open['account'] . '">' . h(lang('Account')) . ' #' . (int) $open['account'] . '</a>'), 1);
    }

    return $html;
}

/**
 * One sentence with the records it is about. Pure.
 *
 * @param string $text
 * @param array  $links HTML of the first of them
 * @param int    $count of all of them
 * @return string
 */
function _pg_privacy_open_books_line($text, array $links, $count)
{
    if ($count > count($links)) {
        $links[] = h(lang(array('string' => 'and {var:1} more', 'vars' => array(pg_format_number($count - count($links), 0)))));
    }

    return '
                <div class="card-body">
                    <div>' . h($text) . '</div>
                    <div class="pg-text-meta d-flex flex-wrap gap-3">' . implode(' ', $links) . '</div>
                </div>';
}
