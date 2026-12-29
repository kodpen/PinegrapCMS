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
 * Whether a line may hold this quantity: no more pieces than
 * pg_product_form_pieces() asks forms for when the form is asked once a
 * piece, so no piece is charged whose details nobody was asked for. Pure.
 *
 * @param int|string|null $form               products.form
 * @param string|null     $form_quantity_type products.form_quantity_type
 * @param int             $quantity           the quantity the line would hold
 * @return bool
 */
function pg_product_form_line_quantity_allowed($form, $form_quantity_type, $quantity)
{
    return ((int) $form !== 1) || ((string) $form_quantity_type !== 'One Form per Quantity')
        || ((int) $quantity <= pg_product_form_pieces($form_quantity_type, $quantity, 0));
}

/**
 * The one sentence every door shows for a line over that limit: the product,
 * the limit and what is done with the rest. A second order, not a second
 * line: add_order_item() joins the same product for the same recipient to
 * the line that is there. Plain text.
 *
 * @param array  $product name, short_description
 * @param string $reader  'staff' and 'quote' are the shop's own people: no
 *                        writing to the shop
 * @return string
 */
function pg_product_form_line_quantity_error(array $product, $reader = '')
{
    $vars = array(
        pg_tr_data_text(pg_product_store_name($product['short_description'] ?? '', $product['name'] ?? '')),
        pg_product_form_pieces('One Form per Quantity', PHP_INT_MAX, 0),
    );

    return in_array($reader, array('staff', 'quote'), true)
        ? lang(array('string' => '{var:1}: each piece has its own details to fill in, so one line holds at most {var:2} pieces. Lower the quantity and put the rest on a second order.', 'vars' => $vars))
        : lang(array('string' => '{var:1}: each piece has its own details to fill in, so one line holds at most {var:2} pieces. Lower the quantity and put the rest on a second order, or write to the shop.', 'vars' => $vars));
}

/**
 * Whether the product has a smaller limit of its own that is checked next,
 * so that limit speaks: in the cart, and in the cart a quote fills, its
 * maximum quantity or the stock it is sold from (check_quantity(),
 * check_inventory()), at the counter, which has no maximum, the stock alone,
 * counted as its next check counts it (local_sale_product_stock()): at the
 * till's own location. Pure but for that reader.
 *
 * @param array  $product maximum_quantity, inventory, inventory_quantity,
 *                        backorder; for 'staff' id and the total quantity
 * @param string $reader  'cart', 'quote', 'staff', or '' where nothing
 *                        is checked next
 * @param int|null $most  the limit it is held against, null for the forms
 *                        one line has
 * @return bool
 */
function pg_product_form_smaller_limit(array $product, $reader, $most = null)
{
    if ($reader === '') {
        return false;
    }

    $forms = $most ?? pg_product_form_pieces('One Form per Quantity', PHP_INT_MAX, 0);
    $maximum = ($reader === 'staff') ? 0 : (int) ($product['maximum_quantity'] ?? 0);

    if (($maximum > 0) && ($maximum < $forms)) {
        return true;
    }

    if (((int) ($product['inventory'] ?? 0) !== 1) || ((int) ($product['backorder'] ?? 0) === 1)) {
        return false;
    }

    if ($reader === 'staff') {
        require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');

        return local_sale_product_stock($product) < $forms;
    }

    return (int) ($product['inventory_quantity'] ?? 0) < $forms;
}

/**
 * Those of these lines or additions that ask for more pieces than one line
 * has forms for, as the sentence to show: of the product's own form, else of
 * a part of the set it is (pg_bundle_quantity_refusals()). An ordinary
 * quantity costs the one query that knows the sets.
 *
 * @param array  $lines  key => product_id, quantity
 * @param string $reader see pg_product_form_smaller_limit()
 * @return array key => sentence
 */
function pg_product_form_quantity_refusals(array $lines, $reader = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_piece_limit.php');
    $sets = pg_bundle_quantity_refusals($lines, $reader);
    $over = array();

    foreach ($lines as $key => $line) {
        if (!pg_product_form_line_quantity_allowed(1, 'One Form per Quantity', $line['quantity'])) {
            $over[$key] = (int) $line['product_id'];
        }
    }

    if (!$over) {
        return $sets;
    }

    // The counter counts its own location from the total
    // (pg_product_form_smaller_limit()), not what one web order can take.
    $stock = ($reader === 'staff') ? 'products.inventory_quantity' : pg_stock_web_sql('products');
    $products = array_column((array) db_items(
        "SELECT id, name, short_description, form, form_quantity_type, selection_type, maximum_quantity, inventory, " . $stock . " AS inventory_quantity, backorder
        FROM products
        WHERE (id IN (" . implode(',', array_unique($over)) . ")) AND (selection_type != 'donation')"), null, 'id');
    $refusals = array();

    foreach ($over as $key => $product_id) {
        $product = $products[$product_id] ?? null;

        if ($product && !pg_product_form_line_quantity_allowed($product['form'], $product['form_quantity_type'], $lines[$key]['quantity'])
            && !pg_product_form_smaller_limit($product, $reader)) {
            $refusals[$key] = pg_product_form_line_quantity_error($product, $reader);
        }
    }

    return $refusals + $sets;
}

/**
 * Why a page may not add this many pieces of a product, '' when it may. Asked
 * before the page's stock check: a stock of 110 would send the buyer back
 * with a figure that is refused as well.
 *
 * @param int|string $product_id
 * @param int|string $quantity
 * @return string
 */
function pg_product_form_add_refusal($product_id, $quantity)
{
    $refusals = pg_product_form_quantity_refusals(array(array('product_id' => $product_id, 'quantity' => $quantity)), 'cart');

    return (string) reset($refusals);
}

/**
 * The lines of a cart that hold more pieces than one line has forms for: a
 * cart filled before the limit, refused at checkout until the quantity is
 * lowered. A gift line is left out, as the buyer can not change its quantity.
 *
 * @param int|string $order_id
 * @return array line id => sentence
 */
function pg_product_form_lines_over_limit($order_id)
{
    return pg_product_form_quantity_refusals(array_column((array) db_items(
        "SELECT order_items.id, order_items.product_id, order_items.quantity
        FROM order_items
        WHERE (order_items.order_id = '" . (int) $order_id . "')
            AND (order_items.added_by_offer = '0')" . pg_order_item_active_sql()), null, 'id'));
}

/**
 * How many pieces of a placed line have no form of their own: those of an
 * order from before the limit that nobody was asked about. None when one
 * form speaks for the line or the order was asked nothing. Pure.
 *
 * @param string|null $form_quantity_type products.form_quantity_type today
 * @param int         $quantity the line's quantity
 * @param int         $forms    the forms the page shows for it
 * @return int
 */
function pg_product_form_pieces_without($form_quantity_type, $quantity, $forms)
{
    if (((string) $form_quantity_type !== 'One Form per Quantity') || ((int) $forms < 1)) {
        return 0;
    }

    return max(0, (int) $quantity - (int) $forms);
}

/**
 * The line a page or a print shows under the last form of such a line, ''
 * when every piece has its form. The three arguments are those of
 * pg_product_form_pieces_without(). Plain text.
 *
 * @param string|null $form_quantity_type
 * @param int         $quantity
 * @param int         $forms
 * @return string
 */
function pg_product_form_pieces_without_text($form_quantity_type, $quantity, $forms)
{
    $without = pg_product_form_pieces_without($form_quantity_type, $quantity, $forms);

    return ($without > 0)
        ? lang(array('string' => 'Pieces without their own details: {var:1} of {var:2}', 'vars' => array($without, (int) $quantity)))
        : '';
}

/**
 * pg_product_form_pieces_without_text() as the paragraph a page puts after
 * the line's last form, '' when every piece has its form.
 *
 * @param string|null $form_quantity_type
 * @param int         $quantity
 * @param int         $forms
 * @return string escaped HTML
 */
function pg_product_form_pieces_without_html($form_quantity_type, $quantity, $forms)
{
    $text = pg_product_form_pieces_without_text($form_quantity_type, $quantity, $forms);

    return ($text !== '') ? '<p class="product_form_pieces_without mt-3"><strong>' . h($text) . '</strong></p>' : '';
}

/**
 * The forms of a line for a custom layout, the same sentence added to the
 * last of them as an information field, which every layout already prints.
 *
 * @param array       $forms get_form_review_info() of each piece
 * @param string|null $form_quantity_type
 * @param int         $quantity
 * @param int         $number_of_forms
 * @return array
 */
function pg_product_form_reviews_with_pieces_without(array $forms, $form_quantity_type, $quantity, $number_of_forms)
{
    $html = pg_product_form_pieces_without_html($form_quantity_type, $quantity, $number_of_forms);

    if ($forms && ($html !== '')) {
        $forms[count($forms) - 1]['fields'][] = array('type' => 'information', 'information' => $html);
    }

    return $forms;
}

/**
 * How many forms a placed order shows for a line: none unless something was
 * answered on it, whatever became of the product since. Its form may be
 * switched off or the product deleted, and the buyer's answers are still the
 * order's; a form switched on after the sale asked this buyer nothing.
 *
 * @param int|string  $order_item_id
 * @param string|null $form_quantity_type products.form_quantity_type today
 * @param int         $quantity the line's quantity
 * @param array|null  $answered pg_product_form_order_answered() of the order,
 *                              for a page of many lines; null reads this one
 * @return int
 */
function pg_product_form_order_pieces($order_item_id, $form_quantity_type, $quantity, $answered = null)
{
    if ((int) $order_item_id <= 0) {
        return 0;
    }

    if ($answered === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
        $answered = array((int) $order_item_id => db_value("SELECT MAX(quantity_number) FROM form_data WHERE (order_item_id = '" . (int) $order_item_id . "')" . pg_form_data_part_sql(0)));
    }

    $answered = (int) ($answered[(int) $order_item_id] ?? 0);

    return ($answered > 0) ? pg_product_form_pieces($form_quantity_type, $quantity, $answered) : 0;
}

/**
 * The last piece answered of the own form of every line of an order that has
 * answers; what the parts of a bundle answered is pg_order_form_parts().
 *
 * @param int|string $order_id
 * @return array order item id => piece
 */
function pg_product_form_order_answered($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    return array_map('intval', array_column((array) db_items(
        "SELECT form_data.order_item_id, MAX(form_data.quantity_number) AS piece
        FROM order_items
        INNER JOIN form_data ON form_data.order_item_id = order_items.id
        WHERE order_items.order_id = '" . (int) $order_id . "'" . pg_form_data_part_sql(0) . "
        GROUP BY form_data.order_item_id"), 'piece', 'order_item_id'));
}

/**
 * The product form answers of an order line for the orders CSV: a heading
 * with every field answered on any of its pieces, then one row a piece, each
 * answer under its own field. Several values of one field are joined with a
 * comma, a File Upload answer shows its file's name, a rich text answer its
 * text. A piece without an answer keeps its (empty) row, so the third row is
 * the third piece. Reads nothing.
 *
 * @param array  $rows   form_data rows by piece, in the order to print:
 *                       quantity_number, form_field_id, name, data,
 *                       file_name, and those of pg_form_answer_text_sql()
 * @param string $indent the empty cells before the answers, with their comma
 * @param array|null $back pg_orders_units_back() of the line: a last column,
 *                       given_back, then says yes for each piece that came back
 * @return string '' for a line without answers
 */
function pg_product_form_pieces_csv(array $rows, $indent, $back = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');

    $columns = array();
    $pieces = array();

    foreach ($rows as $row) {
        $piece = max(1, (int) $row['quantity_number']);
        $field_id = (int) $row['form_field_id'];
        $data = pg_pfu_answer_text(pg_form_answer_text($row), $row['file_name'] ?? null);

        if (!isset($columns[$field_id])) {
            $columns[$field_id] = (string) $row['name'];
        }

        $before = $pieces[$piece][$field_id] ?? '';
        $pieces[$piece][$field_id] = ($before === '') ? $data : $before . ', ' . $data;
    }

    if (!$pieces) {
        return '';
    }

    $last = max(array_keys($pieces));
    $marks = array_filter(range(1, $last), function ($piece) use ($back, $last) {
        return $back && pg_order_piece_is_back($back, $piece, $last);
    });
    $csv = $indent . '"' . implode('","', array_merge(array_map('csv_cell', $columns), $marks ? array('given_back') : array())) . '"' . "\n";

    for ($piece = 1; $piece <= $last; $piece++) {
        $cells = array();

        foreach ($columns as $field_id => $name) {
            $cells[] = csv_cell($pieces[$piece][$field_id] ?? '');
        }

        if ($marks) {
            $cells[] = in_array($piece, $marks, true) ? 'yes' : '';
        }

        $csv .= $indent . '"' . implode('","', $cells) . '"' . "\n";
    }

    return $csv;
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
 * entry a field and piece: the lines' own, then those of the parts of its
 * sets. Lines saved for later are left out.
 *
 * @param int|string $order_id
 * @return array list of name (the field's control name), label, and product
 *               (its name) for a line's own field; a part's label names the part
 */
function pg_product_form_cart_missing($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    $out = array();

    $lines = db_items(
        "SELECT order_items.id, order_items.product_id, order_items.quantity, products.form_quantity_type, products.name AS code, " . pg_order_line_title_sql() . " AS title
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (products.form = '1')" . pg_order_item_active_sql('order_items') . "
        ORDER BY order_items.id");

    foreach ((array) $lines as $line) {
        $fields = (array) db_items(
            "SELECT id, type, name, label, required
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
        $asked = array_column($fields, null, 'id');

        foreach (pg_product_form_missing($fields, pg_product_form_pieces($line['form_quantity_type'], $line['quantity'], 0), $answers) as $missing) {
            $label = trim((string) $asked[$missing['field_id']]['label']);
            $out[] = array(
                'name' => 'order_item_' . (int) $line['id'] . '_quantity_number_' . $missing['piece'] . '_form_field_' . $missing['field_id'],
                'label' => ($label !== '') ? $label : (string) $asked[$missing['field_id']]['name'],
                'product' => pg_order_part_form_name(array('title' => (string) $line['title'], 'code' => (string) $line['code'], 'gone' => false), false),
            );
        }
    }

    return array_merge($out, pg_bundle_order_parts_missing($order_id));
}

/**
 * Those fields as the page that places the order tells them: a sentence for
 * each product or part and field, the last with the way back to the page that
 * asks them.
 *
 * @param int|string $order_id
 * @return array control name => escaped HTML
 */
function pg_product_form_missing_told($order_id)
{
    $told = array();

    foreach (pg_product_form_cart_missing($order_id) as $missing) {
        $told += array((isset($missing['product']) ? pg_tr_data_text($missing['product']) . ': ' : '') . pg_tr_label($missing['label']) => $missing['name']);
    }

    $errors = array();

    foreach ($told as $label => $name) {
        $errors[$name] = lang(array('string' => '{var:1} is required.', 'vars' => h($label)));
    }

    if ($errors && (($cart = pg_sw_cart_url()) !== '')) {
        $errors[$name] .= ' <a href="' . h($cart) . '">' . h(lang('Fill it in in the cart')) . '</a>';
    }

    return $errors;
}

/**
 * The names of the required fields a sold line has no answer for. The fields
 * of a variant set's products are deleted and made again when its form is
 * changed, so an answer counts for the field of its name too, and a piece
 * whose answers belong to no field of today was asked an older form. Pure.
 *
 * @param array $fields  field id => form_fields row, the optional ones too:
 *                       id, name, label, type, required
 * @param int   $pieces  pg_product_form_pieces()
 * @param array $answers form_data rows: quantity_number, form_field_id, name,
 *                       data, file_id
 * @return string[] each field once, in the order of the form
 */
function pg_product_form_sold_missing(array $fields, $pieces, array $answers)
{
    $ids = array_column($fields, 'id', 'name');
    $older = array();

    foreach ($answers as $n => $answer) {
        if (isset($fields[(int) $answer['form_field_id']])) {
            continue;
        }

        if (isset($ids[(string) $answer['name']])) {
            $answers[$n]['form_field_id'] = $ids[(string) $answer['name']];
        } else {
            $older[(int) $answer['quantity_number']] = true;
        }
    }

    $empty = array();

    foreach (pg_product_form_missing($fields, $pieces, $answers) as $missing) {
        if (!isset($older[$missing['piece']])) {
            $label = trim((string) $fields[$missing['field_id']]['label']);
            $empty[$missing['field_id']] = ($label !== '') ? $label : (string) $fields[$missing['field_id']]['name'];
        }
    }

    return array_values($empty);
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
 * @param int   $part   the part of a set whose fields these are, 0 for the
 *                      lines' own
 * @return void
 */
function pg_product_form_clear_unposted(array $posted, $part = 0)
{
    foreach ($posted as $order_item_id => $pieces) {
        $field_ids = (array) db_values(
            "SELECT form_fields.id
            FROM form_fields
            INNER JOIN order_items ON " . (($part > 0) ? "form_fields.product_id = '" . (int) $part . "'" : 'order_items.product_id = form_fields.product_id') . "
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
