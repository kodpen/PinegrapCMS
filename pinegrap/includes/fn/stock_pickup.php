<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pickup at a location: a shipping method that names a stock location
 * (shipping_methods.stock_location_id) lets the customer collect the order
 * there. It has no rate, the checkout offers it only while that location is
 * enabled and holds every unit of the cart, and the order then takes its
 * units from that location (pg_stock_order_location()). Until a method is
 * chosen, a cart the default location cannot cover is counted at a pickup
 * location that covers it alone (pg_stock_pickup_cart_location()). The
 * checkout, the order screen, the receipt and the mails name the place.
 *
 * A site without locations never reads the column: every function here
 * answers what the caller had before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How far ahead a pickup's next day is looked for: past a long holiday.
define('PG_STOCK_PICKUP_DAYS_AHEAD', 60);

/**
 * The location a pickup method names, or null. The checkout asks for one
 * that is on and open to sale; a placed order's documents name the place also after it was
 * turned off ($enabled_only false), since the order is still collected there.
 *
 * @param int   $location_id  shipping_methods.stock_location_id
 * @param array $locations    rows with id, enabled (pg_stock_locations())
 * @param bool  $enabled_only
 * @return array|null
 */
function pg_stock_pickup_location_of($location_id, array $locations, $enabled_only = true)
{
    $location_id = (int) $location_id;

    if ($location_id <= 0) {
        return null;
    }

    foreach ($locations as $location) {
        if (((int) $location['id'] === $location_id) && (!$enabled_only || pg_stock_location_sells($location))) {
            return $location;
        }
    }

    return null;
}

/**
 * Whether a location holds every unit the cart needs.
 *
 * @param array $needs           product id => array('quantity' => units in the cart, 'total' => products.inventory_quantity)
 * @param array $rows_by_product product id => (location id => quantity) (pg_stock_rows())
 * @param int   $location_id
 * @param int   $default_id
 * @param array $held            product id => units other checkouts hold at
 *                               the location (pg_stock_hold_held_for()):
 *                               not free for this cart, as check_inventory()
 *                               counts them
 * @return bool
 */
function pg_stock_pickup_covers(array $needs, array $rows_by_product, $location_id, $default_id, array $held = array())
{
    foreach ($needs as $product_id => $need) {
        $rows = isset($rows_by_product[$product_id]) ? (array) $rows_by_product[$product_id] : array();
        $at_location = pg_stock_available_at($rows, $location_id, $default_id, (int) $need['total']);
        $free = pg_stock_hold_less_held($at_location, isset($held[$product_id]) ? (int) $held[$product_id] : 0);

        if ($free < (int) $need['quantity']) {
            return false;
        }
    }

    return true;
}

/**
 * The pickup place as one line of plain text: the name, then the address
 * with its line breaks folded into commas.
 *
 * @param array $location row with name, address
 * @return string
 */
function pg_stock_pickup_place(array $location)
{
    $name = trim((string) ($location['name'] ?? ''));
    $parts = preg_split('/\s*[\r\n]+\s*/', trim((string) ($location['address'] ?? '')));
    $address = implode(', ', array_filter((array) $parts, 'strlen'));

    if ($address === '') {
        return $name;
    }

    return ($name === '') ? $address : $name . ', ' . $address;
}

/**
 * A shipping method's description with the pickup place added after it: "; "
 * between the two, a space alone after a description that ends its sentence.
 *
 * @param string $description the method's description (HTML when $html)
 * @param string $place       pg_stock_pickup_place(), '' for no pickup
 * @param bool   $html        escape the added text
 * @return string
 */
function pg_stock_pickup_description($description, $place, $html = false)
{
    $place = (string) $place;
    $description = (string) $description;

    if ($place === '') {
        return $description;
    }

    $text = lang('Pickup at') . ': ' . $place;

    if ($html) {
        $text = h($text);
    }

    if ($description === '') {
        return $text;
    }

    // What the buyer reads last, past a closing tag or an entity of a blank.
    $read = html_entity_decode(strip_tags($description), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $ended = preg_match('/[.!?:;…。！？]["\'”’»)]*[\s\x{00A0}]*$/u', $read) === 1;

    return $description . ($ended ? ' ' : '; ') . $text;
}

/**
 * The location id each shipping method names, method id => location id,
 * methods naming none left out. Empty without locations.
 *
 * @param array $method_ids
 * @return array
 */
function pg_stock_pickup_method_locations(array $method_ids)
{
    static $cache = array();

    if (!pg_stock_has_locations()) {
        return array();
    }

    $ids = array();

    foreach ($method_ids as $method_id) {
        $method_id = (int) $method_id;

        if (($method_id > 0) && !array_key_exists($method_id, $cache)) {
            $ids[$method_id] = $method_id;
            $cache[$method_id] = 0;
        }
    }

    if ($ids) {
        foreach (db_items("SELECT id, stock_location_id FROM shipping_methods WHERE id IN (" . implode(',', $ids) . ")") as $row) {
            $cache[(int) $row['id']] = (int) $row['stock_location_id'];
        }
    }

    $answer = array();

    foreach ($method_ids as $method_id) {
        $method_id = (int) $method_id;

        if (!empty($cache[$method_id])) {
            $answer[$method_id] = $cache[$method_id];
        }
    }

    return $answer;
}

/**
 * The location a shipping method lets the customer collect at, or null when
 * it is not a pickup method (or the site has no locations). The checkout
 * asks for an enabled one; a placed order's documents pass false to name a
 * location turned off since.
 *
 * @param int  $method_id
 * @param bool $enabled_only
 * @return array|null row with id, name, address
 */
function pg_stock_pickup_location($method_id, $enabled_only = true)
{
    $map = pg_stock_pickup_method_locations(array($method_id));

    if (empty($map[(int) $method_id])) {
        return null;
    }

    return pg_stock_pickup_location_of($map[(int) $method_id], pg_stock_locations($enabled_only), $enabled_only);
}

/**
 * Whether a pickup method's place is closed on a requested day: the day is
 * one of the method's excluded transit dates. A parcel that arrives before
 * the requested day is in time, but a customer who chose a day to collect on
 * comes on that day. Always false for a method that is not a pickup.
 *
 * @param mixed  $method_id
 * @param string $day 'Y-m-d'
 * @return bool
 */
function pg_stock_pickup_closed_on($method_id, $day)
{
    if (!pg_stock_pickup_method_locations(array($method_id))) {
        return false;
    }

    return (bool) db_value("SELECT id FROM excluded_transit_dates
        WHERE (shipping_method_id = '" . (int) $method_id . "') AND (date = '" . e($day) . "') LIMIT 1");
}

/**
 * The rates a shipping method takes on top of its own: none for a pickup at
 * a location, which is free, the given ones for any other method. Every copy
 * of the rate formula passes its zone rates (base, weight, item) and each
 * line's product extra shipping cost through here, so a pickup never pays a
 * zone or a carriage surcharge; the zone still decides where the method is
 * offered. Pure.
 *
 * @param array $rates       amounts in any order or keys
 * @param mixed $location_id shipping_methods.stock_location_id, 0 or null
 *                           for no pickup
 * @return array the same keys, every amount 0 for a pickup
 */
function pg_stock_pickup_charged_rates(array $rates, $location_id)
{
    if (!is_scalar($location_id) || ((int) $location_id <= 0)) {
        return $rates;
    }

    return array_fill_keys(array_keys($rates), 0);
}

/**
 * Whether lines that cost nothing may be alone in a recipient. The checkout
 * asks for a paid line beside them because somebody has to pay the carriage;
 * goods the customer collects have none. While no method is chosen yet a
 * place that is open is enough, and the submit asks again with the method.
 * Pure.
 *
 * @param int|null $location_id the location the recipient's method names, 0
 *                              for a delivery, null when no method is chosen
 * @param array    $open_places pg_stock_pickup_open_places()
 * @return bool
 */
function pg_stock_pickup_free_line_alone($location_id, array $open_places)
{
    return ($location_id === null) ? (bool) $open_places : ((int) $location_id > 0);
}

/**
 * pg_stock_pickup_free_line_alone() for a recipient of the cart. The cart
 * page passes false for $chosen: the method can still be changed after it.
 *
 * @param int  $ship_to_id
 * @param bool $chosen whether the recipient's method is final
 * @return bool false on a site without locations
 */
function pg_stock_pickup_free_lines_alone($ship_to_id, $chosen = true)
{
    if (!pg_stock_has_locations()) {
        return false;
    }

    if (!$chosen) {
        return pg_stock_pickup_free_line_alone(null, pg_stock_pickup_open_places());
    }

    $method_id = (int) db_value("SELECT shipping_method_id FROM ship_tos WHERE id = '" . (int) $ship_to_id . "'");
    $locations = pg_stock_pickup_method_locations(array($method_id));

    return pg_stock_pickup_free_line_alone($locations[$method_id] ?? 0, array());
}

/**
 * The units a cart's lines need from one location, product id =>
 * array('quantity' => units, 'total' => products.inventory_quantity). A
 * plain line needs its product; a bundle line needs each component for its
 * quantity per bundle times the line's quantity, never the bundle itself
 * (completion takes the components, pg_bundle_take_stock()), added to the
 * same product bought alone. A product that does not track stock or takes
 * back orders needs nothing, except a component of a bundle whose own
 * backorder (the cached one on the line) is off: that bundle is sold only
 * from every tracked component's stock (pg_bundle_cart_allowance()). Pure.
 *
 * @param array $lines rows with product_id, quantity, inventory, backorder,
 *                     inventory_quantity and, for a bundle, components: rows
 *                     with the same keys, quantity per bundle
 * @return array
 */
function pg_stock_pickup_line_needs(array $lines)
{
    $needs = array();

    $add = function (array $product, $units, $no_backorder = false) use (&$needs) {
        $product_id = (int) $product['product_id'];

        if (($product_id <= 0) || ($units <= 0)
            || ((string) $product['inventory'] !== '1') || (!$no_backorder && ((string) $product['backorder'] === '1'))) {
            return;
        }

        if (!isset($needs[$product_id])) {
            $needs[$product_id] = array('quantity' => 0, 'total' => (int) $product['inventory_quantity']);
        }

        $needs[$product_id]['quantity'] += $units;
    };

    foreach ($lines as $line) {
        $quantity = (int) $line['quantity'];

        if (isset($line['components']) && is_array($line['components'])) {
            $no_backorder = isset($line['backorder']) && ((string) $line['backorder'] !== '1');

            foreach ($line['components'] as $component) {
                $add($component, (int) $component['quantity'] * $quantity, $no_backorder);
            }

            continue;
        }

        $add($line, $quantity);
    }

    return $needs;
}

/**
 * The units a cart needs from one location: its active lines over every
 * recipient, read for pg_stock_pickup_line_needs(), a bundle line with its
 * components.
 *
 * @param int $order_id
 * @return array product id => array('quantity' => int, 'total' => int)
 */
function pg_stock_pickup_cart_needs($order_id)
{
    $lines = db_items(
        "SELECT order_items.product_id, order_items.quantity, products.inventory, products.backorder, products.inventory_quantity
        FROM order_items
        INNER JOIN products ON order_items.product_id = products.id
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql());

    $bundle_ids = (function_exists('pg_bundle_ids_among') && $lines)
        ? pg_bundle_ids_among(array_column($lines, 'product_id'))
        : array();
    $contents = array();

    foreach ($lines as $key => $line) {
        $product_id = (int) $line['product_id'];

        if (isset($bundle_ids[$product_id])) {
            if (!isset($contents[$product_id])) {
                $contents[$product_id] = pg_bundle_items($product_id);
            }

            $lines[$key]['components'] = $contents[$product_id];
        }
    }

    return pg_stock_pickup_line_needs($lines);
}

/**
 * Whether a location covers a cart alone, as a function of the location id:
 * the needs and the products' rows are read once, the units other checkouts
 * hold (not free for this cart) once per location asked about.
 *
 * @param int $order_id
 * @return callable function (int $location_id): bool
 */
function pg_stock_pickup_cart_covers($order_id)
{
    $order_id = (int) $order_id;
    $needs = null;
    $rows_by_product = array();
    $answers = array();

    return function ($location_id) use ($order_id, &$needs, &$rows_by_product, &$answers) {
        $location_id = (int) $location_id;

        // Read at the first question: many carts never ask one.
        if ($needs === null) {
            $needs = pg_stock_pickup_cart_needs($order_id);

            foreach (array_keys($needs) as $product_id) {
                $rows_by_product[$product_id] = pg_stock_rows($product_id);
            }
        }

        if (!isset($answers[$location_id])) {
            $answers[$location_id] = pg_stock_pickup_covers($needs, $rows_by_product, $location_id, pg_stock_default_location(),
                pg_stock_hold_held_for(array_keys($needs), $location_id, $order_id));
        }

        return $answers[$location_id];
    };
}

/**
 * The location a cart with no shipping method yet is counted at: its own
 * while that covers it, else the first pickup place that covers it alone,
 * else its own again (the cart check then cuts the lines). Locations are
 * never added up. Pure.
 *
 * @param int      $location_id the location the order would take its units from
 * @param array    $place_ids   the open pickup places (pg_stock_pickup_open_places())
 * @param callable $covers      function (int $location_id): bool
 * @return int
 */
function pg_stock_pickup_pick_place($location_id, array $place_ids, $covers)
{
    if ($covers((int) $location_id)) {
        return (int) $location_id;
    }

    foreach ($place_ids as $place_id) {
        if (((int) $place_id > 0) && $covers((int) $place_id)) {
            return (int) $place_id;
        }
    }

    return (int) $location_id;
}

/**
 * Whether a delivery may be offered: not when choosing it would move the
 * count from a place that covers the cart to a location that does not, since
 * the next cart check would cut the lines. Pure.
 *
 * @param int      $counted_id  the location the cart is counted at now
 * @param int      $delivery_id the location it would be counted at after the choice
 * @param callable $covers      function (int $location_id): bool
 * @return bool
 */
function pg_stock_pickup_delivery_fits($counted_id, $delivery_id, $covers)
{
    return ((int) $delivery_id === (int) $counted_id) || $covers((int) $delivery_id) || !$covers((int) $counted_id);
}

/**
 * The enabled locations a shopper can collect at now: those named by a
 * shipping method that is on, within its dates, offered today and open to
 * this visitor. The address is not known yet and is not asked about.
 *
 * @return int[]
 */
function pg_stock_pickup_open_places()
{
    $day_of_week = strtolower(date('l'));

    $named = db_values(
        "SELECT shipping_methods.stock_location_id
        FROM shipping_methods
        WHERE
            (shipping_methods.stock_location_id > 0)
            AND (shipping_methods.status = 'enabled')
            AND (shipping_methods.start_time <= NOW())
            AND (shipping_methods.end_time >= NOW())
            " . get_protected_shipping_method_filter() . "
            AND (shipping_methods.available_on_" . $day_of_week . " = '1')
            AND (
                (shipping_methods.available_on_" . $day_of_week . "_cutoff_time = '00:00:00')
                OR (shipping_methods.available_on_" . $day_of_week . "_cutoff_time > CURRENT_TIME())
            )
        ORDER BY shipping_methods.id");
    $locations = pg_stock_locations(true);
    $places = array();

    foreach (array_unique(array_map('intval', $named)) as $location_id) {
        if (pg_stock_pickup_location_of($location_id, $locations) !== null) {
            $places[] = $location_id;
        }
    }

    return $places;
}

/**
 * The next day a pickup is offered on, from now: its weekday is on, before
 * its cut-off when that is today, the place is not closed that day and the
 * method has not ended by then. Pure.
 *
 * @param array    $method shipping_methods row: available_on_<weekday>,
 *                         available_on_<weekday>_cutoff_time, end_time
 * @param string   $now    'Y-m-d H:i:s' in the site's time zone
 * @param string[] $closed 'Y-m-d' days the place is closed (excluded_transit_dates)
 * @return string 'Y-m-d', '' when the method is offered on no day to come
 */
function pg_stock_pickup_next_day(array $method, $now, array $closed = array())
{
    $names = array('sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday');
    $start = new DateTime(substr((string) $now, 0, 10));
    $end = (string) ($method['end_time'] ?? '');

    for ($ahead = 0; $ahead <= PG_STOCK_PICKUP_DAYS_AHEAD; $ahead++) {
        $day = $start->format('Y-m-d');
        $column = 'available_on_' . $names[(int) $start->format('w')];
        $cutoff = (string) ($method[$column . '_cutoff_time'] ?? '00:00:00');
        $start->modify('+1 day');

        if (($end !== '') && ($end < (($ahead === 0) ? (string) $now : $day . ' 00:00:00'))) {
            return '';
        }

        if (((string) ($method[$column] ?? '0') !== '1') || in_array($day, $closed, true)) {
            continue;
        }

        if (($ahead === 0) && ($cutoff !== '00:00:00') && ($cutoff <= substr((string) $now, 11, 8))) {
            continue;
        }

        return $day;
    }

    return '';
}

/**
 * Where and when a cart the checks are about to cut can be collected whole:
 * at the place of a pickup this visitor may choose, on within its dates, that
 * is only not offered at this hour or on this day. The earliest day of
 * several. Asked before the first line is cut.
 *
 * @param int $order_id
 * @return array empty when no such pickup covers the cart, else place (its
 *               name) and day ('Y-m-d')
 */
function pg_stock_pickup_later($order_id)
{
    $order_id = (int) $order_id;

    if (!pg_stock_has_locations() || !pg_stock_pickup_method_open($order_id)) {
        return array();
    }

    $methods = db_items(
        "SELECT shipping_methods.*, NOW() AS now_time
        FROM shipping_methods
        WHERE (shipping_methods.stock_location_id > 0)
            AND (shipping_methods.status = 'enabled')
            AND (shipping_methods.start_time <= NOW())
            AND (shipping_methods.end_time >= NOW())
            " . get_protected_shipping_method_filter() . "
        ORDER BY shipping_methods.id");
    $locations = $methods ? pg_stock_locations(true) : array();
    $covers = pg_stock_pickup_cart_covers($order_id);
    $best = array();

    foreach ($methods as $method) {
        $location = pg_stock_pickup_location_of($method['stock_location_id'], $locations);

        if (($location === null) || !$covers($location['id'])) {
            continue;
        }

        $day = pg_stock_pickup_next_day($method, $method['now_time'], (array) db_values(
            "SELECT date FROM excluded_transit_dates WHERE (shipping_method_id = '" . (int) $method['id'] . "') AND (date >= CURDATE())"));

        if (($day !== '') && (!$best || ($day < $best['day']))) {
            $best = array('place' => (string) $location['name'], 'day' => $day, 'today' => substr($method['now_time'], 0, 10));
        }
    }

    return $best;
}

/**
 * The day as the notice names it: its weekday within the coming week, else
 * the date as the site prints dates. Pure but for lang().
 *
 * @param string $day   'Y-m-d'
 * @param string $today 'Y-m-d'
 * @return string
 */
function pg_stock_pickup_day_text($day, $today)
{
    $ahead = (int) (new DateTime($today))->diff(new DateTime($day))->format('%r%a');

    if (($ahead < 1) || ($ahead > 6)) {
        return pg_preorder_date_text($day);
    }

    $names = array(lang('Sunday'), lang('Monday'), lang('Tuesday'), lang('Wednesday'), lang('Thursday'), lang('Friday'), lang('Saturday'));

    return $names[(int) (new DateTime($day))->format('w')];
}

/**
 * The notice of a cart line cut only because its pickup is not offered now:
 * it names the place and the day instead of calling the product unavailable.
 *
 * @param array  $later       pg_stock_pickup_later()
 * @param string $description the product, HTML
 * @param bool   $removed     the line was taken out, not shortened
 * @return string HTML, '' when the usual notice holds
 */
function pg_stock_pickup_later_notice(array $later, $description, $removed)
{
    if (!$later) {
        return '';
    }

    return lang(array(
        'string' => $removed
            ? 'We\'re sorry, {var:1} has been removed from your order. It can be collected at {var:2} from {var:3}.'
            : 'We\'re sorry, the quantity you entered for {var:1} has been reduced. The whole quantity can be collected at {var:2} from {var:3}.',
        'vars' => array($description, h($later['place']), h(pg_stock_pickup_day_text($later['day'], $later['today'])))));
}

/**
 * The location the cart check counts at (check_inventory() and
 * pg_bundle_check_inventory()): the order's own (pg_stock_order_location()),
 * except while the shipping is still open. A cart whose recipients have
 * chosen no method yet, and which the order's own location does not cover,
 * is counted at an open pickup place that covers it alone, so its lines wait
 * for the page where that pickup is chosen. Worked out afresh each time:
 * nothing is stored on the order, and completion and the stock holds never
 * read it. 0 without locations.
 *
 * @param int           $order_id
 * @param callable|null $covers   pg_stock_pickup_cart_covers(), when the caller has it
 * @return int
 */
function pg_stock_pickup_cart_location($order_id, $covers = null)
{
    $order_id = (int) $order_id;
    $location_id = pg_stock_order_location($order_id);

    if (($location_id <= 0) || !pg_stock_pickup_method_open($order_id)) {
        return $location_id;
    }

    $places = pg_stock_pickup_open_places();

    if (!$places) {
        return $location_id;
    }

    return pg_stock_pickup_pick_place($location_id, $places, $covers ? $covers : pg_stock_pickup_cart_covers($order_id));
}

/**
 * Whether the order still has its shipping method to choose: something is
 * sent to a recipient, no recipient names a method that exists, and none is
 * marked complete (one complete without a method lost it to a deletion, and
 * its order could be submitted without another choice). An order that took a
 * location already is not asked again.
 *
 * @param int $order_id
 * @return bool
 */
function pg_stock_pickup_method_open($order_id)
{
    $order_id = (int) $order_id;

    if ((int) db_value("SELECT stock_location_id FROM orders WHERE id = '" . $order_id . "'") > 0) {
        return false;
    }

    $chosen = (int) db_value(
        "SELECT COUNT(*)
        FROM ship_tos
        LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
        WHERE (ship_tos.order_id = '" . $order_id . "') AND ((shipping_methods.id IS NOT NULL) OR (ship_tos.complete = '1'))");

    return ($chosen === 0)
        && ((int) db_value("SELECT COUNT(*) FROM ship_tos WHERE (ship_tos.order_id = '" . $order_id . "')" . pg_ship_to_active_sql()) > 0);
}

/**
 * The location the order would take its units from if a recipient chose a
 * delivery: pg_stock_order_location() read with that recipient's own pickup,
 * if any, left out.
 *
 * @param int $order_id
 * @param int $ship_to_id
 * @return int
 */
function pg_stock_pickup_delivery_location($order_id, $ship_to_id)
{
    $method_location_ids = db_values(
        "SELECT shipping_methods.stock_location_id
        FROM ship_tos
        INNER JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
        WHERE (ship_tos.order_id = '" . (int) $order_id . "') AND (ship_tos.id != '" . (int) $ship_to_id . "')
        ORDER BY ship_tos.id");

    return pg_stock_pick_order_location(pg_stock_locations(true),
        (int) db_value("SELECT stock_location_id FROM orders WHERE id = '" . (int) $order_id . "'"), $method_location_ids);
}

/**
 * The methods of a list that may be offered, keys kept: every pickup whose
 * own place is enabled and covers the cart alone, so all of them when
 * several do, and the deliveries when they fit. Pure.
 *
 * @param array    $method_ids
 * @param array    $method_locations method id => the location it names (pg_stock_pickup_method_locations())
 * @param array    $locations        rows with id, enabled (pg_stock_locations())
 * @param callable $covers           function (int $location_id): bool
 * @param callable $delivery_fits    function (): bool, asked once and only for a list with a delivery
 * @return array
 */
function pg_stock_pickup_methods_offered(array $method_ids, array $method_locations, array $locations, $covers, $delivery_fits)
{
    $deliveries = null;

    foreach ($method_ids as $key => $method_id) {
        $location_id = $method_locations[(int) $method_id] ?? 0;

        if ($location_id) {
            $offered = (pg_stock_pickup_location_of($location_id, $locations) !== null) && $covers($location_id);
        } else {
            if ($deliveries === null) {
                $deliveries = $delivery_fits();
            }

            $offered = $deliveries;
        }

        if (!$offered) {
            unset($method_ids[$key]);
        }
    }

    return $method_ids;
}

/**
 * The shipping methods the checkout may offer a recipient, without the
 * pickup methods whose location is off or does not hold every unit of the
 * cart, and without the deliveries when only a pickup place covers it
 * (pg_stock_pickup_delivery_fits()). Keys are kept. Without locations the
 * list comes back unchanged.
 *
 * @param array $method_ids
 * @param int   $order_id
 * @param int   $ship_to_id the recipient choosing
 * @return array
 */
function pg_stock_pickup_methods_filter(array $method_ids, $order_id, $ship_to_id = 0)
{
    if (!$method_ids || !pg_stock_has_locations()) {
        return $method_ids;
    }

    $order_id = (int) $order_id;
    $covers = pg_stock_pickup_cart_covers($order_id);

    return pg_stock_pickup_methods_offered($method_ids, pg_stock_pickup_method_locations($method_ids), pg_stock_locations(true), $covers,
        function () use ($order_id, $ship_to_id, $covers) {
            return pg_stock_pickup_delivery_fits(pg_stock_pickup_cart_location($order_id, $covers),
                pg_stock_pickup_delivery_location($order_id, $ship_to_id), $covers);
        });
}

/**
 * A shipping method's description with its pickup place, for the checkout,
 * the receipt and the order screen, in the language of the page.
 *
 * @param int    $method_id
 * @param string $description
 * @param bool   $html
 * @param bool   $enabled_only false for a placed order: its place is named
 *                             also when the location was turned off since
 * @return string
 */
function pg_stock_pickup_describe($method_id, $description, $html = false, $enabled_only = true)
{
    // On its own here: with the place after it, the pass over the finished
    // page no longer finds the description as one text.
    $description = pg_tr_data_text((string) $description, (strpos((string) $description, '<') === false) ? 'text' : 'inline');
    $location = pg_stock_pickup_location($method_id, $enabled_only);

    return pg_stock_pickup_description($description, $location ? pg_stock_pickup_place($location) : '', $html);
}

/**
 * The ^^pickup_place^^ mail-merge field of the given addresses: each pickup
 * place once, "; " between them, empty when none is a pickup.
 *
 * @param int[] $ship_to_ids
 * @return array list of name, data
 */
function pg_stock_pickup_mail_fields($ship_to_ids)
{
    $places = array();
    $ids = array_filter(array_unique(array_map('intval', (array) $ship_to_ids)));

    if ($ids && pg_stock_has_locations()) {
        foreach (db_values("SELECT shipping_method_id FROM ship_tos WHERE id IN (" . implode(',', $ids) . ") ORDER BY id") as $method_id) {
            // A placed order is collected where it was ordered, also when
            // that location was turned off since.
            $location = pg_stock_pickup_location($method_id, false);

            if ($location) {
                $places[] = pg_stock_pickup_place($location);
            }
        }
    }

    return array(array('name' => 'pickup_place', 'data' => implode('; ', array_unique($places))));
}

/**
 * The location options of the shipping method form: "none" first, then
 * every location (a disabled one marked), the stored one selected. One
 * closed to sale is offered only where it is the stored one, and marked.
 *
 * @param array $locations pg_stock_locations()
 * @param int   $selected
 * @return string HTML
 */
function pg_stock_pickup_location_options(array $locations, $selected)
{
    $selected = (int) $selected;
    $output = '<option value="0">' . h(lang('No pickup (ship to the address)')) . '</option>';

    foreach ($locations as $location) {
        $id = (int) $location['id'];

        if (($id !== $selected) && pg_stock_location_is_closed($location)) {
            continue;
        }

        $output .= '<option value="' . $id . '"' . (($id === $selected) ? ' selected' : '') . '>' . h(pg_stock_location_label($location)) . '</option>';
    }

    return $output;
}

/**
 * Why a location cannot be a method's pickup place, '' when it can: it is
 * closed to sale, so the checkout would never offer the method. Plain text.
 *
 * @param mixed $location_id the posted or stored location
 * @param array $locations   pg_stock_locations()
 * @return string
 */
function pg_stock_pickup_closed_text($location_id, array $locations)
{
    foreach ($locations as $location) {
        if (is_scalar($location_id) && ((int) $location['id'] === (int) $location_id) && pg_stock_location_is_closed($location)) {
            return lang(array('string' => '{var:1} is closed to sale, so customers cannot pick up orders there and the checkout does not offer this method. Choose another location.', 'vars' => array((string) $location['name'])));
        }
    }

    return '';
}

/**
 * The pickup columns of a shipping method save: the posted location when it
 * is one, and with it no rate and any address type, so the method is never
 * charged or hidden by the address. Empty when the site has no locations
 * (the column is left as it is).
 *
 * @param array $post
 * @param array $locations pg_stock_locations()
 * @return array column => value
 */
function pg_stock_pickup_columns(array $post, array $locations)
{
    if (!$locations) {
        return array();
    }

    $posted = $post['stock_location_id'] ?? 0;
    $location_id = is_scalar($posted) ? (int) $posted : 0;
    $known = false;

    foreach ($locations as $location) {
        if ((int) $location['id'] === $location_id) {
            $known = true;
        }
    }

    if (!$known) {
        return array('stock_location_id' => '0');
    }

    $columns = array(
        'stock_location_id' => (string) $location_id,
        'service' => '',
        'realtime_rate' => '0',
        'base_rate' => '0',
        'variable_base_rate' => '0',
        'street_address' => '1',
        'po_box' => '1',
    );

    for ($number = 2; $number <= 4; $number++) {
        $columns['base_rate_' . $number] = '0';
        $columns['base_rate_' . $number . '_subtotal'] = '0';
    }

    foreach (array('primary_weight_rate', 'secondary_weight_rate', 'item_rate') as $rate) {
        $columns[$rate] = '0';
        $columns[$rate . '_first_item_excluded'] = '';
    }

    return $columns;
}
