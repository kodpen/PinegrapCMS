<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in France: the euro, Paris time, the standard VAT
 * rate of 20 % of mainland France and Corsica, and one shipping zone with one
 * sample method. A French address names no state, so none is listed. The
 * overseas departments (GP, MQ, RE, GF, YT) are countries of their own in the
 * countries table, with VAT rules of their own: they are in neither zone.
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

return array(
    'country' => 'FR',
    'states' => pg_install_region_data('default')['states'],
    'currencies' => array(
        array('code' => 'EUR', 'name' => array('string' => 'Euro'), 'symbol' => '&euro;', 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(
        array(
            'name' => array('string' => 'France VAT'),
            'tax_rate' => '20.000',
            'countries' => array('FR'),
            'states' => array(),
        ),
    ),
    // A country without a state named is covered whole.
    'zones' => array(
        'france' => array(
            'name' => array('string' => 'France'),
            'countries' => array('FR'),
            'states' => array(),
        ),
    ),
    'shipping_methods' => array(
        array(
            'name' => array('string' => 'Standard Shipping'),
            'description' => array('string' => 'Delivery to your address.'),
            'code' => 'FR-STANDARD',
            'columns' => array(
                // A sample price, in cents.
                'base_rate' => 500,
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
            'zones' => array('france'),
            'excluded_transit_dates' => array(),
        ),
    ),
    'config' => array(
        'timezone' => 'Europe/Paris',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'France'),
        'ecommerce_tax_exempt' => 0,
    ),
);
