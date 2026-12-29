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
 *                           tax_exempt, po_number, referral_source_code, offline_payment_allowed
 * @return void
 */
function pg_order_billing_write($order_id, array $values)
{
    $allowed = array_merge(pg_order_billing_columns(), array('custom_field_1', 'custom_field_2', 'opt_in', 'tax_exempt', 'po_number', 'referral_source_code', 'offline_payment_allowed'));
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
