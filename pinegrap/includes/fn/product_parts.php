<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's options written whole: the rows of products_attributes_xref,
 * one option per attribute in the order given. The external API's product
 * update and a change applied in the Workspace write them through these, so
 * both leave the same rows. Its pictures: product_pictures_write.php.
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
 * The statements that put $rows in place of the ones $owner = $id has in a
 * table without a row id. The missing ones come first, in one statement, and
 * the ones no longer named go last: a refused write leaves every row there
 * was. Pure but for the escaping.
 *
 * @param string   $table
 * @param string   $owner
 * @param int      $id
 * @param string[] $keys the id columns that tell the rows of one owner apart
 * @param array[]  $rows column => value, without $owner, all with the same
 *                       columns; of two with the same ids the first counts
 * @param array[]  $held the rows stored now, at least their $keys
 * @return string[]
 */
function pg_attribute_rows_statements($table, $owner, $id, $keys, $rows, $held)
{
    $name = function ($row) use ($keys) {
        return implode(', ', array_map(function ($key) use ($row) { return (int) $row[$key]; }, $keys));
    };
    $here = "$owner = '" . (int) $id . "'";
    $held = array_flip(array_map($name, $held));
    $added = array();
    $set = array();
    $kept = array();

    foreach ($rows as $row) {
        $ids = $name($row);

        if (isset($kept[$ids])) {
            continue;
        }

        $kept[$ids] = '(' . $ids . ')';

        if (!isset($held[$ids])) {
            $added[] = "('" . (int) $id . "', '" . implode("', '", array_map('e', $row)) . "')";
            continue;
        }

        $values = array();

        foreach (array_diff_key($row, array_flip($keys)) as $column => $value) {
            $values[] = "$column = '" . e($value) . "'";
        }

        $set[] = "UPDATE $table SET " . implode(', ', $values) . " WHERE $here AND (" . implode(', ', $keys) . ") = " . $kept[$ids];
    }

    $gone = array_diff_key($held, $kept);

    return array_merge(
        $added ? array("INSERT INTO $table ($owner, " . implode(', ', array_keys(reset($rows))) . ") VALUES " . implode(', ', $added)) : array(),
        $set,
        array_map(function ($ids) use ($table, $here, $keys) {
            return "DELETE FROM $table WHERE $here AND (" . implode(', ', $keys) . ") = (" . $ids . ")";
        }, array_keys($gone)));
}

/**
 * The statements that rewrite a product's options, numbered in the order
 * given (pg_attribute_rows_statements()).
 *
 * @param int     $product_id
 * @param array   $pairs each attribute_id, option_id, and image_name where the
 *                       option has a picture of the product
 * @param array[] $held  the product's rows now: attribute_id, option_id, and
 *                       image_name where the table has it
 * @return string[]
 */
function pg_product_options_statements($product_id, $pairs, $held)
{
    $pictures = isset($held[0]['image_name']) || array_filter(array_column($pairs, 'image_name'), 'strlen');
    $rows = array();

    foreach (array_values($pairs) as $index => $pair) {
        $rows[] = array('attribute_id' => (int) $pair['attribute_id'], 'option_id' => (int) $pair['option_id'], 'sort_order' => $index + 1)
            + ($pictures ? array('image_name' => (string) ($pair['image_name'] ?? '')) : array());
    }

    return pg_attribute_rows_statements('products_attributes_xref', 'product_id', $product_id, array('attribute_id', 'option_id'), $rows, $held);
}

/**
 * Rewrites a product's options. An option that stays keeps its picture
 * unless the pair names one.
 *
 * @param int      $product_id
 * @param array    $pairs
 * @param callable $exec
 */
function pg_product_options_write($product_id, $pairs, $exec = 'db')
{
    $pictures = array();
    $ready = pg_product_attribute_kinds_ready();
    $held = (array) db_items("SELECT attribute_id, option_id" . ($ready ? ", image_name" : "") . " FROM products_attributes_xref WHERE product_id = '" . (int) $product_id . "'");

    foreach ($ready ? $held : array() as $row) {
        if ((string) $row['image_name'] !== '') {
            $pictures[(int) $row['attribute_id'] . ':' . (int) $row['option_id']] = array('image_name' => $row['image_name']);
        }
    }

    $pairs = array_map(function ($pair) use ($pictures) {
        return $pair + ($pictures[(int) $pair['attribute_id'] . ':' . (int) $pair['option_id']] ?? array());
    }, (array) $pairs);

    foreach (pg_product_options_statements($product_id, $pairs, $held) as $sql) {
        call_user_func($exec, $sql);
    }
}
