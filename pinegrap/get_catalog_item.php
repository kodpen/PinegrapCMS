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

// Prepares various info for a product or product group.

function get_catalog_item($request) {

    $item = $request['item'];

    // If this is a product group then get info for group.
    if ($item['type'] == 'product group') {

        $item_properties = db_item(
            "SELECT
                name,
                short_description,
                image_name,
                address_name,
                display_type
            FROM product_groups
            WHERE id = '" . e($item['id']) . "'");

    // Otherwise this is a product, so get info for product.
    } else {

        $item_properties = db_item(
            "SELECT
                name,
                short_description,
                image_name,
                price,
                selection_type,
                address_name,
                inventory,
                " . pg_stock_web_sql('products') . " AS inventory_quantity
            FROM products
            WHERE id = '" . e($item['id']) . "'");
    }

    if (!$item_properties) {
        return error_response('Sorry, that item could not be found.');
    }

    $item = array_merge($item, $item_properties);

    if ($item['type'] == 'product group' and $item['display_type'] == 'browse') {
        $item['url'] = $request['catalog_url'] . encode_url_path($item['address_name']);

    } else {
        $item['url'] = $request['catalog_detail_url'] . encode_url_path($item['address_name']);
    }

    // A list of items asks for the files of all of them at once and says so
    // with 'pictures_read' (get_cross_sell_items()).
    if (empty($request['pictures_read'])) {
        $item['image_name'] = pg_shop_picture($item['image_name'], ($item['type'] == 'product group') ? 0 : $item['id']);
    }

    $item['image_url'] = '';

    if ($item['image_name'] != '') {
        $item['image_url'] = pg_product_picture_url($item['image_name'], PATH);
    }

    if (isset($request['discounted_product_prices'])) {
        $discounted_product_prices = $request['discounted_product_prices'];
    } else {
        $discounted_product_prices = get_discounted_product_prices();
    }

    if ($item['type'] == 'product group') {
        $item['price_range'] = get_price_range($item['id'], $discounted_product_prices);
    }

    // Get the price or price range for output.
    $item['price_info'] = get_price_info(array(
        'item' => $item,
        'discounted_product_prices' => $discounted_product_prices));

    if ($item['type'] == 'product group') {
        $item['price_range']['smallest_price'] = $item['price_range']['smallest_price'] / 100;
        $item['price_range']['largest_price'] = $item['price_range']['largest_price'] / 100;
        $item['price_range']['original_price'] = $item['price_range']['original_price'] / 100;

    // Otherwise this is a product, so prepare price in dollars.
    } else {
        $item['price'] = $item['price'] / 100;
    }

    return array(
        'status' => 'success',
        'item' => $item);
}