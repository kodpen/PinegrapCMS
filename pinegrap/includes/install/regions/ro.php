<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Romania: the leu, Bucharest time, the standard
 * VAT rate of 21 % and one shipping zone with one sample method. No state is
 * listed.
 *
 * The rate: tax office ANAF, static.anaf.ro, "Principalele modificări ale
 * cotelor de TVA" (Law 141/2025: the standard rate is 21 % from 2025-08-01),
 * read on 2026-12-24. The EU's table, europa.eu/youreurope, "VAT rules and
 * rates" (last checked by it on 13/07/2026), read the same day, says 21 % too.
 * The reduced rate, 11 %, is left to the shop.
 *
 * Read by pg_install_region_data() (includes/fn/install_region.php); what its
 * parts mean is said in regions/tr.php. The United States' states are those of
 * regions/default.php, as on every site.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

return array(
    'country' => 'RO',
    'states' => pg_install_region_data('default')['states'],
    'currencies' => array(
        array('code' => 'RON', 'name' => array('string' => 'Romanian Leu'), 'symbol' => "lei\u{00A0}", 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(
        array('name' => array('string' => 'Romania VAT'), 'tax_rate' => '21.000', 'countries' => array('RO'), 'states' => array()),
    ),
    'zones' => array(
        'romania' => array('name' => array('string' => 'Romania'), 'countries' => array('RO'), 'states' => array()),
    ),
    'shipping_methods' => array(
        array(
            'name' => array('string' => 'Standard Shipping'),
            'description' => array('string' => 'Delivery to your address.'),
            'code' => 'RO-STANDARD',
            // A sample price, in bani: FAN Courier's Standard tariff asks
            // 29.65 for a parcel of a kilogram, tax included (read
            // 2026-12-24). It ships on the days of the German sample.
            'columns' => array('base_rate' => 3000) + pg_install_region_data('de')['shipping_methods'][0]['columns'],
            'zones' => array('romania'),
            'excluded_transit_dates' => array(),
        ),
    ),
    'config' => array(
        'timezone' => 'Europe/Bucharest',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'Romania'),
        'ecommerce_tax_exempt' => 0,
        // The word the country's own invoices name the tax by.
        'erp_tax_name' => 'TVA',
    ),
);
