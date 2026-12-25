<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Canada: the Canadian dollar, Toronto time, the
 * ten provinces and three territories, and a tax zone for each of them with
 * its taxes by name. There is no shipping zone or method, as in a country
 * without a file: the shop sets them up.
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

// The taxes of each, in the order they print. A province with the HST has no
// tax beside it.
$taxes = array(
    'AB' => array('GST' => '5.000'),
    'BC' => array('GST' => '5.000', 'PST' => '7.000'),
    'MB' => array('GST' => '5.000', 'RST' => '7.000'),
    'NB' => array('HST' => '15.000'),
    'NL' => array('HST' => '15.000'),
    'NS' => array('HST' => '14.000'),
    'NT' => array('GST' => '5.000'),
    'NU' => array('GST' => '5.000'),
    'ON' => array('HST' => '13.000'),
    'PE' => array('HST' => '15.000'),
    'QC' => array('GST' => '5.000', 'QST' => '9.975'),
    'SK' => array('GST' => '5.000', 'PST' => '6.000'),
    'YT' => array('GST' => '5.000'),
);

$tax_zones = array();

foreach ($taxes as $code => $rates) {
    $named = array();

    foreach ($rates as $name => $rate) {
        $named[] = array('name' => array('string' => $name), 'rate' => $rate);
    }

    $tax_zones[] = array(
        'name' => array('string' => $names[$code]),
        'tax_rate' => number_format(array_sum($rates), 3, '.', ''),
        'taxes' => $named,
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
