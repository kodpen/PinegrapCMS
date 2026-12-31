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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');

// ShipWorks sends each of these once: one sent as a list (?action[]=x)
// counts as not given instead of reaching the casts and the password check.
pg_request_single_values(array('username', 'password', 'action', 'start', 'order', 'tracking', 'shippingdate', 'carrier'));

header("Content-Type: text/xml;charset=utf-8");

// Every value printed below goes through pg_product_feed_xml_text(), the
// product feed's XML text writer: the HTML escaper keeps the control
// bytes XML 1.0 cannot carry (one address with a vertical tab made the whole
// download unreadable), and it prints a value with broken UTF-8 as nothing.
header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");

// HTTP/1.1
header("Cache-Control: no-store, no-cache, must-revalidate");
header("Cache-Control: post-check=0, pre-check=0", false);

// HTTP/1.0
header("Pragma: no-cache");

$shipworks_username = isset($_REQUEST['username']) ? (string) $_REQUEST['username'] : '';

// This endpoint checks a password like the sign-in screen does, so it shares
// the screen's lockout: a locked address or account is refused before the
// lookup, a wrong password is counted, a right one clears the account's count.
pg_login_throttle_guard($shipworks_username);

// Try to find the user by name, then verify the raw password against the stored
// hash in PHP (pg_password_verify handles legacy MD5, wrapped and modern rows,
// and upgrades on a correct password). A wrong password empties $user so the
// existing "login invalid" branch fires unchanged. A disabled account is no
// match, so it lands there too.
$user = db_item(
    "SELECT
        user_id AS id,
        user_username AS username,
        user_role AS role,
        user_manage_ecommerce AS manage_ecommerce,
        user_password,
        user_password_algo
    FROM user
    WHERE
        (
            (" . pg_email_address_sql('user_username', $shipworks_username) . ")
            OR (" . pg_email_address_sql('user_email', $shipworks_username) . ")
        )" . pg_user_enabled_sql() . "
    LIMIT 1");

if (!is_array($user)
    || !isset($user['id'])
    || !pg_password_verify($user['id'], isset($_REQUEST['password']) ? $_REQUEST['password'] : '', $user['user_password'], $user['user_password_algo'])) {
    $user = array('id' => '');
}

// If a user was not found (login invalid), then output error.
if ($user['id'] == '') {
    pg_login_record_failure($shipworks_username);

    print
        '<?xml version="1.0" standalone="yes" ?>
        <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
            <Error>
                <Code>1</Code>
                <Description>The username or password is incorrect.</Description>
            </Error>
        </ShipWorks>';

    exit;

// The password was right, but the account asks for a second step (a code
// or a passkey) that ShipWorks has no way to give. Not counted as a failure (it was not a
// guess); the text is plain English like the other errors here, because it
// is ShipWorks that shows it.
} else if (pg_mfa_has_factor((int) $user['id'])) {
    pg_login_throttle_pass($shipworks_username);

    print
        '<?xml version="1.0" standalone="yes" ?>
        <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
            <Error>
                <Code>1</Code>
                <Description>This account uses two-step verification and cannot be used with ShipWorks. Use an account without it.</Description>
            </Error>
        </ShipWorks>';

    exit;

// Otherwise, a user was found, so if the user has a user role
// and the user does not have access to manage commerce, then output error.
} else if (($user['role'] == 3) && ($user['manage_ecommerce'] != 'yes')) {
    print
        '<?xml version="1.0" standalone="yes" ?>
        <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
            <Error>
                <Code>2</Code>
                <Description>The user does not have access to manage commerce.</Description>
            </Error>
        </ShipWorks>';

    exit;
}

pg_login_throttle_pass($shipworks_username);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');

switch ($_REQUEST['action'] ?? '') {
    case 'getmodule':
        print
            '<?xml version="1.0" standalone="yes" ?>
            <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                <Module>
                    <Platform>liveSite</Platform>
                    <Developer>Camelback Web Architects</Developer>
                    <Capabilities>
                        <DownloadStrategy>ByModifiedTime</DownloadStrategy>
                        <OnlineCustomerID supported="true" dataType="numeric" />
                        <OnlineStatus supported="false" />
                        <OnlineShipmentUpdate supported="true" />
                    </Capabilities>
                </Module>
            </ShipWorks>';

        exit();

        break;

    case 'getstore':
        print
            '<?xml version="1.0" standalone="yes" ?>
            <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                <Store>
                    <Name>' . pg_product_feed_xml_text(ORGANIZATION_NAME) . '</Name>
                    <Email>' . pg_product_feed_xml_text(EMAIL_ADDRESS) . '</Email>
                    <State>' . pg_product_feed_xml_text(ORGANIZATION_STATE) . '</State>
                    <Country>' . pg_product_feed_xml_text(ORGANIZATION_COUNTRY) . '</Country>
                    <Website>' . pg_product_feed_xml_text(URL_SCHEME . HOSTNAME_SETTING) . '</Website>
                </Store>
            </ShipWorks>';

        exit();
            
        break;

    case 'getcount':
        $start_timestamp = strtotime(($_REQUEST['start'] ?? '') . 'Z');

        $order_count = db_value(
            "SELECT COUNT(*)
            FROM ship_tos
            LEFT JOIN orders ON ship_tos.order_id = orders.id
            WHERE
                " . pg_order_to_ship_sql() . "
                AND NOT " . pg_order_proof_waits_sql() . "
                AND (orders.last_modified_timestamp > '$start_timestamp')");

        print
            '<?xml version="1.0" standalone="yes" ?>
            <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                <OrderCount>' . $order_count . '</OrderCount>
            </ShipWorks>';

        exit();
            
        break;

    case 'getorders':
        $start_timestamp = strtotime(($_REQUEST['start'] ?? '') . 'Z');

        // A read that fails from here on answers with an error in ShipWorks'
        // own XML, never with the error page and never with a part of the
        // orders: output_error() throws and the exception ends here.
        pg_error_throws(true);
        set_exception_handler(function ($error) {
            pg_error_record_throwable($error);

            print
                '<?xml version="1.0" standalone="yes" ?>
                <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                    <Error>
                        <Code>7</Code>
                        <Description>The orders could not be read. Please try again.</Description>
                    </Error>
                </ShipWorks>';
        });

        // Get all orders after last modified start timestamp in order to output them,
        // oldest change first: ShipWorks downloads by modified time and carries
        // on from the stamps it was sent.
        $orders = db_items(
            "SELECT
                orders.id,
                orders.order_number,
                orders.order_date,
                orders.last_modified_timestamp,
                orders.user_id,
                orders.billing_first_name,
                orders.billing_last_name,
                orders.billing_company,
                orders.billing_address_1,
                orders.billing_address_2,
                orders.billing_city,
                orders.billing_state,
                orders.billing_zip_code,
                orders.billing_country,
                orders.billing_phone_number,
                orders.billing_email_address,
                orders.status,
                (" . pg_pick_payment_ready_sql() . ") AS payment_ready,
                contacts.member_id
            FROM orders
            LEFT JOIN contacts ON orders.contact_id = contacts.id" . pg_contact_since_sql('orders', null) . "
            WHERE
                " . pg_order_to_ship_sql() . "
                AND NOT " . pg_order_proof_waits_sql() . "
                AND (orders.last_modified_timestamp > '$start_timestamp')
            ORDER BY orders.last_modified_timestamp ASC, orders.id ASC");

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/recipient_answers.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');

        $output_orders = '';
        $sent_orders = array();

        // Loop through the orders in order to output them.
        foreach ($orders as $order) {
            // Get ship tos for this order.
            $ship_tos = db_items(
                "SELECT
                    ship_tos.id,
                    ship_tos.first_name,
                    ship_tos.last_name,
                    ship_tos.company,
                    ship_tos.address_1,
                    ship_tos.address_2,
                    " . (pg_ship_to_district_ready() ? "ship_tos.district," : "") . "
                    ship_tos.city,
                    ship_tos.state,
                    ship_tos.zip_code,
                    ship_tos.country,
                    ship_tos.phone_number,
                    ship_tos.ship_date,
                    shipping_methods.name AS shipping_method_name
                FROM ship_tos
                LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
                WHERE ship_tos.order_id = '" . $order['id'] . "'
                ORDER BY ship_tos.id ASC");

            // If there is at least one ship to for this order, then output order.
            if (count($ship_tos) > 0) {
                $output_customer_id = '';

                // If we know the user that submitted this order, then include that info.
                if ($order['user_id'] != 0) {
                    $output_customer_id = '<CustomerID>' . $order['user_id'] . '</CustomerID>';
                }

                $output_member_id = '';

                // If the customer has a member id, then include that in a note.
                if ($order['member_id'] != '') {
                    $output_member_id = '<Note>' . pg_product_feed_xml_text(MEMBER_ID_LABEL) . ': ' . pg_product_feed_xml_text($order['member_id']) . '</Note>';
                }

                // What the buyer wrote with the order. ShipWorks' schema calls a
                // note public that is for "customer comments and the like"; a
                // private one is the staff's own.
                $output_buyer_note = pg_order_note($order['id']);

                if ($output_buyer_note !== '') {
                    $output_buyer_note = '<Note public="true">' . pg_product_feed_xml_text(lang('Buyer\'s note') . ': ' . $output_buyer_note) . '</Note>';
                }

                $count = 0;

                // Loop through the ship tos in order to output each ship to as a separate order.
                foreach ($ship_tos as $ship_to) {
                    $count++;

                    $output_order_number_postfix = '';

                    // If there is more than one ship to for this order,
                    // then output order number postfix.
                    if (count($ship_tos) > 1) {
                        $output_order_number_postfix = '<OrderNumberPostfix>-' . $count . '</OrderNumberPostfix>';
                    }

                    // If there is a ship date for the ship to, then use that for the order date,
                    // so that the manager can easily manage orders in ShipWorks by ship date.
                    // We pass the order date as a note.
                    if ($ship_to['ship_date'] != '0000-00-00') {
                        $output_order_date = $ship_to['ship_date'] . 'T12:00:00';

                    // Otherwise, there is not a ship date for the ship to, so use order date.
                    } else {
                        $output_order_date = gmdate('Y-m-d\TH:i:s', $order['order_date']);
                    }

                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');

                    // Get custom shipping form data for this ship to.
                    $form_data_items = db_items(
                        "SELECT
                            form_data.form_field_id,
                            form_data.data,
                            form_data.name,
                            " . pg_form_answer_text_sql() . ",
                            form_fields.label
                        FROM form_data
                        LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                        WHERE form_data.ship_to_id = '" . $ship_to['id'] . "'
                        ORDER BY form_data.id ASC");

                    $form_fields = array();

                    // Loop through the form data items in order to combine answers
                    // for fields where there are multiple answers.
                    foreach ($form_data_items as $form_data_item) {
                        // A note is plain text; a rich text answer is markup.
                        $form_data_item['data'] = pg_form_answer_text($form_data_item);

                        // If this is the first data item for a field, then add data to array.
                        if (isset($form_fields[$form_data_item['form_field_id']]) == false) {
                            $form_fields[$form_data_item['form_field_id']] = $form_data_item;

                        // Otherwise this is not the first data item for this field,
                        // so add this data value to this field.
                        } else {
                            // If the existing data is not blank, then add a comma and space for separation.
                            if ($form_fields[$form_data_item['form_field_id']]['data'] != '') {
                                $form_fields[$form_data_item['form_field_id']]['data'] .= ', ';
                            }

                            // Add this data value to array.
                            $form_fields[$form_data_item['form_field_id']]['data'] .= $form_data_item['data'];
                        }
                    }

                    $output_notes = '';

                    // Pack and the waves hold an order until its money is in;
                    // whoever ships from the feed has to be told.
                    if (empty($order['payment_ready'])) {
                        $output_notes .= '<Note>Payment has not been received yet.</Note>';
                    }

                    $output_notes .= $output_buyer_note;

                    // Loop through the form fields in order to output a note for each field.
                    foreach ($form_fields as $form_field) {
                        // If the label is not blank, then use it.
                        if ($form_field['label'] != '') {
                            $output_label = pg_product_feed_xml_text($form_field['label']) . ' ';

                        // Otherwise the label is blank (e.g. form field has been deleted since order was submitted)
                        // so use name for the label.
                        } else {
                            $output_label = pg_product_feed_xml_text($form_field['name']) . ': ';
                        }

                        $output_notes .= '<Note public="true">' . $output_label . pg_product_feed_xml_text($form_field['data']) . '</Note>';
                    }

                    // What the buyer wrote on a product's form (the text of a
                    // card, a name to engrave) is a note too, with its line.
                    foreach (pg_recipient_line_notes(pg_recipient_line_rows($ship_to['id'])) as $line_note) {
                        $output_notes .= '<Note public="true">' . pg_product_feed_xml_text($line_note) . '</Note>';
                    }

                    // Get order items for this ship.
                    $order_items = db_items(
                        "SELECT
                            order_items.id,
                            order_items.product_id,
                            order_items.product_name,
                            order_items.quantity,
                            order_items.price,
                            " . pg_order_line_title_sql() . " AS short_description,
                            products.weight
                        FROM order_items
                        LEFT JOIN products ON order_items.product_id = products.id
                        WHERE order_items.ship_to_id = '" . $ship_to['id'] . "'
                        ORDER BY order_items.id ASC");

                    // A bundle is one item here, as it was sold; what goes into
                    // the box for the whole line is a note, so its units and
                    // weight are not counted twice.
                    $bundle_components = pg_pick_pack_bundle_components(array_column($order_items, 'id'));

                    // The box takes what is still to send: a line refunded
                    // before it was sent is not on the list, one refunded in
                    // part counts for what is left.
                    $units = pg_pack_addresses_units(array((int) $ship_to['id']))[(int) $ship_to['id']]['lines'] ?? array();

                    foreach ($order_items as $key => $order_item) {
                        $order_items[$key]['quantity'] = $units[(int) $order_item['id']]['want'] ?? $order_item['quantity'];

                        if ((int) $order_items[$key]['quantity'] <= 0) {
                            unset($order_items[$key]);
                        }
                    }

                    foreach ($order_items as $order_item) {
                        $contents = array();

                        foreach (pg_pick_bundle_contents($bundle_components[(int) $order_item['id']] ?? array(), $order_item['quantity']) as $content) {
                            $contents[] = $content['units'] . ' x ' . trim($content['code'] . ' ' . $content['name']);
                        }

                        if ($contents) {
                            $output_notes .= '<Note>' . pg_product_feed_xml_text('Put in the box for ' . $order_item['quantity'] . ' x ' . $order_item['product_name'] . ': ' . implode(', ', $contents)) . '</Note>';
                        }
                    }

                    $output_items = '';

                    // Look through the order items in order to output them.
                    foreach ($order_items as $order_item) {

                        // Update weight to be zero instead of blank, so ShipWorks won't error.
                        // The weight might be blank if the product was deleted.
                        if ($order_item['weight'] == '') {
                            $order_item['weight'] = 0;
                        }

                        $output_items .=
                            '<Item>
                                <ItemID>' . $order_item['id'] . '</ItemID>
                                <ProductID>' . $order_item['product_id'] . '</ProductID>
                                <Code>' . pg_product_feed_xml_text($order_item['product_name']) . '</Code>
                                <SKU>' . pg_product_feed_xml_text($order_item['product_name']) . '</SKU>
                                <Name>' . pg_product_feed_xml_text($order_item['short_description']) . '</Name>
                                <Quantity>' . $order_item['quantity'] . '</Quantity>
                                <UnitPrice>0</UnitPrice>
                                <Weight>' . $order_item['weight'] . '</Weight>
                            </Item>';
                    }

                    $output_orders .=
                        '<Order>
                            <OrderNumber>' . $order['order_number'] . '</OrderNumber>
                            ' . $output_order_number_postfix . '
                            <OrderDate>' . $output_order_date . '</OrderDate>
                            <LastModified>' . gmdate('Y-m-d\TH:i:s', $order['last_modified_timestamp']) . '</LastModified>
                            <ShippingMethod>' . pg_product_feed_xml_text($ship_to['shipping_method_name']) . '</ShippingMethod>
                            ' . $output_customer_id . '
                            <Notes>
                                <Note>Order Date: ' . pg_product_feed_xml_text(get_absolute_time(array('timestamp' => $order['order_date'], 'format' => 'plain_text'))) . '</Note>
                                ' . $output_member_id . '
                                ' . $output_notes . '
                            </Notes>
                            <ShippingAddress>
                                <FullName>' . pg_product_feed_xml_text($ship_to['first_name'] . ' ' . $ship_to['last_name']) . '</FullName>
                                <Company>' . pg_product_feed_xml_text($ship_to['company']) . '</Company>
                                <Street1>' . pg_product_feed_xml_text($ship_to['address_1']) . '</Street1>
                                <Street2>' . pg_product_feed_xml_text($ship_to['address_2']) . '</Street2>
                                <City>' . pg_product_feed_xml_text(pg_recipient_city_line($ship_to['district'] ?? '', $ship_to['city'])) . '</City>
                                <State>' . pg_product_feed_xml_text($ship_to['state']) . '</State>
                                <PostalCode>' . pg_product_feed_xml_text($ship_to['zip_code']) . '</PostalCode>
                                <Country>' . pg_product_feed_xml_text($ship_to['country']) . '</Country>
                                <Phone>' . pg_product_feed_xml_text($ship_to['phone_number']) . '</Phone>
                            </ShippingAddress>
                            <BillingAddress>
                                <FullName>' . pg_product_feed_xml_text($order['billing_first_name'] . ' ' . $order['billing_last_name']) . '</FullName>
                                <Company>' . pg_product_feed_xml_text($order['billing_company']) . '</Company>
                                <Street1>' . pg_product_feed_xml_text($order['billing_address_1']) . '</Street1>
                                <Street2>' . pg_product_feed_xml_text($order['billing_address_2']) . '</Street2>
                                <City>' . pg_product_feed_xml_text($order['billing_city']) . '</City>
                                <State>' . pg_product_feed_xml_text($order['billing_state']) . '</State>
                                <PostalCode>' . pg_product_feed_xml_text($order['billing_zip_code']) . '</PostalCode>
                                <Country>' . pg_product_feed_xml_text($order['billing_country']) . '</Country>
                                <Phone>' . pg_product_feed_xml_text($order['billing_phone_number']) . '</Phone>
                                <Email>' . pg_product_feed_xml_text(pg_privacy_shown_address($order['billing_email_address'])) . '</Email>
                            </BillingAddress>
                            <Items>
                                ' . $output_items . '
                            </Items>
                            <Totals></Totals>
                        </Order>';
                }

                // Without the card columns: the feed carries no card data, so
                // the order keeps what it has stored.
                $sent_orders[] = array(
                    'id' => $order['id'],
                    'order_number' => $order['order_number'],
                    'status' => $order['status'],
                );
            }
        }

        $output_feed =
            '<?xml version="1.0" standalone="yes" ?>
            <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                <Orders>
                    ' . $output_orders . '
                </Orders>
            </ShipWorks>';

        pg_error_throws(false);
        restore_exception_handler();

        // The feed is whole: the complete orders in it become exported.
        pg_order_export_done($sent_orders, $user['username']);

        print $output_feed;

        exit();
            
        break;

    case 'updateshipment':
        $order_number = (string) ($_REQUEST['order'] ?? '');

        // Remember the requested order number, for error messages further below.
        $requested_order_number = $order_number;

        // If there is a dash in the order number, then this is a multi-recipient order,
        // so remove dash and number, to get actual order number.
        if (mb_strpos($order_number, '-') !== false) {
            $order_number_parts = explode('-', $order_number);
            $order_number = $order_number_parts[0];
            $recipient_number = $order_number_parts[1];

            // If the recipient number is not a positive integer, then output error.
            // This check is necessary in order to prevent a database error further below
            // related to the limit claus.
            if (
                (is_numeric($recipient_number) == false)
                || ($recipient_number < 1)
                || ($recipient_number != round($recipient_number))
            ) {
                echo
                    '<?xml version="1.0" standalone="yes" ?>
                    <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                        <Error>
                            <Code>4</Code>
                            <Description>The order number is not valid (' . pg_product_feed_xml_text($requested_order_number) . '), so the shipment could not be updated.</Description>
                        </Error>
                    </ShipWorks>';

                exit();
            }

        // Otherwise this is a single-recipient order, so set recipient number to 1.
        } else {
            $recipient_number = 1;
        }

        // The order number must be a positive integer (orders.order_number is a bigint);
        // reject anything else before it reaches the query below.
        if (($order_number === '') || (ctype_digit($order_number) == false)) {
            echo
                '<?xml version="1.0" standalone="yes" ?>
                <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                    <Error>
                        <Code>4</Code>
                        <Description>The order number is not valid (' . pg_product_feed_xml_text($requested_order_number) . '), so the shipment could not be updated.</Description>
                    </Error>
                </ShipWorks>';

            exit();
        }

        $recipient_number = (int) $recipient_number;

        // Try to find an order for the order number.
        $order_id = db_value(
            "SELECT id
            FROM orders
            WHERE
                (order_number = '" . e($order_number) . "')
                AND (status != 'incomplete')");

        // If an order was not found, then output error.
        if (!$order_id) {
            echo
                '<?xml version="1.0" standalone="yes" ?>
                <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                    <Error>
                        <Code>5</Code>
                        <Description>An order could not be found for the order number (' . pg_product_feed_xml_text($requested_order_number) . '), so the shipment could not be updated.</Description>
                    </Error>
                </ShipWorks>';

            exit();
        }

        $limit_offset = $recipient_number - 1;

        // Try to find a recipient.
        $ship_to_id = db_value(
            "SELECT id
            FROM ship_tos
            WHERE order_id = '$order_id'
            ORDER BY id ASC
            LIMIT $limit_offset,1");

        // If a recipient was not found, then output error.
        if (!$ship_to_id) {
            echo
                '<?xml version="1.0" standalone="yes" ?>
                <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                    <Error>
                        <Code>6</Code>
                        <Description>A recipient could not be found for the order number (' . pg_product_feed_xml_text($requested_order_number) . '), so the shipment could not be updated.</Description>
                    </Error>
                </ShipWorks>';

            exit();
        }

        // Goods whose proof the buyer has not approved are not in the feed, so
        // one sent from an order downloaded earlier is refused with its reason.
        $proof_lines = pg_order_proof_ship_lines($order_id, $ship_to_id);

        if ($proof_lines) {
            echo
                '<?xml version="1.0" standalone="yes" ?>
                <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                    <Error>
                        <Code>8</Code>
                        <Description>' . pg_product_feed_xml_text(pg_order_proof_ship_text($proof_lines)) . '</Description>
                    </Error>
                </ShipWorks>';

            exit();
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php');
        $invoice_ship_date = pg_shipment_correction_invoice_date($order_id);

        $tracking_number = isset($_REQUEST['tracking']) ? trim((string) $_REQUEST['tracking']) : '';

        // The lines are read and written under the order's ship mark lock, as
        // every other report of a parcel does it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

        if (!pg_order_ship_mark_lock((int) $order_id)) {
            echo
                '<?xml version="1.0" standalone="yes" ?>
                <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                    <Error>
                        <Code>8</Code>
                        <Description>Another shipment of this order is being recorded. Send the update again in a moment.</Description>
                    </Error>
                </ShipWorks>';

            exit();
        }

        // Update shipped quantity for all order items for this recipient
        // to what the parcel holds (pg_shipping_sent_items()): the quantity
        // ordered, less what was refunded before it was sent and what a pack
        // closed short left out, and of a line the shop holds a part of what
        // is here. Without a number a second parcel cannot be
        // told from the first one reported again, so the rest is not counted.
        $sent_items = ($tracking_number !== '')
            ? pg_shipping_sent_items_read((int) $order_id, (int) $ship_to_id, array_merge(
                array_column(pg_shipping_sent_parcels((int) $ship_to_id), 'number'), array($tracking_number)))
            : array();

        if (!$sent_items) {
            $sent_pack = pg_shipping_sent_pack((int) $ship_to_id);
            $sent_items = pg_shipping_mark_items(pg_shipping_mark_lines((array) db_items(
                "SELECT id, quantity, shipped_quantity, show_shipped_quantity FROM order_items WHERE ship_to_id = '$ship_to_id' ORDER BY id"), (int) $ship_to_id, $sent_pack), $sent_pack, false);
        }

        $short_items = array();

        foreach ($sent_items as $sent_item) {
            if (!empty($sent_item['waits'])) {
                $short_items[$sent_item['id']] = $sent_item['shipped_quantity'];
                continue;
            }

            db(
                "UPDATE order_items
                SET
                    show_shipped_quantity = '1',
                    shipped_quantity = '" . $sent_item['shipped_quantity'] . "'
                WHERE id = '" . $sent_item['id'] . "'");
        }

        pg_units_left_write((int) $order_id, $short_items, true);

        // If the tracking number is not blank, then record it through the
        // shipment write path. A number already on this recipient stays one
        // row (the write path updates it in place and reports no new row).
        if ($tracking_number != '') {

            // ShipWorks names the carrier and the day it shipped; a carrier
            // the store does not know is left to the write path's own guess,
            // a day it cannot read becomes now.
            $shipped_at = isset($_REQUEST['shippingdate']) ? strtotime((string) $_REQUEST['shippingdate']) : false;

            $recorded = pg_shipment_record((int) $order_id, (int) $ship_to_id, $tracking_number, array(
                'carrier'    => isset($_REQUEST['carrier']) ? (string) $_REQUEST['carrier'] : '',
                'source'     => 'shipworks',
                'shipped_at' => ($shipped_at !== false) ? (int) $shipped_at : 0,
            ));
            pg_order_ship_mark_unlock((int) $order_id);

            // The same event the order screen, the API and a marketplace
            // import produce, once per new number. Nothing is mailed and no
            // invoice is issued from here: ShipWorks sites never had either
            // on this path.
            if ($recorded['created']) {
                require_once(dirname(__FILE__) . '/includes/api/outbound/webhooks.php');

                pg_announce('order.shipped', array(
                    'id'               => (int) $order_id,
                    'order_number'     => db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1"),
                    'ship_to_id'       => (int) $ship_to_id,
                    'tracking_numbers' => array($recorded['number']),
                    'ship_date'        => null,
                    'parcels'          => pg_shipment_api_parcels((int) $ship_to_id, null, $recorded['number']),
                ) + pg_shipment_event_values(pg_shipment_mail_fields(array((int) $ship_to_id), array($recorded['number']))), array('listeners' => false, 'kept' => array('untold' => 1)));
            }
        }

        if ($tracking_number == '') {
            pg_order_ship_mark_unlock((int) $order_id);
        }

        // An invoice written before the goods left takes the day they went.
        pg_shipment_correction_invoice_follow($order_id, $invoice_ship_date);

        // Tell ShipWorks that request was a success.
        echo
            '<?xml version="1.0" standalone="yes" ?>
            <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                <UpdateSuccess/>
            </ShipWorks>';

        exit();
            
        break;

    default:
        print
            '<?xml version="1.0" standalone="yes" ?>
            <ShipWorks moduleVersion="3.0.0" schemaVersion="1.0.0">
                <Error>
                    <Code>3</Code>
                    <Description>Action (' . pg_product_feed_xml_text($_REQUEST['action'] ?? '') . ') not supported.</Description>
                </Error>
            </ShipWorks>';

        exit;

        break;
}
?>