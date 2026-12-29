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

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

/**
 * Why a product is not put in the cart in this quantity, asked before the
 * write; what is asked with the line itself add_order_item() refuses. The
 * site's button and the storefront API ask here.
 *
 * @param int|string $product_id '' for none
 * @param int        $quantity
 * @param int        $held the units of it the cart holds, counted with them
 * @return array product (the row, null when it is not on sale), code ('',
 *               closed, forms, unavailable, short, preorder or amount) and
 *               message (HTML)
 */
function pg_add_to_cart_refusal($product_id, $quantity, $held = 0) {

    // The stock rule of the catalogue's add (catalog_detail.php): a product
    // that tracks stock with none left and no back orders, or a quantity past
    // its stock, is refused here rather than written as a line the cart then
    // takes out again.
    $product = ($product_id !== '') ? db_item(
        "SELECT id, name, short_description, selection_type, price, inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, backorder
        FROM products
        WHERE (id = '" . e($product_id) . "') AND (enabled = '1')") : null;
    $answer = function ($code, $message) use (&$product) {
        return array('product' => $product ?: null, 'code' => $code, 'message' => $message);
    };

    if (!$product) {
        return $answer('', '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

    // What only pages closed to the visitor list is not there.
    if (pg_catalog_product_closed($product_id)) {
        return $answer('closed', lang('Sorry, that product could not be added. The product might no longer exist or might have recently been disabled.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
    $form_refusal = pg_product_form_add_refusal($product_id, $quantity);

    if ($form_refusal !== '') {
        return $answer('forms', h($form_refusal));
    }

    $stock_refusal = pg_cart_add_stock_refusal($product, (int) $quantity + (int) $held);

    if ($stock_refusal === 'unavailable') {
        return $answer('unavailable', lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => array(h(pg_tr_data_text(pg_product_store_name($product['short_description'], $product['name'])))))));
    }

    if ($stock_refusal === 'short') {
        return $answer('short', lang(array('string' => 'Not enough stock. Available: {var:1}', 'vars' => array((int) $product['inventory_quantity']))));
    }

    // A pre-order takes no more than its limit.
    $preorder_refusal = pg_preorder_add_refusal($product_id, $quantity);

    if ($preorder_refusal !== '') {
        return $answer('preorder', $preorder_refusal);
    }

    // A donation without a price needs the amount box.
    if (pg_catalog_product_open_amount($product)) {
        return $answer('amount', lang('Please enter an amount.'));
    }

    return $answer('', '');
}

// Used by things like a myself upsell to add a product to the cart.  Only supports adding to myself
// recipient for now.

function add_to_cart($request) {

    // Nothing is sold while the shop is switched off.
    if (pg_shop_off()) {
        return error_response(lang('E-commerce is not enabled on this site.'));
    }

    // Nor while its prices are carried over to another base currency.
    if (pg_base_move_sale_held()) {
        return error_response(pg_base_move_sale_text());
    }

    // A browser that keeps no cookies gets a new session with every request:
    // each press would write an order nobody can reach and report success.
    // The script says so (it tried to write one), because a page from the
    // page cache sets no cookie and its first press may come without one.
    if ((($request['cookies'] ?? null) === false) && pg_request_sent_no_cookies($_COOKIE)) {
        return array('code' => 'cookies') + error_response(pg_session_refusal_message($_COOKIE));
    }

    // The quantity is optional: the storefront button sends none, which means one.
    // When it is present it has to be a whole number of at least one, otherwise
    // add_order_item() would store the cast value (0 for "-5" or "abc") as a cart line.
    $quantity = 1;

    if (isset($request['quantity']) && ($request['quantity'] !== '')) {

        // A list or an object ([2], {"a": 2}) is not a quantity either.
        if (
            !is_scalar($request['quantity'])
            || (preg_match('/^\d+$/', (string) $request['quantity']) == 0)
            || ((int) $request['quantity'] < 1)
        ) {
            return error_response(lang('Please enter a valid quantity.'));
        }

        $quantity = (int) $request['quantity'];
    }

    // The body is JSON, so any of these can arrive as a list, an object or
    // not at all. A product id that is not one value names no product; a
    // form or notice that is not text is left out, as when none is sent.
    $product_id = is_array($request['product'] ?? null) ? ($request['product']['id'] ?? '') : '';
    $product_id = (is_string($product_id) || is_int($product_id)) ? $product_id : '';
    $form_name = is_string($request['form'] ?? null) ? $request['form'] : '';
    $notice = is_string($request['notice'] ?? null) ? $request['notice'] : '';

    $check = pg_add_to_cart_refusal($product_id, $quantity);

    if ($check['message'] !== '') {
        return error_response($check['message']);
    }

    $stock_row = $check['product'];

    // A donation is one unit of an amount: its price times the quantity, in
    // the cart's market (catalog_detail.php). One without a price needs the
    // amount box, which this request has not: it would write a line of 0.
    $donation_amount = 0;

    if ($stock_row && ($stock_row['selection_type'] === 'donation')) {
        pg_market_cart_sync();
        $donation_amount = pg_market_cart_price($stock_row['price'], $product_id) * $quantity;
        $quantity = 1;
    }

    initialize_order();

    $item = array();

    $item['id'] = add_order_item($product_id, $quantity, $donation_amount, 'myself', '');

    $form = '';

    if ($form_name) {
        $form = new liveform($form_name);
    }

    if (!$item['id']) {

        $message = lang('Sorry, that product could not be added. The product might no longer exist or might have recently been disabled.');

        // A line over its quantity limit is refused with its own error.
        $quantity_refusal = pg_line_quantity_refusal_take();

        if ($quantity_refusal !== '') {
            $message = h($quantity_refusal);
        }

        if ($form) {
            $form->mark_error('', $message);
        }

        return error_response($message);
    }

    if ($form and $notice) {
        $form->add_notice(h($notice));
    }
    
    // Initialize arrays and counters
    $order_items = array();
    $order_total_raw = 0;   // raw numeric total (without symbol)
    $items_total = '0.00';
    $items_total_info = '';
    $items_quantity = 0;    // total quantity of items in cart
    
    if (isset($_SESSION['ecommerce']['order_id']) && ($_SESSION['ecommerce']['order_id'] ?? '') != '') {

        // Query to get all order items with product details
        $query =
            "SELECT
                order_items.id,
                order_items.product_id,
                order_items.quantity,
                order_items.price,
                products.name,
                products.required_product,
                products.recurring,
                products.recurring_schedule_editable_by_customer,
                products.start,
                products.number_of_payments,
                products.payment_period,
                products.form,
                products.form_quantity_type,
                products.gift_card,
                products.submit_form,
                products.submit_form_custom_form_page_id,
                products.submit_form_update,
                products.submit_form_update_where_field,
                products.submit_form_update_where_value,
                products.submit_form_quantity_type
            FROM order_items
            LEFT JOIN products ON order_items.product_id = products.id
            WHERE order_items.order_id = ?" . pg_order_item_active_sql();

        // As the cart page writes it: a market's cart as it is kept, any
        // other in the visitor's currency. Begun before the lines are read,
        // as it may price them again for the visitor's market.
        $cart_display = pg_market_cart_display_begin();

        // Execute query
        $result = db_q($query, array((string) ($_SESSION['ecommerce']['order_id'] ?? ''))) or output_error('Query failed.');

        // Loop through all items
        while ($row = mysqli_fetch_assoc($result)) {
            $order_items[] = $row;

            // Calculate raw total (price * quantity)
            $order_total_raw += ($row['price'] * $row['quantity']);

            // Add quantity to total items count
            $items_quantity += $row['quantity'];
        }

        // Format totals
        $items_total = number_format($order_total_raw / 100, 2, '.', ','); // without symbol
        $items_total_info = pg_visitor_money($order_total_raw / 100);
        pg_order_display_end($cart_display);
    }

    // Return response array
    return array(
        'status' => 'success',
        'item' => $item,
        'items' => $order_items,
        'items_total' => $items_total,           // numeric string without symbol
        'items_total_info' => $items_total_info, // formatted string with symbol
        'items_quantity' => $items_quantity      // total quantity of items in cart
    );
}