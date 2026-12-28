<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product forms and gift cards of a classic cart, read once for all its
 * lines (get_shopping_cart.php, shopping_cart.php): the fields of the
 * products, the choices of the fields, the saved answers and gift card
 * details of every unit. Nothing is kept between calls: a caller reads after
 * the writes of its request and holds the result itself. Loaded by its
 * callers.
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
 * Ids as the text of an SQL list: whole numbers above 0, each once. '' when
 * none is left, and the caller then asks nothing (IN () is an error).
 *
 * @param array $ids
 * @return string
 */
function pg_cart_form_id_list($ids)
{
    $list = array();

    foreach ($ids as $id) {
        if ((int) $id > 0) {
            $list[(int) $id] = (int) $id;
        }
    }

    return implode(',', $list);
}

/**
 * The ids of the lines, or of their products, that have a product form.
 *
 * @param array  $items  order lines with their product's `form`
 * @param string $column 'id' or 'product_id'
 * @return array
 */
function pg_cart_form_item_ids($items, $column)
{
    $ids = array();

    foreach ($items as $item) {
        if (!empty($item['form'])) {
            $ids[] = $item[$column];
        }
    }

    return $ids;
}

/**
 * Rows by the value of one column, in the order they came.
 *
 * @param array  $rows
 * @param string $column
 * @return array value => rows
 */
function pg_cart_form_rows_by($rows, $column)
{
    $groups = array();

    foreach ($rows as $row) {
        $groups[$row[$column]][] = $row;
    }

    return $groups;
}

/**
 * The product form fields of several products, in form order.
 *
 * @param array $product_ids
 * @return array product id => form_fields rows
 */
function pg_cart_form_fields($product_ids)
{
    $ids = pg_cart_form_id_list($product_ids);

    if ($ids === '') {
        return array();
    }

    // form_type is pinned: a variant set's form template has product_id 0.
    return pg_cart_form_rows_by(db_items(
        "SELECT
            id,
            product_id,
            name,
            label,
            type,
            default_value,
            use_folder_name_for_default_value,
            multiple,
            required,
            size,
            maxlength,
            wysiwyg,
            `rows`, # Backticks for reserved word.
            cols,
            information,
            upload_folder_id,
            " . (pg_schema_has('form_fields', 'rules') ? 'rules' : 'NULL AS rules') . "
        FROM form_fields
        WHERE (product_id IN ($ids)) AND (form_type = 'product')
        ORDER BY sort_order, id"), 'product_id');
}

/**
 * The choices of the radio button, check box and pick list fields among the
 * fields of several products.
 *
 * @param array $fields_by_product pg_cart_form_fields()
 * @return array field id => rows of label, value, default_selected
 */
function pg_cart_form_options($fields_by_product)
{
    $field_ids = array();

    foreach ($fields_by_product as $fields) {
        foreach ($fields as $field) {
            if (in_array($field['type'], array('radio button', 'check box', 'pick list'), true)) {
                $field_ids[] = $field['id'];
            }
        }
    }

    $ids = pg_cart_form_id_list($field_ids);

    if ($ids === '') {
        return array();
    }

    return pg_cart_form_rows_by(db_items(
        "SELECT
            form_field_id,
            label,
            value,
            default_selected
        FROM form_field_options
        WHERE form_field_id IN ($ids)
        ORDER BY sort_order, id"), 'form_field_id');
}

/**
 * Saved answers by line and unit. A field with several values (check boxes,
 * a multiple pick list) has them as a list in `data`, any other its one value.
 *
 * @param array $rows form_data rows in id order: order_item_id,
 *                    quantity_number, form_field_id, data, type (the field's)
 * @return array line id => unit number => list of form_field_id, data, type
 */
function pg_cart_form_answer_groups($rows)
{
    $values = array();
    $types = array();

    foreach ($rows as $row) {
        $values[$row['order_item_id']][$row['quantity_number']][$row['form_field_id']][] = $row['data'];
        $types[$row['form_field_id']] = $row['type'];
    }

    $answers = array();

    foreach ($values as $order_item_id => $units) {
        foreach ($units as $quantity_number => $fields) {
            foreach ($fields as $form_field_id => $data) {
                $answers[$order_item_id][$quantity_number][] = array(
                    'form_field_id' => $form_field_id,
                    'data' => (count($data) > 1) ? $data : $data[0],
                    'type' => $types[$form_field_id],
                );
            }
        }
    }

    return $answers;
}

/**
 * The saved product form answers of several lines.
 *
 * @param array $order_item_ids
 * @return array pg_cart_form_answer_groups()
 */
function pg_cart_form_answers($order_item_ids)
{
    $ids = pg_cart_form_id_list($order_item_ids);

    if ($ids === '') {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    // The answers of a bundle's parts are not the line's own form's.
    return pg_cart_form_answer_groups(db_items(
        "SELECT
            form_data.order_item_id,
            form_data.quantity_number,
            form_data.form_field_id,
            form_data.data,
            form_fields.type
        FROM form_data
        LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
        WHERE form_data.order_item_id IN ($ids)" . pg_form_data_part_sql(0) . "
        ORDER BY form_data.id"));
}

/**
 * The saved gift card details of the gift card lines among several lines.
 *
 * @param array $items order lines with their product's `gift_card`
 * @return array line id => unit number => order_item_gift_cards row
 */
function pg_cart_form_gift_cards($items)
{
    $item_ids = array();

    foreach ($items as $item) {
        if (!empty($item['gift_card'])) {
            $item_ids[] = $item['id'];
        }
    }

    $ids = pg_cart_form_id_list($item_ids);

    if ($ids === '') {
        return array();
    }

    $gift_cards = array();

    foreach (db_items(
        "SELECT
            id,
            order_item_id,
            quantity_number,
            from_name,
            recipient_email_address,
            message,
            delivery_date
        FROM order_item_gift_cards
        WHERE order_item_id IN ($ids)
        ORDER BY id") as $row) {

        // A unit has one row; the first one counts.
        if (!isset($gift_cards[$row['order_item_id']][$row['quantity_number']])) {
            $gift_cards[$row['order_item_id']][$row['quantity_number']] = $row;
        }
    }

    return $gift_cards;
}

/**
 * Rows cut into lists that each fit one INSERT: at most $max_rows of them
 * and, unless one row alone is larger, $max_bytes of answers, so that long
 * texts stay under the server's max_allowed_packet.
 *
 * @param array $rows each with `data`
 * @param int   $max_rows
 * @param int   $max_bytes
 * @return array lists of rows
 */
function pg_cart_form_answer_chunks($rows, $max_rows = 200, $max_bytes = 250000)
{
    $chunks = array();
    $chunk = array();
    $bytes = 0;

    foreach ($rows as $row) {
        $length = strlen((string) $row['data']);

        if ($chunk && ((count($chunk) >= $max_rows) || ($bytes + $length > $max_bytes))) {
            $chunks[] = $chunk;
            $chunk = array();
            $bytes = 0;
        }

        $chunk[] = $row;
        $bytes += $length;
    }

    if ($chunk) {
        $chunks[] = $chunk;
    }

    return $chunks;
}

/**
 * Stores the product form answers of one line together.
 *
 * @param mixed $order_id
 * @param mixed $order_item_id
 * @param array $rows quantity_number, form_field_id, data, name, type
 * @param int   $part the part of a set they are for, 0 for the line's own form
 * @return bool false when a query failed
 */
function pg_cart_form_answers_store($order_id, $order_item_id, $rows, $part = 0)
{
    $part_column = ($part > 0) ? ', part_product_id' : '';
    $part_value = ($part > 0) ? ", '" . (int) $part . "'" : '';

    foreach (pg_cart_form_answer_chunks($rows) as $chunk) {
        $values = array();

        foreach ($chunk as $row) {
            array_push($values, (string) $order_id, (string) $order_item_id, (string) $row['quantity_number'],
                (string) $row['form_field_id'], (string) $row['data'], (string) $row['name'], (string) $row['type']);
        }

        $stored = db_q(
            "INSERT INTO form_data (
                order_id,
                order_item_id,
                quantity_number,
                form_field_id,
                data,
                name,
                type" . $part_column . ")
            VALUES " . implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?' . $part_value . ')')), $values);

        if (!$stored) {
            return false;
        }
    }

    return true;
}
