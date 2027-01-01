<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shipping cost and delivery time a product page tells search engines
 * (schema.org OfferShippingDetails), made from the shipping methods of a
 * shop that typed no Standard Shipping Rate. Loaded by its callers.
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
 * The most entries one product page carries: a zone may list every country.
 */
define('PG_SHIPPING_MARKUP_MOST', 10);

/**
 * What one of a product costs to ship by a method to a zone, in base minor
 * units, by the checkout's formula (update_shipping_cost_for_ship_to()) with
 * a quantity of 1: both base rates, then, unless the product ships free, both
 * item rates and the product's extra shipping cost. Null when that is not
 * certain: the base rate follows the cart's subtotal, or a weight rate is
 * charged. Pure.
 *
 * @param array $method  a shipping_methods row
 * @param array $zone    base_rate, item_rate, primary_weight_rate, secondary_weight_rate
 * @param array $product free_shipping, extra_shipping_cost and the weight points
 * @return int|null
 */
function pg_shipping_markup_cost(array $method, array $zone, array $product)
{
    if (!empty($method['variable_base_rate']) && ((int) $method['base_rate_2_subtotal'] > 0)) {
        return null;
    }

    $cost = (int) $method['base_rate'] + (int) $zone['base_rate'];

    if (!empty($product['free_shipping'])) {
        return $cost;
    }

    foreach (array('primary_weight', 'secondary_weight') as $weight) {
        $rate = (empty($method[$weight . '_rate_first_item_excluded']) ? (int) $method[$weight . '_rate'] : 0) + (int) $zone[$weight . '_rate'];

        if (($rate > 0) && ((int) $product[$weight . '_points'] > 0)) {
            return null;
        }
    }

    return $cost
        + (empty($method['item_rate_first_item_excluded']) ? (int) $method['item_rate'] : 0)
        + (int) $zone['item_rate']
        + (int) $product['extra_shipping_cost'];
}

/**
 * How long a method takes for a product, as a ShippingDeliveryTime: the
 * product's preparation and the method's handling days, and its transit days
 * with the country's. A part with no days is left out, as an empty box is
 * stored as 0 too; a method that says same day
 * (pg_order_method_knows_no_time()) has both parts at 0. Handling days that
 * are not every day of the week are named. Pure.
 *
 * @param array $method       a shipping_methods row
 * @param int   $preparation  products.preparation_time
 * @param int   $country_days countries.transit_adjustment_days
 * @return array|null null when no time is known
 */
function pg_shipping_markup_time(array $method, $preparation, $country_days)
{
    $handling = (int) $method['handle_days'] + (int) $preparation;
    $transit = (int) $method['base_transit_days'] + (!empty($method['adjust_transit']) ? (int) $country_days : 0);
    $handled = array();
    $sent = 0;

    foreach (array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday') as $day) {
        $short = strtolower(substr($day, 0, 3));
        $sent += (int) $method['ship_' . $short];

        if (!empty($method['handle_' . $short])) {
            $handled[] = 'https://schema.org/' . $day;
        }
    }

    // The checkout finds no ship date for these either (get_ship_date()).
    if (($sent === 0) || (($handling > 0) && !$handled)) {
        return null;
    }

    $same_day = ($handling === 0) && ($transit === 0) && !pg_order_method_knows_no_time($method, $transit);
    $time = array('@type' => 'ShippingDeliveryTime');

    foreach (array('handlingTime' => $handling, 'transitTime' => $transit) as $part => $days) {
        if (($days > 0) || $same_day) {
            $time[$part] = array('@type' => 'QuantitativeValue', 'minValue' => $days, 'maxValue' => $days, 'unitCode' => 'DAY');
        }
    }

    if (($handling > 0) && (count($handled) < 7)) {
        $time['businessDays'] = array('@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $handled);
    }

    return (count($time) > 1) ? $time : null;
}

/**
 * Where a method takes a product in one country, and for how much. The zone
 * charged is the checkout's: the first of pg_zone_address_zones() that the
 * product allows and the method serves. One cost everywhere is the whole
 * country's. Costs that follow the state are told by state where Google
 * reads states (US, AU, JP), and nowhere else; what no state zone names is
 * left out there. Pure.
 *
 * @param string   $code    the country's two-letter code
 * @param array    $country zones (every zone that lists the country: its id
 *                          => the ids of the country's states it lists) and
 *                          states (id => code)
 * @param int[]    $served  the zones both the product and the method have
 * @param callable $cost    function ($zone_id): int|null
 * @return array list of cost and regions (state codes, none for the whole country)
 */
function pg_shipping_markup_places($code, array $country, array $served, $cost)
{
    $charged = function ($state_id) use ($country, $served, $cost) {
        foreach (pg_zone_address_zones($country['zones'], $state_id) as $zone_id) {
            if (in_array($zone_id, $served, true)) {
                return $cost($zone_id);
            }
        }

        return null;
    };

    $named = array_unique(array_merge(array(), ...array_values($country['zones'])));
    $whole = array_keys(array_filter($country['zones'], function ($states) {
        return !$states;
    }));
    $rest = null;

    if (array_intersect($whole, $served)) {
        $rest = $charged(0);
    }

    $by_cost = array();
    $alike = ($rest !== null);

    foreach ($named as $state_id) {
        $state_cost = $charged((int) $state_id);
        $alike = $alike && ($state_cost === $rest);

        if (($state_cost !== null) && preg_match('/^[A-Z0-9]{2,3}$/', (string) ($country['states'][$state_id] ?? ''))) {
            $by_cost[$state_cost][] = (string) $country['states'][$state_id];
        }
    }

    if ($alike) {
        return array(array('cost' => $rest, 'regions' => array()));
    }

    $places = array();

    if (in_array($code, array('US', 'AU', 'JP'), true)) {
        foreach ($by_cost as $state_cost => $regions) {
            sort($regions);
            $places[] = array('cost' => $state_cost, 'regions' => $regions);
        }
    }

    return $places;
}

/**
 * The shippingDetails of one product: an OfferShippingDetails for each
 * method and place whose cost is certain. Google reads none without a rate,
 * so a cost that is not certain is no entry. The shop's own country first,
 * then the cheapest, PG_SHIPPING_MARKUP_MOST at most. Pure.
 *
 * @param array    $methods   pg_shipping_markup_methods()
 * @param array    $countries pg_shipping_markup_countries()
 * @param array    $product   pg_shipping_markup_product()
 * @param string   $own       the shop's own country, '' for none
 * @param string   $currency  the offer's currency
 * @param callable $amount    a base amount in that currency, function ($minor): int
 * @param bool     $timed     false for goods that are not here yet: no time
 * @return array
 */
function pg_shipping_markup_details(array $methods, array $countries, array $product, $own, $currency, $amount, $timed = true)
{
    $found = array();

    foreach ($methods as $method) {
        $served = array_values(array_intersect(array_keys($method['zones']), $product['zones']));
        $cost = function ($zone_id) use ($method, $product) {
            return pg_shipping_markup_cost($method, $method['zones'][$zone_id], $product);
        };

        foreach ($served ? $countries : array() as $code => $country) {
            foreach (pg_shipping_markup_places((string) $code, $country, $served, $cost) as $place) {
                $detail = array(
                    '@type' => 'OfferShippingDetails',
                    'shippingRate' => array(
                        '@type'    => 'MonetaryAmount',
                        'value'    => sprintf('%01.2f', $amount($place['cost']) / 100),
                        'currency' => $currency,
                    ),
                    'shippingDestination' => array('@type' => 'DefinedRegion', 'addressCountry' => (string) $code)
                        + ($place['regions'] ? array('addressRegion' => $place['regions']) : array()),
                );
                $time = $timed ? pg_shipping_markup_time($method, $product['preparation_time'], $country['days']) : null;

                if ($time !== null) {
                    $detail['deliveryTime'] = $time;
                }

                // Two methods that say the same are one entry.
                $order = sprintf('%d %012d %s %s', ((string) $code === $own) ? 0 : 1, $place['cost'], $code, implode(',', $place['regions']));
                $found[$order . ' ' . json_encode($time)] = $detail;
            }
        }
    }

    ksort($found, SORT_STRING);

    return array_slice(array_values($found), 0, PG_SHIPPING_MARKUP_MOST);
}

/**
 * The shipping methods whose cost the markup may tell: on, inside their
 * dates, delivered to a street address on some weekday, and open to every
 * visitor. Left out: Protected, a pickup, a price asked from a carrier, and a
 * method an offer without a code takes a discount from, as the cart decides
 * that. Read once a request.
 *
 * @return array shipping_methods rows, each with zones: zone id => its rates
 */
function pg_shipping_markup_methods()
{
    static $methods = null;

    if ($methods !== null) {
        return $methods;
    }

    $methods = array();
    $rows = ECOMMERCE_SHIPPING ? db_items("SELECT shipping_methods.*,
            zones.id AS zone_id,
            zones.base_rate AS zone_base_rate,
            zones.item_rate AS zone_item_rate,
            zones.primary_weight_rate AS zone_primary_weight_rate,
            zones.secondary_weight_rate AS zone_secondary_weight_rate
        FROM shipping_methods
        INNER JOIN shipping_methods_zones_xref ON shipping_methods_zones_xref.shipping_method_id = shipping_methods.id
        INNER JOIN zones ON zones.id = shipping_methods_zones_xref.zone_id
        WHERE (shipping_methods.status = 'enabled')
            AND (shipping_methods.start_time <= NOW())
            AND (shipping_methods.end_time >= NOW())
            AND (shipping_methods.protected = 0)
            AND (shipping_methods.street_address = 1)
            AND (1 IN (available_on_monday, available_on_tuesday, available_on_wednesday, available_on_thursday,
                available_on_friday, available_on_saturday, available_on_sunday))
            AND NOT EXISTS (
                SELECT 1 FROM offer_actions_shipping_methods_xref
                INNER JOIN offer_actions ON offer_actions.id = offer_actions_shipping_methods_xref.offer_action_id
                INNER JOIN offers_offer_actions_xref ON offers_offer_actions_xref.offer_action_id = offer_actions.id
                INNER JOIN offers ON offers.id = offers_offer_actions_xref.offer_id
                WHERE (offer_actions_shipping_methods_xref.shipping_method_id = shipping_methods.id)
                    AND (offer_actions.type = 'discount shipping')
                    AND (offer_actions.discount_shipping_percentage <> 0)
                    AND (offers.status = 'enabled')
                    AND (offers.require_code = 0)
                    AND (offers.start_date <= CURRENT_DATE())
                    AND (offers.end_date >= CURRENT_DATE()))
        ORDER BY shipping_methods.id, zones.id") : array();

    foreach ((array) $rows as $row) {
        if (!pg_shipping_markup_method_fixed($row)) {
            continue;
        }

        $id = (int) $row['id'];
        $methods[$id] = $methods[$id] ?? $row + array('zones' => array());

        foreach (array('base_rate', 'item_rate', 'primary_weight_rate', 'secondary_weight_rate') as $rate) {
            $methods[$id]['zones'][(int) $row['zone_id']][$rate] = (int) $row['zone_' . $rate];
        }
    }

    return $methods;
}

/**
 * Whether a method is carried to the buyer at the shop's own rates: no
 * pickup, and no price the checkout asks a carrier for
 * (get_shipping_realtime_rate()). Pure.
 *
 * @param array $method a shipping_methods row
 * @return bool
 */
function pg_shipping_markup_method_fixed(array $method)
{
    if ((int) ($method['stock_location_id'] ?? 0) > 0) {
        return false;
    }

    if (empty($method['realtime_rate'])) {
        return true;
    }

    $service = (string) $method['service'];

    return ((string) ($method['label_driver'] ?? '') === '') && (($service === '') || (substr($service, 0, 5) === 'fedex'));
}

/**
 * The countries of the shipping zones, read once a request. A code that is
 * not two letters is none schema.org reads.
 *
 * @return array code => days, zones and states, as pg_shipping_markup_places() takes them
 */
function pg_shipping_markup_countries()
{
    static $countries = null;

    if ($countries !== null) {
        return $countries;
    }

    $countries = array();
    $codes = array();

    foreach ((array) db_items("SELECT zones_countries_xref.zone_id, countries.id, countries.code, countries.transit_adjustment_days
        FROM zones_countries_xref
        INNER JOIN countries ON countries.id = zones_countries_xref.country_id
        ORDER BY countries.id") as $row) {
        $code = strtoupper(trim((string) $row['code']));

        if (preg_match('/^[A-Z]{2}$/', $code)) {
            $codes[(int) $row['id']] = $code;
            $countries[$code] = $countries[$code] ?? array('days' => (int) $row['transit_adjustment_days'], 'zones' => array(), 'states' => array());
            $countries[$code]['zones'][(int) $row['zone_id']] = array();
        }
    }

    foreach ((array) db_items("SELECT zones_states_xref.zone_id, states.id, states.code, states.country_id
        FROM zones_states_xref
        INNER JOIN states ON states.id = zones_states_xref.state_id") as $row) {
        $code = $codes[(int) $row['country_id']] ?? '';

        // A zone that lists a state and not its country matches nothing.
        if (isset($countries[$code]['zones'][(int) $row['zone_id']])) {
            $countries[$code]['zones'][(int) $row['zone_id']][] = (int) $row['id'];
            $countries[$code]['states'][(int) $row['id']] = strtoupper(trim((string) $row['code']));
        }
    }

    return $countries;
}

/**
 * A product's own shipping settings and the zones it may go to.
 *
 * @param int $product_id
 * @return array|null null for no product or one with no zone
 */
function pg_shipping_markup_product($product_id)
{
    $product = null;

    foreach ((array) db_items("SELECT products.free_shipping, products.extra_shipping_cost, products.primary_weight_points,
            products.secondary_weight_points, products.preparation_time, products_zones_xref.zone_id
        FROM products
        INNER JOIN products_zones_xref ON products_zones_xref.product_id = products.id
        WHERE products.id = '" . (int) $product_id . "'") as $row) {
        $product = $product ?? $row + array('zones' => array());
        $product['zones'][] = (int) $row['zone_id'];
    }

    return $product;
}

/**
 * The shippingDetails of a product that ships, from the shipping methods.
 *
 * @param int    $product_id
 * @param array  $offer the product's Offer: priceCurrency and availability
 * @param string $own   the shop's own country
 * @return array none when no method has a certain cost for it
 */
function pg_shipping_markup($product_id, array $offer, $own)
{
    $methods = pg_shipping_markup_methods();
    $product = $methods ? pg_shipping_markup_product($product_id) : null;

    if (!$product) {
        return array();
    }

    // The rate is in the offer's currency, converted as the cart converts it.
    $state = pg_market_visitor_state();
    $waited = array('https://schema.org/BackOrder', 'https://schema.org/PreOrder');

    return pg_shipping_markup_details($methods, pg_shipping_markup_countries(), $product, $own, $offer['priceCurrency'],
        function ($minor) use ($state) {
            return pg_market_cart_amount_for($state, $minor);
        },
        !in_array($offer['availability'] ?? '', $waited, true));
}
