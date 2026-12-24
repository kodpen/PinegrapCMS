<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Canada: the Canadian dollar, Toronto time and
 * the ten provinces and three territories. There is no tax zone, as the rate
 * hangs on the buyer's province, and no shipping zone or method, as in a
 * country without a file: the shop sets them up.
 *
 * Read by pg_install_region_data() (includes/fn/install_region.php), which
 * writes it into a database loaded from includes/install/baseline.sql; what
 * its parts mean is said in regions/tr.php. The United States' states are
 * those of regions/default.php, as on every site.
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

return array(
    'country' => 'CA',
    'states' => array_merge(pg_install_region_data('default')['states'], $states),
    'currencies' => array(
        array('code' => 'CAD', 'name' => array('string' => 'Canadian dollar'), 'symbol' => '$', 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(),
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
