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

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

// Nothing is sold while the shop is switched off.
pg_shop_off_refuse();

require_once(dirname(__FILE__) . '/shipping.php');

validate_token_field();

initialize_order();

// get ship to info
// Only a string can name the recipient or the page: ship_to_id[]= or page_id[]= finds
// neither, as a missing id does, and the script stops below, so every later read of
// them is a string.
$query =
    "SELECT
        order_id,
        ship_to_name,
        first_name,
        address_verified
    FROM ship_tos
    WHERE id = ?";
$result = db_q($query, array((string) ((isset($_POST['ship_to_id']) && is_string($_POST['ship_to_id'])) ? $_POST['ship_to_id'] : ''))) or output_error('Query failed.');

// if ship to is not found, output error
if (mysqli_num_rows($result) == 0) {
    output_error(lang('The recipient could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

$row = mysqli_fetch_assoc($result);

// store ship to info for later use
$ship_to_name = $row['ship_to_name'];
$address_verified = $row['address_verified'];

// if order id for ship to is not equal to order id in session, output error
if ($row['order_id'] != ($_SESSION['ecommerce']['order_id'] ?? '')) {
    output_error(lang('You do not have access to this recipient.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// The id must name a shipping address & arrival page the visitor may open.
if (pg_page_for_visitor($_POST['page_id'] ?? '', 'shipping address and arrival', true) === null) {
    pg_page_not_found();
}

// get page info
$query =
    "SELECT
        page.page_id,
        page.page_name,
        shipping_address_and_arrival_pages.address_type,
        shipping_address_and_arrival_pages.form,
        shipping_address_and_arrival_pages.next_page_id
    FROM page
    LEFT JOIN shipping_address_and_arrival_pages ON page.page_id = shipping_address_and_arrival_pages.page_id
    WHERE
        (page.page_id = ?)
        AND ((page.page_type = 'shipping address and arrival') OR (shipping_address_and_arrival_pages.page_id IS NOT NULL))";
$result = db_q($query, array((string) ((isset($_POST['page_id']) && is_string($_POST['page_id'])) ? $_POST['page_id'] : ''))) or output_error('Query failed.');

$row = mysqli_fetch_assoc($result);

$page_name = $row['page_name'];
$address_type = $row['address_type'];
$form = $row['form'];
// A next page that is not set, deleted or in the Recycle Bin: the page of
// the shipping method step is found instead (pg_checkout_next_page_id()).
$pg_next_page_id = pg_checkout_next_page_id('shipping_address_and_arrival', (int) $row['page_id'], (int) $row['next_page_id']);
$pg_next_page_name = ($pg_next_page_id > 0) ? (string) get_page_name($pg_next_page_id) : '';

$liveform = new liveform('shipping_address_and_arrival');

$ghost = $_SESSION['software']['ghost'] ?? false;

$liveform->add_fields_to_session();

// The address and arrival fields post one value each (the custom shipping form's fields
// are checked by submit_custom_form()).
pg_liveform_single_values($liveform, array('salutation', 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'district', 'state', 'zip_code', 'country', 'address_type', 'phone_number', 'arrival_date', 'shipping_same_as_billing'));
pg_liveform_single_values($liveform, array('custom_arrival_date_' . $liveform->get_field_value('arrival_date')));
pg_liveform_salutation_values($liveform, array('salutation'));

$liveform->validate_required_field('first_name', lang('First Name is required.'));
$liveform->validate_required_field('last_name', lang('Last Name is required.'));
$liveform->validate_required_field('address_1', lang('Address 1 is required.'));
$liveform->validate_required_field('city', pg_address_required_error('city', $liveform->get('country')));
$liveform->validate_required_field('country', lang('Country is required.'));

// If a country has been selected and then determine if state and zip code are required.
if ($liveform->get('country')) {

    // If there is a state in this system for the selected country, then require state.
    if (db(
        "SELECT states.id FROM states
        LEFT JOIN countries ON countries.id = states.country_id
        WHERE countries.code = '" . e($liveform->get('country')) . "'
        LIMIT 1")
    ) {
        $liveform->validate_required_field('state', pg_address_required_error('state', $liveform->get('country')));
    }

    // If this country requires a zip code, then require it.
    if (
        db(
            "SELECT zip_code_required FROM countries
            WHERE code = '" . e($liveform->get('country')) . "'")
    ) {
        $liveform->validate_required_field('zip_code', pg_address_required_error('zip', $liveform->get('country')));
    }
}

// if the shipping address and arrival page has the address type field enabled, then require the field
if ($address_type == 1) {
    $liveform->validate_required_field('address_type', lang('Address Type is required.'));
}

// If a custom shipping form is enabled, then submit form.
if ($form == 1) {

    submit_custom_form(array(
        'form' => $liveform,
        'page_id' => $_POST['page_id'],
        'page_type' => 'shipping address and arrival',
        'form_type' => 'shipping',
        'ship_to_id' => $_POST['ship_to_id'],
        'require' => true));
}

// get the number of active arrival dates in order to figure out if the requested arrival date field should be required
$query = "SELECT count(*)
         FROM arrival_dates
         WHERE " . pg_arrival_dates_offered_sql(ECOMMERCE_END_OF_DAY_TIME);
$result = mysqli_query(db::$con, $query) or output_error('Query failed.');
$row = mysqli_fetch_row($result);

// if there was at least one active arrival date, require arrival date
if ($row[0] > 0) {
    $liveform->validate_required_field('arrival_date', lang('Requested Arrival Date is required.'));
}

// Written to the ship_tos row below even when no arrival date was submitted.
$arrival_date = '';
$arrival_date_code = '';
$arrival_date_id = (string) $liveform->get_field_value('arrival_date');

// if arrival date was submitted (arrival_date[]= was emptied above and counts as not submitted)
if (isset($_POST['arrival_date']) && is_string($_POST['arrival_date'])) {
    // get arrival date info
    $query =
        "SELECT
            name,
            arrival_date,
            code,
            custom,
            custom_maximum_arrival_date
        FROM arrival_dates
        WHERE id = ?
        AND " . pg_arrival_dates_offered_sql(ECOMMERCE_END_OF_DAY_TIME);
    $result = db_q($query, array((string) ($liveform->get_field_value('arrival_date')))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    // The id comes from the post: one the list did not offer (disabled, not
    // yet started, ended or deleted) is refused, not saved on the recipient.
    if (!$row) {
        $liveform->mark_error('arrival_date', lang('The selected arrival date is not available. Please select another one.'));
        $arrival_date_id = '';
        $row = array('name' => '', 'arrival_date' => '', 'code' => '', 'custom' => 0, 'custom_maximum_arrival_date' => '0000-00-00');
    }
    $arrival_date_name = $row['name'];
    $arrival_date = $row['arrival_date'];
    $arrival_date_code = $row['code'];
    $arrival_date_custom = $row['custom'];
    $arrival_date_custom_maximum_arrival_date = $row['custom_maximum_arrival_date'];

    // if selected arrival date has a custom field, set arrival date to custom arrival date and require custom field
    if ($arrival_date_custom == 1) {
        $arrival_date = prepare_form_data_for_input($liveform->get_field_value('custom_arrival_date_' . $liveform->get_field_value('arrival_date')), 'date');
        $liveform->validate_required_field('custom_arrival_date_' . $liveform->get_field_value('arrival_date'), lang(array('string' => 'A custom arrival date is required, because you selected {var:1}.', 'vars' => array(h($arrival_date_name)))));
        
        // if there is not already an error for the custom date field, then validate date
        if ($liveform->check_field_error('custom_arrival_date_' . $liveform->get_field_value('arrival_date')) == false) {
            // split date into parts
            $arrival_date_parts = explode('-', $arrival_date);
            $year = $arrival_date_parts[0];
            $month = $arrival_date_parts[1];
            $day = $arrival_date_parts[2];
            
            // if the first two digits of the year are "00", then the user probably entered a 2 digit year, so set the year to a 4 digit year with "20" at the beginning
            if (mb_substr($year, 0, 2) == '00') {
                $year = '20' . mb_substr($year, 2, 2);
                $arrival_date = $year . '-' . $month . '-' . $day;
                $liveform->assign_field_value('custom_arrival_date_' . $liveform->get_field_value('arrival_date'), prepare_form_data_for_output($arrival_date, 'date'));
            }
            
            // if custom date is not valid, then mark error
            if ((is_numeric($month) == false) || (is_numeric($day) == false) || (is_numeric($year) == false) || (checkdate($month, $day, $year) == false)) {
                $liveform->mark_error('custom_arrival_date_' . $liveform->get_field_value('arrival_date'), lang('The custom arrival date is not valid.'));
                $arrival_date = '';
            }
        }
        
        // if there is not already an error for the custom date field
        // and there is a maximum arrival date
        // and the submitted arrival date is greater than the maximum arrival date,
        // then prepare error and clear arrival date
        if (
            ($liveform->check_field_error('custom_arrival_date_' . $liveform->get_field_value('arrival_date')) == false)
            && ($arrival_date_custom_maximum_arrival_date != '0000-00-00')
            && ($arrival_date > $arrival_date_custom_maximum_arrival_date)
        ) {
            $liveform->mark_error('custom_arrival_date_' . $liveform->get_field_value('arrival_date'), lang(array('string' => 'The custom arrival date that you entered is after the latest allowed arrival date. Please enter a date that is on or before {var:1}.', 'vars' => array(prepare_form_data_for_output($arrival_date_custom_maximum_arrival_date, 'date')))));
            $arrival_date = '';
        }

        // A day before today: no method can meet it, and the address is not
        // the problem, so it is not left to the shipping method check below.
        if (
            ($liveform->check_field_error('custom_arrival_date_' . $liveform->get_field_value('arrival_date')) == false)
            && pg_arrival_date_passed($arrival_date, date('Y-m-d'))
        ) {
            $liveform->mark_error('custom_arrival_date_' . $liveform->get_field_value('arrival_date'), lang('Sorry, the requested arrival date has already passed. Please choose a later date.'));
            $arrival_date = '';
        }
    }

    // A day before a pre-order of this recipient's lines ships: the shipping
    // method step refuses it (get_shipping_methods()), so it is refused here,
    // where the day is chosen.
    if ($liveform->check_form_errors() == false) {
        pg_widget_load('shipping_address');
        $pg_preorder_message = pg_sa_preorder_arrival_message($arrival_date, pg_preorder_order_earliest_arrival($_SESSION['ecommerce']['order_id'] ?? 0, (int) $_POST['ship_to_id']));
        if ($pg_preorder_message !== '') {
            $liveform->mark_error(($arrival_date_custom == 1) ? 'custom_arrival_date_' . $liveform->get_field_value('arrival_date') : 'arrival_date', $pg_preorder_message);
        }
    }

    // if there are no errors so far AND requested arrival date is not At Once, determine if there are any shipping methods that will deliver in time for requested arrival date
    if (($liveform->check_form_errors() == false) && ($arrival_date != '0000-00-00')) {

        // Whether a method serves this address at all, whatever the day. When
        // none does, another date would not help: the shipping method step
        // says so, names the product and offers to remove it.
        $address_served = true;

        foreach (db_values(
            "SELECT DISTINCT order_items.product_id
            FROM order_items
            WHERE
                order_items.order_id = '" . e($_SESSION['ecommerce']['order_id'] ?? '') . "'
                AND order_items.ship_to_id = '" . e($_POST['ship_to_id'] ?? '') . "'" . pg_order_item_active_sql()) as $shipped_product_id) {
            if (!validate_product_for_destination($shipped_product_id, $liveform->get_field_value('country'), $liveform->get_field_value('state'))) {
                $address_served = false;
                break;
            }
        }

        // declare shipping_methods array that we will use to store all valid shipping methods for recipient's address
        $shipping_methods = array();
        
        $street_address_or_po_box = get_address_type($liveform->get_field_value('address_1'));
        $street_address_or_po_box = str_replace(' ', '_', $street_address_or_po_box);
        
        // get the current day of the week
        $day_of_week = mb_strtolower(date('l'));
        
        // get all valid shipping methods where address type is correct
        $query = "SELECT id
                 FROM shipping_methods
                 WHERE
                    (status = 'enabled')
                    AND (start_time <= NOW())
                    AND (end_time >= NOW())
                    " . get_protected_shipping_method_filter() . "
                    AND ($street_address_or_po_box = 1)
                    AND (available_on_" . $day_of_week . " = '1')
                    AND ((available_on_" . $day_of_week . "_cutoff_time = '00:00:00') OR (available_on_" . $day_of_week . "_cutoff_time > CURRENT_TIME()))";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
        while ($row = mysqli_fetch_assoc($result)) {
            $shipping_methods[] = $row['id'];
        }

        // get valid zones
        $zones = get_valid_zones($_POST['ship_to_id'], $liveform->get_field_value('country'), $liveform->get_field_value('state'));

        // foreach valid shipping method
        foreach ($shipping_methods as $key => $shipping_method_id) {
            $zone_found = false;

            // foreach valid zone
            foreach ($zones as $zone_id) {
                // see if this zone is allowed for this shipping method
                $query = "SELECT shipping_method_id
                         FROM shipping_methods_zones_xref
                         WHERE (shipping_method_id = ?) AND (zone_id = ?)";
                $result = db_q($query, array((int) $shipping_method_id, (string) $zone_id)) or output_error('Query failed.');

                // if this zone is allowed for this shipping method, remember that
                if (mysqli_num_rows($result) > 0) {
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
        
        // if there are no valid shipping methods
        if (count($shipping_methods) == 0) {
            /*
               No shipping methods intercepted for all order items, so we need to force shipping methods to be used.
               We force the shipping methods by the following.  We find the greatest transit time allowed for each order item,
               by looking at all of the shipping methods for an order item. We then use the shipping methods for the order item
               that had the lowest transit time.
            */

            // get all products in cart for this ship to
            $order_items = db_items(
                "SELECT order_items.product_id
                FROM order_items
                WHERE
                    order_items.order_id = '" . ($_SESSION['ecommerce']['order_id'] ?? '') . "'
                    AND order_items.ship_to_id = '" . e($_POST['ship_to_id'] ?? '') . "'" . pg_order_item_active_sql());
            
            $zones_for_destination = get_valid_zones_for_destination($liveform->get_field_value('country'), $liveform->get_field_value('state'));
            
            foreach ($order_items as $key => $value) {
                
                // Get zones that are allowed for this item.
                $zones_for_order_item = db_values(
                    "SELECT zone_id
                    FROM products_zones_xref
                    WHERE product_id = '" . e($order_items[$key]['product_id']) . "'");
                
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
                            AND ($street_address_or_po_box = 1)
                            AND (available_on_" . $day_of_week . " = '1')
                            AND ((available_on_" . $day_of_week . "_cutoff_time = '00:00:00') OR (available_on_" . $day_of_week . "_cutoff_time > CURRENT_TIME()))";
                $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                
                // get prepared to store shipping methods for this order item
                $order_items[$key]['shipping_methods'] = array();
                
                $largest_transit_for_order_item = 0;
                
                while ($row = mysqli_fetch_assoc($result)) {
                    $shipping_method_id = $row['shipping_method_id'];
                    $base_transit_days = $row['base_transit_days'];
                    
                    // if the base transit days for this shipping method are larger than the largest base transit days so far, set largest base transit days
                    if ($base_transit_days > $largest_transit_for_order_item) {
                        $largest_transit_for_order_item = $base_transit_days;
                    }
                    
                    // store shipping method for this order item
                    $order_items[$key]['shipping_methods'][] = $shipping_method_id;
                }
                
                $order_items[$key]['largest_transit'] = $largest_transit_for_order_item;
                
                /* end: get valid shipping methods for order item and find largest base transit days */
            }
            
            // the methods of the order item with the smallest largest transit, or none when an order item has no method at all
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_forced_methods.php');
            $forced_methods = pg_forced_shipping_methods($order_items);
            $shipping_methods = $forced_methods['shipping_methods'];
        }

        /* end: if necessary, work out issue with no intersecting shipping methods being found for all products */

        if (!$shipping_methods) {
            $address_served = false;
        }

        // before we loop through all of the shipping methods we are going to assume that there are no valid shipping methods
        $valid_shipping_methods_exist = false;

        // loop through all shipping methods in order to determine if shipping method will get products to recipient by requested arrival date
        foreach ($shipping_methods as $shipping_method_id) {

            // The shipping cut-off of an offered arrival date on that day and
            // this method (pg_arrival_date_cutoff()), as the shipping method
            // step reads it: a disabled or ended arrival date's cut-off on the
            // same day does not count.
            $shipping_cutoff_date_and_time = pg_arrival_date_cutoff($arrival_date, $shipping_method_id);

            // if there is a shipping cut-off, then determine if this shipping method is valid by looking at the cut-off date & time
            if ($shipping_cutoff_date_and_time !== '') {

                // if the shipping cut-off date & time is greater than the current date & time, then remember that there are valid shipping methods and break out of loop
                if ($shipping_cutoff_date_and_time > date('Y-m-d H:i:s')) {
                    $valid_shipping_methods_exist = true;
                    break;
                }
                
            // else there is not a shipping cut-off, so determine if this shipping method is valid by looking at the transit time
            } else {

                $response = get_delivery_date(array(
                    'ship_to_id' => $_POST['ship_to_id'],
                    'shipping_method' => array('id' => $shipping_method_id),
                    'zip_code' => $liveform->get('zip_code'),
                    'country' => $liveform->get('country')));

                $delivery_date = $response['delivery_date'];

                // If a delivery date was found, and it is before or on the arrival date, and a
                // pickup place is open that day, then there is at least one valid shipping method.
                if ($delivery_date and $delivery_date <= $arrival_date and !pg_stock_pickup_closed_on($shipping_method_id, $arrival_date)) {
                    $valid_shipping_methods_exist = true;
                    break;
                }
            }
        }

        // if no valid shipping methods could be found for requested arrival date, mark error for requested arrival date
        if ($address_served && ($valid_shipping_methods_exist == false)) {
            $liveform->mark_error('arrival_date', lang('We could not find a shipping method that would guarantee delivery of your shipment by the Requested Arrival Date. Please select a different Requested Arrival Date to continue.'));
        }
    }
}

// A Turkish district is saved in its listed spelling.
pg_place_liveform_fix($liveform, '');

// A text longer than its column would lose its end in the database.
pg_address_liveform_lengths($liveform);

// A country or a state the form does not offer comes back to be chosen.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_places.php');
pg_address_liveform_places($liveform);

// save the values that were originally entered by the customer, because if the address is verified, then they will be converted to all uppercase
// if billing is the same as shipping then we don't want to save all uppercase values for billing information
$first_name_with_case_preserved = $liveform->get_field_value('first_name');
$last_name_with_case_preserved = $liveform->get_field_value('last_name');
$company_with_case_preserved = $liveform->get_field_value('company');

// Verify address if address verification is enabled and it is a US address
$address_verified = verify_address(array(
    'liveform' => $liveform,
    'address_type' => 'shipping',
    'old_address_verified' => $address_verified,
    'ship_to_id' => $_POST['ship_to_id']));

// update ship to
$query = "UPDATE ship_tos SET
            salutation = ?,
            first_name = ?,
            last_name = ?,
            company = ?,
            address_1 = ?,
            address_2 = ?,
            city = ?,
            state = ?,
            zip_code = ?,
            country = ?,
            address_type = ?,
            address_verified = ?,
            phone_number = ?,
            arrival_date_id = ?,
            arrival_date_code = ?,
            arrival_date = ?,
            complete = '0'
         WHERE id = ?";
$result = db_q($query, array((string) ($liveform->get_field_value('salutation')), (string) ($liveform->get_field_value('first_name')), (string) ($liveform->get_field_value('last_name')), (string) ($liveform->get_field_value('company')), (string) ($liveform->get_field_value('address_1')), (string) ($liveform->get_field_value('address_2')), (string) ($liveform->get_field_value('city')), (string) ($liveform->get_field_value('state')), (string) ($liveform->get_field_value('zip_code')), (string) ($liveform->get_field_value('country')), $liveform->check_field_error('address_type') ? '' : (string) ($liveform->get_field_value('address_type')), (string) $address_verified, (string) ($liveform->get_field_value('phone_number')), (string) $arrival_date_id, (string) $arrival_date_code, ((string) $arrival_date !== '') ? (string) $arrival_date : '0000-00-00', (string) ($_POST['ship_to_id'] ?? ''))) or output_error('Query failed.');

// The optional district, written apart: the value is free text and the
// query above binds its values by placeholder.
pg_ship_to_district_save((int) ($_POST['ship_to_id'] ?? 0), $liveform->get_field_value('district'), $liveform->get_field_value('country'), $liveform->get_field_value('city'));

// If the user is logged in and not ghosting, then update address book, with
// an address the step accepted: a refused one must not replace a saved one.
// The required fields, the state and the zip code among them, were checked
// above, so the form's own errors decide.
if (USER_LOGGED_IN and !$ghost and ($liveform->check_form_errors() == false) and pg_address_book_writable(array(
    'first_name' => $liveform->get_field_value('first_name'),
    'last_name'  => $liveform->get_field_value('last_name'),
    'address_1'  => $liveform->get_field_value('address_1'),
    'city'       => $liveform->get_field_value('city'),
    'country'    => $liveform->get_field_value('country'),
), false, false)) {

    // find recipient in address book
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');
    $row = pg_account_saved_address((int) USER_ID, (string) $ship_to_name);

    // $row is null when the recipient is not in the address book yet.
    $address_book_id = isset($row['id']) ? $row['id'] : '';

    // A present sent to somebody else leaves the customer's own entry as it is.
    if (pg_address_book_own_left(
        $ship_to_name,
        array('first_name' => $liveform->get_field_value('first_name'), 'last_name' => $liveform->get_field_value('last_name')),
        $row,
        $address_book_id ? null : pg_address_book_account_name()
    )) {
        // Nothing to write: the order's recipient has the typed address.

    // if recipient is already in the address book, update recipient
    } else if ($address_book_id) {
        $sql_address_type = "";
        
        // if the address type field is enabled, then update address type in address book
        if ($address_type == 1) {
            $sql_address_type = "address_type = '" . escape($liveform->get_field_value('address_type')) . "',";
        }
        
        $query = "UPDATE address_book SET
                    salutation = '" . escape($liveform->get_field_value('salutation')) . "',
                    first_name = '" . escape($liveform->get_field_value('first_name')) . "',
                    last_name = '" . escape($liveform->get_field_value('last_name')) . "',
                    company = '" . escape($liveform->get_field_value('company')) . "',
                    address_1 = '" . escape($liveform->get_field_value('address_1')) . "',
                    address_2 = '" . escape($liveform->get_field_value('address_2')) . "',
                    city = '" . escape($liveform->get_field_value('city')) . "',
                    state = '" . escape($liveform->get_field_value('state')) . "',
                    zip_code = '" . escape($liveform->get_field_value('zip_code')) . "',
                    country = '" . escape($liveform->get_field_value('country')) . "',
                    $sql_address_type
                    phone_number = '" . escape($liveform->get_field_value('phone_number')) . "'
                 WHERE id = '$address_book_id'";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    // else recipient is not already in the address book, so create recipient
    } else {
        $query = "INSERT INTO address_book (
                    user,
                    ship_to_name,
                    salutation,
                    first_name,
                    last_name,
                    company,
                    address_1,
                    address_2,
                    city,
                    state,
                    zip_code,
                    country,
                    address_type,
                    phone_number)
                 VALUES (
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?,
                    ?)";
        $result = db_q($query, array((string) USER_ID, (string) $ship_to_name, (string) ($liveform->get_field_value('salutation')), (string) ($liveform->get_field_value('first_name')), (string) ($liveform->get_field_value('last_name')), (string) ($liveform->get_field_value('company')), (string) ($liveform->get_field_value('address_1')), (string) ($liveform->get_field_value('address_2')), (string) ($liveform->get_field_value('city')), (string) ($liveform->get_field_value('state')), (string) ($liveform->get_field_value('zip_code')), (string) ($liveform->get_field_value('country')), (string) ($liveform->get_field_value('address_type')), (string) ($liveform->get_field_value('phone_number')))) or output_error('Query failed.');
    }
}

// if an error does not exist
if ($liveform->check_form_errors() == false) {
    // if user selected shipping same as billing option, then update the orders billing information
    if ($liveform->get_field_value('shipping_same_as_billing') == '1') {
        $query =
            "UPDATE orders
            SET
                billing_salutation = ?,
                billing_first_name = ?,
                billing_last_name = ?,
                billing_company = ?,
                billing_address_1 = ?,
                billing_address_2 = ?,
                billing_city = ?,
                billing_state = ?,
                billing_zip_code = ?,
                billing_country = ?,
                billing_phone_number = ?
             WHERE id = ?";
        $result = db_q($query, array((string) ($liveform->get_field_value('salutation')), (string) $first_name_with_case_preserved, (string) $last_name_with_case_preserved, (string) $company_with_case_preserved, (string) ($liveform->get_field_value('address_1')), (string) ($liveform->get_field_value('address_2')), (string) ($liveform->get_field_value('city')), (string) ($liveform->get_field_value('state')), (string) ($liveform->get_field_value('zip_code')), (string) ($liveform->get_field_value('country')), (string) ($liveform->get_field_value('phone_number')), (string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
        pg_order_preview_billing_same_as_shipping((int) ($_SESSION['ecommerce']['order_id'] ?? 0), (int) $_POST['ship_to_id']);
    }
    
    // No shipping method page: the address stays saved and the visitor comes
    // back here with the reason, never to the site's home page.
    if ($pg_next_page_name === '') {
        $liveform->mark_error('', pg_checkout_next_page_missing_message());
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . $page_name . '?ship_to_id=' . $_POST['ship_to_id']);
        exit();
    }

    // remove liveform because software does not need it anymore
    $liveform->remove_form('shipping_address_and_arrival');

    // send user to shipping method screen
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . $pg_next_page_name . '?ship_to_id=' . $_POST['ship_to_id']);

// else an error does exist
} else {
    // send user back to previous form
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . $page_name . '?ship_to_id=' . $_POST['ship_to_id']);
}