<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The addresses that open a paper of an erased person without a sign-in:
 * the public address of an invoice, the guest links of a quote, the link of
 * a cart quote, the link of an approval they were asked for, and the signed
 * links to an order's tickets and to the proofs of its lines. An erasure
 * takes all of them out of use; the papers stay for the staff, who may make
 * a new address later.
 *
 * The first four keep a hash of their token, which is cleared or replaced.
 * The last two are worked out from the order each time: the order of an
 * erased person (pg_privacy_order_erased()) signs differently, so nothing
 * is written for them.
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
 * The addresses in use, by what they open. Read before the erasure writes.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @return array  invoices (invoice ids), quotes (erp_quote_links id =>
 *                quote id), cart_quotes, approvals (ids), tickets (order
 *                ids), proofs (order line ids)
 */
function pg_privacy_public_addresses(array $scope)
{
    $open = array('invoices' => array(), 'quotes' => array(), 'cart_quotes' => array(), 'approvals' => array(), 'tickets' => array(), 'proofs' => array());
    $account = _pg_privacy_export_in('account_id', $scope['account_ids']);
    $contact = _pg_privacy_export_in('contact_id', $scope['contact_ids']);
    $order = _pg_privacy_export_in('order_id', $scope['order_ids']);

    if (($account !== '') && pg_schema_has('erp_invoices', 'public_token_hash')) {
        $open['invoices'] = _pg_privacy_export_ids(db_values("SELECT id FROM erp_invoices WHERE public_token_hash <> '' AND " . $account));
    }

    if (($account !== '') && pg_schema_has('erp_quote_links', 'revoked_at')) {
        foreach (db_items("SELECT id, quote_id FROM erp_quote_links WHERE revoked_at = 0 AND quote_id IN (SELECT id FROM erp_quotes WHERE " . $account . ")") as $row) {
            $open['quotes'][(int) $row['id']] = (int) $row['quote_id'];
        }
    }

    if (($contact !== '') && pg_schema_has('cart_quotes', 'token_hash')) {
        $open['cart_quotes'] = _pg_privacy_export_ids(db_values("SELECT id FROM cart_quotes WHERE " . $contact));
    }

    if (pg_schema_has('ws_approval_guests', 'token_hash')) {
        $where = pg_privacy_erase_where(array('email' => 'emails'), $scope, 'ws_approval_guests');
        $open['approvals'] = ($where !== '') ? _pg_privacy_export_ids(db_values("SELECT id FROM ws_approval_guests WHERE expires_at > '" . time() . "' AND (" . $where . ")")) : array();
    }

    if (($order !== '') && pg_schema_has('event_tickets', 'order_id')) {
        $open['tickets'] = _pg_privacy_export_ids(db_values("SELECT DISTINCT order_id FROM event_tickets WHERE " . $order));
    }

    if (($order !== '') && pg_schema_has('order_item_proofs', 'order_id')) {
        $open['proofs'] = _pg_privacy_export_ids(db_values("SELECT DISTINCT order_item_id FROM order_item_proofs WHERE " . $order));
    }

    return $open;
}

/**
 * Takes the addresses out of use, for the entry public_addresses of
 * pg_privacy_erase_tables(). An invoice's goes as the button "Take the
 * address back" takes it.
 *
 * @param array $open   pg_privacy_public_addresses()
 * @param bool  $apply  false counts them
 * @return int how many
 */
function pg_privacy_public_addresses_close(array $open, $apply)
{
    if ($apply && (!empty($open['invoices']) || !empty($open['quotes']))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

        foreach ($open['invoices'] as $id) {
            erp_invoice_public_link_revoke($id);
        }

        foreach ($open['quotes'] as $id => $quote_id) {
            erp_quote_link_drop($quote_id, $id);
        }
    }

    // These two always hold a hash, each its own: one that no address opens.
    foreach ($apply ? array('cart_quotes' => 'cart_quotes', 'approvals' => 'ws_approval_guests') : array() as $kind => $table) {
        foreach ($open[$kind] ?? array() as $id) {
            db("UPDATE " . $table . " SET token_hash = '" . hash('sha256', random_bytes(32)) . "', token_hint = '' WHERE id = '" . (int) $id . "'");
        }
    }

    return array_sum(array_map('count', $open));
}
