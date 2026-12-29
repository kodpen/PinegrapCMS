<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The fee of a designed form (custom_form widget). A form's payment setting
 * names a fee product; the amount is that product's price or a figure the
 * visitor typed into a numeric field, held between a minimum and a maximum.
 * The fee is charged as a one-line order of the fee product, so receipts,
 * refunds, reports and invoices come from the order.
 *
 * Amounts are integer minor units, as products.price and orders.total.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The largest fee in minor units: the widest value of the signed INT
// columns orders.total and order_items.price.
if (!defined('PG_FORM_FEE_MAX')) {
    define('PG_FORM_FEE_MAX', 2147483647);
}

/**
 * A form's payment setting in its one shape: product_id (0 = no fee),
 * amount_source ('product' or 'field'), amount_field (the field's name),
 * amount_min and amount_max (minor units, 0 = no bound; a minimum over the
 * maximum is swapped), offline (offline payment allowed, 0 or 1). Unknown
 * keys are dropped.
 *
 * @param  mixed $raw
 * @return array
 */
function pg_form_fee_settings_clean($raw)
{
    $raw = is_array($raw) ? $raw : array();
    $int = function ($key) use ($raw) {
        $value = isset($raw[$key]) && is_scalar($raw[$key]) ? (int) $raw[$key] : 0;
        return max(0, $value);
    };

    $min = $int('amount_min');
    $max = $int('amount_max');

    if ($min > 0 && $max > 0 && $min > $max) {
        list($min, $max) = array($max, $min);
    }

    $source = isset($raw['amount_source']) ? (string) $raw['amount_source'] : '';
    $offline = isset($raw['offline']) ? $raw['offline'] : 0;

    return array(
        'product_id'    => $int('product_id'),
        'amount_source' => ($source === 'field') ? 'field' : 'product',
        'amount_field'  => isset($raw['amount_field']) && is_scalar($raw['amount_field'])
                               ? mb_substr(trim((string) $raw['amount_field']), 0, 100) : '',
        'amount_min'    => $min,
        'amount_max'    => $max,
        'offline'       => (!empty($offline) && $offline !== '0') ? 1 : 0,
    );
}

/**
 * The fee one submission of a form owes.
 *
 * $settings is a payment setting (pg_form_fee_settings_clean()) plus
 * product_price, the fee product's price in minor units, which the caller
 * reads. $values are the submitted answers by field name.
 *
 * null: the form asks for no payment (no fee product, or a product priced
 * 0). Otherwise array('ok', 'amount', 'product_id', 'offline', 'error'),
 * where a refused amount has ok false and error 'no_amount' (nothing
 * positive could be read), 'fraction' (a third decimal other than 0, or no
 * one amount; 'typed' then has the text), 'below_min' or 'above_max' (also a figure past
 * PG_FORM_FEE_MAX, which no order can hold). A figure outside the
 * bounds is refused, never moved to the bound: the visitor sees what is
 * charged.
 *
 * @param  mixed $settings
 * @param  array $values
 * @return array|null
 */
function pg_form_fee($settings, $values)
{
    if (!is_array($settings)) {
        return null;
    }

    $clean = pg_form_fee_settings_clean($settings);

    if ($clean['product_id'] <= 0) {
        return null;
    }

    $fee = array(
        'ok'         => false,
        'amount'     => 0,
        'product_id' => $clean['product_id'],
        'offline'    => $clean['offline'],
        'error'      => '',
    );

    if ($clean['amount_source'] === 'product') {
        $price = isset($settings['product_price']) ? (int) $settings['product_price'] : 0;

        if ($price <= 0) {
            return null;
        }

        $fee['ok'] = true;
        $fee['amount'] = $price;

        return $fee;
    }

    $values = is_array($values) ? $values : array();
    $raw = ($clean['amount_field'] !== '' && isset($values[$clean['amount_field']]))
        ? $values[$clean['amount_field']] : '';

    if (is_array($raw)) {
        $raw = (count($raw) === 1) ? reset($raw) : '';
    }

    // Rounded as a float first: a figure past the integer range would wrap
    // into an arbitrary amount when cast.
    $minor = is_scalar($raw) ? round(pg_parse_amount((string) $raw) * 100) : 0.0;
    $amount = ($minor > 0 && $minor <= PG_FORM_FEE_MAX) ? (int) $minor : 0;

    if ($minor > PG_FORM_FEE_MAX) {
        // orders.total and order_items.price are signed INT columns: a
        // larger figure fails the order's insert on a strict server, or is
        // stored cut to the column's limit and charged as that.
        $fee['error'] = 'above_max';
    } elseif ($amount <= 0) {
        $fee['error'] = 'no_amount';
    } elseif (pg_money_decimals_refusal('', $raw, pg_shop_currency_code()) !== '') {
        $fee['error'] = 'fraction';
        $fee['typed'] = $raw;
    } elseif ($clean['amount_min'] > 0 && $amount < $clean['amount_min']) {
        $fee['error'] = 'below_min';
    } elseif ($clean['amount_max'] > 0 && $amount > $clean['amount_max']) {
        $fee['error'] = 'above_max';
    } else {
        $fee['ok'] = true;
        $fee['amount'] = $amount;
    }

    return $fee;
}

// A choice worth nothing: "0", "0,00", "0.00".
function pg_form_fee_zero($value)
{
    return is_scalar($value) && (preg_match('/^0+([.,]0+)?\z/', trim((string) $value)) === 1);
}

/**
 * Whether a form with a fee asks none for these answers. The amount comes from
 * a field, and the form's own rules hid that field (a fee for a market, none
 * for a street party), or the answer is one of the form's own choices worth 0.
 * A figure a person types is another matter: an empty box or a typed 0 is
 * refused by pg_form_fee(), or a fee would be lost unseen. Pure.
 *
 * @param array $settings pg_form_fee_settings_clean()
 * @param array $fields   the form's fields (id, name, type)
 * @param array $values   the answers by field id
 * @param array $hidden   the fields a rule hid, by id
 * @return bool
 */
function pg_form_fee_unasked($settings, $fields, $values, $hidden)
{
    if (($settings['amount_source'] ?? '') !== 'field') {
        return false;
    }

    foreach ((array) $fields as $field) {
        if ((string) $field['name'] !== (string) $settings['amount_field']) {
            continue;
        }

        if (isset($hidden[$field['id']])) {
            return true;
        }

        $value = $values[$field['id']] ?? '';
        $value = (is_array($value) && (count($value) === 1)) ? reset($value) : $value;

        return in_array((string) ($field['type'] ?? ''), array('pick list', 'radio button'), true) && pg_form_fee_zero($value);
    }

    return false;
}

/**
 * Whether this installation stores the fee (2026.11.0, 11.0.158):
 * custom_form_pages.payment, forms.order_id and forms.paid_at. Code that
 * lands before the upgrade reads no fee and writes none.
 *
 * @return bool
 */
function pg_form_payment_ready()
{
    return pg_schema_has('custom_form_pages', 'payment')
        && pg_schema_has('forms', 'order_id')
        && pg_schema_has('forms', 'paid_at');
}

/**
 * custom_form_pages.payment as the setting: NULL, '' or JSON that does not
 * read is a form without a fee (product_id 0).
 *
 * @param  mixed $stored
 * @return array
 */
function pg_form_fee_settings_decode($stored)
{
    $raw = (is_string($stored) && $stored !== '') ? json_decode($stored, true) : null;

    return pg_form_fee_settings_clean(is_array($raw) ? $raw : array());
}

/**
 * The fee products a list of stored settings names, once each. Pure.
 *
 * @param  array $stored custom_form_pages.payment values
 * @return int[]
 */
function pg_form_fee_named_product_ids($stored)
{
    $ids = array();

    foreach ((array) $stored as $value) {
        $id = pg_form_fee_settings_decode($value)['product_id'];

        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    return array_values($ids);
}

/**
 * The setting as custom_form_pages.payment stores it: '' for a form without
 * a fee product, so a switched-off fee leaves no stale amounts behind.
 *
 * @param  mixed $raw
 * @return string
 */
function pg_form_fee_settings_encode($raw)
{
    $clean = pg_form_fee_settings_clean($raw);

    return ($clean['product_id'] > 0) ? (string) json_encode($clean) : '';
}

/**
 * The columns of a record's fee order and its one line. Pure.
 *
 * $fee is an accepted pg_form_fee() answer, $contact the record's contact
 * as the form's contact fields gave it (contact_id, user_id, first_name,
 * last_name, company, email_address, phone_number, address_1, address_2,
 * city, state, zip_code, country; any may be missing), $product_name the fee
 * product's name, $currency the site's currency code, $offline_on whether
 * the store takes offline payments at all.
 *
 * The amount is the order's total as the visitor saw it: one line, quantity
 * 1, no tax or shipping added on top. The order is written incomplete; its
 * payment completes it through pg_order_complete().
 *
 * @param  array  $fee
 * @param  array  $contact
 * @param  string $product_name
 * @param  string $currency
 * @param  bool   $offline_on
 * @return array|null order (column => value), item (column => value); null
 *                    for a refused or empty fee
 */
function pg_form_payment_order_columns($fee, $contact, $product_name, $currency, $offline_on)
{
    if (!is_array($fee) || empty($fee['ok']) || (int) ($fee['amount'] ?? 0) <= 0 || (int) ($fee['product_id'] ?? 0) <= 0) {
        return null;
    }

    $contact = is_array($contact) ? $contact : array();
    $text = function ($key, $length) use ($contact) {
        return isset($contact[$key]) && is_scalar($contact[$key]) ? mb_substr(trim((string) $contact[$key]), 0, $length) : '';
    };
    $amount = (int) $fee['amount'];

    $order = array(
        'status'                  => 'incomplete',
        'user_id'                 => max(0, (int) ($contact['user_id'] ?? 0)),
        'contact_id'              => max(0, (int) ($contact['contact_id'] ?? 0)),
        'currency_code'           => (string) $currency,
        'billing_first_name'      => $text('first_name', 50),
        'billing_last_name'       => $text('last_name', 50),
        'billing_company'         => $text('company', pg_order_company_length()),
        'billing_address_1'       => $text('address_1', pg_address_line_length()),
        'billing_address_2'       => $text('address_2', pg_address_line_length()),
        'billing_city'            => $text('city', 50),
        'billing_state'           => $text('state', 50),
        'billing_zip_code'        => $text('zip_code', 50),
        'billing_country'         => $text('country', 50),
        'billing_phone_number'    => $text('phone_number', 50),
        'billing_email_address'   => $text('email_address', 100),
        'subtotal'                => $amount,
        'total'                   => $amount,
        'offline_payment_allowed' => ($offline_on && !empty($fee['offline'])) ? 1 : 0,
        // No box asks about mailings on this path, and the column starts at 1.
        'opt_in'                  => 0,
    );

    $item = array(
        'product_id'   => (int) $fee['product_id'],
        'product_name' => mb_substr((string) $product_name, 0, 255),
        'quantity'     => 1,
        'price'        => $amount,
        'tax'          => 0,
        'tax_total'    => 0,
    );

    return array('order' => $order, 'item' => $item);
}

/**
 * Writes the fee order of a submitted record and points the record at it
 * (forms.order_id), modelled on pg_subscription_renewal_order_write(): an
 * incomplete order with one order_items line of the fee product, billing
 * from the record's contact fields, orders.notes untouched. The payment
 * (or the order screen's offline path) completes it, and the completion
 * marks the record paid (pg_form_payment_mark_paid()).
 *
 * A record that already points at an order keeps it: a retried payment
 * charges the same order.
 *
 * @param  int   $record_id forms.id
 * @param  array $fee       an accepted pg_form_fee() answer
 * @param  array $contact   see pg_form_payment_order_columns()
 * @return int the order's id, 0 when none was written
 */
function pg_form_payment_order_write($record_id, $fee, $contact)
{
    $record_id = (int) $record_id;

    if ($record_id <= 0 || !pg_form_payment_ready()) {
        return 0;
    }

    $existing = (int) db_value("SELECT order_id FROM forms WHERE id = '$record_id' LIMIT 1");

    if ($existing > 0) {
        return $existing;
    }

    $product_name = (string) db_value("SELECT name FROM products WHERE id = '" . (int) ($fee['product_id'] ?? 0) . "' LIMIT 1");
    $columns = pg_form_payment_order_columns($fee, $contact, $product_name, BASE_CURRENCY_CODE, ECOMMERCE_OFFLINE_PAYMENT == true);
    $order_id = pg_form_payment_order_insert($columns);

    if ($order_id <= 0) {
        return 0;
    }

    // Only a record that still points at no order takes this one.
    db_q("UPDATE forms SET order_id = ? WHERE id = ? AND order_id = 0", array($order_id, $record_id)) or output_error('Query failed.');

    return $order_id;
}

/**
 * What orders.legal_acceptance of a fee order keeps: the language of the page
 * the visitor sent the form or the booking from. The payment completes the
 * order from its row (pg_order_complete_from_payment()), and the e-mails that
 * waited for it are written in that language (pg_order_mail_lang()). No legal
 * document is shown on such a page, in any language of the site, so the order
 * says so and none is kept or mailed as accepted. Pure.
 *
 * @param string $language pg_tr_language(), '' for the site's own
 * @param int    $at
 * @return string JSON
 */
function pg_form_payment_order_language($language, $at)
{
    return pg_order_no_document_shown_json($at, $language);
}

/**
 * Writes a one-line fee order from pg_form_payment_order_columns(): the
 * incomplete order with a new reference code, its order_items line and, for a
 * gift card, the card's recipient. A booking's deposit order is written the
 * same way.
 *
 * @param  array|null $columns order, item
 * @return int the order's id, 0 when none was written
 */
function pg_form_payment_order_insert($columns)
{
    if (!is_array($columns) || empty($columns['order']) || empty($columns['item'])) {
        return 0;
    }

    $order = $columns['order'];
    $order['reference_code'] = generate_order_reference_code();
    $order['last_modified_timestamp'] = time();

    if (pg_schema_has('orders', 'type')) {
        $order['type'] = 'online';
    }

    if (pg_schema_has('orders', 'legal_acceptance')) {
        $order['legal_acceptance'] = pg_form_payment_order_language(pg_tr_active() ? pg_tr_language() : '', time());
    }

    if (!db_q("INSERT INTO orders (" . implode(', ', array_keys($order)) . ")
        VALUES (" . implode(', ', array_fill(0, count($order), '?')) . ")", array_values($order))) {
        return 0;
    }

    $order_id = (int) mysqli_insert_id(db::$con);
    $item = array('order_id' => $order_id, 'ship_to_id' => 0) + $columns['item'];

    db_q("INSERT INTO order_items (" . implode(', ', array_keys($item)) . ")
        VALUES (" . implode(', ', array_fill(0, count($item), '?')) . ")", array_values($item)) or output_error('Query failed.');

    // Read before the next query, which sets it back to 0.
    $item_id = (int) mysqli_insert_id(db::$con);

    // A gift card is mailed from its recipient row, which the checkout's form
    // writes. A fee asks for no recipient: the code goes to whoever pays it.
    if ((int) db_value("SELECT gift_card FROM products WHERE id = '" . (int) $item['product_id'] . "' LIMIT 1") === 1) {
        $card = array(
            'order_id'                => $order_id,
            'order_item_id'           => $item_id,
            'quantity_number'         => 1,
            'from_name'               => mb_substr(trim(($order['billing_first_name'] ?? '') . ' ' . ($order['billing_last_name'] ?? '')), 0, 100),
            'recipient_email_address' => (string) ($order['billing_email_address'] ?? ''),
            'message'                 => '',
            'delivery_date'           => '0000-00-00',
        );

        db_q("INSERT INTO order_item_gift_cards (" . implode(', ', array_keys($card)) . ")
            VALUES (" . implode(', ', array_fill(0, count($card), '?')) . ")", array_values($card)) or output_error('Query failed.');
    }

    return $order_id;
}

/**
 * The statement that marks the records of a paid order paid. Pure.
 * paid_at is written once: a second completion message for the same order
 * finds no record still at 0 and changes nothing. The order's own paid_at
 * decides, or a total of 0 on a placed order (pg_order_payment_settled_sql()):
 * an offline payment completes the order with paid_at 0, and its record waits
 * until staff record the payment (pg_order_mark_paid()). A part the order's
 * gift cards left unpaid holds it too, until staff record that part
 * (pg_order_gift_card_short_paid()).
 *
 * @param  int  $order_id
 * @param  int  $now
 * @param  bool $short_known orders.gift_card_short exists
 * @return array|null sql, params; null for no order
 */
function pg_form_payment_mark_paid_query($order_id, $now, $short_known = false)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return null;
    }

    return array(
        'sql'    => 'UPDATE forms INNER JOIN orders ON orders.id = forms.order_id'
            . ' SET forms.paid_at = ? WHERE forms.order_id = ? AND forms.paid_at = 0 AND ' . pg_order_payment_settled_sql()
            . pg_order_gift_card_short_none_sql('orders', (bool) $short_known),
        'params' => array(max(1, (int) $now), $order_id),
    );
}

/**
 * Marks the record a paid order paid for, called by pg_order_complete() for
 * every order it completes and by pg_order_mark_paid() when staff record a
 * payment; an order no record points at, or one not yet paid, changes
 * nothing. A record marked by this call is announced as form.paid, sends
 * the form's e-mails it held back at submit (pg_cf_form_mails_send_for_record())
 * and starts the form's campaigns (pg_form_payment_campaigns()).
 *
 * @param  int      $order_id
 * @param  int|null $now
 * @return bool whether a record was marked by this call
 */
function pg_form_payment_mark_paid($order_id, $now = null)
{
    if (!pg_form_payment_ready()) {
        return false;
    }

    $query = pg_form_payment_mark_paid_query($order_id, ($now === null) ? time() : $now, pg_order_gift_card_short_ready());

    if ($query === null) {
        return false;
    }

    db_q($query['sql'], $query['params']) or output_error('Query failed.');

    if (mysqli_affected_rows(db::$con) <= 0) {
        return false;
    }

    // The record is shown from now on; a payment service's message has no
    // signed-in user whose request would empty the page cache.
    pg_page_cache_mark_dirty();

    $row = db_item(
        "SELECT forms.id, forms.page_id, forms.reference_code, forms.contact_id, forms.order_id,
            forms.paid_at, forms.user_id, orders.order_number" . (pg_schema_has('orders', 'legal_acceptance') ? ", orders.legal_acceptance" : "") . "
        FROM forms
        LEFT JOIN orders ON orders.id = forms.order_id
        WHERE forms.order_id = '" . e((int) $order_id) . "'
        LIMIT 1"
    );

    if ($row) {
        // What the form gives, before the event and the e-mails tell of it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');
        $row['contact_id'] = pg_form_gives_paid($row);

        pg_announce('form.paid', pg_form_paid_event_payload($row));

        pg_cf_form_mails_send_for_record($row);
        pg_form_payment_campaigns($row);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_account_mails.php');
        pg_form_account_tell_paid($row);
    }

    return true;
}

/**
 * Starts the "Custom Form Submitted" campaigns of a record whose fee was just
 * paid; a profile's delay counts from now. The order is not named to them: a
 * campaign with an order is read as one about a cart. Their language is the
 * one the payer ordered in, as the form's own e-mails.
 *
 * @param array $record forms row: page_id, contact_id; legal_acceptance of
 *                      the fee's order
 * @return void
 */
function pg_form_payment_campaigns(array $record)
{
    if ((int) ($record['contact_id'] ?? 0) <= 0) {
        return;
    }

    pg_auto_campaign_renderer_language();

    pg_order_mail_lang($record, function () use ($record) {
        create_auto_email_campaigns(array(
            'action'         => 'custom_form_submitted',
            'action_item_id' => (int) $record['page_id'],
            'contact_id'     => (int) $record['contact_id']));
    });
}

/**
 * When the "Custom Form Submitted" campaigns of a form start: '' at the send
 * (no fee), 'always' at the payment of its fee, 'maybe' at either. An amount
 * read from an answer can come to nothing to pay (pg_form_fee_unasked(), a 0
 * staff type in), and the record a product's order makes on the form owes no
 * fee of its own.
 *
 * @param int $page_id
 * @return string
 */
function pg_form_payment_campaign_start($page_id)
{
    $settings = pg_form_payment_settings($page_id);

    if ($settings === null) {
        return '';
    }

    if (($settings['amount_source'] !== 'product')
        || ((int) db_value("SELECT COUNT(*) FROM products WHERE (submit_form = '1') AND (submit_form_custom_form_page_id = '" . (int) $page_id . "')") > 0)) {
        return 'maybe';
    }

    return 'always';
}

/**
 * A record's payment: 'none' (no fee order, or a schema before the fee
 * columns), 'unpaid' (an order not yet paid) or 'paid'; for a row read with
 * fee_ended (pg_form_payment_ended_sql()) also 'refunded' or 'cancelled',
 * whatever was paid before, and 'unpaid' once the payment was taken back. Pure.
 *
 * @param  array $row forms row, order_id, paid_at and fee_ended when present
 * @return string
 */
function pg_form_payment_state($row)
{
    if ((int) ($row['order_id'] ?? 0) <= 0) {
        return 'none';
    }

    if (in_array($row['fee_ended'] ?? '', array('refunded', 'cancelled'), true)) {
        return $row['fee_ended'];
    }

    return (((int) ($row['paid_at'] ?? 0) > 0) && (($row['fee_ended'] ?? '') !== 'taken_back')) ? 'paid' : 'unpaid';
}

/**
 * How a record's fee order ended, for a query over the forms table:
 * 'refunded' once the whole of what was paid went back, by the payment and
 * by gift cards (pg_order_refund_state_sql()), with or without a cancellation, 'cancelled' for a cancelled order whose money did not (or
 * was never paid), 'taken_back' for a fee that was paid while its order waits
 * for the payment again (pg_order_unmark_paid()), '' for any other.
 * forms.paid_at keeps the time the fee was paid, so it says none of them; an
 * order that is restored, or paid again, reads '' again. A part refunded
 * leaves the fee paid. A deleted order reads as delete_order_locked() kept it
 * in config_text, a table older than the fee columns. Pure; the caller checks
 * pg_form_payment_ready() first. Where functions.php is not loaded,
 * pg_form_payment_stands_sql() asks whether the fee is paid.
 *
 * @param  string $table the forms table's name or alias in the query
 * @return string SQL
 */
function pg_form_payment_ended_sql($table = 'forms')
{
    return "COALESCE((SELECT CASE"
        . " WHEN " . pg_order_refund_state_sql(array('refunded_amount' => true, 'refund_status' => true, 'paid_at' => true, 'order_refunds' => true)) . " = 'refunded' THEN 'refunded'"
        . " WHEN orders.status = 'cancelled' THEN 'cancelled'"
        . " WHEN (" . $table . ".paid_at > 0) AND (orders.paid_at = 0) AND (orders.total > 0) THEN 'taken_back'"
        . " ELSE '' END FROM orders WHERE orders.id = " . $table . ".order_id),"
        . " (SELECT config_text.value FROM config_text WHERE config_text.name = CONCAT('form_fee_ended_', " . $table . ".order_id)), '')";
}

/**
 * The condition that is true while a record's fee is paid and its order did
 * not end: what pg_form_payment_ended_sql() answers with '' for a paid
 * record, written out without the order helpers that rule is put together
 * from, as get_file.php (includes/record_files.php) runs without
 * functions.php. tests/order_refund_state_test.php holds the two to each
 * other. Pure, and it calls nothing; the caller checks that the columns are
 * there first.
 *
 * @param  string $table the forms table's name or alias in the query
 * @return string SQL
 */
function pg_form_payment_stands_sql($table = 'forms')
{
    $cards = '(SELECT COALESCE(SUM(applied_gift_cards.amount), 0) FROM applied_gift_cards WHERE applied_gift_cards.order_id = orders.id)';
    $returned = "(SELECT COALESCE(SUM(order_refunds.amount_cents), 0) FROM order_refunds WHERE order_refunds.order_id = orders.id AND order_refunds.refund_type = 'return_gift_card')";
    $refunded = 'COALESCE(orders.refunded_amount, 0)';

    return '((' . $table . '.paid_at > 0)'
        . ' AND NOT EXISTS (SELECT 1 FROM orders WHERE (orders.id = ' . $table . ".order_id) AND ((orders.status = 'cancelled') OR (COALESCE(orders.refund_status, '') = 'refunded')"
        . ' OR ((orders.paid_at = 0) AND (orders.total > 0))'
        . ' OR ((' . $refunded . ' >= orders.total) AND (' . $cards . ' <= ' . $returned . ') AND ((' . $refunded . ' > 0) OR (' . $cards . ' > 0)))))'
        . " AND NOT EXISTS (SELECT 1 FROM config_text WHERE (config_text.name = CONCAT('form_fee_ended_', " . $table . ".order_id)) AND (config_text.value != '')"
        . ' AND NOT EXISTS (SELECT 1 FROM orders WHERE orders.id = ' . $table . '.order_id)))';
}

/**
 * The condition that is true while the payment of a record's fee order is
 * taken back (pg_order_unmark_paid()). forms.paid_at stays then, so whatever
 * is still to be given for the payment asks the order too. An order with
 * nothing to pay has no payment to take back. Pure; the caller
 * checks pg_form_payment_ready() first.
 *
 * @param  string $table the forms table's name or alias in the query
 * @return string SQL
 */
function pg_form_payment_taken_back_sql($table = 'forms')
{
    return "EXISTS (SELECT 1 FROM orders WHERE (orders.id = " . $table . ".order_id) AND (orders.paid_at = 0) AND (orders.total > 0))";
}

/**
 * The condition that keeps the records whose fee order is not yet paid, or
 * whose payment was taken back; a cancelled order waits for no payment. Pure; the caller checks pg_form_payment_ready() first.
 *
 * @param  string $table the forms table's name or alias in the query
 * @return string
 */
function pg_form_payment_unpaid_where($table = 'forms')
{
    return '(' . $table . '.order_id > 0 AND ' . pg_form_payment_ended_sql($table) . " = CASE WHEN " . $table . ".paid_at = 0 THEN '' ELSE 'taken_back' END)";
}

/**
 * The form.paid payload: identifiers only, as form.submitted, since a form
 * carries whatever the operator drew on it; a subscriber reads the record
 * from /forms/{id}/submissions/{submission_id}. Pure.
 *
 * @param  array $row forms row with order_number
 * @return array
 */
function pg_form_paid_event_payload($row)
{
    $contact_id = (int) ($row['contact_id'] ?? 0);
    $paid_at = (int) ($row['paid_at'] ?? 0);
    $order_number = (string) ($row['order_number'] ?? '');

    return array(
        'id'             => (int) ($row['id'] ?? 0),
        'form_id'        => (int) ($row['page_id'] ?? 0),
        'reference_code' => (string) ($row['reference_code'] ?? ''),
        'contact_id'     => ($contact_id > 0) ? $contact_id : null,
        'order_id'       => (int) ($row['order_id'] ?? 0),
        'order_number'   => (($order_number !== '') && ($order_number !== '0')) ? $order_number : null,
        'paid_at'        => ($paid_at > 0) ? gmdate('Y-m-d\TH:i:s\Z', $paid_at) : null,
    );
}

/**
 * A record's fee for the staff screens: the state (pg_form_payment_state()),
 * what it is read from (order_id, paid_at and fee_ended, as
 * pg_submitted_form_list_payment_badge() takes them) and its order's id,
 * number, payment method, status, paid_at and gift_card_short; null when the
 * schema has no fee columns or the record no fee order.
 *
 * @param  int $record_id
 * @return array|null state, order_id, paid_at, fee_ended, order
 */
function pg_form_payment_record($record_id)
{
    if (!pg_form_payment_ready()) {
        return null;
    }

    $row = db_item(
        "SELECT forms.order_id, forms.paid_at, orders.id AS found_order_id, orders.order_number,
            orders.payment_method, orders.transaction_id, orders.status, orders.total, orders.paid_at AS order_paid_at, orders.order_date, orders.type,
            " . pg_order_gift_card_short_select_sql('orders', pg_order_gift_card_short_ready()) . "
            , " . pg_form_payment_ended_sql('forms') . " AS fee_ended
        FROM forms
        LEFT JOIN orders ON orders.id = forms.order_id
        WHERE forms.id = '" . e((int) $record_id) . "'"
    );

    if (!$row || (pg_form_payment_state($row) === 'none')) {
        return null;
    }

    return array(
        'state' => pg_form_payment_state($row),
        'order_id' => (int) $row['order_id'],
        'paid_at' => (int) $row['paid_at'],
        'fee_ended' => (string) $row['fee_ended'],
        'order' => ((int) $row['found_order_id'] > 0) ? array(
            'id'             => (int) $row['found_order_id'],
            'order_number'   => (string) $row['order_number'],
            'payment_method' => (string) $row['payment_method'],
            'transaction_id' => (string) $row['transaction_id'],
            'status'         => (string) $row['status'],
            'paid_at'        => (int) $row['order_paid_at'],
            'total'          => (int) $row['total'],
            'order_date'     => (int) $row['order_date'],
            'type'           => (string) $row['type'],
            'gift_card_short' => (int) $row['gift_card_short'],
        ) : null,
    );
}
