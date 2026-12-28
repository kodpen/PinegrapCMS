<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose account a cart becomes when it is opened through its saved-cart link
 * (?r=): the order belongs to whoever completes it. A signed-in opener takes
 * it over, a guest opener leaves it with no account (a later sign-in binds
 * it as connect_user_to_order() does). The account that built the cart then
 * no longer lists the order or sees the buyer's billing details.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_saved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');

// Makes an order the visit's cart, by the rules of its link: the order goes
// to whoever completes it, and the billing details and gift cards of the
// person who filled it come off. The classic pages' ?r= (retrieve_order())
// and a cart that comes back by itself (pg_cart_saved_open()) both open it
// here. Answers false for an order that is under a payment or was completed by
// it: nothing on it changes and it does not become the visit's cart. The visit
// that started the payment gets the order back as it is.
function pg_cart_link_open($order_id)
{
    $order_id = (int) $order_id;
    $door = pg_order_under_payment_door($order_id);

    if (($door === 'open') || ($door === 'taken')) {
        return false;
    }

    $_SESSION['ecommerce']['order_id'] = $order_id;

    if ($door === 'own') {
        return true;
    }

    // The order belongs to whoever completes it: the signed-in opener, or no account for a guest.
    $own_cart = pg_cart_link_take_over($order_id);

    // Clear billing information for order, in case the billing information contains information
    // for a different person (e.g. the person that setup the order), and take off the gift cards
    // that person applied.
    pg_cart_link_reset_billing($order_id, $own_cart);

    // The visit that opened the cart: the order's address, campaign code and
    // UTM, and the visit's "order retrieved".
    pg_cart_link_record_visit($order_id);
    pg_payment_order_unlock($order_id);

    return true;
}

// The owner to write on an order opened through its link: an array with
// user_id and contact_id, or null when the row already holds them. $order
// holds the row's user_id and contact_id. A ghosting staff member acts as the
// customer, so the order is not moved, as in initialize_order().
function pg_cart_link_owner($order, $logged_in, $ghosting, $user_id, $contact_id)
{
    if ($ghosting) {
        return null;
    }

    $owner = $logged_in
        ? array('user_id' => (int) $user_id, 'contact_id' => (int) $contact_id)
        : array('user_id' => 0, 'contact_id' => 0);

    if ((int) ($order['user_id'] ?? 0) === $owner['user_id']
        && (int) ($order['contact_id'] ?? 0) === $owner['contact_id']) {
        return null;
    }

    return $owner;
}

// Moves an incomplete order opened through its link to the current visitor.
// Answers whether the order was already the signed-in visitor's own: false for
// a guest, who cannot be told from the person who built the cart.
function pg_cart_link_take_over($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return false;
    }

    $order = db_item("SELECT user_id, contact_id FROM orders WHERE id = '" . $order_id . "' AND status = 'incomplete'");

    if (!$order) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');
    pg_guest_addresses_from_link($order_id);

    $logged_in = defined('USER_LOGGED_IN') && USER_LOGGED_IN;

    $own = $logged_in && defined('USER_ID') && ((int) USER_ID > 0) && ((int) $order['user_id'] === (int) USER_ID);

    $owner = pg_cart_link_owner(
        $order,
        $logged_in,
        !empty($_SESSION['software']['ghost']),
        $logged_in && defined('USER_ID') ? USER_ID : 0,
        $logged_in && defined('USER_CONTACT_ID') ? USER_CONTACT_ID : 0
    );

    if ($owner === null) {
        return $own;
    }

    db_q("UPDATE orders SET user_id = ?, contact_id = ? WHERE id = ?", array($owner['user_id'], $owner['contact_id'], $order_id));

    return $own;
}

// The order columns an opened link resets, column => value: the billing
// details whoever filled the cart before (the person who built it) left on
// the row, which every checkout screen would otherwise prefill for the
// opener and send with their order. Their tax-exempt flag and VIES-confirmed
// VAT id go too: update_order_item_taxes() reads both from the row, so the
// opener's cart would be priced on the builder's exemption. So do the tax
// number and office typed with those details. $vat_ready says whether orders
// carries the VAT columns (null: pg_vat_order_ready()), $tax_ready the tax
// number's (null: pg_order_tax_ready()).
function pg_cart_link_reset_columns($vat_ready = null, $tax_ready = null)
{
    $columns = array(
        'billing_salutation'       => '',
        'billing_first_name'       => '',
        'billing_last_name'        => '',
        'billing_company'          => '',
        'billing_address_1'        => '',
        'billing_address_2'        => '',
        'billing_city'             => '',
        'billing_state'            => '',
        'billing_zip_code'         => '',
        'billing_country'          => '',
        'billing_address_verified' => '0',
        'billing_phone_number'     => '',
        'billing_fax_number'       => '',
        'billing_email_address'    => '',
        'billing_complete'         => '0',
        'opt_in'                   => '1',
        'referral_source_code'     => '',
        'custom_field_1'           => '',
        'custom_field_2'           => '',
        'po_number'                => '',
        'tax_exempt'               => '0',
    );

    if ($vat_ready === null) {
        $vat_ready = function_exists('pg_vat_order_ready') && pg_vat_order_ready();
    }

    if ($vat_ready) {
        $columns['vat_id'] = '';
        $columns['vat_checked_at'] = '0';
        $columns['vat_request_id'] = '';
    }

    if ($tax_ready === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
        $tax_ready = pg_order_tax_ready();
    }

    if ($tax_ready) {
        $columns['tax_number'] = '';
        $columns['tax_office'] = '';
    }

    return $columns;
}

// Clears the billing details of an incomplete order opened through its link
// (pg_cart_link_reset_columns()) and the answers to the custom billing form
// (form_data rows with no recipient and no line), which the billing page
// would otherwise prefill for the opener. The applied gift cards and store
// credit are the builder's money and come off as well, unless $own_cart says
// that the opener is the account the cart already belonged to
// (pg_cart_link_take_over()). A completed order keeps the rows that paid it.
function pg_cart_link_reset_billing($order_id, $own_cart = false)
{
    return pg_db_not_keeping(function () use ($order_id, $own_cart) {
        $order_id = (int) $order_id;

        if ($order_id <= 0) {
            return;
        }

        $columns = pg_cart_link_reset_columns();
        $sets = array();

        foreach (array_keys($columns) as $column) {
            $sets[] = $column . ' = ?';
        }

        $params = array_values($columns);
        $params[] = $order_id;

        db_q("UPDATE orders SET " . implode(', ', $sets) . " WHERE id = ? AND status = 'incomplete'", $params);

        db_q(
            "DELETE FROM form_data
            WHERE
                order_id = ?
                AND ship_to_id = 0
                AND order_item_id = 0
                AND EXISTS (SELECT 1 FROM orders WHERE id = ? AND status = 'incomplete')",
            array($order_id, $order_id));

        if (!$own_cart) {
            db_q(
                "DELETE FROM applied_gift_cards
                WHERE
                    order_id = ?
                    AND EXISTS (SELECT 1 FROM orders WHERE id = ? AND status = 'incomplete')",
                array($order_id, $order_id));
        }
    });
}

// The order columns the visit that opened the link writes, pure: its campaign
// code when it has one (an empty one keeps the earlier code), and the five UTM
// fields together when it carries a source.
function pg_cart_link_visit_columns($tracking_code, array $utm)
{
    $columns = array();

    if ((string) $tracking_code !== '') {
        $columns['tracking_code'] = (string) $tracking_code;
    }

    if (!empty($utm['utm_source'])) {
        foreach (array('utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content') as $name) {
            $columns[$name] = (string) ($utm[$name] ?? '');
        }
    }

    return $columns;
}

// Records the visit that opened an order through its link, on every page that
// restores one: the order takes the visit's address, campaign code and UTM
// (pg_cart_link_visit_columns()), and the visit, when it has neither created
// nor retrieved an order yet, is marked as having retrieved this one.
function pg_cart_link_record_visit($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return;
    }

    $columns = pg_cart_link_visit_columns(get_tracking_code(), array(
        'utm_source'   => $_SESSION['software']['utm_source'] ?? '',
        'utm_medium'   => $_SESSION['software']['utm_medium'] ?? '',
        'utm_campaign' => $_SESSION['software']['utm_campaign'] ?? '',
        'utm_term'     => $_SESSION['software']['utm_term'] ?? '',
        'utm_content'  => $_SESSION['software']['utm_content'] ?? '',
    ));

    $sets = array();

    foreach (array_keys($columns) as $column) {
        $sets[] = $column . ' = ?';
    }

    $sets[] = 'ip_address = IFNULL(INET_ATON(?), 0)';

    $params = array_values($columns);
    $params[] = (string) pg_auth_request_address();
    $params[] = $order_id;

    db_q("UPDATE orders SET " . implode(', ', $sets) . " WHERE id = ?", $params);

    // A bot, or a request without a page view first, has no visitor record.
    if (VISITOR_TRACKING && !empty($_SESSION['software']['visitor_id'])) {
        db_q(
            "UPDATE visitors SET
                order_id = ?,
                order_retrieved = '1',
                stop_timestamp = UNIX_TIMESTAMP()
            WHERE
                (id = ?)
                AND (order_created = '0')
                AND (order_retrieved = '0')",
            array($order_id, (int) $_SESSION['software']['visitor_id']));
    }
}

/**
 * The reference code of a saved-cart link, '' when the address carries none
 * that has the shape of one (_eo_restore_cart_from_reference_code()). Pure.
 *
 * @param array $get
 * @return string
 */
function pg_cart_link_note_code(array $get)
{
    $code = (isset($get['r']) && is_string($get['r'])) ? trim($get['r']) : '';

    return preg_match('/^[A-Za-z0-9]{1,50}$/D', $code) ? $code : '';
}

/**
 * Why a saved-cart link opened no cart, '' when it opens one. A message
 * about a left cart is often read after the cart was bought or removed; the
 * page then shows the visitor's own cart, mostly an empty one. Pure.
 *
 * @param array|null $order status and order_number, null when it is gone
 * @return string
 */
function pg_cart_link_note($order)
{
    if (!is_array($order)) {
        return lang('The cart this link opened is no longer kept.');
    }

    return (((string) ($order['status'] ?? '') === 'incomplete') && empty($order['order_number']))
        ? ''
        : lang('The cart this link opened has already been ordered.');
}

/**
 * Puts that sentence into the messages of a designed cart or express order
 * page, as the classic pages show retrieve_order()'s refusal. The page has
 * opened its link by now: a visit still without a cart gets the saved one
 * (pg_cart_saved_on_page()).
 *
 * @param liveform|null $form
 * @return void
 */
function pg_cart_link_note_add($form)
{
    pg_cart_saved_on_page($form);

    pg_order_under_payment_tell($form);
    $code = pg_cart_link_note_code($_GET);

    if (!$form || ($code === '') || pg_order_under_payment_told()) {
        return;
    }

    $note = pg_cart_link_note(db_item("SELECT status, order_number FROM orders WHERE reference_code = '" . e($code) . "' LIMIT 1") ?: null);

    if ($note !== '') {
        $form->add_notice(h($note));
    }
}
