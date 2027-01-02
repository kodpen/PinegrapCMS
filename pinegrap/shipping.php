<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Various functions related to shipping

/**
 * update_shipping_cost_for_ship_to() for the recipients whose lines a save
 * changed, each once after its last line is written: the cost is of all a
 * recipient holds, and asking a carrier once a line made the visitor wait. A
 * recipient that has gone meanwhile, or has no address and method yet, is
 * left alone.
 *
 * @param array $ship_to_ids
 */
function pg_shipping_costs_update($ship_to_ids) {

    $ids = array_filter(array_unique(array_map('intval', $ship_to_ids)));

    if (!$ids) {
        return;
    }

    foreach (db_values("SELECT id FROM ship_tos WHERE (id IN (" . implode(',', $ids) . ")) AND (complete = 1) ORDER BY id") as $ship_to_id) {
        update_shipping_cost_for_ship_to($ship_to_id);
    }
}

function update_shipping_cost_for_ship_to($ship_to_id) {

    // get info for this ship to
    $query =
        "SELECT
            ship_tos.state,
            ship_tos.zip_code,
            ship_tos.country,
            ship_tos.city,
            ship_tos.shipping_method_id,
            shipping_methods.service as shipping_method_service,
            shipping_methods.realtime_rate as shipping_method_realtime_rate" . pg_shipping_label_rate_select('shipping_methods', 'shipping_method_') . ",
            shipping_methods.base_rate as shipping_method_base_rate,
            shipping_methods.variable_base_rate AS shipping_method_variable_base_rate,
            shipping_methods.base_rate_2 AS shipping_method_base_rate_2,
            shipping_methods.base_rate_2_subtotal AS shipping_method_base_rate_2_subtotal,
            shipping_methods.base_rate_3 AS shipping_method_base_rate_3,
            shipping_methods.base_rate_3_subtotal AS shipping_method_base_rate_3_subtotal,
            shipping_methods.base_rate_4 AS shipping_method_base_rate_4,
            shipping_methods.base_rate_4_subtotal AS shipping_method_base_rate_4_subtotal,
            shipping_methods.primary_weight_rate AS shipping_method_primary_weight_rate,
            shipping_methods.primary_weight_rate_first_item_excluded AS shipping_method_primary_weight_rate_first_item_excluded,
            shipping_methods.secondary_weight_rate AS shipping_method_secondary_weight_rate,
            shipping_methods.secondary_weight_rate_first_item_excluded AS shipping_method_secondary_weight_rate_first_item_excluded,
            shipping_methods.item_rate AS shipping_method_item_rate,
            shipping_methods.item_rate_first_item_excluded AS shipping_method_item_rate_first_item_excluded,
            zones.base_rate as zone_base_rate,
            zones.primary_weight_rate AS zone_primary_weight_rate,
            zones.secondary_weight_rate AS zone_secondary_weight_rate,
            zones.item_rate AS zone_item_rate
        FROM ship_tos
        LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
        LEFT JOIN zones ON ship_tos.zone_id = zones.id
        WHERE ship_tos.id = ?";
    $result = db_q($query, array((string) $ship_to_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $state = $row['state'];
    $zip_code = $row['zip_code'];
    $shipping_method_id = $row['shipping_method_id'];
    $shipping_method_service = $row['shipping_method_service'];
    $shipping_method_realtime_rate = $row['shipping_method_realtime_rate'];
    $shipping_method_label_driver = $row['shipping_method_label_driver'];
    $shipping_method_label_service = $row['shipping_method_label_service'];
    $country = $row['country'];
    $city = $row['city'];
    $shipping_method_base_rate = $row['shipping_method_base_rate'];
    $shipping_method_variable_base_rate = $row['shipping_method_variable_base_rate'];
    $shipping_method_base_rate_2 = $row['shipping_method_base_rate_2'];
    $shipping_method_base_rate_2_subtotal = $row['shipping_method_base_rate_2_subtotal'];
    $shipping_method_base_rate_3 = $row['shipping_method_base_rate_3'];
    $shipping_method_base_rate_3_subtotal = $row['shipping_method_base_rate_3_subtotal'];
    $shipping_method_base_rate_4 = $row['shipping_method_base_rate_4'];
    $shipping_method_base_rate_4_subtotal = $row['shipping_method_base_rate_4_subtotal'];
    $shipping_method_primary_weight_rate = $row['shipping_method_primary_weight_rate'];
    $shipping_method_primary_weight_rate_first_item_excluded = $row['shipping_method_primary_weight_rate_first_item_excluded'];
    $shipping_method_secondary_weight_rate = $row['shipping_method_secondary_weight_rate'];
    $shipping_method_secondary_weight_rate_first_item_excluded = $row['shipping_method_secondary_weight_rate_first_item_excluded'];
    $shipping_method_item_rate = $row['shipping_method_item_rate'];
    $shipping_method_item_rate_first_item_excluded = $row['shipping_method_item_rate_first_item_excluded'];
    $zone_base_rate = $row['zone_base_rate'];
    $zone_primary_weight_rate = $row['zone_primary_weight_rate'];
    $zone_secondary_weight_rate = $row['zone_secondary_weight_rate'];
    $zone_item_rate = $row['zone_item_rate'];

    // A pickup at a location is free: it takes no zone rate and no extra
    // shipping cost (the zone still decides where it is offered).
    $pickup_locations = pg_stock_pickup_method_locations(array($shipping_method_id));
    list($zone_base_rate, $zone_primary_weight_rate, $zone_secondary_weight_rate, $zone_item_rate) = pg_stock_pickup_charged_rates(
        array($zone_base_rate, $zone_primary_weight_rate, $zone_secondary_weight_rate, $zone_item_rate),
        $pickup_locations[(int) $shipping_method_id] ?? 0);

    // A recipient with no line left in the cart (every line saved for later)
    // ships nothing, so it carries no base rate into the order's total. Only
    // a count of 0 empties the cost: a failed query is no empty cart.
    $active_lines = db_value(
        "SELECT COUNT(*)
        FROM order_items
        WHERE (ship_to_id = '" . e($ship_to_id) . "')" . pg_order_item_active_sql());

    if ((string) $active_lines === '0') {
        db("
            UPDATE ship_tos
            SET
                shipping_cost = '0',
                original_shipping_cost = '0',
                offer_id = '0'
            WHERE id = '" . e($ship_to_id) . "'");
        return;
    }

    // Get all order items for this ship to that do not have free shipping enabled
    // in order to calculate costs for each item.
    $order_items = db_items(
        "SELECT
            order_items.id,
            order_items.quantity,
            products.name,
            products.weight,
            products.primary_weight_points,
            products.secondary_weight_points,
            products.length,
            products.width,
            products.height,
            products.container_required,
            products.extra_shipping_cost
         FROM order_items
         LEFT JOIN products ON products.id = order_items.product_id
         WHERE
            (order_items.ship_to_id = '" . escape($ship_to_id) . "')" . pg_order_item_active_sql() . "
            AND (products.free_shipping = '0')
         ORDER BY order_items.id ASC");

    $shipping_cost = 0;

    $realtime_rate = get_shipping_realtime_rate(array(
        'ship_to_id' => $ship_to_id,
        'service' => $shipping_method_service,
        'realtime_rate' => $shipping_method_realtime_rate,
        'label_driver' => $shipping_method_label_driver,
        'label_service' => $shipping_method_label_service,
        'state' => $state,
        'zip_code' => $zip_code,
        'country' => $country,
        'city' => $city,
        'items' => $order_items));

    // If there was an error getting the realtime rate, then this shipping method is not valid for
    // the recipient, so mark recipient incomplete, so customer will be forced to choose a different
    // shipping method.
    if ($realtime_rate === false) {
        db("UPDATE ship_tos SET complete = '0' WHERE id = '" . e($ship_to_id) . "'");
        return;
    }

    $shipping_cost += $realtime_rate;

    $shipping_cost += get_shipping_method_base_rate(array(
        'base_rate' => $shipping_method_base_rate,
        'variable_base_rate' => $shipping_method_variable_base_rate,
        'base_rate_2' => $shipping_method_base_rate_2,
        'base_rate_2_subtotal' => $shipping_method_base_rate_2_subtotal,
        'base_rate_3' => $shipping_method_base_rate_3,
        'base_rate_3_subtotal' => $shipping_method_base_rate_3_subtotal,
        'base_rate_4' => $shipping_method_base_rate_4,
        'base_rate_4_subtotal' => $shipping_method_base_rate_4_subtotal,
        'ship_to_id' => $ship_to_id));

    $shipping_cost += $zone_base_rate;

    // Loop through all items in cart for this recipient in order
    // to calculate shipping cost for each item.
    foreach ($order_items as $key => $order_item) {
        $shipping_method_primary_weight_rate_quantity = $order_item['quantity'];
        $shipping_method_secondary_weight_rate_quantity = $order_item['quantity'];
        $shipping_method_item_rate_quantity = $order_item['quantity'];

        // If this is the first order item then check if we need to reduce the quantity
        // in order to exclude the first item from shipping charges.
        if ($key == 0) {
            // If the first item should be excluded for the primary weight calculation
            // for the shipping method, then reduce the quantity by one.
            if ($shipping_method_primary_weight_rate_first_item_excluded == 1) {
                $shipping_method_primary_weight_rate_quantity--;
            }

            // If the first item should be excluded for the secondary weight calculation
            // for the shipping method, then reduce the quantity by one.
            if ($shipping_method_secondary_weight_rate_first_item_excluded == 1) {
                $shipping_method_secondary_weight_rate_quantity--;
            }

            // If the first item should be excluded for the item calculation
            // for the shipping method, then reduce the quantity by one.
            if ($shipping_method_item_rate_first_item_excluded == 1) {
                $shipping_method_item_rate_quantity--;
            }
        }

        $shipping_method_cost = ($order_item['primary_weight_points'] * $shipping_method_primary_weight_rate * $shipping_method_primary_weight_rate_quantity) + ($order_item['secondary_weight_points'] * $shipping_method_secondary_weight_rate * $shipping_method_secondary_weight_rate_quantity) + ($shipping_method_item_rate * $shipping_method_item_rate_quantity);
        $zone_cost = ($order_item['primary_weight_points'] * $zone_primary_weight_rate * $order_item['quantity']) + ($order_item['secondary_weight_points'] * $zone_secondary_weight_rate * $order_item['quantity']) + ($zone_item_rate * $order_item['quantity']);
        $extra_shipping_cost = $order_item['extra_shipping_cost'] * $order_item['quantity'];
        list($extra_shipping_cost) = pg_stock_pickup_charged_rates(array($extra_shipping_cost), $pickup_locations[(int) $shipping_method_id] ?? 0);
        $shipping_cost_for_item = $shipping_method_cost + $zone_cost + $extra_shipping_cost;
        $shipping_cost = $shipping_cost + $shipping_cost_for_item;
        
        db("UPDATE order_items SET shipping = '" . round(pg_market_cart_amount($shipping_cost_for_item) / $order_item['quantity']) . "' WHERE id = '" . $order_item['id'] . "'");
    }
    
    // Check for a shipping discount from an offer.  We go ahead and do this now, instead of waiting
    // for a feature to run apply_offers_to_cart(), because there are times, like when a customer
    // completes shipping fields on an express order page and clicks purchase now, where we do not
    // run apply_offers_to_cart().

    // The rates are in base; the cart's shipping is in its currency.
    $shipping_cost = pg_market_cart_amount($shipping_cost);
    $original_shipping_cost = 0;

    $offer = get_best_shipping_discount_offer($ship_to_id, $shipping_method_id);
    
    // If a shipping discount offer was found, then discount shipping.
    if ($offer) {

        // Remember the original shipping cost, before it is updated.
        $original_shipping_cost = $shipping_cost;
        
        // Update shipping cost to contain discount.
        $shipping_cost = pg_market_cart_round(pg_percent_off($shipping_cost, $offer['discount_shipping_percentage']));
    }
    
    // Update shipping cost for recipient.
    db("
        UPDATE ship_tos
        SET
            shipping_cost = '$shipping_cost',
            original_shipping_cost = '$original_shipping_cost',
            offer_id = '" . (int) ($offer['id'] ?? 0) . "'
        WHERE id = '" . e($ship_to_id) . "'");
}

function get_delivery_date($properties) {

    $ship_to_id = is_scalar($properties['ship_to_id'] ?? '') ? ($properties['ship_to_id'] ?? '') : '';
    // The public API passes its request body here as it came: a method sent
    // as one value is no method (reading its id threw a TypeError, a 500),
    // and a value sent as a list is no zip code or country (trim() threw).
    $shipping_method = (is_array($properties['shipping_method'] ?? null) && is_scalar($properties['shipping_method']['id'] ?? '')) ? $properties['shipping_method'] : array();
    $zip_code = is_scalar($properties['zip_code'] ?? '') ? trim((string) ($properties['zip_code'] ?? '')) : '';
    $country = is_scalar($properties['country'] ?? '') ? (string) ($properties['country'] ?? '') : '';

    // Allows us to specify that we only want an exact delivery date from a carrier and don't want
    // to calculate a general delivery date from liveSite, if there is an issue with carrier.
    // This is used on express order to show delivery date, because we only want to show an exact
    // delivery date.
    $only_from_carrier = $properties['only_from_carrier'] ?? false;

    // Allows you to set that you also want a formatted date returned (e.g. "Mon Jul 1 2017" and not
    // just "2017-07-01").
    $formatted = $properties['formatted'] ?? false;

    // If there is not shipping method info, then get info.
    if (!isset($shipping_method['service'])) {

        $shipping_method = db_item(
            "SELECT
                id,
                service,
                handle_days,
                handle_mon,
                handle_tue,
                handle_wed,
                handle_thu,
                handle_fri,
                handle_sat,
                handle_sun,
                ship_mon,
                ship_tue,
                ship_wed,
                ship_thu,
                ship_fri,
                ship_sat,
                ship_sun,
                end_of_day,
                base_transit_days,
                adjust_transit,
                transit_on_sunday,
                transit_on_saturday
            FROM shipping_methods
            WHERE id = '" . e($shipping_method['id'] ?? '') . "'");

        if (!$shipping_method) {
            return array(
                'status' => 'error',
                'delivery_date' => '',
                'message' => 'Sorry, the shipping method could not be found.');
        }
    }

    $service = $shipping_method['service'];

    // Get largest preparation time by looking at all products for this recipient.
    $preparation_time = db(
        "SELECT MAX(products.preparation_time)
        FROM order_items
        LEFT JOIN products on products.id = order_items.product_id
        WHERE ship_to_id = '" . e($ship_to_id) . "'" . pg_order_item_active_sql());

    $excluded_transit_dates = db_values(
        "SELECT date FROM excluded_transit_dates
        WHERE shipping_method_id = '" . e($shipping_method['id']) . "'");

    $response = get_ship_date(array(
        'preparation_time' => $preparation_time,
        'shipping_method' => $shipping_method,
        'excluded_transit_dates' => $excluded_transit_dates,
        // A pre-order is handled once its goods are there.
        'from' => pg_preorder_address_days($ship_to_id)['last']
    ));

    // A ship date error carries no delivery date; every caller reads one.
    if ($response['status'] == 'error') {
        return $response + array('delivery_date' => '');
    }

    $ship_date = $response['ship_date'];

    // Get the carrier from the first part of the service name.
    $carrier = strtok($service, '_');

    // If we support real-time delivery date for the carrier, then get real-time delivery date.
    if (
        ($carrier == 'usps' and ($country == 'US' or $country == 'USA'))
        or (FEDEX and $carrier == 'fedex')
    ) {

        // If the country is US, then check zip code and truncate to 5 characters.
        if ($country == 'US' or $country == 'USA') {

            // If the zip is less then 5 characters, then we know it is invalid, so return error.
            // This helps us avoid sending invalid queries to the carriers.
            if (mb_strlen($zip_code) < 5) {
                return array(
                    'status' => 'error',
                    'delivery_date' => '',
                    'message' => 'Sorry, the zip code is invalid. It has less than 5 characters.');
            }

            // Just get the first 5 digits of the zip code. The +4 part probably does not make a
            // difference for the delivery date and it would make the caching less efficient.
            $zip_code = mb_substr($zip_code, 0, 5);
        }

        // Prepare timestamp so we only get cached delivery date that is recent.
        $day_ago_timestamp = time() - 86400;

        // Get a random number between 1 and 100 in order to determine if we should delete old
        // delivery dates from the db cache table.  There is a 1 in 100 chance that we will delete
        // old delivery dates each time we request a delivery date for a recipient.  Old is
        // considered more than a day old.

        $random_number = rand(1, 100);
        
        if ($random_number == 1) {
            db("DELETE FROM shipping_delivery_dates WHERE timestamp < '$day_ago_timestamp'");
        }

        // Check cache table first for a delivery date.
        $delivery_date = db(
            "SELECT delivery_date
            FROM shipping_delivery_dates
            WHERE
                (service = '" . e($service) . "')
                AND (zip_code = '" . e($zip_code) . "')
                AND (ship_date = '" . e($ship_date) . "')
                AND (timestamp > '$day_ago_timestamp')");

        // If we found a delivery date from the cache table, then return it.
        if ($delivery_date) {

            $delivery_date_info = '';

            if ($formatted) {
                $delivery_date_info =
                    get_absolute_time(array(
                        'timestamp' => strtotime($delivery_date),
                        'type' => 'date',
                        'year' => false));
            }

            return array(
                'status' => 'success',
                'delivery_date' => $delivery_date,
                'delivery_date_info' => $delivery_date_info,
                'from_carrier' => true);
        }

        // Get the real-time delivery date differently based on the carrier.
        switch ($carrier) {

            case 'usps':
                
                $response = get_usps_delivery_date(array(
                    'service' => $service,
                    'ship_date' => $ship_date,
                    'zip_code' => $zip_code
                ));

                break;
            
            case 'fedex':
                
                // Get heaviest item for this recipient so we can pass that to FedEx for the weight.
                // FedEx requires the weight because we use a rate request, but we don't believe the
                // weight will actually affect the delivery date, so we are not going to bother
                // to package all the items and use containers and make a request for every package.

                $weight = db(
                    "SELECT MAX(products.weight)
                    FROM order_items
                    LEFT JOIN products on products.id = order_items.product_id
                    WHERE ship_to_id = '" . e($ship_to_id) . "'" . pg_order_item_active_sql());

                $response = get_fedex_delivery_date(array(
                    'service' => $service,
                    'ship_date' => $ship_date,
                    'zip_code' => $zip_code,
                    'country' => $country,
                    'weight' => $weight
                ));

                break;
        }

        if ($response['status'] == 'success') {

            $delivery_date_info = '';

            if ($formatted) {
                $delivery_date_info =
                    get_absolute_time(array(
                        'timestamp' => strtotime($response['delivery_date']),
                        'type' => 'date',
                        'year' => false));
            }

            return array(
                'status' => 'success',
                'delivery_date' => $response['delivery_date'],
                'delivery_date_info' => $delivery_date_info,
                'from_carrier' => true);
        }
    }

    // If the request specified that we should only get a delivery date from carrier, then return
    // error now before bothering to calculate delivery date.
    if ($only_from_carrier) {
        return array(
            'status' => 'error',
            'delivery_date' => '',
            'message' => 'Sorry, the delivery date could not be found from the carrier, and the request specified that we should not manually calculate a general delivery date.');
    }

    // If we have gotten here then that means we were not able to get a delivery date from a
    // carrier, so we need to calculate the delivery date ourself.

    $transit_days = $shipping_method['base_transit_days'];
    
    // If adjust transit is on for this shipping method, get transit adjustment days for country
    if ($shipping_method['adjust_transit']) {
        // The first country with the code, as checkout matches it: db()
        // answered an array when two countries shared a code, and adding it
        // to the days was a TypeError.
        $transit_result = db_q("SELECT transit_adjustment_days FROM countries WHERE code = ? ORDER BY id LIMIT 1", array((string) $country));
        $transit_row = $transit_result ? mysqli_fetch_row($transit_result) : null;
        $transit_adjustment_days = $transit_row ? (int) $transit_row[0] : 0;

        if ($transit_adjustment_days > 0) {
            $transit_days += $transit_adjustment_days;
        }
    }

    // If we have not already gotten excluded transit dates above, then get them now.
    if (!isset($excluded_transit_dates)) {
        $excluded_transit_dates = db_values(
            "SELECT date FROM excluded_transit_dates
            WHERE shipping_method_id = '" . e($shipping_method['id']) . "'");
    }

    $delivery_date = calculate_delivery_date(array(
        'ship_date' => $ship_date,
        'transit_days' => $transit_days,
        'transit_on_sunday' => $shipping_method['transit_on_sunday'],
        'transit_on_saturday' => $shipping_method['transit_on_saturday'],
        'excluded_transit_dates' => $excluded_transit_dates));
    
    if (!$delivery_date) {
        return array(
            'status' => 'error',
            'delivery_date' => '',
            'message' => 'Sorry, the delivery date could not be found.');
    }

    // If we have gotten here then we found a delivery date, so return it.

    $delivery_date_info = '';

    if ($formatted) {
        $delivery_date_info =
            get_absolute_time(array(
                'timestamp' => strtotime($delivery_date),
                'type' => 'date',
                'year' => false));
    }

    return array(
        'status' => 'success',
        'delivery_date' => $delivery_date,
        'delivery_date_info' => $delivery_date_info,
        'from_carrier' => false);
}

function get_usps_delivery_date($properties) {

    $service = $properties['service'];
    $ship_date = $properties['ship_date'];

    // Only the first 5 digits, because USPS refuses the +4.
    $zip_code = pg_usps_zip($properties['zip_code']);

    // USPS's Service Standards API signs in with the consumer key and secret
    // of an application from the USPS Developer Portal
    // (includes/fn/carrier_api.php). The user ID of the retired Web Tools
    // stays in the config table, unread.
    if (!pg_carrier_api_ready('usps')) {

        $message = pg_log_lang(array('string' => 'This website cannot get delivery dates from USPS, because no USPS consumer key and consumer secret are set in Connections.'));

        log_activity($message);

        return array(
            'status' => 'error',
            'message' => $message);
    }

    // Without a place the parcel is sent from there is nothing to ask; the
    // Site Log and the Shipping card tell the owner.
    $origin = pg_carrier_origin_ask('usps');

    if ($origin === null) {
        return array(
            'status' => 'error',
            'message' => pg_carrier_origin_line('usps', pg_carrier_origin('usps')['missing']));
    }

    $mail_class = pg_usps_mail_class($service);

    // One mail class per request: the API answers for the class it is asked
    // about, so only this service's date is cached.
    $path = pg_usps_delivery_path($origin['zip_code'], $zip_code, $ship_date, $mail_class);

    $response = pg_carrier_api_call('usps', 'GET', $path, null);

    if ($response['error'] !== '') {

        $message = pg_log_lang(array(
            'string' => 'An error occurred while trying to get a delivery date from USPS: {var:1} Request: {var:2}',
            'vars' => array($response['error'], $path)));

        log_activity($message);

        return array(
            'status' => 'error',
            'message' => $message);
    }

    $delivery_date = pg_usps_delivery_parse($response['data'], $mail_class);

    // If USPS did not return a delivery date for the service, then log and return error.
    if ($delivery_date === '') {

        $message = pg_log_lang(array('string' => 'Could not get a delivery date for {var:1}, because USPS did not return info for that service, for an unknown reason. This likely means that the carrier does not offer that service for the zip code ({var:2}). Request: {var:3} Response: {var:4}', 'vars' => array(get_shipping_service_name($service), $zip_code, $path, $response['body'])));

        log_activity($message);

        return array(
            'status' => 'error',
            'message' => $message);
    }

    // Delete any old delivery date in db cache table that might exist.
    db(
        "DELETE FROM shipping_delivery_dates
        WHERE
            (service = '" . e($service) . "')
            AND (zip_code = '" . e($zip_code) . "')
            AND (ship_date = '" . e($ship_date) . "')");

    // Insert new delivery date into db cache table.
    db(
        "INSERT INTO shipping_delivery_dates (
            service,
            zip_code,
            ship_date,
            delivery_date,
            timestamp)
        VALUES (
            '" . e($service) . "',
            '" . e($zip_code) . "',
            '" . e($ship_date) . "',
            '" . e($delivery_date) . "',
            UNIX_TIMESTAMP())");

    return array(
        'status' => 'success',
        'delivery_date' => $delivery_date);
}

function get_fedex_delivery_date($properties) {

    $service = $properties['service'];
    $ship_date = $properties['ship_date'];
    $zip_code = trim($properties['zip_code']);
    $country = $properties['country'];
    $weight = $properties['weight'];

    if (!FEDEX) {
        $message = pg_log_lang(array('string' => 'This website cannot communicate with FedEx to get delivery date, because FedEx is disabled in the site settings.'));

        log_activity($message);

        return array(
            'status' => 'error',
            'message' => $message);
    }

    // FedEx's Rate API signs in with the API key and secret key of a project
    // from the FedEx Developer Portal (includes/fn/carrier_api.php). The key,
    // password and meter number of the retired SOAP web services stay in the
    // config table, unread.
    $fedex_account = trim((string) db_value("SELECT fedex_account FROM config"));

    if (!pg_carrier_api_ready('fedex') or ($fedex_account === '')) {
        $message = pg_log_lang(array('string' => 'This website cannot get delivery dates from FedEx, because a FedEx API key, secret key or account number is missing from Connections.'));

        log_activity($message);

        return array(
            'status' => 'error',
            'message' => $message);
    }

    // Without a place the parcel is sent from there is nothing to ask; the
    // Site Log and the Shipping card tell the owner.
    $origin = pg_carrier_origin_ask('fedex');

    if ($origin === null) {
        return array(
            'status' => 'error',
            'message' => pg_carrier_origin_line('fedex', pg_carrier_origin('fedex')['missing']));
    }

    // If the country is US, then just get the first 5 digits of the zip code. The +4 part
    // probably does not make a difference for the delivery date and it would make the caching
    // less efficient.
    if ($country == 'US' or $country == 'USA') {
        $zip_code = mb_substr($zip_code, 0, 5);
    }

    // Every service is asked for at once, so the delivery dates of the other
    // services land in the cache table from the same answer.
    $request = pg_fedex_rate_request(
        $origin,
        array('zip_code' => $zip_code, 'country' => $country),
        $ship_date,
        $weight,
        $fedex_account);

    $response = pg_carrier_api_call('fedex', 'POST', '/rate/v1/rates/quotes', $request, array('X-locale: en_US'));

    if ($response['error'] !== '') {

        $message = pg_log_lang(array(
            'string' => 'An error occurred while trying to get a delivery date from FedEx: {var:1} Request: {var:2}',
            'vars' => array($response['error'], json_encode($request))));

        log_activity($message);

        return array(
            'status' => 'error',
            'message' => $message);
    }

    $dates = pg_fedex_delivery_parse($response['data']);

    // If the response is not what we expect, then log and return error.
    if (!$dates) {

        $message = pg_log_lang(array(
            'string' => 'FedEx answered without delivery dates: {var:1} Request: {var:2}',
            'vars' => array($response['body'], json_encode($request))));

        log_activity($message);

        return array(
            'status' => 'error',
            'message' => $message);
    }

    // Get all FedEx services from enabled shipping methods, so we know which services we need
    // to deal with.
    $enabled_services = db_values(
        "SELECT DISTINCT(service)
        FROM shipping_methods
        WHERE
            (SUBSTRING(service, 1, 5) = 'fedex')
            AND (status = 'enabled')
            AND (start_time <= NOW())
            AND (end_time >= NOW())");

    // Prepare variable we will use to keep track of the delivery date for the service that this
    // request was originally made for.
    $service_delivery_date = '';

    foreach ($dates as $service_value => $date) {

        // If no enabled shipping methods use this service, then skip to next service.
        if (!in_array($service_value, $enabled_services)) {
            continue;
        }

        $delivery_date = $date['date'];

        // FedEx Ground's date is counted from its transit time with the
        // method's own weekend and excluded dates, as it always was; FedEx's
        // own date is the fallback.
        if (($service_value == 'fedex_ground') and $date['transit_days']) {

            // Get info for the FedEx Ground shipping method, so we know about transit on weekend
            // and excluded dates.  There could be multiple methods, but we will just get info
            // for first method we find, which should be good enough.
            $shipping_method = db_item(
                "SELECT
                    id,
                    transit_on_sunday,
                    transit_on_saturday
                FROM shipping_methods
                WHERE
                    (service = 'fedex_ground')
                    AND (status = 'enabled')
                    AND (start_time <= NOW())
                    AND (end_time >= NOW())
                LIMIT 1");

            if ($shipping_method) {

                $excluded_transit_dates = db_values(
                    "SELECT date FROM excluded_transit_dates
                    WHERE shipping_method_id = '" . e($shipping_method['id']) . "'");

                $delivery_date = calculate_delivery_date(array(
                    'ship_date' => $ship_date,
                    'transit_days' => $date['transit_days'],
                    'transit_on_sunday' => $shipping_method['transit_on_sunday'],
                    'transit_on_saturday' => $shipping_method['transit_on_saturday'],
                    'excluded_transit_dates' => $excluded_transit_dates));
            }
        }

        // If a delivery date was not found, then skip to next service.
        if (!$delivery_date) {
            continue;
        }

        // Delete any old delivery date in db cache table that might exist.
        db(
            "DELETE FROM shipping_delivery_dates
            WHERE
                (service = '" . e($service_value) . "')
                AND (zip_code = '" . e($zip_code) . "')
                AND (ship_date = '" . e($ship_date) . "')");

        // Insert new delivery date into db cache table.
        db(
            "INSERT INTO shipping_delivery_dates (
                service,
                zip_code,
                ship_date,
                delivery_date,
                timestamp)
            VALUES (
                '" . e($service_value) . "',
                '" . e($zip_code) . "',
                '" . e($ship_date) . "',
                '" . e($delivery_date) . "',
                UNIX_TIMESTAMP())");

        // If this is the service that this request was originally made for, then remember the
        // delivery date, so we can respond later.
        if ($service_value == $service) {
            $service_delivery_date = $delivery_date;
        }
    }

    // If FedEx did not return a delivery date for the service that this request was originally
    // made for, then log and return error.
    if (!$service_delivery_date) {

        $message = pg_log_lang(array('string' => 'Could not get a delivery date for {var:1}, because FedEx did not return info for that service, for an unknown reason. This likely means that the carrier does not offer that service for the zip code ({var:2}).', 'vars' => array(get_shipping_service_name($service), $zip_code)));

        log_activity($message);

        return array(
            'status' => 'error',
            'message' => $message);
    }

    // If we have gotten here, then everything worked, so return delivery date.
    return array(
        'status' => 'success',
        'delivery_date' => $service_delivery_date);
}

// Give it a ship date and transit days and it will calculate the delivery date.

function calculate_delivery_date($properties) {

    $ship_date = $properties['ship_date'];
    $transit_days = $properties['transit_days'];
    $transit_on_sunday = $properties['transit_on_sunday'];
    $transit_on_saturday = $properties['transit_on_saturday'];
    $excluded_transit_dates = $properties['excluded_transit_dates'];

    // If excluded transit days was not passed or not valid, then just set to empty array, to avoid
    // error further below.
    if (!is_array($excluded_transit_dates)) {
        $excluded_transit_dates = array();
    }
    
    $date = '';
    $count = 0;
    
    // Calculate the delivery date by looping through days and determining if days are excluded.
    while ($count <= $transit_days) {

        // If date is blank, then set date to ship date.
        if ($date == '') {
            $date = $ship_date;
            
        // else date is not blank, so set date to next day
        } else {
            $date = date('Y-m-d', strtotime('+1 day', strtotime($date)));
        }
        
        $day_name = date('l', strtotime($date));
        
        // if date is not an excluded date, then increase count
        if (
            ($day_name != 'Sunday' or $transit_on_sunday)
            and ($day_name != 'Saturday' or $transit_on_saturday)
            and !in_array($date, $excluded_transit_dates)
        ) {
            $count++;
        }
    }
    
    return $date;
}

function get_shipping_realtime_rate($properties) {

    // Not every caller has a shipping address yet, so these can be missing.
    $properties = $properties + array(
        'ship_to_id'    => '',
        'state'         => '',
        'zip_code'      => '',
        'country'       => '',
        'city'          => '',
        'label_driver'  => '',
        'label_service' => '');

    $ship_to_id = $properties['ship_to_id'];
    $service = $properties['service'];
    $realtime_rate = $properties['realtime_rate'];
    $state = $properties['state'];
    $zip_code = trim($properties['zip_code']);
    $items = $properties['items'];
    $label_driver = (string) $properties['label_driver'];

    // A method linked to a carrier label service charges that service's
    // quote (includes/fn/shipping_label_rates.php), never the UPS/USPS rate
    // of its service column.
    if ($realtime_rate and ($label_driver !== '')) {

        if ($ship_to_id and (!$properties['country'] or !$properties['zip_code'] or !$properties['city'])) {

            $recipient = db_item(
                "SELECT state, zip_code, country, city
                FROM ship_tos
                WHERE id = '" . e($ship_to_id) . "'");

            if ($recipient) {
                foreach (array('state', 'zip_code', 'country', 'city') as $name) {
                    if (!$properties[$name]) {
                        $properties[$name] = (string) $recipient[$name];
                    }
                }
            }
        }

        if (mt_rand(1, 100) == 1) {
            pg_shipping_rates_purge(time());
        }

        return pg_shipping_label_rate($properties);
    }

    // If there is not a real-time rate service selected for this shipping method or real-time rate
    // is disabled for the method, then return a real-time rate of zero.
    if (!$service or mb_substr($service, 0, 5) == 'fedex' or !$realtime_rate or ($label_driver !== '')) {
        return 0;
    }

    // If a ship to id was passed and a state or zip was not passed, then get info for recipient.
    if ($ship_to_id and (!$state or !$zip_code)) {

        $recipient = db_item(
            "SELECT
                state,
                zip_code
            FROM ship_tos
            WHERE id = '" . e($ship_to_id) . "'");
        
        $state = $recipient['state'];
        $zip_code = $recipient['zip_code'];

    }

    // Just get the first 5 digits of the zip code, because USPS does not support +4.
    // It appears that UPS might support +4, but we are just going to remove the +4
    // for UPS also, so the same zip code is used for both carriers.
    $zip_code = mb_substr($zip_code, 0, 5);

    // Prepare timestamp so we only get cached rates that are recent.
    $day_ago_timestamp = time() - 86400;

    // There is a 1 in 100 chance that old rates are deleted from the db cache table each time
    // real-time rates are calculated for a recipient. A rate is charged for a day; the cache
    // keeps a week, because a carrier label service's rate is charged up to a week old while
    // the service cannot be reached (pg_shipping_label_rate()).
    if (mt_rand(1, 100) == 1) {
        pg_shipping_rates_purge(time());
    }

    // Loop through the items in order to prepare package items.  Package items are every single
    // item that needs to be considered when determing the rate of packaging.  This includes
    // all quantities for all items that do not get free shipping.

    $package_items = array();

    foreach ($items as $item) {

        // If this is a free-shipping item, then skip to next item.
        if (!empty($item['free_shipping'])) {
            continue;
        }

        // Add a package item for each quantity.
        for ($quantity = 1; $quantity <= $item['quantity']; $quantity++) { 
            $package_items[] = $item;
        }

    }

    // If there are no items to package, then return zero.
    if (!$package_items) {
        return 0;
    }

    // A carrier whose rates are in another currency than the shop's is not
    // asked, and a rate kept from before the currency was another one is not
    // charged: checkout goes on as with a carrier that gives no rate.
    $rate_carrier = (string) strstr($service, '_', true);

    if (pg_carrier_currency_refused($rate_carrier, pg_carrier_rate_currency($rate_carrier))) {
        return false;
    }

    $packages = array();

    // If there is more than one item or there is just one item and it requires a container,
    // then check if we should package item(s) in containers.
    if ((count($package_items) > 1) or $package_items[0]['container_required']) {

        // Get all enabled containers.  We get the largest containers first so that later when
        // we loop through each container to see if an item will fit in a container, that check
        // will be more efficient.
        $containers = db_items(
            "SELECT
                id,
                name,
                length,
                width,
                height,
                weight,
                cost
            FROM containers
            WHERE enabled = '1'
            ORDER BY length DESC, width DESC, height DESC");

        // If there is at least one enabled container, then determine if we should use them.
        if ($containers) {

            // Now, we need to figure out which items can fit in at least one container, and which
            // items do not fit in any containers.  We need to figure this out before we use
            // BoxPacker, because BoxPacker will throw an exception and fail if we pass it an item
            // that does not fit in any containers.

            $container_items = array();

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/container_packing.php');

            // A packed container stays within the carrier's parcel weight limit.
            $max_weight = pg_container_carrier_max_weight($service);

            // Loop through each package item in order to determine if it fits in a container.
            // BoxPacker keeps items flat, so the item must fit with its height up, and the
            // container with the item within the weight limit (pg_container_item_fits()).
            foreach ($package_items as $item) {

                $fits = false;

                foreach ($containers as $container) {
                    if (pg_container_item_fits($item, $container, $max_weight)) {
                        $fits = true;
                        break;
                    }
                }

                // If this item fits in at least one container, then add it as a container item.
                if ($fits) {

                    $container_items[] = $item;

                // Otherwise, this item does not fit in any container, so add package just for it.
                } else {

                    $packages[] = array(
                        'weight' => $item['weight'],
                        'length' => $item['length'],
                        'width' => $item['width'],
                        'height' => $item['height'],
                        'rate_key' => get_rate_key($item),
                        'items' => array($item));

                }

            }

            // If there is at least one item that fits in a container, then use BoxPacker to figure
            // out how the items should be packed in containers.
            if ($container_items) {

                require_once(dirname(__FILE__) . '/includes/boxpacker/init.php');

                $packer = new \DVDoug\BoxPacker\Packer();

                // Add all containers to BoxPacker.
                foreach ($containers as $key => $container) {
                    $packer->addBox(pg_container_packer_box($key, $container, $container_items, $max_weight));
                }

                // Add all container items to BoxPacker, kept flat.
                foreach ($container_items as $key => $item) {
                    $packer->addItem(pg_container_packer_item($key, $item));
                }

                // Try to pack the items with BoxPacker.
                try {
                    $boxes = $packer->pack();

                // If there was a BoxPacker error, then log activity and return false, so we don't
                // report an incorrect real-time rate.
                } catch (Exception $e) {
                    log_activity(pg_log_lang(array(
                        'string' => 'Container packer error: {var:1} Containers: {var:2} Items: {var:3} Packer: {var:4}',
                        'vars' => array($e->getMessage(), print_r($containers, true), print_r($container_items, true), print_r($packer, true)))));

                    return false;
                }

                // Loop through the containers that BoxPacker packed, in order to add a package for
                // each.
                foreach ($boxes as $box) {

                    $items = $box->getItems();

                    // If BoxPacker only put one item in this container, then check if we should
                    // not use a container and just package it by itself.
                    if (count($items) == 1) {

                        // Loop through the items object in order to get info for the only item.
                        foreach ($items as $item) {

                            $item = $container_items[$item->getDescription()];

                            // If a container is not required for this item, then don't use the
                            // container and just package the item individually.
                            if (!$item['container_required']) {

                                $packages[] = array(
                                    'weight' => $item['weight'],
                                    'length' => $item['length'],
                                    'width' => $item['width'],
                                    'height' => $item['height'],
                                    'rate_key' => get_rate_key($item),
                                    'items' => array($item));

                                // We are done with this container, so skip to the next container.
                                continue 2;

                            }

                            break;
                            
                        }

                    }

                    // If we got here then that means the container, as BoxPacker packed it, is
                    // good, so let's package it.

                    // We are going to trust BoxPacker and use the combined weight and dimensions
                    // that they give us.
                    $weight = $box->getWeight();
                    $length = $box->getBox()->getOuterLength();
                    $width = $box->getBox()->getOuterWidth();
                    $height = $box->getBox()->getOuterDepth();

                    $package = array(
                        'weight' => $weight,
                        'length' => $length,
                        'width' => $width,
                        'height' => $height,
                        'rate_key' => get_rate_key(array(
                            'weight' => $weight,
                            'length' => $length,
                            'width' => $width,
                            'height' => $height)),
                        'container' => $containers[$box->getBox()->getReference()]);

                    // Let's add info about all the items to the package array, for debugging,
                    // so we know which items are packed in this package.

                    $package['items'] = array();

                    foreach ($items as $item) {
                        $package['items'][] = $container_items[$item->getDescription()];
                    }

                    $packages[] = $package;
                }
            }
        }
    }

    // If there are no packages at this point, then that means that containers were not used,
    // e.g. (maybe because there are no containers) so let's package all the items individually.
    if (!$packages) {

        // Loop through the package items in order to prepare the packages that are required.
        foreach ($package_items as $item) {

            $packages[] = array(
                'weight' => $item['weight'],
                'length' => $item['length'],
                'width' => $item['width'],
                'height' => $item['height'],
                'rate_key' => get_rate_key($item),
                'items' => array($item));
        }
    }

    // Used to store a rate for each unique package property combination
    // so that we don't have to make extra db queries for identical packages.
    $rates = array();

    // Prepare timestamp so we only get cached rates that are recent.
    $day_ago_timestamp = time() - 86400;

    // Used to keep track of the packages, that we don't have cached info for, that we will need
    // to ask the carrier about.
    $pending_packages = array();

    // Loop through the packages in order to get rates for the packages that we have cached
    // rates for, and to determine which are pending packages that we will need to ask the
    // carrier about.
    foreach ($packages as $key => $package) {

        // If we have already dealt with an identical package to this one, then we have already
        // figured out what we need, so skip to the next package.
        if (isset($rates[$package['rate_key']])) {
            continue;
        }

        // Check the cache table for a rate.
        $rate = db_value(
            "SELECT rate
            FROM shipping_rates
            WHERE
                (service = '" . e($service) . "')
                AND (zip_code = '" . e($zip_code) . "')
                AND (weight = '" . e($package['weight']) . "')
                AND (length = '" . e($package['length']) . "')
                AND (width = '" . e($package['width']) . "')
                AND (height = '" . e($package['height']) . "')
                AND (timestamp > '$day_ago_timestamp')");

        // Store the rate in the rates array.  We store a blank rate in the rates array if we
        // do not find a rate, so if there is an identical package in a future loop, then we don't
        // have to check the db again.
        $rates[$package['rate_key']] = $rate;

        // If a rate was not found, then add this package to the pending packages, so we can ask
        // the carrier for the rate.
        if ($rate == '') {
            $pending_packages[] = $package;
        }

    }

    // If there are pending packages, then ask the carrier for the rate.
    if ($pending_packages) {

        if (!function_exists('curl_init')) {
            log_activity(pg_log_lang(array('string' => 'This website cannot communicate with shipping carrier for real-time rates, because cURL is not installed. The administrator of this website should install cURL.')));
            return false;
        }

        // Figure out the carrier for this service.

        $carrier = '';

        if (mb_substr($service, 0, 4) == 'usps') {
            $carrier = 'usps';

        } else if (mb_substr($service, 0, 3) == 'ups') {
            $carrier = 'ups';
        }

        // Used to store all the new rates that we collect from the carrier for various packages
        // and services.  We will use this array to store the rate info so that we can
        // add info to db after we are done communicating with the carrier.
        $new_rates = array();

        // Get all services from enabled shipping methods, so we know which services we need
        // to deal with.  For example, if there is no enabled shipping method for UPS Ground,
        // then we don't want to hurt performance by dealing with rate for UPS Ground, or fill
        // cache table with unnecessary data.
        $enabled_services = db_values(
            "SELECT DISTINCT(service)
            FROM shipping_methods
            WHERE
                (service != '')
                AND (status = 'enabled')
                AND (start_time <= NOW())
                AND (end_time >= NOW())");

        switch ($carrier) {

            case 'usps':

                // USPS's Domestic Prices API signs in with the consumer key and
                // secret of an application from the USPS Developer Portal
                // (includes/fn/carrier_api.php). The user ID of the retired
                // Web Tools stays in the config table, unread.
                if (!pg_carrier_api_ready('usps')) {
                    log_activity(pg_log_lang(array('string' => 'This website cannot get real-time rates from USPS, because no USPS consumer key and consumer secret are set in Connections.')));
                    return false;
                }

                // No origin, no request: checkout goes on as with a carrier
                // that gives no rate.
                $origin = pg_carrier_origin_ask('usps');

                if ($origin === null) {
                    return false;
                }

                // Only the mail classes of this service and of enabled shipping
                // methods are asked for.
                $mail_classes = array();

                foreach (pg_usps_services() as $mail_class => $usps_service) {
                    if (($usps_service == $service) or in_array($usps_service, $enabled_services)) {
                        $mail_classes[] = $mail_class;
                    }
                }

                // One request per package, with every mail class at once, so the
                // other services' rates land in the cache table from the same
                // answer.
                foreach ($pending_packages as $package) {

                    $request = pg_usps_rate_request($origin['zip_code'], $zip_code, $package, $mail_classes, date('Y-m-d'));

                    log_activity(pg_log_lang(array('string' => 'USPS rate request: {var:1}', 'vars' => array(json_encode($request)))));

                    $response = pg_carrier_api_call('usps', 'POST', '/prices/v3/total-rates/search', $request);

                    log_activity(pg_log_lang(array('string' => 'USPS rate response: {var:1}', 'vars' => array($response['body']))));

                    if ($response['error'] !== '') {
                        log_activity(pg_log_lang(array('string' => 'An error occurred while trying to get real-time rates from USPS: {var:1}', 'vars' => array($response['error']))));
                        return false;
                    }

                    foreach (pg_usps_rate_parse($response['data'], pg_usps_machinable($package)) as $rate_service => $rate) {

                        // No enabled shipping method uses this service.
                        if (!in_array($rate_service, $enabled_services)) {
                            continue;
                        }

                        // Store the info for this new rate, so later we can add rate to db.
                        $new_rates[] = array(
                            'service' => $rate_service,
                            'weight' => $package['weight'],
                            'length' => $package['length'],
                            'width' => $package['width'],
                            'height' => $package['height'],
                            'rate_key' => $package['rate_key'],
                            'rate' => $rate);

                    }

                }

                break;
            
            case 'ups':

                if (!UPS) {
                    log_activity(pg_log_lang(array('string' => 'This website cannot communicate with UPS for real-time rates, because UPS is disabled in the site settings.')));
                    return false;
                }

                // UPS's Rating API signs in with the client ID and secret of an
                // application from the UPS Developer Portal (includes/fn/carrier_api.php).
                // The access key, user ID and password of the retired XML
                // interface stay in the config table, unread.
                if (!pg_carrier_api_ready('ups')) {
                    log_activity(pg_log_lang(array('string' => 'This website cannot get real-time rates from UPS, because no UPS client ID and client secret are set in Connections.')));
                    return false;
                }

                // No origin, no request: checkout goes on as with a carrier
                // that gives no rate.
                $origin = pg_carrier_origin_ask('ups');

                if ($origin === null) {
                    return false;
                }

                $ups_account = trim((string) db_value("SELECT ups_account FROM config"));

                $organization_state = $origin['state'];

                // UPS takes the two-letter code; the site settings may hold
                // the state's name.
                if (mb_strlen((string) $organization_state) > 2) {

                    $organization_state_code = db_value(
                        "SELECT code
                        FROM states
                        WHERE name = '" . e($organization_state) . "'");

                    if ($organization_state_code) {
                        $organization_state = $organization_state_code;
                    }

                }

                $shipper = array(
                    'name'      => (string) ORGANIZATION_NAME,
                    'address_1' => $origin['address_1'],
                    'city'      => $origin['city'],
                    'state'     => (mb_strlen((string) $organization_state) == 2) ? mb_strtoupper($organization_state) : '',
                    'zip_code'  => $origin['zip_code']);

                // The rate is cached by ZIP code, so the street is not sent.
                $ship_to = array(
                    'state'    => (mb_strlen((string) $state) == 2) ? mb_strtoupper($state) : '',
                    'zip_code' => $zip_code);

                // One request per package (see pg_ups_rate_request()). Every
                // service is asked for at once, so the other services' rates
                // land in the cache table from the same answer.
                foreach ($pending_packages as $package) {

                    $request = pg_ups_rate_request($shipper, $ship_to, $package, $ups_account);

                    log_activity(pg_log_lang(array('string' => 'UPS rate request: {var:1}', 'vars' => array(json_encode($request)))));

                    $response = pg_carrier_api_call('ups', 'POST', '/api/rating/v2409/Shop', $request, array(
                        'transId: ' . bin2hex(random_bytes(16)),
                        'transactionSrc: pinegrap'));

                    log_activity(pg_log_lang(array('string' => 'UPS rate response: {var:1}', 'vars' => array($response['body']))));

                    if ($response['error'] !== '') {
                        log_activity(pg_log_lang(array('string' => 'An error occurred while trying to get real-time rates from UPS: {var:1}', 'vars' => array($response['error']))));
                        return false;
                    }

                    $ups_rates = pg_ups_rate_parse($response['data'], ($ups_account !== ''), pg_carrier_shop_currency(), $other_currency);

                    // UPS answered in a currency the shop does not charge in.
                    if (pg_carrier_currency_refused('ups', $other_currency)) {
                        return false;
                    }

                    foreach ($ups_rates as $rate_service => $rate) {

                        // No enabled shipping method uses this service.
                        if (!in_array($rate_service, $enabled_services)) {
                            continue;
                        }

                        // Store the info for this new rate, so later we can add rate to db.
                        $new_rates[] = array(
                            'service' => $rate_service,
                            'weight' => $package['weight'],
                            'length' => $package['length'],
                            'width' => $package['width'],
                            'height' => $package['height'],
                            'rate_key' => $package['rate_key'],
                            'rate' => $rate);

                    }

                }

                break;
        }

        // Loop through the new rates that we found, in order to add them to array and db cache
        // table.
        foreach ($new_rates as $rate) {
            
            // If the service for this rate matches the service we are dealing with now,
            // then add the rate to the rates array, so that later we can figure out the rate for
            // each package.
            if ($rate['service'] == $service) {
                $rates[$rate['rate_key']] = $rate['rate'];
            }

            // Delete any old rates in db cache table that might exist.
            db(
                "DELETE FROM shipping_rates
                WHERE
                    (service = '" . e($rate['service']) . "')
                    AND (zip_code = '" . e($zip_code) . "')
                    AND (weight = '" . e($rate['weight']) . "')
                    AND (length = '" . e($rate['length']) . "')
                    AND (width = '" . e($rate['width']) . "')
                    AND (height = '" . e($rate['height']) . "')");

            // Insert new rate into db cache table.
            db(
                "INSERT INTO shipping_rates (
                    service,
                    zip_code,
                    weight,
                    length,
                    width,
                    height,
                    rate,
                    timestamp)
                VALUES (
                    '" . e($rate['service']) . "',
                    '" . e($zip_code) . "',
                    '" . e($rate['weight']) . "',
                    '" . e($rate['length']) . "',
                    '" . e($rate['width']) . "',
                    '" . e($rate['height']) . "',
                    '" . e($rate['rate']) . "',
                    UNIX_TIMESTAMP())");
        }
    }

    $rate = 0;
    $error = false;
    $description = '';

    // Now that we have rates for all packages, loop through packages to calculate total rate.
    foreach ($packages as $key => $package) {

        $package['rate'] = $rates[$package['rate_key']];

        // If we can't find the rate in the rates array, then some issue happened, so mark error.
        // This might happen for example if the service is USPS Ground and the recipient's address
        // does not support Ground (e.g. too close to the origination address).
        if ($package['rate'] == '') {
            $package['error'] = true;
            $error = true;

        } else {

            // If this package is a container and it has a cost, then add cost to the rate.
            if (!empty($package['container']['cost'])) {
                $package['rate'] += $package['container']['cost'];
            }

            $rate += $package['rate'];

            // If we are updating a recipient with this real-time rate, rather than just calculating
            // a rate for the list of methods on the shipping method screen, then prepare a
            // description of packages for admin to view on view order screen.
            // Plain text: the order's screens escape it.

            if ($ship_to_id) {

                if ($description != '') {
                    $description .= ', ';
                }

                // If this package is a container of items, then describe package in a certain way.
                if (!empty($package['container'])) {

                    $description .=
                        $package['container']['name'] .
                        ' (' . pg_order_log_money($package['rate']) . ', ';

                    foreach ($package['items'] as $item_key => $item) {

                        if ($item_key != 0) {
                            $description .= ', ';
                        }

                        $description .= $item['name'];

                    }

                    $description .= ')';

                // Otherwise this package is just one item, so describe more simply.
                } else {

                    $description .=
                        $package['items'][0]['name'] .
                        ' (' . pg_order_log_money($package['rate']) . ')';
                }
            }
        }

        $packages[$key] = $package;
    }

    log_activity(pg_log_lang(array(
        'string' => 'Real-time shipping rate calculation: total rate {var:1}, order ID {var:2}, ship to ID {var:3}, service {var:4}, state {var:5}, zip code {var:6}, error {var:7}. Packages: {var:8}',
        'vars' => array(pg_order_log_money($rate), $_SESSION['ecommerce']['order_id'] ?? '', $ship_to_id, get_shipping_service_name($service), $state, $zip_code, $error, print_r($packages, true)))));

    if ($error) {
        return false;
    }

    // If there is a description of packages, then add it to recipient, so admin can view it on
    // view order screen.
    if ($description != '') {
        db(
            "UPDATE ship_tos SET packages = '" . e($description) . "'
            WHERE id = '" . e($ship_to_id) . "'");
    }

    return $rate;

}

// Returns a string with the weight, length, width, and height that can be used for comparions.

function get_rate_key($properties) {

    // We add zero in order to remove extra zeros on the end of the decimal, so that we have issues
    // with "1.10" not matching "1.1".
    return
        ($properties['weight']+0) . '_' .
        ($properties['length']+0) . '_' .
        ($properties['width']+0) . '_' .
        ($properties['height']+0);

}

// Figure out the shipping method base rate for a recipient based on
// whether variable base rate is enabled and the recipient subtotal.
function get_shipping_method_base_rate($properties) {

    $base_rate = $properties['base_rate'];
    $variable_base_rate = $properties['variable_base_rate'];
    $base_rate_2 = $properties['base_rate_2'];
    $base_rate_2_subtotal = $properties['base_rate_2_subtotal'];
    $base_rate_3 = $properties['base_rate_3'];
    $base_rate_3_subtotal = $properties['base_rate_3_subtotal'];
    $base_rate_4 = $properties['base_rate_4'];
    $base_rate_4_subtotal = $properties['base_rate_4_subtotal'];
    $ship_to_id = $properties['ship_to_id'];

    // If variable base rate is disabled for the shipping method,
    // then return the normal base rate.
    if (!$variable_base_rate) {
        return $base_rate;
    }

    // The bands are base amounts; the lines are in the cart's currency.
    $recipient_subtotal = pg_market_cart_base(db_value(
        "SELECT SUM(price * CAST(quantity AS signed))
        FROM order_items
        WHERE ship_to_id = '" . e($ship_to_id) . "'" . pg_order_item_active_sql()));

    // If there is not a 2nd base rate, or if the recipient total is less than
    // the 2nd base rate, then return the base rate.
    if (
        (!$base_rate_2_subtotal)
        || ($recipient_subtotal < $base_rate_2_subtotal)
    ) {
        return $base_rate;

    // Otherwise if there is not a 3rd base rate, or if the recipient total is less than
    // the 3rd base rate, then return the 2nd base rate.
    } else if (
        (!$base_rate_3_subtotal)
        || ($recipient_subtotal < $base_rate_3_subtotal)
    ) {
        return $base_rate_2;

    // Otherwise if there is not a 4th base rate, or if the recipient total is less than
    // the 4th base rate, then return the 3rd base rate.
    } else if (
        (!$base_rate_4_subtotal)
        || ($recipient_subtotal < $base_rate_4_subtotal)
    ) {
        return $base_rate_3;

    // Otherwise return the 4th base rate.
    } else {
        return $base_rate_4;
    }
}

// Get all the available shipping methods, in proper order, with pricing, for the shipping address
// and arrival date that visitor selected, so they can be shown to the visitor for selection.
// This is used by the API and JS on express order

function get_shipping_methods($properties) {

    // The public API passes its request body here as it came: a value sent
    // as a list counts as empty (trim() threw a TypeError, a 500).
    foreach (array('ship_to_id', 'address_1', 'state', 'zip_code', 'country', 'arrival_date_id', 'arrival_date', 'chosen_method_id') as $key) {
        if (isset($properties[$key]) && !is_scalar($properties[$key])) {
            $properties[$key] = '';
        }
    }

    $ship_to_id = $properties['ship_to_id'] ?? '';
    $address_1 = (string) ($properties['address_1'] ?? '');
    $state = (string) ($properties['state'] ?? '');
    $zip_code = trim((string) ($properties['zip_code'] ?? ''));
    $country = (string) ($properties['country'] ?? '');
    // The forced-method check below asks without an arrival date.
    $arrival_date_id = $properties['arrival_date_id'] ?? 0;
    $arrival_date = $properties['arrival_date'] ?? '';

    $order_id = ($_SESSION['ecommerce']['order_id'] ?? '');

    if (!$order_id or !$ship_to_id) {
        return array(
            'status' => 'error',
            'message' => 'Sorry, the order id or ship to id is missing.');
    }

    // If an arrival date id was passed, then get info for arrival date
    if ($arrival_date_id) {

        // Get information about arrival date
        $arrival_date_item = db_item(
            "SELECT id, arrival_date, custom
            FROM arrival_dates
            WHERE id = '" . e($arrival_date_id) . "'");

        // If an arrival date was found, then prepare info
        if ($arrival_date_item) {

            // If the arrival date allows a custom date, then use date that was passed and convert
            // to y-m-d.
            if ($arrival_date_item['custom']) {

                // If the date is not valid, then return error
                if (!validate_date($arrival_date)) {
                    return array(
                        'status' => 'error',
                        'code' => 'arrival_date',
                        'message' => lang('Sorry, the requested arrival date is not valid.'));
                }

                // Convert arrival date to y-m-d, because code below requires that
                $arrival_date = prepare_form_data_for_input($arrival_date, 'date');

                // A day that has passed: no method can meet it, and it is no
                // address problem, so it carries the arrival date code too.
                if (pg_arrival_date_passed($arrival_date, date('Y-m-d'))) {
                    return array(
                        'status' => 'error',
                        'code' => 'arrival_date',
                        'message' => lang('Sorry, the requested arrival date has already passed. Please choose a later date.'));
                }

            // Otherwise, the arrival date does not allow a custom date, so use standard date
            } else {
                $arrival_date = $arrival_date_item['arrival_date'];
            }

        // Otherwise, an arrival date was not found, so clear info.
        } else {
            $arrival_date_id = 0;
            $arrival_date = '0000-00-00';
        }
    }

    // If the arrival date is empty for whatever reason, then set it to the default At Once/no
    // arrival date (i.e. 0000-00-00)
    if (!$arrival_date) {
        $arrival_date = '0000-00-00';
    }

    // A requested arrival date before a pre-order of this recipient's lines
    // ships cannot be met (includes/fn/preorder.php); it is no address problem either.
    $preorder_from = (pg_preorder_date_parse($arrival_date) != '') ? pg_preorder_order_earliest_arrival($order_id, $ship_to_id) : '';
    $preorder_problem = pg_preorder_arrival_problem($arrival_date, $preorder_from);

    if ($preorder_problem !== '') {
        return array(
            'status' => 'error',
            'code' => 'arrival_date',
            'message' => lang(array('string' => $preorder_problem, 'vars' => array(pg_preorder_date_text($preorder_from)))));
    }

    // Get all items in cart for this ship to.
    $items = db_items(
        "SELECT
            order_items.id,
            order_items.product_id,
            order_items.product_name AS name,
            order_items.quantity,
            order_items.price / 100 AS price,
            order_items.discounted_by_offer,
            order_items.calendar_event_id,
            order_items.recurrence_number,
            products.image_name,
            products.short_description,
            products.full_description,
            products.selection_type,
            products.inventory,
            " . pg_stock_web_sql('products') . " AS inventory_quantity,
            products.out_of_stock_message,
            products.price / 100 AS product_price,
            products.weight,
            products.primary_weight_points,
            products.secondary_weight_points,
            products.length,
            products.width,
            products.height,
            products.container_required,
            products.free_shipping,
            products.extra_shipping_cost
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . e($order_id) . "')" . pg_order_item_active_sql() . "
            AND (order_items.ship_to_id = '" . e($ship_to_id) . "')
        ORDER BY order_items.id");

    // Every product that may not go to the address is named at once.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_forced_methods.php');
    $refused_names = pg_shipping_refused_names($items, $country, $state);

    if (!empty($refused_names)) {
        return array(
            'status' => 'error',
            'message' => pg_shipping_refused_text($refused_names, ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE));
    }

    /* begin: find all valid shipping methods for this recipient's shipping address and requested arrival date */

    $shipping_methods = array();

    $address_type = get_address_type($address_1);
    $address_type = str_replace(' ', '_', $address_type);
    
    // get the current day of the week
    $day_of_week = mb_strtolower(date('l'));
    
    // get all valid shipping methods where address type is correct
    $shipping_methods = db_values(
        "SELECT id
        FROM shipping_methods
        WHERE
            (status = 'enabled')
            AND (start_time <= NOW())
            AND (end_time >= NOW())
            " . get_protected_shipping_method_filter() . "
            AND ($address_type = 1)
            AND (available_on_" . $day_of_week . " = '1')
            AND ((available_on_" . $day_of_week . "_cutoff_time = '00:00:00') OR (available_on_" . $day_of_week . "_cutoff_time > CURRENT_TIME()))");

    // If no shipping methods could be found, then return error
    if (!$shipping_methods) {
        return array(
            'status' => 'error',
            'code' => 'no_method_enabled',
            'message' => lang('Sorry, we could not find a shipping method for this recipient. There may be no enabled shipping methods in general or no enabled methods for your address type (street or PO box).'));
    }

    // get valid zones
    $zones = get_valid_zones($ship_to_id, $country, $state);

    // The methods each of these zones allows, read once for all of them.
    $zone_methods = array();

    if ($zones) {
        foreach (db_items("SELECT zone_id, shipping_method_id FROM shipping_methods_zones_xref WHERE zone_id IN (" . implode(',', array_map('intval', $zones)) . ")") as $row) {
            $zone_methods[(int) $row['zone_id']][(int) $row['shipping_method_id']] = true;
        }
    }

    // foreach valid shipping method
    foreach ($shipping_methods as $key => $shipping_method_id) {
        $zone_found = false;

        // foreach valid zone
        foreach ($zones as $zone_id) {
            // if this zone is allowed for this shipping method, remember that
            if (isset($zone_methods[(int) $zone_id][(int) $shipping_method_id])) {
                $zone_found = true;
                // we have found a valid zone for this shipping method, so the shipping method is valid, so break
                break;
            }
        }

        // if a valid zone was not found for this shipping method, then this shipping method is no longer valid
        if ($zone_found == false) {
            unset($shipping_methods[$key]);
        }
    }
    
    /* begin: if necessary, work out issue with no intersecting shipping methods being found for all products */
    
    if (!$shipping_methods) {

        /*
           At this point, we know that all order items are valid for destination,
           however no shipping methods intercepted for all order items, so we need to force shipping methods to be used.
           We force the shipping methods by the following.  We find the greatest transit time allowed for each order item,
           by looking at all of the shipping methods for an order item. We then use the shipping methods for the order item
           that had the lowest transit time.
        */
        
        $zones_for_destination = get_valid_zones_for_destination($country, $state);
        $methods_by_zones = array();

        foreach ($items as $key => $value) {
            
            // Get zones that are allowed for this item.
            $zones_for_order_item = pg_product_shipping_zone_ids($items[$key]['product_id']);
            
            // Get zones that are valid for both item and destination.
            $valid_zones = array_intersect($zones_for_order_item, $zones_for_destination);

            // If there are no valid zones, the skip to next item.
            if (!$valid_zones) {
                continue;
            }

            $sql_zones = "";

            foreach ($valid_zones as $zone_id) {

                if ($sql_zones) {
                    $sql_zones .= " OR ";
                }

                $sql_zones .= "shipping_methods_zones_xref.zone_id = '" . e($zone_id) . "'";
            }
            
            /* begin: get valid shipping methods for order item and find largest base transit days */
            
            $query = "SELECT
                        DISTINCT(shipping_methods_zones_xref.shipping_method_id),
                        shipping_methods.base_transit_days
                     FROM shipping_methods_zones_xref
                     LEFT JOIN shipping_methods on shipping_methods_zones_xref.shipping_method_id = shipping_methods.id
                     WHERE
                        ($sql_zones)
                        AND (shipping_methods.status = 'enabled')
                        AND (shipping_methods.start_time <= NOW())
                        AND (shipping_methods.end_time >= NOW())
                        " . get_protected_shipping_method_filter() . "
                        AND ($address_type = 1)
                        AND (shipping_methods.available_on_" . $day_of_week . " = '1')
                        AND ((shipping_methods.available_on_" . $day_of_week . "_cutoff_time = '00:00:00') OR (shipping_methods.available_on_" . $day_of_week . "_cutoff_time > CURRENT_TIME()))";

            // Lines that go to the same zones have the same methods.
            if (!isset($methods_by_zones[$sql_zones])) {
                $methods_by_zones[$sql_zones] = db_items($query);
            }

            // get prepared to store shipping methods for this order item
            $items[$key]['shipping_methods'] = array();
            
            $largest_transit_for_order_item = 0;
            
            foreach ($methods_by_zones[$sql_zones] as $row) {
                $shipping_method_id = $row['shipping_method_id'];
                $base_transit_days = $row['base_transit_days'];
                
                // if the base transit days for this shipping method are larger than the largest base transit days so far, set largest base transit days
                if ($base_transit_days > $largest_transit_for_order_item) {
                    $largest_transit_for_order_item = $base_transit_days;
                }
                
                // store shipping method for this order item
                $items[$key]['shipping_methods'][] = $shipping_method_id;
            }
            
            $items[$key]['largest_transit'] = $largest_transit_for_order_item;
            
            /* end: get valid shipping methods for order item and find largest base transit days */
        }
        
        // the methods of the order item with the smallest largest transit, or none when an order item has no method at all
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_forced_methods.php');
        $forced_methods = pg_forced_shipping_methods($items);
        $shipping_methods = $forced_methods['shipping_methods'];

        if ($forced_methods['unserved'] !== null) {
            return array(
                'status' => 'error',
                'code' => 'line_without_method',
                'message' => pg_forced_shipping_unserved_text($items[$forced_methods['unserved']]));
        }
    }

    /* end: if necessary, work out issue with no intersecting shipping methods being found for all products */

    // If no shipping methods could be found, then return error.  We are not sure if this would ever
    // happen but are just adding this error in case.  In other words, we are not sure if the logic
    // to address issue with no intersecting shipping methods above would ever result in no shipping
    // methods.
    if (!$shipping_methods) {
        return array(
            'status' => 'error',
            'message' => lang('Sorry, we could not find a shipping method for this recipient, even after trying to resolve issue with no intersecting shipping methods.'));
    }

    // if requested arrival date was set (and it was not At Once), determine which shipping methods can guarantee arrival by requested arrival date
    if ($arrival_date > '0000-00-00') {
        
        // loop through all shipping methods in order to determine if shipping method will get products to recipient by requested arrival date
        foreach ($shipping_methods as $key => $shipping_method_id) {
            
            // The shipping cut-off of an offered arrival date on that day and
            // this method (pg_arrival_date_cutoff()).
            $shipping_cutoff_date_and_time = pg_arrival_date_cutoff($arrival_date, $shipping_method_id);

            // if there is a shipping cut-off, then determine if this shipping method is valid by looking at the cut-off date & time
            if ($shipping_cutoff_date_and_time !== '') {
                
                // if the shipping cut-off date & time is less than or equal to the current date & time, then this shipping method is not valid, so remove it from shipping methods array
                if ($shipping_cutoff_date_and_time <= date('Y-m-d H:i:s')) {
                    unset($shipping_methods[$key]);
                }
                
            // Otherwise there is not a shipping cut-off, so determine if this shipping method is
            // valid by getting the delivery date.
            } else {

                $response = get_delivery_date(array(
                    'ship_to_id' => $ship_to_id,
                    'shipping_method' => array('id' => $shipping_method_id),
                    'zip_code' => $zip_code,
                    'country' => $country));

                $delivery_date = $response['delivery_date'];

                // If a delivery date could not be found, or it is after the requested arrival date,
                // or the pickup place is closed that day, then this shipping method is not valid,
                // so remove it.
                if (!$delivery_date or $delivery_date > $arrival_date or pg_stock_pickup_closed_on($shipping_method_id, $arrival_date)) {
                    unset($shipping_methods[$key]);
                }
            }
        }

        // If there are no valid shipping methods now then that means that the arrival date caused
        // issue so return error about that. The code tells the checkout that the address is fine.
        if (!$shipping_methods) {
            return array(
                'status' => 'error',
                'code' => 'arrival_date',
                'message' => lang('Sorry, we could not find a shipping method that would guarantee delivery of your shipment by the Requested Arrival Date. Please select a different Requested Arrival Date to continue.'));
        }
    }

    // A pickup method is offered only while its location holds the cart, a
    // delivery not when only a pickup place does.
    $found_methods = $shipping_methods;
    $shipping_methods = pg_stock_pickup_methods_filter($shipping_methods, (int) $order_id, (int) $ship_to_id);

    if (!$shipping_methods) {
        // A delivery serves the address, but only a pickup place, which does
        // not serve it, holds the cart.
        if (count(pg_stock_pickup_method_locations($found_methods)) < count($found_methods)) {
            return array(
                'status' => 'error',
                'message' => lang('Sorry, the items of your order can only be collected at a pickup location, and no pickup location that holds them is available for this address.'));
        }

        return array(
            'status' => 'error',
            'message' => lang('Sorry, no pickup location holds every item of your order, and no other shipping method is available for this recipient.'));
    }

    /* end: find all valid shipping methods for this recipient's shipping address and requested arrival date */

    // create another array for shipping methods so that we can eventually sort shipping methods by shipping cost
    $shipping_methods_for_output = array();
    
    // determine if an active shipping discount offer exists (we will use this later below)
    $active_shipping_discount_offer_exists = check_if_active_shipping_discount_offer_exists();

    // A recipient who pays no tax is offered the costs without the tax they hold.
    $untaxed = pg_order_untaxed_recipients($order_id, array((int) $ship_to_id => array('country' => $country, 'state' => $state)))[(int) $ship_to_id] ?? null;
    
    // Loop through all valid shipping methods in order to prepare costs
    foreach ($shipping_methods as $shipping_method_id) {
        // get shipping method info
        $query =
            "SELECT
                name,
                description,
                service,
                realtime_rate" . pg_shipping_label_rate_select() . ",
                base_rate,
                variable_base_rate,
                base_rate_2,
                base_rate_2_subtotal,
                base_rate_3,
                base_rate_3_subtotal,
                base_rate_4,
                base_rate_4_subtotal,
                primary_weight_rate,
                primary_weight_rate_first_item_excluded,
                secondary_weight_rate,
                secondary_weight_rate_first_item_excluded,
                item_rate,
                item_rate_first_item_excluded,
                protected
            FROM shipping_methods
            WHERE id = ?";
        $result = db_q($query, array((string) $shipping_method_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $shipping_method_name = pg_tr_data_text((string) $row['name']);
        $shipping_method_description = pg_stock_pickup_describe($shipping_method_id, $row['description']);
        $shipping_method_service = $row['service'];
        $shipping_method_realtime_rate = $row['realtime_rate'];
        $shipping_method_label_driver = $row['label_driver'];
        $shipping_method_label_service = $row['label_service'];
        $shipping_method_base_rate = $row['base_rate'];
        $shipping_method_variable_base_rate = $row['variable_base_rate'];
        $shipping_method_base_rate_2 = $row['base_rate_2'];
        $shipping_method_base_rate_2_subtotal = $row['base_rate_2_subtotal'];
        $shipping_method_base_rate_3 = $row['base_rate_3'];
        $shipping_method_base_rate_3_subtotal = $row['base_rate_3_subtotal'];
        $shipping_method_base_rate_4 = $row['base_rate_4'];
        $shipping_method_base_rate_4_subtotal = $row['base_rate_4_subtotal'];
        $shipping_method_primary_weight_rate = $row['primary_weight_rate'];
        $shipping_method_primary_weight_rate_first_item_excluded = $row['primary_weight_rate_first_item_excluded'];
        $shipping_method_secondary_weight_rate = $row['secondary_weight_rate'];
        $shipping_method_secondary_weight_rate_first_item_excluded = $row['secondary_weight_rate_first_item_excluded'];
        $shipping_method_item_rate = $row['item_rate'];
        $shipping_method_item_rate_first_item_excluded = $row['item_rate_first_item_excluded'];
        $protected = $row['protected'];

        // A method forced onto the destination without a matching zone has no zone
        // rates; start from zero so the previous method's rates are not reused.
        $zone_base_rate = 0;
        $zone_primary_weight_rate = 0;
        $zone_secondary_weight_rate = 0;
        $zone_item_rate = 0;

        // loop through all valid zones in order to find a zone that is allowed for this shipping method
        foreach ($zones as $zone_id) {
            if (isset($zone_methods[(int) $zone_id][(int) $shipping_method_id])) {
                // get zone info
                $row = db_item("SELECT base_rate, primary_weight_rate, secondary_weight_rate, item_rate FROM zones WHERE id = '" . (int) $zone_id . "'");

                $zone_base_rate = $row['base_rate'];
                $zone_primary_weight_rate = $row['primary_weight_rate'];
                $zone_secondary_weight_rate = $row['secondary_weight_rate'];
                $zone_item_rate = $row['item_rate'];

                // we have found a zone, so we need to break out of this loop
                break;
            }
        }

        // A pickup at a location is free: it takes no zone rate and no extra
        // shipping cost (the zone still decides where it is offered).
        $pickup_locations = pg_stock_pickup_method_locations(array($shipping_method_id));
        list($zone_base_rate, $zone_primary_weight_rate, $zone_secondary_weight_rate, $zone_item_rate) = pg_stock_pickup_charged_rates(
            array($zone_base_rate, $zone_primary_weight_rate, $zone_secondary_weight_rate, $zone_item_rate),
            $pickup_locations[(int) $shipping_method_id] ?? 0);

        /* begin: get shipping cost for this shipping method */

        $shipping_cost = 0;

        $realtime_rate = get_shipping_realtime_rate(array(
            'service' => $shipping_method_service,
            'realtime_rate' => $shipping_method_realtime_rate,
            'label_driver' => $shipping_method_label_driver,
            'label_service' => $shipping_method_label_service,
            'country' => $country,
            'state' => $state,
            'zip_code' => $zip_code,
            'items' => $items));

        // If there was an error getting the realtime rate, then this shipping method is
        // not valid, so skip to the next method.
        if ($realtime_rate === false) {
            continue;
        }

        $shipping_cost += $realtime_rate;

        $shipping_cost += get_shipping_method_base_rate(array(
            'base_rate' => $shipping_method_base_rate,
            'variable_base_rate' => $shipping_method_variable_base_rate,
            'base_rate_2' => $shipping_method_base_rate_2,
            'base_rate_2_subtotal' => $shipping_method_base_rate_2_subtotal,
            'base_rate_3' => $shipping_method_base_rate_3,
            'base_rate_3_subtotal' => $shipping_method_base_rate_3_subtotal,
            'base_rate_4' => $shipping_method_base_rate_4,
            'base_rate_4_subtotal' => $shipping_method_base_rate_4_subtotal,
            'ship_to_id' => $ship_to_id));

        $shipping_cost += $zone_base_rate;

        // Create a counter so that later we can determine if the first item
        // should be excluded from shipping charges based on shipping method settings.
        $count = 0;

        // loop through all items in cart for this recipient in order to calculate shipping cost
        foreach ($items as $key => $value) {
            $quantity = $items[$key]['quantity'];
            $primary_weight_points = $items[$key]['primary_weight_points'];
            $secondary_weight_points = $items[$key]['secondary_weight_points'];
            $free_shipping = $items[$key]['free_shipping'];
            $extra_shipping_cost = $items[$key]['extra_shipping_cost'];
            list($extra_shipping_cost) = pg_stock_pickup_charged_rates(array($extra_shipping_cost), $pickup_locations[(int) $shipping_method_id] ?? 0);

            // if this is not a free shipping product, calculate shipping cost for product
            if ($free_shipping == 0) {
                $count++;

                $shipping_method_primary_weight_rate_quantity = $quantity;
                $shipping_method_secondary_weight_rate_quantity = $quantity;
                $shipping_method_item_rate_quantity = $quantity;

                // If this is the first order item that has a shipping charge,
                // then check if we need to reduce the quantity in order to exclude the first item
                // from shipping charges.
                if ($count == 1) {
                    // If the first item should be excluded for the primary weight calculation
                    // for the shipping method, then reduce the quantity by one.
                    if ($shipping_method_primary_weight_rate_first_item_excluded == 1) {
                        $shipping_method_primary_weight_rate_quantity--;
                    }

                    // If the first item should be excluded for the secondary weight calculation
                    // for the shipping method, then reduce the quantity by one.
                    if ($shipping_method_secondary_weight_rate_first_item_excluded == 1) {
                        $shipping_method_secondary_weight_rate_quantity--;
                    }

                    // If the first item should be excluded for the item calculation
                    // for the shipping method, then reduce the quantity by one.
                    if ($shipping_method_item_rate_first_item_excluded == 1) {
                        $shipping_method_item_rate_quantity--;
                    }
                }

                $shipping_method_cost = ($primary_weight_points * $shipping_method_primary_weight_rate * $shipping_method_primary_weight_rate_quantity) + ($secondary_weight_points * $shipping_method_secondary_weight_rate * $shipping_method_secondary_weight_rate_quantity) + ($shipping_method_item_rate * $shipping_method_item_rate_quantity);
                $zone_cost = ($primary_weight_points * $zone_primary_weight_rate * $quantity) + ($secondary_weight_points * $zone_secondary_weight_rate * $quantity) + ($zone_item_rate * $quantity);
                $extra_shipping_cost = $extra_shipping_cost * $quantity;
                $shipping_cost_for_item = $shipping_method_cost + $zone_cost + $extra_shipping_cost;
                $shipping_cost = $shipping_cost + $shipping_cost_for_item;
            }
        }
        
        // prepare for checking for shipping discounts
        // The rates are in base; the cart's shipping is in its currency.
        $shipping_cost = pg_market_cart_amount($shipping_cost);
        $original_shipping_cost = 0;

        $discounted = false;
        
        // if an active shipping discount offer exists, then check if there is an offer that will discount this shipping method
        if ($active_shipping_discount_offer_exists == TRUE) {
            $offer = get_best_shipping_discount_offer($ship_to_id, $shipping_method_id);
            
            // if a shipping discount offer was found, then discount shipping
            if ($offer != FALSE) {
                // remember the original shipping cost, before it is updated
                $original_shipping_cost = $shipping_cost;
                
                // update shipping cost to contain discount
                $shipping_cost = pg_market_cart_round(pg_percent_off($shipping_cost, $offer['discount_shipping_percentage']));

                $discounted = true;

            }
        }
        
        // convert shipping cost from cents to dollars
        $shipping_cost = pg_recipient_shipping_cost($shipping_cost, $untaxed) / 100;
        $original_shipping_cost = pg_recipient_shipping_cost($original_shipping_cost, $untaxed) / 100;

        if ($discounted) {
            $cost_info = prepare_price_for_output($original_shipping_cost * 100, $discounted, $shipping_cost * 100, 'html');
        } else {
            $discounted_shipping_cost = '';
            $original_shipping_cost = $shipping_cost;

            $cost_info = prepare_price_for_output($shipping_cost * 100, $discounted, $discounted_shipping_cost, 'html');
        }
        
        /* end: get shipping cost for this shipping method */

        // add this shipping method data to array so we can order shipping methods by shipping cost
        $shipping_methods_for_output[] =
            array(
                'cost' => $shipping_cost,
                'original_cost' => $original_shipping_cost,
                'cost_info' => $cost_info,
                'discounted' => $discounted,
                'name' => $shipping_method_name,
                'id' => $shipping_method_id,
                'description' => $shipping_method_description,
                'protected' => (bool) $protected,
                'service' => $shipping_method_service);
    }

    // If there are no shipping methods at this point then that means that all of the shipping
    // methods were realtime rate methods and getting the realtime rates failed for all of them
    if (!$shipping_methods_for_output) {
        return array(
            'status' => 'error',
            'message' => lang('Sorry, we could not find a shipping method for this recipient because we could not get the real-time rate. Please check that the address is correct.  If it is already correct, then you might try again in a few minutes.'));
    }

    // sort shipping methods by cost
    sort($shipping_methods_for_output);

    $shipping_methods = $shipping_methods_for_output;

    // Which of them the page ticks, going by the one the buyer chose, and what it says when that
    // one is not offered any more.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_method_choice.php');
    $choice = pg_shipping_method_choice_for(
        array_column($shipping_methods, 'id'),
        $properties['chosen_method_id'] ?? '',
        array(
            'ship_to_id' => $ship_to_id,
            'address_1' => $address_1,
            'state' => $state,
            'zip_code' => $zip_code,
            'country' => $country,
            'arrival_date' => $arrival_date));

    // We return the arrival date, so that the JS code can determine if the at once arrival date
    // was selected and so therefore it needs to get an estimated delivery date.

    return array(
        'status' => 'success',
        'shipping_methods' => $shipping_methods,
        'choice' => $choice,
        'arrival_date' => $arrival_date);
}

// Used to check if shipping method is active and valid for recipient, in order for us to know
// if we should allow it to be selected for a recipient.

function check_shipping_method($properties) {

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_method_choice.php');

    $shipping_method_id = $properties['shipping_method_id'];
    $ship_to_id = $properties['ship_to_id'];
    $address_1 = $properties['address_1'];
    $state = $properties['state'];
    $zip_code = trim($properties['zip_code']);
    $country = $properties['country'];
    $arrival_date = $properties['arrival_date'];

    $po_or_street = get_address_type($address_1);
    $po_or_street = str_replace(' ', '_', $po_or_street);
    $day_of_week = mb_strtolower(date('l'));
    
    // Try to find an active shipping method for the selected method that is valid for recipient
    $shipping_method = db_item(
        "SELECT
            id,
            service,
            code,
            handle_days,
            handle_mon,
            handle_tue,
            handle_wed,
            handle_thu,
            handle_fri,
            handle_sat,
            handle_sun,
            ship_mon,
            ship_tue,
            ship_wed,
            ship_thu,
            ship_fri,
            ship_sat,
            ship_sun,
            end_of_day,
            base_transit_days,
            adjust_transit,
            transit_on_sunday,
            transit_on_saturday
        FROM shipping_methods
        WHERE
            (id = '" . e($shipping_method_id) . "')
            AND (status = 'enabled')
            AND (start_time <= NOW())
            AND (end_time >= NOW())
            " . get_protected_shipping_method_filter() . "
            AND ($po_or_street = 1)
            AND (available_on_" . $day_of_week . " = '1')
            AND (
                (available_on_" . $day_of_week . "_cutoff_time = '00:00:00')
                OR (available_on_" . $day_of_week . "_cutoff_time > CURRENT_TIME())
            )");

    // A pickup method whose location is off or no longer holds the cart, or a
    // delivery while only a pickup place holds it.
    if ($shipping_method && !pg_stock_pickup_methods_filter(array($shipping_method['id']), (int) ($_SESSION['ecommerce']['order_id'] ?? 0), (int) $ship_to_id)) {
        if (!pg_stock_pickup_method_locations(array($shipping_method['id']))) {
            return array(
                'status' => 'error',
                'message' => lang('Sorry, the items of your order can only be collected at a pickup location. Please select a pickup method.'));
        }

        return array(
            'status' => 'error',
            'message' => lang('Sorry, the pickup location does not hold every item of your order. Please select a different method.'));
    }

    // If an active shipping method could not be found, then return error
    if (!$shipping_method) {
        return array(
            'status' => 'error',
            'message' => lang('Sorry, that shipping method is not valid for the recipient. It may not be available anymore or might not be valid for the recipient\'s address. Please select a different method.'));
    }

    // Get zones that are valid for destination
    $zones = get_valid_zones($ship_to_id, $country, $state);

    // Get zones that are valid for shipping method
    $shipping_method_zones = db_values(
        "SELECT zone_id FROM shipping_methods_zones_xref
        WHERE shipping_method_id = '" . e($shipping_method['id']) . "'");

    $zone = array();

    // Loop through zones in order to find one that is valid for shipping method
    foreach ($zones as $zone_id) {
        // If zone is allowed for method, then remember zone and break out of loop
        if (in_array($zone_id, $shipping_method_zones)) {
            $zone['id'] = $zone_id;
            break;
        }
    }

    // If none of the zones for this recipient were valid for the shipping method, then there is
    // a chance that the method is still valid, because if no methods intersect for the combination
    // of the destination and products, then we force a method to be allowed.  So, figure out if
    // this method is a method that is forced to be allowed.

    if (!$zone) {

        // Get all valid shipping methods for this recipient, which will return the forced valid
        // method, if there is one.
        $response = get_shipping_methods(array(
            'ship_to_id' => $ship_to_id,
            'address_1' => $address_1,
            'state' => $state,
            'zip_code' => $zip_code,
            'country' => $country,
            'arrival_date' => $arrival_date));

        // If this method is valid, then return info. We don't return a zone because we don't
        // store/use any zone info when a method is forced.
        // An error response (no zone or method for this address) carries no list.
        if (
            !empty($response['shipping_methods'])
            and array_finder($response['shipping_methods'], 'id', $shipping_method['id'])
        ) {
            return array(
                'status' => 'success',
                'shipping_method' => $shipping_method);

        // Otherwise the method is not valid, so return error: the day takes it away when the same
        // address is offered it without one, else the address does.
        } else {
            $code = 'address';

            if ($arrival_date and $arrival_date != '0000-00-00') {
                $response = get_shipping_methods(array(
                    'ship_to_id' => $ship_to_id,
                    'address_1' => $address_1,
                    'state' => $state,
                    'zip_code' => $zip_code,
                    'country' => $country));

                if (
                    !empty($response['shipping_methods'])
                    and array_finder($response['shipping_methods'], 'id', $shipping_method['id'])
                ) {
                    $code = 'arrival_date';
                }
            }

            return array(
                'status' => 'error',
                'code' => $code,
                'message' => pg_shipping_method_gone_text($code));
        }
    }

    // If there is no arrival date or it is "At Once", then we know the shipping method is valid,
    // so return success.
    if (!$arrival_date or $arrival_date == '0000-00-00') {
        return array(
            'status' => 'success',
            'shipping_method' => $shipping_method,
            'zone' => $zone);
    }

    // Otherwise there is an arrival date, so we need to check if shipping method can get items to
    // recipient by the arrival date

    // Determine if there is a shipping cut-off for the arrival date and shipping method
    $cutoff = pg_arrival_date_cutoff($arrival_date, $shipping_method['id']);

    // If there is a cut-off and it has occurred, then this shipping method is not valid,
    // so return error.
    if ($cutoff and $cutoff <= date('Y-m-d H:i:s')) {
        return array(
            'status' => 'error',
            'code' => 'arrival_date',
            'message' => pg_shipping_method_gone_text('arrival_date'));
    }

    // A cut-off that is still ahead decides alone, as in get_shipping_methods(): the preparation
    // and transit days are not counted, or a method the list offers would be refused here.
    if ($cutoff) {
        return array(
            'status' => 'success',
            'shipping_method' => $shipping_method,
            'zone' => $zone);
    }

    $response = get_delivery_date(array(
        'ship_to_id' => $ship_to_id,
        'shipping_method' => $shipping_method,
        'zip_code' => $zip_code,
        'country' => $country
    ));

    $delivery_date = $response['delivery_date'];

    // If a delivery date could not be found, or it is after the requested arrival date,
    // or the pickup place is closed that day, then this shipping method is not valid,
    // so return error.
    if (!$delivery_date or $delivery_date > $arrival_date or pg_stock_pickup_closed_on($shipping_method['id'], $arrival_date)) {
        return array(
            'status' => 'error',
            'code' => 'arrival_date',
            'message' => pg_shipping_method_gone_text('arrival_date'));
    }

    // If we have gotten here then the shipping method is valid, so return success
    return array(
        'status' => 'success',
        'shipping_method' => $shipping_method,
        'zone' => $zone);
}

// this function is responsible for verifying a US address using USPS

function verify_address($properties) {

    // These are optional depending on the screen that calls this.
    $properties = $properties + array(
        'prefix'               => '',
        'old_address_verified' => '',
        'ship_to_id'           => '');

    $liveform = $properties['liveform'];
    $address_type = $properties['address_type'];

    // $prefix is used on express order to make field names unique because there might be fields for
    // multiple recipients on the same page.
    $prefix = $properties['prefix'];

    $old_address_verified = $properties['old_address_verified'];
    $ship_to_id = $properties['ship_to_id'];

    $address_verified = 0;
    $address_fields = array();
    
    // if the address that we are verifying is the billing address then set the address fields array to the billing address fields
    if ($address_type == 'billing') {
        $address_fields['address_1'] = $prefix . 'billing_address_1';
        $address_fields['address_2'] = $prefix . 'billing_address_2';
        $address_fields['city'] = $prefix . 'billing_city';
        $address_fields['state'] = $prefix . 'billing_state';
        $address_fields['zip_code'] = $prefix . 'billing_zip_code';
        $address_fields['country'] = $prefix . 'billing_country';
    
    // else use the shipping address fields
    } else {
        $address_fields['salutation'] = $prefix . 'salutation';
        $address_fields['first_name'] = $prefix . 'first_name';
        $address_fields['last_name'] = $prefix . 'last_name';
        $address_fields['company'] = $prefix . 'company';
        $address_fields['address_1'] = $prefix . 'address_1';
        $address_fields['address_2'] = $prefix . 'address_2';
        $address_fields['city'] = $prefix . 'city';
        $address_fields['state'] = $prefix . 'state';
        $address_fields['zip_code'] = $prefix . 'zip_code';
        $address_fields['country'] = $prefix . 'country';
    }
    
    // If shipping & address verification is enabled, and there are not any errors in the relevant
    // fields, and if United States was selected as the country, then verify the address.
    // Shipping has to be enabled, even if this is a billing address, because the address
    // verification site setting is located under the shipping section, and it is against USPS
    // terms anyway to verify billing addresses if you are not shipping anything.
    if (
        ECOMMERCE_SHIPPING
        && ECOMMERCE_ADDRESS_VERIFICATION
        &&
        (
            ($liveform->check_field_error($address_fields['address_1']) == FALSE)
            && ($liveform->check_field_error($address_fields['address_2']) == FALSE)
            && ($liveform->check_field_error($address_fields['city']) == FALSE)
            && ($liveform->check_field_error($address_fields['state']) == FALSE)
            && ($liveform->check_field_error($address_fields['zip_code']) == FALSE)
            && ($liveform->check_field_error($address_fields['country']) == FALSE)
        ) 
        && (($liveform->get_field_value($address_fields['country']) == 'US') || ($liveform->get_field_value($address_fields['country']) == 'USA'))
    ) {
        // USPS's Addresses API signs in with the consumer key and secret of an
        // application from the USPS Developer Portal (includes/fn/carrier_api.php).
        if (!pg_carrier_api_ready('usps')) {
            log_activity(pg_log_lang(array('string' => 'This website cannot verify addresses with USPS, because no USPS consumer key and consumer secret are set in Connections.')), $_SESSION['sessionusername']);
            
        // else the application is set, so continue address verification
        } else {
            // If the enforcement type is set to warning, then get old hash in order to determine
            // if the address has changed and we need to verify address again.
            // We don't need to deal with the hash for the error enforcement type,
            // because we verify the address every single time for that type.
            if (ECOMMERCE_ADDRESS_VERIFICATION_ENFORCEMENT_TYPE == 'warning') {
                // if the address is a billing address then get the old address verification hash in a certain way
                if ($address_type == 'billing') {
                    $old_address_verification_hash = $_SESSION['ecommerce']['billing_address_verification_hash'];
                
                // else the address is a shipping address, so get the old address verification hash in a different way
                } else {
                    $old_address_verification_hash = $_SESSION['ecommerce']['shipping_address_verification_hashes'][$ship_to_id];
                }
                
                // create hash of new address data in order to determine if the address has changed so that we can determine if we need to verify the address or not
                $new_address_verification_hash = md5($liveform->get_field_value($address_fields['address_1']) . $liveform->get_field_value($address_fields['address_2']) . $liveform->get_field_value($address_fields['city']) . $liveform->get_field_value($address_fields['state']) . $liveform->get_field_value($address_fields['zip_code']));
            }

            // If the enforcement type is error or if the new and old address verification hashes
            // are different, then continue to verify the address.
            if (
                (ECOMMERCE_ADDRESS_VERIFICATION_ENFORCEMENT_TYPE == 'error')
                || ($new_address_verification_hash != $old_address_verification_hash)
            ) {
                $response = pg_carrier_api_call('usps', 'GET', pg_usps_address_path(array(
                    'address_1' => $liveform->get_field_value($address_fields['address_1']),
                    'address_2' => $liveform->get_field_value($address_fields['address_2']),
                    'city'      => $liveform->get_field_value($address_fields['city']),
                    'state'     => $liveform->get_field_value($address_fields['state']),
                    'zip_code'  => $liveform->get_field_value($address_fields['zip_code']))), null);

                $verification = pg_usps_address_parse($response['status'], $response['data']);

                // determine what needs to be done based on what USPS said about the address
                switch ($verification['result']) {
                    // address not found or multiple addresses found
                    case 'not_found':
                        if (ECOMMERCE_ADDRESS_VERIFICATION_ENFORCEMENT_TYPE == 'warning') {
                            $message = lang('We were not able to find the address in our postal database, so please review it below.  If it is incorrect, then please correct it.  If you are sure that it is correct then you may leave it unchanged and continue below.');
                        } else {
                            $message = lang('Sorry, we were not able to find the address in our postal database, so please review it below.  If it is incorrect, then please correct it.  If you are sure that it is correct then please feel free to contact us.');
                        }

                        // output error
                        $liveform->mark_error($address_fields['address_1'], $message);
                        $liveform->mark_error($address_fields['address_2'], '');
                        $liveform->mark_error($address_fields['city'], '');
                        $liveform->mark_error($address_fields['state'], '');
                        $liveform->mark_error($address_fields['zip_code'], '');
                        break;

                    // invalid city
                    case 'city':
                        if (ECOMMERCE_ADDRESS_VERIFICATION_ENFORCEMENT_TYPE == 'warning') {
                            $message = lang('According to our postal database, the city is not valid, so please review it below.  If it is incorrect, then please correct it.  If you are sure that it is correct then you may leave it unchanged and continue below.');
                        } else {
                            $message = lang('Sorry, according to our postal database, the city is not valid, so please review it below.  If it is incorrect, then please correct it.  If you are sure that it is correct then please feel free to contact us.');
                        }

                        // output error
                        $liveform->mark_error($address_fields['city'], $message);
                        break;

                    // invalid state
                    case 'state':
                        if (ECOMMERCE_ADDRESS_VERIFICATION_ENFORCEMENT_TYPE == 'warning') {
                            $message = lang('According to our postal database, the state/province is not valid, so please review it below.  If it is incorrect, then please correct it.  If you are sure that it is correct then you may leave it unchanged and continue below.');
                        } else {
                            $message = lang('Sorry, according to our postal database, the state/province is not valid, so please review it below.  If it is incorrect, then please correct it.  If you are sure that it is correct then please feel free to contact us.');
                        }

                        // output error
                        $liveform->mark_error($address_fields['state'], $message);
                        break;

                    // invalid zip code
                    case 'zip_code':
                        if (ECOMMERCE_ADDRESS_VERIFICATION_ENFORCEMENT_TYPE == 'warning') {
                            $message = lang('According to our postal database, the zip/postal code is not valid, so please review it below.  If it is incorrect, then please correct it.  If you are sure that it is correct then you may leave it unchanged and continue below.');
                        } else {
                            $message = lang('Sorry, according to our postal database, the zip/postal code is not valid, so please review it below.  If it is incorrect, then please correct it.  If you are sure that it is correct then please feel free to contact us.');
                        }

                        // output error
                        $liveform->mark_error($address_fields['zip_code'], $message);
                        break;

                    // USPS gave no usable answer, so just log it
                    case 'error':
                        log_activity(pg_log_lang(array(
                            'string' => 'An error occurred while trying to verify an address with USPS: {var:1}',
                            'vars' => array(($response['error'] !== '') ? $response['error'] : $response['body']))), $_SESSION['sessionusername']);
                        break;

                    // the address was found, so update the fields with the standardized address
                    default:
                        $found = $verification['address'];

                        // if the address that we are verifying is a billing address, then format the address accordingly
                        if ($address_type == 'billing') {
                            foreach (array('address_1', 'address_2') as $field) {
                                // if the return data is a PO Box then format it correctly
                                if (preg_match('/PO BOX/msi', $found[$field]) > 0) {
                                    $found[$field] = preg_replace('/(.*?)PO BOX(.*?)/si', '$1PO Box$2', $found[$field], 1);

                                // else proper case the response data
                                } else {
                                    $found[$field] = ucwords(mb_strtolower($found[$field]));
                                }
                            }

                            $found['city'] = ucwords(mb_strtolower($found['city']));
                        }

                        // update the values in the liveForm
                        $liveform->assign_field_value($address_fields['address_1'], $found['address_1']);
                        $liveform->assign_field_value($address_fields['address_2'], $found['address_2']);
                        $liveform->assign_field_value($address_fields['city'], $found['city']);
                        $liveform->assign_field_value($address_fields['state'], $found['state']);
                        $liveform->assign_field_value($address_fields['zip_code'], $found['zip_code']);

                        // if the address is missing an apartment, suite or box number, then return an error
                        if ($verification['result'] == 'secondary') {
                            if (ECOMMERCE_ADDRESS_VERIFICATION_ENFORCEMENT_TYPE == 'warning') {
                                $message = lang('Our postal database indicates that the address might be missing information, such as an apartment, suite, or box number, so please review the address below.  If there is missing information, then please add the missing information.  If you are sure that it is complete then you may leave it unchanged and continue below.');
                            } else {
                                $message = lang('Sorry, our postal database indicates that the address might be missing information, such as an apartment, suite, or box number, so please review the address below.  If there is missing information, then please add the missing information.  If you are sure that it is complete then please feel free to contact us.');
                            }

                            // output error
                            $liveform->mark_error($address_fields['address_1'], $message);
                            $liveform->mark_error($address_fields['address_2'], '');

                        // else the address is fully verified, so remember that
                        } else {
                            $address_verified = 1;
                        }
                        break;
                }

                // If the verification type is warning, then get new hash and store it in session,
                // so that we don't have to verify the address again.
                // If the verification type is error, then we don't need to deal with hashes,
                // because we verify the address everytime.
                if (ECOMMERCE_ADDRESS_VERIFICATION_ENFORCEMENT_TYPE == 'warning') {
                    $new_address_verification_hash = md5($liveform->get_field_value($address_fields['address_1']) . $liveform->get_field_value($address_fields['address_2']) . $liveform->get_field_value($address_fields['city']) . $liveform->get_field_value($address_fields['state']) . $liveform->get_field_value($address_fields['zip_code']));
                    
                    // if the address is a billing address then store hash for address data in a certain way, so that we do not verify the same address again
                    if ($address_type == 'billing') {
                        $_SESSION['ecommerce']['billing_address_verification_hash'] = $new_address_verification_hash;
                    
                    // else the address is a shipping address, so store hash in a different way, so that we do not verify the same address again
                    } else {
                        $_SESSION['ecommerce']['shipping_address_verification_hashes'][$ship_to_id] = $new_address_verification_hash;
                    }
                }
            
            // Otherwise the enforcement type is error and the hash is the same,
            // so do not verify the address, but set address verified value to old address verified value
            } else {
                $address_verified = $old_address_verified;
            }
            
            // if the address that we are verifying is a shipping address, and the address has been verified,
            // then convert the name and company values to all uppercase,
            // so that they match the other field values that the USPS returned
            if (($address_type == 'shipping') && ($address_verified == 1)) {
                $liveform->assign_field_value($address_fields['first_name'], mb_strtoupper($liveform->get_field_value($address_fields['first_name'])));
                $liveform->assign_field_value($address_fields['last_name'], mb_strtoupper($liveform->get_field_value($address_fields['last_name'])));
                $liveform->assign_field_value($address_fields['company'], mb_strtoupper($liveform->get_field_value($address_fields['company'])));
            }
        }
    }
    
    // return the address verified value
    return $address_verified;
}

// Used to figure out the ship date for a product preparation time and method handling time.
// 'from' (Y-m-d, optional) is the day the goods are there: nothing is handled before it.

function get_ship_date($properties) {

    $preparation_time = $properties['preparation_time'];
    $shipping_method = $properties['shipping_method'];

    // Only passed when the shipping method excludes specific transit dates.
    $excluded_transit_dates = isset($properties['excluded_transit_dates']) ? $properties['excluded_transit_dates'] : '';

    // If there is not shipping method info that we need, then get info.
    if (!isset($shipping_method['handle_days'])) {

        $shipping_method = db_item(
            "SELECT
                id,
                handle_days,
                handle_mon,
                handle_tue,
                handle_wed,
                handle_thu,
                handle_fri,
                handle_sat,
                handle_sun,
                ship_mon,
                ship_tue,
                ship_wed,
                ship_thu,
                ship_fri,
                ship_sat,
                ship_sun,
                end_of_day
            FROM shipping_methods
            WHERE id = '" . e($shipping_method['id']) . "'");

        if (!$shipping_method) {
            return array(
                'status' => 'error',
                'message' => 'Sorry, the shipping method could not be found.');
        }
    }

    // If excluded transit days was not passed or not valid, then get them.
    if (!is_array($excluded_transit_dates)) {
        $excluded_transit_dates = db_values(
            "SELECT date FROM excluded_transit_dates
            WHERE shipping_method_id = '" . e($shipping_method['id']) . "'");
    }

    // Add the product preparation time to the method's handling time, to get the total handling
    // time. Suppressing error for PHP 7.1+ support
    $handle_days = @($preparation_time + $shipping_method['handle_days']);

    // If the handling is more than zero days, but there are no valid handle days, then return error.
    if (
        $handle_days
        and !$shipping_method['handle_mon']
        and !$shipping_method['handle_tue']
        and !$shipping_method['handle_wed']
        and !$shipping_method['handle_thu']
        and !$shipping_method['handle_fri']
        and !$shipping_method['handle_sat']
        and !$shipping_method['handle_sun']
    ) {
        return array(
            'status' => 'error',
            'message' => 'Sorry, we could not determine a ship date for the shipping method, because there are no valid handling days selected for the method. Please review the handling days for the shipping method (id: ' . $shipping_method['id'] . ').');
    }

    // If there are no valid ship days, then return error.
    if (
        !$shipping_method['ship_mon']
        and !$shipping_method['ship_tue']
        and !$shipping_method['ship_wed']
        and !$shipping_method['ship_thu']
        and !$shipping_method['ship_fri']
        and !$shipping_method['ship_sat']
        and !$shipping_method['ship_sun']
    ) {
        return array(
            'status' => 'error',
            'message' => 'Sorry, we could not determine a ship date for the shipping method, because there are no valid ship days selected for the method. Please review the ship days for the shipping method (id: ' . $shipping_method['id'] . ').');
    }

    // If the shipping method has an end of day override, then use that.
    if ($shipping_method['end_of_day'] != '00:00:00') {

        // Remove the last colon and seconds from the end of day, because we only need to check
        // the hour and minute.
        $end_of_day = mb_substr($shipping_method['end_of_day'], 0, 5);

    // Otherwise use the end of day from the site settings.
    } else {
        $end_of_day = ECOMMERCE_END_OF_DAY_TIME;
    }
    
    // If current time is before end of day time, then start date is today.
    if (date('H:i') < $end_of_day) {
        $date = date('Y-m-d');
        
    // Otherwise the current time is after end of day time, so start date is tomorrow.
    } else {
        $date = date('Y-m-d', strtotime('+1 day'));
    }

    $date = max($date, (string) ($properties['from'] ?? ''));

    $count = 0;
    $handle_count = 0;
    
    // Figure out the ship date by looping through days in the future.
    while (true) {

        // Get lowercase day of the week abbreviation (e.g. "mon") so we can use it in tests below.
        $day_of_the_week = strtolower(date('D', strtotime($date)));

        $excluded = in_array($date, $excluded_transit_dates);

        // If we have handled the package for enough days, and this date is a valid ship date,
        // then this date is the ship date, so return it.
        if (
            $handle_count >= $handle_days
            and pg_shipping_method_ships_on($shipping_method, $date, $excluded_transit_dates)
        ) {
            return array(
                'status' => 'success',
                'ship_date' => $date);
        }

        $count++;

        // If we have already looped through 1,000 days, then let's assume that something is wrong
        // and return error, in order to prevent an endless loop.  This should rarely/never happen.
        if ($count >= 1000) {
            return array(
                'status' => 'error',
                'message' => 'Sorry, we could not determine a ship date for the shipping method. We gave up after checking 1,000 days, in order to prevent an endless loop. Please check the shipping method properties.');
        }

        // If packages are handled on this date, then increase handle count.
        // count.
        if ($shipping_method['handle_' . $day_of_the_week] and !$excluded) {
            $handle_count++;
        }

        // Set date to the next day, so we can analyze it during next loop.
        $date = date('Y-m-d', strtotime('+1 day', strtotime($date)));
    }
}