<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a product copy takes along after its row, zones, groups and form
 * fields are written: a running pre-order, and the settings of the order
 * form's fields that the copy's column list does not name. The barcode is
 * the one thing taken back: it names one trade item. Called by every
 * screen that copies a product: Duplicate, Duplicate Products and Duplicate
 * Product Group.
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
 * The field settings the copies' column lists leave out. A File Upload field
 * without its folder and rule took no account of what the operator set for
 * the shoppers' files.
 *
 * @return string[]
 */
function pg_product_copy_field_columns()
{
    return array('upload_folder_id', 'rules', 'validation_regex', 'validation_message', 'translate_values');
}

/**
 * The copied fields that still need a setting of their original. A field and
 * its copy have the same name, type, label and place; two alike are paired
 * in id order. Pure.
 *
 * @param  array[]  $originals form_fields rows of the product copied, by id
 * @param  array[]  $copies    form_fields rows of the copy, by id
 * @param  string[] $columns
 * @return array[]  copy's field id => column => value, only what differs
 */
function pg_product_copy_field_changes($originals, $copies, $columns)
{
    $key = function ($field) {
        return json_encode(array((string) $field['name'], (string) $field['type'], (string) $field['label'], (int) $field['sort_order']));
    };

    $waiting = array();

    foreach ($copies as $copy) {
        $waiting[$key($copy)][] = $copy;
    }

    $changes = array();

    foreach ($originals as $original) {
        $name = $key($original);

        if (empty($waiting[$name])) {
            continue;
        }

        $copy = array_shift($waiting[$name]);

        foreach ($columns as $column) {
            // A column the upgrade has not added yet is in neither row.
            if (!array_key_exists($column, $original) || !array_key_exists($column, $copy)) {
                continue;
            }

            if ((string) $original[$column] !== (string) $copy[$column]) {
                $changes[(int) $copy['id']][$column] = $original[$column];
            }
        }
    }

    return $changes;
}

/**
 * The pre-order a copy starts with: the original's while it runs, none
 * otherwise. The copy keeps the back order switch the pre-order turned on,
 * so without the date it sold goods that are not there yet and said nothing
 * about when they ship. Pure.
 *
 * @param  array  $product preorder, preorder_date, inventory, inventory_quantity
 * @param  string $today   YYYY-MM-DD in the site's time zone
 * @return string the date, or '' for no pre-order
 */
function pg_product_copy_preorder_date($product, $today)
{
    return pg_preorder_active_date($product, $today);
}

/**
 * What the notice after copying adds when a copied product had a barcode.
 *
 * @param  int[]  $product_ids the products copied
 * @return string '' when none of them had one
 */
function pg_product_copy_barcode_notice($product_ids)
{
    $ids = array_filter(array_map('intval', (array) $product_ids));

    if (!$ids || ((int) db_value("SELECT COUNT(*) FROM products WHERE (gtin != '') AND (id IN (" . implode(', ', $ids) . "))") < 1)) {
        return '';
    }

    return ' ' . lang('The barcode (GTIN) was left empty, because a barcode names one product only.');
}

/**
 * Writes the parts above to a copy and empties its barcode.
 *
 * @param int $product_id     the product copied
 * @param int $new_product_id its copy
 */
function pg_product_copy_parts($product_id, $new_product_id)
{
    $product_id = (int) $product_id;
    $new_product_id = (int) $new_product_id;

    if (($product_id < 1) || ($new_product_id < 1) || ($product_id === $new_product_id)) {
        return;
    }

    // A GTIN names one trade item and the copy is another one.
    db("UPDATE products SET gtin = '' WHERE id = '" . $new_product_id . "'");

    if (pg_product_preorder_ready()) {
        // The copy takes the limit too and counts its own sales from none.
        $original = db_item("SELECT preorder, preorder_date, inventory, inventory_quantity" . (pg_preorder_limit_ready() ? ', preorder_limit' : '') . " FROM products WHERE id = '" . $product_id . "'");
        $date = pg_product_copy_preorder_date($original, pg_preorder_today());

        if ($date !== '') {
            db("UPDATE products SET preorder = '1', preorder_date = '" . e($date) . "'" . (isset($original['preorder_limit']) ? ", preorder_limit = '" . (int) $original['preorder_limit'] . "'" : '') . " WHERE id = '" . $new_product_id . "'");
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_fetch.php');
    pg_product_pictures_fetch_copy($product_id, $new_product_id);

    $fields = array();

    foreach (array($product_id, $new_product_id) as $id) {
        $rows = db_items("SELECT * FROM form_fields WHERE (product_id = '" . $id . "') AND (form_type = 'product') ORDER BY id");
        $fields[] = is_array($rows) ? $rows : array();
    }

    foreach (pg_product_copy_field_changes($fields[0], $fields[1], pg_product_copy_field_columns()) as $field_id => $values) {
        $set = array();

        foreach ($values as $column => $value) {
            $set[] = $column . ' = ' . (($value === null) ? 'NULL' : "'" . e($value) . "'");
        }

        db("UPDATE form_fields SET " . implode(', ', $set) . " WHERE id = '" . (int) $field_id . "'");
    }
}
