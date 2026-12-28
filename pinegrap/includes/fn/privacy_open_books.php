<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the books still hold open with a person about to be erased, for
 * whoever runs the erasure to settle first. An order takes its buyer from
 * the contact on it, and the erasure takes the contact off: an order not
 * invoiced by then leaves the list "Orders without an Invoice" and no
 * invoice can be issued for it any more.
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
 * @param array $scope order_ids, see pg_privacy_erase_scope()
 * @return array the scope with to_invoice (order id => its number as a
 *               person reads it); empty while the ERP module is off
 */
function pg_privacy_open_books_scope(array $scope)
{
    $scope['to_invoice'] = array();

    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return $scope;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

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
 * @param array $scope to_invoice
 * @return string '' for none
 */
function pg_privacy_open_books_html(array $scope)
{
    $orders = (array) ($scope['to_invoice'] ?? array());

    if (!$orders) {
        return '';
    }

    $links = array();

    foreach (array_slice($orders, 0, 100, true) as $id => $number) {
        $links[] = '<a href="view_order.php?id=' . (int) $id . '">' . h($number) . '</a>';
    }

    if (count($orders) > 100) {
        $links[] = h(lang(array('string' => 'and {var:1} more', 'vars' => array(pg_format_number(count($orders) - 100, 0)))));
    }

    return '
                <div class="card-body">
                    <div>' . h(lang('Not invoiced yet: after the erasure no invoice can be issued for these orders, and they leave the list of orders without an invoice. Invoice them first.')) . '</div>
                    <div class="pg-text-meta d-flex flex-wrap gap-3">' . implode(' ', $links) . '</div>
                </div>';
}
