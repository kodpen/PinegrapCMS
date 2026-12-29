<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shop's own tax rate, where a price is shown or sent and no buyer is
 * known: the cart before an address, a marketplace's price, the product
 * screen, the API's meta. It is what the checkout charges a buyer in the
 * shop's own country that day (pg_tax_rate_for_buyer_address()): the
 * country's tax zone, else, under "Rates by the buyer's country", the
 * country's rate in the EU list, with the product's own rate and rate class
 * counted as pg_tax_class_line_rate() counts them. The counter sale and
 * POST /orders stay on the store's zone (get_default_tax_rate()).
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
 * The shop's own tax from its zone's answer and the switch. Pure.
 *
 * @param float|string|false $zone_rate  get_tax_rate_for_address() for the shop's country
 * @param string             $country    the shop's ISO country code
 * @param bool               $by_country pg_tax_by_country_on()
 * @param string             $date       Y-m-d
 * @return array country, zone_rate (false where neither a zone nor the list
 *               has the country), list_country (the state whose list sets
 *               the rate, '' under a zone), date
 */
function pg_shop_own_tax_state_for($zone_rate, $country, $by_country, $date)
{
    return array(
        'country'      => (string) $country,
        'zone_rate'    => pg_tax_buyer_zone_rate($zone_rate, $country, $by_country, $date),
        'list_country' => (string) pg_tax_buyer_list_country($zone_rate, $country, $by_country, $date),
        'date'         => (string) $date,
    );
}

/**
 * This shop's own tax today, read once a request.
 *
 * @return array pg_shop_own_tax_state_for()
 */
function pg_shop_own_tax_state()
{
    static $states = array();

    $date = date('Y-m-d');

    if (isset($states[$date])) {
        return $states[$date];
    }

    $country = '';

    if (defined('DB_CONNECTED') && function_exists('get_tax_rate_for_address')) {
        $country = (string) db_value("SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1");
    }

    $states[$date] = ($country === '')
        ? pg_shop_own_tax_state_for(false, '', false, $date)
        : pg_shop_own_tax_state_for(pg_shop_zone_rate(), $country, pg_tax_by_country_on(), $date);

    return $states[$date];
}

/**
 * The rate a product brings to the shop's own tax, to be taken as
 * products.tax_rate: its own where it has one, its class's rate where the
 * shop's rate comes from the EU list, else null for the shop's rate. Pure.
 *
 * @param array  $state        pg_shop_own_tax_state()
 * @param mixed  $product_rate products.tax_rate
 * @param string $class        products.tax_class: standard, reduced or zero
 * @return mixed
 */
function pg_shop_own_product_rate($state, $product_rate, $class)
{
    if (!(($product_rate === null) || ($product_rate === '')) || ((string) ($state['list_country'] ?? '') === '')) {
        return $product_rate;
    }

    return pg_tax_class_line_rate(true, 1, null, $state['zone_rate'], $state['list_country'], (string) $class, $state['date']);
}

/**
 * The shop's own rate for a product with no rate of its own, or false where
 * the shop's country is in no tax zone and not on the list in use.
 *
 * @param string $class products.tax_class
 * @return float|string|false
 */
function pg_shop_own_rate($class = 'standard')
{
    $state = pg_shop_own_tax_state();

    if ($state['zone_rate'] === false) {
        return false;
    }

    $rate = pg_shop_own_product_rate($state, null, $class);

    return ($rate === null) ? $state['zone_rate'] : $rate;
}

/**
 * Cart lines with their class's rate in place of an empty own rate, for the
 * preview of an order without an address (pg_cart_estimate_line_taxes()).
 *
 * @param array $lines rows with tax_rate and, once its column exists, tax_class
 * @return array
 */
function pg_shop_own_rate_lines($lines)
{
    $state = pg_shop_own_tax_state();

    foreach ($lines as $key => $line) {
        $lines[$key]['tax_rate'] = pg_shop_own_product_rate($state, $line['tax_rate'] ?? null, (string) ($line['tax_class'] ?? 'standard'));
    }

    return $lines;
}

/**
 * The rate class for a SELECT that feeds a price with tax: ", tax_class"
 * once the column exists, else ''.
 *
 * @param string $prefix 'products.' in a joined SELECT
 * @return string
 */
function pg_shop_tax_class_sql($prefix = '')
{
    return pg_schema_has('products', 'tax_class') ? ', ' . $prefix . 'tax_class' : '';
}

/**
 * Whether a shop that charges tax still needs a tax zone for its own
 * country: no zone lists it and the list in use does not have it, so its own
 * buyers pay no tax. A country whose zones are drawn by state (the United
 * States) is listed by them. Pure.
 *
 * @param bool  $shop_on the commerce module's switch
 * @param bool  $tax_on  pg_tax_switched_on()
 * @param array $state   pg_shop_own_tax_state()
 * @param bool  $listed  pg_shop_country_in_tax_zone()
 * @return bool
 */
function pg_shop_tax_zone_missing($shop_on, $tax_on, $state, $listed)
{
    return $shop_on && $tax_on && !$listed && ((string) $state['country'] !== '') && ($state['zone_rate'] === false);
}

/**
 * The rate of the tax zone the shop stands in: what the checkout charges at
 * its own address, false for no tax there. The one reader behind the shop's
 * own rate, get_default_tax_rate() and the counter sale. A state that is not
 * set, or that the country does not have, is read as none
 * (pg_zone_address_zones()).
 *
 * @return mixed the zone's rate, or false
 */
function pg_shop_zone_rate()
{
    static $rate = null;

    if ($rate === null) {
        $rate = false;
        $country = pg_erp_store_country();

        if (defined('DB_CONNECTED') && ($country !== '')) {
            $rate = get_tax_rate_for_address($country, pg_shop_state());
        }
    }

    return $rate;
}

/**
 * The code of the state the shop stands in: the organization's address (Site
 * Settings) names it by its code or its name.
 *
 * @return string '' when none is set or the shop's country does not have it
 */
function pg_shop_state()
{
    static $code = null;

    if ($code === null) {
        $code = '';
        $typed = defined('ORGANIZATION_STATE') ? trim((string) ORGANIZATION_STATE) : '';
        $rows = ($typed === '') ? array() : (array) db_items("SELECT states.code, states.name FROM states
            INNER JOIN countries ON countries.id = states.country_id
            WHERE countries.code = '" . e(pg_erp_store_country()) . "' ORDER BY states.id");

        foreach ($rows as $row) {
            if (pg_state_is($row, $typed)) {
                $code = (string) $row['code'];
                break;
            }
        }
    }

    return $code;
}

/**
 * Whether a shop whose tax zones are drawn by state has to say which state it
 * stands in: until then the oldest zone's rate stands for its own. Pure.
 *
 * @param bool   $shop_on the commerce module's switch
 * @param bool   $tax_on  pg_tax_switched_on()
 * @param string $state   the shop's state as its country's list knows it, '' for none
 * @param int    $links   how many states of the country tax zones name
 * @return bool
 */
function pg_shop_state_missing($shop_on, $tax_on, $state, $links)
{
    return $shop_on && $tax_on && ((string) $state === '') && ((int) $links > 0);
}

/**
 * pg_shop_state_missing() of this shop.
 *
 * @param string $country ISO country code of the shop
 * @return bool
 */
function pg_shop_state_wanted($country)
{
    return pg_shop_state_missing(true, true, pg_shop_state(), (int) db_value("SELECT COUNT(*) FROM tax_zones_states_xref
        INNER JOIN states ON states.id = tax_zones_states_xref.state_id
        INNER JOIN countries ON countries.id = states.country_id
        WHERE countries.code = '" . e((string) $country) . "'"));
}

/**
 * Whether a tax zone lists a country, all of it or some of its states, or
 * the country it is taxed as (pg_country_taxed_as()).
 *
 * @param string $country ISO country code
 * @return bool
 */
function pg_shop_country_in_tax_zone($country)
{
    return (bool) db_value("SELECT 1 FROM tax_zones_countries_xref
        INNER JOIN countries ON countries.id = tax_zones_countries_xref.country_id
        WHERE countries.code IN ('" . e((string) $country) . "', '" . e(pg_country_taxed_as($country) ?: (string) $country) . "') LIMIT 1");
}
