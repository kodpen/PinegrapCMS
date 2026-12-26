<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A cart recipient's address and shipping method as the express order page
 * and the storefront API write them. Loaded by its callers, shipping.php
 * before it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * What an address in a country has to name: a state where this system lists
 * the country's states, a zip code where the country is set to ask for one.
 *
 * @param string $country the country's code
 * @return array state, zip_code (bool)
 */
function pg_ship_to_address_needs($country)
{
    return array(
        'state' => (bool) db_value(
            "SELECT states.id FROM states
            LEFT JOIN countries ON countries.id = states.country_id
            WHERE countries.code = '" . e($country) . "'
            LIMIT 1"),
        'zip_code' => (bool) db_value("SELECT zip_code_required FROM countries WHERE code = '" . e($country) . "'"),
    );
}

/**
 * Writes a recipient's address, arrival date and shipping method. With a
 * method the recipient is complete, which other places read; without one the
 * order holds no shipping for it, since the totals add up every recipient's
 * cost, complete or not. The cost of a method is the caller's next step
 * (update_shipping_cost_for_ship_to()).
 *
 * @param int   $ship_to_id
 * @param array $address      salutation, first_name, last_name, company, address_1, address_2, city, district,
 *                            state, zip_code, country, address_type, address_verified, phone_number
 * @param array $arrival_date id, code, arrival_date
 * @param array $method       id, code (check_shipping_method()); empty for none
 * @param array $zone         id
 * @return void
 */
function pg_ship_to_choice_write($ship_to_id, array $address, array $arrival_date, array $method, array $zone)
{
    $set = array();

    foreach (array('salutation', 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'zip_code', 'country', 'address_type', 'address_verified', 'phone_number') as $column) {
        $set[] = $column . " = '" . e($address[$column] ?? '') . "'";
    }

    $set[] = "arrival_date_id = '" . e($arrival_date['id'] ?? '') . "'";
    $set[] = "arrival_date_code = '" . e($arrival_date['code'] ?? '') . "'";
    $set[] = "arrival_date = '" . e($arrival_date['arrival_date'] ?? '') . "'";
    $set[] = "shipping_method_id = '" . e($method['id'] ?? '') . "'";
    $set[] = "shipping_method_code = '" . e($method['code'] ?? '') . "'";
    $set[] = "zone_id = '" . e($zone['id'] ?? '') . "'";
    $set[] = "complete = '" . ($method ? 1 : 0) . "'";

    if (!$method) {
        $set[] = 'shipping_cost = 0, original_shipping_cost = 0, offer_id = 0';
    }

    db("UPDATE ship_tos SET " . implode(', ', $set)
        . pg_ship_to_district_address_sql($address['district'] ?? '', $address['country'] ?? '', $method['id'] ?? 0, $address['city'] ?? '') . "
        WHERE id = '" . (int) $ship_to_id . "'");
}
