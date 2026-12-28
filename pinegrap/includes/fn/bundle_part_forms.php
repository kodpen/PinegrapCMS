<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product forms of the products inside a bundle: an
 * answer keeps the part it belongs to (form_data.part_product_id, 0 for the
 * line's own form), and its quantity_number counts within the part over the
 * whole line - a bundle of two cups bought twice has the cup's pieces 1 to 4.
 *
 * pg_order_form_parts() is the one reader of an order's forms by part: the
 * line's own first, then the parts in the order the sale kept them. Every
 * page, print and answer that shows a part's form takes it from here; a
 * reader of a line's own answers leaves the parts' out with
 * pg_form_data_part_sql(0).
 *
 * pg_bundle_order_part_forms() is the other side: what the sets of an order
 * still open ask as they are now, for both carts and both Express Orders.
 * Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_form_reads.php');

/**
 * Whether answers know their part; not until the upgrade added the column.
 *
 * @return bool
 */
function pg_form_data_part_ready()
{
    return pg_schema_has('form_data', 'part_product_id');
}

/**
 * The condition that keeps the answers of one part, or with 0 the line's own,
 * with its AND in front. Before the upgrade every answer is a line's own.
 *
 * @param int|string $part  product id, 0 for the line's own form
 * @param string     $table form_data or its alias
 * @return string
 */
function pg_form_data_part_sql($part, $table = 'form_data')
{
    if (!pg_form_data_part_ready()) {
        return ((int) $part > 0) ? ' AND (1 = 0)' : '';
    }

    return ' AND (' . $table . ".part_product_id = '" . (int) $part . "')";
}

/**
 * The column of an answer's part for a SELECT, named part_product_id.
 *
 * @param string $table form_data or its alias
 * @return string
 */
function pg_form_data_part_column_sql($table = 'form_data')
{
    return (pg_form_data_part_ready() ? $table . '.part_product_id' : '0') . ' AS part_product_id';
}

/**
 * What puts a line's own answers first and then its parts' in the order the
 * sale kept them, for the ORDER BY of a query over form_data; '' before the
 * upgrade.
 *
 * @return string with its comma at the end
 */
function pg_form_data_part_order_sql()
{
    if (!pg_form_data_part_ready()) {
        return '';
    }

    return "IF(form_data.part_product_id = 0, 0, " . (pg_schema_has('order_item_components')
        ? "COALESCE((SELECT MIN(order_item_components.id) FROM order_item_components
            WHERE (order_item_components.order_item_id = form_data.order_item_id) AND (order_item_components.product_id = form_data.part_product_id)), 4294967295)"
        : '1') . "), form_data.part_product_id, ";
}

/**
 * The parts of a line that were answered, in the order of its contents. A
 * product listed twice in the contents is one part; one the contents do not
 * name comes last. Pure.
 *
 * @param array $answered part product id => its highest piece answered
 * @param array $contents the line's kept contents: product_id, quantity (per
 *                        bundle), catalog_id (null once deleted), name,
 *                        short_description, form_name, form_quantity_type,
 *                        recycled
 * @param int   $quantity the line's quantity
 * @return array rows of product_id, code, title, form_name, gone (no longer
 *               in the catalog), units (over the line), type
 *               (form_quantity_type), pieces (the forms to show)
 */
function pg_order_form_parts_ordered(array $answered, array $contents, $quantity)
{
    $parts = array();

    foreach ($contents as $row) {
        $id = (int) $row['product_id'];

        if (empty($answered[$id])) {
            continue;
        }

        if (!isset($parts[$id])) {
            $parts[$id] = array(
                'product_id' => $id,
                'code' => (string) ($row['name'] ?? ''),
                'title' => (string) ($row['short_description'] ?? ''),
                'form_name' => (string) ($row['form_name'] ?? ''),
                'gone' => empty($row['catalog_id']) || !empty($row['recycled']),
                'units' => 0,
                'type' => (string) ($row['form_quantity_type'] ?? ''),
            );
        }

        $parts[$id]['units'] += max(0, (int) $row['quantity']) * max(0, (int) $quantity);
    }

    foreach ($answered as $id => $piece) {
        if (((int) $piece > 0) && !isset($parts[$id])) {
            $parts[$id] = array('product_id' => (int) $id, 'code' => '', 'title' => '', 'form_name' => '', 'gone' => true, 'units' => (int) $piece, 'type' => '');
        }
    }

    foreach ($parts as $id => $part) {
        // Not in the contents: only its answers tell how many there were.
        $part['units'] = ($part['units'] > 0) ? $part['units'] : (int) $answered[$id];
        $parts[$id]['units'] = $part['units'];
        $parts[$id]['pieces'] = pg_product_form_pieces($part['type'], $part['units'], $answered[$id]);
    }

    return array_values($parts);
}

/**
 * The forms answered on the lines of an order, by part. One query for an
 * order without a part's answer, however many lines it has, and two more for
 * one with them; those also bring the parts' answers for
 * pg_order_part_answers().
 *
 * @param int|string $order_id
 * @return array order item id => 'own' (the highest piece of the line's own
 *               form answered, 0 for none) and 'parts'
 *               (pg_order_form_parts_ordered()); a line without an answer is
 *               not there
 */
function pg_order_form_parts($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return array();
    }

    $lines = array();
    $answered = array();
    $quantities = array();
    $bundles = array();

    foreach ((array) db_items(
        "SELECT form_data.order_item_id, " . pg_form_data_part_column_sql() . ", MAX(form_data.quantity_number) AS piece,
            order_items.quantity, order_items.product_id
        FROM order_items
        INNER JOIN form_data ON form_data.order_item_id = order_items.id
        WHERE order_items.order_id = '" . $order_id . "'
        GROUP BY form_data.order_item_id, order_items.quantity, order_items.product_id" . (pg_form_data_part_ready() ? ', form_data.part_product_id' : '')) as $row) {
        $item_id = (int) $row['order_item_id'];

        if (!isset($lines[$item_id])) {
            $lines[$item_id] = array('own' => 0, 'parts' => array());
        }

        if ((int) $row['part_product_id'] === 0) {
            $lines[$item_id]['own'] = (int) $row['piece'];
        } elseif ((int) $row['piece'] > 0) {
            $answered[$item_id][(int) $row['part_product_id']] = (int) $row['piece'];
            $quantities[$item_id] = (int) $row['quantity'];
            $bundles[$item_id] = (int) $row['product_id'];
        }
    }

    if (!$answered) {
        return $lines;
    }

    $contents = pg_order_form_part_contents($bundles);
    $missing = array();

    foreach ($answered as $item_id => $pieces) {
        $missing += array_diff_key($pieces, array_flip(array_map('intval', array_column($contents[$item_id] ?? array(), 'product_id'))));
    }

    // The contents were changed between a subscription's first order and its
    // renewal: the answers copied may be about a product no longer in them.
    $others = $missing ? (array) db_items(
        "SELECT products.id AS product_id, 0 AS quantity, " . pg_order_form_part_columns_sql() . "
        FROM products
        WHERE products.id IN (" . implode(',', array_map('intval', array_keys($missing))) . ")
        ORDER BY products.id") : array();

    foreach ($answered as $item_id => $pieces) {
        $contents[$item_id] = array_merge($contents[$item_id] ?? array(), $others);
        $lines[$item_id]['parts'] = pg_order_form_parts_ordered($pieces, $contents[$item_id], $quantities[$item_id]);
    }

    pg_order_part_answers_read(array_keys($answered));

    return $lines;
}

/**
 * What a part's product says today, for a SELECT with products joined.
 *
 * @param string $title the SQL of its name: pg_order_part_title_sql() where
 *                      the sale's contents are read
 * @return string
 */
function pg_order_form_part_columns_sql($title = 'products.short_description')
{
    return "products.id AS catalog_id, products.name, " . $title . " AS short_description, products.form_name, products.form_quantity_type, "
        . (pg_schema_has('products', 'recycled') ? 'products.recycled' : '0') . " AS recycled";
}

/**
 * The contents of bundle lines as the sale kept them, each with what its
 * product says today. A receipt e-mail is drawn before the sale keeps them
 * (pg_bundle_order_contents()): such a line reads the bundle's contents now.
 *
 * @param array $bundles order item id => the line's product
 * @return array order item id => rows for pg_order_form_parts_ordered()
 */
function pg_order_form_part_contents(array $bundles)
{
    $columns = pg_order_form_part_columns_sql();
    $contents = array();

    if (pg_schema_has('order_item_components')) {
        foreach ((array) db_items(
            "SELECT order_item_components.order_item_id, order_item_components.product_id, order_item_components.quantity, " . pg_order_form_part_columns_sql(pg_order_part_title_sql()) . "
            FROM order_item_components
            LEFT JOIN products ON products.id = order_item_components.product_id
            WHERE order_item_components.order_item_id IN (" . implode(',', array_map('intval', array_keys($bundles))) . ")
            ORDER BY order_item_components.id") as $row) {
            $contents[(int) $row['order_item_id']][] = $row;
        }
    }

    $unkept = array_diff_key($bundles, $contents);

    if ($unkept && pg_bundles_ready()) {
        $today = array();

        foreach ((array) db_items(
            "SELECT product_bundle_items.bundle_id, product_bundle_items.product_id, product_bundle_items.quantity, " . $columns . "
            FROM product_bundle_items
            LEFT JOIN products ON products.id = product_bundle_items.product_id
            WHERE product_bundle_items.bundle_id IN (" . implode(',', array_unique(array_map('intval', $unkept))) . ")
            ORDER BY product_bundle_items.sort_order, product_bundle_items.id") as $row) {
            $today[(int) $row['bundle_id']][] = $row;
        }

        foreach ($unkept as $item_id => $bundle_id) {
            $contents[$item_id] = $today[$bundle_id] ?? array();
        }
    }

    return $contents;
}

/**
 * The name of a part above its form, plain text (pg_order_part_name()): for
 * the staff with its code, for the buyer in the language of the page. A part
 * that left the catalog says so.
 *
 * @param array $part  a row of pg_order_form_parts_ordered(), or its title,
 *                     code and gone
 * @param bool  $staff
 * @return string
 */
function pg_order_part_form_name(array $part, $staff)
{
    $name = pg_order_part_name($part['title'], $part['code'], $staff ? 'both' : 'title');

    if ((trim($part['code']) === '') && (pg_product_title_text($part['title']) === '')) {
        return $name;
    }

    $name = $staff ? $name : (string) pg_tr_data_text($name);

    return $part['gone'] ? lang(array('string' => '{var:1} (no longer sold)', 'vars' => array($name))) : $name;
}

/**
 * What stands above a piece of a part's form, plain text: "Engraved cup (2 of
 * 4)", on the buyer's pages with the form's own name after the part's.
 *
 * @param array $part  a row of pg_order_form_parts_ordered()
 * @param int   $piece
 * @param bool  $staff
 * @return string
 */
function pg_order_part_legend(array $part, $piece, $staff)
{
    $legend = pg_order_part_form_name($part, $staff);

    if ($staff) {
        $legend = lang('Form') . ': ' . $legend;
    } elseif ($part['form_name'] !== '') {
        $legend .= ': ' . pg_tr_data_text($part['form_name']);
    }

    return $legend . (($part['pieces'] > 1)
        ? ' (' . lang(array('string' => '{var:1} of {var:2}', 'vars' => array($piece, $part['pieces']))) . ')'
        : '');
}

/**
 * The forms of a line's parts, one row a piece, for a page to print after
 * the line's own.
 *
 * @param array      $forms         pg_order_form_parts() of the order
 * @param int|string $order_item_id
 * @param bool       $staff
 * @return array rows of part (product id), piece, legend (plain text),
 *               without (what pg_product_form_pieces_without_text() says after
 *               the part's last form, '' for nothing), type, units, pieces
 */
function pg_order_line_part_forms(array $forms, $order_item_id, $staff)
{
    $rows = array();

    foreach ($forms[(int) $order_item_id]['parts'] ?? array() as $part) {
        for ($piece = 1; $piece <= $part['pieces']; $piece++) {
            $rows[] = array(
                'part' => $part['product_id'],
                'piece' => $piece,
                'legend' => pg_order_part_legend($part, $piece, $staff),
                'without' => ($piece === $part['pieces']) ? pg_product_form_pieces_without_text($part['type'], $part['units'], $part['pieces']) : '',
                'type' => $part['type'],
                'units' => $part['units'],
                'pieces' => $part['pieces'],
            );
        }
    }

    return $rows;
}

/**
 * The paragraph under a part's last form for the pieces without their own
 * details, '' for none.
 *
 * @param array $row a row of pg_order_line_part_forms()
 * @return string escaped HTML
 */
function pg_order_part_without_html(array $row)
{
    return ($row['without'] !== '') ? pg_product_form_pieces_without_html($row['type'], $row['units'], $row['pieces']) : '';
}

/**
 * An order line as a custom layout gets it, the forms of its parts after its
 * own. A layout heads every form with the line's form_title and "n of
 * number_of_forms", which would be wrong over a part's: on a line with parts
 * each form carries its heading as its first field, an information one,
 * which every layout prints. A line without a part's answer is returned as
 * it came.
 *
 * @param array $item  the layout's item: id, form, forms, form_title,
 *                     number_of_forms
 * @param array $forms pg_order_form_parts() of the order
 * @return array
 */
function pg_order_line_with_part_reviews(array $item, array $forms)
{
    $rows = pg_order_line_part_forms($forms, $item['id'], false);

    if (!$rows) {
        return $item;
    }

    $headed = function (array $review, $legend, $piece) {
        if ($legend !== '') {
            array_unshift($review['fields'], array('type' => 'information', 'information' => '<p><strong>' . h($legend) . '</strong></p>'));
            // For a page that leaves the information fields out.
            $review['heading'] = $legend;
        }

        return array('quantity_number' => $piece) + $review;
    };
    $reviews = array();
    $own = (int) ($item['number_of_forms'] ?? 0);

    foreach (!empty($item['form']) ? $item['forms'] : array() as $review) {
        $number = ($own > 1) ? ' (' . lang(array('string' => '{var:1} of {var:2}', 'vars' => array($review['quantity_number'], $own))) . ')' : '';
        $reviews[] = $headed($review, trim((string) ($item['form_title'] ?? '') . $number), $review['quantity_number']);
    }

    foreach ($rows as $row) {
        $review = get_form_review_info(array(
            'type' => 'product_form',
            'order_item_id' => $item['id'],
            'quantity_number' => $row['piece'],
            'product_id' => $row['part'],
            'part' => $row['part']));

        if (!$review) {
            continue;
        }

        $without = pg_order_part_without_html($row);

        if ($without !== '') {
            $review['fields'][] = array('type' => 'information', 'information' => $without);
        }

        $reviews[] = $headed($review, $row['legend'], $row['piece']);
    }

    return array('form' => true, 'forms' => $reviews, 'form_title' => '', 'number_of_forms' => 1) + $item;
}

/**
 * The answers of the parts on some lines, kept for this request and read
 * again at each call.
 *
 * @param int[] $order_item_ids lines to read; none returns what is kept
 * @return array order item id => part product id => piece => rows of
 *               form_field_id, data, type, name, label, file_name, file_given
 *               in the order of the product's form
 */
function pg_order_part_answers_read(array $order_item_ids = array())
{
    static $kept = array();

    $order_item_ids = array_filter(array_map('intval', $order_item_ids));

    if (!$order_item_ids) {
        return $kept;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

    foreach ($order_item_ids as $order_item_id) {
        $kept[$order_item_id] = array();
    }

    if (!pg_form_data_part_ready()) {
        return $kept;
    }

    foreach ((array) db_items(
        "SELECT form_data.id, form_data.order_item_id, form_data.part_product_id, form_data.quantity_number, form_data.form_field_id, form_data.data, form_data.type,
            " . pg_form_data_name_sql() . " AS name,
            " . pg_form_data_label_sql() . " AS label,
            " . pg_pfu_order_file_name_sql() . " AS file_name,
            " . pg_pfu_order_file_given_sql() . " AS file_given
        FROM form_data
        WHERE (form_data.order_item_id IN (" . implode(',', $order_item_ids) . ")) AND (form_data.part_product_id > 0)
        ORDER BY " . pg_pfu_answer_order_sql()) as $row) {
        $kept[(int) $row['order_item_id']][(int) $row['part_product_id']][(int) $row['quantity_number']][] = $row;
    }

    return $kept;
}

/**
 * The answers of one piece of a part (pg_order_part_answers_read()).
 *
 * @param int|string $order_item_id
 * @param int|string $part
 * @param int|string $piece
 * @return array
 */
function pg_order_part_answers($order_item_id, $part, $piece)
{
    $kept = pg_order_part_answers_read();

    if (!isset($kept[(int) $order_item_id])) {
        $kept = pg_order_part_answers_read(array((int) $order_item_id));
    }

    return $kept[(int) $order_item_id][(int) $part][(int) $piece] ?? array();
}

/**
 * The same answers one row a field, as the staff's pages print them: several
 * values of a field joined with a comma and a space. Pure.
 *
 * @param array $answers pg_order_part_answers()
 * @return array the first row of each field, its data joined, with
 *               number_of_values
 */
function pg_order_part_answers_by_field(array $answers)
{
    $fields = array();

    foreach ($answers as $row) {
        $id = (int) $row['form_field_id'];

        if (!isset($fields[$id])) {
            $fields[$id] = array('number_of_values' => 1) + $row;
            continue;
        }

        $fields[$id]['number_of_values']++;
        $fields[$id]['data'] .= (($fields[$id]['data'] !== '') ? ', ' : '') . $row['data'];
    }

    return array_values($fields);
}

/**
 * The form of a part as it is now, read once a request: a page prints it for
 * every piece of every line.
 *
 * @param int|string $part
 * @return array label_column_width (null for a product deleted since) and
 *               fields (form_fields rows in order)
 */
function pg_order_part_form($part)
{
    static $forms = array();

    $part = (int) $part;

    if (!isset($forms[$part])) {
        $forms[$part] = array(
            'label_column_width' => db_value("SELECT form_label_column_width FROM products WHERE id = '" . $part . "'"),
            'fields' => (array) db_items(
                "SELECT id, name, label, type, information, wysiwyg, spacing_above, spacing_below
                FROM form_fields
                WHERE (product_id = '" . $part . "') AND (product_id > 0) AND (form_type = 'product')
                ORDER BY sort_order"),
        );
    }

    return $forms[$part];
}

/**
 * The parts of an order's bundles whose form has a required field and was
 * never asked: the order came in without asking (one from before the parts
 * were asked, a marketplace's, one entered through the API).
 *
 * @param int|string $order_id
 * @return array order item id => part product id => the part's name for the
 *               staff, plain text
 */
function pg_order_parts_unasked($order_id)
{
    if (!pg_form_data_part_ready() || !pg_schema_has('order_item_components')) {
        return array();
    }

    $names = array();

    foreach ((array) db_items(
        "SELECT order_item_components.order_item_id, products.id, products.name, " . pg_order_part_title_sql() . " AS short_description
        FROM order_item_components
        INNER JOIN products ON products.id = order_item_components.product_id
        WHERE (order_item_components.order_id = '" . (int) $order_id . "')
            AND (products.form = '1')
            AND EXISTS (SELECT 1 FROM form_fields
                WHERE (form_fields.product_id = products.id) AND (form_fields.form_type = 'product')
                    AND (form_fields.required = '1') AND (form_fields.type != 'information'))
            AND NOT EXISTS (SELECT 1 FROM form_data
                WHERE (form_data.order_item_id = order_item_components.order_item_id)
                    AND (form_data.part_product_id = order_item_components.product_id))
        ORDER BY order_item_components.id") as $row) {
        $names[(int) $row['order_item_id']][(int) $row['id']] = pg_order_part_name($row['short_description'], $row['name'], 'both');
    }

    return $names;
}

/**
 * The lines of an order whose own product form has a required field without
 * an answer: a payment that came back is never stopped for one, and an order
 * of a marketplace or the API was not asked.
 *
 * @param int|string $order_id
 * @return array order item id => list of "Product: Field" for the staff, plain
 *               text
 */
function pg_order_lines_unasked($order_id)
{
    $lines = array();
    $fields = array();
    $answers = array();
    $out = array();

    foreach ((array) db_items(
        "SELECT order_items.id, order_items.quantity, products.form_quantity_type, products.name AS code, " . pg_order_line_title_sql() . " AS short_description,
            form_fields.id AS field_id, form_fields.name, form_fields.label, form_fields.type, form_fields.required
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        INNER JOIN form_fields ON (form_fields.product_id = products.id) AND (form_fields.form_type = 'product')
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (products.form = '1')
            AND (form_fields.type != 'information')" . pg_order_item_active_sql('order_items') . "
        ORDER BY order_items.id, form_fields.sort_order, form_fields.id") as $row) {
        $lines[(int) $row['id']] = $row;
        $fields[(int) $row['id']][(int) $row['field_id']] = array('id' => $row['field_id']) + $row;
    }

    if (!$lines) {
        return array();
    }

    foreach ((array) db_items(
        "SELECT order_item_id, quantity_number, form_field_id, name, data, file_id
        FROM form_data
        WHERE (order_item_id IN (" . implode(',', array_keys($lines)) . "))" . pg_form_data_part_sql(0)) as $answer) {
        $answers[(int) $answer['order_item_id']][] = $answer;
    }

    foreach ($lines as $id => $line) {
        foreach (pg_product_form_sold_missing($fields[$id], pg_product_form_pieces($line['form_quantity_type'], $line['quantity'], 0), $answers[$id] ?? array()) as $field) {
            $out[$id][] = pg_order_part_name($line['short_description'], $line['code'], 'both') . ': ' . $field;
        }
    }

    return $out;
}

/**
 * The one line View Order says about them and about the lines' own forms,
 * while such a line still waits to be sent; '' for none.
 *
 * @param int|string $order_id
 * @param string     $status   orders.status
 * @return string HTML
 */
function pg_order_parts_unasked_html($order_id, $status)
{
    if (in_array((string) $status, array('incomplete', 'cancelled'), true)) {
        return '';
    }

    $unasked = pg_order_parts_unasked($order_id);

    foreach (pg_order_lines_unasked($order_id) as $order_item_id => $names) {
        $unasked[$order_item_id] = array_merge($names, $unasked[$order_item_id] ?? array());
    }

    if (!$unasked) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    $units = pg_orders_units_to_send(array((int) $order_id))[(int) $order_id] ?? array();
    $names = array();

    foreach ($unasked as $order_item_id => $parts) {
        if (($units[$order_item_id]['to_send'] ?? 0) > 0) {
            $names = array_merge($names, array_values($parts));
        }
    }

    if (!$names) {
        return '';
    }

    return '<div class="alert theme-warning d-flex align-items-center gap-3 pg-print-none" role="alert" data-pg-parts-unasked>
                <i class="bi bi-pencil-square" aria-hidden="true"></i>
                <div class="flex-grow-1 text-break">'
        . h(lang(array('string' => 'The buyer was not asked for the details of {var:1}. Ask for them before you prepare the order.', 'vars' => array(implode(', ', array_unique($names)))))) . '</div>
            </div>';
}

/**
 * What tells that a set holds a part that asks something now: the set's own
 * mark, its contents and a form with a field in it. The joins and conditions
 * of a query over product_bundle_items, the part's product as `products`.
 *
 * @return array joins, where
 */
function pg_bundle_part_asks_sql()
{
    return array(
        "INNER JOIN products AS bundles ON (bundles.id = product_bundle_items.bundle_id) AND (bundles.bundle = '1')
        INNER JOIN products ON products.id = product_bundle_items.product_id",
        "(product_bundle_items.quantity > 0) AND (products.form = '1')
            AND EXISTS (SELECT 1 FROM form_fields WHERE (form_fields.product_id = products.id) AND (form_fields.form_type = 'product'))",
    );
}

/**
 * The forms the parts of an order's sets ask as the sets are now, read once
 * for all its lines. Nothing before the upgrade: an answer could not be kept
 * with its part.
 *
 * @param int|string $order_id
 * @return array order item id => part product id => row
 *               (pg_bundle_part_forms_grouped())
 */
function pg_bundle_order_part_forms($order_id)
{
    if (((int) $order_id <= 0) || !pg_bundles_ready() || !pg_form_data_part_ready()) {
        return array();
    }

    list($joins, $where) = pg_bundle_part_asks_sql();

    return pg_bundle_part_forms_grouped((array) db_items(
        "SELECT order_items.id AS order_item_id, product_bundle_items.product_id, product_bundle_items.quantity,
            products.name, products.short_description, products.form_name, products.form_quantity_type, products.form_label_column_width
        FROM order_items
        INNER JOIN product_bundle_items ON product_bundle_items.bundle_id = order_items.product_id
        " . $joins . "
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . " AND " . $where . "
        ORDER BY order_items.id, product_bundle_items.sort_order, product_bundle_items.id"));
}

/**
 * Those rows by line and part, in the order of the contents. A product listed
 * twice is one part at its first place, its pieces added up. Pure.
 *
 * @param array $rows order_item_id, product_id, quantity (in one set), ...
 * @return array order item id => part product id => row
 */
function pg_bundle_part_forms_grouped(array $rows)
{
    $lines = array();

    foreach ($rows as $row) {
        $line = (int) $row['order_item_id'];
        $part = (int) $row['product_id'];

        if (isset($lines[$line][$part])) {
            $lines[$line][$part]['quantity'] += (int) $row['quantity'];
        } else {
            $lines[$line][$part] = array('quantity' => (int) $row['quantity']) + $row;
        }
    }

    return $lines;
}

/**
 * The forms a cart or an Express Order asks on a line, each as a line of its own: the
 * line itself when its product has a form, then its parts in the set's order.
 * A part's line has the part as product_id and part_product_id, its pieces
 * over the whole line as quantity, and never a submitted form to update: that
 * is a setting of the product sold.
 *
 * @param array $line  id (or item_id), form, quantity and what its page reads
 * @param array $parts the line's rows of pg_bundle_order_part_forms()
 * @return array lines; a line without parts comes back as it is
 */
function pg_bundle_line_forms(array $line, array $parts)
{
    $forms = !empty($line['form']) ? array($line) : array();

    foreach ($parts as $part) {
        $name = pg_order_part_form_name(array('title' => (string) $part['short_description'], 'code' => (string) $part['name'], 'gone' => false), false);
        $form_name = trim((string) $part['form_name']);
        $legend = $name . (($form_name !== '') ? ': ' . pg_tr_data_text($form_name) : '');

        $forms[] = array(
            'form' => 1,
            'product_id' => (int) $part['product_id'],
            'part_product_id' => (int) $part['product_id'],
            'part_name' => $name,
            'quantity' => max(0, (int) $line['quantity']) * (int) $part['quantity'],
            'form_name' => $legend,
            'form_title' => $legend,
            'form_quantity_type' => ((string) $part['form_quantity_type'] === 'One Form per Quantity') ? 'One Form per Quantity' : 'One Form per Product',
            'form_label_column_width' => $part['form_label_column_width'],
            'submit_form' => 0,
        ) + $line;
    }

    return $forms;
}

/**
 * A field of one of those forms as the save takes it: a part's knows its part
 * (pg_pfu_keep()) and names it in every message. Pure.
 *
 * @param array $field a form_fields row: name, label
 * @param array $form  a line of pg_bundle_line_forms()
 * @return array
 */
function pg_bundle_form_field(array $field, array $form)
{
    if (empty($form['part_product_id'])) {
        return $field;
    }

    $label = trim((string) $field['label']);

    return array(
        'part_product_id' => (int) $form['part_product_id'],
        'label' => $form['part_name'] . ': ' . (($label !== '') ? $label : (string) $field['name']),
    ) + $field;
}

/**
 * The saved answers of the parts put beside the lines' own, for a page that
 * prefills its boxes: a field belongs to one product, so the two never meet.
 *
 * @param array $answers pg_cart_form_answers()
 * @param array $parts   pg_bundle_order_part_forms()
 * @return array as $answers
 */
function pg_bundle_part_form_answers(array $answers, array $parts)
{
    $ids = pg_cart_form_id_list(array_keys($parts));

    if ($ids === '') {
        return $answers;
    }

    foreach (pg_cart_form_answer_groups((array) db_items(
        "SELECT form_data.order_item_id, form_data.quantity_number, form_data.form_field_id, form_data.data, form_fields.type
        FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE (form_data.order_item_id IN (" . $ids . ")) AND (form_data.part_product_id > 0)
        ORDER BY form_data.id")) as $line => $units) {
        foreach ($units as $unit => $fields) {
            $answers[$line][$unit] = array_merge($answers[$line][$unit] ?? array(), $fields);
        }
    }

    return $answers;
}

/**
 * The products of the parts, for the reads of their fields.
 *
 * @param array $parts pg_bundle_order_part_forms()
 * @return array product ids
 */
function pg_bundle_part_form_products(array $parts)
{
    $ids = array();

    foreach ($parts as $line) {
        $ids += array_combine(array_keys($line), array_keys($line));
    }

    return array_values($ids);
}

/**
 * Removes the answers of parts a set no longer holds, or whose form asks
 * nothing any more, with their files: nobody can see or correct them on the
 * page, and the order would show them as sold.
 *
 * @param int|string $order_id
 */
function pg_bundle_part_answers_gone_drop($order_id)
{
    if (((int) $order_id <= 0) || !pg_bundles_ready() || !pg_form_data_part_ready()) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    list($joins, $where) = pg_bundle_part_asks_sql();

    foreach ((array) db_items(
        "SELECT DISTINCT form_data.order_item_id, form_data.part_product_id
        FROM order_items
        INNER JOIN form_data ON (form_data.order_item_id = order_items.id) AND (form_data.part_product_id > 0)
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . "
            AND NOT EXISTS (SELECT 1 FROM product_bundle_items
                " . $joins . "
                WHERE (product_bundle_items.bundle_id = order_items.product_id) AND (product_bundle_items.product_id = form_data.part_product_id) AND " . $where . ")") as $row) {
        $gone = "(form_data.order_item_id = '" . (int) $row['order_item_id'] . "') AND (form_data.order_item_id != '0')" . pg_form_data_part_sql($row['part_product_id']);

        pg_pfu_remove_files_where($gone);
        db("DELETE FROM form_data WHERE " . $gone);
    }
}

/**
 * The required fields the parts of an order's sets still leave empty, one
 * entry a field and piece, as pg_product_form_cart_missing() gives the lines'
 * own. Three queries more for any number of sets, none without one that asks.
 *
 * @param int|string $order_id
 * @return array list of name (the field's control name), label ("Part: Field")
 */
function pg_bundle_order_parts_missing($order_id)
{
    $parts = pg_bundle_order_part_forms($order_id);

    if (!$parts) {
        return array();
    }

    $fields = pg_cart_form_fields(pg_bundle_part_form_products($parts));
    $answers = array();
    $missing = array();

    foreach ((array) db_items(
        "SELECT order_item_id, part_product_id, quantity_number, form_field_id, data, file_id
        FROM form_data
        WHERE (order_item_id IN (" . pg_cart_form_id_list(array_keys($parts)) . ")) AND (part_product_id > 0)") as $answer) {
        $answers[(int) $answer['order_item_id']][(int) $answer['part_product_id']][] = $answer;
    }

    foreach ((array) db_items("SELECT id, quantity FROM order_items WHERE id IN (" . pg_cart_form_id_list(array_keys($parts)) . ") ORDER BY id") as $line) {
        foreach (pg_bundle_line_forms($line, $parts[(int) $line['id']]) as $form) {
            $asked = array_column($fields[$form['product_id']] ?? array(), null, 'id');
            $pieces = pg_product_form_pieces($form['form_quantity_type'], $form['quantity'], 0);

            foreach (pg_product_form_missing($asked, $pieces, $answers[(int) $line['id']][$form['product_id']] ?? array()) as $empty) {
                $missing[] = array(
                    'name' => 'order_item_' . (int) $line['id'] . '_quantity_number_' . $empty['piece'] . '_form_field_' . $empty['field_id'],
                    'label' => pg_bundle_form_field($asked[$empty['field_id']], $form)['label'],
                );
            }
        }
    }

    return $missing;
}

/**
 * The one part's form a posted field belongs to on a line, null for a field
 * no part of the line asks. Pure.
 *
 * @param array $line  id, quantity
 * @param array $parts the line's rows of pg_bundle_order_part_forms()
 * @param int   $product_id the product the field belongs to
 * @return array|null a line of pg_bundle_line_forms(), `each` the pieces of
 *                    the part in one set
 */
function pg_bundle_posted_part_form(array $line, array $parts, $product_id)
{
    if (((int) $product_id <= 0) || !isset($parts[(int) $product_id])) {
        return null;
    }

    $part = $parts[(int) $product_id];

    return array('each' => (int) $part['quantity']) + pg_bundle_line_forms(array('form' => 0) + $line, array($part))[0];
}

/**
 * A line as a custom layout gets it, its parts' forms drawn. A layout prints
 * one form number_of_forms times under one title, so a line with parts is
 * given as one form whose only field is an information one, which every layout
 * prints as it is: the set's own form and the parts', each drawn by
 * product_form.php. So is a line's own form with a File Upload field on a page
 * whose layout file has no box for one (pg_pfu_layout_draws_boxes()). Any
 * other line without parts comes back as it was prepared.
 *
 * @param array $line       the layout's item
 * @param array $forms      its lines of pg_bundle_line_forms(), prepared
 * @param bool  $file_boxes whether the page's layout draws File Upload fields
 * @return array
 */
function pg_bundle_line_forms_joined(array $line, array $forms, $file_boxes = true)
{
    if (!$forms) {
        return $line;
    }

    $has_file = false;

    foreach ($forms as $number => $form) {
        foreach ($form['fields'] ?? array() as $key => $field) {
            if ($field['type'] === 'file upload') {
                $has_file = true;
                $forms[$number]['fields'][$key]['file_html'] = pg_bundle_form_file_html($form['id'], $field);
            }
        }
    }

    if ((count($forms) === 1) && empty($forms[0]['part_product_id']) && ($file_boxes || !$has_file)) {
        return $forms[0];
    }

    $html = '';

    foreach ($forms as $form) {
        $html .= render(array('template' => 'product_form.php', 'item' => $form));
    }

    return array('form' => true, 'form_title' => '', 'number_of_forms' => 1, 'fields' => array(array(
        'id' => 0,
        'name' => '',
        'label' => '',
        'type' => 'information',
        'required' => 0,
        'information' => $html,
        'titles' => array(1 => array('title' => '', 'title_label' => '')),
        'title' => '',
        'title_label' => '',
    ))) + $line;
}

/**
 * The box of a File Upload field by piece, with the file its answer keeps.
 *
 * @param int|string $order_item_id
 * @param array      $field a prepared field: files, file_box and file_line by
 *                          piece
 * @return array piece => HTML
 */
function pg_bundle_form_file_html($order_item_id, array $field)
{
    $boxes = array();

    foreach ($field['files'] as $piece => $file) {
        $name = 'order_item_' . (int) $order_item_id . '_quantity_number_' . (int) $piece . '_form_field_' . (int) $field['id'];
        $boxes[$piece] = ($file['html'] ?? '')
            . '<input type="file" name="' . $name . '" id="' . $name . '" class="form-control"' . $field['file_box'][$piece]
            . (($field['required'] && !$file) ? ' required' : '') . '>' . $field['file_line'][$piece];
    }

    return $boxes;
}

/**
 * The forms of a line's parts on the designed Express Order, drawn as the
 * line's own is.
 *
 * @param array  $item    a row of the widget's items, with its part_forms
 * @param string $form_id the form the boxes post with
 * @return string HTML, '' for a line without parts
 */
function pg_bundle_item_part_forms_html(array $item, $form_id)
{
    $html = '';

    foreach (pg_bundle_line_forms(array('form' => 0) + $item, $item['part_forms'] ?? array()) as $form) {
        if ($form['quantity'] > 0) {
            pg_widget_load('catalog');
            // As many pieces as the save keeps.
            $html .= _pg_render_cart_item_form_data((int) $item['item_id'], $form['product_id'],
                pg_product_form_pieces($form['form_quantity_type'], $form['quantity'], 0), $form['part_name'], $form['form_quantity_type'], $form_id, $form['form_name']);
        }
    }

    return $html;
}

/**
 * The same forms as the blocks the designed cart draws and gives its lists,
 * each with a key of its own: a part's first piece has the number the line's own
 * first piece has. A key of an own piece ends in 001 to 127 (pg_sw_list_cart_form_rows()).
 *
 * @param array $item item_id, quantity, part_forms
 * @return array blocks of _pg_cart_item_form()
 */
function pg_bundle_item_part_form_blocks(array $item)
{
    $blocks = array();

    foreach (pg_bundle_line_forms(array('form' => 0) + $item, $item['part_forms'] ?? array()) as $form) {
        if ($form['quantity'] < 1) {
            continue;
        }

        pg_widget_load('catalog');

        foreach (_pg_cart_item_form((int) $item['item_id'], $form['product_id'], pg_product_form_pieces($form['form_quantity_type'], $form['quantity'], 0),
            $form['part_name'], $form['form_quantity_type'], $form['form_name']) as $block) {
            $blocks[] = $block + array('key' => (int) $item['item_id'] . sprintf('%05d', count($blocks) + 1) . '900');
        }
    }

    return $blocks;
}
