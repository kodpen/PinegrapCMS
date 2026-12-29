<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a product's barcode label prints beside the code: its name, SKU,
 * price, attributes, unit price, content and main picture. Edit Product's Barcode card and the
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
 *               'attributes', 'unit_price', 'content', 'productImageSrc'),
 *               plain text, not escaped
 */
function pg_product_label_data($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids) {
        return array();
    }

    $products = (array) db_items('SELECT id, name, short_description, price, image_name, gift_card, selection_type'
        . (pg_product_content_ready() ? ', content_amount, content_unit' : '') . ' FROM products WHERE id IN (' . implode(',', $ids) . ')');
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
    $notes = pg_product_label_notes($products);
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
            'unit_price' => $notes[$id]['unit_price'] ?? '',
            'content' => $notes[$id]['content'] ?? '',
            // '' for a picture whose file was deleted: the label leaves its
            // place empty.
            'productImageSrc' => pg_file_page_address(pg_product_picture_shown($product['image_name'], $pictures)),
        );
    }

    return $labels;
}

/**
 * The unit price ("$21.60 / l") and the content ("Content: 2.5 l") of the
 * products that have a content, as the product page tells them to a visitor
 * with no account and no offer code: at the offer price, in the shop's own
 * currency and in the site's source language, whoever prints the label. The
 * offers are read once for all, and only when a product needs them.
 *
 * @param array $products rows with id, price, gift_card, selection_type,
 *                        content_amount and content_unit
 * @return array id => array('unit_price', 'content'), plain text, '' for a
 *               unit price that cannot be told; no entry without a content
 */
function pg_product_label_notes($products)
{
    $sold = array_filter($products, function ($product) {
        return (($product['content_amount'] ?? null) !== null) && empty($product['gift_card']) && (($product['selection_type'] ?? '') !== 'donation');
    });

    if (!$sold) {
        return array();
    }

    $offers = get_discounted_product_prices(false);
    $step = pg_shop_money_step();

    return pg_site_lang(function () use ($sold, $offers, $step) {
        $notes = array();

        foreach ($sold as $product) {
            $id = (int) $product['id'];
            $price = (int) pg_round_to_step((int) round((float) ($offers[$id] ?? $product['price'])), $step);
            $unit_price = pg_unit_price($price, $product, $step);
            $notes[$id] = array(
                'unit_price' => ($unit_price === null) ? '' : pg_unit_price_text(pg_product_label_price(
                    $unit_price,
                    defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '',
                    defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''
                ), trim((string) $product['content_unit'])),
                'content' => pg_product_content_text($product),
            );
        }

        return $notes;
    });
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
