<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Poland: the zloty, Warsaw time, the standard VAT
 * rate of 23 % and one shipping zone with one sample method. No state is
 * listed.
 *
 * The rate: Ministry of Finance, podatki.gov.pl, page "General VAT rules and
 * rates" ("The standard VAT rate is 23%", updated 2026-07-04), read on
 * 2026-12-24. The EU's table, europa.eu/youreurope, "VAT rules and rates"
 * (last checked by it on 13/07/2026), read the same day, says 23 % too. The
 * reduced rates, 8 and 5 %, are left to the shop.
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
    'country' => 'PL',
    'states' => pg_install_region_data('default')['states'],
    'currencies' => array(
        array('code' => 'PLN', 'name' => array('string' => 'Polish Zloty'), 'symbol' => "zł\u{00A0}", 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(
        array('name' => array('string' => 'Poland VAT'), 'tax_rate' => '23.000', 'countries' => array('PL'), 'states' => array()),
    ),
    'zones' => array(
        'poland' => array('name' => array('string' => 'Poland'), 'countries' => array('PL'), 'states' => array()),
    ),
    'shipping_methods' => array(
        array(
            'name' => array('string' => 'Standard Shipping'),
            'description' => array('string' => 'Delivery to your address.'),
            'code' => 'PL-STANDARD',
            // A sample price, in groszy: InPost's courier price list of
            // 2026-03-01 asks 19.49 for a small parcel, tax included. It ships
            // on the days of the German sample.
            'columns' => array('base_rate' => 2000) + pg_install_region_data('de')['shipping_methods'][0]['columns'],
            'zones' => array('poland'),
            'excluded_transit_dates' => array(),
        ),
    ),
    'config' => array(
        'timezone' => 'Europe/Warsaw',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'Poland'),
        'ecommerce_tax_exempt' => 0,
    ),
);
