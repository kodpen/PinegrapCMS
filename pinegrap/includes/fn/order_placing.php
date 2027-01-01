<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Places an order nobody pays a service for now (offline payment, nothing
 * due) for a door that has no checkout page: the storefront API's confirm.
 * What submit_order() asks before a payment is asked by the caller
 * (order_checks.php); here the order takes its contact and its figures, and is
 * completed from them by the function that completes a paid order without its
 * visitor.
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
 * Gives the order its contact, from the billing address the order has, by the
 * steps of the express order: the buyer's own, which is only filled where it
 * names nobody, or a guest's new one. Of marketing the contact takes only an
 * answer.
 *
 * @param int       $order_id
 * @param int       $user_id     the signed-in buyer, 0 for a guest
 * @param int       $contact_id  the buyer's own contact, 0 for none
 * @param bool|null $opt_in      the answer to marketing e-mail, null when nobody was asked
 * @return int  the contact
 */
function pg_order_placing_contact($order_id, $user_id, $contact_id, $opt_in)
{
    require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_contact.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

    $order_id = (int) $order_id;
    $form = new liveform('order_placing');

    foreach ((array) db_item("SELECT " . implode(', ', pg_order_billing_columns()) . " FROM orders WHERE id = '" . $order_id . "'") as $column => $value) {
        $form->assign_field_value($column, (string) $value);
    }

    $tax = pg_order_tax_own($order_id);

    if ($tax['tax_number'] !== '') {
        $form->assign_field_value('tax_number', $tax['tax_number']);
        $form->assign_field_value('tax_office', $tax['tax_office']);
    }

    $form->assign_field_value('update_contact_displayed', 'false');
    $form->assign_field_value('opt_in_displayed', ($opt_in === null) ? 'false' : 'true');
    $form->assign_field_value('opt_in', $opt_in ? '1' : '');

    // The order says yes unless it is told otherwise. Where nobody was asked it
    // says what a checkout without the box does: yes for a buyer who is
    // subscribed already.
    if ($opt_in === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_opt_in.php');
        pg_order_opt_in_unasked_write($order_id, (int) $contact_id);
    } else {
        db_q('UPDATE orders SET opt_in = ? WHERE id = ?', array($opt_in ? '1' : '0', (string) $order_id)) or output_error('Query failed.');
    }

    // The website remembers the box of the visit there.
    $had = isset($_SESSION['software']) && is_array($_SESSION['software']) && array_key_exists('update_contact', $_SESSION['software']);
    $kept = $had ? $_SESSION['software']['update_contact'] : null;

    $buyer = ((int) $user_id > 0) ? (int) $user_id : '';
    $taken = pg_checkout_contact_take($order_id, $buyer, ((int) $contact_id > 0) ? (int) $contact_id : '', true);
    pg_checkout_contact_write($order_id, $taken['contact_id'], $buyer, $taken['made'], $opt_in ? '1' : '0', false, $form, !$taken['made']);

    if ($taken['made']) {
        pg_audit_site_record('create', 'contacts', (int) $taken['contact_id']);
    }

    pg_checkout_contact_announce($taken['contact_id'], $taken['made'], true);

    if ($had) {
        $_SESSION['software']['update_contact'] = $kept;
    } else {
        unset($_SESSION['software']['update_contact']);
    }

    $form->remove();

    return (int) $taken['contact_id'];
}

/**
 * What the order keeps of the documents its buyer accepted, as the checkout
 * page writes it before a payment.
 *
 * @param int      $order_id
 * @param string[] $accepted  preinfo, contract, kvkk
 * @param string   $address   the buyer's IP address, '' when it is not known
 * @return string JSON
 */
function pg_order_placing_acceptance($order_id, array $accepted, $address)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    return (string) pg_base_move_sealed_json(
        pg_order_legal_acceptance_json($accepted, $address, '', time(), pg_tr_active() ? pg_tr_language() : '', pg_legal_documents_enabled() || pg_legal_kvkk_enabled()),
        $_SESSION['ecommerce']['sealed_rate'] ?? null,
        (int) $order_id);
}

/**
 * Writes the figures on the order and completes it. The write and the
 * completion both ask that the order is still open, so of two requests one
 * places it.
 *
 * @param int    $order_id
 * @param array  $totals      subtotal, discount, tax, shipping, gift_card_discount, total: what the buyer was shown
 * @param string $method      'Offline Payment', '' when nothing is due
 * @param string $acceptance  pg_order_placing_acceptance()
 * @param string $address     the buyer's IP address, '' when it is not known
 * @return array  pg_order_complete_from_payment()
 */
function pg_order_placing_complete($order_id, array $totals, $method, $acceptance, $address)
{
    if (!pg_order_placing_figures($order_id, $totals, $method, '', $acceptance, $address, '')) {
        return array('status' => 'nothing');
    }

    return pg_order_complete_from_payment((int) $order_id, '', array(), '');
}

/**
 * Writes what an open order is completed from.
 *
 * @param int    $order_id
 * @param array  $totals         subtotal, discount, tax, shipping,
 *                               gift_card_discount, total, surcharge where a
 *                               card has one
 * @param string $method
 * @param string $driver         the payment service asked, '' for none
 * @param string $acceptance     pg_order_placing_acceptance()
 * @param string $address        the buyer's, '' when not known
 * @param string $transaction_id the payment the order holds, '' for none
 * @return bool false when there is no such order
 */
function pg_order_placing_figures($order_id, array $totals, $method, $driver, $acceptance, $address, $transaction_id)
{
    $order_id = (int) $order_id;

    // A receipt and an account by the page's settings belong to a page.
    $query = pg_order_payment_started_query($order_id, array('unpaid' => true, 'transaction_id' => (string) $transaction_id, 'total' => $totals['total']),
        array('payment_method' => (string) $method, 'payment_driver' => (string) $driver, 'checkout_page_id' => 0, 'legal_acceptance' => (string) $acceptance) + $totals + array('surcharge' => 0),
        array_values(array_filter(array('checkout_page_id', 'legal_acceptance', 'payment_driver'), function ($column) {
            return pg_schema_has('orders', $column);
        })));

    if ($query === null) {
        return false;
    }

    db_q($query['sql'], $query['params']) or output_error('Query failed.');

    if ($address !== '') {
        db_q("UPDATE orders SET ip_address = IFNULL(INET_ATON(?), 0) WHERE id = ? AND status = 'incomplete'", array($address, (string) $order_id)) or output_error('Query failed.');
    }

    // The order's pages ask later whether it was placed after the site began to spare donations.
    if (((int) $totals['discount'] > 0) && pg_order_donation_items($order_id)) {
        pg_order_discount_donation_since();
    }

    return true;
}
