<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A guest's cart at the sign-in (connect_user_to_order.php): whether it joins
 * the account, and which address its shipping forms start with after it.
 *
 * Loaded by connect_user_to_order.php, the shipping forms and
 * cart_link_owner.php.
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
 * Whether a sign-in binds the session's order to the account: only an order
 * without an account. A contact alone is the guest's own, made by the billing
 * step for the details typed there, and gives way to the account's, as at
 * the next cart change (initialize_order()). Pure.
 *
 * @param array|null $order orders row: user_id, contact_id
 * @return bool
 */
function pg_order_joins_at_sign_in($order)
{
    return is_array($order) && ((int) ($order['user_id'] ?? 0) === 0);
}

/**
 * A short form of an address (a ship_tos or address_book row) to tell whether
 * it is still the same one; '' for none, that is without a street line. Pure.
 *
 * @param array|null|false $row
 * @return string
 */
function pg_guest_address_print($row)
{
    if (!is_array($row) || (trim((string) ($row['address_1'] ?? '')) === '')) {
        return '';
    }

    $values = array();

    foreach (array('salutation', 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'zip_code', 'country', 'address_type', 'phone_number') as $field) {
        $values[] = trim((string) ($row[$field] ?? ''));
    }

    return md5(implode("\n", $values));
}

/**
 * The recipients of a guest's order whose address the guest typed, each with
 * the short form of the account's saved address of the same name at the
 * sign-in. An address that came with a cart opened through its link is not
 * the guest's. Pure.
 *
 * @param array $recipients ship_tos rows, each with 'saved' (address_book row or null)
 * @param array $from_link  recipient id => pg_guest_address_print() at the opening
 * @return array recipient id => pg_guest_address_print() of the saved address
 */
function pg_guest_addresses_typed($recipients, $from_link)
{
    $typed = array();

    foreach ((array) $recipients as $recipient) {
        $id = (int) ($recipient['id'] ?? 0);
        $print = pg_guest_address_print($recipient);

        if (($id > 0) && ($print !== '') && ($print !== (string) ($from_link[$id] ?? ''))) {
            $typed[$id] = pg_guest_address_print($recipient['saved'] ?? null);
        }
    }

    return $typed;
}

/**
 * Whether the order's billing e-mail names somebody other than the account
 * that signs in. False while one of the two has no e-mail. Pure.
 *
 * @param string $billing_email
 * @param string $account_email
 * @return bool
 */
function pg_guest_order_of_another($billing_email, $account_email)
{
    $billing_email = trim((string) $billing_email);
    $account_email = trim((string) $account_email);

    return ($billing_email !== '') && ($account_email !== '') && (strcasecmp($billing_email, $account_email) !== 0);
}

/**
 * The express order form kept in the session without the personal fields of
 * its billing part and its recipients. The marks of its last submit go too:
 * the page fills the recipients' fields only before one. Pure.
 *
 * @param array|null $form $_SESSION['software']['liveforms']['express_order'][0]
 * @return array
 */
function pg_checkout_form_without_person($form)
{
    $kept = array();

    foreach ((array) $form as $field => $value) {
        if (
            !preg_match('/^(?:billing|shipping_\d+)_(?:salutation|first_name|last_name|company|address_1|address_2|city|district|state|zip_code|country|address_type|phone_number|fax_number|email_address)$/', (string) $field)
            && !in_array((string) $field, array('tax_number', 'tax_office', 'submit_update', 'submit_purchase_now'), true)
        ) {
            $kept[$field] = $value;
        }
    }

    return $kept;
}

/**
 * Empties the personal fields of an incomplete order, in the checkout form
 * kept in the session and in the tables: the billing details with the custom
 * billing form's answers (pg_cart_link_reset_billing()), each recipient's
 * address with those of the custom shipping form. A recipient is then
 * incomplete, as after a changed address, so its shipping method is asked
 * again. The lines, the recipients' names and arrival dates, the applied gift
 * cards and the offer code stay. The taxes are worked out again: the tax
 * exemption goes too.
 *
 * @param int $order_id the session's order
 * @return void
 */
function pg_guest_order_forget_person($order_id)
{
    if (isset($_SESSION['software']['liveforms']['express_order'][0])) {
        $_SESSION['software']['liveforms']['express_order'][0] = pg_checkout_form_without_person($_SESSION['software']['liveforms']['express_order'][0]);
    }

    // The classic steps keep nothing but what was typed there and refused.
    unset($_SESSION['software']['liveforms']['billing_information'], $_SESSION['software']['liveforms']['shipping_address_and_arrival']);

    pg_cart_link_reset_billing($order_id, true);

    foreach ((array) db_values("SELECT id FROM ship_tos WHERE order_id = '" . (int) $order_id . "'") as $ship_to_id) {
        db_q(
            "UPDATE ship_tos
            SET salutation = '', first_name = '', last_name = '', company = '', address_1 = '', address_2 = '',
                city = '', state = '', zip_code = '', country = '', address_type = '', address_verified = '0',
                phone_number = '', complete = '0'
            WHERE id = ?",
            array((int) $ship_to_id));
        pg_ship_to_district_save((int) $ship_to_id, '', '', '');
        db_q("DELETE FROM form_data WHERE ship_to_id = ? AND ship_to_id != 0", array((int) $ship_to_id));
    }

    update_order_item_taxes();
}

/**
 * Notes, when a guest's order joins the account, the recipients whose address
 * the guest typed: their forms keep it (pg_checkout_saved_address()). An
 * order of somebody else gets no note and loses its personal fields
 * (pg_guest_order_forget_person()).
 *
 * @param array $order   orders row: id, billing_email_address
 * @param array $account id, email
 * @return void
 */
function pg_guest_addresses_note($order, $account)
{
    unset($_SESSION['ecommerce']['guest_addresses']);

    // The e-mail typed last goes before the stored one.
    $typed_email = $_SESSION['software']['liveforms']['express_order'][0]['billing_email_address']['value'] ?? '';
    $typed_email = is_string($typed_email) ? trim($typed_email) : '';

    if (pg_guest_order_of_another(($typed_email !== '') ? $typed_email : ($order['billing_email_address'] ?? ''), $account['email'] ?? '')) {
        pg_guest_order_forget_person((int) $order['id']);

        return;
    }

    $recipients = array();

    foreach ((array) db_items("SELECT * FROM ship_tos WHERE order_id = '" . (int) $order['id'] . "'") as $recipient) {
        $recipient['saved'] = pg_account_saved_address((int) $account['id'], $recipient['ship_to_name']);
        $recipients[] = $recipient;
    }

    $link = $_SESSION['ecommerce']['link_addresses'] ?? array();
    $typed = pg_guest_addresses_typed($recipients, ((int) ($link['order_id'] ?? 0) === (int) $order['id']) ? (array) $link['recipients'] : array());

    if ($typed !== array()) {
        $_SESSION['ecommerce']['guest_addresses'] = array('order_id' => (int) $order['id'], 'user_id' => (int) $account['id'], 'recipients' => $typed);
    }
}

/**
 * Notes the recipients' addresses of a cart opened through its link: whoever
 * built the cart typed them, not the visitor.
 *
 * @param int $order_id
 * @return void
 */
function pg_guest_addresses_from_link($order_id)
{
    $prints = array();

    foreach ((array) db_items("SELECT * FROM ship_tos WHERE order_id = '" . (int) $order_id . "'") as $recipient) {
        $prints[(int) $recipient['id']] = pg_guest_address_print($recipient);
    }

    $_SESSION['ecommerce']['link_addresses'] = array('order_id' => (int) $order_id, 'recipients' => $prints);
}

/**
 * The customer's own entry among address book rows when it is saved under
 * another language's word for the customer ("kendime", "myself"): the first
 * one. Null for a recipient who is a person. Pure.
 *
 * @param array  $rows         address_book rows without one of that very name
 * @param string $ship_to_name
 * @return array|null
 */
function pg_own_saved_address_pick($rows, $ship_to_name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

    if (!pg_own_recipient_is($ship_to_name)) {
        return null;
    }

    foreach ((array) $rows as $row) {
        if (pg_own_recipient_is($row['ship_to_name'] ?? '')) {
            return $row;
        }
    }

    return null;
}

/**
 * The account's address book entry for a recipient's name, null when none.
 * The customer's own is found under the word of any language, the page's
 * first: a site whose language changed, or a customer who came through
 * another language's address, has the one entry.
 *
 * @param int    $user_id
 * @param string $ship_to_name
 * @return array|null
 */
function pg_account_saved_address($user_id, $ship_to_name)
{
    if (((int) $user_id <= 0) || (trim((string) $ship_to_name) === '')) {
        return null;
    }

    $result = db_q("SELECT * FROM address_book WHERE user = ? AND ship_to_name = ? LIMIT 1", array((string) (int) $user_id, (string) $ship_to_name));
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (is_array($row)) {
        return $row;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

    if (!pg_own_recipient_is($ship_to_name)) {
        return null;
    }

    return pg_own_saved_address_pick(db_items(
        "SELECT * FROM address_book
        WHERE (user = '" . (int) $user_id . "') AND (ship_to_name != '" . e($ship_to_name) . "')
        ORDER BY id DESC"), $ship_to_name);
}

/**
 * The saved address a recipient's shipping form starts with, for a signed-in
 * customer; null when it starts with the recipient's own (ship_tos). The one
 * rule of the checkout's shipping forms: the address book entry of the same
 * name, except while the address was typed by the customer as a guest, before
 * they signed in, and the entry is still the one of that moment. A step the
 * customer submits after it, or an edit in the address book, changes the
 * entry, and it is used again.
 * A present sent to somebody else as the customer's own recipient keeps the
 * order's address too (pg_ship_to_present_stands()).
 *
 * @param int    $ship_to_id
 * @param string $ship_to_name
 * @param int    $user_id
 * @return array|null address_book row
 */
function pg_checkout_saved_address($ship_to_id, $ship_to_name, $user_id)
{
    $saved = pg_account_saved_address($user_id, $ship_to_name);

    if ($saved === null) {
        return null;
    }

    $cart = $_SESSION['ecommerce'] ?? array();

    if (pg_guest_address_stands($cart, $ship_to_id, $user_id, $saved)) {
        return null;
    }

    $ship_to = db_item("SELECT * FROM ship_tos WHERE id = '" . (int) $ship_to_id . "'");

    return pg_ship_to_present_stands($cart, $ship_to, $saved) ? null : $saved;
}

/**
 * Whether the address a guest typed for the recipient still goes before the
 * account's saved one. Pure.
 *
 * @param array $cart       $_SESSION['ecommerce']: order_id, guest_addresses
 * @param int   $ship_to_id
 * @param int   $user_id
 * @param array $saved      address_book row
 * @return bool
 */
function pg_guest_address_stands($cart, $ship_to_id, $user_id, $saved)
{
    $note = $cart['guest_addresses'] ?? null;

    return is_array($note)
        && ((int) $note['order_id'] === (int) ($cart['order_id'] ?? 0))
        && ((int) $note['user_id'] === (int) $user_id)
        && isset($note['recipients'][(int) $ship_to_id])
        && ($note['recipients'][(int) $ship_to_id] === pg_guest_address_print($saved));
}

/**
 * The name a signed-in customer's shipping form starts with when neither the
 * address book nor the order's recipient has one: the first and last name of
 * the account's contact, or null to leave both empty. Only for the customer's
 * own recipient; one name that is there already keeps the other empty, and so
 * does an order billed to somebody else. Pure.
 *
 * @param string     $ship_to_name
 * @param array      $row     what the form starts with: first_name, last_name
 * @param array|null $order   orders row: billing_first_name, billing_last_name
 * @param array|null $contact the account's contacts row
 * @return array|null first_name, last_name
 */
function pg_checkout_account_name($ship_to_name, $row, $order, $contact)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

    if (!is_array($contact) || !pg_own_recipient_is($ship_to_name)) {
        return null;
    }

    $name = array();

    foreach (array('first_name', 'last_name') as $field) {
        $name[$field] = trim((string) ($contact[$field] ?? ''));
        $billed = trim((string) ($order['billing_' . $field] ?? ''));

        if (
            (trim((string) ($row[$field] ?? '')) !== '')
            || (($billed !== '') && (pg_list_search_fold($billed) !== pg_list_search_fold($name[$field])))
        ) {
            return null;
        }
    }

    return (implode('', $name) === '') ? null : $name;
}

/**
 * What a shipping form starts with, its empty name filled from the account's
 * contact where pg_checkout_account_name() allows it.
 *
 * @param array  $row          address_book or ship_tos row
 * @param int    $ship_to_id
 * @param string $ship_to_name
 * @param int    $contact_id   the signed-in customer's contact
 * @return array $row
 */
function pg_checkout_account_name_read($row, $ship_to_id, $ship_to_name, $contact_id)
{
    if (
        ((int) $contact_id <= 0)
        || (trim((string) ($row['first_name'] ?? '')) !== '')
        || (trim((string) ($row['last_name'] ?? '')) !== '')
    ) {
        return $row;
    }

    $name = pg_checkout_account_name(
        $ship_to_name,
        $row,
        db_item(
            "SELECT orders.billing_first_name, orders.billing_last_name
            FROM ship_tos
            INNER JOIN orders ON orders.id = ship_tos.order_id
            WHERE ship_tos.id = '" . (int) $ship_to_id . "'"),
        db_item("SELECT first_name, last_name FROM contacts WHERE id = '" . (int) $contact_id . "'"));

    return ($name === null) ? $row : array_merge($row, $name);
}

/**
 * pg_checkout_account_name_read() for the classic Express Order page, which
 * writes its fields again at every draw until the form is sent, and once more
 * after a product is added by the quick add form: a name the buyer emptied
 * (pg_checkout_account_name_sent()) is not offered a second time.
 *
 * @param array  $row          address_book or ship_tos row
 * @param int    $ship_to_id
 * @param string $ship_to_name
 * @param int    $contact_id   the signed-in customer's contact
 * @return array $row
 */
function pg_checkout_account_name_offer($row, $ship_to_id, $ship_to_name, $contact_id)
{
    if (($_SESSION['ecommerce']['account_names'][(int) $ship_to_id] ?? '') === 'emptied') {
        return $row;
    }

    $filled = pg_checkout_account_name_read($row, $ship_to_id, $ship_to_name, $contact_id);

    if ($filled !== $row) {
        $_SESSION['ecommerce']['account_names'][(int) $ship_to_id] = 'offered';
    }

    return $filled;
}

/**
 * Notes that the buyer sent the Express Order form with the offered name
 * emptied. A form sent before the name was offered, as by a guest who signs
 * in afterwards, says nothing about it.
 *
 * @param int   $ship_to_id
 * @param mixed $first_name as sent
 * @param mixed $last_name  as sent
 * @return void
 */
function pg_checkout_account_name_sent($ship_to_id, $first_name, $last_name)
{
    if (
        (($_SESSION['ecommerce']['account_names'][(int) $ship_to_id] ?? '') === 'offered')
        && (trim((string) $first_name) === '')
        && (trim((string) $last_name) === '')
    ) {
        $_SESSION['ecommerce']['account_names'][(int) $ship_to_id] = 'emptied';
    }
}
