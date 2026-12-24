<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Switzerland: the Swiss franc, Zurich time, the
 * 26 cantons, the standard VAT rate of 8.1 % and one shipping zone with one
 * sample method. Samnaun is outside the Swiss VAT area but has no code of its
 * own: it pays the Swiss rate until the shop decides otherwise. Liechtenstein,
 * which charges Swiss VAT, is a country of its own and in neither zone.
 *
 * The rate: Federal Tax Administration, estv.admin.ch, page "VAT rates
 * Switzerland" ("The normal rate is 8,1 %", updated 2026-11-27), read on
 * 2026-12-24.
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

// The cantons by their official abbreviation, each in its own languages. An
// address prints the abbreviation, as Swiss addresses do where two towns share
// a name ("1556 Cerniaz VD").
$names = array(
    'AG' => 'Aargau',
    'AI' => 'Appenzell Innerrhoden',
    'AR' => 'Appenzell Ausserrhoden',
    'BE' => 'Bern/Berne',
    'BL' => 'Basel-Landschaft',
    'BS' => 'Basel-Stadt',
    'FR' => 'Fribourg/Freiburg',
    'GE' => 'Genève',
    'GL' => 'Glarus',
    'GR' => 'Graubünden/Grigioni/Grischun',
    'JU' => 'Jura',
    'LU' => 'Luzern',
    'NE' => 'Neuchâtel',
    'NW' => 'Nidwalden',
    'OW' => 'Obwalden',
    'SG' => 'St. Gallen',
    'SH' => 'Schaffhausen',
    'SO' => 'Solothurn',
    'SZ' => 'Schwyz',
    'TG' => 'Thurgau',
    'TI' => 'Ticino',
    'UR' => 'Uri',
    'VD' => 'Vaud',
    'VS' => 'Valais/Wallis',
    'ZG' => 'Zug',
    'ZH' => 'Zürich',
);

$states = array();

foreach ($names as $code => $name) {
    $states[] = array('country' => 'CH', 'code' => $code, 'name' => $name);
}

return array(
    'country' => 'CH',
    'states' => array_merge(pg_install_region_data('default')['states'], $states),
    'currencies' => array(
        array('code' => 'CHF', 'name' => array('string' => 'Swiss Franc'), 'symbol' => "CHF\u{00A0}", 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(
        array(
            'name' => array('string' => 'Switzerland VAT'),
            'tax_rate' => '8.100',
            'countries' => array('CH'),
            'states' => array(),
        ),
    ),
    // A country without a state named is covered whole.
    'zones' => array(
        'switzerland' => array(
            'name' => array('string' => 'Switzerland'),
            'countries' => array('CH'),
            'states' => array(),
        ),
    ),
    'shipping_methods' => array(
        array(
            'name' => array('string' => 'Standard Shipping'),
            'description' => array('string' => 'Delivery to your address.'),
            'code' => 'CH-STANDARD',
            'columns' => array(
                // A sample price, in cents.
                'base_rate' => 700,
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
            'zones' => array('switzerland'),
            'excluded_transit_dates' => array(),
        ),
    ),
    'config' => array(
        'timezone' => 'Europe/Zurich',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'Switzerland'),
        'ecommerce_tax_exempt' => 0,
    ),
);
