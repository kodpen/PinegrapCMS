<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Saudi Arabia: the riyal, Riyadh time, the
 * standard VAT rate of 15 % and one shipping zone with one sample method. No
 * state is listed. The weekend is Friday and Saturday (Unicode CLDR 49.1,
 * weekData), so parcels leave from Sunday to Thursday.
 *
 * The rate: tax authority ZATCA, zatca.gov.sa, "Guideline for the Retail
 * Sector under VAT Provisions" (issue 3, May 2026: "the standard rate of
 * 15%"), read on 2026-12-24. The guideline names no other rate but 0 %.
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
    'country' => 'SA',
    'states' => pg_install_region_data('default')['states'],
    'currencies' => array(
        array('code' => 'SAR', 'name' => array('string' => 'Saudi Riyal'), 'symbol' => "SAR\u{00A0}", 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(
        array('name' => array('string' => 'Saudi Arabia VAT'), 'tax_rate' => '15.000', 'countries' => array('SA'), 'states' => array()),
    ),
    'zones' => array(
        'saudi_arabia' => array('name' => array('string' => 'Saudi Arabia'), 'countries' => array('SA'), 'states' => array()),
    ),
    'shipping_methods' => array(
        array(
            'name' => array('string' => 'Standard Shipping'),
            'description' => array('string' => 'Delivery to your address.'),
            'code' => 'SA-STANDARD',
            // A sample price, in halalas: SMSA asks shops 25.65 for a parcel
            // of up to 15 kg (2026).
            'columns' => array(
                'base_rate' => 2500,
                'base_transit_days' => 3,
                'street_address' => 1,
                'po_box' => 1,
                'start_time' => '2017-01-01 00:00:00',
                'end_time' => '2099-12-31 23:59:00',
                'transit_on_sunday' => 1,
                'available_on_sunday' => 1,
                'available_on_monday' => 1,
                'available_on_tuesday' => 1,
                'available_on_wednesday' => 1,
                'available_on_thursday' => 1,
                'available_on_friday' => 1,
                'available_on_saturday' => 1,
                'handle_sun' => 1,
                'handle_mon' => 1,
                'handle_tue' => 1,
                'handle_wed' => 1,
                'handle_thu' => 1,
                'ship_sun' => 1,
                'ship_mon' => 1,
                'ship_tue' => 1,
                'ship_wed' => 1,
                'ship_thu' => 1,
            ),
            'zones' => array('saudi_arabia'),
            'excluded_transit_dates' => array(),
        ),
    ),
    'config' => array(
        'timezone' => 'Asia/Riyadh',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'Saudi Arabia'),
        'ecommerce_tax_exempt' => 0,
    ),
);
