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
 * How many product forms an order's page or e-mail draws for a line: the
 * pieces of a product that has a form today, or that the order was answered
 * for although the form was switched off or the product deleted since. Pure.
 *
 * @param int|string|null $form products.form today, null for a deleted product
 * @param string|null     $form_quantity_type products.form_quantity_type today
 * @param int             $quantity the line's quantity
 * @param int|string|null $answered pg_product_form_answered()
 * @return int 0 for a line without a form
 */
function pg_product_form_line_pieces($form, $form_quantity_type, $quantity, $answered)
{
    if (((int) $form !== 1) && ((int) $answered <= 0)) {
        return 0;
    }

    return pg_product_form_pieces($form_quantity_type, $quantity, (int) $answered);
}

/**
 * The highest piece an order line was answered for.
 *
 * @param int|string $order_item_id
 * @return int 0 for a line without answers
 */
function pg_product_form_answered($order_item_id)
{
    if ((int) $order_item_id <= 0) {
        return 0;
    }

    return (int) db_value("SELECT MAX(quantity_number) FROM form_data WHERE order_item_id = '" . (int) $order_item_id . "'");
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

/**
 * Which options of a pick list, a radio button or a check box group the
 * stored answer chose. A field with several choices is stored one row a
 * value (the classic cart, the express order) or as one row with the values
 * joined by ", " or "|" (the designed cart); an option may hold a comma
 * itself ("Gold, 24 carat"), so the longest option is looked for first and
 * taken out of the text. Pure.
 *
 * @param array $stored  the values of the field's form_data rows
 * @param array $options the field's option values
 * @param bool  $several the field takes more than one choice
 * @return array option value => true
 */
function pg_product_form_chosen(array $stored, array $options, $several)
{
    $chosen = array();
    $options = array_map('strval', $options);
    $stored = array_map('strval', $stored);

    if (!$several) {
        $value = $stored ? end($stored) : '';

        return in_array($value, $options, true) ? array($value => true) : array();
    }

    usort($options, function ($a, $b) {
        return strlen($b) - strlen($a);
    });

    foreach ($stored as $value) {
        if (in_array($value, $options, true)) {
            $chosen[$value] = true;
            continue;
        }

        foreach ($options as $option) {
            $pattern = '/(?:^|[,|])\s*' . preg_quote(trim($option), '/') . '\s*(?=$|[,|])/u';

            if ((trim($option) !== '') && (preg_match($pattern, $value) === 1)) {
                $chosen[$option] = true;
                $value = (string) preg_replace($pattern, '|', $value, 1);
            }
        }
    }

    return $chosen;
}

/**
 * The required fields of a line's product form that a piece leaves without
 * an answer. Pure.
 *
 * @param array $fields  form_fields rows: id, type, required
 * @param int   $pieces  pg_product_form_pieces()
 * @param array $answers form_data rows: quantity_number, form_field_id, data,
 *                       file_id
 * @return array list of piece, field_id in the order of the form
 */
function pg_product_form_missing(array $fields, $pieces, array $answers)
{
    $given = array();

    foreach ($answers as $answer) {
        if ((trim((string) $answer['data']) !== '') || ((int) ($answer['file_id'] ?? 0) > 0)) {
            $given[(int) $answer['quantity_number']][(int) $answer['form_field_id']] = (int) ($answer['file_id'] ?? 0);
        }
    }

    $missing = array();

    for ($piece = 1; $piece <= (int) $pieces; $piece++) {
        foreach ($fields as $field) {
            if (empty($field['required']) || ((string) $field['type'] === 'information')) {
                continue;
            }

            $id = (int) $field['id'];

            // An upload answered as text before files were kept holds none.
            if (!isset($given[$piece][$id]) || (((string) $field['type'] === 'file upload') && ($given[$piece][$id] <= 0))) {
                $missing[] = array('piece' => $piece, 'field_id' => $id);
            }
        }
    }

    return $missing;
}

/**
 * The required product form fields a cart's lines still leave empty, one
 * entry a field and piece. Lines saved for later are left out.
 *
 * @param int|string $order_id
 * @return array list of name (the field's control name), label
 */
function pg_product_form_cart_missing($order_id)
{
    $out = array();

    $lines = db_items(
        "SELECT order_items.id, order_items.product_id, order_items.quantity, products.form_quantity_type
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (products.form = '1')" . pg_order_item_active_sql('order_items') . "
        ORDER BY order_items.id");

    foreach ((array) $lines as $line) {
        $fields = (array) db_items(
            "SELECT id, type, label, required
            FROM form_fields
            WHERE (product_id = '" . (int) $line['product_id'] . "') AND (form_type = 'product') AND (required = '1')
            ORDER BY sort_order, id");

        if (!$fields) {
            continue;
        }

        $answers = (array) db_items(
            "SELECT quantity_number, form_field_id, data, file_id
            FROM form_data
            WHERE (order_item_id = '" . (int) $line['id'] . "') AND (form_id = '0')");
        $labels = array_column($fields, 'label', 'id');

        foreach (pg_product_form_missing($fields, pg_product_form_pieces($line['form_quantity_type'], $line['quantity'], 0), $answers) as $missing) {
            $out[] = array(
                'name' => 'order_item_' . (int) $line['id'] . '_quantity_number_' . $missing['piece'] . '_form_field_' . $missing['field_id'],
                'label' => (string) $labels[$missing['field_id']],
            );
        }
    }

    return $out;
}

/**
 * Whether the page the cart's Checkout opens asks for the product forms
 * itself, as an express order does.
 *
 * @param string $checkout_to the page's path on the site
 * @return bool false for a page that is not known
 */
function pg_product_form_asked_at_checkout($checkout_to)
{
    $path = (string) strtok((string) $checkout_to, '?#');

    if (($path === '') || (strpos($path, PATH) !== 0)) {
        return false;
    }

    $page_id = (int) db_value("SELECT page_id FROM page WHERE page_name = '" . e(rawurldecode(substr($path, strlen(PATH)))) . "' LIMIT 1");

    return pg_checkout_page_is_express($page_id);
}

/**
 * Empties the answers of check boxes and multiple pick lists that a save of
 * the cart did not post although it posted the piece's other fields: a
 * browser sends nothing for a group with every choice taken off.
 *
 * @param array $posted order item id => piece => field id => true
 * @return void
 */
function pg_product_form_clear_unposted(array $posted)
{
    foreach ($posted as $order_item_id => $pieces) {
        $field_ids = (array) db_values(
            "SELECT form_fields.id
            FROM form_fields
            INNER JOIN order_items ON order_items.product_id = form_fields.product_id
            WHERE (order_items.id = '" . (int) $order_item_id . "') AND (form_fields.form_type = 'product')
                AND ((form_fields.type = 'check box') OR ((form_fields.type = 'pick list') AND (form_fields.multiple = '1')))");

        foreach ($pieces as $piece => $fields) {
            $gone = array_diff(array_map('intval', $field_ids), array_keys($fields));

            if ($gone) {
                db("DELETE FROM form_data WHERE (order_item_id = '" . (int) $order_item_id . "') AND (form_id = '0') AND (file_id = '0')
                    AND (quantity_number = '" . (int) $piece . "') AND (form_field_id IN (" . implode(',', $gone) . "))");
            }
        }
    }
}
