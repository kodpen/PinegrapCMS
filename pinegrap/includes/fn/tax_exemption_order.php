<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "No certificate on file": an order sold without tax by the tax-exempt box
 * with no certificate of its contact behind it. The order keeps no
 * certificate; the contact's rows answer for the order's own day and the
 * places its lines are taxed in, so a certificate that arrives after the
 * order clears the mark.
 *
 * pg_order_certificate_covers_sql() is pg_tax_exemption_holds() as SQL. The
 * list, its filter and count, the export, the API and View Order all read it,
 * so none of them asks a query for each order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption.php');

/**
 * The condition that an order was sold without tax by the box: not a cart,
 * and not the reverse charge on a VAT id. For a query that reads orders.
 *
 * @return string
 */
function pg_order_exempt_by_box_sql()
{
    return "(orders.tax_exempt = '1') AND (orders.status <> 'incomplete')" . (pg_schema_has('orders', 'vat_id') ? " AND (TRIM(orders.vat_id) = '')" : '');
}

/**
 * The condition that a row of contact_tax_exemptions, named certificate in
 * the query, stands behind the order: its contact's, not over on the order's
 * day, and holding where one of its lines is taxed (pg_checkout_tax_places()):
 * the recipient's address, the billing address for a line without one, the
 * shop's own place for a counter sale (pg_local_order_tax_exempt()).
 *
 * @return string
 */
function pg_order_certificate_covers_sql()
{
    $country = 'orders.billing_country';
    $state = 'orders.billing_state';

    if (pg_schema_has('orders', 'type')) {
        $shop_state = '';

        if (defined('ERP_ENABLED') && ERP_ENABLED) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            $shop_state = function_exists('erp_store_tax_state') ? (string) erp_store_tax_state() : '';
        }

        $country = "CASE WHEN orders.type = 'local' THEN '" . e((string) pg_erp_store_country()) . "' ELSE " . $country . ' END';
        $state = "CASE WHEN orders.type = 'local' THEN '" . e($shop_state) . "' ELSE " . $state . ' END';
    }

    $place = function ($name, $without) {
        return 'CASE WHEN certificate_lines.ship_to_id > 0 THEN certificate_address.' . $name . ' ELSE ' . $without . ' END';
    };

    // The order and the certificate are one person's: both of the contact's
    // holder, or both from before.
    $order_since = pg_contact_since_sql('orders', null);
    $holder = ($order_since === '') ? '' : ' AND ((1 = 1' . $order_since . ') = (1 = 1' . pg_contact_since_sql('contact_tax_exemptions', null, 'certificate') . '))';

    return "(certificate.contact_id = orders.contact_id) AND (certificate.contact_id > 0)" . $holder . "
        AND ((certificate.valid_until IS NULL) OR (certificate.valid_until >= DATE(" . pg_site_datetime_sql('orders.order_date') . ")))
        AND ((certificate.country = '') OR EXISTS (SELECT 1 FROM order_items AS certificate_lines
            LEFT JOIN ship_tos AS certificate_address ON certificate_address.id = certificate_lines.ship_to_id
            WHERE (certificate_lines.order_id = orders.id)" . pg_order_item_active_sql('certificate_lines') . "
                AND (certificate.country = " . $place('country', $country) . ")
                AND ((certificate.state = '') OR (certificate.state = " . $place('state', $state) . "))))";
}

/**
 * The condition that an order reads "No certificate on file", for a query
 * that reads orders. '(1 = 0)' before the upgrade.
 *
 * @return string
 */
function pg_order_no_certificate_sql()
{
    if (!pg_tax_exemptions_ready()) {
        return '(1 = 0)';
    }

    return '(' . pg_order_exempt_by_box_sql() . ' AND NOT EXISTS (SELECT 1 FROM contact_tax_exemptions AS certificate WHERE ' . pg_order_certificate_covers_sql() . '))';
}

/**
 * The same as a column of a query, no_certificate: 1 without a certificate, 0
 * with one, NULL for an order not sold exempt by the box; no column before
 * the upgrade.
 *
 * @return string with its comma in front
 */
function pg_order_no_certificate_column()
{
    return pg_tax_exemptions_ready()
        ? ', CASE WHEN ' . pg_order_exempt_by_box_sql() . ' THEN (CASE WHEN ' . pg_order_no_certificate_sql() . ' THEN 1 ELSE 0 END) END AS no_certificate'
        : '';
}

/**
 * Whether a certificate stands behind an order. Pure.
 *
 * @param array $order no_certificate (pg_order_no_certificate_column())
 * @return bool|null null where the question does not arise: not exempt, a
 *                   reverse charge, a cart, or nobody asked
 */
function pg_order_certificate_on_file(array $order)
{
    return isset($order['no_certificate']) ? empty($order['no_certificate']) : null;
}

/**
 * The export's cell of it: yes, no or empty. Pure.
 *
 * @param array $order as for pg_order_certificate_on_file()
 * @return string
 */
function pg_order_certificate_word(array $order)
{
    $on_file = pg_order_certificate_on_file($order);

    return ($on_file === null) ? '' : ($on_file ? 'yes' : 'no');
}

/**
 * The contact's certificates that stand behind one order.
 *
 * @param int $order_id
 * @return array|null rows: country, state, certificate_number, valid_until;
 *                    empty for "No certificate on file"; null for an order
 *                    not sold exempt by the box, and before the upgrade
 */
function pg_order_certificates($order_id)
{
    if (!pg_tax_exemptions_ready()) {
        return null;
    }

    $rows = db_items("SELECT certificate.id, certificate.country, certificate.state, certificate.certificate_number, certificate.valid_until
        FROM orders
        LEFT JOIN contact_tax_exemptions AS certificate ON " . pg_order_certificate_covers_sql() . "
        WHERE (orders.id = '" . (int) $order_id . "') AND " . pg_order_exempt_by_box_sql() . "
        ORDER BY certificate.id");

    if (!is_array($rows) || !$rows) {
        return null;
    }

    return array_values(array_filter($rows, function ($row) {
        return $row['id'] !== null;
    }));
}

/**
 * What View Order says under "Tax-Exempt": the contact's certificates, or
 * that there is none.
 *
 * @param array|null $certificates pg_order_certificates()
 * @return string HTML, '' for null
 */
function pg_order_certificates_html($certificates)
{
    if ($certificates === null) {
        return '';
    }

    if (!$certificates) {
        return '<span class="pg-kv-note">' . h(lang('No certificate on file')) . '</span>';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_card.php');
    $places = pg_tax_exemption_places(array_filter(array_unique(array_column($certificates, 'country')), 'strlen'));
    $html = '<span class="pg-kv-note">' . h(lang('Certificate on file with the contact')) . '</span>';

    foreach ($certificates as $row) {
        $until = ($row['valid_until'] === null)
            ? lang('No end')
            : lang(array('string' => 'Valid until {var:1}', 'vars' => array(prepare_form_data_for_output($row['valid_until'], 'date', false))));
        $html .= '<span class="pg-kv-note text-break">' . h(implode(' · ', array($row['certificate_number'], pg_tax_exemption_place_text($row, $places), $until))) . '</span>';
    }

    return $html;
}
