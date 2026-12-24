<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a new product starts with when nobody said. Every way of making a
 * product asks here: Create Product, Import Products, the external API and
 * its MCP tools, the Workspace, the import of another shop's files, supplier
 * feeds and the template catalogues. A copy keeps its source's values.
 *
 * Whether it is on sale is each way's own: Create Product and Import
 * Products start it on sale, the others off so that it can be looked at first.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The choices a new product starts with. It is taxable whether or not the
 * shop charges tax today: no tax is taken while Tax is off, and a product
 * stored untaxed would stay so, unsaid, once it is turned on. A gift card is
 * not, as its goods are taxed when the card is spent. Pure.
 *
 * @param bool $gift_card whether the product is a gift card
 * @return array taxable, shippable, free_shipping (bool), default_quantity (int)
 */
function pg_new_product_defaults($gift_card = false)
{
    return array(
        'taxable'          => !$gift_card,
        'shippable'        => true,
        'free_shipping'    => false,
        'default_quantity' => 1,
    );
}

/**
 * The products row a maker without a form lays its own values over. The long
 * text columns are NOT NULL without a default, so each is named: a row that
 * inserts only because the sql_mode is loose stops the day it is not. Pure.
 *
 * @param int $user_id who the product is made by
 * @return array column => value
 */
function pg_new_product_row($user_id)
{
    $defaults = pg_new_product_defaults();

    return array(
        'name' => '', 'enabled' => '0', 'price' => 0,
        'taxable' => $defaults['taxable'] ? '1' : '0', 'tax_rate' => null,
        'shippable' => $defaults['shippable'] ? '1' : '0', 'free_shipping' => $defaults['free_shipping'] ? '1' : '0',
        'default_quantity' => $defaults['default_quantity'],
        'title' => '', 'short_description' => '', 'full_description' => '', 'details' => '',
        'meta_description' => '', 'meta_keywords' => '', 'keywords' => '',
        'brand' => '', 'gtin' => '', 'mpn' => '', 'google_product_category' => '',
        'weight' => 0, 'length' => 0, 'width' => 0, 'height' => 0,
        'inventory' => '0', 'inventory_quantity' => 0,
        'user' => (int) $user_id, 'notes' => '', 'seo_analysis' => '', 'code' => '',
        'out_of_stock_message' => '', 'order_receipt_message' => '', 'add_comment_message' => '', 'gift_card_email_body' => '',
    );
}

/**
 * The columns Import Products writes on a new product because the file does
 * not have them. A column the file has is the row's own, an empty cell too.
 * Pure.
 *
 * @param array $column_names the products columns of the file
 * @param bool  $gift_card    whether the row is a gift card
 * @return array column => value
 */
function pg_new_product_import_columns($column_names, $gift_card)
{
    $defaults = pg_new_product_defaults($gift_card);

    return array_diff_key(
        array('taxable' => $defaults['taxable'] ? '1' : '0', 'default_quantity' => (string) $defaults['default_quantity']),
        array_flip(array_filter($column_names, 'is_string')));
}

/**
 * What the import's result says of the new products taxed for want of a
 * taxable column, '' for none.
 *
 * @param int $count
 * @return string
 */
function pg_new_product_import_taxed_text($count)
{
    if ($count <= 0) {
        return '';
    }

    return ($count === 1)
        ? lang('1 new product was marked Taxable, because the file has no taxable column.')
        : lang(array('string' => '{var:1} new products were marked Taxable, because the file has no taxable column.', 'vars' => array(pg_format_number($count, 0))));
}
