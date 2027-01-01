<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words an ERP bell row keeps as a key, so each reader reads them in
 * their own language: "Walk-in sale" in place of an account's name, the
 * channel of a product sold at a loss, and why an order did not get its
 * automatic invoice. A row written during a checkout would otherwise keep
 * the shopper's language for the people who run the store.
 *
 * A key is a short JSON text, {"key":"web_store"} or
 * {"key":"books_locked","vars":["2026-11-30","2026-11-12"]}. Everything else
 * a row holds - an account's name, a database error, a text stored before
 * the keys - is printed as it is (erp_notice_text()).
 *
 * The bell reads this file without the ERP loaded, so it lives here and
 * needs nothing of the module. Loaded where it is needed (require_once), not
 * by functions.php.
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
 * A key as a bell row stores it. Pure.
 *
 * @param string $key   One of erp_notice_sentence()'s
 * @param array  $vars  Its values: a text or number each, or a list of field names
 * @return string
 */
function erp_notice_key($key, $vars = array())
{
    $data = array('key' => (string) $key);

    if (!empty($vars)) {
        $data['vars'] = array_values((array) $vars);
    }

    $text = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

    return is_string($text) ? $text : '';
}

/**
 * The key and values of a stored text, null when it is no key. Pure.
 *
 * @param mixed $stored
 * @return array|null ['key' => string, 'vars' => list of strings and lists of strings]
 */
function erp_notice_key_parts($stored)
{
    $stored = is_scalar($stored) ? (string) $stored : '';

    if (strncmp($stored, '{"key":"', 8) !== 0) {
        return null;
    }

    $data = json_decode($stored, true);

    if (!is_array($data) || !is_string($data['key'] ?? null)) {
        return null;
    }

    $vars = array();

    foreach ((array) ($data['vars'] ?? array()) as $value) {
        $vars[] = is_array($value)
            ? array_values(array_map('strval', array_filter($value, 'is_scalar')))
            : (string) $value;
    }

    return array('key' => $data['key'], 'vars' => $vars);
}

/**
 * What a stored text says in the language of the request: a key's sentence,
 * any other text as it is. Plain text; the caller escapes it.
 *
 * @param mixed $stored
 * @return string
 */
function erp_notice_text($stored)
{
    $parts = erp_notice_key_parts($stored);
    $text = ($parts !== null) ? erp_notice_sentence($parts['key'], $parts['vars']) : null;

    return ($text !== null) ? $text : (is_scalar($stored) ? (string) $stored : '');
}

/**
 * A stored text that fits its column: a key too long for it gives way to its
 * sentence, cut, as half a key says nothing.
 *
 * @param mixed $stored
 * @param int   $length  Characters
 * @return string
 */
function erp_notice_fit($stored, $length)
{
    $stored = is_scalar($stored) ? trim((string) $stored) : '';

    return mb_substr((mb_strlen($stored) > (int) $length) ? erp_notice_text($stored) : $stored, 0, (int) $length);
}

/**
 * The key among $keys whose sentence, in the language of the request, is
 * $text: for a refusal that reaches the caller as a sentence only.
 *
 * @param string   $text
 * @param string[] $keys  erp_notice_key() each
 * @return string  '' when it is none of them
 */
function erp_notice_key_of($text, $keys)
{
    foreach ((array) $keys as $key) {
        if (((string) $text !== '') && (erp_notice_text($key) === (string) $text)) {
            return $key;
        }
    }

    return '';
}

/**
 * The sentence of a key in the language of the request, null for a key this
 * version does not know.
 *
 * @param string $key
 * @param array  $vars
 * @return string|null
 */
function erp_notice_sentence($key, $vars = array())
{
    $first = $vars[0] ?? '';
    $second = $vars[1] ?? '';

    switch ((string) $key) {
        case 'walk_in':
            return lang('Walk-in sale');

        case 'web_store':
            return lang('Web store');

        case 'marketplace_account':
            return lang(array('string' => 'Marketplace account #{var:1}', 'vars' => array((int) $first)));

        // Why an order is not invoiced: the order screen's own sentences.
        case 'order_missing':
            return lang('Order not found.');

        case 'order_cancelled':
            return lang('A cancelled order is not invoiced.');

        case 'order_unfinished':
            return lang('The order has not been completed yet (the checkout did not finish); it can be invoiced once it is.');

        case 'order_incomplete':
            return lang('An order is invoiced once it is complete.');

        case 'order_invoiced':
            return lang('This order has already been invoiced.');

        case 'order_invoiced_outside':
            return lang('This order is marked as invoiced outside Pinegrap. Issue its invoice from the Invoice and delivery documents card of the order, which asks first.');

        case 'order_busy':
            return lang('This order is being invoiced right now. Look at it again in a moment.');

        case 'order_empty':
            return lang('This order has no items.');

        case 'nothing_charged':
            return lang('None of the lines of this order was charged when it was placed, so there is nothing to invoice yet.');

        // Why an order does not stand on an invoice with others
        // (includes/erp/invoice_from_orders.php).
        case 'order_counter_sale':
            return lang('A counter sale is invoiced on its own.');

        case 'order_money_received':
            return lang('Money, a gift card or store credit was already received on this order, so it is invoiced on its own.');

        case 'order_not_on_account':
            return lang('This order was not put on the customer\'s account, so it is invoiced on its own.');

        case 'order_no_account':
            return lang('The customer of this order has no account yet, so it cannot share an invoice.');

        // Values: the number of the first order on the invoice; before it the
        // order's own currency, after it that order's.
        case 'order_other_account':
            return lang(array('string' => 'This order belongs to another account than order #{var:1}.', 'vars' => array($first)));

        case 'order_other_currency':
            return lang(array('string' => 'This order was charged in {var:1}, but order #{var:2} in {var:3}.', 'vars' => array($first, $second, $vars[2] ?? '')));

        case 'order_other_price_mode':
            return lang(array('string' => 'The prices of this order and of order #{var:1} are not kept alike: one holds the tax, the other adds it.', 'vars' => array($first)));

        // Why no invoice was written for several orders.
        case 'orders_too_few':
            return lang('An invoice for several orders needs at least two orders that can share it.');

        case 'orders_too_many':
            return lang(array('string' => 'One invoice can stand for {var:1} orders at most.', 'vars' => array($first)));

        case 'orders_need_update':
            return lang('One invoice for several orders comes with the software update; run the update to use it.');

        // Value: the order numbers.
        case 'orders_total_mismatch':
            return lang(array('string' => 'The lines of these orders do not come to their total: {var:1}. No invoice was created.', 'vars' => array($first)));

        case 'orders_changed':
            return lang('One of the orders was paid, cancelled or changed just now. No invoice was created; look at them again.');

        // Values: the currency, the issue date (Y-m-d).
        case 'no_day_rate':
            return lang(array(
                'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates and try again.',
                'vars' => array($first, prepare_form_data_for_output((string) $second, 'date', false)),
            ));

        case 'no_walk_in_account':
            return lang('No walk-in sales account is named in Site Settings › Accounting › Sales, so this sale cannot be invoiced unless a customer is picked.');

        case 'contact_missing':
            return lang('The contact this order belongs to no longer exists, so there is no account to bill.');

        case 'no_contact':
            return lang('This order is not linked to a contact, so there is no account to bill.');

        // Value: the numbers of the accounts.
        case 'account_undecided':
            return lang(array('string' => 'It is not known whether account #{var:1} belongs to the contact of this order, so there is no account to bill. Open the account and say whose it is.', 'vars' => array($first)));

        case 'order_before_contact':
            return lang('This order is older than the contact its number stands for now, and the account to bill cannot be told. No account was opened; create the invoice by hand.');

        // Value: how many characters an account's Address holds. Names nobody,
        // like tax_number_differs; the row says which order it is.
        case 'account_address_long':
            return lang(array('string' => 'The customer has no account yet and one could not be opened: the address is longer than {var:1} characters. Open the account from the customer\'s contact, with a shorter address.', 'vars' => array($first)));

        // Values: the provider's name, the missing fields.
        case 'account_fields':
            return lang(array('string' => '{var:1} will not take the invoice until these are on the account card: {var:2}.', 'vars' => array($first, erp_edoc_fix_summary($second))));

        case 'new_account_fields':
            return lang(array('string' => '{var:1} will not take the invoice until these are on the account card: {var:2}. The customer has no account yet; the invoice would open it from the contact card and the order\'s billing address.', 'vars' => array($first, erp_edoc_fix_summary($second))));

        // Names neither number: the log is never deleted and the bell is
        // pushed to phones (erp_auto_invoice_tax_number_reason()).
        case 'tax_number_differs':
            return lang('The tax number of the order is not the one on the account the invoice would be written to. Check them, then issue the invoice from the order\'s Invoice and delivery documents card.');

        // Names nobody, for the same reason.
        case 'other_person':
            return lang('The order names another person than its customer\'s contact card. Check who the invoice is for, then issue it from the order\'s Invoice and delivery documents card.');

        // Values: the two totals as written.
        case 'total_mismatch':
            return lang(array('string' => 'The invoice total ({var:1}) does not match the order total ({var:2}). The invoice was not created.', 'vars' => array($first, $second)));

        case 'no_rate':
            return lang(array('string' => 'The order was charged in {var:1} and its rate to the home currency is not known, so it cannot be invoiced.', 'vars' => array($first)));

        case 'total_too_large':
            return lang('The total is too large in the home currency.');

        // Values: the lock's date and the document's, Y-m-d.
        case 'books_locked':
            return lang(array(
                'string' => 'The books are locked up to {var:1}, so nothing dated {var:2} can be issued, cancelled or paid. Date it after the lock, or ask whoever keeps the books to move the lock.',
                'vars' => array(prepare_form_data_for_output((string) $first, 'date', false), prepare_form_data_for_output((string) $second, 'date', false)),
            ));

        case 'no_series':
            return lang('No invoice series is set.');

        case 'series_unopened':
            return lang(array('string' => 'The {var:1} number series could not be opened.', 'vars' => array($first)));

        case 'entry_busy':
            return lang('Another entry for the same account or till is still being saved; try again in a moment.');

        case 'no_transaction':
            return lang('Could not start a database transaction.');

        case 'step_gone':
            return lang('This step is not available for the order any more; the screen has been refreshed.');

        case 'not_offered':
            return lang('The order screen does not offer its invoice.');
    }

    return null;
}

/**
 * The short name of each field the repair form can ask for, and which part
 * of the document it belongs to. The provider's refusal says why a field is
 * wanted; this is what the box is called, so a label stays a label.
 *
 * @return array  field => ['group' => 'buyer'|'carrier', 'label' => string]
 */
function erp_edoc_fix_fields()
{
    return array(
        'title' => array('group' => 'buyer', 'label' => lang('Name or title')),
        'tax_number' => array('group' => 'buyer', 'label' => lang('VKN / TCKN')),
        'tax_office' => array('group' => 'buyer', 'label' => lang('Tax office')),
        'address' => array('group' => 'buyer', 'label' => lang('Address')),
        'postcode' => array('group' => 'buyer', 'label' => lang('Zip Code')),
        'city' => array('group' => 'buyer', 'label' => lang('City')),
        'district' => array('group' => 'buyer', 'label' => lang('District')),
        'carrier_title' => array('group' => 'carrier', 'label' => lang('Carrier')),
        'carrier_vkn' => array('group' => 'carrier', 'label' => lang('Carrier VKN / TCKN')),
    );
}

/**
 * The short names of a list of missing fields, for a one-line summary.
 *
 * @param array $fields  field => reason, as the *_missing() functions return,
 *                       or a list of field names
 * @return string
 */
function erp_edoc_fix_summary($fields)
{
    $names = erp_edoc_fix_fields();
    $out = array();

    foreach ((array) $fields as $field => $reason) {
        $field = is_int($field) ? (string) $reason : $field;
        $out[] = isset($names[$field]) ? $names[$field]['label'] : (string) $reason;
    }

    return implode(', ', array_unique($out));
}

/**
 * What the bell says of invoice e-mails that did not leave, in the reader's
 * language: the customer and the invoice when it is one, else how many.
 *
 * @param array      $notification  title, form_id
 * @param array|null $invoice       full_number and customer, null when it is
 *                                  gone or there are several
 * @return array  title, description (HTML), url
 */
function erp_notice_invoice_mail_words($notification, $invoice)
{
    $invoice_id = (int) ($notification['form_id'] ?? 0);

    if ($invoice_id > 0) {
        return array(
            'title' => lang('An invoice e-mail could not be sent'),
            'description' => is_array($invoice)
                ? lang(array('string' => '{var:1}: invoice {var:2} did not reach the customer.', 'vars' => array(h((string) $invoice['customer']), h((string) $invoice['full_number']))))
                : '',
            'url' => 'edit_erp_invoice.php?id=' . $invoice_id,
        );
    }

    return array(
        'title' => lang('Invoice e-mails could not be sent'),
        'description' => lang(array('string' => '{var:1} invoices did not reach their customers. Each one is sent again from its own page.', 'vars' => array((int) ($notification['title'] ?? 0)))),
        'url' => 'erp_invoices.php',
    );
}

/**
 * The bell's words of a mail_failed row written for invoices.
 *
 * @param array $notification
 * @return array  as erp_notice_invoice_mail_words()
 */
function erp_notice_invoice_mail($notification)
{
    $invoice_id = (int) ($notification['form_id'] ?? 0);
    $invoice = ($invoice_id > 0)
        ? db_item("SELECT i.full_number, COALESCE(NULLIF(a.title, ''), i.account_title) AS customer
            FROM erp_invoices i
            LEFT JOIN erp_accounts a ON a.id = i.account_id
            WHERE i.id = '" . $invoice_id . "' LIMIT 1")
        : null;

    return erp_notice_invoice_mail_words($notification, (is_array($invoice) && !empty($invoice)) ? $invoice : null);
}
