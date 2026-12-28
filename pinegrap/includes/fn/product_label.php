<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a product's barcode label prints beside the code: its name, SKU,
 * price, attributes and main picture. Edit Product's Barcode card and the
 * products list's Print Barcode read the same answer here, so one product
 * has one label. The label itself is drawn by the label template
 * (PgBarcode.LabelEditor, assets/js/backend.src.js).
 *
 * Loaded where it is used, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_several.php');

/**
 * Whether a user may change the shop's label template: the commerce screens'
 * own rule, roles 0-2 or a basic user with manage_ecommerce. Site Settings >
 * Ecommerce > Store draws its button by it and the save_barcode_template
 * action asks it. Pure.
 *
 * @param array $user validate_user()
 * @return bool
 */
function pg_product_label_template_may_save($user)
{
    return ((int) ($user['role'] ?? 3) <= 2) || (($user['manage_ecommerce'] ?? false) == true);
}

/**
 * The label data of some products as they are stored, read at once for all
 * of them.
 *
 * @param array $product_ids
 * @return array id => array('sku', 'short_description', 'price',
 *               'attributes', 'productImageSrc'), plain text, not escaped
 */
function pg_product_label_data($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids) {
        return array();
    }

    $products = (array) db_items('SELECT id, name, short_description, price, image_name FROM products WHERE id IN (' . implode(',', $ids) . ')');
    $attributes = array();

    // The options the product is told apart by; an attribute it can have
    // several of and a "No Thanks" option are left out.
    foreach ((array) db_items('SELECT products_attributes_xref.product_id, products_attributes_xref.attribute_id, product_attribute_options.label
        FROM products_attributes_xref
        JOIN product_attribute_options ON product_attribute_options.id = products_attributes_xref.option_id
        WHERE products_attributes_xref.product_id IN (' . implode(',', $ids) . ')
            AND product_attribute_options.no_value = 0' . pg_product_attribute_several_sql('products_attributes_xref.attribute_id') . '
        ORDER BY products_attributes_xref.product_id, products_attributes_xref.sort_order') as $row) {
        $attributes[(int) $row['product_id']][] = pg_product_attribute_value_text($row['attribute_id'], (string) $row['label']);
    }

    $pictures = pg_product_pictures_read(array_column($products, 'image_name'));
    $labels = array();

    foreach ($products as $product) {
        $id = (int) $product['id'];
        $labels[$id] = array(
            'sku' => (string) $product['name'],
            'short_description' => (string) $product['short_description'],
            'price' => pg_product_label_price(
                $product['price'],
                defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '',
                defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''
            ),
            'attributes' => implode(', ', $attributes[$id] ?? array()),
            // '' for a picture whose file was deleted: the label leaves its
            // place empty.
            'productImageSrc' => pg_file_page_address(pg_product_picture_shown($product['image_name'], $pictures)),
        );
    }

    return $labels;
}

/**
 * A stored price as the label prints it: the shop's own currency with its
 * sign, its decimals and the site's separators, never a visitor's currency.
 * Plain text, as the label escapes it.
 *
 * @param int|string $price  products.price, in hundredths
 * @param string     $symbol the shop's currency sign, maybe an entity
 * @param string     $code   the shop's currency code
 * @return string
 */
function pg_product_label_price($price, $symbol, $code)
{
    return pg_money_text((int) $price / 100, (string) $symbol, '', (string) $code);
}
