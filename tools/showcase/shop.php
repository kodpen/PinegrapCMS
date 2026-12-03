<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Showcase seed (tools/showcase/seed.php): the panel language, the team,
 * the catalogue, customers and orders.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

function sc_section_settings()
{
    $config = db_item("SELECT software_language, translation_source_language FROM config LIMIT 1");
    $old = (string) $config['software_language'];

    sc_state_set('language_before', $old);

    // The site's pages keep the language they are written in: without a
    // source language the panel language stands in for it, so the old one is
    // written there before the panel moves to English.
    if (((string) $config['translation_source_language'] === '') && ($old !== '') && ($old !== 'en')) {
        sc_sql("UPDATE config SET translation_source_language = '" . e($old) . "'");
    }

    sc_sql("UPDATE config SET software_language = 'en'");

    // Direct messages in the Workspace need the site's chat switched on.
    sc_state_set('chat_before', (int) db_value("SELECT chat_enabled FROM config LIMIT 1"));
    sc_sql("UPDATE config SET chat_enabled = 1");
    sc_say('  panel language: ' . $old . ' -> en');

    sc_base_currency_usd();

    return true;
}

// The seeded prices are US dollars: the dollar becomes the base currency
// through the panel's own save, which rebases the other rates.
function sc_base_currency_usd()
{
    $base = db_item("SELECT id, code FROM currencies WHERE base = 1 LIMIT 1");

    if (is_array($base) && ($base['code'] === 'USD')) {
        return;
    }

    if (!function_exists('pg_store_currency_save')) {
        require_once PG_FUNCTIONS_DIR . '/includes/fn/store_currencies.php';
    }

    sc_state_set('base_currency_before', is_array($base) ? (string) $base['code'] : '');

    $usd = (int) db_value("SELECT id FROM currencies WHERE code = 'USD' LIMIT 1");

    pg_store_currency_save($usd, array('name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => '1', 'base' => 1), sc_admin_id());
    sc_say('  base currency: ' . (is_array($base) ? $base['code'] : 'none') . ' -> USD');
}

function sc_section_team()
{
    $admin = sc_admin_id();
    $team = array();

    foreach (sc_data_team() as $key => $person) {
        list($first, $last, $title, $department, $role, $city) = $person;

        $username = strtolower($first . '.' . $last);
        $id = (int) db_value("SELECT user_id FROM user WHERE user_username = '" . e($username) . "' LIMIT 1");

        if (!$id) {
            $contact_id = sc_insert('contacts', array(
                'first_name'    => $first,
                'last_name'     => $last,
                'company'       => 'Northfield Studio',
                'title'         => $title,
                'department'    => $department,
                'business_city' => $city,
                'email_address' => strtolower($first) . '@example.com',
                'description'   => '',
                'user'          => $admin,
                'timestamp'     => time(),
            ));

            // A password nobody is told: the account is never signed into,
            // the seed writes in its name through the modules' functions.
            $id = create_member_user(array(
                'email'      => strtolower($first) . '@example.com',
                'username'   => $username,
                'password'   => bin2hex(random_bytes(24)),
                'contact_id' => $contact_id,
                'role'       => (string) $role,
            ));

            sc_say('  account: ' . $first . ' ' . $last . ' (' . $username . ', role ' . $role . ')');
        }

        // A User (role 3) is in the team through its Workspace rights.
        if ($role >= 3) {
            sc_sql("UPDATE user SET manage_workspace = 1, manage_workspace_assign = 1, manage_workspace_board = 1 WHERE user_id = '" . $id . "'");
        }

        $team[$key] = $id;
    }

    sc_state_set('team', $team);

    return true;
}

function sc_section_catalogue()
{
    $now = time();
    $admin = sc_admin_id();
    $root = (int) db_value("SELECT id FROM product_groups WHERE parent_id = 0 ORDER BY id LIMIT 1");

    if (!$root) {
        sc_say('  no root product group');
        return false;
    }

    $group_blank = array('full_description' => '', 'details' => '', 'meta_keywords' => '', 'seo_analysis' => '', 'code' => '');
    $product_blank = $group_blank + array('order_receipt_message' => '', 'notes' => '', 'out_of_stock_message' => '', 'add_comment_message' => '', 'gift_card_email_body' => '');

    $shop = sc_insert('product_groups', array(
        'name' => 'Shop', 'parent_id' => $root, 'sort_order' => 1, 'short_description' => 'Everything the studio sells',
        'display_type' => 'browse', 'enabled' => 1, 'address_name' => 'shop', 'user' => $admin, 'timestamp' => $now,
    ) + $group_blank);

    $products = 0;
    $order = 1;

    foreach (sc_data_catalogue() as $group_name => $group) {
        $group_id = sc_insert('product_groups', array(
            'name' => $group_name, 'parent_id' => $shop, 'sort_order' => $order++, 'short_description' => $group[0],
            'display_type' => 'browse', 'enabled' => 1, 'address_name' => sc_slug($group_name), 'user' => $admin, 'timestamp' => $now,
        ) + $group_blank);

        foreach ($group[1] as $position => $product) {
            list($name, $price, $stock, $shippable) = $product;

            $product_id = sc_insert('products', array(
                // The product's name is its stock code; the title people
                // read is the short description.
                'name'               => 'NS-' . (1001 + $products),
                'short_description'  => $name,
                'full_description'   => '<p>' . $name . '. Made in small batches, sent from the studio within two working days.</p>',
                'price'              => $price,
                'selection_type'     => 'quantity',
                'default_quantity'   => 1,
                'shippable'          => $shippable,
                'taxable'            => 1,
                'enabled'            => 1,
                'inventory'          => ($stock > 0) ? 1 : 0,
                'inventory_quantity' => $stock,
                'brand'              => 'Northfield Studio',
                'address_name'       => sc_slug($name),
                'custom_field_1'     => SC_TAG,
                'weight'             => $shippable ? (mt_rand(150, 3200) / 1000) : 0,
                'user'               => $admin,
                'timestamp'          => $now - (sc_rand(20, 420) * 86400),
            ) + $product_blank);

            sc_insert('products_groups_xref', array('product' => $product_id, 'product_group' => $group_id, 'sort_order' => $position));
            $products++;
        }
    }

    // Three products close to running out, for the stock figures.
    sc_sql("UPDATE products SET inventory_quantity = 3 WHERE (custom_field_1 = '" . SC_TAG . "') AND (short_description IN ('Wool Area Rug 120 x 180', 'Merino Crew Sweater'))");
    sc_sql("UPDATE products SET inventory_quantity = 0, out_of_stock = 1, out_of_stock_timestamp = " . ($now - 2 * 86400) . "
        WHERE (custom_field_1 = '" . SC_TAG . "') AND (short_description IN ('Waxed Cotton Backpack', 'Brass Fountain Pen'))");

    sc_say('  ' . $products . ' products in ' . ($order - 1) . ' groups');

    return true;
}

// The tax rate a country's orders carry, in percent.
function sc_tax_rate($country)
{
    $rates = array('GB' => 20, 'DE' => 19, 'FR' => 20, 'NL' => 21, 'ES' => 21, 'IT' => 22, 'SE' => 25, 'PL' => 23, 'AU' => 10, 'JP' => 10, 'CA' => 5, 'TR' => 20);

    return isset($rates[$country]) ? $rates[$country] : 0;
}

/**
 * A new customer: a contact row and the address their orders carry.
 *
 * @return array
 */
function sc_customer_new()
{
    $countries = sc_data_countries();
    $pairs = array();

    foreach ($countries as $code => $country) {
        $pairs[] = array($code, $country[0]);
    }

    $code = sc_weighted($pairs);
    $place = sc_pick($countries[$code][2]);
    $first = sc_pick(sc_data_first_names($code));
    $last = sc_pick(sc_data_last_names($code));

    $customer = array(
        'first' => $first, 'last' => $last, 'email' => sc_data_email($first, $last), 'country' => $code,
        'city' => $place[0], 'state' => $place[1], 'zip' => $place[2],
        'street' => sc_rand(2, 480) . ' ' . sc_pick(sc_data_streets($code)),
        'phone' => '+' . sc_rand(1, 90) . ' 555 01' . sc_rand(10, 99),
    );

    $customer['contact_id'] = sc_insert('contacts', array(
        'first_name' => $first, 'last_name' => $last, 'email_address' => $customer['email'],
        'business_address_1' => $customer['street'], 'business_city' => $customer['city'], 'business_state' => $customer['state'],
        'business_country' => $code, 'business_zip_code' => substr($customer['zip'], 0, 10), 'lead_source' => 'Shop',
        'description' => '', 'opt_in' => sc_chance(60) ? 1 : 0, 'timestamp' => time(),
    ));

    return $customer;
}

/**
 * Writes one order with its recipient, lines and tracking number.
 *
 * @param array  $customer sc_customer_new()
 * @param int    $time     when it was placed
 * @param string $status   complete, exported, cancelled or incomplete
 * @param bool   $shipped  whether its parcels have left
 * @param array  $products the seeded products
 * @param int    $number   the order number to give; 0 for none
 * @return int the order id
 */
function sc_order_write(array $customer, $time, $status, $shipped, array $products, $number)
{
    $source = sc_weighted(array_map(function ($row) {
        return array($row, $row[6]);
    }, sc_data_sources()));

    $reference = sc_reference_code();
    $rate = sc_tax_rate($customer['country']);

    $order_id = sc_insert('orders', array(
        'billing_first_name'      => $customer['first'],
        'billing_last_name'       => $customer['last'],
        'billing_email_address'   => $customer['email'],
        'billing_address_1'       => $customer['street'],
        'billing_city'            => $customer['city'],
        'billing_state'           => $customer['state'],
        'billing_zip_code'        => $customer['zip'],
        'billing_country'         => $customer['country'],
        'billing_phone_number'    => $customer['phone'],
        'order_number'            => $number ? $number : null,
        'order_date'              => $time,
        'last_modified_timestamp' => $time,
        'paid_at'                 => ($status === 'incomplete') ? 0 : $time,
        'contact_id'              => $customer['contact_id'],
        'reference_code'          => $reference,
        'status'                  => $status,
        'type'                    => 'online',
        'payment_method'          => sc_weighted(array(array('Credit/Debit Card', 72), array('PayPal Checkout', 22), array('Offline Payment', 6))),
        'currency_code'           => 'USD',
        'http_referer'            => $source[0],
        'utm_source'              => $source[3],
        'utm_medium'              => $source[4],
        'utm_campaign'            => $source[5],
        'custom_field_1'          => SC_TAG,
        'transaction_id'          => 'TX' . strtoupper(substr(md5($reference), 0, 12)),
        'billing_complete'        => 1,
        'opt_in'                  => sc_chance(55) ? 1 : 0,
        'subtotal'                => 0,
        'tax'                     => 0,
        'total'                   => 0,
    ));

    // The lines first, to know whether anything is sent by post.
    $lines = array();
    $wanted = sc_weighted(array(array(1, 44), array(2, 31), array(3, 17), array(4, 8)));

    while (count($lines) < $wanted) {
        $product = sc_pick($products);

        if (isset($lines[$product['id']])) {
            $wanted--;
            continue;
        }

        $lines[$product['id']] = array($product, sc_weighted(array(array(1, 74), array(2, 19), array(3, 7))));
    }

    $posted = false;

    foreach ($lines as $line) {
        $posted = $posted || ((int) $line[0]['shippable'] === 1);
    }

    $shipping = 0;
    $ship_to_id = 0;

    if ($posted) {
        $abroad = ($customer['country'] !== 'US');
        $shipping = sc_weighted($abroad ? array(array(1490, 55), array(2490, 30), array(0, 15)) : array(array(0, 40), array(590, 40), array(1290, 20)));
        $method = db_item("SELECT id, code FROM shipping_methods ORDER BY id LIMIT 1");

        $ship_to_id = sc_insert('ship_tos', array(
            'order_id'             => $order_id,
            'ship_to_name'         => $customer['first'] . ' ' . $customer['last'],
            'first_name'           => $customer['first'],
            'last_name'            => $customer['last'],
            'address_1'            => $customer['street'],
            'city'                 => $customer['city'],
            'state'                => $customer['state'],
            'zip_code'             => $customer['zip'],
            'country'              => $customer['country'],
            'phone_number'         => $customer['phone'],
            'shipping_method_id'   => $method ? (int) $method['id'] : 0,
            'shipping_method_code' => $method ? (string) $method['code'] : '',
            'shipping_cost'        => $shipping,
            'complete'             => 1,
            'address_type'         => 'residential',
            'ship_date'            => date('Y-m-d', $time + 86400),
            'packages'             => '',
        ));
    }

    $subtotal = 0;
    $tax_sum = 0;

    foreach ($lines as $line) {
        list($product, $quantity) = $line;

        $by_post = ((int) $product['shippable'] === 1);
        $price = (int) $product['price'];

        // Tax is charged on the line and rounded once per line.
        $line_tax = (int) round($price * $quantity * $rate / 100);

        sc_insert('order_items', array(
            'order_id'         => $order_id,
            'ship_to_id'       => $by_post ? $ship_to_id : 0,
            'product_id'       => (int) $product['id'],
            'product_name'     => $product['name'],
            'quantity'         => $quantity,
            'shipped_quantity' => ($by_post && $shipped) ? $quantity : 0,
            'price'            => $price,
            'tax'              => 0,
            'tax_total'        => $line_tax,
            'tax_rate'         => $rate,
            'tax_country'      => $customer['country'],
            'shipping'         => 0,
        ));

        $subtotal += $price * $quantity;
        $tax_sum += $line_tax;
    }

    $discount = sc_chance(13) ? (int) round($subtotal * 0.10) : 0;

    // A discount lowers the base the tax is charged on, as at checkout.
    $tax = $tax_sum;

    if (($discount > 0) && ($subtotal > 0)) {
        $tax = max(0, $tax_sum - (int) round($tax_sum * ($discount / $subtotal)));
    }

    $total = $subtotal + $tax + $shipping - $discount;

    sc_sql("UPDATE orders SET subtotal = " . $subtotal . ", tax = " . $tax . ", discount = " . $discount . ", shipping = " . $shipping . ", total = " . $total
        . (($discount > 0) ? ", special_offer_code = 'WELCOME10'" : '')
        . (($status === 'cancelled') ? ", cancelled_at = " . ($time + sc_rand(1800, 90000)) . ", cancellation_reason = 'Ordered twice by mistake'" : '')
        . " WHERE id = " . $order_id);

    if ($posted && $shipped && in_array($status, array('complete', 'exported'), true)) {
        $left = $time + sc_rand(20, 46) * 3600;
        $arrived = $left + sc_rand(2, 7) * 86400;
        $delivered = ($arrived < time());

        sc_insert('shipping_tracking_numbers', array(
            'order_id'     => $order_id,
            'ship_to_id'   => $ship_to_id,
            'number'       => '1Z' . strtoupper(substr(md5($reference . 'x'), 0, 16)),
            'status'       => $delivered ? 'delivered' : 'in_transit',
            'status_at'    => $delivered ? $arrived : $left,
            'shipped_at'   => $left,
            'delivered_at' => $delivered ? $arrived : 0,
            'created_at'   => $left,
            'source'       => 'manual',
        ));
    }

    return $order_id;
}

function sc_seeded_products()
{
    return db_items("SELECT id, name, price, shippable FROM products WHERE (custom_field_1 = '" . SC_TAG . "') AND (enabled = 1)");
}

function sc_next_order_number($advance = 0)
{
    $next = max(1, (int) db_value("SELECT next_order_number FROM next_order_number LIMIT 1"));

    if ($advance > 0) {
        sc_sql("UPDATE next_order_number SET next_order_number = " . ($next + $advance));
    }

    return $next;
}

function sc_section_orders()
{
    $products = sc_seeded_products();

    if (!$products) {
        sc_say('  no seeded products: run the catalogue section first');
        return false;
    }

    $days = 425;
    $moments = array();

    // More orders towards today, fewer at weekends; the last two days are
    // left to the section "fresh".
    while (count($moments) < 560) {
        $back = 2 + (int) floor(($days - 2) * pow(mt_rand(0, 10000) / 10000, 1.45));
        $time = sc_moment($back);

        if (((int) date('N', $time) >= 6) && sc_chance(35)) {
            continue;
        }

        $moments[] = $time;
    }

    sort($moments);

    $customers = array();
    $number = sc_next_order_number();
    $first_number = $number;

    foreach ($moments as $time) {
        // Four customers in ten have ordered before.
        $customer = ($customers && sc_chance(40)) ? sc_pick($customers) : sc_customer_new();
        $customers[$customer['contact_id']] = $customer;

        $status = sc_weighted(array(array('complete', 84), array('exported', 8), array('cancelled', 4), array('incomplete', 4)));
        $age = time() - $time;

        // Parcels older than three days have left; a few of the last days wait.
        $shipped = ($age > 3 * 86400) || sc_chance(30);

        sc_order_write($customer, $time, $status, $shipped, $products, ($status === 'incomplete') ? 0 : $number);

        if ($status !== 'incomplete') {
            $number++;
        }
    }

    sc_next_order_number($number - $first_number);
    sc_say('  ' . count($moments) . ' orders from ' . count($customers) . ' customers, numbers ' . $first_number . '-' . ($number - 1));

    return true;
}
