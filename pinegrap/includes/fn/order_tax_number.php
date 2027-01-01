<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The tax number and tax office an order keeps itself
 * (orders.tax_number, orders.tax_office).
 *
 * A checkout writes what was typed for the order; an order placed without
 * one takes the contact card's as it is placed, so a card changed later
 * leaves the order as it was. pg_order_tax() is the one answer to "which
 * number does this order go by": the order's own, else the card's. An order
 * that names another person than the card, with no company written on it,
 * takes nothing from the card (pg_order_tax_names_other()).
 * orders.vat_id is another thing, the VAT id VIES confirmed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php');

/**
 * Whether the orders table has the two columns: false between new files and
 * the database upgrade.
 *
 * @return bool
 */
function pg_order_tax_ready()
{
    return pg_schema_has('orders', 'tax_number') && pg_schema_has('orders', 'tax_office');
}

/**
 * Whether two tax numbers are one: letters and digits only, upper case.
 * Pure.
 *
 * @param mixed $one
 * @param mixed $other
 * @return bool
 */
function pg_order_tax_same($one, $other)
{
    $key = function ($number) {
        return mb_strtoupper((string) preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $number), 'UTF-8');
    };

    return $key($one) === $key($other);
}

/**
 * The number and the office an order goes by: the order's own, else the
 * contact card's. An office belongs to its number, so the card's office
 * stands beside an order's number only when the card names the same one.
 * Pure.
 *
 * @param mixed $order an orders row (tax_number, tax_office)
 * @param mixed $card  a contacts row (tax_number, tax_office), null for none
 * @return array tax_number, tax_office
 */
function pg_order_tax_pair($order, $card)
{
    $read = function ($row, $column) {
        return (is_array($row) && isset($row[$column])) ? trim((string) $row[$column]) : '';
    };

    $number = $read($order, 'tax_number');
    $office = $read($order, 'tax_office');
    $card_number = $read($card, 'tax_number');

    if ($number === '') {
        $number = $card_number;
    }

    if (($office === '') && pg_order_tax_same($number, $card_number)) {
        $office = $read($card, 'tax_office');
    }

    return array('tax_number' => $number, 'tax_office' => $office);
}

/**
 * Whether an order without a company names another person than a contact
 * card. Who is another person is the billing step's rule
 * (pg_order_billing_from_contact()): such an order takes no company from the
 * card, so one is held out to it. Pure.
 *
 * @param mixed $order an orders row (billing_first_name, billing_last_name, billing_company)
 * @param mixed $card  a contacts row (first_name, last_name), null for none
 * @return bool
 */
function pg_order_tax_names_other($order, $card)
{
    if (!is_array($order) || !is_array($card) || (trim((string) ($order['billing_company'] ?? '')) !== '')) {
        return false;
    }

    $takes = pg_order_billing_from_contact(
        array('billing_first_name' => $order['billing_first_name'] ?? '', 'billing_last_name' => $order['billing_last_name'] ?? ''),
        array('first_name' => $card['first_name'] ?? '', 'last_name' => $card['last_name'] ?? '', 'company' => 'x')
    );

    return !isset($takes['billing_company']);
}

/**
 * pg_order_tax_pair() for an order and the card of its customer, both with
 * their names: an order without a number of its own takes the card's only
 * when it does not name another person. Pure.
 *
 * @param mixed $order an orders row (tax_number, tax_office, billing_first_name, billing_last_name, billing_company)
 * @param mixed $card  a contacts row (tax_number, tax_office, first_name, last_name), null for none
 * @return array tax_number, tax_office
 */
function pg_order_tax_of($order, $card)
{
    $own = pg_order_tax_pair($order, null);

    return pg_order_tax_pair($own, (($own['tax_number'] === '') && pg_order_tax_names_other($order, $card)) ? null : $card);
}

/**
 * What an order's own two columns hold. A row read without them is
 * completed by its id.
 *
 * @param mixed $order an orders row or an order id
 * @return array tax_number, tax_office; both '' for none
 */
function pg_order_tax_own($order)
{
    if (is_array($order) && array_key_exists('tax_number', $order) && array_key_exists('tax_office', $order)) {
        return pg_order_tax_pair($order, null);
    }

    $order_id = is_array($order) ? (int) ($order['id'] ?? 0) : (int) $order;
    $row = (($order_id > 0) && pg_order_tax_ready())
        ? db_item("SELECT tax_number, tax_office FROM orders WHERE id = '" . $order_id . "' LIMIT 1")
        : null;

    return pg_order_tax_pair($row, null);
}

/**
 * The contact card of an order: the numbers and the name on it. An order of
 * an earlier holder of the contact's number has none.
 *
 * @param int $order_id   0 for a sale that is no order yet: it is to the contact just picked
 * @param int $contact_id
 * @return array|null tax_number, tax_office, first_name, last_name
 */
function pg_order_tax_card($order_id, $contact_id)
{
    if ((int) $order_id > 0) {
        $contact_id = pg_contact_since_of('orders', (int) $order_id, (int) $contact_id);
    }

    $card = ((int) $contact_id > 0)
        ? db_item("SELECT tax_number, tax_office, first_name, last_name FROM contacts WHERE id = '" . (int) $contact_id . "' LIMIT 1")
        : null;

    return is_array($card) ? $card : null;
}

/**
 * An orders row with everything pg_order_tax_of() reads; what a row was read
 * without is completed by its id.
 *
 * @param mixed $order an orders row or an order id
 * @return array
 */
function pg_order_tax_row($order)
{
    $row = is_array($order) ? $order : array('id' => (int) $order);
    $names = array('billing_first_name', 'billing_last_name', 'billing_company');

    if (array_diff_key(array_flip($names), $row) && ((int) ($row['id'] ?? 0) > 0)) {
        $row += (array) db_item("SELECT " . implode(', ', $names) . " FROM orders WHERE id = '" . (int) $row['id'] . "' LIMIT 1");
    }

    return pg_order_tax_own($order) + $row;
}

/**
 * The tax number and tax office an order goes by: its own, else its
 * contact card's (pg_order_tax_of()). The one reader of the two. An order of
 * an earlier holder of the contact's number takes nothing from the card.
 *
 * @param mixed    $order      an orders row (id, contact_id) or an order id
 * @param int|null $contact_id the contact whose card answers; null for the order's
 * @return array tax_number, tax_office
 */
function pg_order_tax($order, $contact_id = null)
{
    $order_id = is_array($order) ? (int) ($order['id'] ?? 0) : (int) $order;

    if ($contact_id === null) {
        if (is_array($order) && array_key_exists('contact_id', $order)) {
            $contact_id = (int) $order['contact_id'];
        } else {
            $contact_id = ($order_id > 0) ? (int) db_value("SELECT contact_id FROM orders WHERE id = '" . $order_id . "' LIMIT 1") : 0;
        }
    }

    return pg_order_tax_of(pg_order_tax_row($order), pg_order_tax_card($order_id, (int) $contact_id));
}

/**
 * The columns pg_order_tax_joined() reads, for a query of orders joined to
 * their contacts: many orders are answered by the query that lists them. The
 * join takes pg_contact_since_sql('orders', …) in its condition.
 *
 * @param bool|null $ready pg_order_tax_ready(), null to ask it
 * @return string the columns, no comma around them
 */
function pg_order_tax_columns_sql($ready = null)
{
    $ready = ($ready === null) ? pg_order_tax_ready() : $ready;

    return ($ready ? 'orders.tax_number, orders.tax_office, ' : '')
        . 'orders.billing_first_name, orders.billing_last_name, orders.billing_company, '
        . 'contacts.first_name AS contact_first_name, contacts.last_name AS contact_last_name, '
        . 'contacts.tax_number AS contact_tax_number, contacts.tax_office AS contact_tax_office';
}

/**
 * pg_order_tax() for a row read with pg_order_tax_columns_sql(). Pure.
 *
 * @param array $row
 * @return array tax_number, tax_office
 */
function pg_order_tax_joined(array $row)
{
    return pg_order_tax_of($row, array(
        'first_name' => $row['contact_first_name'] ?? '',
        'last_name' => $row['contact_last_name'] ?? '',
        'tax_number' => $row['contact_tax_number'] ?? '',
        'tax_office' => $row['contact_tax_office'] ?? '',
    ));
}

/**
 * What a checkout form writes on its order. An emptied box clears what was
 * typed before; a form without the boxes writes nothing. The office goes
 * with the number: a new number never keeps the office of the one before.
 * Written as on the card (pg_checkout_tax_number()), cut to the columns.
 * Pure.
 *
 * @param string|null $number  as typed, null when the form had no such box
 * @param string|null $office  as typed, null when the form had no such box
 * @param string      $country the billing country's two letters
 * @return array column => value
 */
function pg_order_tax_typed($number, $office, $country)
{
    $values = array();

    if ($number !== null) {
        $values['tax_number'] = pg_checkout_tax_number((string) $number, (string) $country);
    }

    if (($number !== null) || ($office !== null)) {
        $values['tax_office'] = mb_substr(trim((string) $office), 0, 100);
    }

    return $values;
}

/**
 * What is wrong with a tax number typed at a checkout, written as
 * pg_checkout_tax_number() writes it. Pure.
 *
 * @param string $number
 * @param string $country the billing country's two letters
 * @return string plain text, '' when nothing is
 */
function pg_order_tax_number_error($number, $country)
{
    return (($number !== '') && (strtoupper((string) $country) === 'TR') && !preg_match('/^[0-9]{10,11}$/', $number))
        ? lang('The tax number is 10 digits, the identity number 11.') : '';
}

/**
 * Writes the two values on an order that is still a cart, or on one that was
 * just placed.
 *
 * @param int   $order_id
 * @param array $values   tax_number, tax_office, one or both
 * @return bool false when the database refused them
 */
function pg_order_tax_write($order_id, array $values)
{
    $set = array();

    foreach (array('tax_number', 'tax_office') as $column) {
        if (array_key_exists($column, $values)) {
            $set[$column . ' = ?'] = (string) $values[$column];
        }
    }

    if (((int) $order_id <= 0) || !$set || !pg_order_tax_ready()) {
        return true;
    }

    return (bool) db_q("UPDATE orders SET " . implode(', ', array_keys($set)) . " WHERE id = ?", array_merge(array_values($set), array((int) $order_id)));
}

/**
 * Keeps the tax boxes of a checkout form on its order, whatever the buyer
 * chose for the contact card.
 *
 * @param int      $order_id
 * @param liveform $form
 * @return void
 */
function pg_order_tax_save_typed($order_id, $form)
{
    $typed = function ($name) use ($form) {
        return $form->field_in_session($name) ? (string) $form->get_field_value($name) : null;
    };

    pg_order_tax_write($order_id, pg_order_tax_typed($typed('tax_number'), $typed('tax_office'), (string) $form->get_field_value('billing_country')));
}

/**
 * Settles the number of an order as it is placed: one without its own takes
 * the contact card's, so a card changed later leaves the order alone. One that
 * names another person than the card takes none (pg_order_tax_of()).
 *
 * @param int $order_id
 * @return void
 */
function pg_order_tax_settle($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_order_tax_ready()) {
        return;
    }

    $order = db_item("SELECT id, contact_id, tax_number, tax_office FROM orders WHERE id = '" . $order_id . "' LIMIT 1");

    if (!is_array($order)) {
        return;
    }

    $tax = pg_order_tax($order);

    if ($tax !== array('tax_number' => (string) $order['tax_number'], 'tax_office' => (string) $order['tax_office'])) {
        pg_order_tax_write($order_id, $tax);
    }
}

/**
 * Fills the orders placed before the columns were there with the number
 * their screen showed until then, the contact card's, for one range of ids.
 * An order that keeps a number, one of an earlier holder of the contact's
 * number, and a cart, are left alone.
 *
 * @param int $after the last id done
 * @param int $to    the last id of this range
 * @return int|false orders filled, false when the query failed
 */
function pg_order_tax_fill_range($after, $to)
{
    $done = db_q("UPDATE orders
        INNER JOIN contacts ON contacts.id = orders.contact_id
        SET orders.tax_number = contacts.tax_number, orders.tax_office = contacts.tax_office
        WHERE (orders.id > ?) AND (orders.id <= ?) AND (orders.status <> 'incomplete')
            AND (orders.tax_number = '') AND (orders.tax_office = '')
            AND ((contacts.tax_number <> '') OR (contacts.tax_office <> ''))" . pg_contact_since_sql('orders', null), array((int) $after, (int) $to));

    return ($done === false) ? false : max(0, (int) mysqli_affected_rows(db::$con));
}
