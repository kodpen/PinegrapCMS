<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in India: the rupee, Indian time, the 28 states
 * and 8 union territories. There is no tax zone, as the tax hangs on the
 * seller's and the buyer's state, and no shipping zone or method, as in a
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

// The states and union territories of ISO 3166-2, without its accents. An
// Indian address writes the state's name in full and an address prints a
// state's code, so the code written is the name.
$names = array(
    'Andaman and Nicobar Islands',
    'Andhra Pradesh',
    'Arunachal Pradesh',
    'Assam',
    'Bihar',
    'Chandigarh',
    'Chhattisgarh',
    'Dadra and Nagar Haveli and Daman and Diu',
    'Delhi',
    'Goa',
    'Gujarat',
    'Haryana',
    'Himachal Pradesh',
    'Jammu and Kashmir',
    'Jharkhand',
    'Karnataka',
    'Kerala',
    'Ladakh',
    'Lakshadweep',
    'Madhya Pradesh',
    'Maharashtra',
    'Manipur',
    'Meghalaya',
    'Mizoram',
    'Nagaland',
    'Odisha',
    'Puducherry',
    'Punjab',
    'Rajasthan',
    'Sikkim',
    'Tamil Nadu',
    'Telangana',
    'Tripura',
    'Uttar Pradesh',
    'Uttarakhand',
    'West Bengal',
);

$states = array();

foreach ($names as $name) {
    $states[] = array('country' => 'IN', 'code' => $name, 'name' => $name);
}

return array(
    'country' => 'IN',
    'states' => array_merge(pg_install_region_data('default')['states'], $states),
    'currencies' => array(
        array('code' => 'INR', 'name' => array('string' => 'Indian Rupee'), 'symbol' => '&#8377;', 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(),
    'zones' => array(),
    'shipping_methods' => array(),
    'config' => array(
        'timezone' => 'Asia/Kolkata',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'India'),
        'ecommerce_tax_exempt' => 0,
    ),
);
