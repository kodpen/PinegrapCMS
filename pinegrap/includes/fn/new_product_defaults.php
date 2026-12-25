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
 * not, as its goods are taxed when the card is spent, and it goes by e-mail,
 * so it is not shipped. Pure.
 *
 * @param bool $gift_card     whether the product is a gift card
 * @param bool $ships_nothing whether it is of another kind that is not shipped
 * @return array taxable, shippable, free_shipping, commissionable (bool), default_quantity (int)
 */
function pg_new_product_defaults($gift_card = false, $ships_nothing = false)
{
    return array(
        'taxable'          => !$gift_card,
        'shippable'        => !$gift_card && !$ships_nothing,
        'free_shipping'    => false,
        'commissionable'   => true,
        'default_quantity' => 1,
    );
}

/**
 * Whether a product of the Create Product form is shipped when the form did
 * not ask, because Shipping is off in Site Settings: as through every other
 * door, yes unless its kind ships nothing. Nothing is shipped while Shipping
 * is off, but a product stored as not shippable would stay so, unsaid, once
 * it is turned on: its buyers would be asked for no address. Pure.
 *
 * @param array $product the posted columns: gift_card, selection_type, grant_private_access
 * @return bool
 */
function pg_new_product_unasked_shippable($product)
{
    return pg_new_product_defaults(!empty($product['gift_card']),
        (strtolower((string) ($product['selection_type'] ?? '')) === 'donation') || !empty($product['grant_private_access']))['shippable'];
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
        'commissionable' => $defaults['commissionable'] ? '1' : '0', 'default_quantity' => $defaults['default_quantity'],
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
 * A donation and a product that opens a private folder (a download) ship
 * nothing. Pure.
 *
 * @param array $row          the row's cells, its yes/no cells read
 * @param array $column_names the products columns of the file: position => column
 * @return array column => value
 */
function pg_new_product_import_columns($row, $column_names)
{
    $cells = array();

    foreach (array_filter($column_names, 'is_string') as $position => $column) {
        $cells[$column] = isset($row[$position]) ? trim((string) $row[$position]) : '';
    }

    $defaults = pg_new_product_defaults(
        ($cells['gift_card'] ?? '') === '1',
        (strtolower($cells['selection_type'] ?? '') === 'donation') || (($cells['grant_private_access'] ?? '') === '1'));
    $columns = array('default_quantity' => (string) $defaults['default_quantity']);

    foreach (array('taxable', 'shippable', 'commissionable') as $name) {
        $columns[$name] = $defaults[$name] ? '1' : '0';
    }

    return array_diff_key($columns, $cells);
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

/**
 * What the import's result says of the new products given every shipping
 * zone, '' for none.
 *
 * @param int $count
 * @return string
 */
function pg_new_product_import_zones_text($count)
{
    if ($count <= 0) {
        return '';
    }

    return ($count === 1)
        ? lang('1 new product can be shipped to every shipping zone.')
        : lang(array('string' => '{var:1} new products can be shipped to every shipping zone.', 'vars' => array(pg_format_number($count, 0))));
}
