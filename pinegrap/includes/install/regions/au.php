<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Australia: the Australian dollar, Sydney time,
 * the six states and two mainland territories, the GST rate of 10 % and one
 * shipping zone with one sample method. Norfolk, Christmas, Cocos and Heard
 * Islands, where GST is not charged, are countries of their own in the
 * countries table and in neither zone.
 *
 * The rate: Australian Taxation Office, ato.gov.au, page "How Australian GST
 * works" ("The Australian GST rate is 10%"), read on 2026-12-24. The page
 * refuses automated readers (403); a search engine's extract of it, seen the
 * same day, gives the same rate.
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

// The abbreviations Australia Post asks for in an address's last line
// ("BUNBURY WA 6230").
$names = array(
    'ACT' => 'Australian Capital Territory',
    'NSW' => 'New South Wales',
    'NT' => 'Northern Territory',
    'QLD' => 'Queensland',
    'SA' => 'South Australia',
    'TAS' => 'Tasmania',
    'VIC' => 'Victoria',
    'WA' => 'Western Australia',
);

$states = array();

foreach ($names as $code => $name) {
    $states[] = array('country' => 'AU', 'code' => $code, 'name' => $name);
}

return array(
    'country' => 'AU',
    'states' => array_merge(pg_install_region_data('default')['states'], $states),
    'currencies' => array(
        array('code' => 'AUD', 'name' => array('string' => 'Australian dollar'), 'symbol' => '$', 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(
        array(
            'name' => array('string' => 'Australia GST'),
            'tax_rate' => '10.000',
            'countries' => array('AU'),
            'states' => array(),
        ),
    ),
    // A country without a state named is covered whole.
    'zones' => array(
        'australia' => array(
            'name' => array('string' => 'Australia'),
            'countries' => array('AU'),
            'states' => array(),
        ),
    ),
    'shipping_methods' => array(
        array(
            'name' => array('string' => 'Standard Shipping'),
            'description' => array('string' => 'Delivery to your address.'),
            'code' => 'AU-STANDARD',
            'columns' => array(
                // A sample price, in cents.
                'base_rate' => 1000,
                'base_transit_days' => 3,
                'street_address' => 1,
                'po_box' => 1,
                'start_time' => '2017-01-01 00:00:00',
                'end_time' => '2099-12-31 23:59:00',
                'transit_on_saturday' => 1,
                'available_on_sunday' => 1,
                'available_on_monday' => 1,
                'available_on_tuesday' => 1,
                'available_on_wednesday' => 1,
                'available_on_thursday' => 1,
                'available_on_friday' => 1,
                'available_on_saturday' => 1,
                'handle_mon' => 1,
                'handle_tue' => 1,
                'handle_wed' => 1,
                'handle_thu' => 1,
                'handle_fri' => 1,
                'ship_mon' => 1,
                'ship_tue' => 1,
                'ship_wed' => 1,
                'ship_thu' => 1,
                'ship_fri' => 1,
            ),
            'zones' => array('australia'),
            'excluded_transit_dates' => array(),
        ),
    ),
    'config' => array(
        'timezone' => 'Australia/Sydney',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'Australia'),
        'ecommerce_tax_exempt' => 0,
    ),
);
