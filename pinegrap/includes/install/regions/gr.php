<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Greece: the euro, Athens time, the standard VAT
 * rate of 24 % and one shipping zone with one sample method. No state is
 * listed. Some islands have lower rates (17 % in place of 24): a tax zone
 * cannot name an island, so an order there pays 24 % until the shop decides
 * otherwise.
 *
 * The rate: the EU's table, europa.eu/youreurope, "VAT rules and rates" (last
 * checked by it on 13/07/2026), read on 2026-12-24. The tax office's own page,
 * aade.gr, "Basic VAT rates", refuses automated readers (403); a search
 * engine's extract of it, seen the same day, gives the same rate. The reduced
 * rates, 13 and 6 %, are left to the shop.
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
    'country' => 'GR',
    'states' => pg_install_region_data('default')['states'],
    'currencies' => array(
        array('code' => 'EUR', 'name' => array('string' => 'Euro'), 'symbol' => '&euro;', 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(
        array('name' => array('string' => 'Greece VAT'), 'tax_rate' => '24.000', 'countries' => array('GR'), 'states' => array()),
    ),
    'zones' => array(
        'greece' => array('name' => array('string' => 'Greece'), 'countries' => array('GR'), 'states' => array()),
    ),
    'shipping_methods' => array(
        array(
            'name' => array('string' => 'Standard Shipping'),
            'description' => array('string' => 'Delivery to your address.'),
            'code' => 'GR-STANDARD',
            // A sample price, in cents: ELTA Courier's door to door price list
            // asks 6.77 for up to 2 kg, tax included. It ships on the days of
            // the German sample.
            'columns' => array('base_rate' => 700) + pg_install_region_data('de')['shipping_methods'][0]['columns'],
            'zones' => array('greece'),
            'excluded_transit_dates' => array(),
        ),
    ),
    'config' => array(
        'timezone' => 'Europe/Athens',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'Greece'),
        'ecommerce_tax_exempt' => 0,
        // The word the country's own invoices name the tax by.
        'erp_tax_name' => 'ΦΠΑ',
    ),
);
