<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Canada: the Canadian dollar, Toronto time, the
 * ten provinces and three territories, and a tax zone for each of them with
 * its GST or HST. The tax of a province's own is charged only by a shop that
 * is registered there, so it stands in 'provincial_taxes' and in no zone: All
 * Tax Zones tells the shop what to add (pg_tax_zone_provincial_text()). There
 * is no shipping zone or method, as in a country without a file: the shop
 * sets them up.
 *
 * The rates are those of the Canada Revenue Agency's table "GST/HST and PST
 * rates" (page modified 2025-04-01), read on 2026-12-25:
 * https://www.canada.ca/en/revenue-agency/services/tax/businesses/topics/gst-hst-businesses/charge-collect-which-rate/calculator.html
 * The table calls every provincial tax PST; Quebec's own name for it is QST
 * and Manitoba's RST. Each counts on the price alone, never on the GST.
 *
 * Read by pg_install_region_data() (includes/fn/install_region.php), which
 * writes it into a database loaded from includes/install/baseline.sql; what
 * its parts mean is said in regions/tr.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The names and symbols of Canada Post's addressing guidelines.
$names = array(
    'AB' => 'Alberta',
    'BC' => 'British Columbia',
    'MB' => 'Manitoba',
    'NB' => 'New Brunswick',
    'NL' => 'Newfoundland and Labrador',
    'NS' => 'Nova Scotia',
    'NT' => 'Northwest Territories',
    'NU' => 'Nunavut',
    'ON' => 'Ontario',
    'PE' => 'Prince Edward Island',
    'QC' => 'Quebec',
    'SK' => 'Saskatchewan',
    'YT' => 'Yukon',
);

$states = array();

foreach ($names as $code => $name) {
    $states[] = array('country' => 'CA', 'code' => $code, 'name' => $name);
}

// What every seller registered for the GST charges there: the GST, or the HST
// where the province has joined its own tax to it.
$federal = array(
    'AB' => array('GST', '5.000'),
    'BC' => array('GST', '5.000'),
    'MB' => array('GST', '5.000'),
    'NB' => array('HST', '15.000'),
    'NL' => array('HST', '15.000'),
    'NS' => array('HST', '14.000'),
    'NT' => array('GST', '5.000'),
    'NU' => array('GST', '5.000'),
    'ON' => array('HST', '13.000'),
    'PE' => array('HST', '15.000'),
    'QC' => array('GST', '5.000'),
    'SK' => array('GST', '5.000'),
    'YT' => array('GST', '5.000'),
);

$tax_zones = array();

foreach ($federal as $code => $tax) {
    $tax_zones[] = array(
        'name' => array('string' => $names[$code]),
        'tax_rate' => $tax[1],
        'taxes' => array(array('name' => array('string' => $tax[0]), 'rate' => $tax[1])),
        'countries' => array('CA'),
        'states' => array('CA' => array($code)),
    );
}

return array(
    'country' => 'CA',
    'states' => $states,
    'currencies' => array(
        array('code' => 'CAD', 'name' => array('string' => 'Canadian dollar'), 'symbol' => '$', 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => $tax_zones,
    // Beside the GST, each on the price alone; written into no zone.
    'provincial_taxes' => array(
        'page' => 'https://www.canada.ca/en/revenue-agency/services/tax/businesses/topics/gst-hst-businesses/charge-collect-which-rate/calculator.html',
        'read' => '2026-12-25',
        'taxes' => array(
            array('state' => 'BC', 'name' => 'PST', 'rate' => '7.000'),
            array('state' => 'MB', 'name' => 'RST', 'rate' => '7.000'),
            array('state' => 'QC', 'name' => 'QST', 'rate' => '9.975'),
            array('state' => 'SK', 'name' => 'PST', 'rate' => '6.000'),
        ),
    ),
    'zones' => array(),
    'shipping_methods' => array(),
    'config' => array(
        'timezone' => 'America/Toronto',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'Canada'),
        'ecommerce_tax_exempt' => 0,
    ),
);
