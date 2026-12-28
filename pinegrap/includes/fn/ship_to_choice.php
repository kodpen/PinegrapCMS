<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A cart recipient's address, requested arrival date and shipping method as
 * the express order page and the storefront API check and write them. Loaded by its callers, shipping.php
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
 * The arrival dates a recipient may ask for today, by id. While there is one,
 * the checkout asks every recipient for a date.
 *
 * @return array id => id, name, description, arrival_date, code, custom, custom_maximum_arrival_date
 */
function pg_arrival_dates_offered()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php');

    return (array) db_items(
        "SELECT id, name, description, arrival_date, code, custom, custom_maximum_arrival_date
        FROM arrival_dates
        WHERE
            " . pg_arrival_dates_offered_sql(ECOMMERCE_END_OF_DAY_TIME) . "
        ORDER BY sort_order, arrival_date, id",
        'id');
}

/**
 * The arrival date a recipient asked for, checked against the ones offered.
 * Pure.
 *
 * @param array      $offered pg_arrival_dates_offered()
 * @param int|string $id      the one chosen
 * @param string     $day     the day typed for one that takes any day, Y-m-d
 * @param bool       $typed   whether a day was typed at all
 * @return array date    id, code and arrival_date to store, all '' when it is not offered
 *               error   HTML, '' for none
 *               custom  whether the error is about the typed day
 *               read_as the typed day when its year of two digits was read as four, else ''
 */
function pg_arrival_date_choice(array $offered, $id, $day = '', $typed = false)
{
    $choice = array('date' => array('id' => '', 'code' => '', 'arrival_date' => ''), 'error' => '', 'custom' => false, 'read_as' => '');

    if (!isset($offered[$id])) {
        $choice['error'] = lang('Sorry, that arrival date is not currently available.');

        return $choice;
    }

    $choice['date'] = $offered[$id];

    if (!$offered[$id]['custom']) {
        return $choice;
    }

    $choice['custom'] = true;
    $choice['date']['arrival_date'] = $day;

    if (!$typed) {
        $choice['error'] = lang(array('string' => 'A custom arrival date is required, because you selected {var:1}.', 'vars' => h($offered[$id]['name'])));

        return $choice;
    }

    list($year, $month, $date) = array_pad(explode('-', $day), 3, '');

    if (mb_substr($year, 0, 2) == '00') {
        $year = '20' . mb_substr($year, 2, 2);
        $day = $year . '-' . $month . '-' . $date;
        $choice['date']['arrival_date'] = $day;
        $choice['read_as'] = $day;
    }

    $latest = (string) $offered[$id]['custom_maximum_arrival_date'];

    if (!is_numeric($month) || !is_numeric($date) || !is_numeric($year) || !checkdate((int) $month, (int) $date, (int) $year)) {
        $choice['error'] = lang('The custom arrival date is not valid.');
    } elseif (($latest != '0000-00-00') && ($day > $latest)) {
        $choice['error'] = lang(array('string' => 'The custom arrival date that you entered is after the latest allowed arrival date. Please enter a date that is on or before {var:1}.', 'vars' => prepare_form_data_for_output($latest, 'date')));
    }

    if ($choice['error'] !== '') {
        $choice['date']['arrival_date'] = '';
    }

    return $choice;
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
