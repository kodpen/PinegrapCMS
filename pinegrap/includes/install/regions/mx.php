<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Mexico: the peso, Mexico City time, the standard
 * VAT rate of 16 % and one shipping zone with one sample method. Its states
 * are the shipped ones (includes/geo/country_states.php).
 *
 * The rate: tax office SAT, sat.gob.mx, "Anexo 3 de la Resolución Miscelánea
 * Fiscal para 2026" (published 2026-01-09: "la tasa del 16%"), and article 1
 * of the VAT act, diputados.gob.mx, "LIVA.pdf", both read on 2026-12-24. The
 * lower rate of the border regions is not written: it hangs on the seller, not
 * on the address.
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
    'country' => 'MX',
    'states' => pg_install_region_data('default')['states'],
    'currencies' => array(
        array('code' => 'MXN', 'name' => array('string' => 'Mexican Peso'), 'symbol' => '$', 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(
        array('name' => array('string' => 'Mexico VAT'), 'tax_rate' => '16.000', 'countries' => array('MX'), 'states' => array()),
    ),
    'zones' => array(
        'mexico' => array('name' => array('string' => 'Mexico'), 'countries' => array('MX'), 'states' => array()),
    ),
    'shipping_methods' => array(
        array(
            'name' => array('string' => 'Standard Shipping'),
            'description' => array('string' => 'Delivery to your address.'),
            'code' => 'MX-STANDARD',
            // A sample price, in centavos: a parcel of a kilogram costs some
            // 96 to 161 pesos there (2026). It ships on the days of the German
            // sample.
            'columns' => array('base_rate' => 10000) + pg_install_region_data('de')['shipping_methods'][0]['columns'],
            'zones' => array('mexico'),
            'excluded_transit_dates' => array(),
        ),
    ),
    'config' => array(
        'timezone' => 'America/Mexico_City',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'Mexico'),
        'ecommerce_tax_exempt' => 0,
        // The word the country's own invoices name the tax by.
        'erp_tax_name' => 'IVA',
    ),
);
