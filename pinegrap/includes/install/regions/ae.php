<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in the United Arab Emirates: the dirham, Dubai
 * time, the standard VAT rate of 5 % and one shipping zone with one sample
 * method. No state is listed.
 *
 * The rate: Ministry of Finance, mof.gov.ae, page "Value Added Tax (VAT)"
 * ("introduced across the UAE on 1st January 2018 at a standard rate of 5%"),
 * read on 2026-12-24.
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
    'country' => 'AE',
    'states' => pg_install_region_data('default')['states'],
    'currencies' => array(
        array('code' => 'AED', 'name' => array('string' => 'United Arab Emirates Dirham'), 'symbol' => "AED\u{00A0}", 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(
        array('name' => array('string' => 'United Arab Emirates VAT'), 'tax_rate' => '5.000', 'countries' => array('AE'), 'states' => array()),
    ),
    'zones' => array(
        'united_arab_emirates' => array('name' => array('string' => 'United Arab Emirates'), 'countries' => array('AE'), 'states' => array()),
    ),
    'shipping_methods' => array(
        array(
            'name' => array('string' => 'Standard Shipping'),
            'description' => array('string' => 'Delivery to your address.'),
            'code' => 'AE-STANDARD',
            // A sample price, in fils: at the upper end of the 10 to 15
            // dirhams that a parcel of a kilogram costs there (2026). It ships
            // on the days of the German sample.
            'columns' => array('base_rate' => 1500) + pg_install_region_data('de')['shipping_methods'][0]['columns'],
            'zones' => array('united_arab_emirates'),
            'excluded_transit_dates' => array(),
        ),
    ),
    'config' => array(
        'timezone' => 'Asia/Dubai',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'United Arab Emirates'),
        'ecommerce_tax_exempt' => 0,
    ),
);
