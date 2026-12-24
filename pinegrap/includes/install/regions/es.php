<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The region of a new site in Spain: the euro, Madrid time, the 50 provinces
 * with Ceuta and Melilla, the standard VAT rate of 21 % where Spanish VAT
 * applies (the mainland and the Balearic Islands), and one shipping zone of
 * the whole country with one sample method.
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

// The provinces by INE's number, the first two digits of their postal codes,
// under INE's names with the article in front ("Las Palmas"). An address
// prints a state's code, so the code written is the name.
$provinces = array(
    '01' => 'Araba/Álava',
    '02' => 'Albacete',
    '03' => 'Alicante/Alacant',
    '04' => 'Almería',
    '05' => 'Ávila',
    '06' => 'Badajoz',
    '07' => 'Illes Balears',
    '08' => 'Barcelona',
    '09' => 'Burgos',
    '10' => 'Cáceres',
    '11' => 'Cádiz',
    '12' => 'Castellón/Castelló',
    '13' => 'Ciudad Real',
    '14' => 'Córdoba',
    '15' => 'A Coruña',
    '16' => 'Cuenca',
    '17' => 'Girona',
    '18' => 'Granada',
    '19' => 'Guadalajara',
    '20' => 'Gipuzkoa',
    '21' => 'Huelva',
    '22' => 'Huesca',
    '23' => 'Jaén',
    '24' => 'León',
    '25' => 'Lleida',
    '26' => 'La Rioja',
    '27' => 'Lugo',
    '28' => 'Madrid',
    '29' => 'Málaga',
    '30' => 'Murcia',
    '31' => 'Navarra',
    '32' => 'Ourense',
    '33' => 'Asturias',
    '34' => 'Palencia',
    '35' => 'Las Palmas',
    '36' => 'Pontevedra',
    '37' => 'Salamanca',
    '38' => 'Santa Cruz de Tenerife',
    '39' => 'Cantabria',
    '40' => 'Segovia',
    '41' => 'Sevilla',
    '42' => 'Soria',
    '43' => 'Tarragona',
    '44' => 'Teruel',
    '45' => 'Toledo',
    '46' => 'Valencia/València',
    '47' => 'Valladolid',
    '48' => 'Bizkaia',
    '49' => 'Zamora',
    '50' => 'Zaragoza',
    '51' => 'Ceuta',
    '52' => 'Melilla',
);

$states = array();

foreach ($provinces as $name) {
    $states[] = array('country' => 'ES', 'code' => $name, 'name' => $name);
}

// Spanish VAT is not charged in the Canary Islands (35, 38), Ceuta (51) and
// Melilla (52).
$taxed = array_values(array_diff_key($provinces, array('35' => true, '38' => true, '51' => true, '52' => true)));

return array(
    'country' => 'ES',
    'states' => array_merge(pg_install_region_data('default')['states'], $states),
    'currencies' => array(
        array('code' => 'EUR', 'name' => array('string' => 'Euro'), 'symbol' => '&euro;', 'exchange_rate' => '1.00000', 'base' => 1),
    ),
    'tax_zones' => array(
        array(
            'name' => array('string' => 'Spain VAT (mainland and Balearic Islands)'),
            'tax_rate' => '21.000',
            'countries' => array('ES'),
            'states' => array('ES' => $taxed),
        ),
    ),
    // A country without a state named is covered whole.
    'zones' => array(
        'spain' => array(
            'name' => array('string' => 'Spain'),
            'countries' => array('ES'),
            'states' => array(),
        ),
    ),
    'shipping_methods' => array(
        array(
            'name' => array('string' => 'Standard Shipping'),
            'description' => array('string' => 'Delivery to your address.'),
            'code' => 'ES-STANDARD',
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
            'zones' => array('spain'),
            'excluded_transit_dates' => array(),
        ),
    ),
    'config' => array(
        'timezone' => 'Europe/Madrid',
        'date_format' => 'day_month',
        'time_format' => 'twenty_four_hours',
        // Only the owner knows the street, town, state and postal code.
        'organization_address_1' => '',
        'organization_city' => '',
        'organization_state' => '',
        'organization_zip_code' => '',
        'organization_country' => array('string' => 'Spain'),
        'ecommerce_tax_exempt' => 0,
    ),
);
