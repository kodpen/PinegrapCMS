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

// Various functions related to MailChimp.

// Loaded by job.php after init.php; the settings are read from the database
// the moment the file is included. The file sits in the web root, so a direct
// request reaches it with no database layer and nothing to answer: leave the
// way the other includes do instead of failing on the first query.
if (!defined('PG_INIT_LOADED')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_opt_out.php');

// Get MailChimp settings from the DB and create global constants that various functions will use.

function mailchimp_init() {

    // Get MailChimp settings.
    $config = db_item(
        "SELECT
            mailchimp_key,
            mailchimp_list_id,
            mailchimp_store_id,
            mailchimp_sync_running,
            mailchimp_sync_days,
            mailchimp_sync_limit
        FROM config");

    define('MAILCHIMP_KEY', $config['mailchimp_key']);
    define('MAILCHIMP_LIST_ID', $config['mailchimp_list_id']);
    define('MAILCHIMP_STORE_ID', $config['mailchimp_store_id']);
    define('MAILCHIMP_SYNC_DAYS', $config['mailchimp_sync_days']);
    define('MAILCHIMP_SYNC_LIMIT', $config['mailchimp_sync_limit']);

    // The data center after the dash in the key, '' for a key that does not
    // end in a plain host label (pg_mailchimp_dc()).
    define('MAILCHIMP_DC', pg_mailchimp_dc(MAILCHIMP_KEY));
}

mailchimp_init();

// Sync products and then orders.

function mailchimp_sync() {

    // If the sync is already running from a different process, then log and exit, because we
    // don't want multiple processes trampling on each other (trying to sync the same orders).
    // The flag is claimed in one statement: read apart from its write, two general job runs
    // that overlap both saw it clear and both synced.

    $claimed = db_q("UPDATE config SET mailchimp_sync_running = '1' WHERE mailchimp_sync_running = '0'");

    if (($claimed === false) || (mysqli_affected_rows(db::$con) < 1)) {

        $message = lang('A MailChimp sync is already running, so we will not run an extra sync. This might be normal if there are a lot of orders to sync. A cron job might have attempted to run a second sync before the first sync was complete. If you would like to avoid this error, then you might try lowering Limit Sync in the MailChimp Settings, and/or setting the cron job to run less frequently. If you feel that a sync is not actually running then you may run the following SQL command to fix the issue: UPDATE config SET mailchimp_sync_running = 0;');

        log_activity($message);

        // We don't email this error, because it might happen a lot.

        return error_response($message);
    }

    // The flag is cleared however the run ends: an error thrown half-way (the
    // job catches it and goes on) left it set, and every later run refused to
    // start until it was cleared by hand.
    try {

        // Nothing with a price while the shop moves to another base currency;
        // the products it converts are sent afterwards by their timestamp.
        $response = array('status' => 'success');

        if (!pg_base_move_waits()) {
            $response = mailchimp_sync_products();

            if ($response['status'] != 'error') {
                $response = mailchimp_sync_orders();
            }
        }

        // Site opt-outs are sent whatever the products and orders did: an order
        // MailChimp keeps refusing never holds back an unsubscribe.
        mailchimp_sync_opt_outs();

    } finally {
        db("UPDATE config SET mailchimp_sync_running = '0'");
    }

    if ($response['status'] == 'error') {
        return $response;
    }

    return array('status' => 'success');
}

// Set to unsubscribed in the audience every member whose address is opted out on the site (all
// its contacts), or that those contacts moved off on the site (pg_mailchimp_opt_out_moved()),
// once per opt-out: the addresses sent are recorded in config_text rows
// (pg_mailchimp_opt_out_sent_rows()), and an address that opts in again leaves the record. An
// address that is no member is not added. A refusal leaves the address for the next run; three
// stop the step for this run, so a MailChimp outage is not logged and mailed once per address.

function mailchimp_sync_opt_outs() {

    if (!pg_schema_has('config_text')) {
        return;
    }

    $rows = db_items(pg_mailchimp_opt_out_query());

    if ($rows === false) {
        return;
    }

    $stored = array();

    foreach ((array) db_items("SELECT name, value FROM config_text WHERE name LIKE '" . e(escape_like(PG_MAILCHIMP_OPT_OUT_ROW)) . "%'") as $row) {
        $stored[$row['name']] = $row['value'];
    }

    $addresses = pg_mailchimp_opt_out_addresses($rows);

    $plan = pg_mailchimp_opt_out_plan(
        array_merge($addresses, pg_mailchimp_opt_out_moved($addresses)),
        pg_mailchimp_opt_out_sent_keys($stored),
        pg_mailchimp_opt_out_batch(MAILCHIMP_SYNC_LIMIT));

    $kept = $plan['kept'];
    $unsubscribed = 0;
    $refused = 0;

    foreach ($plan['push'] as $address) {

        $response = mailchimp_request(pg_mailchimp_opt_out_status_request(MAILCHIMP_LIST_ID, $address));

        if (($response['status'] == 'success') && pg_mailchimp_opt_out_should_patch(isset($response['mailchimp_response']['status']) ? $response['mailchimp_response']['status'] : '')) {
            $response = mailchimp_request(pg_mailchimp_opt_out_request(MAILCHIMP_LIST_ID, $address));

            if ($response['status'] == 'success') {
                $unsubscribed++;
            }
        }

        // Sent, no member, or a member that takes no mail already: recorded.
        if (($response['status'] == 'success') || pg_mailchimp_answer_missing($response)) {
            $kept[pg_mailchimp_opt_out_key($address)] = true;
            continue;
        }

        $refused++;

        if ($refused >= 3) {
            break;
        }
    }

    foreach (pg_mailchimp_opt_out_sent_rows($kept, array_keys($stored)) as $name => $value) {
        if (!isset($stored[$name]) || ($stored[$name] !== $value)) {
            pg_config_text_save($name, $value);
        }
    }

    $message = pg_mailchimp_opt_out_log_message($unsubscribed);

    if ($message !== '') {
        log_activity($message);
    }
}

// Sync product groups and products with MailChimp.

function mailchimp_sync_products() {

    // Prepare a timestamp that we will use to mark all products/groups that are synced.
    $timestamp = time();

    // Get all select products groups that have been modified since the last sync.
    $product_groups = db_items("
        SELECT
            id,
            name,
            parent_id,
            short_description,
            image_name,
            address_name
        FROM product_groups
        WHERE
            display_type = 'select'
            AND timestamp >= mailchimp_sync_timestamp");

    // Get all products that have been modified since the last sync.
    $products = db_items("
        SELECT
            id,
            name,
            enabled,
            short_description,
            price,
            image_name,
            address_name,
            inventory,
            " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity,
            backorder
        FROM products
        WHERE timestamp >= mailchimp_sync_timestamp");

    // No picture whose file was deleted and no placeholder: MailChimp shows them in its e-mails.
    $product_groups = pg_shop_rows_pictures_given($product_groups, '');
    $products = pg_shop_rows_pictures_given($products);

    // If no product groups and no products have been modified, then we are done.
    if (!$product_groups and !$products) {
        return array('status' => 'success');
    }

    // Get current products in MailChimp, so we can determine if we need to create or update.
    // Every page is read: a product past the first page would otherwise be posted again, and
    // MailChimp refuses a product id it already has, which stopped every later sync.

    $response = mailchimp_request_all('/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/products', 'products');

    if ($response['status'] == 'error') {
        return $response;
    }

    $mailchimp_products = $response['items'];

    // Get the primary catalog detail page name, so we can prepare a URL for each product. We don't
    // have a good way of determining which catalog detail page is the primary one, so for now, we
    // are just going to get the one that is included in the site map and most recently modified.
    // We might be changing the way URLs work for products/groups soon, so we don't want to spend
    // time on a better solution for now.

    $catalog_detail_page_name = db("
        SELECT page_name FROM page
        WHERE
            page_type = 'catalog detail'
            AND page_search = '1'
            AND sitemap = '1'"
            . pg_designer_not_binned_sql('page_folder') . "
        ORDER BY page_timestamp DESC
        LIMIT 1");

    $url = URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($catalog_detail_page_name) . '/';

    // Loop through the product groups in order to create or update them.

    foreach ($product_groups as $product_group) {

        $mailchimp_product = array();
        $mailchimp_product['id'] = 'pg-' . $product_group['id'];
        $mailchimp_product['title'] = $product_group['name'];
        $mailchimp_product['handle'] = $product_group['address_name'];
        $mailchimp_product['url'] = $url . encode_url_path($product_group['address_name']);
        $mailchimp_product['description'] = $product_group['short_description'];

        // Set the type to the name of the parent product group.
        $mailchimp_product['type'] =
            db("SELECT name FROM product_groups WHERE id = '" . e($product_group['parent_id']) . "'");

        $mailchimp_product['image_url'] = '';

        if ($product_group['image_name']) {
            $mailchimp_product['image_url'] = pg_product_picture_url($product_group['image_name']);
        }

        // Get the products in this product group, in order to set MailChimp variants.
        $child_products = db_items("
            SELECT
                products.id,
                products.name,
                products.enabled,
                products.short_description,
                products.image_name,
                products.price,
                products.inventory,
                " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity,
                products.backorder
            FROM products_groups_xref
            LEFT JOIN products ON products.id = products_groups_xref.product
            WHERE products_groups_xref.product_group = '" . e($product_group['id']) . "'
            ORDER BY products_groups_xref.sort_order, products.name");

        // If there are no products in the product group, then mark as synced and skip to the next
        // product group, because MailChimp will return error if there are no variants.
        if (!$child_products) {
            db("UPDATE product_groups SET mailchimp_sync_timestamp = '" . e($timestamp) . "'
                WHERE id = '" . e($product_group['id']) . "'");
            continue;
        }

        $mailchimp_product['variants'] = array();

        foreach (pg_shop_rows_pictures_given($child_products) as $product) {

            $variant = array();
            $variant['id'] = $product['id'];
            $variant['title'] = pg_mailchimp_title($product['short_description'], $product['name']);
            $variant['url'] = $mailchimp_product['url'];
            $variant['sku'] = $product['name'];
            $variant['price'] = sprintf("%01.2lf", $product['price'] / 100);

            // If the product is enabled, then determine how inventory should be set.
            if ($product['enabled']) {

                // If inventory tracking is enabled, then determine how we should set inventory.
                if ($product['inventory']) {

                    // If backorder is enabled, then assume product is available.
                    if ($product['backorder']) {
                        $variant['inventory_quantity'] = 999;

                    // Otherwise backorder is disabled, so set the actual inventory.
                    } else {
                        $variant['inventory_quantity'] = (int) $product['inventory_quantity'];
                    }

                // Otherwise, inventory tracking is disabled, so just assume product is available.
                } else {
                    $variant['inventory_quantity'] = 999;
                }

            // Otherwise, the product is disabled, so set inventory to zero, so MailChimp does not
            // recommend product.
            } else {
                $variant['inventory_quantity'] = 0;
            }

            $variant['image_url'] = '';

            if ($product['image_name']) {
                $variant['image_url'] = pg_product_picture_url($product['image_name']);
            }

            $mailchimp_product['variants'][] = $variant;
        }

        // Check if the product group already exists in MailChimp
        $existing_product = array_finder($mailchimp_products, 'id', 'pg-' . $product_group['id']);

        // If the product group does not already exist in MailChimp, then add it.
        if (!$existing_product) {

            $response = mailchimp_request(array(
                'method' => 'post',
                'path' => '/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/products',
                'data' => $mailchimp_product));

        // Otherwise the product group already exists, so update it.
        } else {

            $response = mailchimp_request(array(
                'method' => 'patch',
                'path' => '/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/products/pg-' .
                    $product_group['id'],
                'data' => $mailchimp_product));
        }

        // A group MailChimp refuses (logged and mailed by the request) is marked and passed
        // over: left unmarked it stopped every later run there, orders and all. An edit of the
        // group sends it again.
        if (pg_mailchimp_row_refused($response)) {
            db("UPDATE product_groups SET mailchimp_sync_timestamp = '" . e($timestamp) . "'
                WHERE id = '" . e($product_group['id']) . "'");
            continue;
        }

        if ($response['status'] == 'error') {
            return $response;
        }

        db("UPDATE product_groups SET mailchimp_sync_timestamp = '" . e($timestamp) . "'
            WHERE id = '" . e($product_group['id']) . "'");

        log_activity(lang(array('string'=>'Product Group ({var:1}) was synced with MailChimp.','vars'=>$product_group['name'])) );
    }

    require_once(dirname(__FILE__) . '/get_product_group_for_product.php');

    // Loop through the modified products to create or update them.

    foreach ($products as $product) {

        // Prepare a variant for this product, which might use in a couple of areas below.

        $variant = array();
        $variant['id'] = $product['id'];
        $variant['title'] = pg_mailchimp_title($product['short_description'], $product['name']);
        $variant['url'] = $url . encode_url_path($product['address_name']);
        $variant['sku'] = $product['name'];
        $variant['price'] = sprintf("%01.2lf", $product['price'] / 100);

        // If the product is enabled, then determine how inventory should be set.
        if ($product['enabled']) {

            // If inventory tracking is enabled, then determine how we should set inventory.
            if ($product['inventory']) {

                // If backorder is enabled, then assume product is available.
                if ($product['backorder']) {
                    $variant['inventory_quantity'] = 999;

                // Otherwise backorder is disabled, so set the actual inventory.
                } else {
                    $variant['inventory_quantity'] = (int) $product['inventory_quantity'];
                }

            // Otherwise, inventory tracking is disabled, so just assume product is available.
            } else {
                $variant['inventory_quantity'] = 999;
            }

        // Otherwise, the product is disabled, so set inventory to zero, so MailChimp does not
        // recommend product.
        } else {
            $variant['inventory_quantity'] = 0;
        }

        $variant['image_url'] = '';

        if ($product['image_name']) {
            $variant['image_url'] = pg_product_picture_url($product['image_name']);
        }

        // Get the first/primary product group that this product is in, in order to determine if
        // this is a standalone product.
        $product_group = get_product_group_for_product(array('product' => $product));

        $product_refused = false;

        // If the primary product group for this product is a browse group then create/update a
        // standalone product in MailChimp.  We don't want to create a standalone product, if the
        // product is in a select product group, because there will already be a variant for this
        // product.

        if ($product_group and $product_group['display_type'] == 'browse') {

            $mailchimp_product = array();
            $mailchimp_product['id'] = 'p-' . $product['id'];
            $mailchimp_product['title'] = pg_mailchimp_title($product['short_description'], $product['name']);
            $mailchimp_product['handle'] = $product['address_name'];
            $mailchimp_product['url'] = $url . encode_url_path($product['address_name']);
            $mailchimp_product['description'] = $product['short_description'];

            // If a parent product group was found for this product, then use name of product
            // group for the type.
            if ($product_group) {
                $mailchimp_product['type'] = db("
                    SELECT name FROM product_groups WHERE id = '" . e($product_group['id']) . "'");
            }

            $mailchimp_product['image_url'] = '';

            if ($product['image_name']) {
                $mailchimp_product['image_url'] = pg_product_picture_url($product['image_name']);
            }

            // MailChimp requires that we add one variant for standalone products.
            $mailchimp_product['variants'] = array();
            $mailchimp_product['variants'][] = $variant;

            // Check if the product already exists in MailChimp
            $existing_product = array_finder($mailchimp_products, 'id', 'p-' . $product['id']);

            // If the product does not already exist in MailChimp, then create it.
            if (!$existing_product) {

                $response = mailchimp_request(array(
                    'method' => 'post',
                    'path' => '/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/products',
                    'data' => $mailchimp_product));

            // Otherwise the product already exists, so update it.
            } else {

                $response = mailchimp_request(array(
                    'method' => 'patch',
                    'path' => '/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/products/p-' .
                        $product['id'],
                    'data' => $mailchimp_product));
            }

            // A product MailChimp refuses is passed over as a group is: an edit sends it again.
            if (pg_mailchimp_row_refused($response)) {
                $product_refused = true;
            } elseif ($response['status'] == 'error') {
                return $response;
            }
        }

        // Loop through all existing products in MailChimp in order to update all existing variants
        // for this product.

        foreach ($mailchimp_products as $mailchimp_product) {

            // Look for an existing variant.
            $existing_variant = array_finder($mailchimp_product['variants'], 'id', $product['id']);

            // If an existing variant for this product was found, then update it.
            if ($existing_variant) {

                $response = mailchimp_request(array(
                    'method' => 'patch',
                    'path' => '/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/products/' .
                        $mailchimp_product['id'] . '/variants/' . $existing_variant['id'],
                    'data' => $variant));

                if (pg_mailchimp_row_refused($response)) {
                    $product_refused = true;
                } elseif ($response['status'] == 'error') {
                    return $response;
                }
            }
        }

        db("UPDATE products SET mailchimp_sync_timestamp = '" . e($timestamp) . "'
            WHERE id = '" . e($product['id']) . "'");

        if (!$product_refused) {
            log_activity(lang(array('string'=>'Product ({var:1}) was synced with MailChimp.','vars'=>$product['name'])) );
        }
    }

    $message = lang(array('string'=>'Product Groups ({var:1}) and Products ({var:2}) were synced with MailChimp.','vars'=>array( pg_format_number(count($product_groups), 0), pg_format_number(count($products), 0)) ));

    log_activity($message);

    return array(
        'status' => 'success',
        'message' => $message);
}

// Sync completed orders with MailChimp.

function mailchimp_sync_orders() {

    // Prepare a timestamp that we will use to mark all orders that are synced.
    $timestamp = time();

    // If there is a limit on the number of days in the past that we should sync orders, then
    // prepare SQL filter.

    $sql_date_filter = '';

    if (MAILCHIMP_SYNC_DAYS) {
        $sql_date_filter =
            "AND order_date >= '" . e($timestamp - (86400 * MAILCHIMP_SYNC_DAYS)) . "'";
    }

    // If there is a limit for the number of orders that should be synced each time this process
    // runs, then prepare SQL filter.

    $sql_limit = '';

    if (MAILCHIMP_SYNC_LIMIT) {
        $sql_limit = "LIMIT " . MAILCHIMP_SYNC_LIMIT;
    }

    // Get placed orders that have not been synced with MailChimp yet and have not generated a
    // MailChimp error in the past. A cancelled order is no purchase: it was sent as one and
    // counted in the customer's total spent. An order that follows another is no new purchase
    // for Mailchimp's automations; its amount is in the customer's total spent.

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    $orders = db_items("
        SELECT
            id,
            billing_first_name,
            billing_last_name,
            billing_email_address,
            billing_city,
            billing_state,
            billing_zip_code,
            billing_country,
            total,
            order_number,
            discount,
            tax,
            shipping,
            order_date,
            user_id,
            opt_in,
            special_offer_code,
            " . (pg_order_charged_ready() ? "charged_currency," : "") . "
            " . (pg_schema_has('orders', 'type') ? "type," : "'' AS type,") . "
            contact_id,
            tracking_code
        FROM orders
        WHERE
            mailchimp_sync_timestamp = '0'
            AND mailchimp_sync_error = '0'
            AND " . pg_mailchimp_order_status_sql() . pg_order_own_sale_sql() . "
            $sql_date_filter
        ORDER BY order_date, order_number
        $sql_limit");

    if (!$orders) {
        return array('status' => 'success');
    }

    // Get current products in MailChimp, so for each order item, we can check if a product
    // already exists or if we need to create one, because MailChimp requires that a product exist
    // before adding a line item.  Every page of the store's products is read.

    $response = mailchimp_request_all('/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/products', 'products');

    if ($response['status'] == 'error') {
        return $response;
    }

    $mailchimp_products = $response['items'];

    // Check if there is a SELF_GIFT merge field, so we know if we need to deal with updating
    // that field for the member for each order.  The merge field is used in order to remember
    // if a customer has ordered for him/herself (S), a gift recipient (G), or both (B).

    $response = mailchimp_request_all('/lists/' . MAILCHIMP_LIST_ID . '/merge-fields?fields=merge_fields.tag,total_items', 'merge_fields');

    // A refused request was logged and mailed; the orders are still synced, without SELF_GIFT.
    $merge_fields = $response['items'];

    $self_gift_field = array_finder($merge_fields, 'tag', 'SELF_GIFT');

    require_once(dirname(__FILE__) . '/get_product_group_for_product.php');

    $number_of_synced_orders = 0;

    // Loop through the orders in order to add them to MailChimp.

    // Products MailChimp refused in this run, by id.
    $refused_products = array();

    foreach ($orders as $order) {

        $mailchimp_order = array();

        $mailchimp_order['id'] = $order['id'];

        $mailchimp_order['customer'] = array();

        $user = array();

        // A counter sale is its buyer's purchase, the order's contact: the user of the order is
        // the cashier. A walk-in sale has no buyer, so no address, and is not posted below.
        $counter_sale = ($order['type'] === 'local');

        if ($counter_sale) {

            $order = pg_mailchimp_counter_sale_buyer($order, (((int) $order['contact_id'] > 0) && pg_contact_since_holds($order['contact_id'], $order['order_date'])) ? db_item("
                SELECT
                    first_name, last_name, email_address,
                    business_city, business_state, business_zip_code, business_country,
                    home_city, home_state, home_zip_code, home_country
                FROM contacts
                WHERE id = '" . (int) $order['contact_id'] . "'") : null);

        // If there is a user id for the order, then check if user still exists and get user info.
        } elseif ($order['user_id']) {
            $user = db_item("
                SELECT user_id AS id, user_email AS email_address FROM user
                WHERE user_id = '" . e($order['user_id']) . "'");
        }

        // If a user was found, then use user info.
        // We will use a hash of the email address as the customer ID, so that multiple orders
        // can be connected to the same customer, if he/she used the same email address.

        if ($user) {

            // Originally, we used the user ID for the customer ID, however we ran into a MailChimp
            // issue with that solution if a user changed their email address in liveSite. MailChimp
            // does not support changing the email address for a customer so it responded with the
            // following error: "An email address may not be changed once a customer is created."
            // https://github.com/mailchimp/mc-magento/issues/17
            // Now, we use the hash of the user's email address for the customer ID.

            $mailchimp_order['customer']['id'] = md5(mb_strtolower($user['email_address']));
            $mailchimp_order['customer']['email_address'] = $user['email_address'];

        // Otherwise a user was not found, so use info from order.
        } else {
            $mailchimp_order['customer']['id'] = md5(mb_strtolower($order['billing_email_address']));
            $mailchimp_order['customer']['email_address'] = $order['billing_email_address'];
        }

        // An order without an address (a customer known by phone alone) is not posted. It is
        // marked as synced, as an order without lines is below.
        if (!pg_mailchimp_customer_sendable($mailchimp_order['customer']['email_address'])) {
            db("UPDATE orders SET mailchimp_sync_timestamp = '" . e($timestamp) . "'
                WHERE id = '" . e($order['id']) . "'");
            continue;
        }

        // The newest contact of the address: an opt-out on the site after the order
        // wins over the order's ticked box. The contact alone never subscribes an
        // order whose box was unticked, since a contact made without the question
        // starts opted in.

        $contact = db_item("
            SELECT
                id,
                opt_in
            FROM contacts
            WHERE " . pg_email_address_sql('email_address', $mailchimp_order['customer']['email_address']) . "
            ORDER BY timestamp DESC
            LIMIT 1");

        $mailchimp_order['customer']['opt_in_status'] = pg_mailchimp_opt_in_status($order['opt_in'], $contact);

        $mailchimp_order['customer']['first_name'] = $order['billing_first_name'];
        $mailchimp_order['customer']['last_name'] = $order['billing_last_name'];

        // Get all-time orders and total for this customer.

        // The account whose orders these are: the user found, or the account of a counter
        // sale's buyer. What a member of staff rang up at the counter is not their own.
        $account_id = $counter_sale ? pg_order_rights_user_id($order) : ($user ? (int) $user['id'] : 0);

        if ($account_id > 0) {
            $sql_filter = pg_order_rights_orders_sql($account_id);

        // Otherwise there is no account, so look for orders by email address. A counter sale
        // keeps no address of its own: its contact's stands for it.
        } else {
            $sql_filter = pg_email_address_sql('billing_email_address', $order['billing_email_address']);

            if (pg_schema_has('orders', 'type')) {
                $sql_filter = "(($sql_filter) OR ((orders.type = 'local') AND (orders.contact_id IN (
                    SELECT id FROM contacts WHERE " . pg_email_address_sql('email_address', $order['billing_email_address']) . "))" . pg_contact_since_sql('orders', null) . "))";
            }
        }

        // A market's order keeps its total in the currency it was charged
        // in: each is read in base, the store's currency in Mailchimp. A
        // refund is no money spent.
        $all_time = db_item("
            SELECT SUM(CASE WHEN 1 = 1" . pg_order_own_sale_sql() . " THEN 1 ELSE 0 END) AS number_of_orders, SUM(" . pg_order_base_sql(pg_customer_value_order_amount_sql('orders', pg_schema_has('orders', 'refunded_amount'))) . ") AS total FROM orders
            WHERE " . pg_mailchimp_order_status_sql() . " AND $sql_filter");

        $mailchimp_order['customer']['orders_count'] = (int) $all_time['number_of_orders'];
        $mailchimp_order['customer']['total_spent'] = sprintf("%01.2lf", $all_time['total'] / 100);

        $mailchimp_order['customer']['address'] = array();

        // Even though MailChimp does not technically require a street address, we have noticed
        // errors that eventually happen in other features of MailChimp if an address is passed
        // without a street address. So, we are going to just set a placeholder.  We don't want
        // to pass the actual street address, for privacy reasons, and because it should not
        // be necessary to have that info in MailChimp.

        $mailchimp_order['customer']['address']['address1'] = '[omitted]';

        $mailchimp_order['customer']['address']['city'] = $order['billing_city'];

        // Get country info.
        $country = db("
            SELECT id, name, code FROM countries
            WHERE code = '" . e($order['billing_country']) . "'
            LIMIT 1");

        $state = array();

        // If we found a country, then also get state info.
        if ($country) {
            $state = db("
                SELECT id, name, code FROM states
                WHERE
                    country_id = '" . e($country['id']) . "'
                    AND code = '" . e($order['billing_state']) . "'
                LIMIT 1");
        }

        // If we found a state in the db, then send province name and code.
        if ($state) {
            $mailchimp_order['customer']['address']['province'] = $state['name'];
            $mailchimp_order['customer']['address']['province_code'] = $state['code'];

        // Otherwise we did not find a state in the db, so send the state that the customer entered
        // as the province name.
        } else {
            $mailchimp_order['customer']['address']['province'] = $order['billing_state'];
        }

        // If there is a postal code, then set it.
        if ($order['billing_zip_code']) {
            $mailchimp_order['customer']['address']['postal_code'] = $order['billing_zip_code'];

        // Otherwise there is no postal code, so set placeholder. We have to set a placeholder,
        // because MailChimp requires a postal code when it updates the member's address field, even
        // if a country does not have postal codes.  We don't know why MailChimp requires a postal
        // code for countries without postal codes.  If we don't set a placeholder then MailChimp
        // will respond with error. 
        } else {
            $mailchimp_order['customer']['address']['postal_code'] = '[none]';
        }

        // If the country was found in the db, then send both the country name and code.
        if ($country) {
            $mailchimp_order['customer']['address']['country'] = $country['name'];
            $mailchimp_order['customer']['address']['country_code'] = $country['code'];

        // Otherwise the country was not found, so just send what is kept.
        } else {
            $mailchimp_order['customer']['address'] += pg_mailchimp_country_unknown($order['billing_country']);
        }

        // The order's amounts are in the currency it was charged in.
        $mailchimp_order['currency_code'] = pg_order_amount_currency($order, BASE_CURRENCY_CODE);
        $mailchimp_order['order_total'] = sprintf("%01.2lf", $order['total'] / 100);
        $mailchimp_order['discount_total'] = sprintf("%01.2lf", $order['discount'] / 100);
        $mailchimp_order['tax_total'] = sprintf("%01.2lf", $order['tax'] / 100);
        $mailchimp_order['shipping_total'] = sprintf("%01.2lf", $order['shipping'] / 100);

        $mailchimp_order['promos'] = array();

        // If there is an offer code for the order, then pass that as a promo.  We aren't going to
        // bother to include the amount discounted, because we don't have an easy way of figuring
        // that out.

        if ($order['special_offer_code']) {

            $promo = array(
                'code' => 'o:' . $order['special_offer_code'],
                'amount_discounted' => 0,
                'type' => 'fixed');

            $mailchimp_order['promos'][] = $promo;
        }

        // If there is a tracking code for the order, then pass that as a promo.  Even though a
        // tracking code might not be considered a promo, we are going to include it here, because
        // we don't see a better location to include the tracking code.  MailChimp might eventually
        // add a reporting/filtering feature for promos, so this might be useful.

        if ($order['tracking_code']) {

            $promo = array(
                'code' => 't:' . $order['tracking_code'],
                'amount_discounted' => 0,
                'type' => 'fixed');

            $mailchimp_order['promos'][] = $promo;
        }

        // Date & time order was completed.
        $mailchimp_order['processed_at_foreign'] = gmdate('Y-m-d\TH:i:s\Z', $order['order_date']);

        // We are purposely not sending the shipping address and billing street address, because
        // we want to minimize the amount of private info we share with MailChimp, and because
        // that data will probably not be useful in MailChimp.

        $mailchimp_order['billing_address'] = array();

        $mailchimp_order['billing_address']['name'] =
            $order['billing_first_name'] . ' ' . $order['billing_last_name'];

        // Even though MailChimp does not technically require a street address, we have noticed
        // errors that eventually happen in other features of MailChimp if an address is passed
        // without a street address. So, we are going to just set a placeholder.  We don't want
        // to pass the actual street address, for privacy reasons, and because it should not
        // be necessary to have that info in MailChimp.
        
        $mailchimp_order['billing_address']['address1'] = '[omitted]';

        $mailchimp_order['billing_address']['city'] = $order['billing_city'];

        // If we found a state in the db, then send province name and code.
        if ($state) {
            $mailchimp_order['billing_address']['province'] = $state['name'];
            $mailchimp_order['billing_address']['province_code'] = $state['code'];

        // Otherwise we did not find a state in the db, so send the state that the customer entered
        // as the province name.
        } else {
            $mailchimp_order['billing_address']['province'] = $order['billing_state'];
        }

        // If there is a postal code, then set it.
        if ($order['billing_zip_code']) {
            $mailchimp_order['billing_address']['postal_code'] = $order['billing_zip_code'];

        // Otherwise there is no postal code, so set placeholder. We have to set a placeholder,
        // because MailChimp requires a postal code when it updates the member's address field, even
        // if a country does not have postal codes.  We don't know why MailChimp requires a postal
        // code for countries without postal codes.  If we don't set a placeholder then MailChimp
        // will respond with error. 
        } else {
            $mailchimp_order['billing_address']['postal_code'] = '[none]';
        }

        // If the country was found in the db, then send both the country name and code.
        if ($country) {
            $mailchimp_order['billing_address']['country'] = $country['name'];
            $mailchimp_order['billing_address']['country_code'] = $country['code'];

        // Otherwise the country was not found, so just send what is kept.
        } else {
            $mailchimp_order['billing_address'] += pg_mailchimp_country_unknown($order['billing_country']);
        }

        $sql_recurring_start_date = "";

        // If the payment service is not ClearCommerce, then prepare to get recurring order items
        // where start date is less than or equal to order date.
        if (
            (ECOMMERCE_CREDIT_DEBIT_CARD == FALSE)
            || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')
        ) {
            $sql_recurring_start_date = "OR (order_items.recurring_start_date <= '" . e(date('Y-m-d', $order['order_date'])) . "')";
        }

        $items = db_items("
            SELECT
                order_items.id,
                order_items.product_id,
                order_items.product_name,
                products.short_description,
                order_items.price,
                SUM(order_items.quantity) AS quantity
            FROM order_items
            LEFT JOIN products ON order_items.product_id = products.id
            WHERE
                (order_items.order_id = '" . e($order['id']) . "')
                AND
                (
                    (order_items.recurring_payment_period = '')
                    " . $sql_recurring_start_date . "
                )
            GROUP BY order_items.product_id
            ORDER BY order_items.id ASC");

        // An order with no line to send (only recurring items that start after the order date,
        // or a damaged order) is not posted, because MailChimp refuses an order without lines.
        // It is marked as synced: left unmarked it was read again by every run and, with Limit
        // Sync, such orders took the places of the orders after them in every batch.
        if (!$items) {
            db("UPDATE orders SET mailchimp_sync_timestamp = '" . e($timestamp) . "'
                WHERE id = '" . e($order['id']) . "'");
            continue;
        }

        $mailchimp_order['lines'] = array();

        foreach ($items as $item) {

            $product = array();
            $product['id'] = $item['product_id'];
            $product['name'] = $item['product_name'];
            $product['short_description'] = $item['short_description'];

            // Get the primary product group for this product, so we can determine if we should
            // attempt to use a variant for a select product group, or use a standalone product.
            $product_group = get_product_group_for_product(array('product' => $product));

            $mailchimp_product = array();

            // If the primary product group is a select group, then we want to check for a product
            // group and variant for this product, instead of using a standalone product.
            // A product deleted since the order, or in no group, has no group (false).
            if (is_array($product_group) && ($product_group['display_type'] == 'select')) {

                // Check if the product group exists in MailChimp.
                $mailchimp_product = array_finder($mailchimp_products, 'id', 'pg-' . $product_group['id']);

                // If a product was found in MailChimp, then look for a variant under that product,
                // that matches this order item's product.
                if ($mailchimp_product) {

                    $mailchimp_variant =
                        array_finder($mailchimp_product['variants'], 'id', $product['id']);

                    // If a variant was not found, then don't use this product.
                    if (!$mailchimp_variant) {
                        $mailchimp_product = array();
                    }
                }
            }

            // If a MailChimp product has not been found yet, then look for an existing standalone
            // product in MailChimp.
            if (!$mailchimp_product) {

                $mailchimp_product = array_finder($mailchimp_products, 'id', 'p-' . $product['id']);

                // If an existing standalone product was not found, then we need to create one.
                // This might happen, for example, if a product has been deleted in
                // liveSite since the order was completed, so the product might not exist in
                // MailChimp.  MailChimp requires that a product exist for all order items in an
                // order, so we have to create a product, in order to sync the order.

                if (!$mailchimp_product) {

                    // Refused earlier in this run: not asked, logged and mailed for each order.
                    if (isset($refused_products[$product['id']])) {
                        db("UPDATE orders SET mailchimp_sync_error = '1' WHERE id = '" . e($order['id']) . "'");
                        continue 2;
                    }

                    $mailchimp_product = array();

                    $mailchimp_product['id'] = 'p-' . $product['id'];

                    if ($product['short_description']) {
                        $mailchimp_product['title'] = $product['short_description'];
                    } else {
                        $mailchimp_product['title'] = $product['name'];
                    }

                    $mailchimp_product['description'] = '';

                    // The short description might be null if product has been deleted, so we need
                    // to check for this to avoid MailChimp error.
                    if ($product['short_description']) {
                        $mailchimp_product['description'] = $product['short_description'];
                    }

                    // MailChimp requires that we add one variant for standalone products.

                    $variant = array();
                    $variant['id'] = $product['id'];

                    if ($product['short_description']) {
                        $variant['title'] = $product['short_description'];
                    } else {
                        $variant['title'] = $product['name'];
                    }

                    $variant['sku'] = $product['name'];

                    $mailchimp_product['variants'] = array();
                    $mailchimp_product['variants'][] = $variant;

                    $response = mailchimp_request(array(
                        'method' => 'post',
                        'path' => '/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/products',
                        'data' => $mailchimp_product));

                    // MailChimp refuses this product, so it takes no order that has it: the
                    // order is marked, as a refused order is below, and the orders after it
                    // are sent. Returned from here, every later run stopped at the same order.
                    if (pg_mailchimp_row_refused($response)) {
                        $refused_products[$product['id']] = true;
                        db("UPDATE orders SET mailchimp_sync_error = '1' WHERE id = '" . e($order['id']) . "'");
                        continue 2;
                    }

                    if ($response['status'] == 'error') {
                        return $response;
                    }

                    // Add the new product to the $mailchimp_products array, so that we will know
                    // that the product now exists in MailChimp for other orders that might have
                    // that same product.
                    $mailchimp_products[] = $mailchimp_product;
                }
            }

            $line = array();

            $line['id'] = $item['id'];
            $line['product_id'] = $mailchimp_product['id'];
            $line['product_variant_id'] = $product['id'];
            $line['quantity'] = (int) $item['quantity'];
            $line['price'] = sprintf("%01.2lf", $item['price'] / 100);

            $mailchimp_order['lines'][] = $line;
        }

        // Send a request to MailChimp to create the order.
        $response = mailchimp_request(array(
            'method' => 'post',
            'path' => '/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/orders',
            'data' => $mailchimp_order));

        // A refused post of an order MailChimp already has (a run that stopped after posting
        // it and before marking it) is the order synced: without this check the refusal stopped
        // every later run at the same order.
        if ($response['status'] == 'error' and isset($response['mailchimp_response']['status'])
            and $response['mailchimp_response']['status'] == 400
        ) {

            $existing = mailchimp_request(array(
                'path' => '/ecommerce/stores/' . MAILCHIMP_STORE_ID . '/orders/' .
                    rawurlencode($order['id']) . '?fields=id',
                'quiet' => true));

            if ($existing['status'] == 'success') {
                $response = $existing;
            }
        }

        if ($response['status'] == 'error') {

            // If MailChimp responded with a 400 Invalid Resource error, then there is probably
            // something about the email address that MailChimp does not like, so mark order as
            // causing error, so we don't attempt to sync it again, so it won't error again. This is
            // necessary because MailChimp has various rules about email addresses.  For example,
            // MailChimp won't allow addresses like "example.@example.com" and "spam@example.com".

            if (
                isset($response['mailchimp_response']['status'], $response['mailchimp_response']['title'])
                and $response['mailchimp_response']['status'] == 400
                and $response['mailchimp_response']['title'] == 'Invalid Resource'
            ) {

                // Mark error for order.
                db("UPDATE orders SET mailchimp_sync_error = '1' WHERE id = '" . e($order['id']) . "'");

                // Skip to the next order.
                continue;

            // Otherwise, there is some other error, which might not even be related to the order
            // (e.g. invalid key), so abort sync by returning response.

            } else {
                return $response;
            }
        }

        // Remember that we have synced this order, so we don't try to do it again.
        db("UPDATE orders SET mailchimp_sync_timestamp = '" . e($timestamp) . "'
            WHERE id = '" . e($order['id']) . "'");

        log_activity(lang(array('string'=>'Order ({var:1}) was synced with MailChimp.','vars'=>$order['order_number'])) );

        $number_of_synced_orders++;

        // If there is not a SELF_GIFT merge field, then we are done with this order, so continue
        // to the next order.
        if (!$self_gift_field) {
            continue;
        }

        // Otherwise, there is a SELF_GIFT merge field, so deal with that. The merge field is used
        // in order to remember if a customer has ordered for him/herself (S), a gift recipient (G),
        // or both (B).

        // Get the current SELF_GIFT value for the member in MailChimp.

        $member_hash = md5(mb_strtolower($mailchimp_order['customer']['email_address']));

        $response = mailchimp_request(array(
            'path' => '/lists/' . MAILCHIMP_LIST_ID . '/members/' . $member_hash .
                '?fields=merge_fields',
            'quiet' => true));

        // If there was an error, then just skip to the next order.  Sometimes the member won't
        // exist for various reasons.  For example, if the customer misspells the email address
        // (e.g. hotmil.com instead of hotmail.com), then MailChimp won't create a member.
        if ($response['status'] == 'error') {
            continue;
        }

        $old_self_gift = pg_mailchimp_self_gift($response['mailchimp_response']);

        // If SELF_GIFT is already "B" (both), then we don't need to do anything.
        if ($old_self_gift == 'B') {
            continue;
        }

        // Get the SELF_GIFT value for just this order, from the names of its recipients.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

        $order_self_gift = pg_own_recipient_mix(db_values("SELECT ship_to_name FROM ship_tos WHERE order_id = '" . e($order['id']) . "'"));

        // Now determine the new SELF_GIFT value, when taking into account the old value.

        $new_self_gift = '';

        if (!$old_self_gift) {
            $new_self_gift = $order_self_gift;

        } else if ($old_self_gift == 'S' and $order_self_gift == 'S') {
            $new_self_gift = 'S';

        } else if ($old_self_gift == 'G' and $order_self_gift == 'G') {
            $new_self_gift = 'G';

        } else if ($old_self_gift == 'S' and $order_self_gift == 'G') {
            $new_self_gift = 'B';

        } else if ($old_self_gift == 'G' and $order_self_gift == 'S') {
            $new_self_gift = 'B';

        } else {
            $new_self_gift = $order_self_gift;
        }

        // If the SELF_GIFT value has changed, then update value for member in MailChimp.

        if ($new_self_gift != $old_self_gift) {

            $member = array();

            $member['merge_fields'] = array('SELF_GIFT' => $new_self_gift);

            $response = mailchimp_request(array(
                'method' => 'patch',
                'path' => '/lists/' . MAILCHIMP_LIST_ID . '/members/' . $member_hash,
                'data' => $member));

            if ($response['status'] == 'error') {
                return $response;
            }
        }
    }

    if ($number_of_synced_orders == 1) {
        $message = lang('1 Order was synced with MailChimp.');
    } else {
        $message = lang(array('string'=>'{var:1} Orders were synced with MailChimp.','vars'=>pg_format_number($number_of_synced_orders, 0)));
    }

    // We only need to log if there is more than one order because we have already logged above
    // for the individual order.  No need to log a redundant message for just one order.
    if ($number_of_synced_orders > 1) {
        log_activity($message);
    }

    return array(
        'status' => 'success',
        'message' => $message);
}

// Send any type of request to the MailChimp API.

function mailchimp_request($request) {

    // A request without a method is a GET without a body.
    list($method, $data) = pg_mailchimp_request_method_data($request);
    $path = $request['path'];

    // If the key was passed in the request, then use it.
    if (isset($request['key'])) {

        $key = $request['key'];

        // The data center after the dash in the key.
        $dc = pg_mailchimp_dc($key);

    // Otherwise the key was not passed in the request, so use values from settings.
    } else {

        $key = MAILCHIMP_KEY;
        $dc = MAILCHIMP_DC;
    }

    // Sometimes you might want to check if something exists, however you don't want to log and
    // send an email alert, if the item does not exist (404).  Set quiet to true to silence 404
    // errors.
    if (isset($request['quiet'])) {
        $quiet = $request['quiet'];
    } else {
        $quiet = false;
    }

    // A key without a data center names no Mailchimp host: nothing is sent,
    // so the key never reaches a host written into it.
    if ($dc === '') {
        return error_response(lang('Sorry, the API key is not valid') . '.');
    }

    $url = 'https://' . $dc . '.api.mailchimp.com/3.0' . $path;

    // pg_curl_run() sends this installation's User-Agent, goes through
    // PROXY_ADDRESS when set and applies pg_curl_tls(). HTTP/1.0 resolved
    // an issue where MailChimp sometimes returned an empty response to a
    // patch request that updates a product (cURL error 52, empty reply
    // from server); the cause is unknown.
    $options = array(
        'headers'         => array('Content-Type: application/json'),
        'userpwd'         => 'key:' . $key,
        'timeout'         => 30,
        'connect_timeout' => 30,
        'http_version'    => '1.0',
    );

    if (in_array($method, array('post', 'patch', 'put'), true)) {
        $options['body'] = json_encode($data);
    }

    $answer = pg_curl_run(in_array($method, array('post', 'delete', 'patch', 'put'), true) ? $method : 'get', $url, $options);

    $response = $answer['body'];

    $curl_errno = $answer['errno'];
    $curl_error = $answer['error'];

    $response_code = $answer['status'];

    // If there was a cURL problem (or no cURL at all: no answer, errno 0),
    // then log and return error.
    if ($curl_errno || $response_code === 0) {

        // The message is logged and mailed: it never carries the key.
        $message = pg_mailchimp_error_message(
            lang('MailChimp Error') . "\n" .
            lang('cURL Error Number') . ': ' . $curl_errno . '.' . "\n" .
            lang('cURL Error Message') . ': ' . $curl_error . '.',
            null, $request, $key);

        log_activity($message);

        mailchimp_email_error($message);

        return error_response($message);
    }

    $response = json_decode($response, true);

    if ($response_code < 200 or $response_code > 299) {
        
        // The message is logged and mailed: it never carries the key.
        $message = pg_mailchimp_error_message(
            lang('MailChimp Error') . ': ' . (isset($response['title']) ? $response['title'] : '') . '. ' . (isset($response['detail']) ? $response['detail'] : ''),
            $response, $request, $key);

        // If quiet is disabled (default) or the response code is not 404, then log and email error.
        if (!$quiet or $response_code != 404) {
            log_activity($message);
            mailchimp_email_error($message);
        }

        return array(
            'status' => 'error',
            'message' => $message,
            'mailchimp_response' => $response);
    }

    return array(
        'status' => 'success',
        'mailchimp_response' => $response);
}

// Read every page of a MailChimp list (pg_mailchimp_page_path()). Answers the request's error,
// or success with 'items' holding the rows under $list_key of all pages.

function mailchimp_request_all($path, $list_key) {

    $items = array();
    $offset = 0;

    while ($offset !== null) {

        $response = mailchimp_request(array('path' => pg_mailchimp_page_path($path, $offset)));

        if ($response['status'] == 'error') {
            $response['items'] = array();
            return $response;
        }

        $answer = $response['mailchimp_response'];

        if (is_array($answer) && isset($answer[$list_key]) && is_array($answer[$list_key])) {
            $items = array_merge($items, $answer[$list_key]);
        }

        $offset = pg_mailchimp_next_offset($answer, $list_key, $offset);
    }

    return array(
        'status' => 'success',
        'items' => $items);
}

// Used to send an email to a technical contact when a MailChimp error happens.

function mailchimp_email_error($message) {

    // If there is an email for a technical admin defined in config.php, then email that person.
    // The contact for the support or commerce email set in the site settings, may not be technical,
    // so it may not be appropriate to email them.
    if (defined('ADMIN_EMAIL_ADDRESS')) {
        $to = ADMIN_EMAIL_ADDRESS;

    } else if (ECOMMERCE_EMAIL_ADDRESS) {
        $to = ECOMMERCE_EMAIL_ADDRESS;

    }  else {
        $to = EMAIL_ADDRESS;
    }

    email(array(
        'to' => $to,
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => HOSTNAME_SETTING . ': '. lang('MailChimp Error'),
        'body' => $message));
}