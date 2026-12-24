<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The day a product was added (2026.11.0): products.created_timestamp, the
 * Unix time its row was inserted, 0 when that is not known (a product older
 * than the column). Every INSERT of a product writes it and no UPDATE does;
 * a copied and an imported product get the moment of their own insert.
 * products.timestamp stays the time of the last change.
 *
 * Every reader and writer goes through these functions, which ask
 * pg_product_day_added_ready() first: files land before the upgrade adds the
 * column.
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
 * Whether the upgrade has added the column.
 *
 * @return bool
 */
function pg_product_day_added_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('products', 'created_timestamp');
}

/**
 * What a product insert written as SQL names for the column, each part
 * with its trailing comma; empty before the upgrade.
 *
 * @param bool|null $ready null: asks the schema
 * @return array 'columns' and 'values'
 */
function pg_product_day_added_insert_sql($ready = null)
{
    if (!(($ready === null) ? pg_product_day_added_ready() : $ready)) {
        return array('columns' => '', 'values' => '');
    }

    return array('columns' => 'created_timestamp,', 'values' => 'UNIX_TIMESTAMP(),');
}

/**
 * A products row about to be inserted, with the moment it is added: never the
 * one it may carry from the row it was prepared from.
 *
 * @param array     $product column => value
 * @param int       $now
 * @param bool|null $ready   null: asks the schema
 * @return array
 */
function pg_product_day_added_row($product, $now, $ready = null)
{
    unset($product['created_timestamp']);

    if (($ready === null) ? pg_product_day_added_ready() : $ready) {
        $product['created_timestamp'] = (int) $now;
    }

    return $product;
}

/**
 * The column in the list of a SELECT from products; before the upgrade a 0
 * under the same name, so the row always has the key.
 *
 * @param bool|null $ready null: asks the schema
 * @return string
 */
function pg_product_day_added_select_sql($ready = null)
{
    return (($ready === null) ? pg_product_day_added_ready() : $ready)
        ? 'products.created_timestamp'
        : '0 AS created_timestamp';
}

/**
 * A product's stored time as the day a designed widget prints, Y-m-d in the
 * site's own time zone (init.php sets it); empty when it is not known.
 *
 * @param mixed $timestamp
 * @return string
 */
function pg_product_day_text($timestamp)
{
    return ((int) $timestamp > 0) ? date('Y-m-d', (int) $timestamp) : '';
}
