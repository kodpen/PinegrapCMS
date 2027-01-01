<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who a cart is billed to, as the express order page and the storefront API
 * write it on the order, and what the order needs before it can be placed.
 * Loaded by its callers.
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
 * The billing columns of orders a buyer fills in. Pure.
 *
 * @return string[]
 */
function pg_order_billing_columns()
{
    return array('billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company', 'billing_address_1', 'billing_address_2',
        'billing_city', 'billing_state', 'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number', 'billing_email_address');
}

/**
 * Writes the given billing columns of a cart; the others stay. The billing
 * step counts as open until the checkout has checked the whole of it.
 *
 * The caller has asked that the order is not being paid for.
 *
 * @param int|string $order_id
 * @param array      $values column => value: pg_order_billing_columns(), custom_field_1, custom_field_2, opt_in,
 *                           billing_address_verified, tax_exempt, po_number, referral_source_code, offline_payment_allowed
 * @return void
 */
function pg_order_billing_write($order_id, array $values)
{
    $allowed = array_merge(pg_order_billing_columns(), array('billing_address_verified', 'custom_field_1', 'custom_field_2', 'opt_in', 'tax_exempt', 'po_number', 'referral_source_code', 'offline_payment_allowed'));
    $set = array();
    $params = array();

    foreach (array_intersect($allowed, array_keys($values)) as $column) {
        $set[] = $column . ' = ?';
        $params[] = (string) $values[$column];
    }

    $set[] = "billing_complete = '0'";
    $params[] = (string) (int) $order_id;

    db_q('UPDATE orders SET ' . implode(', ', $set) . ' WHERE id = ?', $params) or output_error('Query failed.');
}

/**
 * A person's name as two names are compared: without letter case and spare
 * spaces. Pure.
 *
 * @param mixed $first
 * @param mixed $last
 * @return string '' for nobody
 */
function pg_order_billing_name_key($first, $last)
{
    return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $first . ' ' . $last)), 'UTF-8');
}

/**
 * Who a signed-in buyer's order is billed to where the site has no page that
 * asks: the name, the company, the phone and the e-mail address of the
 * buyer's own contact, with which the billing page starts its form. What the
 * order holds already stays. The address is left out: it decides the tax, and
 * the buyer has seen the total without it. An order for another person than
 * the contact names takes no salutation and no company, and gives back those
 * an earlier call took. Pure.
 *
 * @param array $order   the columns below, of the order
 * @param array $contact salutation, first_name, last_name, company, business_phone, email_address
 * @param array $taken   column => value an earlier call took for this order
 * @return array column => value, only what the order takes
 */
function pg_order_billing_from_contact(array $order, array $contact, array $taken = array())
{
    $buyer = pg_order_billing_name_key($order['billing_first_name'] ?? '', $order['billing_last_name'] ?? '');
    $own = pg_order_billing_name_key($contact['first_name'] ?? '', $contact['last_name'] ?? '');
    $other = ($buyer !== '') && ($own !== '') && ($buyer !== $own);
    $from = array(
        'billing_salutation'    => 'salutation',
        'billing_first_name'    => 'first_name',
        'billing_last_name'     => 'last_name',
        'billing_company'       => 'company',
        'billing_phone_number'  => 'business_phone',
        'billing_email_address' => 'email_address',
    );
    $takes = array();

    foreach ($from as $column => $contact_column) {
        $value = trim((string) ($contact[$contact_column] ?? ''));

        if ($other && in_array($column, array('billing_salutation', 'billing_company'), true)) {
            if (isset($taken[$column]) && ($taken[$column] !== '') && ($taken[$column] === (string) ($order[$column] ?? ''))) {
                $takes[$column] = '';
            }

            continue;
        }

        if (($value === '') || (trim((string) ($order[$column] ?? '')) !== '')) {
            continue;
        }

        if (($column === 'billing_email_address') && !validate_email_address($value)) {
            continue;
        }

        $takes[$column] = $value;
    }

    return $takes;
}

/**
 * pg_order_billing_from_contact() written on the order.
 *
 * @param int $order_id
 * @param int $contact_id the signed-in buyer's own contact, 0 for a guest
 * @return void
 */
function pg_order_billing_unasked_write($order_id, $contact_id)
{
    $contact = ((int) $contact_id > 0)
        ? db_item("SELECT salutation, first_name, last_name, company, business_phone, email_address FROM contacts WHERE id = '" . (int) $contact_id . "'")
        : null;
    $order = $contact ? db_item("SELECT " . implode(', ', pg_order_billing_columns()) . " FROM orders WHERE id = '" . (int) $order_id . "'") : null;
    $kept = $_SESSION['ecommerce']['billing_from_contact'] ?? null;
    $taken = (is_array($kept) && ($kept['order_id'] === (int) $order_id)) ? $kept['values'] : array();
    $takes = $order ? pg_order_billing_from_contact($order, $contact, $taken) : array();

    if ($takes) {
        $_SESSION['ecommerce']['billing_from_contact'] = array('order_id' => (int) $order_id, 'values' => $takes + $taken);
        db_q('UPDATE orders SET ' . implode(' = ?, ', array_keys($takes)) . ' = ? WHERE id = ?', array_merge(array_values($takes), array((string) (int) $order_id)));
    }
}

/**
 * Whether an order's page has anything to say under Billing Information: an
 * order sent without a billing page may have no name, address or number. Pure.
 *
 * @param string $billing the block's lines, HTML or plain text
 * @return bool
 */
function pg_order_billing_shown($billing)
{
    return trim(str_replace(array('&nbsp;', "\xc2\xa0"), ' ', strip_tags((string) $billing))) !== '';
}

/**
 * What the checkout still asks of a cart's billing data. Pure.
 *
 * @param array $order the billing columns of the order
 * @param array $needs state, zip_code: pg_ship_to_address_needs() of the billing country
 * @return array column => sentence, in the order of the form
 */
function pg_order_billing_missing(array $order, array $needs)
{
    $country = (string) ($order['billing_country'] ?? '');
    $asked = array(
        'billing_email_address' => lang('Email is required.'),
        'billing_first_name'    => lang('First Name is required.'),
        'billing_last_name'     => lang('Last Name is required.'),
        'billing_address_1'     => lang('Address 1 is required.'),
        'billing_city'          => pg_address_required_error('city', $country),
        'billing_country'       => lang('Country is required.'),
        'billing_state'         => empty($needs['state']) ? '' : pg_address_required_error('state', $country),
        'billing_zip_code'      => empty($needs['zip_code']) ? '' : pg_address_required_error('zip', $country),
        'billing_phone_number'  => lang('Phone is required.'),
    );

    foreach ($asked as $column => $sentence) {
        if (($sentence === '') || (trim((string) ($order[$column] ?? '')) !== '')) {
            unset($asked[$column]);
        }
    }

    return $asked;
}
