<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pieces of an order line that carry their own product form answers (the
 * text engraved on each of three cups): how many of them a page or a print
 * shows, and their rows in the orders CSV. Loaded by its callers.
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
 * How many pieces of an order line have a form to show: one per unit (at
 * most 100) or one for the line, as the product asks today, and never fewer
 * than the order was answered for - a form changed since to one per product
 * would hide every text but the first. An answer above the line's quantity
 * belongs to no piece. Pure.
 *
 * @param string|null $form_quantity_type products.form_quantity_type today
 * @param int         $quantity the line's quantity
 * @param int         $answered the highest quantity_number of its answers
 * @return int
 */
function pg_product_form_pieces($form_quantity_type, $quantity, $answered)
{
    $quantity = max(1, (int) $quantity);
    $asked = ((string) $form_quantity_type === 'One Form per Quantity') ? min(100, $quantity) : 1;

    return max($asked, min($quantity, (int) $answered));
}

/**
 * The product form answers of an order line for the orders CSV: a heading
 * with every field answered on any of its pieces, then one row a piece, each
 * answer under its own field. Several values of one field are joined with a
 * comma, a File Upload answer shows its file's name. A piece without an
 * answer keeps its (empty) row, so the third row is the third piece. Pure.
 *
 * @param array  $rows   form_data rows by piece, in the order to print:
 *                       quantity_number, form_field_id, name, data, file_name
 * @param string $indent the empty cells before the answers, with their comma
 * @return string '' for a line without answers
 */
function pg_product_form_pieces_csv(array $rows, $indent)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

    $columns = array();
    $pieces = array();

    foreach ($rows as $row) {
        $piece = max(1, (int) $row['quantity_number']);
        $field_id = (int) $row['form_field_id'];
        $data = pg_pfu_answer_text($row['data'], $row['file_name'] ?? null);

        if (!isset($columns[$field_id])) {
            $columns[$field_id] = (string) $row['name'];
        }

        $before = $pieces[$piece][$field_id] ?? '';
        $pieces[$piece][$field_id] = ($before === '') ? $data : $before . ', ' . $data;
    }

    if (!$pieces) {
        return '';
    }

    $csv = $indent . '"' . implode('","', array_map('csv_cell', $columns)) . '"' . "\n";

    for ($piece = 1; $piece <= max(array_keys($pieces)); $piece++) {
        $cells = array();

        foreach ($columns as $field_id => $name) {
            $cells[] = csv_cell($pieces[$piece][$field_id] ?? '');
        }

        $csv .= $indent . '"' . implode('","', $cells) . '"' . "\n";
    }

    return $csv;
}

/**
 * pg_product_form_pieces_csv() of a stored order line, its fields in the
 * order of the product's form.
 *
 * @param int|string $order_item_id
 * @param string     $indent
 * @return string
 */
function pg_product_form_pieces_export($order_item_id, $indent)
{
    if ((int) $order_item_id <= 0) {
        return '';
    }

    $rows = db_items(
        "SELECT
            form_data.quantity_number,
            form_data.form_field_id,
            " . pg_form_data_name_sql() . " AS name,
            form_data.data,
            files.name AS file_name
        FROM form_data
        LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
        LEFT JOIN files ON (files.id = form_data.file_id) AND (form_data.file_id > 0)
        WHERE form_data.order_item_id = '" . (int) $order_item_id . "'
        ORDER BY form_data.quantity_number, (form_fields.id IS NULL), form_fields.sort_order, form_data.id");

    return pg_product_form_pieces_csv((array) $rows, $indent);
}
