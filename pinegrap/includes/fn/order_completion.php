<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Order completion: what makes a cart an order once its payment is settled.
 *
 * pg_order_complete() is fed by the order's id and the values the caller
 * settled for it, never by the visitor's session or the posted form, so the
 * same completion can run from the visitor's return to the checkout and from
 * a payment service's message after the visitor left. Its first write,
 * UPDATE … WHERE status = 'incomplete', is the once-only lock: of two
 * requests completing one order, exactly one changes the row and carries on;
 * the other gets null and writes nothing more.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * The orders columns a completion may write besides the status and the
 * order number, which are its own.
 *
 * @return string[]
 */
function pg_order_complete_columns()
{
    return array(
        'payment_method', 'erp_on_account', 'erp_account_id',
        'card_type', 'card_number', 'expiration_month', 'expiration_year', 'cardholder', 'card_verification_number',
        'subtotal', 'discount', 'tax', 'prices_include_tax', 'shipping', 'gift_card_discount', 'surcharge', 'total',
        'payment_installment', 'installment_charges', 'commission', 'order_date', 'user_id', 'special_offer_code',
        'last_modified_timestamp', 'transaction_id', 'paid_at', 'authorization_code', 'tracking_code',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'affiliate_code', 'ip_address',
        'checkout_page_id', 'charged_currency', 'charged_rate', 'payment_driver', 'key_code',
    );
}

/**
 * The query of an order's lines joined to their products and events, in id
 * order, without the lines saved for later: what the completion's stages
 * read of each line. One placeholder, the order id.
 *
 * @return string
 */
function pg_order_lines_sql()
{
    return
        "SELECT
            order_items.id as order_item_id,
            order_items.ship_to_id,
            order_items.product_id,
            order_items.product_name,
            order_items.quantity,
            order_items.price,
            order_items.tax_total," . (pg_schema_has('order_items', 'tax_rate') ? "
            order_items.tax_rate AS line_tax_rate," : "") . "
            order_items.recurring_payment_period,
            order_items.recurring_number_of_payments,
            order_items.recurring_start_date,
            order_items.recurrence_number,
            order_items.add_watcher,
            products.id," . (pg_schema_has('products', 'gives_tickets') ? "
            products.gives_tickets," : "") . (pg_schema_has('products', 'access_when_paid') ? "
            products.access_when_paid," : "") . "
            products.enabled,
            " . pg_order_line_title_sql() . " AS short_description,
            products.price AS product_price,
            products.recurring,
            products.sage_group_id,
            products.required_product,
            products.commissionable,
            products.commission_rate_limit,
            products.order_receipt_bcc_email_address,
            products.contact_group_id,
            products.membership_renewal,
            products.grant_private_access,
            products.private_folder,
            products.private_days,
            products.send_to_page,
            products.email_page,
            products.email_bcc,
            products.inventory,
            products.inventory_quantity,
            products.out_of_stock,
            products.reward_points,
            products.gift_card,
            products.gift_card_email_subject,
            products.gift_card_email_format,
            products.gift_card_email_body,
            products.gift_card_email_page_id,
            products.submit_form,
            products.submit_form_custom_form_page_id,
            products.submit_form_quantity_type,
            products.submit_form_create,
            products.submit_form_update,
            products.submit_form_update_where_field,
            products.submit_form_update_where_value,
            products.add_comment,
            products.add_comment_page_id,
            products.add_comment_message,
            products.add_comment_name,
            products.add_comment_only_for_submit_form_update,
            calendar_events.id as calendar_event_id,
            calendar_events.reservations,
            calendar_events.limit_reservations,
            calendar_events.number_of_initial_spots
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        LEFT JOIN calendar_events ON order_items.calendar_event_id = calendar_events.id
        WHERE order_items.order_id = ?" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC";
}

/**
 * The query of a checkout page's settings: its terms page name, offline
 * payment, auto-registration, hooks, receipt settings and next page. One
 * placeholder, the page id. Pure.
 *
 * @param string $type_value order_preview or express_order
 * @return string|null null for another type
 */
function pg_order_checkout_page_sql($type_value)
{
    if (!in_array($type_value, array('order_preview', 'express_order'), true)) {
        return null;
    }

    return
        "SELECT
            page.page_name,
            " . $type_value . "_pages.offline_payment_always_allowed,
            " . $type_value . "_pages.auto_registration,
            " . $type_value . "_pages.pre_save_hook_code,
            " . $type_value . "_pages.post_save_hook_code,
            " . $type_value . "_pages.order_receipt_email,
            " . $type_value . "_pages.order_receipt_email_subject,
            " . $type_value . "_pages.order_receipt_email_format,
            " . $type_value . "_pages.order_receipt_email_header,
            " . $type_value . "_pages.order_receipt_email_footer,
            " . $type_value . "_pages.order_receipt_email_page_id,
            " . $type_value . "_pages.next_page_id
        FROM " . $type_value . "_pages
        LEFT JOIN page ON " . $type_value . "_pages.terms_page_id = page.page_id
        WHERE " . $type_value . "_pages.page_id = ?";
}

/**
 * The settings table name part of a checkout page type. Pure.
 *
 * @param string $page_type page.page_type
 * @return string order_preview, express_order or '' for another type
 */
function pg_order_checkout_type_value($page_type)
{
    switch ((string) $page_type) {
        case 'order preview':
            return 'order_preview';

        case 'express order':
            return 'express_order';
    }

    return '';
}

/**
 * The receipt settings and auto-registration switch a completion from a
 * payment service's message uses: the checkout page's own, read with
 * pg_order_checkout_page_sql(); for no page (0, deleted, no settings) a
 * plain-text receipt with a fixed subject and the order number, no header
 * or footer, always sent, and no account. Pure.
 *
 * @param array|null $page_row the checkout page's settings row
 * @return array receipt (pg_order_complete_receipt()), auto_registration (bool)
 */
function pg_order_payment_page_settings($page_row)
{
    if (!is_array($page_row) || ($page_row === array())) {
        return array(
            'receipt' => array(
                'email' => 1,
                'subject' => lang('Order Receipt #'),
                'format' => 'plain_text',
                'header' => '',
                'footer' => '',
                'page_id' => 0,
            ),
            'auto_registration' => false,
        );
    }

    return array(
        'receipt' => array(
            'email' => $page_row['order_receipt_email'] ?? '',
            'subject' => $page_row['order_receipt_email_subject'] ?? '',
            'format' => $page_row['order_receipt_email_format'] ?? '',
            'header' => $page_row['order_receipt_email_header'] ?? '',
            'footer' => $page_row['order_receipt_email_footer'] ?? '',
            'page_id' => $page_row['order_receipt_email_page_id'] ?? '',
        ),
        'auto_registration' => !empty($page_row['auto_registration']),
    );
}

/**
 * Which settings table answers for a checkout page. The page's own type
 * names it on a classic page. A designed page has another type and a row in
 * the table of its checkout widget; the row of a widget it no longer carries
 * stays, so with two rows the widget it carries now decides. Pure.
 *
 * @param string   $page_type page.page_type
 * @param string[] $held      the tables that have a row of the page
 *                            (express_order, order_preview)
 * @param string[] $widgets   the kinds of the page's widgets, in page order
 * @return string order_preview, express_order or '' when no table has a row
 */
function pg_order_checkout_type_pick($page_type, array $held, array $widgets)
{
    foreach (array_merge(array(pg_order_checkout_type_value($page_type)), $widgets) as $type_value) {
        if (in_array($type_value, $held, true)) {
            return $type_value;
        }
    }

    return $held ? (string) reset($held) : '';
}

/**
 * The checkout page settings row of the page an order names, a classic page
 * or a designed one with the Express Order or Order Preview widget. Null for
 * none: 0, a page that is gone or a page without checkout settings.
 *
 * @param int $page_id orders.checkout_page_id
 * @return array|null
 */
function pg_order_checkout_page_row($page_id)
{
    $page_id = pg_order_checkout_page_id($page_id);

    if ($page_id <= 0) {
        return null;
    }

    $result = db_q(
        "SELECT
            page.page_type,
            express_order_pages.page_id AS express_order,
            order_preview_pages.page_id AS order_preview
        FROM page
        LEFT JOIN express_order_pages ON express_order_pages.page_id = page.page_id
        LEFT JOIN order_preview_pages ON order_preview_pages.page_id = page.page_id
        WHERE page.page_id = ?", array((string) $page_id)) or output_error('Query failed.');
    $page = mysqli_fetch_assoc($result);

    if (!is_array($page)) {
        return null;
    }

    $held = array_values(array_filter(array('express_order', 'order_preview'), function ($type_value) use ($page) {
        return $page[$type_value] !== null;
    }));
    $widgets = array();

    // The page's layout is read only when the rows leave a choice.
    if (count($held) > 1) {
        foreach (pg_sw_page_widgets($page_id) as $widget) {
            $widgets[] = (string) ($widget['cfg']['regionType'] ?? '');
        }
    }

    $sql = pg_order_checkout_page_sql(pg_order_checkout_type_pick($page['page_type'], $held, $widgets));

    if ($sql === null) {
        return null;
    }

    $result = db_q($sql, array((string) $page_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    return is_array($row) ? $row : null;
}

/**
 * The lines a completion charges today, split from those whose recurring
 * payments start later, by the test submit_order() puts its lines through
 * (pg_order_line_charged_today()). Pure.
 *
 * @param array  $lines         pg_order_lines_sql() rows
 * @param string $today         Y-m-d
 * @param bool   $clearcommerce the ClearCommerce gateway charges recurring lines itself
 * @return array nonrecurring (charged today), recurring (every recurring line),
 *               subtotal (minor units of the lines charged today)
 */
function pg_order_lines_charged(array $lines, $today, $clearcommerce)
{
    $split = array('nonrecurring' => array(), 'recurring' => array(), 'subtotal' => 0);

    foreach ($lines as $line) {
        if (pg_order_line_charged_today(!empty($line['recurring']), $line['recurring_start_date'] ?? '', 0, $today, $clearcommerce)) {
            $split['nonrecurring'][] = $line;
            $split['subtotal'] += (int) round((float) ($line['price'] ?? 0)) * (int) ($line['quantity'] ?? 0);
        }

        if (!empty($line['recurring'])) {
            $split['recurring'][] = $line;
        }
    }

    return $split;
}

/**
 * The moment an order's own payment counts for: when its total was made, if a
 * recurring line starts on a day between that and the completion, so the total
 * did not hold it; else the completion. The order's date is written with it,
 * and everything that asks later whether the order charged a line compares the
 * line's start with that date. Pure.
 *
 * @param int   $total_at when the total was made, 0 when nothing says so
 * @param array $lines    pg_order_lines_sql() rows
 * @param int   $now
 * @return int unix time
 */
function pg_order_charged_at($total_at, array $lines, $now)
{
    $total_at = (int) $total_at;
    $now = (int) $now;

    if (($total_at <= 0) || ($total_at >= $now)) {
        return $now;
    }

    foreach ($lines as $line) {
        $starts = (string) ($line['recurring_start_date'] ?? '');

        if (!empty($line['recurring']) && ($starts > date('Y-m-d', $total_at)) && ($starts <= date('Y-m-d', $now))) {
            return $total_at;
        }
    }

    return $now;
}

/**
 * When the total was made that a payment of an incomplete order was started
 * for: the store's own time in orders.legal_acceptance, which the checkout
 * writes together with the payment's reference
 * (pg_order_payment_started_query()). Pure.
 *
 * @param array  $order     the orders row: status, transaction_id, legal_acceptance
 * @param string $reference the payment asked about (pg_payment_return_reference())
 * @return int unix time, 0 for a payment the order does not hold or one sent
 *             away before the time was kept
 */
function pg_order_payment_total_at($order, $reference)
{
    $held = pg_payment_reference_key($order['transaction_id'] ?? '');

    if (!is_array($order) || ((string) ($order['status'] ?? '') !== 'incomplete') || ($held === '') || ($held !== pg_payment_reference_key($reference))) {
        return 0;
    }

    return pg_order_legal_acceptance_read($order['legal_acceptance'] ?? null, '', 0)['at'];
}

/**
 * pg_order_payment_total_at() of the payment a visitor comes back from.
 *
 * @param int    $order_id
 * @param string $mode   the request's mode parameter
 * @param mixed  $states $_SESSION['ecommerce']['payment_state']
 * @param mixed  $return $_POST
 * @return int unix time, 0 for a request that is no driver's return too
 */
function pg_order_return_total_at($order_id, $mode, $states, $return)
{
    $key = array_search((string) $mode, pg_payment_return_modes(), true);

    if (($key === false) || ((int) $order_id <= 0) || !pg_schema_has('orders', 'legal_acceptance')) {
        return 0;
    }

    return pg_order_payment_total_at(
        db_item("SELECT status, transaction_id, legal_acceptance FROM orders WHERE id = '" . (int) $order_id . "'"),
        pg_payment_return_reference($key, is_array($states) ? ($states[$key] ?? array()) : array(), $return));
}

/**
 * The orders row with the payment id a completion records: the payment the
 * message reports, when it names one, else the id the order kept from the
 * redirect. PayPal's capture message matches the PayPal order id the order
 * kept; the order then keeps the capture id, which its refund and
 * cancellation name. A card saved without a payment (saved) leaves none: the
 * id the order kept only matched the message to it, and an order with no
 * transaction gets no payment date (pg_order_checkout_paid_at()). The mark of a
 * charge without an answer is no payment's id and goes. Pure.
 *
 * @param array $order the orders row
 * @param array $paid  pg_order_complete_from_payment()'s $paid; saved (bool)
 *                     when nothing was paid and only the card was kept
 * @return array
 */
function pg_order_payment_completion_transaction(array $order, array $paid)
{
    if (!empty($paid['saved'])) {
        $order['transaction_id'] = '';

        return $order;
    }

    $transaction_id = (isset($paid['transaction_id']) && is_scalar($paid['transaction_id'])) ? trim((string) $paid['transaction_id']) : '';

    if ($transaction_id !== '') {
        $order['transaction_id'] = $transaction_id;
    } else {
        $order['transaction_id'] = pg_payment_unanswered_shown($order['transaction_id'] ?? '');
    }

    return $order;
}

/**
 * The column values a completion from a payment service's message writes:
 * what the checkout kept on the order before the visitor was sent away
 * (pg_order_payment_started_query()), the order date, the commission and,
 * for a key code standing for an offer code, that code. Pure.
 *
 * @param array      $order        the orders row
 * @param string     $status       the service's answer: paid or authorized
 * @param int        $now
 * @param int|string $user_id      the order's account (0 or '' for none)
 * @param mixed      $commission   pg_order_commission(), '' with no affiliate
 * @param array|null $key_code     pg_order_key_code()
 * @param bool       $page_column  orders.checkout_page_id exists
 * @return array column => value
 */
function pg_order_payment_completion_values(array $order, $status, $now, $user_id, $commission, $key_code, $page_column)
{
    $values = array(
        'payment_method' => (string) ($order['payment_method'] ?? ''),
        'subtotal' => (int) ($order['subtotal'] ?? 0),
        'discount' => (int) ($order['discount'] ?? 0),
        'tax' => (int) ($order['tax'] ?? 0),
        'shipping' => (int) ($order['shipping'] ?? 0),
        'gift_card_discount' => (int) ($order['gift_card_discount'] ?? 0),
        'surcharge' => (int) ($order['surcharge'] ?? 0),
        'total' => (int) ($order['total'] ?? 0),
        'commission' => $commission,
        'order_date' => (int) $now,
        'user_id' => $user_id,
    );

    if ($key_code && (($key_code['report'] ?? '') == 'offer_code')) {
        $values['special_offer_code'] = $key_code['offer_code'];
    }

    $values += array(
        'last_modified_timestamp' => (int) $now,
        'transaction_id' => (string) ($order['transaction_id'] ?? ''),
        'paid_at' => pg_order_checkout_paid_at((string) ($order['payment_method'] ?? ''), (string) ($order['transaction_id'] ?? ''), (string) $status, (int) $now),
        'affiliate_code' => (string) ($order['affiliate_code'] ?? ''),
    );

    if ($page_column) {
        $values['checkout_page_id'] = pg_order_checkout_page_id($order['checkout_page_id'] ?? 0);
    }

    return $values;
}

/**
 * The card_type a completion from a payment message writes: the brand or
 * method the message names (BLIK, iDEAL, ...), for a Credit/Debit Card order
 * that keeps none yet; nothing otherwise, so a brand kept at checkout stays.
 * Pure.
 *
 * @param string      $payment_method orders.payment_method
 * @param string|null $card_type      orders.card_type
 * @param string      $card_brand     the message's card_brand
 * @return array card_type, or empty
 */
function pg_order_payment_card_type($payment_method, $card_type, $card_brand)
{
    $card_brand = trim((string) $card_brand);

    if (((string) $payment_method !== 'Credit/Debit Card') || (trim((string) $card_type) !== '') || ($card_brand === '')) {
        return array();
    }

    return array('card_type' => mb_substr($card_brand, 0, 50));
}

/**
 * The card's last four digits and expiry a completion from a payment message
 * writes, as the visitor's return would have: for a Credit/Debit Card order
 * that keeps no number yet; nothing otherwise. Pure.
 *
 * @param string      $payment_method orders.payment_method
 * @param string|null $card_number    orders.card_number
 * @param array       $paid           the message's card_last4, card_exp_month,
 *                                    card_exp_year
 * @return array card_number (masked), expiration_month, expiration_year, or empty
 */
function pg_order_payment_card_digits($payment_method, $card_number, array $paid)
{
    $last4 = (string) ($paid['card_last4'] ?? '');

    if (((string) $payment_method !== 'Credit/Debit Card') || (trim((string) $card_number) !== '') || (preg_match('/^[0-9]{4}$/D', $last4) !== 1)) {
        return array();
    }

    return array(
        'card_number'      => str_repeat('*', 12) . $last4,
        'expiration_month' => (string) ($paid['card_exp_month'] ?? ''),
        'expiration_year'  => (string) ($paid['card_exp_year'] ?? ''),
    );
}

/**
 * What auto-registration did for an order: nothing.
 *
 * @return array see pg_order_auto_register()
 */
function pg_order_auto_register_none()
{
    return array('type' => '', 'user_id' => 0, 'username' => '', 'account' => array());
}

/**
 * What auto-registration does for a billing e-mail: 'existing' (an account
 * whose address is proven has it: the order is linked to it), 'unproven'
 * (an account has it but its address is not proven: the order stays a
 * guest order and no account is opened), 'blocked' (none has it and the
 * address is blocked: the order goes through, no account is opened), 'new'
 * (an account is opened) or '' (no address, or an erased person's). Pure.
 *
 * @param string   $email_address
 * @param int      $found_user_id the account whose e-mail it is, 0 for none
 * @param bool     $blocked       pg_email_blocked()
 * @param int|null $verified_at   the account's user_email_verified_at (0
 *                                not proven, above 0 proven); null when
 *                                the column is not there yet, which links
 *                                every account
 * @return string
 */
function pg_order_auto_register_action($email_address, $found_user_id, $blocked, $verified_at = null)
{
    if (((string) $email_address === '') || pg_privacy_is_person_token($email_address)) {
        return '';
    }

    if ((int) $found_user_id > 0) {
        return (($verified_at === null) || ((int) $verified_at > 0)) ? 'existing' : 'unproven';
    }

    return $blocked ? 'blocked' : 'new';
}

/**
 * An order's auto-registration: the account whose e-mail is the billing
 * e-mail when that address is proven, or a new one without a password
 * (algo 3) with a set password link issued, its contact added to the
 * registration contact group. An account whose address is not proven and a
 * blocked address get none; the order still goes through as a guest
 * order. Signs nobody in and sets no cookie: the checkout does that around
 * this call for its visitor; a payment service's message has none.
 *
 * @param string $email_address the billing e-mail
 * @param int    $contact_id    the order's contact
 * @return array type ('new', 'existing' or ''), user_id (0 for none),
 *               username (a new account's), account (a new account's
 *               email_address and user_id for the receipt; array() for none)
 */
function pg_order_auto_register($email_address, $contact_id)
{
    $email_address = pg_email_one_spelling($email_address);
    $contact_id = (int) $contact_id;
    $found_user_id = 0;
    $verified_at = null;

    if ($email_address !== '') {
        // Whether the account's address is proven is read once the upgrade
        // added the column; before that every account is linked.
        $proven_column = pg_user_email_verified_at_column();
        $result = db_q("SELECT user_id" . ($proven_column ? ", user_email_verified_at" : "") . " FROM user WHERE " . pg_email_address_sql('user_email', $email_address)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $found_user_id = is_array($row) ? (int) $row['user_id'] : 0;

        if ($proven_column && is_array($row)) {
            $verified_at = (int) $row['user_email_verified_at'];
        }
    }

    $action = pg_order_auto_register_action($email_address, $found_user_id, ($found_user_id <= 0) && ($email_address !== '') && pg_email_blocked($email_address), $verified_at);

    if ($action === 'existing') {
        return array('type' => 'existing', 'user_id' => $found_user_id) + pg_order_auto_register_none();
    }

    if ($action === 'blocked') {
        log_activity(pg_log_lang(array(
            'string' => 'no account created for a blocked email address ({var:1})',
            'vars'   => array($email_address))), '');
    }

    if ($action !== 'new') {
        return pg_order_auto_register_none();
    }

    // The username is everything before "@", numbered when taken.
    $username = get_unique_username(strtok($email_address, '@'));

    // Created without a password: the customer sets one through the set
    // password link issued here, which the customer's receipt carries.
    $user_id = (int) create_member_user(array(
        'username'   => $username,
        'email'      => $email_address,
        'contact_id' => $contact_id ? $contact_id : '',
    ));

    pg_set_password_link_issue($user_id);

    if (($contact_id > 0) && (REGISTRATION_CONTACT_GROUP_ID)) {
        pg_audience_door_join($contact_id, (int) REGISTRATION_CONTACT_GROUP_ID);
    }

    return array(
        'type' => 'new',
        'user_id' => $user_id,
        'username' => $username,
        'account' => array('email_address' => $email_address, 'user_id' => $user_id),
    );
}

/**
 * Completes an incomplete order from a payment service's message, after the
 * visitor left: the values the checkout kept on the order before sending the
 * visitor away, the lines, the receipt and auto-registration switch of the
 * checkout page the order names (none: a plain-text receipt, no account),
 * the account with the billing e-mail linked, or one opened, when that
 * switch is on or a line grants private access to a folder (nobody is signed
 * in), the legal documents with the
 * acceptance the visitor gave; then pg_order_complete() and the ERP invoice of a paid order.
 *
 * The caller has checked that the message's payment is the order's own, for
 * its total, in the store's currency. An installment difference the customer
 * paid above the total is recorded as the order's installment charge and
 * raises its total (pg_payment_paid_totals()); the commission stays on the
 * total without it, as at checkout. Refused (nothing written) when the
 * order holds no kept values (sent away before they were kept), its lines
 * no longer add up to the kept subtotal (the cart changed after the visitor
 * was sent away), or the amount paid is no longer the order's.
 *
 * @param int    $order_id
 * @param string $status the service's answer: paid or authorized
 * @param array  $paid   amount (hundredths taken), installments (0 when
 *                       not known) and card_brand (optional: the card's
 *                       brand or the method that paid, kept by a card order
 *                       that holds none), card_last4, card_exp_month and
 *                       card_exp_year (optional: the card's, kept the same
 *                       way) and transaction_id (optional: the
 *                       payment's id, recorded on the order); array() keeps
 *                       the order's total
 * @param string|null $driver the driver that took the payment, '' for none
 *                       (an offline payment); null leaves what the order holds
 * @return array status: completed (order_number), nothing (another request
 *               completed it, or it is no longer incomplete) or refused
 *               (reason, for the log)
 */
function pg_order_complete_from_payment($order_id, $status, array $paid = array(), $driver = null)
{
    return pg_db_not_keeping(function () use ($order_id, $status, $paid, $driver) {
        $order_id = (int) $order_id;
        $page_column = pg_schema_has('orders', 'checkout_page_id');
        $legal_column = pg_schema_has('orders', 'legal_acceptance');

        $result = db_q(
            "SELECT
                id, status, user_id, contact_id,
                billing_salutation, billing_first_name, billing_last_name, billing_company,
                billing_address_1, billing_address_2, billing_city, billing_state,
                billing_zip_code, billing_country, billing_phone_number, billing_fax_number,
                billing_email_address, custom_field_1, custom_field_2, po_number,
                reference_code, special_offer_code, affiliate_code, payment_method, card_type, card_number,
                subtotal, discount, tax, shipping, gift_card_discount, surcharge, total,
                transaction_id, IFNULL(INET_NTOA(NULLIF(ip_address, 0)), '') AS ip_text"
                . ($page_column ? ', checkout_page_id' : '')
                . ($legal_column ? ', legal_acceptance' : '') . "
            FROM orders
            WHERE id = ?", array((string) $order_id)) or output_error('Query failed.');
        $order = mysqli_fetch_assoc($result);

        if (!is_array($order) || ($order['status'] !== 'incomplete')) {
            return array('status' => 'nothing');
        }

        $order = pg_order_payment_completion_transaction($order, $paid);

        // An order nothing is due for is placed without a method ($driver '').
        if (((string) $order['payment_method'] === '') && !(($driver === '') && ((int) $order['total'] === 0))) {
            return array('status' => 'refused', 'reason' => pg_log_lang(array('string' => 'the order keeps no checkout values (the visitor was sent to pay before they were kept)')));
        }

        // The payment's amount against the total the order holds now.
        $paid_totals = array();

        if ($paid) {
            $paid_totals = pg_payment_paid_totals($paid['amount'] ?? null, $paid['installments'] ?? 0, $order['total']);

            if ($paid_totals === null) {
                return array('status' => 'refused', 'reason' => pg_log_lang(array('string' => 'the amount paid is not the order\'s total')));
            }
        }

        $result = db_q(pg_order_lines_sql(), array((string) $order_id)) or output_error('Query failed.');
        $lines = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $lines[] = $row;
        }

        // Judged on the day the total was made: a recurring line that starts
        // between the visitor's leaving and this message was not in it.
        $now = time();
        $legal = pg_order_legal_acceptance_read($legal_column ? $order['legal_acceptance'] : null, (string) $order['ip_text'], $now, pg_tr_served_languages());
        $charged_at = pg_order_charged_at($legal['at'], $lines, $now);
        $charged = pg_order_lines_charged($lines, date('Y-m-d', $charged_at), (ECOMMERCE_CREDIT_DEBIT_CARD == true) && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce'));

        if (($lines === array()) || ($charged['subtotal'] !== (int) $order['subtotal'])) {
            return array('status' => 'refused', 'reason' => pg_log_lang(array('string' => 'the order\'s items changed after the visitor was sent to pay')));
        }

        // The account, the contact or the person may be gone since the visitor
        // left to pay.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_contact_gone.php');
        $order = pg_order_buyer_now($order);

        // Read in the language the visitor checked out in: the subject of a
        // store without a checkout page is lang() text, and the receipt is
        // mailed in that language (pg_order_complete_customer_language()).
        $settings = pg_tr_in_language($legal['language'], function () use ($page_column, $order) {
            return pg_order_payment_page_settings(pg_order_checkout_page_row($page_column ? $order['checkout_page_id'] : 0));
        });

        // The checkout page's auto-registration switch, or a line that grants
        // private access to a folder, holds whichever request
        // completes the order: a guest's order goes to the account with the
        // billing e-mail when its address is proven, or to one opened for it
        // when no account has the address. Nobody is signed in; the
        // customer's receipt carries the set password link.
        $user_id = (int) $order['user_id'];
        $registration = pg_order_auto_register_none();

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

        // On a site that does not say whether an address has an account, a
        // guest's receipt reads the same for every address.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_existence.php');
        $one_answer = ($user_id <= 0) && pg_account_existence_hidden();
        $asked = false;

        if (($user_id <= 0) && pg_order_access_opens_account($settings['auto_registration'], $lines)) {
            $asked = true;
            $registration = pg_order_auto_register($order['billing_email_address'], (int) $order['contact_id']);

            if ($registration['user_id'] > 0) {
                $user_id = $registration['user_id'];
            }
        }

        if ($one_answer) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');
            $registration['account'] = pg_account_opening_order_entry($registration['account'], $asked);
        }

        $affiliate_rate = null;

        if ((AFFILIATE_PROGRAM == true) && ((string) $order['affiliate_code'] !== '')) {
            $affiliate_rate = pg_order_affiliate_rate($order['affiliate_code'], array(
                'user_id'    => $user_id,
                'contact_id' => (int) $order['contact_id'],
                'email'      => (string) $order['billing_email_address'],
            ));
        }

        $commission = ($affiliate_rate !== null)
            ? pg_order_commission(pg_order_mark_donations($charged['nonrecurring'], $order_id), $affiliate_rate, (int) $order['discount'], (int) $order['subtotal'], (int) $order['gift_card_discount'], (int) $order['total'] - (int) $order['surcharge'], pg_order_include_tax($order_id))
            : '';

        $key_code = pg_order_key_code($order['special_offer_code']);

        // A recipient charged without tax (pg_order_shipping_costs()) and the one
        // that gave up the shipping's minor units at checkout
        // (pg_order_charges_reachable()) keep the cost the order was charged, as
        // submit_order() writes it before its completion.
        // Rows and sum come from one statement, and the write is a compare-and-
        // set on the value read: of two payment callbacks for the same order
        // (both pass the incomplete check above, before pg_order_complete()'s
        // lock), only one lowers the recipient. Costs that already come to the
        // order's shipping were written by the other one.
        $shipping_costs = pg_order_shipping_costs($order_id, (int) $order['discount']);

        if (array_sum(array_column($shipping_costs, 'stored')) > (int) $order['shipping']) {
            $ship_to_rows = array();

            foreach ($shipping_costs as $ship_to_id => $ship_to_cost) {
                $ship_to_rows[] = array('id' => $ship_to_id, 'shipping_cost' => $ship_to_cost['cost']);
            }

            $shipping_step = pg_order_shipping_less_step($ship_to_rows, (int) $order['shipping']);

            if ($shipping_step !== null) {
                $shipping_costs[$shipping_step['id']]['cost'] = $shipping_step['to'];
            }

            pg_order_shipping_costs_store($order_id, $shipping_costs);
        }

        $order_number = pg_order_complete(
            $order_id,
            array_merge(pg_order_payment_completion_values($order, $status, $now, ($user_id > 0) ? $user_id : '', $commission, $key_code, $page_column), array('order_date' => $charged_at), $paid_totals, pg_order_payment_card_type($order['payment_method'], $order['card_type'], $paid['card_brand'] ?? ''), pg_order_payment_card_digits($order['payment_method'], $order['card_number'], $paid), ($driver === null) ? array() : pg_payment_provider_values($driver)),
            $legal['types'],
            array(
                'lines' => $lines,
                'order' => array_intersect_key($order, array_flip(array(
                    'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
                    'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
                    'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number',
                    'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number'))),
                'contact_id' => (int) $order['contact_id'],
                'reference_code' => (string) $order['reference_code'],
                'receipt' => $settings['receipt'],
                'new_account' => $registration['account'],
                'auto_registration' => $registration['type'],
                'card_saved' => !empty($paid['saved']),
                'card_last4' => (string) ($paid['card_last4'] ?? ''),
                'key_code' => $key_code,
                'affiliate_rate' => $affiliate_rate,
                'recurring_products' => $charged['recurring'],
                'created_user_id' => 0,
                'actor' => '',
                'visitor_id' => 0,
                'legal_acceptance' => array('ip' => $legal['ip'], 'user_agent' => $legal['user_agent'], 'at' => $legal['at'], 'language' => $legal['language'], 'shown' => $legal['shown'], 'source' => $legal['source']),
            )
        );

        if ($order_number === null) {
            return array('status' => 'nothing');
        }

        // The order's contact becomes a customer (first and last touch of the
        // visitor journey), from the visits tied to it before: PayTR completes
        // every order here, and a card service's message may beat the visitor's
        // return, which then finds the order complete.
        if (((int) $order['contact_id'] > 0) && function_exists('pg_lead_became')) {
            pg_lead_became('order', (int) $order['contact_id'], $order_id);
        }

        // A store that invoices paid orders on their own gets this one's invoice,
        // after the answer is sent.
        pg_erp_auto_invoice($order_id, 'order_paid', true);

        return array('status' => 'completed', 'order_number' => $order_number);
    });
}

/**
 * The ship_tos row that gives up the shipping's minor units the order was not
 * charged (pg_order_charges_reachable()): the newest recipient whose cost
 * covers the difference between the rows' sum and the order's shipping, with
 * its cost before and after, or null when the rows do not exceed the order.
 * Pure.
 *
 * @param array $rows           id and shipping_cost of the order's ship_tos
 * @param int   $order_shipping orders.shipping
 * @return array|null id, from, to
 */
function pg_order_shipping_less_step(array $rows, $order_shipping)
{
    $sum = 0;

    foreach ($rows as $row) {
        $sum += (int) $row['shipping_cost'];
    }

    $less = $sum - (int) $order_shipping;

    if ($less <= 0) {
        return null;
    }

    $chosen = null;

    foreach ($rows as $row) {
        if (((int) $row['shipping_cost'] >= $less) && (($chosen === null) || ((int) $row['id'] > (int) $chosen['id']))) {
            $chosen = $row;
        }
    }

    if ($chosen === null) {
        return null;
    }

    return array('id' => (int) $chosen['id'], 'from' => (int) $chosen['shipping_cost'], 'to' => (int) $chosen['shipping_cost'] - $less);
}

/**
 * The checkout page id an order records: the page's id when the posted value
 * names one by digits only, else 0 (no page). Pure.
 *
 * @param mixed $page_id the posted page_id
 * @return int
 */
function pg_order_checkout_page_id($page_id)
{
    if (!is_scalar($page_id) || (preg_match('/^[1-9][0-9]{0,9}$/', (string) $page_id) !== 1)) {
        return 0;
    }

    $page_id = (int) $page_id;

    return ($page_id <= 4294967295) ? $page_id : 0;
}

/**
 * What orders.legal_acceptance keeps of the legal documents a visitor
 * accepted before being sent to the payment service: the types (preinfo,
 * contract, kvkk), the visitor's address and browser, when, and the language
 * the checkout was served in (pg_lang; '' for the site's own), so a later
 * completion keeps the texts the visitor read and mails the receipt in that
 * language. Written on every store: while the documents and the KVKK notice
 * are off ($shown false) it keeps no type, no address and no browser, and
 * "shown": false, so a later completion reads no acceptance and keeps no
 * copies: with nothing accepted there is no consent to record. Pure.
 *
 * @param string[] $types
 * @param string   $ip
 * @param string   $user_agent
 * @param int      $at
 * @param string|null $language the checkout's pg_lang, '' for the site's own,
 *                             null when the order says none: it is read as the
 *                             site's own, and tells nothing of its buyer
 *                             (pg_outside_mail_language_pick())
 * @param bool     $shown      whether the checkout showed any document
 * @param string   $source     'panel' when staff acting as the customer ticked
 *                             the boxes (pg_consent_answer_origin()): their
 *                             address and browser are not kept
 * @return string JSON
 */
function pg_order_legal_acceptance_json(array $types, $ip, $user_agent, $at, $language = '', $shown = true, $source = 'checkout')
{
    $data = array(
        'types' => $shown ? array_values(array_intersect(array('preinfo', 'contract', 'kvkk'), $types)) : array(),
        'ip' => substr((string) $ip, 0, 45),
        'user_agent' => mb_substr((string) $user_agent, 0, 255),
        'at' => (int) $at,
        'pg_lang' => ($language === null) ? null : substr((string) $language, 0, 16),
    );

    if (!$shown) {
        $data['ip'] = '';
        $data['user_agent'] = '';
        $data['shown'] = false;
    } elseif ($source === 'panel') {
        $data['ip'] = '';
        $data['user_agent'] = '';
        $data['source'] = 'panel';
    }

    return (string) json_encode($data);
}

/**
 * What orders.legal_acceptance holds once the visitor's own request has
 * completed the order in $language, so the mails and messages about it that
 * follow (pg_order_mail_lang()) speak the language it was ordered in. A row
 * the visitor's way to a payment service wrote keeps everything but the
 * language, which may be from an earlier try in another one; one that says no
 * document was shown takes the types a later checkout had accepted, and one
 * whose boxes somebody else ticked (the buyer, or staff acting as the buyer)
 * is written anew, so the two answers never mix.
 * A row without one gets the accepted types, the time and the language, the
 * site's own as null; the address and the browser stay with the documents'
 * own copies. An empty row would be read as both documents accepted
 * (pg_order_legal_acceptance_read()), so none is left empty. Pure.
 *
 * @param string|null $json     orders.legal_acceptance now
 * @param string[]    $types    the document types the customer accepted
 * @param int         $at
 * @param string      $language the checkout's pg_lang, '' for the site's own
 * @param bool|null   $shown    whether the checkout showed any document; null
 *                              when only the accepted types tell it
 * @param string      $source   'panel' when staff acting as the customer
 *                              accepted them
 * @return string|null JSON to write, null when the row already says it
 */
function pg_order_legal_acceptance_in_language($json, array $types, $at, $language, $shown = null, $source = 'checkout')
{
    $language = substr((string) $language, 0, 16);
    $shown = $types || $shown;
    $data = is_string($json) ? json_decode($json, true) : null;

    if (is_array($data) && isset($data['types']) && is_array($data['types'])) {
        $since = $types && ((($data['shown'] ?? null) === false) || ((($data['source'] ?? '') === 'panel') !== ($source === 'panel')));

        if ((($data['pg_lang'] ?? '') === $language) && !$since) {
            return null;
        }

        if ($since) {
            $data['types'] = array_values(array_intersect(array('preinfo', 'contract', 'kvkk'), $types));
            $data['at'] = (int) $at;
            $data['ip'] = '';
            $data['user_agent'] = '';
            unset($data['shown'], $data['source']);

            if ($source === 'panel') {
                $data['source'] = 'panel';
            }
        }

        $data['pg_lang'] = $language;

        return (string) json_encode($data);
    }

    return pg_order_legal_acceptance_json($types, '', '', $at, ($language === '') ? null : $language, $shown, $source);
}

/**
 * What orders.legal_acceptance holds of an order whose buyer was shown no
 * legal document: a form's fee, a booking's deposit, a subscription's
 * renewal, a sale typed in by staff or by an application, a marketplace's
 * order. Every door that writes or completes an order without a checkout
 * writes it; one that opens a cart leaves the column to the checkout. Pure.
 *
 * @param int    $at
 * @param string $language the language the order was made in, '' for the
 *                         site's own or an unknown one
 * @return string JSON
 */
function pg_order_no_document_shown_json($at, $language = '')
{
    return (string) pg_order_legal_acceptance_in_language(null, array(), (int) $at, $language, false);
}

/**
 * Keeps on an order the visitor's own request has just completed which
 * documents its checkout showed and which were accepted, and its language. A
 * payment service's message hands over the acceptance it read from the row,
 * and a renewal is written with its own: both leave the row.
 *
 * @param int   $order_id
 * @param array $documents the document types the customer accepted
 * @param array $context   pg_order_complete()'s context
 * @return void
 */
function pg_order_complete_keep_language($order_id, array $documents, array $context)
{
    if (!empty($context['renewal']) || isset($context['legal_acceptance']) || !pg_schema_has('orders', 'legal_acceptance')) {
        return;
    }

    $json = pg_order_legal_acceptance_in_language(
        db_value("SELECT legal_acceptance FROM orders WHERE id = '" . (int) $order_id . "'"),
        $documents,
        time(),
        pg_tr_active() ? pg_tr_language() : '',
        pg_legal_documents_enabled() || pg_legal_kvkk_enabled(),
        pg_legal_acceptance_source());

    if ($json !== null) {
        db_q("UPDATE orders SET legal_acceptance = ? WHERE id = ?", array($json, (string) (int) $order_id));
    }
}

/**
 * The legal acceptance a completion from a payment service's message stores
 * the documents with: orders.legal_acceptance as the visitor's redirect wrote
 * it, else (NULL or unreadable: an order made before every door wrote it) the
 * two documents the checkout requires accepted, no KVKK consent, the
 * order's IPv4 address ('' for none), no browser, now, the site's own
 * language. The language is the checkout's while the site still serves it
 * ($served), else '' (the site's own): a row written before the key has
 * none. shown is false only for a JSON written while the checkout showed no
 * document ("shown": false): no type is accepted and no copy is kept; NULL
 * and every other row are shown. source is 'panel' when staff acting as the
 * customer ticked the boxes, else 'checkout', the buyer. Pure.
 *
 * @param string|null $json        orders.legal_acceptance
 * @param string      $order_ip    the order's address as text ('' for none)
 * @param int         $now
 * @param string[]    $served      the languages the site serves besides its
 *                                 own (pg_tr_served_languages())
 * @return array types, ip, user_agent, at, language, shown, source
 */
function pg_order_legal_acceptance_read($json, $order_ip, $now, array $served = array())
{
    $data = is_string($json) ? json_decode($json, true) : null;

    if (!is_array($data) || !isset($data['types']) || !is_array($data['types'])) {
        return array('types' => array('preinfo', 'contract'), 'ip' => (string) $order_ip, 'user_agent' => '', 'at' => (int) $now, 'language' => '', 'shown' => true, 'source' => 'checkout');
    }

    $shown = !(array_key_exists('shown', $data) && ($data['shown'] === false));

    $language = (isset($data['pg_lang']) && is_string($data['pg_lang'])) ? $data['pg_lang'] : '';

    if (($language === '') || !preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $language) || !in_array($language, $served, true)) {
        $language = '';
    }

    $types = array();

    foreach ($shown ? $data['types'] : array() as $type) {
        if (is_string($type) && in_array($type, array('preinfo', 'contract', 'kvkk'), true) && !in_array($type, $types, true)) {
            $types[] = $type;
        }
    }

    return array(
        'types' => $types,
        'ip' => (isset($data['ip']) && is_string($data['ip'])) ? substr($data['ip'], 0, 45) : '',
        'user_agent' => (isset($data['user_agent']) && is_string($data['user_agent'])) ? mb_substr($data['user_agent'], 0, 255) : '',
        'at' => (isset($data['at']) && is_int($data['at']) && ($data['at'] > 0)) ? $data['at'] : (int) $now,
        'language' => $language,
        'shown' => $shown,
        'source' => ($shown && (($data['source'] ?? '') === 'panel')) ? 'panel' : 'checkout',
    );
}

/**
 * The UPDATE for db_q() that keeps, on an order still incomplete, what the
 * checkout settled when the visitor is sent to the payment service: the
 * payment's id, the amount it was started for, the payment method, the
 * figures the total is made of and, once their steps have run, the
 * checkout page (11.0.120) and the legal acceptance (11.0.121; with the
 * documents off it keeps only the checkout's language, "shown": false). A payment service's message that completes the order
 * after the visitor left reads them back instead of the visitor's request.
 * Figures are integer minor units. Pure.
 *
 * @param int      $order_id
 * @param array    $started  pg_payment_started_order_values(); unpaid (bool)
 *                           for an order that asks no payment service and so
 *                           has no payment id
 * @param array    $settled  payment_method, subtotal, discount, tax,
 *                           shipping, gift_card_discount, surcharge,
 *                           checkout_page_id, legal_acceptance (JSON or
 *                           null), payment_driver (the driver's key)
 * @param string[] $optional the columns of those three that exist
 * @return array|null array('sql' => string, 'params' => array); null for
 *                    no order or no payment id
 */
function pg_order_payment_started_query($order_id, array $started, array $settled, array $optional)
{
    $order_id = (int) $order_id;
    $transaction_id = (string) ($started['transaction_id'] ?? '');

    // One that asks no payment service has no payment to name.
    if (($order_id <= 0) || (($transaction_id === '') && empty($started['unpaid']))) {
        return null;
    }

    $set = array('transaction_id = ?', 'total = ?', 'payment_method = ?');
    $params = array($transaction_id, (string) (int) round((float) ($started['total'] ?? 0)), (string) ($settled['payment_method'] ?? ''));

    foreach (array('subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge') as $column) {
        $set[] = $column . ' = ?';
        $params[] = (string) (int) round((float) ($settled[$column] ?? 0));
    }

    if (in_array('checkout_page_id', $optional, true)) {
        $set[] = 'checkout_page_id = ?';
        $params[] = (string) pg_order_checkout_page_id($settled['checkout_page_id'] ?? 0);
    }

    if (in_array('payment_driver', $optional, true)) {
        $set[] = 'payment_driver = ?';
        $params[] = pg_payment_provider_key($settled['payment_driver'] ?? '');
    }

    if (in_array('legal_acceptance', $optional, true)) {
        if (isset($settled['legal_acceptance']) && is_string($settled['legal_acceptance'])) {
            $set[] = 'legal_acceptance = ?';
            $params[] = $settled['legal_acceptance'];
        } else {
            $set[] = 'legal_acceptance = NULL';
        }
    }

    $params[] = (string) $order_id;

    return array(
        'sql' => 'UPDATE orders SET ' . implode(', ', $set) . " WHERE id = ? AND status = 'incomplete'",
        'params' => $params,
    );
}

/**
 * The completing UPDATE for db_q(): the given columns in their order, then
 * status = 'complete', for the order only while it is still incomplete.
 * Every value is written as quoted text, as the checkout always wrote them
 * (figures are integer minor units the caller settled); ip_address is the
 * visitor's address as text, stored through INET_ATON() (0 when unreadable).
 * Pure.
 *
 * Returns null for no order, a column not in pg_order_complete_columns() or
 * a value that is not a scalar.
 *
 * @param int   $order_id
 * @param array $values column => value
 * @return array|null array('sql' => string, 'params' => array)
 */
function pg_order_complete_query($order_id, array $values)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return null;
    }

    $columns = pg_order_complete_columns();
    $set = array();
    $params = array();

    foreach ($values as $column => $value) {
        if (!in_array($column, $columns, true) || (($value !== null) && !is_scalar($value))) {
            return null;
        }

        $set[] = ($column === 'ip_address') ? 'ip_address = IFNULL(INET_ATON(?), 0)' : $column . ' = ?';
        $params[] = (string) $value;
    }

    $set[] = "status = 'complete'";
    $params[] = $order_id;

    return array(
        'sql' => 'UPDATE orders SET ' . implode(', ', $set) . " WHERE id = ? AND status = 'incomplete'",
        'params' => $params,
    );
}

/**
 * Whether a completion keeps copies of the legal documents with the order.
 * The copies show what was in front of the customer at checkout; a
 * subscription renewal had no checkout, so it keeps none and the first
 * order's copies stand. A payment message's completion of a checkout that
 * showed no document (legal_acceptance shown false: the documents and the
 * KVKK notice were off at the redirect) keeps none either, even when the
 * store has switched them on since.
 *
 * @param array $context pg_order_complete()'s context
 * @return bool
 */
function pg_order_complete_keeps_legal_documents(array $context)
{
    if (isset($context['legal_acceptance']['shown']) && ($context['legal_acceptance']['shown'] === false)) {
        return false;
    }

    return empty($context['renewal']);
}

/**
 * The language a completion mails its customer in: the one the visitor
 * checked out in, which a payment service's message carries in its legal
 * acceptance (pg_order_legal_acceptance_read()); '' when it names none. Each
 * e-mail to the customer is then built in the page's own language or, on a
 * page or in a request of no other language, in the site's source language
 * (pg_site_lang()), never in the panel's. Pure.
 *
 * @param array $context pg_order_complete()'s context
 * @return string a language code, '' for none
 */
function pg_order_complete_customer_language(array $context)
{
    $legal = $context['legal_acceptance'] ?? null;

    if (!is_array($legal) || !isset($legal['language']) || !is_string($legal['language'])) {
        return '';
    }

    return $legal['language'];
}

/**
 * Completes an incomplete order: writes the settled values and the status,
 * takes off the lines saved for later, gives the order its number, keeps the
 * legal documents the customer accepted, queues order.created and the
 * customer's text message.
 *
 * Only the request whose UPDATE changed the row goes on; for an order that is
 * not incomplete (already completed by another request, cancelled, gone) it
 * returns null having written nothing. A failed query ends the request, as
 * the checkout always did.
 *
 * Then, in this order: the key code used up, the gift cards redeemed (a
 * shortfall kept in orders.gift_card_short), the form record and booking
 * deposit marked paid when the order owes nothing, the affiliate's
 * commission, the receipt e-mail, the ship dates and address
 * book, the order_completed campaigns, each line's stage functions (stock,
 * spots, membership, access, gift cards, forms, comments, page, campaigns),
 * private access, reward points, contact groups, the abandoned campaigns
 * cancelled, the visit, the log line and notification, and the bell row of
 * folder access no account could be given. One call completes the whole order.
 *
 * $context holds what the caller knows besides the columns; a missing key
 * means a request without a visitor:
 * - lines: the order's lines joined to their products, in id order
 * - order: billing_* columns, custom_field_1, custom_field_2, po_number
 * - contact_id, reference_code: the order's
 * - receipt: the checkout page's receipt settings (none: no receipt)
 * - new_account: the account the order opened (email_address, user_id,
 *   ghost; its link goes in the customer's receipt), array() for none; or
 *   pg_account_opening_order_entry(), whose link goes by itself
 * - auto_registration: new, existing or '' (address book)
 * - key_code: pg_order_key_code(); affiliate_rate: pg_order_affiliate_rate()
 * - recurring_products: the lines whose recurring payments start later
 * - created_user_id: the signed-in user (0 for a guest or a service)
 * - actor: the signed-in user's name for the log ('' for none)
 * - visitor_id: the visit that placed the order (0 for none)
 * - legal_acceptance: ip, user_agent, at the documents were accepted with
 *   (none: this request's own, now), language the checkout was served in,
 *   shown (false: the checkout showed no document, none is kept)
 * - renewal: true for a subscription renewal, which keeps no legal
 *   document copies (pg_order_complete_keeps_legal_documents()) and tells
 *   no waiting folder access
 * - still_due: the part of the total an order that follows another waits
 *   for (minor units; pg_order_follow_complete())
 * - left_out: what an order that is no new sale does not do
 *   (pg_order_follow_leaves_out())
 *
 * @param int   $order_id
 * @param array $values    column => value (pg_order_complete_columns())
 * @param array $documents the legal document types the customer accepted
 *                         (preinfo, contract, kvkk)
 * @param array $context   see above
 * @return string|int|null the order number, null when this request did not
 *                         complete the order
 */
function pg_order_complete($order_id, array $values, array $documents = array(), array $context = array())
{
    $order_id = (int) $order_id;

    // A request that began before the shop moved to another base currency
    // priced the order in the old one. A renewal is written with the currency
    // of its first order and keeps it.
    if (empty($context['renewal'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

        $values = pg_base_move_completion_values($order_id, (int) ($values['order_date'] ?? time())) + $values;
    }

    // The key code itself, whatever its Report setting writes as the order's
    // offer code: a cancellation frees it by this name.
    if (((string) ($context['key_code']['code'] ?? '') !== '') && pg_schema_has('orders', 'key_code')) {
        $values += array('key_code' => (string) $context['key_code']['code']);
    }

    $query = pg_order_complete_query($order_id, $values);

    if ($query === null) {
        if ($order_id > 0) {
            error_log('Pinegrap: pg_order_complete() was given a value it cannot write for order ' . $order_id . '.');
        }

        return null;
    }

    // The cart's start time, before the write below rewrites order_date:
    // whether the cart was left is counted from it.
    $cart_started_at = pg_cart_recovery_order_date($order_id);

    db_q($query['sql'], $query['params']) or output_error('Query failed.');

    // The lock: a row that was no longer incomplete was not changed. The
    // account this request opened still gets its link.
    if (mysqli_affected_rows(db::$con) < 1) {
        if (!empty($context['new_account']['one_answer'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');
            pg_account_opening_hand_over($context['new_account']);
        }

        return null;
    }

    // An order without a tax number of its own takes the contact card's now.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
    pg_order_tax_settle($order_id);

    // The return period the buyer was sold under stays with the order.
    pg_return_period_keep($order_id);

    // The placed order holds what was charged: lines saved for later come off
    // it before the receipt and the e-mails read it.
    pg_order_drop_saved_lines($order_id);

    // Each line keeps the product's name as the buyer saw it, in the language
    // of the checkout, before a paper or an e-mail reads the lines.
    pg_tr_in_language(pg_order_complete_customer_language($context), function () use ($order_id) {
        pg_order_line_titles_keep($order_id);
    });

    // lock table, so no one can read table, so we can get the order number
    mysqli_query(db::$con, "LOCK TABLES next_order_number WRITE") or output_error('Query failed.');

    $result = mysqli_query(db::$con, "SELECT next_order_number FROM next_order_number") or output_error('Query failed.');

    // if a next order number was found, then use it
    if (mysqli_num_rows($result) > 0) {
        $row = mysqli_fetch_assoc($result);
        $order_number = $row['next_order_number'];

    // else a next order number was not found, so use 1 and create next order number record
    } else {
        mysqli_query(db::$con, "INSERT INTO next_order_number VALUES (1)") or output_error('Query failed.');

        $order_number = 1;
    }

    mysqli_query(db::$con, "UPDATE next_order_number SET next_order_number = next_order_number + 1") or output_error('Query failed.');

    mysqli_query(db::$con, "UNLOCK TABLES") or output_error('Query failed.');

    db_q("UPDATE orders
         SET order_number = ?
         WHERE id = ?", array((string) $order_number, (string) $order_id)) or output_error('Query failed.');

    // A market's order whose rate the move of the base left unknown.
    if (empty($context['renewal'])) {
        pg_base_move_completed_log($order_id, $order_number);
    }

    // The named taxes inside the shipping and the surcharges, now that what
    // was charged for them is final.
    if (pg_order_tax_parts($order_id)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_order.php');
        pg_order_charge_tax_parts_save($order_id);
    }

    // A cart quote whose link filled this cart is now ordered.
    pg_cart_quote_order_completed($order_id);

    // Keep the checkout documents with the order as the customer saw them,
    // now that the order has its number. Only reads the order; its totals are
    // final by this point.
    // A payment service's message passes the visitor's address, browser and
    // time of acceptance, and the language the checkout was served in: its
    // request has no page language, so the documents are drawn in that one
    // and the request gets its own back for the receipt. The visitor's own
    // request leaves them to the store and draws in its own language.
    // A subscription renewal keeps none: no checkout showed it any document.
    if (pg_order_complete_keeps_legal_documents($context)) {
        $legal = (isset($context['legal_acceptance']) && is_array($context['legal_acceptance'])) ? $context['legal_acceptance'] : array();

        pg_tr_in_language((string) ($legal['language'] ?? ''), function () use ($order_id, $documents, $legal) {
            return pg_legal_documents_store(
                $order_id,
                array_values(array_intersect(array('preinfo', 'contract', 'kvkk'), $documents)),
                $legal['ip'] ?? null,
                $legal['user_agent'] ?? null,
                $legal['at'] ?? null,
                $legal['source'] ?? 'checkout');
        });
    }

    // The language the visitor ordered in, before anything is written to them.
    pg_order_complete_keep_language($order_id, $documents, $context);

    // Tell whoever is subscribed that an order was placed, once the order
    // number exists, because that is the number every other system knows the
    // order by. Only queued: the cron delivers it, so a slow receiver never
    // holds up the customer.
    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');

    $tax = pg_order_tax((int) $order_id);

    pg_announce('order.created', array(
        'id'           => $order_id,
        'order_number' => (string) $order_number,
        'notes'        => pg_order_note($order_id),
        'tax_number'   => $tax['tax_number'],
        'tax_office'   => $tax['tax_office']
    ), array('listeners' => false));

    // What an order that is no new sale does not do
    // (pg_order_follow_leaves_out()).
    $left_out = (array) ($context['left_out'] ?? array());

    // The customer's text and WhatsApp messages, when the store sends them:
    // only queued, so neither provider is waited on here.
    if (!in_array('messages', $left_out, true)) {
        pg_sms_order_received($order_id);
        pg_whatsapp_order_received($order_id);
    }

    $context += array(
        'lines' => array(),
        'order' => array(),
        'contact_id' => 0,
        'reference_code' => '',
        'receipt' => array(),
        'new_account' => array(),
        'auto_registration' => '',
        'key_code' => null,
        'affiliate_rate' => null,
        'recurring_products' => array(),
        'created_user_id' => 0,
        'actor' => '',
        'visitor_id' => 0,
    );

    $values += array(
        'user_id' => '',
        'order_date' => time(),
        'total' => 0,
        'gift_card_discount' => 0,
        'affiliate_code' => '',
        'commission' => 0,
    );

    $order = $context['order'] + array_fill_keys(array(
        'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
        'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
        'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number',
        'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number'), '');

    $user_id = $values['user_id'];
    $contact_id = $context['contact_id'];
    $billing_email_address = $order['billing_email_address'];

    // Only the request that completed the order uses the key code, redeems
    // the gift cards (a shortfall is e-mailed to the store) and writes the
    // affiliate's commission.
    pg_order_complete_key_code($order_id, $context['key_code'], $context['created_user_id'], $values['order_date']);

    // A single-use key from a WhatsApp message that touched this cart.
    if (!empty($context['key_code']['single_use'])) {
        pg_cart_recovery_key_used($order_id, $context['key_code']);
    }

    // What the cards left unpaid (orders.gift_card_short) holds the order as
    // awaiting payment: what waits for a paid order waits for it too.
    $gift_card_short = 0;

    if (ECOMMERCE_GIFT_CARD == TRUE) {
        $gift_card_short = pg_order_complete_gift_cards($order_id, $order_number, $values['gift_card_discount'], $context['created_user_id'], $context['actor']);
    }

    // The part of an order that follows another which its buyer still has to
    // pay (pg_order_follow_complete()) is waited for the same way.
    if ((int) ($context['still_due'] ?? 0) > 0) {
        $gift_card_short = (int) $context['still_due'];
        db_q("UPDATE orders SET gift_card_short = ? WHERE id = ?", array((string) $gift_card_short, (string) $order_id)) or output_error('Query failed.');
    }

    $paid_in_full = ((int) ($values['paid_at'] ?? 0) > 0) && ($gift_card_short <= 0);

    // A designed form's record whose fee this order charged, or a booking
    // whose deposit it charged, is now paid, also when the order had nothing
    // to pay; an offline payment (no paid_at yet) or a part the gift cards
    // left unpaid leaves it unpaid. After the gift cards, so a shortfall is
    // known first. Both write only a record still unpaid, so its held e-mails
    // and the booking's go out once.
    if (pg_order_nothing_owed($values, $gift_card_short)) {
        pg_form_payment_mark_paid($order_id);
        pg_booking_deposit_mark_paid($order_id);
    }

    pg_order_complete_commission($order_id, $values['affiliate_code'], $context['affiliate_rate'], $values['commission'], $context['recurring_products'], $user_id);

    // A customer's referral code earns its reward instead, when the order
    // earned no affiliate commission (an approved affiliate's code wins).
    if ($context['affiliate_rate'] === null) {
        pg_referral_order_completed($order_id, $values['affiliate_code']);
    }

    // A card kept without a payment: the receipt and the bell say nothing
    // about a missing one, and its subscription rows come after this.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');

    if (!empty($context['card_saved'])) {
        pg_order_receipt_card_saved($order_id, true, (string) ($context['card_last4'] ?? ''));
    }

    // The receipt, when the checkout page sends one, in the language the
    // visitor checked out in: a payment service's message has no page
    // language and mailed it in the site's own. The visitor's own request
    // keeps its language.
    $customer_language = pg_order_complete_customer_language($context);

    if (!in_array('receipt', $left_out, true)) {
        pg_tr_in_language($customer_language, function () use ($order_id, $order_number, $context, $billing_email_address) {
            pg_site_lang(function () use ($order_id, $order_number, $context, $billing_email_address) {
                pg_order_complete_receipt($order_id, $order_number, $context['receipt'], $billing_email_address, is_array($context['new_account']) ? $context['new_account'] : array());
            }, true);
        });
    }

    // The order_completed auto e-mail campaigns.
    if (!in_array('order_campaigns', $left_out, true)) {
        pg_order_complete_campaigns($contact_id, $order_id);
    }

    // The day each address's pre-orders come in, before the lines take the
    // stock: the buyer of the last piece in the shop does not wait for it.
    $preorder_days = pg_order_complete_preorder_days($order_id);

    // What each line does, and the reward points and contact groups the
    // lines collect. The lines' e-mails (gift cards, form answers, the
    // product's page) speak the receipt's language.
    $collected = pg_tr_in_language($customer_language, function () use ($order_id, $order_number, $context, $values, $order, $user_id, $contact_id, $billing_email_address, $gift_card_short) {
        $collected = pg_order_complete_lines($order_id, $context['lines'], $order + array(
            'total' => $values['total'],
            'order_number' => $order_number,
            'order_date' => $values['order_date'],
            'user_id' => $user_id,
            // On a site that does not say whether an address has an account
            // a guest's records name none (form_record_account.php).
            'record_user_id' => empty($context['new_account']['one_answer']) ? $user_id : 0,
            'contact_id' => $contact_id,
            'reference_code' => $context['reference_code'],
            'created_user_id' => $context['created_user_id'],
            'actor' => $context['actor'],
            'access_waits_payment' => !pg_order_nothing_owed($values, $gift_card_short),
            'product_campaigns' => !in_array('product_campaigns', (array) ($context['left_out'] ?? array()), true),
        ));

        // The tickets the lines made go out in a mail of their own, after the
        // order's confirmation: one signed link to the tickets page.
        pg_site_lang(function () use ($order_id, $order_number, $order, $billing_email_address, $collected) {
            pg_event_tickets_order_mail($order_id, $order_number, $billing_email_address, $order['billing_first_name'], $collected['tickets']);
        }, true);

        return $collected;
    });

    // Each recipient's ship and delivery dates, and the address book of an
    // account auto-registration created or found. After the lines: what they
    // took from the stock tells which address has goods on back order.
    pg_order_complete_ship_dates($order_id, $values['order_date'], $context['auto_registration'], $user_id, $preorder_days);

    $contact_groups = $collected['contact_groups'];

    // Private access for ever to the store's private folder; it waits when it
    // opens what a line keeps until the payment.
    if (!in_array('private_access', $left_out, true) && !pg_order_paid_access_store_folder_waits(pg_order_paid_access_held_lines($context['lines'], $collected['access_waits']))) {
        pg_order_complete_private_access($user_id);
    }

    // The payment may have arrived while the lines ran.
    if ($collected['access_waits'] !== array()) {
        pg_order_paid_access_open($order_id);
    }

    // The reward points, and the membership and e-mail of an order that
    // reaches the program's goal.
    $member_contact_id = pg_order_rights_contact_id($user_id, $contact_id);

    $rewarded = pg_tr_in_language($customer_language, function () use ($user_id, $member_contact_id, $collected, $order_number, $billing_email_address) {
        return pg_order_complete_rewards($user_id, $member_contact_id, $collected['reward_points'], $order_number, $billing_email_address);
    });

    if ($rewarded) {
        $contact_groups = pg_order_membership_group_join($member_contact_id, $contact_id, $contact_groups);
    }

    // The contact groups the lines and the rewards collected.
    pg_order_complete_contact_groups($contact_id, $contact_groups);

    // The customer completed an order: the order_abandoned campaigns of this
    // order and of the same customer are cancelled.
    if (!in_array('abandoned_campaigns', $left_out, true)) {
        pg_order_complete_abandoned_campaigns($order_id, $contact_id, $billing_email_address);
    }

    // Which touch of the left cart brought it back, if any.
    pg_cart_recovery_completed($order_id, $cart_started_at, $values['total']);

    // A market order's figures are in the currency it was charged in: the
    // log line and the notification name that currency, the visit counts
    // the total in base like every other visit.
    $charged = pg_order_charged_ready()
        ? db_item("SELECT charged_currency, charged_rate FROM orders WHERE id = '" . (int) $order_id . "'")
        : null;
    $charged = is_array($charged) ? $charged : array();

    // A request that began before the shop moved to another base currency
    // still counts in the old one; the order's rate is to the new.
    $moved = pg_base_move_old_request();

    // The visit that placed the order, when visitor tracking keeps one.
    pg_order_complete_visitor(
        $context['visitor_id'],
        pg_order_base_amount((int) round((float) $values['total']), $charged, ($moved === null) ? null : $moved['new']),
        array('city' => $order['billing_city'], 'state' => $order['billing_state'], 'zip_code' => $order['billing_zip_code'], 'country' => $order['billing_country']));

    // The purchase for the ad services the shop connected: only queued, the
    // general job sends it. Reads the rows the payment step kept, never the
    // visitor's cookies, so a payment service's message queues it the same.
    if (!in_array('ad_conversion', $left_out, true)) {
        pg_ad_conversion_order_completed($order_id, $values['total'], $order_number);
    }

    // A checkout that took the money: the sale and its payment wait for the
    // connected accounting service. An offline payment, or a part the gift
    // cards left unpaid, waits for Payment Received (pg_order_record_payment()).
    if ($paid_in_full) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync.php');
        pg_accounting_sync_order_paid($order_id);
    }

    // The receipt of what was taken now, after the answer is sent.
    pg_order_auto_receipt($order_id, true);

    // A page experiment whose goal is an order counts it for the variant the
    // buyer's pg_exp cookie holds; a payment service's own request has none.
    if (!in_array('experiment', $left_out, true) && function_exists('pg_experiment_goal')) {
        pg_experiment_goal('order');
    }

    // The activity log line and the new_order notification.
    if (!in_array('new_order', $left_out, true)) {
        pg_order_complete_announce(
            $order_id,
            $order_number,
            $values['total'],
            array('first_name' => $order['billing_first_name'], 'last_name' => $order['billing_last_name'], 'email_address' => $billing_email_address),
            ($charged !== array()) ? pg_order_money_symbol($charged) : null);
    }

    // Folder access the order sold and could give to no account. Only the
    // request that completed the order comes this far, so the bell tells it
    // once; a subscription's renewal repeats what its first order told, and a
    // line that waits for the payment is told when it opens.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

    $opened_lines = array_filter($context['lines'], function ($line) use ($collected) {
        return !in_array((int) $line['order_item_id'], $collected['access_waits'], true);
    });

    if (empty($context['renewal']) && pg_order_access_waits($user_id, $opened_lines)) {
        pg_order_access_notify($order_id, $order_number);
    }

    // What a receipt that reads the same for every address leaves out.
    if (!empty($context['new_account']['one_answer'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_opening.php');

        pg_tr_in_language($customer_language, function () use ($order_id, $order_number, $billing_email_address, $context) {
            pg_account_opening_order_mail($order_id, $order_number, $billing_email_address, $context['new_account']);
        });
    }

    // An order paid past a product's maximum for one customer is taken; staff
    // read it. A renewal counts, and is never held to it.
    if (empty($context['renewal'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');
        pg_customer_quantity_paid_notify($order_id, $order_number);
    }

    // A subscription the order kept no card for.
    if (empty($context['renewal'])) {
        pg_order_receipt_no_renewal_notify($order_id, $order_number);
    }

    return $order_number;
}

/**
 * Whether a completed order owes nothing: its payment arrived (paid_at), or
 * its total is 0 (free, discounted or covered by gift cards), whose paid_at
 * stays 0; never while its gift cards left a part unpaid. The values' own
 * total is asked, so a total nobody gave does not count as 0. Pure.
 *
 * @param array $values          pg_order_complete()'s column values
 * @param int   $gift_card_short minor units the gift cards left unpaid
 * @return bool
 */
function pg_order_nothing_owed(array $values, $gift_card_short)
{
    if ((int) $gift_card_short > 0) {
        return false;
    }

    return ((int) ($values['paid_at'] ?? 0) > 0)
        || (isset($values['total']) && ((int) round((float) $values['total']) <= 0));
}

/**
 * Runs each line's stage functions of a completed order, in line order:
 * stock and event spots, membership, folder access, gift cards, event
 * tickets, the
 * submitted forms the product creates or updates and their watcher, comments,
 * the e-mailed page and the product_ordered campaigns.
 *
 * @param int   $order_id
 * @param array $lines the order's lines joined to their products
 * @param array $order the order's variables (pg_order_line_variable_fields():
 *                     billing columns, total, order_number, order_date) and
 *                     user_id, contact_id, reference_code, created_user_id,
 *                     actor; record_user_id (default user_id) the account the
 *                     submitted forms are stored with; stock_source (default checkout) names the sale
 *                     on the stock moves, local_sale for a counter sale;
 *                     access_waits_payment (default false): the order still
 *                     owes something, so a product that opens its access
 *                     when the order is paid waits; product_campaigns
 *                     (default true): false starts no product_ordered campaign
 * @return array reward_points (summed over the lines), contact_groups (each
 *               line's product group and the membership group, once each),
 *               tickets (the event tickets the lines made), access_waits
 *               (ids of the lines whose access waits for the payment)
 */
function pg_order_complete_lines($order_id, array $lines, array $order)
{
    $order_id = (int) $order_id;

    // The lines keep the mark their products have now: whether they wait for
    // a proof is the sale's, whatever the product's switch says later.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
    pg_order_proof_mark_lines($order_id);
    pg_order_proof_notify_staff($order_id);

    $user_id = $order['user_id'];
    $contact_id = $order['contact_id'];
    $member_contact_id = pg_order_rights_contact_id($user_id, $contact_id);
    $actor = $order['actor'];

    // initialize array that will be used to store all of the contact groups that the contact should be added to
    $contact_groups = array();

    // intialize variable to keep track of the total reward points that products should give for this order
    $reward_points = 0;

    // The event tickets the lines made, for the tickets mail.
    $tickets = 0;

    // The location the order takes its units from, stored on the order (0
    // and nothing written when the site keeps no stock per location).
    $stock_location_id = pg_stock_order_location_save($order_id);
    $stock_ref = (string) ($order['order_number'] ?? $order_id);
    $preorder_today = pg_preorder_today();

    // The units the order held for its payment (includes/fn/stock_holds.php),
    // freed line by line as each line takes them.
    $stock_held = pg_stock_hold_order_held($order_id);

    // What each reservation line asked and what its date had left.
    $place_takes = array();

    // The lines whose access waits for the payment (pg_order_paid_access_open()).
    $access_waits = array();

    // The products whose product_ordered campaigns the order has started.
    $campaign_products = array();

    foreach ($lines as $product) {
        $quantity = $product['quantity'];
        $contact_group_id = $product['contact_group_id'];

        // A line sold while its product's pre-order runs keeps the date, so
        // the order page and receipts show the note of the sale, not of
        // today's product; read before the line takes stock.
        $preorder_date = pg_preorder_line_store($product['order_item_id'] ?? 0, $product['product_id'], $preorder_today);

        // Goods of a pre-order are not handed over with a counter sale.
        if (($preorder_date !== '') && ((string) ($order['type'] ?? '') === 'local')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');
            pg_counter_line_wait($product['order_item_id']);
        }

        // Stock and a calendar event's spots.
        pg_order_complete_line_stock($product, $actor, $stock_location_id, $stock_ref, (string) ($order['stock_source'] ?? 'checkout'));

        // With a piece in the shop the pre-order did not run above; the units
        // a counter sale fell short of wait for its day all the same.
        if (($preorder_date === '') && ((string) ($order['type'] ?? '') === 'local')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');
            $preorder_date = pg_counter_line_wait_short($product['order_item_id'], $preorder_today);
        }

        // The units the line took are no longer held: kept until the end of
        // the completion they were counted twice (off the stock and as held)
        // while the forms, e-mails and campaigns below ran, and another
        // checkout was refused units that were free.
        pg_stock_hold_taken($order_id, $stock_held, $product);

        $place_take = pg_order_complete_line_reservation($product, $contact_id, array('order_id' => $order_id, 'order_number' => $order['order_number'] ?? 0));

        if ($place_take !== null) {
            $place_takes[] = $place_take;
        }

        // A product that opens its access when the order is paid: its
        // membership days, folder and contact group wait while the order owes
        // something.
        $waits_payment = pg_order_paid_access_line_hold($product, !empty($order['access_waits_payment']));

        if ($waits_payment) {
            $access_waits[] = (int) $product['order_item_id'];
        }

        // The product's contact group, once for all the lines that name it.
        if (!($waits_payment && pg_order_paid_access_group_waits($product)) && !in_array($contact_group_id, $contact_groups)) {
            $contact_groups[] = $contact_group_id;
        }

        // Its gift cards are made at the payment
        // (includes/fn/order_gift_cards_paid.php).
        $product['gift_card_waits'] = $waits_payment;

        // A membership renewal adds the contact, and the others on its
        // member ID that it moved, to the membership contact group, when one
        // is selected.
        if (!$waits_payment && pg_order_complete_line_membership($product, $member_contact_id, $order['reference_code'])) {
            $contact_groups = pg_order_membership_group_join($member_contact_id, $contact_id, $contact_groups);
            pg_order_membership_others_join($member_contact_id);
        }

        // Private folder access and the send-to page; a line sold on
        // pre-order gets them when its product is out.
        if (!$waits_payment) {
            if (!pg_preorder_line_access_waits($preorder_date)) {
                pg_order_complete_line_folder_access($product, $user_id);
            }
        }

        // The reward points the line gives.
        $reward_points += pg_order_line_reward_points($product, ECOMMERCE_REWARD_PROGRAM == true);

        // Gift cards and their e-mails, worded for the customer: the order's
        // or the page's language, else the site's, not the panel's.
        pg_site_lang(function () use ($product, $order_id, $order, $actor) {
            pg_order_complete_line_gift_cards($product, $order_id, $order['created_user_id'], $actor);
        }, true);

        // The line's event tickets, one per unit, when the switch is on.
        $tickets += pg_event_tickets_complete_line($product, $order_id);

        // If this product creates/updates a submitted a form, adds a comment,
        // or emails a page, then prepare variable fields where variables can
        // be replaced with dynamic data from the order, and the product form
        // answers of each unit.
        $variable_fields = array();
        $answered_forms = array();
        $product_form_variable_fields = array();

        if (
            ($product['submit_form'])
            || ($product['add_comment'])
            || ($product['email_page'])
        ) {
            $variable_fields = pg_order_line_variable_fields($order, $quantity);
            $answered_forms = pg_order_line_product_form_fields($product['order_item_id']);
            $product_form_variable_fields = pg_order_product_forms_unanswered($answered_forms, (array) db_values(
                "SELECT name
                FROM form_fields
                WHERE (product_id = '" . (int) $product['product_id'] . "') AND (form_type = 'product') AND (name != '')
                ORDER BY sort_order ASC, id ASC"));
        }

        // Whether a submitted form was created or updated for each quantity
        // number, and which one, for the comments below.
        $forms = array();

        // If this product submits a form, then deal with that.
        if (
            ($product['submit_form'])
            && ($product['submit_form_custom_form_page_id'])
            &&
            (
                ($product['submit_form_create'])
                || ($product['submit_form_update'])
            )
        ) {
            // The user the line names as a watcher, so they are added to the form
            // and the page and get the submitter e-mail.
            $add_watcher_user = pg_order_line_watcher($product);

            $pretty_urls = check_if_pretty_urls_are_enabled($product['submit_form_custom_form_page_id']);

            // "One form per quantity" makes a form per unit, else one.
            if ($product['submit_form_quantity_type'] == 'One Form per Quantity') {
                $number_of_forms = $quantity;
            } else  {
                $number_of_forms = 1;
            }

            for ($quantity_number = 1; $quantity_number <= $number_of_forms; $quantity_number++) {

                // The unit's own product form, else the first unit's.
                $product_form_quantity_number = pg_order_product_form_number($quantity_number, $product_form_variable_fields);

                // Update the oldest submitted form that matches, when the
                // product updates one. It is looked for by the answers
                // given: an unanswered question would match a blank record.
                $answered_number = pg_order_product_form_number($quantity_number, $answered_forms);
                $submitted_form_id = pg_order_complete_line_form_update(
                    $product,
                    $variable_fields,
                    $answered_number ? $answered_forms[$answered_number] : null,
                    $order['created_user_id'],
                    $pretty_urls,
                    $product_form_quantity_number ? $product_form_variable_fields[$product_form_quantity_number] : null);

                if ($submitted_form_id) {
                    // Record lists and pages show the form, updated or new.
                    pg_page_cache_mark_dirty();

                    $forms[$quantity_number] = array(
                        'id' => $submitted_form_id,
                        'type' => 'updated');

                // Otherwise create a submitted form, its e-mails and
                // campaigns, when the product creates one; its origin comes
                // from the order row.
                } elseif ($product['submit_form_create']) {
                    $created_form_id = pg_order_complete_line_form_create(
                        $product,
                        array(
                            'id' => $order_id,
                            'order_number' => $order['order_number'] ?? '',
                            'user_id' => $order['record_user_id'] ?? $user_id,
                            'contact_id' => $contact_id,
                            'billing_email_address' => $order['billing_email_address']),
                        $variable_fields,
                        $product_form_quantity_number ? $product_form_variable_fields[$product_form_quantity_number] : null,
                        $add_watcher_user,
                        $pretty_urls,
                        $product_form_quantity_number);

                    if ($created_form_id) {
                        pg_page_cache_mark_dirty();

                        $submitted_form_id = $created_form_id;

                        $forms[$quantity_number] = array(
                            'id' => $submitted_form_id,
                            'type' => 'created');
                    }
                }

                // The watcher watches the unit's form on the add comment page.
                pg_order_complete_line_watcher($product, $add_watcher_user, $submitted_form_id);
            }
        }

        // The line's comments, its e-mailed page and its product_ordered
        // campaigns.
        pg_order_complete_line_comments($product, $variable_fields, $product_form_variable_fields, $forms);
        pg_site_lang(function () use ($product, $order, $variable_fields, $product_form_variable_fields, $forms) {
            pg_order_complete_line_email_page($product, $order['billing_email_address'], $variable_fields, $product_form_variable_fields, $forms);
        }, true);

        if (($order['product_campaigns'] ?? true) !== false) {
            pg_order_complete_line_campaigns($product, $contact_id, $order_id, $campaign_products);
        }
    }

    // Every line has taken its stock (a bundle's components inside its line,
    // pg_bundle_take_stock()): the units the order held for its payment are
    // freed in the same pass, after the takes, so no other checkout counts
    // them free while they are still in stock.
    pg_stock_hold_release($order_id);

    // A line that took fewer units than it asked while its product takes no
    // back orders (another order took the last ones while this one was
    // paid), or that reserved more places than its date had left: one bell
    // line for the order. So does a ticket kind sold past its most per date.
    pg_stock_oversold_warn($order_id, $actor, (string) ($order['order_number'] ?? ''), pg_order_complete_places_short($order_id, $lines, $place_takes));

    // A ticket kind or a pre-order that is full now, an offer that ended
    // with its last use: pages the page cache keeps say otherwise.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_sale.php');
    pg_page_cache_order_sold($order_id, $lines);

    return array('reward_points' => $reward_points, 'contact_groups' => $contact_groups, 'tickets' => $tickets, 'access_waits' => $access_waits);
}

/**
 * The addresses a receipt is copied to: the store's order address first,
 * then each product's receipt BCC address in line order, once per mailbox
 * (capitals aside), the ones validate_email_address() accepts. Pure.
 *
 * @param string   $store_address     ECOMMERCE_EMAIL_ADDRESS
 * @param string[] $product_addresses products.order_receipt_bcc_email_address of each line
 * @return string[]
 */
function pg_order_receipt_bcc_list($store_address, array $product_addresses)
{
    $addresses = array();

    // Keyed by the lowercase address: one mailbox typed in other capitals
    // on another product is still one copy.
    $seen = array();

    if ((string) $store_address !== '') {
        $addresses[] = (string) $store_address;
        $seen[strtolower((string) $store_address)] = true;
    }

    foreach ($product_addresses as $address) {
        $address = (string) $address;

        if (($address !== '') && !isset($seen[strtolower($address)]) && validate_email_address($address)) {
            $addresses[] = $address;
            $seen[strtolower($address)] = true;
        }
    }

    return $addresses;
}

/**
 * The order the classic order receipt draws: the one its e-mail is sent for
 * (get_page_content()'s order_id, which no session holds when the receipt is
 * mailed), else the order this visitor's session has just completed. Pure.
 *
 * @param array      $properties the receipt's properties: order_id
 * @param array|null $session    $_SESSION['ecommerce']: completed_order_id
 * @return int 0 when neither names one
 */
function pg_order_receipt_order_id($properties, $session)
{
    $order_id = (int) ($properties['order_id'] ?? 0);

    if ($order_id > 0) {
        return $order_id;
    }

    return max(0, (int) ($session['completed_order_id'] ?? 0));
}

/**
 * What a placed order tells of the arrival its recipient asked for. The
 * arrival_dates row is read as it is now, long after the order: one that is
 * disabled or past its End Date still names the choice, and of a deleted one
 * the day kept on the recipient (ship_tos.arrival_date) is left to tell.
 * Pure.
 *
 * @param string|null $day    ship_tos.arrival_date, Y-m-d
 * @param string|null $name   arrival_dates.name, null when the row is gone
 * @param mixed       $custom arrival_dates.custom: the buyer typed the day
 * @return array 'day'  the day to print, '' when the name is printed,
 *               'name' the name to print; both '' when nothing was asked for
 */
function pg_order_arrival_shown($day, $name, $custom)
{
    $day = substr((string) $day, 0, 10);
    $dated = ($day !== '') && ($day !== '0000-00-00');

    if (($name !== null) && !$custom) {
        return array('day' => '', 'name' => (string) $name);
    }

    return array('day' => $dated ? $day : '', 'name' => '');
}

/**
 * The recipients of a placed order with the arrival each asked for, as the
 * receipt and order view layouts read it: arrival_date_custom prints the
 * day, else arrival_date_name is printed.
 *
 * @param array $recipients with arrival_date, arrival_date_name, arrival_date_custom
 * @return array 'recipients' and 'any', whether one of them asked for an arrival
 */
function pg_order_arrival_recipients(array $recipients)
{
    $any = false;

    foreach ($recipients as $key => $recipient) {
        $shown = pg_order_arrival_shown($recipient['arrival_date'] ?? '', $recipient['arrival_date_name'] ?? null, $recipient['arrival_date_custom'] ?? 0);
        $recipients[$key]['arrival_date_custom'] = ($shown['day'] !== '');
        $recipients[$key]['arrival_date_name'] = $shown['name'];
        $any = $any || ($shown['day'] !== '') || ($shown['name'] !== '');
    }

    return array('recipients' => $recipients, 'any' => $any);
}

/**
 * The same for the classic pages and the receipt mail: "; Requested Arrival
 * Date: …", '' when nothing was asked for.
 *
 * @param string     $day             ship_tos.arrival_date
 * @param string|int $arrival_date_id ship_tos.arrival_date_id
 * @param bool       $plain           plain text, else escaped for HTML
 * @return string
 */
function pg_order_arrival_line($day, $arrival_date_id, $plain = false)
{
    $result = db_q("SELECT name, custom FROM arrival_dates WHERE id = ?", array((string) $arrival_date_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $shown = pg_order_arrival_shown($day, $row ? (string) $row['name'] : null, $row ? $row['custom'] : 0);
    $text = $shown['name'];

    if ($shown['day'] !== '') {
        $text = get_absolute_time(array('timestamp' => strtotime($shown['day']), 'type' => 'date', 'size' => 'long', 'format' => $plain ? 'plain_text' : 'html'));
    } elseif (!$plain) {
        $text = h($text);
    }

    if ($text === '') {
        return '';
    }

    return '; ' . ($plain ? lang('Requested Arrival Date') : h(lang('Requested Arrival Date'))) . ': ' . $text;
}

/**
 * A receipt's shipping description: the method's name, the requested
 * arrival date and the method's description, the empty ones left out, joined
 * by "; ". Pure.
 *
 * @param string[] $parts already escaped for HTML when the receipt is HTML
 * @return string
 */
function pg_order_receipt_shipping_line(array $parts)
{
    $kept = array();

    foreach ($parts as $part) {
        if (trim((string) $part) !== '') {
            $kept[] = (string) $part;
        }
    }

    return implode('; ', $kept);
}

/**
 * The receipt layout's HTML for an e-mail: the labels written for a phone
 * only (<span class="visible-xs-inline">Item:</span>), which the site's
 * stylesheet hides on a wider screen, are taken out, as no mail client loads
 * that stylesheet. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_order_receipt_email_labels_removed($html)
{
    return (string) preg_replace('~<span class="visible-xs-inline">[^<]*</span>\s*~', '', (string) $html);
}

/**
 * Whether a page still has its row, for what only asks: the activity log is
 * told nothing.
 *
 * @param mixed $page_id
 * @return bool
 */
function pg_order_mail_page_kept($page_id)
{
    return ((int) $page_id > 0) && ((int) db_value("SELECT COUNT(*) FROM page WHERE page_id = '" . (int) $page_id . "'") > 0);
}

/**
 * Whether the page an e-mail is drawn from still has its row. A deleted page
 * draws an empty body, so its e-mail would go out blank; the activity log
 * then names the e-mail that needs another page. A page in the Recycle Bin
 * keeps its content and is drawn.
 *
 * @param mixed  $page_id
 * @param string $email   what the e-mail is, as the log names it
 * @return bool
 */
function pg_order_mail_page_exists($page_id, $email)
{
    if (pg_order_mail_page_kept($page_id)) {
        return true;
    }

    log_activity(pg_log_lang(array('string' => 'The page of an e-mail ({var:1}) has been deleted, so the e-mail could not be drawn from it. Choose another page.', 'vars' => array($email))), 'UNKNOWN');

    return false;
}

/**
 * An order line whose gift card e-mail can be sent: one drawn from a page
 * that was deleted becomes plain text, or the recipient would get a blank
 * e-mail and never the card's code. The product's own plain text is taken
 * when it carries the code. A plain text e-mail whose body was left empty
 * gets the same built-in text: the mail queue sends no message without
 * content. Pure.
 *
 * @param array $line        gift_card_email_format, _body, _page_id
 * @param bool  $page_exists pg_order_mail_page_exists()
 * @return array the line
 */
function pg_order_gift_card_email_line(array $line, $page_exists)
{
    $body = trim((string) ($line['gift_card_email_body'] ?? ''));

    if ($line['gift_card_email_format'] == 'plain_text') {
        if ($body !== '') {
            return $line;
        }
    } else if ($page_exists) {
        return $line;
    }

    $line['gift_card_email_format'] = 'plain_text';

    if (strpos($body, '^^code^^') === false) {
        $line['gift_card_email_body'] = lang('Gift Card') . "\n\n"
            . lang('Your code') . ": ^^code^^\n"
            . lang('Amount') . ": ^^amount^^\n"
            . '[[' . lang('From') . ": ^^from_name^^]]\n\n"
            . '[[^^message^^]]';
    }

    return $line;
}

/**
 * An order receipt's stored e-mail subject, or $word when the shop wrote
 * none: an empty one, or one of the built-in texts, which an earlier view of
 * the checkout page stored in the language of its visitor. Pure.
 *
 * @param string|null $stored order_receipt_email_subject
 * @param string      $word   the built-in subject in the language of the mail
 * @param string[]    $known  the built-in subject in every language
 * @return string
 */
function pg_order_receipt_subject_pick($stored, $word, array $known)
{
    $text = trim((string) $stored);

    return (($text === '') || in_array($text, $known, true)) ? (string) $word : (string) $stored;
}

/**
 * An order receipt's e-mail subject with the built-in one worded in a
 * language; the subject the shop wrote is returned as it is stored.
 *
 * @param string|null $stored   order_receipt_email_subject
 * @param string      $language a language code
 * @return string
 */
function pg_order_receipt_subject_in($stored, $language)
{
    $word = pg_tr_hold_language($language, function () {
        return lang('Order Receipt #');
    });

    return pg_order_receipt_subject_pick($stored, $word, pg_lang_wordings('Order Receipt #'));
}

/**
 * The subject an order receipt is e-mailed with, before the order number, in
 * the language the request speaks (the order's, pg_order_complete()): the
 * site's translation of it, else the shop's own text or the built-in one.
 * Outside a translated page that is the site's source language, whatever the
 * panel's is.
 *
 * @param string|null $stored order_receipt_email_subject
 * @return string
 */
function pg_order_receipt_subject($stored)
{
    $subject = pg_order_receipt_subject_in($stored, pg_tr_source_language());
    $translated = (string) pg_tr_text($subject);

    // The space it may end with, before the order number, is no part of a
    // stored translation.
    if ($translated !== $subject) {
        return rtrim($translated) . substr($subject, strlen(rtrim($subject)));
    }

    return pg_order_receipt_subject_in($stored, pg_tr_active() ? pg_tr_language() : pg_tr_source_language());
}

/**
 * E-mails the receipt of a completed order: one copy to the customer with
 * the BCC addresses, or, for an order that opened an account, the customer's
 * copy on its own (it carries the set password link) and one copy to each
 * BCC address (pg_order_receipt_copies()). The BCC addresses come from the
 * order's lines. Queued, never sent in the request.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @param array      $receipt        the checkout page's receipt settings:
 *                                   email (1 = send), subject, format
 *                                   (plain_text or html), header, footer, page_id
 * @param string     $customer_email the billing e-mail address
 * @param array      $new_account    the account the order opened
 *                                   (email_address, user_id, ghost), whose
 *                                   link the customer's copy carries;
 *                                   array() for none; or
 *                                   pg_account_opening_order_entry()
 * @return void
 */
function pg_order_complete_receipt($order_id, $order_number, array $receipt, $customer_email, array $new_account = array())
{
    $order_id = (int) $order_id;
    $has_account = ((string) ($new_account['email_address'] ?? '') !== '');
    $one_answer = !empty($new_account['one_answer']);

    if (($order_id <= 0) || (($receipt['email'] ?? '') != 1)) {
        return;
    }

    $format = (string) ($receipt['format'] ?? '');
    $header = (string) ($receipt['header'] ?? '');
    $footer = (string) ($receipt['footer'] ?? '');
    $subject = pg_order_receipt_subject($receipt['subject'] ?? '');

    // A receipt whose page was deleted goes out as the plain-text receipt.
    if (($format != 'plain_text') && !pg_order_mail_page_exists($receipt['page_id'] ?? 0, $subject . $order_number)) {
        $format = 'plain_text';
    }

    // The plain-text receipt's header and footer read in the order's
    // language, like the subject and the HTML receipt.
    if (function_exists('pg_tr_text')) {
        $header = pg_tr_text($header);
        $footer = pg_tr_text($footer);
    }

    $product_addresses = array();
    $result = db_q(
        "SELECT products.order_receipt_bcc_email_address
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE order_items.order_id = ?" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC", array($order_id)) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $product_addresses[] = (string) ($row['order_receipt_bcc_email_address'] ?? '');
    }

    $bcc_email_addresses = pg_order_receipt_bcc_list(ECOMMERCE_EMAIL_ADDRESS, $product_addresses);

    // The customer's copy may carry the link that opens the order's
    // withdrawal page, so it goes to the customer alone.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
    $apart = $has_account || $one_answer || pg_withdrawal_online_on();

    foreach (pg_order_receipt_copies($customer_email, $bcc_email_addresses, $apart) as $receipt_copy) {
        pg_order_receipt_audience($receipt_copy['audience']);

        // The renderers name the account this completion opened, never one
        // a session holds.
        pg_order_receipt_new_account(($has_account || $one_answer) ? $new_account : array());

        // The receipt prints an order kept in another currency in it.
        $receipt_display = pg_order_display_begin((int) $order_id);

        $body = null;

        if ($format != 'plain_text') {
            require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_page_failed.php');

            $body = pg_mail_page_body($subject . $order_number, function () use ($receipt, $order_id, $one_answer, $receipt_copy) {
                // The order receipt page's HTML; a page built in the visual editor
                // draws the order with its order view widget, which is told the
                // order here (there is no ?order_id= in an e-mail).
                $body = get_page_content($receipt['page_id'] ?? '', $system_content = '', $extra_system_content = '', $mode = 'preview', $email = true,
                    array('email_sent' => true, 'order_id' => $order_id));

                // The receipt reads in the language the order was placed in.
                if (function_exists('pg_tr_email')) {
                    $body = pg_tr_email($body);
                }

                // No button to an order that no account can open.
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');

                return pg_order_mail_button_fitted($body, $order_id, $one_answer && ($receipt_copy['audience'] === 'customer'));
            });

            // A page that cannot be drawn: this copy and the next ones go out
            // as the plain-text receipt, as for a deleted page.
            if ($body === null) {
                $format = 'plain_text';
            }
        }

        if ($body === null) {
            $body = '';

            // A header starts the body, followed by a blank line.
            if ($header != '') {
                $body .= $header . "\n" . "\n";
            }

            include_once(PG_FUNCTIONS_DIR . '/get_order_receipt_in_plain_text.php');

            $body .= get_order_receipt_in_plain_text($order_id);

            // A footer ends the body, after a blank line.
            if ($footer != '') {
                $body .= "\n" . "\n" . $footer;
            }
        }

        pg_order_display_end($receipt_display);
        pg_order_receipt_audience('screen');
        pg_order_receipt_new_account(false);

        $sent = email(array(
            'to' => $receipt_copy['to'],
            'bcc' => $receipt_copy['bcc'],
            'from_name' => ORGANIZATION_NAME,
            'from_email_address' => EMAIL_ADDRESS,
            'subject' => $subject . $order_number,
            'format' => $format,
            'body' => $body,
            // The customer's copy may carry the set password link, which
            // must stay out of the failure log and the delivery-failed notice.
            'secret' => (($receipt_copy['audience'] === 'customer') && $has_account),
            // The checkout documents the customer accepted go with the
            // receipt as they were kept with the order.
            'attachments' => pg_legal_documents_attachments($order_id, $order_number),
            'source' => 'order:' . (int) $order_id,
            'queue' => true));

        if ($sent && $has_account && ($receipt_copy['audience'] === 'customer')) {
            pg_form_account_link_mailed(pg_set_password_link((int) $new_account['user_id']), $body);
        }
    }
}

/**
 * The date reached by counting transit days from $start, $start included:
 * $direction -1 walks back (a ship date from the arrival date), 1 walks
 * forward (a delivery date from the ship date). A Sunday or Saturday the
 * shipping method does not carry on, and an excluded date of the method,
 * is not counted. Returns the date on which day $days + 1 is counted. Pure.
 *
 * @param string   $start     Y-m-d
 * @param int      $days      transit days
 * @param int      $direction -1 or 1
 * @param bool     $sunday    transit on Sunday
 * @param bool     $saturday  transit on Saturday
 * @param string[] $excluded  Y-m-d dates the method does not carry on
 * @return string Y-m-d
 */
function pg_order_transit_date($start, $days, $direction, $sunday, $saturday, array $excluded)
{
    $step = ($direction < 0) ? '-1 day' : '+1 day';
    $date = '';
    $count = 0;

    while ($count <= $days) {
        $date = ($date === '') ? (string) $start : date('Y-m-d', strtotime($step, strtotime($date)));

        $day_name = date('l', strtotime($date));

        if (
            (($day_name != 'Sunday') || $sunday)
            && (($day_name != 'Saturday') || $saturday)
            && !in_array($date, $excluded)
        ) {
            $count++;
        }
    }

    return $date;
}

/**
 * Whether a shipping method ships on a date: its weekday is one of the
 * method's shipping days and the date is not excluded. Pure.
 *
 * @param array    $method   ship_mon … ship_sun
 * @param string   $date     Y-m-d
 * @param string[] $excluded Y-m-d dates the method does not carry on
 * @return bool
 */
function pg_shipping_method_ships_on(array $method, $date, array $excluded)
{
    return !empty($method['ship_' . strtolower(date('D', strtotime($date)))]) && !in_array($date, $excluded);
}

/**
 * The last day, up to the one counted back from a requested arrival date,
 * that the method ships on. The counted day stays when the shipping day
 * before it lies before the order's own day (a shipping cut-off let the
 * order in that late), or when the method has no shipping day. Pure.
 *
 * @param string   $ship_date  Y-m-d, pg_order_transit_date()
 * @param array    $method     ship_mon … ship_sun
 * @param string[] $excluded   Y-m-d dates the method does not carry on
 * @param string   $order_date Y-m-d
 * @return string Y-m-d
 */
function pg_order_ship_day_back($ship_date, array $method, array $excluded, $order_date)
{
    $date = (string) $ship_date;

    while (!pg_shipping_method_ships_on($method, $date, $excluded)) {
        $date = date('Y-m-d', strtotime('-1 day', strtotime($date)));

        if ($date < $order_date) {
            return (string) $ship_date;
        }
    }

    return $date;
}

/**
 * A ship date moved by a ship date adjustment (days, negative is earlier),
 * never before the order date. Pure.
 *
 * @param string $ship_date  Y-m-d
 * @param int    $adjustment days
 * @param string $order_date Y-m-d
 * @return string Y-m-d
 */
function pg_order_ship_date_adjusted($ship_date, $adjustment, $order_date)
{
    $adjustment = (int) $adjustment;

    if ($adjustment == 0) {
        return $ship_date;
    }

    $ship_date = date('Y-m-d', strtotime((($adjustment < 0) ? $adjustment : '+' . $adjustment) . ' day', strtotime($ship_date)));

    return ($ship_date < $order_date) ? $order_date : $ship_date;
}

/**
 * Whether a shipping method says nothing about how long it takes: no
 * handling time and no transit time, the recipient's country included. Its
 * columns hold 0 for an empty box and for a typed 0 alike, so a method that
 * ships the same day is known by its own End of Day Time (00:00:00 when none
 * was typed) or by the location it is collected at. Pure.
 *
 * @param array $method       handle_days, end_of_day, stock_location_id
 * @param int   $transit_days base transit time plus the country's days
 * @return bool
 */
function pg_order_method_knows_no_time(array $method, $transit_days)
{
    return ((int) ($method['handle_days'] ?? 0) === 0)
        && ((int) $transit_days === 0)
        && in_array((string) ($method['end_of_day'] ?? ''), array('', '00:00:00'), true)
        && ((int) ($method['stock_location_id'] ?? 0) === 0);
}

/**
 * pg_preorder_address_days() of every address of an order being placed.
 *
 * @param int $order_id its lines have not taken stock yet
 * @return array ship_tos.id => first, last
 */
function pg_order_complete_preorder_days($order_id)
{
    $days = array();

    if (!ECOMMERCE_SHIPPING || ((int) $order_id <= 0)) {
        return $days;
    }

    foreach ((array) db_items("SELECT id FROM ship_tos WHERE order_id = '" . (int) $order_id . "'") as $ship_to) {
        $days[(int) $ship_to['id']] = pg_preorder_address_days($ship_to['id']);
    }

    return $days;
}

/**
 * Writes each recipient's ship and estimated delivery dates, and, for an
 * order whose customer auto-registration created ('new') or found
 * ('existing') an account, adds the recipients to that account's address
 * book (an existing account only gains a name it does not have, so one
 * customer never overwrites another's book). A recipient whose ship date
 * cannot be worked out keeps its dates and goes on to the next. A method
 * that knows no time gives no estimate: without a requested arrival date the
 * delivery date stays empty, and the ship date too unless a product's
 * preparation time gives one. An address with goods on back order gets
 * neither date, unless the customer asked for a day.
 *
 * @param int    $order_id
 * @param int    $order_date        unix time the order was placed
 * @param string $auto_registration '', 'new' or 'existing'
 * @param int    $user_id           the account auto-registration used
 * @param array  $preorder_days     pg_order_complete_preorder_days(), read
 *                                  before the lines took their stock
 * @return void
 */
function pg_order_complete_ship_dates($order_id, $order_date, $auto_registration, $user_id, array $preorder_days)
{
    $order_id = (int) $order_id;

    if (!ECOMMERCE_SHIPPING || ($order_id <= 0)) {
        return;
    }

    // The excluded transit dates of every shipping method, read once.
    $excluded_transit_dates = array();

    foreach (db_items("SELECT shipping_method_id, date FROM excluded_transit_dates") as $excluded_transit_date_item) {
        $excluded_transit_dates[$excluded_transit_date_item['shipping_method_id']][] = $excluded_transit_date_item['date'];
    }

    $ship_tos = db_items(
        "SELECT
            ship_tos.id,
            ship_tos.ship_to_name,
            ship_tos.salutation,
            ship_tos.first_name,
            ship_tos.last_name,
            ship_tos.company,
            ship_tos.address_1,
            ship_tos.address_2,
            ship_tos.city,
            ship_tos.state,
            ship_tos.zip_code,
            ship_tos.country,
            ship_tos.address_type,
            ship_tos.phone_number,
            ship_tos.arrival_date,
            shipping_methods.id AS shipping_method_id,
            shipping_methods.handle_days,
            shipping_methods.end_of_day,
            " . (pg_schema_has('shipping_methods', 'stock_location_id') ? "shipping_methods.stock_location_id" : "0 AS stock_location_id") . ",
            shipping_methods.base_transit_days,
            shipping_methods.adjust_transit,
            shipping_methods.transit_on_sunday,
            shipping_methods.transit_on_saturday,
            shipping_methods.ship_mon,
            shipping_methods.ship_tue,
            shipping_methods.ship_wed,
            shipping_methods.ship_thu,
            shipping_methods.ship_fri,
            shipping_methods.ship_sat,
            shipping_methods.ship_sun,
            countries.id AS country_id,
            countries.transit_adjustment_days
        FROM ship_tos
        LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
        LEFT JOIN countries ON ship_tos.country = countries.code
        WHERE ship_tos.order_id = '" . $order_id . "'");

    // The name of the account auto-registration created or found. Read by the
    // account: a payment service's request has no signed-in customer.
    $account_name = in_array($auto_registration, array('new', 'existing'), true)
        ? db_item(
            "SELECT contacts.first_name, contacts.last_name
            FROM user
            INNER JOIN contacts ON contacts.id = user.user_contact
            WHERE user.user_id = '" . (int) $user_id . "'
            LIMIT 1")
        : null;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
    $back_orders = pg_pack_back_order_addresses(array_column($ship_tos, 'id'));

    foreach ($ship_tos as $ship_to) {
        // The address book comes before the dates, because the dates below
        // skip to the next recipient when no ship date can be worked out.
        // A present sent to somebody else is not the account's own address.
        if (
            (
                $auto_registration == 'new'
                or (
                    $auto_registration == 'existing'
                    and !pg_account_saved_address((int) $user_id, (string) $ship_to['ship_to_name'])
                )
            )
            and !pg_address_book_own_left($ship_to['ship_to_name'], $ship_to, null, $account_name)
        ) {
            db(
                "INSERT INTO address_book (
                    user,
                    ship_to_name,
                    salutation,
                    first_name,
                    last_name,
                    company,
                    address_1,
                    address_2,
                    city,
                    state,
                    zip_code,
                    country,
                    address_type,
                    phone_number)
                VALUES (
                    '" . e($user_id) . "',
                    '" . e($ship_to['ship_to_name']) . "',
                    '" . e($ship_to['salutation']) . "',
                    '" . e($ship_to['first_name']) . "',
                    '" . e($ship_to['last_name']) . "',
                    '" . e($ship_to['company']) . "',
                    '" . e($ship_to['address_1']) . "',
                    '" . e($ship_to['address_2']) . "',
                    '" . e($ship_to['city']) . "',
                    '" . e($ship_to['state']) . "',
                    '" . e($ship_to['zip_code']) . "',
                    '" . e($ship_to['country']) . "',
                    '" . e($ship_to['address_type']) . "',
                    '" . e($ship_to['phone_number']) . "')");
        }

        $method_excluded = $excluded_transit_dates[$ship_to['shipping_method_id']] ?? array();
        $transit_days = (int) $ship_to['base_transit_days'];

        // Transit days to the recipient's country, when the method adds them.
        if (($ship_to['adjust_transit'] == 1) && ($ship_to['country_id'] != '')) {
            $transit_days += (int) $ship_to['transit_adjustment_days'];
        }

        $ship_date = '';
        $complete_date = '';
        $knows_no_time = pg_order_method_knows_no_time($ship_to, $transit_days);

        // Arrival at once: the ship date follows from the longest
        // preparation time of the recipient's products.
        if ($ship_to['arrival_date'] == '0000-00-00') {
            $preparation_time = db(
                "SELECT MAX(products.preparation_time)
                FROM order_items
                LEFT JOIN products ON order_items.product_id = products.id
                WHERE order_items.ship_to_id = '" . e($ship_to['id']) . "'");

            // The address ships from the day its first goods are there, and
            // the delivery is over when its last pre-order has come.
            $waits = $preorder_days[(int) $ship_to['id']] ?? array('first' => '', 'last' => '');

            // Goods on back order have no day yet, so the address has none.
            if (isset($back_orders[(int) $ship_to['id']])) {
                continue;
            }

            // Nobody said how long anything takes: neither date is stored.
            if ($knows_no_time && ((int) $preparation_time === 0) && ($waits['first'] === '')) {
                continue;
            }

            require_once(PG_FUNCTIONS_DIR . '/shipping.php');

            $response = get_ship_date(array(
                'preparation_time' => $preparation_time,
                'shipping_method' => array('id' => $ship_to['shipping_method_id']),
                'from' => $waits['first']));

            if ($response['status'] == 'error') {
                continue;
            }

            $ship_date = $response['ship_date'];
            $complete_date = $ship_date;

            if ($waits['last'] !== $waits['first']) {
                $complete_date = get_ship_date(array(
                    'preparation_time' => $preparation_time,
                    'shipping_method' => array('id' => $ship_to['shipping_method_id']),
                    'from' => $waits['last']))['ship_date'] ?? $ship_date;
            }

        // A requested arrival date: work back from it by the transit time,
        // to a day the method ships on.
        } else if ($ship_to['shipping_method_id'] != '') {
            $ship_date = pg_order_transit_date($ship_to['arrival_date'], $transit_days, -1, ($ship_to['transit_on_sunday'] == 1), ($ship_to['transit_on_saturday'] == 1), $method_excluded);
            $ship_date = pg_order_ship_day_back($ship_date, $ship_to, $method_excluded, date('Y-m-d', (int) $order_date));

            // A ship date adjustment for the zip code prefix and method applies
            // when the requested date is an active arrival date of the store.
            if (
                db_value(
                    "SELECT COUNT(*)
                    FROM arrival_dates
                    WHERE
                        (status = 'enabled')
                        AND (start_date <= CURRENT_DATE())
                        AND (concat(end_date, ' " . ECOMMERCE_END_OF_DAY_TIME . "') > NOW())
                        AND (arrival_date = '" . e($ship_to['arrival_date']) . "')")
                > 0
            ) {
                $adjustment = db_value(
                    "SELECT adjustment
                    FROM ship_date_adjustments
                    WHERE
                        (zip_code_prefix = '" . escape(mb_substr($ship_to['zip_code'], 0, 3)) . "')
                        AND (shipping_method_id = '" . e($ship_to['shipping_method_id']) . "')");

                if ($adjustment) {
                    $ship_date = pg_order_ship_date_adjusted($ship_date, $adjustment, date('Y-m-d', (int) $order_date));
                }
            }
        }

        // Arrival at once with a known method: the delivery date is the day the
        // last goods ship plus the transit time, none when no time on the way is known.
        // Otherwise it is the requested date.
        if ($ship_to['arrival_date'] == '0000-00-00' and $ship_to['shipping_method_id'] and !$knows_no_time) {
            $delivery_date = pg_order_transit_date($complete_date, $transit_days, 1, ($ship_to['transit_on_sunday'] == 1), ($ship_to['transit_on_saturday'] == 1), $method_excluded);
        } else {
            $delivery_date = $ship_to['arrival_date'];
        }

        db_q("UPDATE ship_tos SET ship_date = ?, delivery_date = ? WHERE id = ?",
            array((string) $ship_date, (string) $delivery_date, (int) $ship_to['id']));
    }
}

/**
 * The end date of a membership or a folder access bought now: days x
 * quantity added to the current end when it is still ahead, else to today.
 * An empty end (none yet) counts as past. Pure.
 *
 * @param string $end      Y-m-d or ''
 * @param int    $days     days one unit gives
 * @param int    $quantity units bought
 * @param string $today    Y-m-d
 * @return string Y-m-d
 */
function pg_order_extended_until($end, $days, $quantity, $today)
{
    $from = ((string) $end <= (string) $today) ? $today : $end;

    // Counted in calendar days: a day the clocks go back has 25 hours, so
    // whole 86400-second days from midnight would end on the day before.
    // Three million days reach past the year 9999 from any date.
    $until = strtotime('+' . min((int) $days * (int) $quantity, 3000000) . ' day', strtotime($from));

    // A DATE column ends with the year 9999: a later end was stored as
    // 0000-00-00, an access no refund could take back. Its last day is no end
    // either: it marks a deleted note's author (PG_FILE_AUTHOR_KEPT).
    return (($until === false) || ((int) date('Y', $until) > 9999)) ? '9999-12-30' : min(date('Y-m-d', $until), '9999-12-30');
}

/**
 * Whether a folder's rights are not an order's to give or take: a deleted
 * note or conversation left it behind, and only who may open its files
 * changes them (pg_folders_right_refused_ids()).
 *
 * @param int $folder
 * @return bool
 */
function pg_order_folder_access_closed($folder)
{
    return pg_folders_right_refused_ids(array((int) $folder), array('id' => 0)) !== array();
}

/**
 * Whether a folder access purchase writes the user's access row: not over
 * edit rights (2), nor over a private access that never ends. Pure.
 *
 * @param string $rights          aclfolder_rights, '' for no row
 * @param string $expiration_date the row's expiration date, '' for no row
 * @return bool
 */
function pg_order_folder_access_extends($rights, $expiration_date)
{
    return ($rights != 2) && (($rights != 1) || ($expiration_date != '0000-00-00'));
}

/**
 * The end a new purchase adds its days to: the row's own only while the row
 * gives private access (1). A row whose access was taken away (rights 0,
 * a recurring profile that ended) keeps its old date, and days counted from
 * it gave back what was taken. Pure.
 *
 * @param string $rights          aclfolder_rights, '' for no row
 * @param string $expiration_date the row's expiration date, '' for no row
 * @return string
 */
function pg_order_folder_access_running_end($rights, $expiration_date)
{
    return ((string) $rights === '1') ? (string) $expiration_date : '';
}

/**
 * Takes an order line's quantity off its product's stock, when the product
 * tracks stock and has some, marks it out of stock when this sale emptied it
 * (once: notification and page cache), and announces the change
 * (pg_product_stock_changed(): updated_since stamp, inventory.changed,
 * stock.low on the crossing, the marketplace queue).
 *
 * What the line took and the stock it found come from the write itself
 * (pg_stock_order_take()): the line was read before the payment, and a sale
 * or restock made meanwhile, also in the same moment, is not counted from
 * the old level. With stock per location the units come off the order's
 * location only; the total and the out-of-stock flag follow from the rows.
 *
 * @param array  $line       an order line joined to its product: order_item_id,
 *                           product_id, product_name, short_description,
 *                           quantity
 * @param string $actor      user name on the out-of-stock notification
 * @param int    $location_id the order's location, 0 without locations
 * @param string $ref        the order number, kept on the stock move
 * @param string $source     checkout, or local_sale for a counter sale: the
 *                           source the stock move and the announcement carry
 * @return void
 */
function pg_order_complete_line_stock(array $line, $actor, $location_id = 0, $ref = '', $source = 'checkout')
{
    $product_id = $line['product_id'];

    // A bundle takes its components' stock and keeps the contents it was
    // sold with (includes/fn/bundles.php); its own cached stock follows from
    // the refresh the components' announcements run.
    if (pg_bundle_sale_takes_components($product_id, $line['order_item_id'] ?? 0, pg_bundle_ids_among(array($product_id)))) {
        pg_bundle_take_stock($line['order_item_id'], $product_id, $line['quantity'], $source, $location_id);
        return;
    }

    $take = pg_stock_order_take($product_id, $line['quantity'], $location_id, $source, $ref);

    // The line keeps what its sale took (stock_taken), so a cancel puts back
    // only that. An untracked product took nothing and records 0, so a
    // cancel after tracking is switched on puts nothing back; NULL is left
    // for lines from before the column.
    pg_stock_taken_record('order_items', (int) ($line['order_item_id'] ?? 0), $take['taken']);

    if ($take['taken'] === 0) {
        return;
    }

    // Out of stock from the stock left after this line, not from the stock
    // read before: the column is unsigned and the session sql_mode is not
    // strict, so a sale through the stock leaves 0. The out_of_stock guard
    // makes the flag and the warning happen once per product.
    db_q(
        "UPDATE products SET
            out_of_stock = '1',
            out_of_stock_timestamp = UNIX_TIMESTAMP()
        WHERE
            (id = ?)
            AND (inventory_quantity <= 0)
            AND (out_of_stock != '1')",
        array((string) $product_id)) or output_error('Query failed.');

    if (mysqli_affected_rows(db::$con) > 0) {
        // The product shows as sold out from now on: every page the page
        // cache keeps is made old once the order is through.
        if (function_exists('pg_page_cache_mark_dirty')) {
            pg_page_cache_mark_dirty();
        }

        create_notification(array('action'=>'out_stock', 'type'=>'warning', 'title'=>pg_product_pair_name($line['product_name'], $line['short_description']), 'product_id'=>$product_id, 'user'=>$actor));
    }

    // Queued, not sent: a completion never waits on somebody else's server.
    // The stock left is read back, because the decrement happened in the
    // UPDATE.
    pg_product_stock_changed(
        $product_id,
        $take['before'],
        null,
        $source,
        $take['location']);
}

/**
 * The places an order reserved beyond what its dates had left, else the
 * ticket kinds it took past their most per date. A most per date binds also
 * where the event does not limit its places, so it is asked for every
 * reservation, not only for those that took places.
 *
 * @param int   $order_id
 * @param array $lines       the completion's lines, with calendar_event_id and reservations
 * @param array $place_takes pg_order_complete_line_reservation() of the lines
 * @return array asked, had: 0 and 0 for none
 */
function pg_order_complete_places_short($order_id, array $lines, array $place_takes)
{
    $short = pg_reservation_spots_short($place_takes);
    $reserved = array_filter($lines, function ($line) {
        return ((int) ($line['calendar_event_id'] ?? 0) > 0) && ((int) ($line['reservations'] ?? 0) === 1);
    });

    if (!$reserved || ($short['asked'] > 0)) {
        return $short;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    return pg_event_kinds_short($order_id);
}

/**
 * For an order line that reserves a calendar event (calendars on,
 * reservations still on for the event): takes the quantity off the event's
 * remaining spots while the event still limits them (a first reservation
 * starts the count from the initial spots), creates the event's reserved
 * auto e-mail campaigns for the contact and announces
 * calendar_event.reserved.
 *
 * @param array $line       calendar_event_id, recurrence_number, reservations,
 *                          limit_reservations, number_of_initial_spots,
 *                          quantity, order_item_id, product_id
 * @param int   $contact_id
 * @param array $order      order_id, order_number
 * @return array|null for an event that limits its places: event id, date,
 *                    places asked, places the date had left before the line
 *                    (pg_reservation_spots_short()); null otherwise
 */
function pg_order_complete_line_reservation(array $line, $contact_id, array $order = array())
{
    $calendar_event_id = $line['calendar_event_id'];
    $recurrence_number = $line['recurrence_number'];
    $quantity = $line['quantity'];

    if ((CALENDARS != TRUE) || ($calendar_event_id == '') || ($line['reservations'] != 1)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    $take = null;
    $line['piece_places'] = pg_event_ticket_piece_places($calendar_event_id, $line['product_id'] ?? 0);

    // The places are taken under the date's lock, never below 0: the date
    // may have sold out while the order waited for its payment. The line
    // keeps the places it got (pg_reservation_spots_write()). A piece takes
    // the places of its kind.
    if ($line['limit_reservations'] == 1) {
        $places = (int) $quantity * $line['piece_places'];
        pg_reservation_spots_write($calendar_event_id, $recurrence_number, 'take', $places, (int) $line['number_of_initial_spots'], $had, (int) ($line['order_item_id'] ?? 0), 0, $line['piece_places']);

        if ($had !== null) {
            $take = array((int) $calendar_event_id, (int) $recurrence_number, $places, $had);
        }
    }

    create_auto_email_campaigns(array(
        'action' => 'calendar_event_reserved',
        'action_item_id' => $calendar_event_id,
        'calendar_event_recurrence_number' => $recurrence_number,
        'contact_id' => $contact_id));

    $reserved = pg_calendar_event_reserved($calendar_event_id, $recurrence_number);

    pg_announce('calendar_event.reserved', pg_order_reservation_event($line, $contact_id, $order, is_array($reserved) ? (string) $reserved['start_date_and_time'] : '',
        is_array($reserved) ? date('Y-m-d H:i:s', pg_calendar_event_base_time($reserved, 'calendar_event_end_time')) : ''));

    return $take;
}

/**
 * What calendar_event.reserved carries for an order line that reserved an
 * event: the event's id as id, the repeat, the pieces and the places they
 * take (a group ticket is one piece and several places), the order and
 * start_at and end_at, the reserved repeat's start and end (ISO UTC, null
 * when unknown). Pure but for the site's zone the two are written in.
 *
 * @param array  $line       calendar_event_id, recurrence_number, quantity,
 *                           order_item_id, piece_places (1 when left out)
 * @param int    $contact_id
 * @param array  $order      order_id, order_number
 * @param string $start      the repeat's start, Y-m-d H:i:s in the site's
 *                           zone (get_calendar_event()), '' for none
 * @param string $end        its end (pg_calendar_event_base_time()), the same way
 * @return array
 */
function pg_order_reservation_event(array $line, $contact_id, array $order, $start = '', $end = '')
{
    $start_at = ((string) $start !== '') ? strtotime((string) $start) : false;
    $end_at = ((string) $end !== '') ? strtotime((string) $end) : false;

    return array(
        'id'                => (int) $line['calendar_event_id'],
        'recurrence_number' => (int) ($line['recurrence_number'] ?? 0),
        'quantity'          => (int) ($line['quantity'] ?? 0),
        'places'            => (int) ($line['quantity'] ?? 0) * max(0, (int) ($line['piece_places'] ?? 1)),
        'order_item_id'     => (int) ($line['order_item_id'] ?? 0),
        'order_id'          => (int) ($order['order_id'] ?? 0),
        'order_number'      => (int) ($order['order_number'] ?? 0),
        'contact_id'        => ((int) $contact_id > 0) ? (int) $contact_id : null,
        'start_at'          => ($start_at !== false) ? gmdate('Y-m-d\TH:i:s\Z', $start_at) : null,
        'end_at'            => ($end_at !== false) ? gmdate('Y-m-d\TH:i:s\Z', $end_at) : null,
    );
}

/**
 * The lock under which an order reads and writes a person's folder access or
 * a membership. Pure when $database is given.
 *
 * @param string     $what     'folder' or 'member'
 * @param int|string $whose    the account, or the member id
 * @param string     $database null for this site's
 * @return string at most 64 characters, as MySQL takes them
 */
function pg_order_access_lock_name($what, $whose, $database = null)
{
    if ($database === null) {
        $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : '';
    }

    return 'pg_access_' . md5($database . ' ' . $what . ' ' . mb_strtolower(trim((string) $whose), 'UTF-8'));
}

/**
 * Runs what reads the end of a person's access and writes another one, after
 * those of the person's other orders that do so at this moment, so that each
 * counts from what the other left. $work waits for no other lock by name.
 * With the lock still busy after 5 seconds it runs anyway.
 *
 * @param string     $what  as pg_order_access_lock_name()
 * @param int|string $whose
 * @param callable   $work
 * @return mixed what $work returns
 */
function pg_order_access_in_turn($what, $whose, $work)
{
    $lock = pg_order_access_lock_name($what, $whose);
    $locked = ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") === 1);

    try {
        return call_user_func($work);
    } finally {
        if ($locked) {
            db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
        }
    }
}

/**
 * For a membership renewal line: gives the contact a member id (the order's
 * reference code) when it has none, and moves the membership's expiration
 * date on by the line's days x quantity (pg_order_extended_until()) for
 * every contact with that member id.
 *
 * @param array  $line           membership_renewal (days), quantity
 * @param int    $contact_id
 * @param string $reference_code the order's reference code
 * @return bool true when the line renewed a membership
 */
function pg_order_complete_line_membership(array $line, $contact_id, $reference_code)
{
    // A counter sale to a walk-in has no contact to make a member.
    if (!$line['membership_renewal'] || ((int) $contact_id <= 0)) {
        return false;
    }

    $member_id = trim((string) db_value("SELECT member_id FROM contacts WHERE id = '" . (int) $contact_id . "'"));

    return pg_order_access_in_turn('member', ($member_id !== '') ? $member_id : 'contact ' . (int) $contact_id, function () use ($line, $contact_id, $reference_code) {
        return pg_order_complete_line_membership_in_turn($line, $contact_id, $reference_code);
    });
}

// pg_order_complete_line_membership()'s work, for a line that renews.
function pg_order_complete_line_membership_in_turn(array $line, $contact_id, $reference_code)
{
    $result = db_q("SELECT member_id, expiration_date FROM contacts WHERE id = ?", array((string) $contact_id)) or output_error('Query failed');
    $row = mysqli_fetch_assoc($result);
    $member_id = $row['member_id'];

    if (!$member_id) {
        $member_id = $reference_code;
        $audit_before = pg_audit_fetch('contacts', (int) $contact_id);
        db_q("UPDATE contacts SET member_id = ? WHERE id = ?", array((string) $member_id, (string) $contact_id)) or output_error('Query failed');
        pg_audit_site_record('update', 'contacts', (int) $contact_id, $audit_before);
    }

    // The member id the contact had before this order: one taken from the
    // reference code just now is a first membership, never a lifetime one.
    $new_expiration_date = pg_order_membership_renewal_until($row['member_id'], $row['expiration_date'], $line['membership_renewal'], $line['quantity'], date('Y-m-d'));

    $audit_members = pg_audit_fetch_by('contacts', 'member_id', $member_id);
    $others = pg_order_membership_others_sql($new_expiration_date);
    db_q("UPDATE contacts SET expiration_date = ? WHERE member_id = ? AND (id = ?" . $others['sql'] . ")",
        array_merge(array((string) $new_expiration_date, (string) $member_id, (string) $contact_id), $others['params'])) or output_error('Query failed');
    pg_audit_site_record_many('update', 'contacts', $audit_members);

    return true;
}

/**
 * For a line that grants private access: writes the user's access row for
 * the product's folder (pg_order_folder_access_extends() decides; a limited
 * access ends days x quantity on, pg_order_extended_until()), and sets the
 * product's send-to page as the user's home page.
 *
 * @param array $line    grant_private_access, private_folder, private_days,
 *                       send_to_page, quantity
 * @param int   $user_id
 * @return void
 */
function pg_order_complete_line_folder_access(array $line, $user_id)
{
    $user_id = (int) $user_id;

    // A counter sale to a walk-in or to a contact without an account has
    // nobody to grant the access to (pg_order_rights_user_id()).
    if (!$line['grant_private_access'] || ($user_id <= 0)) {
        return;
    }

    pg_order_access_in_turn('folder', $user_id, function () use ($line, $user_id) {
        pg_order_complete_line_folder_access_in_turn($line, $user_id);
    });
}

// pg_order_complete_line_folder_access()'s work, for a line that grants.
function pg_order_complete_line_folder_access_in_turn(array $line, $user_id)
{
    $private_folder = (int) $line['private_folder'];

    $row = db_item(
        "SELECT
            aclfolder_rights AS rights,
            expiration_date
        FROM aclfolder
        WHERE
            (aclfolder_user = '$user_id')
            AND (aclfolder_folder = '$private_folder')");

    // A first purchase finds no access row yet.
    $rights = $row['rights'] ?? '';
    $expiration_date = $row['expiration_date'] ?? '';

    // A product that only sets the start page names no folder: a row for
    // folder 0 opened nothing and listed the buyer under My Private Users.
    if (($private_folder > 0) && pg_order_folder_access_extends($rights, $expiration_date) && !pg_order_folder_access_closed($private_folder)) {
        $new_expiration_date = $line['private_days'] ? pg_order_extended_until(pg_order_folder_access_running_end($rights, $expiration_date), $line['private_days'], $line['quantity'], date('Y-m-d')) : '';

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_right_write.php');
        pg_folder_right_write($user_id, $private_folder, 1, $new_expiration_date) or output_error('Query failed.');
    }

    if ($line['send_to_page']) {
        db_q("UPDATE user SET user_home = ? WHERE user_id = ?", array((string) $line['send_to_page'], (string) $user_id)) or output_error('Query failed');
    }
}

/**
 * What taking back an order line's folder access does to the buyer's access
 * row: a limited access (private_days > 0) loses days x quantity from its
 * end and goes when that end is past; an access that never ends goes. A row
 * with edit rights, or one that never ends after a limited purchase, was not
 * written by the purchase (pg_order_folder_access_extends()) and stays. The
 * row carries no order, so a grant staff added on the same folder goes with
 * it. Pure.
 *
 * @param string $rights          aclfolder_rights, '' for no row
 * @param string $expiration_date the row's expiration date, '' for no row
 * @param int    $private_days    the product's days, 0 for access that never ends
 * @param int    $quantity        the units taken back
 * @param string $today           Y-m-d
 * @return array action ('keep', 'delete' or 'update'), expiration_date (for update)
 */
function pg_order_folder_access_revoked($rights, $expiration_date, $private_days, $quantity, $today)
{
    $keep = array('action' => 'keep', 'expiration_date' => '');

    if (((string) $rights !== '1') || ((int) $quantity <= 0)) {
        return $keep;
    }

    if ((int) $private_days <= 0) {
        return array('action' => 'delete', 'expiration_date' => '');
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $expiration_date) || ($expiration_date === '0000-00-00')) {
        return $keep;
    }

    // Calendar days, as pg_order_extended_until() added them.
    $end = date('Y-m-d', strtotime('-' . ((int) $private_days * (int) $quantity) . ' day', strtotime($expiration_date)));

    if ($end < (string) $today) {
        return array('action' => 'delete', 'expiration_date' => '');
    }

    return array('action' => 'update', 'expiration_date' => $end);
}

/**
 * An order's lines that grant private access, with the units each still
 * holds: the line's quantity less what refunded returns gave back. Lines
 * saved for later are left out, and so are those sold on pre-order that have
 * not opened yet (pg_preorder_files_open()): they gave nothing so far. Goods
 * sent again gave nothing either, nor did a counter sale to a contact that had
 * no account then (pg_order_lines_given()).
 *
 * @param int $order_id
 * @return array rows: order_item_id, quantity (still held), grant_private_access,
 *               private_folder, private_days, send_to_page, profile_ended
 *               (its recurring profile ended and took the access back),
 *               given_user_id (pg_order_lines_by_account() reads it)
 */
function pg_order_folder_access_lines($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_orders.php');
    $order_id = (int) $order_id;

    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.quantity,
            products.grant_private_access,
            products.private_folder,
            products.private_days,
            products.send_to_page,
            " . (pg_preorder_access_ready() ? 'order_items.access_from' : 'NULL') . " AS access_from,
            ((order_items.recurring_profile_id <> '')
                AND (order_items.recurring_profile_enabled = '0')
                AND (products.recurring_profile_disabled_perform_actions = '1')
                AND (products.recurring_profile_disabled_revoke_private_access = '1')) AS profile_ended
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '$order_id')
            AND (products.grant_private_access = '1')" . pg_order_gave_sql() . pg_preorder_access_open_sql() . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    if (!is_array($lines) || !$lines) {
        return array();
    }

    return pg_order_folder_access_held(pg_order_lines_given($order_id, $lines), pg_credit_points_order_refunded($order_id)['returned']);
}

/**
 * The lines with their quantity less the units returned and refunded, never
 * below 0. Pure.
 *
 * @param array $lines    rows with order_item_id and quantity
 * @param array $returned order item id => quantity refunded
 * @return array the rows, quantity replaced
 */
function pg_order_folder_access_held(array $lines, array $returned)
{
    foreach ($lines as $index => $line) {
        $id = (int) $line['order_item_id'];
        $lines[$index]['quantity'] = max(0, (int) $line['quantity'] - (int) ($returned[$id] ?? 0));
    }

    return $lines;
}

/**
 * How far the purchases of these lines reach on their own: each line's days
 * x quantity added in the order of the sales, as the completion added them
 * (pg_order_extended_until()). A line with no units left adds nothing, and one
 * of a subscription that skips a delivery reaches to the day left out. Pure.
 *
 * @param array $lines rows, oldest sale first: day (Y-m-d of the sale),
 *                     private_days, quantity (the units still held), until
 *                     (pg_subscription_folder_access_running_lines())
 * @return string Y-m-d, '0000-00-00' when one of them never ends, '' for none
 */
function pg_order_folder_access_bought_until(array $lines)
{
    $end = '';
    $skipped = '';

    foreach ($lines as $line) {
        if ((int) $line['quantity'] <= 0) {
            continue;
        }

        if ((int) $line['private_days'] <= 0) {
            if (!isset($line['until'])) {
                return '0000-00-00';
            }

            $skipped = max($skipped, (string) $line['until']);
            continue;
        }

        $end = pg_order_extended_until($end, $line['private_days'], $line['quantity'], $line['day']);
    }

    return max($end, $skipped);
}

/**
 * What taking back a purchase leaves once the access other purchases still
 * give is counted: the access row is shared, and days another order paid for
 * must stay. The end never moves past the one the row has. When the time
 * those purchases gave is over too, the row closes with its last day, which
 * the order's page and My Account name. Pure.
 *
 * @param array  $plan            pg_order_folder_access_revoked()
 * @param string $expiration_date the row's expiration date
 * @param string $bought          pg_order_folder_access_bought_until() of the
 *                                purchases that stay
 * @param string $today           Y-m-d
 * @return array action, expiration_date, as $plan
 */
function pg_order_folder_access_left(array $plan, $expiration_date, $bought, $today)
{
    $keep = array('action' => 'keep', 'expiration_date' => '');

    if (($plan['action'] === 'keep') || ($bought === '0000-00-00')) {
        return $keep;
    }

    if ($bought === '') {
        return $plan;
    }

    if (($plan['action'] === 'update') && ($plan['expiration_date'] >= $bought)) {
        return $plan;
    }

    $limited = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $expiration_date) && ($expiration_date !== '0000-00-00');

    return ($limited && ($bought >= $expiration_date)) ? $keep : array('action' => 'update', 'expiration_date' => $bought);
}

/**
 * The lines of the orders the user was given (pg_order_given_orders_sql()),
 * not cancelled or incomplete, that grant this folder, by the day their access began, each with the units its
 * refunded returns left (pg_order_folder_access_bought_until()). A line whose
 * recurring profile ended and took its access back gives nothing any more, nor
 * does one whose access ended with its subscription
 * (pg_subscription_folder_access_running_lines()), and one sold on pre-order that is not out gives nothing yet.
 *
 * @param int $user_id
 * @param int $folder
 * @param int $except_order_id an order left out, 0 for none
 * @return array rows: order_id, order_item_id, quantity, private_days, day
 */
function pg_order_folder_access_bought_lines($user_id, $folder, $except_order_id = 0)
{
    $lines = db_items(
        "SELECT
            order_items.order_id,
            order_items.id AS order_item_id,
            order_items.quantity,
            products.private_days,
            " . (pg_preorder_access_ready() ? 'order_items.access_from' : 'NULL') . " AS access_from,
            orders.order_date
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            " . pg_order_given_orders_sql($user_id) . "
            AND (orders.id <> '" . (int) $except_order_id . "')
            AND (orders.status NOT IN ('incomplete', 'cancelled'))
            AND (products.grant_private_access = '1')
            AND (products.private_folder = '" . (int) $folder . "')
            AND NOT ((order_items.recurring_profile_id <> '')
                AND (order_items.recurring_profile_enabled = '0')
                AND (products.recurring_profile_disabled_perform_actions = '1')
                AND (products.recurring_profile_disabled_revoke_private_access = '1'))" . pg_preorder_access_open_sql() . pg_order_item_active_sql() . "
        ORDER BY orders.order_date ASC, order_items.id ASC");
    $returned = array();
    $bought = array();

    $orders = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access.php');

    foreach (is_array($lines) ? pg_subscription_folder_access_running_lines($lines) : array() as $line) {
        $orders[(int) $line['order_id']][] = $line;
    }

    // Of a counter sale only the lines that gave this account something.
    foreach ($orders as $id => $own) {
        $orders[$id] = pg_order_lines_by_account(pg_order_lines_given($id, $own), $user_id)[(int) $user_id] ?? array();
    }

    foreach (($orders === array()) ? array() : array_merge(...array_values($orders)) as $line) {
        $id = (int) $line['order_id'];

        if (!isset($returned[$id])) {
            $returned[$id] = pg_credit_points_order_refunded($id)['returned'];
        }

        $held = pg_order_folder_access_held(array($line), $returned[$id]);
        $bought[] = array('day' => pg_preorder_access_day($line)) + $held[0];
    }

    return pg_order_folder_access_by_day($bought);
}

/**
 * The lines by the day their access began, those of one day in the order
 * given: a line sold on pre-order began after orders placed later than it.
 * Pure.
 *
 * @param array $lines rows with day (Y-m-d)
 * @return array
 */
function pg_order_folder_access_by_day(array $lines)
{
    $days = array();

    foreach ($lines as $line) {
        $days[$line['day']][] = $line;
    }

    ksort($days, SORT_STRING);

    return ($days === array()) ? array() : array_merge(...array_values($days));
}

/**
 * What taking back the folder access of an order's lines from its customer
 * does (pg_order_folder_access_revoked()), for the units given. What the
 * customer's purchases that stay still give is left
 * (pg_order_folder_access_left()), and so is a never-ending access to the
 * store's private folder, which every order gives. Writes nothing.
 *
 * @param array $lines    rows: quantity (the units taken back),
 *                        grant_private_access, private_folder, private_days
 * @param int   $user_id
 * @param int   $except_order_id an order that keeps nothing (a cancelled
 *                               one), 0 when what the order keeps counts
 * @return array folder id => action ('update' or 'delete'), expiration_date
 *               (for update), end (the end now); folders that keep theirs are
 *               left out
 */
function pg_order_folder_access_back_from(array $lines, $user_id, $except_order_id = 0)
{
    $user_id = (int) $user_id;
    $rows = array();
    $changes = array();

    if ($user_id <= 0) {
        return array();
    }

    foreach ($lines as $line) {
        $folder = (int) $line['private_folder'];

        if (empty($line['grant_private_access']) || ($folder <= 0) || pg_order_folder_access_closed($folder)) {
            continue;
        }

        if (!isset($rows[$folder])) {
            $rows[$folder] = (array) db_item(
                "SELECT aclfolder_rights AS rights, expiration_date
                FROM aclfolder
                WHERE (aclfolder_user = '$user_id') AND (aclfolder_folder = '$folder')");
        }

        $row = $rows[$folder];
        $plan = pg_order_folder_access_revoked($row['rights'] ?? '', $row['expiration_date'] ?? '', $line['private_days'], $line['quantity'], date('Y-m-d'));

        if (($plan['action'] === 'delete') && ((int) $line['private_days'] <= 0) && ($folder === (int) ECOMMERCE_PRIVATE_FOLDER_ID)) {
            continue;
        }

        if ($plan['action'] !== 'keep') {
            $bought = pg_order_folder_access_bought_until(pg_order_folder_access_bought_lines($user_id, $folder, $except_order_id));
            $plan = pg_order_folder_access_left($plan, (string) $row['expiration_date'], $bought, date('Y-m-d'));
        }

        if ($plan['action'] === 'keep') {
            continue;
        }

        // A second line on the folder starts from what the first one left.
        $changes[$folder] = $plan + array('end' => $changes[$folder]['end'] ?? (string) $row['expiration_date']);
        $rows[$folder] = ($plan['action'] === 'update') ? array('rights' => $row['rights'], 'expiration_date' => $plan['expiration_date']) : array();
    }

    return $changes;
}

/**
 * The same for the lines of a whole order, each from the account that was
 * given it: what the order's boxes say before the press. Writes nothing.
 *
 * @param array $lines           pg_order_folder_access_lines()
 * @param int   $user_id         pg_order_rights_user_id(), for the lines that
 *                               name no account
 * @param int   $except_order_id as pg_order_folder_access_back_from()
 * @return array as pg_order_folder_access_back_from(); a folder two accounts
 *               were given stands once
 */
function pg_order_folder_access_back(array $lines, $user_id, $except_order_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_orders.php');
    $changes = array();

    foreach (pg_order_lines_by_account($lines, $user_id) as $account => $own) {
        $changes += pg_order_folder_access_back_from($own, $account, $except_order_id);
    }

    return $changes;
}

/**
 * Takes back the folder access of an order's lines from whom it was given to
 * (pg_order_folder_access_back_from()).
 *
 * @param array $lines           pg_order_folder_access_lines()
 * @param int   $user_id         pg_order_rights_user_id(), for the lines that
 *                               name no account
 * @param int   $except_order_id
 * @return int the access rows changed or removed
 */
function pg_order_folder_access_take_back(array $lines, $user_id, $except_order_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_orders.php');
    $count = 0;

    foreach (pg_order_lines_by_account($lines, $user_id) as $account => $own) {
        $count += pg_order_access_in_turn('folder', $account, function () use ($own, $account, $except_order_id) {
            return pg_order_folder_access_take_back_in_turn($own, $account, $except_order_id);
        });
    }

    return $count;
}

// pg_order_folder_access_take_back()'s work, for one account.
function pg_order_folder_access_take_back_in_turn(array $lines, $user_id, $except_order_id)
{
    $changes = pg_order_folder_access_back_from($lines, $user_id, $except_order_id);

    foreach ($changes as $folder => $change) {
        $where = "(aclfolder_user = '" . (int) $user_id . "') AND (aclfolder_folder = '" . (int) $folder . "')";

        db(($change['action'] === 'delete')
            ? "DELETE FROM aclfolder WHERE $where"
            : "UPDATE aclfolder SET expiration_date = '" . e($change['expiration_date']) . "' WHERE $where");
    }

    return count($changes);
}

/**
 * Takes a folder back from the buyer of a recurring profile that ended: the
 * row keeps no rights, unless the buyer's other lines still give the folder,
 * of the same order too (pg_order_folder_access_left()); it then ends with
 * them. The profile is written as ended before the call, so its own line
 * counts for nothing (pg_order_folder_access_bought_lines()). Edit rights are
 * left alone.
 *
 * @param int $user_id
 * @param int $folder
 * @param int $order_id the profile's order
 * @return bool true when the access was taken or shortened
 */
function pg_order_folder_access_profile_ended($user_id, $folder, $order_id)
{
    return pg_order_access_in_turn('folder', (int) $user_id, function () use ($user_id, $folder, $order_id) {
        return pg_order_folder_access_profile_ended_in_turn((int) $user_id, (int) $folder, $order_id);
    });
}

// pg_order_folder_access_profile_ended()'s work.
function pg_order_folder_access_profile_ended_in_turn($user_id, $folder, $order_id)
{
    $where = "(aclfolder_user = '$user_id') AND (aclfolder_folder = '$folder') AND (aclfolder_rights = '1')";
    $row = db_item("SELECT expiration_date FROM aclfolder WHERE $where");

    if (!is_array($row) || pg_order_folder_access_closed($folder)) {
        return false;
    }

    // Sold on pre-order and never opened: the access held is not its own.
    if ((pg_preorder_access_open_sql() !== '') && !in_array($folder, array_map('intval', array_column(pg_order_folder_access_lines($order_id), 'private_folder')), true)) {
        return false;
    }

    $plan = pg_order_folder_access_left(
        array('action' => 'delete', 'expiration_date' => ''),
        (string) $row['expiration_date'],
        pg_order_folder_access_bought_until(pg_order_folder_access_bought_lines($user_id, $folder)),
        date('Y-m-d'));

    if ($plan['action'] === 'keep') {
        return false;
    }

    db("UPDATE aclfolder
        SET " . (($plan['action'] === 'update') ? "expiration_date = '" . e($plan['expiration_date']) . "'" : "aclfolder_rights = '0'") . "
        WHERE (aclfolder_user = '$user_id') AND (aclfolder_folder = '$folder') AND (aclfolder_rights = '1')");

    return mysqli_affected_rows(db::$con) > 0;
}

/**
 * A cancelled order's folder access goes: each line's units its refunded
 * returns did not take back already.
 *
 * @param array $order id, user_id, order_number
 * @return int the access rows changed or removed
 */
function pg_order_folder_access_cancelled(array $order)
{
    $changed = pg_order_folder_access_take_back(pg_order_folder_access_lines($order['id']), pg_order_rights_user_id($order), $order['id']);

    if ($changed > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'Private folder access granted by order #{var:1} taken back.',
            'vars'   => array(pg_order_log_number($order)))));
    }

    return $changed;
}

/**
 * A restored order grants its folder access again, through the completion
 * step, for the units its refunded returns did not take back. The user's
 * home page is left as it is. What ended with its subscription or its
 * recurring profile stays closed, and so does a folder in the period its
 * subscription skips.
 *
 * @param array $order id, user_id, order_number
 * @return int the lines granted again
 */
function pg_order_folder_access_restored(array $order)
{
    $user_id = pg_order_rights_user_id($order);
    $granted = 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access.php');

    foreach (pg_subscription_folder_access_running_lines(pg_order_folder_access_lines($order['id']), $order['id']) as $line) {
        $account = (int) ($line['given_user_id'] ?? $user_id);

        // The account of that day may be deleted since.
        if (($account !== $user_id) && ((int) db_value("SELECT user_id FROM user WHERE user_id = '" . $account . "'") !== $account)) {
            continue;
        }

        if (($account <= 0) || ((int) $line['quantity'] <= 0) || ((int) $line['private_folder'] <= 0) || !empty($line['profile_ended'])
            || (isset($line['until']) && ($line['until'] < date('Y-m-d')))) {
            continue;
        }

        pg_order_complete_line_folder_access(array('send_to_page' => 0) + $line, $account);

        // The day left out is ahead: open to that day, as before the cancel.
        if (isset($line['until'])) {
            pg_order_folder_access_profile_ended($account, (int) $line['private_folder'], $order['id']);
        }

        $granted++;
    }

    if ($granted > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'Private folder access granted by order #{var:1} given again.',
            'vars'   => array(pg_order_log_number($order)))));
    }

    return $granted;
}

/**
 * The lines a refunded return takes folder access back from, each with the
 * units returned as its quantity. Pure.
 *
 * @param array $lines      the order's lines (pg_order_folder_access_lines())
 * @param array $quantities order item id => quantity refunded
 * @return array rows: the line's fields, quantity (returned)
 */
function pg_order_folder_access_return_lines(array $lines, array $quantities)
{
    $back = array();

    foreach ($lines as $line) {
        $units = (int) ($quantities[(int) $line['order_item_id']] ?? 0);

        if ($units > 0) {
            $back[] = array('quantity' => $units) + $line;
        }
    }

    return $back;
}

/**
 * A refund of units takes back the folder access of their lines. A cancelled
 * order's access went with the cancellation.
 *
 * @param int   $order_id
 * @param array $quantities order item id => quantity refunded, recorded already
 * @param bool  $by_return  a return's refund, false for one by lines
 * @return int the access rows changed or removed
 */
function pg_order_folder_access_lines_refunded($order_id, array $quantities, $by_return = true)
{
    $order = db_item("SELECT id, user_id, status, order_number FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order) || in_array((string) $order['status'], array('incomplete', 'cancelled'), true)) {
        return 0;
    }

    $lines = pg_order_folder_access_return_lines(pg_order_folder_access_lines($order['id']), $quantities);
    // The refund is recorded already, so the order's own lines
    // tell what it keeps, beside the customer's other orders.
    $changed = pg_order_folder_access_take_back($lines, pg_order_rights_user_id($order));

    if ($changed > 0) {
        log_activity(pg_log_lang(array(
            'string' => $by_return
                ? 'Private folder access granted by order #{var:1} taken back for the refunded return.'
                : 'Private folder access granted by order #{var:1} taken back for the refunded lines.',
            'vars'   => array(pg_order_log_number($order)))));
    }

    return $changed;
}

/**
 * How many gift cards an order line issues: one per unit, at most 100 (each
 * unit has its own recipient form, and a larger quantity would mean as many
 * forms). Pure.
 *
 * @param int $quantity the line's quantity
 * @return int
 */
function pg_order_gift_card_count($quantity)
{
    return (int) min(100, max(0, (int) $quantity));
}

/**
 * Whether a gift card line may hold this quantity: no more units than
 * pg_order_gift_card_count() issues cards for, so a line is never charged for
 * cards it does not issue. Pure.
 *
 * @param int $quantity the line's quantity
 * @return bool
 */
function pg_gift_card_line_quantity_allowed($quantity)
{
    return pg_order_gift_card_count($quantity) === (int) $quantity;
}

/**
 * The one error every door shows when a gift card line would hold more units
 * than pg_gift_card_line_quantity_allowed() takes.
 *
 * @return string
 */
function pg_gift_card_line_quantity_error()
{
    return lang('A gift card line can hold at most 100 units');
}

/**
 * Why a line of this product may not hold this quantity, '' when it may: a
 * gift card holds as many units as it issues cards, and a product whose form
 * is asked once a piece as many as it has forms
 * (pg_product_form_line_quantity_allowed()), its own or those of a part of
 * the set it is. Plain text.
 *
 * @param array $product products row: id, name, short_description, gift_card,
 *                       form, form_quantity_type, selection_type, and for a
 *                       $reader maximum_quantity, inventory,
 *                       inventory_quantity, backorder
 * @param int    $quantity the quantity the line would hold
 * @param string $reader 'cart', 'quote' or 'staff' where a smaller limit of a product
 *                       with a form is checked next and speaks, '' where not
 *                       (pg_product_form_smaller_limit())
 * @return string
 */
function pg_line_quantity_refusal_text(array $product, $quantity, $reader = '')
{
    if ((string) ($product['selection_type'] ?? '') === 'donation') {
        return '';
    }

    if (((int) ($product['gift_card'] ?? 0) === 1) && !pg_gift_card_line_quantity_allowed($quantity)) {
        return pg_gift_card_line_quantity_error();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');

    if (!pg_product_form_line_quantity_allowed($product['form'] ?? 0, $product['form_quantity_type'] ?? '', $quantity)) {
        return pg_product_form_smaller_limit($product, $reader) ? '' : pg_product_form_line_quantity_error($product, $reader);
    }

    // A set whose part is asked once a piece.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_piece_limit.php');
    $sets = pg_bundle_quantity_refusals(array(array('product_id' => $product['id'] ?? 0, 'quantity' => $quantity)), $reader);

    return (string) reset($sets);
}

/**
 * The same for a line of a cart, by its id. A quantity inside the limit of a
 * gift card, which is that of the forms as well, asks only what the sets of
 * the order hold, once for all its lines.
 *
 * @param int|string $order_item_id the cart line
 * @param int    $quantity the quantity it would hold
 * @param string $reader see pg_line_quantity_refusal_text()
 * @return string
 */
function pg_order_item_quantity_refusal($order_item_id, $quantity, $reader = '')
{
    if (pg_gift_card_line_quantity_allowed($quantity)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_piece_limit.php');

        return pg_bundle_order_item_refusal($order_item_id, $quantity, $reader);
    }

    // The counter counts its own location from the total
    // (pg_product_form_smaller_limit()), not what one web order can take.
    $stock = ($reader === 'staff') ? 'products.inventory_quantity' : pg_stock_web_sql('products');
    $product = db_item(
        "SELECT products.id, products.name, products.short_description, products.gift_card, products.form, products.form_quantity_type,
            products.selection_type, products.maximum_quantity, products.inventory, " . $stock . " AS inventory_quantity, products.backorder
        FROM order_items
        JOIN products ON products.id = order_items.product_id
        WHERE order_items.id = '" . e($order_item_id) . "'");

    return $product ? pg_line_quantity_refusal_text($product, $quantity, $reader) : '';
}

/**
 * Remembers, for this request, why add_order_item() refused a line over its
 * quantity limit (pg_line_quantity_refusal_take() reads it).
 *
 * @param string|null $set the sentence, '' clears it; null only reads
 * @return string '' when nothing was refused
 */
function pg_line_quantity_refusal($set = null)
{
    static $refusal = '';

    if ($set !== null) {
        $refusal = (string) $set;
    }

    return $refusal;
}

/**
 * Why the last add_order_item() calls refused a line over its quantity limit,
 * '' when none was; clears the record, so the error is shown once. Plain text.
 *
 * @return string
 */
function pg_line_quantity_refusal_take()
{
    $refusal = pg_line_quantity_refusal();
    pg_line_quantity_refusal('');

    return $refusal;
}

/**
 * A refusal of pg_line_quantity_refusal_take() as the site's pages print it:
 * escaped, a ticket's with the link to its event's page.
 *
 * @param string $refusal plain text
 * @return string HTML
 */
function pg_line_quantity_refusal_html($refusal)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');

    return pg_event_ticket_only_html($refusal);
}

/**
 * How many active gift card lines of an order hold more units than
 * pg_gift_card_line_quantity_allowed() takes: a cart filled before the limit
 * existed is refused at checkout until the quantity is lowered.
 *
 * @param int|string $order_id
 * @return int
 */
function pg_order_gift_card_lines_over_limit($order_id)
{
    return (int) db_value(
        "SELECT COUNT(*)
        FROM order_items
        JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . e($order_id) . "')
            AND (products.gift_card = '1')
            AND (order_items.quantity > " . pg_order_gift_card_count(PHP_INT_MAX) . ")"
            . pg_order_item_active_sql());
}

/**
 * The day a gift card ends: the validity days counted on the calendar from
 * its delivery date, or from today in the site time zone when it is sent at
 * once ('0000-00-00') or the date is missing or not a real one (no
 * recipient row gives NULL); '' when the store sets no validity days. A
 * missing date used to reach strtotime() as false, so the days were counted
 * from 1970 and the card was issued already expired (1971-01-01 for 365).
 *
 * @param string|null $delivery_date Y-m-d or '0000-00-00'
 * @param int         $validity_days ECOMMERCE_GIFT_CARD_VALIDITY_DAYS
 * @param int         $now           the current Unix time
 * @return string Y-m-d or ''
 */
function pg_order_gift_card_expiration($delivery_date, $validity_days, $now)
{
    if (!$validity_days) {
        return '';
    }

    $start = pg_return_date($delivery_date);

    if ($start === '') {
        $start = date('Y-m-d', (int) $now);
    }

    return pg_return_add_days($start, (int) $validity_days);
}

/**
 * A gift card's value as its e-mail writes it (^^amount^^): without a sign,
 * and without its decimals when they are all 0.
 *
 * @param int $value minor units of the shop's own currency
 * @return string
 */
function pg_gift_card_mail_amount($value)
{
    $value = (int) $value;

    return ($value % 100 === 0)
        ? pg_format_number($value / 100, 0)
        : pg_format_number($value / 100, max(2, pg_money_decimals($value / 100, pg_shop_currency_code())));
}

/**
 * The balance, in base minor units, of a gift card an order issues: the
 * line's price, which is in the order's currency, at the order's rate
 * (pg_order_card_to_base()), so the card pays that price again in a cart of
 * that currency. A card is kept in the base currency; a market order wrote
 * its price as base units, and a card bought for 50 EUR held 50 of the
 * base. With no known rate the price as it is. Pure.
 *
 * @param int|string $price minor units of the order's currency
 * @param float|null $rate  pg_order_card_rate()
 * @param int        $step  the shop currency's smallest unit in hundredths (pg_shop_money_step())
 * @return int
 */
function pg_order_gift_card_value($price, $rate, $step = 1)
{
    $base = pg_order_card_to_base($price, $rate, $step);

    return ($base === null) ? max(0, (int) round((float) $price)) : $base;
}

/**
 * When a gift card's e-mail goes out: noon of the delivery date the buyer
 * chose, or '' (at once) when none was chosen. Pure.
 *
 * @param string $delivery_date Y-m-d or '0000-00-00'
 * @return string
 */
function pg_order_gift_card_send_time($delivery_date)
{
    return ($delivery_date != '0000-00-00') ? $delivery_date . ' 12:00:00' : '';
}

/**
 * For a gift card line: issues one gift card per unit (pg_order_gift_card_count())
 * worth the line's price, from the recipient details the buyer gave for that
 * unit (order_item_gift_cards), and creates the transactional e-mail campaign
 * that sends the card to its recipient, at once or at noon of the delivery
 * date. The one maker: a unit that has its card gets no other, and a line that
 * waits for its order's payment gets none yet.
 *
 * @param array  $line            order_item_id, gift_card, price, quantity,
 *                                gift_card_email_subject, _format, _body, _page_id;
 *                                gift_card_waits; gift_card_from (Y-m-d), the
 *                                day a line that waited is sent, absent for a
 *                                line made with its order
 * @param int    $order_id
 * @param string $created_user_id user id written as the cards' creator
 * @param string $actor           user name on the activity log
 * @return void
 */
function pg_order_complete_line_gift_cards(array $line, $order_id, $created_user_id, $actor)
{
    if (!$line['gift_card'] || !empty($line['gift_card_waits'])) {
        return;
    }

    $units_made = pg_order_gift_card_units_made($line['order_item_id']);

    $line = pg_order_gift_card_email_line($line, ($line['gift_card_email_format'] == 'plain_text')
        || pg_order_mail_page_exists($line['gift_card_email_page_id'], $line['gift_card_email_subject']));

    $number_of_gift_cards = pg_order_gift_card_count($line['quantity']);

    // The card's worth in the base currency, which its balance is kept in.
    $value = pg_order_gift_card_value($line['price'], pg_order_card_rate_for($order_id), pg_shop_money_step());

    // One card and one e-mail per unit, each from the recipient form filled
    // for that unit.
    for ($quantity_number = 1; $quantity_number <= $number_of_gift_cards; $quantity_number++) {
        if (in_array($quantity_number, $units_made, true)) {
            continue;
        }

        // Get gift card data from database.
        $order_item_gift_card = db_item(
            "SELECT
                id,
                from_name,
                recipient_email_address,
                message,
                delivery_date
            FROM order_item_gift_cards
            WHERE
                (order_item_id = '" . $line['order_item_id'] . "')
                AND (quantity_number = '" . $quantity_number . "')");

        if (is_array($order_item_gift_card) && !empty($line['gift_card_from'])) {
            $order_item_gift_card['delivery_date'] = pg_order_gift_card_later_day($order_item_gift_card['delivery_date'], $line['gift_card_from']);
        }

        $code = generate_gift_card_code();

        $expiration_date = pg_order_gift_card_expiration($order_item_gift_card['delivery_date'], ECOMMERCE_GIFT_CARD_VALIDITY_DAYS, time());

        db(
            "INSERT INTO gift_cards (
                code,
                amount,
                balance,
                expiration_date,
                order_id,
                order_item_id,
                quantity_number,
                from_name,
                recipient_email_address,
                message,
                delivery_date,
                created_user_id,
                created_timestamp,
                last_modified_user_id,
                last_modified_timestamp)
            VALUES (
                '" . $code . "',
                '" . $value . "',
                '" . $value . "',
                '" . $expiration_date . "',
                '" . (int) $order_id . "',
                '" . $line['order_item_id'] . "',
                '" . $quantity_number . "',
                '" . escape($order_item_gift_card['from_name']) . "',
                '" . escape($order_item_gift_card['recipient_email_address']) . "',
                '" . escape($order_item_gift_card['message']) . "',
                '" . $order_item_gift_card['delivery_date'] . "',
                '" . $created_user_id . "',
                UNIX_TIMESTAMP(),
                '" . $created_user_id . "',
                UNIX_TIMESTAMP())");

        log_activity(pg_log_lang(array('string' => 'gift card ({var:1}) was created because gift card product was ordered', 'vars' => array(pg_gift_card_log_code($code)))), $actor);

        // Create an array that will store the fields for variables that need to be replaced.
        $fields = array();

        $fields[] = array(
            'name' => 'code',
            'data' => output_gift_card_code($code),
            'type' => '');

        $fields[] = array(
            'name' => 'amount',
            'data' => pg_gift_card_mail_amount($value),
            'type' => '');

        $fields[] = array(
            'name' => 'from_name',
            'data' => $order_item_gift_card['from_name'],
            'type' => '');

        $fields[] = array(
            'name' => 'recipient_email_address',
            'data' => $order_item_gift_card['recipient_email_address'],
            'type' => '');

        $fields[] = array(
            'name' => 'message',
            'data' => $order_item_gift_card['message'],
            'type' => '');

        $delivery_date = $order_item_gift_card['delivery_date'];

        // If there is no delivery date, then change it from 0000-00-00 to blank,
        // so that the admin can use a conditional structure to output "Immediate".
        // Example: [[^^delivery_date^^||Immediate]] 
        if ($delivery_date == '0000-00-00') {
            $delivery_date = '';
        }

        $fields[] = array(
            'name' => 'delivery_date',
            'data' => $delivery_date,
            'type' => 'date');

        // Replace variables in subject (e.g. ^^code^^).
        $subject = replace_variables(array(
            'content' => $line['gift_card_email_subject'],
            'fields' => $fields,
            'format' => 'plain_text'));

        $body = null;

        if ($line['gift_card_email_format'] != 'plain_text') {
            require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_page_failed.php');

            // Get html for page.
            $body = pg_mail_page_body($line['gift_card_email_subject'], function () use ($line) {
                return pg_tr_email(pg_mail_decode_merge_fields(get_page_content($line['gift_card_email_page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = true, array('email_sent' => true))));
            });

            // The recipient still gets the card's code, as with a deleted page.
            if ($body === null) {
                $line = pg_order_gift_card_email_line($line, false);
            }
        }

        // If plain text was selected for the format, then store body in variable
        // and clear page id so that we don't store it with the e-mail campaign.
        if ($body === null) {
            $body = $line['gift_card_email_body'];
            $line['gift_card_email_page_id'] = '';

        // Otherwise HTML was selected for the format, so prepare body for that format.
        } else {
            // A base tag and whole addresses for links and pictures.
            $body = pg_mail_page_absolute_links($body, URL_SCHEME . HOSTNAME_SETTING);

            // get URL for page
            $page_url = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_email_campaign.php?r=<reference_code></reference_code>';
            
            $footer =
                '<div class="software_email_footer" style="font-family: arial; font-size: 11px; color: #666666; text-align: center; background-color: #ffffff; padding: 5px; margin-top: 15px">
                    <a href="' . $page_url . '" style="color: #666666">' . lang('View this email at our site') . '</a><br>
                </div>
                </body>';
            $body = preg_replace('/<\/body>/i', $footer, $body);
        }

        // No hard wrap: email() sends through PHPMailer, which encodes a line
        // over 998 characters as quoted-printable; a cut wrap split words,
        // URLs, multibyte characters and inline scripts.

        // Replace variables in body (e.g. ^^code^^).
        $body = replace_variables(array(
            'content' => $body,
            'fields' => $fields,
            'format' => $line['gift_card_email_format']));

        $start_date_and_time = pg_order_gift_card_send_time($order_item_gift_card['delivery_date']);
        
        // Create e-mail campaign.
        db(
            "INSERT INTO email_campaigns (
                type,
                action,
                from_name,
                from_email_address,
                subject,
                format,
                body,
                page_id,
                start_time,
                status,
                purpose,
                created_timestamp,
                last_modified_timestamp)
            VALUES (
                'automatic',
                'gift_card_ordered',
                '" . escape(ORGANIZATION_NAME) . "',
                '" . escape(EMAIL_ADDRESS) . "',
                '" . escape($subject) . "',
                '" . $line['gift_card_email_format'] . "',
                '" . escape($body) . "',
                '" . $line['gift_card_email_page_id'] . "',
                '" . $start_date_and_time . "',
                'ready',
                'transactional',
                UNIX_TIMESTAMP(),
                UNIX_TIMESTAMP())");
        
        $email_campaign_id = mysqli_insert_id(db::$con);

        // The card names its e-mail, so cancelling the order stops it
        // (pg_gift_card_campaign_stop_sql()).
        if (pg_schema_has('gift_cards', 'email_campaign_id')) {
            db("UPDATE gift_cards SET email_campaign_id = '" . (int) $email_campaign_id . "' WHERE code = '" . e($code) . "'");
        }

        // Create record for e-mail recipient.
        db(
            "INSERT INTO email_recipients (
                email_campaign_id,
                type,
                email_address)
            VALUES (
                '$email_campaign_id',
                'automatic',
                '" . escape($order_item_gift_card['recipient_email_address']) . "')");
        
        log_activity(pg_log_lang(array('string' => 'auto campaign was created because gift card was ordered ({var:1})', 'vars' => array(pg_gift_card_log_code($code)))), $actor);
    }
}

/**
 * The variables an order line's submitted form, comment and e-mailed page
 * can use (^^billing_first_name^^, ^^order_number^^, ^^quantity^^ ...), from
 * the order row. Pure.
 *
 * @param array $order    the order's billing_* columns, custom_field_1,
 *                        custom_field_2, po_number, total (minor units),
 *                        order_number, order_date (Unix time)
 * @param int   $quantity the line's quantity
 * @return array list of array('name', 'data'[, 'type']) for replace_variables()
 */
function pg_order_line_variable_fields(array $order, $quantity)
{
    $fields = array();

    foreach (array(
        'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
        'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
        'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number',
        'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number') as $name) {
        $fields[] = array('name' => $name, 'data' => $order[$name]);
    }

    $fields[] = array('name' => 'total', 'data' => sprintf("%01.2lf", $order['total'] / 100));
    $fields[] = array('name' => 'order_number', 'data' => $order['order_number']);
    $fields[] = array('name' => 'order_date_and_time', 'data' => date('Y-m-d H:i:s', $order['order_date']), 'type' => 'date and time');
    $fields[] = array('name' => 'quantity', 'data' => $quantity);

    $plural = ($quantity != 1);
    $fields[] = array('name' => 'quantity_plural_suffix', 'data' => $plural ? 's' : '');
    $fields[] = array('name' => 'quantity_plural_suffix_es', 'data' => $plural ? 'es' : '');

    return $fields;
}

/**
 * The product form answers of an order line as variables, one list per unit
 * (quantity number); a field with several values (a check box group) holds
 * them joined by commas and, beside that, one by one in 'values'. Pure.
 *
 * @param array $items form_data rows in id order: quantity_number,
 *                     form_field_id, data, name, type
 * @return array quantity number => list of array('name', 'data', 'type')
 */
function pg_order_product_form_fields(array $items)
{
    $forms = array();

    foreach ($items as $item) {
        $quantity_number = (int) $item['quantity_number'];
        $field_id = $item['form_field_id'];

        if (isset($forms[$quantity_number][$field_id])) {
            $forms[$quantity_number][$field_id] += array('values' => array($forms[$quantity_number][$field_id]['data']));
            $forms[$quantity_number][$field_id]['data'] .= ', ' . $item['data'];
            $forms[$quantity_number][$field_id]['values'][] = $item['data'];
        } else {
            $forms[$quantity_number][$field_id] = array('name' => $item['name'], 'data' => $item['data'], 'type' => $item['type']);
        }
    }

    foreach ($forms as $quantity_number => $form) {
        $forms[$quantity_number] = array_values($form);
    }

    return $forms;
}

/**
 * Reads the answers of an order line's own product form
 * (pg_order_product_form_fields()), not those of a bundle's products.
 *
 * @param int $order_item_id
 * @return array quantity number => list of variable fields
 */
function pg_order_line_product_form_fields($order_item_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    return pg_order_product_form_fields(db_items(
        "SELECT
            quantity_number,
            form_field_id,
            data,
            name,
            type
        FROM form_data
        WHERE
            (order_item_id = '" . (int) $order_item_id . "')
            AND (name != '')" . pg_form_data_part_sql(0) . "
        ORDER BY id ASC"));
}

/**
 * An order line's answers with every question of its product's form in them:
 * a question without an answer is empty text. A counter sale and an order of
 * the API ask no product form; without this the record, the comment or the
 * page such a line makes would hold the variable's name (^^first_name^^).
 * Pure.
 *
 * @param array    $product_forms pg_order_product_form_fields()
 * @param string[] $names         the names of the product's form fields
 * @return array as $product_forms, with a first unit when there are names
 */
function pg_order_product_forms_unanswered(array $product_forms, array $names)
{
    if (!$names) {
        return $product_forms;
    }

    if (!$product_forms) {
        $product_forms = array(1 => array());
    }

    foreach ($product_forms as $quantity_number => $fields) {
        foreach (array_diff($names, array_column($fields, 'name')) as $name) {
            $product_forms[$quantity_number][] = array('name' => $name, 'data' => '', 'type' => 'standard');
        }
    }

    return $product_forms;
}

/**
 * Which unit's product form fills the variables of a unit's submitted form
 * or comment: the unit's own form, else the first unit's; 0 for none. Pure.
 *
 * @param int   $quantity_number
 * @param array $product_forms   pg_order_product_form_fields()
 * @return int
 */
function pg_order_product_form_number($quantity_number, array $product_forms)
{
    if (($quantity_number != 1) && isset($product_forms[$quantity_number])) {
        return (int) $quantity_number;
    }

    return isset($product_forms[1]) ? 1 : 0;
}

/**
 * Replaces the order's variables in a text, then the unit's product form
 * variables when it has a product form.
 *
 * @param string     $content
 * @param array      $variable_fields pg_order_line_variable_fields()
 * @param array|null $product_form    the unit's product form fields, null for none
 * @return string
 */
function pg_order_line_fill($content, array $variable_fields, $product_form)
{
    $content = replace_variables(array(
        'content' => $content,
        'fields' => $variable_fields,
        'format' => 'plain_text'));

    if ($product_form !== null) {
        $content = replace_variables(array(
            'content' => $content,
            'fields' => $product_form,
            'format' => 'plain_text'));
    }

    return $content;
}

/**
 * The form_data type a submitted form value is stored as: a date, date and
 * time or time field keeps its type, a rich text area is html, else
 * standard. Pure.
 *
 * @param string $field_type form_fields.type
 * @param mixed  $wysiwyg    form_fields.wysiwyg
 * @return string
 */
function pg_order_form_data_type($field_type, $wysiwyg)
{
    if (in_array($field_type, array('date', 'date and time', 'time'), true)) {
        return $field_type;
    }

    return (($field_type == 'text area') && ($wysiwyg == 1)) ? 'html' : 'standard';
}

/**
 * A submitted form field's value filled from the order and the unit's
 * product form (pg_order_line_fill()), as the form itself stores it: a date,
 * date and time or time field takes the ISO form, not the text the site
 * prints, which another date format would read as another day. A date field
 * takes the date of a date with a time, a date and time field midnight of a
 * date alone. Text that is no date or time as a whole stays as it is.
 *
 * @param string     $content
 * @param array      $variable_fields pg_order_line_variable_fields()
 * @param array|null $product_form    the unit's product form fields, null for none
 * @param string     $field_type      form_fields.type of the field written to
 * @return string
 */
function pg_order_line_fill_field($content, array $variable_fields, $product_form, $field_type)
{
    if (!in_array($field_type, array('date', 'date and time', 'time'), true)) {
        return pg_order_line_fill($content, $variable_fields, $product_form);
    }

    // The format of a variable that stands alone (^^pickup^^%%d.m.Y%%) is for
    // a reader; without it the variable is printed as the site reads it back.
    $content = preg_replace('/^\s*(\^\^[^^]+\^\^)%%.*%%\s*$/s', '$1', (string) $content);
    $value = pg_order_line_fill($content, $variable_fields, $product_form);

    if ($field_type == 'time') {
        // validate_time() finds a time inside a longer text too.
        $is_time = preg_match('/^\s*\d{1,2}:\d{1,2}(:\d{1,2})?(\s*[AP]M)?\s*$/i', $value) && validate_time($value);

        return $is_time ? (string) prepare_form_data_for_input($value, 'time') : $value;
    }

    if (validate_date($value)) {
        return (string) prepare_form_data_for_input($value, 'date') . (($field_type == 'date and time') ? ' 00:00' : '');
    }

    if (preg_match('/^\s*[\d.,\/-]+[T ]\s*\d{1,2}:\d{1,2}(:\d{1,2})?(\s*[AP]M)?\s*$/i', $value) && validate_date_and_time(trim($value))) {
        $value = (string) prepare_form_data_for_input(trim($value), 'date and time');

        return ($field_type == 'date') ? substr($value, 0, 10) : $value;
    }

    return $value;
}

/**
 * The values a submitted form field is filled with, one form_data row each,
 * as the form itself stores them: a check box group or a multiple pick list
 * that takes a product form field with several choices gets each choice as a
 * row of its own, so its boxes, filters and counts find it. Any other field
 * gets its one text.
 *
 * @param string     $content
 * @param array      $variable_fields pg_order_line_variable_fields()
 * @param array|null $product_form    the unit's product form fields, null for none
 * @param array      $field           form_fields type and multiple of the field written to
 * @return string[]
 */
function pg_order_line_fill_field_values($content, array $variable_fields, $product_form, array $field)
{
    $several = ($field['type'] == 'check box') || (($field['type'] == 'pick list') && ((int) $field['multiple'] === 1));

    if ($several && preg_match('/^\s*\^\^([^^]+)\^\^\s*$/', (string) $content, $match)) {
        foreach ((array) $product_form as $answer) {
            if (isset($answer['values']) && (mb_strtolower($answer['name']) === mb_strtolower($match[1]))) {
                return $answer['values'];
            }
        }
    }

    return array(pg_order_line_fill_field($content, $variable_fields, $product_form, $field['type']));
}

/**
 * For a line whose product updates a submitted form: finds the oldest
 * submitted form of the product's custom form page whose "where" field holds
 * the line's "where" value (variables filled from the order and the unit's
 * product form), and writes the product's update fields into it. A field
 * whose value is ^^quantity^^ adds the line's quantity to a number already
 * there. The record was submitted before, so nothing is announced and no
 * campaign starts.
 *
 * @param array      $line            product_id, quantity, submit_form_update,
 *                                    submit_form_update_where_field, _where_value,
 *                                    submit_form_custom_form_page_id
 * @param array      $variable_fields pg_order_line_variable_fields()
 * @param array|null $product_form    the unit's product form fields, null for none
 * @param string     $user_id         written as the form's last modifier
 * @param bool       $pretty_urls     whether the form page uses pretty URLs
 * @param array|null $filled_form     what fills the record's fields, null for
 *                                    $product_form: pg_order_product_forms_unanswered()
 * @return int the updated submitted form's id, 0 when none was updated
 */
function pg_order_complete_line_form_update(array $line, array $variable_fields, $product_form, $user_id, $pretty_urls, $filled_form = null)
{
    if (!$line['submit_form_update'] || !$line['submit_form_update_where_field']) {
        return 0;
    }

    $where_field = $line['submit_form_update_where_field'];
    $where_value = $line['submit_form_update_where_value'];

    // The "where" value may name the order's or the product form's values
    // (a reference code the buyer typed). A date is looked for as the form
    // stores it, and as the printed text an order wrote before.
    $where_stored = '';

    if ($where_value != '') {
        $where_content = $where_value;
        $where_value = pg_order_line_fill($where_content, $variable_fields, $product_form);

        if ($where_field != 'reference_code') {
            $where_type = (string) db_value("SELECT type FROM form_fields WHERE id = '" . e($where_field) . "'");
            $where_stored = pg_order_line_fill_field($where_content, $variable_fields, $product_form, $where_type);
        }
    }

    if ($where_field == 'reference_code') {
        $sql_where = "(reference_code = '" . e($where_value) . "')";
    } else {
        $field_value = "(SELECT form_data.data FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . e($where_field) . "') LIMIT 1)";

        // A blank value also matches a form without the field.
        if ($where_value == '') {
            $sql_where = "(($field_value = '') OR ($field_value IS NULL))";
        } elseif ($where_stored !== $where_value) {
            $sql_where = "($field_value IN ('" . e($where_stored) . "', '" . e($where_value) . "'))";
        } else {
            $sql_where = "($field_value = '" . e($where_value) . "')";
        }
    }

    // The oldest match, so a submitted form inventory is used from its
    // oldest form on.
    $submitted_form_id = db_value(
        "SELECT id
        FROM forms
        WHERE
            (page_id = '" . e($line['submit_form_custom_form_page_id']) . "')
            AND $sql_where
        ORDER BY submitted_timestamp
        LIMIT 1");

    if (!$submitted_form_id) {
        return 0;
    }

    db(
        "UPDATE forms
        SET
            last_modified_user_id = '" . e($user_id) . "',
            last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE id = '$submitted_form_id'");

    $submit_form_fields = db_items(
        "SELECT
            product_submit_form_fields.form_field_id,
            product_submit_form_fields.value,
            form_fields.name,
            form_fields.type,
            form_fields.multiple,
            form_fields.wysiwyg
        FROM product_submit_form_fields
        LEFT JOIN form_fields ON product_submit_form_fields.form_field_id = form_fields.id
        WHERE
            (form_fields.id IS NOT NULL)
            AND (product_submit_form_fields.product_id = '" . (int) $line['product_id'] . "')
            AND (product_submit_form_fields.action = 'update')
            AND (form_fields.type != 'information')
            AND (form_fields.type != 'file upload')");

    foreach ($submit_form_fields as $submit_form_field) {
        $values = array();

        // ^^quantity^^ counts up: the line's quantity is added to the number
        // already there.
        if ($submit_form_field['value'] == '^^quantity^^') {
            $old_quantity = db_value(
                "SELECT data
                FROM form_data
                WHERE
                    (form_id = '$submitted_form_id')
                    AND (form_field_id = '" . $submit_form_field['form_field_id'] . "')");

            if (is_numeric($old_quantity) == true) {
                $values = array($old_quantity + $line['quantity']);
            }
        }

        if (!$values) {
            $values = pg_order_line_fill_field_values($submit_form_field['value'], $variable_fields, $filled_form ?? $product_form, $submit_form_field);
        }

        $form_data_type = pg_order_form_data_type($submit_form_field['type'], $submit_form_field['wysiwyg']);

        $rows = array();

        foreach ($values as $value) {
            $rows[] = array('data' => (string) $value, 'name' => (string) $submit_form_field['name'], 'type' => $form_data_type);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answer_replace.php');
        pg_form_answer_replace($submitted_form_id, $submit_form_field['form_field_id'], $rows) or output_error('Query failed.');
    }

    if ($pretty_urls == true) {
        update_submitted_form_address_name($submitted_form_id);
    }

    return (int) $submitted_form_id;
}

/**
 * The user an order line names as a watcher: order_items.add_watcher holds
 * the user name or e-mail address the add watcher feature stored when the
 * line went into the cart.
 *
 * @param array $line add_watcher
 * @return array id and email_address, empty when none is named or found
 */
function pg_order_line_watcher(array $line)
{
    if ($line['add_watcher'] == '') {
        return array();
    }

    // On a site that does not say whether an address has an account, an
    // address names nobody; a username does.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_existence.php');

    if (validate_email_address($line['add_watcher']) && pg_account_existence_hidden()) {
        return array();
    }

    $user = db_item(
        "SELECT
            user_id AS id,
            user_email AS email_address
        FROM user
        WHERE
            (" . pg_email_address_sql('user_username', $line['add_watcher']) . ")
            OR (" . pg_email_address_sql('user_email', $line['add_watcher']) . ")");

    return is_array($user) ? $user : array();
}

/**
 * Where an order came from, as its row keeps it: the tracking and affiliate
 * codes, the referring address and the IP address (the number INET_ATON()
 * made of it). Read from the order, not the request, so a completion
 * without the visitor writes the same values.
 *
 * @param int $order_id
 * @return array tracking_code, affiliate_code, http_referer, ip_address;
 *               empty when there is no such order
 */
function pg_order_form_origin($order_id)
{
    $origin = db_item(
        "SELECT
            tracking_code,
            affiliate_code,
            http_referer,
            ip_address
        FROM orders
        WHERE id = '" . (int) $order_id . "'");

    return is_array($origin) ? $origin : array();
}

/**
 * The INSERT of a submitted form an order line creates, for db_q(): complete,
 * submitted now, its origin from the order row (pg_order_form_origin()).
 * Pure.
 *
 * @param int    $page_id        the custom form page
 * @param string $user_id        the buyer's user, '' for none
 * @param string $contact_id     the buyer's contact
 * @param string $reference_code the new form's reference code
 * @param array  $origin         pg_order_form_origin()
 * @param int    $order_item_id  the line that makes it, 0 to leave the column out
 * @return array array('sql' => string, 'params' => array)
 */
function pg_order_form_insert_query($page_id, $user_id, $contact_id, $reference_code, array $origin, $order_item_id = 0)
{
    $made_by = ((int) $order_item_id > 0);

    return array(
        'sql' => "INSERT INTO forms (
                page_id,
                complete,
                user_id,
                contact_id,
                reference_code,
                tracking_code,
                affiliate_code,
                http_referer,
                ip_address,
                submitted_timestamp,
                last_modified_user_id,
                last_modified_timestamp" . ($made_by ? ', made_by_order_item_id' : '') . ")
            VALUES (?, '1', ?, ?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP()" . ($made_by ? ', ?' : '') . ")",
        'params' => array_merge(array(
            (string) (int) $page_id,
            (string) $user_id,
            (string) $contact_id,
            (string) $reference_code,
            (string) ($origin['tracking_code'] ?? ''),
            (string) ($origin['affiliate_code'] ?? ''),
            (string) ($origin['http_referer'] ?? ''),
            (string) (int) ($origin['ip_address'] ?? 0),
            (string) $user_id,
        ), $made_by ? array((string) (int) $order_item_id) : array()),
    );
}

/**
 * Who gets the submitter e-mail of a form an order line created: the
 * billing address, then the line's watcher when one was found; each gets a
 * copy of their own. An order may hold no billing e-mail address, and an
 * empty address is nobody to write to. Pure.
 *
 * @param string $billing_email_address
 * @param array  $watcher               pg_order_line_watcher()
 * @return string[]
 */
function pg_order_form_submitter_addresses($billing_email_address, array $watcher)
{
    $addresses = array();

    if (trim((string) $billing_email_address) !== '') {
        $addresses[] = $billing_email_address;
    }

    if (!empty($watcher['id']) && (trim((string) $watcher['email_address']) !== '')) {
        $addresses[] = $watcher['email_address'];
    }

    return $addresses;
}

/**
 * Who gets the administrator e-mail of a form an order line created: the
 * addresses of the chosen options, each once, then the page's to address
 * when it is not among them. Pure.
 *
 * @param string[] $option_addresses in field order
 * @param string   $to               custom_form_pages.administrator_email_to_email_address
 * @return string[]
 */
function pg_order_form_admin_addresses(array $option_addresses, $to)
{
    $addresses = array();

    foreach ($option_addresses as $address) {
        if (!in_array($address, $addresses)) {
            $addresses[] = $address;
        }
    }

    if (($to != '') && !in_array($to, $addresses)) {
        $addresses[] = $to;
    }

    return $addresses;
}

/**
 * For a line whose product creates a submitted form: creates it on the
 * product's custom form page with the product's create fields (variables
 * filled from the order and the unit's product form), then sends the page's
 * submitter e-mail (to the billing address and the watcher) and
 * administrator e-mail, starts the page's custom_form_submitted campaigns
 * and announces form.submitted. Its tracking and affiliate codes, referrer and IP address come
 * from the order row, so the visitor's request is not needed.
 *
 * @param array      $line            product_id, submit_form_custom_form_page_id,
 *                                    order_item_id
 * @param array      $order           id, order_number, user_id, contact_id, billing_email_address
 * @param array      $variable_fields pg_order_line_variable_fields()
 * @param array|null $product_form    the unit's product form fields, null for none
 * @param array      $watcher         pg_order_line_watcher()
 * @param bool       $pretty_urls     whether the form page uses pretty URLs
 * @param int        $product_form_number the unit whose product form fills the
 *                                    form (pg_order_product_form_number()), 0 for none;
 *                                    a File Upload field takes that unit's file
 * @return int the created submitted form's id, 0 when the page is not a form page
 */
function pg_order_complete_line_form_create(array $line, array $order, array $variable_fields, $product_form, array $watcher, $pretty_urls, $product_form_number = 0)
{
    $page_id = (int) $line['submit_form_custom_form_page_id'];

    $custom_form_page = db_item(
        "SELECT
            page.page_id AS id,
            custom_form_pages.form_name,
            custom_form_pages.submitter_email,
            custom_form_pages.submitter_email_from_email_address,
            custom_form_pages.submitter_email_subject,
            custom_form_pages.submitter_email_format,
            custom_form_pages.submitter_email_body,
            custom_form_pages.submitter_email_page_id,
            custom_form_pages.administrator_email,
            custom_form_pages.administrator_email_to_email_address,
            custom_form_pages.administrator_email_bcc_email_address,
            custom_form_pages.administrator_email_subject,
            custom_form_pages.administrator_email_format,
            custom_form_pages.administrator_email_body,
            custom_form_pages.administrator_email_page_id
        FROM page
        LEFT JOIN custom_form_pages ON page.page_id = custom_form_pages.page_id
        WHERE
            (page.page_id = '$page_id')
            AND " . pg_form_page_sql('page'));

    if (empty($custom_form_page['id'])) {
        return 0;
    }

    $billing_email_address = $order['billing_email_address'];

    $reference_code = (string) generate_form_reference_code();
    $query = pg_order_form_insert_query($page_id, $order['user_id'], $order['contact_id'], $reference_code, pg_order_form_origin($order['id']),
        pg_schema_has('forms', 'made_by_order_item_id') ? (int) ($line['order_item_id'] ?? 0) : 0);
    db_q($query['sql'], $query['params']) or output_error('Query failed.');

    $submitted_form_id = mysqli_insert_id(db::$con);
    pg_record_revisions_forget($submitted_form_id);

    $submit_form_fields = db_items(
        "SELECT
            product_submit_form_fields.form_field_id,
            product_submit_form_fields.value,
            form_fields.name,
            form_fields.type,
            form_fields.multiple,
            form_fields.wysiwyg,
            form_fields.upload_folder_id
        FROM product_submit_form_fields
        LEFT JOIN form_fields ON product_submit_form_fields.form_field_id = form_fields.id
        WHERE
            (form_fields.id IS NOT NULL)
            AND (product_submit_form_fields.product_id = '" . (int) $line['product_id'] . "')
            AND (product_submit_form_fields.action = 'create')
            AND (form_fields.type != 'information')");

    $option_addresses = array();

    foreach ($submit_form_fields as $submit_form_field) {
        // A File Upload field gets a copy of the file the unit's product form
        // answer holds (its value names that field, ^^photo^^), a file of the
        // submission's own: deleting the order's file or the form's never
        // takes the other.
        if ($submit_form_field['type'] == 'file upload') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

            pg_pfu_copy_to_submission(
                $submitted_form_id,
                $submit_form_field,
                $submit_form_field['value'],
                isset($line['order_item_id']) ? (int) $line['order_item_id'] : 0,
                (int) $product_form_number,
                (int) $order['user_id']);

            continue;
        }

        $values = pg_order_line_fill_field_values($submit_form_field['value'], $variable_fields, $product_form, $submit_form_field);
        $form_data_type = pg_order_form_data_type($submit_form_field['type'], $submit_form_field['wysiwyg']);

        foreach ($values as $value) {
            db(
                "INSERT INTO form_data (
                    form_id,
                    form_field_id,
                    data,
                    name,
                    type)
                VALUES (
                    '$submitted_form_id',
                    '" . $submit_form_field['form_field_id'] . "',
                    '" . escape($value) . "',
                    '" . escape($submit_form_field['name']) . "',
                    '$form_data_type')");
        }

        // A chosen option of a pick list, radio button or check box may name
        // an administrator to e-mail.
        if (in_array($submit_form_field['type'], array('pick list', 'radio button', 'check box'), true)) {
            $option_addresses = array_merge($option_addresses, db_values(
                "SELECT email_address
                FROM form_field_options
                WHERE
                    (form_field_id = '" . $submit_form_field['form_field_id'] . "')
                    AND (email_address != '')
                    AND (value IN ('" . implode("', '", array_map('escape', $values)) . "'))"));
        }
    }

    if ($pretty_urls == true) {
        update_submitted_form_address_name($submitted_form_id);
    }

    if ($custom_form_page['submitter_email'] == 1) {
        $submitter_email_format = $custom_form_page['submitter_email_format'];

        $from_email_address = ($custom_form_page['submitter_email_from_email_address'] != '')
            ? $custom_form_page['submitter_email_from_email_address']
            : EMAIL_ADDRESS;

        // A separate e-mail to each address, so they do not see each other's.
        foreach (pg_order_form_submitter_addresses($billing_email_address, $watcher) as $to_email_address) {
            // The signed links (^^email_preferences_url^^, ^^confirm_subscription_url^^)
            // go into the billing address's own copy only; a watcher's copy gets them empty.
            // The order's form has no contact of its own, so there is no confirmation link.
            if ($to_email_address == $billing_email_address) {
                pg_cf_mail_links_context(array(
                    'email_address' => $billing_email_address,
                    'contact_id' => 0,
                    'custom_form_page_id' => $page_id,
                    'form_id' => (int) $submitted_form_id));
            } else {
                pg_cf_mail_links_context(false);
            }

            $mail_link_values = pg_cf_mail_link_values();

            // In the order's or the page's language, else the site's.
            list($subject, $body, $subject_name) = pg_site_lang(function () use ($custom_form_page, $page_id, $submitted_form_id, $submitter_email_format, $mail_link_values) {
                // The link fields go into the template before the submitted values, so a
                // value holding "[[" or "]]" cannot open or close a block around other text.
                $subject = get_variable_submitted_form_data_for_content($page_id, $submitted_form_id, pg_cf_fill_mail_links(pg_tr_text((string) $custom_form_page['submitter_email_subject']), $mail_link_values, 'plain_text'), false);

                if ($submitter_email_format == 'plain_text') {
                    // An empty body becomes the list of the form's fields (pg_cf_email_body_or_default()).
                    $body = get_variable_submitted_form_data_for_content($page_id, $submitted_form_id, pg_cf_fill_mail_links(pg_cf_email_body_or_default($page_id, (string) pg_tr_text((string) $custom_form_page['submitter_email_body']), true), $mail_link_values, 'plain_text'), false);
                } else {
                    require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_page_failed.php');

                    $body = pg_mail_page_body($subject, function () use ($custom_form_page, $submitted_form_id, $mail_link_values) {
                        $body = pg_tr_email(get_page_content($custom_form_page['submitter_email_page_id'], '', '', 'preview', true, array('email_sent' => true, 'form_id' => $submitted_form_id)));

                        // Bare link fields only: the body already holds the submitted values.
                        return pg_cf_fill_mail_link_tokens($body, $mail_link_values, 'html');
                    });
                }

                return array($subject, $body, pg_tr_text((string) $custom_form_page['form_name']));
            }, true);

            if ($body === null) {
                pg_cf_mail_links_context(false);
                continue;
            }

            email(array(
                'to' => $to_email_address,
                'from_name' => ORGANIZATION_NAME,
                'from_email_address' => $from_email_address,
                'subject' => pg_cf_form_mail_subject($subject, $subject_name),
                'format' => $submitter_email_format,
                'body' => $body,
                // A signed link stays out of the failure log and the delivery-failed notice.
                'secret' => pg_cf_mail_links_in($subject . $body, $mail_link_values),
                'source' => 'order:' . (int) $order['id'],
                'queue' => true));

            pg_cf_mail_links_context(false);
        }
    }

    $administrator_email_addresses = pg_order_form_admin_addresses($option_addresses, $custom_form_page['administrator_email_to_email_address']);
    $administrator_email_bcc_email_address = $custom_form_page['administrator_email_bcc_email_address'];

    if (($custom_form_page['administrator_email'] == 1) && (($administrator_email_bcc_email_address != '') || (count($administrator_email_addresses) > 0))) {
        $administrator_email_format = $custom_form_page['administrator_email_format'];

        // The administrator's e-mail in the site's own language, whatever
        // language the order was placed in.
        list($subject, $body) = pg_staff_lang(function () use ($custom_form_page, $page_id, $submitted_form_id, $administrator_email_format) {
            // The signed links belong to the buyer alone: empty in the administrator's
            // e-mail, filled into the template before the submitted values go in.
            $subject = pg_cf_fill_mail_links($custom_form_page['administrator_email_subject'], array(), 'plain_text');
            $subject = get_variable_submitted_form_data_for_content($page_id, $submitted_form_id, $subject, false);

            if ($administrator_email_format == 'plain_text') {
                // An empty body becomes the list of the form's fields (pg_cf_email_body_or_default()).
                $body = get_variable_submitted_form_data_for_content($page_id, $submitted_form_id, pg_cf_fill_mail_links(pg_cf_email_body_or_default($page_id, $custom_form_page['administrator_email_body']), array(), 'plain_text'), false);
            } else {
                require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_page_failed.php');

                $body = pg_mail_page_body($subject, function () use ($custom_form_page, $submitted_form_id) {
                    $body = get_page_content($custom_form_page['administrator_email_page_id'], '', '', 'preview', true, array('email_sent' => true, 'form_id' => $submitted_form_id));

                    return pg_cf_fill_mail_link_tokens($body, array(), 'html');
                });
            }

            return array($subject, $body);
        });

        if ($body !== null) {
            // Sent from this site with a reply-to of the buyer: a mail provider
            // using DMARC refuses mail from the buyer's own domain.
            email(array(
                'to' => $administrator_email_addresses,
                'bcc' => $administrator_email_bcc_email_address,
                'from_name' => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'reply_to' => $billing_email_address,
                'subject' => pg_cf_form_mail_subject($subject, $custom_form_page['form_name']),
                'format' => $administrator_email_format,
                'body' => $body,
                'source' => 'order:' . (int) $order['id'],
                'queue' => true));
        }
    }

    create_auto_email_campaigns(array(
        'action' => 'custom_form_submitted',
        'action_item_id' => $page_id,
        'contact_id' => $order['contact_id']));

    // Announced as a sent form is (custom_form.php), once for the record
    // made: a flow, a webhook or a satisfaction survey waiting for the form
    // hears of it, and source lets them leave an order's records out.
    pg_announce('form.submitted', array(
        'id'             => (int) $submitted_form_id,
        'form_id'        => $page_id,
        'form_name'      => (string) $custom_form_page['form_name'],
        'reference_code' => $reference_code,
        'contact_id'     => ((int) $order['contact_id'] > 0) ? (int) $order['contact_id'] : null,
        'source'         => 'order',
        'order_id'       => (int) $order['id'],
        'order_number'   => pg_event_number($order['order_number'] ?? ''),
        'order_item_id'  => (int) ($line['order_item_id'] ?? 0),
    ));

    return (int) $submitted_form_id;
}

/**
 * Makes the line's watcher a watcher of the unit's submitted form on the
 * product's add comment page, when that page is a form item view with
 * comments and a watcher e-mail, and the user is not one already.
 *
 * @param array $line              add_comment_page_id
 * @param array $watcher           pg_order_line_watcher()
 * @param int   $submitted_form_id the unit's created or updated form, 0 for none
 * @return void
 */
function pg_order_complete_line_watcher(array $line, array $watcher, $submitted_form_id)
{
    if (empty($watcher['id']) || !$line['add_comment_page_id']) {
        return;
    }

    $page_id = db_value(
        "SELECT page_id
        FROM page
        WHERE
            (page_id = '" . (int) $line['add_comment_page_id'] . "')
            AND (page_type = 'form item view')
            AND (comments = '1')
            AND (comments_watcher_email_page_id != '0')");

    if (!$page_id) {
        return;
    }

    $user_id = (int) $watcher['id'];
    $submitted_form_id = (int) $submitted_form_id;

    if (db_value(
        "SELECT COUNT(*)
        FROM watchers
        WHERE
            (user_id = '$user_id')
            AND (page_id = '$page_id')
            AND (item_id = '$submitted_form_id')
            AND (item_type = 'submitted_form')") == 0
    ) {
        db(
            "INSERT INTO watchers (
                user_id,
                page_id,
                item_id,
                item_type)
            VALUES (
                '$user_id',
                '$page_id',
                '$submitted_form_id',
                'submitted_form')");
    }
}

/**
 * Starts the order_completed auto e-mail campaigns of the order's contact.
 * They name the order, so its cancellation finds those still waiting
 * (pg_order_state_mails_withdraw()).
 *
 * @param int $contact_id the order's contact
 * @param int $order_id
 * @return void
 */
function pg_order_complete_campaigns($contact_id, $order_id)
{
    create_auto_email_campaigns(array(
        'action' => 'order_completed',
        'order_id' => (int) $order_id,
        'contact_id' => $contact_id));
}

/**
 * How many submitted forms or comments an order line makes: one per unit
 * when the product's quantity type says so, else one. The submit form
 * quantity type applies to the add comment feature too. Pure.
 *
 * @param string $quantity_type products.submit_form_quantity_type
 * @param int    $quantity      the line's quantity
 * @return int
 */
function pg_order_line_unit_count($quantity_type, $quantity)
{
    return ($quantity_type == 'One Form per Quantity') ? (int) $quantity : 1;
}

/**
 * The submitted form a unit's e-mailed page content names: the unit's own
 * created or updated form, else the first unit's; 0 for none. Pure.
 *
 * @param int   $quantity_number
 * @param array $forms           quantity number => array('id', 'type' => 'created'|'updated')
 * @return int
 */
function pg_order_line_unit_form($quantity_number, array $forms)
{
    if (($quantity_number != 1) && isset($forms[$quantity_number])) {
        return (int) $forms[$quantity_number]['id'];
    }

    return isset($forms[1]) ? (int) $forms[1]['id'] : 0;
}

/**
 * What a unit's comment is attached to: on a form item view the unit's
 * created or updated submitted form, else nothing. Null when the product adds
 * a comment only for an updated form and the unit's form was not updated.
 * Pure.
 *
 * @param string     $page_type          the add comment page's type
 * @param array|null $form               the unit's array('id', 'type'), null for none
 * @param bool       $only_for_update    products.add_comment_only_for_submit_form_update
 * @return array|null array('item_id', 'item_type', 'updated')
 */
function pg_order_line_comment_target($page_type, $form, $only_for_update)
{
    $submitted_form_id = isset($form['id']) ? (int) $form['id'] : 0;
    $updated = isset($form['type']) && ($form['type'] == 'updated');

    if ($only_for_update && !$updated) {
        return null;
    }

    if (($page_type == 'form item view') && $submitted_form_id) {
        return array('item_id' => $submitted_form_id, 'item_type' => 'submitted_form', 'updated' => $updated);
    }

    return array('item_id' => 0, 'item_type' => '', 'updated' => $updated);
}

/**
 * Adds the order line's comments to the product's add comment page, one per
 * unit or one per line, attached to the unit's submitted form on a form item
 * view, and sends the comment e-mails.
 *
 * @param array $line            add_comment, add_comment_page_id, add_comment_name,
 *                               add_comment_message, add_comment_only_for_submit_form_update,
 *                               submit_form_quantity_type, quantity
 * @param array $variable_fields pg_order_line_variable_fields()
 * @param array $product_forms   pg_order_line_product_form_fields()
 * @param array $forms           quantity number => array('id', 'type' => 'created'|'updated')
 * @return void
 */
function pg_order_complete_line_comments(array $line, array $variable_fields, array $product_forms, array $forms)
{
    if (!$line['add_comment'] || !$line['add_comment_page_id']) {
        return;
    }

    $page = db_item(
        "SELECT
            page_id AS id,
            page_type AS type,
            comments_submitter_email_page_id,
            comments_watcher_email_page_id
        FROM page
        WHERE page_id = '" . (int) $line['add_comment_page_id'] . "'");

    if (empty($page['id'])) {
        return;
    }

    $page_id = (int) $page['id'];
    $form_item_view = ($page['type'] == 'form item view');
    $number_of_comments = pg_order_line_unit_count($line['submit_form_quantity_type'], $line['quantity']);

    for ($quantity_number = 1; $quantity_number <= $number_of_comments; $quantity_number++) {
        $target = pg_order_line_comment_target(
            $page['type'],
            isset($forms[$quantity_number]) ? $forms[$quantity_number] : null,
            (bool) $line['add_comment_only_for_submit_form_update']);

        if ($target === null) {
            continue;
        }

        $item_id = $target['item_id'];
        $item_type = $target['item_type'];

        // An updated form is likely ordered again to open its comments, so
        // records that close them are removed.
        if ($form_item_view && $target['updated']) {
            db(
                "DELETE FROM allow_new_comments_for_items
                WHERE
                    (page_id = '$page_id')
                    AND (item_id = '$item_id')
                    AND (item_type = 'submitted_form')");
        }

        $product_form_number = pg_order_product_form_number($quantity_number, $product_forms);
        $product_form = $product_form_number ? $product_forms[$product_form_number] : null;

        $name = pg_order_line_fill($line['add_comment_name'], $variable_fields, $product_form);
        $message = pg_order_line_fill($line['add_comment_message'], $variable_fields, $product_form);

        db(
            "INSERT INTO comments (
                page_id,
                item_id,
                item_type,
                name,
                message,
                published,
                created_timestamp,
                last_modified_timestamp)
             VALUES (
                '$page_id',
                '$item_id',
                '$item_type',
                '" . e($name) . "',
                '" . e($message) . "',
                '1',
                UNIX_TIMESTAMP(),
                UNIX_TIMESTAMP())");

        $comment_id = mysqli_insert_id(db::$con);

        // Scheduled comments set to be cancelled by a new comment are cancelled.
        db(
            "UPDATE comments
            SET
                publish_date_and_time = '',
                publish_cancel = ''
            WHERE
                (publish_cancel = '1')
                AND (page_id = '$page_id')
                AND (item_id = '$item_id')
                AND (item_type = '$item_type')");

        // The submitted form's comment count and newest comment follow.
        if ($item_id) {
            pg_comment_refresh_record_info($page_id, $item_type, $item_id);
        }

        // The comment is published at once.
        pg_page_cache_mark_dirty();

        send_comment_email_to_administrators($comment_id);

        pg_comment_announce($comment_id);
    }
}

/**
 * The blind copy address of a product's e-mailed page: the product's own,
 * else the store's. Pure.
 *
 * @param string $product_bcc   products.email_bcc
 * @param string $store_address ECOMMERCE_EMAIL_ADDRESS
 * @return string
 */
function pg_order_email_page_bcc($product_bcc, $store_address)
{
    return ($product_bcc != '') ? $product_bcc : $store_address;
}

/**
 * E-mails the product's page to the order's billing address, with the
 * order's variables, the product form answers and the submitted form values
 * filled in; a "Start Quantity Row" / "End Quantity Row" comment pair repeats
 * its content once per unit with that unit's answers.
 *
 * @param array  $line                  email_page, email_bcc, submit_form_custom_form_page_id, quantity
 * @param string $billing_email_address the order's billing e-mail address
 * @param array  $variable_fields       pg_order_line_variable_fields()
 * @param array  $product_forms         pg_order_line_product_form_fields()
 * @param array  $forms                 quantity number => array('id', 'type' => 'created'|'updated')
 * @return void
 */
function pg_order_complete_line_email_page(array $line, $billing_email_address, array $variable_fields, array $product_forms, array $forms)
{
    // A counter sale to a walk-in, or to a contact without an e-mail
    // address, has nobody to send the page to.
    if (!$line['email_page'] || (trim((string) $billing_email_address) === '')) {
        return;
    }

    $page_id = (int) $line['email_page'];

    if (!pg_order_mail_page_exists($page_id, pg_log_lang(array('string' => 'E-mail Additional Page to Customer')))) {
        return;
    }

    $form_page_id = $line['submit_form_custom_form_page_id'];
    $first_product_form = isset($product_forms[1]) ? $product_forms[1] : null;

    $subject = db_value("SELECT page_title FROM page WHERE page_id = '$page_id'");

    if ($subject == '') {
        $subject = lang('Product Information');
    } else {
        $subject = pg_order_line_fill(pg_tr_text($subject, 'text', 'seo'), $variable_fields, $first_product_form);

        if (isset($forms[1])) {
            $subject = get_variable_submitted_form_data_for_content($form_page_id, $forms[1]['id'], $subject, false);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_page_failed.php');

    // In the language of the order, before the customer's own values go in.
    $body = pg_mail_page_body($subject, function () use ($page_id) {
        return pg_tr_email(pg_mail_decode_merge_fields(get_page_content($page_id, '', '', 'preview', true, array('email_sent' => true))));
    });

    if ($body === null) {
        return;
    }

    // Order-level variables, inside and outside the quantity rows.
    $body = replace_variables(array(
        'content' => $body,
        'fields' => $variable_fields,
        'format' => 'html'));

    preg_match_all('/<!-- Start Quantity Row -->(.*?)<!-- End Quantity Row -->/si', $body, $matches, PREG_SET_ORDER);

    foreach ($matches as $match) {
        $content = '';

        for ($quantity_number = 1; $quantity_number <= $line['quantity']; $quantity_number++) {
            $quantity_content = $match[1];

            $product_form_number = pg_order_product_form_number($quantity_number, $product_forms);

            if ($product_form_number) {
                $quantity_content = replace_variables(array(
                    'content' => $quantity_content,
                    'fields' => $product_forms[$product_form_number],
                    'format' => 'html'));
            }

            $submitted_form_id = pg_order_line_unit_form($quantity_number, $forms);

            if ($submitted_form_id) {
                $quantity_content = get_variable_submitted_form_data_for_content($form_page_id, $submitted_form_id, $quantity_content);
            }

            $content .= $quantity_content;
        }

        $body = str_replace($match[0], $content, $body);
    }

    // The first unit's answers outside the quantity rows, or for a page that has none.
    if ($first_product_form !== null) {
        $body = replace_variables(array(
            'content' => $body,
            'fields' => $first_product_form,
            'format' => 'html'));
    }

    if (isset($forms[1])) {
        $body = get_variable_submitted_form_data_for_content($form_page_id, $forms[1]['id'], $body);
    }

    email(array(
        'to' => $billing_email_address,
        'bcc' => pg_order_email_page_bcc($line['email_bcc'], ECOMMERCE_EMAIL_ADDRESS),
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => $subject,
        'format' => 'html',
        'body' => $body,
        'source' => 'order',
        'queue' => true
    ));
}

/**
 * Starts the product_ordered auto e-mail campaigns of the line's product,
 * naming the order as pg_order_complete_campaigns() does, and the flows that
 * wait for an ordered product (pg_order_product_ordered_event()). Once for each
 * product of an order: a product on two lines (other choices, another
 * recipient) is written about once.
 *
 * @param array $line       product_id, product_name, short_description, quantity
 * @param int   $contact_id the order's contact
 * @param int   $order_id
 * @param array $done       the products the order's lines before it told of, as
 *                          keys; the line's product joins them
 * @return void
 */
function pg_order_complete_line_campaigns(array $line, $contact_id, $order_id, array &$done)
{
    $product_id = (int) $line['product_id'];

    if (isset($done[$product_id])) {
        return;
    }

    $done[$product_id] = true;

    create_auto_email_campaigns(array(
        'action' => 'product_ordered',
        'order_id' => (int) $order_id,
        'action_item_id' => $line['product_id'],
        'contact_id' => $contact_id));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_flow_starts.php');
    pg_order_product_ordered_event($line, $order_id);
}

/**
 * The one rule of whose a contact's counter sales are: the SQL expression of
 * the account that holds their rights, the contact's account with the lowest
 * user_id; NULL for a contact without an account. The single order
 * (pg_order_rights_user_id()) and every list read it. Pure.
 *
 * @param string $contact_sql the contact's id in SQL: a quoted id or a column
 * @return string
 */
function pg_order_rights_contact_account_sql($contact_sql)
{
    return "(SELECT MIN(rights_account.user_id) FROM user AS rights_account WHERE rights_account.user_contact = " . $contact_sql . ")";
}

/**
 * The account an order's rights belong to: what its lines grant (folder
 * access, the store's private folder, reward points) and what a
 * cancellation or a refunded return takes back. A site order's is its
 * user_id, the buyer who checked out. A counter sale's user_id is the
 * operator who rang it up, so its rights go to the buyer's account instead:
 * the account of the order's contact (pg_order_rights_contact_account_sql()),
 * none for a walk-in sale, a contact without an account or a sale made to
 * whoever had the contact's number before.
 *
 * @param array $order user_id, type and contact_id; type and contact_id are
 *                     read by id when the row given lacks them
 * @return int the account, 0 for none
 */
function pg_order_rights_user_id(array $order)
{
    if (!array_key_exists('type', $order) || !array_key_exists('contact_id', $order)) {
        $row = pg_schema_has('orders', 'type')
            ? db_item("SELECT type, contact_id FROM orders WHERE id = '" . (int) ($order['id'] ?? 0) . "' LIMIT 1")
            : null;
        $order += is_array($row) ? $row : array('type' => '', 'contact_id' => 0);
    }

    if ((string) $order['type'] !== 'local') {
        return max(0, (int) ($order['user_id'] ?? 0));
    }

    $contact_id = (int) $order['contact_id'];

    // A sale without a number is being made now.
    if ((pg_contact_since($contact_id) > 0) && ((int) ($order['id'] ?? 0) > 0)
        && !pg_contact_since_holds($contact_id, (int) db_value("SELECT order_date FROM orders WHERE id = '" . (int) $order['id'] . "'"))) {
        return 0;
    }

    return ($contact_id > 0)
        ? (int) db_value("SELECT " . pg_order_rights_contact_account_sql("'" . $contact_id . "'"))
        : 0;
}

/**
 * The contact whose counter sales are the account's
 * (pg_order_rights_contact_account_sql()): the account's own contact, 0 when
 * it has none or another account holds their rights.
 *
 * @param int $user_id
 * @return int
 */
function pg_order_rights_sales_contact_id($user_id)
{
    return (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . (int) $user_id . "' AND user_contact > 0 AND user_id = " . pg_order_rights_contact_account_sql('user.user_contact') . " LIMIT 1");
}

/**
 * The contact an order's membership belongs to: the one of the account the
 * order went to, which decides what a signed-in member may open. A guest's
 * order that auto-registration linked to an account by its e-mail address
 * keeps the contact made at checkout, so its days would never reach the
 * member. Without an account, or one without a contact, the order's own.
 *
 * @param int|string $user_id    the order's account, 0 or '' for none
 * @param int|string $contact_id the order's contact
 * @return int
 */
function pg_order_rights_contact_id($user_id, $contact_id)
{
    $account_contact_id = ((int) $user_id > 0)
        ? (int) db_value("SELECT contacts.id FROM user INNER JOIN contacts ON contacts.id = user.user_contact WHERE user.user_id = '" . (int) $user_id . "' LIMIT 1")
        : 0;

    return ($account_contact_id > 0) ? $account_contact_id : (int) $contact_id;
}

/**
 * Puts the contact whose membership an order renewed into the membership
 * contact group, when one is selected: the order's own contact with the
 * groups its lines collected, another one (the account's) at once.
 *
 * @param int        $member_contact_id pg_order_rights_contact_id()
 * @param int|string $contact_id        the order's contact
 * @param array      $contact_groups    the groups collected for the order's contact
 * @return array the groups to join the order's contact to
 */
function pg_order_membership_group_join($member_contact_id, $contact_id, array $contact_groups)
{
    if (MEMBERSHIP_CONTACT_GROUP_ID == 0) {
        return $contact_groups;
    }

    if ((int) $member_contact_id !== (int) $contact_id) {
        pg_audience_door_join($member_contact_id, (int) MEMBERSHIP_CONTACT_GROUP_ID);
    } elseif (in_array(MEMBERSHIP_CONTACT_GROUP_ID, $contact_groups) == false) {
        $contact_groups[] = MEMBERSHIP_CONTACT_GROUP_ID;
    }

    return $contact_groups;
}

/**
 * Puts the other contacts on a renewed member's ID that share its end into
 * the membership contact group, at once: the renewal moved them along, and
 * the daily membership job had taken them out when the membership ended.
 *
 * @param int $contact_id the contact whose membership was renewed
 * @return void
 */
function pg_order_membership_others_join($contact_id)
{
    if (MEMBERSHIP_CONTACT_GROUP_ID == 0) {
        return;
    }

    $member = db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . (int) $contact_id . "'");

    // An empty member ID is no membership: it would match every contact
    // without one.
    if (!is_array($member) || (trim((string) $member['member_id']) === '')) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');

    $contacts = db_items("SELECT id, expiration_date FROM contacts WHERE member_id = '" . e($member['member_id']) . "'");

    foreach (pg_order_membership_joining($contact_id, $member['expiration_date'], $contacts) as $joining_id) {
        if ($joining_id !== (int) $contact_id) {
            pg_order_membership_group_join($joining_id, 0, array());
        }
    }
}

/**
 * The SQL condition on orders matching every order whose rights belong to
 * the account (pg_order_rights_user_id()): its site orders, and the counter
 * sales whose rights it holds (pg_order_rights_sales_contact_id()). One
 * query: a caller builds it once an account.
 *
 * @param int $user_id
 * @return string
 */
function pg_order_rights_orders_sql($user_id)
{
    return pg_order_account_orders_sql($user_id, pg_schema_has('orders', 'type') ? pg_order_rights_sales_contact_id($user_id) : 0);
}

/**
 * The SQL condition on orders matching what an account was given: its site
 * orders and every counter sale of its contact, also one whose rights another
 * account of the contact holds, but no goods sent again, which gave nothing.
 * It dates a course and holds up the end of a folder access the account has;
 * it shows no order (pg_order_rights_orders_sql()). Nor a counter sale that
 * is known to have given the account nothing (pg_order_merged_out_sql()).
 *
 * @param int $user_id
 * @return string
 */
function pg_order_given_orders_sql($user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    $contact_id = pg_schema_has('orders', 'type') ? (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . (int) $user_id . "' LIMIT 1") : 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_orders.php');

    return '(' . pg_order_account_orders_sql($user_id, $contact_id) . pg_order_gave_sql() . pg_order_merged_out_sql(array($contact_id), "'" . (int) $user_id . "'") . ')';
}

/**
 * The SQL condition on orders matching an account's site orders and the
 * counter sales of a contact.
 *
 * @param int $user_id
 * @param int $contact_id 0 for no counter sale
 * @return string
 */
function pg_order_account_orders_sql($user_id, $contact_id)
{
    $user_id = (int) $user_id;

    if (!pg_schema_has('orders', 'type')) {
        return "(orders.user_id = '" . $user_id . "')";
    }

    $site = "((orders.user_id = '" . $user_id . "') AND NOT (orders.type <=> 'local'))";

    return ((int) $contact_id > 0)
        ? "(" . $site . " OR ((orders.type = 'local') AND (orders.contact_id = '" . (int) $contact_id . "')" . pg_contact_since_sql('orders', $contact_id) . "))"
        : $site;
}

/**
 * The SQL condition on orders matching the account's order history, as My
 * Account lists it and the storefront API answers it: the orders whose rights
 * are the account's, placed ones only.
 *
 * @param int $user_id
 * @return string
 */
function pg_order_history_sql($user_id)
{
    return "(" . pg_order_rights_orders_sql($user_id) . " AND (orders.status IN ('complete', 'exported', 'cancelled')))";
}

/**
 * Gives the order's user private access for ever to the store's private
 * folder, when one is set: not over edit rights, nor over a private access
 * that already never ends (pg_order_folder_access_extends()).
 *
 * @param int $user_id the order's user, 0 or '' for none
 * @return void
 */
function pg_order_complete_private_access($user_id)
{
    if (!$user_id || !ECOMMERCE_PRIVATE_FOLDER_ID) {
        return;
    }

    $result = db_q(
        "SELECT
            aclfolder_rights AS rights,
            expiration_date
        FROM aclfolder
        WHERE
            (aclfolder_user = ?)
            AND (aclfolder_folder = ?)",
        array((string) $user_id, (string) ECOMMERCE_PRIVATE_FOLDER_ID)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    // $row is null when the user has no row for this folder yet.
    $rights = isset($row['rights']) ? $row['rights'] : '';
    $expiration_date = isset($row['expiration_date']) ? $row['expiration_date'] : '';

    if (!pg_order_folder_access_extends($rights, $expiration_date) || pg_order_folder_access_closed(ECOMMERCE_PRIVATE_FOLDER_ID)) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_right_write.php');
    pg_folder_right_write($user_id, ECOMMERCE_PRIVATE_FOLDER_ID, 1) or output_error('Query failed.');
}

/**
 * The reward points an order line gives: the product's points times the
 * quantity while the reward program is on. Pure.
 *
 * @param array $line       reward_points, quantity
 * @param bool  $program_on ECOMMERCE_REWARD_PROGRAM
 * @return int
 */
function pg_order_line_reward_points(array $line, $program_on)
{
    if (!$program_on) {
        return 0;
    }

    return (int) $line['reward_points'] * (int) $line['quantity'];
}

/**
 * The membership end the reward program gives: lifetime ('0000-00-00') when
 * it gives 0 days or the contact is a lifetime member already
 * (pg_order_membership_lifetime()), else the days added to the current end
 * that counts (pg_order_membership_counted_end()) when it is still ahead,
 * otherwise to today. Pure.
 *
 * @param string $end       the contact's expiration date, '' for none
 * @param int    $days      ECOMMERCE_REWARD_PROGRAM_MEMBERSHIP_DAYS
 * @param string $today     Y-m-d
 * @param string $member_id the contact's member id, '' for none
 * @return string Y-m-d
 */
function pg_order_reward_membership_until($end, $days, $today, $member_id = '')
{
    if (($days == 0) || pg_order_membership_lifetime($member_id, $end)) {
        return '0000-00-00';
    }

    return pg_order_extended_until(pg_order_membership_counted_end($member_id, $end), $days, 1, $today);
}

/**
 * Is the contact a lifetime member: a member id and no end date ('',
 * '0000-00-00' or NULL)? A contact without a member id has no membership,
 * whatever its date column holds. Pure.
 *
 * @param mixed $member_id contacts.member_id
 * @param mixed $end       contacts.expiration_date
 * @return bool
 */
function pg_order_membership_lifetime($member_id, $end)
{
    if (trim((string) $member_id) === '') {
        return false;
    }

    $end = trim((string) $end);

    return ($end === '') || ($end === '0000-00-00');
}

/**
 * The end new membership days are added to: the contact's own, or none ('')
 * for a contact without a member id, who has no membership. Staff clear a
 * leaver's member id and the end date stays on the contact. Pure.
 *
 * @param mixed $member_id contacts.member_id
 * @param mixed $end       contacts.expiration_date
 * @return string Y-m-d, '' for none
 */
function pg_order_membership_counted_end($member_id, $end)
{
    return (trim((string) $member_id) === '') ? '' : (string) $end;
}

/**
 * The membership end a renewal line gives: a lifetime member stays lifetime
 * ('0000-00-00': a renewal never shortens what the member had), anybody else
 * gets days x quantity (pg_order_extended_until()) from the end that counts
 * (pg_order_membership_counted_end()). Pure.
 *
 * @param mixed  $member_id the contact's member id before the order, '' for none
 * @param mixed  $end       the contact's expiration date
 * @param int    $days      days one unit gives
 * @param int    $quantity  units bought
 * @param string $today     Y-m-d
 * @return string Y-m-d
 */
function pg_order_membership_renewal_until($member_id, $end, $days, $quantity, $today)
{
    if (pg_order_membership_lifetime($member_id, $end)) {
        return '0000-00-00';
    }

    return pg_order_extended_until(pg_order_membership_counted_end($member_id, $end), $days, $quantity, $today);
}

/**
 * Which other contacts with the buyer's member id a renewal moves: every one
 * when the membership never ends, else those whose own end comes sooner. A
 * renewal never shortens what a member had, so a lifetime one and a later
 * end stay. Pure.
 *
 * @param string $until pg_order_membership_renewal_until()
 * @return array sql (joined to the buyer's own condition with OR), params
 */
function pg_order_membership_others_sql($until)
{
    if ($until === '0000-00-00') {
        return array('sql' => ' OR 1 = 1', 'params' => array());
    }

    return array('sql' => " OR (expiration_date <> '0000-00-00' AND expiration_date < ?)", 'params' => array((string) $until));
}

/**
 * Whether an order's reward points took the balance to the program's goal:
 * the balance its own add left reaches the goal and the balance before it
 * did not. Pure.
 *
 * @param int $new_points the balance after this order's add
 * @param int $added      the points this order added
 * @param int $goal       ECOMMERCE_REWARD_PROGRAM_POINTS
 * @return bool
 */
function pg_order_reward_goal_crossed($new_points, $added, $goal)
{
    $new_points = (int) $new_points;

    return ($new_points >= (int) $goal) && (($new_points - (int) $added) < (int) $goal);
}

/**
 * Adds the order's reward points to its user and, when this order reaches
 * the program's goal for the first time, grants or extends the membership
 * (the order number becomes a member id the contact lacks) and e-mails the
 * reward page to the billing address.
 *
 * @param int    $user_id               the order's user, '' for none
 * @param int    $contact_id            the order's contact
 * @param int    $reward_points         the points the order's lines give
 * @param string $order_number
 * @param string $billing_email_address
 * @return bool true when the membership was granted or extended, so the
 *              caller adds the membership contact group
 */
function pg_order_complete_rewards($user_id, $contact_id, $reward_points, $order_number, $billing_email_address)
{
    if ((ECOMMERCE_REWARD_PROGRAM != true) || ($reward_points == 0) || ($user_id == '')) {
        return false;
    }

    // Added in place, so a conversion to store credit running at the same
    // moment is not overwritten. LAST_INSERT_ID() hands this request the
    // balance its own add left: two orders of one account completing at
    // once each see their own, so only one of them reaches the goal. A
    // balance read before the add let both see the same old balance, and
    // both granted the membership and mailed the reward page.
    db_q("UPDATE user SET user_reward_points = LAST_INSERT_ID(user_reward_points + ?) WHERE user_id = ?", array((int) $reward_points, (string) $user_id)) or output_error('Query failed.');

    // The account is gone: no balance, no goal.
    if (mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    $new_reward_points = (int) db_value("SELECT LAST_INSERT_ID()");

    // Only the order that reaches the goal completes its actions.
    if (!pg_order_reward_goal_crossed($new_reward_points, $reward_points, ECOMMERCE_REWARD_PROGRAM_POINTS)) {
        return false;
    }

    $membership = false;

    if (ECOMMERCE_REWARD_PROGRAM_MEMBERSHIP == true) {
        $result = db_q(
            "SELECT
                member_id,
                expiration_date
            FROM contacts
            WHERE id = ?",
            array((string) $contact_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $member_id = $row['member_id'];

        // A contact without a member id gets the order number as one.
        $audit_before = pg_audit_fetch('contacts', (int) $contact_id);

        if ($member_id == '') {
            db_q("UPDATE contacts SET member_id = ? WHERE id = ?", array((string) $order_number, (string) $contact_id)) or output_error('Query failed.');
        }

        $new_expiration_date = pg_order_reward_membership_until($row['expiration_date'], ECOMMERCE_REWARD_PROGRAM_MEMBERSHIP_DAYS, date('Y-m-d'), $member_id);

        db_q("UPDATE contacts SET expiration_date = ? WHERE id = ?", array((string) $new_expiration_date, (string) $contact_id)) or output_error('Query failed.');
        pg_audit_site_record('update', 'contacts', (int) $contact_id, $audit_before);

        $membership = true;
    }

    if (
        (ECOMMERCE_REWARD_PROGRAM_EMAIL == true)
        && (ECOMMERCE_REWARD_PROGRAM_EMAIL_PAGE_ID != 0)
        && (trim((string) $billing_email_address) !== '')
        && pg_order_mail_page_exists(ECOMMERCE_REWARD_PROGRAM_EMAIL_PAGE_ID, ECOMMERCE_REWARD_PROGRAM_EMAIL_SUBJECT)
    ) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_page_failed.php');

        // In the order's or the page's language, else the site's.
        list($subject, $body) = pg_site_lang(function () {
            $body = pg_mail_page_body(ECOMMERCE_REWARD_PROGRAM_EMAIL_SUBJECT, function () {
                return pg_tr_email(get_page_content(ECOMMERCE_REWARD_PROGRAM_EMAIL_PAGE_ID, '', '', 'preview', true, array('email_sent' => true)));
            });

            return array(pg_tr_text(ECOMMERCE_REWARD_PROGRAM_EMAIL_SUBJECT), $body);
        }, true);

        if ($body === null) {
            return $membership;
        }

        email(array(
            'to' => $billing_email_address,
            'bcc' => ECOMMERCE_REWARD_PROGRAM_EMAIL_BCC_EMAIL_ADDRESS,
            'from_name' => ORGANIZATION_NAME,
            'from_email_address' => EMAIL_ADDRESS,
            'subject' => $subject,
            'format' => 'html',
            'body' => $body,
            'source' => 'order',
            'queue' => true));
    }

    return $membership;
}

/**
 * Adds the order's contact to each contact group its lines and the reward
 * program collected, once, skipping a group that no longer exists, and
 * announces each join through the door helper.
 *
 * @param int   $contact_id
 * @param array $contact_groups contact group ids
 * @return void
 */
function pg_order_complete_contact_groups($contact_id, array $contact_groups)
{
    foreach ($contact_groups as $contact_group_id) {
        // skips a group filled by rules and a contact already in it, and
        // announces the join like every other door
        pg_audience_door_join($contact_id, (int) $contact_group_id);
    }
}

/**
 * Cancels the order_abandoned auto campaigns still waiting (ready or paused)
 * for this order or for the same customer (contact or billing address):
 * the customer has now completed an order.
 *
 * @param int    $order_id
 * @param int    $contact_id
 * @param string $billing_email_address
 * @return void
 */
function pg_order_complete_abandoned_campaigns($order_id, $contact_id, $billing_email_address)
{
    db_q(
        "UPDATE email_campaigns
        LEFT JOIN email_recipients ON email_campaigns.id = email_recipients.email_campaign_id
        SET
            email_campaigns.status = 'cancelled',
            email_campaigns.last_modified_user_id = '',
            email_campaigns.last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE
            (email_campaigns.action = 'order_abandoned')
            AND
            (
                (email_campaigns.status = 'ready')
                OR (email_campaigns.status = 'paused')
            )
            AND
            (
                (email_campaigns.order_id = ?)
                OR
                (
                    (email_recipients.contact_id = ?)
                    OR (" . pg_email_address_sql('email_recipients.email_address', $billing_email_address) . ")
                )
            )",
        array((string) $order_id, (string) $contact_id)) or output_error('Query failed.');
}

/**
 * The place an order writes on its visit: the billing city, state, zip code
 * and country, all four together, so no part of an earlier place stays
 * beside a new one; array() when the order holds none of them. Pure.
 *
 * @param array $billing city, state, zip_code, country
 * @return array column => value
 */
function pg_order_visit_place(array $billing)
{
    $place = array();

    foreach (array('city', 'state', 'zip_code', 'country') as $column) {
        $place[$column] = trim((string) ($billing[$column] ?? ''));
    }

    return (implode('', $place) === '') ? array() : $place;
}

/**
 * Marks the visit the order was placed in as one that completed an order:
 * its total grows by the order's, and the billing city, state, zip code and
 * country are kept; an order without them leaves the place the visit had
 * (pg_order_visit_place()). Nothing without visitor tracking or a visit (a bot, a
 * post without a page view first, a payment service's message).
 *
 * @param int   $visitor_id the visit's visitors.id, 0 for none
 * @param int   $total      the order's total in minor units
 * @param array $billing    city, state, zip_code, country
 * @return void
 */
function pg_order_complete_visitor($visitor_id, $total, array $billing)
{
    if ((VISITOR_TRACKING != true) || empty($visitor_id)) {
        return;
    }

    $place = pg_order_visit_place($billing);

    db_q(
        "UPDATE visitors
        SET
            order_completed = '1',
            order_total = order_total + ?," . (($place === array()) ? '' : "
            city = ?,
            state = ?,
            zip_code = ?,
            country = ?,") . "
            stop_timestamp = UNIX_TIMESTAMP()
        WHERE id = ?",
        array_merge(array((int) round($total)), array_values($place), array((string) $visitor_id))) or output_error('Query failed.');
}

/**
 * An order's amount as plain money text in the currency it is kept in: the
 * order's symbol and suffix (pg_order_money_symbol()), the base symbol when
 * none is given. The symbol is a character, never an HTML entity, which the
 * Site Log would escape and show as it is. The log line and the bell row it
 * goes on are read by staff, so its figures are the panel's.
 *
 * @param int|float  $amount      minor units of the order's currency
 * @param array|null $money       symbol and suffix (the suffix HTML-escaped
 *                                as pg_order_money_symbol() gives it); null
 *                                for the base currency
 * @param string     $base_symbol BASE_CURRENCY_SYMBOL
 * @return string
 */
function pg_order_complete_money_text($amount, $money, $base_symbol)
{
    $symbol = isset($money['symbol']) ? (string) $money['symbol'] : (string) $base_symbol;
    $suffix = isset($money['suffix']) ? html_entity_decode((string) $money['suffix'], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';

    return pg_staff_lang(function () use ($amount, $money, $symbol, $suffix) {
        return pg_money_text(((int) round((float) $amount)) / 100, html_entity_decode($symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $suffix, $money['code'] ?? null);
    });
}

/**
 * The buyer as the log line and the notification of an order name them:
 * "Ada Byron, ada@example.com", only the parts the order holds; '' for an
 * order that names nobody. Pure.
 *
 * @param string $first_name
 * @param string $last_name
 * @param string $email_address
 * @return string
 */
function pg_order_complete_customer_text($first_name, $last_name, $email_address)
{
    $name = trim($first_name . ' ' . $last_name);

    return implode(', ', array_filter(array($name, trim((string) $email_address)), 'strlen'));
}

/**
 * The activity log line and the panel's new_order notification of a
 * completed order.
 *
 * @param int        $order_id
 * @param string     $order_number
 * @param int        $total      minor units of the order's currency
 * @param array      $billing    first_name, last_name, email_address
 * @param array|null $money      the order's symbol and suffix
 *                               (pg_order_money_symbol()); null for the
 *                               base currency
 * @return void
 */
function pg_order_complete_announce($order_id, $order_number, $total, array $billing, $money = null)
{
    $customer = pg_order_complete_customer_text($billing['first_name'], $billing['last_name'], $billing['email_address']);

    // A market order's total in its own currency: the base symbol put the
    // euros of a euro order down as lira.
    $total_text = pg_order_complete_money_text($total, $money, defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '');

    log_activity(pg_log_lang(array('string' => 'Order was completed')) . ' (' . $order_number . ', ' . $total_text . (($customer !== '') ? ', ' . $customer : '') . ').');

    create_notification(array(
        'action' => 'new_order',
        'type' => 'success',
        'title' => $order_number,
        'order_id' => $order_id,
        'order_total' => $total_text,
        'user' => ' ' . $customer . ' '));
}

/**
 * The key code a checkout's special offer code names, when it is one.
 *
 * @param string $code the order's special offer code
 * @return array|null id, code (as the key code spells it), offer_code,
 *                    single_use, report; null for none
 */
function pg_order_key_code($code)
{
    if ($code == '') {
        return null;
    }

    $result = db_q(
        "SELECT
            id,
            code,
            offer_code,
            single_use,
            report
        FROM key_codes
        WHERE code = ?",
        array((string) $code)) or output_error('Query failed.');

    return mysqli_fetch_assoc($result) ?: null;
}

/**
 * Uses up a single-use key code the completed order was placed with. The
 * offer code it stands for is a value of the completing UPDATE, settled by
 * the caller before the lock. A code that gave the order nothing stays good,
 * and one that is off already is not written. The code takes the order's date
 * as its time: a cancellation knows by it that the order, not a person,
 * switched the code off (includes/fn/order_key_code.php).
 *
 * @param int        $order_id
 * @param array|null $key_code pg_order_key_code()
 * @param int        $actor    the signed-in user (0 for a guest or a service)
 * @param int        $order_date the order_date the completion wrote
 * @return void
 */
function pg_order_complete_key_code($order_id, $key_code, $actor, $order_date)
{
    if (!$key_code || !$key_code['single_use']) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_offer_code.php');

    if (!pg_order_key_code_gave($order_id, $key_code)) {
        return;
    }

    db_q(
        "UPDATE key_codes
        SET
            enabled = '0',
            user = ?,
            timestamp = ?
        WHERE id = ? AND enabled = '1'",
        array((string) $actor, (string) (int) $order_date, (string) $key_code['id'])) or output_error('Query failed.');
}

/**
 * Redeems the order's gift card discount from its applied gift cards, in the
 * order they were applied, from the balances the checkout refreshed into
 * applied_gift_cards.old_balance; a card no longer needed is removed. A card
 * that fails (deleted, its balance changed meanwhile, a Givex error) is
 * removed too and the order is still accepted (the payment may already be
 * taken): the shortfall (pg_order_gift_card_short_amount()) is written to
 * orders.gift_card_short, which holds the order as awaiting payment until
 * the store records it (pg_order_gift_card_short_paid()), and is logged and
 * e-mailed to the store. paid_at is not touched. A shortfall that is only
 * the rounding of a move to another base currency counts as given
 * (pg_base_move_card_short_settle()).
 *
 * @param int    $order_id
 * @param string $order_number
 * @param int    $required_amount the order's gift_card_discount, minor units
 * @param int    $actor           the signed-in user (0 for a guest or a service)
 * @param string $log_user        the user name the log line names
 * @return int the shortfall, minor units; 0 when the cards gave all
 */
function pg_order_complete_gift_cards($order_id, $order_number, $required_amount, $actor, $log_user)
{
    // A card's balance is in the base currency, the order's amounts in the
    // order's: each card pays at the order's rate (pg_order_card_take()) and
    // gives up the base amount that part is worth. Without a known rate the
    // submit refused the cards already; here they would pay nothing.
    // Asked before the cards are read: while the shop moves to another base
    // currency it converts them and the balance the order remembers of each.
    $card_rate = pg_order_card_rate_for($order_id);

    $result = db_q(
        "SELECT
            id,
            gift_card_id,
            code,
            old_balance,
            givex
        FROM applied_gift_cards
        WHERE order_id = ?
        ORDER BY id ASC",
        array((string) $order_id)) or output_error('Query failed.');

    $applied_gift_cards = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $applied_gift_cards[] = $row;
    }

    $current_redemption_amount = 0;

    // Errors are rare (the balances were checked earlier in the checkout),
    // but a network failure or a concurrent order is possible.
    $gift_card_errors = array();
    $uses = array();

    foreach ($applied_gift_cards as $applied_gift_card) {
        // Enough was redeemed already: this card is not needed.
        if ($current_redemption_amount >= $required_amount) {
            db_q("DELETE FROM applied_gift_cards WHERE id = ?", array((string) $applied_gift_card['id'])) or output_error('Query failed.');
            continue;
        }

        $remaining_redemption_amount = $required_amount - $current_redemption_amount;

        // The whole balance, or only what is still to redeem: $amount in the
        // order's currency, $take['base'] off the card's base balance.
        $take = pg_order_card_take($remaining_redemption_amount, $applied_gift_card['old_balance'], $card_rate, pg_shop_money_step());
        $amount = $take['order'];

        // A gift card of this system.
        if ($applied_gift_card['givex'] == 0) {
            $result = db_q("SELECT id, balance" . pg_credit_owner_select_sql() . " FROM gift_cards WHERE id = ?", array((string) $applied_gift_card['gift_card_id'])) or output_error('Query failed.');

            // the card was deleted after it was applied
            $gift_card = mysqli_fetch_assoc($result) ?: array('id' => '');

            // Deleted, or its balance went down meanwhile (another order
            // submitted at the same moment): the card gives what it still
            // holds (pg_order_gift_card_redeem_take()) and the next cards
            // the rest. The decrement is written only over the balance read,
            // so an order completing between the read and the write makes it
            // read again rather than take more than the card has. Refusing
            // the whole card lost what it still held.
            $redeemed = false;
            $wanted = $amount;
            $taken = 0;

            for ($attempt = 0; ($gift_card['id'] != '') && ($attempt < 3); $attempt++) {
                if ($attempt > 0) {
                    $gift_card['balance'] = db_value("SELECT balance FROM gift_cards WHERE id = '" . (int) $gift_card['id'] . "'");

                    if ($gift_card['balance'] === null) {
                        break;
                    }
                }

                $taken = pg_order_gift_card_redeem_take($take['base'], $gift_card['balance']);
                $amount = pg_order_card_given($take, $taken, $card_rate);

                // A zero amount changes no row and is still redeemed.
                if ($taken <= 0) {
                    $redeemed = ($wanted <= 0);
                    $amount = 0;
                    break;
                }

                db_q(
                    "UPDATE gift_cards
                    SET
                        balance = balance - ?,
                        last_modified_user_id = ?,
                        last_modified_timestamp = UNIX_TIMESTAMP()
                    WHERE (id = ?) AND (balance = ?)",
                    array($taken, (string) $actor, (string) $gift_card['id'], (int) round((float) $gift_card['balance']))) or output_error('Query failed.');

                if (mysqli_affected_rows(db::$con) === 1) {
                    $redeemed = true;
                    break;
                }
            }

            // A card that gave less than asked is named in the shortfall
            // mail, should the next cards not cover the rest.
            if (!$redeemed || ($amount < $wanted)) {
                $gift_card_errors[] = array(
                    'gift_card_code' => $applied_gift_card['code'],
                    'amount' => $wanted,
                    'error_message' => pg_log_lang(array('string' => 'Gift card was deleted or balance of card changed right when order was submitted.')),
                    'givex' => false
                );
            }

            if (!$redeemed) {
                db_q("DELETE FROM applied_gift_cards WHERE id = ?", array((string) $applied_gift_card['id'])) or output_error('Query failed.');

            } else {
                $result = db_q("SELECT balance FROM gift_cards WHERE id = ?", array((string) $gift_card['id'])) or output_error('Query failed.');
                $row = mysqli_fetch_assoc($result);
                $new_balance = isset($row['balance']) ? $row['balance'] : '';

                db_q(
                    "UPDATE applied_gift_cards
                    SET
                        amount = ?,
                        new_balance = ?
                    WHERE id = ?",
                    array((string) $amount, (string) $new_balance, (string) $applied_gift_card['id'])) or output_error('Query failed.');

                $current_redemption_amount = $current_redemption_amount + $amount;
                $uses[] = array(
                    'applied_id' => (int) $applied_gift_card['id'],
                    'card_id' => (int) $gift_card['id'],
                    'taken' => (int) $taken,
                    'left' => (int) $new_balance,
                    'amount' => (int) $amount,
                    'credit' => ((int) ($gift_card['user_id'] ?? 0) > 0),
                );
            }

        // A Givex gift card: the service takes the amount.
        } else {
            $result = send_givex_request('redemption', $applied_gift_card['code'], $take['base'] / 100);

            if ((isset($result['curl_errno']) == TRUE) || (isset($result['error_message']) == TRUE)) {
                if (isset($result['curl_errno']) == TRUE) {
                    $gift_card_errors[] = array(
                        'gift_card_code' => $applied_gift_card['code'],
                        'amount' => $amount,
                        'curl_errno' => $result['curl_errno'],
                        'curl_error' => $result['curl_error'],
                        'givex' => true
                    );

                } else {
                    $gift_card_errors[] = array(
                        'gift_card_code' => $applied_gift_card['code'],
                        'amount' => $amount,
                        'error_message' => $result['error_message'],
                        'givex' => true
                    );
                }

                db_q("DELETE FROM applied_gift_cards WHERE id = ?", array((string) $applied_gift_card['id'])) or output_error('Query failed.');

            } else {
                // Givex took the amount; a new balance its reply did not give is what the card had left.
                $new_balance = isset($result['balance']) ? pg_givex_minor_units($result['balance']) : $applied_gift_card['old_balance'] - $take['base'];

                db_q(
                    "UPDATE applied_gift_cards
                    SET
                        amount = ?,
                        new_balance = ?,
                        authorization_number = ?
                    WHERE id = ?",
                    array((string) $amount, (string) $new_balance, (string) $result['authorization_number'], (string) $applied_gift_card['id'])) or output_error('Query failed.');

                $current_redemption_amount = $current_redemption_amount + $amount;
            }
        }
    }

    $short = pg_order_gift_card_short_amount($required_amount, $current_redemption_amount);

    // Every card gave what was asked of it and the shortfall is only the
    // rounding of a balance converted to another base currency: the order is
    // paid.
    if (($short > 0) && ($gift_card_errors === array()) && ($uses !== array())) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_balances.php');
        $settled = pg_base_move_card_short_settle($order_id, $order_number, $short, $uses, $actor);

        if ($settled !== null) {
            $uses = $settled;
            $short = 0;
        }
    }

    // A customer's store credit announces what the order took.
    foreach ($uses as $use) {
        if ($use['credit'] && ($use['amount'] > 0)) {
            pg_credit_announce('credit.used', $use['card_id'], array('order_id' => (int) $order_id, 'order_number' => (string) $order_number, 'amount_used' => $use['taken']));
        }
    }

    if ($short <= 0) {
        return 0;
    }

    if (pg_order_gift_card_short_ready()) {
        db_q("UPDATE orders SET gift_card_short = ? WHERE id = ?", array((string) $short, (string) $order_id)) or output_error('Query failed.');
    }

    // The amounts are in the order's currency: written with its symbol.
    $charged = pg_order_charged_ready() ? db_item("SELECT charged_currency FROM orders WHERE id = '" . (int) $order_id . "'") : array();
    $error_message = pg_order_gift_card_error_message($order_number, $required_amount, $current_redemption_amount, $gift_card_errors, pg_order_money_symbol(is_array($charged) ? $charged : array()));

    log_activity($error_message, $log_user);

    // The e-mail adds a link to the order; the log line names it already.
    email(array(
        'to' => ECOMMERCE_EMAIL_ADDRESS,
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => pg_log_lang(array('string' => 'Gift card error')),
        'body' =>
            $error_message . "\n" .
            "\n" .
            pg_log_lang(array('string' => 'View the order: {var:1}', 'vars' => array(
                URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . (int) $order_id
            ))) . "\n",
        // The shopper waits at checkout; the store is told once the server answers.
        'source' => 'order:' . (int) $order_id,
        'queue' => true));

    return $short;
}

/**
 * What a card of this system gives toward an order at redemption: the amount
 * asked of it, or what it still holds when another order spent part of it
 * meanwhile; whole minor units, never below 0. Pure.
 *
 * @param int|float|string $amount  minor units asked of the card
 * @param int|float|string $balance the card's balance now, minor units
 * @return int
 */
function pg_order_gift_card_redeem_take($amount, $balance)
{
    return max(0, min((int) round((float) $amount), (int) round((float) $balance)));
}

/**
 * The log line and store e-mail of a gift card shortfall: the order, what
 * was to be redeemed and what was, then each failed card (its code masked)
 * with the amount tried and the error. Pure but for the masking helpers.
 *
 * @param string $order_number
 * @param int    $required_amount minor units
 * @param int    $redeemed_amount minor units
 * @param array  $errors          gift_card_code, amount, givex, and
 *                                curl_errno + curl_error or error_message
 * @param array|null $money       symbol and suffix of the order's currency
 *                                (pg_order_money_symbol()), which every
 *                                amount is in; null for the base currency
 * @return string
 */
function pg_order_gift_card_error_message($order_number, $required_amount, $redeemed_amount, array $errors, $money = null)
{
    $detail = '';
    $base_symbol = BASE_CURRENCY_SYMBOL;

    foreach ($errors as $error) {
        if ($error['givex'] == false) {
            $protected_gift_card_code = protect_gift_card_code($error['gift_card_code']);
        } else {
            $protected_gift_card_code = protect_givex_gift_card_code($error['gift_card_code']);
        }

        $detail .= ' ' . pg_log_lang(array('string' => 'Gift card: {var:1}. Attempted redemption amount: {var:2}.', 'vars' => array(
            $protected_gift_card_code,
            pg_order_complete_money_text($error['amount'], $money, $base_symbol)
        )));

        if (isset($error['curl_errno']) == TRUE) {
            $detail .= ' ' . pg_log_lang(array('string' => 'cURL Error Number: {var:1}. cURL Error Message: {var:2}.', 'vars' => array($error['curl_errno'], $error['curl_error'])));

        } else if (isset($error['error_message']) == TRUE) {
            if ($error['givex'] == true) {
                $detail .= ' ' . pg_log_lang(array('string' => 'Givex error:'));
            }

            $detail .= ' ' . rtrim($error['error_message'], '.') . '.';
        }
    }

    return pg_log_lang(array('string' => 'Order ({var:1}) was accepted, but one or more gift cards could not be redeemed. The order should not be fulfilled until the payment is settled. Total to redeem: {var:2}. Total redeemed: {var:3}.', 'vars' => array(
        $order_number,
        pg_order_complete_money_text($required_amount, $money, $base_symbol),
        pg_order_complete_money_text($redeemed_amount, $money, $base_symbol)
    ))) . $detail;
}

/**
 * The commission rate of an approved affiliate: its own rate, or the
 * program's default when it has none. An affiliate earns nothing on their own
 * order: null when the buyer is the affiliate (pg_order_affiliate_rate_of()).
 *
 * @param string $affiliate_code
 * @param array  $buyer          user_id, contact_id, email (the billing
 *                               e-mail); array() for no buyer
 * @return float|string|null null when no approved affiliate has the code, or
 *                           when the order is the affiliate's own
 */
function pg_order_affiliate_rate($affiliate_code, array $buyer = array())
{
    $row = pg_order_affiliate_row($affiliate_code);

    return is_array($row) ? pg_order_affiliate_rate_of($row, $buyer) : null;
}

/**
 * The approved affiliate holding a code, with its first account (the one the
 * referral programme reads as the contact's, pg_referral_referrer()).
 *
 * @param string $affiliate_code
 * @return array|null contact_id, email_address, affiliate_commission_rate,
 *                    user_id (0 for none), user_email; null for no approved
 *                    affiliate
 */
function pg_order_affiliate_row($affiliate_code)
{
    $result = db_q(
        "SELECT
            contacts.id AS contact_id, contacts.email_address, contacts.affiliate_commission_rate,
            IFNULL(user.user_id, 0) AS user_id, IFNULL(user.user_email, '') AS user_email
        FROM contacts
        LEFT JOIN user ON user.user_id = (SELECT MIN(owner.user_id) FROM user AS owner WHERE owner.user_contact = contacts.id)
        WHERE (contacts.affiliate_code = ?) AND (contacts.affiliate_approved = 1)
        ORDER BY contacts.id
        LIMIT 1", array((string) $affiliate_code)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    if (!is_array($row)) {
        return null;
    }

    return $row;
}

/**
 * The commission rate an affiliate row gives an order: null when the buyer
 * is the affiliate (pg_referral_is_self(): the same account, the same
 * contact or the same folded e-mail), else the affiliate's rate or the
 * program's default. Pure.
 *
 * @param array $row   pg_order_affiliate_row()
 * @param array $buyer user_id, contact_id, email
 * @return float|string|null
 */
function pg_order_affiliate_rate_of(array $row, array $buyer)
{
    $owner = array(
        'user_id'       => (int) ($row['user_id'] ?? 0),
        'contact_id'    => (int) ($row['contact_id'] ?? 0),
        'email'         => (string) ($row['user_email'] ?? ''),
        'contact_email' => (string) ($row['email_address'] ?? ''),
    );

    if (pg_referral_is_self($buyer, $owner)) {
        return null;
    }

    if ($row['affiliate_commission_rate'] == 0) {
        return AFFILIATE_DEFAULT_COMMISSION_RATE;
    }

    return $row['affiliate_commission_rate'];
}

/**
 * The commission rate of an order line: the product's limit when it is set
 * and lower than the affiliate's rate. Pure.
 *
 * @param array $product        commission_rate_limit
 * @param mixed $affiliate_rate pg_order_affiliate_rate()
 * @return mixed
 */
function pg_order_commission_rate(array $product, $affiliate_rate)
{
    if (($product['commission_rate_limit'] != 0) && ($product['commission_rate_limit'] < $affiliate_rate)) {
        return $product['commission_rate_limit'];
    }

    return $affiliate_rate;
}

/**
 * What a line earns its commission on: its price times its quantity, without
 * the tax the price holds. Pure.
 *
 * @param array $product quantity, price, tax_total
 * @param mixed $include orders.prices_include_tax
 * @return int minor units
 */
function pg_order_commission_amount(array $product, $include)
{
    return pg_line_amount_without_tax($include, $product['quantity'] * $product['price'], $product['tax_total'] ?? 0);
}

/**
 * The commission of the order's non-recurring commissionable lines, less the
 * order discount's and the gift cards' share, rounded to a minor unit. A line
 * marked 'donation' takes no share of the order discount. Where the prices
 * hold their tax a line earns on its amount without it, so one sale pays the
 * same under either rule. Pure.
 *
 * @param array $products                nonrecurring lines: commissionable,
 *                                       commission_rate_limit, quantity, price,
 *                                       tax_total (read under $include only),
 *                                       donation (pg_order_mark_donations())
 * @param mixed $affiliate_rate
 * @param int   $discount                the order discount, minor units
 * @param int   $subtotal                minor units
 * @param int   $gift_card_discount      minor units
 * @param int   $total_without_surcharge minor units, after the gift cards
 * @param mixed $include                 orders.prices_include_tax
 * @return float
 */
function pg_order_commission(array $products, $affiliate_rate, $discount, $subtotal, $gift_card_discount, $total_without_surcharge, $include = 0)
{
    $discount_base = $subtotal;

    foreach ($products as $product) {
        if (!empty($product['donation'])) {
            $discount_base -= $product['quantity'] * $product['price'];
        }
    }

    // pg_order_charged_discount() keeps a discount within a subtotal above
    // zero; the check keeps the division safe on its own.
    $discount_percentage = 0;

    if ($discount && ($discount_base > 0)) {
        $discount_percentage = $discount / $discount_base;
    }

    if ($gift_card_discount != 0) {
        $gift_card_discount_percentage = $gift_card_discount / ($total_without_surcharge + $gift_card_discount);
    }

    $commission = 0;

    foreach ($products as $product) {
        if ($product['commissionable'] != 1) {
            continue;
        }

        $product_commission = pg_order_commission_amount($product, $include) * (pg_order_commission_rate($product, $affiliate_rate) / 100);

        if ($discount && empty($product['donation'])) {
            $product_commission = $product_commission - ($product_commission * $discount_percentage);
        }

        if ($gift_card_discount != 0) {
            $product_commission = $product_commission - ($product_commission * $gift_card_discount_percentage);
        }

        $commission += $product_commission;
    }

    return round($commission);
}

/**
 * A commission figure of an order in base minor units: rounded to a minor
 * unit of the order's currency, then brought to base at the order's rate
 * (pg_order_base_amount(); 0 when a foreign order's rate is not known).
 * Commissions and recurring commission profiles are kept, listed and paid
 * in the base currency. Pure.
 *
 * @param int|float   $amount minor units of the order's currency
 * @param array       $order  charged_currency, charged_rate
 * @param string|null $base   BASE_CURRENCY_CODE when null
 * @return int
 */
function pg_order_commission_base($amount, array $order, $base = null)
{
    return pg_order_base_amount((int) round((float) $amount), $order, $base);
}

/**
 * The first day of a recurring commission profile: a line whose recurring
 * start is today or past was paid with the order, so the next period's day;
 * else its own start date. Pure.
 *
 * @param string $period     Monthly or Yearly
 * @param string $start_date the line's recurring_start_date, Y-m-d
 * @param int    $now        unix time
 * @return string Y-m-d
 */
function pg_order_recurring_commission_start($period, $start_date, $now)
{
    if ($start_date <= date('Y-m-d', $now)) {
        // Calendar days, so a clock change on the way moves no date.
        return date('Y-m-d', strtotime('+' . (($period == 'Yearly') ? 365 : 30) . ' day', $now));
    }

    return date('Y-m-d', strtotime($start_date));
}

/**
 * Writes the completed order's affiliate commission (pending) and a
 * recurring commission profile for each monthly or yearly commissionable
 * recurring line. The commission figure is a value of the completing UPDATE,
 * settled by the caller before the lock.
 *
 * @param int    $order_id
 * @param string $affiliate_code
 * @param mixed  $affiliate_rate     pg_order_affiliate_rate(); null: nothing
 * @param float  $commission         pg_order_commission()
 * @param array  $recurring_products recurring lines: commissionable,
 *                                   commission_rate_limit, quantity, price,
 *                                   tax_total, recurring_payment_period,
 *                                   recurring_start_date, order_item_id,
 *                                   recurring_number_of_payments,
 *                                   product_name, short_description
 * @param int    $user_id            the order's user
 * @return void
 */
function pg_order_complete_commission($order_id, $affiliate_code, $affiliate_rate, $commission, array $recurring_products, $user_id)
{
    if ($affiliate_rate === null) {
        return;
    }

    // A market order's lines are priced in the currency it was charged in;
    // commissions and their profiles are listed, summed and paid in base.
    $charged = pg_order_charged_ready()
        ? db_item("SELECT charged_currency, charged_rate FROM orders WHERE id = '" . (int) $order_id . "'")
        : null;
    $charged = is_array($charged) ? $charged : array();

    // A request that began before the shop moved to another base currency
    // still counts in the old one; the commission is kept in the new.
    $old = pg_base_move_old_request();
    $base = ($old === null) ? null : $old['new'];

    $commission = pg_order_commission_base($commission, $charged, $base);
    $include = ($recurring_products !== array()) ? pg_order_include_tax($order_id) : 0;

    if ($commission > 0) {
        db_q(
            "INSERT INTO commissions (
                reference_code,
                affiliate_code,
                order_id,
                amount,
                status,
                created_user_id,
                created_timestamp,
                last_modified_user_id,
                last_modified_timestamp)
            VALUES (
                ?,
                ?,
                ?,
                ?,
                'pending',
                ?,
                UNIX_TIMESTAMP(),
                ?,
                UNIX_TIMESTAMP())",
            array((string) generate_commission_reference_code(), (string) $affiliate_code, (string) $order_id, (string) $commission, (string) $user_id, (string) $user_id)) or output_error('Query failed.');
    }

    foreach ($recurring_products as $product) {
        if (
            ($product['commissionable'] != 1)
            || (($product['recurring_payment_period'] != 'Monthly') && ($product['recurring_payment_period'] != 'Yearly'))
        ) {
            continue;
        }

        $product_commission = pg_order_commission_base(pg_order_commission_amount($product, $include) * (pg_order_commission_rate($product, $affiliate_rate) / 100), $charged, $base);

        db_q(
            "INSERT INTO recurring_commission_profiles (
                affiliate_code,
                order_id,
                order_item_id,
                amount,
                enabled,
                start_date,
                period,
                number_of_commissions,
                product_name,
                product_short_description,
                created_user_id,
                created_timestamp,
                last_modified_user_id,
                last_modified_timestamp)
            VALUES (
                ?,
                ?,
                ?,
                ?,
                '1',
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                UNIX_TIMESTAMP(),
                ?,
                UNIX_TIMESTAMP())",
            array((string) $affiliate_code, (string) $order_id, (string) $product['order_item_id'], (string) $product_commission, (string) pg_order_recurring_commission_start($product['recurring_payment_period'], $product['recurring_start_date'], time()), (string) mb_strtolower($product['recurring_payment_period']), (string) $product['recurring_number_of_payments'], (string) $product['product_name'], (string) $product['short_description'], (string) $user_id, (string) $user_id)) or output_error('Query failed.');
    }
}

/**
 * Why a Next Order Number typed on the Commerce settings screen is refused,
 * or '' when it may be stored: a whole number above every order number
 * already given, so the counter never hands out a number twice
 * (orders.order_number has no unique index; invoices and e-documents take
 * it). The column is a BIGINT UNSIGNED; at most 18 digits keep the value
 * inside PHP's integer.
 *
 * @param string $posted
 * @param int $last_order_number MAX(orders.order_number), 0 without orders
 * @return string
 */
function pg_next_order_number_refusal($posted, $last_order_number)
{
    $posted = trim((string) $posted);
    $last = max(0, (int) $last_order_number);

    if (
        ($posted === '')
        || !ctype_digit($posted)
        || (strlen(ltrim($posted, '0')) > 18)
        || ((int) $posted < 1)
        || ((int) $posted <= $last)
    ) {
        return lang(array('string' => 'Enter a whole number greater than the last order number ({var:1}).', 'vars' => array($last)));
    }

    return '';
}

/**
 * Whether an accepted Next Order Number must not be written after all: asked
 * again under the counter's lock, with the counter as it is now.
 * pg_next_order_number_refusal() runs before the lock against the orders
 * written so far, so an order completed in between, or one that took its
 * number and has not stored it yet, is not in that MAX(); written over the
 * moved counter, the typed value would hand that number out again. A counter
 * still at the value the screen was opened with is the operator's own to set
 * (the check before the lock holds it above every stored order); a counter
 * that moved meanwhile is never set back below where it is. Pure: the caller
 * holds a table lock under which nothing else may be queried.
 *
 * @param string      $posted  the typed value, already accepted
 * @param string|null $was     the value the screen was opened with, null when
 *                             it was not posted
 * @param int|null    $current the counter read under the lock, null for no row
 * @return bool
 */
function pg_next_order_number_set_back($posted, $was, $current)
{
    if ($current === null) {
        return false;
    }

    $current = (int) $current;
    $was = ($was === null) ? '' : trim((string) $was);

    if (ctype_digit($was) && ((int) $was === $current)) {
        return false;
    }

    return (int) trim((string) $posted) < $current;
}
